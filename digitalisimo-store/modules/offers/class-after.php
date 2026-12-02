<?php
/**
 * Oferta tras la compra: en la página de gracias (sola, con el shortcode `[digitalisimo_oferta_tras_compra]` o con el
 * widget de Elements) el cliente ve una oferta con dos botones, «Agregar con su propio pago» y «No, gracias».
 *
 * Reglas de dinero (docs/TIENDA.md §4.2, reglas del dueño):
 * - aceptar crea un PEDIDO HIJO (sin `parent`: la relación vive en sus metas `_digitalisimo_offer_parent` y
 *   `_wpfunnels_offer_*` del original) con su propio botón de pago;
 *   el pedido padre NUNCA cambia de monto ni de renglones (una ficha OXXO o una referencia SPEI ya emitida sigue
 *   valiendo) y sólo recibe una nota y la lista de sus hijos;
 * - nada se cobra solo: el hijo queda «pendiente de pago» y el cliente lo paga con la forma de pago que quiera (la del
 *   padre queda preseleccionada); con OXXO o SPEI se genera SU propia ficha o referencia;
 * - un solo hijo por aceptación aunque haya doble clic o dos pestañas: candado por pedido y oferta, y la clave
 *   `_digitalisimo_offer_key` (padre:oferta) buscada en la base dentro del candado;
 * - el precio se calcula en el servidor con el precio de hoy (nunca llega del navegador), con el IVA de la tienda;
 * - sólo quien compró la ve y la acepta, con las reglas de la página de gracias de la tienda, dentro de su ventana (un
 *   día de fábrica) y sólo en pedidos hechos después de crear la oferta;
 * - si el pedido padre se cancela, falla o se reembolsa, el hijo que siga pendiente de pago se cancela también (nunca se
 *   envía lo de la oferta sin lo principal).
 */
namespace Digitalisimo\Store\Offers;

use Digitalisimo\Store\Lock;

defined( 'ABSPATH' ) || exit;

final class After {
	const SHORTCODE = 'digitalisimo_oferta_tras_compra';
	const FIELD     = 'digitalisimo_offer_do';
	const NONCE     = 'digitalisimo_store_offer_';
	/** Estados del padre en los que no se ofrece nada. */
	const NO_OFFER_STATUSES = array( 'failed', 'cancelled', 'refunded', 'trash', 'checkout-draft' );
	/** Cuánto espera la segunda petición de un doble clic a que la primera termine (en décimas de segundo). */
	const WAIT_STEPS = 30;
	/** Ventana de la oferta tras la compra desde que se hizo el pedido (filtro `digitalisimo_store_after_offer_window`). */
	const WINDOW = DAY_IN_SECONDS;
	/** Gracia de la tienda para ver el pedido de un invitado sin verificar su correo (la misma de WooCommerce). */
	const GUEST_GRACE = 600;
	/** Un hijo a medias se repara sólo pasados estos segundos (antes puede ser la otra petición del doble clic). */
	const REPAIR_AFTER = 15;

	/** @var bool */
	private static $initialized = false;

