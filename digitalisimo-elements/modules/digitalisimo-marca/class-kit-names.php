<?php
namespace Digitalisimo\Elements\Marca;

defined( 'ABSPATH' ) || exit;

/**
 * Kits exportados con la marca propia en vigor (docs/MARCA_PROPIA.md, «Exportaciones»): el ZIP que el cliente descarga
 * lleva los nombres propios y al importar se aceptan los dos, con la misma regla N-2 que el WXR.
 *
 * Sólo cambian **identificadores exactos** del motor en lugares estructurales, nunca el contenido del cliente:
 * - manifiesto: la clave `elementor_version` → `digitalisimo_version` (la marca de un kit exportado así), los tipos
 *   (claves de `content`, `wp-content` y `taxonomies`), las taxonomías que lista cada tipo y la `taxonomy` de cada
 *   término de `content`;
 * - `site-settings.json`: la plantilla de página de `settings` (`elementor_canvas`… → `digitalisimo_canvas`…);
 * - `taxonomies/<taxonomía>.json`: el tramo de la ruta y la `taxonomy` de cada término (nombre, slug y descripción, no);
 * - documentos (`templates/*.json`, `content/<tipo>/*.json`): valores de `settings`/`page_settings` (plantilla de página)
 *   y claves de `metadata` (`_elementor_<x>` → `_dg_<x>` sólo las del motor, `Map::METAS`); los elementos, igual;
 * - `digitalisimo/urls.json`: la clave `<tipo>:<id>` y la variable de consulta del tipo;
 * - los WXR de `wp-content/` pasan por `Exports::wxr()` (una meta ajena `_dg_<x>` junto a `_elementor_<x>` no choca).
 * Las demás partes (`digitalisimo/…`, archivos de otros complementos) salen como están.
 *
 * Al entrar (`Normalizer::run()` del importador de kits, antes de leer el manifiesto) la vuelta sólo se aplica si el kit
 * trae `digitalisimo_version` o con la marca en vigor (N-2): con todo apagado, un kit cualquiera entra como siempre y una
 * meta ajena `_dg_data` no pasa a `_elementor_data`. La vuelta sólo deshace lo que la salida produce.
 */
final class Kit_Names {
	const VERSION_KEY = 'elementor_version';
	const VERSION_OUT = 'digitalisimo_version';

	/** @var bool|null para pruebas: ¿la marca en vigor? (null: `Toggle::active()`) */
	private static $active = null;

	public static function set_active( ?bool $active ): void {
		self::$active = $active;
	}

	private static function active(): bool {
		return null !== self::$active ? self::$active : ( class_exists( Toggle::class ) && Toggle::active() );
	}

	public static function init(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		// La App (REST `import-export-customization/export`): el ZIP ya está cerrado, con los medios del kit dentro.
		add_filter( 'elementor/export/kit/export-result', array( __CLASS__, 'export_result' ), 100, 2 );
	}

	// ── Identificadores ──────────────────────────────────────────────────────────────────────────────────────────

	/** Un identificador exacto del motor con su nombre propio; lo demás, igual. */
	public static function id_out( string $id ): string {
		$types = Map::types();
		if ( isset( $types[ $id ] ) ) {
			return $types[ $id ];
		}
		if ( 0 === strpos( $id, '_elementor_' ) && Map::engine_meta( substr( $id, 11 ) ) ) {
			return Map::META_OUT . substr( $id, 11 );
		}
		return (string) Exports::template_out( $id );
	}

	/** La vuelta de `id_out()`: sólo deshace lo que la salida produce (`_dg_precio` ajena entra igual). */
	public static function id_in( string $id ): string {
		if ( 0 === strpos( $id, 'digitalisimo_' ) ) {
			$back = array_search( $id, Map::types(), true );
			if ( is_string( $back ) ) {
				return $back;
			}
			return (string) Exports::template_in( $id );
		}
		if ( 0 === strpos( $id, Map::META_OUT ) && Map::engine_meta( substr( $id, strlen( Map::META_OUT ) ) ) ) {
			return '_elementor_' . substr( $id, strlen( Map::META_OUT ) );
		}
		return $id;
	}

