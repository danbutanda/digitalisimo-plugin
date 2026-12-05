<?php
/**
 * Reglas de pago y envío: dónde se guardan, cómo se validan y lo que usan el escritorio y el MCP (docs/TIENDA.md §4.5).
 *
 * - Opción del sitio `digitalisimo_store_rules` (id => regla). Cada guardado sube `digitalisimo_store_rules_version`,
 *   que entra en la huella de los paquetes de envío: WooCommerce vuelve a calcular las tarifas en vez de usar su caché.
 * - Borrar manda la regla a la papelera 30 días (deja de contar al instante); se puede restaurar o deshacer.
 * - Cada cambio (crear, editar, borrar, restaurar, importar) deja su «antes» en `digitalisimo_store_rules_changes` (los
 *   últimos 100) y se puede deshacer. Las reglas no llevan datos personales.
 * - Todo lo que escribe acepta simulación (dry_run): valida y responde lo que haría sin guardar.
 */
namespace Digitalisimo\Store\Rules;

use Digitalisimo\Store\Conditions;

defined( 'ABSPATH' ) || exit;

final class Rules {
	const OPTION       = 'digitalisimo_store_rules';
	const VERSION      = 'digitalisimo_store_rules_version';
	const CHANGES      = 'digitalisimo_store_rules_changes';
	const SETTINGS     = 'digitalisimo_store_rules_settings';
	const CHANGES_MAX  = 100;
	const TRASH_DAYS   = 30;
	const MAX_RULES    = 200;
	const TARGETS      = array( 'payment', 'shipping', 'destination' );

	/** @var array|null Reglas de esta petición (se leen una vez). */
	private static $cache = null;

	/** Olvida lo leído (tras escribir y en las pruebas). */
	public static function reset() {
		self::$cache = null;
	}

	/**
	 * Todas las reglas guardadas (también apagadas y en papelera), ya limpias. Las de la papelera vencidas se purgan.
	 *
	 * @return array id => regla
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( self::OPTION, array() );
		$rules  = array();
		$now    = time();
		$purged = false;
		foreach ( is_array( $stored ) ? $stored : array() as $id => $raw ) {
			list( $rule ) = self::normalize( is_array( $raw ) ? $raw : array(), (string) $id );
			if ( ! $rule ) {
				continue;
			}
			if ( ! empty( $rule['deleted'] ) && $rule['deleted'] < $now - self::TRASH_DAYS * DAY_IN_SECONDS ) {
				$purged = true;
				continue;
			}
			$rules[ $rule['id'] ] = $rule;
		}
		self::$cache = $rules;
		// La purga escribe sólo en el escritorio: en la tienda, una visita no debe cambiar la versión de las reglas (eso
		// invalida las tarifas en caché) ni pisar una edición que ocurra al mismo tiempo.
		if ( $purged && function_exists( 'is_admin' ) && is_admin() && ! wp_doing_ajax() ) {
			self::write( $rules );
		}
		return $rules;
	}

	/** Reglas que cuentan (encendidas y fuera de la papelera), en su orden. */
	public static function active() {
		return array_values( array_filter( self::all(), array( Engine::class, 'active' ) ) );
	}

