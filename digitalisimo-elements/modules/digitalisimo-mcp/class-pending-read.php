<?php
namespace Digitalisimo\Elements\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * `elementor/get-page-structure` lee el mismo documento que editan `build-composition` y `manage-elements`. Nada de
 * `elementor/` se edita. Detalle en `docs/ELEMENTS_MCP_CSS.md` («Lectura de los cambios pendientes»).
 *
 * Causa (núcleo 4.3.5): las herramientas que escriben toman el documento con
 * `Documents_Manager::get_doc_or_auto_save( $post_id, get_current_user_id() )` (`build-composition-ability.php`
 * `resolve_document()`, `manage-elements-ability.php` al cargar el árbol): el autoguardado de la persona si es más nuevo
 * que la entrada (`Utils::get_post_autosave()`). Y guardan con `Document_Mutator::save_as_draft( …, true )`, que en una
 * entrada publicada o privada escribe en ese autoguardado (`resolve_autosave_target()`; `publish-document` lo promueve
 * después). Pero `get-page-structure` lee `Documents_Manager::get( $post_id )->get_elements_data()`
 * (`get-structure-ability.php`, `get_editable_document()`): siempre la `_elementor_data` de la entrada. En una página
 * publicada, los ids que acaba de devolver `build-composition` (y que `manage-elements` mueve sin error) no existen
 * para `get-page-structure` («Element not found in this document.») hasta publicar. Caso real de un Asistente
 * (2026-12-08): `build-composition` devolvió sus `root_element_ids`, `manage-elements` movió uno dentro de otro
 * contenedor (ok) y, segundos después, `get-page-structure` con esos ids dio «Elemento no encontrado».
 * Además `build-composition` responde con `version` = `post_modified_gmt` de la entrada (`build_response()`), que no
 * cambió, mientras `manage-elements` da la del documento guardado (el autoguardado): dos `version` distintas para la
 * misma página, la de `build-composition` vieja.
 *
 * Qué hace (envoltorio de su `execute_callback` con `wp_register_ability_args`, y el proxy del editor por su ruta REST):
 * - `get-page-structure`: mientras corre, si la persona tiene un autoguardado más nuevo de esa entrada (la misma regla
 *   de las que escriben, `Utils::get_post_autosave()`), la `_elementor_data` de la entrada se lee del autoguardado
 *   (filtro `get_post_metadata` sólo para esa entrada y esa clave). La respuesta añade `pending_changes: true` y
 *   `pending_note`, un texto corto en español para el modelo (en una publicada o privada, que lo que ven los
 *   visitantes es la versión publicada y que se publica con `publish-document`; en un borrador con un autoguardado
 *   más nuevo, que la lectura es ese autoguardado). Los dos caben en los 600 bytes que el recorte del Asistente
 *   (`Digitalisimo_AI_Assistant_Tools::tree_data()` de IA Tools) conserva junto al árbol.
 *   Sin autoguardado más nuevo (un borrador, una publicada sin cambios del MCP) nada cambia.
 * - `build-composition`: si el cambio quedó en el autoguardado, `version` es la del autoguardado, como la de
 *   `manage-elements`. Sólo por el envoltorio registrado (MCP, Asistente, Abilities API): por el proxy del editor
 *   (`execute_guarded()` directo, sin `execute_callback`) la `version` de `build-composition` no se corrige; la
 *   lectura de `get-page-structure` sí.
 */
