<?php
/**
 * DIGITALÍSIMO Seguridad · módulo Comentarios: limpieza con respaldo, «Deshacer» y «Cerrar en todo el sitio», contra
 * una base SQLite real (PDO) con las tablas de WordPress y un $wpdb mínimo. La prueba de carga con 600 mil comentarios
 * está en tests/playground/security-comments-load.sh.
 *
 * Comprueba: el respaldo completo (comentarios y metas) existe antes de borrar; sólo se borra lo que cumple el filtro y
 * está en el respaldo; nunca notas de pedidos, registros de tareas ni reseñas legítimas; las respuestas legítimas a un
 * spam suben al primer nivel y vuelven a su padre al deshacer; comment_count queda bien; «Deshacer» devuelve los mismos
 * IDs y metas (y, si un ID ya está ocupado, uno nuevo con sus respuestas); «todos los normales» exige la confirmación y
 * deja reseñas y productos; cerrar y reabrir en todo el sitio; un solo trabajo a la vez; la descarga es un gzip válido.
 */
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'ARRAY_A', 'ARRAY_A' );
	define( 'OBJECT', 'OBJECT' );
	define( 'OBJECT_K', 'OBJECT_K' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'HOUR_IN_SECONDS', 3600 );
	// Los respaldos van a una carpeta fuera de lo público (aquí, una carpeta temporal de la prueba).
	define( 'DIGITALISIMO_SECURITY_BACKUP_DIR', sys_get_temp_dir() . '/digi-sec-cleanup-' . getmypid() . '/privado' );
	if ( ! class_exists( 'PDO' ) || ! in_array( 'sqlite', PDO::getAvailableDrivers(), true ) ) { fwrite( STDERR, "FALLO: esta prueba necesita PDO SQLite.\n" ); exit( 1 ); }

	/** $wpdb mínimo sobre SQLite: prepare, query, get_results/col/var/row e insert. */
	final class Test_Wpdb {
		public $comments = 'wp_comments'; public $commentmeta = 'wp_commentmeta'; public $posts = 'wp_posts'; public $options = 'wp_options';
		public $insert_id = 0; public $last_result = array(); public $queries = 0; public $pdo;
		public function __construct() {
			$this->pdo = new PDO( 'sqlite::memory:' );
			$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
			$this->pdo->exec( "CREATE TABLE wp_comments (comment_ID INTEGER PRIMARY KEY AUTOINCREMENT, comment_post_ID INTEGER NOT NULL DEFAULT 0, comment_author TEXT NOT NULL DEFAULT '', comment_author_email TEXT NOT NULL DEFAULT '', comment_author_url TEXT NOT NULL DEFAULT '', comment_author_IP TEXT NOT NULL DEFAULT '', comment_date TEXT NOT NULL DEFAULT '0000-00-00 00:00:00', comment_date_gmt TEXT NOT NULL DEFAULT '0000-00-00 00:00:00', comment_content TEXT NOT NULL DEFAULT '', comment_karma INTEGER NOT NULL DEFAULT 0, comment_approved TEXT NOT NULL DEFAULT '1', comment_agent TEXT NOT NULL DEFAULT '', comment_type TEXT NOT NULL DEFAULT 'comment', comment_parent INTEGER NOT NULL DEFAULT 0, user_id INTEGER NOT NULL DEFAULT 0)" );
			$this->pdo->exec( "CREATE TABLE wp_commentmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, comment_id INTEGER NOT NULL DEFAULT 0, meta_key TEXT, meta_value TEXT)" );
			$this->pdo->exec( "CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY AUTOINCREMENT, post_title TEXT NOT NULL DEFAULT '', post_type TEXT NOT NULL DEFAULT 'post', post_status TEXT NOT NULL DEFAULT 'publish', comment_status TEXT NOT NULL DEFAULT 'open', ping_status TEXT NOT NULL DEFAULT 'open', comment_count INTEGER NOT NULL DEFAULT 0)" );
			$this->pdo->exec( "CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY AUTOINCREMENT, option_name TEXT UNIQUE, option_value TEXT NOT NULL DEFAULT '', autoload TEXT NOT NULL DEFAULT 'yes')" );
		}
		public function prepare( $query, ...$args ) {
			if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
			$pdo = $this->pdo;
			$i   = 0;
			return preg_replace_callback( '/%%|%d|%s|%f/', static function ( $m ) use ( &$i, $args, $pdo ) {
				if ( '%%' === $m[0] ) return '%';
				$v = $args[ $i++ ] ?? '';
				if ( '%d' === $m[0] ) return (string) (int) $v;
				if ( '%f' === $m[0] ) return (string) (float) $v;
				return $pdo->quote( (string) $v );
			}, $query );
		}
		public $log = array();
		public function esc_like( $v ) { return (string) $v; } // SQLite no escapa con «\\» en LIKE.
		public function query( $sql ) {
			$this->queries++;
			$this->log[] = $sql;
			// Como MySQL con max_allowed_packet: una consulta más grande falla (wpdb devuelve false).
			if ( ! empty( $GLOBALS['max_packet'] ) && strlen( $sql ) > $GLOBALS['max_packet'] ) return false;
			// Una fila que la base no acepta (en el INSERT de varias filas falla todo el INSERT, como en MySQL).
			if ( ! empty( $GLOBALS['refuse'] ) && 0 === strpos( $sql, 'INSERT INTO wp_comments' ) && false !== strpos( $sql, $GLOBALS['refuse'] ) ) return false;
			// Una petición que muere a mitad de un borrado.
			if ( ! empty( $GLOBALS['boom'] ) && 0 === strpos( $sql, 'DELETE FROM wp_comments ' ) ) { $GLOBALS['boom'] = 0; throw new RuntimeException( 'la petición murió' ); }
			$st = $this->pdo->query( $sql );
			if ( preg_match( '/^\s*(SELECT)/i', $sql ) ) { $this->last_result = $st->fetchAll( PDO::FETCH_OBJ ); return count( $this->last_result ); }
			if ( preg_match( '/^\s*INSERT/i', $sql ) ) $this->insert_id = (int) $this->pdo->lastInsertId();
			return $st->rowCount();
		}
		public function get_results( $sql, $output = OBJECT ) {
			$this->queries++;
			$this->log[] = $sql;
			$rows = $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
			$this->last_result = $rows;
			if ( ARRAY_A === $output ) return $rows;
			$out = array();
			foreach ( $rows as $row ) { if ( OBJECT_K === $output ) $out[ reset( $row ) ] = (object) $row; else $out[] = (object) $row; }
			return $out;
		}
		public function get_col( $sql ) { return array_map( static function ( $r ) { $v = reset( $r ); return '' === $v ? null : $v; }, $this->get_results( $sql, ARRAY_A ) ); }
		// Como wpdb::get_var(): null también para un valor vacío.
		public function get_var( $sql ) { $r = $this->get_results( $sql, ARRAY_A ); $v = $r ? reset( $r[0] ) : null; return null === $v || '' === $v ? null : $v; }
		public function get_row( $sql, $output = OBJECT ) { $r = $this->get_results( $sql, $output ); return $r ? reset( $r ) : null; }
		public function insert( $table, $data ) {
			if ( ! empty( $GLOBALS['refuse'] ) && 'wp_comments' === $table && (string) ( $data['comment_author_email'] ?? '' ) === $GLOBALS['refuse'] ) return false;
			$sql = 'INSERT INTO ' . $table . ' (' . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', array_map( array( $this->pdo, 'quote' ), array_map( 'strval', $data ) ) ) . ')';
			return false === $this->query( $sql ) ? false : 1;
		}
	}
	$GLOBALS['wpdb'] = new Test_Wpdb();
	$GLOBALS['uploads'] = sys_get_temp_dir() . '/digi-sec-cleanup-' . getmypid();
	$GLOBALS['cleaned'] = array();
	$GLOBALS['recounted'] = array();

	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = '' ) { $this->code = $code; $this->message = $message; $this->data = $data; }
		public function get_error_message() { return $this->message; }
	}
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function opt_row( $k ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM wp_options WHERE option_name = %s', $k ), ARRAY_A ); }
	function get_option( $k, $d = false ) { $r = opt_row( $k ); return $r ? maybe_unserialize( $r['option_value'] ) : $d; }
	function maybe_unserialize( $v ) { $u = @unserialize( $v ); return false === $u && 'b:0;' !== $v ? $v : $u; }
	function update_option( $k, $v, $a = null ) { global $wpdb; $s = is_array( $v ) || is_object( $v ) ? serialize( $v ) : (string) $v; if ( opt_row( $k ) ) $wpdb->query( $wpdb->prepare( 'UPDATE wp_options SET option_value = %s WHERE option_name = %s', $s, $k ) ); else $wpdb->query( $wpdb->prepare( 'INSERT INTO wp_options (option_name, option_value) VALUES (%s, %s)', $k, $s ) ); return true; }
	function add_option( $k, $v = '', $dep = '', $a = null ) { if ( opt_row( $k ) ) return false; return update_option( $k, $v ); }
	function delete_option( $k ) { global $wpdb; $wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name = %s', $k ) ); return true; }
	function get_site_option( $k, $d = false ) { return $d; }
	function wp_clear_scheduled_hook( $h ) { $GLOBALS['cleared'][] = $h; }
	function invoke( $method, ...$args ) { $m = new ReflectionMethod( 'Digitalisimo\\Security\\Comments\\Cleaner', $method ); if ( PHP_VERSION_ID < 80100 ) $m->setAccessible( true ); return $m->invoke( null, ...$args ); }
	function is_multisite() { return false; }
	function get_locale() { return 'es_MX'; }
	function has_filter() { return false; }
	function has_action() { return false; }
	function apply_filters( $h, $v ) { return $v; }
	function do_action( $h, ...$a ) { if ( 'wp_update_comment_count' === $h ) $GLOBALS['recounted'][] = $a[0]; }
	function add_action() {}
	function wp_cache_delete() { return true; }
	function wp_cache_set_comments_last_changed() {}
	function clean_comment_cache( $ids ) { $GLOBALS['cleaned'] = array_merge( $GLOBALS['cleaned'], (array) $ids ); }
	function clean_post_cache( $id ) {}
	function delete_transient() { return true; }
	function wp_generate_password( $n = 12, $s = true, $x = false ) { $c = 'abcdefghijklmnopqrstuvwxyz0123456789'; $o = ''; for ( $i = 0; $i < $n; $i++ ) $o .= $c[ random_int( 0, 35 ) ]; return $o; }
	function wp_upload_dir( $t = null, $c = true ) { return array( 'basedir' => $GLOBALS['uploads'] ); }
	function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0755, true ); }
	function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
	function get_current_user_id() { return 1; }
	function number_format_i18n( $n ) { return number_format( (float) $n ); }
	function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
	function wp_schedule_single_event() { return true; }
	function wp_next_scheduled() { return false; }
	function esc_sql( $v ) { return str_replace( "'", "''", (string) $v ); }
	function get_post( $id ) { global $wpdb; return $wpdb->get_row( 'SELECT * FROM wp_posts WHERE ID = ' . (int) $id ); }
	function get_post_types() { return array( 'post', 'page', 'attachment', 'product', 'shop_order' ); }
	function post_type_supports( $t, $f ) { return in_array( $t, array( 'post', 'page', 'product' ), true ); }
	function wp_update_comment_count_now( $id ) { global $wpdb; $wpdb->query( "UPDATE wp_posts SET comment_count = (SELECT COUNT(*) FROM wp_comments WHERE comment_post_ID = " . (int) $id . " AND comment_approved = '1') WHERE ID = " . (int) $id ); do_action( 'wp_update_comment_count', $id ); return true; }

	$problems = array();
	function check( $ok, $message ) { if ( ! $ok ) $GLOBALS['problems'][] = $message; }
	$base = dirname( __DIR__ ) . '/digitalisimo-security/modules/comments/';
	foreach ( array( 'class-rules.php', 'class-settings.php', 'class-cache.php', 'class-guard.php', 'class-stats.php', 'class-cleaner.php' ) as $file ) {
		if ( ! is_file( $base . $file ) ) { fwrite( STDERR, "FALLO: falta digitalisimo-security/modules/comments/$file\n" ); exit( 1 ); }
		require $base . $file;
	}
	$C = 'Digitalisimo\\Security\\Comments\\Cleaner';
	$db = $GLOBALS['wpdb'];

	/* Datos: una entrada con 3,000 comentarios de spam publicados (cirílico y dos enlaces), 5 legítimos (uno responde a un
	   spam), un producto con 2 reseñas buenas y 1 de spam, un pedido con 3 notas (con texto de spam a propósito) y un
	   registro de tareas. Uno de cada diez spam lleva 2 metas. */
	$db->query( "INSERT INTO wp_posts (ID, post_title, post_type) VALUES (1, 'Entrada atacada', 'post'), (2, 'Producto', 'product'), (3, 'Pedido', 'shop_order'), (4, 'Página', 'page')" );
	$db->pdo->beginTransaction();
	$ins  = $db->pdo->prepare( "INSERT INTO wp_comments (comment_post_ID, comment_author, comment_author_email, comment_date, comment_date_gmt, comment_content, comment_approved, comment_type, comment_parent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)" );
	$meta = $db->pdo->prepare( 'INSERT INTO wp_commentmeta (comment_id, meta_key, meta_value) VALUES (?, ?, ?)' );
	$spam_ids = array();
	for ( $i = 1; $i <= 3000; $i++ ) {
		$ins->execute( array( 1, 'Бот ' . $i, "bot$i@spam.example", '2026-12-01 10:00:00', '2026-12-01 16:00:00', "Лучшее онлайн казино номер $i https://k$i.example и https://b$i.example", '1', 'comment', 0 ) );
		$spam_ids[] = (int) $db->pdo->lastInsertId();
		if ( 0 === $i % 10 ) { $id = end( $spam_ids ); $meta->execute( array( $id, 'akismet_result', 'true' ) ); $meta->execute( array( $id, 'rating', '5' ) ); }
	}
	$legit = array();
	for ( $i = 1; $i <= 4; $i++ ) { $ins->execute( array( 1, "Persona $i", "p$i@example.com", '2026-12-02 10:00:00', '2026-12-02 16:00:00', "Gracias por la información número $i.", '1', 'comment', 0 ) ); $legit[] = (int) $db->pdo->lastInsertId(); }
	$reply_to = $spam_ids[1499];
	$ins->execute( array( 1, 'Respuesta', 'r@example.com', '2026-12-02 11:00:00', '2026-12-02 17:00:00', 'No hagan clic en eso, es un engaño.', '1', 'comment', $reply_to ) );
	$reply = (int) $db->pdo->lastInsertId();
	$legit[] = $reply;
	$meta->execute( array( $reply, 'nota', 'conservar' ) );
	$reviews = array();
	for ( $i = 1; $i <= 2; $i++ ) { $ins->execute( array( 2, "Cliente $i", "c$i@example.com", '2026-12-02 10:00:00', '2026-12-02 16:00:00', 'Llegó rápido, muy buena calidad.', '1', 'review', 0 ) ); $reviews[] = (int) $db->pdo->lastInsertId(); $meta->execute( array( end( $reviews ), 'rating', '5' ) ); }
	$ins->execute( array( 2, 'Kazino', 'k@spam.example', '2026-12-02 10:00:00', '2026-12-02 16:00:00', 'Лучшее казино https://x.example https://y.example', '1', 'review', 0 ) );
	$spam_review = (int) $db->pdo->lastInsertId();
	$notes = array();
	for ( $i = 1; $i <= 3; $i++ ) { $ins->execute( array( 3, 'WooCommerce', '', '2026-12-02 10:00:00', '2026-12-02 16:00:00', "Pago recibido. casino https://p$i.example https://q$i.example", '1', 'order_note', 0 ) ); $notes[] = (int) $db->pdo->lastInsertId(); $meta->execute( array( end( $notes ), 'is_customer_note', '0' ) ); }
	// Una persona real que dejó su web hace años (como el comentario de ejemplo de WordPress): no es spam.
	$db->pdo->prepare( "INSERT INTO wp_comments (comment_post_ID, comment_author, comment_author_email, comment_author_url, comment_date_gmt, comment_content, comment_approved, comment_type) VALUES (4, 'Ana', 'ana@example.com', 'https://ana.example', '2025-01-01 10:00:00', 'Me encantó la página.', '1', 'comment')" )->execute();
	$with_url = (int) $db->pdo->lastInsertId();
	$ins->execute( array( 0, 'ActionScheduler', '', '2026-12-02 10:00:00', '2026-12-02 16:00:00', 'action created casino https://a.example https://b.example', '1', 'action_log', 0 ) );
	$log = (int) $db->pdo->lastInsertId();
	$db->pdo->commit();
	wp_update_comment_count_now( 1 );
	wp_update_comment_count_now( 2 );
	$count = static function ( $where ) use ( $db ) { return (int) $db->get_var( 'SELECT COUNT(*) FROM wp_comments WHERE ' . $where ); };
	$metas = static function () use ( $db ) { return (int) $db->get_var( 'SELECT COUNT(*) FROM wp_commentmeta' ); };
	$total_before = $count( '1=1' );
	$metas_before = $metas();
	check( 3005 === (int) get_post( 1 )->comment_count, 'Datos: la entrada atacada empieza con 3,005 comentarios publicados.' );

	/** Avanza el trabajo hasta terminar, como la barra de progreso (y cuenta los tramos). */
	$drive = static function () use ( $C ) {
		$steps = 0;
		do { $job = $C::step( 30 ); $steps++; } while ( $C::running( $job ) && $steps < 500 );
		return array( $job, $steps );
	};

	/* 1. Simulación: cuenta sin cambiar nada. */
	$preview = $C::preview( 'rules' );
	check( is_array( $preview ) && 3001 === $preview['count'] && $preview['exact'], 'La simulación de «reglas» cuenta los 3,001 spam (3,000 + la reseña) sin tocar notas ni registros: ' . json_encode( $preview['count'] ?? null ) );
	check( $total_before === $count( '1=1' ), 'La simulación no borra nada.' );
	check( is_wp_error( $C::start( 'clean', array( 'filter' => 'all' ) ) ), '«Todos los normales» exige escribir la confirmación.' );

	/* 2. Limpiar «los que no pasan las reglas». */
	$job = $C::start( 'clean', array( 'filter' => 'rules' ) );
	check( is_array( $job ) && 'export' === $job['phase'], 'La limpieza empieza por el respaldo.' );
	check( is_wp_error( $C::start( 'clean', array( 'filter' => 'spam' ) ) ), 'Un solo trabajo a la vez.' );
	$first = $C::step( 0.01 );
	check( 'export' === $first['phase'] || 'delete' === $first['phase'], 'Primer tramo: respaldo.' );
	check( $total_before === $count( '1=1' ), 'Mientras se respalda no se borra nada.' );
	list( $job, $steps ) = $drive();
	check( 'done' === $job['phase'] && '' === $job['error'], 'La limpieza termina: ' . json_encode( array( $job['phase'], $job['error'] ) ) );
	// El primer tramo fue de tiempo mínimo (una consulta de 500); los demás, de hasta 2,000.
	check( 3 === (int) $job['parts'] && 3001 === (int) $job['found'] && 3001 === (int) $job['done'], 'Respaldo en 3 partes (500 + 2,000 + 501) y 3,001 borrados: ' . json_encode( array( $job['parts'], $job['found'], $job['done'] ) ) );
	check( 0 === $count( "comment_author_email LIKE '%spam.example'" ), 'Ningún spam queda.' );
	check( 5 === $count( 'comment_ID IN (' . implode( ',', $legit ) . ')' ), 'Los 5 comentarios legítimos siguen.' );
	check( 1 === $count( "comment_ID = $with_url" ), 'Un comentario viejo con la web de su autor no se borra sólo por eso.' );
	check( 2 === $count( 'comment_ID IN (' . implode( ',', $reviews ) . ')' ), 'Las reseñas legítimas siguen.' );
	check( 3 === $count( "comment_type = 'order_note'" ) && 1 === $count( "comment_type = 'action_log'" ), 'Notas de pedidos y registros de tareas intactos (aunque su texto parezca spam).' );
	check( 0 === (int) $db->get_var( "SELECT comment_parent FROM wp_comments WHERE comment_ID = $reply" ), 'La respuesta legítima a un spam sube al primer nivel.' );
	check( 2 + 1 + 3 === $metas(), 'Las metas de lo borrado se fueron; las de lo que queda siguen: ' . $metas() );
	check( 5 === (int) get_post( 1 )->comment_count && 2 === (int) get_post( 2 )->comment_count, 'comment_count queda bien (5 en la entrada, 2 en el producto).' );
	check( in_array( 1, $GLOBALS['recounted'], true ) && in_array( 2, $GLOBALS['recounted'], true ), 'Se avisa del recálculo (WooCommerce rehace las calificaciones con ese gancho).' );
	check( count( array_intersect( $spam_ids, $GLOBALS['cleaned'] ) ) === 3000, 'La caché de objetos de cada borrado se limpia (clean_comment_cache).' );
	$run = $C::run( $job['id'] );
	check( $run && 'ready' === $run['status'] && 3001 === (int) $run['count'], 'El respaldo queda listo en la lista.' );
	$dir = $C::dir( $job['id'], false );
	check( 0 === strpos( $dir, DIGITALISIMO_SECURITY_BACKUP_DIR . '/comentarios-1-' ) && is_file( $dir . '/.htaccess' ) && is_file( $dir . '/index.php' ) && is_file( dirname( $dir ) . '/.htaccess' ) && preg_match( '#/comentarios-1-[a-z0-9]{24}/#', $dir ), 'Respaldo fuera de uploads (carpeta privada elegida), protegido y con nombre al azar: ' . $dir );
	$parts = $C::files( $job['id'] );
	$plain = array_filter( (array) glob( $dir . '/*' ), static function ( $f ) { return preg_match( '#/(part|reparent|posts)-[^/]*$#', $f ) && '.php' !== substr( $f, -4 ); } );
	$first_file = $parts ? (string) file_get_contents( $parts[0] ) : '';
	check( $parts && ! $plain && 0 === strpos( $first_file, '<?php exit;' ) && 1 === substr_count( $first_file, '*/' ) && "*/\n" === substr( $first_file, -3 ), 'Cada archivo del respaldo es un .php que sale de inmediato (aunque el servidor ignore .htaccess) y sólo cierra su comentario al final.' );
	// Lo que manda «Descargar»: las partes una tras otra; gunzip (y gzread) las leen como un solo archivo.
	$joined = $GLOBALS['uploads'] . '/descarga.jsonl.gz';
	$bytes  = '';
	$C::download_bytes( $job['id'], static function ( $b ) use ( &$bytes ) { $bytes .= $b; } );
	file_put_contents( $joined, $bytes );
	$lines = array_values( array_filter( array_map( 'trim', gzfile( $joined ) ) ) );
	unlink( $joined );
	$first_line = json_decode( reset( $lines ), true );
	check( 3001 === count( $lines ) && isset( $first_line['c']['comment_ID'], $first_line['m'] ), 'La descarga es un solo gzip con los 3,001 comentarios y sus metas.' );

	/* 3. Deshacer: mismos IDs, metas, respuestas y comment_count (con un max_allowed_packet chico: el INSERT de 100 filas
	   falla y se reintenta fila por fila). */
	$job = $C::start( 'undo', array( 'run' => $run['id'] ) );
	check( is_array( $job ), 'Deshacer empieza: ' . ( is_wp_error( $job ) ? $job->get_error_message() : '' ) );
	$GLOBALS['max_packet'] = 20000;
	list( $job ) = $drive();
	$GLOBALS['max_packet'] = 0;
	check( 'done' === $job['phase'] && 3001 === (int) $job['done'], 'Deshacer termina con 3,001 restaurados: ' . json_encode( array( $job['phase'], $job['done'], $job['error'] ) ) );
	check( $total_before === $count( '1=1' ) && $metas_before === $metas(), 'Todo vuelve: comentarios y metas.' );
	check( 3000 === $count( 'comment_ID IN (' . implode( ',', $spam_ids ) . ')' ), 'Con los mismos IDs.' );
	check( $reply_to === (int) $db->get_var( "SELECT comment_parent FROM wp_comments WHERE comment_ID = $reply" ), 'La respuesta vuelve a su padre.' );
	check( 3005 === (int) get_post( 1 )->comment_count, 'comment_count vuelve a 3,005.' );
	check( 'restored' === $C::run( $run['id'] )['status'] && is_wp_error( $C::start( 'undo', array( 'run' => $run['id'] ) ) ), 'No se puede deshacer dos veces.' );

	/* 4. Spam por estado y un ID reocupado al deshacer. */
	$db->query( "UPDATE wp_comments SET comment_approved = 'spam' WHERE comment_ID IN (" . implode( ',', array_slice( $spam_ids, 0, 50 ) ) . ')' );
	$db->query( "UPDATE wp_comments SET comment_parent = {$spam_ids[0]} WHERE comment_ID = {$spam_ids[1]}" );
	$db->query( "UPDATE wp_comments SET comment_approved = 'spam' WHERE comment_ID = {$notes[0]}" ); // Una nota marcada como spam por error: no es un comentario.
	$job = $C::start( 'clean', array( 'filter' => 'spam' ) );
	list( $job ) = $drive();
	check( 50 === (int) $job['done'] && 3 === $count( "comment_type = 'order_note'" ), '«Spam» borra sólo los 50 en spam, nunca la nota de pedido marcada como spam.' );
	$taken = $spam_ids[0];
	$db->query( "INSERT INTO wp_comments (comment_ID, comment_post_ID, comment_author, comment_content, comment_approved) VALUES ($taken, 4, 'Nueva', 'Un comentario nuevo que recibió un ID que quedó libre.', '1')" );
	$job = $C::start( 'undo', array( 'run' => $job['id'] ) );
	list( $job ) = $drive();
	$moved = (int) $db->get_var( "SELECT comment_ID FROM wp_comments WHERE comment_author_email = 'bot1@spam.example'" );
	check( 'done' === $job['phase'] && $moved > 0 && $moved !== $taken && 'Nueva' === $db->get_var( "SELECT comment_author FROM wp_comments WHERE comment_ID = $taken" ), 'Con su ID ocupado, el restaurado recibe uno nuevo y el comentario nuevo no se toca.' );
	check( $moved === (int) $db->get_var( "SELECT comment_parent FROM wp_comments WHERE comment_ID = {$spam_ids[1]}" ), 'Su respuesta lo sigue al ID nuevo.' );
	$db->query( "DELETE FROM wp_comments WHERE comment_ID = $taken" );

	/* 5. «Todos los normales»: con confirmación, sin reseñas, productos, notas ni registros. */
	$job = $C::start( 'clean', array( 'filter' => 'all', 'confirm' => $C::CONFIRM_ALL ) );
	list( $job ) = $drive();
	check( 'done' === $job['phase'] && 0 === $count( "comment_post_ID = 1" ) && 3 === $count( "comment_post_ID = 2 AND comment_type = 'review'" ) && 3 === $count( "comment_type = 'order_note'" ) && 1 === $count( "comment_type = 'action_log'" ), '«Todos» borra los comentarios normales y deja reseñas, notas y registros.' );
	list( $job ) = array( $C::start( 'undo', array( 'run' => $job['id'] ) ) );
	list( $job ) = $drive();
	check( 'done' === $job['phase'] && $total_before === $count( '1=1' ), 'Y se deshace.' );

	/* 6. Cerrar en todo el sitio y reabrir; los productos aparte. */
	$db->query( "UPDATE wp_posts SET ping_status = 'closed' WHERE ID = 4" );
	$job = $C::start( 'close', array( 'products' => false ) );
	list( $job ) = $drive();
	check( 'closed' === get_post( 1 )->comment_status && 'closed' === get_post( 4 )->comment_status && 'open' === get_post( 2 )->comment_status && 'open' === get_post( 3 )->comment_status, 'Cierra entradas y páginas; productos y pedidos no.' );
	$job = $C::start( 'reopen', array( 'run' => $job['id'] ) );
	list( $job ) = $drive();
	check( 'open' === get_post( 1 )->comment_status && 'open' === get_post( 1 )->ping_status && 'open' === get_post( 4 )->comment_status && 'closed' === get_post( 4 )->ping_status, 'Reabrir deja cada contenido como estaba.' );

	/* 6b. Bytes que no son UTF-8 válido: se respaldan y se restauran byte a byte. */
	$raw = "Oferta \xff\xfe casino https://a.example https://b.example";
	$db->pdo->prepare( "INSERT INTO wp_comments (comment_post_ID, comment_author, comment_author_email, comment_content, comment_approved, comment_type) VALUES (4, ?, 'raro@spam.example', ?, 'spam', 'comment')" )->execute( array( "Bot \xc3", $raw ) );
	$odd = (int) $db->pdo->lastInsertId();
	$db->pdo->prepare( 'INSERT INTO wp_commentmeta (comment_id, meta_key, meta_value) VALUES (?, ?, ?)' )->execute( array( $odd, 'origen', "\x80\x81" ) );
	$job = $C::start( 'clean', array( 'filter' => 'spam' ) );
	list( $job ) = $drive();
	// 51: el raro y los 50 en spam que volvieron con el «Deshacer» del punto 4.
	check( 51 === (int) $job['done'] && 0 === $count( "comment_ID = $odd" ), 'Un comentario con bytes inválidos se respalda y se borra: ' . json_encode( array( $job['phase'] ?? null, $job['done'] ?? null, $job['found'] ?? null, $job['error'] ?? null, is_wp_error( $job ) ? $job->get_error_message() : '' ) ) );
	$odd_run = $job['id'];
	$GLOBALS['refuse'] = 'raro@spam.example';
	$job = $C::start( 'undo', array( 'run' => $odd_run ) );
	list( $job ) = $drive();
	check( 'done' === $job['phase'] && 0 === $count( "comment_ID = $odd" ) && 'failed' === $C::run( $odd_run )['status'] && '' !== $job['error'], 'Si una fila no se puede restaurar, el respaldo no queda como «Deshecho»: sigue disponible para reintentar.' );
	$GLOBALS['refuse'] = '';
	$job = $C::start( 'undo', array( 'run' => $odd_run ) );
	list( $job ) = $drive();
	check( 'restored' === $C::run( $odd_run )['status'], 'Reintentar «Deshacer» termina la restauración (lo ya restaurado no se duplica).' );
	$back = $db->get_row( "SELECT comment_author, comment_content FROM wp_comments WHERE comment_ID = $odd", ARRAY_A );
	check( $back && $raw === $back['comment_content'] && "Bot \xc3" === $back['comment_author'] && "\x80\x81" === $db->get_var( "SELECT meta_value FROM wp_commentmeta WHERE comment_id = $odd" ), 'Y vuelve byte a byte, con su meta.' );
	$db->query( "DELETE FROM wp_commentmeta WHERE comment_id = $odd" );
	$db->query( "DELETE FROM wp_comments WHERE comment_ID = $odd" );

	/* 6c. Limpiar lo ya publicado pide más que frenar lo nuevo. */
	$cfg = Digitalisimo\Security\Comments\Settings::rules_config();
	check( array() === $C::spam_reasons( array( 'comment_content' => 'Me dieron un diploma en el casino del crucero.' ), $cfg ), 'Una palabra de la lista sin enlace no basta para borrar lo publicado.' );
	check( array() === $C::spam_reasons( array( 'comment_content' => 'Si prestamos atención se entiende, y el diplomado es bueno.' ), $cfg ), '«prestamos atención» y «diplomado» no son spam.' );
	check( array( 'word:casino' ) === $C::spam_reasons( array( 'comment_content' => 'El mejor casino https://k.example' ), $cfg ), 'Palabra más enlace: sí.' );
	check( array() === $C::spam_reasons( array( 'comment_content' => 'Gracias.', 'comment_author_url' => 'https://ana.example' ), $cfg ), 'La web del autor sola, no.' );
	check( array() === $C::spam_reasons( array( 'comment_content' => 'Fuimos al casino del pueblo a comer, muy rico.', 'comment_author' => 'Luis', 'comment_author_url' => 'https://luisblog.example' ), $cfg ), 'Palabra de la lista más la web del autor (sin enlace en el texto): no se borra.' );
	$cfg2 = array_merge( $cfg, array( 'words' => array_merge( $cfg['words'], array( 'apuestas' ) ) ) );
	check( array() === $C::spam_reasons( array( 'comment_content' => '¿Por qué apuestas por React en vez de Vue?', 'comment_author' => 'Juan', 'comment_author_url' => 'https://juanblog.mx' ), $cfg2 ), '«¿Por qué apuestas por React…?» con web del autor no se borra aunque «apuestas» esté en la lista.' );
	$preview = $C::preview( 'rules' );
	check( count( $preview['sample'] ) >= 10, 'La vista previa muestra al menos 10 ejemplos.' );

	/* 6d. Una limpieza que se detiene a la mitad queda «Se detuvo», con lo borrado deshacible. */
	$before6d = $count( '1=1' );
	$job = $C::start( 'clean', array( 'filter' => 'rules' ) );
	// El respaldo completo, tramo a tramo y sin borrar nada todavía; después se pierde la última parte.
	while ( 'export' === $job['phase'] ) $job = invoke( 'save_job', invoke( 'export', $job, microtime( true ) + 60 ) );
	check( 'delete' === $job['phase'] && $job['parts'] >= 2, 'El respaldo tiene varias partes.' );
	@unlink( Digitalisimo\Security\Comments\Cleaner::part_path( $job['id'], 'part', $job['parts'] ) );
	list( $job ) = $drive();
	$stopped = $C::run( $job['id'] );
	check( 'failed' === $job['phase'] && 'failed' === $stopped['status'] && $count( '1=1' ) < $before6d, 'Al faltar una parte se detiene y la lista lo dice («Se detuvo»), con lo ya borrado: ' . json_encode( array( $job['phase'], $stopped['status'] ?? null ) ) );
	$undo = $C::start( 'undo', array( 'run' => $job['id'] ) );
	check( is_array( $undo ), 'Una limpieza detenida se puede deshacer.' );
	list( $job ) = $drive();
	check( $before6d === $count( '1=1' ), 'Y vuelve todo lo que se borró (la parte perdida nunca se borró).' );
	check( $C::forget( $stopped['id'] ) && null === $C::run( $stopped['id'] ) && ! is_dir( $C::dir( $stopped['id'], false ) ), 'Y su respaldo se puede borrar.' );

	/* 6e. Sin nada que limpiar no queda registro; la lista no se recorta a ciegas. */
	$runs_before = count( $C::runs() );
	$db->query( "UPDATE wp_comments SET comment_approved = '1' WHERE comment_approved = 'spam'" );
	$job = $C::start( 'clean', array( 'filter' => 'spam' ) );
	list( $job ) = $drive();
	check( $runs_before === count( $C::runs() ), 'Una limpieza sin nada que borrar no deja registro vacío.' );
	$fake = array();
	for ( $i = 0; $i < 33; $i++ ) $fake[] = array( 'id' => 'viejo-' . $i, 'kind' => 'clean', 'filter' => 'spam', 'date' => 1000 + $i, 'count' => 1, 'parts' => 0, 'status' => 'ready' );
	update_option( $C::RUNS, $fake );
	mkdir( $C::dir( 'viejo-0', false ), 0755, true );
	invoke( 'save_run', array( 'id' => 'nuevo', 'kind' => 'clean', 'filter' => 'spam', 'date' => 5000, 'count' => 1, 'parts' => 0, 'status' => 'ready' ) );
	$ids = array_column( $C::runs(), 'id' );
	check( 30 === count( $ids ) && in_array( 'nuevo', $ids, true ) && in_array( 'viejo-0', $ids, true ) && ! in_array( 'viejo-32', $ids, true ), 'Con más de 30, se borran los más viejos (del final de la lista), con sus archivos: ' . json_encode( array_slice( $ids, -3 ) ) );
	update_option( $C::RUNS, array() );

	/* 6f. «Cerrar en todo el sitio» que muere tras cerrar y antes de avanzar: el registro se une, no se pisa. */
	$db->query( "INSERT INTO wp_posts (ID, post_title, post_type) VALUES (10, 'Otra', 'post'), (11, 'Otra más', 'page')" );
	$job = $C::start( 'close', array( 'products' => false ) );
	$early = array_merge( $job, array( 'max_id' => 1 ) );
	invoke( 'close', $early ); // Cierra sólo la entrada 1 y «muere» sin guardar el trabajo.
	$after = invoke( 'close', $job ); // El reintento, desde el mismo punto, cierra las demás en la misma parte.
	invoke( 'save_job', $after );
	list( $job ) = $drive();
	check( 'closed' === get_post( 1 )->comment_status && 'closed' === get_post( 10 )->comment_status, 'Cierra todo.' );
	$job = $C::start( 'reopen', array( 'run' => $job['id'] ) );
	list( $job ) = $drive();
	check( 'open' === get_post( 1 )->comment_status && 'open' === get_post( 10 )->comment_status && 'open' === get_post( 11 )->comment_status, 'Reabrir devuelve también lo que cerró el intento que murió.' );

	/* 6f2. Reabrir con una parte perdida: lo demás se reabre, pero el cierre no queda «Deshecho». */
	$job = $C::start( 'close', array( 'products' => false ) );
	list( $job ) = $drive();
	$closed_run = $job['id'];
	@unlink( Digitalisimo\Security\Comments\Cleaner::part_path( $closed_run, 'posts', 1 ) );
	$job = $C::start( 'reopen', array( 'run' => $closed_run ) );
	list( $job ) = $drive();
	check( 'failed' === $C::run( $closed_run )['status'], 'Reabrir sin una parte no marca «Deshecho»: ' . json_encode( $C::run( $closed_run ) ) );
	$db->query( "UPDATE wp_posts SET comment_status = 'open' WHERE ID IN (1, 4, 10, 11)" );

	/* 6g. La petición muere a mitad del borrado: las entradas ya estaban anotadas y comment_count queda bien. */
	$GLOBALS['boom'] = 1;
	$job = $C::start( 'clean', array( 'filter' => 'rules' ) );
	$job = $C::step( 30 );
	$saved = $C::job();
	check( '' !== $saved['error'] && in_array( 1, array_map( 'intval', $saved['posts'] ), true ), 'Tras morir a mitad del borrado, la entrada ya estaba anotada para recalcular.' );
	list( $job ) = $drive();
	check( 'done' === $job['phase'] && (int) get_post( 1 )->comment_count === $count( "comment_post_ID = 1 AND comment_approved = '1'" ), 'comment_count queda bien aunque una petición muriera a la mitad.' );
	$job = $C::start( 'undo', array( 'run' => $job['id'] ) );
	list( $job ) = $drive();

	/* 6h. Reintentar «Deshacer» repone las metas que falten de comentarios que ya están. */
	$db->pdo->prepare( "INSERT INTO wp_comments (comment_post_ID, comment_author, comment_author_email, comment_content, comment_approved, comment_type) VALUES (4, 'Bot', 'metas@spam.example', 'x', 'spam', 'comment')" )->execute();
	$mx = (int) $db->pdo->lastInsertId();
	$db->query( "INSERT INTO wp_commentmeta (comment_id, meta_key, meta_value) VALUES ($mx, 'a', '1'), ($mx, 'b', '2')" );
	$job = $C::start( 'clean', array( 'filter' => 'spam' ) );
	list( $job ) = $drive();
	$mrun = $job['id'];
	$job = $C::start( 'undo', array( 'run' => $mrun ) );
	list( $job ) = $drive();
	$db->query( "DELETE FROM wp_commentmeta WHERE comment_id = $mx AND meta_key = 'b'" );
	invoke( 'save_run', array( 'id' => $mrun, 'status' => 'failed' ) );
	$job = $C::start( 'undo', array( 'run' => $mrun ) );
	list( $job ) = $drive();
	check( 2 === (int) $db->get_var( "SELECT COUNT(*) FROM wp_commentmeta WHERE comment_id = $mx" ), 'El reintento repone la meta que faltaba.' );
	$db->query( "DELETE FROM wp_commentmeta WHERE comment_id = $mx" );
	$db->query( "DELETE FROM wp_comments WHERE comment_ID = $mx" );

	/* 6i. Archivos temporales huérfanos y index.php en todas las carpetas. */
	$rdir = $C::dir( $mrun, false );
	file_put_contents( $rdir . '/part-000009.php.tmp', 'x' );
	touch( $rdir . '/part-000009.php.tmp', time() - 7200 );
	$C::expire();
	check( ! file_exists( $rdir . '/part-000009.php.tmp' ), 'Los .tmp huérfanos de más de una hora se borran.' );
	check( is_file( $rdir . '/index.php' ) && is_file( dirname( $rdir ) . '/index.php' ) && is_file( dirname( dirname( $rdir ) ) . '/index.php' ), 'index.php en la carpeta del trabajo, en la del sitio y en la de arriba.' );
	check( ! method_exists( $C, 'remove_all' ), 'Sin Cleaner::remove_all() sin uso.' );

	/* 7. La detección cuenta sin tipos internos. */
	foreach ( array( 1, 2, 4, 10, 11 ) as $p ) wp_update_comment_count_now( $p );
	$db->log = array();
	$stats = Digitalisimo\Security\Comments\Stats::compute( strtotime( '2026-12-02 18:00:00 UTC' ) );
	$heavy = array_filter( $db->log, static function ( $q ) { return false !== strpos( $q, 'SUM(LENGTH' ) || ( false !== strpos( $q, 'wp_comments' ) && false !== strpos( $q, 'GROUP BY' ) && false === strpos( $q, "IN ('0', 'spam', 'trash')" ) ); } );
	check( ! $heavy, 'La detección no recorre la tabla de comentarios (ni suma ni agrupa todos): ' . implode( ' | ', $heavy ) );
	check( (int) $stats['approved'] === (int) $db->get_var( "SELECT SUM(comment_count) FROM wp_posts WHERE post_type <> 'shop_order'" ) && 1 === (int) $stats['top']['id'] && $stats['links_pct'] > 90 && $stats['script_pct'] > 90, 'La detección: aprobados, la entrada con más comentarios, % con enlaces y en otro alfabeto: ' . json_encode( array( $stats['approved'], $stats['top']['id'] ?? null, $stats['links_pct'], $stats['script_pct'] ) ) );

	/* 8. Desinstalar: borra ajustes y respaldos (sólo los de este plugin). */
	$job = $C::start( 'clean', array( 'filter' => 'rules' ) );
	list( $job ) = $drive();
	$base = get_option( 'digitalisimo_security_comments_folder' );
	check( is_dir( $base ) && $C::runs(), 'Antes de desinstalar hay respaldos.' );
	define( 'WP_UNINSTALL_PLUGIN', 'digitalisimo-security/digitalisimo-security.php' );
	require dirname( __DIR__ ) . '/digitalisimo-security/uninstall.php';
	check( ! is_dir( $base ) && false === get_option( 'digitalisimo_security_comments_runs' ) && false === get_option( 'digitalisimo_security_comments_folder' ) && in_array( 'digitalisimo_security_comments_step', (array) ( $GLOBALS['cleared'] ?? array() ), true ), 'Desinstalar borra los respaldos, los ajustes y las tareas programadas.' );

	// Limpieza de los archivos de la prueba.
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['uploads'], FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) $f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	rmdir( $GLOBALS['uploads'] );

	foreach ( $problems as $p ) fwrite( STDERR, "FALLO: $p\n" );
	if ( $problems ) exit( 1 );
	echo "Seguridad · Comentarios (limpieza, deshacer y cerrar): OK\n";
}
