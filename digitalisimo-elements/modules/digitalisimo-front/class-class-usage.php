<?php
namespace Digitalisimo\Elements\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Uso de las clases globales con memoria y tiempo acotados (`GET /elementor/v1/global-classes/usage`).
 *
 * El editor pide esa ruta al abrirse y cada vez que la ventana recupera el foco, y la reintenta tres veces si falla.
 * El núcleo la contesta cargando en una sola petición TODOS los documentos publicados del sitio como objetos del
 * constructor (documento, entrada y todos sus metadatos en la caché de objetos, y una instancia por elemento): la
 * memoria crece con el número de documentos y nada se suelta. Con miles de documentos agota la memoria de PHP.
 *
 * Aquí se contesta lo mismo, con la misma forma (`{ data: { claseId: [ { pageId, title, type, total, elements } ] },
 * meta: [] }`), sin tocar el núcleo: `rest_dispatch_request` sustituye la respuesta después de que la ruta del núcleo
 * comprobó el permiso (`manage_options`) y los parámetros.
 *
 * - **Qué se lee:** sólo los documentos que el núcleo cuenta (publicados, hechos con el constructor, de `POST_TYPES`)
 *   y, de ellos, sólo los que tienen alguna propiedad `classes` y alguna cadena que empiece como las clases globales
 *   del sitio (la consulta lo filtra en la base de datos); el JSON se decodifica únicamente si nombra una clase
 *   global que existe. Todo se lee con consultas propias, por ventanas de ID descendente y en lotes acotados por
 *   tamaño: ni la caché de objetos ni el gestor de documentos se llenan. La memoria queda acotada por el documento
 *   más grande y por los topes del resultado, no por el número de documentos.
 * - **Resultado guardado:** una fila propia en la tabla de opciones (`RESULT`, sin carga automática, con caducidad en
 *   `UNTIL`), como un transitorio pero siempre en la base de datos: una caché de objetos que expulsa o no admite
 *   valores grandes no puede dejar el recuento a medias. Guardar o borrar un documento, cambiar su estado o sus
 *   metadatos del constructor lo anota (`MARK` + ID, una fila por documento) y la siguiente petición vuelve a leer
 *   sólo esos documentos (los que no den tiempo, en WP-Cron). Una clase nueva se busca sola en todo el sitio, con una
 *   consulta por ventana de documentos, sin recontar; un resultado con más de `REFRESH` segundos vuelve a contar todo
 *   el sitio, y mientras tanto los documentos anotados se siguen aplicando al resultado
 *   que se sirve. Una clase borrada deja de salir sin recontar nada. Desactivar el plugin invalida lo guardado.
 * - **Nunca un 200 con cambios sin aplicar:** la respuesta refleja todo lo anotado hasta que llegó la petición y
 *   todas las clases que existen; si no se pudo aplicar entero (no dio tiempo, otra petición escribe el resultado), se responde 503 y se sigue en WP-Cron.
 *   Una clase recién aplicada que saliera «sin uso» se podría borrar, y no se recupera.
 * - **Tope de tiempo:** cada petición trabaja como mucho `LIMITS['time']` segundos (20, y nunca más del 60 % del
 *   `max_execution_time`: el núcleo tardaba eso en los sitios medianos que sí contestaba, y aquí cabe mucho más sitio
 *   en ese tiempo), o `LIMITS['refresh']` para lo que puede esperar. Si el sitio no cabe, el recuento
 *   sigue donde se quedó: en la siguiente petición y en un evento de WP-Cron (`HOOK`), que sólo continúa un recuento
 *   empezado. Mientras no haya un resultado completo se responde 503 (el editor reintenta solo); nunca se responde un
 *   recuento a medias.
 * - **Tope de memoria:** el resultado lista como mucho `LIMITS['pairs']` pares clase-documento y `LIMITS['refs']`
 *   elementos, empezando por los documentos más nuevos. Lo que no cabe se suma por clase y sale como una sola fila
 *   («Título (y N documentos más)»): el total de cada clase no baja del real y ninguna clase usada parece libre. Un
 *   documento ya resumido que cambia se suma otra vez (cuenta de más hasta el siguiente recuento, a la hora). Con el
 *   resultado topado, el filtro «en esta página» del editor sólo ve los documentos listados.
 *
 * Diferencias con el núcleo, a propósito: los documentos salen del más nuevo al más antiguo por ID (el núcleo, por
 * fecha y con paginación por desplazamiento, que puede repetir o saltarse documentos); se cuenta el JSON guardado sin
 * instanciar los elementos (el núcleo descarta los elementos de un widget que ya no está registrado, y no aplica
 * `elementor/document/load/data` ni migra el documento al leerlo); y las consultas no pasan por `WP_Query` (un plugin
 * de idiomas que la filtre no limita el recuento al idioma en curso). Lo que no avisa de un cambio (un `UPDATE`
 * directo, `delete_post_meta_by_key()`, una petición que muere antes de anotar) se corrige en el recuento diario.
 *
 * Todo es por sitio: en una red, cada sitio tiene sus filas y su evento.
 */
final class Class_Usage {
	const ROUTE   = '/elementor/v1/global-classes/usage';
	const VERSION = 2;

	/**
	 * Filas propias en la tabla de opciones, sin carga automática y leídas siempre de la base de datos: el resultado,
	 * el recuento en curso, hasta cuándo vale el resultado (y se anotan cambios), cuándo avanzó el recuento en curso,
	 * el cerrojo y los documentos cambiados.
	 */
	const RESULT = 'digitalisimo_elements_class_usage';
	const STATE  = 'digitalisimo_elements_class_usage_scan';
	const UNTIL  = 'digitalisimo_elements_class_usage_until';
	const SCAN   = 'digitalisimo_elements_class_usage_scanning';
	const LOCK   = 'digitalisimo_elements_class_usage_lock';
	const SCAN_LOCK = 'digitalisimo_elements_class_usage_scan_lock';
	const FAILED = 'digitalisimo_elements_class_usage_failed';

	/** Opción del sitio (de la red, en una red): cambia al desactivar el plugin; un resultado de antes ya no vale. */
	const EPOCH = 'digitalisimo_elements_class_usage_epoch';
	const MARK   = 'digitalisimo_elements_class_usage_doc_';

	const HOOK    = 'digitalisimo_elements_class_usage_scan';
	const PENDING = 'digitalisimo_class_usage_pending';

	/** Clases sin contar que se buscan sueltas (más, o con un ID que no se puede buscar: recuento completo). */
	const NEW_MAX = 20;

	/** Segundos: vida del resultado, recuento completo de refresco, refresco si cambió un documento resumido, cron parado. */
	const KEEP        = 604800;
	const REFRESH     = 86400;
	const OLD_REFRESH = 3600;
	const STALL       = 60;

	/**
	 * Topes (filtro `digitalisimo_elements_class_usage_limits`): segundos por petición (y por tramo de WP-Cron) para lo
	 * que hace falta para contestar (el primer recuento, lo anotado, una clase nueva), segundos para lo que puede esperar
	 * (el recuento de refresco), documentos por ventana del recuento y de la búsqueda de una clase nueva, bytes de `_elementor_data` por lote, pares clase-documento y elementos listados, y cambios anotados que se
	 * leen por tanda.
	 */
	const LIMITS = array(
		'time'    => 20,
		'refresh' => 2,
		'window'  => 200,
		'search'  => 1000,
		'bytes'   => 2097152,
		'pairs'   => 20000,
		'refs'    => 100000,
		'marks'   => 300,
	);

	/** Lo que cuenta el núcleo (`DB::iterate_elementor_documents()` y `Applied_Global_Classes_Usage::$excluded_types`). */
	const POST_TYPES     = array( 'elementor_library', 'post', 'page' );
	const EXCLUDED_TYPES = array( 'e-flexbox', 'template' );
	const META_KEYS      = array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type' );