final class Pending_Read {
	const READ      = 'elementor/get-page-structure';
	const BUILD     = 'elementor/build-composition';
	const META_KEY  = '_elementor_data';
	const UTILS     = 'Elementor\\Utils';
	/** La ruta del proxy del editor (llama a las herramientas sin el `execute_callback` registrado) y su nombre ahí. */
	const PROXY_ROUTE = '/elementor/v1/mcp-proxy';
	const PROXY_TOOL  = 'get-page-structure';
	const FLAG        = 'pending_changes';
	const FLAG_SCHEMA = array(
		'type'        => 'boolean',
		'description' => 'Present (true) when the tree was read from your autosave of this post because it is newer than the saved post: a published or private page with changes from build-composition or manage-elements that are not live yet, or a draft with a newer autosave. build-composition and manage-elements edit this same tree, so the element ids they return are in it; publish-document publishes it.',
	);
	const NOTE_KEY    = 'pending_note';
	const NOTE_SCHEMA = array(
		'type'        => 'string',
		'description' => 'Present with pending_changes: a short note (Spanish) on what the tree shows and how to publish it.',
	);
	/** El texto para el modelo cuando la entrada está publicada o privada. */
	const NOTE_LIVE   = 'Esto incluye cambios guardados que todavía no están publicados; lo que ven los visitantes es la versión publicada. Para que se vean, publícalos con publish-document.';
	/** Y cuando es un borrador (u otro estado) con un autoguardado más nuevo. */
	const NOTE_DRAFT  = 'Esto es el autoguardado más reciente de este borrador, más nuevo que lo guardado en él; build-composition y manage-elements editan esta misma versión.';

	/** @var bool */
	private static $initialized = false;

	/** @var array<int, int> Entrada => autoguardado que se lee en su lugar mientras corre la lectura (pila por entrada). */
	private static $swap = array();

	/** @var array{0:int,1:int,2:int} Lectura abierta por el proxy del editor: petición (`spl_object_id`), entrada y autoguardado. */
	private static $proxy = array( 0, 0, 0 );