	/** Ruta de una entrada: cada tramo (o su nombre sin `.json`/`.xml`) que sea un tipo o taxonomía del motor. */
	public static function path( string $path, bool $out ): string {
		$parts = explode( '/', $path );
		foreach ( $parts as $i => $part ) {
			$ext  = '';
			$base = $part;
			if ( preg_match( '/^(.+)(\.(?:json|xml))$/', $part, $m ) ) {
				$base = $m[1];
				$ext  = $m[2];
			}
			$new = $out ? self::id_out( $base ) : self::id_in( $base );
			// Sólo tipos y taxonomías en las rutas: una plantilla de página o una meta nunca nombran una carpeta.
			if ( $new !== $base && ( $out ? isset( Map::types()[ $base ] ) : in_array( $base, Map::types(), true ) ) ) {
				$parts[ $i ] = $new . $ext;
			}
		}
		return implode( '/', $parts );
	}

	// ── JSON ─────────────────────────────────────────────────────────────────────────────────────────────────────

	/** ¿Es un documento (`templates/<x>.json`, `content/<tipo>/<x>.json`)? */
	private static function is_document( string $path ): bool {
		return (bool) preg_match( '#^(?:templates/[^/]+|content/[^/]+/[^/]+)\.json$#', $path );
	}

	/**
	 * Los datos de una entrada JSON del kit con los nombres de un lado o del otro. Acepta arrays (el importador) y
	 * objetos de `json_decode()` sin `true` (la salida, que así conserva `{}` y `[]` como estaban).
	 *
	 * @param mixed  $data Datos decodificados.
	 * @param string $path Ruta relativa a la raíz del kit.
	 * @param bool   $out  true: nombres propios; false: los del motor.
	 * @return mixed
	 */
	public static function data( $data, string $path, bool $out ) {
		if ( ! is_array( $data ) && ! is_object( $data ) ) {
			return $data;
		}
		$fn = $out ? array( __CLASS__, 'id_out' ) : array( __CLASS__, 'id_in' );
		if ( self::is_document( $path ) ) {
			foreach ( array( 'settings', 'page_settings' ) as $key ) {
				$settings = self::get( $data, $key );
				if ( is_array( $settings ) || is_object( $settings ) ) {
					$data = self::set( $data, $key, self::map( $settings, $out ? array( Exports::class, 'template_out' ) : array( Exports::class, 'template_in' ), false, true ) );
				}
			}
			$meta = self::get( $data, 'metadata' );
			if ( is_array( $meta ) || is_object( $meta ) ) {
				$data = self::set( $data, 'metadata', self::map( $meta, $fn, true, false ) );
			}
			return $data;
		}
		if ( 'digitalisimo/urls.json' === $path ) {
			return self::map(
				$data,
				static function ( string $item ) use ( $fn, $out ): string {
					return self::url_ids( $item, $fn, $out );
				},
				true,
				true
			);
		}
		$type = static function ( $id ) use ( $out ) {
			if ( ! is_string( $id ) ) {
				return $id;
			}
			$types = Map::types();
			if ( $out ) {
				return $types[ $id ] ?? $id;
			}
			$back = array_search( $id, $types, true );
			return is_string( $back ) ? $back : $id;
		};
		if ( 'manifest.json' === $path ) {
			// Sólo lo estructural: la marca de versión, los tipos (claves de `content`, `wp-content` y `taxonomies`), las
			// taxonomías que lista cada tipo y la de cada término de `content`. Títulos, textos y lo demás, igual.
			$from = $out ? self::VERSION_KEY : self::VERSION_OUT;
			$to   = $out ? self::VERSION_OUT : self::VERSION_KEY;
			if ( self::has( $data, $from ) && ! self::has( $data, $to ) ) {
				$data = self::rename( $data, $from, $to );
			}
			foreach ( array( 'content', 'wp-content', 'taxonomies' ) as $key ) {
				$list = self::get( $data, $key );
				if ( is_array( $list ) || is_object( $list ) ) {
					$data = self::set( $data, $key, self::map( $list, $type, true, false ) );
				}
			}
			$taxonomies = self::get( $data, 'taxonomies' );
			if ( is_array( $taxonomies ) || is_object( $taxonomies ) ) {
				foreach ( ( is_object( $taxonomies ) ? get_object_vars( $taxonomies ) : $taxonomies ) as $post_type => $names ) {
					$taxonomies = self::set( $taxonomies, (string) $post_type, self::each( $names, static function ( $tax ) use ( $type ) {
						return is_string( $tax ) ? $type( $tax ) : self::field( $tax, 'name', $type );
					} ) );
				}
				$data = self::set( $data, 'taxonomies', $taxonomies );
			}
			$content = self::get( $data, 'content' );
			if ( is_array( $content ) || is_object( $content ) ) {
				foreach ( ( is_object( $content ) ? get_object_vars( $content ) : $content ) as $post_type => $items ) {
					$content = self::set( $content, (string) $post_type, self::each( $items, static function ( $item ) use ( $type ) {
						$terms = self::get( $item, 'terms' );
						return is_array( $terms ) || is_object( $terms ) ? self::set( $item, 'terms', self::each( $terms, static function ( $term ) use ( $type ) {
							return self::field( $term, 'taxonomy', $type );
						} ) ) : $item;
					} ) );
				}
				$data = self::set( $data, 'content', $content );
			}
			return $data;
		}
		if ( 'site-settings.json' === $path ) {
			// La plantilla de página (`template`, `default_page_template`); el resto de los ajustes, igual.
			$settings = self::get( $data, 'settings' );
			if ( is_array( $settings ) || is_object( $settings ) ) {
				$data = self::set( $data, 'settings', self::map( $settings, $out ? array( Exports::class, 'template_out' ) : array( Exports::class, 'template_in' ), false, true ) );
			}
			return $data;
		}
		if ( preg_match( '#^taxonomies/[^/]+\.json$#', $path ) ) {
			// Cada término: sólo su `taxonomy`; nombre, slug y descripción son del cliente.
			return self::each( $data, static function ( $term ) use ( $type ) {
				return self::field( $term, 'taxonomy', $type );
			} );
		}
		// Lo demás (partes propias de `digitalisimo/`, archivos de otros complementos): contenido del cliente, igual.
		return $data;
	}

