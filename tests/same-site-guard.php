<?php
/**
 * Candado «mismo sitio» (includes/class-digitalisimo-same-site.php en Backups, Migración, Tools, Tienda y Seguridad).
 *
 * Incidente del 2026-11-20: con una caché de objetos persistente compartida entre dos cuentas del servidor y sin
 * WP_CACHE_KEY_SALT, «Migrar a DIGITALÍSIMO» en un sitio dejó las opciones del otro (home, siteurl, blogname,
 * active_plugins, site_icon). Aquí:
 *  - Estático: ningún wp_cache_flush() en el código propio (vaciar la caché global borra las claves de los otros sitios
 *    y los hace volver a llenar `alloptions`); las cinco copias son idénticas y cada plugin las carga.
 *  - Unidad: check() detecta una caché que da el `home` de otro sitio, y las invalidaciones nunca vacían la caché global.
 */
error_reporting( E_ALL );
$root     = dirname( __DIR__ );
$problems = array();
function ss_check( $ok, $message ) {
	if ( ! $ok ) $GLOBALS['problems'][] = $message;
}

/* ------------------------------------------------------------------ Estático */

$skip = array( '/digitalisimo-elements/elementor/', '/vendor/', '/node_modules/' );
$own  = array( 'digitalisimo-seo', 'digitalisimo-ia-tools', 'digitalisimo-hosting', 'digitalisimo-backups', 'digitalisimo-tools', 'digitalisimo-elements', 'digitalisimo-migration', 'digitalisimo-store', 'digitalisimo-security', 'digitalisimo-theme', 'digitalisimo-elements-installer' );
$calls = array();
foreach ( $own as $dir ) {
	if ( ! is_dir( $root . '/' . $dir ) ) continue;
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = str_replace( '\\', '/', (string) $file );
		if ( '.php' !== substr( $path, -4 ) ) continue;
		foreach ( $skip as $part ) if ( false !== strpos( $path, $part ) ) continue 2;
		$tokens = token_get_all( (string) file_get_contents( $path ) );
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || 'wp_cache_flush' !== strtolower( $tokens[ $i ][1] ) ) continue;
			// Lo que sigue: «(» es una llamada; lo de antes: `function`, `->` o `::` no son la función global.
			$next = $i + 1;
			while ( $next < $count && is_array( $tokens[ $next ] ) && T_WHITESPACE === $tokens[ $next ][0] ) $next++;
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) $prev--;
			$is_call = $next < $count && '(' === $tokens[ $next ];
			$method  = $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON ), true );
			if ( $is_call && ! $method ) $calls[] = substr( $path, strlen( $root ) + 1 ) . ':' . $tokens[ $i ][2];
		}
	}
}
// Única excepción: el candado, con la caché aislada por WP_CACHE_KEY_SALT o WP_REDIS_PREFIX (vaciarla sólo toca esta
// instalación).
$isolated = array();
foreach ( $calls as $i => $call ) {
	if ( 1 === preg_match( '#/includes/class-digitalisimo-same-site\.php:\d+$#', $call ) ) { $isolated[] = $call; unset( $calls[ $i ] ); }
}
ss_check( 5 === count( $isolated ), 'El candado debe vaciar la caché sólo en su rama aislada (una vez por copia): ' . implode( ', ', $isolated ) );
ss_check( false !== strpos( (string) file_get_contents( $root . '/digitalisimo-backups/includes/class-digitalisimo-same-site.php' ), "if ( self::selective_flush() && function_exists( 'wp_cache_flush' ) ) {" ), 'El vaciado del candado debe ir sólo con un vaciado selectivo de verdad (N4).' );
ss_check( ! $calls, 'Quedan llamadas a wp_cache_flush() (vacía la caché global, compartida con otros sitios): ' . implode( ', ', $calls ) );

