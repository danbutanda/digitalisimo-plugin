<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-builder-tool.php';

/**
 * Las fuentes y los conjuntos de íconos propios del constructor, desde el Asistente y el MCP (`digitalisimo-ia/builder-assets`;
 * docs/ASSISTANT.md, «El diseño general»).
 *
 * Los archivos salen SÓLO de la biblioteca de medios de este sitio (ahí los deja también el chat): nunca de una dirección que
 * alguien escriba, porque no hay forma de garantizar que no apunte a la red de dentro del servidor. Se revisan antes de la
 * tarjeta y otra vez al aplicar, por lo que SON y no por cómo se llaman:
 *
 * - Fuente (font_problem()): la firma de sus primeros bytes, que el largo que declara sea el suyo y que sus tablas quepan.
 * - Conjunto de íconos (archive()): un .zip de Fontello o IcoMoon, entrada por entrada, sin abrirlo: sin rutas que salgan de su
 *   carpeta, sin enlaces, sin programas y con topes de cantidad y de tamaño ya descomprimido. Sus nombres se usan para la
 *   carpeta y las clases, así que sólo llevan letras, números y guiones. No se usa `extractTo()`: cada archivo que hace falta se
 *   lee, se revisa (fuentes por su firma, CSS sin cargas de fuera, SVG sin programas) y se escribe en una carpeta temporal
 *   propia; de ahí lo toma el propio constructor. Las páginas de demostración y los programas que trae el .zip no se copian.
 *
 * Quitar manda a la papelera (los archivos se quedan), y se dice en cuántas páginas se usa. Permiso: `manage_options`, el de
 * esas pantallas.
 */