	/** @var array Pedidos ya dibujados en esta petición. */
	private static $rendered = array();

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 4 );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 5 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'parent_gone' ), 20, 1 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'parent_gone' ), 20, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'parent_gone' ), 20, 1 );
		// El padre a la papelera o borrado (revisión 2): su hijo pendiente de pago también se cancela.
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'parent_gone' ), 20, 1 );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'parent_gone' ), 20, 1 );
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
		self::$rendered    = array();
	}

	/** ¿Es este pedido el hijo de una oferta (nuestra o del original)? A un hijo no se le ofrece nada más. */
	public static function is_child( $order ) {
		return '' !== (string) $order->get_meta( Offers::CHILD_PARENT ) || '' !== (string) $order->get_meta( '_wpfunnels_offer_parent_id' );
	}

	/** ¿Es un pedido de verdad (no un reembolso ni otro tipo)? */
	private static function is_order( $order ) {
		return is_object( $order ) && method_exists( $order, 'get_type' ) && 'shop_order' === $order->get_type() && method_exists( $order, 'get_customer_id' ) && method_exists( $order, 'get_order_key' );
	}

	/** Cuándo se hizo el pedido (marca de tiempo; 0 si no se sabe). */
	private static function created( $order ) {
		$date = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		return is_object( $date ) && method_exists( $date, 'getTimestamp' ) ? (int) $date->getTimestamp() : 0;
	}

	/**
	 * ¿Puede quien mira ver y aceptar las ofertas de este pedido? Las mismas reglas que la página de gracias de la tienda
	 * (revisión crítica A3):
	 * - un pedido con cliente con cuenta: sólo la sesión de ese cliente (la clave del pedido sola no basta);
	 * - un pedido de invitado: su clave y, además, el correo del pedido en la sesión del visitante o estar dentro de los
	 *   primeros 10 minutos (la gracia de la tienda para no pedir el correo); pasado eso, una clave filtrada no alcanza.
	 *
	 * @param \WC_Order $order Pedido.
	 * @param string    $key   Clave que trae la petición.
	 * @return bool
	 */
	public static function can_view( $order, $key ) {
		if ( ! self::is_order( $order ) ) {
			return false;
		}
		$user     = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$customer = (int) $order->get_customer_id();
		if ( $customer > 0 ) {
			return $user === $customer;
		}
		if ( ! is_string( $key ) || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			return false;
		}
		$users = '\\Automattic\\WooCommerce\\Internal\\Utilities\\Users';
		if ( class_exists( $users ) && method_exists( $users, 'should_user_verify_order_email' ) ) {
			return ! $users::should_user_verify_order_email( $order->get_id(), null, 'order-received' );
		}
		$created = self::created( $order );
		if ( $created && time() - $created <= self::GUEST_GRACE ) {
			return true;
		}
		$session = function_exists( 'WC' ) && WC()->session ? WC()->session->get( 'customer' ) : null;
		$email   = is_array( $session ) && isset( $session['email'] ) ? strtolower( (string) $session['email'] ) : '';
		return '' !== $email && method_exists( $order, 'get_billing_email' ) && strtolower( (string) $order->get_billing_email() ) === $email;
	}

	/**
	 * La oferta tras la compra que le toca a este pedido, o null: la primera encendida que aplica a sus productos, que no
	 * se aceptó ni se rechazó ya y cuyo producto se puede comprar hoy.
	 *
	 * @param \WC_Order $order  Pedido padre.
	 * @param string    $ignore Oferta cuyo hijo (a medias) no cuenta como aceptado: el que se va a reparar.
	 * @return array|null
	 */
	public static function offer_for( $order, $ignore = '' ) {
		if ( ! self::is_order( $order ) || self::is_child( $order ) || in_array( $order->get_status(), self::NO_OFFER_STATUSES, true ) ) {
			return null;
		}
		// Sólo dentro de su ventana (revisión crítica B2): a un pedido viejo no se le reabre nada.
		$created = self::created( $order );
		$window  = (int) apply_filters( 'digitalisimo_store_after_offer_window', self::WINDOW, $order );
		if ( ! $created || time() - $created > $window ) {
			return null;
		}
		// Los hijos se leen de la base (B4): otra petición pudo crear uno con este mismo pedido ya cargado.
		$children = Offers::children( $order->get_id() );
		$declined = $order->get_meta( Offers::PARENT_DECLINED );
		$lines    = Offers::order_lines( $order );
		foreach ( Offers::active( 'after' ) as $offer ) {
			if ( ( $offer['id'] !== $ignore && in_array( $offer['id'], $children, true ) ) || ( is_array( $declined ) && in_array( $offer['id'], $declined, true ) ) ) {
				continue;
			}
			// Sólo pedidos hechos después de crear la oferta (B2).
			if ( $offer['created'] && $created < $offer['created'] ) {
				continue;
			}
			$product = Offers::product( $offer );
			if ( $product && Offers::unit_price( $offer, $product ) > 0 && Offers::matches( $offer, $lines ) ) {
				$offer['product'] = $product;
				return $offer;
			}
		}
		return null;
	}

	/**
	 * La caja de la oferta para un pedido ('' si no hay o si quien mira no es su dueño).
	 *
	 * @param \WC_Order $order Pedido.
	 * @param string    $key   Clave del pedido que trae la petición.
	 * @return string
	 */
	public static function render( $order, $key ) {
		if ( ! self::is_order( $order ) || isset( self::$rendered[ $order->get_id() ] ) || ! self::can_view( $order, $key ) ) {
			return '';
		}
		$offer = self::offer_for( $order );
		if ( ! $offer ) {
			return '';
		}
		self::$rendered[ $order->get_id() ] = true;
		if ( function_exists( 'wp_enqueue_style' ) ) {
			Cart::register_assets();
			wp_enqueue_style( 'digitalisimo-store-offers' );
		}
		$view  = Offers::public_view( $offer, $offer['product'] );
		$price = function_exists( 'wc_get_price_to_display' ) ? wc_get_price_to_display( $offer['product'], array( 'qty' => 1, 'price' => $view['total'] ) ) : $view['total'];
		$html  = '<div class="digitalisimo-after-offer" data-digitalisimo-after-offer="' . esc_attr( $offer['id'] ) . '">';
		$html .= '<h2 class="digitalisimo-after-offer__title">' . esc_html( $view['title'] ) . '</h2>';
		$html .= '<p class="digitalisimo-after-offer__product">' . esc_html( $view['product'] ) . ( $offer['quantity'] > 1 ? ' × ' . (int) $offer['quantity'] : '' ) . ' · <strong>' . wp_kses_post( wc_price( $price ) ) . '</strong></p>';
		if ( '' !== $view['description'] ) {
			$html .= '<p class="digitalisimo-after-offer__text">' . esc_html( $view['description'] ) . '</p>';
		}
		$html .= '<p class="digitalisimo-after-offer__note">' . esc_html__( 'Se agrega como un pedido aparte, con su propio pago: tu compra no cambia. Lo pagas aparte, con la forma de pago que prefieras; si tu compra se cancela, este pedido también.', 'digitalisimo-store' ) . '</p>';
		$html .= '<form method="post" class="digitalisimo-after-offer__form">';
		$html .= '<input type="hidden" name="digitalisimo_offer_order" value="' . (int) $order->get_id() . '">';
		$html .= '<input type="hidden" name="digitalisimo_offer_key" value="' . esc_attr( is_string( $key ) ? $key : '' ) . '">';
		$html .= '<input type="hidden" name="digitalisimo_offer_id" value="' . esc_attr( $offer['id'] ) . '">';
		$html .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::NONCE . $order->get_id() ) ) . '">';
		$html .= '<button type="submit" class="button alt" name="' . esc_attr( self::FIELD ) . '" value="accept">' . esc_html__( 'Agregar con su propio pago', 'digitalisimo-store' ) . '</button> ';
		$html .= '<button type="submit" class="button" name="' . esc_attr( self::FIELD ) . '" value="decline">' . esc_html__( 'No, gracias', 'digitalisimo-store' ) . '</button>';
		return $html . '</form></div>';
	}

	/** La clave del pedido que trae la página de gracias. */
	private static function request_key() {
		return isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo identifica el pedido; can_view() la compara.
	}

	/** Página de gracias de WooCommerce (si el widget o el shortcode no la dibujaron ya). */
	public static function thankyou( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		echo self::render( $order, self::request_key() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio escapado.
	}

	/** Shortcode y widget: el pedido de la página de gracias en la que están. */
	public static function shortcode( $atts = array() ) {
		$order_id = function_exists( 'get_query_var' ) ? absint( get_query_var( 'order-received' ) ) : 0;
		$order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		return $order ? self::render( $order, self::request_key() ) : '';
	}

	/**
	 * Acepta la oferta: crea el pedido hijo UNA sola vez (o devuelve el que ya existe).
	 *
	 * @param \WC_Order $parent   Pedido padre.
	 * @param string    $offer_id Oferta.
	 * @return \WC_Order|\WP_Error El pedido hijo.
	 */
	public static function accept( $parent, $offer_id ) {
		$offer_id = (string) $offer_id;
		$existing = Offers::find_child( $parent->get_id(), $offer_id );
		if ( $existing && self::usable( $existing ) ) {
			return wc_get_order( $existing );
		}
		// Con un hijo a medias de esta misma oferta, la oferta sigue en pie: se va al candado a esperar o a repararlo
		// (revisión 2: antes el hijo roto la daba por aceptada y respondía «ya no está disponible» para siempre).
		$offer = self::offer_for( $parent, $existing ? $offer_id : '' );
		if ( ! $offer || $offer['id'] !== $offer_id ) {
			return new \WP_Error( 'digitalisimo_store_offer_gone', __( 'Esta oferta ya no está disponible.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		$lock  = 'offer_' . (int) $parent->get_id() . '_' . $offer_id;
		$token = Lock::acquire( $lock, 60 );
		if ( '' === $token ) {
			// Doble clic: la otra petición lo está creando. Se espera a que termine y se devuelve el mismo hijo.
			for ( $i = 0; $i < self::WAIT_STEPS; $i++ ) {
				usleep( 100000 );
				$existing = Offers::find_child( $parent->get_id(), $offer_id );
				if ( $existing && self::usable( $existing ) ) {
					return wc_get_order( $existing );
				}
			}
			return new \WP_Error( 'digitalisimo_store_offer_busy', __( 'Tu pedido de la oferta se está creando: espera unos segundos y vuelve a intentarlo.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		try {
			$existing = Offers::find_child( $parent->get_id(), $offer_id );
			if ( $existing && self::usable( $existing ) ) {
				return wc_get_order( $existing );
			}
			if ( $existing ) {
				// Una petición cortada dejó el hijo a medias (sin renglón, en $0): pasados unos segundos se borra y se crea
				// completo (B4); recién creado puede ser la otra petición del doble clic, así que se pide esperar. Nunca se
				// manda a pagar un pedido de $0, que se completaría sin cobrar.
				$broken = wc_get_order( $existing );
				$date   = $broken && method_exists( $broken, 'get_date_created' ) ? $broken->get_date_created() : null;
				$age    = is_object( $date ) ? time() - (int) $date->getTimestamp() : self::REPAIR_AFTER;
				if ( $age < self::REPAIR_AFTER ) {
					return new \WP_Error( 'digitalisimo_store_offer_busy', __( 'Tu pedido de la oferta se está creando: espera unos segundos y vuelve a intentarlo.', 'digitalisimo-store' ), array( 'status' => 409 ) );
				}
				if ( $broken ) {
					$broken->delete( true );
				}
			}
			return self::create_child( $parent, $offer );
		} finally {
			Lock::release( $lock, $token );
		}
	}

	/** ¿Está completo el hijo (con renglón y monto), o ya avanzó de «pendiente»? */
	private static function usable( $child_id ) {
		$child = wc_get_order( $child_id );
		if ( ! $child ) {
			return false;
		}
		return 'pending' !== $child->get_status() || ( (float) $child->get_total() > 0 && count( $child->get_items() ) > 0 );
	}

	/**
	 * El pedido hijo: el producto de la oferta con su precio de hoy, las direcciones y el cliente del padre, pendiente de
	 * pago. El padre sólo recibe metas y una nota (save_meta_data: nunca se vuelven a calcular ni a guardar sus montos).
	 */
	private static function create_child( $parent, array $offer ) {
		$product = $offer['product'];
		$unit    = Offers::unit_price( $offer, $product );
		$total   = round( $unit * $offer['quantity'], Offers::decimals() );
		if ( $total <= 0 ) {
			return new \WP_Error( 'digitalisimo_store_offer_free', __( 'Esta oferta ya no está disponible.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		// Sin `parent` (revisión crítica A1): con las tablas propias de pedidos, borrar el padre borraría también este hijo
		// aunque esté pagado, y los informes de la tienda lo contarían como un reembolso. La relación vive en sus metas
		// (`_digitalisimo_offer_parent`, la clave padre:oferta y `_wpfunnels_offer_parent_id` del original).
		$child = wc_create_order( array( 'customer_id' => (int) $parent->get_customer_id(), 'created_via' => 'digitalisimo-offer' ) );
		if ( is_wp_error( $child ) ) {
			return $child;
		}
		// La clave padre:oferta se guarda en seguida: si la petición muriera a la mitad, el siguiente clic encuentra este
		// pedido y no crea otro.
		$child->update_meta_data( Offers::CHILD_KEY, (int) $parent->get_id() . ':' . $offer['id'] );
		$child->update_meta_data( Offers::CHILD_PARENT, (string) (int) $parent->get_id() );
		$child->update_meta_data( Offers::CHILD_OFFER, $offer['id'] );
		$child->save_meta_data();
		if ( method_exists( $child, 'set_currency' ) && method_exists( $parent, 'get_currency' ) ) {
			$child->set_currency( $parent->get_currency() );
		}
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( method_exists( $parent, 'get_address' ) && method_exists( $child, 'set_address' ) ) {
				$child->set_address( $parent->get_address( $type ), $type );
			}
		}
		if ( method_exists( $child, 'set_prices_include_tax' ) && function_exists( 'wc_prices_include_tax' ) ) {
			$child->set_prices_include_tax( wc_prices_include_tax() );
		}
		// El renglón va sin IVA, como los del pago: en una tienda con precios «con IVA incluido» se le quita el de la tienda, y
		// calculate_totals() le pone el de la dirección del cliente (el mismo que pagaría en el carrito).
		$line    = function_exists( 'wc_get_price_excluding_tax' ) ? (float) wc_get_price_excluding_tax( $product, array( 'qty' => $offer['quantity'], 'price' => $unit ) ) : $total;
		$item_id = $child->add_product( $product, $offer['quantity'], array( 'subtotal' => $line, 'total' => $line ) );
		$item    = $item_id && method_exists( $child, 'get_item' ) ? $child->get_item( $item_id ) : null;
		if ( $item ) {
			$item->add_meta_data( Offers::LINE_OFFER, $offer['id'], true );
			$item->add_meta_data( Offers::LINE_AFTER, 'yes', true );
			$item->save();
		}
		if ( method_exists( $parent, 'get_payment_method' ) && '' !== (string) $parent->get_payment_method() ) {
			// Sólo queda preseleccionada: en «Pagar pedido» el cliente elige cualquier forma de pago.
			$child->set_payment_method( $parent->get_payment_method() );
			$child->set_payment_method_title( $parent->get_payment_method_title() );
		}
		$child->update_meta_data( '_wpfunnels_offer', 'yes' );
		$child->update_meta_data( '_wpfunnels_offer_type', 'upsell' );
		$child->update_meta_data( '_wpfunnels_offer_parent_id', (int) $parent->get_id() );
		$child->calculate_totals( true );
		$child->set_status( 'pending' );
		$child->save();
		$child->add_order_note( sprintf( 'Pedido de la oferta «%1$s», aceptada tras la compra del pedido #%2$s. Se paga aparte.', $offer['name'], $parent->get_order_number() ) );

		// Las listas del padre (la propia y la del original) son sólo informativas: se escriben con el candado del padre y
		// leyéndolo de nuevo, para que dos ofertas aceptadas a la vez no se pisen. Lo que manda se lee de la base (children()).
		$lock  = 'offer_parent_' . (int) $parent->get_id();
		$token = Lock::acquire( $lock, 30 );
		$fresh = wc_get_order( $parent->get_id() );
		$fresh = $fresh ? $fresh : $parent;
		$children                 = $fresh->get_meta( Offers::PARENT_CHILDREN );
		$children                 = is_array( $children ) ? $children : array();
		$children[ $offer['id'] ] = (int) $child->get_id();
		$fresh->update_meta_data( Offers::PARENT_CHILDREN, $children );
		$original                         = $fresh->get_meta( '_wpfunnels_offer_child_orders' );
		$original                         = is_array( $original ) ? $original : array();
		$original[ (int) $child->get_id() ] = array( 'type' => 'upsell' );
		$fresh->update_meta_data( '_wpfunnels_offer_child_orders', $original );
		$fresh->save_meta_data();
		Lock::release( $lock, $token );
		$parent->add_order_note( sprintf( 'El cliente aceptó la oferta «%1$s» tras la compra: pedido aparte #%2$s, pendiente de pago. Este pedido no cambió.', $offer['name'], $child->get_order_number() ) );
		return $child;
	}

	/** Rechaza la oferta: no se le vuelve a mostrar en este pedido. */
	public static function decline( $parent, $offer_id ) {
		$offer = Offers::get( (string) $offer_id );
		if ( ! $offer || 'after' !== $offer['type'] || ! self::is_order( $parent ) ) {
			// Sólo una oferta tras la compra que existe (revisión crítica B1): un ID inventado no escribe nada.
			return false;
		}
		$declined   = $parent->get_meta( Offers::PARENT_DECLINED );
		$declined   = is_array( $declined ) ? $declined : array();
		if ( ! in_array( (string) $offer_id, $declined, true ) ) {
			$declined[] = (string) $offer_id;
			$parent->update_meta_data( Offers::PARENT_DECLINED, array_values( $declined ) );
			$parent->save_meta_data();
			Offers::count_declined( (string) $offer_id );
		}
		return true;
	}

	/**
	 * Los botones de la caja (POST a la misma página de gracias): aceptar lleva a pagar el pedido hijo; rechazar vuelve a
	 * la página sin la oferta.
	 */
	public static function handle() {
		if ( empty( $_POST[ self::FIELD ] ) || empty( $_POST['digitalisimo_offer_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- se comprueba abajo.
			return;
		}
		$order_id = absint( $_POST['digitalisimo_offer_order'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order    = wc_get_order( $order_id );
		$order    = self::is_order( $order ) ? $order : null;
		$key      = isset( $_POST['digitalisimo_offer_key'] ) ? sanitize_text_field( wp_unslash( $_POST['digitalisimo_offer_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce    = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$offer_id = isset( $_POST['digitalisimo_offer_id'] ) ? sanitize_key( wp_unslash( $_POST['digitalisimo_offer_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $order || ! wp_verify_nonce( $nonce, self::NONCE . $order_id ) || ! self::can_view( $order, $key ) ) {
			wc_add_notice( __( 'No pudimos confirmar que este pedido es tuyo. Abre la oferta desde tu página de gracias o desde Mi cuenta.', 'digitalisimo-store' ), 'error' );
			return;
		}
		$back = $order->get_checkout_order_received_url();
		if ( 'decline' === $_POST[ self::FIELD ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::decline( $order, $offer_id );
			wp_safe_redirect( $back );
			exit;
		}
		$child = self::accept( $order, $offer_id );
		if ( is_wp_error( $child ) ) {
			wc_add_notice( $child->get_error_message(), 'error' );
			wp_safe_redirect( $back );
			exit;
		}
		wp_safe_redirect( $child->get_checkout_payment_url() );
		exit;
	}

	/** El padre se cancela o falla: el hijo que sigue pendiente de pago se cancela también (con nota en los dos). */
	public static function parent_gone( $order_id ) {
		$parent   = wc_get_order( $order_id );
		$children = self::is_order( $parent ) ? Offers::children( $parent->get_id() ) : array();
		foreach ( array_keys( $children ) as $child_id ) {
			$child = wc_get_order( (int) $child_id );
			if ( $child && 'pending' === $child->get_status() ) {
				$child->update_status( 'cancelled', sprintf( 'Se canceló porque el pedido principal #%s se canceló o falló.', $parent->get_order_number() ) );
			} elseif ( $child && 'on-hold' === $child->get_status() ) {
				$child->add_order_note( sprintf( 'Atención: el pedido principal #%s se canceló o falló y éste ya tiene su ficha o referencia de pago emitida. Revísalo antes de enviarlo.', $parent->get_order_number() ) );
			}
		}
	}
}
