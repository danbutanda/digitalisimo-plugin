<?php
/**
 * «Registrar pago manual (efectivo, transferencia, depósito)» (docs/SUSCRIPCIONES.md, 3.4), genérico para cualquier
 * suscripción, en su pantalla y desde la lista.
 *
 * Pide monto, fecha, referencia, método y cuántos periodos cubre; muestra antes las fechas nuevas («Ver fechas»). Cada
 * periodo usa el pedido de renovación de su ciclo si ya existe y está sin pagar (el anticipado) o crea uno, lo pone con
 * el método «Pago manual» y lo marca pagado: la renovación manual adelanta las fechas desde el vencimiento, una vez por
 * ciclo. La clave contra duplicados es «suscripción | fecha | monto | referencia»: dos clics no registran dos pagos.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Manual_Payment {
	const ACTION       = 'digitalisimo_subscriptions_manual_payment';
	const METHOD       = 'digitalisimo_manual';
	const META_KEYS    = '_digitalisimo_manual_payment_keys';
	const MAX_PERIODS  = 12;
	const CAPABILITY   = 'edit_shop_orders';

	/** @var array|null El último registro con un monto que no cuadra con los pedidos (para el aviso). */
	public static $mismatch = null;

	/**
	 * Claves de los pagos registrados: clave → estado («done», periodos, pedidos pagados).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return array
	 */
	private static function keys( $subscription ) {
		$keys = $subscription->get_meta( self::META_KEYS, true );
		$out  = array();
		foreach ( is_array( $keys ) ? $keys : array() as $k => $v ) {
			if ( is_int( $k ) && is_string( $v ) ) {
				$out[ $v ] = array( 'done' => true, 'periods' => 0, 'paid' => array() ); // Formato de una sola lista.
			} elseif ( is_array( $v ) ) {
				$out[ (string) $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Guarda las claves (las 200 más recientes).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param array            $keys         Claves.
	 */
	private static function save_keys( $subscription, array $keys ) {
		$subscription->update_meta_data( self::META_KEYS, array_slice( $keys, -200, null, true ) );
		$subscription->save();
	}

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 30, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'woocommerce_subscription_list_table_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/** Métodos de pago que se pueden registrar a mano. */
	public static function methods() {
		return array(
			'cash'     => __( 'Cash', 'digitalisimo-subscriptions' ),
			'transfer' => __( 'Bank transfer', 'digitalisimo-subscriptions' ),
			'deposit'  => __( 'Bank deposit', 'digitalisimo-subscriptions' ),
		);
	}

	/**
	 * Clave contra duplicados del pago.
	 *
	 * @param int    $subscription_id Suscripción.
	 * @param string $date            Fecha (AAAA-MM-DD).
	 * @param string $amount          Monto normalizado.
	 * @param string $reference       Referencia.
	 * @return string
	 */
	public static function key( $subscription_id, $date, $amount, $reference ) {
		return md5( (int) $subscription_id . '|' . $date . '|' . $amount . '|' . strtolower( trim( $reference ) ) );
	}

	/**
	 * Fechas que quedarían tras registrar N periodos: los vencimientos que se pagan y el próximo pago nuevo.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $periods      Periodos.
	 * @return array{covers: int[], next: int}
	 */
	public static function preview( $subscription, $periods ) {
		$due    = (int) $subscription->get_time( 'next_payment' );
		$covers = array();
		if ( $due <= 0 ) {
			return array( 'covers' => array(), 'next' => 0 );
		}
		for ( $i = 0; $i < max( 1, min( self::MAX_PERIODS, (int) $periods ) ); $i++ ) {
			$covers[] = $due;
			$due      = Manual_Renewal::next_due( $subscription, $due );
			// Vencida más de un periodo: al reactivarla, el próximo pago salta al primero que no haya pasado (como el original).
			for ( $guard = 0; $due < time() + 2 * HOUR_IN_SECONDS && $guard < 500; $guard++ ) {
				$due = Manual_Renewal::next_due( $subscription, $due );
			}
		}
		$end = (int) $subscription->get_time( 'end' );
		return array( 'covers' => $covers, 'next' => ( $end > 0 && $due + 23 * HOUR_IN_SECONDS > $end ) ? 0 : $due );
	}

	/* ---------------------------------------------------------------- Pantalla */

	/**
	 * Caja «Registrar pago manual» en la pantalla de la suscripción (con o sin HPOS).
	 *
	 * @param string $post_type Tipo.
	 * @param mixed  $object    Entrada o pedido.
	 */
	public static function add_meta_box( $post_type = '', $object = null ) {
		if ( ! function_exists( 'wcs_get_page_screen_id' ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		add_meta_box( 'digitalisimo-manual-payment', __( 'Record manual payment', 'digitalisimo-subscriptions' ), array( __CLASS__, 'output' ), wcs_get_page_screen_id( 'shop_subscription' ), 'side', 'default' );
	}

	/**
	 * Contenido de la caja. Va dentro del formulario de la suscripción: los botones lo envían a admin-post.php con su
	 * propia acción (formaction), así que no hay formularios anidados y nada de la suscripción se guarda con ellos.
	 *
	 * @param mixed $object Entrada o suscripción.
	 */
	public static function output( $object ) {
		$subscription = wcs_get_subscription( is_object( $object ) && method_exists( $object, 'get_id' ) ? $object->get_id() : ( $object->ID ?? 0 ) );
		if ( ! $subscription instanceof \WC_Subscription ) {
			return;
		}
		$id = (int) $subscription->get_id();
		if ( ! $subscription->has_status( array( 'active', 'on-hold' ) ) || $subscription->get_time( 'next_payment' ) <= 0 ) {
			echo '<p>' . esc_html__( 'Only active or on-hold subscriptions with a next payment date can record a manual payment.', 'digitalisimo-subscriptions' ) . '</p>';
			return;
		}
		$draft   = get_transient( self::draft_key( $id ) );
		$draft   = is_array( $draft ) ? $draft : array();
		$amount  = isset( $draft['amount'] ) ? $draft['amount'] : wc_format_decimal( $subscription->get_total(), wc_get_price_decimals() );
		$date    = isset( $draft['date'] ) ? $draft['date'] : current_time( 'Y-m-d' );
		$periods = isset( $draft['periods'] ) ? (int) $draft['periods'] : 1;
		$method  = isset( $draft['method'] ) ? $draft['method'] : 'transfer';
		$action  = add_query_arg( 'action', self::ACTION, admin_url( 'admin-post.php' ) );
		wp_nonce_field( self::ACTION . '_' . $id, 'digitalisimo_manual_payment_nonce', false );
		echo '<input type="hidden" name="digitalisimo_manual_payment[subscription]" value="' . esc_attr( $id ) . '">';
		echo '<p><label>' . esc_html__( 'Amount received', 'digitalisimo-subscriptions' ) . '<br><input type="text" inputmode="decimal" name="digitalisimo_manual_payment[amount]" value="' . esc_attr( $amount ) . '" style="width:100%"></label></p>';
		echo '<p><label>' . esc_html__( 'Payment date', 'digitalisimo-subscriptions' ) . '<br><input type="date" name="digitalisimo_manual_payment[date]" value="' . esc_attr( $date ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" style="width:100%"></label></p>';
		echo '<p><label>' . esc_html__( 'Method', 'digitalisimo-subscriptions' ) . '<br><select name="digitalisimo_manual_payment[method]" style="width:100%">';
		foreach ( self::methods() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $method, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Reference (receipt, transfer or deposit number)', 'digitalisimo-subscriptions' ) . '<br><input type="text" name="digitalisimo_manual_payment[reference]" value="' . esc_attr( $draft['reference'] ?? '' ) . '" maxlength="120" style="width:100%"></label></p>';
		echo '<p><label>' . esc_html__( 'Periods covered', 'digitalisimo-subscriptions' ) . '<br><select name="digitalisimo_manual_payment[periods]" style="width:100%">';
		for ( $i = 1; $i <= self::MAX_PERIODS; $i++ ) {
			echo '<option value="' . esc_attr( $i ) . '"' . selected( $periods, $i, false ) . '>' . esc_html( $i ) . '</option>';
		}
		echo '</select></label></p>';
		if ( ! empty( $draft['previewed'] ) ) {
			$preview = self::preview( $subscription, $periods );
			echo '<div class="digitalisimo-manual-payment-preview"><p><strong>' . esc_html__( 'Periods paid with this payment:', 'digitalisimo-subscriptions' ) . '</strong></p><ul style="margin:0 0 8px 16px;list-style:disc">';
			foreach ( $preview['covers'] as $due ) {
				echo '<li>' . esc_html( self::date( $due ) ) . '</li>';
			}
			echo '</ul><p>' . esc_html__( 'New next payment:', 'digitalisimo-subscriptions' ) . ' <strong>' . esc_html( $preview['next'] ? self::date( $preview['next'] ) : __( 'none (the subscription ends)', 'digitalisimo-subscriptions' ) ) . '</strong></p></div>';
		}
		echo '<p><button type="submit" class="button" name="digitalisimo_manual_payment[step]" value="preview" formaction="' . esc_url( $action ) . '" formnovalidate>' . esc_html__( 'See the new dates', 'digitalisimo-subscriptions' ) . '</button> ';
		if ( ! empty( $draft['previewed'] ) ) {
			echo '<button type="submit" class="button button-primary" name="digitalisimo_manual_payment[step]" value="record" formaction="' . esc_url( $action ) . '" formnovalidate>' . esc_html__( 'Record payment', 'digitalisimo-subscriptions' ) . '</button>';
		}
		echo '</p>';
	}

	/**
	 * Fecha en la zona del sitio.
	 *
	 * @param int $time Marca de tiempo UTC.
	 * @return string
	 */
	private static function date( $time ) {
		return date_i18n( wc_date_format(), (int) $time + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
	}

	/** Borrador del formulario por usuario y suscripción (entre «Ver fechas» y «Registrar pago»). */
	private static function draft_key( $subscription_id ) {
		return 'digi_subs_mp_' . get_current_user_id() . '_' . (int) $subscription_id;
	}

	/**
	 * En la lista de suscripciones, el enlace a la caja.
	 *
	 * @param array            $actions      Acciones.
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return array
	 */
	public static function row_action( $actions, $subscription ) {
		if ( $subscription instanceof \WC_Subscription && current_user_can( self::CAPABILITY ) && $subscription->has_status( array( 'active', 'on-hold' ) ) && $subscription->get_time( 'next_payment' ) > 0 ) {
			$actions['digitalisimo_manual_payment'] = '<a href="' . esc_url( $subscription->get_edit_order_url() . '#digitalisimo-manual-payment' ) . '">' . esc_html__( 'Record manual payment', 'digitalisimo-subscriptions' ) . '</a>';
		}
		return $actions;
	}

	/* ---------------------------------------------------------------- Envío */

	/**
	 * Lee y valida el envío.
	 *
	 * @return array|\WP_Error
	 */
	public static function read_request() {
		$raw = isset( $_POST['digitalisimo_manual_payment'] ) && is_array( $_POST['digitalisimo_manual_payment'] ) ? wp_unslash( $_POST['digitalisimo_manual_payment'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se comprueba y sanea en handle().
		$id  = absint( $raw['subscription'] ?? 0 );
		$amount = wc_format_decimal( sanitize_text_field( (string) ( $raw['amount'] ?? '' ) ), wc_get_price_decimals() );
		$date   = sanitize_text_field( (string) ( $raw['date'] ?? '' ) );
		$data   = array(
			'subscription' => $id,
			'amount'       => $amount,
			'date'         => $date,
			'reference'    => sanitize_text_field( (string) ( $raw['reference'] ?? '' ) ),
			'method'       => sanitize_key( (string) ( $raw['method'] ?? '' ) ),
			'periods'      => max( 1, min( self::MAX_PERIODS, absint( $raw['periods'] ?? 1 ) ) ),
			'step'         => 'record' === ( $raw['step'] ?? '' ) ? 'record' : 'preview',
		);
		if ( ! $id ) {
			return new \WP_Error( 'subscription', __( 'Subscription not found.', 'digitalisimo-subscriptions' ) );
		}
		if ( '' === $amount || (float) $amount <= 0 ) {
			return new \WP_Error( 'amount', __( 'Enter the amount received.', 'digitalisimo-subscriptions' ) );
		}
		$parsed = \DateTime::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date || $date > current_time( 'Y-m-d' ) ) {
			return new \WP_Error( 'date', __( 'Enter a valid payment date that is not in the future.', 'digitalisimo-subscriptions' ) );
		}
		if ( ! isset( self::methods()[ $data['method'] ] ) ) {
			return new \WP_Error( 'method', __( 'Choose how the payment was received.', 'digitalisimo-subscriptions' ) );
		}
		return $data;
	}

	/** Manejador de admin-post: «Ver fechas» o «Registrar pago». */
	public static function handle() {
		$id = isset( $_POST['digitalisimo_manual_payment']['subscription'] ) ? absint( $_POST['digitalisimo_manual_payment']['subscription'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- el nonce va atado a esta suscripción y se comprueba ahora.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to record payments.', 'digitalisimo-subscriptions' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $id, 'digitalisimo_manual_payment_nonce' );
		$subscription = wcs_get_subscription( $id );
		if ( ! $subscription instanceof \WC_Subscription ) {
			wp_die( esc_html__( 'Subscription not found.', 'digitalisimo-subscriptions' ), 404 );
		}
		$back = $subscription->get_edit_order_url();
		$data = self::read_request();
		if ( is_wp_error( $data ) ) {
			wp_safe_redirect( add_query_arg( 'digitalisimo_mp', $data->get_error_code(), $back ) . '#digitalisimo-manual-payment' );
			exit;
		}
		if ( 'preview' === $data['step'] ) {
			set_transient( self::draft_key( $id ), $data + array( 'previewed' => 1 ), 15 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'digitalisimo_mp', 'preview', $back ) . '#digitalisimo-manual-payment' );
			exit;
		}
		$result = self::record( $subscription, $data, get_current_user_id() );
		delete_transient( self::draft_key( $id ) );
		$state  = is_wp_error( $result ) ? $result->get_error_code() : ( self::$mismatch ? 'done-diff' : 'done' );
		wp_safe_redirect( add_query_arg( array( 'digitalisimo_mp' => $state, 'digitalisimo_mp_n' => is_wp_error( $result ) ? 0 : count( $result ) ), $back ) );
		exit;
	}

	/**
	 * Registra el pago: un pedido pagado por periodo, con el candado de la suscripción y la clave contra duplicados.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param array            $data         Datos ya validados (read_request()).
	 * @param int              $user_id      Quien lo registra.
	 * @return int[]|\WP_Error IDs de los pedidos pagados.
	 */
	public static function record( $subscription, array $data, $user_id = 0 ) {
		$id = (int) $subscription->get_id();
		if ( ! Manual_Renewal::take( $id ) ) {
			return new \WP_Error( 'busy', __( 'Another process is working on this subscription. Try again in a few minutes.', 'digitalisimo-subscriptions' ) );
		}
		try {
			$subscription = wcs_get_subscription( $id );
			if ( ! $subscription->has_status( array( 'active', 'on-hold' ) ) || $subscription->get_time( 'next_payment' ) <= 0 ) {
				return new \WP_Error( 'status', __( 'This subscription cannot record a manual payment.', 'digitalisimo-subscriptions' ) );
			}
			$key   = self::key( $id, $data['date'], $data['amount'], $data['reference'] );
			$keys  = self::keys( $subscription );
			$entry = $keys[ $key ] ?? null;
			if ( is_array( $entry ) && ! empty( $entry['done'] ) ) {
				return new \WP_Error( 'duplicate', __( 'This payment was already recorded (same date, amount and reference).', 'digitalisimo-subscriptions' ) );
			}
			// La clave se guarda antes de tocar pedidos (un segundo envío que llegue durante el registro ya la ve), como «a
			// medias» con los pedidos ya pagados: si la petición muere, el mismo pago reanuda los periodos que faltaban.
			$already = is_array( $entry ) ? array_map( 'intval', (array) ( $entry['paid'] ?? array() ) ) : array();
			$keys[ $key ] = array( 'done' => false, 'periods' => (int) $data['periods'], 'paid' => $already, 'time' => time() );
			self::save_keys( $subscription, $keys );

			$paid_at = \DateTime::createFromFormat( 'Y-m-d H:i:s', $data['date'] . ' 12:00:00', wp_timezone() );
			$label   = self::methods()[ $data['method'] ];
			$paid    = array();
			// Si el original reactiva la suscripción en medio (estaba vencida), su próximo pago sale del vencimiento.
			Manual_Renewal::settling( $id, true );
			$paid = $already;
			for ( $guard = 0; count( $paid ) < (int) $data['periods'] && $guard < 3 * self::MAX_PERIODS; $guard++ ) {
				$subscription = wcs_get_subscription( $id );
				$due          = (int) $subscription->get_time( 'next_payment' );
				if ( $due <= 0 ) {
					break;
				}
				$order = Manual_Renewal::cycle_order( $subscription, $due );
				if ( $order && Manual_Renewal::is_paid( $order ) ) {
					// Ya pagado por otro camino y aún sin adelantar: se asienta (no cuenta como periodo de este pago).
					Manual_Renewal::settle( $subscription, $order, $due );
					continue;
				}
				if ( $order && ! Manual_Renewal::is_unpaid( $order ) ) {
					$order = null; // Cancelado o reembolsado: no se reutiliza.
				}
				if ( $order && $order->has_status( 'on-hold' ) && '' !== (string) $order->get_payment_method() && self::METHOD !== $order->get_payment_method() ) {
					// Riesgo conocido: una ficha (OXXO) o una transferencia de este pedido podría pagarse después. Se cancela;
					// si aun así llega ese pago, Manual_Renewal avisa al dueño para reembolsar.
					$order->update_status( 'cancelled', __( 'Cancelled because a manual payment was recorded for this period. If the customer also pays this voucher or transfer, refund it.', 'digitalisimo-subscriptions' ) );
					$order = null;
				}
				if ( ! $order ) {
					$order = Manual_Renewal::create_cycle_order( $subscription, $due, false );
				}
				if ( ! $order ) {
					if ( ! $paid ) {
						// Nada quedó registrado: la misma clave debe poder intentarse otra vez.
						$keys = self::keys( wcs_get_subscription( $id ) );
						unset( $keys[ $key ] );
						self::save_keys( wcs_get_subscription( $id ), $keys );
						return new \WP_Error( 'order', __( 'The renewal order could not be created.', 'digitalisimo-subscriptions' ) );
					}
					break;
				}
				$order->set_payment_method( self::METHOD );
				/* translators: %s: method (cash, bank transfer, bank deposit). */
				$order->set_payment_method_title( sprintf( __( 'Manual payment (%s)', 'digitalisimo-subscriptions' ), $label ) );
				$order->update_meta_data( '_digitalisimo_manual_payment', array( 'key' => $key, 'amount' => $data['amount'], 'date' => $data['date'], 'reference' => $data['reference'], 'method' => $data['method'], 'user' => (int) $user_id, 'period' => count( $paid ) + 1, 'periods' => (int) $data['periods'] ) );
				$order->save();
				$order->add_order_note(
					sprintf(
						/* translators: 1: amount, 2: method, 3: date, 4: reference, 5: period number, 6: periods. */
						__( 'Manual payment recorded: %1$s by %2$s on %3$s, reference «%4$s» (period %5$d of %6$d).', 'digitalisimo-subscriptions' ),
						wc_price( (float) $data['amount'], array( 'currency' => $order->get_currency() ) ),
						$label,
						$data['date'],
						'' !== $data['reference'] ? $data['reference'] : '—',
						count( $paid ) + 1,
						(int) $data['periods']
					),
					0,
					true
				);
				$order->payment_complete( $data['reference'] );
				if ( $paid_at ) {
					$order = wc_get_order( $order->get_id() );
					$order->set_date_paid( $paid_at->getTimestamp() );
					$order->save();
				}
				$paid[] = (int) $order->get_id();
				// Avance guardado periodo a periodo: un corte reanuda desde aquí.
				$keys                    = self::keys( wcs_get_subscription( $id ) );
				$keys[ $key ]['paid']    = $paid;
				$keys[ $key ]['done']    = false;
				$keys[ $key ]['periods'] = (int) $data['periods'];
				self::save_keys( wcs_get_subscription( $id ), $keys );
			}
			$keys                 = self::keys( wcs_get_subscription( $id ) );
			$keys[ $key ]['paid'] = $paid;
			$keys[ $key ]['done'] = count( $paid ) >= (int) $data['periods'];
			self::save_keys( wcs_get_subscription( $id ), $keys );
			// El monto capturado contra el total de los pedidos pagados: si no cuadra, queda anotado para revisarlo.
			$total = 0.0;
			foreach ( $paid as $order_id ) {
				$paid_order = wc_get_order( $order_id );
				$total     += $paid_order ? (float) $paid_order->get_total() : 0.0;
			}
			if ( abs( $total - (float) $data['amount'] ) > 0.009 ) {
				wcs_get_subscription( $id )->add_order_note(
					sprintf(
						/* translators: 1: amount entered, 2: total of the orders. */
						__( 'Check this manual payment: the amount received (%1$s) does not match the total of the renewal orders it paid (%2$s).', 'digitalisimo-subscriptions' ),
						wc_price( (float) $data['amount'] ),
						wc_price( $total )
					),
					0,
					true
				);
				self::$mismatch = array( 'amount' => (float) $data['amount'], 'total' => $total );
			}
			$subscription = wcs_get_subscription( $id );
			$subscription->add_order_note(
				sprintf(
					/* translators: 1: number of periods, 2: amount, 3: reference. */
					_n( 'Manual payment recorded for %1$d period (%2$s, reference «%3$s»).', 'Manual payment recorded for %1$d periods (%2$s, reference «%3$s»).', count( $paid ), 'digitalisimo-subscriptions' ),
					count( $paid ),
					wc_price( (float) $data['amount'], array( 'currency' => $subscription->get_currency() ) ),
					'' !== $data['reference'] ? $data['reference'] : '—'
				),
				0,
				true
			);
			do_action( 'digitalisimo_subscriptions_manual_payment_recorded', $subscription, $paid, $data );
			return $paid;
		} finally {
			Manual_Renewal::settling( $id, false );
			Manual_Renewal::drop( $id );
		}
	}

	/** Resultado del registro en la pantalla de la suscripción (una vez, con la X). */
	public static function notice() {
		$state = isset( $_GET['digitalisimo_mp'] ) ? sanitize_key( wp_unslash( $_GET['digitalisimo_mp'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige el mensaje.
		if ( '' === $state || 'preview' === $state || ! class_exists( 'Digitalisimo_Notices' ) ) {
			return;
		}
		$messages = array(
			'amount'    => __( 'Enter the amount received.', 'digitalisimo-subscriptions' ),
			'date'      => __( 'Enter a valid payment date that is not in the future.', 'digitalisimo-subscriptions' ),
			'method'    => __( 'Choose how the payment was received.', 'digitalisimo-subscriptions' ),
			'duplicate' => __( 'This payment was already recorded (same date, amount and reference).', 'digitalisimo-subscriptions' ),
			'busy'      => __( 'Another process is working on this subscription. Try again in a few minutes.', 'digitalisimo-subscriptions' ),
			'status'    => __( 'This subscription cannot record a manual payment.', 'digitalisimo-subscriptions' ),
			'order'     => __( 'The renewal order could not be created.', 'digitalisimo-subscriptions' ),
		);
		if ( 'done-diff' === $state ) {
			\Digitalisimo_Notices::show( 'subscriptions-manual-payment', 'warning', '<p>' . esc_html__( 'Manual payment recorded, but the amount received does not match the total of the renewal orders: see the note on the subscription.', 'digitalisimo-subscriptions' ) . '</p>', array( 'persist' => false ) );
			return;
		}
		if ( 'done' === $state ) {
			$count = isset( $_GET['digitalisimo_mp_n'] ) ? absint( $_GET['digitalisimo_mp_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %d: periods. */
			\Digitalisimo_Notices::show( 'subscriptions-manual-payment', 'success', '<p>' . esc_html( sprintf( _n( 'Manual payment recorded for %d period.', 'Manual payment recorded for %d periods.', $count, 'digitalisimo-subscriptions' ), $count ) ) . '</p>', array( 'persist' => false ) );
			return;
		}
		if ( isset( $messages[ $state ] ) ) {
			\Digitalisimo_Notices::show( 'subscriptions-manual-payment', 'error', '<p>' . esc_html( $messages[ $state ] ) . '</p>', array( 'persist' => false ) );
		}
	}
}
