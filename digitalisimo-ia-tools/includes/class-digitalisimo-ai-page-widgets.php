<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';
require_once __DIR__ . '/class-digitalisimo-ai-content-parts.php';
require_once __DIR__ . '/class-digitalisimo-ai-classic-content.php';
require_once __DIR__ . '/class-digitalisimo-ai-page-more.php';
require_once __DIR__ . '/class-digitalisimo-ai-popup-rules.php';

/**
 * Cualquier widget del constructor, con todos sus ajustes, desde el Asistente y el MCP (mandato del dueño del
 * 2026-12-27: el Asistente debe saber usar el 100 % de lo que ya traen WordPress y el constructor; docs/ASSISTANT.md,
 * «Cualquier widget»). Las herramientas del constructor sólo crean y configuran los widgets atómicos (`e-…`) y seis
 * clásicos de una lista blanca del núcleo; los demás (los clásicos, los propios `digitalisimo-*`, los de los módulos
 * heredados, los de la tienda) no se podían poner ni configurar.
 *
 * La Ability `digitalisimo-ia/page-widgets` (Digitalisimo_AI_Change_Tool), para todo widget registrado que NO es atómico
 * (los atómicos siguen por `elementor/build-composition` y `elementor/manage-elements`; aquí se responde cuál usar):
 *
 * - `list` (sólo lee): el catálogo de TODOS los widgets del sitio (tipo, título, palabras), por categoría; filtros
 *   `category` y `search`; `hidden` incluye los que el panel del editor esconde; `what: dynamic_tags`, las etiquetas
 *   dinámicas.
 * - `get` (sólo lee): el esquema de un widget salido de sus controles reales, por partes (Digitalisimo_AI_Widget_Schema);
 *   con `post_id` y `element_id`, además el valor actual de cada ajuste.
 * - `add`: un widget nuevo con sus ajustes, en el lugar que diga `place`.
 * - `configure`: cambia ajustes de un widget que ya existe (los que se mandan; los demás quedan).
 * - `move`, `duplicate`, `remove` (cambio importante; se puede deshacer).
 * - `undo`: la operación inversa de un cambio, si esa pieza sigue como la dejó.
 *
 * Los nombres de las lecturas son los que la bitácora de Elements (`digitalisimo-mcp/write-log`) ya trata como lectura.
 *
 * Lugar: `place` = {after|before: id} | {inside: id, at: start|end|n} | {at: start|end}. Junto a un widget va en su
 * mismo padre; junto a un contenedor o una sección de la raíz, o al nivel de la página, se envuelve en lo mismo que usa
 * esa página (contenedor, sección con su columna o contenedor atómico): nunca un widget suelto en la raíz.
 *
 * Validación: cada ajuste contra los controles reales del widget, antes de la tarjeta y otra vez con el candado puesto.
 * Lo que no vale es un error 400 que nombra lo válido; nada se descarta en silencio. Lo que el widget necesita y falta
 * (WooCommerce, un menú, una plantilla, una clave de un servicio) se dice antes de escribir (requirements()), y se
 * pinta en seco: si sale vacío, se avisa.
 *
 * Lo delicado (D-0072 del cerebro): un ajuste con código, que manda datos a otro lado (correos, webhooks,
 * redirecciones) o que es una clave de un servicio es «cambio importante» y la tarjeta lo dice.
 *
 * Guardar, como las herramientas del constructor: `Documents_Manager::get_doc_or_auto_save()` para leer y
 * `Document_Mutator::save_as_draft( …, true )` para escribir: en una página publicada queda en el autoguardado (los
 * visitantes no lo ven hasta `elementor/publish-document`), y el CSS se regenera al guardar. Candado corto por
 * documento, relectura del árbol con el candado puesto, y no se guarda si el documento tiene piezas de un complemento
 * apagado (el constructor las borraría al guardar) o si otra persona lo tiene abierto en el editor.
 *
 * Permiso: `edit_post` sobre ese documento, el constructor permitido para esa persona y, para cambiar, el permiso de
 * diseño (quien sólo edita contenido no agrega ni quita piezas). El núcleo del constructor no se toca: sólo se usa.
 */
final class Digitalisimo_AI_Page_Widgets extends Digitalisimo_AI_Change_Tool {
	use Digitalisimo_AI_Page_More;
	const NAME        = 'digitalisimo-ia/page-widgets';
	const CHANGES     = 'digitalisimo_ai_page_widgets_changes';
	const ERR         = 'digitalisimo_ia_page_widgets_';
	const ACTIONS     = array( 'add', 'configure', 'move', 'duplicate', 'remove', 'save_global', 'unlink', 'restore', 'undo' );
	const READS       = array( 'list', 'get' );
	/** Los dos tipos con que el constructor guarda la copia de un widget global. */
	const GLOBALS     = array( 'global', 'digitalisimo-global' );
	const DESTRUCTIVE = array( 'remove', 'restore' );
	const WHAT        = 'piezas de páginas';
	const LOCK_TTL    = 60;
	const ATOMIC_BASE = 'Elementor\\Modules\\AtomicWidgets\\Elements\\Base\\Atomic_Widget_Base';
	const ATOMIC_EL   = 'Elementor\\Modules\\AtomicWidgets\\Elements\\Base\\Atomic_Element_Base';
	const MUTATOR     = 'Elementor\\Core\\Utils\\Document\\Document_Mutator';
	/**
	 * Las claves que admite cada acción. Se comprueban aquí, no sólo en el esquema: ni el saneador del Asistente ni el
	 * MCP garantizan `additionalProperties`. `plan_seal` lo pone el servidor al confirmar la tarjeta (seal()).
	 */
	const KEYS        = array(
		'list'      => array( 'action', 'what', 'post_id', 'category', 'search', 'hidden', 'desde' ),
		'get'       => array( 'action', 'widget_type', 'post_id', 'element_id', 'tab', 'section', 'control', 'desde' ),
		'add'       => array( 'action', 'post_id', 'widget_type', 'global_id', 'settings', 'place', 'plan_seal' ),
		'configure' => array( 'action', 'post_id', 'element_id', 'settings', 'plan_seal' ),
		'move'      => array( 'action', 'post_id', 'element_id', 'place', 'plan_seal' ),
		'duplicate' => array( 'action', 'post_id', 'element_id', 'plan_seal' ),
		'remove'    => array( 'action', 'post_id', 'element_id', 'plan_seal' ),
		// Widgets globales y versiones guardadas: class-digitalisimo-ai-page-more.php.
		'save_global' => array( 'action', 'post_id', 'element_id', 'title', 'plan_seal' ),
		'unlink'    => array( 'action', 'post_id', 'element_id', 'plan_seal' ),
		'restore'   => array( 'action', 'post_id', 'revision_id', 'plan_seal' ),
		'undo'      => array( 'action', 'change_id', 'plan_seal' ),
	);
	const PLACE_KEYS  = array( 'after', 'before', 'inside', 'at' );
	/** Tope de lo que devuelve el catálogo en una llamada (bytes de JSON). */
	const LIST_BUDGET = 9000;
	/**
	 * Widgets que además tienen una herramienta propia, más corta para su caso de siempre: tipo => [ability, cuándo]. El
	 * catálogo y el esquema lo dicen, para que las dos descripciones no se contradigan; esta herramienta sigue sirviendo
	 * para lo demás (un lugar exacto, otros ajustes, mover, duplicar, quitar). Filtro `digitalisimo_ai_page_widgets_routes`.
	 */
	const ROUTES = array(
		'digitalisimo-posts' => array( 'digitalisimo-ia/dynamic-list', 'Para poner «lo último» o las últimas de una categoría (se actualiza sola) o cambiar tarjetas hechas a mano por una lista, usa %s: la deja armada. Con esta herramienta, sólo cuando haga falta un lugar exacto (after, before, inside) u otros ajustes suyos, y para moverla, duplicarla o quitarla.' ),
	);
	/**
	 * Widgets que muestran lo de otro complemento: patrón del tipo => [nombre, parte de la carpeta del complemento, clases,
	 * funciones o constantes que delatan que está activo]. Sin él sólo sale un hueco o un aviso, así que se dice antes.
	 * Filtro `digitalisimo_ai_page_widgets_plugins`.
	 */
	const PLUGINS = array(
		'/(^|-)acf(-|$)/'                   => array( 'Advanced Custom Fields', 'advanced-custom-fields', array( 'ACF', 'acf' ) ),
		'/(^|-)(edd|easy-digital)(-|$)/'    => array( 'Easy Digital Downloads', 'easy-digital-downloads', array( 'Easy_Digital_Downloads', 'EDD' ) ),
		'/(^|-)charitable(-|$)/'            => array( 'Charitable', 'charitable', array( 'Charitable' ) ),
		'/(^|-)contact-form-7(-|$)/'        => array( 'Contact Form 7', 'contact-form-7', array( 'WPCF7' ) ),
		'/(^|-)everest-forms(-|$)/'         => array( 'Everest Forms', 'everest-forms', array( 'EverestForms', 'EVF' ) ),
		'/(^|-)fluent-forms(-|$)/'          => array( 'Fluent Forms', 'fluentform', array( 'FLUENTFORM' ) ),
		'/(^|-)formidable-forms(-|$)/'      => array( 'Formidable Forms', 'formidable', array( 'FrmForm' ) ),
		'/(^|-)forminator-forms(-|$)/'      => array( 'Forminator', 'forminator', array( 'Forminator' ) ),
		'/(^|-)give(-|$)/'                  => array( 'GiveWP', 'give', array( 'Give' ) ),
		'/(^|-)gravity-forms?(-|$)/'        => array( 'Gravity Forms', 'gravityforms', array( 'GFForms' ) ),
		'/(^|-)instagram-feed(-|$)/'        => array( 'Smash Balloon Instagram Feed', 'instagram-feed', array( 'SBIVER' ) ),
		'/(^|-)layer-slider(-|$)/'          => array( 'LayerSlider', 'layerslider', array( 'LS_PLUGIN_VERSION' ) ),
		'/(^|-)mailchimp-for-wp(-|$)/'      => array( 'MC4WP', 'mailchimp-for-wp', array( 'MC4WP_VERSION' ) ),
		'/(^|-)ninja-forms?(-|$)/'          => array( 'Ninja Forms', 'ninja-forms', array( 'Ninja_Forms' ) ),
		'/(^|-)quform(-|$)/'                => array( 'Quform', 'quform', array( 'Quform' ) ),
		'/(^|-)revolution-slider(-|$)/'     => array( 'Slider Revolution', 'revslider', array( 'RevSliderFront', 'RevSlider' ) ),
		'/(^|-)tablepress(-|$)/'            => array( 'TablePress', 'tablepress', array( 'TablePress' ) ),
		'/(^|-)the-newsletter(-|$)/'        => array( 'Newsletter', 'newsletter', array( 'Newsletter' ) ),
		'/(^|-)we-forms?(-|$)/'             => array( 'weForms', 'weforms', array( 'WeForms' ) ),
		'/(^|-)wp-forms(-|$)/'              => array( 'WPForms', 'wpforms', array( 'WPFORMS_VERSION' ) ),
		'/(^|-)wpdatatables?(-|$)/'         => array( 'wpDataTables', 'wpdatatables', array( 'WDT_ROOT_PATH' ) ),
		'/(^|-)fooevents(-|$)/'             => array( 'FooEvents', 'fooevents', array( 'FooEvents' ) ),
		'/(^|-)bbpress(-|$)/'               => array( 'bbPress', 'bbpress', array( 'bbPress' ) ),
		'/(^|-)buddypress(-|$)/'            => array( 'BuddyPress', 'buddypress', array( 'BuddyPress' ) ),
		'/(^|-)download-monitor(-|$)/'      => array( 'Download Monitor', 'download-monitor', array( 'WP_DLM', 'DLM_VERSION' ) ),
		'/(^|-)the-events-calendar(-|$)/'   => array( 'The Events Calendar', 'the-events-calendar', array( 'Tribe__Events__Main' ) ),
		'/(^|-)learnpress(-|$)/'            => array( 'LearnPress', 'learnpress', array( 'LearnPress' ) ),
		'/(^|-)tutor-lms(-|$)/'             => array( 'Tutor LMS', 'tutor', array( 'TUTOR_VERSION' ) ),
	);
	/** Lo que el constructor registra entre los widgets sin ser una pieza: los ajustes comunes y la sección interior. */
	const PSEUDO = array( 'common', 'common-base', 'common-optimized', 'inner-section' );
	const ATOMIC_HINT = 'Ese es un elemento del constructor nuevo (atómico): se crea con elementor/build-composition y se cambia, mueve, duplica o quita con elementor/manage-elements (su esquema, con elementor/get-widget-schema).';
	/** Lo que pasa con una pieza de una versión anterior al guardar la página. */
	const OLD_FORMAT  = 'En esa página hay piezas de versiones anteriores: al guardar, el constructor pasó sus ajustes a los nombres de hoy (se ven igual; deshacer no regresa los nombres de antes).';
	const PENDING     = 'Quedó guardado sin publicar: los visitantes lo verán cuando se publique (elementor/publish-document).';
	/** Cómo se dice cada categoría del panel. */
	const CATEGORIES  = array(
		'basic'                       => 'básicos',
		'general'                     => 'generales',
		'pro-elements'                => 'avanzados',
		'digitalisimo'                => 'DIGITALÍSIMO',
		'theme-elements'              => 'sitio (cabecera, pie, menú)',
		'theme-elements-single'       => 'entrada o página',
		'theme-elements-archive'      => 'listados y archivo',
		'woocommerce-elements'        => 'tienda',
		'woocommerce-elements-single' => 'producto',
		'woocommerce-elements-archive' => 'catálogo de la tienda',
		'wordpress'                   => 'widgets de WordPress',
		'link-in-bio'                 => 'enlaces en la biografía',
		'v4-elements'                 => 'atómicos',
		'atomic-form'                 => 'formulario atómico',
	);

	/** @var bool */
	private static $own_hooked = false;
	/** @var array<string,array> Controles por tipo de widget, en esta petición. */
	private static $controls = array();

