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
 *   «C.P.»; en el texto libre, dos o más palabras con mayúscula inicial o en MAYÚSCULAS van con sus iniciales. Los
 *   nombres y títulos de lo que claramente no es una persona (plugins, menús, productos, entradas, términos, el nombre
 *   del sitio) se leen. Se tapa de más (títulos y encabezados en el texto libre, números largos); puede escaparse un
 *   nombre en minúsculas o de una sola palabra.
 * - Cada `read` de una conversación ajena queda en la bitácora del MCP de DIGITALÍSIMO Elements (quién leyó y cuál) y
 *   dispara `digitalisimo_ai_assistant_conversation_read`; cada `list` o `stats` que abarca conversaciones ajenas, una
 *   entrada con cuántas (sin textos) y `digitalisimo_ai_assistant_conversations_scanned`.
 * - El enmascarado falla cerrado: si una expresión regular falla, el texto sale como «••••».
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
	/** Límite de memoria (fracción de memory_limit) al revisar muchas conversaciones: arriba de esto se corta. */
	const MEMORY_SHARE = 0.7;
	/*
	 * Nombres de datos personales. Se comparan con el nombre NORMALIZADO (norm_key(): minúsculas, sin acentos, sin «_»
	 * al inicio y con «_» en lugar de espacios y signos), así que «Dirección», «Código Postal» o «_billing_address_1»
	 * también cuentan.
	 */
	/** Nombres de personas: van con sus iniciales («J. M.»), sin importar el valor. */
	const NAME_KEYS     = '/^(first_?name|last_?name|full_?name|display_name|nick_?name|user_login|user_nicename|user_?name|author_name|comment_author|customer_name|client_name|contact_name|given_name|family_name|middle_name|surname|apellidos?|nombres?|nombre_completo|users?|usuarios?|autor(es)?|authors?|reviewers?|reviewer_name|customers?|clientes?|titular(es)?|contactos?|login|buyers?|compradores?|recipients?|destinatarios?|senders?|remitentes?|responsables?|duenos?|duenas?|propietari[oa]s?|beneficiari[oa]s?|representantes?|representante_legal|apoderad[oa]s?)$/u';
	/** Direcciones y lo que lleva a una persona: se tapan enteros («••••»), sin importar el valor. */
	const HIDE_KEYS     = '/(^c_p$|^cd$|fracc|entre_calles|^no_(exterior|interior|ext|int)$|^num(_(exterior|interior|ext|int))?$|poblacion|delegacion|alcaldia|direcci|domicilio|(^|_)calle(_|$)|^numero(_(exterior|interior|ext|int))?$|colonia|neighbou?rhood|(^|_)ciudad|(^|_)city(_|$)|municipio|localidad|postal|postcode|post_code|(^|_)zip|(^|_)cp(_|$)|address|street|empresa|company|compania|razon_social|customer_note|note_from_customer|nota_del_cliente|nacimiento|birth|(^|_)dob(_|$)|(^|_)ip(_|$)|user_agent|comment_author_url|vencimiento|expir(y|ation)_date|(^|_)exp_(month|year)(_|$))/u';
	const PERSONAL_KEYS = '/(phone|telefono|(^|_)tel(_|$)|(^|_)telf|celular|(^|_)cel(_|$)|movil|mobile|whats|clabe|cuenta|account|iban|(^|_)card(_|$)|card_?number|tarjeta|(^|_)rfc(_|$)|curp|(^|_)nss(_|$)|pasaporte|passport|(^|_)vat(_|$)|tax_id)/u';
	/** Secretos por su nombre que la lista de la tarjeta no tiene (en español, abreviados o de tarjeta). */
	const SECRET_WORDS  = '/(contrasen|password|passwd|(^|_)pwd(_|$)|(^|_)(nip|pin)(_|$)|(^|_)cvv\d?(_|$)|(^|_)cvc\d?(_|$)|(^|_)csc(_|$)|codigo_de_seguridad)/u';
	/** Palabras de un nombre de dato que dicen que NO es de una persona («nombre del producto», «post_name»). */
	const NOT_PERSON    = array( 'product', 'producto', 'productos', 'page', 'pagina', 'post', 'entrada', 'site', 'sitio', 'blog', 'file', 'archivo', 'template', 'plantilla', 'category', 'categoria', 'menu', 'store', 'tienda', 'shop', 'brand', 'marca', 'negocio', 'business', 'plugin', 'tema', 'theme', 'term', 'termino', 'etiqueta', 'tag', 'widget', 'field', 'campo', 'section', 'seccion', 'image', 'imagen', 'domain', 'dominio', 'host', 'attribute', 'atributo', 'variation', 'variacion', 'option', 'opcion', 'setting', 'ajuste', 'coupon', 'cupon', 'method', 'metodo', 'zone', 'zona', 'rate', 'tax', 'impuesto', 'class', 'clase', 'role', 'rol', 'event', 'evento', 'list', 'lista', 'form', 'formulario', 'app', 'ability', 'tool', 'herramienta', 'model', 'modelo', 'provider', 'proveedor', 'gateway', 'pasarela', 'bank', 'banco', 'country', 'pais', 'state', 'estado', 'meta', 'key', 'script', 'style', 'font', 'color', 'size', 'table', 'tabla', 'db', 'cookie', 'cron', 'hook', 'action', 'filter', 'block', 'bloque', 'element', 'elemento', 'document', 'documento', 'font', 'slug', 'service', 'servicio', 'plan', 'paquete' );
	/** Palabras que dicen que un «name» es de una persona («first name», «your-name», «customer_name»). */
	const PERSON_WORDS  = array( 'first', 'last', 'full', 'your', 'tu', 'su', 'customer', 'client', 'cliente', 'contact', 'contacto', 'user', 'usuario', 'author', 'autor', 'display', 'nick', 'sender', 'recipient', 'reviewer', 'buyer', 'member', 'holder', 'titular', 'given', 'family', 'middle', 'comment', 'person', 'persona', 'owner', 'billing', 'shipping', 'card' );

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, self::definition() );
	}

	public static function definition() {
		return array(
			'label'               => 'Conversaciones del Asistente IA (revisión de DIGITALÍSIMO)',
			'description'         => 'Sólo para DIGITALÍSIMO mientras el Asistente IA está en pruebas: las conversaciones del Asistente de TODAS las personas de este sitio, para revisar cómo respondió y corregirlo. `list`: cada conversación con su título, el rol de quien chateó (nunca su correo ni su nombre; `user_id` sirve para filtrar), número de mensajes y turnos, fechas, modelo y banderas de lo que salió mal; filtros `from`/`to` (AAAA-MM-DD, hora del sitio), `user` y `with` (errors: falló una herramienta, quedó a medias o hubo un aviso de error; cannot: el Asistente dijo «no puedo»; rejected: una tarjeta rechazada o sin respuesta; undone: un cambio deshecho; varias a la vez se cumplen todas), por páginas (`page`, `per_page` ≤ 100). `read` con `id`: la conversación completa (lo que dijo la persona, lo que respondió el Asistente, cada llamada a herramienta con su entrada, su resultado recortado y cada tarjeta: confirmada, rechazada, sin respuesta o caducada, más las que siguen esperando), por tramos (`offset`, `limit`). `stats`: totales del sitio con los mismos filtros (conversaciones, «no puedo», herramientas que fallaron o quedaron a medias, tarjetas rechazadas, cambios deshechos). Los datos personales salen enmascarados: correos (j***@g***.com), teléfonos, tarjetas, cuentas y CLABE (••••1234), RFC y CURP, contraseñas y claves (******); los nombres de personas, con sus iniciales (J. P.), y las direcciones, tapadas (••••); no intentes reconstruirlos ni copies el contenido fuera de la revisión. Se tapa de más a propósito: en el texto libre, dos o más palabras seguidas con mayúscula inicial o en MAYÚSCULAS (también títulos y encabezados) y los números largos (fechas Unix, cifras de 7 dígitos); los nombres y títulos de plugins, menús, productos, entradas, páginas, plantillas, términos y del sitio sí se leen (los de adjuntos y tipos de contenido propios, no). Puede escaparse un nombre escrito en minúsculas o de una sola palabra. Cada `read` de una conversación ajena queda en la bitácora del MCP (quién leyó y cuál), y cada `list` o `stats` que abarca conversaciones ajenas también (cuántas, sin textos). Sólo lectura; exige administrar el sitio (en una red, también un superadministrador). El Asistente del chat no tiene esta herramienta.',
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
			$out = 'list' === $action ? self::listing( $found, $input ) : self::stats( $found, $input );
			self::audit_many( $action, (int) ( $out['_others'] ?? 0 ) );
			unset( $out['_others'] );
			return $out;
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
		$user      = absint( $input['user'] ?? 0 );
		$posts     = (array) get_posts( self::query_args( $input ) );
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

	/**
	 * La consulta de find(): la persona y el rango de fechas van en la consulta (date_query), antes del tope de
	 * MAX_SCAN, para que from/to sirvan de verdad para ver las conversaciones más antiguas.
	 */
	private static function query_args( array $input ) {
		$args = array( 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'orderby' => 'modified', 'order' => 'DESC', 'posts_per_page' => self::MAX_SCAN + 1, 'no_found_rows' => true, 'update_post_term_cache' => false, 'update_post_meta_cache' => false, 'suppress_filters' => true );
		$user = absint( $input['user'] ?? 0 );
		if ( $user ) {
			$args['author'] = $user;
		}
		$range = self::range( $input );
		if ( ! is_wp_error( $range ) ) {
			// Con actividad dentro del rango: siguió después de que empieza y empezó antes de que acabe.
			$dates = array();
			if ( $range[0] > 0 ) {
				$dates[] = array( 'column' => 'post_modified_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $range[0] ), 'inclusive' => true );
			}
			if ( $range[1] < PHP_INT_MAX ) {
				$dates[] = array( 'column' => 'post_date_gmt', 'before' => gmdate( 'Y-m-d H:i:s', $range[1] ), 'inclusive' => true );
			}
			if ( $dates ) {
				$args['date_query'] = array_merge( array( 'relation' => 'AND' ), $dates );
			}
		}
		return $args;
	}

	private static function listing( array $found, array $input ) {
		$with     = array_values( array_intersect( self::FLAGS, array_map( 'strval', (array) ( $input['with'] ?? array() ) ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $input['per_page'] ?? self::PER_PAGE ) ) );
		$posts    = $found['posts'];
		$items    = array();
		$reader   = (int) get_current_user_id();
		if ( $with ) {
			// Las banderas salen de los mensajes: se revisan todas las del rango (hasta MAX_SCAN), una a la vez y sin
			// guardar más que su resumen; si la memoria se acerca al tope, se corta y se avisa.
			foreach ( $posts as $post ) {
				if ( self::memory_tight() ) {
					$found['truncated'] = true;
					break;
				}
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
		$others = 0;
		foreach ( $items as $item ) {
			$others += $reader !== (int) $item['user_id'] ? 1 : 0;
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
			'_others'       => $others,
		);
	}

	private static function stats( array $found, array $input ) {
		$out   = array( 'site' => home_url( '/' ), 'from' => $found['from'], 'to' => $found['to'], 'conversations' => 0, 'users' => 0, 'by_role' => array(), 'messages' => 0, 'turns' => 0, 'cannot' => 0, 'tool_calls' => 0, 'tool_failures' => 0, 'tool_partial' => 0, 'denied' => 0, 'error_notices' => 0, 'cards' => array( 'shown' => 0, 'confirmed' => 0, 'rejected' => 0, 'unanswered' => 0, 'expired' => 0, 'pending' => 0 ), 'undone' => 0, 'by_model' => array(), 'with' => array_fill_keys( self::FLAGS, 0 ) );
		$users  = array();
		$others = 0;
		$reader = (int) get_current_user_id();
		foreach ( $found['posts'] as $post ) {
			if ( self::memory_tight() ) {
				$found['truncated'] = true;
				break;
			}
			$item = self::item( $post );
			$others += $reader !== (int) $item['user_id'] ? 1 : 0;
			++$out['conversations'];
			$users[ $item['user_id'] ]     = true;
			$out['by_role'][ $item['role'] ] = ( $out['by_role'][ $item['role'] ] ?? 0 ) + 1;
			foreach ( array( 'messages', 'turns', 'cannot', 'tool_calls', 'tool_failures', 'tool_partial', 'denied', 'error_notices', 'undone' ) as $key ) {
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
			'%d conversaciones de %d personas%s: %d turnos; el Asistente dijo «no puedo» %d veces; %d herramientas fallaron, %d quedaron a medias (y %d se negaron por permiso o ajuste); %d tarjetas mostradas: %d confirmadas, %d rechazadas, %d sin respuesta, %d caducadas y %d esperando; %d cambios deshechos.',
			$out['conversations'],
			$out['users'],
			'' !== $found['from'] || '' !== $found['to'] ? ' (' . ( '' !== $found['from'] ? 'desde el ' . $found['from'] : '' ) . ( '' !== $found['from'] && '' !== $found['to'] ? ' ' : '' ) . ( '' !== $found['to'] ? 'hasta el ' . $found['to'] : '' ) . ')' : '',
			$out['turns'],
			$out['cannot'],
			$out['tool_failures'],
			$out['tool_partial'],
			$out['denied'],
			$out['cards']['shown'],
			$out['cards']['confirmed'],
			$out['cards']['rejected'],
			$out['cards']['unanswered'],
			$out['cards']['expired'],
			$out['cards']['pending'],
			$out['undone']
		);
		$out['note']    = self::note( $found['truncated'] );
		$out['_others'] = $others;
		return $out;
	}

	/** Una conversación como la ve `list` (y lo que suma `stats`). */
	private static function item( WP_Post $post, $data = null ) {
		$data = is_array( $data ) ? $data : self::data( $post );
		$sum  = self::analyze( $data['messages'], $data['pending'] );
		$flags = array();
		if ( $sum['tool_failures'] || $sum['tool_partial'] || $sum['error_notices'] ) {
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
			'title'         => self::title_of( $post, $data['messages'] ),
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
			'tool_partial'  => $sum['tool_partial'],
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
		$sum   = array( 'first' => 0, 'turns' => 0, 'models' => array(), 'providers' => array(), 'cannot' => 0, 'tool_calls' => 0, 'tool_failures' => 0, 'tool_partial' => 0, 'denied' => 0, 'error_notices' => 0, 'cards' => array( 'shown' => 0, 'confirmed' => 0, 'rejected' => 0, 'unanswered' => 0, 'expired' => 0, 'pending' => count( $pending ) ), 'undone' => 0, 'outcomes' => array(), 'undo' => array() );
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
				} elseif ( self::is_partial( $m ) ) {
					// Unas operaciones sí y otras no: ni «ok» ni falla entera (antes se contaba como «ok»).
					++$sum['tool_partial'];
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

	/**
	 * ¿Un resultado a medias? El estado `partial` o, en las conversaciones de antes de ese estado (guardadas como «ok»),
	 * lo que la herramienta devolvió: `partial_error`, o filas con `status` ok y error a la vez.
	 */
	private static function is_partial( array $m ) {
		if ( 'partial' === ( $m['status'] ?? '' ) ) {
			return true;
		}
		if ( 'ok' !== ( $m['status'] ?? '' ) || false === strpos( (string) ( $m['content'] ?? '' ), '"results"' ) ) {
			return false;
		}
		$data = json_decode( (string) $m['content'], true );
		$data = is_array( $data ) && is_array( $data['datos'] ?? null ) ? $data['datos'] : array();
		if ( 'partial_error' === ( $data['status'] ?? '' ) ) {
			return true;
		}
		$seen = array_column( array_filter( (array) ( $data['results'] ?? array() ), 'is_array' ), 'status' );
		return in_array( 'ok', $seen, true ) && in_array( 'error', $seen, true );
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
				'text'    => self::clip( self::mask_text( Digitalisimo_AI_Assistant_Card::said( (array) ( $action['card'] ?? array() ) ) ) ),
				'input'   => self::mask_deep( is_array( $action['call']['input'] ?? null ) ? $action['call']['input'] : array() ),
			);
		}
		self::audit( (int) $post->ID, (int) $post->post_author );
		return array(
			'conversation'   => self::item( $post, $data ),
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
				'status'  => self::is_partial( $m ) ? 'partial' : (string) ( $m['status'] ?? '' ),
				'card'    => $sum['outcomes'][ $id ] ?? '',
				'undo'    => ! empty( $sum['undo'][ $id ] ),
				'summary' => self::clip( self::mask_string( (string) ( $m['summary'] ?? '' ) ) ),
				// El detalle es el mismo dato que `result` (su JSON, recortado): se enmascara igual, por el nombre de cada dato
				// (como texto libre dejaba leer el usuario de quien chateó y nombres que `result` tapa).
				'detail'  => self::clip( self::masked( (string) ( $m['detail'] ?? '' ), (string) ( $m['ability'] ?? '' ) ) ),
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
		// Con JSON (también recortado: `datos` como texto cuando el resultado pasó de DATA_MAX) se enmascara por el
		// nombre de cada dato antes de recortar.
		$decoded    = json_decode( (string) $content, true );
		$tool       = is_array( $decoded ) ? (string) ( $decoded['herramienta'] ?? '' ) : '';
		// `herramienta` es el nombre de la herramienta (digitalisimo-ia-menus); en conversaciones de antes, el de la ability.
		foreach ( array_keys( self::OWN_READABLE ) as $own ) {
			if ( Digitalisimo_AI_Assistant_Tools::tool_name( $own ) === $tool ) {
				$tool = $own;
			}
		}
		return Digitalisimo_AI_Assistant_History::compact( self::masked( (string) $content, $tool ), self::RESULT_BYTES );
	}

	/**
	 * Un dato de una herramienta (su JSON, completo o recortado, o un texto) enmascarado por el nombre de cada dato; lo
	 * que se lee de las herramientas propias (OWN_READABLE), sólo si el dato es de esa herramienta.
	 */
	private static function masked( $text, $tool ) {
		self::$tool = isset( self::OWN_READABLE[ (string) $tool ] ) ? (string) $tool : '';
		try {
			return self::mask_string( (string) $text );
		} finally {
			self::$tool = '';
		}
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

	/** Anota en la bitácora del MCP un `list` o `stats` que abarcó conversaciones ajenas: cuántas, sin textos. */
	private static function audit_many( $action, $others ) {
		if ( $others < 1 ) {
			return;
		}
		$log = '\\Digitalisimo\\Elements\\Mcp\\Write_Log';
		if ( class_exists( $log ) && method_exists( $log, 'record' ) ) {
			call_user_func( array( $log, 'record' ), self::NAME, array( 'action' => (string) $action ), sprintf( 'ok: %d ajenas', (int) $others ) );
		}
		do_action( 'digitalisimo_ai_assistant_conversations_scanned', (string) $action, (int) get_current_user_id(), (int) $others );
	}

	/* ---------------- Enmascarado (D-0070) ---------------- */

	/**
	 * Un texto sin datos personales ni secretos: claves de API y contraseñas («******» o «[clave oculta]»), CVV,
	 * vencimientos de tarjeta y fechas de nacimiento, correos («j***@g***.com», también con «%40», «&#64;» o «arroba»),
	 * IPv6, calles con número, colonias y códigos postales, CURP y RFC («••••XYZ», también con guiones o espacios),
	 * series de 7 dígitos o más (teléfonos, tarjetas, cuentas, CLABE: «••••1234») y nombres de personas («J. P.»: dos o
	 * más palabras con mayúscula inicial que no son del producto ni de WordPress; se acepta tapar de más). Fechas,
	 * horas, precios, versiones e IDs cortos quedan igual. Si una expresión regular falla, no sale nada («••••»).
	 */
	public static function mask_text( $text ) {
		return self::mask_core( $text, true );
	}

	/** mask_text() con o sin la regla de los nombres propios (sin ella: títulos de cosas, nombres de campos). */
	private static function mask_core( $text, $names ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		// UTF-8 inválido haría fallar las expresiones /u: se limpia antes (y si no se puede, no sale).
		if ( ! preg_match( '//u', $text ) ) {
			$text = function_exists( 'mb_convert_encoding' ) ? (string) mb_convert_encoding( $text, 'UTF-8', 'UTF-8' ) : (string) @iconv( 'UTF-8', 'UTF-8//IGNORE', $text );
			if ( ! preg_match( '//u', $text ) ) {
				return Digitalisimo_AI_Assistant_Tools::MASK;
			}
		}
		$text   = Digitalisimo_AI_Assistant_Tools::scrub( $text );
		$h      = self::HIDDEN;
		$mask   = Digitalisimo_AI_Assistant_Tools::MASK;
		$failed = false;
		// Falla cerrada: si una expresión falla (límite de retroceso, UTF-8), el texto entero se tapa.
		$sub = function ( $pattern, $callback, $text, $flags = 0 ) use ( &$failed ) {
			if ( $failed ) {
				return $text;
			}
			$out = is_callable( $callback ) ? preg_replace_callback( $pattern, $callback, $text, -1, $count, $flags ) : preg_replace( $pattern, $callback, $text );
			if ( null === $out ) {
				$failed = true;
				return $text;
			}
			return $out;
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
		$label = '(?<![\p{L}\[])(?<!palabra\s)(?<!palabras\s)(contrase(?:ñ|n)as?|passwords?|passwd|pwd|pass|claves?|nip|pin|tokens?|secret(?:o|os)?|api[ _-]?keys?|llaves?)';
		$text  = $sub( '/' . $label . '(\s*[:=]\s*|\s+)(["“«\']?)([^\s"”»\',;]+)/iu', function ( $m ) use ( $h ) {
			$word = mb_strtolower( $m[1], 'UTF-8' );
			// «la clave: v2026.12.05.574»: una versión o un identificador técnico tras «clave» no es un secreto.
			if ( preg_match( '/^(claves?|llaves?)$/u', $word ) && preg_match( '/^v?\d+(?:[.\-]\d+)+[A-Za-z0-9\-]*\.?$/', $m[4] ) ) {
				return $m[0];
			}
			if ( '' === trim( $m[2] ) && preg_match( '/^(contrase(?:ñ|n)as?|passwords?|passwd|pwd)$/u', $word ) ) {
				// «la contraseña gatito»: la palabra que sigue, salvo una palabra común («la contraseña del usuario»).
				$next = self::norm_key( $m[4] );
				return in_array( $next, self::PASSWORD_WORDS, true ) ? $m[0] : $m[1] . $m[2] . $m[3] . $h;
			}
			// Con «:» o «=» todo valor; con un espacio sólo lo que parece clave: 6 caracteres o más con letras y números, o
			// con un símbolo («tokens 1500» o «clave del sitio» no).
			$loose = '' === trim( $m[2] ) && ! ( mb_strlen( $m[4], 'UTF-8' ) >= 6 && ( ( preg_match( '/\d/', $m[4] ) && preg_match( '/\p{L}/u', $m[4] ) ) || preg_match( '/[^\p{L}\p{N}]/u', $m[4] ) ) );
			return $loose ? $m[0] : $m[1] . $m[2] . $m[3] . $h;
		}, $text );
		// «mi clave es X», «tu NIP es X»: con dueño, cualquier X («la clave es tener buen contenido» no).
		$text = $sub( '/(?<![\p{L}])((?:mi|tu|su|nuestra|nuestro)\s+(?:claves?|llaves?|nip|pin|tokens?)\s+(?:es|era)\s+)(["“«\']?)([^\s"”»\',;.]+)/iu', '$1$2' . $h, $text );
		// Contraseñas de varias palabras: tras «:» o «=», hasta el fin de la línea o una puntuación fuerte («clave:»
		// sólo tapa el dato que sigue).
		$strong = '(?<![\p{L}\[])(?<!palabra\s)(?<!palabras\s)(contrase(?:ñ|n)as?|passwords?|passwd|pwd|pass|nip|pin)';
		$stop   = '(?=[.;!?](?:\s|$)|[\n\r\[]|$)';
		$text   = $sub( '/' . $strong . '(\s*[:=]\s*)(?:(["“«\'])[^"”»\'\n]*["”»\']?|[^\n\r\[]*?)(\s*)' . $stop . '/iu', function ( $m ) use ( $h ) {
			return $m[1] . $m[2] . ( $m[3] ?? '' ) . $h . ( isset( $m[3] ) && '' !== $m[3] ? ( '«' === $m[3] ? '»' : ( '“' === $m[3] ? '”' : $m[3] ) ) : '' ) . ( $m[4] ?? '' );
		}, $text );
		// «La contraseña es X» (cualquier X, menos «es incorrecta», «es segura»…); «la clave es X» sólo si X parece clave.
		$text = $sub( '/(?<![\p{L}\[])(contrase(?:ñ|n)as?|passwords?|passwd|pwd|nip|pin)(\s+(?:es|era|ser[aá]|ser[ií]a|nueva\s+es)\s+)(?!(?:in)?correcta\b|(?:in)?segura\b|d[eé]bil\b|fuerte\b|obligatoria\b|requerida\b|necesaria\b|(?:in)?v[aá]lida\b|muy\b|demasiado\b|igual\b|distinta\b|diferente\b|la\s+misma\b|nueva\b|temporal\b|caducada\b|expirada\b)(["“«\']?)([^\n\r\[]*?)(\s*)' . $stop . '/iu', function ( $m ) use ( $h ) {
			return '' === trim( $m[4] ) ? $m[0] : $m[1] . $m[2] . $m[3] . $h . $m[5];
		}, $text );
		$text = $sub( '/(?<![\p{L}\[])(?<!palabra\s)(?<!palabras\s)(claves?|tokens?|secret(?:o|os)?|api[ _-]?keys?|llaves?)(\s+(?:es|era|nueva\s+es|será)\s+)(["“«\']?)([^\s"”»\',;]+)/iu', function ( $m ) use ( $h ) {
			return preg_match( '/[\d\W_]/u', $m[4] ) ? $m[1] . $m[2] . $m[3] . $h : $m[0];
		}, $text );
		// Tarjetas: CVV y vencimiento (con su palabra o un MM/AA cerca de «cvv», «venc», «exp» o «tarjeta»).
		$text = $sub( '/(?<![\p{L}])(cvv2?|cvc2?|csc|c[oó]digo\s+de\s+seguridad)(\s*[:=#]?\s*(?:(?:es|era)\s+)?)\d{3,4}(?!\d)/iu', '$1$2' . $h, $text );
		$text = $sub( '/(?<![\p{L}])((?:venc(?:e|en|imiento|ida)?|vto\.?|exp(?:ira|iraci[oó]n|iry|ires|iration|\.)?|caduca|caducidad|v[aá]lida\s+hasta)(?![\p{L}])[^\d\n]{0,12})(?<![\d\/])(?:0?[1-9]|1[0-2])\s*[\/\-]\s*(?:\d{4}|\d{2})(?![\d\/])/iu', '$1' . $mask, $text );
		$text = $sub(
			'/(?<![\d\/])(?:0?[1-9]|1[0-2])\s*\/\s*(?:\d{4}|\d{2})(?![\d\/])/u',
			function ( $m ) use ( $text, $mask ) {
				$near = substr( $text, max( 0, $m[0][1] - 40 ), 80 + strlen( $m[0][0] ) );
				return preg_match( '/cvv|cvc|csc|venc|exp|tarjeta|card/i', $near ) ? $mask : $m[0][0];
			},
			$text,
			PREG_OFFSET_CAPTURE
		);
		// Fecha de nacimiento junto a «nacimiento», «nací», «birth»…
		$text = $sub( '/((?<![\p{L}])(?:nac(?:imiento|[ií][oó]?|ida|ido|\.)|birth(?:day|date)?|cumplea(?:ñ|n)os|f\.\s*nac\.?|dob)(?![\p{L}])[^\d\n]{0,25})(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\d{4}[\/.\-]\d{1,2}[\/.\-]\d{1,2}|\d{1,2}\s+de\s+\p{L}+(?:\s+de)?\s+\d{4})/iu', '$1' . $mask, $text );
		// Correos, también escritos para esquivar: « @ », «%40», «&#64;», «&#x40;», «&amp;#64;», «(arroba)», « arroba »,
		// y «x at dominio dot com» cuando termina en un dominio conocido.
		$at   = '(?:\s*@\s*|%40|&(?:amp;)?#(?:0*64|[xX]0*40);|&commat;|\s*[\(\[]\s*(?:arroba|at)\s*[\)\]]\s*|\s+arroba\s+)';
		$text = $sub( '/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]+' . $at . '(?:[\p{L}\p{N}\-]+\.)+\p{L}{2,}/iu', function ( $m ) use ( $at ) {
			return self::mask_email( (string) preg_replace( '/' . $at . '/iu', '@', $m[0], 1 ) );
		}, $text );
		$text = $sub( '/(?<![\p{L}\p{N}._%+\-])([\p{L}\p{N}._%+\-]+)\s+(?:at|arroba)\s+([\p{L}\p{N}\-]+(?:\s+(?:dot|punto)\s+[\p{L}\p{N}\-]+)*)\s+(?:dot|punto)\s+(com|mx|net|org|edu|gob|io|co|es|us|lat|info|biz)(?![\p{L}\p{N}])/iu', function ( $m ) {
			return self::mask_email( $m[1] . '@' . preg_replace( '/\s+(?:dot|punto)\s+/iu', '.', $m[2] ) . '.' . $m[3] );
		}, $text );
		// IPv6.
		$text = $sub( '/(?<![\p{L}\p{N}:.])(?:[0-9A-Fa-f]{0,4}:){2,7}[0-9A-Fa-f]{0,4}(?![\p{L}\p{N}:])/u', function ( $m ) use ( $mask ) {
			return false !== filter_var( $m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? $mask : $m[0];
		}, $text );
		// Las direcciones web: el nombre de cada tramo (slug) lleva el título entero de una nota o el nombre de una persona
		// (página de autor). Queda el dominio y cada tramo con sus iniciales; también en un enlace sin dominio («/a/b-c/»; un
		// atajo «/herramienta-x», de un solo tramo y sin diagonal al final, no es una dirección).
		$peel = function ( $path ) {
			// La puntuación con que termina la frase no es parte de la dirección.
			$end = preg_match( '/[.,;:!?]+$/', $path, $p ) ? $p[0] : '';
			return self::mask_path( '' !== $end ? substr( $path, 0, -strlen( $end ) ) : $path ) . $end;
		};
		$text = $sub( '~(?<![\p{L}\p{N}@])(https?://[^\s/?#"\'<>«»()\[\]]+)([^\s"\'<>«»)\]]*)~iu', function ( $m ) use ( $peel ) {
			return $m[1] . $peel( $m[2] );
		}, $text );
		$text = $sub( '~(?<![\p{L}\p{N}:/.*<])/(?=[^\s"\'<>«»]{0,300}-|(?:' . implode( '|', self::PERSON_PATHS ) . ')/)[\p{L}\p{N}%._\~\-]+(?:(?:/[\p{L}\p{N}%._\~\-]+)+/?|/)(?:\?[^\s"\'<>«»)\]]*)?~iu', function ( $m ) use ( $peel ) {
			return $peel( $m[0] );
		}, $text );
		// Direcciones: calle con número (con su tipo, «Av. Juárez 123», o con «#», «No.», «Núm.»: «Hidalgo #45»), con su
		// interior; colonia o fraccionamiento; código postal. La ciudad suelta no se reconoce.
		$name  = '[\p{Lu}\p{N}][\p{L}\p{N}.\']*(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*[\p{Lu}\p{N}][\p{L}\p{N}.\']*){0,5}';
		$inner = '(?:,?\s*(?:Int\.?|Interior|Depto\.?|Dpto\.?|Local)\s*[A-Za-z0-9-]+)?';
		$text  = $sub( '/(?<![\p{L}\p{N}])(?i:calle|avenida|av\.?|boulevard|bulevar|blvd\.?|calzada|calz\.?|privada|priv\.?|prolongación|prol\.?|paseo|circuito|cto\.|andador|cerrada|cda\.|callejón|carretera|carr\.|camino)\s+' . $name . '(?:\s*(?:#|No\.?|Núm\.?|Número)\s*|\s+)\d+[A-Za-z]?' . $inner . '(?![\p{L}\p{N}])/u', $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])(?!(?:Pedido|Orden|Factura|Ticket|Folio|Producto|Entrada|Página|Post|Comentario|Usuario|Cliente|Cupón|Paso|Opción|Tarea|Versión|Plan|Paquete|Item|Ítem|Artículo|Lote|Mensaje|Caso|Número|Talla|Modelo)\b)\p{Lu}[\p{L}\']+(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*\p{Lu}[\p{L}\']+){0,4}\s*(?:#|No\.|Núm\.)\s*\d+[A-Za-z]?' . $inner . '(?![\p{L}\p{N}])/u', $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])((?i:col\.|colonia|fracc\.|fraccionamiento|barrio))\s+[\p{Lu}\p{N}][\p{L}\p{N}.\']*(?:\s+(?:(?:de|del|la|las|los|el|y)\s+)*[\p{Lu}\p{N}][\p{L}\p{N}.\']*)*/u', '$1 ' . $mask, $text );
		$text  = $sub( '/(?<![\p{L}\p{N}])((?i:c\.\s?p\.?|cp|c[oó]digo\s+postal))(\s*:?\s*)\d{5}(?!\d)/u', '$1$2' . $mask, $text );
		// CURP y RFC (persona física o moral), también con guiones o espacios; la fecha tiene que ser una fecha.
		$date = '\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])';
		$tail = function ( $m ) {
			return Digitalisimo_AI_Assistant_Tools::MASK . substr( (string) preg_replace( '/[\s\-]/u', '', $m[0] ), -3 );
		};
		$text = $sub( '/(?<![\p{L}\p{N}])[A-Z]{4}[ \-]?' . $date . '[ \-]?[HMX][ \-]?[A-Z]{5}[ \-]?[A-Z0-9][ \-]?\d(?![\p{L}\p{N}])/iu', $tail, $text );
		$text = $sub( '/(?<![\p{L}\p{N}])[A-ZÑ&]{3,4}[ \-]?' . $date . '[ \-]?[A-Z0-9]{3}(?![\p{L}\p{N}])/iu', $tail, $text );
		// Series de 7 dígitos o más, con espacios (también NBSP y varios), guiones (también largos), puntos, diagonales o
		// paréntesis, aunque vayan pegadas a letras o seguidas de «:»: teléfonos, tarjetas, cuentas y CLABE. Una fecha
		// (2026-12-06, 06/12/2026), también con su hora (2026-12-06 10:30), no.
		$text = $sub(
			'/(?<![\p{N}•])\+?\d(?:(?:[ \t\x{00A0}\x{2007}\x{202F}.\-\x{2010}-\x{2015}\/()_*]{0,6}|,)\d){6,}(?!\p{N})/u',
			function ( $m ) {
				$digits = preg_replace( '/\D/', '', $m[0] );
				if ( strlen( $digits ) < 7 || preg_match( '#^\d{4}[-/.]\d{1,2}[-/.]\d{1,2}(?:\s+\d{1,2})?$|^\d{1,2}[-/.]\d{1,2}[-/.]\d{4}(?:\s+\d{1,2})?$#', $m[0] ) ) {
					return $m[0];
				}
				// Una versión de cuatro partes o más con puntos (2026.12.05.574) tampoco, salvo que sea una IP.
				if ( preg_match( '/^\d+(?:\.\d+){3,}$/', $m[0] ) && false === filter_var( $m[0], FILTER_VALIDATE_IP ) ) {
					return $m[0];
				}
				return Digitalisimo_AI_Assistant_Tools::MASK . substr( $digits, -4 );
			},
			$text
		);
		if ( ! $names ) {
			return $failed ? $mask : $text;
		}
		// Nombres de personas: dos o más palabras con mayúscula inicial (con «de», «del», «la»… entre ellas).
		$text = $sub(
			'/(?<![\p{L}\p{N}_\-@\/.])\p{Lu}\p{Ll}+(?:[ \t\x{00A0}]+(?:(?:de|del|la|las|los|y|e|da|di|van|von|der)[ \t\x{00A0}]+)*\p{Lu}\p{Ll}+)+(?![\p{L}\p{N}_\-@\/])/u',
			function ( $m ) use ( $text ) {
				return self::name_initials( $m[0][0], $text, (int) $m[0][1] );
			},
			$text,
			PREG_OFFSET_CAPTURE
		);
		// Y en MAYÚSCULAS («PEREZ GARCIA, JUAN»), salvo siglas conocidas (IVA, RFC, SAT, OXXO…).
		$text = $sub(
			'/(?<![\p{L}\p{N}_\-@\/.])\p{Lu}{2,}(?:,?[ \t\x{00A0}]+(?:(?:DE|DEL|LA|LAS|LOS|Y)[ \t\x{00A0}]+)*\p{Lu}{2,})+(?![\p{L}\p{N}_\-@\/])/u',
			function ( $m ) use ( $text ) {
				return self::name_initials( $m[0][0], $text, (int) $m[0][1], true );
			},
			$text,
			PREG_OFFSET_CAPTURE
		);
		return $failed ? $mask : $text;
	}

	/** Palabras con mayúscula que no son de un nombre: del producto, de WordPress, de las páginas o de un formulario. */
	const NOT_NAMES = array( 'wordpress', 'woocommerce', 'woo', 'elementor', 'digitalisimo', 'elements', 'mercado', 'pago', 'pagos', 'libre', 'google', 'analytics', 'search', 'console', 'tag', 'manager', 'business', 'profile', 'maps', 'facebook', 'instagram', 'whatsapp', 'meta', 'messenger', 'tiktok', 'youtube', 'twitter', 'linkedin', 'pinterest', 'paypal', 'stripe', 'openpay', 'conekta', 'oxxo', 'spei', 'visa', 'mastercard', 'american', 'express', 'gutenberg', 'yoast', 'rank', 'math', 'jetpack', 'akismet', 'contact', 'form', 'gmail', 'outlook', 'hotmail', 'microsoft', 'apple', 'android', 'chrome', 'safari', 'firefox', 'windows', 'claude', 'anthropic', 'openai', 'chatgpt', 'gemini', 'sonnet', 'haiku', 'opus', 'hosting', 'backups', 'tools', 'asistente', 'site', 'kit', 'cloudflare', 'namecheap', 'webuzo', 'softaculous', 'cpanel', 'skydropx', 'pagina', 'paginas', 'entrada', 'entradas', 'producto', 'productos', 'pedido', 'pedidos', 'plan', 'planes', 'inicio', 'contacto', 'tienda', 'blog', 'carrito', 'checkout', 'cuenta', 'nosotros', 'servicios', 'servicio', 'ajustes', 'apariencia', 'menu', 'usuarios', 'usuario', 'plugins', 'complementos', 'medios', 'comentarios', 'escritorio', 'herramientas', 'categoria', 'categorias', 'etiqueta', 'etiquetas', 'cupon', 'cupones', 'envio', 'envios', 'precio', 'precios', 'oferta', 'ofertas', 'preguntas', 'frecuentes', 'terminos', 'condiciones', 'politica', 'privacidad', 'aviso', 'legal', 'quienes', 'somos', 'galeria', 'portafolio', 'equipo', 'testimonios', 'noticias', 'eventos', 'codigo', 'postal', 'fecha', 'correo', 'electronico', 'telefono', 'direccion', 'nombre', 'apellido', 'apellidos', 'empresa', 'ciudad', 'estado', 'pais', 'mensaje', 'asunto', 'enviar', 'guardar', 'cancelar', 'aceptar', 'borrador', 'publicado', 'pendiente', 'privado', 'black', 'friday', 'buen', 'fin', 'navidad', 'cyber', 'monday', 'hot', 'sale', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre', 'mexico', 'estados', 'unidos', 'nuevo', 'leon', 'datos', 'contrasena', 'mi', 'tu', 'su', 'pro', 'max', 'plus', 'mini', 'ultra', 'lite' );
	/** Tipos de contenido cuyo título se lee (los adjuntos y los tipos propios, no). */
	const THING_TYPES = array( 'post', 'page', 'product', 'product_variation', 'nav_menu_item', 'elementor_library', 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation' );
	/** Lo que se lee de las herramientas propias: los menús y el nombre del sitio. */
	const OWN_READABLE = array(
		'digitalisimo-ia/menus'         => array( 'nombre', 'texto', 'menu', 'lugar', 'se_ve_en', 'lleva_a' ),
		'digitalisimo-ia/site-identity' => array( 'nombre', 'nombre_del_sitio', 'titulo', 'lema' ),
		'digitalisimo-ia/site-profile'  => array( 'nombre', 'nombre_del_sitio', 'tipo', 'giro' ),
	);
	/** La herramienta propia cuyo resultado se está enmascarando (result()), o ''. */
	private static $tool = '';
	/** Siglas que no son nombres aunque vayan en mayúsculas («IVA y RFC del SAT»). */
	const ACRONYMS = array( 'iva', 'rfc', 'sat', 'cfdi', 'oxxo', 'spei', 'mxn', 'usd', 'eur', 'pdf', 'url', 'seo', 'mcp', 'ia', 'ai', 'html', 'css', 'js', 'api', 'php', 'wp', 'sku', 'cp', 'id', 'ok', 'isr', 'imss', 'ine', 'curp', 'clabe', 'faq', 'sms', 'qr', 'usb', 'gb', 'mb', 'kb', 'am', 'pm', 'eua', 'usa', 'cdmx', 'mx', 'http', 'https', 'ssl', 'dns', 'ip', 'nip', 'pin', 'cvv', 'cvc', 'json', 'xml', 'csv', 'ssh', 'ftp', 'sql', 'ux', 'ui', 'cta', 'roi', 'kpi', 'crm', 'erp', 'pyme', 'sa', 'cv', 'rh', 'tv', 'gps', 'led', 'iso', 'nom', 'utc', 'gmt', 'vip', 'nl', 'coa', 'dato', 'datos', 'nota', 'aviso', 'importante', 'urgente', 'gratis', 'nuevo', 'nueva', 'oferta', 'total', 'subtotal', 'envio', 'pagado', 'pendiente', 'cancelado', 'completado' );
	/** Palabras comunes tras «contraseña» que no son la contraseña («la contraseña del usuario», «contraseña nueva»). */
	const PASSWORD_WORDS = array( 'es', 'era', 'sera', 'seria', 'de', 'del', 'para', 'por', 'con', 'sin', 'en', 'y', 'o', 'a', 'al', 'que', 'se', 'no', 'si', 'nueva', 'nuevo', 'nuevas', 'actual', 'actuales', 'anterior', 'temporal', 'incorrecta', 'correcta', 'segura', 'seguras', 'insegura', 'debil', 'fuerte', 'olvidada', 'caducada', 'expirada', 'valida', 'invalida', 'requerida', 'obligatoria', 'necesaria', 'ha', 'fue', 'esta', 'sea', 'tiene', 'debe', 'puede', 'la', 'el', 'los', 'las', 'un', 'una', 'mi', 'tu', 'su', 'the', 'is', 'was', 'reset', 'field', 'for', 'of', 'and', 'to', 'de_aplicacion', 'aplicacion', 'generada', 'guardada', 'maestra', 'cambiada', 'este', 'tambien', 'oculta', 'ocultas', 'enviada', 'restablecida', 'manager', 'protegida', 'protected', 'strength', 'policy', 'hash', 'cifrada' );
	/** Palabras con mayúscula al inicio que no son parte del nombre que sigue («Hola Juan Pérez», «Revisa Ana López»). */
	const NAME_STARTERS = array( 'hola', 'buenos', 'buenas', 'gracias', 'por', 'para', 'mis', 'tus', 'sus', 'el', 'la', 'los', 'las', 'un', 'una', 'unos', 'unas', 'en', 'con', 'sin', 'si', 'no', 'ya', 'que', 'como', 'cuando', 'donde', 'quien', 'cual', 'revisa', 'cambia', 'agrega', 'anade', 'pon', 'quita', 'haz', 'crea', 'busca', 'muestra', 'dime', 'dile', 've', 'ahora', 'luego', 'despues', 'mejor', 'este', 'esta', 'estos', 'estas', 'ese', 'esa', 'eso', 'esto', 'lo', 'le', 'les', 'se', 'al', 'del', 'hay', 'es', 'son', 'estoy', 'quiero', 'necesito', 'puedes', 'podrias', 'me', 'te', 'nos', 'querido', 'querida', 'estimado', 'estimada', 'atentamente', 'saludos', 'listo', 'lista', 'hecho', 'voy', 'ok', 'bien', 'dear', 'hi', 'hello', 'the', 'my', 'your', 'ayuda', 'ayudame', 'envia', 'manda', 'escribe', 'escribele', 'llama', 'llamale', 'contacta', 'atiende', 'avisa', 'avisale', 'entrega', 'pregunta', 'responde', 'contesta', 'borra', 'elimina', 'edita', 'actualiza', 'publica', 'sube', 'abre', 'cierra', 'activa', 'desactiva', 'instala', 'conecta', 'usa', 'lee', 'dale', 'sr', 'sra', 'srta', 'senor', 'senora', 'don', 'dona', 'lic', 'ing', 'dr', 'dra', 'tambien', 'pero', 'entonces', 'oye', 'mira', 'tengo', 'tiene', 'soy', 'fue', 'era', 'segun', 'sobre', 'entre', 'hasta', 'desde', 'cada', 'todo', 'todos', 'otro', 'otra', 'perfecto', 'excelente', 'claro', 'vale', 'nota', 'importante', 'error', 'atencion', 'a', 'o', 'y', 'e', 'de' );

	/** Un nombre propio del texto con sus iniciales («Hola Juan Pérez» → «Hola J. P.»), o igual si no parece de persona. */
	private static function name_initials( $seq, $text, $offset, $upper = false ) {
		if ( ! preg_match_all( $upper ? '/\p{Lu}{2,}/u' : '/\p{Lu}\p{Ll}+/u', $seq, $words, PREG_OFFSET_CAPTURE ) ) {
			return $seq;
		}
		$words = $words[0];
		$plain = function ( $w ) {
			$w = mb_strtolower( $w, 'UTF-8' );
			return function_exists( 'remove_accents' ) ? remove_accents( $w ) : strtr( $w, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n' ) );
		};
		// Lo que va junto a un modelo con letras y números («Taladro Bosch 500W», «Makita X200») es un producto; junto a
		// un número solo («Juan Pérez 45 años», «#1001 Juan Pérez»), no.
		$after  = mb_strcut( $text, $offset + strlen( $seq ), 24, 'UTF-8' );
		$before = mb_strcut( $text, max( 0, $offset - 24 ), min( 24, $offset ), 'UTF-8' );
		if ( ( preg_match( '/^[ \t]+([\p{L}\p{N}]+)(?![\p{L}\p{N}])/u', (string) $after, $next ) && self::is_model( $next[1] ) ) || ( preg_match( '/(?<![\p{L}\p{N}•])([\p{L}\p{N}]+)[ \t]+$/u', (string) $before, $prev ) && self::is_model( $prev[1] ) ) ) {
			return $seq;
		}
		// Las palabras del producto o de WordPress parten la serie («Pedidos de Juan Pérez»: sólo «Juan Pérez»); de cada
		// tramo se quitan las palabras de inicio («Hola», «Revisa») y queda un nombre si tiene dos palabras o más.
		$groups = array( array() );
		foreach ( $words as $w ) {
			if ( in_array( $plain( $w[0] ), self::NOT_NAMES, true ) || ( $upper && in_array( $plain( $w[0] ), self::ACRONYMS, true ) ) ) {
				$groups[] = array();
			} elseif ( $groups[ count( $groups ) - 1 ] || ! in_array( $plain( $w[0] ), self::NAME_STARTERS, true ) ) {
				$groups[ count( $groups ) - 1 ][] = $w;
			}
		}
		foreach ( array_reverse( $groups ) as $group ) {
			$real = array_filter( $group, function ( $w ) use ( $plain ) { return ! in_array( $plain( $w[0] ), array( 'de', 'del', 'la', 'las', 'los', 'y' ), true ); } );
			if ( count( $real ) < 2 ) {
				continue;
			}
			$from = $group[0][1];
			$last = $group[ count( $group ) - 1 ];
			$to   = $last[1] + strlen( $last[0] );
			$seq  = substr( $seq, 0, $from ) . self::initials( implode( ' ', array_column( $group, 0 ) ) ) . substr( $seq, $to );
		}
		return $seq;
	}

	/**
	 * ¿Un modelo de producto (500W, X200, RTX4090)? Letras y números mezclados, pero no un ordinal (2do, 3er, 1º), una
	 * hora (10am), una unidad (5kg, 2l) ni un interior («4B»).
	 */
	private static function is_model( $token ) {
		$token = (string) $token;
		if ( ! preg_match( '/\d/', $token ) || ! preg_match( '/\p{L}/u', $token ) ) {
			return false;
		}
		if ( preg_match( '/^\d+(?:er|do|ro|to|vo|no|mo|º|ª|a|o|am|pm|hrs?|h|min|seg|s|kg|g|mg|ml|l|lt|cm|mm|m|km|pz|pzs)$/iu', $token ) ) {
			return false;
		}
		return ! preg_match( '/^\d{1,2}\p{L}$/u', $token );
	}

	/** Tramos de una dirección tras los que va el usuario de una persona: ese tramo se tapa entero. */
	const PERSON_PATHS = array( 'author', 'autor', 'autores', 'authors', 'user', 'users', 'usuario', 'usuarios', 'profile', 'perfil', 'member', 'members', 'miembro', 'miembros' );
	/** Parámetros de una dirección cuyo valor es un nombre o una búsqueda. */
	const NAME_PARAMS  = array( 's', 'q', 'search', 'buscar', 'name', 'nombre', 'pagename', 'author_name', 'author', 'autor', 'user', 'usuario', 'cliente', 'customer', 'category_name', 'tag', 'term', 'slug', 'title', 'post_title' );
	/** Extensiones de archivo que un slug conserva; otro punto es parte del nombre («maria.lopez»). */
	const FILE_EXT     = 'webp|jpe?g|png|gif|svg|avif|ico|pdf|html?|php|css|js|json|xml|txt|csv|zip|mp4|webm|mp3|docx?|xlsx?|pptx?';

	/**
	 * La ruta de una dirección (lo que va tras el dominio) sin los nombres de sus tramos: cada slug de dos palabras o
	 * más queda con sus iniciales («/2026/12/juan-perez-gana-la-final/» → «/2026/12/j-p-g-l-f/»; un archivo conserva su
	 * extensión) y el tramo que sigue a «author», «autor», «usuario»… se tapa entero. El escritorio, la REST y el código
	 * (`wp-admin`, `wp-json`, las carpetas de complementos y temas) y los archivos `.php` se dejan; de los parámetros,
	 * sólo se tapan los que llevan un nombre o una búsqueda (NAME_PARAMS).
	 */
	public static function mask_path( $path ) {
		$path  = (string) $path;
		$hash  = strpos( $path, '#' );
		$tail  = false === $hash ? '' : substr( $path, $hash );
		$path  = false === $hash ? $path : substr( $path, 0, $hash );
		$mark  = strpos( $path, '?' );
		$query = false === $mark ? '' : substr( $path, $mark + 1 );
		$path  = false === $mark ? $path : substr( $path, 0, $mark );
		$parts = explode( '/', $path );
		$plain = false;
		$after = false;
		foreach ( $parts as $i => $part ) {
			$low = strtolower( $part );
			if ( '' === $part || $plain ) {
				continue;
			}
			// El escritorio, la REST y el código (carpetas de complementos y temas: sirven para diagnosticar) se dejan.
			if ( in_array( $low, array( 'wp-admin', 'wp-json', 'wp-includes', 'plugins', 'mu-plugins', 'themes' ), true ) ) {
				$plain = true;
				continue;
			}
			if ( $after ) {
				$parts[ $i ] = Digitalisimo_AI_Assistant_Tools::MASK;
				$after       = false;
				continue;
			}
			$after = in_array( $low, self::PERSON_PATHS, true );
			if ( 0 === strpos( $low, 'wp-' ) || '.php' === substr( $low, -4 ) ) {
				continue;
			}
			$parts[ $i ] = self::mask_slug( $part );
		}
		$path = implode( '/', $parts );
		if ( '' !== $query ) {
			$pairs = array();
			foreach ( explode( '&', $query ) as $pair ) {
				$eq  = strpos( $pair, '=' );
				$key = strtolower( false === $eq ? $pair : substr( $pair, 0, $eq ) );
				$pairs[] = false !== $eq && in_array( $key, self::NAME_PARAMS, true ) && ! ctype_digit( substr( $pair, $eq + 1 ) ) && '' !== substr( $pair, $eq + 1 ) ? substr( $pair, 0, $eq + 1 ) . Digitalisimo_AI_Assistant_Tools::MASK : $pair;
			}
			$path .= '?' . implode( '&', $pairs );
		}
		return $path . $tail;
	}

	/**
	 * Un slug con sus iniciales: «juan-perez-garcia» → «j-p-g»; «foto-de-ana.webp» → «f-d-a.webp». Uno de una sola
	 * palabra, o sin dos palabras de letras, queda igual («contacto», «2026», «pagina-2»).
	 */
	public static function mask_slug( $slug ) {
		$slug = (string) $slug;
		$ext  = preg_match( '/\.(?:' . self::FILE_EXT . ')$/i', $slug, $m ) ? $m[0] : '';
		$name = '' !== $ext ? substr( $slug, 0, -strlen( $ext ) ) : $slug;
		$text = rawurldecode( $name );
		$text = preg_match( '//u', $text ) ? $text : $name;
		$words = preg_split( '/[-_+.\s]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$real  = array_filter( (array) $words, function ( $w ) { return (bool) preg_match( '/^\p{L}{2,}/u', $w ); } );
		if ( count( $real ) < 2 ) {
			return $slug;
		}
		$out = array();
		foreach ( $words as $w ) {
			$out[] = preg_match( '/^\d{1,4}$/', $w ) ? $w : mb_strtolower( mb_substr( $w, 0, 1, 'UTF-8' ), 'UTF-8' );
		}
		return implode( '-', $out ) . $ext;
	}

	/** Un texto que puede ser JSON (o JSON recortado): por el nombre de cada dato; si no, con mask_text(). */
	public static function mask_string( $text ) {
		$text = (string) $text;
		return preg_match( '/^\s*[\[{]|"\s*:/', $text ) ? self::mask_json_text( $text ) : self::mask_text( $text );
	}

	/**
	 * JSON en texto, completo o recortado, enmascarado por el nombre de cada dato: se decodifica (y si está cortado, se
	 * cierra lo que quedó abierto) y pasa por mask_deep(); si ni así se puede, se tapan los pares "clave": "valor" con
	 * clave personal y lo demás pasa por mask_text().
	 */
	public static function mask_json_text( $text ) {
		$text  = (string) $text;
		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		$data  = json_decode( $text, true );
		if ( is_array( $data ) ) {
			return (string) wp_json_encode( self::mask_deep( $data ), $flags );
		}
		$fixed = self::close_json( $text );
		if ( null !== $fixed ) {
			$data = json_decode( $fixed, true );
			if ( is_array( $data ) ) {
				return (string) wp_json_encode( self::mask_deep( $data ), $flags ) . '…';
			}
		}
		$out = preg_replace_callback(
			'/"((?:[^"\\\\]|\\\\.)*)"(\s*:\s*)("(?:[^"\\\\]|\\\\.)*(?:"|$)|-?\d[\d.eE+\-]*)/u',
			function ( $m ) use ( $flags ) {
				$key  = json_decode( '"' . $m[1] . '"' );
				$rule = is_string( $key ) ? self::key_rule( $key, '' ) : '';
				if ( '' === $rule ) {
					return $m[0];
				}
				$raw   = '"' === $m[3][0] ? json_decode( '"' === substr( $m[3], -1 ) && strlen( $m[3] ) > 1 ? $m[3] : $m[3] . '"' ) : $m[3];
				$value = self::by_rule( $rule, is_string( $raw ) || is_numeric( $raw ) ? $raw : '' );
				return '"' . $m[1] . '"' . $m[2] . wp_json_encode( is_scalar( $value ) ? (string) $value : self::HIDDEN, $flags );
			},
			$text
		);
		return null === $out ? Digitalisimo_AI_Assistant_Tools::MASK : self::mask_text( $out );
	}

	/** JSON recortado con lo abierto cerrado (cadenas, objetos, arreglos), o null si no se puede. */
	private static function close_json( $text ) {
		$text = rtrim( (string) preg_replace( '/(?:…|\.\.\.)\s*$/u', '', (string) $text ) );
		$len  = strlen( $text );
		if ( 0 === $len || ! in_array( $text[0], array( '{', '[' ), true ) ) {
			return null;
		}
		// Cada nivel: tipo y lo que espera (key, colon, value, comma).
		$stack  = array();
		$in_str = false;
		$str_at = 0;
		$scalar = -1;
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $text[ $i ];
			if ( $in_str ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( '"' === $c ) {
					$in_str = false;
					$top    = count( $stack ) - 1;
					if ( $top >= 0 ) {
						$stack[ $top ][1] = 'key' === $stack[ $top ][1] ? 'colon' : 'comma';
					}
				}
				continue;
			}
			if ( $scalar >= 0 && ! preg_match( '/[0-9A-Za-z.+\-]/', $c ) ) {
				$scalar = -1;
			}
			$top = count( $stack ) - 1;
			if ( '"' === $c ) {
				$in_str = true;
				$str_at = $i;
			} elseif ( '{' === $c || '[' === $c ) {
				$stack[] = array( $c, '{' === $c ? 'key' : 'value' );
			} elseif ( '}' === $c || ']' === $c ) {
				array_pop( $stack );
				$top = count( $stack ) - 1;
				if ( $top >= 0 ) {
					$stack[ $top ][1] = 'comma';
				}
			} elseif ( ':' === $c && $top >= 0 ) {
				$stack[ $top ][1] = 'value';
			} elseif ( ',' === $c && $top >= 0 ) {
				$stack[ $top ][1] = '{' === $stack[ $top ][0] ? 'key' : 'value';
			} elseif ( $top >= 0 && preg_match( '/[0-9tfn\-]/', $c ) && 'value' === $stack[ $top ][1] ) {
				$scalar           = $i;
				$stack[ $top ][1] = 'comma';
			}
		}
		if ( ! $stack ) {
			// Completo (p. ej. seguido de «…»): sirve tal cual.
			return null !== json_decode( $text ) ? $text : null;
		}
		$top = count( $stack ) - 1;
		if ( $in_str ) {
			// Una clave cortada se descarta; un valor cortado se cierra.
			if ( '{' === $stack[ $top ][0] && 'key' === $stack[ $top ][1] ) {
				$text = substr( $text, 0, $str_at );
			} else {
				// Sin un escape a medias al final («\\», «\\u00»).
				$text             = (string) preg_replace( '/\\\\u[0-9A-Fa-f]{0,3}$/', '', $text );
				if ( preg_match( '/\\\\+$/', $text, $slashes ) && 1 === strlen( $slashes[0] ) % 2 ) {
					$text = substr( $text, 0, -1 );
				}
				$text            .= '"';
				$stack[ $top ][1] = 'comma';
			}
		} elseif ( $scalar >= 0 && null === json_decode( substr( $text, $scalar ) ) ) {
			$text             = substr( $text, 0, $scalar ) . 'null';
		}
		$text = rtrim( $text );
		if ( 'colon' === $stack[ $top ][1] ) {
			$text .= ':null';
		} elseif ( 'value' === $stack[ $top ][1] && ! in_array( substr( $text, -1 ), array( '[', ',' ), true ) ) {
			$text .= 'null';
		}
		$text = rtrim( $text, " \t\n\r," );
		for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
			$text .= '{' === $stack[ $i ][0] ? '}' : ']';
		}
		return $text;
	}

	/** «juan.perez@gmail.com» → «j***@g***.com» (con «.com.mx» y parecidos completos). */
	public static function mask_email( $email ) {
		$parts  = explode( '@', (string) $email, 2 );
		$labels = explode( '.', mb_strtolower( $parts[1] ?? '', 'UTF-8' ) );
		$tld    = array_pop( $labels );
		if ( count( $labels ) >= 2 && in_array( end( $labels ), array( 'com', 'org', 'net', 'gob', 'edu', 'co', 'ac', 'mil' ), true ) ) {
			$tld = array_pop( $labels ) . '.' . $tld;
		}
		$domain = (string) ( $labels[0] ?? '' );
		return mb_substr( $parts[0], 0, 1, 'UTF-8' ) . '***@' . mb_substr( $domain, 0, 1, 'UTF-8' ) . '***.' . $tld;
	}

	/**
	 * Un dato con su estructura, enmascarado (D-0070):
	 * - claves secretas (Digitalisimo_AI_Assistant_Tools::card_secret() y SECRET_WORDS): «******»;
	 * - nombres de personas (NAME_KEYS, etiquetas de formulario con «nombre» o «apellido», `billing_*`/`shipping_*` de
	 *   nombre, y `name` dentro de un objeto de persona: cliente, usuario, autor, facturación o envío, o uno que trae su
	 *   correo o sus apellidos): sus iniciales, «J. M.»; también cada texto de una lista con ese nombre;
	 * - direcciones, ciudad, código postal, empresa, nota del cliente, nacimiento e IP (HIDE_KEYS, los demás
	 *   `billing_*` y `shipping_*`, todo lo de un objeto de dirección salvo país y estado, y el slug, la descripción o
	 *   la web de una persona): «••••», sin importar el valor;
	 * - correos y teléfonos, cuentas, tarjetas, RFC (PERSONAL_KEYS): siempre, aunque sean números o cortos;
	 * - pares «clave/valor» (meta_data de WooCommerce, campos de formularios): el valor por el nombre de su clave;
	 * - JSON en texto (también recortado): por el nombre de cada dato;
	 * - el nombre o título de algo que claramente no es una persona (is_thing_object(): plugin, menú, producto,
	 *   entrada, término) y el nombre del sitio: sin la regla de nombres propios (sí correos, teléfonos…);
	 * - lo demás, con mask_text(), también los nombres de los datos (un correo o un teléfono como clave); la regla del
	 *   valor sale siempre del nombre original del dato.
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
			$pair = self::pair_rule( $value, (string) $context );
			// El objeto da contexto a lo que lleva dentro (sólo un nivel: los artículos de un pedido no son de una persona).
			// Lo que claramente no es una persona (plugin, menú, producto, entrada, término) deja leer su nombre y su título.
			$inner = self::is_address_object( $key ) ? 'address' : ( self::is_person_object( $key, $value ) ? 'person' : ( 'plain' === $rule || self::is_thing_object( $value ) ? 'thing' : '' ) );
			$out   = array();
			foreach ( $value as $k => $v ) {
				if ( null !== $pair && in_array( $k, array( 'value', 'display_value', 'valor' ), true ) ) {
					// Par clave/valor: el valor de una clave personal se tapa; los demás, como cualquier dato.
					$masked = '' !== $pair ? ( 'secret' === $pair ? self::HIDDEN : Digitalisimo_AI_Assistant_Tools::MASK ) : self::mask_deep( $v, '', $depth + 1, '' );
					$out[ $k ] = is_array( $v ) || '' === $pair ? $masked : ( null === $v || '' === $v ? $v : $masked );
					continue;
				}
				if ( null !== $pair && in_array( $k, array( 'key', 'display_key', 'label', 'name', 'field', 'campo' ), true ) && is_string( $v ) ) {
					// El nombre del campo se queda (salvo un dato personal escrito en él).
					$out[ $k ] = self::mask_text( $v );
					continue;
				}
				if ( is_int( $k ) && abs( $k ) < 1000000 ) {
					// En una lista, cada elemento se juzga con el nombre de la lista («customers»: [ … ], «phones»: [ … ]).
					$out[ $k ] = self::mask_deep( $v, $key, $depth + 1, $context );
					continue;
				}
				// La regla del valor sale SIEMPRE del nombre original del dato; el nombre que se muestra se enmascara aparte (un
				// correo, un teléfono o un nombre de persona como clave). Un nombre de campo personal («Domicilio Fiscal»)
				// se muestra tal cual.
				$name = (string) $k;
				if ( preg_match( '/^[A-Za-z0-9_\-]+$/', $name ) && ! preg_match( '/\d{7}/', $name ) ) {
					$nk = $name;
				} else {
					$nk = '' !== self::key_rule( $name, $inner ) ? self::mask_core( $name, false ) : self::mask_text( $name );
				}
				while ( $nk !== $name && array_key_exists( $nk, $out ) ) {
					$nk .= ' ';
				}
				$out[ $nk ] = self::mask_deep( $v, $name, $depth + 1, $inner );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) ) {
			return $value;
		}
		if ( '' === $rule ) {
			return is_string( $value ) ? self::mask_string( $value ) : $value;
		}
		return self::by_rule( $rule, $value );
	}

	/** Un valor suelto según la regla de su nombre (name, hide, email, personal, secret). */
	private static function by_rule( $rule, $value ) {
		switch ( $rule ) {
			case 'secret':
				return self::HIDDEN;
			case 'name':
				if ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( trim( $value ) ) ) ) {
					// Un ID («author»: 12) se queda; un número largo (un teléfono) no.
					$masked = self::mask_text( (string) $value );
					return $masked === (string) $value ? $value : $masked;
				}
				return self::initials( (string) $value );
			case 'hide':
				return Digitalisimo_AI_Assistant_Tools::MASK;
			case 'plain':
				return is_string( $value ) ? self::mask_core( $value, false ) : $value;
			case 'slug':
				return is_string( $value ) ? self::mask_slug( self::mask_core( $value, false ) ) : $value;
			case 'email':
				return false !== strpos( (string) $value, '@' ) ? self::mask_email( trim( (string) $value ) ) : Digitalisimo_AI_Assistant_Tools::MASK;
			case 'personal':
				$masked = is_string( $value ) ? self::mask_text( $value ) : (string) $value;
				return $masked !== (string) $value ? $masked : self::force( (string) $value );
		}
		return is_string( $value ) ? self::mask_text( $value ) : $value;
	}

	/**
	 * ¿Es un par clave/valor (meta_data de WooCommerce, un campo de formulario)? null si no; si sí, la regla del valor
	 * según el nombre que trae ('' si no es personal).
	 */
	private static function pair_rule( array $value, $context ) {
		$has_value = array_key_exists( 'value', $value ) || array_key_exists( 'display_value', $value ) || array_key_exists( 'valor', $value );
		if ( ! $has_value || count( $value ) > 6 ) {
			return null;
		}
		foreach ( array( 'key', 'display_key', 'label', 'name', 'field', 'campo' ) as $label ) {
			if ( isset( $value[ $label ] ) && is_string( $value[ $label ] ) ) {
				return self::key_rule( $value[ $label ], $context );
			}
		}
		return null;
	}

	/** Un nombre de dato comparable: minúsculas, sin acentos, sin «_» al inicio, con «_» entre palabras. */
	private static function norm_key( $key ) {
		$key = mb_strtolower( (string) $key, 'UTF-8' );
		$key = function_exists( 'remove_accents' ) ? remove_accents( $key ) : strtr( $key, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n' ) );
		$key = (string) preg_replace( '/[^a-z0-9]+/', '_', strtr( $key, array( 'ñ' => 'n' ) ) );
		return trim( $key, '_' );
	}

	/** Qué se hace con el valor de un dato por su nombre: secret, name, hide, email, personal o '' (mask_text). */
	private static function key_rule( $key, $context ) {
		$key = (string) $key;
		if ( '' === $key || is_numeric( $key ) ) {
			return '';
		}
		$k = self::norm_key( $key );
		if ( '' === $k ) {
			return '';
		}
		if ( Digitalisimo_AI_Assistant_Tools::card_secret( $key ) || Digitalisimo_AI_Assistant_Tools::card_secret( $k ) || preg_match( self::SECRET_WORDS, $k ) ) {
			return 'secret';
		}
		// Los menús y el nombre del sitio de las herramientas propias (digitalisimo-ia/menus, site-identity, site-profile).
		if ( '' !== self::$tool && in_array( $k, self::OWN_READABLE[ self::$tool ], true ) ) {
			return 'plain';
		}
		// El nombre del sitio y el nombre o título de algo que no es una persona: sin la regla de nombres propios.
		if ( preg_match( '/^(blogname|site_?name|site_?title|sitename|nombre_del_sitio|nombre_sitio|titulo_del_sitio)$/', $k ) || ( 'thing' === $context && preg_match( '/^(name|nombre|title|titulo|post_title|label|rendered|raw|menu_name|product_name|term_name)$/', $k ) ) ) {
			return 'plain';
		}
		if ( preg_match( '/^(?:billing|shipping)_(.+)$/', $k, $m ) ) {
			if ( self::is_region( $m[1] ) ) {
				return '';
			}
			$sub = self::key_rule( $m[1], 'address' );
			return in_array( $sub, array( 'name', 'email', 'personal', 'secret' ), true ) ? $sub : 'hide';
		}
		if ( preg_match( self::NAME_KEYS, $k ) || ( 'name' === $k && in_array( $context, array( 'person', 'address' ), true ) ) || self::is_name_label( $k, $key ) ) {
			return 'name';
		}
		if ( 'person' === $context && preg_match( '/^(slug|description|descripcion|bio|biography|link|url|website|web|user_url|avatar|avatar_urls?)$/', $k ) ) {
			return 'hide';
		}
		// El slug suelto de una entrada, una página o un término: el mismo nombre que va en su dirección.
		if ( preg_match( '/^(slug|post_name|post_slug|term_slug|page_slug|nicename)$/', $k ) ) {
			return 'slug';
		}
		if ( preg_match( '/e_?mail|correo|(^|_)mail(_|$)/', $k ) ) {
			return 'email';
		}
		if ( preg_match( self::HIDE_KEYS, $k ) && ! self::is_region( $k ) ) {
			return 'hide';
		}
		if ( preg_match( self::PERSONAL_KEYS, $k ) ) {
			return 'personal';
		}
		if ( 'address' === $context && ! self::is_region( $k ) ) {
			return 'hide';
		}
		return '';
	}

	/**
	 * ¿Un nombre de dato de persona escrito como etiqueta o en partes? «Tu nombre completo», «Apellido», «your-name»,
	 * «Name» (etiqueta de formulario); no «post_name», «product_name» ni «Nombre del producto».
	 */
	private static function is_name_label( $k, $original ) {
		$tokens = explode( '_', $k );
		if ( ! array_intersect( $tokens, array( 'nombre', 'nombres', 'apellido', 'apellidos', 'name', 'names', 'surname', 'firstname', 'lastname', 'fullname' ) ) ) {
			return false;
		}
		if ( array_intersect( $tokens, self::NOT_PERSON ) ) {
			return false;
		}
		if ( ! array_intersect( $tokens, array( 'name', 'names' ) ) ) {
			return true;
		}
		// «name» solo: si es una etiqueta (con espacios o con mayúscula) o va con una palabra de persona.
		$label = (bool) preg_match( '/\s|^\p{Lu}/u', (string) $original );
		return $label || (bool) array_intersect( $tokens, self::PERSON_WORDS );
	}

	/** País y estado: no identifican a nadie y ayudan a probar (envíos, impuestos). */
	private static function is_region( $key ) {
		return (bool) preg_match( '/^(country|country_code|state|state_code|pais|estado)$/', self::norm_key( $key ) );
	}

	/** Un objeto de dirección: facturación, envío o una dirección. */
	private static function is_address_object( $key ) {
		return (bool) preg_match( '/^(billing|shipping)(_address)?$|^(address|addresses|direccion|direcciones|domicilio)$/', self::norm_key( $key ) );
	}

	/** Un objeto de persona: por el nombre del dato o porque trae lo que sólo tiene una persona. */
	private static function is_person_object( $key, array $value ) {
		if ( preg_match( '/^(customers?|clientes?|buyers?|compradores?|recipients?|destinatarios?|contacts?|contactos?|users?|usuarios?|authors?|autor(es)?|personas?|members?|miembros?|subscribers?|suscriptores?|reviewers?|titular(es)?)$/', self::norm_key( $key ) ) ) {
			return true;
		}
		foreach ( array( 'email', 'user_email', 'first_name', 'last_name', 'billing', 'shipping', 'phone', 'username', 'user_login' ) as $marker ) {
			if ( array_key_exists( $marker, $value ) ) {
				return true;
			}
		}
		return false;
	}

	/** Algo que claramente no es una persona: plugin, menú o su elemento, producto, entrada o página, término. */
	private static function is_thing_object( array $value ) {
		// Con su tipo: sólo los conocidos (un tipo propio, como `lead`, o un adjunto pueden ser de una persona).
		if ( isset( $value['post_type'] ) && is_string( $value['post_type'] ) ) {
			return in_array( strtolower( $value['post_type'] ), self::THING_TYPES, true );
		}
		foreach ( array( 'version', 'plugin', 'taxonomy', 'term_id', 'term_taxonomy_id', 'menu_id', 'menu_item_parent', 'sku', 'price', 'regular_price', 'sale_price', 'stock_status', 'product_id', 'variation_id' ) as $marker ) {
			if ( array_key_exists( $marker, $value ) ) {
				return true;
			}
		}
		if ( isset( $value['type'] ) && is_string( $value['type'] ) && ( isset( $value['slug'] ) || isset( $value['status'] ) || isset( $value['id'] ) ) ) {
			return in_array( strtolower( $value['type'] ), self::THING_TYPES, true );
		}
		return array_key_exists( 'slug', $value ) && array_key_exists( 'items', $value );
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
		// list y stats recorren hasta MAX_SCAN conversaciones: la caché de meta de cada una se suelta al leerla, para no
		// acumular en memoria cientos de historiales.
		wp_cache_delete( (int) $post->ID, 'post_meta' );
		return array(
			'messages' => is_array( $data['messages'] ?? null ) ? array_values( $data['messages'] ) : array(),
			'pending'  => is_array( $data['pending'] ?? null ) ? array_values( $data['pending'] ) : array(),
		);
	}

	/**
	 * El título para `list`: se enmascara el texto completo del primer mensaje y luego se recorta (un correo o un
	 * teléfono que el tope de 60 caracteres cortó no queda a medias). Si el título no sale de ese mensaje, el guardado
	 * enmascarado y sin la última palabra cortada.
	 */
	private static function title_of( WP_Post $post, array $messages ) {
		$stored = (string) $post->post_title;
		foreach ( $messages as $m ) {
			if ( is_array( $m ) && 'user' === ( $m['role'] ?? '' ) ) {
				$text = (string) ( $m['text'] ?? '' );
				if ( Digitalisimo_AI_Assistant_History::title( $text ) === $stored ) {
					$line = trim( (string) strtok( trim( $text ) . "\n", "\n" ) );
					return Digitalisimo_AI_Assistant_Tools::clip( self::mask_text( sanitize_text_field( $line ) ), 60 );
				}
				break;
			}
		}
		if ( '…' === mb_substr( $stored, -1, 1, 'UTF-8' ) ) {
			$stored = (string) preg_replace( '/\s*\S*…$/u', '…', $stored );
		}
		return self::mask_text( $stored );
	}

	/** ¿La memoria usada pasa de MEMORY_SHARE del límite? Entonces list/stats dejan de revisar y lo avisan. */
	private static function memory_tight() {
		$limit = trim( (string) ini_get( 'memory_limit' ) );
		if ( '' === $limit || '-1' === $limit ) {
			return false;
		}
		$bytes = (int) $limit;
		$unit  = strtolower( substr( $limit, -1 ) );
		$bytes *= 'g' === $unit ? 1073741824 : ( 'm' === $unit ? 1048576 : ( 'k' === $unit ? 1024 : 1 ) );
		return $bytes > 0 && memory_get_usage() > $bytes * self::MEMORY_SHARE;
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
		return 'Datos personales enmascarados.' . ( $truncated ? ' No se revisaron todas (tope de ' . self::MAX_SCAN . ' conversaciones, las más recientes, o de memoria): usa from/to o user para ver otras.' : '' );
	}
}
