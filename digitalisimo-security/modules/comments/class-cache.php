<?php
/**
 * Caché tras cambiar comentarios: la de objetos con la API de WordPress (sirve con Redis, Memcached o sin caché
 * persistente, y nunca vacía la caché entera, que puede ser compartida con otros sitios del servidor) y la de página de
 * los plugins de caché conocidos que estén activos: por entrada si son pocas y, si son muchas, la del sitio.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Cache {
	/** Con más entradas afectadas que esto se vacía la caché de página del sitio en lugar de entrada por entrada. */
	const PER_POST_MAX = 100;

	/** Caché de objetos de unos comentarios ya borrados, insertados o cambiados a mano (SQL por lotes). */
	public static function comments( array $ids ) {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( $ids && function_exists( 'clean_comment_cache' ) ) clean_comment_cache( $ids );
		if ( function_exists( 'wp_cache_set_comments_last_changed' ) ) wp_cache_set_comments_last_changed();
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'comments-0', 'counts' );
			wp_cache_delete( 'comments-0', 'comment' );
		}
		if ( function_exists( 'delete_transient' ) ) delete_transient( 'wc_count_comments' );
	}

	/** Vacía la caché de página de las entradas afectadas (o la del sitio si son muchas). Devuelve qué se vació. */
	public static function purge_pages( array $post_ids ) {
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		$done     = array();
		$whole    = ! $post_ids || count( $post_ids ) > self::PER_POST_MAX;
		if ( function_exists( 'has_action' ) && has_action( 'litespeed_purge_post' ) ) {
			// La caché de página de LiteSpeed por etiqueta («*» es todo el sitio): nunca litespeed_purge_all, que además
			// vacía la caché de objetos compartida.
			if ( $whole ) do_action( 'litespeed_purge', '*' ); else foreach ( $post_ids as $id ) do_action( 'litespeed_purge_post', $id );
			$done[] = 'litespeed';
		}
		$multi = function_exists( 'is_multisite' ) && is_multisite();
		$calls = array(
			'wp-rocket'      => array( 'rocket_clean_domain', 'rocket_clean_post' ),
			'w3-total-cache' => array( $multi ? '' : 'w3tc_flush_all', 'w3tc_flush_post' ),
			'wp-super-cache' => array( 'wp_cache_clear_cache', 'wp_cache_post_change' ),
			'sg-optimizer'   => array( 'sg_cachepress_purge_cache', '' ),
		);
		foreach ( $calls as $name => $fns ) {
			try {
				if ( $whole || '' === $fns[1] ) {
					if ( '' === $fns[0] || ! function_exists( $fns[0] ) ) continue;
					if ( 'wp_cache_clear_cache' === $fns[0] && $multi ) call_user_func( $fns[0], (int) get_current_blog_id() ); else call_user_func( $fns[0] );
				} else {
					if ( ! function_exists( $fns[1] ) ) continue;
					foreach ( $post_ids as $id ) call_user_func( $fns[1], $id );
				}
				$done[] = $name;
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
			$done[] = 'wp-fastest-cache';
		}
		if ( function_exists( 'do_action' ) ) do_action( 'digitalisimo_security_comments_purged', $post_ids, $done );
		return $done;
	}
}