	/** Cada elemento de una lista (arreglo u objeto) con `$fn`; lo que no es lista, igual. */
	private static function each( $list, callable $fn ) {
		if ( ! is_array( $list ) && ! is_object( $list ) ) {
			return $list;
		}
		foreach ( ( is_object( $list ) ? get_object_vars( $list ) : $list ) as $key => $item ) {
			$list = self::set( $list, (string) $key, $fn( $item ) );
		}
		return $list;
	}

	/** El campo `$key` de un arreglo u objeto pasado por `$fn`, si es texto. */
	private static function field( $item, string $key, callable $fn ) {
		if ( ( is_array( $item ) || is_object( $item ) ) && is_string( self::get( $item, $key ) ) ) {
			return self::set( $item, $key, $fn( self::get( $item, $key ) ) );
		}
		return $item;
	}

	/**
	 * `digitalisimo/urls.json`: la clave `<tipo>:<id>` y, en la ruta del permalink sin URL amigables,
	 * `?<tipo>=<slug>` (la variable de consulta del tipo es su nombre).
	 */
	private static function url_ids( string $item, callable $fn, bool $out ): string {
		if ( preg_match( '/^([a-z0-9_-]+):([0-9]+)$/', $item, $m ) ) {
			return $fn( $m[1] ) . ':' . $m[2];
		}
		$types = $out ? Map::types() : array_flip( Map::types() );
		return (string) preg_replace_callback(
			'/([?&])([a-z0-9_-]+)=/',
			static function ( $m ) use ( $types ) {
				return $m[1] . ( $types[ $m[2] ] ?? $m[2] ) . '=';
			},
			$item
		);
	}

	private static function map( $value, callable $fn, bool $keys, bool $values ) {
		$out = is_object( $value ) ? new \stdClass() : array();
		foreach ( (is_object( $value ) ? get_object_vars( $value ) : $value) as $key => $item ) {
			$new_key = $keys && is_string( $key ) ? $fn( $key ) : $key;
			if ( $new_key !== $key && self::has( $value, $new_key ) ) {
				$new_key = $key;
			}
			$item = $values && is_string( $item ) ? $fn( $item ) : $item;
			if ( is_object( $out ) ) {
				$out->{$new_key} = $item;
			} else {
				$out[ $new_key ] = $item;
			}
		}
		return $out;
	}

