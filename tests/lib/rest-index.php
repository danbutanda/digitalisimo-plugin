<?php
/**
 * El índice de la API REST como lo arma WordPress (wp-includes/rest-api/class-wp-rest-server.php, 6.x–7.x): get_routes()
 * pasa las claves no numéricas a opciones de la ruta y completa cada endpoint con `show_in_index` => true;
 * get_data_for_route() salta cada endpoint con `show_in_index` vacío y, si no queda ninguno, la ruta no sale. Una opción
 * `show_in_index` a nivel de ruta NO la oculta.
 *
 * rest_index_lists( $args ) recibe lo que se pasó a register_rest_route() y dice si la ruta sale en /wp-json/.
 */
function rest_index_lists( $args ) {
	if ( isset( $args['callback'] ) ) {
		$args = array( $args );
	}
	foreach ( (array) $args as $key => $handler ) {
		if ( ! is_numeric( $key ) || ! is_array( $handler ) ) {
			continue; // Opción de la ruta.
		}
		$handler = array_merge( array( 'methods' => '', 'show_in_index' => true ), $handler );
		if ( ! empty( $handler['show_in_index'] ) && '' !== $handler['methods'] ) {
			return true;
		}
	}
	return false;
}
