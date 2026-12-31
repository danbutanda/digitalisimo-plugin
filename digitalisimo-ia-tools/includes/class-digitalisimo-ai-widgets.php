<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-sealed-tool.php';

/**
 * Las áreas de widgets del tema (barras laterales, pie) desde el Asistente y el MCP (pedido del dueño del 2026-12-04;
 * mandato del 2026-12-27: todo lo que la pantalla de Widgets deja hacer). La Ability `digitalisimo-ia/widgets`
 * (Digitalisimo_AI_Sealed_Tool: la tarjeta va sellada y cada cambio, con su candado):
 *
 * - `list` (sólo lee): cada área con sus bloques, en llano (qué es y su título o el inicio de su texto), y los
 *   inactivos (guardados con sus ajustes, sin verse en el sitio).
 * - `options` (sólo lee): los tipos de bloque que se pueden agregar en este sitio (texto, HTML, bloques del editor tal
 *   cual y cualquier widget registrado) y, con `widget`, cómo está uno: su contenido o sus ajustes y las claves que
 *   admite. El detalle va aquí y no en la descripción, que viaja en cada petición.
 * - `add`: un bloque de texto o de HTML simple (pasa por wp_kses_post(): nada de scripts), marcado de bloques tal cual
 *   (`kind` block: debe volver a salir idéntico de parse_blocks() y serialize_blocks(), con bloques registrados) o
 *   cualquier widget registrado con sus ajustes (`settings`), que pasan por el `update()` del propio widget. Con el
 *   editor de bloques de widgets (WordPress 5.8 en adelante) el texto se guarda como bloque; con el clásico, como el
 *   widget «Texto» o «HTML personalizado».
 * - `edit`: el contenido de un bloque del editor (`content`) o los ajustes de un widget (`settings`, y `title`). Sólo
 *   claves que el widget ya tiene o declara, nunca una que guarde una clave secreta; lo que no se conoce se rechaza
 *   diciendo lo que vale; lo igual a lo de hoy no cuenta; si al guardarlo el widget cambiaría algo que no se pidió, no
 *   se escribe; y la tarjeta sale de la diferencia real entre el bloque de hoy y el que quedaría.
 * - `remove` (cambio importante, sin casilla: se puede deshacer): quita un bloque; su contenido se guarda para deshacer.
 * - `move`: a otro lugar de su área, a otra área o a los inactivos (y de vuelta).
 * - `undo`: deja las áreas y los bloques que tocó un cambio como estaban, si nadie los cambió después.
 *
 * Antes de confirmar sólo corre el `update()` de los widgets de WordPress (sin conexiones y si nadie se metió en él): el
 * de un complemento puede llamar a su servicio o guardar cosas suyas, así que corre hasta que la persona dice que sí; la
 * tarjeta lo dice y, si no deja los ajustes como se pidieron, no se guarda nada. Un ajuste con código pide la casilla.
 *
 * Capacidad: `edit_theme_options`, como la pantalla de Widgets. Se escriben `sidebars_widgets` y `widget_<tipo>` (lo
 * mismo que wp_set_sidebars_widgets()).
 */
final class Digitalisimo_AI_Widgets extends Digitalisimo_AI_Sealed_Tool {
	const NAME        = 'digitalisimo-ia/widgets';
	const CHANGES     = 'digitalisimo_ai_widgets_changes';
	const ERR         = 'digitalisimo_ia_widgets_';
	const ACTIONS     = array( 'add', 'edit', 'remove', 'move', 'undo' );
	const READS       = array( 'list', 'options' );
	const DESTRUCTIVE = array( 'remove' );
	const WHAT        = 'widgets';
	const CAP         = 'edit_theme_options';
	const INACTIVE    = 'wp_inactive_widgets';
	/** Lo único que la herramienta recibe; cualquier otra cosa se rechaza diciendo esto. */
	const PARAMS = array( 'action', 'area', 'widget', 'kind', 'title', 'content', 'position', 'settings', 'change_id' );
	/** Cómo se puede pedir el área de los inactivos (sin acentos ni mayúsculas). */
	const INACTIVE_WORDS = array( 'inactivos', 'inactivo', 'inactive', 'bloques inactivos', 'widgets inactivos', 'wp_inactive_widgets', 'wp inactive widgets', 'sin usar', 'guardados' );
	/** Tope de lo que cabe en los ajustes de un widget (bytes de su JSON) y en el contenido que devuelve options. */
	const MAX_SETTINGS = 20000;
	const MAX_SHOWN    = 6000;
	/** Cómo se dice cada widget clásico y cada bloque. */
	const WORDS = array(
		'text'            => 'texto',
		'custom_html'     => 'HTML',
		'media_image'     => 'imagen',
		'media_video'     => 'video',
		'media_gallery'   => 'galería',
		'recent-posts'    => 'entradas recientes',
		'recent-comments' => 'comentarios recientes',
		'search'          => 'buscador',
		'categories'      => 'categorías',
		'archives'        => 'archivo de entradas',
		'nav_menu'        => 'menú',
		'pages'           => 'lista de páginas',
		'calendar'        => 'calendario',
		'tag_cloud'       => 'nube de etiquetas',
		'meta'            => 'enlaces para entrar',
		'rss'             => 'noticias de otro sitio',
		'paragraph'       => 'texto',
		'html'            => 'HTML',
		'heading'         => 'texto',
		'image'           => 'imagen',
		'latest-posts'    => 'entradas recientes',
		'latest-comments' => 'comentarios recientes',
		'social-links'    => 'redes sociales',
		'navigation'      => 'menú',
		'page-list'       => 'lista de páginas',
		'tag-cloud'       => 'nube de etiquetas',
		'group'           => 'grupo',
		'shortcode'       => 'código corto',
	);
	/** Cómo se dicen en la tarjeta los ajustes más comunes de los widgets de WordPress; los demás, por su nombre. */
	const SETTING_WORDS = array(
		'title'        => 'el título',
		'text'         => 'el texto',
		'content'      => 'el contenido',
		'number'       => 'cuántos muestra',
		'show_date'    => 'mostrar la fecha',
		'count'        => 'mostrar cuántas hay',
		'dropdown'     => 'verse como lista desplegable',
		'hierarchical' => 'mostrar la jerarquía',
		'nav_menu'     => 'el menú que muestra',
		'url'          => 'la dirección',
		'sortby'       => 'el orden',
		'exclude'      => 'lo que deja fuera',
	);

	/** @var array<string,array> Lo que cada tipo de widget devuelve al guardarlo vacío (sus claves), una vez por carga. */
	private static $probes = array();

