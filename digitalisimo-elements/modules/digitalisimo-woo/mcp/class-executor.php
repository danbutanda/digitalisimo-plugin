<?php
namespace Digitalisimo\Elements\Woo\Mcp;

use Digitalisimo\Elements\Mcp\Confirm;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/digitalisimo-mcp/class-confirm.php';

/**
 * Ejecuta una herramienta de tienda: enrutador, permiso (también aquí, no sólo en `WP_Ability`), secretos, una
 * petición interna a la API REST v3 de WooCommerce (`rest_do_request()`, como el usuario autenticado del MCP:
 * WooCommerce valida, comprueba permisos objeto a objeto y dispara sus ganchos; con HPOS también) y la bitácora de las
 * escrituras.
 *
 * Sin modos ni interruptores (decisión del dueño del 2026-11-27): toda herramienta lee y escribe; lo que puede hacer
 * cada usuario lo deciden sus capacidades de WooCommerce, aquí y en la REST de WooCommerce, objeto a objeto.
 *
 * Nada de SQL propio ni de clases internas de WooCommerce; sin telemetría. Un error de WooCommerce vuelve como
 * `WP_Error` con su código y su mensaje, sin sus datos (pueden repetir lo enviado).
 *
 * Lo delicado (decisión del dueño del 2026-12-04: por el MCP se puede hacer, pero confirmando) va en dos pasos:
 * `call()` es la entrada de las herramientas y pasa antes por `Mcp\Confirm` con lo que dice `Delicate`. Y hay cosas que
 * la herramienta de clientes nunca hace, con cualquier permiso y también desde el chat (`customer_guard()`): cambiar
 * una contraseña, borrar una cuenta que no es de un cliente (o la propia) y cambiarle el correo a una que no lo es.
 */
final class Executor {
	/** Roles de una cuenta que es sólo un cliente de la tienda (filtro `digitalisimo_woo_mcp_customer_roles`). */
	const CUSTOMER_ROLES = array( 'customer', 'subscriber' );

	/**
	 * Lo que puede hacer quien entra al escritorio a trabajar. Una cuenta con cualquiera de estas capacidades (por su
	 * rol o dada a mano) no es «sólo un cliente», se llame como se llame su rol.
	 */
	const STAFF_CAPS = array( 'edit_posts', 'edit_pages', 'publish_posts', 'edit_others_posts', 'upload_files', 'moderate_comments', 'unfiltered_html', 'manage_options', 'manage_network', 'manage_sites', 'activate_plugins', 'install_plugins', 'edit_plugins', 'switch_themes', 'edit_theme_options', 'list_users', 'edit_users', 'create_users', 'delete_users', 'promote_users', 'remove_users', 'manage_woocommerce', 'view_woocommerce_reports', 'edit_products', 'edit_shop_orders', 'edit_shop_coupons' );

	/**
	 * La entrada de una herramienta de tienda por el MCP: lo que en el chat pide la casilla no se hace en la primera
	 * llamada (`Mcp\Confirm`). Las guías de Skydropx llevan su propio código de un solo uso y van directo.
	 *
	 * @return array|\WP_Error
	 */
	public static function call( string $tool, $input, $dispatch = null ) {
		if ( Tools::SKYDROPX === $tool ) {
			return self::run( $tool, $input, $dispatch );
		}
		return Confirm::call(
			Tools::id( $tool ),
			$input,
			static function ( $clean ) use ( $tool, $dispatch ) {
				return self::run( $tool, $clean, $dispatch );
			}
		);
	}

	/**
	 * Para `Mcp\Confirm`: null si esta llamada no es un cambio que se vaya a hacer (lee, simula, no vale, no hay permiso
	 * o la herramienta la rechaza: `run()` responde lo de siempre); si lo es, lo que dice `Delicate`.
	 *
	 * @return array|null
	 */
	public static function confirm_spec( string $tool, array $input ) {
		if ( Tools::SKYDROPX === $tool || ! isset( Tools::TOOLS[ $tool ] ) ) {
			return null;
		}
		$plan = Router::resolve( $tool, $input );
		if ( is_wp_error( $plan ) || 'write' !== $plan['kind'] || ! empty( $plan['dry_run'] ) ) {
			return null;
		}
		if ( 'undo' === $plan['local'] ) {
			$plan = self::undo_plan( $tool, $plan );
			if ( is_wp_error( $plan ) ) {
				return null;
			}
		}
		if ( true !== self::permission( $tool, $input ) || null !== self::customer_guard( $plan ) ) {
			return null;
		}
		$plan['lost_variations'] = self::lost_variations( $plan );
		$who                     = null;
		if ( 'customer' === $plan['resource'] && null !== $plan['id'] ) {
			$user = self::account( (int) $plan['id'] );
			$who  = $user ? array( 'name' => (string) ( $user->display_name ?? '' ), 'login' => (string) ( $user->user_login ?? '' ), 'roles' => array_values( (array) ( $user->roles ?? array() ) ) ) : null;
		}
		return Delicate::spec( $tool, $plan, $who );
	}