	public static function hooks() {
		parent::hooks();
		if ( ! self::$own_hooked && function_exists( 'add_filter' ) ) {
			self::$own_hooked = true;
			add_filter( 'digitalisimo_ai_assistant_draft_editors', array( __CLASS__, 'draft_editors' ) );
			add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 20, 4 );
			add_filter( 'digitalisimo_ai_assistant_verify', array( __CLASS__, 'verify' ), 10, 3 );
			add_filter( 'digitalisimo_ai_widget_dynamic_tag', array( __CLASS__, 'dynamic_tag' ), 10, 3 );
			add_filter( 'digitalisimo_ai_widget_foreign_tag', array( __CLASS__, 'foreign_tag' ), 10, 2 );
			add_filter( 'wp_register_ability_args', array( __CLASS__, 'publish_args' ), 20, 2 );
		}
	}

	/**
	 * `elementor/publish-document` publica el autoguardado de la persona sin mirar si el DISEÑO de la página cambió después:
	 * lo de antes borraba lo de ahora. Si es de esta herramienta y se hizo sobre otro diseño, se queda en el historial y se
	 * dice. Un cambio del título, la contraseña o el autor no cuenta, y sin huella (cambios de antes o de otras
	 * herramientas) publica como siempre.
	 */
	public static function publish_args( $args, $name = '' ) {
		if ( ! is_array( $args ) || ! in_array( $name, array( 'elementor/publish-document', 'elementor/update-page-settings' ), true ) || ! is_callable( $args['execute_callback'] ?? null ) ) {
			return self::guarded_args( $args, $name );
		}
		// Si con eso una ventana encendida quizá no se pueda cerrar en una pantalla donde sale, se pregunta: la casilla o, por MCP, el segundo paso.
		$args = Digitalisimo_AI_Confirm::wrap( $name, self::guarded_args( $args, $name ), static function ( array $in ) use ( $name ) { return self::asked_doubt( $name, $in ); } );
		if ( 'elementor/update-page-settings' !== $name ) {
			return $args;
		}
		// Elements combina lo pedido con lo guardado antes de llegar aquí, y lo que se quita (null) ya no viene: se comprueba y se
		// pregunta por lo que cambia, y se guarda lo combinado.
		$run                      = $args['execute_callback'];
		$args['execute_callback'] = static function ( $input = null ) use ( $run ) {
			$post_id = is_array( $input ) && is_scalar( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
			if ( $post_id <= 0 || empty( $input['settings'] ) || ! is_array( $input['settings'] ) || ! self::comes_merged() || ! current_user_can( 'edit_post', $post_id ) ) {
				return call_user_func( $run, $input );
			}
			self::$merged      = $input['settings'];
			$input['settings'] = self::settings_changed( $post_id, $input['settings'] );
			try {
				return call_user_func( $run, $input );
			} finally {
				self::$merged = null;
			}
		};
		return $args;
	}

	/** @var array|null Los ajustes ya combinados por Elements de la llamada en curso: los que se guardan. */
	private static $merged = null;

	const MERGER = 'Digitalisimo\\Elements\\Mcp\\Settings_Merge';

	/** ¿Elements combina los ajustes antes de que lleguen aquí? Su envoltorio es siempre el de afuera (PHP_INT_MAX). */
	private static function comes_merged() {
		return class_exists( self::MERGER, false ) && function_exists( 'has_filter' ) && has_filter( 'wp_register_ability_args', array( self::MERGER, 'wrap_ability' ) );
	}

	/** De unos ajustes ya combinados, lo que cambia: lo que no está igual guardado y, con null, lo que se quita. */
	private static function settings_changed( $post_id, array $merged ) {
		$set  = get_post_meta( (int) $post_id, '_elementor_page_settings', true );
		// Lo que Elements nunca manda si no se pidió (el título, el estado…) no es algo que se quite.
		$set  = array_diff_key( is_array( $set ) ? $set : array(), array_flip( array_merge( constant( self::MERGER . '::POST_FIELDS' ), constant( self::MERGER . '::SIDE_KEYS' ) ) ) );
		$same = array_filter( $merged, function ( $value, $key ) use ( $set ) { return array_key_exists( $key, $set ) && $set[ $key ] === $value; }, ARRAY_FILTER_USE_BOTH );
		return array_diff_key( $merged, $same ) + array_fill_keys( array_keys( array_diff_key( $set, $merged ) ), null );
	}

	private static function guarded_args( $args, $name ) {
		if ( ! is_array( $args ) || ! is_callable( $args['execute_callback'] ?? null ) ) {
			return $args;
		}
		$inner = $args['execute_callback'];
		if ( in_array( $name, array( 'elementor/publish-document', 'elementor/update-page-settings' ), true ) && is_callable( $args['permission_callback'] ?? null ) ) {
			// En el escritorio se niega antes de proponer: una tarjeta que después no se puede cumplir sobra. Por MCP lo dice quien ejecuta.
			$may_inner                   = $args['permission_callback'];
			$args['permission_callback'] = static function ( ...$params ) use ( $may_inner, $name ) {
				$may = call_user_func_array( $may_inner, $params );
				if ( true !== $may || ! class_exists( 'Digitalisimo_AI_Assistant_Context', false ) || ! Digitalisimo_AI_Assistant_Context::allows( $name ) ) {
					return $may;
				}
				$in   = is_array( $params[0] ?? null ) ? $params[0] : array();
				$trap = self::asked_trap( $name, $in );
				return '' === $trap ? $may : self::error( 'no_way_out', $trap, 409 );
			};
		}
		if ( in_array( $name, array( 'elementor/manage-elements', 'elementor/build-composition' ), true ) ) {
			// Escribirían encima de lo que la persona ya confirmó y el constructor no ve: ver hidden_pending().
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				$in = is_array( $params[0] ?? null ) ? $params[0] : array();
				if ( empty( $in['dry_run'] ) && current_user_can( 'edit_post', (int) ( $in['post_id'] ?? 0 ) ) && self::hidden_pending( $in['post_id'] ?? 0 ) ) {
					return self::error( 'pending', self::HIDDEN . ' Para no perderlos no cambié nada: publícalos primero (elementor/publish-document) o haz este cambio con digitalisimo-ia/page-widgets, que los conserva.', 409 );
				}
				if ( ! empty( $in['dry_run'] ) || ! current_user_can( 'edit_post', (int) ( $in['post_id'] ?? 0 ) ) ) {
					return call_user_func_array( $inner, $params );
				}
				// Lo que deje pendiente queda tan reconocible (y tan cuidado al guardar la página) como lo de aquí.
				$was    = self::before_draft( (int) $in['post_id'] );
				$result = call_user_func_array( $inner, $params );
				self::after_draft( (int) $in['post_id'], $was );
				return $result;
			};
			return $args;
		}
		if ( 'elementor/get-page-structure' === $name ) {
			if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
				$args['output_schema']['properties']['pending_note'] = array( 'type' => 'string', 'description' => 'A short note (Spanish) on changes of yours that are saved and not published.' );
			}
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				$result = call_user_func_array( $inner, $params );
				$post_id = is_array( $params[0] ?? null ) ? (int) ( $params[0]['post_id'] ?? 0 ) : 0;
				if ( is_array( $result ) && isset( $result['elements'] ) && self::hidden_pending( $post_id ) ) {
					$result['pending_note'] = self::HIDDEN . ' Esta lectura no los trae: digitalisimo-ia/page-widgets sí los toma en cuenta, y elementor/publish-document los publica.';
				} elseif ( is_array( $result ) && isset( $result['elements'] ) && '' !== self::archived_note( $post_id ) ) {
					$result['pending_note'] = trim( (string) ( $result['pending_note'] ?? '' ) . ' ' . self::archived_note( $post_id ) );
				}
				return $result;
			};
			return $args;
		}
		if ( 'elementor/update-page-settings' === $name ) {
			// Guarda directo en la página publicada: si la persona tiene cambios suyos sin publicar ahí, se le dice que siguen.
			if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
				$args['output_schema']['properties']['pending_note'] = array( 'type' => 'string', 'description' => 'A short note (Spanish) on changes of yours that are saved and not published.' );
			}
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				$post_id = is_array( $params[0] ?? null ) ? (int) ( $params[0]['post_id'] ?? 0 ) : 0;
				$had     = $post_id && current_user_can( 'edit_post', $post_id ) && self::own_pending( $post_id );
				$trap    = $post_id && current_user_can( 'edit_post', $post_id ) && is_array( $params[0]['settings'] ?? null ) ? self::trap_words( Digitalisimo_AI_Popup_Rules::traps( $post_id, self::settings_next( $post_id, $params[0]['settings'] ) ) ) : '';
				if ( '' !== $trap ) {
					return self::error( 'no_way_out', $trap, 409 );
				}
				if ( null !== self::$merged ) {
					$params[0]['settings'] = self::$merged;
				}
				$result  = call_user_func_array( $inner, $params );
				if ( $had && is_array( $result ) ) {
					$result['pending_note'] = self::own_pending( $post_id ) ? 'Estos ajustes ya se ven en el sitio. Tus demás cambios en esa página siguen guardados sin publicar: se publican con elementor/publish-document.' : trim( 'Estos ajustes ya se ven en el sitio. ' . self::archived_note( $post_id ) );
				}
				return $result;
			};
			return $args;
		}
		if ( 'elementor/publish-document' !== $name ) {
			return $args;
		}
		if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
			$args['output_schema']['properties']['old_changes'] = array( 'type' => 'string', 'description' => 'Present when your pending changes were made on an older design of the page and were not published.' );
		}
		$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
			$post_id = is_array( $params[0] ?? null ) ? (int) ( $params[0]['post_id'] ?? 0 ) : 0;
			$may     = $post_id > 0 && current_user_can( 'edit_post', $post_id );
			// Lo que se deshizo entero no es un cambio pendiente: se archiva igual, sin decir que quedó algo fuera.
			$auto    = $may ? self::own_autosave( $post_id ) : null;
			$real    = $auto && self::base_of( $auto->ID ) !== self::design_of( $auto->ID );
			$old     = $may && self::shelve_old_design( $post_id ) && $real;
			$trap    = $may ? self::trap_words( Digitalisimo_AI_Popup_Rules::traps( $post_id, self::publish_next( $auto && ! $old ? (int) $auto->ID : 0 ) ) ) : '';
			if ( '' !== $trap ) {
				return self::error( 'no_way_out', 'No lo publiqué. ' . $trap, 409 );
			}
			$draft   = $auto && ! $old && ! current_user_can( 'unfiltered_html' ) ? self::stored_tree( $auto->ID ) : array();
			if ( $draft ) {
				// Publicar copia el diseño entero a la página, y a esta persona se lo limpia otra vez: lo que la página ya tiene, igual.
				$live  = self::stored_tree( $post_id );
				$bases = array( $live, self::loaded( $live ) );
				$dirty = self::scrubbed( $draft, array(), $bases[0], $bases[1] );
				if ( '' !== $dirty ) {
					return self::error( 'sanitized', 'No lo publiqué. ' . $dirty, 409 );
				}
				$result = self::keeping( $draft, $bases, function () use ( $inner, $params ) { return call_user_func_array( $inner, $params ); }, $post_id );
			} else {
				$result = call_user_func_array( $inner, $params );
			}
			if ( $old && is_array( $result ) ) {
				$result['old_changes'] = 'Tenías cambios sin publicar hechos sobre un diseño anterior de la página (alguien la rediseñó después): no se publicaron, para no borrar lo de ahora. Siguen en el historial de la página, en el editor.';
			}
			return $result;
		};
		return $args;
	}

	/** Lo que diría quien ejecuta esa petición si dejara una ventana encendida sin cierre; '' si no. Sólo lee. */
	private static function asked_trap( $name, array $in ) {
		$next = self::asked_next( $name, $in );
		$trap = null === $next ? '' : self::trap_words( Digitalisimo_AI_Popup_Rules::traps( (int) $in['post_id'], $next ) );
		return '' !== $trap && 'elementor/publish-document' === $name ? 'No lo publiqué. ' . $trap : $trap;
	}

	/** Lo que hay que preguntar antes de esa petición y a qué queda atada la respuesta; [] si nada. Sólo lee. */
	private static function asked_doubt( $name, array $in ) {
		$next  = self::asked_next( $name, $in );
		$doubt = null === $next ? '' : Digitalisimo_AI_Popup_Rules::doubt( (int) $in['post_id'], $next );
		if ( '' === $doubt ) {
			return array();
		}
		$id = (int) $in['post_id'];
		return array( 'doubt' => $doubt, 'state' => md5( (string) wp_json_encode( array( $next, self::stored_tree( $id ), get_post_meta( $id, '_elementor_page_settings', true ), get_post_status( $id ) ) ) ) );
	}

	/** Cómo quedaría a la vista esa página con esa petición (lo que entiende Popup_Rules); null si no es suya o no cambia nada de eso. */
	private static function asked_next( $name, array $in ) {
		$post_id = is_scalar( $in['post_id'] ?? 0 ) ? (int) ( $in['post_id'] ?? 0 ) : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}
		if ( 'elementor/update-page-settings' === $name ) {
			return is_array( $in['settings'] ?? null ) ? self::settings_next( $post_id, $in['settings'] ) : null;
		}
		self::reread_post( $post_id );
		$auto = self::own_autosave( $post_id );
		// Lo hecho sobre un diseño que la página ya no tiene no se publica (shelve_old_design()).
		return self::publish_next( $auto && ! self::is_outdated( $auto->ID, $post_id ) ? (int) $auto->ID : 0 );
	}

	/** Publicar: la página, con lo que esta persona tenga pendiente. */
	private static function publish_next( $auto ) {
		$next = array( 'on' => true );
		if ( $auto ) {
			$next['tree'] = self::stored_tree( $auto );
			$set          = get_metadata( 'post', $auto, '_elementor_page_settings', true );
			$next        += is_array( $set ) && $set ? array( 'settings' => $set ) : array();
		}
		return $next;
	}

	/** Unos ajustes que se escriben a la vista: los de hoy con lo que cambia (null quita). */
	private static function settings_next( $post_id, array $sent ) {
		$set  = get_post_meta( (int) $post_id, '_elementor_page_settings', true );
		$next = array( 'settings' => array_filter( array_merge( is_array( $set ) ? $set : array(), $sent ), function ( $v ) { return null !== $v; } ) );
		if ( is_string( $sent['post_status'] ?? null ) ) {
			$next['on'] = 'publish' === $sent['post_status'];
		}
		return $next;
	}

	private static function trap_words( $trap ) {
		return '' !== $trap ? 'Así ' . Digitalisimo_AI_Popup_Rules::told( $trap ) . ' No cambié nada en el sitio.' : '';
	}

	/** El diseño como está escrito en la base, sin pasar por el constructor. */
	private static function stored_tree( $id ) {
		$raw  = function_exists( 'get_metadata' ) ? get_metadata( 'post', (int) $id, '_elementor_data', true ) : '';
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $tree ) ? array_values( array_filter( $tree, 'is_array' ) ) : array();
	}

	/** Lo confirmado que pasó al historial porque alguien guardó la página con otro diseño (Digitalisimo_AI_Pending_Guard), dicho; o ''. */
	private static function archived_note( $post_id ) {
		$told = class_exists( 'Digitalisimo_AI_Pending_Guard' ) ? Digitalisimo_AI_Pending_Guard::told( $post_id ) : null;
		return $told ? $told['texto'] . ' (revisión ' . $told['revision_id'] . ')' : '';
	}

	const HIDDEN = 'Tus cambios confirmados en esta página siguen sin publicar: después cambió otra cosa suya (el título, la contraseña, el autor…) y el constructor ya no los muestra.';

	/** Un borrador que creó esta conversación se arma sin tarjeta, como con las herramientas del constructor. */
	public static function draft_editors( $names ) {
		$names   = is_array( $names ) ? $names : array();
		$names[] = self::NAME;
		return array_values( array_unique( $names ) );
	}

	/** Sólo agregar, configurar, mover y duplicar cuentan como armar un borrador; quitar y deshacer van a la tarjeta. */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( '' === (string) $mode || self::NAME !== (string) ( is_array( $entry ) ? ( $entry['name'] ?? '' ) : '' ) ) {
			return $mode;
		}
		if ( ! is_array( $input ) || ! in_array( (string) ( $input['action'] ?? '' ), array( 'add', 'configure', 'move', 'duplicate' ), true ) ) {
			return '';
		}
		// Lo delicado (código, destino de datos, una clave, o piezas de dentro que se van) pide su casilla también ahí.
		try {
			$card = self::card( $input );
		} catch ( \Throwable $e ) {
			return '';
		}
		return is_array( $card ) && ! empty( $card['ack'] ) ? '' : $mode;
	}

	/**
	 * ¿Quedó un cambio que se cortó? (filtro `digitalisimo_ai_assistant_verify`). La copia para deshacer se anota antes
	 * de escribir, con la huella de lo pedido: si está y surtió efecto, quedó; si no hay ninguna, no se llegó a escribir.
	 */
	public static function verify( $verdict, $name = '', $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		if ( null !== $verdict || self::NAME !== (string) $name || ! in_array( $input['action'] ?? '', array_diff( self::ACTIONS, array( 'undo' ) ), true ) ) {
			return $verdict;
		}
		$print = self::print_of( $input );
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (string) ( $row['print'] ?? '' ) === $print && (int) ( $row['user'] ?? 0 ) === (int) get_current_user_id() && (int) ( $row['time'] ?? 0 ) > time() - HOUR_IN_SECONDS ) {
				return empty( $row['pending'] ) || self::took_effect( $row ) ? 'yes' : 'no';
			}
		}
		return 'no';
	}

	public static function definition() {
		return array(
			'label'               => 'Widgets del constructor en las páginas',
			'description'         => 'Pone, configura, mueve, duplica y quita CUALQUIER widget del constructor, y sus contenedores (widget_type container, section o column), en una página, entrada o plantilla: carruseles, sliders, formularios, listados de entradas, tablas de precios, cuenta regresiva, mapas, reseñas, tienda… Si lo que piden ya existe como widget, usa el widget; y antes de decir que algo no se puede, mira el catálogo. list (sólo lee): los widgets de este sitio (category, search; what dynamic_tags). get (sólo lee): los ajustes de uno con widget_type, por partes (tab content|style|advanced, section, control, desde); con post_id y element_id, además sus valores. add: widget_type, settings y place {after|before: id} | {inside: id, at: start|end} | {at: start|end}; ids con elementor/get-page-structure. configure: element_id y settings parciales (null quita; una lista va completa, cada elemento con su _id: get los da). move, duplicate, remove. Widgets globales: list con what globals, add con global_id, save_global (hace global una pieza) y unlink. Versiones de la página: list con what revisions y restore con revision_id. Valida contra los ajustes reales: un error dice lo válido. Dice si falta algo (tienda, menú, plantilla, clave). En una página publicada queda sin publicar hasta elementor/publish-document. Los atómicos (e-…) van por build-composition y manage-elements. Se confirma en pantalla y se deshace con undo.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'      => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post_id'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'element_id'  => array( 'type' => 'string', 'maxLength' => 40 ),
					'widget_type' => array( 'type' => 'string', 'maxLength' => 80 ),
					'settings'    => array( 'type' => 'object' ),
					'place'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'after'  => array( 'type' => 'string', 'maxLength' => 40 ),
							'before' => array( 'type' => 'string', 'maxLength' => 40 ),
							'inside' => array( 'type' => 'string', 'maxLength' => 40 ),
							'at'     => array( 'type' => array( 'string', 'integer' ) ),
						),
						'additionalProperties' => false,
					),
					'what'        => array( 'type' => 'string', 'enum' => array( 'widgets', 'dynamic_tags', 'globals', 'revisions' ) ),
					'global_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'revision_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'       => array( 'type' => 'string', 'maxLength' => 200 ),
					'category'    => array( 'type' => 'string', 'maxLength' => 60 ),
					'search'      => array( 'type' => 'string', 'maxLength' => 80 ),
					'hidden'      => array( 'type' => 'boolean' ),
					'tab'         => array( 'type' => 'string', 'maxLength' => 40 ),
					'section'     => array( 'type' => 'string', 'maxLength' => 80 ),
					'control'     => array( 'type' => 'string', 'maxLength' => 120 ),
					'desde'       => array( 'type' => 'integer', 'minimum' => 0 ),
					'change_id'   => array( 'type' => 'string', 'maxLength' => 32 ),
					// La huella de la tarjeta: la pone el servidor al confirmar (Confirm::for_chat() no se la enseña al modelo).
					// WordPress rechaza lo que un esquema cerrado no declara.
					'plan_seal'   => array( 'type' => 'string', 'maxLength' => 64 ),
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

	/** Un cambio con algo delicado (código, destino de datos, clave) es «cambio importante». */
	public static function kind_filter( $kind, $name = '', $input = array() ) {
		$kind = parent::kind_filter( $kind, $name, $input );
		if ( static::NAME !== (string) $name || 'write' !== $kind || ! is_array( $input ) || ! in_array( $input['action'] ?? '', array( 'add', 'configure' ), true ) ) {
			return $kind;
		}
		try {
			$plan = self::plan( $input );
		} catch ( \Throwable $e ) {
			return 'destructive';
		}
		return ! is_wp_error( $plan ) && ( ! empty( $plan['sensitive'] ) || ! empty( $plan['diff']['removed'] ) ) ? 'destructive' : $kind;
	}

	/* ------------------------------------------------------------------ */
	/* Permiso.                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * La entrada con sólo las claves de su acción. Una clave que no existe, o que es de otra acción y trae algo, es un
	 * error que nombra las válidas: nada se ignora en silencio. Una de otra acción que llega vacía no pide nada.
	 *
	 * @return array|WP_Error
	 */
	private static function checked( array $input ) {
		$action = is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( ! isset( self::KEYS[ $action ] ) ) {
			return $input; // La acción que no existe la rechaza la clase base.
		}
		$valid = self::KEYS[ $action ];
		$all   = array_merge( ...array_values( self::KEYS ) );
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, $valid, true ) ) {
				continue;
			}
			if ( in_array( $key, $all, true ) && ( null === $value || '' === $value || array() === $value || false === $value || 0 === $value ) ) {
				unset( $input[ $key ] );
				continue;
			}
			return self::error( 'unknown_key', '«' . self::clip( $key, 40 ) . '» no va en action ' . $action . ': van ' . self::join( array_values( array_diff( $valid, array( 'action', 'plan_seal' ) ) ) ) . '. No cambié nada.' );
		}
		if ( isset( $input['place'] ) ) {
			if ( ! is_array( $input['place'] ) ) {
				return self::error( 'place', 'place va como un objeto: {after|before: id}, {inside: id, at: start|end} o {at: start|end}. No cambié nada.' );
			}
			$extra = array_diff( array_map( 'strval', array_keys( $input['place'] ) ), self::PLACE_KEYS );
			if ( $extra ) {
				return self::error( 'place', 'En place no va «' . self::clip( (string) reset( $extra ), 40 ) . '»: van after, before, inside y at. No cambié nada.' );
			}
		}
		if ( isset( $input['plan_seal'] ) && ! is_string( $input['plan_seal'] ) ) {
			unset( $input['plan_seal'] );
		}
		return $input;
	}

	/**
	 * En el chat del Asistente el plan se comprueba aquí, como en las demás herramientas: lo que no vale se dice ANTES
	 * de la tarjeta. Por el MCP el núcleo cambia cualquier negativa del permiso por un «sin permiso» sin motivo
	 * (WP_Ability::execute()), y el error tiene que nombrar lo válido: ahí el permiso sólo dice quién puede, y lo que no
	 * vale lo devuelve execute() con su mensaje entero (el plan se arma igual, antes de escribir).
	 */
	public static function permission( $input = null ) {
		if ( class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( self::NAME ) ) {
			return parent::permission( $input );
		}
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return false;
		}
		$input = is_array( $input ) ? $input : array();
		$can   = self::can( (string) ( $input['action'] ?? '' ), $input );
		return is_wp_error( $can ) && self::ERR . 'forbidden' !== $can->get_error_code() ? true : $can;
	}

	public static function undo_plan( array $input ) {
		$input = self::checked( $input );
		return is_wp_error( $input ) ? $input : parent::undo_plan( $input );
	}

	protected static function can( $action, array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( ! self::plugin() ) {
			return self::error( 'no_builder', 'El constructor de páginas no está activo en este sitio.', 503 );
		}
		if ( 'undo' === $action ) {
			// Quién puede deshacer qué lo dice undo_check() con el documento de ese cambio.
			return current_user_can( 'edit_posts' ) ? true : self::forbidden( 'Tu usuario no puede editar páginas.' );
		}
		if ( in_array( $action, self::READS, true ) && empty( $input['post_id'] ) ) {
			return current_user_can( 'edit_posts' ) ? true : self::forbidden( 'Tu usuario no puede editar páginas.' );
		}
		if ( ! in_array( $action, self::READS, true ) && ! self::can_design() ) {
			return self::forbidden( 'Tu usuario sólo puede cambiar el contenido en el constructor, no agregar, mover ni quitar piezas: así lo dejó quien administra el sitio.' );
		}
		$post = self::document( $input['post_id'] ?? 0 );
		return is_wp_error( $post ) ? $post : true;
	}

	private static function can_design() {
		$plugin = self::plugin();
		$roles  = $plugin ? ( $plugin->role_manager ?? null ) : null;
		return ! is_object( $roles ) || ! method_exists( $roles, 'user_can' ) || $roles->user_can( 'design' );
	}

	private static function plugin() {
		return class_exists( '\Elementor\Plugin' ) && is_object( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
	}

	/** El documento (entrada, página o plantilla) que esta persona puede editar con el constructor, o el error. */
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
		if ( 'builder' !== (string) get_post_meta( (int) $post->ID, '_elementor_edit_mode', true ) ) {
			return self::error( 'not_builder', self::ucfirst( self::where( $post ) ) . ' no se hizo con el constructor de páginas: aquí sólo se cambian páginas del constructor (una nueva se crea con elementor/create-page).' );
		}
		return $post;
	}

	/* ------------------------------------------------------------------ */
	/* El documento del constructor: leer y guardar.                        */
	/* ------------------------------------------------------------------ */

	/**
	 * El documento que editan las herramientas del constructor: el autoguardado de la persona si es más nuevo que la
	 * entrada; si no, la entrada.
	 */
	private static function builder_doc( $post_id ) {
		$plugin = self::plugin();
		$docs   = $plugin ? ( $plugin->documents ?? null ) : null;
		if ( ! is_object( $docs ) ) {
			return null;
		}
		try {
			$doc = method_exists( $docs, 'get_doc_or_auto_save' ) ? $docs->get_doc_or_auto_save( (int) $post_id, get_current_user_id() ) : null;
			$doc = $doc ? $doc : $docs->get( (int) $post_id, false );
			// Lo pendiente se hizo sobre un diseño que la página ya no tiene: se trabaja sobre la página de hoy.
			$auto = $doc && method_exists( $doc, 'get_post' ) ? (int) $doc->get_post()->ID : (int) $post_id;
			if ( $auto !== (int) $post_id && self::is_outdated( $auto, $post_id ) ) {
				$doc = $docs->get( (int) $post_id, false );
			} elseif ( $auto === (int) $post_id ) {
				$hidden = self::hidden_pending( $post_id );
				$doc    = $hidden ? $docs->get( $hidden, false ) : $doc;
			}
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_object( $doc ) && method_exists( $doc, 'get_elements_data' ) ? $doc : null;
	}

	/** El árbol de elementos que se va a cambiar (el mismo que leen y escriben las herramientas del constructor). */
	private static function tree( $post_id, &$old_format = null ) {
		$doc = self::builder_doc( $post_id );
		if ( ! $doc ) {
			return self::error( 'no_document', 'No pude abrir ese documento con el constructor.', 409 );
		}
		try {
			$tree = $doc->get_elements_data();
		} catch ( \Throwable $e ) {
			return self::error( 'no_document', 'No pude leer el diseño de ese documento.', 409 );
		}
		$tree       = is_array( $tree ) ? array_values( $tree ) : array();
		$now        = self::loaded( $tree );
		$old_format = self::hash( $now ) !== self::hash( $tree );
		return $now;
	}

	/**
	 * El árbol como lo carga el constructor. Los widgets de versiones anteriores (alias de un widget fusionado, los
	 * heredados de otro complemento) traducen sus ajustes guardados al abrirse y así los guardan: sin esto, `get` daba los
	 * nombres de antes con el esquema de ahora, y un ajuste puesto sobre lo que aún no se traducía se perdía al guardar.
	 */
	private static function loaded( array $elements ) {
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( 'widget' === ( $el['elType'] ?? '' ) ) {
				$elements[ $i ]['settings'] = self::loaded_settings( $el );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = self::loaded( $el['elements'] );
			}
		}
		return $elements;
	}

	/** Los ajustes de un widget como los deja el constructor al cargarlo; los mismos si no los traduce. */
	private static function loaded_settings( array $node ) {
		static $seen = array();
		$was  = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$type = (string) ( $node['widgetType'] ?? '' );
		// Una copia enlazada carga los ajustes de su plantilla: no son suyos.
		if ( in_array( $type, self::GLOBALS, true ) || ! self::widget( $type ) || self::is_atomic( self::widget( $type ) ) ) {
			return $node['settings'] ?? array();
		}
		$memo = md5( $type . '|' . wp_json_encode( $was ) );
		if ( ! isset( $seen[ $memo ] ) ) {
			$now = $was;
			try {
				$element = self::plugin()->elements_manager->create_element_instance( array( 'settings' => $was, 'elements' => array() ) + $node );
				$now     = $element && is_callable( array( $element, 'get_data' ) ) ? $element->get_data( 'settings' ) : $was;
			} catch ( \Throwable $e ) {
				$now = $was;
			}
			$seen          = array_slice( $seen, -200, null, true );
			$seen[ $memo ] = is_array( $now ) && self::hash( $now ) !== self::hash( $was ) ? $now : null;
		}
		return null === ( $seen[ $memo ] ?? null ) ? ( $node['settings'] ?? array() ) : $seen[ $memo ];
	}

	/**
	 * Unos ajustes que el constructor no va a conservar tal cual (una versión anterior los traduce a otra cosa al guardar):
	 * el error que lo dice ANTES de escribir, o ''. Sin esto el cambio se confirmaba y quedaba otro ajuste, o ninguno.
	 */
	private static function not_kept( array $node, $widget, array $controls ) {
		$want = (array) $node['settings'];
		$back = (array) self::loaded_settings( $node );
		$lost = array();
		foreach ( array_unique( array_merge( array_keys( $want ), array_keys( $back ) ) ) as $key ) {
			if ( array_key_exists( $key, $want ) !== array_key_exists( $key, $back ) || self::hash( $want[ $key ] ?? null ) !== self::hash( $back[ $key ] ?? null ) ) {
				$label  = trim( wp_strip_all_tags( (string) ( $controls[ $key ]['label'] ?? '' ) ) );
				$lost[] = '' !== $label ? '«' . self::clip( $label, 40 ) . '» (' . $key . ')' : (string) $key;
			}
		}
		if ( ! $lost ) {
			return '';
		}
		$now = self::current_version( $widget );
		return 'Esa pieza es de una versión anterior y el constructor traduce sus ajustes al guardarla: no conservaría ' . self::join( array_slice( $lost, 0, 6 ) ) . '. No cambié nada. ' . ( '' !== $now ? 'Con la versión actual (' . $now . ') sí se puede: agrega una y quita ésta.' : 'Prueba sin ese ajuste.' );
	}

	/** El widget que hoy se ofrece en el panel en lugar de uno que se conserva sólo para páginas ya hechas, o ''. */
	private static function current_version( $widget ) {
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'show_in_panel' ) || $widget->show_in_panel() ) {
			return '';
		}
		static $shown = array(), $count = 0;
		$types = (array) self::plugin()->widgets_manager->get_widget_types();
		if ( count( $types ) !== $count ) {
			$count = count( $types );
			$shown = array();
			foreach ( $types as $type => $one ) {
				if ( is_object( $one ) && ( ! method_exists( $one, 'show_in_panel' ) || $one->show_in_panel() ) ) {
					// Una clase que sirve a varios tipos no dice cuál.
					$shown[ get_class( $one ) ] = isset( $shown[ get_class( $one ) ] ) ? '' : (string) $type;
				}
			}
			$shown = array_filter( $shown, 'strlen' );
		}
		for ( $class = get_parent_class( $widget ); $class; $class = get_parent_class( $class ) ) {
			if ( isset( $shown[ $class ] ) ) {
				return (string) Digitalisimo_AI_Assistant_Tools::marca_out( $shown[ $class ] );
			}
		}
		return '';
	}

	/**
	 * Guarda el árbol como las herramientas del constructor. Antes comprueba que guardar no borraría piezas de un
	 * complemento apagado, y después relee para confirmar.
	 *
	 * @param array|null $was El árbol sobre el que se armó `$tree`. Entre leerlo y escribir puede guardar otra persona desde el
	 *                        editor, que no usa nuestro candado: si ya no es el mismo, no se escribe. null: devolver lo de antes.
	 * @param string     $base La huella del diseño de la página cuando se leyó (`design_of()`).
	 * @param array|null $had  Al devolver lo de antes: el diseño que ya estaba, para que quede byte por byte (keeping()).
	 * @return array|WP_Error El árbol como quedó guardado.
	 */
	private static function save( $post_id, array $tree, $was = null, $base = '', $had = null ) {
		$lost = self::unregistered( $tree );
		if ( $lost ) {
			return self::error( 'would_lose', 'Esta página tiene ' . self::count_words( count( $lost ), 'pieza', 'piezas' ) . ' de un complemento que no está activo (' . self::join( array_slice( array_values( array_unique( $lost ) ), 0, 4 ) ) . '): si la guardo desde aquí, el constructor las borraría. No cambié nada: activa ese complemento o quita esas piezas en el editor.', 409 );
		}
		$doc = self::builder_doc( $post_id );
		if ( ! $doc || ! class_exists( self::MUTATOR ) ) {
			return self::error( 'no_document', 'No pude abrir ese documento con el constructor. No cambié nada.', 409 );
		}
		if ( null !== $was ) {
			self::reread_post( $post_id );
			$now = self::tree( $post_id );
			if ( is_wp_error( $now ) || self::hash( $now ) !== self::hash( $was ) || ( '' !== $base && self::design_of( $post_id ) !== $base ) ) {
				return self::stale();
			}
			$had = $now; // Lo que hay en la base AHORA, no lo que diga quien llama.
			$doc = self::builder_doc( $post_id );
			self::set_aside( $post_id, $doc );
		}
		// ¿Se suma a lo que ya estaba pendiente, o es un autoguardado nuevo sobre el diseño de hoy?
		$added = method_exists( $doc, 'get_post' ) && (int) $doc->get_post()->ID !== (int) $post_id;
		self::$adding = $added ? self::design_of( $doc->get_post()->ID ) : '';
		if ( ! $added ) {
			self::shelve_old_design( $post_id );
			$doc = self::builder_doc( $post_id );
		}
		// Si el constructor no ve lo pendiente, vuelve a copiarle los ajustes de la página: se quedan los que tenía.
		$hidden = self::hidden_pending( $post_id );
		$kept   = $hidden ? get_metadata( 'post', $hidden, '_elementor_page_settings', true ) : '';
		try {
			$saved = self::keeping(
				$tree,
				is_array( $had ) ? array( $had ) : array(),
				function () use ( $doc, $tree ) { return call_user_func( array( self::MUTATOR, 'instance' ) )->save_as_draft( $doc, $tree, true ); },
				$post_id
			);
		} catch ( \Throwable $e ) {
			// Puede haber escrito ya: otro complemento que falla en los avisos de después de guardar. Lo averigua settle().
			return self::error( 'save_failed', 'Un complemento falló al guardar ese documento (' . self::clip( $e->getMessage(), 160 ) . ').', 500 );
		}
		if ( is_wp_error( $saved ) ) {
			return self::error( 'save_failed', 'El constructor no dejó guardar ese documento (' . self::clip( $saved->get_error_message(), 160 ) . '). No cambié nada.', 409 );
		}
		if ( ! $saved ) {
			return self::error( 'save_failed', 'El constructor no guardó ese documento (tu usuario no puede editarlo con él). No cambié nada.', 409 );
		}
		if ( $hidden && is_array( $kept ) && (int) $saved->get_post()->ID === $hidden ) {
			update_metadata( 'post', $hidden, '_elementor_page_settings', wp_slash( $kept ) );
		}
		self::mark_base( $post_id, $saved, $added, $base );
		// El CSS y la caché de ESE documento los quita el propio guardado del constructor (Document::save()): no se vacía
		// la caché de todo el sitio por una pieza.
		$now = self::tree( $post_id );
		return is_wp_error( $now ) ? self::error( 'save_failed', 'No pude confirmar que se guardó. Revisa la página antes de repetir.', 500 ) : $now;
	}

	/**
	 * Anota en el autoguardado sobre qué diseño de la página se hizo (BASE_META). Si se sumó a lo de otra herramienta, no se sabe.
	 * La huella es la que se tomó AL LEER la página (`$read`), nunca la de después de escribir: si alguien la rediseñó en ese
	 * instante, tomarla al final decía que lo confirmado se hizo sobre lo de ahora, y publicarlo borraba lo de esa persona.
	 */
	private static function mark_base( $post_id, $saved, $added, $read = '' ) {
		$auto = is_object( $saved ) && method_exists( $saved, 'get_post' ) ? (int) $saved->get_post()->ID : 0;
		if ( ! $auto || $auto === (int) $post_id || ! function_exists( 'update_metadata' ) ) {
			return;
		}
		$mark = get_metadata( 'post', $auto, self::BASE_META, true );
		$base = $added ? ( is_array( $mark ) && self::$adding === (string) ( $mark['suyo'] ?? '' ) ? (string) $mark['base'] : '' ) : ( '' !== $read ? $read : self::design_of( $post_id ) );
		if ( '' === $base ) {
			delete_metadata( 'post', $auto, self::BASE_META );
			return;
		}
		update_metadata( 'post', $auto, self::BASE_META, array( 'base' => $base, 'suyo' => self::design_of( $auto ) ) );
	}

	/** @var string El diseño del autoguardado justo antes de sumarle un cambio. */
	private static $adding = '';

	/** En el autoguardado (o el borrador): su diseño de antes, mientras se escribe el nuevo. Se quita en cuanto se comprueba qué quedó. */
	const ASIDE_META = '_digitalisimo_ai_aside';

	/** @var array|null Lo apartado en esta petición: `id` (0: no había autoguardado), `data` y la marca de su base. */
	private static $aside = null;

	/**
	 * Aparta el diseño que se va a sobrescribir. Devolver lo de antes guardándolo otra vez con el constructor no sirve si lo que
	 * falla es otro complemento en cada guardado: con esto se devuelve directo a la base (put_back()).
	 */
	private static function set_aside( $post_id, $doc ) {
		self::$aside = null;
		if ( ! $doc || ! method_exists( $doc, 'get_post' ) || ! function_exists( 'get_metadata' ) || ! function_exists( 'update_metadata' ) ) {
			return;
		}
		$id    = (int) $doc->get_post()->ID;
		$live  = in_array( (string) get_post_status( $post_id ), array( 'publish', 'private' ), true );
		$fresh = $id === (int) $post_id && $live; // Se escribirá en un autoguardado: ¿ya había uno?
		$auto  = $fresh ? self::own_autosave( $post_id ) : null;
		$id    = $fresh ? ( $auto ? (int) $auto->ID : 0 ) : $id;
		self::$aside = array( 'post' => (int) $post_id, 'id' => $id, 'data' => $id ? get_metadata( 'post', $id, '_elementor_data', true ) : '', 'base' => $id ? get_metadata( 'post', $id, self::BASE_META, true ) : '' );
		if ( $id && is_string( self::$aside['data'] ) && '' !== self::$aside['data'] ) {
			update_metadata( 'post', $id, self::ASIDE_META, wp_slash( self::$aside['data'] ) );
		}
	}

	/** Devuelve a la base lo que se apartó, sin pasar por el guardado del constructor. ¿Se pudo? */
	private static function put_back( $post_id ) {
		$aside = self::$aside;
		if ( ! $aside || $aside['post'] !== (int) $post_id ) {
			return false;
		}
		if ( ! $aside['id'] ) {
			// No había autoguardado: el que dejó este intento se quita, y la página sigue como estaba.
			$auto = self::own_autosave( $post_id );
			if ( $auto && function_exists( 'wp_delete_post_revision' ) ) {
				wp_delete_post_revision( (int) $auto->ID );
			}
			return true;
		}
		if ( ! is_string( $aside['data'] ) || '' === $aside['data'] ) {
			return false;
		}
		$tree = json_decode( $aside['data'], true );
		$tree = is_array( $tree ) ? $tree : array();
		self::keeping( $tree, array( $tree ), function () use ( $aside ) { return update_metadata( 'post', $aside['id'], '_elementor_data', wp_slash( $aside['data'] ) ); }, $post_id );
		if ( is_array( $aside['base'] ) ) {
			update_metadata( 'post', $aside['id'], self::BASE_META, $aside['base'] );
		} else {
			delete_metadata( 'post', $aside['id'], self::BASE_META );
		}
		foreach ( array( '_elementor_css', '_elementor_element_cache' ) as $stale ) {
			delete_metadata( 'post', $aside['id'], $stale );
		}
		return true;
	}

	/** Ya se sabe qué quedó: lo apartado sobra. */
	private static function clear_aside() {
		if ( self::$aside && self::$aside['id'] && function_exists( 'delete_metadata' ) ) {
			delete_metadata( 'post', self::$aside['id'], self::ASIDE_META );
		}
		self::$aside = null;
	}

	/**
	 * Después de un guardado que falló o que no dejó lo esperado, lo que de verdad quedó, leído de la base: `before` (nada
	 * se escribió, o se devolvió a como estaba), `after` (sí quedó) o '' (a medias, y no se pudo devolver). Nunca se da por
	 * hecho que un error quiere decir que no se escribió.
	 *
	 * @param bool $back Si no quedó ni como antes ni como se pedía, volver a guardar lo de antes.
	 * @return array{0:string,1:bool} El estado y si hubo que devolverlo.
	 */
	private static function settle( $post_id, array $before, array $after, $back = true ) {
		self::unstick( $post_id );
		$now = self::tree( $post_id );
		if ( is_wp_error( $now ) ) {
			return array( '', false );
		}
		if ( self::hash( $now ) === self::hash( $before ) ) {
			return array( 'before', false );
		}
		if ( self::hash( $now ) === self::hash( $after ) ) {
			return array( 'after', false );
		}
		if ( $back ) {
			self::save( $post_id, $before, null, '', $before );
			self::unstick( $post_id );
			$now = self::tree( $post_id );
			if ( ! is_wp_error( $now ) && self::hash( $now ) === self::hash( $before ) ) {
				return array( 'before', true );
			}
			if ( self::put_back( $post_id ) ) {
				self::unstick( $post_id );
				$now = self::tree( $post_id );
				if ( ! is_wp_error( $now ) && self::hash( $now ) === self::hash( $before ) ) {
					return array( 'before', true );
				}
			}
		}
		return array( '', false );
	}

	/** Un guardado que reventó deja el documento marcado «guardando» y con lo suyo en memoria. */
	private static function unstick( $post_id ) {
		$doc = self::builder_doc( $post_id );
		if ( $doc && method_exists( $doc, 'set_is_saving' ) ) {
			$doc->set_is_saving( false );
		}
		self::reread_post( $post_id );
	}

	/** Los tipos de las piezas que el constructor no conoce (su complemento no está activo): al guardar las borraría. */
	private static function unregistered( array $tree ) {
		$plugin = self::plugin();
		$out    = array();
		if ( ! $plugin ) {
			return $out;
		}
		self::walk(
			$tree,
			function ( array $el ) use ( $plugin, &$out ) {
				if ( 'widget' === ( $el['elType'] ?? '' ) ) {
					if ( ! $plugin->widgets_manager->get_widget_types( (string) ( $el['widgetType'] ?? '' ) ) ) {
						$out[] = (string) ( $el['widgetType'] ?? '?' );
					}
				} elseif ( isset( $plugin->elements_manager ) && ! $plugin->elements_manager->get_element_types( (string) ( $el['elType'] ?? '' ) ) ) {
					$out[] = (string) ( $el['elType'] ?? '?' );
				}
			}
		);
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El árbol.                                                            */
	/* ------------------------------------------------------------------ */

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

	/** Dónde está un elemento: `node`, `parent` ('' es la raíz), `index`, `parent_node` (null en la raíz). */
	private static function locate( array $elements, $id, $parent = '', $parent_node = null ) {
		foreach ( array_values( $elements ) as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
				return array( 'node' => $el, 'parent' => (string) $parent, 'index' => $i, 'parent_node' => $parent_node );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$hit = self::locate( $el['elements'], $id, (string) ( $el['id'] ?? '' ), $el );
				if ( $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	/** Un elemento que está una sola vez en el árbol, o el error. */
	private static function locate_unique( array $tree, $id, $what = 'ese elemento' ) {
		$id = self::element_id( $id );
		if ( '' === $id ) {
			return self::error( 'missing_element', 'Falta element_id: el elemento (elementor/get-page-structure los da).' );
		}
		$count = 0;
		self::walk(
			$tree,
			function ( array $el ) use ( $id, &$count ) {
				if ( (string) ( $el['id'] ?? '' ) === $id ) {
					++$count;
				}
			}
		);
		if ( 0 === $count ) {
			return self::error( 'not_found', 'No encontré ' . $what . ' («' . $id . '») en ese documento. Lee su estructura con elementor/get-page-structure y usa un id que veas ahí.', 404 );
		}
		if ( $count > 1 ) {
			return self::error( 'duplicate', 'Ese documento tiene dos elementos con el mismo id: corrígelo en el editor.', 409 );
		}
		return self::locate( $tree, $id );
	}

	private static function element_id( $raw ) {
		$id = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		return preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $id ) ? $id : '';
	}

	/** Mete un elemento en `$parent` ('' es la raíz) en esa posición. false si el padre no está. */
	private static function insert( array $elements, $parent, $index, array $node ) {
		$elements = array_values( $elements );
		if ( '' === (string) $parent ) {
			array_splice( $elements, max( 0, min( count( $elements ), (int) $index ) ), 0, array( $node ) );
			return $elements;
		}
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $parent ) {
				$kids = array_values( is_array( $el['elements'] ?? null ) ? $el['elements'] : array() );
				array_splice( $kids, max( 0, min( count( $kids ), (int) $index ) ), 0, array( $node ) );
				$elements[ $i ]['elements'] = $kids;
				return $elements;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$done = self::insert( $el['elements'], $parent, $index, $node );
				if ( false !== $done ) {
					$elements[ $i ]['elements'] = $done;
					return $elements;
				}
			}
		}
		return false;
	}

	/** Quita un elemento (con lo que tenga dentro). false si no está. */
	private static function detach( array $elements, $id ) {
		$elements = array_values( $elements );
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
				array_splice( $elements, $i, 1 );
				return $elements;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$done = self::detach( $el['elements'], $id );
				if ( false !== $done ) {
					$elements[ $i ]['elements'] = $done;
					return $elements;
				}
			}
		}
		return false;
	}

	/** Cambia un elemento entero (con lo que tiene dentro) por otro. */
	private static function put_node( array $elements, $id, array $node ) {
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
				$elements[ $i ] = $node;
				return $elements;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = self::put_node( $el['elements'], $id, $node );
			}
		}
		return $elements;
	}

	/** Los ids de un elemento y de todo lo que tiene dentro. */
	private static function ids_of( $node ) {
		$out = array();
		self::walk(
			is_array( $node ) ? array( $node ) : array(),
			function ( array $el ) use ( &$out ) {
				$out[] = (string) ( $el['id'] ?? '' );
			}
		);
		return $out;
	}

	/**
	 * El árbol en plano, en su orden: id => padre, huella de lo propio del elemento (sin sus ajustes ni lo de dentro) y
	 * sus ajustes.
	 */
	private static function flat( array $elements, $parent = '', array &$out = array() ) {
		foreach ( array_values( $elements ) as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$id  = (string) ( $el['id'] ?? '' );
			$own = $el;
			unset( $own['elements'], $own['settings'] );
			$out[ $id ] = array( 'parent' => (string) $parent, 'own' => self::hash( $own ), 'settings' => is_array( $el['settings'] ?? null ) ? $el['settings'] : array() );
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::flat( $el['elements'], $id, $out );
			}
		}
		return $out;
	}

	/**
	 * La diferencia entre dos árboles: los elementos que entran (`added`), salen (`removed`), cambian de padre (`moved`),
	 * cambian algo propio que no es un ajuste (`other`), los ajustes que cambian por elemento (`settings`: id => claves) y
	 * los padres donde el orden de los que se quedan ya no es el mismo (`shuffled`).
	 *
	 * @param array $loose Elementos que se espera que cambien de posición: no cuentan para el orden.
	 */
	private static function diff( array $before, array $after, array $loose = array() ) {
		$a    = self::flat( $before );
		$b    = self::flat( $after );
		$out  = array( 'added' => array_map( 'strval', array_keys( array_diff_key( $b, $a ) ) ), 'removed' => array_map( 'strval', array_keys( array_diff_key( $a, $b ) ) ), 'moved' => array(), 'other' => array(), 'settings' => array(), 'shuffled' => array() );
		foreach ( array_intersect_key( $a, $b ) as $id => $was ) {
			$now = $b[ $id ];
			if ( $was['parent'] !== $now['parent'] ) {
				$out['moved'][] = (string) $id;
			}
			if ( $was['own'] !== $now['own'] ) {
				$out['other'][] = (string) $id;
			}
			$keys = array();
			foreach ( array_unique( array_merge( array_keys( $was['settings'] ), array_keys( $now['settings'] ) ) ) as $key ) {
				if ( array_key_exists( $key, $was['settings'] ) !== array_key_exists( $key, $now['settings'] ) || wp_json_encode( $was['settings'][ $key ] ?? null ) !== wp_json_encode( $now['settings'][ $key ] ?? null ) ) {
					$keys[] = (string) $key;
				}
			}
			if ( $keys ) {
				$out['settings'][ (string) $id ] = $keys;
			}
		}
		$skip  = array_fill_keys( array_merge( $out['added'], $out['removed'], $out['moved'], array_map( 'strval', $loose ) ), true );
		$order = function ( array $flat ) use ( $skip ) {
			$by = array();
			foreach ( $flat as $id => $row ) {
				if ( ! isset( $skip[ (string) $id ] ) ) {
					$by[ $row['parent'] ][] = (string) $id;
				}
			}
			return $by;
		};
		$was = $order( $a );
		$now = $order( $b );
		foreach ( array_unique( array_merge( array_keys( $was ), array_keys( $now ) ) ) as $parent ) {
			if ( ( $was[ $parent ] ?? array() ) !== ( $now[ $parent ] ?? array() ) ) {
				$out['shuffled'][] = (string) $parent;
			}
		}
		return $out;
	}

	/** ¿La diferencia entre dos árboles toca sólo esos elementos? (ningún otro entra, sale, cambia ni se mueve) */
	private static function confined( array $before, array $after, array $ids ) {
		$ids  = array_map( 'strval', $ids );
		$diff = self::diff( $before, $after, $ids );
		return ! $diff['shuffled'] && ! array_diff( array_merge( $diff['added'], $diff['removed'], $diff['moved'], $diff['other'], array_map( 'strval', array_keys( $diff['settings'] ) ) ), $ids );
	}

	/** Un id nuevo que no esté en el árbol. */
	private static function new_id( array $tree, array $also = array() ) {
		$used = array_fill_keys( $also, true );
		self::walk(
			$tree,
			function ( array $el ) use ( &$used ) {
				$used[ (string) ( $el['id'] ?? '' ) ] = true;
			}
		);
		do {
			$id = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 7 );
		} while ( isset( $used[ $id ] ) );
		return $id;
	}

	/** La copia de un elemento con ids nuevos en todo lo que tiene dentro. */
	private static function fresh_ids( array $node, array $tree, array &$made ) {
		$node['id'] = self::new_id( $tree, $made );
		$made[]     = $node['id'];
		if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
			foreach ( $node['elements'] as $i => $child ) {
				if ( is_array( $child ) ) {
					$node['elements'][ $i ] = self::fresh_ids( $child, $tree, $made );
				}
			}
		}
		return $node;
	}

	/**
	 * Un árbol sin lo que el constructor acomoda al guardar sin cambiar nada (el orden de las claves de cada elemento y
	 * el `isInner` apagado): para saber si lo guardado es lo mismo que se mandó.
	 */
	private static function canon( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value['elType'] ) && empty( $value['isInner'] ) ) {
			unset( $value['isInner'] );
		}
		$value = array_map( array( __CLASS__, 'canon' ), $value );
		if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return $value;
	}

	/**
	 * La huella de un elemento (con lo que tiene dentro) o de unos ajustes, sin lo que el constructor acomoda (canon()): un
	 * widget de antes traduce sus ajustes en cada guardado y los deja en otro orden, y eso no es que alguien lo cambiara.
	 */
	private static function hash( $value ) {
		return md5( (string) wp_json_encode( self::canon( $value ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Los widgets.                                                         */
	/* ------------------------------------------------------------------ */

	/** El widget registrado con ese tipo, o null. */
	private static function widget( $type ) {
		$plugin = self::plugin();
		$type   = is_scalar( $type ) ? (string) $type : '';
		if ( ! $plugin || '' === $type || ! preg_match( '/^[A-Za-z0-9_\-]{1,80}$/', $type ) ) {
			return null;
		}
		$widget = $plugin->widgets_manager->get_widget_types( $type );
		return is_object( $widget ) ? $widget : null;
	}

	private static function is_atomic( $widget ) {
		return is_object( $widget ) && ( is_a( $widget, self::ATOMIC_BASE ) || is_a( $widget, self::ATOMIC_EL ) );
	}

	/**
	 * Lo que arma la página y no es un widget: el contenedor y, en páginas hechas antes de él, la sección con sus columnas.
	 * Se ponen, configuran, mueven, duplican y quitan igual que un widget, con los controles que registra cada uno.
	 */
	const BOXES = array( 'container', 'section', 'column' );

	private static function is_box( $node ) {
		return is_array( $node ) && in_array( (string) ( $node['elType'] ?? '' ), self::BOXES, true );
	}

	/** El tipo de una pieza: el de su widget o, si es un contenedor, el suyo. */
	private static function type_of( array $node ) {
		return self::is_box( $node ) ? (string) $node['elType'] : (string) ( $node['widgetType'] ?? '' );
	}

	/** Lo que registra el constructor para ese contenedor, sección o columna, o null. */
	private static function box( $type ) {
		$plugin = self::plugin();
		$one    = $plugin && in_array( (string) $type, self::BOXES, true ) && isset( $plugin->elements_manager ) ? $plugin->elements_manager->get_element_types( (string) $type ) : null;
		return is_object( $one ) ? $one : null;
	}

	/** Lo registrado para una pieza del árbol: su widget o su contenedor. */
	private static function kind_of( array $node ) {
		return self::is_box( $node ) ? self::box( $node['elType'] ) : self::widget( $node['widgetType'] ?? '' );
	}

	/** Cómo se dice una pieza en la tarjeta: «la pieza «Encabezado»» o «el contenedor que empieza con «Hola»». */
	private static function piece_words( $type, $name ) {
		return ( in_array( (string) $type, self::BOXES, true ) ? '' : 'la pieza ' ) . $name;
	}

	/** Un widget que esta herramienta sabe usar (registrado y no atómico), o el error que dice por dónde. */
	private static function usable( $type ) {
		$type = is_scalar( $type ) ? trim( (string) $type ) : '';
		if ( '' === $type ) {
			return self::error( 'missing_widget', 'Falta widget_type: el tipo del widget (action list da los de este sitio).' );
		}
		// El modelo ve los nombres con la marca propia; aquí valen los dos.
		$type   = (string) Digitalisimo_AI_Assistant_Tools::marca_in( $type );
		// El constructor registra como «widgets» la sección interior y los ajustes comunes: no son piezas que se pongan.
		if ( in_array( $type, self::PSEUDO, true ) ) {
			return self::error( 'not_widget', '«' . self::clip( $type ) . '» no es una pieza que se ponga en una página: es ' . ( 'inner-section' === $type ? 'una sección dentro de una columna (se pone con widget_type section y place inside con esa columna)' : 'el grupo de ajustes comunes a todos los widgets' ) . '. Aquí se ponen widgets (action list da los de este sitio).' );
		}
		if ( in_array( $type, self::GLOBALS, true ) ) {
			return self::error( 'not_widget', '«' . self::clip( $type ) . '» es una copia enlazada de un widget global: para ponerla, add con global_id (los hay con list y what globals), sin widget_type.' );
		}
		if ( self::box( $type ) ) {
			return self::box( $type );
		}
		$widget = self::widget( $type );
		if ( ! $widget ) {
			$plugin = self::plugin();
			if ( $plugin && isset( $plugin->elements_manager ) && $plugin->elements_manager->get_element_types( $type ) ) {
				return self::error( 'not_widget', '«' . self::clip( $type ) . '» es un contenedor del constructor nuevo: ' . self::ATOMIC_HINT );
			}
			return self::error( 'unknown_widget', 'Este sitio no tiene ningún widget «' . self::clip( $type ) . '».' . Digitalisimo_AI_Widget_Schema::suggest( $type, array_keys( (array) $plugin->widgets_manager->get_widget_types() ) ), 404 );
		}
		if ( self::is_atomic( $widget ) ) {
			return self::error( 'atomic', self::ATOMIC_HINT );
		}
		return $widget;
	}

	/** Los controles reales de un tipo de widget (clave => control), o el error si aquí no se pueden saber completos. */
	private static function controls_of( $widget ) {
		$type = (string) $widget->get_name();
		if ( isset( self::$controls[ $type ] ) ) {
			return self::$controls[ $type ];
		}
		if ( class_exists( '\Elementor\Core\Frontend\Performance' ) && \Elementor\Core\Frontend\Performance::should_optimize_controls() ) {
			// En el frente el núcleo recorta los controles: no estarían todos ni dirían su pestaña.
			return self::error( 'unsafe_context', 'Aquí no se pueden leer completos los ajustes de los widgets. Usa la herramienta por el Asistente o el MCP del sitio.', 409 );
		}
		try {
			$controls = Digitalisimo_AI_Widget_Schema::controls( $widget );
		} catch ( \Throwable $e ) {
			return self::error( 'broken_widget', 'El widget «' . self::clip( $type ) . '» falló al dar sus ajustes (' . self::clip( $e->getMessage(), 120 ) . ').', 500 );
		}
		if ( ! $controls ) {
			return self::error( 'broken_widget', 'El widget «' . self::clip( $type ) . '» no declara ajustes.', 409 );
		}
		self::$controls[ $type ] = $controls;
		return $controls;
	}

	/** Cómo se llama un widget para la persona. */
	/**
	 * Las opciones que el editor pone en JavaScript según lo que hay en la página: el control sólo registra «elige uno», y
	 * con eso se rechazaba cualquier valor (ningún filtro se podía ligar a su listado).
	 */
	private static function page_options( array $controls, array $tree ) {
		$blank = function ( $key ) use ( $controls ) {
			return isset( $controls[ $key ] ) && in_array( (string) ( $controls[ $key ]['type'] ?? '' ), array( 'select', 'select2' ), true ) && ! array_filter( array_keys( Digitalisimo_AI_Widget_Schema::options( $controls[ $key ] ) ), 'strlen' );
		};
		if ( ! $blank( 'selected_element' ) ) {
			return $controls;
		}
		$found = array( '' => 'Sin elegir' );
		self::walk(
			$tree,
			function ( array $el ) use ( &$found ) {
				if ( preg_match( '/(^|-)loop-(grid|carousel)$/', (string) ( $el['widgetType'] ?? '' ) ) ) {
					$found[ (string) $el['id'] ] = trim( self::name_of( $el ), '«»' );
				}
			}
		);
		$controls['selected_element']['options'] = $found;
		if ( $blank( 'taxonomy' ) && function_exists( 'get_taxonomies' ) ) {
			$controls['taxonomy']['options'] = array( '' => 'Sin elegir' );
			foreach ( (array) get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $taxonomy ) {
				$controls['taxonomy']['options'][ (string) $name ] = (string) ( $taxonomy->label ?? $name );
			}
		}
		return $controls;
	}

	private static function title( $widget ) {
		try {
			$title = trim( wp_strip_all_tags( (string) $widget->get_title() ) );
		} catch ( \Throwable $e ) {
			$title = '';
		}
		return '' !== $title ? $title : (string) $widget->get_name();
	}

	/** «el carrusel «Nuestros clientes»»: el título del widget y, si lo tiene, el principio de su texto. */
	private static function name_of( array $el ) {
		if ( 'widget' !== ( $el['elType'] ?? '' ) ) {
			$text = '';
			self::walk(
				array( $el ),
				function ( array $child ) use ( &$text ) {
					if ( '' === $text && 'widget' === ( $child['elType'] ?? '' ) ) {
						$text = self::text_of( $child );
					}
				}
			);
			$kind = in_array( (string) ( $el['elType'] ?? '' ), array( 'section', 'column' ), true ) ? ( 'column' === $el['elType'] ? 'la columna' : 'la sección' ) : 'el contenedor';
			return $kind . ( '' !== $text ? ' que empieza con «' . self::clip( $text, 40 ) . '»' : '' );
		}
		$widget = self::widget( $el['widgetType'] ?? '' );
		$title  = $widget ? self::title( $widget ) : (string) ( $el['widgetType'] ?? 'widget' );
		$text   = self::text_of( $el );
		return '«' . self::clip( $title, 40 ) . '»' . ( '' !== $text ? ' («' . self::clip( $text, 40 ) . '»)' : '' );
	}

	/** El primer texto visible de un widget (título, texto, botón), sin HTML. */
	private static function text_of( array $el ) {
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		foreach ( array( 'title', 'title_text', 'heading', 'text', 'editor', 'button_text', 'description', 'caption', 'alert_title', 'testimonial_content', 'label' ) as $key ) {
			$value = $settings[ $key ] ?? null;
			if ( is_array( $value ) && isset( $value['value'] ) ) {
				$value = $value['value']; // Atómico: {$$type, value}.
			}
			if ( is_string( $value ) && '' !== trim( wp_strip_all_tags( $value ) ) ) {
				return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Lecturas.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( 'list' === $action && 'revisions' === ( $input['what'] ?? '' ) ) {
			return self::revisions( $input );
		}
		if ( 'list' === $action && 'globals' === ( $input['what'] ?? '' ) ) {
			return self::globals_list();
		}
		if ( 'list' === $action ) {
			return 'dynamic_tags' === ( $input['what'] ?? '' ) ? self::dynamic_tags( $input ) : self::catalog( $input );
		}
		$values = null;
		$extra  = array();
		if ( ! empty( $input['post_id'] ) || ! empty( $input['element_id'] ) ) {
			$post = self::document( $input['post_id'] ?? 0 );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$tree = self::tree( $post->ID );
			if ( is_wp_error( $tree ) ) {
				return $tree;
			}
			$at = self::locate_unique( $tree, $input['element_id'] ?? '' );
			if ( is_wp_error( $at ) ) {
				return $at;
			}
			if ( 'widget' !== ( $at['node']['elType'] ?? '' ) && ! self::is_box( $at['node'] ) ) {
				return self::error( 'atomic', self::ATOMIC_HINT );
			}
			$type   = self::type_of( $at['node'] );
			if ( in_array( $type, self::GLOBALS, true ) ) {
				return self::global_hint( $at['node'] );
			}
			$values = is_array( $at['node']['settings'] ?? null ) ? $at['node']['settings'] : array();
			$extra  = array( 'element_id' => (string) $at['node']['id'], 'donde' => self::where( $post ) );
		} else {
			$type = $input['widget_type'] ?? '';
		}
		$widget = self::usable( $type );
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}
		$controls = self::controls_of( $widget );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		if ( 'section' === $type ) {
			$controls = self::with_structure( $controls );
		}
		$controls = self::page_options( $controls, isset( $tree ) ? $tree : array() );
		$values   = null !== $values ? self::with_list_ids( $values, $controls, $at['node'] ) : null;
		$page = Digitalisimo_AI_Widget_Schema::page( $controls, array_intersect_key( $input, array( 'tab' => 1, 'section' => 1, 'control' => 1, 'desde' => 1 ) ), $values );
		if ( is_wp_error( $page ) ) {
			return self::error( $page->get_error_code(), $page->get_error_message() );
		}
		$out = array( 'widget_type' => (string) $widget->get_name(), 'titulo' => self::title( $widget ) ) + $extra + $page;
		$needs = self::requirements( $widget, $controls, is_array( $values ) ? $values : array(), false );
		if ( $needs['missing'] || $needs['notes'] ) {
			$out['necesita'] = array_merge( $needs['missing'], $needs['notes'] );
		}
		$note = null === $values ? '' : self::menu_note( $at['node'], $values );
		if ( '' !== $note ) {
			$out['menu'] = $note;
		}
		$told = isset( $post ) ? self::archived_note( $post->ID ) : '';
		if ( '' !== $told ) {
			$out['aviso'] = $told;
		}
		$route = self::route( (string) $widget->get_name() );
		if ( $route ) {
			$out['mejor_con'] = $route[1];
		}
		$now = self::current_version( $widget );
		if ( '' !== $now ) {
			$out['version_actual'] = $now;
		}
		$fields = isset( $controls['wp'] ) ? self::wp_fields( $widget ) : null;
		if ( $fields ) {
			$out['campos_de_wp'] = $fields;
		}
		return $out;
	}

	/** La herramienta propia de un widget (ROUTES), si este sitio la tiene: [nombre para el modelo, la frase] o null. */
	private static function route( $type ) {
		$routes = (array) apply_filters( 'digitalisimo_ai_page_widgets_routes', self::ROUTES );
		$route  = $routes[ (string) $type ] ?? null;
		if ( ! is_array( $route ) || ! is_string( $route[0] ?? null ) || ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $route[0] ) ) {
			return null;
		}
		$tool = Digitalisimo_AI_Assistant_Tools::tool_name( $route[0] );
		return array( $tool, sprintf( (string) ( $route[1] ?? 'Tiene su propia herramienta: %s.' ), $tool ) );
	}

	/**
	 * Los campos del formulario de un widget de WordPress puesto con el constructor (`wp-widget-…`, ajuste `wp`): campo =>
	 * qué lleva. Salen de su formulario real (los nombres de sus campos); null si el widget no es de ésos o no se pudo leer.
	 */
	private static function wp_fields( $widget ) {
		static $memo = array();
		$type = is_object( $widget ) ? (string) $widget->get_name() : '';
		if ( '' === $type || ! method_exists( $widget, 'get_widget_instance' ) ) {
			return null;
		}
		if ( array_key_exists( $type, $memo ) ) {
			return $memo[ $type ];
		}
		$memo[ $type ] = null;
		$level         = ob_get_level();
		try {
			$instance = $widget->get_widget_instance();
			if ( ! is_object( $instance ) || ! method_exists( $instance, 'form' ) ) {
				return null;
			}
			ob_start();
			$instance->form( array() );
			$html = (string) ob_get_clean();
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			return null;
		}
		$fields = array();
		if ( preg_match_all( '/<(input|select|textarea)\b[^>]*\bname=(["\'])widget-[^"\'\[]*\[[^\]]*\]\[([^\]"\']+)\](\[\])?\2[^>]*>/i', $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $found as $hit ) {
				$name = (string) $hit[3][0];
				$tag  = strtolower( (string) $hit[1][0] );
				$kind = 'texto';
				if ( 'textarea' === $tag ) {
					$kind = 'texto largo';
				} elseif ( 'select' === $tag ) {
					$end  = stripos( $html, '</select>', (int) $hit[0][1] );
					$opts = array();
					if ( false !== $end && preg_match_all( '/<option\b[^>]*\bvalue=(["\'])(.*?)\1/i', substr( $html, (int) $hit[0][1], $end - (int) $hit[0][1] ), $o ) ) {
						$opts = array_slice( array_map( 'html_entity_decode', $o[2] ), 0, 30 );
					}
					$kind = 'una de: ' . self::clip( implode( ' | ', $opts ), 300 );
				} elseif ( preg_match( '/\btype=(["\'])(\w+)\1/i', (string) $hit[0][0], $t ) ) {
					$kinds = array( 'checkbox' => 'casilla (1 o vacío)', 'number' => 'número', 'hidden' => 'texto o número', 'url' => 'dirección' );
					$kind  = $kinds[ strtolower( $t[2] ) ] ?? 'texto';
				}
				$fields[ $name ] = $fields[ $name ] ?? $kind;
			}
		}
		$memo[ $type ] = $fields ? $fields : null;
		return $memo[ $type ];
	}

	/** Los campos de `wp` que ese widget de WordPress no tiene: el texto del error, o ''. */
	private static function wp_check( $widget, array $settings ) {
		$fields = isset( $settings['wp'] ) && is_array( $settings['wp'] ) ? self::wp_fields( $widget ) : null;
		$extra  = $fields ? array_diff( array_map( 'strval', array_keys( $settings['wp'] ) ), array_keys( $fields ) ) : array();
		if ( ! $extra ) {
			return '';
		}
		return 'En wp, ese widget no tiene ' . ( 1 === count( $extra ) ? 'el campo' : 'los campos' ) . ' «' . self::clip( implode( '», «', array_slice( $extra, 0, 6 ) ), 200 ) . '»: tiene ' . implode( ', ', array_keys( $fields ) ) . '.';
	}

	/** El catálogo: categoría => filas «tipo · Título · palabras», con tope y `sigue_desde`. */
	private static function catalog( array $input ) {
		$plugin = self::plugin();
		$want   = self::norm( $input['category'] ?? '' );
		$search = self::norm( $input['search'] ?? '' );
		$hidden = ! empty( $input['hidden'] );
		$from   = max( 0, (int) ( $input['desde'] ?? 0 ) );
		$rows   = array();
		$counts = array();
		$total  = 0;
		$masked = 0;
		foreach ( (array) $plugin->widgets_manager->get_widget_types() as $type => $widget ) {
			$type = (string) $type;
			if ( ! is_object( $widget ) || in_array( $type, self::PSEUDO, true ) ) {
				continue;
			}
			try {
				$title = self::title( $widget );
				$cats  = array_values( array_map( 'strval', (array) $widget->get_categories() ) );
				$words = method_exists( $widget, 'get_keywords' ) ? array_slice( array_values( array_filter( array_map( 'strval', (array) $widget->get_keywords() ), 'strlen' ) ), 0, 5 ) : array();
				$shown = ! method_exists( $widget, 'show_in_panel' ) || $widget->show_in_panel();
			} catch ( \Throwable $e ) {
				continue;
			}
			++$total;
			if ( ! $shown && ! $hidden && '' === $search ) {
				++$masked;
				continue;
			}
			$cat   = self::is_atomic( $widget ) ? 'v4-elements' : (string) ( $cats[0] ?? 'general' );
			$label = self::CATEGORIES[ $cat ] ?? $cat;
			if ( '' !== $want && false === strpos( self::norm( $label ), $want ) && false === strpos( self::norm( $cat ), $want ) ) {
				continue;
			}
			if ( '' !== $search && false === strpos( self::norm( $type . ' ' . $title . ' ' . implode( ' ', $words ) ), $search ) ) {
				continue;
			}
			$counts[ $label ] = ( $counts[ $label ] ?? 0 ) + 1;
			$rows[]           = array( $label, (string) Digitalisimo_AI_Assistant_Tools::marca_out( $type ) . ' · ' . self::clip( $title, 50 ) . ( $words ? ' · ' . self::clip( implode( ', ', $words ), 60 ) : '' ) . ( $shown ? '' : ( '' !== self::current_version( $widget ) ? ' · (versión anterior de ' . self::current_version( $widget ) . ')' : ' · (oculto en el panel)' ) ) . ( self::route( $type ) ? ' · para ponerlo: ' . self::route( $type )[0] : '' ) );
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);
		$out  = array( 'widgets' => array(), 'total' => count( $rows ) );
		$used = 200;
		$next = null;
		foreach ( $rows as $i => $row ) {
			if ( $i < $from ) {
				continue;
			}
			$size = strlen( (string) wp_json_encode( $row[1] ) ) + ( isset( $out['widgets'][ $row[0] ] ) ? 1 : strlen( (string) wp_json_encode( $row[0] ) ) + 4 );
			if ( $out['widgets'] && $used + $size > self::LIST_BUDGET ) {
				$next = $i;
				break;
			}
			$out['widgets'][ $row[0] ][] = $row[1];
			$used                       += $size;
		}
		if ( 0 === $from ) {
			$out['categorias'] = $counts;
		}
		$notes = array( 'Cada fila: tipo · título · palabras. Los «atómicos» van por elementor/build-composition; los demás, por esta herramienta (add con su tipo; sus ajustes, con get). También los que arman la página: container y, en páginas con secciones, section y column.' );
		if ( null !== $next ) {
			$out['sigue_desde'] = $next;
			$notes[]            = 'Hay más: pide lo mismo con desde ' . $next . ', o filtra con category o search.';
		}
		if ( $masked ) {
			$notes[] = 'No se listan ' . $masked . ' que el editor esconde de su panel (versiones de antes que siguen pintando páginas hechas con ellas): con hidden true.';
		}
		if ( ! $rows && preg_match( '/contenedor|seccion|columna|container|section|column/', $search . ' ' . $want ) ) {
			$notes = array( 'Los que arman la página van con esta misma herramienta: widget_type container (contenedor) y, en páginas hechas con secciones, section y column. Sus ajustes, con get.' );
		} elseif ( ! $rows ) {
			$notes = array( 'Ningún widget coincide' . ( '' !== $search ? ' con «' . self::clip( (string) $input['search'] ) . '»' : '' ) . '. Prueba otra palabra o lista todo (sin search ni category): este sitio tiene ' . $total . '.' );
		}
		$out['nota'] = implode( ' ', $notes );
		return $out;
	}

	/** Las etiquetas dinámicas registradas: categoría (text, url, image…) => «nombre · Título». */
	private static function dynamic_tags( array $input ) {
		$plugin = self::plugin();
		$tags   = $plugin && isset( $plugin->dynamic_tags ) && is_object( $plugin->dynamic_tags ) && method_exists( $plugin->dynamic_tags, 'get_tags_config' ) ? (array) $plugin->dynamic_tags->get_tags_config() : array();
		$search = self::norm( $input['search'] ?? '' );
		$want   = self::norm( $input['category'] ?? '' );
		$out    = array();
		$used   = 0;
		$cut    = false;
		foreach ( $tags as $name => $tag ) {
			$title = trim( wp_strip_all_tags( (string) ( $tag['title'] ?? $name ) ) );
			if ( '' !== $search && false === strpos( self::norm( $name . ' ' . $title ), $search ) ) {
				continue;
			}
			$row = (string) $name . ' · ' . self::clip( $title, 50 );
			foreach ( (array) ( $tag['categories'] ?? array( 'text' ) ) as $cat ) {
				if ( '' !== $want && self::norm( $cat ) !== $want ) {
					continue;
				}
				if ( $used > self::LIST_BUDGET ) {
					$cut = true;
					break 2;
				}
				$out[ (string) $cat ][] = $row;
				$used                  += strlen( $row ) + 4;
			}
		}
		return array( 'dynamic_tags' => $out, 'nota' => 'Cada fila: nombre · título, por la categoría de dato que da. En settings: "__dynamic__": {"clave": {"name": nombre, "settings": {}}}; sólo en ajustes cuyo esquema dice dynamic con esa categoría.' . ( $cut ? ' Hay más: filtra con category o search.' : '' ) . ( $tags ? '' : ' Este sitio no tiene etiquetas dinámicas.' ) );
	}

	/**
	 * El texto de una etiqueta dinámica a partir de {name, settings} (filtro `digitalisimo_ai_widget_dynamic_tag`): la
	 * etiqueta debe existir y dar un dato de una categoría que el ajuste admite.
	 */
	public static function dynamic_tag( $text, $tag = null, $categories = array() ) {
		if ( null !== $text || ! is_array( $tag ) ) {
			return $text;
		}
		$plugin = self::plugin();
		$tags   = $plugin && isset( $plugin->dynamic_tags ) && is_object( $plugin->dynamic_tags ) ? $plugin->dynamic_tags : null;
		$name   = is_string( $tag['name'] ?? null ) ? $tag['name'] : '';
		$info   = $tags && '' !== $name && method_exists( $tags, 'get_tag_info' ) ? $tags->get_tag_info( $name ) : null;
		if ( ! $info ) {
			return new WP_Error( 'unknown_tag', 'no hay ninguna etiqueta dinámica «' . self::clip( $name ) . '» (las de este sitio, con list y what dynamic_tags).' );
		}
		$config = method_exists( $tags, 'get_tags_config' ) ? ( $tags->get_tags_config()[ $name ] ?? array() ) : array();
		if ( ! empty( $config['categories'] ) && ! array_intersect( (array) $config['categories'], (array) $categories ) ) {
			return new WP_Error( 'wrong_tag', 'la etiqueta «' . self::clip( $name ) . '» da ' . implode( ' o ', (array) $config['categories'] ) . ' y ese ajuste admite ' . implode( ' o ', (array) $categories ) . '.' );
		}
		$settings = is_array( $tag['settings'] ?? null ) ? $tag['settings'] : array();
		return (string) $tags->tag_data_to_tag_text( substr( md5( $name . wp_json_encode( $settings ) ), 0, 7 ), $name, $settings );
	}

	/* ------------------------------------------------------------------ */
	/* Lo que un widget necesita.                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que le falta a un widget para servir en este sitio. `missing`: no se puede poner así (se dice qué falta);
	 * `notes`: se puede, pero conviene saberlo. Reglas generales sobre sus controles reales y su categoría, más las del
	 * filtro `digitalisimo_ai_page_widgets_requirements`.
	 *
	 * @param bool $adding Al agregar (lo que falta elegir es un faltante) o sólo para informar.
	 */
	private static function requirements( $widget, array $controls, array $settings, $adding = true ) {
		$missing = array();
		$notes   = array();
		$type    = (string) $widget->get_name();
		try {
			$cats = array_map( 'strval', (array) $widget->get_categories() );
		} catch ( \Throwable $e ) {
			$cats = array();
		}
		$shop = (bool) preg_grep( '/^woocommerce/', $cats ) || (bool) preg_match( '/(^|-)(woocommerce|wc|woo)(-|$)/', $type );
		if ( $shop && ! class_exists( 'WooCommerce' ) ) {
			$missing[] = 'Es un widget de tienda y este sitio no tiene la tienda (WooCommerce) activa.';
		}
		foreach ( (array) apply_filters( 'digitalisimo_ai_page_widgets_plugins', self::PLUGINS ) as $pattern => $need ) {
			if ( is_array( $need ) && @preg_match( (string) $pattern, $type ) && ! self::has_plugin( (string) ( $need[1] ?? '' ), (array) ( $need[2] ?? array() ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$missing[] = 'Muestra lo del complemento ' . (string) $need[0] . ', y este sitio no lo tiene activo: sin él sólo sale un hueco o un aviso.';
				break;
			}
		}
		// Un menú del sitio: sin ninguno, el control ni siquiera ofrece opciones (el widget lo cambia por un aviso).
		if ( isset( $controls['menu'] ) && is_array( $controls['menu'] ) && ( Digitalisimo_AI_Widget_Schema::is_ui( $controls['menu'] ) || ( in_array( (string) ( $controls['menu']['type'] ?? '' ), array( 'select', 'select2' ), true ) && ! Digitalisimo_AI_Widget_Schema::options( $controls['menu'] ) ) ) && function_exists( 'wp_get_nav_menus' ) && ! wp_get_nav_menus() ) {
			$missing[] = 'Necesita un menú y este sitio no tiene ninguno: créalo primero (digitalisimo-ia/menus).';
		}
		$value = function ( $key ) use ( $settings, $controls ) {
			return array_key_exists( $key, $settings ) ? $settings[ $key ] : ( $controls[ $key ]['default'] ?? '' );
		};
		$empty = function ( $v ) {
			return '' === $v || null === $v || array() === $v || '0' === $v || 0 === $v;
		};
		foreach ( Digitalisimo_AI_Widget_Schema::rows( $controls ) as $key => $control ) {
			if ( 'content' !== (string) ( $control['tab'] ?? 'content' ) || ! class_exists( 'Digitalisimo_AI_Classic_Content' ) || ! Digitalisimo_AI_Classic_Content::visible( $control, $settings, $controls ) ) {
				continue;
			}
			$ctype   = (string) ( $control['type'] ?? '' );
			$own     = (string) ( $control['own_type'] ?? '' );
			$options = Digitalisimo_AI_Widget_Schema::options( $control );
			$label   = trim( wp_strip_all_tags( (string) ( $control['label'] ?? $key ) ) );
			// Un menú con otra clave: el control ofrece los menús del sitio; sin ninguno, no hay qué mostrar.
			if ( in_array( $ctype, array( 'select', 'select2' ), true ) && preg_match( '/^(nav_menu|menu_name|menu_id)$/', $key ) && ! $options ) {
				$missing[] = 'Necesita un menú y este sitio no tiene ninguno: créalo primero (digitalisimo-ia/menus).';
				continue;
			}
			// Una plantilla, un formulario o una lista que se elige de lo que hay en el sitio y viene vacía.
			if ( preg_match( '/(^|_)(template|template_id|form|form_id|popup|popup_id|loop_template|skin_template)$/', $key ) && in_array( $ctype, array( 'select', 'select2' ), true ) && $empty( $value( $key ) ) ) {
				$text = '«' . self::clip( $label, 40 ) . '» (' . $key . ') está sin elegir' . ( $options ? ': ' . self::join( array_map( function ( $k ) use ( $options ) { return $k . ' = ' . self::clip( $options[ $k ], 30 ); }, array_slice( array_keys( array_filter( $options, 'strlen' ) ), 0, 6 ) ) ) : ( 'query' === $own || 'template_query' === $own ? ': va el número de una plantilla del sitio (elementor/list-site-parts)' : ' y este sitio no tiene ninguna opción para él' ) ) . '.';
				if ( $adding && ! $options && 'query' !== $own && 'template_query' !== $own ) {
					$missing[] = 'Necesita ' . lcfirst( $text );
				} else {
					$notes[] = self::ucfirst( $text ) . ' Sin eso sale vacío.';
				}
			}
		}
		// Claves de servicios que se guardan en los ajustes del sitio.
		$services = array(
			'/google[-_]?maps?|(^|-)map(-|$)/' => array( 'elementor_google_maps_api_key', 'la clave de Google Maps (Ajustes del constructor → Integraciones)', false ),
			'/recaptcha/'                      => array( 'elementor_pro_recaptcha_site_key', 'las claves de reCAPTCHA', false ),
			'/facebook/'                       => array( 'elementor_pro_facebook_app_id', 'el identificador de la app de Facebook', false ),
			'/(paypal|stripe)-button/'         => array( '', 'los datos de cobro de ese servicio en los ajustes del widget', false ),
		);
		foreach ( (array) apply_filters( 'digitalisimo_ai_page_widgets_services', $services ) as $pattern => $service ) {
			if ( is_array( $service ) && @preg_match( (string) $pattern, $type ) && ( '' === (string) $service[0] || '' === trim( (string) get_option( (string) $service[0], '' ) ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$notes[] = 'Usa un servicio de fuera: puede pedir ' . (string) $service[1] . '; sin eso puede salir vacío o con un aviso.';
			}
		}
		$out = apply_filters( 'digitalisimo_ai_page_widgets_requirements', array( 'missing' => $missing, 'notes' => $notes ), $type, $settings, (bool) $adding );
		return array( 'missing' => array_values( array_filter( array_map( 'strval', (array) ( $out['missing'] ?? array() ) ), 'strlen' ) ), 'notes' => array_values( array_filter( array_map( 'strval', (array) ( $out['notes'] ?? array() ) ), 'strlen' ) ) );
	}

	/** ¿Está activo un complemento? Por una clase, función o constante suya, o por su carpeta. */
	private static function has_plugin( $folder, array $signs ) {
		foreach ( $signs as $sign ) {
			if ( class_exists( (string) $sign ) || function_exists( (string) $sign ) || defined( (string) $sign ) ) {
				return true;
			}
		}
		$active = array_merge( (array) get_option( 'active_plugins', array() ), function_exists( 'is_multisite' ) && is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( $active as $file ) {
			if ( '' !== $folder && 0 === strpos( (string) $file, $folder ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * El pintado en seco, para el plan: '' si saca algo, el aviso si sale vacío (uno que necesita la página real sale vacío
	 * aquí y bien en su lugar) o un error si REVIENTA: guardado, dejaría la página pública con un error (p. ej. un listado
	 * con una plantilla de otro tipo). Sólo se avisa, sin negarse, en una plantilla de producto, entrada o archivo (aquí le
	 * falta su contexto) y si la pieza ya reventaba antes de este cambio (puede ser justo el que la arregla).
	 */
	private static function dry_checked( array $node, $post, $before = null ) {
		if ( self::is_box( $node ) ) {
			// Sólo la caja, sin lo que tiene dentro (que no cambia y pintarlo sería ejecutarlo). Vacía es normal; que reviente, no.
			$dry = '' !== self::unpaintable( array( 'elements' => array() ) + $node ) ? '' : self::dry_render( array( 'elements' => array() ) + $node, $post->ID );
			return is_wp_error( $dry ) ? $dry : '';
		}
		// Pinta la página donde está, y en una página corriente ésa es ella misma: el constructor lo corta y no sale nada. De
		// prueba sí saldría (aquí no hay página alrededor), así que se dice sin pintarla.
		if ( preg_match( self::PAGE_CONTENT, (string) ( $node['widgetType'] ?? '' ) ) && 'elementor_library' !== (string) ( $post->post_type ?? '' ) ) {
			return 'En una página corriente sale vacío: muestra el contenido de la página donde está, y aquí esa página es ella misma. Sirve en una plantilla de entradas, de páginas o de productos.';
		}
		$cannot = self::unpaintable( $node );
		if ( '' !== $cannot ) {
			return $cannot;
		}
		$dry = self::dry_render( $node, $post->ID );
		if ( ! is_wp_error( $dry ) ) {
			return $dry;
		}
		$kind = 'elementor_library' === (string) ( $post->post_type ?? '' ) ? (string) get_post_meta( $post->ID, '_elementor_template_type', true ) : '';
		if ( preg_match( '/^(product|single|archive|search|loop)/', $kind ) || ( is_array( $before ) && '' === self::unpaintable( $before ) && is_wp_error( self::dry_render( $before, $post->ID ) ) ) ) {
			return 'Al pintarlo de prueba falló: revísalo en la vista previa antes de publicarlo.';
		}
		return $dry;
	}

	/** Los que muestran el contenido de la página (o del producto) donde se ven. */
	const PAGE_CONTENT = '/(^|-)(post|product)-content$/';

	/** Widgets que al pintarse piden algo a otro servidor (o guardan en la página lo que ése contestó). */
	const REMOTE = '/(^|[-_])(rss|feed|video|audio|youtube|vimeo|soundcloud|spotify|instagram|facebook|twitter|tiktok|flickr|pinterest|reviews?|weather|openweathermap|crypto|currency|mailchimp|embed|oembed|api|webhook)([-_]|$)/i';

	/**
	 * Lo que NO se pinta de prueba, y por qué: pintar es ejecutar, y esto pasa antes de que la persona diga que sí. '' si se
	 * puede. (Lo demás se pinta como visitante, sin correo ni red y sin códigos cortos ajenos: dry_render_now().)
	 */
	private static function unpaintable( array $node ) {
		$why = '';
		self::walk(
			array( $node ),
			function ( array $el ) use ( &$why ) {
				$type = (string) ( $el['widgetType'] ?? '' );
				$set  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
				if ( '' !== $why ) {
					return;
				}
				if ( preg_match( '/shortcode/i', $type ) || Digitalisimo_AI_Widget_Schema::shortcodes( $set ) ) {
					$why = 'No lo probé antes porque lleva un código corto y probarlo sería ejecutarlo: revísalo en la vista previa antes de publicarlo.';
				} elseif ( self::foreign_tags( $set ) ) {
					$why = 'No lo probé antes porque lleva un dato automático de otro complemento: revísalo en la vista previa antes de publicarlo.';
				} elseif ( preg_match( self::REMOTE, $type ) ) {
					$why = 'No lo probé antes porque trae contenido de otro sitio: revísalo en la vista previa antes de publicarlo.';
				}
			}
		);
		return $why;
	}

	/** Los espacios de nombres del constructor y los nuestros. */
	const OWN_SPACES = array( 'Elementor\\Core\\', 'Elementor\\Modules\\', 'Elementor\\Includes\\', 'ElementorPro\\Modules\\', 'Digitalisimo\\Elements\\', 'Digitalisimo\\Store\\' );

	/** ¿Esa etiqueta dinámica es de otro complemento? (filtro `digitalisimo_ai_widget_foreign_tag`) */
	public static function foreign_tag( $foreign, $name = '' ) {
		return $foreign || (bool) self::foreign_tags( array( sprintf( '[elementor-tag id="x" name="%s" settings="%%7B%%7D"]', preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $name ) ) ) );
	}

	/** Las etiquetas dinámicas que no son del constructor ni nuestras. @return string[] */
	private static function foreign_tags( array $settings ) {
		$plugin = self::plugin();
		$tags   = $plugin && isset( $plugin->dynamic_tags ) && is_object( $plugin->dynamic_tags ) && method_exists( $plugin->dynamic_tags, 'get_tag_info' ) ? $plugin->dynamic_tags : null;
		$out    = array();
		$walk   = function ( $value ) use ( &$walk, &$out, $tags ) {
			foreach ( is_array( $value ) ? $value : array() as $one ) {
				$parts = is_string( $one ) ? Digitalisimo_AI_Widget_Schema::tag_parts( $one ) : null;
				if ( $parts ) {
					$info  = $tags ? $tags->get_tag_info( $parts['name'] ) : null;
					$class = ltrim( (string) ( $info['class'] ?? '' ), '\\' );
					if ( ! array_filter( self::OWN_SPACES, function ( $space ) use ( $class ) { return 0 === strpos( $class, $space ); } ) ) {
						$out[] = $parts['name'];
					}
				} elseif ( is_array( $one ) ) {
					$walk( $one );
				}
			}
		};
		$walk( $settings );
		return $out;
	}

	/** Pinta el widget con esos ajustes: '', el aviso de que sale vacío, o WP_Error si revienta. */
	private static function dry_render( array $node, $post_id ) {
		static $seen = array();
		// Lo mismo, una sola vez por petición: el plan se arma varias veces (permiso, tarjeta, huella y al aplicar).
		$memo = md5( (int) $post_id . '|' . wp_json_encode( array( $node['widgetType'] ?? '', $node['settings'] ?? array(), count( (array) ( $node['elements'] ?? array() ) ) ) ) );
		if ( ! isset( $seen[ $memo ] ) ) {
			$seen          = array_slice( $seen, -20, null, true );
			$seen[ $memo ] = self::dry_render_now( $node, $post_id );
		}
		return $seen[ $memo ];
	}

	private static function dry_render_now( array $node, $post_id ) {
		$plugin = self::plugin();
		if ( ! $plugin || ! isset( $plugin->elements_manager ) || ! method_exists( $plugin->elements_manager, 'create_element_instance' ) || ! apply_filters( 'digitalisimo_ai_page_widgets_dry_render', true, $node ) ) {
			return '';
		}
		$level    = ob_get_level();
		$switched = false;
		// Como lo vería un visitante: a quien administra, varios widgets le pintan avisos («configura tu clave») que nadie más
		// ve, y uno de producto pintado antes en esta petición deja su producto puesto.
		$user    = get_current_user_id();
		$product = $GLOBALS['product'] ?? null;
		unset( $GLOBALS['product'] );
		// Y la entrada actual es la página donde va: sin esto contaría la que dejó puesta otro widget de la misma petición.
		$current         = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( (int) $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$codes = $GLOBALS['shortcode_tags'] ?? null;
		$back  = function () use ( $user, $product, $current, $codes ) {
			remove_filter( 'pre_http_request', array( __CLASS__, 'no_network' ), PHP_INT_MAX );
			remove_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
			if ( null !== $codes ) {
				$GLOBALS['shortcode_tags'] = $codes; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
			$GLOBALS['post'] = $current; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( get_current_user_id() !== $user ) {
				wp_set_current_user( $user );
			}
			if ( null !== $product ) {
				$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			} else {
				unset( $GLOBALS['product'] );
			}
		};
		try {
			$doc = $plugin->documents->get( (int) $post_id, false );
			if ( $doc && method_exists( $plugin->documents, 'switch_to_document' ) ) {
				$plugin->documents->switch_to_document( $doc );
				$switched = true;
			}
			$element = $plugin->elements_manager->create_element_instance( $node );
			if ( ! $element ) {
				return '';
			}
			ob_start();
			wp_set_current_user( 0 );
			// Pintar es ejecutar, y la persona todavía no ha dicho que sí: nada sale del sitio y ningún código corto ajeno
			// corre, tampoco los que lleve dentro una plantilla. Los de la tienda y los de WordPress sólo pintan.
			$GLOBALS['shortcode_tags'] = array_filter( is_array( $codes ) ? $codes : array(), function ( $name ) { return (bool) preg_match( '/^(gallery|caption|wp_caption|playlist|products?|product_.+|woocommerce_(cart|checkout|my_account)|add_to_cart.*|shop_messages|featured_products|sale_products|recent_products|top_rated_products|best_selling_products)$/', (string) $name ); }, ARRAY_FILTER_USE_KEY ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			add_filter( 'pre_http_request', array( __CLASS__, 'no_network' ), PHP_INT_MAX );
			add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
			$element->print_element();
			$html = (string) ob_get_clean();
			// ¿No sale porque sus condiciones la esconden de un visitante sin sesión? Entonces no le falta nada.
			$kept = self::is_blank( $html ) && false === apply_filters( 'elementor/frontend/widget/should_render', true, $element );
			$says = ! $kept && self::is_blank( $html ) ? self::own_words( $node ) : '';
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			return self::error( 'breaks', 'Con esos ajustes la página se rompería al abrirla (' . self::clip( $e->getMessage(), 120 ) . '), así que no lo hice. Si lleva una plantilla, tiene que ser del tipo que ese widget pide.', 422 );
		} finally {
			if ( $switched && method_exists( $plugin->documents, 'restore_document' ) ) {
				$plugin->documents->restore_document();
			}
			$back();
		}
		if ( $kept ) {
			return 'Con sus condiciones de visualización, ahora mismo no la vería un visitante sin iniciar sesión.';
		}
		if ( self::is_blank( $html ) ) {
			return 'Con estos ajustes sale vacío (nada que se vea): le falta contenido o depende de la página donde se muestra.' . ( '' !== $says ? ' El widget le dice a quien lo edita: «' . $says . '».' : '' );
		}
		return '';
	}

	/** ¿Ese HTML no tiene nada que se vea? Sólo su contenido: la envoltura (`elementor-widget-container`) sale siempre. */
	private static function is_blank( $html ) {
		$inner = (string) preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) $html );
		$text  = trim( wp_strip_all_tags( $inner ) );
		return '' === $text && ! preg_match( '#<(img|svg|video|audio|iframe|canvas|form|input|select|textarea|button|picture|lottie-player|hr|i)\b#i', $inner ) && ! preg_match( '#<[a-z0-9-]+[^>]*\s(style|data-settings|data-[a-z-]+)=#i', (string) preg_replace( '#^\s*<div[^>]*>\s*(<div class="elementor-widget-container">)?#', '', $inner ) );
	}

	/** Mientras se pinta de prueba, nada sale a internet. */
	public static function no_network() {
		return new WP_Error( 'digitalisimo_ia_page_widgets_offline', 'Sin red mientras se prueba el widget.' );
	}

	/**
	 * Lo que el propio widget le explica a quien lo edita cuando no saca nada («Elige el Loop Grid que filtra este
	 * widget.»), o ''. Se pinta en modo de edición, que es donde los widgets ponen ese aviso, pero siempre como visitante:
	 * nunca con los permisos de la persona.
	 */
	private static function own_words( array $node ) {
		$plugin = self::plugin();
		$editor = isset( $plugin->editor ) && method_exists( $plugin->editor, 'set_edit_mode' ) ? $plugin->editor : null;
		$level  = ob_get_level();
		$text   = '';
		$was    = null;
		if ( $editor ) {
			// Su valor de verdad (sin decidir todavía es null): is_edit_mode() contesta ya resuelto, y ponerle ese resultado
			// lo dejaba fijo para el resto de la petición.
			try {
				$was = \Closure::bind( function () { return $this->is_edit_mode ?? null; }, $editor, get_class( $editor ) )();
			} catch ( \Throwable $e ) {
				return '';
			}
		}
		try {
			if ( $editor ) {
				$editor->set_edit_mode( true );
			}
			ob_start();
			$plugin->elements_manager->create_element_instance( $node )->print_element();
			$text = (string) preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) ob_get_clean() );
		} catch ( \Throwable $e ) {
			$text = '';
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			if ( $editor ) {
				$editor->set_edit_mode( $was );
			}
		}
		return self::clip( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) ), 160 );
	}

	/* ------------------------------------------------------------------ */
	/* El lugar.                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Dónde va una pieza: `parent` ('' es la raíz), `index`, `wrap` (la envoltura que hace falta: '', container, section
	 * o un contenedor atómico) y `words` (el lugar, en llano).
	 *
	 * @param string $moving  El elemento que se mueve (no puede ir dentro de sí mismo).
	 * @param string $type_in Qué va ahí: un widget, o `container`, `section` o `column`.
	 */
	private static function place( array $tree, $place, $moving = '', $type_in = '' ) {
		$box    = in_array( $type_in, self::BOXES, true );
		$place  = is_array( $place ) ? $place : array();
		$anchor = '';
		$mode   = '';
		foreach ( array( 'after', 'before', 'inside' ) as $key ) {
			if ( isset( $place[ $key ] ) && '' !== (string) $place[ $key ] ) {
				if ( '' !== $mode ) {
					return self::error( 'place', 'En place va un solo lugar: after, before o inside.' );
				}
				$mode   = $key;
				$anchor = $place[ $key ];
			}
		}
		$at = $place['at'] ?? 'end';
		if ( ! in_array( $at, array( 'start', 'end' ), true ) && ! ( is_numeric( $at ) && (int) $at >= 0 ) ) {
			return self::error( 'place', 'En place, at va como start, end o un número de posición.' );
		}
		if ( '' === $mode ) {
			if ( 'column' === $type_in ) {
				return self::error( 'place', 'Una columna va dentro de una sección: di inside con el id de la sección, o after o before con otra columna.' );
			}
			// Al nivel de la página: una envoltura como las que ya usa.
			$index = 'start' === $at ? 0 : ( 'end' === $at ? count( $tree ) : min( count( $tree ), (int) $at ) );
			$near  = $tree ? ( $index >= count( $tree ) ? $tree[ count( $tree ) - 1 ] : $tree[ $index ] ) : null;
			return array( 'parent' => '', 'index' => $index, 'wrap' => $box ? '' : self::wrapper_for( is_array( $near ) ? $near : null ), 'words' => $tree ? ( 0 === $index ? 'al principio de la página' : ( $index >= count( $tree ) ? 'al final de la página' : 'antes de ' . self::name_of( $tree[ $index ] ) ) ) : '' );
		}
		$hit = self::locate_unique( $tree, $anchor, 'el elemento de place' );
		if ( is_wp_error( $hit ) ) {
			return $hit;
		}
		$node = $hit['node'];
		$type = (string) ( $node['elType'] ?? '' );
		if ( '' !== $moving ) {
			$inside = false;
			$self   = self::locate( $tree, $moving );
			self::walk(
				$self ? array( $self['node'] ) : array(),
				function ( array $el ) use ( $node, &$inside ) {
					$inside = $inside || (string) ( $el['id'] ?? '' ) === (string) $node['id'];
				}
			);
			if ( $inside ) {
				return self::error( 'place', 'Una pieza no se puede mover junto a sí misma ni dentro de sí misma.' );
			}
		}
		if ( 'column' === $type_in ) {
			return self::place_column( $hit, $mode, $at );
		}
		if ( 'section' === $type_in ) {
			// Una sección va en la página o, una sola vez, dentro de una columna (sección interior).
			$home = 'inside' === $mode ? $node : $hit['parent_node'];
			if ( is_array( $home ) && ( 'column' !== ( $home['elType'] ?? '' ) || ! empty( $home['isInner'] ) || ! empty( self::section_of( $tree, $home )['isInner'] ) ) ) {
				return self::error( 'place', 'Una sección va al nivel de la página o dentro de una columna de una sección principal. Ahí va un contenedor (widget_type container).' );
			}
		}
		if ( 'inside' === $mode ) {
			if ( 'widget' === $type ) {
				return self::error( 'place', self::ucfirst( self::name_of( $node ) ) . ' es un widget: no se pone nada dentro. Usa after o before con él, o inside con su contenedor.' );
			}
			if ( 'section' === $type ) {
				$columns = array_values( array_filter( (array) ( $node['elements'] ?? array() ), function ( $c ) { return is_array( $c ) && 'column' === ( $c['elType'] ?? '' ); } ) );
				if ( 1 !== count( $columns ) ) {
					return self::error( 'place', 'Esa sección tiene ' . self::count_words( count( $columns ), 'columna', 'columnas' ) . ': di en cuál con inside y su id (' . implode( ', ', array_column( $columns, 'id' ) ) . ').' );
				}
				$node = $columns[0];
			}
			$kids  = array_values( array_filter( (array) ( $node['elements'] ?? array() ), 'is_array' ) );
			$index = 'start' === $at ? 0 : ( 'end' === $at ? count( $kids ) : min( count( $kids ), (int) $at ) );
			$words = 'dentro de ' . self::name_of( $node ) . ( $kids ? ( 0 === $index ? ', al principio' : ( $index >= count( $kids ) ? ', al final' : ', antes de ' . self::name_of( $kids[ $index ] ) ) ) : '' );
			return array( 'parent' => (string) $node['id'], 'index' => $index, 'wrap' => '', 'words' => $words );
		}
		if ( 'column' === $type ) {
			return self::error( 'place', 'Eso es una columna: di inside con su id para ponerlo dentro, o after/before con su sección.' );
		}
		$index = $hit['index'] + ( 'after' === $mode ? 1 : 0 );
		$words = ( 'after' === $mode ? 'después de ' : 'antes de ' ) . self::name_of( $node );
		if ( 'widget' === $type || '' !== $hit['parent'] ) {
			// Junto a un widget, o junto a un contenedor que vive dentro de otro: en su mismo padre.
			$parent = $hit['parent_node'];
			if ( '' === $hit['parent'] ) {
				return array( 'parent' => '', 'index' => $index, 'wrap' => $box ? '' : self::wrapper_for( null ), 'words' => $words );
			}
			if ( is_array( $parent ) && 'widget' === ( $parent['elType'] ?? '' ) ) {
				// Los contenedores de una pestaña o de un acordeón van uno por elemento de su lista: ahí el constructor tira
				// cualquier otra cosa al guardar.
				return self::error( 'place', 'Eso es ' . self::name_of( $node ) . ', el contenido de un elemento de ' . self::name_of( $parent ) . ': junto a él no va nada. Di inside con su id para ponerlo dentro, o after o before con «' . self::clip( (string) $parent['id'], 40 ) . '» para ponerlo junto a la pieza entera.' );
			}
			if ( is_array( $parent ) && 'section' === ( $parent['elType'] ?? '' ) ) {
				return self::error( 'place', 'Ahí van columnas: di inside con una columna de esa sección.' );
			}
			return array( 'parent' => $hit['parent'], 'index' => $index, 'wrap' => '', 'words' => $words );
		}
		// Junto a un contenedor o una sección de la raíz: una envoltura igual, a su lado.
		return array( 'parent' => '', 'index' => $index, 'wrap' => $box ? '' : self::wrapper_for( $node ), 'words' => $words );
	}

	/** La sección donde está esa columna, o un arreglo vacío. */
	private static function section_of( array $tree, array $column ) {
		$hit = self::locate( $tree, (string) ( $column['id'] ?? '' ) );
		return $hit && is_array( $hit['parent_node'] ) ? $hit['parent_node'] : array();
	}

	/** Una columna va dentro de una sección, o junto a otra columna. */
	private static function place_column( array $hit, $mode, $at ) {
		$node = $hit['node'];
		$type = (string) ( $node['elType'] ?? '' );
		if ( 'inside' === $mode && 'section' === $type ) {
			$n = count( (array) ( $node['elements'] ?? array() ) );
			return array( 'parent' => (string) $node['id'], 'index' => 'start' === $at ? 0 : ( 'end' === $at ? $n : min( $n, (int) $at ) ), 'wrap' => '', 'words' => 'dentro de ' . self::name_of( $node ) );
		}
		if ( 'inside' !== $mode && 'column' === $type ) {
			return array( 'parent' => $hit['parent'], 'index' => $hit['index'] + ( 'after' === $mode ? 1 : 0 ), 'wrap' => '', 'words' => ( 'after' === $mode ? 'después de ' : 'antes de ' ) . self::name_of( $node ) );
		}
		return self::error( 'place', 'Una columna va dentro de una sección: di inside con el id de la sección, o after o before con otra columna.' );
	}

	/** La envoltura que usa esta página para un widget al nivel de la raíz: como su vecino o, vacía, la del sitio. */
	private static function wrapper_for( $near ) {
		$plugin = self::plugin();
		$type   = is_array( $near ) ? (string) ( $near['elType'] ?? '' ) : '';
		if ( 'section' === $type || 'container' === $type ) {
			return $type;
		}
		$has = function ( $el ) use ( $plugin ) {
			return $plugin && isset( $plugin->elements_manager ) && (bool) $plugin->elements_manager->get_element_types( $el );
		};
		if ( '' !== $type && 'widget' !== $type && $has( $type ) ) {
			// Un contenedor atómico (e-flexbox, e-div-block…): uno sencillo de los suyos.
			return $has( 'e-div-block' ) ? 'e-div-block' : $type;
		}
		$container = $plugin && isset( $plugin->experiments ) && is_object( $plugin->experiments ) && method_exists( $plugin->experiments, 'is_feature_active' ) ? (bool) $plugin->experiments->is_feature_active( 'container' ) : true;
		return $container && $has( 'container' ) ? 'container' : 'section';
	}

	/** El elemento listo para insertar: el widget solo o dentro de su envoltura. */
	private static function wrapped( array $node, $wrap, array $tree, array &$made ) {
		if ( '' === (string) $wrap ) {
			return $node;
		}
		$id     = self::new_id( $tree, $made );
		$made[] = $id;
		if ( 'section' === $wrap ) {
			$col    = self::new_id( $tree, $made );
			$made[] = $col;
			return array( 'id' => $id, 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => $col, 'elType' => 'column', 'settings' => array( '_column_size' => 100, '_inline_size' => null ), 'elements' => array( $node ), 'isInner' => false ) ), 'isInner' => false );
		}
		if ( 'container' === $wrap ) {
			return array( 'id' => $id, 'elType' => 'container', 'settings' => array(), 'elements' => array( $node ), 'isInner' => false );
		}
		return array( 'id' => $id, 'elType' => (string) $wrap, 'settings' => array(), 'elements' => array( $node ), 'isInner' => false, 'styles' => array(), 'editor_settings' => array(), 'version' => '0.0' );
	}

	/** ¿Ese padre admite ese tipo de hijo? (lo que declara el elemento del constructor) */
	private static function allowed_child( $parent_node, array $child ) {
		$plugin = self::plugin();
		if ( ! is_array( $parent_node ) || ! $plugin || ! isset( $plugin->elements_manager ) ) {
			return true;
		}
		$instance = $plugin->elements_manager->get_element_types( (string) ( $parent_node['elType'] ?? '' ) );
		if ( ! is_object( $instance ) || ! method_exists( $instance, 'get_config' ) ) {
			return true;
		}
		try {
			$allowed = (array) ( $instance->get_config()['allowed_child_types'] ?? array() );
		} catch ( \Throwable $e ) {
			return true;
		}
		return ! $allowed || in_array( (string) ( $child['widgetType'] ?? ( $child['elType'] ?? '' ) ), $allowed, true );
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * El plan de un cambio, sin escribir nada: el árbol de antes (`tree`), el de después (`after`), lo que se espera que
	 * cambie (`expect`) y la diferencia real entre los dos (`diff`). Si la diferencia no es exactamente la esperada no
	 * hay plan (guard()); de esa diferencia salen la tarjeta y la huella (seal()).
	 */
	public static function plan( array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$action = (string) ( $input['action'] ?? '' );
		$post   = self::document( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$whole = 'configure' !== $action ? self::one_piece( $post ) : null;
		if ( $whole ) {
			return $whole;
		}
		$lock = self::locked_by( $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierto ' . self::where( $post ) . ' en el editor ahora: inténtalo cuando lo cierre.', 409 );
		}
		$tree = self::tree( $post->ID, $old_format );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$lost = self::unregistered( $tree );
		if ( $lost ) {
			return self::error( 'would_lose', 'Esta página tiene ' . self::count_words( count( $lost ), 'pieza', 'piezas' ) . ' de un complemento que no está activo (' . self::join( array_slice( array_values( array_unique( $lost ) ), 0, 4 ) ) . '): si la guardo desde aquí, el constructor las borraría. No cambié nada: activa ese complemento o quita esas piezas en el editor.', 409 );
		}
		$plan = array( 'action' => $action, 'post' => $post, 'tree' => $tree, 'notes' => array(), 'warns' => array(), 'sensitive' => array(), 'loose' => array(), 'live' => in_array( (string) $post->post_status, array( 'publish', 'private' ), true ), 'old_format' => (bool) $old_format, 'others' => self::others_pending( $post->ID ) );
		if ( 'restore' === $action ) {
			return self::plan_restore( $plan, $input );
		}
		if ( 'add' === $action && ! empty( $input['global_id'] ) ) {
			$plan = self::plan_global( $plan, $input );
			return is_wp_error( $plan ) ? $plan : self::guard( $plan );
		}
		if ( 'add' === $action ) {
			$plan = self::plan_add( $plan, $input );
			return is_wp_error( $plan ) ? $plan : self::guard( $plan );
		}
		$at = self::locate_unique( $tree, $input['element_id'] ?? '' );
		if ( is_wp_error( $at ) ) {
			return $at;
		}
		$node = $at['node'];
		$widget = self::kind_of( $node );
		if ( ( 'widget' !== ( $node['elType'] ?? '' ) && ! self::is_box( $node ) ) || ( $widget && self::is_atomic( $widget ) ) ) {
			return self::error( 'atomic', self::ATOMIC_HINT );
		}
		$plan += array( 'element' => (string) $node['id'], 'node' => $node, 'at' => $at, 'name' => self::name_of( $node ), 'widget' => self::type_of( $node ) );
		if ( 'save_global' === $action || 'unlink' === $action ) {
			$plan = 'unlink' === $action ? self::plan_unlink( $plan ) : self::plan_save_global( $plan, $input );
			return is_wp_error( $plan ) ? $plan : self::guard( $plan );
		}
		if ( 'configure' === $action && in_array( $plan['widget'], self::GLOBALS, true ) ) {
			return self::global_hint( $node );
		}
		if ( 'configure' === $action ) {
			$plan = self::plan_configure( $plan, $input, $widget );
			return is_wp_error( $plan ) ? $plan : self::guard( $plan );
		}
		$column = 'column' === $plan['widget'];
		if ( $column && in_array( $action, array( 'remove', 'move' ), true ) && count( (array) ( $at['parent_node']['elements'] ?? array() ) ) < 2 ) {
			return self::error( 'place', 'Es la única columna de su sección, y una sección no puede quedarse sin columnas: ' . ( 'remove' === $action ? 'quita la sección entera (' . $at['parent'] . ').' : 'mueve la sección entera (' . $at['parent'] . ').' ) );
		}
		if ( 'remove' === $action ) {
			$plan['after']  = self::detach( $tree, $node['id'] );
			$plan['expect'] = self::expect( array( 'removed' => self::ids_of( $node ) ) );
			return self::guard( $column ? self::even_columns( $plan, array( $at['parent'] ) ) : $plan );
		}
		if ( 'duplicate' === $action ) {
			$made           = array();
			$copy           = self::fresh_ids( $node, $tree, $made );
			$plan['copy']   = $copy;
			$plan['piece']  = (string) $copy['id'];
			$plan['after']  = self::insert( $tree, $at['parent'], $at['index'] + 1, $copy );
			$plan['expect'] = self::expect( array( 'added' => self::ids_of( $copy ) ) );
			return self::guard( $column ? self::even_columns( $plan, array( $at['parent'] ) ) : $plan );
		}
		// move
		if ( ! is_array( $input['place'] ?? null ) || ! $input['place'] ) {
			return self::error( 'place', 'Falta place: a dónde se mueve ({after|before: id}, {inside: id, at: start|end} o {at: start|end}).' );
		}
		$without = self::detach( $tree, $node['id'] );
		$place   = self::place( $tree, $input['place'], (string) $node['id'], $plan['widget'] );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		// El lugar se calculó con la pieza todavía en su sitio: si estaba antes en ese mismo padre, se recorre uno.
		if ( $place['parent'] === $at['parent'] && $at['index'] < $place['index'] ) {
			--$place['index'];
		}
		if ( $place['parent'] === $at['parent'] && $place['index'] === $at['index'] && '' === $place['wrap'] ) {
			return self::error( 'nothing', 'Esa pieza ya está en ese lugar: no hay nada que mover.' );
		}
		$made   = array();
		$target = '' !== $place['parent'] ? self::locate( $without, $place['parent'] ) : null;
		if ( '' !== $place['parent'] && ! self::allowed_child( $target ? $target['node'] : null, $node ) ) {
			return self::error( 'place', 'Ese contenedor no admite una pieza de ese tipo.' );
		}
		// La marca de una columna es la de su sección; la de lo demás, si va dentro de otro.
		$held  = self::is_box( $node ) ? self::inner( $node, $column ? ! empty( $target['node']['isInner'] ) : '' !== $place['parent'] ) : $node;
		$piece = self::wrapped( $held, $place['wrap'], $tree, $made );
		$after = self::insert( $without, $place['parent'], $place['index'], $piece );
		$now   = is_array( $after ) ? self::locate( $after, $node['id'] ) : null;
		$plan += array( 'place' => $place, 'piece' => (string) $piece['id'], 'after' => $after );
		$plan['loose']  = array( (string) $node['id'] );
		$plan['expect'] = self::expect( array( 'added' => array_values( array_diff( self::ids_of( $piece ), self::ids_of( $node ) ) ), 'moved' => $now && $now['parent'] !== $at['parent'] ? array( (string) $node['id'] ) : array(), 'other' => array_map( 'strval', array_keys( array_diff_assoc( array_map( 'intval', self::inner_marks( $held ) ), array_map( 'intval', self::inner_marks( $node ) ) ) ) ) ) );
		return self::guard( $column && $place['parent'] !== $at['parent'] ? self::even_columns( $plan, array( $at['parent'], $place['parent'] ) ) : $plan );
	}

	/** Un contenedor, sección o columna dentro de otro lleva la marca que le pone el editor (`isInner`); la de una columna es la de su sección. */
	private static function inner( array $node, $inside ) {
		$node['isInner'] = (bool) $inside;
		if ( 'section' === ( $node['elType'] ?? '' ) ) {
			foreach ( (array) ( $node['elements'] ?? array() ) as $i => $kid ) {
				if ( is_array( $kid ) && 'column' === ( $kid['elType'] ?? '' ) ) {
					$node['elements'][ $i ]['isInner'] = (bool) $inside;
				}
			}
		}
		return $node;
	}

	/** Esa marca, por pieza, en un contenedor y, si es una sección, en sus columnas: id => si está dentro de otro. */
	private static function inner_marks( $node ) {
		if ( ! self::is_box( $node ) ) {
			return array();
		}
		$out = array( (string) $node['id'] => ! empty( $node['isInner'] ) );
		foreach ( 'section' === $node['elType'] ? (array) ( $node['elements'] ?? array() ) : array() as $kid ) {
			$out[ (string) $kid['id'] ] = ! empty( $kid['isInner'] );
		}
		return $out;
	}

	/** Lo único que cambia en las columnas de una sección cuando entra o sale una. */
	const WIDTHS = array( '_column_size', '_inline_size', 'structure' );

	/**
	 * Cuando una sección gana o pierde una columna, todas quedan del mismo ancho, como en el editor: si no, la fila no suma
	 * 100 % y se rompe. Lo que cambia por eso entra en lo esperado del plan (y en la tarjeta), y se guarda para deshacer.
	 */
	private static function even_columns( array $plan, array $sections ) {
		$tree = $plan['after'];
		foreach ( array_unique( $sections ) as $id ) {
			$hit = is_array( $tree ) ? self::locate( $tree, $id ) : null;
			if ( ! $hit ) {
				continue;
			}
			$section = $hit['node'];
			$columns = array_values( (array) $section['elements'] );
			$n       = count( $columns );
			foreach ( $columns as $i => $column ) {
				$columns[ $i ]['settings'] = array( '_column_size' => round( 100 / max( 1, $n ), 3 ) + 0, '_inline_size' => null ) + (array) ( $column['settings'] ?? array() );
			}
			$section['elements'] = $columns;
			$section['settings'] = array( 'structure' => (string) ( $n * 10 ) ) + (array) ( $section['settings'] ?? array() );
			$tree                = self::put_node( $tree, $id, $section );
		}
		$plan['after'] = $tree;
		$was           = self::flat( $plan['tree'] );
		$now           = self::flat( (array) $tree );
		foreach ( self::diff( $plan['tree'], (array) $tree, (array) $plan['loose'] )['settings'] as $id => $keys ) {
			if ( ! array_diff( $keys, self::WIDTHS ) ) {
				$plan['expect']['settings'][ $id ] = $keys;
				$plan['widths'][ $id ]             = array( array_intersect_key( $was[ $id ]['settings'], array_flip( $keys ) ), array_intersect_key( $now[ $id ]['settings'], array_flip( $keys ) ), array_map( 'strval', array_keys( $was[ $id ]['settings'] ) ) );
			}
		}
		if ( ! empty( $plan['widths'] ) ) {
			array_unshift( $plan['warns'], 'Las columnas de esa sección quedan todas del mismo ancho.' );
		}
		return $plan;
	}

	/** El control de las columnas de una sección, con las distribuciones que ofrece el editor. */
	private static function with_structure( array $controls ) {
		$class = '\\Elementor\\Element_Section';
		$list  = array();
		if ( class_exists( $class ) && method_exists( $class, 'get_presets' ) ) {
			foreach ( (array) call_user_func( array( $class, 'get_presets' ) ) as $presets ) {
				foreach ( is_array( $presets ) ? $presets : array() as $one ) {
					if ( isset( $one['key'], $one['preset'] ) ) {
						$list[ (string) $one['key'] ] = implode( ' / ', array_map( 'strval', (array) $one['preset'] ) );
					}
				}
			}
		}
		foreach ( $list ? array() : range( 1, 6 ) as $n ) {
			$list[ (string) ( $n * 10 ) ] = $n . ' iguales';
		}
		$controls['structure'] = array( 'name' => 'structure', 'type' => 'select', 'label' => 'Columnas', 'options' => $list, 'own_type' => 'structure' ) + array_intersect_key( (array) ( $controls['structure'] ?? array() ), array( 'tab' => 1, 'section' => 1 ) ) + array( 'tab' => 'layout' );
		return $controls;
	}

	/** Las columnas de una sección nueva, según su distribución (`structure`). */
	private static function new_columns( $structure, array $tree, array &$made ) {
		$n     = max( 1, (int) floor( (int) $structure / 10 ) );
		$sizes = array();
		$class = '\\Elementor\\Element_Section';
		if ( class_exists( $class ) && method_exists( $class, 'get_presets' ) ) {
			$preset = call_user_func( array( $class, 'get_presets' ), $n, (int) $structure % 10 );
			$sizes  = array_values( (array) ( $preset['preset'] ?? array() ) );
		}
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$id     = self::new_id( $tree, $made );
			$made[] = $id;
			$size   = isset( $sizes[ $i ] ) && is_numeric( $sizes[ $i ] ) ? $sizes[ $i ] + 0 : round( 100 / $n, 3 ) + 0;
			$out[]  = array( 'id' => $id, 'elType' => 'column', 'settings' => array( '_column_size' => $size, '_inline_size' => null ), 'elements' => array(), 'isInner' => false );
		}
		return $out;
	}

	private static function plan_add( array $plan, array $input ) {
		$widget = self::usable( $input['widget_type'] ?? '' );
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}
		$controls = self::controls_of( $widget );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		$type     = (string) $widget->get_name();
		$box      = in_array( $type, self::BOXES, true );
		$controls = self::page_options( 'section' === $type ? self::with_structure( $controls ) : $controls, $plan['tree'] );
		$wanted   = isset( $input['settings'] ) ? $input['settings'] : array();
		if ( is_object( $wanted ) ) {
			$wanted = (array) $wanted;
		}
		if ( ! is_array( $wanted ) ) {
			return self::error( 'settings', 'settings va como un objeto {clave: valor}.' );
		}
		// Lo que una versión anterior trae ya puesto al crearse (vacío en los demás): encima va lo pedido.
		$base    = $box ? array() : self::loaded_settings( array( 'id' => 'nuevo00', 'elType' => 'widget', 'widgetType' => (string) $widget->get_name(), 'settings' => array(), 'elements' => array(), 'isInner' => false ) );
		foreach ( array_keys( $wanted ) as $key ) {
			// Una pieza nueva lleva la lista que se pide: la de fábrica no se empareja con ella.
			if ( 'repeater' === (string) ( $controls[ $key ]['type'] ?? '' ) ) {
				unset( $base[ $key ] );
			}
		}
		$fonts   = self::own_fonts( $wanted, $controls, $base );
		$checked = Digitalisimo_AI_Widget_Schema::validate( self::with_fonts( $wanted, $fonts ), $controls, $base ) + array( 'fonts' => $fonts );
		if ( $checked['errors'] ) {
			return self::error( 'invalid_settings', self::errors_text( $checked['errors'], (string) $widget->get_name() ) );
		}
		if ( '' !== self::wp_check( $widget, $checked['settings'] ) ) {
			return self::error( 'invalid_settings', self::wp_check( $widget, $checked['settings'] ) );
		}
		$needs = self::requirements( $widget, $controls, $checked['settings'], true );
		if ( $needs['missing'] ) {
			return self::error( 'needs', 'No lo puse: ' . implode( ' ', $needs['missing'] ), 409 );
		}
		$place = self::place( $plan['tree'], $input['place'] ?? array(), '', $type );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$made     = array();
		$id       = self::new_id( $plan['tree'] );
		$made[]   = $id;
		$settings = self::with_item_ids( $checked['settings'], $controls );
		$node     = $box ? self::inner( array( 'id' => $id, 'elType' => $type, 'settings' => $settings + ( 'column' === $type ? array( '_column_size' => 100, '_inline_size' => null ) : array() ), 'elements' => 'section' === $type ? self::new_columns( $settings['structure'] ?? '10', $plan['tree'], $made ) : array(), 'isInner' => false ), 'column' === $type ? ! empty( ( self::locate( $plan['tree'], $place['parent'] )['node'] ?? array() )['isInner'] ) : '' !== $place['parent'] ) : array( 'id' => $id, 'elType' => 'widget', 'widgetType' => (string) $widget->get_name(), 'settings' => $settings, 'elements' => self::default_children( $widget, $plan['tree'], $made ), 'isInner' => false );
		$lost = self::not_kept( $node, $widget, $controls );
		if ( '' !== $lost ) {
			return self::error( 'not_kept', $lost, 422 );
		}
		// Un widget con contenedores dentro (pestañas, acordeón): uno por cada elemento de su lista.
		$kids = self::nested_children( $widget, $controls, array( 'settings' => array() ) + $node, $settings, $plan['tree'], $made, false );
		if ( is_array( $kids ) ) {
			$node['elements'] = $kids;
		}
		$target = '' !== $place['parent'] ? self::locate( $plan['tree'], $place['parent'] ) : null;
		if ( '' !== $place['parent'] && ! self::allowed_child( $target ? $target['node'] : null, $node ) ) {
			return self::error( 'place', 'Ese contenedor no admite una pieza de ese tipo: ponla junto a él o en otro contenedor.' );
		}
		$piece = self::wrapped( $node, $place['wrap'], $plan['tree'], $made );
		$warns = $needs['notes'];
		$dry   = self::dry_checked( $node, $plan['post'] );
		if ( is_wp_error( $dry ) ) {
			return $dry;
		}
		if ( '' !== $dry ) {
			$warns[] = $dry;
		}
		$plan += array( 'element' => $id, 'node' => $node, 'piece' => (string) $piece['id'], 'place' => $place, 'after' => self::insert( $plan['tree'], $place['parent'], $place['index'], $piece ), 'widget' => $type, 'name' => $box ? array( 'container' => 'un contenedor vacío', 'section' => 'una sección', 'column' => 'una columna' )[ $type ] : '«' . self::clip( self::title( $widget ), 40 ) . '»', 'changed' => $checked['changed'], 'settings' => $settings );
		$plan['expect'] = self::expect( array( 'added' => self::ids_of( $piece ) ) );
		$plan  = self::with_checks( $plan, $checked, $controls, $warns );
		$plan  = 'column' === $type ? self::even_columns( $plan, array( $place['parent'] ) ) : $plan;
		$route = self::route( (string) $widget->get_name() );
		if ( $route && ! is_wp_error( $plan ) ) {
			// Para el modelo (va en el resultado, no en la tarjeta de la persona).
			$plan['notes'][] = $route[1];
		}
		$now = self::current_version( $widget );
		if ( '' !== $now && ! is_wp_error( $plan ) ) {
			$plan['notes'][] = 'Ésta es la versión anterior de «' . $now . '», que se conserva para páginas ya hechas: para una pieza nueva usa ésa.';
		}
		return $plan;
	}

	private static function plan_configure( array $plan, array $input, $widget ) {
		if ( ! $widget ) {
			return self::error( 'unknown_widget', 'El widget «' . self::clip( $plan['widget'] ) . '» no está disponible en este sitio (su complemento no está activo): no lo cambio.', 409 );
		}
		$controls = self::controls_of( $widget );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		$controls = self::page_options( $controls, $plan['tree'] );
		$wanted   = isset( $input['settings'] ) ? $input['settings'] : null;
		if ( 'section' === $plan['widget'] && ( is_array( $wanted ) || is_object( $wanted ) ) && isset( ( (array) $wanted )['structure'] ) ) {
			return self::error( 'settings', 'Las columnas de una sección que ya existe se agregan, quitan o mueven una por una (add, remove o move con widget_type column); su ancho, con _inline_size en cada columna. No cambié nada.' );
		}
		if ( is_object( $wanted ) ) {
			$wanted = (array) $wanted;
		}
		if ( ! is_array( $wanted ) || ! $wanted ) {
			return self::error( 'settings', 'Falta settings: los ajustes que cambian, como {clave: valor} (los que tiene, con action get).' );
		}
		$current = is_array( $plan['node']['settings'] ?? null ) ? $plan['node']['settings'] : array();
		$asked_wp = $wanted['wp'] ?? null;
		if ( isset( $controls['wp'] ) && is_array( $asked_wp ) && is_array( $current['wp'] ?? null ) ) {
			// El formulario de un widget de WordPress es un solo ajuste: los campos que no se nombran se quedan como están.
			$wanted['wp'] = array_merge( $current['wp'], $asked_wp );
		}
		$fonts   = self::own_fonts( $wanted, $controls, $current );
		$known   = self::with_list_ids( $current, $controls, $plan['node'], array_map( 'strval', array_keys( $wanted ) ) );
		$checked = Digitalisimo_AI_Widget_Schema::validate( self::with_fonts( $wanted, $fonts ), $controls, $known ) + array( 'fonts' => $fonts );
		if ( $checked['errors'] ) {
			return self::error( 'invalid_settings', self::errors_text( $checked['errors'], $plan['widget'] ) );
		}
		if ( is_array( $asked_wp ) && '' !== self::wp_check( $widget, array( 'wp' => $asked_wp ) ) ) {
			return self::error( 'invalid_settings', self::wp_check( $widget, array( 'wp' => $asked_wp ) ) );
		}
		foreach ( array_diff( array_keys( $wanted ), $checked['changed'] ) as $key ) {
			// Una lista que se mandó igual se queda como estaba guardada.
			if ( 'repeater' === (string) ( $controls[ $key ]['type'] ?? '' ) && array_key_exists( $key, $checked['settings'] ) ) {
				if ( array_key_exists( $key, $current ) ) {
					$checked['settings'][ $key ] = $current[ $key ];
				} else {
					unset( $checked['settings'][ $key ] );
				}
			}
		}
		if ( ! $checked['changed'] ) {
			return self::error( 'nothing', 'Esa pieza ya tiene esos ajustes: no hay nada que cambiar.' );
		}
		$node             = $plan['node'];
		$node['settings'] = $checked['settings'];
		$lost             = self::not_kept( $node, $widget, $controls );
		if ( '' !== $lost ) {
			return self::error( 'not_kept', $lost, 422 );
		}
		$expect           = array( 'settings' => array( $plan['element'] => $checked['changed'] ) );
		$made             = array();
		$kids             = self::nested_children( $widget, $controls, $plan['node'], $checked['settings'], $plan['tree'], $made, true );
		if ( is_wp_error( $kids ) ) {
			return $kids;
		}
		if ( is_array( $kids ) ) {
			$node['elements'] = $kids;
			$had              = array_diff( self::ids_of( $plan['node'] ), array( $plan['element'] ) );
			$has              = array_diff( self::ids_of( $node ), array( $plan['element'] ) );
			$expect['added']   = array_values( array_diff( $has, $had ) );
			$expect['removed'] = array_values( array_diff( $had, $has ) );
			// Los de dentro que se quedan pueden cambiar de orden con su lista.
			$plan['loose'] = array_values( array_intersect( array_map( function ( $kid ) { return (string) ( $kid['id'] ?? '' ); }, $kids ), $had ) );
		}
		$warns = array();
		$dry   = self::dry_checked( $node, $plan['post'], $plan['node'] );
		if ( is_wp_error( $dry ) ) {
			return $dry;
		}
		if ( '' !== $dry ) {
			$warns[] = $dry;
		}
		$plan          += array( 'after' => self::put_node( $plan['tree'], $plan['element'], $node ), 'changed' => $checked['changed'], 'settings' => $checked['settings'] );
		$plan['expect'] = self::expect( $expect );
		return self::with_checks( $plan, $checked, $controls, $warns );
	}

	/** Lo que hay que mandar además para que un cambio de letra se vea (Digitalisimo_AI_Classic_Style::own_fonts()). */
	private static function own_fonts( array $wanted, array $controls, array $current ) {
		return class_exists( 'Digitalisimo_AI_Classic_Style' ) ? Digitalisimo_AI_Classic_Style::own_fonts( $wanted, $controls, $current ) : array();
	}

	private static function with_fonts( array $wanted, array $fonts ) {
		if ( isset( $fonts['__globals__'] ) && is_array( $wanted['__globals__'] ?? null ) ) {
			$wanted['__globals__'] += $fonts['__globals__'];
		}
		return $wanted + $fonts;
	}

	/** Cuánto ocupa un menú horizontal en una línea con esos ajustes (para el modelo), o ''. */
	private static function menu_note( array $node, array $settings ) {
		if ( ! class_exists( 'Digitalisimo_AI_Classic_Style' ) || 'nav-menu' !== Digitalisimo_AI_Classic_Style::type( $node ) ) {
			return '';
		}
		$fields = Digitalisimo_AI_Classic_Style::fields( $node );
		return is_wp_error( $fields ) ? '' : Digitalisimo_AI_Classic_Style::menu_note( $node, $settings, $fields );
	}

	/**
	 * Lo que se avisa de unos ajustes ya validados. `warns` es para la persona (va en la tarjeta); `notes`, para quien
	 * llama: los que su condición esconde y los tipos de control que no se pudieron validar.
	 */
	private static function with_checks( array $plan, array $checked, array $controls, array $warns ) {
		$notes = array();
		foreach ( Digitalisimo_AI_Widget_Schema::hidden( $checked['changed'], $checked['settings'], $controls ) as $key => $condition ) {
			$notes[] = '«' . $key . '» se guardó, pero sólo cuenta cuando ' . ( is_array( $condition ) ? (string) wp_json_encode( $condition, JSON_UNESCAPED_UNICODE ) : (string) $condition ) . '.';
		}
		if ( $checked['unknown'] ) {
			$notes[] = 'Hay ajustes de un tipo propio de su complemento (' . implode( ', ', $checked['unknown'] ) . '): se guardaron tal cual, sin poder validarlos.';
		}
		$plan['before']    = ! empty( $plan['at'] ) && is_array( $plan['node']['settings'] ?? null ) ? self::with_list_ids( $plan['node']['settings'], $controls, $plan['node'], $checked['changed'] ) : array();
		$plan['controls']  = array_intersect_key( $controls, array_flip( $checked['changed'] ) );
		$plan['names']     = array_map( function ( $one ) { return trim( wp_strip_all_tags( (string) ( $one['label'] ?? '' ) ) ); }, array_intersect_key( $controls, (array) ( $checked['settings']['__dynamic__'] ?? array() ) + (array) ( $checked['settings']['__globals__'] ?? array() ) + (array) ( $plan['before']['__dynamic__'] ?? array() ) + (array) ( $plan['before']['__globals__'] ?? array() ) ) );
		$plan['sensitive'] = Digitalisimo_AI_Widget_Schema::sensitive( $checked['changed'], $checked['settings'], $controls, (string) $plan['widget'], $plan['before'] );
		$plan['labels'] = array();
		foreach ( $checked['changed'] as $key ) {
			$label = trim( wp_strip_all_tags( (string) ( $controls[ $key ]['label'] ?? '' ) ) );
			$base  = Digitalisimo_AI_Widget_Schema::device_of( (string) $key, $controls );
			if ( $base ) {
				// La variante por dispositivo: el nombre de su ajuste base y para qué pantalla.
				$screens = array( 'widescreen' => 'pantalla grande', 'laptop' => 'portátil', 'tablet_extra' => 'tableta grande', 'tablet' => 'tableta', 'mobile_extra' => 'celular grande', 'mobile' => 'celular' );
				$label   = trim( wp_strip_all_tags( (string) ( $controls[ $base[0] ]['label'] ?? $base[0] ) ) ) . ' (' . ( $screens[ $base[1] ] ?? $base[1] ) . ')';
			}
			$plan['labels'][ $key ] = $label;
		}
		$plan['fonts'] = array_diff( array_keys( (array) ( $checked['fonts'] ?? array() ) ), array( '__globals__' ) );
		if ( $plan['fonts'] && ! empty( $plan['at'] ) ) {
			$warns[] = 'Esa letra deja de seguir la tipografía de tu sitio: lo que no cambia queda como está hoy.';
		}
		if ( ! empty( $checked['freed'] ) ) {
			$names   = array_map( function ( $key ) use ( $controls ) { return '«' . self::clip( trim( wp_strip_all_tags( (string) ( $controls[ $key ]['label'] ?? $key ) ) ), 40 ) . '»'; }, array_slice( array_values( array_unique( $checked['freed'] ) ), 0, 4 ) );
			$warns[] = self::join( $names, ' y ' ) . ( count( $names ) > 1 ? ' dejan' : ' deja' ) . ' de tomar su valor del sitio y queda' . ( count( $names ) > 1 ? 'n' : '' ) . ' fijo.';
		}
		$note = self::menu_note( (array) $plan['node'], $checked['settings'] );
		if ( '' !== $note ) {
			$notes[] = $note;
		}
		$plan['notes'] = array_values( array_unique( $notes ) );
		$plan['warns'] = array_values( array_unique( $warns ) );
		return $plan;
	}

	private static function expect( array $some ) {
		return $some + array( 'added' => array(), 'removed' => array(), 'moved' => array(), 'other' => array(), 'settings' => array() );
	}

	/**
	 * La diferencia real entre el árbol de antes y el de después tiene que ser exactamente la que el plan espera: ni una
	 * pieza, ni un ajuste, ni un orden de más. Si no, no hay plan y no se escribe. La tarjeta y la huella salen de ella.
	 *
	 * @return array|WP_Error El plan con su `diff`.
	 */
	private static function guard( array $plan ) {
		if ( ! is_array( $plan['after'] ?? null ) ) {
			return self::error( 'place', 'No encontré dónde hacer ese cambio. Lee la estructura otra vez. No cambié nada.' );
		}
		$diff = self::diff( $plan['tree'], $plan['after'], (array) $plan['loose'] );
		$want = $plan['expect'];
		$same = function ( $a, $b ) {
			$a = array_values( array_map( 'strval', (array) $a ) );
			$b = array_values( array_map( 'strval', (array) $b ) );
			sort( $a );
			sort( $b );
			return $a === $b;
		};
		$ok   = ! $diff['shuffled'] && $same( array_keys( $diff['settings'] ), array_keys( $want['settings'] ) );
		foreach ( array( 'added', 'removed', 'moved', 'other' ) as $kind ) {
			$ok = $ok && $same( $diff[ $kind ], $want[ $kind ] );
		}
		foreach ( $want['settings'] as $id => $keys ) {
			$ok = $ok && $same( $diff['settings'][ $id ] ?? array(), $keys );
		}
		if ( ! $ok ) {
			return self::error( 'unexpected', 'Ese cambio habría tocado algo más de lo pedido, así que no lo hice. No cambié nada: lee la estructura otra vez y pídelo de nuevo.', 422 );
		}
		$mine  = array_merge( $diff['added'], $diff['removed'], $diff['moved'], array_map( 'strval', array_keys( $diff['settings'] ) ), array( (string) ( $plan['element'] ?? '' ) ) );
		$dirty = self::scrubbed( $plan['after'], $mine, $plan['tree'] );
		if ( '' === $dirty && 'save_global' === $plan['action'] ) {
			$dirty = self::scrubbed( array( $plan['node'] ), $mine ); // La plantilla nueva sí es un guardado de esta persona, entero.
		}
		if ( '' !== $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		if ( 'remove' === $plan['action'] && '' !== self::scrubbed( array( $plan['node'] ), $mine ) ) {
			$plan['warns'][] = 'Esa pieza tiene direcciones o código que tu usuario no puede volver a poner: si te arrepientes, tendrá que deshacerlo un administrador del sitio.';
		}
		if ( ! empty( $plan['live'] ) ) {
			$trap = Digitalisimo_AI_Popup_Rules::traps( (int) $plan['post']->ID, array( 'tree' => $plan['after'] ) );
			if ( '' !== $trap ) {
				$plan['warns'][] = 'Así no se podrá publicar: ' . $trap;
			}
		}
		if ( ! empty( $plan['others'] ) ) {
			array_unshift( $plan['warns'], self::join( $plan['others'], ' y ' ) . ( count( $plan['others'] ) > 1 ? ' tienen' : ' tiene' ) . ' cambios sin publicar en esta misma página, que aquí no están: lo que se publique primero deja fuera lo otro.' );
		}
		$plan['diff'] = $diff;
		return $plan;
	}

	/**
	 * Guardar pasa la página ENTERA por la limpieza de WordPress cuando la persona no tiene permiso de HTML libre: un
	 * cambio de título borraba el mapa o el formulario que otra persona puso al lado. Con `$before` (el diseño que hay en la
	 * base), lo que el cambio no toca se queda byte por byte (keeping()) y aquí sólo cuenta lo nuevo. Se hace la misma limpieza
	 * antes, en seco, y si se llevaría algo no hay plan: '' o por qué no.
	 *
	 * @param string[]   $mine   Las piezas que toca el cambio (para decir si es lo suyo o lo de al lado).
	 * @param array      $before El diseño de hoy (o sus dos formas), si se va a guardar con keeping(); sin él, todo es nuevo.
	 */
	private static function scrubbed( array $after, array $mine, ...$before ) {
		if ( current_user_can( 'unfiltered_html' ) || ! class_exists( 'Digitalisimo_AI_Classic_Content' ) ) {
			return '';
		}
		$wash = function ( $value ) use ( &$wash ) {
			return is_array( $value ) ? array_map( $wash, $value ) : ( is_string( $value ) ? wp_kses_post( $value ) : $value );
		};
		$lost = Digitalisimo_AI_Classic_Content::lost(
			$after,
			$before ? self::give_back( $wash( $after ), self::kept_values( $after, $before ) ) : $wash( $after ),
			$mine,
			function ( array $el ) {
				$widget   = 'widget' === ( $el['elType'] ?? '' ) ? self::widget( $el['widgetType'] ?? '' ) : null;
				$controls = $widget && ! self::is_atomic( $widget ) ? self::controls_of( $widget ) : array();
				return is_wp_error( $controls ) ? array() : Digitalisimo_AI_Widget_Schema::painted( $controls, $el['widgetType'] ?? '' );
			}
		);
		$bare = $lost['mine'] ? Digitalisimo_AI_Assistant_Tools::bare_mails( $after ) : $after;
		if ( $bare !== $after && '' === self::scrubbed( $bare, $mine, ...$before ) ) {
			return 'Un correo escrito entre los signos de menor y mayor que no se ve en la página: el navegador lo toma por una etiqueta, y al guardar desde tu usuario el sitio lo quitaría. Escribe el correo sin esos signos. No cambié nada.';
		}
		if ( $lost['mine'] ) {
			return 'Tu usuario no tiene permiso de HTML libre: al guardar, el sitio quitaría código o cambiaría direcciones u otros datos de esa pieza (' . self::join( array_slice( $lost['mine'], 0, 4 ) ) . '). No cambié nada. Pídeselo a un administrador del sitio.';
		}
		if ( $lost['code'] ) {
			return 'Tu usuario no tiene permiso de HTML libre, y guardar esta página desde él borraría código de otras piezas (' . self::join( array_slice( $lost['code'], 0, 4 ) ) . '). No cambié nada. Pídeselo a un administrador del sitio.';
		}
		return $lost['other'] ? 'Tu usuario no tiene permiso de HTML libre, y guardar esta página desde él cambiaría direcciones, CSS u otros datos de otras piezas (' . self::join( array_slice( $lost['other'], 0, 4 ) ) . '). No cambié nada. Pídeselo a un administrador del sitio.' : '';
	}

	/** Lo mismo, para las otras herramientas que guardan el diseño entero con keeping(): '' o por qué no. */
	public static function scrub_note( array $after, array $mine, array $before ) {
		return self::scrubbed( $after, $mine, $before );
	}

	/** Después de guardar: ¿a esta persona se le guardó otra cosa que `$after`? Con HTML libre no se limpia nada. */
	public static function came_out_different( array $after, array $saved ) {
		return ! current_user_can( 'unfiltered_html' ) && (bool) array_filter( Digitalisimo_AI_Classic_Content::lost( $after, $saved ) );
	}

	/** Una pieza sin las claves vivas que tenga puestas, para el registro de deshacer: [ la copia, cómo se llaman ]. */
	private static function without_secrets( array $node ) {
		$names = array();
		$clean = function ( array $el ) use ( &$clean, &$names ) {
			$widget   = 'widget' === ( $el['elType'] ?? '' ) ? self::widget( $el['widgetType'] ?? '' ) : null;
			$controls = $widget && ! self::is_atomic( $widget ) ? self::controls_of( $widget ) : array();
			$controls = is_wp_error( $controls ) ? array() : $controls;
			if ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
				$el['settings'] = self::hide_secrets( $el['settings'], $controls, $names );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = array_map( function ( $kid ) use ( $clean ) { return is_array( $kid ) ? $clean( $kid ) : $kid; }, $el['elements'] );
			}
			return $el;
		};
		$node = $clean( $node );
		return array( $node, array_values( array_unique( $names ) ) );
	}

	/** Unos ajustes con sus claves vivas cambiadas por GONE, según el control de cada uno. */
	private static function hide_secrets( array $settings, array $controls, array &$names ) {
		foreach ( $settings as $key => $value ) {
			$control = is_array( $controls[ $key ] ?? null ) ? $controls[ $key ] : null;
			if ( is_array( $value ) && 'wp' === (string) $key && 'wp_widget' === (string) ( $control['type'] ?? 'wp_widget' ) ) {
				// Los campos de un widget de WordPress: no son controles, sólo se sabe cómo se llaman.
				$settings[ $key ] = self::hide_secrets( $value, array(), $names );
			} elseif ( is_array( $value ) ) {
				$fields = $control && 'repeater' === (string) ( $control['type'] ?? '' ) ? Digitalisimo_AI_Widget_Schema::fields( $control ) : array();
				foreach ( $value as $i => $item ) {
					if ( is_array( $item ) && $fields ) {
						$settings[ $key ][ $i ] = self::hide_secrets( $item, $fields, $names );
					}
				}
			} elseif ( Digitalisimo_AI_Widget_Schema::live_secret( (string) $key, $value, $control ) ) {
				$names[]          = self::quoted_label( (string) $key, $control );
				$settings[ $key ] = self::GONE;
			}
			if ( is_array( $settings[ $key ] ) || ( is_string( $settings[ $key ] ) && self::GONE !== $settings[ $key ] ) ) {
				// La de un webhook que va con su tipo (el editor nuevo), como pareja {key, value} o dentro de un texto con datos o con código.
				$text             = is_string( $settings[ $key ] ) ? self::WHOLE . self::quoted_label( (string) $key, $control ) : '«webhook»';
				$settings[ $key ] = Digitalisimo_AI_Widget_Schema::without_webhooks( $settings[ $key ], function ( $url, $host, $inside = false, $raw = '' ) use ( &$names, $text ) {
					if ( 0 === strpos( $url, self::GONE ) ) {
						return $url;
					}
					$names[] = '…' === $host && ! $inside ? $text : '«webhook»';
					return self::GONE . ( $inside ? self::tag_of( $url, $raw ) : '' );
				}, (string) $key );
			}
		}
		$names = array_values( array_filter( $names ) );
		return $settings;
	}

	/** Un texto que no se copia, porque no se pudo separar de él la dirección de un webhook (casi nunca pasa): así va en `hidden`. */
	const WHOLE = 'el texto de ';

	private static function quoted_label( $key, $control ) {
		$label = $control ? trim( wp_strip_all_tags( (string) ( $control['label'] ?? '' ) ) ) : '';
		return '«' . self::clip( '' !== $label ? $label : str_replace( '_', ' ', $key ), 40 ) . '»';
	}

	/** Lo que no se copió: los nombres de las claves, y los de los textos enteros. @return array{0:string[],1:string[]} */
	private static function keys_and_texts( array $names ) {
		$texts = array_values( array_filter( $names, function ( $name ) { return 0 === strpos( (string) $name, self::WHOLE ); } ) );
		return array( array_values( array_diff( $names, $texts ) ), $texts );
	}

	/** De una pieza, las claves que deshacer no podría regresar: al quitarla, todas; al configurarla, las que se cambian. */
	private static function lost_secrets( array $plan ) {
		if ( ! in_array( $plan['action'], array( 'remove', 'configure' ), true ) ) {
			return array();
		}
		$node = $plan['node'];
		if ( 'configure' === $plan['action'] ) {
			$node['elements'] = array_values( array_filter( (array) ( $node['elements'] ?? array() ), function ( $kid ) use ( $plan ) { return in_array( (string) ( $kid['id'] ?? '' ), (array) ( $plan['diff']['removed'] ?? array() ), true ); } ) );
			$node['settings'] = array_intersect_key( (array) ( $node['settings'] ?? array() ), array_flip( (array) $plan['changed'] ) );
		}
		return self::without_secrets( $node )[1];
	}

	/** Lo que va en el registro en lugar de una clave viva. */
	const GONE = '__digitalisimo_clave_no_copiada__';

	/** La marca y su huella (tag_of()). */
	const MARKED = '/__digitalisimo_clave_no_copiada__(#[0-9a-f]{8})?(~[0-9a-f]{8})?/';

	/** Dentro de un texto puede haber varias: con esto se sabe cuál es cuál, sin poder leerla. Si va con escapes, también cómo. */
	private static function tag_of( $url, $raw = '' ) {
		return '#' . substr( md5( $url ), 0, 8 ) . ( '' !== $raw && $raw !== $url ? '~' . substr( md5( $raw ), 0, 8 ) : '' );
	}

	/** @var string[] Los datos de un JSON que with_secrets() dejó vacíos: su clave ya no está. */
	private static $blank = array();

	/** La copia de una pieza con las claves que tiene AHORA en el mismo lugar; sin ellas, ese dato vacío. */
	private static function with_secrets( $copy, $now, $key = '' ) {
		if ( is_array( $copy ) ) {
			foreach ( $copy as $k => $one ) {
				$there = is_array( $now ) ? ( $now[ $k ] ?? null ) : null;
				if ( is_array( $one ) && isset( $one['_id'] ) && is_array( $now ) ) {
					foreach ( $now as $other ) {
						if ( is_array( $other ) && (string) ( $other['_id'] ?? '' ) === (string) $one['_id'] ) {
							$there = $other;
						}
					}
				}
				$copy[ $k ] = self::with_secrets( $one, $there, is_string( $k ) ? $k : $key );
			}
			return $copy;
		}
		if ( is_string( $copy ) && self::GONE !== $copy && false !== strpos( $copy, self::GONE ) ) {
			// Dentro de un texto: cada una, si sigue ahí, y escrita como estaba. La que ya no está queda vacía: otra en su lugar mandaría los
			// datos de uno al servicio de otro.
			$urls = array();
			$raws = array();
			foreach ( array( $key, 'webhook' ) as $name ) {
				if ( ! $urls ) {
					Digitalisimo_AI_Widget_Schema::without_webhooks( array( $name => $now ), function ( $url, $host, $inside = false, $raw = '' ) use ( &$urls, &$raws, $name, $key ) {
						// Sin saber cómo se llama el ajuste, sólo lo que es una dirección completa.
						if ( $name === $key || false !== strpos( $url, '//' ) ) {
							$raw = '' !== $raw ? $raw : $url;
							$raws[ self::tag_of( $url, $raw ) ] = $raw;
							$urls[ self::tag_of( $url ) ]       = $urls[ self::tag_of( $url ) ] ?? $raw;
						}
						return '';
					} );
				}
			}
			if ( 1 === count( $urls ) && 1 === preg_match_all( self::MARKED, $copy, $m ) && '' === ( $m[1][0] ?? '' ) ) {
				$urls[''] = reset( $urls ); // De antes de que cada una llevara su huella: si sólo hay una, es ésa.
			}
			self::$blank = array_merge( self::$blank, self::blanks( $copy, array_keys( $urls ) ) );
			return (string) preg_replace_callback( self::MARKED, function ( $m ) use ( $urls, $raws ) {
				return (string) ( $raws[ ( $m[1] ?? '' ) . ( $m[2] ?? '' ) ] ?? $urls[ $m[1] ?? '' ] ?? '' );
			}, $copy );
		}
		return self::GONE === $copy ? ( is_string( $now ) ? $now : '' ) : $copy;
	}

	/** Cómo se llaman los datos de ese JSON cuya clave no está entre las que hay: «leads › webhook». @param string[] $tags */
	private static function blanks( $text, array $tags ) {
		$out  = array();
		$gone = function ( $one ) use ( $tags ) {
			preg_match_all( self::MARKED, $one, $m );
			return count( array_diff( $m[1], $tags ) );
		};
		$seen = 0;
		$walk = function ( $value, array $path ) use ( &$walk, &$out, &$seen, $gone ) {
			foreach ( $value as $key => $one ) {
				$here = is_string( $key ) ? array_merge( $path, array( $key ) ) : $path;
				if ( is_array( $one ) ) {
					$walk( $one, $here );
				} elseif ( is_string( $one ) && $gone( $one ) ) {
					$seen += $gone( $one );
					$out[] = '«' . self::clip( $here ? implode( ' › ', $here ) : 'webhook', 60 ) . '»';
				}
			}
		};
		$data = json_decode( $text, true );
		if ( is_array( $data ) ) {
			$walk( $data, array() );
		}
		if ( $gone( $text ) > $seen ) { // Lo que no es un JSON, o lleva una clave repetida: al leerlo sólo queda la última.
			$out[] = '«webhook»';
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * La huella de un plan: el documento, cómo está AHORA todo su árbol, qué pieza, a dónde y con qué ajustes. La guarda
	 * la tarjeta (`plan_seal`) y se compara al aplicar, con el candado puesto: si algo de la página cambió desde que se
	 * mostró, no se escribe. No entran los ids nuevos (salen al azar en cada plan).
	 */
	public static function seal( array $plan ) {
		if ( isset( $plan['entry'] ) ) {
			return md5( (string) wp_json_encode( array( 'undo', (string) ( $plan['entry']['id'] ?? '' ), (string) ( $plan['tree_hash'] ?? '' ) ) ) );
		}
		$place = isset( $plan['place'] ) ? array( (string) $plan['place']['parent'], (int) $plan['place']['index'], (string) $plan['place']['wrap'] ) : null;
		$new   = in_array( $plan['action'], array( 'add' ), true );
		return md5( (string) wp_json_encode( array( (string) $plan['action'], (int) $plan['post']->ID, self::hash( $plan['tree'] ), $new ? '' : (string) $plan['element'], (string) $plan['widget'], $place, isset( $plan['changed'] ) ? array( $plan['changed'], self::hash( array_intersect_key( (array) $plan['settings'], array_flip( $plan['changed'] ) ) ) ) : null ) + ( isset( $plan['template'] ) || isset( $plan['title'] ) ? array( 9 => array( $plan['template'] ?? 0, $plan['title'] ?? '' ) ) : array() ) ) );
	}

	/** Lo que el segundo paso del MCP ata a su código (Digitalisimo_AI_Confirm::bind()): la huella, sin ids al azar. */
	public static function confirm_plan( $plan ) {
		return is_array( $plan ) ? array( 'seal' => self::seal( $plan ) ) : $plan;
	}

	private static function stale() {
		return self::error( 'stale', 'La página cambió después de mostrarse este cambio y ya no es lo mismo que se iba a hacer: no cambié nada. Vuelve a proponerlo para que la persona vea lo que hay ahora.', 422 );
	}

	/* ------------------------------------------------------------------ */
	/* Widgets con piezas dentro (pestañas, acordeón, carrusel anidado).    */
	/* ------------------------------------------------------------------ */

	private static function config_of( $widget ) {
		static $seen = array();
		$type = (string) $widget->get_name();
		if ( ! isset( $seen[ $type ] ) ) {
			try {
				$seen[ $type ] = method_exists( $widget, 'get_config' ) ? (array) $widget->get_config() : array();
			} catch ( \Throwable $e ) {
				$seen[ $type ] = array();
			}
		}
		return $seen[ $type ];
	}

	/** Los hijos de fábrica de un widget anidado, con ids nuevos. */
	private static function default_children( $widget, array $tree, array &$made ) {
		$config = self::config_of( $widget );
		$kids   = $config['defaults']['elements'] ?? array();
		$out    = array();
		foreach ( is_array( $kids ) ? $kids : array() as $kid ) {
			if ( is_array( $kid ) && isset( $kid['elType'] ) ) {
				$out[] = self::fresh_ids( array( 'id' => '', 'elType' => (string) $kid['elType'], 'settings' => is_array( $kid['settings'] ?? null ) ? $kid['settings'] : array(), 'elements' => is_array( $kid['elements'] ?? null ) ? array_values( $kid['elements'] ) : array(), 'isInner' => true ), $tree, $made );
			}
		}
		return $out;
	}

	/** El contenedor vacío de un elemento nuevo de la lista de un widget anidado. */
	private static function new_child( $widget, array $item, array $tree, array &$made ) {
		$config = self::config_of( $widget );
		$first  = $config['defaults']['elements'][0] ?? null;
		$first  = is_array( $first ) && isset( $first['elType'] ) ? $first : array( 'elType' => 'container' );
		$child  = array( 'id' => '', 'elType' => (string) $first['elType'], 'settings' => is_array( $first['settings'] ?? null ) ? $first['settings'] : array(), 'elements' => array(), 'isInner' => true );
		$title  = $item[ (string) ( $config['defaults']['repeater_title_setting'] ?? '' ) ] ?? null;
		if ( isset( $child['settings']['_title'] ) && is_string( $title ) && '' !== $title ) {
			$child['settings']['_title'] = wp_strip_all_tags( $title );
		}
		return self::fresh_ids( $child, $tree, $made );
	}

	/** La clave de la lista que manda en los contenedores de un widget anidado, o ''. */
	private static function nested_key( array $controls ) {
		$keys = array_keys( array_filter( $controls, function ( $c ) { return is_array( $c ) && 'nested-elements-repeater' === (string) ( $c['own_type'] ?? '' ); } ) );
		return 1 === count( $keys ) ? (string) $keys[0] : '';
	}

	private static function item_ids( $list ) {
		return array_map( function ( $item ) { return is_array( $item ) && is_scalar( $item['_id'] ?? null ) ? (string) $item['_id'] : ''; }, array_values( is_array( $list ) ? $list : array() ) );
	}

	/**
	 * Unos ajustes con un `_id` en cada elemento de sus listas. Los widgets heredados las guardan sin él, y un widget anidado
	 * recién hecho ni siquiera guarda la suya (la de fábrica): sin un nombre para cada elemento no se podría decir cuál se
	 * cambia ni de cuál es cada contenedor. Siempre salen los mismos: los que da `get` valen al cambiarla, y se guardan
	 * entonces. (Cuál es cuál lo resuelve Widget_Schema::pair().)
	 *
	 * @param string[]|null $keys Sólo estas listas; null, todas.
	 */
	private static function with_list_ids( array $settings, array $controls, array $node, $keys = null ) {
		$nested = self::nested_key( $controls );
		foreach ( null === $keys ? array_keys( $controls ) : $keys as $key ) {
			if ( 'repeater' !== (string) ( $controls[ $key ]['type'] ?? '' ) ) {
				continue;
			}
			$list = $settings[ $key ] ?? null;
			if ( null === $list && $key === $nested && is_array( $controls[ $key ]['default'] ?? null ) && count( (array) ( $node['elements'] ?? array() ) ) === count( $controls[ $key ]['default'] ) ) {
				$list = array_values( $controls[ $key ]['default'] );
			}
			if ( ! is_array( $list ) ) {
				continue;
			}
			$seen = array();
			foreach ( array_values( $list ) as $i => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$id = is_scalar( $item['_id'] ?? null ) ? (string) $item['_id'] : '';
				if ( '' === $id || isset( $seen[ $id ] ) ) {
					$id   = substr( md5( (string) ( $node['id'] ?? '' ) . $key . $i ), 0, 7 );
					$item = array( '_id' => $id ) + $item;
					$item['_id'] = $id;
				}
				$seen[ $id ] = true;
				$list[ $i ]  = $item;
			}
			$settings[ $key ] = $list;
		}
		return $settings;
	}

	/**
	 * Los contenedores de dentro de un widget anidado, uno por elemento de su lista y en su orden: el de un elemento que
	 * sigue (por su `_id`; sin ids, por su posición) se conserva con todo lo que tiene; el de uno nuevo sale vacío; el de
	 * uno que se va, se va con lo que tiene (la tarjeta dice cuántas piezas). null si no hay nada que acomodar.
	 *
	 * @param bool $strict Al configurar: si los contenedores ya no cuadraban con la lista, no se adivina.
	 * @return array|WP_Error|null
	 */
	private static function nested_children( $widget, array $controls, array $before, array $settings, array $tree, array &$made, $strict ) {
		$key = self::nested_key( $controls );
		if ( '' === $key ) {
			return null;
		}
		$kids    = array_values( array_filter( (array) ( $before['elements'] ?? array() ), 'is_array' ) );
		$default = is_array( $controls[ $key ]['default'] ?? null ) ? $controls[ $key ]['default'] : array();
		$had     = self::with_list_ids( is_array( $before['settings'] ?? null ) ? $before['settings'] : array(), $controls, $before, array( $key ) );
		$old     = is_array( $had[ $key ] ?? null ) ? $had[ $key ] : $default;
		$new     = is_array( $settings[ $key ] ?? null ) ? $settings[ $key ] : $default;
		$old_ids = self::item_ids( $old );
		$new_ids = self::item_ids( $new );
		if ( $old_ids === $new_ids && count( $kids ) === count( $new ) ) {
			return null;
		}
		if ( count( $kids ) !== count( $old ) ) {
			if ( ! $strict || $old_ids === $new_ids ) {
				return null;
			}
			return self::error( 'nested', 'Esa pieza trae dentro ' . self::count_words( count( $kids ), 'contenedor', 'contenedores' ) . ' y su lista tiene ' . self::count_words( count( $old ), 'elemento', 'elementos' ) . ': no cuadran desde antes, así que no sé cuál es de cuál. No cambié nada: ajústala en el editor.', 409 );
		}
		$pair = Digitalisimo_AI_Widget_Schema::pair( $new, $old );
		if ( is_string( $pair ) ) {
			return self::error( 'nested', 'En la lista de esa pieza ' . $pair . Digitalisimo_AI_Widget_Schema::known_items( $old ) . ' No cambié nada.', 400 );
		}
		$out   = array();
		$used  = array();
		foreach ( $new_ids as $j => $id ) {
			$from = $pair[ $j ] ?? null;
			if ( null !== $from && ! isset( $used[ $from ] ) ) {
				$used[ $from ] = true;
				$out[]         = $kids[ $from ];
				continue;
			}
			$out[] = self::new_child( $widget, is_array( $new[ $j ] ) ? $new[ $j ] : array(), $tree, $made );
		}
		return $out;
	}

	/**
	 * Como el editor al soltar un widget: las listas que trae de fábrica se guardan con un `_id` por elemento (el
	 * widget lo usa al pintarse).
	 */
	private static function with_item_ids( array $settings, array $controls ) {
		foreach ( $controls as $key => $control ) {
			if ( ! is_array( $control ) || 'repeater' !== (string) ( $control['type'] ?? '' ) || array_key_exists( $key, $settings ) || empty( $control['default'] ) || ! is_array( $control['default'] ) ) {
				continue;
			}
			$list = array();
			foreach ( array_values( $control['default'] ) as $i => $item ) {
				if ( ! is_array( $item ) ) {
					continue 2;
				}
				if ( ! isset( $item['_id'] ) || '' === (string) $item['_id'] ) {
					$item['_id'] = substr( md5( $key . '|' . $i . '|' . wp_json_encode( $item ) ), 0, 7 );
				}
				$list[] = $item;
			}
			$settings[ $key ] = $list;
		}
		return $settings;
	}

	private static function errors_text( array $errors, $type ) {
		$shown = array_slice( $errors, 0, 6 );
		return 'No cambié nada: ' . implode( ' ', $shown ) . ( count( $errors ) > 6 ? ' (y ' . ( count( $errors ) - 6 ) . ' más).' : '' ) . ' Los ajustes de «' . self::clip( (string) Digitalisimo_AI_Assistant_Tools::marca_out( $type ) ) . '», con action get.';
	}

	/** La huella de lo pedido (para saber, tras un corte, si ese cambio ya se anotó). */
	private static function print_of( array $input ) {
		return md5( (string) wp_json_encode( array_intersect_key( $input, array( 'action' => 1, 'post_id' => 1, 'element_id' => 1, 'widget_type' => 1, 'settings' => 1, 'place' => 1, 'global_id' => 1, 'title' => 1, 'revision_id' => 1 ) ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	/** @var array|null Con qué se llamó (para rehacer el plan con el candado puesto y anotar su huella). */
	private static $input = null;

	public static function execute( $input = null ) {
		self::$input = is_array( $input ) ? $input : array();
		try {
			return parent::execute( $input );
		} finally {
			self::$input = null;
		}
	}

	protected static function apply( array $plan ) {
		$post = $plan['post'];
		$lock = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . (int) $post->ID, self::LOCK_TTL ) : false;
		if ( ! $lock ) {
			return self::error( 'busy', 'Hay otro cambio en curso en ese documento. Inténtalo en un momento.', 409 );
		}
		try {
			// Otra vez, con el candado puesto y sobre lo guardado AHORA (de la base, no de lo que esta petición ya tenía leído).
			// Si la página ya no es la que vio la persona en la tarjeta (`plan_seal`), o cambió en este instante, no se escribe.
			self::reread_post( $post->ID );
			$base  = self::design_of( $post->ID ); // Antes de leer el árbol: ver save() y mark_base().
			$input = is_array( self::$input ) ? self::$input : array();
			$fresh = self::plan( $input );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			$given = isset( $input['plan_seal'] ) && is_string( $input['plan_seal'] ) ? $input['plan_seal'] : '';
			$seal  = self::seal( $fresh );
			if ( ( '' !== $given && ! hash_equals( $seal, $given ) ) || ! hash_equals( $seal, self::seal( $plan ) ) ) {
				return self::stale();
			}
			$plan   = $fresh;
			$action = $plan['action'];
			$entry  = array( 'post' => (int) $post->ID, 'action' => $action, 'element' => (string) $plan['element'], 'widget' => (string) $plan['widget'], 'name' => (string) $plan['name'], 'where' => self::where( $post ), 'pending' => 1, 'print' => self::print_of( $input ), 'tree_was' => self::hash( $plan['tree'] ), 'old_format' => $plan['old_format'] ? 1 : 0 );
			$global = 0;
			if ( 'save_global' === $action ) {
				$global = self::create_global( $plan );
				if ( is_wp_error( $global ) ) {
					return $global;
				}
				$here                       = self::locate( $plan['after'], (string) $plan['element'] )['node'];
				$here['templateID']         = $global;
				$plan['after']              = self::put_node( $plan['after'], (string) $plan['element'], $here );
				$entry['global']            = $global;
			}
			if ( 'save_global' === $action || 'unlink' === $action ) {
				$entry['action'] = 'configure'; // Se deshace igual: la pieza como estaba.
			}
			if ( 'restore' === $action ) {
				$entry['tree'] = $plan['copy_of'];
			} elseif ( in_array( $action, array( 'configure', 'remove', 'save_global', 'unlink' ), true ) ) {
				// Sin las claves vivas que tenga puestas: el registro vive en las opciones del sitio.
				list( $copy )      = self::without_secrets( $plan['node'] );
				$entry['node_was'] = self::hash( $plan['node'] );
				$entry['hidden']   = self::lost_secrets( $plan );
				$entry                += 'remove' !== $action ? array( 'before' => $copy ) : array( 'removed' => $copy, 'from' => array( 'parent' => $plan['at']['parent'], 'index' => $plan['at']['index'] ) );
			} else {
				$entry += array( 'piece' => (string) $plan['piece'] );
				if ( 'move' === $action ) {
					$entry['inner'] = self::inner_marks( $plan['node'] );
					$entry         += array( 'from' => array( 'parent' => $plan['at']['parent'], 'index' => $plan['at']['index'] ) );
				}
			}
			if ( ! empty( $plan['widths'] ) ) {
				$entry['widths'] = $plan['widths'];
			}
			// La copia para deshacer, ANTES de escribir. Desde aquí sólo se quita si se comprobó que la página está como antes.
			$id     = self::add( $entry );
			$saved  = self::save( (int) $post->ID, $plan['after'], $plan['tree'], $base );
			if ( is_wp_error( $saved ) && self::ERR . 'stale' === $saved->get_error_code() ) {
				self::drop( $id ); // Alguien guardó la página en este instante: no se escribió nada.
				if ( $global ) {
					wp_delete_post( $global, true );
				}
				return $saved;
			}
			$target = 'duplicate' === $action ? (string) $plan['piece'] : (string) $plan['element'];
			$why    = '';
			$fell   = '';
			if ( is_wp_error( $saved ) ) {
				$why = $saved->get_error_message();
			} else {
				// Lo que el constructor tiró: la pieza que se ponía, o cualquier otra que nadie pidió quitar.
				$seen = 'restore' === $action ? true : self::locate( $saved, $target );
				$rest = self::diff( $plan['after'], $saved );
				if ( 'remove' === $action ? (bool) $seen : ! $seen ) {
					$why = 'remove' === $action ? 'El constructor guardó el documento, pero dejó la pieza ahí.' : 'El constructor no admitió esa pieza en ese lugar.';
				} elseif ( $rest['removed'] ) {
					$why = 'Al guardar, el constructor quitó ' . self::count_words( count( $rest['removed'] ), 'pieza', 'piezas' ) . ' que nadie pidió quitar.';
				}
			}
			if ( '' !== $why ) {
				list( $state, $returned ) = self::settle( (int) $post->ID, $plan['tree'], $plan['after'] );
				if ( 'before' === $state ) {
					self::drop( $id );
					if ( $global ) {
						wp_delete_post( $global, true );
					}
					$why = rtrim( str_replace( ' No cambié nada.', '', $why ) );
					return self::error( 'save_failed', $why . ( $returned ? ' Devolví la página a como estaba.' : ' La página está como estaba: no cambié nada.' ), $returned || ! is_wp_error( $saved ) ? 500 : 409 );
				}
				if ( 'after' !== $state ) {
					self::$aside = null; // Lo apartado se queda en la base (ASIDE_META): es lo único que tiene el diseño de antes.
					$left        = self::tree( (int) $post->ID );
					if ( 'move' === $action && ! is_wp_error( $left ) && ! self::locate( $left, (string) $plan['element'] ) ) {
						// Se quería mover y se perdió: deshacer es devolverla a su lugar, y para eso hace falta la pieza.
						list( $copy ) = self::without_secrets( $plan['node'] );
						self::update_entry( $id, array( 'action' => 'remove', 'removed' => $copy, 'node_was' => self::hash( $plan['node'] ), 'hidden' => self::without_secrets( $plan['node'] )[1] ) );
					}
					return self::error( 'save_failed', $why . ' No quedó completo y no pude devolver la página a como estaba: la copia para deshacerlo sigue guardada (action undo, change_id ' . $id . '). Revisa la página antes de repetir.', 500 );
				}
				// Sí quedó: lo que falló fue otro complemento, después de guardar.
				$fell  = $why;
				$saved = self::tree( (int) $post->ID );
				$seen  = 'restore' === $action ? true : self::locate( $saved, $target );
				$rest  = self::diff( $plan['after'], $saved );
			}
			// De aquí en adelante ya se escribió: ningún error 4xx (un 4xx dice «no se hizo nada»).
			$out   = array( 'ok' => true, 'change_id' => $id, 'donde' => self::where( $post ) );
			$note  = array( 'Se puede deshacer con action undo y este change_id.' );
			$warn  = array_merge( $plan['warns'], $plan['notes'] );
			$extra = array( 'pending' => 0, 'tree_now' => self::hash( $saved ) );
			if ( '' !== $fell ) {
				array_unshift( $warn, 'El cambio sí quedó guardado, pero después falló otra cosa: ' . $fell . ' Revisa la página en la vista previa.' );
			}
			if ( 'restore' === $action ) {
				$extra['hash'] = $extra['tree_now'];
				if ( class_exists( 'Digitalisimo_AI_Pending_Guard' ) ) {
					Digitalisimo_AI_Pending_Guard::forget( $post->ID );
				}
				if ( '' === $plan['copy_of'] ) {
					self::drop( $id );
					$out['change_id'] = '';
					$note             = array( 'Por su tamaño no se guardó copia: no se puede deshacer desde aquí.' );
				}
			} elseif ( 'remove' !== $action ) {
				$piece         = 'configure' === $action ? $seen : self::locate( $saved, (string) $plan['piece'] );
				$extra['hash'] = self::hash( $piece ? $piece['node'] : null );
				$extra['to']   = $piece ? array( 'parent' => $piece['parent'], 'index' => $piece['index'] ) : null;
				$out['element_id'] = (string) $seen['node']['id'];
			}
			if ( 'add' === $action || 'configure' === $action ) {
				// Lo que el sitio dejó distinto al guardar (su limpieza, o el propio widget): se dice, no se calla.
				$now    = is_array( $seen['node']['settings'] ?? null ) ? $seen['node']['settings'] : array();
				$differ = array();
				foreach ( $plan['changed'] as $key ) {
					if ( self::hash( $now[ $key ] ?? null ) !== self::hash( $plan['settings'][ $key ] ?? null ) ) {
						$differ[] = $key;
					}
				}
				if ( $differ ) {
					$warn[] = 'Al guardar, el sitio dejó distinto de lo pedido: ' . implode( ', ', array_slice( $differ, 0, 8 ) ) . ' (léelo con action get).';
				}
				$out['ajustes'] = count( $plan['changed'] );
			}
			// Y el resto de la página: lo que el constructor haya acomodado en otras piezas también se dice.
			$others = array_diff( array_unique( array_merge( $rest['added'], $rest['removed'], $rest['moved'], $rest['other'], array_map( 'strval', array_keys( $rest['settings'] ) ) ) ), array( (string) $plan['element'], (string) ( $plan['piece'] ?? '' ) ) );
			if ( $others && 'restore' !== $action ) {
				$warn[] = 'Al guardar, el constructor acomodó también ' . self::count_words( count( $others ), 'pieza', 'piezas' ) . ' de la página: revísala en la vista previa antes de publicar.';
			}
			self::update_entry( $id, $extra );
			if ( $global ) {
				$out['global_id'] = $global;
				$note[]           = 'La copia quedó enlazada. Si se deshace, el widget global se va a la papelera, salvo que otra página ya lo use.';
			}
			if ( 'add' === $action ) {
				$out['widget_type'] = (string) Digitalisimo_AI_Assistant_Tools::marca_out( $plan['widget'] );
			}
			if ( isset( $plan['place'] ) ) {
				$out['lugar'] = $plan['place']['words'];
			}
			$inside = self::inside_words( $plan );
			if ( '' !== $inside ) {
				$out['dentro'] = $inside;
			}
			if ( $plan['live'] ) {
				$out['sin_publicar'] = true;
				$note[]              = self::PENDING;
			}
			if ( ! empty( $entry['hidden'] ) ) {
				$note[] = self::secret_words( $entry['hidden'], $action );
			}
			if ( $plan['old_format'] ) {
				$note[] = self::OLD_FORMAT;
			}
			if ( self::sitewide( $post ) ) {
				$out['se_ve_en_todo_el_sitio'] = true;
			}
			if ( self::self_editing( $post->ID ) ) {
				$note[] = 'Tienes abierto este documento en el editor: recárgalo antes de seguir, porque si pulsas «Actualizar» ahí se perdería este cambio.';
			}
			if ( $warn ) {
				$out['avisos'] = array_values( $warn );
			}
			$out['nota'] = implode( ' ', $note );
			return $out;
		} finally {
			self::clear_aside();
			Digitalisimo_AI_Assistant_Guard::unlock( $lock );
		}
	}

	/** Un cambio anotado cuya pieza sigue como antes de él no llegó a guardarse (el proceso murió en medio). */
	protected static function took_effect( array $entry ) {
		if ( empty( $entry['pending'] ) ) {
			return true;
		}
		$tree = self::tree( (int) ( $entry['post'] ?? 0 ) );
		if ( is_wp_error( $tree ) ) {
			return true;
		}
		$action = (string) ( $entry['action'] ?? '' );
		if ( 'restore' === $action ) {
			return self::hash( $tree ) !== (string) ( $entry['tree_was'] ?? '' );
		}
		$here   = self::locate( $tree, (string) ( $entry['element'] ?? '' ) );
		if ( 'add' === $action || 'duplicate' === $action ) {
			return (bool) self::locate( $tree, (string) ( $entry['piece'] ?? '' ) );
		}
		if ( 'remove' === $action ) {
			return ! $here;
		}
		if ( 'configure' === $action ) {
			return ! $here || self::hash( $here['node'] ) !== ( isset( $entry['node_was'] ) ? (string) $entry['node_was'] : self::hash( $entry['before'] ?? null ) );
		}
		// move
		return ! $here || $here['parent'] !== (string) ( $entry['from']['parent'] ?? '' ) || (int) $here['index'] !== (int) ( $entry['from']['index'] ?? -1 );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que hace falta para deshacer: el árbol como quedaría (`after`), que es el de ahora con SÓLO esa pieza devuelta
	 * a como estaba (confined()). Se niega si la pieza cambió después de ese cambio.
	 */
	protected static function undo_check( array $entry ) {
		if ( ! self::can_design() ) {
			return self::forbidden( 'Tu usuario sólo puede cambiar el contenido en el constructor.' );
		}
		$post = self::document( $entry['post'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierto ' . self::where( $post ) . ' en el editor ahora: inténtalo cuando lo cierre.', 409 );
		}
		if ( ! self::took_effect( $entry ) ) {
			return self::error( 'never_saved', 'Ese cambio se cortó antes de guardarse: no quedó, así que no hay nada que deshacer.', 409 );
		}
		$tree = self::tree( $post->ID );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$action  = (string) ( $entry['action'] ?? '' );
		$element = (string) ( $entry['element'] ?? '' );
		$changed = self::error( 'changed_since', 'Después de ese cambio alguien cambió esa misma pieza: no lo deshago para no borrar ese cambio.', 409 );
		$gone    = self::error( 'gone', 'Esa pieza ya no está en ' . (string) ( $entry['where'] ?? 'ese documento' ) . '.', 409 );
		$after   = null;
		$touch   = array();
		$secret  = '';
		if ( 'restore' === $action ) {
			$after = self::unpack_tree( $entry['tree'] ?? '' );
			if ( ! $after || ( empty( $entry['pending'] ) && self::hash( $tree ) !== (string) ( $entry['hash'] ?? '' ) ) ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió la página: no lo deshago para no borrar lo suyo.', 409 );
			}
			$touch = array_values( array_unique( array_merge( self::ids_of( array( 'elements' => $tree ) ), self::ids_of( array( 'elements' => $after ) ) ) ) );
		} elseif ( 'add' === $action || 'duplicate' === $action ) {
			$piece = self::locate( $tree, (string) ( $entry['piece'] ?? '' ) );
			if ( ! $piece ) {
				return $gone;
			}
			if ( empty( $entry['pending'] ) && self::hash( $piece['node'] ) !== (string) ( $entry['hash'] ?? '' ) ) {
				return $changed;
			}
			$after = self::detach( $tree, $piece['node']['id'] );
			$touch = self::ids_of( $piece['node'] );
		} elseif ( 'configure' === $action ) {
			$here = self::locate( $tree, $element );
			if ( ! $here ) {
				return $gone;
			}
			if ( ! is_array( $entry['before'] ?? null ) || ( empty( $entry['pending'] ) && self::hash( $here['node'] ) !== (string) ( $entry['hash'] ?? '' ) ) ) {
				return $changed;
			}
			// Las claves que no se copiaron siguen como estén ahora en la pieza.
			self::$blank = array();
			$before      = self::with_secrets( $entry['before'], $here['node'] );
			$after  = self::put_node( $tree, $element, $before );
			$touch  = array_merge( self::ids_of( $here['node'] ), self::ids_of( $before ) );
			list( $other, $texts ) = self::keys_and_texts( (array) ( $entry['hidden'] ?? array() ) );
			$other = self::$blank ? array_diff( $other, array( '«webhook»' ) ) : $other;
			if ( self::hash( $before ) !== (string) ( $entry['node_was'] ?? '' ) ) {
				$secret = implode( ' ', array_filter( array(
					self::$blank ? 'La dirección que tenía antes ' . self::join( array_unique( self::$blank ) ) . ' no se guardó para deshacer y ya no está en la página: ese dato queda vacío y hay que volver a escribirlo.' : '',
					$other ? 'Lo que tenía antes en ' . self::join( $other ) . ' (la clave de un servicio) no se guardó para deshacer: queda lo que tiene ahora.' : '',
					$texts ? 'No se guardó para deshacer ' . self::join( $texts ) . ', porque llevaba la dirección secreta de un webhook y no se pudo separar: queda el que tiene ahora.' : '',
				) ) );
			}
		} else {
			$from   = is_array( $entry['from'] ?? null ) ? $entry['from'] : array( 'parent' => '', 'index' => 0 );
			$parent = (string) ( $from['parent'] ?? '' );
			if ( '' !== $parent && ! self::locate( $tree, $parent ) ) {
				return self::error( 'gone', 'El contenedor donde estaba esa pieza ya no existe: no puedo devolverla a su lugar.', 409 );
			}
			if ( 'remove' === $action ) {
				if ( ! is_array( $entry['removed'] ?? null ) || array_intersect( self::ids_of( $entry['removed'] ), array_map( 'strval', array_keys( self::flat( $tree ) ) ) ) ) {
					return self::error( 'changed_since', 'Esa pieza (o algo de lo que tenía dentro) ya está otra vez en la página.', 409 );
				}
				$back   = self::with_secrets( $entry['removed'], array() );
				$after  = self::insert( $tree, $parent, (int) ( $from['index'] ?? 0 ), $back );
				$touch  = self::ids_of( $back );
				list( $keys, $texts ) = self::keys_and_texts( (array) ( $entry['hidden'] ?? array() ) );
				$secret = implode( ' ', array_filter( array(
					$keys ? 'La pieza vuelve sin ' . self::join( $keys ) . ' (la clave de un servicio), que no se guardó para deshacer: hay que volver a escribirla.' : '',
					$texts ? 'La pieza vuelve sin ' . self::join( $texts ) . ': llevaba la dirección secreta de un webhook y no se guardó para deshacer. Hay que volver a escribirlo.' : '',
				) ) );
			} else {
				// move: la pieza (o su envoltura) sigue donde la dejó el cambio.
				$piece = self::locate( $tree, (string) ( $entry['piece'] ?? '' ) );
				$here  = self::locate( $tree, $element );
				if ( ! $piece || ! $here ) {
					return $gone;
				}
				if ( empty( $entry['pending'] ) && ( self::hash( $piece['node'] ) !== (string) ( $entry['hash'] ?? '' ) || $piece['parent'] !== (string) ( $entry['to']['parent'] ?? '' ) ) ) {
					return $changed;
				}
				$without = self::detach( $tree, $piece['node']['id'] );
				$back    = ! empty( $entry['inner'] ) ? self::inner( $here['node'], ! empty( $entry['inner'][ $element ] ) ) : $here['node'];
				$after   = is_array( $without ) ? self::insert( $without, $parent, (int) ( $from['index'] ?? 0 ), $back ) : null;
				$touch   = self::ids_of( $piece['node'] );
			}
		}
		if ( is_array( $after ) && ! empty( $entry['widths'] ) && is_array( $entry['widths'] ) ) {
			// Los anchos de las otras columnas, como estaban; si alguien los cambió después, no se pisan.
			foreach ( $entry['widths'] as $id => $pair ) {
				$one = self::locate( $after, (string) $id );
				if ( ! $one ) {
					continue; // Era de la propia pieza.
				}
				$keys = array_unique( array_merge( array_keys( (array) $pair[0] ), array_keys( (array) $pair[1] ) ) );
				$set  = (array) ( $one['node']['settings'] ?? array() );
				if ( empty( $entry['pending'] ) && self::hash( array_intersect_key( $set, array_flip( $keys ) ) ) !== self::hash( (array) $pair[1] ) ) {
					return $changed;
				}
				$set                     = array_diff_key( $set, array_flip( $keys ) ) + (array) $pair[0];
				// En el orden en que estaban: la página queda idéntica, no sólo igual.
				$one['node']['settings'] = array_intersect_key( array_merge( array_intersect_key( array_flip( (array) ( $pair[2] ?? array() ) ), $set ), $set ), $set );
				$after                   = self::put_node( $after, (string) $id, $one['node'] );
				$touch[]                 = (string) $id;
			}
		}
		if ( ! is_array( $after ) || ! self::confined( $tree, $after, $touch ) ) {
			return self::error( 'unexpected', 'Deshacer eso habría tocado algo más que esa pieza, así que no lo hice. No cambié nada.', 422 );
		}
		$dirty = self::scrubbed( $after, $touch, $tree );
		if ( '' !== $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		return array( 'after' => $after, 'post' => $post, 'tree' => $tree, 'tree_hash' => self::hash( $tree ), 'kept_secrets' => $secret, 'code_back' => self::brings_code( $tree, $after, $touch ) );
	}

	/**
	 * ¿Vuelve código que corre y que hoy no está, tal cual, en esas piezas? Deshacer también lo pone en la página. Además de lo que
	 * corre en cualquier lado (Content_Parts::comes_back()), lo que corre por ir en ese ajuste: JavaScript suelto o un código corto.
	 */
	private static function brings_code( array $now, array $after, array $ids ) {
		foreach ( array_unique( $ids ) as $id ) {
			$b = self::locate( $after, (string) $id );
			if ( ! $b ) {
				continue;
			}
			$a   = self::locate( $now, (string) $id );
			$own = function ( $hit ) { return $hit ? array_diff_key( $hit['node'], array( 'elements' => 1 ) ) : array(); };
			if ( Digitalisimo_AI_Content_Parts::comes_back( $own( $a ), $own( $b ) ) ) {
				return true;
			}
			$had  = (array) ( $a['node']['settings'] ?? array() );
			$set  = (array) ( $b['node']['settings'] ?? array() );
			$type = (string) ( $b['node']['widgetType'] ?? '' );
			$new  = array_keys( array_filter( $set, function ( $value, $key ) use ( $had ) { return self::hash( $value ) !== self::hash( $had[ $key ] ?? null ); }, ARRAY_FILTER_USE_BOTH ) );
			$one  = $new && '' !== $type ? self::widget( $type ) : null;
			$ctl  = $one && ! self::is_atomic( $one ) ? self::controls_of( $one ) : array();
			foreach ( Digitalisimo_AI_Widget_Schema::sensitive( $new, $set, is_wp_error( $ctl ) ? array() : $ctl, $type, $had ) as $key => $kind ) {
				// Lo que lleva etiquetas ya se comparó arriba, código por código.
				if ( 'code' === $kind && ( ! Digitalisimo_AI_Content_Parts::runs( $set[ $key ] ) || preg_match( Digitalisimo_AI_Widget_Schema::RUNS_BY_KEY, (string) $key ) || array_diff( Digitalisimo_AI_Widget_Schema::shortcodes( $set[ $key ] ), Digitalisimo_AI_Widget_Schema::shortcodes( $had[ $key ] ?? null ) ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$post  = $plan['post'];
		$lock  = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . (int) $post->ID, self::LOCK_TTL ) : false;
		if ( ! $lock ) {
			return self::error( 'busy', 'Hay otro cambio en curso en ese documento. Inténtalo en un momento.', 409 );
		}
		try {
			// Otra vez sobre lo guardado ahora, con el candado puesto.
			self::reread_post( $post->ID );
			$base  = self::design_of( $post->ID );
			$fresh = self::undo_check( $entry );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			$fresh['entry'] = $entry;
			$given          = is_array( self::$input ) && is_string( self::$input['plan_seal'] ?? null ) ? self::$input['plan_seal'] : '';
			$seal           = self::seal( $fresh );
			if ( ( '' !== $given && ! hash_equals( $seal, $given ) ) || ! hash_equals( $seal, self::seal( $plan ) ) ) {
				return self::stale();
			}
			$warn  = array();
			$saved = self::save( (int) $post->ID, $fresh['after'], $fresh['tree'], $base );
			if ( is_wp_error( $saved ) && self::ERR . 'stale' === $saved->get_error_code() ) {
				return $saved;
			}
			$rest  = is_wp_error( $saved ) ? null : self::diff( $fresh['after'], $saved );
			if ( null === $rest || $rest['removed'] ) {
				$why                      = null === $rest ? $saved->get_error_message() : 'Al guardar, el constructor quitó ' . self::count_words( count( $rest['removed'] ), 'pieza', 'piezas' ) . ' que nadie pidió quitar.';
				$why                      = rtrim( str_replace( ' No cambié nada.', '', $why ) );
				list( $state, $returned ) = self::settle( (int) $post->ID, $fresh['tree'], $fresh['after'] );
				if ( 'after' !== $state ) {
					self::$aside = 'before' === $state ? self::$aside : null;
					// La copia sigue guardada: no se deshizo.
					return self::error( 'save_failed', $why . ( 'before' === $state ? ' No se deshizo: la página está como antes de intentarlo.' : ' Se deshizo a medias: revisa la página. La copia sigue guardada para intentarlo otra vez.' ), 'before' === $state && ! $returned ? 409 : 500 );
				}
				$warn[] = 'Se deshizo, pero después falló otra cosa: ' . $why . ' Revisa la página en la vista previa.';
				$saved  = self::tree( (int) $post->ID );
			}
			// La página ENTERA contra la de antes del cambio, no sólo la pieza.
			$was  = (string) ( $entry['tree_was'] ?? '' );
			$same = self::hash( $saved ) === $was;
			$piece = $fresh['kept_secrets'] ? self::locate( $fresh['after'], (string) ( $entry['removed']['id'] ?? ( $entry['element'] ?? '' ) ) ) : null;
			$whole = ! $piece || self::hash( $piece['node'] ) === (string) ( $entry['node_was'] ?? '' );
			$out   = array( 'ok' => true, 'donde' => (string) $entry['where'], 'nota' => $same ? 'La página quedó como estaba antes de ese cambio.' : ( $whole ? 'Esa pieza quedó como estaba antes de ese cambio.' : 'Esa pieza volvió, pero sin ' . ( self::keys_and_texts( (array) ( $entry['hidden'] ?? array() ) )[1] ? 'lo' : 'la clave' ) . ' que dice el aviso: lo demás quedó como estaba antes de ese cambio.' ) );
			if ( self::hash( $saved ) !== self::hash( $fresh['after'] ) ) {
				$warn[] = 'Al guardar, el constructor dejó algo distinto de como estaba: revísalo en la vista previa.';
			} elseif ( ! $same && '' !== $was && (string) ( $entry['tree_now'] ?? '' ) !== $fresh['tree_hash'] ) {
				$out['nota'] .= ' Lo demás de la página ya había cambiado desde entonces y no se tocó.';
			}
			if ( $fresh['kept_secrets'] ) {
				$warn[] = $fresh['kept_secrets'];
			}
			if ( ! empty( $entry['global'] ) && ! is_wp_error( self::global_template( $entry['global'] ) ) ) {
				// Sólo si ya nadie lo usa: cuenta lo publicado de esta misma página, y lo que alguien ya puso y no ha publicado.
				if ( Digitalisimo_AI_Design_Uses::used( self::global_uses( $entry['global'], true ) ) ) {
					$out['nota'] .= ' El widget global se queda: ya lo usa otra página, o ésta lo tiene publicado.';
				} else {
					wp_trash_post( (int) $entry['global'] );
					$out['nota'] .= ' El widget global se fue a la papelera.';
				}
			}
			if ( ! empty( $entry['old_format'] ) ) {
				$out['nota'] .= ' ' . self::OLD_FORMAT;
			}
			if ( $warn ) {
				$out['avisos'] = $warn;
			}
			if ( in_array( (string) $post->post_status, array( 'publish', 'private' ), true ) ) {
				$out['sin_publicar'] = true;
				$out['nota']        .= ' ' . self::PENDING;
			}
			return $out;
		} finally {
			self::clear_aside();
			Digitalisimo_AI_Assistant_Guard::unlock( $lock );
		}
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * La tarjeta sale de la diferencia real del plan (`diff`): qué pieza entra, sale, cambia o se mueve, con cuántas
	 * piezas de dentro y qué ajustes. Lleva la huella del plan (`plan_seal`); lo que pide casilla la lleva en el código
	 * de un solo uso (Digitalisimo_AI_Confirm::bind(), con confirm_plan()).
	 */
	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$post    = $plan['post'];
		$where   = self::where( $post );
		$action  = $plan['action'];
		$diff    = $plan['diff'];
		$inside  = self::inside_words( $plan );
		$wrapped = isset( $plan['place'] ) && '' !== (string) $plan['place']['wrap'] ? ' Va dentro de un contenedor nuevo, como los demás de la página.' : '';
		$ack     = '';
		if ( isset( $plan['says'] ) ) {
			$text = $plan['says'];
			$ack  = (string) ( $plan['says_ack'] ?? '' );
		} elseif ( 'add' === $action ) {
			$text = 'Voy a agregar ' . self::piece_words( $plan['widget'], $plan['name'] ) . ' en ' . $where . ( '' !== $plan['place']['words'] ? ', ' . $plan['place']['words'] : '' ) . '.' . $wrapped;
			$sets = self::settings_words( $plan, $plan['changed'] );
			$text .= '' !== $sets ? ' Con ' . $sets . '.' : '';
			$text .= '' !== $inside ? ' ' . $inside : '';
		} elseif ( 'configure' === $action ) {
			$text = 'Voy a cambiar en ' . self::piece_words( $plan['widget'], $plan['name'] ) . ', en ' . $where . ': ' . self::settings_words( $plan, (array) ( $diff['settings'][ $plan['element'] ] ?? array() ) ) . '.' . ( '' !== $inside ? ' ' . $inside : '' );
			$ack  = $diff['removed'] ? 'Sí, quiero quitar también esas piezas de dentro.' : ( self::items_out( $plan ) ? 'Sí, quiero quitar esos elementos de la lista.' : '' );
		} elseif ( 'move' === $action ) {
			$text = 'Voy a mover ' . self::piece_words( $plan['widget'], $plan['name'] ) . ' en ' . $where . ': ' . $plan['place']['words'] . '.' . $wrapped . ( '' !== $inside ? ' ' . $inside : '' );
		} elseif ( 'duplicate' === $action ) {
			$text = 'Voy a duplicar ' . self::piece_words( $plan['widget'], $plan['name'] ) . ' en ' . $where . ': la copia queda justo después.' . ( '' !== $inside ? ' ' . $inside : '' );
		} else {
			$text = 'Voy a quitar ' . self::piece_words( $plan['widget'], $plan['name'] ) . ' de ' . $where . '.' . ( '' !== $inside ? ' ' . $inside : '' );
			$ack  = count( $diff['removed'] ) > 1 ? 'Sí, quiero quitarla con lo que tiene dentro.' : '';
		}
		$secret = self::lost_secrets( $plan );
		if ( $secret ) {
			$text .= ' Ojo: ' . self::secret_words( $secret, $action );
		}
		if ( $plan['live'] ) {
			$text .= ' Queda guardado sin publicar: tus visitantes lo verán cuando lo publiques.';
		}
		if ( self::is_global( $post ) ) {
			$text .= ' Es un widget global. ' . self::global_words( $post->ID ) . ( Digitalisimo_AI_Design_Uses::used( self::global_uses( $post->ID ) ) ? ': cambiará ahí también cuando lo publiques.' : '.' );
		} elseif ( self::sitewide( $post ) ) {
			$text .= ' Es parte de todo tu sitio: se verá en todas las páginas que lo usan.';
		}
		if ( $plan['warns'] ) {
			$text .= ' Ojo: ' . implode( ' ', $plan['warns'] );
		}
		if ( self::self_editing( $post->ID ) ) {
			$text .= ' Tienes abierto este documento en el editor: recárgalo antes de seguir.';
		}
		$card  = array( 'text' => (string) preg_replace( '/ (de|a) el (widget global|contenedor|encabezado|pie|menú)\b/u', ' $1l $2', $text ), 'undo' => true, 'details' => 'add' === $action || 'configure' === $action ? self::detail_rows( $plan, 'add' === $action ? $plan['changed'] : (array) ( $diff['settings'][ $plan['element'] ] ?? array() ) ) : array() );
		if ( in_array( $action, array( 'remove', 'duplicate' ), true ) && ! empty( $plan['node']['elements'] ) ) {
			$card['details'] = self::inside_list( $plan['node'], 'remove' === $action ? 'Se va' : 'Se copia' )[0];
		}
		$card['details'] = isset( $plan['rows'] ) ? $plan['rows'] : ( isset( $plan['says'] ) ? array() : $card['details'] );
		$card['undo']    = ! isset( $plan['copy_of'] ) || '' !== $plan['copy_of'];
		if ( ! empty( $plan['says_code'] ) ) {
			$card['final'] = 'Esa versión regresa código que se ejecuta en tu sitio y en el navegador de tus visitantes. Confírmalo sólo si sabes de dónde viene.';
		}
		$kinds = array_values( array_unique( array_values( (array) $plan['sensitive'] ) ) );
		if ( $kinds ) {
			$says          = array(
				'code' => 'lleva código que se ejecuta en tu sitio y en el navegador de tus visitantes',
				'data' => 'cambia a dónde se mandan datos de tu sitio o de tus clientes (correos, avisos a otros servicios o a dónde se lleva a la persona)',
				'key'  => 'guarda una clave de un servicio de fuera',
				'tag'  => 'muestra datos que el sitio calcula solo cada vez que alguien abre la página',
				'lost' => 'quita a dónde llegan esos datos: los mensajes que manden tus visitantes dejarían de llegar ahí',
			);
			$card['final'] = 'Esto ' . self::join( array_values( array_intersect_key( $says, array_flip( $kinds ) ) ) ) . '. Confírmalo sólo si lo pediste tú y sabes de dónde viene.';
			$ack           = 'Sí, lo pedí yo y quiero que quede así.';
		}
		if ( '' === $ack && self::keys_and_texts( $secret )[1] ) {
			// Lo que no se puede deshacer del todo se pregunta antes: la casilla o, por el MCP, el segundo paso.
			$card['final'] = 'Si después lo deshaces, ' . self::join( self::keys_and_texts( $secret )[1] ) . ' no regresa. Cópialo antes si lo vas a necesitar.';
			$ack           = 'Sí, sé que ese texto no se puede recuperar.';
		}
		if ( '' !== $ack ) {
			$card['ack']       = true;
			$card['ack_label'] = $ack;
		} else {
			$card['server_input'] = array( 'plan_seal' => self::seal( $plan ) );
		}
		return $card;
	}

	/**
	 * Lo de dentro de la pieza, contado de la diferencia real: cuántas piezas entran, se van, se mueven o se copian con
	 * ella, o que las que tiene quedan igual. '' si no tiene nada dentro.
	 */
	private static function inside_words( array $plan ) {
		if ( 'section' === $plan['widget'] && 'add' === $plan['action'] ) {
			return 'Trae ' . self::count_words( count( (array) $plan['node']['elements'] ), 'columna vacía', 'columnas vacías' ) . '.';
		}
		$diff   = $plan['diff'];
		$action = $plan['action'];
		$had    = isset( $plan['node'] ) ? count( self::ids_of( $plan['node'] ) ) - 1 : 0;
		$pieces = function ( $n ) {
			return self::count_words( $n, 'pieza', 'piezas' );
		};
		if ( 'add' === $action ) {
			return $had > 0 ? 'Trae dentro ' . self::count_words( $had, 'contenedor vacío', 'contenedores vacíos' ) . ' para su contenido.' : '';
		}
		if ( 'remove' === $action ) {
			$n = count( $diff['removed'] ) - 1;
			$heavy = $n > 0 ? self::inside_list( $plan['node'], '' )[1] : '';
			return $n > 0 ? 'Se va con ' . ( 1 === $n ? 'la pieza' : 'las ' . self::count_words( $n ) . ' piezas' ) . ' que tiene dentro (cuáles, en «Ver detalles»).' . ( '' !== $heavy ? ' ' . $heavy : '' ) : '';
		}
		if ( 'duplicate' === $action ) {
			$n = count( $diff['added'] ) - 1;
			return $n > 0 ? 'La copia lleva también ' . ( 1 === $n ? 'la pieza' : 'las ' . self::count_words( $n ) . ' piezas' ) . ' que tiene dentro.' : '';
		}
		if ( 'move' === $action ) {
			return $had > 0 ? 'Se mueve con ' . ( 1 === $had ? 'la pieza' : 'las ' . self::count_words( $had ) . ' piezas' ) . ' que tiene dentro, sin cambiarlas.' : '';
		}
		// configure
		if ( 0 === $had && ! $diff['added'] ) {
			return '';
		}
		$parts = array();
		if ( $diff['removed'] ) {
			$parts[] = 'Se ' . ( 1 === count( $diff['removed'] ) ? 'va' : 'van' ) . ' también ' . $pieces( count( $diff['removed'] ) ) . ' de dentro: el contenido de lo que sale de su lista.';
		}
		if ( $diff['added'] ) {
			$parts[] = 'Se ' . ( 1 === count( $diff['added'] ) ? 'agrega' : 'agregan' ) . ' dentro ' . self::count_words( count( $diff['added'] ), 'contenedor vacío', 'contenedores vacíos' ) . ' para lo nuevo de su lista.';
		}
		$kept = $had - count( $diff['removed'] );
		if ( $kept > 0 ) {
			$parts[] = ( $parts ? ( 1 === $kept ? 'La otra pieza' : 'Las otras ' . self::count_words( $kept ) . ' piezas' ) : ( 1 === $kept ? 'La pieza' : 'Las ' . self::count_words( $kept ) . ' piezas' ) ) . ' que tiene dentro no ' . ( 1 === $kept ? 'cambia' : 'cambian' ) . '.';
		}
		return implode( ' ', $parts );
	}

	/** Que deshacer no regresaría esa clave, dicho antes de hacer el cambio. */
	private static function secret_words( array $names, $action ) {
		list( $keys, $texts ) = self::keys_and_texts( $names );
		$out = array();
		if ( $keys ) {
			$out[] = 'remove' === $action ? 'lleva puesta la clave de un servicio (' . self::join( $keys ) . '). Esa clave no se copia: si después lo deshaces, la pieza vuelve sin ella y hay que escribirla otra vez.' : 'la clave de hoy en ' . self::join( $keys ) . ' no se copia: si después lo deshaces, no regresa.';
		}
		if ( $texts ) {
			$out[] = ( $keys ? 'Tampoco se copia ' : 'no se copia ' ) . self::join( $texts ) . ' que hay hoy, porque lleva la dirección secreta de un webhook y no se pudo separar: si después lo deshaces, ' . ( 'remove' === $action ? 'la pieza vuelve sin él y hay que escribirlo otra vez.' : 'no regresa.' );
		}
		return implode( ' ', $out );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$piece = self::piece_words( $entry['widget'] ?? '', (string) ( $entry['name'] ?? '' ) );
		$says  = array(
			'add'       => 'Voy a quitar ' . $piece . ', que agregué ' . self::al( (string) $entry['where'] ) . '.',
			'duplicate' => 'Voy a quitar la copia de ' . $piece . ' que hice en ' . (string) $entry['where'] . '.',
			'remove'    => 'Voy a devolver ' . $piece . ' a su lugar en ' . (string) $entry['where'] . ', con lo que tenía.',
			'move'      => 'Voy a regresar ' . $piece . ' a donde estaba en ' . (string) $entry['where'] . '.',
			'restore'   => 'Voy a dejar ' . (string) $entry['where'] . ' con el diseño que tenía antes de regresar a una versión anterior.',
			'configure' => 'Voy a dejar ' . $piece . ' ' . self::del( (string) $entry['where'] ) . ' como estaba antes de mi cambio.',
		);
		return array( 'text' => ( $says[ (string) ( $entry['action'] ?? '' ) ] ?? 'Voy a dejar ' . (string) $entry['where'] . ' como estaba antes de ese cambio.' ) . ( ! empty( $entry['global'] ) ? self::global_after_undo( (int) $entry['global'], (int) ( $entry['post'] ?? 0 ) ) : '' ) . ( '' !== (string) ( $plan['kept_secrets'] ?? '' ) ? ' Ojo: ' . $plan['kept_secrets'] : '' ), 'undo' => false ) + ( ! empty( $plan['code_back'] ) ? array( 'final' => 'Al deshacerlo vuelve código que se ejecuta en tu sitio y en el navegador de tus visitantes. Confírmalo sólo si sabes de dónde viene.', 'ack' => true, 'ack_label' => 'Sí, quiero que ese código vuelva.' ) : array( 'server_input' => array( 'plan_seal' => self::seal( $plan ) ) ) );
	}

	/** «Título: «Hola», Columnas: «3»»: cada ajuste que cambia, con su nombre del panel. */
	private static function settings_words( array $plan, array $keys ) {
		$parts = array();
		foreach ( self::shown_keys( $plan, $keys ) as $key ) {
			$parts[] = self::clip( self::label_of( $plan, $key ), 40 ) . ': ' . self::change_words( $plan, $key );
		}
		// Todos con su nombre; sólo un cambio enorme se cuenta (y entonces lo dice entero «Ver detalles»).
		$shown = array_slice( $parts, 0, 12 );
		if ( count( $parts ) > 12 ) {
			$shown[] = self::count_words( count( $parts ) - 12, 'ajuste más', 'ajustes más' ) . ' (todos en «Ver detalles»)';
		}
		return self::join( $shown, ' y ' );
	}

	/** «Ver detalles»: una fila por ajuste, y una por elemento en las listas. @return array[] [ qué, valor ] */
	private static function detail_rows( array $plan, array $keys ) {
		$rows = array();
		foreach ( self::shown_keys( $plan, $keys ) as $key ) {
			$label = self::clip( self::label_of( $plan, $key ), 60 );
			$new   = $plan['settings'][ $key ] ?? null;
			$list  = self::list_diff( $plan, $key );
			if ( null === $list ) {
				$rows[] = array( $label, self::change_words( $plan, $key, true ) );
				$old    = $plan['before'][ $key ] ?? null;
				if ( null !== $old && '__' !== substr( $key, 0, 2 ) ) {
					$rows[] = array( $label . ' (hoy)', self::value_words( self::told( $key, $old, $plan['controls'][ $key ] ?? null ), Digitalisimo_AI_Widget_Schema::is_secret( $key, $plan['controls'][ $key ] ?? null ), 300 ) );
				}
				continue;
			}
			foreach ( $list['removed'] as $name ) {
				$rows[] = array( $label . ': se quita', $name );
			}
			foreach ( $list['added'] as $name => $words ) {
				$rows[] = array( $label . ': se agrega', $words );
			}
			foreach ( $list['changed'] as $words ) {
				$rows[] = array( $label . ': cambia', $words );
			}
			if ( $list['order'] ) {
				$rows[] = array( $label, 'cambia el orden: ' . implode( ', ', $list['names'] ) );
			}
		}
		return array_slice( $rows, 0, 150 );
	}

	/** Las claves que se nombran: sin lo que sólo se soltó de la tipografía del sitio (lo dice el aviso). */
	private static function shown_keys( array $plan, array $keys ) {
		$keys = array_diff( $keys, (array) ( $plan['fonts'] ?? array() ) );
		if ( $plan['fonts'] ?? array() ) {
			$had  = (array) ( $plan['node']['settings']['__globals__'] ?? array() );
			$has  = (array) ( $plan['settings']['__globals__'] ?? array() );
			$keys = array_diff_key( $had, $has ) && ! array_diff( array_diff( array_keys( $had ), array_keys( $has ) ), $plan['fonts'] ) && ! array_diff_assoc( $has, $had ) ? array_diff( $keys, array( '__globals__' ) ) : $keys;
		}
		return array_values( array_map( 'strval', $keys ) );
	}

	private static function label_of( array $plan, $key ) {
		if ( '__globals__' === $key || '__dynamic__' === $key ) {
			return '__globals__' === $key ? 'colores o tipografías del sitio' : 'datos automáticos del sitio';
		}
		$label = (string) ( $plan['labels'][ $key ] ?? '' );
		return '' !== $label ? $label : str_replace( '_', ' ', $key );
	}

	/** Qué le pasa a un ajuste, en llano: el valor nuevo o, en una lista, qué elementos entran, salen y cambian. */
	private static function change_words( array $plan, $key, $long = false ) {
		if ( '__globals__' === $key || '__dynamic__' === $key ) {
			$had = (array) ( $plan['before'][ $key ] ?? array() );
			$has = (array) ( $plan['settings'][ $key ] ?? array() );
			$out = array();
			foreach ( array_unique( array_merge( array_keys( $had ), array_keys( $has ) ) ) as $name ) {
				if ( ( $had[ $name ] ?? null ) === ( $has[ $name ] ?? null ) ) {
					continue;
				}
				$label = '«' . self::clip( '' !== (string) ( $plan['names'][ $name ] ?? '' ) ? $plan['names'][ $name ] : str_replace( '_', ' ', (string) $name ), 40 ) . '»';
				$out[] = isset( $has[ $name ] ) ? $label . ' toma ' . ( '__dynamic__' === $key ? self::tag_words( $has[ $name ], $long ) : 'el del sitio (' . self::clip( (string) preg_replace( '/^.*id=/', '', (string) $has[ $name ] ), 40 ) . ')' ) : $label . ' ya no lo toma del sitio';
			}
			return $out ? self::join( $out ) : 'sin cambios';
		}
		if ( ! array_key_exists( $key, (array) $plan['settings'] ) ) {
			return 'lost' === ( $plan['sensitive'][ $key ] ?? '' ) ? 'se quita ' . self::value_words( self::told( $key, $plan['before'][ $key ] ?? '' ), false, $long ? 300 : 60 ) : 'como viene de fábrica';
		}
		$list = self::list_diff( $plan, $key );
		if ( null === $list ) {
			$new = self::new_words( $key, $plan['settings'][ $key ], $plan['controls'][ $key ] ?? null, $long ? 1200 : 60 );
			$had = is_string( $plan['before'][ $key ] ?? null ) ? strlen( $plan['before'][ $key ] ) : 0;
			$has = is_string( $plan['settings'][ $key ] ) ? strlen( $plan['settings'][ $key ] ) : $had;
			if ( $had > 600 && $has < $had ) {
				$new .= ' (el texto de hoy era de ' . number_format( $had, 0, '.', ' ' ) . ' letras y queda de ' . number_format( $has, 0, '.', ' ' ) . ')';
			}
			return 'lost' === ( $plan['sensitive'][ $key ] ?? '' ) ? 'se quita ' . self::value_words( self::told( $key, self::gone_from( $plan['before'][ $key ] ?? '', $plan['settings'][ $key ] ) ), false, 120 ) . ( '' === $plan['settings'][ $key ] || array() === $plan['settings'][ $key ] ? ' y queda vacío' : ' y queda ' . $new ) : $new;
		}
		if ( ! ( $plan['before'][ $key ] ?? array() ) ) {
			return self::count_words( count( $list['names'] ), 'elemento', 'elementos' ) . self::some( $list['names'], 4 );
		}
		$out = array();
		if ( $list['removed'] ) {
			$out[] = 'se ' . ( 1 === count( $list['removed'] ) ? 'quita' : 'quitan' ) . ' ' . self::count_words( count( $list['removed'] ), 'elemento', 'elementos' ) . self::some( $list['removed'], 4 );
		}
		if ( $list['added'] ) {
			$out[] = 'se ' . ( 1 === count( $list['added'] ) ? 'agrega' : 'agregan' ) . ' ' . self::count_words( count( $list['added'] ), 'elemento', 'elementos' ) . self::some( array_values( $list['added'] ), 4 );
		}
		if ( $list['changed'] ) {
			$out[] = ( 1 === count( $list['changed'] ) ? 'cambia ' : 'cambian ' ) . self::count_words( count( $list['changed'] ), 'elemento', 'elementos' ) . self::some( $list['changed'], 3 );
		}
		if ( $list['order'] ) {
			$out[] = 'cambia el orden';
		}
		$out[] = ( 1 === count( $list['names'] ) ? 'queda ' : 'quedan ' ) . self::count_words( count( $list['names'] ) );
		return implode( '; ', $out );
	}

	private static function some( array $names, $max ) {
		$names = array_values( array_filter( $names, 'strlen' ) );
		$more  = count( $names ) - $max;
		return $names ? ' (' . implode( ', ', array_map( function ( $n ) { return self::clip( $n, 110 ); }, array_slice( $names, 0, $max ) ) ) . ( $more > 0 ? ' y ' . self::count_words( $more, 'más', 'más' ) . ', en «Ver detalles»' : '' ) . ')' : '';
	}

	/** Un valor de hoy en la tarjeta: sin claves; los correos, enteros para la persona y tapados en lo que vuelve al modelo. */
	private static function told( $key, $value, $control = null ) {
		if ( is_string( $value ) && ! Digitalisimo_AI_Widget_Schema::live_secret( $key, $value, $control ) ) {
			$value = Digitalisimo_AI_Widget_Schema::covered( $key, $value, $control );
		}
		if ( is_string( $value ) && ! Digitalisimo_AI_Widget_Schema::live_secret( $key, $value, $control ) && class_exists( 'Digitalisimo_AI_Users' ) && method_exists( 'Digitalisimo_AI_Users', 'shown_text' ) ) {
			return Digitalisimo_AI_Users::shown_text( $value );
		}
		return Digitalisimo_AI_Widget_Schema::seen( $key, $value, $control );
	}

	/** Un valor nuevo en la tarjeta: de un webhook, a qué servidor van los datos; lo demás de su dirección es una clave. */
	private static function new_words( $key, $value, $control = null, $max = 60 ) {
		$host = Digitalisimo_AI_Widget_Schema::webhook_host( $key, $value, $control );
		return '' !== $host ? '«' . self::clip( $host, 120 ) . '/…» (el resto de la dirección lleva su clave: no se muestra)' : self::value_words( Digitalisimo_AI_Widget_Schema::covered( $key, $value, $control ), Digitalisimo_AI_Widget_Schema::is_secret( $key, $control ), $max );
	}

	/** Lo que un dato pierde: los correos o las acciones que ya no están. */
	private static function gone_from( $old, $new ) {
		return is_array( $old ) ? array_values( array_diff( array_filter( $old, 'is_scalar' ), array_filter( (array) $new, 'is_scalar' ) ) ) : $old;
	}

	/** ¿Se quitan elementos de alguna lista? */
	private static function items_out( array $plan ) {
		foreach ( (array) ( $plan['changed'] ?? array() ) as $key ) {
			$list = self::list_diff( $plan, (string) $key );
			if ( $list && $list['removed'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Una lista contra la de antes, elemento por elemento: quién entra, quién sale y qué cambia en los que siguen. null si
	 * ese ajuste no es una lista de elementos.
	 *
	 * @return array{removed:string[],added:array,changed:string[],order:bool,names:string[]}|null
	 */
	private static function list_diff( array $plan, $key ) {
		$type = (string) ( $plan['controls'][ $key ]['type'] ?? '' );
		$new  = $plan['settings'][ $key ] ?? null;
		$old  = $plan['before'][ $key ] ?? array();
		if ( ! in_array( $type, array( 'repeater', 'gallery' ), true ) || ( null !== $new && ! is_array( $new ) ) ) {
			return null;
		}
		$id   = function ( $item, $i ) use ( $type ) {
			return 'gallery' === $type ? (string) ( ! empty( $item['id'] ) ? $item['id'] : ( $item['url'] ?? $i ) ) : (string) ( $item['_id'] ?? '#' . $i );
		};
		$fields = 'repeater' === $type ? Digitalisimo_AI_Widget_Schema::fields( $plan['controls'][ $key ] ) : array();
		$name   = function ( $item, $i ) use ( $fields ) {
			$text = is_array( $item ) ? Digitalisimo_AI_Widget_Schema::item_name( $item ) : '';
			$text = '' === $text && is_array( $item ) && ! empty( $item['url'] ) ? basename( (string) $item['url'] ) : $text;
			// Sin nombre propio (una condición de visibilidad): lo que se eligió en ella.
			foreach ( '' === $text && is_array( $item ) ? $fields : array() as $f => $field ) {
				$value = $item[ $f ] ?? null;
				$words = is_scalar( $value ) && 'select' === (string) ( $field['type'] ?? '' ) ? trim( wp_strip_all_tags( (string) ( Digitalisimo_AI_Widget_Schema::options( $field )[ (string) $value ] ?? '' ) ) ) : '';
				if ( '' !== $words ) {
					$text = $words;
					break;
				}
			}
			return '' !== $text ? '«' . self::clip( $text, 50 ) . '»' : 'el número ' . ( $i + 1 );
		};
		// Una foto puede estar dos veces en la misma galería: cada una cuenta.
		$nth = function ( array $list, $key ) { $n = 1; while ( isset( $list[ $key . ( $n > 1 ? ' ×' . $n : '' ) ] ) ) { ++$n; } return $key . ( $n > 1 ? ' ×' . $n : '' ); };
		$a   = array();
		$b   = array();
		foreach ( array_values( array_filter( (array) $old, 'is_array' ) ) as $i => $item ) {
			$a[ $nth( $a, $id( $item, $i ) ) ] = array( $item, $name( $item, $i ) );
		}
		foreach ( array_values( array_filter( (array) $new, 'is_array' ) ) as $i => $item ) {
			$b[ $nth( $b, $id( $item, $i ) ) ] = array( $item, $name( $item, $i ) );
		}
		$out    = array( 'removed' => array_values( array_column( array_diff_key( $a, $b ), 1 ) ), 'added' => array(), 'changed' => array(), 'order' => false, 'names' => array_values( array_column( $b, 1 ) ) );
		foreach ( array_diff_key( $b, $a ) as $k => $row ) {
			$extra = array();
			foreach ( 'repeater' === $type ? $row[0] : array() as $f => $v ) {
				if ( is_array( $v ) && ! empty( $v['url'] ) && is_string( $v['url'] ) ) {
					$extra[] = self::field_label( $fields, $f ) . ': ' . self::value_words( $v );
				}
			}
			$out['added'][ $k ] = $row[1] . ( $extra ? ' (' . implode( '; ', $extra ) . ')' : '' );
		}
		foreach ( array_intersect_key( $b, $a ) as $k => $row ) {
			$was  = $a[ $k ][0];
			$diff = array();
			foreach ( array_unique( array_merge( array_keys( $was ), array_keys( $row[0] ) ) ) as $f ) {
				if ( '_id' === $f || self::hash( $was[ $f ] ?? null ) === self::hash( $row[0][ $f ] ?? null ) ) {
					continue;
				}
				$f      = (string) $f;
				$diff[] = '__dynamic__' === $f ? 'dato automático: ' . implode( ', ', array_map( function ( $t ) { return self::tag_words( $t ); }, (array) ( $row[0][ $f ] ?? array() ) ) ) : self::field_label( $fields, $f ) . ': ' . self::new_words( $f, $row[0][ $f ] ?? '', $fields[ $f ] ?? null );
			}
			if ( $diff ) {
				$out['changed'][] = $a[ $k ][1] . ' (' . implode( '; ', $diff ) . ')';
			}
		}
		$out['order'] = array_values( array_intersect( array_keys( $a ), array_keys( $b ) ) ) !== array_values( array_intersect( array_keys( $b ), array_keys( $a ) ) );
		return $out;
	}

	private static function field_label( array $fields, $key ) {
		$label = trim( wp_strip_all_tags( (string) ( $fields[ $key ]['label'] ?? '' ) ) );
		return self::clip( '' !== $label ? $label : str_replace( '_', ' ', (string) $key ), 40 );
	}

	/** Una etiqueta dinámica por su nombre: «Título de la entrada», con lo que lleva puesto. */
	private static function tag_words( $text, $long = false ) {
		$parts = Digitalisimo_AI_Widget_Schema::tag_parts( $text );
		if ( ! $parts ) {
			return 'un dato automático';
		}
		$plugin = self::plugin();
		$config = $plugin && isset( $plugin->dynamic_tags ) && is_object( $plugin->dynamic_tags ) && method_exists( $plugin->dynamic_tags, 'get_tags_config' ) ? (array) ( $plugin->dynamic_tags->get_tags_config()[ $parts['name'] ] ?? array() ) : array();
		$title  = trim( wp_strip_all_tags( (string) ( $config['title'] ?? '' ) ) );
		$set    = array();
		foreach ( $parts['settings'] as $k => $v ) {
			if ( is_scalar( $v ) && '' !== (string) $v ) {
				$set[] = Digitalisimo_AI_Widget_Schema::live_secret( $k, $v ) ? 'una clave (no se muestra)' : '«' . self::clip( (string) $v, $long ? 300 : 60 ) . '»';
			}
		}
		return 'el dato automático «' . self::clip( '' !== $title ? $title : $parts['name'], 40 ) . '»' . ( $set ? ' con ' . implode( ', ', array_slice( $set, 0, $long ? 20 : 2 ) ) : '' );
	}

	private static function value_words( $value, $secret = false, $max = 60 ) {
		if ( $secret && ! ( is_scalar( $value ) && strlen( (string) $value ) < 8 ) ) {
			return 'una clave (no se muestra)';
		}
		if ( '' === $value || null === $value || array() === $value ) {
			return 'apagado o vacío';
		}
		if ( 'yes' === $value ) {
			return 'sí';
		}
		if ( Digitalisimo_AI_Assistant_Tools::webhook_words( '', '…' ) === $value ) {
			return 'un texto que lleva la dirección secreta de un webhook (no se muestra)';
		}
		if ( is_scalar( $value ) ) {
			return '«' . self::clip( trim( $max > 60 ? (string) $value : wp_strip_all_tags( (string) $value ) ), $max ) . '»';
		}
		if ( is_array( $value ) ) {
			if ( isset( $value['url'] ) && is_string( $value['url'] ) ) {
				$with = array();
				if ( ! empty( $value['is_external'] ) ) {
					$with[] = 'se abre en otra pestaña';
				}
				if ( ! empty( $value['nofollow'] ) ) {
					$with[] = 'nofollow';
				}
				if ( ! empty( $value['custom_attributes'] ) && is_string( $value['custom_attributes'] ) ) {
					$with[] = 'atributos «' . self::clip( $value['custom_attributes'], max( 60, $max ) ) . '»';
				}
				return ( '' === $value['url'] ? 'ninguna' : self::clip( $value['url'], max( 70, $max ) ) ) . ( $with ? ' (' . implode( ', ', $with ) . ')' : '' );
			}
			if ( isset( $value['size'] ) && is_scalar( $value['size'] ) ) {
				return $value['size'] . ( is_string( $value['unit'] ?? null ) ? $value['unit'] : '' );
			}
			if ( isset( $value['value'], $value['library'] ) ) {
				return 'un ícono' . ( is_string( $value['value'] ) && '' !== $value['value'] ? ' (' . self::clip( $value['value'], 40 ) . ')' : '' );
			}
			$flat = array();
			$list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			foreach ( $value as $k => $v ) {
				if ( ! is_scalar( $v ) ) {
					return self::count_words( count( $value ), 'elemento', 'elementos' );
				}
				if ( '' !== $v && false !== $v ) {
					$flat[] = ( $list ? '' : str_replace( '_', ' ', (string) $k ) . ' ' ) . self::clip( true === $v ? 'sí' : (string) $v, 60 );
				}
			}
			return self::clip( implode( ', ', $flat ), max( 120, $max ) );
		}
		return 'otro valor';
	}

	/* ------------------------------------------------------------------ */
	/* Dónde y quién.                                                       */
	/* ------------------------------------------------------------------ */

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

	/** ¿Se ve en todo el sitio? (cabecera, pie, ventana emergente, plantillas con condiciones, botones flotantes) */
	private static function sitewide( $post ) {
		$type = (string) ( $post->post_type ?? '' );
		if ( 'e-floating-buttons' === $type ) {
			return true;
		}
		if ( 'elementor_library' !== $type ) {
			return false;
		}
		$conditions = get_post_meta( $post->ID, '_elementor_conditions', true );
		$sitewide   = class_exists( 'Digitalisimo_AI_Classic_Content' ) ? Digitalisimo_AI_Classic_Content::SITEWIDE : array( 'header', 'footer', 'popup' );
		return in_array( (string) get_post_meta( $post->ID, '_elementor_template_type', true ), $sitewide, true ) || ( is_array( $conditions ) && $conditions );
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

	private static function self_editing( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		return $live && $user === (int) get_current_user_id();
	}

	/** La plantilla de un widget global es UNA pieza: con dos, con otra delante o sin ninguna, desaparece de todas las páginas que lo usan. */
	private static function one_piece( $post ) {
		return self::is_global( $post ) ? self::error( 'global', 'Eso es un widget global: es una sola pieza, y aquí sólo se cambian sus ajustes (configure). ' . self::global_words( $post->ID ) . '. Para poner algo más a su lado, agrégalo en cada página; para dejar de usarlo en una, quita su copia ahí. No cambié nada.', 409 ) : null;
	}

	/** Lo que `site-templates` usa de aquí para copiar una plantilla en una página: el mismo árbol, lugar y guardado. */
	const SHARED = array( 'document', 'locked_by', 'tree', 'locate', 'place', 'insert', 'detach', 'confined', 'ids_of', 'hash', 'save', 'settle', 'scrubbed', 'unregistered', 'widget', 'is_atomic', 'controls_of', 'name_of', 'value_words', 'one_piece' );

	public static function shared( $what, ...$args ) {
		return in_array( $what, self::SHARED, true ) ? call_user_func_array( array( __CLASS__, $what ), $args ) : null;
	}
}