final class Digitalisimo_AI_Builder_Assets extends Digitalisimo_AI_Builder_Tool {
	const NAME        = 'digitalisimo-ia/builder-assets';
	const CHANGES     = 'digitalisimo_ai_builder_assets_changes';
	const ERR         = 'digitalisimo_ia_builder_assets_';
	const ACTIONS     = array( 'add_font', 'update_font', 'add_icons', 'remove', 'undo' );
	const READS       = array( 'list', 'get' );
	const DESTRUCTIVE = array( 'remove' );
	const WHAT        = 'fuentes o íconos';
	const KEYS        = array(
		'list'        => array(),
		'get'         => array( 'id', 'desde' ),
		'add_font'    => array( 'family', 'files', 'variable' ),
		'update_font' => array( 'id', 'files', 'drop' ),
		'add_icons'   => array( 'file', 'title' ),
		'remove'      => array( 'id' ),
		'undo'        => array( 'change_id' ),
	);
	const FONT     = 'elementor_font';
	const ICONS    = 'elementor_icons';
	const FILES    = 'elementor_font_files';
	const FACE     = 'elementor_font_face';
	const CONFIG   = 'elementor_custom_icon_set_config';
	const FORMATS  = array( 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf' );
	const WEIGHTS  = array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' );
	const STYLES   = array( 'normal' => '', 'italic' => ' cursiva', 'oblique' => ' inclinada' );
	const FONT_MAX = 5242880;
	const ZIP_MAX  = 20971520;
	const ENTRIES  = 6000;
	/** Cuánto de una fuente hace falta leer para revisarla (cabecera y tabla de contenido). */
	const HEAD     = 4096;

	public static function definition() {
		return self::ability(
			'Fuentes e íconos propios',
			'Las fuentes subidas y los conjuntos de íconos del constructor: list y get leen (get da el nombre y cómo se usa cada ícono); add_font (family y files: [{file, weight 100 a 900, style normal|italic}], con file el número o el nombre del archivo .woff2, .woff o .ttf en la biblioteca de medios; variable {min, max} si es variable), update_font (files agrega o cambia grosores, drop quita: ["700 italic"]), add_icons (file: un .zip de Fontello o IcoMoon de la biblioteca), remove y undo. No descarga nada de una dirección: pide a la persona que suelte el archivo en el chat. Para usar una fuente, su nombre va en el ajuste de tipografía (digitalisimo-ia/builder-design para todo el sitio).',
			array(
				'id'       => array( 'type' => array( 'integer', 'string' ) ),
				'family'   => array( 'type' => 'string', 'maxLength' => 60 ),
				'title'    => array( 'type' => 'string', 'maxLength' => 80 ),
				'file'     => array( 'type' => array( 'integer', 'string' ) ),
				'files'    => array( 'type' => 'array', 'maxItems' => 40, 'items' => array( 'type' => 'object', 'properties' => array( 'file' => array( 'type' => array( 'integer', 'string' ) ), 'weight' => array( 'type' => array( 'integer', 'string' ) ), 'style' => array( 'type' => 'string' ) ), 'required' => array( 'file' ), 'additionalProperties' => false ) ),
				'variable' => array( 'type' => 'object', 'properties' => array( 'min' => array( 'type' => 'integer' ), 'max' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
				'drop'     => array( 'type' => 'array', 'maxItems' => 40, 'items' => array( 'type' => 'string', 'maxLength' => 30 ) ),
				'desde'    => array( 'type' => 'integer', 'minimum' => 0 ),
			)
		);
	}

	protected static function can( $action, array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( ! self::plugin() || ! post_type_exists( self::FONT ) || ! post_type_exists( self::ICONS ) ) {
			return self::error( 'off', 'Las fuentes y los íconos propios del constructor no están disponibles en este sitio.', 503 );
		}
		return current_user_can( 'manage_options' ) ? true : self::forbidden( 'Las fuentes y los íconos del sitio sólo los cambia quien lo administra.' );
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	private static function variants( $id ) {
		$files = get_post_meta( $id, self::FILES, true );
		return array_values( array_filter( is_array( $files ) ? $files : array(), 'is_array' ) );
	}

	private static function config( $id ) {
		$raw    = get_post_meta( $id, self::CONFIG, true );
		$config = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $config ) ? $config : array();
	}

	/** El grosor con su número: «normal» es 400 y «bold», 700. */
	private static function weight_of( $weight ) {
		$weight = (string) $weight;
		return array( '' => '400', 'normal' => '400', 'bold' => '700' )[ $weight ] ?? $weight;
	}

	/** «negrita cursiva», «normal». */
	private static function variant_words( array $row ) {
		if ( 'variable' === ( $row['font_type'] ?? '' ) ) {
			return 'variable (de ' . (int) ( $row['variable_weight_min'] ?? 100 ) . ' a ' . (int) ( $row['variable_weight_max'] ?? 900 ) . ')';
		}
		$words  = array( '100' => 'muy delgada', '200' => 'extra delgada', '300' => 'delgada', '400' => 'normal', '500' => 'media', '600' => 'seminegrita', '700' => 'negrita', '800' => 'extra negrita', '900' => 'muy negra' );
		$weight = self::weight_of( $row['font_weight'] ?? '' );
		return ( $words[ $weight ] ?? $weight ) . ( self::STYLES[ (string) ( $row['font_style'] ?? 'normal' ) ] ?? '' );
	}

	/** Una fuente o un conjunto de íconos, para contar quién lo usa. */
	private static function thing( $post ) {
		$config = self::FONT === $post->post_type ? array() : self::config( $post->ID );
		return self::FONT === $post->post_type ? array( 'kind' => 'font', 'id' => (string) $post->post_title ) : array( 'kind' => 'icons', 'id' => (string) ( $config['name'] ?? '' ), 'prefix' => (string) ( $config['prefix'] ?? '' ), 'names' => (array) ( $config['icons'] ?? array() ) );
	}

	private static function uses( $post ) {
		return Digitalisimo_AI_Design_Uses::of( array( self::thing( $post ) ) )[0];
	}

	private static function row( $post, $uses = null ) {
		$uses = $uses ? $uses : self::uses( $post );
		$more = array( 'paginas' => $uses['count'] ) + ( $uses['kit'] ? array( 'en_todo_el_sitio' => true ) : array() ) + ( $uses['by'] ? array( 'en_estilos_o_codigo' => count( $uses['by'] ) ) : array() ) + ( $uses['capped'] ? array( 'hay_mas_sin_contar' => true ) : array() );
		if ( self::FONT === $post->post_type ) {
			return array( 'id' => (int) $post->ID, 'fuente' => (string) $post->post_title, 'grosores' => array_map( array( __CLASS__, 'variant_words' ), self::variants( $post->ID ) ) ) + $more;
		}
		$config = self::config( $post->ID );
		return array( 'id' => (int) $post->ID, 'iconos' => (string) $post->post_title, 'library' => (string) ( $config['name'] ?? '' ), 'cuantos' => (int) ( $config['count'] ?? 0 ) ) + $more;
	}

	protected static function read( $action, array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( 'list' === $action ) {
			$all = get_posts( array( 'post_type' => array( self::FONT, self::ICONS ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
			$out = array( 'fuentes' => array(), 'iconos' => array() );
			$uses = Digitalisimo_AI_Design_Uses::of( array_map( array( __CLASS__, 'thing' ), $all ) ); // Todos en una sola pasada.
			foreach ( $all as $n => $post ) {
				$out[ self::FONT === $post->post_type ? 'fuentes' : 'iconos' ][] = self::row( $post, $uses[ $n ] );
			}
			return $out + array( 'nota' => 'Además están las fuentes de Google y las del sistema, y los íconos que ya trae el constructor.' );
		}
		$post = self::one( $input['id'] ?? null );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$out = self::row( $post );
		if ( self::ICONS === $post->post_type ) {
			$config = self::config( $post->ID );
			$names  = array_values( array_filter( array_map( 'strval', (array) ( $config['icons'] ?? array() ) ), 'strlen' ) );
			$from   = max( 0, (int) ( $input['desde'] ?? 0 ) );
			$first  = (string) strtok( (string) ( $names[0] ?? 'nombre' ), ',' );
			$out   += array( 'nombres' => array_slice( $names, $from, 300 ), 'como_se_usa' => array( 'value' => trim( (string) ( $config['displayPrefix'] ?? '' ) . ' ' . (string) ( $config['prefix'] ?? '' ) . $first ), 'library' => (string) ( $config['name'] ?? '' ) ) );
			if ( count( $names ) > $from + 300 ) {
				$out['sigue_desde'] = $from + 300;
			}
		}
		return $out;
	}

	/** Una fuente o un conjunto de íconos, por su número o su nombre. */
	private static function one( $wanted, array $types = array( self::FONT, self::ICONS ) ) {
		$what = 1 === count( $types ) ? ( self::FONT === $types[0] ? 'ninguna fuente' : 'ningún conjunto de íconos' ) : 'ninguna fuente ni conjunto de íconos';
		$last = null;
		foreach ( $types as $type ) {
			$post = self::find_post( $wanted, $type, $what, array( 'publish', 'draft', 'private' ) );
			if ( ! is_wp_error( $post ) ) {
				return $post;
			}
			$last = $last ? $last : $post;
		}
		return $last;
	}

	/* ------------------------------------------------------------------ */
	/* Los archivos.                                                        */
	/* ------------------------------------------------------------------ */

	private static function screen( $type ) {
		return admin_url( 'edit.php?post_type=' . $type );
	}

	/** «.woff2, .woff o .ttf» */
	private static function dotted( array $exts ) {
		return self::join( array_map( function ( $e ) { return '.' . $e; }, $exts ), ' o ' );
	}

	/**
	 * Un archivo de la biblioteca de este sitio, por su número o su nombre: su ruta de verdad, dentro de la carpeta de subidas.
	 *
	 * @return array{id:int,path:string,url:string,name:string,ext:string}|WP_Error
	 */
	private static function library_file( $wanted, array $exts, $type ) {
		$help = ' Suéltalo en el chat o súbelo en ' . self::screen( $type ) . '.';
		if ( is_string( $wanted ) && preg_match( '#^\s*(https?:)?//|^\s*(data|file|ftp|php|phar|zip):#i', $wanted ) ) {
			return self::error( 'address', 'No descargo archivos de una dirección.' . $help );
		}
		$post = is_numeric( $wanted ) ? get_post( (int) $wanted ) : null;
		if ( ! is_numeric( $wanted ) && is_string( $wanted ) && '' !== trim( $wanted ) ) {
			$found = array();
			foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 300, 'orderby' => 'date', 'order' => 'DESC' ) ) as $one ) {
				$base = wp_basename( (string) get_attached_file( $one->ID ) );
				if ( in_array( strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) ), $exts, true ) && in_array( self::norm( $wanted ), array( self::norm( $base ), self::norm( pathinfo( $base, PATHINFO_FILENAME ) ), self::norm( $one->post_title ) ), true ) ) {
					$found[] = $one;
				}
			}
			if ( count( $found ) > 1 ) {
				return self::error( 'ambiguous', 'Hay ' . count( $found ) . ' archivos «' . self::clip( $wanted, 60 ) . '» en la biblioteca: di el número (' . implode( ', ', array_map( function ( $p ) { return (int) $p->ID; }, array_slice( $found, 0, 8 ) ) ) . ').' );
			}
			$post = $found[0] ?? null;
		}
		if ( ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status ) {
			return self::error( 'no_file', 'No encontré ese archivo en la biblioteca de medios (' . self::dotted( $exts ) . ').' . $help, 404 );
		}
		$path    = (string) get_attached_file( $post->ID );
		$uploads = wp_upload_dir( null, false );
		$real    = '' !== $path && false === strpos( $path, '://' ) ? realpath( $path ) : false;
		$root    = realpath( (string) ( $uploads['basedir'] ?? '' ) );
		$name    = wp_basename( $path );
		$ext     = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( false === $real || false === $root || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) || ! is_file( $real ) || ! is_readable( $real ) ) {
			return self::error( 'no_file', 'Ese archivo no está en la carpeta de subidas de este sitio.' . $help, 404 );
		}
		if ( ! in_array( $ext, $exts, true ) ) {
			return self::error( 'format', '«' . self::clip( $name, 60 ) . '» no sirve: aquí van ' . self::dotted( $exts ) . ( 'otf' === $ext ? ' (una .otf hay que convertirla a .woff2)' : '' ) . '.' );
		}
		return array( 'id' => (int) $post->ID, 'path' => $real, 'url' => (string) wp_get_attachment_url( $post->ID ), 'name' => $name, 'ext' => $ext );
	}

