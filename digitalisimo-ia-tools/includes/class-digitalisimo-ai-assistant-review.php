<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las conversaciones del Asistente IA de TODAS las personas de un sitio, para que DIGITALÍSIMO las revise mientras el
 * Asistente está en pruebas (pedido del dueño del 2026-12-06: «para probar y corregir mejor»). La Ability de sólo
 * lectura `digitalisimo-ia/assistant-conversations`, sólo en el MCP del sitio:
 *
 * - `list`: título, rol de quien chateó (nunca su correo ni su nombre), mensajes, fechas, modelo y qué salió mal, con
 *   filtros por fechas, persona y banderas (`errors`, `cannot`, `rejected`, `undone`), por páginas.
 * - `read`: una conversación completa (mensajes, llamadas con su entrada, resultados recortados a RESULT_BYTES y cada
 *   tarjeta con su desenlace), por tramos (`offset`, `limit`).
 * - `stats`: totales del sitio con los mismos filtros.
 *
 * Reglas fijas, sin interruptores por sitio:
 * - Permiso: `manage_options` del sitio o, en una red, superadministrador.
 * - El chat del Asistente nunca la tiene (Digitalisimo_AI_Assistant_Tools::MCP_ONLY): ni se le ofrece ni la ejecuta.
 * - Todo lo que devuelve pasa por mask_text()/mask_deep() (D-0070): correos «j***@g***.com», teléfonos, tarjetas,
 *   cuentas y CLABE «••••1234», RFC y CURP «••••XYZ», contraseñas y claves «******» (por la palabra que las anuncia,
 *   por su forma o por el nombre del dato); nombres de clientes con su inicial «J. M.» y direcciones, ciudad, código
 *   postal, empresa, nota del cliente e IP «••••» por el nombre del dato, y en el texto la calle con número, «Col.» y
 *   «C.P.». Los nombres de productos, páginas y entradas no cambian.
 * - Cada `read` de una conversación ajena queda en la bitácora del MCP de DIGITALÍSIMO Elements (quién leyó y cuál) y
 *   dispara `digitalisimo_ai_assistant_conversation_read`.
 * - La pantalla del Asistente lo avisa al pie («Mientras el Asistente esté en pruebas…»).
 *
 * Las conversaciones se leen directo de su tipo interno (Digitalisimo_AI_Assistant_History::TYPE): sus capacidades
 * siguen sin dejar que nadie las abra por otra vía.
 */