	/**
	 * Lo que la herramienta de clientes nunca hace (revisión crítica del 2026-12-04): la REST de WooCommerce deja a quien
	 * puede editar o borrar usuarios hacerlo con CUALQUIER cuenta, también la de un administrador.
	 * - La contraseña de una cuenta no se cambia por aquí: nadie (ni un modelo) la escribe ni la ve; la persona elige la
	 *   suya con el correo de restablecer.
	 * - Borrar: sólo cuentas de cliente, nunca la propia. Una cuenta es de cliente si todos sus roles son de cliente
	 *   (`CUSTOMER_ROLES`), no puede nada de lo que hace quien trabaja en el sitio (`STAFF_CAPS`, por su rol o porque se
	 *   le dio a mano) y no administra la red. Quien administra, edita o gestiona la tienda se quita desde Usuarios,
	 *   donde se decide a quién pasa su contenido; así tampoco se va el último administrador.
	 * - Cambiarle el correo a una cuenta que no es de un cliente tampoco: con el correo se restablece la contraseña.
	 *
	 * @return \WP_Error|null
	 */
	public static function customer_guard( array $plan ) {
		if ( 'customers' !== $plan['tool'] || 'customer' !== $plan['resource'] || ! in_array( $plan['action'], array( 'update', 'delete' ), true ) ) {
			return null;
		}
		$body = is_array( $plan['body'] ) ? $plan['body'] : array();
		if ( 'update' === $plan['action'] && array_key_exists( 'password', $body ) ) {
			return new \WP_Error( 'digitalisimo_woo_mcp_customer_password', 'La contraseña de una cuenta no se cambia por aquí. Para que la persona elija una nueva, mándale el correo de restablecer la contraseña (en el escritorio: Usuarios, su cuenta, «Enviar restablecimiento de contraseña»). No se cambió nada.', array( 'status' => 400 ) );
		}
		$id = (int) $plan['id'];
		if ( 'delete' === $plan['action'] && function_exists( 'get_current_user_id' ) && $id === (int) get_current_user_id() ) {
			return new \WP_Error( 'digitalisimo_woo_mcp_customer_self', 'Esa cuenta es la tuya: no se borra desde aquí, te quedarías sin acceso. No se borró nada.', array( 'status' => 400 ) );
		}
		$user = self::account( $id );
		if ( ! $user ) {
			// No existe (o no se puede saber): WooCommerce responde lo suyo.
			return null;
		}
		if ( self::is_customer_account( $user ) ) {
			return null;
		}
		if ( 'delete' === $plan['action'] ) {
			return new \WP_Error( 'digitalisimo_woo_mcp_customer_role', 'Esa cuenta no es de un cliente: es de alguien que entra al escritorio del sitio (o no tiene rol en él). Desde aquí sólo se borran cuentas de cliente; las demás se quitan en Usuarios, donde se decide a quién pasa su contenido. No se borró nada.', array( 'status' => 400 ) );
		}
		if ( array_key_exists( 'email', $body ) ) {
			return new \WP_Error( 'digitalisimo_woo_mcp_customer_role', 'Esa cuenta no es de un cliente: es de alguien que entra al escritorio del sitio. Su correo (con el que se restablece su contraseña) no se cambia desde la tienda: se cambia en Usuarios. No se cambió nada.', array( 'status' => 400 ) );
		}
		return null;
	}

