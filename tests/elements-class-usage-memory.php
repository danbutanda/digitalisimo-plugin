<?php
/**
 * Producción, 22-dic: en un sitio con unas 23 000 entradas hechas con el constructor,
 * `GET /wp-json/elementor/v1/global-classes/usage` agotaba 512 MB («Allowed memory size … exhausted», el último en
 * class-wpdb.php). El editor pide esa ruta al abrirse y al recuperar el foco, y la reintenta tres veces si falla.
 *
 * Sin WordPress, con una caché de objetos que se porta como la de WordPress (get_post_meta() carga TODOS los metadatos
 * de la entrada y nada se suelta solo) y con el código REAL del núcleo para la medida de «antes»
 * (`Applied_Global_Classes_Usage`, `Document_Usage`, `Css_Class_Usage` y `DB::iterate_elementor_documents()`):
 *   1. con 3 000 documentos de 64 KB, la ruta del núcleo sube la memoria cientos de MB (todo el sitio en la caché) y la
 *      nuestra menos de 24 MB, con la MISMA respuesta (clases, documentos, tipos, totales y elementos, en su orden);
 *   2. la segunda petición no lee ningún documento: sale del resultado guardado (una fila propia, no la caché);
 *   3. guardar, borrar o despublicar un documento vuelve a leer sólo ese documento; lo escrito sin pasar por el editor
 *      (un metadato) también; sin resultado vigente no se anota nada; un proceso largo anota sin esperar al final;
 *   4. una clase borrada deja de salir sin recontar; una clase nueva vuelve a contar el sitio;
 *   5. tope de tiempo: si el sitio no cabe en una petición se responde 503 (nunca un recuento a medias), el recuento
 *      sigue por tramos en WP-Cron y termina con el mismo resultado; un evento de WP-Cron que quedó programado no
 *      empieza otro recuento; con un resultado anterior se sirve ese, y lo que cambia mientras tanto (una clase nueva
 *      recién aplicada) sale en la siguiente petición, sin esperar al recuento;
 *   6. tope de memoria del resultado: lo que no cabe sale como una fila de resumen por clase y el total de cada clase
 *      sigue siendo exacto; una clase libre que se aplica a un documento ya resumido deja de parecer libre;
 *   7. dos peticiones a la vez no cuentan dos veces (cerrojo) ni pisan un resultado más nuevo; si el resultado no se
 *      puede guardar, contesta el núcleo;
 *  10. dos peticiones a la vez contestan las dos con el cambio anotado; volver a guardar el mismo documento durante la
 *      petición no lo saca de la respuesta; una clase nueva se busca sola en todo el sitio (por ventanas, reanudable),
 *      también si su documento se guardó antes de registrarse la clase o si se creó a mitad del primer recuento; una
 *      marca que la base de datos rechaza invalida el resultado; un proceso largo anota en el acto;
 *   9. nunca un 200 con cambios anotados sin aplicar: con cientos de cambios y sin tiempo, o con el resultado ocupado
 *      por otra petición, 503 y WP-Cron sigue; la petición que termina un recuento aplica antes lo anotado; un sitio
 *      con ediciones continuas no se queda en 503; publicar sin save_post también se anota; las entradas sin
 *      constructor no; desactivar el plugin invalida lo guardado;
 *  11. una clase borrada que vuelve con el mismo ID conserva su uso; un solo fallo pasajero al guardar no deja la ruta
 *      una hora en manos del núcleo; un cambio que no se pudo anotar descarta también el recuento en curso; al retirar
 *      un resultado caducado no se borra lo que anota un recuento que empieza; una clase nueva no reinicia la búsqueda
 *      de otra;
 *   8. formas raras del JSON (objetos dentro de `classes`, ID numéricos o con llaves, datos serializados antiguos) se
 *      cuentan igual que en el núcleo; cualquier otra ruta o método sigue en el núcleo; en una red cada sitio anota en
 *      su tabla.
 * Uso: php tests/elements-class-usage-memory.php
 */
namespace {
	ini_set( 'memory_limit', '1024M' );
	define( 'ABSPATH', __DIR__ );

	const DIGI_DOCS  = 3000;      // Entradas del sitio, ID 1…DIGI_DOCS.
	const DIGI_BYTES = 64 * 1024; // Bytes de texto por documento.

	$GLOBALS['digi_cache']   = array();
	$GLOBALS['digi_over']    = array(); // ID => entrada cambiada por la prueba (null: borrada).
	$GLOBALS['digi_classes'] = array( 'g-a' => 'Tarjeta', 'g-b' => 'Titular', 'g-c' => 'Nota' );
	$GLOBALS['digi_blog']    = 1;
	$GLOBALS['digi_multi']   = false;

