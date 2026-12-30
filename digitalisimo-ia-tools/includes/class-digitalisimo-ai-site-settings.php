<?php
defined( 'ABSPATH' ) || exit;

/**
 * Los ajustes generales del sitio que una persona cambiaría en el escritorio (pedido del dueño del 2026-12-04: en un
 * sitio de noticias el Asistente creó y publicó una «Portada nueva» y contestó «No puedo cambiar desde aquí cuál página abre
 * el sitio… entra a Ajustes > Lectura, elige Una página estática…»; «el Asistente debe poder hacerlo todo y no mandar a
 * la persona a hacerlo a mano»).
 *
 * La Ability `digitalisimo-ia/site-settings`, para el Asistente y para el MCP del sitio:
 * - `get` (sólo lee): cómo están los ajustes, en llano y con su valor; con `page`, las páginas que coinciden con ese
 *   título (para elegir cuál cuando hay varias).
 * - `update`: cambia uno o varios, siempre de esta lista cerrada (nunca un update_option libre):
 *   · Lectura: qué muestra la página principal (`home`: posts o page → show_on_front), cuál página es la principal
 *     (`front_page`, por título, o `front_page_id` → page_on_front), la página de las entradas (`posts_page` o
 *     `posts_page_id` → page_for_posts; vacío la quita) y cuántas entradas por página (posts_per_page).
 *   · Generales: nombre del sitio (blogname), descripción corta (blogdescription), zona horaria (timezone_string, sólo
 *     las de la lista de PHP), formato de fecha y de hora y primer día de la semana (start_of_week).
 *   · Ocultar el sitio a los buscadores (`search_engines`: show o hide → blog_public), con casilla en la tarjeta.
 *   · Forma de las direcciones (`permalinks`: las cinco de la pantalla de Enlaces permanentes o una a medida que
 *     WordPress aceptaría → permalink_structure), con casilla en la tarjeta. Las reglas de direcciones NO se regeneran
 *     en la misma petición (por REST no están registradas las de categorías ni las de tipos propios, y se guardarían
 *     sin ellas): se marca y la siguiente petición las regenera en `wp_loaded`, con .htaccess, como el núcleo al
 *     volver a la pantalla de Enlaces permanentes. Sin reescritura de direcciones en el servidor, va con /index.php.
 *   · Una página elegida como principal o de entradas que no está publicada (borrador, pendiente, programada o privada)
 *     se publica al confirmar, y la tarjeta lo dice (una privada deja de serlo); en la papelera no se acepta. Vale
 *     también para la portada guardada cuando sólo se pide `home: page`.
 * - `undo`: deja cada ajuste con el valor EXACTO que tenía antes de un cambio de esta herramienta (`change_id`, o el
 *   último de la persona) y regresa a su estado las páginas que publicó. No deshace si alguien cambió después alguno de
 *   esos ajustes (no lo pisa) ni si la página que volvería a ser la principal ya no existe o está en la papelera.
 *   Primero los ajustes y después las páginas (la portada nunca apunta a un borrador). Si una página no vuelve a su
 *   estado, se regresa todo lo hecho y lo dice como «no se hizo» (422, se puede repetir); si algo no se pudo regresar,
 *   dice qué quedó en qué estado y a qué apunta la portada (500). Nunca «ok» con la página en vivo. Una programada cuya
 *   fecha ya pasó se queda publicada (ya le tocaba publicarse), y la tarjeta lo dice.
 * - El resultado dice en qué estado queda cada página elegida (`paginas`): si este cambio la publicó (y cómo estaba) o si
 *   ya estaba publicada, en cuyo caso deshacer no la regresa a borrador; el de deshacer, cuáles regresó y cómo quedaron.
 *
 * Todo se resuelve ANTES de escribir (plan()), también en el permiso de la Ability: un dato fuera de la lista, un título
 * que coincide con varias páginas, una página que no existe o una zona horaria que no existe salen como error sin
 * tarjeta y sin tocar nada. Permiso: `manage_options` del sitio (en una red, el del sitio donde se usa). La tarjeta del
 * Asistente la arma card() en llano, por el filtro `digitalisimo_ai_assistant_card` (sin tocar la plantilla común).
 */
final class Digitalisimo_AI_Site_Settings {
	const NAME    = 'digitalisimo-ia/site-settings';
	const CHANGES = 'digitalisimo_ai_site_settings_changes';
	const MAX     = 50;
	const DAYS    = 30;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR     = 'digitalisimo_ia_site_settings_';
	const CAP     = 'manage_options';
	/** Lo que no está aquí no se escribe nunca. */
	const OPTIONS = array( 'show_on_front', 'page_on_front', 'page_for_posts', 'posts_per_page', 'blogname', 'blogdescription', 'timezone_string', 'date_format', 'time_format', 'start_of_week', 'blog_public', 'permalink_structure' );
	/** Las claves que acepta la entrada. */
	const INPUT = array( 'action', 'change_id', 'page', 'home', 'front_page', 'front_page_id', 'posts_page', 'posts_page_id', 'posts_per_page', 'site_title', 'tagline', 'timezone', 'date_format', 'time_format', 'week_starts_on', 'search_engines', 'permalinks' );
	/** Las cinco formas de las direcciones de la pantalla de Enlaces permanentes. */
	const PERMALINKS = array(
		'plain'         => '',
		'day_name'      => '/%year%/%monthnum%/%day%/%postname%/',
		'month_name'    => '/%year%/%monthnum%/%postname%/',
		'numeric'       => '/archives/%post_id%/',
		'post_name'     => '/%postname%/',
	);
	/** Las etiquetas de una forma de direcciones a medida (las del núcleo). */
	const TAGS = array( '%year%', '%monthnum%', '%day%', '%hour%', '%minute%', '%second%', '%postname%', '%post_id%', '%category%', '%author%' );
	/** La marca para regenerar las reglas de direcciones en la siguiente petición. */
	const FLUSH = 'digitalisimo_ai_site_settings_flush';
	const STATUSES     = array( 'publish', 'future', 'draft', 'pending', 'private' );
	/** Las que se publican al ponerlas como principal o de entradas (una privada deja de serlo, y la tarjeta lo dice). */
	const UNPUBLISHED  = array( 'draft', 'pending', 'future', 'private' );
	const STATUS_WORDS = array( 'publish' => 'publicada', 'future' => 'programada', 'draft' => 'en borrador', 'pending' => 'pendiente de revisión', 'private' => 'privada', 'trash' => 'en la papelera' );
	const DAYS_WORDS   = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
	/** Zonas comunes con su nombre en español (las demás, con el de su ciudad). */
	const ZONES = array(
		'America/Mexico_City'            => 'Ciudad de México',
		'America/Monterrey'              => 'Monterrey',
		'America/Matamoros'              => 'Matamoros',
		'America/Chihuahua'              => 'Chihuahua',
		'America/Ciudad_Juarez'          => 'Ciudad Juárez',
		'America/Ojinaga'                => 'Ojinaga',
		'America/Hermosillo'             => 'Hermosillo',
		'America/Mazatlan'               => 'Mazatlán',
		'America/Tijuana'                => 'Tijuana',
		'America/Cancun'                 => 'Cancún',
		'America/Merida'                 => 'Mérida',
		'America/Bahia_Banderas'         => 'Bahía de Banderas',
		'America/Bogota'                 => 'Bogotá',
		'America/Lima'                   => 'Lima',
		'America/Santiago'               => 'Santiago de Chile',
		'America/Argentina/Buenos_Aires' => 'Buenos Aires',
		'America/Caracas'                => 'Caracas',
		'America/Guatemala'              => 'Guatemala',
		'America/Panama'                 => 'Panamá',
		'America/New_York'               => 'Nueva York',
		'America/Los_Angeles'            => 'Los Ángeles',
		'America/Chicago'                => 'Chicago',
		'Europe/Madrid'                  => 'Madrid',
		'UTC'                            => 'la hora universal',
	);

	/** Cuando el servidor no deja escribir las reglas de direcciones (.htaccess) y no las tiene. */
	const HTACCESS_NOTE = 'Ojo: tu servidor no deja que el sitio guarde sus reglas de direcciones, así que tus entradas podrían dejar de abrir con las direcciones nuevas; si pasa, avísanos y lo arreglamos.';

	private static $hooked = false;

