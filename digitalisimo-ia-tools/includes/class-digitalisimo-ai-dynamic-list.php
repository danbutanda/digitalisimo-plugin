<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-fixed-cards.php';
require_once __DIR__ . '/class-digitalisimo-ai-page-widgets.php';

/**
 * Una sección que se actualiza sola con lo último publicado, desde el Asistente y el MCP. Una página armada copiando a
 * mano títulos y fotos de publicaciones caduca en cuanto se publica algo nuevo, y hay que volver a pedirla cada vez. El
 * constructor ya trae un listado que se llena solo (el widget «Entradas» de DIGITALÍSIMO Elements), pero ninguna
 * herramienta del MCP lo crea: `build-composition` y `manage-elements` sólo configuran elementos atómicos y una lista
 * cerrada de clásicos donde no está.
 *
 * Vale en cualquier sitio (regla del dueño: todo es global): cualquier tipo de contenido público con listado (entradas,
 * productos, proyectos…), cualquier clasificación suya (categorías, etiquetas, las propias), con los colores y las
 * letras de cada sitio. Nada va atado a un giro ni a nombres de categorías.
 *
 * La Ability `digitalisimo-ia/dynamic-list` (Digitalisimo_AI_Change_Tool):
 *
 * - `options` (sólo lee): los tipos de contenido con cuántos hay publicados, sus clasificaciones con los nombres más
 *   usados y los diseños; con `post_id`, las secciones de esa página (para `after`) y las que ya puso esta herramienta.
 * - `add`: pone la sección en un documento del constructor. Recibe la página, la posición, el tipo, el nombre de la
 *   categoría (o nada: todo el sitio), cuántos y uno de cuatro diseños. Con `replace` cambia en su lugar una sección
 *   que puso esta herramienta. Si con eso no hay nada publicado, no crea una sección vacía: lo dice y sugiere los
 *   nombres parecidos.
 * - `convert`: en una página que ya tiene secciones armadas con tarjetas escritas a mano (Digitalisimo_AI_Fixed_Cards),
 *   cambia esas tarjetas por el listado de su categoría, en su mismo lugar: el título, los botones y lo demás de cada
 *   sección se quedan. Varias secciones en una llamada, con una sola tarjeta de confirmación y un solo deshacer. Sólo
 *   toca lo que entiende: tarjetas iguales entre sí que enlazan a publicaciones del sitio; lo demás (un formulario, un
 *   video, un cartel con botón, tarjetas que llevan a páginas) se queda como está y se dice por qué.
 * - `undo`: quita la sección (o deja la que había, si fue un cambio), si nadie la cambió después.
 *
 * Por qué el listado propio y no el bucle atómico (`e-collection-loop`): el listado funciona con el editor atómico
 * encendido o apagado, dentro de páginas clásicas y de páginas con contenedores atómicos; trae «no repetir» entre
 * listados de la misma página y columnas por dispositivo; y su CSS es el del documento, que el constructor regenera al
 * guardar. El bucle atómico exige el experimento atómico, no tiene «no repetir» y cada tarjeta es un árbol de
 * elementos con datos dinámicos que habría que armar y validar pieza por pieza.
 *
 * Guardar: como las herramientas del constructor (`build-composition`). Se toma el documento que ellas editan
 * (`get_doc_or_auto_save()`: el autoguardado de la persona si es más nuevo) y se guarda con
 * `Document_Mutator::save_as_draft( …, true )`: en una página publicada o privada el cambio queda en el autoguardado
 * (lo que ven los visitantes no cambia hasta `publish-document`) y la respuesta trae `preview_url`. Un borrador que
 * creó esta conversación se ajusta con `add` sin tarjeta, como con `build-composition`; `convert`, que quita
 * elementos, pasa siempre por la tarjeta. La tarjeta guarda una huella de lo que mostró (`plan_seal`): si al confirmar
 * la página ya no es la misma, no se cambia nada.
 *
 * Colores y letras (regla del dueño: en un sitio que ya existe se respetan los suyos): lo que el kit del sitio define
 * como propio se usa por referencia (el global del kit: si mañana cambia, la sección cambia con él); donde el kit tiene
 * los valores de fábrica se ponen los colores y las letras que el sitio de verdad usa (Digitalisimo_AI_Site_Look), y
 * siempre se comprueba que el texto se lea sobre el fondo.
 *
 * Rendimiento: cada listado pide sólo sus N entradas (N de 1 a 12, nunca todas). El listado de Elements cuenta además
 * todas las entradas del tipo para su paginación; como estas secciones no paginan, llevan un identificador de consulta
 * (QUERY_ID) con el que aquí se apaga esa cuenta (`no_found_rows`): una consulta con LIMIT por listado, sin recorrer
 * las demás entradas. Sin IA Tools activo el listado sigue funcionando, con la cuenta de siempre.
 */
