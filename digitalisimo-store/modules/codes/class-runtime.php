<?php
/**
 * Lo que el módulo «Códigos QR por pedido» engancha en la tienda: crear el código del pedido (pago clásico y de bloques,
 * pedidos hechos a mano y al pagarse), mostrarlo en los correos, en la página de gracias y en Mi cuenta, la imagen PNG
 * para los correos (`?digitalisimo_codigo=`; también `?wc_barcode=` de los correos que mandó el original), el escáner
 * (`[digitalisimo_escaner_codigos]`, con el alias `[scan_barcode]` de las páginas que ya lo usaban) y su ruta REST
 * `digitalisimo-store/v1/codes/scan` (sólo quien gestiona pedidos).
 */
namespace Digitalisimo\Store\Codes;

defined( 'ABSPATH' ) || exit;

final class Runtime {
	const SHORTCODE = 'digitalisimo_escaner_codigos';
	const ROUTE     = '/codes/scan';
	const REST_NS   = 'digitalisimo-store/v1';

	/** @var bool */
	private static $initialized = false;

	/** @var int[] Pedidos cuyo código ya se mostró en esta página (gracias + detalle no lo repiten). */
	private static $shown = array();

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		foreach ( array( 'woocommerce_checkout_order_processed', 'woocommerce_store_api_checkout_order_processed', 'woocommerce_payment_complete', 'woocommerce_new_order', 'woocommerce_order_status_processing', 'woocommerce_order_status_completed', 'woocommerce_order_status_on-hold' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'create_code' ), 5, 1 );
		}
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email' ), 5, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'account' ), 5, 1 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 20, 1 );
		// Suscripciones (el módulo o el original) copia las metas del pedido a la suscripción y a cada renovación: el código
		// y la entrada son de ESTE pedido y no se copian.
		add_filter( 'wc_subscriptions_object_data', array( __CLASS__, 'subscription_data' ), 10, 1 );
		add_action( 'init', array( __CLASS__, 'image' ), 5 );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'scanner' ) );
		if ( ! shortcode_exists( 'scan_barcode' ) ) {
			add_shortcode( 'scan_barcode', array( __CLASS__, 'scanner' ) );
		}
	}

	/** Quita el código y la entrada de lo que Suscripciones copia de un pedido a otro. */
	public static function subscription_data( $data ) {
		if ( is_array( $data ) ) {
			unset( $data[ Codes::META ], $data[ Codes::CHECKED ] );
		}
		return $data;
	}

	/** Crea el código del pedido (si no tiene). Acepta el ID o el pedido. */
	public static function create_code( $order ) {
		Codes::ensure( $order );
	}

	/**
	 * HTML del código para el cliente.
	 *
	 * @param \WC_Order $order Pedido.
	 * @param bool      $image Imagen PNG por dirección (correos) en vez de SVG en la página.
	 */
	public static function block( $order, $image ) {
		$code = Codes::ensure( $order );
		if ( '' === $code ) {
			return '';
		}
		$settings = Codes::settings();
		$label    = sprintf( ( 'qr' === $settings['type'] ? 'Código QR' : 'Código de barras' ) . ' del pedido %s', $order->get_order_number() );
		$art      = '';
		// Un código heredado que no se puede dibujar (acentos, muy largo) se muestra sólo como texto.
		if ( self::drawable( $code, $settings['type'] ) ) {
			$art = $image
				? '<img src="' . esc_url( Codes::image_url( $code ) ) . '" alt="' . esc_attr( $label ) . '" style="display:inline-block;border:0;max-width:100%;height:auto;margin:0" width="' . ( 'qr' === $settings['type'] ? 174 : 300 ) . '">'
				: self::svg( $code, $settings, $label );
		}
		return '<div class="digitalisimo-store-code" style="text-align:center;margin:16px 0;padding:12px;background:' . esc_attr( $settings['background'] ) . '">'
			. '<p style="margin:0 0 8px;font-weight:600">' . esc_html__( 'Tu código del pedido', 'digitalisimo-store' ) . '</p>'
			. $art
			. '<p style="margin:8px 0 0;font-family:monospace;font-size:16px;letter-spacing:2px;color:' . esc_attr( $settings['foreground'] ) . '">' . esc_html( $code ) . '</p>'
			. '<p style="margin:4px 0 0;font-size:13px">' . esc_html__( 'Muéstralo al recoger tu pedido o al entrar.', 'digitalisimo-store' ) . '</p></div>';
	}

	/** ¿Se puede dibujar este código? (y la imagen, que sólo responde a códigos limpios). */
	public static function drawable( $code, $type ) {
		if ( Codes::clean( $code ) !== $code ) {
			return false;
		}
		try {
			Image::grid( $code, $type );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** SVG del código, o '' si no se puede dibujar. */
	public static function svg( $code, array $settings, $label ) {
		try {
			return Image::svg( $code, $settings['type'], $settings['foreground'], $settings['background'], $label );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Correos del pedido (al cliente y a la tienda).
	 *
	 * @param \WC_Order $order         Pedido.
	 * @param bool      $sent_to_admin A la tienda.
	 * @param bool      $plain_text    Texto plano.
	 * @param mixed     $email         Correo.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! is_object( $order ) || ! Codes::settings()['emails'] || ! Codes::visible( $order ) ) {
			return;
		}
		if ( $plain_text ) {
			$code = Codes::ensure( $order );
			if ( '' !== $code ) {
				echo "\n" . esc_html__( 'Tu código del pedido', 'digitalisimo-store' ) . ': ' . esc_html( $code ) . "\n\n";
			}
			return;
		}
		echo self::block( $order, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado y escapado arriba.
	}

	/** Mi cuenta → Ver pedido (y la página de gracias clásica, que usa el mismo detalle). */
	public static function account( $order ) {
		if ( ! is_object( $order ) || ! Codes::settings()['account'] || ! Codes::visible( $order ) || in_array( (int) $order->get_id(), self::$shown, true ) || ! Codes::viewer_owns( $order ) ) {
			return;
		}
		self::$shown[] = (int) $order->get_id();
		echo self::block( $order, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado y escapado arriba.
	}

	/** Página de gracias de bloques (no siempre dibuja el detalle clásico). */
	public static function thankyou( $order_id ) {
		$order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			self::account( $order );
		}
	}

	/** Códigos inexistentes que un visitante puede pedir en 10 minutos antes de que la imagen deje de responderle. */
	const MAX_MISSES = 20;

	/**
	 * Qué responde la imagen de un código: 200 si existe, 404 si no, 429 si este visitante ya probó demasiados códigos que
	 * no existen (la imagen no sirve para adivinar códigos uno por uno; los del original eran la hora en hexadecimal).
	 *
	 * @param string $code Código ya limpio.
	 * @return int
	 */
	public static function image_status( $code ) {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sólo se usa su huella.
		$key    = 'digitalisimo_store_code_misses_' . md5( $ip );
		// Un código que existe responde siempre (los clientes detrás del mismo proxy no se bloquean entre sí): sólo los
		// intentos fallidos cuentan, y tras muchos, los inexistentes reciben 429.
		if ( '' !== $code && Codes::find_order( $code ) ) {
			return 200;
		}
		$misses = (int) get_transient( $key );
		if ( $misses >= self::MAX_MISSES ) {
			return 429;
		}
		set_transient( $key, $misses + 1, 10 * MINUTE_IN_SECONDS );
		return 404;
	}

	/** Imagen PNG del código: sólo responde a un código que existe (nunca a un número de pedido). */
	public static function image() {
		$param = isset( $_GET['digitalisimo_codigo'] ) ? 'digitalisimo_codigo' : ( isset( $_GET['wc_barcode'] ) ? 'wc_barcode' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- imagen pública del propio código.
		if ( '' === $param ) {
			return;
		}
		$code   = Codes::clean( wp_unslash( $_GET[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Codes::clean sólo deja ASCII imprimible.
		$status = self::image_status( $code );
		if ( 200 !== $status ) {
			status_header( $status );
			exit;
		}
		$settings = Codes::settings();
		try {
			$png = Image::png( $code, $settings['type'], $settings['foreground'], $settings['background'] );
		} catch ( \Throwable $e ) {
			status_header( 404 );
			exit;
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: image/png' );
			header( 'Content-Length: ' . strlen( $png ) );
			header( 'Cache-Control: private, max-age=86400' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		echo $png; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bytes del PNG.
		exit;
	}

	/** ¿Puede escanear? Quien gestiona pedidos. */
	public static function can_scan() {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	public static function rest() {
		register_rest_route(
			self::REST_NS,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_scan' ),
				'permission_callback' => array( __CLASS__, 'can_scan' ),
				'args'                => array(
					'code'   => array( 'type' => 'string', 'required' => true ),
					'action' => array( 'type' => 'string', 'required' => true, 'enum' => Codes::ACTIONS ),
				),
			)
		);
	}

	/** @param \WP_REST_Request $request Petición. */
	public static function rest_scan( $request ) {
		$result = Codes::scan( (string) $request->get_param( 'code' ), (string) $request->get_param( 'action' ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			return new \WP_REST_Response( array( 'ok' => false, 'code' => $result->get_error_code(), 'message' => $result->get_error_message(), 'order' => is_array( $data ) && isset( $data['order'] ) ? $data['order'] : null ), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400 );
		}
		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * El escáner: con un lector que escribe como teclado (escanea y listo, aunque el cursor no esté en la casilla) o con la
	 * cámara del teléfono si el navegador sabe leer códigos.
	 *
	 * @param array $atts action: lookup, checkin, checkout o complete (la acción elegida al abrir).
	 */
	public static function scanner( $atts = array() ) {
		if ( ! self::can_scan() ) {
			return '<p class="digitalisimo-store-scanner-login">' . esc_html__( 'El escáner es para el personal de la tienda: inicia sesión con tu cuenta.', 'digitalisimo-store' ) . '</p>';
		}
		$atts    = is_array( $atts ) ? $atts : array();
		$current = isset( $atts['action'] ) && in_array( $atts['action'], Codes::ACTIONS, true ) ? $atts['action'] : 'lookup';
		$labels  = array( 'lookup' => 'Consultar', 'checkin' => 'Registrar entrada', 'checkout' => 'Registrar salida', 'complete' => 'Marcar como entregado (completar el pedido)' );
		wp_enqueue_script( 'digitalisimo-store-scanner', plugins_url( 'assets/scanner.js', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION, true );
		wp_localize_script(
			'digitalisimo-store-scanner',
			'digitalisimoStoreScanner',
			array(
				'url'    => esc_url_raw( rest_url( self::REST_NS . self::ROUTE ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'labels' => array( 'empty' => 'Escanea o escribe un código.', 'working' => 'Buscando…', 'camera' => 'Apunta la cámara al código.', 'noCamera' => 'Este navegador no puede leer códigos con la cámara: usa el lector o escribe el código.', 'error' => 'No se pudo consultar. Revisa la conexión e intenta otra vez.' ),
			)
		);
		$options = '';
		foreach ( $labels as $value => $label ) {
			$options .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return '<div class="digitalisimo-store-scanner woocommerce" data-digitalisimo-scanner>'
			. '<form class="digitalisimo-store-scanner-form"><p><label>' . esc_html__( 'Qué hacer', 'digitalisimo-store' ) . '<br><select name="action">' . $options . '</select></label></p>'
			. '<p><label>' . esc_html__( 'Código', 'digitalisimo-store' ) . '<br><input type="text" name="code" autocomplete="off" autocapitalize="characters" spellcheck="false" autofocus placeholder="' . esc_attr__( 'Escanea o escribe el código', 'digitalisimo-store' ) . '"></label></p>'
			. '<p><button type="submit" class="button">' . esc_html__( 'Aplicar', 'digitalisimo-store' ) . '</button> <button type="button" class="button" data-camera hidden>' . esc_html__( 'Usar la cámara', 'digitalisimo-store' ) . '</button></p></form>'
			. '<video data-video playsinline muted hidden style="max-width:100%"></video>'
			. '<div class="digitalisimo-store-scanner-result" role="status" aria-live="polite"></div></div>';
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
		self::$shown       = array();
	}
}
