<?php
namespace Digitalisimo\Elements\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Guardar una parte del sitio (cabecera, pie, plantilla de entrada, ventana emergente) sin recorrer todas las páginas.
 *
 * El núcleo recuerda qué documentos pinta cada página visitada, también la cabecera, el pie y la plantilla que le
 * tocan (`Atomic_Global_Styles::persist_relation_maps()`, filtro `elementor/document/related_posts`), en dos opciones:
 * página => documentos y documento => páginas. Al guardar un documento invalida los estilos de clases globales de todas
 * las páginas que lo pintan, de una en una: por cada página lee, deserializa, cambia y vuelve a escribir enteras tres
 * opciones que crecen con el número de páginas. Una página la pintan pocas o ninguna; una cabecera, todas: con miles de
 * páginas visitadas el guardado pasa de `max_execution_time` y termina en un error 500. Lo mismo al cambiar una clase
 * global que usa la cabecera.
 *
 * Aquí se hace lo mismo de una vez, sin tocar el núcleo: los dos ganchos de `Atomic_Global_Styles`
 * (`elementor/document/after_save` y `elementor/global_classes/update`) se sustituyen por otros que leen cada opción
 * una vez, quitan todas las páginas afectadas y la escriben una vez. Las opciones quedan como las deja el núcleo.
 * Una diferencia, como en `Mcp\Css_Sync`: los archivos CSS invalidados no se borran; el siguiente render de cada página
 * los reescribe con una versión nueva, y una página ya servida desde una caché no se queda sin ellos.
 *
 * Si el núcleo cambia y sus ganchos no se reconocen, no se sustituye nada.
 */
final class Style_Relations {
	const CORE   = 'Elementor\\Modules\\GlobalClasses\\Atomic_Global_Styles';
	const PREFIX = 'elementor_atomic_cache_validity__';
	const HOOKS  = array(
		'elementor/document/after_save'   => 'document_saved',
		'elementor/global_classes/update' => 'classes_updated',
	);

	/** @var bool */
	private static $initialized = false;