$copies = array();
foreach ( array( 'digitalisimo-backups', 'digitalisimo-migration', 'digitalisimo-tools', 'digitalisimo-store', 'digitalisimo-security' ) as $dir ) {
	$path = $root . '/' . $dir . '/includes/class-digitalisimo-same-site.php';
	ss_check( is_file( $path ), "Falta la copia del candado en {$dir}." );
	$copies[ $dir ] = is_file( $path ) ? (string) file_get_contents( $path ) : '';
}
ss_check( 1 === count( array_unique( $copies ) ), 'Las copias de class-digitalisimo-same-site.php de Backups, Migración, Tools, Tienda y Seguridad deben ser idénticas.' );
$loaders = array(
	'digitalisimo-backups/digitalisimo-backups.php'     => "includes/class-digitalisimo-same-site.php",
	'digitalisimo-backups/includes/class-backups.php'   => "class-digitalisimo-same-site.php",
	'digitalisimo-migration/digitalisimo-migration.php' => "includes/class-digitalisimo-same-site.php",
	'digitalisimo-tools/digitalisimo-tools.php'         => "includes/class-digitalisimo-same-site.php",
	'digitalisimo-store/digitalisimo-store.php' => "includes/class-digitalisimo-same-site.php",
	'digitalisimo-security/digitalisimo-security.php' => "includes/class-digitalisimo-same-site.php",
);
foreach ( $loaders as $file => $needle ) ss_check( false !== strpos( (string) file_get_contents( $root . '/' . $file ), $needle ), "{$file} debe cargar el candado «mismo sitio»." );
$full = (string) file_get_contents( $root . '/digitalisimo-migration/includes/class-full.php' );
ss_check( 1 === preg_match( '/\$alien = self::alien\(\);\s*if \( \'\' !== \$alien \) \{\s*throw new Same_Site_Exception\( \$alien \);\s*\}\s*\$result = activate_plugin\(/', $full ), 'Migrar debe comprobar el candado justo antes de cada activate_plugin().' );
ss_check( false !== strpos( $full, "\$jobs::tick( max( 5, (int) floor( \$deadline - microtime( true ) ) ), (string) \$state['backup']['job'] );" ), 'Migrar debe conducir sólo su propio trabajo de respaldo (tick con su id).' );
ss_check( 3 === preg_match_all( '/self::assert_same_site\(\);\s*deactivate_plugins\(/', $full ) && 3 === substr_count( $full, 'deactivate_plugins(' ), 'Migrar debe comprobar el candado justo antes de cada deactivate_plugins().' );
ss_check( 1 === preg_match( '/self::assert_same_site\(\);\s*switch_theme\(/', $full ), 'Migrar debe comprobar el candado justo antes de switch_theme().' );
$switch = (string) file_get_contents( $root . '/digitalisimo-theme/inc/switch.php' );
ss_check( 1 === preg_match( '/\$alien = digitalisimo_theme_alien\(\);\s*if \( \'\' === \$alien \) \{\s*\$saved\s*= wp_update_custom_css_post\(/', $switch ), 'El tema debe comprobar el candado justo antes de wp_update_custom_css_post().' );
$access = (string) file_get_contents( $root . '/digitalisimo-backups/includes/restore/class-restore-access.php' );
ss_check( 1 === preg_match( '/self::restore_account\([^;]*\);\s*\} finally \{[^}]*self::forget_accounts\(/s', $access ), 'N5: cada restore_account() debe retirar de la caché las cuentas que reescribe (forget_accounts en finally).' );
// La vuelta atrás contesta el motivo por sitio (revisión adversarial H3 de Migrar): sigue capturando el candado por sitio.
ss_check( 1 === preg_match( '/catch \( Same_Site_Exception \$e \) \{\s*return (?:true|\'la caché de objetos estaba dando los datos de otro sitio)/', $full ), 'N6: al volver al tema en una red, la excepción del candado se captura por sitio.' );
$all_src = '';
foreach ( array( 'digitalisimo-backups/includes/class-backups.php', 'digitalisimo-backups/includes/class-digitalisimo-same-site.php' ) as $f ) $all_src .= (string) file_get_contents( $root . '/' . $f );
ss_check( false === strpos( $all_src, 'caduca solo' ), 'N1: ni el log ni el informe dicen «caduca solo» con la invalidación incompleta.' );
$service = (string) file_get_contents( $root . '/digitalisimo-backups/includes/trait-backups-service.php' );
ss_check( false !== strpos( $service, "self::restore_origin_problem( \$path, \$restored, \$args )" ), 'La restauración debe comprobar el origen del manifiesto (restore_origin_problem).' );
$relocate = (string) file_get_contents( $root . '/digitalisimo-backups/includes/class-backups-relocate.php' );
ss_check( false !== strpos( $relocate, "\$home = self::stored_url( 'home' );" ) && false === strpos( $relocate, "\$home = function_exists( 'get_option' ) ? (string) get_option( 'home' )" ), 'Relocate::describe() debe leer home/siteurl de la base, no de la caché.' );
$favicon = (string) file_get_contents( $root . '/digitalisimo-seo/includes/class-favicon.php' );
ss_check( false !== strpos( $favicon, 'return self::files_here();' ), 'El favicon sólo se publica si sus archivos están en este sitio.' );

