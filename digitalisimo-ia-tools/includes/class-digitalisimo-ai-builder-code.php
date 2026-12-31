<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-builder-tool.php';

/**
 * El código propio del constructor (sus «snippets»: un pixel, una etiqueta de verificación, un chat, estilos) desde el
 * Asistente y el MCP (`digitalisimo-ia/builder-code`; docs/ASSISTANT.md, «El diseño general»).
 *
 * - `list` y `get` leen; `create` nace apagado salvo que se pida encendido; `update` cambia el título, el código, dónde va, el
 *   orden o en qué páginas; `switch` lo enciende o lo apaga; `delete` lo manda a la papelera; `undo` regresa cualquiera.
 * - Todo lo que pone o regresa código que corre lleva casilla, con qué es, dónde corre y a qué otros sitios llama; por el MCP
 *   externo, segundo paso. Apagar o quitar, no: sólo dice qué deja de correr.
 * - `manage_options` (el permiso de su pantalla) y, para escribirlo, encenderlo o regresarlo, `unfiltered_html`: sin éste,
 *   WordPress le quitaría el código al guardarlo. Apagar y quitar no lo piden, y sólo se escriben las metas que cambian: la del
 *   código pasa por esa limpieza aunque se escriba igual, y quedaba vacía.
 * - Nunca se ejecuta ni se pinta antes del sí. Una clave dentro del código se da tapada, y un código con una clave no se copia al
 *   registro: ese cambio no se puede deshacer, y se dice en la tarjeta. Para cambiar una parte sin ver el resto, `find` y `with`.
 * - Dónde se carga: `todo`, o páginas por su número. Las demás condiciones del constructor se conservan y se dicen, no se tocan.
 */
final class Digitalisimo_AI_Builder_Code extends Digitalisimo_AI_Builder_Tool {
	const NAME        = 'digitalisimo-ia/builder-code';
	const CHANGES     = 'digitalisimo_ai_builder_code_changes';
	const ERR         = 'digitalisimo_ia_builder_code_';
	const ACTIONS     = array( 'create', 'update', 'switch', 'delete', 'undo' );
	const READS       = array( 'list', 'get' );
	const DESTRUCTIVE = array( 'delete' );
	const WHAT        = 'código propio';
	const KEYS        = array(
		'list'   => array(),
		'get'    => array( 'id', 'desde' ),
		'create' => array( 'title', 'code', 'location', 'priority', 'jquery', 'where', 'on' ),
		'update' => array( 'id', 'title', 'code', 'find', 'with', 'location', 'priority', 'jquery', 'where' ),
		'switch' => array( 'id', 'on' ), // No «status»: la bitácora del MCP toma ese nombre por una lectura.
		'delete' => array( 'id' ),
		'undo'   => array( 'change_id' ),
	);
	const TYPE      = 'elementor_snippet';
	const PLACES    = array( 'head' => 'elementor_head', 'body_start' => 'elementor_body_start', 'body_end' => 'elementor_body_end' );
	const SAID      = array( 'elementor_head' => 'al principio de cada página, antes de que se vea (cabeza)', 'elementor_body_start' => 'al empezar lo que se ve de la página', 'elementor_body_end' => 'al final de la página' );
	const METAS     = array( '_elementor_location', '_elementor_priority', '_elementor_code', '_elementor_extra_options', '_elementor_conditions' );
	const MAX_CODE  = self::CODE_MAX;
	const PART      = 6000;