	private static function get( $data, string $key ) {
		return is_object( $data ) ? ( $data->{$key} ?? null ) : ( $data[ $key ] ?? null );
	}

	private static function has( $data, $key ): bool {
		return is_object( $data ) ? property_exists( $data, (string) $key ) : array_key_exists( $key, $data );
	}

	private static function set( $data, string $key, $value ) {
		if ( is_object( $data ) ) {
			$data->{$key} = $value;
		} else {
			$data[ $key ] = $value;
		}
		return $data;
	}

	/** Cambia el nombre de una clave sin moverla de lugar. */
	private static function rename( $data, string $from, string $to ) {
		$out = is_object( $data ) ? new \stdClass() : array();
		foreach ( (is_object( $data ) ? get_object_vars( $data ) : $data) as $key => $item ) {
			$key = $from === $key ? $to : $key;
			if ( is_object( $out ) ) {
				$out->{$key} = $item;
			} else {
				$out[ $key ] = $item;
			}
		}
		return $out;
	}

	// ── Kit de salida ────────────────────────────────────────────────────────────────────────────────────────────

	/** El texto de una entrada con los nombres propios; null si no cambia (así no se reescribe lo que no hace falta). */
	public static function entry_out( string $path, string $text ): ?string {
		if ( false === stripos( $text, 'elementor' ) ) {
			return null;
		}
		if ( preg_match( '/\.xml$/i', $path ) ) {
			$new = Exports::wxr( $text );
			return $new === $text ? null : $new;
		}
		if ( ! preg_match( '/\.json$/i', $path ) ) {
			return null;
		}
		$data = json_decode( $text );
		if ( null === $data || ( ! is_array( $data ) && ! is_object( $data ) ) ) {
			return null;
		}
		$flags  = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;
		$before = json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- mismo formato que el kit.
		// `data()` puede cambiar en su lugar los objetos de `json_decode()`: se compara lo escrito antes y después.
		$json = json_encode( self::data( $data, $path, true ), $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return is_string( $json ) && $json !== $before ? $json : null;
	}

	/**
	 * Reescribe en su lugar el ZIP de un kit con los nombres propios. La raíz del kit es la carpeta de `manifest.json`
	 * (la raíz del ZIP o una sola subcarpeta). Los medios y lo que no cambia se copian tal cual.
	 */
	public static function zip_out( string $file ): bool {
		if ( ! class_exists( '\ZipArchive' ) || ! is_file( $file ) ) {
			return false;
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return false;
		}
		$prefix = '';
		if ( false === $zip->locateName( 'manifest.json' ) ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$name = (string) $zip->getNameIndex( $i );
				if ( preg_match( '#^([^/]+/)manifest\.json$#', $name, $m ) ) {
					$prefix = $m[1];
					break;
				}
			}
		}
		$changes = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$name = (string) $zip->getNameIndex( $i );
			if ( '' !== $prefix && 0 !== strpos( $name, $prefix ) ) {
				continue;
			}
			$relative = (string) substr( $name, strlen( $prefix ) );
			if ( '' === $relative || '/' === substr( $relative, -1 ) || 0 === strpos( $relative, 'digitalisimo/media/' ) || 0 === strpos( $relative, 'digitalisimo/files/' ) ) {
				continue;
			}
			$target = self::path( $relative, true );
			$text   = null;
			if ( preg_match( '/\.(?:json|xml)$/i', $relative ) ) {
				$data = $zip->getFromIndex( $i );
				$text = is_string( $data ) ? self::entry_out( $relative, $data ) : null;
			}
			if ( null !== $text || $target !== $relative ) {
				$changes[ $i ] = array( $prefix . $target, $text );
			}
		}
		foreach ( $changes as $i => $change ) {
			if ( null !== $change[1] ) {
				$name = (string) $zip->getNameIndex( $i );
				$zip->deleteIndex( $i );
				$zip->addFromString( $change[0], $change[1] );
				unset( $name );
			} else {
				$zip->renameIndex( $i, $change[0] );
			}
		}
		return $zip->close();
	}

	/**
	 * `elementor/export/kit/export-result` (100), con la marca en vigor: el ZIP en base64 que baja el navegador sale con
	 * los nombres propios, y el manifiesto que ve la App también. Lo que no es un archivo (p. ej. la nube) pasa igual.
	 *
	 * @param mixed $result Resultado de la exportación.
	 * @param mixed $source `file`, `cloud`…
	 */
	public static function export_result( $result, $source = '' ) {
		if ( ! is_array( $result ) || ! isset( $result['file'] ) || ! is_string( $result['file'] ) || 'cloud' === $source || ! self::active() ) {
			return $result;
		}
		$bytes = base64_decode( $result['file'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- así lo arma el núcleo.
		if ( false === $bytes ) {
			return $result;
		}
		$tmp = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'kit.zip' ) : tempnam( sys_get_temp_dir(), 'kit' );
		if ( ! is_string( $tmp ) || '' === $tmp || false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporal propio.
			return $result;
		}
		try {
			if ( self::zip_out( $tmp ) ) {
				$new = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- temporal propio.
				if ( is_string( $new ) && '' !== $new ) {
					$result['file'] = base64_encode( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- así lo espera la App.
				}
			}
		} finally {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- temporal propio.
		}
		if ( isset( $result['manifest'] ) && is_array( $result['manifest'] ) ) {
			$result['manifest'] = self::data( $result['manifest'], 'manifest.json', true );
		}
		return $result;
	}

	/** WP-CLI (`wp digitalisimo-elements kit export`): el ZIP ya escrito, con la marca en vigor. */
	public static function export_file( string $file ): void {
		if ( self::active() ) {
			self::zip_out( $file );
		}
	}

	// ── Kit de entrada ───────────────────────────────────────────────────────────────────────────────────────────

	/**
	 * ¿Se aceptan los nombres propios en este kit? Si trae `digitalisimo_version` (sólo lo pone un kit exportado con la
	 * marca) o con la marca en vigor (N-2).
	 */
	public static function accepts( array $manifest ): bool {
		return array_key_exists( self::VERSION_OUT, $manifest ) || self::active();
	}

	/**
	 * Las entradas JSON del kit (ruta => datos, ya decodificadas por el guardián) con los nombres del motor, o null si el
	 * kit no se toca (N-2).
	 *
	 * @param array $files Ruta relativa => datos.
	 */
	public static function files_in( array $files ): ?array {
		$manifest = isset( $files['manifest.json'] ) && is_array( $files['manifest.json'] ) ? $files['manifest.json'] : array();
		if ( ! self::accepts( $manifest ) ) {
			return null;
		}
		$out = array();
		foreach ( $files as $path => $data ) {
			$path = (string) $path;
			$new  = self::path( $path, false );
			if ( isset( $out[ $new ] ) || ( $new !== $path && isset( $files[ $new ] ) ) ) {
				$new = $path; // Nunca pisa una entrada que ya trae el kit.
			}
			$out[ $new ] = self::data( $data, $path, false );
		}
		return $out;
	}

	/** Un WXR de `wp-content/` con los nombres del motor (la vuelta de `Exports::wxr()`). */
	public static function wxr_in( string $xml ): string {
		if ( false === strpos( $xml, 'digitalisimo_' ) && false === strpos( $xml, Map::META_OUT ) ) {
			return $xml;
		}
		$xml = (string) preg_replace_callback(
			'#(<wp:post_type><!\[CDATA\[|<wp:term_taxonomy><!\[CDATA\[|<wp:term_taxonomy>|<wp:category_nicename>|\sdomain=")(digitalisimo_[a-z0-9_]+)#',
			static function ( $m ) {
				$back = array_search( $m[2], Map::types(), true );
				return $m[1] . ( is_string( $back ) ? $back : $m[2] );
			},
			$xml
		);
		$xml = Exports::wxr_meta_keys(
			$xml,
			static function ( string $key ): string {
				$name = substr( $key, strlen( Map::META_OUT ) );
				return 0 === strpos( $key, Map::META_OUT ) && Map::engine_meta( $name ) ? '_elementor_' . $name : $key;
			}
		);
		return (string) preg_replace_callback(
			'#(<wp:meta_key><!\[CDATA\[_wp_page_template\]\]></wp:meta_key>\s*<wp:meta_value><!\[CDATA\[)(digitalisimo_[a-z_]+)#',
			static function ( $m ) {
				return $m[1] . Exports::template_in( $m[2] );
			},
			$xml
		);
	}
}
