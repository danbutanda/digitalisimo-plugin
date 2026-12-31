<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-sealed-tool.php';
require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';

/**
 * Lo común de las herramientas de diseño general del constructor (docs/ASSISTANT.md, «El diseño general»):
 * `digitalisimo-ia/builder-design`, `builder-code` y `builder-assets`. Viajan a pedido, en el grupo `estilo`
 * (Digitalisimo_AI_Assistant_Tools::GROUPS), y sus errores empiezan con `digitalisimo_ia_builder_` (NOT_APPLIED_PREFIXES: todo
 * 4xx sale antes de escribir). El sello, los candados, la relectura y «ya está así» son de Digitalisimo_AI_Sealed_Tool; aquí:
 *
 * - keys(): lo que una acción no conoce se rechaza en código diciendo lo que vale.
 * - permission(): por el MCP, WordPress cambia una negativa con motivo por un «sin permiso» a secas; ahí el permiso sólo dice
 *   quién puede, y lo que no vale lo dice execute().
 * - uses(): en cuántas páginas y plantillas se usa algo (un color, una clase, una fuente, un widget global), con nombres.
 * - Código: de dónde trae cosas (hosts()), y la frase y la casilla de todo lo que lo pone o lo regresa (code_final()).
 */
abstract class Digitalisimo_AI_Builder_Tool extends Digitalisimo_AI_Sealed_Tool {
	/** Las claves que admite cada acción, sin `action` ni `seal`. */
	const KEYS = array();
	/** Hasta aquí se guarda lo de antes para deshacer (bytes). */
	const COPY_MAX = 204800;

	/** Los registros llevan código y ajustes de antes: lo vencido se borra solo, con la limpieza diaria de las de administración. */
	protected static function add( array $entry ) {
		if ( class_exists( 'Digitalisimo_AI_Admin_Tool' ) && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( Digitalisimo_AI_Admin_Tool::PURGE ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', Digitalisimo_AI_Admin_Tool::PURGE );
		}
		return parent::add( $entry );
	}

	/** La entrada, si sus claves son de su acción; si no, el error. Una vacía de otra acción no pide nada. */
	protected static function keys( array $input ) {
		$action = is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( ! isset( static::KEYS[ $action ] ) ) {
			return $input; // La acción que no existe la rechaza la clase base.
		}
		$valid = static::KEYS[ $action ];
		$all   = array_merge( ...array_values( static::KEYS ) );
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( 'action' === $key || in_array( $key, $valid, true ) ) {
				continue;
			}
			if ( in_array( $key, $all, true ) && in_array( $value, array( null, '', array(), false, 0 ), true ) ) {
				unset( $input[ $key ] );
				continue;
			}
			return self::error( 'unknown_key', '«' . self::clip( $key, 40 ) . '» no va en action ' . $action . ': ' . ( $valid ? 'van ' . self::join( $valid ) : 'no lleva nada más' ) . '. No cambié nada.' );
		}
		return $input;
	}

