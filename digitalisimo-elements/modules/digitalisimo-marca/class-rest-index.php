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
 * - el índice de cada uno de esos espacios (`GET /wp-json/elementor/v1`) responde como una ruta que no existe
 *   (`rest_no_route`, 404) a quien no puede editar (`edit_posts`): un visitante no ve la lista de rutas.
 * Las rutas siguen registradas y responden igual a quien las llama directo con permiso: el editor y la administración
 * usan rutas fijas, nunca las descubren por el índice. La ruta vieja del MCP no se lista nunca (D-7, `Mcp\Legacy_Route`).
 */
final class Rest_Index {
	public static function init(): void {
		add_filter( 'rest_index', array( __CLASS__, 'filter' ), 30 );
		add_filter( 'rest_namespace_index', array( __CLASS__, 'namespace_index' ), 30, 2 );
	}

	public static function filter( $response ) {
		if ( ! Toggle::bundled() ) {
			return $response;
		}
		return self::strip( $response );
	}

	/**
	 * `GET /wp-json/<espacio del motor>`: a quien no puede editar, lo mismo que una ruta que no existe.
	 *
	 * @param mixed $response
	 * @param mixed $request
	 * @return mixed
	 */
	public static function namespace_index( $response, $request = null ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_param' ) || ! Toggle::bundled() ) {
			return $response;
		}
		if ( false === stripos( (string) $request->get_param( 'namespace' ), 'elementor' ) || current_user_can( 'edit_posts' ) ) {
			return $response;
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
