<?php
defined( 'ABSPATH' ) || exit;

/**
 * El contenido de los widgets clásicos del constructor (los de siempre: título, texto, botón, imagen, lista de íconos…)
 * desde el Asistente y el MCP. Las herramientas del constructor (`elementor/manage-elements`, `get-widget-schema`) sólo
 * editan los elementos nuevos (atómicos) y a los clásicos responden `elementor_v3_not_supported`; casi todos los sitios,
 * y todos los migrados, están hechos con clásicos: ni el MCP ni el Asistente podían cambiar un texto o un enlace de una
 * sección o del pie (caso real: dos enlaces de la lista de íconos de la plantilla del pie; y varios «no puedo cambiar
 * ese bloque» del Asistente).
 *
 * La Ability `digitalisimo-ia/classic-content` (Digitalisimo_AI_Change_Tool):
 *
 * - `read` (sólo lee): con `post_id`, los widgets clásicos del documento (página, entrada, plantilla, cabecera o pie)
 *   con su `element_id`; con `element_id`, los ajustes de CONTENIDO que se pueden cambiar de ese widget, cada uno con
 *   su clave (`title`, `link`, `icon_list[0].text`…), su clase y su valor.
 * - `update`: cambia esas claves de UN widget. Sólo claves que existen en los controles reales del widget
 *   (`widgets_manager->get_widget_types( $tipo )->get_controls()`), de la pestaña de contenido y de una clase admitida:
 *   texto (`text`, `textarea`, `wysiwyg`: pasan por wp_kses_post()), enlace (`url`: esc_url_raw() y sin protocolos
 *   peligrosos como javascript:), imagen (`media`: un adjunto de imagen de la biblioteca o una dirección) y los campos
 *   de esas clases dentro de un repetidor que ya existe (`icon_list[1].link`). Lo demás es un error que no toca nada.
 *   Si la clave venía de un dato dinámico, ese dato se quita (si no, el valor nuevo no se vería) y la tarjeta lo dice.
 * - `undo`: deja los ajustes de ese widget como estaban, si nadie lo cambió después.
 *
 * Guardar: sólo cambian los `settings` de ese widget dentro del `_elementor_data` guardado (los demás elementos quedan
 * byte por byte; no pasa por Document::save(), que reconstruye todo el árbol: tira los widgets de un complemento
 * apagado y, sin `unfiltered_html`, filtra el HTML de todos). Alrededor, lo mismo que hace el editor al guardar: los
 * avisos `elementor/document/before_save` y `after_save` (cuentas de uso, cachés), `elementor/db/before_save` (activa
 * sus revisiones), el texto plano del documento con su revisión (save_plain_text(), que copia el diseño a la revisión),
 * y se borran el CSS del documento y la caché de sus elementos. La copia para deshacer (los ajustes de antes de ese
 * widget) se guarda ANTES de escribir.
 *
 * Permiso: `edit_post` sobre ese documento (y el editor del constructor permitido para esa persona). No se cambia un
 * documento que otra persona tiene abierto en el editor. Una plantilla de cabecera, pie, ventana emergente o del
 * constructor de temas se ve en todo el sitio: la descripción lo dice y la tarjeta también. Un borrador que creó esta
 * conversación se ajusta sin tarjeta, como con las demás herramientas del constructor (filtro
 * `digitalisimo_ai_assistant_draft_editors`).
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
	const MAX_CHANGES = 20;
	const MAX_TEXT    = 20000;
	const MAX_LIST    = 150;
	/** Clase de control => cómo se llama en `read`. */
	const TYPES = array(
		'text'     => 'texto',
		'textarea' => 'texto',
		'wysiwyg'  => 'texto_con_formato',
		'url'      => 'enlace',
		'media'    => 'imagen',
	);
	/** Plantillas que se ven en todo el sitio (constructor de temas, ventanas emergentes y elementos globales). */
	const SITEWIDE = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'loop-item', 'popup', 'widget' );
	const BAD_SCHEMES = array( 'javascript', 'vbscript', 'data', 'file' );

	/** @var bool */
	private static $draft_hooked = false;

	public static function hooks() {
		parent::hooks();
		if ( ! self::$draft_hooked && function_exists( 'add_filter' ) ) {
			self::$draft_hooked = true;
			add_filter( 'digitalisimo_ai_assistant_draft_editors', array( __CLASS__, 'draft_editors' ) );
		}
	}

	/** Un borrador que creó esta conversación se ajusta sin tarjeta, como con manage-elements. */
	public static function draft_editors( $names ) {
		$names   = is_array( $names ) ? $names : array();
		$names[] = self::NAME;
		return array_values( array_unique( $names ) );
	}

	public static function definition() {
		return array(
			'label'               => 'Contenido de widgets clásicos del constructor',
			'description'         => 'Cambia textos, enlaces e imágenes de los widgets clásicos (título, texto, botón, imagen, lista de íconos…) de una página, entrada o plantilla del constructor, también la cabecera y el pie; elementor/manage-elements no puede con ellos. action read (sólo lee): con post_id lista sus widgets con su element_id; con element_id, las claves de contenido que se pueden cambiar de ese widget con su valor (p. ej. title, link, icon_list[0].text, icon_list[0].link). update: post_id, element_id y changes: [{key, value}] con claves que dio read; value es el texto nuevo, la dirección del enlace (o {url, is_external, nofollow}) o la imagen ({id} de la biblioteca o {url}). Sólo cambia ese widget y esas claves: nada de estilos ni de otros elementos; no agrega ni quita elementos de una lista. Rechaza claves que no existen y enlaces javascript:. Si la clave venía de un dato dinámico, queda fija. Una cabecera, un pie, una ventana emergente o una plantilla del constructor de temas se ve en TODO el sitio: dilo al proponerlo. La persona confirma en pantalla y se puede deshacer (undo con change_id o el último). Lee primero; si no sabes cuál es el widget, pregunta.',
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
							'required'             => array( 'key', 'value' ),
							'properties'           => array(
								'key'   => array( 'type' => 'string', 'maxLength' => 120 ),
								'value' => array( 'type' => array( 'string', 'object', 'integer' ) ),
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
			$el = self::find( $data, $id );
			if ( ! $el ) {
				return self::error( 'not_found', 'No encontré ese widget en ' . $out['donde'] . '. Lee la lista con action read y sólo post_id.', 404 );
			}
			$controls = self::controls_of( $el );
			if ( is_wp_error( $controls ) ) {
				return $controls;
			}
			$out['element_id'] = $id;
			$out['widget']     = (string) $el['widgetType'];
			$out['editables']  = self::editables( $el, $controls );
			if ( ! $out['editables'] ) {
				$out['nota'] = 'Ese widget no tiene textos, enlaces ni imágenes que se puedan cambiar aquí.';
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
					$controls = self::controls_of( $el );
					if ( is_wp_error( $controls ) ) {
						return;
					}
					$editables = self::editables( $el, $controls );
					if ( ! $editables ) {
						return;
					}
					++$total;
					if ( count( $rows ) < self::MAX_LIST ) {
						$rows[] = array_filter( array( 'element_id' => (string) $el['id'], 'widget' => (string) $el['widgetType'], 'texto' => self::preview( $editables ) ), 'strlen' );
					}
				}
			);
			$out['widgets'] = $rows;
			if ( $total > count( $rows ) ) {
				$out['nota'] = 'Hay ' . $total . ' widgets; se muestran los primeros ' . count( $rows ) . '.';
			} elseif ( ! $rows ) {
				$out['nota'] = 'Ese documento no tiene widgets clásicos con textos, enlaces o imágenes que se puedan cambiar aquí.';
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
		$data = self::data( $post->ID );
		$el   = self::find( $data, $id );
		if ( ! $el ) {
			return self::error( 'not_found', 'No encontré ese widget en ' . self::where( $post ) . '.', 404 );
		}
		$controls = self::controls_of( $el );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		$changes = is_array( $input['changes'] ?? null ) ? array_values( $input['changes'] ) : array();
		if ( ! $changes ) {
			return self::error( 'missing_changes', 'Falta changes: [{key, value}] con las claves que dio action read.' );
		}
		if ( count( $changes ) > self::MAX_CHANGES ) {
			return self::error( 'too_many', 'Son demasiados cambios a la vez (máximo ' . self::MAX_CHANGES . ').' );
		}
		$before   = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$after    = $before;
		$done     = array();
		$dynamics = array();
		foreach ( $changes as $change ) {
			$key = is_array( $change ) && is_string( $change['key'] ?? null ) ? trim( $change['key'] ) : '';
			if ( '' === $key || ! array_key_exists( 'value', (array) $change ) ) {
				return self::error( 'bad_change', 'Cada cambio lleva key (como la da read) y value.' );
			}
			$path = self::path( $key, $controls );
			if ( is_wp_error( $path ) ) {
				return $path;
			}
			if ( '' !== $path['field'] && ! isset( self::items( $after, $path['key'], $path['list'] )[ $path['index'] ] ) ) {
				return self::error( 'unknown_item', 'La lista «' . self::clip( $path['key'] ) . '» no tiene el elemento ' . $path['index'] . ' (empiezan en 0). Aquí no se agregan elementos: usa las claves que da action read.' );
			}
			$old   = self::value_at( $after, $path );
			$value = self::normalize( $path['control'], $change['value'], $old );
			if ( is_wp_error( $value ) ) {
				return new WP_Error( $value->get_error_code(), $key . ': ' . $value->get_error_message(), $value->get_error_data() );
			}
			if ( self::set_at( $after, $path, $value ) ) {
				$dynamics[] = $key;
			}
			$done[ $key ] = array( 'key' => $key, 'type' => (string) $path['control']['type'], 'before' => $old, 'after' => $value, 'path' => $path );
		}
		if ( wp_json_encode( $after ) === wp_json_encode( $before ) ) {
			return self::error( 'nothing', 'Ese widget ya tiene esos valores: no hay nada que cambiar.' );
		}
		return array(
			'post'     => $post,
			'element'  => $id,
			'widget'   => (string) $el['widgetType'],
			'before'   => $before,
			'after'    => $after,
			'changes'  => array_values( $done ),
			'dynamics' => array_values( array_unique( $dynamics ) ),
			'label'    => self::preview( self::editables( $el, $controls ) ),
		);
	}

	/**
	 * La clave como camino: `title` o `icon_list[1].link`, con su control. Sólo controles de la pestaña de contenido y de
	 * las clases de TYPES; en un repetidor, sólo elementos que ya existen.
	 *
	 * @return array|WP_Error `key`, `field` (o ''), `index` (o -1) y `control`.
	 */
	private static function path( $key, array $controls ) {
		if ( ! preg_match( '/^([A-Za-z0-9_\-]+)(?:\[(\d+)\]\.([A-Za-z0-9_\-]+))?$/', $key, $m ) ) {
			return self::error( 'bad_key', 'La clave «' . self::clip( $key ) . '» no tiene la forma de las que da read (p. ej. title o icon_list[0].link).' );
		}
		$control = $controls[ $m[1] ] ?? null;
		if ( ! is_array( $control ) ) {
			return self::error( 'unknown_key', 'Ese widget no tiene la clave «' . self::clip( $key ) . '». Usa las que da action read.' );
		}
		$tab = (string) ( $control['tab'] ?? 'content' );
		if ( 'content' !== $tab ) {
			return self::error( 'not_content', '«' . self::clip( $key ) . '» es un ajuste de diseño, no de contenido: aquí sólo se cambian textos, enlaces e imágenes.' );
		}
		$type = (string) ( $control['type'] ?? '' );
		if ( ! isset( $m[2] ) || '' === $m[2] ) {
			if ( ! isset( self::TYPES[ $type ] ) ) {
				return self::error( 'not_content', '«' . self::clip( $key ) . '» no es un texto, un enlace ni una imagen: aquí no se cambia.' );
			}
			return array( 'key' => $m[1], 'field' => '', 'index' => -1, 'control' => $control );
		}
		if ( 'repeater' !== $type ) {
			return self::error( 'unknown_key', '«' . self::clip( $m[1] ) . '» no es una lista: usa la clave sin [n].' );
		}
		$field = self::fields( $control )[ $m[3] ] ?? null;
		if ( ! is_array( $field ) ) {
			return self::error( 'unknown_key', 'Los elementos de «' . self::clip( $m[1] ) . '» no tienen la clave «' . self::clip( $m[3] ) . '». Usa las que da action read.' );
		}
		if ( ! isset( self::TYPES[ (string) ( $field['type'] ?? '' ) ] ) ) {
			return self::error( 'not_content', '«' . self::clip( $key ) . '» no es un texto, un enlace ni una imagen: aquí no se cambia.' );
		}
		return array( 'key' => $m[1], 'field' => $m[3], 'index' => (int) $m[2], 'control' => $field, 'list' => $control );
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
	 * @return bool|WP_Error true si quitó un dato dinámico.
	 */
	private static function set_at( array &$settings, array $path, $value ) {
		$had = false;
		if ( '' === $path['field'] ) {
			$settings[ $path['key'] ] = $value;
			if ( isset( $settings['__dynamic__'][ $path['key'] ] ) ) {
				unset( $settings['__dynamic__'][ $path['key'] ] );
				$had = true;
				if ( ! $settings['__dynamic__'] ) {
					unset( $settings['__dynamic__'] );
				}
			}
			return $had;
		}
		$items = self::items( $settings, $path['key'], $path['list'] );
		$item  = $items[ $path['index'] ];
		$item[ $path['field'] ] = $value;
		if ( isset( $item['__dynamic__'][ $path['field'] ] ) ) {
			unset( $item['__dynamic__'][ $path['field'] ] );
			$had = true;
			if ( ! $item['__dynamic__'] ) {
				unset( $item['__dynamic__'] );
			}
		}
		$items[ $path['index'] ] = $item;
		$settings[ $path['key'] ] = $items;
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

	/**
	 * El valor nuevo, limpio, en la forma que guarda el constructor para esa clase de control.
	 *
	 * @return mixed|WP_Error
	 */
	private static function normalize( array $control, $value, $old ) {
		$type = (string) ( $control['type'] ?? '' );
		if ( in_array( $type, array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
			if ( ! is_scalar( $value ) ) {
				return self::error( 'bad_value', 'el valor es un texto.' );
			}
			$text = (string) $value;
			if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text ) ) > self::MAX_TEXT ) {
				return self::error( 'too_long', 'el texto es demasiado largo.' );
			}
			// Nada de scripts ni atributos peligrosos, aunque quien lo pida pueda publicar HTML sin filtrar.
			return (string) wp_kses_post( $text );
		}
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
				if ( function_exists( 'current_user_can' ) && ! current_user_can( 'read_post', $att->ID ) ) {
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
		// La copia para deshacer, ANTES de escribir: sólo los ajustes de ese widget.
		$id   = self::add( array( 'post' => (int) $post->ID, 'element' => $plan['element'], 'widget' => $plan['widget'], 'before' => $plan['before'], 'after' => $plan['after'], 'where' => self::where( $post ), 'keys' => array_column( $plan['changes'], 'key' ) ) );
		$done = self::write( (int) $post->ID, $plan['element'], $plan['before'], $plan['after'] );
		if ( is_wp_error( $done ) ) {
			$el = self::find( self::data( $post->ID ), $plan['element'] );
			if ( ! $el || wp_json_encode( $el['settings'] ?? array() ) === wp_json_encode( $plan['before'] ) ) {
				self::drop( $id );
			}
			return $done;
		}
		// Cómo quedó de verdad (por si un complemento lo retocó al guardar): con eso se comprueba al deshacer.
		self::update_entry( $id, array( 'after' => $done ) );
		$out = array(
			'ok'         => true,
			'change_id'  => $id,
			'donde'      => self::where( $post ),
			'element_id' => $plan['element'],
			'cambios'    => array_map(
				function ( $c ) {
					return array( 'key' => $c['key'], 'antes' => self::shown( $c['before'] ), 'ahora' => self::shown( $c['after'] ) );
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
		return $out;
	}

	protected static function undo_check( array $entry ) {
		$post = get_post( (int) ( $entry['post'] ?? 0 ) );
		if ( ! $post || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede editar ese documento, o ya no existe.' );
		}
		$lock = self::locked_by( $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierto ' . self::where( $post ) . ' en el editor ahora: inténtalo cuando lo cierre.', 409 );
		}
		$el = self::find( self::data( $post->ID ), (string) $entry['element'] );
		if ( ! $el ) {
			return self::error( 'gone', 'Ese widget ya no está en ' . (string) $entry['where'] . '.', 409 );
		}
		if ( wp_json_encode( $el['settings'] ?? array() ) !== wp_json_encode( $entry['after'] ) ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ese widget: no lo deshago para no borrar ese cambio.', 409 );
		}
		return array();
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$done  = self::write( (int) $entry['post'], (string) $entry['element'], (array) $entry['after'], (array) $entry['before'] );
		return is_wp_error( $done ) ? $done : array( 'ok' => true, 'donde' => (string) $entry['where'], 'nota' => 'Quedó como estaba antes de ese cambio.' );
	}

	/**
	 * Cambia los ajustes de ese widget, y sólo los suyos, si siguen siendo `$expect`; guarda como el editor (revisión,
	 * texto plano, CSS y caché de elementos) y devuelve los ajustes como quedaron guardados.
	 *
	 * @return array|WP_Error
	 */
	private static function write( $post_id, $element, array $expect, array $want ) {
		$data = self::data( $post_id );
		$el   = self::find( $data, $element );
		if ( ! $el ) {
			return self::error( 'save_failed', 'No encontré ese widget al guardar. No cambié nada.', 409 );
		}
		if ( wp_json_encode( $el['settings'] ?? array() ) !== wp_json_encode( $expect ) ) {
			return self::error( 'changed_since', 'Ese widget cambió mientras tanto. No cambié nada: léelo otra vez.', 409 );
		}
		if ( ! self::replace( $data, $element, $want ) ) {
			return self::error( 'save_failed', 'No encontré ese widget al guardar. No cambié nada.', 409 );
		}
		$doc = self::builder_document( $post_id );
		if ( $doc ) {
			// Lo mismo que avisa el editor antes de guardar (p. ej. el registro de uso de widgets quita el de antes).
			try {
				$doc->set_is_saving( true );
				do_action( 'elementor/document/before_save', $doc, array( 'elements' => $data ) );
			} catch ( \Throwable $e ) {
				$doc->set_is_saving( false );
				return self::error( 'save_failed', 'El constructor no dejó guardar ese documento (' . self::clip( $e->getMessage(), 120 ) . '). No cambié nada.', 409 );
			}
		}
		update_post_meta( $post_id, self::DATA, wp_slash( wp_json_encode( $data ) ) );
		self::after_save( $post_id, $doc, $data );
		$now = self::find( self::data( $post_id ), $element );
		if ( ! $now || wp_json_encode( $now['settings'] ?? array() ) !== wp_json_encode( $want ) ) {
			return self::error( 'save_failed', 'No pude confirmar que se guardó. Revisa la página antes de repetir.', 500 );
		}
		return is_array( $now['settings'] ?? null ) ? $now['settings'] : array();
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
		$old = self::clip( (string) $c['before'], 80 );
		return ( '' !== $old ? '«' . $old . '»' : 'el texto vacío' ) . ' por «' . self::clip( (string) $c['after'], 120 ) . '»';
	}

	/** Cómo se reconoce lo que se cambia: el texto de su elemento de la lista o el del widget. */
	private static function item_label( array $settings, array $path, $fallback ) {
		if ( '' !== $path['field'] ) {
			$item = self::items( $settings, $path['key'], $path['list'] )[ $path['index'] ] ?? array();
			foreach ( self::fields( $path['list'] ) as $name => $field ) {
				if ( in_array( (string) ( $field['type'] ?? '' ), array( 'text', 'textarea', 'wysiwyg' ), true ) && is_string( $item[ $name ] ?? null ) && '' !== trim( wp_strip_all_tags( $item[ $name ] ) ) ) {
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

	/** Cambia sólo los `settings` de ese elemento; el resto del árbol queda igual. */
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
	 * Los controles de un widget clásico, por nombre, o el error en llano (no es un widget, es atómico, su tipo no está
	 * registrado o el constructor no está activo).
	 *
	 * @return array|WP_Error
	 */
	private static function controls_of( array $el ) {
		static $cache = array();
		if ( 'widget' !== ( $el['elType'] ?? '' ) ) {
			return self::error( 'not_widget', 'Ese elemento es un contenedor o una sección, no un widget: aquí sólo se cambia el contenido de los widgets.' );
		}
		$type = (string) ( $el['widgetType'] ?? '' );
		if ( 'global' === $type ) {
			$tpl = (int) ( $el['templateID'] ?? 0 );
			return self::error( 'global_widget', 'Ese es un widget global: se cambia en su plantilla' . ( $tpl ? ' (post_id ' . $tpl . ')' : '' ) . ', y el cambio se verá en todas las páginas que lo usan.' );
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
		if ( 0 === strpos( $type, 'e-' ) || is_a( $widget, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base' ) ) {
			$cache[ $type ] = self::error( 'atomic', 'Ese es un elemento del constructor nuevo: se cambia con elementor/manage-elements.' );
			return $cache[ $type ];
		}
		$out = array();
		foreach ( (array) $widget->get_controls() as $name => $control ) {
			if ( is_array( $control ) ) {
				$out[ (string) ( $control['name'] ?? $name ) ] = $control;
			}
		}
		$cache[ $type ] = $out;
		return $out;
	}

	/** Los campos de un repetidor, por nombre. */
	private static function fields( array $control ) {
		$out = array();
		foreach ( (array) ( $control['fields'] ?? array() ) as $name => $field ) {
			if ( is_array( $field ) ) {
				$out[ (string) ( $field['name'] ?? $name ) ] = $field;
			}
		}
		return $out;
	}

	/** Lo que se puede cambiar de un widget: clave => clase y valor (los repetidores, elemento por elemento). */
	private static function editables( array $el, array $controls ) {
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$dynamic  = is_array( $settings['__dynamic__'] ?? null ) ? $settings['__dynamic__'] : array();
		$out      = array();
		foreach ( $controls as $name => $control ) {
			if ( 'content' !== (string) ( $control['tab'] ?? 'content' ) ) {
				continue;
			}
			$type = (string) ( $control['type'] ?? '' );
			if ( isset( self::TYPES[ $type ] ) ) {
				$path         = array( 'key' => $name, 'field' => '', 'index' => -1, 'control' => $control );
				$out[ $name ] = self::described( $type, self::value_at( $settings, $path ), isset( $dynamic[ $name ] ) );
				continue;
			}
			if ( 'repeater' !== $type ) {
				continue;
			}
			$fields = array_filter(
				self::fields( $control ),
				function ( $f ) {
					return isset( self::TYPES[ (string) ( $f['type'] ?? '' ) ] );
				}
			);
			if ( ! $fields ) {
				continue;
			}
			foreach ( self::items( $settings, $name, $control ) as $i => $item ) {
				$dyn = is_array( $item['__dynamic__'] ?? null ) ? $item['__dynamic__'] : array();
				foreach ( $fields as $field => $f ) {
					$out[ $name . '[' . $i . '].' . $field ] = self::described( (string) $f['type'], $item[ $field ] ?? ( $f['default'] ?? '' ), isset( $dyn[ $field ] ) );
				}
			}
		}
		return $out;
	}

	private static function described( $type, $value, $dynamic ) {
		$row = array( 'tipo' => self::TYPES[ $type ], 'valor' => self::shown( $value ) );
		if ( is_string( $value ) && ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) ) > self::MAX_TEXT ) {
			// Un texto recortado no se manda de vuelta entero: se perdería lo que no se leyó.
			$row['recortado'] = 'Es más largo de lo que se muestra: no lo reemplaces entero.';
		}
		if ( $dynamic ) {
			$row['dato_dinamico'] = true;
		}
		return $row;
	}

	/** Un valor para leer: el texto recortado o, de un enlace o una imagen, lo que importa. */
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
		return is_scalar( $value ) ? Digitalisimo_AI_Assistant_Tools::clip( (string) $value, self::MAX_TEXT ) : '';
	}

	/** El primer texto de un widget, para reconocerlo en la lista. */
	private static function preview( array $editables ) {
		foreach ( $editables as $row ) {
			if ( in_array( $row['tipo'], array( 'texto', 'texto_con_formato' ), true ) && is_string( $row['valor'] ) ) {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $row['valor'] ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' !== $text ) {
					return Digitalisimo_AI_Assistant_Tools::clip( $text, 80 );
				}
			}
		}
		return '';
	}

	/** «la página «X»», «el pie de página «X»», «la cabecera «X»»… */
	private static function where( $post ) {
		$title = '«' . self::clip( trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) ) . '»';
		if ( 'elementor_library' === ( $post->post_type ?? '' ) ) {
			$kind  = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			$words = array( 'header' => 'la cabecera', 'footer' => 'el pie de página', 'popup' => 'la ventana emergente', 'widget' => 'el widget global', 'loop-item' => 'la plantilla de listados', 'error-404' => 'la página de error' );
			return ( $words[ $kind ] ?? 'la plantilla' ) . ' ' . $title;
		}
		$words = array( 'page' => 'la página', 'post' => 'la entrada', 'product' => 'el producto' );
		return ( $words[ $post->post_type ?? '' ] ?? 'la página' ) . ' ' . $title;
	}

	/** ¿Se ve en todo el sitio (cabecera, pie, ventana emergente, plantilla del constructor de temas, widget global)? */
	private static function sitewide( $post ) {
		return 'elementor_library' === ( $post->post_type ?? '' ) && in_array( (string) get_post_meta( $post->ID, '_elementor_template_type', true ), self::SITEWIDE, true );
	}

	/** El nombre de quien tiene el documento abierto en el editor ahora (otra persona), o ''. */
	private static function locked_by( $post_id ) {
		$lock = explode( ':', (string) get_post_meta( (int) $post_id, '_edit_lock', true ) );
		$time = (int) ( $lock[0] ?? 0 );
		$user = (int) ( $lock[1] ?? 0 );
		$span = (int) apply_filters( 'wp_check_post_lock_window', 150 );
		if ( ! $user || $user === (int) get_current_user_id() || $time <= time() - $span ) {
			return '';
		}
		$who = get_userdata( $user );
		return $who && '' !== (string) ( $who->display_name ?? '' ) ? (string) $who->display_name : 'Otra persona';
	}
}