/* ------------------------------------------------------------------ Unidad: check() e invalidaciones */

define( 'ABSPATH', sys_get_temp_dir() . '/' );
$GLOBALS['ss'] = array( 'ext' => true, 'db' => array( 'home' => 'https://plomerito.com', 'siteurl' => 'https://plomerito.com' ), 'cache' => array(), 'log' => array(), 'supports' => array() );
function wp_using_ext_object_cache() { return $GLOBALS['ss']['ext']; }
function wp_cache_get( $key, $group = '', $force = false ) { return $GLOBALS['ss']['cache'][ $group ][ $key ] ?? false; }
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['ss']['log'][] = "delete:{$group}:{$key}"; unset( $GLOBALS['ss']['cache'][ $group ][ $key ] ); return true; }
function wp_cache_supports( $feature ) { return in_array( $feature, $GLOBALS['ss']['supports'], true ); }
function wp_cache_flush_group( $group ) { $GLOBALS['ss']['log'][] = "flush_group:{$group}"; return true; }
function wp_cache_flush_runtime() { $GLOBALS['ss']['log'][] = 'flush_runtime'; return true; }
function wp_cache_flush() { $GLOBALS['ss']['log'][] = 'GLOBAL_FLUSH'; return true; }
function get_option( $name, $default = false ) {
	$all = $GLOBALS['ss']['cache']['options']['alloptions'] ?? array();
	return array_key_exists( $name, $all ) ? $all[ $name ] : ( $GLOBALS['ss']['db'][ $name ] ?? $default );
}
function is_multisite() { return false; }
final class SS_Wpdb {
	public $options = 'wp_options';
	public $posts = 'wp_posts';
	public $terms = 'wp_terms';
	public $comments = 'wp_comments';
	public $users = 'wp_users';
	public $queries = array();
	public $max = array( 'wp_posts' => 7, 'wp_users' => 1, 'wp_terms' => 0, 'wp_comments' => 0 );
	public $user_rows = array( array( 'ID' => 1, 'user_login' => 'admin', 'user_email' => 'a@plomerito.com', 'user_nicename' => 'admin' ) );
	public function prepare( $sql, ...$args ) { return str_replace( array( '%s', '%d' ), array( "'" . addslashes( (string) $args[0] ) . "'", (string) (int) $args[0] ), $sql ); }
	public function get_var( $sql ) {
		$this->queries[] = $sql;
		if ( preg_match( '/SELECT MAX\(`\w+`\) FROM (\w+)/', $sql, $m ) ) return $this->max[ $m[1] ] ?? 0;
		return preg_match( "/option_name = '([^']*)'/", $sql, $m ) ? ( $GLOBALS['ss']['db'][ $m[1] ] ?? null ) : null;
	}
	public function get_col( $sql ) { $this->queries[] = $sql; return false !== strpos( $sql, 'DISTINCT post_type' ) ? array( 'post', 'product' ) : array(); }
	public function get_row( $sql ) {
		if ( ! preg_match( "/WHERE ID = (\\d+)/", $sql, $m ) ) return null;
		foreach ( $this->user_rows as $row ) if ( (int) $row['ID'] === (int) $m[1] ) return (object) $row;
		return null;
	}
	public function get_results( $sql ) {
		$this->queries[] = $sql;
		if ( false !== strpos( $sql, ' WHERE ' ) ) return array(); // Segundo lote: no hay más.
		if ( false !== strpos( $sql, 'FROM wp_options' ) ) return array_map( function( $name ) { return (object) array( 'option_name' => $name ); }, array_keys( $GLOBALS['ss']['db'] ) );
		if ( false !== strpos( $sql, 'FROM wp_users' ) ) {
			$rows = $this->user_rows;
			if ( false !== strpos( $sql, ' DESC' ) ) usort( $rows, function( $a, $b ) { return (int) $b['ID'] - (int) $a['ID']; } );
			return array_map( function( $row ) { return (object) $row; }, $rows );
		}
		return array();
	}
}
$GLOBALS['wpdb'] = new SS_Wpdb();
require $root . '/digitalisimo-backups/includes/class-digitalisimo-same-site.php';

