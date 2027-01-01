<?php
namespace Digitalisimo\Elements\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Los ajustes de un documento se combinan, nunca se reemplazan, cuando los escribe una herramienta del MCP. Nada de
 * `elementor/` se edita. Detalle en `docs/ELEMENTS_MCP_CSS.md` («Ajustes del documento»).
 *
 * Causa (núcleo 4.3.5): `Update_Settings_Ability::execute()` (`elementor/update-page-settings`) llama a
 * `$document->save( [ 'settings' => $settings ] )` con lo recibido, y `Document::save_settings()` lo guarda tal cual en
 * `_elementor_page_settings`: lo que no se manda se borra, aunque su esquema diga «merged into existing settings».
 * Con `{"custom_css": "…"}` sobre el kit global, el kit perdía colores, tipografías, `__globals__`, botones,
 * formularios y puntos de corte (`Settings_Layout::before_save()` los recalcula de lo recibido), y `Kit::save()`
 * regeneraba el CSS sin las variables `--e-global-*`: el sitio entero perdía su diseño.
 *
 * Qué hace:
 * - `update-page-settings` (envoltorio de su `execute_callback` con `wp_register_ability_args`): antes de que el núcleo
 *   guarde, combina lo recibido sobre lo guardado de verdad (la meta, sin los valores por defecto de los controles):
 *   cada clave recibida reemplaza a la guardada; `null` la borra; `__globals__` se combina un nivel adentro (un global
 *   con `null` se desvincula y los demás quedan). Así todo el guardado del núcleo (las pestañas del kit, kses, el CSS
 *   del kit, `after_save`) ve el documento completo, como al guardar en el editor, que siempre manda todos los ajustes.
 *   Las pestañas del kit con `on_save` que escriben opciones de WordPress o de WooCommerce (nombre, descripción, logo e
 *   ícono del sitio; páginas de WooCommerce) sólo corren hoy si la petición trae `post_status: publish`, y entonces
 *   leerían los valores guardados en el kit: durante la herramienta esas opciones sólo pueden cambiar si su clave vino
 *   en la petición. La respuesta añade `changed_keys` y `removed_keys` (lo que de verdad cambió en la meta) y
 *   `post_fields` (las claves que van a la entrada: título, estado, plantilla…).
 *   Autoguardados: al guardar los ajustes de una publicada, el núcleo borra su autoguardado más reciente
 *   (`Page\Manager::ajax_before_save_settings()`), que en el MCP guarda los cambios pendientes de `build-composition`
 *   o `manage-elements`; durante la herramienta no se borra ningún autoguardado de ese documento, y cada uno recibe las
 *   claves pedidas y las que cambiaron, porque `publish-document` lo promueve entero y desharía la actualización.
 *   kses: para quien no tiene `unfiltered_html`, el núcleo pasa kses por todos los ajustes dos veces (`Document::save()` y
 *   el `sanitize_callback` de la meta, `Elementor_Post_Meta::sanitize_page_settings()`); lo que la petición deja tal como
 *   estaba se guarda con sus mismos caracteres (ya estaba en ese documento; shield()). Vale para las dos combinaciones, y sólo
 *   para ese documento: otro que se guarde en medio pasa por el saneado de siempre.
 * - Cualquier otra herramienta del MCP (`elementor/…`, `digitalisimo-…`, también por el proxy del editor) que guarde un
 *   documento con `settings` (`manage-component` manda sólo `overridable_props`; al publicar, sólo el estado y el
 *   título, y el núcleo borraba los demás): `elementor/document/save/data` combina esos ajustes sobre los guardados del
 *   documento (o del autoguardado) que se guarda, sin borrar nada.
 * - Las copias de metas entre una entrada y sus revisiones durante una herramienta (`DB::copy_elementor_meta()`: al crear el
 *   autoguardado y al publicarlo): el núcleo entrega el valor sin proteger sus barras y WordPress se las quita
 *   (`content:"\\201C"` quedaba `content:"201C"` con cualquier persona) y, sin `unfiltered_html`, kses lo escapaba otra vez.
 *   El autoguardado recibe lo que dice la entrada tal cual; al publicar, la entrada recibe lo del autoguardado: entero si la
 *   persona tiene HTML libre y, si no, lo que ya estaba publicado igual y lo demás saneado (copied()). Fuera de una
 *   herramienta, el editor copia como siempre.
 * En las dos combinaciones, `overridable_props` y `variants` guardados no se vuelven a mandar si no vienen: son la
 * copia vieja de las metas propias de un componente, y el `after_save` del núcleo las reescribiría con ella.
 */