final class Digitalisimo_AI_Dynamic_List extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/dynamic-list';
	const CHANGES     = 'digitalisimo_ai_dynamic_list_changes';
	const ERR         = 'digitalisimo_ia_dynamic_list_';
	const ACTIONS     = array( 'add', 'convert', 'undo' );
	const READS       = array( 'options' );
	const DESTRUCTIVE = array();
	const WHAT        = 'secciones que se actualizan solas';
	/** El listado de DIGITALÍSIMO Elements y el identificador de consulta de estas secciones (ver bound_query()). */
	const WIDGET      = 'digitalisimo-posts';
	const QUERY_ID    = 'digitalisimo_ia_lista';
	/** La clase CSS que marca la sección (y, con `--<diseño>`, cuál es): por ella se reconoce para cambiarla o listarla. */
	const CSS_CLASS   = 'digi-lista-viva';
	const MAX_COUNT   = 12;
	/** La marca de una sección puesta dentro de otra (convert): sin título propio ni relleno. */
	const INNER_CLASS = 'digi-lista-viva--dentro';
	/** Secciones que cambia una llamada a convert, y cuántas conversiones guardan sus tarjetas de antes para deshacer. */
	const MAX_SECTIONS = 12;
	const KEEP_CONVERT = 5;
	/** Cuántos enlaces distintos se buscan en una petición para saber a qué publicación llevan (cada uno puede costar una consulta). */
	const MAX_RESOLVE = 400;
	/** Slugs de la categoría por omisión que crean WordPress y la tienda al instalar (inglés y español). */
	const DEFAULT_SLUGS = array( 'uncategorized', 'sin-categoria', 'sin-categorizar' );
	/** Títulos que no nombran una categoría: lo más reciente de todo el sitio. */
	const GENERIC     = '/^(lo |las |los |el |la )?(mas (reciente|nuevo)s?|ultim[oa]s?|reciente?s|novedades|noticias|notas|blog|articulos|entradas|publicaciones|portada|destacad[oa]s?|actualidad|latest|recent|news)( (noticias|notas|entradas|articulos|publicaciones|posts?|productos|novedades|minuto|hora|hoy|del|de|la|el|dia|sitio|blog|news|recientes|destacadas|nuestro))*$/';
	/**
	 * Nombres con los que se busca un widget de listado en el constructor (get-widget-schema, build-composition): el
	 * nombre entero es el de un listado (`posts`, `loop-grid`, `archive-posts`, `recent-posts`…). Las piezas de una
	 * plantilla que sólo llevan esas palabras (`theme-post-title`, `post-info`, `post-navigation`, `theme-archive-title`)
	 * no lo son. Los atómicos (`e-…`, como el bucle `e-collection-loop`) tampoco cuentan: ésos sí existen ahí.
	 */
	const LISTING_NAMES = '/^(theme-|wp-widget-|wc-|woocommerce-|digitalisimo-)?((archive|recent|latest|blog)-)?(posts?|products?|loop|blog|news|portfolio|query|listing|noticias|entradas)(-(posts?|products?|list|grid|carousel|loop|slider|archive))?$/i';
	/** Desde cuántas publicaciones de un tipo el Asistente recibe la regla de usar esta herramienta (context()). */
	const ENOUGH      = 3;
	/** Tipos públicos que no son un listado de publicaciones. */
	const NOT_LISTED  = array( 'page', 'attachment', 'elementor_library', 'e-landing-page', 'e-floating-buttons' );
	/**
	 * El Asistente habla español aunque el sitio esté en otro idioma: los tipos y las clasificaciones de WordPress y de la
	 * tienda se dicen así (plural, singular); los demás, con la etiqueta que les puso el sitio.
	 */
	const TYPE_WORDS = array( 'post' => array( 'entradas', 'entrada' ), 'product' => array( 'productos', 'producto' ) );
	const TAX_WORDS  = array( 'category' => array( 'categorías', 'categoría' ), 'post_tag' => array( 'etiquetas', 'etiqueta' ), 'product_cat' => array( 'categorías de productos', 'categoría de producto' ), 'product_tag' => array( 'etiquetas de productos', 'etiqueta de producto' ), 'product_brand' => array( 'marcas', 'marca' ) );
	/** Cómo se le dice también a las entradas del blog. */
	const POST_ALIASES = array( 'entradas', 'entrada', 'notas', 'nota', 'noticias', 'noticia', 'artículos', 'artículo', 'publicaciones', 'blog', 'posts' );
	/** Cómo se le dice a la portada (la página de inicio que tiene elegida el sitio). */
	const FRONT_ALIASES = array( 'portada', 'inicio', 'home', 'pagina de inicio', 'pagina principal', 'la portada', 'el inicio' );
	/** Diseño => cuántas por omisión, qué muestra por omisión y cómo se dice. */
	const LAYOUTS = array(
		'grid'      => array( 'count' => 3, 'show' => array( 'image', 'date' ), 'words' => 'en tarjetas', 'what' => 'tarjetas en columnas (en celular, una debajo de otra)' ),
		'featured'  => array( 'count' => 4, 'show' => array( 'image', 'date', 'excerpt' ), 'words' => 'una grande y las demás chicas al lado', 'what' => 'una destacada grande y las demás chicas al lado (en celular, la grande arriba)' ),
		'list'      => array( 'count' => 4, 'show' => array( 'image', 'date', 'excerpt' ), 'words' => 'en lista', 'what' => 'una por renglón, con la foto a la izquierda' ),
		'headlines' => array( 'count' => 5, 'show' => array( 'date' ), 'words' => 'sólo los titulares', 'what' => 'sólo los titulares, sin foto' ),
	);
	const SHOW  = array( 'image' => 'foto', 'date' => 'fecha', 'category' => 'categoría', 'excerpt' => 'resumen', 'author' => 'autor' );
	/** Orden => [control del listado, orderby de WP_Query, sentido, cómo se dice]. Sólo datos que WordPress tiene. */
	const ORDERS = array(
		'recent'   => array( 'post_date', 'date', 'desc', 'lo más reciente' ),
		'updated'  => array( 'modified', 'modified', 'desc', 'lo último actualizado' ),
		'title'    => array( 'post_title', 'title', 'asc', 'por orden alfabético' ),
		'comments' => array( 'comment_count', 'comment_count', 'desc', 'lo más comentado' ),
	);
	const FACTORY_COLORS = array( 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' );
	const DARK  = '#1F2933';
	const LIGHT = '#FFFFFF';
	/** Plantillas que se ven en todo el sitio. */
	const SITEWIDE = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'loop-item', 'popup', 'widget' );
	/** Claves de ajustes donde un elemento (clásico o atómico) guarda texto visible. */
	const TEXT_KEYS = array( 'title', 'editor', 'text', 'heading', 'title_text', 'description_text', 'paragraph', 'html', 'content', 'label' );
	const SELF_EDITING = 'Tienes esa página abierta en el editor: recárgalo antes de seguir ahí, porque guardar desde el editor abierto pisaría este cambio.';
	const NO_VIEWS = 'No hay «lo más leído» ni «lo más visto»: el sitio no mide las visitas de cada publicación, así que eso no se ofrece.';
	const SAME_ID  = 'En esa página hay más de un elemento con el mismo identificador: cambiar uno tocaría también al otro, así que no cambié nada. Se arregla abriendo la página en el editor y guardándola.';
	/**
	 * La regla para el modelo en los sitios que publican (context()). Corta: va en cada petición, y cada signo que no es
	 * ASCII cuenta por seis en la petición (por eso las comillas sencillas, aquí y en la descripción, y no «»).
	 */
	const RULE     = "Este sitio publica contenido. Para 'lo último', 'las últimas de <categoría>' o 'que se actualice solo' usa SIEMPRE digitalisimo-ia/dynamic-list (SÍ se puede; con tarjetas ya hechas a mano, action convert). No copies a mano títulos, fotos ni enlaces de publicaciones, salvo elegidas una por una (avisa que no se actualizan). No hay 'lo más leído'.";
	/** Cómo se usa cada acción: lo da options (no va en la descripción, que cuenta en cada petición al modelo). */
	const HOW_TO   = array(
		'add'      => 'Sección nueva: post_id (o page: el título de la página, o «portada»), type (por omisión, las entradas), term (el nombre de la categoría o etiqueta como lo dijo la persona; sin él, todo el sitio; taxonomy sólo si hay dos con ese nombre), count (1 a 12, sin paginación), layout, show (image, date, category, excerpt, author; ["title"]: sólo el título), title ("" para no poner; sin él, el nombre de la categoría o «Lo más reciente»), order, no_repeat (no repite lo de los listados de arriba) y position (start o end) o after (texto visible de la sección tras la que va). Con replace (el section_id de listados) cambia los ajustes del listado de una sección ya puesta, y sólo lo que pidas (count, layout, term, show, order, title): lo demás sigue como estaba, también su categoría (term "*": todo el sitio), sus otros filtros y lo que la persona le agregó; no pasa de un listado a featured ni al revés (eso es otra sección con add); el título cambia si lo pides, o solo, si era el de la categoría y ésta cambia. Si no hay nada publicado no crea nada y dice nombres parecidos: no inventes otro. Las publicaciones elegidas una por una no se actualizan solas: avísalo.',
		'convert'  => 'Cambia las tarjetas hechas a mano de la página (tarjetas_fijas) por listados de su categoría, en su lugar, con su título y su acomodo. Sin sections cambia las que reconoce por su título. sections: [{section: su título o su id, term, taxonomy, type, count, layout, show}] pide una (term "*": todo el sitio); [{section: "*"}] son todas, también las que parecen elegidas a mano. Sólo toca tarjetas iguales que enlazan a publicaciones del sitio y cuyo contenido el listado repite; lo demás (formularios, carteles, pestañas, tarjetas a páginas, con dos títulos, varias fotos, textos o botones propios) y los productos (perderían precio y botón de compra: sólo pidiéndolos) queda como está, en sin_cambiar o no_convertibles con su motivo: dilo y no prometas cambiarlo.',
		'undo'     => 'Con change_id, o sin él el último cambio de la persona; nada más.',
		'publicar' => 'En una página publicada todo queda guardado sin publicar (lo que ven los visitantes no cambia): da preview_url y publica con publish-document cuando lo pidan.',
		'limites'  => 'Nunca copies a mano títulos, fotos ni enlaces de publicaciones en una página: caducan. No hay «lo más leído»: el sitio no mide visitas.',
	);
	/** Las claves que entiende cada acción y cada objeto de sections: una mal nombrada no se ignora, se dice (checked()). */
	const KEYS     = array(
		'add'     => array( 'action', 'post_id', 'page', 'type', 'term', 'taxonomy', 'count', 'layout', 'show', 'title', 'order', 'no_repeat', 'position', 'after', 'replace', 'plan_seal' ),
		'convert' => array( 'action', 'post_id', 'page', 'sections', 'type', 'count', 'layout', 'show', 'order', 'no_repeat', 'plan_seal' ),
		'section' => array( 'section', 'type', 'term', 'taxonomy', 'count', 'layout', 'show' ),
	);
	/** Cómo se suelen decir los valores además de su nombre (ya sin acentos ni mayúsculas): se aceptan igual. */
	const ALIASES  = array(
		'position' => array( 'start' => array( 'principio', 'al principio', 'inicio', 'al inicio', 'arriba', 'primero', 'first', 'top', 'beginning' ), 'end' => array( 'final', 'al final', 'fin', 'abajo', 'ultimo', 'last', 'bottom' ) ),
		'layout'   => array( 'grid' => array( 'tarjetas', 'rejilla', 'cuadricula', 'columnas', 'cards' ), 'featured' => array( 'destacada', 'destacado', 'destacadas' ), 'list' => array( 'lista', 'renglones' ), 'headlines' => array( 'titulares', 'titulos', 'solo titulares' ) ),
		'show'     => array( 'image' => array( 'foto', 'fotos', 'imagen', 'imagenes', 'photo', 'picture', 'thumbnail' ), 'date' => array( 'fecha', 'fechas' ), 'category' => array( 'categoria', 'categorias', 'categories' ), 'excerpt' => array( 'resumen', 'resumenes', 'extracto', 'descripcion', 'summary' ), 'author' => array( 'autor', 'autora', 'autores' ) ),
		'order'    => array( 'recent' => array( 'reciente', 'recientes', 'fecha', 'nuevo', 'date', 'newest' ), 'updated' => array( 'actualizado', 'modificado', 'modified' ), 'title' => array( 'titulo', 'alfabetico', 'nombre', 'alphabetical' ), 'comments' => array( 'comentarios', 'comentado', 'comentados' ) ),
	);
	/** La clase del encabezado que pone la herramienta: con ella se sabe después cuál es el suyo (refit()). */
	const TITLE_CLASS = 'digi-lista-viva__titulo';
	/** Lo que se dice cuando un `replace` no tocó el título de la sección. */
	const TITLE_UNKNOWN = 'El título de esa sección se quedó como está: su encabezado no es el que puso esta herramienta (o hay más de uno) y los textos de la persona no se tocan. Si hay que cambiarlo, se edita como cualquier texto de la página.';
	const TITLE_EDITED  = 'El título de esa sección se quedó como está: no es el nombre de la categoría de antes, así que no cambia solo. Para ponerle otro, repite con title.';
	const TITLE_NOWHERE = 'No le puse título: esa sección no tiene dónde llevarlo sin rearmarla. Se pone como un texto de la página, encima.';
	const TITLE_OUTSIDE = 'El título que tenga encima es de la página, no de la lista: se quedó como está. Si nombra lo de antes, se edita como cualquier texto de la página.';
	const LIMITS   = 'Una lista muestra hasta doce y no pagina (para más, se enlaza al archivo de la categoría); de cada publicación salen su título, su imagen destacada, su fecha y su resumen: no un precio ni un botón de compra.';

	/** @var bool */
	private static $booted = false;
	/** @var array<string,?array> A qué publicación lleva cada enlace ya buscado en esta petición. */
	private static $resolved = array();

	/** Arranque propio (desde el archivo principal): no depende de la lista de herramientas de otra clase. */
	public static function init() {
		if ( self::$booted || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$booted = true;
		static::hooks();
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'point_here' ), 20, 2 );
		add_filter( 'digitalisimo_ai_assistant_draft_editors', array( __CLASS__, 'draft_editors' ) );
		add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 20, 4 );
		add_filter( 'digitalisimo_ai_assistant_context', array( __CLASS__, 'context' ) );
		add_filter( 'digitalisimo_ai_assistant_doc_id', array( __CLASS__, 'doc_id' ), 10, 2 );
		add_action( 'elementor/query/' . self::QUERY_ID, array( __CLASS__, 'bound_query' ), 10, 2 );
		add_action( 'elementor/query/query_results', array( __CLASS__, 'bound_results' ), 10, 2 );
	}

	/** El servidor MCP de DIGITALÍSIMO Elements la ofrece junto a las suyas. */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) && ! in_array( self::NAME, $tools, true ) ) {
			$tools[] = self::NAME;
		}
		return $tools;
	}

	/**
	 * Quien busca un widget de listado en las herramientas del constructor (`posts`, `loop-grid`, `archive-posts`…) recibe
	 * «tipo desconocido» y puede concluir que no se puede. Ese error dice aquí con qué se hace. Sólo cambia ese error: lo
	 * que sale bien y los demás errores quedan igual.
	 */
	public static function point_here( $args, $name = '' ) {
		if ( ! in_array( (string) $name, array( 'elementor/get-widget-schema', 'elementor/build-composition' ), true ) || ! is_array( $args ) || ! is_callable( $args['execute_callback'] ?? null ) ) {
			return $args;
		}
		$run                      = $args['execute_callback'];
		$args['execute_callback'] = function ( $input = null ) use ( $run ) {
			$result = call_user_func( $run, $input );
			return is_wp_error( $result ) ? self::pointer( $result, is_array( $input ) ? $input : array() ) : $result;
		};
		return $args;
	}

	/**
	 * El mismo error, o el que manda a esta herramienta si lo que se buscaba era un widget de listado que el constructor
	 * no conoce. Un «no encontrado» sólo cuenta al pedir el esquema de un widget (en build-composition es la página o el
	 * elemento padre que no existe), y nunca con las etiquetas atómicas (`e-…`).
	 */
	public static function pointer( $error, array $input ) {
		$schema = isset( $input['widget_type'] );
		$wanted = $schema ? array( (string) $input['widget_type'] ) : array();
		if ( ! $schema && is_string( $input['xml_structure'] ?? null ) && preg_match_all( '/<([a-z][a-z0-9_-]*)/i', $input['xml_structure'], $m ) ) {
			$wanted = array_diff( $m[1], array( 'theme-post-title', 'theme-post-excerpt', 'theme-post-content', 'theme-post-featured-image' ) );
		}
		$wanted = array_values( preg_grep( '/^e-/i', (array) preg_grep( self::LISTING_NAMES, $wanted ), PREG_GREP_INVERT ) );
		$codes  = array_merge( array( 'elementor_v3_not_supported', 'elementor_unknown_type', 'elementor_invalid_child_type' ), $schema ? array( 'elementor_not_found' ) : array() );
		if ( ! $wanted || ! self::available() || ! in_array( (string) $error->get_error_code(), $codes, true ) ) {
			return $error;
		}
		return self::error( 'use_this', 'Los listados de publicaciones («' . self::clip( $wanted[0], 40 ) . '») no se arman aquí, pero SÍ se puede: usa digitalisimo-ia/dynamic-list. Con action add pone una sección que se actualiza sola; con action convert cambia por listados automáticos las tarjetas escritas a mano que ya tiene la página. No digas que no se puede.' );
	}

	/**
	 * El documento al que apunta una llamada que no trae `post_id`: el de `page` (su título, o «portada») o el del cambio
	 * que se deshace (`change_id`). Con él el Asistente toma el candado de ese documento y sabe si cambió desde la tarjeta
	 * (filtro `digitalisimo_ai_assistant_doc_id`). Sólo lo que es de esta herramienta: un `page` de texto con una de sus
	 * acciones, y un `change_id` que está en su registro.
	 */
	public static function doc_id( $id, $input = array() ) {
		if ( (int) $id > 0 || ! is_array( $input ) ) {
			return $id;
		}
		$action = is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( 'undo' === $action ) {
			$change = is_string( $input['change_id'] ?? null ) ? trim( $input['change_id'] ) : '';
			$entry  = '' !== $change ? self::get( $change ) : null;
			return $entry ? (int) ( $entry['post'] ?? 0 ) : $id;
		}
		$page = is_string( $input['page'] ?? null ) && ! is_numeric( $input['page'] ) ? self::clean( $input['page'] ) : '';
		if ( '' === $page || ! in_array( $action, array_merge( self::READS, self::ACTIONS ), true ) ) {
			return $id;
		}
		$found = self::page_by_title( $page );
		return is_wp_error( $found ) ? $id : (int) $found;
	}

	/** Un borrador que creó esta conversación se ajusta sin tarjeta, como con build-composition. */
	public static function draft_editors( $names ) {
		$names   = is_array( $names ) ? $names : array();
		$names[] = self::NAME;
		return array_values( array_unique( $names ) );
	}

	/**
	 * Sólo `add` (que pone algo nuevo en el `post_id` que trae) cuenta como ajustar un borrador. `convert` quita elementos
	 * de la página y `undo` quita la sección: van siempre a la tarjeta, también en un borrador propio. Y `add` con
	 * `replace` sólo si la sección sigue exactamente como la dejó la herramienta (untouched()).
	 */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( self::NAME !== (string) ( is_array( $entry ) ? ( $entry['name'] ?? '' ) : '' ) ) {
			return $mode;
		}
		$input = is_array( $input ) ? $input : array();
		if ( 'add' !== (string) ( $input['action'] ?? '' ) ) {
			return '';
		}
		$replace = is_scalar( $input['replace'] ?? null ) ? (string) $input['replace'] : '';
		if ( '' !== $replace && ! self::untouched( (int) ( is_numeric( $input['post_id'] ?? null ) ? $input['post_id'] : 0 ), $replace ) ) {
			return ''; // Una sección que alguien tocó después: cambiarla se confirma.
		}
		return $mode;
	}

	/**
	 * La regla para el modelo, sólo en los sitios que publican seguido (blog, noticias o catálogo): va en la parte
	 * variable de las instrucciones (el filtro `digitalisimo_ai_assistant_context`), así no cuenta en los sitios que no
	 * tienen qué listar ni cambia el prefijo que la API guarda en caché.
	 */
	public static function context( $text ) {
		$text = is_string( $text ) ? $text : '';
		if ( ! self::available() || ! self::has_listing() ) {
			return $text;
		}
		$rule = self::RULE;
		return '' === trim( $text ) ? $rule : rtrim( $text ) . "\n" . $rule;
	}

	/** ¿El sitio tiene algo que listar? (un tipo con ENOUGH publicaciones o más). */
	public static function has_listing() {
		if ( ! function_exists( 'wp_count_posts' ) ) {
			return false;
		}
		foreach ( array_slice( array_keys( self::types() ), 0, 6 ) as $type ) {
			$counts = wp_count_posts( $type );
			if ( is_object( $counts ) && (int) ( $counts->publish ?? 0 ) >= self::ENOUGH ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sin paginación no hace falta contar todas las entradas del tipo (en un sitio con decenas de miles, esa cuenta
	 * recorre el índice entero en cada listado): la consulta se queda en su LIMIT. Sólo en las secciones de esta
	 * herramienta (QUERY_ID) y mientras el listado siga sin paginar.
	 */
	public static function bound_query( $query, $widget = null ) {
		if ( ! is_object( $query ) || ! method_exists( $query, 'set' ) ) {
			return;
		}
		if ( is_object( $widget ) && method_exists( $widget, 'get_settings' ) && '' !== (string) $widget->get_settings( 'pagination_type' ) ) {
			return;
		}
		$query->set( 'no_found_rows', true );
	}

	/** El listado decide si pinta por `found_posts`: sin la cuenta, lo que hay es lo que trajo la consulta. */
	public static function bound_results( $query, $widget = null ) {
		if ( ! is_object( $query ) || ! is_object( $widget ) || ! method_exists( $widget, 'get_settings' ) ) {
			return;
		}
		if ( empty( $query->query_vars['no_found_rows'] ) || self::QUERY_ID !== (string) $widget->get_settings( 'posts_query_id' ) ) {
			return;
		}
		if ( empty( $query->found_posts ) ) {
			$query->found_posts = (int) ( $query->post_count ?? 0 );
		}
	}

	public static function definition() {
		return array(
			'label'               => 'Sección que se actualiza sola',
			// Corta a propósito: cuenta en cada petición al modelo (tests/ia-assistant-contexto.php, C6). El detalle de cada
			// parámetro lo da options (HOW_TO) y los valores que no valen los dice cada error. Los parámetros de uso raro
			// (taxonomy, order, position) no van en el esquema: se aceptan igual y options los explica. `plan_seal` lo pone
			// el servidor al confirmar la tarjeta: no se le enseña al modelo. La última frase está porque, tras el primer
			// turno, el historial recorta lo que dijo options: sin ella el modelo ya no ve `position` ni la forma de
			// `sections`. El esquema no cierra las claves: las comprueba plan() (checked()).
			'description'         => "Lista de publicaciones (entradas, productos; todo el sitio o una categoría) en una página del constructor. Para 'lo último' o 'las últimas de X': nunca copies títulos ni fotos a mano. Llama primero options (con post_id o page): explica add, convert (tarjetas a mano por listas; di lo de sin_cambiar) y undo. position: start o end; convert: sections [{section: título}]; sin ella, todas.",
			'category'            => class_exists( 'Digitalisimo_AI_Assistant_Ability' ) ? Digitalisimo_AI_Assistant_Ability::CATEGORY : 'digitalisimo-ia',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'action' ),
				'properties' => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post_id'   => array( 'type' => 'integer' ),
					'page'      => array( 'type' => 'string' ),
					'type'      => array( 'type' => 'string' ),
					'term'      => array( 'type' => 'string' ),
					'count'     => array( 'type' => 'integer' ),
					'layout'    => array( 'type' => 'string', 'enum' => array_keys( self::LAYOUTS ) ),
					'show'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'title'     => array( 'type' => 'string' ),
					'no_repeat' => array( 'type' => 'boolean' ),
					'sections'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'after'     => array( 'type' => 'string' ),
					'replace'   => array( 'type' => 'string' ),
					'change_id' => array( 'type' => 'string' ),
				),
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Permiso y lectura.                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Por el MCP, WordPress cambia cualquier negativa del permiso por un «sin permiso» sin motivo. Que la persona tenga
	 * cambios confirmados sin publicar no es un permiso que falte: lo dice execute(), con su motivo (el plan se arma igual).
	 */
	public static function permission( $input = null ) {
		$can = parent::permission( $input );
		return is_wp_error( $can ) && in_array( $can->get_error_code(), array( self::ERR . 'pending', self::ERR . 'sanitized' ), true ) && ! ( class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( self::NAME ) ) ? true : $can;
	}

	protected static function can( $action, array $input ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return self::forbidden( 'Tu usuario no puede editar páginas.' );
		}
		if ( 'options' === $action && ( isset( $input['post_id'] ) || isset( $input['page'] ) ) ) {
			$post = self::document( $input );
			return is_wp_error( $post ) ? $post : true;
		}
		// En add y undo, quién puede cambiar qué lo dice el plan con el documento de ese cambio.
		return true;
	}

	protected static function read( $action, array $input ) {
		$out = array( 'tipos' => array() );
		foreach ( array_slice( self::types(), 0, 6, true ) as $name => $object ) {
			$counts = function_exists( 'wp_count_posts' ) ? wp_count_posts( $name ) : null;
			$row    = array( 'type' => (string) $name, 'nombre' => self::type_label( $object ), 'publicadas' => is_object( $counts ) ? (int) ( $counts->publish ?? 0 ) : 0, 'clasificaciones' => array() );
			foreach ( array_slice( self::taxonomies( $name ), 0, 4, true ) as $tax => $tax_object ) {
				$terms = self::terms( array( 'taxonomy' => $tax, 'orderby' => 'count', 'order' => 'DESC', 'number' => 20, 'hide_empty' => true ) );
				if ( ! $terms ) {
					continue;
				}
				$row['clasificaciones'][] = array(
					'taxonomy' => (string) $tax,
					'nombre'   => self::tax_label( $tax_object ),
					'mas_usadas' => array_map(
						function ( $term ) {
							return array( 'nombre' => self::clip( (string) $term->name, 60 ), 'publicadas' => (int) $term->count );
						},
						$terms
					),
				);
			}
			$out['tipos'][] = $row;
		}
		$out['disenos'] = array();
		foreach ( self::LAYOUTS as $layout => $info ) {
			$out['disenos'][] = array( 'layout' => $layout, 'es' => $info['what'], 'cuantas' => $info['count'], 'muestra' => $info['show'] );
		}
		$out['ordenes']   = array_keys( self::ORDERS );
		$out['como_usar'] = self::HOW_TO;
		$out['nota']    = self::NO_VIEWS . ' ' . self::LIMITS;
		if ( ! self::widget_ready() ) {
			$out['nota'] = 'Para poner estas secciones hace falta DIGITALÍSIMO Elements activo en este sitio. ' . $out['nota'];
		}
		if ( isset( $input['post_id'] ) || isset( $input['page'] ) ) {
			$post = self::document( $input );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$loaded = self::load( (int) $post->ID );
			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}
			$out['post_id']   = (int) $post->ID;
			$out['donde']     = self::where( $post );
			$out['secciones'] = array();
			$out['listados']  = array();
			foreach ( array_slice( $loaded['tree'], 0, 40 ) as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$out['secciones'][] = self::first_text( $el );
				foreach ( self::ours( $el ) as $mine ) {
					$out['listados'][] = self::describe( $mine );
				}
			}
			$rejected = array();
			$fixed    = Digitalisimo_AI_Fixed_Cards::find( $loaded['tree'], array( __CLASS__, 'resolve' ), $rejected, array( __CLASS__, 'known' ) );
			if ( $fixed ) {
				$out['tarjetas_fijas'] = array();
				foreach ( array_slice( $fixed, 0, 2 * self::MAX_SECTIONS ) as $block ) {
					$out['tarjetas_fijas'][] = array_filter( array( 'section' => '' !== $block['title'] ? self::clip( $block['title'], 80 ) : (string) $block['parts'][0], 'tarjetas' => (int) $block['cards'], 'layout' => $block['layout'], 'por_fila' => (int) $block['columns'], 'type' => (string) $block['type'], 'solo_en' => (string) $block['hidden'] ) );
				}
				$out['nota'] .= ' tarjetas_fijas son secciones hechas a mano con publicaciones del sitio: con action convert pasan a actualizarse solas.';
			}
			if ( $rejected ) {
				$out['no_convertibles'] = self::left( $rejected, 8 );
				$out['nota']           .= ' no_convertibles parecen de tarjetas pero convert no las toca (motivo): no prometas cambiarlas.';
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		if ( ! self::widget_ready() ) {
			return new WP_Error( self::ERR . 'needs_elements', 'Para poner una sección que se actualiza sola hace falta DIGITALÍSIMO Elements activo en este sitio (el listado es suyo).', array( 'status' => 422, 'digitalisimo_setting' => true ) );
		}
		// Antes que nada: una clave mal nombrada o un valor que no existe no se ignoran (se haría otra cosa que la pedida).
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$post = self::document( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( (int) $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierta ' . self::where( $post ) . ' en el editor ahora: no la cambio para no pisar lo que está haciendo. Inténtalo cuando la cierre.', 423 );
		}
		if ( 'convert' === (string) ( $input['action'] ?? '' ) ) {
			return self::plan_convert( $post, $input );
		}
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree  = $loaded['tree'];
		$place = self::place( $tree, $input );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		// Con replace sólo cambia lo que se pide: el tipo, la categoría, el orden, lo que muestra, cuántas y si repite se
		// quedan como los tiene la sección (had()), igual que su diseño (like()) y su título (refit()).
		$had  = '' !== $place['replace'] ? self::had( $place['previous'] ) : null;
		if ( $had && in_array( (string) $had['type'], array( 'by_id', 'current_query', 'related' ), true ) ) {
			return self::error( 'hand_picked', 'Ese listado no muestra «lo último» de un tipo de contenido: en el editor le pusieron ' . ( 'by_id' === $had['type'] ? 'publicaciones elegidas a mano' : 'una consulta propia (la de la página o «relacionadas»)' ) . ', y replace no la cambia. No cambié nada. Se ajusta en el editor, o pon otra sección con action add.', 422 );
		}
		$type = self::type( '' !== self::clean( $input['type'] ?? '', 60 ) ? $input['type'] : ( $had ? $had['type'] : '' ) );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$layout = isset( $input['layout'] ) ? (string) $input['layout'] : 'grid';
		$count  = isset( $input['count'] ) ? (int) $input['count'] : ( $had ? (int) $had['count'] : (int) self::LAYOUTS[ $layout ]['count'] );
		if ( 'featured' === $layout && $count < 2 ) {
			return self::error( 'count', 'El diseño featured lleva una grande y al menos una chica: pide 2 o más, o usa grid con 1.' );
		}
		$order = isset( $input['order'] ) ? (string) $input['order'] : ( $had && '' !== (string) $had['order'] ? (string) $had['order'] : 'recent' );
		// Cómo se dice el orden: el que se pide o, si no se pide, el que el listado tiene de verdad (también ascendente o al azar).
		$order_words = ! isset( $input['order'] ) && $had ? (string) $had['order_words'] : self::ORDERS[ $order ][3];
		// Lo que muestra: lo pedido; si no, lo que ya mostraba, también con OTRO diseño (se traslada). Sólo al salir de
		// unos titulares se usa lo que el diseño nuevo muestra por omisión: no llevan foto por su diseño, no porque
		// alguien la quitara.
		// (o el mismo, si en el editor le cambiaron la piel al listado: la piel real es la que cuenta).
		$redo  = $had && isset( $input['layout'] ) && ( $layout !== (string) $had['layout'] || self::off_skin( $place['previous'] ) );
		$show  = isset( $input['show'] ) ? (array) $input['show'] : ( $had && ! ( $redo && 'headlines' === (string) $had['layout'] ) ? (array) $had['show'] : self::LAYOUTS[ $layout ]['show'] );
		if ( 'headlines' === $layout ) {
			$show = array_values( array_diff( $show, array( 'image' ) ) );
		}
		$term  = null;
		$given = self::clean( $input['term'] ?? '' );
		if ( '' !== $given && '*' !== $given ) {
			$term = self::term( $given, (string) $type->name, self::clean( $input['taxonomy'] ?? '', 60 ) );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
		} elseif ( '' === $given && $had && $had['gone'] ) {
			return self::error( 'term_gone', 'La categoría que mostraba esa sección ya no existe: di con term cuál va ahora (o "*" para todo el sitio). No cambié nada.', 422 );
		} elseif ( '' === $given && $had && $had['term'] && (string) $type->name === (string) $had['type'] ) {
			$term = $had['term']; // La de antes. Para todo el sitio se pide term "*".
		}
		$no_repeat = array_key_exists( 'no_repeat', $input ) ? ! empty( $input['no_repeat'] ) : ( $had ? (bool) $had['no_repeat'] : false );
		// ¿Hay algo que mostrar hoy? Sólo los N primeros identificadores: nunca se cuentan ni se cargan todas.
		$ids = self::sample( (string) $type->name, $term, $count, $order );
		if ( ! $ids ) {
			return self::empty_error( $type, $term );
		}
		if ( $no_repeat ) {
			// Con «no repetir» sale lo que no muestran ya los listados de arriba: si no queda nada, tampoco hay sección.
			$above = self::shown_above( '' !== $place['replace'] ? self::listings_before( $tree, $place['replace'] ) : self::listings( array( 'elements' => array_slice( $tree, 0, (int) $place['index'] ) ) ) );
			$ids   = $above ? self::sample( (string) $type->name, $term, $count, $order, $above ) : $ids;
			if ( ! $ids ) {
				return self::error( 'empty', 'Con no_repeat esta sección quedaría vacía: los listados que van arriba en la página ya muestran todo lo que hay' . ( $term ? ' de «' . self::clip( (string) $term->name, 60 ) . '»' : '' ) . '. No armé nada. Se puede poner sin no_repeat, más arriba, o con otra categoría: pregunta cuál.', 404 );
			}
		}
		$usual = $term ? self::clip( (string) $term->name, 120 ) : 'Lo más reciente'; // El título que pone la herramienta si no se pide otro.
		$title = isset( $input['title'] ) ? self::clean( $input['title'], 120 ) : $usual;
		$spec  = array(
			'type'      => (string) $type->name,
			'term'      => $term ? (int) $term->term_taxonomy_id : 0,
			'taxonomy'  => $term ? (string) $term->taxonomy : '',
			'badge'     => self::badge_taxonomy( (string) $type->name, $term ),
			'count'     => $count,
			'layout'    => $layout,
			'show'      => $show,
			'title'     => $title,
			'order'     => $order,
			'no_repeat' => $no_repeat,
			'container' => self::containers(),
			'width'     => self::content_width( $post ),
			'exclude'   => self::hidden_terms( (string) $type->name ),
		);
		$bg = '';
		if ( '' !== $place['replace'] && ! isset( $input['layout'] ) ) {
			// Cambiar un listado («ahora que sean seis») no le cambia el diseño: mismas columnas, mismo marco, mismo título.
			$spec = self::like( $spec, $place['previous'] );
			if ( $had && ! isset( $input['show'] ) ) {
				$spec['show'] = (array) $had['show']; // Lo que muestra de verdad (unos titulares a los que les pusieron foto, también).
			}
		}
		if ( '' !== $place['replace'] ) {
			// Un listado puesto dentro de otra sección (convert) se cambia igual: en su lugar, con su ancho y sin otro título.
			$spec = self::fit( $spec, Digitalisimo_AI_Fixed_Cards::locate( $tree, $place['replace'] ), $bg );
			unset( $spec['lost'] );
			if ( ! empty( $spec['bare'] ) && ! isset( $input['title'] ) ) {
				$spec['title'] = '';
			}
		}
		$section = self::build( $spec, self::palette( 'grid' === $spec['layout'], $tree, $bg ) );
		$retitle = null;
		$note    = '';
		$told    = '';
		$changes = array();
		if ( '' !== $place['replace'] ) {
			// Con otro diseño: el gemelo, la sección como la herramienta la haría hoy con el diseño que tiene (sin copiarle
			// nada al listado: ni columnas ni tamaños). Lo que el listado tiene igual que su gemelo lo puso ella y sigue al
			// diseño nuevo; lo demás es de la persona y se traslada.
			$skin = self::listing_settings( self::listings( $place['previous'] )[0] ?? array() )['skin'];
			$twin = $redo ? self::build( array_merge( $spec, array( 'layout' => (string) $had['layout'], 'plain' => 'classic' === $skin ) ), self::palette( 'grid' === (string) $had['layout'], $tree, $bg ) ) : null;
			// Sólo cambia el listado (y el título que puso la herramienta, si sigue siendo el suyo o se pide otro): lo demás se queda.
			$section = self::refit( $place['previous'], $section, $spec, $input, $usual, $retitle, $note, $told, $changes, $twin );
			if ( is_wp_error( $section ) ) {
				return $section;
			}
		}
		$missing = 0;
		if ( in_array( 'image', $show, true ) ) {
			foreach ( $ids as $id ) {
				$missing += get_post_meta( (int) $id, '_thumbnail_id', true ) ? 0 : 1;
			}
		}
		$after = self::placed( $tree, $place, $section );
		$dirty = self::dirty( $after, self::ids_of( $section ), $tree );
		if ( $dirty ) {
			return $dirty;
		}
		return self::sealed(
			array(
				'post'     => $post,
				'type'     => $type,
				'term'     => $term,
				'spec'     => $spec,
				'index'    => $place['index'],
				'place'    => $place['words'],
				'replace'  => $place['replace'],
				'previous' => $place['previous'],
				'section'  => $section,
				'trap'     => Digitalisimo_AI_Popup_Rules::traps( (int) $post->ID, array( 'tree' => $after ) ),
				'retitle'  => $retitle,
				'note'     => $note,
				'told'     => $told,
				'changes'  => $changes,
				'order_words' => $order_words,
				'ids'      => $ids,
				'missing'  => $missing,
				'read'     => self::print_of( $tree ),
			),
			$input
		);
	}

	/** El diseño con la sección puesta: en lugar de la que reemplaza, o en su lugar entre las demás. */
	private static function placed( array $tree, array $place, array $section ) {
		if ( '' !== $place['replace'] ) {
			return Digitalisimo_AI_Fixed_Cards::swap( $tree, array( $place['replace'] => array( $section ) ) );
		}
		array_splice( $tree, min( (int) $place['index'], count( $tree ) ), 0, array( $section ) );
		return $tree;
	}

	/** Todos los identificadores de una pieza y de lo que lleva dentro. @return string[] */
	private static function ids_of( array $el ) {
		$out = array( (string) ( $el['id'] ?? '' ) );
		foreach ( array_filter( (array) ( $el['elements'] ?? array() ), 'is_array' ) as $kid ) {
			$out = array_merge( $out, self::ids_of( $kid ) );
		}
		return $out;
	}

	/**
	 * Guardar limpia la página ENTERA a quien no tiene HTML libre. keeping() regresa lo que no se toca, menos lo que no sabe de
	 * quién es (dos piezas con el mismo identificador): si algo se perdería, no se guarda (Page_Widgets::scrubbed()).
	 *
	 * @return WP_Error|null
	 */
	private static function dirty( array $after, array $mine, array $before ) {
		$why = Digitalisimo_AI_Page_Widgets::scrub_note( $after, $mine, $before );
		return '' !== $why ? self::error( 'sanitized', $why, 422 ) : null;
	}

	/** `undo` también comprueba sus claves: con una mal nombrada (`change`) deshacía lo último en vez del cambio pedido. */
	public static function undo_plan( array $input ) {
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, array( 'action', 'change_id', 'post_id', 'page' ), true ) ) {
				continue;
			}
			$known = in_array( $key, array_merge( self::KEYS['add'], self::KEYS['convert'] ), true );
			if ( $known && self::empty_value( $value ) ) {
				continue;
			}
			return self::error( $known ? 'misplaced' : 'unknown_key', ( $known ? self::quoted( $key ) . ' no se usa con action undo.' : 'No existe el parámetro ' . self::quoted( self::clip( $key, 40 ) ) . '.' ) . ' Con action undo sólo valen change_id (sin él, el último cambio de la persona) y post_id. No deshice nada.' );
		}
		if ( isset( $input['change_id'] ) && ! is_scalar( $input['change_id'] ) ) {
			return self::error( 'value', 'change_id debe ser un texto. No deshice nada.' );
		}
		$plan = parent::undo_plan( $input );
		if ( ! is_wp_error( $plan ) && isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) && (int) $input['post_id'] > 0 && (int) ( $plan['entry']['post'] ?? 0 ) !== (int) $input['post_id'] ) {
			return self::error( 'other_page', 'Ese cambio es de otra página (' . self::clip( (string) ( $plan['entry']['where'] ?? '' ), 80 ) . '), no de la que dices: no deshice nada. Repite con su change_id y sin post_id, o con el de esa página.', 422 );
		}
		return $plan;
	}

	private static function empty_value( $value ) {
		return null === $value || '' === $value || array() === $value || ( is_string( $value ) && '' === trim( $value ) );
	}

	/** El valor como lo entiende la herramienta (su nombre o como se suele decir), o '' si no existe. */
	private static function value( $kind, $raw ) {
		$key = is_scalar( $raw ) ? self::norm( (string) $raw ) : '';
		foreach ( self::ALIASES[ $kind ] as $name => $words ) {
			if ( $key === $name || in_array( $key, $words, true ) ) {
				return (string) $name;
			}
		}
		return '';
	}

	/**
	 * Diseño, cuántas y qué mostrar (y, fuera de sections, orden y lugar) de una petición, ya en los nombres de la
	 * herramienta; el que no existe es un error que dice los que valen. Vacío es «no se pidió».
	 *
	 * @return array|WP_Error
	 */
	private static function values( array $in, $root ) {
		foreach ( array( 'layout', 'count', 'show', 'order', 'position' ) as $key ) {
			if ( array_key_exists( $key, $in ) && ( null === $in[ $key ] || array() === $in[ $key ] || ( is_string( $in[ $key ] ) && '' === trim( $in[ $key ] ) ) ) ) {
				unset( $in[ $key ] ); // También show: [] (un modelo lo manda de relleno): sólo el título se pide con ["title"].
			}
		}
		foreach ( array( 'section', 'type', 'term', 'taxonomy', 'title', 'after', 'replace', 'page', 'layout', 'order', 'position' ) as $key ) {
			if ( isset( $in[ $key ] ) && ! is_scalar( $in[ $key ] ) ) {
				return self::error( 'value', $key . ' debe ser un texto, no una lista. No cambié nada.' );
			}
		}
		if ( isset( $in['layout'] ) ) {
			$in['layout'] = self::value( 'layout', $in['layout'] );
			if ( '' === $in['layout'] ) {
				return self::error( 'layout', 'Ese diseño no existe: usa ' . self::join( array_keys( self::LAYOUTS ), ' o ' ) . '. No cambié nada.' );
			}
		}
		if ( isset( $in['count'] ) ) {
			if ( ! is_numeric( $in['count'] ) || (int) $in['count'] < 1 || (int) $in['count'] > self::MAX_COUNT ) {
				return self::error( 'count', 'Una sección muestra de 1 a ' . self::MAX_COUNT . ' (count): para más, lo normal es enlazar al archivo de la categoría. No cambié nada.' );
			}
			$in['count'] = (int) $in['count'];
		}
		if ( isset( $in['show'] ) ) {
			$show = is_string( $in['show'] ) ? explode( ',', $in['show'] ) : $in['show'];
			$out  = array();
			foreach ( is_array( $show ) ? $show : array( $show ) as $one ) {
				$name = self::value( 'show', $one );
				if ( '' === $name && in_array( is_scalar( $one ) ? self::norm( (string) $one ) : '', array( 'title', 'titulo', 'titulos' ), true ) ) {
					continue; // El título sale siempre.
				}
				if ( '' === $name ) {
					return self::error( 'show', 'show admite ' . self::join( array_keys( self::SHOW ) ) . ' (el título sale siempre): ' . self::quoted( self::clip( is_scalar( $one ) ? (string) $one : '…', 30 ) ) . ' no existe. No cambié nada.' );
				}
				$out[] = $name;
			}
			$in['show'] = array_values( array_intersect( array_keys( self::SHOW ), $out ) );
		}
		if ( $root && isset( $in['order'] ) ) {
			$in['order'] = self::value( 'order', $in['order'] );
			if ( '' === $in['order'] ) {
				return self::error( 'order', 'Sólo se ordena por lo que el sitio sabe: ' . self::join( array_keys( self::ORDERS ), ' o ' ) . '. ' . self::NO_VIEWS );
			}
		}
		if ( $root && isset( $in['position'] ) ) {
			$in['position'] = self::value( 'position', $in['position'] );
			if ( '' === $in['position'] ) {
				return self::error( 'position', 'position es start (al principio de la página) o end (al final). Para ponerla después de una sección, usa after con un texto de esa sección. No cambié nada.' );
			}
		}
		return $in;
	}

	/**
	 * La petición de add o convert, comprobada: sólo las claves que la acción entiende (también dentro de sections) y
	 * sólo valores que existen, ya en su nombre. El esquema no cierra las claves (cada palabra suya cuenta en cada
	 * petición al modelo), así que se cierra aquí: con una clave mal puesta, `convert` cambiaría TODAS las secciones
	 * en vez de la pedida.
	 *
	 * @return array|WP_Error
	 */
	private static function checked( array $input ) {
		$action = 'convert' === (string) ( $input['action'] ?? '' ) ? 'convert' : 'add';
		$valid  = self::join( array_values( array_diff( self::KEYS[ $action ], array( 'action', 'plan_seal' ) ) ) );
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, self::KEYS[ $action ], true ) ) {
				continue;
			}
			$known = in_array( $key, array_merge( self::KEYS['add'], self::KEYS['convert'], self::KEYS['section'], array( 'change_id' ) ), true );
			if ( $known && self::empty_value( $value ) ) {
				unset( $input[ $key ] ); // Una clave de otra acción que llega vacía no pide nada.
				continue;
			}
			if ( 'convert' === $action && 'section' === $key ) {
				return self::error( 'misplaced', 'En convert la sección se pide dentro de sections: [{"section": "su título"}] ([{"section": "*"}] son todas). No cambié nada.' );
			}
			if ( 'convert' === $action && in_array( $key, array( 'term', 'taxonomy' ), true ) ) {
				return self::error( 'misplaced', 'En convert, ' . $key . ' va dentro de sections, junto a su sección: [{"section": "su título", "term": "la categoría"}]. No cambié nada.' );
			}
			if ( 'convert' === $action && 'title' === $key ) {
				return self::error( 'misplaced', 'convert no cambia títulos (cada sección conserva el suyo): quita title. Para elegir secciones, sections: [{"section": "su título"}]. No cambié nada.' );
			}
			if ( 'convert' === $action && in_array( $key, array( 'after', 'position', 'replace' ), true ) ) {
				return self::error( 'misplaced', 'convert cambia las tarjetas en su lugar: ' . $key . ' es de action add. Para elegir secciones, sections: [{"section": "su título"}]. No cambié nada.' );
			}
			if ( $known ) {
				return self::error( 'misplaced', self::quoted( $key ) . ' no se usa con action ' . $action . ' (es de ' . ( 'change_id' === $key ? 'undo' : ( in_array( $key, array( 'sections', 'section' ), true ) ? 'convert' : 'add' ) ) . '). Con ' . $action . ' valen: ' . $valid . '. No cambié nada.' );
			}
			return self::error( 'unknown_key', 'No existe el parámetro ' . self::quoted( self::clip( $key, 40 ) ) . '. Con action ' . $action . ' valen: ' . $valid . '. No cambié nada.' );
		}
		$input = self::values( $input, true );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$has = function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] );
		};
		if ( 'add' === $action ) {
			if ( $has( 'replace' ) && ( $has( 'after' ) || $has( 'position' ) ) ) {
				return self::error( 'misplaced', 'replace cambia la sección donde está: no la mueve. Quita ' . ( $has( 'after' ) ? 'after' : 'position' ) . ' (para moverla, deshaz y ponla de nuevo). No cambié nada.' );
			}
			if ( $has( 'after' ) && $has( 'position' ) ) {
				return self::error( 'misplaced', 'Dónde va se dice de una sola forma: after (después de una sección) o position (start o end), no las dos. No cambié nada.' );
			}
			if ( $has( 'taxonomy' ) && ( ! $has( 'term' ) || '*' === trim( (string) $input['term'] ) ) ) {
				return self::error( 'misplaced', 'taxonomy sólo sirve junto a term (para decir de cuál es ese nombre): falta term. No cambié nada.' );
			}
			if ( isset( $input['replace'] ) && $has( 'replace' ) && '' === preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $input['replace'] ) ) {
				return self::error( 'not_ours', 'Esa no es una sección que haya puesto esta herramienta en la página (action options con post_id las lista).', 404 );
			}
		}
		if ( 'convert' !== $action || ! array_key_exists( 'sections', $input ) ) {
			return $input;
		}
		$list = $input['sections'];
		if ( self::empty_value( $list ) ) {
			unset( $input['sections'] );
			return $input;
		}
		if ( is_array( $list ) && array_key_exists( 'section', $list ) ) {
			$list = array( $list ); // Un solo objeto en lugar de la lista: se entiende.
		}
		$shape = 'sections es una lista de objetos, uno por sección: [{"section": "su título o su id"}] ([{"section": "*"}] son todas). No cambié nada.';
		if ( ! is_array( $list ) || array_values( $list ) !== $list ) {
			return self::error( 'sections', $shape );
		}
		$names = array();
		foreach ( $list as $i => $want ) {
			if ( ! is_array( $want ) || ! is_scalar( $want['section'] ?? null ) || '' === trim( (string) $want['section'] ) ) {
				return self::error( 'sections', $shape );
			}
			foreach ( array_keys( $want ) as $key ) {
				if ( ! in_array( (string) $key, self::KEYS['section'], true ) ) {
					return self::error( 'unknown_key', 'Dentro de sections no existe ' . self::quoted( self::clip( (string) $key, 40 ) ) . ': valen ' . self::join( self::KEYS['section'] ) . ' (order y no_repeat van fuera, para todas). No cambié nada.' );
				}
			}
			$want = self::values( $want, false );
			if ( is_wp_error( $want ) ) {
				return $want;
			}
			if ( '*' === trim( (string) $want['section'] ) && count( $want ) > 1 ) {
				return self::error( 'sections', 'Con {"section": "*"} (todas) no van más datos: cada sección queda con su categoría y su acomodo. Para dar term, layout, count o show a una, nómbrala: [{"section": "su título", …}]. No cambié nada.' );
			}
			if ( '' !== trim( (string) ( $want['taxonomy'] ?? '' ) ) && '' === trim( (string) ( $want['term'] ?? '' ) ) ) {
				return self::error( 'misplaced', 'taxonomy sólo sirve junto a term (para decir de cuál es ese nombre): falta term. No cambié nada.' );
			}
			$name = self::norm( (string) $want['section'] );
			if ( isset( $names[ $name ] ) ) {
				return self::error( 'sections', 'La sección ' . self::quoted( self::clip( (string) $want['section'], 60 ) ) . ' está dos veces en sections: déjala una vez. No cambié nada.' );
			}
			$names[ $name ] = true;
			$list[ $i ]     = $want;
		}
		$input['sections'] = $list;
		return $input;
	}

	/**
	 * Lo que muestra hoy una sección de esta herramienta, leído de sus listados: lo que un `replace` no pide se queda así.
	 *
	 * @return array|null type, term (el término, o null: todo el sitio), order (y cómo se dice), show, count y no_repeat.
	 */
	private static function had( $section ) {
		$all = is_array( $section ) ? self::listings( $section ) : array();
		if ( ! $all ) {
			return null;
		}
		$l     = self::listing_settings( $all[0] );
		$order = ''; // Queda vacío si el orden no es uno de los que pone la herramienta (ascendente, al azar…).
		foreach ( self::ORDERS as $name => $how ) {
			if ( $how[0] === $l['orderby'] && $how[2] === $l['order'] ) {
				$order = (string) $name;
				break;
			}
		}
		$count = 0;
		$on    = array();
		$extra = array();
		$terms = array();
		foreach ( $all as $one ) {
			$s      = (array) ( $one['settings'] ?? array() );
			$p      = self::listing_settings( $one )['skin'] . '_';
			$count += self::listing_settings( $one )['count'];
			$terms[] = self::listing_settings( $one )['terms'];
			// De la piel en uso: si salen los títulos y el botón de «leer más», con qué texto.
			$extra[] = array(
				'titles' => 'yes' === (string) ( $s[ $p . 'show_title' ] ?? 'yes' ),
				'more'   => '' !== (string) ( $s[ $p . 'show_read_more' ] ?? 'yes' ) ? array( $s[ $p . 'read_more_text' ] ?? null, $s['__dynamic__'][ $p . 'read_more_text' ] ?? null ) : false,
			);
			// Al guardar, el editor quita lo que vale lo de fábrica: sin la clave, el resumen y la categoría SÍ salen.
			$meta   = (array) ( $s[ $p . 'meta_data' ] ?? array( 'date', 'comments' ) );
			$on     = array_merge(
				$on,
				array_filter(
					array(
						'none' !== (string) ( $s[ $p . 'thumbnail' ] ?? 'top' ) ? 'image' : '',
						in_array( 'date', $meta, true ) ? 'date' : '',
						( 'cards_' === $p && 'yes' === (string) ( $s['cards_show_badge'] ?? 'yes' ) ) || ! empty( $s['digitalisimo_post_terms'] ) ? 'category' : '',
						'yes' === (string) ( $s[ $p . 'show_excerpt' ] ?? 'yes' ) ? 'excerpt' : '',
						in_array( 'author', $meta, true ) ? 'author' : '',
					)
				)
			);
		}
		$term = $l['term'] > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $l['term'] ) : null;
		return array(
			'type'      => (string) $l['type'],
			'term'      => is_object( $term ) ? $term : null,
			'gone'      => $l['term'] > 0 && ! is_object( $term ), // Su categoría ya no existe.
			'layout'    => preg_match( '/' . preg_quote( self::CSS_CLASS, '/' ) . '--(grid|featured|list|headlines)/', (string) ( $section['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '',
			'order'     => $order,
			'order_words' => '' !== $order ? self::ORDERS[ $order ][3] : self::order_words( $l['orderby'], $l['order'] ),
			'show'      => array_values( array_intersect( array_keys( self::SHOW ), $on ) ),
			'count'     => max( 1, $count ), // Las que muestra de verdad (en el editor le pudieron poner más de doce).
			'no_repeat' => ! array_filter( $all, function ( $one ) { return ! self::listing_settings( $one )['avoid']; } ),
			'terms'     => $terms, // Las categorías de cada listado.
			'extra'     => $extra,
		);
	}

	/** Cómo se dice el orden que tiene un listado, también el que la herramienta no pone (ascendente, al azar…). */
	private static function order_words( $orderby, $order ) {
		$up    = 'asc' === (string) $order;
		$words = array(
			'post_date'     => array( 'lo más reciente', 'lo más antiguo primero' ),
			'modified'      => array( 'lo último actualizado', 'lo que lleva más tiempo sin actualizarse primero' ),
			'post_title'    => array( 'por orden alfabético inverso', 'por orden alfabético' ),
			'comment_count' => array( 'lo más comentado', 'lo menos comentado primero' ),
			'rand'          => array( 'al azar', 'al azar' ),
			'menu_order'    => array( 'en el orden que les dieron a mano', 'en el orden que les dieron a mano' ),
		);
		return isset( $words[ (string) $orderby ] ) ? $words[ (string) $orderby ][ $up ? 1 : 0 ] : 'en el orden que le pusieron en el editor';
	}

	/**
	 * La huella de un plan: qué página, qué elementos cambia (con su contenido de ese momento), por qué listado y qué
	 * deja sin tocar. No entra lo que sale hoy en el listado (eso cambia solo, es la gracia).
	 */
	public static function seal( array $plan ) {
		if ( isset( $plan['convert'] ) ) {
			$rows = array();
			foreach ( $plan['convert'] as $item ) {
				$rows[] = array( $item['block']['parts'], md5( (string) wp_json_encode( $item['previous'] ) ), $item['spec'] );
			}
			return md5( (string) wp_json_encode( array( 'convert', (int) $plan['post']->ID, $rows, $plan['skipped'] ) ) );
		}
		return md5( (string) wp_json_encode( array( 'add', (int) $plan['post']->ID, $plan['spec'], (string) $plan['replace'], (string) $plan['place'], $plan['previous'] ? md5( (string) wp_json_encode( $plan['previous'] ) ) : '' ) ) );
	}

	/**
	 * El plan con la huella que trae la entrada. La tarjeta de confirmación guarda la huella de lo que mostró y el
	 * servidor la pone en la entrada al confirmar (`plan_seal`). Se comprueba al aplicar (stale()), no al pedir permiso:
	 * así el motivo le llega entero a quien llama (el núcleo cambia cualquier negativa del permiso por un «sin permiso»).
	 */
	private static function sealed( array $plan, array $input ) {
		$plan['sealed'] = isset( $input['plan_seal'] ) && is_string( $input['plan_seal'] ) ? $input['plan_seal'] : '';
		return $plan;
	}

	/**
	 * ¿El plan ya no es el que vio la persona? Si entre la tarjeta y el «sí» la página cambió y ahora se cambiaría otra
	 * cosa (otra sección, otra categoría, otras tarjetas), no se hace nada y se vuelve a proponer.
	 *
	 * @return WP_Error|null
	 */
	private static function stale( array $plan ) {
		$given = (string) ( $plan['sealed'] ?? '' );
		if ( '' === $given || hash_equals( self::seal( $plan ), $given ) ) {
			return null;
		}
		return self::error( 'stale', 'La página cambió después de mostrarse la tarjeta y lo que se iba a cambiar ya no es lo mismo: no cambié nada. Vuelve a proponerlo (la misma llamada, sin plan_seal) para que la persona vea lo que hay ahora.', 422 );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		$stale = self::stale( $plan );
		if ( $stale ) {
			return $stale;
		}
		$lock = self::hold( $plan['post'] );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return isset( $plan['convert'] ) ? self::apply_convert( $plan ) : self::apply_add( $plan );
		} finally {
			self::release( $lock );
		}
	}

	private static function apply_add( array $plan ) {
		$post   = $plan['post'];
		// Se vuelve a leer justo antes de escribir: si alguien guardó entre el plan y este momento, no se escribe encima.
		$loaded = self::fresh( $plan );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree    = $loaded['tree'];
		$section = $plan['section'];
		if ( '' !== $plan['replace'] ) {
			$at = Digitalisimo_AI_Fixed_Cards::locate( $tree, $plan['replace'] );
			if ( null === $at || ! self::is_ours( $at['node'] ) ) {
				return self::error( 'gone', 'La sección que iba a cambiar ya no está en ' . self::where( $post ) . '. No cambié nada.', 422 );
			}
			$plan['previous'] = $at['node'];
		}
		$tree  = self::placed( $tree, $plan, $section );
		$dirty = self::dirty( $tree, self::ids_of( $section ), $loaded['tree'] );
		if ( $dirty ) {
			return $dirty;
		}
		// La copia para deshacer, ANTES de escribir.
		$id    = self::add( array( 'post' => (int) $post->ID, 'section' => (string) $section['id'], 'previous' => $plan['previous'], 'where' => self::where( $post ), 'label' => self::label( $plan ) ) );
		$saved = self::save( $loaded['doc'], $tree );
		if ( is_wp_error( $saved ) ) {
			self::drop_untouched( $id, $loaded['tree'], $post );
			return $saved;
		}
		// Cómo quedó de verdad en el documento guardado: con su huella se sabe después si alguien la cambió.
		// (Se lee del documento que devolvió el guardado, la página o su autoguardado, no volviendo a buscar cuál toca.)
		$now   = is_object( $saved ) && method_exists( $saved, 'get_elements_data' ) ? $saved->get_elements_data() : null;
		$now   = is_array( $now ) ? array_values( $now ) : array();
		$kept  = Digitalisimo_AI_Fixed_Cards::locate( $now, (string) $section['id'] );
		$kept  = $kept ? $kept['node'] : null;
		if ( null === $kept ) {
			self::drop_untouched( $id, $loaded['tree'], $post );
			return new WP_Error( self::ERR . 'not_saved', 'El constructor no guardó la sección. No pude confirmar cómo quedó ' . self::where( $post ) . ': revísala antes de repetir.', array( 'status' => 500 ) );
		}
		self::update_entry( $id, array( 'hash' => self::hash( $kept ), 'look' => self::look( $kept ) ) );
		$live = in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true );
		$out  = array(
			'ok'         => true,
			'change_id'  => $id,
			'post_id'    => (int) $post->ID,
			'section_id' => (string) $section['id'],
			'donde'      => self::where( $post ),
			'muestra'    => self::label( $plan ),
			'ahora_salen' => array_map(
				function ( $post_id ) {
					return self::clip( (string) get_the_title( (int) $post_id ), 70 );
				},
				array_slice( $plan['ids'], 0, 4 )
			),
			'estado'     => $live ? 'guardada_sin_publicar' : 'borrador',
			'nota'       => $live
				? 'La sección quedó guardada sin publicar: lo que ven los visitantes no cambió. Cuando la persona lo pida, publícala con publish-document (post_id ' . (int) $post->ID . ').'
				: 'La sección quedó en el borrador: no se ve en el sitio hasta que se publique.',
		);
		$out['nota'] .= self::$fell;
		$out = array_merge( $out, self::links( $saved, (int) $post->ID, $live ) );
		if ( count( $plan['ids'] ) < (int) $plan['spec']['count'] ) {
			$out['nota'] .= ' Hoy sólo hay ' . count( $plan['ids'] ) . ' de las ' . (int) $plan['spec']['count'] . ' pedidas: se irá llenando sola conforme se publique.';
		}
		if ( $plan['missing'] ) {
			$out['sin_foto'] = (int) $plan['missing'];
			$out['nota']    .= $plan['missing'] === count( $plan['ids'] )
				? ' Ninguna de las que salen ahora tiene imagen destacada: saldrán sin foto.'
				: ' ' . (int) $plan['missing'] . ' de las ' . count( $plan['ids'] ) . ' que salen ahora no ' . ( 1 === (int) $plan['missing'] ? 'tiene imagen destacada y sale' : 'tienen imagen destacada y salen' ) . ' sin foto.';
		}
		if ( ! empty( $plan['spec']['no_repeat'] ) ) {
			$out['nota'] .= ' No repite lo que ya muestran los listados de arriba en la misma página.';
		}
		if ( '' !== (string) ( $plan['note'] ?? '' ) ) {
			$out['titulo_sin_cambiar'] = true;
			$out['nota']              .= ' ' . $plan['note'] . ' Dilo.';
		}
		if ( '' !== (string) ( $plan['told'] ?? '' ) ) {
			$out['nota'] .= ' ' . $plan['told'] . ' Dilo.';
		}
		if ( 'product' === (string) $plan['spec']['type'] ) {
			$out['nota'] .= ' De cada producto salen su foto y su nombre, sin precio ni botón de compra: dilo.';
		}
		if ( self::sitewide( $post ) ) {
			$out['se_ve_en_todo_el_sitio'] = true;
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$out['nota'] .= ' ' . self::SELF_EDITING;
		}
		return $out;
	}

	/**
	 * La copia para deshacer se guarda antes de escribir y la huella de cómo quedó, después: una entrada sin huella es de
	 * un proceso que murió en medio (o de un guardado que falló), y «deshaz lo último» no se queda en ella.
	 */
	protected static function took_effect( array $entry ) {
		if ( ! isset( $entry['items'] ) ) {
			return '' !== (string) ( $entry['hash'] ?? '' );
		}
		foreach ( (array) $entry['items'] as $item ) {
			if ( '' === (string) ( $item['hash'] ?? '' ) ) {
				return false;
			}
		}
		return true; // También una conversión vieja, que ya no guarda sus tarjetas (KEEP_CONVERT).
	}

	protected static function undo_check( array $entry ) {
		$post = get_post( (int) ( $entry['post'] ?? 0 ) );
		if ( ! $post || 'trash' === ( $post->post_status ?? '' ) ) {
			return self::error( 'gone', 'Esa página ya no existe o está en la papelera.', 422 );
		}
		$post = self::document( array( 'post_id' => (int) $post->ID ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( (int) $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierta ' . self::where( $post ) . ' en el editor ahora. Inténtalo cuando la cierre.', 423 );
		}
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		if ( isset( $entry['items'] ) ) {
			$plan  = self::undo_check_convert( $entry, $post, $loaded['tree'] );
			$dirty = is_wp_error( $plan ) ? $plan : self::dirty_back( $loaded['tree'], $plan['map'] );
			return $dirty ? $dirty : $plan + array( 'read' => self::print_of( $loaded['tree'] ) );
		}
		$at = Digitalisimo_AI_Fixed_Cards::locate( $loaded['tree'], (string) ( $entry['section'] ?? '' ) );
		if ( null === $at ) {
			return self::error( 'gone', 'Esa sección ya no está en ' . self::where( $post ) . ': no hay nada que deshacer.', 422 );
		}
		if ( '' === (string) ( $entry['hash'] ?? '' ) || ! hash_equals( (string) $entry['hash'], self::hash( $at['node'] ) ) ) {
			return self::error( 'changed', 'Alguien cambió esa sección después: no la deshago para no perder ese cambio. Se puede quitar o ajustar en el editor.', 422 );
		}
		if ( 1 !== Digitalisimo_AI_Fixed_Cards::count_id( $loaded['tree'], (string) $entry['section'] ) ) {
			return self::error( 'same_id', self::SAME_ID, 422 );
		}
		$dirty = self::dirty_back( $loaded['tree'], array( (string) $entry['section'] => is_array( $entry['previous'] ?? null ) ? array( $entry['previous'] ) : array() ) );
		if ( $dirty ) {
			return $dirty;
		}
		return array( 'post' => $post, 'previous' => is_array( $entry['previous'] ?? null ) ? $entry['previous'] : null, 'label' => (string) ( $entry['label'] ?? '' ), 'retouched' => self::retouched( $entry['look'] ?? null, $at['node'] ) ? array( 'la sección' ) : array(), 'read' => self::print_of( $loaded['tree'] ) );
	}

	/** ¿A esta persona se le guardaría distinto lo que vuelve (o lo de al lado) al deshacer? @return WP_Error|null */
	private static function dirty_back( array $tree, array $map ) {
		$mine = array();
		foreach ( $map as $back ) {
			foreach ( array_filter( (array) $back, 'is_array' ) as $el ) {
				$mine = array_merge( $mine, self::ids_of( $el ) );
			}
		}
		return self::dirty( Digitalisimo_AI_Fixed_Cards::swap( $tree, $map ), $mine, $tree );
	}

	protected static function apply_undo( array $plan ) {
		$lock = self::hold( $plan['post'] );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return self::undo_now( $plan );
		} finally {
			self::release( $lock );
		}
	}

	private static function undo_now( array $plan ) {
		$post   = $plan['post'];
		$loaded = self::fresh( $plan );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree = $loaded['tree'];
		$map  = $plan['map'] ?? array( (string) ( $plan['entry']['section'] ?? '' ) => $plan['previous'] ? array( $plan['previous'] ) : array() );
		foreach ( array_keys( $map ) as $id ) {
			if ( 1 !== Digitalisimo_AI_Fixed_Cards::count_id( $tree, (string) $id ) ) {
				return self::error( 'gone', 'Esa sección ya no está en ' . self::where( $post ) . ' (o su identificador se repite): no deshice nada.', 422 );
			}
		}
		$dirty = self::dirty_back( $tree, $map );
		if ( $dirty ) {
			return $dirty;
		}
		$tree  = Digitalisimo_AI_Fixed_Cards::swap( $tree, $map );
		$saved = self::save( $loaded['doc'], $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		// Sólo queda como deshecho si de verdad volvió: lo de antes está, la sección no, y a esta persona no se le guardó otra cosa.
		$now  = method_exists( $saved, 'get_elements_data' ) ? (array) $saved->get_elements_data() : array();
		$back = array();
		foreach ( $map as $id => $els ) {
			foreach ( array_filter( (array) $els, 'is_array' ) as $el ) {
				$back[ (string) $el['id'] ] = true;
			}
			$back += array( (string) $id => false );
		}
		foreach ( $back as $id => $there ) {
			$back[ $id ] = $there !== ( null !== Digitalisimo_AI_Fixed_Cards::locate( $now, (string) $id ) );
		}
		if ( array_filter( $back ) || Digitalisimo_AI_Page_Widgets::came_out_different( $tree, $now ) ) {
			return new WP_Error( self::ERR . 'not_undone', 'No se deshizo bien: al guardar, el sitio dejó algo distinto de como estaba en ' . self::where( $post ) . '. Revísala en el editor (en su historial está la versión anterior). La copia para deshacer sigue guardada.', array( 'status' => 500 ) );
		}
		$live = in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true );
		$out  = array(
			'ok'      => true,
			'deshecho' => true,
			'post_id' => (int) $post->ID,
			'donde'   => self::where( $post ),
			'nota'    => ( isset( $plan['map'] ) ? 'Volvieron las tarjetas de antes en ' . self::how_many( count( $plan['map'] ), 'sección', 'secciones' ) . '.' : ( $plan['previous'] ? 'La sección volvió a como estaba.' : 'La sección se quitó.' ) ) . ( ! empty( $plan['retouched'] ) ? ' Con eso se perdieron los retoques que alguien le había hecho después a mano (colores, columnas, tamaños, ancla o quién la ve) en ' . self::join( $plan['retouched'] ) . ': dilo.' : '' ) . ( $live ? ' Quedó guardado sin publicar: si la sección ya estaba publicada, sigue a la vista hasta publicar con publish-document (post_id ' . (int) $post->ID . ').' : '' ),
		);
		$out['nota'] .= self::$fell;
		$out = array_merge( $out, self::links( $saved, (int) $post->ID, $live ) );
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Convertir: de tarjetas escritas a mano a listados que se actualizan. */
	/* ------------------------------------------------------------------ */

	/** Ajustes de un listado que deciden qué muestra y cómo se acomoda (lo demás es aspecto, que la persona pudo retocar). */
	const FUNCTIONAL = '/^(_skin$|posts_|pagination_|digitalisimo_post_terms$|(classic|cards)_(posts_per_page|columns|thumbnail$|show_|meta_data|meta_separator|badge_taxonomy|image_width|item_ratio|title_tag))/';

	/** ¿El listado, o el bloque de listados (las dos columnas de una «destacada»), que puso la herramienta? */
	private static function is_body( $el ) {
		if ( ! is_array( $el ) ) {
			return false;
		}
		if ( self::WIDGET === (string) ( $el['widgetType'] ?? '' ) ) {
			return true;
		}
		if ( 'widget' === (string) ( $el['elType'] ?? '' ) || ! self::listings( $el ) ) {
			return false;
		}
		// Un contenedor que sólo lleva listados (y contenedores): si alguien le puso otra cosa dentro, ya no es sólo eso.
		$only = function ( array $node ) use ( &$only ) {
			foreach ( (array) ( $node['elements'] ?? array() ) as $kid ) {
				if ( is_array( $kid ) && ( 'widget' === (string) ( $kid['elType'] ?? '' ) ? self::WIDGET !== (string) ( $kid['widgetType'] ?? '' ) : ! $only( $kid ) ) ) {
					return false;
				}
			}
			return true;
		};
		return $only( $el );
	}

	/**
	 * Dónde está el bloque del listado de una sección: los índices para llegar a él desde la sección ([] si es la sección
	 * misma), o null si no tiene listado. El bloque es el listado, o el elemento cuyos hijos llevan los listados (las dos
	 * columnas de una «destacada»).
	 *
	 * @return int[]|null
	 */
	private static function block_path( array $root ) {
		$path = array();
		$node = $root;
		for ( $depth = 0; $depth < 8; $depth++ ) {
			$with = array();
			foreach ( (array) ( $node['elements'] ?? array() ) as $i => $kid ) {
				if ( is_array( $kid ) && self::listings( $kid ) ) {
					if ( 'widget' === (string) ( $kid['elType'] ?? '' ) && self::WIDGET !== (string) ( $kid['widgetType'] ?? '' ) ) {
						return null; // El listado está dentro de otro widget (unas pestañas…): esa frontera no se cruza.
					}
					$with[] = $i;
				}
			}
			if ( 1 !== count( $with ) ) {
				return $with ? $path : null;
			}
			$path[] = $with[0];
			$node   = $node['elements'][ $with[0] ];
			if ( self::WIDGET === (string) ( $node['widgetType'] ?? '' ) ) {
				return $path;
			}
		}
		return null;
	}

	/** ¿El encabezado que puso esta herramienta? (lleva su marca; el de la persona, no). */
	private static function is_title( $el ) {
		return is_array( $el ) && 'heading' === (string) ( $el['widgetType'] ?? '' ) && (bool) preg_match( '/(^|\s)' . preg_quote( self::TITLE_CLASS, '/' ) . '(\s|$)/', (string) ( is_string( $el['settings']['_css_classes'] ?? null ) ? $el['settings']['_css_classes'] : '' ) );
	}

	/** Los encabezados de una sección, fuera de su listado: los de la herramienta (`ours`) y los demás (`other`). */
	private static function titles( array $node, $skip = '' ) {
		$out = array( 'ours' => array(), 'other' => array() );
		foreach ( (array) ( $node['elements'] ?? array() ) as $kid ) {
			if ( ! is_array( $kid ) || ( '' !== $skip && (string) ( $kid['id'] ?? '' ) === $skip ) ) {
				continue;
			}
			if ( in_array( (string) ( $kid['widgetType'] ?? '' ), array( 'heading', 'e-heading' ), true ) ) {
				$out[ self::is_title( $kid ) ? 'ours' : 'other' ][] = $kid;
			} elseif ( 'widget' !== (string) ( $kid['elType'] ?? '' ) ) {
				$in  = self::titles( $kid, $skip );
				$out = array( 'ours' => array_merge( $out['ours'], $in['ours'] ), 'other' => array_merge( $out['other'], $in['other'] ) );
			}
		}
		return $out;
	}

	/** El título que le pone la herramienta a una sección si no se pide otro: el nombre de su categoría o «Lo más reciente». */
	private static function usual_title( array $section ) {
		$first = self::listings( $section )[0] ?? null;
		$term  = $first ? (int) self::listing_settings( $first )['term'] : 0;
		$found = $term > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $term ) : null;
		return is_object( $found ) ? (string) $found->name : 'Lo más reciente';
	}

	/**
	 * `replace`: un cambio de AJUSTES del listado que ya está en la sección, donde esté. Nunca rearma el árbol: no quita,
	 * mueve ni envuelve nada. Sobre los ajustes actuales de cada listado se escriben sólo las claves de lo que la llamada
	 * pide (retarget()); lo demás del listado y de la sección queda igual. Lo único que puede entrar o salir es el título
	 * que puso la herramienta (su marca, is_title()): cambia si se pide otro, o solo, si sigue diciendo lo que ella puso
	 * y la categoría cambia; si no se sabe cuál es, no se toca ninguno y se dice ($note).
	 *
	 * No se puede con más de un listado o ninguno (`crowded`: no se sabe cuál), ni pasar de un listado a los dos de una
	 * «destacada» o al revés (`restructure`: sería rearmar la sección). Antes de devolver se comprueba que (a) la sección
	 * de después sólo difiere de la de antes en los ajustes de sus listados y en ese título, (b) los listados quedaron
	 * mostrando lo que la tarjeta va a decir y (c) en cada listado, clave por clave, sólo cambió lo que toca a lo que de
	 * verdad cambia o a una consecuencia que la tarjeta nombra (drift()); si no, error y no se escribe. Un parámetro que
	 * repite lo que el listado ya tiene no cambia nada, y si nada cambia, error `same`.
	 *
	 * @param array       $old     La sección como está.
	 * @param array       $built   La sección recién armada (build()): de sus listados salen los ajustes pedidos.
	 * @param string      $usual   El título que la herramienta pondría ahora.
	 * @param string|null $retitle (sale) El título nuevo si cambia ('' si se quita); null si se queda como está.
	 * @param string      $note    (sale) Lo que hay que decir del título cuando no se tocó.
	 * @param string      $told    (sale) Lo que hay que decir de los filtros del listado (qué se sustituye, qué sigue).
	 * @param array       $changes (sale) Lo que cambia del listado, en llano, sacado de la diferencia real de sus ajustes.
	 * @param array|null  $twin    Con otro diseño: la sección como la herramienta la haría hoy con el que tiene (retarget()).
	 * @return array|WP_Error
	 */
	private static function refit( array $old, array $built, array $spec, array $input, $usual, &$retitle = null, &$note = '', &$told = '', &$changes = array(), $twin = null ) {
		$retitle = null;
		$note    = '';
		$told    = '';
		$changes = array();
		$broken  = self::error( 'not_as_told', 'No pude dejar esa sección como se pidió cambiando sólo los ajustes de su listado, así que no cambié nada. Se puede ajustar en el editor, o poner otra sección con action add.', 422 );
		$crowded = self::error( 'crowded', 'Esa sección tiene ahora más de un listado (o ya no tiene el suyo): no sé cuál cambiar, así que no cambié nada. Se puede ajustar en el editor, o poner otra sección con action add.', 422 );
		$layout  = '/' . preg_quote( self::CSS_CLASS, '/' ) . '--(grid|featured|list|headlines)/';
		$was_as  = preg_match( $layout, (string) ( $old['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '';
		$mine    = self::listings( $old );
		$new     = self::listings( $built );
		if ( count( $mine ) !== ( 'featured' === $was_as ? 2 : 1 ) ) {
			return $crowded;
		}
		if ( count( $new ) !== count( $mine ) ) {
			return self::error( 'restructure', 'Pasar una sección de un listado a una «destacada» (featured: dos listados en dos columnas), o al revés, sería rearmarla, y replace sólo cambia los ajustes del listado que ya está: no cambié nada. Para ese diseño pon otra sección con action add; la anterior se quita deshaciendo su cambio (undo) o en el editor.', 422 );
		}
		$redo = isset( $input['layout'] ) && ( (string) $spec['layout'] !== $was_as || self::off_skin( $old ) );
		// Lo que de verdad cambia: un parámetro que repite lo que el listado ya tiene no cambia nada (ni arrastra otra cosa).
		$had     = (array) self::had( $old );
		$show    = array_values( array_intersect( array_keys( self::SHOW ), (array) $spec['show'] ) );
		$terms   = $spec['term'] ? array( (int) $spec['term'] ) : array();
		$typed   = '' !== self::clean( $input['type'] ?? '', 60 ) && (string) $spec['type'] !== (string) $had['type'];
		$changed = array();
		if ( isset( $input['count'] ) && (int) $spec['count'] !== (int) $had['count'] ) {
			$changed[] = 'count';
		}
		if ( $typed ) {
			$changed[] = 'type';
		}
		if ( ( $typed || '' !== self::clean( $input['term'] ?? '' ) ) && array_filter( $mine, function ( $one ) use ( $terms ) { return self::listing_settings( $one )['terms'] !== $terms; } ) ) {
			$changed[] = 'term';
		}
		if ( isset( $input['order'] ) && (string) $spec['order'] !== (string) $had['order'] ) {
			$changed[] = 'order';
		}
		if ( array_key_exists( 'no_repeat', $input ) && (bool) $spec['no_repeat'] !== (bool) $had['no_repeat'] ) {
			$changed[] = 'no_repeat';
		}
		if ( $redo ) {
			$changed[] = 'layout';
		}
		if ( isset( $input['show'] ) || $redo ) {
			foreach ( array_merge( array_diff( $show, (array) $had['show'] ), array_diff( (array) $had['show'], $show ) ) as $item ) {
				$changed[] = (string) $item;
			}
		}
		$twins = is_array( $twin ) ? self::listings( $twin ) : array();
		$sets  = array();
		$diffs = array(); // Las claves de ajustes que cambian de verdad, en todos sus listados.
		$gone  = array(); // Lo que la persona le retocó y el diseño nuevo no lleva.
		$said  = array(); // Consecuencias que la tarjeta nombra.
		foreach ( $mine as $n => $one ) {
			$id = (string) ( $one['id'] ?? '' );
			if ( '' === $id || isset( $sets[ $id ] ) || 1 !== Digitalisimo_AI_Fixed_Cards::count_id( array( $old ), $id ) ) {
				return self::error( 'same_id', self::SAME_ID, 422 );
			}
			$now  = (array) ( $one['settings'] ?? array() );
			$does = $changed;
			// La lista chica de una «destacada» se salta la grande por su posición o, con no_repeat, por «evitar duplicados».
			if ( 'featured' === $was_as && 1 === $n && in_array( 'no_repeat', $changed, true ) && (int) ( $now['posts_offset'] ?? 0 ) === ( $spec['no_repeat'] ? 1 : 0 ) ) {
				$does[] = 'skip';
			}
			// La categoría que se pide es una que ese listado excluye: no puede quedar incluida y excluida a la vez.
			if ( in_array( 'term', $changed, true ) && $terms && in_array( $terms[0], array_map( 'intval', (array) ( $now['posts_exclude_term_ids'] ?? array() ) ), true ) ) {
				$does[] = 'unexclude';
			}
			$made = (array) ( $new[ $n ]['settings'] ?? array() );
			$like = (array) ( $twins[ $n ]['settings'] ?? array() );
			$lost = array();
			$diff = array();
			$set  = self::retarget( $now, $made, $does, $spec, $like, $lost );
			// (c) La guardia: clave por clave, sólo cambió lo que toca a lo que de verdad cambia o a una consecuencia dicha.
			if ( self::drift( $now, $set, $does, $made, $like, $diff ) ) {
				return $broken;
			}
			$sets[ $id ] = $set;
			$diffs       = array_merge( $diffs, $diff );
			$gone        = array_merge( $gone, $lost );
			$said        = array_merge( $said, array_intersect( $does, array( 'skip', 'unexclude' ) ) );
		}
		// El título: sólo el de la herramienta, y sólo si se sabe cuál es (uno, con su marca).
		$given = isset( $input['title'] );
		$was   = self::usual_title( $old );
		$moved = self::norm( $was ) !== self::norm( (string) $usual ); // Cambia la categoría: el título de fábrica sería otro.
		$have  = self::titles( $old );
		$mark  = 1 === count( $have['ours'] ) ? $have['ours'][0] : null;
		$at    = self::block_path( $old );
		$new_t = null;
		$add   = null;
		if ( $mark ) {
			$now  = is_string( $mark['settings']['title'] ?? null ) ? $mark['settings']['title'] : '';
			$same = self::norm( $now ) === self::norm( $was );
			$want = $given ? (string) $spec['title'] : ( $same ? (string) $usual : $now );
			if ( $want !== $now ) {
				$new_t   = $want;
				$retitle = $want;
			} elseif ( ! $given && $moved && ! $same ) {
				$note = self::TITLE_EDITED;
			}
		} elseif ( $have['ours'] || $have['other'] ) {
			$note = $given || $moved ? self::TITLE_UNKNOWN : '';
		} elseif ( $given && '' !== (string) $spec['title'] ) {
			// No tenía ninguno y se pide: el de la herramienta, justo antes del bloque de su listado (si tiene dónde).
			$add = $at ? ( self::titles( $built )['ours'][0] ?? self::heading( (string) $spec['title'], self::palette() ) ) : null;
			if ( $add ) {
				$retitle = (string) $spec['title'];
			} else {
				$note = self::TITLE_NOWHERE;
			}
		} elseif ( ! $given && $moved && ! empty( $spec['bare'] ) ) {
			$note = self::TITLE_OUTSIDE;
		}
		$mark_id = $mark ? (string) ( $mark['id'] ?? '' ) : '';
		$spot    = $add ? (string) ( self::node_at( $old, $at )['id'] ?? '' ) : '';
		$fill    = function ( array $node ) use ( &$fill, $sets, $mark_id, $new_t, $add, $spot ) {
			$out = array();
			foreach ( (array) ( $node['elements'] ?? array() ) as $kid ) {
				$id = is_array( $kid ) ? (string) ( $kid['id'] ?? '' ) : '';
				if ( ! is_array( $kid ) ) {
					$out[] = $kid;
					continue;
				}
				if ( $add && '' !== $spot && $id === $spot ) {
					$out[] = $add;
				}
				if ( null !== $new_t && '' !== $mark_id && $id === $mark_id && self::is_title( $kid ) ) {
					if ( '' !== $new_t ) {
						$kid['settings']['title'] = $new_t;
						$out[]                    = $kid;
					}
				} elseif ( isset( $sets[ $id ] ) && self::WIDGET === (string) ( $kid['widgetType'] ?? '' ) ) {
					$kid['settings'] = $sets[ $id ];
					$out[]           = $kid;
				} else {
					$out[] = $fill( $kid ); // También dentro de un widget con hijos: es un cambio de ajustes, no de estructura.
				}
			}
			if ( isset( $node['elements'] ) || $out ) {
				$node['elements'] = $out;
			}
			return $node;
		};
		$class = function ( array $node ) use ( $layout, $spec ) {
			$node['settings']['css_classes'] = (string) preg_replace( $layout, self::CSS_CLASS . '--' . $spec['layout'], (string) ( $node['settings']['css_classes'] ?? '' ) );
			return $node;
		};
		$fresh = $class( $fill( $old ) );
		// (a) Quitando los ajustes de sus listados y el título de la herramienta, la sección es la misma de antes.
		$seen = 0;
		$rest = function ( array $node ) use ( &$rest, &$seen ) {
			$out = array();
			foreach ( (array) ( $node['elements'] ?? array() ) as $kid ) {
				if ( is_array( $kid ) && self::WIDGET === (string) ( $kid['widgetType'] ?? '' ) ) {
					$kid['settings'] = '#';
					$seen++;
				}
				if ( ! self::is_title( $kid ) ) {
					$out[] = is_array( $kid ) ? $rest( $kid ) : $kid;
				}
			}
			if ( isset( $node['elements'] ) || $out ) {
				$node['elements'] = $out;
			}
			return $node;
		};
		if ( $rest( $class( $old ) ) != $rest( $fresh ) || 2 * count( $mine ) !== $seen ) { // phpcs:ignore Universal.Operators.StrictComparisons -- mismo contenido, en cualquier orden de claves.
			return $broken;
		}
		// (b) Los listados quedaron mostrando lo que se pidió (lo que dirá la tarjeta).
		$after = self::had( $fresh );
		$plain = function ( array $list ) {
			return array_values( array_diff( $list, array( 'category' ) ) );
		};
		// Se comprueba SIEMPRE, se haya pedido o no cada cosa, contra los ajustes finales de la piel en uso: cuántas, de
		// qué tipo y categoría, en qué orden, qué muestra de cada una, si repite, y si salen los títulos y el botón.
		if ( ! $after
			|| (int) $after['count'] !== (int) $spec['count']
			|| (string) $after['type'] !== (string) $spec['type']
			|| ( in_array( 'term', $changed, true ) ? (bool) array_filter( $after['terms'], function ( $ids ) use ( $terms ) { return $ids !== $terms; } ) : $after['terms'] !== $had['terms'] )
			|| ( isset( $input['order'] ) ? (string) $after['order'] !== (string) $spec['order'] : (string) $after['order_words'] !== (string) $had['order_words'] )
			|| $plain( (array) $after['show'] ) !== $plain( $show )
			|| array_diff( (array) $after['show'], $show ) // Tampoco sale la categoría si la tarjeta no la dice.
			|| (bool) $after['no_repeat'] !== (bool) $spec['no_repeat']
			|| (string) $after['layout'] !== (string) $spec['layout']
			|| $after['extra'] !== $had['extra'] ) {
			return $broken;
		}
		// Lo que cambia del listado, en llano: de la diferencia real de sus ajustes, no de lo que se mandó.
		$diffs = array_values( array_unique( $diffs ) );
		$words = array( 'count' => 'cuántas muestra', 'type' => 'el tipo de contenido', 'term' => 'de qué categoría', 'order' => 'el orden', 'no_repeat' => 'si repite lo que ya sale arriba', 'layout' => 'el diseño (columnas, lugar y tamaño de la foto, separación y los tamaños y colores propios de cada diseño)' );
		foreach ( $changed as $what ) {
			$phrase = $words[ $what ] ?? 'lo que muestra de cada una';
			if ( ! in_array( $phrase, $changes, true ) && ( 'layout' === $what || preg_grep( self::TOUCHES[ $what ], $diffs ) ) ) {
				$changes[] = $phrase;
			}
		}
		if ( ! $diffs && null === $retitle && ! $add && '' === $note ) {
			return self::error( 'same', 'Esa sección ya está como se pide: no hay nada que cambiar.', 422 );
		}
		// Lo que la persona debe saber: qué se sustituye, qué consecuencia tiene y qué de lo suyo sigue o se pierde.
		$before = self::listing_settings( $mine[0] );
		$names  = array();
		foreach ( $before['terms'] as $tt ) {
			$found   = function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $tt ) : null;
			$names[] = is_object( $found ) ? self::quoted( self::clip( (string) $found->name, 40 ) ) : 'una que ya no existe';
		}
		$tell = array();
		if ( count( $names ) > 1 ) {
			$tell[] = in_array( 'term', $changed, true )
				? 'Ese listado mostraba ' . self::count_words( count( $names ) ) . ' categorías (' . self::join( $names ) . '): se sustituyen por ' . ( $spec['term'] ? 'la que se pide' : 'todo el sitio' ) . '.'
				: 'Sigue mostrando sus ' . self::count_words( count( $names ) ) . ' categorías (' . self::join( $names ) . ').';
		}
		if ( $typed ) {
			$tell[] = 'Al cambiar el tipo de contenido, las categorías que mostraba o excluía dejan de aplicar (eran del tipo de antes).';
		}
		if ( in_array( 'unexclude', $said, true ) ) {
			$found  = function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $terms[0] ) : null;
			$tell[] = 'Ese listado excluía ' . ( is_object( $found ) ? self::quoted( self::clip( (string) $found->name, 40 ) ) : 'esa categoría' ) . ': como ahora es la que se pide, se le quita esa exclusión.';
		}
		if ( in_array( 'skip', $said, true ) && preg_grep( self::TOUCHES['skip'], $diffs ) ) {
			$tell[] = $spec['no_repeat'] ? 'Su lista chica ya no se salta la primera por su posición: deja fuera lo que ya salió arriba, la grande incluida.' : 'Su lista chica vuelve a saltarse la primera (la grande) por su posición.';
		}
		if ( $redo && in_array( 'category', $show, true ) && in_array( 'category', (array) $had['show'], true ) && ! in_array( 'category', (array) $after['show'], true ) ) {
			$gone['show_badge'] = null;
		}
		$lost = array();
		foreach ( $gone as $suffix => $value ) {
			if ( '' === $value || array() === $value ) {
				continue; // Estaba apagado o vacío: no hay nada que perder.
			}
			$word = 'otros retoques propios de ese diseño';
			foreach ( self::LOST_WORDS as $pattern => $name ) {
				if ( preg_match( $pattern, (string) $suffix ) ) {
					$word = $name;
					break;
				}
			}
			if ( '' !== $word && ! in_array( $word, $lost, true ) ) {
				$lost[] = $word;
			}
		}
		if ( $lost ) {
			$tell[] = 'Con el diseño nuevo se pierde: ' . self::join( $lost ) . '.';
		}
		// Lo que le pusieron a mano a su consulta y sigue igual (se mira en los ajustes de después, no se supone).
		$first = (array) ( $mine[0]['settings'] ?? array() );
		$then  = (array) ( $sets[ (string) $mine[0]['id'] ] ?? array() );
		$same  = function ( array $keys ) use ( $first, $then ) {
			$some = false;
			foreach ( $keys as $key ) {
				if ( ( $first[ $key ] ?? null ) !== ( $then[ $key ] ?? null ) ) {
					return false;
				}
				$some = $some || ! in_array( $first[ $key ] ?? '', array( '', null, array(), 0, 'anytime' ), true );
			}
			return $some;
		};
		$kept = array_keys(
			array_filter(
				array(
					'el filtro por autor'  => $same( array( 'posts_include_authors', 'posts_exclude_authors' ) ) && array_intersect( array( 'authors' ), array_merge( (array) ( $then['posts_include'] ?? array() ), (array) ( $then['posts_exclude'] ?? array() ) ) ),
					'el filtro por fechas' => $same( array( 'posts_select_date', 'posts_date_before', 'posts_date_after' ) ),
					'sus exclusiones'      => $same( array( 'posts_exclude', 'posts_exclude_ids', 'posts_exclude_term_ids' ) ) && array_diff( (array) ( $then['posts_exclude'] ?? array() ), array( 'authors' ) ),
					'el desplazamiento'    => $same( array( 'posts_offset' ) ) && 'featured' !== $was_as,
					'la paginación'        => $same( array( 'pagination_type' ) ),
				)
			)
		);
		if ( $kept ) {
			$tell[] = 'Lo que le pusieron a mano sigue igual: ' . self::join( $kept ) . '.';
		}
		$told = implode( ' ', $tell );
		return $fresh;
	}

	/** El elemento al que llega un camino de índices dentro de una sección. */
	private static function node_at( array $node, array $path ) {
		foreach ( $path as $i ) {
			$node = is_array( $node['elements'][ $i ] ?? null ) ? $node['elements'][ $i ] : array();
		}
		return $node;
	}

	/**
	 * El mapa de la guardia (drift()): qué claves de ajustes de un listado puede tocar cada cosa que de verdad cambia. Lo
	 * que no está aquí no puede cambiar ni desaparecer en un `replace`. `skip` y `unexclude` son las dos consecuencias
	 * declaradas, que la tarjeta nombra: el salto de la lista chica de una «destacada» y la exclusión de la categoría que
	 * ahora se pide.
	 */
	const TOUCHES = array(
		'count'     => '/^(classic|cards)_posts_per_page$/',
		'term'      => '/^(posts_include|posts_include_term_ids)$/',
		'type'      => '/^(posts_post_type|posts_include|posts_include_term_ids|posts_exclude|posts_exclude_term_ids|cards_show_badge|cards_badge_taxonomy|digitalisimo_post_terms)$/',
		'order'     => '/^posts_(orderby|order)$/',
		'no_repeat' => '/^posts_avoid_duplicates$/',
		'image'     => '/^(classic|cards)_(thumbnail|image_width|item_ratio)' . self::DEVICES . '$/',
		'date'      => '/^(classic|cards)_meta_data$/',
		'author'    => '/^(classic|cards)_meta_data$/',
		'excerpt'   => '/^(classic|cards)_show_excerpt$/',
		'category'  => '/^(cards_show_badge|cards_badge_taxonomy|digitalisimo_post_terms)$/',
		'layout'    => '/^(classic|cards)_(columns|thumbnail|image_width|item_ratio|row_gap|column_gap)' . self::DEVICES . '$/',
		'skip'      => '/^posts_offset$/',
		'unexclude' => '/^(posts_exclude|posts_exclude_term_ids)$/',
	);

	/** Los ajustes que son el acomodo de un diseño: con otro `layout` son los del diseño nuevo, los tenga como los tenga. */
	const DESIGN = 'columns|thumbnail|image_width|item_ratio|row_gap|column_gap';

	/** El sufijo de un ajuste por dispositivo: todos los puntos de quiebre que un sitio puede tener activos. */
	const DEVICES = '(_(mobile|mobile_extra|tablet|tablet_extra|laptop|widescreen))?';

	/** Delante de una clave en spread(): un color o letra global, o una etiqueta dinámica. */
	const PRE = '((?:__globals__|__dynamic__)\\.)?';

	/** Lo que sólo existe en una piel del listado (sin su prefijo): no tiene equivalente en la otra. */
	const SKIN_ONLY = array(
		'cards'   => 'show_badge|badge_|show_avatar|avatar_|card_|hover_effect|meta_border_color',
		'classic' => 'box_|content_padding|image_width|img_border_radius|meta_spacing',
	);

	/** Cómo se dice lo que la persona retocó y el diseño nuevo no lleva ('' no se nombra: es acomodo, o lo dice lo que muestra). */
	const LOST_WORDS = array(
		'/^show_badge$/'                           => 'la categoría de cada publicación (ese diseño no la muestra en este tipo de contenido)',
		'/^badge_taxonomy$/'                       => '',
		'/^badge_/'                                => 'el aspecto de la etiqueta de color sobre la foto',
		'/^(show_avatar|avatar_)/'                 => 'la foto del autor',
		'/^(card_|hover_effect|meta_border_color)/' => 'el marco de las tarjetas que le retocaron (fondo, borde, relleno o efecto)',
		'/^(box_|content_padding)/'                => 'el recuadro de cada publicación que le retocaron (fondo, borde, sombra o relleno)',
		'/^img_border_radius/'                     => 'las esquinas redondeadas de la foto',
		'/^meta_spacing/'                          => 'la separación bajo la fecha',
		'/^image_width/'                           => '',
	);

	/**
	 * Los ajustes de un listado en una sola lista: los colores y letras globales (`__globals__`) y las etiquetas
	 * dinámicas (`__dynamic__`) como `__globals__.clave` y `__dynamic__.clave`, para que sigan a su clave.
	 */
	private static function spread( array $settings ) {
		foreach ( array( '__globals__', '__dynamic__' ) as $group ) {
			$inner = $settings[ $group ] ?? null;
			if ( ! is_array( $inner ) ) {
				continue;
			}
			unset( $settings[ $group ] );
			foreach ( $inner as $name => $value ) {
				$settings[ $group . '.' . $name ] = $value;
			}
		}
		return $settings;
	}

	/** Lo contrario de spread(). */
	private static function gather( array $flat ) {
		$out    = array();
		$groups = array();
		foreach ( $flat as $name => $value ) {
			if ( preg_match( '/^(__globals__|__dynamic__)\.(.+)$/', (string) $name, $m ) ) {
				$groups[ $m[1] ][ $m[2] ] = $value;
			} else {
				$out[ $name ] = $value;
			}
		}
		return $out + $groups;
	}

	/**
	 * Unos ajustes (spread()) sin lo de las pieles que no están en uso. El editor guarda también lo que se probó en otra
	 * piel: al cambiar de piel la única verdad es la que estaba activa, y esos restos no pueden revivir.
	 */
	private static function active( array $flat, $skin ) {
		foreach ( array_keys( $flat ) as $name ) {
			if ( preg_match( '/^' . self::PRE . '(classic|cards|full_content)_/', (string) $name, $m ) && $m[2] !== (string) $skin ) {
				unset( $flat[ $name ] );
			}
		}
		return $flat;
	}

	/**
	 * ¿Al listado de esa sección le cambiaron la piel en el editor? Una lista, unos titulares o una «destacada» son de
	 * piel clásica; unas tarjetas, de «Tarjetas» (o clásicas de origen, sin marco: ésas no tienen ajustes de tarjetas).
	 */
	private static function off_skin( $section ) {
		$layout = is_array( $section ) && preg_match( '/' . preg_quote( self::CSS_CLASS, '/' ) . '--(grid|featured|list|headlines)/', (string) ( $section['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '';
		foreach ( '' !== $layout ? self::listings( $section ) : array() as $one ) {
			$s    = (array) ( $one['settings'] ?? array() );
			$skin = self::skin_of( $s );
			if ( 'grid' === $layout ? ( 'cards' !== $skin && preg_grep( '/^cards_/', array_map( 'strval', array_keys( $s ) ) ) ) : 'classic' !== $skin ) {
				return true;
			}
		}
		return false;
	}

	/** La piel de unos ajustes de listado. */
	private static function skin_of( array $settings ) {
		return '' !== (string) ( $settings['_skin'] ?? '' ) ? (string) $settings['_skin'] : 'classic';
	}

	/** Unos ajustes (spread()) con las claves de piel en otra piel. */
	private static function in_skin( array $flat, $skin ) {
		$out = array();
		foreach ( $flat as $name => $value ) {
			$out[ (string) preg_replace( '/^' . self::PRE . '(classic|cards)_/', '${1}' . $skin . '_', (string) $name ) ] = $value;
		}
		return $out;
	}

	/**
	 * Los ajustes de un listado que ya está en la página tras un `replace`: los suyos, con lo que DE VERDAD cambia tomado
	 * del recién armado. Nada más se toca: sin nada en $changed devuelve los mismos.
	 *
	 * Con otro diseño (`layout`): el acomodo (DESIGN) es el del diseño nuevo. Del resto de su aspecto, lo que el listado
	 * tiene igual que su gemelo ($twin: como la herramienta lo haría hoy con el diseño que tiene) lo puso ella y pasa a
	 * ser lo que pone en el diseño nuevo; lo que no, es de la persona y se queda con su valor, en la clave equivalente si
	 * cambia de piel (el «leer más» y su texto, el color, el tamaño y la letra del título…). Lo que sólo existe en la piel
	 * que deja (SKIN_ONLY) no tiene a dónde ir: si era de la persona, sale en $lost para que la tarjeta lo nombre. Su
	 * consulta y sus ajustes comunes (ancla, márgenes, quién lo ve) no se tocan.
	 *
	 * @param array $now     Los ajustes del listado como está.
	 * @param array $built   Los del listado recién armado (build()).
	 * @param array $changed Lo que de verdad cambia: count, term, type, order, no_repeat, layout, lo que muestra (image,
	 *                       date, author, excerpt, category) y las consecuencias skip y unexclude.
	 * @param array $twin    Los ajustes del gemelo (sólo con otro diseño).
	 * @param array $lost    (sale) sufijo => valor de lo que la persona le puso y la piel nueva no tiene.
	 */
	private static function retarget( array $now, array $built, array $changed, array $spec, array $twin = array(), &$lost = array() ) {
		$lost = array();
		if ( ! $changed ) {
			return $now;
		}
		$own  = self::skin_of( $now );
		$redo = in_array( 'layout', $changed, true );
		$new  = $redo && isset( self::SKIN_ONLY[ $own ], self::SKIN_ONLY[ self::skin_of( $built ) ] ) ? self::skin_of( $built ) : $own;
		$p    = $new . '_';
		$b    = self::in_skin( self::spread( $built ), $new );
		$out  = $redo ? self::spread( $now ) : $now;
		if ( $redo ) {
			if ( $new !== $own ) {
				$out = self::active( $out, $own ); // Lo guardado de otra piel no es de este listado: no se traslada ni revive.
			}
			$t     = self::in_skin( self::spread( $twin ), $own );
			$only  = $new !== $own ? '/^(' . self::SKIN_ONLY[ $own ] . ')/' : '';
			$moved = array();
			foreach ( $out as $name => $value ) {
				$name = (string) $name;
				if ( ! preg_match( '/^' . self::PRE . preg_quote( $own, '/' ) . '_(.+)$/', $name, $m ) ) {
					$moved[ $name ] = $value; // Su consulta y sus ajustes comunes.
					continue;
				}
				$to     = $m[1] . $p . $m[2];
				$theirs = ! array_key_exists( $name, $t ) || $t[ $name ] !== $value;
				if ( '' !== $only && preg_match( $only, $m[2] ) ) {
					if ( $theirs && ! isset( $lost[ $m[2] ] ) && ! preg_match( '/^(show_badge|badge_taxonomy)$/', $m[2] ) ) {
						$lost[ $m[2] ] = $value;
					}
					continue;
				}
				$moved[ $to ] = $theirs || ! array_key_exists( $to, $b ) ? $value : $b[ $to ];
			}
			if ( '' !== $only ) {
				// Lo que el editor quitó por valer lo de fábrica (encendido) también era suyo: la foto del autor, por ejemplo.
				foreach ( $t as $name => $value ) {
					if ( preg_match( '/^' . preg_quote( $own, '/' ) . '_(.+)$/', (string) $name, $m ) && preg_match( $only, $m[1] ) && 'show_badge' !== $m[1] && '' === $value && ! array_key_exists( (string) $name, $out ) && ! isset( $lost[ $m[1] ] ) ) {
						$lost[ $m[1] ] = null;
					}
				}
				$moved['_skin'] = $new;
				foreach ( $b as $name => $value ) {
					if ( preg_match( '/^' . self::PRE . $p . '(' . self::SKIN_ONLY[ $new ] . ')/', (string) $name ) ) {
						$moved[ $name ] = $value; // Lo que sólo tiene la piel nueva: lo del diseño recién armado.
					}
				}
			}
			$out = $moved;
		}
		// Esas claves quedan como en el recién armado: la que ya estaba, en su sitio; la que él no trae, fuera.
		$take = function ( $pattern ) use ( &$out, $b ) {
			foreach ( array_keys( $out ) as $name ) {
				if ( preg_match( $pattern, (string) $name ) ) {
					if ( array_key_exists( $name, $b ) ) {
						$out[ $name ] = $b[ $name ];
					} else {
						unset( $out[ $name ] );
					}
				}
			}
			foreach ( $b as $name => $value ) {
				if ( preg_match( $pattern, (string) $name ) && ! array_key_exists( $name, $out ) ) {
					$out[ $name ] = $value;
				}
			}
		};
		$merge = function ( $list, array $drop ) use ( &$out, $b ) {
			$all = array_values( array_unique( array_merge( array_diff( array_map( 'strval', (array) ( $out[ $list ] ?? array() ) ), $drop ), array_map( 'strval', (array) ( $b[ $list ] ?? array() ) ) ) ) );
			if ( $all ) {
				$out[ $list ] = $all;
			} else {
				unset( $out[ $list ] );
			}
		};
		$badge = '/^(cards_show_badge|cards_badge_taxonomy|digitalisimo_post_terms)$/';
		if ( $redo ) {
			$take( '/^' . $p . '(' . self::DESIGN . ')' . self::DEVICES . '$/' );
			if ( $new !== $own ) {
				$take( $badge ); // La categoría va de otra manera en cada piel.
				// Y es la misma taxonomía que mostraba (categoría o etiquetas), no la de fábrica del diseño nuevo.
				$tax = 'cards' === $own ? (string) ( $now['cards_badge_taxonomy'] ?? '' ) : (string) ( array_values( (array) ( $now['digitalisimo_post_terms'] ?? array() ) )[0] ?? '' );
				if ( in_array( $tax, array( 'category', 'post_tag' ), true ) && ! in_array( 'category', $changed, true ) ) {
					if ( 'classic' === $new && ! empty( $out['digitalisimo_post_terms'] ) ) {
						$out['digitalisimo_post_terms'] = array( $tax );
					} elseif ( 'cards' === $new && 'yes' === (string) ( $out['cards_show_badge'] ?? '' ) ) {
						$out['cards_badge_taxonomy'] = $tax;
					}
				}
			}
		}
		foreach ( $changed as $what ) {
			switch ( $what ) {
				case 'count':
					$take( '/^' . $p . 'posts_per_page$/' );
					break;
				case 'type':
					// Otro tipo de contenido: las categorías que mostraba o excluía eran del de antes.
					$take( '/^(posts_post_type|posts_exclude_term_ids)$/' );
					$take( $badge );
					$merge( 'posts_exclude', array( 'terms' ) );
					break;
				case 'term':
					$take( '/^posts_include_term_ids$/' );
					$merge( 'posts_include', array( 'terms' ) );
					break;
				case 'unexclude':
					$left = array_values( array_diff( array_map( 'strval', (array) ( $out['posts_exclude_term_ids'] ?? array() ) ), array( (string) (int) $spec['term'] ) ) );
					if ( $left ) {
						$out['posts_exclude_term_ids'] = $left;
					} else {
						unset( $out['posts_exclude_term_ids'] );
						$rest = array_values( array_diff( array_map( 'strval', (array) ( $out['posts_exclude'] ?? array() ) ), array( 'terms' ) ) );
						if ( $rest ) {
							$out['posts_exclude'] = $rest;
						} else {
							unset( $out['posts_exclude'] );
						}
					}
					break;
				case 'order':
					$take( '/^posts_(orderby|order)$/' );
					break;
				case 'no_repeat':
					$take( '/^posts_avoid_duplicates$/' );
					break;
				case 'skip':
					$take( '/^posts_offset$/' );
					break;
				case 'image':
					$take( '/^' . $p . 'thumbnail$/' );
					if ( 'left' === (string) ( $out[ $p . 'thumbnail' ] ?? '' ) ) {
						// La foto a la izquierda lleva su ancho y su proporción: los del diseño, si no tenía unos.
						foreach ( $b as $name => $value ) {
							if ( preg_match( '/^' . $p . '(image_width|item_ratio)/', (string) $name ) && ! isset( $out[ $name ] ) ) {
								$out[ $name ] = $value;
							}
						}
					}
					break;
				case 'excerpt':
					$take( '/^' . $p . 'show_excerpt$/' );
					break;
				case 'date':
				case 'author':
					// Sólo entra o sale ese dato: lo demás que le pusieron junto a la fecha (comentarios, hora) sigue.
					$meta  = array_values( (array) ( $out[ $p . 'meta_data' ] ?? array( 'date', 'comments' ) ) );
					$meta  = in_array( $what, (array) $spec['show'], true ) ? array_values( array_unique( array_merge( $meta, array( $what ) ) ) ) : array_values( array_diff( $meta, array( $what ) ) );
					$usual = array_values( (array) ( $b[ $p . 'meta_data' ] ?? array() ) );
					$out[ $p . 'meta_data' ] = ! array_diff( $meta, $usual ) && ! array_diff( $usual, $meta ) ? $usual : $meta;
					break;
				case 'category':
					$take( $badge );
					if ( 'cards' === $new ) {
						// En «Tarjetas» la insignia sale si no se apaga (lo de fábrica es encendida): se escribe siempre.
						$shown = in_array( 'category', (array) $spec['show'], true ) && '' !== (string) ( $spec['badge'] ?? '' );
						$out['cards_show_badge'] = $shown ? 'yes' : '';
						if ( $shown && '' === (string) ( $out['cards_badge_taxonomy'] ?? '' ) ) {
							$out['cards_badge_taxonomy'] = (string) $spec['badge'];
						}
						if ( ! $shown ) {
							unset( $out['digitalisimo_post_terms'] );
						}
					}
					break;
			}
		}
		return $redo ? self::gather( $out ) : $out;
	}

	/**
	 * La guardia de `replace`: la diferencia real entre los ajustes de un listado antes y después, clave por clave. Cada
	 * clave que cambia, aparece o desaparece tiene que tocarle a algo que de verdad cambia (TOUCHES). Con otro diseño
	 * además valen: lo que sólo existe en una de las dos pieles, y una clave que el listado tenía igual que su gemelo
	 * (la puso la herramienta) y queda como en el recién armado. Cualquier otra es algo que nadie pidió.
	 *
	 * @param array $diff (sale) Las claves que cambian (en la piel de después).
	 * @return string[] Las que cambian sin deber: vacío si todo está en orden.
	 */
	private static function drift( array $now, array $after, array $changed, array $built = array(), array $twin = array(), &$diff = array() ) {
		$diff = array();
		$own  = self::skin_of( $now );
		$new  = self::skin_of( $after );
		$redo = in_array( 'layout', $changed, true );
		if ( $own !== $new && ! ( $redo && isset( self::SKIN_ONLY[ $own ], self::SKIN_ONLY[ $new ] ) ) ) {
			return array( '_skin' );
		}
		$ok = array();
		foreach ( $changed as $what ) {
			if ( isset( self::TOUCHES[ $what ] ) ) {
				$ok[] = self::TOUCHES[ $what ];
			}
		}
		$a = self::spread( $now );
		$b = self::spread( $after );
		$t = self::in_skin( self::spread( $twin ), $new );
		$m = self::in_skin( self::spread( $built ), $new );
		if ( $own !== $new ) {
			$a     = self::active( $a, $own ); // Antes sólo contaba la piel en uso: lo guardado de otra no es una diferencia.
			$moved = array();
			foreach ( $a as $name => $value ) {
				$to = preg_match( '/^' . self::PRE . preg_quote( $own, '/' ) . '_(.+)$/', (string) $name, $x ) && ! preg_match( '/^(' . self::SKIN_ONLY[ $own ] . ')/', $x[2] ) ? $x[1] . $new . '_' . $x[2] : (string) $name;
				$moved[ $to ] = $value;
			}
			$a    = $moved;
			$ok[] = '/^_skin$/';
			$ok[] = '/^' . self::PRE . '(' . $own . '_(' . self::SKIN_ONLY[ $own ] . ')|' . $new . '_(' . self::SKIN_ONLY[ $new ] . '))/';
			$ok[] = self::TOUCHES['category'];
		}
		$bad = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $name ) {
			$name = (string) $name;
			$was  = array_key_exists( $name, $a );
			$is   = array_key_exists( $name, $b );
			if ( $was && $is && $a[ $name ] === $b[ $name ] ) {
				continue;
			}
			$diff[] = $name;
			$fine   = $redo && $was && $is && array_key_exists( $name, $t ) && $t[ $name ] === $a[ $name ] && array_key_exists( $name, $m ) && $m[ $name ] === $b[ $name ];
			foreach ( $ok as $pattern ) {
				$fine = $fine || preg_match( $pattern, $name );
			}
			if ( ! $fine ) {
				$bad[] = $name;
			}
		}
		return $bad;
	}

	/**
	 * ¿Esa sección sigue exactamente como la dejó la herramienta? (su última huella anotada y sin retoques). Si alguien la
	 * tocó, cambiarla pasa por la tarjeta también en un borrador de la conversación.
	 */
	private static function untouched( $post_id, $section ) {
		$saved = null;
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (int) ( $row['post'] ?? 0 ) !== (int) $post_id || ! empty( $row['undone'] ) ) {
				continue;
			}
			foreach ( isset( $row['items'] ) ? (array) $row['items'] : array( $row ) as $item ) {
				if ( (string) ( $item['section'] ?? '' ) === (string) $section && '' !== (string) ( $item['hash'] ?? '' ) ) {
					$saved = $item;
					break 2;
				}
			}
		}
		$loaded = $saved && $post_id > 0 ? self::load( (int) $post_id ) : null;
		$at     = is_array( $loaded ) ? Digitalisimo_AI_Fixed_Cards::locate( $loaded['tree'], (string) $section ) : null;
		return $at && hash_equals( (string) $saved['hash'], self::hash( $at['node'] ) ) && ! self::retouched( $saved['look'] ?? null, $at['node'] );
	}

	/** El diseño de un listado que ya está en la página, para el que lo sustituye. */
	private static function like( array $spec, $previous ) {
		$first = is_array( $previous ) ? ( self::listings( $previous )[0] ?? null ) : null;
		$was   = is_array( $previous ) && preg_match( '/' . preg_quote( self::CSS_CLASS, '/' ) . '--(grid|featured|list|headlines)/', (string) ( $previous['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '';
		if ( ! $first || '' === $was ) {
			return $spec;
		}
		$spec['layout'] = 'featured' === $was && $spec['count'] < 2 ? $spec['layout'] : $was;
		if ( 'headlines' === $spec['layout'] ) {
			$spec['show'] = array_values( array_diff( $spec['show'], array( 'image' ) ) );
		}
		if ( in_array( $was, array( 'grid', 'headlines' ), true ) ) {
			$s    = (array) $first['settings'];
			$skin = '' !== (string) ( $s['_skin'] ?? '' ) ? (string) $s['_skin'] : 'classic';
			$spec['columns']  = max( 1, (int) ( $s[ $skin . '_columns' ] ?? 3 ) );
			$spec['plain']    = 'classic' === $skin;
			$spec['title_px'] = (int) ( is_array( $s[ $skin . '_title_typography_font_size' ] ?? null ) ? ( $s[ $skin . '_title_typography_font_size' ]['size'] ?? 0 ) : 0 );
			$spec['ratio']    = (float) ( is_array( $s[ $skin . '_item_ratio' ] ?? null ) ? ( $s[ $skin . '_item_ratio' ]['size'] ?? 0 ) : 0 );
		}
		return $spec;
	}

	/** Ajusta una sección a donde va: dentro de qué, con qué ancho y sobre qué fondo ($bg sale por referencia). */
	private static function fit( array $spec, $at, &$bg ) {
		if ( ! $at ) {
			return $spec;
		}
		$bg   = (string) $at['bg'];
		$bare = false !== strpos( (string) ( $at['node']['settings']['css_classes'] ?? '' ), self::INNER_CLASS ) || ! self::is_ours( $at['node'] );
		if ( ! $bare ) {
			return $spec;
		}
		$own                  = Digitalisimo_AI_Fixed_Cards::own_width( $at['node'] );
		$spec['bare']         = true;
		$spec['parent']       = (string) ( $at['parent']['elType'] ?? '' );
		$spec['parent_inner'] = ! empty( $at['parent']['isInner'] );
		$spec['own_width']    = $own;
		$spec['width']        = (int) round( $spec['width'] * $at['width'] * ( $own > 0 && $own <= 100 ? $own / 100 : 1 ) );
		if ( 'column' === $spec['parent'] || 'section' === $spec['parent'] ) {
			$spec['container'] = false;
		}
		// Lo que el contenedor de las tarjetas tenía de suyo sigue en el del listado: su ancla (los enlaces a #ancla no se
		// rompen), su fondo, su borde, en qué pantallas se oculta, quién lo ve… (kept()). `lost`: lo que no se pudo pasar.
		$lost                 = array();
		$spec['keep']         = self::kept( $at['node'], 'section' === $spec['parent'] ? 'column' : ( empty( $spec['container'] ) ? 'section' : 'container' ), $lost );
		$spec['lost']         = $lost;
		$mine                 = Digitalisimo_AI_Fixed_Cards::own_background( $at['node'] );
		$bg                   = '' !== $mine ? $mine : $bg;
		// Una sección clásica no admite tres niveles; y en una columna angosta no caben una grande y las demás al lado.
		if ( 'featured' === $spec['layout'] && ( $spec['parent_inner'] || $spec['width'] < 600 ) ) {
			$spec['layout'] = 'list';
		}
		return $spec;
	}

	/** Ajustes de un contenedor que acomodan lo que lleva dentro: el del listado pone los suyos. */
	const INNER_LAYOUT = '/^(flex_direction|flex_wrap|flex_justify_content|flex_align_items|flex_align_content|flex_gap|container_type|grid_|structure$|gap$|gap_columns_custom|layout$|_title$|presetTitle$|presetIcon$)/';
	/** Ajustes que tienen igual todos los contenedores clásicos (sección, columna y contenedor). */
	const PORTABLE     = '/^(_element_id$|hide_|background_|border_|box_shadow_|margin|padding|z_index$|e_display_conditions$|digitalisimo_visibility|custom_css$|_attributes$|motion_fx_|sticky|animation|_animation)/';

	/**
	 * Lo que un contenedor tiene de suyo y debe seguir cuando un listado ocupa su lugar. Si el del listado es de su misma
	 * clase (contenedor por contenedor, columna por columna), TODO menos el acomodo de lo que llevaba dentro: ancla,
	 * fondo, borde, sombra, márgenes, relleno, clases, dónde se oculta, quién lo ve (condiciones de visualización y
	 * visibilidad de Elements), código y atributos propios, efectos y enlace. Si es de otra clase, lo que tienen igual
	 * todas (PORTABLE). De uno atómico, lo que tiene equivalente: el ancla, el color de fondo y dónde se oculta (el
	 * detector ya dejó fuera al que lleva algo más).
	 *
	 * @param array  $node   El contenedor que se sustituye.
	 * @param string $target La clase (elType) del contenedor del listado.
	 * @param array  $lost   (sale) Ajustes con valor que no se pueden pasar: con alguno, la sección no se cambia.
	 */
	private static function kept( array $node, $target = '', &$lost = array() ) {
		$s    = (array) ( $node['settings'] ?? array() );
		$out  = array();
		$lost = array();
		$type = (string) ( $node['elType'] ?? '' );
		if ( ! in_array( $type, array( 'container', 'section', 'column' ), true ) ) {
			$anchor = Digitalisimo_AI_Fixed_Cards::anchor( $node );
			$color  = Digitalisimo_AI_Fixed_Cards::own_background( $node );
			$out    = Digitalisimo_AI_Fixed_Cards::hidden( $node );
			if ( '' !== $anchor ) {
				$out['_element_id'] = $anchor;
			}
			if ( '' !== $color ) {
				$out['background_background'] = 'classic';
				$out['background_color']      = $color;
			}
			return $out;
		}
		$same = '' === (string) $target || $type === (string) $target;
		$goes = function ( $key ) use ( $same, &$lost ) {
			$key = (string) $key;
			if ( 'css_classes' === $key || '__globals__' === $key || preg_match( self::INNER_LAYOUT, $key ) ) {
				return false;
			}
			if ( $same || preg_match( self::PORTABLE, $key ) ) {
				return true;
			}
			if ( ! preg_match( Digitalisimo_AI_Fixed_Cards::LAYOUT, $key ) ) {
				$lost[] = $key;
			}
			return false;
		};
		foreach ( $s as $key => $value ) {
			if ( null !== $value && '' !== $value && array() !== $value && $goes( $key ) ) {
				$out[ (string) $key ] = $value;
			}
		}
		foreach ( (array) ( $s['__globals__'] ?? array() ) as $key => $value ) {
			if ( is_string( $value ) && '' !== $value && $goes( $key ) ) {
				$out['__globals__'][ (string) $key ] = $value;
			}
		}
		$classes = trim( (string) preg_replace( '/\s+/', ' ', (string) preg_replace( '/(^|\s)' . preg_quote( self::CSS_CLASS, '/' ) . '\S*/', ' ', (string) ( $s['css_classes'] ?? '' ) ) ) );
		if ( '' !== $classes ) {
			$out['css_classes'] = $classes;
		}
		return $out;
	}

	/** Pone en el contenedor del listado lo que tenía de suyo el que sustituye (kept()). */
	private static function keep_on( array $el, array $keep ) {
		$classes = (string) ( $keep['css_classes'] ?? '' );
		$globals = (array) ( $keep['__globals__'] ?? array() );
		unset( $keep['css_classes'], $keep['__globals__'] );
		$el['settings'] = array_merge( (array) ( $el['settings'] ?? array() ), $keep );
		if ( $globals ) {
			$el['settings']['__globals__'] = array_merge( (array) ( $el['settings']['__globals__'] ?? array() ), $globals );
		}
		if ( '' !== $classes ) {
			$el['settings']['css_classes'] = trim( (string) ( $el['settings']['css_classes'] ?? '' ) . ' ' . $classes );
		}
		return $el;
	}

	/**
	 * La publicación de ESTE sitio a la que lleva un enlace, si es de un tipo con listado (entradas, productos…; no
	 * páginas ni adjuntos). Con memoria y con tope por petición: pasado el tope no se reconoce ninguna más, y la
	 * sección de esas tarjetas se deja como está.
	 *
	 * @return array{id:int,type:string}|null
	 */
	public static function resolve( $url ) {
		$url = trim( (string) $url );
		if ( array_key_exists( $url, self::$resolved ) ) {
			return self::$resolved[ $url ];
		}
		if ( '' === $url || count( self::$resolved ) >= self::MAX_RESOLVE || ! function_exists( 'url_to_postid' ) ) {
			return null;
		}
		$home = wp_parse_url( home_url( '/' ) );
		$home = is_array( $home ) ? $home : array();
		$root = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$full = 0 === strpos( $url, '?' ) ? home_url( '/' . $url ) : ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ? $root . $url : $url );
		$bare = function ( $host ) {
			return (string) preg_replace( '/^www\./', '', strtolower( (string) $host ) );
		};
		$out  = null;
		if ( '' !== $bare( $home['host'] ?? '' ) && $bare( wp_parse_url( $full, PHP_URL_HOST ) ) === $bare( $home['host'] ?? '' ) ) {
			$id   = (int) url_to_postid( $full );
			$post = $id > 0 ? get_post( $id ) : null;
			if ( $post && isset( self::types()[ (string) $post->post_type ] ) ) {
				$out = array( 'id' => $id, 'type' => (string) $post->post_type );
			}
		}
		self::$resolved[ $url ] = $out;
		return $out;
	}

	/**
	 * Los textos que son de una publicación (su título, su resumen, sus categorías y etiquetas, su autor), normalizados:
	 * un texto corto de una tarjeta hecha a mano que es uno de ésos lo repite el listado; cualquier otro es de la persona.
	 *
	 * @return string[]
	 */
	public static function known( $post_id, $dates = false ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return array();
		}
		if ( $dates ) {
			return self::known_dates( $post );
		}
		$out = array( (string) ( $post->post_title ?? '' ), (string) ( $post->post_excerpt ?? '' ) );
		foreach ( array_keys( self::taxonomies( (string) $post->post_type ) ) as $tax ) {
			foreach ( self::terms_of( (int) $post->ID, (string) $tax ) as $term ) {
				$out[] = (string) $term->name;
			}
		}
		$author = function_exists( 'get_userdata' ) ? get_userdata( (int) ( $post->post_author ?? 0 ) ) : null;
		if ( $author && '' !== (string) ( $author->display_name ?? '' ) ) {
			$out[] = (string) $author->display_name;
		}
		$out = array_map( function ( $text ) { return self::norm( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ); }, $out );
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	/**
	 * Cómo puede estar escrita la fecha de una publicación (cuándo se publicó y cuándo se modificó): en el formato del
	 * sitio y en los habituales (12 de marzo de 2026, 12 de marzo, 12 mar 2026, March 12, 2026, 12/03/2026, 2026-03-12…),
	 * ya normalizadas (Digitalisimo_AI_Fixed_Cards::date_key()). Un texto de tarjeta sólo es «la fecha» si es una de éstas.
	 *
	 * @return string[]
	 */
	private static function known_dates( $post ) {
		$es  = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		$out = array();
		foreach ( array( (string) ( $post->post_date ?? '' ), (string) ( $post->post_modified ?? '' ) ) as $raw ) {
			$time = '' !== $raw && '0000' !== substr( $raw, 0, 4 ) ? strtotime( $raw . ' UTC' ) : false;
			if ( ! $time ) {
				continue;
			}
			list( $j, $n, $y ) = array( (int) gmdate( 'j', $time ), (int) gmdate( 'n', $time ), gmdate( 'Y', $time ) );
			// Una fecha sólo con números (3/12/2026) se lee en el orden del formato de fecha del sitio: día o mes primero.
			$site    = (string) preg_replace( '/\\\\./', '', (string) get_option( 'date_format', 'F j, Y' ) );
			$month   = preg_match( '/[mnFM]/', $site, $mm, PREG_OFFSET_CAPTURE ) ? $mm[0][1] : -1;
			$day     = preg_match( '/[dj]/', $site, $dd, PREG_OFFSET_CAPTURE ) ? $dd[0][1] : -1;
			$numeric = $month >= 0 && $day >= 0 && $month < $day
				? array( 'm/d/Y', 'n/j/Y', 'm/d/y', 'n/j/y', 'm-d-Y', 'n-j-Y', 'm.d.Y', 'm/d', 'n/j' )
				: array( 'd/m/Y', 'j/n/Y', 'd/m/y', 'j/n/y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'd/m', 'j/n' );
			foreach ( array_merge( $numeric, array( 'Y-m-d', 'Y/m/d' ) ) as $format ) {
				$out[] = gmdate( $format, $time );
			}
			$months = array( $es[ $n ], substr( $es[ $n ], 0, 3 ), 9 === $n ? 'sept' : '', 9 === $n ? 'setiembre' : '', gmdate( 'F', $time ), gmdate( 'M', $time ) );
			$days   = array( 'domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado' );
			$week   = array( $days[ (int) gmdate( 'w', $time ) ], gmdate( 'l', $time ), gmdate( 'D', $time ) );
			foreach ( array_filter( $months ) as $m ) {
				foreach ( array_unique( array( (string) $j, gmdate( 'd', $time ) ) ) as $d ) { // 5 y 05.
					foreach ( array( "$d de $m de $y", "$d de $m $y", "$d de $m", "$d $m $y", "$d $m", "$m $d $y", "$m $d", "$m $d de $y" ) as $text ) {
						$out[] = $text;
						foreach ( $week as $name ) {
							$out[] = "$name $text"; // «jueves 12 de marzo», «Thursday, March 12, 2026».
						}
					}
				}
			}
			if ( function_exists( 'mysql2date' ) ) {
				$out[] = (string) mysql2date( (string) get_option( 'date_format', 'F j, Y' ), $raw ); // El del sitio, en su idioma.
			}
		}
		$out = array_map( function ( $text ) { return Digitalisimo_AI_Fixed_Cards::date_key( self::norm( (string) $text ) ); }, $out );
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	/** Las secciones que no se tocan, como las recibe quien llama: título, motivo y, si es una, la pieza que lo impide. */
	private static function left( array $rows, $max = 24 ) {
		$out = array();
		foreach ( array_slice( $rows, 0, $max ) as $row ) {
			$out[] = array_filter( array( 'titulo' => self::clip( (string) ( $row['title'] ?? ( $row['titulo'] ?? '' ) ), 80 ), 'motivo' => self::clip( (string) ( $row['why'] ?? ( $row['motivo'] ?? '' ) ), 240 ), 'pieza' => self::clip( (string) ( $row['piece'] ?? ( $row['pieza'] ?? '' ) ), 40 ) ), 'strlen' );
		}
		return $out;
	}

	/** Cómo se nombra una sección de tarjetas: su título y, si está hecha dos veces, para qué pantalla es. */
	private static function block_name( array $block ) {
		$name = '' !== (string) $block['title'] ? self::quoted( self::clip( $block['title'], 80 ) ) : 'la sección sin título';
		return $name . ( '' !== (string) ( $block['hidden'] ?? '' ) ? ', la de ' . ( 'celular' === $block['hidden'] ? 'celular' : 'computadora' ) : '' );
	}

	/** El plan de convert: qué secciones de tarjetas fijas cambian y por qué listado. Sin escribir nada. */
	private static function plan_convert( $post, array $input ) {
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree     = $loaded['tree'];
		$rejected = array();
		$blocks   = Digitalisimo_AI_Fixed_Cards::find( $tree, array( __CLASS__, 'resolve' ), $rejected, array( __CLASS__, 'known' ) );
		$names    = array_values( array_filter( array_map( function ( $b ) { return self::clip( $b['title'], 60 ); }, $blocks ), 'strlen' ) );
		$asked    = is_array( $input['sections'] ?? null ) ? array_values( $input['sections'] ) : array(); // Ya comprobadas (checked()): una lista de objetos con section.
		// «Todas» ({section: "*"}): como sin sections, pero la persona pidió todas: también las de publicaciones que
		// comparten una categoría aunque su título no la nombre (convert_one(), $whole).
		$whole    = (bool) array_filter( $asked, function ( $want ) { return '*' === trim( (string) ( is_scalar( $want['section'] ?? null ) ? $want['section'] : '' ) ); } );
		$asked    = array_values( array_filter( $asked, function ( $want ) { return '*' !== trim( (string) ( is_scalar( $want['section'] ?? null ) ? $want['section'] : '' ) ); } ) );
		$auto     = ! $asked || $whole;
		// Lo que parece de tarjetas y no se toca, con su motivo en llano (para la tarjeta) y para quien llama.
		$skipped  = array();
		foreach ( $auto ? $rejected : array() as $row ) {
			$skipped[] = array( 'titulo' => self::clip( (string) $row['title'], 80 ), 'motivo' => self::clip( (string) $row['why'], 240 ), 'pieza' => (string) ( $row['piece'] ?? '' ), 'llano' => (string) $row['why'] );
		}
		if ( ! $blocks && ! $asked ) {
			if ( ! $rejected ) {
				return self::error( 'no_cards', 'No encontré en ' . self::where( $post ) . ' secciones con tarjetas hechas a mano (un título y dos tarjetas o más que enlacen a publicaciones del sitio). Si falta el listado, ponlo con action add y after con el título de la sección.', 404 );
			}
			$why = array();
			foreach ( array_slice( $rejected, 0, 6 ) as $row ) {
				$why[] = ( '' !== (string) $row['title'] ? self::quoted( self::clip( $row['title'], 60 ) ) : 'una sección sin título' ) . ': ' . $row['why'];
			}
			return self::error( 'no_cards', 'No cambié nada en ' . self::where( $post ) . ': lo que tiene parecido a tarjetas no se puede pasar a una lista automática sin perder algo (' . implode( '; ', $why ) . '). Dilo así. Para poner un listado nuevo usa action add con after y el título de la sección.', 404 );
		}
		$jobs  = array();
		$more  = array();
		$named = array();
		$title = function ( $row ) { return '' !== (string) $row['title'] ? self::quoted( self::clip( $row['title'], 60 ) ) : 'una sección sin título'; };
		foreach ( $asked as $want ) {
			$name = self::clean( is_scalar( $want['section'] ?? null ) ? $want['section'] : '' );
			$key  = self::norm( $name );
			if ( '' === $key ) {
				return self::error( 'no_place', 'Falta section: el título de la sección de tarjetas que se cambia (o su id, de options).' );
			}
			// El nombre exacto se compara con TODAS las secciones, también las que no se pueden cambiar: pedir una de ésas
			// es un error con su motivo, nunca cambiar la vecina que se llama parecido.
			$hits    = array();
			$refused = array();
			foreach ( $blocks as $i => $block ) {
				if ( in_array( $name, $block['parts'], true ) || self::norm( $block['title'] ) === $key ) {
					$hits[ $i ] = $i;
				}
			}
			foreach ( $rejected as $row ) {
				if ( self::norm( (string) $row['title'] ) === $key ) {
					$refused[] = $row;
				}
			}
			if ( $refused ) {
				return self::error( 'not_cards', 'La sección ' . self::quoted( self::clip( $name, 60 ) ) . ' no se puede cambiar por una lista automática: ' . $refused[0]['why'] . '. No cambié nada: dilo así.' . ( $hits ? ' Hay otra sección con ese mismo título que sí se puede: pídela por su id (options, tarjetas_fijas).' : '' ), 422 );
			}
			if ( ! $hits ) {
				// Sin coincidencia exacta, por parecido: sólo si se parece a una sola sección de toda la página.
				$near = array();
				foreach ( $blocks as $i => $block ) {
					if ( false !== strpos( self::norm( $block['title'] ), $key ) ) {
						$hits[ $i ] = $i;
					}
				}
				foreach ( $rejected as $row ) {
					if ( false !== strpos( self::norm( (string) $row['title'] ), $key ) ) {
						$near[] = $row;
					}
				}
				if ( $near && ! $hits && 1 === count( $near ) ) {
					return self::error( 'not_cards', 'No hay una sección ' . self::quoted( self::clip( $name, 60 ) ) . '; la que se le parece, ' . $title( $near[0] ) . ', no se puede cambiar por una lista automática: ' . $near[0]['why'] . '. No cambié nada: dilo así.', 422 );
				}
				if ( $near ) {
					$seen = array_merge( array_map( function ( $i ) use ( $blocks, $title ) { return $title( $blocks[ $i ] ); }, array_values( $hits ) ), array_map( function ( $row ) use ( $title ) { return $title( $row ) . ' (ésta no se puede cambiar: ' . self::clip( $row['why'], 120 ) . ')'; }, $near ) );
					return self::error( 'ambiguous', 'Hay varias secciones que se parecen a «' . self::clip( $name, 60 ) . '»: ' . self::join( array_slice( $seen, 0, 6 ) ) . '. Di cuál con su título exacto. No cambié nada.' );
				}
			}
			// La misma sección hecha dos veces, una para cada pantalla, es una sola para quien la nombra.
			$twins = count( $hits ) > 1 && 1 === count( array_unique( array_map( function ( $i ) use ( $blocks ) { return self::norm( $blocks[ $i ]['title'] ); }, $hits ) ) ) && ! array_filter( $hits, function ( $i ) use ( $blocks ) { return '' === (string) $blocks[ $i ]['hidden']; } );
			if ( 1 !== count( $hits ) && ! $twins ) {
				return self::error( $hits ? 'ambiguous' : 'no_place', ( $hits ? 'Hay varias secciones de tarjetas «' . self::clip( $name, 60 ) . '»: usa su id (options, tarjetas_fijas).' : 'No encontré una sección de tarjetas hechas a mano «' . self::clip( $name, 60 ) . '».' ) . ( $names ? ' Las que hay: ' . self::join( array_map( array( __CLASS__, 'quoted' ), array_slice( $names, 0, 8 ) ) ) . '.' : '' ), $hits ? 400 : 404 );
			}
			foreach ( $hits as $i ) {
				$jobs[ $i ]  = $want;
				$named[ $i ] = true;
			}
		}
		if ( $auto ) {
			foreach ( array_keys( $blocks ) as $n => $i ) {
				if ( isset( $jobs[ $i ] ) ) {
					continue;
				}
				if ( $n < self::MAX_SECTIONS ) {
					$jobs[ $i ] = array();
				} else {
					$more[ $i ] = $blocks[ $i ];
				}
			}
		}
		ksort( $jobs );
		if ( count( $jobs ) > self::MAX_SECTIONS ) {
			return self::error( 'too_many', 'Una llamada cambia hasta ' . self::MAX_SECTIONS . ' secciones: repártelas en dos llamadas.' );
		}
		$width = self::content_width( $post );
		$items = array();
		$new   = $tree;
		foreach ( $jobs as $i => $want ) {
			$item = self::convert_one( $blocks[ $i ], $want, $input, $new, $width, isset( $named[ $i ] ), $whole );
			if ( is_wp_error( $item ) ) {
				$code = (string) preg_replace( '/^' . preg_quote( self::ERR, '/' ) . '/', '', (string) $item->get_error_code() );
				if ( isset( $named[ $i ] ) ) {
					return self::error( $code, 'Sección ' . self::block_name( $blocks[ $i ] ) . ': ' . $item->get_error_message(), (int) ( $item->get_error_data()['status'] ?? 400 ) );
				}
				$llano     = array( 'own_settings' => 'su contenedor tiene ajustes propios que se perderían', 'sells' => 'son productos o llevan precio: perderían el precio y el botón de compra', 'untitled' => 'no tiene título y no se sabe de qué es', 'no_term' => 'no se sabe de qué categoría es', 'handpicked' => 'parecen publicaciones elegidas a mano: su título no es el de su categoría', 'empty' => 'no hay nada publicado con qué llenarla' );
				$skipped[] = array( 'titulo' => self::clip( $blocks[ $i ]['title'], 80 ), 'motivo' => self::clip( $item->get_error_message(), 240 ), 'pieza' => '', 'llano' => $llano[ $code ] ?? 'no supe con qué lista cambiarla' );
				continue;
			}
			$new     = Digitalisimo_AI_Fixed_Cards::swap( $new, $item['map'] );
			$items[] = $item;
		}
		foreach ( $more as $block ) {
			$skipped[] = array( 'titulo' => self::clip( $block['title'], 80 ), 'motivo' => 'Una llamada cambia hasta ' . self::MAX_SECTIONS . ' secciones y ésta quedó fuera: repite convert para cambiarla.', 'pieza' => '', 'llano' => 'se cambian ' . self::count_words( self::MAX_SECTIONS ) . ' por vez: queda para la siguiente' );
		}
		if ( ! $items ) {
			$why = array();
			foreach ( array_slice( $skipped, 0, 6 ) as $row ) {
				$why[] = ( '' !== $row['titulo'] ? self::quoted( $row['titulo'] ) : 'una sección sin título' ) . ': ' . $row['motivo'];
			}
			return self::error( 'no_terms', 'No cambié nada en ' . self::where( $post ) . ': ' . implode( ' · ', $why ) . ' Si alguna muestra publicaciones y la persona la quiere como lista, repite con sections: [{section, term}] (term "*": todo el sitio); si no lo sabes, pregunta.', 404 );
		}
		$dirty = self::dirty( $new, array_merge( array(), ...array_map( function ( $item ) { return self::ids_of( $item['section'] ); }, $items ) ), $tree );
		if ( $dirty ) {
			return $dirty;
		}
		return self::sealed( array( 'post' => $post, 'convert' => $items, 'skipped' => $skipped, 'tree' => $new, 'trap' => Digitalisimo_AI_Popup_Rules::traps( (int) $post->ID, array( 'tree' => $new ) ), 'read' => self::print_of( $tree ) ), $input );
	}

	/**
	 * Una sección de tarjetas y el listado que la sustituye, o por qué no se cambia. Sin que la persona la haya nombrado
	 * ($asked) no se cambia lo que perdería algo que no se puede avisar bien a ciegas: productos (precio y botón de
	 * compra) y secciones sin título.
	 */
	private static function convert_one( array $block, array $want, array $input, array $tree, $width, $asked, $whole = false ) {
		$given = self::clean( $want['type'] ?? ( $input['type'] ?? '' ), 60 );
		$type  = self::type( '' !== $given ? $given : (string) $block['type'] );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$name  = (string) $type->name;
		$price = in_array( 'precio', (array) $block['extras'], true );
		if ( ! $asked && ( 'product' === $name || $price ) ) {
			return self::error( 'sells', ( 'product' === $name ? 'sus tarjetas son productos' : 'sus tarjetas llevan un precio' ) . ': una lista automática muestra la foto y el nombre, sin precio ni botón de compra, así que no la cambié. Si la persona la quiere así, repite convert con sections y esta sección.', 422 );
		}
		if ( ! $asked && '' === (string) $block['title'] ) {
			return self::error( 'untitled', 'no tiene título y no se sabe de qué es: si muestra publicaciones, repite convert con sections, su section (el id que da options) y su term.', 404 );
		}
		$given = self::clean( $want['term'] ?? '' );
		$term  = null;
		if ( '' !== $given && '*' !== $given ) {
			$term = self::term( $given, $name, self::clean( $want['taxonomy'] ?? '', 60 ) );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
		} elseif ( '' === $given ) {
			$guess = null;
			$term  = self::term_of( $block, $name, $asked, $asked || $whole, $guess );
			if ( null === $term && $guess ) {
				// Publicaciones de una misma categoría bajo un título que no la nombra («Las favoritas de la casa»): pueden ser
				// elegidas a mano. No se cambian solas: sólo si la persona pidió esa sección o todas.
				return self::error( 'handpicked', 'su título no es el de una categoría y sus tarjetas parecen elegidas a mano (todas son de ' . self::quoted( (string) $guess->name ) . '). Si la persona la quiere como lista de ' . self::quoted( (string) $guess->name ) . ', repite convert con sections y esta sección; si no, déjala.', 404 );
			}
			if ( null === $term && ! preg_match( self::GENERIC, self::norm( $block['title'] ) ) ) {
				return self::error( 'no_term', 'no se sabe de qué categoría es: su título no es el de una categoría que tengan todas sus publicaciones, y éstas no comparten una sola. Di term (o "*" para todo el sitio) si la persona la quiere como lista.', 404 );
			}
		}
		// Diseño, cuántas, qué mostrar y orden llegan ya comprobados (checked()): uno que no existe es un error, no «el de siempre».
		$order   = (string) ( $input['order'] ?? 'recent' );
		$layout  = (string) ( $want['layout'] ?? ( $input['layout'] ?? $block['layout'] ) );
		$layout  = isset( self::LAYOUTS[ $layout ] ) ? $layout : 'grid';
		$given_n = isset( $want['count'] ) || isset( $input['count'] );
		$n       = $given_n ? (int) ( $want['count'] ?? $input['count'] ) : (int) $block['cards'];
		$capped  = ! $given_n && $n > self::MAX_COUNT;
		if ( 'featured' === $layout && $given_n && $n < 2 ) {
			return self::error( 'count', 'el diseño featured lleva una grande y al menos una chica: pide 2 o más, u otro diseño.' );
		}
		$n       = max( 'featured' === $layout ? 2 : 1, min( self::MAX_COUNT, $n ) );
		$show    = $want['show'] ?? ( $input['show'] ?? null );
		$show    = is_array( $show ) ? array_values( $show ) : array_values( array_filter( array( $block['image'] ? 'image' : '', $block['date'] ? 'date' : '', $block['excerpt'] ? 'excerpt' : '' ) ) );
		if ( 'headlines' === $layout ) {
			$show = array_values( array_diff( $show, array( 'image' ) ) );
		}
		$first = (string) $block['parts'][0];
		$above = ! empty( $input['no_repeat'] ) ? self::shown_above( self::listings_before( $tree, $first ) ) : array();
		$ids   = self::sample( $name, $term, $n, $order, $above );
		if ( ! $ids ) {
			return $above ? self::error( 'empty', 'con no_repeat quedaría vacía: los listados de arriba ya muestran todo.', 404 ) : self::empty_error( $type, $term );
		}
		$spec = array(
			'type'      => $name,
			'term'      => $term ? (int) $term->term_taxonomy_id : 0,
			'taxonomy'  => $term ? (string) $term->taxonomy : '',
			'badge'     => self::badge_taxonomy( $name, $term ),
			'count'     => $n,
			'layout'    => $layout,
			'show'      => $show,
			'title'     => '',
			'order'     => $order,
			'no_repeat' => ! empty( $input['no_repeat'] ),
			'container' => self::containers(),
			'width'     => $width,
			'exclude'   => self::hidden_terms( $name ),
		);
		if ( $layout === $block['layout'] && in_array( $layout, array( 'grid', 'headlines' ), true ) ) {
			// El acomodo del original: las mismas tarjetas por fila (aunque la página sea angosta), con marco sólo si lo
			// tenían, con el tamaño de su título y la proporción de su foto. En celular, una por fila como siempre.
			$spec['columns']  = max( 1, min( 6, (int) ( $block['columns'] ?? 0 ) ) );
			$spec['plain']    = empty( $block['framed'] );
			$spec['title_px'] = (int) ( $block['title_px'] ?? 0 );
			$spec['pad']      = is_array( $block['pad'] ?? null ) ? $block['pad'] : null;
			$meta             = ! empty( $block['image_id'] ) && function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $block['image_id'] ) : null;
			if ( is_array( $meta ) && (int) ( $meta['width'] ?? 0 ) > 0 && (int) ( $meta['height'] ?? 0 ) > 0 ) {
				$spec['ratio'] = (int) $meta['height'] / (int) $meta['width'];
			}
		}
		// El color y el peso del título de las tarjetas, en cualquier diseño: los que les dio la persona.
		$spec['title_color']  = (array) ( $block['title_color'] ?? array() );
		$spec['title_weight'] = (string) ( $block['title_weight'] ?? '' );
		$spec['title_font']   = self::font( (string) ( $block['title_font'] ?? '' ) );
		// Un título clásico que no dice los suyos se ve con el color y la letra «primarios» del sitio (lo de fábrica del
		// constructor para un título, salvo que el sitio lo tenga apagado): el listado los conserva.
		$primary = self::kit_primary();
		if ( array() === $spec['title_color'] && ! empty( $block['title_default'] ) && $primary['color'] ) {
			$spec['title_color'] = array( 'global' => 'primary' );
		}
		if ( '' === $spec['title_weight'] && ! empty( $block['weight_default'] ) && '' !== $primary['weight'] ) {
			$spec['title_weight'] = $primary['weight'];
		}
		$at = Digitalisimo_AI_Fixed_Cards::locate( $tree, $first );
		if ( null === $at ) {
			return self::error( 'gone', 'sus tarjetas ya no están donde estaban.', 422 );
		}
		$bg   = '';
		$spec = self::fit( $spec, $at, $bg );
		if ( count( $block['parts'] ) > 1 ) {
			// Tarjetas sueltas o en varias filas: el ancho propio es el de una y los ajustes son los de una tarjeta; el
			// listado ocupa el ancho de todas y no hereda nada de ellas (el detector sólo junta filas sin nada suyo).
			$spec['own_width'] = 0;
			$spec['width']     = (int) round( $width * $at['width'] );
			$spec['keep']      = array();
			$bg                = (string) $at['bg'];
		} elseif ( ! empty( $spec['lost'] ) ) {
			return self::error( 'own_settings', 'su contenedor tiene ajustes propios que el del listado no puede llevar aquí (' . self::clip( implode( ', ', array_slice( (array) $spec['lost'], 0, 3 ) ), 80 ) . '): no la cambié.', 422 );
		}
		unset( $spec['lost'] );
		$section  = self::build( $spec, self::palette( 'grid' === $spec['layout'], $tree, $bg ) );
		$map      = array();
		$previous = array();
		foreach ( $block['parts'] as $k => $id ) {
			$node = Digitalisimo_AI_Fixed_Cards::locate( $tree, $id );
			if ( null === $node || 1 !== Digitalisimo_AI_Fixed_Cards::count_id( $tree, $id ) ) {
				return self::error( 'same_id', 'en la página hay más de un elemento con su mismo identificador.', 422 );
			}
			$previous[]          = $node['node'];
			$map[ (string) $id ] = 0 === $k ? array( $section ) : array();
		}
		// Lo que la persona debe saber antes de decir que sí (en llano, para la tarjeta) y el modelo después.
		$who   = self::block_name( $block );
		$notes = array();
		if ( $capped ) {
			$notes[] = self::ucfirst( $who ) . ' tenía más tarjetas que el máximo de una lista (' . self::count_words( self::MAX_COUNT ) . '): mostrará ' . self::count_words( self::MAX_COUNT ) . ', sin paginación.';
		}
		if ( 'product' === $name ) {
			$notes[] = 'En ' . $who . ' son productos: la lista muestra su foto y su nombre, sin precio ni botón de compra.';
		} else {
			$lost = array_filter( array( $price ? 'un precio' : '', array_intersect( Digitalisimo_AI_Fixed_Cards::BUTTONS, (array) $block['extras'] ) ? 'un botón' : '' ) );
			if ( $lost ) {
				$notes[] = 'Las tarjetas de ' . $who . ' llevaban ' . self::join( array_values( $lost ) ) . ' puesto a mano que la lista no muestra (la foto y el título de cada publicación llevan a ella).';
			}
		}
		return array( 'block' => $block, 'type' => $type, 'term' => $term, 'spec' => $spec, 'section' => $section, 'map' => $map, 'previous' => $previous, 'ids' => $ids, 'capped' => $capped, 'notes' => $notes );
	}

	/**
	 * ¿Es la categoría por omisión del sitio («Sin categoría»)? Ahí cae lo que nadie clasificó; no es un tema. Vale la
	 * de los ajustes (de entradas y de productos) y la que WordPress o la tienda crearon al instalar, por su slug en
	 * inglés, en español y en el idioma del sitio, aunque después se haya elegido otra por omisión.
	 */
	private static function is_default( $term ) {
		if ( ! is_object( $term ) ) {
			return false;
		}
		if ( in_array( (int) $term->term_id, array_filter( array( (int) get_option( 'default_category', 0 ), (int) get_option( 'default_product_cat', 0 ) ) ), true ) ) {
			return true;
		}
		$slugs = self::DEFAULT_SLUGS;
		if ( function_exists( '_x' ) && function_exists( 'sanitize_title' ) ) {
			$slugs[] = sanitize_title( _x( 'Uncategorized', 'Default category slug' ) );
			$slugs[] = sanitize_title( _x( 'uncategorized', 'Default category slug', 'woocommerce' ) );
		}
		return in_array( (string) ( $term->slug ?? '' ), $slugs, true );
	}

	/** Los términos de una publicación en una clasificación. */
	private static function terms_of( $post_id, $taxonomy ) {
		$terms = function_exists( 'get_the_terms' ) ? get_the_terms( (int) $post_id, (string) $taxonomy ) : null;
		return is_array( $terms ) ? array_values( array_filter( $terms, 'is_object' ) ) : array();
	}

	/** ¿Todas esas publicaciones tienen ese término (o uno que cuelga de él, que su listado también muestra)? */
	private static function all_in( array $posts, $term ) {
		if ( ! $posts ) {
			return false;
		}
		foreach ( $posts as $id ) {
			$ok = false;
			foreach ( self::terms_of( $id, (string) $term->taxonomy ) as $mine ) {
				$up = function_exists( 'get_ancestors' ) ? array_map( 'intval', (array) get_ancestors( (int) $mine->term_id, (string) $term->taxonomy, 'taxonomy' ) ) : array();
				if ( (int) $mine->term_id === (int) $term->term_id || in_array( (int) $term->term_id, $up, true ) ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * La categoría de una sección de tarjetas, o null si no se sabe. Lo que manda es a qué publicaciones enlazan sus
	 * tarjetas: vale la categoría que se llama como el título sólo si TODAS la tienen (un «Servicios» con tarjetas que no
	 * son de la categoría «Servicios» no es esa categoría) y, si el título no nombra ninguna, la única que comparten
	 * todas. Nunca la categoría por omisión del sitio. Si la persona nombró la sección ($asked), el título basta. La que
	 * sólo comparten (sin que el título la nombre) vale si la persona pidió esa sección o todas ($infer); si no, sale en
	 * $guess para decirla.
	 */
	private static function term_of( array $block, $type, $asked, $infer = true, &$guess = null ) {
		$title   = self::norm( $block['title'] );
		$posts   = array_slice( array_values( array_unique( array_filter( array_map( 'intval', (array) ( $block['posts'] ?? array() ) ) ) ) ), 0, 24 );
		if ( '' !== $title ) {
			// El nombre exacto de una categoría manda aunque suene genérico («Novedades», «Noticias»). Primero la clasificación principal (categorías) y luego las demás: una categoría gana a una etiqueta del mismo nombre.
			$main = self::badge_taxonomy( $type, null );
			foreach ( array_filter( array( $main, 'post_tag' !== $main ? '*' : '' ) ) as $tax ) {
				$term = self::term( self::clean( $block['title'] ), $type, '*' === $tax ? '' : $tax );
				if ( is_wp_error( $term ) || (int) $term->count <= 0 || self::norm( (string) $term->name ) !== $title ) {
					continue;
				}
				if ( $asked || ( ! self::is_default( $term ) && self::all_in( $posts, $term ) ) ) {
					return $term;
				}
				return null; // El título nombra una categoría que sus tarjetas no tienen: no se adivina otra.
			}
		}
		if ( count( $posts ) < 2 || preg_match( self::GENERIC, $title ) ) {
			return null;
		}
		foreach ( self::taxonomies( $type ) as $tax => $object ) {
			$common = null;
			foreach ( $posts as $id ) {
				$mine = array();
				foreach ( self::terms_of( $id, (string) $tax ) as $t ) {
					if ( ! self::is_default( $t ) ) {
						$mine[ (int) $t->term_taxonomy_id ] = $t;
					}
				}
				$common = null === $common ? $mine : array_intersect_key( $common, $mine );
				if ( ! $common ) {
					break;
				}
			}
			if ( $common && 1 === count( $common ) ) {
				if ( ! $infer ) {
					$guess = reset( $common ); // La que comparten: se dice, pero no se da por buena sin que la pidan.
					return null;
				}
				return reset( $common );
			}
		}
		return null;
	}

	private static function apply_convert( array $plan ) {
		$post  = $plan['post'];
		$items = array();
		foreach ( $plan['convert'] as $item ) {
			$items[] = array( 'section' => (string) $item['section']['id'], 'title' => self::clip( $item['block']['title'], 80 ), 'previous' => $item['previous'] );
		}
		// La copia para deshacer, ANTES de escribir.
		// El documento se vuelve a leer aquí: se guarda sobre el de ahora, y sólo si es el mismo que vio el plan.
		$loaded = self::fresh( $plan );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$id    = self::add( array( 'post' => (int) $post->ID, 'items' => $items, 'where' => self::where( $post ) ) );
		$saved = self::save( $loaded['doc'], $plan['tree'] );
		if ( is_wp_error( $saved ) ) {
			self::drop_untouched( $id, $loaded['tree'], $post );
			return $saved;
		}
		$now  = method_exists( $saved, 'get_elements_data' ) ? (array) $saved->get_elements_data() : array();
		$rows = array();
		foreach ( $plan['convert'] as $i => $item ) {
			$kept = Digitalisimo_AI_Fixed_Cards::locate( $now, $items[ $i ]['section'] );
			if ( ! $kept ) {
				return new WP_Error( self::ERR . 'not_saved', 'El constructor no guardó alguna de las secciones. No pude confirmar cómo quedó ' . self::where( $post ) . ': revísala antes de repetir; se puede deshacer en el editor (historial).', array( 'status' => 500 ) );
			}
			$items[ $i ]['hash'] = self::hash( $kept['node'] );
			$items[ $i ]['look'] = self::look( $kept['node'] );
			$rows[]              = array(
				'section_id'  => $items[ $i ]['section'],
				'titulo'      => $items[ $i ]['title'],
				'muestra'     => self::label( $item ),
				'por_fila'    => (int) ( $item['spec']['columns'] ?? 0 ),
				'ahora_salen' => array_map( function ( $post_id ) { return self::clip( (string) get_the_title( (int) $post_id ), 70 ); }, array_slice( $item['ids'], 0, 3 ) ),
			) + ( '' !== (string) $item['block']['hidden'] ? array( 'solo_en' => (string) $item['block']['hidden'] ) : array() ) + ( $item['notes'] ? array( 'avisos' => $item['notes'] ) : array() );
		}
		self::update_entry( $id, array( 'items' => $items ) );
		// Las tarjetas de antes pesan: sólo las últimas conversiones las guardan.
		$old = array_slice( array_reverse( array_values( array_filter( self::entries(), function ( $row ) { return ! empty( $row['items'] ); } ) ) ), self::KEEP_CONVERT );
		foreach ( $old as $row ) {
			self::update_entry( $row['id'], array( 'items' => array() ) );
		}
		$live = in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true );
		$out  = array(
			'ok'        => true,
			'change_id' => $id,
			'post_id'   => (int) $post->ID,
			'donde'     => self::where( $post ),
			'secciones' => $rows,
			'estado'    => $live ? 'guardada_sin_publicar' : 'borrador',
			'nota'      => 'Cada sección conserva su título, su lugar y su acomodo (las mismas por fila; en celular, una por fila), y ahora se actualiza sola: los títulos y las fotos que salen son los de cada publicación, no los escritos a mano. Di los avisos de cada sección. ' . ( $live ? 'Quedó guardado sin publicar: lo que ven los visitantes no cambió. Cuando la persona lo pida, publícalo con publish-document (post_id ' . (int) $post->ID . ').' : 'Quedó en el borrador.' ),
		);
		if ( $plan['skipped'] ) {
			$out['sin_cambiar'] = self::left( $plan['skipped'] );
			$out['nota']       .= ' Las de sin_cambiar se quedaron exactamente como estaban, cada una por su motivo: dilo. Si alguna muestra publicaciones y la persona la quiere como lista, repite convert con sections: [{section, term}].';
		}
		if ( self::sitewide( $post ) ) {
			$out['se_ve_en_todo_el_sitio'] = true;
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$out['nota'] .= ' ' . self::SELF_EDITING;
		}
		$out['nota'] .= self::$fell;
		return array_merge( $out, self::links( $saved, (int) $post->ID, $live ) );
	}

	private static function undo_check_convert( array $entry, $post, array $tree ) {
		if ( ! $entry['items'] ) {
			return self::error( 'old', 'Ese cambio ya es viejo: no se guardan sus tarjetas de antes. En el historial del editor puede estar la versión anterior.', 422 );
		}
		$map       = array();
		$names     = array();
		$retouched = array();
		foreach ( $entry['items'] as $item ) {
			$at   = Digitalisimo_AI_Fixed_Cards::locate( $tree, (string) $item['section'] );
			$name = '' !== (string) $item['title'] ? self::quoted( $item['title'] ) : 'una sección sin título';
			if ( ! $at ) {
				return self::error( 'gone', 'El listado de ' . $name . ' ya no está en ' . self::where( $post ) . ': no deshago el cambio.', 422 );
			}
			if ( empty( $item['hash'] ) || ! hash_equals( (string) $item['hash'], self::hash( $at['node'] ) ) ) {
				return self::error( 'changed', 'Alguien cambió después el listado de ' . $name . ': no deshago para no perder ese cambio.', 422 );
			}
			if ( 1 !== Digitalisimo_AI_Fixed_Cards::count_id( $tree, (string) $item['section'] ) ) {
				return self::error( 'same_id', self::SAME_ID, 422 );
			}
			if ( self::retouched( $item['look'] ?? null, $at['node'] ) ) {
				$retouched[] = $name;
			}
			$map[ (string) $item['section'] ] = (array) $item['previous'];
			$names[]                          = $name;
		}
		return array( 'post' => $post, 'previous' => null, 'map' => $map, 'label' => self::join( array_values( array_unique( $names ) ) ), 'retouched' => array_values( array_unique( $retouched ) ) );
	}

	/**
	 * Lo de una sección que la huella (hash()) no mira y que alguien puede retocar a mano después: colores, columnas,
	 * letras, tamaños, espacios y fondos, y también su ancla, sus clases, dónde se oculta y quién la ve, por elemento. Con ella el deshacer avisa de que esos retoques se
	 * pierden, en vez de pisarlos callado.
	 */
	private static function look( array $el ) {
		$out  = array();
		$walk = function ( array $node ) use ( &$walk, &$out ) {
			$row = array();
			foreach ( (array) ( $node['settings'] ?? array() ) as $key => $value ) {
				if ( preg_match( '/(color|columns|font_|typography|_gap|_ratio|padding|margin|width|background|border|shadow|__globals__|show_|meta_data|_tag$|excerpt_length|align|_element_id|css_classes|^hide_|display_conditions|visibility|custom_css|_attributes|read_more)/', (string) $key ) ) {
					$flat = self::flat( $value );
					if ( '' !== $flat ) {
						$row[ (string) $key ] = substr( md5( $flat ), 0, 8 );
					}
				}
			}
			$out[] = $row;
			foreach ( (array) ( $node['elements'] ?? array() ) as $child ) {
				if ( is_array( $child ) ) {
					$walk( $child );
				}
			}
		};
		$walk( $el );
		return $out;
	}

	/** Un ajuste como texto, sin lo vacío ni el orden de sus claves (el editor, al guardar, añade y quita vacíos). */
	private static function flat( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $inner ) {
				$text = self::flat( $inner );
				if ( '' !== $text ) {
					$out[ (string) $key ] = $text;
				}
			}
			ksort( $out );
			return $out ? (string) wp_json_encode( $out ) : '';
		}
		return is_bool( $value ) ? ( $value ? '1' : '' ) : trim( (string) $value );
	}

	/**
	 * ¿Alguien le retocó el aspecto a la sección después de ponerla? Cuenta un ajuste que ahora vale otra cosa o que no
	 * estaba; uno que falta no (el editor quita al guardar los que valen lo de fábrica).
	 */
	private static function retouched( $saved, array $node ) {
		if ( ! is_array( $saved ) ) {
			return false;
		}
		foreach ( self::look( $node ) as $i => $row ) {
			foreach ( $row as $key => $value ) {
				if ( ! isset( $saved[ $i ][ $key ] ) || $saved[ $i ][ $key ] !== $value ) {
					return true;
				}
			}
		}
		return false;
	}

	/** «una sección», «un producto», «tres entradas»: como count_words(), con el género de lo que no acaba en «a». */
	private static function how_many( $n, $one, $many ) {
		if ( 1 === (int) $n ) {
			$first = (string) strtok( (string) $one, ' ' );
			return ( preg_match( '/(a|ción|sión|dad|tad|tud|umbre)$/u', $first ) ? 'una ' : 'un ' ) . $one;
		}
		return self::count_words( (int) $n, $one, $many );
	}

	/** Una sola tarjeta para todas las secciones que cambian: cuál, por qué listado, qué se pierde y cuáles no se tocan. */
	private static function card_convert( array $plan ) {
		$post  = $plan['post'];
		$parts = array();
		$notes = array();
		foreach ( $plan['convert'] as $item ) {
			$with = array();
			foreach ( $item['spec']['show'] as $key ) {
				$with[] = self::SHOW[ $key ];
			}
			$parts[] = self::block_name( $item['block'] ) . ' (' . ( (int) $item['block']['cards'] > self::MAX_COUNT ? 'más de ' . self::count_words( self::MAX_COUNT ) . ' tarjetas fijas' : self::how_many( (int) $item['block']['cards'], 'tarjeta fija', 'tarjetas fijas' ) ) . ' por ' . self::label( $item ) . ', ' . self::LAYOUTS[ $item['spec']['layout'] ]['words'] . ( $with ? ' con ' . self::join( $with ) : '' ) . ')';
			$notes   = array_merge( $notes, $item['notes'] );
		}
		$one  = 1 === count( $parts );
		// Un texto largo escrito a mano en cada tarjeta se toma por su resumen: el listado pone el de la publicación.
		$texts = (bool) array_filter( $plan['convert'], function ( $item ) { return in_array( 'excerpt', (array) $item['spec']['show'], true ); } );
		$text  = 'Voy a cambiar en ' . self::where( $post ) . ' las tarjetas hechas a mano por listas que se actualizan solas en ' . self::how_many( count( $parts ), 'sección', 'secciones' ) . ': ' . implode( '; ', $parts ) . '. ' . ( $one ? 'La sección conserva' : 'Cada una conserva' ) . ' su título y su lugar, y cada vez que se publique algo ahí aparece solo. Los títulos' . ( $texts ? ', las fotos y los resúmenes' : ' y las fotos' ) . ' que salgan serán los de cada publicación, no los escritos a mano.';
		if ( array_filter( $plan['convert'], function ( $item ) { return '' !== (string) $item['block']['hidden']; } ) ) {
			$text .= ' Lo que está hecho una vez para computadora y otra para celular queda en dos listas, cada una en su pantalla.';
		}
		foreach ( array_slice( array_values( array_unique( $notes ) ), 0, 6 ) as $note ) {
			$text .= ' ' . $note;
		}
		if ( $plan['skipped'] ) {
			$left = array();
			foreach ( array_slice( $plan['skipped'], 0, 5 ) as $row ) {
				$left[] = ( '' !== $row['titulo'] ? self::quoted( $row['titulo'] ) : 'una sección sin título' ) . ' (' . rtrim( (string) $row['llano'], '.' ) . ')';
			}
			$rest  = count( $plan['skipped'] ) - count( $left );
			$text .= ' No toco ' . self::join( $left ) . ( $rest > 0 ? ', ni ' . ( 1 === $rest ? 'otra sección más' : 'otras ' . self::count_words( $rest ) . ' secciones' ) : '' ) . '.';
		}
		if ( self::sitewide( $post ) ) {
			$text .= ' Es parte de todo tu sitio: se verá en todas las páginas que la usan.';
		}
		$text .= in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true ) ? ' Tu sitio no cambia todavía: queda guardado sin publicar para que lo revises primero.' : ' Es un borrador: no se ve en tu sitio.';
		if ( '' !== (string) ( $plan['trap'] ?? '' ) ) {
			$text .= ' Así no se podrá publicar: ' . $plan['trap'];
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$text .= ' ' . self::SELF_EDITING;
		}
		return array( 'text' => $text, 'undo' => true, 'server_input' => array( 'plan_seal' => self::seal( $plan ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['convert'] ) ) {
			return self::card_convert( $plan );
		}
		$post = $plan['post'];
		$spec = $plan['spec'];
		$look = self::LAYOUTS[ $spec['layout'] ]['words'];
		$with = array();
		foreach ( $spec['show'] as $key ) {
			$with[] = self::SHOW[ $key ];
		}
		$what = self::label( $plan ) . ', ' . $look . ( $with ? ' con ' . self::join( $with ) : '' );
		if ( '' !== $plan['replace'] ) {
			$text = 'Voy a cambiar en ' . self::where( $post ) . ' la sección que se actualiza sola' . ( $plan['previous'] ? ' ' . self::quoted( self::first_text( $plan['previous'] ) ) : '' ) . ': ahora mostrará ' . $what . '.';
		} else {
			$text = 'Voy a poner en ' . self::where( $post ) . ( '' !== $plan['place'] ? ', ' . $plan['place'] . ',' : '' ) . ' una sección que se actualiza sola: ' . $what . '.';
		}
		if ( '' !== $plan['replace'] ) {
			$text .= ( null === $plan['retitle'] ? '' : ( '' === $plan['retitle'] ? ' Queda sin título.' : ' Su título pasa a ser ' . self::quoted( $plan['retitle'] ) . '.' ) ) . ( ! empty( $plan['changes'] ) ? ' Del listado sólo cambia ' . self::join( (array) $plan['changes'] ) . '.' : ' El listado no cambia.' ) . ' Lo demás de la sección queda como está.' . ( '' !== (string) ( $plan['told'] ?? '' ) ? ' ' . $plan['told'] : '' ) . ( '' !== (string) ( $plan['note'] ?? '' ) ? ' ' . $plan['note'] : '' );
		} elseif ( '' !== $spec['title'] ) {
			$text .= ' Lleva el título ' . self::quoted( $spec['title'] ) . '.';
		}
		$text .= ' Cada vez que se publique algo ahí, aparece solo, sin tocar la página.';
		if ( 'product' === (string) $spec['type'] ) {
			$text .= ' De cada producto salen su foto y su nombre, sin precio ni botón de compra.';
		}
		if ( $spec['no_repeat'] ) {
			$text .= ' No repite lo que ya muestran los listados de arriba.';
		}
		if ( self::sitewide( $post ) ) {
			$text .= ' Es parte de todo tu sitio: se verá en todas las páginas que la usan.';
		}
		$status = (string) ( $post->post_status ?? '' );
		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			$text .= ' Tu sitio no cambia todavía: queda guardada sin publicar para que la revises primero.';
		} else {
			$text .= ' Es un borrador: no se ve en tu sitio.';
		}
		if ( '' !== (string) ( $plan['trap'] ?? '' ) ) {
			$text .= ' Así no se podrá publicar: ' . $plan['trap'];
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$text .= ' ' . self::SELF_EDITING;
		}
		return array( 'text' => $text, 'undo' => true, 'server_input' => array( 'plan_seal' => self::seal( $plan ) ) );
	}

	protected static function undo_card( array $plan ) {
		$post = $plan['post'];
		$name = '' !== (string) $plan['label'] ? ' (' . $plan['label'] . ')' : '';
		$text = isset( $plan['map'] ) ? 'Voy a volver a poner en ' . self::where( $post ) . ' las tarjetas de antes en ' . $plan['label'] . ': dejarán de actualizarse solas.' : ( $plan['previous']
			? 'Voy a dejar como estaba la sección que se actualiza sola de ' . self::where( $post ) . $name . '.'
			: 'Voy a quitar de ' . self::where( $post ) . ' la sección que se actualiza sola' . $name . '.' );
		if ( ! empty( $plan['retouched'] ) ) {
			$text .= ' Ojo: después alguien le retocó a mano el aspecto o los ajustes (colores, columnas, tamaños, ancla o quién la ve) a ' . self::join( $plan['retouched'] ) . '; al deshacer, esos retoques se pierden.';
		}
		if ( in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true ) ) {
			$text .= ' Queda guardado sin publicar para que lo revises primero.';
		}
		return array( 'text' => $text, 'undo' => false );
	}

	/** «cuatro entradas de «Recetas» (categoría), lo más reciente»: lo que muestra, sin números ni nombres internos. */
	private static function label( array $plan ) {
		$type  = $plan['type'];
		$count = (int) $plan['spec']['count'];
		list( $many, $one ) = self::type_words( $type );
		$text  = self::how_many( $count, $one, $many );
		if ( $plan['term'] ) {
			$tax   = function_exists( 'get_taxonomy' ) ? get_taxonomy( (string) $plan['term']->taxonomy ) : null;
			$text .= ' de ' . self::quoted( (string) $plan['term']->name ) . ( $tax ? ' (' . self::tax_words( $tax )[1] . ')' : '' );
		} else {
			$text .= ' de todo el sitio';
		}
		return $text . ', ' . (string) ( $plan['order_words'] ?? self::ORDERS[ $plan['spec']['order'] ][3] );
	}

	/* ------------------------------------------------------------------ */
	/* La sección (funciones puras).                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * El árbol de la sección: un contenedor (o una sección con columnas, donde el sitio no usa contenedores) con el
	 * título y uno o dos listados.
	 *
	 * @param array $spec    type, term (term_taxonomy_id), taxonomy, badge, count, layout, show, title, order, no_repeat, container
	 *                       y width (el ancho en px que tiene el contenido de la página: en una página angosta, menos columnas).
	 *                       Opcionales, para parecerse a lo que sustituye: columns, plain (sin marco), title_px y ratio.
	 * @param array $palette Lo que devuelve palette(): colores y letras del sitio para la sección.
	 * @return array El elemento raíz, con ids nuevos.
	 */
	public static function build( array $spec, array $palette ) {
		$layout = (string) $spec['layout'];
		$show   = (array) $spec['show'];
		$count  = (int) $spec['count'];
		$image  = in_array( 'image', $show, true );
		$body   = array();
		// Cuántas tarjetas caben por fila sin apretarse (unos 250 px cada una): cuatro en una página de ancho normal.
		$width  = (int) ( $spec['width'] ?? 0 );
		$fit    = $width > 0 ? max( 1, min( 4, (int) floor( ( $width + 30 ) / 250 ) ) ) : 4;
		// Lo que se conserva de lo que había (convert, o replace de un listado): columnas por fila y tamaño del título.
		$keep   = max( 0, min( 6, (int) ( $spec['columns'] ?? 0 ) ) );
		$px     = (int) ( $spec['title_px'] ?? 0 );
		$px     = $px >= 11 && $px <= 48 ? $px : 0;
		$half   = function ( $cols ) {
			return $cols > 2 ? max( 2, (int) ceil( $cols / 2 ) ) : $cols;
		};
		if ( 'featured' === $layout ) {
			$big   = self::listing( $spec, $palette, 'classic', array( 'n' => 1, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'top' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( 30, 26, 22 ), 'tag' => 'h3' ) );
			$small = self::listing( $spec, $palette, 'classic', array( 'n' => $count - 1, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'left' : 'none', 'excerpt' => false, 'size' => array( 17, 17, 16 ), 'tag' => 'h4', 'skip' => 1, 'gap' => 18, 'image' => 36 ) );
			$body  = array( self::split( array( $big ), array( $small ), (bool) $spec['container'] ) );
		} elseif ( 'list' === $layout ) {
			$body = array( self::listing( $spec, $palette, 'classic', array( 'n' => $count, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'left' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( 20, 20, 17 ), 'tag' => 'h3', 'gap' => 24 ) ) );
		} elseif ( 'headlines' === $layout ) {
			$cols = $keep ? $keep : ( $count > 5 && $fit >= 2 ? 2 : 1 );
			$body = array( self::listing( $spec, $palette, 'classic', array( 'n' => $count, 'columns' => array( $cols, $keep ? $half( $cols ) : $cols, 1 ), 'thumb' => 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( $px ? $px : 18, $px ? $px : 18, 17 ), 'tag' => 'h3', 'gap' => 16 ) ) );
		} else {
			$cols = $count <= 4 ? $count : ( 0 === $count % 4 ? 4 : 3 );
			if ( $keep ) {
				$cols = $keep; // Las del original (convert), aunque la página sea angosta.
			} elseif ( $cols > $fit ) {
				// En una página angosta: las que quepan, sin dejar una sola suelta en la última fila si se puede evitar.
				$cols = $fit >= 3 && 0 !== $count % 3 && 0 === $count % 2 ? 2 : $fit;
			}
			$each = $width > 0 ? $width / $cols : 285;
			$size = $px ? $px : ( $each < 190 ? 15 : ( $cols >= 4 ? 18 : 20 ) );
			$o    = array( 'n' => $count, 'columns' => array( $cols, $keep ? $half( $cols ) : min( 2, $cols ), 1 ), 'thumb' => $image ? 'top' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( $size, $size, 18 ), 'tag' => 'h3', 'tight' => $each < 190 );
			if ( $each < 190 ) {
				$o['col_gap'] = 16;
			}
			if ( ! empty( $spec['ratio'] ) ) {
				$o['ratio'] = (float) $spec['ratio'];
			}
			// Sin marco si las tarjetas del original no lo tenían: foto y título, como estaban.
			$body = array( self::listing( $spec, $palette, ! empty( $spec['plain'] ) ? 'classic' : 'cards', $o ) );
		}
		$children = $body;
		if ( '' !== (string) $spec['title'] ) {
			array_unshift( $children, self::heading( (string) $spec['title'], $palette ) );
		}
		$classes = self::CSS_CLASS . ' ' . self::CSS_CLASS . '--' . $layout;
		if ( ! empty( $spec['bare'] ) ) {
			return self::inner( $spec, $children, $classes . ' ' . self::INNER_CLASS );
		}
		if ( ! empty( $spec['container'] ) ) {
			return array(
				'id'       => self::new_id_el(),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array(
					'content_width'  => 'boxed',
					'flex_direction' => 'column',
					'flex_wrap'      => 'nowrap',
					'flex_wrap_mobile' => 'nowrap',
					'flex_gap'       => array( 'unit' => 'px', 'size' => 24, 'column' => '24', 'row' => '24', 'isLinked' => true ),
					'padding'        => self::box( 32, 16 ),
					'padding_mobile' => self::box( 24, 16 ),
					'css_classes'    => $classes,
				),
				'elements' => $children,
			);
		}
		return array(
			'id'       => self::new_id_el(),
			'elType'   => 'section',
			'isInner'  => false,
			'settings' => array( 'css_classes' => $classes, 'padding' => self::box( 32, 16 ), 'padding_mobile' => self::box( 24, 16 ) ),
			'elements' => array( self::column( 100, $children ) ),
		);
	}

	/**
	 * La sección que va dentro de otra, en el lugar de unas tarjetas: sin relleno propio, con el ancho y lo demás que
	 * tenía de suyo lo que sustituye (kept(): ancla, fondo, dónde se oculta) y con la pieza que admite su contenedor (una columna en una sección clásica; una sección interior en una
	 * columna; un contenedor en lo demás).
	 */
	private static function inner( array $spec, array $children, $classes ) {
		$parent = (string) ( $spec['parent'] ?? '' );
		$own    = (float) ( $spec['own_width'] ?? 0 );
		$keep   = (array) ( $spec['keep'] ?? array() );
		if ( 'section' === $parent ) {
			$column                            = self::column( $own > 0 ? $own : 100, $children );
			$column['settings']['css_classes'] = $classes;
			$column['isInner']                 = ! empty( $spec['parent_inner'] );
			return self::keep_on( $column, $keep );
		}
		if ( 'column' === $parent || empty( $spec['container'] ) ) {
			$section = 1 === count( $children ) && 'section' === ( $children[0]['elType'] ?? '' ) ? $children[0] : array( 'id' => self::new_id_el(), 'elType' => 'section', 'settings' => array(), 'elements' => array( self::column( 100, $children ) ) );
			$section['isInner']                 = '' !== $parent;
			$section['settings']['css_classes'] = $classes;
			$section['settings']['padding']     = self::box( 0, 0 );
			return self::keep_on( $section, $keep );
		}
		$width = $own > 0 && $own <= 100 ? $own : 100;
		return self::keep_on(
			array(
			'id'       => self::new_id_el(),
			'elType'   => 'container',
			'isInner'  => '' !== $parent,
			'settings' => array(
				'content_width'    => '' !== $parent ? 'full' : 'boxed',
				'flex_direction'   => 'column',
				'flex_wrap'        => 'nowrap',
				'flex_wrap_mobile' => 'nowrap',
				'width'            => array( 'unit' => '%', 'size' => $width ),
				'width_mobile'     => array( 'unit' => '%', 'size' => 100 ),
				'padding'          => self::box( 0, '' !== $parent ? 0 : 16 ),
				'css_classes'      => $classes,
			),
			'elements' => $children,
			),
			$keep
		);
	}

	/** Un listado («Entradas» de Elements) con su consulta acotada y los colores del sitio. */
	private static function listing( array $spec, array $palette, $skin, array $o ) {
		$p    = $skin . '_';
		$show = (array) $spec['show'];
		$meta = array_values( array_intersect( array( 'author', 'date' ), $show ) );
		$s    = array(
			'_skin'                     => $skin,
			'posts_post_type'           => (string) $spec['type'],
			'posts_orderby'             => self::ORDERS[ $spec['order'] ][0],
			'posts_order'               => self::ORDERS[ $spec['order'] ][2],
			'posts_ignore_sticky_posts' => 'yes',
			'posts_query_id'            => self::QUERY_ID,
			'pagination_type'           => '',
			$p . 'posts_per_page'       => (int) $o['n'],
			$p . 'columns'              => (string) $o['columns'][0],
			$p . 'columns_tablet'       => (string) $o['columns'][1],
			$p . 'columns_mobile'       => (string) $o['columns'][2],
			$p . 'thumbnail'            => (string) $o['thumb'],
			$p . 'show_title'           => 'yes',
			$p . 'title_tag'            => (string) $o['tag'],
			$p . 'show_excerpt'         => ! empty( $o['excerpt'] ) ? 'yes' : '',
			$p . 'excerpt_length'       => 22,
			$p . 'meta_data'            => $meta,
			$p . 'meta_separator'       => '·',
			$p . 'show_read_more'       => '',
			$p . 'row_gap'              => array( 'unit' => 'px', 'size' => (int) ( $o['gap'] ?? 30 ) ),
			$p . 'title_typography_typography'       => 'custom',
			$p . 'title_typography_font_size'        => array( 'unit' => 'px', 'size' => (int) $o['size'][0] ),
			$p . 'title_typography_font_size_tablet' => array( 'unit' => 'px', 'size' => (int) $o['size'][1] ),
			$p . 'title_typography_font_size_mobile' => array( 'unit' => 'px', 'size' => (int) $o['size'][2] ),
			$p . 'title_typography_line_height'      => array( 'unit' => 'em', 'size' => 1.25 ),
		);
		if ( ! empty( $spec['term'] ) ) {
			$s['posts_include']          = array( 'terms' );
			$s['posts_include_term_ids'] = array( (string) (int) $spec['term'] );
		}
		if ( ! empty( $spec['exclude'] ) ) {
			// Lo que el tipo de contenido esconde de sus listados (hidden_terms()): tampoco sale aquí.
			$s['posts_exclude']          = array( 'terms' );
			$s['posts_exclude_term_ids'] = array_map( 'strval', array_map( 'intval', (array) $spec['exclude'] ) );
		}
		if ( ! empty( $spec['no_repeat'] ) ) {
			// «Evitar duplicados» del constructor: deja fuera lo que ya pintó cualquier listado anterior de la página
			// (también la destacada de esta misma sección).
			$s['posts_avoid_duplicates'] = 'yes';
		} elseif ( ! empty( $o['skip'] ) ) {
			$s['posts_offset'] = (int) $o['skip'];
		}
		if ( 'left' === $o['thumb'] ) {
			$width                          = (int) ( $o['image'] ?? 30 );
			$s[ $p . 'image_width' ]        = array( 'unit' => '%', 'size' => $width );
			$s[ $p . 'image_width_tablet' ] = array( 'unit' => '%', 'size' => $width );
			$s[ $p . 'image_width_mobile' ] = array( 'unit' => '%', 'size' => max( 34, $width ) );
			$s[ $p . 'item_ratio' ]         = array( 'unit' => 'px', 'size' => 0.66 );
			$s[ $p . 'item_ratio_mobile' ]  = array( 'unit' => 'px', 'size' => 0.66 );
		}
		if ( in_array( 'category', $show, true ) && '' !== (string) $spec['badge'] ) {
			if ( 'cards' === $skin ) {
				$s['cards_show_badge']     = 'yes';
				$s['cards_badge_taxonomy'] = (string) $spec['badge'];
			} elseif ( in_array( (string) $spec['badge'], array( 'category', 'post_tag' ), true ) ) {
				$s['digitalisimo_post_terms'] = array( (string) $spec['badge'] );
			}
		} elseif ( 'cards' === $skin ) {
			$s['cards_show_badge'] = '';
		}
		if ( 'cards' === $skin ) {
			$s['cards_show_avatar']  = '';
			$s['cards_card_padding'] = array( 'unit' => 'px', 'size' => ! empty( $o['tight'] ) ? 12 : 20 );
		}
		if ( ! empty( $o['ratio'] ) ) {
			$s[ $p . 'item_ratio' ] = array( 'unit' => 'px', 'size' => round( max( 0.4, min( 1.5, (float) $o['ratio'] ) ), 2 ) );
		}
		if ( ! empty( $o['col_gap'] ) ) {
			$s[ $p . 'column_gap' ] = array( 'unit' => 'px', 'size' => (int) $o['col_gap'] );
		}
		$s = self::paint( $s, $p . 'title_color', $palette[ 'cards' === $skin ? 'title_card' : 'title' ] );
		if ( 'cards' === $skin ) {
			$s = self::paint( $s, 'cards_badge_bg_color', $palette['accent'] );
			if ( '' !== (string) $palette['on_accent'] ) {
				$s['cards_badge_color'] = (string) $palette['on_accent'];
			}
		}
		// Lo que las tarjetas que sustituye tenían de suyo (convert): el color y el peso de su título y su relleno.
		$own = (array) ( $spec['title_color'] ?? array() );
		if ( '' !== (string) ( $own['global'] ?? '' ) || '' !== (string) ( $own['hex'] ?? '' ) ) {
			unset( $s[ $p . 'title_color' ], $s['__globals__'][ $p . 'title_color' ] );
			$s = self::paint( $s, $p . 'title_color', array( 'global' => (string) ( $own['global'] ?? '' ), 'hex' => (string) ( $own['hex'] ?? '' ) ) );
		}
		if ( '' !== (string) ( $spec['title_weight'] ?? '' ) ) {
			$s[ $p . 'title_typography_font_weight' ] = (string) $spec['title_weight'];
		}
		$pad = is_array( $spec['pad'] ?? null ) ? $spec['pad'] : null;
		if ( $pad && 'cards' === $skin ) {
			$s['cards_card_padding'] = array( 'unit' => 'px', 'size' => max( 0, min( 50, (int) max( $pad['left'] ?? 0, $pad['right'] ?? 0 ) ) ) );
		} elseif ( $pad ) {
			$s['classic_box_padding'] = array( 'unit' => 'px', 'top' => (string) (int) ( $pad['top'] ?? 0 ), 'right' => (string) (int) ( $pad['right'] ?? 0 ), 'bottom' => (string) (int) ( $pad['bottom'] ?? 0 ), 'left' => (string) (int) ( $pad['left'] ?? 0 ), 'isLinked' => false );
		}
		if ( '' !== (string) $palette['heading_font'] ) {
			$s[ $p . 'title_typography_font_family' ] = (string) $palette['heading_font'];
		}
		if ( '' !== (string) ( $spec['title_font'] ?? '' ) ) {
			$s[ $p . 'title_typography_font_family' ] = (string) $spec['title_font']; // La que decían las tarjetas que sustituye.
		}
		if ( '' !== (string) $palette['body_font'] ) {
			foreach ( array( 'meta', 'excerpt' ) as $part ) {
				$s[ $p . $part . '_typography_typography' ]  = 'custom';
				$s[ $p . $part . '_typography_font_family' ] = (string) $palette['body_font'];
			}
		}
		return array( 'id' => self::new_id_el(), 'elType' => 'widget', 'widgetType' => self::WIDGET, 'settings' => $s, 'elements' => array() );
	}

	private static function heading( $title, array $palette ) {
		// Con su marca: así se sabe después cuál es el título de la herramienta y no se toca otro encabezado (refit()).
		$s = array( 'title' => (string) $title, 'header_size' => 'h2', '_css_classes' => self::TITLE_CLASS );
		$s = self::paint( $s, 'title_color', $palette['heading'] );
		if ( '' !== (string) $palette['heading_font'] ) {
			$s['typography_typography']  = 'custom';
			$s['typography_font_family'] = (string) $palette['heading_font'];
		}
		return array( 'id' => self::new_id_el(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => $s, 'elements' => array() );
	}

	/** Dos columnas (58 % y 42 %) que en celular quedan una debajo de otra. */
	private static function split( array $left, array $right, $container ) {
		if ( $container ) {
			$side = function ( $width, array $children ) {
				return array(
					'id'       => self::new_id_el(),
					'elType'   => 'container',
					'isInner'  => true,
					// Sin salto de línea: un contenedor en columna que «envuelve» (lo que el constructor pone en celular) mide mal
					// la altura de un listado con la foto a un lado y la sección siguiente se le encima (visto en Chrome).
					'settings' => array( 'content_width' => 'full', 'flex_direction' => 'column', 'flex_wrap' => 'nowrap', 'flex_wrap_mobile' => 'nowrap', 'width' => array( 'unit' => '%', 'size' => $width ), 'width_tablet' => array( 'unit' => '%', 'size' => $width ), 'width_mobile' => array( 'unit' => '%', 'size' => 100 ), 'padding' => self::box( 0, 0 ) ),
					'elements' => $children,
				);
			};
			return array(
				'id'       => self::new_id_el(),
				'elType'   => 'container',
				'isInner'  => true,
				'settings' => array( 'content_width' => 'full', 'flex_direction' => 'row', 'flex_direction_mobile' => 'column', 'flex_wrap' => 'nowrap', 'flex_wrap_mobile' => 'nowrap', 'flex_gap' => array( 'unit' => 'px', 'size' => 32, 'column' => '32', 'row' => '32', 'isLinked' => true ), 'padding' => self::box( 0, 0 ) ),
				'elements' => array( $side( 58, $left ), $side( 42, $right ) ),
			);
		}
		return array(
			'id'       => self::new_id_el(),
			'elType'   => 'section',
			'isInner'  => true,
			'settings' => array( 'structure' => '20' ),
			'elements' => array( self::column( 58, $left ), self::column( 42, $right ) ),
		);
	}

	private static function column( $size, array $children ) {
		return array( 'id' => self::new_id_el(), 'elType' => 'column', 'settings' => array( '_column_size' => (int) $size, '_inline_size' => 100 === (int) $size ? null : (int) $size ), 'elements' => $children );
	}

	private static function box( $vertical, $horizontal ) {
		return array( 'unit' => 'px', 'top' => (string) $vertical, 'right' => (string) $horizontal, 'bottom' => (string) $vertical, 'left' => (string) $horizontal, 'isLinked' => false );
	}

	/** Pone un color: por referencia al global del kit (`global`), fijo (`hex`) o nada (queda el de fábrica del widget). */
	/**
	 * Lo que el constructor le pone de fábrica a un título clásico: el color y el peso de letra «primarios» del kit.
	 * Sin color si el sitio apagó los colores por omisión (o el kit no lo tiene); igual con la letra.
	 *
	 * @return array{color:bool,weight:string}
	 */
	private static function kit_primary() {
		$kit = self::kit_settings();
		$out = array( 'color' => false, 'weight' => '' );
		if ( 'yes' !== (string) get_option( 'elementor_disable_color_schemes' ) ) {
			foreach ( (array) ( $kit['system_colors'] ?? array() ) as $row ) {
				// El primario de fábrica del constructor no es un color del sitio: no se conserva (se usan los del sitio).
				if ( is_array( $row ) && 'primary' === (string) ( $row['_id'] ?? '' ) && ! in_array( self::hex( (string) ( $row['color'] ?? '' ) ), array( '', self::FACTORY_COLORS['primary'] ), true ) ) {
					$out['color'] = true;
				}
			}
		}
		if ( 'yes' !== (string) get_option( 'elementor_disable_typography_schemes' ) ) {
			foreach ( (array) ( $kit['system_typography'] ?? array() ) as $row ) {
				$weight = is_array( $row ) && 'primary' === (string) ( $row['_id'] ?? '' ) ? (string) ( $row['typography_font_weight'] ?? '' ) : '';
				if ( preg_match( '/^(normal|bold|[1-9]00)$/', $weight ) ) {
					$out['weight'] = $weight;
				}
			}
		}
		return $out;
	}

	private static function paint( array $settings, $key, array $color ) {
		if ( '' !== (string) ( $color['global'] ?? '' ) ) {
			$settings['__globals__']         = isset( $settings['__globals__'] ) && is_array( $settings['__globals__'] ) ? $settings['__globals__'] : array();
			$settings['__globals__'][ $key ] = 'globals/colors?id=' . $color['global'];
		} elseif ( '' !== (string) ( $color['hex'] ?? '' ) ) {
			$settings[ $key ] = (string) $color['hex'];
		}
		return $settings;
	}

	private static function new_id_el() {
		return substr( function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 4 ) ) : md5( uniqid( '', true ) ), 0, 7 );
	}

	/* ------------------------------------------------------------------ */
	/* Colores y letras del sitio.                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Los colores y las letras de la sección, del sitio. Cada color es `global` (un papel del kit que el sitio definió:
	 * se usa por referencia), `hex` (un color que el sitio usa de verdad, donde el kit tiene el de fábrica) o vacío (el
	 * que trae el widget). Siempre se elige uno que se lea sobre el fondo.
	 *
	 * @param bool  $cards Las tarjetas tienen fondo blanco propio.
	 * @param array $tree  El documento donde va la sección: sus letras mandan sobre las del resto del sitio.
	 * @param string $bg   El color de fondo de la sección que la rodea, si lo dice (si no, el del kit).
	 * @return array{heading:array,title:array,title_card:array,accent:array,on_accent:string,heading_font:string,body_font:string}
	 */
	public static function palette( $cards = false, array $tree = array(), $bg = '' ) {
		$kit      = self::kit_settings();
		$roles    = array();
		foreach ( (array) ( $kit['system_colors'] ?? array() ) as $row ) {
			$hex = is_array( $row ) ? self::hex( (string) ( $row['color'] ?? '' ) ) : '';
			if ( '' !== $hex && isset( self::FACTORY_COLORS[ (string) ( $row['_id'] ?? '' ) ] ) ) {
				$roles[ (string) $row['_id'] ] = $hex;
			}
		}
		$look  = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::read() : array();
		$own   = array();
		// Propio del kit: lo que el lector del diseño del sitio reconoce como del sitio; sin él, lo que no es de fábrica.
		foreach ( $roles as $role => $hex ) {
			if ( $look ? isset( $look['kit_colors'][ $role ] ) : strtoupper( $hex ) !== self::FACTORY_COLORS[ $role ] ) {
				$own[ $role ] = $hex;
			}
		}
		$brand = $look ? array_filter( array_map( array( __CLASS__, 'hex' ), (array) Digitalisimo_AI_Site_Look::brand_colors( $look ) ) ) : array();
		$fonts = $look ? (array) Digitalisimo_AI_Site_Look::fonts( $look ) : array();
		$page  = self::hex( (string) ( $kit['body_background_color'] ?? '' ) );
		$page  = '' !== self::hex( $bg ) ? self::hex( $bg ) : ( '' !== $page ? $page : self::LIGHT );
		// $default: el papel que el widget usa de fábrica (dejarlo sin tocar es usar ése).
		$pick  = function ( array $order, $bg, $min, $default ) use ( $own, $brand, $roles ) {
			foreach ( $order as $role ) {
				if ( isset( $own[ $role ] ) && self::contrast( $own[ $role ], $bg ) >= $min ) {
					return array( 'global' => $role, 'hex' => '', 'value' => $own[ $role ] );
				}
			}
			foreach ( $order as $role ) {
				if ( isset( $brand[ $role ] ) && self::contrast( $brand[ $role ], $bg ) >= $min ) {
					return array( 'global' => '', 'hex' => $brand[ $role ], 'value' => $brand[ $role ] );
				}
			}
			// Sin color propio que se lea: el gris neutro del kit si se lee (por referencia), o el que mejor contraste.
			if ( isset( $roles['secondary'] ) && self::contrast( $roles['secondary'], $bg ) >= $min ) {
				return array( 'global' => 'secondary' === $default ? '' : 'secondary', 'hex' => '', 'value' => $roles['secondary'] );
			}
			$best = self::contrast( self::DARK, $bg ) >= self::contrast( self::LIGHT, $bg ) ? self::DARK : self::LIGHT;
			return array( 'global' => '', 'hex' => $best, 'value' => $best );
		};
		// El distintivo de las tarjetas: un color del sitio; sin colores propios, el gris neutro (nunca el verde de fábrica).
		$accent = array( 'global' => '', 'hex' => '#69727D', 'value' => '#69727D' );
		foreach ( array( $own, $brand ) as $n => $set ) {
			foreach ( array( 'accent', 'primary', 'secondary' ) as $role ) {
				if ( isset( $set[ $role ] ) ) {
					$accent = array( 'global' => 0 === $n ? $role : '', 'hex' => 0 === $n ? '' : $set[ $role ], 'value' => $set[ $role ] );
					break 2;
				}
			}
		}
		$kit_fonts = $look ? (array) ( $look['kit_fonts'] ?? array() ) : array();
		$here      = self::page_fonts( $tree );
		$fonts     = array( 'headings' => self::font( $here['headings'] ?? ( $fonts['headings'] ?? ( $here['body'] ?? '' ) ) ), 'body' => self::font( $here['body'] ?? ( $fonts['body'] ?? '' ) ) );
		return array(
			'heading'      => $pick( array( 'primary', 'secondary', 'text' ), $page, 3.0, 'primary' ),
			'title'        => $pick( array( 'secondary', 'text', 'primary' ), $page, 4.5, 'secondary' ),
			'title_card'   => $pick( array( 'secondary', 'text', 'primary' ), self::LIGHT, 4.5, 'secondary' ),
			'accent'       => $accent,
			'on_accent'    => self::contrast( self::LIGHT, $accent['value'] ) >= self::contrast( self::DARK, $accent['value'] ) ? self::LIGHT : self::DARK,
			// La letra: la global del kit si el sitio la definió; si no, la de esa página o la de las demás; si no, la del widget.
			'heading_font' => isset( $kit_fonts['primary'] ) ? '' : (string) ( $fonts['headings'] ?? '' ),
			'body_font'    => isset( $kit_fonts['text'] ) ? '' : (string) ( $fonts['body'] ?? '' ),
		);
	}

	/**
	 * Las letras que más usan los títulos y los textos de un documento, en elementos clásicos (`…typography_font_family`)
	 * y atómicos (`font-family` de sus estilos): así la sección sale con la letra de la página donde va aunque el kit
	 * traiga la de fábrica.
	 *
	 * @return array{headings?:string,body?:string}
	 */
	public static function page_fonts( array $tree ) {
		$count = array( 'headings' => array(), 'body' => array() );
		$walk  = function ( array $nodes, $depth ) use ( &$walk, &$count ) {
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) || $depth > 12 ) {
					continue;
				}
				$type  = (string) ( $node['widgetType'] ?? '' );
				$kind  = in_array( $type, array( 'heading', 'e-heading', 'animated-headline' ), true ) ? 'headings' : 'body';
				$found = array();
				foreach ( (array) ( $node['settings'] ?? array() ) as $key => $value ) {
					if ( is_string( $value ) && preg_match( '/typography_font_family$/', (string) $key ) ) {
						$found[] = array( 0 === strpos( (string) $key, 'title_' ) ? 'headings' : $kind, $value );
					}
				}
				foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
					foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
						$font = is_array( $variant ) ? ( $variant['props']['font-family'] ?? null ) : null;
						if ( is_array( $font ) && in_array( (string) ( $font['$$type'] ?? '' ), array( 'font-family', 'string' ), true ) && is_string( $font['value'] ?? null ) ) {
							$found[] = array( $kind, $font['value'] );
						}
					}
				}
				foreach ( $found as $row ) {
					$family = self::font( $row[1] );
					if ( '' !== $family ) {
						$count[ $row[0] ][ $family ] = ( $count[ $row[0] ][ $family ] ?? 0 ) + 1;
					}
				}
				if ( ! self::is_ours( $node ) && ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
					$walk( $node['elements'], $depth + 1 );
				}
			}
		};
		$walk( $tree, 0 );
		$out = array();
		foreach ( $count as $kind => $families ) {
			if ( $families ) {
				arsort( $families );
				$out[ $kind ] = (string) array_key_first( $families );
			}
		}
		return $out;
	}

	/** Un nombre de letra (letras, números, espacios y guiones), o '' si el valor no lo es. */
	private static function font( $value ) {
		$family = is_string( $value ) ? trim( $value, " \t\"'" ) : '';
		return '' !== $family && strlen( $family ) <= 60 && preg_match( '/^[\p{L}\p{N} _-]+$/u', $family ) ? $family : '';
	}

	private static function kit_settings() {
		$kit      = (int) get_option( 'elementor_active_kit', 0 );
		$settings = $kit > 0 ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		return is_array( $settings ) ? $settings : array();
	}

	/** #RRGGBB en mayúsculas, o '' si no es un color sólido. */
	public static function hex( $value ) {
		$value = strtoupper( trim( (string) $value ) );
		if ( preg_match( '/^#([0-9A-F])([0-9A-F])([0-9A-F])$/', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9A-F]{6}$/', $value ) ? $value : '';
	}

	/** Contraste WCAG entre dos colores (1 a 21). */
	public static function contrast( $a, $b ) {
		$lum = function ( $hex ) {
			$hex = self::hex( $hex );
			if ( '' === $hex ) {
				return 1.0;
			}
			$out = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
				$out += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
			}
			return $out;
		};
		$x = $lum( $a );
		$y = $lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/* ------------------------------------------------------------------ */
	/* El contenido: tipos, clasificaciones y lo que hay hoy.               */
	/* ------------------------------------------------------------------ */

	/** Los tipos de contenido públicos con listado (nombre => objeto), las entradas primero. */
	public static function types() {
		if ( ! function_exists( 'get_post_types' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
			$name = (string) ( is_object( $object ) ? ( $object->name ?? $name ) : $name );
			if ( ! is_object( $object ) || in_array( $name, self::NOT_LISTED, true ) || 0 === strpos( $name, 'elementor' ) || 0 === strpos( $name, 'e-' ) ) {
				continue;
			}
			if ( function_exists( 'is_post_type_viewable' ) && ! is_post_type_viewable( $object ) ) {
				continue;
			}
			$out[ $name ] = $object;
		}
		if ( isset( $out['post'] ) ) {
			$out = array( 'post' => $out['post'] ) + $out;
		}
		return $out;
	}

	private static function type( $wanted ) {
		$types  = self::types();
		$wanted = self::clean( $wanted, 60 );
		if ( '' === $wanted ) {
			$wanted = isset( $types['post'] ) ? 'post' : (string) array_key_first( $types );
		}
		if ( isset( $types[ $wanted ] ) ) {
			return $types[ $wanted ];
		}
		$names = array();
		$shown = array();
		foreach ( $types as $name => $object ) {
			$names[ $name ] = array_merge( array( $name, (string) ( $object->labels->name ?? '' ), (string) ( $object->labels->singular_name ?? '' ) ), self::type_words( $object ), 'post' === $name ? self::POST_ALIASES : array() );
			$shown[ $name ] = '«' . self::type_label( $object ) . '»';
		}
		$picked = self::pick( $wanted, $names, 'un tipo de contenido', $shown );
		return is_wp_error( $picked ) ? $picked : $types[ $picked ];
	}

	/** [plural, singular] de un tipo de contenido, en minúsculas. */
	private static function type_words( $object ) {
		$name = (string) ( $object->name ?? '' );
		if ( isset( self::TYPE_WORDS[ $name ] ) ) {
			return self::TYPE_WORDS[ $name ];
		}
		$many = (string) ( $object->labels->name ?? ( $object->label ?? $name ) );
		return array( self::lower( $many ), self::lower( (string) ( $object->labels->singular_name ?? $many ) ) );
	}

	private static function type_label( $object ) {
		return self::ucfirst( self::type_words( $object )[0] );
	}

	/** [plural, singular] de una clasificación, en minúsculas. */
	private static function tax_words( $object ) {
		$name = (string) ( $object->name ?? '' );
		if ( isset( self::TAX_WORDS[ $name ] ) ) {
			return self::TAX_WORDS[ $name ];
		}
		$many = (string) ( $object->labels->name ?? ( $object->label ?? $name ) );
		return array( self::lower( $many ), self::lower( (string) ( $object->labels->singular_name ?? $many ) ) );
	}

	private static function tax_label( $object ) {
		return self::ucfirst( self::tax_words( $object )[0] );
	}

	/** Las clasificaciones visibles de un tipo (nombre => objeto): categorías, etiquetas y las propias. */
	public static function taxonomies( $type ) {
		if ( ! function_exists( 'get_object_taxonomies' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_object_taxonomies( (string) $type, 'objects' ) as $name => $object ) {
			if ( is_object( $object ) && ! empty( $object->public ) && ( ! isset( $object->show_ui ) || $object->show_ui ) && 'post_format' !== (string) $name ) {
				$out[ (string) $name ] = $object;
			}
		}
		return $out;
	}

	private static function terms( array $args ) {
		if ( ! function_exists( 'get_terms' ) ) {
			return array();
		}
		$terms = get_terms( $args );
		return is_array( $terms ) ? array_values( array_filter( $terms, 'is_object' ) ) : array();
	}

	/**
	 * La categoría, etiqueta o clasificación que nombró la persona, entre las del tipo. Sin acentos ni mayúsculas; si no
	 * existe, el error dice las parecidas y las más usadas (no se elige otra por ella).
	 *
	 * @return object|WP_Error El término.
	 */
	private static function term( $wanted, $type, $taxonomy = '' ) {
		$taxes = self::taxonomies( $type );
		if ( ! $taxes ) {
			return self::error( 'no_taxonomy', 'Ese tipo de contenido no tiene categorías ni etiquetas: la sección sólo puede mostrar lo de todo el sitio (sin term).' );
		}
		if ( '' !== $taxonomy ) {
			$names = array();
			foreach ( $taxes as $name => $object ) {
				$names[ $name ] = array_merge( array( $name, (string) ( $object->labels->name ?? '' ), (string) ( $object->labels->singular_name ?? '' ) ), self::tax_words( $object ) );
			}
			$one = isset( $taxes[ $taxonomy ] ) ? $taxonomy : self::pick( $taxonomy, $names, 'una clasificación' );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$taxes = array( $one => $taxes[ $one ] );
		}
		$key   = self::norm( $wanted );
		$slug  = function_exists( 'sanitize_title' ) ? (string) sanitize_title( $wanted ) : '';
		$found = array();
		foreach ( array_keys( $taxes ) as $tax ) {
			$lists = array(
				self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'name' => $wanted, 'number' => 10 ) ),
				self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'search' => $wanted, 'number' => 20 ) ),
			);
			if ( '' !== $slug ) {
				$lists[] = self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'slug' => $slug, 'number' => 5 ) );
			}
			foreach ( $lists as $list ) {
				foreach ( $list as $term ) {
					$found[ (int) $term->term_taxonomy_id ] = $term;
				}
			}
		}
		$exact = array();
		$like  = array();
		foreach ( $found as $id => $term ) {
			$name = self::norm( (string) $term->name );
			if ( $name === $key || ( '' !== $slug && (string) ( $term->slug ?? '' ) === $slug ) ) {
				$exact[ $id ] = $term;
			} elseif ( '' !== $key && false !== strpos( $name, $key ) ) {
				$like[ $id ] = $term;
			}
		}
		$hits = $exact ? $exact : $like;
		$show = function ( $term ) use ( $taxes ) {
			$tax = $taxes[ (string) $term->taxonomy ] ?? null;
			return '«' . self::clip( (string) $term->name, 60 ) . '»' . ( $tax ? ' (' . self::tax_words( $tax )[1] . ', ' . (int) $term->count . ')' : '' );
		};
		if ( 1 === count( $hits ) ) {
			return reset( $hits );
		}
		if ( count( $hits ) > 1 ) {
			// Dos con el mismo nombre (una dentro de otra categoría, o categoría y etiqueta): cada una con dónde está y con
			// su nombre interno, que sí es único y se acepta en term.
			$full = function ( $term ) use ( $show ) {
				$parent = ! empty( $term->parent ) && function_exists( 'get_term' ) ? get_term( (int) $term->parent, (string) $term->taxonomy ) : null;
				return $show( $term ) . ( is_object( $parent ) ? ', dentro de «' . self::clip( (string) $parent->name, 40 ) . '»' : '' ) . ' [term: ' . (string) ( $term->slug ?? '' ) . ']';
			};
			return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' que coinciden con «' . self::clip( $wanted ) . '»: ' . self::join( array_map( $full, array_slice( array_values( $hits ), 0, 8 ) ) ) . '. Hace falta saber cuál es: pregunta y repite con el term entre corchetes de la elegida (y taxonomy si son de clasificaciones distintas).' );
		}
		// No existe: las parecidas (entre las más usadas, sin recorrer todas) y las más usadas con algo publicado.
		$pool = array();
		foreach ( array_keys( $taxes ) as $tax ) {
			$pool = array_merge( $pool, self::terms( array( 'taxonomy' => $tax, 'orderby' => 'count', 'order' => 'DESC', 'number' => 200, 'hide_empty' => true ) ) );
		}
		$near = self::similar( $wanted, $pool );
		usort(
			$pool,
			function ( $a, $b ) {
				return (int) $b->count - (int) $a->count;
			}
		);
		$text = 'No encontré una categoría ni una etiqueta que se llame «' . self::clip( $wanted ) . '»: no armé nada.';
		if ( $near ) {
			$text .= ' Parecidas: ' . self::join( array_map( $show, $near ), ' o ' ) . '.';
		}
		if ( $pool ) {
			$text .= ' Las más usadas: ' . self::join( array_map( $show, array_slice( $pool, 0, 8 ) ) ) . '.';
		}
		return self::error( 'no_term', $text . ' Pregunta cuál es; no elijas otra por la persona.', 404 );
	}

	/** Los términos cuyo nombre se parece a lo escrito (una letra de más o de menos, o una parte), del más parecido al menos. */
	private static function similar( $wanted, array $terms, $max = 5 ) {
		$key    = substr( self::norm( $wanted ), 0, 80 );
		$scored = array();
		foreach ( $terms as $term ) {
			$name = substr( self::norm( (string) $term->name ), 0, 80 );
			if ( '' === $name || '' === $key ) {
				continue;
			}
			$score = 1 - levenshtein( $key, $name ) / max( strlen( $key ), strlen( $name ) );
			if ( false !== strpos( $name, $key ) || false !== strpos( $key, $name ) ) {
				$score = max( $score, 0.8 );
			}
			if ( $score >= 0.55 ) {
				$scored[] = array( $score, $term );
			}
		}
		usort(
			$scored,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		return array_map(
			function ( $row ) {
				return $row[1];
			},
			array_slice( $scored, 0, $max )
		);
	}

	/** La clasificación del distintivo de cada tarjeta: la del término pedido o la primera jerárquica del tipo. */
	private static function badge_taxonomy( $type, $term ) {
		$taxes = self::taxonomies( $type );
		if ( isset( $taxes['category'] ) ) {
			return 'category';
		}
		foreach ( $taxes as $name => $object ) {
			if ( ! empty( $object->hierarchical ) ) {
				return (string) $name;
			}
		}
		return $term ? (string) $term->taxonomy : '';
	}

	/**
	 * Los identificadores de lo que saldría hoy (como mucho $count): una consulta con LIMIT, sin contar ni cargar el resto.
	 * Con los filtros del sitio (un plugin de idiomas deja sólo las del idioma, como en el listado) y sin $skip.
	 *
	 * @param int[] $skip Lo que ya muestran los listados de arriba (con no_repeat).
	 */
	private static function sample( $type, $term, $count, $order, array $skip = array(), $offset = 0 ) {
		$args = array(
			'post_type'              => (string) $type,
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, min( 100, (int) $count ) ),
			'orderby'                => self::ORDERS[ $order ][1] ?? 'date',
			'order'                  => strtoupper( self::ORDERS[ $order ][2] ?? 'desc' ),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $offset > 0 ) {
			$args['offset'] = (int) $offset;
		}
		if ( $skip ) {
			$args['post__not_in'] = array_values( array_map( 'intval', $skip ) );
		}
		if ( $term ) {
			$args['tax_query'][] = array( 'taxonomy' => (string) $term->taxonomy, 'field' => 'term_taxonomy_id', 'terms' => array( (int) $term->term_taxonomy_id ) );
		}
		$hide = self::hidden_terms( (string) $type );
		if ( $hide ) {
			$args['tax_query'][] = array( 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => $hide, 'operator' => 'NOT IN' );
		}
		$ids = get_posts( $args );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Lo que un tipo de contenido esconde de sus listados, como términos (term_taxonomy_id). La tienda marca así los
	 * productos ocultos del catálogo y, si está puesta para no enseñar lo agotado, los agotados: un listado de productos
	 * tampoco debe enseñarlos.
	 *
	 * @return int[]
	 */
	private static function hidden_terms( $type ) {
		if ( 'product' !== (string) $type || ! function_exists( 'get_taxonomy' ) || ! get_taxonomy( 'product_visibility' ) ) {
			return array();
		}
		$slugs = array( 'exclude-from-catalog' );
		if ( 'yes' === (string) get_option( 'woocommerce_hide_out_of_stock_items', 'no' ) ) {
			$slugs[] = 'outofstock';
		}
		$out = array();
		foreach ( $slugs as $slug ) {
			foreach ( self::terms( array( 'taxonomy' => 'product_visibility', 'slug' => $slug, 'hide_empty' => false ) ) as $term ) {
				if ( $slug === (string) ( $term->slug ?? '' ) ) {
					$out[] = (int) $term->term_taxonomy_id;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Lo que ya muestran los listados que quedan arriba de la sección (los de Elements, en el orden de la página): con
	 * «no repetir», el listado nuevo deja fuera justo eso. Se calcula con las mismas consultas acotadas (hasta 12
	 * listados de hasta 50), para no aprobar una sección que saldría vacía.
	 *
	 * @param array $above Los listados que quedan antes de la sección, en orden.
	 * @return int[]
	 */
	private static function shown_above( array $above ) {
		$shown = array();
		$done  = 0;
		foreach ( $above as $listing ) {
			if ( ++$done > 12 ) {
				break;
			}
			$s     = self::listing_settings( $listing );
			$term  = $s['term'] > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $s['term'] ) : null;
			$order = 'recent';
			foreach ( self::ORDERS as $key => $row ) {
				$order = $row[0] === $s['orderby'] ? $key : $order;
			}
			$found = self::sample( $s['type'], is_object( $term ) ? $term : null, min( 50, max( 1, $s['count'] ) ), $order, $s['avoid'] ? $shown : array(), $s['offset'] );
			$shown = array_values( array_unique( array_merge( $shown, $found ) ) );
		}
		return $shown;
	}

	/**
	 * Lo que decide qué muestra un listado, con los valores de fábrica del widget donde falta el ajuste (el editor, al
	 * guardar, quita los ajustes que valen lo de fábrica: `_skin` classic, entradas, por fecha, 6 por página, foto arriba).
	 */
	private static function listing_settings( array $listing ) {
		$s    = (array) ( $listing['settings'] ?? array() );
		$skin = (string) ( $s['_skin'] ?? '' );
		$skin = '' !== $skin ? $skin : 'classic';
		$terms = in_array( 'terms', (array) ( $s['posts_include'] ?? array() ), true ) ? array_values( array_filter( array_map( 'intval', (array) ( $s['posts_include_term_ids'] ?? array() ) ) ) ) : array();
		return array(
			'skin'    => $skin,
			'type'    => '' !== (string) ( $s['posts_post_type'] ?? '' ) ? (string) $s['posts_post_type'] : 'post',
			'terms'   => $terms,
			'term'    => (int) ( $terms[0] ?? 0 ),
			'count'   => isset( $s[ $skin . '_posts_per_page' ] ) && '' !== $s[ $skin . '_posts_per_page' ] ? (int) $s[ $skin . '_posts_per_page' ] : 6,
			'offset'  => (int) ( $s['posts_offset'] ?? 0 ),
			'avoid'   => 'yes' === (string) ( $s['posts_avoid_duplicates'] ?? '' ),
			'orderby' => '' !== (string) ( $s['posts_orderby'] ?? '' ) ? (string) $s['posts_orderby'] : 'post_date',
			'order'   => '' !== (string) ( $s['posts_order'] ?? '' ) ? strtolower( (string) $s['posts_order'] ) : 'desc',
			'thumb'   => '' !== (string) ( $s[ $skin . '_thumbnail' ] ?? '' ) ? (string) $s[ $skin . '_thumbnail' ] : 'top',
			'exclude' => array( array_values( (array) ( $s['posts_exclude'] ?? array() ) ), array_values( array_map( 'intval', (array) ( $s['posts_exclude_ids'] ?? array() ) ) ), array_values( array_map( 'intval', (array) ( $s['posts_exclude_term_ids'] ?? array() ) ) ) ),
			// Lo demás que decide qué sale: de qué fechas, de qué autores, publicaciones elegidas a mano y si pagina.
			'more'    => self::flat(
				array(
					'date'    => 'anytime' === (string) ( is_string( $s['posts_select_date'] ?? null ) ? $s['posts_select_date'] : '' ) ? '' : ( $s['posts_select_date'] ?? '' ),
					'before'  => $s['posts_date_before'] ?? '',
					'after'   => $s['posts_date_after'] ?? '',
					'authors' => in_array( 'authors', (array) ( $s['posts_include'] ?? array() ), true ) ? ( $s['posts_include_authors'] ?? '' ) : '',
					'not_by'  => in_array( 'authors', (array) ( $s['posts_exclude'] ?? array() ), true ) ? ( $s['posts_exclude_authors'] ?? '' ) : '',
					'ids'     => $s['posts_posts_ids'] ?? '',
					'pages'   => $s['pagination_type'] ?? '',
				)
			),
		);
	}

	private static function empty_error( $type, $term ) {
		$many = self::type_words( $type )[0];
		if ( ! $term ) {
			return self::error( 'empty', 'Todavía no hay ' . $many . ' que mostrar en el sitio (nada publicado): no armé una sección vacía. Cuando haya, se puede poner.', 404 );
		}
		$pool = self::terms( array( 'taxonomy' => (string) $term->taxonomy, 'orderby' => 'count', 'order' => 'DESC', 'number' => 8, 'hide_empty' => true ) );
		$text = '«' . self::clip( (string) $term->name, 60 ) . '» existe pero no tiene ' . $many . ' que mostrar (nada publicado ahí): no armé una sección vacía.';
		if ( $pool ) {
			$text .= ' Con publicaciones hay: ' . self::join(
				array_map(
					function ( $t ) {
						return '«' . self::clip( (string) $t->name, 60 ) . '» (' . (int) $t->count . ')';
					},
					$pool
				)
			) . '.';
		}
		return self::error( 'empty', $text . ' Pregunta cuál quiere; no elijas otra por la persona.', 404 );
	}

	/* ------------------------------------------------------------------ */
	/* El documento.                                                        */
	/* ------------------------------------------------------------------ */

	private static function builder() {
		return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) && is_object( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
	}

	/** ¿Está el listado de DIGITALÍSIMO Elements en este sitio? */
	public static function widget_ready() {
		$builder = self::builder();
		return $builder && isset( $builder->widgets_manager ) && is_object( $builder->widgets_manager ) && (bool) $builder->widgets_manager->get_widget_types( self::WIDGET );
	}

	/**
	 * Lo mismo, sin obligar al constructor a registrar todos sus widgets (para las instrucciones, que se arman en cada
	 * mensaje del chat): basta con que Elements haya cargado su módulo de listados.
	 */
	private static function available() {
		return class_exists( 'Digitalisimo\\Elements\\Loop\\Module', false ) || self::widget_ready();
	}

	/** ¿El sitio usa contenedores? (si no, la sección se arma con secciones y columnas). */
	private static function containers() {
		$builder = self::builder();
		return ! $builder || ! isset( $builder->experiments ) || ! is_object( $builder->experiments ) || (bool) $builder->experiments->is_feature_active( 'container' );
	}

	/**
	 * El ancho, en px, que tiene el contenido de esa página: el del kit del sitio (1140 de fábrica) o, con un tema de
	 * bloques y su plantilla de página (no la de ancho completo del constructor), el ancho de contenido del tema, que
	 * es más angosto (645 px en los temas de WordPress). Con un tema clásico no hay un dato fiable: el del kit.
	 */
	private static function content_width( $post ) {
		$kit = self::kit_settings();
		$box = (int) ( is_array( $kit['container_width'] ?? null ) ? ( $kit['container_width']['size'] ?? 0 ) : 0 );
		$box = $box >= 300 ? $box : 1140;
		if ( 'elementor_library' === (string) ( $post->post_type ?? '' ) || in_array( (string) get_post_meta( (int) $post->ID, '_wp_page_template', true ), array( 'elementor_header_footer', 'elementor_canvas' ), true ) ) {
			return $box;
		}
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'wp_get_global_settings' ) ) {
			$size = wp_get_global_settings( array( 'layout', 'contentSize' ) );
			if ( is_string( $size ) && preg_match( '/^\s*(\d+)(?:\.\d+)?px\s*$/', $size, $m ) && (int) $m[1] >= 300 ) {
				return min( $box, (int) $m[1] );
			}
		}
		return $box;
	}

	/** La página (por número, por título o «portada») si esta persona puede cambiarla con el constructor. */
	private static function document( array $input ) {
		$id = isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		if ( $id <= 0 && '' !== self::clean( $input['page'] ?? '' ) ) {
			$id = self::page_by_title( self::clean( $input['page'] ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || in_array( (string) ( $post->post_type ?? '' ), array( 'revision', 'attachment', 'nav_menu_item' ), true ) ) {
			return self::error( 'missing_post', 0 === $id ? 'Falta la página: post_id, o page con su título (o «portada»).' : 'No encontré esa página.', 0 === $id ? 400 : 404 );
		}
		if ( 'trash' === ( $post->post_status ?? '' ) ) {
			return self::error( 'trashed', 'Esa página está en la papelera.', 422 );
		}
		// Sin el título: quien no puede editarla no tiene por qué saber cómo se llama (un borrador o una privada de otra persona).
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede editar esa página.' );
		}
		if ( class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_edit' ) ) && ! \Elementor\User::is_current_user_can_edit( (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor en ' . self::where( $post ) . '.' );
		}
		if ( 'builder' !== (string) get_post_meta( (int) $post->ID, '_elementor_edit_mode', true ) ) {
			return self::error( 'not_builder', self::ucfirst( self::where( $post ) ) . ' no está hecha con el constructor de páginas: esta sección sólo se pone en páginas del constructor. Se puede crear una página nueva con él y ponerla ahí.' );
		}
		return $post;
	}

	private static function page_by_title( $title ) {
		if ( in_array( self::norm( $title ), self::FRONT_ALIASES, true ) && 'page' === (string) get_option( 'show_on_front', '' ) && (int) get_option( 'page_on_front', 0 ) > 0 ) {
			return (int) get_option( 'page_on_front', 0 );
		}
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 's' => $title, 'posts_per_page' => 20, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$names = array();
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			// Sólo las que esta persona puede editar: las demás no se nombran ni en un error.
			if ( current_user_can( 'edit_post', (int) $page->ID ) ) {
				$names[ (int) $page->ID ] = (string) ( $page->post_title ?? '' );
			}
		}
		return self::pick( $title, $names, 'una página' );
	}

	/** La huella de un documento entero, tal como se leyó: si al aplicar ya es otra, alguien lo cambió en medio. */
	private static function print_of( array $tree ) {
		return md5( (string) wp_json_encode( array_values( $tree ) ) );
	}

	/**
	 * Un cambio a la vez por página, también por el MCP y entre conversaciones: el constructor lee el documento entero y
	 * lo guarda entero. Es el mismo candado de classic-content y page-widgets, que escriben ese mismo documento: con uno
	 * propio, dos de ellas a la vez se pisaban. Devuelve la clave del candado ('' si no hay con qué tomarlo) o el error de «ocupada».
	 */
	private static function hold( $post ) {
		if ( ! class_exists( 'Digitalisimo_AI_Assistant_Guard' ) || ! isset( $GLOBALS['wpdb'] ) ) {
			return '';
		}
		$key = Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . (int) $post->ID, 60 );
		Digitalisimo_AI_Change_Tool::reread_post( $post->ID );
		return false === $key ? self::error( 'busy', 'Hay otro cambio en curso sobre ' . self::where( $post ) . ': no cambié nada. Vuelve a intentarlo en un momento.', 423 ) : (string) $key;
	}

	/** Quita la copia para deshacer sólo si, leída otra vez de la base, la página está como antes: un error no dice que no se escribió. */
	private static function drop_untouched( $id, array $before, $post ) {
		Digitalisimo_AI_Change_Tool::reread_post( $post->ID );
		$now = self::load( (int) $post->ID );
		if ( ! is_wp_error( $now ) && self::print_of( $now['tree'] ) === self::print_of( $before ) ) {
			self::drop( $id );
		}
	}

	private static function release( $key ) {
		if ( is_string( $key ) && '' !== $key && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
			Digitalisimo_AI_Assistant_Guard::unlock( $key );
		}
	}

	/**
	 * El documento, vuelto a leer justo antes de escribir, si sigue siendo el que vio el plan (`read`); si alguien lo
	 * guardó en medio (otra conversación, el editor), el error: no se escribe encima.
	 */
	private static function fresh( array $plan ) {
		$loaded = self::load( (int) $plan['post']->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		if ( isset( $plan['read'] ) && ! hash_equals( (string) $plan['read'], self::print_of( $loaded['tree'] ) ) ) {
			return self::error( 'moved', 'Alguien guardó ' . self::where( $plan['post'] ) . ' mientras se preparaba este cambio: no escribí nada para no pisarlo. Vuelve a proponerlo con lo que tiene ahora.', 422 );
		}
		return $loaded;
	}

	/** El documento que editan las herramientas del constructor: el autoguardado de la persona si es más nuevo. */
	private static function load( $post_id ) {
		if ( self::hidden_pending( $post_id ) ) {
			return self::error( 'pending', 'Tus cambios confirmados en esa página siguen sin publicar y el constructor ya no los muestra (después cambió su título, su contraseña u otra cosa). Para no perderlos no cambié nada: publícalos primero (elementor/publish-document).', 422 );
		}
		$builder = self::builder();
		$doc     = $builder && isset( $builder->documents ) && is_object( $builder->documents ) ? $builder->documents->get_doc_or_auto_save( (int) $post_id, (int) get_current_user_id() ) : null;
		if ( ! is_object( $doc ) ) {
			return self::error( 'not_builder', 'El constructor no pudo abrir esa página.', 422 );
		}
		$tree = $doc->get_elements_data();
		return array( 'doc' => $doc, 'tree' => is_array( $tree ) ? array_values( $tree ) : array() );
	}

	/** Guarda como las herramientas del constructor: en una página publicada, en el autoguardado (sin publicar). */
	private static function save( $doc, array $tree ) {
		$class = '\Elementor\Core\Utils\Document\Document_Mutator';
		if ( ! class_exists( $class ) || ! is_callable( array( $class, 'instance' ) ) ) {
			return new WP_Error( self::ERR . 'needs_elements', 'Esta versión del constructor no puede guardar la sección sin publicarla. No cambié nada.', array( 'status' => 422, 'digitalisimo_setting' => true ) );
		}
		$post = is_object( $doc ) && method_exists( $doc, 'get_post' ) ? $doc->get_post() : null;
		$main = $post ? (int) ( 'revision' === (string) ( $post->post_type ?? '' ) ? $post->post_parent : $post->ID ) : ( is_object( $doc ) && method_exists( $doc, 'get_main_id' ) ? (int) $doc->get_main_id() : 0 );
		$was  = self::before_draft( $main );
		// Lo que este cambio no toca queda byte por byte, también si quien guarda no tiene permiso de HTML libre.
		$had   = $doc->get_elements_data();
		$had   = is_array( $had ) ? array_values( $had ) : array();
		self::$fell = '';
		try {
			$saved = self::keeping( array_values( $tree ), array( $had ), function () use ( $class, $doc, $tree ) { return call_user_func( array( $class, 'instance' ) )->save_as_draft( $doc, array_values( $tree ), true ); }, $main );
		} catch ( \Throwable $e ) {
			// Otro complemento falló en los avisos del guardado: puede ser antes de escribir o cuando ya quedó. Se lee de la base.
			$saved = self::after_crash( $main, $had, array_values( $tree ), self::clip( $e->getMessage(), 160 ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		if ( is_wp_error( $saved ) || ! is_object( $saved ) ) {
			return new WP_Error( self::ERR . 'save_failed', 'El constructor no pudo guardar la página' . ( is_wp_error( $saved ) ? ' (' . $saved->get_error_message() . ')' : '' ) . '. No pude confirmar si cambió algo: revísala antes de repetir.', array( 'status' => 500 ) );
		}
		self::after_draft( $main, $was );
		return $saved;
	}

	/** @var string Lo que falló después de que el cambio ya había quedado guardado; '' si nada. */
	private static $fell = '';

	/** Qué quedó después de un guardado que reventó: el documento, si el cambio sí está, o el error que dice cómo quedó. */
	private static function after_crash( $post_id, array $before, array $after, $why ) {
		$builder = self::builder();
		Digitalisimo_AI_Change_Tool::reread_post( $post_id );
		$doc = $builder && isset( $builder->documents ) && is_object( $builder->documents ) ? $builder->documents->get_doc_or_auto_save( (int) $post_id, (int) get_current_user_id() ) : null;
		if ( is_object( $doc ) && method_exists( $doc, 'set_is_saving' ) ) {
			$doc->set_is_saving( false );
		}
		$now = is_object( $doc ) ? $doc->get_elements_data() : null;
		$now = is_array( $now ) ? array_values( $now ) : null;
		$ids = function ( array $tree ) use ( &$ids ) {
			$out = array();
			foreach ( array_filter( $tree, 'is_array' ) as $el ) {
				$out[] = array( (string) ( $el['id'] ?? '' ), $ids( (array) ( $el['elements'] ?? array() ) ) );
			}
			return $out;
		};
		// Por lo que dice, no por cómo está escrito; y si el constructor acomodó algo, por qué secciones tiene.
		if ( null !== $now && self::data_print( $now ) === self::data_print( $before ) ) {
			return self::error( 'save_failed', 'Otro complemento falló al guardar (' . $why . ') y no quedó nada: la página está como estaba.', 422 );
		}
		if ( null !== $now && ( self::data_print( $now ) === self::data_print( $after ) || ( $ids( $now ) === $ids( $after ) && $ids( $now ) !== $ids( $before ) ) ) ) {
			self::$fell = ' El cambio sí quedó guardado, pero después falló otra cosa del sitio (' . $why . '): dilo, y que revise la página en la vista previa.';
			return $doc;
		}
		return new WP_Error( self::ERR . 'save_failed', 'Otro complemento falló al guardar (' . $why . ') y no pude confirmar cómo quedó la página: revísala antes de repetir. La copia para deshacer sigue guardada.', array( 'status' => 500 ) );
	}

	/**
	 * Los enlaces para verla y editarla. La vista previa es la de WordPress con su nonce: sin él, WordPress y el
	 * constructor enseñan la versión publicada (el enlace sin nonce que dan las herramientas del constructor no muestra
	 * lo pendiente de una página publicada; comprobado en Playground). El nonce es de la sesión del navegador de la
	 * persona, así que sólo se da cuando la hay (el chat); por el MCP con contraseña de aplicación no serviría, y ahí la
	 * vista previa es `create-preview-link`.
	 */
	private static function links( $saved, $post_id, $live ) {
		$out     = array();
		$session = ! function_exists( 'wp_get_session_token' ) || '' !== (string) wp_get_session_token();
		if ( is_object( $saved ) && method_exists( $saved, 'get_edit_url' ) ) {
			$out['edit_url'] = (string) $saved->get_edit_url();
		}
		if ( $session && is_object( $saved ) && method_exists( $saved, 'get_wp_preview_url' ) ) {
			$out['preview_url']  = (string) $saved->get_wp_preview_url();
			$out['vista_previa'] = 'Dale a la persona el enlace de preview_url para que lo vea' . ( $live ? ' antes de publicar' : '' ) . ': abre con su sesión de WordPress.';
		} else {
			$out['vista_previa'] = 'Para que la persona lo vea' . ( $live ? ' antes de publicar' : '' ) . ', crea un enlace con create-preview-link (post_id ' . (int) $post_id . ').';
		}
		return $out;
	}

	/** Dónde va: `replace` (una sección de esta herramienta), `after` (tras la sección con ese texto) o el principio o el final. */
	private static function place( array $tree, array $input ) {
		$replace = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $input['replace'] ?? '' ) );
		if ( '' !== $replace ) {
			$at = Digitalisimo_AI_Fixed_Cards::locate( $tree, $replace );
			if ( null === $at || ! self::is_ours( $at['node'] ) ) {
				return self::error( 'not_ours', 'Esa no es una sección que haya puesto esta herramienta en la página (action options con post_id las lista).', 404 );
			}
			if ( 1 !== Digitalisimo_AI_Fixed_Cards::count_id( $tree, $replace ) ) {
				return self::error( 'same_id', self::SAME_ID, 422 );
			}
			return array( 'index' => 0, 'words' => '', 'replace' => $replace, 'previous' => $at['node'] );
		}
		$after = self::clean( $input['after'] ?? '' );
		if ( '' !== $after ) {
			$key  = self::norm( $after );
			$hits = array();
			foreach ( $tree as $i => $el ) {
				if ( is_array( $el ) && '' !== $key && false !== strpos( self::norm( implode( ' ', self::texts( $el ) ) ), $key ) ) {
					$hits[] = $i;
				}
			}
			if ( 1 !== count( $hits ) ) {
				$have = array_values( array_filter( array_map( array( __CLASS__, 'first_text' ), array_slice( array_filter( $tree, 'is_array' ), 0, 12 ) ), 'strlen' ) );
				$list = $have ? ' Las secciones de la página empiezan con: ' . self::join( array_map( array( __CLASS__, 'quoted' ), $have ) ) . '.' : '';
				return self::error( $hits ? 'ambiguous' : 'no_place', ( $hits ? 'Hay ' . self::count_words( count( $hits ) ) . ' secciones con el texto «' . self::clip( $after ) . '».' : 'No encontré una sección con el texto «' . self::clip( $after ) . '».' ) . $list . ' Hace falta saber tras cuál va (o position start o end).', $hits ? 400 : 404 );
			}
			return array( 'index' => $hits[0] + 1, 'words' => 'después de ' . self::quoted( self::first_text( $tree[ $hits[0] ] ) ), 'replace' => '', 'previous' => null );
		}
		if ( 'start' === (string) ( $input['position'] ?? 'end' ) ) { // Ya comprobada (checked()): start o end.
			return array( 'index' => 0, 'words' => $tree ? 'al principio' : '', 'replace' => '', 'previous' => null );
		}
		return array( 'index' => count( $tree ), 'words' => $tree ? 'al final' : '', 'replace' => '', 'previous' => null );
	}

	/** ¿Una sección que puso esta herramienta? (su clase y un listado dentro). */
	private static function is_ours( $el ) {
		if ( ! is_array( $el ) ) {
			return false;
		}
		$classes = (string) ( $el['settings']['css_classes'] ?? '' );
		return (bool) preg_match( '/(^|\s)' . preg_quote( self::CSS_CLASS, '/' ) . '(\s|$)/', $classes ) && (bool) self::listings( $el );
	}

	/** Las secciones de esta herramienta que hay en un elemento (él mismo o dentro). */
	private static function ours( array $el ) {
		if ( self::is_ours( $el ) ) {
			return array( $el );
		}
		$out = array();
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			$out = is_array( $child ) ? array_merge( $out, self::ours( $child ) ) : $out;
		}
		return $out;
	}

	/** Los listados que quedan antes de un elemento, en el orden de la página. */
	private static function listings_before( array $tree, $id, &$found = false ) {
		$out = array();
		foreach ( $tree as $node ) {
			if ( $found || ! is_array( $node ) ) {
				continue;
			}
			if ( (string) ( $node['id'] ?? '' ) === (string) $id ) {
				$found = true;
			} elseif ( self::WIDGET === (string) ( $node['widgetType'] ?? '' ) ) {
				$out[] = $node;
			} else {
				$out = array_merge( $out, self::listings_before( (array) ( $node['elements'] ?? array() ), $id, $found ) );
			}
		}
		return $out;
	}

	/** Los listados que hay dentro de un elemento. */
	private static function listings( array $el ) {
		$out = array();
		if ( self::WIDGET === (string) ( $el['widgetType'] ?? '' ) ) {
			$out[] = $el;
		}
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) ) {
				$out = array_merge( $out, self::listings( $child ) );
			}
		}
		return $out;
	}

	/** Lo que muestra una sección de esta herramienta, leído de sus listados (para options). */
	private static function describe( array $el ) {
		$count = 0;
		$type  = 'post';
		$term  = '';
		foreach ( self::listings( $el ) as $listing ) {
			$l      = self::listing_settings( $listing );
			$count += $l['count'];
			$type   = $l['type'];
			$found  = $l['term'] > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $l['term'] ) : null;
			$term   = is_object( $found ) ? (string) $found->name : $term;
		}
		$layout = preg_match( '/' . preg_quote( self::CSS_CLASS, '/' ) . '--([a-z]+)/', (string) ( $el['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '';
		return array_filter( array( 'section_id' => (string) ( $el['id'] ?? '' ), 'titulo' => self::first_text( $el ), 'type' => $type, 'term' => self::clip( $term, 60 ), 'count' => $count, 'layout' => $layout ), 'strlen' );
	}

	/** Los textos visibles de un elemento y de lo que lleva dentro (clásicos y atómicos), en orden. */
	public static function texts( array $el, $max = 40 ) {
		$out = array();
		foreach ( (array) ( $el['settings'] ?? array() ) as $key => $value ) {
			if ( ! in_array( (string) $key, self::TEXT_KEYS, true ) ) {
				continue;
			}
			$depth = 0;
			while ( is_array( $value ) && $depth++ < 4 ) {
				$value = $value['value'] ?? ( $value['content'] ?? null );
			}
			$text = is_string( $value ) ? trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
			if ( '' !== $text ) {
				$out[] = $text;
			}
		}
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) && count( $out ) < $max ) {
				$out = array_merge( $out, self::texts( $child, $max - count( $out ) ) );
			}
		}
		return array_slice( $out, 0, $max );
	}

	/** El primer texto de una sección (su título), para nombrarla. */
	public static function first_text( $el ) {
		$texts = is_array( $el ) ? self::texts( $el, 1 ) : array();
		return $texts ? self::clip( $texts[0], 60 ) : '';
	}

	/**
	 * La huella de una sección: su forma (qué elementos lleva dentro) y lo que decide qué muestra cada listado (tipo,
	 * categoría, cuántas, orden, exclusiones, fechas, autores y paginación) y el título. No cambia si el editor sólo vuelve a guardar la página (aunque
	 * quite los ajustes que valen lo de fábrica); cambia si alguien le movió algo de eso.
	 */
	private static function hash( array $el ) {
		$shape = function ( array $node ) use ( &$shape ) {
			$s   = (array) ( $node['settings'] ?? array() );
			$own = array();
			if ( self::WIDGET === (string) ( $node['widgetType'] ?? '' ) ) {
				$l   = self::listing_settings( $node );
				$own = array( $l['skin'], $l['type'], $l['terms'], $l['count'], $l['offset'], $l['avoid'], $l['orderby'], $l['order'], $l['thumb'], $l['exclude'], $l['more'] );
			} elseif ( 'heading' === (string) ( $node['widgetType'] ?? '' ) ) {
				$own = array( is_string( $s['title'] ?? null ) ? $s['title'] : '' );
			}
			$kids = array();
			foreach ( (array) ( $node['elements'] ?? array() ) as $child ) {
				if ( is_array( $child ) ) {
					$kids[] = $shape( $child );
				}
			}
			return array( (string) ( $node['elType'] ?? '' ), (string) ( $node['widgetType'] ?? '' ), $own, $kids );
		};
		return md5( (string) wp_json_encode( $shape( $el ) ) );
	}

	private static function where( $post ) {
		$title = '«' . self::clip( trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) ) . '»';
		if ( 'elementor_library' === ( $post->post_type ?? '' ) ) {
			$kind  = (string) get_post_meta( (int) $post->ID, '_elementor_template_type', true );
			$words = array( 'header' => 'la cabecera', 'footer' => 'el pie de página', 'popup' => 'la ventana emergente', 'archive' => 'la plantilla de archivo', 'single-post' => 'la plantilla de las entradas', 'section' => 'la sección guardada' );
			return ( $words[ $kind ] ?? 'la plantilla' ) . ' ' . $title;
		}
		$words = array( 'page' => 'la página', 'post' => 'la entrada', 'product' => 'la página del producto' );
		return ( $words[ $post->post_type ?? '' ] ?? 'la página' ) . ' ' . $title;
	}

	private static function sitewide( $post ) {
		if ( 'elementor_library' !== (string) ( $post->post_type ?? '' ) ) {
			return false;
		}
		$conditions = get_post_meta( (int) $post->ID, '_elementor_conditions', true );
		return in_array( (string) get_post_meta( (int) $post->ID, '_elementor_template_type', true ), self::SITEWIDE, true ) || ( is_array( $conditions ) && $conditions );
	}

	/** Quién tiene el documento abierto en el editor ahora (`_edit_lock`), si no es esta persona. */
	private static function locked_by( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		if ( ! $live || $user === (int) get_current_user_id() ) {
			return '';
		}
		$who = get_userdata( $user );
		return $who && '' !== (string) ( $who->display_name ?? '' ) ? (string) $who->display_name : 'Otra persona';
	}

	private static function self_editing( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		return $live && $user === (int) get_current_user_id();
	}

	private static function edit_lock( $post_id ) {
		$lock = explode( ':', (string) get_post_meta( (int) $post_id, '_edit_lock', true ) );
		$time = (int) ( $lock[0] ?? 0 );
		$user = (int) ( $lock[1] ?? 0 );
		$span = (int) apply_filters( 'wp_check_post_lock_window', 150 );
		return array( $user, $user > 0 && $time > time() - $span );
	}

	public static function quoted( $text ) {
		return '«' . self::clip( (string) $text, 80 ) . '»';
	}

	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}
}