	/** Documentos cambiados que se juntan antes de escribirlos y segundos que esperan. */
	const BUFFER     = 20;
	const BUFFER_AGE = 5;

	/** @var bool */
	private static $initialized = false;

	/** @var array<int,array<int,true>> Documentos cambiados en esta petición, por sitio, por anotar. */
	private static $pending = array();

	/** @var int Cuántos hay por anotar y desde cuándo. */
	private static $pending_count = 0;
	private static $pending_since = 0;

	/** @var bool Ya está enganchado el cierre de la petición; ya pasó (lo que llegue después se anota en el acto). */
	private static $flush_hooked = false;
	private static $closed       = false;

	/** @var int Veces que este proceso guardó bien el resultado al aplicar lo anotado o buscar clases nuevas. */
	private static $saved = 0;

	/** @var bool|null Para las pruebas: ¿es un proceso largo? (null: se mira). */
	public static $long = null;

	/** @var array<int,int> `UNTIL` vigente por sitio. */
	private static $until = array();

	/** @var array<string,string|null> Tipo de documento por «tipo de plantilla|tipo de entrada». */
	private static $types = array();

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'dispatch' ), 10, 4 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'retry_after' ), 10, 1 );
		add_action( self::HOOK, array( __CLASS__, 'cron' ), 10, 0 );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'document_saved' ), 10, 1 );
		add_action( 'save_post', array( __CLASS__, 'post_changed' ), 10, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		if ( defined( 'DIGITALISIMO_ELEMENTS_FILE' ) && function_exists( 'plugin_basename' ) ) {
			add_action( 'deactivate_' . plugin_basename( DIGITALISIMO_ELEMENTS_FILE ), array( __CLASS__, 'invalidate' ), 10, 0 );
		}
		add_action( 'added_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
	}

	/** Para las pruebas: olvida lo que una petición recuerda (cada petición de verdad empieza así). */
	public static function reset(): void {
		self::$pending       = array();
		self::$pending_count = 0;
		self::$closed        = false;
		self::$until         = array();
		self::$types         = array();
	}

	// -----------------------------------------------------------------------------------------------------------------
	// La ruta.

	/**
	 * `rest_dispatch_request`: contesta la ruta de uso en lugar del núcleo. Con cualquier otra ruta, o si algo falla
	 * aquí, no cambia nada y contesta el núcleo.
	 */
	public static function dispatch( $result, $request = null, $route = '', $handler = null ) {
		if ( null !== $result || self::ROUTE !== $route || ! is_object( $request ) || ! method_exists( $request, 'get_method' ) || ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return $result;
		}
		try {
			$response = self::respond();
		} catch ( \Throwable $e ) {
			return $result;
		}
		return null === $response ? $result : $response;
	}

	/**
	 * La respuesta; un error 503 mientras el primer recuento no termina o queden cambios anotados sin aplicar o clases
	 * sin contar (nunca un 200 que dé por «sin uso» una clase que alguien acaba de aplicar: quien la borra no la
	 * recupera); o null si el núcleo no está disponible o el recuento no se pudo guardar (contesta el núcleo, como antes).
	 */
	public static function respond() {
		$ids = self::class_ids();
		if ( null === $ids ) {
			return null;
		}
		if ( ! $ids ) {
			return self::response( array(), 'sin-clases' );
		}
		$limits   = self::limits();
		$budget   = self::budget( $limits );
		$deadline = microtime( true ) + $budget;
		// Lo anotado hasta este momento es lo que esta respuesta tiene que reflejar (lo que cambie después, la siguiente),
		// y se mira ANTES de leer el resultado: si otra petición lo aplica mientras tanto, el resultado leído ya lo trae.
		$bound  = self::marks_bound();
		$rows   = self::rows_get( array( self::RESULT, self::UNTIL, self::SCAN, self::FAILED ) );
		$result = (int) ( $rows[ self::UNTIL ] ?? 0 ) > time() ? self::current( self::decode( $rows[ self::RESULT ] ?? '' ) ) : null;
		$source = 'guardado';
		// La base de datos no aceptó lo que se quiso guardar dos veces seguidas (`fail()`): durante una hora no se vuelve a
		// contar todo el sitio. Un solo fallo no cuenta: pudo ser pasajero, y esta petición lo vuelve a intentar.
		$failed = ( time() - (int) ( $rows[ self::FAILED ] ?? 0 ) ) < self::OLD_REFRESH;
		$before = $result;
		$saved  = self::$saved;
		if ( null === $result ) {
			if ( $failed ) {
				return null;
			}
			$result = self::advance( $ids, $deadline, $limits, true, false );
			if ( 'failed' === $result ) {
				return self::gave_up();
			}
			if ( ! is_array( $result ) ) {
				return self::pending();
			}
			$source = 'recuento';
		}
		if ( $failed && ( $bound > 0 || array_diff( $ids, (array) ( $result['ids'] ?? array() ) ) ) ) {
			return null; // Hay algo que aplicar o buscar y la base de datos no lo aceptó hace poco: no se repite en cada petición.
		}
		// Lo obligatorio, con todo el tiempo de la petición: lo anotado y las clases que el resultado no contó. Si una
		// clase no se puede buscar suelta, hace falta el recuento completo (una vez; si no cabe, 503 y sigue WP-Cron).
		for ( $round = 0; ; $round++ ) {
			list( $result, $state ) = self::settle( $result, $ids, $bound, $deadline, $limits );
			if ( 'failed' === $state ) {
				return self::gave_up();
			}
			if ( 'many' === $state && $failed ) {
				return null;
			}
			if ( 'ok' === $state ) {
				break;
			}
			if ( 'many' !== $state || $round > 0 ) {
				return self::pending();
			}
			$result = self::advance( $ids, $deadline, $limits, true, true );
			if ( 'failed' === $result ) {
				return self::gave_up();
			}
			if ( ! is_array( $result ) ) {
				return self::pending();
			}
			$source = 'recuento';
		}
		if ( self::$saved > $saved && ! $failed && '' !== (string) ( $rows[ self::FAILED ] ?? '' ) ) {
			self::row_delete( self::FAILED ); // Había un fallo apuntado y ahora se pudo guardar: no cuenta para el siguiente.
		}
		if ( 'recuento' === $source ) {
			return self::response( self::build( $result, $ids ), $source );
		}
		$source = $result === $before ? $source : 'actualizado';
		// Lo opcional, con poco tiempo: empujar un recuento parado o empezar el de refresco. Mientras, vale este resultado.
		$short = min( $deadline, microtime( true ) + $limits['refresh'] );
		$scan  = (int) ( $rows[ self::SCAN ] ?? 0 );
		$out   = null;
		if ( $scan > 0 ) {
			// Hay un recuento completo en curso: lo lleva WP-Cron; si lleva parado más de STALL segundos, se empuja aquí.
			$out = ( time() - $scan ) > self::STALL ? self::advance( $ids, $short, $limits, true, true ) : 'more';
		} elseif ( ! $failed && self::needs_rescan( $result, $limits ) ) {
			$out = self::advance( $ids, $short, $limits, true, true );
		}
		if ( is_array( $out ) ) {
			// El recuento terminó aquí: con lo anotado mientras tanto ya aplicado, se sirve; si no, vale el anterior.
			list( $fresh, $state ) = self::settle( $out, $ids, $bound, $deadline, $limits );
			if ( 'ok' === $state ) {
				$result = $fresh;
				$source = 'actualizado';
			} else {
				self::schedule();
			}
		} elseif ( null !== $out ) {
			if ( 'failed' !== $out ) {
				self::schedule();
			}
			$source .= '-recontando';
		}
		return self::response( self::build( $result, $ids ), $source );
	}

	/**
	 * Deja un resultado listo para contestar: lo anotado hasta `$bound` aplicado y las clases que no contó, buscadas.
	 * Devuelve `[resultado, estado]`; sólo con 'ok' se puede contestar con él ('many': hace falta un recuento completo).
	 *
	 * @return array{0:array,1:string}
	 */
	private static function settle( array $result, array $ids, int $bound, float $deadline, array $limits ): array {
		list( $result, $state ) = self::apply_marks( $result, $ids, $bound, $deadline, $limits );
		return 'ok' === $state ? self::count_new( $result, $ids, $deadline, $limits ) : array( $result, $state );
	}

	/**
	 * La base de datos no aceptó el resultado. La primera vez sólo se apunta (pudo ser pasajero: un interbloqueo, la
	 * conexión) y se vuelve a intentar en la siguiente petición; si vuelve a fallar antes de que algo salga bien, la ruta
	 * queda en manos del núcleo durante OLD_REFRESH (no se cuenta todo el sitio en cada petición para nada).
	 */
	private static function fail(): void {
		$last = self::row_get( self::FAILED );
		$once = ( time() - (int) ltrim( $last, 'r' ) ) >= self::OLD_REFRESH; // Nada apuntado, o ya viejo: es el primero.
		self::row_set( self::FAILED, ( $once ? 'r' : '' ) . time() );
	}

	/** Tras un fallo al guardar: si fue el primero, «todavía no se sabe» (se reintenta); si es el segundo, contesta el núcleo. */
	private static function gave_up() {
		return ( time() - (int) self::row_get( self::FAILED ) ) < self::OLD_REFRESH ? null : self::pending();
	}

	/** «Todavía no se sabe»: el editor reintenta solo, y WP-Cron sigue con lo que falte. */
	private static function pending() {
		self::schedule();
		return new \WP_Error(
			self::PENDING,
			'El uso de las clases se está calculando. Vuelve a intentarlo en unos segundos.',
			array( 'status' => 503 )
		);
	}

	/** `rest_post_dispatch`: el 503 de «todavía no se sabe» dice cuándo volver a preguntar. */
	public static function retry_after( $response ) {
		if ( is_object( $response ) && method_exists( $response, 'get_status' ) && 503 === $response->get_status() && method_exists( $response, 'get_data' ) && method_exists( $response, 'header' ) ) {
			$data = $response->get_data();
			if ( is_array( $data ) && self::PENDING === ( $data['code'] ?? '' ) ) {
				$response->header( 'Retry-After', '3' );
			}
		}
		return $response;
	}

	/** El resultado, si es de esta activación del plugin (lo que cambió con el plugin desactivado no se anotó). */
	private static function current( ?array $result ): ?array {
		return null !== $result && (int) ( $result['epoch'] ?? 0 ) === self::epoch() ? $result : null;
	}

	private static function epoch(): int {
		return function_exists( 'get_site_option' ) ? (int) get_site_option( self::EPOCH, 0 ) : 0;
	}

	/** Al desactivar el plugin: lo guardado deja de valer (en todos los sitios de una red) y se vuelve a contar. */
	public static function invalidate(): void {
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( self::EPOCH, max( time(), self::epoch() + 1 ) );
		}
	}

	/** Misma forma que `Response_Builder::make( (object) $usage )->build()` del núcleo. */
	private static function response( array $usage, string $source ) {
		$response = new \WP_REST_Response(
			array(
				'data' => (object) $usage,
				'meta' => array(),
			),
			200
		);
		if ( method_exists( $response, 'header' ) ) {
			$response->header( 'X-Digitalisimo-Class-Usage', $source );
		}
		return $response;
	}

	/**
	 * WP-Cron: un tramo de un recuento ya empezado (nunca empieza uno) y, sin recuento en curso, lo anotado o las clases
	 * nuevas que una petición no alcanzó a aplicar o a buscar; si queda algo, programa el siguiente.
	 */
	public static function cron(): void {
		$ids = self::class_ids();
		if ( ! $ids ) {
			return;
		}
		$limits   = self::limits();
		$deadline = microtime( true ) + self::budget( $limits );
		try {
			$out = self::advance( $ids, $deadline, $limits, false, true );
			if ( 'more' === $out || 'locked' === $out ) {
				self::schedule();
				return;
			}
			$bound  = self::marks_bound();
			$rows   = self::rows_get( array( self::RESULT, self::UNTIL ) );
			$result = (int) ( $rows[ self::UNTIL ] ?? 0 ) > time() ? self::current( self::decode( $rows[ self::RESULT ] ?? '' ) ) : null;
			if ( null !== $result && in_array( self::settle( $result, $ids, $bound, $deadline, $limits )[1], array( 'pending', 'busy' ), true ) ) {
				self::schedule();
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	private static function schedule(): void {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Respuesta a partir del resultado guardado.

	/**
	 * Clase => lista de documentos, sólo de las clases que existen ahora; los documentos, del más nuevo al más antiguo.
	 *
	 * @param array    $result Resultado guardado.
	 * @param string[] $ids    Clases globales actuales.
	 */
	public static function build( array $result, array $ids ): array {
		// Resumen por clase: lo que no cupo en el recuento, más los documentos ya resumidos que cambiaron después.
		$more = isset( $result['more'] ) && is_array( $result['more'] ) ? $result['more'] : array();
		foreach ( isset( $result['x'] ) && is_array( $result['x'] ) ? $result['x'] : array() as $page => $extra ) {
			foreach ( isset( $extra[2] ) && is_array( $extra[2] ) ? $extra[2] : array() as $class => $count ) {
				if ( isset( $more[ $class ] ) && is_array( $more[ $class ] ) ) {
					$more[ $class ][0] = (int) $more[ $class ][0] + 1;
					$more[ $class ][1] = (int) $more[ $class ][1] + (int) $count;
				} else {
					$more[ $class ] = array( 1, (int) $count, (int) $page, (string) ( $extra[0] ?? '' ), (string) ( $extra[1] ?? 'unknown' ) );
				}
			}
		}
		$out = array();
		foreach ( $ids as $class ) {
			$pages = isset( $result['u'][ $class ] ) && is_array( $result['u'][ $class ] ) ? $result['u'][ $class ] : array();
			$list  = array();
			if ( $pages ) {
				krsort( $pages, SORT_NUMERIC );
				foreach ( $pages as $page => $elements ) {
					$info   = isset( $result['p'][ $page ] ) && is_array( $result['p'][ $page ] ) ? $result['p'][ $page ] : array( '', 'unknown' );
					$list[] = array(
						'pageId'   => (int) $page,
						'title'    => (string) ( $info[0] ?? '' ),
						'type'     => (string) ( $info[1] ?? 'unknown' ),
						'total'    => count( (array) $elements ),
						'elements' => array_values( array_map( 'strval', (array) $elements ) ),
					);
				}
			}
			$rest = isset( $more[ $class ] ) && is_array( $more[ $class ] ) ? $more[ $class ] : array();
			if ( $rest && (int) ( $rest[0] ?? 0 ) > 0 ) {
				$extra  = (int) $rest[0] - 1;
				$title  = (string) ( $rest[3] ?? '' );
				$list[] = array(
					'pageId'   => (int) ( $rest[2] ?? 0 ),
					'title'    => $extra > 0 ? sprintf( '%s (y %s documentos más)', $title, number_format( $extra, 0, '.', ' ' ) ) : $title,
					'type'     => (string) ( $rest[4] ?? 'unknown' ),
					'total'    => (int) ( $rest[1] ?? 0 ),
					'elements' => array(),
				);
			}
			if ( $list ) {
				$out[ (string) $class ] = $list;
			}
		}
		return $out;
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Recuento completo, por tramos.

	/**
	 * Avanza el recuento completo hasta `$deadline` (siempre al menos un lote). Devuelve el resultado si terminó, 'more'
	 * si queda sitio por leer, 'locked' si otra petición lo está haciendo, 'idle' si no hay recuento que continuar
	 * (`$may_start` en false) o 'failed' si no se pudo guardar. `$serving`: hay un resultado sirviéndose mientras tanto.
	 *
	 * @return array|string
	 */
	private static function advance( array $ids, float $deadline, array $limits, bool $may_start, bool $serving ) {
		$token = self::lock( self::SCAN_LOCK, (int) ceil( max( 0.0, $deadline - microtime( true ) ) ) + 30 );
		if ( '' === $token ) {
			return 'locked';
		}
		try {
			$state = self::current( self::decode( self::row_get( self::STATE ) ) );
			if ( null === $state || ( time() - (int) ( $state['started'] ?? 0 ) ) > self::REFRESH ) {
				if ( ! $may_start ) {
					self::row_delete( self::STATE );
					self::row_delete( self::SCAN );
					return 'idle';
				}
				// Empezar y aplicar lo anotado no se cruzan: lo anotado hasta aquí o ya se aplicó o lo leerá este recuento.
				$writing = self::lock( self::LOCK, 30, 3.0 );
				if ( '' === $writing ) {
					return 'locked';
				}
				try {
					$state = self::start( $ids, $serving );
				} finally {
					self::unlock( self::LOCK, $writing );
				}
			}
			$set  = array_fill_keys( (array) $state['ids'], true );
			$done = false;
			do {
				$rows = self::window( (int) $state['cursor'] > 0 ? (int) $state['cursor'] : PHP_INT_MAX, $limits['window'] );
				if ( ! $rows ) {
					$done = true;
					break;
				}
				$state['cursor'] = self::scan_rows( $rows, $state, $set, $deadline, $limits, true );
			} while ( microtime( true ) < $deadline );
			$rows = self::rows_get( array( self::SCAN_LOCK, self::SCAN ) );
			if ( ( $rows[ self::SCAN_LOCK ] ?? '' ) !== $token ) {
				return 'locked'; // El tramo duró más que su cerrojo y otro proceso lo tomó: lo suyo manda, esto no se guarda.
			}
			if ( '' === (string) ( $rows[ self::SCAN ] ?? '' ) ) {
				// Un cambio no se pudo anotar mientras este tramo leía (`flush_marks()`): el recuento ya no vale y no se
				// guarda; el siguiente empieza de cero.
				self::row_delete( self::STATE );
				return 'locked';
			}
			$writing = $done ? self::lock( self::LOCK, 30, 5.0 ) : '';
			if ( ! $done || '' === $writing ) {
				$state['touched'] = time();
				if ( ! self::row_set( self::STATE, self::encode( $state ) ) ) {
					self::row_delete( self::STATE );
					self::row_delete( self::SCAN );
					self::fail();
					return 'failed';
				}
				self::row_set( self::SCAN, (string) time() );
				self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
				return 'more';
			}
			try {
				unset( $state['cursor'], $state['touched'] );
				$state['built'] = time();
				if ( self::row_set( self::RESULT, self::encode( $state ) ) ) {
					self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
					self::row_delete( self::FAILED );
				} else {
					self::fail();
				}
				self::row_delete( self::STATE );
				self::row_delete( self::SCAN );
			} finally {
				self::unlock( self::LOCK, $writing );
			}
			return $state;
		} finally {
			self::unlock( self::SCAN_LOCK, $token );
		}
	}

	/**
	 * Recuento nuevo: desde aquí se anotan los cambios. Sin un resultado que servir, lo anotado hasta ahora sobra (se va a
	 * leer todo). Con uno, nada se borra: lo anotado se sigue aplicando a ese resultado, y al terminar, al nuevo.
	 */
	private static function start( array $ids, bool $serving ): array {
		self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
		self::row_set( self::SCAN, (string) time() );
		if ( ! $serving ) {
			self::drop_marks_upto( self::marks_bound() );
		}
		return array(
			'v'       => self::VERSION,
			'epoch'   => self::epoch(),
			'ids'     => array_values( array_map( 'strval', $ids ) ),
			'started' => time(),
			'touched' => time(),
			'cursor'  => 0,
			'floor'   => 0,
			'low'     => 0,
			'pairs'   => 0,
			'refs'    => 0,
			'old'     => false,
			'p'       => array(),
			'u'       => array(),
			'more'    => array(),
			'x'       => array(),
			'kept'    => array(),
		);
	}

	/** ¿Toca volver a contar todo el sitio? (por edad; las clases nuevas se buscan aparte, `count_new()`). */
	private static function needs_rescan( array $result, array $limits ): bool {
		$age = time() - (int) ( $result['built'] ?? 0 );
		if ( $age > self::REFRESH ) {
			return true;
		}
		$grown = (int) ( $result['pairs'] ?? 0 ) > 2 * $limits['pairs'] || (int) ( $result['refs'] ?? 0 ) > 2 * $limits['refs'];
		return $age > self::OLD_REFRESH && ( ! empty( $result['old'] ) || $grown );
	}

	/**
	 * Busca en todo el sitio, por ventanas y sólo en la base de datos, los documentos que nombran las clases que el
	 * resultado no contó (creadas después del recuento, o aplicadas en un documento que se guardó antes de registrarse
	 * la clase), y los vuelve a leer. Si no da tiempo, guarda por dónde va y sigue en la siguiente petición o en WP-Cron.
	 * Devuelve `[resultado, estado]`: 'ok' (no queda clase sin contar), 'pending', 'busy', 'failed' o 'many' (demasiadas
	 * clases, o con un ID que no se puede buscar como texto: hace falta el recuento completo).
	 *
	 * @return array{0:array,1:string}
	 */
	private static function count_new( array $result, array $ids, float $deadline, array $limits ): array {
		if ( ! array_diff( $ids, (array) ( $result['ids'] ?? array() ) ) ) {
			return array( $result, 'ok' );
		}
		$token = self::lock( self::LOCK, 60, min( 5.0, max( 0.5, $deadline - microtime( true ) ) ) );
		if ( '' === $token ) {
			return array( $result, 'busy' );
		}
		try {
			$fresh = self::current( self::decode( self::row_get( self::RESULT ) ) );
			if ( null === $fresh ) {
				return array( $result, 'busy' );
			}
			$result = $fresh;
			$new    = array_values( array_diff( $ids, (array) $result['ids'] ) );
			if ( ! $new ) {
				return array( $result, 'ok' );
			}
			foreach ( $new as $id ) {
				// Un número iría sin comillas en el JSON, y otros caracteres, escapados: no se pueden buscar como texto.
				if ( count( $new ) > self::NEW_MAX || ! preg_match( '/^[A-Za-z_-][A-Za-z0-9_-]*$/', $id ) ) {
					return array( $result, 'many' );
				}
			}
			$set   = array_fill_keys( array_merge( (array) $result['ids'], $ids ), true ); // Como en `apply_marks()`.
			$state = 'ok';
			$first = true;
			while ( $new && 'ok' === $state ) {
				// La tanda ya empezada se termina antes (una clase creada mientras tanto no la devuelve al principio); las
				// clases que llegaron después van en la siguiente tanda.
				$batch  = isset( $result['new']['ids'] ) ? array_values( array_intersect( (array) $result['new']['ids'], $new ) ) : array();
				$cursor = $batch ? (int) ( $result['new']['cursor'] ?? 0 ) : 0;
				$batch  = $batch ? $batch : $new;
				while ( true ) {
					if ( ! $first && microtime( true ) >= $deadline ) {
						$state = 'pending';
						break;
					}
					$first = false;
					$rows  = self::window( $cursor > 0 ? $cursor : PHP_INT_MAX, $limits['search'] );
					if ( ! $rows ) {
						break;
					}
					$named = array_intersect_key( $rows, array_flip( self::naming( array_keys( $rows ), $batch ) ) );
					foreach ( array_keys( $named ) as $id ) {
						self::forget( $result, (int) $id );
					}
					if ( $named ) {
						self::scan_rows( $named, $result, $set, INF, $limits, false );
					}
					$cursor = (int) array_key_last( $rows );
				}
				if ( 'ok' === $state ) {
					$result['ids'] = array_values( array_merge( (array) $result['ids'], $batch ) );
					$new           = array_values( array_diff( $new, $batch ) );
					unset( $result['new'] );
				} else {
					$result['new'] = array(
						'ids'    => $batch,
						'cursor' => $cursor,
					);
				}
			}
			if ( ! self::row_set( self::RESULT, self::encode( $result ) ) ) {
				self::fail();
				return array( $fresh, 'failed' );
			}
			++self::$saved;
			return array( $result, $state );
		} finally {
			self::unlock( self::LOCK, $token );
		}
	}

	/**
	 * Aplica al resultado guardado los documentos anotados hasta la fila `$bound` (los que había al llegar la petición;
	 * volver a guardar uno de ellos durante la petición no lo saca de la cuenta: su fila es la misma): quita lo que tenían y los vuelve a leer, por
	 * grupos (siempre al menos uno) y hasta `$deadline`. Con un recuento completo en curso las marcas no se borran (el
	 * recuento las necesita al terminar): se recuerda cuáles se aplicaron ya. Devuelve `[resultado, estado]`: 'ok' (no
	 * queda nada anotado sin aplicar), 'pending' (no dio tiempo: lo demás sigue anotado), 'busy' (otra petición está
	 * escribiendo el resultado) o 'failed' (la base de datos no aceptó el resultado). Sólo con 'ok' se puede contestar con ese resultado.
	 *
	 * @return array{0:array,1:string}
	 */
	private static function apply_marks( array $result, array $ids, int $bound, float $deadline, array $limits ): array {
		if ( $bound <= 0 ) {
			return array( $result, 'ok' ); // Nada anotado al llegar: el resultado, leído después, está al día.
		}
		// Había algo anotado: aunque otra petición ya lo haya aplicado, el resultado bueno es el que se lee con el cerrojo.
		$token = self::lock( self::LOCK, 60, min( 5.0, max( 0.5, $deadline - microtime( true ) ) ) );
		if ( '' === $token ) {
			return array( $result, 'busy' );
		}
		try {
			// Dentro del cerrojo, el estado de ahora: otra petición pudo guardar un resultado más nuevo que el leído.
			$rows  = self::rows_get( array( self::RESULT, self::SCAN ) );
			$fresh = self::current( self::decode( $rows[ self::RESULT ] ?? '' ) );
			if ( null === $fresh ) {
				return array( $result, 'busy' );
			}
			$result   = $fresh;
			$scanning = (int) ( $rows[ self::SCAN ] ?? 0 ) > 0;
			$kept     = $scanning && isset( $result['kept'] ) && is_array( $result['kept'] ) ? $result['kept'] : array();
			$dirty    = ! $scanning && ! empty( $result['kept'] );
			// También las clases que el resultado da por contadas y ya no existen: si una vuelve con el mismo ID (un kit
			// importado), su uso en los documentos que se vuelven a leer aquí tiene que seguir ahí.
			$set      = array_fill_keys( array_merge( (array) $result['ids'], $ids ), true );
			$done     = array();
			$state    = 'ok';
			$after    = 0;
			do {
				$page = self::read_marks( $limits['marks'], $after, $bound );
				$todo = array();
				foreach ( $page as $id => $mark ) {
					$after = max( $after, $mark[1] );
					// Las que ya se aplicaron a este resultado siguen anotadas para el recuento: no se vuelven a leer.
					if ( ! isset( $kept[ $id ] ) || (string) $kept[ $id ] !== $mark[0] ) {
						$todo[ $id ] = $mark[0];
					}
				}
				krsort( $todo, SORT_NUMERIC );
				foreach ( array_chunk( $todo, 50, true ) as $chunk ) {
					if ( $done && microtime( true ) >= $deadline ) {
						$state = 'pending';
						break 2;
					}
					foreach ( array_keys( $chunk ) as $id ) {
						self::forget( $result, (int) $id );
					}
					$found = self::candidates( array_keys( $chunk ) );
					if ( $found ) {
						self::scan_rows( $found, $result, $set, INF, $limits, false );
					}
					$done += $chunk;
				}
			} while ( count( $page ) >= $limits['marks'] );
			if ( ! $done && ! $dirty ) {
				return array( $result, $state );
			}
			$result['kept'] = $scanning ? $done + $kept : array();
			if ( ! self::row_set( self::RESULT, self::encode( $result ) ) ) {
				self::fail();
				return array( $fresh, 'failed' );
			}
			++self::$saved;
			if ( ! $scanning ) {
				self::drop_marks( $done );
			}
			return array( $result, $state );
		} finally {
			self::unlock( self::LOCK, $token );
		}
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Lectura de documentos.

	/**
	 * Lee los documentos de `$rows` (ID descendente => [título, tipo de entrada]) y anota su uso en `$acc`. Devuelve
	 * el ID más bajo ya leído: si el tiempo se acaba a mitad de la ventana, el recuento sigue desde ahí.
	 *
	 * @param array<int,array{0:string,1:string}> $rows
	 */
	private static function scan_rows( array $rows, array &$acc, array $set, float $deadline, array $limits, bool $scan ): int {
		$ids  = array_keys( $rows );
		$last = (int) end( $ids );
		$hits = self::hits( $ids, self::prefix( $set ) );
		if ( ! $hits ) {
			return $last;
		}
		$plain     = self::plain( $set );
		$templates = self::first_meta( '_elementor_template_type', array_keys( $hits ) );
		$batch     = array();
		$bytes     = 0;
		$batches   = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $hits[ $id ] ) ) {
				continue;
			}
			if ( $batch && $bytes + $hits[ $id ] > $limits['bytes'] ) {
				$batches[] = $batch;
				$batch     = array();
				$bytes     = 0;
			}
			$batch[] = $id;
			$bytes  += $hits[ $id ];
		}
		$batches[] = $batch;
		foreach ( $batches as $index => $batch ) {
			$data = self::first_meta( '_elementor_data', $batch );
			foreach ( $batch as $id ) {
				if ( ! isset( $data[ $id ] ) ) {
					continue;
				}
				$type = self::doc_type( (string) ( $templates[ $id ] ?? '' ), $rows[ $id ][1] );
				if ( null !== $type ) {
					self::record( $acc, (int) $id, $rows[ $id ][0], $type, self::collect( $data[ $id ], $set, $plain ), $limits, $scan );
				}
				unset( $data[ $id ] );
			}
			if ( isset( $batches[ $index + 1 ] ) && microtime( true ) >= $deadline ) {
				return (int) end( $batch );
			}
		}
		return $last;
	}

	/**
	 * Uso de las clases de `$set` en el `_elementor_data` de un documento: clase => IDs de elemento, en el orden en
	 * que los recorre el núcleo (`DB::iterate_data()`: primero los hijos).
	 *
	 * @param mixed $raw      Valor del metadato tal como está en la base de datos.
	 * @param bool  $precheck Mirar antes el texto para no decodificar un documento que no nombra ninguna clase.
	 */
	public static function collect( $raw, array $set, bool $precheck = true ): array {
		$data = is_string( $raw ) && function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $raw ) : $raw;
		if ( is_string( $data ) ) {
			if ( '' === $data || ( $precheck && ! self::may_use( $data, $set ) ) ) {
				return array();
			}
			$data = json_decode( $data, true );
		}
		$found = array();
		if ( is_array( $data ) && $data ) {
			self::walk( $data, $set, $found, 0 );
		}
		return $found;
	}

	/**
	 * ¿Puede este JSON usar alguna clase de `$set`? Sólo dice que no cuando todas las propiedades `classes` tienen la
	 * forma simple de siempre (un objeto sin objetos dentro) y ninguna nombra una clase conocida; ante cualquier duda,
	 * sí, y el documento se decodifica. Sólo vale si los ID de `$set` son simples (`plain()`).
	 */
	private static function may_use( string $json, array $set ): bool {
		$keys = preg_match_all( '/"classes"\s*:/', $json );
		if ( 0 === $keys ) {
			return false;
		}
		$simple = preg_match_all( '/"classes"\s*:\s*\{[^{}]*\}/', $json, $props );
		if ( false === $keys || $simple !== $keys ) {
			return true;
		}
		foreach ( $props[0] as $prop ) {
			if ( false === preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $prop, $tokens ) ) {
				return true;
			}
			foreach ( $tokens[1] as $token ) {
				if ( isset( $set[ $token ] ) || false !== strpos( $token, '\\' ) ) {
					return true;
				}
			}
			// Un ID escrito como número, sin comillas.
			if ( preg_match( '/\d/', (string) preg_replace( '/"(?:[^"\\\\]|\\\\.)*"/', '', $prop ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Son todos los ID letras, cifras, `_` y `-`? Con otro carácter (una llave, una comilla) no se mira el texto antes. */
	private static function plain( array $set ): bool {
		foreach ( array_keys( $set ) as $id ) {
			if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', (string) $id ) ) {
				return false;
			}
		}
		return true;
	}

	private static function walk( array $node, array $set, array &$found, int $depth ): void {
		if ( $depth > 256 ) {
			return;
		}
		if ( ! isset( $node['elType'] ) ) {
			foreach ( $node as $child ) {
				if ( is_array( $child ) ) {
					self::walk( $child, $set, $found, $depth + 1 );
				}
			}
			return;
		}
		if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
			self::walk( $node['elements'], $set, $found, $depth + 1 );
		}
		$values = $node['settings']['classes']['value'] ?? array();
		if ( ! $values || ! is_array( $values ) ) {
			return;
		}
		$element = isset( $node['id'] ) && is_scalar( $node['id'] ) ? (string) $node['id'] : 'unknown';
		foreach ( $values as $class ) {
			if ( ( is_string( $class ) || is_int( $class ) ) && isset( $set[ $class ] ) ) {
				$found[ $class ][] = $element;
			}
		}
	}

	/**
	 * Comienzo común de todas las clases globales (el núcleo las crea como «g-…»), si sirve para filtrar en la base
	 * de datos: dos caracteres o más, letras, cifras, guiones, y nunca un número (iría sin comillas en el JSON).
	 */
	private static function prefix( array $set ): string {
		$prefix = null;
		foreach ( array_keys( $set ) as $id ) {
			$id = (string) $id;
			if ( null === $prefix ) {
				$prefix = $id;
				continue;
			}
			$max = min( strlen( $prefix ), strlen( $id ) );
			$i   = 0;
			while ( $i < $max && $prefix[ $i ] === $id[ $i ] ) {
				++$i;
			}
			$prefix = substr( $prefix, 0, $i );
			if ( '' === $prefix ) {
				break;
			}
		}
		return null !== $prefix && strlen( $prefix ) >= 2 && preg_match( '/^[A-Za-z][A-Za-z0-9_-]*$/', $prefix ) ? $prefix : '';
	}

	/**
	 * Anota el uso de un documento: listado, o sumado al resumen de cada clase si ya no cabe. Fuera de un recuento
	 * (`$scan` en false), un documento ya resumido se anota aparte (`x`): su uso anterior sigue sumado en `more` y no se
	 * puede restar, así que cuenta de más hasta el siguiente recuento, pero una clase recién aplicada nunca parece libre.
	 */
	private static function record( array &$acc, int $id, string $title, string $type, array $found, array $limits, bool $scan ): void {
		if ( ! $found ) {
			return;
		}
		if ( $scan && 0 === (int) $acc['floor'] && ( $acc['pairs'] >= $limits['pairs'] || $acc['refs'] >= $limits['refs'] ) ) {
			$acc['floor'] = (int) $acc['low'] > 0 ? (int) $acc['low'] : $id + 1;
		}
		if ( (int) $acc['floor'] > 0 && $id < (int) $acc['floor'] ) {
			if ( ! $scan ) {
				$acc['x'][ $id ] = array( $title, $type, array_map( 'count', $found ) );
				$acc['old']      = true;
				return;
			}
			foreach ( $found as $class => $elements ) {
				if ( isset( $acc['more'][ $class ] ) ) {
					++$acc['more'][ $class ][0];
					$acc['more'][ $class ][1] += count( $elements );
				} else {
					$acc['more'][ $class ] = array( 1, count( $elements ), $id, $title, $type );
				}
			}
			return;
		}
		$acc['p'][ $id ] = array( $title, $type );
		foreach ( $found as $class => $elements ) {
			$acc['u'][ $class ][ $id ] = $elements;
			++$acc['pairs'];
			$acc['refs'] += count( $elements );
		}
		$acc['low'] = (int) $acc['low'] > 0 ? min( (int) $acc['low'], $id ) : $id;
	}

	/** Quita del resultado lo que tenía un documento listado (o anotado aparte); uno ya resumido queda por recontar. */
	private static function forget( array &$acc, int $id ): void {
		unset( $acc['x'][ $id ] );
		if ( (int) $acc['floor'] > 0 && $id < (int) $acc['floor'] ) {
			$acc['old'] = true;
		}
		if ( ! isset( $acc['p'][ $id ] ) ) {
			return;
		}
		unset( $acc['p'][ $id ] );
		foreach ( array_keys( $acc['u'] ) as $class ) {
			if ( ! isset( $acc['u'][ $class ][ $id ] ) ) {
				continue;
			}
			--$acc['pairs'];
			$acc['refs'] -= count( (array) $acc['u'][ $class ][ $id ] );
			unset( $acc['u'][ $class ][ $id ] );
			if ( ! $acc['u'][ $class ] ) {
				unset( $acc['u'][ $class ] );
			}
		}
	}

	/**
	 * Tipo de documento como lo resuelve `Documents_Manager::get()`, sin crear el documento: null si ese tipo no tiene
	 * elementos o no se lista.
	 */
	private static function doc_type( string $template, string $post_type ): ?string {
		$key = $template . '|' . $post_type;
		if ( array_key_exists( $key, self::$types ) ) {
			return self::$types[ $key ];
		}
		$types = \Elementor\Plugin::$instance->documents->get_document_types();
		$types = is_array( $types ) ? $types : array();
		$name  = '';
		if ( '' !== $template && isset( $types[ $template ] ) ) {
			$name = $template;
		} else {
			foreach ( $types as $candidate => $class ) {
				$cpt = $class::get_property( 'cpt' );
				if ( is_array( $cpt ) && in_array( $post_type, $cpt, true ) ) {
					$name = $candidate; // Como en el registro: gana el último tipo que declara esa entrada.
				}
			}
		}
		$class = $types[ $name ] ?? ( $types['post'] ?? '' );
		$type  = null;
		if ( '' !== $class && $class::get_property( 'has_elements' ) ) {
			$type = (string) $class::get_type();
			$type = '' !== $type ? $type : $post_type;
			$type = in_array( $type, self::EXCLUDED_TYPES, true ) ? null : $type;
		}
		self::$types[ $key ] = $type;
		return $type;
	}

	/** IDs de las clases globales, en su orden; null si el núcleo no las ofrece. */
	private static function class_ids(): ?array {
		$repository = '\Elementor\Modules\GlobalClasses\Global_Classes_Repository';
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->documents ) || ! class_exists( $repository ) ) {
			return null;
		}
		$labels = $repository::make()->all_labels();
		return is_array( $labels ) ? array_map( 'strval', array_keys( $labels ) ) : null;
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Consultas de documentos. Todas acotadas: una ventana de documentos o una lista de ID.

	private static function in( array $ids ): string {
		return implode( ',', array_map( 'intval', $ids ) );
	}

	private static function types_in(): string {
		return "'" . implode( "','", array_map( 'esc_sql', self::POST_TYPES ) ) . "'";
	}

	/**
	 * Los siguientes documentos que cuenta el núcleo, por ID descendente: ID => [título, tipo de entrada].
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function window( int $below, int $limit ): array {
		global $wpdb;
		return self::rows(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type FROM {$wpdb->posts} p WHERE p.ID < %d AND p.post_status = 'publish' AND p.post_type IN (" . self::types_in() . ") AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} b WHERE b.post_id = p.ID AND b.meta_key = %s AND b.meta_value = %s ) ORDER BY p.ID DESC LIMIT %d",
				$below,
				'_elementor_edit_mode',
				'builder',
				$limit
			)
		);
	}

	/** Lo mismo para una lista de ID (los documentos anotados). */
	private static function candidates( array $ids ): array {
		global $wpdb;
		return self::rows(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type FROM {$wpdb->posts} p WHERE p.ID IN (" . self::in( $ids ) . ") AND p.post_status = 'publish' AND p.post_type IN (" . self::types_in() . ") AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} b WHERE b.post_id = p.ID AND b.meta_key = %s AND b.meta_value = %s ) ORDER BY p.ID DESC",
				'_elementor_edit_mode',
				'builder'
			)
		);
	}

	private static function rows( string $sql ): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql ) as $row ) {
			$out[ (int) $row->ID ] = array( (string) $row->post_title, (string) $row->post_type );
		}
		return $out;
	}

	/**
	 * De esos documentos, los que tienen alguna propiedad `classes` y, si todas las clases globales empiezan igual,
	 * alguna cadena con ese comienzo: ID => bytes de `_elementor_data`.
	 */
	private static function hits( array $ids, string $prefix ): array {
		global $wpdb;
		$out  = array();
		$sql  = "SELECT post_id, LENGTH(meta_value) AS bytes FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . self::in( $ids ) . ') AND meta_value LIKE %s';
		$args = array( '_elementor_data', '%' . $wpdb->esc_like( '"classes"' ) . '%' );
		if ( '' !== $prefix ) {
			$sql   .= ' AND meta_value LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '"' . $prefix ) . '%';
		}
		$sql = $wpdb->prepare( $sql, $args );
		foreach ( (array) $wpdb->get_results( $sql ) as $row ) {
			$out[ (int) $row->post_id ] = max( (int) $row->bytes, $out[ (int) $row->post_id ] ?? 0 );
		}
		return $out;
	}

	/** De esos documentos, los que nombran alguna de esas clases (como texto entre comillas en `_elementor_data`). */
	private static function naming( array $ids, array $classes ): array {
		global $wpdb;
		$args = array( '_elementor_data' );
		foreach ( $classes as $class ) {
			$args[] = '%' . $wpdb->esc_like( '"' . $class . '"' ) . '%';
		}
		$sql = "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . self::in( $ids ) . ') AND ( ' . implode( ' OR ', array_fill( 0, count( $classes ), 'meta_value LIKE %s' ) ) . ' )';
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) );
	}

	/** Primer valor de un metadato (como `get_post_meta( $id, $key, true )`) de cada ID, sin pasar por la caché. */
	private static function first_meta( string $key, array $ids ): array {
		global $wpdb;
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . self::in( $ids ) . ') ORDER BY meta_id ASC',
				$key
			)
		);
		foreach ( $rows as $index => $row ) {
			if ( ! isset( $out[ (int) $row->post_id ] ) ) {
				$out[ (int) $row->post_id ] = $row->meta_value;
			}
			unset( $rows[ $index ] );
		}
		return $out;
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Documentos cambiados.

	/** `elementor/document/after_save`. */
	public static function document_saved( $document ): void {
		if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
			self::mark( (int) $document->get_main_id() );
		}
	}

	/** `save_post`: título, estado o papelera de un documento del constructor (una entrada sin él no cuenta ni se anota). */
	public static function post_changed( $post_id, $post = null ): void {
		if ( ( ! is_object( $post ) || in_array( (string) ( $post->post_type ?? '' ), self::POST_TYPES, true ) ) && self::built( (int) $post_id ) ) {
			self::mark( (int) $post_id );
		}
	}

	/** `transition_post_status`: quien publica o despublica sin `save_post` (un `UPDATE` directo y el aviso, como Migración). */
	public static function status_changed( $new_status, $old_status = '', $post = null ): void {
		if ( $new_status !== $old_status && is_object( $post ) && ! empty( $post->ID ) && in_array( (string) ( $post->post_type ?? '' ), self::POST_TYPES, true ) && self::built( (int) $post->ID ) ) {
			self::mark( (int) $post->ID );
		}
	}

	/**
	 * Metadatos del constructor escritos o borrados sin pasar por el guardado del editor (importadores, MCP, WP-CLI, y
	 * el borrado de la entrada, que borra antes sus metadatos).
	 */
	public static function meta_changed( $meta_id, $post_id = 0, $meta_key = '' ): void {
		if ( (int) $post_id > 0 && in_array( $meta_key, self::META_KEYS, true ) && in_array( get_post_type( (int) $post_id ), self::POST_TYPES, true ) ) {
			self::mark( (int) $post_id );
		}
	}

	/** ¿Tiene la entrada datos del constructor? (de la caché de metadatos que el guardado acaba de cargar). */
	private static function built( int $id ): bool {
		return $id > 0 && function_exists( 'metadata_exists' ) && ( metadata_exists( 'post', $id, '_elementor_edit_mode' ) || metadata_exists( 'post', $id, '_elementor_data' ) );
	}

	/**
	 * Anota un documento cambiado. En una petición web se juntan y se escriben al terminar (o antes si ya son BUFFER o
	 * llevan BUFFER_AGE segundos); un proceso largo (WP-CLI, WP-Cron) los escribe en el acto: puede seguir horas con otra
	 * cosa, o morir, sin volver a pasar por aquí. Sin resultado vigente, nada.
	 */
	private static function mark( int $id ): void {
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		if ( $id <= 0 || isset( self::$pending[ $blog ][ $id ] ) ) {
			return;
		}
		$until = self::until( $blog );
		if ( $until <= time() ) {
			if ( $until > 0 ) {
				self::expire( $blog, $until );
			}
			return;
		}
		if ( ! self::$flush_hooked ) {
			self::$flush_hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'shutdown' ), 9999, 0 );
			register_shutdown_function( array( __CLASS__, 'shutdown' ) ); // Por si la petición no llega a la acción.
		}
		self::$pending[ $blog ][ $id ] = true;
		self::$pending_since           = self::$pending_count ? self::$pending_since : time();
		++self::$pending_count;
		$long = null === self::$long ? ( 'cli' === PHP_SAPI || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) : self::$long;
		if ( $long || self::$closed || self::$pending_count >= self::BUFFER || ( time() - self::$pending_since ) >= self::BUFFER_AGE ) {
			self::flush_marks();
		}
	}

	/**
	 * Hasta cuándo se anotan cambios en este sitio. Un valor vigente se recuerda mientras dure; «no hay resultado» no se
	 * recuerda nunca: un proceso largo empieza a anotar en cuanto alguien pide el recuento.
	 */
	private static function until( int $blog ): int {
		if ( ( self::$until[ $blog ] ?? 0 ) <= time() ) {
			self::$until[ $blog ] = (int) self::row_get( self::UNTIL );
		}
		return self::$until[ $blog ];
	}

	/**
	 * El resultado caducó sin que nadie lo pidiera: se retiran sus filas y las marcas anteriores a la caducidad, y se
	 * deja de anotar. Sólo si `UNTIL` sigue siendo el caducado: un recuento que acaba de empezar no se toca.
	 */
	private static function expire( int $blog, int $until ): void {
		global $wpdb;
		self::$until[ $blog ] = 0;
		// Hasta dónde borrar se mira ANTES de retirar `UNTIL`: lo que anote después un recuento que empiece no se toca.
		$bound = self::marks_bound();
		if ( ! $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::UNTIL, (string) $until ) ) ) {
			return;
		}
		self::row_delete( self::RESULT );
		self::drop_marks_upto( $bound );
	}

	/** `shutdown`: lo pendiente; lo que se anote después ya no espera. */
	public static function shutdown(): void {
		self::$closed = true; // También como función de cierre de PHP: lo que quede, se escribe.
		self::flush_marks();
	}

	/** Una fila por documento, en su sitio, con la hora de ahora (posterior al cambio). */
	public static function flush_marks(): void {
		global $wpdb;
		$pending             = self::$pending;
		self::$pending       = array();
		self::$pending_count = 0;
		$current             = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		foreach ( $pending as $blog => $ids ) {
			$switch = $blog !== $current && function_exists( 'is_multisite' ) && is_multisite();
			if ( $switch ) {
				switch_to_blog( $blog );
			}
			$stamp = self::stamp();
			$ids   = array_keys( $ids );
			sort( $ids, SORT_NUMERIC ); // Siempre en el mismo orden: dos procesos que anotan los mismos no se bloquean entre sí.
			foreach ( array_chunk( $ids, 100 ) as $chunk ) {
				$values = array();
				$args   = array();
				foreach ( $chunk as $id ) {
					$values[] = "(%s, %s, 'no')";
					$args[]   = self::MARK . (int) $id;
					$args[]   = $stamp;
				}
				$sql = $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES " . implode( ', ', $values ) . ' ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $args );
				if ( false === $wpdb->query( $sql ) && false === $wpdb->query( $sql ) ) {
					// No se pudo anotar (ni al reintentar): ni el resultado guardado ni un recuento en curso (que pudo pasar
					// ya por ese documento) son de fiar: se vuelve a contar desde cero.
					self::row_delete( self::UNTIL );
					self::row_delete( self::RESULT );
					self::row_delete( self::STATE );
					self::row_delete( self::SCAN );
					unset( self::$until[ $blog ] );
				}
			}
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/** La última fila anotada en este momento (0: nada anotado): lo anotado «hasta aquí» son las filas hasta ésta. */
	private static function marks_bound(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(option_id) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::MARK ) . '%' ) );
	}

	/**
	 * Documentos anotados entre las filas `$after` y `$bound`, por orden de fila: ID => [hora de la marca, fila]. Se
	 * acota por fila y no por hora: volver a anotar un documento cambia su hora, no su fila, y un reloj puede retroceder.
	 *
	 * @return array<int,array{0:string,1:int}>
	 */
	private static function read_marks( int $limit, int $after, int $bound ): array {
		global $wpdb;
		$out  = array();
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d AND option_id <= %d ORDER BY option_id ASC LIMIT %d",
				$wpdb->esc_like( self::MARK ) . '%',
				$after,
				$bound,
				$limit
			)
		);
		foreach ( $rows as $row ) {
			$out[ (int) substr( (string) $row->option_name, strlen( self::MARK ) ) ] = array( (string) $row->option_value, (int) $row->option_id );
		}
		return $out;
	}

	/** Borra las marcas ya aplicadas, sólo si siguen con la hora leída: un cambio posterior conserva la suya. */
	private static function drop_marks( array $marks ): void {
		global $wpdb;
		foreach ( array_chunk( $marks, 100, true ) as $chunk ) {
			$where = array();
			$args  = array();
			foreach ( $chunk as $id => $stamp ) {
				$where[] = '(option_name = %s AND option_value = %s)';
				$args[]  = self::MARK . (int) $id;
				$args[]  = (string) $stamp;
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE " . implode( ' OR ', $where ), $args ) );
		}
	}

	/** Borra lo anotado hasta una fila (sólo sin resultado que servir: lo va a leer todo el recuento que empieza). */
	private static function drop_marks_upto( int $bound ): void {
		global $wpdb;
		if ( $bound > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id <= %d", $wpdb->esc_like( self::MARK ) . '%', $bound ) );
		}
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Almacén: filas propias, siempre de la base de datos (nunca de la caché de objetos).

	/** Valor de una marca: distinto cada vez (hora y azar); sólo se compara si es el mismo, nunca cuál es anterior. */
	private static function stamp(): string {
		return sprintf( '%016d-%06d', (int) round( microtime( true ) * 1000000 ), wp_rand( 0, 999999 ) );
	}

	/** JSON (no `serialize`: vuelve de la base de datos), comprimido si se puede. */
	private static function encode( array $data ): string {
		$json = wp_json_encode( $data );
		if ( ! is_string( $json ) ) {
			return '';
		}
		if ( strlen( $json ) > 4096 && function_exists( 'gzdeflate' ) && function_exists( 'gzinflate' ) ) {
			$binary = gzdeflate( $json, 6 );
			$json   = false !== $binary ? 'z:' . base64_encode( $binary ) : $json;
		}
		return $json;
	}

	private static function decode( $raw ): ?array {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		if ( 0 === strpos( $raw, 'z:' ) ) {
			$binary = base64_decode( substr( $raw, 2 ), true );
			$raw    = false !== $binary && function_exists( 'gzinflate' ) ? @gzinflate( $binary ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- un valor dañado es un resultado ausente.
		}
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || self::VERSION !== (int) ( $data['v'] ?? 0 ) || ! isset( $data['ids'], $data['p'], $data['u'], $data['more'], $data['floor'] ) ) {
			return null;
		}
		return $data;
	}

	private static function row_get( string $name ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
	}

	/** Varias filas en una consulta: nombre => valor. */
	private static function rows_get( array $names ): array {
		global $wpdb;
		$out = array();
		$sql = $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (" . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ')', $names );
		foreach ( (array) $wpdb->get_results( $sql ) as $row ) {
			$out[ (string) $row->option_name ] = (string) $row->option_value;
		}
		return $out;
	}

	/** Escribe una fila; false si el valor está vacío o la base de datos no lo aceptó. */
	private static function row_set( string $name, string $value ): bool {
		global $wpdb;
		if ( '' === $value ) {
			return false;
		}
		return false !== $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, $value ) );
	}

	private static function row_delete( string $name ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	/**
	 * Cerrojo de una fila (como el de las actualizaciones de WordPress): devuelve su valor, o '' si lo tiene otra petición
	 * y no lo suelta en `$wait` segundos. Uno para escribir el resultado (`LOCK`, se tiene poco tiempo) y otro para el
	 * recuento completo (`SCAN_LOCK`, un tramo entero): quien aplica lo anotado no espera al recuento.
	 */
	private static function lock( string $name, int $ttl, float $wait = 0.0 ): string {
		global $wpdb;
		$until = microtime( true ) + $wait;
		do {
			$value = ( time() + max( 30, $ttl ) ) . ':' . wp_rand();
			$sql   = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value );
			if ( $wpdb->query( $sql ) ) {
				return $value;
			}
			$current = self::row_get( $name );
			if ( '' !== $current && (int) $current < time() ) {
				// Caducó (la petición que lo tenía murió): se retira sólo si sigue siendo ese, y se intenta otra vez.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $current ) );
				if ( $wpdb->query( $sql ) ) {
					return $value;
				}
			}
			if ( microtime( true ) >= $until ) {
				return '';
			}
			usleep( 100000 );
		} while ( true );
	}

	private static function unlock( string $name, string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $value ) );
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Topes.

	/** @return array{time:float,refresh:float,window:int,search:int,bytes:int,pairs:int,refs:int,marks:int} */
	public static function limits(): array {
		$limits = function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_elements_class_usage_limits', self::LIMITS ) : self::LIMITS;
		$out    = array();
		foreach ( self::LIMITS as $key => $default ) {
			$value       = is_array( $limits ) && isset( $limits[ $key ] ) && is_numeric( $limits[ $key ] ) ? $limits[ $key ] : $default;
			$out[ $key ] = in_array( $key, array( 'time', 'refresh' ), true ) ? max( 0.0, (float) $value ) : max( 1, (int) $value );
		}
		return $out;
	}

	/** Segundos de trabajo por petición: el tope, y nunca más del 60 % del `max_execution_time`. */
	private static function budget( array $limits ): float {
		$max = (int) ini_get( 'max_execution_time' );
		return $max > 0 ? min( $limits['time'], 0.6 * $max ) : $limits['time'];
	}
}