final class Settings_Merge {
	const ABILITY  = 'elementor/update-page-settings';
	const META_KEY = '_elementor_page_settings';
	const GLOBALS  = '__globals__';
	/** Las listas globales del kit que se combinan fila por fila (`_id`): nunca se borra un color o una letra no enviados. */
	const LISTS    = array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' );
	/** Prefijos de las herramientas del MCP cuyo guardado de documentos se combina. */
	const PREFIXES = array( 'elementor/', 'digitalisimo-' );
	/** Claves que un `after_save` del núcleo copia a metas propias (componentes): sólo viajan si vienen. */
	const SIDE_KEYS = array( 'overridable_props', 'variants' );
	/** La ruta del proxy del editor, que llama a las herramientas sin el `execute_callback` registrado. */
	const PROXY_ROUTE = '/elementor/v1/mcp-proxy';
	/**
	 * Claves que van a la entrada y no a la meta: las del núcleo (`Page\Manager::get_special_settings_names()`) y
	 * `post_name`, el slug, que el núcleo no conoce (lo guardaba como un ajuste más y el slug no cambiaba).
	 */
	const POST_FIELDS = array( 'id', 'post_title', 'post_status', 'template', 'post_excerpt', 'post_featured_image', 'menu_order', 'comment_status', 'post_name' );
	/** El slug: lo aplica este envoltorio con `wp_update_post()` tras el guardado del núcleo. */
	const SLUG = 'post_name';
	/**
	 * Claves del kit cuyo `on_save` escribe fuera del documento (`Settings_Site_Identity`, `Settings_Woocommerce`):
	 * clave => [ 'option' | 'theme_mod', nombre ].
	 */
	const OUTSIDE = array(
		'site_name'                            => array( 'option', 'blogname' ),
		'site_description'                     => array( 'option', 'blogdescription' ),
		'site_favicon'                         => array( 'option', 'site_icon' ),
		'site_logo'                            => array( 'theme_mod', 'custom_logo' ),
		'woocommerce_cart_page_id'             => array( 'option', 'woocommerce_cart_page_id' ),
		'woocommerce_checkout_page_id'         => array( 'option', 'woocommerce_checkout_page_id' ),
		'woocommerce_myaccount_page_id'        => array( 'option', 'woocommerce_myaccount_page_id' ),
		'woocommerce_terms_page_id'            => array( 'option', 'woocommerce_terms_page_id' ),
		'woocommerce_purchase_summary_page_id' => array( 'option', 'elementor_woocommerce_purchase_summary_page_id' ),
		'woocommerce_shop_page_id'             => array( 'option', 'woocommerce_shop_page_id' ),
	);
	const DESCRIPTION = 'Partial update of Elementor document-level settings for a post (page layout, title visibility, background, custom CSS, or the global kit: colors, typography, buttons, forms). Send only the keys to change: every other saved setting is kept. A key set to null is deleted. "__globals__" is merged one level deep: {"__globals__": {"button_text_color": null}} unlinks only that global and keeps the others. The global lists system_colors, custom_colors, system_typography and custom_typography are merged by _id: each row sent updates the row with its _id (or is added), rows not sent are kept, and {"_id": "…", "_remove": true} deletes a custom row. Any other value (a typography group, a background image) replaces that key as a whole. Kit keys that mirror WordPress or WooCommerce options (site_name, site_description, site_logo, site_favicon, woocommerce_*_page_id) only update those options when you send them together with post_status "publish"; otherwise only the kit setting is saved, and other options are never touched. Post fields: post_title, post_status, post_excerpt, menu_order and post_name (the slug; WordPress keeps the old address redirecting to the new one) are applied to the post. The page template (template, e.g. elementor_canvas) only changes when you send it: changing the title, the slug or any setting keeps it. The response lists changed_keys and removed_keys, and post_name with the final slug when you sent one. Ask the user for the URL or post ID. Use get-page-structure when you also need the element tree. Requires permission to edit the target post.';
	const SETTINGS_DESCRIPTION = 'Partial document settings object, merged into the saved settings: keys not sent are kept, a key with null is deleted, "__globals__" is merged one level deep (a global with null is unlinked), and system_colors, custom_colors, system_typography and custom_typography are merged by _id (rows not sent are kept; {"_id": "…", "_remove": true} deletes a custom row). Other values replace their key whole. Schema enforcement is delegated to document->save().';

	/** @var bool */
	private static $initialized = false;

	/** @var string[] Herramientas del MCP en curso (pila). */
	private static $stack = array();

	/** @var array<string, true> Claves que trae la petición de `update-page-settings` en curso. */
	private static $sent = array();

	/** La herramienta que copia el autoguardado a la entrada. */
	const PUBLISH = 'elementor/publish-document';

	/** @var int Petición del proxy del editor en curso (`spl_object_id`), o 0. */
	private static $proxy = 0;

	/** @var bool ¿Esa petición es la de publicar? */
	private static $proxy_publish = false;

	/** @var array{0:int,1:array,2:array}|null El documento, sus ajustes guardados y los combinados del guardado en curso (shield()). */
	private static $shield = null;

	/** @var array{0:string,1:mixed}|null La meta que se está escribiendo tal cual (write_raw()) y su valor. */
	private static $raw = null;

	/** @var int Documento de `update-page-settings` en curso: sus autoguardados no se borran. */
	private static $keep = 0;

