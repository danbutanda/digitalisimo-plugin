<?php
namespace Digitalisimo\Elements\Store\Mcp;

use Digitalisimo\Elements\Mcp\Confirm;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/digitalisimo-mcp/class-confirm.php';

/**
 * Ejecuta una herramienta de Tienda: permiso (también aquí, no sólo en `WP_Ability`), la API de DIGITALÍSIMO Tienda y
 * la bitácora de escrituras. La bitácora (`LOG`, opción del sitio sin carga automática, las últimas `LOG_MAX`) lleva
 * fecha UTC, ID del usuario, herramienta, acción, el módulo o el ID de la regla, del cambio, del grupo (g…), del producto
 * (p…), del pedido (o…), de la oferta (of…) o de la campaña (c…), si fue simulación, el resultado y su código: nunca
 * condiciones, montos, descuentos, códigos postales, códigos de pedido o de cupón ni otros valores.
 *
 * Todo lo que estas herramientas cambian (en el chat del Asistente cada cambio suyo pide la casilla) va en dos pasos por
 * el MCP (decisión del dueño del 2026-12-04, `Mcp\Confirm`): `call()` es la entrada de las herramientas. Leer y simular
 * (`dry_run`) siguen en una llamada.
 */
final class Executor {
	const LOG     = 'digitalisimo_elements_store_mcp_log';
	const LOG_MAX = 200;

	/** Cómo se dice cada acción que escribe, para la primera respuesta del segundo paso en un sitio sin IA Tools. */
	const SAYS = array(
		'enable'     => 'encender el módulo',
		'disable'    => 'apagar el módulo',
		'create'     => 'crear algo en',
		'update'     => 'cambiar',
		'delete'     => 'borrar algo de',
		'restore'    => 'sacar algo de la papelera de',
		'undo'       => 'deshacer un cambio anterior en',
		'import'     => 'importar',
		'settings'   => 'cambiar los ajustes de',
		'assign'     => 'cambiar lo asignado en',
		'checkin'    => 'registrar una entrada con',
		'checkout'   => 'registrar una salida con',
		'complete'   => 'marcar un pedido como entregado con',
		'regenerate' => 'cambiar el código de un pedido (el que tiene el cliente deja de servir) en',
	);

	/** Lo que toca cada herramienta, dicho en llano. */
	const WHAT = array(
		'modules'   => 'de tu tienda',
		'rules'     => 'las reglas de pago y envío de tu tienda',
		'addons'    => 'los complementos de producto de tu tienda',
		'codes'     => 'los códigos por pedido de tu tienda',
		'offers'    => 'las ofertas de tu tienda',
		'campaigns' => 'las campañas de cupones de tu tienda',
	);

	/** La entrada de una herramienta de Tienda por el MCP: lo que cambia algo pide antes el segundo paso. @return array|\WP_Error */
	public static function call( string $tool, $input ) {
		return Confirm::call(
			Tools::id( $tool ),
			$input,
			static function ( $clean ) use ( $tool ) {
				return self::run( $tool, $clean );
			}
		);
	}

	/**
	 * Para `Mcp\Confirm`: null si la llamada no es un cambio que se vaya a hacer (lee, simula, no vale, no hay permiso o
	 * Tienda o su módulo no están: `run()` responde lo de siempre); si lo es, pide el segundo paso.
	 *
	 * @return array|null
	 */
	public static function confirm_spec( string $tool, array $input ) {
		$action = isset( $input['action'] ) && is_string( $input['action'] ) ? $input['action'] : '';
		if ( ! in_array( $tool, Tools::TOOLS, true ) || ! in_array( $action, Tools::ACTIONS[ $tool ], true ) || ! Tools::is_write( $tool, $action, $input ) || ! empty( $input['dry_run'] ) ) {
			return null;
		}
		if ( array_diff( array_keys( $input ), array_keys( Tools::input_schema( $tool )['properties'] ) ) || true !== self::permission( $tool, $input ) || ! Tools::store_ready() ) {
			return null;
		}
		if ( 'modules' === $tool ) {
			$module = isset( $input['module'] ) && is_string( $input['module'] ) ? $input['module'] : '';
			if ( ! \Digitalisimo\Store\Modules::can_toggle( $module ) ) {
				return null;
			}
			$what = '«' . substr( (string) preg_replace( '/[^a-z0-9_-]/i', '', $module ), 0, 40 ) . '» ' . self::WHAT['modules'];
		} elseif ( ! Tools::module_ready( $tool ) ) {
			return null;
		} else {
			$what = self::WHAT[ $tool ];
		}
		return array(
			'needs'    => true,
			'text'     => 'Voy a ' . ( self::SAYS[ $action ] ?? 'hacer un cambio en' ) . ' ' . $what . '.',
			'final'    => in_array( $action, array( 'delete', 'regenerate', 'checkin', 'checkout', 'complete' ), true ) ? 'Cambia lo que ven o pueden hacer tus clientes: puede no tener vuelta atrás.' : 'Cambia lo que ven tus clientes en la tienda.',
			'label'    => 'Sí, entiendo y quiero hacerlo.',
			'undo'     => false,
			'resolved' => null,
		);
	}