// Caché coherente con la base: bien.
$GLOBALS['ss']['cache']['options']['alloptions'] = array( 'home' => 'https://plomerito.com', 'siteurl' => 'https://plomerito.com', 'blogname' => 'Plomerito' );
ss_check( Digitalisimo_Same_Site::ok(), 'Una caché coherente con la base no debe bloquear.' );
// http/https o www no son otro sitio.
$GLOBALS['ss']['cache']['options']['alloptions']['home'] = 'http://www.plomerito.com/';
ss_check( Digitalisimo_Same_Site::ok(), 'http, www o la barra final no son otro sitio.' );
// La caché da el home de otro sitio (el incidente): falla, con el host y la sal.
$GLOBALS['ss']['cache']['options']['alloptions'] = array( 'home' => 'https://digitalisimo.lat', 'siteurl' => 'https://digitalisimo.lat', 'blogname' => 'DIGITALÍSIMO' );
$check = Digitalisimo_Same_Site::check();
ss_check( empty( $check['ok'] ) && 'digitalisimo.lat' === $check['foreign'], 'La caché con el home de otro sitio debe detectarse: ' . json_encode( $check ) );
$refusal = Digitalisimo_Same_Site::refusal( 'Migrar' );
ss_check( 0 === strpos( $refusal, 'La caché de objetos de este servidor está devolviendo datos de otro sitio (digitalisimo.lat); define WP_CACHE_KEY_SALT por sitio o usa una base de caché distinta, y vuelve a pulsar Migrar.' ), 'Mensaje del candado: ' . $refusal );
// Sólo el siteurl ajeno también cuenta.
$GLOBALS['ss']['cache']['options']['alloptions'] = array( 'home' => 'https://plomerito.com', 'siteurl' => 'https://digitalisimo.lat' );
ss_check( ! Digitalisimo_Same_Site::ok(), 'Un siteurl de otro sitio en la caché también debe bloquear.' );
// Sin caché externa no se compara (la de la petición sale de la base).
$GLOBALS['ss']['ext'] = false;
ss_check( Digitalisimo_Same_Site::ok(), 'Sin caché persistente no hay a quién culpar: no bloquea.' );
$GLOBALS['ss']['ext'] = true;
ss_check( ! Digitalisimo_Same_Site::salted(), 'Sin WP_CACHE_KEY_SALT ni WP_REDIS_PREFIX, la caché no tiene sal.' );
ss_check( Digitalisimo_Same_Site::own_url( 'https://www.plomerito.com/wp-cron.php' ) && ! Digitalisimo_Same_Site::own_url( 'https://digitalisimo.lat/wp-cron.php' ), 'own_url() reconoce sólo el host de la base.' );