	/* ---- La «base de datos»: se genera al leerla, así sólo ocupa memoria lo que alguien guarda. ---- */
	function digi_special() {
		static $rows = null;
		if ( null === $rows ) {
			$el   = function( $id, $classes, $children = array(), $type = 'e-div-block' ) {
				$settings = null === $classes ? array() : array( 'classes' => array( '$$type' => 'classes', 'value' => $classes ) );
				return array( 'id' => $id, 'elType' => $type, 'settings' => $settings, 'elements' => $children );
			};
			$rows = array(
				// Cabecera de la biblioteca: tipo «header».
				DIGI_DOCS + 1 => array( 'elementor_library', 'publish', 'Cabecera', array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'header', '_elementor_data' => json_encode( array( $el( 'hd1', array( 'g-a', 'g-c' ), array( $el( 'hd2', array( 'g-c' ) ) ) ) ) ) ) ),
				// El kit: sin elementos, aunque su JSON nombre clases.
				DIGI_DOCS + 2 => array( 'elementor_library', 'publish', 'Kit', array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'kit', '_elementor_data' => json_encode( array( $el( 'k1', array( 'g-a' ) ) ) ) ) ),
				// Página con anidación: los hijos se cuentan antes que el padre.
				DIGI_DOCS + 3 => array( 'page', 'publish', 'Inicio «con comillas»', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $el( 'p1', array( 'g-b' ), array( $el( 'p2', array( 'g-b', 'g-b' ) ), $el( 'p3', null, array( $el( 'p4', array( 'g-b', '777' ) ) ) ) ) ) ) ) ) ),
				// Borrador, entrada sin constructor y tipo de contenido que el núcleo no recorre: no cuentan.
				DIGI_DOCS + 4 => array( 'page', 'draft', 'Borrador', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $el( 'b1', array( 'g-a' ) ) ) ) ) ),
				DIGI_DOCS + 5 => array( 'post', 'publish', 'Sin constructor', array( '_elementor_data' => json_encode( array( $el( 's1', array( 'g-a' ) ) ) ) ) ),
				DIGI_DOCS + 6 => array( 'product', 'publish', 'Producto', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $el( 'pr1', array( 'g-a' ) ) ) ) ) ),
				// Tipo de documento que el núcleo no lista («template»).
				DIGI_DOCS + 7 => array( 'elementor_library', 'publish', 'Excluida', array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'template', '_elementor_data' => json_encode( array( $el( 'x1', array( 'g-a' ) ) ) ) ) ),
				// JSON con espacios, `classes` con un objeto dentro, ID numérico sin comillas y un elemento sin `id`.
				DIGI_DOCS + 8 => array( 'page', 'publish', 'Formas raras', array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'wp-page', '_elementor_data' => '[ {"id":"r1","elType":"e-div-block","settings":{"classes" : {"$$type":"classes","value":["g-c"],"extra":{"a":1}}},"elements":[ {"elType":"widget","settings":{"classes":{"$$type":"classes","value":[777]}},"elements":[]} ]} ]' ) ),
				// Datos antiguos: el metadato es una matriz serializada, no JSON.
				DIGI_DOCS + 9 => array( 'page', 'publish', 'Serializada', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => serialize( array( $el( 'z1', array( 'g-a' ) ) ) ) ) ),
				// Sólo clases que no existen (g-nueva se crea más adelante en la prueba).
				DIGI_DOCS + 10 => array( 'page', 'publish', 'Clase futura', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $el( 'f1', array( 'g-nueva', 'e-f1-abc' ) ) ) ) ) ),
			);
		}
		return $rows;
	}
	function digi_generated( $id ) {
		$el = function( $eid, $classes, $children = array(), $type = 'e-div-block' ) {
			$settings = null === $classes ? array() : array( 'classes' => array( '$$type' => 'classes', 'value' => $classes ) );
			return array( 'id' => $eid, 'elType' => $type, 'settings' => $settings, 'elements' => $children );
		};
		$pad = array( 'id' => 't' . $id, 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => str_repeat( 'Texto de la nota. ', (int) ( DIGI_BYTES / 18 ) ) ), 'elements' => array() );
		switch ( $id % 10 ) {
			case 0: // Usa clases globales, mezcladas con una local y una que no existe.
				$tree = array( $el( 'c' . $id, array( 'g-a', 'e-' . $id . '-loc' ), array( $el( 'h' . $id, array( 'g-b', 'g-a' ) ), $pad, $el( 'd' . $id, array( 'g-a' ), array( $el( 'q' . $id, array( 'g-zzz' ) ) ) ) ) ) );
				break;
			case 3: // Widgets clásicos: ninguna propiedad `classes`.
				$tree = array( array( 'id' => 'c' . $id, 'elType' => 'container', 'settings' => array(), 'elements' => array( $pad ) ) );
				break;
			default: // Sólo clases locales.
				$tree = array( $el( 'c' . $id, array( 'e-' . $id . '-loc' ), array( $pad ) ) );
		}
		return array( 'post', 'publish', 'Nota ' . $id, array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'wp-post', '_edit_lock' => '1:1', '_elementor_data' => json_encode( $tree ) ) );
	}
	/** [tipo, estado, título, metadatos] o null. */
	function digi_record( $id ) {
		$id = (int) $id;
		if ( array_key_exists( $id, $GLOBALS['digi_over'] ) ) return $GLOBALS['digi_over'][ $id ];
		if ( $id >= 1 && $id <= DIGI_DOCS ) return digi_generated( $id );
		return digi_special()[ $id ] ?? null;
	}
	function digi_light( $id ) { // Sin generar el JSON: tipo, estado, título y si usa el constructor.
		$id = (int) $id;
		if ( array_key_exists( $id, $GLOBALS['digi_over'] ) ) { $r = $GLOBALS['digi_over'][ $id ]; return $r ? array( $r[0], $r[1], $r[2], 'builder' === ( $r[3]['_elementor_edit_mode'] ?? '' ) ) : null; }
		if ( $id >= 1 && $id <= DIGI_DOCS ) return array( 'post', 'publish', 'Nota ' . $id, true );
		$r = digi_special()[ $id ] ?? null;
		return $r ? array( $r[0], $r[1], $r[2], 'builder' === ( $r[3]['_elementor_edit_mode'] ?? '' ) ) : null;
	}
	function digi_max_id() { return max( DIGI_DOCS + count( digi_special() ), $GLOBALS['digi_over'] ? max( array_keys( $GLOBALS['digi_over'] ) ) : 0 ); }

	/* ---- Caché de objetos como la de WordPress (WP_Object_Cache). ---- */
	function wp_cache_get( $key, $group = '' ) { return $GLOBALS['digi_cache'][ $group ][ $key ] ?? false; }
	function wp_cache_set( $key, $value, $group = '' ) { $GLOBALS['digi_cache'][ $group ][ $key ] = $value; return true; }
	function get_post( $id ) {
		$id   = is_object( $id ) ? $id->ID : (int) $id;
		$post = wp_cache_get( $id, 'posts' );
		if ( false === $post ) {
			$r = digi_light( $id );
			if ( ! $r ) return null;
			$post = (object) array( 'ID' => $id, 'post_type' => $r[0], 'post_status' => $r[1], 'post_title' => $r[2] );
			wp_cache_set( $id, $post, 'posts' );
		}
		return $post;
	}
	function get_post_type( $id ) { $post = get_post( $id ); return $post ? $post->post_type : false; }
	function get_post_meta( $id, $key, $single = false ) {
		$all = wp_cache_get( $id, 'post_meta' );
		if ( false === $all ) { // update_meta_cache(): todas las claves de la entrada.
			$r   = digi_record( $id );
			$all = array();
			foreach ( $r ? $r[3] : array() as $k => $v ) $all[ $k ] = array( $v );
			wp_cache_set( $id, $all, 'post_meta' );
		}
		if ( ! isset( $all[ $key ] ) ) return $single ? '' : array();
		$value = maybe_unserialize( $all[ $key ][0] );
		return $single ? $value : array( $value );
	}
	function maybe_unserialize( $data ) { return is_string( $data ) && preg_match( '/^a:\d+:\{/', $data ) ? unserialize( $data ) : $data; }
	function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, $args ); }
	function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
	function wp_rand( $min = 0, $max = 999999 ) { return mt_rand( $min, $max ); }
	function esc_sql( $text ) { return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $text ); }
	function get_current_blog_id() { return $GLOBALS['digi_blog']; }
	function is_multisite() { return $GLOBALS['digi_multi']; }
	function switch_to_blog( $id ) { $GLOBALS['digi_stack'][] = $GLOBALS['digi_blog']; $GLOBALS['digi_blog'] = (int) $id; $GLOBALS['wpdb']->options = 1 === (int) $id ? 'wp_options' : 'wp_' . (int) $id . '_options'; }
	function restore_current_blog() { switch_to_blog( array_pop( $GLOBALS['digi_stack'] ) ); array_pop( $GLOBALS['digi_stack'] ); }

	/** Como el núcleo la usa: por fecha descendente (aquí, ID descendente), con desplazamiento. */
	class WP_Query {
		public $posts = array();
		public function __construct( $args ) {
			$skip = (int) $args['offset'];
			$take = (int) $args['posts_per_page'];
			for ( $id = digi_max_id(); $id >= 1 && $take > 0; $id-- ) {
				$r = digi_light( $id );
				if ( ! $r || ! in_array( $r[0], (array) $args['post_type'], true ) || ! in_array( $r[1], (array) $args['post_status'], true ) || ! $r[3] ) continue;
				if ( $skip > 0 ) { $skip--; continue; }
				$this->posts[] = $id;
				$take--;
			}
		}
	}

	/* ---- La base de datos que ve nuestro código: sólo las consultas que debe hacer. ---- */
	class Digi_WPDB {
		public $posts    = 'wp_posts';
		public $postmeta = 'wp_postmeta';
		public $options  = 'wp_options';
		public $tables   = array(); // tabla de opciones => nombre => [id, valor]
		public $next     = 1;
		public $log      = array( 'docs' => 0, 'windows' => 0, 'max_batch' => 0, 'queries' => 0, 'prefix' => '', 'mark_reads' => 0, 'searches' => 0 );
		public $fail     = ''; // Nombre de una fila que la base de datos no acepta (un valor demasiado grande, p. ej.).
		public $on_marks = null; // Lo que pasa mientras esta petición lee lo anotado.
		public $on_bound = null; // Lo que «otra petición» hace justo después de que esta mire qué hay anotado.
		public $failmark = false; // La base de datos rechaza las marcas.
		public $on_lock  = null; // Lo que «otra petición» hace justo antes de que esta tome el cerrojo.
		public $on_window = null; // Lo que «otra petición» hace mientras esta lee una ventana del sitio.
		public $on_cas   = null; // Lo que «otra petición» hace justo después de un borrado condicionado de esta (fila con ese valor).
		public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
		public function prepare( $sql, ...$args ) {
			$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
			return preg_replace_callback( '/%[ds]/', function( $m ) use ( &$args ) { $v = array_shift( $args ); return '%d' === $m[0] ? (string) (int) $v : "'" . esc_sql( $v ) . "'"; }, $sql );
		}
		private static function unq( $text ) { return stripslashes( $text ); }
		private function candidates( array $ids, $types ) {
			$rows = array();
			foreach ( $ids as $id ) {
				$r = digi_light( $id );
				if ( $r && 'publish' === $r[1] && in_array( $r[0], $types, true ) && $r[3] ) $rows[] = (object) array( 'ID' => (string) $id, 'post_title' => $r[2], 'post_type' => $r[0] );
			}
			return $rows;
		}
		public function get_results( $sql ) {
			$this->log['queries']++;
			$exists = " AND EXISTS \\( SELECT 1 FROM wp_postmeta b WHERE b\\.post_id = p\\.ID AND b\\.meta_key = '_elementor_edit_mode' AND b\\.meta_value = 'builder' \\) ORDER BY p\\.ID DESC";
			$select = "SELECT p\\.ID, p\\.post_title, p\\.post_type FROM wp_posts p WHERE ";
			if ( preg_match( "/^{$select}p\\.ID < (\\d+) AND p\\.post_status = 'publish' AND p\\.post_type IN \\(('[a-z_',]+')\\){$exists} LIMIT (\\d+)$/", $sql, $m ) ) {
				$this->log['windows']++;
				if ( is_callable( $this->on_window ) ) { $cb = $this->on_window; $this->on_window = null; $cb(); }
				$types = explode( "','", trim( $m[2], "'" ) );
				$rows  = array();
				for ( $id = min( (int) $m[1] - 1, digi_max_id() ); $id >= 1 && count( $rows ) < (int) $m[3]; $id-- ) $rows = array_merge( $rows, $this->candidates( array( $id ), $types ) );
				return $rows;
			}
			if ( preg_match( "/^{$select}p\\.ID IN \\(([\\d,]+)\\) AND p\\.post_status = 'publish' AND p\\.post_type IN \\(('[a-z_',]+')\\){$exists}$/", $sql, $m ) ) {
				$ids = array_map( 'intval', explode( ',', $m[1] ) );
				rsort( $ids );
				return $this->candidates( $ids, explode( "','", trim( $m[2], "'" ) ) );
			}
			if ( preg_match( "/^SELECT post_id, LENGTH\\(meta_value\\) AS bytes FROM wp_postmeta WHERE meta_key = '_elementor_data' AND post_id IN \\(([\\d,]+)\\) AND meta_value LIKE '%\"classes\"%'(?: AND meta_value LIKE '%(\"[A-Za-z0-9-]+)%')?$/", $sql, $m ) ) {
				$rows = array();
				$this->log['prefix'] = $m[2] ?? '';
				foreach ( explode( ',', $m[1] ) as $id ) {
					$r    = digi_record( $id );
					$data = $r[3]['_elementor_data'] ?? null;
					if ( is_string( $data ) && false !== strpos( $data, '"classes"' ) && ( empty( $m[2] ) || false !== strpos( $data, $m[2] ) ) ) $rows[] = (object) array( 'post_id' => $id, 'bytes' => (string) strlen( $data ) );
				}
				return $rows;
			}
			if ( preg_match( "/^SELECT post_id, meta_value FROM wp_postmeta WHERE meta_key = '(_elementor_template_type|_elementor_data)' AND post_id IN \\(([\\d,]+)\\) ORDER BY meta_id ASC$/", $sql, $m ) ) {
				$rows  = array();
				$bytes = 0;
				foreach ( explode( ',', $m[2] ) as $id ) {
					$r = digi_record( $id );
					if ( ! isset( $r[3][ $m[1] ] ) ) continue;
					$rows[] = (object) array( 'post_id' => $id, 'meta_value' => $r[3][ $m[1] ] );
					$bytes += strlen( $r[3][ $m[1] ] );
				}
				if ( '_elementor_data' === $m[1] ) {
					$this->log['docs']     += count( $rows );
					$this->log['max_batch'] = max( $this->log['max_batch'], $bytes );
				}
				return $rows;
			}
			if ( preg_match( "/^SELECT option_id, option_name, option_value FROM (wp_(?:\\d+_)?options) WHERE option_name LIKE '((?:[^'\\\\]|\\\\.)*)%' AND option_id > (\\d+) AND option_id <= (\\d+) ORDER BY option_id ASC LIMIT (\\d+)$/", $sql, $m ) ) {
				$prefix = stripslashes( self::unq( $m[2] ) );
				$rows   = array();
				foreach ( $this->tables[ $m[1] ] ?? array() as $name => $row ) if ( 0 === strpos( $name, $prefix ) && $row[0] > (int) $m[3] && $row[0] <= (int) $m[4] ) $rows[ $row[0] ] = (object) array( 'option_id' => (string) $row[0], 'option_name' => $name, 'option_value' => $row[1] );
				ksort( $rows );
				$this->log['mark_reads']++;
				if ( is_callable( $this->on_marks ) ) { $cb = $this->on_marks; $this->on_marks = null; $cb(); } // Otra petición, mientras esta ya tiene el cerrojo.
				return array_slice( array_values( $rows ), 0, (int) $m[5] );
			}
			if ( preg_match( "/^SELECT option_name, option_value FROM (wp_(?:\\d+_)?options) WHERE option_name IN \\(('[a-z_']+'(?:, '[a-z_']+')*)\\)$/", $sql, $m ) ) {
				$rows = array();
				foreach ( explode( "', '", trim( $m[2], "'" ) ) as $name ) if ( isset( $this->tables[ $m[1] ][ $name ] ) ) $rows[] = (object) array( 'option_name' => $name, 'option_value' => $this->tables[ $m[1] ][ $name ][1] );
				return $rows;
			}
			throw new RuntimeException( 'Consulta inesperada: ' . substr( $sql, 0, 300 ) );
		}
		public function row( $name, $table = 'wp_options' ) { return $this->tables[ $table ][ $name ][1] ?? null; }
		public function put( $name, $value, $table = 'wp_options' ) { if ( isset( $this->tables[ $table ][ $name ] ) ) $this->tables[ $table ][ $name ][1] = $value; else $this->tables[ $table ][ $name ] = array( $this->next++, $value ); }
		public function forget( $names, $table = 'wp_options' ) { foreach ( (array) $names as $name ) unset( $this->tables[ $table ][ $name ] ); }
		public function get_col( $sql ) {
			$this->log['queries']++;
			if ( preg_match( "/^SELECT post_id FROM wp_postmeta WHERE meta_key = '_elementor_data' AND post_id IN \\(([\\d,]+)\\) AND \\( (meta_value LIKE '%\"[A-Za-z0-9_\\\\-]+\"%'(?: OR meta_value LIKE '%\"[A-Za-z0-9_\\\\-]+\"%')*) \\)$/", $sql, $m ) ) {
				preg_match_all( "/'%(\"[^']+\")%'/", $m[2], $needles );
				$this->log['searches']++;
				$out = array();
				foreach ( explode( ',', $m[1] ) as $id ) {
					$data = digi_record( $id )[3]['_elementor_data'] ?? '';
					foreach ( $needles[1] as $needle ) if ( false !== strpos( $data, stripslashes( stripslashes( $needle ) ) ) ) { $out[] = $id; break; }
				}
				return $out;
			}
			throw new RuntimeException( 'Consulta inesperada: ' . substr( $sql, 0, 300 ) );
		}
		public function get_var( $sql ) {
			$this->log['queries']++;
			if ( preg_match( "/^SELECT MAX\\(option_id\\) FROM (wp_(?:\\d+_)?options) WHERE option_name LIKE '((?:[^'\\\\]|\\\\.)*)%'$/", $sql, $m ) ) {
				$prefix = stripslashes( self::unq( $m[2] ) );
				$max    = 0;
				foreach ( $this->tables[ $m[1] ] ?? array() as $name => $row ) if ( 0 === strpos( $name, $prefix ) ) $max = max( $max, $row[0] );
				if ( is_callable( $this->on_bound ) ) { $cb = $this->on_bound; $this->on_bound = null; $cb(); } // Otra petición, justo después.
				return $max ? (string) $max : null;
			}
			if ( preg_match( "/^SELECT option_value FROM (wp_(?:\\d+_)?options) WHERE option_name = '([^']*)' LIMIT 1$/", $sql, $m ) ) return $this->tables[ $m[1] ][ $m[2] ][1] ?? null;
			throw new RuntimeException( 'Consulta inesperada: ' . substr( $sql, 0, 300 ) );
		}
		public function query( $sql ) {
			$this->log['queries']++;
			$pair = "'((?:[^'\\\\]|\\\\.)*)', '((?:[^'\\\\]|\\\\.)*)'";
			if ( preg_match( "/^INSERT (IGNORE )?INTO (wp_(?:\\d+_)?options) \\(option_name, option_value, autoload\\) VALUES (.+?)( ON DUPLICATE KEY UPDATE option_value = VALUES\\(option_value\\))?$/", $sql, $m ) && preg_match_all( "/\\({$pair}, 'no'\\)/", $m[3], $rows, PREG_SET_ORDER ) ) {
				$n = 0;
				foreach ( $rows as $row ) {
					$name  = self::unq( $row[1] );
					$value = self::unq( $row[2] );
					if ( '' !== $this->fail && $name === $this->fail ) return false;
					if ( $this->failmark && 0 === strpos( $name, 'digitalisimo_elements_class_usage_doc_' ) ) return false;
					if ( '' !== $m[1] && is_callable( $this->on_lock ) && ! isset( $this->tables[ $m[2] ][ $name ] ) ) { $cb = $this->on_lock; $this->on_lock = null; $cb(); }
					if ( isset( $this->tables[ $m[2] ][ $name ] ) ) {
						if ( '' !== $m[1] || empty( $m[4] ) ) continue; // IGNORE (o clave repetida sin ON DUPLICATE).
						$this->tables[ $m[2] ][ $name ][1] = $value;
					} else {
						$this->tables[ $m[2] ][ $name ] = array( $this->next++, $value );
					}
					$n++;
				}
				return $n;
			}
			if ( preg_match( "/^DELETE FROM (wp_(?:\\d+_)?options) WHERE option_name LIKE '((?:[^'\\\\]|\\\\.)*)%' AND option_id <= (\\d+)$/", $sql, $m ) ) {
				$prefix = stripslashes( self::unq( $m[2] ) );
				$n      = 0;
				foreach ( $this->tables[ $m[1] ] ?? array() as $name => $row ) if ( 0 === strpos( $name, $prefix ) && $row[0] <= (int) $m[3] ) { unset( $this->tables[ $m[1] ][ $name ] ); $n++; }
				return $n;
			}
			if ( preg_match( "/^DELETE FROM (wp_(?:\\d+_)?options) WHERE option_name = '([a-z_]+)'$/", $sql, $m ) ) {
				$n = isset( $this->tables[ $m[1] ][ $m[2] ] ) ? 1 : 0;
				unset( $this->tables[ $m[1] ][ $m[2] ] );
				return $n;
			}
			if ( preg_match( "/^DELETE FROM (wp_(?:\\d+_)?options) WHERE (.+)$/", $sql, $m ) && preg_match_all( "/\\(?option_name = '((?:[^'\\\\]|\\\\.)*)' AND option_value = '((?:[^'\\\\]|\\\\.)*)'\\)?/", $m[2], $rows, PREG_SET_ORDER ) ) {
				$n = 0;
				foreach ( $rows as $row ) if ( isset( $this->tables[ $m[1] ][ self::unq( $row[1] ) ] ) && $this->tables[ $m[1] ][ self::unq( $row[1] ) ][1] === self::unq( $row[2] ) ) { unset( $this->tables[ $m[1] ][ self::unq( $row[1] ) ] ); $n++; }
				if ( $n && is_callable( $this->on_cas ) ) { $cb = $this->on_cas; $this->on_cas = null; $cb(); }
				return $n;
			}
			throw new RuntimeException( 'Consulta inesperada: ' . substr( $sql, 0, 300 ) );
		}
		public function marks( $table = 'wp_options' ) { $out = array(); foreach ( $this->tables[ $table ] ?? array() as $name => $row ) if ( 0 === strpos( $name, 'digitalisimo_elements_class_usage_doc_' ) ) $out[] = (int) substr( $name, 38 ); sort( $out ); return $out; }
		public function reset_log() { $this->log = array( 'docs' => 0, 'windows' => 0, 'max_batch' => 0, 'queries' => 0, 'prefix' => '', 'mark_reads' => 0, 'searches' => 0 ); }
	}
	$GLOBALS['wpdb'] = new Digi_WPDB();

	/* ---- Ganchos y cron. Ni opciones ni transitorios: el resultado va en filas propias, fuera de la caché de objetos. ---- */
	$GLOBALS['digi_hooks']  = array();
	$GLOBALS['digi_cron']   = array();
	$GLOBALS['digi_limits'] = array( 'time' => 600, 'refresh' => 600 ); // Sin reloj: los tramos se prueban aparte, con 0.
	$GLOBALS['digi_site'] = array();
	$GLOBALS['digi_built'] = null; // null: toda entrada tiene datos del constructor; si no, lo que diga digi_light().
	function get_site_option( $key, $default = false ) { return $GLOBALS['digi_site'][ $key ] ?? $default; }
	function update_site_option( $key, $value ) { $GLOBALS['digi_site'][ $key ] = $value; return true; }
	function metadata_exists( $type, $id, $key ) { $r = digi_light( $id ); return 9000 < $id && $id < 9100 ? false : (bool) ( $r ? ( '_elementor_edit_mode' === $key ? $r[3] : true ) : false ); }
	function plugin_basename( $file ) { return 'digitalisimo-elements/pro-elements.php'; }
	function get_option( $key, $default = false ) { throw new RuntimeException( 'get_option() no debe usarse: ' . $key ); }
	function update_option( $key, $value, $autoload = null ) { throw new RuntimeException( 'update_option() no debe usarse: ' . $key ); }
	function get_transient( $key ) { throw new RuntimeException( 'get_transient() no debe usarse: ' . $key ); }
	function set_transient( $key, $value, $ttl = 0 ) { throw new RuntimeException( 'set_transient() no debe usarse: ' . $key ); }
	function add_action( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['digi_hooks'][ $hook ][] = $cb; return true; }
	function add_filter( $hook, $cb, $priority = 10, $args = 1 ) { return add_action( $hook, $cb, $priority, $args ); }
	function do_action( $hook, ...$args ) { foreach ( $GLOBALS['digi_hooks'][ $hook ] ?? array() as $cb ) call_user_func_array( $cb, $args ); }
	function apply_filters( $hook, $value, ...$args ) { return 'digitalisimo_elements_class_usage_limits' === $hook ? array_merge( $value, $GLOBALS['digi_limits'] ) : $value; }
	function wp_next_scheduled( $hook ) { return $GLOBALS['digi_cron'][ $hook ] ?? false; }
	function wp_schedule_single_event( $time, $hook ) { $GLOBALS['digi_cron'][ $hook ] = $time; return true; }
	class WP_REST_Response { public $data; public $status; public $headers = array(); public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; } public function header( $k, $v ) { $this->headers[ $k ] = $v; } public function get_status() { return $this->status; } public function get_data() { return $this->data; } }
	class WP_Error { public $code; public $message; public $data; public function __construct( $code = '', $message = '', $data = '' ) { $this->code = $code; $this->message = $message; $this->data = $data; } }
	class Digi_Request { public $method = 'GET'; public function get_method() { return $this->method; } }
}