	/** @return true|\WP_Error */
	public static function permission( string $tool, $input = null ) {
		$caps = Tools::capabilities( $tool, is_array( $input ) && isset( $input['action'] ) && is_string( $input['action'] ) ? $input['action'] : '' );
		foreach ( $caps as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return new \WP_Error(
			'digitalisimo_store_mcp_forbidden',
			sprintf( 'Tu usuario no tiene permiso para esto: hace falta la capacidad «%s».', implode( '» o «', $caps ) ),
			array( 'status' => 403 )
		);
	}

	/** @return array|\WP_Error */
	public static function run( string $tool, $input ) {
		$input  = is_object( $input ) ? json_decode( wp_json_encode( $input ), true ) : $input;
		$input  = is_array( $input ) ? $input : array();
		$action = isset( $input['action'] ) && is_string( $input['action'] ) ? $input['action'] : '';
		if ( ! in_array( $tool, Tools::TOOLS, true ) || ! in_array( $action, Tools::ACTIONS[ $tool ], true ) ) {
			return new \WP_Error( 'digitalisimo_store_mcp_action', 'Acción no válida. Usa: ' . ( isset( Tools::ACTIONS[ $tool ] ) ? implode( ', ', Tools::ACTIONS[ $tool ] ) : '' ) . '.', array( 'status' => 400 ) );
		}
		$extra = array_diff( array_keys( $input ), array_keys( Tools::input_schema( $tool )['properties'] ) );
		if ( $extra ) {
			return new \WP_Error( 'digitalisimo_store_mcp_input', 'Parámetros desconocidos: ' . implode( ', ', $extra ) . '.', array( 'status' => 400 ) );
		}
		$write   = Tools::is_write( $tool, $action, $input );
		$dry     = ! empty( $input['dry_run'] );
		$allowed = self::permission( $tool, $input );
		if ( true !== $allowed ) {
			if ( $write ) {
				self::log( $tool, $action, '', $dry, 'denied', 'forbidden' );
			}
			return $allowed;
		}
		if ( ! Tools::store_ready() ) {
			return new \WP_Error( 'digitalisimo_store_mcp_inactive', 'DIGITALÍSIMO Tienda no está activo en este sitio (o es una versión sin estas herramientas): actívalo o actualízalo.', array( 'status' => 503 ) );
		}
		if ( 'modules' === $tool ) {
			if ( 'list' === $action ) {
				return array( 'ok' => true, 'modules' => \Digitalisimo\Store\Modules::overview() );
			}
			if ( 'log' === $action ) {
				return self::log_page( (int) ( $input['page'] ?? 1 ), (int) ( $input['per_page'] ?? 20 ) );
			}
			$module = isset( $input['module'] ) && is_string( $input['module'] ) ? $input['module'] : '';
			if ( ! \Digitalisimo\Store\Modules::can_toggle( $module ) ) {
				return new \WP_Error( 'digitalisimo_store_module_capability', 'Encender o apagar este módulo es como activar o desactivar un plugin: hace falta poder activar plugins o administrar el sitio.', array( 'status' => 403 ) );
			}
			$result = 'enable' === $action ? \Digitalisimo\Store\Modules::enable( $module, $dry ) : \Digitalisimo\Store\Modules::disable( $module, ! empty( $input['confirm'] ), $dry );
			self::log( $tool, $action, $module, $dry, is_wp_error( $result ) ? 'error' : 'ok', is_wp_error( $result ) ? $result->get_error_code() : '' );
			return $result;
		}
		if ( ! Tools::module_ready( $tool ) ) {
			$names = array( 'rules' => 'Reglas de pago y envío', 'addons' => 'Complementos de producto', 'codes' => 'Códigos QR por pedido', 'offers' => 'Ofertas', 'campaigns' => 'Campañas de cupones' );
			return new \WP_Error( 'digitalisimo_store_mcp_module_off', sprintf( 'El módulo «%1$s» está apagado o dormido: enciéndelo con digitalisimo-store/modules (action enable, module %2$s).', $names[ $tool ], Tools::MODULES[ $tool ] ), array( 'status' => 409 ) );
		}
		$result = call_user_func( array( Tools::APIS[ $tool ], 'run' ), $action, $input );
		if ( $write ) {
			self::log( $tool, $action, self::object_of( $tool, $input, $result, $dry ), $dry, is_wp_error( $result ) ? 'error' : 'ok', is_wp_error( $result ) ? $result->get_error_code() : '' );
		}
		return $result;
	}

	/**
	 * Lo que se anota de una escritura: el ID de la regla, del cambio, del grupo, del producto o del pedido (nunca un
	 * código de pedido: es lo que abre la puerta).
	 */
	private static function object_of( string $tool, array $input, $result, bool $dry ): string {
		if ( isset( $input['change_id'] ) && is_string( $input['change_id'] ) ) {
			return $input['change_id'];
		}
		if ( 'rules' === $tool ) {
			if ( isset( $input['rule_id'] ) && is_string( $input['rule_id'] ) ) {
				return $input['rule_id'];
			}
			return is_array( $result ) && isset( $result['rule']['id'] ) && ! $dry ? (string) $result['rule']['id'] : '';
		}
		if ( 'addons' === $tool ) {
			if ( ! empty( $input['group_id'] ) ) {
				return 'g' . absint( $input['group_id'] );
			}
			if ( ! empty( $input['product_id'] ) ) {
				return 'p' . absint( $input['product_id'] );
			}
			return is_array( $result ) && isset( $result['group']['id'] ) && ! $dry ? 'g' . (int) $result['group']['id'] : '';
		}
		if ( 'offers' === $tool ) {
			if ( isset( $input['offer_id'] ) && is_string( $input['offer_id'] ) ) {
				return $input['offer_id'];
			}
			return is_array( $result ) && isset( $result['offer']['id'] ) && ! $dry ? (string) $result['offer']['id'] : '';
		}
		if ( 'campaigns' === $tool ) {
			if ( ! empty( $input['campaign_id'] ) ) {
				return 'c' . absint( $input['campaign_id'] );
			}
			return is_array( $result ) && ! empty( $result['campaign']['id'] ) && ! $dry ? 'c' . (int) $result['campaign']['id'] : '';
		}
		if ( 'codes' === $tool ) {
			if ( is_array( $result ) && isset( $result['order']['id'] ) ) {
				return 'o' . (int) $result['order']['id'];
			}
			return ! empty( $input['order_id'] ) ? 'o' . absint( $input['order_id'] ) : '';
		}
		return '';
	}

	/** Una entrada de la bitácora: sólo identificadores con forma conocida, nunca valores. */
	public static function log( string $tool, string $action, string $object, bool $dry, string $result, string $code ): void {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$entry   = array(
			'time'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'user'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			'tool'    => $tool,
			'action'  => $action,
			'object'  => preg_match( '/^[a-z][a-z0-9_]{0,30}$/', $object ) ? $object : '',
			'dry_run' => $dry,
			'result'  => in_array( $result, array( 'ok', 'error', 'denied' ), true ) ? $result : 'error',
			'code'    => substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $code ) ), 0, 80 ),
		);
		$entries = get_option( self::LOG, array() );
		$entries = is_array( $entries ) ? $entries : array();
		array_unshift( $entries, $entry );
		$entries = array_slice( $entries, 0, self::LOG_MAX );
		if ( false === get_option( self::LOG, false ) ) {
			add_option( self::LOG, $entries, '', false );
		} else {
			update_option( self::LOG, $entries, false );
		}
	}

	private static function log_page( int $page, int $per_page ): array {
		$entries = get_option( self::LOG, array() );
		$entries = is_array( $entries ) ? array_values( $entries ) : array();
		$per     = max( 1, min( 100, $per_page ) );
		$page    = max( 1, $page );
		return array(
			'ok'          => true,
			'data'        => array_slice( $entries, ( $page - 1 ) * $per, $per ),
			'total'       => count( $entries ),
			'page'        => $page,
			'per_page'    => $per,
			'total_pages' => (int) ceil( count( $entries ) / $per ),
		);
	}
}
