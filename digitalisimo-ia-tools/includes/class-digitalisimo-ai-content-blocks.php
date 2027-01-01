<?php
defined( 'ABSPATH' ) || exit;

/**
 * El editor de bloques desde el Asistente y el MCP (mandato del dueño del 2026-12-27, D-0072). La Ability
 * `digitalisimo-ia/content-blocks` (grupo a pedido `contenido`):
 *
 * - `list` (sólo lee): los bloques de un contenido, numerados («3», «2.1» = el primero de adentro del segundo), con su
 *   tipo y el inicio de su texto. `get`: el marcado exacto de un bloque. `patterns`: los patrones del sitio (los
 *   propios, sincronizados o sueltos, y los del tema). `options`: cómo se escribe el marcado y qué no se garantiza.
 * - `insert` (bloques nuevos, un párrafo de texto o un patrón: al final, antes o después de un bloque, o dentro de
 *   uno que ya tiene bloques), `replace` (un bloque por otro marcado), `move` y `remove`.
 * - `pattern_create`, `pattern_edit` y `pattern_delete` (los patrones propios, tipo `wp_block`).
 * - `undo`: deja el contenido como estaba si nadie lo cambió después.
 *
 * Nunca se arma el marcado a mano: el contenido se lee con parse_blocks(), se cambia el árbol y se escribe con
 * serialize_blocks(). Antes de tocar nada se comprueba que el contenido de hoy vuelve a salir igual de ese viaje (si
 * no, cambiar un bloque alteraría otros y no se hace) y que el marcado nuevo sale idéntico. Lo que el servidor NO
 * puede comprobar es el HTML de adentro de cada bloque como lo valida el editor, ni los bloques de otros
 * complementos que sólo existen en el navegador: se dice en `options` y en la tarjeta.
 */
final class Digitalisimo_AI_Content_Blocks extends Digitalisimo_AI_Content_Tool {
	const NAME        = 'digitalisimo-ia/content-blocks';
	const CHANGES     = 'digitalisimo_ai_content_blocks_changes';
	const ERR         = 'digitalisimo_ia_content_blocks_';
	const ACTIONS     = array( 'insert', 'replace', 'move', 'remove', 'pattern_create', 'pattern_edit', 'pattern_delete', 'undo' );
	const READS       = array( 'list', 'get', 'patterns', 'options' );
	const DESTRUCTIVE = array( 'pattern_delete' );
	const WHAT        = 'bloques';
	const MAX         = 20;
	const MAX_CONTENT = 300000;
	const PATTERN     = 'wp_block';
	const SYNC_META   = 'wp_pattern_sync_status';
	const SEP         = "\n\n";
	const TARGET      = array( 'post', 'post_id', 'post_type' );
	const PLACE       = array( 'after', 'before', 'inside' );
	/** Cómo se dice cada bloque del núcleo: [el, un]. */
	const WORDS = array(
		'core/paragraph'  => array( 'el párrafo', 'un párrafo' ),
		'core/heading'    => array( 'el título', 'un título' ),
		'core/image'      => array( 'la imagen', 'una imagen' ),
		'core/list'       => array( 'la lista', 'una lista' ),
		'core/list-item'  => array( 'el punto de la lista', 'un punto de lista' ),
		'core/quote'      => array( 'la cita', 'una cita' ),
		'core/buttons'    => array( 'los botones', 'unos botones' ),
		'core/button'     => array( 'el botón', 'un botón' ),
		'core/group'      => array( 'el grupo', 'un grupo' ),
		'core/columns'    => array( 'las columnas', 'unas columnas' ),
		'core/column'     => array( 'la columna', 'una columna' ),
		'core/gallery'    => array( 'la galería', 'una galería' ),
		'core/separator'  => array( 'la línea divisoria', 'una línea divisoria' ),
		'core/spacer'     => array( 'el espacio', 'un espacio' ),
		'core/html'       => array( 'el bloque de código', 'un bloque de código' ),
		'core/shortcode'  => array( 'el código corto', 'un código corto' ),
		'core/table'      => array( 'la tabla', 'una tabla' ),
		'core/video'      => array( 'el video', 'un video' ),
		'core/embed'      => array( 'el contenido incrustado', 'un contenido incrustado' ),
		'core/cover'      => array( 'la portada', 'una portada' ),
		'core/media-text' => array( 'el bloque de imagen y texto', 'un bloque de imagen y texto' ),
		'core/block'      => array( 'el patrón', 'un patrón' ),
	);

