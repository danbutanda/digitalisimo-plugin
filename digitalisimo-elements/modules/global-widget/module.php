<?php
namespace ElementorPro\Modules\GlobalWidget;

use Elementor\Core\Documents_Manager;
use Elementor\Core\Utils\Promotions\Filtered_Promotions_Manager;
use Elementor\Element_Base;
use Elementor\TemplateLibrary\Source_Local;
use Elementor\App\Modules\ImportExportCustomization\Utils as ImportExportCustomizationUtils;
use ElementorPro\Base\Module_Base;
use ElementorPro\Modules\GlobalWidget\Documents\Widget;
use ElementorPro\Modules\GlobalWidget\ImportExportCustomization;
use ElementorPro\Plugin;
use ElementorPro\License\API;
use ElementorPro\Modules\Tiers\Module as Tiers;
use Elementor\Core\Base\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class Module extends Module_Base {

	const TEMPLATE_TYPE = 'widget';

	const WIDGET_TYPE_META_KEY = '_elementor_template_widget_type';

	const INCLUDED_POSTS_LIST_META_KEY = '_elementor_global_widget_included_posts';

	const WIDGET_NAME_CLASS_NAME_MAP = [
		'global-widget' => 'Global_Widget',
		// DIGITALÍSIMO (C9, corrección de fidelidad): el widget global propio, al que «Migrar» y los kits pasan las
		// instancias del de PRO (`widgets/digitalisimo-global.php`).
		'digitalisimo-global' => 'Digitalisimo_Global',
	];

	const LICENSE_FEATURE_NAME = 'global-widget';

	public function __construct() {
		parent::__construct();

		$this->add_component( 'import_export_import', new ImportExportCustomization\Import() );
		$this->add_component( 'import_export_export', new ImportExportCustomization\Export() );

		$this->add_hooks();

		Plugin::elementor()->data_manager->register_controller_instance( new Data\Controller() );
	}

	public function get_widgets() {
		return API::filter_active_features( static::WIDGET_NAME_CLASS_NAME_MAP );
	}

	public function get_name() {
		return 'global-widget';
	}

	public function add_templates_localize_data( $settings ) {
		$elementor = Plugin::elementor();

		$templates_manager = $elementor->templates_manager;

		$widgets_types = $elementor->widgets_manager->get_widget_types();

		$widget_templates = array_filter( $templates_manager->get_source( 'local' )->get_items( [ 'type' => self::TEMPLATE_TYPE ] ), function( $template ) use ( $widgets_types ) {
			if ( empty( $template['widgetType'] ) || empty( $widgets_types[ $template['widgetType'] ] ) ) {
				return false;
			}

			// Open the stack in order to include the widget controls in initial editor config
			$widgets_types[ $template['widgetType'] ]->get_stack( false );

			return true;
		} );

		$widget_templates_content = [];

		foreach ( $widget_templates as $widget_template ) {
			$widget_templates_content[ $widget_template['template_id'] ] = [
				'elType' => 'widget',
				'title' => $widget_template['title'],
				'widgetType' => $widget_template['widgetType'],
			];
		}

		$settings = array_replace_recursive( $settings, [
			'widget_templates' => $widget_templates_content,
			'should_show_promotion' => ! API::is_licence_has_feature( static::LICENSE_FEATURE_NAME, API::BC_VALIDATION_CALLBACK ),
		] );

		return $settings;
	}

	public function set_template_widget_type_meta( $post_id, $template_data ) {
		if ( self::TEMPLATE_TYPE === $template_data['type'] ) {
			update_post_meta( $post_id, self::WIDGET_TYPE_META_KEY, $template_data['content'][0]['widgetType'] );
		}
	}

	public function on_template_update( $template_id, $template_data ) {
		if ( self::TEMPLATE_TYPE !== $template_data['type'] ) {
			return;
		}

		$this->delete_included_posts_css( $template_id );
	}

	public function filter_template_data( $data ) {
		if ( self::TEMPLATE_TYPE === $data['type'] ) {
			$data['widgetType'] = get_post_meta( $data['template_id'], self::WIDGET_TYPE_META_KEY, true );
		}

		return $data;
	}

	public function get_element_child_type( Element_Base $default_child_type, array $element_data ) {
		if ( isset( $element_data['templateID'] ) ) {
			$template_post = get_post( $element_data['templateID'] );

			if ( ! $template_post || 'trash' === $template_post->post_status ) {
				// DIGITALÍSIMO: en el editor la instancia sin plantilla (o con la plantilla en la papelera) no
				// desaparece: el panel dice por qué y qué hacer. Al guardar (desde el editor o fuera de él, como el MCP
				// con `Document::save()`) tampoco se borra: sólo se quita si la persona pulsa «Quitar». En el sitio
				// sigue sin pintarse, como en PRO.
				return Widgets\Global_Widget::is_editor_or_saving() ? $default_child_type : false;
			}

			// DIGITALÍSIMO: en el sitio, una plantilla que no es pública (borrador, privada, pendiente o con contraseña)
			// no se pinta para nadie, ni con la copia que guarda la página: así la caché de elementos, que comparten
			// todos, nunca guarda lo que vio alguien con permisos. En el editor y al guardar la instancia sigue ahí.
			$public = 'publish' === $template_post->post_status && '' === (string) ( $template_post->post_password ?? '' );
			if ( ! $public && ! Widgets\Global_Widget::is_editor_or_saving() ) {
				return false;
			}
		}

		return $default_child_type;
	}

	public function is_post_type_support_elementor( $is_supported, $post_id, $post_type ) {
		if ( ! $is_supported || Source_Local::CPT !== $post_type ) {
			return $is_supported;
		}

		$is_widget_template = $this->is_widget_template( $post_id );

		// FIX ME: Change `get_current_screen()` condition to better way.
		if ( $is_widget_template && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();

			if ( ! empty( $screen->id ) && in_array( $screen->id, [ 'elementor_library', 'edit-elementor_library' ] ) ) {
				$is_supported = false;
			}
		}

		return $is_supported;
	}

	public function is_template_supports_export( $default_value, $template_id ) {
		return $default_value && ! $this->is_widget_template( $template_id );
	}

	/**
	 * Remove user edit capabilities.
	 *
	 * Filters the user capabilities to disable editing in admin.
	 *
	 * @param array $allcaps An array of all the user's capabilities.
	 * @param array $caps    Actual capabilities for meta capability.
	 * @param array $args    Optional parameters passed to has_cap(), typically object ID.
	 *
	 * @return array
	 * @deprecated 3.1.0 Use `Plugin::elementor()->documents->remove_user_edit_cap()` instead.
	 */
	public function remove_user_edit_cap( $allcaps, $caps, $args ) {
		Plugin::elementor()->modules_manager->get_modules( 'dev-tools' )->deprecation->deprecated_function( __METHOD__, '3.1.0', 'Plugin::elementor()->documents->remove_user_edit_cap()' );

		return Plugin::elementor()->documents->remove_user_edit_cap( $allcaps, $caps, $args );
	}

	public function is_widget_template( $template_id ) {
		$template_type = Source_Local::get_template_type( $template_id );

		return self::TEMPLATE_TYPE === $template_type;
	}

	public function set_global_widget_included_posts_list( $post_id, $editor_data ) {
		$global_widget_ids = [];

		Plugin::elementor()->db->iterate_data( $editor_data, function( $element_data ) use ( &$global_widget_ids ) {
			if ( isset( $element_data['templateID'] ) ) {
				$global_widget_ids[] = $element_data['templateID'];
			}
		} );

		foreach ( $global_widget_ids as $widget_id ) {
			$included_posts = get_post_meta( $widget_id, self::INCLUDED_POSTS_LIST_META_KEY, true );

			if ( ! is_array( $included_posts ) ) {
				$included_posts = [];
			}

			$included_posts[ $post_id ] = true;

			update_post_meta( $widget_id, self::INCLUDED_POSTS_LIST_META_KEY, $included_posts );
		}
	}

	/**
	 * DIGITALÍSIMO: plantillas cuyas páginas hay que invalidar al final de la petición (`flush_pending_invalidations()`),
	 * por sitio (`[ sitio => [ plantilla => true ] ]`): en una red, la plantilla cambiada en un sitio se invalida en él.
	 */
	private static $pending_invalidations = [];

	/** DIGITALÍSIMO: ¿ya se pidió vaciar las pendientes en `shutdown`? */
	private static $flush_hooked = false;

	/**
	 * DIGITALÍSIMO: anota la plantilla; al final de la petición se invalida lo guardado de sus páginas en una sola
	 * búsqueda para todas (publicar dispara el guardado del documento de la plantilla y `after_update_template`; importar
	 * un kit crea muchas plantillas). Si la plantilla vuelve a cambiar después de vaciarlas, se anota otra vez.
	 */
	private function delete_included_posts_css( $template_id ) {
		$template_id = (int) $template_id;
		if ( $template_id <= 0 ) {
			return;
		}
		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		self::$pending_invalidations[ $blog_id ][ $template_id ] = true;

		if ( ! self::$flush_hooked && function_exists( 'add_action' ) ) {
			add_action( 'shutdown', [ $this, 'flush_pending_invalidations' ] );
			self::$flush_hooked = true;
		}
	}

	/**
	 * DIGITALÍSIMO: invalida el CSS (`_elementor_css`) y lo pintado en caché (`_elementor_element_cache`) de las páginas
	 * que usan las plantillas anotadas; se vuelven a generar al ver cada página, con los ajustes de la plantilla. Las
	 * páginas salen del índice de PRO (sólo las guardadas desde el editor) y de su `templateID` en `_elementor_data`
	 * (las que dejaron «Migrar», un kit o el MCP).
	 */
	public function flush_pending_invalidations() {
		$pending = self::$pending_invalidations;
		self::$pending_invalidations = [];
		$current = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;

		foreach ( $pending as $blog_id => $templates ) {
			$template_ids = array_map( 'intval', array_keys( $templates ) );
			if ( (int) $blog_id === $current || ! function_exists( 'switch_to_blog' ) || ! function_exists( 'restore_current_blog' ) ) {
				self::invalidate_posts_using( $template_ids );
				continue;
			}
			// Otro sitio de la red: si ya no existe, nada que invalidar.
			if ( function_exists( 'get_site' ) && ! get_site( (int) $blog_id ) ) {
				continue;
			}
			switch_to_blog( (int) $blog_id );
			try {
				self::invalidate_posts_using( $template_ids );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * DIGITALÍSIMO: invalida, en el sitio en curso, el CSS y lo pintado en caché de las páginas que usan las plantillas.
	 *
	 * @param int[] $template_ids
	 */
	private static function invalidate_posts_using( array $template_ids ) {
		if ( ! $template_ids ) {
			return;
		}

		$post_ids = [];
		foreach ( $template_ids as $template_id ) {
			$including_post_ids = get_post_meta( $template_id, self::INCLUDED_POSTS_LIST_META_KEY, true );
			if ( is_array( $including_post_ids ) ) {
				$post_ids = array_merge( $post_ids, array_map( 'intval', array_keys( $including_post_ids ) ) );
			}
		}
		$post_ids = array_unique( array_merge( $post_ids, self::posts_using_templates( $template_ids ) ) );

		foreach ( $post_ids as $post_id ) {
			if ( $post_id <= 0 || in_array( $post_id, $template_ids, true ) ) {
				continue;
			}
			delete_post_meta( $post_id, '_elementor_css' );
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}
	}

	/**
	 * DIGITALÍSIMO: entradas (sin revisiones) cuyo contenido tiene una instancia de alguna de las plantillas
	 * (`"templateID":5` o `"templateID":"5"` en `_elementor_data`), en una consulta por cada 50 plantillas.
	 *
	 * @param int[] $template_ids
	 * @return int[]
	 */
	private static function posts_using_templates( array $template_ids ): array {
		global $wpdb;
		if ( ! $template_ids || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return [];
		}

		$found = [];
		foreach ( array_chunk( $template_ids, 50 ) as $chunk ) {
			$likes = [];
			foreach ( $chunk as $template_id ) {
				foreach ( [ '"templateID":' . $template_id . ',', '"templateID":' . $template_id . '}', '"templateID":"' . $template_id . '"' ] as $needle ) {
					$likes[] = '%' . $wpdb->esc_like( $needle ) . '%';
				}
			}
			$where = implode( ' OR ', array_fill( 0, count( $likes ), 'pm.meta_value LIKE %s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type <> 'revision' AND ( {$where} )", '_elementor_data', ...$likes ) );
			$found = array_merge( $found, array_map( 'intval', (array) $ids ) );
		}

		return array_values( array_unique( $found ) );
	}

	/** DIGITALÍSIMO: opción por sitio (con carga automática) que anota la pasada de `forget_stale_draft_cache()`. */
	const DRAFT_CACHE_OPTION = 'digitalisimo_elements_global_draft_cache';

	/** DIGITALÍSIMO: valor de esa opción; cambiarlo repite la pasada en cada sitio. */
	const DRAFT_CACHE_FIX = '1';

	/**
	 * DIGITALÍSIMO: una sola vez por sitio, al llegar la versión que lo corrige: vacía lo pintado en caché
	 * (`_elementor_element_cache`) de los documentos con instancias globales marcadas `draft`. Esa caché guarda el
	 * código corto de cada instancia, y el que se guardó con el defecto (ver `Global_Widget::get_raw_data()`) pinta un
	 * widget normal, sin la clase `elementor-global-<plantilla>`, hasta que caduque (24 h o lo que el sitio eligió).
	 * Sólo mira los documentos que tienen caché (nunca las revisiones), se anota antes de empezar (nunca se repite
	 * en cada visita si algo falla) y, sólo si vació algo, purga las cachés de página conocidas, que guardan ese HTML.
	 * El CSS no se toca: ya sale con el selector global.
	 */
	public function forget_stale_draft_cache() {
		if ( self::DRAFT_CACHE_FIX === (string) get_option( self::DRAFT_CACHE_OPTION, '' ) ) {
			return;
		}
		update_option( self::DRAFT_CACHE_OPTION, self::DRAFT_CACHE_FIX, true );

		$post_ids = self::cached_posts_with_draft_instances();
		foreach ( $post_ids as $post_id ) {
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}
		if ( $post_ids && is_callable( [ '\\Digitalisimo\\Elements\\Marca\\Package', 'purge_caches' ] ) ) {
			\Digitalisimo\Elements\Marca\Package::purge_caches();
		}
	}

	/**
	 * DIGITALÍSIMO: documentos con lo pintado en caché cuyo contenido guarda una instancia global marcada `draft`
	 * (`"templateID"` y `"draft":true` en `_elementor_data`, como lo escribe el guardado), en una consulta.
	 *
	 * @return int[]
	 */
	private static function cached_posts_with_draft_instances(): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return [];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT c.post_id FROM {$wpdb->postmeta} c INNER JOIN {$wpdb->postmeta} d ON d.post_id = c.post_id AND d.meta_key = %s WHERE c.meta_key = %s AND d.meta_value LIKE %s AND d.meta_value LIKE %s", '_elementor_data', '_elementor_element_cache', '%' . $wpdb->esc_like( '"templateID"' ) . '%', '%' . $wpdb->esc_like( '"draft":true' ) . '%' ) );

		return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	}

	/** DIGITALÍSIMO: la herramienta del MCP que publica un documento y promueve su autoguardado pendiente. */
	const PUBLISH_ABILITY = 'elementor/publish-document';

	/** DIGITALÍSIMO: estados en los que un documento se ve en el sitio. */
	const LIVE_STATUSES = [ 'publish', 'private' ];

	/**
	 * DIGITALÍSIMO: cómo llega `draft` a un documento publicado y qué se hace. El editor marca con `draft` TODAS las
	 * instancias globales de lo que autoguarda o guarda como borrador (`Global_Widget::get_raw_data()`), no sólo las que
	 * cambiaron, y la marca se va cuando «Publicar» del editor manda el contenido de nuevo. Si ese contenido se publica
	 * sin el editor, la marca se queda en lo publicado:
	 * - `publish-document` del MCP y «restaurar revisión» copian las metas del autoguardado a la entrada
	 *   (`Revisions_Manager::restore_revision()` → `DB::copy_elementor_meta()`), sin pasar por `Document::save()`;
	 * - una entrada guardada como borrador desde el editor que se publica desde WordPress, la REST o el MCP sólo cambia
	 *   de estado.
	 * Con la marca, la instancia pinta la copia que guarda y deja de seguir a su plantilla hasta que alguien publique el
	 * documento desde el editor. Aquí, justo después de cada una de esas publicaciones, se quita la marca de las
	 * instancias que guardan EXACTAMENTE lo mismo que su plantilla (`Global_Widget::is_settled_draft()`): no llevan ningún
	 * cambio pendiente, se ven igual con ella o sin ella, y sin ella vuelven a seguir a su plantilla. Las que guardan
	 * otra cosa (un cambio del widget global que el editor aún no publicó, o una copia más vieja que la plantilla) se
	 * dejan como están: cuál de las dos gana sólo lo puede decidir quien publique desde el editor.
	 *
	 * Sólo cambia `_elementor_data` (y vacía lo pintado en caché de ese documento, que guarda los códigos cortos con la
	 * marca). El CSS no cambia: sale de los mismos ajustes. Si el contenido guardado no vuelve a escribirse byte a byte
	 * igual (no lo escribió el guardado del constructor), no se toca.
	 *
	 * @param int $post_id Documento (nunca una revisión).
	 * @return int Instancias a las que se les quitó la marca.
	 */
	public static function settle_draft_instances( $post_id ): int {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || false === strpos( $raw, '"templateID"' ) || false === strpos( $raw, '"draft":true' ) ) {
			return 0;
		}
		$tree = json_decode( $raw, true );
		if ( ! is_array( $tree ) || wp_json_encode( $tree ) !== $raw ) {
			return 0;
		}

		$settled = 0;
		$tree    = self::settle_tree( $tree, $settled );
		if ( $settled <= 0 ) {
			return 0;
		}
		// Como el guardado del núcleo (`Document::save_elements()`): con barras, y sin `update_post_meta()`.
		update_metadata( 'post', $post_id, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
		delete_post_meta( $post_id, '_elementor_element_cache' );

		return $settled;
	}

	/** DIGITALÍSIMO: recorre el árbol y quita `draft` de las instancias globales que guardan lo mismo que su plantilla. */
	private static function settle_tree( array $elements, int &$settled ): array {
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( true === ( $element['draft'] ?? null ) && ! empty( $element['templateID'] ) && self::is_settled_draft( $element ) ) {
				unset( $element['draft'] );
				++$settled;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::settle_tree( $element['elements'], $settled );
			}
			$elements[ $index ] = $element;
		}

		return $elements;
	}

	/** DIGITALÍSIMO: ¿la instancia guardada (con `draft`) guarda lo mismo que su plantilla? La crea como al pintarla. */
	private static function is_settled_draft( array $element ): bool {
		if ( 'widget' !== ( $element['elType'] ?? '' ) || ! in_array( $element['widgetType'] ?? '', Widgets\Global_Widget::GLOBAL_TYPES, true ) ) {
			return false;
		}
		try {
			$instance = Plugin::elementor()->elements_manager->create_element_instance( $element );
		} catch ( \Throwable $e ) {
			return false;
		}

		return $instance instanceof Widgets\Global_Widget && $instance->is_settled_draft();
	}

	/** DIGITALÍSIMO: quita las marcas sin cambio pendiente de un documento que se ve en el sitio; nunca interrumpe. */
	private static function settle_live_document( $post_id ): void {
		$post = (int) $post_id > 0 ? get_post( (int) $post_id ) : null;
		if ( ! is_object( $post ) || 'revision' === ( $post->post_type ?? '' ) || ! in_array( $post->post_status ?? '', self::LIVE_STATUSES, true ) ) {
			return;
		}
		try {
			self::settle_draft_instances( (int) $post->ID );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * DIGITALÍSIMO: `wp_register_ability_args`: tras `publish-document` (que promueve el autoguardado sin guardar el
	 * documento), se quitan las marcas sin cambio pendiente del documento publicado. Con un `WP_Error`, nada.
	 */
	public function wrap_publish_ability( $args, $name = '' ) {
		if ( self::PUBLISH_ABILITY !== $name || ! is_array( $args ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$inner                    = $args['execute_callback'];
		$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
			$result = call_user_func_array( $inner, $params );
			if ( is_array( $result ) && ! empty( $result['post_id'] ) ) {
				self::settle_live_document( $result['post_id'] );
			}

			return $result;
		};

		return $args;
	}

	/** DIGITALÍSIMO: `wp_restore_post_revision`, después de que el núcleo copió las metas de la revisión a la entrada. */
	public function settle_after_restore( $post_id ) {
		self::settle_live_document( $post_id );
	}

	/**
	 * DIGITALÍSIMO: `transition_post_status`: un documento que pasa a verse en el sitio sin el editor (publicar desde
	 * WordPress, la REST, el MCP o una entrada programada). En el guardado del editor no: él escribe el contenido después.
	 */
	public function settle_on_publish( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! in_array( $new_status, self::LIVE_STATUSES, true ) || ! is_object( $post ) || Widgets\Global_Widget::is_editor_request() ) {
			return;
		}
		self::settle_live_document( (int) ( $post->ID ?? 0 ) );
	}

	/**
	 * DIGITALÍSIMO: en post.php (el editor) el núcleo niega leer una plantilla de widget que no está publicada, porque
	 * quita `edit_post` a los documentos «no editables»; la instancia salía como «ya no existe». Se permite leerla a quien
	 * de verdad puede editarla (o leerla, si no tiene contraseña): `Global_Widget::can_read_hidden_template()`.
	 */
	public function allow_reading_widget_template( $allowed, $args = [] ) {
		if ( $allowed ) {
			return $allowed;
		}
		$template_id = (int) ( is_array( $args ) ? ( $args['template_id'] ?? 0 ) : 0 );
		if ( $template_id <= 0 || self::TEMPLATE_TYPE !== get_post_meta( $template_id, Document::TYPE_META_KEY, true ) ) {
			return $allowed;
		}

		return Widgets\Global_Widget::can_read_hidden_template( $template_id );
	}

	/**
	 * DIGITALÍSIMO: «Publicar plantilla» del panel: publica una plantilla de widget en borrador, pendiente, programada o
	 * privada. Nunca una con contraseña (hay que quitársela a propósito), en la papelera, ya publicada ni otra entrada;
	 * pide `publish_post` y poder editarla (`publish_post` sola es `publish_posts`: con roles a la medida, quien lee una
	 * privada ajena no la publica). Se publica con la fecha de ahora (con una fecha futura quedaría programada y no se
	 * vería) y sólo responde que sí si quedó publicada.
	 */
	public function publish_template( int $template_id ): bool {
		$post = $template_id > 0 ? get_post( $template_id ) : null;
		if ( ! is_object( $post ) || 'elementor_library' !== ( $post->post_type ?? '' ) || self::TEMPLATE_TYPE !== get_post_meta( $template_id, Document::TYPE_META_KEY, true ) ) {
			return false;
		}
		if ( in_array( $post->post_status, [ 'publish', 'trash' ], true ) || '' !== (string) ( $post->post_password ?? '' ) || ! current_user_can( 'publish_post', $template_id ) || ! Widgets\Global_Widget::can_edit_template( $template_id ) ) {
			return false;
		}

		$updated = wp_update_post( [
			'ID' => $template_id,
			'post_status' => 'publish',
			'post_date' => current_time( 'mysql' ),
			'post_date_gmt' => current_time( 'mysql', true ),
			'edit_date' => true,
		] );

		return $updated && ! is_wp_error( $updated ) && 'publish' === get_post_status( $template_id );
	}

	/** DIGITALÍSIMO: la acción AJAX de «Publicar plantilla» (con nonce por plantilla). */
	public function ajax_publish_template() {
		$template_id = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		check_ajax_referer( 'digitalisimo-global-publish_' . $template_id, 'nonce' );

		if ( ! $this->publish_template( $template_id ) ) {
			wp_send_json_error( null, 403 );
		}

		wp_send_json_success();
	}

	/**
	 * DIGITALÍSIMO: restaurar de la papelera la plantilla de un widget global la deja como estaba (WordPress la deja en
	 * borrador desde la 5.6): así «Restaurar» del panel basta para que vuelva a verse en el sitio.
	 */
	public function keep_status_on_untrash( $new_status, $post_id, $previous_status = '' ) {
		if ( self::TEMPLATE_TYPE === get_post_meta( (int) $post_id, Document::TYPE_META_KEY, true ) && is_string( $previous_status ) && '' !== $previous_status && 'trash' !== $previous_status ) {
			return $previous_status;
		}

		return $new_status;
	}

	/**
	 * DIGITALÍSIMO: publicar la plantilla de un widget global o sacarla de la vista pública (borrador, privada,
	 * papelera) cambia lo que pintan sus páginas: se invalida lo que guardaron.
	 */
	public function on_template_status_change( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! is_object( $post ) || 'elementor_library' !== ( $post->post_type ?? '' ) ) {
			return;
		}
		if ( self::TEMPLATE_TYPE === get_post_meta( (int) $post->ID, Document::TYPE_META_KEY, true ) ) {
			$this->delete_included_posts_css( (int) $post->ID );
		}
	}

	/**
	 * DIGITALÍSIMO: la plantilla de un widget global también se guarda como documento (MCP, importación): sus páginas
	 * se invalidan igual que con `update_templates`.
	 */
	public function on_document_after_save( $document ) {
		if ( $document instanceof Widget && method_exists( $document, 'get_main_id' ) ) {
			$this->delete_included_posts_css( $document->get_main_id() );
		}
	}

	/**
	 * @param Documents_Manager $documents_manager
	 */
	public function register_documents( $documents_manager ) {
		$documents_manager->register_document_type( self::TEMPLATE_TYPE, Documents\Widget::get_class_full_name() );
	}

	public function on_elementor_editor_init() {
		if ( ! API::is_licence_has_feature( static::LICENSE_FEATURE_NAME, API::BC_VALIDATION_CALLBACK ) ) {
			$promotion_data = [
				'title' => esc_html__( 'Meet Our Global Widget', 'elementor-pro' ),
				'messages' => [
					esc_html__( 'Create Global Widgets. Modify the content, style and setting of any widget and reuse it across your website to accelerate your workflow and stay consistent.', 'elementor-pro' ),
				],
				'link' => '',
			];

			$promotion_data = Filtered_Promotions_Manager::get_filtered_promotion_data( $promotion_data, 'elementor-pro/advanced-global-widget-pro-widget/promotion', 'link' );
			$promotion = Tiers::get_promotion_template( $promotion_data, true );

			Plugin::elementor()->common->add_template( $promotion, 'text' );

			return;
		}

		Plugin::elementor()->common->add_template( __DIR__ . '/views/panel-template.php' );
	}

	/**
	 * DIGITALÍSIMO: el panel del widget global en español, sin nombres de terceros, y la salida para una instancia
	 * cuya plantilla ya no existe (`assets/global-widget-editor.js`).
	 */
	public function enqueue_editor_script() {
		if ( ! API::is_licence_has_feature( static::LICENSE_FEATURE_NAME, API::BC_VALIDATION_CALLBACK ) ) {
			return;
		}

		wp_enqueue_script(
			'digitalisimo-global-widget-editor',
			plugins_url( 'assets/global-widget-editor.js', __FILE__ ),
			[ 'elementor-editor', 'elementor-pro' ],
			ELEMENTOR_PRO_VERSION,
			true
		);
	}

	/**
	 * Get document data.
	 *
	 * Used to manipulate data of global widgets.
	 *
	 * @param $data
	 * @param $document
	 *
	 * @return array
	 */
	private function get_document_data( $data, $document ) {
		// If not a global widget template document or does not have elements.
		if ( ! ( $document instanceof Widget ) && ! empty( $data['elements'] ) ) {
			// DIGITALÍSIMO (C9): las instancias que ya eran del widget global propio (las pasó «Migrar» o un kit) lo
			// siguen siendo al guardar en el editor, que las envía con el tipo de su plantilla; las demás, como PRO.
			$own = self::own_global_ids( $document );
			$data['elements'] = Plugin::elementor()->db->iterate_data( $data['elements'], function( $element ) use ( $own ) {
				if ( ! empty( $element['templateID'] ) ) {
					// DIGITALÍSIMO: una instancia que ya es global (contenido importado de un kit) conserva su tipo
					// original; `originalWidgetType = global` haría que el widget se instanciara a sí mismo sin fin.
					$types = Widgets\Global_Widget::GLOBAL_TYPES;
					if ( isset( $element['widgetType'] ) && ! in_array( $element['widgetType'], $types, true ) ) {
						$element['originalWidgetType'] = $element['widgetType'];
					} elseif ( isset( $element['originalWidgetType'] ) && in_array( $element['originalWidgetType'], $types, true ) ) {
						unset( $element['originalWidgetType'] );
					}
					$own_type              = 'digitalisimo-global' === ( $element['widgetType'] ?? '' ) || ( isset( $element['id'] ) && isset( $own[ (string) $element['id'] ] ) );
					$element['widgetType'] = $own_type ? 'digitalisimo-global' : 'global';
				}

				return $element;
			} );
		}

		return $data;
	}

	/**
	 * DIGITALÍSIMO (C9): ids de las instancias del widget global propio guardadas en el documento (y en su entrada
	 * principal, para un autoguardado), antes de este guardado.
	 *
	 * @return array<string, true>
	 */
	private static function own_global_ids( $document ): array {
		$ids = [];
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return $ids;
		}
		$posts = array_unique( array_filter( [ (int) $document->get_main_id(), method_exists( $document, 'get_post' ) && $document->get_post() ? (int) $document->get_post()->ID : 0 ] ) );
		foreach ( $posts as $post_id ) {
			$raw = get_post_meta( $post_id, '_elementor_data', true );
			if ( ! is_string( $raw ) || false === strpos( $raw, '"digitalisimo-global"' ) ) {
				continue;
			}
			$tree = json_decode( $raw, true );
			if ( is_array( $tree ) ) {
				Plugin::elementor()->db->iterate_data( $tree, function( $element ) use ( &$ids ) {
					if ( 'digitalisimo-global' === ( $element['widgetType'] ?? '' ) && isset( $element['id'] ) ) {
						$ids[ (string) $element['id'] ] = true;
					}
					return $element;
				} );
			}
		}
		return $ids;
	}


	private function add_hooks() {
		add_action( 'elementor/documents/register', [ $this, 'register_documents' ] );
		add_action( 'elementor/template-library/after_save_template', [ $this, 'set_template_widget_type_meta' ], 10, 2 );
		add_action( 'elementor/template-library/after_update_template', [ $this, 'on_template_update' ], 10, 2 );
		add_action( 'elementor/editor/init', [ $this, 'on_elementor_editor_init' ] );
		add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_script' ] );
		add_action( 'elementor/editor/after_save', [ $this, 'set_global_widget_included_posts_list' ], 10, 2 );
		add_action( 'elementor/document/after_save', [ $this, 'on_document_after_save' ] );
		add_filter( 'wp_untrash_post_status', [ $this, 'keep_status_on_untrash' ], 10, 3 );
		add_action( 'transition_post_status', [ $this, 'on_template_status_change' ], 10, 3 );
		add_filter( 'elementor/template-library/is_allowed_to_read_template', [ $this, 'allow_reading_widget_template' ], 10, 2 );
		add_action( 'wp_ajax_digitalisimo_global_publish', [ $this, 'ajax_publish_template' ] );
		add_action( 'init', [ $this, 'forget_stale_draft_cache' ] );
		add_filter( 'wp_register_ability_args', [ $this, 'wrap_publish_ability' ], 10, 2 );
		add_action( 'wp_restore_post_revision', [ $this, 'settle_after_restore' ], 20, 1 );
		add_action( 'transition_post_status', [ $this, 'settle_on_publish' ], 20, 3 );

		add_filter( 'elementor_pro/editor/localize_settings', [ $this, 'add_templates_localize_data' ] );
		add_filter( 'elementor/template-library/get_template', [ $this, 'filter_template_data' ] );
		add_filter( 'elementor/element/get_child_type', [ $this, 'get_element_child_type' ], 10, 2 );
		add_filter( 'elementor/utils/is_post_support', [ $this, 'is_post_type_support_elementor' ], 10, 3 );

		add_filter( 'elementor/template_library/is_template_supports_export', [ $this, 'is_template_supports_export' ], 10, 2 );
		add_filter( 'elementor/document/save/data', function ( $data, $document ) {
			return $this->get_document_data( $data, $document );
		}, 10, 2 );
		add_filter( 'elementor/import-export-customization/export/templates_data', [ $this->get_component( 'import_export_export' ), 'add_global_widgets_to_export' ], 10, 3 );
		add_filter( 'elementor/import-export-customization/import/templates_result', [ $this->get_component( 'import_export_import' ), 'add_global_widgets_to_import' ], 10, 4 );
	}
}
