<?php
/**
 * IA Tools · la sección que se actualiza sola (`digitalisimo-ia/dynamic-list`). Caso real (2026-12-22): al rediseñar la
 * portada de un sitio con miles de entradas, el Asistente la armó con tarjetas fijas copiando a mano títulos y fotos; la
 * portada caducaba cada día y nunca propuso un listado que se llenara solo, porque ninguna herramienta lo creaba. Sin
 * WordPress, con el constructor y el modelo simulados (en el Playground, tests/playground/ia-dynamic-list.sh, con los
 * reales):
 *   L1  se ofrece al modelo y al MCP del sitio (y al de Elements), no destructiva, con su guía en la descripción (de
 *       2000 caracteres o menos); edita sin tarjeta un borrador de la conversación, como build-composition;
 *   L2  options sólo lee: tipos de contenido con cuántos hay, sus clasificaciones con los nombres más usados, los
 *       diseños, que no hay «lo más leído» y, con la página, sus secciones;
 *   L3  «las 4 últimas de Fútbol con foto» en una página publicada: tarjeta en llano; nada antes del «sí»; después la
 *       sección queda en el autoguardado (lo publicado no cambia), con el listado de Elements acotado (4 por página, la
 *       categoría, sin paginar, con su identificador de consulta) y la respuesta trae la vista previa y lo que sale hoy;
 *   L4  categoría mal escrita o vacía, o un tipo sin nada publicado: ni tarjeta ni sección; el error dice las parecidas;
 *   L5  sin acentos ni mayúsculas; un nombre que es categoría y etiqueta a la vez se pregunta;
 *   L6  los cuatro diseños: columnas por dispositivo, la destacada con dos listados que no se repiten, sin foto en los
 *       titulares; cantidades fuera de 1 a 12 no pasan; nunca «todas»;
 *   L7  la posición: al principio, al final, después de una sección (clásica o atómica) y cambiar una sección propia en
 *       su lugar; las secciones ajenas no se tocan;
 *   L8  deshacer quita la sección (o deja la anterior); no deshace si alguien la cambió; sí si sólo se volvió a guardar;
 *   L9  permisos y límites: sin permiso, página que no es del constructor, otra persona en el editor, sin Elements;
 *   L10 colores y letras del sitio: los propios del kit por referencia, los que el sitio usa donde el kit trae los de
 *       fábrica, siempre legibles, nunca los de fábrica del constructor;
 *   L11 la regla para el modelo sólo en sitios con contenido que listar, dentro del tope de las instrucciones;
 *   L12 la consulta acotada: sin contar todas las entradas mientras el listado no pagine;
 *   L13 por el MCP (sin chat) corre en una llamada; otro tipo de contenido con su propia clasificación.
 *   L14 (revisión adversarial de 57816db6): deshacer tras un guardado real del editor (que quita los ajustes que valen lo
 *       de fábrica) y no tras un cambio a mano del orden; «no repetir» nunca deja una sección vacía y dice lo que de
 *       verdad sale; dos categorías con el mismo nombre se pueden elegir. Fallan con 57816db6.
 *   L15 convertir (conversación real del 2026-12-24: «que las secciones se ajusten de manera automática a las últimas
 *       subidas» y el Asistente respondió que no podía): de una página publicada con varias secciones de tarjetas hechas a
 *       mano, un pedido, UNA tarjeta y un deshacer que deja la página byte por byte; clásicas y atómicas, con el título,
 *       los botones y las secciones que no son de publicaciones intactos.
 *   L16 pedir el esquema de `posts`, `loop-grid`… dice con qué se hace, no «tipo desconocido».
 *   L17 convertir conserva el acomodo (pedido del 2026-12-24: cuatro tarjetas chicas en fila pasaban a 2×2 grandes en
 *       una página angosta): las mismas tarjetas por fila que el original, con marco sólo si lo tenían, con el tamaño de
 *       su título y la proporción de su foto; en celular, una por fila; más de doce se dice en la tarjeta. Falla con
 *       2593c5e8.
 * Falla con el código de main fe8fe31b (IA Tools 1.0.110): la herramienta no existe. Uso: php tests/ia-assistant-listado.php
 */
namespace Elementor {
	class Plugin {
		public static $instance;
		public $widgets_manager;
		public $documents;
		public $experiments;
	}
	/** Un documento del constructor: lee y guarda el `_elementor_data` de su entrada (la página o su autoguardado). */
	class Fake_Doc {
		public $id;
		public $main;
		public function __construct( $id, $main ) { $this->id = (int) $id; $this->main = (int) $main; }
		public function get_main_id() { return $this->main; }
		public function get_elements_data() { $data = json_decode( (string) ( $GLOBALS['meta'][ $this->id ]['_elementor_data'] ?? '[]' ), true ); return is_array( $data ) ? $data : array(); }
		public function save( $data ) { $GLOBALS['meta'][ $this->id ]['_elementor_data'] = json_encode( $data['elements'] ); $GLOBALS['saves'][] = $this->id; return true; }
		public function get_wp_preview_url() { return 'https://sitio.test/?page_id=' . $this->main . '&preview_id=' . $this->main . '&preview_nonce=abc123&preview=true'; }
		public function get_edit_url() { return 'https://sitio.test/wp-admin/post.php?post=' . $this->main . '&action=elementor'; }
	}
	class Fake_Documents {
		public function get( $id, $from_cache = true ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? new Fake_Doc( $id, $id ) : false; }
		/** Como el núcleo: el autoguardado de la persona si existe. */
		public function get_doc_or_auto_save( $id, $user = 0 ) { $auto = (int) ( $GLOBALS['autosaves'][ (int) $id ][ (int) $user ] ?? 0 ); return $auto ? new Fake_Doc( $auto, $id ) : $this->get( $id ); }
	}
	class Fake_Widgets_Manager {
		public $types = array( 'digitalisimo-posts' => true, 'heading' => true );
		public function get_widget_types( $name = null ) { return null === $name ? $this->types : ( $this->types[ $name ] ?? null ); }
	}
	class Fake_Experiments {
		public $on = array( 'container' => true );
		public function is_feature_active( $feature ) { return ! empty( $this->on[ $feature ] ); }
	}
}

namespace Elementor\Core\Utils\Document {
	/** Como el núcleo: en una página publicada o privada guarda en el autoguardado de la persona; si no, en la página. */
	class Document_Mutator {
		public static function instance() { return new self(); }
		public function save_as_draft( $document, array $elements, $preserve_live_status = false ) {
			if ( ! empty( $GLOBALS['fail_save'] ) ) {
				return new \WP_Error( 'elementor_save_failed', 'No se pudo.' );
			}
			$main   = $document->get_main_id();
			$target = new \Elementor\Fake_Doc( $main, $main );
			if ( $preserve_live_status && in_array( $GLOBALS['posts'][ $main ]->post_status, array( 'publish', 'private' ), true ) ) {
				$user = get_current_user_id();
				if ( empty( $GLOBALS['autosaves'][ $main ][ $user ] ) ) {
					$GLOBALS['autosaves'][ $main ][ $user ] = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $main, 'post_title' => 'Autoguardado' ) );
				}
				$target = new \Elementor\Fake_Doc( $GLOBALS['autosaves'][ $main ][ $user ], $main );
			}
			$target->save( array( 'elements' => $elements ) );
			return $target;
		}
	}
}

