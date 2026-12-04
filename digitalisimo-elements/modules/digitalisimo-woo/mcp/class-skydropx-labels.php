<?php
namespace Digitalisimo\Elements\Woo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Guías de envío de Skydropx desde el Asistente y el MCP: cotizar un pedido, hacer (y pagar) su guía, cancelarla y hacer
 * las de varios pedidos pagados en un lote (pedido del dueño del 2026-12-04: «el Asistente debe poder hacer también lo
 * sensible, pero preguntando antes y de forma clara»). Es global: vale en toda tienda con Skydropx, sin interruptor por
 * sitio; lo que protege es la tarjeta con el costo y la confirmación.
 *
 * El plugin de Skydropx para WooCommerce no hace guías (sólo cotiza en el carrito, recibe los pedidos y descarga la guía
 * que la persona hizo en su panel), así que esto habla con la API pública de Skydropx PRO (`/api/v1`, OAuth con el
 * Client ID y el Client Secret de la cuenta: Configuración → Conexiones → API de Skydropx):
 * - `POST /api/v1/oauth/token` (client_credentials): el token, en un transitorio hasta poco antes de vencer.
 * - `POST /api/v1/quotations` y `GET /api/v1/quotations/{id}` hasta `is_completed`: las tarifas, con `total` (envío,
 *   IVA y cargo por servicio) y `days`.
 * - `GET /api/v1/finance/credits`: el saldo, para no intentar una guía que no alcanza.
 * - `POST /api/v1/shipments` con `rate_id` y `unique_shipment: true` (Skydropx repite la misma respuesta para el mismo
 *   `rate_id` durante 96 horas en lugar de crear otro envío) y `GET /api/v1/shipments/{id}` mientras se genera.
 * - `POST /api/v1/shipments/{id}/cancellations` con `reason`: Skydropx revisa la cancelación (`status`). La API no dice
 *   en cuántos días regresa el dinero, ni si lo regresa: eso lo decide Skydropx.
 *
 * Reglas: hacer o cancelar una guía exige `confirm: true` (sin él sólo devuelve la tarjeta, y nada se cobra); nunca se
 * hacen dos guías del mismo pedido (meta propia del pedido, el rastreo que lee el plugin, un candado por pedido y
 * cotización con `add_option()`, que es atómico, y `unique_shipment` en Skydropx); el lote son 20 guías como mucho; todo
 * pide `manage_woocommerce`. El Client Secret y el token nunca salen en respuestas, tarjetas, notas ni bitácora (D-0070):
 * se leen sólo para firmar la petición, y cualquier texto de Skydropx que se repita pasa por `plain()`.
 */
final class Skydropx_Labels {
	/** Ajustes de la conexión (sin carga automática): client_id, client_secret, sender_phone, consignment_note, package_type. */
	const OPTION = 'digitalisimo_woo_skydropx_api';

	/** Constantes de `wp-config.php` que mandan sobre la opción (sitios administrados por el hosting). */
	const CLIENT_ID_CONSTANT = 'DIGITALISIMO_SKYDROPX_CLIENT_ID';
	const SECRET_CONSTANT    = 'DIGITALISIMO_SKYDROPX_CLIENT_SECRET';
	const BASE_CONSTANT      = 'DIGITALISIMO_SKYDROPX_API_BASE';

	/** API de Skydropx PRO (la de su documentación oficial). */
	const API_BASE = 'https://api-pro.skydropx.com';

	/** Transitorios: token (por Client ID), cotización de un pedido y plan de un lote (por usuario). */
	const TOKEN_CACHE = 'digitalisimo_woo_skydropx_token_';
	const QUOTE_CACHE = 'digitalisimo_woo_skydropx_guia_q_';
	const BATCH_CACHE = 'digitalisimo_woo_skydropx_guia_b_';

	/** Vida de una cotización guardada (los precios pueden cambiar; Skydropx guarda la tarifa 96 horas). */
	const QUOTE_TTL = 1800;

	/** Meta del pedido con la guía hecha desde aquí. */
	const META = '_digitalisimo_skydropx_guia';

	/** Candado por pedido (opción), y cuándo se considera abandonado. */
	const LOCK       = 'digitalisimo_skydropx_guia_lock_';
	const LOCK_STALE = 600;

	/** Guías por lote, opciones que se muestran y consultas de una cotización o un envío en proceso. */
	const BATCH_MAX   = 20;
	const OPTIONS_MAX = 6;
	const POLLS       = 5;

	/** Tipo de paquete por defecto (4G: caja de cartón, el del ejemplo de Skydropx). */
	const DEFAULT_PACKAGE = '4G';

	/** Prefijo de los errores en los que nada se hizo ni se cobró (el Asistente lo dice así). */
	const NOTHING = 'digitalisimo_woo_skydropx_guia_';

	/** Error cuando no se sabe si Skydropx hizo la guía. */
	const UNKNOWN = 'digitalisimo_woo_mcp_skydropx_unknown';

	/** Estados de una guía guardada que ya no cuentan como guía del pedido. */
	const GONE = array( 'cancelled', 'failed', 'rejected' );

	/** Token de esta petición (para no pedirlo dos veces y para borrarlo de cualquier texto). @var string */
	private static $token = '';

	// =================================================================================================================
	// Entrada.

	/** Valida los parámetros propios de cada acción (`Skydropx::resolve()` ya resolvió `order_id`). */
	public static function resolve( array $plan, array $input ) {
		$action          = $plan['action'];
		$plan['confirm'] = false;
		if ( array_key_exists( 'confirm', $input ) ) {
			if ( ! is_bool( $input['confirm'] ) ) {
				return self::input_error( 'confirm es true o false.' );
			}
			$plan['confirm'] = $input['confirm'];
		}
		if ( 'create_label' === $action ) {
			// La opción va por su código (`choice`), atado a la tarifa y al precio exactos que vio la persona: si alguien
			// vuelve a cotizar entre la tarjeta y el clic, la opción de la tarjeta sigue siendo la misma.
			$plan['choice'] = '';
			if ( array_key_exists( 'choice', $input ) ) {
				if ( ! is_string( $input['choice'] ) || 1 !== preg_match( '/^[a-f0-9]{10}$/', $input['choice'] ) ) {
					return self::input_error( 'choice es el código de la opción que dio label_options (10 letras y números).' );
				}
				$plan['choice'] = $input['choice'];
			}
		}
		if ( 'cancel_label' === $action ) {
			$plan['reason'] = 'Ya no es necesario';
			if ( array_key_exists( 'reason', $input ) ) {
				if ( ! is_string( $input['reason'] ) || '' === trim( $input['reason'] ) || self::length( $input['reason'] ) > 200 ) {
					return self::input_error( 'reason es texto de 1 a 200 caracteres.' );
				}
				$plan['reason'] = trim( sanitize_text_field( $input['reason'] ) );
			}
		}
		if ( 'batch_options' === $action ) {
			$plan['date'] = function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
			if ( array_key_exists( 'date', $input ) ) {
				if ( ! is_string( $input['date'] ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $input['date'], $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
					return self::input_error( 'date es una fecha AAAA-MM-DD.' );
				}
				$plan['date'] = $input['date'];
			}
			$plan['statuses'] = array( 'processing' );
			if ( array_key_exists( 'statuses', $input ) ) {
				if ( ! is_array( $input['statuses'] ) || ! $input['statuses'] ) {
					return self::input_error( 'statuses es una lista de estados de pedido (processing, on-hold…).' );
				}
				$statuses = array();
				foreach ( $input['statuses'] as $status ) {
					if ( ! is_string( $status ) || 1 !== preg_match( '/^(wc-)?[a-z0-9_-]{1,40}$/', $status ) ) {
						return self::input_error( 'statuses es una lista de estados de pedido (processing, on-hold…).' );
					}
					$statuses[] = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
				}
				$plan['statuses'] = array_values( array_unique( $statuses ) );
			}
			$plan['prefer'] = 'cheapest';
			if ( array_key_exists( 'prefer', $input ) ) {
				if ( ! in_array( $input['prefer'], array( 'cheapest', 'fastest' ), true ) ) {
					return self::input_error( 'prefer es cheapest (la más barata) o fastest (la que llega antes).' );
				}
				$plan['prefer'] = $input['prefer'];
			}
		}
		if ( 'create_labels' === $action ) {
			if ( ! isset( $input['batch'] ) || ! is_string( $input['batch'] ) || 1 !== preg_match( '/^[a-f0-9]{12}$/', $input['batch'] ) ) {
				return self::input_error( 'create_labels necesita batch: el código del lote que dio batch_options.' );
			}
			$plan['batch'] = $input['batch'];
		}
		return $plan;
	}

	/** Ejecuta una acción de guías. */
	public static function run( array $plan ) {
		switch ( $plan['action'] ) {
			case 'label_options':
				return self::do_label_options( $plan );
			case 'create_label':
				return self::do_create_label( $plan );
			case 'cancel_label':
				return self::do_cancel_label( $plan );
			case 'batch_options':
				return self::do_batch_options( $plan );
			case 'create_labels':
				return self::do_create_labels( $plan );
		}
		return self::input_error( 'Acción desconocida.' );
	}

	// =================================================================================================================
	// label_options: las opciones de un pedido.

	private static function do_label_options( array $plan ) {
		$order = Skydropx::order_access( $plan['id'], 'edit' );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$number   = self::number_of( $order );
		$existing = self::existing( $order );
		if ( $existing && 'pending' !== $existing['status'] ) {
			return array(
				'ok'     => true,
				'tool'   => Skydropx_Tool::TOOL,
				'action' => 'label_options',
				'data'   => array(
					'order_id'     => $plan['id'],
					'order_number' => $number,
					'has_label'    => true,
					'label'        => self::public_label( $existing ),
					'options'      => array(),
				),
				'notice' => 'unknown' === $existing['status']
					? self::has_label_text( $number, $existing ) . ' Para no pagar dos, vuelve a pedirla con create_label (order_id y confirm:true, sin choice): repito la misma opción y Skydropx no la cobra otra vez.'
					: self::has_label_text( $number, $existing ) . ' No hace falta otra; si de verdad necesitas una nueva, primero hay que cancelar esa.',
			);
		}
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$shipment = self::shipment_data( $order, false );
		if ( is_wp_error( $shipment ) ) {
			return $shipment;
		}
		$rates = self::quote( $shipment );
		if ( is_wp_error( $rates ) ) {
			return $rates;
		}
		$quotation_id = (string) $rates['quotation_id'];
		$rates        = array_slice( $rates['rates'], 0, self::OPTIONS_MAX );
		$choices = self::choices( $plan['id'] );
		$options = array();
		foreach ( $rates as $i => $rate ) {
			$choice             = self::choice_code( $plan['id'], $quotation_id, $rate );
			$choices[ $choice ] = array(
				'quotation_id' => $quotation_id,
				'rate'         => $rate,
				'created'      => time(),
			);
			$options[]          = array(
				'option'  => $i + 1,
				'choice'  => $choice,
				'carrier' => $rate['carrier'],
				'service' => $rate['service'],
				'days'    => $rate['days'],
				'price'   => $rate['total'],
				'text'    => self::rate_text( $rate ),
			);
		}
		set_transient( self::quote_key( $plan['id'] ), $choices, self::QUOTE_TTL );
		$balance = self::balance();
		$setup   = self::setup_missing( true );
		$data  = array(
			'order_id'           => $plan['id'],
			'order_number'       => $number,
			'has_label'          => (bool) $existing,
			'options'            => $options,
			'balance'            => $balance,
			'balance_text'       => null === $balance ? '' : 'Tu saldo en Skydropx: ' . self::money( $balance, $rates[0]['currency'] ?? 'MXN' ) . '.',
			'expires_in_minutes' => (int) ( self::QUOTE_TTL / 60 ),
		);
		$notice = 'Enséñale estas opciones a la persona con palabras sencillas (paquetería, en cuántos días llega y el precio con IVA) y pregúntale cuál quiere. Después llama create_label con order_id, choice (el código de la opción que eligió) y confirm:true: la persona ve el costo en una tarjeta y confirma antes de que se cobre. Las opciones valen ' . $data['expires_in_minutes'] . ' minutos.';
		if ( $setup ) {
			$data['missing_setup'] = $setup;
			$notice               .= ' Antes de poder pagar la guía falta: ' . implode( '; ', $setup ) . '.';
		}
		return array(
			'ok'     => true,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'label_options',
			'data'   => $data,
			'notice' => $notice,
		);
	}

	// =================================================================================================================
	// create_label: hacer y pagar la guía de un pedido.

	private static function do_create_label( array $plan ) {
		$order = Skydropx::order_access( $plan['id'], 'edit' );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$existing = self::existing( $order );
		if ( $existing && 'pending' === $existing['status'] && '' !== $existing['shipment_id'] ) {
			// Ya se pagó y Skydropx la estaba generando: sólo se pregunta cómo va. Nada se cobra otra vez.
			$ready = self::ready();
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			return self::finish_pending( $order, $existing );
		}
		if ( $existing && 'unknown' !== $existing['status'] ) {
			return self::fail( 'has_label', self::has_label_text( self::number_of( $order ), $existing ) . ' No hice otra ni se cobró nada. Si necesitas una nueva, primero cancela esa.', 422 );
		}
		$picked = self::picked( $order, $plan['choice'], $existing );
		if ( is_wp_error( $picked ) ) {
			return $picked;
		}
		if ( ! $plan['confirm'] ) {
			return self::needs_confirmation( 'create_label', $plan, self::card( null, Skydropx_Tool::ABILITY, array( 'action' => 'create_label', 'order_id' => $plan['id'], 'choice' => $plan['choice'] ) ) );
		}
		$quote = array( 'quotation_id' => $picked['quotation_id'] );
		$rate  = $picked['rate'];
		self::long_request();
		$ready = self::ready( true );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$balance = self::balance();
		if ( null !== $balance && $balance + 0.005 < $rate['total'] ) {
			return self::fail( 'balance', 'Tu saldo de Skydropx es de ' . self::money( $balance, $rate['currency'] ) . ' y esta guía cuesta ' . self::money( $rate['total'], $rate['currency'] ) . '. No alcanza, así que no hice la guía ni se cobró nada. Recarga saldo en Skydropx y vuelve a intentarlo.', 402 );
		}
		$made = self::make( $order, (string) $quote['quotation_id'], $rate );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		return array(
			'ok'     => true,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'create_label',
			'data'   => $made,
			'notice' => $made['text'],
		);
	}

	/**
	 * La tarifa que se cobrará: la de un resultado dudoso anterior (se repite la MISMA: Skydropx no la cobra dos veces) o
	 * la de la opción elegida, por su código. Nunca la «opción 1» de la cotización más reciente.
	 *
	 * @return array|\WP_Error `quotation_id` y `rate`.
	 */
	private static function picked( $order, string $choice, $existing ) {
		if ( $existing && 'unknown' === $existing['status'] && is_array( $existing['rate'] ) ) {
			return array(
				'quotation_id' => (string) $existing['quotation_id'],
				'rate'         => $existing['rate'],
			);
		}
		$choices = '' !== $choice ? self::choices( (int) $order->get_id() ) : array();
		if ( ! isset( $choices[ $choice ] ) ) {
			return self::fail( 'expired', 'Ya no tengo esa opción de envío del pedido ' . self::number_of( $order ) . ' (las opciones duran ' . (int) ( self::QUOTE_TTL / 60 ) . ' minutos). No se cobró nada: pide de nuevo las opciones (label_options).', 422 );
		}
		return $choices[ $choice ];
	}

	/** Las opciones vigentes de un pedido para este usuario, por código (una cotización nueva no borra las anteriores). */
	private static function choices( int $order_id ): array {
		$saved = get_transient( self::quote_key( $order_id ) );
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $code => $entry ) {
			if ( is_array( $entry ) && isset( $entry['rate'], $entry['created'] ) && time() - (int) $entry['created'] < self::QUOTE_TTL ) {
				$out[ (string) $code ] = $entry;
			}
		}
		return $out;
	}