	public static function definition() {
		return array(
			'label'               => 'Widgets de barras laterales y pie',
			'description'         => 'Los bloques (widgets) de barras laterales y pie. action list (sólo lee): cada área y sus bloques. options (sólo lee): kind y settings que valen; con widget, cómo está. add (area; kind text, html u otro de options; title; content: texto o HTML sin scripts; position 1 = primero), edit (widget; settings, o title y content), remove (widget, y area si hace falta), move (widget a area o a inactivos; position) y undo (change_id o el último). Si coincide con varios no cambia nada: pregunta cuál. La persona confirma y se puede deshacer. Sin áreas, cabecera y pie son del constructor: dilo.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'area'      => array( 'type' => 'string', 'maxLength' => 200 ),
					'widget'    => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Su título o un pedazo de su texto.' ),
					'kind'      => array( 'type' => 'string', 'maxLength' => 80 ),
					'title'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'content'   => array( 'type' => 'string', 'maxLength' => 5000 ),
					'position'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'settings'  => array( 'type' => 'object' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
					'seal'      => array( 'type' => 'string', 'maxLength' => 64 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function can( $action, array $input ) {
		if ( ! current_user_can( self::CAP ) ) {
			return in_array( $action, self::READS, true ) ? false : self::forbidden( 'Tu usuario no puede cambiar los widgets del sitio (eso lo puede hacer quien administra el sitio).' );
		}
		return true;
	}

	protected static function read( $action, array $input ) {
		if ( 'options' === $action ) {
			return self::options_out( $input );
		}
		$areas = self::areas();
		if ( ! $areas ) {
			return array( 'areas' => array(), 'nota' => self::NO_AREAS );
		}
		$all  = self::sidebars();
		$rows = function ( $id ) use ( $all ) {
			$out = array();
			foreach ( (array) ( $all[ $id ] ?? array() ) as $wid ) {
				$d     = self::describe( (string) $wid );
				$out[] = array_filter( array( 'tipo' => $d['type'], 'titulo' => $d['title'], 'texto' => $d['text'] ), 'strlen' );
			}
			return $out;
		};
		$out = array( 'areas' => array() );
		foreach ( $areas as $id => $name ) {
			$out['areas'][] = array( 'area' => $name, 'bloques' => $rows( $id ) );
		}
		$idle = $rows( self::INACTIVE );
		if ( $idle ) {
			// Guardados con sus ajustes, sin verse en el sitio (el área «Widgets inactivos» de la pantalla de Widgets).
			$out['inactivos'] = $idle;
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	const NO_AREAS = 'Tu tema no tiene barras laterales ni pie con widgets: esas partes de tu sitio se arman con el constructor de páginas, en su diseño.';

	/** Lo que `options` le explica al modelo: qué se puede agregar, o cómo está un bloque y con qué se cambia. */
	private static function options_out( array $input ) {
		$areas = self::areas();
		if ( '' !== self::clean( $input['widget'] ?? '' ) ) {
			$found = self::find_widget( $input['widget'], $input['area'] ?? '', $areas, self::sidebars() );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			list( $wid, $from ) = $found;
			list( $base )       = self::split( $wid );
			$inst               = self::instance( $wid );
			$out                = array( 'bloque' => self::describe( $wid )['label'], 'area' => self::INACTIVE === $from ? 'inactivos' : (string) $areas[ $from ], 'kind' => $base );
			if ( 'block' === $base ) {
				$content        = Digitalisimo_AI_Content_Secrets::text( $inst['content'] ?? '' );
				$out['content'] = strlen( $content ) > self::MAX_SHOWN ? substr( $content, 0, self::MAX_SHOWN ) . ' […recortado: es más largo]' : $content;
				$out['como']    = 'Se cambia con edit y content: el marcado de bloques completo como debe quedar (cada bloque abre y cierra; sólo bloques que este sitio tiene), o un texto simple (title opcional; kind html para HTML sin scripts). Si se recortó, no lo reemplaces a ciegas.';
				return $out;
			}
			$widget          = self::factory()[ $base ] ?? null;
			$out['settings'] = self::masked( is_array( $inst ) ? $inst : array() );
			if ( ! $widget ) {
				$out['como'] = 'Es de un complemento que ya no está activo: se puede mover o quitar, no cambiar.';
				return $out;
			}
			$out['claves'] = self::valid_keys( $widget, $base, is_array( $inst ) ? $inst : array() );
			$out['como']   = 'Se cambia con edit y settings: sólo las claves que cambian, de las de «claves» (title también va suelto). El propio bloque revisa cada valor al guardarlo: la tarjeta dice cómo queda de verdad.';
			return $out;
		}
		$block = self::block_editor();
		$kinds = array(
			array( 'kind' => 'text', 'que' => 'un texto (title opcional y content)' ),
			array( 'kind' => 'html', 'que' => 'HTML simple sin scripts (title opcional y content)' ),
		);
		if ( $block ) {
			$kinds[] = array( 'kind' => 'block', 'que' => 'bloques del editor tal cual: en content va su marcado completo' );
		}
		$wanted = self::clean( $input['kind'] ?? '' );
		foreach ( self::factory() as $base => $widget ) {
			if ( 'block' === $base ) {
				continue;
			}
			$row = array( 'kind' => $base, 'que' => trim( wp_strip_all_tags( (string) ( $widget->name ?? $base ) ) ) );
			if ( '' !== $wanted && in_array( self::norm( $wanted ), array( self::norm( $base ), self::norm( $row['que'] ) ), true ) ) {
				// Pedido un tipo: sus ajustes de fábrica y las claves que admite.
				$row['settings'] = self::masked( self::core( $widget ) ? self::probe( $widget, $base ) : array() );
				$row['claves']   = self::valid_keys( $widget, $base, array() );
			}
			$kinds[] = $row;
		}
		return array(
			'se_puede_agregar' => $kinds,
			'areas'            => array_merge( array_values( $areas ), array( 'inactivos' ) ),
			'como'             => 'add con kind y area. text y html llevan title y content. ' . ( $block ? 'block lleva en content el marcado de bloques completo: tiene que estar bien formado y con bloques que este sitio tiene; de un bloque de otro complemento no se puede comprobar que sus datos sean los que espera. ' : '' ) . 'Los demás son los widgets de este sitio: sus ajustes van en settings, un objeto como {"number": 3}; options con kind dice las claves de ese tipo y, con widget, cómo está uno que ya existe. Lo que el propio bloque no acepta se dice y no se guarda. inactivos es donde quedan guardados sin verse; move los lleva y los trae.',
		);
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		$extra  = array_values( array_diff( array_map( 'strval', array_keys( $input ) ), self::PARAMS ) );
		if ( $extra ) {
			return self::error( 'unknown_param', 'No conozco «' . self::clip( $extra[0] ) . '» en los widgets. Valen: ' . implode( ', ', array_diff( self::PARAMS, array( 'action' ) ) ) . '.' );
		}
		if ( isset( $input['settings'] ) && array() !== $input['settings'] && ! in_array( $action, array( 'add', 'edit' ), true ) ) {
			return self::error( 'settings_where', 'settings sólo va con add y con edit.' );
		}
		if ( Digitalisimo_AI_Content_Secrets::masked( array( $input['title'] ?? '', $input['content'] ?? '', $input['settings'] ?? '' ) ) ) {
			return self::error( 'masked', Digitalisimo_AI_Content_Secrets::MASKED );
		}
		$areas = self::areas();
		if ( ! $areas ) {
			return self::error( 'no_areas', self::NO_AREAS );
		}
		$all  = self::sidebars();
		$plan = array( 'action' => $action, 'areas' => array(), 'instances' => array() );
		if ( 'add' === $action ) {
			return self::plan_add( $plan, $input, $areas, $all );
		}
		// Al mover, `area` es a dónde va: el bloque se busca en todas.
		$found = self::find_widget( $input['widget'] ?? '', 'move' === $action ? '' : ( $input['area'] ?? '' ), $areas, $all );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $wid, $from ) = $found;
		$plan['widget'] = $wid;
		$plan['from']   = $from;
		$list           = array_values( (array) $all[ $from ] );
		$without        = array_values( array_diff( $list, array( $wid ) ) );
		if ( 'edit' === $action ) {
			return self::plan_edit( $plan, $input );
		}
		if ( 'remove' === $action ) {
			$plan['areas'][ $from ]   = array( $list, $without );
			$plan['instances'][ $wid ] = array( self::instance( $wid ), null );
			return $plan;
		}
		if ( 'move' === $action ) {
			$to = '' !== self::clean( $input['area'] ?? '' ) ? self::find_area( $input['area'], $areas ) : $from;
			if ( is_wp_error( $to ) ) {
				return $to;
			}
			if ( $to === $from ) {
				if ( empty( $input['position'] ) ) {
					return self::INACTIVE === $from ? self::error( 'nothing', 'Ese bloque ya está entre los inactivos.' ) : self::error( 'missing_place', 'Falta a dónde moverlo: el área (area) o el lugar (position).' );
				}
				$after = self::put( $without, $wid, (int) $input['position'] );
				if ( $after === $list ) {
					return self::error( 'nothing', 'Ese bloque ya está ahí.' );
				}
				$plan['areas'][ $from ] = array( $list, $after );
			} else {
				$target                 = array_values( (array) ( $all[ $to ] ?? array() ) );
				$plan['areas'][ $from ] = array( $list, $without );
				$plan['areas'][ $to ]   = array( $target, self::put( $target, $wid, (int) ( $input['position'] ?? 0 ) ) );
			}
			$plan['area'] = $to;
			return $plan;
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	/** Agregar: un texto, HTML simple, bloques del editor tal cual o un widget registrado con sus ajustes. */
	private static function plan_add( array $plan, array $input, array $areas, array $all ) {
		$area = self::find_area( $input['area'] ?? '', $areas );
		if ( is_wp_error( $area ) ) {
			return $area;
		}
		$kind = self::kind( $input['kind'] ?? '' );
		if ( is_wp_error( $kind ) ) {
			return $kind;
		}
		$title   = self::clean( $input['title'] ?? '' );
		$content = trim( (string) ( $input['content'] ?? '' ) );
		$set     = self::settings( $input['settings'] ?? null );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		if ( 'text' === $kind || 'html' === $kind ) {
			if ( $set ) {
				return self::error( 'settings_where', 'Un bloque de texto o de HTML no lleva settings: van title y content. settings es para los widgets de options.' );
			}
			$content = 'html' === $kind ? trim( (string) wp_kses_post( $content ) ) : trim( sanitize_textarea_field( $content ) );
			if ( '' === $content ) {
				return self::error( 'missing_content', 'Falta el texto del bloque.' );
			}
			list( $base, $instance ) = self::build( $kind, $title, $content );
		} elseif ( 'block' === $kind ) {
			if ( $set || '' !== $title ) {
				return self::error( 'block_params', 'Con kind block sólo va content, con el marcado de bloques completo (el título, si lleva, es un bloque de encabezado dentro).' );
			}
			$content = self::block_markup( $content );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$base     = 'block';
			$instance = array( 'content' => $content );
		} else {
			if ( '' !== $content ) {
				return self::error( 'content_where', 'Ese bloque no lleva content: sus datos van en settings (options con kind dice cuáles).' );
			}
			$widget = self::factory()[ $kind ];
			$base   = $kind;
			$set    = self::with_title( $set, $title );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
			$instance = self::updated( $widget, $base, $set, array() );
			if ( is_wp_error( $instance ) ) {
				return $instance;
			}
			$plan['altered'] = self::altered( $set, $instance );
			$plan['pending'] = self::pending( $widget, $base, $set, array(), $set );
		}
		$id   = $base . '-' . self::next_number( $base );
		$list = array_values( (array) ( $all[ $area ] ?? array() ) );
		$plan['areas'][ $area ]   = array( $list, self::put( $list, $id, (int) ( $input['position'] ?? 0 ) ) );
		$plan['instances'][ $id ] = array( null, $instance );
		return $plan + array( 'widget' => $id, 'area' => $area, 'kind' => $kind, 'title' => $title, 'content' => $content );
	}

	/**
	 * Cambiar un bloque que ya está: el contenido de uno del editor de bloques, o los ajustes de un widget. El plan lleva
	 * la diferencia real entre el bloque de hoy y el que quedaría (de ella sale la tarjeta); si esa diferencia trae algo
	 * que no se pidió, no hay plan.
	 */
	private static function plan_edit( array $plan, array $input ) {
		$wid = $plan['widget'];
		$old = self::instance( $wid );
		list( $base ) = self::split( $wid );
		if ( ! is_array( $old ) ) {
			return self::error( 'no_data', 'No encontré los datos de ese bloque: no puedo cambiarlo desde aquí.' );
		}
		if ( ! empty( $input['position'] ) ) {
			return self::error( 'edit_params', 'edit no cambia el lugar: eso es move.' );
		}
		$title   = self::clean( $input['title'] ?? '' );
		$content = trim( (string) ( $input['content'] ?? '' ) );
		$kind    = self::norm( $input['kind'] ?? '' );
		$set     = self::settings( $input['settings'] ?? null );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$new = $old;
		if ( 'block' === $base ) {
			if ( $set ) {
				return self::error( 'settings_where', 'Ese bloque es del editor de bloques: se cambia con content (options con widget da el de hoy), no con settings.' );
			}
			if ( '' === $content ) {
				return self::error( 'missing_content', 'Falta el contenido nuevo (content). options con widget te da el de hoy.' );
			}
			if ( false !== strpos( $content, '<!-- wp:' ) ) {
				if ( '' !== $title || ! in_array( $kind, array( '', 'block', 'bloque' ), true ) ) {
					return self::error( 'block_params', 'Con marcado de bloques sólo va content (el título, si lleva, es un bloque de encabezado dentro).' );
				}
				$markup = self::block_markup( $content );
				if ( is_wp_error( $markup ) ) {
					return $markup;
				}
			} else {
				if ( ! in_array( $kind, array( '', 'text', 'texto', 'html' ), true ) ) {
					return self::error( 'block_params', 'Para cambiar ese bloque, content lleva un texto (kind text), HTML simple (kind html) o el marcado de bloques completo.' );
				}
				$kind    = 'html' === $kind ? 'html' : 'text';
				$content = 'html' === $kind ? trim( (string) wp_kses_post( $content ) ) : trim( sanitize_textarea_field( $content ) );
				if ( '' === $content ) {
					return self::error( 'missing_content', 'Falta el texto del bloque.' );
				}
				$markup = self::block_text( $kind, $title, $content );
			}
			$new['content'] = $markup;
			$asked          = array( 'content' );
		} else {
			$widget = self::factory()[ $base ] ?? null;
			if ( ! $widget ) {
				return self::error( 'unknown_type', 'Ese bloque es de un complemento que ya no está activo: lo puedo mover o quitar, pero no cambiar sus ajustes.' );
			}
			if ( '' !== $content || ( '' !== $kind && self::norm( $base ) !== $kind ) ) {
				return self::error( 'content_where', 'Ese bloque se cambia con settings (y title): options con widget dice sus claves. No lleva content ni cambia de tipo.' );
			}
			$set = self::with_title( $set, $title );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
			if ( ! $set ) {
				return self::error( 'missing_settings', 'Falta qué cambiar: en settings, las claves que cambian (' . implode( ', ', self::valid_keys( $widget, $base, $old ) ) . ').' );
			}
			foreach ( array_keys( $set ) as $key ) {
				$was = $old[ $key ] ?? null;
				if ( is_array( $was ) ? Digitalisimo_AI_Content_Secrets::holds( $was, (string) $key ) : Digitalisimo_AI_Content_Secrets::whole( $was, (string) $key ) ) {
					return self::error( 'secret_setting', 'El ajuste «' . self::clip( (string) $key ) . '» guarda hoy una clave: si lo cambio desde aquí se perdería. Se cambia en Apariencia, Widgets.' );
				}
			}
			$full = array_merge( $old, $set );
			$new  = self::updated( $widget, $base, $full, $old, array_keys( $set ) );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$asked           = array_keys( $set );
			$plan['altered'] = self::altered( $set, $new );
			$plan['pending'] = self::pending( $widget, $base, $full, $old, $set );
		}
		$diff = self::inst_diff( $old, $new );
		if ( ! $diff ) {
			if ( ! empty( $plan['altered'] ) ) {
				$key = (string) key( $plan['altered'] );
				return self::error( 'rejected', 'El propio bloque no aceptó ese valor para ' . self::setting_name( $key ) . ': lo deja en «' . self::value_words( $key, $new[ $key ] ?? '' ) . '». No cambié nada.' );
			}
			return self::error( 'nothing', 'Ese bloque ya está así.' );
		}
		$stray = self::stray( $diff, $asked );
		if ( $stray ) {
			return $stray;
		}
		$plan['instances'][ $wid ] = array( $old, $new );
		$plan['diff']              = $diff;
		return $plan;
	}

	/** Lo que el propio widget cambiaría al guardarse sin que nadie lo pidiera: no se escribe. @return WP_Error|null */
	private static function stray( array $diff, array $asked, array $fine = array() ) {
		$stray = array_values( array_diff( array_map( 'strval', array_keys( $diff ) ), array_map( 'strval', $asked ), $fine ) );
		return $stray ? self::error( 'unexpected', 'No lo hice: al guardarlo, ese bloque cambiaría también ' . self::join( array_map( array( __CLASS__, 'setting_name' ), $stray ) ) . ', que no se pidió. No cambié nada; se puede hacer en Apariencia, Widgets.' ) : null;
	}

	/** El tipo de widget y su contenido: bloque (editor de bloques de widgets) o el widget clásico. */
	private static function build( $kind, $title, $content ) {
		if ( ! self::block_editor() ) {
			return 'html' === $kind ? array( 'custom_html', array( 'title' => $title, 'content' => $content ) ) : array( 'text', array( 'title' => $title, 'text' => self::paragraphs( $content ), 'filter' => true, 'visual' => true ) );
		}
		return array( 'block', array( 'content' => self::block_text( $kind, $title, $content ) ) );
	}

	/** Un texto o un HTML simple como bloques del editor (el título, un encabezado). */
	private static function block_text( $kind, $title, $content ) {
		$html = '' !== $title ? "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . esc_html( $title ) . "</h3>\n<!-- /wp:heading -->\n\n" : '';
		if ( 'html' === $kind ) {
			$html .= "<!-- wp:html -->\n" . $content . "\n<!-- /wp:html -->";
		} else {
			foreach ( preg_split( '/\n\s*\n/', $content ) as $p ) {
				$html .= "<!-- wp:paragraph -->\n<p>" . nl2br( esc_html( trim( $p ) ), false ) . "</p>\n<!-- /wp:paragraph -->\n\n";
			}
		}
		return trim( $html );
	}

	private static function block_editor() {
		return function_exists( 'wp_use_widgets_block_editor' ) && wp_use_widgets_block_editor();
	}

	private static function paragraphs( $text ) {
		$out = '';
		foreach ( preg_split( '/\n\s*\n/', $text ) as $p ) {
			$out .= '<p>' . nl2br( esc_html( trim( $p ) ), false ) . '</p>';
		}
		return $out;
	}

	/**
	 * Marcado de bloques tal cual: sin scripts (wp_kses_post()), bien formado (lo que sale de parse_blocks() y
	 * serialize_blocks() es idéntico: nada se pierde ni se arregla en silencio) y sólo con bloques que este sitio tiene.
	 * De un bloque de otro complemento no se puede comprobar más (sus datos los valida su propio editor).
	 *
	 * @return string|WP_Error
	 */
	private static function block_markup( $content ) {
		if ( ! self::block_editor() || ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return self::error( 'no_blocks', 'En este sitio las áreas usan los widgets clásicos, no bloques: usa kind text, html o un widget de options.' );
		}
		$content = self::clean_blocks( trim( (string) $content ) );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( '' === $content ) {
			return self::error( 'missing_content', 'Falta el marcado de bloques (content).' );
		}
		$blocks = parse_blocks( $content );
		$names  = array();
		$loose  = false;
		$walk   = function ( array $list ) use ( &$walk, &$names, &$loose ) {
			foreach ( $list as $block ) {
				$name = is_array( $block ) ? ( $block['blockName'] ?? null ) : null;
				if ( null === $name || '' === $name ) {
					$loose = $loose || '' !== trim( (string) ( is_array( $block ) ? ( $block['innerHTML'] ?? '' ) : '' ) );
					continue;
				}
				$names[ (string) $name ] = true;
				$walk( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() );
			}
		};
		$walk( is_array( $blocks ) ? $blocks : array() );
		if ( ! $names || $loose ) {
			return self::error( 'bad_blocks', $names ? 'Ese contenido tiene texto suelto fuera de los bloques: cada pedazo va dentro de un bloque que abre y cierra.' : 'Ese contenido no trae ningún bloque: para un texto simple usa kind text.' );
		}
		if ( serialize_blocks( $blocks ) !== $content ) {
			return self::error( 'bad_blocks', 'Ese marcado de bloques no está bien formado (al leerlo no vuelve a salir igual): revisa que cada bloque abra y cierre, y sus datos.' );
		}
		$registry = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance() : null;
		foreach ( array_keys( $names ) as $name ) {
			$full = false === strpos( $name, '/' ) ? 'core/' . $name : $name;
			if ( $registry && ! $registry->is_registered( $full ) ) {
				return self::error( 'unknown_block', 'Este sitio no tiene el bloque «' . self::clip( $name ) . '»: no lo agrego porque no se vería.' );
			}
		}
		return $content;
	}

	/** La marca con que abre o cierra un bloque: `<!-- wp:nombre {datos} -->`, `<!-- /wp:nombre -->` o `<!-- wp:nombre /-->`. */
	const BLOCK_MARK = '/^<!--\\s+\\/?wp:[a-z][a-z0-9_-]*(?:\\/[a-z][a-z0-9_-]*)?\\s+(?:\\{.*\\}\\s+)?\\/?-->$/s';

	/**
	 * El marcado de bloques sin scripts, como el bloque de HTML de esta herramienta: el HTML de entre las marcas pasa por
	 * wp_kses_post(), las marcas quedan tal cual (un comentario que no es la marca de un bloque no entra) y los datos de
	 * cada bloque se sanean como lo hace WordPress al guardar (filter_block_content()).
	 *
	 * @return string|WP_Error
	 */
	private static function clean_blocks( $content ) {
		$out = '';
		foreach ( (array) preg_split( '/(<!--.*?-->)/s', (string) $content, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$out .= (string) wp_kses_post( (string) $part );
			} elseif ( ! preg_match( self::BLOCK_MARK, (string) $part ) ) {
				return self::error( 'bad_blocks', 'Ese contenido lleva un comentario que no es la marca de un bloque: quítalo.' );
			} else {
				$out .= $part;
			}
		}
		if ( function_exists( 'filter_block_content' ) ) {
			$out = (string) filter_block_content( $out, 'post' );
		}
		return trim( $out );
	}

	/* ------------------------------------------------------------------ */
	/* Los widgets registrados y sus ajustes.                               */
	/* ------------------------------------------------------------------ */

	/** Los widgets que este sitio tiene registrados: tipo => su objeto. */
	private static function factory() {
		$out     = array();
		$factory = $GLOBALS['wp_widget_factory'] ?? null;
		foreach ( is_object( $factory ) && is_array( $factory->widgets ?? null ) ? $factory->widgets : array() as $widget ) {
			if ( is_object( $widget ) && isset( $widget->id_base ) && '' !== (string) $widget->id_base && is_callable( array( $widget, 'update' ) ) ) {
				$out[ (string) $widget->id_base ] = $widget;
			}
		}
		return $out;
	}

	/**
	 * ¿Es un widget de WordPress al que nadie le cambió cómo guarda? Sólo ésos se prueban antes de confirmar: revisan sus
	 * datos y ya. El de un complemento puede avisar a su servicio, crear algo o guardar en otro lado con sólo probarlo.
	 */
	private static function core( $widget ) {
		if ( function_exists( 'has_filter' ) && has_filter( 'widget_update_callback' ) ) {
			return false;
		}
		try {
			$file = (string) ( new \ReflectionClass( $widget ) )->getFileName();
		} catch ( \Throwable $e ) {
			return false;
		}
		$home = realpath( ABSPATH . ( defined( 'WPINC' ) ? WPINC : 'wp-includes' ) . '/widgets' );
		$file = realpath( $file );
		return is_string( $home ) && is_string( $file ) && dirname( $file ) === $home;
	}

	/** Lo que falta por pasar por el propio widget al confirmar, o null si ya se sabe cómo queda. */
	private static function pending( $widget, $base, array $new, array $old, array $set ) {
		// El de noticias va a buscar la dirección nueva: eso también espera a que la persona diga que sí.
		$feed = 'rss' === $base && array_key_exists( 'url', $set ) && ( $old['url'] ?? null ) !== $set['url'];
		return self::core( $widget ) && ! $feed ? null : array( 'base' => $base, 'new' => $new, 'old' => $old, 'set' => $set, 'feed' => self::core( $widget ) && $feed );
	}

	/** Corre algo sin dejarlo salir a internet. */
	private static function offline( callable $run ) {
		$stop = function () {
			return new WP_Error( 'http_request_block', 'Sin conexiones antes de confirmar.' );
		};
		add_filter( 'pre_http_request', $stop, PHP_INT_MAX );
		try {
			return $run();
		} finally {
			if ( function_exists( 'remove_filter' ) ) {
				remove_filter( 'pre_http_request', $stop, PHP_INT_MAX );
			}
		}
	}

	/** Las claves de los campos que ese widget enseña en su formulario (lo mismo que hace la pantalla de Widgets). */
	private static function form_keys( $widget, $base, array $inst ) {
		if ( ! is_callable( array( $widget, 'form' ) ) ) {
			return array();
		}
		$level = error_reporting( 0 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
		$depth = ob_get_level();
		ob_start();
		try {
			$copy = clone $widget;
			self::offline( function () use ( $copy, $inst ) { return $copy->form( $inst ); } );
			$html = (string) ob_get_contents();
		} catch ( \Throwable $e ) {
			$html = '';
		}
		while ( ob_get_level() > $depth ) {
			ob_end_clean();
		}
		error_reporting( $level ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
		preg_match_all( '/\bname\s*=\s*["\']widget-' . preg_quote( $base, '/' ) . '\[[^\]]*\]\[([A-Za-z0-9_\-]+)\]/', $html, $m );
		return $m[1];
	}

	/**
	 * Qué se agrega: `text`, `html`, `block` o el tipo de un widget registrado (por su nombre interno o como se llama en
	 * la pantalla de Widgets).
	 *
	 * @return string|WP_Error
	 */
	private static function kind( $wanted ) {
		$key = self::norm( $wanted );
		if ( '' === $key || 'text' === $key || 'texto' === $key ) {
			return 'text';
		}
		if ( 'html' === $key ) {
			return 'html';
		}
		if ( 'block' === $key || 'bloque' === $key || 'bloques' === $key ) {
			return 'block';
		}
		$names = array();
		foreach ( self::factory() as $base => $widget ) {
			if ( 'block' !== $base ) {
				$names[ $base ] = array( (string) $base, trim( wp_strip_all_tags( (string) ( $widget->name ?? '' ) ) ) );
			}
		}
		$shown = array();
		foreach ( $names as $base => $pair ) {
			$shown[ $base ] = $base . ( '' !== $pair[1] ? ' (' . self::clip( $pair[1] ) . ')' : '' );
		}
		$base = self::pick( self::clean( $wanted ), $names, 'ningún tipo de bloque (además de text, html' . ( self::block_editor() ? ' y block' : '' ) . ')', $shown );
		return is_wp_error( $base ) ? $base : (string) $base;
	}

	/**
	 * `settings` como un objeto de ajustes sencillos (clave => texto, número, sí o no, o una lista corta).
	 *
	 * @return array|WP_Error
	 */
	private static function settings( $raw ) {
		if ( null === $raw || array() === $raw ) {
			return array();
		}
		if ( ! is_array( $raw ) ) {
			return self::error( 'settings', 'settings va como un objeto, por ejemplo {"number": 3}. options dice qué claves tiene cada bloque.' );
		}
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_\-]{1,60}$/', $key ) ) {
				return self::error( 'settings', 'settings va como un objeto de clave y valor; «' . self::clip( (string) $key ) . '» no es una clave.' );
			}
			if ( Digitalisimo_AI_Content_Secrets::sure( $key ) || Digitalisimo_AI_Content_Secrets::holds( $value, $key ) ) {
				return self::error( 'secret_setting', 'El ajuste «' . self::clip( $key ) . '» guarda una clave: no lo cambio desde aquí. Se pone en Apariencia, Widgets.' );
			}
			if ( null !== $value && ! is_scalar( $value ) && ! is_array( $value ) ) {
				return self::error( 'settings', 'El valor de «' . self::clip( $key ) . '» no es un texto, un número, sí o no, ni una lista.' );
			}
		}
		if ( strlen( (string) wp_json_encode( $raw ) ) > self::MAX_SETTINGS ) {
			return self::error( 'settings', 'Esos ajustes son demasiado grandes para cambiarlos desde aquí.' );
		}
		return $raw;
	}

	/** `title` suelto es el ajuste `title` (si viene en los dos lados y no coincide, no se adivina). */
	private static function with_title( array $set, $title ) {
		if ( '' === $title ) {
			return $set;
		}
		if ( array_key_exists( 'title', $set ) && self::clean( $set['title'] ) !== $title ) {
			return self::error( 'settings', 'El título viene dos veces y no coincide (title y settings.title): manda uno solo.' );
		}
		$set['title'] = $title;
		return $set;
	}

	/**
	 * Las claves que un widget admite: las que ya tiene ese bloque, las que declara (su esquema, o lo que devuelve al
	 * guardarlo vacío) y las de los otros bloques de su tipo. Nunca una que guarde una clave secreta.
	 *
	 * @return string[]
	 */
	private static function valid_keys( $widget, $base, array $old ) {
		$keys = array_merge( array( 'title' ), array_keys( $old ), self::core( $widget ) ? array_keys( self::probe( $widget, $base ) ) : self::form_keys( $widget, $base, $old ) );
		if ( is_callable( array( $widget, 'get_instance_schema' ) ) ) {
			try {
				$schema = $widget->get_instance_schema();
				$keys   = array_merge( $keys, array_keys( is_array( $schema ) ? $schema : array() ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$all = get_option( 'widget_' . $base, array() );
		foreach ( is_array( $all ) ? $all : array() as $number => $inst ) {
			if ( is_int( $number ) && is_array( $inst ) ) {
				$keys = array_merge( $keys, array_keys( $inst ) );
			}
		}
		$keys = array_filter(
			array_map( 'strval', $keys ),
			function ( $key ) {
				return '' !== $key && ! Digitalisimo_AI_Content_Secrets::sure( $key );
			}
		);
		return array_values( array_unique( $keys ) );
	}

	/** Lo que el widget devuelve al guardarlo vacío: sus claves, con sus valores de fábrica. */
	private static function probe( $widget, $base ) {
		if ( ! isset( self::$probes[ $base ] ) ) {
			$made                  = self::offline( function () use ( $widget ) { return self::call_update( $widget, array(), array() ); } );
			self::$probes[ $base ] = is_array( $made ) ? $made : array();
		}
		return self::$probes[ $base ];
	}

	/**
	 * El `update()` del propio widget (y el filtro de WordPress `widget_update_callback`), como al guardar en la pantalla
	 * de Widgets. Sus avisos por datos que faltan no se muestran; si revienta, no hay bloque.
	 *
	 * @return array|false|WP_Error
	 */
	private static function call_update( $widget, array $new, array $old ) {
		$level = error_reporting( 0 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
		try {
			$made = $widget->update( $new, $old );
			$made = apply_filters( 'widget_update_callback', $made, $new, $old, $widget );
		} catch ( \Throwable $e ) {
			$made = self::error( 'rejected', 'Ese bloque falló al revisar sus ajustes. No cambié nada.' );
		}
		error_reporting( $level ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
		return $made;
	}

	/**
	 * Los ajustes como los deja el propio widget. Una clave que el widget no tiene ni declara se rechaza diciendo las que
	 * sí; lo que el widget no acepta al guardar, también. Del widget de un complemento, los pedidos tal cual: su update()
	 * corre al confirmar (settle()).
	 *
	 * @param array      $new   Los ajustes completos que se le pasan (los de hoy más lo pedido).
	 * @param array      $old   Los de hoy (vacío al agregar).
	 * @param array|null $asked Las claves pedidas (por omisión, todas las de `$new`).
	 * @return array|WP_Error
	 */
	private static function updated( $widget, $base, array $new, array $old, $asked = null ) {
		$valid = self::valid_keys( $widget, $base, $old );
		foreach ( null === $asked ? array_keys( $new ) : $asked as $key ) {
			if ( ! in_array( (string) $key, $valid, true ) ) {
				return self::error( 'unknown_setting', 'Ese bloque no tiene el ajuste «' . self::clip( (string) $key ) . '». ' . ( array( 'title' ) === $valid ? 'No dice qué ajustes tiene: sólo le puedo poner título (title); lo demás, en Apariencia, Widgets.' : 'Tiene: ' . implode( ', ', $valid ) . '.' ) );
			}
		}
		if ( ! self::core( $widget ) ) {
			return $new;
		}
		if ( 'rss' === $base && isset( $new['url'] ) ) {
			$old['url'] = $new['url']; // Así no va a buscar la dirección todavía.
		}
		$made = self::offline( function () use ( $widget, $new, $old ) { return self::call_update( $widget, $new, $old ); } );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		if ( ! is_array( $made ) ) {
			return self::error( 'rejected', 'El propio bloque no aceptó esos ajustes. No cambié nada.' );
		}
		return $made;
	}

	/**
	 * Ya confirmado: el update() de verdad del widget que no se pudo probar antes. Si no deja los ajustes como decía la
	 * tarjeta, no hay cambio.
	 *
	 * @return array|WP_Error El plan con el bloque como lo deja el widget.
	 */
	private static function settle( array $plan ) {
		$wait = $plan['pending'] ?? null;
		if ( ! $wait ) {
			return $plan;
		}
		$wid    = $plan['widget'];
		$widget = self::factory()[ $wait['base'] ] ?? null;
		$made   = $widget ? self::call_update( $widget, $wait['new'], $wait['old'] ) : false;
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		if ( ! is_array( $made ) ) {
			return self::error( 'rejected', 'El propio bloque no aceptó esos ajustes. No cambié nada.' );
		}
		if ( $wait['feed'] && ! empty( $made['error'] ) ) {
			return self::error( 'rejected', 'Esa dirección no respondió con noticias que se puedan mostrar. No cambié nada.' );
		}
		$ours = $plan['altered'] ?? array();
		foreach ( self::altered( $wait['set'], $made ) as $key => $value ) {
			if ( ! array_key_exists( $key, $ours ) || ! self::same( $ours[ $key ], $value ) ) {
				return self::error( 'rejected', 'No lo hice: el propio bloque guardaría ' . self::setting_name( $key ) . ' como «' . self::value_words( $key, $value ) . '», no como se pidió. No cambié nada.' );
			}
		}
		if ( 'edit' === $plan['action'] ) {
			$stray = self::stray( self::inst_diff( $wait['old'], $made ), array_keys( $wait['set'] ), $wait['feed'] ? array( 'link', 'error' ) : array() );
			if ( $stray ) {
				return $stray;
			}
		}
		$plan['instances'][ $wid ][1] = $made;
		return $plan;
	}

	/** De lo pedido, lo que el widget guardaría distinto: clave => cómo lo deja. */
	private static function altered( array $set, array $made ) {
		$out = array();
		foreach ( $set as $key => $value ) {
			if ( ! self::same( $value, $made[ $key ] ?? null ) ) {
				$out[ (string) $key ] = $made[ $key ] ?? null;
			}
		}
		return $out;
	}

	/** Lo que cambia entre dos estados de un bloque: clave => [antes, después]. */
	private static function inst_diff( array $old, array $new ) {
		$out = array();
		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $key ) {
			if ( ! self::same( $old[ $key ] ?? null, $new[ $key ] ?? null ) ) {
				$out[ $key ] = array( $old[ $key ] ?? null, $new[ $key ] ?? null );
			}
		}
		return $out;
	}

	/** ¿El mismo valor? Lo vacío (no estar, «», no, cero) es lo mismo; «5» y 5, también. */
	private static function same( $a, $b ) {
		if ( empty( $a ) && empty( $b ) ) {
			return true;
		}
		if ( is_array( $a ) || is_array( $b ) ) {
			return wp_json_encode( $a ) === wp_json_encode( $b );
		}
		if ( is_bool( $a ) || is_bool( $b ) ) {
			return (bool) $a === (bool) $b;
		}
		return (string) $a === (string) $b;
	}

	/** Los ajustes de un bloque para el modelo: sin los que guardan una clave y con los textos largos recortados. */
	private static function masked( array $inst ) {
		$out = (array) Digitalisimo_AI_Content_Secrets::filter( $inst );
		array_walk_recursive(
			$out,
			function ( &$value ) {
				if ( is_string( $value ) && strlen( $value ) > self::MAX_SHOWN ) {
					$value = substr( $value, 0, self::MAX_SHOWN ) . ' […recortado: es más largo]';
				}
			}
		);
		return $out;
	}

	/** «el título», «cuántos muestra» o «el ajuste «clave»». */
	public static function setting_name( $key ) {
		return self::SETTING_WORDS[ (string) $key ] ?? 'el ajuste «' . self::clip( (string) $key ) . '»';
	}

	/** Un valor en llano: sí o no, el nombre del menú, el texto sin marcas, o la lista tal cual. */
	private static function value_words( $key, $value, $max = 120 ) {
		// Antes de recortar: media clave ya no se reconoce, pero sigue siendo media clave.
		$value = Digitalisimo_AI_Content_Secrets::filter( $value, (string) $key );
		if ( is_bool( $value ) ) {
			return $value ? 'sí' : 'no';
		}
		if ( is_array( $value ) ) {
			return self::clip( (string) wp_json_encode( $value ), $max );
		}
		if ( 'nav_menu' === $key && function_exists( 'wp_get_nav_menu_object' ) ) {
			$menu = wp_get_nav_menu_object( (int) $value );
			if ( is_object( $menu ) && isset( $menu->name ) ) {
				return self::clip( (string) $menu->name, $max );
			}
		}
		$plain = self::plain_text( (string) $value );
		return self::clip( '' !== $plain ? $plain : (string) $value, $max );
	}

	/** Cada ajuste que cambia, en llano (de la diferencia real). */
	private static function diff_words( array $diff ) {
		$out = array();
		foreach ( $diff as $key => $pair ) {
			list( $was, $now ) = $pair;
			$name = self::setting_name( $key );
			if ( is_bool( $now ) || ( is_bool( $was ) && ( null === $now || is_int( $now ) ) ) ) {
				$out[] = $name . ': ' . ( $now ? 'sí' : 'no' );
			} elseif ( empty( $was ) && ! is_numeric( $was ) ) {
				$out[] = $name . ' queda en «' . self::value_words( $key, $now ) . '»';
			} elseif ( empty( $now ) && ! is_numeric( $now ) ) {
				$out[] = 'se quita ' . $name . ' (era «' . self::value_words( $key, $was ) . '»)';
			} else {
				$out[] = $name . ' pasa de «' . self::value_words( $key, $was ) . '» a «' . self::value_words( $key, $now ) . '»';
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	/** Las áreas son un solo dato del sitio, y los bloques de un mismo tipo, otro: un candado por cada uno. */
	protected static function locks( array $plan ) {
		$what = $plan['entry'] ?? $plan;
		$out  = array( 'option|sidebars_widgets' );
		foreach ( array_keys( (array) ( $what['instances'] ?? array() ) ) as $wid ) {
			$out[] = 'option|widget_' . self::split( $wid )[0];
		}
		return $out;
	}

	protected static function apply( array $plan ) {
		$plan = self::settle( $plan );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$wid = $plan['widget'];
		// La copia para deshacer (el bloque que se quita o se cambia, con su contenido), ANTES de escribir.
		$id = self::add( array( 'action' => $plan['action'], 'areas' => $plan['areas'], 'instances' => $plan['instances'], 'label' => self::describe_instance( $wid, $plan['instances'][ $wid ][1] ?? $plan['instances'][ $wid ][0] ?? self::instance( $wid ) )['label'] ) );
		self::write( $plan['areas'], $plan['instances'], 1 );
		$out = array( 'ok' => true, 'change_id' => $id, 'nota' => 'Se puede deshacer con action undo y este change_id.' );
		if ( isset( $plan['instances'][ $wid ] ) && null !== $plan['instances'][ $wid ][1] ) {
			// Cómo quedó de verdad (ya está escrito: si no es lo pedido, se dice; nunca un «no se hizo»).
			$now          = self::instance( $wid );
			$d            = self::describe( $wid );
			$out['quedo'] = array_filter( array( 'tipo' => $d['type'], 'titulo' => $d['title'], 'texto' => $d['text'] ), 'strlen' );
			if ( wp_json_encode( $now ) !== wp_json_encode( $plan['instances'][ $wid ][1] ) ) {
				$out['aviso'] = 'WordPress guardó este bloque distinto de lo pedido: dile a la persona cómo quedó. Se puede deshacer.';
			}
		}
		return $out;
	}

	/** Escribe las áreas y los bloques: `$side` 1 deja el «después» del cambio, 0 el «antes». */
	private static function write( array $areas, array $instances, $side ) {
		foreach ( $instances as $wid => $pair ) {
			list( $base, $number ) = self::split( $wid );
			$all = get_option( 'widget_' . $base, array() );
			$all = is_array( $all ) ? $all : array();
			if ( null === $pair[ $side ] ) {
				unset( $all[ $number ] );
			} else {
				$all[ $number ] = $pair[ $side ];
			}
			$all['_multiwidget'] = 1;
			update_option( 'widget_' . $base, $all );
		}
		if ( ! $areas ) {
			return;
		}
		$sidebars = self::sidebars();
		foreach ( $areas as $area => $pair ) {
			$sidebars[ $area ] = array_values( $pair[ $side ] );
		}
		$sidebars['array_version'] = $sidebars['array_version'] ?? 3;
		update_option( 'sidebars_widgets', $sidebars );
	}

	protected static function undo_check( array $entry ) {
		if ( ! current_user_can( self::CAP ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar los widgets del sitio.' );
		}
		// Lo que ya está como antes (un deshacer que se quedó a medias) no estorba.
		foreach ( self::off( $entry, 1 ) as $id => $kind ) {
			if ( ! array_key_exists( $id, self::off( $entry, 0 ) ) ) {
				continue;
			}
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . ( 'area' === $kind ? self::area_words( $id ) : 'ese bloque' ) . ': no lo deshago para no borrar ese cambio.', 412 );
		}
		return array();
	}

	/** Lo que hoy NO está como en ese lado del cambio (0 antes, 1 después): id => 'area' o 'widget'. */
	private static function off( array $entry, $side ) {
		$out = array();
		$all = self::sidebars();
		foreach ( (array) $entry['areas'] as $area => $pair ) {
			if ( array_values( (array) ( $all[ $area ] ?? array() ) ) !== array_values( (array) $pair[ $side ] ) ) {
				$out[ $area ] = 'area';
			}
		}
		foreach ( (array) $entry['instances'] as $wid => $pair ) {
			if ( wp_json_encode( self::instance( $wid ) ) !== wp_json_encode( $pair[ $side ] ) ) {
				$out[ $wid ] = 'widget';
			}
		}
		return $out;
	}

	/** Un cambio que no llegó a escribir nada (el proceso murió antes) no es «lo último». */
	protected static function took_effect( array $entry ) {
		return (bool) self::off( $entry, 0 );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		self::write( (array) $entry['areas'], (array) $entry['instances'], 0 );
		if ( self::off( $entry, 0 ) ) {
			return self::error( 'undo_partial', 'No pude dejar los bloques como estaban. Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.', 500 );
		}
		return array( 'ok' => true );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$action = $plan['action'];
		if ( 'add' === $action ) {
			$after = $plan['areas'][ $plan['area'] ][1];
			$seen  = self::INACTIVE === $plan['area'] ? ' Queda guardado, sin verse en tu sitio.' : ' Se verá enseguida en tu sitio.';
			$place = self::INACTIVE === $plan['area'] ? '' : self::place( $after, $plan['widget'] );
			if ( 'text' === $plan['kind'] || 'html' === $plan['kind'] ) {
				$what  = 'html' === $plan['kind'] ? 'un bloque de HTML' : 'un bloque de texto';
				$what .= '' !== $plan['title'] ? ' con el título «' . self::clip( $plan['title'] ) . '»' : '';
				$text  = 'Voy a agregar ' . $what . ' a ' . self::area_words( $plan['area'] ) . $place . ': «' . self::clip( self::plain_text( Digitalisimo_AI_Content_Secrets::text( $plan['content'] ) ), 160 ) . '».';
				// Lo que el texto no deja ver: a dónde llevan sus enlaces.
				return self::with_parts( $text, array(), $plan['instances'][ $plan['widget'] ][1], $seen );
			}
			$inst = $plan['instances'][ $plan['widget'] ][1];
			$d    = self::describe_instance( $plan['widget'], $inst );
			if ( 'block' === $plan['kind'] ) {
				$text = 'Voy a agregar un bloque de ' . $d['type'] . ( '' !== $d['title'] ? ' con el título «' . self::clip( $d['title'] ) . '»' : '' ) . ' a ' . self::area_words( $plan['area'] ) . $place . ( '' !== $d['full'] ? ': «' . self::clip( $d['full'], 160 ) . '»' : '' ) . '.';
				return self::with_parts( $text, array(), $inst, $seen );
			}
			// Un widget del sitio: sus ajustes, de la diferencia entre no estar y como lo deja el propio widget.
			$diff = self::inst_diff( array(), $inst );
			unset( $diff['title'] );
			$more = self::diff_words( $diff );
			$text = 'Voy a agregar un bloque de ' . $d['type'] . ( '' !== $d['title'] ? ' con el título «' . self::clip( $d['title'] ) . '»' : '' ) . ' a ' . self::area_words( $plan['area'] ) . $place . '.' . ( $more ? ' Sus ajustes: ' . self::join( $more ) . '.' : '' );
			return self::with_parts( $text . self::altered_words( $plan ), array(), $inst, self::pending_words( $plan ) . $seen );
		}
		$label = self::describe( $plan['widget'] )['label'];
		if ( 'edit' === $action ) {
			$seen = self::INACTIVE === $plan['from'] ? '' : ' Se verá enseguida en tu sitio.';
			$text = 'Voy a cambiar ' . $label . ' de ' . self::area_words( $plan['from'] ) . ': ' . self::join( self::diff_words( $plan['diff'] ) ) . '.' . self::altered_words( $plan );
			return self::with_parts( $text, $plan['instances'][ $plan['widget'] ][0], $plan['instances'][ $plan['widget'] ][1], self::pending_words( $plan ) . $seen );
		}
		if ( 'remove' === $action ) {
			return array( 'text' => 'Voy a quitar ' . $label . ' de ' . self::area_words( $plan['from'] ) . '.' . ( self::INACTIVE === $plan['from'] ? '' : ' Dejará de verse en tu sitio.' ), 'undo' => true );
		}
		$to = $plan['area'];
		if ( self::INACTIVE === $to ) {
			return array( 'text' => 'Voy a mover ' . $label . ' de ' . self::area_words( $plan['from'] ) . ' a ' . self::area_words( $to ) . ': dejará de verse en tu sitio y queda guardado con sus ajustes.', 'undo' => true );
		}
		$after = $plan['areas'][ $to ][1];
		$where = $to === $plan['from'] ? ' dentro de ' . self::area_words( $to ) : ' a ' . self::area_words( $to );
		return array( 'text' => 'Voy a mover ' . $label . $where . self::place( $after, $plan['widget'] ) . '.' . ( self::INACTIVE === $plan['from'] ? ' Se verá enseguida en tu sitio.' : '' ), 'undo' => true );
	}

	/** Lo que hay y lo que vuelve al deshacer (ver Digitalisimo_AI_Sealed_Tool::returned()). */
	protected static function returned( array $plan ) {
		$rows = (array) ( $plan['entry']['instances'] ?? array() );
		$now  = array_map( array( __CLASS__, 'instance' ), array_keys( $rows ) );
		$back = array_column( $rows, 0 );
		// Uno que hoy está guardado sin verse y vuelve a un área: su código no corría, y otra vez sí.
		$seen = function ( $side ) use ( $plan ) {
			$out = array();
			foreach ( (array) ( $plan['entry']['areas'] ?? array() ) as $area => $pair ) {
				$out = self::INACTIVE === (string) $area ? $out : array_merge( $out, (array) $pair[ $side ] );
			}
			return $out;
		};
		foreach ( array_diff( $seen( 0 ), $seen( 1 ), array_keys( $rows ) ) as $wid ) {
			$back[] = self::instance( $wid );
		}
		return array( $now, $back );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$what  = (string) ( $entry['label'] ?? 'el bloque' );
		switch ( (string) $entry['action'] ) {
			case 'add':
				return array( 'text' => 'Voy a quitar ' . $what . ', que agregué en ese cambio.', 'undo' => false );
			case 'remove':
				return array( 'text' => 'Voy a volver a poner ' . $what . ' donde estaba.', 'undo' => false );
			case 'edit':
				return array( 'text' => 'Voy a dejar ' . $what . ' como estaba antes de mi cambio.', 'undo' => false );
		}
		return array( 'text' => 'Voy a regresar ' . $what . ' a donde estaba.', 'undo' => false );
	}

	/** Lo que el propio widget guardaría distinto de lo pedido, dicho en la tarjeta. */
	private static function altered_words( array $plan ) {
		$parts = array();
		foreach ( (array) ( $plan['altered'] ?? array() ) as $key => $value ) {
			$parts[] = self::setting_name( $key ) . ' como «' . self::value_words( $key, $value ) . '»';
		}
		return $parts ? ' Ojo: el propio bloque guarda ' . self::join( $parts ) . ', no como se pidió.' : '';
	}

	/** Lo que se sabrá hasta guardar, dicho antes. */
	private static function pending_words( array $plan ) {
		$wait = $plan['pending'] ?? null;
		if ( ! $wait ) {
			return '';
		}
		return $wait['feed'] ? ' Al guardarlo, tu sitio irá a buscar las noticias a esa dirección: si no responde, no guardo nada.' : ' Es un bloque de un complemento, que revisa sus ajustes hasta que se guardan (ahí puede conectarse con su propio servicio): si los dejara distinto de esto, no guardo nada y te lo digo.';
	}

	/** La tarjeta con lo que el texto no deja ver (enlaces, imágenes, código…); agregar código pide la casilla. */
	private static function with_parts( $text, $old, $new, $tail ) {
		$old  = self::html_of( $old );
		$new  = self::html_of( $new );
		$card = array( 'text' => $text . Digitalisimo_AI_Content_Parts::words( $old, $new ) . $tail, 'undo' => true );
		if ( Digitalisimo_AI_Content_Parts::code( $old, $new ) ) {
			$card['text']     .= self::NEW_CODE;
			$card['ack']       = true;
			$card['ack_label'] = self::CODE_LABEL;
		}
		return $card;
	}

	/** Todo el HTML de los ajustes de un bloque, también el de listas dentro de listas. */
	private static function html_of( $inst ) {
		$out  = '';
		$inst = is_array( $inst ) ? $inst : array();
		array_walk_recursive( $inst, function ( $value ) use ( &$out ) { $out .= is_string( $value ) ? "\n" . $value : ''; } );
		return $out;
	}

	/** «, al principio», «, al final» o «, después de «X»». */
	private static function place( array $list, $wid ) {
		$labels = array_map(
			function ( $id ) {
				return self::describe( $id )['short'];
			},
			$list
		);
		$words  = self::place_words( $labels, (int) array_search( $wid, $list, true ) );
		return '' !== $words ? ', ' . $words : '';
	}

	/* ------------------------------------------------------------------ */
	/* Áreas y bloques.                                                     */
	/* ------------------------------------------------------------------ */

	/** Las áreas del tema: id => nombre (sin la de los inactivos). */
	private static function areas() {
		$out = array();
		foreach ( (array) ( $GLOBALS['wp_registered_sidebars'] ?? array() ) as $id => $area ) {
			if ( self::INACTIVE !== $id ) {
				$out[ (string) $id ] = trim( (string) ( is_array( $area ) ? ( $area['name'] ?? $id ) : $id ) );
			}
		}
		return $out;
	}

	private static function area_words( $id ) {
		return self::INACTIVE === $id ? 'los bloques inactivos' : '«' . self::clip( self::areas()[ $id ] ?? $id ) . '»';
	}

	private static function sidebars() {
		$all = get_option( 'sidebars_widgets', array() );
		return is_array( $all ) ? $all : array();
	}

	private static function find_area( $wanted, array $areas ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			if ( 1 === count( $areas ) ) {
				return (string) key( $areas );
			}
			return self::error( 'missing_area', 'Falta en qué área: hay ' . self::join( array_map( function ( $n ) { return '«' . self::clip( $n ) . '»'; }, array_values( $areas ) ) ) . '.' );
		}
		$names = array();
		foreach ( $areas as $id => $name ) {
			$names[ $id ] = array( $name, $id, str_replace( array( '-', '_' ), ' ', $id ) );
		}
		// Los inactivos sólo por su nombre, y sólo si ningún área del tema se llama así.
		if ( in_array( self::norm( $wanted ), self::INACTIVE_WORDS, true ) && ! self::matches( $wanted, $names ) ) {
			return self::INACTIVE;
		}
		$id = self::pick( $wanted, $names, 'ningún área de widgets' );
		return is_wp_error( $id ) ? $id : (string) $id;
	}

	/** @return array|WP_Error [id del widget, área donde está]. */
	private static function find_widget( $wanted, $area, array $areas, array $all ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_widget', 'Falta qué bloque: su título o un pedazo de su texto.' );
		}
		$in = '' !== self::clean( $area ) ? self::find_area( $area, $areas ) : '';
		if ( is_wp_error( $in ) ) {
			return $in;
		}
		$names = array();
		$shown = array();
		$where = array();
		foreach ( $areas + array( self::INACTIVE => '' ) as $id => $name ) {
			if ( '' !== $in && $in !== $id ) {
				continue;
			}
			foreach ( (array) ( $all[ $id ] ?? array() ) as $wid ) {
				$d              = self::describe( (string) $wid );
				$names[ $wid ]  = array_filter( array( $d['title'], $d['full'], $d['type'] ), 'strlen' );
				$shown[ $wid ]  = $d['label'] . ( self::INACTIVE === $id ? ' (inactivo)' : ' (en «' . self::clip( $name ) . '»)' );
				$where[ $wid ]  = $id;
			}
		}
		if ( ! $names ) {
			return self::error( 'empty', '' !== $in ? ( self::INACTIVE === $in ? 'No hay bloques inactivos.' : 'El área ' . self::area_words( $in ) . ' no tiene bloques.' ) : 'Las áreas de widgets de tu sitio están vacías.' );
		}
		$id = self::pick( $wanted, $names, 'ningún bloque', $shown );
		return is_wp_error( $id ) ? $id : array( (string) $id, $where[ $id ] );
	}

	private static function split( $wid ) {
		return preg_match( '/^(.+)-(\d+)$/', (string) $wid, $m ) ? array( $m[1], (int) $m[2] ) : array( (string) $wid, 0 );
	}

	private static function instance( $wid ) {
		list( $base, $number ) = self::split( $wid );
		$all = get_option( 'widget_' . $base, array() );
		return is_array( $all ) && isset( $all[ $number ] ) ? $all[ $number ] : null;
	}

	private static function next_number( $base ) {
		$all  = get_option( 'widget_' . $base, array() );
		$nums = array_filter( array_keys( is_array( $all ) ? $all : array() ), 'is_int' );
		return $nums ? max( $nums ) + 1 : 2;
	}

	/** Lo pone en `$position` (1 = primero; 0 o de más, al final). */
	private static function put( array $list, $id, $position ) {
		$index = $position > 0 ? min( $position - 1, count( $list ) ) : count( $list );
		array_splice( $list, $index, 0, array( $id ) );
		return array_values( $list );
	}

	private static function describe( $wid ) {
		return self::describe_instance( $wid, self::instance( $wid ) );
	}

	/** Tipo, título y texto de un bloque, en llano; `label` es cómo se nombra en la tarjeta. */
	private static function describe_instance( $wid, $inst ) {
		list( $base ) = self::split( $wid );
		$inst  = is_array( $inst ) ? $inst : array();
		// Antes de recortar, para no dejar a la vista media clave.
		foreach ( array( 'title', 'text', 'content' ) as $key ) {
			if ( isset( $inst[ $key ] ) && is_string( $inst[ $key ] ) ) {
				$inst[ $key ] = Digitalisimo_AI_Content_Secrets::text( $inst[ $key ] );
			}
		}
		$type  = self::WORDS[ $base ] ?? '';
		$title = trim( wp_strip_all_tags( (string) ( is_scalar( $inst['title'] ?? '' ) ? ( $inst['title'] ?? '' ) : '' ) ) );
		$html  = $inst['text'] ?? ( $inst['content'] ?? '' );
		$html  = is_scalar( $html ) ? (string) $html : '';
		if ( 'block' === $base ) {
			$type = preg_match( '/<!--\s*wp:(?:core\/)?([a-z0-9-]+)/', $html, $m ) ? ( self::WORDS[ $m[1] ] ?? 'bloque' ) : 'bloque';
			if ( preg_match( '/<!--\s*wp:(?:core\/)?heading[^>]*-->(.*?)<!--\s*\/wp:(?:core\/)?heading\s*-->/s', $html, $m ) ) {
				$title = trim( wp_strip_all_tags( $m[1] ) );
				$html  = str_replace( $m[0], '', $html );
				$type  = preg_match( '/<!--\s*wp:(?:core\/)?([a-z0-9-]+)/', $html, $n ) ? ( self::WORDS[ $n[1] ] ?? 'bloque' ) : 'texto';
			}
		}
		if ( '' === $type ) {
			$reg  = $GLOBALS['wp_registered_widgets'][ $wid ]['name'] ?? ( self::factory()[ $base ]->name ?? '' );
			$type = '' !== (string) $reg ? mb_strtolower( trim( wp_strip_all_tags( (string) $reg ) ), 'UTF-8' ) : str_replace( array( '-', '_' ), ' ', $base );
		}
		$full  = self::plain_text( $html );
		$text  = self::clip( $full, 100 );
		$short = '' !== $title ? $title : ( '' !== $text ? self::clip( $full, 40 ) : $type );
		$label = 'el bloque de ' . $type . ( '' !== $title ? ' «' . self::clip( $title ) . '»' : ( '' !== $text ? ' que dice «' . self::clip( $full, 60 ) . '»' : '' ) );
		return array( 'type' => $type, 'title' => $title, 'text' => $text, 'full' => $full, 'short' => $short, 'label' => $label );
	}

	private static function plain_text( $html ) {
		$html = (string) preg_replace( '/<!--.*?-->/s', ' ', (string) $html );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<(br|/p|/li|/h[1-6]|/div|/td|/th|/blockquote|/figcaption)\b#i', ' <$1', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