	/** Al cargar el plugin: la tarjeta en llano y las reglas de direcciones pendientes de una petición anterior. */
	public static function init() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;
		add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card_filter' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_tool_kind', array( __CLASS__, 'kind' ), 10, 3 );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush' ) );
	}

	public static function register() {
		self::init();
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, Digitalisimo_AI_Confirm::wrap( self::NAME, self::definition() ) );
	}

	public static function definition() {
		return array(
			'label'               => 'Ajustes generales del sitio',
			'description'         => 'Ajustes generales del sitio: home (posts o page), front_page y posts_page por título (las publica si no lo están; posts_page vacío la quita), posts_per_page, site_title, tagline, timezone (America/Mexico_City), date_format, time_format, week_starts_on (0 domingo), search_engines (show o hide) y permalinks (post_name, day_name, month_name, numeric, plain o a medida con %postname%). action get (con page: páginas con ese título y su page_id), update o undo. Título con varias páginas: pregunta cuál y usa front_page_id o posts_page_id.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				// Sin límites en el esquema (ocupan lugar en cada petición al modelo): execute() valida y recorta todo.
				'properties'           => array(
					'action'         => array( 'type' => 'string', 'enum' => array( 'get', 'update', 'undo' ) ),
					'page'           => array( 'type' => 'string' ),
					'home'           => array( 'type' => 'string', 'enum' => array( 'posts', 'page' ) ),
					'front_page'     => array( 'type' => 'string' ),
					'front_page_id'  => array( 'type' => 'integer' ),
					'posts_page'     => array( 'type' => 'string' ),
					'posts_page_id'  => array( 'type' => 'integer' ),
					'posts_per_page' => array( 'type' => 'integer' ),
					'site_title'     => array( 'type' => 'string' ),
					'tagline'        => array( 'type' => 'string' ),
					'timezone'       => array( 'type' => 'string' ),
					'date_format'    => array( 'type' => 'string' ),
					'time_format'    => array( 'type' => 'string' ),
					'week_starts_on' => array( 'type' => 'integer' ),
					'search_engines' => array( 'type' => 'string', 'enum' => array( 'show', 'hide' ) ),
					'permalinks'     => array( 'type' => 'string' ),
					'change_id'      => array( 'type' => 'string' ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/** Quien administra el sitio; cambiar o deshacer: además, el plan completo (sus errores salen aquí, sin tarjeta). */
	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( ! current_user_can( self::CAP ) ) {
			return self::error( 'forbidden', 'Los ajustes generales del sitio sólo los puede cambiar quien lo administra, y tu usuario no lo administra.', 403 );
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'get' === $action ) {
			return true;
		}
		$plan = 'undo' === $action ? self::undo_plan( $input ) : self::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( ! current_user_can( self::CAP ) ) {
			return self::error( 'forbidden', 'Los ajustes generales del sitio sólo los puede cambiar quien lo administra, y tu usuario no lo administra.', 403 );
		}
		if ( 'get' === $action ) {
			return self::read( $input );
		}
		if ( 'undo' === $action ) {
			$plan = self::undo_plan( $input );
			return is_wp_error( $plan ) ? $plan : self::apply_undo( $plan );
		}
		if ( 'update' !== $action ) {
			return self::error( 'action', 'Esa acción no existe: usa get, update o undo.' );
		}
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? $plan : ( isset( $plan['nothing'] ) ? self::unchanged( $plan ) : self::apply( $plan ) );
	}

	/**
	 * «Ya está así» no es una falla (como en post-terms): el plan lo marca con `nothing` y la herramienta responde bien,
	 * con `sin_cambios`, sin tocar nada. En el Asistente corre como lectura (kind()): ni tarjeta ni cambio.
	 */
	private static function unchanged( array $plan ) {
		return array( 'ok' => true, 'sin_cambios' => true, 'mensaje' => $plan['nothing'] . ' No se cambió nada.' );
	}

	/** Filtro `digitalisimo_ai_assistant_tool_kind`: lo que ya está así corre como lectura. */
	public static function kind( $kind, $name = '', $input = null ) {
		if ( self::NAME !== $name || ! is_array( $input ) || 'update' !== (string) ( $input['action'] ?? '' ) || ! is_user_logged_in() || ! current_user_can( self::CAP ) ) {
			return $kind;
		}
		$plan = self::plan( $input );
		return is_array( $plan ) && isset( $plan['nothing'] ) ? 'read' : $kind;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	private static function read( array $input ) {
		$now = self::current();
		$out = array( 'ajustes' => self::readable( $now ) );
		$title = self::clean( $input['page'] ?? '' );
		if ( '' !== $title ) {
			$found          = self::pages_like( $title );
			$list           = $found['exact'] ? $found['exact'] : $found['like'];
			$out['paginas'] = array();
			foreach ( array_slice( $list, 0, 10 ) as $page ) {
				$out['paginas'][] = array( 'page_id' => (int) $page->ID, 'titulo' => self::title( $page ), 'estado' => self::STATUS_WORDS[ $page->post_status ] ?? (string) $page->post_status, 'fecha' => self::date( $page->post_date ?? '' ) );
			}
			if ( ! $list ) {
				$out['nota'] = 'No hay ninguna página con ese título.';
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/** Los ajustes como los ve el dueño, con su valor para volver a usarlo. */
	private static function readable( array $v ) {
		$front = (int) $v['page_on_front'];
		$posts = (int) $v['page_for_posts'];
		return array(
			'pagina_principal'     => 'page' === $v['show_on_front'] && $front > 0 ? self::page_title( $front ) : 'Tus últimas entradas',
			'home'                 => 'page' === $v['show_on_front'] ? 'page' : 'posts',
			'pagina_de_entradas'   => $posts > 0 ? self::page_title( $posts ) : '',
			'entradas_por_pagina'  => (int) $v['posts_per_page'],
			'nombre'               => self::shown( $v['blogname'] ),
			'descripcion_corta'    => self::shown( $v['blogdescription'] ),
			'zona_horaria'         => array( 'timezone' => (string) $v['timezone_string'], 'nombre' => self::zone_phrase( (string) $v['timezone_string'] ) ),
			'formato_de_fecha'     => array( 'date_format' => (string) $v['date_format'], 'ejemplo' => self::example( (string) $v['date_format'] ) ),
			'formato_de_hora'      => array( 'time_format' => (string) $v['time_format'], 'ejemplo' => self::example( (string) $v['time_format'] ) ),
			'semana_empieza'       => self::DAYS_WORDS[ (int) $v['start_of_week'] ] ?? 'lunes',
			'visible_en_buscadores' => '0' !== (string) $v['blog_public'],
			'direcciones'          => array( 'permalinks' => (string) ( array_search( (string) preg_replace( '#^/index\.php#', '', (string) $v['permalink_structure'] ), self::PERMALINKS, true ) ?: (string) $v['permalink_structure'] ), 'ejemplo' => self::link_example( (string) $v['permalink_structure'] ) ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error `from` (todos los ajustes ahora), `to` (cómo quedan), `changes` (sólo los que cambian:
	 *                        opción => antes, después) y `pages` (las páginas que se usan, por ID) o el error.
	 */
	public static function plan( array $input ) {
		foreach ( array_keys( $input ) as $key ) {
			if ( ! in_array( (string) $key, self::INPUT, true ) ) {
				return self::error( 'unknown_setting', 'Con esta herramienta no puedo cambiar «' . self::clip( (string) $key ) . '»: sólo la página principal, la página de las entradas, cuántas entradas por página, el nombre y la descripción corta del sitio, la zona horaria, el formato de fecha y de hora, el primer día de la semana, si los buscadores ven el sitio y la forma de las direcciones. Los demás ajustes de WordPress van con admin-settings (grupo ajustes).' );
			}
		}
		$from    = self::current();
		$to      = $from;
		$publish = array();
		$set     = function ( $key ) use ( $input ) {
			return array_key_exists( $key, $input ) && null !== $input[ $key ];
		};

		// Lectura: la página principal y la de las entradas.
		$home = $set( 'home' ) ? (string) $input['home'] : '';
		if ( '' !== $home && ! in_array( $home, array( 'posts', 'page' ), true ) ) {
			return self::error( 'home', 'La página principal sólo puede mostrar las últimas entradas (posts) o una página fija (page).' );
		}
		if ( $set( 'front_page' ) || $set( 'front_page_id' ) ) {
			if ( 'posts' === $home ) {
				return self::error( 'home', 'No se puede poner una página como principal y a la vez mostrar las últimas entradas: hace falta saber cuál de las dos quiere la persona.' );
			}
			$page = self::find_page( $input, 'front_page', 'la página principal' );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			if ( in_array( (string) $page->post_status, self::UNPUBLISHED, true ) ) {
				$publish[ (int) $page->ID ] = (string) $page->post_status;
			}
			$to['show_on_front'] = 'page';
			$to['page_on_front'] = (string) (int) $page->ID;
		} elseif ( '' !== $home ) {
			$to['show_on_front'] = $home;
			if ( 'page' === $home ) {
				// La portada guardada se revisa igual que una elegida: si ya no existe, se pregunta; en la papelera, no;
				// sin publicar (o privada), se publica en la misma acción y la tarjeta lo dice.
				$page = (int) $from['page_on_front'] > 0 ? get_post( (int) $from['page_on_front'] ) : null;
				if ( ! $page || 'page' !== (string) $page->post_type || ! in_array( (string) $page->post_status, array_merge( self::STATUSES, array( 'trash' ) ), true ) ) {
					return self::error( 'missing_page', 'Falta saber qué página va a ser la principal' . ( (int) $from['page_on_front'] > 0 ? ': la que tenía guardada ya no existe' : '' ) . '.' );
				}
				$page = self::usable( $page, 'la página principal' );
				if ( is_wp_error( $page ) ) {
					return $page;
				}
				if ( in_array( (string) $page->post_status, self::UNPUBLISHED, true ) ) {
					$publish[ (int) $page->ID ] = (string) $page->post_status;
				}
			}
		}
		if ( $set( 'posts_page' ) || $set( 'posts_page_id' ) ) {
			// Quitarla sólo si no llega ni título ni número: con título, gana el título aunque venga posts_page_id 0.
			$none = '' === self::clean( $input['posts_page'] ?? '' ) && (int) ( $input['posts_page_id'] ?? 0 ) <= 0;
			if ( $none ) {
				$to['page_for_posts'] = '0';
			} else {
				$page = self::find_page( $input, 'posts_page', 'la página de las entradas' );
				if ( is_wp_error( $page ) ) {
					return $page;
				}
				if ( in_array( (string) $page->post_status, self::UNPUBLISHED, true ) ) {
					$publish[ (int) $page->ID ] = (string) $page->post_status;
				}
				$to['page_for_posts'] = (string) (int) $page->ID;
			}
		}
		if ( $publish && ! current_user_can( 'publish_pages' ) ) {
			return self::error( 'publish_forbidden', 'Esa página no está publicada y tu usuario no puede publicar páginas.', 403 );
		}
		if ( 'page' === $to['show_on_front'] && (int) $to['page_on_front'] > 0 && (int) $to['page_on_front'] === (int) $to['page_for_posts'] && ( $to['page_on_front'] !== $from['page_on_front'] || $to['page_for_posts'] !== $from['page_for_posts'] || $to['show_on_front'] !== $from['show_on_front'] ) ) {
			return self::error( 'same_page', 'La página principal y la página de las entradas no pueden ser la misma: «' . self::clip( self::page_title( (int) $to['page_on_front'] ) ) . '». Hace falta otra para una de las dos.' );
		}
		if ( $set( 'posts_per_page' ) ) {
			$n = is_numeric( $input['posts_per_page'] ) ? (int) $input['posts_per_page'] : 0;
			if ( $n < 1 || $n > 100 ) {
				return self::error( 'posts_per_page', 'Las entradas por página van de 1 a 100.' );
			}
			$to['posts_per_page'] = (string) $n;
		}

		// Generales.
		if ( $set( 'site_title' ) ) {
			$name = self::text( $input['site_title'], 200 );
			if ( '' === $name ) {
				return self::error( 'site_title', 'El nombre del sitio no puede quedar vacío.' );
			}
			$to['blogname'] = $name;
		}
		if ( $set( 'tagline' ) ) {
			$to['blogdescription'] = self::text( $input['tagline'], 300 );
		}
		if ( $set( 'timezone' ) ) {
			$zone = self::zone( (string) $input['timezone'] );
			if ( is_wp_error( $zone ) ) {
				return $zone;
			}
			$to['timezone_string'] = $zone;
		}
		foreach ( array( 'date_format' => 'fecha', 'time_format' => 'hora' ) as $key => $word ) {
			if ( $set( $key ) ) {
				$format = trim( (string) $input[ $key ] );
				if ( '' === $format || strlen( $format ) > 40 || preg_match( '/[<>]/', $format ) || ! preg_match( '/[a-zA-Z]/', $format ) ) {
					return self::error( $key, 'Ese formato de ' . $word . ' no sirve: usa las letras de fecha y hora de WordPress (por ejemplo «j \d\e F \d\e Y» o «g:i a»).' );
				}
				$to[ $key ] = $format;
			}
		}
		if ( $set( 'week_starts_on' ) ) {
			$day = self::weekday( $input['week_starts_on'] );
			if ( null === $day ) {
				return self::error( 'week_starts_on', 'El primer día de la semana va de 0 (domingo) a 6 (sábado).' );
			}
			$to['start_of_week'] = (string) $day;
		}

		// Buscadores y direcciones.
		if ( $set( 'search_engines' ) ) {
			$want = (string) $input['search_engines'];
			if ( ! in_array( $want, array( 'show', 'hide' ), true ) ) {
				return self::error( 'search_engines', 'Para los buscadores sólo hay dos opciones: show (que vean el sitio) o hide (ocultarlo).' );
			}
			$to['blog_public'] = 'hide' === $want ? '0' : '1';
		}
		if ( $set( 'permalinks' ) ) {
			$structure = self::structure( (string) $input['permalinks'] );
			if ( is_wp_error( $structure ) ) {
				return $structure;
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && is_main_site() && function_exists( 'is_subdomain_install' ) && ! is_subdomain_install() ) {
				return self::error( 'permalinks_network', 'En el sitio principal de una red de sitios, la forma de las direcciones la cambia quien administra la red: ahí lleva un prefijo propio y cambiarla desde aquí podría romper los enlaces de los demás sitios.', 403, true );
			}
			$to['permalink_structure'] = $structure;
		}

		$changes = array();
		foreach ( self::OPTIONS as $option ) {
			// Como lo guardará WordPress (el nombre y la descripción pasan por esc_html: «&» queda «&amp;»).
			$to[ $option ] = $to[ $option ] === $from[ $option ] ? $to[ $option ] : self::stored( $option, $to[ $option ] );
			if ( (string) $to[ $option ] !== (string) $from[ $option ] ) {
				$changes[ $option ] = array( (string) $from[ $option ], (string) $to[ $option ] );
			}
		}
		if ( ! $changes && ! $publish ) {
			$asked = array_diff( array_keys( $input ), array( 'action', 'change_id', 'page' ) );
			return $asked ? array( 'nothing' => 'Tu sitio ya está así: no hay nada que cambiar.' ) : self::error( 'nothing', 'Falta qué ajuste cambiar.' );
		}
		return array( 'from' => $from, 'to' => $to, 'changes' => $changes, 'publish' => $publish );
	}

	private static function apply( array $plan ) {
		$entry = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'before' => array(), 'after' => array(), 'published' => array(), 'undone' => 0 );
		foreach ( $plan['changes'] as $option => $pair ) {
			$entry['before'][ $option ] = self::raw( $option );
			$entry['after'][ $option ]  = (string) $pair[1];
		}
		// Primero se publican las páginas (si falla, nada cambió); si después falla un ajuste, vuelven a su estado. Cada
		// reversión se comprueba: si todo volvió, la falla es «no se hizo» (422); si algo no volvió, se dice qué quedó (500).
		$moved = array();
		foreach ( (array) ( $plan['publish'] ?? array() ) as $id => $status ) {
			if ( ! self::set_status( (int) $id, 'publish' ) ) {
				$page = get_post( (int) $id );
				if ( $page && (string) $status !== (string) $page->post_status ) {
					$moved[ (int) $id ] = (string) $status; // WordPress pudo guardarlo y fallar después: también se regresa.
				}
				$stuck = self::pages_back( $moved );
				return self::failed( 'No pude publicar «' . self::clip( self::page_title( (int) $id ) ) . '»', $stuck, array(), array_keys( (array) $plan['publish'] ) );
			}
			$moved[ (int) $id ]    = (string) $status;
			$entry['published'][] = array( (int) $id, (string) $status );
		}
		$done = array();
		foreach ( $plan['changes'] as $option => $pair ) {
			if ( ! self::write( $option, $pair[1] ) ) {
				// Lo hecho hasta aquí (también ese ajuste, por si quedó a medias) se regresa: el sitio queda como estaba.
				$left = array();
				foreach ( array_reverse( array_merge( $done, array( $option ) ) ) as $back ) {
					if ( ! self::restore( $back, $entry['before'][ $back ] ) ) {
						$left[] = $back;
					}
				}
				$stuck = self::pages_back( $moved );
				return self::failed( 'No pude guardar ' . self::option_word( $option ), $stuck, $left, array_keys( (array) $plan['publish'] ) );
			}
			$done[] = $option;
			// Lo que quedó guardado de verdad: con eso se sabe después si alguien lo cambió.
			$entry['after'][ $option ] = (string) get_option( $option );
		}
		$note = 'Se puede deshacer con action undo y este change_id.';
		if ( isset( $plan['changes']['permalink_structure'] ) ) {
			self::schedule_flush();
			if ( self::htaccess_blocked( (string) $plan['changes']['permalink_structure'][1] ) ) {
				$note .= ' ' . self::HTACCESS_NOTE;
			}
		}
		self::add( $entry );
		$out   = array( 'ok' => true, 'change_id' => $entry['id'], 'ajustes' => self::readable( self::current() ), 'nota' => $note );
		$pages = self::chosen_pages( $plan );
		if ( $pages ) {
			$out['paginas'] = $pages;
		}
		return $out;
	}

	/**
	 * La página que este cambio deja como principal o de entradas: si la publicó (y cómo estaba) o si ya estaba publicada.
	 * Caso real (IA Tools 1.0.105): la página elegida ya estaba publicada (alguien la publicó a mano); deshacer devolvió
	 * la portada pero no podía regresarla a borrador, y el Asistente le dijo a la persona que seguía sin publicar. Con
	 * esto el resultado dice en qué estado queda cada una y qué hace deshacer con ella.
	 */
	private static function chosen_pages( array $plan ) {
		$from      = $plan['from'];
		$to        = $plan['to'];
		$published = (array) ( $plan['publish'] ?? array() );
		$chosen    = array();
		$front     = 'page' === $to['show_on_front'] ? (int) $to['page_on_front'] : 0;
		if ( $front > 0 && ( $to['page_on_front'] !== $from['page_on_front'] || $to['show_on_front'] !== $from['show_on_front'] || isset( $published[ $front ] ) ) ) {
			$chosen[ $front ] = 'la página principal';
		}
		$posts = (int) $to['page_for_posts'];
		if ( $posts > 0 && ! isset( $chosen[ $posts ] ) && ( $to['page_for_posts'] !== $from['page_for_posts'] || isset( $published[ $posts ] ) ) ) {
			$chosen[ $posts ] = 'la página de las entradas';
		}
		$back = array( 'draft' => 'vuelve a borrador', 'pending' => 'vuelve a pendiente de revisión', 'future' => 'vuelve a estar programada para su fecha (si para entonces esa fecha ya pasó, se queda publicada)', 'private' => 'vuelve a ser privada' );
		$out  = array();
		foreach ( $chosen as $id => $what ) {
			$page = get_post( $id );
			if ( ! $page ) {
				continue;
			}
			$now  = (string) $page->post_status;
			$row  = array( 'page_id' => (int) $id, 'titulo' => self::clip( self::title( $page ) ), 'como' => $what, 'estado' => self::STATUS_WORDS[ $now ] ?? $now, 'publicada_por_este_cambio' => isset( $published[ $id ] ) );
			if ( isset( $published[ $id ] ) ) {
				$was         = (string) $published[ $id ];
				$row['antes'] = self::STATUS_WORDS[ $was ] ?? $was;
				$row['nota']  = 'La publiqué con este cambio (antes estaba ' . $row['antes'] . '): ya la puede ver cualquiera. Si se deshace, ' . ( $back[ $was ] ?? 'vuelve a como estaba' ) . '.';
			} elseif ( 'publish' === $now ) {
				$row['nota'] = 'Esta página ya estaba publicada antes de este cambio: cualquiera la podía ver y sigue en vivo. Este cambio no la publicó, así que deshacer no la regresa a borrador.';
			}
			$out[] = $row;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	public static function undo_plan( array $input ) {
		$id    = substr( trim( (string) ( is_scalar( $input['change_id'] ?? '' ) ? ( $input['change_id'] ?? '' ) : '' ) ), 0, 32 );
		$entry = '' !== $id ? self::get( $id ) : self::last_change( (int) get_current_user_id() );
		if ( ! $entry ) {
			return self::error( 'no_change', '' !== $id ? 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' : 'No encontré ningún cambio tuyo de los ajustes del sitio para deshacer.' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$from    = self::current();
		$to      = $from;
		$changed = array();
		foreach ( (array) $entry['after'] as $option => $value ) {
			if ( ! in_array( $option, self::OPTIONS, true ) || ! array_key_exists( $option, (array) $entry['before'] ) ) {
				continue;
			}
			if ( (string) $from[ $option ] !== (string) $value ) {
				$changed[] = self::option_word( $option );
			}
			$before        = $entry['before'][ $option ];
			$to[ $option ] = is_array( $before ) && empty( $before['exists'] ) ? self::fallback( $option ) : (string) ( is_array( $before ) ? $before['value'] : $before );
		}
		// Las páginas que publicó ese cambio vuelven a su estado si siguen publicadas; si alguien las cambió, no se pisa.
		$unpublish = array();
		foreach ( (array) ( $entry['published'] ?? array() ) as $pair ) {
			$page = is_array( $pair ) ? get_post( (int) $pair[0] ) : null;
			if ( ! $page || 'trash' === (string) $page->post_status ) {
				continue;
			}
			if ( 'publish' !== (string) $page->post_status ) {
				$changed[] = 'la página «' . self::clip( self::title( $page ) ) . '»';
				continue;
			}
			$unpublish[ (int) $page->ID ] = (string) $pair[1];
		}
		if ( $changed ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( array_unique( $changed ) ) . ': no lo deshago para no borrar ese cambio.', 409 );
		}
		// La página que volvería a ser la principal o la de entradas tiene que seguir existiendo, fuera de la papelera.
		$need = array();
		if ( 'page' === $to['show_on_front'] && (int) $to['page_on_front'] > 0 && ( $to['page_on_front'] !== $from['page_on_front'] || $to['show_on_front'] !== $from['show_on_front'] ) ) {
			$need['la página principal'] = (int) $to['page_on_front'];
		}
		if ( (int) $to['page_for_posts'] > 0 && $to['page_for_posts'] !== $from['page_for_posts'] ) {
			$need['la página de las entradas'] = (int) $to['page_for_posts'];
		}
		foreach ( $need as $what => $id ) {
			$page = get_post( $id );
			if ( ! $page || 'page' !== (string) $page->post_type ) {
				return self::error( 'undo_missing_page', 'No puedo deshacerlo: la página que era ' . $what . ' ya no existe. Dime cuál página quieres y la pongo.', 409 );
			}
			if ( 'trash' === (string) $page->post_status ) {
				return self::error( 'undo_trashed_page', 'No puedo deshacerlo: «' . self::clip( self::title( $page ) ) . '», que era ' . $what . ', está en la papelera. Si la sacas de la papelera lo deshago, o dime qué otra página quieres.', 409 );
			}
		}
		return array( 'entry' => $entry, 'from' => $from, 'to' => $to, 'unpublish' => $unpublish );
	}

	private static function apply_undo( array $plan ) {
		$entry   = $plan['entry'];
		$options = array();
		foreach ( array_reverse( array_keys( (array) $entry['after'] ) ) as $option ) {
			if ( in_array( $option, self::OPTIONS, true ) && array_key_exists( $option, (array) $entry['before'] ) ) {
				$options[] = $option;
			}
		}
		$pages = array_keys( (array) $plan['unpublish'] );
		// Primero los ajustes y después las páginas: la portada nunca apunta a un borrador. Si algo falla, lo hecho se
		// regresa (los ajustes nuevos otra vez y las páginas publicadas otra vez), comprobando cada reversión.
		$restored = array();
		foreach ( $options as $option ) {
			$ok         = self::restore( $option, $entry['before'][ $option ] );
			$restored[] = $option; // Aunque falle: pudo quedar a medias, y se vuelve a poner el valor nuevo.
			if ( ! $ok ) {
				return self::failed( 'No pude regresar ' . self::option_word( $option ) . ' a como estaba', array(), self::options_again( $entry, $restored ), $pages, true );
			}
		}
		$moved = array();
		$rows  = array();
		foreach ( $plan['unpublish'] as $id => $status ) {
			$id   = (int) $id;
			$ok   = self::set_status( $id, (string) $status );
			$page = get_post( $id );
			$now  = $page ? (string) $page->post_status : '';
			if ( ! $ok ) {
				if ( $page && 'publish' !== $now ) {
					$moved[ $id ] = 'publish'; // WordPress pudo guardarlo y fallar después: también se regresa.
				}
				$stuck = self::pages_back( $moved );
				$left  = self::options_again( $entry, $restored );
				$words = array( 'draft' => 'a borrador', 'pending' => 'a pendiente de revisión', 'future' => 'a programada', 'private' => 'a ser privada' );
				return self::failed( 'No pude regresar «' . self::clip( self::page_title( $id ) ) . '» ' . ( $words[ $status ] ?? 'a como estaba' ), $stuck, $left, $pages, true );
			}
			$moved[ $id ] = 'publish';
			$row          = array( 'page_id' => $id, 'titulo' => self::clip( self::page_title( $id ) ), 'antes' => self::STATUS_WORDS['publish'], 'estado' => self::STATUS_WORDS[ $now ] ?? $now );
			if ( 'future' === (string) $status && 'publish' === $now ) {
				$row['nota'] = 'Ya le tocaba publicarse: su fecha programada ya pasó, así que se queda publicada.';
			}
			$rows[] = $row;
		}
		if ( array_key_exists( 'permalink_structure', (array) $entry['after'] ) ) {
			self::schedule_flush();
		}
		self::mark_undone( (string) $entry['id'] );
		$out = array( 'ok' => true, 'ajustes' => self::readable( self::current() ) );
		if ( $rows ) {
			$out['paginas'] = $rows;
		}
		return $out;
	}

	/** Regresa cada página a su estado (`id => estado`); devuelve las que no volvieron. */
	private static function pages_back( array $moved ) {
		$stuck = array();
		foreach ( array_reverse( $moved, true ) as $id => $status ) {
			if ( ! self::set_status( (int) $id, (string) $status ) ) {
				$stuck[] = (int) $id;
			}
		}
		return $stuck;
	}

	/** Al fallar un deshacer: vuelve a poner el valor nuevo de los ajustes ya regresados; devuelve los que no volvieron. */
	private static function options_again( array $entry, array $restored ) {
		$left = array();
		foreach ( array_reverse( $restored ) as $option ) {
			if ( ! self::write( $option, $entry['after'][ $option ] ) ) {
				$left[] = $option;
			}
		}
		return $left;
	}

	/**
	 * La falla de un cambio o de un deshacer, con la verdad: si todo lo hecho se regresó, «no se hizo» (422, que el
	 * Asistente trata como no aplicado y deja repetir); si algo no se pudo regresar, qué quedó en qué estado y a qué
	 * apunta la página principal (500: el Asistente pide revisar antes de repetir).
	 *
	 * @param int[]    $stuck Páginas que no volvieron a su estado.
	 * @param string[] $left  Ajustes que no volvieron a su valor.
	 * @param int[]    $pages Las páginas del cambio, para decir cómo quedó cada una.
	 * @param bool     $undo  Es un deshacer (el cambio sigue sin deshacer).
	 */
	private static function failed( $what, array $stuck, array $left, array $pages, $undo = false ) {
		if ( ! $stuck && ! $left ) {
			$tail = $undo ? ' No cambié nada: ' . self::front_now() . ' y el cambio sigue sin deshacer; se puede volver a intentar.' : ' No cambié nada.';
			return self::error( $undo ? 'undo_failed' : 'apply_failed', $what . '.' . $tail, 422 );
		}
		$now = array();
		foreach ( array_unique( array_map( 'intval', $pages ) ) as $id ) {
			$page = get_post( $id );
			if ( $page ) {
				$now[] = '«' . self::clip( self::title( $page ) ) . '» está ' . ( self::STATUS_WORDS[ (string) $page->post_status ] ?? (string) $page->post_status );
			}
		}
		$now[] = self::front_now();
		$msg   = $what . ' y tampoco pude dejar todo como estaba. Así quedó tu sitio: ' . implode( '; ', $now ) . '.';
		if ( $left ) {
			$msg .= ' No pude regresar ' . self::join( array_unique( array_map( array( __CLASS__, 'option_word' ), $left ) ) ) . '.';
		}
		return self::error( $undo ? 'undo_partial' : 'apply_partial', $msg . ' Revísalo antes de volver a intentarlo.', 500 );
	}

	/** A qué apunta ahora la página principal, en llano. */
	private static function front_now() {
		$v = self::current();
		return 'page' === $v['show_on_front'] && (int) $v['page_on_front'] > 0 ? 'la página principal es «' . self::clip( self::page_title( (int) $v['page_on_front'] ) ) . '»' : 'la página principal muestra tus últimas entradas';
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta del Asistente, en llano.                                  */
	/* ------------------------------------------------------------------ */

	/** Por el filtro `digitalisimo_ai_assistant_card`: sólo la de esta herramienta. */
	public static function card_filter( $card, $name, $input ) {
		if ( self::NAME !== $name || is_array( $card ) ) {
			return $card;
		}
		$own = self::card( is_array( $input ) ? $input : array() );
		return is_array( $own ) ? $own : $card;
	}

	/** @return array|null `text`, `undo`, `ack`, `ack_label` y `details` (vacío), o null (la tarjeta genérica). */
	public static function card( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'undo' === $action ) {
			$plan = self::undo_plan( $input );
			if ( is_wp_error( $plan ) ) {
				return null;
			}
			$says = self::sentences( $plan['from'], $plan['to'], array(), $plan['unpublish'] );
			$card = array( 'text' => 'Voy a dejar los ajustes de tu sitio como estaban antes de mi cambio. ' . implode( ' ', $says['lines'] ), 'undo' => false, 'details' => array() );
			return $says['ack'] ? $card + array( 'ack' => true, 'ack_label' => $says['ack'] ) : $card + array( 'ack' => false );
		}
		if ( 'update' !== $action ) {
			return null;
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['nothing'] ) ) {
			return array( 'text' => $plan['nothing'], 'undo' => false, 'ack' => false, 'details' => array() );
		}
		$says = self::sentences( $plan['from'], $plan['to'], $plan['publish'] );
		$card = array( 'text' => implode( ' ', $says['lines'] ), 'undo' => true, 'details' => array() );
		return $says['ack'] ? $card + array( 'ack' => true, 'ack_label' => $says['ack'] ) : $card + array( 'ack' => false );
	}

	/** Una frase por ajuste que cambia («La página principal de x.com va a ser «A» (antes: «B»).») y la casilla, si va. */
	private static function sentences( array $from, array $to, array $publish = array(), array $unpublish = array() ) {
		$site  = self::site();
		$lines = array();
		$ack   = '';
		$front = function ( $v ) {
			return 'page' === $v['show_on_front'] && (int) $v['page_on_front'] > 0 ? (int) $v['page_on_front'] : 0;
		};
		$f0 = $front( $from );
		$f1 = $front( $to );
		// «Portada nueva» está en borrador: la voy a publicar y poner como página principal de x (antes: «Inicio»).
		$draft = function ( $id ) use ( $publish ) {
			if ( ! isset( $publish[ $id ] ) ) {
				return '';
			}
			if ( 'private' === $publish[ $id ] ) {
				return '«' . self::clip( self::page_title( $id ) ) . '» es privada (sólo la ve quien entra al escritorio): la voy a hacer pública, así que cualquiera la va a poder ver, y poner como ';
			}
			$words = array( 'draft' => 'está en borrador', 'pending' => 'está pendiente de revisión', 'future' => 'está programada para más adelante' );
			return '«' . self::clip( self::page_title( $id ) ) . '» ' . ( $words[ $publish[ $id ] ] ?? 'no está publicada' ) . ': la voy a publicar y poner como ';
		};
		if ( $f0 !== $f1 || ( $f1 && isset( $publish[ $f1 ] ) ) ) {
			$before = $f0 ? '«' . self::clip( self::page_title( $f0 ) ) . '»' : 'tus últimas entradas';
			$tail   = $f0 !== $f1 ? ' (antes: ' . $before . ').' : '.';
			if ( $f1 && isset( $publish[ $f1 ] ) ) {
				$lines[] = $draft( $f1 ) . 'página principal de ' . $site . $tail;
			} else {
				$lines[] = $f1 ? 'La página principal de ' . $site . ' va a ser «' . self::clip( self::page_title( $f1 ) ) . '»' . $tail : 'La página principal de ' . $site . ' va a mostrar tus últimas entradas' . $tail;
			}
		}
		$p0 = (int) $from['page_for_posts'];
		$p1 = (int) $to['page_for_posts'];
		if ( $p0 !== $p1 || ( $p1 && isset( $publish[ $p1 ] ) ) ) {
			$tail = $p0 !== $p1 ? ' (antes: ' . ( $p0 ? 'en «' . self::clip( self::page_title( $p0 ) ) . '»' : 'no tenían una página propia' ) . ').' : '.';
			if ( $p1 && isset( $publish[ $p1 ] ) ) {
				$lines[] = $draft( $p1 ) . 'la página donde se ven tus entradas' . $tail;
			} else {
				$lines[] = $p1 ? 'Tus entradas se van a ver en la página «' . self::clip( self::page_title( $p1 ) ) . '»' . $tail : 'Tus entradas ya no van a tener una página propia (antes: «' . self::clip( self::page_title( $p0 ) ) . '»).';
			}
		}
		if ( (string) $from['posts_per_page'] !== (string) $to['posts_per_page'] ) {
			$lines[] = 'En cada página de entradas se van a ver ' . (int) $to['posts_per_page'] . ' (antes: ' . (int) $from['posts_per_page'] . ').';
		}
		if ( (string) $from['blogname'] !== (string) $to['blogname'] ) {
			$lines[] = 'El nombre de tu sitio va a ser «' . self::clip( self::shown( $to['blogname'] ) ) . '» (antes: ' . ( '' !== (string) $from['blogname'] ? '«' . self::clip( self::shown( $from['blogname'] ) ) . '»' : 'no tenía' ) . ').';
		}
		if ( (string) $from['blogdescription'] !== (string) $to['blogdescription'] ) {
			$lines[] = '' !== (string) $to['blogdescription'] ? 'La descripción corta de tu sitio va a ser «' . self::clip( self::shown( $to['blogdescription'] ) ) . '» (antes: ' . ( '' !== (string) $from['blogdescription'] ? '«' . self::clip( self::shown( $from['blogdescription'] ) ) . '»' : 'no tenía' ) . ').' : 'Tu sitio se va a quedar sin descripción corta (antes: «' . self::clip( self::shown( $from['blogdescription'] ) ) . '»).';
		}
		if ( (string) $from['timezone_string'] !== (string) $to['timezone_string'] ) {
			$lines[] = 'Tu sitio va a usar ' . self::zone_phrase( $to['timezone_string'] ) . ' (antes: ' . self::zone_phrase( $from['timezone_string'] ) . ').';
		}
		if ( (string) $from['date_format'] !== (string) $to['date_format'] ) {
			$lines[] = 'Las fechas se van a ver así: ' . self::example( $to['date_format'] ) . ' (antes: ' . self::example( $from['date_format'] ) . ').';
		}
		if ( (string) $from['time_format'] !== (string) $to['time_format'] ) {
			$lines[] = 'Las horas se van a ver así: ' . self::example( $to['time_format'] ) . ' (antes: ' . self::example( $from['time_format'] ) . ').';
		}
		if ( (string) $from['start_of_week'] !== (string) $to['start_of_week'] ) {
			$lines[] = 'La semana de tus calendarios va a empezar el ' . ( self::DAYS_WORDS[ (int) $to['start_of_week'] ] ?? 'lunes' ) . ' (antes: el ' . ( self::DAYS_WORDS[ (int) $from['start_of_week'] ] ?? 'lunes' ) . ').';
		}
		if ( ( '0' === (string) $from['blog_public'] ) !== ( '0' === (string) $to['blog_public'] ) ) {
			if ( '0' === (string) $to['blog_public'] ) {
				$lines[] = 'Voy a ocultar ' . $site . ' de Google y de los demás buscadores. ¡Ojo! Tu sitio va a dejar de salir en las búsquedas y vas a perder las visitas que te llegan de Google; volver a salir puede tardar semanas.';
				$ack     = 'Sí, entiendo que mi sitio va a dejar de salir en Google.';
			} else {
				$lines[] = 'Google y los demás buscadores van a poder ver ' . $site . ' otra vez (antes: estaba oculto para ellos).';
			}
		}
		if ( (string) $from['permalink_structure'] !== (string) $to['permalink_structure'] ) {
			$lines[] = 'Las direcciones de tus entradas se van a ver así: ' . self::link_example( $to['permalink_structure'] ) . ' (antes: ' . self::link_example( $from['permalink_structure'] ) . '). ¡Ojo! Cambian las direcciones de todas tus entradas: los enlaces que ya compartiste o que tiene guardados Google pueden dejar de llevar a ellas, y Google tarda en acomodarse.';
			if ( self::htaccess_blocked( (string) $to['permalink_structure'] ) ) {
				$lines[] = self::HTACCESS_NOTE;
			}
			$ack     = '' !== $ack ? 'Sí, entiendo que mi sitio va a dejar de salir en Google y que cambian sus direcciones.' : 'Sí, entiendo que cambian las direcciones de mis entradas.';
		}
		// Al deshacer, las páginas que publicó ese cambio vuelven a como estaban.
		foreach ( $unpublish as $id => $status ) {
			$page = get_post( (int) $id );
			if ( 'future' === $status && $page && self::due( $page ) ) {
				$lines[] = '«' . self::clip( self::page_title( (int) $id ) ) . '» se queda publicada: ya le tocaba publicarse, su fecha programada ya pasó.';
				continue;
			}
			$words   = array( 'draft' => 'a borrador', 'pending' => 'a pendiente de revisión', 'future' => 'a programada', 'private' => 'a ser privada' );
			$lines[] = '«' . self::clip( self::page_title( (int) $id ) ) . '» va a volver ' . ( $words[ $status ] ?? 'a como estaba' ) . '.';
		}
		return array( 'lines' => $lines, 'ack' => $ack );
	}

	/* ------------------------------------------------------------------ */
	/* Páginas, zonas, formatos.                                            */
	/* ------------------------------------------------------------------ */

	/** La página por su número o por su título (exacta primero; si no, parecida); varias, el error que pide cuál. */
	private static function find_page( array $input, $key, $what ) {
		$id = (int) ( $input[ $key . '_id' ] ?? 0 );
		if ( $id > 0 ) {
			$page = get_post( $id );
			if ( ! $page || 'page' !== (string) $page->post_type || ! in_array( (string) $page->post_status, array_merge( self::STATUSES, array( 'trash' ) ), true ) ) {
				return self::error( 'not_found', 'No encontré esa página en tu sitio para ' . $what . '.' );
			}
			return self::usable( $page, $what );
		}
		$title = self::clean( $input[ $key ] ?? '' );
		if ( '' === $title ) {
			return self::error( 'missing_page', 'Falta el título de ' . $what . '.' );
		}
		$found = self::pages_like( $title );
		$list  = $found['exact'] ? $found['exact'] : $found['like'];
		if ( 1 === count( $list ) ) {
			return self::usable( $list[0], $what );
		}
		if ( ! $list ) {
			$trashed = self::pages_like( $title, array( 'trash' ) );
			if ( $trashed['exact'] || $trashed['like'] ) {
				$page = $trashed['exact'] ? $trashed['exact'][0] : $trashed['like'][0];
				return self::usable( $page, $what );
			}
			return self::error( 'not_found', 'No encontré ninguna página que se llame «' . self::clip( $title ) . '» para ' . $what . '.' );
		}
		$names = array();
		foreach ( array_slice( $list, 0, 6 ) as $page ) {
			$names[] = '«' . self::clip( self::title( $page ) ) . '» (' . ( self::STATUS_WORDS[ $page->post_status ] ?? $page->post_status ) . ( ! empty( $page->post_date ) ? ', del ' . self::date( $page->post_date ) : '' ) . ')';
		}
		return self::error( 'ambiguous_page', 'Hay ' . count( $list ) . ' páginas que coinciden con «' . self::clip( $title ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	/** Una página en la papelera no sirve como principal ni de entradas (las privadas se publican, con aviso). */
	private static function usable( $page, $what ) {
		$name = '«' . self::clip( self::title( $page ) ) . '»';
		if ( 'trash' === (string) $page->post_status ) {
			return self::error( 'trashed_page', $name . ' está en la papelera, así que no puede ser ' . $what . '. Si la sacas de la papelera la pongo, o dime qué otra página quieres.' );
		}
		return $page;
	}

	/** @return array{exact:WP_Post[],like:WP_Post[]} */
	private static function pages_like( $title, $statuses = null ) {
		$key  = self::norm( $title );
		$base = array( 'post_type' => 'page', 'post_status' => null === $statuses ? self::STATUSES : $statuses, 'posts_per_page' => 50, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		$keep = function ( $posts, $exact ) use ( $key ) {
			$out = array();
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) || 'page' !== (string) ( $post->post_type ?? '' ) ) {
					continue;
				}
				$have = self::norm( self::title( $post ) );
				if ( $exact ? $have === $key : ( '' !== $have && false !== strpos( $have, $key ) ) ) {
					$out[ (int) $post->ID ] = $post;
				}
			}
			return array_values( $out );
		};
		$exact = $keep( get_posts( $base + array( 'title' => $title ) ), true );
		if ( $exact ) {
			return array( 'exact' => $exact, 'like' => array() );
		}
		return array( 'exact' => array(), 'like' => $keep( get_posts( $base + array( 's' => $title, 'search_columns' => array( 'post_title' ) ) ), false ) );
	}

	/** La zona tal como la conoce PHP (America/Mexico_City); nunca una diferencia fija ni un nombre inventado. */
	private static function zone( $wanted ) {
		$wanted = trim( (string) $wanted );
		$all    = timezone_identifiers_list();
		if ( in_array( $wanted, $all, true ) ) {
			return $wanted;
		}
		foreach ( $all as $zone ) {
			if ( 0 === strcasecmp( $zone, $wanted ) ) {
				return $zone;
			}
		}
		$key = self::norm( $wanted );
		foreach ( self::ZONES as $zone => $name ) {
			if ( self::norm( $name ) === $key && in_array( $zone, $all, true ) ) {
				return $zone;
			}
		}
		return self::error( 'timezone', 'No conozco la zona horaria «' . self::clip( $wanted ) . '». Dime la ciudad de la que quieres la hora (por ejemplo, Ciudad de México o Monterrey).' );
	}

	private static function zone_phrase( $zone ) {
		$zone = (string) $zone;
		if ( '' === $zone ) {
			return 'la diferencia de horas que tenía puesta a mano';
		}
		if ( 'UTC' === $zone ) {
			return 'la hora universal';
		}
		$parts = explode( '/', $zone );
		return 'la hora de ' . ( self::ZONES[ $zone ] ?? str_replace( '_', ' ', (string) end( $parts ) ) );
	}

	private static function weekday( $value ) {
		if ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^\d$/', $value ) ) ) {
			$day = (int) $value;
			return $day >= 0 && $day <= 6 ? $day : null;
		}
		$key = self::norm( (string) $value );
		foreach ( self::DAYS_WORDS as $i => $word ) {
			if ( self::norm( $word ) === $key ) {
				return $i;
			}
		}
		return null;
	}

	/** Cómo se ve hoy con ese formato. */
	private static function example( $format ) {
		$format = (string) $format;
		if ( '' === $format ) {
			return 'como venía de fábrica';
		}
		$text = function_exists( 'wp_date' ) ? wp_date( $format ) : date_i18n( $format );
		return '' !== (string) $text ? (string) $text : $format;
	}

	/** Un ejemplo de dirección de una entrada con esa forma («noticias-ejemplo.com/nombre-de-la-entrada/»). */
	private static function link_example( $structure ) {
		$base = self::site();
		if ( '' === (string) $structure ) {
			return $base . '/?p=123';
		}
		$map = array( '%year%' => gmdate( 'Y' ), '%monthnum%' => gmdate( 'm' ), '%day%' => gmdate( 'd' ), '%hour%' => gmdate( 'H' ), '%minute%' => gmdate( 'i' ), '%second%' => gmdate( 's' ), '%postname%' => 'nombre-de-la-entrada', '%post_id%' => '123', '%category%' => 'categoria', '%author%' => 'autor' );
		return $base . strtr( (string) $structure, $map );
	}

	/** El nombre del sitio como lo escribe la persona: su dominio, sin «https://» ni «www.». */
	private static function site() {
		$url  = home_url( '/' );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$host = (string) preg_replace( '/^www\./i', '', $host );
		return '' !== $host ? $host . $path : 'tu sitio';
	}

	/* ------------------------------------------------------------------ */
	/* Leer y escribir las opciones de la lista.                            */
	/* ------------------------------------------------------------------ */

	/** Todos los ajustes de la lista, como texto. */
	private static function current() {
		$out = array();
		foreach ( self::OPTIONS as $option ) {
			$value          = get_option( $option, self::fallback( $option ) );
			$out[ $option ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $out;
	}

	/** Lo que vale un ajuste que no está guardado (como lo lee WordPress). */
	private static function fallback( $option ) {
		$defaults = array( 'show_on_front' => 'posts', 'page_on_front' => '0', 'page_for_posts' => '0', 'posts_per_page' => '10', 'blog_public' => '1', 'start_of_week' => '1' );
		return $defaults[ $option ] ?? '';
	}

	/** El valor exacto guardado, y si existía, para devolverlo tal cual al deshacer. */
	private static function raw( $option ) {
		$missing = "\0digitalisimo-missing\0";
		$value   = get_option( $option, $missing );
		if ( $missing === $value ) {
			return array( 'exists' => false, 'value' => null );
		}
		return array( 'exists' => true, 'value' => $value );
	}

	private static function write( $option, $value ) {
		if ( ! in_array( $option, self::OPTIONS, true ) ) {
			return false;
		}
		if ( 'permalink_structure' === $option ) {
			global $wp_rewrite;
			if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'set_permalink_structure' ) ) {
				$wp_rewrite->set_permalink_structure( (string) $value );
				return (string) get_option( $option ) === self::stored( $option, $value );
			}
		}
		update_option( $option, $value );
		return (string) get_option( $option ) === self::stored( $option, $value );
	}

	/** El valor como lo guarda WordPress (sanitize_option), para comparar con lo que ya hay. */
	private static function stored( $option, $value ) {
		if ( function_exists( 'sanitize_option' ) ) {
			$clean = sanitize_option( $option, $value );
			return is_scalar( $clean ) ? (string) $clean : (string) $value;
		}
		return (string) $value;
	}

	/** Regresa un ajuste a su valor de antes; true si quedó así. */
	private static function restore( $option, $before ) {
		if ( ! in_array( $option, self::OPTIONS, true ) ) {
			return false;
		}
		if ( is_array( $before ) && empty( $before['exists'] ) ) {
			if ( function_exists( 'delete_option' ) ) {
				delete_option( $option );
			}
			return false === get_option( $option, false );
		}
		$value = is_array( $before ) ? $before['value'] : $before;
		if ( 'permalink_structure' === $option ) {
			global $wp_rewrite;
			if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'set_permalink_structure' ) ) {
				$wp_rewrite->set_permalink_structure( (string) $value );
				return (string) get_option( $option ) === self::stored( $option, $value );
			}
		}
		update_option( $option, $value );
		return (string) get_option( $option ) === self::stored( $option, $value );
	}

	/**
	 * La forma de las direcciones a guardar: una de las cinco o una a medida que WordPress aceptaría (que empiece con
	 * «/», sólo letras, números, guiones y etiquetas del núcleo, y con %postname% o %post_id%). Como la pantalla de
	 * Enlaces permanentes: sin reescritura de direcciones en el servidor, con /index.php delante.
	 */
	private static function structure( $want ) {
		$want = trim( (string) $want );
		if ( array_key_exists( $want, self::PERMALINKS ) ) {
			$structure = self::PERMALINKS[ $want ];
		} else {
			$structure = (string) preg_replace( '#/+#', '/', '/' . str_replace( '#', '', $want ) );
			$tags      = array();
			preg_match_all( '/%[^%\/]*%/', $structure, $tags );
			$rest = (string) preg_replace( '/%[^%\/]*%/', '', $structure );
			if ( preg_match( '#^/(wp-json|wp-admin|wp-content|wp-includes)(/|$)#i', $structure ) ) {
				return self::error( 'permalinks', 'Esa forma de direcciones no sirve: no puede empezar con una carpeta del propio WordPress (wp-json, wp-admin, wp-content o wp-includes), porque taparía partes del sitio.' );
			}
			if ( strlen( $structure ) > 100 || ! preg_match( '#^[a-z0-9_/%.-]+$#i', $structure ) || array_diff( $tags[0], self::TAGS ) || false !== strpos( $rest, '%' ) || ! array_intersect( $tags[0], array( '%postname%', '%post_id%' ) ) ) {
				return self::error( 'permalinks', 'Esa forma de direcciones no sirve: tiene que llevar el nombre de la entrada (%postname%) o su número (%post_id%), y sólo etiquetas de WordPress como %year%, %monthnum%, %day%, %category% o %author%. También puedo poner post_name, day_name, month_name, numeric o plain.' );
			}
		}
		if ( '' !== $structure && ! self::url_rewrite() ) {
			$structure = '/index.php' . preg_replace( '#^/?index\.php#', '', $structure );
		}
		return $structure;
	}

	/** Las funciones del escritorio para las reglas de direcciones y .htaccess (por REST o en el frente no están cargadas). */
	private static function admin_functions() {
		if ( defined( 'ABSPATH' ) ) {
			foreach ( array( 'misc.php' => 'got_url_rewrite', 'file.php' => 'get_home_path' ) as $file => $function ) {
				if ( ! function_exists( $function ) && file_exists( ABSPATH . 'wp-admin/includes/' . $file ) ) {
					require_once ABSPATH . 'wp-admin/includes/' . $file;
				}
			}
		}
	}

	private static function url_rewrite() {
		self::admin_functions();
		return ! function_exists( 'got_url_rewrite' ) || got_url_rewrite();
	}

	/**
	 * ¿Apache, sin permiso para escribir .htaccess y sin las reglas de WordPress en él? Entonces las direcciones nuevas
	 * no abrirían y se dice en llano. Con otra forma de servidor (nginx) las reglas no van en .htaccess.
	 */
	private static function htaccess_blocked( $structure ) {
		if ( '' === (string) $structure || 0 === strpos( (string) $structure, '/index.php' ) ) {
			return false;
		}
		// En un subsitio de una red, el .htaccess es el de la red y ya trae sus reglas: no hay nada que avisar.
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site() ) {
			return false;
		}
		self::admin_functions();
		if ( ! function_exists( 'got_mod_rewrite' ) || ! function_exists( 'get_home_path' ) || ! got_mod_rewrite() ) {
			return false;
		}
		$home = (string) get_home_path();
		$file = $home . '.htaccess';
		$have = file_exists( $file );
		if ( ( ! $have && is_writable( $home ) ) || ( $have && is_writable( $file ) ) ) {
			return false;
		}
		return ! ( $have && false !== strpos( (string) file_get_contents( $file ), '# BEGIN WordPress' ) );
	}

	/**
	 * Las reglas se regeneran en la SIGUIENTE petición, como el núcleo al volver a la pantalla de Enlaces permanentes:
	 * en ésta (REST) no están registradas las de categorías ni las de tipos propios y se guardarían sin ellas. Al
	 * terminar esta petición se borran las guardadas (WordPress las rehace solo si hiciera falta) y queda la marca.
	 */
	private static function schedule_flush() {
		update_option( self::FLUSH, time(), true );
		add_action( 'shutdown', array( __CLASS__, 'drop_rules' ) );
	}

	public static function drop_rules() {
		delete_option( 'rewrite_rules' );
	}

	/** En `wp_loaded` de la petición siguiente (escritorio o frente): todo registrado, se regeneran con .htaccess. */
	public static function maybe_flush() {
		if ( ! get_option( self::FLUSH ) ) {
			return;
		}
		delete_option( self::FLUSH );
		self::admin_functions();
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules( true );
		}
	}

	/** Publica una página o la regresa a su estado (programada: con su fecha). */
	private static function set_status( $id, $status ) {
		$page = get_post( (int) $id );
		if ( ! $page ) {
			return false;
		}
		if ( 'publish' === $status && 'future' === (string) $page->post_status && function_exists( 'wp_publish_post' ) ) {
			wp_publish_post( (int) $id );
		} else {
			$done = wp_update_post( array( 'ID' => (int) $id, 'post_status' => (string) $status ), true );
			if ( is_wp_error( $done ) || ! $done ) {
				return false;
			}
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
		$page = get_post( (int) $id );
		if ( ! $page ) {
			return false;
		}
		// Regresar a programada una cuya fecha ya pasó: WordPress la publica, como haría a su hora. Ya le tocaba: vale.
		if ( 'future' === (string) $status && 'publish' === (string) $page->post_status && self::due( $page ) ) {
			return true;
		}
		// Quedó como se pidió, también al regresarla (un filtro o una plantilla inválida pueden impedirlo).
		return (string) $status === (string) $page->post_status;
	}

	/** ¿Su fecha ya llegó? (WordPress publica en vez de programar lo que falta menos de un minuto para salir.) */
	private static function due( $page ) {
		$gmt  = (string) ( $page->post_date_gmt ?? '' );
		$time = '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ? strtotime( $gmt . ' UTC' ) : ( function_exists( 'get_gmt_from_date' ) ? strtotime( get_gmt_from_date( (string) ( $page->post_date ?? '' ) ) . ' UTC' ) : false );
		return $time && $time - time() < ( defined( 'MINUTE_IN_SECONDS' ) ? MINUTE_IN_SECONDS : 60 );
	}

	/* ------------------------------------------------------------------ */
	/* Registro de cambios.                                                 */
	/* ------------------------------------------------------------------ */

	public static function entries() {
		$rows   = get_option( self::CHANGES, array() );
		$cutoff = time() - self::DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				is_array( $rows ) ? $rows : array(),
				function ( $row ) use ( $cutoff ) {
					return is_array( $row ) && isset( $row['id'], $row['before'], $row['after'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
				}
			)
		);
	}

	public static function get( $id ) {
		foreach ( self::entries() as $row ) {
			if ( hash_equals( (string) $row['id'], (string) $id ) ) {
				return $row;
			}
		}
		return null;
	}

	public static function last_change( $user ) {
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (int) $row['user'] === (int) $user && empty( $row['undone'] ) ) {
				return $row;
			}
		}
		return null;
	}

	private static function add( array $entry ) {
		$rows   = self::entries();
		$rows[] = $entry;
		update_option( self::CHANGES, array_slice( $rows, - self::MAX ), false );
	}

	private static function mark_undone( $id ) {
		$rows = self::entries();
		foreach ( $rows as $i => $row ) {
			if ( (string) $row['id'] === (string) $id ) {
				$rows[ $i ]['undone'] = time();
			}
		}
		update_option( self::CHANGES, $rows, false );
	}

	private static function new_id() {
		return function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : substr( md5( uniqid( '', true ) ), 0, 16 );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	/** @param bool $setting El impedimento es un ajuste (la red), no un permiso que le falte a la persona. */
	private static function error( $code, $message, $status = 400, $setting = false ) {
		$data = array( 'status' => (int) $status );
		if ( $setting ) {
			$data['digitalisimo_setting'] = true;
		}
		return new WP_Error( self::ERR . $code, $message, $data );
	}

	private static function option_word( $option ) {
		$words = array( 'show_on_front' => 'la página principal', 'page_on_front' => 'la página principal', 'page_for_posts' => 'la página de las entradas', 'posts_per_page' => 'cuántas entradas se ven por página', 'blogname' => 'el nombre del sitio', 'blogdescription' => 'la descripción corta', 'timezone_string' => 'la zona horaria', 'date_format' => 'el formato de fecha', 'time_format' => 'el formato de hora', 'start_of_week' => 'el primer día de la semana', 'blog_public' => 'si los buscadores ven el sitio', 'permalink_structure' => 'la forma de las direcciones' );
		return $words[ $option ] ?? 'un ajuste';
	}

	/** Un texto guardado con entidades («&amp;»), como lo lee la persona. */
	private static function shown( $text ) {
		return html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	private static function page_title( $id ) {
		$page = get_post( (int) $id );
		return $page ? self::title( $page ) : 'una página que ya no existe';
	}

	private static function title( $post ) {
		return $post ? trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) : '';
	}

	private static function date( $mysql ) {
		$time = strtotime( (string) $mysql );
		return $time ? gmdate( 'd/m/Y', $time ) : '';
	}

	/** Lo que escribió la persona, sin comillas alrededor ni espacios de más. */
	private static function clean( $text ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, 200 );
	}

	/** Un texto para guardar (nombre, descripción): sin etiquetas ni saltos. */
	private static function text( $text, $max ) {
		$text = is_scalar( $text ) ? sanitize_text_field( wp_strip_all_tags( (string) $text ) ) : '';
		return Digitalisimo_AI_Assistant_Tools::clip( $text, (int) $max );
	}

	public static function norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '«', '»', '“', '”', '"', "'", '‘', '’' ), '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function clip( $text ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), 80 );
	}

	private static function join( array $parts ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}
}
