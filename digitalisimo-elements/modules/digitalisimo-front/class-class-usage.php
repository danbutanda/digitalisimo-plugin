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
 *   sólo esos documentos. Una clase nueva, demasiados cambios juntos, o un resultado con más de `REFRESH` segundos
 *   vuelven a contar todo el sitio; mientras tanto los documentos anotados se siguen aplicando al resultado que se
 *   sirve. Una clase borrada deja de salir sin recontar nada.
 * - **Tope de tiempo:** cada petición trabaja como mucho `LIMITS['time']` segundos (y nunca más del 40 % del
 *   `max_execution_time`), o `LIMITS['refresh']` si ya tiene un resultado que servir. Si el sitio no cabe, el recuento
 *   sigue donde se quedó: en la siguiente petición y en un evento de WP-Cron (`HOOK`), que sólo continúa un recuento
 *   empezado. Mientras no haya un resultado completo se responde 503 (el editor reintenta solo); nunca se responde un
 *   recuento a medias: una clase a medio contar se vería «sin uso».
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
	const MARK   = 'digitalisimo_elements_class_usage_doc_';

	const HOOK = 'digitalisimo_elements_class_usage_scan';

	/** Segundos: vida del resultado, recuento completo de refresco, refresco si cambió un documento resumido, cron parado. */
	const KEEP        = 604800;
	const REFRESH     = 86400;
	const OLD_REFRESH = 3600;
	const STALL       = 60;

	/**
	 * Topes (filtro `digitalisimo_elements_class_usage_limits`): segundos por petición (y por tramo de WP-Cron) cuando
	 * aún no hay resultado, segundos que una petición dedica a poner al día un resultado que ya tiene, documentos por
	 * ventana, bytes de `_elementor_data` por lote, pares clase-documento y elementos listados, y cambios que se aplican
	 * de uno en uno.
	 */
	const LIMITS = array(
		'time'    => 8,
		'refresh' => 2,
		'window'  => 200,
		'bytes'   => 2097152,
		'pairs'   => 20000,
		'refs'    => 100000,
		'marks'   => 300,
	);

	/** Lo que cuenta el núcleo (`DB::iterate_elementor_documents()` y `Applied_Global_Classes_Usage::$excluded_types`). */
	const POST_TYPES     = array( 'elementor_library', 'post', 'page' );
	const EXCLUDED_TYPES = array( 'e-flexbox', 'template' );
	const META_KEYS      = array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type' );

	/** Documentos cambiados que se juntan antes de escribirlos, segundos que esperan y segundos que se recuerda `UNTIL`. */
	const BUFFER       = 20;
	const BUFFER_AGE   = 5;
	const UNTIL_MEMORY = 30;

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

	/** @var array<int,array{0:int,1:int}> `UNTIL` por sitio: [valor, cuándo se leyó]. */
	private static $until = array();

	/** @var array<string,string|null> Tipo de documento por «tipo de plantilla|tipo de entrada». */
	private static $types = array();

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'dispatch' ), 10, 4 );
		add_action( self::HOOK, array( __CLASS__, 'cron' ), 10, 0 );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'document_saved' ), 10, 1 );
		add_action( 'save_post', array( __CLASS__, 'post_changed' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'post_changed' ), 10, 2 );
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
	 * La respuesta, un error 503 mientras el primer recuento no termina, o null si el núcleo no está disponible o el
	 * recuento no se pudo guardar (entonces contesta el núcleo, como antes).
	 */
	public static function respond() {
		$ids = self::class_ids();
		if ( null === $ids ) {
			return null;
		}
		if ( ! $ids ) {
			return self::response( array(), 'sin-clases' );
		}
		$limits = self::limits();
		$budget = self::budget( $limits );
		$rows   = self::rows_get( array( self::RESULT, self::UNTIL, self::SCAN ) );
		$result = (int) ( $rows[ self::UNTIL ] ?? 0 ) > time() ? self::decode( $rows[ self::RESULT ] ?? '' ) : null;
		if ( null === $result ) {
			$out = self::advance( $ids, microtime( true ) + $budget, $limits, true );
			if ( 'failed' === $out ) {
				return null;
			}
			if ( ! is_array( $out ) ) {
				self::schedule();
				return new \WP_Error(
					'digitalisimo_class_usage_pending',
					'El uso de las clases se está calculando. Vuelve a intentarlo en unos segundos.',
					array( 'status' => 503 )
				);
			}
			return self::response( self::build( $out, $ids ), 'recuento' );
		}
		// Primero, lo que cambió desde el resultado guardado; después, si hace falta, el recuento completo.
		$short                  = microtime( true ) + min( $limits['refresh'], $budget );
		list( $fresh, $marks )  = self::apply_marks( $result, $ids, $short, $limits );
		$source                 = $fresh === $result ? 'guardado' : 'actualizado';
		$result                 = $fresh;
		$scan                   = (int) ( $rows[ self::SCAN ] ?? 0 );
		$out                    = null;
		if ( $scan > 0 ) {
			// Hay un recuento completo en curso: lo lleva WP-Cron; si lleva parado más de STALL segundos, se empuja aquí.
			$out = ( time() - $scan ) > self::STALL ? self::advance( $ids, $short, $limits, true ) : 'more';
		} elseif ( 'busy' !== $marks && ( 'many' === $marks || self::needs_rescan( $result, $ids, $limits ) ) ) {
			$out = self::advance( $ids, $short, $limits, true );
		}
		if ( is_array( $out ) ) {
			$result = $out;
			$source = 'actualizado';
		} elseif ( null !== $out ) {
			if ( 'failed' !== $out ) {
				self::schedule();
			}
			$source .= '-recontando';
		}
		return self::response( self::build( $result, $ids ), $source );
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

	/** WP-Cron: un tramo de un recuento ya empezado (nunca empieza uno); si no terminó, programa el siguiente. */
	public static function cron(): void {
		$ids = self::class_ids();
		if ( ! $ids ) {
			return;
		}
		$limits = self::limits();
		try {
			$out = self::advance( $ids, microtime( true ) + self::budget( $limits ), $limits, false );
		} catch ( \Throwable $e ) {
			return;
		}
		if ( 'more' === $out || 'locked' === $out ) {
			self::schedule();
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
	 * (`$may_start` en false) o 'failed' si no se pudo guardar.
	 *
	 * @return array|string
	 */
	private static function advance( array $ids, float $deadline, array $limits, bool $may_start ) {
		$token = self::lock( (int) ceil( max( 0.0, $deadline - microtime( true ) ) ) + 30 );
		if ( '' === $token ) {
			return 'locked';
		}
		try {
			$state = self::decode( self::row_get( self::STATE ) );
			if ( null === $state || ( time() - (int) ( $state['started'] ?? 0 ) ) > self::REFRESH ) {
				if ( ! $may_start ) {
					self::row_delete( self::STATE );
					self::row_delete( self::SCAN );
					return 'idle';
				}
				$state = self::start( $ids );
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
			if ( ! $done ) {
				$state['touched'] = time();
				if ( ! self::row_set( self::STATE, self::encode( $state ) ) ) {
					self::row_delete( self::STATE );
					self::row_delete( self::SCAN );
					return 'failed';
				}
				self::row_set( self::SCAN, (string) time() );
				self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
				return 'more';
			}
			unset( $state['cursor'], $state['touched'] );
			$state['built'] = time();
			if ( self::row_set( self::RESULT, self::encode( $state ) ) ) {
				self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
			}
			self::row_delete( self::STATE );
			self::row_delete( self::SCAN );
			return $state;
		} finally {
			self::unlock( $token );
		}
	}

	/**
	 * Recuento nuevo: desde aquí se anotan los cambios, y los anotados hasta ahora sobran para él (va a leer todo; al
	 * resultado que se sirve mientras tanto ya se le aplicaron, `respond()`).
	 */
	private static function start( array $ids ): array {
		self::row_set( self::UNTIL, (string) ( time() + self::KEEP ) );
		self::row_set( self::SCAN, (string) time() );
		self::drop_marks_until( self::stamp() );
		return array(
			'v'       => self::VERSION,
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

	/** ¿Hay que volver a contar todo el sitio? */
	private static function needs_rescan( array $result, array $ids, array $limits ): bool {
		$age = time() - (int) ( $result['built'] ?? 0 );
		if ( $age > self::REFRESH || array_diff( $ids, (array) ( $result['ids'] ?? array() ) ) ) {
			return true;
		}
		$grown = (int) ( $result['pairs'] ?? 0 ) > 2 * $limits['pairs'] || (int) ( $result['refs'] ?? 0 ) > 2 * $limits['refs'];
		return $age > self::OLD_REFRESH && ( ! empty( $result['old'] ) || $grown );
	}

	/**
	 * Aplica al resultado guardado los documentos anotados: quita lo que tenían y los vuelve a leer, por grupos y hasta
	 * `$deadline` (lo que no dé tiempo queda anotado). Con un recuento completo en curso las marcas no se borran (el
	 * recuento las necesita al terminar): se recuerda cuáles se aplicaron ya. Devuelve `[resultado, estado]`: 'ok',
	 * 'many' (demasiadas: hace falta un recuento completo) o 'busy' (otra petición tiene el cerrojo).
	 *
	 * @return array{0:array,1:string}
	 */
	private static function apply_marks( array $result, array $ids, float $deadline, array $limits ): array {
		$marks = self::read_marks( $limits['marks'] + 1 );
		if ( ! $marks ) {
			return array( $result, 'ok' );
		}
		if ( count( $marks ) > $limits['marks'] ) {
			return array( $result, 'many' );
		}
		$token = self::lock( 60 );
		if ( '' === $token ) {
			return array( $result, 'busy' );
		}
		try {
			// Dentro del cerrojo, el estado de ahora: otra petición pudo guardar un resultado más nuevo que el leído.
			$rows  = self::rows_get( array( self::RESULT, self::SCAN ) );
			$fresh = self::decode( $rows[ self::RESULT ] ?? '' );
			if ( null === $fresh ) {
				return array( $result, 'busy' );
			}
			$result   = $fresh;
			$scanning = (int) ( $rows[ self::SCAN ] ?? 0 ) > 0;
			$kept     = isset( $result['kept'] ) && is_array( $result['kept'] ) ? $result['kept'] : array();
			$todo     = $marks;
			if ( $scanning ) {
				// Las que ya se aplicaron a este resultado siguen anotadas para el recuento: no se vuelven a leer.
				foreach ( $todo as $id => $stamp ) {
					if ( isset( $kept[ $id ] ) && (string) $kept[ $id ] === (string) $stamp ) {
						unset( $todo[ $id ] );
					}
				}
				if ( ! $todo ) {
					return array( $result, 'ok' );
				}
			}
			krsort( $todo, SORT_NUMERIC );
			$set  = array_fill_keys( $ids, true );
			$done = array();
			foreach ( array_chunk( $todo, 50, true ) as $chunk ) {
				foreach ( array_keys( $chunk ) as $id ) {
					self::forget( $result, (int) $id );
				}
				$found = self::candidates( array_keys( $chunk ) );
				if ( $found ) {
					self::scan_rows( $found, $result, $set, INF, $limits, false );
				}
				$done += $chunk;
				if ( microtime( true ) >= $deadline ) {
					break;
				}
			}
			$result['kept'] = $scanning ? $done + $kept : array();
			if ( ! self::row_set( self::RESULT, self::encode( $result ) ) ) {
				return array( $fresh, 'busy' );
			}
			if ( ! $scanning ) {
				self::drop_marks( $done );
			}
			return array( $result, 'ok' );
		} finally {
			self::unlock( $token );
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

	/** `save_post` y `deleted_post`: título, estado, papelera o borrado de una entrada que el núcleo cuenta. */
	public static function post_changed( $post_id, $post = null ): void {
		if ( ! is_object( $post ) || in_array( (string) ( $post->post_type ?? '' ), self::POST_TYPES, true ) ) {
			self::mark( (int) $post_id );
		}
	}

	/** Metadatos del constructor escritos sin pasar por el guardado del editor (importadores, MCP, WP-CLI). */
	public static function meta_changed( $meta_id, $post_id = 0, $meta_key = '' ): void {
		if ( (int) $post_id > 0 && in_array( $meta_key, self::META_KEYS, true ) && in_array( get_post_type( (int) $post_id ), self::POST_TYPES, true ) ) {
			self::mark( (int) $post_id );
		}
	}

	/**
	 * Anota un documento cambiado. Se juntan y se escriben al terminar la petición, o antes si ya son BUFFER o llevan
	 * BUFFER_AGE segundos (un proceso largo no los guarda hasta el final). Sin resultado vigente, nada.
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
		}
		self::$pending[ $blog ][ $id ] = true;
		self::$pending_since           = self::$pending_count ? self::$pending_since : time();
		++self::$pending_count;
		if ( self::$closed || self::$pending_count >= self::BUFFER || ( time() - self::$pending_since ) >= self::BUFFER_AGE ) {
			self::flush_marks();
		}
	}

	/** Hasta cuándo se anotan cambios en este sitio; se recuerda UNTIL_MEMORY segundos (un proceso largo vuelve a mirar). */
	private static function until( int $blog ): int {
		if ( ! isset( self::$until[ $blog ] ) || ( time() - self::$until[ $blog ][1] ) > self::UNTIL_MEMORY ) {
			self::$until[ $blog ] = array( (int) self::row_get( self::UNTIL ), time() );
		}
		return self::$until[ $blog ][0];
	}

	/**
	 * El resultado caducó sin que nadie lo pidiera: se retiran sus filas y las marcas anteriores a la caducidad, y se
	 * deja de anotar. Sólo si `UNTIL` sigue siendo el caducado: un recuento que acaba de empezar no se toca.
	 */
	private static function expire( int $blog, int $until ): void {
		global $wpdb;
		self::$until[ $blog ] = array( 0, time() );
		if ( ! $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::UNTIL, (string) $until ) ) ) {
			return;
		}
		self::row_delete( self::RESULT );
		self::drop_marks_until( sprintf( '%016d', $until * 1000000 ) );
	}

	/** `shutdown`: lo pendiente; lo que se anote después ya no espera. */
	public static function shutdown(): void {
		self::$closed = true;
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
			foreach ( array_chunk( array_keys( $ids ), 100 ) as $chunk ) {
				$values = array();
				$args   = array();
				foreach ( $chunk as $id ) {
					$values[] = "(%s, %s, 'no')";
					$args[]   = self::MARK . (int) $id;
					$args[]   = $stamp;
				}
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES " . implode( ', ', $values ) . ' ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $args ) );
			}
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/** Documentos anotados: ID => hora de la marca. */
	private static function read_marks( int $limit ): array {
		global $wpdb;
		$out  = array();
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d",
				$wpdb->esc_like( self::MARK ) . '%',
				$limit
			)
		);
		foreach ( $rows as $row ) {
			$id = (int) substr( (string) $row->option_name, strlen( self::MARK ) );
			if ( $id > 0 ) {
				$out[ $id ] = (string) $row->option_value;
			}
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

	private static function drop_marks_until( string $stamp ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value <= %s",
				$wpdb->esc_like( self::MARK ) . '%',
				$stamp
			)
		);
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Almacén: filas propias, siempre de la base de datos (nunca de la caché de objetos).

	/** Hora en microsegundos con ancho fijo: se compara como texto, aquí y en la base de datos. */
	private static function stamp(): string {
		return sprintf( '%016d', (int) round( microtime( true ) * 1000000 ) );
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

	/** Cerrojo de una fila (como el de las actualizaciones de WordPress): devuelve su valor, o '' si lo tiene otra petición. */
	private static function lock( int $ttl ): string {
		global $wpdb;
		$value = ( time() + max( 30, $ttl ) ) . ':' . wp_rand();
		$sql   = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, $value );
		if ( $wpdb->query( $sql ) ) {
			return $value;
		}
		$current = self::row_get( self::LOCK );
		if ( '' === $current || (int) $current >= time() ) {
			return '';
		}
		// Caducó (la petición que lo tenía murió): se retira sólo si sigue siendo ese, y se intenta una vez más.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $current ) );
		return $wpdb->query( $sql ) ? $value : '';
	}

	private static function unlock( string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $value ) );
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Topes.

	/** @return array{time:float,refresh:float,window:int,bytes:int,pairs:int,refs:int,marks:int} */
	public static function limits(): array {
		$limits = function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_elements_class_usage_limits', self::LIMITS ) : self::LIMITS;
		$out    = array();
		foreach ( self::LIMITS as $key => $default ) {
			$value       = is_array( $limits ) && isset( $limits[ $key ] ) && is_numeric( $limits[ $key ] ) ? $limits[ $key ] : $default;
			$out[ $key ] = in_array( $key, array( 'time', 'refresh' ), true ) ? max( 0.0, (float) $value ) : max( 1, (int) $value );
		}
		return $out;
	}

	/** Segundos de trabajo por petición: el tope, y nunca más del 40 % del `max_execution_time`. */
	private static function budget( array $limits ): float {
		$max = (int) ini_get( 'max_execution_time' );
		return $max > 0 ? min( $limits['time'], 0.4 * $max ) : $limits['time'];
	}
}
