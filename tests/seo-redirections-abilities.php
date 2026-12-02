<?php
/**
 * Redirecciones por MCP (pedido del dueño del 2026-12-01): hasta hoy sólo había create-redirection, que con un origen ya
 * ocupado devolvía la regla vieja sin cambiarla, y get-redirections cortaba la respuesta. Comprueba:
 *   - update-redirection: destino, código, estado, origen y comparación de UNA regla, por id o por source (varias con ese
 *     origen → error con sus id), con las validaciones de create (bucles, cadenas, regex, dominio por captura, 410/451
 *     sin destino, origen ocupado), dry_run sin escribir y change_id para deshacer;
 *   - delete-redirection: copia completa antes de borrar y change_id;
 *   - revert-redirection: deja la regla exactamente como estaba (una borrada vuelve con su id, visitas y fechas); si
 *     cambió después no hace nada salvo force; nunca deja dos reglas con el mismo origen;
 *   - create-redirection con if_exists (error por defecto, update, return);
 *   - get-redirections por páginas (page, per_page ≤ 100) con filtros id, search, status y code, total y pages;
 *   - permisos (sin manage_options → error, nada escrito) y bitácora sin valores sensibles.
 * Falla con el código anterior (no existían esas herramientas, if_exists ni la paginación).
 * Uso: php tests/seo-redirections-abilities.php
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['opt'] = array( 'digitalisimo_seo_redirections_db' => 3 ); $GLOBALS['caps'] = null; $GLOBALS['registered'] = array(); $GLOBALS['alive'] = array(); $GLOBALS['clock'] = 1764590400; $GLOBALS['seo'] = array();
function add_action() {} function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['seq'][] = 'opt:' . $k; $GLOBALS['opt'][ $k ] = $v; return true; }
/** Con fail_add, add_option falla (como una base de datos llena o caída). */
function add_option( $k, $v, $x = '', $a = null ) { if ( ! empty( $GLOBALS['fail_add'] ) || array_key_exists( $k, $GLOBALS['opt'] ) ) return false; $GLOBALS['seq'][] = 'opt:' . $k; $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { $GLOBALS['seq'][] = 'del:' . $k; unset( $GLOBALS['opt'][ $k ] ); return true; }
function wp_cache_delete( $k, $g = '' ) { return true; }
function wp_load_alloptions() { return $GLOBALS['opt']; }
function current_user_can( $cap = '' ) { return null === $GLOBALS['caps'] || in_array( $cap, $GLOBALS['caps'], true ); }
function get_current_user_id() { return 3; }
function wp_get_current_user() { return (object) array( 'ID' => 3, 'user_login' => 'agente' ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $v ) ) ); }
function wp_strip_all_tags( $v ) { return trim( strip_tags( (string) $v ) ); }
function esc_url_raw( $v, $p = null ) { $v = trim( (string) $v ); return preg_match( '#^https?://#i', $v ) ? str_replace( array( ' ', '"', '<', '>' ), '', $v ) : ''; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function home_url( $p = '' ) { return 'https://cliente.test' . $p; }
function current_time( $type, $gmt = 0 ) { return gmdate( 'Y-m-d H:i:s', $GLOBALS['clock'] ); }
function wp_clear_scheduled_hook( $h ) {}
function wp_schedule_single_event( $t, $h, $a = array() ) { return true; }
function url_to_postid( $url ) { return in_array( trim( (string) parse_url( $url, PHP_URL_PATH ), '/' ), $GLOBALS['alive'], true ) ? 7 : 0; }
function wp_register_ability( $name, $args ) { $GLOBALS['registered'][ $name ] = $args; return true; }
function wp_register_ability_category() {}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error { public $code; public $message; public $data; public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } public function get_error_data() { return $this->data; } }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $k, $d = null ) { return $GLOBALS['seo'][ $k ] ?? $d; } public static function foreign_seo() { return false; } }

/**
 * La tabla de redirecciones en memoria: entiende sólo las consultas que escribe el motor (WHERE con AND, un grupo OR de
 * LIKE), el candado GET_LOCK (`lock`: '1' lo da, '0' está ocupado, null = base sin candados, como SQLite), la lista de
 * opciones por prefijo y fallas forzadas (`fail`: 'update', 'delete' o 'insert'). `seq` anota el orden de candado,
 * escrituras y opciones; `last_update`, las columnas de la última escritura.
 */