	public static function definition() {
		return array(
			'label'               => 'Bloques y patrones del editor',
			'description'         => 'El contenido hecho con el editor de bloques, bloque por bloque (no para páginas del constructor). list (sólo lee; post: título, o post_id): sus bloques numerados (block «3», o «2.1» para el primero de adentro del segundo). get: el marcado exacto de un block. insert: content (marcado de bloques completo, como lo escribe WordPress), text (un párrafo de texto) o pattern (un patrón por su nombre), con after o before (un block), inside (un block que ya tiene bloques) o, sin nada, al final. replace (block y content o text), move (block y after, before o inside) y remove (block). patterns (sólo lee): los patrones del sitio. pattern_create (title, content, synced true si debe cambiar en todos lados a la vez), pattern_edit (pattern y title o content) y pattern_delete (pattern). options (sólo lee): cómo va el marcado y qué no se puede garantizar. undo (change_id o el último). Lee con list antes de cambiar: los números cambian con cada cambio. Si coincide con varios no cambia nada y dice cuáles: pregunta cuál. La persona confirma en pantalla y se puede deshacer.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post'      => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título del contenido (completo o una parte).' ),
					'post_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'post_type' => array( 'type' => 'string', 'maxLength' => 60 ),
					'block'     => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'Número del bloque, como lo da list.' ),
					'content'   => array( 'type' => 'string', 'maxLength' => self::MAX_CONTENT ),
					'text'      => array( 'type' => 'string', 'maxLength' => 5000 ),
					'pattern'   => array( 'type' => 'string', 'maxLength' => 200 ),
					'after'     => array( 'type' => 'string', 'maxLength' => 40 ),
					'before'    => array( 'type' => 'string', 'maxLength' => 40 ),
					'inside'    => array( 'type' => 'string', 'maxLength' => 40 ),
					'title'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'synced'    => array( 'type' => 'boolean' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
					'seal'      => array( 'type' => 'string', 'maxLength' => 64 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function can( $action, array $input ) {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
	}

	/** @var WP_Error|null Por qué no se puede el cambio que se acaba de pedir por el MCP. */
	private static $refused = null;

	/**
	 * Por el MCP, WordPress cambia cualquier motivo de un permiso negado por una frase genérica: aquí sólo se niega a quien no edita
	 * contenido, y por qué no se puede ese cambio lo contesta la herramienta, antes de preguntar nada. En el chat, como siempre: antes
	 * de la tarjeta.
	 */
	public static function permission( $input = null ) {
		$can           = parent::permission( $input );
		self::$refused = is_wp_error( $can ) && ! ( class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( self::NAME ) ) ? $can : null;
		return self::$refused ? true : $can;
	}

	/** Cómo se registra, con ese motivo por fuera del segundo paso: lo que no se puede no se pregunta. */
	protected static function outer( array $definition ) {
		$run                            = $definition['execute_callback'];
		$definition['execute_callback'] = static function ( $input = null ) use ( $run ) {
			list( $no, self::$refused ) = array( self::$refused, null );
			return $no ? $no : call_user_func( $run, $input );
		};
		return $definition;
	}

	/* ------------------------------------------------------------------ */
	/* El árbol de bloques como secuencia de textos y bloques.              */
	/* ------------------------------------------------------------------ */

	private static function ready() {
		return function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' );
	}

	/** El contenido como secuencia: los textos sueltos entre bloques, como texto; los bloques, como bloque. */
	private static function root_seq( $content ) {
		$seq = array();
		foreach ( parse_blocks( (string) $content ) as $node ) {
			$seq[] = null === ( $node['blockName'] ?? null ) ? (string) ( $node['innerHTML'] ?? '' ) : $node;
		}
		return self::tidy( $seq );
	}

	private static function root_markup( array $seq ) {
		$tree = array();
		foreach ( self::tidy( $seq ) as $item ) {
			$tree[] = is_string( $item ) ? array( 'blockName' => null, 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $item, 'innerContent' => array( $item ) ) : $item;
		}
		return serialize_blocks( $tree );
	}

	/** Lo de adentro de un bloque como secuencia (su HTML partido por sus bloques de adentro). */
	private static function inner_seq( array $block ) {
		$seq = array();
		$i   = 0;
		foreach ( (array) ( $block['innerContent'] ?? array() ) as $chunk ) {
			$seq[] = is_string( $chunk ) ? $chunk : ( $block['innerBlocks'][ $i++ ] ?? '' );
		}
		return $seq;
	}

	private static function with_inner( array $block, array $seq ) {
		$seq                   = self::tidy( $seq );
		$block['innerBlocks']  = array_values( array_filter( $seq, 'is_array' ) );
		$block['innerContent'] = array_map( function ( $item ) { return is_string( $item ) ? $item : null; }, $seq );
		$block['innerHTML']    = implode( '', array_filter( $seq, 'is_string' ) );
		return $block;
	}

	/** Sin textos vacíos y con los textos seguidos juntos. */
	private static function tidy( array $seq ) {
		$out = array();
		foreach ( $seq as $item ) {
			if ( is_string( $item ) ) {
				if ( '' === $item ) {
					continue;
				}
				if ( $out && is_string( end( $out ) ) ) {
					$out[ count( $out ) - 1 ] .= $item;
					continue;
				}
			}
			$out[] = $item;
		}
		return $out;
	}

	/** El lugar en la secuencia del bloque número `$n` (1 = primero), o -1. */
	private static function at( array $seq, $n ) {
		$count = 0;
		foreach ( $seq as $i => $item ) {
			if ( is_array( $item ) && ++$count === (int) $n ) {
				return $i;
			}
		}
		return -1;
	}

	private static function blank( $item ) {
		return is_string( $item ) && '' === trim( $item );
	}

	/** «3» o «2.1» como lista de números, o el error. */
	private static function path( $raw, $what = 'block' ) {
		$text = is_scalar( $raw ) ? trim( (string) $raw, " \t«»\"'#" ) : '';
		if ( ! preg_match( '/^[1-9]\d{0,3}(\.[1-9]\d{0,3}){0,5}$/', $text ) ) {
			return self::error( 'block', 'En ' . $what . ' va el número del bloque como lo da list: 3, o 2.1 para el primero de adentro del segundo.' );
		}
		return array_map( 'intval', explode( '.', $text ) );
	}

	/** El bloque de esa ruta, o null. */
	private static function block_at( array $seq, array $path ) {
		$i = self::at( $seq, $path[0] );
		if ( $i < 0 ) {
			return null;
		}
		return 1 === count( $path ) ? $seq[ $i ] : self::block_at( self::inner_seq( $seq[ $i ] ), array_slice( $path, 1 ) );
	}

	/**
	 * Aplica `$op( $seq, $i )` en el nivel donde vive el bloque de esa ruta y vuelve a armar a sus padres.
	 *
	 * @return array|null La secuencia nueva; null si la ruta no existe.
	 */
	private static function edit( array $seq, array $path, callable $op ) {
		$i = self::at( $seq, $path[0] );
		if ( $i < 0 ) {
			return null;
		}
		if ( 1 === count( $path ) ) {
			return $op( $seq, $i );
		}
		$inner = self::edit( self::inner_seq( $seq[ $i ] ), array_slice( $path, 1 ), $op );
		if ( null === $inner ) {
			return null;
		}
		$seq[ $i ] = self::with_inner( $seq[ $i ], $inner );
		return $seq;
	}

	/** Quita el bloque del lugar `$i` y uno de los espacios que lo separaban de sus vecinos. */
	private static function cut( array $seq, $i ) {
		if ( isset( $seq[ $i + 1 ] ) && self::blank( $seq[ $i + 1 ] ) ) {
			array_splice( $seq, $i, 2 );
		} elseif ( $i > 0 && self::blank( $seq[ $i - 1 ] ) ) {
			array_splice( $seq, $i - 1, 2 );
		} else {
			array_splice( $seq, $i, 1 );
		}
		return $seq;
	}

	/** Mete bloques nuevos antes o después del lugar `$i`, separados como los separa el editor. */
	private static function put( array $seq, $i, array $new, $after ) {
		$items = array();
		foreach ( $new as $item ) {
			if ( $after || $items ) {
				$items[] = self::SEP;
			}
			$items[] = $item;
		}
		if ( ! $after ) {
			$items[] = self::SEP;
		}
		array_splice( $seq, $after ? $i + 1 : $i, 0, $items );
		return $seq;
	}

	/**
	 * Al final: después del último bloque o texto (o sola, si no hay nada). Dentro de un bloque (`$inside`), después de
	 * su último bloque de adentro: lo que sigue es el cierre de su propio marcado.
	 */
	private static function append( array $seq, array $new, $inside = false ) {
		$last = -1;
		foreach ( $seq as $i => $item ) {
			if ( is_array( $item ) || ( ! $inside && ! self::blank( $item ) ) ) {
				$last = $i;
			}
		}
		if ( $last < 0 ) {
			$items = array();
			foreach ( $new as $item ) {
				if ( $items ) {
					$items[] = self::SEP;
				}
				$items[] = $item;
			}
			return array_merge( $items, $seq );
		}
		return self::put( $seq, $last, $new, true );
	}

	/** La ruta del bloque marcado (`_digi`), o null. */
	private static function marked( array $seq, array $prefix = array() ) {
		$n = 0;
		foreach ( $seq as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$here = array_merge( $prefix, array( ++$n ) );
			if ( ! empty( $item['_digi'] ) ) {
				return $here;
			}
			$deep = self::marked( self::inner_seq( $item ), $here );
			if ( $deep ) {
				return $deep;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Palabras de un bloque.                                               */
	/* ------------------------------------------------------------------ */

	private static function block_text( array $block, $max = 80 ) {
		$name = (string) ( $block['blockName'] ?? '' );
		if ( 'core/block' === $name ) {
			$post = get_post( (int) ( $block['attrs']['ref'] ?? 0 ) );
			return $post ? self::clip( (string) $post->post_title, $max ) : '';
		}
		$markup = serialize_blocks( array( $block ) );
		$text   = self::summary( $markup, $max );
		if ( '' === $text && preg_match( '/<img[^>]*\salt="([^"]+)"/i', $markup, $m ) ) {
			$text = self::clip( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), $max );
		}
		if ( '' === $text && preg_match( '/<img[^>]*\ssrc="([^"]+)"/i', $markup, $m ) ) {
			$text = self::clip( basename( (string) wp_parse_url( $m[1], PHP_URL_PATH ) ), $max );
		}
		return $text;
	}

	/** «el párrafo «Abrimos…»» (o «un párrafo: «…»» si es nuevo). */
	private static function block_words( array $block, $new = false ) {
		$name  = (string) ( $block['blockName'] ?? '' );
		$words = self::WORDS[ $name ] ?? array( 'el bloque «' . self::clip( $name, 40 ) . '»', 'un bloque «' . self::clip( $name, 40 ) . '»' );
		$text  = self::block_text( $block, $new ? 140 : 80 );
		if ( $new ) {
			return $words[1] . ( '' !== $text ? ': «' . $text . '»' : '' );
		}
		return $words[0] . ( '' !== $text ? ' «' . $text . '»' : '' );
	}

	private static function of( $words ) {
		return 0 === strpos( $words, 'el ' ) ? 'del ' . substr( $words, 3 ) : 'de ' . $words;
	}

	private static function several( array $blocks ) {
		$blocks = array_values( array_filter( $blocks, 'is_array' ) );
		if ( 1 === count( $blocks ) ) {
			return self::block_words( $blocks[0], true );
		}
		$first = self::block_text( $blocks[0], 100 );
		return self::count_words( count( $blocks ), 'bloque', 'bloques' ) . ( '' !== $first ? ' que empiezan: «' . $first . '»' : '' );
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		if ( 'options' === $action ) {
			return array(
				'marcado'      => 'Cada bloque va completo, como lo escribe WordPress: <!-- wp:paragraph -->\n<p>Texto.</p>\n<!-- /wp:paragraph --> · <!-- wp:heading {"level":3} -->\n<h3 class="wp-block-heading">Título</h3>\n<!-- /wp:heading --> · <!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li>Uno</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->. Para cambiar un bloque, pide su marcado con get, cámbialo y mándalo entero con replace. Para un párrafo sencillo basta text.',
				'lugar'        => 'insert y move: after o before (el número de un bloque), inside (un bloque que ya tiene bloques adentro: va al final de ellos) o nada (al final del contenido).',
				'se_comprueba' => 'Que el marcado esté completo y que WordPress lo vuelva a escribir idéntico; que los bloques del núcleo existan; que nada más del contenido cambie.',
				'no_se_puede_garantizar' => 'El servidor no valida el HTML de adentro de cada bloque como lo hace el editor: si no es el que el bloque espera, el editor lo marcará como «contenido no válido» y ofrecerá repararlo. Los bloques de otros complementos que sólo existen en el navegador no se pueden comprobar: se insertan tal cual y la tarjeta lo avisa.',
				'patrones'     => 'pattern_create crea un patrón propio; synced true = sincronizado (un cambio se ve en todos los lugares donde está); false = cada copia es independiente. insert con pattern lo pone en un contenido. Los patrones del tema se pueden insertar, no cambiar.',
				'en_otra'      => 'Título, resumen, dirección y demás datos, o el contenido entero: content-edit. Páginas del constructor: get-page-structure y manage-elements.',
			);
		}
		if ( 'patterns' === $action ) {
			return self::patterns_out( $input );
		}
		$bad = self::keys( $input, 'get' === $action ? array_merge( self::TARGET, array( 'block' ) ) : self::TARGET, $action );
		if ( $bad ) {
			return $bad;
		}
		$doc = self::doc( $input );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		if ( 'get' === $action ) {
			$path = self::path( $input['block'] ?? '' );
			if ( is_wp_error( $path ) ) {
				return $path;
			}
			$block = self::block_at( $doc['seq'], $path );
			if ( ! $block ) {
				return self::error( 'no_block', 'Ese contenido no tiene el bloque ' . implode( '.', $path ) . '. Míralos con list.' );
			}
			$markup = serialize_blocks( array( $block ) );
			return array( 'post_id' => (int) $doc['post']->ID, 'block' => implode( '.', $path ), 'tipo' => (string) $block['blockName'], 'marcado' => strlen( $markup ) > 60000 ? substr( $markup, 0, 60000 ) : $markup, 'recortado' => strlen( $markup ) > 60000 );
		}
		$rows = array();
		self::rows( $doc['seq'], array(), $rows );
		$out = array( 'post_id' => (int) $doc['post']->ID, 'titulo' => (string) $doc['post']->post_title, 'estado' => self::status_word( $doc['post'] ), 'bloques' => $rows );
		if ( ! $rows ) {
			$out['nota'] = '' === trim( (string) $doc['post']->post_content ) ? 'Está vacío: insert le pone su primer bloque.' : 'No tiene bloques.';
		}
		if ( ! empty( $doc['rewrite'] ) ) {
			$out['aviso'] = 'Al cambiar un bloque, WordPress volverá a escribir el marcado de todo el contenido (las mismas palabras y bloques).';
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'titulo' => (string) ( $last['title'] ?? '' ) );
		}
		return $out;
	}

	private static function rows( array $seq, array $prefix, array &$rows ) {
		$n = 0;
		foreach ( $seq as $item ) {
			if ( count( $rows ) >= 200 ) {
				return;
			}
			if ( ! is_array( $item ) ) {
				if ( ! $prefix && ! self::blank( $item ) ) {
					$rows[] = array( 'texto_suelto' => self::summary( $item, 80 ), 'nota' => 'Texto fuera de bloques (editor clásico): no tiene número.' );
				}
				continue;
			}
			$path  = array_merge( $prefix, array( ++$n ) );
			$inner = array_values( array_filter( self::inner_seq( $item ), 'is_array' ) );
			$row   = array( 'block' => implode( '.', $path ), 'tipo' => preg_replace( '/^core\//', '', (string) $item['blockName'] ), 'texto' => self::block_text( $item, 80 ) );
			if ( $inner ) {
				$row['adentro'] = count( $inner );
			}
			$rows[] = $row;
			if ( $inner && count( $path ) < 4 ) {
				self::rows( self::inner_seq( $item ), $path, $rows );
			}
		}
	}

	/**
	 * El contenido listo para cambiarse por bloques: `post`, `seq` y `rewrite` (si WordPress lo reescribiría con otra
	 * forma, aunque con los mismos bloques). El error dice por qué no se puede.
	 */
	private static function doc( array $input ) {
		if ( ! self::ready() ) {
			return self::error( 'no_blocks', 'Este sitio no tiene el editor de bloques.' );
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$content = (string) $post->post_content;
		if ( self::is_builder( $post ) ) {
			return self::error( 'builder', self::ucfirst( self::phrase( $post ) ) . self::BUILDER_NOTE );
		}
		if ( '' !== trim( $content ) && ! self::has_blocks( $content ) ) {
			return self::error( 'classic', self::ucfirst( self::phrase( $post ) ) . ' no usa bloques (está hecha con el editor clásico): su texto se cambia con content-edit (update con content).' );
		}
		if ( strlen( $content ) > self::MAX_CONTENT ) {
			return self::error( 'too_big', self::ucfirst( self::phrase( $post ) ) . ' es demasiado grande para cambiarla desde aquí sin riesgo.' );
		}
		$tree  = parse_blocks( $content );
		$again = serialize_blocks( $tree );
		if ( $again !== $content && parse_blocks( $again ) != $tree ) {
			return self::error( 'unsafe', 'El marcado de ' . self::phrase( $post ) . ' no vuelve a salir igual al leerlo y escribirlo: cambiar un bloque podría alterar otros. No la cambio por bloques; ábrela en el editor.' );
		}
		return array( 'post' => $post, 'seq' => self::root_seq( $content ), 'rewrite' => $again !== $content );
	}

	/* ------------------------------------------------------------------ */
	/* Marcado nuevo y patrones.                                            */
	/* ------------------------------------------------------------------ */

	/** Los bloques de un marcado nuevo, comprobados: `seq`, `markup` y `unknown` (los que no se pueden comprobar). */
	private static function fresh( $markup ) {
		$markup = trim( (string) $markup );
		if ( Digitalisimo_AI_Content_Secrets::masked( $markup ) ) {
			return self::error( 'masked', Digitalisimo_AI_Content_Secrets::MASKED );
		}
		if ( '' === $markup ) {
			return self::error( 'missing_content', 'Falta el marcado del bloque (content) o su texto (text).' );
		}
		if ( strlen( $markup ) > self::MAX_CONTENT ) {
			return self::error( 'too_big', 'Ese marcado es demasiado grande para cambiarlo desde aquí sin riesgo.' );
		}
		if ( ! self::has_blocks( $markup ) ) {
			return self::error( 'markup', 'En content va marcado de bloques completo (options dice cómo); para un párrafo de texto usa text. No cambié nada.' );
		}
		$why = self::markup_error( $markup );
		if ( '' !== $why ) {
			return self::error( 'markup', $why . ' No cambié nada.' );
		}
		// Como lo escribe WordPress: los mismos bloques (markup_error() ya lo comprobó), sin diferencias de forma.
		$markup = self::canonical( $markup );
		$seq    = self::root_seq( $markup );
		foreach ( $seq as $item ) {
			if ( is_string( $item ) && ! self::blank( $item ) ) {
				return self::error( 'markup', 'Hay texto fuera de los bloques («' . self::summary( $item, 60 ) . '»): cada parte va dentro de su bloque. No cambié nada.' );
			}
		}
		$unknown  = array();
		$registry = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance() : null;
		foreach ( self::flat_blocks( array_values( array_filter( $seq, 'is_array' ) ) ) as $block ) {
			$name = (string) $block['blockName'];
			if ( ! $registry || $registry->is_registered( $name ) ) {
				continue;
			}
			if ( 0 === strpos( $name, 'core/' ) ) {
				return self::error( 'unknown_block', 'WordPress no tiene el bloque «' . self::clip( substr( $name, 5 ), 40 ) . '». Usa los de siempre (paragraph, heading, list, image, quote, buttons, group, columns, separator, html…). No cambié nada.' );
			}
			$unknown[ $name ] = true;
		}
		if ( self::would_save( 'post_content', $markup ) !== $markup ) {
			return self::filtered( 'post_content', $markup );
		}
		return array( 'seq' => array_values( array_filter( $seq, 'is_array' ) ), 'markup' => $markup, 'unknown' => array_keys( $unknown ) );
	}

	private static function paragraph( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		return '' === $text ? '' : "<!-- wp:paragraph -->\n<p>" . htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' ) . "</p>\n<!-- /wp:paragraph -->";
	}

	/** Lo nuevo de una llamada: de `content`, de `text` o de `pattern` (sólo uno). */
	private static function incoming( array $input, $allow_pattern ) {
		$given = array_values( array_filter( array( 'content', 'text', 'pattern' ), function ( $key ) use ( $input ) { return isset( $input[ $key ] ) && '' !== trim( (string) ( is_scalar( $input[ $key ] ) ? $input[ $key ] : 'x' ) ); } ) );
		if ( 1 !== count( $given ) || ( 'pattern' === $given[0] && ! $allow_pattern ) ) {
			return self::error( 'missing_content', 'Hace falta una sola de estas: content (marcado de bloques)' . ( $allow_pattern ? ', text (un párrafo de texto) o pattern (un patrón).' : ' o text (un párrafo de texto).' ) );
		}
		if ( ! is_string( $input[ $given[0] ] ) ) {
			return self::error( 'value', 'En ' . $given[0] . ' va un texto.' );
		}
		if ( 'pattern' === $given[0] ) {
			$pattern = self::find_pattern( $input['pattern'], true );
			if ( is_wp_error( $pattern ) ) {
				return $pattern;
			}
			$markup = $pattern['synced'] ? '<!-- wp:block {"ref":' . (int) $pattern['id'] . '} /-->' : (string) $pattern['content'];
			$fresh  = self::fresh( $markup );
			return is_wp_error( $fresh ) ? $fresh : $fresh + array( 'pattern' => $pattern );
		}
		return self::fresh( 'text' === $given[0] ? self::paragraph( $input['text'] ) : $input['content'] );
	}

	protected static function locks( array $plan ) {
		return 'pattern_create' === ( $plan['action'] ?? '' ) ? array( 'new|' . self::PATTERN . '|' . self::norm( $plan['title'] ) ) : parent::locks( $plan );
	}

	/** El tipo de los patrones propios, o null si el sitio no los tiene. */
	private static function pattern_type() {
		if ( function_exists( 'post_type_exists' ) && ! post_type_exists( self::PATTERN ) ) {
			return null;
		}
		$type = get_post_type_object( self::PATTERN );
		return is_object( $type ) ? $type : (object) array( 'name' => self::PATTERN );
	}

	/** Los patrones propios (entradas `wp_block`) que la persona puede leer. */
	private static function own_patterns() {
		$out = array();
		foreach ( (array) get_posts( array( 'post_type' => self::PATTERN, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'no_found_rows' => true, 'suppress_filters' => true, 'orderby' => 'title', 'order' => 'ASC' ) ) as $post ) {
			if ( is_object( $post ) && self::PATTERN === (string) $post->post_type && current_user_can( 'read_post', (int) $post->ID ) ) {
				$out[ (int) $post->ID ] = $post;
			}
		}
		uasort( $out, function ( $a, $b ) { return strcmp( self::norm( $a->post_title ), self::norm( $b->post_title ) ) ?: ( (int) $a->ID <=> (int) $b->ID ); } );
		return $out;
	}

	/** Los patrones que registran el tema y los complementos: nombre => [título, contenido]. */
	private static function theme_patterns() {
		$out = array();
		if ( ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
			return $out;
		}
		foreach ( (array) WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( is_array( $pattern ) && ! empty( $pattern['name'] ) && isset( $pattern['content'] ) && ( ! isset( $pattern['inserter'] ) || false !== $pattern['inserter'] ) ) {
				$out[ (string) $pattern['name'] ] = array( (string) ( $pattern['title'] ?? $pattern['name'] ), (string) $pattern['content'] );
			}
		}
		return $out;
	}

	private static function synced( $post ) {
		return 'unsynced' !== (string) get_post_meta( (int) $post->ID, self::SYNC_META, true );
	}

	/**
	 * Un patrón por su número, su título o (si `$any`) el nombre de uno del tema.
	 *
	 * @return array|WP_Error `id` (0 si es del tema), `title`, `content`, `synced` y `post`.
	 */
	private static function find_pattern( $wanted, $any = false ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_pattern', 'Falta qué patrón (pattern): su nombre, como lo da patterns.' );
		}
		$own   = self::own_patterns();
		$names = array();
		foreach ( $own as $id => $post ) {
			$names[ 'p' . $id ] = array( (string) $post->post_title, (string) $id );
		}
		$theme = $any ? self::theme_patterns() : array();
		foreach ( $theme as $name => $pair ) {
			$names[ 't' . $name ] = array( $pair[0], $name );
		}
		$key = self::pick( $wanted, $names, 'ningún patrón' );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( 't' === $key[0] ) {
			$pair = $theme[ substr( $key, 1 ) ];
			return array( 'id' => 0, 'title' => $pair[0], 'content' => $pair[1], 'synced' => false, 'post' => null );
		}
		$post = $own[ (int) substr( $key, 1 ) ];
		return array( 'id' => (int) $post->ID, 'title' => (string) $post->post_title, 'content' => (string) $post->post_content, 'synced' => self::synced( $post ), 'post' => $post );
	}

	/** Los contenidos que muestran ese patrón sincronizado: número => frase. */
	private static function uses( $id ) {
		global $wpdb;
		$ids = array();
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'get_col' ) && method_exists( $wpdb, 'esc_like' ) && isset( $wpdb->posts ) ) {
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','future','draft','pending','private') AND post_type NOT IN ('revision') AND post_content LIKE %s LIMIT 200", '%' . $wpdb->esc_like( '"ref":' . (int) $id ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			foreach ( (array) get_posts( array( 'post_type' => 'any', 'post_status' => self::STATUSES, 'posts_per_page' => 200, 'no_found_rows' => true, 'suppress_filters' => true ) ) as $post ) {
				$ids[] = is_object( $post ) ? (int) $post->ID : 0;
			}
		}
		$find = '/<!--\s+wp:block\s+\{[^>]*"ref":' . (int) $id . '[,}\s]/';
		$hits = array();
		foreach ( $ids as $pid ) {
			$post = get_post( (int) $pid );
			if ( $post && (int) $post->ID !== (int) $id && preg_match( $find, (string) $post->post_content ) ) {
				$hits[] = $post;
			}
		}
		$out = self::readable( $hits );
		// Un bloque lateral (widget de bloques) también puede mostrarlo.
		foreach ( (array) get_option( 'widget_block', array() ) as $widget ) {
			if ( is_array( $widget ) && preg_match( $find, (string) ( $widget['content'] ?? '' ) ) ) {
				$out['w'] = 'un bloque lateral o del pie de tu sitio';
			}
		}
		return $out;
	}

	private static function patterns_out( array $input ) {
		$bad = self::keys( $input, array( 'pattern' ), 'patterns' );
		if ( $bad ) {
			return $bad;
		}
		if ( '' !== self::clean( $input['pattern'] ?? '' ) ) {
			$one = self::find_pattern( $input['pattern'], true );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$out = array( 'titulo' => $one['title'], 'propio' => (bool) $one['id'], 'sincronizado' => (bool) $one['synced'], 'marcado' => strlen( $one['content'] ) > 60000 ? substr( $one['content'], 0, 60000 ) : $one['content'] );
			if ( $one['id'] ) {
				$out['pattern_id'] = $one['id'];
				$out['se_usa_en']  = array_values( self::uses( $one['id'] ) );
			}
			return $out;
		}
		$own = array();
		foreach ( self::own_patterns() as $id => $post ) {
			$own[] = array( 'pattern_id' => $id, 'titulo' => (string) $post->post_title, 'sincronizado' => self::synced( $post ), 'texto' => self::summary( $post->post_content, 80 ) );
		}
		$theme = array();
		foreach ( array_slice( self::theme_patterns(), 0, 80, true ) as $name => $pair ) {
			$theme[] = array( 'nombre' => $name, 'titulo' => $pair[0] );
		}
		return array( 'propios' => $own, 'del_tema' => $theme, 'nota' => 'Con pattern (su título o nombre) se ve su marcado y dónde se usa. Los del tema se pueden insertar, no cambiar.' );
	}

	/* ------------------------------------------------------------------ */
	/* El plan (sin escribir nada).                                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( ! self::ready() ) {
			return self::error( 'no_blocks', 'Este sitio no tiene el editor de bloques.' );
		}
		if ( 0 === strpos( $action, 'pattern_' ) ) {
			return self::plan_pattern( $action, $input );
		}
		$allowed = array(
			'insert'  => array_merge( self::TARGET, array( 'content', 'text', 'pattern' ), self::PLACE ),
			'replace' => array_merge( self::TARGET, array( 'block', 'content', 'text' ) ),
			'move'    => array_merge( self::TARGET, array( 'block' ), self::PLACE ),
			'remove'  => array_merge( self::TARGET, array( 'block' ) ),
		);
		if ( ! isset( $allowed[ $action ] ) ) {
			return self::error( 'action', 'Esa acción no existe.' );
		}
		$bad = self::keys( $input, $allowed[ $action ], $action );
		if ( $bad ) {
			return $bad;
		}
		$doc = self::doc( $input );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$post = $doc['post'];
		$seq  = $doc['seq'];
		$plan = array( 'action' => $action, 'post' => $post, 'before' => md5( (string) $post->post_content ), 'rewrite' => (bool) $doc['rewrite'], 'unknown' => array(), 'words' => array() );
		$miss = function ( array $path ) {
			return self::error( 'no_block', 'Ese contenido no tiene el bloque ' . implode( '.', $path ) . '. Míralos con list: los números cambian con cada cambio.' );
		};
		// Dónde: after, before o inside (uno solo), con el bloque de referencia.
		$place = null;
		if ( in_array( $action, array( 'insert', 'move' ), true ) ) {
			$given = array_values( array_filter( self::PLACE, function ( $key ) use ( $input ) { return isset( $input[ $key ] ) && '' !== trim( (string) ( is_scalar( $input[ $key ] ) ? $input[ $key ] : 'x' ) ); } ) );
			if ( count( $given ) > 1 || ( 'move' === $action && ! $given ) ) {
				return self::error( 'place', 'Falta a dónde: uno solo de after, before o inside (el número de un bloque).' );
			}
			if ( $given ) {
				$path = self::path( $input[ $given[0] ], $given[0] );
				if ( is_wp_error( $path ) ) {
					return $path;
				}
				$anchor = self::block_at( $seq, $path );
				if ( ! $anchor ) {
					return $miss( $path );
				}
				if ( 'inside' === $given[0] && ! array_filter( self::inner_seq( $anchor ), 'is_array' ) ) {
					return self::error( 'empty_inside', self::ucfirst( self::block_words( $anchor ) ) . ' no tiene bloques adentro, así que no sé en qué parte de su marcado va lo nuevo. Cámbialo entero con replace. No cambié nada.' );
				}
				$place = array( 'how' => $given[0], 'path' => $path, 'anchor' => $anchor );
			}
		}
		$target = null;
		if ( 'insert' !== $action ) {
			$tpath = self::path( $input['block'] ?? '' );
			if ( is_wp_error( $tpath ) ) {
				return $tpath;
			}
			$target = self::block_at( $seq, $tpath );
			if ( ! $target ) {
				return $miss( $tpath );
			}
		}
		$where = function () use ( $place ) {
			if ( ! $place ) {
				return 'al final';
			}
			$words = self::block_words( $place['anchor'] );
			return 'inside' === $place['how'] ? 'dentro ' . self::of( $words ) . ', al final' : ( 'after' === $place['how'] ? 'después ' : 'antes ' ) . self::of( $words );
		};
		$land  = function ( array $seq, array $new ) use ( $place ) {
			if ( ! $place ) {
				return self::append( $seq, $new );
			}
			$path = self::marked( $seq );
			if ( ! $path ) {
				return null;
			}
			if ( 'inside' === $place['how'] ) {
				return self::edit( $seq, $path, function ( array $level, $i ) use ( $new ) {
					$level[ $i ] = self::with_inner( $level[ $i ], self::append( self::inner_seq( $level[ $i ] ), $new, true ) );
					return $level;
				} );
			}
			return self::edit( $seq, $path, function ( array $level, $i ) use ( $new, $place ) {
				return self::put( $level, $i, $new, 'after' === $place['how'] );
			} );
		};
		$mark  = function ( array $seq ) use ( $place ) {
			return ! $place ? $seq : self::edit( $seq, $place['path'], function ( array $level, $i ) {
				$level[ $i ]['_digi'] = true;
				return $level;
			} );
		};
		$unmark = function ( array $seq ) use ( $place ) {
			$path = $place ? self::marked( $seq ) : null;
			return ! $path ? $seq : self::edit( $seq, $path, function ( array $level, $i ) {
				unset( $level[ $i ]['_digi'] );
				return $level;
			} );
		};
		switch ( $action ) {
			case 'insert':
				$new = self::incoming( $input, true );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$seq             = $unmark( $land( $mark( $seq ), $new['seq'] ) );
				$plan['unknown'] = $new['unknown'];
				$plan['words']   = array( 'new' => isset( $new['pattern'] ) ? 'el patrón «' . self::clip( $new['pattern']['title'] ) . '»' . ( $new['pattern']['synced'] ? '' : ' (una copia suelta)' ) : self::several( $new['seq'] ), 'where' => $where() ) + ( isset( $new['pattern'] ) ? array( 'pattern' => (string) $new['pattern']['content'] ) : array() );
				break;
			case 'replace':
				$new = self::incoming( $input, false );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				if ( 1 === count( $new['seq'] ) && serialize_blocks( array( $target ) ) === serialize_blocks( $new['seq'] ) ) {
					return self::nothing( self::ucfirst( self::block_words( $target ) ) . ' ya está así.' );
				}
				$seq = self::edit( $seq, $tpath, function ( array $level, $i ) use ( $new ) {
					$items = array();
					foreach ( $new['seq'] as $item ) {
						if ( $items ) {
							$items[] = self::SEP;
						}
						$items[] = $item;
					}
					array_splice( $level, $i, 1, $items );
					return $level;
				} );
				$same            = 1 === count( $new['seq'] ) && self::block_text( $target, 100000 ) === self::block_text( $new['seq'][0], 100000 ) && (string) $target['blockName'] === (string) $new['seq'][0]['blockName'];
				$plan['unknown'] = $new['unknown'];
				$plan['words']   = array( 'old' => self::block_words( $target ), 'new' => self::several( $new['seq'] ), 'same_text' => $same );
				break;
			case 'remove':
				$seq           = self::edit( $seq, $tpath, array( __CLASS__, 'cut' ) );
				$plan['words'] = array( 'old' => self::block_words( $target ), 'inner' => count( self::flat_blocks( array( $target ) ) ) - 1 );
				break;
			case 'move':
				if ( $tpath === array_slice( $place['path'], 0, count( $tpath ) ) ) {
					return self::error( 'loop', 'No puedo mover un bloque junto a sí mismo ni adentro de sí mismo.' );
				}
				$seq = self::edit( $mark( $seq ), $tpath, array( __CLASS__, 'cut' ) );
				$seq = $seq ? $unmark( $land( $seq, array( $target ) ) ) : null;
				if ( $seq && self::root_markup( $seq ) === self::root_markup( $doc['seq'] ) ) {
					return self::nothing( self::ucfirst( self::block_words( $target ) ) . ' ya está ahí.' );
				}
				$plan['words'] = array( 'old' => self::block_words( $target ), 'where' => $where() );
				break;
		}
		if ( ! is_array( $seq ) ) {
			return self::error( 'no_block', 'No encontré ese bloque. Míralos con list.' );
		}
		$content = self::root_markup( $seq );
		$why     = self::markup_error( $content );
		if ( '' !== $why || strlen( $content ) > self::MAX_CONTENT ) {
			return self::error( 'unsafe', 'Con ese cambio el contenido no volvería a leerse igual. No cambié nada.' );
		}
		if ( self::would_save( 'post_content', $content, (int) $post->ID ) !== $content ) {
			return self::filtered( 'post_content', $content, (int) $post->ID, self::ucfirst( self::phrase( $post ) ) . ' tiene (o el cambio trae) código que tu usuario no puede publicar y WordPress se lo quitaría al guardar. No cambié nada.' );
		}
		foreach ( array( 'post_title', 'post_excerpt' ) as $column ) {
			if ( self::would_save( $column, (string) $post->$column, (int) $post->ID ) !== (string) $post->$column ) {
				return self::error( 'filtered', self::ucfirst( self::phrase( $post ) ) . ' tiene código que tu usuario no puede publicar y WordPress se lo quitaría al guardar. No cambié nada.' );
			}
		}
		$plan['content'] = $content;
		return $plan;
	}

	private static function plan_pattern( $action, array $input ) {
		$type = self::pattern_type();
		if ( ! $type ) {
			return self::error( 'no_patterns', 'Este sitio no tiene patrones de bloques.' );
		}
		if ( 'pattern_create' === $action ) {
			$bad = self::keys( $input, array( 'title', 'content', 'text', 'synced' ), $action );
			if ( $bad ) {
				return $bad;
			}
			if ( ! current_user_can( self::type_cap( $type, 'create_posts' ) ) || ! current_user_can( self::type_cap( $type, 'publish_posts' ) ) ) {
				return self::forbidden( 'Tu usuario no puede crear patrones (eso lo hace un autor, un editor o quien administra el sitio).' );
			}
			$title = self::clean( $input['title'] ?? '' );
			if ( '' === $title ) {
				return self::error( 'missing_title', 'Falta el nombre del patrón (title).' );
			}
			foreach ( self::own_patterns() as $have ) {
				if ( self::norm( $have->post_title ) === self::norm( $title ) ) {
					return self::error( 'exists', 'Ya hay un patrón que se llama «' . self::clip( $have->post_title ) . '». Para cambiarlo usa pattern_edit; para tener otro, dale otro nombre. No creé nada.' );
				}
			}
			$new = self::incoming( array_diff_key( $input, array( 'pattern' => 1 ) ), false );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$synced = array_key_exists( 'synced', $input ) ? self::yes_no( $input['synced'] ) : true;
			if ( null === $synced ) {
				return self::error( 'value', 'En synced vale true o false.' );
			}
			return array( 'action' => $action, 'title' => $title, 'content' => $new['markup'], 'synced' => $synced, 'unknown' => $new['unknown'], 'words' => self::several( $new['seq'] ) );
		}
		$bad = self::keys( $input, 'pattern_edit' === $action ? array( 'pattern', 'title', 'content', 'text' ) : array( 'pattern' ), $action );
		if ( $bad ) {
			return $bad;
		}
		$pattern = self::find_pattern( $input['pattern'] ?? '' );
		if ( is_wp_error( $pattern ) ) {
			return $pattern;
		}
		$post = $pattern['post'];
		$plan = array( 'action' => $action, 'post' => $post, 'before' => md5( $post->post_title . '|' . $post->post_content . '|' . $post->post_status ), 'synced' => $pattern['synced'], 'uses' => $pattern['synced'] ? self::uses( (int) $post->ID ) : array(), 'unknown' => array() );
		if ( 'pattern_delete' === $action ) {
			if ( ! current_user_can( 'delete_post', (int) $post->ID ) ) {
				return self::forbidden( 'Tu usuario no puede borrar ese patrón.' );
			}
			$lost = self::bin_on() ? self::bin_alters( $post ) : '';
			if ( '' !== $lost ) {
				return self::error( 'filtered', 'El patrón «' . self::clip( $post->post_title ) . '» tiene ' . $lost . ' que tu usuario no puede guardar: al mandarlo a la papelera, el sitio se lo quitaría y no se podría regresar igual. No cambié nada. Que lo borre quien administra el sitio.', 403 );
			}
			return $plan + array( 'trash' => self::bin_on() );
		}
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar ese patrón.' );
		}
		$changes = array();
		if ( isset( $input['title'] ) ) {
			$title = self::clean( $input['title'] );
			if ( '' === $title ) {
				return self::error( 'value', 'El nombre del patrón no puede quedar vacío.' );
			}
			foreach ( self::own_patterns() as $have ) {
				if ( (int) $have->ID !== (int) $post->ID && self::norm( $have->post_title ) === self::norm( $title ) ) {
					return self::error( 'exists', 'Ya hay otro patrón que se llama «' . self::clip( $have->post_title ) . '». No cambié nada.' );
				}
			}
			if ( $title !== (string) $post->post_title ) {
				$changes['title'] = array( (string) $post->post_title, $title );
			}
		}
		if ( isset( $input['content'] ) || isset( $input['text'] ) ) {
			$new = self::incoming( array_diff_key( $input, array( 'pattern' => 1 ) ), false );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			if ( $new['markup'] !== (string) $post->post_content ) {
				$changes['content'] = array( (string) $post->post_content, $new['markup'] );
				$plan['unknown']    = $new['unknown'];
			}
		} elseif ( ! isset( $input['title'] ) ) {
			return self::error( 'missing_set', 'Falta qué cambia del patrón: title o content.' );
		}
		if ( ! $changes ) {
			return self::nothing( 'El patrón «' . self::clip( $post->post_title ) . '» ya está así.' );
		}
		return $plan + array( 'changes' => $changes );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		$action = $plan['action'];
		if ( 'pattern_create' === $action ) {
			$id = wp_insert_post( wp_slash( array( 'post_type' => self::PATTERN, 'post_status' => 'publish', 'post_title' => $plan['title'], 'post_content' => $plan['content'], 'post_author' => (int) get_current_user_id() ) ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				return self::error( 'create_failed', 'No pude crear el patrón. No cambié nada.', 500 );
			}
			if ( ! $plan['synced'] ) {
				update_post_meta( (int) $id, self::SYNC_META, 'unsynced' );
			}
			$post   = get_post( (int) $id );
			$change = self::add( array( 'action' => $action, 'post' => (int) $id, 'title' => (string) $post->post_title, 'before' => null, 'after' => self::whole( $post ) ) );
			return array( 'ok' => true, 'change_id' => $change, 'pattern_id' => (int) $id, 'titulo' => (string) $post->post_title, 'sincronizado' => (bool) $plan['synced'], 'nota' => 'Para ponerlo en un contenido: insert con pattern. Se puede deshacer con action undo y este change_id (manda el patrón a la papelera).' );
		}
		$post = $plan['post'];
		$id   = (int) $post->ID;
		if ( 'pattern_delete' === $action ) {
			$change = self::add( array( 'action' => $action, 'post' => $id, 'title' => (string) $post->post_title, 'before' => array( 'status' => (string) $post->post_status, 'was' => md5( (string) $post->post_content ), 'sizes' => self::sizes( $post->post_content ) ), 'after' => '', 'final' => ! $plan['trash'] ) );
			$done   = $plan['trash'] ? wp_trash_post( $id ) : wp_delete_post( $id, true );
			if ( ! $done ) {
				self::drop( $change );
				return self::error( 'delete_failed', 'No pude borrar el patrón. No cambié nada.', 500 );
			}
			self::update_entry( $change, array( 'after' => 'trash' ) );
			return array( 'ok' => true, 'change_id' => $change, 'titulo' => (string) $post->post_title, 'nota' => $plan['trash'] ? 'Quedó en la papelera: se puede deshacer con action undo y este change_id.' : 'Se borró para siempre: no se puede deshacer.' );
		}
		$data   = array( 'ID' => $id );
		$before = array();
		if ( 'pattern_edit' === $action ) {
			foreach ( $plan['changes'] as $key => $pair ) {
				$data[ 'title' === $key ? 'post_title' : 'post_content' ] = $pair[1];
				$before[ $key ]                                          = $pair[0];
			}
		} else {
			$data['post_content'] = $plan['content'];
			$before['content']    = (string) $post->post_content;
		}
		// La copia para deshacer se guarda ANTES de escribir; y una versión de WordPress de cómo estaba.
		$change   = self::add( array( 'action' => $action, 'post' => $id, 'title' => (string) $post->post_title, 'before' => $before, 'after' => '' ) );
		$revision = function_exists( 'wp_save_post_revision' ) && function_exists( 'post_type_supports' ) && post_type_supports( (string) $post->post_type, 'revisions' ) ? wp_save_post_revision( $id ) : 0;
		$done     = wp_update_post( wp_slash( $data ), true );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		$now = get_post( $id );
		if ( ( is_wp_error( $done ) || ! $done ) && $now && (string) $now->post_content === (string) $post->post_content && (string) $now->post_title === (string) $post->post_title ) {
			self::drop( $change );
			return self::error( 'save_failed', 'No pude guardar el cambio. No cambié nada.', 500 );
		}
		self::update_entry( $change, array( 'after' => md5( $now->post_title . '|' . $now->post_content ), 'title' => (string) $now->post_title ) );
		$out = array( 'ok' => true, 'change_id' => $change, 'post_id' => $id, 'titulo' => (string) $now->post_title );
		if ( isset( $data['post_content'] ) && (string) $now->post_content !== (string) $data['post_content'] ) {
			$out['aviso'] = 'WordPress guardó el contenido distinto de lo pedido. Revísalo con list; se puede deshacer.';
		}
		if ( 'pattern_edit' !== $action ) {
			$rows = array();
			self::rows( self::root_seq( (string) $now->post_content ), array(), $rows );
			$out['bloques'] = array_slice( $rows, 0, 60 );
		}
		$out['nota'] = 'Se puede deshacer con action undo y este change_id.' . ( $revision && ! is_wp_error( $revision ) ? ' Además quedó una versión de cómo estaba en el historial de WordPress.' : '' );
		return $out;
	}

	/**
	 * Mandar a la papelera o sacar de ella guarda el contenido otra vez: qué perdería con esta persona, dicho; '' si nada. Que
	 * WordPress lo escriba de otra forma (una foto, un separador, un «&») no es perder algo.
	 */
	private static function bin_alters( $post ) {
		$out = '';
		foreach ( array( 'post_content', 'post_title', 'post_excerpt' ) as $column ) {
			$was  = (string) ( $post->$column ?? '' );
			$is   = self::would_save( $column, $was, (int) $post->ID );
			$lost = Digitalisimo_AI_Content_Parts::strips( $was, $is );
			if ( 'code' === $lost ) {
				return 'código';
			}
			if ( 'seen' === $lost && '' === $out ) {
				$out = 'contenido' . ( preg_match( '/^ Se quita: (.+?)\.(?: Se agrega: |$)/s', Digitalisimo_AI_Content_Parts::words( $was, $is ), $m ) ? ' (' . $m[1] . ')' : '' );
			}
		}
		return $out;
	}

	/** Cuántas fotos traen otros tamaños para otras pantallas. */
	private static function sizes( $html ) {
		return (int) preg_match_all( '/<(?:img|source)\b[^>]*\ssrcset\s*=/i', (string) $html );
	}

	/** Cómo volvió de la papelera: WordPress pudo escribirlo de otra forma, al mandarlo o al sacarlo (bin_alters()). */
	private static function back_words( array $before, $now ) {
		if ( ! isset( $before['was'] ) ) {
			return '.'; // De antes de que se anotara.
		}
		if ( md5( $now ) === $before['was'] ) {
			return ', como estaba.';
		}
		$less = (int) ( $before['sizes'] ?? 0 ) - self::sizes( $now );
		return ' y se ve igual, aunque WordPress lo escribió de otra forma.' . ( $less > 0 ? ' ' . ( 1 === $less ? 'Una foto perdió' : $less . ' fotos perdieron' ) . ' sus tamaños alternos (los que se cargan según la pantalla): si los necesitas, vuelve a poner la foto.' : '' );
	}

	protected static function took_effect( array $entry ) {
		// Lo borrado para siempre también cuenta: «deshaz lo último» debe decir que no se puede, no deshacer otro cambio.
		return '' !== (string) ( $entry['after'] ?? '' );
	}

	protected static function undo_check( array $entry ) {
		$action = (string) ( $entry['action'] ?? '' );
		$post   = get_post( (int) ( $entry['post'] ?? 0 ) );
		if ( ! empty( $entry['final'] ) ) {
			return self::error( 'final', 'Ese patrón se borró para siempre: no se puede deshacer.', 412 );
		}
		if ( ! $post ) {
			return self::error( 'gone', 'Eso ya no existe: no hay nada que deshacer ahí.', 412 );
		}
		$what  = self::PATTERN === (string) $post->post_type ? 'el patrón «' . self::clip( $post->post_title ) . '»' : self::phrase( $post );
		$since = self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar ' . $what . ': no lo deshago para no borrar ese cambio.', 412 );
		if ( 'pattern_delete' === $action ) {
			if ( 'trash' !== (string) $post->post_status ) {
				return self::error( 'gone', self::ucfirst( $what ) . ' ya no está en la papelera.', 412 );
			}
			$lost = self::bin_alters( $post );
			if ( '' !== $lost ) {
				return self::error( 'filtered', self::ucfirst( $what ) . ' tiene ' . $lost . ' que tu usuario no puede guardar: al sacarlo de la papelera, el sitio se lo quitaría. No cambié nada. Que lo deshaga quien administra el sitio.', 403 );
			}
			return current_user_can( 'delete_post', (int) $post->ID ) ? array( 'post' => $post, 'what' => $what ) : self::forbidden( 'Tu usuario no puede deshacer ese cambio.' );
		}
		if ( 'trash' === (string) $post->post_status ) {
			return self::error( 'gone', self::ucfirst( $what ) . ' está en la papelera.', 412 );
		}
		if ( 'pattern_create' === $action ) {
			if ( self::whole( $post ) !== (string) $entry['after'] ) {
				return $since;
			}
			if ( self::uses( (int) $post->ID ) ) {
				return self::error( 'in_use', self::ucfirst( $what ) . ' ya se usa en algún contenido: no lo borro. Si ya no lo quieres, quítalo de ahí y bórralo con pattern_delete.', 412 );
			}
			return current_user_can( 'delete_post', (int) $post->ID ) ? array( 'post' => $post, 'what' => $what ) : self::forbidden( 'Tu usuario no puede deshacer ese cambio.' );
		}
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede deshacer ese cambio.' );
		}
		if ( md5( $post->post_title . '|' . $post->post_content ) !== (string) $entry['after'] ) {
			return $since;
		}
		$content = array_key_exists( 'content', (array) $entry['before'] ) ? (string) $entry['before']['content'] : (string) $post->post_content;
		if ( self::would_save( 'post_content', $content, (int) $post->ID ) !== $content ) {
			return self::error( 'filtered', 'Lo que había antes tiene código que tu usuario no puede publicar: no puedo regresarlo igual. Que lo deshaga quien administra el sitio.', 403 );
		}
		return array( 'post' => $post, 'what' => $what, 'state' => (string) $entry['after'] );
	}

