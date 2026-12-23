<?php
/**
 * El texto de las páginas del constructor (encargo de la agencia del 2026-12-04, «texto plano viejo»): `post_content`
 * de una página del constructor es una copia del texto de su diseño, y queda atrás cuando el diseño cambia sin pasar
 * por el editor (al publicar por el MCP los cambios de una página publicada, por la REST…). El análisis leía esa copia:
 * páginas con el texto de otra página o con frases que ya no se dicen.
 *
 * Sin WordPress ni el constructor: un constructor de mentira (`Elementor\Plugin` con su `db`, `documents` y
 * `dynamic_tags`) que pinta el diseño como el de verdad y guarda con `wp_update_post()`.
 *   A1  analyze-post analiza el texto del diseño actual, no el guardado (falla en main: lee el guardado), y lo dice
 *       (content_source, stored_text). Una página del editor, o sin el constructor, sigue con su texto guardado.
 *   A2  El guardado de un contenido (data_for() sin pedir el diseño) no pinta ningún diseño.
 *   D1  reading(), same() y words(): se compara lo que se lee, no el HTML (los filtros de WordPress lo cambian).
 *   D2  built() y state(): página del editor, sin constructor, diseño ilegible, diseño sin texto, al día y atrasado.
 *   D3  render(): sin etiquetas dinámicas y con la página como documento en curso, y todo queda como estaba; lo que un
 *       widget imprime se descarta; un widget roto no rompe la petición; el mismo diseño se pinta una vez.
 *   R1  refresh-content-text exige administrar el sitio y el constructor activo.
 *   R2  Sin apply no cambia nada y dice cuáles quedaron atrás.
 *   R3  Con apply rehace sólo las atrasadas, con la rutina del constructor; nunca una página del editor, nunca deja un
 *       texto vacío, nunca toca el diseño ni reescribe un diseño que dice otra cosa cada vez; de la entrada sólo cambia
 *       post_content (sin extracto nuevo, sin mover la fecha de modificación, con su estado y su plantilla de página);
 *       las programadas no se revisan; repetirlo no hace nada aunque WordPress filtre el HTML; lo anota en el registro.
 *   R4  Por lotes (limit, after_id, done) y de una en una (post_id).
 *   R5  Lo que de verdad quedó en la base: un guardado que no cambia el texto es failed; un gancho que falla antes de
 *       escribir, failed (error); uno que falla después de escribir, updated con hook_error (el texto quedó guardado).
 *   R6  La entrada de ahora: si otra petición la cambia mientras se pinta el diseño (papelera, programada, otro texto) no
 *       se guarda; un título corregido, un cambio de estado o una contraseña quitada mientras tanto no se revierten.
 *   R7  Lo guardado es lo verificado: si el pintado del guardado dice otra cosa o sale vacío, vuelve el texto anterior.
 *   U   Deshacer propio: el texto anterior se guarda aparte (90 días, 300 páginas) y revert-post-seo lo devuelve letra
 *       por letra si no cambió después; anotada como destructiva y no idempotente; freno al encogimiento (shrunk, force).
 */
