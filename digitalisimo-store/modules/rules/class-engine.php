<?php
/**
 * Reglas de pago y envío: el cálculo, sin WordPress (docs/TIENDA.md §2.1, módulo `rules`).
 *
 * Una regla limpia (ver Rules::normalize()) tiene:
 * - target: payment (formas de pago), shipping (envíos) o destination (destinos a los que no se envía);
 * - action: hide (ocultar los elegidos cuando se cumplen las condiciones), show (mostrarlos SÓLO cuando se cumplen) o,
 *   en destination, block (no dejar pagar si se cumplen, con su mensaje);
 * - items: IDs de formas de pago o de envíos («flat_rate» abarca todas sus instancias, «flat_rate:3» sólo ésa);
 * - match (all o any) y conditions (las del motor común, Digitalisimo\Store\Conditions).
 * Las reglas apagadas o en la papelera no cuentan. Una forma de pago o envío queda oculta si CUALQUIER regla la oculta.
 */
namespace Digitalisimo\Store\Rules;

use Digitalisimo\Store\Conditions;

defined( 'ABSPATH' ) || exit;

final class Engine {
	/**
	 * Qué se ve de una lista de formas de pago o de envíos, y por qué.
	 *
	 * @param string   $target payment o shipping.
	 * @param string[] $items  IDs disponibles (pasarelas o tarifas).
	 * @param array    $rules  Reglas limpias.
	 * @param array    $ctx    Contexto del motor de condiciones.
	 * @return array array( 'visible' => string[], 'hidden' => array( id => string[] ids de regla ), 'trace' => array )
	 */
	public static function filter( $target, array $items, array $rules, array $ctx ) {
		$hidden = array();
		$trace  = array();
		foreach ( $rules as $rule ) {
			if ( ! self::active( $rule ) || $target !== $rule['target'] ) {
				continue;
			}
			$result  = Conditions::evaluate( $rule['conditions'], $rule['match'], $ctx );
			$applies = 'show' === $rule['action'] ? ! $result['match'] : $result['match'];
			$touched = array();
			foreach ( $items as $item ) {
				if ( Conditions::item_matches( (string) $item, $rule['items'] ) ) {
					$touched[] = (string) $item;
					if ( $applies ) {
						$hidden[ (string) $item ][] = $rule['id'];
					}
				}
			}
			$trace[] = array(
				'rule'       => $rule['id'],
				'name'       => $rule['name'],
				'action'     => $rule['action'],
				'conditions' => $result['match'],
				'applies'    => $applies,
				'hides'      => $applies ? $touched : array(),
				'details'    => $result['details'],
			);
		}
		$visible = array();
		foreach ( $items as $item ) {
			if ( ! isset( $hidden[ (string) $item ] ) ) {
				$visible[] = (string) $item;
			}
		}
		return array( 'visible' => $visible, 'hidden' => $hidden, 'trace' => $trace );
	}

	/**
	 * Reglas de destino que bloquean este contexto, con su mensaje.
	 *
	 * @param array $rules Reglas limpias.
	 * @param array $ctx   Contexto.
	 * @return array array( array( 'rule' => id, 'message' => texto, 'details' => … ) )
	 */
	public static function blocked( array $rules, array $ctx ) {
		$out = array();
		foreach ( $rules as $rule ) {
			if ( ! self::active( $rule ) || 'destination' !== $rule['target'] ) {
				continue;
			}
			$result = Conditions::evaluate( $rule['conditions'], $rule['match'], $ctx );
			if ( $result['match'] && $rule['conditions'] ) {
				$out[] = array(
					'rule'    => $rule['id'],
					'name'    => $rule['name'],
					'message' => '' !== $rule['message'] ? $rule['message'] : 'Por ahora no enviamos a esta dirección.',
					'details' => $result['details'],
				);
			}
		}
		return $out;
	}

	/** ¿Cuenta la regla? Encendida y fuera de la papelera. */
	public static function active( array $rule ) {
		return ! empty( $rule['enabled'] ) && empty( $rule['deleted'] );
	}
}
