<?php
/**
 * Fase 2 de docs/fusion/seo-lo-mejor.md: IndexNow es de SEO y funciona sin IA Tools. Sin `Digitalisimo_AI` cargado, un
 * contenido publicado se encola, el envío arma el cuerpo de la API con la clave del sitio y reintenta lo transitorio.
 * Ninguna llamada sale a la red: `wp_remote_post` es de mentira.
 */
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$GLOBALS['opt']   = array( 'blog_public' => '1' );
$GLOBALS['set']   = array( 'seo_ai_indexnow_enabled' => 1, 'seo_ai_indexnow_auto' => 1, 'seo_ai_indexnow_key' => 'clave123' );
$GLOBALS['meta']  = array();
$GLOBALS['sched'] = array();
$GLOBALS['http']  = array();
class Digitalisimo_Integrations_Settings { public static function get( $key, $default = '' ) { return $GLOBALS['set'][ $key ] ?? $default; } }
function add_action() {} function add_filter() {}
function get_option( $key, $default = false ) { return $GLOBALS['opt'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opt'][ $key ] = $value; return true; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_permalink( $post ) { $id = is_object( $post ) ? $post->ID : $post; return 'https://sitio.test/p-' . $id . '/'; }
function wp_is_post_revision( $id ) { return false; }
function is_post_type_viewable( $type ) { return in_array( $type, array( 'post', 'page', 'product' ), true ); }
function esc_url_raw( $url ) { return (string) $url; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_next_scheduled( $hook ) { return $GLOBALS['sched'][ $hook ] ?? false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['sched'][ $hook ] = $time; return true; }
function home_url( $path = '' ) { return 'https://sitio.test' . $path; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_list_pluck( $list, $field ) { return array_map( function( $row ) use ( $field ) { return $row[ $field ]; }, $list ); }
function is_wp_error( $x ) { return false; }
function wp_remote_post( $url, $args ) { $GLOBALS['http'][] = array( $url, $args ); return array( 'code' => $GLOBALS['status'] ); }
function wp_remote_retrieve_response_code( $response ) { return $response['code']; }
function get_post_field( $field, $id ) { $p = $GLOBALS['posts'][ (int) $id ] ?? null; return $p ? (string) ( $p->$field ?? '' ) : ''; }
function sanitize_title( $value ) { return strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '-', (string) $value ), '-' ) ); }
// Páginas técnicas o con shortcodes sin resolver que el sitio ya saca del índice (Index_Hygiene::auto_noindex).
class Digitalisimo_Integrations_Index_Hygiene { public static function auto_noindex( $id ) { return in_array( (int) $id, $GLOBALS['hygiene'] ?? array(), true ); } }
require __DIR__ . '/../digitalisimo-seo/includes/class-indexnow.php';
// La misma decisión de noindex que el <head> (Digitalisimo_Integrations_SEO_Suite::post_noindex()).
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-suite.php';
$in = Digitalisimo_Integrations_IndexNow::class;
check( ! class_exists( 'Digitalisimo_AI', false ) && ! class_exists( 'Digitalisimo_Integrations_SEO_AI', false ), 'La prueba corre sin IA Tools ni SEO AI.' );

$post = function( $id, $type = 'post', $status = 'publish' ) { return $GLOBALS['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $type, 'post_status' => $status ); };
$queue = function() { return array_map( function( $item ) { return $item['action'] . ' ' . $item['url']; }, (array) get_option( 'digitalisimo_seo_ai_indexnow_queue', array() ) ); };

// Encolar.
$in::queue_post( 1, $post( 1 ), false );
check( array( 'publish https://sitio.test/p-1/' ) === $queue() && isset( $GLOBALS['sched']['digitalisimo_seo_ai_indexnow'] ), 'Un contenido publicado se encola sin IA Tools y se programa el envío: ' . json_encode( $queue() ) );
$in::queue_post( 1, $post( 1 ), true );
$in::queue_post( 1, $post( 1 ), true );
check( 2 === count( $queue() ), 'La misma dirección con la misma acción no se repite.' );
$GLOBALS['meta'][2]['digitalisimo_seo_noindex'] = '1';
$in::queue_post( 2, $post( 2 ), false );
$in::queue_post( 3, $post( 3, 'nav_menu_item' ), false );
$in::queue_post( 4, $post( 4, 'post', 'draft' ), false );
check( 2 === count( $queue() ), 'No se anuncian noindex, tipos que no se ven ni borradores: ' . json_encode( $queue() ) );
$in::status_change( 'draft', 'publish', $post( 5 ) );
check( in_array( 'remove https://sitio.test/p-5/', $queue(), true ), 'Retirar un contenido publicado se anuncia.' );
$GLOBALS['opt']['blog_public'] = '0';
$in::queue_post( 6, $post( 6 ), false );
check( ! in_array( 'publish https://sitio.test/p-6/', $queue(), true ), 'Un sitio cerrado a los buscadores no anuncia nada.' );
$GLOBALS['opt']['blog_public'] = '1';
$GLOBALS['set']['seo_ai_indexnow_auto'] = 0;
$in::queue_post( 7, $post( 7 ), false );
$in::queue_url( 'https://sitio.test/manual/', 'update', true );
check( ! in_array( 'publish https://sitio.test/p-7/', $queue(), true ) && in_array( 'update https://sitio.test/manual/', $queue(), true ), 'Con el envío automático apagado sólo entra lo manual.' );
$GLOBALS['set']['seo_ai_indexnow_enabled'] = 0;
$in::queue_url( 'https://sitio.test/apagado/', 'update', true );
check( ! in_array( 'update https://sitio.test/apagado/', $queue(), true ), 'Con IndexNow apagado no se encola nada.' );
$GLOBALS['set']['seo_ai_indexnow_enabled'] = 1;

// Enviar (sin red: la llamada se captura).
$GLOBALS['status'] = 200;
$in::send();
check( 1 === count( $GLOBALS['http'] ) && 'https://api.indexnow.org/indexnow' === $GLOBALS['http'][0][0], 'Un envío a la API pública de IndexNow.' );
$body = json_decode( $GLOBALS['http'][0][1]['body'], true );
check( 'sitio.test' === $body['host'] && 'clave123' === $body['key'] && 'https://sitio.test/clave123.txt' === $body['keyLocation'] && 4 === count( $body['urlList'] ), 'Cuerpo con host, clave, archivo de la clave y direcciones: ' . json_encode( $body ) );
check( array() === get_option( 'digitalisimo_seo_ai_indexnow_queue' ) && 'enviado' === end( $GLOBALS['opt']['digitalisimo_seo_ai_indexnow_log'] )['result'], 'La cola queda vacía y el registro dice enviado.' );

// Reintento ante un límite (429) y falla definitiva ante un 4xx.
$in::queue_url( 'https://sitio.test/r/', 'update', true );
$GLOBALS['status'] = 429;
$in::send();
$pending = get_option( 'digitalisimo_seo_ai_indexnow_queue' );
check( 1 === count( $pending ) && 1 === $pending[0]['tries'] && $pending[0]['not_before'] > time() && 'reintento en 120 s' === end( $GLOBALS['opt']['digitalisimo_seo_ai_indexnow_log'] )['result'], 'Un 429 se reintenta más tarde: ' . json_encode( $pending ) );
$GLOBALS['opt']['digitalisimo_seo_ai_indexnow_queue'][0]['not_before'] = 0;
$GLOBALS['status'] = 403;
$in::send();
check( array() === get_option( 'digitalisimo_seo_ai_indexnow_queue' ) && 'fallido' === end( $GLOBALS['opt']['digitalisimo_seo_ai_indexnow_log'] )['result'], 'Un 403 no se reintenta.' );
$calls = count( $GLOBALS['http'] );
$GLOBALS['set']['seo_ai_indexnow_key'] = '';
$in::queue_url( 'https://sitio.test/sin-clave/', 'update', true );
$in::send();
check( $calls === count( $GLOBALS['http'] ), 'Sin clave no se envía nada.' );

// Revisión 1: un sitio que lo dejó encendido y quitó IA Tools puede no tener guardada la regla del archivo de la clave;
// el escritorio la regenera una sola vez (nunca durante una visita pública).
$GLOBALS['set']['seo_ai_indexnow_key'] = 'clave123';
$GLOBALS['flushed'] = 0;
$GLOBALS['opt']['permalink_structure'] = '/%postname%/';
function add_rewrite_rule() {} function flush_rewrite_rules() { $GLOBALS['flushed']++; }
$GLOBALS['opt']['rewrite_rules'] = array( '^llms\\.txt$' => 'index.php?digitalisimo_llms=1' );
$in::ensure_rewrite();
check( 1 === $GLOBALS['flushed'], 'Sin la regla de la clave guardada se regeneran las reglas.' );
$GLOBALS['opt']['rewrite_rules']['^clave123\\.txt$'] = 'index.php?digitalisimo_indexnow_key=clave123';
$in::ensure_rewrite();
check( 1 === $GLOBALS['flushed'], 'Con la regla guardada no se vuelve a regenerar.' );
$GLOBALS['set']['seo_ai_indexnow_key'] = '';
$in::ensure_rewrite();
check( 1 === $GLOBALS['flushed'], 'Sin clave no hay nada que regenerar.' );
// Revisión 2: con enlaces simples no hay reglas que regenerar, y lo ya regenerado no se repite aunque no aparezca la regla.
$GLOBALS['set']['seo_ai_indexnow_key'] = 'otra456';
$GLOBALS['opt']['permalink_structure'] = '';
$in::ensure_rewrite();
check( 1 === $GLOBALS['flushed'], 'Con enlaces simples no se regenera nada.' );
$GLOBALS['opt']['permalink_structure'] = '/%postname%/';
$in::ensure_rewrite();
$in::ensure_rewrite();
check( 2 === $GLOBALS['flushed'], 'Una clave nueva se regenera una sola vez aunque otra cosa no guarde la regla: ' . $GLOBALS['flushed'] );
$GLOBALS['set']['seo_ai_indexnow_key'] = 'clave123';

// Revisión 2: un sitio cerrado a los buscadores no anuncia nada, tampoco lo retirado (el aviso de la pantalla lo dice).
$GLOBALS['opt']['blog_public'] = '0';
$before = count( $queue() );
$in::status_change( 'draft', 'publish', $post( 40 ) );
$post( 41 ); $in::on_delete( 41 );
check( $before === count( $queue() ), 'Cerrado a buscadores: ni lo retirado se encola.' );
$GLOBALS['opt']['blog_public'] = '1';

// Revisiones 2 y 3: lo que el <head> publica como noindex no se anuncia. Es la misma función que el <head>
// (SEO_Suite::post_noindex(), class-seo-suite.php): «Slugs noindex» e «IDs noindex» en cualquier contenido singular (no
// sólo páginas), la meta noindex propia y la lista antigua de robots, y las páginas que Index_Hygiene saca del índice.
$GLOBALS['set']['noindex_page_ids'] = '42,43';
$GLOBALS['set']['noindex_page_slugs'] = "otra\ngracias";
$p44 = $post( 44, 'page' ); $p44->post_name = 'gracias';
$p46 = $post( 46, 'post' ); $p46->post_name = 'gracias';
check( ! $in::announceable( $post( 42, 'page' ) ) && ! $in::announceable( $post( 43, 'post' ) ) && ! $in::announceable( $p44 ) && ! $in::announceable( $p46 ) && $in::announceable( $post( 45, 'page' ) ), 'Los noindex por ID y por slug no se anuncian, sea página o entrada.' );
$GLOBALS['set']['noindex_page_ids'] = ''; $GLOBALS['set']['noindex_page_slugs'] = '';
$GLOBALS['meta'][47]['digitalisimo_seo_robots'] = array( 'noindex' );
$GLOBALS['hygiene'] = array( 48 );
check( ! $in::announceable( $post( 47 ) ) && ! $in::announceable( $post( 48, 'page' ) ) && $in::announceable( $post( 49 ) ), 'La lista antigua de robots y las páginas que el sitio saca solo del índice tampoco.' );
$GLOBALS['hygiene'] = array();

// Revisión 3: si la regla del archivo de la clave se pierde mientras IndexNow está apagado (las reglas cambiaron), al
// volver al escritorio se repara aunque esa clave ya se hubiera regenerado antes.
$GLOBALS['set']['seo_ai_indexnow_key'] = 'otra456';
$GLOBALS['opt']['rewrite_rules'] = array( '^llms\\.txt$' => 'index.php?digitalisimo_llms=1', 'otro/?$' => 'index.php?x=1' );
$antes_regenerar = $GLOBALS['flushed'];
$in::ensure_rewrite();
check( $antes_regenerar + 1 === $GLOBALS['flushed'], 'Una regla perdida con las reglas cambiadas se vuelve a regenerar.' );
$in::ensure_rewrite();
check( $antes_regenerar + 1 === $GLOBALS['flushed'], 'Sin otro cambio en las reglas no se regenera de nuevo.' );
$GLOBALS['set']['seo_ai_indexnow_key'] = 'clave123';


// La pantalla de IndexNow y el envío ya no dependen de SEO AI.
$boot = file_get_contents( __DIR__ . '/../digitalisimo-seo/digitalisimo-integrations.php' );
$ai   = strpos( $boot, "if ( class_exists( 'Digitalisimo_AI' ) ) {" );
check( false !== $ai && strpos( $boot, "digitalisimo_integrations_lazy( 'Digitalisimo_Integrations_IndexNow' )" ) < $ai && strpos( $boot, "digitalisimo_integrations_lazy( 'Digitalisimo_Integrations_SEO_AI_IndexNow_Tools' )" ) < $ai, 'IndexNow y su pantalla se cargan antes y fuera del bloque de IA Tools.' );
$tools = file_get_contents( __DIR__ . '/../digitalisimo-seo/includes/class-seo-ai-indexnow-tools.php' );
check( false === strpos( $tools, 'Digitalisimo_Integrations_SEO_AI::' ), 'La pantalla de IndexNow no llama a SEO AI.' );

echo "IndexNow: se encola y se envía sin IA Tools, con reintentos y sin llamadas reales.\n";