	/** Idempotente. */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap_ability' ), PHP_INT_MAX, 2 );
		add_filter( 'elementor/document/save/data', array( __CLASS__, 'complete_settings' ), PHP_INT_MIN, 2 );
		foreach ( array( 'update_post_metadata', 'add_post_metadata' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'before_meta' ), PHP_INT_MAX, 4 );
		}
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'before_rest' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after_rest' ), 10, 3 );
	}

	/**
	 * `rest_request_before_callbacks`: una herramienta por el proxy del editor abre el ámbito (no pasa por el
	 * envoltorio), ligado a esa petición. Cualquier otra petición REST lo cierra: si un `\Error` escapó del proxy sin
	 * pasar por `after_rest`, en un proceso que sigue vivo no queda abierto.
	 */
	public static function before_rest( $response, $handler = null, $request = null ) {
		self::$proxy         = self::is_proxy( $request ) ? spl_object_id( $request ) : 0;
		self::$proxy_publish = self::$proxy && method_exists( $request, 'get_param' ) && false !== strpos( (string) $request->get_param( 'tool' ), 'publish-document' );
		self::unshield();
		return $response;
	}

	/** `rest_request_after_callbacks`: lo cierra. */
	public static function after_rest( $response = null, $handler = null, $request = null ) {
		self::$proxy         = 0;
		self::$proxy_publish = false;
		self::unshield();
		return $response;
	}

	/** `wp_register_ability_args`: envuelve `update-page-settings` y abre el ámbito de las demás herramientas del MCP. */
	public static function wrap_ability( $args, $name = '' ) {
		if ( ! is_string( $name ) || ! self::is_mcp_ability( $name ) || ! is_array( $args ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$inner = $args['execute_callback'];
		if ( self::ABILITY === $name ) {
			$args                     = self::describe( $args );
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				return self::update_settings( $inner, $params );
			};
			return $args;
		}
		$args['execute_callback'] = static function ( ...$params ) use ( $inner, $name ) {
			self::$stack[] = $name;
			try {
				return call_user_func_array( $inner, $params );
			} finally {
				array_pop( self::$stack );
				self::unshield();
			}
		};
		return $args;
	}

	/** La descripción y el esquema dicen cómo se combina, cómo se borra y qué devuelve. */
	public static function describe( array $args ): array {
		$args['description'] = self::DESCRIPTION;
		if ( isset( $args['input_schema']['properties']['settings'] ) && is_array( $args['input_schema']['properties']['settings'] ) ) {
			$args['input_schema']['properties']['settings']['description'] = self::SETTINGS_DESCRIPTION;
		}
		if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
			$list = array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			);
			$args['output_schema']['properties']['changed_keys'] = $list + array( 'description' => 'Saved settings that changed (added, changed or deleted); a global as "__globals__.<key>".' );
			$args['output_schema']['properties']['removed_keys'] = $list + array( 'description' => 'Saved settings that were deleted.' );
			$args['output_schema']['properties']['post_fields']  = $list + array( 'description' => 'Keys applied to the post itself (title, status, template…), not saved as settings.' );
		}
		return $args;
	}

	/**
	 * El `execute_callback` de `update-page-settings`: combina, guarda con el núcleo, protege las opciones de fuera e
	 * informa. Lo que no es una petición válida sobre un documento editable va al núcleo tal cual (sus errores).
	 */
	public static function update_settings( callable $inner, array $params ) {
		$input    = $params[0] ?? array();
		$document = self::document( $input );
		if ( null === $document ) {
			return call_user_func_array( $inner, $params );
		}
		$id      = (int) $document->get_post()->ID;
		$changes = $input['settings'];
		if ( array() === $changes ) {
			// Nada que cambiar: el núcleo no guarda unos ajustes vacíos; no se vuelve a guardar todo.
			$result = call_user_func_array( $inner, $params );
			return self::succeeded( $result ) ? $result + array( 'changed_keys' => array(), 'removed_keys' => array(), 'post_fields' => array() ) : $result;
		}
		$slug = null;
		if ( array_key_exists( self::SLUG, $changes ) ) {
			// Un slug numérico (2026) llega como número en el JSON: vale igual que su texto.
			$raw  = $changes[ self::SLUG ];
			$slug = ( is_string( $raw ) || is_int( $raw ) ) && function_exists( 'sanitize_title' ) ? sanitize_title( (string) $raw ) : '';
			if ( '' === $slug ) {
				return new \WP_Error( 'invalid_post_name', 'post_name must be a non-empty slug (letters, numbers and hyphens).', array( 'status' => 400 ) );
			}
		}
		$bad = self::invalid_lists( $changes );
		if ( '' !== $bad ) {
			return new \WP_Error( 'invalid_global_list', $bad, array( 'status' => 400 ) );
		}
		$before = self::stored( $id );
		$merged = self::merge( self::without_side_keys( self::own( $before ), $changes ), $changes, true );
		// El slug no es un ajuste del documento: no llega a la meta.
		unset( $merged[ self::SLUG ] );

		$params[0]             = $input;
		$params[0]['settings'] = $merged;
		self::$sent            = array_fill_keys( array_map( 'strval', array_keys( $changes ) ), true );
		self::$stack[]         = self::ABILITY;
		self::$keep            = $id;
		self::guard( true );
		self::shield( $id, $before, $merged );
		try {
			$result = call_user_func_array( $inner, $params );
			if ( self::succeeded( $result ) && array() === self::own( $merged ) && array() !== $before ) {
				// Se borró la última clave: el núcleo no guarda unos ajustes vacíos (`! empty( $data['settings'] )`).
				delete_metadata( 'post', $id, self::META_KEY );
			}
		} finally {
			self::unshield();
			self::guard( false );
			self::$keep = 0;
			array_pop( self::$stack );
			self::$sent = array();
		}
		if ( ! self::succeeded( $result ) ) {
			return $result;
		}
		$slug_error = null;
		if ( null !== $slug ) {
			// Sólo el slug. `page_template` en null, como la REST de WordPress: `wp_update_post()` no revalida ni reescribe la
			// plantilla (una que el tema ya no ofrece daría `invalid_page_template`).
			$updated = wp_update_post( array( 'ID' => $id, 'post_name' => $slug, 'page_template' => null ), true );
			if ( is_wp_error( $updated ) || ! $updated ) {
				$slug_error = is_wp_error( $updated ) ? $updated : null;
			} else {
				$result['post_name'] = (string) get_post_field( 'post_name', $id, 'raw' );
			}
		}
		$after = self::stored( $id );
		// Las copias de metas propias que no vinieron se dejan de guardar sin perder nada: no se informan.
		list( $changed, $removed ) = self::diff( self::without_side_keys( $before, $changes ), $after );
		self::sync_autosaves( $id, $after, array_unique( array_merge( $changed, self::paths( $changes ) ) ) );
		$result['changed_keys'] = $changed;
		$result['removed_keys'] = $removed;
		$result['post_fields']  = array_values( array_intersect( self::POST_FIELDS, array_map( 'strval', array_keys( $changes ) ) ) );
		if ( null !== $slug && ! isset( $result['post_name'] ) ) {
			// Los ajustes ya se guardaron: se dice claro qué pasó y qué no, con lo que sí cambió.
			$why = $slug_error && method_exists( $slug_error, 'get_error_message' ) ? (string) $slug_error->get_error_message() : 'WordPress no lo aceptó';
			return new \WP_Error(
				'post_name_not_changed',
				'Ajustes guardados; el slug no se pudo cambiar: ' . ( '' !== $why ? $why : 'WordPress no lo aceptó' ),
				array(
					'status'         => 500,
					'settings_saved' => true,
					'changed_keys'   => $result['changed_keys'],
					'removed_keys'   => $result['removed_keys'],
					'post_name'      => (string) get_post_field( 'post_name', $id, 'raw' ),
				)
			);
		}
		return $result;
	}

	/**
	 * `elementor/document/save/data` (la primera): dentro de otra herramienta del MCP, unos `settings` parciales se
	 * combinan sobre los guardados del documento que se guarda (sin borrar nada: `null` se guarda como `null`).
	 */
	public static function complete_settings( $data, $document = null ) {
		if ( ( ! self::$stack && ! self::$proxy ) || ( self::$stack && self::ABILITY === end( self::$stack ) ) ) {
			return $data;
		}
		if ( ! is_array( $data ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) || ! is_object( $document ) || ! method_exists( $document, 'get_post' ) ) {
			return $data;
		}
		$post = $document->get_post();
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $data;
		}
		$stored = self::stored( (int) $post->ID );
		if ( $stored ) {
			$data['settings'] = self::merge( self::without_side_keys( self::own( $stored ), $data['settings'] ), $data['settings'], false );
			self::shield( (int) $post->ID, $stored, $data['settings'] );
		}
		return $data;
	}

	/**
	 * Combina `$changes` sobre `$stored`: cada clave reemplaza a la guardada; con `$nulls`, `null` la borra;
	 * `__globals__` se combina un nivel adentro (y se quita si queda vacío); las listas globales del kit (LISTS) se
	 * combinan por `_id`: una fila enviada actualiza (o se agrega) la suya, las no enviadas quedan y
	 * `{"_id": …, "_remove": true}` quita una fila propia (`custom_*`; las del sistema no se quitan). Revisión del
	 * 2026-12-04: «cambia el primario» con la lista de un solo color borraba los demás colores del sitio.
	 */
	public static function merge( array $stored, array $changes, bool $nulls = true ): array {
		foreach ( $changes as $key => $value ) {
			if ( null === $value && $nulls ) {
				unset( $stored[ $key ] );
				continue;
			}
			if ( self::GLOBALS === (string) $key && is_array( $value ) ) {
				$globals = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
				foreach ( $value as $name => $link ) {
					if ( null === $link && $nulls ) {
						unset( $globals[ $name ] );
					} else {
						$globals[ $name ] = $link;
					}
				}
				if ( $globals ) {
					$stored[ $key ] = $globals;
				} else {
					unset( $stored[ $key ] );
				}
				continue;
			}
			if ( in_array( (string) $key, self::LISTS, true ) ) {
				// Una lista global nunca se reemplaza entera por mandar una parcial: se combina por _id; lo que no se
				// puede combinar (una fila del sistema sin _id, algo que no es una lista) deja la lista como estaba. Un
				// kit que nunca guardó su lista combina contra la que pinta (los valores por omisión del kit).
				$rows = self::normalize_rows( (string) $key, $value );
				if ( null !== $rows && $rows ) { // Una lista vacía no cambia nada (tampoco escribe los valores por omisión).
					$base           = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : self::default_list( (string) $key );
					$stored[ $key ] = self::merge_rows( $base, $rows, 0 === strpos( (string) $key, 'custom_' ) );
				}
				continue;
			}
			$stored[ $key ] = $value;
		}
		return $stored;
	}

	/**
	 * Las filas de una lista global listas para combinar, o null si no se pueden combinar sin borrar nada:
	 * - `{"primary": "#C8102E"}` (un color por papel) en `system_colors` o `custom_colors` se toma como filas por _id;
	 * - en `custom_*`, una fila sin `_id` se agrega con un id nuevo;
	 * - en `system_*`, una fila sin `_id` no se acepta (invalid_lists() lo explica) y la lista queda como estaba.
	 */
	private static function normalize_rows( string $key, $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$custom = 0 === strpos( $key, 'custom_' );
		$out    = array();
		foreach ( $value as $k => $row ) {
			if ( is_string( $k ) && is_scalar( $row ) && in_array( $key, array( 'system_colors', 'custom_colors' ), true ) ) {
				$row = array( '_id' => $k, 'color' => (string) $row );
			}
			if ( ! is_array( $row ) ) {
				return null;
			}
			if ( ! isset( $row['_id'] ) || ! is_scalar( $row['_id'] ) || '' === (string) $row['_id'] ) {
				if ( ! $custom ) {
					return null;
				}
				$row = array( '_id' => self::new_id() ) + $row;
			}
			$out[] = $row;
		}
		return $out;
	}

	/** Los valores por omisión del kit (lo que pinta un kit que nunca guardó la lista). */
	const DEFAULT_LISTS = array(
		'system_colors'     => array(
			array( '_id' => 'primary', 'title' => 'Primary', 'color' => '#6EC1E4' ),
			array( '_id' => 'secondary', 'title' => 'Secondary', 'color' => '#54595F' ),
			array( '_id' => 'text', 'title' => 'Text', 'color' => '#7A7A7A' ),
			array( '_id' => 'accent', 'title' => 'Accent', 'color' => '#61CE70' ),
		),
		'system_typography' => array(
			array( '_id' => 'primary', 'title' => 'Primary', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto', 'typography_font_weight' => '600' ),
			array( '_id' => 'secondary', 'title' => 'Secondary', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto Slab', 'typography_font_weight' => '400' ),
			array( '_id' => 'text', 'title' => 'Text', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto', 'typography_font_weight' => '400' ),
			array( '_id' => 'accent', 'title' => 'Accent', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto', 'typography_font_weight' => '500' ),
		),
	);

	/**
	 * La lista que pinta un kit que nunca la guardó: la del kit activo por su API (sus valores por omisión) o, sin ella,
	 * los de fábrica. Las listas propias (`custom_*`) empiezan vacías.
	 */
	private static function default_list( string $key ): array {
		if ( 0 === strpos( $key, 'custom_' ) ) {
			return array();
		}
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->kits_manager ) ) {
			try {
				$kit  = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
				$list = $kit && method_exists( $kit, 'get_settings' ) ? $kit->get_settings( $key ) : null;
				if ( is_array( $list ) && $list && self::rows_with_id( $list ) ) {
					return array_values( $list );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return self::DEFAULT_LISTS[ $key ] ?? array();
	}

	private static function rows_with_id( array $list ): bool {
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) || empty( $row['_id'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Un id corto como los del constructor (7 caracteres hexadecimales). */
	private static function new_id(): string {
		return substr( md5( uniqid( '', true ) . ( function_exists( 'wp_rand' ) ? wp_rand() : mt_rand() ) ), 0, 7 );
	}

	/** Por qué no se pueden guardar unas listas globales (vacío si se puede): filas del sistema sin _id. */
	public static function invalid_lists( array $changes ): string {
		foreach ( array( 'system_colors', 'system_typography' ) as $key ) {
			if ( array_key_exists( $key, $changes ) && null !== $changes[ $key ] && null === self::normalize_rows( $key, $changes[ $key ] ) ) {
				return $key . ': every row must keep its _id (primary, secondary, text or accent). Send only the rows to change, each with its _id; nothing was saved.';
			}
		}
		return '';
	}

	/** Combina filas por `_id`: actualiza las que vienen, agrega las nuevas, quita las propias con `_remove`. */
	private static function merge_rows( array $stored, array $rows, bool $removable ): array {
		$out = array_values( $stored );
		foreach ( $rows as $row ) {
			$id    = (string) $row['_id'];
			$found = false;
			foreach ( $out as $i => $old ) {
				if ( is_array( $old ) && (string) ( $old['_id'] ?? '' ) === $id ) {
					$found = true;
					if ( ! empty( $row['_remove'] ) ) {
						if ( $removable ) {
							unset( $out[ $i ] );
						}
					} else {
						$out[ $i ] = array_merge( $old, $row );
					}
				}
			}
			if ( ! $found && empty( $row['_remove'] ) ) {
				$out[] = $row;
			}
		}
		return array_values( $out );
	}

	/**
	 * Lo que cambió entre dos lecturas de la meta: [ cambiadas, borradas ], cada global de `__globals__` como
	 * `__globals__.<clave>`.
	 */
	public static function diff( array $before, array $after ): array {
		$changed = array();
		$removed = array();
		$keys    = array_unique( array_merge( array_map( 'strval', array_keys( $before ) ), array_map( 'strval', array_keys( $after ) ) ) );
		foreach ( $keys as $key ) {
			$had = array_key_exists( $key, $before );
			$has = array_key_exists( $key, $after );
			if ( self::GLOBALS === $key && ( ! $had || is_array( $before[ $key ] ) ) && ( ! $has || is_array( $after[ $key ] ) ) ) {
				list( $sub_changed, $sub_removed ) = self::diff( $had ? $before[ $key ] : array(), $has ? $after[ $key ] : array() );
				foreach ( $sub_changed as $sub ) {
					$changed[] = $key . '.' . $sub;
				}
				foreach ( $sub_removed as $sub ) {
					$removed[] = $key . '.' . $sub;
				}
				continue;
			}
			if ( $had !== $has || ( $had && $before[ $key ] !== $after[ $key ] ) ) {
				$changed[] = $key;
				if ( ! $has ) {
					$removed[] = $key;
				}
			}
		}
		return array( $changed, $removed );
	}

	/** Los ajustes guardados de verdad de una entrada (o revisión): la meta, sin valores por defecto. */
	public static function stored( int $id ): array {
		$value = get_metadata( 'post', $id, self::META_KEY, true );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * `pre_update_option_<opción>` y `pre_set_theme_mod_<nombre>` durante `update-page-settings`: la opción de una clave
	 * del kit que no vino en la petición conserva su valor.
	 */
	public static function keep_outside( $value, $old_value = null ) {
		return $old_value;
	}

	/**
	 * `pre_delete_post` durante `update-page-settings`: ningún autoguardado del documento se borra (el núcleo borra el
	 * más reciente al guardar los ajustes de una publicada, con los cambios pendientes del MCP dentro).
	 */
	public static function keep_autosave( $delete, $post = null ) {
		if ( self::$keep && is_object( $post ) && 'revision' === ( $post->post_type ?? '' ) && self::$keep === (int) ( $post->post_parent ?? 0 )
			&& false !== strpos( (string) ( $post->post_name ?? '' ), '-autosave-v' ) ) {
			return false;
		}
		return $delete;
	}

	/** Para las pruebas: vuelve al estado anterior a `init()`. */
	public static function reset(): void {
		self::$initialized = false;
		self::$stack       = array();
		self::$sent        = array();
		self::$keep        = 0;
		self::$proxy       = 0;
		self::unshield();
		self::$proxy_publish = false;
		self::$raw           = null;
	}

	/** Para las pruebas. */
	public static function state(): array {
		return array(
			'stack' => self::$stack,
			'proxy' => self::$proxy,
			'sent'  => array_keys( self::$sent ),
		);
	}

	/** El documento de una petición válida que quien llama puede editar; si no, `null` (el núcleo responde). */
	private static function document( $input ) {
		if ( ! is_array( $input ) || empty( $input['post_id'] ) || ! isset( $input['settings'] ) || ! is_array( $input['settings'] ) ) {
			return null;
		}
		if ( ! class_exists( 'Elementor\\Plugin', false ) || ! isset( \Elementor\Plugin::$instance->documents ) ) {
			return null;
		}
		$document = \Elementor\Plugin::$instance->documents->get( absint( $input['post_id'] ) );
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_post' ) || ! is_object( $document->get_post() ) ) {
			return null;
		}
		if ( method_exists( $document, 'is_editable_by_current_user' ) && ! $document->is_editable_by_current_user() ) {
			return null;
		}
		return $document;
	}

	/**
	 * Lo que queda en la meta (sin las claves de la entrada). También se aplica a lo guardado antes de combinar: una
	 * meta escrita a mano o copiada de otro sitio con `post_status`, `post_title` o `template` no se vuelve a aplicar a
	 * la entrada en cada llamada (despublicaría la página o le cambiaría el título).
	 */
	private static function own( array $settings ): array {
		return array_diff_key( $settings, array_flip( self::POST_FIELDS ) );
	}

	private static function succeeded( $result ): bool {
		return is_array( $result ) && ! empty( $result['success'] );
	}

	/** Pone o quita la protección de las opciones de fuera de las claves que no vinieron. */
	private static function guard( bool $on ): void {
		if ( $on ) {
			add_filter( 'pre_delete_post', array( __CLASS__, 'keep_autosave' ), PHP_INT_MAX, 2 );
		} else {
			remove_filter( 'pre_delete_post', array( __CLASS__, 'keep_autosave' ), PHP_INT_MAX );
		}
		foreach ( self::OUTSIDE as $key => $target ) {
			if ( $on && isset( self::$sent[ $key ] ) ) {
				continue;
			}
			$hook = 'option' === $target[0] ? 'pre_update_option_' . $target[1] : 'pre_set_theme_mod_' . $target[1];
			if ( $on ) {
				add_filter( $hook, array( __CLASS__, 'keep_outside' ), PHP_INT_MAX, 2 );
			} else {
				remove_filter( $hook, array( __CLASS__, 'keep_outside' ), PHP_INT_MAX );
			}
		}
	}

	/** Lo guardado sin las copias de metas propias (`SIDE_KEYS`) que la petición no trae. */
	private static function without_side_keys( array $stored, array $changes ): array {
		foreach ( self::SIDE_KEYS as $key ) {
			if ( ! array_key_exists( $key, $changes ) ) {
				unset( $stored[ $key ] );
			}
		}
		return $stored;
	}

	/** Las rutas que pide la petición (sin las claves de la entrada), un global como `__globals__.<clave>`. */
	private static function paths( array $changes ): array {
		$paths = array();
		foreach ( $changes as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, self::POST_FIELDS, true ) ) {
				continue;
			}
			if ( self::GLOBALS === $key && is_array( $value ) ) {
				foreach ( array_keys( $value ) as $name ) {
					$paths[] = $key . '.' . $name;
				}
				continue;
			}
			$paths[] = $key;
		}
		return $paths;
	}

	/**
	 * Para quien no tiene `unfiltered_html`: mientras se guardan los ajustes de ese documento, lo que la petición deja tal como
	 * estaba conserva sus caracteres (kses volvía `a > b` en `a &gt; b` en el CSS que escribió alguien con permiso). Lo hace
	 * before_meta() al escribir la meta de ESE documento: devolverlo con otro `update_metadata()` lo volvía a pasar por kses, y el
	 * CSS del kit ya se había generado con lo dañado; en el saneado no se sabe de qué documento es.
	 */
	private static function shield( int $id, array $before, array $merged ): void {
		self::unshield();
		if ( array() !== $before && self::restricted() ) {
			self::$shield = array( $id, $before, $merged );
		}
	}

	private static function unshield(): void {
		self::$shield = null;
	}

	/** ¿A quien llama se le sanean los ajustes? */
	private static function restricted(): bool {
		return ! current_user_can( 'unfiltered_html' ) && class_exists( 'Elementor\\Utils', false ) && method_exists( 'Elementor\\Utils', 'kses_post_deep' );
	}

	/**
	 * `update_post_metadata` / `add_post_metadata` (con el valor ya saneado): durante una herramienta del MCP, los ajustes que
	 * protege shield() y las copias entre una entrada y sus revisiones se escriben como deben quedar; lo demás, como siempre.
	 */
	public static function before_meta( $check, $object_id = 0, $meta_key = '', $value = null ) {
		if ( null !== $check || ( ! self::$stack && ! self::$proxy ) || null !== self::$raw || ! is_string( $meta_key ) || 0 !== strpos( $meta_key, '_elementor' ) || self::DATA_KEY === $meta_key ) {
			return $check;
		}
		$id = (int) $object_id;
		if ( self::$shield && self::$shield[0] === $id && self::META_KEY === $meta_key ) {
			$final = is_array( $value ) ? self::raw_entries( self::$shield[1], self::$shield[2], $value ) : $value;
		} else {
			$final = self::copied( $id, $meta_key, $value );
		}
		if ( $final === $value ) {
			return $check;
		}
		self::write_raw( $id, $meta_key, $final );
		return true;
	}

	/** El diseño lo copia bien el núcleo (protege sus barras). */
	const DATA_KEY = '_elementor_data';

	/** Si eso es lo que queda de copiar la meta de la entrada a una revisión suya (o, al publicar, del autoguardado a la entrada), cómo debe quedar. */
	private static function copied( int $id, string $key, $value ) {
		$parent  = function_exists( 'wp_is_post_revision' ) ? (int) wp_is_post_revision( $id ) : 0;
		$publish = ! $parent && ( self::$stack ? in_array( self::PUBLISH, self::$stack, true ) : self::$proxy_publish );
		$auto    = $publish ? wp_get_post_autosave( $id, get_current_user_id() ) : false;
		$from    = $parent ? $parent : ( $auto ? (int) $auto->ID : 0 );
		$source  = $from ? get_metadata( 'post', $from, $key, true ) : null;
		if ( null === $source || '' === $source || array() === $source || $source === $value ) {
			return $value;
		}
		$clean = function ( $one ) use ( $key, $id ) { return sanitize_meta( $key, $one, 'post', (string) get_post_type( $id ) ); };
		if ( $value !== $clean( wp_unslash( $source ) ) ) {
			return $value; // No es esa copia.
		}
		if ( $parent ) {
			return $source;
		}
		$now = $clean( $source );
		return self::META_KEY === $key && is_array( $source ) && is_array( $now ) && self::restricted() ? self::raw_entries( self::stored( $id ), $source, $now, true, true ) : $now;
	}

	/** Escribe esa meta con esos caracteres exactos: ya pasó por su saneado, y WordPress la pasaría otra vez. */
	private static function write_raw( int $id, string $key, $value ): void {
		// WordPress usa el del tipo de contenido si lo hay, y si no, el general.
		$hook = 'sanitize_post_meta_' . $key;
		$type = (string) get_post_type( $id );
		if ( '' !== $type && has_filter( $hook . '_for_' . $type ) ) {
			$hook .= '_for_' . $type;
		}
		self::$raw = array( $key, $value );
		$once      = static function () use ( $value, $hook, &$once ) {
			remove_filter( $hook, $once, PHP_INT_MAX ); // Una vez: lo que otro guarde en medio se sanea como siempre.
			return $value;
		};
		add_filter( $hook, $once, PHP_INT_MAX );
		try {
			// Sin fila, `update_metadata()` llama a `add_metadata()` y sanea dos veces.
			if ( metadata_exists( 'post', $id, $key ) ) {
				update_metadata( 'post', $id, $key, wp_slash( $value ) );
			} else {
				add_metadata( 'post', $id, $key, wp_slash( $value ), true );
			}
		} finally {
			remove_filter( $hook, $once, PHP_INT_MAX );
			self::$raw = null;
		}
	}

	/** De cada entrada de `$now`: la de `$was` si en `$want` es la misma y sólo la cambió kses; un nivel adentro en los globales y, por `_id`, en las listas del kit.
	 * Con `$copied`, `$want` es una copia que pudo pasar ya por kses: lo que sea igual a lo de `$was` saneado tampoco cambió. */
	private static function raw_entries( array $was, array $want, array $now, bool $top = true, bool $copied = false ): array {
		foreach ( $was as $key => $old ) {
			if ( ! array_key_exists( $key, $want ) || ! array_key_exists( $key, $now ) || $now[ $key ] === $old ) {
				continue;
			}
			if ( $want[ $key ] === $old || ( $copied && self::is_washed( $old, $want[ $key ] ) ) ) {
				$clean = \Elementor\Utils::kses_post_deep( $old );
				if ( $want[ $key ] !== $old || $now[ $key ] === $clean || \Elementor\Utils::kses_post_deep( $clean ) === $now[ $key ] ) {
					$now[ $key ] = $old;
				}
			} elseif ( $top && is_array( $old ) && is_array( $want[ $key ] ) && is_array( $now[ $key ] ) ) {
				if ( self::GLOBALS === (string) $key ) {
					$now[ $key ] = self::raw_entries( $old, $want[ $key ], $now[ $key ], false, $copied );
				} elseif ( in_array( (string) $key, self::LISTS, true ) && self::rows_with_id( $old ) && self::rows_with_id( $want[ $key ] ) && self::rows_with_id( $now[ $key ] ) ) {
					$now[ $key ] = array_values( self::raw_entries( self::by_id( $old ), self::by_id( $want[ $key ] ), self::by_id( $now[ $key ] ), false, $copied ) );
				}
			}
		}
		return $now;
	}

	/** ¿Eso es lo mismo, pero pasado por kses (y quizá sin sus barras)? */
	private static function is_washed( $old, $copy ): bool {
		foreach ( array( $old, wp_unslash( $old ) ) as $one ) {
			$clean = \Elementor\Utils::kses_post_deep( $one );
			if ( $clean !== $one && ( $copy === $clean || $copy === \Elementor\Utils::kses_post_deep( $clean ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Las filas de una lista por su `_id` y, si se repite, la cuenta: ninguna se pierde. */
	private static function by_id( array $rows ): array {
		$out  = array();
		$seen = array();
		foreach ( $rows as $row ) {
			$id          = (string) $row['_id'];
			$seen[ $id ] = ( $seen[ $id ] ?? 0 ) + 1;

			$out[ $id . '#' . $seen[ $id ] ] = $row;
		}
		return $out;
	}

	/**
	 * Cada autoguardado del documento (`publish-document` promueve entero el de quien llama) recibe las rutas pedidas y
	 * las que cambiaron, con su valor final; lo demás de ese autoguardado queda como estaba.
	 */
	private static function sync_autosaves( int $id, array $after, array $paths ): void {
		if ( ! function_exists( 'get_posts' ) ) {
			return;
		}
		// Los autoguardados de una entrada se llaman todos `<id>-autosave-v1` (uno por usuario).
		$autosaves = get_posts(
			array(
				'post_type'        => 'revision',
				'post_status'      => 'inherit',
				'post_parent'      => $id,
				'name'             => $id . '-autosave-v1',
				'posts_per_page'   => -1,
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		foreach ( (array) $autosaves as $revision ) {
			if ( ! is_object( $revision ) || empty( $revision->ID ) || (int) $revision->post_parent !== $id ) {
				continue;
			}
			self::newer_than_post( $id, (int) $revision->ID );
			if ( ! $paths ) {
				continue;
			}
			$pending = self::stored( (int) $revision->ID );
			foreach ( $paths as $path ) {
				$parts = explode( '.', $path, 2 );
				if ( 2 === count( $parts ) && self::GLOBALS === $parts[0] ) {
					$globals = isset( $pending[ self::GLOBALS ] ) && is_array( $pending[ self::GLOBALS ] ) ? $pending[ self::GLOBALS ] : array();
					if ( isset( $after[ self::GLOBALS ] ) && is_array( $after[ self::GLOBALS ] ) && array_key_exists( $parts[1], $after[ self::GLOBALS ] ) ) {
						$globals[ $parts[1] ] = $after[ self::GLOBALS ][ $parts[1] ];
					} else {
						unset( $globals[ $parts[1] ] );
					}
					if ( $globals ) {
						$pending[ self::GLOBALS ] = $globals;
					} else {
						unset( $pending[ self::GLOBALS ] );
					}
				} elseif ( array_key_exists( $path, $after ) ) {
					$pending[ $path ] = $after[ $path ];
				} else {
					unset( $pending[ $path ] );
				}
			}
			if ( $pending ) {
				update_metadata( 'post', (int) $revision->ID, self::META_KEY, wp_slash( $pending ) );
			} else {
				delete_metadata( 'post', (int) $revision->ID, self::META_KEY );
			}
		}
	}

	/**
	 * El guardado de los ajustes actualizó la fecha de la entrada (`wp_update_post()`): el autoguardado conservado pasa a
	 * ser un segundo más nuevo, o el editor (`Document::get_newer_autosave()`) y la publicación de componentes dejarían
	 * de verlo como cambios pendientes.
	 */
	private static function newer_than_post( int $id, int $autosave ): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! function_exists( 'get_post' ) ) {
			return;
		}
		clean_post_cache( $id );
		$post = get_post( $id );
		$auto = get_post( $autosave );
		if ( ! $post || ! $auto ) {
			return;
		}
		$main = strtotime( $post->post_modified_gmt . ' UTC' );
		if ( ! $main || strtotime( $auto->post_modified_gmt . ' UTC' ) > $main ) {
			return;
		}
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => gmdate( 'Y-m-d H:i:s', strtotime( $post->post_modified . ' UTC' ) + 1 ),
				'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $main + 1 ),
			),
			array( 'ID' => $autosave )
		);
		clean_post_cache( $autosave );
	}

	private static function is_proxy( $request ): bool {
		return is_object( $request ) && method_exists( $request, 'get_route' ) && self::PROXY_ROUTE === $request->get_route()
			&& ( ! method_exists( $request, 'get_method' ) || 'POST' === $request->get_method() );
	}

	private static function is_mcp_ability( string $name ): bool {
		foreach ( self::PREFIXES as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