	/** Código de una opción: pedido, cotización, tarifa y precio (si cambia cualquiera, es otro código). */
	private static function choice_code( int $order_id, string $quotation_id, array $rate ): string {
		return substr( hash( 'sha256', get_current_blog_id() . '|' . $order_id . '|' . $quotation_id . '|' . $rate['rate_id'] . '|' . $rate['total'] . '|' . $rate['currency'] ), 0, 10 );
	}

	/**
	 * Hace la guía de un pedido con una tarifa ya elegida: candado, envío, espera (salvo `$wait` false: el lote espera
	 * todas juntas) y guardado. Devuelve los datos de la guía o el error (con `NOTHING` si no se cobró, `UNKNOWN` si no
	 * se sabe).
	 */
	private static function make( $order, string $quotation_id, array $rate, bool $wait = true ) {
		$order_id = (int) $order->get_id();
		$shipment = self::shipment_data( $order, true );
		if ( is_wp_error( $shipment ) ) {
			return $shipment;
		}
		$key = self::idempotency_key( $order_id, $quotation_id, (string) $rate['rate_id'] );
		// Un candado POR PEDIDO (no por tarifa): dos pestañas con opciones distintas, el Asistente y el MCP a la vez, o un
		// lote y una guía suelta, nunca pagan dos guías del mismo pedido.
		if ( ! self::lock( $order_id ) ) {
			$before = self::existing( $order );
			return self::fail(
				'busy',
				$before && 'unknown' === $before['status']
					? 'Hace poco no supe si Skydropx hizo la guía del pedido ' . self::number_of( $order ) . '. Para no pagarla dos veces, espera unos minutos y vuelve a pedirla: repito la misma opción y Skydropx no la cobra otra vez.'
					: 'La guía del pedido ' . self::number_of( $order ) . ' ya se está haciendo (otro clic llegó primero). No se cobró dos veces: espera unos segundos y revisa el pedido.',
				409
			);
		}
		// Ya con el candado, el pedido se lee de nuevo: otra petición pudo guardar su guía mientras tanto.
		$fresh = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$order = is_object( $fresh ) ? $fresh : $order;
		$now   = self::existing( $order );
		if ( $now && ! ( 'unknown' === $now['status'] && ( $now['key'] ?? '' ) === $key ) ) {
			self::unlock( $order_id );
			return self::fail( 'has_label', self::has_label_text( self::number_of( $order ), $now ) . ' No hice otra ni se cobró nada.', 422 );
		}
		// Antes de pagar, el pedido anota la tarifa: si la petición se corta después del cobro, la guía no se pierde ni se
		// paga otra (el siguiente intento repite ESTA tarifa y Skydropx devuelve el mismo envío).
		self::store(
			$order,
			array(
				'status'       => 'unknown',
				'quotation_id' => $quotation_id,
				'rate'         => $rate,
				'key'          => $key,
				'started'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
			)
		);
		$order->save();
		$settings = self::settings();
		$package  = array(
			'package_number'   => '1',
			'consignment_note' => $settings['consignment_note'],
			'package_type'     => $settings['package_type'],
		);
		$answer   = self::api(
			'POST',
			'/api/v1/shipments',
			array(
				'shipment' => array(
					'rate_id'          => (string) $rate['rate_id'],
					'unique_shipment'  => true,
					'printing_format'  => 'standard',
					'address_from'     => $shipment['from'],
					'address_to'       => $shipment['to'],
					'packages'         => array( $package ),
					// También arriba, donde los valida su respuesta de error «Invalid Structure».
					'consignment_note' => $settings['consignment_note'],
					'package_type'     => $settings['package_type'],
				),
			)
		);
		$code     = (int) $answer['code'];
		$data     = $code >= 200 && $code < 300 ? self::shipment_of( $answer['json'] ) : null;
		if ( 0 === $code || $code >= 500 || 409 === $code || ( $data && '' === $data['id'] ) ) {
			// No se sabe si Skydropx la hizo: el candado se queda (vence solo) y el pedido recuerda la tarifa.
			return new \WP_Error( self::UNKNOWN, 'No sé si Skydropx hizo la guía del pedido ' . self::number_of( $order ) . ': ' . ( 409 === $code ? 'todavía la está procesando.' : 'no respondió bien.' ) . ' No la pidas en el panel de Skydropx todavía: en unos minutos vuelve a pedirla aquí; repito la misma opción y Skydropx no la cobra dos veces.', array( 'status' => 0 === $code ? 504 : ( $code >= 500 || 409 === $code ? $code : 502 ) ) );
		}
		if ( $code >= 400 ) {
			// Skydropx dijo que no: no hay guía ni cobro. El pedido queda libre.
			self::store( $order, array( 'status' => 'rejected', 'key' => $key ) );
			$order->save();
			self::unlock( $order_id );
			return self::fail( 'rejected', self::rejection( $answer, $rate ), 402 === $code ? 402 : 422 );
		}
		$data = $wait ? self::wait_shipment( $data ) : $data;
		if ( 'failed' === $data['status'] ) {
			self::store( $order, array( 'status' => 'failed', 'shipment_id' => $data['id'], 'key' => $key ) );
			$order->add_order_note( 'Skydropx dijo que no pudo hacer la guía de envío' . ( '' !== $data['error'] ? ': ' . self::plain( $data['error'] ) : '' ) . '.' );
			$order->save();
			self::unlock( $order_id );
			// No se da por «no se hizo nada»: el envío llegó a existir en Skydropx.
			return new \WP_Error( 'digitalisimo_woo_mcp_skydropx_label_failed', 'Skydropx dijo que no pudo hacer la guía del pedido ' . self::number_of( $order ) . ( '' !== $data['error'] ? ': ' . self::plain( $data['error'] ) : '' ) . '. Antes de intentar otra vez, revisa en tu saldo de Skydropx si se descontó; si fue así, pídele a Skydropx que te lo regrese.', array( 'status' => 502 ) );
		}
		$saved = self::save_label( $order, $data, $rate, $quotation_id, $key );
		self::unlock( $order_id );
		return $saved;
	}

