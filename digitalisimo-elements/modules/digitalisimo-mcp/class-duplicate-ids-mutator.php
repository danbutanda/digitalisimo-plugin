<?php
namespace Digitalisimo\Elements\Mcp;

use Elementor\Core\Utils\Document\Document_Mutator;

defined( 'ABSPATH' ) || exit;

/**
 * El `Document_Mutator` del núcleo que además anota los ids que reparte al duplicar (`Input_Normalize`). Sólo se carga
 * cuando la clase del núcleo existe; nada de `elementor/` se edita. `duplicate()` del núcleo
 * (`core/utils/document/document-mutator.php`) copia el nodo con `insert_subtree()`, que reparte ids nuevos con
 * `generate_ids_recursive()`: primero el del nodo y luego los de sus hijos, en orden (preorden), cada uno con
 * `generate_id()`. Aquí se anotan esos ids y se emparejan con los del original en el mismo orden.
 */
final class Duplicate_Ids_Mutator extends Document_Mutator {
	/** @var bool */
	private $capturing = false;

	/** @var string[] */
	private $captured = array();

	/** @var array<int, array{source:string, root:string, map:array<string,string>}> Una fila por copia hecha, en orden. */
	private $log = array();

	public static function make(): self {
		$plugin = \Elementor\Plugin::$instance;
		return new self( $plugin->elements_manager ?? null, $plugin->widgets_manager ?? null );
	}

	public function generate_id(): string {
		$id = parent::generate_id();
		if ( $this->capturing ) {
			$this->captured[] = $id;
		}
		return $id;
	}

	public function duplicate( array $tree, string $id ) {
		$this->capturing = true;
		$this->captured  = array();
		try {
			$result = parent::duplicate( $tree, $id );
		} finally {
			$this->capturing = false;
		}
		if ( is_array( $result ) && ! empty( $this->captured ) ) {
			$source = $this->find_by_id( $tree, $id );
			$old    = is_array( $source ) ? self::preorder( $source ) : array();
			$map    = count( $old ) === count( $this->captured ) ? array_combine( $old, $this->captured ) : array( $id => $this->captured[0] );
			$this->log[] = array(
				'source' => $id,
				'root'   => $this->captured[0],
				'map'    => $map,
			);
		}
		$this->captured = array();
		return $result;
	}

	/** @return array<int, array{source:string, root:string, map:array<string,string>}> */
	public function copies(): array {
		return $this->log;
	}

	/** Los ids del nodo y sus descendientes en el orden en que el núcleo les da ids nuevos. */
	private static function preorder( array $node ): array {
		$ids = array( (string) ( $node['id'] ?? '' ) );
		if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
			foreach ( $node['elements'] as $child ) {
				if ( is_array( $child ) ) {
					$ids = array_merge( $ids, self::preorder( $child ) );
				}
			}
		}
		return $ids;
	}
}
