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
 * una vez, quitan todas las páginas afectadas y la escriben una vez. Las opciones quedan como las deja el núcleo, y los
 * archivos CSS de las páginas quitadas se borran, como hace el núcleo (un borrado directo por archivo, sin releer nada):
 * una visita que estaba regenerando sus estilos mientras tanto vuelve a escribir la opción que leyó antes, con esas
 * páginas otra vez «válidas»; sin el archivo, la siguiente visita lo regenera; con el archivo viejo, se quedaría.
 *
 * Sólo con un núcleo comprobado (`VERIFIED`: el incluido, o el plugin Elementor original cuando está activo y se le cede
 * el paso) y con todo lo que aquí se usa en su sitio; si falta algo, no se sustituye nada y el núcleo hace lo suyo.
 */
final class Style_Relations {
	const CORE      = 'Elementor\\Modules\\GlobalClasses\\Atomic_Global_Styles';
	const RELATIONS = 'Elementor\\Modules\\GlobalClasses\\Global_Classes_Relations';
	const ITEM      = 'Elementor\\Modules\\AtomicWidgets\\Styles\\CacheValidity\\Cache_Validity_Item';
	const FILES     = 'Elementor\\Modules\\AtomicWidgets\\Styles\\CSS_Files_Manager';

	/**
	 * Líneas del núcleo comprobadas (4.3.0, 4.3.5 y 4.4.4): mismas opciones, mismos ganchos y mismo borrado. Antes de 4.2
	 * no existen las relaciones entre documentos. La 4.2 queda fuera a propósito: su `CSS_Files_Manager::get()` devuelve
	 * nada si la página es válida y falta el archivo (desde 4.3.0 lo regenera), así que una visita que regenera una
	 * página mientras aquí se borran los archivos la dejaría sin CSS hasta la siguiente invalidación; con su núcleo es
	 * lento pero correcto. Con una línea nueva, el núcleo sigue a lo suyo hasta comprobarla
	 * (`tests/elements-style-relations.php` falla si el núcleo incluido sale de la lista).
	 */
	const VERIFIED = array( '4.3', '4.4' );
	/** La última versión del núcleo con la que se avisó en el registro de que no se sustituye nada. */
	const NOTED    = 'digitalisimo_elements_style_relations_unverified';
	const HOOKS    = array(
		'elementor/document/after_save'   => 'document_saved',
		'elementor/global_classes/update' => 'classes_updated',
	);

	/** @var bool */
	private static $initialized = false;

	/** @var array<string,\Closure> Los ganchos del núcleo sustituidos. */
	private static $core = array();

