<?php
/**
 * IA Tools · la sección que se actualiza sola (`digitalisimo-ia/dynamic-list`). Una página armada copiando a mano
 * títulos y fotos de publicaciones caduca con cada publicación nueva; faltaba una herramienta que pusiera un listado que
 * se llena solo. Sin WordPress, con el constructor y el modelo simulados (en el Playground,
 * tests/playground/ia-dynamic-list.sh, con los reales):
 *   L1  se ofrece al modelo y al MCP del sitio (y al de Elements), no destructiva, con una descripción corta (420
 *       caracteres o menos: cuenta en cada petición; el detalle lo da `options` en `como_usar`); edita sin tarjeta un
 *       borrador de la conversación, como build-composition;
 *   L2  options sólo lee: tipos de contenido con cuántos hay, sus clasificaciones con los nombres más usados, los
 *       diseños, que no hay «lo más leído» y, con la página, sus secciones;
 *   L3  «las 4 últimas de Repostería con foto» en una página publicada: tarjeta en llano; nada antes del «sí»; después la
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
 *   L14 (primera revisión adversarial): deshacer tras un guardado real del editor (que quita los ajustes que valen lo de
 *       fábrica) y no tras un cambio a mano del orden; «no repetir» nunca deja una sección vacía y dice lo que de
 *       verdad sale; dos categorías con el mismo nombre se pueden elegir.
 *   L15 convertir: de una página publicada con varias secciones de tarjetas hechas a mano, un pedido, UNA tarjeta y un
 *       deshacer que deja la página byte por byte; clásicas y atómicas, con el título, los botones y las secciones que
 *       no son de publicaciones intactos (y dichas, con su motivo).
 *   L16 pedir el esquema de `posts`, `loop-grid`… dice con qué se hace, no «tipo desconocido»; el bucle atómico y una
 *       página que no existe conservan su propio error.
 *   L17 convertir conserva el acomodo: las mismas tarjetas por fila que el original aunque la página sea angosta, con
 *       marco sólo si lo tenían, con el tamaño de su título y la proporción de su foto; en celular, una por fila; más
 *       de doce se dice en la tarjeta.
 *   L18 (segunda revisión, «no publicar»): convert sólo quita lo que entiende. Una pieza que no es de una tarjeta
 *       (formulario, video, código corto, mapa, componente…), un cartel con botón, tarjetas que llevan a páginas, con
 *       dos títulos o distintas entre sí dejan la sección intacta y nombrada; la categoría sale de las publicaciones
 *       enlazadas y nunca es la de por omisión; lo que se confirma es lo que mostró la tarjeta (huella del plan); los
 *       productos no se cambian solos y, pidiéndolo, la tarjeta dice que no llevan precio ni botón, sin los ocultos
 *       del catálogo; el listado conserva ancla, fondo y pantallas del contenedor que sustituye; más de doce
 *       secciones y los ids repetidos se dicen; deshacer avisa de los retoques que se pierden; «una sección».
 *   L19 (tercera revisión, «no publicar»): lista blanca. No se cruza la frontera de un widget con hijos (pestañas,
 *       acordeón, carrusel); una tarjeta con algo que el listado no repite (código corto, incrustado, formulario,
 *       texto propio, enlace a otro lado, botón que llama, escribe o abre una ventana, separador con texto, ajustes
 *       propios) deja la sección intacta y nombrada; `add` con `replace` sólo cambia el listado (lo agregado y el
 *       título cambiado a mano se quedan) y sin tarjeta sólo si la sección está como la dejó la herramienta; el nombre
 *       pedido se compara primero con todas las secciones; se conservan las condiciones de quién ve la sección; el
 *       candado del documento reconoce `page` y `change_id`, y antes de escribir se vuelve a leer; deshacer deja el
 *       árbol idéntico (también con separadores) y no pisa un filtro por fecha o autor ni la paginación; ningún 4xx
 *       sale después de escribir; las piezas de plantilla no se toman por listados; un proceso que murió no atora
 *       «deshaz lo último»; las notas elegidas a mano no se cambian solas; color, peso y relleno del título.
 *   L20 (revisión sobre 5e110539, «no publicar»): un texto corto sólo es «la fecha» si es nada más que la fecha de la
 *       publicación enlazada (publicada o modificada, en los formatos habituales): «Inscríbete antes del 12 de
 *       octubre» es texto de la persona; un `<a href=…>` sin comillas es un enlace; interacciones y CSS propio de un
 *       elemento atómico dejan la sección; `_title` no cuenta. Una clave mal nombrada (en la raíz o en `sections`), un
 *       `sections` que no es lista de objetos y `section`/`term`/`title`/`after` en la raíz de `convert` son un error
 *       4xx que dice lo que vale, sin tarjeta ni por MCP; `position`, `show`, `layout`, `count` y `order` que no
 *       existen también, y se aceptan como se suelen decir en español. `replace` sólo cambia lo que se pide (hereda
 *       categoría, orden, qué muestra, cuántas y título), nunca quita un elemento (con más de un listado: `crowded`)
 *       y sólo toca el título que puso la herramienta (su marca); si ya no se sabe cuál es, no toca ninguno y lo dice.
 *       Criterio único de `replace` (revisión de 0fbca19a): es un cambio de AJUSTES del listado que ya está, donde
 *       esté (también dentro de unas pestañas); nunca rearma el árbol (de un listado a «destacada» o al revés:
 *       error). Sólo se escriben las claves pedidas: una segunda categoría, el autor, las fechas, la paginación o el
 *       desplazamiento que le pusieron siguen, y la tarjeta dice qué se sustituye. `undo` comprueba sus claves; lo
 *       que acompaña a `{"section": "*"}` se rechaza; la fecha vale con un adorno habitual («Publicado el…», su
 *       categoría al lado) y la numérica sólo en el orden del sitio.
 *       55 comprobaciones de L20 fallan con el código de 5e110539, y otras 44 con el de 0fbca19a.
 * L21   La guardia de `replace` (revisión de 03e72d3f): de cada listado se calcula la diferencia real de ajustes,
 *       clave por clave, y sólo puede cambiar lo que toca a lo que de verdad cambia o a una consecuencia que la
 *       tarjeta nombra; un parámetro que repite lo que hay no cambia nada (todos repetidos: `same`, árbol idéntico).
 *       Con otro diseño, lo que la persona le puso pasa a la piel nueva (leer más, color, tamaño y peso del título, lo
 *       que muestra; al salir de unos titulares, lo del diseño nuevo) y lo que no tiene equivalente se nombra; un tipo
 *       o un no_repeat repetidos no borran exclusiones ni desplazamiento; la categoría pedida deja de estar excluida;
 *       la tarjeta dice el orden real; publicaciones elegidas a mano: error en llano. 13 comprobaciones fallan con el
 *       código de 03e72d3f, y ahí la prueba se interrumpe al llegar a la guardia, que no existía.
 * L22   El traslado entre pieles (revisión de ed1c549c): el editor guarda también los ajustes de la piel que no está
 *       en uso; al cambiar de piel sólo cuenta la activa de antes (los restos ni se trasladan ni reviven), las
 *       etiquetas dinámicas siguen a su clave, las columnas por dispositivo son del acomodo en cualquier punto de
 *       quiebre, la piel real cuenta al pedir un diseño y la insignia conserva su taxonomía. Y la matriz del revisor:
 *       cuatro diseños × (piel limpia / con restos de otra piel / cambiada en el editor) × diez peticiones normales
 *       (120 combinaciones): la tarjeta coincide con los ajustes finales de la piel en uso y deshacer deja el árbol
 *       idéntico. 13 comprobaciones de L22 fallan con el código de ed1c549c.
 * L24   Sin HTML libre: con dos piezas de id repetido borraba el código ajeno y contestaba «ok»; se niega, también al
 *       deshacer, y un deshacer que no quedó no se marca como deshecho. Fallan con 86c2f99d.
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
		public function save( $data ) { $GLOBALS['meta'][ $this->id ]['_elementor_data'] = json_encode( isset( $GLOBALS['wash_save'] ) ? call_user_func( $GLOBALS['wash_save'], $data['elements'] ) : $data['elements'] ); $GLOBALS['saves'][] = $this->id; return true; }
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
			$crash  = (string) ( $GLOBALS['crash_save'] ?? '' ); // Otro complemento revienta: antes de escribir, después o con algo de más.
			if ( 'antes' === $crash ) throw new \RuntimeException( 'otro complemento falló' );
			$main   = $document->get_main_id();
			$target = new \Elementor\Fake_Doc( $main, $main );
			if ( $preserve_live_status && in_array( $GLOBALS['posts'][ $main ]->post_status, array( 'publish', 'private' ), true ) ) {
				$user = get_current_user_id();
				if ( empty( $GLOBALS['autosaves'][ $main ][ $user ] ) ) {
					$GLOBALS['autosaves'][ $main ][ $user ] = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $main, 'post_title' => 'Autoguardado' ) );
				}
				$target = new \Elementor\Fake_Doc( $GLOBALS['autosaves'][ $main ][ $user ], $main );
			}
			$target->save( array( 'elements' => 'medias' === $crash ? array_merge( $elements, array( array( 'id' => 'raro001', 'elType' => 'container', 'settings' => array(), 'elements' => array() ) ) ) : $elements ) );
			if ( '' !== $crash ) throw new \RuntimeException( 'otro complemento falló' );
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
	$reposteria   = l_term( 'category', 'Repostería' );
	$bolleria  = l_term( 'category', 'Bollería' );
	$singluten  = l_term( 'category', 'Repostería sin gluten' );
	$vacia    = l_term( 'category', 'Catering' );
	$tempo    = l_term( 'category', 'Temporada' );
	$tag_tempo  = l_term( 'post_tag', 'Temporada' );
	$tag_horno = l_term( 'post_tag', 'Horneado' );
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
		$notas['f'][] = l_post( 'Nota de repostería ' . chr( 64 + $i ), array( $reposteria ) );
	}
	for ( $i = 1; $i <= 3; $i++ ) {
		$notas['b'][] = l_post( 'Nota de bollería ' . chr( 64 + $i ), array( $bolleria, $tag_horno ), 1 !== $i );
	}
	$notas['l'][] = l_post( 'Nota de temporada A', array( $tempo, $tag_tempo ) );
	$notas['a'][] = l_post( 'Nota sin gluten A', array( $singluten ) );
	l_post( 'Borrador de catering', array( $vacia ), true, 'post', 'draft' );

	/* La portada publicada: una sección clásica, una atómica y un pie de sección. */
	$portada = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_author' => 1 ) );
	$GLOBALS['meta'][ $portada ]['_elementor_edit_mode'] = 'builder';
	$tree = array(
		array( 'id' => 'aaa0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'aaa0002', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Bienvenidos a la panadería' ), 'elements' => array() ) ) ),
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
	check( $ab && false === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && mb_strlen( $desc ) <= 420, 'L1: no destructiva, con una descripción corta (' . mb_strlen( $desc ) . ' caracteres, tope 420: cuenta en cada petición al modelo)' );
	$how  = implode( ' ', $CLASS::HOW_TO );
	check( false !== strpos( $desc, 'position: start o end; convert: sections [{section: título}]; sin ella, todas' ) && strlen( (string) json_encode( $desc ) ) + strlen( (string) json_encode( $CLASS::RULE ) ) <= 860, 'L1: la descripción lleva lo mínimo que el historial recorta de options (position y la forma de sections), y con la regla no pasa de 860 caracteres como viaja en la petición: ' . ( strlen( (string) json_encode( $desc ) ) + strlen( (string) json_encode( $CLASS::RULE ) ) ) );
	check( false !== strpos( $desc, 'nunca copies títulos ni fotos a mano' ) && false !== strpos( $desc, 'Llama primero options' ) && false !== strpos( $desc, 'sin_cambiar' ), 'L1: la descripción dice cuándo usarla, que no se copia a mano y que options explica el resto: ' . $desc );
	check( false !== strpos( $how, 'no se actualizan solas' ) && false !== strpos( $how, 'lo más leído' ) && false !== strpos( $how, 'no inventes otro' ) && false !== strpos( $how, 'sin publicar' ) && false !== strpos( $how, 'position (start o end)' ) && false !== strpos( $how, 'taxonomy' ) && false !== strpos( $how, 'order' ), 'L1: y options explica cada acción: lo elegido uno por uno no se actualiza, no hay «lo más leído», y los parámetros que no van en el esquema' );
	check( ! isset( $CLASS::definition()['input_schema']['properties']['plan_seal'] ) && empty( $CLASS::definition()['input_schema']['additionalProperties'] ), 'L1: la huella de la tarjeta (plan_seal) la pone el servidor: no se le enseña al modelo' );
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
	check( array( 'category', 'post_tag' ) === array_keys( $clas ) && 'Repostería' === ( $clas['category']['mas_usadas'][0]['nombre'] ?? '' ) && 7 === ( $clas['category']['mas_usadas'][0]['publicadas'] ?? 0 ) && ! in_array( 'Catering', array_column( $clas['category']['mas_usadas'], 'nombre' ), true ), 'L2: sus clasificaciones visibles con los nombres más usados primero, sin las vacías ni las ocultas: ' . t_json( $clas ) );
	check( array( 'grid', 'featured', 'list', 'headlines' ) === array_column( $data['disenos'] ?? array(), 'layout' ) && false !== strpos( (string) ( $data['nota'] ?? '' ), 'lo más leído' ) && ! in_array( 'views', $data['ordenes'] ?? array( 'views' ), true ), 'L2: los cuatro diseños y la nota de que no hay «lo más leído»' );
	check( array( 'Bienvenidos a la panadería', 'Noticias de hoy', 'Suscríbete al boletín' ) === ( $data['secciones'] ?? null ) && array() === ( $data['listados'] ?? null ), 'L2: con la página, sus secciones por su texto visible (clásicas y atómicas): ' . t_json( $data['secciones'] ?? null ) );
	check( strlen( t_json( $data ) ) < 6000, 'L2: options cabe de sobra en lo que el Asistente le pasa al modelo (' . strlen( t_json( $data ) ) . ' bytes)' );

	/* ---------------- L3: las 4 últimas de Repostería con foto ---------------- */
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería', 'count' => 4, 'layout' => 'grid', 'show' => array( 'image', 'date' ) );
	$ev   = t_ask( $NAME, $in, 'pon en la portada las 4 últimas de Repostería con foto' );
	$card = t_card( $ev );
	check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'L3: va a la tarjeta, sin casilla, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
	$text = (string) ( $card['text'] ?? '' );
	check( t_plain( $text ) && false !== strpos( $text, '«Inicio»' ) && false !== strpos( $text, 'se actualiza sola' ) && false !== strpos( $text, 'cuatro entradas de «Repostería» (categoría)' ) && false !== strpos( $text, 'con foto y fecha' ) && false !== strpos( $text, 'al final' ), 'L3: la tarjeta lo dice en llano (qué, de dónde, cuántas, dónde), sin números ni nombres internos: ' . $text );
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
	check( 'container' === $sec['elType'] && 1 === count( $lst ) && 'Repostería' === ( l_heading( $sec )['settings']['title'] ?? '' ) && preg_match( '/^[0-9a-f]{7}$/', $sec['id'] ), 'L3: un contenedor con el título «Repostería» y un listado de Elements' );
	check( 'cards' === ( $s['_skin'] ?? '' ) && 'post' === ( $s['posts_post_type'] ?? '' ) && array( 'terms' ) === ( $s['posts_include'] ?? null ) && array( (string) $reposteria->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 4 === ( $s['cards_posts_per_page'] ?? 0 ), 'L3: el listado pide las 4 de esa categoría: ' . t_json( array_intersect_key( $s, array_flip( array( '_skin', 'posts_post_type', 'posts_include', 'posts_include_term_ids', 'cards_posts_per_page' ) ) ) ) );
	check( 'post_date' === $s['posts_orderby'] && 'desc' === $s['posts_order'] && '' === $s['pagination_type'] && 'digitalisimo_ia_lista' === $s['posts_query_id'] && 'yes' === $s['posts_ignore_sticky_posts'], 'L3: lo más reciente primero, sin paginar y con su identificador de consulta (la consulta acotada)' );
	check( '4' === $s['cards_columns'] && '2' === $s['cards_columns_tablet'] && '1' === $s['cards_columns_mobile'] && 'top' === $s['cards_thumbnail'] && array( 'date' ) === $s['cards_meta_data'] && '' === $s['cards_show_excerpt'] && '' === $s['cards_show_badge'], 'L3: cuatro columnas en escritorio, dos en tableta y una en celular; foto y fecha, sin resumen ni distintivo' );
	check( 'ok' === ( t_sent()['estado'] ?? '' ) && ! empty( $sent['change_id'] ) && $sec['id'] === ( $sent['section_id'] ?? '' ) && 'guardada_sin_publicar' === ( $sent['estado'] ?? '' ) && false !== strpos( (string) ( $sent['nota'] ?? '' ), 'publish-document' ), 'L3: la respuesta trae change_id, section_id y dice que falta publicar: ' . l_said() );
	check( false !== strpos( (string) ( $sent['preview_url'] ?? '' ), 'preview=true' ) && false !== strpos( (string) $sent['preview_url'], 'preview_nonce=' ) && false !== strpos( (string) ( $sent['vista_previa'] ?? '' ), 'preview_url' ) && false !== strpos( (string) ( $sent['edit_url'] ?? '' ), 'action=elementor' ), 'L3: con la vista previa de WordPress entera (sin su nonce enseñaría lo publicado) y el enlace para editar: ' . t_json( array( $sent['preview_url'] ?? '', $sent['edit_url'] ?? '' ) ) );
	check( array( 'Nota de repostería G', 'Nota de repostería F', 'Nota de repostería E', 'Nota de repostería D' ) === ( $sent['ahora_salen'] ?? null ), 'L3: y lo que sale hoy, comprobado (las 4 más nuevas de Repostería): ' . t_json( $sent['ahora_salen'] ?? null ) );
	$change_l3 = (string) $sent['change_id'];

	/* ---------------- L4: categoría mal escrita, vacía o tipo sin nada ---------------- */
	l_reset( $portada, $tree );
	$GLOBALS['saves'] = array();
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Reposterria', 'count' => 4 ), 'las 4 últimas de Reposterria' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && empty( $GLOBALS['saves'] ), 'L4: una categoría mal escrita no crea tarjeta ni sección' );
	check( false !== strpos( $msg, 'No encontré' ) && false !== strpos( $msg, 'Parecidas: «Repostería» (categoría, 7)' ) && false !== strpos( $msg, 'Las más usadas: «Repostería» (categoría, 7), «Bollería» (categoría, 3)' ) && false !== strpos( $msg, 'no elijas otra' ), 'L4: dice que no existe y sugiere las parecidas, sin elegir por la persona: ' . $msg );
	check( false !== strpos( $msg, 'No se aplicó nada' ) && 'error' === ( t_sent()['estado'] ?? '' ), 'L4: y el modelo recibe que no se aplicó nada: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Catering' ), 'lo último de Catering' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( $msg, '«Catering» existe pero no tiene entradas que mostrar' ) && false !== strpos( $msg, '«Repostería» (7)' ), 'L4: una categoría sin nada publicado (sólo un borrador) no deja una sección vacía y dice cuáles sí tienen: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'type' => 'product' ), 'los productos más nuevos' );
	$msg = l_said();
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( $msg, 'no hay productos que mostrar' ), 'L4: un tipo de contenido sin nada publicado tampoco: ' . $msg );
	$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'type' => 'recetas' ), 'las recetas' );
	check( l_refused( $ev, $portada, $tree ) && false !== strpos( l_said(), '«Entradas»' ), 'L4: un tipo de contenido que no existe dice cuáles hay: ' . l_said() );

	/* ---------------- L5: sin acentos; el mismo nombre en dos clasificaciones ---------------- */
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'reposteria', 'count' => 3 ), 'lo ultimo de reposteria' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], 'tres entradas de «Repostería» (categoría)' ), 'L5: «reposteria» sin acento ni mayúscula es «Repostería», y la tarjeta dice el nombre real: ' . t_json( $card ?: l_said() ) );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Temporada' ), 'lo último de Temporada' );
	$msg  = l_said();
	check( ! t_card( $ev ) && false !== strpos( $msg, 'Hay dos que coinciden con «Temporada»' ) && false !== strpos( $msg, '(categoría, 1)' ) && false !== strpos( $msg, '(etiqueta, 1)' ), 'L5: un nombre que es categoría y etiqueta se pregunta: ' . $msg );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Temporada', 'taxonomy' => 'etiqueta' ), 'la etiqueta Temporada' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], 'de «Temporada» (etiqueta)' ), 'L5: con la clasificación dicha en llano se resuelve: ' . t_json( $card ?: l_said() ) );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'gluten' ), 'lo de sin gluten' );
	$card = t_card( $ev );
	check( $card && false !== strpos( $card['text'], '«Repostería sin gluten»' ), 'L5: una parte del nombre que sólo coincide con una se entiende y la tarjeta la nombra entera: ' . t_json( $card ?: l_said() ) );
	check( l_live( $portada ) === $tree && empty( $GLOBALS['autosaves'][ $portada ] ), 'L5: ninguna de esas tarjetas sin confirmar escribió nada' );

	/* ---------------- L6: los diseños ---------------- */
	$plan = function ( array $more ) use ( $CLASS, $portada ) { return $CLASS::plan( array_merge( array( 'action' => 'add', 'post_id' => $portada ), $more ) ); };
	$p    = $plan( array( 'layout' => 'featured', 'count' => 4, 'term' => 'Repostería' ) );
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
	$p    = $plan( array( 'layout' => 'grid', 'count' => 3, 'show' => array( 'image', 'category', 'excerpt' ), 'term' => 'Bollería' ) );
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
	$r1  = $mcp( array( 'action' => 'add', 'position' => 'start', 'term' => 'Bollería', 'count' => 3, 'title' => '' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r1 ) && $r1['section_id'] === $st[0]['id'] && null === l_heading( $st[0] ) && array_slice( $st, 1 ) === $tree, 'L7: position start la pone al principio; title "" no pone título: ' . ( is_wp_error( $r1 ) ? $r1->get_error_message() : t_json( array_column( $st, 'id' ) ) ) );
	check( 1 === ( $r1['sin_foto'] ?? 0 ) && false !== strpos( $r1['nota'], '1 de las 3 que salen ahora no tiene imagen destacada y sale sin foto' ), 'L7: avisa que una de las que salen hoy no tiene imagen destacada: ' . $r1['nota'] );
	$r2  = $mcp( array( 'action' => 'add', 'after' => 'noticias de hoy', 'term' => 'Repostería', 'count' => 2, 'layout' => 'headlines' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r2 ) && array( $r1['section_id'], 'aaa0001', 'bbb0001', $r2['section_id'], 'ccc0001' ) === array_column( $st, 'id' ), 'L7: after la pone tras la sección que tiene ese texto (aquí, una atómica): ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : t_json( array_column( $st, 'id' ) ) ) );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'after' => 'Bienvenidos' ) );
	check( $card && false !== strpos( $card['text'], 'después de «Bienvenidos a la panadería»' ), 'L7: y la tarjeta dice después de cuál: ' . ( $card['text'] ?? '' ) );
	$bad = $mcp( array( 'action' => 'add', 'after' => 'Pedidos' ) );
	check( is_wp_error( $bad ) && false !== strpos( $bad->get_error_message(), 'No encontré una sección con el texto «Pedidos»' ) && false !== strpos( $bad->get_error_message(), '«Bienvenidos a la panadería»' ), 'L7: un texto que no está en la página dice con qué empiezan sus secciones: ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : 'pasó' ) );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( 2 === count( $opt['listados'] ) && array( 'section_id' => $r2['section_id'], 'titulo' => 'Repostería', 'type' => 'post', 'term' => 'Repostería', 'count' => '2', 'layout' => 'headlines' ) == $opt['listados'][1], 'L7: options lista las secciones que ya puso la herramienta, con lo que muestran: ' . t_json( $opt['listados'] ) );
	$r3  = $mcp( array( 'action' => 'add', 'replace' => $r2['section_id'], 'term' => 'Repostería', 'count' => 6, 'layout' => 'grid' ) );
	$st  = l_staged( $portada );
	check( ! is_wp_error( $r3 ) && 5 === count( $st ) && $r3['section_id'] === $st[3]['id'] && 6 === l_listings( $st[3] )[0]['settings']['cards_posts_per_page'] && 2 === count( l_ours( $st ) ), 'L7: replace cambia la sección en su lugar (seis en tarjetas donde había dos titulares), sin dejar la anterior' );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r3['section_id'], 'count' => 3 ) );
	check( $card && 0 === strpos( $card['text'], 'Voy a cambiar en la página «Inicio» la sección que se actualiza sola «Repostería»: ahora mostrará tres entradas' ), 'L7: su tarjeta dice que cambia esa sección: ' . ( $card['text'] ?? '' ) );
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
	check( false !== strpos( $rule, 'digitalisimo-ia/dynamic-list' ) && false !== strpos( $rule, 'SIEMPRE' ) && false !== strpos( $rule, 'No copies a mano títulos, fotos ni enlaces' ) && false !== strpos( $rule, 'no se actualizan' ) && false !== strpos( $rule, 'lo más leído' ) && false !== strpos( $rule, 'Este sitio publica contenido' ), 'L11: en un sitio que publica, el modelo recibe la regla: ' . $rule );
	check( mb_strlen( $rule ) <= 380 && false !== strpos( $rule, 'action convert' ) && false !== strpos( $rule, 'SÍ se puede' ), 'L11: corta (' . mb_strlen( $rule ) . ' caracteres, tope 380), dice que sí se puede y cómo cambiar lo hecho a mano: cuenta en cada petición' );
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
	$plan( array( 'term' => 'Repostería' ) );
	$plan( array( 'term' => 'Reposterria' ) );
	$numbers = array_map( function ( $a ) { return (int) ( $a['number'] ?? 0 ); }, $GLOBALS['term_queries'] );
	check( $numbers && min( $numbers ) >= 1 && max( $numbers ) <= 200, 'L12: las búsquedas de categorías van siempre con tope (nunca todas): ' . implode( ', ', $numbers ) );

	/* ---------------- L13: por el MCP y otro tipo de contenido ---------------- */
	l_reset( $portada, $tree );
	$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'add', 'page' => 'Inicio', 'term' => 'horneado', 'count' => 2, 'layout' => 'list', 'order' => 'title' ) );
	check( ! is_wp_error( $r ) && ! empty( $r['change_id'] ) && ! isset( $r['confirm_code'] ) && 1 === count( l_ours( l_staged( $portada ) ) ), 'L13: por el MCP (sin chat) corre en una llamada, por el título de la página y una etiqueta: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['muestra'] ) );
	$s = l_listings( l_ours( l_staged( $portada ) )[0] )[0]['settings'];
	check( 'post_title' === $s['posts_orderby'] && 'asc' === $s['posts_order'] && array( (string) $tag_horno->term_taxonomy_id ) === $s['posts_include_term_ids'] && false !== strpos( $r['muestra'], 'por orden alfabético' ), 'L13: con el orden pedido' );
	for ( $i = 1; $i <= 3; $i++ ) {
		l_post( 'Bomba sumergible ' . chr( 64 + $i ), array( $bombas ), true, 'product' );
	}
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'productos', 'term' => 'bombas', 'count' => 3, 'show' => array( 'image', 'category' ) ) );
	$p    = $CLASS::plan( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'productos', 'term' => 'bombas', 'count' => 3, 'show' => array( 'image', 'category' ) ) );
	$s    = is_wp_error( $p ) ? array() : l_listings( $p['section'] )[0]['settings'];
	check( $card && false !== strpos( $card['text'], 'tres productos de «Bombas» (categoría de producto)' ) && 'product' === ( $s['posts_post_type'] ?? '' ) && array( (string) $bombas->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 'product_cat' === ( $s['cards_badge_taxonomy'] ?? '' ), 'L13: vale para otro tipo de contenido con su propia clasificación (dicho en llano: «productos», «bombas»): ' . ( $card['text'] ?? ( is_wp_error( $p ) ? $p->get_error_message() : '' ) ) );
	check( $rule === (string) apply_filters( 'digitalisimo_ai_assistant_context', '' ), 'L13: y la regla del modelo es la misma en cualquier sitio (no nombra categorías ni giros)' );
	check( ! array_filter( $GLOBALS['terms'], function ( $t ) use ( $rule, $desc ) { return false !== mb_stripos( $rule . $desc, (string) $t->name ); } ), 'L13: ni la regla ni la descripción nombran un giro o una categoría concretos' );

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
	check( ! is_wp_error( $top ) && array( 'Nota sin gluten A', 'Nota de temporada A', 'Nota de bollería C', 'Nota de bollería B' ) === $top['ahora_salen'], 'L14: arriba, lo más reciente del sitio: ' . t_json( is_wp_error( $top ) ? $top->get_error_message() : $top['ahora_salen'] ) );
	$empty = $mcp( array( 'action' => 'add', 'term' => 'Temporada', 'taxonomy' => 'category', 'no_repeat' => true ) );
	check( is_wp_error( $empty ) && false !== strpos( $empty->get_error_message(), 'Con no_repeat esta sección quedaría vacía' ) && false !== strpos( $empty->get_error_message(), '«Temporada»' ) && 1 === count( l_ours( l_staged( $portada ) ) ), 'L14: con no_repeat, una categoría cuyas entradas ya salen todas arriba no deja una sección vacía: ' . ( is_wp_error( $empty ) ? $empty->get_error_message() : 'la creó' ) );
	$some = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'no_repeat' => true, 'count' => 3 ) );
	check( ! is_wp_error( $some ) && array( 'Nota de bollería A' ) === $some['ahora_salen'] && false !== strpos( $some['nota'], 'Hoy sólo hay 1 de las 3' ), 'L14: y lo que dice que sale hoy es lo que de verdad queda sin repetir: ' . t_json( is_wp_error( $some ) ? $some->get_error_message() : $some['ahora_salen'] ) );
	$plain = $mcp( array( 'action' => 'add', 'term' => 'Temporada', 'taxonomy' => 'category', 'position' => 'start', 'no_repeat' => true ) );
	check( ! is_wp_error( $plain ) && array( 'Nota de temporada A' ) === $plain['ahora_salen'], 'L14: la misma categoría, puesta arriba de todo, sí tiene qué mostrar' );
	// (c) Dos categorías con el mismo nombre (cada una dentro de otra): se dicen con su categoría madre y se eligen.
	$dep  = l_term( 'category', 'Cocina' );
	$pol  = l_term( 'category', 'Negocio' );
	$op1  = l_term( 'category', 'Opinión', 'opinion' );
	$op2  = l_term( 'category', 'Opinión', 'opinion-negocio' );
	$op1->parent = $dep->term_id;
	$op2->parent = $pol->term_id;
	l_post( 'Columna de cocina', array( $op1 ) );
	l_post( 'Columna de negocio', array( $op2 ) );
	$amb = $plan( array( 'term' => 'Opinión' ) );
	check( is_wp_error( $amb ) && false !== strpos( $amb->get_error_message(), 'dentro de «Cocina» [term: opinion]' ) && false !== strpos( $amb->get_error_message(), 'dentro de «Negocio» [term: opinion-negocio]' ), 'L14: dos categorías con el mismo nombre se dicen con su categoría madre y su nombre interno: ' . ( is_wp_error( $amb ) ? $amb->get_error_message() : 'eligió una' ) );
	$one = $plan( array( 'term' => 'opinion-negocio' ) );
	check( ! is_wp_error( $one ) && (int) $op2->term_taxonomy_id === $one['spec']['term'] && array( 'Columna de negocio' ) === array_map( 'get_the_title', $one['ids'] ), 'L14: y con ese nombre interno se elige la que es' );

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
	$styles  = function ( array $props ) { return array( 'x' => array( 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array_map( function ( $v ) { return array( '$$type' => 'string', 'value' => $v ); }, $props ) ) ) ) ); };
	$a_link  = function ( $url ) { return array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => $url ) ) ); };
	$long    = 'Un resumen escrito a mano de lo que pasó, con más de sesenta caracteres para que cuente.';
	$f       = array_map( $slug, $notas['f'] );
	$b       = array_map( $slug, $notas['b'] );
	$find    = function ( array $page, &$rej = array() ) use ( $CLASS ) { return Digitalisimo_AI_Fixed_Cards::find( $page, array( $CLASS, 'resolve' ), $rej ); };
	$manual  = array(
		// Título y rejilla en la misma sección, con un botón que no es de las tarjetas.
		$box( 's1', array( $w( 's1h', 'heading', array( 'title' => 'Repostería' ) ), $box( 's1g', array( $card_of( 'a1', 'Vieja uno', $f[0] ), $card_of( 'a2', 'Vieja dos', $f[1] ), $card_of( 'a3', 'Vieja tres', $f[2] ), $card_of( 'a4', 'Vieja cuatro', $f[3] ) ), $row_dir ), $w( 's1b', 'button', array( 'text' => 'Ver todas', 'link' => array( 'url' => 'https://sitio.test/reposteria/' ) ) ) ) ),
		// Servicios: tarjetas que no llevan a publicaciones del sitio. No se toca.
		$box( 's2', array( $w( 's2h', 'heading', array( 'title' => 'Servicios' ) ), $box( 's2g', array( $card_of( 'c1', 'Imprenta', 'https://otro.test/a' ), $card_of( 'c2', 'Diseño', 'https://otro.test/b' ) ), $row_dir ) ) ),
		// El título no es el nombre de la categoría: se sabe por los enlaces. Una grande y dos chicas.
		$box( 's3', array( $w( 's3h', 'heading', array( 'title' => 'Lo que sale del horno' ) ), $box( 's3g', array( $card_of( 'd1', 'Grande', $b[0], $long ), $box( 's3c', array( $card_of( 'd2', 'Chica', $b[1] ), $card_of( 'd3', 'Otra chica', $b[2] ) ) ) ), $row_dir ) ) ),
		// Atómica (V4), con las tarjetas sueltas bajo el título (una debajo de otra) y un separador en medio.
		array( 'id' => 's4', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => $styles( array( 'flex-direction' => 'column' ) ), 'elements' => array(
			$w( 's4h', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Últimas noticias' ) ) ),
			$box( 'e1', array( $w( 'e1i', 'e-image', array() ), $w( 'e1t', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Atómica uno' ), 'link' => $a_link( $f[4] ) ) ) ), array(), 'e-div-block' ),
			$w( 'esp', 'spacer', array() ),
			$box( 'e2', array( $w( 'e2i', 'e-image', array() ), $w( 'e2t', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Atómica dos' ), 'link' => $a_link( $b[0] ) ) ) ), array(), 'e-div-block' ),
			$w( 's4p', 'e-paragraph', array( 'paragraph' => array( '$$type' => 'string', 'value' => 'Pie de la sección' ) ) ),
		) ),
		// Una sección suelta con foto y título: no es una tarjeta.
		$box( 's5', array( $w( 's5i', 'image', array( 'image' => array( 'url' => 'https://sitio.test/b.jpg' ) ) ), $w( 's5h', 'heading', array( 'title' => 'Anúnciate aquí' ) ) ) ),
	);
	l_reset( $portada, $manual );
	$rej  = array();
	$seen = $find( $manual, $rej );
	check( array( 'Repostería', 'Lo que sale del horno', 'Últimas noticias' ) === array_column( $seen, 'title' ) && array( 4, 3, 2 ) === array_column( $seen, 'cards' ) && array( 'grid', 'featured', 'grid' ) === array_column( $seen, 'layout' ) && array( 'post' ) === array_values( array_unique( array_column( $seen, 'type' ) ) ), 'L15: reconoce las secciones de tarjetas de publicaciones, cuántas llevan y su diseño: ' . t_json( $seen ) );
	check( array( 's1g' ) === $seen[0]['parts'] && array( 'e1', 'esp', 'e2' ) === $seen[2]['parts'] && $notas['f'][0] === $seen[0]['posts'][0], 'L15: lo que cambia son sólo las tarjetas, nunca el título, el botón ni el pie: ' . t_json( array_column( $seen, 'parts' ) ) );
	check( array( 'Servicios' ) === array_column( $rej, 'title' ) && false !== strpos( $rej[0]['why'], 'no enlazan a publicaciones del sitio' ), 'L15: tarjetas que llevan a otro sitio no son de publicaciones: la sección se deja y se dice por qué: ' . t_json( $rej ) );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( 3 === count( $opt['tarjetas_fijas'] ?? array() ) && 'Servicios' === ( $opt['no_convertibles'][0]['titulo'] ?? '' ) && false !== strpos( $opt['nota'], 'action convert' ), 'L15: options lista las que se pueden cambiar y las que no, con su motivo' );
	$ev   = t_ask( $NAME, array( 'action' => 'convert', 'post_id' => $portada, 'sections' => array( array( 'section' => '*' ) ) ), 'que esas secciones se llenen solas con lo nuevo' );
	$card = t_card( $ev );
	$text = (string) ( $card['text'] ?? '' );
	check( $card && 'write' === $card['kind'] && true === $card['undo'] && t_plain( $text ), 'L15: un solo pedido, UNA tarjeta, en llano: ' . ( $text ?: l_said() ) );
	check( false !== strpos( $text, 'en tres secciones' ) && false !== strpos( $text, '«Repostería» (cuatro tarjetas fijas por cuatro entradas de «Repostería» (categoría)' ) && false !== strpos( $text, '«Lo que sale del horno» (tres tarjetas fijas por tres entradas de «Bollería» (categoría), lo más reciente, una grande y las demás chicas al lado' ) && false !== strpos( $text, '«Últimas noticias» (dos tarjetas fijas por dos entradas de todo el sitio' ) && false !== strpos( $text, 'No toco «Servicios» (sus tarjetas no enlazan a publicaciones del sitio' ) && false !== strpos( $text, 'Tu sitio no cambia todavía' ), 'L15: dice qué secciones cambian, por qué lista cada una, y cuál no toca y por qué: ' . $text );
	check( false !== strpos( $text, 'serán los de cada publicación, no los escritos a mano' ), 'L15: y que los títulos y las fotos pasan a ser los de cada publicación' );
	check( l_live( $portada ) === $manual && empty( $GLOBALS['autosaves'][ $portada ] ), 'L15: nada se escribe antes del «sí»' );
	t_yes( $ev );
	$sent = t_sent()['datos'] ?? array();
	$st   = l_staged( $portada );
	check( l_live( $portada ) === $manual && 3 === count( $sent['secciones'] ?? array() ) && 'guardada_sin_publicar' === $sent['estado'] && 'Servicios' === ( $sent['sin_cambiar'][0]['titulo'] ?? '' ) && '' !== ( $sent['sin_cambiar'][0]['motivo'] ?? '' ), 'L15: tras el «sí» queda sin publicar y el modelo sabe qué cambió, qué no y por qué: ' . l_said() );
	$s1 = $st[0]['elements'];
	check( 5 === count( $st ) && $s1[0] === $manual[0]['elements'][0] && $s1[2] === $manual[0]['elements'][2] && false !== strpos( $s1[1]['settings']['css_classes'] ?? '', 'digi-lista-viva--dentro' ) && null === l_heading( $s1[1] ) && array( (string) $reposteria->term_taxonomy_id ) === l_listings( $s1[1] )[0]['settings']['posts_include_term_ids'] && 4 === l_per( l_listings( $s1[1] )[0] ), 'L15: la lista queda en el lugar de las tarjetas, entre el título y el botón de siempre, sin otro título' );
	check( $st[1] === $manual[1] && $st[4] === $manual[4] && 2 === count( l_listings( $st[2] ) ), 'L15: lo que no es de publicaciones queda igual; la destacada sigue siendo una grande y las demás chicas' );
	check( array( 's4h', 's4p' ) === array( $st[3]['elements'][0]['id'], $st[3]['elements'][2]['id'] ) && 3 === count( $st[3]['elements'] ) && 100 === $st[3]['elements'][1]['settings']['width']['size'], 'L15: dentro de una sección atómica también, a todo el ancho' );
	check( ! preg_match( '/Vieja|Atómica uno/u', json_encode( $st, JSON_UNESCAPED_UNICODE ) ), 'L15: no queda ninguna tarjeta copiada a mano de esas secciones' );
	// Un listado puesto dentro de una sección se ajusta en su lugar y se deshace.
	$rr = $mcp( array( 'action' => 'add', 'replace' => $sent['secciones'][0]['section_id'], 'term' => 'Repostería', 'count' => 6 ) );
	$in = is_wp_error( $rr ) ? array() : l_staged( $portada )[0]['elements'];
	check( ! is_wp_error( $rr ) && $rr['section_id'] === $in[1]['id'] && null === l_heading( $in[1] ) && 6 === l_per( l_listings( $in[1] )[0] ) && '4' === l_cols( l_listings( $in[1] )[0] ) && 'classic' === l_listings( $in[1] )[0]['settings']['_skin'], 'L15: «ahora que sean seis» lo cambia ahí mismo, sin duplicar el título y con las mismas columnas y el mismo estilo: ' . ( is_wp_error( $rr ) ? $rr->get_error_message() : '' ) );
	$un = $mcp( array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
	check( is_wp_error( $un ), 'L15: con una lista cambiada después, deshacer la conversión no pisa ese cambio' );
	$mcp( array( 'action' => 'undo', 'change_id' => $rr['change_id'] ) );
	$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ), 'regresa las tarjetas de antes' );
	check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'las tarjetas de antes en «Repostería», «Lo que sale del horno» y «Últimas noticias»' ) && false === strpos( t_card( $ev )['text'], 'retoc' ), 'L15: deshacer también es una sola tarjeta: ' . t_json( t_card( $ev ) ?: l_said() ) );
	t_yes( $ev );
	check( l_staged( $portada ) === $manual, 'L15: y deja todas las secciones exactamente como estaban' );
	// Sólo una sección, y con su categoría dicha.
	$one = $mcp( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'horno', 'term' => 'Temporada', 'taxonomy' => 'category', 'layout' => 'list' ) ) ) );
	check( ! is_wp_error( $one ) && 1 === count( $one['secciones'] ) && ! isset( $one['sin_cambiar'] ) && l_staged( $portada )[0] === $manual[0] && array( (string) $tempo->term_taxonomy_id ) === l_listings( l_staged( $portada )[2] )[0]['settings']['posts_include_term_ids'], 'L15: si se nombra una, sólo cambia ésa, con la categoría que se le diga: ' . ( is_wp_error( $one ) ? $one->get_error_message() : '' ) );
	l_reset( $portada, $manual );
	foreach ( array( array( 'section' => 'Pedidos' ), array( 'section' => 'Servicios' ), array( 'section' => 'Servicios', 'term' => 'Temporada' ), array( 'section' => 'Repostería', 'term' => 'Catering' ), array( 'section' => 'Repostería', 'term' => 'Reposterria' ) ) as $badone ) {
		$e = $mcp( array( 'action' => 'convert', 'sections' => array( $badone ) ) );
		check( is_wp_error( $e ) && empty( $GLOBALS['autosaves'][ $portada ] ), 'L15: no cambia nada si ' . t_json( $badone ) . ': ' . ( is_wp_error( $e ) ? $e->get_error_message() : 'pasó' ) );
	}
	// Un título genérico que es el nombre de una categoría es esa categoría sólo si sus tarjetas son de ella.
	$nov = l_term( 'category', 'Noticias' );
	$n1  = $slug( l_post( 'Una noticia', array( $nov ) ) );
	$n2  = $slug( l_post( 'Otra noticia', array( $nov ) ) );
	$gen = $manual;
	$gen[3]['elements'][0]['settings']['title']['value'] = 'Noticias';
	l_reset( $portada, $gen );
	$card = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( false !== strpos( $card['text'] ?? '', '«Noticias» (dos tarjetas fijas por dos entradas de todo el sitio' ), 'L15: «Noticias» con tarjetas de otras categorías es lo último de todo el sitio: ' . ( $card['text'] ?? '' ) );
	$gen[3]['elements'][1]['elements'][1]['settings']['link'] = $a_link( $n1 );
	$gen[3]['elements'][3]['elements'][1]['settings']['link'] = $a_link( $n2 );
	l_reset( $portada, $gen );
	$card = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( false !== strpos( $card['text'] ?? '', '«Noticias» (dos tarjetas fijas por dos entradas de «Noticias» (categoría)' ), 'L15: y con tarjetas de la categoría «Noticias» es esa categoría: ' . ( $card['text'] ?? '' ) );
	$nr = $CLASS::plan( array( 'action' => 'convert', 'post_id' => $portada, 'no_repeat' => true, 'sections' => array( array( 'section' => 'Repostería' ), array( 'section' => 'Lo que sale del horno', 'term' => 'Repostería' ) ) ) );
	check( ! is_wp_error( $nr ) && 4 === count( $nr['convert'][0]['ids'] ) && 3 === count( $nr['convert'][1]['ids'] ) && ! array_intersect( $nr['convert'][0]['ids'], $nr['convert'][1]['ids'] ), 'L15: con no_repeat, las secciones convertidas juntas tampoco se repiten entre sí' );
	// Secciones y columnas clásicas: título en una sección, tarjetas en columnas de la siguiente.
	$old = array(
		$box( 'v1', array( $box( 'v1c', array( $w( 'v1h', 'heading', array( 'title' => 'Bollería' ) ) ), array( '_column_size' => 100 ), 'column' ) ), array(), 'section' ),
		$box( 'v2', array( $card_of( 'v2a', 'Col uno', $b[0], '', 'column' ), $card_of( 'v2b', 'Col dos', $b[1], '', 'column' ) ), array(), 'section' ),
		$box( 'v3', array( $box( 'v3a', array( $w( 'v3h', 'heading', array( 'title' => 'Repostería' ) ), $box( 'v3i', array( $card_of( 'v3x', 'In uno', $f[0], '', 'column' ), $card_of( 'v3y', 'In dos', $f[1], '', 'column' ) ), array(), 'section' ) ), array( '_column_size' => 66 ), 'column' ), $box( 'v3b', array( $w( 'v3t', 'text-editor', array( 'editor' => 'Publicidad' ) ) ), array( '_column_size' => 33 ), 'column' ) ), array(), 'section' ),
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
	$atom  = function ( $id, $title, $url ) use ( $w, $box, $a_link ) {
		return $box( $id, array( $w( $id . 'i', 'e-image', array() ), $w( $id . 't', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => $title ), 'link' => $a_link( $url ) ) ) ), array(), 'e-div-block' );
	};
	$row3  = array( 'id' => 'k4g', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => $styles( array( 'flex-direction' => 'row' ) ), 'elements' => array( $atom( 'q1', 'At uno', $b[0] ), $atom( 'q2', 'At dos', $b[1] ), $atom( 'q3', 'At tres', $b[2] ) ) );
	$keep  = array(
		$box( 'k1', array( $w( 'k1h', 'heading', array( 'title' => 'Repostería' ) ), $box( 'k1g', array( $mini( 'n1', 'Mini uno', $f[0] ), $mini( 'n2', 'Mini dos', $f[1] ), $mini( 'n3', 'Mini tres', $f[2] ), $mini( 'n4', 'Mini cuatro', $f[3] ) ), $row_dir ) ) ),
		$box( 'k2', array( $w( 'k2h', 'heading', array( 'title' => 'Bollería' ) ), $box( 'k2g', array( $mini( 'o1', 'Marco uno', $b[0], $frame ), $mini( 'o2', 'Marco dos', $b[1], $frame ), $mini( 'o3', 'Marco tres', $b[2], $frame ) ), $row_dir ) ) ),
		$box( 'k3', array( $w( 'k3h', 'heading', array( 'title' => 'Últimas noticias' ) ), $box( 'k3g', $many, array( 'flex_direction' => 'row', 'flex_wrap' => 'wrap' ) ) ) ),
		array( 'id' => 'k4', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => $styles( array( 'flex-direction' => 'column' ) ), 'elements' => array( $w( 'k4h', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Horneado' ) ) ), $row3 ) ),
	);
	l_reset( $portada, $keep );
	$seen = $find( $keep );
	check( array( 4, 3, 4, 3 ) === array_column( $seen, 'columns' ) && array( 4, 3, 14, 3 ) === array_column( $seen, 'cards' ), 'L17: reconoce cuántas tarjetas van por fila en cada sección (también si envuelven, y en una atómica): ' . t_json( array_column( $seen, 'columns' ) ) );
	$kp  = $CLASS::plan( array( 'action' => 'convert', 'post_id' => $portada ) );
	$ks  = is_wp_error( $kp ) ? array() : array_map( function ( $item ) { return l_listings( $item['section'] )[0]; }, $kp['convert'] );
	check( 4 === count( $ks ) && array( '4', '3', '4', '3' ) === array_map( 'l_cols', $ks ), 'L17: el listado conserva las tarjetas por fila del original aunque la página sea angosta (con add irían de dos en dos): ' . ( is_wp_error( $kp ) ? $kp->get_error_message() : t_json( array_map( 'l_cols', $ks ) ) ) );
	check( array( '1', '1', '1', '1' ) === array_map( function ( $l ) { return l_cols( $l, '_mobile' ); }, $ks ), 'L17: en celular sigue yendo una por fila' );
	check( 'classic' === $ks[0]['settings']['_skin'] && 'cards' === $ks[1]['settings']['_skin'], 'L17: sin marco si las tarjetas no lo tenían; con marco si lo tenían' );
	check( 15 === $ks[0]['settings']['classic_title_typography_font_size']['size'] && 1.0 === (float) $ks[0]['settings']['classic_item_ratio']['size'], 'L17: con el tamaño del título y la proporción de la foto del original: ' . t_json( array( $ks[0]['settings']['classic_title_typography_font_size'] ?? null, $ks[0]['settings']['classic_item_ratio'] ?? null ) ) );
	check( 12 === l_per( $ks[2] ) && 4 === l_per( $ks[0] ), 'L17: nunca más del máximo por lista' );
	$kc  = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( $kc && t_plain( $kc['text'] ) && false !== strpos( $kc['text'], '«Últimas noticias» tenía más tarjetas que el máximo de una lista (doce): mostrará doce, sin paginación' ) && 1 === substr_count( $kc['text'], 'tenía más tarjetas' ), 'L17: si el original tenía más tarjetas que el máximo, la tarjeta de confirmación lo dice: ' . ( $kc['text'] ?? '' ) );
	unset( $GLOBALS['block_theme'] );
	l_reset( $portada, $tree );

	/* ---------------- L16: quien busca un widget de entradas encuentra la herramienta ---------------- */
	$fail = function ( $code ) { return apply_filters( 'wp_register_ability_args', array( 'execute_callback' => function () use ( $code ) { return '' === $code ? array( 'ok' => 1 ) : new WP_Error( $code, 'Unknown widget type.', array( 'status' => 404 ) ); } ), 'elementor/get-widget-schema' )['execute_callback']; };
	foreach ( array( 'posts', 'loop-grid', 'archive-posts', 'digitalisimo-posts', 'loop-carousel', 'recent-posts' ) as $type ) {
		$e = $fail( 'elementor_not_found' )( array( 'widget_type' => $type ) );
		check( is_wp_error( $e ) && false !== strpos( $e->get_error_message(), 'digitalisimo-ia/dynamic-list' ) && false !== strpos( $e->get_error_message(), 'SÍ se puede' ) && mb_strlen( $e->get_error_message() ) <= 400, 'L16: el esquema de «' . $type . '» manda a la herramienta (y cabe entero en lo que ve el modelo)' );
	}
	check( 'Unknown widget type.' === $fail( 'elementor_not_found' )( array( 'widget_type' => 'e-carrusel' ) )->get_error_message() && array( 'ok' => 1 ) === $fail( '' )( array( 'widget_type' => 'theme-post-title' ) ), 'L16: los demás errores y lo que sale bien quedan igual' );
	$e = $CLASS::pointer( new WP_Error( 'elementor_unknown_type', 'Unknown.' ), array( 'xml_structure' => '<e-flexbox><posts/></e-flexbox>' ) );
	check( false !== strpos( $e->get_error_message(), 'digitalisimo-ia/dynamic-list' ), 'L16: también al armar una composición con un widget de entradas que no existe' );
	$e = $CLASS::pointer( new WP_Error( 'elementor_invalid_child_type', 'Ese elemento no va ahí.' ), array( 'xml_structure' => '<e-collection-loop><e-collection-loop-layout><e-heading/></e-collection-loop-layout></e-collection-loop>' ) );
	check( 'Ese elemento no va ahí.' === $e->get_error_message(), 'L16: el bucle atómico (e-collection-loop) sí existe en el constructor: su error queda como es: ' . $e->get_error_message() );
	$e = $CLASS::pointer( new WP_Error( 'elementor_not_found', 'Post not found.' ), array( 'post_id' => 99999, 'xml_structure' => '<e-flexbox><posts/></e-flexbox>' ) );
	check( 'Post not found.' === $e->get_error_message(), 'L16: una página que no existe sigue siendo «no encontrada», no un «usa esta herramienta»: ' . $e->get_error_message() );

	/* ---------------- L18: convert sólo quita lo que entiende, y lo dice antes ---------------- */
	$ids_of = function ( array $t ) use ( &$ids_of ) { $o = array(); foreach ( $t as $n ) { $o[] = $n['id']; $o = array_merge( $o, $ids_of( $n['elements'] ?? array() ) ); } return $o; };
	$grid3  = function ( $p, $urls = null ) use ( $card_of, $f ) { $urls = $urls ?? $f; return array( $card_of( $p . '1', 'Uno', $urls[0] ), $card_of( $p . '2', 'Dos', $urls[1] ), $card_of( $p . '3', 'Tres', $urls[2] ) ); };
	$h      = function ( $id, $t ) use ( $w ) { return $w( $id, 'heading', array( 'title' => $t ) ); };
	/** Convierte la página: [respuesta, ids que quedan en lo guardado, texto de la tarjeta de confirmación]. */
	$conv   = function ( array $page, array $in = array() ) use ( $portada, $mcp, $CLASS, $ids_of ) {
		l_reset( $portada, $page );
		$card = $CLASS::card( array_merge( array( 'action' => 'convert', 'post_id' => $portada ), $in ) );
		$r    = $mcp( array_merge( array( 'action' => 'convert' ), $in ) );
		return array( $r, $ids_of( l_staged( $portada ) ), (string) ( $card['text'] ?? '' ) );
	};
	$said   = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_message() : 'convirtió: ' . t_json( $r['secciones'] ?? null ); };
	// (1) Una pieza que no es de una tarjeta, en la rejilla o entre tarjetas: la sección queda intacta y se nombra.
	foreach ( array( 'form', 'video', 'shortcode', 'google_maps', 'icon-list', 'testimonial', 'image-carousel', 'social-icons', 'countdown', 'global', 'e-component', 'html', 'cualquier-otro' ) as $type ) {
		$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', array_merge( $grid3( 'a' ), array( $w( 'EXTRA', $type, array( 'x' => 'y' ) ) ) ), $row_dir ) ) ) );
		list( $r ) = $conv( $page );
		check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), '«Repostería»' ), "L18: con un «{$type}» en la rejilla la sección queda intacta y se dice cuál y por qué: " . $said( $r ) );
	}
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $card_of( 'a1', 'Uno', $f[0] ), $w( 'EXTRA', 'shortcode', array( 'shortcode' => '[anuncio]' ) ), $card_of( 'a2', 'Dos', $f[1] ), $w( 'PIE', 'button', array( 'text' => 'Ver' ) ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'un código corto' ), 'L18: un código corto suelto entre dos tarjetas no se va con ellas: ' . $said( $r ) );
	$form = $box( 'p2', array( $h( 'p2h', 'Bollería' ), $box( 'p2g', array_merge( $grid3( 'b', $b ), array( $w( 'EXTRA', 'form', array( 'form_name' => 'Boletín' ) ) ) ), $row_dir ) ) );
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', $grid3( 'a' ), $row_dir ) ) ), $form );
	list( $r, $left, $text ) = $conv( $page );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[1] === $form && 'form' === ( $r['sin_cambiar'][0]['pieza'] ?? '' ) && 'Bollería' === $r['sin_cambiar'][0]['titulo'], 'L18: de dos secciones cambia la que entiende; la del formulario queda igual y va en sin_cambiar con su motivo: ' . $said( $r ) );
	check( t_plain( $text ) && false !== strpos( $text, 'en una sección' ) && false === strpos( $text, 'un sección' ) && false !== strpos( $text, 'No toco «Bollería» (sus tarjetas comparten fila con un formulario' ), 'L18: y la tarjeta lo dice antes del «sí», en llano («en una sección»): ' . $text );
	// (2) Un cartel con foto, título y botón no es «otra tarjeta»: ni a continuación de la rejilla ni dentro de ella.
	$banner  = $box( 'BANNER', array( $w( 'BI', 'image', array( 'image' => array( 'url' => 'https://sitio.test/p.jpg' ) ) ), $h( 'BH', 'Anúnciate con nosotros' ), $w( 'BT', 'text-editor', array( 'editor' => '<p>Llama hoy</p>' ) ), $w( 'BB', 'button', array( 'text' => 'Contratar', 'link' => array( 'url' => 'https://sitio.test/contratar' ) ) ) ) );
	$contact = $box( 'CONTACTO', array( $h( 'CH', 'Contacto' ), $w( 'CI', 'image', array( 'image' => array( 'url' => 'https://sitio.test/p.jpg' ) ) ), $w( 'CF', 'form', array( 'form_name' => 'Contacto' ) ) ) );
	list( $r, $left ) = $conv( array( $box( 'root', array( $h( 'rh', 'Repostería' ), $box( 'rg', $grid3( 'a' ), $row_dir ), $banner ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[0]['elements'][2] === $banner && ! in_array( 'a1', $left, true ), 'L18: el cartel que sigue a la rejilla se queda entero: ' . $said( $r ) );
	list( $r, $left ) = $conv( array( $box( 'root', array( $box( 'rt', array( $h( 'rh', 'Repostería' ) ) ), $box( 'rg', $grid3( 'a' ), $row_dir ), $contact ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[0]['elements'][2] === $contact, 'L18: una sección «Contacto» con formulario tras las tarjetas se queda entera: ' . $said( $r ) );
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', array_merge( $grid3( 'a' ), array( $banner ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page, 'L18: un cartel como cuarta celda de la rejilla deja la sección sin tocar: ' . $said( $r ) );
	$odd  = $grid3( 'a' );
	$odd[2]['elements'][] = $w( 'a3b', 'button', array( 'text' => 'Leer', 'link' => array( 'url' => $f[2] ) ) );
	$odd[2]['elements'][] = $w( 'a3x', 'text-editor', array( 'editor' => '<p>Patrocinado</p>' ) );
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', $odd, $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'no son iguales entre sí' ), 'L18: una «tarjeta» con otras piezas que sus hermanas no cuela: ' . $said( $r ) );
	$two  = function ( $id, $url ) use ( $w, $box ) { return $box( $id, array( $w( $id . 'i', 'image', array( 'image' => array( 'url' => 'https://sitio.test/f.jpg' ), 'link' => array( 'url' => $url ) ) ), $w( $id . 't', 'heading', array( 'title' => 'Antetítulo' ) ), $w( $id . 'u', 'heading', array( 'title' => 'Título', 'link' => array( 'url' => $url ) ) ) ) ); };
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', array( $two( 'a1', $f[0] ), $two( 'a2', $f[1] ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'más de un título' ), 'L18: tarjetas con dos títulos: lo dice la herramienta y no las toca: ' . $said( $r ) );
	// (3) El título no basta: mandan las publicaciones a las que enlazan las tarjetas.
	$sv   = l_term( 'category', 'Servicios' );
	l_post( 'Nota de servicios', array( $sv ) );
	l_post( 'Otra nota de servicios', array( $sv ) );
	$GLOBALS['posts'][ wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Imprenta', 'post_author' => 1 ) ) ]->post_name = 'imprenta';
	$page = array( $box( 's2', array( $h( 's2h', 'Servicios' ), $box( 's2g', array( $card_of( 'c1', 'Imprenta', 'https://sitio.test/imprenta/' ), $card_of( 'c2', 'Diseño', 'https://sitio.test/diseno/' ), $card_of( 'c3', 'Rotulación', '/rotulacion/' ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'no enlazan a publicaciones del sitio' ), 'L18: «Servicios» con tarjetas que llevan a páginas no se cambia aunque exista la categoría «Servicios»: ' . $said( $r ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Servicios' ) ) ) );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page, 'L18: ni nombrándola: sus tarjetas no son publicaciones: ' . $said( $r ) );
	$page = array( $box( 's2', array( $h( 's2h', 'Servicios' ), $box( 's2g', $grid3( 'a' ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'no se sabe de qué categoría' ), 'L18: un título que es una categoría, con tarjetas que no son de ella, no se adivina: ' . $said( $r ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Servicios' ) ) ) );
	check( ! is_wp_error( $r ) && array( (string) $sv->term_taxonomy_id ) === l_listings( l_staged( $portada )[0] )[0]['settings']['posts_include_term_ids'], 'L18: si la persona nombra la sección, su título sí es la categoría: ' . $said( $r ) );
	$un   = l_term( 'category', 'Sin categoría', 'sin-categoria' );
	$GLOBALS['options']['default_category'] = $un->term_id;
	$c1   = $slug( l_post( 'Caso de éxito uno', array( $un ) ) );
	$c2   = $slug( l_post( 'Caso de éxito dos', array( $un ) ) );
	l_post( 'Aviso cualquiera', array( $un ) );
	$page = array( $box( 'p1', array( $h( 'p1h', 'Casos de éxito' ), $box( 'p1g', array( $card_of( 'a1', 'Caso uno', $c1 ), $card_of( 'a2', 'Caso dos', $c2 ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page, 'L18: dos publicaciones elegidas a mano que sólo comparten «Sin categoría» no son una lista de «Sin categoría»: ' . $said( $r ) );
	unset( $GLOBALS['options']['default_category'] );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page, 'L18: tampoco si el sitio ya eligió otra por omisión: «Sin categoría» se reconoce por su slug: ' . $said( $r ) );
	$GLOBALS['options']['default_category'] = $un->term_id;
	// (4) Lo que se confirma es lo que se vio: si la página cambia entre la tarjeta y el «sí», no se hace nada.
	$mix  = array( $card_of( 'z1', 'Aliado uno', $f[0] ), $card_of( 'z2', 'Aliado dos', $b[0] ) );
	$a    = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', $grid3( 'a' ), $row_dir ) ) ), $box( 'p2', array( $h( 'p2h', 'Nuestros aliados' ), $box( 'p2g', $mix, $row_dir ) ) ) );
	l_reset( $portada, $a );
	$ev   = t_ask( $NAME, array( 'action' => 'convert', 'post_id' => $portada ), 'que se actualicen solas' );
	$seal = (string) ( $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) )['server_input']['plan_seal'] ?? '' );
	check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'No toco «Nuestros aliados»' ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $seal ), 'L18: la tarjeta guarda la huella de lo que mostró: ' . ( t_card( $ev )['text'] ?? l_said() ) );
	$a2   = $a;
	$a2[1]['elements'][0]['settings']['title'] = 'Últimas noticias';
	l_reset( $portada, $a2 );
	t_yes( $ev );
	check( l_staged( $portada ) === $a2 && empty( $GLOBALS['autosaves'][ $portada ] ) && false !== strpos( l_said(), 'cambió después de mostrarse la tarjeta' ), 'L18: si la página cambió entre la tarjeta y el «sí» (ahora cambiaría otra sección más), no cambia nada y lo dice: ' . l_said() );
	check( 'unknown' !== ( t_sent()['estado'] ?? '' ) && empty( t_sent()['puede_haberse_aplicado'] ) && false === strpos( l_said(), 'No pude confirmar' ), 'L18: y el modelo lo recibe como «no se aplicó nada», no como un resultado sin confirmar: ' . l_said() );
	$e    = $mcp( array( 'action' => 'convert', 'plan_seal' => $seal ) );
	$card = $CLASS::card( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( is_wp_error( $e ) && l_staged( $portada ) === $a2 && false !== strpos( $card['text'] ?? '', 'en dos secciones' ) && $seal !== $card['server_input']['plan_seal'], 'L18: la misma llamada sin la huella se vuelve a proponer con lo que hay ahora (y otra huella)' );
	l_reset( $portada, $a );
	$ev   = t_ask( $NAME, array( 'action' => 'convert', 'post_id' => $portada ), 'que se actualicen solas' );
	t_yes( $ev );
	check( 1 === count( t_sent()['datos']['secciones'] ?? array() ) && l_staged( $portada )[1] === $a[1], 'L18: y sin cambios de por medio, el «sí» hace justo lo que decía la tarjeta: ' . l_said() );
	l_reset( $portada, $tree );
	$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería', 'after' => 'Noticias de hoy' ), 'pon las de repostería después de las noticias de hoy' );
	$t2   = $tree;
	$t2[1]['elements'][0]['settings']['title']['value']['content']['value'] = 'Noticias de hoy y de ayer';
	l_reset( $portada, $t2 );
	t_yes( $ev );
	check( l_staged( $portada ) === $t2 && false !== strpos( l_said(), 'cambió después de mostrarse la tarjeta' ), 'L18: add también: si la sección tras la que iba ya es otra, no pone nada: ' . l_said() );
	// (5) Productos: sin que se pida esa sección no se tocan; pidiéndola, la tarjeta dice lo que se pierde. Y los ocultos no salen.
	$GLOBALS['taxonomies']['product_visibility'] = (object) array( 'name' => 'product_visibility', 'labels' => l_labels( 'Visibilidad', 'Visibilidad' ), 'public' => false, 'show_ui' => false, 'hierarchical' => false, 'object_type' => array( 'product' ) );
	$hid  = l_term( 'product_visibility', 'exclude-from-catalog' );
	$pr   = array();
	foreach ( array( 'Bomba de prueba A', 'Bomba de prueba B' ) as $t ) {
		$pr[] = $slug( l_post( $t, array( $bombas ), true, 'product' ) );
	}
	$secret = l_post( 'Bomba fuera de catálogo', array( $bombas, $hid ), true, 'product' );
	$pc     = function ( $id, $t, $u ) use ( $card_of, $w ) { $c = $card_of( $id, $t, $u ); $c['elements'][] = $w( $id . 'pr', 'text-editor', array( 'editor' => '<p>$1,250.00 MXN</p>' ) ); $c['elements'][] = $w( $id . 'bt', 'button', array( 'text' => 'Comprar', 'link' => array( 'url' => $u ) ) ); return $c; };
	$page   = array( $box( 'p1', array( $h( 'p1h', 'Bombas' ), $box( 'p1g', array( $pc( 'q1', 'Bomba A', $pr[0] ), $pc( 'q2', 'Bomba B', $pr[1] ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'sin precio ni botón de compra' ), 'L18: una sección de productos (con precio y botón) no se cambia sola, y dice por qué: ' . $said( $r ) );
	list( $r, $left, $text ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Bombas' ) ) ) );
	$pl = is_wp_error( $r ) ? array() : l_listings( l_staged( $portada )[0] )[0]['settings'];
	check( ! is_wp_error( $r ) && t_plain( $text ) && false !== strpos( $text, 'En «Bombas» son productos: la lista muestra su foto y su nombre, sin precio ni botón de compra' ) && false !== strpos( t_json( $r['secciones'][0]['avisos'] ?? null ), 'sin precio' ), 'L18: pidiendo esa sección, la tarjeta dice ANTES de confirmar que se pierden el precio y el botón: ' . $text . ' ' . $said( $r ) );
	check( array( 'terms' ) === ( $pl['posts_exclude'] ?? null ) && array( (string) $hid->term_taxonomy_id ) === ( $pl['posts_exclude_term_ids'] ?? null ) && ! in_array( 'Bomba fuera de catálogo', $r['secciones'][0]['ahora_salen'], true ), 'L18: el listado de productos deja fuera lo que la tienda oculta de su catálogo: ' . t_json( array( $pl['posts_exclude'] ?? null, $pl['posts_exclude_term_ids'] ?? null, $r['secciones'][0]['ahora_salen'] ?? null ) ) );
	l_reset( $portada, $tree );
	$pp = $CLASS::plan( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'product', 'count' => 12 ) );
	$pk = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'type' => 'product', 'count' => 12 ) );
	check( ! is_wp_error( $pp ) && ! in_array( $secret, $pp['ids'], true ) && count( $pp['ids'] ) >= 2 && false !== strpos( $pk['text'] ?? '', 'sin precio ni botón de compra' ), 'L18: con add tampoco salen los productos ocultos, y la tarjeta dice que no llevan precio ni botón' );
	// (7) El contenedor de las tarjetas tenía ancla, fondo y pantallas donde se oculta: el del listado los conserva.
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', $grid3( 'a' ), $row_dir + array( '_element_id' => 'reposteria', 'hide_mobile' => 'hidden-mobile', 'background_background' => 'classic', 'background_color' => '#111111', 'css_classes' => 'mi-rejilla' ) ), $box( 'p1m', $grid3( 'm' ), array( 'hide_desktop' => 'hidden-desktop' ) ) ) ) );
	list( $r, $left, $text ) = $conv( $page );
	$now = is_wp_error( $r ) ? array( array(), array(), array() ) : l_staged( $portada )[0]['elements'];
	$s1  = $now[1]['settings'] ?? array();
	$s2  = $now[2]['settings'] ?? array();
	check( ! is_wp_error( $r ) && 2 === count( $r['secciones'] ) && 'reposteria' === ( $s1['_element_id'] ?? '' ) && '#111111' === ( $s1['background_color'] ?? '' ) && false !== strpos( $s1['css_classes'] ?? '', 'mi-rejilla' ), 'L18: el listado conserva el ancla, el fondo y las clases del contenedor que sustituye: ' . t_json( $s1 ) . ' ' . $said( $r ) );
	check( 'hidden-mobile' === ( $s1['hide_mobile'] ?? '' ) && ! isset( $s1['hide_desktop'] ) && 'hidden-desktop' === ( $s2['hide_desktop'] ?? '' ) && ! isset( $s2['hide_mobile'] ) && array( 'escritorio', 'celular' ) === array_column( $r['secciones'], 'solo_en' ), 'L18: la versión de computadora y la de celular siguen cada una en su pantalla (no un listado duplicado)' );
	check( t_plain( $text ) && false !== strpos( $text, '«Repostería», la de computadora (' ) && false !== strpos( $text, '«Repostería», la de celular (' ) && false !== strpos( $text, 'cada una en su pantalla' ), 'L18: y la tarjeta lo dice: ' . $text );
	$u = is_wp_error( $r ) ? $r : $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $page && false !== strpos( $u['nota'], 'en dos secciones' ), 'L18: y se deshace dejando todo igual' );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Repostería' ) ) ) );
	check( ! is_wp_error( $r ) && 2 === count( $r['secciones'] ), 'L18: nombrada por su título, cambian sus dos versiones: ' . $said( $r ) );
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'r1', $grid3( 'a' ), $row_dir + array( 'background_background' => 'classic', 'background_color' => '#EEEEEE' ) ), $box( 'r2', $grid3( 'm' ), $row_dir + array( '_element_id' => 'mas' ) ) ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), 'ajustes propios' ), 'L18: dos filas seguidas con fondo o ancla propios no se juntan a ciegas ni se duplican: ' . $said( $r ) );
	// (9) Más secciones de las que cambia una llamada: se nombran en la tarjeta y en la respuesta.
	$pg = array();
	for ( $i = 0; $i < 14; $i++ ) {
		$pg[] = $box( "s$i", array( $h( "h$i", 0 === $i % 2 ? 'Repostería' : 'Bollería' ), $box( "g$i", $grid3( "c$i", 0 === $i % 2 ? $f : $b ), $row_dir ) ) );
	}
	list( $r, $left, $text ) = $conv( $pg );
	check( ! is_wp_error( $r ) && 12 === count( $r['secciones'] ) && 2 === count( $r['sin_cambiar'] ?? array() ) && l_staged( $portada )[12] === $pg[12] && l_staged( $portada )[13] === $pg[13], 'L18: de catorce secciones cambia doce y las otras dos van en sin_cambiar: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : ( $r['sin_cambiar'] ?? null ) ) );
	check( t_plain( $text ) && false !== strpos( $text, 'en doce secciones' ) && false !== strpos( $text, 'No toco «Repostería» (se cambian doce por vez' ), 'L18: y la tarjeta lo dice: ' . mb_substr( $text, -420 ) );
	// (10) Un identificador repetido en la página: no se cambia ninguno de los dos.
	$dup = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'dd', $grid3( 'a' ), $row_dir ) ) ), $box( 'p2', array( $h( 'p2h', 'Bollería' ), $box( 'dd', $grid3( 'z', $b ), $row_dir ) ) ) );
	foreach ( array( array(), array( 'sections' => array( array( 'section' => 'Repostería' ) ) ) ) as $in ) {
		list( $r ) = $conv( $dup, $in );
		check( is_wp_error( $r ) && l_staged( $portada ) === $dup && false !== strpos( $r->get_error_message(), 'mismo identificador' ), 'L18: con ids repetidos se niega (' . ( $in ? 'nombrada' : 'todas' ) . '): ' . $said( $r ) );
	}
	l_reset( $portada, $tree );
	$r  = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	$t2 = l_staged( $portada );
	$t2[] = end( $t2 );
	$GLOBALS['meta'][ $GLOBALS['autosaves'][ $portada ][ get_current_user_id() ] ]['_elementor_data'] = json_encode( $t2 );
	$e1 = $mcp( array( 'action' => 'add', 'replace' => $r['section_id'], 'term' => 'Bollería' ) );
	$e2 = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( is_wp_error( $e1 ) && is_wp_error( $e2 ) && l_staged( $portada ) === $t2 && false !== strpos( $e1->get_error_message(), 'mismo identificador' ), 'L18: replace y undo tampoco tocan una sección cuyo id está repetido: ' . $said( $e1 ) . ' / ' . $said( $e2 ) );
	// (11) Deshacer avisa si después alguien le retocó el aspecto al listado (y no avisa por un guardado del editor).
	$page = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'p1g', $grid3( 'a' ), $row_dir ) ) ) );
	list( $r ) = $conv( $page );
	$au   = $GLOBALS['autosaves'][ $portada ][ get_current_user_id() ];
	$t    = l_staged( $portada );
	$sk   = $t[0]['elements'][1]['elements'][0]['settings']['_skin'];
	unset( $t[0]['elements'][1]['elements'][0]['settings'][ $sk . '_columns_tablet' ], $t[0]['elements'][1]['settings']['flex_wrap'] );
	$t[0]['elements'][1]['elements'][0]['settings'][ $sk . '_row_gap' ]['sizes'] = array();
	$GLOBALS['meta'][ $au ]['_elementor_data'] = json_encode( $t );
	$uc   = $CLASS::card_filter( null, $TOOL, array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( is_array( $uc ) && false === strpos( $uc['text'], 'retoc' ), 'L18: tras un guardado del editor (quita lo de fábrica, añade vacíos) el deshacer no avisa de nada: ' . t_json( $uc ) );
	$t[0]['elements'][1]['settings']['background_color'] = '#ABCDEF';
	$t[0]['elements'][1]['elements'][0]['settings'][ $sk . '_columns' ]     = '2';
	$t[0]['elements'][1]['elements'][0]['settings'][ $sk . '_title_color' ] = '#123456';
	$GLOBALS['meta'][ $au ]['_elementor_data'] = json_encode( $t );
	$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $r['change_id'] ), 'regresa las tarjetas' );
	check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'le retocó a mano el aspecto o los ajustes (colores, columnas, tamaños, ancla o quién la ve) a «Repostería»; al deshacer, esos retoques se pierden' ), 'L18: con retoques a mano de colores y columnas, la tarjeta de deshacer avisa que se pierden: ' . t_json( t_card( $ev ) ?: l_said() ) );
	t_yes( $ev );
	check( l_staged( $portada ) === $page && false !== strpos( l_said(), 'se perdieron los retoques' ) && false !== strpos( l_said(), 'en una sección' ), 'L18: deshace, y el modelo también lo sabe («en una sección»): ' . l_said() );
	// (13) Un borrador propio: add corre sin tarjeta; convert, que quita elementos, siempre pasa por la tarjeta.
	check( '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'convert', 'post_id' => $borrador ), array( $borrador ) ) && 'edit' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'add', 'post_id' => $borrador ), array( $borrador ) ), 'L18: en un borrador de la conversación convert va a la tarjeta (add no)' );
	// Los límites los dice la herramienta, no sólo la documentación.
	foreach ( array( 'precio', 'botón', 'paginación', 'dos títulos', 'sin_cambiar' ) as $word ) {
		check( false !== strpos( $desc . ' ' . $how, $word ), "L18: la herramienta (su descripción o lo que explica options) menciona «{$word}»" );
	}
	check( false !== strpos( $mcp( array( 'action' => 'options' ) )['nota'], 'no pagina' ), 'L18: y options dice que una lista no pagina ni lleva precio' );

	/* ---------------- L19: lista blanca — sólo se quita lo que el listado repite; lo demás queda y se nombra ---------------- */
	$tw   = function ( $p, array $urls ) use ( $card_of ) { $o = array(); foreach ( array_values( $urls ) as $i => $u ) { $o[] = $card_of( $p . $i, 'Nota ' . $p . $i, $u ); } return $o; };
	$tabs = function ( $id, $type, array $kids ) { $t = array(); foreach ( $kids as $i => $k ) { $t[] = array( '_id' => "t$i", 'tab_title' => 'Parte ' . $i ); } return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => array( 'tabs' => $t ), 'elements' => $kids ); };
	$sec  = function ( array $kids, $title = 'Repostería' ) use ( $box, $h ) { return array( $box( 'p1', array_merge( array( $h( 'p1h', $title ) ), $kids ) ) ); };
	$f3   = array_slice( $f, 0, 3 );
	// Las tres primeras se publicaron el 12 de marzo de 2026 y se modificaron el 2 de abril (para las fechas escritas a mano).
	foreach ( array_slice( $notas['f'], 0, 3 ) as $dated ) {
		$GLOBALS['posts'][ $dated ]->post_date     = '2026-03-12 09:30:00';
		$GLOBALS['posts'][ $dated ]->post_modified = '2026-04-02 18:00:00';
	}
	$GLOBALS['options']['date_format'] = 'j \\d\\e F \\d\\e Y'; // El del sitio: el día primero.
	$grid = function ( array $cards, array $set = array(), $title = 'Repostería' ) use ( $sec, $box, $row_dir ) { return $sec( array( $box( 'g1', $cards, $row_dir + $set ) ), $title ); };
	$with = function ( $extra ) use ( $tw, $f3 ) { $c = $tw( 'a', $f3 ); foreach ( $c as $i => $x ) { $c[ $i ]['elements'][] = $extra( $i ); } return $c; };
	$kept = function ( $r, array $page, $word ) use ( $portada ) { return is_wp_error( $r ) && l_staged( $portada ) === $page && false !== strpos( $r->get_error_message(), $word ); };
	// (1) La frontera de un widget con hijos (pestañas, acordeón, carrusel, el que sea) no se cruza: ni se convierte lo de dentro ni se juntan sus hijos.
	foreach ( array( 'nested-tabs' => 'unas pestañas', 'nested-accordion' => 'un acordeón', 'nested-carousel' => 'un carrusel', 'otro-con-hijos' => 'otra pieza' ) as $type => $word ) {
		$kids = 'nested-carousel' === $type ? $tw( 'a', $f3 ) : array( $box( 'tab1', $tw( 'a', $f3 ), $row_dir ), $box( 'tab2', $tw( 'b', $b ), $row_dir ) );
		$page = $sec( array( $tabs( 'TABS', $type, $kids ) ), 'Lo nuevo' );
		list( $r ) = $conv( $page );
		check( $kept( $r, $page, 'dentro de ' . $word ) && false !== strpos( $r->get_error_message(), '«Lo nuevo»' ), "L19: tarjetas dentro de «{$type}»: la sección queda intacta y se nombra con su motivo: " . $said( $r ) );
	}
	$page = $sec( array( $tabs( 'TABS', 'nested-tabs', array( $box( 'tab1', array( $box( 'x', $tw( 'a', $f3 ), $row_dir ) ) ), $box( 'tab2', array( $box( 'y', $tw( 'b', $b ), $row_dir ) ) ) ) ) ), 'Lo nuevo' );
	list( $r ) = $conv( $page );
	check( $kept( $r, $page, 'pestañas' ), 'L19: tampoco con una rejilla dentro de cada pestaña: ' . $said( $r ) );
	$page = $sec( array( $tabs( 'TABS', 'nested-tabs', array( $box( 'tab1', $tw( 'a', $f3 ), $row_dir ), $box( 'tab2', array( $w( 'MAPA', 'google_maps', array() ) ) ) ) ) ) );
	list( $r ) = $conv( $page );
	check( $kept( $r, $page, 'pestañas' ), 'L19: ni si una pestaña lleva tarjetas y otra un mapa: ' . $said( $r ) );
	$opt = $mcp( array( 'action' => 'options' ) );
	check( ! isset( $opt['tarjetas_fijas'] ) && 'nested-tabs' === ( $opt['no_convertibles'][0]['pieza'] ?? '' ), 'L19: y options la da como no convertible, no como tarjetas fijas: ' . t_json( $opt['no_convertibles'] ?? null ) );
	// Dentro de una pestaña, una sección normal fuera de ella sí se cambia.
	$page = array_merge( $sec( array( $tabs( 'TABS', 'nested-tabs', array( $box( 'tab1', $tw( 'a', $f3 ), $row_dir ) ) ) ), 'Lo nuevo' ), array( $box( 'p2', array( $h( 'p2h', 'Bollería' ), $box( 'g2', $tw( 'b', $b ), $row_dir ) ) ) ) );
	list( $r, $left ) = $conv( $page );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[0] === $page[0] && 'nested-tabs' === ( $r['sin_cambiar'][0]['pieza'] ?? '' ), 'L19: la sección de al lado se cambia y la de las pestañas queda igual, dicha en sin_cambiar: ' . $said( $r ) );

	// (2) Lo que lleva una tarjeta y el listado no repite: la sección no se toca y se dice qué es.
	$long_link = 'Reserva tu lugar para el taller de este mes, con cupo limitado, <a href="https://boletos.test/x">aquí</a>.';
	$cases = array(
		'un código corto en un texto'              => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>[formulario-pedidos id="' . $i . '"]</p>' ) ); } ) ), 'un código corto' ),
		'algo incrustado en un texto'              => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<iframe src="https://videos.test/embed/x"></iframe>' ) ); } ) ), 'incrustado' ),
		'un formulario, otra foto y un audio'      => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<form action="/pedir"><input name="t"><button>Pedir</button></form><img src="/b.jpg"><audio src="/a.mp3"></audio>' ) ); } ) ), 'un formulario' ),
		'un botón de llamar (tel:)'                => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'button', array( 'text' => 'Llamar', 'link' => array( 'url' => 'tel:+520000000000' ) ) ); } ) ), 'no lleva a la publicación' ),
		'un botón de escribir (mailto:)'           => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'button', array( 'text' => 'Escríbenos', 'link' => array( 'url' => 'mailto:hola@sitio.test' ) ) ); } ) ), 'no lleva a la publicación' ),
		'un botón que abre una ventana (dinámico)' => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'button', array( 'text' => 'Inscríbete', '__dynamic__' => array( 'link' => '[elementor-tag id="" name="popup" settings="%7B%22popup%22%3A%2244%22%7D"]' ) ) ); } ) ), 'contenido dinámico' ),
		'un botón atómico a una página por número' => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'e-button', array( 'text' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => 'Contacto' ) ) ), 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'query', 'value' => array( 'id' => array( '$$type' => 'number', 'value' => 77 ) ) ) ) ) ) ); } ) ), 'no enlazan a publicaciones del sitio' ),
		'un texto corto propio'                    => array( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>Sábado 18:00 h · Sucursal centro</p>' ) ); } ) ), 'un texto propio («Sábado 18:00 h · Sucursal centro»)' ),
		'un enlace a otro sitio en un texto atómico' => array( $grid( $with( function ( $i ) use ( $w, $long_link ) { return $w( "x$i", 'e-paragraph', array( 'paragraph' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => $long_link ) ) ) ) ); } ) ), 'no enlazan a publicaciones del sitio' ),
		'un enlace a otro sitio dentro del título' => array( $grid( array_map( function ( $c ) { $c['elements'][1]['settings'] = array( 'title' => 'Nota <a href="https://aliado.test/">con un aliado</a>' ); return $c; }, $tw( 'a', $f3 ) ) ), 'no enlazan a publicaciones del sitio' ),
		'el enlace del propio contenedor'          => array( $grid( array_map( function ( $c ) { $c['settings']['html_tag'] = 'a'; $c['settings']['link'] = array( 'url' => 'https://aliado.test/' ); return $c; }, $tw( 'a', $f3 ) ) ), 'no enlazan a publicaciones del sitio' ),
		'condiciones de visualización en una pieza' => array( $grid( array_map( function ( $c ) { $c['elements'][1]['settings']['e_display_conditions'] = '[{"condition":"login_status"}]'; return $c; }, $tw( 'a', $f3 ) ) ), 'condiciones de quién las ve' ),
		'código propio en la tarjeta'              => array( $grid( array_map( function ( $c ) { $c['settings']['custom_css'] = 'selector{outline:1px solid}'; return $c; }, $tw( 'a', $f3 ) ) ), 'código o clases propias' ),
		'un video de fondo en la tarjeta'          => array( $grid( array_map( function ( $c ) { $c['settings']['background_background'] = 'video'; $c['settings']['background_video_link'] = 'https://videos.test/x'; return $c; }, $tw( 'a', $f3 ) ) ), 'un video o un pase de fotos de fondo' ),
		'un pie de foto escrito a mano'            => array( $grid( array_map( function ( $c ) { $c['elements'][0]['settings']['caption_source'] = 'custom'; $c['elements'][0]['settings']['caption'] = 'Foto: cortesía'; return $c; }, $tw( 'a', $f3 ) ) ), 'un texto propio («Foto: cortesía»)' ),
		'una foto que se abre en grande'           => array( $grid( array_map( function ( $c ) { $c['elements'][0]['settings']['link_to'] = 'file'; unset( $c['elements'][0]['settings']['link'] ); return $c; }, $tw( 'a', $f3 ) ) ), 'una foto que se abre en grande' ),
	);
	$sep = $tw( 'a', $f3 );
	array_splice( $sep, 1, 0, array( $w( 'DIV', 'divider', array( 'look' => 'line_text', 'text' => 'Con el apoyo de un aliado', '_element_id' => 'aliado' ) ) ) );
	$cases['un separador con texto y ancla entre tarjetas'] = array( $grid( $sep ), 'un separador con texto' );
	$cases['una imagen con texto cuyo texto es propio']     = array( $sec( array( $box( 'g1', array( $w( 'ii1', 'image-box', array( 'title_text' => 'Uno', 'description_text' => 'Tel. 000 000 0000', 'image' => array( 'id' => 5 ), 'link' => array( 'url' => $f[0] ) ) ), $w( 'ii2', 'image-box', array( 'title_text' => 'Dos', 'description_text' => 'Tel. 000 000 0001', 'image' => array( 'id' => 5 ), 'link' => array( 'url' => $f[1] ) ) ) ), $row_dir ) ) ), 'un texto propio («Tel. 000 000 0000»)' );
	foreach ( $cases as $what => $case ) {
		$GLOBALS['saves'] = array();
		list( $r ) = $conv( $case[0] );
		check( $kept( $r, $case[0], $case[1] ) && false !== strpos( $r->get_error_message(), '«Repostería»' ) && empty( $GLOBALS['saves'] ), "L19: con {$what} la sección queda intacta, nombrada y con su motivo: " . $said( $r ) );
	}
	// Lo que sí repite el listado: la categoría de la publicación, una fecha, un resumen largo y un espacio entre tarjetas.
	$page = $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>Repostería</p>' ) ); } ) );
	list( $r ) = $conv( $page );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ), 'L19: un texto corto que es la categoría de la publicación no impide el cambio: ' . $said( $r ) );
	$page = $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>12 de marzo</p>' ) ); } ) );
	list( $r ) = $conv( $page );
	$s    = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( ! is_wp_error( $r ) && array( 'date' ) === ( $s[ ( $s['_skin'] ?? '' ) . '_meta_data' ] ?? null ), 'L19: una fecha escrita a mano que es la de la publicación pasa a ser la fecha de cada publicación: ' . t_json( array_intersect_key( $s, array_flip( array( '_skin', 'classic_meta_data', 'cards_meta_data' ) ) ) ) );
	$gap  = $tw( 'a', $f3 );
	array_splice( $gap, 1, 0, array( $w( 'ESP', 'spacer', array( 'space' => array( 'unit' => 'px', 'size' => 20 ) ) ) ) );
	list( $r ) = $conv( $grid( $gap ) );
	check( ! is_wp_error( $r ), 'L19: un espacio sin más entre tarjetas no es contenido: ' . $said( $r ) );

	// Un texto largo escrito a mano en cada tarjeta es su resumen: el listado pone el de la publicación, y la tarjeta lo dice.
	$page = $grid( $with( function ( $i ) use ( $w, $long ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>' . $long . '</p>' ) ); } ) );
	list( $r, $left, $text ) = $conv( $page );
	check( ! is_wp_error( $r ) && false !== strpos( $text, 'Los títulos, las fotos y los resúmenes que salgan serán los de cada publicación' ), 'L19: con un resumen escrito a mano en cada tarjeta, la tarjeta de confirmación dice que los resúmenes también pasan a ser los de la publicación: ' . $text );
	list( $r, $left, $text ) = $conv( $grid( $tw( 'a', $f3 ) ) );
	check( false !== strpos( $text, 'Los títulos y las fotos que salgan' ), 'L19: y sin resumen no lo menciona' );

	// (3) add con replace sólo cambia el listado: lo que la persona agregó y su título cambiado a mano se quedan.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t  = l_staged( $portada );
	$t[0]['elements'][] = $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) );
	$t[0]['elements'][] = $w( 'MIFORM', 'form', array( 'form_name' => 'Boletín' ) );
	$t[0]['elements'][0]['settings']['title'] = 'Recién salido del horno';
	$t[0]['elements'][1]['settings']['cards_title_color'] = '#6B3E26';
	$t[0]['settings']['e_display_conditions'] = '[{"condition":"login_status"}]';
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Bollería', 'count' => 3, 'replace' => $r0['section_id'] );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$now  = l_staged( $portada );
	$s    = l_listings( $now[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && 1 === count( $now ) && $t[0]['id'] === $now[0]['id'] && $r0['section_id'] === $r['section_id'] && array( 'heading', 'digitalisimo-posts', 'button', 'form' ) === array_map( function ( $el ) { return $el['widgetType']; }, $now[0]['elements'] ) && $t[0]['elements'][2] === $now[0]['elements'][2] && $t[0]['elements'][3] === $now[0]['elements'][3], 'L19: replace deja en su lugar el botón y el formulario que la persona agregó: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_column( $now[0]['elements'], 'id' ) ) ) );
	check( 'Recién salido del horno' === $now[0]['elements'][0]['settings']['title'] && $t[0]['settings']['e_display_conditions'] === ( $now[0]['settings']['e_display_conditions'] ?? '' ), 'L19: el título cambiado a mano y los ajustes del contenedor se quedan' );
	check( array( (string) $bolleria->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 3 === ( $s['cards_posts_per_page'] ?? 0 ) && '#6B3E26' === ( $s['cards_title_color'] ?? '' ) && $t[0]['elements'][1]['id'] === $now[0]['elements'][1]['id'], 'L19: el listado es el mismo con otra consulta: su color retocado a mano se queda: ' . t_json( array_intersect_key( $s, array_flip( array( 'posts_include_term_ids', 'cards_posts_per_page', 'cards_title_color' ) ) ) ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'Lo demás de la sección queda como está' ) && false === strpos( (string) $card['text'], 'título pasa a ser' ) && false !== strpos( (string) $card['text'], 'se quedó como está: no es el nombre de la categoría de antes' ) && ! empty( $r['titulo_sin_cambiar'] ), 'L19: y la tarjeta lo dice, sin prometer otro título (dice que el suyo se quedó): ' . ( $card['text'] ?? '' ) );
	$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $t, 'L19: deshacer el cambio deja la sección como la tenía la persona, entera' );
	// El título de fábrica sí sigue a la categoría; y uno pedido se pone.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$in = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Bollería', 'replace' => $r0['section_id'] );
	$card = $CLASS::card( $in );
	$r  = $mcp( $in );
	check( ! is_wp_error( $r ) && 'Bollería' === l_staged( $portada )[0]['elements'][0]['settings']['title'] && false !== strpos( (string) $card['text'], 'Su título pasa a ser «Bollería»' ), 'L19: si el título sigue siendo el que puso la herramienta, cambia con la categoría, y la tarjeta lo dice: ' . ( $card['text'] ?? '' ) );
	$r  = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'replace' => $r0['section_id'], 'title' => 'Del día' ) );
	check( ! is_wp_error( $r ) && 'Del día' === l_staged( $portada )[0]['elements'][0]['settings']['title'], 'L19: y un título pedido se pone' );
	// En un borrador de la conversación: replace sin tarjeta sólo si la sección está exactamente como la dejó la herramienta.
	$GLOBALS['meta'][ $borrador ]['_elementor_data'] = '[]';
	$rb = $CLASS::execute( array( 'action' => 'add', 'post_id' => $borrador, 'term' => 'Repostería' ) );
	$in = array( 'action' => 'add', 'post_id' => $borrador, 'term' => 'Bollería', 'replace' => $rb['section_id'] ?? '' );
	$mine = function () use ( $borrador ) { $GLOBALS['meta'][ $borrador ][ Digitalisimo_AI_Assistant_Tools::STAMP_META ] = Digitalisimo_AI_Assistant_Tools::fingerprint( $borrador ); }; // Lo que sigue lo hizo la conversación misma con otra herramienta: el borrador sigue siendo suyo.
	$mine();
	check( ! is_wp_error( $rb ) && 'edit' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, $in, array( $borrador ) ), 'L19: en un borrador propio, cambiar una sección intacta corre sin tarjeta: ' . ( is_wp_error( $rb ) ? $rb->get_error_message() : 'ok' ) );
	$tb = json_decode( $GLOBALS['meta'][ $borrador ]['_elementor_data'], true );
	$tb[0]['elements'][] = $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) );
	$GLOBALS['meta'][ $borrador ]['_elementor_data'] = json_encode( $tb );
	$mine();
	check( 'edit' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'action' => 'add', 'post_id' => $borrador ), array( $borrador ) ) && '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, $in, array( $borrador ) ), 'L19: si después se le agregó algo, cambiarla pasa por la tarjeta (agregar otra sección, no)' );
	$tb = json_decode( $GLOBALS['meta'][ $borrador ]['_elementor_data'], true );
	array_pop( $tb[0]['elements'] );
	$tb[0]['elements'][1]['settings']['cards_title_color'] = '#123456';
	$GLOBALS['meta'][ $borrador ]['_elementor_data'] = json_encode( $tb );
	$mine();
	check( '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, $in, array( $borrador ) ) && '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $entry, array( 'replace' => 'noexiste' ) + $in, array( $borrador ) ), 'L19: y también si le retocaron el aspecto, o si no es una sección que anotó la herramienta' );
	$GLOBALS['meta'][ $borrador ]['_elementor_data'] = '[]';
	$mine();

	// (4) El nombre pedido se compara primero con TODAS las secciones: una que no se puede no cede su lugar a la vecina.
	$forms = $tw( 'a', $f3 );
	foreach ( $forms as $i => $c ) { $forms[ $i ]['elements'][] = $w( "FORM$i", 'form', array( 'form_name' => 'x' ) ); }
	$page  = array( $box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'g1', $forms, $row_dir ) ) ), $box( 'p2', array( $h( 'p2h', 'Repostería sin gluten' ), $box( 'g2', $tw( 'b', array_slice( $f, 3, 3 ) ), $row_dir ) ) ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Repostería', 'term' => 'Repostería' ) ) ) );
	check( $kept( $r, $page, 'un formulario' ) && false !== strpos( $r->get_error_message(), 'La sección «Repostería» no se puede cambiar' ), 'L19: pedir por su nombre una sección que no se puede es un error con su motivo; la de nombre parecido no se toca: ' . $said( $r ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'reposter', 'term' => 'Repostería' ) ) ) );
	check( $kept( $r, $page, 'Hay varias secciones que se parecen a «reposter»' ) && false !== strpos( $r->get_error_message(), '«Repostería sin gluten»' ) && false !== strpos( $r->get_error_message(), 'ésta no se puede cambiar' ), 'L19: un nombre a medias que se parece a dos (una de ellas no convertible) se pregunta: ' . $said( $r ) );
	list( $r, $left, $text ) = $conv( $page, array( 'sections' => array( array( 'section' => 'sin gluten', 'term' => 'Repostería' ) ) ) );
	check( ! is_wp_error( $r ) && l_staged( $portada )[0] === $page[0] && false !== strpos( $text, '«Repostería sin gluten» (' ), 'L19: a medias y sin duda, se cambia ésa, y la tarjeta dice su nombre real: ' . $text );
	list( $r ) = $conv( array( $page[0] ), array( 'sections' => array( array( 'section' => 'reposter' ) ) ) );
	check( $kept( $r, array( $page[0] ), 'la que se le parece, «Repostería», no se puede cambiar' ), 'L19: y si la única parecida no se puede, se dice cuál y por qué: ' . $said( $r ) );

	// (5) Quién ve la sección (condiciones de visualización, visibilidad de Elements) y lo demás del contenedor se conserva.
	$own  = array( 'e_display_conditions' => '[{"condition":"login_status","comparator":"is_one_of"}]', 'digitalisimo_visibility_enabled' => 'yes', 'digitalisimo_visibility_roles' => array( 'subscriber' ), 'custom_css' => 'selector{outline:0}', '_attributes' => 'data-x|1', 'motion_fx_motion_fx_scrolling' => 'yes' );
	$page = $grid( $tw( 'a', $f3 ), $own );
	list( $r ) = $conv( $page );
	$s1   = ! is_wp_error( $r ) ? l_staged( $portada )[0]['elements'][1]['settings'] : array();
	check( ! is_wp_error( $r ) && $own === array_intersect_key( $s1, $own ) && 'column' === ( $s1['flex_direction'] ?? '' ), 'L19: el listado conserva las condiciones, la visibilidad, el código, los atributos y los efectos de su contenedor (no su acomodo de fila): ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_keys( $s1 ) ) ) );
	$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $page, 'L19: y deshacer deja la página igual' );
	// Varias filas con algo suyo (imagen o video de fondo, condiciones, borde): no se juntan.
	foreach ( array( 'una imagen de fondo' => array( 'background_background' => 'classic', 'background_image' => array( 'url' => 'https://sitio.test/a.jpg', 'id' => 8 ) ), 'un video de fondo' => array( 'background_background' => 'video', 'background_video_link' => 'https://videos.test/x' ), 'condiciones' => array( 'e_display_conditions' => '[{"c":1}]' ), 'un borde' => array( 'border_border' => 'solid' ), 'un enlace' => array( 'html_tag' => 'a', 'link' => array( 'url' => 'https://aliado.test/' ) ) ) as $what => $set ) {
		$page = $sec( array( $box( 'fila1', $tw( 'a', $f3 ), $row_dir + $set ), $box( 'fila2', $tw( 'b', array_slice( $f, 3, 3 ) ), $row_dir + $set ) ) );
		list( $r ) = $conv( $page );
		check( $kept( $r, $page, 'varios bloques seguidos con ajustes propios' ), "L19: dos filas con {$what} cada una no se juntan en una lista: " . $said( $r ) );
	}
	// Un contenedor intermedio con algo suyo no se disuelve: la lista ocupa el lugar del de dentro y el de fuera se queda.
	$page = $sec( array( $box( 'fuera', array( $box( 'cinta', $tw( 'a', $f3 ), $row_dir + array( 'background_background' => 'video', 'background_video_link' => 'https://videos.test/x' ) ) ) ) ) );
	list( $r ) = $conv( $page );
	$st   = l_staged( $portada );
	check( ! is_wp_error( $r ) && 'fuera' === $st[0]['elements'][1]['id'] && 'video' === ( $st[0]['elements'][1]['elements'][0]['settings']['background_background'] ?? '' ) && 'https://videos.test/x' === ( $st[0]['elements'][1]['elements'][0]['settings']['background_video_link'] ?? '' ), 'L19: la cinta con video de fondo conserva su video al pasar a lista: ' . $said( $r ) );

	// (6) El candado del documento reconoce la página por su título y el cambio que se deshace; y al aplicar se vuelve a leer.
	l_reset( $portada, $grid( $tw( 'a', $f3 ) ) );
	$r = $mcp( array( 'action' => 'convert' ) );
	$K = 'id:' . $portada;
	check( $K === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'convert', 'page' => 'portada' ) ) && $K === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'add', 'page' => 'Inicio', 'term' => 'Repostería' ) ) && $K === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) && $K === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'convert', 'post_id' => $portada ) ), 'L19: la clave del candado es la misma con post_id, con page («portada» o el título) y al deshacer por change_id: ' . t_json( array( Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'convert', 'page' => 'portada' ) ), Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) ) ) );
	check( '' !== Digitalisimo_AI_Assistant_Tools::doc_hash( array( 'action' => 'convert', 'page' => 'portada' ) ) && Digitalisimo_AI_Assistant_Tools::doc_hash( array( 'action' => 'convert', 'page' => 'portada' ) ) === Digitalisimo_AI_Assistant_Tools::doc_hash( array( 'post_id' => $portada ) ) && '' === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'undo', 'change_id' => 'no-es-de-aqui' ) ) && '' === Digitalisimo_AI_Assistant_Tools::doc_key( array( 'action' => 'list', 'page' => 2 ) ), 'L19: y la huella del documento también; un cambio ajeno o un número de página de otra herramienta no se toman por un documento' );
	$apply = new ReflectionMethod( $CLASS, 'apply' );
	if ( PHP_VERSION_ID < 80100 ) { $apply->setAccessible( true ); }
	$other = function () use ( $portada ) {
		$t = l_staged( $portada );
		$t[0]['elements'][0]['settings']['title'] = 'Lo cambió otra conversación';
		\Elementor\Core\Utils\Document\Document_Mutator::instance()->save_as_draft( \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $portada, get_current_user_id() ), $t, true );
		return $t;
	};
	foreach ( array( 'convert' => array( 'action' => 'convert', 'page' => 'portada' ), 'add' => array( 'action' => 'add', 'page' => 'portada', 'term' => 'Bollería' ) ) as $what => $in ) {
		l_reset( $portada, $grid( $tw( 'a', $f3 ) ) );
		$plan = $CLASS::plan( $in );
		$t    = $other();
		$reg  = json_encode( $GLOBALS['options'][ $CLASS::CHANGES ] ?? null );
		$GLOBALS['saves'] = array();
		$e    = $apply->invoke( null, $plan );
		check( is_wp_error( $e ) && 422 === (int) $e->get_error_data()['status'] && false !== strpos( $e->get_error_message(), 'no escribí nada' ) && l_staged( $portada ) === $t && empty( $GLOBALS['saves'] ) && $reg === json_encode( $GLOBALS['options'][ $CLASS::CHANGES ] ?? null ), "L19: si otra conversación guarda entre el plan y la escritura ({$what}), no se escribe encima ni se anota nada: " . ( is_wp_error( $e ) ? $e->get_error_message() : 'escribió' ) );
	}
	l_reset( $portada, $grid( $tw( 'a', $f3 ) ) );
	$r    = $mcp( array( 'action' => 'convert' ) );
	$undo = $CLASS::undo_plan( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	$t    = $other();
	$do   = new ReflectionMethod( $CLASS, 'apply_undo' );
	if ( PHP_VERSION_ID < 80100 ) { $do->setAccessible( true ); }
	$e    = $do->invoke( null, $undo );
	check( is_wp_error( $e ) && l_staged( $portada ) === $t, 'L19: deshacer tampoco escribe sobre lo que otro guardó en medio: ' . ( is_wp_error( $e ) ? $e->get_error_message() : 'escribió' ) );
	// Con el candado de la página tomado por otro proceso (el chat, MCP o WP-CLI), no se cambia nada; uno vencido no estorba.
	$page = $grid( $tw( 'a', $f3 ) );
	$row  = Digitalisimo_AI_Assistant_Guard::PREFIX . 'cc_' . $portada;
	foreach ( array( 'convert' => array( 'action' => 'convert' ), 'add' => array( 'action' => 'add', 'term' => 'Bollería' ) ) as $what => $in ) {
		l_reset( $portada, $page );
		$GLOBALS['wpdb']->rows[ $row ] = 'deotroproceso|' . ( time() + 60 );
		$GLOBALS['saves'] = array();
		$e = $CLASS::execute( $in + array( 'post_id' => $portada ) );
		check( is_wp_error( $e ) && 423 === (int) $e->get_error_data()['status'] && l_staged( $portada ) === $page && empty( $GLOBALS['saves'] ) && Digitalisimo_AI_Assistant_Tools::not_applied( $e ) && isset( $GLOBALS['wpdb']->rows[ $row ] ), "L19: con otro cambio en curso sobre la misma página ({$what}) no se escribe y se dice que no se cambió nada: " . ( is_wp_error( $e ) ? $e->get_error_message() : 'escribió' ) );
	}
	$GLOBALS['wpdb']->rows[ $row ] = 'deotroproceso|' . ( time() - 5 );
	$e = $CLASS::execute( array( 'action' => 'convert', 'post_id' => $portada ) );
	check( ! is_wp_error( $e ) && ! isset( $GLOBALS['wpdb']->rows[ $row ] ), 'L19: un candado vencido (un proceso que murió) no estorba, y al terminar el propio se suelta' );
	$GLOBALS['wpdb']->rows[ $row ] = 'deotroproceso|' . ( time() + 60 );
	$e = $CLASS::execute( array( 'action' => 'undo', 'change_id' => $e['change_id'] ?? '' ) );
	check( is_wp_error( $e ) && 423 === (int) $e->get_error_data()['status'] && l_staged( $portada ) !== $page, 'L19: deshacer también espera su turno' );
	unset( $GLOBALS['wpdb']->rows[ $row ] );

	// (7) Deshacer deja el árbol idéntico también con separadores entre filas.
	$page = $sec( array( $box( 'fila1', $tw( 'a', $f3 ), $row_dir ), $w( 'SEP', 'spacer', array() ), $box( 'fila2', $tw( 'b', array_slice( $f, 3, 3 ) ), $row_dir ), $w( 'SEP2', 'divider', array() ), $box( 'fila3', $tw( 'c', array_slice( $f, 6, 1 ) ), $row_dir ), $w( 'PIE', 'button', array( 'text' => 'Ver todas' ) ) ) );
	list( $r, $left ) = $conv( $page );
	check( ! is_wp_error( $r ) && array( 'p1h', 'PIE' ) === array_values( array_intersect( $left, array( 'p1h', 'fila1', 'SEP', 'fila2', 'SEP2', 'fila3', 'PIE' ) ) ), 'L19: tres filas con separadores en medio son una sola lista (los separadores de en medio se van con ellas): ' . $said( $r ) );
	$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $page, 'L19: y deshacer deja fila, separador, fila en su orden exacto: ' . t_json( array_column( l_staged( $portada )[0]['elements'] ?? array(), 'id' ) ) );

	// (8) Deshacer no pisa lo que alguien cambió después: de qué fechas, de qué autores, paginación (se niega); ancla, clases y quién la ve (avisa).
	$after = function ( $where, array $set ) use ( $portada, $grid, $tw, $f3, $mcp, $CLASS, $TOOL ) {
		l_reset( $portada, $grid( $tw( 'a', $f3 ) ) );
		$r  = $mcp( array( 'action' => 'convert' ) );
		$au = $GLOBALS['autosaves'][ $portada ][ get_current_user_id() ];
		$t  = l_staged( $portada );
		if ( 'listado' === $where ) {
			$t[0]['elements'][1]['elements'][0]['settings'] = array_merge( $t[0]['elements'][1]['elements'][0]['settings'], $set );
		} else {
			$t[0]['elements'][1]['settings'] = array_merge( $t[0]['elements'][1]['settings'], $set );
		}
		$GLOBALS['meta'][ $au ]['_elementor_data'] = json_encode( $t );
		$card = $CLASS::card_filter( null, $TOOL, array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
		return array( $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ), (string) ( $card['text'] ?? '' ), $t );
	};
	foreach ( array( 'un filtro por fecha' => array( 'posts_select_date' => 'month' ), 'un filtro por autor' => array( 'posts_include' => array( 'terms', 'authors' ), 'posts_include_authors' => array( '3' ) ), 'la paginación' => array( 'pagination_type' => 'numbers' ) ) as $what => $set ) {
		list( $u, $text, $t ) = $after( 'listado', $set );
		check( is_wp_error( $u ) && false !== strpos( $u->get_error_message(), 'Alguien cambió después' ) && l_staged( $portada ) === $t, "L19: si después le pusieron {$what}, deshacer se niega para no perder ese cambio: " . ( is_wp_error( $u ) ? $u->get_error_message() : 'deshizo' ) );
	}
	foreach ( array( 'un ancla' => array( '_element_id' => 'reposteria' ), 'una condición de quién la ve' => array( 'e_display_conditions' => '[{"c":1}]' ), 'una clase propia' => array( 'css_classes' => 'digi-lista-viva digi-lista-viva--grid digi-lista-viva--dentro mia' ) ) as $what => $set ) {
		list( $u, $text ) = $after( 'contenedor', $set );
		check( false !== strpos( $text, 'Ojo: después alguien le retocó a mano' ) && false !== strpos( $text, 'ancla o quién la ve' ), "L19: si después le pusieron {$what}, la tarjeta de deshacer avisa que se pierde: " . $text );
	}
	list( $u, $text ) = $after( 'listado', array( 'posts_select_date' => 'anytime', 'posts_date_before' => '', 'posts_include_authors' => array() ) );
	check( ! is_wp_error( $u ) && false === strpos( $text, 'Ojo' ), 'L19: y los valores de fábrica que el editor escribe al guardar no cuentan como cambio' );

	// (9) Ningún error 4xx de la herramienta sale después de escribir: el chat los cuenta como «no se aplicó nada».
	$page = $grid( $tw( 'a', $f3 ) );
	$bad  = array(
		array( 'action' => 'add', 'layout' => 'x' ), array( 'action' => 'add', 'count' => 40 ), array( 'action' => 'add', 'term' => 'Catering' ), array( 'action' => 'add', 'term' => 'Temporada' ), array( 'action' => 'add', 'term' => 'nadie' ), array( 'action' => 'add', 'after' => 'zzz' ), array( 'action' => 'add', 'replace' => 'zzz' ),
		array( 'action' => 'convert', 'sections' => array( array( 'section' => 'zzz' ) ) ), array( 'action' => 'convert', 'sections' => array( array( 'section' => '' ) ) ), array( 'action' => 'convert', 'plan_seal' => 'otra' ), array( 'action' => 'add', 'plan_seal' => 'otra' ), array( 'action' => 'undo', 'change_id' => 'nada' ), array( 'action' => 'otra' ), array( 'action' => 'add', 'page' => 'no existe' ), array( 'action' => 'add', 'post_id' => 999999 ),
	);
	$wrote = array();
	foreach ( $bad as $in ) {
		l_reset( $portada, $page );
		$GLOBALS['saves'] = array();
		$reg = json_encode( $GLOBALS['options'][ $CLASS::CHANGES ] ?? null );
		$e   = $CLASS::execute( $in + ( isset( $in['page'] ) || isset( $in['change_id'] ) ? array() : array( 'post_id' => $portada ) ) );
		$st  = is_wp_error( $e ) ? (int) ( $e->get_error_data()['status'] ?? 0 ) : 0;
		if ( ! is_wp_error( $e ) || $st < 400 || $st >= 500 || 409 === $st || ! empty( $GLOBALS['saves'] ) || l_staged( $portada ) !== $page || $reg !== json_encode( $GLOBALS['options'][ $CLASS::CHANGES ] ?? null ) || ! Digitalisimo_AI_Assistant_Tools::not_applied( $e ) ) {
			$wrote[] = t_json( $in ) . ' → ' . ( is_wp_error( $e ) ? $e->get_error_code() . ' ' . $st : 'sin error' );
		}
	}
	check( array() === $wrote, 'L19: ' . count( $bad ) . ' errores forzados: todos 4xx (ninguno 409), sin escribir, sin tocar el registro y contados como «no se aplicó nada»: ' . implode( ' · ', $wrote ) );
	$src = file( ( new ReflectionClass( $CLASS ) )->getFileName() );
	foreach ( array( 'apply_add', 'apply_convert', 'undo_now' ) as $method ) {
		$m     = new ReflectionMethod( $CLASS, $method );
		$body  = implode( '', array_slice( $src, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1 ) );
		$at    = strpos( $body, 'self::save(' );
		$after_save = false !== $at ? substr( $body, $at ) : '';
		check( false !== $at && false === strpos( $after_save, 'self::error(' ) && ! preg_match( "/'status' => (?!500\\b)\\d+/", $after_save ), "L19: en {$method}(), después de guardar no sale ningún error 4xx (sólo 500, «no pude confirmar»)" );
	}
	check( ! preg_match( '/, 409 \)|=> 409\b/', implode( '', $src ) ), 'L19: la herramienta no usa 409 (el chat lo cuenta como resultado sin confirmar): lo que sale antes de escribir es 4xx de otro número' );
	$GLOBALS['fail_save'] = true;
	l_reset( $portada, $page );
	$last = function () use ( $CLASS ) { $rows = $CLASS::entries(); $row = end( $rows ); return (string) ( $row['id'] ?? '' ); }; // El registro tiene tope: anotar empuja la fila más vieja; lo que importa es que no quede una nueva.
	$reg  = $last();
	$e    = $CLASS::execute( array( 'action' => 'convert', 'post_id' => $portada ) );
	unset( $GLOBALS['fail_save'] );
	check( is_wp_error( $e ) && 500 === (int) $e->get_error_data()['status'] && ! Digitalisimo_AI_Assistant_Tools::not_applied( $e ) && $reg === $last() && l_staged( $portada ) === $page, 'L19: un guardado que falla es 500 (no se sabe qué quedó) y no deja una copia para deshacer: ' . ( is_wp_error( $e ) ? $e->get_error_code() : 'sin error' ) );
	$e = $CLASS::pointer( new WP_Error( 'elementor_unknown_type', 'x', array( 'status' => 400 ) ), array( 'post_id' => 1, 'xml_structure' => '<e-flexbox><posts/></e-flexbox>' ) );
	check( 0 === strpos( $e->get_error_code(), $CLASS::ERR ) && Digitalisimo_AI_Assistant_Tools::not_applied( $e ), 'L19: el aviso de «usa esta herramienta» sigue siendo un «no se aplicó nada»' );

	// (10) Sólo los widgets de listado mandan aquí: las piezas de una plantilla que llevan «post» o «archive» en el nombre, no.
	$to = function ( $type ) use ( $CLASS ) { return $CLASS::pointer( new WP_Error( 'elementor_v3_not_supported', 'original', array( 'status' => 400 ) ), array( 'widget_type' => $type ) )->get_error_code(); };
	$wrong = array_filter( array( 'theme-post-title', 'post-info', 'post-navigation', 'theme-archive-title', 'theme-post-content', 'post-comments', 'woocommerce-product-archive-description', 'e-collection-loop', 'author-box' ), function ( $type ) use ( $to ) { return 'elementor_v3_not_supported' !== $to( $type ); } );
	$right = array_filter( array( 'posts', 'archive-posts', 'loop-grid', 'loop-carousel', 'portfolio', 'recent-posts', 'wp-widget-recent-posts', 'digitalisimo-posts', 'blog', 'woocommerce-products' ), function ( $type ) use ( $to, $CLASS ) { return $CLASS::ERR . 'use_this' !== $to( $type ); } );
	check( array() === $wrong && array() === $right, 'L19: el título, los datos y la navegación de una entrada conservan su error; los listados mandan a la herramienta: ' . t_json( array( array_values( $wrong ), array_values( $right ) ) ) );

	// (11) Un proceso que murió tras guardar la copia para deshacer: «deshaz lo último» no se queda en ese cambio que no fue.
	l_reset( $portada, $page );
	$ok   = $mcp( array( 'action' => 'convert' ) );
	$rows = $GLOBALS['options'][ $CLASS::CHANGES ];
	$dead = end( $rows );
	$dead['id'] = 'muerto';
	foreach ( $dead['items'] as $k => $x ) { unset( $dead['items'][ $k ]['hash'], $dead['items'][ $k ]['look'] ); $dead['items'][ $k ]['section'] = 'zzz'; }
	$rows[] = $dead;
	$rows[] = array( 'id' => 'muerto2', 'time' => time(), 'user' => get_current_user_id(), 'undone' => 0, 'post' => $portada, 'section' => 'yyy', 'previous' => null );
	$GLOBALS['options'][ $CLASS::CHANGES ] = $rows;
	check( (string) $ok['change_id'] === (string) ( $mcp( array( 'action' => 'options' ) )['ultimo_cambio']['change_id'] ?? '' ), 'L19: el último cambio es el que sí se hizo, no el que quedó a medias' );
	$u = $mcp( array( 'action' => 'undo' ) );
	check( ! is_wp_error( $u ) && l_staged( $portada ) === $page, 'L19: y «deshaz lo último» lo deshace: ' . ( is_wp_error( $u ) ? $u->get_error_message() : 'ok' ) );

	// (12) Publicaciones de una misma categoría bajo un título que no la nombra: pueden ser elegidas a mano; no se cambian solas.
	$page = $grid( $tw( 'a', $f3 ), array(), 'Las favoritas de la casa' );
	list( $r ) = $conv( $page );
	check( $kept( $r, $page, 'parecen elegidas a mano (todas son de «Repostería»)' ), 'L19: sin pedirla, una sección de notas elegidas a mano no se cambia, y se dice de qué categoría son: ' . $said( $r ) );
	list( $r ) = $conv( array_merge( $page, array( $box( 'p2', array( $h( 'p2h', 'Bollería' ), $box( 'g2', $tw( 'b', $b ), $row_dir ) ) ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && 'Las favoritas de la casa' === ( $r['sin_cambiar'][0]['titulo'] ?? '' ) && l_staged( $portada )[0] === $page[0], 'L19: junto a otra que sí, cambia ésa y deja la elegida a mano en sin_cambiar: ' . $said( $r ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Las favoritas de la casa' ) ) ) );
	check( ! is_wp_error( $r ) && array( (string) $reposteria->term_taxonomy_id ) === l_listings( l_staged( $portada )[0] )[0]['settings']['posts_include_term_ids'], 'L19: pedida por su nombre, sí (con la categoría que comparten): ' . $said( $r ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => '*' ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ), 'L19: y pidiendo todas ({section: "*"}), también: ' . $said( $r ) );

	// (13) El listado conserva el color y el peso del título de las tarjetas y su relleno, como ya conserva columnas y tamaño.
	$style = function ( array $card, array $head, array $own ) { foreach ( $card as $i => $c ) { $card[ $i ]['settings'] += $own; $card[ $i ]['elements'][1]['settings'] += $head; } return $card; };
	$pad   = array( 'unit' => 'px', 'top' => '16', 'right' => '18', 'bottom' => '16', 'left' => '18', 'isLinked' => false );
	list( $r ) = $conv( $grid( $style( $tw( 'a', $f3 ), array( 'title_color' => '#6B3E26', 'typography_typography' => 'custom', 'typography_font_weight' => '700', 'typography_font_family' => 'Lora' ), array( 'padding' => $pad, 'background_background' => 'classic', 'background_color' => '#FFFFFF' ) ) ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( 'Lora' === ( $s['cards_title_typography_font_family'] ?? '' ), 'L19: la letra que decía el título de las tarjetas pasa al listado: ' . ( $s['cards_title_typography_font_family'] ?? 'ninguna' ) );
	check( 'cards' === ( $s['_skin'] ?? '' ) && '#6B3E26' === ( $s['cards_title_color'] ?? '' ) && ! isset( $s['__globals__']['cards_title_color'] ) && '700' === ( $s['cards_title_typography_font_weight'] ?? '' ) && 18 === ( $s['cards_card_padding']['size'] ?? 0 ), 'L19: tarjetas con marco: el color fijo del título, su peso y su relleno pasan al listado: ' . t_json( array_intersect_key( $s, array_flip( array( 'cards_title_color', 'cards_title_typography_font_weight', 'cards_card_padding', '__globals__' ) ) ) ) );
	list( $r ) = $conv( $grid( $style( $tw( 'a', $f3 ), array( '__globals__' => array( 'title_color' => 'globals/colors?id=primary' ), 'typography_font_weight' => '600' ), array( 'padding' => $pad ) ) ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( 'classic' === ( $s['_skin'] ?? '' ) && 'globals/colors?id=primary' === ( $s['__globals__']['classic_title_color'] ?? '' ) && ! isset( $s['classic_title_color'] ) && '600' === ( $s['classic_title_typography_font_weight'] ?? '' ) && '18' === ( $s['classic_box_padding']['left'] ?? '' ) && '16' === ( $s['classic_box_padding']['top'] ?? '' ), 'L19: sin marco: el color del sitio por referencia, el peso y el relleno de cada lado: ' . t_json( array_intersect_key( $s, array_flip( array( 'classic_title_color', 'classic_title_typography_font_weight', 'classic_box_padding', '__globals__' ) ) ) ) );
	list( $r ) = $conv( $grid( $tw( 'a', $f3 ) ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( ! isset( $s['classic_title_typography_font_weight'] ) && ! isset( $s['classic_box_padding'] ) && ! isset( $s['__globals__']['classic_title_color'] ), 'L19: y si las tarjetas no decían color, peso ni relleno (y el kit es el de fábrica), el listado usa los del sitio' );
	// Un título clásico sin color propio se ve con el «primario» del sitio (lo de fábrica del constructor para un título):
	// al pasar a lista no cambia de color ni de peso.
	l_kit( array( 'primary' => '#7A4B1E', 'secondary' => '#2F2A25', 'text' => '#3D3A36', 'accent' => '#C4551A' ) );
	$GLOBALS['meta'][9]['_elementor_page_settings']['system_typography'] = array( array( '_id' => 'primary', 'typography_typography' => 'custom', 'typography_font_family' => 'Georgia', 'typography_font_weight' => '700' ) );
	list( $r ) = $conv( $grid( $tw( 'a', $f3 ) ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( 'globals/colors?id=primary' === ( $s['__globals__']['classic_title_color'] ?? '' ) && ! isset( $s['classic_title_color'] ) && '700' === ( $s['classic_title_typography_font_weight'] ?? '' ), 'L19: tarjetas cuyo título no dice color: se veían con el primario del sitio y el listado lo conserva (por referencia), con su peso: ' . t_json( array_intersect_key( $s, array_flip( array( 'classic_title_color', 'classic_title_typography_font_weight', '__globals__' ) ) ) ) );
	$own_look = array_map( function ( $c ) { $c['elements'][1]['settings'] += array( 'title_color' => '', '__globals__' => array( 'title_color' => '' ), 'typography_typography' => 'custom', 'typography_font_size' => array( 'unit' => 'px', 'size' => 19 ) ); return $c; }, $tw( 'a', $f3 ) );
	list( $r ) = $conv( $grid( $own_look ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( 'globals/colors?id=primary' !== ( $s['__globals__']['classic_title_color'] ?? '' ) && ! isset( $s['classic_title_typography_font_weight'] ), 'L19: si la persona le quitó el color del sitio o le puso su propia letra, no se le inventa el primario ni su peso' );
	$GLOBALS['options']['elementor_disable_color_schemes']      = 'yes';
	$GLOBALS['options']['elementor_disable_typography_schemes'] = 'yes';
	list( $r ) = $conv( $grid( $tw( 'a', $f3 ) ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( 'globals/colors?id=primary' !== ( $s['__globals__']['classic_title_color'] ?? '' ) && ! isset( $s['classic_title_typography_font_weight'] ), 'L19: ni en un sitio que apagó los colores y las letras por omisión del constructor' );
	unset( $GLOBALS['options']['elementor_disable_color_schemes'], $GLOBALS['options']['elementor_disable_typography_schemes'] );

	/* ---------------- L20: tercera revisión — fechas, un solo listado por sección, claves y valores comprobados ---------------- */
	// (B1) Un texto corto sólo es «la fecha» si es NADA MÁS que la fecha de la publicación enlazada (publicada o modificada).
	foreach ( array( '12/03/2026', '12 de marzo de 2026', 'Marzo 12, 2026', '12 mar 2026', '12 de marzo del 2026', '2 de abril de 2026', '02 de abril de 2026', 'Jueves 12 de marzo de 2026', 'Thursday, March 12, 2026', '2026-03-12', 'Publicado el 12 de marzo', 'Jueves 12 de marzo', '12 de marzo de 2026 · Repostería', 'Actualizado: 2 de abril de 2026', 'Repostería | 12/03/2026' ) as $written ) {
		list( $r ) = $conv( $grid( $with( function ( $i ) use ( $w, $written ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>' . $written . '</p>' ) ); } ) ) );
		$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
		check( ! is_wp_error( $r ) && array( 'date' ) === ( $s[ ( $s['_skin'] ?? '' ) . '_meta_data' ] ?? null ), "L20: «{$written}» es la fecha de la publicación, escrita de una forma habitual: pasa a ser su fecha: " . $said( $r ) );
	}
	foreach ( array( 'Inscríbete antes del 12 de octubre', '5 de mayo, Auditorio, 18:00 h', 'Hasta el 12 de marzo', '12 de octubre', '12/03/2025', 'Viernes 12 de marzo de 2026', '12 de marzo de 2026 · Auditorio', 'Publicado el 12 de marzo de 2025', '3/12/2026', '03/12/2026' ) as $written ) {
		$page = $grid( $with( function ( $i ) use ( $w, $written ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>' . $written . '</p>' ) ); } ) );
		$GLOBALS['saves'] = array();
		list( $r ) = $conv( $page );
		check( $kept( $r, $page, 'un texto propio («' . $written . '»)' ) && empty( $GLOBALS['saves'] ), "L20: «{$written}» no es la fecha de la publicación (lleva más texto, o es otra fecha): es texto de la persona y la sección queda intacta, con su motivo: " . $said( $r ) );
	}
	$GLOBALS['options']['date_format'] = 'F j, Y'; // En un sitio que escribe el mes primero, 03/12/2026 es el 12 de marzo y 12/03/2026 no.
	list( $r ) = $conv( $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>03/12/2026</p>' ) ); } ) ) );
	$page      = $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>12/03/2026</p>' ) ); } ) );
	list( $r2 ) = $conv( $page );
	check( ! is_wp_error( $r ) && $kept( $r2, $page, 'un texto propio («12/03/2026»)' ), 'L20: una fecha sólo con números se lee en el orden del formato de fecha del sitio (mes primero aquí): ' . $said( $r ) . ' / ' . $said( $r2 ) );
	$GLOBALS['options']['date_format'] = 'j \\d\\e F \\d\\e Y';
	// (7) Un enlace sin comillas es un enlace; interacciones y CSS propio de un elemento atómico; `_title` no cuenta.
	$bare_link = 'Reserva tu lugar para el taller de este mes, con cupo limitado, <a class=cta href=https://boletos.test/x>aquí</a>.';
	$page = $grid( $with( function ( $i ) use ( $w, $bare_link ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>' . $bare_link . '</p>' ) ); } ) );
	list( $r ) = $conv( $page );
	check( $kept( $r, $page, 'no enlazan a publicaciones del sitio' ), 'L20: un <a href=…> sin comillas dentro de un texto es un enlace a otro sitio: la sección queda intacta: ' . $said( $r ) );
	$page = $grid( array_map( function ( $c ) { $c['elements'][1]['settings'] = array( 'title' => "Nota <a href='https://aliado.test/'>con un aliado</a>" ); return $c; }, $tw( 'a', $f3 ) ) );
	list( $r ) = $conv( $page );
	check( $kept( $r, $page, 'no enlazan a publicaciones del sitio' ), 'L20: y con comillas sencillas también: ' . $said( $r ) );
	$b3     = array_slice( $b, 0, 3 );
	$atomic = function ( $change = null ) use ( $w, $atom, $styles, $b3 ) {
		$cards = array( $atom( 'q1', 'At uno', $b3[0] ), $atom( 'q2', 'At dos', $b3[1] ), $atom( 'q3', 'At tres', $b3[2] ) );
		$cards = $change ? array_map( $change, $cards ) : $cards;
		return array( array( 'id' => 'k4', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => $styles( array( 'flex-direction' => 'column' ) ), 'elements' => array( $w( 'k4h', 'e-heading', array( 'title' => array( '$$type' => 'escaped-html', 'value' => 'Bollería' ) ) ), array( 'id' => 'k4g', 'elType' => 'e-flexbox', 'settings' => array(), 'styles' => $styles( array( 'flex-direction' => 'row' ) ), 'elements' => $cards ) ) ) );
	};
	list( $r ) = $conv( $atomic() );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ), 'L20: unas tarjetas atómicas sencillas sí se cambian: ' . $said( $r ) );
	$own = array(
		'interacciones en el título atómico'      => array( function ( $c ) { $c['elements'][1]['interactions'] = array( 'version' => 1, 'items' => array( array( 'trigger' => 'scrollIn', 'animation' => 'fade' ) ) ); return $c; }, 'efectos de movimiento' ),
		'interacciones guardadas como texto'       => array( function ( $c ) { $c['elements'][1]['interactions'] = '{"version":1,"items":[{"trigger":"hover"}]}'; return $c; }, 'efectos de movimiento' ),
		'CSS propio en el estilo del título atómico' => array( function ( $c ) { $c['elements'][1]['styles'] = array( 's1' => array( 'id' => 's1', 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array(), 'custom_css' => array( 'raw' => 'dGV4dC1zaGFkb3c6MCAwIDJweA==' ) ) ) ) ); return $c; }, 'código o clases propias' ),
		'CSS propio en la tarjeta atómica'         => array( function ( $c ) { $c['styles'] = array( 's2' => array( 'id' => 's2', 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array(), 'custom_css' => array( 'raw' => 'b3V0bGluZToxcHggc29saWQ=' ) ) ) ) ); return $c; }, 'código o clases propias' ),
	);
	foreach ( $own as $what => $case ) {
		$page = $atomic( $case[0] );
		list( $r ) = $conv( $page );
		check( $kept( $r, $page, $case[1] ), "L20: con {$what} la sección queda intacta y se dice por qué: " . $said( $r ) );
	}
	$page = $atomic( function ( $c ) { $c['elements'][1]['interactions'] = array( 'version' => 1, 'items' => array() ); $c['elements'][1]['styles'] = array( 's1' => array( 'id' => 's1', 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array(), 'custom_css' => null ) ) ) ); return $c; } );
	list( $r ) = $conv( $page );
	check( ! is_wp_error( $r ), 'L20: unas interacciones vacías o un CSS propio vacío no impiden nada: ' . $said( $r ) );
	list( $r ) = $conv( $grid( array_map( function ( $c ) { $c['elements'][0]['settings']['_title'] = 'Foto de la nota'; $c['elements'][1]['settings']['_title'] = 'Título de la nota'; return $c; }, $tw( 'a', $f3 ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ), 'L20: el nombre de una pieza en el navegador del editor (_title) no es contenido: la sección se cambia: ' . $said( $r ) );

	// (B3) Una clave mal nombrada no se ignora: sin esto, convert cambiaría TODAS las secciones en vez de la pedida.
	$two  = array(
		$box( 'p1', array( $h( 'p1h', 'Repostería' ), $box( 'g1', $tw( 'a', $f3 ), $row_dir ) ) ),
		$box( 'p2', array( $h( 'p2h', 'Bollería' ), $box( 'g2', $tw( 'c', $b3 ), $row_dir ) ) ),
	);
	$no   = function ( array $in, $word ) use ( $two, $portada, $mcp, $CLASS ) {
		l_reset( $portada, $two );
		$GLOBALS['saves'] = array();
		$card = $CLASS::card( array_merge( array( 'post_id' => $portada ), $in ) );
		$r    = $mcp( $in );
		$run  = $CLASS::execute( array_merge( array( 'post_id' => $portada ), $in ) );
		$code = is_wp_error( $r ) ? (int) ( $r->get_error_data()['status'] ?? 0 ) : 0;
		return null === $card && is_wp_error( $r ) && is_wp_error( $run ) && $code >= 400 && $code < 500 && l_staged( $portada ) === $two && empty( $GLOBALS['saves'] ) && false !== strpos( $r->get_error_message(), $word );
	};
	$bad  = array(
		'section en la raíz'                    => array( array( 'action' => 'convert', 'section' => 'Repostería' ), 'dentro de sections: [{"section": "su título"}]' ),
		'term en la raíz'                       => array( array( 'action' => 'convert', 'term' => 'Bollería' ), 'term va dentro de sections' ),
		'title en la raíz'                      => array( array( 'action' => 'convert', 'title' => 'Repostería' ), 'convert no cambia títulos' ),
		'after en la raíz'                      => array( array( 'action' => 'convert', 'after' => 'Repostería' ), 'after es de action add' ),
		'replace en la raíz'                    => array( array( 'action' => 'convert', 'replace' => 'p1' ), 'replace es de action add' ),
		'sections con textos en vez de objetos' => array( array( 'action' => 'convert', 'sections' => array( 'Repostería' ) ), 'sections es una lista de objetos' ),
		'sections con un texto'                 => array( array( 'action' => 'convert', 'sections' => 'Repostería' ), 'sections es una lista de objetos' ),
		'un objeto de sections sin section'     => array( array( 'action' => 'convert', 'sections' => array( array( 'term' => 'Repostería' ) ) ), 'sections es una lista de objetos' ),
		'una clave que no existe en sections'   => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'titulo' => 'Otra' ) ) ), 'valen section, type, term, taxonomy, count, layout y show' ),
		'order dentro de sections'              => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'order' => 'title' ) ) ), 'order y no_repeat van fuera' ),
		'una clave que no existe en la raíz'    => array( array( 'action' => 'convert', 'seccion' => 'Repostería' ), 'No existe el parámetro «seccion». Con action convert valen: post_id, page, sections,' ),
		'una clave que no existe en add'        => array( array( 'action' => 'add', 'categoria' => 'Bollería' ), 'No existe el parámetro «categoria». Con action add valen: post_id, page, type, term,' ),
		'sections en add'                       => array( array( 'action' => 'add', 'sections' => array( array( 'section' => 'Repostería' ) ) ), '«sections» no se usa con action add (es de convert)' ),
		'change_id en add'                      => array( array( 'action' => 'add', 'term' => 'Bollería', 'change_id' => 'abc' ), '«change_id» no se usa con action add (es de undo)' ),
		// (5) Valores que no existen: error con los que valen, nunca «el de siempre» callado.
		'un lugar que no existe'                => array( array( 'action' => 'add', 'term' => 'Bollería', 'position' => 'en medio' ), 'position es start (al principio de la página) o end (al final)' ),
		'algo que no se puede mostrar'          => array( array( 'action' => 'add', 'term' => 'Bollería', 'show' => array( 'foto', 'precio' ) ), 'show admite image, date, category, excerpt y author (el título sale siempre): «precio» no existe' ),
		'un diseño que no existe'               => array( array( 'action' => 'add', 'term' => 'Bollería', 'layout' => 'mosaico' ), 'Ese diseño no existe: usa grid, featured, list o headlines' ),
		'cuántas, con letras'                   => array( array( 'action' => 'add', 'term' => 'Bollería', 'count' => 'muchas' ), 'de 1 a 12' ),
		'un diseño que no existe en sections'   => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'layout' => 'mosaico' ) ) ), 'Ese diseño no existe: usa grid, featured, list o headlines' ),
		'más de doce en sections'               => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'count' => 20 ) ) ), 'de 1 a 12' ),
		'más de doce en convert'                => array( array( 'action' => 'convert', 'count' => 20 ), 'de 1 a 12' ),
		'show que no existe en sections'        => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'show' => array( 'precio' ) ) ) ), '«precio» no existe' ),
		'un orden que no existe en convert'     => array( array( 'action' => 'convert', 'order' => 'lo más leído' ), 'Sólo se ordena por lo que el sitio sabe: recent, updated, title o comments' ),
		'más datos junto a section "*"'         => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => '*', 'layout' => 'list', 'count' => 2 ) ) ), 'Con {"section": "*"} (todas) no van más datos' ),
		'la misma sección dos veces'            => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería' ), array( 'section' => 'reposteria', 'count' => 2 ) ) ), 'está dos veces en sections' ),
		'un term que es una lista'              => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'term' => array( 'Bollería' ) ) ) ), 'term debe ser un texto' ),
		'taxonomy sin term en sections'         => array( array( 'action' => 'convert', 'sections' => array( array( 'section' => 'Repostería', 'taxonomy' => 'post_tag' ) ) ), 'taxonomy sólo sirve junto a term' ),
		'taxonomy sin term en add'              => array( array( 'action' => 'add', 'taxonomy' => 'post_tag' ), 'taxonomy sólo sirve junto a term' ),
		'replace con after'                     => array( array( 'action' => 'add', 'replace' => 'p1', 'after' => 'Bollería' ), 'replace cambia la sección donde está: no la mueve. Quita after' ),
		'replace con position'                  => array( array( 'action' => 'add', 'replace' => 'p1', 'position' => 'start' ), 'replace cambia la sección donde está: no la mueve. Quita position' ),
		'after con position'                    => array( array( 'action' => 'add', 'term' => 'Bollería', 'after' => 'Repostería', 'position' => 'start' ), 'after (después de una sección) o position (start o end), no las dos' ),
		'un replace que no es un identificador' => array( array( 'action' => 'add', 'term' => 'Bollería', 'replace' => '«»' ), 'no es una sección que haya puesto esta herramienta' ),
	);
	foreach ( $bad as $what => $case ) {
		check( $no( $case[0], $case[1] ), "L20: {$what}: error 4xx que dice lo que vale, sin tarjeta y sin cambiar nada (ni por MCP): " . ( is_wp_error( $e = $mcp( $case[0] ) ) ? $e->get_error_message() : 'SE APLICÓ: ' . t_json( array_column( l_staged( $portada ), 'id' ) ) ) );
	}
	list( $r, $left ) = $conv( $two, array( 'sections' => array( array( 'section' => 'Repostería' ) ) ) );
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[1] === $two[1], 'L20: con sections bien escrita se cambia sólo la pedida: ' . $said( $r ) );
	$GLOBALS['digi_sin_esquema'] = true;
	list( $r ) = $conv( $two, array( 'sections' => array( 'section' => 'Bollería' ), 'term' => '', 'after' => '', 'title' => null ) );
	$GLOBALS['digi_sin_esquema'] = false;
	check( ! is_wp_error( $r ) && 1 === count( $r['secciones'] ) && l_staged( $portada )[0] === $two[0], 'L20: un solo objeto en sections se entiende, y las claves de otra acción que llegan vacías no estorban: ' . $said( $r ) );
	// (5) Los sinónimos obvios en español se aceptan.
	list( $r ) = $conv( $two, array( 'sections' => array( array( 'section' => 'Repostería', 'layout' => 'Lista', 'count' => 2, 'show' => array( 'Foto', 'fecha', 'resumen' ) ) ) ) );
	$sx = ! is_wp_error( $r ) ? l_staged( $portada )[0] : array();
	$s  = $sx ? ( l_listings( $sx )[0]['settings'] ?? array() ) : array();
	check( ! is_wp_error( $r ) && false !== strpos( t_json( $sx ), 'digi-lista-viva--list' ) && 2 === ( $s['classic_posts_per_page'] ?? 0 ) && 'left' === ( $s['classic_thumbnail'] ?? '' ) && array( 'date' ) === ( $s['classic_meta_data'] ?? null ) && 'yes' === ( $s['classic_show_excerpt'] ?? '' ), 'L20: en sections, «Lista», «Foto», «fecha» y «resumen» se entienden: ' . $said( $r ) );
	foreach ( array( 'first' => 0, 'principio' => 0, 'Inicio' => 0, 'start' => 0, 'final' => 1, 'last' => 1, 'end' => 1 ) as $where => $at ) {
		l_reset( $portada, array( $box( 'zz1', array( $h( 'zz1h', 'Quiénes somos' ) ) ) ) );
		$r  = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'position' => $where ) );
		$st = l_staged( $portada );
		check( ! is_wp_error( $r ) && 2 === count( $st ) && $r['section_id'] === $st[ $at ]['id'] && 'zz1' === $st[ 1 - $at ]['id'], "L20: position «{$where}» la pone " . ( $at ? 'al final' : 'al principio' ) . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_column( $st, 'id' ) ) ) );
	}
	l_reset( $portada, array() );
	$r = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'layout' => 'grid', 'show' => array( 'foto', 'fecha', 'título' ), 'order' => 'alfabético' ) );
	$s = ! is_wp_error( $r ) ? l_listings( l_staged( $portada )[0] )[0]['settings'] : array();
	check( ! is_wp_error( $r ) && 'cards' === ( $s['_skin'] ?? '' ) && 'top' === ( $s['cards_thumbnail'] ?? '' ) && array( 'date' ) === ( $s['cards_meta_data'] ?? null ) && 'post_title' === ( $s['posts_orderby'] ?? '' ), 'L20: en add, «foto», «fecha» y «alfabético» se entienden (y «título» sale siempre; layout en la raíz lo cierra el esquema): ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s, array_flip( array( '_skin', 'cards_thumbnail', 'cards_meta_data', 'posts_orderby' ) ) ) ) ) );
	$big = array( $box( 'k3', array( $h( 'k3h', 'Repostería' ), $box( 'k3g', $many, array( 'flex_direction' => 'row', 'flex_wrap' => 'wrap' ) ) ) ) );
	list( $r ) = $conv( $big );
	check( ! is_wp_error( $r ) && false !== strpos( t_json( $r['secciones'][0]['avisos'] ?? array() ), 'más tarjetas que el máximo de una lista (doce)' ), 'L20: si había más tarjetas que el máximo, el tope de doce se dice en la respuesta: ' . $said( $r ) );

	// (4) replace sólo cambia lo que se pide: la categoría, el orden, lo que muestra y el título se quedan.
	l_reset( $portada, array() );
	$r0   = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'count' => 4, 'layout' => 'list', 'show' => array( 'image', 'excerpt', 'author' ), 'order' => 'title', 'no_repeat' => true ) );
	$same = function ( $n, $layout = 'list', $shows = true ) use ( $portada, $bolleria ) {
		$sx = l_staged( $portada )[0];
		$s  = l_listings( $sx )[0]['settings'] ?? array();
		$p  = ( $s['_skin'] ?? '' ) . '_';
		return 1 === count( l_listings( $sx ) ) && array( (string) $bolleria->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && $n === ( $s[ $p . 'posts_per_page' ] ?? 0 ) && 'post_title' === ( $s['posts_orderby'] ?? '' ) && 'asc' === ( $s['posts_order'] ?? '' ) && ( $shows ? 'yes' === ( $s[ $p . 'show_excerpt' ] ?? '' ) && array( 'author' ) === ( $s[ $p . 'meta_data' ] ?? null ) : '' === ( $s[ $p . 'show_excerpt' ] ?? '' ) && array( 'date' ) === ( $s[ $p . 'meta_data' ] ?? null ) ) && 'none' !== ( $s[ $p . 'thumbnail' ] ?? 'none' ) && 'yes' === ( $s['posts_avoid_duplicates'] ?? '' ) && 'Bollería' === ( l_heading( $sx )['settings']['title'] ?? '' ) && false !== strpos( (string) $sx['settings']['css_classes'], 'digi-lista-viva--' . $layout );
	};
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'] ?? '', 'count' => 2 );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	check( ! is_wp_error( $r0 ) && ! is_wp_error( $r ) && $same( 2 ) && false !== strpos( (string) $r['muestra'], '«Bollería»' ) && false === strpos( (string) ( $card['text'] ?? '' ), 'título' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'dos entradas de «Bollería»' ), 'L20: replace con sólo count conserva la categoría, el orden, lo que muestra, que no repite y el título: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['muestra'] . ' / ' . ( $card['text'] ?? '' ) ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'] ?? '', 'layout' => 'grid' ) );
	check( ! is_wp_error( $r ) && $same( 2, 'grid', true ), 'L20: replace con sólo layout también, y lo que mostraba (foto, resumen y autor) pasa al diseño nuevo: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['muestra'] ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'] ?? '', 'count' => 3, 'term' => '' ) );
	check( ! is_wp_error( $r ) && $same( 3, 'grid', true ), 'L20: y un term vacío no es «todo el sitio»: la categoría se queda' );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'] ?? '', 'term' => '*' );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$sx   = l_staged( $portada )[0] ?? array();
	$s    = l_listings( $sx )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && ! isset( $s['posts_include_term_ids'] ) && 3 === ( $s['cards_posts_per_page'] ?? 0 ) && 'post_title' === ( $s['posts_orderby'] ?? '' ) && 'Lo más reciente' === ( l_heading( $sx )['settings']['title'] ?? '' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Su título pasa a ser «Lo más reciente»' ), 'L20: term "*" la pasa a todo el sitio (lo demás se queda) y su título de fábrica la sigue: ' . ( is_wp_error( $r ) ? $r->get_error_message() : ( $card['text'] ?? '' ) ) );
	check( false !== strpos( $CLASS::HOW_TO['add'], 'sólo lo que pidas' ) && false !== strpos( $CLASS::HOW_TO['add'], 'también su categoría (term "*": todo el sitio)' ) && false === strpos( $CLASS::HOW_TO['add'], 'sólo su listado' ), 'L20: y como_usar lo explica así' );

	// (B2) replace nunca quita un elemento: con más de un listado en la sección no se cambia nada.
	$crowd = function ( $change ) use ( $portada, $mcp, $CLASS, $w ) {
		l_reset( $portada, array() );
		$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
		$t  = $change( l_staged( $portada ) );
		l_reset( $portada, $t );
		$GLOBALS['saves'] = array();
		$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Bollería', 'replace' => $r0['section_id'] );
		$card = $CLASS::card( $in );
		$r    = $mcp( $in );
		return array( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_crowded' === $r->get_error_code() && 422 === (int) $r->get_error_data()['status'] && null === $card && l_staged( $portada ) === $t && empty( $GLOBALS['saves'] ), is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ: ' . t_json( array_map( function ( $l ) { return $l['id']; }, l_listings( l_staged( $portada )[0] ) ) ) );
	};
	$other = function ( array $t ) { $twin = l_listings( $t[0] )[0]; $twin['id'] = 'OTROLISTADO'; $twin['settings']['posts_include_term_ids'] = array( '999' ); return $twin; };
	list( $ok, $msg ) = $crowd( function ( $t ) use ( $other ) { $t[0]['elements'][] = $other( $t ); return $t; } );
	check( $ok, 'L20: con un segundo listado en la sección, replace no cambia nada y no borra el otro (crowded, 422, sin tarjeta): ' . $msg );
	list( $ok, $msg ) = $crowd( function ( $t ) use ( $other, $box, $w ) { $t[0]['elements'][] = $box( 'MICAJA', array( $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) ), $other( $t ) ) ); return $t; } );
	check( $ok, 'L20: ni si el otro listado está dentro de un contenedor que la persona agregó: ' . $msg );
	list( $ok, $msg ) = $crowd( function ( $t ) { $t[0]['elements'] = array( $t[0]['elements'][0] ); return $t; } );
	check( ! $ok && false !== strpos( $msg, 'no es una sección' ), 'L20: una sección que ya no tiene listado no es de la herramienta: ' . $msg );
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'featured' ) );
	$t  = l_staged( $portada );
	$t[0]['elements'][] = $other( $t );
	l_reset( $portada, $t );
	$r  = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'replace' => $r0['section_id'] ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_crowded' === $r->get_error_code() && l_staged( $portada ) === $t, 'L20: tampoco en una «destacada» (dos listados suyos) a la que le agregaron un tercero: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );
	// La comprobación final: tras un replace, quitando el listado y el título de la herramienta, la sección es la de antes.
	$rest = function ( array $node ) use ( &$rest ) {
		$out = array();
		foreach ( $node['elements'] ?? array() as $kid ) {
			if ( 'digitalisimo-posts' === ( $kid['widgetType'] ?? '' ) ) { $out[] = '#'; continue; }
			if ( 'heading' === ( $kid['widgetType'] ?? '' ) && false !== strpos( (string) ( $kid['settings']['_css_classes'] ?? '' ), 'digi-lista-viva__titulo' ) ) { continue; }
			$out[] = $rest( $kid );
		}
		$node['elements'] = $out;
		return $node;
	};
	// (6) El título: sólo el que puso la herramienta (lleva su marca), esté donde esté; el de la persona no se toca.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t  = l_staged( $portada );
	check( false !== strpos( (string) ( $t[0]['elements'][0]['settings']['_css_classes'] ?? '' ), 'digi-lista-viva__titulo' ), 'L20: el título que pone la herramienta lleva su marca' );
	// La persona metió el listado en un contenedor con un botón y puso un encabezado suyo arriba del de la herramienta.
	$t[0]['elements'] = array( $h( 'MITITULO', 'Bienvenidos a la panadería' ), $t[0]['elements'][0], $box( 'MICAJA', array( $t[0]['elements'][1], $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) ) ), array( 'flex_direction' => 'row' ) ) );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Bollería', 'replace' => $r0['section_id'] );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$now  = l_staged( $portada );
	$hs   = array_map( function ( $el ) { return $el['settings']['title'] ?? ''; }, array_values( array_filter( $now[0]['elements'] ?? array(), function ( $el ) { return 'heading' === ( $el['widgetType'] ?? '' ); } ) ) );
	check( ! is_wp_error( $r ) && array( 'Bienvenidos a la panadería', 'Bollería' ) === $hs && 3 === count( $now[0]['elements'] ) && array( 'digitalisimo-posts', 'button' ) === array_column( $now[0]['elements'][2]['elements'], 'widgetType' ) && array( (string) $bolleria->term_taxonomy_id ) === ( l_listings( $now[0] )[0]['settings']['posts_include_term_ids'] ?? null ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Su título pasa a ser «Bollería»' ), 'L20: en una sección reacomodada cambia el título de la herramienta (ni se duplica ni se queda el viejo) y el encabezado de la persona sigue igual: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $hs ) ) );
	check( ! is_wp_error( $r ) && $rest( $now[0] ) === $rest( $t[0] ), 'L20: y fuera del listado y de ese título, la sección quedó idéntica' );
	// La persona cambió el encabezado de la herramienta por uno suyo: ya no se sabe cuál es, no se toca ninguno y se dice.
	$t = $now;
	$t[0]['elements'] = array( $h( 'MITITULO', 'Lo nuestro' ), $t[0]['elements'][2] );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería', 'title' => 'Del día', 'replace' => $r0['section_id'] );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$now  = l_staged( $portada );
	check( ! is_wp_error( $r ) && $t[0]['elements'][0] === $now[0]['elements'][0] && 2 === count( $now[0]['elements'] ) && false === strpos( t_json( $now ), 'Del día' ) && ! empty( $r['titulo_sin_cambiar'] ) && false !== strpos( (string) $r['nota'], 'no es el que puso esta herramienta' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'El título de esa sección se quedó como está' ) && false === strpos( (string) ( $card['text'] ?? '' ), 'pasa a ser' ), 'L20: si el título ya no es el de la herramienta, no se toca ni se agrega otro, y la tarjeta y la respuesta lo dicen: ' . ( is_wp_error( $r ) ? $r->get_error_message() : ( $card['text'] ?? '' ) ) );
	$r = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'replace' => $r0['section_id'] ) );
	check( ! is_wp_error( $r ) && 'Lo nuestro' === ( l_staged( $portada )[0]['elements'][0]['settings']['title'] ?? '' ) && ! empty( $r['titulo_sin_cambiar'] ), 'L20: tampoco al cambiar sólo de categoría, y se dice' );
	// Sin ningún encabezado y con un título pedido: se pone el de la herramienta, sobre su listado.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'title' => '' ) );
	$t  = l_staged( $portada );
	$t[0]['elements'] = array( $box( 'MICAJA', array( $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) ), $t[0]['elements'][0] ) ) );
	l_reset( $portada, $t );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'title' => 'Del día' ) );
	$now = l_staged( $portada );
	$in  = $now[0]['elements'][0]['elements'] ?? array();
	check( ! is_wp_error( $r ) && array( 'button', 'heading', 'digitalisimo-posts' ) === array_column( $in, 'widgetType' ) && 'Del día' === $in[1]['settings']['title'] && false !== strpos( (string) $in[1]['settings']['_css_classes'], 'digi-lista-viva__titulo' ) && empty( $r['titulo_sin_cambiar'] ) && $rest( $now[0] ) === $rest( $t[0] ), 'L20: a una sección sin título se le pone el pedido justo sobre su listado, con su marca: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_column( $in, 'widgetType' ) ) ) );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'title' => '' ) );
	check( ! is_wp_error( $r ) && array( 'button', 'digitalisimo-posts' ) === array_column( l_staged( $portada )[0]['elements'][0]['elements'] ?? array(), 'widgetType' ), 'L20: y con title "" se quita ese, y sólo ese' );
	// La «destacada» sin título de una sección clásica (la sección misma lleva las dos columnas): también ahí replace
	// sólo cambia ajustes de sus dos listados; pasarla a un solo listado sería rearmarla.
	$refit = new ReflectionMethod( $CLASS, 'refit' );
	if ( PHP_VERSION_ID < 80100 ) { $refit->setAccessible( true ); }
	$spec  = array( 'type' => 'post', 'term' => (int) $reposteria->term_taxonomy_id, 'taxonomy' => 'category', 'badge' => 'category', 'count' => 4, 'layout' => 'featured', 'show' => array( 'image', 'date', 'excerpt' ), 'title' => '', 'order' => 'recent', 'no_repeat' => false, 'container' => false, 'width' => 800, 'exclude' => array(), 'bare' => true, 'parent' => 'column', 'parent_inner' => false, 'own_width' => 0, 'keep' => array() );
	$feat  = $CLASS::build( $spec, $CLASS::palette() );
	$feat['settings']['background_color']                  = '#FFF8F0';
	$feat['elements'][0]['settings']['_element_id']        = 'columna-grande';
	$feat['elements'][0]['elements'][]                     = $w( 'MIBOTON', 'button', array( 'text' => 'Ver todas' ) );
	$six   = $CLASS::build( array_merge( $spec, array( 'count' => 6 ) ), $CLASS::palette() );
	$title = null;
	$note  = '';
	$told  = '';
	$out   = $refit->invokeArgs( null, array( $feat, $six, array_merge( $spec, array( 'count' => 6 ) ), array( 'count' => 6 ), 'Repostería', &$title, &$note, &$told ) );
	$only  = function ( array $node ) use ( &$only ) { if ( 'digitalisimo-posts' === ( $node['widgetType'] ?? '' ) ) { $node['settings'] = array(); } foreach ( $node['elements'] ?? array() as $i => $kid ) { $node['elements'][ $i ] = $only( $kid ); } return $node; };
	check( 'section' === $feat['elType'] && 2 === count( l_listings( $feat ) ) && ! is_wp_error( $out ) && $only( $out ) === $only( $feat ) && 5 === ( l_listings( $out )[1]['settings']['classic_posts_per_page'] ?? 0 ) && 1 === ( l_listings( $out )[0]['settings']['classic_posts_per_page'] ?? 0 ), 'L20: en una «destacada» clásica sin título (la sección es su bloque) «ahora seis» sólo cambia ajustes de sus dos listados: la sección, sus columnas, su ancla y el botón que le pusieron quedan idénticos: ' . ( is_wp_error( $out ) ? $out->get_error_message() : 'ok' ) );
	$list  = $CLASS::build( array_merge( $spec, array( 'layout' => 'list' ) ), $CLASS::palette() );
	$out   = $refit->invokeArgs( null, array( $feat, $list, array_merge( $spec, array( 'layout' => 'list' ) ), array( 'layout' => 'list' ), 'Repostería', &$title, &$note, &$told ) );
	check( is_wp_error( $out ) && 'digitalisimo_ia_dynamic_list_restructure' === $out->get_error_code(), 'L20: y pasarla a lista sería rearmarla: error, sin tocar nada' );

	// ---- Lo que encontró la revisión propia de 0fbca19a: replace no pierde nada de la persona ni cambia lo que no se pidió ----
	// Una «destacada» a la que le pusieron un cartel dentro de su bloque y un ancla y un color a un listado: «ahora cinco»
	// pone al día sus dos listados en su lugar; no rehace el bloque.
	$deep = function ( array $t ) use ( $box ) {
		$t[0]['elements'][1]['elements'][] = $box( 'MICARTEL', array(), array( 'background_background' => 'classic', 'background_image' => array( 'url' => 'https://sitio.test/cartel.jpg', 'id' => 9 ), 'link' => array( 'url' => 'https://sitio.test/promo/' ) ) );
		$t[0]['elements'][1]['elements'][0]['elements'][0]['settings']['_element_id']         = 'la-grande';
		$t[0]['elements'][1]['elements'][0]['elements'][0]['settings']['classic_title_color'] = '#AA0000';
		$t[0]['elements'][1]['elements'][1]['settings']['background_color']                   = '#FFF8F0';
		return $t;
	};
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'featured' ) );
	$t  = $deep( l_staged( $portada ) );
	l_reset( $portada, $t );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'count' => 5 ) );
	$now = l_staged( $portada );
	$ls  = ! is_wp_error( $r ) ? l_listings( $now[0] ) : array();
	$blank = function ( array $node ) use ( &$blank ) { if ( 'digitalisimo-posts' === ( $node['widgetType'] ?? '' ) ) { $node['settings'] = array(); } foreach ( $node['elements'] ?? array() as $i => $kid ) { $node['elements'][ $i ] = $blank( $kid ); } return $node; };
	check( ! is_wp_error( $r ) && 2 === count( $ls ) && 1 === $ls[0]['settings']['classic_posts_per_page'] && 4 === $ls[1]['settings']['classic_posts_per_page'] && 'la-grande' === ( $ls[0]['settings']['_element_id'] ?? '' ) && '#AA0000' === ( $ls[0]['settings']['classic_title_color'] ?? '' ) && $blank( $now[0] ) === $blank( $t[0] ), 'L20: en una «destacada», «ahora cinco» pone al día sus dos listados donde están: el cartel que le agregaron dentro, el ancla, el fondo y el color retocado siguen: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_column( $now[0]['elements'][1]['elements'], 'id' ) ) ) );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'layout' => 'list' );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_restructure' === $r->get_error_code() && 422 === (int) $r->get_error_data()['status'] && null === $card && l_staged( $portada ) === $t && false !== strpos( $r->get_error_message(), 'sería rearmarla' ), 'L20: y pasarla a otro diseño sería rearmar la sección (se llevaría el cartel): no se cambia nada y se dice cómo hacerlo: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );
	l_reset( $portada, array() );
	$r0  = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'featured' ) );
	$t   = l_staged( $portada );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'list' ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_restructure' === $r->get_error_code() && l_staged( $portada ) === $t, 'L20: tampoco una «destacada» intacta pasa a lista con replace: nunca rearma el árbol: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );
	l_reset( $portada, array() );
	$r0  = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'list' ) );
	$t   = l_staged( $portada );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'featured' ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_restructure' === $r->get_error_code() && l_staged( $portada ) === $t, 'L20: ni una lista a «destacada»' );
	$r   = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'headlines' ) );
	$now = l_staged( $portada );
	$s   = l_listings( $now[0] )[0]['settings'] ?? array();
	$only_s = function ( array $node ) use ( &$only_s ) { if ( 'digitalisimo-posts' === ( $node['widgetType'] ?? '' ) ) { $node['settings'] = array(); } foreach ( $node['elements'] ?? array() as $i => $kid ) { $node['elements'][ $i ] = $only_s( $kid ); } return $node; };
	check( ! is_wp_error( $r ) && 'none' === ( $s['classic_thumbnail'] ?? '' ) && 4 === ( $s['classic_posts_per_page'] ?? 0 ) && $t[0]['elements'][1]['id'] === $now[0]['elements'][1]['id'] && str_replace( '--list', '--headlines', json_encode( $only_s( $t[0] ) ) ) === json_encode( $only_s( $now[0] ) ), 'L20: de lista a titulares es un cambio de ajustes del mismo listado: el árbol queda idéntico salvo esos ajustes: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'ok' ) );
	// Un listado al que la persona le afinó la consulta en el editor: replace sólo escribe lo que se pide.
	l_reset( $portada, array() );
	$r0   = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t    = l_staged( $portada );
	$mine = array( 'posts_include' => array( 'terms', 'authors' ), 'posts_include_term_ids' => array( (string) $reposteria->term_taxonomy_id, (string) $tempo->term_taxonomy_id ), 'posts_include_authors' => array( '1' ), 'posts_exclude' => array( 'manual_selection' ), 'posts_exclude_ids' => array( '77' ), 'posts_offset' => 2, 'posts_select_date' => 'month', 'pagination_type' => 'numbers', 'posts_order' => 'asc', 'cards_show_read_more' => 'yes', 'cards_title_tag' => 'h2', '_element_id' => 'mis-notas', '_margin' => array( 'unit' => 'px', 'top' => '40' ) );
	$t[0]['elements'][1]['settings'] = array_merge( $t[0]['elements'][1]['settings'], $mine );
	l_reset( $portada, $t );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'count' => 6 ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'count' => 6 ) );
	$s    = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'Sigue mostrando sus dos categorías («Repostería» y «Temporada»)' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Lo que le pusieron a mano sigue igual: el filtro por autor, el filtro por fechas, sus exclusiones, el desplazamiento y la paginación.' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Del listado sólo cambia cuántas muestra. Lo demás de la sección queda como está.' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'lo más antiguo primero' ) && ! is_wp_error( $r ) && false !== strpos( (string) $r['nota'], 'Sigue mostrando sus dos categorías' ), 'L20: y la tarjeta dice qué cambia (cuántas), que sus dos categorías y sus demás filtros siguen, y su orden real (ascendente: lo más antiguo primero): ' . ( $card['text'] ?? '' ) );
	check( ! is_wp_error( $r ) && 6 === ( $s['cards_posts_per_page'] ?? 0 ) && $mine == array_intersect_key( $s, $mine ) && array_diff_key( $t[0]['elements'][1]['settings'], array( 'cards_posts_per_page' => 1 ) ) == array_diff_key( $s, array( 'cards_posts_per_page' => 1 ) ), 'L20: «ahora seis» sólo cambia cuántas: la segunda categoría, el autor, la exclusión, el desplazamiento, las fechas, la paginación, el orden y el «leer más» que le pusieron siguen: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array( array_diff_assoc( array_map( 'json_encode', $t[0]['elements'][1]['settings'] ), array_map( 'json_encode', $s ) ), array_diff_assoc( array_map( 'json_encode', $s ), array_map( 'json_encode', $t[0]['elements'][1]['settings'] ) ) ) ) ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'title' => 'Del día' ) );
	$s2   = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && $s == $s2 && 'Del día' === ( l_heading( l_staged( $portada )[0] )['settings']['title'] ?? '' ), 'L20: y pedir sólo otro título no toca el listado' );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'term' => 'Bollería', 'order' => 'title', 'show' => array() ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'Ese listado mostraba dos categorías («Repostería» y «Temporada»): se sustituyen por la que se pide' ), 'L20: al pedir otra categoría donde había dos, la tarjeta dice exactamente qué se sustituye: ' . ( $card['text'] ?? '' ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'term' => 'Bollería', 'order' => 'title', 'show' => array() ) );
	$s2   = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && array( 'authors', 'terms' ) == array_values( $s2['posts_include'] ?? array() ) + array() && in_array( 'authors', $s2['posts_include'] ?? array(), true ) && array( (string) $bolleria->term_taxonomy_id ) === ( $s2['posts_include_term_ids'] ?? null ) && array( '1' ) === ( $s2['posts_include_authors'] ?? null ) && 'post_title' === ( $s2['posts_orderby'] ?? '' ) && 'top' === ( $s2['cards_thumbnail'] ?? '' ) && array( 'date' ) === ( $s2['cards_meta_data'] ?? null ) && array( '77' ) === ( $s2['posts_exclude_ids'] ?? null ) && 'numbers' === ( $s2['pagination_type'] ?? '' ), 'L20: con otra categoría y otro orden cambian ésos; el filtro por autor y lo demás siguen, y un show vacío no quita la foto ni la fecha: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s2, array_flip( array( 'posts_include', 'posts_include_term_ids', 'posts_orderby', 'cards_thumbnail', 'cards_meta_data' ) ) ) ) ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'list' ) );
	$s2   = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && 'classic' === ( $s2['_skin'] ?? '' ) && 'mis-notas' === ( $s2['_element_id'] ?? '' ) && array( 'unit' => 'px', 'top' => '40' ) === ( $s2['_margin'] ?? null ) && array( '1' ) === ( $s2['posts_include_authors'] ?? null ) && array( '77' ) === ( $s2['posts_exclude_ids'] ?? null ) && 2 === ( $s2['posts_offset'] ?? 0 ) && 'numbers' === ( $s2['pagination_type'] ?? '' ) && array( (string) $bolleria->term_taxonomy_id ) === ( $s2['posts_include_term_ids'] ?? null ) && 6 === ( $s2['classic_posts_per_page'] ?? 0 ), 'L20: al pedirle otro diseño el listado sigue siendo el suyo: su ancla, su margen y los filtros de su consulta no se pierden: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s2, array_flip( array( '_skin', '_element_id', 'posts_include_authors', 'posts_offset', 'pagination_type' ) ) ) ) ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'featured' ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_restructure' === $r->get_error_code(), 'L20: y a «destacada» no pasa: sería rearmar la sección: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );
	// Lo que el editor quita al guardar vale lo de fábrica (resumen y categoría SÍ salen): al cambiar de diseño no se pierden.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'show' => array( 'image', 'date', 'category', 'excerpt' ) ) );
	$t  = l_staged( $portada );
	unset( $t[0]['elements'][1]['settings']['cards_show_excerpt'], $t[0]['elements'][1]['settings']['cards_show_badge'] );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'count' => 3 );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$s    = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'con foto, fecha, categoría y resumen' ) && ! array_key_exists( 'cards_show_excerpt', $s ) && ! array_key_exists( 'cards_show_badge', $s ) && 3 === ( $s['cards_posts_per_page'] ?? 0 ), 'L20: tras un guardado del editor (sin las claves que valen lo de fábrica) la tarjeta sigue diciendo que salen el resumen y la categoría, y no se escriben: ' . ( $card['text'] ?? '' ) );
	// De titulares a tarjetas: los titulares no llevan foto por su diseño, no porque alguien la quitara.
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'headlines' ) );
	$r  = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'layout' => 'grid' ) );
	$s  = l_listings( l_staged( $portada )[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && 'top' === ( $s[ ( $s['_skin'] ?? '' ) . '_thumbnail' ] ?? '' ) && array( 'date' ) === ( $s[ ( $s['_skin'] ?? '' ) . '_meta_data' ] ?? null ), 'L20: de titulares a tarjetas sin pedir show, las tarjetas muestran lo de su diseño (foto y fecha), no «sin foto»' );
	// Una categoría que ya no existe no se vuelve «todo el sitio» callada.
	$t = l_staged( $portada );
	$t[0]['elements'][1]['settings']['posts_include_term_ids'] = array( '99999' );
	l_reset( $portada, $t );
	$r = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'count' => 3 ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_term_gone' === $r->get_error_code() && 422 === (int) $r->get_error_data()['status'] && l_staged( $portada ) === $t, 'L20: si la categoría de la sección ya no existe, se pide cuál va (no pasa a todo el sitio): ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );
	$r = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'count' => 3, 'term' => 'Bollería' ) );
	check( ! is_wp_error( $r ) && array( (string) $bolleria->term_taxonomy_id ) === ( l_listings( l_staged( $portada )[0] )[0]['settings']['posts_include_term_ids'] ?? null ), 'L20: y diciéndola, se cambia' );
	// Un listado que la persona metió en unas pestañas: esa frontera no se cruza (antes respondía «ok» sin cambiarlo).
	l_reset( $portada, array() );
	$r0 = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t  = l_staged( $portada );
	$t[0]['elements'][1] = $tabs( 'MISPESTANAS', 'nested-tabs', array( $box( 'tab1', array( $t[0]['elements'][1] ) ) ) );
	l_reset( $portada, $t );
	$r  = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'term' => 'Bollería', 'count' => 2 ) );
	$now = l_staged( $portada );
	$s   = l_listings( $now[0] )[0]['settings'] ?? array();
	check( ! is_wp_error( $r ) && array( (string) $bolleria->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && 2 === ( $s['cards_posts_per_page'] ?? 0 ) && 'nested-tabs' === ( $now[0]['elements'][1]['widgetType'] ?? '' ) && $only_s( $now[0]['elements'][1] ) === $only_s( $t[0]['elements'][1] ) && 'Bollería' === ( $now[0]['elements'][0]['settings']['title'] ?? '' ), 'L20: un listado que metieron en unas pestañas se cambia donde está (sólo sus ajustes; las pestañas quedan idénticas): nunca «ok» sin que el listado quede como se dijo: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['muestra'] ) );
	// Interacciones en el contenedor de la rejilla atómica, y un texto con precio que es más que el precio.
	$page = $atomic();
	$page[0]['elements'][1]['interactions'] = array( 'version' => 1, 'items' => array( array( 'trigger' => 'scrollIn', 'animation' => 'fade' ) ) );
	list( $r ) = $conv( $page );
	check( is_wp_error( $r ) && l_staged( $portada ) === $page, 'L20: con interacciones en el contenedor de las tarjetas atómicas la sección queda intacta: ' . $said( $r ) );
	$page = $grid( $with( function ( $i ) use ( $w ) { return $w( "x$i", 'text-editor', array( 'editor' => '<p>Inscríbete por $500 antes del día 12</p>' ) ); } ) );
	list( $r ) = $conv( $page, array( 'sections' => array( array( 'section' => 'Repostería' ) ) ) );
	check( $kept( $r, $page, 'un texto propio («Inscríbete por $500 antes del día 12»)' ), 'L20: un texto que lleva un precio y algo más no es «un precio»: es texto de la persona, también pidiendo la sección: ' . $said( $r ) );

	// ---- L21: la guardia de replace (revisión de 03e72d3f). Clave por clave, sólo cambia lo que toca a lo que de verdad
	// cambia o a una consecuencia que la tarjeta nombra; un parámetro que repite lo que hay no cambia nada. ----
	$lset = function () use ( $portada ) { return l_listings( l_staged( $portada )[0] ?? array() )[0]['settings'] ?? array(); };
	$keyd = function ( array $a, array $b ) { $ja = array_map( 'json_encode', $a ); $jb = array_map( 'json_encode', $b ); $out = array_keys( array_diff_assoc( $ja, $jb ) + array_diff_assoc( $jb, $ja ) ); sort( $out ); return $out; };
	// (P1) De tarjetas a lista cambia la piel: lo que la persona le puso pasa a la clave equivalente; lo que no tiene
	// equivalente, la tarjeta lo nombra. Lo que puso la herramienta sigue al diseño nuevo.
	l_reset( $portada, array() );
	$ra    = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'list', 'show' => array( 'image', 'date' ) ) );
	$alist = $lset();
	l_reset( $portada, array() );
	$r0    = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t     = l_staged( $portada );
	$in    = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'layout' => 'list' );
	$card  = $CLASS::card( $in );
	$r     = $mcp( $in );
	check( ! is_wp_error( $ra ) && ! is_wp_error( $r ) && $lset() == $alist && false === strpos( (string) ( $card['text'] ?? '' ), 'se pierde' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Del listado sólo cambia el diseño (' ), 'L21: una sección de tarjetas tal como la dejó la herramienta, pasada a lista, queda con los mismos ajustes que una lista recién puesta (lo suyo sigue al diseño) y no se pierde nada: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $lset(), $alist ) ) . ' / ' . ( $card['text'] ?? '' ) ) );
	$own   = array( 'cards_show_read_more' => 'yes', 'cards_read_more_text' => 'Leer la nota', 'cards_title_color' => '#AA0000', 'cards_title_typography_font_size' => array( 'unit' => 'px', 'size' => 26 ), 'cards_title_typography_font_weight' => '800', 'cards_meta_data' => array( 'date', 'comments' ), 'cards_card_bg_color' => '#FFF8F0' );
	$t[0]['elements'][1]['settings'] = array_merge( $t[0]['elements'][1]['settings'], $own );
	$t[0]['elements'][1]['settings']['__globals__']['cards_title_color'] = ''; // El editor suelta el color global al elegir uno propio.
	l_reset( $portada, $t );
	$card  = $CLASS::card( $in );
	$r     = $mcp( $in );
	$s     = $lset();
	check( ! is_wp_error( $r ) && 'classic' === ( $s['_skin'] ?? '' ) && 'yes' === ( $s['classic_show_read_more'] ?? '' ) && 'Leer la nota' === ( $s['classic_read_more_text'] ?? '' ) && '#AA0000' === ( $s['classic_title_color'] ?? '' ) && '' === ( $s['__globals__']['classic_title_color'] ?? 'x' ) && array( 'unit' => 'px', 'size' => 26 ) === ( $s['classic_title_typography_font_size'] ?? null ) && '800' === ( $s['classic_title_typography_font_weight'] ?? '' ) && array( 'date', 'comments' ) === ( $s['classic_meta_data'] ?? null ) && ! preg_grep( '/^cards_/', array_keys( $s ) ) && 'left' === ( $s['classic_thumbnail'] ?? '' ), 'L21: de tarjetas a lista, el «leer más» y su texto, el color, el tamaño y el peso del título y los comentarios junto a la fecha que le pusieron pasan a la piel nueva: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s, array_flip( array( '_skin', 'classic_show_read_more', 'classic_read_more_text', 'classic_title_color', 'classic_title_typography_font_size', 'classic_title_typography_font_weight', 'classic_meta_data' ) ) ) ) ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'Con el diseño nuevo se pierde: el marco de las tarjetas que le retocaron' ) && ! is_wp_error( $r ) && false !== strpos( (string) $r['nota'], 'se pierde: el marco de las tarjetas' ), 'L21: y lo que no tiene equivalente (el fondo que le puso a las tarjetas) lo nombra la tarjeta y la respuesta: ' . ( $card['text'] ?? '' ) );
	$in    = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'layout' => 'grid' );
	$card  = $CLASS::card( $in );
	$r     = $mcp( $in );
	$s     = $lset();
	check( ! is_wp_error( $r ) && 'cards' === ( $s['_skin'] ?? '' ) && 'yes' === ( $s['cards_show_read_more'] ?? '' ) && 'Leer la nota' === ( $s['cards_read_more_text'] ?? '' ) && '#AA0000' === ( $s['cards_title_color'] ?? '' ) && array( 'unit' => 'px', 'size' => 26 ) === ( $s['cards_title_typography_font_size'] ?? null ) && array( 'date', 'comments' ) === ( $s['cards_meta_data'] ?? null ) && ! preg_grep( '/^classic_/', array_keys( $s ) ) && false === strpos( (string) ( $card['text'] ?? '' ), 'se pierde' ), 'L21: y de vuelta a tarjetas también (sin nada que perder esta vez): ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $s, $t[0]['elements'][1]['settings'] ) ) ) );

	// (P2, P3) Un parámetro que repite lo que el listado ya tiene no cambia nada, ni arrastra otra cosa.
	l_reset( $portada, array() );
	$r0   = $mcp( array( 'action' => 'add', 'term' => 'Bollería', 'count' => 4, 'layout' => 'list', 'show' => array( 'image', 'excerpt', 'author' ), 'order' => 'title', 'no_repeat' => true ) );
	$t    = l_staged( $portada );
	$mine = array( 'posts_include' => array( 'terms', 'authors' ), 'posts_include_authors' => array( '1' ), 'posts_exclude' => array( 'terms', 'manual_selection' ), 'posts_exclude_term_ids' => array( (string) $tempo->term_taxonomy_id ), 'posts_exclude_ids' => array( '77' ), 'posts_offset' => 2, 'posts_select_date' => 'month', 'pagination_type' => 'numbers', 'classic_show_read_more' => 'yes', '_element_id' => 'mis-notas' );
	$t[0]['elements'][1]['settings'] = array_merge( $t[0]['elements'][1]['settings'], $mine );
	l_reset( $portada, $t );
	$all  = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'type' => 'post', 'term' => 'Bollería', 'taxonomy' => 'category', 'count' => 4, 'layout' => 'list', 'show' => array( 'image', 'excerpt', 'author' ), 'order' => 'title', 'no_repeat' => true, 'title' => 'Bollería' );
	$GLOBALS['saves'] = array();
	$card = $CLASS::card( $all );
	$r    = $mcp( $all );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_same' === $r->get_error_code() && null === $card && l_staged( $portada ) === $t && empty( $GLOBALS['saves'] ), 'L21: con TODOS los parámetros en sus valores de ahora el árbol queda idéntico: no hay nada que cambiar, y se dice (sin tarjeta ni guardado): ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ: ' . t_json( $keyd( $lset(), $t[0]['elements'][1]['settings'] ) ) ) );
	$in   = array_merge( $all, array( 'count' => 5 ) );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$now  = l_staged( $portada );
	$t5   = $t;
	$t5[0]['elements'][1]['settings']['classic_posts_per_page'] = 5;
	check( ! is_wp_error( $r ) && $now === $t5 && false !== strpos( (string) ( $card['text'] ?? '' ), 'Del listado sólo cambia cuántas muestra. Lo demás de la sección queda como está.' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'sus exclusiones, el desplazamiento' ), 'L21: y con todos repetidos menos count, el árbol sólo difiere en esa clave (ni el tipo repetido borra las exclusiones ni no_repeat repetido borra el desplazamiento), y la tarjeta dice sólo eso: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $lset(), $t[0]['elements'][1]['settings'] ) ) . ' / ' . ( $card['text'] ?? '' ) ) );
	l_reset( $portada, $t );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'type' => 'post', 'count' => 6 ) );
	$s    = $lset();
	check( ! is_wp_error( $r ) && array( 'classic_posts_per_page' ) === $keyd( $s, $t[0]['elements'][1]['settings'] ) && array( (string) $tempo->term_taxonomy_id ) === ( $s['posts_exclude_term_ids'] ?? null ) && array( 'terms', 'manual_selection' ) === ( $s['posts_exclude'] ?? null ), 'L21: repetir type "post" sin cambiarlo no borra las exclusiones del listado: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $s, $t[0]['elements'][1]['settings'] ) ) ) );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'type' => 'product' );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$s    = $lset();
	check( ! is_wp_error( $r ) && 'product' === ( $s['posts_post_type'] ?? '' ) && ! isset( $s['posts_include_term_ids'] ) && array( 'authors' ) === array_values( $s['posts_include'] ?? array() ) && ! in_array( (string) $tempo->term_taxonomy_id, $s['posts_exclude_term_ids'] ?? array(), true ) && in_array( 'manual_selection', $s['posts_exclude'] ?? array(), true ) && array( '77' ) === ( $s['posts_exclude_ids'] ?? null ) && 2 === ( $s['posts_offset'] ?? 0 ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Al cambiar el tipo de contenido, las categorías que mostraba o excluía dejan de aplicar' ) && false === strpos( (string) ( $card['text'] ?? '' ), 'sus exclusiones' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'el tipo de contenido' ), 'L21: cuando el tipo cambia de verdad, las categorías que mostraba o excluía (eran del otro tipo) se quitan y la tarjeta lo dice; lo demás de su consulta sigue: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $s, $t[0]['elements'][1]['settings'] ) ) . ' / ' . ( $card['text'] ?? '' ) ) );
	l_reset( $portada, $t );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'no_repeat' => true, 'count' => 6 ) );
	$s    = $lset();
	check( ! is_wp_error( $r ) && array( 'classic_posts_per_page' ) === $keyd( $s, $t[0]['elements'][1]['settings'] ) && 2 === ( $s['posts_offset'] ?? 0 ), 'L21: repetir no_repeat no borra el desplazamiento que le pusieron: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $s, $t[0]['elements'][1]['settings'] ) ) ) );
	l_reset( $portada, $t );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'no_repeat' => false );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$s    = $lset();
	check( ! is_wp_error( $r ) && array( 'posts_avoid_duplicates' ) === $keyd( $s, $t[0]['elements'][1]['settings'] ) && 2 === ( $s['posts_offset'] ?? 0 ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Del listado sólo cambia si repite lo que ya sale arriba.' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'el desplazamiento' ), 'L21: y cambiarlo de verdad sólo toca «evitar duplicados»: el desplazamiento sigue y la tarjeta lo dice: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $keyd( $s, $t[0]['elements'][1]['settings'] ) ) . ' / ' . ( $card['text'] ?? '' ) ) );
	// En una «destacada» el salto de la lista chica es de la herramienta: con no_repeat lo cubre «evitar duplicados», y se dice.
	l_reset( $portada, array() );
	$r0   = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4, 'layout' => 'featured' ) );
	$t    = l_staged( $portada );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'no_repeat' => true );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$ls   = l_listings( l_staged( $portada )[0] ?? array() );
	$ws   = l_listings( $t[0] );
	check( ! is_wp_error( $r ) && 1 === ( $ws[1]['settings']['posts_offset'] ?? 0 ) && array( 'posts_avoid_duplicates' ) === $keyd( $ls[0]['settings'], $ws[0]['settings'] ) && array( 'posts_avoid_duplicates', 'posts_offset' ) === $keyd( $ls[1]['settings'], $ws[1]['settings'] ) && ! isset( $ls[1]['settings']['posts_offset'] ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Su lista chica ya no se salta la primera por su posición' ), 'L21: en una «destacada», no_repeat cambia «evitar duplicados» en sus dos listados y el salto de la chica, que la tarjeta nombra: ' . ( is_wp_error( $r ) ? $r->get_error_message() : ( $card['text'] ?? '' ) ) );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'no_repeat' => false ) );
	check( ! is_wp_error( $r ) && l_staged( $portada ) == $t, 'L21: y al quitarlo queda como estaba (la chica vuelve a saltarse la grande)' );
	// La guardia misma: una clave que cambia sin tocarle a nada de lo que cambia es deriva.
	$drift = new ReflectionMethod( $CLASS, 'drift' );
	if ( PHP_VERSION_ID < 80100 ) { $drift->setAccessible( true ); }
	$a = array( '_skin' => 'classic', 'classic_posts_per_page' => 4, 'posts_offset' => 2, 'posts_exclude' => array( 'terms' ), 'posts_avoid_duplicates' => '' );
	check( array() === $drift->invoke( null, $a, array_merge( $a, array( 'classic_posts_per_page' => 6 ) ), array( 'count' ) ) && array( 'posts_offset' ) === $drift->invoke( null, $a, array_diff_key( array_merge( $a, array( 'posts_avoid_duplicates' => 'yes' ) ), array( 'posts_offset' => 1 ) ), array( 'no_repeat' ) ) && array( 'posts_exclude' ) === $drift->invoke( null, $a, array_diff_key( $a, array( 'posts_exclude' => 1 ) ), array( 'count', 'order' ) ) && array( '_skin' ) === $drift->invoke( null, $a, array_merge( $a, array( '_skin' => 'cards' ) ), array( 'count' ) ) && array( 'classic_title_color' ) === array_values( $drift->invoke( null, $a + array( 'classic_title_color' => '#AA0000' ), $a + array( 'classic_title_color' => '#000000' ), array( 'layout' ), array( 'classic_title_color' => '#000000' ), array( 'classic_title_color' => '#111111' ) ) ), 'L21: la guardia acepta sólo las claves de lo que cambia: un desplazamiento o una exclusión que desaparecen, otra piel sin pedir diseño o un color de la persona que cambia son deriva' );

	// Los menores: la categoría que se pide es una que el listado excluye; el orden real; publicaciones elegidas a mano.
	l_reset( $portada, array() );
	$r0   = $mcp( array( 'action' => 'add', 'term' => 'Repostería', 'count' => 4 ) );
	$t    = l_staged( $portada );
	$t[0]['elements'][1]['settings'] = array_merge( $t[0]['elements'][1]['settings'], array( 'posts_exclude' => array( 'terms', 'authors' ), 'posts_exclude_term_ids' => array( (string) $bolleria->term_taxonomy_id ), 'posts_exclude_authors' => array( '9' ), 'posts_orderby' => 'rand' ) );
	l_reset( $portada, $t );
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'count' => 3 ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'al azar' ) && false === strpos( (string) ( $card['text'] ?? '' ), 'lo más reciente' ), 'L21: la tarjeta dice el orden real del listado (al azar), no «lo más reciente»: ' . ( $card['text'] ?? '' ) );
	$in   = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $r0['section_id'], 'term' => 'Bollería' );
	$card = $CLASS::card( $in );
	$r    = $mcp( $in );
	$s    = $lset();
	check( ! is_wp_error( $r ) && array( (string) $bolleria->term_taxonomy_id ) === ( $s['posts_include_term_ids'] ?? null ) && ! isset( $s['posts_exclude_term_ids'] ) && array( 'authors' ) === ( $s['posts_exclude'] ?? null ) && array( '9' ) === ( $s['posts_exclude_authors'] ?? null ) && 'rand' === ( $s['posts_orderby'] ?? '' ) && false !== strpos( (string) ( $card['text'] ?? '' ), 'Ese listado excluía «Bollería»: como ahora es la que se pide, se le quita esa exclusión.' ), 'L21: pedir la categoría que el listado excluía le quita esa exclusión (no queda incluida y excluida a la vez) y la tarjeta lo dice; lo demás sigue: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s, array_flip( array( 'posts_include_term_ids', 'posts_exclude', 'posts_exclude_term_ids' ) ) ) ) . ' / ' . ( $card['text'] ?? '' ) ) );
	$t    = l_staged( $portada );
	$t[0]['elements'][1]['settings']['posts_post_type'] = 'by_id';
	$t[0]['elements'][1]['settings']['posts_posts_ids'] = array( '11', '12' );
	l_reset( $portada, $t );
	$r    = $mcp( array( 'action' => 'add', 'replace' => $r0['section_id'], 'count' => 2 ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_dynamic_list_hand_picked' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'publicaciones elegidas a mano' ) && false === strpos( $r->get_error_message(), 'by_id' ) && l_staged( $portada ) === $t, 'L21: un listado de publicaciones elegidas a mano no se cambia con replace, y se dice en llano: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'SE CAMBIÓ' ) );

	// ---- L22: el traslado entre pieles (revisión de ed1c549c). El editor guarda también los ajustes de la piel que NO
	// está en uso: al cambiar de piel la única verdad es la activa de antes; esos restos ni se trasladan ni reviven. ----
	$each = function ( array $node, $fn ) use ( &$each ) { if ( 'digitalisimo-posts' === ( $node['widgetType'] ?? '' ) ) { $node['settings'] = $fn( $node['settings'] ); } foreach ( $node['elements'] ?? array() as $i => $kid ) { $node['elements'][ $i ] = $each( $kid, $fn ); } return $node; };
	$made = function ( array $add, $fn ) use ( $portada, $mcp, $each ) { l_reset( $portada, array() ); $r0 = $mcp( array_merge( array( 'action' => 'add', 'term' => 'Repostería' ), $add ) ); $t = l_staged( $portada ); $t[0] = $each( $t[0], $fn ); l_reset( $portada, $t ); return array( $r0['section_id'] ?? '', $t ); };
	$swap = function ( $layout, $id ) use ( $portada, $mcp, $CLASS, $lset ) { $in = array( 'action' => 'add', 'post_id' => $portada, 'replace' => $id, 'layout' => $layout ); $card = $CLASS::card( $in ); $r = $mcp( $in ); return array( $r, (string) ( $card['text'] ?? '' ), $lset() ); };
	// (R1a) Una lista de diez a la que en el editor sólo le cambiaron la piel a «Tarjetas» (que muestra seis, lo de fábrica).
	list( $id ) = $made( array( 'count' => 10, 'layout' => 'list' ), function ( $s ) { $s['_skin'] = 'cards'; return $s; } );
	list( $r, $text, $s ) = $swap( 'headlines', $id );
	check( ! is_wp_error( $r ) && 'classic' === ( $s['_skin'] ?? '' ) && 6 === (int) ( $s['classic_posts_per_page'] ?? 6 ) && false !== strpos( $text, 'seis entradas' ), 'L22: una lista de diez pasada a «Tarjetas» en el editor (muestra seis) y luego a titulares: la tarjeta dice seis y quedan seis, no las diez guardadas de la piel que ya no usaba: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $s['classic_posts_per_page'] ?? null ) . ' / ' . $text ) );
	// (R1b) Una lista de cuatro donde se probó «Tarjetas» con nueve y sin títulos, y se volvió a la piel clásica.
	list( $id ) = $made( array( 'count' => 4, 'layout' => 'list' ), function ( $s ) { return $s + array( 'cards_posts_per_page' => 9, 'cards_show_title' => '', 'cards_thumbnail' => 'none' ); } );
	list( $r, $text, $s ) = $swap( 'grid', $id );
	check( ! is_wp_error( $r ) && 'cards' === ( $s['_skin'] ?? '' ) && 4 === ( $s['cards_posts_per_page'] ?? 0 ) && 'yes' === ( $s['cards_show_title'] ?? 'yes' ) && 'top' === ( $s['cards_thumbnail'] ?? '' ) && false !== strpos( $text, 'cuatro entradas' ), 'L22: una lista de cuatro con restos de una prueba en «Tarjetas» (nueve, sin títulos), pasada a tarjetas: quedan cuatro con título, como dice la tarjeta: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s, array_flip( array( 'cards_posts_per_page', 'cards_show_title', 'cards_thumbnail' ) ) ) ) . ' / ' . $text ) );
	// (R1c) Unas tarjetas con su botón «Reserva tu lugar» y un texto viejo guardado en la piel clásica.
	list( $id ) = $made( array( 'count' => 4 ), function ( $s ) { return array_merge( array( 'classic_show_read_more' => 'yes', 'classic_read_more_text' => 'Texto viejo' ), $s, array( 'cards_show_read_more' => 'yes', 'cards_read_more_text' => 'Reserva tu lugar', 'classic_title_tag' => 'h6' ) ); } );
	list( $r, $text, $s ) = $swap( 'list', $id );
	check( ! is_wp_error( $r ) && 'classic' === ( $s['_skin'] ?? '' ) && 'Reserva tu lugar' === ( $s['classic_read_more_text'] ?? '' ) && 'yes' === ( $s['classic_show_read_more'] ?? '' ) && 'h6' !== ( $s['classic_title_tag'] ?? '' ), 'L22: unas tarjetas con «Reserva tu lugar» y un texto viejo guardado en la piel clásica, pasadas a lista: el botón conserva su texto: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( array_intersect_key( $s, array_flip( array( 'classic_show_read_more', 'classic_read_more_text', 'classic_title_tag' ) ) ) ) ) );
	// (R2) El texto del botón viene de una etiqueta dinámica: sigue a su clave en la piel nueva.
	$tag = '[elementor-tag id="a1b2c3" name="post-custom-field" settings="%7B%22key%22%3A%22boton%22%7D"]';
	list( $id ) = $made( array( 'count' => 4 ), function ( $s ) use ( $tag ) { return array_merge( $s, array( 'cards_show_read_more' => 'yes' ) ) + array( '__dynamic__' => array( 'cards_read_more_text' => $tag, 'cards_card_bg_color' => $tag ) ); } );
	list( $r, $text, $s ) = $swap( 'list', $id );
	check( ! is_wp_error( $r ) && array( 'classic_read_more_text' => $tag ) === ( $s['__dynamic__'] ?? null ) && 'yes' === ( $s['classic_show_read_more'] ?? '' ) && false !== strpos( $text, 'se pierde: el marco de las tarjetas' ), 'L22: una etiqueta dinámica en el texto del botón pasa a la clave de la piel nueva (y la de un ajuste sin equivalente se nombra en «se pierde»): ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $s['__dynamic__'] ?? null ) . ' / ' . $text ) );
	// Las columnas por dispositivo son del acomodo, en cualquier punto de quiebre del sitio.
	list( $id ) = $made( array( 'count' => 4 ), function ( $s ) { return $s + array( 'cards_columns_laptop' => '4', 'cards_columns_widescreen' => '6' ); } );
	list( $r, $text, $s ) = $swap( 'list', $id );
	check( ! is_wp_error( $r ) && ! preg_grep( '/_columns_(laptop|widescreen)$/', array_keys( $s ) ) && '1' === ( $s['classic_columns'] ?? '' ), 'L22: las columnas que le pusieron para laptop o pantalla ancha no dejan una lista a cuatro columnas: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( preg_grep( '/columns/', array_keys( $s ) ) ) ) );
	// Unas tarjetas a las que en el editor les pusieron la piel clásica: pedir «tarjetas» las vuelve tarjetas de verdad.
	list( $id ) = $made( array( 'count' => 4 ), function ( $s ) { $s['_skin'] = 'classic'; return $s; } );
	list( $r, $text, $s ) = $swap( 'grid', $id );
	check( ! is_wp_error( $r ) && 'cards' === ( $s['_skin'] ?? '' ) && false !== strpos( $text, 'en tarjetas' ), 'L22: si en el editor pasaron las tarjetas a otra piel y se pide grid, vuelven a ser tarjetas (ni «ya está así» ni «en tarjetas» con otra piel): ' . ( is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : t_json( $s['_skin'] ?? '' ) ) );
	// La insignia mostraba etiquetas: en la lista siguen siendo etiquetas, no la categoría de fábrica.
	list( $id ) = $made( array( 'count' => 4, 'show' => array( 'image', 'date', 'category' ) ), function ( $s ) { $s['cards_badge_taxonomy'] = 'post_tag'; return $s; } );
	list( $r, $text, $s ) = $swap( 'list', $id );
	check( ! is_wp_error( $r ) && array( 'post_tag' ) === ( $s['digitalisimo_post_terms'] ?? null ), 'L22: si la insignia mostraba etiquetas, la lista muestra etiquetas: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $s['digitalisimo_post_terms'] ?? null ) ) );

	// La matriz del revisor: cuatro diseños × (piel limpia / con restos de otra piel / cambiada en el editor) × las
	// peticiones normales. En cada una: lo que dice la tarjeta coincide con los ajustes finales de la piel en uso (leídos
	// aquí, sin la herramienta), nunca `not_as_told`, y deshacer deja el árbol idéntico.
	$num   = array( 1 => 'una entrada', 'dos entradas', 'tres entradas', 'cuatro entradas', 'cinco entradas', 'seis entradas', 'siete entradas', 'ocho entradas', 'nueve entradas', 'diez entradas', 'once entradas', 'doce entradas' );
	$look  = array( 'grid' => 'en tarjetas', 'featured' => 'una grande y las demás chicas al lado', 'list' => 'en lista', 'headlines' => 'sólo los titulares' );
	$state = function ( array $sec ) {
		$count = 0;
		$on    = array();
		$skins = array();
		foreach ( l_listings( $sec ) as $l ) {
			$s       = $l['settings'];
			$k       = ( '' !== (string) ( $s['_skin'] ?? '' ) ? $s['_skin'] : 'classic' ) . '_';
			$skins[] = rtrim( $k, '_' );
			$count  += isset( $s[ $k . 'posts_per_page' ] ) ? (int) $s[ $k . 'posts_per_page' ] : 6;
			$meta    = $s[ $k . 'meta_data' ] ?? array( 'date', 'comments' );
			$on     += array_filter( array( 'foto' => 'none' !== ( $s[ $k . 'thumbnail' ] ?? 'top' ), 'fecha' => in_array( 'date', $meta, true ), 'categoría' => ( 'cards_' === $k && 'yes' === ( $s['cards_show_badge'] ?? 'yes' ) ) || ! empty( $s['digitalisimo_post_terms'] ), 'resumen' => 'yes' === ( $s[ $k . 'show_excerpt' ] ?? 'yes' ), 'autor' => in_array( 'author', $meta, true ) ) );
		}
		$with = array_values( array_intersect( array( 'foto', 'fecha', 'categoría', 'resumen', 'autor' ), array_keys( $on ) ) );
		$last = array_pop( $with );
		return array( 'count' => $count, 'with' => null === $last ? '' : ' con ' . ( $with ? implode( ', ', $with ) . ' y ' : '' ) . $last, 'layout' => preg_match( '/digi-lista-viva--(grid|featured|list|headlines)/', (string) ( $sec['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '', 'skins' => array_values( array_unique( $skins ) ) );
	};
	$asks  = array( array( 'count' => 5 ), array( 'term' => 'Bollería' ), array( 'title' => 'Del día' ), array( 'show' => array( 'image', 'excerpt' ) ), array( 'order' => 'title' ), array( 'no_repeat' => true ), array( 'layout' => 'grid' ), array( 'layout' => 'list' ), array( 'layout' => 'headlines' ), array( 'layout' => 'featured' ) );
	$rests = function ( $s ) { $o = 'cards' === ( $s['_skin'] ?? '' ) ? 'classic_' : 'cards_'; return $s + array( $o . 'posts_per_page' => 9, $o . 'show_title' => '', $o . 'show_read_more' => 'yes', $o . 'read_more_text' => 'Texto viejo', $o . 'thumbnail' => 'none', $o . 'meta_data' => array( 'author' ), $o . 'show_excerpt' => '', $o . 'columns_laptop' => '4' ); };
	$kinds = array( 'limpia' => function ( $s ) { return $s; }, 'con restos de otra piel' => $rests, 'cambiada en el editor' => function ( $s ) { $s['_skin'] = 'cards' === ( $s['_skin'] ?? '' ) ? 'classic' : 'cards'; return $s; } );
	$ran   = 0;
	foreach ( array_keys( $look ) as $layout ) {
		foreach ( $kinds as $kind => $fn ) {
			list( $id, $t ) = $made( array( 'count' => 4, 'layout' => $layout ), $fn );
			$bad = array();
			foreach ( $asks as $ask ) {
				l_reset( $portada, $t );
				$in   = array_merge( array( 'action' => 'add', 'post_id' => $portada, 'replace' => $id ), $ask );
				$card = $CLASS::card( $in );
				$r    = $mcp( $in );
				$name = key( $ask ) . ( isset( $ask['layout'] ) ? ' ' . $ask['layout'] : '' );
				$ran++;
				if ( is_wp_error( $r ) ) {
					if ( ! in_array( $r->get_error_code(), array( 'digitalisimo_ia_dynamic_list_restructure', 'digitalisimo_ia_dynamic_list_same' ), true ) || null !== $card || l_staged( $portada ) !== $t ) {
						$bad[] = $name . ': ' . $r->get_error_code();
					}
					continue;
				}
				$now  = l_staged( $portada );
				$st   = $state( $now[0] );
				$text = (string) ( $card['text'] ?? '' );
				if ( false === strpos( $text, 'ahora mostrará ' . ( $num[ $st['count'] ] ?? '?' ) . ' de ' ) || false === strpos( $text, ', ' . $look[ $st['layout'] ] . $st['with'] . '. ' ) ) {
					$bad[] = $name . ': la tarjeta no dice lo que quedó (' . $st['count'] . ', ' . $st['layout'] . $st['with'] . '): ' . substr( $text, 0, 260 );
				}
				if ( isset( $ask['layout'] ) && ( $ask['layout'] !== $st['layout'] || array( 'grid' === $ask['layout'] ? 'cards' : 'classic' ) !== $st['skins'] ) ) {
					$bad[] = $name . ': quedó ' . $st['layout'] . ' con piel ' . implode( '/', $st['skins'] );
				}
				if ( isset( $ask['count'] ) && 5 !== $st['count'] ) {
					$bad[] = $name . ': quedaron ' . $st['count'];
				}
				$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
				if ( is_wp_error( $u ) || l_staged( $portada ) !== $t ) {
					$bad[] = $name . ': deshacer no dejó el árbol idéntico' . ( is_wp_error( $u ) ? ' (' . $u->get_error_message() . ')' : '' );
				}
			}
			check( ! $bad, 'L22: matriz, ' . $look[ $layout ] . ', piel ' . $kind . ': en las diez peticiones normales la tarjeta coincide con los ajustes finales de la piel en uso y deshacer deja el árbol idéntico: ' . implode( ' | ', $bad ) );
		}
	}
	check( 120 === $ran, 'L22: la matriz corre sus 120 combinaciones' );

	// undo también comprueba sus claves: con una mal nombrada deshacía lo último en vez del cambio pedido.
	l_reset( $portada, array() );
	$r0  = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	$t   = l_staged( $portada );
	$u   = $CLASS::execute( array( 'action' => 'undo', 'change' => 'no-es-el-ultimo' ) );
	$u2  = $CLASS::execute( array( 'action' => 'undo', 'change_id' => $r0['change_id'], 'term' => 'Repostería' ) );
	$u3  = $CLASS::execute( array( 'action' => 'undo', 'change_id' => $r0['change_id'], 'post_id' => $borrador ) );
	check( is_wp_error( $u ) && false !== strpos( $u->get_error_message(), 'No existe el parámetro «change»' ) && false !== strpos( $u->get_error_message(), 'change_id' ) && is_wp_error( $u2 ) && is_wp_error( $u3 ) && false !== strpos( $u3->get_error_message(), 'es de otra página' ) && is_wp_error( $CLASS::permission( array( 'action' => 'undo', 'change' => 'x' ) ) ) && l_staged( $portada ) === $t, 'L20: undo con una clave mal nombrada, con una de otra acción o con otra página no deshace nada y dice lo que vale: ' . ( is_wp_error( $u ) ? $u->get_error_message() : 'DESHIZO' ) );
	$u   = $mcp( array( 'action' => 'undo', 'change_id' => $r0['change_id'], 'term' => '' ) );
	check( ! is_wp_error( $u ) && array() === l_staged( $portada ), 'L20: y bien escrito (con el post_id de su página y claves vacías de sobra) deshace: ' . ( is_wp_error( $u ) ? $u->get_error_message() : 'ok' ) );

	/* L23: otro complemento que revienta al guardar. Se dice qué quedó, leído de la base; nunca una excepción sin motivo. */
	l_reset( $portada, array() );
	$err = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_message() : ''; };
	$GLOBALS['crash_save'] = 'antes';
	$r = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	check( is_wp_error( $r ) && 422 === ( $r->get_error_data()['status'] ?? 0 ) && false !== strpos( $err( $r ), 'otro complemento falló' ) && false !== strpos( $err( $r ), 'como estaba' ) && array() === l_staged( $portada ), 'L23: si falla antes de escribir, no quedó nada y se dice por qué: ' . $err( $r ) );
	$GLOBALS['crash_save'] = 'despues';
	$r = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	check( ! is_wp_error( $r ) && ! empty( $r['change_id'] ) && false !== strpos( $r['nota'], 'sí quedó guardado' ) && false !== strpos( $r['nota'], 'otro complemento falló' ) && 1 === count( l_staged( $portada ) ), 'L23: si falla cuando ya quedó, se dice que sí quedó y qué falló: ' . $err( $r ) );
	$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
	check( ! is_wp_error( $u ) && array() === l_staged( $portada ) && false !== strpos( $u['nota'], 'sí quedó guardado' ), 'L23: y se deshace aunque ese complemento siga fallando: ' . $err( $u ) );
	$GLOBALS['crash_save'] = 'medias';
	$r = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	check( is_wp_error( $r ) && 500 === ( $r->get_error_data()['status'] ?? 0 ) && false !== strpos( $err( $r ), 'revísala' ), 'L23: si no se sabe cómo quedó, no se da por hecho ni por no hecho: ' . $err( $r ) );
	unset( $GLOBALS['crash_save'] );
	/* L24: guardar limpia la página entera a quien no tiene HTML libre: si algo ajeno se perdería, no se guarda. */
	check( ! current_user_can( 'unfiltered_html' ), 'L24: esta persona no tiene HTML libre' );
	$w    = function ( $id, $type, array $set ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => array() ); };
	$one  = array( $w( 'dup0001', 'html', array( 'html' => '<script>uno()</script>' ) ) );
	$two  = array_merge( $one, array( $w( 'dup0001', 'html', array( 'html' => '<script>dos()</script>' ) ) ) );
	$CHG  = $CLASS::CHANGES;
	$done = function ( $id ) use ( $CLASS ) { return ! empty( $CLASS::get( $id )['undone'] ); };
	l_reset( $portada, $two );
	$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería' ), 'pon lo último' );
	check( l_refused( $ev, $portada, $two ), 'L24: con dos piezas de id repetido y su código, ni tarjeta ni cambio: ' . t_json( t_card( $ev ) ) );
	$r = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	check( is_wp_error( $r ) && 422 === $r->get_error_data()['status'] && false !== strpos( $err( $r ), 'HTML libre' ) && $two === l_staged( $portada ), 'L24: por el MCP tampoco, y dice por qué: ' . $err( $r ) );
	check( true === $CLASS::permission( array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería' ) ), 'L24: por el MCP el motivo lo da quien ejecuta: el núcleo cambiaría el del permiso por «sin permiso»' );
	l_reset( $portada, $one );
	$r = $mcp( array( 'action' => 'add', 'term' => 'Repostería' ) );
	check( ! is_wp_error( $r ), 'L24: sin ids repetidos lo ajeno se conserva, y sí: ' . $err( $r ) );
	// Lo que vuelve al deshacer lo puso otra persona y a ésta se le guardaría distinto.
	$put = function ( $id, array $more ) use ( $CHG ) { foreach ( $GLOBALS['options'][ $CHG ] as &$row ) if ( $row['id'] === $id ) $row = array_merge( $row, $more ); unset( $row ); };
	$put( $r['change_id'], array( 'previous' => $w( 'btn0001', 'button', array( 'link' => array( 'url' => 'https://a.test/?a=1&b=2' ), 'custom_css' => '.a > b{x:"&"}' ) ) ) );
	$mid = l_staged( $portada );
	$u   = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( is_wp_error( $u ) && 422 === $u->get_error_data()['status'] && $mid === l_staged( $portada ) && ! $done( $r['change_id'] ), 'L24: deshacer se niega sin tocar nada, y no queda como deshecho: ' . $err( $u ) );
	$ev  = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $r['change_id'] ), 'deshazlo' );
	check( ! t_card( $ev ) && $mid === l_staged( $portada ), 'L24: ni propone la tarjeta' );
	// Si a pesar de todo el sitio guardó otra cosa, no se dice que volvió.
	$put( $r['change_id'], array( 'previous' => $w( 'btn0001', 'button', array( 'text' => 'Ver' ) ) ) );
	$GLOBALS['wash_save'] = function ( array $els ) { return array_values( array_filter( $els, function ( $el ) { return 'btn0001' !== $el['id']; } ) ); };
	$u = $mcp( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
	check( is_wp_error( $u ) && 500 === $u->get_error_data()['status'] && false !== strpos( $err( $u ), 'No se deshizo bien' ) && ! $done( $r['change_id'] ), 'L24: un deshacer que no quedó no se da por hecho: ' . $err( $u ) );
	unset( $GLOBALS['wash_save'] );

	/* L25: un listado no cabe en una barra sin cierre: la tarjeta avisa que así no se podrá publicar. */
	$bar = array( $w( 'tit0001', 'heading', array( 'title' => 'Envío gratis' ) ) );
	l_reset( $portada, $bar );
	$was = array( $GLOBALS['posts'][ $portada ]->post_type, $GLOBALS['meta'][ $portada ] );
	$GLOBALS['posts'][ $portada ]->post_type = 'elementor_library';
	$GLOBALS['meta'][ $portada ] = array( '_elementor_template_type' => 'popup', '_elementor_data' => json_encode( $bar ), '_elementor_page_settings' => array( 'close_button' => '', 'overlay' => '', 'vertical_position' => 'top', 'width' => array( 'unit' => 'vw', 'size' => 100 ) ) ) + $was[1];
	$card = $CLASS::card( array( 'action' => 'add', 'post_id' => $portada, 'term' => 'Repostería' ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'Así no se podrá publicar: la ventana «' ), 'L25: poner un listado en una barra encendida sin cierre lo avisa: ' . t_json( $card ) );
	list( $GLOBALS['posts'][ $portada ]->post_type, $GLOBALS['meta'][ $portada ] ) = $was;

	l_kit( $FACTORY );
	l_reset( $portada, $tree );

	echo "OK: $checks comprobaciones\n";
}
