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
		'enable'     => 'encender',
		'disable'    => 'apagar',
		'create'     => 'crear',
		'update'     => 'cambiar',
		'delete'     => 'mandar a la papelera',
		'restore'    => 'sacar de la papelera',
		'undo'       => 'deshacer un cambio anterior en',
		'import'     => 'importar a',
		'settings'   => 'cambiar los ajustes de',
		'assign'     => 'cambiar',
		'checkin'    => 'registrar la entrada de',
		'checkout'   => 'registrar la salida de',
		'complete'   => 'marcar como entregado',
		'regenerate' => 'cambiar el código de',
	);

	/** Lo que toca cada herramienta, dicho en llano: [una cosa suya, todas]. */
	const WHAT = array(
		'modules'   => array( 'el módulo', 'los módulos de tu tienda' ),
		'rules'     => array( 'la regla de pago y envío', 'las reglas de pago y envío de tu tienda' ),
		'addons'    => array( 'el grupo de complementos de producto', 'los complementos de producto de tu tienda' ),
		'codes'     => array( 'el pedido', 'los códigos por pedido de tu tienda' ),
		'offers'    => array( 'la oferta', 'las ofertas de tu tienda' ),
		'campaigns' => array( 'la campaña de cupones', 'las campañas de cupones de tu tienda' ),
	);

	/** Dónde viene, en la entrada y en la respuesta de `get`, lo que toca cada herramienta: [ID, datos nuevos, respuesta]. */
	const KEYS = array(
		'rules'     => array( 'rule_id', 'rule', 'rule' ),
		'addons'    => array( 'group_id', 'group', 'group' ),
		'offers'    => array( 'offer_id', 'offer', 'offer' ),
		'campaigns' => array( 'campaign_id', 'campaign', 'campaign' ),
	);

	/**
	 * Acciones que un DIGITALÍSIMO Tienda anterior ejecutaba aunque llegara `dry_run` (revisión crítica del 2026-12-04):
	 * sólo se le manda esa simulación si su API dice que la respeta (`SIMULATES`).
	 */
	const UNSIMULATED = array( 'rules' => array( 'restore', 'undo' ) );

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
		} elseif ( ! Tools::module_ready( $tool ) ) {
			return null;
		}
		list( $what, $seen ) = self::subject( $tool, $action, $input );
		$final               = 'Cambia lo que ven tus clientes en la tienda.';
		if ( 'campaigns' === $tool && 'delete' === $action ) {
			$final = 'La campaña se borra para siempre; sus cupones siguen valiendo, ya sin sus fechas ni su límite.';
		} elseif ( 'regenerate' === $action ) {
			$final = 'El código que el cliente tiene impreso o en su correo deja de servir.';
		} elseif ( in_array( $action, array( 'checkin', 'checkout', 'complete' ), true ) ) {
			$final = 'Queda anotado en el pedido.';
		} elseif ( in_array( $action, array( 'delete', 'disable' ), true ) ) {
			$final = 'Deja de aplicarse en tu tienda; no se borra: se puede recuperar.';
		}
		return array(
			'needs'    => true,
			// Una campaña no tiene papelera: se borra. «de el pedido» es «del pedido».
			'text'     => str_replace( ' de el ', ' del ', 'Voy a ' . ( 'campaigns' === $tool && 'delete' === $action ? 'borrar' : ( self::SAYS[ $action ] ?? 'hacer un cambio en' ) ) . ' ' . $what . '.' ),
			'final'    => $final,
			'label'    => 'Sí, entiendo y quiero hacerlo.',
			'undo'     => false,
			// Lo que se mostró de lo guardado: si cambia entre la primera llamada y la segunda, el código no vale.
			'resolved' => $seen,
		);
	}

	/**
	 * De qué se trata un cambio, por su nombre (sin IA Tools no hay tarjeta que lo diga): «la regla de pago y envío
	 * «Sin contra entrega lejos»», «el pedido 900», «el módulo «codes»». Sólo lee (`get` y `lookup` de la API de Tienda).
	 *
	 * @return array{0:string,1:mixed} La frase y lo leído de lo guardado (para la huella del código).
	 */
	private static function subject( string $tool, string $action, array $input ): array {
		list( $one, $all ) = self::WHAT[ $tool ];
		$quote             = static function ( $text ): string {
			return '«' . substr( trim( (string) preg_replace( '/[«»\s]+/u', ' ', wp_strip_all_tags( (string) $text ) ) ), 0, 80 ) . '»';
		};
		if ( 'modules' === $tool ) {
			return array( $one . ' ' . $quote( isset( $input['module'] ) && is_string( $input['module'] ) ? preg_replace( '/[^a-z0-9_-]/i', '', $input['module'] ) : '' ) . ' de tu tienda', null );
		}
		if ( in_array( $action, array( 'undo', 'import', 'settings' ), true ) ) {
			return array( $all, is_scalar( $input['change_id'] ?? null ) ? (string) $input['change_id'] : null );
		}
		$api = array( Tools::APIS[ $tool ], 'run' );
		try {
			if ( 'codes' === $tool ) {
				// El código no se repite (es lo que abre la puerta): se dice de qué pedido es.
				$found = call_user_func( $api, 'lookup', array_intersect_key( $input, array( 'code' => 1, 'order_id' => 1 ) ) + array( 'dry_run' => true ) );
				$order = is_array( $found ) && isset( $found['order'] ) && is_array( $found['order'] ) ? $found['order'] : array();
				$id    = (string) ( $order['number'] ?? ( $order['id'] ?? ( isset( $input['order_id'] ) ? absint( $input['order_id'] ) : '' ) ) );
				return array( $one . ( '' !== $id ? ' ' . $id : ' de ese código' ), '' !== $id ? $id : null );
			}
			list( $id_key, $data_key, $out_key ) = self::KEYS[ $tool ];
			if ( 'assign' === $action && 'addons' === $tool ) {
				return array( 'los complementos propios del producto ' . absint( $input['product_id'] ?? 0 ), null );
			}
			$data = isset( $input[ $data_key ] ) ? json_decode( (string) wp_json_encode( $input[ $data_key ] ), true ) : array();
			$name = is_array( $data ) && isset( $data['name'] ) && is_scalar( $data['name'] ) ? (string) $data['name'] : '';
			$seen = null;
			if ( 'create' !== $action && isset( $input[ $id_key ] ) ) {
				$found = call_user_func( $api, 'get', array( $id_key => $input[ $id_key ] ) );
				$saved = is_array( $found ) && isset( $found[ $out_key ] ) && is_array( $found[ $out_key ] ) ? $found[ $out_key ] : array();
				$seen  = array( (string) ( $saved['id'] ?? '' ), (string) ( $saved['name'] ?? '' ) );
				$name  = isset( $saved['name'] ) && '' !== (string) $saved['name'] ? (string) $saved['name'] : $name;
			}
			$what = $one . ( '' !== trim( $name ) ? ' ' . $quote( $name ) : '' );
			if ( 'assign' === $action ) {
				$count = is_array( $input['coupons'] ?? null ) ? count( $input['coupons'] ) : 0;
				$what  = ( ! empty( $input['remove'] ) ? 'los cupones (quito ' : 'los cupones (pongo ' ) . $count . ') de ' . $what;
			}
			return array( $what, $seen );
		} catch ( \Throwable $e ) {
			return array( $all, null );
		}
	}

	/**
	 * ¿Esa API de Tienda simula esa acción (con `dry_run` no escribe)? Un Tienda anterior a `Rules\Api::SIMULATES`
	 * restauraba y deshacía reglas aunque llegara `dry_run`.
	 */
	public static function simulates( string $tool, string $action, string $api ): bool {
		if ( ! in_array( $action, self::UNSIMULATED[ $tool ] ?? array(), true ) ) {
			return true;
		}
		return defined( $api . '::SIMULATES' ) && in_array( $action, (array) constant( $api . '::SIMULATES' ), true );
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
		if ( $dry && $write && ! self::simulates( $tool, $action, Tools::APIS[ $tool ] ) ) {
			// Simular nunca escribe: a un Tienda que ejecutaría esta acción con `dry_run` no se le manda.
			self::log( $tool, $action, '', true, 'error', 'digitalisimo_store_mcp_dry_run' );
			return new \WP_Error( 'digitalisimo_store_mcp_dry_run', 'Esta versión de DIGITALÍSIMO Tienda no sabe simular esa acción (la haría de verdad): actualiza DIGITALÍSIMO Tienda. No se hizo nada.', array( 'status' => 409 ) );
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