	public static function permission( $input = null ) {
		if ( class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( static::NAME ) ) {
			return parent::permission( $input );
		}
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return false;
		}
		$input = is_array( $input ) ? $input : array();
		$can   = static::can( is_string( $input['action'] ?? null ) ? $input['action'] : '', $input );
		return is_wp_error( $can ) && self::ERR_FORBIDDEN !== substr( $can->get_error_code(), -strlen( self::ERR_FORBIDDEN ) ) ? true : $can;
	}
	const ERR_FORBIDDEN = 'forbidden';

	/** La definición común: esquema cerrado, con `seal` declarada (Confirm::for_chat() no se la enseña al modelo). */
	protected static function ability( $label, $description, array $properties ) {
		return array(
			'label'               => $label,
			'description'         => $description,
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array( 'action' => array( 'type' => 'string', 'enum' => array_merge( static::READS, static::ACTIONS ) ) ) + $properties + array( 'change_id' => array( 'type' => 'string', 'maxLength' => 32 ), 'seal' => array( 'type' => 'string', 'maxLength' => 64 ) ),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( static::class, 'execute' ),
			'permission_callback' => array( static::class, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function plugin() {
		return class_exists( '\Elementor\Plugin' ) && is_object( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
	}

	protected static function kit_id() {
		$plugin = self::plugin();
		return $plugin && isset( $plugin->kits_manager ) ? (int) $plugin->kits_manager->get_active_id() : 0;
	}

	/**
	 * Cómo quedaría ese dato al guardarlo esta persona, sin guardarlo: a quien no tiene `unfiltered_html` WordPress y el
	 * constructor se lo limpian, también cuando se escribe directo la meta. Se pregunta antes de escribir, por TODO lo que se
	 * va a escribir: lo que ya estaba y puso otra persona se dañaría igual.
	 */
	protected static function washed( $value, $key, $type ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}
		$value = map_deep( $value, function ( $v ) { return is_string( $v ) ? wp_kses_post( $v ) : $v; } );
		return function_exists( 'sanitize_meta' ) ? sanitize_meta( $key, $value, 'post', $type ) : $value;
	}

	protected static function no_builder() {
		return self::error( 'no_builder', 'El constructor de páginas no está activo en este sitio.', 503 );
	}

	/* ------------------------------------------------------------------ */
	/* Quién lo usa.                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Las páginas, entradas y plantillas cuyo diseño guardado lleva alguno de esos textos (como están en su JSON), sin
	 * revisiones ni papelera. El diseño general (el kit) no es una página: lo que usa él se dice aparte.
	 *
	 * @param string[]        $needles
	 * @param string|string[] $meta
	 * @return array{count:int,names:string[]}
	 */
	protected static function uses( array $needles, $meta = '_elementor_data' ) {
		$metas   = (array) $meta;
		$db      = $GLOBALS['wpdb'] ?? null;
		$needles = array_values( array_filter( array_unique( array_map( 'strval', $needles ) ), 'strlen' ) );
		if ( ! $needles || ! is_object( $db ) || ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'esc_like' ) ) {
			return array( 'count' => 0, 'names' => array() );
		}
		$likes = array_map( function ( $n ) use ( $db ) { return '%' . $db->esc_like( $n ) . '%'; }, $needles );
		$rows  = (array) $db->get_results( $db->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$db->postmeta} m INNER JOIN {$db->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ( " . implode( ', ', array_fill( 0, count( $metas ), '%s' ) ) . " ) AND p.ID <> %d AND p.post_type <> 'revision' AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( " . implode( ' OR ', array_fill( 0, count( $likes ), 'm.meta_value LIKE %s' ) ) . ' ) ORDER BY p.post_modified DESC LIMIT 2000', array_merge( $metas, array( self::kit_id() ), $likes ) ) ); // phpcs:ignore WordPress.DB
		return array( 'count' => count( $rows ), 'names' => array_map( function ( $row ) { return '' !== trim( (string) $row->post_title ) ? self::clip( $row->post_title, 50 ) : 'sin título'; }, array_slice( $rows, 0, 3 ) ) );
	}

	/** «lo usan cinco páginas («Inicio», «Contacto», «Blog»…)» o «no lo usa ninguna página». */
	protected static function uses_words( array $uses, $it = 'lo' ) {
		if ( ! $uses['count'] ) {
			return 'no ' . $it . ' usa ninguna página';
		}
		$names = array_map( function ( $n ) { return '«' . $n . '»'; }, $uses['names'] );
		return $it . ( 1 === $uses['count'] ? ' usa ' : ' usan ' ) . self::count_words( $uses['count'], 'página o plantilla', 'páginas o plantillas' ) . ' (' . ( $uses['count'] > count( $names ) ? implode( ', ', $names ) . '…' : self::join( $names ) ) . ')';
	}

	/* ------------------------------------------------------------------ */
	/* Código.                                                              */
	/* ------------------------------------------------------------------ */

	/** Los otros sitios de los que ese código trae algo o a los que manda algo. @return string[] */
	protected static function hosts( $code ) {
		$own = function_exists( 'home_url' ) ? strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : '';
		$out = array();
		$raw = str_replace( '\\/', '/', html_entity_decode( (string) $code, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( preg_match_all( '#(?:https?:|wss?:)?//([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,24})(?![a-z0-9.-]*@)#i', $raw, $m ) ) {
			foreach ( $m[1] as $host ) {
				$host = strtolower( $host );
				if ( $host !== $own && ! in_array( $host, array( 'www.w3.org', 'schema.org' ), true ) ) {
					$out[ $host ] = true;
				}
			}
		}
		return array_keys( $out );
	}

	/** Qué es ese código, en llano. */
	protected static function code_kind( $code ) {
		$has = array();
		if ( ! preg_match( '#<script\b#i', $code ) && Digitalisimo_AI_Content_Parts::runs( (string) preg_replace( '#<(style|link|meta|iframe)\b[^>]*>#i', '', $code ) ) ) {
			$has[] = 'un programa (JavaScript) dentro de una etiqueta'; // Un onerror, un onclick, un enlace javascript:.
		}
		if ( preg_match( '#<script\b#i', $code ) ) {
			$has[] = preg_match( '#<script\b[^>]*application/ld\+json#i', $code ) && ! preg_match( '#<script\b(?![^>]*application/ld\+json)#i', $code ) ? 'datos para buscadores' : 'un programa (JavaScript)';
		}
		if ( preg_match( '#<style\b|<link\b[^>]*stylesheet#i', $code ) ) {
			$has[] = 'estilos (CSS)';
		}
		if ( preg_match( '#<meta\b#i', $code ) ) {
			$has[] = 'etiquetas que no se ven (meta)';
		}
		if ( preg_match( '#<iframe\b#i', $code ) ) {
			$has[] = 'un recuadro de otro sitio';
		}
		return $has ? self::join( $has ) : 'HTML o texto';
	}

	/** «Trae cosas de otro sitio: a.com y b.com.» */
	protected static function hosts_words( $code ) {
		$hosts = self::hosts( $code );
		return $hosts ? ' Se conecta con ' . ( 1 === count( $hosts ) ? 'otro sitio' : 'otros sitios' ) . ': ' . self::join( array_merge( array_slice( $hosts, 0, 6 ), count( $hosts ) > 6 ? array( ( count( $hosts ) - 6 ) . ' más' ) : array() ) ) . '.' : '';
	}

	const CODE_ACK = 'Sí, lo pedí yo y sé de dónde viene ese código.';

	/** Hasta aquí se ve entero un código en la tarjeta: uno nuevo más largo no se admite. */
	const CODE_MAX = 60000;

	/**
	 * El código entero, para «Ver detalles», con las claves tapadas. Uno que ya estaba y no cabe se ve por el principio y por
	 * el final, y la tarjeta dice cuánto falta en medio: nunca se corta sin decirlo. @return array[]
	 */
	protected static function code_rows( $label, $code, $max = 64000 ) {
		$code = Digitalisimo_AI_Content_Secrets::text( (string) $code );
		if ( '' === trim( $code ) ) {
			return array( array( $label, 'vacío' ) );
		}
		$size = function_exists( 'mb_strlen' ) ? mb_strlen( $code, 'UTF-8' ) : strlen( $code );
		if ( $size <= $max ) {
			return array( array( $label, $code ) );
		}
		$cut  = function ( $from, $n ) use ( $code ) { return function_exists( 'mb_substr' ) ? mb_substr( $code, $from, $n, 'UTF-8' ) : substr( $code, $from, $n ); };
		$half = (int) ( $max / 2 );
		return array( array( $label . ' (el principio)', $cut( 0, $half ) ), array( 'Falta en medio', number_format( $size - 2 * $half ) . ' letras que no caben aquí: están completas en su pantalla del escritorio' ), array( $label . ' (el final)', $cut( $size - $half, $half ) ) );
	}

	/** ¿No cabe entero en la tarjeta? Dicho donde se lee antes de decir que sí. */
	protected static function long_words( $code ) {
		return strlen( (string) $code ) > 64000 && 1 < count( self::code_rows( '', $code ) ) ? ' Es muy largo y aquí no cabe entero: en «Ver detalles» están el principio y el final, y cuánto falta.' : '';
	}

	/** Un número de entrada, o su título exacto entre las de ese tipo. @return object|WP_Error La entrada. */
	protected static function find_post( $wanted, $type, $what, array $statuses = array( 'publish', 'draft', 'private', 'pending', 'future' ) ) {
		$post = is_numeric( $wanted ) && (int) $wanted > 0 ? get_post( (int) $wanted ) : null;
		if ( $post && $type === $post->post_type ) {
			return in_array( $post->post_status, $statuses, true ) ? $post : self::error( 'trashed', 'Eso está en la papelera.', 409 );
		}
		$all   = get_posts( array( 'post_type' => $type, 'post_status' => $statuses, 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$names = array();
		foreach ( $all as $one ) {
			$names[ (int) $one->ID ] = (string) $one->post_title;
		}
		if ( is_numeric( $wanted ) || null === $wanted || '' === $wanted ) {
			return self::error( 'not_found', ( $wanted ? 'No encontré ' . $what . ' con ese número.' : 'Falta decir cuál (id).' ) . ( $names ? ' Hay: ' . self::join( array_map( function ( $id ) use ( $names ) { return $id . ' = «' . self::clip( $names[ $id ], 40 ) . '»'; }, array_slice( array_keys( $names ), 0, 10 ) ) ) . '.' : '' ), $wanted ? 404 : 400 );
		}
		$id = self::pick( $wanted, $names, $what );
		return is_wp_error( $id ) ? $id : get_post( (int) $id );
	}

	/** ¿Está guardada esa meta? Leyendo la lista entera: metadata_exists() se deja contestar por un filtro, y decía que sí de más. */
	protected static function has_meta( $id, $key ) {
		$all = get_metadata( 'post', (int) $id );
		return is_array( $all ) && array_key_exists( $key, $all );
	}

	/** Un arreglo con las claves en el orden que tenían: lo que se devuelve queda idéntico, no sólo igual. */
	protected static function in_order( array $set, array $order ) {
		return array_intersect_key( array_merge( array_intersect_key( array_flip( array_map( 'strval', $order ) ), $set ), $set ), $set );
	}

	/** La huella de un dato, sin que cuente el orden de sus claves. */
	protected static function hash( $value ) {
		$sort = function ( $v ) use ( &$sort ) {
			if ( ! is_array( $v ) ) {
				return is_int( $v ) || is_float( $v ) ? (string) $v : $v;
			}
			$v = array_map( $sort, $v );
			if ( $v && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				ksort( $v );
			}
			return $v;
		};
		return md5( (string) wp_json_encode( $sort( $value ) ) );
	}
}