/* ---- El núcleo: lo mínimo de sus clases, y sus archivos reales para el recuento. ---- */
namespace Elementor\TemplateLibrary { class Source_Local { const CPT = 'elementor_library'; } }
namespace Elementor\Core\DynamicTags { class Manager {} }
namespace Elementor\Core\Base {
	/** Como el documento real: guarda su entrada y lee sus metadatos con get_post_meta() (toda la entrada a la caché). */
	class Document {
		const TYPE_META_KEY = '_elementor_template_type';
		const ELEMENTOR_DATA_META_KEY = '_elementor_data';
		const BUILT_WITH_ELEMENTOR_META_KEY = '_elementor_edit_mode';
		const STATUS_PUBLISH = 'publish';
		const STATUS_DRAFT = 'draft';
		const STATUS_PRIVATE = 'private';
		const STATUS_AUTOSAVE = 'autosave';
		const STATUS_PENDING = 'pending';
		protected $post;
		public function __construct( array $data ) { $this->post = get_post( $data['post_id'] ); }
		public static function get_properties() { return array( 'has_elements' => true, 'cpt' => array() ); }
		public static function get_property( $key ) { return static::get_properties()[ $key ] ?? null; }
		public static function get_type() { return 'post'; }
		public function get_main_id() { return $this->post->ID; }
		public function get_post() { return $this->post; }
		public function get_json_meta( $key ) {
			$meta = get_post_meta( $this->post->ID, $key, true );
			if ( is_string( $meta ) && ! empty( $meta ) ) $meta = json_decode( $meta, true );
			return empty( $meta ) ? array() : $meta;
		}
		public function get_elements_raw_data( $data = null, $with_html_content = false ) {
			return static::get_property( 'has_elements' ) ? $this->get_json_meta( self::ELEMENTOR_DATA_META_KEY ) : array();
		}
	}
}
namespace Elementor\Docs {
	use Elementor\Core\Base\Document;
	class Post extends Document { public static function get_properties() { return array( 'has_elements' => true, 'cpt' => array( 'post' ) ); } public static function get_type() { return 'wp-post'; } }
	class Page extends Document { public static function get_properties() { return array( 'has_elements' => true, 'cpt' => array( 'page' ) ); } public static function get_type() { return 'wp-page'; } }
	class Library_Page extends Document { public static function get_properties() { return array( 'has_elements' => true, 'cpt' => array( 'elementor_library' ) ); } public static function get_type() { return 'page'; } }
	class Header extends Document { public static function get_type() { return 'header'; } }
	class Kit extends Document { public static function get_properties() { return array( 'has_elements' => false, 'cpt' => array() ); } public static function get_type() { return 'kit'; } }
	class Template extends Document { public static function get_type() { return 'template'; } }
}
namespace Elementor\Modules\GlobalClasses {
	class Global_Classes_Repository { public static function make() { return new self(); } public function all_labels(): array { return $GLOBALS['digi_classes']; } }
}
namespace Elementor {
	/** Como `Documents_Manager`: tipo por metadato o por tipo de entrada, y cada documento creado se queda en memoria. */
	class Digi_Documents {
		public $documents = array();
		private $types    = array( 'post' => Docs\Post::class, 'wp-post' => Docs\Post::class, 'wp-page' => Docs\Page::class, 'page' => Docs\Library_Page::class, 'header' => Docs\Header::class, 'kit' => Docs\Kit::class, 'template' => Docs\Template::class );
		public function get_document_types() { return $this->types; }
		public function get( $post_id ) {
			if ( ! get_post( $post_id ) ) return false;
			if ( ! isset( $this->documents[ $post_id ] ) ) {
				$type = get_post_meta( $post_id, Core\Base\Document::TYPE_META_KEY, true );
				if ( ! $type || ! isset( $this->types[ $type ] ) ) {
					$cpt = array();
					foreach ( $this->types as $name => $class ) foreach ( (array) $class::get_property( 'cpt' ) as $post_type ) $cpt[ $post_type ] = $name;
					$type = $cpt[ get_post_type( $post_id ) ] ?? 'post';
				}
				$class                        = $this->types[ $type ];
				$this->documents[ $post_id ] = new $class( array( 'post_id' => $post_id ) );
			}
			return $this->documents[ $post_id ];
		}
	}
	class Plugin { public static $instance; public $db; public $documents; }
	require __DIR__ . '/../digitalisimo-elements/elementor/includes/db.php';
	require __DIR__ . '/../digitalisimo-elements/elementor/modules/global-classes/usage/css-class-usage.php';
	require __DIR__ . '/../digitalisimo-elements/elementor/modules/global-classes/usage/document-usage.php';
	require __DIR__ . '/../digitalisimo-elements/elementor/modules/global-classes/usage/applied-global-classes-usage.php';
	Plugin::$instance            = new Plugin();
	Plugin::$instance->db        = new DB();
	Plugin::$instance->documents = new Digi_Documents();
}

namespace {
	use Elementor\Plugin;
	use Elementor\Modules\GlobalClasses\Usage\Applied_Global_Classes_Usage;

	$fails = 0;
	function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
	/** Corre `$fn` con las cachés vacías y devuelve [resultado, MB que subió la memoria sobre lo que había]. */
	function digi_measure( callable $fn ) {
		$GLOBALS['digi_cache']        = array();
		Plugin::$instance->documents->documents = array();
		gc_collect_cycles();
		if ( function_exists( 'memory_reset_peak_usage' ) ) memory_reset_peak_usage();
		$base = memory_get_usage();
		$out  = $fn();
		$peak = ( memory_get_peak_usage() - $base ) / 1048576;
		$GLOBALS['digi_cache']        = array();
		Plugin::$instance->documents->documents = array();
		return array( $out, round( $peak, 1 ) );
	}
	/** Lo que responde el núcleo, como lo vería el editor (JSON decodificado). */
	function digi_core() {
		$GLOBALS['digi_cache']        = array();
		Plugin::$instance->documents->documents = array();
		$out = json_decode( json_encode( ( new Applied_Global_Classes_Usage() )->get_detailed_usage() ), true );
		$GLOBALS['digi_cache']        = array();
		Plugin::$instance->documents->documents = array();
		return $out;
	}
	function digi_same( $a, $b ) { if ( ! is_array( $a ) || ! is_array( $b ) ) return false; ksort( $a ); ksort( $b ); return $a === $b; } // El orden de las clases no cuenta (es un objeto); el de los documentos sí.
	function digi_totals( array $usage ) { $out = array(); foreach ( $usage as $class => $pages ) $out[ $class ] = array_sum( array_column( $pages, 'total' ) ); ksort( $out ); return $out; }
	function digi_new_request() { // Lo que no sobrevive a una petición: lo que el proceso recordaba. WP-Cron sí sobrevive.
		if ( class_exists( '\Digitalisimo\Elements\Front\Class_Usage', false ) ) \Digitalisimo\Elements\Front\Class_Usage::reset();
		$GLOBALS['wpdb']->reset_log();
	}
	/** El resultado guardado, decodificado (y vuelto a guardar con `digi_stored( $data )`). */
	function digi_stored( $data = null, $name = 'digitalisimo_elements_class_usage' ) {
		if ( null !== $data ) { $GLOBALS['wpdb']->put( $name, 'z:' . base64_encode( gzdeflate( json_encode( $data ) ) ) ); return $data; }
		$raw = $GLOBALS['wpdb']->row( $name );
		if ( ! is_string( $raw ) ) return null;
		return json_decode( 0 === strpos( $raw, 'z:' ) ? gzinflate( base64_decode( substr( $raw, 2 ) ) ) : $raw, true );
	}

