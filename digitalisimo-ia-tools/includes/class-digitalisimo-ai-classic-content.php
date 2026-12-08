<?php
defined( 'ABSPATH' ) || exit;

/**
 * El contenido de los widgets clásicos del constructor (los de siempre: título, texto, botón, imagen, lista de íconos…)
 * desde el Asistente y el MCP. Las herramientas del constructor (`elementor/manage-elements`, `get-widget-schema`) sólo
 * editan los elementos nuevos (atómicos) y a los clásicos responden `elementor_v3_not_supported`; casi todos los sitios,
 * y todos los migrados, están hechos con clásicos: ni el MCP ni el Asistente podían cambiar un texto o un enlace de una
 * sección o del pie (caso real: dos enlaces de la lista de íconos de la plantilla del pie).
 *
 * La Ability `digitalisimo-ia/classic-content` (Digitalisimo_AI_Change_Tool):
 *
 * - `read` (sólo lee): con `post_id`, los widgets de contenido del documento (página, entrada, plantilla, cabecera, pie)
 *   con su `element_id`; con `element_id`, sus claves de contenido (`title`, `link`, `icon_list[0].text`…) con su clase
 *   y su valor. Lo que el Asistente recibe tiene tope (DATA_MAX): cada valor se muestra hasta PER_KEY y todos juntos
 *   hasta BUDGET; lo que no cabe sale marcado `recortado`.
 * - `update`: cambia esas claves de UN widget. Cada cambio es `{key, value}` (el valor entero) o `{key, find, replace}`
 *   (un pedazo de un texto, que debe aparecer una sola vez). Un valor que `read` no pudo entregar completo no se
 *   reemplaza entero: sólo con find/replace (revisión crítica: el Asistente recortaba un aviso de 150 párrafos y lo
 *   guardaba con 103).
 * - `undo`: deja las claves que cambió ese cambio como estaban, si nadie las cambió después.
 *
 * Qué se puede cambiar (lista BLANCA, FIELDS, ampliable con `digitalisimo_ai_classic_content_fields`): textos, enlaces
 * e imágenes visibles de los widgets de contenido de siempre. Nada de formularios (a dónde van los datos de clientes),
 * claves de servicios, HTML, código corto, estilos ni la pestaña Avanzado; una clave con nombre de secreto o de destino
 * de datos (SECRET) se niega aunque un filtro la agregue. Además, cada clave debe existir en los controles reales del
 * widget (`widgets_manager->get_widget_types()->get_controls()`), de la pestaña de contenido, de una clase admitida
 * (texto, texto con formato, enlace, imagen) y visible según sus condiciones. Si los controles no dicen su pestaña (la
 * optimización del frente del núcleo, Performance::should_optimize_controls()) o un control avanzado conocido no dice
 * `advanced`, no se cambia nada (cerrado si no se sabe).
 *
 * Textos: se guardan tal cual los escribió la persona (un & no pasa a &amp;), pero sólo si wp_kses_post() no les quitaría
 * nada; si les quitaría algo (un script, un onerror, un iframe), se rechaza y se explica. Un texto que ya tiene partes
 * que wp_kses_post() quitaría (un mapa, estilos) no se reemplaza entero: con find/replace se cambia el resto y esas
 * partes se quedan. Enlaces: esc_url_raw() y nunca javascript:, data:, vbscript: ni file:.
 *
 * Guardar: candado corto por documento; se relee el diseño guardado justo antes de escribir, después de los avisos del
 * constructor, y sólo se reemplaza el valor `settings` de ese widget DENTRO del texto JSON guardado: los demás elementos
 * quedan byte por byte (objetos vacíos, 1.0, enteros grandes, escapes) y lo que alguien guardó mientras tanto se respeta.
 * Alrededor, lo mismo que el editor al guardar: `elementor/document/before_save` y `after_save`,
 * `elementor/db/before_save` (revisiones), el texto plano con su revisión (save_plain_text()), y se borran el CSS y la
 * caché de elementos del documento. La copia para deshacer guarda sólo lo que cambió, ANTES de escribir.
 *
 * Permiso: `edit_post` sobre ese documento y el editor del constructor permitido para esa persona. No se cambia un
 * documento que otra persona tiene abierto en el editor; si lo tiene abierto la misma persona, la tarjeta le avisa que su
 * «Actualizar» lo pisaría. Lo que se ve en todo el sitio (cabecera, pie, ventana emergente, plantillas del constructor de
 * temas o con condiciones, widgets globales, botones flotantes) lo dicen la descripción y la tarjeta. Un borrador que creó
 * esta conversación se ajusta sin tarjeta con `update` (nunca con `undo`, que puede tocar otro documento).
 *
 * Vive en IA Tools y no en Elements: aquí están la tarjeta en llano, el deshacer y el registro de cambios de las
 * herramientas del Asistente, y el servidor MCP de Elements la ofrece igual (Digitalisimo_AI_Assistant_Ability::
 * server_tools()). El núcleo del constructor (digitalisimo-elements/elementor/) no se toca: sólo se lee.
 */
