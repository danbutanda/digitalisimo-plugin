<?php
/**
 * Candado de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.3, servicio común): una fila en la tabla de opciones con INSERT IGNORE,
 * su token y su caducidad. Dos peticiones a la vez nunca tienen el mismo candado: sirve para que un código por pedido se
 * cree una sola vez y una entrada se registre una sola vez aunque dos personas escaneen a la vez.
 *
 * No usa get_option() ni su caché: lee y escribe la tabla directo. Un candado vencido (su petición murió) se toma con un
 * UPDATE condicionado al valor que se leyó, así que tampoco lo toman dos a la vez.
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Lock {
	const PREFIX = '_digitalisimo_store_lock_';

	/**
	 * Toma el candado.
	 *
	 * @param string $name Nombre (letras, números, _ y -).
	 * @param int    $ttl  Segundos que dura si nadie lo suelta.
	 * @return string Token para soltarlo, o '' si otro lo tiene.
	 */
	public static function acquire( $name, $ttl = 30 ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) || ! preg_match( '/^[a-z0-9_-]{1,120}$/i', (string) $name ) ) {
			return '';
		}
		$key   = self::PREFIX . $name;
		$token = bin2hex( random_bytes( 8 ) );
		$value = ( time() + max( 1, (int) $ttl ) ) . ':' . $token;
		$done  = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- candado atómico.
		if ( ! $done ) {
			$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( '' === $current || (int) $current >= time() ) {
				return '';
			}
			// Vencido: se toma sólo si nadie lo tomó entre la lectura y ahora.
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $key, $current ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $done ? $token : '';
	}

	/**
	 * Suelta el candado (sólo si sigue siendo de quien lo tomó).
	 *
	 * @param string $name  Nombre.
	 * @param string $token Token de acquire().
	 */
	public static function release( $name, $token ) {
		global $wpdb;
		if ( '' === (string) $token || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", self::PREFIX . $name, '%:' . $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