	/** @var bool|null ¿Es el núcleo uno de los comprobados? (null: sin mirar). */
	private static $known = null;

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
		if ( ! isset( self::HOOKS[ $hook ] ) || isset( self::$core[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks[10] ) || ! self::known() ) {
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

	/**
	 * ¿Es un núcleo comprobado y tiene todo lo que aquí se usa? Con el plugin Elementor original activo manda su código:
	 * en 4.0 no existe `Global_Classes_Relations`, en 4.1 no existen las relaciones entre documentos y en 4.2 un archivo
	 * borrado no se regenera; ahí, y con cualquier versión sin comprobar, no se toca nada.
	 */
	private static function known(): bool {
		if ( null === self::$known ) {
			$line        = defined( 'ELEMENTOR_VERSION' ) && preg_match( '/^(\d+\.\d+)\./', (string) ELEMENTOR_VERSION, $m ) ? $m[1] : '';
			self::$known = in_array( $line, self::VERIFIED, true )
				&& defined( self::CORE . '::STYLES_KEY' ) && defined( self::CORE . '::RELATED_KEY' ) && defined( self::CORE . '::RELATED_REVERSE_KEY' )
				&& defined( self::ITEM . '::CACHE_KEY_PREFIX' )
				&& class_exists( self::RELATIONS ) && method_exists( self::RELATIONS, 'set_preview' ) && method_exists( self::RELATIONS, 'get_posts_by_style' )
				&& class_exists( self::FILES ) && method_exists( self::FILES, 'delete' );
			if ( ! self::$known && defined( 'ELEMENTOR_VERSION' ) ) {
				self::note( (string) ELEMENTOR_VERSION );
			}
		}
		return self::$known;
	}

	/**
	 * Con un núcleo sin comprobar el guardado vuelve a ser el del núcleo, lento en sitios con miles de páginas: que
	 * quede dicho en el registro de errores de PHP, una sola vez por versión.
	 */
	private static function note( string $version ): void {
		if ( ! function_exists( 'get_option' ) || $version === get_option( self::NOTED, '' ) ) {
			return;
		}
		update_option( self::NOTED, $version, false );
		error_log( sprintf( 'DIGITALÍSIMO Elements: el guardado en un solo paso de la cabecera, el pie y las demás partes del sitio no está comprobado con Elementor %s; se usa el del núcleo, que tarda más en sitios con miles de páginas.', $version ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/** `elementor/document/after_save`: las páginas que pintan este documento, de una vez. */
	public static function document_saved( $document, $data = null ): void {
		$id = is_object( $document ) && method_exists( $document, 'get_main_id' ) ? (int) $document->get_main_id() : 0;
		if ( $id > 0 ) {
			self::repaint( $id, self::context() );
		}
	}

	/**
	 * Un documento que cambió sin pasar por `Document::save()` (la promoción del autoguardado de `publish-document`, que
	 * sólo copia metadatos y no dispara `elementor/document/after_save`): las páginas que lo pintan, en los dos
	 * contextos. Lo llama `Mcp\Css_Sync` con cada documento que refresca.
	 */
	public static function document_changed( int $id ): void {
		if ( $id <= 0 || ! self::known() ) {
			return;
		}
		foreach ( array( 'frontend', 'preview' ) as $context ) {
			self::repaint( $id, $context );
		}
	}

	/** Lo que el núcleo hace al guardar un documento: su lista de incrustados y los estilos de las páginas que lo pintan. */
	private static function repaint( int $id, string $context ): void {
		$pages = self::ancestors( array( $id ), $context );
		self::forget( self::root( 'RELATED_KEY' ), array_merge( array( $id ), $pages ), $context );
		if ( $pages ) {
			self::forget( self::root(), $pages, $context, true );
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
		// Por clave, como el núcleo: cien clases usadas en los mismos miles de documentos no los apilan cien veces.
		$set = array();
		foreach ( (array) ( $changes['affected_post_ids'] ?? array() ) as $id ) {
			$set[ (int) $id ] = true;
		}
		$class     = self::RELATIONS;
		$relations = ( new $class() )->set_preview( 'preview' === $context );
		foreach ( $classes as $class_id ) {
			foreach ( $relations->get_posts_by_style( (string) $class_id ) as $id ) {
				$set[ (int) $id ] = true;
			}
		}
		if ( ! $set ) {
			return;
		}
		$ids = array_keys( $set );
		foreach ( self::ancestors( $ids, (string) $context ) as $id ) {
			$set[ $id ] = true;
		}
		$ids = array_keys( $set );
		self::forget( self::root(), $ids, (string) $context, true );
		self::forget( self::root( 'RELATED_KEY' ), $ids, (string) $context );
		self::forget( self::root( 'RELATED_REVERSE_KEY' ), $ids, (string) $context );
	}

	/** Páginas que pintan alguno de esos documentos, directa o indirectamente: una sola lectura del mapa inverso. */
	private static function ancestors( array $ids, string $context ): array {
		$tree  = get_option( self::prefix() . self::root( 'RELATED_REVERSE_KEY' ), array() );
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

	/**
	 * Quita `[raíz, documento, contexto]` de todos esos documentos, con una lectura y una escritura. Con `$files`
	 * (la raíz de los estilos), después de escribir borra los archivos CSS de lo quitado, como `clear_styles()` del
	 * núcleo (`global-<id>-<contexto>-<punto>.css`), menos los que alguien volvió a generar entre tanto: borrar miles
	 * tarda, y quien visita una página mientras se borran ya recibió el enlace a su archivo nuevo.
	 */
	private static function forget( string $root, array $ids, string $context, bool $files = false ): void {
		$name = self::prefix() . $root;
		$tree = get_option( $name, null );
		if ( ! is_array( $tree ) || empty( $tree['children'] ) || ! is_array( $tree['children'] ) ) {
			return;
		}
		$changed = false;
		$handles = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $tree['children'][ $id ]['children'][ $context ] ) ) {
				continue;
			}
			$changed = true;
			if ( $files ) {
				self::handles( $tree['children'][ $id ]['children'][ $context ], $root . '-' . $id . '-' . $context, $handles, 0 );
			}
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
		$handles = self::marks( $handles );
		update_option( $name, $tree, false );
		self::drop_files( $handles );
	}

	/**
	 * Los archivos CSS propios de un documento (las raíces que se pidan: sus estilos locales y los de clases globales),
	 * en todos los contextos, cada uno con su huella de ahora. `Mcp\Css_Sync` los apunta ANTES de invalidar el documento
	 * y los borra después con `drop_files()`: si sólo se invalida, una visita en curso que vuelve a escribir la opción
	 * que leyó antes deja el documento otra vez «válido» con su archivo viejo. Vacío con un núcleo sin comprobar (no se
	 * borra nada).
	 */
	public static function own_files( int $id, array $roots ): array {
		$out = array();
		if ( $id <= 0 || ! self::known() ) {
			return $out;
		}
		foreach ( $roots as $root ) {
			$tree = get_option( self::prefix() . $root, null );
			$node = is_array( $tree ) && isset( $tree['children'][ $id ] ) ? $tree['children'][ $id ] : null;
			if ( ! is_array( $node ) || empty( $node['children'] ) || ! is_array( $node['children'] ) ) {
				continue;
			}
			foreach ( $node['children'] as $context => $child ) {
				self::handles( $child, $root . '-' . $id . '-' . $context, $out, 0 );
			}
		}
		return self::marks( $out );
	}

	/**
	 * Borra esos archivos (nombre => huella de `marks()`; un borrado directo por archivo), menos los que cambiaron desde
	 * que se tomó la huella: alguien los volvió a generar, y ya los enlazó.
	 */
	public static function drop_files( array $files ): void {
		if ( ! $files || ! self::known() ) {
			return;
		}
		clearstatcache();
		$class   = self::FILES;
		$manager = new $class();
		foreach ( $files as $handle => $mark ) {
			// Sin huella (no existía o no se puede saber) no se vuelve a preguntar: el borrado del núcleo ya mira si existe.
			if ( null === $mark || self::mark( (string) $handle ) === $mark ) {
				$manager->delete( (string) $handle );
			}
		}
	}

	/** Nombre => huella de cada archivo, tomada ahora (antes de escribir la opción que los invalida). */
	private static function marks( array $handles ): array {
		$out = array();
		foreach ( $handles as $handle ) {
			$out[ (string) $handle ] = self::mark( (string) $handle );
		}
		return $out;
	}

	/**
	 * Los archivos de un nodo quitado: los de sus puntos de ruptura válidos (los que el núcleo borra en
	 * `clear_styles_by_node()`), sin los que nunca existieron: el nodo del contexto no tiene archivo, y un punto con
	 * `should_exist` en falso tampoco (el núcleo lo borró al apuntarlo). No se le pregunta al disco por ellos.
	 */
	private static function handles( $node, string $handle, array &$out, int $depth ): void {
		$none = is_array( $node ) && isset( $node['meta'] ) && is_array( $node['meta'] ) && array_key_exists( 'should_exist', $node['meta'] ) && ! $node['meta']['should_exist'];
		if ( $depth > 0 && ! $none && ( true === $node || ( is_array( $node ) && ! empty( $node['state'] ) ) ) ) {
			$out[] = $handle;
		}
		if ( $depth < 8 && is_array( $node ) && ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			foreach ( $node['children'] as $key => $child ) {
				self::handles( $child, $handle . '-' . $key, $out, $depth + 1 );
			}
		}
	}

	/**
	 * La huella del archivo de ese nodo: fecha, tamaño e inodo (el núcleo escribe un archivo nuevo y lo renombra encima,
	 * así que uno regenerado cambia de inodo aunque caiga en el mismo segundo). `null` si no existe o no se puede saber:
	 * entonces se borra sin más, como hace el núcleo. La ruta es la de `CSS_Files_Manager::get_path()`, que es privada.
	 */
	private static function mark( string $handle ): ?string {
		global $wp_filesystem;
		$class = self::FILES;
		$base  = 'Elementor\\Core\\Files\\Base';
		if ( ! defined( $class . '::DEFAULT_CSS_DIR' ) || ! defined( $class . '::FILE_EXTENSION' ) || ! method_exists( $base, 'get_base_uploads_dir' ) ) {
			return null;
		}
		$path = $base::get_base_uploads_dir() . constant( $class . '::DEFAULT_CSS_DIR' ) . preg_replace( '/[^a-zA-Z0-9_-]/', '', $handle ) . constant( $class . '::FILE_EXTENSION' );
		$disk = is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'mtime' ) && method_exists( $wp_filesystem, 'size' ) ? $wp_filesystem : null;
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		$time = $disk ? $disk->mtime( $path ) : @filemtime( $path );
		if ( false === $time || null === $time ) {
			return null;
		}
		return $time . ':' . ( $disk ? $disk->size( $path ) : @filesize( $path ) ) . ':' . (int) @fileinode( $path );
		// phpcs:enable
	}

	/** El prefijo de las opciones de validez del núcleo. */
	private static function prefix(): string {
		return (string) constant( self::ITEM . '::CACHE_KEY_PREFIX' );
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
