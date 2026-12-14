<?php
namespace Digitalisimo\Elements\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Un documento del constructor nunca se pinta dentro de sí mismo.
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
 * Cómo: `elementor/frontend/builder_content_data` (al final, con los datos ya definitivos) devuelve `[]` si el documento
 * ya se está pintando más arriba, y el núcleo lo deja vacío (sin CSS ni marcado). `elementor/frontend/
 * before_get_builder_content`, que sólo dispara `get_builder_content()` (el filtro lo usan también los componentes y
 * `Source_Local::get_template_data()`, que no pintan con él), anota el documento que empieza a pintarse, y
 * `elementor/frontend/get_builder_content` (al terminar) lo quita. Cada anotación guarda el nivel de `ob_start()` en que
 * se hizo: el núcleo pinta dentro de un búfer propio, así que mientras un documento se pinta el nivel es mayor; si una
 * excepción cortó el pintado (o el documento no tenía nada que pintar), su búfer ya se cerró o nunca se abrió y la
 * anotación se descarta sola, sin bloquear la siguiente vez que esa plantilla se pinte en la misma petición.
 *
 * Pintar la misma plantilla varias veces seguidas (un Elemento de bucle por cada entrada, la cabecera y una plantilla
 * repetida) no cambia: sólo se corta lo anidado.
 */
final class Render_Guard {
	/** @var bool */
	private static $initialized = false;

	/** @var array<int, array{0:int,1:int}> Documentos que se están pintando: [ id, nivel de búfer al empezar ]. */
	private static $stack = array();

	/** @var int Veces que se cortó un documento que se incluía a sí mismo en esta petición (para las pruebas). */
	public static $blocked = 0;

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'elementor/frontend/builder_content_data', array( __CLASS__, 'check' ), PHP_INT_MAX, 2 );
		add_action( 'elementor/frontend/before_get_builder_content', array( __CLASS__, 'enter' ), PHP_INT_MIN, 1 );
		add_action( 'elementor/frontend/get_builder_content', array( __CLASS__, 'leave' ), PHP_INT_MIN, 0 );
	}

	/**
	 * Antes de pintar `$post_id`: `[]` si ya se está pintando más arriba (no se pinta); si no, los datos tal cual.
	 *
	 * @param mixed      $data    Elementos del documento.
	 * @param int|string $post_id Documento que se va a pintar.
	 * @return mixed
	 */
	public static function check( $data, $post_id = 0 ) {
		$id = (int) $post_id;
		if ( $id <= 0 || empty( $data ) ) {
			return $data;
		}
		self::prune( ob_get_level() );
		foreach ( self::$stack as $frame ) {
			if ( $frame[0] === $id ) {
				++self::$blocked;
				return array();
			}
		}
		return $data;
	}

	/**
	 * `get_builder_content()` empieza a pintar `$document`: se anota con el nivel de búfer de ahora.
	 *
	 * @param mixed $document Documento del núcleo.
	 */
	public static function enter( $document = null ): void {
		$id = is_object( $document ) && method_exists( $document, 'get_main_id' ) ? (int) $document->get_main_id() : 0;
		self::prune( ob_get_level() );
		if ( $id > 0 ) {
			self::$stack[] = array( $id, ob_get_level() );
		}
	}

	/** Al terminar de pintar: el búfer del documento ya se cerró, así que se quita con lo que quedara dentro de él. */
	public static function leave(): void {
		self::prune( ob_get_level() );
	}

	/** Quita las anotaciones cuyo búfer ya se cerró (nivel actual igual o menor que el que había al anotarlas). */
	private static function prune( int $level ): void {
		while ( self::$stack ) {
			$last = end( self::$stack );
			if ( $last[1] < $level ) {
				break;
			}
			array_pop( self::$stack );
		}
	}

	/** Para las pruebas: vuelve al estado inicial. */
	public static function reset(): void {
		self::$stack   = array();
		self::$blocked = 0;
	}

	/** Para las pruebas: ids que se están pintando, del más externo al más interno. */
	public static function rendering(): array {
		return array_map( static function ( $frame ) { return $frame[0]; }, self::$stack );
	}
}
