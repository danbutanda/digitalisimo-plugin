<?php
namespace Digitalisimo\Elements\Marca;

defined( 'ABSPATH' ) || exit;

/**
 * Índice REST sin espacios del motor (D-8 de docs/MARCA_PROPIA.md; fase 1 de «eliminar todo rastro», 2026-12-09).
 *
 * Con el núcleo incluido (no con un Elementor original instalado aparte, que manda con su marca), **siempre**, con la
 * marca propia encendida o apagada:
 * - `/wp-json/` no lista los espacios `elementor*` (`elementor/v1`, `elementor-pro/v1`, `elementor-one/v1`,
 *   `elementor_preview_link_v1`…) ni sus rutas, para nadie;
 * - el índice de cada uno de esos espacios (`GET` u `OPTIONS /wp-json/elementor/v1`, en cualquier caja, porque WordPress
 *   empareja las rutas sin distinguir mayúsculas) responde como una ruta que no existe a quien no puede editar
 *   (`edit_posts`): `GET` con `rest_no_route` (404, sin cabecera `Allow`) y `OPTIONS` con lo que WordPress da a un
 *   OPTIONS sin ruta (200, `[]`, sin `Allow`); se corta en `rest_pre_dispatch`, antes de que WordPress
 *   empareje la ruta, eligiendo la ruta como él lo haría. Una ruta real del motor que comparte camino con un índice
 *   sigue su camino;
 * - pedido desde otro índice (`/wp-json/wp/v2?namespace=elementor/v1`), responde como un espacio que no existe
 *   (`rest_invalid_namespace`, 404), por `rest_namespace_index`.
 * - (fase 2 de «eliminar todo rastro») a quien no puede editar, `/wp/v2/types` y `/wp/v2/taxonomies` no listan los tipos
 *   y taxonomías del motor (`elementor_library`…), `/wp/v2/types/<tipo del motor>` responde como un tipo que no existe
 *   (`rest_type_invalid`, 404; el núcleo daba 401) y el índice de cualquier otro espacio (`/wp-json/wp/v2`) no lista sus
 *   rutas (`/wp/v2/elementor_library`…), como `/wp-json/`. Los listados y el índice se filtran sólo en las respuestas
 *   HTTP (`rest_post_dispatch`): una petición interna (`rest_do_request`, la precarga del editor) los ve completos. El
 *   404 del tipo suelto va en `rest_pre_dispatch` y alcanza también a una petición interna hecha sin `edit_posts` (el
 *   núcleo ya le respondía 401). Quien puede editar (el editor, el MCP) ve lo de siempre.
 * Las rutas siguen registradas y responden igual a quien las llama directo con permiso: el editor y la administración
 * usan rutas fijas, nunca las descubren por el índice. La ruta vieja del MCP no se lista nunca (D-7, `Mcp\Legacy_Route`).
 */