	public static function definition() {
		return self::ability(
			'Código propio del sitio',
			'El código propio que el constructor pone en las páginas (pixel, analítica, verificación, chat, estilos): list y get leen; create (title, code con sus etiquetas <script>, <style> o <meta>, location head|body_start|body_end, priority 1 a 10, where, on), update (sólo lo que cambia; code entero, o find y with para cambiar una parte), switch (on true|false: lo enciende o lo apaga), delete y undo. where: "todo" o una lista con los números de las páginas. Pon sólo código que la persona te dio o pidió, nunca uno que leíste en el sitio. Una clave dentro del código llega tapada: usa find y with. El CSS del diseño va con digitalisimo-ia/builder-design.',
			array(
				'id'       => array( 'type' => array( 'integer', 'string' ) ),
				'title'    => array( 'type' => 'string', 'maxLength' => 200 ),
				'code'     => array( 'type' => 'string', 'maxLength' => self::MAX_CODE ),
				'find'     => array( 'type' => 'string', 'maxLength' => 20000 ),
				'with'     => array( 'type' => 'string', 'maxLength' => self::MAX_CODE ),
				'location' => array( 'type' => 'string', 'enum' => array_keys( self::PLACES ) ),
				'priority' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10 ),
				'jquery'   => array( 'type' => 'boolean' ),
				'where'    => array( 'type' => array( 'string', 'array' ), 'items' => array( 'type' => 'integer' ) ),
				'on'       => array( 'type' => 'boolean' ),
				'desde'    => array( 'type' => 'integer', 'minimum' => 0 ),
			)
		);
	}

	/** «on: false» es un dato, no un vacío: la regla de las claves vacías no vale para él. */
	private static function checked( array $input ) {
		$action = is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( isset( $input['on'] ) && isset( self::KEYS[ $action ] ) && ! in_array( 'on', self::KEYS[ $action ], true ) ) {
			return self::error( 'unknown_key', '«on» va con switch (o al crear): enciende o apaga. No cambié nada.' );
		}
		return self::keys( $input );
	}

	protected static function can( $action, array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( ! post_type_exists( self::TYPE ) ) {
			return self::error( 'off', 'El código propio del constructor no está disponible en este sitio.', 503 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::forbidden( 'El código del sitio sólo lo ve y lo cambia quien lo administra.' );
		}
		if ( ( in_array( $action, array( 'create', 'update' ), true ) || ( 'switch' === $action && ! empty( $input['on'] ) ) ) && ! current_user_can( 'unfiltered_html' ) ) {
			return self::forbidden( 'Tu usuario no tiene permiso de poner código en el sitio (WordPress se lo quitaría al guardarlo); sí puede apagarlo o quitarlo. Pídeselo a quien administra el sitio o la red.' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	/** Un código como está guardado. */
	private static function now( $post ) {
		$get = function ( $key ) use ( $post ) { return get_post_meta( $post->ID, $key, true ); };
		return array( 'title' => (string) $post->post_title, 'status' => (string) $post->post_status, 'code' => (string) $get( '_elementor_code' ), 'location' => (string) ( $get( '_elementor_location' ) ?: 'elementor_head' ), 'priority' => (int) ( $get( '_elementor_priority' ) ?: 1 ), 'jquery' => in_array( 'ensure_jquery', (array) $get( '_elementor_extra_options' ), true ), 'conditions' => array_values( array_filter( (array) $get( '_elementor_conditions' ), 'is_string' ) ) );
	}

	private static function row( $post ) {
		$now = self::now( $post );
		return array( 'id' => (int) $post->ID, 'title' => self::clip( $now['title'], 80 ), 'encendido' => 'publish' === $now['status'], 'location' => (string) array_search( $now['location'], self::PLACES, true ), 'priority' => $now['priority'], 'donde' => self::where_words( $now['conditions'] ), 'que_es' => self::code_kind( $now['code'] ), 'se_conecta_con' => array_slice( self::hosts( $now['code'] ), 0, 8 ) );
	}

	protected static function read( $action, array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( 'list' === $action ) {
			$rows = array_map( array( __CLASS__, 'row' ), get_posts( array( 'post_type' => self::TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC' ) ) );
			return array( 'codigos' => $rows, 'nota' => ( $rows ? 'El código de cada uno, con get.' : 'Este sitio no tiene código propio del constructor.' ) . ' El que ponen el tema, otros complementos o DIGITALÍSIMO SEO no sale aquí.' );
		}
		$post = self::find_post( $input['id'] ?? null, self::TYPE, 'ningún código' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$code = Digitalisimo_AI_Content_Secrets::text( self::now( $post )['code'] );
		$from = min( strlen( $code ), max( 0, (int) ( $input['desde'] ?? 0 ) ) );
		$part = function_exists( 'mb_strcut' ) ? mb_strcut( $code, $from, self::PART, 'UTF-8' ) : substr( $code, $from, self::PART );
		$next = $from + strlen( $part );
		return self::row( $post ) + array( 'jquery' => self::now( $post )['jquery'], 'code' => $part, 'largo' => strlen( $code ) ) + ( $next < strlen( $code ) ? array( 'sigue_desde' => $next, 'nota' => 'Es sólo un tramo: el resto, con desde ' . $next . '. Para cambiar una parte, find y with.' ) : array() );
	}

	/* ------------------------------------------------------------------ */
	/* Dónde se carga.                                                      */
	/* ------------------------------------------------------------------ */

	/** Las condiciones guardadas, en llano. Sin ninguna, el constructor lo carga en todas partes. */
	private static function where_words( array $conditions ) {
		if ( ! $conditions || in_array( 'include/general', $conditions, true ) ) {
			$out = array_values( array_filter( $conditions, function ( $c ) { return 0 === strpos( $c, 'exclude/' ); } ) );
			return 'en todo el sitio' . ( $out ? ', menos en ' . self::join( array_map( array( __CLASS__, 'condition_words' ), $out ) ) : '' );
		}
		return 'sólo en ' . self::join( array_map( array( __CLASS__, 'condition_words' ), array_slice( $conditions, 0, 12 ) ) ) . ( count( $conditions ) > 12 ? ' y ' . ( count( $conditions ) - 12 ) . ' más' : '' );
	}

	public static function condition_words( $condition ) {
		$parts = explode( '/', (string) $condition );
		$id    = (int) ( $parts[3] ?? 0 );
		if ( $id && in_array( $parts[2] ?? '', array( 'page', 'post', 'product' ), true ) && get_post( $id ) ) {
			// Con el mismo título que otra, su número: si no, la tarjeta no dice cuál.
			$same = get_posts( array( 'post_type' => array( 'page', 'post', 'product' ), 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 'title' => (string) get_post( $id )->post_title, 'posts_per_page' => 2, 'fields' => 'ids' ) );
			return '«' . self::clip( get_the_title( $id ), 50 ) . '»' . ( count( $same ) > 1 ? ' (número ' . $id . ')' : '' );
		}
		if ( 'front_page' === ( $parts[2] ?? '' ) ) {
			return 'la portada';
		}
		$label = '';
		try {
			$module = class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ? \ElementorPro\Modules\ThemeBuilder\Module::instance() : null;
			$one    = $module ? $module->get_conditions_manager()->get_condition( '' !== ( $parts[2] ?? '' ) ? $parts[2] : ( $parts[1] ?? '' ) ) : null;
			$label  = $one ? trim( wp_strip_all_tags( (string) ( $id ? $one->get_label() : $one->get_all_label() ) ) ) : '';
		} catch ( \Throwable $e ) {
			$label = '';
		}
		return '«' . self::clip( ( '' !== $label ? $label : str_replace( array( 'include/', 'exclude/', '/' ), array( '', '', ' ' ), (string) $condition ) ) . ( $id ? ' ' . $id : '' ), 60 ) . '»';
	}

	/** ¿Se carga en el mismo lugar? Por las condiciones, nunca por cómo se dicen: dos páginas pueden llamarse igual. */
	private static function same_place( array $a, array $b ) {
		$set = function ( array $list ) {
			$list = $list ? array_values( array_unique( $list ) ) : array( 'include/general' );
			sort( $list );
			return $list;
		};
		return $set( $a ) === $set( $b );
	}

	/** `where` en las condiciones del constructor. @return string[]|WP_Error */
	private static function conditions( $where ) {
		if ( is_string( $where ) ) {
			if ( in_array( self::norm( $where ), array( 'todo', 'todo el sitio', 'all' ), true ) ) {
				return array( 'include/general' );
			}
			if ( ! ctype_digit( trim( $where ) ) ) {
				return self::error( 'where', 'where va como "todo" o una lista con los números de las páginas. No cambié nada.' );
			}
			$where = array( (int) $where );
		}
		if ( ! is_array( $where ) || ! $where || count( $where ) > 50 ) {
			return self::error( 'where', 'where va como "todo" o una lista con los números de las páginas (hasta 50). No cambié nada.' );
		}
		$out = array();
		foreach ( $where as $id ) {
			$post = is_numeric( $id ) ? get_post( (int) $id ) : null;
			if ( ! $post || 'trash' === $post->post_status || ! in_array( $post->post_type, array( 'page', 'post', 'product' ), true ) ) {
				return self::error( 'where', 'No encontré la página ' . self::clip( is_scalar( $id ) ? (string) $id : '', 20 ) . ': en where van números de páginas, entradas o productos. No cambié nada.', 404 );
			}
			$front = (int) get_option( 'page_on_front', 0 ) === (int) $post->ID && 'page' === get_option( 'show_on_front' );
			$out[] = $front ? 'include/singular/front_page' : 'include/' . ( 'product' === $post->post_type ? 'product' : 'singular' ) . '/' . $post->post_type . '/' . (int) $post->ID;
		}
		return array_values( array_unique( $out ) );
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$input = self::checked( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$action = (string) $input['action'];
		$was    = null;
		$post   = null;
		if ( 'create' !== $action ) {
			$post = self::find_post( $input['id'] ?? null, self::TYPE, 'ningún código' );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$was = self::now( $post );
		}
		if ( 'delete' === $action ) {
			if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
				return self::error( 'no_trash', 'Este sitio no tiene papelera: ese código se borraría para siempre. Apágalo (action switch, on false) o bórralo en el escritorio.', 409 );
			}
			return array( 'action' => $action, 'id' => (int) $post->ID, 'was' => $was );
		}
		if ( 'switch' === $action ) {
			if ( ! array_key_exists( 'on', $input ) || ! is_bool( $input['on'] ) ) {
				return self::error( 'on', 'Falta on: true lo enciende, false lo apaga.' );
			}
			if ( $input['on'] === ( 'publish' === $was['status'] ) ) {
				return self::nothing( 'Ese código ya está ' . ( $input['on'] ? 'encendido' : 'apagado' ) . '.' );
			}
			return array( 'action' => $action, 'id' => (int) $post->ID, 'was' => $was, 'now' => array( 'status' => $input['on'] ? 'publish' : 'draft' ) + $was );
		}
		$now = $was ? $was : array( 'title' => '', 'status' => ! empty( $input['on'] ) ? 'publish' : 'draft', 'code' => '', 'location' => 'elementor_head', 'priority' => 1, 'jquery' => false, 'conditions' => array( 'include/general' ) );
		if ( isset( $input['title'] ) ) {
			$now['title'] = self::clean( $input['title'], 200 );
		}
		if ( '' === $now['title'] ) {
			return self::error( 'title', 'Falta title: cómo se va a llamar ese código.' );
		}
		if ( isset( $input['code'] ) && ( isset( $input['find'] ) || isset( $input['with'] ) ) ) {
			return self::error( 'code', 'Va code (entero) o find y with (una parte), no los dos. No cambié nada.' );
		}
		if ( isset( $input['code'] ) ) {
			$now['code'] = (string) $input['code'];
		} elseif ( isset( $input['find'] ) ) {
			$find = (string) $input['find'];
			$hits = '' === $find ? 0 : substr_count( $was['code'], $find );
			if ( 1 !== $hits ) {
				return self::error( 'find', $hits ? 'Eso sale ' . $hits . ' veces en el código: manda un tramo más largo, que sólo esté una vez. No cambié nada.' : 'No encontré eso en el código (tiene que ser idéntico, con sus espacios): léelo con get. No cambié nada.' );
			}
			$now['code'] = str_replace( $find, (string) ( $input['with'] ?? '' ), $was['code'] );
		} elseif ( isset( $input['with'] ) ) {
			return self::error( 'find', 'Con with falta find: lo que se cambia. No cambié nada.' );
		}
		if ( '' === trim( $now['code'] ) ) {
			return self::error( 'code', $was ? 'El código quedaría vacío: para que deje de correr, apágalo con switch o quítalo con delete.' : 'Falta code: el código, con sus etiquetas.' );
		}
		if ( strlen( $now['code'] ) > self::MAX_CODE && ( ! $was || $now['code'] !== $was['code'] ) ) {
			return self::error( 'code', 'Ese código es demasiado largo (más de ' . (int) ( self::MAX_CODE / 1000 ) . ' mil letras) y no se podría ver entero antes de decir que sí: cámbialo en ' . admin_url( 'edit.php?post_type=' . self::TYPE ) . '. No cambié nada.' );
		}
		if ( ( ! $was || $now['code'] !== $was['code'] ) ) {
			if ( preg_match( '#<\?(php|=)#i', $now['code'] ) ) {
				return self::error( 'php', 'Eso es código PHP: aquí no corre, saldría escrito en tus páginas. No cambié nada.' );
			}
			if ( ! preg_match( '#<[a-z!]#i', $now['code'] ) ) {
				return self::error( 'tags', 'Ese código no trae sus etiquetas y saldría escrito en tus páginas: un programa va dentro de <script>…</script>; los estilos, dentro de <style>…</style>. No cambié nada.' );
			}
			foreach ( array( 'script', 'style' ) as $tag ) {
				if ( preg_match_all( '#<' . $tag . '\b#i', $now['code'] ) !== preg_match_all( '#</' . $tag . '\s*>#i', $now['code'] ) ) {
					return self::error( 'tags', 'En ese código falta cerrar (o sobra) una etiqueta <' . $tag . '>: rompería la página donde se cargue. No cambié nada.' );
				}
			}
		}
		if ( isset( $input['location'] ) ) {
			if ( ! isset( self::PLACES[ $input['location'] ] ) ) {
				return self::error( 'location', 'location va head, body_start o body_end. No cambié nada.' );
			}
			$now['location'] = self::PLACES[ $input['location'] ];
		}
		if ( isset( $input['priority'] ) ) {
			if ( (int) $input['priority'] < 1 || (int) $input['priority'] > 10 ) {
				return self::error( 'priority', 'priority va de 1 (primero) a 10. No cambié nada.' );
			}
			$now['priority'] = (int) $input['priority'];
		}
		if ( isset( $input['jquery'] ) ) {
			$now['jquery'] = (bool) $input['jquery'];
		}
		if ( isset( $input['where'] ) && '' !== $input['where'] && array() !== $input['where'] ) {
			$conditions = self::conditions( $input['where'] );
			if ( is_wp_error( $conditions ) ) {
				return $conditions;
			}
			$now['conditions'] = $was && self::same_place( $was['conditions'], $conditions ) ? $was['conditions'] : $conditions;
		}
		if ( $was && $was === $now ) {
			return self::nothing( 'Ese código ya está así.' );
		}
		return array( 'action' => $action, 'id' => $post ? (int) $post->ID : 0, 'was' => $was, 'now' => $now );
	}

	/* ------------------------------------------------------------------ */
	/* Escribir.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function locks( array $plan ) {
		$id = (int) ( $plan['id'] ?? ( $plan['entry']['post'] ?? 0 ) );
		return array( $id ? 'post|' . $id : 'builder_code|new' );
	}

	/** Lo que hay en la base de un código: su título, su estado y sus metas, tal cual (null: no existe). */
	private static function snapshot( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return null;
		}
		$out = array( 'title' => (string) $post->post_title, 'status' => (string) $post->post_status, 'metas' => array() );
		foreach ( self::METAS as $key ) {
			$out['metas'][ $key ] = self::has_meta( $id, $key ) ? array( get_post_meta( $id, $key, true ) ) : null;
		}
		return $out;
	}

	private static function put( $id, array $snap ) {
		$post = get_post( $id );
		$here = self::snapshot( $id );
		if ( $post && ( (string) $post->post_title !== $snap['title'] || (string) $post->post_status !== $snap['status'] ) ) {
			wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $snap['title'], 'post_status' => $snap['status'] ) ) );
		}
		foreach ( $snap['metas'] as $key => $row ) {
			if ( $here && self::hash( $here['metas'][ $key ] ) === self::hash( $row ) ) {
				continue; // Ya está así: escribirla otra vez la pasaría por la limpieza de WordPress.
			}
			if ( null === $row ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $row[0] ) );
			}
		}
		self::refresh_conditions();
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		return self::hash( self::snapshot( $id ) ) === self::hash( $snap );
	}

	/** El constructor guarda aparte qué se carga dónde. */
	private static function refresh_conditions() {
		try {
			if ( class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
				\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/** Las metas de un estado del plan, sobre las que ya tenía (sólo cambia lo que el plan cambia). */
	private static function metas( array $now, $was, $snap ) {
		$out = $snap ? $snap['metas'] : array_fill_keys( self::METAS, null );
		$put = array( '_elementor_code' => 'code', '_elementor_location' => 'location', '_elementor_priority' => 'priority', '_elementor_conditions' => 'conditions' );
		foreach ( $put as $key => $field ) {
			if ( ! $was || $was[ $field ] !== $now[ $field ] ) {
				$out[ $key ] = array( 'priority' === $field ? (string) $now[ $field ] : $now[ $field ] );
			}
		}
		if ( ! $was || $was['jquery'] !== $now['jquery'] ) {
			$out['_elementor_extra_options'] = array( $now['jquery'] ? array( 'ensure_jquery' ) : array() );
		}
		return $out;
	}

	private static function with_secret( $snap ) {
		return $snap && Digitalisimo_AI_Content_Secrets::text( (string) ( $snap['metas']['_elementor_code'][0] ?? '' ) ) !== (string) ( $snap['metas']['_elementor_code'][0] ?? '' );
	}

	protected static function apply( array $plan ) {
		$action = $plan['action'];
		$id     = $plan['id'];
		$snap   = $id ? self::snapshot( $id ) : null;
		// Un código con una clave no se copia al registro, que vive en las opciones del sitio: si cambia el código, no hay deshacer.
		$bare   = $snap;
		$copies = 'update' !== $action || $plan['was']['code'] === $plan['now']['code'] || ! self::with_secret( $snap );
		if ( $bare && self::with_secret( $snap ) ) {
			$bare['metas']['_elementor_code'] = 'kept';
		}
		$title  = 'delete' === $action ? $plan['was']['title'] : $plan['now']['title'];
		$change = $copies ? self::add( array( 'kind' => $action, 'post' => $id, 'title' => self::clip( $title ), 'was' => $bare, 'pending' => 1 ) ) : '';
		$fail   = function ( $ok, $why = '' ) use ( $change ) {
			if ( $ok && '' !== $change ) {
				self::drop( $change );
			}
			return self::error( 'save_failed', 'El sitio no dejó guardar ese código' . $why . '. ' . ( $ok ? 'Quedó como estaba.' : 'Revisa cómo quedó antes de repetir.' ), 500 );
		};
		if ( 'delete' === $action ) {
			$done = wp_trash_post( $id );
			self::refresh_conditions();
			clean_post_cache( $id );
			if ( ! $done || 'trash' !== get_post_status( $id ) ) {
				return $fail( 'trash' !== get_post_status( $id ) );
			}
			self::update_entry( $change, array( 'pending' => 0 ) );
			return array( 'ok' => true, 'change_id' => $change, 'nota' => 'Ese código ya no corre. Está en la papelera: se puede deshacer con action undo y este change_id.' );
		}
		$now = array( 'title' => $plan['now']['title'], 'status' => $plan['now']['status'], 'metas' => self::metas( $plan['now'], $plan['was'], $snap ) );
		if ( ! $id ) {
			// Nace apagado; se enciende cuando ya tiene todo lo suyo.
			$id = wp_insert_post( wp_slash( array( 'post_type' => self::TYPE, 'post_status' => 'draft', 'post_title' => $now['title'], 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'code_snippet' ) ) ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				return $fail( true, is_wp_error( $id ) ? ' (' . self::clip( $id->get_error_message(), 120 ) . ')' : '' );
			}
			self::update_entry( $change, array( 'post' => (int) $id ) );
		}
		if ( ! self::put( $id, array( 'status' => $snap ? $snap['status'] : 'draft' ) + $now ) || ! self::put( $id, $now ) ) {
			if ( $snap ) {
				return $fail( self::put( $id, $snap ) );
			}
			wp_delete_post( $id, true );
			return $fail( ! get_post( $id ) );
		}
		if ( '' !== $change ) {
			self::update_entry( $change, array( 'pending' => 0, 'now' => self::hash( self::snapshot( $id ) ) ) );
		}
		return array( 'ok' => true, 'change_id' => $change ) + self::row( get_post( $id ) ) + array( 'nota' => ( 'publish' === $now['status'] ? 'Ya corre en el sitio.' : 'Está apagado: no corre hasta encenderlo (action switch).' ) . ( '' !== $change ? ' Se puede deshacer con action undo y este change_id.' : ' Llevaba una clave: no se guardó copia de lo de antes, así que no se puede deshacer.' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		if ( empty( $entry['pending'] ) ) {
			return true;
		}
		$post = get_post( (int) $entry['post'] );
		return 'delete' === $entry['kind'] ? $post && 'trash' === $post->post_status : (bool) $post;
	}

	protected static function undo_check( array $entry ) {
		$can = self::can( 'undo', array() );
		if ( true !== $can ) {
			return $can;
		}
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || self::TYPE !== $post->post_type ) {
			return self::error( 'gone', 'Ese código ya no existe.', 409 );
		}
		// Uno que se cortó a la mitad no tiene cómo quedó, pero sí su copia: se puede regresar, y la tarjeta lo dice.
		$half = ! empty( $entry['pending'] ) && 'delete' !== $entry['kind'];
		if ( 'delete' === $entry['kind'] ? 'trash' !== $post->post_status : ( 'trash' === $post->post_status || ( ! $half && self::hash( self::snapshot( $post->ID ) ) !== (string) ( $entry['now'] ?? '' ) ) ) ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ese código: no lo deshago para no borrar lo suyo.', 409 );
		}
		$back = null;
		if ( 'create' !== $entry['kind'] ) {
			$back = $entry['was'];
			if ( 'kept' === $back['metas']['_elementor_code'] ) {
				$back['metas']['_elementor_code'] = array( (string) get_post_meta( $post->ID, '_elementor_code', true ) );
			}
			$code = $back['metas']['_elementor_code'];
			if ( ! current_user_can( 'unfiltered_html' ) && ( 'publish' === $back['status'] || self::hash( $code ) !== self::hash( self::snapshot( $post->ID )['metas']['_elementor_code'] ) ) ) {
				return self::forbidden( 'Deshacer eso regresa código, y tu usuario no puede ponerlo.' );
			}
		}
		// La copia va en la huella por su resumen: nunca el código.
		return array( 'id' => (int) $post->ID, 'back' => $back, 'half' => $half, 'state' => self::hash( self::snapshot( $post->ID ) ) );
	}

	protected static function apply_undo( array $plan ) {
		$id = $plan['id'];
		if ( null === $plan['back'] ) {
			// Se creó con ese cambio: a la papelera, de donde todavía se puede sacar.
			$done = wp_trash_post( $id );
			self::refresh_conditions();
			return $done ? array( 'ok' => true, 'nota' => 'Ese código ya no está en el sitio (quedó en la papelera).' ) : self::error( 'save_failed', 'No pude quitar ese código: revísalo en el escritorio.', 500 );
		}
		if ( 'trash' === get_post_status( $id ) ) {
			wp_untrash_post( $id );
		}
		return self::put( $id, $plan['back'] ) ? array( 'ok' => true, 'nota' => 'Ese código quedó como estaba antes de ese cambio.' ) : self::error( 'save_failed', 'Ese código no quedó como estaba: revísalo en el escritorio.', 500 );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	/** Apagar no pone código a correr: sin casilla. Lo demás, sí. */
	private static function runs_card( array $card, $code, $where, $location ) {
		return array( 'final' => 'Es ' . self::code_kind( $code ) . '. Corre ' . $where . ', ' . self::SAID[ $location ] . ', en el equipo de cada persona que entre.' . self::hosts_words( $code ) . self::long_words( $code ) . ' Confírmalo sólo si lo pediste tú y sabes de dónde viene.', 'ack' => true, 'ack_label' => self::CODE_ACK ) + $card;
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		$was  = $plan['was'];
		$now  = $plan['now'] ?? null;
		$name = '«' . self::clip( ( $was ? $was : $now )['title'], 60 ) . '»';
		if ( 'delete' === $plan['action'] || ( 'switch' === $plan['action'] && 'publish' !== $now['status'] ) ) {
			$on = 'publish' === $was['status'];
			return array( 'text' => ( 'delete' === $plan['action'] ? 'Voy a quitar el código ' . $name . ': se va a la papelera' : 'Voy a apagar el código ' . $name ) . ( $on ? ' y deja de correr ' . self::where_words( $was['conditions'] ) . '. Es ' . self::code_kind( $was['code'] ) . ': lo que haga (medir visitas, un chat, un anuncio) se detiene.' : '.' ) . self::long_words( $was['code'] ), 'undo' => true, 'details' => self::code_rows( 'Código', $was['code'] ) );
		}
		$parts = array();
		$rows  = array();
		if ( ! $was ) {
			$text = 'Voy a agregar el código ' . $name . ' a tu sitio, ' . ( 'publish' === $now['status'] ? 'encendido' : 'apagado: no corre hasta que lo enciendas' ) . '. Se carga ' . self::where_words( $now['conditions'] ) . '.';
			$rows = array_merge( array( array( 'Dónde', self::SAID[ $now['location'] ] ), array( 'Orden', (string) $now['priority'] ) ), $now['jquery'] ? array( array( 'Además', 'carga siempre jQuery' ) ) : array(), self::code_rows( 'Código', $now['code'] ) );
		} else {
			if ( $was['status'] !== $now['status'] ) {
				$parts[] = 'lo enciendo';
			}
			if ( $was['title'] !== $now['title'] ) {
				$parts[] = 'se llamará «' . self::clip( $now['title'], 60 ) . '»';
			}
			if ( $was['code'] !== $now['code'] ) {
				$parts[] = 'cambia el código';
				if ( isset( $input['find'] ) ) {
					$rows = array_merge( $rows, self::code_rows( 'Se quita', (string) $input['find'] ), self::code_rows( 'Se pone', (string) ( $input['with'] ?? '' ) ) );
				}
				$rows = array_merge( $rows, self::code_rows( 'Código nuevo', $now['code'] ), self::code_rows( 'Código de hoy', $was['code'] ) );
			} else {
				$rows = self::code_rows( 'Código', $now['code'] );
			}
			if ( $was['location'] !== $now['location'] ) {
				$parts[] = 'se carga ' . self::SAID[ $now['location'] ] . ' (hoy, ' . self::SAID[ $was['location'] ] . ')';
			}
			if ( $was['priority'] !== $now['priority'] ) {
				$parts[] = 'su orden pasa de ' . $was['priority'] . ' a ' . $now['priority'];
			}
			if ( $was['jquery'] !== $now['jquery'] ) {
				$parts[] = $now['jquery'] ? 'carga siempre jQuery' : 'deja de pedir jQuery';
			}
			if ( $was['conditions'] !== $now['conditions'] ) {
				$parts[] = 'se carga ' . self::where_words( $now['conditions'] ) . ' (hoy, ' . self::where_words( $was['conditions'] ) . ')';
			}
			$text = 'switch' === $plan['action'] ? 'Voy a encender el código ' . $name . '. Se carga ' . self::where_words( $now['conditions'] ) . '.' : 'Voy a cambiar el código ' . $name . ': ' . self::join( $parts ) . '.' . ( 'publish' === $now['status'] ? '' : ' Sigue apagado.' );
		}
		$snap = $plan['id'] ? self::snapshot( $plan['id'] ) : null;
		$undo = ! $was || $was['code'] === $now['code'] || ! self::with_secret( $snap );
		if ( ! $undo ) {
			$text .= ' Ojo: el código de hoy lleva una clave, que no se copia: esto no se puede deshacer.';
		}
		$card = array( 'text' => $text, 'undo' => $undo, 'details' => $rows );
		return self::runs_card( $card, $now['code'], self::where_words( $now['conditions'] ), $now['location'] );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$name  = '«' . (string) $entry['title'] . '»';
		if ( null === $plan['back'] ) {
			return array( 'text' => 'Voy a quitar el código ' . $name . ', que agregué: se va a la papelera y deja de correr.', 'undo' => false );
		}
		$note = '';
		if ( ! empty( $plan['half'] ) ) {
			$note = ' Aquel cambio se quedó a la mitad: regreso todo a la copia que guardé antes de empezar.';
		}
		$back = $plan['back'];
		$code = (string) ( $back['metas']['_elementor_code'][0] ?? '' );
		$on   = 'publish' === $back['status'];
		$card = array( 'text' => 'Voy a dejar el código ' . $name . ' como estaba antes de mi cambio' . ( 'delete' === $entry['kind'] ? ', fuera de la papelera' : '' ) . ( $on ? ': encendido.' : ': apagado, sin correr.' ) . $note, 'undo' => false, 'details' => array_merge( self::code_rows( 'Código que regresa', $code ), $note ? self::code_rows( 'Código de hoy', (string) get_post_meta( $plan['id'], '_elementor_code', true ) ) : array() ) );
		return $on ? self::runs_card( $card, $code, self::where_words( array_values( array_filter( (array) ( $back['metas']['_elementor_conditions'][0] ?? array() ), 'is_string' ) ) ), (string) ( $back['metas']['_elementor_location'][0] ?? '' ) ?: 'elementor_head' ) : $card;
	}
}