final class Fake_Wpdb {
	public $prefix = 'wp_', $options = 'wp_options', $dbname = 'cliente_uno', $insert_id = 0, $rows = array(), $auto = 0, $lock = '1', $fail = '', $last_update = array(), $lock_names = array();
	const COLUMNS = array( 'id' => 0, 'sources' => '', 'url_to' => '', 'header_code' => 301, 'hits' => 0, 'status' => 'active', 'origin' => 'manual', 'import_key' => '', 'category' => '', 'starts' => null, 'ends' => null, 'created' => '0000-00-00 00:00:00', 'updated' => '0000-00-00 00:00:00', 'last_accessed' => null );
	public function get_charset_collate() { return ''; }
	public function esc_like( $s ) { return addcslashes( (string) $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		$i = 0;
		return preg_replace_callback( '/%[sd]/', function( $m ) use ( $args, &$i ) { $v = $args[ $i++ ]; return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $sql );
	}
	private static function like( $pattern, $value ) {
		$re = ''; $n = strlen( $pattern );
		for ( $i = 0; $i < $n; $i++ ) { $c = $pattern[ $i ]; if ( '\\' === $c && $i + 1 < $n ) { $re .= preg_quote( $pattern[ ++$i ], '~' ); } elseif ( '%' === $c ) { $re .= '.*'; } elseif ( '_' === $c ) { $re .= '.'; } else { $re .= preg_quote( $c, '~' ); } }
		return 1 === preg_match( '~^' . $re . '$~is', (string) $value );
	}
	private function select( $sql ) {
		$where = preg_match( '/ WHERE (.*?)( ORDER BY .*)?$/s', $sql, $m ) ? $m[1] : '';
		$out   = array();
		preg_match_all( "/(\\w+) LIKE '((?:[^'\\\\]|\\\\.)*)'/", $where, $likes, PREG_SET_ORDER );
		$any = (bool) preg_match( '/LIKE .* OR .* LIKE/s', $where );
		foreach ( $this->rows as $row ) {
			if ( false !== strpos( $where, "status IN ('active','inactive')" ) && ! in_array( $row['status'], array( 'active', 'inactive' ), true ) ) continue;
			if ( preg_match( "/status = '(\\w+)'/", $where, $s ) && $row['status'] !== $s[1] ) continue;
			if ( preg_match( '/(?<![\w_])id = (\d+)/', $where, $s ) && (int) $row['id'] !== (int) $s[1] ) continue;
			if ( preg_match( '/header_code = (\d+)/', $where, $s ) && (int) $row['header_code'] !== (int) $s[1] ) continue;
			if ( $likes ) {
				$hits = array_map( function( $l ) use ( $row ) { return self::like( stripslashes( $l[2] ), $row[ $l[1] ] ?? '' ); }, $likes );
				if ( $any ? ! in_array( true, $hits, true ) : in_array( false, $hits, true ) ) continue;
			}
			$out[] = $row;
		}
		if ( false !== strpos( $sql, 'ORDER BY id ASC' ) ) usort( $out, function( $a, $b ) { return $a['id'] - $b['id']; } );
		elseif ( false !== strpos( $sql, 'ORDER BY updated' ) ) usort( $out, function( $a, $b ) { return strcmp( $b['updated'], $a['updated'] ) ?: $b['id'] - $a['id']; } );
		else usort( $out, function( $a, $b ) { return $b['id'] - $a['id']; } );
		if ( preg_match( '/LIMIT (\d+)(?: OFFSET (\d+))?/', $sql, $l ) ) $out = array_slice( $out, (int) ( $l[2] ?? 0 ), (int) $l[1] );
		return $out;
	}
	public function get_results( $sql, $o = null ) { return $this->select( $sql ); }
	public function get_row( $sql, $o = null ) { $r = $this->select( $sql ); return $r ? $r[0] : null; }
	public function get_var( $sql ) {
		if ( false !== strpos( $sql, 'GET_LOCK' ) ) { if ( preg_match( "/GET_LOCK\\( '([^']*)'/", $sql, $n ) ) $this->lock_names[] = $n[1]; if ( '1' === $this->lock ) $GLOBALS['seq'][] = 'lock'; return $this->lock; }
		return false !== strpos( $sql, 'COUNT(*)' ) ? count( $this->select( preg_replace( '/LIMIT .*$/', '', $sql ) ) ) : null;
	}
	public function get_col( $sql ) {
		if ( ! preg_match( "/option_name LIKE '((?:[^'\\\\]|\\\\.)*)'/", $sql, $m ) ) return array();
		$names = array_values( array_filter( array_keys( $GLOBALS['opt'] ), function( $k ) use ( $m ) { return self::like( stripslashes( $m[1] ), $k ); } ) );
		sort( $names );
		return $names;
	}
	public function insert( $table, $data ) {
		if ( 'insert' === $this->fail ) return false;
		$GLOBALS['seq'][] = 'db:insert';
		$id = isset( $data['id'] ) ? (int) $data['id'] : ++$this->auto;
		if ( isset( $this->rows[ $id ] ) ) return false;
		$this->auto = max( $this->auto, $id );
		$this->rows[ $id ] = array_merge( self::COLUMNS, $data, array( 'id' => (string) $id ) );
		$this->insert_id = $id;
		return 1;
	}
	public function update( $table, $data, $where ) { if ( 'update' === $this->fail ) return false; $GLOBALS['seq'][] = 'db:update'; $this->last_update = $data; $id = (int) $where['id']; if ( ! isset( $this->rows[ $id ] ) ) return 0; $this->rows[ $id ] = array_merge( $this->rows[ $id ], $data ); return 1; }
	public function delete( $table, $where ) { if ( 'delete' === $this->fail ) return false; $GLOBALS['seq'][] = 'db:delete'; $id = (int) $where['id']; if ( ! isset( $this->rows[ $id ] ) ) return 0; unset( $this->rows[ $id ] ); return 1; }
	public function query( $sql ) { if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) $GLOBALS['seq'][] = 'unlock'; return 0; }
}
$GLOBALS['wpdb'] = new Fake_Wpdb();

foreach ( array( 'class-redirections', 'class-seo-abilities', 'class-seo-abilities-write' ) as $file ) require __DIR__ . '/../digitalisimo-seo/includes/' . $file . '.php';
require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-write-log.php';
function check( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FALLA: $message\n" ); exit( 1 ); } }
function code_of( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : 'ok'; }

$R    = 'Digitalisimo_Integrations_Redirections';
$W    = 'Digitalisimo_Integrations_SEO_Abilities_Write';
$A    = 'Digitalisimo_Integrations_SEO_Abilities';
$db   = $GLOBALS['wpdb'];
$tick = function() { $GLOBALS['clock'] += 60; };
$row  = function( $id ) use ( $db ) { return $db->rows[ (int) $id ] ?? null; };
$pat  = function( $id ) use ( $db ) { return json_decode( $db->rows[ (int) $id ]['sources'], true ); };
$active = function( $id ) { $index = get_option( 'digitalisimo_seo_redirect_index', array() ); return isset( $index['rules'][ (int) $id ] ); };
$undo    = function( $kind = '' ) { return array_values( array_filter( array_keys( $GLOBALS['opt'] ), function( $k ) use ( $kind ) { return 0 === strpos( $k, 'digitalisimo_seo_redirect_undo_' . $kind ); } ) ); };
$history = function() use ( $undo ) { return array_map( function( $k ) { return $GLOBALS['opt'][ $k ]; }, $undo() ); };
/** Posición de la primera (o la última) marca de `seq` que empieza por $prefix; -1 si no hay. */
function seq_at( array $seq, $prefix, $last = false ) { $at = -1; foreach ( $seq as $i => $mark ) if ( 0 === strpos( $mark, $prefix ) ) { $at = $i; if ( ! $last ) break; } return $at; }

// 1. Las herramientas: definidas, con manage_options, entradas cerradas y en el servidor MCP del sitio.
$defs = $W::definitions();
foreach ( array( 'create-redirection', 'update-redirection', 'delete-redirection', 'revert-redirection' ) as $name ) {
	check( isset( $defs[ $name ] ), "Existe $name." );
	check( array( $W, 'can_manage' ) === $defs[ $name ][4] && false === $defs[ $name ][2]['additionalProperties'], "Permiso manage_options y entrada cerrada: $name" );
	check( false === $defs[ $name ][5]['readonly'], "Anotada como escritura: $name" );
}
$up = $defs['update-redirection'][2]['properties'];
foreach ( array( 'id', 'source', 'new_source', 'comparison', 'target', 'code', 'status', 'dry_run' ) as $key ) check( isset( $up[ $key ] ), "update-redirection acepta $key." );
check( array( 301, 302, 307, 410, 451 ) === $up['code']['enum'] && array( 'active', 'inactive' ) === $up['status']['enum'] && array( 'exact', 'start', 'end', 'contains', 'regex' ) === $up['comparison']['enum'], 'Códigos, estados y comparaciones como enum.' );
check( array( 'id' ) === $defs['delete-redirection'][2]['required'] && true === $defs['delete-redirection'][5]['destructive'], 'delete-redirection pide id y es destructiva.' );
check( array( 'change_id' ) === $defs['revert-redirection'][2]['required'] && isset( $defs['revert-redirection'][2]['properties']['force'] ), 'revert-redirection pide change_id y admite force.' );
check( array( 'error', 'update', 'return' ) === ( $defs['create-redirection'][2]['properties']['if_exists']['enum'] ?? null ), 'create-redirection admite if_exists.' );
$get = $A::definitions()['get-redirections'][2]['properties'];
foreach ( array( 'page', 'per_page', 'id', 'search', 'status', 'code' ) as $key ) check( isset( $get[ $key ] ), "get-redirections acepta $key." );
check( 100 === $get['per_page']['maximum'], 'per_page tope de 100.' );
$tools = $A::server_tools( array() );
foreach ( array( 'get-redirections', 'create-redirection', 'update-redirection', 'delete-redirection', 'revert-redirection' ) as $name ) check( in_array( 'digitalisimo-seo/' . $name, $tools, true ), "En el servidor MCP del sitio: $name" );
$W::register();
$reg = $GLOBALS['registered']['digitalisimo-seo/update-redirection'] ?? array();
check( true === ( $reg['meta']['digitalisimo']['dry_run'] ?? null ) && true === ( $reg['meta']['mcp']['public'] ?? null ), 'update-redirection anuncia la simulación (la bitácora no anota un dry_run) y es pública en MCP.' );
check( \Digitalisimo\Elements\Mcp\Write_Log::is_read_call( array( 'id' => 1, 'dry_run' => true ), \Digitalisimo\Elements\Mcp\Write_Log::declared_reads( $reg )['dry_run'] ), 'Un dry_run de update-redirection no entra en la bitácora.' );

// 2. Crear y crear repetido con cada if_exists.
$c = $W::create_redirection( array( 'source' => '/vieja/', 'target' => '/nueva/' ) );
check( is_array( $c ) && true === $c['created'] && $c['id'] > 0, 'Crea la regla: ' . json_encode( $c ) );
$id1 = (int) $c['id'];
check( '/nueva/' === $row( $id1 )['url_to'] && 301 === (int) $row( $id1 )['header_code'] && 'active' === $row( $id1 )['status'] && 'vieja' === $pat( $id1 )[0]['pattern'], 'Guardada con 301 y activa.' );
check( '/vieja' === ( $c['rule']['source'] ?? '' ) && '/nueva/' === ( $c['rule']['target'] ?? '' ), 'Responde la regla creada.' );
$e = $W::create_redirection( array( 'source' => '/vieja', 'target' => '/otra/' ) );
check( 'digitalisimo_seo_redirect_exists' === code_of( $e ), 'Con el origen ocupado, por defecto responde error: ' . code_of( $e ) );
check( $id1 === (int) ( $e->get_error_data()['id'] ?? 0 ) && '/nueva/' === ( $e->get_error_data()['existing']['target'] ?? '' ) && false !== strpos( $e->get_error_message(), '#' . $id1 ), 'El error trae el id y los datos de la existente.' );
check( '/nueva/' === $row( $id1 )['url_to'] && 1 === count( $db->rows ), 'Y no cambia ni crea nada.' );
$r = $W::create_redirection( array( 'source' => '/vieja/', 'target' => '/otra/', 'if_exists' => 'return' ) );
check( is_array( $r ) && $id1 === $r['id'] && false === $r['created'] && '/nueva/' === $r['rule']['target'] && '/nueva/' === $row( $id1 )['url_to'], 'if_exists return: devuelve la existente sin cambiarla.' );
$tick();
$u = $W::create_redirection( array( 'source' => '/VIEJA/', 'target' => '/otra/', 'if_exists' => 'update' ) );
check( is_array( $u ) && $id1 === $u['id'] && false === $u['created'] && true === $u['updated'] && is_string( $u['change_id'] ) && '/otra/' === $row( $id1 )['url_to'] && 1 === count( $db->rows ), 'if_exists update: cambia la existente y devuelve change_id: ' . json_encode( $u ) );
$u2 = $W::create_redirection( array( 'source' => '/vieja/', 'target' => '/otra/', 'if_exists' => 'update' ) );
check( is_array( $u2 ) && false === $u2['updated'] && null === $u2['change_id'], 'if_exists update sin nada distinto: no cambia ni deja historial.' );

// 3. Actualizar destino, código, estado y patrón; por id o por source.
$tick();
$t = $W::update_redirection( array( 'id' => $id1, 'target' => '/destino-final/' ) );
check( is_array( $t ) && is_string( $t['change_id'] ) && array( 'target' ) === $t['changed'] && '/otra/' === $t['before']['target'] && '/destino-final/' === $t['after']['target'] && '/destino-final/' === $row( $id1 )['url_to'], 'Cambia el destino por id: ' . json_encode( $t ) );
$k = $W::update_redirection( array( 'source' => '/vieja/', 'code' => 302 ) );
check( is_array( $k ) && 302 === (int) $row( $id1 )['header_code'] && array( 'code' ) === $k['changed'], 'Cambia el código por source.' );
$s = $W::update_redirection( array( 'id' => $id1, 'status' => 'inactive' ) );
check( is_array( $s ) && 'inactive' === $row( $id1 )['status'] && ! $active( $id1 ), 'Desactiva la regla y sale del índice del sitio.' );
$W::update_redirection( array( 'id' => $id1, 'status' => 'active' ) );
check( 'active' === $row( $id1 )['status'] && $active( $id1 ), 'La vuelve a activar.' );
$n = $W::update_redirection( array( 'id' => $id1, 'new_source' => '/antigua/' ) );
check( is_array( $n ) && 'antigua' === $pat( $id1 )[0]['pattern'] && 'exact' === $pat( $id1 )[0]['comparison'] && array( 'source' ) === $n['changed'], 'Cambia el origen.' );
$W::update_redirection( array( 'id' => $id1, 'comparison' => 'start' ) );
check( 'antigua' === $pat( $id1 )[0]['pattern'] && 'start' === $pat( $id1 )[0]['comparison'], 'Cambia la comparación.' );
$x = $W::update_redirection( array( 'id' => $id1, 'new_source' => '^antigua/(\d+)$', 'comparison' => 'regex', 'target' => '/articulo/$1' ) );
check( is_array( $x ) && '^antigua/(\d+)$' === $pat( $id1 )[0]['pattern'] && 'regex' === $pat( $id1 )[0]['comparison'] && '/articulo/$1' === $row( $id1 )['url_to'], 'Pasa a expresión regular con captura en el destino: ' . json_encode( $x ) );
$bad = $W::update_redirection( array( 'id' => $id1, 'new_source' => '(abc' ) );
check( 'digitalisimo_seo_redirect_source' === code_of( $bad ) && '^antigua/(\d+)$' === $pat( $id1 )[0]['pattern'], 'Una regex rota se rechaza y no se escribe nada.' );
$g = $W::update_redirection( array( 'id' => $id1, 'code' => 410 ) );
check( is_array( $g ) && 410 === (int) $row( $id1 )['header_code'] && '' === $row( $id1 )['url_to'], '410 sin destino: el destino se quita.' );
check( 'digitalisimo_seo_redirect_target' === code_of( $W::update_redirection( array( 'id' => $id1, 'code' => 451, 'target' => '/x/' ) ) ), '451 con destino se rechaza.' );
check( 'digitalisimo_seo_redirect_target' === code_of( $W::update_redirection( array( 'id' => $id1, 'code' => 301 ) ) ) && 410 === (int) $row( $id1 )['header_code'], 'Volver a 301 sin destino se rechaza.' );
check( 'digitalisimo_seo_redirect_target' === code_of( $W::update_redirection( array( 'id' => $id1, 'code' => 301, 'target' => 'javascript:alert(1)' ) ) ), 'Un destino con otro esquema se rechaza.' );
$W::update_redirection( array( 'id' => $id1, 'code' => 301, 'target' => '/articulo/$1' ) );
check( 301 === (int) $row( $id1 )['header_code'] && '/articulo/$1' === $row( $id1 )['url_to'], 'Vuelve a 301 con destino.' );
check( 'digitalisimo_seo_redirect_status' === code_of( $W::update_redirection( array( 'id' => $id1, 'status' => 'borrada' ) ) ), 'Un estado desconocido se rechaza.' );
check( 'digitalisimo_seo_redirect_empty' === code_of( $W::update_redirection( array( 'id' => $id1 ) ) ), 'Sin nada que cambiar: error que lo dice.' );
check( 'digitalisimo_seo_redirect_not_found' === code_of( $W::update_redirection( array( 'id' => 999, 'target' => '/x/' ) ) ), 'Un id que no existe: no encontrada.' );
check( 'digitalisimo_seo_redirect_not_found' === code_of( $W::update_redirection( array( 'source' => '/no-existe/', 'target' => '/x/' ) ) ), 'Un origen que nadie tiene: no encontrada.' );
check( 'digitalisimo_seo_redirect_pick' === code_of( $W::update_redirection( array( 'target' => '/x/' ) ) ), 'Sin id ni source: error.' );
$same = $W::update_redirection( array( 'id' => $id1, 'target' => '/articulo/$1' ) );
check( is_array( $same ) && null === $same['change_id'] && array() === $same['changed'], 'El mismo valor no registra cambio.' );
$before_dry = $row( $id1 ); $count_h = count( $history() );
$dry = $W::update_redirection( array( 'id' => $id1, 'target' => '/simulado/$1', 'dry_run' => true ) );
check( is_array( $dry ) && true === $dry['dry_run'] && '/simulado/$1' === $dry['after']['target'] && $before_dry === $row( $id1 ) && $count_h === count( $history() ), 'dry_run valida y responde sin escribir ni dejar historial: ' . json_encode( $dry ) );
check( 'digitalisimo_seo_redirect_source' === code_of( $W::update_redirection( array( 'id' => $id1, 'new_source' => '(abc', 'dry_run' => true ) ) ), 'dry_run también valida.' );

// Varias reglas con el mismo origen (comparaciones distintas): error con sus id. Varias fuentes en una regla.
$amb1 = $W::create_redirection( array( 'source' => 'amb', 'comparison' => 'contains', 'target' => '/x1/' ) );
$amb2 = $W::create_redirection( array( 'source' => '/amb/', 'target' => '/x2/' ) );
$amb  = $W::update_redirection( array( 'source' => '/amb/', 'target' => '/x3/' ) );
check( 'digitalisimo_seo_redirect_ambiguous' === code_of( $amb ) && array( $amb1['id'], $amb2['id'] ) == array_values( array_intersect( array( $amb1['id'], $amb2['id'] ), (array) ( $amb->get_error_data()['ids'] ?? array() ) ) ) && false !== strpos( $amb->get_error_message(), '#' . $amb1['id'] ), 'Un origen de varias reglas: error que lista los id.' );
check( is_array( $W::update_redirection( array( 'id' => $amb2['id'], 'source' => '/amb/', 'target' => '/x3/' ) ) ) && '/x3/' === $row( $amb2['id'] )['url_to'] && '/x1/' === $row( $amb1['id'] )['url_to'], 'Con id y source, cambia sólo esa.' );
$multi = $R::save( array( 'sources' => array( array( 'pattern' => 'm1', 'comparison' => 'exact' ), array( 'pattern' => 'm2', 'comparison' => 'exact' ) ), 'url_to' => '/m-destino/', 'header_code' => 301 ) );
check( 'digitalisimo_seo_redirect_many_sources' === code_of( $W::update_redirection( array( 'id' => $multi, 'new_source' => '/m3/' ) ) ), 'Una regla con varios orígenes no cambia el origen por id.' );
$W::update_redirection( array( 'source' => '/m2/', 'new_source' => '/m3/' ) );
check( array( 'm1', 'm3' ) === array_column( $pat( $multi ), 'pattern' ), 'Por source cambia sólo ese origen.' );

// 4. Bucles, cadenas y dominios ajenos.
$a = $W::create_redirection( array( 'source' => '/a/', 'target' => '/b/' ) );
$b = $W::create_redirection( array( 'source' => '/b/', 'target' => '/c/' ) );
check( is_array( $b ) && true === $b['created'] && in_array( $a['id'], $b['warnings'][0]['ids'] ?? array(), true ), 'Una regla a cuyo origen ya llega otra se crea con aviso de cadena: ' . json_encode( $b ) );
check( 'digitalisimo_seo_redirect_loop' === code_of( $W::update_redirection( array( 'id' => $b['id'], 'target' => '/a/' ) ) ) && '/c/' === $row( $b['id'] )['url_to'], 'A→B y B→A: bucle rechazado.' );
check( 'digitalisimo_seo_redirect_loop' === code_of( $W::update_redirection( array( 'id' => $a['id'], 'target' => '/a/' ) ) ), 'Destino igual al origen: bucle rechazado.' );
check( 'digitalisimo_seo_redirect_loop' === code_of( $W::create_redirection( array( 'source' => 'blog', 'comparison' => 'start', 'target' => '/blog/nuevo/' ) ) ), 'Un prefijo que cumple su propio destino: bucle rechazado.' );
$ch = $W::create_redirection( array( 'source' => '/x/', 'target' => '/b/' ) );
check( 'digitalisimo_seo_redirect_chain' === code_of( $ch ) && '/c/' === ( $ch->get_error_data()['suggested_target'] ?? '' ), 'Un destino que ya redirige: cadena rechazada con el destino final sugerido.' );
check( 'digitalisimo_seo_redirect_chain' === code_of( $W::update_redirection( array( 'id' => $amb1['id'], 'target' => '/b/' ) ) ), 'Lo mismo al cambiar el destino.' );
$R::save( array( 'sources' => array( array( 'pattern' => 'vivo', 'comparison' => 'exact' ) ), 'url_to' => '/otra-pagina/', 'header_code' => 301, 'origin' => 'slug' ) );
check( 'digitalisimo_seo_redirect_chain' === code_of( $W::create_redirection( array( 'source' => '/z/', 'target' => '/vivo/' ) ) ), 'Una regla de cambio de enlace cuenta como cadena si la dirección ya no existe.' );
$GLOBALS['alive'] = array( 'vivo' );
check( true === ( $W::create_redirection( array( 'source' => '/z/', 'target' => '/vivo/' ) )['created'] ?? false ), 'Si la dirección vuelve a existir, esa regla no se aplica y no es cadena.' );
check( 'digitalisimo_seo_redirect_domain' === code_of( $W::create_redirection( array( 'source' => '^go/(.+)$', 'comparison' => 'regex', 'target' => 'https://$1/' ) ) ), 'Una captura que pondría el dominio se rechaza.' );
check( 'digitalisimo_seo_redirect_domain' === code_of( $W::update_redirection( array( 'id' => $id1, 'target' => 'https://$1/x' ) ) ), 'También al cambiar el destino.' );
check( true === ( $W::create_redirection( array( 'source' => '^sub/([a-z]+)/$', 'comparison' => 'regex', 'target' => 'https://$1.cliente.test/' ) )['created'] ?? false ), 'Una captura que sólo pone un subdominio del dominio fijo se admite.' );
check( 'digitalisimo_seo_redirect_exists' === code_of( $W::update_redirection( array( 'id' => $b['id'], 'new_source' => '/a/' ) ) ) && 'b' === $pat( $b['id'] )[0]['pattern'], 'Un origen que ya tiene otra regla se rechaza.' );
$risky = $R::save( array( 'sources' => array( array( 'pattern' => '^viejo/(.+)$', 'comparison' => 'regex' ) ), 'url_to' => 'https://$1/', 'header_code' => 301 ) );
check( is_array( $W::update_redirection( array( 'id' => $risky, 'status' => 'inactive' ) ) ) && 'inactive' === $row( $risky )['status'], 'Una regla vieja con un destino que hoy se rechazaría se puede desactivar.' );
check( 'digitalisimo_seo_redirect_domain' === code_of( $W::update_redirection( array( 'id' => $risky, 'status' => 'active' ) ) ) && 'inactive' === $row( $risky )['status'], 'Pero no volver a activar sin corregir el destino.' );
check( 'digitalisimo_seo_redirect_target' === code_of( $W::create_redirection( array( 'source' => '/gone/', 'code' => 410, 'target' => '/x/' ) ) ), 'Crear 410 con destino se rechaza.' );
check( true === ( $W::create_redirection( array( 'source' => '/gone/', 'code' => 410 ) )['created'] ?? false ), 'Crear 410 sin destino se admite.' );
check( 'digitalisimo_seo_redirect_chain' === code_of( $W::create_redirection( array( 'source' => '/hacia-gone/', 'target' => '/gone/' ) ) ), 'Un destino que responde 410 se rechaza.' );

// 5. Borrar y revertir.
$r1 = $W::create_redirection( array( 'source' => '/r1/', 'target' => '/r1-destino/' ) )['id'];
$tick();
$orig = $row( $r1 );
$tick();
$up1 = $W::update_redirection( array( 'id' => $r1, 'target' => '/r1-nuevo/', 'code' => 302 ) );
$db->rows[ $r1 ]['hits'] = 9; $db->rows[ $r1 ]['last_accessed'] = '2026-12-01 10:00:00';
$rev = $W::revert_redirection( array( 'change_id' => $up1['change_id'] ) );
check( is_array( $rev ) && '/r1-destino/' === $row( $r1 )['url_to'] && 301 === (int) $row( $r1 )['header_code'] && $orig['updated'] === $row( $r1 )['updated'] && $orig['sources'] === $row( $r1 )['sources'], 'Revertir un update deja la regla como estaba: ' . json_encode( $rev ) );
check( 9 === (int) $row( $r1 )['hits'] && '2026-12-01 10:00:00' === $row( $r1 )['last_accessed'], 'Las visitas de después se conservan (no son un cambio).' );
check( 'digitalisimo_seo_redirect_reverted' === code_of( $W::revert_redirection( array( 'change_id' => $up1['change_id'] ) ) ), 'Un cambio ya deshecho no se deshace dos veces.' );
check( 'digitalisimo_seo_redirect_change' === code_of( $W::revert_redirection( array( 'change_id' => 'red_noexiste' ) ) ) && 'digitalisimo_seo_redirect_change' === code_of( $W::revert_redirection( array( 'change_id' => '../x' ) ) ), 'Un change_id desconocido o inválido: error.' );
// Conflicto: cambió después.
$tick(); $c1 = $W::update_redirection( array( 'id' => $r1, 'target' => '/r1-a/' ) );
$tick(); $W::update_redirection( array( 'id' => $r1, 'target' => '/r1-b/' ) );
$conf = $W::revert_redirection( array( 'change_id' => $c1['change_id'] ) );
check( 'digitalisimo_seo_redirect_conflict' === code_of( $conf ) && '/r1-b/' === $row( $r1 )['url_to'] && in_array( 'target', (array) ( $conf->get_error_data()['conflicts'] ?? array() ), true ), 'Si la regla cambió después, no deshace nada y dice qué cambió.' );
$forced = $W::revert_redirection( array( 'change_id' => $c1['change_id'], 'force' => true ) );
check( is_array( $forced ) && '/r1-destino/' === $row( $r1 )['url_to'] && in_array( 'target', $forced['forced_over'], true ), 'Con force vuelve a como estaba antes de ese cambio.' );
// Borrar con copia completa y volver a ponerla igual, con su id.
$r2 = $W::create_redirection( array( 'source' => '/r2/', 'target' => '/r2-destino/' ) )['id'];
$db->rows[ $r2 ]['hits'] = 41; $db->rows[ $r2 ]['last_accessed'] = '2026-11-30 08:00:00'; $db->rows[ $r2 ]['category'] = 'Campaña'; $db->rows[ $r2 ]['created'] = '2026-01-02 03:04:05'; $db->rows[ $r2 ]['import_key'] = 'yoast:5';
$snapshot = $row( $r2 );
$del = $W::delete_redirection( array( 'id' => $r2 ) );
check( is_array( $del ) && is_string( $del['change_id'] ) && null === $row( $r2 ) && ! $active( $r2 ) && $r2 === $del['deleted']['id'] && '/r2-destino/' === $del['deleted']['target'], 'Borra la regla y responde lo borrado con change_id.' );
check( 'digitalisimo_seo_redirect_not_found' === code_of( $W::delete_redirection( array( 'id' => $r2 ) ) ), 'Borrar otra vez: no encontrada.' );
$back = $W::revert_redirection( array( 'change_id' => $del['change_id'] ) );
check( is_array( $back ) && $snapshot == $row( $r2 ) && $active( $r2 ), 'Revertir un borrado la vuelve a poner exactamente igual (id, visitas, fechas, categoría): ' . json_encode( $row( $r2 ) ) );
// Un origen ocupado después del borrado nunca se duplica, ni con force.
$r3  = $W::create_redirection( array( 'source' => '/r3/', 'target' => '/r3-destino/' ) )['id'];
$d3  = $W::delete_redirection( array( 'id' => $r3 ) );
$new = $W::create_redirection( array( 'source' => '/r3/', 'target' => '/r3-otro/' ) )['id'];
check( 'digitalisimo_seo_redirect_exists' === code_of( $W::revert_redirection( array( 'change_id' => $d3['change_id'] ) ) ) && 'digitalisimo_seo_redirect_exists' === code_of( $W::revert_redirection( array( 'change_id' => $d3['change_id'], 'force' => true ) ) ) && null === $row( $r3 ) && '/r3-otro/' === $row( $new )['url_to'], 'Si otra regla ocupó el origen, el borrado no se deshace (ni con force).' );
// Revertir un update de una regla borrada después.
$r4 = $W::create_redirection( array( 'source' => '/r4/', 'target' => '/r4-destino/' ) )['id'];
$u4 = $W::update_redirection( array( 'id' => $r4, 'target' => '/r4-nuevo/' ) );
$W::delete_redirection( array( 'id' => $r4 ) );
check( 'digitalisimo_seo_redirect_gone' === code_of( $W::revert_redirection( array( 'change_id' => $u4['change_id'] ) ) ), 'Deshacer el cambio de una regla que ya no existe: lo dice.' );

// 6. Paginación y filtros, sin cortar.
$db->rows = array();
for ( $i = 1; $i <= 120; $i++ ) $R::save( array( 'sources' => array( array( 'pattern' => 'p-' . $i, 'comparison' => 'exact' ) ), 'url_to' => '/destino-' . $i . '/', 'header_code' => 0 === $i % 3 ? 302 : 301, 'status' => 0 === $i % 5 ? 'inactive' : 'active' ), 0, false );
$p1 = $A::get_redirections( array() );
check( 120 === $p1['total'] && 3 === $p1['pages'] && 1 === $p1['page'] && 50 === $p1['per_page'] && 50 === count( $p1['redirections'] ), 'Por defecto 50 por página, con total y pages: ' . json_encode( array_diff_key( $p1, array( 'redirections' => 1 ) ) ) );
$first = $p1['redirections'][0];
foreach ( array( 'id', 'source', 'comparison', 'target', 'code', 'status', 'hits', 'created', 'updated', 'last_accessed' ) as $key ) check( array_key_exists( $key, $first ), "Cada regla trae $key." );
check( '/p-120' === $first['source'] && 'exact' === $first['comparison'] && '/destino-120/' === $first['target'] && 302 === $first['code'] && 'inactive' === $first['status'] && 0 === $first['hits'], 'De la más nueva a la más antigua, con sus datos: ' . json_encode( $first ) );
$all = array();
for ( $page = 1; $page <= 3; $page++ ) foreach ( $A::get_redirections( array( 'page' => $page ) )['redirections'] as $item ) $all[] = $item['id'];
check( 120 === count( array_unique( $all ) ), 'Recorriendo las páginas se ven todas, sin repetir.' );
check( 20 === count( $A::get_redirections( array( 'page' => 3 ) )['redirections'] ) && array() === $A::get_redirections( array( 'page' => 9 ) )['redirections'] && 120 === $A::get_redirections( array( 'page' => 9 ) )['total'], 'La última página trae el resto; una página de más, ninguna.' );
check( 100 === $A::get_redirections( array( 'per_page' => 500 ) )['per_page'] && 100 === count( $A::get_redirections( array( 'per_page' => 500 ) )['redirections'] ), 'per_page tope de 100.' );
check( 10 === count( $A::get_redirections( array( 'limit' => 10 ) )['redirections'] ), 'limit sigue valiendo como per_page.' );
$one = $A::get_redirections( array( 'id' => $first['id'] ) );
check( 1 === $one['total'] && $first['id'] === $one['redirections'][0]['id'], 'Filtro por id.' );
check( 11 === $A::get_redirections( array( 'search' => '/p-11/' ) )['total'], 'search busca en el origen (p-11 y p-110…119).' );
check( 1 === $A::get_redirections( array( 'search' => 'destino-7/' ) )['total'], 'search busca en el destino.' );
check( 24 === $A::get_redirections( array( 'status' => 'inactive' ) )['total'] && 96 === $A::get_redirections( array( 'status' => 'active' ) )['total'], 'Filtro por estado.' );
check( 40 === $A::get_redirections( array( 'code' => 302 ) )['total'] && 8 === $A::get_redirections( array( 'code' => 302, 'status' => 'inactive' ) )['total'], 'Filtro por código, también combinado.' );
$pct = $A::get_redirections( array( 'search' => 'deals%d' ) );
check( is_array( $pct ) && 0 === $pct['total'] && array() === $pct['redirections'], 'Un % en la búsqueda se busca tal cual y no rompe la consulta.' );
$long = $R::save( array( 'sources' => array( array( 'pattern' => 'larga', 'comparison' => 'exact' ) ), 'url_to' => '/' . str_repeat( 'segmento-largo/', 120 ), 'header_code' => 301 ) );
check( '/' . str_repeat( 'segmento-largo/', 120 ) === $A::get_redirections( array( 'id' => $long ) )['redirections'][0]['target'], 'Nada se recorta.' );

// 7. Permisos: sin manage_options, error y nada escrito.
$GLOBALS['caps'] = array( 'edit_posts' );
$rows_before = $db->rows; $opt_before = $GLOBALS['opt'];
check( false === $W::can_manage() && false === $A::can_manage(), 'Sin manage_options no pasa el permiso.' );
foreach ( array( 'create_redirection' => array( 'source' => '/sin/', 'target' => '/permiso/' ), 'update_redirection' => array( 'id' => $long, 'target' => '/y/' ), 'delete_redirection' => array( 'id' => $long ), 'revert_redirection' => array( 'change_id' => 'red_x' ) ) as $fn => $in ) check( 'digitalisimo_seo_forbidden' === code_of( $W::$fn( $in ) ), "Sin capacidad, $fn responde error." );
check( 'digitalisimo_seo_forbidden' === code_of( $A::get_redirections( array() ) ), 'Sin capacidad, get-redirections responde error.' );
check( $rows_before === $db->rows && $opt_before === $GLOBALS['opt'], 'Y no se escribe nada.' );
$GLOBALS['caps'] = null;

// 8. Bitácora sin valores sensibles.
$sec = $W::update_redirection( array( 'id' => $long, 'target' => 'https://usuario:clave123@cliente.test/promo/?token=abc123secreto&utm_source=x' ) );
check( is_array( $sec ), 'Acepta el destino: ' . code_of( $sec ) );
$log  = get_option( $W::LOG );
$last = end( $log );
check( 'redirects' === $last['part'] && 'update-redirection' === $last['ability'] && $long === $last['id'], 'Queda en el registro de cambios de SEO, parte Redirecciones.' );
$text = json_encode( $log );
check( false === strpos( $text, 'abc123secreto' ) && false === strpos( $text, 'clave123' ) && false !== strpos( $text, 'utm_source=x' ), 'El registro no guarda contraseñas de la URL ni valores de parámetros secretos: ' . json_encode( $last ) );
$W::delete_redirection( array( 'id' => $long ) );
check( false === strpos( json_encode( get_option( $W::LOG ) ), 'abc123secreto' ), 'Tampoco al borrar.' );
$object = \Digitalisimo\Elements\Mcp\Write_Log::object_of( array( 'id' => $long, 'target' => 'https://cliente.test/?token=abc123secreto', 'source' => '/x/', 'new_source' => '/y/' ) );
check( array( 'id' => $long ) === $object, 'La bitácora del MCP sólo anota el id de la regla: ' . json_encode( $object ) );
check( array( 'change_id' => 'red_0123abcd' ) === \Digitalisimo\Elements\Mcp\Write_Log::object_of( array( 'change_id' => 'red_0123abcd', 'force' => true ) ), 'Y el change_id del deshacer.' );
foreach ( $history() as $entry ) check( ! isset( $entry['token'] ) && ! isset( $entry['password'] ), 'El historial no guarda contraseñas de aplicación.' );

// 9. Revisión crítica del 2026-12-01.
$db->rows = array();
// 9.1 Candado (GET_LOCK) alrededor del respaldo, la escritura y el índice; ocupado → nada escrito.
$k1 = $W::create_redirection( array( 'source' => '/k1/', 'target' => '/k1-destino/' ) )['id'];
$GLOBALS['seq'] = array();
$W::delete_redirection( array( 'id' => $k1 ) );
$seq = $GLOBALS['seq'];
$at  = array( seq_at( $seq, 'lock' ), seq_at( $seq, 'opt:digitalisimo_seo_redirect_undo_' ), seq_at( $seq, 'db:delete' ), seq_at( $seq, 'opt:digitalisimo_seo_redirect_index', true ), seq_at( $seq, 'unlock', true ) );
check( $at[0] >= 0 && $at[0] < $at[1] && $at[1] < $at[2] && $at[2] < $at[3] && $at[3] < $at[4], 'Candado → respaldo → borrado → índice → soltar: ' . json_encode( $seq ) );
$k2 = $W::create_redirection( array( 'source' => '/k2/', 'target' => '/k2-destino/' ) )['id'];
$db->lock = '0'; $rows_before = $db->rows; $undo_before = $undo();
foreach ( array( array( 'update_redirection', array( 'id' => $k2, 'target' => '/k2-otro/' ) ), array( 'delete_redirection', array( 'id' => $k2 ) ), array( 'create_redirection', array( 'source' => '/k3/', 'target' => '/k3-destino/' ) ), array( 'revert_redirection', array( 'change_id' => 'red_20261201000000_00000000' ) ) ) as $call ) check( 'digitalisimo_seo_redirect_busy' === code_of( $W::{$call[0]}( $call[1] ) ), "Con el candado ocupado, {$call[0]} responde que está ocupado." );
check( $rows_before === $db->rows && $undo_before === $undo(), 'Y no escribe nada.' );
$db->lock = null;
check( true === ( $W::create_redirection( array( 'source' => '/k4/', 'target' => '/k4-destino/' ) )['created'] ?? false ), 'Una base sin candados (SQLite) sigue funcionando.' );
$db->lock = '1=1'; // Lo que responde el SQLite de Playground a GET_LOCK.
check( true === ( $W::create_redirection( array( 'source' => '/k5/', 'target' => '/k5-destino/' ) )['created'] ?? false ), 'El SQLite de Playground («1=1») también.' );
$db->lock = '1';
// El nombre del candado es único por base de datos (en un mismo MySQL, muchos sitios comparten el prefijo wp_).
$db->lock_names = array();
$W::update_redirection( array( 'id' => $k2, 'target' => '/k2-a/' ) );
$db->dbname = 'cliente_dos';
$W::update_redirection( array( 'id' => $k2, 'target' => '/k2-b/' ) );
$db->dbname = 'cliente_uno';
check( 2 === count( $db->lock_names ) && $db->lock_names[0] !== $db->lock_names[1] && strlen( $db->lock_names[0] ) <= 64, 'Dos bases con el mismo prefijo no comparten candado: ' . json_encode( $db->lock_names ) );

// 9.2 Respaldos de borrados aparte: 90 días, no se pierden tras muchos cambios; cuántos quedan.
$keep = $W::create_redirection( array( 'source' => '/conservar/', 'target' => '/conservar-destino/' ) )['id'];
$dk   = $W::delete_redirection( array( 'id' => $keep ) );
check( is_array( $dk ) && 90 === ( $dk['backups']['days'] ?? 0 ) && ( $dk['backups']['kept'] ?? 0 ) >= 1, 'El borrado dice cuántos respaldos quedan y por cuántos días: ' . json_encode( $dk['backups'] ?? null ) );
check( false !== strpos( $defs['delete-redirection'][1], '90 días' ) && false !== strpos( $W::definitions()['delete-redirection'][1], '90 días' ), 'La descripción dice cuánto se guarda la copia.' );
$busy = $W::create_redirection( array( 'source' => '/muchos/', 'target' => '/m-0/' ) )['id'];
for ( $i = 1; $i <= 150; $i++ ) $W::update_redirection( array( 'id' => $busy, 'target' => '/m-' . $i . '/' ) );
check( is_array( $W::revert_redirection( array( 'change_id' => $dk['change_id'] ) ) ) && null !== $row( $keep ), 'Un borrado sigue recuperable después de 150 cambios.' );
$old = 'digitalisimo_seo_redirect_undo_delete_red_20250101000000_abcdef01';
$GLOBALS['opt'][ $old ] = array( 'id' => 'red_20250101000000_abcdef01', 'kind' => 'delete', 'rule' => 1, 'before' => array( 'id' => 1 ), 'reverted' => 0 );
$W::delete_redirection( array( 'id' => $busy ) );
check( ! array_key_exists( $old, $GLOBALS['opt'] ), 'Los respaldos de borrados de más de 90 días se descartan.' );
$GLOBALS['opt'][ $old ] = array( 'id' => 'red_20250101000000_abcdef01', 'kind' => 'delete', 'rule' => 1, 'before' => array( 'id' => 1 ), 'reverted' => 0 );
$W::create_redirection( array( 'source' => '/poda/', 'target' => '/poda-destino/' ) );
check( ! array_key_exists( $old, $GLOBALS['opt'] ), 'Y también al crear o cambiar, no sólo al borrar.' );
check( false !== strpos( $W::definitions()['delete-redirection'][1], 'uno nuevo' ) && false !== strpos( $W::definitions()['revert-redirection'][1], 'al deshacer un borrado no' ), 'Las descripciones no prometen el mismo id ni undo_change_id al deshacer un borrado.' );

// 9.3 dry_run y force como cadenas o números; update y create no se anuncian idempotentes (REST usa POST con JSON).
$dr = $W::create_redirection( array( 'source' => '/dry/', 'target' => '/dry-a/' ) )['id'];
foreach ( array( 'true', '1', 1 ) as $flag ) { $res = $W::update_redirection( array( 'id' => $dr, 'target' => '/dry-b/', 'dry_run' => $flag ) ); check( is_array( $res ) && true === ( $res['dry_run'] ?? null ) && '/dry-a/' === $row( $dr )['url_to'], 'dry_run ' . json_encode( $flag ) . ' no escribe.' ); }
check( false === $defs['update-redirection'][5]['idempotent'] && false === $defs['create-redirection'][5]['idempotent'], 'update-redirection y create-redirection no se anuncian idempotentes.' );

// 9.4 Una escritura que falla responde error, no deja respaldo suelto y nunca borra sin respaldo releído.
$f = $W::create_redirection( array( 'source' => '/falla/', 'target' => '/falla-a/' ) )['id'];
$n = count( $undo() );
$db->fail = 'update'; $res = $W::update_redirection( array( 'id' => $f, 'target' => '/falla-b/' ) ); $db->fail = '';
check( 'digitalisimo_seo_redirect_write' === code_of( $res ) && '/falla-a/' === $row( $f )['url_to'] && $n === count( $undo() ), 'Si la escritura falla: error y sin respaldo suelto.' );
$GLOBALS['fail_add'] = true; $res = $W::delete_redirection( array( 'id' => $f ) ); $GLOBALS['fail_add'] = false;
check( 'digitalisimo_seo_redirect_backup' === code_of( $res ) && null !== $row( $f ), 'Sin respaldo guardado y releído no se borra.' );
$db->fail = 'delete'; $res = $W::delete_redirection( array( 'id' => $f ) ); $db->fail = '';
check( 'digitalisimo_seo_redirect_write' === code_of( $res ) && null !== $row( $f ) && $n === count( $undo() ), 'Si el borrado falla: error y sin respaldo suelto.' );

// 9.5 Sólo se escriben las columnas que cambian.
$W::update_redirection( array( 'id' => $f, 'target' => '/falla-c/' ) );
$cols = array_keys( $db->last_update ); sort( $cols );
check( array( 'updated', 'url_to' ) === $cols, 'Cambiar el destino escribe sólo el destino y la fecha: ' . json_encode( $cols ) );

// 9.6 Deshacer: su propia entrada (también con force), ids reutilizados y aviso de bucles.
$v  = $W::create_redirection( array( 'source' => '/rv/', 'target' => '/rv-a/' ) )['id'];
$vu = $W::update_redirection( array( 'id' => $v, 'target' => '/rv-b/' ) );
$vr = $W::revert_redirection( array( 'change_id' => $vu['change_id'] ) );
check( is_array( $vr ) && is_string( $vr['undo_change_id'] ?? null ) && '/rv-a/' === $row( $v )['url_to'], 'Deshacer deja su propio change_id.' );
check( is_array( $W::revert_redirection( array( 'change_id' => $vr['undo_change_id'] ) ) ) && '/rv-b/' === $row( $v )['url_to'], 'Y se puede deshacer el deshacer.' );
$tick(); $f1 = $W::update_redirection( array( 'id' => $v, 'target' => '/rv-c/' ) );
$tick(); $W::update_redirection( array( 'id' => $v, 'target' => '/rv-d/' ) );
$ff = $W::revert_redirection( array( 'change_id' => $f1['change_id'], 'force' => 'true' ) );
check( is_array( $ff ) && '/rv-b/' === $row( $v )['url_to'] && is_string( $ff['undo_change_id'] ?? null ), 'force «true» vuelve atrás y anota su propia entrada: ' . code_of( $ff ) );
check( is_array( $W::revert_redirection( array( 'change_id' => $ff['undo_change_id'] ) ) ) && '/rv-d/' === $row( $v )['url_to'], 'Lo que force pisó se recupera.' );
// Un borrado cuyo id se reutilizó vuelve con un id nuevo, sin tocar la otra regla.
$hi = $W::create_redirection( array( 'source' => '/alto/', 'target' => '/alto-destino/' ) )['id'];
$dh = $W::delete_redirection( array( 'id' => $hi ) );
$db->auto = $hi - 1; $tick();
$other = $W::create_redirection( array( 'source' => '/otro-alto/', 'target' => '/x-alto/' ) )['id'];
check( $other === $hi, 'La prueba reutiliza el id.' );
$rh = $W::revert_redirection( array( 'change_id' => $dh['change_id'] ) );
check( is_array( $rh ) && $rh['id'] !== $hi && true === ( $rh['new_id'] ?? null ) && '/alto-destino/' === $row( $rh['id'] )['url_to'] && '/x-alto/' === $row( $hi )['url_to'], 'Borrado con id reutilizado: vuelve con id nuevo: ' . json_encode( is_array( $rh ) ? $rh : code_of( $rh ) ) );
// El cambio de una regla cuyo id ahora es de otra nunca se aplica, ni con force.
$u5  = $W::create_redirection( array( 'source' => '/u5/', 'target' => '/u5-a/' ) )['id'];
$u5c = $W::update_redirection( array( 'id' => $u5, 'target' => '/u5-b/' ) );
$W::delete_redirection( array( 'id' => $u5 ) );
$db->auto = $u5 - 1; $tick();
$reuse = $W::create_redirection( array( 'source' => '/reusado/', 'target' => '/reusado-a/' ) )['id'];
check( $reuse === $u5 && 'digitalisimo_seo_redirect_conflict' === code_of( $W::revert_redirection( array( 'change_id' => $u5c['change_id'], 'force' => true ) ) ) && '/reusado-a/' === $row( $u5 )['url_to'], 'Un id reutilizado por otra regla no se pisa, ni con force.' );
// Deshacer avisa si lo restaurado hace un bucle con lo de ahora.
$la = $W::create_redirection( array( 'source' => '/la/', 'target' => '/lb/' ) )['id'];
$lu = $W::update_redirection( array( 'id' => $la, 'target' => '/lc/' ) );
$R::save( array( 'sources' => array( array( 'pattern' => 'lb', 'comparison' => 'exact' ) ), 'url_to' => '/la/', 'header_code' => 301 ) );
$lr = $W::revert_redirection( array( 'change_id' => $lu['change_id'] ) );
check( is_array( $lr ) && '/lb/' === $row( $la )['url_to'] && in_array( 'digitalisimo_seo_redirect_loop', array_column( (array) ( $lr['warnings'] ?? array() ), 'code' ), true ), 'Deshacer avisa del bucle: ' . json_encode( is_array( $lr ) ? $lr : code_of( $lr ) ) );

// 9.7 Regex con «/» inicial: aviso; cambiar sólo la comparación no toca el patrón.
$sl = $W::create_redirection( array( 'source' => '^/blog/(.*)$', 'comparison' => 'regex', 'target' => '/noticias/$1' ) );
check( true === ( $sl['created'] ?? false ) && in_array( 'regex_slash', array_column( (array) ( $sl['warnings'] ?? array() ), 'code' ), true ), 'Una regex con «/» inicial avisa que nunca coincide.' );
$pcr = $W::create_redirection( array( 'source' => '/a%2520b/', 'target' => '/pc-destino/' ) );
$pc  = (int) ( $pcr['id'] ?? 0 );
check( $pc && 'a%20b' === $pat( $pc )[0]['pattern'], 'La prueba guarda a%20b: ' . json_encode( is_array( $pcr ) ? $pcr : code_of( $pcr ) ) );
$W::update_redirection( array( 'id' => $pc, 'comparison' => 'start' ) );
check( 'a%20b' === $pat( $pc )[0]['pattern'] && 'start' === $pat( $pc )[0]['comparison'], 'Cambiar sólo la comparación no vuelve a decodificar el patrón: ' . json_encode( $pat( $pc ) ) );
$ex  = $W::create_redirection( array( 'source' => '/exr/', 'target' => '/destino-x/' ) )['id'];
$exu = $W::update_redirection( array( 'id' => $ex, 'comparison' => 'regex' ) );
check( 'exr' === $pat( $ex )[0]['pattern'] && 'regex' === $pat( $ex )[0]['comparison'], 'Pasar a regex no le pone «/» delante: ' . json_encode( is_array( $exu ) ? $pat( $ex ) : code_of( $exu ) ) );

// 9.8 if_exists con varias reglas para el origen: error con sus id; con una regla de varios orígenes: aviso.
$d1 = $R::save( array( 'sources' => array( array( 'pattern' => 'dup', 'comparison' => 'exact' ) ), 'url_to' => '/dup-a/', 'header_code' => 301 ) );
$d2 = $R::save( array( 'sources' => array( array( 'pattern' => 'dup', 'comparison' => 'exact' ) ), 'url_to' => '/dup-b/', 'header_code' => 301 ) );
$de = $W::create_redirection( array( 'source' => '/dup/', 'target' => '/dup-c/', 'if_exists' => 'update' ) );
check( 'digitalisimo_seo_redirect_ambiguous' === code_of( $de ) && array( $d1, $d2 ) == ( $de->get_error_data()['ids'] ?? null ) && '/dup-a/' === $row( $d1 )['url_to'] && '/dup-b/' === $row( $d2 )['url_to'], 'Varias reglas con el origen: error con sus id y nada cambia.' );
$e2 = $W::create_redirection( array( 'source' => '/dup/', 'target' => '/dup-c/' ) );
check( 'digitalisimo_seo_redirect_exists' === code_of( $e2 ) && array( $d1, $d2 ) == ( $e2->get_error_data()['ids'] ?? null ), 'El error por defecto lista todas.' );
$R::save( array( 'sources' => array( array( 'pattern' => 'ms1', 'comparison' => 'exact' ), array( 'pattern' => 'ms2', 'comparison' => 'exact' ) ), 'url_to' => '/ms-a/', 'header_code' => 301 ) );
$mu = $W::create_redirection( array( 'source' => '/ms1/', 'target' => '/ms-b/', 'if_exists' => 'update' ) );
check( is_array( $mu ) && true === $mu['updated'] && in_array( 'many_sources', array_column( (array) ( $mu['warnings'] ?? array() ), 'code' ), true ), 'Una regla de varios orígenes: avisa que el cambio vale para todos.' );

echo "Redirecciones por MCP: crear, cambiar, borrar, deshacer, páginas, permisos y bitácora.\n";