	/** El principio de un archivo. */
	private static function head( $path, $bytes = self::HEAD ) {
		return (string) file_get_contents( $path, false, null, 0, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- un archivo de este servidor.
	}

	/**
	 * ¿Es de verdad una fuente de ese formato? Por su firma y su tabla de contenido, nunca por el nombre. '' o por qué no.
	 *
	 * @param string $data Los bytes del archivo (al menos los primeros HEAD).
	 */
	public static function font_problem( $data, $size, $ext ) {
		$no = 'no es una fuente .' . $ext . ' de verdad (su contenido no lo es)';
		if ( strlen( $data ) < 48 ) {
			return $no;
		}
		$magic = substr( $data, 0, 4 );
		$u32   = function ( $at ) use ( $data ) { return strlen( $data ) >= $at + 4 ? unpack( 'N', substr( $data, $at, 4 ) )[1] : -1; };
		$u16   = function ( $at ) use ( $data ) { return strlen( $data ) >= $at + 2 ? unpack( 'n', substr( $data, $at, 2 ) )[1] : -1; };
		if ( 'woff2' === $ext || 'woff' === $ext ) {
			$tables = $u16( 12 );
			if ( ( 'woff2' === $ext ? 'wOF2' : 'wOFF' ) !== $magic || (int) $u32( 8 ) !== (int) $size || $tables < 1 || $tables > 200 || ! in_array( substr( $data, 4, 4 ), array( "\x00\x01\x00\x00", 'OTTO', 'true', 'ttcf' ), true ) ) {
				return $no;
			}
			for ( $i = 0; 'woff' === $ext && $i < $tables; $i++ ) {
				$at = 44 + 20 * $i;
				if ( $u32( $at + 4 ) < 44 || $u32( $at + 4 ) + $u32( $at + 8 ) > $size ) {
					return $no;
				}
			}
			return '';
		}
		$tables = $u16( 4 );
		if ( ! in_array( $magic, 'otf' === $ext ? array( 'OTTO' ) : array( "\x00\x01\x00\x00", 'true' ), true ) || $tables < 4 || $tables > 200 ) {
			return $no;
		}
		$seen = array();
		for ( $i = 0; $i < $tables; $i++ ) {
			$at                              = 12 + 16 * $i;
			$seen[ substr( $data, $at, 4 ) ] = true;
			if ( $u32( $at + 8 ) < 12 || $u32( $at + 8 ) + $u32( $at + 12 ) > $size ) {
				return $no;
			}
		}
		return isset( $seen['cmap'], $seen['head'] ) ? '' : $no;
	}

	/** Las filas de `files`, con cada archivo ya revisado y juntas las del mismo grosor y estilo. @return array|WP_Error */
	private static function font_rows( $files, $variable = null ) {
		if ( ! is_array( $files ) || ! $files || array_keys( $files ) !== range( 0, count( $files ) - 1 ) ) {
			return self::error( 'files', 'Falta files: [{"file": número o nombre en la biblioteca, "weight": 400, "style": "normal"}].' );
		}
		$out = array();
		foreach ( $files as $one ) {
			$one = is_object( $one ) ? (array) $one : $one;
			if ( ! is_array( $one ) || array_diff( array_keys( $one ), array( 'file', 'weight', 'style' ) ) ) {
				return self::error( 'files', 'En files cada fila lleva file, weight y style, y nada más.' );
			}
			$file = self::library_file( $one['file'] ?? '', array_keys( self::FORMATS ), self::FONT );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$size = (int) filesize( $file['path'] );
			if ( $size > self::FONT_MAX ) {
				return self::error( 'size', '«' . self::clip( $file['name'], 60 ) . '» pesa demasiado para una fuente (más de 5 MB): haría lento todo el sitio.' );
			}
			$bad = self::font_problem( self::head( $file['path'] ), $size, $file['ext'] );
			if ( '' !== $bad ) {
				return self::error( 'format', '«' . self::clip( $file['name'], 60 ) . '» ' . $bad . '. No cambié nada.' );
			}
			$weight = (string) ( $one['weight'] ?? '400' );
			$style  = (string) ( $one['style'] ?? 'normal' );
			if ( ! in_array( $weight, self::WEIGHTS, true ) || ! isset( self::STYLES[ $style ] ) ) {
				return self::error( 'files', 'weight va de 100 a 900 (de cien en cien) y style es normal o italic.' );
			}
			$weight = self::weight_of( $weight );
			$key    = $variable ? 'variable ' . $style : $weight . ' ' . $style;
			if ( isset( $out[ $key ][ $file['ext'] ] ) ) {
				return self::error( 'files', 'Hay dos archivos .' . $file['ext'] . ' para el mismo grosor y estilo (' . $key . ').' );
			}
			$base                        = $variable ? array( 'font_type' => 'variable', 'font_weight' => 'normal', 'font_style' => $style, 'variable_weight' => 'yes', 'variable_weight_min' => (string) $variable['min'], 'variable_weight_max' => (string) $variable['max'] ) : array( 'font_type' => '', 'font_weight' => $weight, 'font_style' => $style );
			$out[ $key ]                 = $out[ $key ] ?? $base;
			$out[ $key ][ $file['ext'] ] = array( 'id' => (string) $file['id'], 'url' => $file['url'] );
		}
		return $out;
	}

	/** Las filas guardadas de una fuente, por «grosor estilo». */
	private static function keyed( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[ ( 'variable' === ( $row['font_type'] ?? '' ) ? 'variable' : self::weight_of( $row['font_weight'] ?? '' ) ) . ' ' . (string) ( $row['font_style'] ?? 'normal' ) ] = $row;
		}
		return $out;
	}

