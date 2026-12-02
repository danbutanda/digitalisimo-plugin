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
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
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

/** La tabla de redirecciones en memoria: entiende sólo las consultas que escribe el motor (WHERE con AND, un grupo OR de LIKE). */
final class Fake_Wpdb {
	public $prefix = 'wp_', $insert_id = 0, $rows = array(), $auto = 0;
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
	public function get_var( $sql ) { return false !== strpos( $sql, 'COUNT(*)' ) ? count( $this->select( preg_replace( '/LIMIT .*$/', '', $sql ) ) ) : null; }
	public function insert( $table, $data ) {
		$id = isset( $data['id'] ) ? (int) $data['id'] : ++$this->auto;
		if ( isset( $this->rows[ $id ] ) ) return false;
		$this->auto = max( $this->auto, $id );
		$this->rows[ $id ] = array_merge( self::COLUMNS, $data, array( 'id' => (string) $id ) );
		$this->insert_id = $id;
		return 1;
	}
	public function update( $table, $data, $where ) { $id = (int) $where['id']; if ( ! isset( $this->rows[ $id ] ) ) return 0; $this->rows[ $id ] = array_merge( $this->rows[ $id ], $data ); return 1; }
	public function delete( $table, $where ) { $id = (int) $where['id']; if ( ! isset( $this->rows[ $id ] ) ) return 0; unset( $this->rows[ $id ] ); return 1; }
	public function query( $sql ) { return 0; }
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
$history = function() use ( $W ) { return (array) get_option( $W::REDIRECT_HISTORY, array() ); };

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

echo "Redirecciones por MCP: crear, cambiar, borrar, deshacer, páginas, permisos y bitácora.\n";
