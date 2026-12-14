<?php
namespace Digitalisimo\Elements\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Un documento del constructor nunca se pinta dentro de sí mismo sin fin.
 *
 * Todo lo que pinta un documento dentro de otro pasa por `Frontend::get_builder_content()` del núcleo: la Plantilla de
 * PRO, el código corto `[elementor-template]`, el widget de WordPress de la biblioteca, cada Elemento de bucle de las
 * Cuadrículas y Carruseles de bucle (de PRO y propios, por `print_content()`), el contenido de una entrada en las
 * Entradas y el Contenido de la entrada. El núcleo sólo corta el caso directo (la plantilla igual a la entrada en curso,
 * en `get_builder_content_for_display()`). Una plantilla que se incluye a sí misma a través de otra, o un Elemento de
 * bucle con una Cuadrícula que usa ese mismo Elemento, se repetían sin fin hasta agotar la memoria («Allowed memory size
 * … exhausted» en cualquier parte del pintado de un widget, a menudo en `Widget_Base::get_stack()`), o tumbaban el
 * proceso. Los widgets propios con plantillas ya tenían su guarda; ésta cubre todos los caminos.
 *
 * Qué se corta: un documento que ya se está pintando más arriba **para la misma entrada en curso** (ahí no hay avance:
 * sería sin fin). Si la entrada cambió (un Elemento de bucle con una Cuadrícula de hijos que usa el mismo Elemento: un
 * árbol de categorías o de páginas hijas), se deja anidar, hasta `MAX_DEPTH` veces el mismo documento en la cadena y
 * `MAX_NESTED` pintados anidados así dentro de un mismo documento raíz (una Cuadrícula de «las últimas entradas» dentro
 * de su propio Elemento no termina sola y crecería sin medida a lo ancho); la cuenta vuelve a cero cuando ese documento
 * raíz termina, así que un proceso que pinta muchas páginas (cron, feeds, indexadores) no se va quedando sin margen.
 * El primer corte de la petición deja una línea en el registro de errores (sólo ids de documento y el motivo).
 *
 * Cómo, con las acciones del núcleo emparejadas:
 * - `elementor/frontend/builder_content_data` (justo antes del último lugar, con los datos ya definitivos; el último es
 *   de `Pro_Gate`, que así ve los datos vacíos de lo cortado) decide: `[]` si se corta, y el núcleo sale sin búfer, sin
 *   CSS y sin la acción final. Si no se corta y hay datos, lo deja pendiente.
 * - `elementor/frontend/before_get_builder_content` (sólo la dispara `get_builder_content()`, justo después del filtro)
 *   anota lo pendiente; un documento vacío o cortado no se anota (el núcleo no dispara la acción final para él).
 * - `elementor/frontend/get_builder_content` (al terminar) quita la anotación de ese documento y lo que hubiera quedado
 *   encima de ella.
 * - Una excepción a media pintura deja una anotación huérfana (sin acción final). Sólo importa cuando el mismo documento
 *   se vuelve a pedir: entonces, antes de cortar, se confirma con la pila de llamadas qué `get_builder_content()` siguen
 *   abiertos y se descartan las anotaciones que ya no lo están. Si la pila no muestra ningún `get_builder_content()`
 *   (el núcleo cambió de forma), no se descarta nada: mejor seguir cortando que dejar pasar una recursión sin fin. No depende de los búferes: un widget que deja un
 *   `ob_start()` abierto o quien atrapa la excepción sin cerrarlos no cambia nada.
 *
 * Pintar la misma plantilla varias veces seguidas (un Elemento de bucle por cada entrada, la cabecera y una plantilla
 * repetida) no cambia: sólo se corta lo anidado.
 */
final class Render_Guard {
	/** Veces que el mismo documento puede estar abierto a la vez en la cadena de pintado (con entradas distintas). */
	const MAX_DEPTH = 8;

	/** Pintados anidados de un documento ya abierto (con otra entrada) dentro de un mismo documento raíz. */
	const MAX_NESTED = 500;

	/** Prioridad del filtro: justo antes de `Pro_Gate::capture_data()` (PHP_INT_MAX). */
	const PRIORITY = PHP_INT_MAX - 1;

