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
	/** WordPress mínimo del módulo Suscripciones (el de WooCommerce Subscriptions 9.4.2, del que deriva). */
	const SUBSCRIPTIONS_WP = '7.0';
	/** Acción de admin-post: pasar a renovación manual las suscripciones de PayPal (salida de «detenido»). */
	const PAYPAL_ACTION = 'digitalisimo_store_subscriptions_paypal_manual';

	/** @var string[] Módulos cargados en esta petición. */
	private static $loaded = array();

	/** @var string|null Estado del módulo justo antes de apagarlo (para lo que corre al apagarlo). */
	private static $was = null;

	/** @var array Notas de Suscripciones ya calculadas en esta petición (por archivo del original). */
	private static $notes = array();

	/** Olvida lo calculado en esta petición (tras activar o desactivar plugins, y en las pruebas). */
	public static function forget() {
		self::$notes = array();
	}

	/**
	 * Los módulos, en orden de valor para México (reparto del dueño del 2026-11-30).
	 *
	 * - live: cuántos elementos vivos tiene (apagarlo con alguno pide confirmar).
	 * - switch: el cambio en un clic desde el original (adopta o importa sus datos).
	 * - notes: lo que hay que saber antes del cambio: array( 'blocked' => motivo para no ofrecerlo, 'confirm' => lo que
	 *   se pierde y hay que aceptar ); '' si nada.
	 * - disabled: lo que corre al apagarlo (como la desactivación de un plugin), también al desactivar Tienda.
	 * - ready: '' si puede trabajar en este sitio, o por qué no (el módulo queda «detenido» y no se carga).
	 *
	 * @return array id => array( name, description, origin, depends, available, live, switch, notes, disabled, ready )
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
				'origin'      => 'WooCommerce Subscriptions (usa sus mismos datos)',
				'depends'     => array(),
				'available'   => true,
				'live'        => array( __CLASS__, 'live_subscriptions' ),
				'switch'      => array( __CLASS__, 'switch_subscriptions' ),
				'notes'       => array( __CLASS__, 'subscriptions_notes' ),
				'disabled'    => array( __CLASS__, 'subscriptions_disabled' ),
				'ready'       => array( __CLASS__, 'subscriptions_ready' ),
				'plugin_cap'  => true,
			),
			'addons'        => array(
				'name'        => 'Complementos de producto',
				'description' => 'Campos extra con costo en la ficha del producto: casillas, listas, texto, número, monto libre, archivo y fecha, por producto o en grupos para toda la tienda o por categoría. Se suman al precio (con su IVA) en el carrito, el pago clásico y el de bloques, y quedan en el pedido.',
				'origin'      => 'Product Add-Ons (usa sus mismos datos)',
				'depends'     => array(),
				'available'   => true,
				'live'        => array( __CLASS__, 'live_addons' ),
				'switch'      => array( __CLASS__, 'switch_addons' ),
			),
			'codes'         => array(
				'name'        => 'Códigos QR por pedido',
				'description' => 'Un código único por pedido (QR o de barras) en el correo y en Mi cuenta para recoger o validar la entrada, con un escáner para el lector o la cámara del teléfono.',
				'origin'      => 'Order Barcodes (usa sus mismos datos)',
				'depends'     => array(),
				'available'   => true,
				'switch'      => array( __CLASS__, 'switch_codes' ),
				'notes'       => array( __CLASS__, 'codes_notes' ),
			),
			'offers'        => array(
				'name'        => 'Ofertas',
				'description' => 'Oferta en el carrito (una casilla en el pago que agrega un producto al mismo pedido, con cualquier forma de pago) y oferta tras la compra (en la página de gracias, un pedido aparte con su propio pago: la compra no cambia y nada se cobra solo), con su informe.',
				'origin'      => 'Embudos (sus ofertas en el carrito se traen apagadas)',
				'depends'     => array(),
				'available'   => true,
				'live'        => array( __CLASS__, 'live_offers' ),
				'switch'      => array( __CLASS__, 'switch_offers' ),
				'notes'       => array( __CLASS__, 'offers_notes' ),
			),
			'onepage'       => array(
				'name'        => 'Pago en una página',
				'description' => 'Elegir productos y pagar en la misma página, con un shortcode o el widget de Elements; las páginas hechas con el original siguen funcionando.',
				'origin'      => 'One Page Checkout (usa su mismo shortcode y sus mismos datos)',
				'depends'     => array(),
				'available'   => true,
				'switch'      => array( __CLASS__, 'switch_same_data' ),
			),
			'campaigns'     => array(
				'name'        => 'Campañas de cupones',
				'description' => 'Agrupa cupones en campañas con fechas y un límite de pedidos para todos sus cupones, y mide pedidos, ingreso y descuento de cada una.',
				'origin'      => 'Coupon Campaigns (usa sus mismos datos)',
				'depends'     => array(),
				'available'   => true,
				'live'        => array( __CLASS__, 'live_campaigns' ),
				'switch'      => array( __CLASS__, 'switch_same_data' ),
			),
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
					'notes'       => isset( $def['notes'] ) && is_callable( $def['notes'] ) ? $def['notes'] : null,
					'disabled'    => isset( $def['disabled'] ) && is_callable( $def['disabled'] ) ? $def['disabled'] : null,
					'ready'       => isset( $def['ready'] ) && is_callable( $def['ready'] ) ? $def['ready'] : null,
				);
			}
		}
		foreach ( $defs as $id => $def ) {
			$defs[ $id ] += array( 'live' => null, 'switch' => null, 'notes' => null, 'disabled' => null, 'ready' => null, 'plugin_cap' => false, 'file' => '' );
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
	 * dependencia), blocked (encendido, pero no puede trabajar en este sitio: reason() dice por qué) u on.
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
		return '' !== self::reason( $id ) ? 'blocked' : 'on';
	}

	/**
	 * Por qué un módulo encendido y despierto no puede trabajar en este sitio, o ''.
	 *
	 * @param string $id Módulo.
	 * @return string
	 */
	public static function reason( $id ) {
		if ( ! self::woocommerce_active() ) {
			// Sin WooCommerce Tienda se queda quieta: ningún módulo se carga (y WooCommerce se puede desactivar).
			return 'Requiere WooCommerce activo en este sitio.';
		}
		$defs = self::definitions();
		return isset( $defs[ $id ] ) && $defs[ $id ]['ready'] ? (string) call_user_func( $defs[ $id ]['ready'] ) : '';
	}

	/**
	 * ¿Está WooCommerce activo en este sitio (o en la red)? Tienda carga antes que WooCommerce, así que se mira la lista de
	 * plugins activos, como hace WordPress.
	 */
	public static function woocommerce_active() {
		if ( class_exists( 'WooCommerce', false ) ) {
			return true;
		}
		return in_array( 'woocommerce/woocommerce.php', Originals::active_plugins(), true );
	}

	/**
	 * ¿Puede la persona actual encender o apagar este módulo? Los que valen como activar un plugin (Suscripciones: cobra,
	 * renueva y cambia la retención de stock) piden poder activar plugins o administrar el sitio; los demás, administrar la
	 * tienda.
	 *
	 * @param string $id Módulo.
	 * @return bool
	 */
	public static function can_manage_plugins() {
		return current_user_can( 'activate_plugins' ) || current_user_can( 'manage_options' );
	}

	/**
	 * ¿Puede la persona actual encender o apagar este módulo? (ver arriba)
	 *
	 * @param string $id Módulo.
	 * @return bool
	 */
	public static function can_toggle( $id ) {
		$defs = self::definitions();
		if ( isset( $defs[ $id ] ) && ! empty( $defs[ $id ]['plugin_cap'] ) ) {
			return self::can_manage_plugins();
		}
		return current_user_can( 'manage_woocommerce' );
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
			// Un arranque que devuelve false no se cargó (Suscripciones, si el original ya declaró sus clases).
			if ( is_file( $file ) && false !== ( require_once $file ) ) {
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
			if ( 'subscriptions' === $id ) {
				// Lo que venció mientras estaba apagado se pone al día en la primera carga con el módulo, y los datos se
				// vuelven a revisar (pudieron cambiar mientras tanto: el original, otra versión, PayPal).
				self::mark_resume();
				delete_option( 'digitalisimo_subscriptions_ready' );
				delete_transient( 'digitalisimo_subscriptions_not_ready' );
			}
		}
		$state = $dry_run ? ( $changed ? 'on' : self::state( $id ) ) : self::state( $id );
		return array( 'ok' => true, 'module' => $id, 'changed' => $changed, 'dry_run' => (bool) $dry_run, 'state' => $state, 'reason' => 'blocked' === $state ? self::reason( $id ) : '', 'original_active' => '' !== Originals::active( $id ) );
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
		// Dormido o detenido no aplica nada: apagarlo no cambia nada que haya que confirmar.
		$live = $defs[ $id ]['live'] && in_array( self::state( $id ), array( 'on', 'waiting' ), true ) ? (int) call_user_func( $defs[ $id ]['live'] ) : 0;
		$enabled = self::enabled();
		$changed = in_array( $id, $enabled, true );
		if ( $changed && $live > 0 && ! $confirm ) {
			$what = array( 'rules' => 'reglas encendidas', 'offers' => 'ofertas encendidas: los clientes dejan de verlas; las que ya están en un carrito salen de él', 'campaigns' => 'campañas con fechas o límite: mientras esté apagado, sus cupones valen fuera de fechas y sin límite', 'addons' => 'grupos o productos con complementos: los clientes dejan de verlos y de pagarlos', 'subscriptions' => 'suscripciones vivas: mientras esté apagado no se renuevan ni se avisan (no se borran). Al volver a encenderlo se cobra solo lo que venza en ese rato con menos de un periodo de atraso; lo demás se te pregunta. Si vas a volver a WooCommerce Subscriptions, antes registra el pago o cancela los pedidos anticipados pendientes y suspende o cobra las suscripciones en gracia (el original no los entiende)' );
			return new \WP_Error( 'digitalisimo_store_module_live', sprintf( '«%s» tiene %d elemento(s) en uso (%s). Al apagarlo dejan de aplicarse, aunque no se borran. Confirma para apagarlo.', $defs[ $id ]['name'], $live, isset( $what[ $id ] ) ? $what[ $id ] : 'datos vivos' ), array( 'status' => 409, 'live' => $live ) );
		}
		if ( $changed && ! $dry_run ) {
			self::$was = self::state( $id );
			self::save( array_values( array_diff( $enabled, array( $id ) ) ) );
			if ( $defs[ $id ]['disabled'] ) {
				call_user_func( $defs[ $id ]['disabled'] );
			}
			self::$was = null;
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
				'reason'      => self::is_enabled( $id ) && '' === $original ? self::reason( $id ) : '',
				'live'        => $def['live'] && in_array( self::state( $id ), array( 'on', 'waiting' ), true ) ? (int) call_user_func( $def['live'] ) : 0,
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

	/**
	 * Complementos en uso (sin cargar el módulo: lee la base): grupos publicados y productos con complementos propios.
	 * Apagar el módulo con alguno pide confirmar (los clientes dejan de verlos; no se borran).
	 */
	public static function live_addons() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return 0;
		}
		$groups   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'global_product_addon' AND post_status = 'publish'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombres fijos.
		$products = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT m.post_id) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_product_addons' AND m.meta_value NOT IN ('', 'a:0:{}') AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombres fijos.
		return $groups + $products;
	}

	/** Ofertas encendidas (sin cargar el módulo: lee la opción). */
	public static function live_offers() {
		$offers = get_option( 'digitalisimo_store_offers', array() );
		$count  = 0;
		foreach ( is_array( $offers ) ? $offers : array() as $offer ) {
			if ( is_array( $offer ) && ! empty( $offer['enabled'] ) && empty( $offer['deleted'] ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Antes del cambio desde el plugin de embudos: desactivarlo apaga también sus embudos (el módulo Embudos llega
	 * después). Se dice cuántos hay y el dueño lo acepta.
	 *
	 * @return array{blocked: string, confirm: string}
	 */
	public static function offers_notes() {
		require_once DIGITALISIMO_STORE_DIR . 'modules/offers/class-offers.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/offers/class-import.php';
		$funnels = Offers\Import::live_funnels();
		if ( $funnels < 1 ) {
			return array( 'blocked' => '', 'confirm' => '' );
		}
		return array( 'blocked' => '', 'confirm' => sprintf( 'Desactivar el plugin original apaga también sus %d embudo(s) publicados (sus páginas de pasos dejan de vender; el módulo Embudos de Tienda llega después). Sus ofertas en el carrito se traen apagadas para que las revises.', $funnels ) );
	}

	/** Cambio en un clic desde el plugin de embudos: trae sus ofertas en el carrito, apagadas (las suyas quedan). */
	public static function switch_offers() {
		require_once DIGITALISIMO_STORE_DIR . 'modules/offers/class-offers.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/offers/class-import.php';
		return Offers\Import::run();
	}

	/** Cambio en un clic de un módulo con los mismos datos que su original: no hay nada que importar. */
	public static function switch_same_data() {
		return array( 'ok' => true, 'adopted' => 'same-data' );
	}

	/** Campañas con fechas o límite (sin cargar el módulo: lee la base). */
	public static function live_campaigns() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! isset( $wpdb->termmeta ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT m.term_id) FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} t ON t.term_id = m.term_id AND t.taxonomy = 'coupon_campaign' WHERE m.meta_key IN ('_digitalisimo_campaign_start', '_digitalisimo_campaign_end', '_digitalisimo_campaign_limit') AND m.meta_value <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombres fijos.
	}

	/** Cambio en un clic desde Product Add-Ons: los datos son los mismos; no hay nada que importar. */
	public static function switch_addons() {
		return array( 'ok' => true, 'adopted' => 'same-data', 'live' => self::live_addons() );
	}

	/**
	 * Antes del cambio desde Order Barcodes: Box Office arma los códigos de sus boletos con el original; desactivarlo los
	 * dejaría sin código. Mientras Box Office esté activo, el cambio no se ofrece.
	 *
	 * @return array{blocked: string, confirm: string}
	 */
	public static function codes_notes() {
		foreach ( Originals::active_plugins() as $file ) {
			if ( 'woocommerce-box-office.php' === basename( $file ) ) {
				return array( 'blocked' => 'Box Office está activo y arma los códigos de sus boletos con el plugin original de códigos: si se desactiva, los boletos se quedan sin código. Mantén el original mientras uses Box Office.', 'confirm' => '' );
			}
		}
		return array( 'blocked' => '', 'confirm' => '' );
	}

	/** Cambio en un clic desde Order Barcodes: los códigos son los mismos; se toman su tipo y sus colores. */
	public static function switch_codes() {
		require_once DIGITALISIMO_STORE_DIR . 'modules/codes/class-image.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/codes/class-codes.php';
		return array( 'ok' => true, 'adopted' => 'same-data' ) + Codes\Codes::adopt_original_settings();
	}

	/** Cambio en un clic desde Conditional Shipping and Payments: importa sus reglas (las suyas quedan). */
	public static function switch_rules() {
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-engine.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-rules.php';
		require_once DIGITALISIMO_STORE_DIR . 'modules/rules/class-csp-import.php';
		return Rules\Csp_Import::run();
	}

	/* ---------------------------------------------------------------- Al activar o desactivar Tienda */

	/**
	 * Activar Tienda con Suscripciones encendido: lo que venció mientras estuvo desactivada se pone al día. Activada en toda
	 * la red, en cada sitio que tenga el módulo encendido.
	 *
	 * @param bool $network_wide Activada en toda la red.
	 */
	public static function plugin_activated( $network_wide = false ) {
		self::each_site( $network_wide, static function () {
			if ( self::is_enabled( 'subscriptions' ) ) {
				self::mark_resume();
			}
		} );
	}

	/**
	 * Desactivar Tienda es apagar sus módulos: corre lo de cada uno (como la desactivación de su plugin) y Suscripciones
	 * guarda la hora, para que al volver se ponga al día sólo lo que venció en ese rato. Desactivada en toda la red, en cada
	 * sitio que tenga módulos encendidos.
	 *
	 * @param bool $network_wide Desactivada en toda la red.
	 */
	public static function plugin_deactivated( $network_wide = false ) {
		self::each_site( $network_wide, static function () {
			$defs = self::definitions();
			Originals::reset();
			foreach ( self::enabled() as $id ) {
				if ( $defs[ $id ]['disabled'] && '' === Originals::active( $id ) ) {
					call_user_func( $defs[ $id ]['disabled'] );
				}
			}
		} );
		Originals::reset();
	}

	/**
	 * Corre $callback en este sitio o, si es en toda la red, en cada sitio activo de la red (hasta 1000).
	 *
	 * @param bool     $network_wide En toda la red.
	 * @param callable $callback     Lo que corre en cada sitio.
	 */
	private static function each_site( $network_wide, $callback ) {
		if ( ! $network_wide || ! function_exists( 'is_multisite' ) || ! is_multisite() || ! function_exists( 'get_sites' ) ) {
			call_user_func( $callback );
			return;
		}
		foreach ( (array) get_sites( array( 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'number' => 1000, 'fields' => 'ids' ) ) as $site ) {
			switch_to_blog( $site );
			call_user_func( $callback );
			restore_current_blog();
		}
	}

	/**
	 * Marca de puesta al día para la primera carga con el módulo, con la hora del último apagado: sólo lo que venció desde
	 * entonces puede cobrarse solo. Sin hora válida (primer encendido, el original trabajó en medio) va 0: sólo se lista.
	 *
	 * @param bool $safe_only Forzar 0 (tras el cambio en un clic o al despertar: lo atrasado es del original).
	 */
	private static function mark_resume( $safe_only = false ) {
		$since = $safe_only ? 0 : (int) get_option( 'digitalisimo_subscriptions_stopped_at', 0 );
		if ( get_option( 'woocommerce_subscriptions_is_active', false ) ) {
			// Al apagarse el módulo la borra; si está, el original la volvió a poner: trabajó en medio.
			$since = 0;
		}
		update_option( 'digitalisimo_subscriptions_resume', array( 'at' => time(), 'since' => $since ), false );
		delete_option( 'digitalisimo_subscriptions_stopped_at' );
	}

	/**
	 * Se activó un plugin: si es el original de Suscripciones, la hora del último apagado ya no vale (lo que el original
	 * deje atrasado no se cobra solo al volver).
	 *
	 * @param string $plugin       Archivo del plugin.
	 * @param bool   $network_wide En toda la red.
	 */
	public static function original_activated( $plugin, $network_wide = false ) {
		if ( ! Originals::is_original_of( 'subscriptions', (string) $plugin ) ) {
			return;
		}
		self::each_site( $network_wide, static function () {
			delete_option( 'digitalisimo_subscriptions_stopped_at' );
			// Una marca pendiente con ventana tampoco vale ya: lo que el original deje atrasado sólo se lista.
			$mark = get_option( 'digitalisimo_subscriptions_resume' );
			if ( is_array( $mark ) && ! empty( $mark['since'] ) ) {
				$mark['since'] = 0;
				update_option( 'digitalisimo_subscriptions_resume', $mark, false );
			}
		} );
	}

	/**
	 * Se desactivó el original de Suscripciones (a mano o con el cambio): donde el módulo esté encendido despierta, y lo que
	 * el original dejó atrasado sólo se lista (nunca se cobra solo).
	 *
	 * @param string $plugin       Archivo del plugin.
	 * @param bool   $network_wide En toda la red.
	 */
	public static function original_deactivated( $plugin, $network_wide = false ) {
		if ( ! Originals::is_original_of( 'subscriptions', (string) $plugin ) ) {
			return;
		}
		self::each_site( $network_wide, static function () {
			if ( self::is_enabled( 'subscriptions' ) ) {
				self::mark_resume( true );
			} else {
				delete_option( 'digitalisimo_subscriptions_stopped_at' );
			}
		} );
	}

	/* ---------------------------------------------------------------- Suscripciones */

	/**
	 * La convivencia del módulo de Suscripciones (se carga sola: no declara nada del original), o null si la clase que
	 * existe es la del plugin aparte DIGITALÍSIMO Suscripciones (activo en este sitio: otra versión, con otros métodos).
	 *
	 * @return string|null
	 */
	private static function subscriptions_coexistence() {
		$class = 'Digitalisimo\\Subscriptions\\Coexistence';
		$file  = DIGITALISIMO_STORE_DIR . 'modules/subscriptions/includes/digitalisimo/class-coexistence.php';
		if ( ! class_exists( $class, false ) ) {
			require_once $file;
			return $class;
		}
		$reflection = new \ReflectionClass( $class );
		return realpath( (string) $reflection->getFileName() ) === realpath( $file ) ? $class : null;
	}

	/**
	 * Suscripciones vivas (sin cargar el módulo: lee la base).
	 *
	 * @param string $prefix Prefijo de tablas (un sitio de la red); vacío: el de este sitio.
	 * @return int
	 */
	public static function live_subscriptions( $prefix = '' ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		$prefix = '' !== $prefix ? $prefix : $wpdb->prefix;
		$live   = "'wc-active','wc-on-hold','wc-pending-cancel','wc-pending'";
		if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}wc_orders WHERE type = 'shop_subscription' AND status IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}posts WHERE post_type = 'shop_subscription' AND post_status IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
	}

	/**
	 * Lo que impide usar los datos de suscripciones de ESTE sitio, o '': datos de una versión que el módulo no entiende
	 * (antes de 9.0 o después de 9.4.2) o suscripciones vivas de PayPal Standard o Reference (PayPal seguiría cobrando, o
	 * nadie cobraría, sin que nadie lo atienda).
	 *
	 * @param string $coexistence Clase de la convivencia del módulo.
	 * @return string
	 */
	private static function data_problem( $coexistence ) {
		$version = $coexistence::original_data_version();
		if ( '' !== $version && version_compare( $version, $coexistence::MAX_ORIGINAL_VERSION, '>' ) ) {
			return sprintf( 'Los datos de las suscripciones son de la versión %1$s del original, más nueva que la %2$s en la que se basa el módulo: no se usan, para no leerlos mal.', $version, $coexistence::MAX_ORIGINAL_VERSION );
		}
		if ( ! $coexistence::data_supported() ) {
			return sprintf( 'Los datos de las suscripciones son de una versión del original anterior a la %s: primero actualiza el original (él debe poner al día sus datos; si el módulo está encendido, apágalo antes de activar el original y vuelve al cambio en un clic).', $coexistence::MIN_ORIGINAL_VERSION );
		}
		$unsupported = $coexistence::unsupported();
		if ( $unsupported['paypal'] > 0 ) {
			return sprintf( '%d suscripción(es) viva(s) con renovación automática se cobran con PayPal Standard o PayPal Reference Transactions, que el módulo no trae: PayPal seguiría cobrando (o nadie cobraría) sin que nadie lo atienda. Cancélalas en PayPal y pásalas a renovación manual con enlace.', $unsupported['paypal'] );
		}
		return '';
	}

	/**
	 * ¿Puede trabajar el módulo en este sitio? Las mismas reglas que el cambio en un clic, también cuando el original se
	 * desactivó a mano o se fue antes de encender el módulo. Lo caro (contar PayPal) se recuerda por versión de datos.
	 *
	 * @return string '' o por qué no.
	 */
	public static function subscriptions_ready() {
		$wp = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
		if ( '' !== $wp && version_compare( $wp, self::SUBSCRIPTIONS_WP, '<' ) ) {
			return sprintf( 'Suscripciones necesita WordPress %1$s o más nuevo (este sitio tiene %2$s).', self::SUBSCRIPTIONS_WP, $wp );
		}
		$coexistence = self::subscriptions_coexistence();
		if ( null === $coexistence ) {
			return 'El plugin aparte DIGITALÍSIMO Suscripciones está activo en este sitio: desactívalo (usa los mismos datos).';
		}
		$version = $coexistence::original_data_version();
		if ( $coexistence::data_supported() && ( '' === $version || get_option( 'digitalisimo_subscriptions_ready', '' ) === $version ) ) {
			return '';
		}
		// Detenido se recuerda diez minutos (no se cuenta PayPal en cada visita a la tienda); listo, por versión de datos.
		$cached = get_transient( 'digitalisimo_subscriptions_not_ready' );
		if ( is_array( $cached ) && isset( $cached['version'], $cached['problem'] ) && $cached['version'] === $version ) {
			return (string) $cached['problem'];
		}
		$problem = self::data_problem( $coexistence );
		if ( '' !== $problem ) {
			set_transient( 'digitalisimo_subscriptions_not_ready', array( 'version' => $version, 'problem' => $problem ), 10 * MINUTE_IN_SECONDS );
			update_option( 'digitalisimo_subscriptions_was_blocked', 1, false );
		} else {
			if ( '' !== $version ) {
				update_option( 'digitalisimo_subscriptions_ready', $version, true );
			}
			if ( get_option( 'digitalisimo_subscriptions_was_blocked' ) ) {
				// Sale de «detenido»: lo que venció mientras tanto se lista (nada se cobra solo).
				delete_option( 'digitalisimo_subscriptions_was_blocked' );
				// Siempre sin ventana: una marca vieja con ventana no sobrevive al tiempo detenido.
				self::mark_resume( true );
			}
		}
		return $problem;
	}

	/**
	 * Antes del cambio desde WooCommerce Subscriptions (o desde el plugin aparte DIGITALÍSIMO Suscripciones): los datos se
	 * usan tal cual, así que valen las reglas de data_problem(), en este sitio y, con el original activado en toda la red,
	 * en cada sitio de la red, que además debe tener Tienda con Suscripciones encendido (si no, se quedaría sin quien
	 * renueve). Regalos, All Products for Subscriptions y las descargas por suscripción no vienen: se dice y se acepta.
	 *
	 * @return array{blocked: string, confirm: string}
	 */
	public static function subscriptions_notes() {
		$out   = array( 'blocked' => '', 'confirm' => '' );
		$file  = Originals::active( 'subscriptions' );
		$cache = &self::$notes;
		if ( isset( $cache[ $file ] ) ) {
			return $cache[ $file ];
		}
		$coexistence = self::subscriptions_coexistence();
		if ( null === $coexistence ) {
			// El original es el plugin aparte, que ya es este mismo código con los mismos datos: nada que revisar.
			return $cache[ $file ] = $out;
		}
		$coexistence::reset();
		$out['blocked'] = self::data_problem( $coexistence );
		if ( '' !== $out['blocked'] ) {
			return $cache[ $file ] = $out;
		}
		if ( '' !== $file && Originals::network_wide( $file ) ) {
			$missing = self::network_problems( $coexistence );
			if ( '' !== $missing ) {
				$out['blocked'] = $missing;
				return $cache[ $file ] = $out;
			}
		}
		$unsupported = $coexistence::unsupported();
		$lost        = array();
		if ( $unsupported['gifting'] ) {
			$lost[] = 'suscripciones de regalo';
		}
		if ( $unsupported['apfs'] ) {
			$lost[] = 'planes de suscripción en productos normales (All Products for Subscriptions)';
		}
		if ( $unsupported['downloads'] ) {
			$lost[] = 'descargas ligadas a suscripciones';
		}
		if ( $lost ) {
			$out['confirm'] = sprintf( 'Este sitio usa funciones del original que el módulo no trae y que dejarán de funcionar: %s.', implode( ', ', $lost ) );
		}
		return $cache[ $file ] = $out;
	}

	/**
	 * Con el original activado en toda la red: los sitios (activos, sin los archivados, marcados como spam o borrados) sin
	 * Tienda activo, sin el módulo encendido o con datos que el módulo no puede usar. Más de 500 sitios no se revisan uno
	 * por uno: el cambio se hace desde cada sitio.
	 *
	 * @param string $coexistence Clase de la convivencia del módulo.
	 * @return string '' o por qué no.
	 */
	private static function network_problems( $coexistence ) {
		if ( ! function_exists( 'get_sites' ) || ! function_exists( 'get_blog_option' ) || ! function_exists( 'switch_to_blog' ) ) {
			return '';
		}
		$query = array( 'archived' => 0, 'spam' => 0, 'deleted' => 0 );
		if ( (int) get_sites( $query + array( 'count' => true ) ) > 500 ) {
			return 'El original está activado en toda la red y la red tiene más de 500 sitios: desactívalo de la red sólo cuando cada sitio tenga Tienda con Suscripciones encendido.';
		}
		$store   = function_exists( 'plugin_basename' ) && defined( 'DIGITALISIMO_STORE_FILE' ) ? plugin_basename( DIGITALISIMO_STORE_FILE ) : 'digitalisimo-store/digitalisimo-store.php';
		$wide    = get_site_option( 'active_sitewide_plugins', array() );
		$network = is_array( $wide ) && isset( $wide[ $store ] );
		$missing = array();
		$data    = array();
		foreach ( (array) get_sites( $query + array( 'number' => 500, 'fields' => 'ids' ) ) as $site ) {
			$name    = (string) get_blog_option( $site, 'blogname', '' );
			$name    = '' !== $name ? $name : '#' . (int) $site;
			$active  = $network || in_array( $store, (array) get_blog_option( $site, 'active_plugins', array() ), true );
			$enabled = in_array( 'subscriptions', (array) get_blog_option( $site, self::OPTION, array() ), true );
			if ( ! $active || ! $enabled ) {
				$missing[] = $name;
				continue;
			}
			switch_to_blog( $site );
			$problem = self::data_problem( $coexistence );
			restore_current_blog();
			if ( '' !== $problem ) {
				$data[] = $name . ': ' . $problem;
			}
		}
		if ( $missing ) {
			return sprintf( 'El original está activado en toda la red: desactivarlo dejaría sin renovaciones a los sitios que no tienen Suscripciones encendido en DIGITALÍSIMO Tienda. Enciéndelo primero en: %s.', implode( ', ', $missing ) );
		}
		if ( $data ) {
			return 'El original está activado en toda la red y hay sitios con datos que el módulo no puede usar. ' . implode( ' ', $data );
		}
		return '';
	}

	/**
	 * Salida de «detenido» por PayPal sin editar la base: el dueño confirma que ya las canceló en PayPal y pasan a
	 * renovación manual (su pedido con enlace de pago, que admite todas las formas de pago). Sólo las vivas con PayPal y
	 * renovación automática; el resto no se toca.
	 *
	 * @return int Cuántas pasaron.
	 */
	public static function subscriptions_paypal_to_manual() {
		global $wpdb;
		$coexistence = self::subscriptions_coexistence();
		if ( null === $coexistence || ! is_object( $wpdb ) ) {
			return 0;
		}
		$ids = $coexistence::paypal_ids();
		foreach ( $ids as $id ) {
			if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ) {
				$wpdb->delete( $wpdb->prefix . 'wc_orders_meta', array( 'order_id' => $id, 'meta_key' => '_requires_manual_renewal' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
				$wpdb->insert( $wpdb->prefix . 'wc_orders_meta', array( 'order_id' => $id, 'meta_key' => '_requires_manual_renewal', 'meta_value' => 'true' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			}
			// También en la tabla de entradas (sin HPOS es la única; con la sincronización, la copia).
			update_post_meta( $id, '_requires_manual_renewal', 'true' );
			// Caché de pedidos (con caché de objetos se leería un rato como automática).
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( $id );
			}
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $id, 'orders' );
			}
			if ( function_exists( 'wc_get_container' ) && class_exists( '\\Automattic\\WooCommerce\\Caches\\OrderCache' ) ) {
				wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $id );
			}
		}
		delete_option( 'digitalisimo_subscriptions_ready' );
		delete_transient( 'digitalisimo_subscriptions_not_ready' );
		return count( $ids );
	}

	/** admin-post de la salida de «detenido» por PayPal. */
	public static function handle_paypal_manual() {
		if ( ! self::can_manage_plugins() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar suscripciones.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::PAYPAL_ACTION );
		if ( 'blocked' !== self::state( 'subscriptions' ) || false === strpos( self::reason( 'subscriptions' ), 'PayPal' ) ) {
			// Sólo como salida de «detenido» por PayPal (un enlace viejo no cambia nada).
			wp_die( esc_html__( 'Suscripciones no está detenido por PayPal: no hay nada que cambiar.', 'digitalisimo-store' ), 409 );
		}
		self::subscriptions_paypal_to_manual();
		wp_safe_redirect( add_query_arg( array( 'page' => Admin::SLUG ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * El cambio en un clic desde WooCommerce Subscriptions: no hay nada que importar (los datos son los mismos). Deja la
	 * marca para que la primera carga con el módulo confirme que las tareas programadas siguen atendidas.
	 */
	public static function switch_subscriptions() {
		$coexistence = self::subscriptions_coexistence();
		$file        = Originals::active( 'subscriptions' );
		$mark        = array( 'time' => time(), 'from' => $file, 'version' => (string) get_option( 'wcs_plugin_version', '' ), 'network' => '' !== $file && Originals::network_wide( $file ) );
		update_option( 'digitalisimo_subscriptions_switched', $mark, false );
		// Lo que el original dejó atrasado no se cobra solo: se lista y decide el dueño.
		self::mark_resume( true );
		$pending = 0;
		if ( null !== $coexistence ) {
			$coexistence::reset();
			$pending = $coexistence::pending_actions();
		}
		return array( 'ok' => true, 'adopted' => 'same-data', 'pending' => $pending );
	}

	/**
	 * Al apagar Suscripciones (o desactivar Tienda con él cargado), lo que hacía la desactivación del original: deja de
	 * contar como activo (al volver, sus valores de fábrica y sus direcciones de Mi cuenta se revisan otra vez) y las
	 * direcciones de Mi cuenta se regeneran sin las suyas en la carga siguiente. Dormido no toca nada: esas opciones son
	 * del original, que sigue activo.
	 */
	public static function subscriptions_disabled() {
		if ( '' !== Originals::active( 'subscriptions' ) ) {
			delete_option( 'digitalisimo_subscriptions_stopped_at' );
			return;
		}
		// ¿Trabajaba? (cargado en esta petición o, en otro sitio de la red, encendido y despierto). Si no, no hay apagado
		// que medir: al volver será como un primer encendido (sólo se lista).
		$was     = null !== self::$was ? self::$was : ( self::is_enabled( 'subscriptions' ) ? self::state( 'subscriptions' ) : 'off' );
		// Sólo por el estado del sitio (is_loaded() es de la petición: en una red, otro sitio pudo estar detenido).
		$running = 'on' === $was;
		delete_option( 'woocommerce_subscriptions_is_active' );
		delete_option( 'rewrite_rules' );
		// La hora del apagado: al volver se pone al día sólo lo que venció desde ahora (lo de antes se le pregunta al dueño).
		if ( $running ) {
			update_option( 'digitalisimo_subscriptions_stopped_at', time(), false );
		} else {
			delete_option( 'digitalisimo_subscriptions_stopped_at' );
		}
		if ( self::is_loaded( 'subscriptions' ) ) {
			do_action( 'woocommerce_subscriptions_deactivated' );
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$loaded = array();
	}
}
