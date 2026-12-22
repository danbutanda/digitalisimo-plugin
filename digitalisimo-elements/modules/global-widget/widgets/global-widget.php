<?php
namespace ElementorPro\Modules\GlobalWidget\Widgets;

use Elementor\Core\Base\Document;
use Elementor\Widget_Base;
use ElementorPro\Base\Base_Widget;
use ElementorPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Global_Widget extends Base_Widget {
	/** DIGITALÍSIMO: los dos tipos de instancia global (el de PRO y el propio, `Digitalisimo_Global`). */
	const GLOBAL_TYPES = [ 'global', 'digitalisimo-global' ];

	/**
	 * @var Widget_Base
	 */
	private $original_element_instance;

	/**
	 * @var array
	 */
	private $template_data;

	/**
	 * @var array
	 */
	private $data;

	/**
	 * @var Widget_Base
	 */
	private $original_widget_type;

	/**
	 * DIGITALÍSIMO: la plantilla se leyó y su widget está registrado (`try_load_from_template()` terminó bien).
	 *
	 * @var bool
	 */
	private $template_loaded = false;

	/**
	 * DIGITALÍSIMO: por qué no cargó la plantilla, para que el editor lo diga bien (`get_raw_data( true )`):
	 * `missing` (no existe o no guarda un widget), `trash` (está en la papelera), `unavailable` (existe, pero su widget no
	 * está activo: plugin o widget apagado), `forbidden` (privada o en borrador y la persona no puede leerla),
	 * `unpublished` (no publicada y no se pudo leer aunque la persona puede) o `broken` (existe pero está vacía o dañada).
	 *
	 * @var string
	 */
	private $template_state = '';

	/**
	 * DIGITALÍSIMO: la plantilla existe pero no se ve en el sitio: `unpublished` (borrador, pendiente, programada o
	 * privada) o `password` (publicada con contraseña). En el editor se edita igual (si la persona puede) y el panel lo
	 * dice; en el sitio no se pinta.
	 *
	 * @var string
	 */
	private $template_hidden = '';

	public function __construct( $data = [], $args = null ) {
		if ( $data && ! empty( $data['templateID'] ) ) {
			if ( $this->try_load_from_template( $data ) ) {
				// DIGITALÍSIMO: la plantilla es la fuente, también del estilo. Como en PRO (que pasa `$data` por
				// referencia), la instancia toma los ajustes de la plantilla: así el CSS de la página, las clases del
				// contenedor y lo que pinta salen de ella, y editar el global desde una página cambia también el aspecto
				// de las que no se abrieron (antes sólo cambiaba el contenido). Sólo aquí: el tipo se queda como llegó,
				// porque el guardado de instancias que ya son globales (kits, MCP) depende de que siga siendo global.
				// Mientras se guarda (borrador del editor, publicación, MCP), se queda lo que llegó: es lo que tenía el
				// editor, y la plantilla todavía no recibe el cambio (`update_templates` va después de `save_builder`).
				if ( empty( $data['draft'] ) && ! $this->is_draft_or_autosave_process() && ! self::is_saving_document() ) {
					$data['settings'] = $this->get_template_settings();
				}
			} else {
				$this->resolve_original_widget_type_from_data( $data );
			}
		} elseif ( $data ) {
			$this->resolve_original_widget_type_from_data( $data );
		}

		parent::__construct( $data, $args );
	}

	/** DIGITALÍSIMO: ¿se está guardando el documento en curso (`Document::save()`, desde el editor o desde el MCP)? */
	public static function is_saving_document(): bool {
		$elementor = Plugin::elementor();
		$documents = is_object( $elementor ) && isset( $elementor->documents ) ? $elementor->documents : null;
		$current   = is_object( $documents ) && method_exists( $documents, 'get_current' ) ? $documents->get_current() : null;

		return is_object( $current ) && method_exists( $current, 'is_saving' ) && $current->is_saving();
	}

	/** DIGITALÍSIMO: por qué no cargó la plantilla (`''` si cargó o si la instancia no tiene plantilla). */
	public function get_template_state(): string {
		return $this->template_state;
	}

	/**
	 * DIGITALÍSIMO: estado de la entrada de la plantilla: `trash`, `forbidden` (privada, en borrador o con contraseña y
	 * la persona no puede leerla: quien edita una página no lee una plantilla ajena poniendo su `templateID`) o `''`.
	 * Sin entrada se decide por lo que devuelva la biblioteca.
	 */
	private static function template_post_state( $template_id ): string {
		$post = function_exists( 'get_post' ) ? get_post( $template_id ) : null;
		if ( ! is_object( $post ) ) {
			return '';
		}
		$status = $post->post_status ?? '';
		if ( 'trash' === $status ) {
			return 'trash';
		}
		$public = 'publish' === $status && '' === (string) ( $post->post_password ?? '' );
		if ( $public ) {
			return '';
		}
		// Fuera del editor y del guardado, una plantilla que no es pública no se lee para nadie: lo pintado (y la caché
		// de elementos, que comparten todos) nunca lleva lo que sólo alguien con permisos puede ver.
		if ( ! self::is_editor_or_saving() ) {
			return 'forbidden';
		}
		if ( ! self::can_read_hidden_template( (int) $template_id, $post ) ) {
			return 'forbidden';
		}

		return '';
	}

	/** DIGITALÍSIMO: por qué una plantilla que existe no se ve en el sitio (`unpublished`, `password` o `''`). */
	private static function hidden_reason( $post ): string {
		if ( ! is_object( $post ) || 'trash' === ( $post->post_status ?? '' ) ) {
			return '';
		}
		if ( 'publish' !== ( $post->post_status ?? '' ) ) {
			return 'unpublished';
		}

		return '' !== (string) ( $post->post_password ?? '' ) ? 'password' : '';
	}

	/**
	 * DIGITALÍSIMO: ¿puede la persona editar la plantilla? En post.php el núcleo pone `edit_post` en falso para los
	 * documentos «no editables» (la plantilla de widget lo es: se edita desde la página), así que se mira también lo
	 * que `edit_post` pide de verdad (sus capacidades primitivas, que ese filtro no toca).
	 */
	public static function can_edit_template( int $template_id ): bool {
		if ( $template_id <= 0 || ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		if ( current_user_can( 'edit_post', $template_id ) ) {
			return true;
		}
		if ( ! function_exists( 'map_meta_cap' ) || ! function_exists( 'get_current_user_id' ) ) {
			return false;
		}
		$caps = map_meta_cap( 'edit_post', get_current_user_id(), $template_id );
		if ( ! is_array( $caps ) || ! $caps ) {
			return false;
		}
		foreach ( $caps as $cap ) {
			if ( 'do_not_allow' === $cap || ! current_user_can( $cap ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * DIGITALÍSIMO: ¿puede la persona leer una plantilla que no es pública? Quien puede editarla, o quien puede leerla
	 * (`read_post`: una privada con `read_private_posts`) si no tiene contraseña.
	 */
	public static function can_read_hidden_template( int $template_id, $post = null ): bool {
		if ( self::can_edit_template( $template_id ) ) {
			return true;
		}
		$post = is_object( $post ) ? $post : ( function_exists( 'get_post' ) ? get_post( $template_id ) : null );

		return is_object( $post ) && '' === (string) ( $post->post_password ?? '' ) && function_exists( 'current_user_can' ) && current_user_can( 'read_post', $template_id );
	}

	/**
	 * DIGITALÍSIMO: ¿es la entrada una plantilla de widget (`elementor_library` de tipo `widget`)? En un sitio migrado el
	 * `templateID` puede apuntar a otra entrada (choque de IDs): para la instancia, eso es que su plantilla ya no existe.
	 */
	public static function is_widget_template_post( $post ): bool {
		return is_object( $post ) && 'elementor_library' === ( $post->post_type ?? '' ) && function_exists( 'get_post_meta' )
			&& 'widget' === get_post_meta( (int) $post->ID, '_elementor_template_type', true );
	}

	/**
	 * DIGITALÍSIMO: «Publicar plantilla» en el panel: sólo si es una plantilla de widget que no está publicada (sin
	 * contraseña) y la persona puede editarla y publicarla (`publish_post` sola es `publish_posts`, sin mirar de quién es).
	 */
	private function publish_info( int $template_id ): ?array {
		if ( 'unpublished' !== $this->template_hidden || ! function_exists( 'current_user_can' ) || ! function_exists( 'wp_create_nonce' ) || ! function_exists( 'admin_url' ) || ! function_exists( 'get_post' ) ) {
			return null;
		}
		if ( ! self::is_widget_template_post( get_post( $template_id ) ) || ! current_user_can( 'publish_post', $template_id ) || ! self::can_edit_template( $template_id ) ) {
			return null;
		}

		return [
			'url' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'digitalisimo-global-publish_' . $template_id ),
		];
	}

	/** DIGITALÍSIMO: ¿petición del editor (su página, su vista previa, su configuración o su guardado)? */
	public static function is_editor_request(): bool {
		$elementor = Plugin::elementor();
		if ( ! is_object( $elementor ) ) {
			return false;
		}
		$ajax   = isset( $elementor->common ) && $elementor->common ? $elementor->common->get_component( 'ajax' ) : null;
		$action = $ajax ? $ajax->get_current_action_data() : null;
		if ( is_array( $action ) && in_array( $action['action'] ?? '', [ 'get_document_config', 'save_builder' ], true ) ) {
			return true;
		}

		return isset( $elementor->editor ) && $elementor->editor && $elementor->editor->is_edit_mode();
	}

	/** DIGITALÍSIMO: ¿editor o guardado de un documento? Fuera de ellos sólo se pinta lo que viene de una plantilla pública. */
	public static function is_editor_or_saving(): bool {
		return self::is_editor_request() || self::is_saving_document();
	}

	/**
	 * DIGITALÍSIMO: en el sitio, una instancia vinculada sólo se pinta con su plantilla publicada (como PRO, que sin
	 * plantilla no la pinta): sin plantilla, con ella en la papelera, en borrador, privada o con contraseña, nada, ni
	 * siquiera la copia guardada en la página. Pasa también por el código corto de la caché de elementos, que crea la
	 * instancia sin el filtro de hijos del módulo (`Module::get_element_child_type()`).
	 */
	private function may_render(): bool {
		return ! $this->get_data( 'templateID' ) || $this->template_loaded || self::is_editor_or_saving();
	}

	/**
	 * DIGITALÍSIMO: con la caché de elementos activa, el widget global siempre va como código corto (se resuelve en cada
	 * vista, para quien mira), aunque el ajuste «caché del elemento» pida guardar lo pintado: lo que pinta depende de
	 * otra entrada (su plantilla) y de quién la puede ver.
	 */
	protected function should_render_shortcode() {
		return (bool) apply_filters( 'elementor/element/should_render_shortcode', false );
	}

	private function try_load_from_template( array $data ): bool {
		$post = function_exists( 'get_post' ) ? get_post( $data['templateID'] ) : null;
		// DIGITALÍSIMO: una entrada que existe pero no es plantilla de widget (choque de IDs en un sitio migrado) es «ya no
		// existe»: no se lee, ni se ofrece publicarla o restaurarla (sería otra entrada del sitio).
		if ( is_object( $post ) && ! self::is_widget_template_post( $post ) ) {
			$this->template_hidden = '';
			$this->template_state = 'missing';

			return false;
		}
		$this->template_hidden = self::hidden_reason( $post );
		$this->template_state = self::template_post_state( $data['templateID'] );
		if ( '' !== $this->template_state ) {
			return false;
		}

		$template_data = Plugin::elementor()->templates_manager->get_template_data( [
			'source' => 'local',
			'template_id' => $data['templateID'],
			'check_permissions' => false,
		] );

		if ( is_wp_error( $template_data ) || empty( $template_data['content'] ) ) {
			// DIGITALÍSIMO: si la entrada existe, no es «ya no existe»: no publicada (y no se pudo leer) o vacía/dañada.
			if ( ! is_object( $post ) ) {
				$this->template_state = 'missing';
			} elseif ( '' !== $this->template_hidden ) {
				$this->template_state = self::can_read_hidden_template( (int) $data['templateID'], $post ) ? 'unpublished' : 'forbidden';
			} else {
				$this->template_state = 'broken';
			}

			return false;
		}

		$this->set_template_data( $template_data );

		$template_widget_type = $this->get_template_widget_type();

		// DIGITALÍSIMO: el original nunca es otro widget global (una plantilla cuyo contenido es una instancia
		// global): se instanciaría a sí mismo sin fin y agotaría la memoria (etapa K, kits de terceros).
		if ( ! is_string( $template_widget_type ) || '' === $template_widget_type || in_array( $template_widget_type, self::GLOBAL_TYPES, true ) ) {
			$this->template_data = null;
			$this->template_state = 'missing';

			return false;
		}

		$original_widget_type = Plugin::elementor()->widgets_manager->get_widget_types(
			$template_widget_type
		);

		if ( ! $original_widget_type ) {
			$this->template_state = 'unavailable';

			return false;
		}

		if ( empty( $data['draft'] ) ) {
			if ( empty( $data['originalWidgetType'] ) ) {
				$data['widgetType'] = $template_widget_type;
			}

			if ( ! $this->is_draft_or_autosave_process() ) {
				$data['settings'] = $this->get_template_settings();
			}
		}

		$this->original_widget_type = $original_widget_type;
		$this->data = $data;
		$this->template_loaded = true;

		return true;
	}

	private function resolve_original_widget_type_from_data( array $data ): void {
		$widget_type_name = $data['originalWidgetType'] ?? null;

		// DIGITALÍSIMO: `originalWidgetType = global` (lo dejaba el guardado al recibir una instancia ya global)
		// haría que el original fuera este mismo widget, y `get_controls()` se llamaría a sí mismo sin fin.
		if ( in_array( $widget_type_name, self::GLOBAL_TYPES, true ) ) {
			$widget_type_name = null;
		}

		if ( ! $widget_type_name && ! empty( $data['widgetType'] ) && ! in_array( $data['widgetType'], self::GLOBAL_TYPES, true ) ) {
			$widget_type_name = $data['widgetType'];
		}

		if ( ! is_string( $widget_type_name ) || '' === $widget_type_name ) {
			return;
		}

		$original_widget_type = Plugin::elementor()->widgets_manager->get_widget_types( $widget_type_name );

		if ( ! $original_widget_type ) {
			return;
		}

		$this->original_widget_type = $original_widget_type;
		$this->data = $data;
	}

	private function can_resolve_original_element(): bool {
		return ! $this->is_type_instance() && $this->original_widget_type;
	}

	public function show_in_panel() {
		return false;
	}

	public function has_widget_inner_wrapper(): bool {
		return ! Plugin::elementor()->experiments->is_feature_active( 'e_optimized_markup' );
	}

	public function get_raw_data( $with_html_content = false ) {
		$raw_data = parent::get_raw_data( $with_html_content );

		// Save 'templateID' in all situations.
		$raw_data['templateID'] = $this->get_data( 'templateID' );

		// DIGITALÍSIMO: qué widget es, también en lo que se guarda (antes sólo vivía en memoria y el primer guardado lo
		// perdía): si un día la plantilla falta, con esto la instancia se puede convertir en widget normal.
		$original_type = $this->get_original_widget_type_name();
		if ( null !== $original_type ) {
			$raw_data['originalWidgetType'] = $original_type;
		}

		if ( $this->is_draft_or_autosave_process() ) {
			$raw_data['draft'] = true;

			// Keep the current snapshot, just mark it as a draft.
			return $raw_data;
		}

		// DIGITALÍSIMO: el código corto de la caché de elementos lleva la instancia tal cual, con su tipo global y, si la
		// dejó un borrador o un autoguardado del editor, con `draft`; va antes que la rama del borrador (que es para lo
		// que recibe el editor). Antes, una instancia con `draft` en un documento publicado (un autoguardado promovido
		// sin pasar por «Publicar» del editor: restaurar una revisión, `publish-document` del MCP) salía en el código
		// corto con el tipo de su plantilla y sin `draft`: al resolverlo, el núcleo creaba ese widget normal, sin la
		// clase `elementor-global-<plantilla>`, y el CSS del documento (que sí usa ese selector) no le aplicaba.
		if ( apply_filters( 'elementor/element/should_render_shortcode', false ) ) {
			$raw_data['widgetType'] = $this->get_name();
			if ( $this->is_saved_as_draft() ) {
				$raw_data['draft'] = true;
			}

			return $raw_data;
		}

		// DIGITALÍSIMO: lo mismo cuando alguien vuelve a armar el elemento con sus datos para pintarlo, sin el editor y
		// sin un guardado de por medio: el bucle de colección V4 (`Has_Loop_Iteration::render_alternate_slots_for_item()`)
		// crea cada vuelta con `get_raw_data()` de su plantilla de elemento, con el filtro del código corto apagado. La
		// rama del borrador, que sigue, devolvía el tipo de la plantilla sin `draft`, y cada vuelta pintaba un widget
		// normal sin la clase `elementor-global-<plantilla>`. La rama del borrador queda para lo que recibe el editor
		// (`$with_html_content`) y para «Publicar» del editor.
		if ( $this->is_saved_as_draft() && ! $with_html_content && ! self::is_saving_document() ) {
			$raw_data['widgetType'] = $this->get_name();
			$raw_data['draft'] = true;

			return $raw_data;
		}

		// DIGITALÍSIMO: un guardado fuera del editor (`Document::save()` del MCP, de un importador o de WP-CLI) de un
		// documento que ya traía instancias con `draft` (las dejó un autoguardado del editor) tampoco pasa por la rama del
		// borrador: escribía el tipo de la plantilla con su `templateID`, y en el sitio la instancia pasaba a ser un
		// widget normal que ya no seguía a su plantilla. Ahora sigue siendo la instancia global: sin `draft` si guarda lo
		// mismo que su plantilla (no hay cambio pendiente: vuelve a seguirla y se ve igual), y con `draft` si no (el
		// cambio pendiente del editor se conserva y se ve igual). El editor nunca manda `draft`; si lo mandara, su
		// guardado (`save_builder`) sigue por la rama de siempre.
		if ( $this->is_saved_as_draft() && ! $with_html_content && ! $this->is_editor_save() ) {
			$raw_data['widgetType'] = $this->get_name();
			if ( ! $this->is_settled_draft() ) {
				$raw_data['draft'] = true;
			}

			return $raw_data;
		}

		if ( $this->is_saved_as_draft() ) {
			$raw_data['widgetType'] = $this->template_data
				? $this->get_template_widget_type()
				: ( $this->data['originalWidgetType'] ?? $this->get_name() );

			return $raw_data;
		}

		// DIGITALÍSIMO: lo que recibe el editor (y el panel de plantillas: `get_elements_raw_data( …, true )`; el
		// guardado usa `get_data_for_save()`, sin el HTML) es el elemento de la plantilla: su tipo y sus ajustes, con el
		// `templateID`. Así «Editar» abre los controles del widget y «Desvincular» deja un widget normal igual. PRO lo
		// logra pasando `$data` por referencia a `try_load_from_template()`; aquí se pasa por valor (el guardado de
		// instancias que ya son globales depende de ello), y sin esto el editor recibía `global` o `digitalisimo-global`,
		// tipos sin controles propios: el panel quedaba en «Avanzado» y no se podía editar el widget.
		if ( $with_html_content && $this->template_loaded && $this->template_data ) {
			$raw_data['widgetType'] = $this->get_template_widget_type();
			$raw_data['settings'] = $this->get_template_settings();
			// La plantilla no se ve en el sitio (borrador, privada, con contraseña): se edita igual y el panel lo dice.
			if ( '' !== $this->template_hidden ) {
				$raw_data['digiGlobalHidden'] = $this->template_hidden;
				$publish = $this->publish_info( (int) $this->get_data( 'templateID' ) );
				if ( $publish ) {
					$raw_data['digiGlobalPublish'] = $publish;
				}
			}
		} elseif ( $with_html_content && ! $this->template_loaded && $this->get_data( 'templateID' ) ) {
			// La plantilla no carga: el editor dice por qué (`digiGlobalState`, `assets/global-widget-editor.js`). Si no
			// existe, ofrece convertirla en widget normal con lo guardado en la instancia (o quitarla); si está en la
			// papelera, restaurarla; si su widget está apagado o no se puede leer, nada: la instancia queda intacta.
			$state = '' !== $this->template_state ? $this->template_state : 'missing';
			$raw_data['digiGlobalMissing'] = true;
			$raw_data['digiGlobalState'] = $state;
			if ( 'trash' === $state ) {
				$template_id = (int) $this->get_data( 'templateID' );
				// Sin `wp_nonce_url()`: escapa `&` como `&amp;` y el enlace que arma el editor no serviría.
				if ( function_exists( 'current_user_can' ) && current_user_can( 'delete_post', $template_id ) && function_exists( 'wp_create_nonce' ) && function_exists( 'admin_url' ) ) {
					$raw_data['digiGlobalRestoreUrl'] = admin_url( 'post.php?post=' . $template_id . '&action=untrash&_wpnonce=' . wp_create_nonce( 'untrash-post_' . $template_id ) );
				}
			}
			if ( 'unpublished' === $state ) {
				$raw_data['digiGlobalHidden'] = $this->template_hidden;
				$publish = $this->publish_info( (int) $this->get_data( 'templateID' ) );
				if ( $publish ) {
					$raw_data['digiGlobalPublish'] = $publish;
				}
			}
			if ( $this->original_widget_type ) {
				$raw_data['widgetType'] = $this->original_widget_type->get_name();
			}
		}

		return $raw_data;
	}

	/**
	 * DIGITALÍSIMO: el tipo del widget que es la instancia: el de su plantilla si se leyó (aunque ese widget esté
	 * apagado), si no el que guarda (`originalWidgetType` o su `widgetType` si no es global). Nunca un tipo global.
	 */
	private function get_original_widget_type_name(): ?string {
		$candidates = [];
		if ( is_array( $this->template_data ) ) {
			$candidates[] = $this->template_data['content'][0]['widgetType'] ?? null;
		}
		$candidates[] = $this->get_data( 'originalWidgetType' );
		$candidates[] = $this->get_data( 'widgetType' );

		foreach ( $candidates as $type ) {
			if ( is_string( $type ) && '' !== $type && ! in_array( $type, self::GLOBAL_TYPES, true ) ) {
				return $type;
			}
		}

		return null;
	}

	public function render_content() {
		if ( ! $this->may_render() ) {
			return;
		}

		$original_element_instance = $this->get_original_element_instance();

		if ( ! $original_element_instance ) {
			return;
		}

		$original_element_instance->render_content();
	}

	public function get_unique_selector() {
		return '.elementor-global-' . $this->get_data( 'templateID' );
	}

	public function get_name() {
		return 'global';
	}

	public function get_title() {
		return esc_html__( 'Global', 'elementor-pro' );
	}

	public function get_script_depends() {
		if ( ! $this->can_resolve_original_element() ) {
			return [];
		}

		return $this->get_original_element_instance()->get_script_depends();
	}

	public function get_style_depends() {
		if ( ! $this->can_resolve_original_element() ) {
			return [];
		}

		return $this->get_original_element_instance()->get_style_depends();
	}

	public function get_controls( $control_id = null ) {
		if ( ! $this->can_resolve_original_element() ) {
			return [];
		}

		return $this->get_original_element_instance()->get_controls();
	}

	public function get_original_element_instance() {
		if ( ! $this->can_resolve_original_element() ) {
			return null;
		}

		if ( ! $this->original_element_instance ) {
			$this->init_original_element_instance();
		}

		return $this->original_element_instance;
	}

	public function on_export() {
		if ( $this->template_data ) {
			return $this->get_template_content();
		}

		return $this->data;
	}

	public function render_plain_content() {
		if ( ! $this->may_render() ) {
			return;
		}

		$original_element_instance = $this->get_original_element_instance();

		if ( ! $original_element_instance ) {
			return;
		}

		$original_element_instance->render_plain_content();
	}

	protected function add_render_attributes() {
		// Never called from editor, this method is used only for frontend/preview.
		parent::add_render_attributes();

		$original_element_instance = $this->get_original_element_instance();

		if ( ! $original_element_instance ) {
			return;
		}

		$skin_type = $this->get_settings( '_skin' );

		$original_widget_type = $original_element_instance->get_data( 'widgetType' );

		$this->set_render_attribute( '_wrapper', 'data-widget_type', $original_widget_type . '.' . ( $skin_type ? $skin_type : 'default' ) );

		$this->add_render_attribute( '_wrapper', [
			'class' => [
				'elementor-global-' . $this->get_data( 'templateID' ),
				'elementor-widget-' . $original_widget_type,
			],
		] );
	}

	private function init_original_element_instance() {
		// DIGITALÍSIMO: nunca se instancia a sí mismo como original (ver `resolve_original_widget_type_from_data()`).
		if ( ! $this->original_widget_type || in_array( $this->original_widget_type->get_name(), self::GLOBAL_TYPES, true ) ) {
			return;
		}

		$widget_class = $this->original_widget_type->get_class_name();

		$template_content = $this->get_template_or_draft_content();
		$template_content['id'] = $this->get_id();

		$this->original_element_instance = new $widget_class(
			$template_content,
			$this->original_widget_type->get_default_args()
		);
	}

	private function is_draft_or_autosave_process() {
		/**
		 * `Plugin::elementor()->common` is not available for guest/logged out users.
		 */
		if ( ! Plugin::elementor()->common ) {
			return false;
		}

		$ajax = Plugin::elementor()->common->get_component( 'ajax' );
		$ajax_data = $ajax->get_current_action_data();

		// Is draft or autosave?
		return $ajax_data && 'save_builder' === $ajax_data['action'] && in_array( $ajax_data['data']['status'], [
			Document::STATUS_DRAFT,
			Document::STATUS_AUTOSAVE,
		], true );
	}

	private function is_saved_as_draft() {
		return $this->get_data( 'draft' );
	}

	/** DIGITALÍSIMO: ¿corre el guardado del editor (`save_builder`, con cualquier estado)? */
	private function is_editor_save(): bool {
		$elementor = Plugin::elementor();
		if ( ! is_object( $elementor ) || empty( $elementor->common ) ) {
			return false;
		}
		$ajax = $elementor->common->get_component( 'ajax' );
		$data = $ajax ? $ajax->get_current_action_data() : null;

		return is_array( $data ) && 'save_builder' === ( $data['action'] ?? '' );
	}

	/**
	 * DIGITALÍSIMO: ¿es una instancia con `draft` que guarda exactamente lo mismo que su plantilla? Entonces la marca no
	 * guarda ningún cambio pendiente: sin ella la instancia pinta lo mismo (los ajustes de la plantilla) y vuelve a
	 * seguirla. Sólo con la plantilla leída (publicada, o legible para quien guarda) y con una comparación estricta de
	 * los ajustes y de los hijos, sin importar el orden de las claves; ante cualquier diferencia, no.
	 */
	public function is_settled_draft(): bool {
		if ( ! $this->template_loaded || ! $this->is_saved_as_draft() || ! is_array( $this->template_data ) || ! is_array( $this->data ) ) {
			return false;
		}
		$template = $this->get_template_content();
		if ( ! is_array( $template ) ) {
			return false;
		}

		return self::sorted( $this->data['settings'] ?? [] ) === self::sorted( $template['settings'] ?? [] )
			&& self::sorted( $this->data['elements'] ?? [] ) === self::sorted( $template['elements'] ?? [] );
	}

	/** DIGITALÍSIMO: el valor con las claves de cada nivel ordenadas, para comparar sin que importe su orden. */
	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );

		return array_map( [ __CLASS__, 'sorted' ], $value );
	}

	private function set_template_data( $template_data ) {
		$this->template_data = $template_data;
	}

	private function get_template_widget_type() {
		return $this->template_data['content'][0]['widgetType'];
	}

	private function get_template_settings() {
		return $this->template_data['content'][0]['settings'];
	}

	private function get_template_content() {
		return $this->template_data['content'][0];
	}

	private function get_template_or_draft_content() {
		if ( $this->is_saved_as_draft() ) {
			$draft_data = $this->data;

			if ( $this->template_data ) {
				$draft_data['widgetType'] = $this->get_template_widget_type();
			}

			return $draft_data;
		}

		if ( $this->template_data ) {
			return $this->get_template_content();
		}

		return $this->data;
	}

	public function render_markdown(): string {
		if ( ! $this->may_render() ) {
			return '';
		}

		$original = $this->get_original_element_instance();

		if ( ! $original ) {
			return '';
		}

		return $original->render_markdown();
	}
}
