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
 * - el índice de cada uno de esos espacios (`GET` u `OPTIONS /wp-json/elementor/v1`) responde como una ruta que no
 *   existe (`rest_no_route`, 404, sin cabecera `Allow`) a quien no puede editar (`edit_posts`): se corta en
 *   `rest_pre_dispatch`, antes de que WordPress empareje la ruta, así un visitante no ve la lista de rutas ni la
 *   respuesta de OPTIONS. Un índice que coincide con una ruta real del motor no se toca.
 * Las rutas siguen registradas y responden igual a quien las llama directo con permiso: el editor y la administración
 * usan rutas fijas, nunca las descubren por el índice. La ruta vieja del MCP no se lista nunca (D-7, `Mcp\Legacy_Route`).
 */
final class Rest_Index {
	public static function init(): void {
		add_filter( 'rest_index', array( __CLASS__, 'filter' ), 30 );
		// Después de la traducción de nombres de la capa del editor (prioridad 4) y antes de la respuesta a OPTIONS (10).
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'namespace_index' ), 5, 3 );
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
		if ( false === stripos( $route, 'elementor' ) || ! in_array( ltrim( $route, '/' ), (array) $server->get_namespaces(), true ) || ! Toggle::bundled() || current_user_can( 'edit_posts' ) ) {
			return $result;
		}
		// Sólo si la ruta es nada más el índice del espacio (no una ruta real del motor con el mismo camino).
		$handlers = method_exists( $server, 'get_routes' ) ? ( (array) $server->get_routes() )[ $route ] ?? array() : array();
		foreach ( (array) $handlers as $handler ) {
			$cb = is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
			if ( ! ( is_array( $cb ) && isset( $cb[1] ) && 'get_namespace_index' === $cb[1] ) ) {
				return $result;
			}
		}
		return new \WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.' ), array( 'status' => 404 ) );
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