final class Digitalisimo_AI_Assistant_Review {
	const NAME         = 'digitalisimo-ia/assistant-conversations';
	const ACTIONS      = array( 'list', 'read', 'stats' );
	/** Banderas de `list` y `with`: falló una herramienta o hubo un aviso de error, «no puedo», tarjeta rechazada, deshecho. */
	const FLAGS        = array( 'errors', 'cannot', 'rejected', 'undone' );
	const ERR          = 'digitalisimo_ia_conversations_';
	/** Conversaciones que se revisan a lo más en una llamada (las más recientes). */
	const MAX_SCAN     = 1000;
	const PER_PAGE     = 20;
	const MAX_PER_PAGE = 100;
	/** Mensajes por tramo de `read`. */
	const READ_LIMIT   = 300;
	/** Tope de cada resultado de herramienta en `read` (bytes del JSON). */
	const RESULT_BYTES = 1500;
	/** Tope de cada texto (caracteres). */
	const TEXT_CHARS   = 4000;
	const HIDDEN       = '******';
	/** El Asistente dice que no puede (lo cuenta `cannot`). */
	const CANNOT       = '/\bno\s+(?:puedo|pude|podré|podría|me\s+es\s+posible|es\s+posible|tengo\s+(?:acceso|forma|manera|permiso|la\s+herramienta|herramientas?|c[oó]mo)|cuento\s+con|est[aá]\s+a\s+mi\s+alcance)\b/iu';
	/** Nombres de datos personales: su valor se enmascara aunque no tenga la forma (un teléfono guardado como número). */
	/** Nombres de personas: van con sus iniciales («J. M.»), sin importar el valor. */
	const NAME_KEYS     = '/^(first_name|last_name|full_name|display_name|nickname|user_login|user_nicename|username|author_name|comment_author|customer_name|apellidos?)$/';
	/** Direcciones y lo que lleva a una persona: se tapan enteros («••••»), sin importar el valor. */
	const HIDE_KEYS     = '/^(address(_[12])?|street(_address)?|calle|n[uú]mero(_(exterior|interior))?|colonia|neighbou?rhood|direcci[oó]n|domicilio|city|ciudad|municipio|postcode|post_code|postal_code|zip|zip_code|cp|codigo_postal|c[oó]digo_postal|company|empresa|customer_note|note_from_customer|ip|ip_address|customer_ip_address|comment_author_ip|comment_author_url|user_agent|customer_user_agent)$/';
	const PERSONAL_KEYS = '/(phone|tel[eé]fono|(^|[_-])tel($|[_-])|celular|mobile|whatsapp|clabe|cuenta|account|iban|(^|[_-])card($|[_-])|card[_-]?number|tarjeta|(^|[_-])rfc($|[_-])|curp|e-?mail|correo)/i';

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, self::definition() );
	}

	public static function definition() {
		return array(
			'label'               => 'Conversaciones del Asistente IA (revisión de DIGITALÍSIMO)',
			'description'         => 'Sólo para DIGITALÍSIMO mientras el Asistente IA está en pruebas: las conversaciones del Asistente de TODAS las personas de este sitio, para revisar cómo respondió y corregirlo. `list`: cada conversación con su título, el rol de quien chateó (nunca su correo ni su nombre; `user_id` sirve para filtrar), número de mensajes y turnos, fechas, modelo y banderas de lo que salió mal; filtros `from`/`to` (AAAA-MM-DD, hora del sitio), `user` y `with` (errors: falló una herramienta o hubo un aviso de error; cannot: el Asistente dijo «no puedo»; rejected: una tarjeta rechazada o sin respuesta; undone: un cambio deshecho; varias a la vez se cumplen todas), por páginas (`page`, `per_page` ≤ 100). `read` con `id`: la conversación completa (lo que dijo la persona, lo que respondió el Asistente, cada llamada a herramienta con su entrada, su resultado recortado y cada tarjeta: confirmada, rechazada, sin respuesta o caducada, más las que siguen esperando), por tramos (`offset`, `limit`). `stats`: totales del sitio con los mismos filtros (conversaciones, «no puedo», herramientas que fallaron, tarjetas rechazadas, cambios deshechos). Los datos personales salen enmascarados: correos (j***@g***.com), teléfonos, tarjetas, cuentas y CLABE (••••1234), RFC y CURP, contraseñas y claves (******); no intentes reconstruirlos ni copies el contenido fuera de la revisión. Cada `read` de una conversación ajena queda en la bitácora del MCP (quién leyó y cuál). Sólo lectura; exige administrar el sitio (en una red, también un superadministrador). El Asistente del chat no tiene esta herramienta.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'action'   => array( 'type' => 'string', 'enum' => self::ACTIONS, 'description' => 'list, read o stats.' ),
					'id'       => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'La conversación (read).' ),
					'from'     => array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Desde este día (AAAA-MM-DD, hora del sitio).' ),
					'to'       => array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Hasta este día (AAAA-MM-DD).' ),
					'user'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo las de esta persona (su user_id de list).' ),
					'with'     => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => self::FLAGS ), 'description' => 'Sólo las que tuvieron todo esto (list).' ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE ),
					'offset'   => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Primer mensaje (read).' ),
					'limit'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => Digitalisimo_AI_Assistant_History::MAX_MESSAGES, 'description' => 'Mensajes del tramo (read).' ),
				),
				'required'             => array( 'action' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/** Quien administra el sitio o, en una red, un superadministrador. */
	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		return is_multisite() && function_exists( 'is_super_admin' ) && is_super_admin();
	}

	public static function execute( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		// Por si alguien la llama sin pasar por WP_Ability::execute().
		if ( true !== self::permission( $input ) ) {
			return new WP_Error( self::ERR . 'forbidden', 'Sólo quien administra el sitio puede revisar las conversaciones del Asistente.', array( 'status' => 403 ) );
		}
		$action = (string) ( $input['action'] ?? '' );
		if ( 'read' === $action ) {
			return self::read( $input );
		}
		if ( 'list' === $action || 'stats' === $action ) {
			$found = self::find( $input );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			return 'list' === $action ? self::listing( $found, $input ) : self::stats( $found, $input );
		}
		return new WP_Error( self::ERR . 'action', 'Acción desconocida: usa list, read o stats.', array( 'status' => 400 ) );
	}

	/* ---------------- list y stats ---------------- */

	/**
	 * Las conversaciones del sitio que cumplen los filtros de fechas y persona, de la más reciente a la más antigua:
	 * `posts`, `truncated` y el rango.
	 */
	private static function find( array $input ) {
		$range = self::range( $input );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$args = array( 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'orderby' => 'modified', 'order' => 'DESC', 'posts_per_page' => self::MAX_SCAN + 1, 'no_found_rows' => true, 'update_post_term_cache' => false, 'update_post_meta_cache' => false, 'suppress_filters' => true );
		$user = absint( $input['user'] ?? 0 );
		if ( $user ) {
			$args['author'] = $user;
		}
		$posts     = (array) get_posts( $args );
		$truncated = count( $posts ) > self::MAX_SCAN;
		$out       = array();
		foreach ( array_slice( $posts, 0, self::MAX_SCAN ) as $post ) {
			if ( ! $post instanceof WP_Post || Digitalisimo_AI_Assistant_History::TYPE !== $post->post_type || ( $user && (int) $post->post_author !== $user ) ) {
				continue;
			}
			$updated = self::time_of( $post->post_modified_gmt ?? '' );
			$started = self::time_of( $post->post_date_gmt ?? '' ) ?: $updated;
			// Con actividad dentro del rango: empezó antes de que acabe y siguió después de que empieza.
			if ( $updated < $range[0] || $started > $range[1] ) {
				continue;
			}
			$out[] = $post;
		}
		usort(
			$out,
			function ( $x, $y ) {
				return self::time_of( $y->post_modified_gmt ?? '' ) <=> self::time_of( $x->post_modified_gmt ?? '' ) ?: (int) $y->ID - (int) $x->ID;
			}
		);
		return array( 'posts' => $out, 'truncated' => $truncated, 'from' => $range[2], 'to' => $range[3] );
	}

	private static function listing( array $found, array $input ) {
		$with     = array_values( array_intersect( self::FLAGS, array_map( 'strval', (array) ( $input['with'] ?? array() ) ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $input['per_page'] ?? self::PER_PAGE ) ) );
		$posts    = $found['posts'];
		$items    = array();
		if ( $with ) {
			// Las banderas salen de los mensajes: se revisan todas las del rango (hasta MAX_SCAN).
			foreach ( $posts as $post ) {
				$item = self::item( $post );
				if ( ! array_diff( $with, $item['flags'] ) ) {
					$items[] = $item;
				}
			}
			$total = count( $items );
			$items = array_slice( $items, ( $page - 1 ) * $per_page, $per_page );
		} else {
			$total = count( $posts );
			foreach ( array_slice( $posts, ( $page - 1 ) * $per_page, $per_page ) as $post ) {
				$items[] = self::item( $post );
			}
		}
		return array(
			'site'          => home_url( '/' ),
			'conversations' => $items,
			'total'         => $total,
			'page'          => $page,
			'per_page'      => $per_page,
			'pages'         => (int) ceil( $total / $per_page ),
			'truncated'     => $found['truncated'],
			'note'          => self::note( $found['truncated'] ),
		);
	}

	private static function stats( array $found, array $input ) {
		$out   = array( 'site' => home_url( '/' ), 'from' => $found['from'], 'to' => $found['to'], 'conversations' => 0, 'users' => 0, 'by_role' => array(), 'messages' => 0, 'turns' => 0, 'cannot' => 0, 'tool_calls' => 0, 'tool_failures' => 0, 'denied' => 0, 'error_notices' => 0, 'cards' => array( 'shown' => 0, 'confirmed' => 0, 'rejected' => 0, 'unanswered' => 0, 'expired' => 0, 'pending' => 0 ), 'undone' => 0, 'by_model' => array(), 'with' => array_fill_keys( self::FLAGS, 0 ) );
		$users = array();
		foreach ( $found['posts'] as $post ) {
			$item = self::item( $post );
			++$out['conversations'];
			$users[ $item['user_id'] ]     = true;
			$out['by_role'][ $item['role'] ] = ( $out['by_role'][ $item['role'] ] ?? 0 ) + 1;
			foreach ( array( 'messages', 'turns', 'cannot', 'tool_calls', 'tool_failures', 'denied', 'error_notices', 'undone' ) as $key ) {
				$out[ $key ] += (int) $item[ $key ];
			}
			foreach ( $item['cards'] as $key => $n ) {
				$out['cards'][ $key ] += (int) $n;
			}
			foreach ( $item['models'] ? $item['models'] : array( 'sin anotar' ) as $model ) {
				$out['by_model'][ $model ] = ( $out['by_model'][ $model ] ?? 0 ) + 1;
			}
			foreach ( $item['flags'] as $flag ) {
				++$out['with'][ $flag ];
			}
		}
		$out['users']     = count( $users );
		$out['truncated'] = $found['truncated'];
		$out['resumen']   = sprintf(
			'%d conversaciones de %d personas%s: %d turnos; el Asistente dijo «no puedo» %d veces; %d herramientas fallaron (y %d se negaron por permiso o ajuste); %d tarjetas mostradas: %d confirmadas, %d rechazadas, %d sin respuesta, %d caducadas y %d esperando; %d cambios deshechos.',
			$out['conversations'],
			$out['users'],
			'' !== $found['from'] || '' !== $found['to'] ? ' (' . ( '' !== $found['from'] ? 'desde el ' . $found['from'] : '' ) . ( '' !== $found['from'] && '' !== $found['to'] ? ' ' : '' ) . ( '' !== $found['to'] ? 'hasta el ' . $found['to'] : '' ) . ')' : '',
			$out['turns'],
			$out['cannot'],
			$out['tool_failures'],
			$out['denied'],
			$out['cards']['shown'],
			$out['cards']['confirmed'],
			$out['cards']['rejected'],
			$out['cards']['unanswered'],
			$out['cards']['expired'],
			$out['cards']['pending'],
			$out['undone']
		);
		$out['note'] = self::note( $found['truncated'] );
		return $out;
	}

	/** Una conversación como la ve `list` (y lo que suma `stats`). */
	private static function item( WP_Post $post ) {
		$data = self::data( $post );
		$sum  = self::analyze( $data['messages'], $data['pending'] );
		$flags = array();
		if ( $sum['tool_failures'] || $sum['error_notices'] ) {
			$flags[] = 'errors';
		}
		if ( $sum['cannot'] ) {
			$flags[] = 'cannot';
		}
		if ( $sum['cards']['rejected'] || $sum['cards']['unanswered'] ) {
			$flags[] = 'rejected';
		}
		if ( $sum['undone'] ) {
			$flags[] = 'undone';
		}
		$updated = self::time_of( $post->post_modified_gmt ?? '' );
		$started = $sum['first'] ?: ( self::time_of( $post->post_date_gmt ?? '' ) ?: $updated );
		return array(
			'id'            => (int) $post->ID,
			'title'         => self::mask_text( (string) $post->post_title ),
			'user_id'       => (int) $post->post_author,
			'role'          => self::role_of( (int) $post->post_author ),
			'started'       => gmdate( 'c', $started ),
			'updated'       => gmdate( 'c', $updated ),
			'messages'      => count( $data['messages'] ),
			'turns'         => $sum['turns'],
			'models'        => $sum['models'],
			'providers'     => $sum['providers'],
			'tool_calls'    => $sum['tool_calls'],
			'tool_failures' => $sum['tool_failures'],
			'denied'        => $sum['denied'],
			'error_notices' => $sum['error_notices'],
			'cannot'        => $sum['cannot'],
			'cards'         => $sum['cards'],
			'undone'        => $sum['undone'],
			'flags'         => $flags,
		);
	}

	/**
	 * Lo que pasó en unos mensajes: turnos, modelos, «no puedo», herramientas que fallaron, tarjetas por desenlace y
	 * cambios deshechos. `outcomes` (id del mensaje => desenlace de su tarjeta) y `undo` (id => true) para `read`.
	 */
	private static function analyze( array $messages, array $pending ) {
		$sum   = array( 'first' => 0, 'turns' => 0, 'models' => array(), 'providers' => array(), 'cannot' => 0, 'tool_calls' => 0, 'tool_failures' => 0, 'denied' => 0, 'error_notices' => 0, 'cards' => array( 'shown' => 0, 'confirmed' => 0, 'rejected' => 0, 'unanswered' => 0, 'expired' => 0, 'pending' => count( $pending ) ), 'undone' => 0, 'outcomes' => array(), 'undo' => array() );
		$calls = array();
		foreach ( $messages as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$role = (string) ( $m['role'] ?? '' );
			if ( ! $sum['first'] && (int) ( $m['time'] ?? 0 ) > 0 && 'summary' !== $role ) {
				$sum['first'] = (int) $m['time'];
			}
			if ( 'user' === $role ) {
				++$sum['turns'];
			} elseif ( 'assistant' === $role ) {
				foreach ( (array) ( $m['calls'] ?? array() ) as $call ) {
					if ( is_array( $call ) && isset( $call['id'] ) ) {
						$calls[ (string) $call['id'] ] = array( 'input' => is_array( $call['input'] ?? null ) ? $call['input'] : array(), 'card' => ! empty( $m['card'] ) );
					}
				}
				$model    = (string) ( $m['model'] ?? '' );
				$provider = (string) ( $m['provider'] ?? '' );
				if ( '' !== $model && ! in_array( $model, $sum['models'], true ) ) {
					$sum['models'][] = $model;
				}
				if ( '' !== $provider && 'atajo' !== $provider && ! in_array( $provider, $sum['providers'], true ) ) {
					$sum['providers'][] = $provider;
				}
				if ( self::says_cannot( (string) ( $m['text'] ?? '' ) . "\n" . (string) ( $m['notes'] ?? '' ) ) ) {
					++$sum['cannot'];
				}
			} elseif ( 'tool' === $role ) {
				++$sum['tool_calls'];
				$status = (string) ( $m['status'] ?? '' );
				$call   = $calls[ (string) ( $m['call'] ?? '' ) ] ?? array( 'input' => array(), 'card' => false );
				if ( in_array( $status, array( 'error', 'unknown' ), true ) ) {
					++$sum['tool_failures'];
				} elseif ( in_array( $status, array( 'denied', 'blocked' ), true ) ) {
					++$sum['denied'];
				}
				$outcome = self::outcome( $m, $call );
				if ( '' !== $outcome ) {
					$sum['outcomes'][ (string) ( $m['id'] ?? '' ) ] = $outcome;
					++$sum['cards']['shown'];
					$keys = array( 'confirmada' => 'confirmed', 'rechazada' => 'rejected', 'sin_respuesta' => 'unanswered', 'caducada' => 'expired' );
					++$sum['cards'][ $keys[ $outcome ] ];
				}
				if ( 'ok' === $status && self::is_undo( (string) ( $m['ability'] ?? '' ), $call['input'] ) ) {
					$sum['undo'][ (string) ( $m['id'] ?? '' ) ] = true;
					++$sum['undone'];
				}
			} elseif ( 'notice' === $role && 'error' === ( $m['tone'] ?? '' ) ) {
				++$sum['error_notices'];
			}
		}
		$sum['cards']['shown'] += $sum['cards']['pending'];
		return $sum;
	}

	/**
	 * Desenlace de la tarjeta de un resultado ('' si no hubo tarjeta). Sólo se cancela lo que esperaba en una tarjeta
	 * (Digitalisimo_AI_Assistant::resolve() y la respuesta escrita); lo demás que llegó a tarjeta es un cambio (no una
	 * lectura, ni un borrador, ni lo que se negó o se detuvo antes de mostrarla) de un paso que se detuvo en ella.
	 */
	private static function outcome( array $m, array $call ) {
		$status = (string) ( $m['status'] ?? '' );
		if ( 'cancelled' === $status ) {
			$text = (string) ( $m['detail'] ?? '' ) . ' ' . (string) ( $m['content'] ?? '' );
			if ( false !== strpos( $text, 'caducó' ) ) {
				return 'caducada';
			}
			if ( false !== strpos( $text, 'no lo confirmó' ) ) {
				return 'sin_respuesta';
			}
			return 'rechazada';
		}
		if ( ! empty( $call['card'] ) && in_array( (string) ( $m['kind'] ?? '' ), array( 'write', 'destructive' ), true ) && ! in_array( $status, array( 'denied', 'blocked', 'skipped' ), true ) ) {
			return 'confirmada';
		}
		return '';
	}

	/** ¿Deshace un cambio? `action: undo` o una herramienta de revertir (las de SEO). */
	private static function is_undo( $ability, array $input ) {
		return 'undo' === strtolower( (string) ( $input['action'] ?? '' ) ) || (bool) preg_match( '#/revert[-_]#', (string) $ability );
	}

	public static function says_cannot( $text ) {
		return (bool) preg_match( self::CANNOT, (string) $text );
	}

	/* ---------------- read ---------------- */

	private static function read( array $input ) {
		$id   = absint( $input['id'] ?? 0 );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || Digitalisimo_AI_Assistant_History::TYPE !== $post->post_type ) {
			return new WP_Error( self::ERR . 'not_found', $id ? 'No hay una conversación del Asistente con ese id en este sitio.' : 'Falta el id de la conversación (sale en list).', array( 'status' => $id ? 404 : 400 ) );
		}
		$data   = self::data( $post );
		$sum    = self::analyze( $data['messages'], $data['pending'] );
		$offset = max( 0, (int) ( $input['offset'] ?? 0 ) );
		$limit  = max( 1, min( Digitalisimo_AI_Assistant_History::MAX_MESSAGES, (int) ( $input['limit'] ?? self::READ_LIMIT ) ) );
		$out    = array();
		foreach ( array_slice( $data['messages'], $offset, $limit, true ) as $n => $m ) {
			$view = is_array( $m ) ? self::message( $m, $sum, (int) $n ) : null;
			if ( $view ) {
				$out[] = $view;
			}
		}
		$cards = array();
		foreach ( $data['pending'] as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}
			$cards[] = array(
				'ability' => (string) ( $action['call']['ability'] ?? '' ),
				'label'   => self::mask_text( (string) ( $action['label'] ?? '' ) ),
				'kind'    => (string) ( $action['kind'] ?? '' ),
				'state'   => (string) ( $action['state'] ?? 'waiting' ),
				'created' => gmdate( 'c', (int) ( $action['created'] ?? 0 ) ),
				'text'    => self::clip( self::mask_text( (string) ( $action['card']['text'] ?? '' ) ) ),
				'input'   => self::mask_deep( is_array( $action['call']['input'] ?? null ) ? $action['call']['input'] : array() ),
			);
		}
		self::audit( (int) $post->ID, (int) $post->post_author );
		return array(
			'conversation'   => self::item( $post ),
			'messages'       => $out,
			'pending_cards'  => $cards,
			'offset'         => $offset,
			'limit'          => $limit,
			'total_messages' => count( $data['messages'] ),
			'note'           => 'Datos personales enmascarados. Los resultados de herramientas van recortados a ' . self::RESULT_BYTES . ' bytes.',
		);
	}

	/** Un mensaje guardado, para la revisión: enmascarado y recortado; nunca los bloques thinking. */
	private static function message( array $m, array $sum, $n ) {
		$role = (string) ( $m['role'] ?? '' );
		$base = array( 'n' => $n, 'time' => gmdate( 'c', (int) ( $m['time'] ?? 0 ) ) );
		if ( 'user' === $role ) {
			$view = $base + array( 'role' => 'persona', 'text' => self::clip( self::mask_text( (string) ( $m['text'] ?? '' ) ) ) );
			if ( ! empty( $m['files'] ) && is_array( $m['files'] ) ) {
				$view['files'] = array();
				foreach ( $m['files'] as $f ) {
					if ( is_array( $f ) ) {
						$view['files'][] = array( 'name' => self::mask_text( (string) ( $f['name'] ?? '' ) ), 'kind' => (string) ( $f['kind'] ?? '' ), 'bytes' => (int) ( $f['bytes'] ?? 0 ) );
					}
				}
			}
			return $view;
		}
		if ( 'assistant' === $role ) {
			$calls = array();
			foreach ( (array) ( $m['calls'] ?? array() ) as $call ) {
				if ( is_array( $call ) ) {
					$calls[] = array( 'id' => (string) ( $call['id'] ?? '' ), 'ability' => (string) ( $call['ability'] ?? '' ), 'input' => self::clip_deep( self::mask_deep( is_array( $call['input'] ?? null ) ? $call['input'] : array() ) ) );
				}
			}
			$text = (string) ( $m['text'] ?? '' );
			return $base + array( 'role' => 'asistente', 'text' => self::clip( self::mask_text( $text ) ), 'notes' => self::clip( self::mask_text( (string) ( $m['notes'] ?? '' ) ) ), 'model' => (string) ( $m['model'] ?? '' ), 'provider' => (string) ( $m['provider'] ?? '' ), 'calls' => $calls, 'card' => ! empty( $m['card'] ), 'cannot' => self::says_cannot( $text . "\n" . (string) ( $m['notes'] ?? '' ) ) );
		}
		if ( 'tool' === $role ) {
			$id = (string) ( $m['id'] ?? '' );
			return $base + array(
				'role'    => 'herramienta',
				'call'    => (string) ( $m['call'] ?? '' ),
				'ability' => (string) ( $m['ability'] ?? '' ),
				'label'   => self::mask_text( (string) ( $m['label'] ?? '' ) ),
				'kind'    => (string) ( $m['kind'] ?? '' ),
				'status'  => (string) ( $m['status'] ?? '' ),
				'card'    => $sum['outcomes'][ $id ] ?? '',
				'undo'    => ! empty( $sum['undo'][ $id ] ),
				'summary' => self::clip( self::mask_text( (string) ( $m['summary'] ?? '' ) ) ),
				'detail'  => self::clip( self::mask_text( (string) ( $m['detail'] ?? '' ) ) ),
				'result'  => self::result( (string) ( $m['content'] ?? '' ) ),
			);
		}
		if ( 'notice' === $role ) {
			return $base + array( 'role' => 'aviso', 'tone' => (string) ( $m['tone'] ?? 'info' ), 'text' => self::clip( self::mask_text( (string) ( $m['text'] ?? '' ) ) ) );
		}
		if ( 'summary' === $role ) {
			return $base + array( 'role' => 'resumen', 'text' => self::clip( self::mask_text( (string) ( $m['text'] ?? '' ) ) ) );
		}
		return null;
	}

	/** El resultado de una herramienta como lo vio el modelo, enmascarado y recortado a RESULT_BYTES (JSON en texto). */
	private static function result( $content ) {
		$decoded = json_decode( $content, true );
		$masked  = is_array( $decoded ) ? (string) wp_json_encode( self::mask_deep( $decoded ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : self::mask_text( $content );
		return Digitalisimo_AI_Assistant_History::compact( $masked, self::RESULT_BYTES );
	}

	/** Anota en la bitácora del MCP la lectura de una conversación ajena: quién (la bitácora lo pone) y cuál. */
	private static function audit( $id, $author ) {
		$reader = (int) get_current_user_id();
		if ( $author === $reader ) {
			return;
		}
		$log = '\\Digitalisimo\\Elements\\Mcp\\Write_Log';
		if ( class_exists( $log ) && method_exists( $log, 'record' ) ) {
			call_user_func( array( $log, 'record' ), self::NAME, array( 'action' => 'read', 'id' => $id ), 'ok' );
		}
		do_action( 'digitalisimo_ai_assistant_conversation_read', $id, $reader, $author );
	}

	/* ---------------- Enmascarado (D-0070) ---------------- */

	/**
	 * Un texto sin datos personales ni secretos: claves de API y contraseñas («******» o «[clave oculta]»), correos
	 * («j***@g***.com»), CURP y RFC («••••XYZ») y series de 8 dígitos o más (teléfonos, tarjetas, cuentas, CLABE:
	 * «••••1234»). Fechas, horas, precios, versiones e IDs cortos quedan igual.
	 */
	public static function mask_text( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		$text = Digitalisimo_AI_Assistant_Tools::scrub( $text );
		$h    = self::HIDDEN;
		$sub  = function ( $pattern, $callback, $text ) {
			$out = is_callable( $callback ) ? preg_replace_callback( $pattern, $callback, $text ) : preg_replace( $pattern, $callback, $text );
			return null === $out ? $text : $out;
		};
		// Lo que tiene forma de credencial: JWT, «Bearer …», tokens de GitHub, AWS y Mercado Pago, cadenas largas de
		// letras y números, contraseñas de aplicación de WordPress (seis grupos de cuatro, con números).
		$text = $sub( '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/', $h, $text );
		$text = $sub( '/\bBearer\s+[A-Za-z0-9._~+\/=-]{8,}/i', $h, $text );
		$text = $sub( '/\b(?:gh[pousr]_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16}|(?:APP_USR|TEST)-[A-Za-z0-9-]{16,}|(?:sk|pk|rk)_(?:live|test)_[A-Za-z0-9]{12,})\b/', $h, $text );
		$text = $sub( '/(?<![A-Za-z0-9])(?=[A-Za-z0-9]*\d)(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{32,}(?![A-Za-z0-9])/', $h, $text );
		$text = $sub(
			'/(?<![\p{L}\p{N}])[A-Za-z0-9]{4}(?: [A-Za-z0-9]{4}){5}(?![\p{L}\p{N}])/u',
			function ( $m ) use ( $h ) {
				return preg_match_all( '/\d/', $m[0] ) >= 2 ? $h : $m[0];
			},
			$text
		);
		// La palabra que anuncia un secreto y su valor: «contraseña: X», «password=X», «token X»… («palabra clave» no).
		$label = '(?<![\p{L}\[])(?<!palabra\s)(?<!palabras\s)(contrase(?:ñ|n)as?|passwords?|passwd|pass|claves?|nip|pin|tokens?|secret(?:o|os)?|api[ _-]?keys?|llaves?)';
		$text  = $sub( '/' . $label . '(\s*[:=]\s*|\s+)(["“«\']?)([^\s"”»\',;]+)/iu', function ( $m ) use ( $h ) {
			// Con «:» o «=» todo valor; con un espacio sólo lo que parece clave: 6 caracteres o más con letras y números, o
			// con un símbolo («tokens 1500» o «clave del sitio» no).
			$loose = '' === trim( $m[2] ) && ! ( mb_strlen( $m[4], 'UTF-8' ) >= 6 && ( ( preg_match( '/\d/', $m[4] ) && preg_match( '/\p{L}/u', $m[4] ) ) || preg_match( '/[^\p{L}\p{N}]/u', $m[4] ) ) );
			return $loose ? $m[0] : $m[1] . $m[2] . $m[3] . $h;
		}, $text );
		$text = $sub( '/' . $label . '(\s+(?:es|era|nueva\s+es|será)\s+)(["“«\']?)([^\s"”»\',;]+)/iu', function ( $m ) use ( $h ) {
			return preg_match( '/[\d\W_]/u', $m[4] ) ? $m[1] . $m[2] . $m[3] . $h : $m[0];
		}, $text );
		// Correos.
		$text = $sub( '/[A-Z0-9._%+\-]+@(?:[A-Z0-9\-]+\.)+[A-Z]{2,}/i', function ( $m ) { return self::mask_email( $m[0] ); }, $text );
		// Direcciones: calle con número (con su tipo, «Av. Juárez 123», o con «#», «No.», «Núm.»: «Hidalgo #45»), con su
		// interior; colonia o fraccionamiento; código postal. La ciudad suelta no se reconoce.
		$mask  = Digitalisimo_AI_Assistant_Tools::MASK;
		$name  = '[\p{Lu}\p{N}][\p{L}\p{N}.\']*(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*[\p{Lu}\p{N}][\p{L}\p{N}.\']*){0,5}';
		$inner = '(?:,?\s*(?:Int\.?|Interior|Depto\.?|Dpto\.?|Local)\s*[A-Za-z0-9-]+)?';
		$text  = $sub( '/(?<![\p{L}\p{N}])(?i:calle|avenida|av\.?|boulevard|bulevar|blvd\.?|calzada|calz\.?|privada|priv\.?|prolongación|prol\.?|paseo|circuito|cto\.|andador|cerrada|cda\.|callejón|carretera|carr\.|camino)\s+' . $name . '(?:\s*(?:#|No\.?|Núm\.?|Número)\s*|\s+)\d+[A-Za-z]?' . $inner . '(?![\p{L}\p{N}])/u', $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])(?!(?:Pedido|Orden|Factura|Ticket|Folio|Producto|Entrada|Página|Post|Comentario|Usuario|Cliente|Cupón|Paso|Opción|Tarea|Versión|Plan|Paquete|Item|Ítem|Artículo|Lote|Mensaje|Caso|Número|Talla|Modelo)\b)\p{Lu}[\p{L}\']+(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*\p{Lu}[\p{L}\']+){0,4}\s*(?:#|No\.|Núm\.)\s*\d+[A-Za-z]?' . $inner . '(?![\p{L}\p{N}])/u', $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])((?i:col\.|colonia|fracc\.|fraccionamiento|barrio))\s+[\p{Lu}\p{N}][\p{L}\p{N}.\']*(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*[\p{Lu}\p{N}][\p{L}\p{N}.\']*)*/u', '$1 ' . $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])((?i:c\.\s?p\.?|cp|c[oó]digo\s+postal))(\s*:?\s*)\d{5}(?!\d)/u', '$1$2' . $mask, $text );
		// CURP y RFC (persona física o moral).
		$text = $sub( '/(?<![\p{L}\p{N}])[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d(?![\p{L}\p{N}])/iu', function ( $m ) { return Digitalisimo_AI_Assistant_Tools::MASK . substr( $m[0], -3 ); }, $text );
		$text = $sub( '/(?<![\p{L}\p{N}])[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}(?![\p{L}\p{N}])/iu', function ( $m ) { return Digitalisimo_AI_Assistant_Tools::MASK . substr( $m[0], -3 ); }, $text );
		// Series de 8 dígitos o más, con espacios, guiones, puntos, diagonales o paréntesis: teléfonos, tarjetas, cuentas
		// y CLABE. Una fecha (2026-12-06, 06/12/2026) no; una fecha con hora pegada (T10:00) tampoco llega a coincidir.
		$text = $sub(
			'/(?<![\p{L}\p{N}•])\+?\d(?:[ .\-\/()]{0,2}\d){7,}(?![\p{L}\p{N}:])/u',
			function ( $m ) {
				$digits = preg_replace( '/\D/', '', $m[0] );
				if ( strlen( $digits ) < 8 || preg_match( '#^\d{4}[-/.]\d{1,2}[-/.]\d{1,2}$|^\d{1,2}[-/.]\d{1,2}[-/.]\d{4}$#', $m[0] ) ) {
					return $m[0];
				}
				return Digitalisimo_AI_Assistant_Tools::MASK . substr( $digits, -4 );
			},
			$text
		);
		return $text;
	}

	/** «juan.perez@gmail.com» → «j***@g***.com» (con «.com.mx» y parecidos completos). */
	public static function mask_email( $email ) {
		$parts  = explode( '@', (string) $email, 2 );
		$labels = explode( '.', strtolower( $parts[1] ?? '' ) );
		$tld    = array_pop( $labels );
		if ( count( $labels ) >= 2 && in_array( end( $labels ), array( 'com', 'org', 'net', 'gob', 'edu', 'co', 'ac', 'mil' ), true ) ) {
			$tld = array_pop( $labels ) . '.' . $tld;
		}
		$domain = (string) ( $labels[0] ?? '' );
		return substr( $parts[0], 0, 1 ) . '***@' . substr( $domain, 0, 1 ) . '***.' . $tld;
	}

	/**
	 * Un dato con su estructura, enmascarado (D-0070):
	 * - claves secretas (Digitalisimo_AI_Assistant_Tools::card_secret()): «******»;
	 * - nombres de personas (NAME_KEYS, `billing_*`/`shipping_*` de nombre, y `name` dentro de un objeto de persona:
	 *   cliente, usuario, autor, facturación o envío, o uno que trae su correo o sus apellidos): sus iniciales, «J. M.»;
	 * - direcciones, ciudad, código postal, empresa, nota del cliente e IP (HIDE_KEYS, los demás `billing_*` y
	 *   `shipping_*`, y todo lo de un objeto de dirección salvo país y estado): «••••», sin importar el valor;
	 * - correos y teléfonos, cuentas, tarjetas, RFC (PERSONAL_KEYS): siempre, aunque sean números o cortos;
	 * - lo demás, con mask_text(). Los nombres de productos, páginas y entradas no cambian.
	 */
	public static function mask_deep( $value, $key = '', $depth = 0, $context = '' ) {
		$key  = is_int( $key ) ? '' : (string) $key;
		$rule = self::key_rule( $key, (string) $context );
		if ( null === $value || '' === $value || is_bool( $value ) || array() === $value ) {
			return $value;
		}
		if ( 'secret' === $rule ) {
			return self::HIDDEN;
		}
		if ( is_array( $value ) ) {
			if ( $depth > 30 ) {
				return array();
			}
			// El objeto da contexto a lo que lleva dentro (sólo un nivel: los artículos de un pedido no son de una persona).
			$inner = self::is_address_object( $key ) ? 'address' : ( self::is_person_object( $key, $value ) ? 'person' : '' );
			$out   = array();
			foreach ( $value as $k => $v ) {
				// En una lista, cada elemento se juzga con el nombre de la lista («customers»: [ … ], «phones»: [ … ]).
				$out[ $k ] = is_int( $k ) ? self::mask_deep( $v, $key, $depth + 1, $context ) : self::mask_deep( $v, (string) $k, $depth + 1, $inner );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) ) {
			return $value;
		}
		switch ( $rule ) {
			case 'name':
				return self::initials( (string) $value );
			case 'hide':
				return Digitalisimo_AI_Assistant_Tools::MASK;
			case 'email':
				return false !== strpos( (string) $value, '@' ) ? self::mask_email( trim( (string) $value ) ) : Digitalisimo_AI_Assistant_Tools::MASK;
			case 'personal':
				$masked = is_string( $value ) ? self::mask_text( $value ) : (string) $value;
				return $masked !== (string) $value ? $masked : self::force( (string) $value );
		}
		return is_string( $value ) ? self::mask_text( $value ) : $value;
	}

	/** Qué se hace con el valor de un dato por su nombre: secret, name, hide, email, personal o '' (mask_text). */
	private static function key_rule( $key, $context ) {
		if ( '' === $key || is_numeric( $key ) ) {
			return '';
		}
		if ( Digitalisimo_AI_Assistant_Tools::card_secret( $key ) ) {
			return 'secret';
		}
		$lower = strtolower( $key );
		if ( preg_match( '/^(?:billing|shipping)_(.+)$/', $lower, $m ) ) {
			if ( self::is_region( $m[1] ) ) {
				return '';
			}
			$sub = self::key_rule( $m[1], 'address' );
			return in_array( $sub, array( 'name', 'email', 'personal' ), true ) ? $sub : 'hide';
		}
		if ( preg_match( self::NAME_KEYS, $lower ) || ( 'name' === $lower && in_array( $context, array( 'person', 'address' ), true ) ) ) {
			return 'name';
		}
		if ( preg_match( '/(e-?mail|correo)/', $lower ) ) {
			return 'email';
		}
		if ( preg_match( self::HIDE_KEYS, $lower ) ) {
			return 'hide';
		}
		if ( preg_match( self::PERSONAL_KEYS, $lower ) ) {
			return 'personal';
		}
		if ( 'address' === $context && ! self::is_region( $lower ) ) {
			return 'hide';
		}
		return '';
	}

	/** País y estado: no identifican a nadie y ayudan a probar (envíos, impuestos). */
	private static function is_region( $key ) {
		return (bool) preg_match( '/^(country|country_code|state|state_code|pais|país|estado)$/i', (string) $key );
	}

	/** Un objeto de dirección: facturación, envío o una dirección. */
	private static function is_address_object( $key ) {
		return (bool) preg_match( '/^(billing|shipping)(_address)?$|^(address|addresses|direcci[oó]n|direcciones|domicilio)$/i', (string) $key );
	}

	/** Un objeto de persona: por el nombre del dato o porque trae lo que sólo tiene una persona. */
	private static function is_person_object( $key, array $value ) {
		if ( preg_match( '/^(customers?|clientes?|buyers?|compradores?|recipients?|destinatarios?|contacts?|contactos?|users?|usuarios?|authors?|autor(es)?|personas?|members?|miembros?|subscribers?|suscriptores?|reviewers?)$/i', (string) $key ) ) {
			return true;
		}
		foreach ( array( 'email', 'user_email', 'first_name', 'last_name', 'billing', 'shipping', 'phone', 'username', 'user_login' ) as $marker ) {
			if ( array_key_exists( $marker, $value ) ) {
				return true;
			}
		}
		return false;
	}

	/** «Juan Martínez López» → «J. M. L.» (sin «de», «del», «la»…). */
	public static function initials( $name ) {
		$out = array();
		foreach ( preg_split( '/[\s._@-]+/u', trim( (string) $name ) ) as $word ) {
			if ( '' === $word || in_array( mb_strtolower( $word, 'UTF-8' ), array( 'de', 'del', 'la', 'las', 'los', 'y', 'e' ), true ) ) {
				continue;
			}
			$out[] = mb_strtoupper( mb_substr( $word, 0, 1, 'UTF-8' ), 'UTF-8' ) . '.';
		}
		return $out ? implode( ' ', array_slice( $out, 0, 4 ) ) : Digitalisimo_AI_Assistant_Tools::MASK;
	}

	/** Un dato personal que no tiene la forma conocida: correo, o «••••» y sus últimos cuatro caracteres. */
	private static function force( $value ) {
		$value = trim( (string) $value );
		if ( false !== strpos( $value, '@' ) ) {
			return self::mask_email( $value );
		}
		$tail = preg_replace( '/[^A-Za-z0-9]/', '', $value );
		return Digitalisimo_AI_Assistant_Tools::MASK . ( strlen( $tail ) > 4 ? substr( $tail, -4 ) : ( strlen( $tail ) >= 4 ? $tail : '' ) );
	}

	/* ---------------- Utilidades ---------------- */

	/** Los mensajes y lo pendiente guardados de una conversación (sin pasar por el permiso de su autor). */
	private static function data( WP_Post $post ) {
		$data = json_decode( (string) get_post_meta( $post->ID, Digitalisimo_AI_Assistant_History::META, true ), true );
		$data = is_array( $data ) ? $data : array();
		return array(
			'messages' => is_array( $data['messages'] ?? null ) ? array_values( $data['messages'] ) : array(),
			'pending'  => is_array( $data['pending'] ?? null ) ? array_values( $data['pending'] ) : array(),
		);
	}

	/** El rol de una persona en este sitio, en llano (nunca su correo ni su nombre). */
	private static function role_of( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return 'usuario borrado';
		}
		$roles = array_values( array_filter( array_map( 'strval', (array) ( $user->roles ?? array() ) ) ) );
		if ( ! $roles ) {
			return is_multisite() && function_exists( 'is_super_admin' ) && is_super_admin( (int) $user_id ) ? 'superadministrador de la red' : 'sin rol en este sitio';
		}
		$words = class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::ROLE_WORDS : array( 'administrator' => 'administrador' );
		return implode( ', ', array_map( function ( $role ) use ( $words ) { return $words[ $role ] ?? $role; }, $roles ) );
	}

	/** [desde, hasta, 'AAAA-MM-DD' o '', 'AAAA-MM-DD' o ''] en segundos, con la zona horaria del sitio. */
	private static function range( array $input ) {
		$out = array( 0, PHP_INT_MAX, '', '' );
		foreach ( array( 'from' => 0, 'to' => 1 ) as $key => $i ) {
			$day = trim( (string) ( $input[ $key ] ?? '' ) );
			if ( '' === $day ) {
				continue;
			}
			$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $day, wp_timezone() ) : false;
			if ( ! $date || $date->format( 'Y-m-d' ) !== $day ) {
				return new WP_Error( self::ERR . 'date', 'La fecha «' . $key . '» va como AAAA-MM-DD (por ejemplo 2026-12-06).', array( 'status' => 400 ) );
			}
			$out[ $i ]     = $i ? $date->getTimestamp() + DAY_IN_SECONDS - 1 : $date->getTimestamp();
			$out[ $i + 2 ] = $day;
		}
		if ( $out[0] > $out[1] ) {
			return new WP_Error( self::ERR . 'date', 'La fecha «from» va antes que «to».', array( 'status' => 400 ) );
		}
		return $out;
	}

	private static function time_of( $gmt ) {
		$time = '' !== (string) $gmt && '0000-00-00 00:00:00' !== (string) $gmt ? strtotime( (string) $gmt . ' UTC' ) : 0;
		return $time ? (int) $time : 0;
	}

	private static function clip( $text ) {
		return Digitalisimo_AI_Assistant_Tools::clip( (string) $text, self::TEXT_CHARS );
	}

	/** Los textos largos de una entrada, recortados. */
	private static function clip_deep( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'clip_deep' ), $value );
		}
		return is_string( $value ) ? Digitalisimo_AI_Assistant_Tools::clip( $value, 1000 ) : $value;
	}

	private static function note( $truncated ) {
		return 'Datos personales enmascarados.' . ( $truncated ? ' Sólo se revisaron las ' . self::MAX_SCAN . ' conversaciones más recientes: usa from/to o user para ver otras.' : '' );
	}
}