final class Digitalisimo_AI_Classic_Content extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/classic-content';
	const CHANGES     = 'digitalisimo_ai_classic_content_changes';
	const ERR         = 'digitalisimo_ia_classic_content_';
	const ACTIONS     = array( 'update', 'undo' );
	const READS       = array( 'read' );
	const DESTRUCTIVE = array();
	const WHAT        = 'contenido de páginas';
	const DATA        = '_elementor_data';
	const LOCK        = 'digitalisimo_ai_cc_lock_';
	const LOCK_TTL    = 30;
	const MAX_CHANGES = 20;
	const MAX_TEXT    = 20000;
	const MAX_LIST    = 150;
	/** Tope de lo que `read` muestra de un valor y de todos juntos, en bytes de JSON (el Asistente corta a DATA_MAX). */
	const PER_KEY = 3000;
	const BUDGET  = 8000;
	/** Clase de control => cómo se llama en `read`. */
	const TYPES = array(
		'text'     => 'texto',
		'textarea' => 'texto',
		'wysiwyg'  => 'texto_con_formato',
		'url'      => 'enlace',
		'media'    => 'imagen',
	);
	/** Widgets y claves de contenido visible que se pueden cambiar (`lista[].campo` para los campos de un repetidor). */
	const FIELDS = array(
		'heading'           => array( 'title', 'link' ),
		'text-editor'       => array( 'editor' ),
		'button'            => array( 'text', 'link' ),
		'image'             => array( 'image', 'caption', 'link' ),
		'icon-list'         => array( 'icon_list[].text', 'icon_list[].link' ),
		'icon-box'          => array( 'title_text', 'description_text', 'link' ),
		'image-box'         => array( 'image', 'title_text', 'description_text', 'link' ),
		'testimonial'       => array( 'testimonial_content', 'testimonial_image', 'testimonial_name', 'testimonial_job', 'link' ),
		'accordion'         => array( 'tabs[].tab_title', 'tabs[].tab_content' ),
		'toggle'            => array( 'tabs[].tab_title', 'tabs[].tab_content' ),
		'tabs'              => array( 'tabs[].tab_title', 'tabs[].tab_content' ),
		'alert'             => array( 'alert_title', 'alert_description' ),
		'social-icons'      => array( 'social_icon_list[].link' ),
		'star-rating'       => array( 'title' ),
		'progress'          => array( 'title', 'inner_text' ),
		'call-to-action'    => array( 'bg_image', 'graphic_image', 'title', 'description', 'button', 'link', 'ribbon_title' ),
		'flip-box'          => array( 'image', 'title_text_a', 'description_text_a', 'title_text_b', 'description_text_b', 'button_text', 'link' ),
		'animated-headline' => array( 'before_text', 'highlighted_text', 'rotating_text', 'after_text', 'link' ),
		'blockquote'        => array( 'blockquote_content', 'author_name' ),
		'price-table'       => array( 'heading', 'sub_heading', 'period', 'features_list[].item_text', 'button_text', 'link', 'footer_additional_info', 'ribbon_title' ),
	);
	/** Nombres que nunca se leen ni se cambian aquí: secretos y a dónde van los datos de quien visita (por palabra: «description» pasa). */
	const SECRET = '/(api_?key|secret|token|passw|webhook|sdk|(^|[_.\[\]-])(api|key|keys|pass|email|emails|mail|to|cc|bcc|from|reply|redirect|action|actions|script|code|html|shortcode|css|attributes|id)($|[_.\[\]-]))/i';
	/** Plantillas que se ven en todo el sitio (constructor de temas, ventanas emergentes y elementos globales). */
	const SITEWIDE    = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'loop-item', 'popup', 'widget', 'floating-buttons' );
	const BAD_SCHEMES = array( 'javascript', 'vbscript', 'data', 'file' );

	/** @var bool */
	private static $own_hooked = false;

	public static function hooks() {
		parent::hooks();
		if ( ! self::$own_hooked && function_exists( 'add_filter' ) ) {
			self::$own_hooked = true;
			add_filter( 'digitalisimo_ai_assistant_draft_editors', array( __CLASS__, 'draft_editors' ) );
			add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 20, 4 );
		}
	}

	/** Un borrador que creó esta conversación se ajusta sin tarjeta, como con manage-elements. */
	public static function draft_editors( $names ) {
		$names   = is_array( $names ) ? $names : array();
		$names[] = self::NAME;
		return array_values( array_unique( $names ) );
	}

	/** Sólo `update` (que cambia el `post_id` que trae) cuenta como ajustar un borrador; `undo` va siempre a la tarjeta. */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( self::NAME === (string) ( is_array( $entry ) ? ( $entry['name'] ?? '' ) : '' ) && 'update' !== (string) ( is_array( $input ) ? ( $input['action'] ?? '' ) : '' ) ) {
			return '';
		}
		return $mode;
	}

	public static function definition() {
		return array(
			'label'               => 'Contenido de widgets clásicos del constructor',
			'description'         => 'Cambia textos, enlaces e imágenes de los widgets clásicos (título, texto, botón, imagen, lista de íconos, caja, testimonio, acordeón…) de una página, entrada o plantilla del constructor, también la cabecera y el pie; elementor/manage-elements no puede con ellos. action read (sólo lee): con post_id lista sus widgets con su element_id; con element_id, las claves de contenido de ese widget con su valor (p. ej. title, link, icon_list[0].text). update: post_id, element_id y changes: [{key, value}] (el valor entero: texto, dirección del enlace o {url, is_external, nofollow}, imagen {id} o {url}) o [{key, find, replace}] para cambiar un pedazo de un texto (find debe aparecer una sola vez). Una clave marcada recortado en read sólo se cambia con find/replace. Sólo cambia ese widget y esas claves; nada de estilos, formularios ni código; no agrega ni quita elementos de una lista. Rechaza claves que no existen, enlaces javascript: y textos con código que el sitio quitaría. Una cabecera, un pie, una ventana emergente o una plantilla del constructor de temas se ve en TODO el sitio: dilo al proponerlo. La persona confirma en pantalla y se puede deshacer (undo con change_id o el último). Lee primero; si no sabes cuál es el widget, pregunta.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'     => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post_id'    => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'La página, entrada o plantilla.' ),
					'element_id' => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'El widget (como lo da read).' ),
					'changes'    => array(
						'type'     => 'array',
						'maxItems' => self::MAX_CHANGES,
						'items'    => array(
							'type'                 => 'object',
							'required'             => array( 'key' ),
							'properties'           => array(
								'key'     => array( 'type' => 'string', 'maxLength' => 120 ),
								'value'   => array( 'type' => array( 'string', 'object', 'integer' ) ),
								'find'    => array( 'type' => 'string', 'maxLength' => 2000 ),
								'replace' => array( 'type' => 'string', 'maxLength' => 5000 ),
							),
							'additionalProperties' => false,
						),
					),
					'change_id'  => array( 'type' => 'string', 'maxLength' => 32 ),
				),
				'additionalProperties' => false,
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

	protected static function can( $action, array $input ) {
		if ( 'undo' === $action ) {
			// Quién puede deshacer qué lo dice undo_check() con el documento de ese cambio.
			return current_user_can( 'edit_posts' ) ? true : self::forbidden( 'Tu usuario no puede editar páginas.' );
		}
		$post = self::document( $input['post_id'] ?? 0 );
		return is_wp_error( $post ) ? $post : true;
	}

	protected static function read( $action, array $input ) {
		$post = self::document( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$data = self::data( $post->ID );
		$out  = array( 'post_id' => (int) $post->ID, 'donde' => self::where( $post ) );
		if ( self::sitewide( $post ) ) {
			$out['se_ve_en_todo_el_sitio'] = true;
		}
		$id = self::element_id( $input['element_id'] ?? '' );
		if ( '' !== $id ) {
			$el = self::find_unique( $data, $id );
			if ( is_wp_error( $el ) ) {
				return $el;
			}
			$fields = self::fields_of( $el );
			if ( is_wp_error( $fields ) ) {
				return $fields;
			}
			$view              = self::view( $el, $fields );
			$out['element_id'] = $id;
			$out['widget']     = (string) $el['widgetType'];
			$out['editables']  = $view['rows'];
			if ( ! $view['rows'] ) {
				$out['nota'] = 'Ese widget no tiene textos, enlaces ni imágenes que se puedan cambiar aquí.';
			} elseif ( $view['cut'] ) {
				$out['nota'] = 'Las claves marcadas recortado no se ven enteras: cámbialas sólo con {key, find, replace}.';
			}
		} else {
			$rows  = array();
			$total = 0;
			self::walk(
				$data,
				function ( array $el ) use ( &$rows, &$total ) {
					if ( 'widget' !== ( $el['elType'] ?? '' ) ) {
						return;
					}
					$fields = self::fields_of( $el );
					if ( is_wp_error( $fields ) || ! $fields ) {
						return;
					}
					$view = self::view( $el, $fields );
					if ( ! $view['rows'] ) {
						return;
					}
					++$total;
					if ( count( $rows ) < self::MAX_LIST ) {
						$rows[] = array_filter( array( 'element_id' => (string) $el['id'], 'widget' => (string) $el['widgetType'], 'texto' => self::preview( $el, $fields ) ), 'strlen' );
					}
				}
			);
			$out['widgets'] = $rows;
			if ( $total > count( $rows ) ) {
				$out['nota'] = 'Hay ' . $total . ' widgets; se muestran los primeros ' . count( $rows ) . '.';
			} elseif ( ! $rows ) {
				$out['nota'] = 'Ese documento no tiene widgets con textos, enlaces o imágenes que se puedan cambiar aquí.';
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
		$post = self::document( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierto ' . self::where( $post ) . ' en el editor ahora: no lo cambio para no pisar lo que está haciendo. Inténtalo cuando lo cierre.', 409 );
		}
		$id = self::element_id( $input['element_id'] ?? '' );
		if ( '' === $id ) {
			return self::error( 'missing_element', 'Falta element_id: el widget que se cambia (lo da action read con post_id).' );
		}
		$el = self::find_unique( self::data( $post->ID ), $id );
		if ( is_wp_error( $el ) ) {
			return $el;
		}
		$fields = self::fields_of( $el );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$changes = is_array( $input['changes'] ?? null ) ? array_values( $input['changes'] ) : array();
		if ( ! $changes ) {
			return self::error( 'missing_changes', 'Falta changes: [{key, value}] o [{key, find, replace}] con las claves que dio action read.' );
		}
		if ( count( $changes ) > self::MAX_CHANGES ) {
			return self::error( 'too_many', 'Son demasiados cambios a la vez (máximo ' . self::MAX_CHANGES . ').' );
		}
		$before  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$after   = $before;
		$cut     = self::view( $el, $fields )['cut'];
		$records = array();
		$done    = array();
		$dyn     = array();
		foreach ( $changes as $change ) {
			$change = is_array( $change ) ? $change : array();
			$key    = is_string( $change['key'] ?? null ) ? trim( $change['key'] ) : '';
			$is_fr  = array_key_exists( 'find', $change ) || array_key_exists( 'replace', $change );
			if ( '' === $key || ( ! $is_fr && ! array_key_exists( 'value', $change ) ) ) {
				return self::error( 'bad_change', 'Cada cambio lleva key (como la da read) y value, o key, find y replace.' );
			}
			$path = self::path( $key, $fields, $after );
			if ( is_wp_error( $path ) ) {
				return $path;
			}
			if ( '' !== $path['field'] && ! isset( $after[ $path['key'] ] ) ) {
				// La lista usa sus elementos de fábrica: se guarda entera (y deshacer la vuelve a quitar).
				$records[ $path['key'] ] = array( 'key' => $path['key'], 'item' => '', 'field' => '', 'before' => self::slot( $before, $path['key'], '', '' ) );
				$after[ $path['key'] ]   = self::items( $after, $path['key'], $path['list'] );
			}
			$items = '' !== $path['field'] ? self::items( $after, $path['key'], $path['list'] ) : array();
			if ( '' !== $path['field'] && ! isset( $items[ $path['index'] ] ) ) {
				return self::error( 'unknown_item', 'La lista «' . self::clip( $path['key'] ) . '» no tiene el elemento ' . $path['index'] . ' (empiezan en 0). Aquí no se agregan elementos: usa las claves que da action read.' );
			}
			$item  = '' !== $path['field'] ? (string) $items[ $path['index'] ]['_id'] : '';
			$old   = self::value_at( $after, $path );
			$type  = (string) $path['control']['type'];
			$is_tx = in_array( $type, array( 'text', 'textarea', 'wysiwyg' ), true );
			if ( $is_fr && ! $is_tx ) {
				return self::error( 'bad_change', $key . ': find/replace sólo sirve para textos.' );
			}
			if ( $is_tx ) {
				$value = $is_fr ? self::find_replace( $old, $change['find'] ?? null, $change['replace'] ?? null ) : self::whole_text( $old, $change['value'], isset( $cut[ $key ] ) );
			} else {
				$value = self::normalize( $path['control'], $change['value'], $old );
			}
			if ( is_wp_error( $value ) ) {
				return new WP_Error( $value->get_error_code(), $key . ': ' . $value->get_error_message(), $value->get_error_data() );
			}
			$rid = $path['key'] . '|' . $item . '|' . $path['field'];
			if ( ! isset( $records[ $path['key'] ] ) && ! isset( $records[ $rid ] ) ) {
				$records[ $rid ] = array( 'key' => $path['key'], 'item' => $item, 'field' => $path['field'], 'before' => self::slot( $before, $path['key'], $item, $path['field'] ) );
			}
			if ( self::set_at( $after, $path, $value ) ) {
				$dyn[] = $key;
			}
			$done[] = array( 'key' => $key, 'type' => $type, 'before' => $old, 'after' => $value, 'path' => $path, 'find' => $is_fr ? (string) $change['find'] : null, 'replace' => $is_fr ? (string) $change['replace'] : null );
		}
		foreach ( $records as $rid => $rec ) {
			$records[ $rid ]['after'] = self::slot( $after, $rec['key'], $rec['item'], $rec['field'] );
			if ( $records[ $rid ]['after'] === $rec['before'] ) {
				unset( $records[ $rid ] );
			}
		}
		if ( ! $records ) {
			return self::error( 'nothing', 'Ese widget ya tiene esos valores: no hay nada que cambiar.' );
		}
		return array(
			'post'     => $post,
			'element'  => $id,
			'widget'   => (string) $el['widgetType'],
			'before'   => $before,
			'records'  => array_values( $records ),
			'changes'  => $done,
			'dynamics' => array_values( array_unique( $dyn ) ),
			'label'    => self::preview( $el, $fields ),
		);
	}

	/**
	 * La clave como camino: `title` o `icon_list[1].link`, con su control. Sólo claves de FIELDS para ese widget que
	 * existen en sus controles, de la pestaña de contenido, de una clase de TYPES y visibles según sus condiciones.
	 *
	 * @return array|WP_Error `key`, `field` (o ''), `index` (o -1), `control` y, en un repetidor, `list`.
	 */
	private static function path( $key, array $fields, array $settings ) {
		if ( ! preg_match( '/^([A-Za-z0-9_\-]+)(?:\[(\d+)\]\.([A-Za-z0-9_\-]+))?$/', $key, $m ) ) {
			return self::error( 'bad_key', 'La clave «' . self::clip( $key ) . '» no tiene la forma de las que da read (p. ej. title o icon_list[0].link).' );
		}
		$repeat = isset( $m[2] ) && '' !== $m[2];
		$wanted = $repeat ? $m[1] . '[].' . $m[3] : $m[1];
		if ( ! isset( $fields[ $wanted ] ) ) {
			return self::error( 'unknown_key', 'Aquí no se cambia «' . self::clip( $key ) . '»: sólo los textos, enlaces e imágenes que da action read.' );
		}
		$f = $fields[ $wanted ];
		if ( ! $repeat ) {
			if ( ! self::visible( $f['control'], $settings, $f['all'] ) ) {
				return self::error( 'hidden', '«' . self::clip( $key ) . '» no se ve con la configuración actual de ese widget: cámbialo en el editor.' );
			}
			return array( 'key' => $m[1], 'field' => '', 'index' => -1, 'control' => $f['control'] );
		}
		$items = self::items( $settings, $m[1], $f['list'] );
		$item  = $items[ (int) $m[2] ] ?? null;
		if ( is_array( $item ) && ! self::visible( $f['control'], $item + $settings, $f['all'] ) ) {
			return self::error( 'hidden', '«' . self::clip( $key ) . '» no se ve con la configuración actual de ese elemento: cámbialo en el editor.' );
		}
		return array( 'key' => $m[1], 'field' => $m[3], 'index' => (int) $m[2], 'control' => $f['control'], 'list' => $f['list'] );
	}

	/** El valor de un camino en los ajustes (o el de fábrica del control si no está guardado). */
	private static function value_at( array $settings, array $path ) {
		if ( '' === $path['field'] ) {
			return array_key_exists( $path['key'], $settings ) ? $settings[ $path['key'] ] : ( $path['control']['default'] ?? '' );
		}
		$items = self::items( $settings, $path['key'], $path['list'] );
		return $items[ $path['index'] ][ $path['field'] ] ?? ( $path['control']['default'] ?? '' );
	}

	/**
	 * Pone el valor y quita el dato dinámico de esa clave (si no, el valor nuevo no se vería).
	 *
	 * @return bool true si quitó un dato dinámico.
	 */
	private static function set_at( array &$settings, array $path, $value ) {
		if ( '' === $path['field'] ) {
			$settings[ $path['key'] ] = $value;
			if ( isset( $settings['__dynamic__'][ $path['key'] ] ) ) {
				unset( $settings['__dynamic__'][ $path['key'] ] );
				if ( ! $settings['__dynamic__'] ) {
					unset( $settings['__dynamic__'] );
				}
				return true;
			}
			return false;
		}
		$items = self::items( $settings, $path['key'], $path['list'] );
		$item  = $items[ $path['index'] ];
		$had   = false;
		$item[ $path['field'] ] = $value;
		if ( isset( $item['__dynamic__'][ $path['field'] ] ) ) {
			unset( $item['__dynamic__'][ $path['field'] ] );
			$had = true;
			if ( ! $item['__dynamic__'] ) {
				unset( $item['__dynamic__'] );
			}
		}
		$settings[ $path['key'] ][ $path['index'] ] = $item;
		return $had;
	}

	/** Los elementos de un repetidor: los guardados o, si no hay, los de fábrica (con su `_id`). */
	private static function items( array $settings, $key, array $control ) {
		$items = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : ( is_array( $control['default'] ?? null ) ? $control['default'] : array() );
		$items = array_values( array_filter( $items, 'is_array' ) );
		foreach ( $items as $i => $item ) {
			if ( empty( $item['_id'] ) ) {
				$items[ $i ]['_id'] = substr( md5( $key . '|' . $i ), 0, 7 );
			}
		}
		return $items;
	}

	/* ------------------------------------------------------------------ */
	/* Lo que guarda el deshacer: sólo lo que cambió.                       */
	/* ------------------------------------------------------------------ */

	/**
	 * El estado de una clave (con su dato dinámico): `item` es el `_id` del elemento de la lista ('' arriba) y `field` su
	 * campo ('' para la clave entera).
	 */
	private static function slot( array $settings, $key, $item, $field ) {
		if ( '' === $field ) {
			return array(
				'set'  => array_key_exists( $key, $settings ),
				'v'    => $settings[ $key ] ?? null,
				'dset' => isset( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) && array_key_exists( $key, $settings['__dynamic__'] ),
				'd'    => $settings['__dynamic__'][ $key ] ?? null,
			);
		}
		$row = self::item_by_id( $settings, $key, $item );
		if ( null === $row ) {
			return array( 'gone' => true );
		}
		$it = $settings[ $key ][ $row ];
		return array(
			'set'  => array_key_exists( $field, $it ),
			'v'    => $it[ $field ] ?? null,
			'dset' => isset( $it['__dynamic__'] ) && is_array( $it['__dynamic__'] ) && array_key_exists( $field, $it['__dynamic__'] ),
			'd'    => $it['__dynamic__'][ $field ] ?? null,
		);
	}

	/** Pone un estado guardado con slot(). false si el elemento de la lista ya no está. */
	private static function put_slot( array &$settings, $key, $item, $field, array $slot ) {
		if ( '' === $field ) {
			$target = &$settings;
			$name   = $key;
		} else {
			$row = self::item_by_id( $settings, $key, $item );
			if ( null === $row ) {
				return false;
			}
			$target = &$settings[ $key ][ $row ];
			$name   = $field;
		}
		if ( ! empty( $slot['set'] ) ) {
			$target[ $name ] = $slot['v'];
		} else {
			unset( $target[ $name ] );
		}
		if ( ! empty( $slot['dset'] ) ) {
			$target['__dynamic__']          = isset( $target['__dynamic__'] ) && is_array( $target['__dynamic__'] ) ? $target['__dynamic__'] : array();
			$target['__dynamic__'][ $name ] = $slot['d'];
		} elseif ( isset( $target['__dynamic__'] ) && is_array( $target['__dynamic__'] ) ) {
			unset( $target['__dynamic__'][ $name ] );
			if ( ! $target['__dynamic__'] ) {
				unset( $target['__dynamic__'] );
			}
		}
		return true;
	}

	private static function item_by_id( array $settings, $key, $item ) {
		foreach ( (array) ( $settings[ $key ] ?? array() ) as $i => $it ) {
			if ( is_array( $it ) && (string) ( $it['_id'] ?? '' ) === (string) $item ) {
				return $i;
			}
		}
		return null;
	}

	/** ¿Están todas las claves de esos registros como `$side` ('before' o 'after')? */
	private static function slots_are( array $settings, array $records, $side ) {
		foreach ( $records as $rec ) {
			if ( wp_json_encode( self::slot( $settings, $rec['key'], $rec['item'], $rec['field'] ) ) !== wp_json_encode( $rec[ $side ] ) ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Textos, enlaces e imágenes.                                          */
	/* ------------------------------------------------------------------ */

	/** Un texto entero nuevo: sólo si read lo entregó completo y si la limpieza no le quita nada a lo de antes ni a lo nuevo. */
	private static function whole_text( $old, $value, $was_cut ) {
		if ( ! is_scalar( $value ) ) {
			return self::error( 'bad_value', 'el valor es un texto.' );
		}
		if ( $was_cut ) {
			return self::error( 'use_find', 'ese texto es más largo de lo que read pudo mostrar: reemplazarlo entero borraría lo que no se leyó. Cámbialo con {key, find, replace}.' );
		}
		$text = (string) $value;
		if ( self::len( $text ) > self::MAX_TEXT ) {
			return self::error( 'too_long', 'el texto es demasiado largo.' );
		}
		if ( is_string( $old ) && self::loses( $old ) ) {
			return self::error( 'use_find', 'ese texto tiene partes (un mapa, un video, estilos o código) que aquí no se pueden volver a escribir: reemplazarlo entero las perdería. Cambia sólo el pedazo con {key, find, replace}, o hazlo en el editor.' );
		}
		if ( self::loses( $text ) ) {
			return self::error( 'unsafe', 'lo nuevo trae código que el sitio no permite aquí (' . self::removed( $text ) . '): no lo guardo. Escribe sólo texto y formato simple.' );
		}
		return $text;
	}

	/** Un pedazo de un texto (que aparece una sola vez) por otro, sin dejar entrar nada que la limpieza quitaría. */
	private static function find_replace( $old, $find, $replace ) {
		if ( ! is_string( $find ) || '' === $find || ! is_string( $replace ) ) {
			return self::error( 'bad_change', 'find y replace son textos, y find no puede ir vacío.' );
		}
		$old = is_string( $old ) ? $old : '';
		$n   = substr_count( $old, $find );
		if ( 0 === $n ) {
			return self::error( 'not_found', 'No encontré «' . self::clip( $find ) . '» en ese texto (se busca tal cual, con mayúsculas y etiquetas).' );
		}
		if ( $n > 1 ) {
			return self::error( 'ambiguous', '«' . self::clip( $find ) . '» aparece ' . $n . ' veces: agrega más texto alrededor para que sea una sola.' );
		}
		$new = (string) substr_replace( $old, $replace, (int) strpos( $old, $find ), strlen( $find ) );
		if ( self::len( $new ) > self::MAX_TEXT * 4 ) {
			return self::error( 'too_long', 'el texto queda demasiado largo.' );
		}
		// Lo que se ve después de la limpieza debe ser lo de antes con ese pedazo cambiado: nada nuevo se pierde.
		$k_old = self::tag_norm( wp_kses_post( $old ) );
		$k_fnd = self::tag_norm( $find );
		if ( 1 !== substr_count( $k_old, $k_fnd ) ) {
			return self::error( 'unsafe', 'ese pedazo está pegado a código (un mapa, un video o estilos) que aquí no se toca: elige otro pedazo de puro texto, o hazlo en el editor.' );
		}
		$expect = (string) substr_replace( $k_old, self::tag_norm( $replace ), (int) strpos( $k_old, $k_fnd ), strlen( $k_fnd ) );
		if ( self::tag_norm( wp_kses_post( $new ) ) !== $expect ) {
			return self::error( 'unsafe', 'lo nuevo trae código que el sitio no permite aquí (' . self::removed( $replace ) . '): no lo guardo. Escribe sólo texto y formato simple.' );
		}
		return $new;
	}

	/** ¿La limpieza (wp_kses_post) le quitaría algo a este texto, más allá de entidades y comillas? */
	private static function loses( $text ) {
		return self::tag_norm( wp_kses_post( (string) $text ) ) !== self::tag_norm( (string) $text );
	}

	/** Para comparar: sin entidades, y dentro de las etiquetas sin comillas, con espacios simples y sin «/» final. */
	private static function tag_norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return (string) preg_replace_callback(
			'#<[^>]*>#',
			function ( $m ) {
				$tag = str_replace( array( '"', "'" ), '', $m[0] );
				$tag = (string) preg_replace( '#\s*/\s*>$#', '>', $tag );
				return strtolower( (string) preg_replace( '/\s+/', ' ', $tag ) );
			},
			$text
		);
	}

	/** En llano, qué quitaría la limpieza (las etiquetas o atributos que no pasan). */
	private static function removed( $text ) {
		preg_match_all( '#<\s*([a-z][a-z0-9-]*)#i', (string) $text, $m );
		$tags = array_unique( array_map( 'strtolower', $m[1] ?? array() ) );
		$kept = array();
		preg_match_all( '#<\s*([a-z][a-z0-9-]*)#i', (string) wp_kses_post( (string) $text ), $k );
		$kept = array_unique( array_map( 'strtolower', $k[1] ?? array() ) );
		$gone = array_values( array_diff( $tags, $kept ) );
		return $gone ? implode( ', ', array_slice( $gone, 0, 5 ) ) : 'atributos de código como onclick u onerror';
	}

	private static function len( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * Un enlace o una imagen nuevos, limpios, en la forma que guarda el constructor.
	 *
	 * @return mixed|WP_Error
	 */
	private static function normalize( array $control, $value, $old ) {
		$type = (string) ( $control['type'] ?? '' );
		if ( 'url' === $type ) {
			$in  = is_array( $value ) ? $value : array( 'url' => is_scalar( $value ) ? (string) $value : '' );
			$url = self::safe_url( $in['url'] ?? '' );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
			$out        = is_array( $old ) ? $old : array();
			$out['url'] = $url;
			foreach ( array( 'is_external', 'nofollow' ) as $flag ) {
				if ( array_key_exists( $flag, $in ) ) {
					$out[ $flag ] = in_array( $in[ $flag ], array( true, 1, '1', 'on', 'true', 'yes' ), true ) ? 'on' : '';
				} elseif ( ! array_key_exists( $flag, $out ) ) {
					$out[ $flag ] = '';
				}
			}
			return $out;
		}
		if ( 'media' === $type ) {
			$in  = is_array( $value ) ? $value : ( is_numeric( $value ) ? array( 'id' => (int) $value ) : array( 'url' => is_scalar( $value ) ? (string) $value : '' ) );
			$out = is_array( $old ) ? $old : array();
			if ( ! empty( $in['id'] ) ) {
				$att = get_post( (int) $in['id'] );
				$url = $att && 'attachment' === ( $att->post_type ?? '' ) && function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $att->ID ) : '';
				if ( '' === $url ) {
					return self::error( 'bad_image', 'esa imagen no está en la biblioteca de medios del sitio.' );
				}
				if ( function_exists( 'wp_attachment_is_image' ) && ! wp_attachment_is_image( $att->ID ) ) {
					return self::error( 'bad_image', 'ese archivo de la biblioteca no es una imagen.' );
				}
				if ( ! current_user_can( 'read_post', $att->ID ) ) {
					return self::forbidden( 'tu usuario no puede usar esa imagen.' );
				}
				$out['id']     = (int) $att->ID;
				$out['url']    = esc_url_raw( $url );
				$out['source'] = 'library';
				$alt           = trim( (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true ) );
				if ( '' !== $alt ) {
					$out['alt'] = $alt;
				} else {
					unset( $out['alt'] );
				}
				return $out;
			}
			$url = self::safe_url( $in['url'] ?? '' );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
			if ( '' === $url ) {
				return self::error( 'bad_image', 'falta la imagen: {id} de la biblioteca o {url}.' );
			}
			$out['id']  = '';
			$out['url'] = $url;
			unset( $out['alt'], $out['source'] );
			return $out;
		}
		return self::error( 'not_content', 'ese ajuste no se cambia aquí.' );
	}

	/**
	 * Una dirección segura: http(s), mailto:, tel: y las demás que admite WordPress, o una ruta o ancla del sitio. Nunca
	 * javascript:, data:, vbscript: ni file: (tampoco escondidos con entidades, mayúsculas, espacios o tabuladores).
	 *
	 * @return string|WP_Error
	 */
	private static function safe_url( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return self::error( 'bad_url', 'la dirección del enlace es un texto.' );
		}
		$url = trim( html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $url ) {
			return '';
		}
		$probe = strtolower( (string) preg_replace( '/[\x00-\x20\x7f]+/', '', rawurldecode( $url ) ) );
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/', $probe, $m ) ) {
			$allowed = function_exists( 'wp_allowed_protocols' ) ? (array) wp_allowed_protocols() : array( 'http', 'https', 'mailto', 'tel', 'sms', 'ftp', 'ftps' );
			if ( in_array( $m[1], self::BAD_SCHEMES, true ) || ! in_array( $m[1], $allowed, true ) ) {
				return self::error( 'bad_url', 'esa dirección no es un enlace permitido (' . $m[1] . ':). Usa una dirección web (https://…), mailto:, tel: o una ruta del sitio.' );
			}
		}
		$clean = (string) esc_url_raw( $url );
		if ( '' === $clean ) {
			return self::error( 'bad_url', 'esa dirección no es válida.' );
		}
		return $clean;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		$post = $plan['post'];
		// La copia para deshacer, ANTES de escribir: sólo las claves que cambian.
		$id   = self::add( array( 'post' => (int) $post->ID, 'element' => $plan['element'], 'widget' => $plan['widget'], 'records' => $plan['records'], 'where' => self::where( $post ) ) );
		$done = self::write( (int) $post->ID, $plan['element'], $plan['records'], 'before', 'after' );
		if ( is_wp_error( $done ) ) {
			$el = self::find( self::data( $post->ID ), $plan['element'] );
			if ( ! $el || self::slots_are( (array) ( $el['settings'] ?? array() ), $plan['records'], 'before' ) ) {
				self::drop( $id );
			}
			return $done;
		}
		$out = array(
			'ok'         => true,
			'change_id'  => $id,
			'donde'      => self::where( $post ),
			'element_id' => $plan['element'],
			'cambios'    => array_map(
				function ( $c ) {
					return null !== $c['find'] ? array( 'key' => $c['key'], 'cambio' => array( 'antes' => self::clip( $c['find'], 300 ), 'ahora' => self::clip( $c['replace'], 300 ) ) ) : array( 'key' => $c['key'], 'antes' => self::shown( $c['before'] ), 'ahora' => self::shown( $c['after'] ) );
				},
				$plan['changes']
			),
			'nota'       => 'Se puede deshacer con action undo y este change_id.',
		);
		if ( self::sitewide( $post ) ) {
			$out['se_ve_en_todo_el_sitio'] = true;
		}
		if ( $plan['dynamics'] ) {
			$out['dato_dinamico_quitado'] = $plan['dynamics'];
		}
		if ( self::self_editing( $post->ID ) ) {
			$out['nota'] .= ' ' . self::SELF_EDITING;
		}
		return $out;
	}

	const SELF_EDITING = 'Tienes abierto este documento en el editor: recárgalo antes de seguir, porque si pulsas «Actualizar» ahí se perdería este cambio.';

	protected static function undo_check( array $entry ) {
		$post = self::document( $entry['post'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierto ' . self::where( $post ) . ' en el editor ahora: inténtalo cuando lo cierre.', 409 );
		}
		$el = self::find_unique( self::data( $post->ID ), (string) $entry['element'] );
		if ( is_wp_error( $el ) ) {
			return self::error( 'gone', 'Ese widget ya no está en ' . (string) $entry['where'] . '.', 409 );
		}
		if ( ! is_array( $entry['records'] ?? null ) || ! self::slots_are( (array) ( $el['settings'] ?? array() ), $entry['records'], 'after' ) ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió eso mismo en ese widget: no lo deshago para no borrar ese cambio.', 409 );
		}
		return array();
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$done  = self::write( (int) $entry['post'], (string) $entry['element'], (array) $entry['records'], 'after', 'before' );
		return is_wp_error( $done ) ? $done : array( 'ok' => true, 'donde' => (string) $entry['where'], 'nota' => 'Quedó como estaba antes de ese cambio.' );
	}

	/**
	 * Deja las claves de esos registros como `$to`, si siguen como `$from`: con candado, relee el diseño después de los
	 * avisos del constructor y reemplaza sólo el valor `settings` de ese widget dentro del JSON guardado.
	 *
	 * @return true|WP_Error
	 */
	private static function write( $post_id, $element, array $records, $from, $to ) {
		if ( ! self::lock( $post_id ) ) {
			return self::error( 'busy', 'Hay otro cambio en curso en ese documento. Inténtalo en un momento.', 409 );
		}
		try {
			$want = self::target( $post_id, $element, $records, $from, $to );
			if ( is_wp_error( $want ) ) {
				return $want;
			}
			$doc = self::builder_document( $post_id );
			if ( $doc ) {
				// Lo mismo que avisa el editor antes de guardar (p. ej. el registro de uso de widgets quita el de antes).
				try {
					$doc->set_is_saving( true );
					do_action( 'elementor/document/before_save', $doc, array( 'elements' => $want['data'] ) );
				} catch ( \Throwable $e ) {
					$doc->set_is_saving( false );
					return self::error( 'save_failed', 'El constructor no dejó guardar ese documento (' . self::clip( $e->getMessage(), 120 ) . '). No cambié nada.', 409 );
				}
			}
			// Otra vez, sobre lo guardado AHORA (los avisos o alguien más pudieron cambiar el documento mientras tanto).
			$want = self::target( $post_id, $element, $records, $from, $to );
			if ( is_wp_error( $want ) ) {
				if ( $doc ) {
					$doc->set_is_saving( false );
				}
				return $want;
			}
			update_post_meta( $post_id, self::DATA, wp_slash( $want['raw'] ) );
			self::after_save( $post_id, $doc, $want['data'] );
			$now = self::find( self::data( $post_id ), $element );
			if ( ! $now || ! self::slots_are( (array) ( $now['settings'] ?? array() ), $records, $to ) ) {
				return self::error( 'save_failed', 'No pude confirmar que se guardó. Revisa la página antes de repetir.', 500 );
			}
			return true;
		} finally {
			self::unlock( $post_id );
		}
	}

	/**
	 * El JSON nuevo del documento con sólo ese widget cambiado, sobre lo guardado ahora.
	 *
	 * @return array|WP_Error `raw` (el texto JSON) y `data` (decodificado).
	 */
	private static function target( $post_id, $element, array $records, $from, $to ) {
		$raw  = get_post_meta( (int) $post_id, self::DATA, true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $data ) ) {
			return self::error( 'save_failed', 'No pude leer el diseño guardado. No cambié nada.', 409 );
		}
		$el = self::find_unique( $data, $element );
		if ( is_wp_error( $el ) ) {
			return self::error( 'save_failed', 'No encontré ese widget al guardar. No cambié nada.', 409 );
		}
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		if ( ! self::slots_are( $settings, $records, $from ) ) {
			return self::error( 'changed_since', 'Eso cambió en ese widget mientras tanto. No cambié nada: léelo otra vez.', 409 );
		}
		foreach ( $records as $rec ) {
			if ( ! self::put_slot( $settings, $rec['key'], $rec['item'], $rec['field'], $rec[ $to ] ) ) {
				return self::error( 'changed_since', 'Un elemento de esa lista ya no está. No cambié nada: léelo otra vez.', 409 );
			}
		}
		$json = (string) wp_json_encode( $settings ? $settings : new \stdClass() );
		if ( is_string( $raw ) ) {
			$spans = self::settings_spans( $raw, $element );
			if ( 1 !== count( $spans ) ) {
				return self::error( 'save_failed', 'No pude ubicar ese widget en el diseño guardado. No cambié nada.', 409 );
			}
			$new = substr_replace( $raw, $json, $spans[0][0], $spans[0][1] );
		} else {
			self::replace( $data, $element, $settings );
			$new = (string) wp_json_encode( $data );
		}
		$check = json_decode( $new, true );
		$got   = is_array( $check ) ? self::find( $check, $element ) : null;
		if ( ! $got || wp_json_encode( $got['settings'] ?? array() ) !== wp_json_encode( $settings ) ) {
			return self::error( 'save_failed', 'No pude armar el diseño nuevo sin tocar lo demás. No cambié nada.', 500 );
		}
		return array( 'raw' => $new, 'data' => $check );
	}

	/**
	 * Dónde está, dentro del texto JSON, el valor `settings` de cada elemento con ese `id` ([inicio, largo] en bytes),
	 * recorriendo el JSON sin decodificarlo.
	 */
	private static function settings_spans( $raw, $id ) {
		$hits = array();
		$i    = 0;
		$n    = strlen( $raw );
		try {
			self::scan( $raw, $i, $n, (string) $id, $hits, 0 );
		} catch ( \Throwable $e ) {
			return array();
		}
		return $hits;
	}

	private static function scan( $s, &$i, $n, $id, array &$hits, $depth ) {
		if ( $depth > 256 ) {
			throw new \RuntimeException( 'depth' );
		}
		self::skip( $s, $i, $n );
		$c = $s[ $i ] ?? '';
		if ( '{' === $c ) {
			++$i;
			$fields = array();
			self::skip( $s, $i, $n );
			if ( '}' === ( $s[ $i ] ?? '' ) ) {
				++$i;
				return;
			}
			while ( true ) {
				self::skip( $s, $i, $n );
				$ks = $i;
				self::str( $s, $i, $n );
				$key = json_decode( substr( $s, $ks, $i - $ks ) );
				self::skip( $s, $i, $n );
				if ( ':' !== ( $s[ $i ] ?? '' ) ) {
					throw new \RuntimeException( 'colon' );
				}
				++$i;
				self::skip( $s, $i, $n );
				$vs = $i;
				self::scan( $s, $i, $n, $id, $hits, $depth + 1 );
				$fields[ (string) $key ] = array( $vs, $i - $vs );
				self::skip( $s, $i, $n );
				$c = $s[ $i ] ?? '';
				++$i;
				if ( ',' === $c ) {
					continue;
				}
				if ( '}' === $c ) {
					break;
				}
				throw new \RuntimeException( 'object' );
			}
			if ( isset( $fields['id'], $fields['settings'] ) && (string) json_decode( substr( $s, $fields['id'][0], $fields['id'][1] ) ) === $id ) {
				$hits[] = $fields['settings'];
			}
			return;
		}
		if ( '[' === $c ) {
			++$i;
			self::skip( $s, $i, $n );
			if ( ']' === ( $s[ $i ] ?? '' ) ) {
				++$i;
				return;
			}
			while ( true ) {
				self::scan( $s, $i, $n, $id, $hits, $depth + 1 );
				self::skip( $s, $i, $n );
				$c = $s[ $i ] ?? '';
				++$i;
				if ( ',' === $c ) {
					continue;
				}
				if ( ']' === $c ) {
					return;
				}
				throw new \RuntimeException( 'array' );
			}
		}
		if ( '"' === $c ) {
			self::str( $s, $i, $n );
			return;
		}
		$start = $i;
		while ( $i < $n && false === strpos( ",]} \t\r\n", $s[ $i ] ) ) {
			++$i;
		}
		if ( $i === $start ) {
			throw new \RuntimeException( 'value' );
		}
	}

	private static function skip( $s, &$i, $n ) {
		while ( $i < $n && false !== strpos( " \t\r\n", $s[ $i ] ) ) {
			++$i;
		}
	}

	private static function str( $s, &$i, $n ) {
		if ( '"' !== ( $s[ $i ] ?? '' ) ) {
			throw new \RuntimeException( 'string' );
		}
		++$i;
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( '\\' === $c ) {
				$i += 2;
				continue;
			}
			++$i;
			if ( '"' === $c ) {
				return;
			}
		}
		throw new \RuntimeException( 'eof' );
	}

	/** Candado corto por documento (una opción con vencimiento; add_option() sólo la crea si no existe). */
	private static function lock( $post_id ) {
		$key = self::LOCK . (int) $post_id;
		if ( add_option( $key, time() + self::LOCK_TTL, '', false ) ) {
			return true;
		}
		if ( (int) get_option( $key, 0 ) < time() ) {
			delete_option( $key );
			return (bool) add_option( $key, time() + self::LOCK_TTL, '', false );
		}
		return false;
	}

	private static function unlock( $post_id ) {
		delete_option( self::LOCK . (int) $post_id );
	}

	/** El documento del constructor (sin la copia en caché), o null. */
	private static function builder_document( $post_id ) {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( ! $plugin || ! isset( $plugin->documents ) || ! is_object( $plugin->documents ) ) {
			return null;
		}
		try {
			$doc = $plugin->documents->get( (int) $post_id, false );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_object( $doc ) && method_exists( $doc, 'set_is_saving' ) ? $doc : null;
	}

	/**
	 * Lo que hace el editor del constructor después de escribir el diseño (Document::save()): revisión, texto plano,
	 * CSS y caché de elementos, y el aviso `elementor/document/after_save` para los que llevan cuentas o cachés.
	 */
	private static function after_save( $post_id, $doc = null, array $data = array() ) {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( $plugin && isset( $plugin->db ) && is_object( $plugin->db ) ) {
			$post = get_post( $post_id );
			// Activa las revisiones del constructor (Revisions_Manager::db_before_save()).
			do_action( 'elementor/db/before_save', $post ? $post->post_status : 'publish', true );
			try {
				// El texto plano del documento (búsquedas) con wp_update_post(): crea la revisión con el diseño nuevo.
				$plugin->db->save_plain_text( $post_id );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				\Elementor\Core\Files\CSS\Post::create( $post_id )->delete();
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		delete_post_meta( $post_id, '_elementor_element_cache' );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $post_id );
		}
		if ( $doc ) {
			try {
				do_action( 'elementor/document/after_save', $doc, array( 'elements' => $data ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
			$doc->set_is_saving( false );
		}
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$post  = $plan['post'];
		$parts = array();
		foreach ( $plan['changes'] as $c ) {
			$parts[] = self::change_words( $c, $plan );
		}
		$shown = array_slice( $parts, 0, 6 );
		if ( count( $parts ) > 6 ) {
			$shown[] = self::count_words( count( $parts ) - 6, 'cambio más', 'cambios más' );
		}
		$text = 'Voy a cambiar en ' . self::where( $post ) . ' ' . self::join( $shown ) . '.';
		if ( $plan['dynamics'] ) {
			$text .= ' Ojo: eso hoy sale de un dato automático del sitio; con este cambio queda fijo.';
		}
		if ( self::sitewide( $post ) ) {
			$text .= ' Es parte de todo tu sitio: se verá en todas las páginas que lo usan.';
		} elseif ( 'publish' === ( $post->post_status ?? '' ) ) {
			$text .= ' Se verá enseguida en tu sitio.';
		}
		if ( self::self_editing( $post->ID ) ) {
			$text .= ' ' . self::SELF_EDITING;
		}
		return array( 'text' => $text, 'undo' => true );
	}

	protected static function undo_card( array $plan ) {
		return array( 'text' => 'Voy a dejar ' . (string) $plan['entry']['where'] . ' como estaba antes de ese cambio.', 'undo' => false );
	}

	/** «el texto «A» por «B»», «el enlace de «A» para que lleve a X», «la imagen de «A»». */
	private static function change_words( array $c, array $plan ) {
		$path  = $c['path'];
		$label = self::item_label( $plan['before'], $path, $plan['label'] );
		$of    = '' !== $label ? ' de «' . self::clip( $label, 60 ) . '»' : '';
		switch ( self::TYPES[ $c['type'] ] ?? '' ) {
			case 'enlace':
				$url = (string) ( $c['after']['url'] ?? '' );
				return '' === $url ? 'quitar el enlace' . $of : 'el enlace' . $of . ' para que lleve a ' . self::clip( $url, 120 );
			case 'imagen':
				$file = (string) ( $c['after']['url'] ?? '' );
				$name = '' !== $file ? rawurldecode( (string) basename( (string) wp_parse_url( $file, PHP_URL_PATH ) ) ) : '';
				return 'la imagen' . $of . ( '' !== $name ? ' por «' . self::clip( $name, 60 ) . '»' : '' );
		}
		if ( null !== $c['find'] ) {
			return '«' . self::clip( $c['find'], 120 ) . '» por «' . self::clip( $c['replace'], 120 ) . '»';
		}
		$old = self::clip( (string) $c['before'], 80 );
		return ( '' !== $old ? '«' . $old . '»' : 'el texto vacío' ) . ' por «' . self::clip( (string) $c['after'], 120 ) . '»';
	}

	/** Cómo se reconoce lo que se cambia: el texto de su elemento de la lista o el del widget. */
	private static function item_label( array $settings, array $path, $fallback ) {
		if ( '' !== $path['field'] ) {
			$item = self::items( $settings, $path['key'], $path['list'] )[ $path['index'] ] ?? array();
			foreach ( (array) ( $path['list']['fields'] ?? array() ) as $name => $field ) {
				$name = (string) ( is_array( $field ) ? ( $field['name'] ?? $name ) : $name );
				if ( is_array( $field ) && in_array( (string) ( $field['type'] ?? '' ), array( 'text', 'textarea', 'wysiwyg' ), true ) && is_string( $item[ $name ] ?? null ) && '' !== trim( wp_strip_all_tags( $item[ $name ] ) ) ) {
					return trim( wp_strip_all_tags( $item[ $name ] ) );
				}
			}
			return '';
		}
		return in_array( (string) ( $path['control']['type'] ?? '' ), array( 'url', 'media' ), true ) ? (string) $fallback : '';
	}

	/* ------------------------------------------------------------------ */
	/* El documento y sus elementos.                                        */
	/* ------------------------------------------------------------------ */

	/** @return WP_Post|WP_Error Un documento del constructor que esta persona puede editar. */
	private static function document( $id ) {
		$id   = is_numeric( $id ) ? (int) $id : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || in_array( (string) ( $post->post_type ?? '' ), array( 'revision', 'attachment', 'nav_menu_item' ), true ) ) {
			return self::error( 'missing_post', 0 === $id ? 'Falta post_id: la página, entrada o plantilla (elementor/list-posts o elementor/list-site-parts lo dan).' : 'No encontré esa página, entrada o plantilla.', 0 === $id ? 400 : 404 );
		}
		if ( 'trash' === ( $post->post_status ?? '' ) ) {
			return self::error( 'trashed', 'Ese documento está en la papelera.', 409 );
		}
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede editar ' . self::where( $post ) . '.' );
		}
		if ( class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_edit' ) ) && ! \Elementor\User::is_current_user_can_edit( (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor en ' . self::where( $post ) . '.' );
		}
		if ( 'builder' !== (string) get_post_meta( (int) $post->ID, '_elementor_edit_mode', true ) || ! self::data( (int) $post->ID ) ) {
			return self::error( 'not_builder', self::ucfirst( self::where( $post ) ) . ' no está hecho con el constructor de páginas: su texto se cambia con las herramientas de entradas.' );
		}
		return $post;
	}

	/** El diseño guardado (`_elementor_data`), como arreglo. */
	private static function data( $post_id ) {
		$raw  = get_post_meta( (int) $post_id, self::DATA, true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $data ) ? $data : array();
	}

	private static function element_id( $raw ) {
		$id = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		return preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $id ) ? $id : '';
	}

	/** El elemento con ese id (o null). */
	private static function find( array $elements, $id ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$hit = self::find( $el['elements'], $id );
				if ( $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	/** El único elemento con ese id, o el error (no está, o hay dos con el mismo id). */
	private static function find_unique( array $elements, $id ) {
		$count = 0;
		self::walk(
			$elements,
			function ( array $el ) use ( $id, &$count ) {
				if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
					++$count;
				}
			}
		);
		if ( 0 === $count ) {
			return self::error( 'not_found', 'No encontré ese widget en ese documento. Lee la lista con action read y sólo post_id.', 404 );
		}
		if ( $count > 1 ) {
			return self::error( 'duplicate', 'Ese documento tiene dos elementos con el mismo id: cámbialo en el editor.', 409 );
		}
		return self::find( $elements, $id );
	}

	/** Cambia sólo los `settings` de ese elemento (cuando el diseño no está guardado como texto JSON). */
	private static function replace( array &$elements, $id, array $settings ) {
		foreach ( $elements as &$el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
				$el['settings'] = $settings;
				return true;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) && self::replace( $el['elements'], $id, $settings ) ) {
				return true;
			}
		}
		return false;
	}

	private static function walk( array $elements, callable $fn ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$fn( $el );
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::walk( $el['elements'], $fn );
			}
		}
	}

	/**
	 * Las claves que se pueden tocar de un widget: `nombre` o `lista[].campo` => `control` (y `list`, el repetidor), sólo
	 * las de la lista blanca que existen en sus controles reales, de contenido y de una clase admitida. Error si no es
	 * un widget clásico de contenido o si los controles no dicen su pestaña (cerrado si no se sabe).
	 *
	 * @return array|WP_Error
	 */
	private static function fields_of( array $el ) {
		static $cache = array();
		if ( 'widget' !== ( $el['elType'] ?? '' ) ) {
			return self::error( 'not_widget', 'Ese elemento es un contenedor o una sección, no un widget: aquí sólo se cambia el contenido de los widgets.' );
		}
		$type = (string) ( $el['widgetType'] ?? '' );
		if ( 'global' === $type ) {
			$tpl = (int) ( $el['templateID'] ?? 0 );
			return self::error( 'global_widget', 'Ese es un widget global: se cambia en su plantilla' . ( $tpl ? ' (post_id ' . $tpl . ')' : '' ) . ', y el cambio se verá en todas las páginas que lo usan.' );
		}
		if ( 0 === strpos( $type, 'e-' ) ) {
			return self::error( 'atomic', 'Ese es un elemento del constructor nuevo: se cambia con elementor/manage-elements.' );
		}
		if ( class_exists( '\Elementor\Core\Frontend\Performance' ) && \Elementor\Core\Frontend\Performance::should_optimize_controls() ) {
			// En el frente el núcleo quita la pestaña de los controles: no se sabría cuáles son de diseño o avanzados.
			return self::error( 'unsafe_context', 'Aquí no se puede saber qué ajustes son de contenido. Usa la herramienta por el Asistente o el MCP del sitio.', 409 );
		}
		$allowed = (array) apply_filters( 'digitalisimo_ai_classic_content_fields', self::FIELDS );
		$wanted  = isset( $allowed[ $type ] ) && is_array( $allowed[ $type ] ) ? $allowed[ $type ] : array();
		if ( ! $wanted ) {
			return self::error( 'not_allowed', 'El widget «' . self::clip( $type ) . '» no es de los que se cambian aquí (sólo textos, enlaces e imágenes de los widgets de contenido; formularios, código y widgets de complementos, en el editor).' );
		}
		if ( array_key_exists( $type, $cache ) ) {
			return $cache[ $type ];
		}
		$plugin  = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$manager = $plugin && isset( $plugin->widgets_manager ) ? $plugin->widgets_manager : null;
		if ( ! $manager ) {
			return self::error( 'no_builder', 'El constructor de páginas no está activo en este sitio.', 503 );
		}
		$widget = $manager->get_widget_types( $type );
		if ( ! $widget ) {
			$cache[ $type ] = self::error( 'unknown_widget', 'El widget «' . self::clip( $type ) . '» no está disponible en este sitio (su complemento no está activo): no lo cambio.', 409 );
			return $cache[ $type ];
		}
		if ( is_a( $widget, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base' ) ) {
			$cache[ $type ] = self::error( 'atomic', 'Ese es un elemento del constructor nuevo: se cambia con elementor/manage-elements.' );
			return $cache[ $type ];
		}
		$all = array();
		foreach ( (array) $widget->get_controls() as $name => $control ) {
			if ( is_array( $control ) ) {
				$all[ (string) ( $control['name'] ?? $name ) ] = $control;
			}
		}
		if ( isset( $all['_css_classes'] ) && 'advanced' !== (string) ( $all['_css_classes']['tab'] ?? '' ) ) {
			$cache[ $type ] = self::error( 'unsafe_context', 'Los ajustes de ese widget no dicen a qué pestaña pertenecen: no cambio nada.', 409 );
			return $cache[ $type ];
		}
		$out = array();
		foreach ( $wanted as $spec ) {
			$spec = (string) $spec;
			if ( ! preg_match( '/^([A-Za-z0-9_\-]+)(?:\[\]\.([A-Za-z0-9_\-]+))?$/', $spec, $m ) || preg_match( self::SECRET, $spec ) ) {
				continue;
			}
			$control = $all[ $m[1] ] ?? null;
			if ( ! is_array( $control ) || 'content' !== (string) ( $control['tab'] ?? '' ) ) {
				continue;
			}
			if ( empty( $m[2] ) ) {
				if ( isset( self::TYPES[ (string) ( $control['type'] ?? '' ) ] ) ) {
					$out[ $spec ] = array( 'control' => $control, 'all' => $all );
				}
				continue;
			}
			if ( 'repeater' !== (string) ( $control['type'] ?? '' ) ) {
				continue;
			}
			foreach ( (array) ( $control['fields'] ?? array() ) as $fname => $field ) {
				if ( is_array( $field ) && (string) ( $field['name'] ?? $fname ) === $m[2] && isset( self::TYPES[ (string) ( $field['type'] ?? '' ) ] ) ) {
					$out[ $spec ] = array( 'control' => $field, 'list' => $control, 'all' => $all );
				}
			}
		}
		$cache[ $type ] = $out;
		return $out;
	}

	/**
	 * ¿Se ve ese control con estos valores? Como Controls_Stack::is_control_visible(): `condition` (clave, clave[sub],
	 * clave! y listas de valores) con los valores guardados o los de fábrica; `conditions` con la clase del núcleo o, si
	 * no está, no se ve (cerrado si no se sabe).
	 */
	private static function visible( array $control, array $values, array $all ) {
		foreach ( $all as $name => $c ) {
			if ( ! array_key_exists( $name, $values ) && array_key_exists( 'default', $c ) ) {
				$values[ $name ] = $c['default'];
			}
		}
		if ( ! empty( $control['conditions'] ) ) {
			if ( ! class_exists( '\Elementor\Conditions' ) || ! \Elementor\Conditions::check( $control['conditions'], $values ) ) {
				return false;
			}
		}
		foreach ( (array) ( $control['condition'] ?? array() ) as $ckey => $cval ) {
			if ( ! preg_match( '/^([a-z_\-0-9]+)(?:\[([a-z_]+)\])?(!?)$/i', (string) $ckey, $p ) ) {
				return false;
			}
			if ( ! isset( $values[ $p[1] ] ) ) {
				return false;
			}
			$have = $values[ $p[1] ];
			if ( '' !== $p[2] ) {
				if ( ! is_array( $have ) || ! array_key_exists( $p[2], $have ) ) {
					return false;
				}
				$have = $have[ $p[2] ];
			}
			$match = is_array( $cval ) ? ( is_array( $have ) ? (bool) array_intersect( $cval, $have ) : in_array( $have, $cval, false ) ) : ( is_array( $have ) ? in_array( $cval, $have, false ) : $have == $cval ); // phpcs:ignore Universal.Operators.StrictComparisons
			if ( '!' === $p[3] ? $match : ! $match ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lo que `read` muestra de un widget: clave => clase y valor, con los topes de lo que el Asistente recibe. `cut`: las
	 * claves que no se mostraron enteras (no se reemplazan enteras).
	 *
	 * @return array{rows: array, cut: array<string,bool>}
	 */
	private static function view( array $el, array $fields ) {
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$rows     = array();
		$cut      = array();
		$budget   = self::BUDGET;
		foreach ( $fields as $spec => $f ) {
			$type = (string) $f['control']['type'];
			$keys = array();
			if ( ! isset( $f['list'] ) ) {
				if ( self::visible( $f['control'], $settings, $f['all'] ) ) {
					$keys[ $spec ] = array( array_key_exists( $spec, $settings ) ? $settings[ $spec ] : ( $f['control']['default'] ?? '' ), isset( $settings['__dynamic__'][ $spec ] ) );
				}
			} else {
				list( $list, $field ) = explode( '[].', $spec );
				foreach ( self::items( $settings, $list, $f['list'] ) as $i => $item ) {
					if ( self::visible( $f['control'], $item + $settings, $f['all'] ) ) {
						$keys[ $list . '[' . $i . '].' . $field ] = array( $item[ $field ] ?? ( $f['control']['default'] ?? '' ), isset( $item['__dynamic__'][ $field ] ) );
					}
				}
			}
			foreach ( $keys as $key => $pair ) {
				$row   = array( 'tipo' => self::TYPES[ $type ] );
				$value = $pair[0];
				if ( is_string( $value ) ) {
					$room = max( 0, min( self::PER_KEY, $budget ) );
					$show = $value;
					if ( strlen( (string) wp_json_encode( $show ) ) > $room ) {
						$cut[ $key ] = true;
						$show        = self::fit( $value, $room );
						$row['recortado'] = true;
					}
					$row['valor'] = $show;
				} else {
					$row['valor'] = self::shown( $value );
				}
				if ( $pair[1] ) {
					$row['dato_dinamico'] = true;
				}
				$budget    -= strlen( (string) wp_json_encode( $row ) );
				$rows[ $key ] = $row;
			}
		}
		return array( 'rows' => $rows, 'cut' => $cut );
	}

	/** El principio de un texto que, como JSON, cabe en `$room` bytes. */
	private static function fit( $text, $room ) {
		$len = self::len( $text );
		while ( $len > 0 ) {
			$len  = (int) floor( $len * 0.8 );
			$part = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $len, 'UTF-8' ) : substr( $text, 0, $len );
			if ( strlen( (string) wp_json_encode( $part . '…' ) ) <= $room ) {
				return $part . '…';
			}
		}
		return '';
	}

	/** Un valor de enlace o imagen para leer: lo que importa. */
	private static function shown( $value ) {
		if ( is_array( $value ) ) {
			$keep = array_intersect_key( $value, array_flip( array( 'url', 'id', 'is_external', 'nofollow' ) ) );
			return array_map(
				function ( $v ) {
					return is_string( $v ) ? Digitalisimo_AI_Assistant_Tools::clip( $v, 500 ) : $v;
				},
				$keep
			);
		}
		return is_scalar( $value ) ? Digitalisimo_AI_Assistant_Tools::clip( (string) $value, 500 ) : '';
	}

	/** El primer texto de un widget, para reconocerlo en la lista. */
	private static function preview( array $el, array $fields ) {
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		foreach ( $fields as $spec => $f ) {
			if ( ! in_array( (string) $f['control']['type'], array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
				continue;
			}
			if ( isset( $f['list'] ) ) {
				list( $list, $field ) = explode( '[].', $spec );
				$value = self::items( $settings, $list, $f['list'] )[0][ $field ] ?? '';
			} else {
				$value = $settings[ $spec ] ?? ( $f['control']['default'] ?? '' );
			}
			$text = is_string( $value ) ? trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
			if ( '' !== $text ) {
				return Digitalisimo_AI_Assistant_Tools::clip( $text, 80 );
			}
		}
		return '';
	}

	/** «la página «X»», «el pie de página «X»», «la cabecera «X»»… */
	private static function where( $post ) {
		$title = '«' . self::clip( trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) ) . '»';
		if ( 'e-floating-buttons' === ( $post->post_type ?? '' ) ) {
			return 'los botones flotantes ' . $title;
		}
		if ( 'elementor_library' === ( $post->post_type ?? '' ) ) {
			$kind  = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			$words = array( 'header' => 'la cabecera', 'footer' => 'el pie de página', 'popup' => 'la ventana emergente', 'widget' => 'el widget global', 'loop-item' => 'la plantilla de listados', 'error-404' => 'la página de error', 'section' => 'la sección' );
			return ( $words[ $kind ] ?? 'la plantilla' ) . ' ' . $title;
		}
		$words = array( 'page' => 'la página', 'post' => 'la entrada', 'product' => 'el producto' );
		return ( $words[ $post->post_type ?? '' ] ?? 'la página' ) . ' ' . $title;
	}

	/**
	 * ¿Se ve en todo el sitio? Cabecera, pie, ventana emergente, plantillas del constructor de temas, widgets globales,
	 * botones flotantes y cualquier plantilla con condiciones de dónde se muestra.
	 */
	private static function sitewide( $post ) {
		$type = (string) ( $post->post_type ?? '' );
		if ( 'e-floating-buttons' === $type ) {
			return true;
		}
		if ( 'elementor_library' !== $type ) {
			return false;
		}
		$conditions = get_post_meta( $post->ID, '_elementor_conditions', true );
		return in_array( (string) get_post_meta( $post->ID, '_elementor_template_type', true ), self::SITEWIDE, true ) || ( is_array( $conditions ) && $conditions );
	}

	/** El candado del editor de WordPress: [usuario, vigente]. */
	private static function edit_lock( $post_id ) {
		$lock = explode( ':', (string) get_post_meta( (int) $post_id, '_edit_lock', true ) );
		$time = (int) ( $lock[0] ?? 0 );
		$user = (int) ( $lock[1] ?? 0 );
		$span = (int) apply_filters( 'wp_check_post_lock_window', 150 );
		return array( $user, $user > 0 && $time > time() - $span );
	}

	/** El nombre de quien tiene el documento abierto en el editor ahora (otra persona), o ''. */
	private static function locked_by( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		if ( ! $live || $user === (int) get_current_user_id() ) {
			return '';
		}
		$who = get_userdata( $user );
		return $who && '' !== (string) ( $who->display_name ?? '' ) ? (string) $who->display_name : 'Otra persona';
	}

	/** ¿La misma persona tiene ese documento abierto en el editor ahora? */
	private static function self_editing( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		return $live && $user === (int) get_current_user_id();
	}
}