	/**
	 * Un .zip de íconos, revisado sin abrirlo. `files`: ruta dentro del conjunto => posición en el .zip (sólo lo que se copia).
	 *
	 * @return array{kind:string,name:string,prefix:string,count:int,files:array,hash:string}|WP_Error
	 */
	private static function archive( array $file ) {
		$bad = function ( $why ) use ( $file ) { return self::error( 'archive', '«' . self::clip( $file['name'], 60 ) . '» no se puede usar: ' . $why . '. No cambié nada.' ); };
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::error( 'no_zip', 'Este servidor no puede abrir archivos .zip: súbelo en ' . self::screen( self::ICONS ) . '.', 409 );
		}
		if ( filesize( $file['path'] ) > self::ZIP_MAX || "PK\x03\x04" !== self::head( $file['path'], 4 ) ) {
			return $bad( 'no es un .zip de verdad o pesa más de 20 MB' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file['path'] ) ) {
			return $bad( 'está dañado' );
		}
		try {
			$amount = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			if ( $amount < 1 || $amount > self::ENTRIES ) {
				return $bad( 'trae demasiados archivos' );
			}
			$all   = array();
			$total = 0;
			for ( $i = 0; $i < $amount; $i++ ) {
				$stat = $zip->statIndex( $i );
				$name = (string) ( $stat['name'] ?? '' );
				if ( '' === $name || 0 === strpos( $name, '__MACOSX/' ) || '.DS_Store' === basename( $name ) ) {
					continue;
				}
				if ( preg_match( '#(^|/)\.\.?(/|$)|^/|^[a-z]:|\\\\|[\x00-\x1f]#i', $name ) ) {
					return $bad( 'trae rutas que salen de su carpeta' );
				}
				$system = 0;
				$mode   = 0;
				if ( $zip->getExternalAttributesIndex( $i, $system, $mode ) && ZipArchive::OPSYS_UNIX === $system && 0120000 === ( ( $mode >> 16 ) & 0170000 ) ) {
					return $bad( 'trae enlaces a otras carpetas' );
				}
				$total += (int) ( $stat['size'] ?? 0 );
				if ( $total > 3 * self::ZIP_MAX ) {
					return $bad( 'abierto pesa demasiado' );
				}
				if ( preg_match( '/\.(ph(p\d?|t|tml|ar|ps)|cgi|pl|py|rb|sh|bash|exe|dll|so|bat|cmd|com|jar|asp|aspx|jsp)(\.|$)/i', $name ) || preg_match( '#(^|/)\.[^/]+$#', $name ) ) {
					return $bad( 'trae un programa («' . self::clip( basename( $name ), 40 ) . '»), y un conjunto de íconos no lo lleva' );
				}
				if ( '/' !== substr( $name, -1 ) ) {
					$all[ $name ] = $i;
				}
			}
			// Todo dentro de una carpeta, o suelto.
			$tops = array_unique( array_map( function ( $n ) { return false === strpos( $n, '/' ) ? '' : substr( $n, 0, strpos( $n, '/' ) + 1 ); }, array_keys( $all ) ) );
			$root = 1 === count( $tops ) ? (string) reset( $tops ) : '';
			$here = array();
			foreach ( $all as $name => $i ) {
				$here[ substr( $name, strlen( $root ) ) ] = $i;
			}
			$found = self::describe_icons( function ( $name ) use ( $zip, $here ) { return isset( $here[ $name ] ) ? json_decode( (string) $zip->getFromIndex( $here[ $name ] ), true ) : null; } );
			if ( $found && '' === $found['name'] ) {
				return $bad( 'fontello' === $found['kind'] ? 'el conjunto no tiene nombre: escríbele uno en Fontello, en la casilla que está junto a «Download webfont», y descárgalo otra vez' : 'el conjunto no tiene nombre: pónselo en IcoMoon (Manage Projects) y descárgalo otra vez' );
			}
			if ( $found && ! empty( $found['suffix'] ) ) {
				return $bad( 'sus clases llevan el nombre por delante («llave-icono») y el constructor las busca al revés: en Fontello, en la llave de ajustes, quita «Use as suffix» y descárgalo otra vez' );
			}
			if ( ! $found || array_diff( $found['need'], array_keys( $here ) ) ) {
				return $bad( 'no es un conjunto de Fontello ni de IcoMoon (los de Fontastic se suben en ' . self::screen( self::ICONS ) . ')' );
			}
			// Con el nombre se hace la carpeta, y con el prefijo y los nombres, las clases.
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}$/', $found['name'] ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,29}$/', $found['prefix'] ) || ! preg_match( '/^\.?[A-Za-z0-9_-]{0,40}$/', $found['selector'] ?? '' ) ) {
				return $bad( 'su nombre o su prefijo llevan caracteres que no se admiten (van letras, números y guiones)' );
			}
			foreach ( $found['icons'] as $icon ) {
				// IcoMoon separa con comas los nombres de un mismo ícono.
				if ( ! is_string( $icon ) || ! preg_match( '/^[A-Za-z0-9_-]+(,\s*[A-Za-z0-9_-]+)*$/', $icon ) ) {
					return $bad( 'hay íconos con nombres que no se admiten' );
				}
			}
			$files = array();
			$font  = false;
			foreach ( $here as $name => $i ) {
				if ( ! preg_match( $found['keep'], $name ) || preg_match( '/[^A-Za-z0-9_.\/ -]/', $name ) ) {
					continue; // Demostraciones, instrucciones, .svg y .eot (basta la fuente) y lo que no hace falta: no se copia.
				}
				$why = self::inside_problem( $name, (string) $zip->getFromIndex( $i ), $found );
				if ( '' !== $why ) {
					return $bad( '«' . self::clip( basename( $name ), 40 ) . '» ' . $why );
				}
				$font           = $font || preg_match( '/\.(woff2?|ttf|otf)$/i', $name );
				$files[ $name ] = $i;
			}
			if ( ! $font ) {
				return $bad( 'no trae su fuente' );
			}
			return array( 'kind' => $found['kind'], 'name' => $found['name'], 'prefix' => $found['prefix'], 'count' => count( $found['icons'] ), 'families' => $found['families'], 'selector' => $found['selector'] ?? '', 'files' => $files, 'hash' => (string) hash_file( 'sha256', $file['path'] ) );
		} finally {
			$zip->close();
		}
	}

	/** De qué programa es el conjunto, cómo se llama y qué íconos trae, por su ficha. @param callable $json Lee un .json de dentro. */
	private static function describe_icons( callable $json ) {
		$text = function ( $value ) { return is_string( $value ) ? $value : ''; };
		$data = $json( 'config.json' );
		if ( is_array( $data ) && ! empty( $data['glyphs'] ) && is_array( $data['glyphs'] ) ) {
			$name = $text( $data['name'] ?? '' );
			return array( 'kind' => 'fontello', 'name' => $name, 'prefix' => $text( $data['css_prefix_text'] ?? '' ), 'suffix' => ! empty( $data['css_use_suffix'] ), 'icons' => array_map( function ( $g ) { return is_array( $g ) ? ( $g['css'] ?? null ) : null; }, array_values( $data['glyphs'] ) ), 'need' => array( 'config.json', 'css/' . $name . '.css' ), 'keep' => '#^(config\.json|css/' . preg_quote( $name, '#' ) . '\.css|font/[^/]+\.(woff2?|ttf|otf))$#i', 'families' => array( $name ) );
		}
		$data = $json( 'selection.json' );
		if ( is_array( $data ) && ! empty( $data['icons'] ) && is_array( $data['icons'] ) ) {
			return array( 'kind' => 'icomoon', 'name' => $text( $data['metadata']['name'] ?? '' ), 'prefix' => $text( $data['preferences']['fontPref']['prefix'] ?? '' ), 'selector' => $text( $data['preferences']['fontPref']['classSelector'] ?? '' ), 'icons' => array_map( function ( $g ) { return is_array( $g ) ? ( $g['properties']['name'] ?? null ) : null; }, array_values( $data['icons'] ) ), 'need' => array( 'selection.json', 'style.css' ), 'keep' => '#^(selection\.json|style\.css|fonts/[^/]+\.(woff2?|ttf|otf))$#i', 'families' => array( $text( $data['metadata']['name'] ?? '' ), $text( $data['preferences']['fontPref']['metadata']['fontFamily'] ?? '' ) ) );
		}
		return null;
	}

	/**
	 * El CSS de un conjunto sólo declara su fuente y pinta sus íconos. Se lee entero, regla por regla, y se rechaza todo lo que
	 * no sea eso: buscar lo prohibido no basta, porque el CSS admite escribir lo mismo de muchas formas (`@\69mport`).
	 *
	 * @param array $set `prefix`, `selector` y `families` de su ficha.
	 */
	private static function css_problem( $body, array $set ) {
		$no   = 'su CSS lleva algo más que la fuente y sus íconos';
		// Los comentarios, sin confundirlos con lo que va entre comillas.
		$css  = (string) preg_replace_callback( '#"(?:[^"\\\\\n\r\f]|\\\\.)*"|\'(?:[^\'\\\\\n\r\f]|\\\\.)*\'|/\*.*?\*/|["\']#s', function ( $m ) { return '/' === $m[0][0] ? ' ' : ( 1 === strlen( $m[0] ) ? '<' : $m[0] ); }, $body ); // Unas comillas sin cerrar esconderían reglas: se rechazan.
		// El dibujo de cada ícono: content:"\e800". Lo único que lleva barra invertida.
		$css  = (string) preg_replace( '#\bcontent\s*:\s*(["\'])(?:\\\\[0-9a-f]{1,6}\s?|[^"\'\\\\{};<>\n]){0,8}\1#iu', 'content:none', $css );
		if ( '' === trim( $css ) || false !== strpos( $css, '\\' ) || false !== strpos( $css, '/*' ) || preg_match( '/[<\x00]/', $css ) ) {
			return $no;
		}
		$pre  = preg_quote( $set['prefix'], '#' );
		$own  = '' !== (string) ( $set['selector'] ?? '' ) ? '|\.' . preg_quote( ltrim( $set['selector'], '.' ), '#' ) : '';
		$one  = '#^i?(?:\[class(?:\^=(["\'])' . $pre . '\1|\*=(["\'])\s' . $pre . '\2)\]' . $own . '|\.' . $pre . '[A-Za-z0-9_-]+)(?:\s+\.path\d+)?(?:::?(?:before|after))?$#';
		$at   = 0;
		$css  = trim( $css );
		$fams = array_filter( array_map( array( __CLASS__, 'norm' ), (array) ( $set['families'] ?? array() ) ), 'strlen' );
		while ( $at < strlen( $css ) ) {
			if ( ! preg_match( '/\G\s*([^{}]+)\{([^{}]*)\}\s*/A', $css, $m, 0, $at ) ) {
				return $no;
			}
			$at  += strlen( $m[0] );
			$face = '@font-face' === strtolower( trim( $m[1] ) );
			foreach ( $face ? array() : explode( ',', $m[1] ) as $selector ) {
				if ( 'i' === strtolower( trim( $selector ) ) ) {
					return 'le pondría su letra a todas las etiquetas <i> de tu sitio: en IcoMoon, en los ajustes de la fuente (CSS Selector), elige «Use attribute selectors» o «Use a class» en lugar de «Use i (tag)» y descárgalo otra vez';
				}
				if ( ! preg_match( $one, trim( $selector ) ) ) {
					return $no;
				}
			}
			$rest = $m[2];
			if ( $face ) {
				if ( preg_match_all( '#url\(\s*(["\']?)([^"\'()]*)\1\s*\)#i', $rest, $urls ) ) {
					foreach ( $urls[2] as $to ) {
						if ( ! preg_match( '#^((\.\./)?fonts?/[A-Za-z0-9_. -]+([?\#][A-Za-z0-9_=&\#-]*)?|data:(application/(octet-stream|(x-)?font-[a-z0-9]+)|font/[a-z0-9]+)[;,][A-Za-z0-9+/=;,-]*)$#i', $to ) ) {
							return 'su CSS trae archivos de otro lado';
						}
					}
				}
				$rest = (string) preg_replace( '#url\(\s*(["\']?)([^"\'()]*)\1\s*\)|\bformat\(\s*["\']?[a-z0-9 -]+["\']?\s*\)#i', '', $rest );
				// Con el nombre de otra letra la cambiaría en todo el sitio.
				if ( 1 !== substr_count( strtolower( $rest ), 'font-family' ) || ! preg_match( '/font-family\s*:\s*["\']?([^"\';]+)/i', $rest, $family ) || ! in_array( self::norm( $family[1] ), $fams, true ) ) {
					return 'su fuente no se llama como el conjunto';
				}
			}
			$rest = (string) preg_replace( '/\b(rgb|hsl)a?\([0-9.,%\s\/]+\)/i', '', $rest );
			if ( preg_match( '/[(@]/', $rest ) || preg_match( '/(^|;)\s*(behavior|-moz-binding)\s*:/i', $rest ) ) {
				return $no;
			}
		}
		return '';
	}

	/** Un archivo de dentro del conjunto, por lo que es: '' o por qué no. */
	private static function inside_problem( $name, $body, array $set = array() ) {
		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'woff', 'woff2', 'ttf', 'otf' ), true ) ) {
			return self::font_problem( $body, strlen( $body ), $ext );
		}
		if ( preg_match( '/<\?(php|=)/i', $body ) ) {
			return 'lleva un programa dentro';
		}
		if ( 'json' === $ext ) {
			return is_array( json_decode( $body, true ) ) ? '' : 'está dañado';
		}
		if ( 'css' === $ext ) {
			return self::css_problem( $body, $set );
		}
		return 'no hace falta en un conjunto de íconos';
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		switch ( (string) $input['action'] ) {
			case 'remove':
				return self::plan_remove( $input );
			case 'add_icons':
				return self::plan_icons( $input );
			case 'add_font':
				return self::plan_font( $input );
		}
		return self::plan_variants( $input );
	}

	private static function all_of( $type ) {
		return get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 200 ) );
	}

	private static function plan_remove( array $input ) {
		$post = self::one( $input['id'] ?? null );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
			return self::error( 'no_trash', 'Este sitio no tiene papelera: se borraría para siempre. Hazlo en ' . self::screen( $post->post_type ) . '.', 409 );
		}
		$font = self::FONT === $post->post_type;
		return array( 'action' => 'remove', 'id' => (int) $post->ID, 'type' => $post->post_type, 'title' => (string) $post->post_title, 'uses' => self::uses( $post ) );
	}

	private static function plan_icons( array $input ) {
		if ( ! function_exists( 'get_filesystem_method' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method() ) {
			return self::error( 'filesystem', 'Este servidor no deja que WordPress escriba archivos sin una clave: súbelo en ' . self::screen( self::ICONS ) . '.', 409 );
		}
		$file  = self::library_file( $input['file'] ?? '', array( 'zip' ), self::ICONS );
		$icons = is_wp_error( $file ) ? $file : self::archive( $file );
		if ( is_wp_error( $icons ) ) {
			return $icons;
		}
		foreach ( self::all_of( self::ICONS ) as $other ) {
			if ( (string) ( self::config( $other->ID )['prefix'] ?? '' ) === $icons['prefix'] ) {
				return self::error( 'prefix', 'El conjunto «' . self::clip( $other->post_title, 40 ) . '» ya usa el mismo prefijo («' . $icons['prefix'] . '»): los dos se estorbarían y saldrían íconos cambiados. Descárgalo otra vez con otro prefijo.', 409 );
			}
		}
		$title = self::clean( $input['title'] ?? '', 80 );
		return array( 'action' => 'add_icons', 'file' => $file, 'icons' => array_diff_key( $icons, array( 'files' => 1 ) ), 'title' => '' !== $title ? $title : ucwords( str_replace( array( '-', '_' ), ' ', $icons['name'] ) ) );
	}

	private static function plan_font( array $input ) {
		$family = trim( (string) preg_replace( '/\s+/u', ' ', is_scalar( $input['family'] ?? null ) ? (string) $input['family'] : '' ) );
		// El nombre va dentro del CSS de cada página, entre comillas dobles: nada que las cierre ni que abra otra cosa.
		if ( ! preg_match( Digitalisimo_AI_Widget_Schema::FONT_NAME, $family ) ) {
			return self::error( 'family', 'Falta family: el nombre de la fuente. Empieza con una letra o un número y lleva letras, números, espacios, guiones y, si su nombre los tiene, & \' ( ) + /.' );
		}
		// En las piezas del editor nuevo el constructor sólo le pone comillas a un nombre con espacios: sin ellas, uno con otro signo (o
		// que empieza con un número) no se entiende y se lleva los demás estilos de la pieza.
		if ( ! preg_match( '/\s/u', $family ) && ! preg_match( '/^[\p{L}_][\p{L}\p{M}\p{N}_-]*$/u', $family ) ) {
			return self::error( 'family', 'Con el nombre «' . $family . '» se romperían los estilos de las piezas del editor nuevo que lleven esa fuente. Usa uno con espacio («' . $family . ' Sitio») o sin ese signo («' . ( preg_replace( '/^\d+|[^\p{L}\p{M}\p{N}_-]+/u', '', $family ) ?: 'Marca' ) . '»): sólo cambia cómo se llama aquí, no la fuente.' );
		}
		if ( function_exists( 'sanitize_post_field' ) && $family !== (string) wp_unslash( sanitize_post_field( 'post_title', wp_slash( $family ), 0, 'db' ) ) ) {
			return self::error( 'family', 'Con tu usuario, WordPress guardaría ese nombre escrito de otra forma y la fuente no se vería. Ponle uno sin «&» o pídeselo a un administrador del sitio.', 409 );
		}
		foreach ( self::all_of( self::FONT ) as $other ) {
			if ( self::norm( $other->post_title ) === self::norm( $family ) ) {
				return self::error( 'exists', 'Ya hay una fuente «' . self::clip( $other->post_title, 60 ) . '» (' . (int) $other->ID . '): agrégale los grosores que falten con update_font.', 409 );
			}
		}
		$variable = null;
		if ( ! empty( $input['variable'] ) ) {
			$variable = (array) $input['variable'] + array( 'min' => 100, 'max' => 900 );
			if ( ! is_numeric( $variable['min'] ) || ! is_numeric( $variable['max'] ) || $variable['min'] < 1 || $variable['max'] > 1000 || $variable['min'] >= $variable['max'] ) {
				return self::error( 'variable', 'variable lleva min y max, de 1 a 1000 (por ejemplo 100 y 900).' );
			}
		}
		$rows = self::font_rows( $input['files'] ?? null, $variable );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$known = array();
		if ( class_exists( '\Elementor\Fonts' ) && method_exists( '\Elementor\Fonts', 'get_fonts' ) ) {
			$known = array_keys( array_filter( (array) \Elementor\Fonts::get_fonts(), function ( $type ) { return 'custom' !== $type; } ) );
		}
		return array( 'action' => 'add_font', 'family' => $family, 'rows' => array_values( $rows ), 'over' => in_array( $family, $known, true ), 'uses' => Digitalisimo_AI_Design_Uses::one( 'font', $family ) );
	}

	private static function plan_variants( array $input ) {
		$post = self::one( $input['id'] ?? null, array( self::FONT ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$had  = self::keyed( self::variants( $post->ID ) );
		$rows = $had;
		if ( preg_grep( '/^variable /', array_keys( $had ) ) ) {
			return self::error( 'variable', 'Esa fuente es variable: ya trae todos los grosores.' );
		}
		foreach ( (array) ( $input['drop'] ?? array() ) as $key ) {
			$parts = preg_split( '/\s+/', trim( (string) $key ) );
			$key   = self::weight_of( $parts[0] ) . ' ' . ( $parts[1] ?? 'normal' );
			if ( ! isset( $rows[ $key ] ) ) {
				return self::error( 'drop', 'Esa fuente no tiene «' . self::clip( $key, 30 ) . '»: tiene ' . self::join( array_keys( $had ) ) . '.' );
			}
			unset( $rows[ $key ] );
		}
		if ( ! empty( $input['files'] ) ) {
			$new = self::font_rows( $input['files'] );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			foreach ( $new as $key => $row ) {
				$rows[ $key ] = $row + (array) ( $rows[ $key ] ?? array() );
			}
		}
		if ( ! $rows ) {
			return self::error( 'drop', 'La fuente quedaría sin ningún archivo: para quitarla, remove.' );
		}
		if ( self::hash( $rows ) === self::hash( $had ) ) {
			return self::nothing( 'Esa fuente ya está así.' );
		}
		$new = array();
		foreach ( $rows as $key => $row ) {
			if ( ! isset( $had[ $key ] ) || self::hash( $had[ $key ] ) !== self::hash( $row ) ) {
				$new[] = $row;
			}
		}
		return array( 'action' => 'update_font', 'id' => (int) $post->ID, 'family' => (string) $post->post_title, 'rows' => array_values( $rows ), 'new' => $new, 'gone' => array_values( array_diff_key( $had, $rows ) ), 'uses' => self::uses( $post ) );
	}

	/* ------------------------------------------------------------------ */
	/* Escribir.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function locks( array $plan ) {
		$id = (int) ( $plan['id'] ?? ( $plan['entry']['post'] ?? 0 ) );
		return array( $id ? 'post|' . $id : 'builder_assets|new' );
	}

	/** Las listas que el constructor guarda aparte, y el CSS que ya las usó, se vuelven a armar. */
	private static function refresh_lists( $type ) {
		if ( self::FONT === $type ) {
			delete_option( 'elementor_fonts_manager_fonts' );
			delete_option( 'elementor_fonts_manager_font_types' );
		} else {
			delete_option( 'elementor_custom_icon_sets_config' );
		}
		try {
			self::plugin()->files_manager->clear_cache();
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/** Lo que registra el constructor para las fuentes propias. */
	private static function font_type() {
		static $one = null;
		$class = '\ElementorPro\Modules\AssetsManager\AssetTypes\Fonts\Custom_Fonts';
		if ( null === $one && class_exists( $class ) ) {
			$one = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor(); // Sólo sus funciones: sin volver a enganchar sus filtros.
		}
		return $one;
	}

	private static function save_font( $id, array $rows ) {
		$type = self::font_type();
		if ( ! $type ) {
			return false;
		}
		$type->save_meta( $id, array( 'font_face' => $rows ) );
		wp_cache_delete( $id, 'post_meta' );
		$face = (string) get_post_meta( $id, self::FACE, true );
		// El constructor escribe el nombre como un título («&» sale «&#038;» y un apóstrofo cierra las comillas) y así la letra no
		// se aplicaría: se deja el de verdad, entre comillas dobles, que ese nombre no puede llevar.
		$name = (string) ( get_post( $id )->post_title ?? '' );
		$said = function ( $quote ) use ( &$face, $name ) { return substr_count( $face, 'font-family: ' . $quote . $name . $quote . ';' ); };
		if ( preg_match( Digitalisimo_AI_Widget_Schema::FONT_NAME, $name ) && ( false !== strpos( $name, "'" ) || count( $rows ) !== $said( "'" ) + $said( '"' ) ) ) {
			$face = (string) preg_replace_callback( "/font-family:\s*'[^\r\n]*';/", function () use ( $name ) { return 'font-family: "' . $name . '";'; }, $face );
			update_post_meta( $id, self::FACE, wp_slash( $face ) );
			wp_cache_delete( $id, 'post_meta' );
			$face = (string) get_post_meta( $id, self::FACE, true );
			if ( count( $rows ) !== $said( '"' ) ) {
				return false;
			}
		}
		return self::hash( self::keyed( self::variants( $id ) ) ) === self::hash( self::keyed( $rows ) ) && count( $rows ) === substr_count( $face, '@font-face' );
	}

	protected static function apply( array $plan ) {
		switch ( $plan['action'] ) {
			case 'remove':
				return self::apply_remove( $plan );
			case 'add_icons':
				return self::apply_icons( $plan );
			case 'update_font':
				return self::apply_variants( $plan );
		}
		$change = self::add( array( 'kind' => 'add_font', 'post' => 0, 'type' => self::FONT, 'title' => $plan['family'], 'pending' => 1 ) );
		$id     = wp_insert_post( wp_slash( array( 'post_type' => self::FONT, 'post_status' => 'draft', 'post_title' => $plan['family'] ) ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			self::drop( $change );
			return self::error( 'save_failed', 'El sitio no dejó crear esa fuente. No cambié nada.', 500 );
		}
		self::update_entry( $change, array( 'post' => (int) $id ) );
		wp_set_object_terms( $id, 'custom', 'elementor_font_type' );
		if ( ! self::save_font( $id, $plan['rows'] ) || ! wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) || 'publish' !== get_post_status( $id ) ) {
			wp_delete_post( $id, true );
			self::drop( $change );
			return self::error( 'save_failed', 'El sitio no dejó guardar esa fuente. La quité: quedó como estaba.', 500 );
		}
		self::refresh_lists( self::FONT );
		self::update_entry( $change, array( 'pending' => 0, 'now' => self::hash( self::variants( $id ) ) ) );
		return array( 'ok' => true, 'change_id' => $change ) + self::row( get_post( $id ) ) + array( 'nota' => 'Ya se puede elegir por su nombre en cualquier ajuste de tipografía; ' . ( Digitalisimo_AI_Design_Uses::used( $plan['uses'] ) ? 'ya se pide por ese nombre: ' . Digitalisimo_AI_Design_Uses::words( $plan['uses'], 'la' ) . ', y se ve ahí desde ahora' : 'todavía no encontré quién la use' ) . '. Se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_remove( array $plan ) {
		$id     = $plan['id'];
		$change = self::add( array( 'kind' => 'remove', 'post' => $id, 'type' => $plan['type'], 'title' => $plan['title'], 'status' => get_post_status( $id ), 'pending' => 1 ) );
		wp_trash_post( $id );
		self::refresh_lists( $plan['type'] );
		if ( 'trash' !== get_post_status( $id ) ) {
			self::drop( $change );
			return self::error( 'save_failed', 'El sitio no dejó quitarlo. Quedó como estaba.', 500 );
		}
		self::update_entry( $change, array( 'pending' => 0 ) );
		return array( 'ok' => true, 'change_id' => $change, 'nota' => 'Está en la papelera, con sus archivos: se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_variants( array $plan ) {
		$id     = $plan['id'];
		$was    = array( get_post_meta( $id, self::FILES, true ), get_post_meta( $id, self::FACE, true ) );
		$change = self::add( array( 'kind' => 'update_font', 'post' => $id, 'type' => self::FONT, 'title' => $plan['family'], 'was' => $was, 'pending' => 1 ) );
		if ( ! self::save_font( $id, $plan['rows'] ) ) {
			$ok = self::put_font( $id, $was );
			if ( $ok ) {
				self::drop( $change );
			}
			return self::error( 'save_failed', 'El sitio no dejó guardar esa fuente. ' . ( $ok ? 'Quedó como estaba.' : 'Revísala antes de repetir.' ), 500 );
		}
		self::refresh_lists( self::FONT );
		self::update_entry( $change, array( 'pending' => 0, 'now' => self::hash( self::variants( $id ) ) ) );
		return array( 'ok' => true, 'change_id' => $change ) + self::row( get_post( $id ) ) + array( 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function put_font( $id, array $was ) {
		foreach ( array( self::FILES, self::FACE ) as $i => $key ) {
			if ( '' === $was[ $i ] ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $was[ $i ] ) );
			}
		}
		self::refresh_lists( self::FONT );
		wp_cache_delete( $id, 'post_meta' );
		return self::hash( array( get_post_meta( $id, self::FILES, true ), get_post_meta( $id, self::FACE, true ) ) ) === self::hash( $was );
	}

	private static function apply_icons( array $plan ) {
		$fail  = function ( $why = '' ) { return self::error( 'save_failed', 'No pude agregar esos íconos' . $why . '. No quedó nada a medias.', 500 ); };
		$icons = self::archive( $plan['file'] );
		if ( is_wp_error( $icons ) || $icons['hash'] !== $plan['icons']['hash'] ) {
			return self::error( 'changed', self::CHANGED, 412 );
		}
		$dir    = trailingslashit( get_temp_dir() ) . 'digi-iconos-' . strtolower( wp_generate_password( 20, false ) ) . '/';
		$class  = '\ElementorPro\Modules\AssetsManager\AssetTypes\Icons\IconSets\\' . ucfirst( $icons['kind'] );
		$id     = 0;
		$change = '';
		$done   = false;
		$zip    = new ZipArchive();
		try {
			if ( ! class_exists( $class ) || ! wp_mkdir_p( $dir ) || true !== $zip->open( $plan['file']['path'] ) ) {
				return $fail();
			}
			foreach ( $icons['files'] as $name => $i ) {
				// Revisado en archive(), y otra vez aquí, lo mismo que se escribe: archivo por archivo, en la carpeta propia.
				$body = (string) $zip->getFromIndex( $i );
				if ( '' !== self::inside_problem( $name, $body, $icons ) || ! wp_mkdir_p( dirname( $dir . $name ) ) || strlen( $body ) !== file_put_contents( $dir . $name, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					return $fail();
				}
			}
			$zip->close();
			$handler = new $class( $dir );
			if ( ! $handler->is_valid() ) {
				return $fail( ': el constructor no lo reconoció' );
			}
			$change = self::add( array( 'kind' => 'add_icons', 'post' => 0, 'type' => self::ICONS, 'title' => $plan['title'], 'pending' => 1 ) );
			$made   = wp_insert_post( wp_slash( array( 'post_type' => self::ICONS, 'post_status' => 'draft', 'post_title' => $plan['title'] ) ), true );
			if ( is_wp_error( $made ) || ! $made ) {
				return $fail();
			}
			$id = (int) $made;
			self::update_entry( $change, array( 'post' => $id ) );
			$handler->handle_new_icon_set();
			$handler->move_files( $id );
			update_post_meta( $id, self::CONFIG, wp_slash( (string) wp_json_encode( $handler->build_config() ) ) );
			$now = self::config( $id );
			if ( (int) ( $now['count'] ?? 0 ) !== $icons['count'] || (string) ( $now['prefix'] ?? '' ) !== $icons['prefix'] || ! wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) ) {
				return $fail();
			}
			self::refresh_lists( self::ICONS );
			self::update_entry( $change, array( 'pending' => 0, 'now' => self::hash( $now ) ) );
			$done = true;
			return array( 'ok' => true, 'change_id' => $change ) + self::row( get_post( $id ) ) + array( 'nota' => 'Cómo se usa cada uno, con get. Se puede deshacer con action undo y este change_id.' );
		} catch ( \Throwable $e ) {
			return $fail( ' (' . self::clip( $e->getMessage(), 120 ) . ')' );
		} finally {
			if ( ! $done ) {
				if ( $id ) {
					wp_delete_post( $id, true ); // Se lleva también su carpeta y sus archivos.
					self::refresh_lists( self::ICONS );
				}
				if ( '' !== $change ) {
					self::drop( $change );
				}
			}
			self::wipe( $dir );
		}
	}

	/** Borra la carpeta temporal propia (sólo ésa: su nombre lo puso esta clase). */
	private static function wipe( $dir ) {
		if ( ! is_dir( $dir ) || is_link( rtrim( $dir, '/' ) ) || ! preg_match( '#/digi-iconos-[a-z0-9]{20}/#', wp_normalize_path( $dir ) ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $name ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			if ( is_dir( $dir . $name ) && ! is_link( $dir . $name ) ) {
				self::wipe( $dir . $name . '/' );
			} else {
				@unlink( $dir . $name ); // phpcs:ignore
			}
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		if ( empty( $entry['pending'] ) ) {
			return true;
		}
		$post = ! empty( $entry['post'] ) ? get_post( (int) $entry['post'] ) : null;
		return $post && ( 'remove' !== $entry['kind'] || 'trash' === $post->post_status );
	}

	protected static function undo_check( array $entry ) {
		$can = self::can( 'undo', array() );
		if ( true !== $can ) {
			return $can;
		}
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || $entry['type'] !== $post->post_type ) {
			return self::error( 'gone', 'Eso ya no existe.', 409 );
		}
		$late = self::error( 'changed_since', 'Después de ese cambio alguien lo cambió otra vez: no lo deshago para no borrar lo suyo.', 409 );
		if ( 'remove' === $entry['kind'] ) {
			return 'trash' === $post->post_status ? array( 'id' => (int) $post->ID, 'state' => 'trash' ) : $late;
		}
		$font = self::FONT === $entry['type'];
		$now  = self::hash( $font ? self::variants( $post->ID ) : self::config( $post->ID ) );
		if ( 'trash' === $post->post_status || (string) ( $entry['now'] ?? '' ) !== $now ) {
			return $late;
		}
		return array( 'id' => (int) $post->ID, 'state' => $now, 'uses' => 'update_font' === $entry['kind'] ? null : self::uses( $post ) );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$id    = $plan['id'];
		if ( 'update_font' === $entry['kind'] ) {
			return self::put_font( $id, (array) $entry['was'] ) ? array( 'ok' => true, 'nota' => 'La fuente quedó como estaba.' ) : self::error( 'save_failed', 'La fuente no quedó como estaba: revísala.', 500 );
		}
		if ( 'remove' === $entry['kind'] ) {
			wp_untrash_post( $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => (string) $entry['status'] ) );
			$ok = (string) $entry['status'] === get_post_status( $id );
		} else {
			wp_trash_post( $id );
			$ok = 'trash' === get_post_status( $id );
		}
		self::refresh_lists( $entry['type'] );
		return $ok ? array( 'ok' => true, 'nota' => 'remove' === $entry['kind'] ? 'Volvió, con sus archivos.' : 'Ya no está (quedó en la papelera; el archivo que subiste sigue en la biblioteca).' ) : self::error( 'save_failed', 'No quedó como estaba: revísalo en ' . self::screen( $entry['type'] ) . '.', 500 );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	/** «Ver detalles»: cada grosor con sus archivos. */
	private static function file_rows( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$files = array();
			foreach ( array_keys( self::FORMATS ) as $ext ) {
				if ( ! empty( $row[ $ext ]['url'] ) ) {
					$files[] = '«' . self::clip( wp_basename( (string) $row[ $ext ]['url'] ), 60 ) . '»';
				}
			}
			$out[] = array( self::ucfirst( self::variant_words( $row ) ), implode( ', ', $files ) );
		}
		return $out;
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		if ( 'remove' === $plan['action'] ) {
			$font = self::FONT === $plan['type'];
			$used = Digitalisimo_AI_Design_Uses::used( $plan['uses'] );
			return array(
				'text' => 'Voy a quitar ' . ( $font ? 'la fuente' : 'el conjunto de íconos' ) . ' «' . self::clip( $plan['title'], 60 ) . '»: ' . Digitalisimo_AI_Design_Uses::words( $plan['uses'], $font ? 'la' : 'lo' ) . '.' . ( $used ? ( $font ? ' Ahí se verá otra letra.' : ' Ahí dejarán de verse esos íconos.' ) : '' ) . ' Se va a la papelera, con sus archivos.',
				'undo' => true,
			) + ( $used ? array( 'ack' => true, 'ack_label' => 'Sí, quiero quitarlo aunque se use.' ) : array() );
		}
		if ( 'add_icons' === $plan['action'] ) {
			return array( 'text' => 'Voy a agregar el conjunto de íconos «' . self::clip( $plan['title'], 60 ) . '» (' . $plan['icons']['count'] . ' íconos), del archivo «' . self::clip( $plan['file']['name'], 60 ) . '» de tu biblioteca. Se podrán elegir en cualquier pieza; no cambia nada de lo que ya está.', 'undo' => true );
		}
		if ( 'add_font' === $plan['action'] ) {
			return array( 'text' => 'Voy a agregar la fuente «' . $plan['family'] . '» a tu sitio: ' . self::join( array_map( array( __CLASS__, 'variant_words' ), $plan['rows'] ) ) . '. ' . ( $plan['over'] ? 'Ojo: ya hay una fuente con ese nombre entre las que trae el constructor; se usará la tuya (' . Digitalisimo_AI_Design_Uses::words( $plan['uses'], 'la' ) . '). ' : ( Digitalisimo_AI_Design_Uses::used( $plan['uses'] ) ? 'Tu sitio ya la pide por ese nombre (' . Digitalisimo_AI_Design_Uses::words( $plan['uses'], 'la' ) . '): se verá ahí en cuanto digas que sí. ' : 'No cambia nada hasta que la elijas en alguna parte. ' ) ) . 'Usa sólo fuentes que tengas permiso de publicar.', 'undo' => true, 'details' => self::file_rows( $plan['rows'] ) );
		}
		$gone  = array_map( array( __CLASS__, 'variant_words' ), $plan['gone'] );
		$new   = array_map( array( __CLASS__, 'variant_words' ), $plan['new'] );
		$parts = array_filter( array( $new ? 'pongo ' . self::join( $new ) : '', $gone ? 'quito ' . self::join( $gone ) : '' ) );
		return array( 'text' => 'Voy a cambiar la fuente «' . self::clip( $plan['family'], 60 ) . '» (' . Digitalisimo_AI_Design_Uses::words( $plan['uses'], 'la' ) . '): ' . self::join( $parts ) . '. Se nota donde ya se usa.', 'undo' => true, 'details' => self::file_rows( $plan['rows'] ) ) + ( $gone ? array( 'ack' => true, 'ack_label' => 'Sí, quiero quitar esos grosores.' ) : array() );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$font  = self::FONT === $entry['type'];
		$what  = ( $font ? 'la fuente' : 'el conjunto de íconos' ) . ' «' . self::clip( (string) $entry['title'], 60 ) . '»';
		if ( 'remove' === $entry['kind'] ) {
			return array( 'text' => 'Voy a regresar ' . $what . ', que quité.', 'undo' => false );
		}
		if ( 'update_font' === $entry['kind'] ) {
			return array( 'text' => 'Voy a dejar ' . $what . ' como estaba antes de mi cambio.', 'undo' => false );
		}
		$uses = (array) $plan['uses'];
		$used = $uses && Digitalisimo_AI_Design_Uses::used( $uses );
		return array( 'text' => 'Voy a quitar ' . $what . ', que agregué' . ( $used ? '. Ojo: ' . 'ya ' . Digitalisimo_AI_Design_Uses::words( $uses, $font ? 'la' : 'lo' ) . '.' . ( $font ? ' Ahí se verá otra letra' : ' Ahí dejarán de verse esos íconos' ) : '' ) . '. Se va a la papelera.', 'undo' => false ) + ( $used ? array( 'ack' => true, 'ack_label' => 'Sí, quiero quitarlo aunque se use.' ) : array() );
	}

	/* ------------------------------------------------------------------ */
	/* Soltar una fuente en el chat.                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Corre una subida del chat dejando pasar una fuente de verdad (WordPress no las admite en la biblioteca), sólo a quien puede
	 * administrar las fuentes y sólo mientras dura esa subida. Lo demás sigue como siempre.
	 */
	public static function uploading( $path, $name, callable $run ) {
		$ext = strtolower( (string) pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		if ( ! isset( self::FORMATS[ $ext ] ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( self::FONT ) || filesize( $path ) > self::FONT_MAX || '' !== self::font_problem( self::head( $path ), (int) filesize( $path ), $ext ) ) {
			return $run();
		}
		$mimes = function ( $list ) use ( $ext ) { return array( $ext => self::FORMATS[ $ext ] ) + (array) $list; };
		$check = function ( $data, $file, $filename ) use ( $ext ) { return $ext === strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ? array( 'ext' => $ext, 'type' => self::FORMATS[ $ext ], 'proper_filename' => false ) : $data; };
		add_filter( 'upload_mimes', $mimes, 99 );
		add_filter( 'wp_check_filetype_and_ext', $check, 99, 3 );
		try {
			return $run();
		} finally {
			remove_filter( 'upload_mimes', $mimes, 99 );
			remove_filter( 'wp_check_filetype_and_ext', $check, 99 );
		}
	}
}