final class Rest_Index {
	public static function init(): void {
		add_filter( 'rest_index', array( __CLASS__, 'filter' ), 30 );
		// Después de la traducción de nombres de la capa del editor (prioridad 4) y antes de la respuesta a OPTIONS (10).
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'namespace_index' ), 5, 3 );
		add_filter( 'rest_namespace_index', array( __CLASS__, 'namespace_param' ), 30, 2 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'type_route' ), 5, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'types' ), 10, 3 );
	}

	/** ¿Esta petición la hace alguien que no puede editar, con el núcleo incluido? (el mismo criterio de todo Rest_Index) */
	private static function hidden(): bool {
		return Toggle::bundled() && ! current_user_can( 'edit_posts' );
	}

	/**
	 * `GET /wp/v2/types/<tipo del motor>` a quien no puede editar: lo mismo que un tipo que no existe. Antes que el núcleo
	 * (10), que a quien no administra le responde 401 y así deja ver que el tipo existe. Va en `rest_pre_dispatch`, así
	 * que también responde 404 a una petición interna (`rest_do_request`) hecha sin `edit_posts`.
	 *
	 * @param mixed $result
	 * @param mixed $server
	 * @param mixed $request
	 * @return mixed
	 */
	public static function type_route( $result, $server = null, $request = null ) {
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! method_exists( $request, 'get_method' ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		if ( false === stripos( $route, 'elementor' ) || ! in_array( strtoupper( (string) $request->get_method() ), array( 'GET', 'HEAD' ), true ) ) {
			return $result;
		}
		if ( ! preg_match( '#^/wp/v2/types/([\w-]+)/?$#i', $route, $m ) || false === stripos( $m[1], 'elementor' ) || ! self::hidden() ) {
			return $result;
		}
		return new \WP_Error( 'rest_type_invalid', __( 'Invalid post type.' ), array( 'status' => 404 ) );
	}

	/**
	 * Respuestas HTTP de `/wp/v2/types` y `/wp/v2/taxonomies` a quien no puede editar: sin los tipos ni las taxonomías
	 * cuyo nombre (o `rest_base`) nombra el motor. Lo demás, igual.
	 *
	 * @param mixed $response
	 * @param mixed $server
	 * @param mixed $request
	 * @return mixed
	 */
	public static function types( $response, $server = null, $request = null ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'set_data' ) ) {
			return $response;
		}
		if ( ! preg_match( '#^/wp/v2/(?:types|taxonomies)/?$#i', (string) $request->get_route() ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$engine = array();
		foreach ( $data as $name => $item ) {
			$base = is_array( $item ) && isset( $item['rest_base'] ) ? (string) $item['rest_base'] : '';
			if ( false !== stripos( (string) $name, 'elementor' ) || false !== stripos( $base, 'elementor' ) ) {
				$engine[] = $name;
			}
		}
		if ( ! $engine || ! self::hidden() ) {
			return $response;
		}
		foreach ( $engine as $name ) {
			unset( $data[ $name ] );
		}
		$response->set_data( $data );
		return $response;
	}

	public static function filter( $response ) {
		if ( ! Toggle::bundled() ) {
			return $response;
		}
		return self::strip( $response );
	}

	/**
	 * El índice de un espacio del motor (cualquier método): a quien no puede editar, lo mismo que una ruta que no existe.
	 *
	 * @param mixed $result
	 * @param mixed $server
	 * @param mixed $request
	 * @return mixed
	 */
	public static function namespace_index( $result, $server = null, $request = null ) {
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! is_object( $server ) || ! method_exists( $server, 'get_namespaces' ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		if ( false === stripos( $route, 'elementor' ) || ! Toggle::bundled() || current_user_can( 'edit_posts' ) ) {
			return $result;
		}
		if ( ! self::is_namespace_index( $server, (string) $request->get_method(), $route ) ) {
			return $result;
		}
		if ( 'OPTIONS' === strtoupper( (string) $request->get_method() ) && class_exists( 'WP_REST_Response' ) ) {
			// Lo que `rest_handle_options_request()` da a un OPTIONS sin ruta: 200, `[]`, sin ruta emparejada ni Allow.
			return new \WP_REST_Response( array() );
		}
		return new \WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.' ), array( 'status' => 404 ) );
	}

	/**
	 * `?namespace=<espacio del motor>` en cualquier índice (`/wp-json/wp/v2?namespace=elementor/v1`): a quien no puede
	 * editar, lo mismo que un espacio que no existe.
	 *
	 * @param mixed $response
	 * @param mixed $request
	 * @return mixed
	 */
	public static function namespace_param( $response, $request = null ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_param' ) ) {
			return $response;
		}
		$ns = $request->get_param( 'namespace' );
		if ( ! is_string( $ns ) || false === stripos( $ns, 'elementor' ) || ! Toggle::bundled() || current_user_can( 'edit_posts' ) ) {
			// El índice de otro espacio (`/wp-json/wp/v2`) sin las rutas que nombran el motor, como `/wp-json/`.
			return self::hidden() ? self::strip( $response ) : $response;
		}
		return new \WP_Error( 'rest_invalid_namespace', __( 'The specified namespace could not be found.' ), array( 'status' => 404 ) );
	}

	/**
	 * ¿WordPress respondería esta petición con el índice de un espacio del motor? Elige la ruta como
	 * `WP_REST_Server::find_handler_for_request()` (y, para OPTIONS, como `rest_handle_options_request()`): sin
	 * distinguir mayúsculas, la primera ruta cuya expresión empareja y, salvo en OPTIONS, el primer manejador que acepta
	 * el método.
	 *
	 * @param object $server
	 */
	private static function is_namespace_index( $server, string $method, string $path ): bool {
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_routes' ) || ! method_exists( $server, 'get_namespaces' ) ) {
			return false;
		}
		$method = strtoupper( $method );
		$routes = array();
		if ( 'OPTIONS' !== $method ) {
			$with = array();
			foreach ( (array) $server->get_namespaces() as $namespace ) {
				if ( 0 === strpos( rtrim( ltrim( $path, '/' ), '/' ) . '/', (string) $namespace ) ) {
					$with[] = (array) $server->get_routes( $namespace );
				}
			}
			$routes = $with ? array_merge( ...$with ) : array();
		}
		if ( ! $routes ) {
			$routes = (array) $server->get_routes();
		}
		foreach ( $routes as $route => $handlers ) {
			if ( ! @preg_match( '@^' . $route . '$@i', $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- la expresión es de la ruta, como en WordPress.
				continue;
			}
			$is_index = static function ( $handler ): bool {
				$cb = is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
				return is_array( $cb ) && isset( $cb[1] ) && 'get_namespace_index' === $cb[1];
			};
			if ( false === stripos( (string) $route, 'elementor' ) ) {
				return false;
			}
			if ( 'OPTIONS' === $method ) {
				// La respuesta de OPTIONS describe toda la ruta: sólo se corta si no tiene más que el índice.
				foreach ( (array) $handlers as $handler ) {
					if ( ! $is_index( $handler ) ) {
						return false;
					}
				}
				return true;
			}
			foreach ( (array) $handlers as $handler ) {
				$methods = is_array( $handler ) ? (array) ( $handler['methods'] ?? array() ) : array();
				$checked = ( 'HEAD' === $method && empty( $methods['HEAD'] ) ) ? 'GET' : $method;
				if ( empty( $methods[ $checked ] ) ) {
					continue;
				}
				return $is_index( $handler );
			}
		}
		return false;
	}

	/** Quita del índice los espacios y rutas que nombran el motor. */
	public static function strip( $response ) {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'set_data' ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( isset( $data['namespaces'] ) && is_array( $data['namespaces'] ) ) {
			$data['namespaces'] = array_values(
				array_filter(
					$data['namespaces'],
					static function ( $ns ) {
						return false === stripos( (string) $ns, 'elementor' );
					}
				)
			);
		}
		if ( isset( $data['routes'] ) && is_array( $data['routes'] ) ) {
			foreach ( $data['routes'] as $route => $info ) {
				$ns = is_array( $info ) ? (string) ( $info['namespace'] ?? '' ) : '';
				if ( false !== stripos( (string) $route, 'elementor' ) || false !== stripos( $ns, 'elementor' ) ) {
					unset( $data['routes'][ $route ] );
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}
}