	/**
	 * Limpia y valida una regla. Devuelve array( regla limpia, '' ) o array( null, motivo ).
	 *
	 * @param array  $raw Datos.
	 * @param string $id  ID (vacío: uno nuevo).
	 * @return array
	 */
	public static function normalize( array $raw, $id = '' ) {
		$id = '' !== $id ? $id : ( isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '' );
		if ( '' !== $id && ! preg_match( '/^r[a-z0-9]{6,20}$/', $id ) ) {
			return array( null, 'ID de regla no válido.' );
		}
		$target = isset( $raw['target'] ) && is_string( $raw['target'] ) ? $raw['target'] : '';
		if ( ! in_array( $target, self::TARGETS, true ) ) {
			return array( null, 'target debe ser payment (formas de pago), shipping (envíos) o destination (destinos bloqueados).' );
		}
		$action  = isset( $raw['action'] ) && is_string( $raw['action'] ) ? $raw['action'] : ( 'destination' === $target ? 'block' : 'hide' );
		$allowed = 'destination' === $target ? array( 'block' ) : array( 'hide', 'show' );
		if ( ! in_array( $action, $allowed, true ) ) {
			return array( null, sprintf( 'action no válida para %s: usa %s.', $target, implode( ' o ', $allowed ) ) );
		}
		$items = array();
		if ( 'destination' !== $target ) {
			foreach ( Conditions::split( isset( $raw['items'] ) ? $raw['items'] : array() ) as $item ) {
				// ID exacto, método, instancia («skydropx:5», «table_rate:3:1») o comodín («*fedex*»).
				if ( ! preg_match( '/^[A-Za-z0-9_.:*-]{1,120}$/', $item ) || '*' === $item ) {
					return array( null, sprintf( '«%s» no es un ID de forma de pago o de envío.', $item ) );
				}
				$items[] = $item;
			}
			if ( ! $items ) {
				return array( null, 'payment' === $target ? 'Elige al menos una forma de pago (items).' : 'Elige al menos un envío (items).' );
			}
		}
		$match = isset( $raw['match'] ) && 'any' === $raw['match'] ? 'any' : 'all';
		$conditions = array();
		$raw_conditions = isset( $raw['conditions'] ) && is_array( $raw['conditions'] ) ? $raw['conditions'] : array();
		if ( count( $raw_conditions ) > 20 ) {
			return array( null, 'Una regla admite hasta 20 condiciones.' );
		}
		foreach ( $raw_conditions as $condition ) {
			list( $clean, $error ) = Conditions::normalize( is_object( $condition ) ? (array) $condition : $condition );
			if ( ! $clean ) {
				return array( null, $error );
			}
			$conditions[] = $clean;
		}
		if ( ! $conditions && ( 'destination' === $target || 'show' === $action ) ) {
			return array( null, 'destination' === $target ? 'Un destino bloqueado necesita al menos una condición (si no, bloquearía todos).' : '«Mostrar sólo si» necesita al menos una condición.' );
		}
		$name    = isset( $raw['name'] ) && is_string( $raw['name'] ) ? trim( wp_strip_all_tags( $raw['name'] ) ) : '';
		$message = isset( $raw['message'] ) && is_string( $raw['message'] ) ? trim( wp_strip_all_tags( $raw['message'] ) ) : '';
		$rule    = array(
			'id'         => $id,
			'name'       => '' !== $name ? self::cut( $name, 120 ) : self::default_name( $target, $action, $items ),
			'enabled'    => ! isset( $raw['enabled'] ) || ! empty( $raw['enabled'] ) && 'no' !== $raw['enabled'],
			'target'     => $target,
			'action'     => $action,
			'items'      => array_values( array_unique( $items ) ),
			'match'      => $match,
			'conditions' => $conditions,
			'message'    => self::cut( $message, 300 ),
			'source'     => isset( $raw['source'] ) && is_string( $raw['source'] ) && preg_match( '/^[a-z0-9_:.-]{1,80}$/', $raw['source'] ) ? $raw['source'] : '',
			'deleted'    => isset( $raw['deleted'] ) ? max( 0, (int) $raw['deleted'] ) : 0,
			'created'    => isset( $raw['created'] ) ? max( 0, (int) $raw['created'] ) : 0,
			'updated'    => isset( $raw['updated'] ) ? max( 0, (int) $raw['updated'] ) : 0,
		);
		return array( $rule, '' );
	}