	/**
	 * Cuántas variaciones borraría WooCommerce con esta escritura: al cambiar el tipo de un producto variable a otro,
	 * sus variaciones se borran para siempre (`WC_Post_Data::product_type_changed()`). Cuenta las de cada producto del
	 * plan (uno, o los `update` de un lote) que hoy es variable y recibiría otro `type`.
	 */
	public static function lost_variations( array $plan ): int {
		if ( 'product' !== $plan['resource'] || ! is_array( $plan['body'] ) || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$targets = array();
		if ( 'update' === $plan['action'] && Delicate::retypes( $plan['body'] ) ) {
			$targets[] = (int) $plan['id'];
		} elseif ( 'batch' === $plan['action'] ) {
			foreach ( is_array( $plan['body']['update'] ?? null ) ? $plan['body']['update'] : array() as $item ) {
				if ( Delicate::retypes( $item ) && isset( $item['id'] ) && is_numeric( $item['id'] ) ) {
					$targets[] = (int) $item['id'];
				}
			}
		}
		$lost = 0;
		foreach ( array_unique( $targets ) as $id ) {
			$product = $id > 0 ? wc_get_product( $id ) : null;
			if ( is_object( $product ) && method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_children' ) ) {
				$lost += count( (array) $product->get_children() );
			}
		}
		return $lost;
	}

	/**
	 * ¿Esa cuenta es sólo de un cliente de la tienda? Por sus roles Y por lo que puede hacer: un rol «customer» al que se
	 * le dio `manage_woocommerce`, o un rol propio con nombre de cliente y permisos de editor, no lo es.
	 */
	public static function is_customer_account( $user ): bool {
		if ( ! is_object( $user ) ) {
			return false;
		}
		$id    = (int) ( $user->ID ?? 0 );
		$roles = array_values( array_map( 'strval', (array) ( $user->roles ?? array() ) ) );
		$only  = (array) ( function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_woo_mcp_customer_roles', self::CUSTOMER_ROLES ) : self::CUSTOMER_ROLES );
		if ( ! $roles || array_diff( $roles, $only ) ) {
			return false;
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_super_admin' ) && is_super_admin( $id ) ) {
			return false;
		}
		$caps = isset( $user->allcaps ) && is_array( $user->allcaps ) ? $user->allcaps : array();
		foreach ( self::STAFF_CAPS as $cap ) {
			if ( ! empty( $caps[ $cap ] ) || ( function_exists( 'user_can' ) && user_can( $user, $cap ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** La cuenta de un usuario, o null. */
	private static function account( int $id ) {
		$user = $id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $id ) : null;
		return is_object( $user ) ? $user : null;
	}

	/**
	 * @param string        $tool     Herramienta.
	 * @param mixed         $input    Entrada del cliente.
	 * @param callable|null $dispatch Para las pruebas: `function( $method, $route, $query, $body )` que devuelve
	 *                                `array( status, data, headers )`; por defecto, `rest_do_request()`.
	 * @return array|\WP_Error
	 */
	public static function run( string $tool, $input, $dispatch = null ) {
		if ( Tools::SKYDROPX === $tool ) {
			// Otra forma (acciones propias, no una tabla de rutas), las mismas reglas: modo, permiso y bitácora.
			return Skydropx::run( $input, $dispatch );
		}
		$dispatch = is_callable( $dispatch ) ? $dispatch : array( __CLASS__, 'rest' );
		$plan     = Router::resolve( $tool, $input );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( 'undo' === $plan['local'] ) {
			// El recurso, el objeto y la acción inversa salen del registro de cambios, no del cliente.
			$plan = self::undo_plan( $tool, $plan );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
		}

		// El permiso, también aquí: no depende de que quien llama haya pasado por WP_Ability::check_permissions().
		$allowed = self::permission( $tool, $input );
		if ( true !== $allowed ) {
			$error = is_wp_error( $allowed ) ? $allowed : self::forbidden( Tools::floor( $tool ) );
			if ( 'write' === $plan['kind'] ) {
				Log::add( Log::entry( $plan, 'denied', 'forbidden', 403, $user ) );
			}
			return $error;
		}
		// Lo que la herramienta de clientes nunca hace, tampoco en una simulación.
		$refused = self::customer_guard( $plan );
		if ( null !== $refused ) {
			if ( empty( $plan['dry_run'] ) ) {
				Log::add( Log::entry( $plan, 'denied', $refused->get_error_code(), 400, $user ) );
			}
			return $refused;
		}
		if ( ! empty( $plan['dry_run'] ) ) {
			// Simular no escribe: dice qué cambiaría.
			return self::simulate( $tool, $plan, $dispatch );
		}

		if ( 'undo' === $plan['local'] ) {
			return self::undo( $tool, $plan, $dispatch, $user );
		}
		if ( 'changes' === $plan['local'] ) {
			return array_merge(
				array(
					'ok'     => true,
					'tool'   => $tool,
					'action' => 'changes',
				),
				Changes::page( (int) $plan['query']['page'], (int) $plan['query']['per_page'] )
			);
		}
		if ( 'log' === $plan['local'] ) {
			$page = Log::page( (int) $plan['query']['page'], (int) $plan['query']['per_page'] );
			return array_merge(
				array(
					'ok'     => true,
					'tool'   => $tool,
					'action' => 'log',
				),
				$page
			);
		}

		$kept = 0;
		if ( 'write' === $plan['kind'] && '' !== $plan['secrets'] && is_array( $plan['body'] ) && in_array( $plan['action'], array( 'update', 'batch' ), true ) ) {
			$protected = self::protect_secrets( $plan, $dispatch );
			if ( is_wp_error( $protected ) ) {
				Log::add( Log::entry( $plan, 'error', $protected->get_error_code(), self::status_of( $protected ), $user ) );
				return $protected;
			}
			list( $plan, $kept, $nothing ) = $protected;
			if ( $nothing ) {
				Log::add( Log::entry( $plan, 'ok', 'secret_kept', 200, $user ) );
				return array(
					'ok'       => true,
					'tool'     => $tool,
					'action'   => $plan['action'],
					'resource' => $plan['resource'],
					'status'   => 200,
					'data'     => null,
					'notice'   => 'Nada que cambiar: un valor vacío o enmascarado conserva la clave guardada.',
				);
			}
		}

		// Para poder deshacer un update: cómo estaba antes (sólo lo que se puede deshacer; ver `Changes`).
		$before = null;
		if ( 'write' === $plan['kind'] && Changes::wants_before( $plan ) ) {
			list( $read_status, $read ) = call_user_func( $dispatch, 'GET', $plan['route'], array(), null );
			$before                     = $read_status < 400 && is_array( $read ) ? $read : null;
		}

		list( $status, $data, $headers ) = call_user_func( $dispatch, $plan['method'], $plan['route'], $plan['query'], $plan['body'] );
		if ( $status >= 400 ) {
			$error = self::woo_error( (int) $status, $data );
			if ( 'write' === $plan['kind'] ) {
				Log::add( Log::entry( $plan, 'error', $error->get_error_code(), (int) $status, $user ) );
			}
			return $error;
		}
		// Un lote responde 200 aunque fallen elementos: cada fallo viene dentro, con su `error`.
		$batch = null;
		if ( 'batch' === $plan['action'] ) {
			list( $data, $batch ) = self::batch_summary( $data );
			if ( $batch['failed'] > 0 && 0 === $batch['done'] ) {
				$first = $batch['errors'][0];
				Log::add( Log::entry( $plan, 'error', $first['code'], (int) $status, $user ) );
				return new \WP_Error(
					'' !== $first['code'] ? $first['code'] : 'digitalisimo_woo_mcp_batch_failed',
					sprintf( 'WooCommerce no aplicó ningún elemento del lote (%d con error). El primero (%s, posición %d): %s', $batch['failed'], $first['list'], $first['index'], $first['message'] ),
					array( 'status' => 400 )
				);
			}
		}
		$change = null;
		if ( 'write' === $plan['kind'] ) {
			$failed = $batch && $batch['failed'] > 0;
			Log::add( Log::entry( $plan, $failed ? 'partial' : 'ok', $failed ? $batch['errors'][0]['code'] : '', (int) $status, $user ) );
			$change = Changes::record( $plan, $user, $before, $data );
		}

		if ( 'store-settings' === $tool ) {
			$data = Secrets::mask( $data );
		}
		$result = array(
			'ok'       => ! ( $batch && $batch['failed'] > 0 ),
			'tool'     => $tool,
			'action'   => $plan['action'],
			'resource' => $plan['resource'],
			'status'   => (int) $status,
			'data'     => $batch ? self::pick_batch_fields( $data, $plan['fields'] ) : self::pick_fields( $data, $plan['fields'], 'list' === $plan['action'] || 'reports' === $tool ),
		);
		if ( $batch ) {
			$result['batch'] = $batch;
			if ( $batch['failed'] > 0 ) {
				$result['partial'] = true;
				$result['notice']  = sprintf( 'WooCommerce aplicó %d de %d elementos del lote; los errores están en batch.errors.', $batch['done'], $batch['done'] + $batch['failed'] );
			}
		}
		if ( 'list' === $plan['action'] && ! isset( $plan['query']['page'] ) && 'reports' !== $tool && is_array( $data ) ) {
			// Lista que WooCommerce no pagina: todo en una respuesta, sin page, per_page ni total_pages.
			$result['total'] = count( $data );
		}
		if ( 'list' === $plan['action'] && isset( $plan['query']['page'], $plan['query']['per_page'] ) ) {
			$result['page']     = (int) $plan['query']['page'];
			$result['per_page'] = (int) $plan['query']['per_page'];
			$total              = self::header( $headers, 'X-WP-Total' );
			$pages              = self::header( $headers, 'X-WP-TotalPages' );
			if ( null !== $total ) {
				$result['total'] = $total;
			}
			if ( null !== $pages ) {
				$result['total_pages'] = $pages;
			}
		}
		if ( 'delete' === $plan['action'] ) {
			$result['deleted'] = ! empty( $plan['query']['force'] ) ? 'permanent' : 'trash';
		}
		if ( $kept ) {
			$result['notice'] = sprintf( 'Se conservaron %d claves guardadas: venían vacías o enmascaradas.', $kept );
		}
		if ( $change ) {
			// Registro de cambios: su id (para undo) y si se puede deshacer, o por qué no.
			$result['change'] = $change;
		}
		return $result;
	}

	/**
	 * El plan de un undo con lo que dice el registro de cambios: recurso, objeto, padre y la acción inversa
	 * (`undo_as`: update para un update, delete para un create o una papelera), que decide la capacidad.
	 *
	 * @return array|\WP_Error
	 */
	private static function undo_plan( string $tool, array $plan ) {
		$entry = Changes::get( (string) $plan['change_id'] );
		if ( null === $entry || $tool !== $entry['tool'] ) {
			return new \WP_Error( 'digitalisimo_woo_mcp_undo_unknown', 'No hay un cambio con ese change_id en esta herramienta (el registro guarda los últimos ' . Changes::MAX . ' de ' . Changes::DAYS . ' días; ver reports → changes).', array( 'status' => 404 ) );
		}
		$plan['resource'] = (string) $entry['resource'];
		$plan['id']       = is_int( $entry['item'] ) ? $entry['item'] : null;
		$plan['parent']   = is_int( $entry['parent'] ) ? $entry['parent'] : null;
		$plan['undo_as']  = 'update' === $entry['action'] ? 'update' : 'delete';
		$plan['entry']    = $entry;
		return $plan;
	}

	/** Deshace un cambio del registro (o lo simula con dry_run), con la bitácora. */
	private static function undo( string $tool, array $plan, $dispatch, int $user ) {
		$done = Changes::undo( $plan['entry'], $dispatch, false );
		if ( is_wp_error( $done ) ) {
			$data = $done->get_error_data();
			Log::add( Log::entry( $plan, 'error', $done->get_error_code(), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500, $user ) );
			return $done;
		}
		Changes::mark_undone( (string) $plan['change_id'], $user );
		Log::add( Log::entry( $plan, 'ok', '', (int) $done['status'], $user ) );
		return array(
			'ok'        => true,
			'tool'      => $tool,
			'action'    => 'undo',
			'resource'  => $plan['resource'],
			'change_id' => $plan['change_id'],
			'status'    => (int) $done['status'],
			'undone'    => $done['would'],
			'data'      => self::pick_fields( $done['data'], $plan['fields'], false ),
		);
	}

	/**
	 * `dry_run: true`: lo que cambiaría (`Simulation::would()`, que sólo consulta). `allowed` es siempre true: sin modos, lo
	 * que decide es la capacidad, que ya se comprobó. No escribe nada ni deja entrada en la bitácora de escrituras.
	 *
	 * @return array|\WP_Error
	 */
	private static function simulate( string $tool, array $plan, $dispatch ) {
		if ( 'undo' === $plan['local'] ) {
			$undo = Changes::undo( $plan['entry'], $dispatch, true );
			if ( is_wp_error( $undo ) && in_array( $undo->get_error_code(), array( 'digitalisimo_woo_mcp_undo_conflict', 'digitalisimo_woo_mcp_undo_unavailable', 'digitalisimo_woo_mcp_undo_done' ), true ) ) {
				// La simulación dice por qué no se desharía, sin tratarlo como un error.
				return array(
					'ok'       => true,
					'tool'     => $tool,
					'action'   => 'undo',
					'resource' => $plan['resource'],
					'dry_run'  => true,
					'allowed'  => false,
					'would'    => null,
					'reason'   => $undo->get_error_message(),
					'notice'   => 'Simulación: no se cambió nada. Este cambio no se desharía (ver reason).',
				);
			}
			$would = is_wp_error( $undo ) ? $undo : $undo['would'];
		} else {
			$would = Simulation::would( $tool, $plan, $dispatch );
		}
		if ( is_wp_error( $would ) ) {
			return $would;
		}
		return array(
			'ok'       => true,
			'tool'     => $tool,
			'action'   => $plan['action'],
			'resource' => $plan['resource'],
			'dry_run'  => true,
			'allowed'  => true,
			'would'    => $would,
			'notice'   => 'Simulación: no se cambió nada.',
		);
	}

	/**
	 * Permiso de una herramienta (`permission_callback`): el mínimo de la herramienta y, con una entrada que el enrutador
	 * entiende, la capacidad que la REST de WooCommerce exige para ese recurso y esa acción. Sin entrada (lista de
	 * herramientas), sólo el mínimo. Una entrada que el enrutador rechaza pasa aquí y la rechaza `run()` con su motivo.
	 * WooCommerce vuelve a comprobar, objeto a objeto, al ejecutar.
	 *
	 * @return true|\WP_Error
	 */
	public static function permission( string $tool, $input = null ) {
		if ( Tools::SKYDROPX === $tool ) {
			return Skydropx_Tool::permission( $input );
		}
		// El código del segundo paso no es parte de la entrada: el enrutador no lo conoce.
		$input = Confirm::strip( $input );
		$floor = Tools::floor( $tool );
		if ( ! current_user_can( $floor ) ) {
			return self::forbidden( $floor );
		}
		if ( ! is_array( $input ) || ! isset( $input['action'] ) ) {
			return true;
		}
		$plan = Router::resolve( $tool, $input );
		if ( is_wp_error( $plan ) ) {
			return true;
		}
		if ( 'undo' === $plan['local'] ) {
			// La capacidad de la acción inversa sobre el recurso del cambio; un change_id desconocido lo rechaza run().
			$plan = self::undo_plan( $tool, $plan );
			if ( is_wp_error( $plan ) ) {
				return true;
			}
		}
		$cap = Tools::capability( $tool, $plan['resource'], isset( $plan['undo_as'] ) ? $plan['undo_as'] : $plan['action'] );
		if ( ! current_user_can( $cap ) ) {
			return self::forbidden( $cap );
		}
		return true;
	}

	private static function forbidden( string $cap ): \WP_Error {
		return new \WP_Error(
			'digitalisimo_woo_mcp_forbidden',
			sprintf( 'Tu usuario no tiene permiso para esto en la tienda: WooCommerce exige la capacidad «%s».', $cap ),
			array( 'status' => 403 )
		);
	}

	/** Petición interna a WooCommerce. @return array{0:int,1:mixed,2:array} */
	public static function rest( string $method, string $route, array $query, $body ): array {
		$request = new \WP_REST_Request( $method, $route );
		if ( $query ) {
			$request->set_query_params( $query );
		}
		if ( null !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error = $response->as_error();
			$data  = $error->get_error_data();
			return array(
				(int) ( is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 500 ),
				array(
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				),
				$response->get_headers(),
			);
		}
		return array( (int) $response->get_status(), $response->get_data(), $response->get_headers() );
	}

	/**
	 * Antes de cambiar una pasarela, un método de envío u opciones de ajustes: lee lo guardado y quita del envío los
	 * secretos que llegan vacíos o enmascarados (se conservan). Devuelve [plan, conservados, nada que enviar].
	 */
	private static function protect_secrets( array $plan, $dispatch ) {
		if ( 'option' === $plan['secrets'] ) {
			// Una opción: la de la ruta; un lote: el grupo entero.
			$route = 'batch' === $plan['action'] ? substr( $plan['route'], 0, -strlen( '/batch' ) ) : $plan['route'];
			$kind  = 'batch' === $plan['action'] ? 'option-batch' : 'option';
		} else {
			$route = $plan['route'];
			$kind  = 'map';
		}
		list( $status, $current ) = call_user_func( $dispatch, 'GET', $route, array(), null );
		if ( $status >= 400 ) {
			return self::woo_error( (int) $status, $current );
		}
		list( $body, $kept ) = Secrets::strip_unchanged( $plan['body'], Secrets::secret_ids( $current ), $kind );
		$plan['body'] = $body;
		$nothing      = ( 'option' === $kind && ! array_key_exists( 'value', $body ) )
			|| ( 'option-batch' === $kind && empty( $body['update'] ) )
			|| ( 'map' === $kind && ! $body );
		return array( $plan, $kept, $nothing );
	}

	/** Error de WooCommerce con su código y su mensaje. */
	public static function woo_error( int $status, $data ): \WP_Error {
		$code    = is_array( $data ) && isset( $data['code'] ) && is_string( $data['code'] ) ? $data['code'] : 'digitalisimo_woo_mcp_woocommerce';
		$message = is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) && '' !== $data['message'] ? $data['message'] : 'WooCommerce rechazó la petición.';
		return new \WP_Error( $code, 'WooCommerce: ' . $message, array( 'status' => $status ) );
	}

	private static function status_of( \WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
	}

	/**
	 * Recuento de un lote: elementos hechos y con error (create, update, delete), y cada error con su lista, su posición,
	 * el ID que trae, el código y el mensaje. Del error se quitan los datos de WooCommerce (pueden repetir lo enviado).
	 *
	 * @return array{0:mixed,1:array{done:int,failed:int,errors:array}}
	 */
	public static function batch_summary( $data ): array {
		$summary = array(
			'done'   => 0,
			'failed' => 0,
			'errors' => array(),
		);
		if ( ! is_array( $data ) ) {
			return array( $data, $summary );
		}
		foreach ( array( 'create', 'update', 'delete' ) as $list ) {
			if ( ! isset( $data[ $list ] ) || ! is_array( $data[ $list ] ) ) {
				continue;
			}
			foreach ( $data[ $list ] as $index => $item ) {
				if ( is_array( $item ) && isset( $item['error'] ) ) {
					$error                          = is_array( $item['error'] ) ? $item['error'] : array();
					$code                           = isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : 'digitalisimo_woo_mcp_batch_item';
					$message                        = isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : '';
					$data[ $list ][ $index ]['error'] = array(
						'code'    => $code,
						'message' => $message,
					);
					++$summary['failed'];
					$summary['errors'][] = array(
						'list'    => $list,
						'index'   => (int) $index,
						'id'      => isset( $item['id'] ) && is_numeric( $item['id'] ) ? (int) $item['id'] : 0,
						'code'    => $code,
						'message' => $message,
					);
				} else {
					++$summary['done'];
				}
			}
		}
		return array( $data, $summary );
	}

	/** Campos pedidos de cada elemento de cada lista de un lote (siempre con `id` y, si lo trae, su `error`). */
	public static function pick_batch_fields( $data, array $fields ) {
		if ( ! $fields || ! is_array( $data ) ) {
			return $data;
		}
		$keep = array_flip( array_merge( array( 'id', 'error' ), $fields ) );
		foreach ( array( 'create', 'update', 'delete' ) as $list ) {
			if ( isset( $data[ $list ] ) && is_array( $data[ $list ] ) ) {
				foreach ( $data[ $list ] as $i => $item ) {
					$data[ $list ][ $i ] = is_array( $item ) ? array_intersect_key( $item, $keep ) : $item;
				}
			}
		}
		return $data;
	}

	/** Campos pedidos de un objeto o de cada objeto de una lista (siempre con `id`). */
	public static function pick_fields( $data, array $fields, bool $list ) {
		if ( ! $fields || ! is_array( $data ) ) {
			return $data;
		}
		$keep = array_flip( array_merge( array( 'id' ), $fields ) );
		if ( $list && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
			foreach ( $data as $i => $item ) {
				$data[ $i ] = is_array( $item ) ? array_intersect_key( $item, $keep ) : $item;
			}
			return $data;
		}
		return array_intersect_key( $data, $keep );
	}

	/** Cabecera numérica de la respuesta (sin distinguir mayúsculas), o null. */
	public static function header( $headers, string $name ) {
		if ( ! is_array( $headers ) ) {
			return null;
		}
		foreach ( $headers as $key => $value ) {
			if ( 0 === strcasecmp( (string) $key, $name ) && is_numeric( $value ) ) {
				return (int) $value;
			}
		}
		return null;
	}
}