	protected static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$action = (string) $entry['action'];
		if ( 'pattern_create' === $action ) {
			return self::throw_away( $post );
		}
		if ( 'pattern_delete' === $action ) {
			$status = (string) ( $entry['before']['status'] ?? 'publish' );
			if ( ! wp_untrash_post( $id ) ) {
				return self::error( 'save_failed', 'No pude sacar el patrón de la papelera.', 500 );
			}
			$now = get_post( $id );
			if ( $now && (string) $now->post_status !== $status ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => $status ) );
				$now = get_post( $id );
			}
			if ( ! $now || (string) $now->post_status !== $status ) {
				return self::error( 'undo_partial', 'El patrón salió de la papelera, pero no quedó como estaba (revísalo en tu escritorio).', 500 );
			}
			return array( 'ok' => true, 'titulo' => (string) $post->post_title, 'nota' => 'El patrón volvió de la papelera' . self::back_words( (array) $entry['before'], (string) $now->post_content ) );
		}
		$data = array( 'ID' => $id );
		foreach ( (array) $entry['before'] as $key => $value ) {
			$data[ 'title' === $key ? 'post_title' : 'post_content' ] = (string) $value;
		}
		$done = wp_update_post( wp_slash( $data ), true );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		$now = get_post( $id );
		foreach ( array_diff_key( $data, array( 'ID' => 1 ) ) as $column => $value ) {
			if ( is_wp_error( $done ) || ! $done || (string) $now->$column !== $value ) {
				// A medias no cuenta como deshecho: se anota cómo quedó para poder intentarlo otra vez.
				self::update_entry( (string) $entry['id'], array( 'after' => md5( $now->post_title . '|' . $now->post_content ) ) );
				return self::error( 'undo_partial', 'No pude dejarlo como estaba. Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.', 500 );
			}
		}
		return array( 'ok' => true, 'post_id' => $id, 'nota' => 'Quedó como estaba antes de ese cambio.' );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		$action = $plan['action'];
		$tail   = '';
		if ( ! empty( $plan['unknown'] ) ) {
			$tail .= ' Ojo: no puedo comprobar ' . ( 1 === count( $plan['unknown'] ) ? 'el bloque ' : 'los bloques ' ) . self::join( array_map( function ( $n ) { return '«' . self::clip( $n, 40 ) . '»'; }, $plan['unknown'] ) ) . ' (de otro complemento): si su marcado no es el que espera, el editor lo marcará como no válido.';
		}
		if ( 'pattern_create' === $action ) {
			return self::with_parts( array( 'text' => 'Voy a crear el patrón «' . self::clip( $plan['title'] ) . '» con ' . $plan['words'] . '. ' . ( $plan['synced'] ? 'Es sincronizado: lo que se cambie en él cambiará en todos los lugares donde se ponga.' : 'Es suelto: cada lugar donde se ponga tendrá su propia copia.' ), 'undo' => true ), '', $plan['content'], $tail );
		}
		$post = $plan['post'];
		if ( 0 === strpos( $action, 'pattern_' ) ) {
			$named = 'el patrón «' . self::clip( $post->post_title ) . '»';
			$uses  = array_values( $plan['uses'] );
			$where = $uses ? self::join( array_slice( $uses, 0, 5 ) ) . ( count( $uses ) > 5 ? ' y otros' : '' ) : '';
			if ( 'pattern_delete' === $action ) {
				$text = 'Voy a ' . ( $plan['trash'] ? 'mandar a la papelera ' : 'borrar para siempre ' ) . $named . '.';
				$text .= $uses ? ' Hoy se ve en ' . $where . ': ahí dejará de verse.' : ( $plan['synced'] ? ' No encontré ningún contenido que lo muestre.' : ' Las copias que ya se pusieron en tus contenidos no cambian.' );
				if ( ! $plan['trash'] ) {
					return array( 'text' => $text . ' En este sitio la papelera está apagada: no se puede deshacer.', 'undo' => false, 'final' => 'No se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, quiero borrar este patrón para siempre.' );
				}
				return array( 'text' => $text, 'undo' => true, 'ack' => (bool) $uses, 'ack_label' => 'Sí, quiero quitar este patrón de donde se ve.' );
			}
			$parts = array();
			if ( isset( $plan['changes']['title'] ) ) {
				$parts[] = 'su nombre será «' . self::clip( $plan['changes']['title'][1] ) . '»';
			}
			if ( isset( $plan['changes']['content'] ) ) {
				$parts[] = 'su contenido será: «' . self::summary( $plan['changes']['content'][1], 140 ) . '» (hoy: «' . self::summary( $plan['changes']['content'][0], 100 ) . '»)';
			}
			$text = 'Voy a cambiar ' . $named . ': ' . self::join( $parts ) . '.';
			if ( isset( $plan['changes']['content'] ) ) {
				$text .= $uses ? ' Es sincronizado: el cambio se verá en ' . $where . '.' : ( $plan['synced'] ? '' : ' Las copias que ya se pusieron en tus contenidos no cambian.' );
			}
			return self::with_parts( array( 'text' => $text, 'undo' => true ), $plan['changes']['content'][0] ?? '', $plan['changes']['content'][1] ?? '', $tail . ' Se guarda cómo estaba.' );
		}
		$in = self::phrase( $post );
		$w  = $plan['words'];
		switch ( $action ) {
			case 'insert':
				$text = 'Voy a agregar a ' . $in . ', ' . $w['where'] . ', ' . $w['new'] . '.';
				break;
			case 'replace':
				$text = ! empty( $w['same_text'] ) ? 'Voy a cambiar en ' . $in . ' el formato ' . self::of( $w['old'] ) . ' (no sus palabras).' : 'Voy a cambiar en ' . $in . ' ' . $w['old'] . ' por ' . $w['new'] . '.';
				break;
			case 'remove':
				$text = 'Voy a quitar de ' . $in . ' ' . $w['old'] . ( $w['inner'] > 0 ? ', con todo lo que lleva adentro' : '' ) . '.';
				break;
			default:
				$text = 'Voy a mover en ' . $in . ' ' . $w['old'] . ': quedará ' . $w['where'] . '.';
		}
		if ( self::live( $post ) ) {
			$tail = ' Está ' . self::status_word( $post ) . ': el cambio se verá enseguida.' . $tail;
		}
		$pair = 'move' === $action ? array( '', '' ) : array( (string) $post->post_content, $plan['content'] );
		if ( isset( $w['pattern'] ) ) {
			$pair = array( '', $w['pattern'] ); // Lo que trae adentro el patrón que se pone.
		}
		return self::with_parts( array( 'text' => $text, 'undo' => true ), $pair[0], $pair[1], $tail . ' Se guarda cómo estaba.' );
	}

	/** Lo que hay y lo que vuelve al deshacer (ver Digitalisimo_AI_Sealed_Tool::returned()). */
	protected static function returned( array $plan ) {
		$entry = $plan['entry'];
		$body  = (string) $plan['post']->post_content;
		if ( 'pattern_delete' === (string) $entry['action'] ) {
			return array( '', $body );
		}
		return 'pattern_create' === (string) $entry['action'] ? array( '', '' ) : array( $body, (string) ( $entry['before']['content'] ?? '' ) );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		switch ( (string) $entry['action'] ) {
			case 'pattern_create':
				return self::throw_card( $plan['what'], ', que creé en ese cambio. Nadie lo cambió ni lo usó después.' );
			case 'pattern_delete':
				return array( 'text' => 'Voy a sacar de la papelera ' . $plan['what'] . ': volverá a verse donde estaba puesto.', 'undo' => false );
		}
		return array( 'text' => 'Voy a dejar ' . $plan['what'] . ' como estaba antes de mi cambio' . ( self::live( $plan['post'] ) ? '. Se verá enseguida en tu sitio' : '' ) . '.', 'undo' => false );
	}
}