	private static function cut( $text, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	private static function default_name( $target, $action, array $items ) {
		if ( 'destination' === $target ) {
			return 'Destino bloqueado';
		}
		return ( 'show' === $action ? 'Mostrar sólo si: ' : 'Ocultar: ' ) . implode( ', ', $items );
	}

	/**
	 * Crea una regla. Devuelve la regla o \WP_Error.
	 *
	 * @param array $data    Datos.
	 * @param bool  $dry_run Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function create( array $data, $dry_run = false ) {
		// El origen sólo lo pone la importación (Rules::add_many): una regla a mano con «csp:…» haría que se saltara la real.
		unset( $data['id'], $data['deleted'], $data['created'], $data['updated'], $data['source'] );
		list( $rule, $error ) = self::normalize( $data );
		if ( ! $rule ) {
			return new \WP_Error( 'digitalisimo_store_rule_invalid', $error, array( 'status' => 400 ) );
		}
		$rules = self::all();
		if ( count( $rules ) >= self::MAX_RULES ) {
			return new \WP_Error( 'digitalisimo_store_rule_limit', sprintf( 'Ya hay %d reglas: borra alguna antes de crear otra.', self::MAX_RULES ), array( 'status' => 400 ) );
		}
		$rule['id']      = self::new_id( $rules );
		$rule['created'] = time();
		$rule['updated'] = $rule['created'];
		if ( $dry_run ) {
			return $rule;
		}
		$rules[ $rule['id'] ] = $rule;
		self::write( $rules );
		self::log_change( 'create', $rule['id'], null );
		return $rule;
	}

	/**
	 * Cambia una regla: combina lo que llega con lo guardado (lo que no llega no cambia).
	 *
	 * @param string $id      ID.
	 * @param array  $data    Claves que cambian.
	 * @param bool   $dry_run Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function update( $id, array $data, $dry_run = false ) {
		$rules = self::all();
		if ( ! isset( $rules[ $id ] ) ) {
			return new \WP_Error( 'digitalisimo_store_rule_missing', 'No existe esa regla.', array( 'status' => 404 ) );
		}
		unset( $data['id'], $data['deleted'], $data['created'], $data['updated'], $data['source'] );
		$before = $rules[ $id ];
		if ( isset( $data['target'] ) && $data['target'] !== $before['target'] && ! isset( $data['action'] ) ) {
			$data['action'] = 'destination' === $data['target'] ? 'block' : 'hide';
		}
		list( $rule, $error ) = self::normalize( array_merge( $before, $data ), $id );
		if ( ! $rule ) {
			return new \WP_Error( 'digitalisimo_store_rule_invalid', $error, array( 'status' => 400 ) );
		}
		$rule['updated'] = time();
		if ( $dry_run ) {
			return $rule;
		}
		$rules[ $id ] = $rule;
		self::write( $rules );
		self::log_change( 'update', $id, $before );
		return $rule;
	}

	/**
	 * A la papelera (30 días): deja de contar al instante.
	 *
	 * @param string $id      ID.
	 * @param bool   $dry_run Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function delete( $id, $dry_run = false ) {
		$rules = self::all();
		if ( ! isset( $rules[ $id ] ) || ! empty( $rules[ $id ]['deleted'] ) ) {
			return new \WP_Error( 'digitalisimo_store_rule_missing', 'No existe esa regla (o ya está en la papelera).', array( 'status' => 404 ) );
		}
		$before                  = $rules[ $id ];
		$rules[ $id ]['deleted'] = time();
		if ( $dry_run ) {
			return $rules[ $id ];
		}
		self::write( $rules );
		self::log_change( 'delete', $id, $before );
		return $rules[ $id ];
	}

	/**
	 * Saca una regla de la papelera.
	 *
	 * @param string $id      ID.
	 * @param bool   $dry_run Sólo validar: responde cómo quedaría, sin guardar nada.
	 * @return array|\WP_Error
	 */
	public static function restore( $id, $dry_run = false ) {
		$rules = self::all();
		if ( ! isset( $rules[ $id ] ) || empty( $rules[ $id ]['deleted'] ) ) {
			return new \WP_Error( 'digitalisimo_store_rule_missing', 'Esa regla no está en la papelera.', array( 'status' => 404 ) );
		}
		$before                  = $rules[ $id ];
		$rules[ $id ]['deleted'] = 0;
		if ( $dry_run ) {
			return $rules[ $id ];
		}
		self::write( $rules );
		self::log_change( 'restore', $id, $before );
		return $rules[ $id ];
	}

	/**
	 * Varias reglas nuevas de una vez (la importación): una sola escritura, así una corrida cortada no deja la mitad.
	 *
	 * @param array $list Reglas limpias sin ID.
	 * @return array IDs creados.
	 */
	public static function add_many( array $list ) {
		$rules = self::all();
		$ids   = array();
		foreach ( $list as $rule ) {
			if ( count( $rules ) >= self::MAX_RULES ) {
				break;
			}
			$rule['id']           = self::new_id( $rules );
			$rule['created']      = time();
			$rule['updated']      = $rule['created'];
			$rules[ $rule['id'] ] = $rule;
			$ids[]                = $rule['id'];
		}
		if ( $ids ) {
			self::write( $rules );
			foreach ( $ids as $id ) {
				self::log_change( 'import', $id, null );
			}
		}
		return $ids;
	}

	/**
	 * Deshace un cambio: vuelve la regla a como estaba antes (o la quita si el cambio la creó).
	 *
	 * @param string $change_id ID del cambio.
	 * @return array|\WP_Error
	 */
	public static function undo( $change_id, $dry_run = false ) {
		$changes = self::changes();
		foreach ( $changes as $i => $change ) {
			if ( $change['id'] !== $change_id ) {
				continue;
			}
			if ( ! empty( $change['undone'] ) ) {
				return new \WP_Error( 'digitalisimo_store_rule_undone', 'Ese cambio ya se deshizo.', array( 'status' => 409 ) );
			}
			$rules   = self::all();
			$current = isset( $rules[ $change['rule'] ] ) ? $rules[ $change['rule'] ] : null;
			// Sólo si la regla sigue como la dejó ese cambio: si cambió después, deshacer pisaría lo más nuevo.
			if ( array_key_exists( 'after', $change ) && self::fingerprint( $current ) !== self::fingerprint( $change['after'] ) ) {
				return new \WP_Error( 'digitalisimo_store_rule_changed', 'La regla cambió después de ese cambio: deshaz primero los cambios más nuevos.', array( 'status' => 409 ) );
			}
			if ( null === $change['before'] ) {
				// Deshacer una creación la manda a la papelera (30 días), no la borra.
				if ( null === $current ) {
					return new \WP_Error( 'digitalisimo_store_rule_missing', 'Esa regla ya no existe.', array( 'status' => 404 ) );
				}
				$rules[ $change['rule'] ]['deleted'] = time();
			} else {
				list( $before ) = self::normalize( $change['before'], $change['rule'] );
				if ( ! $before ) {
					return new \WP_Error( 'digitalisimo_store_rule_undo', 'No se pudo leer cómo estaba la regla.', array( 'status' => 500 ) );
				}
				$rules[ $change['rule'] ] = $before;
			}
			if ( $dry_run ) {
				// Simulación: cómo quedaría la regla, sin guardarla ni marcar el cambio como deshecho.
				return array( 'ok' => true, 'dry_run' => true, 'would_undo' => $change_id, 'action' => (string) $change['action'], 'rule' => $rules[ $change['rule'] ] );
			}
			self::write( $rules );
			$changes[ $i ]['undone'] = time();
			self::save_option( self::CHANGES, $changes );
			// El propio deshacer queda en el registro (y se puede deshacer).
			self::log_change( 'undo', $change['rule'], $current );
			return array( 'ok' => true, 'undone' => $change_id, 'rule' => isset( $rules[ $change['rule'] ] ) ? $rules[ $change['rule'] ] : null );
		}
		return new \WP_Error( 'digitalisimo_store_rule_change_missing', 'No existe ese cambio.', array( 'status' => 404 ) );
	}

	/** Huella de una regla para comparar estados (sin la fecha de edición). */
	private static function fingerprint( $rule ) {
		if ( ! is_array( $rule ) ) {
			return 'none';
		}
		unset( $rule['updated'] );
		ksort( $rule );
		return md5( serialize( $rule ) );
	}

	/** Registro de cambios, del más nuevo al más viejo. */
	public static function changes() {
		$changes = get_option( self::CHANGES, array() );
		return is_array( $changes ) ? array_values( $changes ) : array();
	}

	/** Ajustes del módulo: el depurador (sólo lo ve quien administra la tienda). */
	public static function settings() {
		$saved = get_option( self::SETTINGS, array() );
		return array( 'debug' => is_array( $saved ) && ! empty( $saved['debug'] ) );
	}

	public static function save_settings( array $data ) {
		$settings = array( 'debug' => ! empty( $data['debug'] ) );
		self::save_option( self::SETTINGS, $settings );
		return $settings;
	}

	/** Versión de las reglas (sube con cada cambio). */
	public static function version() {
		return (int) get_option( self::VERSION, 0 );
	}

	private static function write( array $rules ) {
		self::save_option( self::OPTION, $rules, true );
		self::save_option( self::VERSION, self::version() + 1, true );
		self::$cache = null;
	}

	private static function save_option( $key, $value, $autoload = false ) {
		if ( false === get_option( $key, false ) ) {
			add_option( $key, $value, '', $autoload );
		} else {
			update_option( $key, $value, $autoload );
		}
	}

	private static function new_id( array $rules ) {
		do {
			$id = 'r' . strtolower( substr( str_replace( array( '+', '/', '=' ), '', base64_encode( random_bytes( 9 ) ) ), 0, 10 ) );
		} while ( isset( $rules[ $id ] ) || ! preg_match( '/^r[a-z0-9]{6,20}$/', $id ) );
		return $id;
	}

	private static function log_change( $action, $rule_id, $before ) {
		$rules   = self::all();
		$after   = isset( $rules[ $rule_id ] ) ? $rules[ $rule_id ] : null;
		$changes = self::changes();
		array_unshift(
			$changes,
			array(
				'id'     => 'c' . substr( md5( $rule_id . microtime( true ) . wp_rand() ), 0, 12 ),
				'time'   => time(),
				'user'   => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'action' => $action,
				'rule'   => $rule_id,
				'before' => $before,
				'after'  => $after,
				'undone' => 0,
			)
		);
		self::save_option( self::CHANGES, array_slice( $changes, 0, self::CHANGES_MAX ) );
	}
}