	/** @var bool */
	private static $initialized = false;

	/** @var array<int, array{0:int,1:int,2:int}> Documentos que se están pintando: [ id pedido, id del documento, entrada en curso ]. */
	private static $stack = array();

	/** @var array{0:int,1:int}|null Lo que dejó el filtro para la acción que lo sigue: [ id, entrada en curso ]. */
	private static $pending = null;

	/** @var int Documento que cortó la última decisión (0 si no cortó). */
	private static $cut = 0;

	/** @var int Pintados anidados permitidos bajo el documento raíz en curso (para `MAX_NESTED`). */
	private static $nested = 0;

	/** @var bool Ya se dejó la línea del registro en esta petición. */
	private static $logged = false;

	/** @var int Veces que se cortó un documento en esta petición (para las pruebas). */
	public static $blocked = 0;

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'elementor/frontend/builder_content_data', array( __CLASS__, 'check' ), self::PRIORITY, 2 );
		add_action( 'elementor/frontend/before_get_builder_content', array( __CLASS__, 'enter' ), PHP_INT_MIN, 1 );
		add_action( 'elementor/frontend/get_builder_content', array( __CLASS__, 'leave' ), PHP_INT_MIN, 1 );
	}

	/**
	 * Antes de pintar `$post_id`: `[]` si ya se está pintando más arriba para la misma entrada (o pasó los topes); si
	 * no, los datos tal cual.
	 *
	 * @param mixed      $data    Elementos del documento.
	 * @param int|string $post_id Documento que se va a pintar.
	 * @return mixed
	 */
	public static function check( $data, $post_id = 0 ) {
		$id            = (int) $post_id;
		self::$cut     = 0;
		self::$pending = null;
		if ( $id <= 0 || empty( $data ) ) {
			return $data;
		}
		$post = self::current_post();
		if ( self::open( $id ) ) {
			self::drop_orphans();
			if ( self::open( $id ) ) {
				$reason = self::must_cut( $id, $post );
				if ( '' !== $reason ) {
					++self::$blocked;
					self::$cut = $id;
					self::log( $id, $reason );
					return array();
				}
				++self::$nested;
			}
		}
		self::$pending = array( $id, $post );
		return $data;
	}

	/**
	 * `get_builder_content()` empieza a pintar `$document`: se anota si el filtro lo dejó pasar con datos.
	 *
	 * @param mixed $document Documento del núcleo.
	 */
	public static function enter( $document = null ): void {
		$pending       = self::$pending;
		self::$pending = null;
		if ( null === $pending ) {
			return;
		}
		$doc           = self::document_id( $document );
		self::$stack[] = array( $pending[0], $doc ? $doc : $pending[0], $pending[1] );
	}

	/**
	 * `get_builder_content()` terminó de pintar `$document`: se quita su anotación (la más reciente) y lo que hubiera
	 * quedado encima (huérfanas de una excepción atrapada dentro de él).
	 *
	 * @param mixed $document Documento del núcleo.
	 */
	public static function leave( $document = null ): void {
		self::$cut = 0;
		$doc       = self::document_id( $document );
		for ( $i = count( self::$stack ) - 1; $i >= 0; $i-- ) {
			if ( $doc > 0 && ( self::$stack[ $i ][1] === $doc || self::$stack[ $i ][0] === $doc ) ) {
				array_splice( self::$stack, $i );
				if ( ! self::$stack ) {
					self::$nested = 0; // Terminó el documento raíz: la cuenta de anidados es por raíz, no por proceso.
				}
				return;
			}
		}
	}

	/**
	 * La última petición de `$post_id` a `get_builder_content()` la cortó la guarda (y no un documento sin datos). Para
	 * el Contenido de la entrada: si se cortó, no imprime el texto crudo de la entrada en su lugar. Se consume al leer.
	 *
	 * @param int|string $post_id Documento.
	 */
	public static function was_cut( $post_id ): bool {
		$cut       = self::$cut;
		self::$cut = 0;
		return $cut > 0 && (int) $post_id === $cut;
	}

	/** ¿`$id` está anotado como abierto? */
	private static function open( int $id ): bool {
		foreach ( self::$stack as $frame ) {
			if ( $frame[0] === $id ) {
				return true;
			}
		}
		return false;
	}

	/** Motivo del corte ('' si no se corta): misma entrada en curso, o pasados los topes de profundidad o de anidados. */
	private static function must_cut( int $id, int $post ): string {
		$depth = 0;
		foreach ( self::$stack as $frame ) {
			if ( $frame[0] === $id ) {
				if ( $frame[2] === $post ) {
					return 'misma entrada';
				}
				++$depth;
			}
		}
		if ( $depth >= self::MAX_DEPTH ) {
			return 'profundidad ' . self::MAX_DEPTH;
		}
		return self::$nested >= self::MAX_NESTED ? 'anidados ' . self::MAX_NESTED : '';
	}

	/** Una línea por petición en el registro de errores, con el primer corte: sólo ids de documento y el motivo. */
	private static function log( int $id, string $reason ): void {
		if ( self::$logged || ! function_exists( 'error_log' ) ) {
			return;
		}
		self::$logged = true;
		$chain        = implode( ' > ', array_map( static function ( $frame ) { return (string) $frame[0]; }, self::$stack ) );
		error_log( sprintf( 'DIGITALÍSIMO Elements: se cortó el pintado del documento %d dentro de sí mismo (%s; abiertos: %s). Se registra sólo el primero de la petición.', $id, $reason, $chain ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- rastro de un corte, una vez por petición.
	}

	/**
	 * Descarta las anotaciones cuyo `get_builder_content()` ya no está abierto (una excepción las dejó sin la acción
	 * final). Sólo corre cuando un documento anotado se vuelve a pedir: lo normal no paga la pila de llamadas.
	 */
	private static function drop_orphans(): void {
		$live   = array();
		$frames = debug_backtrace( 0 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- se necesitan los ids pedidos.
		$skip   = false;
		$seen   = false;
		foreach ( $frames as $frame ) {
			$function = $frame['function'] ?? '';
			$builder  = 'get_builder_content' === $function && isset( $frame['class'], $frame['args'][0] );
			$seen     = $seen || $builder;
			if ( $skip ) {
				// Quien llamó al filtro es el pintado que se está decidiendo: todavía no está abierto.
				$skip = false;
				if ( $builder ) {
					continue;
				}
			}
			if ( 'apply_filters' === $function && ! isset( $frame['class'] ) && 'elementor/frontend/builder_content_data' === ( $frame['args'][0] ?? null ) ) {
				$skip = true;
			} elseif ( $builder ) {
				$live[] = (int) $frame['args'][0];
			}
		}
		if ( ! $seen ) {
			return; // Ni el pintado en curso aparece en la pila: la suposición no vale aquí y no se descarta nada.
		}
		$live = array_reverse( $live ); // Del más externo al más interno, como la pila de anotaciones.
		$kept = array();
		$at   = 0;
		foreach ( self::$stack as $frame ) {
			for ( $j = $at, $n = count( $live ); $j < $n; $j++ ) {
				if ( $live[ $j ] === $frame[0] ) {
					$kept[] = $frame;
					$at     = $j + 1;
					break;
				}
			}
		}
		self::$stack = $kept;
	}

	/** Entrada en curso (la de la Cuadrícula de bucle, la de la página): 0 si no hay. */
	private static function current_post(): int {
		return function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
	}

	/** @param mixed $document */
	private static function document_id( $document ): int {
		return is_object( $document ) && method_exists( $document, 'get_main_id' ) ? (int) $document->get_main_id() : 0;
	}

	/** Para las pruebas: vuelve al estado inicial. */
	public static function reset(): void {
		self::$stack   = array();
		self::$pending = null;
		self::$cut     = 0;
		self::$nested  = 0;
		self::$logged  = false;
		self::$blocked = 0;
	}

	/** Para las pruebas: ids que se están pintando, del más externo al más interno. */
	public static function rendering(): array {
		return array_map( static function ( $frame ) { return $frame[0]; }, self::$stack );
	}
}