	/** Nombre del candado de un pedido (una fila de wp_options, sin carga automática). */
	public static function lock_name( int $order_id ): string {
		return self::LOCK . (int) get_current_blog_id() . '_' . $order_id;
	}

	/**
	 * Toma el candado de un pedido. Con `$wpdb`, `INSERT IGNORE` (atómico: `add_option()` no lo es, porque hace
	 * `ON DUPLICATE KEY UPDATE` y dos peticiones simultáneas «ganarían»); uno abandonado (más de 10 minutos) lo toma
	 * sólo quien cambia su valor viejo. Sin `$wpdb` (pruebas), `add_option()`.
	 */
	private static function lock( int $order_id ): bool {
		global $wpdb;
		$name = self::lock_name( $order_id );
		$now  = time();
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) ) {
			$rows = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $now ) );
			if ( 1 === (int) $rows ) {
				return true;
			}
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( '' === $held || $now - (int) $held < self::LOCK_STALE ) {
				return false;
			}
			return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, $held ) );
		}
		if ( add_option( $name, (string) $now, '', 'no' ) ) {
			return true;
		}
		$held = (string) get_option( $name, '' );
		if ( '' === $held || $now - (int) $held < self::LOCK_STALE ) {
			return false;
		}
		update_option( $name, (string) $now, false );
		return true;
	}

	private static function unlock( int $order_id ): void {
		global $wpdb;
		$name = self::lock_name( $order_id );
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'delete' ) ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
			return;
		}
		delete_option( $name );
	}

	/** Guarda la guía en el pedido (meta, rastreo que lee el plugin y nota) y arma lo que se responde. */
	private static function save_label( $order, array $data, array $rate, string $quotation_id, string $key ): array {
		$pending = '' === $data['tracking'] || '' === $data['label_url'];
		$record  = array(
			'status'       => $pending ? 'pending' : 'active',
			'shipment_id'  => $data['id'],
			'tracking'     => $data['tracking'],
			'label_url'    => $data['label_url'],
			'tracking_url' => $data['tracking_url'],
			'carrier'      => '' !== $data['carrier'] ? $data['carrier'] : $rate['carrier'],
			'service'      => $rate['service'],
			'days'         => $rate['days'],
			'total'        => $rate['total'],
			'currency'     => $rate['currency'],
			'quotation_id' => $quotation_id,
			'rate'         => $rate,
			'key'          => $key,
			'created'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		self::store( $order, $record );
		if ( ! $pending ) {
			self::set_tracking_meta( $order, $record );
		}
		$order->add_order_note( self::note_created( $record ) );
		$order->save();
		return self::label_result( $order, $record, false );
	}

	/** Una guía pagada que Skydropx seguía generando: se consulta otra vez, sin cobrar. */
	private static function finish_pending( $order, array $existing ) {
		$data = self::wait_shipment(
			array(
				'id'           => $existing['shipment_id'],
				'status'       => 'pending',
				'tracking'     => '',
				'label_url'    => '',
				'tracking_url' => '',
				'carrier'      => '',
				'error'        => '',
			),
			true
		);
		if ( '' === $data['tracking'] || '' === $data['label_url'] ) {
			return array(
				'ok'     => true,
				'tool'   => Skydropx_Tool::TOOL,
				'action' => 'create_label',
				'data'   => self::label_result( $order, $existing, true ),
				'notice' => 'La guía del pedido ' . self::number_of( $order ) . ' ya está pagada y Skydropx todavía la está generando. No se cobró otra. Revisa en unos minutos.',
			);
		}
		$record = self::complete( $order, $existing, $data );
		$result = self::label_result( $order, $record, true );
		return array(
			'ok'     => true,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'create_label',
			'data'   => $result,
			'notice' => 'La guía del pedido ' . self::number_of( $order ) . ' ya estaba pagada; ahora ya está lista (número de guía ' . $record['tracking'] . '). No se cobró otra.',
		);
	}

	/** Una guía pagada que ya está lista: se guarda su número, etiqueta y rastreo, con una nota. */
	private static function complete( $order, array $existing, array $data ): array {
		$record = array_merge( $existing, array_filter( array( 'tracking' => $data['tracking'], 'label_url' => $data['label_url'], 'tracking_url' => $data['tracking_url'], 'carrier' => $data['carrier'] ) ), array( 'status' => 'active' ) );
		self::store( $order, $record );
		self::set_tracking_meta( $order, $record );
		$order->add_order_note( 'La guía de Skydropx ya está lista: número de guía ' . $record['tracking'] . ( '' !== $record['label_url'] ? '. Etiqueta: ' . $record['label_url'] : '' ) . '.' );
		$order->save();
		return $record;
	}

	/** Lo que se responde de una guía (sin claves ni datos internos). */
	private static function label_result( $order, array $record, bool $already ): array {
		$number = self::number_of( $order );
		$ready  = 'active' === $record['status'];
		$text   = $ready
			? 'Listo: hice la guía del pedido ' . $number . ' con ' . $record['carrier'] . '. Número de guía: ' . $record['tracking'] . '. Costó ' . self::money( (float) $record['total'], (string) $record['currency'] ) . ' (IVA incluido) de tu saldo de Skydropx. La etiqueta para imprimir y el rastreo quedaron guardados en el pedido.'
			: 'Pagué la guía del pedido ' . $number . ' con ' . $record['carrier'] . ' (' . self::money( (float) $record['total'], (string) $record['currency'] ) . ', IVA incluido) y Skydropx todavía la está generando. En unos minutos pide otra vez la guía de ese pedido para traer el número y la etiqueta (no se cobra otra).';
		return array(
			'order_id'     => (int) $order->get_id(),
			'order_number' => $number,
			'label_number' => (string) $record['tracking'],
			'carrier'      => (string) $record['carrier'],
			'service'      => (string) ( $record['service'] ?? '' ),
			'cost'         => (float) $record['total'],
			'cost_text'    => self::money( (float) $record['total'], (string) $record['currency'] ) . ' (IVA incluido)',
			'label_url'    => (string) $record['label_url'],
			'tracking_url' => (string) $record['tracking_url'],
			'ready'        => $ready,
			'already_paid' => $already,
			'edit_url'     => method_exists( $order, 'get_edit_order_url' ) ? (string) $order->get_edit_order_url() : '',
			'text'         => $text,
		);
	}

	// =================================================================================================================
	// cancel_label.

	private static function do_cancel_label( array $plan ) {
		$order = Skydropx::order_access( $plan['id'], 'edit' );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$number   = self::number_of( $order );
		$existing = self::existing( $order );
		if ( $existing && 'unknown' === $existing['status'] ) {
			return self::fail( 'unknown_label', self::has_label_text( $number, $existing ) . ' Primero vuelve a pedirla (create_label): si ya existía, Skydropx devuelve la misma sin cobrar otra y entonces se puede cancelar. No se cambió nada.', 422 );
		}
		if ( ! $existing ) {
			return self::fail( 'no_label', 'El pedido ' . $number . ' no tiene una guía de Skydropx que cancelar. No se cambió nada.', 404 );
		}
		if ( 'cancel_requested' === $existing['status'] ) {
			return self::fail( 'cancel_requested', 'Ya pediste cancelar la guía ' . $existing['tracking'] . ' del pedido ' . $number . ' y Skydropx la está revisando. No se pidió otra vez.', 422 );
		}
		if ( 'manual' === $existing['status'] ) {
			return self::fail( 'manual', 'El envío del pedido ' . $number . ' se anotó a mano (número ' . $existing['tracking'] . '), no es una guía de Skydropx: no hay nada que cancelar en Skydropx. No se cambió nada.', 422 );
		}
		if ( ! $plan['confirm'] ) {
			return self::needs_confirmation( 'cancel_label', $plan, self::card( null, Skydropx_Tool::ABILITY, array( 'action' => 'cancel_label', 'order_id' => $plan['id'] ) ) );
		}
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		// Skydropx acepta el ID del envío o su número de rastreo (una guía hecha en su panel sólo trae el número).
		$id     = '' !== $existing['shipment_id'] ? $existing['shipment_id'] : $existing['tracking'];
		$answer = self::api( 'POST', '/api/v1/shipments/' . rawurlencode( $id ) . '/cancellations', array( 'reason' => $plan['reason'], 'shipment_id' => $id ) );
		$code   = (int) $answer['code'];
		if ( 0 === $code || $code >= 500 ) {
			return new \WP_Error( self::UNKNOWN, 'No sé si Skydropx recibió la cancelación de la guía ' . $existing['tracking'] . ' del pedido ' . $number . ': no respondió bien. Revisa en tu cuenta de Skydropx antes de repetir.', array( 'status' => 0 === $code ? 504 : $code ) );
		}
		if ( $code >= 400 ) {
			$why = self::error_text( $answer['json'] );
			return self::fail( 'cancel_rejected', 'Skydropx no deja cancelar la guía ' . $existing['tracking'] . ' del pedido ' . $number . ( '' !== $why ? ': ' . $why : ' (pasa cuando el paquete ya se recogió o ya pasó el plazo)' ) . '. No se cambió nada.', 422 );
		}
		$json     = is_array( $answer['json'] ) ? $answer['json'] : array();
		$json     = isset( $json['data'] ) && is_array( $json['data'] ) ? array_merge( $json['data'], isset( $json['data']['attributes'] ) && is_array( $json['data']['attributes'] ) ? $json['data']['attributes'] : array() ) : $json;
		$status   = strtolower( (string) ( $json['status'] ?? '' ) );
		$approved = in_array( $status, array( 'approved', 'cancelled', 'canceled', 'refunded', 'success' ), true ) || ( '' === $status && ! empty( $json['success'] ) );
		$record   = array_merge(
			$existing,
			array(
				'status'           => $approved ? 'cancelled' : 'cancel_requested',
				'cancel_status'    => $status,
				'cancel_requested' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			)
		);
		self::store( $order, $record );
		if ( $approved ) {
			self::clear_tracking_meta( $order, (string) $existing['tracking'] );
		}
		$money = 'Si procede, el dinero vuelve a tu saldo de Skydropx; la API de Skydropx no dice en cuántos días.';
		$text  = $approved
			? 'Skydropx aprobó la cancelación de la guía ' . $existing['tracking'] . ' del pedido ' . $number . '. ' . $money . ' Ya puedes hacer otra guía para ese pedido si la necesitas.'
			: 'Le pedí a Skydropx que cancele la guía ' . $existing['tracking'] . ' del pedido ' . $number . '. Skydropx revisa la cancelación. ' . $money;
		$order->add_order_note( $text );
		$order->save();
		return array(
			'ok'     => true,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'cancel_label',
			'data'   => array(
				'order_id'     => $plan['id'],
				'order_number' => $number,
				'label_number' => (string) $existing['tracking'],
				'approved'     => $approved,
				'status'       => $approved ? 'aprobada' : 'en revisión',
				'text'         => $text,
			),
			'notice' => $text,
		);
	}

	// =================================================================================================================
	// batch_options y create_labels: los pedidos pagados de un día.

	private static function do_batch_options( array $plan ) {
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		self::long_request();
		$ids = function_exists( 'wc_get_orders' ) ? (array) wc_get_orders(
			array(
				'type'      => 'shop_order',
				'status'    => $plan['statuses'],
				'date_paid' => $plan['date'],
				'limit'     => 200,
				'orderby'   => 'date',
				'order'     => 'ASC',
				'return'    => 'ids',
			)
		) : array();
		$items   = array();
		$skipped = array();
		$extra   = 0;
		foreach ( $ids as $id ) {
			$id    = is_object( $id ) && method_exists( $id, 'get_id' ) ? (int) $id->get_id() : (int) $id;
			$order = Skydropx::order_access( $id, 'edit' );
			if ( is_wp_error( $order ) ) {
				continue; // Sin permiso sobre ese pedido: ni se menciona.
			}
			$number = self::number_of( $order );
			if ( self::existing( $order ) ) {
				$skipped[] = array( 'order_number' => $number, 'reason' => 'ya tiene guía' );
				continue;
			}
			if ( count( $items ) >= self::BATCH_MAX ) {
				++$extra;
				continue;
			}
			$shipment = self::shipment_data( $order, true );
			if ( is_wp_error( $shipment ) ) {
				$skipped[] = array( 'order_number' => $number, 'reason' => $shipment->get_error_message() );
				continue;
			}
			$started = self::quote_start( $shipment );
			if ( is_wp_error( $started ) ) {
				$skipped[] = array( 'order_number' => $number, 'reason' => $started->get_error_message() );
				continue;
			}
			$items[] = array(
				'order_id'     => $id,
				'order_number' => $number,
				'started'      => $started,
			);
		}
		// Todas las cotizaciones se esperan juntas.
		$done  = self::quote_finish( array_column( $items, 'started' ) );
		$ready = array();
		foreach ( $items as $item ) {
			$rates = $done[ $item['started']['id'] ] ?? null;
			if ( ! is_array( $rates ) ) {
				$skipped[] = array( 'order_number' => $item['order_number'], 'reason' => is_wp_error( $rates ) ? $rates->get_error_message() : 'Skydropx no dio precio' );
				continue;
			}
			$ready[] = array(
				'order_id'     => $item['order_id'],
				'order_number' => $item['order_number'],
				'quotation_id' => $rates['quotation_id'],
				'rate'         => self::pick( $rates['rates'], $plan['prefer'] ),
			);
		}
		$items = $ready;
		$total    = 0.0;
		$currency = 'MXN';
		foreach ( $items as $item ) {
			$total   += $item['rate']['total'];
			$currency = $item['rate']['currency'];
		}
		$total = round( $total, 2 );
		$batch = '';
		if ( $items ) {
			$batch = bin2hex( random_bytes( 6 ) );
			set_transient(
				self::batch_key( $batch ),
				array(
					'items'    => $items,
					'total'    => $total,
					'currency' => $currency,
					'date'     => $plan['date'],
					'created'  => time(),
				),
				self::QUOTE_TTL
			);
		}
		$balance = self::balance();
		$rows    = array();
		foreach ( $items as $item ) {
			$rows[] = array(
				'order_number' => $item['order_number'],
				'text'         => 'Pedido ' . $item['order_number'] . ': ' . self::rate_text( $item['rate'] ),
			);
		}
		$notice = $items
			? 'Hay ' . self::count_words( count( $items ), 'guía', 'guías' ) . ' por hacer de los pedidos pagados del ' . self::day( $plan['date'] ) . ', por ' . self::money( $total, $currency ) . ' en total (IVA incluido). Enséñale a la persona cuántas guías son y el total, y pregúntale si las hago. Si dice que sí, llama create_labels con batch y confirm:true: la tarjeta le muestra el total y confirma antes de que se cobre.'
			: 'No hay guías por hacer de los pedidos pagados del ' . self::day( $plan['date'] ) . '.';
		if ( $extra ) {
			$notice .= ' Hay ' . self::count_words( $extra, 'pedido más', 'pedidos más' ) . ' sin guía: se hacen ' . self::BATCH_MAX . ' como mucho por vez para que siempre veas el total antes de pagar; después pide el siguiente lote.';
		}
		if ( null !== $balance && $balance + 0.005 < $total ) {
			$notice .= ' Ojo: tu saldo de Skydropx (' . self::money( $balance, $currency ) . ') no alcanza para el total; recarga antes de hacerlas.';
		}
		$setup = self::setup_missing( true );
		if ( $setup && $items ) {
			$notice .= ' Antes de poder pagar falta: ' . implode( '; ', $setup ) . '.';
		}
		return array(
			'ok'     => true,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'batch_options',
			'data'   => array(
				'batch'        => $batch,
				'date'         => $plan['date'],
				'count'        => count( $items ),
				'total'        => $total,
				'total_text'   => self::money( $total, $currency ) . ' (IVA incluido)',
				'items'        => $rows,
				'skipped'      => $skipped,
				'remaining'    => $extra,
				'limit'        => self::BATCH_MAX,
				'balance'      => $balance,
				'missing_setup' => $setup,
			),
			'notice' => $notice,
		);
	}

	private static function do_create_labels( array $plan ) {
		$stored = get_transient( self::batch_key( $plan['batch'] ) );
		if ( ! is_array( $stored ) || empty( $stored['items'] ) ) {
			return self::fail( 'expired', 'Ya no tengo ese lote de guías (dura ' . (int) ( self::QUOTE_TTL / 60 ) . ' minutos). No se cobró nada: pide de nuevo las guías de los pedidos pagados (batch_options).', 422 );
		}
		if ( ! empty( $stored['used'] ) ) {
			return self::fail( 'batch_used', 'Ese lote de guías ya se usó: sus guías se hicieron o se están haciendo. Esta vez no hice nada ni se cobró nada. Revisa esos pedidos antes de pedir otro lote.', 422 );
		}
		if ( ! $plan['confirm'] ) {
			return self::needs_confirmation( 'create_labels', $plan, self::card( null, Skydropx_Tool::ABILITY, array( 'action' => 'create_labels', 'batch' => $plan['batch'] ) ) );
		}
		$ready = self::ready( true );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$balance = self::balance();
		if ( null !== $balance && $balance + 0.005 < (float) $stored['total'] ) {
			return self::fail( 'balance', 'Tu saldo de Skydropx es de ' . self::money( $balance, $stored['currency'] ) . ' y las ' . count( $stored['items'] ) . ' guías cuestan ' . self::money( (float) $stored['total'], $stored['currency'] ) . '. No alcanza, así que no hice ninguna ni se cobró nada. Recarga saldo en Skydropx y vuelve a intentarlo.', 402 );
		}
		// Se usa una sola vez: repetirlo (un reintento del cliente) no hace nada y lo dice; cada pedido, además, tiene su candado.
		$stored['used'] = time();
		set_transient( self::batch_key( $plan['batch'] ), $stored, self::QUOTE_TTL );
		self::long_request();
		$waiting = array();
		$made    = array();
		$failed  = array();
		$charged = 0.0;
		$stop    = '';
		foreach ( $stored['items'] as $item ) {
			$number = (string) $item['order_number'];
			if ( '' !== $stop ) {
				$failed[] = array( 'order_number' => $number, 'reason' => $stop );
				continue;
			}
			$order = Skydropx::order_access( (int) $item['order_id'], 'edit' );
			if ( is_wp_error( $order ) ) {
				$failed[] = array( 'order_number' => $number, 'reason' => 'no tienes permiso sobre ese pedido' );
				continue;
			}
			if ( self::existing( $order ) ) {
				$failed[] = array( 'order_number' => $number, 'reason' => 'ya tenía guía; no se cobró otra' );
				continue;
			}
			$result = self::make( $order, (string) $item['quotation_id'], $item['rate'], false );
			if ( is_wp_error( $result ) ) {
				$failed[] = array( 'order_number' => $number, 'reason' => $result->get_error_message() );
				if ( self::NOTHING . 'rejected' === $result->get_error_code() && false !== stripos( $result->get_error_message(), 'saldo' ) ) {
					$stop = 'no se intentó: el saldo se acabó';
				}
				continue;
			}
			$charged += (float) $result['cost'];
			$made[]   = array(
				'order_number' => $number,
				'label_number' => $result['label_number'],
				'carrier'      => $result['carrier'],
				'label_url'    => $result['label_url'],
				'ready'        => $result['ready'],
			);
			if ( ! $result['ready'] ) {
				$waiting[ count( $made ) - 1 ] = $order;
			}
		}
		// Las guías pagadas que Skydropx sigue generando se esperan juntas (una pausa por ronda, no por pedido).
		for ( $i = 0; $waiting && $i < self::POLLS; $i++ ) {
			self::pause();
			foreach ( $waiting as $k => $order ) {
				$existing = self::existing( $order );
				$next     = $existing ? self::api( 'GET', '/api/v1/shipments/' . rawurlencode( (string) $existing['shipment_id'] ) ) : array( 'code' => 0 );
				if ( 200 !== (int) $next['code'] ) {
					unset( $waiting[ $k ] );
					continue;
				}
				$data = self::shipment_of( $next['json'] );
				if ( 'active' === $data['status'] ) {
					$record                   = self::complete( $order, $existing, $data );
					$made[ $k ]['label_number'] = (string) $record['tracking'];
					$made[ $k ]['carrier']      = (string) $record['carrier'];
					$made[ $k ]['label_url']    = (string) $record['label_url'];
					$made[ $k ]['ready']        = true;
					unset( $waiting[ $k ] );
				} elseif ( 'failed' === $data['status'] ) {
					unset( $waiting[ $k ] );
				}
			}
		}
		$charged = round( $charged, 2 );
		$text    = 'Hice ' . self::count_words( count( $made ), 'guía', 'guías' ) . ' por ' . self::money( $charged, $stored['currency'] ) . ' (IVA incluido) de tu saldo de Skydropx.';
		$late    = count( array_filter( array_column( $made, 'ready' ), static function ( $ready ) {
			return ! $ready;
		} ) );
		if ( $late ) {
			$text .= ' ' . ( 1 === $late ? 'Una ya está pagada y Skydropx la sigue generando' : $late . ' ya están pagadas y Skydropx las sigue generando' ) . ': pide la guía de esos pedidos en unos minutos (no se cobra otra).';
		}
		if ( $failed ) {
			$text .= ' No se hicieron ' . count( $failed ) . ': ' . implode( '; ', array_map( static function ( $row ) {
				return 'pedido ' . $row['order_number'] . ' (' . $row['reason'] . ')';
			}, $failed ) ) . '.';
		}
		$result = array(
			'ok'     => ! $failed,
			'tool'   => Skydropx_Tool::TOOL,
			'action' => 'create_labels',
			'data'   => array(
				'created'      => $made,
				'failed'       => $failed,
				'charged'      => $charged,
				'charged_text' => self::money( $charged, $stored['currency'] ) . ' (IVA incluido)',
				'text'         => $text,
			),
			'notice' => $text,
		);
		if ( $failed ) {
			$result['partial'] = true;
			$result['code']    = $made ? 'partial' : 'none_created';
		}
		return $result;
	}

	// =================================================================================================================
	// La tarjeta (Asistente y MCP).

	/**
	 * Filtro `digitalisimo_ai_assistant_card` de IA Tools (y la respuesta sin `confirm` del MCP): lo sensible en llano,
	 * con el costo leído de la cotización GUARDADA en el servidor, nunca de lo que mande el modelo.
	 *
	 * @param array|null $card  Tarjeta de otro filtro.
	 * @param string     $name  Herramienta.
	 * @param mixed      $input Entrada que se ejecutará.
	 */
	public static function card( $card, $name, $input ) {
		if ( Skydropx_Tool::ABILITY !== $name || ! is_array( $input ) ) {
			return $card;
		}
		$action = isset( $input['action'] ) ? (string) $input['action'] : '';
		$raw    = $input['order_id'] ?? 0;
		$id     = is_int( $raw ) ? $raw : ( is_string( $raw ) && ctype_digit( $raw ) ? (int) $raw : 0 );
		if ( 'create_label' === $action ) {
			$order    = $id ? Skydropx::order_access( $id, 'edit' ) : null;
			$number   = $order && ! is_wp_error( $order ) ? self::number_of( $order ) : (string) $id;
			$existing = $order && ! is_wp_error( $order ) ? self::existing( $order ) : null;
			if ( $existing && 'unknown' !== $existing['status'] ) {
				return array(
					'text'  => self::has_label_text( $number, $existing ),
					'final' => 'pending' === $existing['status'] ? 'Sólo voy a revisar si ya está lista. No se cobra otra.' : 'No se hace otra guía ni se cobra nada.',
					'ack'   => false,
				);
			}
			$choice = isset( $input['choice'] ) && is_string( $input['choice'] ) ? $input['choice'] : '';
			$picked = $order && ! is_wp_error( $order ) ? self::picked( $order, $choice, $existing ) : null;
			$rate   = is_array( $picked ) ? $picked['rate'] : null;
			if ( ! is_array( $rate ) ) {
				return array(
					'text'  => 'Voy a hacer la guía de envío del pedido ' . $number,
					'final' => 'Ya no tengo las opciones de envío de este pedido (vencieron o esa opción no existe), así que no se cobrará nada: primero hay que volver a ver las opciones.',
					'ack'   => false,
				);
			}
			$price = self::money( $rate['total'], $rate['currency'] );
			return array(
				'text'      => 'Voy a hacer la guía de envío del pedido ' . $number . ' con ' . $rate['carrier'] . ( '' !== $rate['service'] ? ' (' . $rate['service'] . ')' : '' ) . self::days_text( $rate['days'], ', que llega ' ),
				'final'     => 'Esta guía cuesta ' . $price . ' (IVA incluido) y se cobra de tu cuenta de Skydropx. No se puede deshacer; si la cancelas después, Skydropx decide si te regresa el dinero.',
				'ack'       => true,
				'ack_label' => 'Sí, quiero pagar ' . $price . ' por esta guía.',
			);
		}
		if ( 'cancel_label' === $action ) {
			$order    = $id ? Skydropx::order_access( $id, 'edit' ) : null;
			$number   = $order && ! is_wp_error( $order ) ? self::number_of( $order ) : (string) $id;
			$existing = $order && ! is_wp_error( $order ) ? self::existing( $order ) : null;
			$label    = $existing && '' !== $existing['tracking'] ? ' ' . $existing['tracking'] : '';
			return array(
				'text'      => 'Voy a pedirle a Skydropx que cancele la guía' . $label . ' del pedido ' . $number,
				'final'     => 'La guía ya no servirá para mandar el paquete. Skydropx revisa la cancelación; si procede, el dinero vuelve a tu saldo de Skydropx. Skydropx no dice en cuántos días.',
				'ack'       => true,
				'ack_label' => 'Sí, quiero cancelar esta guía.',
			);
		}
		if ( 'create_labels' === $action ) {
			$stored = isset( $input['batch'] ) && is_string( $input['batch'] ) && 1 === preg_match( '/^[a-f0-9]{12}$/', $input['batch'] ) ? get_transient( self::batch_key( $input['batch'] ) ) : null;
			if ( ! is_array( $stored ) || empty( $stored['items'] ) ) {
				return array(
					'text'  => 'Voy a hacer las guías de envío de tus pedidos pagados',
					'final' => 'Ya no tengo ese lote (venció), así que no se cobrará nada: primero hay que volver a ver los pedidos y el total.',
					'ack'   => false,
				);
			}
			$count   = count( $stored['items'] );
			$numbers = array_map(
				static function ( $item ) {
					return (string) $item['order_number'];
				},
				$stored['items']
			);
			$list    = 1 === $count ? 'del pedido ' . $numbers[0] : 'de los pedidos ' . self::join( array_slice( $numbers, 0, 8 ) ) . ( $count > 8 ? ' y ' . ( $count - 8 ) . ' más' : '' );
			$price   = self::money( (float) $stored['total'], (string) $stored['currency'] );
			return array(
				'text'      => 'Voy a hacer ' . self::count_words( $count, 'guía', 'guías' ) . ' de envío ' . $list . ', pagados el ' . self::day( (string) $stored['date'] ),
				'final'     => 'En total cuestan ' . $price . ' (IVA incluido) y se cobran de tu cuenta de Skydropx. No se puede deshacer; si cancelas alguna después, Skydropx decide si te regresa el dinero. Hago ' . self::BATCH_MAX . ' guías como mucho por vez, para que siempre veas el total antes de pagar.',
				'ack'       => true,
				'ack_label' => 'Sí, quiero pagar ' . $price . ' por ' . self::count_words( $count, 'guía', 'guías' ) . '.',
			);
		}
		return $card;
	}

	/** Respuesta sin `confirm`: nada se hizo; la tarjeta, para que el cliente la muestre. */
	private static function needs_confirmation( string $action, array $plan, $card ): array {
		$card = is_array( $card ) ? $card : array();
		return array(
			'ok'                 => true,
			'tool'               => Skydropx_Tool::TOOL,
			'action'             => $action,
			'needs_confirmation' => true,
			'data'               => array(
				'done'  => false,
				'text'  => (string) ( $card['text'] ?? '' ),
				'final' => (string) ( $card['final'] ?? '' ),
			),
			'notice'             => 'No hice nada ni se cobró nada todavía. Enséñale a la persona este texto tal cual y, sólo si dice que sí, repite la llamada con confirm:true.',
		);
	}

	// =================================================================================================================
	// Lo que ya tiene un pedido.

	/**
	 * La guía del pedido, o null. Cuenta la hecha desde aquí (salvo cancelada o fallida) y la que el plugin ya muestra
	 * (número de rastreo en la línea de envío: hecha en el panel de Skydropx, o anotada a mano).
	 */
	public static function existing( $order ) {
		$record = method_exists( $order, 'get_meta' ) ? $order->get_meta( self::META, true ) : null;
		if ( is_array( $record ) && isset( $record['status'] ) && ! in_array( $record['status'], self::GONE, true ) ) {
			return array_merge(
				array(
					'shipment_id'  => '',
					'tracking'     => '',
					'label_url'    => '',
					'tracking_url' => '',
					'carrier'      => '',
					'service'      => '',
					'total'        => 0,
					'currency'     => 'MXN',
					'quotation_id' => '',
					'rate'         => null,
				),
				$record
			);
		}
		$keys = Skydropx::meta_keys();
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			$number = trim( (string) $line->get_meta( $keys['number'], true ) );
			if ( '' === $number ) {
				continue;
			}
			$manual = $number === trim( (string) $line->get_meta( Skydropx_Tool::MANUAL_META, true ) );
			return array(
				'status'       => $manual ? 'manual' : 'panel',
				'shipment_id'  => '',
				'tracking'     => $number,
				'label_url'    => '',
				'tracking_url' => trim( (string) $line->get_meta( $keys['url'], true ) ),
				'carrier'      => trim( (string) $line->get_meta( $keys['company'], true ) ),
				'service'      => '',
				'total'        => 0,
				'currency'     => 'MXN',
				'quotation_id' => '',
				'rate'         => null,
			);
		}
		return null;
	}

	/** La guía hecha desde aquí con su etiqueta, para `label` (o null). */
	public static function stored_label( $order ) {
		$record = method_exists( $order, 'get_meta' ) ? $order->get_meta( self::META, true ) : null;
		return is_array( $record ) && 'active' === ( $record['status'] ?? '' ) && ! empty( $record['label_url'] ) ? $record : null;
	}

	private static function has_label_text( string $number, array $existing ): string {
		if ( 'unknown' === $existing['status'] ) {
			return 'No sé si se hizo la guía que se pidió para el pedido ' . $number . ' (Skydropx no respondió bien).';
		}
		if ( 'pending' === $existing['status'] ) {
			return 'La guía del pedido ' . $number . ' ya está pagada y Skydropx la está generando.';
		}
		if ( 'cancel_requested' === $existing['status'] ) {
			return 'El pedido ' . $number . ' tiene una guía (número ' . $existing['tracking'] . ') con la cancelación en revisión en Skydropx.';
		}
		return 'El pedido ' . $number . ' ya tiene guía' . ( '' !== $existing['tracking'] ? ' (número ' . $existing['tracking'] . ( '' !== $existing['carrier'] ? ' de ' . $existing['carrier'] : '' ) . ')' : '' ) . '.';
	}

	private static function public_label( array $existing ): array {
		return array(
			'label_number' => (string) $existing['tracking'],
			'carrier'      => (string) $existing['carrier'],
			'label_url'    => (string) $existing['label_url'],
			'tracking_url' => (string) $existing['tracking_url'],
			'made_here'    => '' !== $existing['shipment_id'],
		);
	}

	private static function store( $order, array $record ): void {
		$order->update_meta_data( self::META, $record );
	}

	/** El rastreo en las tres metas de la línea de envío que lee el plugin (su caja muestra «Guía generada»). */
	private static function set_tracking_meta( $order, array $record ): void {
		if ( '' === (string) $record['tracking'] ) {
			return;
		}
		$lines = $order->get_items( 'shipping' );
		$line  = $lines ? reset( $lines ) : null;
		if ( ! $line ) {
			return; // Sin línea de envío no se crea una: el cliente la vería en su pedido.
		}
		$keys = Skydropx::meta_keys();
		$line->update_meta_data( $keys['number'], (string) $record['tracking'] );
		$line->update_meta_data( $keys['company'], sanitize_text_field( (string) $record['carrier'] ) );
		if ( '' !== (string) $record['tracking_url'] ) {
			$line->update_meta_data( $keys['url'], esc_url_raw( (string) $record['tracking_url'] ) );
		}
	}

	private static function clear_tracking_meta( $order, string $tracking ): void {
		$keys = Skydropx::meta_keys();
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			if ( '' !== $tracking && trim( (string) $line->get_meta( $keys['number'], true ) ) === $tracking ) {
				foreach ( $keys as $meta ) {
					$line->update_meta_data( $meta, '' );
				}
			}
		}
	}

	private static function note_created( array $record ): string {
		$cost = self::money( (float) $record['total'], (string) $record['currency'] ) . ' (IVA incluido)';
		if ( 'active' !== $record['status'] ) {
			return 'Guía de Skydropx pagada desde el Asistente con ' . $record['carrier'] . ' por ' . $cost . '. Skydropx todavía la está generando.';
		}
		return 'Guía de Skydropx hecha desde el Asistente: ' . $record['carrier'] . ( '' !== (string) $record['service'] ? ' (' . $record['service'] . ')' : '' ) . ', número de guía ' . $record['tracking'] . '. Costo: ' . $cost . '. Etiqueta: ' . $record['label_url'] . ( '' !== (string) $record['tracking_url'] ? '. Rastreo: ' . $record['tracking_url'] : '' ) . '.';
	}

	// =================================================================================================================
	// Datos del envío.

	/**
	 * Direcciones y paquete de un pedido en la forma de Skydropx. `$full`: también lo que pide la guía (calle, nombre,
	 * teléfono y correo); para cotizar basta el código postal, el estado, la ciudad y la colonia.
	 *
	 * @return array|\WP_Error
	 */
	private static function shipment_data( $order, bool $full ) {
		$number  = self::number_of( $order );
		$missing = array();
		$store   = explode( ':', (string) get_option( 'woocommerce_default_country', '' ) );
		$country = strtoupper( (string) ( $store[0] ?? '' ) );
		$state   = (string) ( $store[1] ?? '' );
		$city    = trim( (string) get_option( 'woocommerce_store_city', '' ) );
		$address = trim( (string) get_option( 'woocommerce_store_address', '' ) );
		$extra   = trim( (string) get_option( 'woocommerce_store_address_2', '' ) );
		$cp      = trim( (string) get_option( 'woocommerce_store_postcode', '' ) );
		$name    = trim( wp_strip_all_tags( (string) get_option( 'blogname', '' ) ) );
		$email   = trim( (string) get_option( 'woocommerce_email_from_address', '' ) );
		$email   = '' !== $email ? $email : trim( (string) get_option( 'admin_email', '' ) );
		$phone   = self::settings()['sender_phone'];
		foreach ( array( 'el código postal' => $cp, 'el estado' => $state, 'la ciudad' => $city ) as $label => $value ) {
			if ( '' === $value ) {
				$missing[] = $label . ' de tu tienda';
			}
		}
		if ( $full ) {
			if ( '' === $address ) {
				$missing[] = 'la calle de tu tienda';
			}
			if ( '' === $phone ) {
				$missing[] = 'el teléfono del remitente (WooCommerce → Ajustes → Envío → Guías de Skydropx)';
			}
		}
		$from = array(
			'country_code' => '' !== $country ? $country : 'MX',
			'postal_code'  => $cp,
			'area_level1'  => self::state_name( $country, $state ),
			'area_level2'  => $city,
			'area_level3'  => '' !== $extra ? $extra : $city,
		);
		if ( $full ) {
			$from += array(
				'street1'   => self::clip( $address, 45 ),
				'name'      => self::clip( '' !== $name ? $name : 'Tienda', 30 ),
				'company'   => self::clip( '' !== $name ? $name : 'Tienda', 60 ),
				'phone'     => $phone,
				'email'     => $email,
				'reference' => self::clip( '' !== $extra ? $extra : 'Sin referencia', 30 ),
			);
		}
		$use      = '' !== trim( (string) $order->get_shipping_postcode() ) ? 'shipping' : 'billing';
		$get      = static function ( string $field ) use ( $order, $use ) {
			$method = 'get_' . $use . '_' . $field;
			return method_exists( $order, $method ) ? trim( (string) $order->$method() ) : '';
		};
		$to_cc    = strtoupper( $get( 'country' ) );
		$to_state = $get( 'state' );
		$to_city  = $get( 'city' );
		$to_cp    = $get( 'postcode' );
		$to_extra = $get( 'address_2' );
		foreach ( array( 'el código postal' => $to_cp, 'el estado' => $to_state, 'la ciudad' => $to_city ) as $label => $value ) {
			if ( '' === $value ) {
				$missing[] = $label . ' del cliente';
			}
		}
		$to = array(
			'country_code' => '' !== $to_cc ? $to_cc : 'MX',
			'postal_code'  => $to_cp,
			'area_level1'  => self::state_name( '' !== $to_cc ? $to_cc : 'MX', $to_state ),
			'area_level2'  => $to_city,
			'area_level3'  => '' !== $to_extra ? $to_extra : $to_city,
		);
		if ( $full ) {
			$person = trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) );
			$phone  = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';
			$phone  = '' !== $phone ? $phone : trim( (string) $order->get_billing_phone() );
			$mail   = trim( (string) $order->get_billing_email() );
			$street = $get( 'address_1' );
			foreach ( array( 'la calle' => $street, 'el nombre' => $person, 'el teléfono' => $phone, 'el correo' => $mail ) as $label => $value ) {
				if ( '' === $value ) {
					$missing[] = $label . ' del cliente';
				}
			}
			$company = $get( 'company' );
			$to     += array(
				'street1'   => self::clip( $street, 45 ),
				'name'      => self::clip( $person, 30 ),
				'company'   => self::clip( '' !== $company ? $company : $person, 60 ),
				'phone'     => $phone,
				'email'     => $mail,
				'reference' => self::clip( '' !== $to_extra ? $to_extra : 'Sin referencia', 40 ),
			);
		}
		$parcel = self::parcel( $order );
		if ( is_wp_error( $parcel ) ) {
			$missing[] = $parcel->get_error_message();
		}
		if ( $missing ) {
			return self::fail( 'data', 'No puedo hacer la guía del pedido ' . $number . ' porque falta ' . self::join( $missing ) . '. No se cobró nada.', 422 );
		}
		return array(
			'from'   => $from,
			'to'     => $to,
			'parcel' => $parcel,
		);
	}

	/** Un paquete con todo el pedido: el peso de todo (kg) y las medidas (cm) de la caja más grande, apiladas en alto. */
	private static function parcel( $order ) {
		$weight  = 0.0;
		$length  = 0.0;
		$width   = 0.0;
		$height  = 0.0;
		$lacking = array();
		$any     = false;
		foreach ( $order->get_items() as $item ) {
			$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
			if ( ! $product || ( method_exists( $product, 'is_virtual' ) && $product->is_virtual() ) ) {
				continue;
			}
			$any  = true;
			$qty  = max( 1, (int) $item->get_quantity() );
			$w    = Skydropx::measure( (string) $product->get_weight() );
			$dims = array( Skydropx::measure( (string) $product->get_length() ), Skydropx::measure( (string) $product->get_width() ), Skydropx::measure( (string) $product->get_height() ) );
			if ( null === $w || in_array( null, $dims, true ) ) {
				$lacking[] = '«' . self::clip( (string) $product->get_name(), 60 ) . '»';
				continue;
			}
			$weight += (float) wc_get_weight( $w, 'kg' ) * $qty;
			$length  = max( $length, (float) wc_get_dimension( $dims[0], 'cm' ) );
			$width   = max( $width, (float) wc_get_dimension( $dims[1], 'cm' ) );
			$height += (float) wc_get_dimension( $dims[2], 'cm' ) * $qty;
		}
		if ( $lacking ) {
			return self::fail( 'parcel', 'el peso o las medidas de ' . self::join( array_slice( array_unique( $lacking ), 0, 5 ) ), 422 );
		}
		if ( ! $any ) {
			return self::fail( 'parcel', 'algún producto que se envíe (todo el pedido es virtual)', 422 );
		}
		return array(
			'length' => max( 1, (int) ceil( $length ) ),
			'width'  => max( 1, (int) ceil( $width ) ),
			'height' => max( 1, (int) ceil( $height ) ),
			'weight' => max( 1.0, round( $weight, 2 ) ),
		);
	}

	// =================================================================================================================
	// Cotizar.

	/** Cotiza un envío: el ID de la cotización y las tarifas con precio, de la más barata a la más cara. */
	private static function quote( array $shipment ) {
		$started = self::quote_start( $shipment );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		return self::quote_finish( array( $started ) )[ $started['id'] ];
	}

	/** Pide la cotización (Skydropx la calcula aparte): su ID y lo que ya trajo. */
	private static function quote_start( array $shipment ) {
		$answer = self::api(
			'POST',
			'/api/v1/quotations',
			array(
				'quotation' => array(
					'address_from' => array_intersect_key( $shipment['from'], array_flip( array( 'country_code', 'postal_code', 'area_level1', 'area_level2', 'area_level3' ) ) ),
					'address_to'   => array_intersect_key( $shipment['to'], array_flip( array( 'country_code', 'postal_code', 'area_level1', 'area_level2', 'area_level3' ) ) ),
					'parcels'      => array( $shipment['parcel'] ),
				),
			)
		);
		if ( $answer['code'] < 200 || $answer['code'] >= 300 || ! is_array( $answer['json'] ) || empty( $answer['json']['id'] ) ) {
			return self::fail( 'quote', 'Skydropx no pudo cotizar el envío' . self::reason( $answer ) . '. No se cobró nada.', 502 );
		}
		return array(
			'id'   => (string) $answer['json']['id'],
			'json' => $answer['json'],
		);
	}

	/**
	 * Espera varias cotizaciones a la vez (una pausa por ronda para todas, no por pedido: el lote no se alarga 20 veces)
	 * y devuelve, por ID, las tarifas o el error.
	 *
	 * @param array[] $started Resultados de `quote_start()`.
	 * @return array<string, array|\WP_Error>
	 */
	private static function quote_finish( array $started ): array {
		$jsons   = array();
		$pending = array();
		foreach ( $started as $one ) {
			$jsons[ $one['id'] ] = $one['json'];
			if ( empty( $one['json']['is_completed'] ) ) {
				$pending[ $one['id'] ] = true;
			}
		}
		for ( $i = 0; $pending && $i < self::POLLS; $i++ ) {
			self::pause();
			foreach ( array_keys( $pending ) as $id ) {
				$next = self::api( 'GET', '/api/v1/quotations/' . rawurlencode( (string) $id ) );
				if ( 200 !== (int) $next['code'] || ! is_array( $next['json'] ) ) {
					unset( $pending[ $id ] );
					continue;
				}
				$jsons[ $id ] = $next['json'];
				if ( ! empty( $next['json']['is_completed'] ) ) {
					unset( $pending[ $id ] );
				}
			}
		}
		$out = array();
		foreach ( $jsons as $id => $json ) {
			$out[ $id ] = self::rates_of( (string) $id, $json );
		}
		return $out;
	}

	/** Las tarifas con precio de una cotización, de la más barata a la más cara (o el error). */
	private static function rates_of( string $id, array $json ) {
		$rates = array();
		foreach ( isset( $json['rates'] ) && is_array( $json['rates'] ) ? $json['rates'] : array() as $rate ) {
			if ( ! is_array( $rate ) || empty( $rate['success'] ) || empty( $rate['id'] ) || ! is_numeric( $rate['total'] ?? null ) || (float) $rate['total'] <= 0 ) {
				continue;
			}
			$rates[] = array(
				'rate_id'  => (string) $rate['id'],
				'carrier'  => self::clip( (string) ( $rate['provider_display_name'] ?? $rate['provider_name'] ?? 'Paquetería' ), 40 ),
				'service'  => self::clip( (string) ( $rate['provider_service_name'] ?? '' ), 60 ),
				'days'     => isset( $rate['days'] ) && is_numeric( $rate['days'] ) ? (int) $rate['days'] : null,
				'total'    => round( (float) $rate['total'], 2 ),
				'currency' => strtoupper( self::clip( (string) ( $rate['currency_code'] ?? 'MXN' ), 3 ) ),
			);
		}
		if ( ! $rates ) {
			return self::fail( 'no_rates', 'Skydropx no dio ningún precio para este envío (revisa el código postal y el peso). No se cobró nada.', 422 );
		}
		usort(
			$rates,
			static function ( $a, $b ) {
				return $a['total'] <=> $b['total'];
			}
		);
		return array(
			'quotation_id' => $id,
			'rates'        => $rates,
		);
	}

	private static function pick( array $rates, string $prefer ): array {
		if ( 'fastest' === $prefer ) {
			usort(
				$rates,
				static function ( $a, $b ) {
					$da = null === $a['days'] ? 99 : $a['days'];
					$db = null === $b['days'] ? 99 : $b['days'];
					return $da === $db ? $a['total'] <=> $b['total'] : $da <=> $db;
				}
			);
		}
		return $rates[0];
	}

	/** El saldo de la cuenta de Skydropx, o null si no se pudo leer. */
	private static function balance() {
		$answer = self::api( 'GET', '/api/v1/finance/credits' );
		$data   = is_array( $answer['json'] ) && isset( $answer['json']['data'] ) && is_array( $answer['json']['data'] ) ? $answer['json']['data'] : null;
		return 200 === (int) $answer['code'] && $data && isset( $data['balance'] ) && is_numeric( $data['balance'] ) ? round( (float) $data['balance'], 2 ) : null;
	}

	// =================================================================================================================
	// El envío creado.

	/** Lo que importa de un envío de Skydropx (respuesta de crear o de consultar). */
	private static function shipment_of( $json ): array {
		$out  = array(
			'id'           => '',
			'status'       => 'pending',
			'tracking'     => '',
			'label_url'    => '',
			'tracking_url' => '',
			'carrier'      => '',
			'error'        => '',
		);
		$json = is_array( $json ) ? $json : array();
		$data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
		$attr = isset( $data['attributes'] ) && is_array( $data['attributes'] ) ? $data['attributes'] : array();
		$out['id']       = (string) ( $data['id'] ?? $attr['id'] ?? '' );
		$out['carrier']  = self::clip( (string) ( $attr['carrier_name'] ?? '' ), 40 );
		$out['tracking'] = trim( (string) ( $attr['master_tracking_number'] ?? '' ) );
		$workflow        = strtolower( (string) ( $attr['workflow_status'] ?? '' ) );
		$problem         = is_array( $attr['error_detail'] ?? null ) ? array_filter( $attr['error_detail'] ) : ( ! empty( $attr['error_detail'] ) ? array( $attr['error_detail'] ) : array() );
		if ( in_array( $workflow, array( 'failed', 'error', 'cancelled', 'canceled' ), true ) || ( $problem && 'success' !== $workflow ) ) {
			$out['status'] = 'failed';
			$detail        = is_array( $attr['error_detail'] ?? null ) ? $attr['error_detail'] : array();
			$out['error']  = self::clip( (string) ( $detail['error_message'] ?? $detail['error_message_detail'] ?? '' ), 200 );
		}
		foreach ( isset( $json['included'] ) && is_array( $json['included'] ) ? $json['included'] : array() as $part ) {
			$a = is_array( $part ) && isset( $part['attributes'] ) && is_array( $part['attributes'] ) ? $part['attributes'] : array();
			if ( ! isset( $a['label_url'] ) && ! isset( $a['tracking_number'] ) ) {
				continue;
			}
			if ( '' === $out['tracking'] && ! empty( $a['tracking_number'] ) ) {
				$out['tracking'] = trim( (string) $a['tracking_number'] );
			}
			if ( '' === $out['label_url'] && ! empty( $a['label_url'] ) && self::https( (string) $a['label_url'] ) ) {
				$out['label_url'] = (string) $a['label_url'];
			}
			if ( '' === $out['tracking_url'] && ! empty( $a['tracking_url_provider'] ) && self::https( (string) $a['tracking_url_provider'] ) ) {
				$out['tracking_url'] = (string) $a['tracking_url_provider'];
			}
		}
		if ( 'failed' !== $out['status'] && '' !== $out['tracking'] && '' !== $out['label_url'] ) {
			$out['status'] = 'active';
		}
		return $out;
	}

	/** Mientras Skydropx genera la guía (respuesta 202), se consulta unas veces. */
	private static function wait_shipment( array $data, bool $now = false ): array {
		for ( $i = 0; 'pending' === $data['status'] && $i < self::POLLS; $i++ ) {
			if ( ! $now || $i > 0 ) {
				self::pause();
			}
			$next = self::api( 'GET', '/api/v1/shipments/' . rawurlencode( $data['id'] ) );
			if ( 200 !== (int) $next['code'] ) {
				break;
			}
			$fresh = self::shipment_of( $next['json'] );
			$fresh['id'] = '' !== $fresh['id'] ? $fresh['id'] : $data['id'];
			$fresh['carrier'] = '' !== $fresh['carrier'] ? $fresh['carrier'] : $data['carrier'];
			$data  = $fresh;
		}
		return $data;
	}

	/** Por qué Skydropx no hizo la guía, en llano (nada se cobró: respondió que no). */
	private static function rejection( array $answer, array $rate ): string {
		$json = is_array( $answer['json'] ) ? $answer['json'] : array();
		$text = self::error_text( $json );
		if ( 'DEBT_LIMIT_REACHED' === ( $json['error_code'] ?? '' ) ) {
			return 'Skydropx no dejó hacer la guía: tu cuenta de Skydropx está detenida por cargos extra pendientes de pago. Págalos en Skydropx y vuelve a intentarlo. No se cobró nada.';
		}
		if ( 402 === (int) $answer['code'] || preg_match( '/cr[eé]dito|saldo|fondos|insufficient|funds|balance/iu', $text ) ) {
			return 'Tu saldo de Skydropx no alcanza para esta guía (' . self::money( $rate['total'], $rate['currency'] ) . '). Recarga saldo en Skydropx y vuelve a intentarlo. No se cobró nada.';
		}
		if ( preg_match( '/rate|tarifa/iu', $text ) ) {
			return 'Ese precio de envío ya no es válido en Skydropx. Pide de nuevo las opciones. No se cobró nada.';
		}
		return 'Skydropx no hizo la guía' . ( '' !== $text ? ': ' . $text : '' ) . '. No se cobró nada.';
	}

	/** El texto de error de Skydropx (cadena o mapa de campo → mensajes), sin claves, recortado. */
	private static function error_text( $json ): string {
		$json  = is_array( $json ) ? $json : array();
		$parts = array();
		foreach ( array( 'errors', 'error', 'message', 'error_description' ) as $key ) {
			if ( ! isset( $json[ $key ] ) ) {
				continue;
			}
			$value = $json[ $key ];
			if ( is_string( $value ) ) {
				$parts[] = $value;
			} elseif ( is_array( $value ) ) {
				array_walk_recursive(
					$value,
					static function ( $item ) use ( &$parts ) {
						if ( is_scalar( $item ) ) {
							$parts[] = (string) $item;
						}
					}
				);
			}
		}
		return self::clip( self::plain( implode( '; ', array_unique( $parts ) ) ), 240 );
	}

	private static function reason( array $answer ): string {
		if ( 0 === (int) $answer['code'] ) {
			return ' (no respondió)';
		}
		$text = self::error_text( $answer['json'] );
		return '' !== $text ? ': ' . $text : '';
	}

	// =================================================================================================================
	// La conexión con Skydropx.

	/** Ajustes guardados, con las constantes de wp-config por encima. */
	public static function settings(): array {
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array(
			'client_id'        => isset( $saved['client_id'] ) ? trim( (string) $saved['client_id'] ) : '',
			'client_secret'    => isset( $saved['client_secret'] ) ? trim( (string) $saved['client_secret'] ) : '',
			'sender_phone'     => isset( $saved['sender_phone'] ) ? trim( (string) $saved['sender_phone'] ) : '',
			'consignment_note' => isset( $saved['consignment_note'] ) ? trim( (string) $saved['consignment_note'] ) : '',
			'package_type'     => isset( $saved['package_type'] ) && '' !== trim( (string) $saved['package_type'] ) ? trim( (string) $saved['package_type'] ) : self::DEFAULT_PACKAGE,
		);
		if ( defined( self::CLIENT_ID_CONSTANT ) && is_string( constant( self::CLIENT_ID_CONSTANT ) ) && '' !== constant( self::CLIENT_ID_CONSTANT ) ) {
			$out['client_id'] = (string) constant( self::CLIENT_ID_CONSTANT );
		}
		if ( defined( self::SECRET_CONSTANT ) && is_string( constant( self::SECRET_CONSTANT ) ) && '' !== constant( self::SECRET_CONSTANT ) ) {
			$out['client_secret'] = (string) constant( self::SECRET_CONSTANT );
		}
		return $out;
	}

	/** ¿Está conectada la cuenta? (sin decir nada de la clave). `$pay`: también lo que pide pagar una guía. */
	private static function ready( bool $pay = false ) {
		$settings = self::settings();
		if ( '' === $settings['client_id'] || '' === $settings['client_secret'] ) {
			return self::fail( 'connect', 'Para hacer guías desde aquí falta conectar tu cuenta de Skydropx: en WooCommerce → Ajustes → Envío → «Guías de Skydropx» pon tu Client ID y tu Client Secret (en Skydropx están en Configuración → Conexiones → API). No se cobró nada.', 422 );
		}
		if ( $pay ) {
			$missing = self::setup_missing( false );
			if ( $missing ) {
				return self::fail( 'setup', 'Antes de pagar una guía falta ' . self::join( $missing ) . '. No se cobró nada.', 422 );
			}
		}
		return true;
	}

	/** Lo que falta en «Guías de Skydropx» para pagar una guía (sin la conexión). */
	private static function setup_missing( bool $sentence ): array {
		$settings = self::settings();
		$missing  = array();
		if ( '' === $settings['sender_phone'] ) {
			$missing[] = 'el teléfono del remitente';
		}
		if ( '' === $settings['consignment_note'] ) {
			$missing[] = 'la clave de tus productos para la carta porte (la de tu giro en el catálogo de Skydropx)';
		}
		if ( $missing && $sentence ) {
			$missing[ count( $missing ) - 1 ] .= ' (en WooCommerce → Ajustes → Envío → Guías de Skydropx)';
		}
		return $missing;
	}

	private static function base(): string {
		$base = defined( self::BASE_CONSTANT ) && is_string( constant( self::BASE_CONSTANT ) ) ? (string) constant( self::BASE_CONSTANT ) : self::API_BASE;
		$base = function_exists( 'apply_filters' ) ? (string) apply_filters( 'digitalisimo_woo_skydropx_api_base', $base ) : $base;
		return self::https( $base ) ? rtrim( $base, '/' ) : self::API_BASE;
	}

	/** El token de la cuenta (transitorio hasta poco antes de vencer). '' si Skydropx no lo dio. */
	private static function token( bool $fresh = false ): string {
		$settings = self::settings();
		$cache    = self::TOKEN_CACHE . substr( hash( 'sha256', $settings['client_id'] . '|' . self::base() ), 0, 20 );
		if ( ! $fresh ) {
			if ( '' !== self::$token ) {
				return self::$token;
			}
			$saved = get_transient( $cache );
			if ( is_string( $saved ) && '' !== $saved ) {
				self::$token = $saved;
				return $saved;
			}
		}
		$answer = self::request(
			'POST',
			'/api/v1/oauth/token',
			array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $settings['client_id'],
				'client_secret' => $settings['client_secret'],
			),
			''
		);
		$token  = is_array( $answer['json'] ) && isset( $answer['json']['access_token'] ) && is_string( $answer['json']['access_token'] ) ? $answer['json']['access_token'] : '';
		if ( 200 !== (int) $answer['code'] || '' === $token ) {
			self::$token = '';
			delete_transient( $cache );
			return '';
		}
		$ttl         = isset( $answer['json']['expires_in'] ) && is_numeric( $answer['json']['expires_in'] ) ? (int) $answer['json']['expires_in'] : 7200;
		self::$token = $token;
		set_transient( $cache, $token, max( 60, $ttl - 300 ) );
		return $token;
	}

	/**
	 * Una petición a la API con el token (y un reintento con token nuevo si Skydropx lo rechaza). Sin conexión o sin
	 * token devuelve el código 0 o 401 sin llamar. `json`: la respuesta decodificada (nunca lleva la clave).
	 */
	private static function api( string $method, string $path, array $body = array() ): array {
		$token = self::token();
		if ( '' === $token ) {
			return array( 'code' => 401, 'json' => array( 'error' => 'Skydropx no aceptó tu Client ID y tu Client Secret: revísalos en WooCommerce → Ajustes → Envío → Guías de Skydropx.' ) );
		}
		$answer = self::request( $method, $path, $body, $token );
		if ( 401 === (int) $answer['code'] ) {
			$token = self::token( true );
			if ( '' !== $token ) {
				$answer = self::request( $method, $path, $body, $token );
			}
		}
		return $answer;
	}

	private static function request( string $method, string $path, array $body, string $token ): array {
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'User-Agent'   => 'DIGITALISIMO-Elements',
			),
		);
		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		if ( 'GET' !== $method ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array( 'code' => 0, 'json' => null );
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'json' => is_array( $json ) ? $json : null,
		);
	}

	/** Un lote habla muchas veces con Skydropx: más tiempo para la petición (como las tareas largas de WooCommerce). */
	private static function long_request(): void {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
	}

	/** Espera entre consultas (filtro para las pruebas). */
	private static function pause(): void {
		$seconds = function_exists( 'apply_filters' ) ? (int) apply_filters( 'digitalisimo_woo_skydropx_poll_wait', 2 ) : 2;
		if ( $seconds > 0 ) {
			sleep( min( 5, $seconds ) );
		}
	}

	/** Un texto de Skydropx sin el Client ID, el Client Secret ni el token (por si los repitiera), y sin etiquetas. */
	private static function plain( string $text ): string {
		$settings = self::settings();
		foreach ( array( $settings['client_secret'], $settings['client_id'], self::$token ) as $secret ) {
			if ( strlen( $secret ) >= 6 ) {
				$text = str_replace( $secret, '••••', $text );
			}
		}
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	}

	// =================================================================================================================
	// Ajustes en WooCommerce → Ajustes → Envío → «Guías de Skydropx».

	const SECTION = 'digitalisimo_skydropx';

	public static function settings_section( $sections ) {
		$sections                  = is_array( $sections ) ? $sections : array();
		$sections[ self::SECTION ] = 'Guías de Skydropx';
		return $sections;
	}

	public static function settings_fields( $settings, $section = '' ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		$saved = self::settings();
		return array(
			array(
				'title' => 'Guías de Skydropx',
				'type'  => 'title',
				'desc'  => 'Con esto el Asistente puede hacer, pagar y cancelar guías de tus pedidos con tu cuenta de Skydropx, siempre preguntándote antes con el costo. El Client ID y el Client Secret están en Skydropx: Configuración → Conexiones → API.',
				'id'    => self::OPTION . '_title',
			),
			array(
				'title'    => 'Client ID',
				'id'       => self::OPTION . '[client_id]',
				'type'     => 'text',
				'autoload' => false,
			),
			array(
				'title'    => 'Client Secret',
				'id'       => self::OPTION . '[client_secret]',
				'type'     => 'digitalisimo_secret',
				'desc'     => '' !== $saved['client_secret'] ? 'Ya está guardado y no se muestra. Escribe uno nuevo sólo para cambiarlo.' : 'No se muestra después de guardarlo.',
				'autoload' => false,
			),
			array(
				'title'    => 'Teléfono del remitente',
				'id'       => self::OPTION . '[sender_phone]',
				'type'     => 'text',
				'autoload' => false,
			),
			array(
				'title'    => 'Clave de tus productos para la carta porte',
				'id'       => self::OPTION . '[consignment_note]',
				'type'     => 'text',
				'desc'     => 'La clave de tu tipo de producto en el catálogo de carta porte de Skydropx.',
				'autoload' => false,
			),
			array(
				'title'    => 'Tipo de empaque',
				'id'       => self::OPTION . '[package_type]',
				'type'     => 'text',
				'default'  => self::DEFAULT_PACKAGE,
				'desc'     => '4G es caja de cartón.',
				'autoload' => false,
			),
			array(
				'type' => 'sectionend',
				'id'   => self::OPTION . '_end',
			),
		);
	}

	/** El campo del secreto: nunca imprime el valor guardado. */
	public static function secret_field( $field ): void {
		$field = is_array( $field ) ? $field : array();
		$id    = isset( $field['id'] ) ? (string) $field['id'] : '';
		$saved = '' !== self::settings()['client_secret'];
		echo '<tr valign="top"><th scope="row" class="titledesc"><label for="' . esc_attr( $id ) . '">' . esc_html( (string) ( $field['title'] ?? '' ) ) . '</label></th><td class="forminp">';
		echo '<input type="password" autocomplete="new-password" name="' . esc_attr( $id ) . '" id="' . esc_attr( $id ) . '" value="" placeholder="' . esc_attr( $saved ? '••••••••' : '' ) . '" />';
		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( (string) $field['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/** Al guardar: el secreto vacío conserva el guardado. */
	public static function sanitize_option( $value, $option = array(), $raw = null ) {
		$id = is_array( $option ) && isset( $option['id'] ) ? (string) $option['id'] : '';
		if ( self::OPTION . '[client_secret]' === $id ) {
			$value = is_string( $raw ) ? trim( $raw ) : ''; // WooCommerce ya le quitó las barras.
			if ( '' === $value ) {
				$saved = get_option( self::OPTION, array() );
				return is_array( $saved ) && isset( $saved['client_secret'] ) ? (string) $saved['client_secret'] : '';
			}
		}
		return $value;
	}

	// =================================================================================================================
	// Utilidades.

	private static function quote_key( int $order_id ): string {
		return self::QUOTE_CACHE . (int) get_current_user_id() . '_' . (int) get_current_blog_id() . '_' . $order_id;
	}

	private static function batch_key( string $batch ): string {
		return self::BATCH_CACHE . (int) get_current_user_id() . '_' . $batch;
	}

	/** Clave de idempotencia por sitio, pedido y cotización (sin datos personales). */
	public static function idempotency_key( int $order_id, string $quotation_id, string $rate_id ): string {
		return substr( hash( 'sha256', get_current_blog_id() . '|' . $order_id . '|' . $quotation_id . '|' . $rate_id ), 0, 32 );
	}

	private static function number_of( $order ): string {
		return method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id();
	}

	private static function rate_text( array $rate ): string {
		return $rate['carrier'] . ( '' !== $rate['service'] ? ' (' . $rate['service'] . ')' : '' ) . self::days_text( $rate['days'], ', llega ' ) . ', ' . self::money( $rate['total'], $rate['currency'] ) . ' con IVA';
	}

	private static function days_text( $days, string $lead ): string {
		if ( null === $days ) {
			return '';
		}
		return $lead . ( 0 === $days ? 'el mismo día' : ( 1 === $days ? 'en 1 día' : 'en ' . $days . ' días' ) );
	}

	/** $187.50 MXN */
	public static function money( float $amount, string $currency ): string {
		return '$' . number_format( $amount, 2, '.', ',' ) . ' ' . ( '' !== $currency ? $currency : 'MXN' );
	}

	private static function day( string $date ): string {
		$months = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return $date;
		}
		return (int) $m[3] . ' de ' . $months[ (int) $m[2] ];
	}

	private static function count_words( int $count, string $one, string $many ): string {
		return $count . ' ' . ( 1 === $count ? $one : $many );
	}

	private static function join( array $items ): string {
		$items = array_values( $items );
		if ( count( $items ) < 2 ) {
			return implode( '', $items );
		}
		$last = array_pop( $items );
		return implode( ', ', $items ) . ' y ' . $last;
	}

	private static function state_name( string $country, string $state ): string {
		if ( '' === $state || ! function_exists( 'WC' ) ) {
			return $state;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! isset( $wc->countries ) || ! is_object( $wc->countries ) || ! method_exists( $wc->countries, 'get_states' ) ) {
			return $state;
		}
		$states = $wc->countries->get_states( $country );
		return is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( (string) $states[ $state ], ENT_QUOTES, 'UTF-8' ) : $state;
	}

	private static function https( string $url ): bool {
		return 0 === strpos( $url, 'https://' ) && false !== filter_var( $url, FILTER_VALIDATE_URL );
	}

	private static function clip( string $text, int $max ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
	}

	private static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	private static function fail( string $what, string $message, int $status ): \WP_Error {
		return new \WP_Error( self::NOTHING . $what, $message, array( 'status' => $status ) );
	}

	private static function input_error( string $message ): \WP_Error {
		return new \WP_Error( 'digitalisimo_woo_mcp_input', $message, array( 'status' => 400 ) );
	}
}