	$file = __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-front/class-class-usage.php';
	if ( ! is_file( $file ) ) {
		list( , $mb ) = digi_measure( function() { return ( new Applied_Global_Classes_Usage() )->get_detailed_usage(); } );
		echo '   Núcleo, ' . DIGI_DOCS . " documentos de 64 KB: sube {$mb} MB\n";
		check( false, "La ruta de uso de clases responde con memoria acotada (hoy sólo contesta el núcleo, que sube {$mb} MB con " . DIGI_DOCS . ' documentos)' );
		echo "Uso de clases con memoria acotada: 1 fallas.\n";
		exit( 1 );
	}
	define( 'DIGITALISIMO_ELEMENTS_FILE', '/sitio/wp-content/plugins/digitalisimo-elements/pro-elements.php' );
	require $file;
	$u = \Digitalisimo\Elements\Front\Class_Usage::class;
	if ( property_exists( $u, 'long' ) ) $u::$long = false; // La prueba corre en línea de órdenes, pero simula peticiones web (lo de un proceso largo, aparte).
	$u::init();
	$route   = '/elementor/v1/global-classes/usage';
	$request = new Digi_Request();
	$wpdb    = $GLOBALS['wpdb'];
	$all     = array( $u::RESULT, $u::STATE, $u::UNTIL, $u::SCAN, $u::FAILED, $u::LOCK, $u::SCAN_LOCK );
	/** Una petición del editor: [datos como los ve el editor, respuesta]. */
	$ask = function() use ( $u, $route, $request ) {
		digi_new_request();
		$response = $u::dispatch( null, $request, $route, array() );
		do_action( 'shutdown' );
		return array( $response instanceof WP_REST_Response ? json_decode( json_encode( $response->data['data'] ), true ) : null, $response );
	};
	/** Lo que hace wp-cron.php: quita el evento de la cola y lo ejecuta, hasta que no quede ninguno. Devuelve cuántos. */
	$cron = function( $max = 2000 ) use ( $u ) {
		$runs = 0;
		while ( isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && $runs < $max ) {
			unset( $GLOBALS['digi_cron'][ $u::HOOK ] );
			digi_new_request();
			$u::cron();
			do_action( 'shutdown' );
			$runs++;
		}
		return $runs;
	};
	/** Otra petición (otro proceso) cambia un documento: se anota al terminar esa petición. */
	$change = function( array $hooks ) use ( $u ) {
		$u::reset();
		$GLOBALS['digi_cache'] = array();
		foreach ( $hooks as $hook ) do_action( ...$hook );
		do_action( 'shutdown' );
		$GLOBALS['digi_cache'] = array();
		Plugin::$instance->documents->documents = array();
	};
	$el       = function( $id, $classes ) { return array( 'id' => $id, 'elType' => 'e-div-block', 'settings' => array( 'classes' => array( '$$type' => 'classes', 'value' => $classes ) ), 'elements' => array() ); };
	$doc      = function( $title, array $elements, $type = 'post', $status = 'publish' ) { return array( $type, $status, $title, array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( $elements ) ) ); };
	$post_obj = (object) array( 'post_type' => 'post' );
	$slow     = array( 'time' => 0, 'refresh' => 0, 'window' => 100, 'bytes' => 1048576 );
	/** Deja el resultado guardado con dos días: toca el recuento de refresco. */
	$age      = function() { $r = digi_stored(); $r['built'] = time() - 2 * 86400; digi_stored( $r ); };
	$fast     = array( 'time' => 600, 'refresh' => 600 );

	// 8 (antes de nada). Otras rutas y métodos siguen en el núcleo, y sin resultado vigente un guardado no anota nada.
	$put = new Digi_Request(); $put->method = 'PUT';
	check( null === $u::dispatch( null, $request, '/elementor/v1/global-classes', array() ) && null === $u::dispatch( null, $put, $route, array() ) && 'ya' === $u::dispatch( 'ya', $request, $route, array() ), 'Otra ruta, otro método o una respuesta ya dada no se tocan' );
	$wpdb->reset_log();
	for ( $i = 10; $i < 40; $i++ ) do_action( 'save_post', $i, get_post( $i ) );
	do_action( 'shutdown' );
	check( array() === $wpdb->marks() && $wpdb->log['queries'] <= 30, "Sin resultado vigente, guardar documentos no anota nada y cuesta como mucho una consulta por documento ({$wpdb->log['queries']})" );

	// 1. Memoria: la nuestra primero (cachés vacías), luego la del núcleo con su código real.
	list( $first, $mb ) = digi_measure( $ask );
	list( $data, $response ) = $first;
	$log = $wpdb->log;
	echo '   Nuestra ruta, ' . DIGI_DOCS . " documentos de 64 KB: sube {$mb} MB ({$log['docs']} documentos leídos en {$log['windows']} ventanas, lote mayor " . round( $log['max_batch'] / 1048576, 2 ) . " MB)\n";
	check( null !== $data && $mb < 24, "La ruta responde subiendo la memoria menos de 24 MB (subió {$mb} MB)" );
	check( array() === $GLOBALS['digi_cache'] && array() === Plugin::$instance->documents->documents, 'No deja nada en la caché de objetos ni en el gestor de documentos' );
	check( $log['max_batch'] <= 2097152 + 2 * DIGI_BYTES, 'Cada lote de documentos leído de la base de datos está acotado por tamaño' );
	list( $core, $core_mb ) = digi_measure( function() { return json_decode( json_encode( ( new Applied_Global_Classes_Usage() )->get_detailed_usage() ), true ); } );
	echo '   Núcleo, los mismos ' . DIGI_DOCS . " documentos: sube {$core_mb} MB\n";
	check( $core_mb > 5 * max( 1, $mb ), "El núcleo sube la memoria con el número de documentos ({$core_mb} MB): es la causa del fallo" );
	check( digi_same( $core, $data ) && count( $data['g-a'] ) > 300, 'La respuesta es idéntica a la del núcleo: clases, documentos, tipos, totales y elementos, en el mismo orden' );
	check( 200 === $response->status && array( 'data', 'meta' ) === array_keys( $response->data ) && is_object( $response->data['data'] ) && array() === $response->data['meta'], 'Misma forma que el núcleo: { data: objeto, meta: [] } con 200' );
	check( $log['docs'] < DIGI_DOCS / 5, "Sólo se decodifican de la base de datos los documentos con alguna propiedad «classes» que pueden usar una clase global ({$log['docs']} leídos de " . DIGI_DOCS . ')' );
	$page = null; foreach ( $data['g-b'] as $row ) if ( DIGI_DOCS + 3 === $row['pageId'] ) $page = $row;
	check( array( 'pageId' => DIGI_DOCS + 3, 'title' => 'Inicio «con comillas»', 'type' => 'wp-page', 'total' => 4, 'elements' => array( 'p2', 'p2', 'p4', 'p1' ) ) === $page, 'Los hijos se cuentan antes que el padre y el tipo es el del documento' );
	check( array( 'r1' ) === $data['g-c'][0]['elements'] && DIGI_DOCS + 8 === $data['g-c'][0]['pageId'] && '"g-' === $log['prefix'], 'Un «classes» con un objeto dentro se cuenta como en el núcleo; la consulta filtra por el comienzo común de las clases («g-»)' );
	$ids = array_merge( ...array_values( array_map( function( $rows ) { return array_column( $rows, 'pageId' ); }, $data ) ) );
	check( ! array_intersect( array( DIGI_DOCS + 2, DIGI_DOCS + 4, DIGI_DOCS + 5, DIGI_DOCS + 6, DIGI_DOCS + 7, DIGI_DOCS + 10 ), $ids ) && in_array( DIGI_DOCS + 9, $ids, true ) && in_array( DIGI_DOCS + 1, $ids, true ), 'Kit, borrador, entrada sin constructor, otro tipo de contenido y tipo excluido no salen; la cabecera y los datos serializados sí' );

	// 2. La segunda petición sale del resultado guardado.
	list( $again, $response ) = $ask();
	check( $again === $data && 0 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'] && $wpdb->log['queries'] <= 2 && 'guardado' === $response->headers['X-Digitalisimo-Class-Usage'], "La segunda petición no lee ningún documento y responde lo mismo ({$wpdb->log['queries']} consultas)" );
	check( (int) $wpdb->row( $u::UNTIL ) > time() + 86400 && is_string( $wpdb->row( $u::RESULT ) ) && strlen( $wpdb->row( $u::RESULT ) ) < 262144 && null === $wpdb->row( $u::STATE ) && null === $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::LOCK ), 'El resultado se guarda en una fila propia con caducidad y pesa poco (' . strlen( (string) $wpdb->row( $u::RESULT ) ) . ' bytes); no queda recuento ni cerrojo' );

	// 3. Cambios de documentos: sólo se vuelve a leer lo que cambió.
	$GLOBALS['digi_over'][11] = $doc( 'Nota 11 editada', array( $el( 'n11', array( 'g-c', 'g-a' ) ) ) );
	$GLOBALS['digi_over'][30] = digi_generated( 30 ); $GLOBALS['digi_over'][30][1] = 'draft'; // A borrador.
	$GLOBALS['digi_over'][41] = $doc( 'Nota 41', array( $el( 'n41', array( 'g-c' ) ) ) );
	$u::reset();
	$GLOBALS['digi_cache'] = array();
	do_action( 'elementor/document/after_save', Plugin::$instance->documents->get( 11 ) );
	do_action( 'save_post', 11, get_post( 11 ) );
	do_action( 'deleted_post_meta', array( 9 ), 20, '_elementor_data' ); // wp_delete_post() borra antes los metadatos.
	$GLOBALS['digi_over'][20] = null; // Borrado (usaba g-a y g-b).
	$GLOBALS['digi_cache']    = array();
	do_action( 'save_post', 30, $post_obj );
	// Migración publica con un UPDATE directo y sólo avisa con transition_post_status.
	$GLOBALS['digi_over'][31] = digi_generated( 30 ); $GLOBALS['digi_over'][31][2] = 'Nota 31, publicada por Migración';
	do_action( 'transition_post_status', 'publish', 'draft', (object) array( 'ID' => 31, 'post_type' => 'post' ) );
	do_action( 'transition_post_status', 'publish', 'publish', (object) array( 'ID' => 32, 'post_type' => 'post' ) );
	// Entradas normales, sin datos del constructor: no cuentan y no se anotan (cientos de notas no piden un recuento).
	for ( $i = 9001; $i < 9100; $i++ ) { do_action( 'save_post', $i, $post_obj ); do_action( 'transition_post_status', 'publish', 'draft', (object) array( 'ID' => $i, 'post_type' => 'post' ) ); }
	do_action( 'updated_post_meta', 5, 41, '_elementor_data' ); // Un importador o el MCP: sin guardado del editor.
	do_action( 'updated_post_meta', 6, 42, '_edit_lock' );      // Otro metadato: no cuenta.
	do_action( 'save_post', 9001, (object) array( 'post_type' => 'revision' ) );
	check( array() === $wpdb->marks(), 'Los cambios de una petición se anotan juntos, al terminar' );
	do_action( 'shutdown' );
	check( array( 11, 20, 30, 31, 41 ) === $wpdb->marks(), 'Se anotan los documentos guardados, borrados, despublicados, publicados sin save_post o con el metadato del constructor escrito; no las revisiones, otros metadatos ni las entradas sin constructor: ' . json_encode( $wpdb->marks() ) );
	$GLOBALS['digi_cache'] = array();
	Plugin::$instance->documents->documents = array();
	list( $after, $response ) = $ask();
	$core = digi_core();
	check( digi_same( $after, $core ) && $after !== $data, 'Tras los cambios la respuesta vuelve a ser la del núcleo' );
	check( 3 === $wpdb->log['docs'] && in_array( 31, array_column( $after['g-a'], 'pageId' ), true ) && 0 === $wpdb->log['windows'] && array() === $wpdb->marks() && 'actualizado' === $response->headers['X-Digitalisimo-Class-Usage'], "Para ello sólo se leyeron los documentos cambiados que siguen publicados ({$wpdb->log['docs']} de " . DIGI_DOCS . '), y las marcas se retiran' );
	check( 'Nota 11 editada' === $after['g-c'][ array_search( 11, array_column( $after['g-c'], 'pageId' ), true ) ]['title'] && ! in_array( 20, array_column( $after['g-a'], 'pageId' ), true ) && ! in_array( 30, array_column( $after['g-b'], 'pageId' ), true ), 'El título nuevo sale, y el borrado y el borrador dejan de salir' );
	// Un proceso largo (un importador) no espera al final para anotar; lo guardado después del cierre, tampoco.
	$u::reset();
	for ( $i = 201; $i <= 230; $i++ ) do_action( 'save_post', $i, $post_obj );
	check( count( $wpdb->marks() ) >= 20, 'Un proceso que cambia muchos documentos los va anotando sin esperar a terminar (' . count( $wpdb->marks() ) . ' de 30 antes del cierre)' );
	do_action( 'shutdown' );
	do_action( 'save_post', 231, $post_obj );
	check( 31 === count( $wpdb->marks() ), 'Lo que se guarda después del cierre de la petición se anota en el acto' );
	list( $data ) = $ask();
	check( digi_same( $data, $core ) && array() === $wpdb->marks(), 'Guardar sin cambiar nada deja la misma respuesta' );

	// 4. Clases: una borrada deja de salir sin recontar; una nueva vuelve a contar el sitio.
	unset( $GLOBALS['digi_classes']['g-b'] );
	list( $after, $response ) = $ask();
	check( ! isset( $after['g-b'] ) && digi_same( $after, digi_core() ) && 0 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'], 'Una clase borrada deja de salir sin leer ningún documento' );
	$GLOBALS['digi_classes']['g-nueva'] = 'Nueva';
	list( $after, $response ) = $ask();
	check( isset( $after['g-nueva'] ) && DIGI_DOCS + 10 === $after['g-nueva'][0]['pageId'] && digi_same( $after, digi_core() ) && $wpdb->log['searches'] >= 3 && 1 === $wpdb->log['docs'] && null === $wpdb->row( $u::SCAN ) && array() === array_diff( array_keys( $GLOBALS['digi_classes'] ), digi_stored()['ids'] ), "Una clase nueva se busca en todo el sitio sin recontarlo ({$wpdb->log['searches']} consultas, {$wpdb->log['docs']} documento leído) y encuentra los documentos que ya la nombraban" );
	list( $again ) = $ask();
	check( $again === $after && 0 === $wpdb->log['searches'] && 0 === $wpdb->log['docs'], 'La clase ya buscada no se vuelve a buscar' );
	$GLOBALS['digi_classes']['777'] = 'Numerica';
	list( $after, $response ) = $ask();
	check( digi_same( $after, digi_core() ) && '' === $wpdb->log['prefix'] && in_array( array( 'pageId' => DIGI_DOCS + 8, 'title' => 'Formas raras', 'type' => 'wp-page', 'total' => 1, 'elements' => array( 'unknown' ) ), $after[777], true ) && in_array( DIGI_DOCS + 3, array_column( $after[777], 'pageId' ), true ), 'Una clase con ID numérico (sin comillas en el JSON: no se puede buscar suelta, se recuenta el sitio) y un elemento sin id se cuentan como en el núcleo, sin filtro por comienzo' );
	unset( $GLOBALS['digi_classes']['777'] );
	$GLOBALS['digi_classes']['g-}{'] = 'Con llaves';
	$GLOBALS['digi_over'][51]        = $doc( 'Nota 51', array( $el( 'n51', array( 'g-}{', 'e-51-loc' ) ) ) );
	$change( array( array( 'save_post', 51, $post_obj ) ) );
	list( $after ) = $ask();
	check( digi_same( $after, digi_core() ) && isset( $after['g-}{'] ) && 51 === $after['g-}{'][0]['pageId'] && '"g-' === $wpdb->log['prefix'], 'Una clase cuyo ID lleva llaves se cuenta: con ID que no son simples el documento se decodifica siempre' );
	unset( $GLOBALS['digi_classes']['g-}{'] );
	$GLOBALS['digi_classes']['g-b'] = 'Titular';
	list( $data ) = $ask();
	$core = digi_core();
	check( digi_same( $data, $core ) && isset( $data['g-b'] ), 'Al volver la clase, vuelve su uso' );

	// 5. Tope de tiempo: sin resultado, 503 hasta terminar; por tramos en WP-Cron; nunca un recuento a medias.
	$wpdb->forget( $all );
	$GLOBALS['digi_limits'] = $slow;
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $response instanceof WP_Error && 503 === $response->data['status'] && isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && null !== $wpdb->row( $u::STATE ) && null !== $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::RESULT ), 'Si el sitio no cabe en el tiempo de una petición: 503, recuento guardado donde se quedó y evento de WP-Cron' );
	check( $wpdb->log['docs'] > 0 && $wpdb->log['docs'] <= 30 && 1 === $wpdb->log['windows'] && $wpdb->log['max_batch'] <= 1048576 + 2 * DIGI_BYTES, "Con el tiempo agotado cada petición lee un solo lote ({$wpdb->log['docs']} documentos)" );
	$GLOBALS['digi_over'][50] = $doc( 'Nota 50 durante el recuento', array( $el( 'n50', array( 'g-c' ) ) ) );
	$change( array( array( 'save_post', 50, $post_obj ) ) );
	$runs = $cron();
	check( $runs > 20 && null !== $wpdb->row( $u::RESULT ) && null === $wpdb->row( $u::STATE ) && null === $wpdb->row( $u::SCAN ) && ! isset( $GLOBALS['digi_cron'][ $u::HOOK ] ), "WP-Cron termina el recuento por tramos ({$runs} tramos) y deja de programarse" );
	$GLOBALS['digi_limits'] = $fast;
	list( $after, $response ) = $ask();
	$core = digi_core();
	check( digi_same( $after, $core ) && in_array( 50, array_column( $after['g-c'], 'pageId' ), true ) && array() === $wpdb->marks(), 'El recuento por tramos da el mismo resultado que el núcleo, con el documento guardado mientras tanto' );
	$data = $after;
	// Un evento de WP-Cron que quedó programado (la petición terminó el recuento antes) no empieza otro.
	$GLOBALS['digi_cron'][ $u::HOOK ] = time();
	$GLOBALS['digi_limits']           = $slow;
	$runs = $cron( 5 );
	check( 1 === $runs && null === $wpdb->row( $u::STATE ) && null === $wpdb->row( $u::SCAN ) && 0 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'] && ! isset( $GLOBALS['digi_cron'][ $u::HOOK ] ), 'Un evento de WP-Cron sin recuento que continuar no empieza uno nuevo ni se vuelve a programar' );
	// Una clase nueva recién aplicada en una página, en un sitio que no cabe en una petición: nunca 200 sin ella. Se
	// busca por ventanas; si no da tiempo, 503 y se sigue donde se quedó (aquí y en WP-Cron), sin recontar el sitio.
	$GLOBALS['digi_classes']['g-reciente'] = 'Reciente';
	$GLOBALS['digi_over'][70]              = $doc( 'Nota 70 con la clase nueva', array( $el( 'n70', array( 'g-reciente', 'g-a' ) ) ) );
	$change( array( array( 'save_post', 70, $post_obj ) ) );
	$GLOBALS['digi_limits'] = $slow + array( 'search' => 500 );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	$going    = digi_stored()['new'] ?? array();
	check( $response instanceof WP_Error && 503 === $response->data['status'] && array( 'g-reciente' ) === ( $going['ids'] ?? null ) && $going['cursor'] > 0 && null === $wpdb->row( $u::SCAN ) && isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && array() === $wpdb->marks(), 'Una clase nueva que no da tiempo a buscar en todo el sitio: 503 (no un 200 sin ella), con la búsqueda guardada donde se quedó' );
	$runs = $cron();
	list( $after, $response ) = $ask();
	check( $runs >= 2 && isset( $after['g-reciente'] ) && array( 70 ) === array_column( $after['g-reciente'], 'pageId' ) && ! isset( digi_stored()['new'] ) && null === $wpdb->row( $u::SCAN ) && digi_same( $after, digi_core() ), "WP-Cron termina la búsqueda por ventanas ({$runs} tramos), sin recontar el sitio, y la clase sale con su uso" );
	// El documento se guarda (y se aplica) ANTES de que su clase nueva exista: al registrarse la clase, se encuentra.
	$GLOBALS['digi_limits']   = $fast;
	$GLOBALS['digi_over'][72] = $doc( 'Nota 72, antes que su clase', array( $el( 'n72', array( 'g-tarde' ) ) ) );
	$change( array( array( 'save_post', 72, $post_obj ) ) );
	list( $after ) = $ask();
	check( ! isset( $after['g-tarde'] ) && array() === $wpdb->marks(), 'Un documento que nombra una clase que aún no existe se aplica sin ella' );
	$GLOBALS['digi_classes']['g-tarde'] = 'Tarde';
	list( $after ) = $ask();
	check( isset( $after['g-tarde'] ) && array( 72 ) === array_column( $after['g-tarde'], 'pageId' ) && digi_same( $after, digi_core() ), 'Al registrarse después la clase, su documento (ya aplicado y sin marca) se encuentra' );
	// Una clase creada a mitad del primer recuento: la petición que lo termina la busca antes de contestar.
	$wpdb->forget( $all );
	unset( $GLOBALS['digi_classes']['g-tarde'] );
	$GLOBALS['digi_limits'] = $slow;
	digi_new_request(); $u::dispatch( null, $request, $route, array() );
	$GLOBALS['digi_classes']['g-tarde'] = 'Tarde';
	$GLOBALS['digi_cron']               = array();
	$GLOBALS['digi_limits']             = $fast;
	list( $after, $response ) = $ask();
	check( 'recuento' === $response->headers['X-Digitalisimo-Class-Usage'] && array( 72 ) === array_column( $after['g-tarde'] ?? array(), 'pageId' ) && digi_same( $after, digi_core() ), 'Una clase creada a mitad del primer recuento sale en la respuesta que lo termina' );
	unset( $GLOBALS['digi_classes']['g-tarde'] );
	list( $data ) = $ask();
	// Con un resultado anterior y el recuento de refresco en curso se sirve el anterior, puesto al día con cada cambio.
	$age();
	$GLOBALS['digi_limits'] = $slow;
	list( $after, $response ) = $ask();
	check( 'guardado-recontando' === $response->headers['X-Digitalisimo-Class-Usage'] && $after === $data && isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && null !== $wpdb->row( $u::SCAN ), 'Un resultado de más de un día se sirve mientras el recuento de refresco empieza' );
	$GLOBALS['digi_over'][71] = $doc( 'Nota 71 durante el recuento', array( $el( 'n71', array( 'g-reciente' ) ) ) );
	$change( array( array( 'save_post', 71, $post_obj ) ) );
	list( $after, $response ) = $ask();
	check( array( 71, 70 ) === array_column( $after['g-reciente'], 'pageId' ) && 1 === $wpdb->log['docs'] && array( 71 ) === $wpdb->marks(), 'Durante el recuento, cada cambio se aplica al resultado que se sirve y sigue anotado para el recuento' );
	list( $again ) = $ask();
	check( $again === $after && 0 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'], 'Mientras WP-Cron avanza, las peticiones no repiten su trabajo' );
	$runs = $cron();
	$GLOBALS['digi_limits'] = $fast;
	list( $after, $response ) = $ask();
	$core = digi_core();
	check( $runs > 5 && digi_same( $after, $core ) && array() === $wpdb->marks() && null === $wpdb->row( $u::SCAN ) && array( 71, 70 ) === array_column( $after['g-reciente'], 'pageId' ), "Al terminar el recuento ({$runs} tramos) la respuesta es la del núcleo y las marcas se retiran" );
	// WP-Cron parado: pasado un minuto sin avance, la petición empuja el recuento.
	$age();
	$GLOBALS['digi_limits'] = $slow;
	list( $after ) = $ask();
	$GLOBALS['digi_cron'] = array(); // Nadie corre el evento.
	$state = digi_stored( null, $u::STATE );
	list( $after ) = $ask();
	check( digi_stored( null, $u::STATE )['cursor'] === $state['cursor'], 'Con el recuento recién avanzado, la petición lo deja a WP-Cron' );
	$wpdb->put( $u::SCAN, (string) ( time() - 120 ) );
	list( $after ) = $ask();
	check( digi_stored( null, $u::STATE )['cursor'] < $state['cursor'] && $wpdb->log['windows'] >= 1, 'Si el recuento lleva más de un minuto parado (WP-Cron no corre), la petición lo empuja' );
	$GLOBALS['digi_limits'] = $fast;
	$cron();
	list( $data ) = $ask();
	$core = digi_core();
	check( digi_same( $data, $core ) && null === $wpdb->row( $u::SCAN ), 'El recuento empujado termina con la respuesta del núcleo' );

	// 7. Cerrojo: otra petición está contando.
	$wpdb->forget( $all );
	$wpdb->put( $u::SCAN_LOCK, ( time() + 60 ) . ':1' );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $response instanceof WP_Error && 0 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'], 'Si otra petición ya está contando, esta no cuenta a la vez: 503 sin leer documentos' );
	$GLOBALS['digi_cron'] = array();
	$wpdb->put( $u::SCAN_LOCK, ( time() - 5 ) . ':1' );
	list( $after ) = $ask();
	check( digi_same( $after, $core ) && null === $wpdb->row( $u::SCAN_LOCK ) && null === $wpdb->row( $u::LOCK ), 'Un cerrojo caducado (la petición que lo tenía murió) se retira y el recuento sigue' );
	// El tramo dura más que su cerrojo y otro proceso lo toma: lo de este no se guarda encima.
	$wpdb->forget( $all );
	$GLOBALS['digi_limits'] = $slow;
	$wpdb->on_bound = function() use ( $wpdb, $u ) { $wpdb->on_bound = function() use ( $wpdb, $u ) { $wpdb->put( $u::SCAN_LOCK, '9999999999:otro' ); }; };
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $response instanceof WP_Error && null === $wpdb->row( $u::STATE ) && '9999999999:otro' === $wpdb->row( $u::SCAN_LOCK ) && $wpdb->log['windows'] >= 1, 'Si el recuento pierde su cerrojo a mitad de un tramo, no guarda su avance sobre el de quien lo tomó' );
	$wpdb->forget( $all );
	$GLOBALS['digi_cron']   = array();
	$GLOBALS['digi_limits'] = $fast;
	$ask();
	// El 503 dice cuándo volver a preguntar, y el tiempo de una petición es el que el núcleo tardaba en un sitio mediano.
	if ( ! method_exists( $u, 'retry_after' ) ) { check( false, 'El 503 de «todavía no se sabe» lleva Retry-After' ); } else {
	$busy  = $u::retry_after( new WP_REST_Response( array( 'code' => $u::PENDING, 'message' => 'x', 'data' => array( 'status' => 503 ) ), 503 ) );
	$other = $u::retry_after( new WP_REST_Response( array( 'code' => 'otro_error' ), 503 ) );
	$fine  = $u::retry_after( new WP_REST_Response( array( 'data' => array() ), 200 ) );
	check( '3' === ( $busy->headers['Retry-After'] ?? '' ) && ! isset( $other->headers['Retry-After'] ) && ! isset( $fine->headers['Retry-After'] ), 'El 503 de «todavía no se sabe» lleva Retry-After; los demás no se tocan' );
	}
	$budget = new ReflectionMethod( $u, 'budget' );
	if ( PHP_VERSION_ID < 80100 ) $budget->setAccessible( true );
	$GLOBALS['digi_limits'] = array();
	$was = ini_get( 'max_execution_time' );
	ini_set( 'max_execution_time', '30' );
	$b30 = $budget->invoke( null, $u::limits() );
	ini_set( 'max_execution_time', '300' );
	$b300 = $budget->invoke( null, $u::limits() );
	ini_set( 'max_execution_time', (string) $was );
	check( 18.0 === (float) $b30 && 20.0 === (float) $b300, "Una petición trabaja hasta 20 s, y nunca más del 60 % del tiempo máximo de PHP (con 30 s: {$b30} s; con 300 s: {$b300} s)" );
	$GLOBALS['digi_limits'] = $fast;
	// Otra petición guarda un resultado más nuevo justo antes de que esta tome el cerrojo: se parte del nuevo.
	$GLOBALS['digi_over'][60] = $doc( 'Nota 60', array( $el( 'n60', array( 'g-c' ) ) ) );
	$change( array( array( 'save_post', 60, $post_obj ) ) );
	$wpdb->on_lock = function() { $r = digi_stored(); $r['p'][ DIGI_DOCS + 1 ][0] = 'Cabecera, por otra petición'; digi_stored( $r ); };
	list( $after ) = $ask();
	$titles = array_column( $after['g-c'], 'title', 'pageId' );
	check( 'Cabecera, por otra petición' === ( $titles[ DIGI_DOCS + 1 ] ?? '' ) && 'Nota 60' === ( $titles[60] ?? '' ) && array() === $wpdb->marks(), 'Si otra petición guardó un resultado más nuevo que el leído aquí, no se pisa: los cambios se aplican sobre el nuevo' );
	$r = digi_stored(); $r['p'][ DIGI_DOCS + 1 ][0] = 'Cabecera'; digi_stored( $r );
	$core = digi_core();
	// La base de datos no acepta el resultado: se contesta (lo contado vale) y nada queda a medias; si ni el recuento
	// en curso se puede guardar, contesta el núcleo, como antes.
	$wpdb->forget( $all );
	$wpdb->fail = $u::RESULT;
	list( $after, $response ) = $ask();
	check( digi_same( $after, $core ) && null === $wpdb->row( $u::RESULT ) && null === $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::LOCK ), 'Si el resultado no se puede guardar, la petición contesta igual y no deja un recuento atascado' );
	list( $after ) = $ask();
	check( digi_same( $after, $core ) && $wpdb->log['windows'] > 1 && 0 === strpos( (string) $wpdb->row( $u::FAILED ), '1' ), 'Un solo fallo al guardar no deja la ruta en manos del núcleo: la siguiente petición lo vuelve a intentar' );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( null === $response && 0 === $wpdb->log['windows'] && 0 === $wpdb->log['docs'], 'Tras el segundo fallo seguido no se vuelve a contar todo el sitio en cada petición: durante una hora contesta el núcleo' );
	$wpdb->put( $u::FAILED, (string) ( time() - 2 * 3600 ) );
	$wpdb->fail = '';
	list( $after ) = $ask();
	check( digi_same( $after, $core ) && null === $wpdb->row( $u::FAILED ) && null !== $wpdb->row( $u::RESULT ), 'Pasada la hora se vuelve a intentar, y un guardado que sale bien quita la marca del fallo' );
	$wpdb->forget( $all );
	$wpdb->fail             = $u::STATE;
	$GLOBALS['digi_limits'] = $slow;
	digi_new_request();
	$first = $u::dispatch( null, $request, $route, array() );
	$GLOBALS['digi_cron'] = array();
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $first instanceof WP_Error && null === $response && null === $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::STATE ) && ! isset( $GLOBALS['digi_cron'][ $u::HOOK ] ), 'Si el recuento por tramos no se puede guardar dos veces seguidas, contesta el núcleo y no queda nada programado (la primera, 503: se reintenta)' );
	$wpdb->fail             = '';
	$GLOBALS['digi_limits'] = $fast;
	// Con un resultado anterior, lo que haya que guardar y la base de datos rechace no se repite sin fin.
	$wpdb->forget( $all );
	$ask();
	$GLOBALS['digi_classes']['g-fallo'] = 'Otra más';
	$wpdb->fail                        = $u::RESULT;
	digi_new_request();
	$first = $u::dispatch( null, $request, $route, array() );
	$GLOBALS['digi_cron'] = array();
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $first instanceof WP_Error && null === $response && (int) $wpdb->row( $u::FAILED ) > 0 && null === $wpdb->row( $u::SCAN ) && ! isset( $GLOBALS['digi_cron'][ $u::HOOK ] ), 'Si la búsqueda de una clase nueva no se puede guardar dos veces seguidas, contesta el núcleo (la primera, 503)' );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( null === $response && 0 === $wpdb->log['windows'] && 0 === $wpdb->log['searches'], 'Y no se repite en cada petición' );
	unset( $GLOBALS['digi_classes']['g-fallo'] );
	$wpdb->forget( $u::FAILED );
	$GLOBALS['digi_over'][88] = $doc( 'Nota 88', array( $el( 'n88', array( 'g-a' ) ) ) );
	$change( array( array( 'save_post', 88, $post_obj ) ) );
	for ( $k = 0, $docs = array(); $k < 3; $k++ ) { digi_new_request(); $response = $u::dispatch( null, $request, $route, array() ); $docs[] = null === $response ? $wpdb->log['docs'] : -1; }
	check( array( -1, 1, 0 ) === $docs && (int) $wpdb->row( $u::FAILED ) > 0 && array( 88 ) === $wpdb->marks(), 'Si lo anotado no se puede guardar en el resultado, 503 y un reintento; después contesta el núcleo, la marca se conserva y no se reintenta en cada petición: ' . json_encode( $docs ) );
	$GLOBALS['digi_cron'] = array();
	$wpdb->fail = '';
	$wpdb->forget( $u::FAILED );
	list( $after ) = $ask();
	check( in_array( 88, array_column( $after['g-a'], 'pageId' ), true ) && array() === $wpdb->marks(), 'Cuando la base de datos vuelve a aceptar, la marca se aplica' );
	$age();
	$wpdb->fail             = $u::RESULT;
	$GLOBALS['digi_limits'] = $slow;
	list( $after ) = $ask();
	$runs  = $cron();
	list( $after ) = $ask(); // Un fallo solo: se vuelve a intentar una vez.
	$retry = $cron();
	$again = $cron();
	list( $after, $response ) = $ask();
	check( $runs > 5 && $retry > 5 && 0 === $again && (int) $wpdb->row( $u::FAILED ) > 0 && null === $wpdb->row( $u::SCAN ) && 'guardado' === $response->headers['X-Digitalisimo-Class-Usage'] && ! isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && 0 === $wpdb->log['windows'], "Si el recuento de refresco no se puede guardar ({$runs} tramos, y {$retry} al reintentar), no vuelve a empezar en cada petición: sigue valiendo el anterior" );
	$wpdb->fail = $u::STATE;
	$wpdb->forget( $all );
	for ( $k = 0, $wins = array(); $k < 3; $k++ ) { digi_new_request(); $response = $u::dispatch( null, $request, $route, array() ); $wins[] = null === $response ? $wpdb->log['windows'] : -1; }
	check( array( -1, 1, 0 ) === $wins && (int) $wpdb->row( $u::FAILED ) > 0, 'Si el recuento por tramos no se puede guardar, 503 y un reintento; después contesta el núcleo y no se repite el primer tramo en cada petición: ' . json_encode( $wins ) );
	$GLOBALS['digi_cron'] = array();
	$wpdb->fail             = '';
	$GLOBALS['digi_limits'] = $fast;
	$wpdb->forget( $all );

	// 9. Nunca un 200 con cambios anotados sin aplicar (quien borra una clase que parece «sin uso» no la recupera).
	$GLOBALS['digi_classes']['g-sola'] = 'Sin uso todavía';
	list( $data ) = $ask();
	check( ! isset( $data['g-sola'] ) && array() === $wpdb->marks(), 'Una clase que nadie usa no sale (el editor la muestra «sin uso»)' );
	// a) Muchos cambios juntos (más de una tanda) y sin tiempo: 503, nada se borra sin aplicar, WP-Cron sigue.
	$GLOBALS['digi_over'][80] = $doc( 'Nota 80 con la clase', array( $el( 'n80', array( 'g-sola' ) ) ) );
	$hooks = array( array( 'save_post', 80, $post_obj ) );
	for ( $i = 2001; $i <= 2400; $i++ ) $hooks[] = array( 'save_post', $i, $post_obj );
	$change( $hooks );
	$GLOBALS['digi_limits'] = array( 'time' => 0, 'refresh' => 0, 'marks' => 300 );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	$left     = count( $wpdb->marks() );
	check( $response instanceof WP_Error && 503 === $response->data['status'] && $left > 300 && $left < 401 && isset( $GLOBALS['digi_cron'][ $u::HOOK ] ) && null === $wpdb->row( $u::SCAN ), "Con 401 cambios anotados y sin tiempo para aplicarlos: 503, no un resultado viejo; quedan anotados los {$left} sin aplicar y no se empieza un recuento que los borre" );
	$runs = $cron( 50 );
	list( $after, $response ) = $ask();
	check( $runs > 1 && isset( $after['g-sola'] ) && 80 === $after['g-sola'][0]['pageId'] && array() === $wpdb->marks() && digi_same( $after, digi_core() ), "WP-Cron aplica lo anotado por tandas ({$runs}) y la clase recién aplicada sale" );
	// Con tiempo, los mismos 401 cambios se aplican en la petición.
	$GLOBALS['digi_over'][81] = $doc( 'Nota 81 con la clase', array( $el( 'n81', array( 'g-sola' ) ) ) );
	$hooks[0] = array( 'save_post', 81, $post_obj );
	$change( $hooks );
	$GLOBALS['digi_limits'] = $fast + array( 'marks' => 300 );
	list( $after, $response ) = $ask();
	check( array( 81, 80 ) === array_column( $after['g-sola'], 'pageId' ) && array() === $wpdb->marks() && 0 === $wpdb->log['windows'] && $wpdb->log['mark_reads'] >= 2, 'Con tiempo, cientos de cambios se aplican en la misma petición, sin recontar el sitio' );
	// b) Otra petición está escribiendo el resultado: con cambios anotados, 503; sin ellos, el resultado vale.
	$GLOBALS['digi_limits'] = array( 'time' => 600, 'refresh' => 0 );
	$wpdb->put( $u::LOCK, ( time() + 60 ) . ':1' );
	list( $after ) = $ask();
	check( isset( $after['g-sola'] ), 'Con el cerrojo del resultado ocupado y nada anotado, el resultado guardado vale' );
	$GLOBALS['digi_over'][82] = $doc( 'Nota 82 con la clase', array( $el( 'n82', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 82, $post_obj ) ) );
	digi_new_request();
	$response = $u::dispatch( null, $request, $route, array() );
	check( $response instanceof WP_Error && 503 === $response->data['status'] && array( 82 ) === $wpdb->marks(), 'Con el cerrojo del resultado ocupado y un cambio anotado: 503, no el resultado sin ese cambio' );
	$wpdb->put( $u::LOCK, ( time() - 1 ) . ':1' );
	list( $after ) = $ask();
	check( 82 === $after['g-sola'][0]['pageId'] && array() === $wpdb->marks() && null === $wpdb->row( $u::LOCK ), 'Si quien tenía el cerrojo murió, la siguiente petición lo retira en cuanto caduca y aplica el cambio' );
	$GLOBALS['digi_limits'] = $fast;
	// El primer recuento, por tramos: la petición que lo termina aplica lo anotado mientras tanto.
	$wpdb->forget( $all );
	$GLOBALS['digi_limits'] = $slow;
	digi_new_request(); $u::dispatch( null, $request, $route, array() );
	$GLOBALS['digi_over'][87] = $doc( 'Nota 87', array( $el( 'n87', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 87, $post_obj ) ) );
	$GLOBALS['digi_cron']   = array();
	$GLOBALS['digi_limits'] = $fast;
	list( $after, $response ) = $ask();
	check( 'recuento' === $response->headers['X-Digitalisimo-Class-Usage'] && in_array( 87, array_column( $after['g-sola'], 'pageId' ), true ) && array() === $wpdb->marks() && digi_same( $after, digi_core() ), 'La petición que termina el primer recuento contesta con lo anotado durante el recuento' );
	// c) La petición que termina un recuento aplica antes lo anotado: clase nueva + documento cambiado, de una vez.
	$GLOBALS['digi_classes']['g-fin'] = 'Otra nueva';
	$GLOBALS['digi_over'][83]         = $doc( 'Nota 83', array( $el( 'n83', array( 'g-fin', 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 83, $post_obj ) ) );
	list( $after, $response ) = $ask();
	check( $wpdb->log['windows'] > 1 && 83 === $after['g-fin'][0]['pageId'] && in_array( 83, array_column( $after['g-sola'], 'pageId' ), true ) && array() === $wpdb->marks() && digi_same( $after, digi_core() ), 'La petición que termina el recuento contesta con lo anotado ya aplicado' );
	// Un recuento parado que esta petición termina: lo anotado durante el recuento también sale.
	$GLOBALS['digi_classes']['g-fin2'] = 'Y otra';
	$ask();
	$age();
	$GLOBALS['digi_limits'] = $slow;
	list( $after ) = $ask();
	$GLOBALS['digi_cron']     = array();
	$GLOBALS['digi_over'][84] = $doc( 'Nota 84', array( $el( 'n84', array( 'g-fin2' ) ) ) );
	$change( array( array( 'save_post', 84, $post_obj ) ) );
	$wpdb->put( $u::SCAN, (string) ( time() - 120 ) );
	$GLOBALS['digi_limits'] = $fast;
	list( $after, $response ) = $ask();
	check( null === $wpdb->row( $u::SCAN ) && isset( $after['g-fin2'] ) && 84 === $after['g-fin2'][0]['pageId'] && array() === $wpdb->marks() && digi_same( $after, digi_core() ), 'Al terminar un recuento parado, lo anotado mientras tanto sale en esa misma respuesta' );
	unset( $GLOBALS['digi_classes']['g-fin'], $GLOBALS['digi_classes']['g-fin2'] );
	// Dos peticiones a la vez: otra aplica y borra la marca justo después de que esta mire qué hay anotado. Las dos
	// contestan con el cambio (antes, esta servía la copia que había leído antes, sin él).
	$GLOBALS['digi_over'][89] = $doc( 'Nota 89', array( $el( 'n89', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 89, $post_obj ) ) );
	$other = null;
	$wpdb->on_bound = function() use ( $u, $request, $route, &$other ) { $other = $u::dispatch( null, $request, $route, array() ); };
	list( $after, $response ) = $ask();
	$theirs = $other instanceof WP_REST_Response ? json_decode( json_encode( $other->data['data'] ), true ) : null;
	check( null !== $theirs && in_array( 89, array_column( $theirs['g-sola'], 'pageId' ), true ) && null !== $after && in_array( 89, array_column( $after['g-sola'], 'pageId' ), true ) && array() === $wpdb->marks(), 'Dos peticiones a la vez: las dos contestan con el cambio anotado, también la que encontró la marca ya aplicada por la otra' );
	// Lo mismo si la otra petición la aplica antes de que esta lea nada: aquí no hay marca, y el resultado leído ya lo trae.
	$GLOBALS['digi_over'][90] = $doc( 'Nota 90', array( $el( 'n90', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 90, $post_obj ) ) );
	$wpdb->on_lock = function() use ( $u, $request, $route, &$other ) { };
	$ask();
	list( $after ) = $ask();
	check( in_array( 90, array_column( $after['g-sola'], 'pageId' ), true ), 'Con la marca ya aplicada por otra petición, el resultado que se lee después la trae' );
	$wpdb->on_lock = null;
	// El MISMO documento se vuelve a guardar mientras la petición trabaja: su fila es la misma (cambia su hora), así que
	// sigue contando como anotado al llegar, y la respuesta trae el cambio.
	$GLOBALS['digi_over'][91] = $doc( 'Nota 91', array( $el( 'n91', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 91, $post_obj ) ) );
	$wpdb->on_bound = function() use ( $change, $post_obj ) { $change( array( array( 'save_post', 91, $post_obj ) ) ); };
	list( $after, $response ) = $ask();
	check( null !== $after && in_array( 91, array_column( $after['g-sola'], 'pageId' ), true ), 'Volver a guardar el mismo documento durante la petición no lo saca de la respuesta' );
	$GLOBALS['digi_over'][92] = $doc( 'Nota 92', array( $el( 'n92', array( 'g-sola' ) ) ) );
	$change( array( array( 'save_post', 92, $post_obj ) ) );
	$wpdb->on_lock = function() use ( $change, $post_obj ) { $change( array( array( 'save_post', 92, $post_obj ) ) ); };
	list( $after, $response ) = $ask();
	check( null !== $after && in_array( 92, array_column( $after['g-sola'], 'pageId' ), true ), 'Tampoco si se vuelve a guardar mientras la petición espera el cerrojo' );
	$wpdb->on_lock = null;
	list( $after ) = $ask();
	check( array() === $wpdb->marks() && digi_same( $after, digi_core() ), 'Y nada queda anotado de más' );
	// La base de datos rechaza la marca (un interbloqueo, la conexión): el resultado deja de valer y se vuelve a contar.
	$GLOBALS['digi_over'][93] = $doc( 'Nota 93', array( $el( 'n93', array( 'g-sola' ) ) ) );
	$wpdb->failmark = true;
	$change( array( array( 'save_post', 93, $post_obj ) ) );
	$wpdb->failmark = false;
	list( $after, $response ) = $ask();
	check( array() === $wpdb->marks() && 'recuento' === $response->headers['X-Digitalisimo-Class-Usage'] && in_array( 93, array_column( $after['g-sola'], 'pageId' ), true ), 'Si un cambio no se pudo anotar, no se sirve el resultado guardado: se vuelve a contar' );
	// Un proceso largo (WP-CLI, WP-Cron) anota cada cambio en el acto: puede seguir horas con otra cosa, o morir.
	$u::reset();
	if ( property_exists( $u, 'long' ) ) $u::$long = true;
	do_action( 'save_post', 94, $post_obj );
	check( array( 94 ) === $wpdb->marks(), 'Un proceso largo anota su único cambio sin esperar a terminar ni a otro cambio' );
	if ( property_exists( $u, 'long' ) ) $u::$long = false;
	$ask();
	// d) Un sitio con mucha edición no se queda en 503: cada petición aplica lo anotado hasta que llegó, y contesta.
	$codes = array();
	for ( $round = 0; $round < 6; $round++ ) {
		$hooks = array();
		for ( $i = 0; $i < 60; $i++ ) $hooks[] = array( 'save_post', 1000 + 60 * $round + $i, $post_obj );
		$change( $hooks );
		// Mientras esta petición trabaja, otra entrada se guarda: es posterior a la petición y no la frena.
		$wpdb->on_lock = function() use ( $wpdb, $u, $round ) { $wpdb->put( $u::MARK . ( 2900 + $round ), 'otra-' . $round ); };
		list( $after, $response ) = $ask();
		$codes[] = $response instanceof WP_REST_Response ? 200 : 503;
	}
	check( array( 200, 200, 200, 200, 200, 200 ) === $codes && 1 === count( $wpdb->marks() ), 'Con ediciones continuas (60 documentos entre petición y petición, y otro durante cada una) todas las peticiones contestan 200: ' . json_encode( $codes ) );
	list( $after ) = $ask();
	check( array() === $wpdb->marks() && digi_same( $after, digi_core() ), 'Lo guardado durante una petición se aplica en la siguiente' );
	// e) Un proceso largo que vio «no hay resultado» empieza a anotar en cuanto alguien pide el recuento.
	$wpdb->forget( $all );
	$u::reset();
	do_action( 'save_post', 85, $post_obj );
	$u::dispatch( null, $request, $route, array() ); // Otra petición cuenta el sitio; este proceso sigue vivo.
	do_action( 'save_post', 86, $post_obj );
	do_action( 'shutdown' );
	check( array( 86 ) === $wpdb->marks(), 'Un proceso largo anota sus cambios desde que existe un resultado, sin esperar: ' . json_encode( $wpdb->marks() ) );
	// f) Desactivar el plugin invalida lo guardado: lo que cambie mientras tanto no se anota.
	list( $after, $response ) = $ask();
	check( 0 === strpos( $response->headers['X-Digitalisimo-Class-Usage'], 'guardado' ) && 0 === $wpdb->log['windows'] && array() === $wpdb->marks(), 'Antes de desactivar, el resultado guardado sirve' );
	do_action( 'deactivate_digitalisimo-elements/pro-elements.php' );
	list( $after, $response ) = $ask();
	check( 'recuento' === $response->headers['X-Digitalisimo-Class-Usage'] && $wpdb->log['windows'] > 1 && digi_same( $after, digi_core() ), 'Tras desactivar y reactivar el plugin se vuelve a contar el sitio' );
	$uninstall = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/uninstall.php' );
	check( false !== strpos( $uninstall, 'digitalisimo_elements_class_usage' ) && false !== strpos( $uninstall, "wp_clear_scheduled_hook( 'digitalisimo_elements_class_usage_scan' )" ), 'Al desinstalar se borran las filas del recuento y su evento' );
	unset( $GLOBALS['digi_classes']['g-sola'] );
	$core = digi_core();

	// 11. a) Una clase borrada que vuelve con el mismo ID (un kit importado): el uso de los documentos guardados mientras
	// no existía sigue ahí, tanto si se volvieron a leer por estar anotados como por la búsqueda de otra clase nueva.
	$wpdb->forget( $all );
	$GLOBALS['digi_cron']             = array();
	$GLOBALS['digi_classes']['g-kit'] = 'Del kit';
	$GLOBALS['digi_over'][95]         = $doc( 'Nota 95', array( $el( 'n95', array( 'g-kit' ) ) ) );
	list( $after ) = $ask();
	unset( $GLOBALS['digi_classes']['g-kit'] );
	$GLOBALS['digi_over'][95] = $doc( 'Nota 95', array( $el( 'n95', array( 'g-kit', 'g-a', 'g-otra' ) ) ) );
	$change( array( array( 'save_post', 95, $post_obj ) ) );
	list( $gone ) = $ask();
	$GLOBALS['digi_classes']['g-otra'] = 'Otra, registrada después';
	list( $mid ) = $ask();
	$searched = $wpdb->log['searches'];
	$GLOBALS['digi_classes']['g-kit'] = 'Del kit';
	list( $back ) = $ask();
	check( isset( $after['g-kit'] ) && ! isset( $gone['g-kit'] ) && $searched > 0 && array( 95 ) === array_column( $mid['g-otra'] ?? array(), 'pageId' ) && array( 95 ) === array_column( $back['g-kit'] ?? array(), 'pageId' ) && digi_same( $back, digi_core() ) && 0 === $wpdb->log['windows'] && 0 === $wpdb->log['searches'], 'Una clase borrada que vuelve con el mismo ID conserva su uso en los documentos guardados mientras no existía: ' . json_encode( array_column( $back['g-kit'] ?? array(), 'pageId' ) ) );
	// b) Un solo fallo pasajero al guardar: 503 (se reintenta) y la ruta no queda una hora en manos del núcleo.
	$GLOBALS['digi_over'][96] = $doc( 'Nota 96', array( $el( 'n96', array( 'g-kit' ) ) ) );
	$change( array( array( 'save_post', 96, $post_obj ) ) );
	$wpdb->fail = $u::RESULT;
	list( , $first ) = $ask();
	$wpdb->fail = '';
	list( $after, $response ) = $ask();
	check( $first instanceof WP_Error && 503 === ( $first->data['status'] ?? 0 ) && $response instanceof WP_REST_Response && in_array( 96, array_column( $after['g-kit'] ?? array(), 'pageId' ), true ) && null === $wpdb->row( $u::FAILED ) && 0 === $wpdb->log['windows'], 'Un solo fallo pasajero al guardar el resultado: 503, la siguiente petición lo aplica y no queda marca de fallo' );
	// c) Un cambio que no se pudo anotar durante un recuento por tramos que ya pasó por ese documento: el recuento se descarta.
	$wpdb->forget( $all );
	$GLOBALS['digi_cron']   = array();
	$GLOBALS['digi_limits'] = $slow;
	$ask();
	$ask();
	$top  = digi_max_id(); // El documento más nuevo: el recuento (del más nuevo al más antiguo) ya pasó por él.
	$kept = $GLOBALS['digi_over'][ $top ] ?? null;
	$GLOBALS['digi_over'][ $top ] = $doc( 'La más nueva', array( $el( 'ntop', array( 'g-kit' ) ) ) );
	$wpdb->failmark               = true;
	$change( array( array( 'save_post', $top, $post_obj ) ) );
	$wpdb->failmark = false;
	check( null === $wpdb->row( $u::STATE ) && null === $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::UNTIL ), 'Si un cambio no se pudo anotar durante un recuento por tramos, el recuento en curso se descarta' );
	$GLOBALS['digi_limits'] = $fast;
	list( $after ) = $ask();
	check( in_array( $top, array_column( $after['g-kit'] ?? array(), 'pageId' ), true ) && digi_same( $after, digi_core() ), 'Y el recuento siguiente trae ese cambio' );
	// …también si un tramo estaba leyendo en ese momento: no lo deja guardado otra vez.
	$wpdb->forget( $all );
	$GLOBALS['digi_cron']   = array();
	$GLOBALS['digi_limits'] = $slow;
	$ask();
	$GLOBALS['digi_over'][ $top ] = $doc( 'La más nueva', array( $el( 'ntop', array( 'g-otra' ) ) ) );
	$wpdb->on_window              = function() use ( $wpdb, $change, $post_obj, $top ) { $wpdb->failmark = true; $change( array( array( 'save_post', $top, $post_obj ) ) ); $wpdb->failmark = false; };
	list( , $response ) = $ask();
	check( $response instanceof WP_Error && null === $wpdb->row( $u::STATE ) && null === $wpdb->row( $u::SCAN ) && null === $wpdb->row( $u::RESULT ), 'Un tramo que estaba leyendo cuando el cambio no se pudo anotar no vuelve a dejar guardado ese recuento' );
	$GLOBALS['digi_limits'] = $fast;
	list( $after ) = $ask();
	check( in_array( $top, array_column( $after['g-otra'] ?? array(), 'pageId' ), true ) && digi_same( $after, digi_core() ), 'Y el recuento siguiente trae ese cambio, también entonces' );
	if ( null === $kept ) unset( $GLOBALS['digi_over'][ $top ] ); else $GLOBALS['digi_over'][ $top ] = $kept;
	$wpdb->forget( $all );
	$ask();
	// d) Una clase creada mientras se busca otra no devuelve la búsqueda al principio: aunque lleguen clases sin parar,
	// la tanda empezada termina.
	$GLOBALS['digi_cron']      = array();
	$GLOBALS['digi_limits']    = $slow + array( 'search' => 1000 );
	$GLOBALS['digi_over'][97]  = $doc( 'Nota 97', array( $el( 'n97', array( 'g-n0', 'g-n5' ) ) ) );
	$codes                     = '';
	for ( $i = 0; $i < 12; $i++ ) {
		if ( 0 === $i % 2 ) $GLOBALS['digi_classes'][ 'g-n' . intdiv( $i, 2 ) ] = 'Nueva ' . $i;
		list( , $response ) = $ask();
		$codes .= $response instanceof WP_REST_Response ? '2' : '5';
		if ( 3 === $i ) $going = digi_stored()['new'] ?? array();
	}
	$counted = array_values( array_intersect( array( 'g-n0', 'g-n1', 'g-n2', 'g-n3', 'g-n4', 'g-n5' ), (array) digi_stored()['ids'] ) );
	check( array( 'g-n0' ) === ( $going['ids'] ?? null ) && (int) ( $going['cursor'] ?? 0 ) > 0 && in_array( 'g-n0', $counted, true ), 'Con una clase nueva cada dos peticiones, la búsqueda empezada sigue por donde iba y termina: ' . $codes . ' ' . json_encode( $counted ) );
	for ( $i = 0; $i < 12 && ! $response instanceof WP_REST_Response; $i++ ) list( $after, $response ) = $ask();
	if ( ! $response instanceof WP_REST_Response ) $after = null; else list( $after ) = $ask();
	check( null !== $after && array( 97 ) === array_column( $after['g-n0'] ?? array(), 'pageId' ) && array( 97 ) === array_column( $after['g-n5'] ?? array(), 'pageId' ) && digi_same( $after, digi_core() ), "Y cuando dejan de llegar, todas quedan contadas en pocas peticiones ({$i})" );
	for ( $i = 0; $i < 6; $i++ ) unset( $GLOBALS['digi_classes'][ 'g-n' . $i ] );
	unset( $GLOBALS['digi_classes']['g-kit'], $GLOBALS['digi_classes']['g-otra'] );
	$GLOBALS['digi_limits'] = $fast;
	$GLOBALS['digi_cron']   = array();
	$core                   = digi_core();

	// 6. Tope del resultado: lo que no cabe sale resumido por clase, con el total exacto.
	$wpdb->forget( $all );
	$GLOBALS['digi_classes']['g-libre'] = 'Libre';
	$GLOBALS['digi_limits']             = $fast + array( 'pairs' => 60 );
	list( $capped, $response ) = $ask();
	$listed = 0; foreach ( $capped as $rows ) $listed += count( $rows );
	check( digi_totals( $capped ) === digi_totals( $core ) && count( $capped ) === count( $core ) && ! isset( $capped['g-libre'] ), 'Con el resultado topado, cada clase conserva su total exacto y ninguna clase usada desaparece' );
	$last = end( $capped['g-a'] );
	check( $listed < 80 && (bool) preg_match( '/^Nota \d+ \(y \d+ documentos más\)$/', $last['title'] ) && $last['pageId'] > 0 && array() === $last['elements'] && $capped['g-a'][0] === $core['g-a'][0], "Se listan los documentos más nuevos ({$listed} filas) y el resto sale en una fila de resumen («{$last['title']}»)" );
	// Un documento nuevo (por encima del resumen) se añade sin recontar.
	$new = digi_max_id() + 1;
	$GLOBALS['digi_over'][ $new ] = $doc( 'Página nueva', array( $el( 'nv1', array( 'g-a' ) ) ), 'page' );
	$change( array( array( 'save_post', $new, (object) array( 'post_type' => 'page' ) ) ) );
	list( $after ) = $ask();
	check( $new === $after['g-a'][0]['pageId'] && 1 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'] && digi_totals( $after )['g-a'] === digi_totals( $capped )['g-a'] + 1, 'Con el resultado topado, un documento nuevo se añade leyendo sólo ese documento' );
	// Una clase libre que se aplica a un documento antiguo, ya resumido, deja de parecer libre en la siguiente petición.
	$GLOBALS['digi_over'][100] = $doc( 'Nota 100 con la clase libre', array( $el( 'n100', array( 'g-libre', 'g-libre' ) ) ) );
	$change( array( array( 'save_post', 100, $post_obj ) ) );
	list( $after ) = $ask();
	check( isset( $after['g-libre'] ) && array( 'pageId' => 100, 'title' => 'Nota 100 con la clase libre', 'type' => 'wp-post', 'total' => 2, 'elements' => array() ) === $after['g-libre'][0] && 1 === $wpdb->log['docs'] && 0 === $wpdb->log['windows'], 'Con el resultado topado, una clase libre aplicada a un documento ya resumido deja de parecer libre sin recontar' );
	$change( array( array( 'save_post', 100, $post_obj ) ) );
	list( $again ) = $ask();
	check( $again === $after && digi_totals( $again )['g-a'] >= digi_totals( digi_core() )['g-a'], 'Volver a guardarlo no lo suma dos veces, y ningún total baja del real' );
	unset( $GLOBALS['digi_classes']['g-libre'] );
	$GLOBALS['digi_limits'] = $fast;

	// 8. Red: cada sitio anota en su tabla.
	$GLOBALS['digi_multi'] = true;
	$wpdb->put( $u::UNTIL, (string) ( time() + 3600 ), 'wp_2_options' );
	$u::reset();
	do_action( 'save_post', 72, $post_obj );
	switch_to_blog( 2 );
	do_action( 'save_post', 73, $post_obj );
	restore_current_blog();
	do_action( 'shutdown' );
	check( in_array( 72, $wpdb->marks( 'wp_options' ), true ) && array( 73 ) === $wpdb->marks( 'wp_2_options' ) && ! in_array( 73, $wpdb->marks( 'wp_options' ), true ) && 1 === $GLOBALS['digi_blog'] && 'wp_options' === $wpdb->options, 'En una red, cada documento cambiado se anota en la tabla de su sitio' );
	$GLOBALS['digi_multi'] = false;
	// El resultado caducó sin que nadie lo pidiera: se deja de anotar y se retiran sus filas y las marcas viejas.
	$wpdb->forget( $u::MARK . '72' );
	$wpdb->put( $u::UNTIL, (string) ( time() - 10 ) );
	$wpdb->put( $u::MARK . '74', sprintf( '%016d', ( time() - 20 ) * 1000000 ) );
	$u::reset();
	do_action( 'save_post', 75, $post_obj );
	do_action( 'shutdown' );
	check( array() === $wpdb->marks() && null === $wpdb->row( $u::UNTIL ) && null === $wpdb->row( $u::RESULT ), 'Con el resultado caducado se deja de anotar y las filas y marcas viejas se retiran' );
	// …pero no lo que anote un recuento que empieza justo cuando se retira la caducidad: hasta dónde borrar se miró antes.
	$wpdb->put( $u::UNTIL, (string) ( time() - 10 ) );
	$wpdb->put( $u::MARK . '74', sprintf( '%016d', ( time() - 20 ) * 1000000 ) );
	$wpdb->on_cas = function() use ( $wpdb, $u ) { $wpdb->put( $u::UNTIL, (string) ( time() + 3600 ) ); $wpdb->put( $u::MARK . '76', 'de-otro-proceso' ); };
	$u::reset();
	do_action( 'save_post', 75, $post_obj );
	do_action( 'shutdown' );
	check( array( 76 ) === $wpdb->marks() && null === $wpdb->on_cas, 'Al retirar un resultado caducado no se borra lo que otro proceso anota mientras tanto: ' . json_encode( $wpdb->marks() ) );
	$wpdb->forget( array( $u::UNTIL, $u::MARK . '76' ) );
	list( $after ) = $ask();
	check( null !== $after && null !== $wpdb->row( $u::RESULT ), 'Un resultado caducado se vuelve a contar en la siguiente petición' );

	// Sin clases globales no se lee nada.
	$GLOBALS['digi_classes'] = array();
	$wpdb->forget( $all );
	list( $after, $response ) = $ask();
	check( array() === $after && is_object( $response->data['data'] ) && 0 === $wpdb->log['queries'], 'Sin clases globales la respuesta es un objeto vacío y no se consulta nada' );

	if ( $fails ) { echo "Uso de clases con memoria acotada: {$fails} fallas.\n"; exit( 1 ); }
	echo "Uso de clases con memoria acotada: misma respuesta que el núcleo, por lotes, con resultado guardado y recuento por tramos.\n";
}
