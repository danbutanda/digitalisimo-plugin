<?php
/**
 * Registro de módulos de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.3).
 *
 * - Cada módulo vive en `modules/<id>/` con un arranque `module.php` y sus clases. Sólo se carga si está encendido, su
 *   original no está activo (Originals) y sus dependencias están encendidas. Apagado no engancha nada y sus datos
 *   quedan intactos.
 * - TODOS APAGADOS DE FÁBRICA (D3): Tienda entra en «Instalar todos» y no debe cambiar nada en una tienda que no lo
 *   pidió. Lo encendido se guarda por sitio en `digitalisimo_store_modules`.
 * - El arranque de cada módulo se carga al cargar Tienda (no en `plugins_loaded`), así un módulo que necesita
 *   engancharse temprano (Suscripciones lo hace como el original, antes de WooCommerce) puede hacerlo. El arranque
 *   no debe llamar a WooCommerce al cargarse: sólo registra sus ganchos.
 * - Un módulo `available => false` todavía no está en esta versión: sale en la pantalla como «Próximamente» y no se
 *   puede encender.
 * - Plugins de nicho que exigen Tienda (DIGITALÍSIMO Reservas, Boletos, Vendedores…, docs/TIENDA.md §2.4) agregan
 *   sus módulos con el filtro `digitalisimo_store_module_definitions`: cada uno con su `file` (ruta absoluta de su
 *   arranque) y, si tiene original, con `digitalisimo_store_originals`. Se encienden, duermen y se cargan igual que
 *   los propios, pero en `plugins_loaded` (prioridad 5), cuando ya cargaron todos los plugins; después Tienda avisa
 *   con `digitalisimo_store_loaded` (prioridad 6), que recibe la versión de esta API (Plugin::API_VERSION).
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Modules {
	const OPTION = 'digitalisimo_store_modules';

	/** @var string[] Módulos cargados en esta petición. */
	private static $loaded = array();

	/**
	 * Los módulos, en orden de valor para México (reparto del dueño del 2026-11-30).
	 *
	 * @return array id => array( name, description, origin, depends, available, live (callable|null), switch (callable|null) )
	 */
	public static function definitions() {
		$defs = array(
			'rules'         => array(
				'name'        => 'Reglas de pago y envío',
				'description' => 'Oculta o muestra formas de pago y envíos según el monto (con o sin IVA), el código postal, el estado, la zona, las categorías, el tipo de cliente y la forma de pago o el envío elegidos; bloquea destinos con un mensaje. Sirve en el pago clásico y en el de bloques.',
				'origin'      => 'Conditional Shipping and Payments (sus reglas se importan)',
				'depends'     => array(),
				'available'   => true,
				'live'        => array( __CLASS__, 'live_rules' ),
				'switch'      => array( __CLASS__, 'switch_rules' ),
			),
			'subscriptions' => array(
				'name'        => 'Suscripciones',
				'description' => 'Suscripciones y renovaciones: renovación manual con cualquier forma de pago, días de gracia y registro de pagos manuales. Lo usan los anticipos (planes de pago) y las renovaciones de Hosting.',
				'origin'      => 'WooCommerce Subscriptions',
				'depends'     => array(),
				'available'   => false,
			),
			'addons'        => array( 'name' => 'Complementos de producto', 'description' => 'Campos extra con costo en la ficha del producto: casillas, listas, texto, archivo y fecha.', 'origin' => 'Product Add-Ons', 'depends' => array(), 'available' => false ),
			'codes'         => array( 'name' => 'Códigos QR por pedido', 'description' => 'Un código único por pedido en el correo y en Mi cuenta, con página de escaneo.', 'origin' => 'Order Barcodes', 'depends' => array(), 'available' => false ),
			'offers'        => array( 'name' => 'Ofertas', 'description' => 'Oferta en el carrito (en el mismo pedido) y oferta tras la compra con su propio pago.', 'origin' => 'Embudos (parte de ofertas)', 'depends' => array(), 'available' => false ),
			'onepage'       => array( 'name' => 'Pago en una página', 'description' => 'Elegir, agregar y pagar en la misma página.', 'origin' => 'One Page Checkout', 'depends' => array(), 'available' => false ),
			'campaigns'     => array( 'name' => 'Campañas de cupones', 'description' => 'Agrupa cupones en campañas y mide pedidos, ingreso y descuento de cada una.', 'origin' => 'Coupon Campaigns', 'depends' => array(), 'available' => false ),
			'deferred'      => array( 'name' => 'Anticipos y preventas', 'description' => 'Anticipo con saldo por pagar (con enlace o con Suscripciones) y preventas que se cobran al pedir o al liberar.', 'origin' => 'Deposits y Pre-Orders', 'depends' => array(), 'available' => false ),
			'giftcards'     => array( 'name' => 'Tarjetas de regalo', 'description' => 'Tarjetas con saldo, entrega programada y canje en el pago.', 'origin' => 'Gift Cards', 'depends' => array(), 'available' => false ),
			'funnels'       => array( 'name' => 'Embudos', 'description' => 'Pasos de venta (landing, pago, ofertas y gracias) con rutas y pruebas A/B.', 'origin' => 'Embudos', 'depends' => array( 'offers' ), 'available' => false ),
		);
		$own = $defs;
		if ( function_exists( 'apply_filters' ) ) {
			$extra = apply_filters( 'digitalisimo_store_module_definitions', array() );
			foreach ( is_array( $extra ) ? $extra : array() as $id => $def ) {
				// Un nicho no puede pisar un módulo propio, y su id sigue la misma forma.
				if ( isset( $own[ $id ] ) || ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_]{1,30}$/', $id ) || ! is_array( $def ) || empty( $def['name'] ) || empty( $def['file'] ) || ! is_string( $def['file'] ) ) {
					continue;
				}
				$defs[ $id ] = array(
					'name'        => (string) $def['name'],
					'description' => isset( $def['description'] ) ? (string) $def['description'] : '',
					'origin'      => isset( $def['origin'] ) ? (string) $def['origin'] : '',
					'depends'     => isset( $def['depends'] ) ? array_values( array_filter( (array) $def['depends'], 'is_string' ) ) : array(),
					'available'   => ! isset( $def['available'] ) || (bool) $def['available'],
					'file'        => $def['file'],
					'live'        => isset( $def['live'] ) && is_callable( $def['live'] ) ? $def['live'] : null,
					'switch'      => isset( $def['switch'] ) && is_callable( $def['switch'] ) ? $def['switch'] : null,
				);
			}
		}
		foreach ( $defs as $id => $def ) {
			$defs[ $id ] += array( 'live' => null, 'switch' => null, 'file' => '' );
			foreach ( $defs[ $id ]['depends'] as $dependency ) {
				if ( ! isset( $defs[ $dependency ] ) ) {
					$defs[ $id ]['available'] = false;
				}
			}
		}
		return $defs;
	}

	/** Módulos encendidos en este sitio (sólo los que existen y están en esta versión). */
	public static function enabled() {
		$saved = get_option( self::OPTION, array() );
		$defs  = self::definitions();
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $id ) {
			if ( is_string( $id ) && isset( $defs[ $id ] ) && $defs[ $id ]['available'] && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	public static function is_enabled( $id ) {
		return in_array( $id, self::enabled(), true );
	}

	/** ¿Está cargado (encendido, despierto y con sus dependencias) en esta petición? */
	public static function is_loaded( $id ) {
		return in_array( $id, self::$loaded, true );
	}

	/**
	 * Estado de un módulo: unavailable (próximamente), off, sleeping (su original está activo), waiting (falta una
	 * dependencia) u on.
	 */
	public static function state( $id ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $id ] ) || ! $defs[ $id ]['available'] ) {
			return 'unavailable';
		}
		if ( ! self::is_enabled( $id ) ) {
			return 'off';
		}
		if ( '' !== Originals::active( $id ) ) {
			return 'sleeping';
		}
		foreach ( $defs[ $id ]['depends'] as $dependency ) {
			if ( 'on' !== self::state( $dependency ) ) {
				return 'waiting';
			}
		}
		return 'on';
	}

	/**
	 * Carga los arranques de los módulos que deben correr: los propios al cargar Tienda ($external false) y los de
	 * los nichos en `plugins_loaded` ($external true).
	 *
	 * @param bool $external Módulos de plugins de nicho.
	 */
	public static function load( $external = false ) {
		$defs = self::definitions();
		foreach ( self::enabled() as $id ) {
			if ( ( '' !== $defs[ $id ]['file'] ) !== $external || 'on' !== self::state( $id ) || in_array( $id, self::$loaded, true ) ) {
				continue;
			}
			$file = $external ? $defs[ $id ]['file'] : DIGITALISIMO_STORE_DIR . 'modules/' . $id . '/module.php';
			if ( is_file( $file ) ) {
				require_once $file;
				self::$loaded[] = $id;
			}
		}
	}

	/** `plugins_loaded`: los módulos de los nichos. */
	public static function load_external() {
		// Los nichos que cargaron después de Tienda ya registraron sus originales: se vuelve a mirar.
		Originals::reset();
		self::load( true );
	}

	/**
	 * Enciende un módulo (con sus dependencias ya encendidas).
	 *
	 * @param string $id      Módulo.
	 * @param bool   $dry_run Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function enable( $id, $dry_run = false ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $id ] ) ) {
			return new \WP_Error( 'digitalisimo_store_module_unknown', sprintf( 'No existe el módulo «%s». Usa: %s.', $id, implode( ', ', array_keys( $defs ) ) ), array( 'status' => 400 ) );
		}
		if ( ! $defs[ $id ]['available'] ) {
			return new \WP_Error( 'digitalisimo_store_module_unavailable', sprintf( '«%s» todavía no está en esta versión de DIGITALÍSIMO Tienda.', $defs[ $id ]['name'] ), array( 'status' => 400 ) );
		}
		foreach ( $defs[ $id ]['depends'] as $dependency ) {
			if ( ! self::is_enabled( $dependency ) ) {
				return new \WP_Error( 'digitalisimo_store_module_dependency', sprintf( '«%s» necesita que primero enciendas «%s».', $defs[ $id ]['name'], $defs[ $dependency ]['name'] ), array( 'status' => 400 ) );
			}
		}
		$enabled = self::enabled();
		$changed = ! in_array( $id, $enabled, true );
		if ( $changed && ! $dry_run ) {
			$enabled[] = $id;
			self::save( $enabled );
		}
		return array( 'ok' => true, 'module' => $id, 'changed' => $changed, 'dry_run' => (bool) $dry_run, 'state' => $dry_run ? ( $changed ? 'on' : self::state( $id ) ) : self::state( $id ), 'original_active' => '' !== Originals::active( $id ) );
	}

	/**
	 * Apaga un módulo. Con datos vivos (por ejemplo, reglas encendidas) exige confirmar y dice cuántos son. No borra
	 * nada.
	 *
	 * @param string $id      Módulo.
	 * @param bool   $confirm Confirmado.
	 * @param bool   $dry_run Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function disable( $id, $confirm = false, $dry_run = false ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $id ] ) ) {
			return new \WP_Error( 'digitalisimo_store_module_unknown', sprintf( 'No existe el módulo «%s».', $id ), array( 'status' => 400 ) );
		}
		foreach ( self::enabled() as $other ) {
			if ( in_array( $id, $defs[ $other ]['depends'], true ) ) {
				return new \WP_Error( 'digitalisimo_store_module_dependent', sprintf( 'Primero apaga «%s», que necesita a «%s».', $defs[ $other ]['name'], $defs[ $id ]['name'] ), array( 'status' => 400 ) );
			}
		}
		$live = $defs[ $id ]['live'] ? (int) call_user_func( $defs[ $id ]['live'] ) : 0;
		$enabled = self::enabled();
		$changed = in_array( $id, $enabled, true );
		if ( $changed && $live > 0 && ! $confirm ) {
			return new \WP_Error( 'digitalisimo_store_module_live', sprintf( '«%s» tiene %d elemento(s) en uso (%s). Al apagarlo dejan de aplicarse, aunque no se borran. Confirma para apagarlo.', $defs[ $id ]['name'], $live, 'rules' === $id ? 'reglas encendidas' : 'datos vivos' ), array( 'status' => 409, 'live' => $live ) );
		}
		if ( $changed && ! $dry_run ) {
			self::save( array_values( array_diff( $enabled, array( $id ) ) ) );
		}
		return array( 'ok' => true, 'module' => $id, 'changed' => $changed, 'dry_run' => (bool) $dry_run, 'live' => $live );
	}

	/** Lista para la pantalla y el MCP. */
	public static function overview() {
		$out = array();
		foreach ( self::definitions() as $id => $def ) {
			$original = Originals::active( $id );
			$out[]    = array(
				'id'          => $id,
				'name'        => $def['name'],
				'description' => $def['description'],
				'available'   => (bool) $def['available'],
				'enabled'     => self::is_enabled( $id ),
				'state'       => self::state( $id ),
				'depends'     => $def['depends'],
				'original'    => '' !== $original ? Originals::name( $original ) : '',
				'live'        => $def['live'] && self::is_enabled( $id ) ? (int) call_user_func( $def['live'] ) : 0,
			);
		}
		return $out;
	}

	private static function save( array $enabled ) {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, array_values( $enabled ), '', true );
		} else {
			update_option( self::OPTION, array_values( $enabled ), true );
		}
	}

	/** Reglas encendidas (sin cargar el módulo: lee la opción). */
	public static function live_rules() {
		$rules = get_option( 'digitalisimo_store_rules', array() );
		$count = 0;
		foreach ( is_array( $rules ) ? $rules : array() as $rule ) {
			if ( is_array( $rule ) && ! empty( $rule['enabled'] ) && empty( $rule['deleted'] ) ) {
				$count++;
			}
		}
		return $count;
	}

	/** Cambio en un clic desde Conditional Shipping and Payments: importa sus reglas (las suyas quedan). */
	public static function switch_rules() {
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-engine.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-rules.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-csp-import.php';
		return Rules\Csp_Import::run();
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$loaded = array();
	}
}