namespace Elementor {
	class Plugin { public static $instance; public $db; public $documents; public $dynamic_tags; }
}
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'DAY_IN_SECONDS', 86400 );
	$GLOBALS['posts'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['opt'] = array(); $GLOBALS['can'] = true; $GLOBALS['updates'] = array(); $GLOBALS['block_updates'] = false;
	$GLOBALS['filters'] = array(); $GLOBALS['kses'] = false;
	function add_action() {}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ][ $priority ][] = $callback; return true; }
	function remove_filter( $hook, $callback, $priority = 10 ) { foreach ( $GLOBALS['filters'][ $hook ][ $priority ] ?? array() as $i => $registered ) if ( $registered === $callback ) unset( $GLOBALS['filters'][ $hook ][ $priority ][ $i ] ); return true; }
	function apply_filters( $hook, $value, ...$args ) { $all = $GLOBALS['filters'][ $hook ] ?? array(); ksort( $all ); foreach ( $all as $callbacks ) foreach ( $callbacks as $callback ) $value = $callback( $value, ...$args ); return $value; }
	function wp_slash( $value ) { return is_string( $value ) ? addslashes( $value ) : $value; }
	function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
	function metadata_exists( $type, $id, $k ) { return array_key_exists( $k, $GLOBALS['meta'][ (int) $id ] ?? array() ); }
	function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ (int) $id ][ $k ] = wp_unslash( $v ); return true; }
	function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; }
	// Como el filtro de HTML de WordPress para quien no puede guardar HTML sin filtrar (datos escapados, como los recibe).
	add_filter( 'content_save_pre', function( $content ) { return $GLOBALS['kses'] ? str_replace( '&', '&amp;', str_replace( '&amp;', '&', preg_replace( array( '#</?iframe\b[^>]*>#i', '/\sstyle=\\\\?"[^"]*"/i', '/\shref=\\\\?"javascript:[^"]*"/i' ), '', (string) $content ) ) ) : $content; } );
	// Como IA Tools en una petición REST: una entrada sin extracto recibe uno al guardarse.
	add_filter( 'wp_insert_post_data', function( $data ) { if ( 'post' === $data['post_type'] && '' === $data['post_excerpt'] ) $data['post_excerpt'] = 'Extracto automático'; return $data; }, 20 );
	function wp_strip_all_tags( $text ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) ); }
	function remove_accents( $text ) { return strtr( (string) $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n' ) ); }
	function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
	function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
	function sanitize_title( $text ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $text ) ) ), '-' ); }
	function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
	function esc_url_raw( $v, $p = null ) { return (string) $v; }
	function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
	function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
	function absint( $value ) { return abs( (int) $value ); }
	function get_locale() { return 'es_MX'; }
	function home_url( $path = '' ) { return 'https://sitio.test' . $path; }
	function current_user_can( $cap ) { return (bool) $GLOBALS['can']; }
	function get_current_user_id() { return 7; }
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
	function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
	function add_option( $k, $v, $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opt'] ) ) return false; $GLOBALS['opt'][ $k ] = $v; return true; }
	function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
	function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['meta'][ (int) $id ][ $k ] ?? ''; }
	function get_post( $id ) { $id = is_object( $id ) ? (int) $id->ID : (int) $id; return isset( $GLOBALS['posts'][ $id ] ) ? (object) ( array( 'ID' => $id ) + $GLOBALS['posts'][ $id ] ) : null; }
	function get_the_title( $id = 0 ) { $p = get_post( $id ); return $p ? $p->post_title : ''; }
	function get_permalink( $id = 0 ) { $p = get_post( $id ); return $p ? 'https://sitio.test/' . $p->post_name . '/' : false; }
	function clean_post_cache( $id ) {}
	/**
	 * Como wp_update_post() → wp_insert_post(): parte de la entrada completa, filtra el contenido, recalcula el estado de
	 * una programada cuya fecha ya pasó, mueve la fecha de modificación, pasa todo por wp_insert_post_data (escapado), quita
	 * las barras y, si la plantilla de página no es de las que conoce, la cambia por «default».
	 */
	function wp_update_post( $input ) {
		$GLOBALS['updates'][] = $input;
		if ( $GLOBALS['block_updates'] ) return 0;
		if ( 'antes' === ( $GLOBALS['throw_on_save'] ?? '' ) ) throw new RuntimeException( 'Un gancho falla antes de escribir.' );
		$id   = (int) $input['ID'];
		$data = array_map( 'wp_slash', $GLOBALS['posts'][ $id ] );
		$data['post_content'] = apply_filters( 'content_save_pre', (string) $input['post_content'] );
		if ( 'future' === $data['post_status'] && 'pasada' === $data['post_date'] ) $data['post_status'] = 'publish';
		$data['post_modified'] = 'ahora';
		$data = apply_filters( 'wp_insert_post_data', $data, $input );
		$GLOBALS['posts'][ $id ] = array_map( 'wp_unslash', $data );
		if ( isset( $GLOBALS['meta'][ $id ]['_wp_page_template'] ) && 'de-otro-tema.php' === $GLOBALS['meta'][ $id ]['_wp_page_template'] ) $GLOBALS['meta'][ $id ]['_wp_page_template'] = 'default';
		// Un gancho save_post de otro plugin que revienta cuando la entrada ya está escrita.
		if ( 'despues' === ( $GLOBALS['throw_on_save'] ?? '' ) ) throw new RuntimeException( 'Un gancho save_post falla.' );
		return $id;
	}
	class WP_Error { public $code; public $message; public $data; public function __construct( $code = '', $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; } public function get_error_code() { return $this->code; } }
	class Digitalisimo_Integrations_Editorial { public static function content_types() { return array( 'post', 'page' ); } }
	class Digitalisimo_Integrations_SEO_Suite { public static function snippet_for( $post ) { return array( 'title' => $post->post_title, 'description' => 'Descripción de ' . $post->post_title ); } }
	/** Lo justo de $wpdb para la consulta de refresh-content-text: páginas con el modo «builder», por tipo, estado y a partir de un ID. */
	class Fake_WPDB {
		public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $queries = array(); public $last_limit = 0;
		public function prepare( $sql, $args = array() ) { $this->queries[] = $sql; return array( $sql, array_values( (array) $args ) ); }
		private function find( array $q ) {
			list( $sql, $args ) = $q;
			if ( '_elementor_edit_mode' !== $args[0] || 'builder' !== $args[1] ) throw new RuntimeException( 'La consulta no busca el modo del constructor.' );
			$out = array();
			foreach ( $GLOBALS['posts'] as $id => $p ) {
				if ( 'builder' !== ( $GLOBALS['meta'][ $id ]['_elementor_edit_mode'] ?? '' ) ) continue;
				if ( ! in_array( $p['post_type'], array_slice( $args, 2, 2 ), true ) || ! in_array( $p['post_status'], array_slice( $args, 4, count( Digitalisimo_Integrations_SEO_Abilities_Write::REFRESH_STATUSES ) ), true ) ) continue;
				$out[] = $id;
			}
			sort( $out );
			return $out;
		}
		public function get_var( $q ) { return count( $this->find( $q ) ); }
		public function update( $table, $data, $where ) { if ( 'wp_posts' !== $table || ! isset( $GLOBALS['posts'][ (int) $where['ID'] ] ) ) return false; $this->queries[] = 'UPDATE ' . implode( ',', array_keys( $data ) ); $GLOBALS['posts'][ (int) $where['ID'] ] = array_merge( $GLOBALS['posts'][ (int) $where['ID'] ], $data ); return 1; }
		public function get_col( $q ) { list( , $args ) = $q; $limit = array_pop( $args ); $after = array_pop( $args ); $this->last_limit = $limit; return array_slice( array_values( array_filter( $this->find( $q ), function( $id ) use ( $after ) { return $id > $after; } ) ), 0, $limit ); }
	}
	$GLOBALS['wpdb'] = new Fake_WPDB();

	/** El constructor de mentira. */
	class Fake_Tags { public $mode = 'render'; public function get_parsing_mode() { return $this->mode; } public function set_parsing_mode( $mode ) { $this->mode = $mode; } }
	class Fake_Documents {
		public $current = array();
		public function get( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? (object) array( 'id' => (int) $id ) : null; }
		public function switch_to_document( $document ) { $this->current[] = $document->id; }
		public function restore_document() { array_pop( $this->current ); }
	}
	class Fake_DB {
		public $renders = 0; public $seen = array(); public $stack = array(); public $saves = array(); public $times = array();
		public function switch_to_post( $id ) { $this->stack[] = (int) $id; }
		public function restore_current_post() { array_pop( $this->stack ); }
		public function get_plain_text( $id ) {
			$plugin = \Elementor\Plugin::$instance;
			$this->renders++;
			// Cuántas veces se ha pintado esta página, y lo que otra petición hace mientras tanto.
			$nth = $this->times[ (int) $id ] = ( $this->times[ (int) $id ] ?? 0 ) + 1;
			if ( isset( $GLOBALS['meanwhile'][ (int) $id ][ $nth ] ) ) $GLOBALS['meanwhile'][ (int) $id ][ $nth ]();
			$this->seen[] = array( 'id' => (int) $id, 'mode' => $plugin->dynamic_tags->mode, 'post' => end( $this->stack ), 'document' => end( $plugin->documents->current ) );
			$html = '';
			foreach ( (array) json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true ) as $widget ) {
				$settings = $widget['settings'] ?? array();
				if ( 'broken' === $widget['widgetType'] ) { ob_start(); echo 'a medias'; throw new \Error( 'Un widget roto.' ); }
				if ( 'noisy' === $widget['widgetType'] ) echo 'RUIDO';
				if ( 'third' === $widget['widgetType'] ) $html .= $nth < 3 ? "<p>Texto estable del diseño.</p>\n" : $settings['then'];
				if ( 'random' === $widget['widgetType'] ) $html .= '<p>Entrada al azar número ' . $this->renders . ".</p>\n";
				if ( 'heading' === $widget['widgetType'] ) $html .= '<h2 class="e-heading">' . $settings['title'] . "</h2>\n";
				if ( 'text-editor' === $widget['widgetType'] ) $html .= $settings['editor'] . "\n";
				if ( 'image' === $widget['widgetType'] ) $html .= '<img src="' . $settings['url'] . '" alt="' . $settings['alt'] . "\">\n";
			}
			return trim( $html );
		}
		public function save_plain_text( $id ) {
			$tags = \Elementor\Plugin::$instance->dynamic_tags;
			$mode = $tags->get_parsing_mode();
			$tags->set_parsing_mode( 'remove' );
			$this->saves[] = (int) $id;
			wp_update_post( array( 'ID' => (int) $id, 'post_content' => $this->get_plain_text( $id ) ) );
			$tags->set_parsing_mode( $mode );
		}
	}
	function builder_on() { $plugin = new \Elementor\Plugin(); $plugin->db = new Fake_DB(); $plugin->documents = new Fake_Documents(); $plugin->dynamic_tags = new Fake_Tags(); \Elementor\Plugin::$instance = $plugin; return $plugin; }
	function page( $id, $title, $stored, $design = null, $extra = array() ) {
		$GLOBALS['posts'][ $id ] = $extra + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => 'pagina-' . $id, 'post_content' => $stored, 'post_excerpt' => '', 'post_date' => 'publicada', 'post_modified' => 'antes' );
		$GLOBALS['meta'][ $id ]  = array();
		if ( null !== $design ) $GLOBALS['meta'][ $id ] = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => is_string( $design ) ? $design : json_encode( $design, JSON_UNESCAPED_UNICODE ) );
	}
	$heading = function( $title ) { return array( 'widgetType' => 'heading', 'settings' => array( 'title' => $title ) ); };
	$text    = function( $html ) { return array( 'widgetType' => 'text-editor', 'settings' => array( 'editor' => $html ) ); };
	$checks  = 0;
	function check( $condition, $message ) { global $checks; $checks++; if ( ! $condition ) { fwrite( STDERR, "FALLO: $message\n" ); exit( 1 ); } }

	$inc = __DIR__ . '/../digitalisimo-seo/includes/';
	spl_autoload_register( function( $class ) use ( $inc ) { if ( 'Digitalisimo_Integrations_Design_Text' === $class && is_file( $inc . 'class-design-text.php' ) ) require $inc . 'class-design-text.php'; } );
	require $inc . 'class-keyword-match.php';
	require $inc . 'class-readability.php';
	require $inc . 'class-content-analysis.php';
	require $inc . 'class-settings.php';
	require $inc . 'class-seo-abilities.php';
	require $inc . 'class-seo-abilities-write.php';
	$A = 'Digitalisimo_Integrations_SEO_Abilities';
	$W = 'Digitalisimo_Integrations_SEO_Abilities_Write';
	$C = 'Digitalisimo_Integrations_Content_Analysis';
	$T = 'Digitalisimo_Integrations_Design_Text';

	// --- El sitio: lo que dejó el refuerzo SEO hecho por el MCP ---
	$plugin  = builder_on();
	$other   = str_repeat( '<p>' . str_repeat( 'Texto de otra página que aquí ya no se dice. ', 12 ) . '</p>', 40 );
	$service = array( $heading( 'Diseño web para empresas' ), $text( '<p>Hacemos <a href="https://sitio.test/contacto/">sitios rápidos</a> y claros.</p><p>Te acompañamos después de publicar.</p>' ), array( 'widgetType' => 'image', 'settings' => array( 'url' => 'https://sitio.test/a.jpg', 'alt' => 'Equipo de diseño web' ) ) );
	page( 10, 'Diseño web', $other, $service );                                                                  // Atrasada: guarda el texto de otra página.
	page( 11, 'Al día', "<h2>Mantenimiento</h2>\n<p>Cuidamos tu sitio &amp; tu correo.</p>", array( $heading( 'Mantenimiento' ), $text( '<p style="color:red">Cuidamos tu sitio & tu correo.</p>' ) ) ); // Al día: sólo cambia el HTML por fuera.
	page( 12, 'Página del editor', '<p>Texto escrito en el editor de WordPress.</p>' );                          // No es del constructor.
	page( 13, 'Sólo imagen', '<p>Texto viejo que no debe perderse.</p>', array( array( 'widgetType' => 'image', 'settings' => array( 'url' => 'https://sitio.test/b.jpg', 'alt' => '' ) ) ) ); // Diseño sin texto.
	page( 14, 'Widget roto', '<p>Texto guardado.</p>', array( $heading( 'Antes del error' ), array( 'widgetType' => 'broken' ) ) );
	page( 15, 'Borrador atrasado', '<p>Frase que ya no se dice.</p>', array( $heading( 'Frase nueva' ), $text( '<p>Con <iframe src="https://mapa.test/"></iframe> un mapa y una ruta C:\\sitio.</p>' ) ), array( 'post_status' => 'draft' ) );
	page( 16, 'Papelera', '<p>Vieja.</p>', array( $heading( 'Nueva' ) ), array( 'post_status' => 'trash' ) );
	page( 17, 'Plantilla del constructor', '<p>Vieja.</p>', array( $heading( 'Pie' ) ), array( 'post_type' => 'elementor_library' ) );
	page( 19, 'Programada que no salió', '<p>Vieja.</p>', array( $heading( "Programada con 'comillas'" ) ), array( 'post_status' => 'future', 'post_date' => 'pasada', 'post_title' => "Programada con 'comillas'" ) );
	page( 20, 'Entrada del blog sin extracto', '<p>Vieja.</p>', array( $heading( 'Entrada del blog' ) ), array( 'post_type' => 'post' ) );
	page( 21, 'Con plantilla de otro tema', '<p>Vieja.</p>', array( $heading( 'Lienzo propio' ) ) );
	$GLOBALS['meta'][21]['_wp_page_template'] = 'de-otro-tema.php';
	page( 22, 'Lista al azar', '<p>Entrada al azar número 0.</p>', array( array( 'widgetType' => 'random' ) ) );
	page( 24, 'Con un enlace que WordPress no deja guardar', '<p>Vieja.</p>', array( $text( '<p>Llama <a href="javascript:void(0)">ahora</a>.</p>' ) ) );
	page( 23, 'Sólo cambió un enlace', "<h2>Contacto</h2>\n<p>Escríbenos <a href=\"https://sitio.test/contacto-viejo/\">aquí</a>.</p>", array( $heading( 'Contacto' ), $text( '<p>Escríbenos <a href="https://sitio.test/contacto/">aquí</a>.</p>' ) ) );

	// --- A1: analyze-post lee el diseño actual ---
	$analysis = $A::analyze_post( array( 'post_id' => 10 ) );
	$by_id    = array_column( $analysis['checks'], 'detail', 'id' );
	check( 0 === strpos( $by_id['content_length'], '14 palabras' ), 'A1: analyze-post analiza el texto del diseño actual (14 palabras), no el texto guardado de otra página: ' . $by_id['content_length'] );
	check( 'design' === ( $analysis['content_source'] ?? '' ) && 'stale' === ( $analysis['stored_text'] ?? '' ), 'A1: dice que leyó el diseño y que el texto guardado quedó atrás' );
	$current = $A::analyze_post( array( 'post_id' => 11 ) );
	check( 'design' === $current['content_source'] && 'current' === $current['stored_text'], 'A1: una página al día lo dice' );
	$classic = $A::analyze_post( array( 'post_id' => 12 ) );
	check( 'stored' === $classic['content_source'] && 'not_built' === $classic['stored_text'] && 0 === strpos( array_column( $classic['checks'], 'detail', 'id' )['content_length'], '7 palabras' ), 'A1: una página del editor se analiza con su texto guardado' );
	$empty = $A::analyze_post( array( 'post_id' => 13 ) );
	check( 'stored' === $empty['content_source'] && 'empty' === $empty['stored_text'], 'A1: un diseño sin texto no sustituye al texto guardado' );
	$broken = $A::analyze_post( array( 'post_id' => 14 ) );
	check( 'stored' === $broken['content_source'] && 'unreadable' === $broken['stored_text'] && isset( $broken['score'] ), 'A1: un diseño que no se puede leer no rompe el análisis: se usa el texto guardado' );

	// --- A2: el guardado de un contenido no pinta diseños ---
	$before = $plugin->db->renders;
	$data   = $C::data_for( get_post( 10 ) );
	check( $other === $data['html'] && 'stored' === $data['source'] && $before === $plugin->db->renders, 'A2: data_for() sin pedir el diseño (guardado y caja del editor) lee post_content y no pinta nada' );

	// --- D1: se compara lo que se lee ---
	check( 'hola mundo & más' === $T::reading( "<h2 class=\"x\">Hola</h2><p>mundo &amp; M\xc3\x81S</p>" ), 'D1: reading() deja lo que se lee: ' . $T::reading( "<h2 class=\"x\">Hola</h2><p>mundo &amp; M\xc3\x81S</p>" ) );
	check( $T::same( '<p>Uno</p><p>dos</p>', "<div><p>Uno</p>\n\n<p>dos</p></div>" ) && $T::same( 'Ruta C:\\\\sitio &quot;x&quot;', 'Ruta C:sitio "x"' ) && $T::same( "a\xc2\xa0b", 'a b' ), 'D1: mismo texto con otro HTML, barras, entidades o espacios duros es lo mismo' );
	check( ! $T::same( '<p>Uno dos</p>', '<p>Uno dos tres</p>' ) && ! $T::same( '<p>Unodos</p>', '<p>Uno</p><p>dos</p>' ), 'D1: otro texto es otro texto (y dos párrafos no se pegan)' );
	check( ! $T::same( '<p><a href="https://sitio.test/viejo/">Ver</a></p>', '<p><a href="https://sitio.test/nuevo/">Ver</a></p>' ) && ! $T::same( '<h2>Título</h2>', '<h3>Título</h3>' ) && ! $T::same( '<p>Texto</p>', '<p>Texto</p><img src="https://sitio.test/a.jpg" alt="">' ) && ! $T::same( '<img src="a.jpg" alt="Uno">', '<img src="a.jpg" alt="Dos">' ), 'D1: mismo texto con otro enlace, otro nivel de título u otra imagen no es lo mismo (los análisis los leen)' );
	check( $T::same( '<h2 class="x" style="color:red">Título</h2><p><a class="b" href="https://sitio.test/?a=1&amp;b=2" rel="noopener">Ver</a></p>', "<h2>Título</h2>\n<p><a href='https://sitio.test/?a=1&#038;b=2'>Ver</a></p>" ), 'D1: clases, estilos, comillas y entidades de un enlace no cuentan' );
	check( array( 'h2', 'a https://sitio.test/x/', 'img https://sitio.test/a.jpg Foto' ) === $T::marks( '<h2>T</h2><a href="https://sitio.test/x/">x</a><a name="ancla">y</a><img alt="Foto" src="https://sitio.test/a.jpg">' ), 'D1: marks() lista títulos, enlaces e imágenes en su orden' );
	check( 3 === $T::words( '<p>Diseño web 2026</p>' ) && 0 === $T::words( '<img src="a.jpg" alt="sin texto">' ), 'D1: words() cuenta lo que se lee' );

	// --- D2: built() y state() ---
	check( $T::built( 10 ) && ! $T::built( 12 ), 'D2: sólo es del constructor la que tiene su modo y un diseño' );
	foreach ( array( '', '[]', 'null', ' ' ) as $none ) { $GLOBALS['meta'][99] = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => $none ); check( ! $T::built( 99 ), 'D2: sin diseño no es del constructor: ' . json_encode( $none ) ); }
	$GLOBALS['meta'][99] = array( '_elementor_data' => json_encode( $service ) );
	check( ! $T::built( 99 ), 'D2: con diseño pero sin el modo del constructor (la pinta el editor) no se toca' );
	unset( $GLOBALS['meta'][99] );
	$states = array();
	foreach ( array( 10, 11, 12, 13, 14 ) as $id ) $states[ $id ] = $T::state( get_post( $id ) )['state'];
	check( array( 10 => 'stale', 11 => 'current', 12 => 'not_built', 13 => 'empty', 14 => 'unreadable' ) === $states, 'D2: estados: ' . json_encode( $states ) );
	\Elementor\Plugin::$instance = null;
	check( ! $T::available() && 'unavailable' === $T::state( get_post( 10 ) )['state'] && 'stored' === $T::html( get_post( 10 ) )[1] && null === $T::render( 10 ), 'D2: sin el constructor cargado vale el texto guardado' );
	$off = $W::refresh_content_text( array( 'apply' => true ) );
	check( $off instanceof WP_Error && 'digitalisimo_seo_builder_unavailable' === $off->get_error_code() && array() === $GLOBALS['updates'], 'R1: sin el constructor activo responde error y no cambia nada' );

	// --- D3: render() ---
	$plugin = builder_on();
	$level  = ob_get_level();
	$html   = $T::render( 10 );
	check( false !== strpos( $html, '<h2 class="e-heading">Diseño web para empresas</h2>' ) && false !== strpos( $html, 'alt="Equipo de diseño web"' ), 'D3: render() devuelve el HTML sencillo del diseño' );
	check( array( 'id' => 10, 'mode' => 'remove', 'post' => 10, 'document' => 10 ) === $plugin->db->seen[0], 'D3: se pinta sin etiquetas dinámicas y con la página como documento en curso: ' . json_encode( $plugin->db->seen[0] ) );
	check( 'render' === $plugin->dynamic_tags->mode && array() === $plugin->db->stack && array() === $plugin->documents->current && $level === ob_get_level(), 'D3: al terminar todo queda como estaba' );
	$T::render( 10 ); $T::state( get_post( 10 ) ); $T::html( get_post( 10 ) );
	check( 1 === $plugin->db->renders, 'D3: el mismo diseño se pinta una sola vez por petición' );
	$GLOBALS['meta'][10]['_elementor_data'] = json_encode( array( $heading( 'Otro diseño' ) ) );
	check( '<h2 class="e-heading">Otro diseño</h2>' === $T::render( 10 ) && 2 === $plugin->db->renders, 'D3: si el diseño cambia se vuelve a pintar' );
	$GLOBALS['meta'][10]['_elementor_data'] = json_encode( $service, JSON_UNESCAPED_UNICODE );
	ob_start();
	$none = $T::render( 14 );
	$out  = ob_get_clean();
	check( null === $none && '' === $out && 'render' === $plugin->dynamic_tags->mode && array() === $plugin->db->stack && array() === $plugin->documents->current && $level === ob_get_level(), 'D3: un widget roto no rompe la petición ni deja nada a medias: ' . json_encode( array( $none, $out, ob_get_level() ) ) );
	page( 18, 'Ruidosa', '<p>Viejo.</p>', array( array( 'widgetType' => 'noisy' ), $heading( 'Con ruido' ) ), array( 'post_status' => 'private' ) );
	ob_start();
	$noisy = $T::render( 18 );
	$out   = ob_get_clean();
	check( '<h2 class="e-heading">Con ruido</h2>' === $noisy && '' === $out && $level === ob_get_level(), 'D3: lo que un widget imprime fuera de lugar no llega a la respuesta: ' . json_encode( array( $noisy, $out ) ) );

	// --- R1: permisos ---
	$GLOBALS['can'] = false;
	$denied = $W::refresh_content_text( array( 'apply' => true ) );
	check( $denied instanceof WP_Error && 'digitalisimo_seo_forbidden' === $denied->get_error_code() && array() === $GLOBALS['updates'], 'R1: sin poder administrar el sitio no hace nada' );
	$GLOBALS['can'] = true;

	// --- R2: sin apply sólo informa ---
	$designs = array_map( function( $m ) { return $m['_elementor_data'] ?? null; }, $GLOBALS['meta'] );
	$before  = $GLOBALS['posts'];
	$dry     = $W::refresh_content_text( array() );
	$results = array_column( $dry['pages'], 'result', 'post_id' );
	check( false === $dry['applied'] && 11 === $dry['total'] && 11 === $dry['checked'] && 1 === $dry['current'] && 7 === $dry['stale'] && 1 === $dry['shrunk'] && 0 === $dry['updated'] && 3 === $dry['skipped'] && true === $dry['done'] && null === $dry['next_after_id'], 'R2: cuenta las páginas del constructor con SEO (ni la del editor, ni la papelera, ni la programada, ni las plantillas): ' . json_encode( array_diff_key( $dry, array( 'pages' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
	check( array( 10 => 'shrunk', 13 => 'empty', 14 => 'unreadable', 15 => 'stale', 18 => 'stale', 20 => 'stale', 21 => 'stale', 22 => 'unstable', 23 => 'stale', 24 => 'stale' ) === $results, 'R2: dice cuáles quedaron atrás, cuál se encoge y cuáles se saltan: ' . json_encode( $results ) );
	check( 4800 === $dry['pages'][0]['words_before'] && 14 === $dry['pages'][0]['words_after'] && 'Diseño web' === $dry['pages'][0]['title'] && 'publish' === $dry['pages'][0]['status'] && false !== strpos( $dry['note'], 'force: true' ), 'R2: con sus palabras de antes y de después: ' . json_encode( $dry['pages'][0], JSON_UNESCAPED_UNICODE ) );
	check( array() === $GLOBALS['updates'] && array() === $plugin->db->saves && $before === $GLOBALS['posts'] && false !== strpos( $dry['note'], 'no se cambió nada' ) && ! isset( $GLOBALS['opt'][ $W::LOG ] ) && ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ] ), 'R2: sin apply no se guarda nada ni se anota nada' );
	check( false === $W::refresh_content_text( array( 'apply' => 'false' ) )['applied'] && false === $W::refresh_content_text( array( 'apply' => 0 ) )['applied'] && array() === $GLOBALS['updates'], 'R2: apply «false» o 0 tampoco guarda' );
	check( 'stale' === array_column( $W::refresh_content_text( array( 'force' => true ) )['pages'], 'result', 'post_id' )[10] && array() === $GLOBALS['updates'], 'R2: con force la que se encoge cuenta como atrasada, y sin apply sigue sin guardarse' );

	// --- R3: con apply rehace sólo las atrasadas ---
	$GLOBALS['kses'] = true; // Quien lo corre no puede guardar HTML sin filtrar (una red): WordPress quita iframes y estilos.
	$templates = array_map( function( $m ) { return $m['_wp_page_template'] ?? null; }, $GLOBALS['meta'] );
	$done      = $W::refresh_content_text( array( 'apply' => true ) );
	$results   = array_column( $done['pages'], 'result', 'post_id' );
	$rewritten = array( 15, 18, 20, 21, 23, 24 );
	check( array( 10 => 'shrunk', 13 => 'empty', 14 => 'unreadable', 15 => 'updated', 18 => 'updated', 20 => 'updated', 21 => 'updated', 22 => 'unstable', 23 => 'updated', 24 => 'updated' ) === $results && 6 === $done['updated'] && 7 === $done['stale'] && 1 === $done['shrunk'] && 0 === $done['failed'] && 3 === $done['skipped'] && true === $done['applied'], 'R3: rehace las seis atrasadas y no la que se encoge: ' . json_encode( $results ) );
	check( $rewritten === $plugin->db->saves && $rewritten === array_column( $GLOBALS['updates'], 'ID' ), 'R3: con la rutina del constructor, y sólo en las atrasadas' );
	// Freno al encogimiento: de 4800 palabras a 14 no se aplica sin force (puede ser un complemento apagado).
	check( $before[10] === $GLOBALS['posts'][10] && false !== strpos( $done['note'], 'shrunk' ), 'R3: la página cuyo texto se encoge a menos de la mitad no se toca sin force' );
	$forced_run = $W::refresh_content_text( array( 'apply' => true, 'force' => true ) );
	check( array( 10 => 'updated' ) === array_intersect_key( array_column( $forced_run['pages'], 'result', 'post_id' ), array( 10 => 1 ) ) && 1 === $forced_run['updated'] && 0 === $forced_run['shrunk'], 'R3: con force: true sí se rehace: ' . json_encode( array_column( $forced_run['pages'], 'result', 'post_id' ) ) );
	$rewritten = array( 15, 18, 20, 21, 23, 24, 10 );
	check( $rewritten === $plugin->db->saves, 'R3: y sólo ella en esa segunda llamada' );
	// De cada entrada sólo cambia post_content, aunque WordPress y otros plugins quieran recalcular lo demás.
	foreach ( $GLOBALS['posts'] as $id => $now ) {
		$was = $before[ $id ];
		if ( in_array( $id, $rewritten, true ) ) { check( $was['post_content'] !== $now['post_content'], "R3: se rehízo el texto de $id" ); unset( $was['post_content'], $now['post_content'] ); }
		check( $was === $now, "R3: de la entrada $id sólo cambia post_content: " . json_encode( array_diff_assoc( $now, $was ), JSON_UNESCAPED_UNICODE ) );
	}
	check( $before[19] === $GLOBALS['posts'][19] && 'future' === $GLOBALS['posts'][19]['post_status'], 'R3: una entrada programada no se revisa ni se guarda (guardarla volvería a programar su publicación)' );
	$scheduled = $W::refresh_content_text( array( 'post_id' => 19, 'apply' => true ) );
	check( $scheduled instanceof WP_Error && 'digitalisimo_seo_not_found' === $scheduled->get_error_code() && $before[19] === $GLOBALS['posts'][19], 'R3: tampoco pidiéndola por su ID' );
	// Y si aun así se guardara una (la rutina conserva el estado, el título y las fechas aunque WordPress los recalcule):
	$forced = $T::refresh( get_post( 19 ), true );
	check( 'updated' === $forced['result'] && array( 'post_content' => $GLOBALS['posts'][19]['post_content'] ) === array_diff_assoc( $GLOBALS['posts'][19], $before[19] ) && "Programada con 'comillas'" === $GLOBALS['posts'][19]['post_title'] && $before[19]['post_content'] === $forced['before'] && false === $forced['hook_error'], 'R3: la rutina conserva el estado y el título (con comillas) de lo que guarda: ' . json_encode( array_diff_assoc( $GLOBALS['posts'][19], $before[19] ), JSON_UNESCAPED_UNICODE ) );
	check( 'changed' === $T::refresh( (object) ( array( 'ID' => 19, 'post_content' => '<p>Vieja.</p>' ) + $before[19] ), true, array( 'statuses' => $W::REFRESH_STATUSES ) )['result'], 'R3: con los estados de la ability, la rutina no guarda una programada' );
	$GLOBALS['posts'][19] = $before[19]; array_pop( $GLOBALS['updates'] ); array_pop( $plugin->db->saves );
	check( '' === $GLOBALS['posts'][20]['post_excerpt'] && 'antes' === $GLOBALS['posts'][10]['post_modified'], 'R3: ni extracto nuevo ni fecha de modificación movida' );
	check( $templates === array_map( function( $m ) { return $m['_wp_page_template'] ?? null; }, $GLOBALS['meta'] ) && 'de-otro-tema.php' === $GLOBALS['meta'][21]['_wp_page_template'], 'R3: la plantilla de página se conserva aunque WordPress la quiera cambiar por «default»' );
	check( $T::same( $GLOBALS['posts'][10]['post_content'], $T::render( 10 ) ) && false === strpos( $GLOBALS['posts'][10]['post_content'], 'otra página' ), 'R3: el texto guardado dice ya lo que dice el diseño' );
	check( false !== strpos( $GLOBALS['posts'][23]['post_content'], 'https://sitio.test/contacto/' ) && false === strpos( $GLOBALS['posts'][23]['post_content'], 'contacto-viejo' ), 'R3: una página en la que sólo cambió un enlace también se rehace' );
	check( false === strpos( $GLOBALS['posts'][15]['post_content'], 'ya no se dice' ) && false === strpos( $GLOBALS['posts'][15]['post_content'], 'iframe' ), 'R3: el borrador queda con su texto nuevo como lo deja WordPress (sin el iframe)' );
	check( '<p>Texto escrito en el editor de WordPress.</p>' === $GLOBALS['posts'][12]['post_content'], 'R3: una página del editor nunca se toca' );
	check( '<p>Texto viejo que no debe perderse.</p>' === $GLOBALS['posts'][13]['post_content'] && '<p>Texto guardado.</p>' === $GLOBALS['posts'][14]['post_content'], 'R3: nunca se vacía un texto: diseño sin texto o ilegible se saltan' );
	check( '<p>Entrada al azar número 0.</p>' === $GLOBALS['posts'][22]['post_content'], 'R3: un diseño que dice otra cosa cada vez que se pinta no se reescribe' );
	check( '<p>Vieja.</p>' === $GLOBALS['posts'][16]['post_content'] && '<p>Vieja.</p>' === $GLOBALS['posts'][17]['post_content'], 'R3: ni la papelera ni las plantillas del constructor' );
	check( $designs === array_map( function( $m ) { return $m['_elementor_data'] ?? null; }, $GLOBALS['meta'] ), 'R3: ningún diseño cambia' );
	check( 'render' === $plugin->dynamic_tags->mode && array() === $plugin->db->stack && array() === $plugin->documents->current && $level === ob_get_level(), 'R3: el constructor queda como estaba' );
	check( array() === ( $GLOBALS['filters']['wp_insert_post_data'][ PHP_INT_MAX ] ?? array() ), 'R3: el filtro que conserva la entrada se retira al terminar' );
	$log = $GLOBALS['opt'][ $W::LOG ] ?? array();
	check( 7 === count( $log ) && 'content' === $log[0]['part'] && 'refresh-content-text' === $log[0]['ability'] && 15 === $log[0]['id'] && 10 === $log[6]['id'] && array( '4800 palabras', '14 palabras' ) === $log[6]['fields']['content_text'] && 7 === $log[0]['user'] && isset( $W::PARTS['content'] ), 'R3: queda en el registro de cambios, en su parte: ' . json_encode( $log[6] ?? null, JSON_UNESCAPED_UNICODE ) );
	// Repetirlo no hace nada: lo guardado pasó por los filtros de WordPress (sin iframe, sin barra, & como entidad) y aun así dice lo mismo.
	$writes = count( $GLOBALS['updates'] );
	$again  = $W::refresh_content_text( array( 'apply' => true, 'force' => true ) );
	check( 0 === $again['updated'] && 0 === $again['stale'] && 0 === $again['shrunk'] && 8 === $again['current'] && $writes === count( $GLOBALS['updates'] ) && 7 === count( $GLOBALS['opt'][ $W::LOG ] ) && false === strpos( $GLOBALS['posts'][24]['post_content'], 'javascript' ), 'R3: repetirlo no vuelve a guardar nada, tampoco la página a la que WordPress le quitó un enlace: ' . json_encode( array_diff_key( $again, array( 'pages' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
	check( 'current' === $A::analyze_post( array( 'post_id' => 10 ) )['stored_text'], 'R3: y analyze-post ya la ve al día' );
	$GLOBALS['kses'] = false;

	// --- U: deshacer propio. El texto anterior queda guardado aparte y revert-post-seo lo devuelve letra por letra ---
	$defs = $W::definitions();
	check( true === $defs['refresh-content-text'][5]['destructive'] && false === $defs['refresh-content-text'][5]['idempotent'] && false === $defs['refresh-content-text'][5]['readonly'], 'U1: anotada como lo que es: reemplaza contenido guardado y no es idempotente' );
	check( false === strpos( $defs['refresh-content-text'][1], 'queda una revisión' ) && false !== strpos( $defs['refresh-content-text'][1], 'revert-post-seo' ) && 'boolean' === $defs['refresh-content-text'][2]['properties']['force']['type'], 'U1: no promete una revisión de WordPress (guarda el texto nuevo, no el anterior): dice cómo se deshace' );
	check( array( true, true, true, true, true, true ) === array_column( $done['pages'], 'can_undo' ) && array( 15, 18, 20, 21, 23, 24, 10 ) === array_keys( $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ] ), 'U2: cada página rehecha dice que se puede deshacer y queda en el índice' );
	$kept = $GLOBALS['opt'][ $W::TEXT_UNDO . 15 ];
	check( $before[15]['post_content'] === $kept['content'] && sha1( $GLOBALS['posts'][15]['post_content'] ) === $kept['written'] && 7 === $kept['user'], 'U2: se guarda el texto anterior tal cual y la huella de lo que quedó escrito' );
	$history = $GLOBALS['meta'][15][ $W::HISTORY ];
	check( 1 === count( $history ) && array( 'content_text' => sha1( $before[15]['post_content'] ) ) === $history[0]['before'] && 'ability' === $history[0]['via'], 'U2: y queda en el historial del contenido (sólo la huella: el texto no se carga en cada página)' );
	$rewrote = $GLOBALS['posts'][15];
	$undone  = $W::revert_post_seo( array( 'post_id' => 15 ) );
	check( is_array( $undone ) && array( 'content_text' ) === $undone['restored'] && 0 === $undone['remaining'] && ! isset( $undone['warnings'] ), 'U3: revert-post-seo deshace el texto rehecho: ' . json_encode( $undone, JSON_UNESCAPED_UNICODE ) );
	check( $before[15] === $GLOBALS['posts'][15] && $rewrote['post_content'] !== $GLOBALS['posts'][15]['post_content'], 'U3: la entrada vuelve a estar exactamente como antes (texto letra por letra; nada más cambia)' );
	check( ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO . 15 ], $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ][15], $GLOBALS['meta'][15][ $W::HISTORY ] ) && 'revert-post-seo' === end( $GLOBALS['opt'][ $W::LOG ] )['ability'], 'U3: la copia y el historial se consumen, y queda en el registro' );
	// Si el texto cambió después de rehacerlo, no se pisa ese cambio.
	$GLOBALS['posts'][20]['post_content'] .= '<p>Párrafo añadido después.</p>';
	$later = $GLOBALS['posts'][20];
	$kept_back = $W::revert_post_seo( array( 'post_id' => 20 ) );
	check( $later === $GLOBALS['posts'][20] && array() === $kept_back['restored'] && 'content_text_not_restored' === $kept_back['warnings'][0]['code'] && false !== strpos( $kept_back['warnings'][0]['message'], 'cambió después' ), 'U4: si el texto cambió después no se devuelve el anterior, y se avisa: ' . json_encode( $kept_back, JSON_UNESCAPED_UNICODE ) );
	// Si la copia ya caducó, tampoco.
	unset( $GLOBALS['opt'][ $W::TEXT_UNDO . 21 ] );
	$stored_21 = $GLOBALS['posts'][21];
	$expired   = $W::revert_post_seo( array( 'post_id' => 21 ) );
	check( $stored_21 === $GLOBALS['posts'][21] && 'content_text_not_restored' === $expired['warnings'][0]['code'], 'U4: sin la copia no se toca el texto' );
	// Las copias caducan: a los 90 días y por encima de las 300 más recientes.
	$GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ] = array( 901 => time() - 91 * DAY_IN_SECONDS ) + $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ];
	$GLOBALS['opt'][ $W::TEXT_UNDO . 901 ] = array( 'content' => 'vieja' );
	for ( $i = 0; $i < $W::TEXT_UNDO_KEEP - 3; $i++ ) { $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ][ 1000 + $i ] = time(); $GLOBALS['opt'][ $W::TEXT_UNDO . ( 1000 + $i ) ] = array( 'content' => 'x' ); }
	$GLOBALS['posts'][18]['post_content'] = '<p>Viejo.</p>';
	$W::refresh_content_text( array( 'post_id' => 18, 'apply' => true ) );
	$index = $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ];
	check( $W::TEXT_UNDO_KEEP === count( $index ) && ! isset( $index[901] ) && ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO . 901 ] ) && ! isset( $index[20] ) && ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO . 20 ] ) && ! isset( $index[23] ) && ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO . 23 ] ) && isset( $index[24], $index[10], $index[1000], $index[18], $GLOBALS['opt'][ $W::TEXT_UNDO . 24 ], $GLOBALS['opt'][ $W::TEXT_UNDO . 18 ] ) && 18 === array_key_last( $index ) && '<p>Viejo.</p>' === $GLOBALS['opt'][ $W::TEXT_UNDO . 18 ]['content'], 'U5: caducan las copias de más de 90 días y las más antiguas por encima de 300; la nueva queda: ' . count( $index ) . ' ' . json_encode( array_slice( array_keys( $index ), 0, 4 ) ) );
	foreach ( array_keys( $GLOBALS['opt'] ) as $key ) if ( 0 === strpos( $key, $W::TEXT_UNDO ) && (int) substr( $key, strlen( $W::TEXT_UNDO ) ) >= 900 ) unset( $GLOBALS['opt'][ $key ] );
	$GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ] = array_filter( $GLOBALS['opt'][ $W::TEXT_UNDO_INDEX ], function( $id ) { return $id < 900; }, ARRAY_FILTER_USE_KEY );
	// Lo deshecho y lo cambiado en U se deja al día para lo que sigue.
	$W::refresh_content_text( array( 'apply' => true, 'force' => true ) );

	// --- R4: por lotes y de una en una ---
	// Ahora lo corre quien sí puede guardar HTML sin filtrar: para él, a la 24 le falta el enlace que WordPress le quitó a la otra persona.
	$GLOBALS['posts'][10]['post_content'] = $other; $GLOBALS['posts'][18]['post_content'] = '<p>Viejo.</p>';
	$first = $W::refresh_content_text( array( 'limit' => 2 ) );
	check( 2 === $first['checked'] && false === $first['done'] && 11 === $first['next_after_id'] && array( 10 ) === array_column( $first['pages'], 'post_id' ) && false !== strpos( $first['note'], 'after_id 11' ), 'R4: primer lote de dos: ' . json_encode( array_diff_key( $first, array( 'pages' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
	$seen = array_column( $first['pages'], 'post_id' ); $cursor = $first['next_after_id']; $turns = 0; $walked = $first['checked'];
	while ( null !== $cursor && $turns++ < 10 ) { $next = $W::refresh_content_text( array( 'limit' => 2, 'after_id' => $cursor ) ); $walked += $next['checked']; $seen = array_merge( $seen, array_column( $next['pages'], 'post_id' ) ); $cursor = $next['next_after_id']; }
	check( true === $next['done'] && array( 10, 13, 14, 18, 22 ) === $seen && 11 === $walked && $turns <= 6, 'R4: los lotes recorren todo el sitio y terminan: ' . json_encode( array( $seen, $walked, $turns ) ) );
	$W::refresh_content_text( array( 'limit' => 9999 ) );
	check( $W::REFRESH_MAX === $GLOBALS['wpdb']->last_limit && 50 === $W::REFRESH_MAX, 'R4: el lote tiene tope: ' . $GLOBALS['wpdb']->last_limit );
	$W::refresh_content_text( array() );
	check( $W::REFRESH_LIMIT === $GLOBALS['wpdb']->last_limit, 'R4: sin limit, el lote por defecto' );
	$one = $W::refresh_content_text( array( 'post_id' => 18, 'apply' => true ) );
	check( 1 === $one['checked'] && 1 === $one['updated'] && true === $one['done'] && $other === $GLOBALS['posts'][10]['post_content'], 'R4: con post_id sólo ese contenido' );
	$editor = $W::refresh_content_text( array( 'post_id' => 12, 'apply' => true ) );
	check( 'not_built' === $editor['pages'][0]['result'] && 1 === $editor['skipped'] && 0 === $editor['updated'] && '<p>Texto escrito en el editor de WordPress.</p>' === $GLOBALS['posts'][12]['post_content'], 'R4: pedir una página del editor no la cambia' );
	foreach ( array( 16, 17, 404 ) as $id ) { $miss = $W::refresh_content_text( array( 'post_id' => $id, 'apply' => true ) ); check( $miss instanceof WP_Error && 'digitalisimo_seo_not_found' === $miss->get_error_code(), "R4: $id no es un contenido con SEO" ); }

	// --- R5: lo que de verdad quedó en la base ---
	$GLOBALS['block_updates'] = true;
	$failed = $W::refresh_content_text( array( 'post_id' => 10, 'apply' => true, 'force' => true ) );
	check( 'failed' === $failed['pages'][0]['result'] && 'not_saved' === $failed['pages'][0]['detail'] && false === $failed['pages'][0]['restored'] && 1 === $failed['failed'] && 0 === $failed['updated'] && false !== strpos( $failed['note'], 'failed' ) && $other === $GLOBALS['posts'][10]['post_content'], 'R5: si WordPress no guarda el texto se dice, no se da por hecho' );
	$GLOBALS['block_updates'] = false;
	// Un gancho que falla ANTES de escribir: no quedó nada guardado.
	$GLOBALS['throw_on_save'] = 'antes';
	$thrown = $W::refresh_content_text( array( 'post_id' => 10, 'apply' => true, 'force' => true ) );
	check( 'failed' === $thrown['pages'][0]['result'] && 'error' === $thrown['pages'][0]['detail'] && $other === $GLOBALS['posts'][10]['post_content'] && $level === ob_get_level() && array() === ( $GLOBALS['filters']['wp_insert_post_data'][ PHP_INT_MAX ] ?? array() ), 'R5: un error antes de escribir es failed (error) y nada cambia' );
	// Un gancho save_post que falla DESPUÉS de escribir: el texto sí quedó guardado, y eso es lo que se informa.
	$GLOBALS['throw_on_save'] = 'despues';
	$hooked = $W::refresh_content_text( array( 'post_id' => 10, 'apply' => true, 'force' => true ) );
	check( 'updated' === $hooked['pages'][0]['result'] && true === $hooked['pages'][0]['hook_error'] && true === $hooked['pages'][0]['can_undo'] && 1 === $hooked['updated'] && 0 === $hooked['failed'] && false !== strpos( $hooked['note'], 'hook_error' ), 'R5: si un gancho de guardado falla después de escribir no se responde failed: el texto quedó guardado: ' . json_encode( $hooked['pages'][0], JSON_UNESCAPED_UNICODE ) );
	check( $T::same( $GLOBALS['posts'][10]['post_content'], $T::render( 10 ) ) && $other === $GLOBALS['opt'][ $W::TEXT_UNDO . 10 ]['content'] && 'antes' === $GLOBALS['posts'][10]['post_modified'] && array() === ( $GLOBALS['filters']['wp_insert_post_data'][ PHP_INT_MAX ] ?? array() ), 'R5: y quedó bien guardado, con su copia para deshacer y la entrada conservada' );
	$GLOBALS['throw_on_save'] = '';

	// --- R6: la entrada de AHORA. Otra petición la cambia mientras se pinta el diseño (leerla antes no vale) ---
	$stale_page = function( $id, $title ) use ( $heading ) { page( $id, $title, '<p>Texto viejo de la página.</p>', array( $heading( 'Texto nuevo de la página' ) ), array( 'post_password' => 'secreta' ) ); };
	// a) La mandan a la papelera: no se guarda (antes volvía a «publish»).
	$stale_page( 30, 'Se va a la papelera' );
	$GLOBALS['meanwhile'][30][2] = function() { $GLOBALS['posts'][30]['post_status'] = 'trash'; };
	$writes  = count( $GLOBALS['updates'] );
	$trashed = $W::refresh_content_text( array( 'post_id' => 30, 'apply' => true ) );
	check( 'changed' === $trashed['pages'][0]['result'] && 1 === $trashed['skipped'] && 0 === $trashed['updated'] && 'trash' === $GLOBALS['posts'][30]['post_status'] && '<p>Texto viejo de la página.</p>' === $GLOBALS['posts'][30]['post_content'] && $writes === count( $GLOBALS['updates'] ) && false !== strpos( $trashed['note'], 'changed' ), 'R6: una página que otra petición mandó a la papelera mientras se revisaba no se guarda ni vuelve a publicarse: ' . json_encode( array( $trashed['pages'][0], $GLOBALS['posts'][30]['post_status'] ), JSON_UNESCAPED_UNICODE ) );
	// b) Le corrigen el título, la pasan a borrador y le quitan la contraseña: se guarda el texto y esos cambios se quedan.
	$stale_page( 31, 'Título con errata' );
	$GLOBALS['meanwhile'][31][1] = function() { $GLOBALS['posts'][31] = array( 'post_title' => 'Título corregido', 'post_status' => 'draft', 'post_password' => '', 'post_modified' => 'hace un momento' ) + $GLOBALS['posts'][31]; };
	$edited = $W::refresh_content_text( array( 'post_id' => 31, 'apply' => true ) );
	check( 'updated' === $edited['pages'][0]['result'] && 'Título corregido' === $GLOBALS['posts'][31]['post_title'] && 'draft' === $GLOBALS['posts'][31]['post_status'] && '' === $GLOBALS['posts'][31]['post_password'] && 'hace un momento' === $GLOBALS['posts'][31]['post_modified'] && false !== strpos( $GLOBALS['posts'][31]['post_content'], 'Texto nuevo' ), 'R6: lo que otra petición cambió mientras tanto (título, estado, contraseña) no se revierte: ' . json_encode( array_diff_key( $GLOBALS['posts'][31], array( 'post_content' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
	// c) Le guardan otro texto: ya no es lo que se revisó, no se pisa.
	$stale_page( 32, 'Guardada por el editor' );
	$GLOBALS['meanwhile'][32][2] = function() { $GLOBALS['posts'][32]['post_content'] = '<p>Texto que acaba de guardar el editor.</p>'; };
	$raced = $W::refresh_content_text( array( 'post_id' => 32, 'apply' => true ) );
	check( 'changed' === $raced['pages'][0]['result'] && '<p>Texto que acaba de guardar el editor.</p>' === $GLOBALS['posts'][32]['post_content'], 'R6: un texto guardado por otra petición mientras se revisaba no se pisa' );
	// d) La programan: su estado ya no es de los que se revisan.
	$stale_page( 35, 'La programan' );
	$GLOBALS['meanwhile'][35][2] = function() { $GLOBALS['posts'][35]['post_status'] = 'future'; };
	check( 'changed' === $W::refresh_content_text( array( 'post_id' => 35, 'apply' => true ) )['pages'][0]['result'] && 'future' === $GLOBALS['posts'][35]['post_status'] && '<p>Texto viejo de la página.</p>' === $GLOBALS['posts'][35]['post_content'], 'R6: ni una que programaron mientras tanto' );

	// --- R7: lo que se guarda es lo que se verificó. El constructor vuelve a pintar al guardar: si esa vez sale otra cosa, se devuelve lo anterior ---
	page( 33, 'El tercer pintado dice otra cosa', "<p>Texto anterior con C:\\ruta y «comillas».</p>", array( array( 'widgetType' => 'third', 'settings' => array( 'then' => '<p>Otra cosa que nadie verificó.</p>' ) ) ) );
	$different = $W::refresh_content_text( array( 'post_id' => 33, 'apply' => true ) );
	check( 'failed' === $different['pages'][0]['result'] && 'mismatch' === $different['pages'][0]['detail'] && true === $different['pages'][0]['restored'] && "<p>Texto anterior con C:\\ruta y «comillas».</p>" === $GLOBALS['posts'][33]['post_content'] && ! isset( $GLOBALS['opt'][ $W::TEXT_UNDO . 33 ] ) && false !== strpos( $different['note'], 'mismatch' ), 'R7: si lo guardado no dice lo verificado se devuelve el texto anterior letra por letra y es failed: ' . json_encode( array( $different['pages'][0], $GLOBALS['posts'][33]['post_content'] ), JSON_UNESCAPED_UNICODE ) );
	page( 34, 'El tercer pintado sale vacío', '<p>Texto anterior que no debe perderse.</p>', array( array( 'widgetType' => 'third', 'settings' => array( 'then' => '' ) ) ) );
	$blank = $W::refresh_content_text( array( 'post_id' => 34, 'apply' => true ) );
	check( 'failed' === $blank['pages'][0]['result'] && true === $blank['pages'][0]['restored'] && '<p>Texto anterior que no debe perderse.</p>' === $GLOBALS['posts'][34]['post_content'], 'R7: si quedó vacío también se devuelve el anterior: nunca se deja una página sin texto' );

	echo "Texto de las páginas del constructor: analyze-post lee el diseño y refresh-content-text rehace el guardado ($checks comprobaciones).\n";
}