	/** Idempotente. */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap_ability' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'before_rest' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after_rest' ), 10, 3 );
	}

	/** `wp_register_ability_args`: envuelve la lectura de estructura y la composición. */
	public static function wrap_ability( $args, $name = '' ) {
		if ( ! is_array( $args ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$inner = $args['execute_callback'];
		if ( self::READ === $name ) {
			if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
				$args['output_schema']['properties'][ self::FLAG ]     = self::FLAG_SCHEMA;
				$args['output_schema']['properties'][ self::NOTE_KEY ] = self::NOTE_SCHEMA;
			}
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				return self::read( $inner, $params );
			};
		} elseif ( self::BUILD === $name ) {
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				return self::build( $inner, $params );
			};
		}
		return $args;
	}

	/** La lectura de estructura, sobre el autoguardado pendiente si lo hay. */
	public static function read( callable $inner, array $params ) {
		$post_id  = self::post_id( $params[0] ?? null );
		$autosave = self::open( $post_id );
		try {
			$result = call_user_func_array( $inner, $params );
		} finally {
			self::close( $post_id, $autosave );
		}
		if ( $autosave > 0 && is_array( $result ) && isset( $result['elements'] ) ) {
			$result = self::mark( $result, $post_id );
		}
		return $result;
	}

	/** La composición: `version` del documento donde quedó el cambio. */
	public static function build( callable $inner, array $params ) {
		$result = call_user_func_array( $inner, $params );
		$input  = $params[0] ?? null;
		if ( ! is_array( $result ) || empty( $result['success'] ) || ! empty( $input['dry_run'] ) ) {
			return $result;
		}
		$autosave = self::autosave( self::post_id( $input ) );
		$post     = $autosave > 0 && function_exists( 'get_post' ) ? get_post( $autosave ) : null;
		if ( $post && ! empty( $post->post_modified_gmt ) ) {
			$result['version'] = (string) $post->post_modified_gmt;
		}
		return $result;
	}

	/** `rest_request_before_callbacks`: `get-page-structure` por el proxy del editor abre la lectura de esa petición. */
	public static function before_rest( $response, $handler = null, $request = null ) {
		self::end_proxy();
		if ( ! self::is_proxy_read( $request ) ) {
			return $response;
		}
		$input   = $request->get_param( 'input' );
		$post_id = self::post_id( $input );
		$auto    = self::open( $post_id );
		if ( $auto > 0 ) {
			self::$proxy = array( spl_object_id( $request ), $post_id, $auto );
		}
		return $response;
	}

	/** `rest_request_after_callbacks`: la cierra y marca la respuesta. */
	public static function after_rest( $response = null, $handler = null, $request = null ) {
		if ( 0 !== self::$proxy[0] && is_object( $request ) && spl_object_id( $request ) === self::$proxy[0] ) {
			if ( is_object( $response ) && method_exists( $response, 'get_data' ) && method_exists( $response, 'set_data' ) ) {
				// El proxy responde `{ data: <resultado>, meta }` (`Response_Builder`).
				$data = $response->get_data();
				if ( is_array( $data ) && isset( $data['data']['elements'] ) && is_array( $data['data'] ) ) {
					$data['data'] = self::mark( $data['data'], self::$proxy[1] );
					$response->set_data( $data );
				}
			}
		}
		self::end_proxy();
		return $response;
	}

	/**
	 * `get_post_metadata`: la `_elementor_data` de una entrada en lectura sale de su autoguardado pendiente (como un
	 * valor de `get_metadata()`: una lista con el valor guardado).
	 */
	public static function swap_meta( $value, $object_id, $meta_key = '', $single = false ) {
		$object_id = (int) $object_id;
		if ( null !== $value || self::META_KEY !== $meta_key || ! isset( self::$swap[ $object_id ] ) ) {
			return $value;
		}
		return array( get_metadata( 'post', self::$swap[ $object_id ], self::META_KEY, true ) );
	}

	/** La marca y el texto para el modelo de una lectura que salió del autoguardado. */
	private static function mark( array $result, int $post_id ): array {
		$status                   = function_exists( 'get_post_status' ) ? (string) get_post_status( $post_id ) : '';
		$result[ self::FLAG ]     = true;
		$result[ self::NOTE_KEY ] = in_array( $status, array( 'publish', 'private' ), true ) ? self::NOTE_LIVE : self::NOTE_DRAFT;
		return $result;
	}

	/** Para las pruebas: lo abierto ahora. */
	public static function state(): array {
		return array(
			'swap'  => self::$swap,
			'proxy' => self::$proxy,
		);
	}

	/** El autoguardado más nuevo de la persona en curso (el que editan las herramientas que escriben), o 0. */
	public static function autosave( int $post_id ): int {
		if ( $post_id <= 0 || ! class_exists( self::UTILS ) || ! method_exists( self::UTILS, 'get_post_autosave' ) || ! function_exists( 'get_current_user_id' ) ) {
			return 0;
		}
		if ( function_exists( 'get_post' ) && ! get_post( $post_id ) ) {
			return 0;
		}
		$user = (int) get_current_user_id();
		if ( $user <= 0 ) {
			return 0;
		}
		$utils = self::UTILS;
		$found = $utils::get_post_autosave( $post_id, $user );
		return is_object( $found ) && ! empty( $found->ID ) ? (int) $found->ID : 0;
	}

	/** Abre la lectura de una entrada; devuelve el autoguardado que se lee en su lugar (0: nada cambia). */
	private static function open( int $post_id ): int {
		$autosave = self::autosave( $post_id );
		if ( $autosave <= 0 || isset( self::$swap[ $post_id ] ) ) {
			return 0;
		}
		self::$swap[ $post_id ] = $autosave;
		if ( 1 === count( self::$swap ) ) {
			add_filter( 'get_post_metadata', array( __CLASS__, 'swap_meta' ), PHP_INT_MAX, 4 );
		}
		return $autosave;
	}

	private static function close( int $post_id, int $autosave ): void {
		if ( $autosave <= 0 ) {
			return;
		}
		unset( self::$swap[ $post_id ] );
		if ( array() === self::$swap ) {
			remove_filter( 'get_post_metadata', array( __CLASS__, 'swap_meta' ), PHP_INT_MAX );
		}
	}

	/** Cierra la lectura del proxy (también si un error la dejó abierta: la siguiente petición REST la cierra). */
	private static function end_proxy(): void {
		if ( 0 === self::$proxy[0] ) {
			return;
		}
		list( , $post_id, $autosave ) = self::$proxy;
		self::$proxy = array( 0, 0, 0 );
		self::close( $post_id, $autosave );
	}

	private static function is_proxy_read( $request ): bool {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! method_exists( $request, 'get_param' ) || self::PROXY_ROUTE !== $request->get_route() ) {
			return false;
		}
		if ( method_exists( $request, 'get_method' ) && 'POST' !== $request->get_method() ) {
			return false;
		}
		$tool = $request->get_param( 'tool' );
		return is_string( $tool ) && self::PROXY_TOOL === $tool;
	}

	private static function post_id( $input ): int {
		return is_array( $input ) && isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
	}
}