// Invalidaciones: nunca la caché global compartida.
$GLOBALS['ss']['log'] = array();
Digitalisimo_Same_Site::invalidate( array( 'template', 'stylesheet' ) );
ss_check( in_array( 'delete:options:alloptions', $GLOBALS['ss']['log'], true ) && in_array( 'delete:options:template', $GLOBALS['ss']['log'], true ) && ! in_array( 'GLOBAL_FLUSH', $GLOBALS['ss']['log'], true ), 'invalidate() borra alloptions y las opciones nombradas, sin vaciar la caché: ' . implode( ', ', $GLOBALS['ss']['log'] ) );
$GLOBALS['ss']['cache']['options']['alloptions'] = array( 'home' => 'https://digitalisimo.lat', 'siteurl' => 'https://digitalisimo.lat' );
ss_check( false !== strpos( Digitalisimo_Same_Site::refusal( 'Migrar' ), 'vacía la caché de objetos de este sitio' ), 'El mensaje debe sugerir también vaciar la caché de este sitio (su propia caché vieja).' );

// A2/N1/N2 · Sin borrado por grupo ni vaciado selectivo: lo de antes del cambio de tablas (instantánea en archivo) y lo
// de ahora, exactamente; primero las claves exactas, después los rangos de mayor a menor, y reanudable.
$GLOBALS['ss']['cache']['options']['alloptions'] = array( 'home' => 'https://plomerito.com', 'siteurl' => 'https://plomerito.com' );
$GLOBALS['wpdb']->max = array( 'wp_posts' => 40, 'wp_users' => 9, 'wp_terms' => 3, 'wp_comments' => 2 );
$GLOBALS['wpdb']->user_rows = array( array( 'ID' => 1, 'user_login' => 'admin', 'user_email' => 'a@plomerito.com', 'user_nicename' => 'admin' ), array( 'ID' => 9, 'user_login' => 'intruso', 'user_email' => 'x@malo.test', 'user_nicename' => 'intruso' ) );
$GLOBALS['ss']['db']['opcion_nueva'] = 'x';
$file = sys_get_temp_dir() . '/ss-before-' . getmypid() . '.jsonl';
$before = Digitalisimo_Same_Site::snapshot_site( null, $file );
$lines = is_file( $file ) ? (string) file_get_contents( $file ) : '';
ss_check( 9 === $before['users_max'] && 40 === $before['sites'][1]['posts'] && ! isset( $before['users'] ) && ! isset( $before['sites'][1]['options'] ) && $file === $before['file'], 'snapshot_site() guarda en memoria sólo los identificadores mayores (N2): ' . json_encode( $before ) );
ss_check( false !== strpos( $lines, '["u","intruso","x@malo.test","intruso"]' ) && false !== strpos( $lines, '["o",1,"opcion_nueva"]' ), 'Las cuentas y las opciones de antes van al archivo: ' . $lines );
$first = strtok( $lines, "\n" );
ss_check( '["u","intruso","x@malo.test","intruso"]' === $first && strpos( $lines, '"admin"' ) < strpos( $lines, '["o",' ), 'F1: en el archivo, primero las cuentas de la más nueva a la más vieja y después las opciones: ' . $lines );
// El respaldo restaurado es más viejo: sin la cuenta 9, sin la opción nueva, con menos entradas.
unset( $GLOBALS['ss']['db']['opcion_nueva'] );
$GLOBALS['wpdb']->max = array( 'wp_posts' => 10, 'wp_users' => 1, 'wp_terms' => 3, 'wp_comments' => 2 );
$GLOBALS['wpdb']->user_rows = array( array( 'ID' => 1, 'user_login' => 'admin', 'user_email' => 'a@plomerito.com', 'user_nicename' => 'admin' ) );
$GLOBALS['wpdb']->queries = array();
$GLOBALS['ss']['log'] = array();
$result = Digitalisimo_Same_Site::invalidate_site( null, $before );
$log = $GLOBALS['ss']['log'];
ss_check( ! empty( $result['done'] ) && in_array( 'delete:users:9', $log, true ) && in_array( 'delete:user_meta:9', $log, true ) && in_array( 'delete:userlogins:intruso', $log, true ) && in_array( 'delete:useremail:x@malo.test', $log, true ), 'La cuenta creada después del respaldo (de la instantánea) debe salir de la caché: ' . implode( ', ', array_slice( $log, 0, 30 ) ) );
$at = function( $entry ) use ( $log ) { $k = array_search( $entry, $log, true ); return false === $k ? PHP_INT_MAX : $k; };
ss_check( $at( 'delete:userlogins:intruso' ) < $at( 'delete:users:9' ) && $at( 'delete:options:opcion_nueva' ) < $at( 'delete:users:9' ), 'N1: primero las claves exactas (login, correo, slug y opciones), después los rangos.' );
ss_check( $at( 'delete:users:9' ) < $at( 'delete:users:1' ) && $at( 'delete:posts:40' ) < $at( 'delete:posts:1' ), 'N1: los rangos, de mayor a menor.' );
ss_check( in_array( 'delete:counts:posts-product', $log, true ) && in_array( 'delete:counts:posts-page_readable', $log, true ) && in_array( 'delete:counts:comments-0', $log, true ), 'N7: los recuentos de cada tipo de contenido (grupo counts) también salen.' );
$net_src = (string) file_get_contents( $root . '/digitalisimo-backups/includes/class-digitalisimo-same-site.php' );
ss_check( false !== strpos( $net_src, "wp_cache_delete( \$where, 'blog-lookup' );" ) && false !== strpos( $net_src, "wp_cache_delete( \$where, 'blog-id-cache' );" ), 'N7: en una red, cada sitio también por su dirección (blog-lookup y blog-id-cache).' );
ss_check( in_array( 'delete:posts:40', $log, true ) && ! in_array( 'delete:posts:41', $log, true ) && ! in_array( 'delete:users:10', $log, true ), 'Hasta el identificador mayor de antes y de ahora, sin colas fijas.' );
ss_check( in_array( 'delete:options:opcion_nueva', $log, true ) && in_array( 'delete:transient:doing_cron', $log, true ) && in_array( 'delete:site-transient:update_plugins', $log, true ) && ! in_array( 'GLOBAL_FLUSH', $log, true ) && ! is_file( $file ), 'Las opciones de antes y los transitorios del núcleo, sin vaciar la caché compartida; el archivo se retira al terminar.' );
$unordered = array_filter( $GLOBALS['wpdb']->queries, function( $q ) { return 0 === strpos( $q, 'SELECT ' ) && false === strpos( $q, 'MAX(' ) && false === strpos( $q, 'option_value' ) && false === strpos( $q, 'DISTINCT post_type' ) && false === strpos( $q, 'ORDER BY' ); } );
ss_check( ! $unordered && ! preg_grep( '/LIMIT 200000/', $GLOBALS['wpdb']->queries ), 'Los recorridos van por lotes ordenados, sin tope: ' . implode( ' | ', $unordered ) );
// N1 · Con el presupuesto agotado no termina, lo dice y lo que falta sigue después hasta terminar.
$GLOBALS['wpdb']->max = array( 'wp_posts' => 5000, 'wp_users' => 3000, 'wp_terms' => 0, 'wp_comments' => 0 );
$GLOBALS['ss']['log'] = array();
$cut = Digitalisimo_Same_Site::invalidate_site( null, array(), 0.0 );
ss_check( empty( $cut['done'] ) && ! empty( $cut['plan']['tasks'] ), 'Con el presupuesto agotado, invalidate_site() devuelve lo que falta: ' . json_encode( $cut ) );
for ( $i = 0; $i < 50 && empty( $cut['done'] ); $i++ ) $cut = Digitalisimo_Same_Site::resume_invalidation( $cut['plan'], 0.0 );
$cut = empty( $cut['done'] ) ? Digitalisimo_Same_Site::resume_invalidation( $cut['plan'], 10 ) : $cut;
ss_check( ! empty( $cut['done'] ) && in_array( 'delete:users:3000', $GLOBALS['ss']['log'], true ) && in_array( 'delete:posts:1', $GLOBALS['ss']['log'], true ), 'Reanudada, la invalidación termina (todas las cuentas y entradas).' );
$GLOBALS['wpdb']->max = array( 'wp_posts' => 10, 'wp_users' => 1, 'wp_terms' => 3, 'wp_comments' => 2 );
// N5 · Las cuentas que una restauración reescribe por SQL salen de la caché (objeto, metas, login, correo y slug).
$GLOBALS['ss']['log'] = array();
Digitalisimo_Same_Site::forget_users( array( 1 ), array( 'nombre-anterior' ) );
ss_check( in_array( 'delete:users:1', $GLOBALS['ss']['log'], true ) && in_array( 'delete:user_meta:1', $GLOBALS['ss']['log'], true ) && in_array( 'delete:userlogins:admin', $GLOBALS['ss']['log'], true ) && in_array( 'delete:useremail:a@plomerito.com', $GLOBALS['ss']['log'], true ) && in_array( 'delete:userlogins:nombre-anterior', $GLOBALS['ss']['log'], true ), 'forget_users(): ' . implode( ', ', $GLOBALS['ss']['log'] ) );
$GLOBALS['ss']['supports'] = array( 'flush_group', 'flush_runtime' );
$GLOBALS['ss']['log'] = array();
Digitalisimo_Same_Site::invalidate_site();
ss_check( in_array( 'flush_group:options', $GLOBALS['ss']['log'], true ) && in_array( 'flush_group:transient', $GLOBALS['ss']['log'], true ) && in_array( 'flush_runtime', $GLOBALS['ss']['log'], true ) && ! in_array( 'GLOBAL_FLUSH', $GLOBALS['ss']['log'], true ), 'Con borrado por grupo, invalidate_site() usa wp_cache_flush_group(): ' . implode( ', ', $GLOBALS['ss']['log'] ) );
$GLOBALS['ss']['supports'] = array();
// N8 · Una base de Redis distinta de 0 no aísla por sí sola.
define( 'WP_REDIS_DATABASE', 1 );
ss_check( ! Digitalisimo_Same_Site::isolated(), 'WP_REDIS_DATABASE > 0 no cuenta como aislada.' );
// N4 · Con sal pero sin vaciado selectivo, la invalidación exacta (wp_cache_flush() vaciaría la base de todos).
define( 'WP_CACHE_KEY_SALT', 'plomerito.com:' );
$GLOBALS['ss']['log'] = array();
Digitalisimo_Same_Site::invalidate_site();
ss_check( ! in_array( 'GLOBAL_FLUSH', $GLOBALS['ss']['log'], true ) && in_array( 'delete:options:alloptions', $GLOBALS['ss']['log'], true ), 'Con sal y sin WP_REDIS_SELECTIVE_FLUSH, nada de wp_cache_flush(): ' . implode( ', ', array_slice( $GLOBALS['ss']['log'], 0, 10 ) ) );
ss_check( Digitalisimo_Same_Site::isolated(), 'Con sal, la caché está aislada (no hace falta el aviso).' );
define( 'WP_REDIS_SELECTIVE_FLUSH', true );
$GLOBALS['ss']['log'] = array();
Digitalisimo_Same_Site::invalidate_site();
ss_check( array( 'GLOBAL_FLUSH' ) === array_values( array_diff( $GLOBALS['ss']['log'], array( 'flush_runtime' ) ) ), 'Con sal y WP_REDIS_SELECTIVE_FLUSH, wp_cache_flush() (sólo esta instalación): ' . implode( ', ', $GLOBALS['ss']['log'] ) );

if ( $problems ) {
	echo "FALLA same-site-guard\n  - " . implode( "\n  - ", $problems ) . "\n";
	exit( 1 );
}
echo "OK same-site-guard\n";