	/** @var array<string,\Closure> Los ganchos del núcleo sustituidos. */
	private static $core = array();

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		foreach ( array_keys( self::HOOKS ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'take_over' ), PHP_INT_MIN, 0 );
		}
	}

	/** Antes que nadie en cada disparo: cambia el gancho del núcleo por el nuestro (una sola vez por petición). */
	public static function take_over(): void {
		global $wp_filter;
		$hook = current_filter();
		if ( ! isset( self::HOOKS[ $hook ] ) || isset( self::$core[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks[10] ) ) {
			return;
		}
		foreach ( $wp_filter[ $hook ]->callbacks[10] as $item ) {
			$function = $item['function'] ?? null;
			if ( ! $function instanceof \Closure ) {
				continue;
			}
			$owner = ( new \ReflectionFunction( $function ) )->getClosureThis();
			if ( ! is_object( $owner ) || self::CORE !== ltrim( get_class( $owner ), '\\' ) ) {
				continue;
			}
			self::$core[ $hook ] = $function;
			remove_action( $hook, $function, 10 );
			add_action( $hook, array( __CLASS__, self::HOOKS[ $hook ] ), 10, 2 );
			return;
		}
	}

	/** `elementor/document/after_save`: las páginas que pintan este documento, de una vez. */
	public static function document_saved( $document, $data = null ): void {
		$id = is_object( $document ) && method_exists( $document, 'get_main_id' ) ? (int) $document->get_main_id() : 0;
		if ( $id <= 0 ) {
			return;
		}
		$context = self::context();
		$pages   = self::ancestors( array( $id ), $context );
		self::forget( self::root( 'RELATED_KEY' ), array_merge( array( $id ), $pages ), $context );
		if ( $pages ) {
			self::forget( self::root(), $pages, $context );
			self::forget( self::root( 'RELATED_REVERSE_KEY' ), $pages, $context );
		}
	}

	/** `elementor/global_classes/update`: los documentos que usan las clases cambiadas y las páginas que los pintan. */
	public static function classes_updated( $context, $changes = array() ): void {
		$changes = is_array( $changes ) ? $changes : array();
		if ( ! empty( $changes['order'] ) ) {
			// Cambió el orden: el núcleo invalida todo de una vez.
			call_user_func( self::$core['elementor/global_classes/update'], $context, $changes );
			return;
		}
		$classes = array_unique( array_merge( $changes['added'] ?? array(), $changes['deleted'] ?? array(), $changes['modified'] ?? array() ) );
		if ( ! $classes ) {
			return;
		}
		$ids       = array_map( 'intval', (array) ( $changes['affected_post_ids'] ?? array() ) );
		$relations = ( new \Elementor\Modules\GlobalClasses\Global_Classes_Relations() )->set_preview( 'preview' === $context );
		foreach ( $classes as $class ) {
			$ids = array_merge( $ids, $relations->get_posts_by_style( (string) $class ) );
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return;
		}
		$ids = array_merge( $ids, self::ancestors( $ids, (string) $context ) );
		foreach ( array( self::root(), self::root( 'RELATED_KEY' ), self::root( 'RELATED_REVERSE_KEY' ) ) as $root ) {
			self::forget( $root, $ids, (string) $context );
		}
	}

	/** Páginas que pintan alguno de esos documentos, directa o indirectamente: una sola lectura del mapa inverso. */
	private static function ancestors( array $ids, string $context ): array {
		$tree  = get_option( self::PREFIX . self::root( 'RELATED_REVERSE_KEY' ), array() );
		$nodes = is_array( $tree ) && isset( $tree['children'] ) && is_array( $tree['children'] ) ? $tree['children'] : array();
		$found = array();
		$queue = $ids;
		for ( $i = 0; isset( $queue[ $i ] ); $i++ ) {
			$node = $nodes[ $queue[ $i ] ] ?? null;
			$node = is_array( $node ) ? ( $node['children'][ $context ] ?? null ) : null;
			foreach ( is_array( $node ) && isset( $node['meta'] ) && is_array( $node['meta'] ) ? $node['meta'] : array() as $parent ) {
				$parent = (int) $parent;
				if ( ! isset( $found[ $parent ] ) ) {
					$found[ $parent ] = true;
					$queue[]          = $parent;
				}
			}
		}
		return array_keys( $found );
	}

	/** Quita `[raíz, documento, contexto]` de todos esos documentos, con una lectura y una escritura. */
	private static function forget( string $root, array $ids, string $context ): void {
		$name = self::PREFIX . $root;
		$tree = get_option( $name, null );
		if ( ! is_array( $tree ) || empty( $tree['children'] ) || ! is_array( $tree['children'] ) ) {
			return;
		}
		$changed = false;
		foreach ( $ids as $id ) {
			if ( ! isset( $tree['children'][ $id ]['children'][ $context ] ) ) {
				continue;
			}
			$changed = true;
			unset( $tree['children'][ $id ]['children'][ $context ] );
			if ( ! $tree['children'][ $id ]['children'] ) {
				unset( $tree['children'][ $id ]['children'] );
				if ( empty( $tree['children'][ $id ]['state'] ) ) {
					unset( $tree['children'][ $id ] ); // Como el núcleo: un documento sin nada válido no deja nodo.
				}
			}
		}
		if ( ! $changed ) {
			return;
		}
		if ( ! $tree['children'] ) {
			unset( $tree['children'] );
		}
		update_option( $name, $tree, false );
	}

	/** Raíz de la validez de estilos: `global`, `global_related` o `global_related-reverse`. */
	private static function root( string $key = '' ): string {
		$base = (string) constant( self::CORE . '::STYLES_KEY' );
		return '' === $key ? $base : $base . '_' . constant( self::CORE . '::' . $key );
	}

	private static function context(): string {
		return \Elementor\Plugin::$instance->preview->is_editor_or_preview() ? 'preview' : 'frontend';
	}
}