namespace {
	/* Tipos de contenido y clasificaciones, como los objetos de WordPress. */
	function l_labels( $many, $one ) { return (object) array( 'name' => $many, 'singular_name' => $one ); }
	$GLOBALS['types'] = array(
		'post'              => (object) array( 'name' => 'post', 'label' => 'Entradas', 'labels' => l_labels( 'Entradas', 'Entrada' ), 'public' => true ),
		'page'              => (object) array( 'name' => 'page', 'label' => 'Páginas', 'labels' => l_labels( 'Páginas', 'Página' ), 'public' => true ),
		'attachment'        => (object) array( 'name' => 'attachment', 'label' => 'Medios', 'labels' => l_labels( 'Medios', 'Medio' ), 'public' => true ),
		'product'           => (object) array( 'name' => 'product', 'label' => 'Productos', 'labels' => l_labels( 'Productos', 'Producto' ), 'public' => true ),
		'elementor_library' => (object) array( 'name' => 'elementor_library', 'label' => 'Plantillas', 'labels' => l_labels( 'Plantillas', 'Plantilla' ), 'public' => true ),
	);
	function get_post_types( $args = array(), $output = 'names' ) { return 'objects' === $output ? $GLOBALS['types'] : array_combine( array_keys( $GLOBALS['types'] ), array_keys( $GLOBALS['types'] ) ); }
	$GLOBALS['taxonomies'] = array(
		'category'    => (object) array( 'name' => 'category', 'labels' => l_labels( 'Categorías', 'Categoría' ), 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ) ),
		'post_tag'    => (object) array( 'name' => 'post_tag', 'labels' => l_labels( 'Etiquetas', 'Etiqueta' ), 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ) ),
		'post_format' => (object) array( 'name' => 'post_format', 'labels' => l_labels( 'Formatos', 'Formato' ), 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ) ),
		'product_cat' => (object) array( 'name' => 'product_cat', 'labels' => l_labels( 'Categorías de productos', 'Categoría de producto' ), 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'product' ) ),
		'oculta'      => (object) array( 'name' => 'oculta', 'labels' => l_labels( 'Ocultas', 'Oculta' ), 'public' => false, 'show_ui' => false, 'hierarchical' => false, 'object_type' => array( 'post' ) ),
	);
	function get_taxonomy( $name ) { return $GLOBALS['taxonomies'][ $name ] ?? false; }
	function get_object_taxonomies( $type, $output = 'names' ) {
		$out = array();
		foreach ( $GLOBALS['taxonomies'] as $name => $tax ) {
			if ( in_array( $type, $tax->object_type, true ) ) {
				$out[ $name ] = 'objects' === $output ? $tax : $name;
			}
		}
		return $out;
	}
	$GLOBALS['terms'] = array();
	function l_term( $tax, $name, $slug = '' ) {
		static $n = 500;
		$id   = ++$n;
		$term = (object) array( 'term_id' => $id, 'term_taxonomy_id' => $id, 'name' => $name, 'slug' => '' !== $slug ? $slug : strtolower( preg_replace( '/[^a-z0-9]+/i', '-', strtr( $name, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n' ) ) ) ), 'taxonomy' => $tax, 'count' => 0 );
		$GLOBALS['terms'][ $id ] = $term;
		return $term;
	}
	/**
	 * Como get_terms(): `search` es un LIKE sin distinguir mayúsculas pero SÍ acentos (como SQLite; MySQL tampoco los
	 * distingue), `slug` es exacto, `hide_empty` deja fuera las vacías y `orderby count` ordena de más a menos.
	 */
	function get_terms( $args = array() ) {
		$GLOBALS['term_queries'][] = $args;
		$out = array_values(
			array_filter(
				$GLOBALS['terms'],
				function ( $t ) use ( $args ) {
					if ( isset( $args['taxonomy'] ) && ! in_array( $t->taxonomy, (array) $args['taxonomy'], true ) ) return false;
					if ( ! empty( $args['hide_empty'] ) && $t->count < 1 ) return false;
					if ( isset( $args['slug'] ) && $t->slug !== $args['slug'] ) return false;
					if ( isset( $args['name'] ) && $t->name !== $args['name'] ) return false;
					if ( isset( $args['search'] ) && false === stripos( $t->name, (string) $args['search'] ) && false === stripos( $t->slug, (string) $args['search'] ) ) return false;
					return true;
				}
			)
		);
		if ( 'count' === ( $args['orderby'] ?? '' ) ) {
			usort( $out, function ( $a, $b ) { return $b->count - $a->count; } );
		}
		return ! empty( $args['number'] ) ? array_slice( $out, 0, (int) $args['number'] ) : $out;
	}
	function get_term( $id, $tax = '' ) { return $GLOBALS['terms'][ (int) $id ] ?? null; }
	function get_term_by( $field, $value, $tax = '' ) { foreach ( $GLOBALS['terms'] as $t ) if ( (int) $t->term_taxonomy_id === (int) $value ) return $t; return false; }
	function wp_count_posts( $type = 'post' ) { $n = 0; foreach ( $GLOBALS['posts'] as $p ) if ( $type === $p->post_type && 'publish' === $p->post_status ) $n++; return (object) array( 'publish' => $n ); }
	function remove_query_arg( $key, $url ) { return preg_replace( '/([?&])' . preg_quote( $key, '/' ) . '=[^&]*&?/', '$1', $url ); }

	$tool = 'dynamic-list';
	require __DIR__ . '/ia-assistant-agent/cambios.php';
	if ( ! function_exists( 'add_option' ) ) {
		function add_option( $k, $v = '', $dep = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; }
	}
	if ( ! function_exists( 'delete_option' ) ) {
		function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
	}
	if ( ! function_exists( 'delete_post_meta' ) ) {
		function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
	}

	/** El lector del diseño del sitio, simulado: lo que el kit define como propio, lo que el sitio usa y sus letras. */
	final class Digitalisimo_AI_Site_Look {
		public static $look  = array( 'kit_colors' => array(), 'kit_fonts' => array() );
		public static $brand = array();
		public static $fonts = array();
		public static function read( $fresh = false ) { return self::$look; }
		public static function brand_colors( $look = null ) { return self::$brand; }
		public static function fonts( $look = null ) { return self::$fonts; }
	}
	function l_kit( array $colors, $body = '' ) {
		$rows = array();
		foreach ( $colors as $id => $hex ) {
			$rows[] = array( '_id' => $id, 'title' => ucfirst( $id ), 'color' => $hex );
		}
		$GLOBALS['options']['elementor_active_kit']        = 9;
		$GLOBALS['meta'][9]['_elementor_page_settings'] = array_filter( array( 'system_colors' => $rows, 'body_background_color' => $body ) );
	}
	$FACTORY = array( 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' );
	l_kit( $FACTORY );

	\Elementor\Plugin::$instance                  = new \Elementor\Plugin();
	\Elementor\Plugin::$instance->widgets_manager = new \Elementor\Fake_Widgets_Manager();
	\Elementor\Plugin::$instance->documents       = new \Elementor\Fake_Documents();
	\Elementor\Plugin::$instance->experiments     = new \Elementor\Fake_Experiments();

	/* El sitio: categorías, una etiqueta con el nombre de una categoría, entradas con y sin imagen y productos. */
	$futbol   = l_term( 'category', 'Fútbol' );
	$beisbol  = l_term( 'category', 'Béisbol' );
	$futamer  = l_term( 'category', 'Fútbol americano' );
	$vacia    = l_term( 'category', 'Ajedrez' );
	$local    = l_term( 'category', 'Local' );
	$tag_loc  = l_term( 'post_tag', 'Local' );
	$tag_liga = l_term( 'post_tag', 'Liguilla' );
	$bombas   = l_term( 'product_cat', 'Bombas' );
	function l_post( $title, array $terms = array(), $thumb = true, $type = 'post', $status = 'publish' ) {
		$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title, 'post_author' => 1 ) );
		foreach ( $terms as $term ) {
			$GLOBALS['rel'][ $id ][ $term->taxonomy ][] = (int) $term->term_id;
			if ( 'publish' === $status ) {
				$term->count++;
			}
		}
		if ( $thumb ) {
			$GLOBALS['meta'][ $id ]['_thumbnail_id'] = 900 + $id;
		}
		return $id;
	}
	$notas = array();
	for ( $i = 1; $i <= 7; $i++ ) {
		$notas['f'][] = l_post( 'Nota de fútbol ' . chr( 64 + $i ), array( $futbol ) );
	}
	for ( $i = 1; $i <= 3; $i++ ) {
		$notas['b'][] = l_post( 'Nota de béisbol ' . chr( 64 + $i ), array( $beisbol, $tag_liga ), 1 !== $i );
	}
	$notas['l'][] = l_post( 'Nota local A', array( $local, $tag_loc ) );
	$notas['a'][] = l_post( 'Nota de americano A', array( $futamer ) );
	l_post( 'Borrador de ajedrez', array( $vacia ), true, 'post', 'draft' );

	/* La portada publicada: una sección clásica, una atómica y un pie de sección. */
	$portada = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_author' => 1 ) );
	$GLOBALS['meta'][ $portada ]['_elementor_edit_mode'] = 'builder';
	$tree = array(
		array( 'id' => 'aaa0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'aaa0002', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Bienvenidos al diario' ), 'elements' => array() ) ) ),
		array( 'id' => 'bbb0001', 'elType' => 'e-flexbox', 'settings' => array(), 'elements' => array( array( 'id' => 'bbb0002', 'elType' => 'widget', 'widgetType' => 'e-heading', 'settings' => array( 'title' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => 'Noticias de hoy' ) ) ) ), 'elements' => array() ) ) ),
		array( 'id' => 'ccc0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'ccc0002', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>Suscríbete al boletín</p>' ), 'elements' => array() ) ) ),
	);
	$GLOBALS['meta'][ $portada ]['_elementor_data'] = json_encode( $tree );
	$GLOBALS['options']['show_on_front'] = 'page';
	$GLOBALS['options']['page_on_front'] = $portada;

	$CLASS = 'Digitalisimo_AI_Dynamic_List';
	if ( class_exists( $CLASS ) ) {
		$CLASS::init();
		$CLASS::register();
	}
	Digitalisimo_AI_Assistant_Ability::register();
	$NAME = 'digitalisimo-ia-dynamic-list';
	$TOOL = 'digitalisimo-ia/dynamic-list';
	function l_live( $id ) { return json_decode( $GLOBALS['meta'][ $id ]['_elementor_data'], true ); }
	/** Lo que editan las herramientas del constructor: el autoguardado de la persona o, si no hay, la página. */
	function l_staged( $id ) { $auto = (int) ( $GLOBALS['autosaves'][ $id ][ get_current_user_id() ] ?? 0 ); return json_decode( $GLOBALS['meta'][ $auto ?: $id ]['_elementor_data'], true ); }
	function l_ours( array $tree ) { return array_values( array_filter( $tree, function ( $el ) { return false !== strpos( (string) ( $el['settings']['css_classes'] ?? '' ), 'digi-lista-viva' ); } ) ); }
	function l_listings( array $el ) { $out = 'digitalisimo-posts' === ( $el['widgetType'] ?? '' ) ? array( $el ) : array(); foreach ( $el['elements'] ?? array() as $child ) $out = array_merge( $out, l_listings( $child ) ); return $out; }
	/** Cuántas pide y en cuántas columnas va un listado, sea cual sea su piel. */
	function l_per( array $listing ) { $s = $listing['settings']; return (int) $s[ $s['_skin'] . '_posts_per_page' ]; }
	function l_cols( array $listing, $device = '' ) { $s = $listing['settings']; return (string) $s[ $s['_skin'] . '_columns' . $device ]; }
	function l_heading( array $el ) { foreach ( $el['elements'] ?? array() as $child ) { if ( 'heading' === ( $child['widgetType'] ?? '' ) ) return $child; $deep = l_heading( $child ); if ( $deep ) return $deep; } return null; }
	function l_reset( $id, array $tree ) { unset( $GLOBALS['autosaves'][ $id ] ); $GLOBALS['meta'][ $id ]['_elementor_data'] = json_encode( $tree ); }
	/** Sin tarjeta ni escritura: lo que el modelo recibió (el motivo). */
	function l_refused( array $ev, $id, array $tree ) { return ! t_card( $ev ) && l_live( $id ) === $tree && empty( $GLOBALS['autosaves'][ $id ] ); }
	function l_said() { $sent = t_sent(); return t_json( $sent ); }

	/* ---------------- L1 ---------------- */
	$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
	check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )[ $TOOL ] ), 'L1: la sección que se actualiza sola se le ofrece al modelo' );
	$ab   = wp_get_ability( $TOOL );
	$desc = $ab ? (string) $CLASS::definition()['description'] : '';
	check( $ab && false === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && strlen( $desc ) <= 2100 && mb_strlen( $desc ) <= 2000, 'L1: no destructiva, con su guía en la descripción (' . mb_strlen( $desc ) . ' caracteres, tope 2000)' );
	check( false !== strpos( $desc, 'SE ACTUALIZAN SOLAS' ) && false !== strpos( $desc, 'nunca copies títulos ni fotos a mano' ) && false !== strpos( $desc, 'no se actualizan' ) && false !== strpos( $desc, 'lo más leído' ) && false !== strpos( $desc, 'no inventes otro' ), 'L1: la descripción dice cuándo usarla, que no se copia a mano, que lo elegido uno por uno no se actualiza y que no hay «lo más leído»' );
	check( in_array( $TOOL, (array) apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'L1: el MCP del sitio (y el de Elements) la ofrece' );
	check( in_array( $TOOL, (array) apply_filters( 'digitalisimo_ai_assistant_draft_editors', Digitalisimo_AI_Assistant_Tools::DRAFT_EDITORS ), true ), 'L1: un borrador que creó la conversación se ajusta sin tarjeta, como con build-composition' );
	$borrador = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Propuesta de portada', 'post_author' => 1 ) );
	$GLOBALS['meta'][ $borrador ]['_elementor_edit_mode'] = 'builder';
	$GLOBALS['meta'][ $borrador ]['_elementor_data']      = '[]';
	$GLOBALS['meta'][ $borrador ][ Digitalisimo_AI_Assistant_Tools::STAMP_META ] = Digitalisimo_AI_Assistant_Tools::fingerprint( $borrador );
	$entry = $catalog[ $TOOL ] ?? array( 'name' => $TOOL, 'annotations' => array() );
	check( 'edit' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'add', 'post_id' => $borrador ), array( $borrador ) ), 'L1: add sobre un borrador de esta conversación corre sin tarjeta' );
	check( '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'undo', 'post_id' => $borrador ), array( $borrador ) ) && '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'add', 'post_id' => $portada ), array( $borrador ) ), 'L1: deshacer y una página publicada van siempre a la tarjeta' );

	/* ---------------- L2: options ---------------- */
	$ev   = t_ask( $NAME, array( 'action' => 'options', 'post_id' => $portada ), '¿qué puedo poner en la portada?' );
	$data = t_sent()['datos'] ?? array();
	$tipos = array_column( $data['tipos'] ?? array(), null, 'type' );
	check( ! t_card( $ev ) && array( 'post', 'product' ) === array_keys( $tipos ) && 12 === ( $tipos['post']['publicadas'] ?? 0 ) && 'Entradas' === $tipos['post']['nombre'], 'L2: options sin tarjeta da los tipos con listado (sin páginas, medios ni plantillas) y cuántos hay publicados: ' . t_json( array_keys( $tipos ) ) . ' ' . l_said() );
	$clas = array_column( $tipos['post']['clasificaciones'] ?? array(), null, 'taxonomy' );
	check( array( 'category', 'post_tag' ) === array_keys( $clas ) && 'Fútbol' === ( $clas['category']['mas_usadas'][0]['nombre'] ?? '' ) && 7 === ( $clas['category']['mas_usadas'][0]['publicadas'] ?? 0 ) && ! in_array( 'Ajedrez', array_column( $clas['category']['mas_usadas'], 'nombre' ), true ), 'L2: sus clasificaciones visibles con los nombres más usados primero, sin las vacías ni las ocultas: ' . t_json( $clas ) );
	check( array( 'grid', 'featured', 'list', 'headlines' ) === array_column( $data['disenos'] ?? array(), 'layout' ) && false !== strpos( (string) ( $data['nota'] ?? '' ), 'lo más leído' ) && ! in_array( 'views', $data['ordenes'] ?? array( 'views' ), true ), 'L2: los cuatro diseños y la nota de que no hay «lo más leído»' );
	check( array( 'Bienvenidos al diario', 'Noticias de hoy', 'Suscríbete al boletín' ) === ( $data['secciones'] ?? null ) && array() === ( $data['listados'] ?? null ), 'L2: con la página, sus secciones por su texto visible (clásicas y atómicas): ' . t_json( $data['secciones'] ?? null ) );
	check( strlen( t_json( $data ) ) < 6000, 'L2: options cabe de sobra en lo que el Asistente le pasa al modelo (' . strlen( t_json( $data ) ) . ' bytes)' );

	/* ---------------- L3: las 4 últimas de Fútbol con foto ---------------- */
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Fútbol', 'count' => 4, 'layout' => 'grid', 'show' => array( 'image', 'date' ) );
	$ev   = t_ask( $NAME, $in, 'pon en la portada las 4 últimas de Fútbol con foto' );
	$card = t_card( $ev );
	check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'L3: va a la tarjeta, sin casilla, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
	$text = (string) ( $card['text'] ?? '' );
	check( t_plain( $text ) && false !== strpos( $text, '«Inicio»' ) && false !== strpos( $text, 'se actualiza sola' ) && false !== strpos( $text, 'cuatro entradas de «Fútbol» (categoría)' ) && false !== strpos( $text, 'con foto y fecha' ) && false !== strpos( $text, 'al final' ), 'L3: la tarjeta lo dice en llano (qué, de dónde, cuántas, dónde), sin números ni nombres internos: ' . $text );
	check( false !== strpos( $text, 'Tu sitio no cambia todavía' ), 'L3: y dice que el sitio no cambia hasta publicar: ' . $text );
	check( l_live( $portada ) === $tree && empty( $GLOBALS['autosaves'][ $portada ] ) && empty( $GLOBALS['saves'] ), 'L3: nada se escribe antes del «sí»' );
	$done = t_yes( $ev );
	$sent = t_sent()['datos'] ?? array();
	check( l_live( $portada ) === $tree, 'L3: tras el «sí» lo publicado no cambia (la portada que ven los visitantes sigue igual)' );
	$staged = l_staged( $portada );
	$ours   = l_ours( $staged );
	check( 4 === count( $staged ) && 1 === count( $ours ) && $staged[3]['id'] === $ours[0]['id'] && array_slice( $staged, 0, 3 ) === $tree, 'L3: la sección queda al final del autoguardado y las demás secciones, intactas: ' . t_json( array_column( $staged, 'id' ) ) );
	$sec  = $ours[0];
	$lst  = l_listings( $sec );
	$s    = $lst[0]['settings'] ?? array();
	check( 'container' === $sec['elType'] && 1 === count( $lst ) && 'Fútbol' === ( l_heading( $sec )['settings']['title'] ?? '' ) && preg_match( '/^[0-9a-f]{7}$/', $sec['id'] ), 'L3: un contenedor con el título «Fútbol» y un listado de Elements' );
	check( 'cards' === ( $s['_skin'] ?? '' ) && 'post' === ( $s['posts_post_type'] ?? '' ) && array( 'terms' ) === ( $s['posts_include'] ?? null ) && array( (string) $futbol->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 4 === ( $s['cards_posts_per_page'] ?? 0 ), 'L3: el listado pide las 4 de esa categoría: ' . t_json( array_intersect_key( $s, array_flip( array( '_skin', 'posts_post_type', 'posts_include', 'posts_include_term_ids', 'cards_posts_per_page' ) ) ) ) );
	check( 'post_date' === $s['posts_orderby'] && 'desc' === $s['posts_order'] && '' === $s['pagination_type'] && 'digitalisimo_ia_lista' === $s['posts_query_id'] && 'yes' === $s['posts_ignore_sticky_posts'], 'L3: lo más reciente primero, sin paginar y con su identificador de consulta (la consulta acotada)' );
	check( '4' === $s['cards_columns'] && '2' === $s['cards_columns_tablet'] && '1' === $s['cards_columns_mobile'] && 'top' === $s['cards_thumbnail'] && array( 'date' ) === $s['cards_meta_data'] && '' === $s['cards_show_excerpt'] && '' === $s['cards_show_badge'], 'L3: cuatro columnas en escritorio, dos en tableta y una en celular; foto y fecha, sin resumen ni distintivo' );
	check( 'ok' === ( t_sent()['estado'] ?? '' ) && ! empty( $sent['change_id'] ) && $sec['id'] === ( $sent['section_id'] ?? '' ) && 'guardada_sin_publicar' === ( $sent['estado'] ?? '' ) && false !== strpos( (string) ( $sent['nota'] ?? '' ), 'publish-document' ), 'L3: la respuesta trae change_id, section_id y dice que falta publicar: ' . l_said() );
	check( false !== strpos( (string) ( $sent['preview_url'] ?? '' ), 'preview=true' ) && false !== strpos( (string) $sent['preview_url'], 'preview_nonce=' ) && false !== strpos( (string) ( $sent['vista_previa'] ?? '' ), 'preview_url' ) && false !== strpos( (string) ( $sent['edit_url'] ?? '' ), 'action=elementor' ), 'L3: con la vista previa de WordPress entera (sin su nonce enseñaría lo publicado) y el enlace para editar: ' . t_json( array( $sent['preview_url'] ?? '', $sent['edit_url'] ?? '' ) ) );
	check( array( 'Nota de fútbol G', 'Nota de fútbol F', 'Nota de fútbol E', 'Nota de fútbol D' ) === ( $sent['ahora_salen'] ?? null ), 'L3: y lo que sale hoy, comprobado (las 4 más nuevas de Fútbol): ' . t_json( $sent['ahora_salen'] ?? null ) );
	$change_l3 = (string) $sent['change_id'];

	/* ---------------- L4: categoría mal escrita, vacía o tipo sin nada ---------------- */
	l_reset( $portada, $tree );
	$GLOBALS['saves'] = array();
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Futbool', 'count' => 4 ), 'las 4 últimas de Futbool' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && empty( $GLOBALS['saves'] ), 'L4: una categoría mal escrita no crea tarjeta ni sección' );
	check( false !== strpos( $msg, 'No encontré' ) && false !== strpos( $msg, 'Parecidas: «Fútbol» (categoría, 7)' ) && false !== strpos( $msg, 'Las más usadas: «Fútbol» (categoría, 7), «Béisbol» (categoría, 3)' ) && false !== strpos( $msg, 'no elijas otra' ), 'L4: dice que no existe y sugiere las parecidas, sin elegir por la persona: ' . $msg );
	check( false !== strpos( $msg, 'No se aplicó nada' ) && 'error' === ( t_sent()['estado'] ?? '' ), 'L4: y el modelo recibe que no se aplicó nada: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Ajedrez' ), 'lo último de Ajedrez' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( $msg, '«Ajedrez» existe pero no tiene entradas que mostrar' ) && false !== strpos( $msg, '«Fútbol» (7)' ), 'L4: una categoría sin nada publicado (sólo un borrador) no deja una sección vacía y dice cuáles sí tienen: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'type' => 'product' ), 'los productos más nuevos' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( $msg, 'no hay productos que mostrar' ), 'L4: un tipo de contenido sin nada publicado tampoco: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'type' => 'recetas' ), 'las recetas' );
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( l_said(), '«Entradas»' ), 'L4: un tipo de contenido que no existe dice cuáles hay: ' . l_said() );

	/* ---------------- L5: sin acentos; el mismo nombre en dos clasificaciones ---------------- */
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'futbol', 'count' => 3 ), 'lo ultimo de futbol' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], 'tres entradas de «Fútbol» (categoría)' ), 'L5: «futbol» sin acento ni mayúscula es «Fútbol», y la tarjeta dice el nombre real: ' . t_json( $card ?: l_said() ) );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Local' ), 'lo último de Local' );
	$msg  = l_said();
	check( ! t_card( $ev ) && false !== strpos( $msg, 'Hay dos que coinciden con «Local»' ) && false !== strpos( $msg, '(categoría, 1)' ) && false !== strpos( $msg, '(etiqueta, 1)' ), 'L5: un nombre que es categoría y etiqueta se pregunta: ' . $msg );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Local', 'taxonomy' => 'etiqueta' ), 'la etiqueta Local' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], 'de «Local» (etiqueta)' ), 'L5: con la clasificación dicha en llano se resuelve: ' . t_json( $card ?: l_said() ) );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'americano' ), 'lo de americano' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], '«Fútbol americano»' ), 'L5: una parte del nombre que sólo coincide con una se entiende y la tarjeta la nombra entera: ' . t_json( $card ?: l_said() ) );
	check( l_live( $portada ) === $tree && empty( $GLOBALS['autosaves'][ $portada ] ), 'L5: ninguna de esas tarjetas sin confirmar escribió nada' );

	/* ---------------- L6: los diseños ---------------- */
	$plan = function ( array $more ) use ( $CLASS, $portada ) { return $CLASS::plan( array_merge( array( 'action' => 'add', 'post_id' => $portada ), $more ) ); };
	$p    = $plan( array( 'layout' => 'featured', 'count' => 4, 'term' => 'Fútbol' ) );
	$lst  = is_wp_error( $p ) ? array() : l_listings( $p['section'] );
	$a    = $lst[0]['settings'] ?? array();
	$b    = $lst[1]['settings'] ?? array();
	check( 2 === count( $lst ) && 1 === $a['classic_posts_per_page'] && 3 === $b['classic_posts_per_page'] && 1 === ( $b['posts_offset'] ?? 0 ) && ! isset( $a['posts_offset'] ) && ! isset( $b['posts_avoid_duplicates'] ), 'L6: «una destacada grande y tres chicas» son dos listados: 1 y 3, el segundo salta la destacada: ' . ( is_wp_error( $p ) ? $p->get_error_message() : t_json( array( $a['classic_posts_per_page'] ?? null, $b['classic_posts_per_page'] ?? null, $b['posts_offset'] ?? null ) ) ) );
	check( 'top' === $a['classic_thumbnail'] && 'left' === $b['classic_thumbnail'] && 'yes' === $a['classic_show_excerpt'] && '' === $b['classic_show_excerpt'] && $a['classic_title_typography_font_size']['size'] > $b['classic_title_typography_font_size']['size'] && $a['classic_title_typography_font_size_mobile']['size'] < $a['classic_title_typography_font_size']['size'], 'L6: la grande con foto arriba, resumen y título mayor (más chico en celular); las chicas con la foto a un lado y sin resumen' );
	$row  = $p['section']['elements'][1] ?? array();
	check( 'row' === ( $row['settings']['flex_direction'] ?? '' ) && 'column' === ( $row['settings']['flex_direction_mobile'] ?? '' ) && 58 === $row['elements'][0]['settings']['width']['size'] && 100 === $row['elements'][0]['settings']['width_mobile']['size'] && 100 === $row['elements'][1]['settings']['width_mobile']['size'], 'L6: dos columnas en escritorio que en celular quedan una debajo de otra, a todo el ancho' );
	check( 'nowrap' === ( $p['section']['settings']['flex_wrap_mobile'] ?? '' ) && 'nowrap' === ( $row['settings']['flex_wrap_mobile'] ?? '' ) && 'nowrap' === ( $row['elements'][1]['settings']['flex_wrap_mobile'] ?? '' ) && 'nowrap' === ( $row['elements'][1]['settings']['flex_wrap'] ?? '' ), 'L6: sus contenedores no «envuelven» en celular (así el listado con la foto a un lado mide bien su altura y la sección siguiente no se le encima)' );
	$p    = $plan( array( 'layout' => 'featured', 'count' => 4, 'no_repeat' => true ) );
	$lst  = l_listings( $p['section'] );
	check( 'yes' === ( $lst[0]['settings']['posts_avoid_duplicates'] ?? '' ) && 'yes' === ( $lst[1]['settings']['posts_avoid_duplicates'] ?? '' ) && ! isset( $lst[1]['settings']['posts_offset'] ) && ! isset( $lst[0]['settings']['posts_include'] ), 'L6: con no_repeat los dos listados evitan lo ya mostrado en la página (sin saltar una de más) y «todo el sitio» no filtra por categoría' );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'layout' => 'featured', 'count' => 4, 'no_repeat' => true ) );
	check( $card && t_plain( $card['text'] ) && false !== strpos( $card['text'], 'cuatro entradas de todo el sitio, lo más reciente, una grande y las demás chicas al lado' ) && false !== strpos( $card['text'], 'No repite' ) && false !== strpos( $card['text'], '«Lo más reciente»' ), 'L6: su tarjeta lo dice: ' . ( $card['text'] ?? '' ) );
	$p    = $plan( array( 'layout' => 'list', 'count' => 5 ) );
	$s    = l_listings( $p['section'] )[0]['settings'];
	check( 'classic' === $s['_skin'] && '1' === $s['classic_columns'] && 'left' === $s['classic_thumbnail'] && 30 === $s['classic_image_width']['size'] && 34 === $s['classic_image_width_mobile']['size'] && 'yes' === $s['classic_show_excerpt'] && 5 === $s['classic_posts_per_page'], 'L6: la lista va una por renglón con la foto a la izquierda, también en celular' );
	$p    = $plan( array( 'layout' => 'headlines', 'count' => 8, 'show' => array( 'image', 'date', 'author' ) ) );
	$s    = l_listings( $p['section'] )[0]['settings'];
	check( 'none' === $s['classic_thumbnail'] && '2' === $s['classic_columns'] && '1' === $s['classic_columns_mobile'] && array( 'author', 'date' ) === $s['classic_meta_data'] && ! in_array( 'image', $p['spec']['show'], true ), 'L6: los titulares nunca llevan foto (aunque se pida) y, si son muchos, van en dos columnas (una en celular)' );
	$cols = array();
	foreach ( array( 1, 2, 3, 4, 5, 6, 8, 9, 12 ) as $n ) {
		$q          = $plan( array( 'layout' => 'grid', 'count' => $n ) );
		$cols[ $n ] = is_wp_error( $q ) ? $q->get_error_message() : l_listings( $q['section'] )[0]['settings']['cards_columns'];
	}
	check( array( 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '3', 6 => '3', 8 => '4', 9 => '3', 12 => '4' ) === $cols, 'L6: las tarjetas se reparten en 1 a 4 columnas según cuántas son: ' . t_json( $cols ) );
	// En una página angosta (un tema de bloques con su plantilla: 645 px de contenido) van menos columnas.
	function wp_is_block_theme() { return ! empty( $GLOBALS['block_theme'] ); }
	function wp_get_global_settings( $path = array() ) { return $GLOBALS['block_theme'] ?? null; }
	$GLOBALS['block_theme'] = '645px';
	$narrow = array();
	foreach ( array( 3, 4, 6, 8 ) as $n ) {
		$narrow[ $n ] = l_listings( $plan( array( 'layout' => 'grid', 'count' => $n ) )['section'] )[0]['settings']['cards_columns'];
	}
	$narrow['titulares'] = l_listings( $plan( array( 'layout' => 'headlines', 'count' => 8 ) )['section'] )[0]['settings']['classic_columns'];
	check( array( 3 => '2', 4 => '2', 6 => '2', 8 => '2', 'titulares' => '2' ) === $narrow, 'L6: en una página angosta (tema de bloques, 645 px) las tarjetas van de dos en dos, sin apretarse: ' . t_json( $narrow ) );
	$GLOBALS['meta'][ $portada ]['_wp_page_template'] = 'elementor_header_footer';
	check( '4' === l_listings( $plan( array( 'layout' => 'grid', 'count' => 4 ) )['section'] )[0]['settings']['cards_columns'], 'L6: con la plantilla de ancho completo del constructor esa página ya no es angosta: cuatro columnas' );
	unset( $GLOBALS['meta'][ $portada ]['_wp_page_template'], $GLOBALS['block_theme'] );
	$p    = $plan( array( 'layout' => 'grid', 'count' => 3, 'show' => array( 'image', 'category', 'excerpt' ), 'term' => 'Béisbol' ) );
	$s    = l_listings( $p['section'] )[0]['settings'];
	check( 'yes' === $s['cards_show_badge'] && 'category' === $s['cards_badge_taxonomy'] && 'yes' === $s['cards_show_excerpt'] && array() === $s['cards_meta_data'], 'L6: con category cada tarjeta lleva su categoría; sin date, no lleva fecha' );
	foreach ( array( array( 'count' => 0 ), array( 'count' => 13 ), array( 'count' => -1 ), array( 'layout' => 'featured', 'count' => 1 ), array( 'layout' => 'carrusel' ), array( 'order' => 'views' ) ) as $bad ) {
		$q = $plan( $bad );
		check( is_wp_error( $q ), 'L6: no pasa ' . t_json( $bad ) );
	}
	$q = $plan( array( 'order' => 'views' ) );
	check( false !== strpos( $q->get_error_message(), 'lo más leído' ), 'L6: pedir el orden por visitas dice que el sitio no las mide: ' . $q->get_error_message() );
	$all = array();
	foreach ( array_keys( $CLASS::LAYOUTS ) as $layout ) {
		foreach ( array( 2, 12 ) as $n ) {
			foreach ( l_listings( $plan( array( 'layout' => $layout, 'count' => $n ) )['section'] ) as $one ) {
				$all[] = (int) $one['settings'][ $one['settings']['_skin'] . '_posts_per_page' ];
			}
		}
	}
	check( min( $all ) >= 1 && max( $all ) <= 12, 'L6: ningún listado pide «todas» ni más de 12 (piden: ' . implode( ', ', $all ) . ')' );

	/* ---------------- L7: la posición y cambiar una sección propia ---------------- */
	// Por el MCP: el permiso primero (ahí sale el motivo en llano de lo que no se puede) y, si pasa, la ejecución.
	$mcp = function ( array $more ) use ( $TOOL, $CLASS, $portada ) {
		$input = array_merge( array( 'post_id' => $portada ), $more );
		$perm  = $CLASS::permission( $input );
		return true === $perm ? wp_get_ability( $TOOL )->execute( $input ) : $perm;
	};
	$r1  = $mcp( array( 'action' => 'add', 'position' => 'start', 'term' => 'Béisbol', 'count' => 3, 'title' => '' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r1 ) && $r1['section_id'] === $st[0]['id'] && null === l_heading( $st[0] ) && array_slice( $st, 1 ) === $tree, 'L7: position start la pone al principio; title "" no pone título: ' . ( is_wp_error( $r1 ) ? $r1->get_error_message() : t_json( array_column( $st, 'id' ) ) ) );
	check( 1 === ( $r1['sin_foto'] ?? 0 ) && false !== strpos( $r1['nota'], '1 de las 3 que salen ahora no tiene imagen destacada y sale sin foto' ), 'L7: avisa que una de las que salen hoy no tiene imagen destacada: ' . $r1['nota'] );
	$r2  = $mcp( array( 'action' => 'add', 'after' => 'noticias de hoy', 'term' => 'Fútbol', 'count' => 2, 'layout' => 'headlines' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r2 ) && array( $r1['section_id'], 'aaa0001', 'bbb0001', $r2['section_id'], 'ccc0001' ) === array_column( $st, 'id' ), 'L7: after la pone tras la sección que tiene ese texto (aquí, una atómica): ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : t_json( array_column( $st, 'id' ) ) ) );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'after' => 'Bienvenidos' ) );
	check( $card && false !== strpos( $card['text'], 'después de «Bienvenidos al diario»' ), 'L7: y la tarjeta dice después de cuál: ' . ( $card['text'] ?? '' ) );
	$bad = $mcp( array( 'action' => 'add', 'after' => 'Economía' ) );
	check( is_wp_error( $bad ) && false !== strpos( $bad->get_error_message(), 'No encontré una sección con el texto «Economía»' ) && false !== strpos( $bad->get_error_message(), '«Bienvenidos al diario»' ), 'L7: un texto que no está en la página dice con qué empiezan sus secciones: ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : 'pasó' ) );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( 2 === count( $opt['listados'] ) && array( 'section_id' => $r2['section_id'], 'titulo' => 'Fútbol', 'type' => 'post', 'term' => 'Fútbol', 'count' => '2', 'layout' => 'headlines' ) == $opt['listados'][1], 'L7: options lista las secciones que ya puso la herramienta, con lo que muestran: ' . t_json( $opt['listados'] ) );
	$r3  = $mcp( array( 'action' => 'add', 'replace' => $r2['section_id'], 'term' => 'Fútbol', 'count' => 6, 'layout' => 'grid' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r3 ) && 5 === count( $st ) && $r3['section_id'] === $st[3]['id'] && 6 === l_listings( $st[3] )[0]['settings']['cards_posts_per_page'] && 2 === count( l_ours( $st ) ), 'L7: replace cambia la sección en su lugar (seis en tarjetas donde había dos titulares), sin dejar la anterior' );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r3['section_id'], 'count' => 3 ) );
	check( $card && 0 === strpos( $card['text'], 'Voy a cambiar en la página «Inicio» la sección que se actualiza sola «Fútbol»: ahora mostrará tres entradas' ), 'L7: su tarjeta dice que cambia esa sección: ' . ( $card['text'] ?? '' ) );
	foreach ( array( 'aaa0001', 'bbb0001', 'noexiste' ) as $other ) {
		$bad = $mcp( array( 'action' => 'add', 'replace' => $other ) );
		check( is_wp_error( $bad ) && l_staged( $portada ) === $st, 'L7: replace no toca una sección que no puso esta herramienta (' . $other . ')' );
	}

	/* ---------------- L8: deshacer ---------------- */
	$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $r3['change_id'] ), 'deshaz el último cambio de esa sección' );
	$card = t_card( $ev );
	check( $card && 'write' === $card['kind'] && false === $card['undo'] && false !== strpos( $card['text'], 'Voy a dejar como estaba la sección que se actualiza sola de la página «Inicio»' ) && l_staged( $portada ) === $st, 'L8: deshacer un cambio pasa por la tarjeta y dice que la deja como estaba: ' . t_json( $card ?: l_said() ) );
	t_yes( $ev );
	$back = l_staged( $portada );
	check( $r2['section_id'] === $back[3]['id'] && 2 === l_listings( $back[3] )[0]['settings']['classic_posts_per_page'] && 5 === count( $back ), 'L8: tras el «sí» vuelve la sección anterior (los dos titulares)' );
	$again = $mcp( array( 'action' => 'undo', 'change_id' => $r3['change_id'] ) );
	check( is_wp_error( $again ) && false !== strpos( $again->get_error_message(), 'ya se deshizo' ), 'L8: un cambio no se deshace dos veces' );
	// Volver a guardar la página (el editor reescribe los ajustes) no impide deshacer.
	$resaved = $back;
	$resaved[0]['settings']['_title'] = 'Listado';
	$resaved[0]['elements'][0]['settings']['cards_item_ratio'] = array( 'size' => 0.66 );
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][1] ]['_elementor_data'] = json_encode( $resaved );
	$undo1 = $mcp( array( 'action' => 'undo', 'change_id' => $r1['change_id'] ) );
	$now   = l_staged( $portada );
	check( ! is_wp_error( $undo1 ) && 4 === count( $now ) && 'aaa0001' === $now[0]['id'] && true === $undo1['deshecho'] && false !== strpos( $undo1['nota'], 'se quitó' ), 'L8: deshacer quita la sección aunque el editor haya vuelto a guardar la página: ' . ( is_wp_error( $undo1 ) ? $undo1->get_error_message() : $undo1['nota'] ) );
	// Si alguien le cambió algo de lo que muestra, no se deshace.
	$changed = $now;
	$changed[2]['elements'][1]['settings']['classic_posts_per_page'] = 9;
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][1] ]['_elementor_data'] = json_encode( $changed );
	$undo2 = $mcp( array( 'action' => 'undo', 'change_id' => $r2['change_id'] ) );
	check( is_wp_error( $undo2 ) && false !== strpos( $undo2->get_error_message(), 'Alguien cambió esa sección después' ) && l_staged( $portada ) === $changed, 'L8: no deshace una sección que alguien cambió a mano después: ' . ( is_wp_error( $undo2 ) ? $undo2->get_error_message() : 'la quitó' ) );
	array_splice( $changed, 2, 1 );
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][1] ]['_elementor_data'] = json_encode( $changed );
	$undo3 = $mcp( array( 'action' => 'undo', 'change_id' => $r2['change_id'] ) );
	check( is_wp_error( $undo3 ) && false !== strpos( $undo3->get_error_message(), 'ya no está' ), 'L8: ni una que ya no está en la página' );
	check( l_live( $portada ) === $tree, 'L8: en todo este tiempo lo publicado no cambió (todo quedó en el autoguardado)' );
	$gone = $mcp( array( 'action' => 'undo', 'change_id' => $change_l3 ) );
	check( is_wp_error( $gone ), 'L8: el cambio de L3, cuya sección ya no existe, tampoco se deshace' );
	// En un borrador se guarda en la página misma y se quita igual.
	$rd = wp_get_ability( $TOOL )->execute( array( 'action' => 'add', 'post_id' => $borrador, 'count' => 3 ) );
	check( ! is_wp_error( $rd ) && 'borrador' === $rd['estado'] && 1 === count( l_ours( l_live( $borrador ) ) ) && empty( $GLOBALS['autosaves'][ $borrador ] ) && false === strpos( $rd['nota'], 'publish-document' ), 'L8: en un borrador la sección queda en el borrador mismo' );
	// Sin sesión de navegador (un cliente MCP con contraseña de aplicación) el enlace de WordPress no serviría: se dice cuál sí.
	function wp_get_session_token() { return $GLOBALS['session_token'] ?? 'tok'; }
	$GLOBALS['session_token'] = '';
	$rs = wp_get_ability( $TOOL )->execute( array( 'action' => 'add', 'post_id' => $borrador, 'count' => 2, 'layout' => 'headlines' ) );
	check( ! is_wp_error( $rs ) && ! isset( $rs['preview_url'] ) && false !== strpos( $rs['vista_previa'], 'create-preview-link' ) && ! empty( $rs['edit_url'] ), 'L8: sin sesión de navegador no se da un enlace de vista previa que no serviría: se manda a create-preview-link' );
	$GLOBALS['session_token'] = 'tok';
	wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => $rs['change_id'] ) );
	$ud = wp_get_ability( $TOOL )->execute( array( 'action' => 'undo' ) );
	check( ! is_wp_error( $ud ) && array() === l_live( $borrador ), 'L8: undo sin change_id deshace el último cambio de la persona' );

	/* ---------------- L9: permisos y límites ---------------- */
	l_reset( $portada, $tree );
	add_filter( 'digitalisimo_ai_assistant_capability', function () { return 'read'; } );
	$GLOBALS['user'] = 3;
	$ev = t_ask( $NAME, $in, 'pon las últimas' );
	check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && l_live( $portada ) === $tree && empty( $GLOBALS['autosaves'][ $portada ] ), 'L9: sin permiso para editar no hay tarjeta ni cambio: ' . t_json( t_of( $ev, 'tool' ) ) );
	remove_all_filters( 'digitalisimo_ai_assistant_capability' );
	$GLOBALS['user'] = 1;
	$sin = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_author' => 1 ) );
	$bad = $plan( array( 'post_id' => $sin ) );
	check( is_wp_error( $bad ) && false !== strpos( $bad->get_error_message(), 'no está hecha con el constructor' ), 'L9: una página que no es del constructor lo dice: ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : 'pasó' ) );
	$bad = $plan( array( 'post_id' => 999999 ) );
	check( is_wp_error( $bad ) && 404 === ( $bad->get_error_data()['status'] ?? 0 ), 'L9: una página que no existe, también' );
	$p   = $CLASS::plan( array( 'action' => 'add', 'page' => 'portada', 'count' => 3 ) );
	check( ! is_wp_error( $p ) && $portada === (int) $p['post']->ID, 'L9: «portada» es la página de inicio que tiene elegida el sitio' );
	$GLOBALS['meta'][ $portada ]['_edit_lock'] = time() . ':2';
	$bad = $plan( array() );
	check( is_wp_error( $bad ) && false !== strpos( $bad->get_error_message(), 'Eli Editora tiene abierta la página «Inicio» en el editor' ), 'L9: si otra persona la tiene abierta en el editor, no se cambia: ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : 'pasó' ) );
	$GLOBALS['meta'][ $portada ]['_edit_lock'] = time() . ':1';
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada ) );
	check( $card && false !== strpos( $card['text'], 'Tienes esa página abierta en el editor' ), 'L9: si la tiene abierta la misma persona, la tarjeta se lo avisa' );
	unset( $GLOBALS['meta'][ $portada ]['_edit_lock'] );
	\Elementor\Plugin::$instance->widgets_manager->types = array( 'heading' => true );
	$bad = $plan( array() );
	check( is_wp_error( $bad ) && false !== strpos( $bad->get_error_message(), 'DIGITALÍSIMO Elements' ) && ! empty( $bad->get_error_data()['digitalisimo_setting'] ), 'L9: sin el listado de Elements dice qué falta (no es un permiso de la persona)' );
	check( '' === (string) apply_filters( 'digitalisimo_ai_assistant_context', '' ), 'L9: y la regla no se le da al modelo' );
	\Elementor\Plugin::$instance->widgets_manager->types = array( 'digitalisimo-posts' => true, 'heading' => true );
	$GLOBALS['fail_save'] = true;
	$had = count( $CLASS::entries() );
	$bad = $mcp( array( 'action' => 'add' ) );
	check( is_wp_error( $bad ) && 500 === ( $bad->get_error_data()['status'] ?? 0 ) && $had === count( $CLASS::entries() ) && false === Digitalisimo_AI_Assistant_Tools::not_applied( $bad ), 'L9: si el constructor no guarda, se dice (sin afirmar que no pasó nada) y no queda un cambio que deshacer' );
	unset( $GLOBALS['fail_save'] );
	\Elementor\Plugin::$instance->experiments->on = array();
	$p = $plan( array( 'layout' => 'featured', 'count' => 3 ) );
	check( 'section' === $p['section']['elType'] && 'column' === $p['section']['elements'][0]['elType'] && 'section' === $p['section']['elements'][0]['elements'][1]['elType'] && 2 === count( l_listings( $p['section'] ) ) && 58 === $p['section']['elements'][0]['elements'][1]['elements'][0]['settings']['_column_size'], 'L9: en un sitio sin contenedores la sección se arma con secciones y columnas' );
	\Elementor\Plugin::$instance->experiments->on = array( 'container' => true );

	/* ---------------- L10: colores y letras del sitio ---------------- */
	$paint = function ( array $more = array() ) use ( $plan ) {
		$p = $plan( array_merge( array( 'layout' => 'grid', 'count' => 3, 'show' => array( 'image', 'category' ) ), $more ) );
		$h = l_heading( $p['section'] )['settings'];
		$s = l_listings( $p['section'] )[0]['settings'];
		return array( 'h' => $h, 's' => $s, 'json' => json_encode( $p['section'] ) );
	};
	$no_factory = function ( $json ) { return ! preg_match( '/#6EC1E4|#61CE70|#7A7A7A/i', $json ); };
	// (a) El kit con colores propios: por referencia al global (si mañana cambian, la sección cambia).
	l_kit( array( 'primary' => '#0B3D91', 'secondary' => '#1C1C1C', 'text' => '#333333', 'accent' => '#E63946' ) );
	Digitalisimo_AI_Site_Look::$look  = array( 'kit_colors' => array( 'primary' => '#0B3D91', 'secondary' => '#1C1C1C', 'text' => '#333333', 'accent' => '#E63946' ), 'kit_fonts' => array( 'primary' => 'Merriweather', 'text' => 'Inter' ) );
	Digitalisimo_AI_Site_Look::$brand = Digitalisimo_AI_Site_Look::$look['kit_colors'];
	Digitalisimo_AI_Site_Look::$fonts = array( 'headings' => 'Merriweather', 'body' => 'Inter' );
	$r = $paint();
	check( 'globals/colors?id=primary' === ( $r['h']['__globals__']['title_color'] ?? '' ) && 'globals/colors?id=secondary' === ( $r['s']['__globals__']['cards_title_color'] ?? '' ) && 'globals/colors?id=accent' === ( $r['s']['__globals__']['cards_badge_bg_color'] ?? '' ) && ! isset( $r['h']['title_color'] ) && ! isset( $r['s']['cards_title_color'] ), 'L10: con colores propios en el kit, el título, las tarjetas y el distintivo los usan por referencia: ' . t_json( array( $r['h']['__globals__'] ?? null, $r['s']['__globals__'] ?? null ) ) );
	check( ! isset( $r['s']['cards_title_typography_font_family'] ) && ! isset( $r['h']['typography_font_family'] ) && 'custom' === $r['s']['cards_title_typography_typography'], 'L10: y la letra del kit se hereda (sólo se fija el tamaño del título)' );
	// (b) El kit de fábrica pero el sitio usa sus colores y su letra en las páginas: van fijos, nunca los de fábrica.
	l_kit( $FACTORY );
	Digitalisimo_AI_Site_Look::$look  = array( 'kit_colors' => array(), 'kit_fonts' => array() );
	Digitalisimo_AI_Site_Look::$brand = array( 'primary' => '#0B3D91', 'secondary' => '#F2C200', 'accent' => '#F2C200', 'text' => '#222222' );
	Digitalisimo_AI_Site_Look::$fonts = array( 'headings' => 'Oswald', 'body' => 'Lato' );
	$r = $paint();
	check( '#0B3D91' === ( $r['h']['title_color'] ?? '' ) && '#222222' === ( $r['s']['cards_title_color'] ?? '' ) && '#F2C200' === ( $r['s']['cards_badge_bg_color'] ?? '' ) && empty( $r['s']['__globals__'] ) && $no_factory( $r['json'] ), 'L10: con el kit de fábrica van los colores que el sitio usa de verdad (el amarillo no se usa en un título: no se lee): ' . t_json( array( $r['h']['title_color'] ?? null, $r['s']['cards_title_color'] ?? null, $r['s']['cards_badge_bg_color'] ?? null ) ) );
	check( '#1F2933' === $r['s']['cards_badge_color'], 'L10: sobre un distintivo claro la letra va oscura' );
	check( 'Oswald' === $r['s']['cards_title_typography_font_family'] && 'Oswald' === $r['h']['typography_font_family'] && 'Lato' === $r['s']['cards_excerpt_typography_font_family'], 'L10: y la letra que usan sus páginas' );
	// (c) Un color propio que no se lee como título (amarillo) no se usa ahí aunque sea el «secundario» del kit.
	l_kit( array( 'primary' => '#0B3D91', 'secondary' => '#F2C200', 'text' => '#7A7A7A', 'accent' => '#61CE70' ) );
	Digitalisimo_AI_Site_Look::$look  = array( 'kit_colors' => array( 'primary' => '#0B3D91', 'secondary' => '#F2C200' ), 'kit_fonts' => array() );
	Digitalisimo_AI_Site_Look::$brand = array( 'primary' => '#0B3D91', 'secondary' => '#F2C200', 'accent' => '#F2C200', 'text' => '#1F2933' );
	Digitalisimo_AI_Site_Look::$fonts = array();
	$r = $paint();
	check( 'globals/colors?id=primary' === ( $r['s']['__globals__']['cards_title_color'] ?? '' ) && 'globals/colors?id=primary' === ( $r['s']['__globals__']['cards_badge_bg_color'] ?? '' ) && '#FFFFFF' === $r['s']['cards_badge_color'], 'L10: el título usa el color propio que sí se lee (el azul), no el amarillo; el distintivo, un color propio (no el verde de fábrica): ' . t_json( $r['s']['__globals__'] ?? null ) );
	// (d) Fondo oscuro del sitio: en lista (sin tarjeta blanca) el título va claro.
	l_kit( $FACTORY, '#111111' );
	Digitalisimo_AI_Site_Look::$look  = array( 'kit_colors' => array(), 'kit_fonts' => array() );
	Digitalisimo_AI_Site_Look::$brand = array( 'primary' => '#0B3D91', 'secondary' => '#0B3D91', 'accent' => '#E63946', 'text' => '#222222' );
	$r = $paint( array( 'layout' => 'list' ) );
	check( '#FFFFFF' === ( $r['s']['classic_title_color'] ?? '' ) && $CLASS::contrast( $r['h']['title_color'] ?? '#111111', '#111111' ) >= 3, 'L10: sobre un fondo oscuro los títulos van en un color que se lee: ' . t_json( array( $r['s']['classic_title_color'] ?? null, $r['h']['title_color'] ?? null ) ) );
	// (e) Un sitio sin colores ni letras propios: nada inventado; el título no queda con el azul claro de fábrica.
	l_kit( $FACTORY );
	Digitalisimo_AI_Site_Look::$brand = array();
	$r = $paint();
	check( 'globals/colors?id=secondary' === ( $r['h']['__globals__']['title_color'] ?? '' ) && ! isset( $r['s']['cards_title_color'] ) && ! isset( $r['s']['__globals__']['cards_title_color'] ) && '#69727D' === $r['s']['cards_badge_bg_color'] && $no_factory( $r['json'] ) && ! isset( $r['s']['cards_title_typography_font_family'] ), 'L10: sin colores propios queda neutro (gris del kit), sin el azul ni el verde de fábrica y sin letras inventadas: ' . t_json( array( $r['h'], $r['s']['cards_badge_bg_color'] ) ) );
	// (f) La letra de la página donde va (aquí, en los estilos de sus elementos atómicos), con el kit de fábrica.
	$con_letra = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Con letra propia', 'post_author' => 1 ) );
	$GLOBALS['meta'][ $con_letra ]['_elementor_edit_mode'] = 'builder';
	$atomic = function ( $id, $type, $family ) {
		return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => array(), 'styles' => array( 's-' . $id => array( 'id' => 's-' . $id, 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop' ), 'props' => array( 'font-family' => array( '$$type' => 'e-heading' === $type ? 'font-family' : 'string', 'value' => $family ), 'color' => array( '$$type' => 'color', 'value' => '#0B3D91' ) ) ) ) ) ), 'elements' => array() );
	};
	$GLOBALS['meta'][ $con_letra ]['_elementor_data'] = json_encode( array( array( 'id' => 'ddd0001', 'elType' => 'e-flexbox', 'settings' => array(), 'elements' => array( $atomic( 'ddd0002', 'e-heading', 'Georgia' ), $atomic( 'ddd0003', 'e-paragraph', 'Verdana' ), $atomic( 'ddd0004', 'e-paragraph', 'Verdana' ), $atomic( 'ddd0005', 'e-paragraph', '"; } body { display:none' ) ) ) ) );
	$r = $paint( array( 'post_id' => $con_letra, 'show' => array( 'image', 'excerpt' ) ) );
	check( 'Georgia' === ( $r['h']['typography_font_family'] ?? '' ) && 'Georgia' === ( $r['s']['cards_title_typography_font_family'] ?? '' ) && 'Verdana' === ( $r['s']['cards_excerpt_typography_font_family'] ?? '' ), 'L10: con el kit de fábrica, la sección toma la letra de los títulos y de los textos de la página donde va (también de elementos atómicos): ' . t_json( array( $r['h']['typography_font_family'] ?? null, $r['s']['cards_title_typography_font_family'] ?? null, $r['s']['cards_excerpt_typography_font_family'] ?? null ) ) );
	check( false === strpos( $r['json'], 'display:none' ), 'L10: un valor de letra que no es un nombre de letra no se copia' );
	check( $CLASS::contrast( '#FFFFFF', '#000000' ) > 20.9 && $CLASS::contrast( '#777777', '#FFFFFF' ) < 4.5 && '#AABBCC' === $CLASS::hex( '#abc' ) && '' === $CLASS::hex( 'rgba(0,0,0,.5)' ), 'L10: el contraste se mide como WCAG' );

	/* ---------------- L11: la regla para el modelo ---------------- */
	$rule = (string) apply_filters( 'digitalisimo_ai_assistant_context', '' );
	check( false !== strpos( $rule, 'digitalisimo-ia/dynamic-list' ) && false !== strpos( $rule, 'SIEMPRE' ) && false !== strpos( $rule, 'Nunca copies a mano títulos, fotos ni enlaces' ) && false !== strpos( $rule, 'no se actualizan solas' ) && false !== strpos( $rule, 'lo más leído' ) && false !== strpos( $rule, 'blog, noticias o catálogo' ), 'L11: en un sitio que publica, el modelo recibe la regla: ' . $rule );
	check( mb_strlen( $rule ) <= 850 && false !== strpos( $rule, 'action convert' ) && false !== strpos( $rule, 'SÍ se puede' ), 'L11: corta (' . mb_strlen( $rule ) . ' caracteres, tope 850), dice que sí se puede y cómo cambiar lo hecho a mano: cuenta en cada petición' );
	check( "Otro plugin.\n" . $rule === (string) apply_filters( 'digitalisimo_ai_assistant_context', 'Otro plugin.' ) || false !== strpos( (string) apply_filters( 'digitalisimo_ai_assistant_context', 'Otro plugin.' ), "Otro plugin.\n" ), 'L11: se suma al contexto de otros plugins sin pisarlo' );
	$parts = Digitalisimo_AI_Assistant::system_parts();
	check( false !== strpos( $parts['variable'], 'digitalisimo-ia/dynamic-list' ) && false === strpos( $parts['fixed'], 'dynamic-list' ), 'L11: va en la parte variable de las instrucciones (no cambia el prefijo que se guarda en caché)' );
	$saved_posts = $GLOBALS['posts'];
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'post' === $post->post_type && ! in_array( $id, array_slice( $notas['f'], 0, 2 ), true ) ) {
			unset( $GLOBALS['posts'][ $id ] );
		}
	}
	check( '' === (string) apply_filters( 'digitalisimo_ai_assistant_context', '' ), 'L11: un sitio con dos entradas (sin blog ni catálogo) no la recibe' );
	$GLOBALS['posts'] = $saved_posts;

	/* ---------------- L12: la consulta acotada ---------------- */
	$fake_query = new class() {
		public $query_vars = array();
		public $found_posts = 0;
		public $post_count = 0;
		public function set( $k, $v ) { $this->query_vars[ $k ] = $v; }
	};
	$fake_widget = new class() {
		public $settings = array( 'posts_query_id' => 'digitalisimo_ia_lista', 'pagination_type' => '' );
		public function get_settings( $k = null ) { return $this->settings[ $k ] ?? null; }
	};
	$q = clone $fake_query;
	do_action( 'elementor/query/digitalisimo_ia_lista', $q, $fake_widget );
	check( true === ( $q->query_vars['no_found_rows'] ?? null ), 'L12: los listados de estas secciones no cuentan todas las entradas del sitio (no_found_rows)' );
	$q->post_count = 4;
	do_action( 'elementor/query/query_results', $q, $fake_widget );
	check( 4 === $q->found_posts, 'L12: y el listado se sigue pintando (lo que hay es lo que trajo la consulta)' );
	$paged           = clone $fake_widget;
	$paged->settings = array( 'posts_query_id' => 'digitalisimo_ia_lista', 'pagination_type' => 'numbers' );
	$q               = clone $fake_query;
	do_action( 'elementor/query/digitalisimo_ia_lista', $q, $paged );
	check( ! isset( $q->query_vars['no_found_rows'] ), 'L12: si alguien le pone paginación en el editor, la cuenta vuelve (la paginación la necesita)' );
	$other           = clone $fake_widget;
	$other->settings = array( 'posts_query_id' => 'otra', 'pagination_type' => '' );
	$q               = clone $fake_query;
	$q->post_count   = 4;
	$q->query_vars   = array( 'no_found_rows' => true );
	do_action( 'elementor/query/query_results', $q, $other );
	check( 0 === $q->found_posts, 'L12: los listados de otros no se tocan' );
	$GLOBALS['term_queries'] = array();
	$plan( array( 'term' => 'Fútbol' ) );
	$plan( array( 'term' => 'Futbool' ) );
	$numbers = array_map( function ( $a ) { return (int) ( $a['number'] ?? 0 ); }, $GLOBALS['term_queries'] );
	check( $numbers && min( $numbers ) >= 1 && max( $numbers ) <= 200, 'L12: las búsquedas de categorías van siempre con tope (nunca todas): ' . implode( ', ', $numbers ) );

	/* ---------------- L13: por el MCP y otro tipo de contenido ---------------- */
	l_reset( $portada, $tree );
	$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'add', 'page' => 'Inicio', 'term' => 'liguilla', 'count' => 2, 'layout' => 'list', 'order' => 'title' ) );
	check( ! is_wp_error( $r ) && ! empty( $r['change_id'] ) && ! isset( $r['confirm_code'] ) && 1 === count( l_ours( l_staged( $portada ) ) ), 'L13: por el MCP (sin chat) corre en una llamada, por el título de la página y una etiqueta: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['muestra'] ) );
	$s = l_listings( l_ours( l_staged( $portada ) )[0] )[0]['settings'];
	check( 'post_title' === $s['posts_orderby'] && 'asc' === $s['posts_order'] && array( (string) $tag_liga->term_taxonomy_id ) === $s['posts_include_term_ids'] && false !== strpos( $r['muestra'], 'por orden alfabético' ), 'L13: con el orden pedido' );
	for ( $i = 1; $i <= 3; $i++ ) {
		l_post( 'Bomba sumergible ' . chr( 64 + $i ), array( $bombas ), true, 'product' );
	}
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'productos', 'term' => 'bombas', 'count' => 3, 'show' => array( 'image', 'category' ) ) );
	$p    = $CLASS::plan( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'productos', 'term' => 'bombas', 'count' => 3, 'show' => array( 'image', 'category' ) ) );
	$s    = is_wp_error( $p ) ? array() : l_listings( $p['section'] )[0]['settings'];
	check( $card && false !== strpos( $card['text'], 'tres productos de «Bombas» (categoría de producto)' ) && 'product' === ( $s['posts_post_type'] ?? '' ) && array( (string) $bombas->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 'product_cat' === ( $s['cards_badge_taxonomy'] ?? '' ), 'L13: vale para otro tipo de contenido con su propia clasificación (dicho en llano: «productos», «bombas»): ' . ( $card['text'] ?? ( is_wp_error( $p ) ? $p->get_error_message() : '' ) ) );
	check( $rule === (string) apply_filters( 'digitalisimo_ai_assistant_context', '' ), 'L13: y la regla del modelo es la misma en cualquier sitio (no nombra categorías ni giros)' );
	check( ! preg_match( '/f[uú]tbol|b[eé]isbol|deport/i', $rule . $desc ), 'L13: ni la regla ni la descripción nombran un giro o una categoría concretos' );

	/* ---------------- L14: lo que encontró la revisión adversarial ---------------- */
	l_reset( $portada, $tree );
	// (a) El editor, al guardar, quita los ajustes que valen lo de fábrica del widget: deshacer sigue pudiendo.
	$ra  = $mcp( array( 'action' => 'add', 'count' => 6, 'layout' => 'list', 'show' => array( 'image' ) ) );
	$st  = l_staged( $portada );
	$at  = count( $st ) - 1;
	$wid = 1;
	$before_strip = $st[ $at ]['elements'][ $wid ]['settings'];
	check( ! is_wp_error( $ra ) && 'classic' === $before_strip['_skin'] && 6 === $before_strip['classic_posts_per_page'] && 'post' === $before_strip['posts_post_type'], 'L14: una lista de seis entradas del sitio usa justo los valores de fábrica del widget (piel clásica, entradas, seis, por fecha)' );
	foreach ( array( '_skin', 'posts_post_type', 'posts_orderby', 'posts_order', 'classic_posts_per_page', 'pagination_type', 'classic_show_title' ) as $default ) {
		unset( $st[ $at ]['elements'][ $wid ]['settings'][ $default ] );
	}
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][1] ]['_elementor_data'] = json_encode( $st );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( 6 == ( $opt['listados'][0]['count'] ?? 0 ) && 'post' === ( $opt['listados'][0]['type'] ?? '' ), 'L14: tras ese guardado options sigue diciendo lo que muestra (seis entradas)' );
	$ua  = $mcp( array( 'action' => 'undo', 'change_id' => $ra['change_id'] ) );
	check( ! is_wp_error( $ua ) && l_staged( $portada ) === $tree, 'L14: y deshacer la quita aunque el editor haya quitado los ajustes de fábrica: ' . ( is_wp_error( $ua ) ? $ua->get_error_message() : 'ok' ) );
	$rb  = $mcp( array( 'action' => 'add', 'count' => 6, 'layout' => 'list' ) );
	$st  = l_staged( $portada );
	$st[ count( $st ) - 1 ]['elements'][1]['settings']['posts_order'] = 'asc';
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][1] ]['_elementor_data'] = json_encode( $st );
	$ub  = $mcp( array( 'action' => 'undo', 'change_id' => $rb['change_id'] ) );
	check( is_wp_error( $ub ) && false !== strpos( $ub->get_error_message(), 'Alguien cambió esa sección después' ), 'L14: si alguien le cambió el orden a mano, no se deshace (no se pierde ese ajuste)' );
	// (b) «No repetir»: lo que ya muestran los listados de arriba no cuenta como «lo que sale hoy».
	l_reset( $portada, $tree );
	$top = $mcp( array( 'action' => 'add', 'position' => 'start', 'count' => 4, 'title' => 'Lo más reciente' ) );
	check( ! is_wp_error( $top ) && array( 'Nota de americano A', 'Nota local A', 'Nota de béisbol C', 'Nota de béisbol B' ) === $top['ahora_salen'], 'L14: arriba, lo más reciente del sitio: ' . t_json( is_wp_error( $top ) ? $top->get_error_message() : $top['ahora_salen'] ) );
	$empty = $mcp( array( 'action' => 'add', 'term' => 'Local', 'taxonomy' => 'category', 'no_repeat' => true ) );
	check( is_wp_error( $empty ) && false !== strpos( $empty->get_error_message(), 'Con no_repeat esta sección quedaría vacía' ) && false !== strpos( $empty->get_error_message(), '«Local»' ) && 1 === count( l_ours( l_staged( $portada ) ) ), 'L14: con no_repeat, una categoría cuyas entradas ya salen todas arriba no deja una sección vacía: ' . ( is_wp_error( $empty ) ? $empty->get_error_message() : 'la creó' ) );
	$some = $mcp( array( 'action' => 'add', 'term' => 'Béisbol', 'no_repeat' => true, 'count' => 3 ) );
	check( ! is_wp_error( $some ) && array( 'Nota de béisbol A' ) === $some['ahora_salen'] && false !== strpos( $some['nota'], 'Hoy sólo hay 1 de las 3' ), 'L14: y lo que dice que sale hoy es lo que de verdad queda sin repetir: ' . t_json( is_wp_error( $some ) ? $some->get_error_message() : $some['ahora_salen'] ) );
	$plain = $mcp( array( 'action' => 'add', 'term' => 'Local', 'taxonomy' => 'category', 'position' => 'start', 'no_repeat' => true ) );
	check( ! is_wp_error( $plain ) && array( 'Nota local A' ) === $plain['ahora_salen'], 'L14: la misma categoría, puesta arriba de todo, sí tiene qué mostrar' );
	// (c) Dos categorías con el mismo nombre (cada una dentro de otra): se dicen con su categoría madre y se eligen.
	$dep  = l_term( 'category', 'Deportes' );
	$pol  = l_term( 'category', 'Política' );
	$op1  = l_term( 'category', 'Opinión', 'opinion' );
	$op2  = l_term( 'category', 'Opinión', 'opinion-politica' );
	$op1->parent = $dep->term_id;
	$op2->parent = $pol->term_id;
	l_post( 'Columna deportiva', array( $op1 ) );
	l_post( 'Columna política', array( $op2 ) );
	$amb = $plan( array( 'term' => 'Opinión' ) );
	check( is_wp_error( $amb ) && false !== strpos( $amb->get_error_message(), 'dentro de «Deportes» [term: opinion]' ) && false !== strpos( $amb->get_error_message(), 'dentro de «Política» [term: opinion-politica]' ), 'L14: dos categorías con el mismo nombre se dicen con su categoría madre y su nombre interno: ' . ( is_wp_error( $amb ) ? $amb->get_error_message() : 'eligió una' ) );
	$one = $plan( array( 'term' => 'opinion-politica' ) );
	check( ! is_wp_error( $one ) && (int) $op2->term_taxonomy_id === $one['spec']['term'] && array( 'Columna política' ) === array_map( 'get_the_title', $one['ids'] ), 'L14: y con ese nombre interno se elige la que es' );

	/* ---------------- L15: de tarjetas hechas a mano a listados ---------------- */
	function get_the_terms( $id, $tax ) { $out = array(); foreach ( $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array() as $t ) $out[] = $GLOBALS['terms'][ $t ]; return $out ?: false; }
	$slug = function ( $id ) { $GLOBALS['posts'][ $id ]->post_name = 'n' . $id; return 'https://sitio.test/n' . $id . '/'; };
	$w    = function ( $id, $type, array $settings ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ); };
	$box  = function ( $id, array $kids, array $settings = array(), $type = 'container' ) { return array( 'id' => $id, 'elType' => $type, 'settings' => $settings, 'elements' => $kids ); };
	$card_of = function ( $id, $title, $url, $text = '', $type = 'container' ) use ( $w, $box ) {
		$kids = array( $w( $id . 'i', 'image', array( 'image' => array( 'url' => 'https://sitio.test/f.jpg', 'id' => 5 ), 'link' => array( 'url' => $url ) ) ), $w( $id . 't', 'heading', array( 'title' => $title, 'link' => array( 'url' => $url ) ) ) );
		if ( '' !== $text ) $kids[] = $w( $id . 'p', 'text-editor', array( 'editor' => '<p>' . $text . '</p>' ) );
		return $box( $id, $kids, array( 'width' => array( 'unit' => '%', 'size' => 25 ) ), $type );
	};
	$row_dir = array( 'flex_direction' => 'row' );
	$long    = 'Un resumen escrito a mano de lo que pasó, con más de sesenta caracteres para que cuente.';
	$f       = array_map( $slug, $notas['f'] );
	$b       = array_map( $slug, $notas['b'] );
	$manual  = array(
		// Título y rejilla en la misma sección, con un botón que no es de las tarjetas.
		$box( 's1', array( $w( 's1h', 'heading', array( 'title' => 'Fútbol' ) ), $box( 's1g', array( $card_of( 'a1', 'Vieja uno', $f[0] ), $card_of( 'a2', 'Vieja dos', $f[1] ), $card_of( 'a3', 'Vieja tres', $f[2] ), $card_of( 'a4', 'Vieja cuatro', $f[3] ) ), $row_dir ), $w( 's1b', 'button', array( 'text' => 'Ver todas', 'link' => array( 'url' => 'https://sitio.test/futbol/' ) ) ) ) ),
		// Servicios: tarjetas que no son publicaciones. No se toca.
		$box( 's2', array( $w( 's2h', 'heading', array( 'title' => 'Servicios' ) ), $box( 's2g', array( $card_of( 'c1', 'Imprenta', 'https://otro.test/a' ), $card_of( 'c2', 'Diseño', 'https://otro.test/b' ) ), $row_dir ) ) ),
		// El título no es el nombre de la categoría: se sabe por los enlaces. Una grande y dos chicas.
		$box( 's3', array( $w( 's3h', 'heading', array( 'title' => 'Lo que pasa en el diamante' ) ), $box( 's3g', array( $card_of( 'd1', 'Grande', $b[0], $long ), $box( 's3c', array( $card_of( 'd2', 'Chica', $b[1] ), $card_of( 'd3', 'Otra chica', $b[2] ) ) ) ), $row_dir ) ) ),
		// Atómica (V4), con las tarjetas sueltas junto al título y un separador en medio.
		array( 'id' => 's4', 'elType' => 'e-flexbox', 'settings' => array(), 'elements' => array(
			$w( 's4h', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Últimas noticias' ) ) ),
			$box( 'e1', array( $w( 'e1i', 'e-image', array() ), $w( 'e1t', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Atómica uno' ), 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => $f[4] ) ) ) ) ) ), array(), 'e-div-block' ),
			$w( 'esp', 'spacer', array() ),
			$box( 'e2', array( $w( 'e2i', 'e-image', array() ), $w( 'e2t', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Atómica dos' ), 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => $b[0] ) ) ) ) ) ), array(), 'e-div-block' ),
			$w( 's4p', 'e-paragraph', array( 'paragraph' => array( '$$type' => 'string', 'value' => 'Pie de la sección' ) ) ),
		) ),
		// Una sección suelta con foto y título: no es una tarjeta.
		$box( 's5', array( $w( 's5i', 'image', array( 'image' => array( 'url' => 'https://sitio.test/b.jpg' ) ) ), $w( 's5h', 'heading', array( 'title' => 'Anúnciate aquí' ) ) ) ),
	);
	l_reset( $portada, $manual );
	$seen = Digitalisimo_AI_Fixed_Cards::find( $manual );
	check( array( 'Fútbol', 'Servicios', 'Lo que pasa en el diamante', 'Últimas noticias' ) === array_column( $seen, 'title' ) && array( 4, 2, 3, 2 ) === array_column( $seen, 'cards' ) && array( 'grid', 'grid', 'featured', 'grid' ) === array_column( $seen, 'layout' ), 'L15: reconoce las secciones de tarjetas, cuántas llevan y su diseño: ' . t_json( $seen ) );
	check( array( 's1g' ) === $seen[0]['parts'] && array( 'e1', 'esp', 'e2' ) === $seen[3]['parts'], 'L15: lo que cambia son sólo las tarjetas, nunca el título, el botón ni el pie: ' . t_json( array_column( $seen, 'parts' ) ) );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( 4 === count( $opt['tarjetas_fijas'] ?? array() ) && false !== strpos( $opt['nota'], 'action convert' ), 'L15: options las lista y dice que se pueden cambiar' );
	$ev   = t_ask( $NAME, array( 'action' => 'convert', 'post_id' => $portada ), 'que las secciones se ajusten de manera automática a las últimas subidas' );
	$card = t_card( $ev );
	$text = (string) ( $card['text'] ?? '' );
	check( $card && 'write' === $card['kind'] && true === $card['undo'] && t_plain( $text ), 'L15: un solo pedido, UNA tarjeta, en llano: ' . ( $text ?: l_said() ) );
	check( false !== strpos( $text, 'en tres secciones' ) && false !== strpos( $text, '«Fútbol» (cuatro tarjetas fijas por cuatro entradas de «Fútbol» (categoría)' ) && false !== strpos( $text, '«Lo que pasa en el diamante» (tres tarjetas fijas por tres entradas de «Béisbol» (categoría), lo más reciente, una grande y las demás chicas al lado' ) && false !== strpos( $text, '«Últimas noticias» (dos tarjetas fijas por dos entradas de todo el sitio' ) && false !== strpos( $text, 'No toco «Servicios»' ) && false !== strpos( $text, 'Tu sitio no cambia todavía' ), 'L15: dice qué secciones cambian, por qué lista cada una y cuál no toca' );
	check( l_live( $portada ) === $manual && empty( $GLOBALS['autosaves'][ $portada ] ), 'L15: nada se escribe antes del «sí»' );
	t_yes( $ev );
	$sent = t_sent()['datos'] ?? array();
	$st   = l_staged( $portada );
	check( l_live( $portada ) === $manual && 3 === count( $sent['secciones'] ?? array() ) && 'guardada_sin_publicar' === $sent['estado'] && 'Servicios' === ( $sent['sin_cambiar'][0]['titulo'] ?? '' ), 'L15: tras el «sí» queda sin publicar y el modelo sabe qué cambió y qué no: ' . l_said() );
	$s1 = $st[0]['elements'];
	check( 5 === count( $st ) && $s1[0] === $manual[0]['elements'][0] && $s1[2] === $manual[0]['elements'][2] && false !== strpos( $s1[1]['settings']['css_classes'] ?? '', 'digi-lista-viva--dentro' ) && null === l_heading( $s1[1] ) && array( (string) $futbol->term_taxonomy_id ) === l_listings( $s1[1] )[0]['settings']['posts_include_term_ids'] && 4 === l_per( l_listings( $s1[1] )[0] ), 'L15: la lista queda en el lugar de las tarjetas, entre el título y el botón de siempre, sin otro título' );
	check( $st[1] === $manual[1] && $st[4] === $manual[4] && 2 === count( l_listings( $st[2] ) ), 'L15: lo que no es de publicaciones queda igual; la destacada sigue siendo una grande y las demás chicas' );
	check( array( 's4h', 's4p' ) === array( $st[3]['elements'][0]['id'], $st[3]['elements'][2]['id'] ) && 3 === count( $st[3]['elements'] ) && 100 === $st[3]['elements'][1]['settings']['width']['size'], 'L15: dentro de una sección atómica también, a todo el ancho' );
	check( ! preg_match( '/Vieja|Atómica uno/u', json_encode( $st, JSON_UNESCAPED_UNICODE ) ), 'L15: no queda ninguna tarjeta copiada a mano de esas secciones' );
	// Un listado puesto dentro de una sección se ajusta en su lugar y se deshace.
	$rr = $mcp( array( 'action' => 'add', 'replace' => $sent['secciones'][0]['section_id'], 'term' => 'Fútbol', 'count' => 6 ) );
	$in = is_wp_error( $rr ) ? array() : l_staged( $portada )[0]['elements'];
	check( ! is_wp_error( $rr ) && $rr['section_id'] === $in[1]['id'] && null === l_heading( $in[1] ) && 6 === l_per( l_listings( $in[1] )[0] ) && '4' === l_cols( l_listings( $in[1] )[0] ) && 'classic' === l_listings( $in[1] )[0]['settings']['_skin'], 'L15: «ahora que sean seis» lo cambia ahí mismo, sin duplicar el título y con las mismas columnas y el mismo estilo: ' . ( is_wp_error( $rr ) ? $rr->get_error_message() : '' ) );
	$un = $mcp( array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
	check( is_wp_error( $un ), 'L15: con una lista cambiada después, deshacer la conversión no pisa ese cambio' );
	$mcp( array( 'action' => 'undo', 'change_id' => $rr['change_id'] ) );
	$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ), 'regresa las tarjetas de antes' );
	check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'las tarjetas de antes en «Fútbol», «Lo que pasa en el diamante» y «Últimas noticias»' ), 'L15: deshacer también es una sola tarjeta: ' . t_json( t_card( $ev ) ?: l_said() ) );
	t_yes( $ev );
	check( l_staged( $portada ) === $manual, 'L15: y deja todas las secciones exactamente como estaban' );
	// Sólo una sección, y con su categoría dicha.
	$one = $mcp( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'servicios', 'term' => 'Local', 'taxonomy' => 'category', 'layout' => 'list' ) ) ) );
	check( ! is_wp_error( $one ) && 1 === count( $one['secciones'] ) && l_staged( $portada )[0] === $manual[0], 'L15: si se nombra una, sólo cambia ésa, con la categoría que se le diga: ' . ( is_wp_error( $one ) ? $one->get_error_message() : '' ) );
	l_reset( $portada, $manual );
	foreach ( array( array( 'section' => 'Economía' ), array( 'section' => 'Servicios' ), array( 'section' => 'Fútbol', 'term' => 'Ajedrez' ), array( 'section' => 'Fútbol', 'term' => 'Futbool' ) ) as $badone ) {
		$e = $mcp( array( 'action' => 'convert', 'sections' => array( $badone ) ) );
		check( is_wp_error( $e ) && empty( $GLOBALS['autosaves'][ $portada ] ), 'L15: no cambia nada si ' . t_json( $badone ) . ': ' . ( is_wp_error( $e ) ? $e->get_error_message() : 'pasó' ) );
	}
	// Un título genérico que es el nombre de una categoría es esa categoría, no todo el sitio.
	$nov = l_term( 'category', 'Noticias' );
	l_post( 'Una noticia', array( $nov ) );
	$gen = $manual;
	$gen[3]['elements'][0]['settings']['title']['value'] = 'Noticias';
	l_reset( $portada, $gen );
	$card = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( false !== strpos( $card['text'] ?? '', '«Noticias» (dos tarjetas fijas por dos entradas de «Noticias» (categoría)' ), 'L15: «Noticias» es esa categoría si el sitio la tiene: ' . ( $card['text'] ?? '' ) );
	$nr = $CLASS::plan( array( 'action' => 'convert', 'post_id' => $portada, 'no_repeat' => true, 'sections' => array( array( 'section' => 'Fútbol' ), array( 'section' => 'Lo que pasa en el diamante', 'term' => 'Fútbol' ) ) ) );
	check( ! is_wp_error( $nr ) && 4 === count( $nr['convert'][0]['ids'] ) && 3 === count( $nr['convert'][1]['ids'] ) && ! array_intersect( $nr['convert'][0]['ids'], $nr['convert'][1]['ids'] ), 'L15: con no_repeat, las secciones convertidas juntas tampoco se repiten entre sí' );
	// Secciones y columnas clásicas: título en una sección, tarjetas en columnas de la siguiente.
	$old = array(
		$box( 'v1', array( $box( 'v1c', array( $w( 'v1h', 'heading', array( 'title' => 'Béisbol' ) ) ), array( '_column_size' => 100 ), 'column' ) ), array(), 'section' ),
		$box( 'v2', array( $card_of( 'v2a', 'Col uno', $b[0], '', 'column' ), $card_of( 'v2b', 'Col dos', $b[1], '', 'column' ) ), array(), 'section' ),
		$box( 'v3', array( $box( 'v3a', array( $w( 'v3h', 'heading', array( 'title' => 'Fútbol' ) ), $box( 'v3i', array( $card_of( 'v3x', 'In uno', $f[0], '', 'column' ), $card_of( 'v3y', 'In dos', $f[1], '', 'column' ) ), array(), 'section' ) ), array( '_column_size' => 66 ), 'column' ), $box( 'v3b', array( $w( 'v3t', 'text-editor', array( 'editor' => 'Publicidad' ) ) ), array( '_column_size' => 33 ), 'column' ) ), array(), 'section' ),
	);
	l_reset( $portada, $old );
	$r  = $mcp( array( 'action' => 'convert' ) );
	$st = is_wp_error( $r ) ? array() : l_staged( $portada );
	check( ! is_wp_error( $r ) && 2 === count( $r['secciones'] ) && $st[0] === $old[0] && 'section' === $st[2]['elements'][0]['elements'][1]['elType'] && 'column' === $st[2]['elements'][0]['elements'][1]['elements'][0]['elType'] && $st[2]['elements'][1] === $old[2]['elements'][1], 'L15: con secciones y columnas clásicas también, sin poner contenedores dentro de columnas: ' . ( is_wp_error( $r ) ? $r->get_error_message() : '' ) );
	$u  = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $old, 'L15: y se deshace igual' );
	l_reset( $portada, $tree );
	$e = $mcp( array( 'action' => 'convert' ) );
	check( is_wp_error( $e ) && false !== strpos( $e->get_error_message(), 'action add' ), 'L15: sin tarjetas hechas a mano lo dice y manda a add' );

	/* ---------------- L17: convertir conserva el acomodo de la sección ---------------- */
	function wp_get_attachment_metadata( $id ) { return $GLOBALS['att'][ (int) $id ] ?? false; }
	$GLOBALS['att'][5]      = array( 'width' => 800, 'height' => 800 );
	$GLOBALS['block_theme'] = '645px'; // Una página angosta (tema de bloques): con add irían de dos en dos.
	$mini = function ( $id, $title, $url, array $more = array() ) use ( $w, $box ) {
		return $box( $id, array( $w( $id . 'i', 'image', array( 'image' => array( 'url' => 'https://sitio.test/f.jpg', 'id' => 5 ), 'link' => array( 'url' => $url ) ) ), $w( $id . 't', 'heading', array( 'title' => $title, 'link' => array( 'url' => $url ), 'typography_typography' => 'custom', 'typography_font_size' => array( 'unit' => 'px', 'size' => 15 ) ) ) ), array_merge( array( 'width' => array( 'unit' => '%', 'size' => 25 ) ), $more ) );
	};
	$many = array();
	for ( $i = 0; $i < 14; $i++ ) {
		$many[] = $mini( 'm' . $i, 'Mucha ' . chr( 65 + $i ), $f[ $i % 7 ] );
	}
	$frame = array( 'background_background' => 'classic', 'background_color' => '#FFFFFF', 'border_border' => 'solid', 'width' => array( 'unit' => '%', 'size' => 33 ) );
	$atom  = function ( $id, $title ) use ( $w, $box, $b ) {
		return $box( $id, array( $w( $id . 'i', 'e-image', array() ), $w( $id . 't', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => $title ), 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => $b[0] ) ) ) ) ) ), array(), 'e-div-block' );
	};
	$row3  = array( 'id' => 'k4g', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => array( 'x' => array( 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array( 'flex-direction' => array( '$$type' => 'string', 'value' => 'row' ) ) ) ) ) ), 'elements' => array( $atom( 'q1', 'At uno' ), $atom( 'q2', 'At dos' ), $atom( 'q3', 'At tres' ) ) );
	$keep  = array(
		$box( 'k1', array( $w( 'k1h', 'heading', array( 'title' => 'Fútbol' ) ), $box( 'k1g', array( $mini( 'n1', 'Mini uno', $f[0] ), $mini( 'n2', 'Mini dos', $f[1] ), $mini( 'n3', 'Mini tres', $f[2] ), $mini( 'n4', 'Mini cuatro', $f[3] ) ), $row_dir ) ) ),
		$box( 'k2', array( $w( 'k2h', 'heading', array( 'title' => 'Béisbol' ) ), $box( 'k2g', array( $mini( 'o1', 'Marco uno', $b[0], $frame ), $mini( 'o2', 'Marco dos', $b[1], $frame ), $mini( 'o3', 'Marco tres', $b[2], $frame ) ), $row_dir ) ) ),
		$box( 'k3', array( $w( 'k3h', 'heading', array( 'title' => 'Últimas noticias' ) ), $box( 'k3g', $many, array( 'flex_direction' => 'row', 'flex_wrap' => 'wrap' ) ) ) ),
		array( 'id' => 'k4', 'elType' => 'e-flexbox', 'settings' => array(), 'elements' => array( $w( 'k4h', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Liguilla' ) ) ), $row3 ) ),
	);
	l_reset( $portada, $keep );
	$seen = Digitalisimo_AI_Fixed_Cards::find( $keep );
	check( array( 4, 3, 4, 3 ) === array_column( $seen, 'columns' ) && array( 4, 3, 14, 3 ) === array_column( $seen, 'cards' ), 'L17: reconoce cuántas tarjetas van por fila en cada sección (también si envuelven, y en una atómica): ' . t_json( array_column( $seen, 'columns' ) ) );
	$kp  = $CLASS::plan( array( 'action' => 'convert', 'post_id' => $portada ) );
	$ks  = is_wp_error( $kp ) ? array() : array_map( function ( $item ) { return l_listings( $item['section'] )[0]; }, $kp['convert'] );
	check( 4 === count( $ks ) && array( '4', '3', '4', '3' ) === array_map( 'l_cols', $ks ), 'L17: el listado conserva las tarjetas por fila del original aunque la página sea angosta (con add irían de dos en dos): ' . ( is_wp_error( $kp ) ? $kp->get_error_message() : t_json( array_map( 'l_cols', $ks ) ) ) );
	check( array( '1', '1', '1', '1' ) === array_map( function ( $l ) { return l_cols( $l, '_mobile' ); }, $ks ), 'L17: en celular sigue yendo una por fila' );
	check( 'classic' === $ks[0]['settings']['_skin'] && 'cards' === $ks[1]['settings']['_skin'], 'L17: sin marco si las tarjetas no lo tenían; con marco si lo tenían' );
	check( 15 === $ks[0]['settings']['classic_title_typography_font_size']['size'] && 1.0 === (float) $ks[0]['settings']['classic_item_ratio']['size'], 'L17: con el tamaño del título y la proporción de la foto del original: ' . t_json( array( $ks[0]['settings']['classic_title_typography_font_size'] ?? null, $ks[0]['settings']['classic_item_ratio'] ?? null ) ) );
	check( 12 === l_per( $ks[2] ) && 4 === l_per( $ks[0] ), 'L17: nunca más del máximo por lista' );
	$kc  = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( $kc && t_plain( $kc['text'] ) && false !== strpos( $kc['text'], '«Últimas noticias» tenía más tarjetas que el máximo de una lista (doce)' ) && 1 === substr_count( $kc['text'], 'tenía más tarjetas' ), 'L17: si el original tenía más tarjetas que el máximo, la tarjeta de confirmación lo dice: ' . ( $kc['text'] ?? '' ) );
	unset( $GLOBALS['block_theme'] );
	l_reset( $portada, $tree );

	/* ---------------- L16: quien busca un widget de entradas encuentra la herramienta ---------------- */
	$fail = function ( $code ) { return apply_filters( 'wp_register_ability_args', array( 'execute_callback' => function () use ( $code ) { return '' === $code ? array( 'ok' => 1 ) : new WP_Error( $code, 'Unknown widget type.', array( 'status' => 404 ) ); } ), 'elementor/get-widget-schema' )['execute_callback']; };
	foreach ( array( 'posts', 'loop-grid', 'archive-posts', 'digitalisimo-posts', 'loop-carousel', 'recent-posts' ) as $type ) {
		$e = $fail( 'elementor_not_found' )( array( 'widget_type' => $type ) );
		check( is_wp_error( $e ) && false !== strpos( $e->get_error_message(), 'digitalisimo-ia/dynamic-list' ) && false !== strpos( $e->get_error_message(), 'SÍ se puede' ) && mb_strlen( $e->get_error_message() ) <= 400, 'L16: el esquema de «' . $type . '» manda a la herramienta (y cabe entero en lo que ve el modelo)' );
	}
	check( 'Unknown widget type.' === $fail( 'elementor_not_found' )( array( 'widget_type' => 'e-carrusel' ) )->get_error_message() && array( 'ok' => 1 ) === $fail( '' )( array( 'widget_type' => 'theme-post-title' ) ), 'L16: los demás errores y lo que sale bien quedan igual' );

	echo "OK: $checks comprobaciones\n";
}
