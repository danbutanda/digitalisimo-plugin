<?php
defined( 'ABSPATH' ) || exit;

/**
 * Renovación automática con Mercado Pago (pedido del propietario del 2026-11-29; diseño: investigación del 2026-11-27,
 * opción A, preapproval sin plan, con la puerta abierta a Pagos automáticos).
 *
 * Cada servicio renueva de una de dos formas, y el cliente elige (y cambia cuando quiere en Mi cuenta → Mis servicios):
 *  - MANUAL (de fábrica): el pedido de renovación con su enlace de pago y TODAS las formas de pago de la tienda (tarjeta
 *    suelta, OXXO, SPEI, depósito, saldo de Mercado Pago…), con los avisos de siempre. Vale para todos los periodos,
 *    también el mensual. Los avisos invitan a activar la automática, sin forzarla.
 *  - AUTOMÁTICA: el cliente autoriza su tarjeta UNA vez (MercadoPago.js en el navegador: al servidor sólo llega un token
 *    de un solo uso) y Mercado Pago cobra cada periodo con una suscripción sin plan (una por servicio; dos si el dominio
 *    vence en otra fecha que el hosting). El cobro va antes del vencimiento (12 días; 3 en el mensual), para que quepan los
 *    reintentos de Mercado Pago (4 en 10 días). Si los reintentos se agotan, ESE periodo cae a manual: el pedido de
 *    renovación con su enlace y todas las formas de pago, con la gracia de siempre (nunca se cancela el servicio por eso).
 *
 * Lo que pasa después del pago es lo de siempre (Digitalisimo_Hosting_Provisioning::run_renew): renovar el dominio con el
 * freno de pérdida, reactivar y extender. Lo nuevo es quién paga el pedido de renovación: un cobro aprobado de Mercado
 * Pago crea un pedido con su desglose de IVA y lo marca pagado (payment_complete) con el número de pago.
 *
 * Seguridad: el aviso (webhook) se acepta sólo con la firma x-signature válida (HMAC-SHA256 con la clave secreta) y en su
 * ventana de tiempo; su cuerpo no se cree: sólo dice qué consultar, y cada cobro se confirma por la API (estado, monto,
 * moneda, modo, cobrador, suscripción y servicio). Idempotente: una cuota (authorized_payment) se aplica una sola vez
 * (reclamo atómico en la base) y cada escritura a Mercado Pago lleva su clave de idempotencia. El webhook es opcional
 * (POST /preapproval no acepta notification_url): la conciliación por la API, cada hora cerca de cada fecha de cobro y
 * una vez al día para todos, es la que aplica los cobros.
 *
 * Credenciales: las del plugin oficial «Mercado Pago payments for WooCommerce» si está activo y tiene las de su modo (se
 * leen de sus opciones en cada uso, nunca se copian); si no, las propias, cifradas en su opción (o en wp-config.php).
 * Nunca van a la REST, el MCP, el navegador (sólo la clave pública), notas, correos ni registros. Nada de esto corre con
 * el interruptor apagado (lo está de fábrica).
 */
class Digitalisimo_Hosting_Subscriptions {
	const OPTION       = 'digitalisimo_hosting_mp';
	/** Id de suscripción de Mercado Pago => array( servicio, parte ). */
	const INDEX        = 'digitalisimo_hosting_mp_index';
	const HOOK_EVENT   = 'digitalisimo_hosting_mp_event';
	const HOOK_DAILY   = 'digitalisimo_hosting_mp_daily';
	const HOOK_CANCEL  = 'digitalisimo_hosting_mp_cancel';
	const HOOK_SYNC    = 'digitalisimo_hosting_mp_sync';
	/** Sin webhook: cada hora se concilian los servicios cerca de su fecha de cobro (y lo que quedó pendiente). */
	const HOOK_HOURLY  = 'digitalisimo_hosting_mp_hourly';
	/** Tras confirmar la dirección: la conciliación de cada servicio, en segundo plano y con reintentos (ronda 4, N2). */
	const HOOK_CONFIRM = 'digitalisimo_hosting_mp_confirm';
	/** La forma de pago de los pedidos que cobra la renovación automática. */
	const METHOD       = 'digitalisimo_mp_auto';
	const ENDPOINT     = 'mis-servicios';
	const NS           = 'digitalisimo-hosting/v1';
	const ADMIN_ACTION = 'digitalisimo_hosting_autorenew';
	const CLAIM        = 'dh_mp_ap_';
	/** Mercado Pago reintenta una cuota rechazada hasta 4 veces en 10 días. */
	const RETRY_DAYS   = 10;
	/** La conciliación sólo aplica sola los cobros de los últimos 45 días (uno más viejo se avisa al dueño). */
	const RECENT_DAYS  = 45;
	/**
	 * Holgura, en días de calendario, entre la fecha de cobro que esperamos y la que pone Mercado Pago (su ancla mensual se
	 * corre hasta 3 días en meses de 28 contra 31; sus reintentos caen después). Un cobro más de 10 días antes de lo
	 * esperado es de un periodo ya pagado (el más cercano legítimo está un periodo entero lejos: 28 días o más); nunca se
	 * reembolsa en el borde (revisión final, A3).
	 */
	const DATE_SLACK_DAYS = 10;
	/** El día de calendario (UTC) de un instante: las comparaciones de fechas no dependen de la hora. */
	private static function day( $ts ) { return intdiv( (int) $ts, DAY_IN_SECONDS ); }

	/** Ventana de la firma del aviso (segundos, a cada lado). */
	const SIGNATURE_WINDOW = 600;
	const SECRETS      = array( 'live_access_token', 'test_access_token', 'webhook_secret' );
	/** Credenciales que se pueden fijar en wp-config.php (mandan sobre lo guardado). */
	const CONSTANTS    = array( 'live_access_token' => 'DIGITALISIMO_MP_ACCESS_TOKEN', 'live_public_key' => 'DIGITALISIMO_MP_PUBLIC_KEY', 'test_access_token' => 'DIGITALISIMO_MP_TEST_ACCESS_TOKEN', 'test_public_key' => 'DIGITALISIMO_MP_TEST_PUBLIC_KEY', 'webhook_secret' => 'DIGITALISIMO_MP_WEBHOOK_SECRET' );
	const LONG_PERIODS = array( 'annual' => 'Cada año, con la tarifa anual (hasta confirmar en sandbox que Mercado Pago cobra cada 24 y 36 meses)', 'same' => 'Por el mismo periodo (24 o 36 meses)' );
	const CHARGERS     = array( 'preapproval' => 'Suscripciones de Mercado Pago (no requiere permiso)', 'automatic' => 'Pagos automáticos de Mercado Pago (requiere la autorización comercial)' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::HOOK_EVENT, array( __CLASS__, 'run_event' ), 10, 3 );
		add_action( self::HOOK_DAILY, array( __CLASS__, 'daily' ) );
		add_action( self::HOOK_CANCEL, array( __CLASS__, 'run_cancel' ) );
		add_action( self::HOOK_SYNC, array( __CLASS__, 'reconcile' ), 10, 3 );
		add_action( self::HOOK_HOURLY, array( __CLASS__, 'hourly' ) );
		add_action( self::HOOK_CONFIRM, array( __CLASS__, 'run_confirm' ) );
		add_filter( 'digitalisimo_hosting_pre_send_renewal', array( __CLASS__, 'pre_send' ), 10, 6 );
		add_filter( 'digitalisimo_hosting_hold_suspension', array( __CLASS__, 'hold' ), 10, 3 );
		add_filter( 'digitalisimo_hosting_renewal_email_extra', array( __CLASS__, 'email_extra' ), 10, 4 );
		add_action( 'digitalisimo_hosting_renewed', array( __CLASS__, 'on_renewed' ), 10, 2 );
		add_action( 'digitalisimo_hosting_manual_payment', array( __CLASS__, 'on_manual_payment' ), 10, 2 );
		add_filter( 'digitalisimo_hosting_refund_duplicate_period', array( __CLASS__, 'refund_duplicate_period' ), 10, 3 );
		add_action( 'digitalisimo_hosting_service_cancelled', array( __CLASS__, 'on_service_cancelled' ) );
		add_action( 'digitalisimo_hosting_settings_sections', array( __CLASS__, 'settings_section' ) );
		add_action( 'digitalisimo_hosting_settings_save', array( __CLASS__, 'settings_save' ) );
		add_action( 'digitalisimo_hosting_mp_blocked', array( __CLASS__, 'on_blocked' ) );
		add_action( 'admin_post_' . self::ADMIN_ACTION, array( __CLASS__, 'admin_handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		// Mi cuenta → Mis servicios (WooCommerce registra el endpoint desde sus query vars).
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_items' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'account_page' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
	}

	// ── Ajustes ─────────────────────────────────────────────────────────────────────────────────────────────────

	private static function defaults() { return array( 'enabled' => 0, 'mode' => 'test', 'live_public_key' => '', 'test_public_key' => '', 'days_before' => 12, 'days_before_monthly' => 3, 'long_periods' => 'annual', 'charger' => 'preapproval', 'since' => 0 ); }

	/** Los ajustes sin secretos en claro (los secretos guardados van cifrados). */
	public static function settings() { $o = get_option( self::OPTION, array() ); return array_merge( self::defaults(), is_array( $o ) ? $o : array() ); }

	/**
	 * Una credencial. En este orden: la constante de wp-config.php (decisión explícita); la cuenta del plugin oficial de
	 * Mercado Pago si está activo y tiene la suya (pedido del dueño del 2026-11-30: «ya tengo el plugin de Mercado Pago,
	 * que la tome»); lo guardado aquí (cifrado si es secreta), como respaldo. Las del plugin oficial se leen de sus
	 * opciones en cada uso: nunca se copian a opciones propias ni se muestran.
	 */
	public static function credential( $key ) {
		if ( isset( self::CONSTANTS[ $key ] ) && defined( self::CONSTANTS[ $key ] ) ) return trim( (string) constant( self::CONSTANTS[ $key ] ) );
		if ( isset( self::OFFICIAL[ $key ] ) && self::official() ) return self::copy_here() && false !== strpos( $key, 'access_token' ) ? '' : self::official_credential( $key );
		$stored = (string) ( self::settings()[ $key ] ?? '' );
		if ( ! in_array( $key, self::SECRETS, true ) ) return trim( $stored );
		if ( '' === $stored || ( self::copy_here() && false !== strpos( $key, 'access_token' ) ) ) return '';
		return trim( (string) Digitalisimo_Hosting_Provisioning::decrypt( $stored ) );
	}

	// ── La cuenta del plugin oficial «Mercado Pago payments for WooCommerce» (woocommerce-mercadopago) ────────────────

	/**
	 * Sus opciones, con el mismo nombre desde la 6.x hasta la 8.10.4 (leído en su código: Configs/Seller.php y
	 * Configs/Store.php de la 8.x, includes/module de la 6.x). La 6.x migraba sola las de antes (`_mp_access_token`).
	 */
	const OFFICIAL      = array( 'live_access_token' => '_mp_access_token_prod', 'live_public_key' => '_mp_public_key_prod', 'test_access_token' => '_mp_access_token_test', 'test_public_key' => '_mp_public_key_test' );
	/** Su modo: «yes» es prueba (y es lo que vale si la opción no existe, como en el plugin). */
	const OFFICIAL_MODE = 'checkbox_checkout_test_mode';
	const OFFICIAL_SITE = '_site_id_v1';
	const SITES         = array( 'MLM' => array( 'México', 'MXN' ), 'MLA' => array( 'Argentina', 'ARS' ), 'MLB' => array( 'Brasil', 'BRL' ), 'MLC' => array( 'Chile', 'CLP' ), 'MCO' => array( 'Colombia', 'COP' ), 'MPE' => array( 'Perú', 'PEN' ), 'MLU' => array( 'Uruguay', 'UYU' ) );

	/** ¿Está activo el plugin oficial (en este sitio o en toda la red)? Desactivado, sus opciones siguen ahí y no se usan. */
	public static function official_active() {
		$list = (array) get_option( 'active_plugins', array() );
		if ( function_exists( 'is_multisite' ) && is_multisite() ) $list = array_merge( $list, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		foreach ( $list as $p ) if ( is_string( $p ) && preg_match( '#(^|/)woocommerce-mercadopago\.php$#', $p ) ) return true;
		return defined( 'MP_PLUGIN_FILE' ) || class_exists( 'MercadoPago\\Woocommerce\\WoocommerceMercadoPago', false ) || class_exists( 'WC_WooMercadoPago_Module', false );
	}

	/** El modo del plugin oficial: producción con «no»; en la 7.x y la 8.x, cualquier cosa que no sea «yes». */
	public static function official_live() {
		$v = get_option( self::OFFICIAL_MODE, 'yes' );
		if ( 'no' === $v ) return true;
		return 'yes' !== $v && defined( 'MP_VERSION' ) && version_compare( (string) MP_VERSION, '7.0.0', '>=' );
	}

	/** Una credencial del plugin oficial tal como la guarda (sólo si está activo). */
	private static function official_credential( $key ) {
		if ( ! isset( self::OFFICIAL[ $key ] ) || ! self::official_active() ) return '';
		$v = get_option( self::OFFICIAL[ $key ], '' );
		return is_string( $v ) ? trim( $v ) : '';
	}

	/**
	 * ¿Se usa la cuenta del plugin oficial? Activo y con el access token de SU modo. Las constantes de wp-config.php, si
	 * están, mandan (alguien las puso a propósito para otra cuenta).
	 */
	public static function official() {
		if ( defined( self::CONSTANTS['live_access_token'] ) || defined( self::CONSTANTS['test_access_token'] ) ) return false;
		return '' !== self::official_credential( self::official_live() ? 'live_access_token' : 'test_access_token' );
	}

	/** País de la cuenta del plugin oficial: array( nombre, moneda ) o null. */
	public static function official_site() {
		$s = strtoupper( (string) get_option( self::OFFICIAL_SITE, '' ) );
		return self::SITES[ $s ] ?? null;
	}

	/** ¿El dueño marcó esta instalación (esta dirección) como copia? Entonces no toca Mercado Pago. */
	public static function copy_here() { $c = (string) ( self::settings()['copy_here'] ?? '' ); return '' !== $c && hash_equals( $c, self::site_key() ) && self::site_moved(); }

	public static function live() { return self::official() ? self::official_live() : 'live' === self::settings()['mode']; }
	public static function access_token() { return self::credential( self::live() ? 'live_access_token' : 'test_access_token' ); }
	public static function public_key() { return self::credential( self::live() ? 'live_public_key' : 'test_public_key' ); }
	public static function webhook_secret() { return self::credential( 'webhook_secret' ); }

	/** ¿Renovación automática disponible? Interruptor, módulo y venta automática encendidos, y access token. */
	public static function on() {
		$o = self::settings();
		if ( empty( $o['enabled'] ) || ! class_exists( 'Digitalisimo_Hosting_Provisioning' ) || ! Digitalisimo_Hosting_Provisioning::sale_on() ) return false;
		if ( self::uses_mp() ) return '' !== self::access_token();
		$c = self::charger();
		return $c instanceof Digitalisimo_Hosting_Charger_WC && $c->usable() && self::wc_store_ok();
	}

	/**
	 * ¿Se atiende lo que ya existe (avisos, conciliación, cobros, retención de la suspensión)? Basta el access token: el
	 * interruptor sólo decide si se OFRECE a clientes nuevos; las suscripciones vivas en Mercado Pago siguen cobrando hasta
	 * cancelarlas, así que apagarlo no debe dejar sus cobros sin aplicar (revisión crítica, 7).
	 */
	/**
	 * En modo prueba (con el plugin oficial o con credenciales propias), el alta se ofrece sólo a quien administra la tienda (sus credenciales de prueba
	 * cobran de prueba, pero la renovación de siempre renueva de verdad; revisión final 5, 4). A los clientes, ni botón ni
	 * invitaciones.
	 */
	public static function test_gate() {
		if ( self::uses_mp() ) return ! self::live(); // con o sin el plugin oficial (revisión final 6, 5)
		// Una pasarela: en prueba hasta que el dueño marque «Ya probé esta pasarela» (revisión final 8, 3), y siempre mientras
		// la propia pasarela esté en su modo de prueba (sandbox; revisión final 9).
		$g = substr( (string) self::settings()['charger'], strlen( Digitalisimo_Hosting_Charger_WC::PREFIX ) );
		if ( ( new Digitalisimo_Hosting_Charger_WC( $g ) )->in_sandbox() ) return true;
		$t = self::settings()['wc_tested'] ?? array();
		return ! ( is_array( $t ) && ! empty( $t[ $g ] ) );
	}
	public static function offered_to( $user_id = null ) {
		if ( ! self::on() ) return false;
		if ( ! self::test_gate() ) return true;
		$user_id = null === $user_id ? ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 ) : (int) $user_id;
		if ( ! $user_id ) return false;
		return function_exists( 'user_can' ) ? (bool) user_can( $user_id, 'manage_woocommerce' ) : ( function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ) );
	}
	/** ¿Se invita a los clientes (correos, «gracias», botones del panel)? No en modo prueba del plugin oficial. */
	public static function inviting() { return self::on() && ! self::test_gate(); }

	public static function working() { return class_exists( 'Digitalisimo_Hosting_Provisioning' ) && '' !== self::access_token() && self::site_ok(); }

	/**
	 * La identidad del sitio (dirección): va en la referencia de cada suscripción y se anota al guardar los ajustes. Un clon
	 * (copia del sitio con otra dirección, mismas sales y token) no concilia, no aplica, no reembolsa ni cancela nada hasta
	 * que alguien guarde allí los ajustes a propósito (revisión final, sospechado «sin identidad de sitio»).
	 */
	public static function site_key() { return substr( md5( self::site_ident() ), 0, 6 ); }

	/**
	 * La dirección del sitio sin esquema ni «www.»: host, el puerto si no es el de siempre y la ruta (revisión final 3, R1).
	 * Pasar de http a https o agregar «www» no la cambia; un dominio nuevo, otro puerto o una copia en una subcarpeta del
	 * mismo host («/staging», «/wp») sí, y entonces se pide confirmación escribiéndola.
	 */
	public static function site_ident( $home = null ) {
		if ( null === $home ) { $home = (string) get_option( 'home' ); if ( '' === $home ) $home = (string) get_option( 'siteurl' ); }
		$home = trim( (string) $home );
		$u = parse_url( ( false === strpos( $home, '://' ) ? 'https://' : '' ) . $home );
		$host = strtolower( (string) ( $u['host'] ?? '' ) );
		if ( 0 === strpos( $host, 'www.' ) ) $host = substr( $host, 4 );
		$port = isset( $u['port'] ) && ! in_array( (int) $u['port'], array( 80, 443 ), true ) ? ':' . (int) $u['port'] : '';
		$path = strtolower( rtrim( preg_replace( '#/+#', '/', (string) ( $u['path'] ?? '' ) ), '/' ) );
		return $host . $port . $path;
	}
	/** Compatibilidad: el host con puerto y ruta (lo que se muestra al dueño). */
	public static function site_host() { return self::site_ident(); }

	/** La clave con la que 1.0.41 anotaba el sitio (md5 de la dirección con esquema): se acepta y se migra sola (R4). */
	public static function legacy_key() {
		$home = (string) get_option( 'home' );
		if ( '' === $home ) $home = (string) get_option( 'siteurl' );
		return substr( md5( strtolower( rtrim( $home, '/' ) ) ), 0, 6 );
	}

	/** Las claves que este sitio usó o usa (la de hoy, la de 1.0.41 y las de direcciones confirmadas antes). */
	public static function known_keys() {
		$o = self::settings();
		$k = array( self::site_key(), self::legacy_key() );
		foreach ( (array) ( $o['site_history'] ?? array() ) as $h ) if ( is_string( $h ) && preg_match( '/^[0-9a-f]{6}$/', $h ) ) $k[] = $h;
		return array_values( array_unique( $k ) );
	}

	/** ¿La dirección cambió desde que se guardaron los ajustes (otro dominio, otra carpeta, o un clon)? */
	public static function site_moved() {
		$k = (string) ( self::settings()['site'] ?? '' );
		if ( '' === $k || hash_equals( $k, self::site_key() ) ) return false;
		// La clave de 1.0.41 de ESTA misma dirección: no es una mudanza; se anota la de hoy (R4).
		if ( hash_equals( $k, self::legacy_key() ) ) { $o = get_option( self::OPTION, array() ); if ( is_array( $o ) ) { $o['site_history'] = array_values( array_unique( array_merge( (array) ( $o['site_history'] ?? array() ), array( $k ) ) ) ); $o['site'] = self::site_key(); $o['site_host'] = self::site_ident(); update_option( self::OPTION, $o, false ); } return false; }
		return true;
	}

	/**
	 * Mientras la dirección no se confirme y el servicio tenga una suscripción viva, no se sabe si Mercado Pago ya cobró
	 * (sus avisos llegan a la dirección vieja): no se le manda enlace de pago ni se suspende, y se avisa al dueño.
	 */
	public static function held_by_move( $id ) { return '' !== self::access_token() && self::site_moved() && self::has_live( $id ); }

	/**
	 * Sin access token y con suscripciones vivas (el plugin oficial se desactivó o perdió sus credenciales, se quitó el
	 * token propio, o la instalación se marcó como copia): Mercado Pago sigue cobrando y el sitio no puede saber qué. Se
	 * retiene igual que con la dirección sin confirmar: ni enlace de pago ni suspensión (revisión final 5, 1 y 2).
	 */
	/** ¿Mercado Pago no se puede consultar por las credenciales (no hay token, o un 401 sostenido lo detuvo todo)? */
	public static function mp_blocked() { return '' === self::access_token() || (bool) self::api()->stopped(); }

	/** ¿El periodo que vence en $due es de la suscripción? (Con un alta tardía, el periodo en curso se paga con enlace.) */
	private static function in_sub_period( $sub, $due ) { return is_array( $sub ) && (int) $due >= (int) ( $sub['first_due'] ?? 0 ) - 2 * DAY_IN_SECONDS; }

	public static function held_no_token( $id ) {
		if ( ! self::mp_blocked() || ! self::has_live_mp( $id ) ) return false;
		// Con la dirección sin confirmar o en una copia: se retiene siempre y no se le escribe a nadie (revisión final 7, 3).
		if ( self::site_moved() || self::copy_here() ) return true;
		// Decisión del dueño (30-nov, «más alternativas de pago»): al cliente cuyo cobro ya debió pasar se le ofrece el enlace
		// con todas las formas de pago (no_token_step); lo que todavía no llega a su fecha de cobro sigue retenido.
		self::no_token_step( $id );
		// Sólo los periodos de la suscripción: el de un alta tardía (antes de su primer cobro) sigue el camino de siempre
		// (revisión final 9, A).
		foreach ( self::parts( $id ) as $part => $info ) { $sub = self::sub( $id, $part ); if ( $sub && self::is_mp( $sub ) && in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) && self::in_sub_period( $sub, $info['due'] ) && ! self::fell_back( $id, $part, $info['due'] ) ) return true; }
		return false;
	}
	/** Desde cuándo faltan las credenciales con suscripciones vivas (para conciliar todo al volver). */
	const NO_TOKEN_SINCE = 'digitalisimo_hosting_mp_no_token_since';

	/**
	 * Sin credenciales (y con la dirección confirmada, no en una copia): cada parte cuyo vencimiento ya llegó
	 * se retuvo, cae a pago con enlace en este mismo paso, con todas las formas de pago de la tienda; la gracia cuenta desde
	 * ahí. Lo llaman hold() y pre_send() antes de decidir, así no hay carreras entre revisiones (revisión final 7, 2 y 5).
	 * Si Mercado Pago también cobró, al volver las credenciales ese cobro se reembolsa solo (periodo ya pagado) y se avisa.
	 */
	public static function no_token_step( $id ) {
		if ( ! self::mp_blocked() || self::site_moved() || self::copy_here() || 'cancelled' === self::svc( $id, 'status' ) ) return;
		foreach ( self::parts( $id ) as $part => $info ) {
			$sub = self::sub( $id, $part );
			if ( ! $sub || ! self::is_mp( $sub ) || ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) || ! self::in_sub_period( $sub, $info['due'] ) || self::fell_back( $id, $part, $info['due'] ) ) continue;
			// Al llegar el VENCIMIENTO del servicio (no la fecha de cobro de Mercado Pago, días antes: ahí casi seguro ya cobró
			// y el enlace provocaría un doble pago). Decisión del coordinador con la regla del dueño (revisión final 8).
			if ( time() >= (int) $info['due'] ) self::fallback( $id, $part, '' === self::access_token() ? 'el sitio no tiene credenciales de Mercado Pago para confirmar el cobro' : 'Mercado Pago rechaza el access token (401) y no se puede confirmar el cobro', null, 'unknown' );
		}
	}

	/** ¿Se retienen avisos de pago y suspensión de este servicio (dirección sin confirmar o sin credenciales)? */
	public static function retained( $id ) { return self::held_by_move( $id ) || self::held_no_token( $id ); }

	/** Por qué no hay access token, dicho para el dueño. */
	public static function token_cause() {
		if ( self::copy_here() ) return 'esta instalación está marcada como copia («Esta instalación es una copia»)';
		foreach ( array( 'live_access_token', 'test_access_token' ) as $k ) if ( defined( self::CONSTANTS[ $k ] ) ) return 'la constante ' . self::CONSTANTS[ $k ] . ' de wp-config.php está vacía';
		$saved = '' !== trim( (string) get_option( self::OFFICIAL['live_access_token'], '' ) ) || '' !== trim( (string) get_option( self::OFFICIAL['test_access_token'], '' ) );
		if ( ! self::official_active() && $saved ) return 'el plugin de Mercado Pago se desactivó (sus credenciales siguen guardadas: vuelve a activarlo en Plugins)';
		if ( self::official_active() ) return 'el plugin de Mercado Pago perdió sus credenciales de ' . ( self::official_live() ? 'producción' : 'prueba' ) . ' o cambió de modo (revisa WooCommerce → Ajustes → Pagos → Mercado Pago)';
		return 'no hay access token: se quitó el propio (Digitalisimo → Hosting → Renovación automática) y el plugin de Mercado Pago no está activo';
	}

	/** Correo URGENTE (una vez al día) si hay suscripciones vivas y no hay access token. En una copia marcada, no. */
	public static function token_alert() {
		$since = (int) get_option( self::NO_TOKEN_SINCE );
		// Un 401 sostenido (token rechazado, todo detenido) cuenta igual que no tener token para conciliar todo al corregirlo
		// (revisión final 8, 5).
		if ( '' !== self::access_token() && self::api()->stopped() ) { if ( ! $since && self::mp_subs_alive() ) update_option( self::NO_TOKEN_SINCE, time(), false ); return; }
		if ( '' !== self::access_token() ) {
			// Volvieron las credenciales: se concilia todo sin límite de antigüedad, como tras confirmar la dirección (revisión
			// final 6, 4); mientras tanto los servicios siguen retenidos.
			if ( $since ) { delete_option( self::NO_TOKEN_SINCE ); if ( self::working() ) self::after_confirm(); }
			return;
		}
		if ( self::copy_here() ) return;
		if ( ! $since ) { if ( ! self::mp_subs_alive() ) return; update_option( self::NO_TOKEN_SINCE, $since = time(), false ); }
		if ( time() - (int) get_option( 'digitalisimo_hosting_mp_token_alert' ) < DAY_IN_SECONDS || ! self::mp_subs_alive() ) return;
		update_option( 'digitalisimo_hosting_mp_token_alert', time(), false );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'URGENTE: renovación automática sin credenciales de Mercado Pago', 'Hay renovaciones automáticas vivas, pero el sitio no tiene con qué consultarlas: ' . self::token_cause() . '. Mercado Pago sigue cobrando a esos clientes y el sitio no puede confirmar sus cobros. Por eso, a cada cliente cuya fecha de cobro ya pasó se le ofrece pagar con el enlace y todas las formas de pago de la tienda (tarjeta, OXXO, transferencia, depósito, otras pasarelas), con la gracia de siempre; a los demás no se les escribe hasta su fecha.' . "\n\nQué hacer: devuelve las credenciales cuanto antes. Al volver, los cobros se concilian solos (también los viejos): si Mercado Pago cobró un periodo que el cliente ya pagó por otra vía, se reembolsa solo y te avisamos; si registraste un pago manual mientras tanto, no se reembolsa solo (te avisamos para que decidas). Para sacar ya a un cliente de la renovación automática, en WooCommerce → Servicios de hosting usa «Pasar a pago con enlace (sólo en el sitio)» y cancela su suscripción en tu cuenta de Mercado Pago. " . admin_url( 'admin.php?page=digitalisimo-hosting' ) );
	}

	/** Correo (una vez al día) si hay suscripciones vivas de otro modo (prueba/producción) que el actual: sus cobros no se aplican. */
	public static function mode_alert() {
		if ( '' === self::access_token() || time() - (int) get_option( 'digitalisimo_hosting_mp_mode_alert' ) < DAY_IN_SECONDS ) return;
		$cur = self::live() ? 'live' : 'test';
		$other = array_diff( self::modes_alive(), array( $cur ) );
		if ( ! $other ) return;
		update_option( 'digitalisimo_hosting_mp_mode_alert', time(), false );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'URGENTE: renovaciones automáticas de otro modo de Mercado Pago', 'El modo de Mercado Pago es ahora ' . ( 'live' === $cur ? 'producción' : 'prueba' ) . ', pero hay renovaciones automáticas vivas nacidas en ' . ( 'live' === $cur ? 'prueba' : 'producción' ) . '. Sus cobros no cuadran con el modo actual: no se aplican, y esos servicios no reciben enlace de pago ni se suspenden mientras tanto. Vuelve al modo anterior' . ( self::official() ? ' en el plugin de Mercado Pago' : '' ) . ', o déjalas: en WooCommerce → Servicios de hosting, «Pasar a pago con enlace (sólo en el sitio)» las saca de la renovación automática aquí, y en tu cuenta de Mercado Pago del otro modo las cancelas allá (al volver a ese modo, el sitio también las cancela solo).' );
	}

	/** Correo URGENTE (una vez al día) si hay suscripciones de pasarela vivas y esta instalación no es la que cobra. */
	public static function install_alert() {
		if ( ! self::store_ok() || self::wc_store_ok() || time() - (int) get_option( 'digitalisimo_hosting_mp_install_alert' ) < DAY_IN_SECONDS || ! self::wc_subs_alive() ) return;
		update_option( 'digitalisimo_hosting_mp_install_alert', time(), false );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'URGENTE: la pasarela no está cobrando las renovaciones automáticas', 'Esta instalación cambió de base de datos o de carpeta (¿una copia, un respaldo restaurado o una mudanza de servidor?), así que no cobra con la pasarela las tarjetas guardadas de los clientes. Mientras tanto esos clientes reciben los avisos de siempre con el enlace de pago y se suspenden tras la gracia si no pagan.' . "\n\nSi ésta es la tienda real, márcalo en Digitalisimo → Hosting → Renovación automática («Esta instalación es la que cobra con la pasarela»): " . admin_url( 'admin.php?page=digitalisimo-hosting' ) . "\nSi es una copia, no la marques." );
	}

	/** Los correos de salud de la integración (dirección, credenciales, modo e instalación que cobra). */
	public static function health_alerts() { self::move_alert(); self::token_alert(); self::mode_alert(); self::install_alert(); }

	/** Correo al dueño (una vez al día) si hay suscripciones vivas y la dirección cambió sin confirmarse. */
	public static function move_alert() {
		if ( '' === self::access_token() || ! self::site_moved() || ! self::subs_alive() ) return;
		$last = (int) get_option( 'digitalisimo_hosting_mp_move_alert' );
		if ( time() - $last < DAY_IN_SECONDS ) return;
		update_option( 'digitalisimo_hosting_mp_move_alert', time(), false );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'URGENTE: renovación automática detenida por cambio de dirección', 'La dirección del sitio cambió (' . ( (string) ( self::settings()['site_host'] ?? '' ) ?: 'la anterior' ) . ' → ' . self::site_ident() . ') y hay renovaciones automáticas vivas en Mercado Pago. Mientras no lo confirmes, el sitio no aplica sus cobros, no reembolsa, no cancela y tampoco manda enlaces de pago ni suspende esos servicios.' . "\n\nSI ESTO ES UNA COPIA (staging, pruebas, respaldo): quita aquí el access token de Mercado Pago o marca «Esta instalación es una copia» para que la copia no toque nada ni te siga avisando: " . admin_url( 'admin.php?page=digitalisimo-hosting' ) . " (Renovación automática). NO la confirmes.\n\nSi este es el sitio real: en esa misma pantalla escribe la dirección nueva (" . self::site_ident() . ") en «Confirmar la dirección» y guarda. " . self::OLD_SITE_TEXT );
	}

	/** Lo que se pide hacer con la instalación anterior al confirmar una mudanza (sospechado de la ronda 4). */
	const OLD_SITE_TEXT = 'Esta instalación toma desde ese momento todas las suscripciones (se reescribe su referencia en Mercado Pago y la instalación anterior deja de aplicarlas sola). Aun así, si la instalación anterior sigue encendida, apágala o quita allí las credenciales de Mercado Pago para que no renueve dominios ni mande avisos por su cuenta. Si configuraste el webhook, cambia su URL en Mercado Pago.';

	public static function site_ok() { return ! self::site_moved(); }

	/**
	 * Tras confirmar la dirección: cada servicio con suscripción se concilia (cobros acumulados, también viejos), pero en
	 * segundo plano y con reintentos, nunca dentro del guardado (ronda 4, N2: con Mercado Pago caído cada suscripción
	 * sumaba 20 s y, si fallaba, el cliente ya cobrado recibía «Paga tu renovación»). Mientras su conciliación esté
	 * pendiente, el servicio no recibe enlaces de pago ni se suspende. La marca `confirm_pending` de los ajustes se guarda
	 * junto con la dirección: si el guardado se corta antes de encolar, la revisión de cada hora lo retoma.
	 */
	public static function after_confirm() {
		if ( ! self::working() ) return;
		$P = self::P();
		foreach ( $P::services() as $id ) {
			if ( ! self::subs( $id ) ) continue;
			$c = self::svc( $id, 'mp_confirm' );
			if ( ! is_array( $c ) || empty( $c['t'] ) ) self::set( $id, array( 'mp_confirm' => array( 't' => time(), 'tries' => 0, 'next' => time() ) ) );
			self::enqueue_confirm( $id, 0 );
		}
		$o = get_option( self::OPTION, array() );
		if ( is_array( $o ) && ! empty( $o['confirm_pending'] ) ) { unset( $o['confirm_pending'] ); update_option( self::OPTION, $o, false ); }
	}

	private static function enqueue_confirm( $id, $delay ) {
		$args = array( (int) $id );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK_CONFIRM, $args, Digitalisimo_Hosting_Provisioning::GROUP ) ) return;
			if ( $delay ) as_schedule_single_action( time() + $delay, self::HOOK_CONFIRM, $args, Digitalisimo_Hosting_Provisioning::GROUP );
			else as_enqueue_async_action( self::HOOK_CONFIRM, $args, Digitalisimo_Hosting_Provisioning::GROUP );
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) wp_schedule_single_event( time() + $delay, self::HOOK_CONFIRM, $args );
	}

	/** ¿La conciliación posterior a confirmar la dirección sigue pendiente para este servicio? */
	public static function confirming( $id ) { $c = self::svc( $id, 'mp_confirm' ); return is_array( $c ) && ! empty( $c['t'] ); }

	/**
	 * La conciliación de un servicio tras confirmar la dirección: toma sus suscripciones (reescribe `external_reference`
	 * con la clave de esta dirección: el último sitio confirmado es el único dueño; ronda 4, N1) y aplica todos sus cobros
	 * pendientes, sin límite de antigüedad. Si Mercado Pago no contesta, o una cuota espera a que corra la renovación
	 * anterior, se reintenta más tarde y el servicio sigue retenido: nunca cae a manual por una consulta fallida (N2).
	 * Al terminar, un periodo retenido que no cubre un cobro cae a manual con su enlace y la gracia empieza ahora (R2). Un
	 * servicio dado de baja mientras tanto se concilia también (sus cobros se reembolsan) y se cancela allá (sospechado).
	 */
	public static function run_confirm( $id ) {
		$id = (int) $id;
		if ( ! self::working() || ! self::confirming( $id ) ) return;
		if ( ! self::lock( 'confirm' . $id ) ) return;
		try {
			$c = (array) self::svc( $id, 'mp_confirm' );
			$cancelled = 'cancelled' === self::svc( $id, 'status' );
			$bad = ''; $later = false;
			foreach ( self::subs( $id ) as $part => $sub ) {
				$st = (string) ( $sub['status'] ?? '' );
				$live = in_array( $st, array( 'authorized', 'paused', 'pending' ), true );
				// Las separadas también se concilian (sus cobros se aplican o se reembolsan; revisión final 7, 1).
				if ( ! $live && 'detached' !== $st && ! ( 'canceled' === $st && time() - (int) ( $sub['canceled'] ?? 0 ) < 60 * DAY_IN_SECONDS ) ) continue;
				// Primero los cobros: que Mercado Pago no acepte la referencia nueva no debe dejar cobros sin aplicar (revisión
				// final 5, sospechado). Después se toma la suscripción; un rechazo definitivo (4xx) se avisa y no se reintenta.
				$k = self::reconcile_part( $id, $part, true );
				if ( 'later' === $k ) $later = true;
				// Un cobro que no cuadra no deja la conciliación abierta para siempre: queda anotado como problema (retiene y
				// avisa, con el tope de siempre) y la conciliación termina (revisión final 6, 6).
				elseif ( 'odd' === $k ) self::trouble( $k, $id, $part );
				elseif ( 'ok' !== $k ) { $bad = $k; self::trouble( $k, $id, $part ); continue; }
				else self::trouble( 'ok', $id, $part );
				// Si la conciliación la marcó tomada por otra instalación, no se le pone la referencia de aquí (revisión final 6, 1).
				$now_sub = self::sub( $id, $part );
				if ( $live && 'moved' !== ( $now_sub['status'] ?? '' ) && 'preapproval' === ( $sub['type'] ?? 'preapproval' ) ) {
					$k = self::take_ownership( $id, $part );
					if ( 'api' === $k ) self::ownership_alert( $id, $part );
					elseif ( 'ok' !== $k ) { $bad = $k; self::trouble( $k, $id, $part ); }
				}
			}
			if ( '' !== $bad || $later ) {
				$tries = (int) ( $c['tries'] ?? 0 ) + 1;
				$delay = $later && '' === $bad ? 5 * MINUTE_IN_SECONDS : min( 6 * HOUR_IN_SECONDS, 15 * MINUTE_IN_SECONDS * $tries );
				self::set( $id, array( 'mp_confirm' => array( 't' => (int) $c['t'], 'tries' => $tries, 'next' => time() + $delay ) ) );
				self::enqueue_confirm( $id, $delay );
				return;
			}
			if ( $cancelled ) { if ( self::has_live( $id ) ) self::run_cancel( $id ); }
			else {
				$held = self::svc( $id, 'mp_held' );
				if ( is_array( $held ) ) foreach ( self::parts( $id ) as $part => $info ) {
					if ( empty( $held[ $part ] ) || abs( (int) $held[ $part ] - (int) $info['due'] ) >= 2 * DAY_IN_SECONDS ) continue;
					if ( self::covers( $id, $part, $info['due'] ) && time() < self::charge_date( $info['due'], $info['freq'], self::sub( $id, $part ) ) + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) continue;
					if ( ! self::cycle_paid( $id, $part ) ) self::fallback( $id, $part, 'sus avisos se retuvieron mientras la dirección del sitio estaba sin confirmar' );
				}
			}
			self::set( $id, array( 'mp_held' => array(), 'mp_confirm' => array() ) );
			self::log( $id, 'conciliada tras confirmar la dirección del sitio.' );
		} finally { self::unlock( 'confirm' . $id ); }
	}

	/** Mercado Pago no aceptó cambiar la referencia (4xx): se aplica igual, pero la instalación anterior no se entera. */
	private static function ownership_alert( $id, $part ) {
		$sub = self::sub( $id, $part );
		if ( ! $sub || ! empty( $sub['owner_alerted'] ) ) return;
		$sub['owner_alerted'] = time(); self::save_sub( $id, $part, $sub );
		self::log( $id, 'Mercado Pago no aceptó poner la referencia de esta dirección en la suscripción del ' . $part . '.' );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'revisa la instalación anterior: ' . self::svc( $id, 'domain' ), 'Al confirmar la dirección, Mercado Pago no aceptó cambiar la referencia de la suscripción de ' . self::svc( $id, 'domain' ) . '. Esta instalación aplica sus cobros igual, pero la instalación anterior no puede enterarse de que ya no le toca: si sigue encendida, apágala o quita allí las credenciales de Mercado Pago para que no renueve el dominio dos veces.' );
	}

	/**
	 * Pone en Mercado Pago la referencia de ESTA dirección en la suscripción (PUT external_reference) y guarda la anterior
	 * para seguir aceptando las cuotas que ya la traían. La instalación anterior, si sigue viva, ve una referencia que no
	 * es suya y deja de aplicarla (ronda 4, N1 de fondo).
	 */
	private static function take_ownership( $id, $part, $force = false ) {
		$sub = self::sub( $id, $part );
		$want = self::ref( $id, $part );
		if ( ! $sub || ( ! $force && $want === (string) ( $sub['ref'] ?? '' ) ) ) return 'ok';
		$r = self::api()->update_preapproval( (string) $sub['id'], array( 'external_reference' => $want ), Digitalisimo_Hosting_MercadoPago::idem( 'owner|' . $sub['id'] . '|' . $want ) );
		if ( 'ok' !== $r['kind'] ) {
			// Ya cancelada allá: nada que tomar (la conciliación lo anota).
			if ( 'api' === $r['kind'] ) { $g = self::api()->get_preapproval( (string) $sub['id'] ); if ( 'ok' === $g['kind'] && 'canceled' === ( $g['data']['status'] ?? '' ) ) return 'ok'; }
			return $r['kind'];
		}
		$old = array_values( array_diff( array_unique( array_filter( array_merge( (array) ( $sub['old_refs'] ?? array() ), array( (string) ( $sub['ref'] ?? '' ) ) ) ) ), array( $want ) ) );
		$sub['old_refs'] = array_slice( $old, -10 ); $sub['ref'] = $want;
		self::save_sub( $id, $part, $sub );
		return 'ok';
	}

	public static function api() { return Digitalisimo_Hosting_MercadoPago::from_settings(); }

	/**
	 * El cobrador elegido: Mercado Pago Suscripciones (de fábrica), Pagos automáticos de Mercado Pago (sólo con su constante)
	 * o cualquier pasarela de WooCommerce con cobro recurrente («wc:{pasarela}»). Mercado Pago es uno más (decisión del dueño
	 * del 2026-11-30). El filtro `digitalisimo_hosting_charger` deja enchufar otro adaptador.
	 */
	public static function charger( $type = '' ) {
		$type = '' !== $type ? $type : (string) self::settings()['charger'];
		$c = null;
		if ( 0 === strpos( $type, Digitalisimo_Hosting_Charger_WC::PREFIX ) ) $c = new Digitalisimo_Hosting_Charger_WC( substr( $type, strlen( Digitalisimo_Hosting_Charger_WC::PREFIX ) ) );
		elseif ( 'automatic' === $type && Digitalisimo_Hosting_Charger_Automatic::usable() ) $c = new Digitalisimo_Hosting_Charger_Automatic( self::api() );
		if ( function_exists( 'apply_filters' ) ) { $f = apply_filters( 'digitalisimo_hosting_charger', $c, $type ); if ( $f instanceof Digitalisimo_Hosting_Charger ) $c = $f; }
		return $c ? $c : new Digitalisimo_Hosting_Charger_Preapproval( self::api() );
	}

	/** El cobrador de una suscripción ya dada de alta (el suyo, aunque después se elija otro). */
	public static function charger_for( $sub ) {
		$sub = is_array( $sub ) ? $sub : array();
		if ( 'wc' === ( $sub['type'] ?? '' ) ) return self::charger( Digitalisimo_Hosting_Charger_WC::PREFIX . (string) ( $sub['gateway'] ?? '' ) );
		return self::charger( (string) ( $sub['type'] ?? '' ) );
	}

	/** Los cobradores que se pueden elegir: id => nombre. */
	public static function chargers() {
		$out = array( 'preapproval' => 'Mercado Pago · Suscripciones (no requiere permiso)' );
		if ( Digitalisimo_Hosting_Charger_Automatic::usable() ) $out['automatic'] = 'Mercado Pago · Pagos automáticos (requiere la autorización comercial)';
		foreach ( Digitalisimo_Hosting_Charger_WC::available() as $gid => $title ) $out[ Digitalisimo_Hosting_Charger_WC::PREFIX . $gid ] = $title . ' · tarjeta guardada (cobro recurrente de WooCommerce)';
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'digitalisimo_hosting_chargers', $out ) : $out;
	}

	/** ¿El cobrador elegido es de Mercado Pago? */
	public static function uses_mp() { return in_array( (string) self::settings()['charger'], array( 'preapproval', 'automatic', '' ), true ) || ! isset( self::chargers()[ (string) self::settings()['charger'] ] ); }

	/** ¿La tienda puede disparar cobros aquí? (Dirección confirmada y no una copia: una copia cobraría tarjetas reales.) */
	public static function store_ok() { return self::site_ok() && ! self::copy_here(); }

	/** ¿Es una suscripción de Mercado Pago? (Las de una pasarela de WooCommerce no dependen de sus credenciales.) */
	public static function is_mp( $sub ) { return is_array( $sub ) && 'wc' !== ( $sub['type'] ?? '' ); }

	public static function currency() { return class_exists( 'Digitalisimo_Hosting_Pricing' ) ? Digitalisimo_Hosting_Pricing::currency() : strtoupper( (string) get_option( 'woocommerce_currency', 'MXN' ) ); }

	/** Días antes del vencimiento en que se cobra: el mensual, los suyos (3); los demás, 12. */
	public static function days_before( $freq ) {
		$o = self::settings();
		$d = 1 === (int) $freq ? (int) $o['days_before_monthly'] : (int) $o['days_before'];
		return max( 1, min( 1 === (int) $freq ? 20 : 60, $d ) );
	}

	public static function account_url() {
		if ( function_exists( 'wc_get_account_endpoint_url' ) ) return (string) wc_get_account_endpoint_url( self::ENDPOINT );
		return ( function_exists( 'home_url' ) ? home_url( '/mi-cuenta/' ) : 'https://tienda.test/mi-cuenta/' ) . self::ENDPOINT . '/';
	}

	// ── El servicio: sus partes, montos y suscripciones ─────────────────────────────────────────────────────────

	private static function P() { return 'Digitalisimo_Hosting_Provisioning'; }
	private static function svc( $id, $k ) { $P = self::P(); return $P::svc( $id, $k ); }
	private static function set( $id, array $v ) { $P = self::P(); $P::svc_set( $id, $v ); }
	private static function log( $id, $t ) { $P = self::P(); $P::svc_log( $id, 'Renovación automática: ' . $t ); }

	public static function billing( $id ) { return 'auto' === self::svc( $id, 'billing' ) ? 'auto' : 'manual'; }
	public static function subs( $id ) { $s = self::svc( $id, 'mp_subs' ); return is_array( $s ) ? $s : array(); }
	public static function sub( $id, $part ) { $s = self::subs( $id ); return isset( $s[ $part ] ) && is_array( $s[ $part ] ) ? $s[ $part ] : null; }
	private static function save_sub( $id, $part, array $sub ) { $s = self::subs( $id ); $s[ $part ] = $sub; self::set( $id, array( 'mp_subs' => $s ) ); self::mark_ever(); }
	/** Hubo alguna suscripción en este sitio (sólo se escribe una vez y nunca se borra: no depende del índice). */
	const EVER = 'digitalisimo_hosting_mp_ever';
	private static function mark_ever() { if ( ! get_option( self::EVER ) ) update_option( self::EVER, time(), true ); }
	public static function ref( $id, $part ) { return 'dhs-' . self::site_key() . '-' . (int) $id . '-' . $part; }

	/** La variación anual del mismo plan (mismo producto variable y mismo paquete), o 0. */
	public static function annual_sibling( $pid ) {
		$Pr = 'Digitalisimo_Hosting_Products';
		if ( 12 === $Pr::period( $pid ) ) return (int) $pid;
		$parent = $Pr::parent_of( $pid );
		$p = $parent && function_exists( 'wc_get_product' ) ? wc_get_product( $parent ) : null;
		if ( ! $p || ! method_exists( $p, 'get_children' ) ) return 0;
		foreach ( (array) $p->get_children() as $child ) if ( 12 === $Pr::period( $child ) && $Pr::plan( $child ) === $Pr::plan( $pid ) && 'hosting' === $Pr::kind( $child ) ) return (int) $child;
		return 0;
	}

	/**
	 * Lo que se cobra solo, por parte: `main` (el hosting y, si vence el mismo día y es anual, el dominio; o el dominio de un
	 * servicio que es sólo dominio) y `domain` (el dominio cuando vence en otra fecha o el hosting no es anual).
	 * Cada parte: due (vencimiento que paga), freq (meses), products (clave => id), hosting, domain, blocked (motivo).
	 */
	public static function parts( $id ) {
		$P = self::P(); $Pr = 'Digitalisimo_Hosting_Products';
		$out = array();
		$hosting = $P::has_hosting( $id );
		$expires = (int) self::svc( $id, 'expires' );
		$dp = (int) self::svc( $id, 'domain_product' );
		$dd = $P::domain_due( $id );
		$domain_ok = $dp && $dd && ! self::svc( $id, 'transfer_pending' );
		if ( $hosting ) {
			$hp = (int) self::svc( $id, 'hosting_product' );
			if ( ! $hp ) return array();
			$months = $Pr::period( $hp ) ? $Pr::period( $hp ) : $P::service_period( $id );
			$use = $hp; $freq = $months; $blocked = '';
			if ( $months > 12 && 'annual' === self::settings()['long_periods'] ) {
				$use = self::annual_sibling( $hp ); $freq = 12;
				if ( ! $use ) { $use = $hp; $blocked = 'Este plan no tiene variación anual: por ahora se renueva con enlace de pago.'; }
			}
			$with_domain = $domain_ok && 12 === $freq && abs( $dd - $expires ) < 2 * DAY_IN_SECONDS;
			$out['main'] = array( 'due' => $expires, 'freq' => $freq, 'products' => array( 'hosting_product' => $use ) + ( $with_domain ? array( 'domain_product' => $dp ) : array() ), 'hosting' => true, 'domain' => $with_domain, 'blocked' => $blocked );
			if ( $domain_ok && ! $with_domain ) $out['domain'] = array( 'due' => $dd, 'freq' => 12, 'products' => array( 'domain_product' => $dp ), 'hosting' => false, 'domain' => true, 'blocked' => '' );
		} elseif ( $domain_ok ) {
			$out['main'] = array( 'due' => $dd, 'freq' => 12, 'products' => array( 'domain_product' => $dp ), 'hosting' => false, 'domain' => true, 'blocked' => '' );
		}
		return $out;
	}

	/** El vencimiento siguiente de una parte, como lo calcula la renovación (el hosting conserva su día de cobro). */
	private static function next_due( $id, $due, array $info ) {
		$P = self::P();
		if ( $info['hosting'] && method_exists( $P, 'billing_day' ) ) return $P::add_months( $due, $info['freq'], $P::billing_day( $id ) );
		return $P::add_months( $due, $info['freq'] );
	}

	public static function part_label( $id, array $info ) {
		$P = self::P();
		if ( $info['hosting'] ) return 'hosting ' . strtolower( Digitalisimo_Hosting_Products::period_label( $info['freq'] ) ) . ( $info['domain'] ? ' y dominio por un año' : '' );
		return 'dominio por un año';
	}

	/** El precio de renovación de un dominio, SIN IVA: el que pone el monitor de costos (meta propia) o null. */
	public static function renewal_unit( $pid ) {
		if ( method_exists( 'Digitalisimo_Hosting_Products', 'renewal_charge' ) ) return Digitalisimo_Hosting_Products::renewal_charge( $pid );
		foreach ( array_unique( array_filter( array( (int) $pid, Digitalisimo_Hosting_Products::parent_of( $pid ) ) ) ) as $p ) {
			$v = get_post_meta( (int) $p, '_digitalisimo_precio_renovacion', true );
			if ( is_scalar( $v ) && preg_match( '/^\d+(\.\d{1,4})?$/', trim( (string) $v ) ) && (float) $v >= 50 && (float) $v <= 100000 ) return round( (float) $v, 2 );
		}
		return null;
	}

	/** Lo que cobra cada línea, SIN IVA: el dominio a su precio de renovación; el resto, al precio de hoy del producto. */
	private static function line_base( $key, $pid ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $pid ) : null;
		if ( ! $product ) return null;
		if ( 'domain_product' === $key ) { $r = self::renewal_unit( $pid ); if ( null !== $r ) return (float) $r; }
		// La tarifa normal, no la de una oferta del momento (la renovación no hereda promociones).
		$price = (float) ( method_exists( $product, 'get_regular_price' ) && '' !== (string) $product->get_regular_price() ? $product->get_regular_price() : $product->get_price() );
		if ( 'yes' === get_option( 'woocommerce_prices_include_tax' ) && function_exists( 'wc_get_price_excluding_tax' ) ) $price = (float) wc_get_price_excluding_tax( $product );
		return round( $price, 2 );
	}

	/** El IVA de una línea para la dirección de facturación del cliente (las reglas de impuestos de WooCommerce). */
	private static function line_tax( $id, $pid, $base ) {
		if ( 'yes' !== get_option( 'woocommerce_calc_taxes' ) || ! class_exists( 'WC_Tax' ) ) return 0.0;
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $pid ) : null;
		if ( $product && method_exists( $product, 'get_tax_status' ) && 'taxable' !== $product->get_tax_status() ) return 0.0;
		$orig = function_exists( 'wc_get_order' ) ? wc_get_order( (int) self::svc( $id, 'order' ) ) : null;
		$loc = array( 'country' => '', 'state' => '', 'postcode' => '', 'city' => '' );
		if ( 'base' === get_option( 'woocommerce_tax_based_on' ) || ! $orig ) {
			$base_loc = explode( ':', (string) get_option( 'woocommerce_default_country', 'MX' ) );
			$loc['country'] = $base_loc[0]; $loc['state'] = $base_loc[1] ?? '';
		} else {
			foreach ( array_keys( $loc ) as $k ) $loc[ $k ] = (string) $orig->{'get_billing_' . $k}();
		}
		$rates = WC_Tax::find_rates( $loc + array( 'tax_class' => $product && method_exists( $product, 'get_tax_class' ) ? (string) $product->get_tax_class() : '' ) );
		return round( (float) array_sum( (array) WC_Tax::calc_tax( (float) $base, (array) $rates, false ) ), 2 );
	}

	/** Las líneas de una parte: clave => array( pid, base, tax ). null si falta un producto. */
	private static function lines( $id, array $info ) {
		$out = array();
		foreach ( $info['products'] as $key => $pid ) {
			$base = self::line_base( $key, $pid );
			if ( null === $base ) return null;
			$out[ $key ] = array( 'pid' => (int) $pid, 'base' => $base, 'tax' => self::line_tax( $id, $pid, $base ) );
		}
		return $out;
	}

	/**
	 * El monto CON IVA que se cobra solo por una parte: la tarifa de renovación vigente (decisión del dueño del 2026-11-29),
	 * el dominio a su precio de renovación (el monitor lo mantiene sobre el costo más la utilidad: nunca con pérdida).
	 */
	public static function estimate( $id, $part ) {
		$parts = self::parts( $id );
		if ( empty( $parts[ $part ] ) ) return null;
		$lines = self::lines( $id, $parts[ $part ] );
		if ( null === $lines ) return null;
		$t = 0.0;
		foreach ( $lines as $l ) $t += $l['base'] + $l['tax'];
		return round( $t, 2 );
	}

	/**
	 * La fecha de cobro de un periodo: los días de anticipación con los que se dio de alta la suscripción (Mercado Pago
	 * sigue esa fecha aunque después cambie el ajuste; revisión crítica, 6) o, sin suscripción, los del ajuste.
	 */
	public static function charge_date( $due, $freq, $sub = null ) {
		$days = is_array( $sub ) && ! empty( $sub['days'] ) ? (int) $sub['days'] : self::days_before( $freq );
		return (int) $due - $days * DAY_IN_SECONDS;
	}

	/** ¿El periodo que vence en $due lo cobra la renovación automática? (Si cayó a manual, ya no.) */
	public static function covers( $id, $part, $due ) {
		if ( 'auto' !== self::billing( $id ) ) return false;
		$sub = self::sub( $id, $part );
		// Las de Mercado Pago dependen de sus credenciales; las de una pasarela, de que ESTA instalación sea la que cobra.
		if ( self::is_mp( $sub ) ? ! self::working() : ! self::wc_store_ok() ) return false;
		if ( ! $sub || 'authorized' !== ( $sub['status'] ?? '' ) ) return false;
		if ( (int) $due < (int) ( $sub['first_due'] ?? 0 ) - 2 * DAY_IN_SECONDS ) return false;
		return ! self::fell_back( $id, $part, $due );
	}

	/** La caída a manual de una parte (cada parte la suya; revisión crítica, 4): array( cycle, at ) o null. */
	/** Los reintentos en curso por parte: array( parte => array( apid, t ) ) (los de antes, de una sola parte, también). */
	public static function retries( $id ) {
		$r = self::svc( $id, 'mp_retry' );
		if ( ! is_array( $r ) ) return array();
		if ( isset( $r['apid'] ) ) return array( (string) ( $r['part'] ?? 'main' ) => $r );
		return $r;
	}
	private static function clear_retry( $id, $part ) { $r = self::retries( $id ); if ( isset( $r[ $part ] ) ) { unset( $r[ $part ] ); self::set( $id, array( 'mp_retry' => $r ) ); } }

	public static function fallback_of( $id, $part ) {
		$fb = self::svc( $id, 'mp_fallback' );
		return is_array( $fb ) && isset( $fb[ $part ] ) && is_array( $fb[ $part ] ) ? $fb[ $part ] : null;
	}

	private static function fell_back( $id, $part, $due ) {
		$fb = self::fallback_of( $id, $part );
		return $fb && abs( (int) ( $fb['cycle'] ?? 0 ) - (int) $due ) < 2 * DAY_IN_SECONDS;
	}

	/** Servicio y parte de una suscripción de Mercado Pago (del índice), o null. */
	public static function locate( $sub_id ) {
		$P = self::P();
		$i = get_option( self::INDEX, array() );
		$row = is_array( $i ) && isset( $i[ (string) $sub_id ] ) ? (array) $i[ (string) $sub_id ] : null;
		if ( $row ) {
			$sub = $P::is_service( (int) $row[0] ) ? self::sub( (int) $row[0], (string) $row[1] ) : null;
			if ( $sub && (string) ( $sub['id'] ?? '' ) === (string) $sub_id ) return array( (int) $row[0], (string) $row[1] );
		}
		// El índice es sólo un atajo: la verdad está en cada servicio. Si falta (carrera entre dos altas, opción borrada o
		// restaurada), se busca en los servicios y se repone (revisión final, A1).
		if ( '' === (string) $sub_id ) return null;
		foreach ( $P::services() as $sid ) foreach ( self::subs( $sid ) as $part => $sub ) {
			if ( (string) ( $sub['id'] ?? '' ) !== (string) $sub_id ) continue;
			self::index( $sub_id, $sid, $part );
			return array( (int) $sid, (string) $part );
		}
		return null;
	}
	private static function index( $sub_id, $id, $part ) { $i = get_option( self::INDEX, array() ); $i = is_array( $i ) ? $i : array(); $i[ (string) $sub_id ] = array( (int) $id, (string) $part ); update_option( self::INDEX, $i, false ); }

	// ── Alta, cambio de tarjeta y cancelación (Mi cuenta o el panel) ────────────────────────────────────────────

	/** Lo que se le dice al cliente de un error de Mercado Pago: nunca detalles internos (token, configuración). */
	private static function customer_text( array $r ) {
		if ( in_array( $r['kind'] ?? '', array( 'auth', 'config' ), true ) ) return 'La renovación automática no está disponible por ahora; ya avisamos al equipo. Puedes seguir pagando con el enlace.';
		if ( 'net' === ( $r['kind'] ?? '' ) ) return 'Mercado Pago no respondió; inténtalo en unos minutos.';
		return ( self::uses_mp() ? 'Mercado Pago no aceptó la tarjeta: ' : 'No se pudo usar la tarjeta: ' ) . (string) ( $r['message'] ?? '' );
	}

	private static function err( $message, $status = 400 ) { return array( 'ok' => false, 'message' => $message, 'status' => $status ); }

	/** Marca y últimos cuatro dígitos del token (para mostrar); nunca el número ni el token. */
	private static function card_info( $token, $brand ) {
		$card = array( 'brand' => substr( sanitize_key( (string) $brand ), 0, 20 ), 'last4' => '', 'exp' => '' );
		$r = self::api()->get_card_token( $token );
		if ( 'ok' === $r['kind'] ) {
			$d = (array) $r['data'];
			$card['last4'] = preg_match( '/^\d{4}$/', (string) ( $d['last_four_digits'] ?? '' ) ) ? (string) $d['last_four_digits'] : '';
			if ( ! empty( $d['expiration_month'] ) && ! empty( $d['expiration_year'] ) ) $card['exp'] = sprintf( '%02d/%d', (int) $d['expiration_month'], (int) $d['expiration_year'] );
		}
		return $card;
	}

	/** Marca, últimos 4 y vencimiento de una tarjeta guardada en una pasarela de WooCommerce. */
	private static function wc_card( $gateway, $user, $token ) {
		$t = ( new Digitalisimo_Hosting_Charger_WC( $gateway ) )->tokens_of( $user )[ absint( $token ) ] ?? null;
		return array( 'brand' => $t ? substr( (string) $t['brand'], 0, 20 ) : '', 'last4' => $t ? (string) $t['last4'] : '', 'exp' => $t ? (string) $t['exp'] : '' );
	}

	public static function card_text( $id ) {
		$c = self::svc( $id, 'mp_card' );
		if ( ! is_array( $c ) ) return 'tu tarjeta';
		$brands = array( 'visa' => 'Visa', 'master' => 'Mastercard', 'amex' => 'American Express', 'debvisa' => 'Visa débito', 'debmaster' => 'Mastercard débito' );
		$b = $brands[ $c['brand'] ?? '' ] ?? 'tarjeta';
		return $b . ( ! empty( $c['last4'] ) ? ' •••• ' . $c['last4'] : '' );
	}

	/**
	 * Activa la renovación automática: una suscripción por parte, cada una con su token de tarjeta de un solo uso
	 * ($tokens: parte => token). La primera fecha de cobro es la del periodo que viene; si ya no cabe (faltan menos días
	 * que los de anticipación), ese periodo se paga con el enlace y la automática empieza con el siguiente.
	 */
	public static function activate( $id, array $tokens, $brand = '' ) {
		$P = self::P();
		if ( ! self::on() ) return self::err( 'La renovación automática no está disponible por ahora.', 503 );
		if ( ! $P::is_service( $id ) || ! in_array( (string) self::svc( $id, 'status' ), array( 'active', 'suspended' ), true ) ) return self::err( 'Este servicio no se puede renovar automáticamente.' );
		$parts = self::parts( $id );
		if ( ! $parts ) return self::err( 'Este servicio no tiene nada que renovar automáticamente.' );
		// Una sola alta a la vez por servicio (doble clic, dos pestañas; revisión crítica, 1).
		if ( ! self::lock( 'svc' . (int) $id ) ) return self::err( 'Ya estamos activando la renovación automática de este servicio. Espera un momento.', 409 );
		try { return self::activate_locked( $id, $parts, $tokens, $brand ); } finally { self::unlock( 'svc' . (int) $id ); }
	}

	private static function lock( $key ) {
		$name = 'dh_mp_lock_' . $key;
		$t = get_option( $name );
		if ( $t && time() - (int) $t < 2 * MINUTE_IN_SECONDS ) return false;
		if ( $t ) delete_option( $name );
		return (bool) add_option( $name, time(), '', 'no' );
	}
	private static function unlock( $key ) { delete_option( 'dh_mp_lock_' . $key ); }

	/**
	 * Lo que ya exista en Mercado Pago con la referencia de esa parte (una respuesta que se perdió dejó creada la
	 * suscripción): una autorizada se adopta; las demás se cancelan. null si no se pudo consultar (entonces no se crea otra).
	 */
	private static function remote_existing( $id, $part ) {
		$r = self::api()->search_preapprovals( self::ref( $id, $part ) );
		if ( 'ok' !== $r['kind'] ) return null;
		$found = array( 'adopt' => null );
		foreach ( (array) ( $r['data']['results'] ?? array() ) as $d ) {
			if ( ! is_array( $d ) || empty( $d['id'] ) || self::ref( $id, $part ) !== ( $d['external_reference'] ?? '' ) ) continue;
			if ( 'authorized' === ( $d['status'] ?? '' ) && ! $found['adopt'] ) { $found['adopt'] = $d; continue; }
			if ( in_array( (string) ( $d['status'] ?? '' ), array( 'authorized', 'pending', 'paused' ), true ) ) ( new Digitalisimo_Hosting_Charger_Preapproval( self::api() ) )->cancel( array( 'id' => (string) $d['id'] ) );
		}
		return $found;
	}

	private static function activate_locked( $id, array $parts, array $tokens, $brand ) {
		$P = self::P();
		$charger = self::charger();
		$subs = self::subs( $id ); $done = array(); $errors = array(); $card = null;
		foreach ( $parts as $part => $info ) {
			if ( ! empty( $subs[ $part ] ) && 'authorized' === ( $subs[ $part ]['status'] ?? '' ) ) continue;
			if ( '' !== $info['blocked'] ) { $errors[ $part ] = $info['blocked']; continue; }
			// Una separada «sólo en el sitio» que todavía no se pudo cancelar: se intenta y, si no, queda en la lista de
			// reemplazadas para cancelarla en cuanto se pueda (no se pisa sin rastro; revisión final 7, sospechado).
			if ( ! empty( $subs[ $part ] ) && 'detached' === ( $subs[ $part ]['status'] ?? '' ) ) {
				$c = self::charger_for( $subs[ $part ] )->cancel( $subs[ $part ] );
				if ( 'ok' !== $c['kind'] ) { $ret = self::svc( $id, 'mp_retired' ); $ret = is_array( $ret ) ? $ret : array(); $ret[] = $subs[ $part ]; self::set( $id, array( 'mp_retired' => $ret ) ); }
				$subs[ $part ]['status'] = 'canceled';
			}
			// Una suscripción nuestra que no quedó autorizada (pendiente, pausada) se cancela antes de crear otra.
			if ( ! empty( $subs[ $part ] ) && in_array( (string) ( $subs[ $part ]['status'] ?? '' ), array( 'pending', 'paused' ), true ) ) {
				$c = self::charger_for( $subs[ $part ] )->cancel( $subs[ $part ] );
				if ( 'ok' !== $c['kind'] ) { $errors[ $part ] = 'No se pudo cancelar la suscripción anterior: ' . $c['message']; continue; }
				$subs[ $part ]['status'] = 'canceled';
			}
			$token = (string) ( $tokens[ $part ] ?? '' );
			if ( ! Digitalisimo_Hosting_MercadoPago::valid_id( $token ) ) { $errors[ $part ] = 'Falta la tarjeta para el ' . self::part_label( $id, $info ) . '.'; continue; }
			$amount = self::estimate( $id, $part );
			if ( null === $amount || $amount <= 0 ) { $errors[ $part ] = 'No se pudo calcular el monto del ' . self::part_label( $id, $info ) . '.'; continue; }
			if ( null === $card ) $card = $charger instanceof Digitalisimo_Hosting_Charger_WC ? self::wc_card( $charger->gateway(), (int) self::svc( $id, 'customer' ), $token ) : self::card_info( $token, $brand );
			$first = (int) $info['due']; $now_manual = false;
			// El primer cobro siempre en el futuro (un servicio vencido hace más de un periodo salta los que hagan falta).
			for ( $guard = 0; self::charge_date( $first, $info['freq'] ) < time() + HOUR_IN_SECONDS && $guard < 120; $guard++ ) { $first = self::next_due( $id, $first, $info ); $now_manual = true; }
			$start = self::charge_date( $first, $info['freq'] );
			$plan = array( 'reason' => 'DIGITALÍSIMO ' . ucfirst( self::part_label( $id, $info ) ) . ' – ' . self::svc( $id, 'domain' ), 'ref' => self::ref( $id, $part ), 'email' => (string) self::svc( $id, 'email' ), 'back_url' => self::account_url(), 'freq' => (int) $info['freq'], 'amount' => $amount, 'currency' => self::currency(), 'start' => $start, 'end' => $P::add_months( $start, 120 ), 'user' => (int) self::svc( $id, 'customer' ) );
			$r = null;
			if ( 'preapproval' === $charger->id() ) {
				$ex = self::remote_existing( $id, $part );
				if ( null === $ex ) { $errors[ $part ] = 'No pudimos comprobar con Mercado Pago si ya existe la suscripción; inténtalo en unos minutos.'; continue; }
				if ( $ex['adopt'] ) {
					$d = $ex['adopt'];
					$r = array( 'kind' => 'ok', 'message' => '', 'sub' => array( 'type' => 'preapproval', 'id' => (string) $d['id'], 'status' => 'authorized', 'collector' => (string) ( $d['collector_id'] ?? '' ), 'next' => ! empty( $d['next_payment_date'] ) ? (int) strtotime( (string) $d['next_payment_date'] ) : $start ) );
					$amount = isset( $d['auto_recurring']['transaction_amount'] ) ? round( (float) $d['auto_recurring']['transaction_amount'], 2 ) : $amount;
					// La tarjeta que el cliente acaba de escribir es la que debe cobrar (no la del intento anterior).
					$cc = $charger->change_card( $r['sub'], $token );
					if ( 'ok' !== $cc['kind'] ) {
						// No se pudo poner la tarjeta nueva: la suscripción del intento perdido no queda viva sin que el cliente la
						// vea; se cancela (o se avisa al dueño para cancelarla) y se le pide intentar otra vez (revisión final 2, N9).
						$kill = $charger->cancel( $r['sub'] );
						if ( 'ok' !== $kill['kind'] ) $P::alert_admin( 'cancela a mano una suscripción de ' . self::svc( $id, 'domain' ), 'Al activar la renovación automática de ' . self::svc( $id, 'domain' ) . ' se encontró la suscripción ' . $r['sub']['id'] . ' de un intento anterior, pero no se le pudo poner la tarjeta nueva ni cancelarla. Cancélala en tu cuenta de Mercado Pago (Suscripciones) para que no cobre sin que el cliente la vea.' );
						else self::log( $id, 'se canceló la suscripción ' . $r['sub']['id'] . ' de un intento anterior (no aceptó la tarjeta nueva).' );
						$errors[ $part ] = self::customer_text( $cc ) . ' Inténtalo otra vez.'; $r = null; continue;
					}
					self::log( $id, 'se adoptó la suscripción que Mercado Pago ya tenía creada para el ' . self::part_label( $id, $info ) . ' (una respuesta anterior se perdió).' );
				}
			}
			if ( null === $r ) $r = $charger->enroll( $plan, $token );
			if ( 'ok' !== $r['kind'] ) { $errors[ $part ] = self::customer_text( $r ); self::enroll_alert( $id, $r ); continue; }
			$sub = $r['sub'] + array( 'ref' => $plan['ref'], 'mode' => 'wc' === ( $r['sub']['type'] ?? '' ) ? '' : ( self::live() ? 'live' : 'test' ), 'user' => (int) self::svc( $id, 'customer' ), 'part' => $part, 'amount' => $amount, 'currency' => self::currency(), 'freq' => (int) $info['freq'], 'days' => self::days_before( $info['freq'] ), 'first_due' => $first, 'start' => $start, 'created' => time(), 'mp_status' => (string) $r['sub']['status'] );
			$sub['status'] = 'authorized' === $r['sub']['status'] ? 'authorized' : (string) $r['sub']['status'];
			$subs[ $part ] = $sub;
			self::index( $sub['id'], $id, $part );
			if ( 'authorized' !== $sub['status'] ) { $errors[ $part ] = 'Mercado Pago dejó la suscripción en «' . $sub['status'] . '»: no se cobrará hasta que la autorice.'; continue; }
			$done[ $part ] = array( 'first_due' => $first, 'start' => $start, 'amount' => $amount, 'manual_now' => $now_manual );
		}
		self::set( $id, array( 'mp_subs' => $subs ) );
		if ( $subs ) self::mark_ever();
		if ( $done ) {
			// Sólo se limpia lo de las partes que se activaron (la otra conserva su caída a manual o su reintento).
			$fb = self::svc( $id, 'mp_fallback' ); $fb = is_array( $fb ) ? $fb : array();
			$rt = self::retries( $id );
			foreach ( array_keys( $done ) as $dp ) unset( $fb[ $dp ], $rt[ $dp ] );
			self::set( $id, array( 'billing' => 'auto', 'mp_card' => $card ? $card : self::svc( $id, 'mp_card' ), 'mp_fallback' => $fb, 'mp_retry' => $rt ) );
			$lines = array();
			foreach ( $done as $part => $d ) $lines[] = ucfirst( self::part_label( $id, $parts[ $part ] ) ) . ': ' . self::money( $d['amount'] ) . ' el ' . self::date( $d['start'] ) . ( $d['manual_now'] ? ' (el periodo que vence el ' . self::date( $parts[ $part ]['due'] ) . ' se paga con el enlace del aviso)' : '' );
			self::log( $id, 'activada con ' . self::card_text( $id ) . '. ' . implode( '; ', $lines ) . '.' );
			self::mail( $id, 'Renovación automática activada: ' . self::svc( $id, 'domain' ), array( 'Activaste la renovación automática de ' . self::svc( $id, 'domain' ) . ' con ' . self::card_text( $id ) . '.', 'Próximos cargos: ' . implode( '; ', $lines ) . '.', 'Te avisaremos antes de cada cargo. Puedes cambiar la tarjeta, volver a pagar con enlace (OXXO, transferencia, tarjeta) o cancelar cuando quieras en Mi cuenta → Mis servicios.' ), array( 'Mis servicios', self::account_url() ) );
		}
		$msg = $done ? 'Listo: la renovación automática quedó activa.' : 'No se activó la renovación automática.';
		if ( $errors ) $msg .= ' ' . implode( ' ', $errors );
		return array( 'ok' => (bool) $done, 'message' => $msg, 'done' => $done, 'errors' => $errors, 'status' => $done ? 200 : 400 );
	}

	/**
	 * Mercado Pago no dejó dar de alta una suscripción: el dueño se entera con el motivo (una vez al día por motivo). Así,
	 * si la cuenta no pudiera usar Suscripciones, lo sabe en la primera alta y no por un cliente.
	 */
	private static function enroll_alert( $id, array $r ) {
		if ( ! in_array( $r['kind'] ?? '', array( 'api', 'auth', 'config', 'data' ), true ) ) return;
		$h = substr( md5( ( $r['kind'] ?? '' ) . '|' . (int) ( $r['code'] ?? 0 ) . '|' . ( $r['message'] ?? '' ) ), 0, 12 );
		$seen = get_option( 'digitalisimo_hosting_mp_enroll_alerts', array() );
		$seen = is_array( $seen ) && ( $seen['day'] ?? '' ) === gmdate( 'Y-m-d' ) ? $seen : array( 'day' => gmdate( 'Y-m-d' ), 'h' => array() );
		if ( in_array( $h, (array) $seen['h'], true ) || count( (array) $seen['h'] ) >= 20 ) return;
		$seen['h'][] = $h; update_option( 'digitalisimo_hosting_mp_enroll_alerts', $seen, false );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'Mercado Pago no aceptó una renovación automática: ' . self::svc( $id, 'domain' ), 'Al activar la renovación automática de ' . self::svc( $id, 'domain' ) . ', Mercado Pago respondió: ' . (string) ( $r['message'] ?? '' ) . "\n\nSi es un problema de la tarjeta, el cliente puede intentar con otra. Si dice que la cuenta o la aplicación no tienen permiso para Suscripciones, revisa en tu cuenta de Mercado Pago (Tus integraciones) que la aplicación del plugin pueda usar Suscripciones. Mientras tanto el cliente sigue pagando con el enlace." );
	}

	/** Cambia la tarjeta de cada suscripción activa (un token por parte). */
	public static function change_card( $id, array $tokens, $brand = '' ) {
		if ( ! self::working() && ! ( self::only_wc_live( $id ) && self::store_ok() ) ) return self::err( 'La renovación automática no está disponible por ahora.', 503 );
		$charger = self::charger(); $ok = 0; $errors = array(); $card = null;
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( 'authorized' !== ( $sub['status'] ?? '' ) ) continue;
			$token = (string) ( $tokens[ $part ] ?? '' );
			if ( ! Digitalisimo_Hosting_MercadoPago::valid_id( $token ) ) { $errors[] = 'Falta la tarjeta nueva.'; continue; }
			if ( null === $card ) $card = self::is_mp( $sub ) ? self::card_info( $token, $brand ) : self::wc_card( $sub['gateway'] ?? '', (int) self::svc( $id, 'customer' ), $token );
			$r = self::charger_for( $sub )->change_card( $sub, $token );
			if ( 'ok' !== $r['kind'] ) { $errors[] = self::customer_text( $r ); continue; }
			if ( ! empty( $r['sub'] ) ) self::save_sub( $id, $part, $r['sub'] + $sub );
			$ok++;
		}
		if ( ! $ok ) return self::err( $errors ? implode( ' ', array_unique( $errors ) ) : 'No hay renovación automática activa.' );
		self::set( $id, array( 'mp_card' => $card, 'mp_retry' => array() ) );
		self::log( $id, 'tarjeta cambiada a ' . self::card_text( $id ) . '.' );
		return array( 'ok' => true, 'message' => 'Listo: los próximos cargos irán a ' . self::card_text( $id ) . '.', 'status' => 200 );
	}

	/**
	 * Vuelve a la renovación manual (cancela las suscripciones en Mercado Pago; la cancelación allá es irreversible). El
	 * servicio sigue hasta su vencimiento y se renueva con el pedido y su enlace de pago, como siempre.
	 */
	public static function deactivate( $id, $who = 'el cliente', $notify = true, $allow_moved = false, $alert_fail = true ) {
		$P = self::P(); $failed = array();
		// Nada vivo que cancelar y ya renueva con enlace: no se escribe ni se manda nada (revisión final, M2).
		if ( ! self::has_live( $id ) && ! array_filter( self::subs( $id ), function ( $x ) { return 'pending' === ( $x['status'] ?? '' ); } ) && 'auto' !== self::billing( $id ) ) return array( 'ok' => true, 'message' => 'Tu servicio ya renueva con el enlace de pago.', 'status' => 200 );
		if ( ! self::working() && ! ( $allow_moved && '' !== self::access_token() ) && ! ( self::only_wc_live( $id ) && self::store_ok() ) ) return self::err( 'La renovación automática no está disponible por ahora.', 503 );
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused', 'pending' ), true ) ) continue;
			$r = self::charger_for( $sub )->cancel( $sub );
			// Un error de Mercado Pago no se da por bueno: sólo si allá ya está cancelada (revisión crítica, 9).
			if ( 'api' === $r['kind'] && 'preapproval' === ( $sub['type'] ?? 'preapproval' ) ) { $g = self::api()->get_preapproval( $sub['id'] ); if ( 'ok' === $g['kind'] && 'canceled' === ( $g['data']['status'] ?? '' ) ) $r['kind'] = 'ok'; }
			if ( 'ok' !== $r['kind'] ) { $failed[] = $r['message']; continue; }
			$sub['status'] = 'canceled'; $sub['canceled'] = time();
			self::save_sub( $id, $part, $sub );
		}
		if ( $failed ) {
			// La baja de un servicio avisa por su cuenta (run_cancel), con tope: aquí no se repite cada día.
			if ( $alert_fail ) $P::alert_admin( 'no se pudo cancelar una renovación automática: ' . self::svc( $id, 'domain' ), 'Al pasar ' . self::svc( $id, 'domain' ) . ' a renovación manual, Mercado Pago no confirmó la cancelación: ' . implode( ' ', $failed ) . "\n\nCancélala en tu cuenta de Mercado Pago (Suscripciones) para que no se cobre." );
			return self::err( 'No pudimos confirmar la cancelación con Mercado Pago; ya avisamos al equipo.', 502 );
		}
		self::to_manual( $id, 'cancelada por ' . $who, $notify );
		return array( 'ok' => true, 'message' => 'Listo: renovarás con el enlace de pago (tarjeta, OXXO, transferencia…). Te avisaremos antes de cada vencimiento.', 'status' => 200 );
	}

	/** El servicio vuelve a renovar con enlace (con su plan de siempre: el bianual o trianual nunca dejó de ser suyo). */
	private static function to_manual( $id, $why, $notify ) {
		self::set( $id, array( 'billing' => 'manual' ) );
		self::log( $id, $why . '; renueva con enlace de pago.' );
		if ( $notify ) self::mail( $id, 'Renovación automática desactivada: ' . self::svc( $id, 'domain' ), array( 'La renovación automática de ' . self::svc( $id, 'domain' ) . ' quedó desactivada (' . $why . ').', 'Tu servicio sigue igual hasta su vencimiento. Antes de que venza te mandaremos el aviso con el enlace para pagar con la forma que prefieras (tarjeta, OXXO, transferencia o depósito).', 'Puedes volver a activarla cuando quieras en Mi cuenta → Mis servicios.' ), array( 'Mis servicios', self::account_url() ) );
	}

	// ── El aviso de Mercado Pago (webhook) ──────────────────────────────────────────────────────────────────────

	public static function routes() {
		register_rest_route( self::NS, '/mercadopago', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'webhook' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/autorenew', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'account_action' ), 'permission_callback' => function () { return function_exists( 'is_user_logged_in' ) && is_user_logged_in(); } ) );
	}

	private static function rest( array $data, $status ) {
		if ( class_exists( 'WP_REST_Response' ) ) return new WP_REST_Response( $data, $status );
		return array( 'status' => $status, 'data' => $data );
	}

	/** La consulta tal cual llegó (PHP cambia «data.id» por «data_id» en $_GET). */
	private static function raw_query() {
		$out = array();
		foreach ( explode( '&', (string) ( $_SERVER['QUERY_STRING'] ?? '' ) ) as $pair ) {
			if ( '' === $pair ) continue;
			$kv = explode( '=', $pair, 2 );
			$out[ rawurldecode( str_replace( '+', ' ', $kv[0] ) ) ] = rawurldecode( str_replace( '+', ' ', $kv[1] ?? '' ) );
		}
		return $out;
	}

	/**
	 * La firma de Mercado Pago: x-signature «ts=…,v1=…»; manifiesto «id:{data.id en minúsculas};request-id:{x-request-id};
	 * ts:{ts};» (lo que falte se quita); HMAC-SHA256 en hexadecimal con la clave secreta, comparado en tiempo constante.
	 * ts en segundos o en milisegundos (la documentación dice milisegundos y su ejemplo está en segundos), ±10 minutos.
	 */
	public static function verify_signature( $header, $request_id, $data_id, $secret, $now = null ) {
		if ( '' === (string) $secret || '' === (string) $header || '' === (string) $request_id ) return false;
		$ts = ''; $v1 = '';
		foreach ( explode( ',', (string) $header ) as $part ) {
			$kv = array_map( 'trim', explode( '=', $part, 2 ) );
			if ( 2 !== count( $kv ) ) continue;
			if ( 'ts' === $kv[0] ) $ts = $kv[1];
			if ( 'v1' === $kv[0] ) $v1 = strtolower( $kv[1] );
		}
		if ( ! ctype_digit( $ts ) || ! preg_match( '/^[0-9a-f]{64}$/', $v1 ) ) return false;
		$t = (int) $ts; if ( $t > 100000000000 ) $t = intdiv( $t, 1000 );
		$now = null === $now ? time() : (int) $now;
		if ( abs( $now - $t ) > self::SIGNATURE_WINDOW ) return false;
		$manifest = ( '' !== (string) $data_id ? 'id:' . strtolower( (string) $data_id ) . ';' : '' ) . 'request-id:' . $request_id . ';ts:' . $ts . ';';
		return hash_equals( hash_hmac( 'sha256', $manifest, (string) $secret ), $v1 );
	}

	private static function bad_signature() {
		$b = get_option( 'digitalisimo_hosting_mp_badsig', array() );
		$day = gmdate( 'Y-m-d' );
		$b = is_array( $b ) && ( $b['day'] ?? '' ) === $day ? $b : array( 'day' => $day, 'n' => 0 );
		if ( $b['n'] >= 1000 ) return; // con tope: un ataque no llena la base de escrituras
		$b['n']++;
		update_option( 'digitalisimo_hosting_mp_badsig', $b, false );
	}

	/** POST /wp-json/digitalisimo-hosting/v1/mercadopago: firma, y a la cola. Responde en milisegundos. */
	public static function webhook( $request ) {
		$secret = self::webhook_secret();
		if ( '' === $secret ) return self::rest( array( 'ok' => false, 'message' => 'Renovación automática sin clave secreta configurada.' ), 503 );
		$q = self::raw_query();
		$data_id = isset( $q['data.id'] ) ? (string) $q['data.id'] : (string) ( $request->get_param( 'data_id' ) ?? '' );
		if ( ! self::verify_signature( (string) $request->get_header( 'x-signature' ), (string) $request->get_header( 'x-request-id' ), $data_id, $secret ) ) {
			self::bad_signature();
			return self::rest( array( 'ok' => false ), 401 );
		}
		$body = $request->get_json_params(); $body = is_array( $body ) ? $body : array();
		$type = (string) ( $q['type'] ?? $q['topic'] ?? $body['type'] ?? '' );
		if ( ! in_array( $type, array( 'subscription_authorized_payment', 'subscription_preapproval', 'payment' ), true ) || ! Digitalisimo_Hosting_MercadoPago::valid_id( $data_id ) ) return self::rest( array( 'ok' => true, 'ignored' => true ), 200 );
		self::enqueue_event( $type, strtolower( $data_id ) );
		return self::rest( array( 'ok' => true ), 200 );
	}

	private static function enqueue_event( $type, $id, $attempt = 0, $delay = 0 ) {
		$args = array( (string) $type, (string) $id, (int) $attempt );
		$group = Digitalisimo_Hosting_Provisioning::GROUP;
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK_EVENT, $args, $group ) ) return;
			if ( $delay ) as_schedule_single_action( time() + $delay, self::HOOK_EVENT, $args, $group ); else as_enqueue_async_action( self::HOOK_EVENT, $args, $group );
			return;
		}
		wp_schedule_single_event( time() + $delay, self::HOOK_EVENT, $args );
	}

	/** La tarea del aviso: consulta por la API (la fuente de verdad) y aplica. Sin respuesta, se reintenta (5 veces). */
	public static function run_event( $type, $id, $attempt = 0 ) {
		if ( ! self::working() ) return;
		try {
			if ( 'subscription_authorized_payment' === $type ) $kind = self::process_ap_id( $id );
			elseif ( 'subscription_preapproval' === $type ) $kind = self::sync_by_id( $id );
			elseif ( 'payment' === $type ) $kind = self::from_payment( $id );
			else return;
			if ( in_array( $kind, array( 'net', 'later' ), true ) && $attempt < 5 ) self::enqueue_event( $type, $id, $attempt + 1, 900 * ( $attempt + 1 ) );
		} catch ( Throwable $e ) {
			error_log( 'DIGITALÍSIMO Hosting (renovación automática): ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	public static function process_ap_id( $apid ) {
		$r = self::api()->get_authorized_payment( $apid );
		if ( 'ok' !== $r['kind'] ) return $r['kind'];
		return self::process_ap( (array) $r['data'], 'aviso' );
	}

	/** Un pago de Mercado Pago: si es de una de nuestras suscripciones, se concilia esa suscripción. */
	public static function from_payment( $pid ) {
		$r = self::api()->get_payment( $pid );
		if ( 'ok' !== $r['kind'] ) return $r['kind'];
		$p = (array) $r['data'];
		$pre = (string) ( $p['metadata']['preapproval_id'] ?? $p['point_of_interaction']['transaction_data']['subscription_id'] ?? '' );
		$loc = '' !== $pre ? self::locate( $pre ) : null;
		return $loc ? self::reconcile_part( $loc[0], $loc[1] ) : 'ok';
	}

	/**
	 * Una cuota (authorized_payment) leída de la API. Aprobada: se aplica (una vez). En reintento: se avisa al cliente que
	 * actualice su tarjeta (sin enlace de pago: no se cobra dos veces). Agotada sin cobro: ese periodo cae a manual.
	 */
	public static function process_ap( array $ap, $source ) {
		$P = self::P();
		$loc = self::locate( (string) ( $ap['preapproval_id'] ?? '' ) );
		if ( ! $loc ) return self::orphan( $ap );
		list( $id, $part ) = $loc;
		$ref = (string) ( $ap['external_reference'] ?? '' );
		// Contra la referencia con la que nació ESA suscripción (no la de hoy: la dirección pudo cambiar; revisión final 2, N1).
		$cur = self::sub( $id, $part );
		// Una suscripción de 1.0.41 no guardaba su referencia: se toma de Mercado Pago si es de este servicio (R4).
		if ( $cur && empty( $cur['ref'] ) && '' !== $ref && preg_match( '/^dhs-([0-9a-f]{6})-' . (int) $id . '-' . preg_quote( $part, '/' ) . '$/', $ref, $km ) && in_array( $km[1], self::known_keys(), true ) ) { $cur['ref'] = $ref; self::save_sub( $id, $part, $cur ); }
		$expect = (string) ( $cur['ref'] ?? self::ref( $id, $part ) );
		// Las referencias anteriores de ESTA suscripción (antes de tomarla al confirmar la dirección) siguen valiendo, y las de
		// cualquier clave de este sitio para este servicio y parte (una de 1.0.41 no guardaba «ref»): es nuestra por su id.
		$accept = array_merge( array( $expect ), array_map( 'strval', (array) ( $cur['old_refs'] ?? array() ) ) );
		foreach ( self::known_keys() as $kk ) $accept[] = 'dhs-' . $kk . '-' . (int) $id . '-' . $part;
		if ( '' !== $ref && ! in_array( $ref, $accept, true ) ) { self::log( $id, 'la cuota ' . sanitize_text_field( (string) ( $ap['id'] ?? '' ) ) . ' trae otra referencia («' . sanitize_text_field( substr( $ref, 0, 40 ) ) . '»): no se aplica.' ); return 'ok'; }
		$status = (string) ( $ap['status'] ?? '' );
		$pay = (array) ( $ap['payment'] ?? array() );
		$pst = (string) ( $pay['status'] ?? '' );
		if ( 'approved' === $pst ) return self::apply_charge( $id, $part, $ap, $source );
		$parts = self::parts( $id );
		if ( empty( $parts[ $part ] ) ) return 'ok';
		$info = $parts[ $part ];
		$debit = isset( $ap['debit_date'] ) ? (int) strtotime( (string) $ap['debit_date'] ) : time();
		// Sólo la cuota del periodo en curso cambia algo (una vieja ya no).
		if ( self::day( $debit ) < self::day( self::charge_date( $info['due'], $info['freq'], self::sub( $id, $part ) ) ) - self::DATE_SLACK_DAYS ) return 'ok';
		if ( 'processed' === $status && in_array( $pst, array( 'rejected', 'cancelled', '' ), true ) ) { self::fallback( $id, $part, 'Mercado Pago agotó los reintentos (' . sanitize_text_field( (string) ( $pay['status_detail'] ?? $pst ) ) . ')' ); return 'ok'; }
		if ( 'recycling' === $status || 'rejected' === $pst ) self::retrying( $id, $part, $ap );
		return 'ok';
	}

	/**
	 * Una cuota de una suscripción que no está en el índice pero lleva nuestra referencia (dhs-…): una respuesta que se
	 * perdió al crearla. Si esa parte del servicio no tiene otra suscripción autorizada, se adopta y se procesa; si la tiene,
	 * es un duplicado: se cancela en Mercado Pago, se reembolsa lo cobrado y se avisa (revisión crítica, 1). Nunca en silencio.
	 */
	private static function orphan( array $ap ) {
		$P = self::P();
		$pre = (string) ( $ap['preapproval_id'] ?? '' );
		if ( ! preg_match( '/^dhs-([0-9a-f]{6})-(\d+)-(main|domain)$/', (string) ( $ap['external_reference'] ?? '' ), $m ) || ! Digitalisimo_Hosting_MercadoPago::valid_id( $pre ) ) return 'ok';
		// De otra dirección y sin suscripción nuestra con ese id: no se toca nada; se avisa una vez para revisarla.
		if ( ! in_array( $m[1], self::known_keys(), true ) ) {
			if ( ! get_option( 'digitalisimo_hosting_mp_foreign_' . $pre ) ) { update_option( 'digitalisimo_hosting_mp_foreign_' . $pre, time(), false ); $P::alert_admin( 'cuota de una suscripción con otra dirección', 'Mercado Pago informó la cuota ' . sanitize_text_field( (string) ( $ap['id'] ?? '' ) ) . ' de la suscripción ' . $pre . ' (referencia ' . sanitize_text_field( (string) $ap['external_reference'] ) . '), que no es de este sitio ni de su dirección actual. No se aplicó, reembolsó ni canceló nada: revísala en tu cuenta de Mercado Pago.' ); }
			return 'ok';
		}
		$id = (int) $m[2]; $part = $m[3];
		if ( ! $P::is_service( $id ) ) return 'ok';
		$g = self::api()->get_preapproval( $pre );
		if ( 'ok' !== $g['kind'] ) return $g['kind'];
		$d = (array) $g['data'];
		// La suscripción debe llevar la misma referencia que la cuota (de la dirección de hoy o de una anterior de este sitio).
		if ( (string) $ap['external_reference'] !== (string) ( $d['external_reference'] ?? '' ) ) return 'ok';
		$cur = self::sub( $id, $part );
		// La suscripción vigente del servicio NUNCA es una duplicada (revisión final, A1): se repone el índice y se procesa.
		if ( $cur && (string) ( $cur['id'] ?? '' ) === $pre ) { self::index( $pre, $id, $part ); return self::process_ap( $ap, 'aviso' ); }
		// Con la clave de una dirección ANTERIOR (no la de hoy): puede ser de otra instalación que siguió viva tras la copia
		// (los ids de servicio chocan entre clones). Sólo se adopta o se cancela si es del mismo dominio y del mismo correo
		// que el servicio de aquí; si no, no se toca nada y se avisa (ronda 4, N1).
		if ( ! in_array( $m[1], array( self::site_key(), self::legacy_key() ), true ) && ! self::same_customer( $id, $d, $ap ) ) {
			if ( ! get_option( 'digitalisimo_hosting_mp_foreign_' . $pre ) ) { update_option( 'digitalisimo_hosting_mp_foreign_' . $pre, time(), false ); $P::alert_admin( 'cuota de una suscripción de una dirección anterior que no coincide', 'Mercado Pago informó la cuota ' . sanitize_text_field( (string) ( $ap['id'] ?? '' ) ) . ' de la suscripción ' . $pre . ' (referencia ' . sanitize_text_field( (string) $ap['external_reference'] ) . '), con la clave de una dirección anterior de este sitio, pero su dominio o su correo no son los del servicio #' . $id . ' de aquí (' . self::svc( $id, 'domain' ) . '). Puede ser de otra instalación que sigue viva (el sitio original o una copia). No se aplicó, reembolsó ni canceló nada: revísala en tu cuenta de Mercado Pago.' ); }
			return 'ok';
		}
		if ( ( ! $cur || 'authorized' !== ( $cur['status'] ?? '' ) ) && 'cancelled' !== self::svc( $id, 'status' ) && 'authorized' === ( $d['status'] ?? '' ) ) {
			$parts = self::parts( $id );
			$freq = (int) ( $d['auto_recurring']['frequency'] ?? ( $parts[ $part ]['freq'] ?? 12 ) );
			self::save_sub( $id, $part, array( 'ref' => (string) $d['external_reference'], 'type' => 'preapproval', 'id' => $pre, 'status' => 'authorized', 'mp_status' => 'authorized', 'collector' => (string) ( $d['collector_id'] ?? '' ), 'part' => $part, 'amount' => round( (float) ( $d['auto_recurring']['transaction_amount'] ?? 0 ), 2 ), 'currency' => self::currency(), 'freq' => $freq, 'days' => self::days_before( $freq ), 'first_due' => (int) ( $parts[ $part ]['due'] ?? 0 ), 'created' => time() ) );
			self::index( $pre, $id, $part );
			self::set( $id, array( 'billing' => 'auto' ) );
			self::log( $id, 'se adoptó la suscripción ' . $pre . ' que Mercado Pago tenía para el servicio (una respuesta se perdió al crearla).' );
			$P::alert_admin( 'suscripción adoptada: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró por una suscripción de ' . self::svc( $id, 'domain' ) . ' que el sitio no tenía anotada (la respuesta al crearla se perdió). Se adoptó y el cobro se aplica normal.' );
			return self::process_ap( $ap, 'aviso' );
		}
		$c = ( new Digitalisimo_Hosting_Charger_Preapproval( self::api() ) )->cancel( array( 'id' => $pre ) );
		$pay = (string) ( $ap['payment']['id'] ?? '' );
		$refunded = false;
		if ( 'approved' === ( $ap['payment']['status'] ?? '' ) && Digitalisimo_Hosting_MercadoPago::valid_id( $pay ) && self::claim( (string) ( $ap['id'] ?? '' ) ) ) $refunded = 'ok' === self::api()->refund_payment( $pay, Digitalisimo_Hosting_MercadoPago::idem( 'refund|' . ( $ap['id'] ?? '' ) ) )['kind'];
		self::log( $id, 'suscripción duplicada ' . $pre . ' ' . ( 'ok' === $c['kind'] ? 'cancelada' : 'SIN cancelar' ) . ( $refunded ? ' y su cobro reembolsado' : '' ) . '.' );
		$approved = 'approved' === ( $ap['payment']['status'] ?? '' );
		$P::alert_admin( ( $approved && ! $refunded ? 'REEMBOLSA a mano: ' : '' ) . 'suscripción duplicada en Mercado Pago: ' . self::svc( $id, 'domain' ), 'Mercado Pago tiene otra suscripción (' . $pre . ') de ' . self::svc( $id, 'domain' ) . ' además de la vigente (' . ( $cur['id'] ?? '—' ) . '). ' . ( 'ok' === $c['kind'] ? 'Se canceló' : 'NO se pudo cancelar: cancélala en tu cuenta de Mercado Pago' ) . ( $approved ? ( $refunded ? ' y su cobro (pago ' . $pay . ') se reembolsó.' : '. Su cobro (pago ' . $pay . ') NO se pudo reembolsar solo: devuélvelo desde tu cuenta de Mercado Pago.' ) : '.' ) );
		return 'ok';
	}

	/**
	 * ¿La suscripción de Mercado Pago es del mismo cliente que el servicio de aquí? El dominio sale de su `reason` (lo
	 * escribimos al darla de alta: «… – dominio») y el correo de su `payer_email` o, si no viene, del pagador de la cuota.
	 * Si falta cualquiera de los dos, no se da por bueno.
	 */
	private static function same_customer( $id, array $d, array $ap ) {
		$domain = strtolower( (string) self::svc( $id, 'domain' ) );
		if ( '' === $domain || ! preg_match( '/\x{2013}\s*(\S+)\s*$/u', (string) ( $d['reason'] ?? '' ), $rm ) || strtolower( $rm[1] ) !== $domain ) return false;
		$email = strtolower( trim( (string) self::svc( $id, 'email' ) ) );
		$theirs = strtolower( trim( (string) ( $d['payer_email'] ?? '' ) ) );
		if ( '' === $theirs && Digitalisimo_Hosting_MercadoPago::valid_id( $ap['payment']['id'] ?? '' ) ) {
			$p = self::api()->get_payment( (string) $ap['payment']['id'] );
			if ( 'ok' === $p['kind'] ) $theirs = strtolower( trim( (string) ( $p['data']['payer']['email'] ?? '' ) ) );
		}
		return '' !== $email && '' !== $theirs && hash_equals( $email, $theirs );
	}

	/** Reclama la cuota (una sola vez en toda la vida del sitio): INSERT atómico en la tabla de opciones. */
	private static function claim( $apid ) {
		global $wpdb;
		$name = self::CLAIM . substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $apid ), 0, 64 );
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && ! empty( $wpdb->options ) ) {
			$ok = (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) time() ) );
			if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( $name, 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
			return $ok;
		}
		return add_option( $name, time(), '', 'no' );
	}
	public static function claimed( $apid ) { return false !== get_option( self::CLAIM . substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $apid ), 0, 64 ), false ); }

	private static function record( $id, $apid, array $row ) {
		$c = self::svc( $id, 'mp_charges' ); $c = is_array( $c ) ? $c : array();
		$c[ (string) $apid ] = $row + ( $c[ (string) $apid ] ?? array() ) + array( 't' => time() );
		if ( count( $c ) > 60 ) $c = array_slice( $c, -60, null, true );
		self::set( $id, array( 'mp_charges' => $c ) );
	}

	/** ¿El pedido de renovación ya tiene el cobro confirmado (pagado por el cliente o a mano)? */
	private static function order_paid( $o ) {
		$P = self::P();
		$s = (array) $o->get_meta( $P::META_RENEW );
		// Un pedido de un cobro automático ya está cobrado aunque se haya cortado antes de marcarlo pagado (revisión crítica, 2).
		return ! empty( $s['paid'] ) || ! empty( $s['done'] ) || $P::payment_confirmed( $o ) || ( self::METHOD === $o->get_payment_method() && $o->get_meta( '_digitalisimo_mp_charge' ) );
	}

	/**
	 * Un cobro aprobado. Se confirma el pago por la API (estado, moneda, modo, cobrador); se reclama la cuota (una vez);
	 * si ese periodo ya estaba pagado (con enlace o a mano) o el servicio se dio de baja, se reembolsa y se avisa; si no, se
	 * crea su pedido con el desglose de IVA y se marca pagado: lo demás (dominio, reactivación, extensión) es la renovación
	 * de siempre.
	 */
	private static function apply_charge( $id, $part, array $ap, $source ) {
		$P = self::P();
		$apid = (string) ( $ap['id'] ?? '' );
		$payment_id = (string) ( $ap['payment']['id'] ?? '' );
		if ( '' === $apid || ! Digitalisimo_Hosting_MercadoPago::valid_id( $payment_id ) || self::claimed( $apid ) ) return 'ok';
		// Un cobro anterior de esta parte ya tiene su pedido pagado pero la renovación sigue en la cola: no se juzga ésta
		// hasta que corra (si no, parecería «periodo ya pagado» y se reembolsaría la segunda cuota legítima; R3).
		$P0 = self::P();
		// Un servicio dado de baja no espera nada: su cobro se reembolsa (ronda 4, N5).
		$gone = 'cancelled' === self::svc( $id, 'status' ) || ! $P0::owns_account( $id );
		if ( ! $gone ) foreach ( self::cycle_orders( $id, $part ) as $o ) {
			$st = (array) $o->get_meta( $P0::META_RENEW );
			if ( self::METHOD === $o->get_payment_method() && self::order_paid( $o ) && empty( $st['done'] ) ) return 'later';
		}
		$r = self::api()->get_payment( $payment_id );
		if ( 'ok' !== $r['kind'] ) return $r['kind'];
		$p = (array) $r['data'];
		if ( 'approved' !== ( $p['status'] ?? '' ) ) return 'ok';
		$sub = self::sub( $id, $part );
		$problems = array();
		$currency = strtoupper( (string) ( $p['currency_id'] ?? '' ) );
		if ( $currency !== self::currency() ) $problems[] = 'la moneda es ' . sanitize_text_field( $currency ) . ' y la tienda cobra en ' . self::currency();
		$amount = round( (float) ( $p['transaction_amount'] ?? 0 ), 2 );
		if ( $amount <= 0 ) $problems[] = 'el monto no es válido';
		// En prueba con credenciales de un usuario de prueba (APP_USR-…, como pide Suscripciones) sus pagos pueden venir con
		// live_mode verdadero: ese caso no se da por «no cuadra» (revisión final 6, sospechado).
		$test_user = ! self::live() && 0 === strpos( self::access_token(), 'APP_USR-' );
		if ( array_key_exists( 'live_mode', $p ) && (bool) $p['live_mode'] !== self::live() && ! ( $test_user && $p['live_mode'] ) ) $problems[] = $p['live_mode'] ? 'es un pago de producción y la tienda está en modo de prueba' : 'es un pago de prueba y la tienda está en producción';
		$collector = (string) ( $p['collector_id'] ?? '' );
		if ( '' !== $collector && '' !== (string) ( $sub['collector'] ?? '' ) && $collector !== (string) $sub['collector'] ) $problems[] = 'lo cobró otra cuenta de Mercado Pago';
		if ( $problems ) {
			if ( ! get_option( 'digitalisimo_hosting_mp_odd_' . $apid ) ) {
				update_option( 'digitalisimo_hosting_mp_odd_' . $apid, time(), false );
				self::log( $id, 'la cuota ' . $apid . ' no se aplicó: ' . implode( '; ', $problems ) . '.' );
				$P::alert_admin( 'cobro automático que no cuadra: ' . self::svc( $id, 'domain' ), 'Mercado Pago informó la cuota ' . $apid . ' (pago ' . $payment_id . ') de ' . self::svc( $id, 'domain' ) . ', pero no se aplicó: ' . implode( '; ', $problems ) . '. Revísala en tu cuenta de Mercado Pago.' );
			}
			// No es «sin cobro»: Mercado Pago cobró y no cuadra (modo, moneda o cuenta). Un resultado no-ok retiene la
			// suspensión y evita la caída a manual con «Paga tu renovación» al cliente ya cobrado (revisión final 5, 3).
			return 'odd';
		}
		if ( ! self::claim( $apid ) ) return 'ok';
		self::record( $id, $apid, array( 'payment' => $payment_id, 'amount' => $amount, 'status' => 'applying', 'source' => $source, 'part' => $part ) );
		if ( (float) ( $sub['amount'] ?? 0 ) > 0 && abs( $amount - (float) $sub['amount'] ) >= 0.01 && empty( $sub['pending_amount'] ) ) $P::alert_admin( 'cobro automático con otro monto: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró ' . self::money( $amount ) . ' por ' . self::svc( $id, 'domain' ) . ' y la suscripción dice ' . self::money( (float) $sub['amount'] ) . '. Se aplicó lo cobrado (el freno de pérdida revisa el dominio). Revisa la suscripción en Mercado Pago.' );
		$parts = self::parts( $id );
		$info = $parts[ $part ] ?? null;
		$debit = isset( $ap['debit_date'] ) ? (int) strtotime( (string) $ap['debit_date'] ) : time();
		$why = '';
		if ( 'cancelled' === self::svc( $id, 'status' ) || ! $P::owns_account( $id ) ) $why = 'el servicio está dado de baja';
		elseif ( ! $info ) $why = 'el servicio ya no tiene esa parte que renovar';
		elseif ( self::day( self::charge_date( $info['due'], $info['freq'], $sub ) ) - self::day( $debit ) > self::DATE_SLACK_DAYS ) $why = 'ese periodo ya estaba pagado (vence el ' . self::date( $info['due'] ) . ')';
		else foreach ( self::cycle_orders( $id, $part ) as $o ) if ( self::order_paid( $o ) ) $why = 'ese periodo ya se pagó con el pedido #' . $o->get_id();
		if ( '' !== $why && 'el servicio está dado de baja' !== $why && self::manual_during_hold( $id, $part, $apid, $payment_id, $amount ) ) return 'ok';
		if ( '' !== $why ) return self::refund_duplicate( $id, $part, $apid, $payment_id, $amount, $why );
		// Sin webhook (lo normal desde que se usa la cuenta del plugin oficial) la conciliación ES el camino: sólo se avisa
		// si hay clave secreta, es decir, si se esperaba que el aviso llegara.
		if ( ( 'reconcile' === $source || 'conciliación' === $source ) && '' !== self::webhook_secret() ) $P::alert_admin( 'cobro automático encontrado por la conciliación: ' . self::svc( $id, 'domain' ), 'La conciliación diaria encontró el cobro ' . $payment_id . ' de ' . self::svc( $id, 'domain' ) . ' que el aviso de Mercado Pago no trajo, y lo aplicó. Revisa la configuración del webhook (Digitalisimo → Hosting → Renovación automática).' );
		$order = self::charge_order( $id, $part, $info, $amount, $payment_id, $apid );
		if ( ! $order ) {
			self::record( $id, $apid, array( 'status' => 'error' ) );
			$P::alert_admin( 'cobro automático sin pedido: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró ' . self::money( $amount ) . ' (pago ' . $payment_id . ') por ' . self::svc( $id, 'domain' ) . ', pero no se pudo crear su pedido de renovación (¿producto borrado?). Renuévalo con «Registrar pago manual».' );
			return 'ok';
		}
		self::record( $id, $apid, array( 'status' => 'applied', 'order' => $order->get_id() ) );
		self::clear_retry( $id, $part );
		self::log( $id, 'cobro ' . $payment_id . ' aprobado (' . self::money( $amount ) . ', ' . self::card_text( $id ) . '): pedido #' . $order->get_id() . '.' );
		return 'ok';
	}

	/** Los pedidos de renovación del servicio que cubren la misma parte que $part (para no cobrar dos veces). */
	private static function cycle_orders( $id, $part ) {
		$P = self::P(); $out = array();
		foreach ( array_unique( array_filter( array( (int) self::svc( $id, 'renewal_order' ), (int) self::svc( $id, 'domain_renewal_order' ) ) ) ) as $oid ) {
			$o = wc_get_order( $oid );
			if ( ! $o || in_array( $o->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ) continue;
			$parts = $P::order_parts( $o, $id );
			$hosting_order = ! empty( $parts['hosting'] ) || ( ! $P::has_hosting( $id ) && ! empty( $parts['domain'] ) );
			if ( ( 'main' === $part && $hosting_order ) || ( 'domain' === $part && empty( $parts['hosting'] ) && ! empty( $parts['domain'] ) ) ) $out[] = $o;
		}
		return $out;
	}

	/** ¿El periodo en curso de la parte ya tiene un pedido pagado (la renovación puede estar aún en la cola)? */
	private static function cycle_paid( $id, $part ) {
		foreach ( self::cycle_orders( $id, $part ) as $o ) if ( self::order_paid( $o ) ) return true;
		return false;
	}

	/**
	 * El pedido del cobro: las líneas de la parte con su precio de renovación, ajustadas para que el total con IVA sea
	 * exactamente lo cobrado; la forma de pago «Mercado Pago (renovación automática)» y payment_complete( número de pago ),
	 * que dispara la renovación de siempre. Un pedido de renovación con enlace del mismo periodo sin pagar se cancela.
	 */
	private static function charge_order( $id, $part, array $info, $amount, $payment_id, $apid ) {
		$P = self::P();
		$lines = self::lines( $id, $info );
		if ( null === $lines ) return null;
		$est = 0.0; foreach ( $lines as $l ) $est += $l['base'] + $l['tax'];
		$ratio = $est > 0 ? $amount / $est : 1.0;
		foreach ( self::cycle_orders( $id, $part ) as $o ) {
			if ( self::order_paid( $o ) ) continue;
			if ( in_array( $o->get_status(), array( 'pending', 'failed' ), true ) && '' === (string) $o->get_payment_method() ) { $o->update_status( 'cancelled', 'DIGITALÍSIMO Hosting: este periodo lo cobró la renovación automática de Mercado Pago (pago ' . $payment_id . ').' ); continue; }
			$o->add_order_note( 'DIGITALÍSIMO Hosting: la renovación automática ya cobró este periodo (pago ' . $payment_id . '). Si el cliente paga también este pedido, reembólsalo.' );
			$P::alert_admin( 'posible doble pago: ' . self::svc( $id, 'domain' ), 'La renovación automática cobró ' . self::money( $amount ) . ' por ' . self::svc( $id, 'domain' ) . ', y el cliente ya había empezado a pagar el pedido #' . $o->get_id() . ' (' . $o->get_payment_method() . '). Si se paga también, reembólsalo.' );
		}
		$order = wc_create_order( array( 'customer_id' => (int) self::svc( $id, 'customer' ), 'created_via' => 'digitalisimo-hosting' ) );
		if ( ! $order || is_wp_error( $order ) ) return null;
		foreach ( $lines as $key => $l ) {
			$product = wc_get_product( $l['pid'] );
			if ( ! $product ) return null;
			$v = round( $l['base'] * $ratio, 2 );
			$item_id = $order->add_product( $product, 1, array( 'subtotal' => $v, 'total' => $v ) );
			$item = 'domain_product' === $key && $item_id ? $order->get_item( $item_id ) : null;
			if ( $item ) { $item->add_meta_data( 'Dominio', (string) self::svc( $id, 'domain' ), true ); $item->save(); }
		}
		$orig = wc_get_order( (int) self::svc( $id, 'order' ) );
		if ( $orig ) foreach ( (array) $orig->get_address( 'billing' ) as $k => $value ) { if ( is_callable( array( $order, 'set_billing_' . $k ) ) ) $order->{'set_billing_' . $k}( $value ); }
		else $order->set_billing_email( (string) self::svc( $id, 'email' ) );
		$order->update_meta_data( $P::META_RENEWAL, $id );
		$order->update_meta_data( $P::META_PARTS, array( 'hosting' => (bool) $info['hosting'], 'domain' => (bool) $info['domain'], 'period' => (int) $info['freq'] ) );
		$order->update_meta_data( $P::META_DOMAIN_FOR, $P::domain_due( $id ) );
		if ( ! empty( $info['hosting'] ) && defined( $P . '::META_HOSTING_FOR' ) ) $order->update_meta_data( $P::META_HOSTING_FOR, (int) $info['due'] );
		$order->update_meta_data( '_digitalisimo_mp_charge', array( 'authorized_payment' => $apid, 'payment' => $payment_id, 'amount' => $amount ) );
		$order->set_payment_method( self::METHOD );
		$order->set_payment_method_title( 'Mercado Pago (renovación automática)' );
		$order->calculate_totals();
		$order->save();
		$order->add_order_note( 'DIGITALÍSIMO Hosting: renovación automática de ' . self::svc( $id, 'domain' ) . ' (' . self::part_label( $id, $info ) . '): Mercado Pago cobró ' . self::money( $amount ) . ' a ' . self::card_text( $id ) . ' (pago ' . $payment_id . ').' );
		self::set( $id, array( 'main' === $part ? 'renewal_order' : 'domain_renewal_order' => $order->get_id() ) );
		$order->payment_complete( $payment_id );
		return $order;
	}

	/**
	 * Un pago manual registrado mientras el sitio retenía la renovación automática (dirección sin confirmar): lo normal es
	 * que el dueño viera el cobro en Mercado Pago y lo anotara a mano. Ese cobro NO se reembolsa solo (sería devolver el
	 * único dinero recibido); se anota contra ese pago manual (uno por uno) y se avisa al dueño para que decida (sospechado
	 * de la ronda 4).
	 */
	private static function manual_during_hold( $id, $part, $apid, $payment_id, $amount ) {
		$list = self::svc( $id, 'mp_manual_held' );
		if ( ! is_array( $list ) || ! $list ) return false;
		// Sólo los pagos manuales recientes (los de una retención de hace más de 90 días ya no explican un cobro; revisión final 5).
		$fresh = array_values( array_filter( $list, function ( $e ) { return time() - (int) ( $e['t'] ?? 0 ) < 90 * DAY_IN_SECONDS; } ) );
		if ( count( $fresh ) !== count( $list ) ) self::set( $id, array( 'mp_manual_held' => $fresh ) );
		if ( ! $fresh ) return false;
		$list = $fresh;
		$entry = array_shift( $list );
		self::set( $id, array( 'mp_manual_held' => $list ) );
		self::record( $id, $apid, array( 'status' => 'manual', 'order' => (int) ( $entry['order'] ?? 0 ) ) );
		self::log( $id, 'cobro ' . $payment_id . ' (' . self::money( $amount ) . ') NO reembolsado: corresponde al pago manual del pedido #' . (int) ( $entry['order'] ?? 0 ) . ' registrado mientras la dirección del sitio estaba sin confirmar.' );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'revisa un cobro automático y un pago manual: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró ' . self::money( $amount ) . ' (pago ' . $payment_id . ') por ' . self::svc( $id, 'domain' ) . ', y registraste un pago manual (pedido #' . (int) ( $entry['order'] ?? 0 ) . ') de ese periodo mientras la dirección del sitio estaba sin confirmar. Se tomó como el mismo dinero y NO se reembolsó. Si el cliente pagó dos veces (el cobro automático y además otro pago), reembolsa uno de los dos desde tu cuenta de Mercado Pago o de tu banco.' );
		return true;
	}

	/** Un pedido de cobro automático de Mercado Pago que pagó un periodo ya pagado: se reembolsa por la API (revisión final 8, 2). */
	public static function refund_duplicate_period( $done, $order, $id ) {
		if ( $done || ! $order || self::METHOD !== $order->get_payment_method() ) return $done;
		$m = $order->get_meta( '_digitalisimo_mp_charge' );
		if ( ! is_array( $m ) || ! Digitalisimo_Hosting_MercadoPago::valid_id( $m['payment'] ?? '' ) || ! self::working() ) return $done;
		$r = self::api()->refund_payment( (string) $m['payment'], Digitalisimo_Hosting_MercadoPago::idem( 'refund|' . ( $m['authorized_payment'] ?? $m['payment'] ) ) );
		if ( 'ok' !== $r['kind'] ) return false;
		self::record( $id, (string) ( $m['authorized_payment'] ?? '' ), array( 'status' => 'refunded' ) );
		return true;
	}

	/** Un cobro de un periodo ya pagado: se devuelve por la API (clave de idempotencia por cuota) y se avisa a los dos. */
	private static function refund_duplicate( $id, $part, $apid, $payment_id, $amount, $why ) {
		$P = self::P();
		$r = self::api()->refund_payment( $payment_id, Digitalisimo_Hosting_MercadoPago::idem( 'refund|' . $apid ) );
		$ok = 'ok' === $r['kind'];
		self::record( $id, $apid, array( 'status' => $ok ? 'refunded' : 'refund_failed' ) );
		self::log( $id, 'cobro ' . $payment_id . ' (' . self::money( $amount ) . ') ' . ( $ok ? 'reembolsado' : 'SIN reembolsar' ) . ': ' . $why . '.' );
		$P::alert_admin( ( $ok ? 'cobro automático reembolsado: ' : 'REEMBOLSA a mano un cobro automático: ' ) . self::svc( $id, 'domain' ), 'Mercado Pago cobró ' . self::money( $amount ) . ' (pago ' . $payment_id . ') por ' . self::svc( $id, 'domain' ) . ', pero ' . $why . '. ' . ( $ok ? 'Se reembolsó solo.' : 'El reembolso automático falló (' . $r['message'] . '): devuélvelo desde tu cuenta de Mercado Pago.' ) );
		if ( $ok ) self::mail( $id, 'Te devolvimos un cargo: ' . self::svc( $id, 'domain' ), array( 'Mercado Pago cobró ' . self::money( $amount ) . ' a ' . self::card_text( $id ) . ' por la renovación de ' . self::svc( $id, 'domain' ) . ', pero ese periodo ya estaba pagado. Ya pedimos el reembolso: lo verás en tu estado de cuenta según los tiempos de tu banco.' ) );
		return 'ok';
	}

	/** Cuota rechazada que Mercado Pago sigue reintentando: «actualiza tu tarjeta», sin enlace de pago (una vez por cuota). */
	private static function retrying( $id, $part, array $ap ) {
		$apid = (string) ( $ap['id'] ?? '' );
		$all = self::retries( $id );
		if ( ( $all[ $part ]['apid'] ?? '' ) === $apid ) return;
		$all[ $part ] = array( 'apid' => $apid, 'part' => $part, 't' => time() );
		self::set( $id, array( 'mp_retry' => $all ) );
		$detail = sanitize_text_field( (string) ( $ap['payment']['status_detail'] ?? '' ) );
		self::log( $id, 'cuota ' . $apid . ' rechazada' . ( '' !== $detail ? ' (' . $detail . ')' : '' ) . '; Mercado Pago reintenta (intento ' . (int) ( $ap['retry_attempt'] ?? 0 ) . ' de 4).' );
		self::mail( $id, 'No pudimos cobrar tu renovación: ' . self::svc( $id, 'domain' ), array( 'No pudimos cobrar la renovación de ' . self::svc( $id, 'domain' ) . ' a ' . self::card_text( $id ) . '. Mercado Pago lo volverá a intentar en los próximos días.', 'Si tu tarjeta cambió o venció, actualízala en Mi cuenta → Mis servicios. No necesitas hacer nada más: no pagues otra vez para que no se cobre doble.' ), array( 'Actualizar mi tarjeta', self::account_url() ) );
	}

	/**
	 * El cobro automático de ESTE periodo no se logró (reintentos agotados o nunca llegó): cae a manual con su pedido de
	 * renovación y el enlace para pagar con cualquier forma de pago; la gracia cuenta desde ahora si ya había vencido.
	 * La suscripción sigue para el periodo siguiente (Mercado Pago la cancela sola tras 3 cuotas rechazadas).
	 */
	public static function fallback( $id, $part, $why, $now = null, $kind = 'failed' ) {
		$P = self::P();
		$now = $now ? (int) $now : time();
		$parts = self::parts( $id );
		if ( empty( $parts[ $part ] ) || self::fell_back( $id, $part, $parts[ $part ]['due'] ) || self::cycle_paid( $id, $part ) ) return;
		// Con un cobro que no cuadra abierto, Mercado Pago sí cobró: no se le pide pagar (revisión final 7, 6).
		if ( 'odd' === ( self::troubles( $id )[ $part ]['kind'] ?? '' ) ) return;
		$due = (int) $parts[ $part ]['due'];
		$all = self::svc( $id, 'mp_fallback' ); $all = is_array( $all ) ? $all : array();
		$all[ $part ] = array( 'cycle' => $due, 'at' => $now );
		self::set( $id, array( 'mp_fallback' => $all ) );
		self::clear_retry( $id, $part );
		$order = 'main' === $part ? $P::renewal_order( $id ) : $P::domain_renewal_order( $id );
		$url = $order && $order->needs_payment() ? $order->get_checkout_payment_url() : self::account_url();
		self::log( $id, 'el cobro del periodo que vence el ' . self::date( $due ) . ' no se logró (' . $why . '): ese periodo se paga con enlace' . ( $order ? ' (pedido #' . $order->get_id() . ')' : '' ) . '.' );
		$first = 'unknown' === $kind ? 'Por ahora no podemos confirmar el cobro automático de la renovación de ' . self::svc( $id, 'domain' ) . ', que vence el ' . self::date( $due ) . '.' : 'No pudimos cobrar automáticamente la renovación de ' . self::svc( $id, 'domain' ) . ', que vence el ' . self::date( $due ) . '.';
		$last = 'unknown' === $kind ? 'Si ya se te hizo el cargo automático y además pagas aquí, te devolvemos el cargo duplicado.' : 'Después, revisa tu tarjeta en Mi cuenta → Mis servicios para que el próximo periodo se cobre solo.';
		self::mail( $id, 'Paga tu renovación: ' . self::svc( $id, 'domain' ), array( $first, 'Para no perder tu servicio, págala con la forma que prefieras: tarjeta, OXXO, transferencia, depósito o las demás formas de pago de la tienda.', $last ), array( 'Pagar la renovación', $url ) );
		$P::alert_admin( 'cobro automático no logrado: ' . self::svc( $id, 'domain' ), 'El cobro automático de ' . self::svc( $id, 'domain' ) . ' (vence el ' . self::date( $due ) . ') no se logró: ' . $why . '. Se le mandó al cliente el enlace de pago' . ( $order ? ' del pedido #' . $order->get_id() : '' ) . ' con todas las formas de pago.' );
	}

	/**
	 * «Sincronizar» en una suscripción que otra instalación tomó: si ESTE es el sitio real (alguien confirmó la dirección en
	 * una copia), la recupera: vuelve a poner en Mercado Pago la referencia de aquí y la atiende otra vez.
	 */
	public static function reclaim( $id ) {
		$msg = '';
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( 'moved' !== ( $sub['status'] ?? '' ) ) continue;
			$sub['status'] = 'authorized'; unset( $sub['moved'] );
			self::save_sub( $id, $part, $sub );
			$k = self::take_ownership( $id, $part, true );
			if ( 'ok' !== $k ) { $sub['status'] = 'moved'; self::save_sub( $id, $part, $sub ); $msg .= 'No se pudo recuperar la suscripción (' . $k . '). '; continue; }
			self::log( $id, 'la suscripción del ' . $part . ' se recuperó desde esta instalación («Sincronizar»).' );
			$msg .= 'Suscripción recuperada para esta instalación. ';
		}
		return $msg;
	}

	/** El estado de una suscripción leído de la API. Cancelada o pausada por fuera: vuelve a manual (avisando). */
	public static function sync_by_id( $sub_id ) {
		$loc = self::locate( $sub_id );
		if ( ! $loc ) return 'ok';
		$r = self::api()->get_preapproval( $sub_id );
		if ( 'ok' !== $r['kind'] ) return $r['kind'];
		self::apply_preapproval( $loc[0], $loc[1], (array) $r['data'] );
		return 'ok';
	}

	private static function apply_preapproval( $id, $part, array $d ) {
		$P = self::P();
		$sub = self::sub( $id, $part );
		if ( ! $sub ) return;
		$mp = (string) ( $d['status'] ?? '' );
		$sub['mp_status'] = $mp;
		if ( ! empty( $d['next_payment_date'] ) ) $sub['next'] = (int) strtotime( (string) $d['next_payment_date'] );
		if ( isset( $d['auto_recurring']['transaction_amount'] ) ) $sub['amount'] = round( (float) $d['auto_recurring']['transaction_amount'], 2 );
		if ( ! empty( $d['summarized']['semaphore'] ) ) $sub['semaphore'] = sanitize_key( (string) $d['summarized']['semaphore'] );
		if ( empty( $sub['ref'] ) && ! empty( $d['external_reference'] ) && preg_match( '/^dhs-([0-9a-f]{6})-' . (int) $id . '-' . preg_quote( $part, '/' ) . '$/', (string) $d['external_reference'], $km ) && in_array( $km[1], self::known_keys(), true ) ) $sub['ref'] = (string) $d['external_reference'];
		$was = (string) ( $sub['status'] ?? '' );
		// Otra instalación confirmó su dirección y tomó la suscripción (su referencia ya no es de una clave de este sitio):
		// ésta deja de atenderla, sin cancelar ni pedir pagar nada, y se avisa al dueño (ronda 4, N1).
		$xr = (string) ( $d['external_reference'] ?? '' );
		// La referencia sólo la cambiamos nosotros (al tomarla, y entonces guardamos la nueva): si allá es otra de este servicio,
		// la tomó otra instalación, aunque su clave esté en nuestro historial (una copia confirmada por error, cuando el sitio
		// real la recupera; revisión final 5, sospechado).
		$own_ref = (string) ( $sub['ref'] ?? '' );
		// La referencia de la dirección de HOY es nuestra: el PUT al tomarla se aplicó allá y su respuesta se perdió. Se guarda
		// (la anterior pasa a las viejas) en vez de darla por tomada por otra instalación (revisión final 6, 1).
		if ( '' !== $own_ref && $xr !== $own_ref && $xr === self::ref( $id, $part ) ) {
			$sub['old_refs'] = array_slice( array_values( array_unique( array_merge( (array) ( $sub['old_refs'] ?? array() ), array( $own_ref ) ) ) ), -10 );
			$sub['ref'] = $own_ref = $xr;
		}
		$ours = '' !== $own_ref ? $xr === $own_ref : ( ! preg_match( '/^dhs-([0-9a-f]{6})-/', $xr, $km3 ) || in_array( $km3[1], self::known_keys(), true ) );
		if ( in_array( $was, array( 'authorized', 'paused', 'pending' ), true ) && preg_match( '/^dhs-[0-9a-f]{6}-' . (int) $id . '-' . preg_quote( $part, '/' ) . '$/', $xr ) && ! $ours ) {
			$sub['status'] = 'moved'; $sub['moved'] = time();
			self::save_sub( $id, $part, $sub );
			self::log( $id, 'la suscripción del ' . $part . ' la tomó otra instalación (confirmó su dirección): aquí ya no se aplica ni se cobra nada.' );
			$P::alert_admin( 'URGENTE: otra instalación tomó la renovación automática de ' . self::svc( $id, 'domain' ), 'Otra instalación de este sitio confirmó su dirección y tomó la suscripción de Mercado Pago de ' . self::svc( $id, 'domain' ) . '. Esta instalación (' . self::site_ident() . ') ya no aplica sus cobros, no le pide pagar al cliente ni lo suspende por esa parte. Si esta es una copia o la instalación vieja, apágala o quita aquí las credenciales de Mercado Pago. Si ESTE es el sitio real, alguien confirmó la dirección en una copia: apaga esa copia y pulsa aquí «Sincronizar con Mercado Pago» en el servicio (WooCommerce → Servicios de hosting) para recuperarla.' );
			return;
		}
		if ( 'moved' === $was ) { self::save_sub( $id, $part, $sub ); return; }
		if ( 'canceled' === $mp || ( 'paused' === $mp && empty( $sub['skip_until'] ) ) ) $sub['status'] = $mp;
		elseif ( 'authorized' === $mp && 'paused' === $was ) $sub['status'] = 'authorized';
		self::save_sub( $id, $part, $sub );
		// Un servicio dado de baja: sólo se anota el estado (ni correos al cliente ni vuelta a manual).
		if ( 'cancelled' === self::svc( $id, 'status' ) ) return;
		// Pausada desde la cuenta de Mercado Pago del cliente: sigue siendo suya y la ve (y puede cancelarla) en Mi cuenta;
		// mientras esté pausada, cada periodo se paga con enlace. Reanudada allá, vuelve a cobrarse sola (revisión final, M4).
		if ( 'paused' === $was && 'authorized' === $sub['status'] ) {
			self::set( $id, array( 'billing' => 'auto' ) );
			self::log( $id, 'la suscripción del ' . $part . ' se reanudó en Mercado Pago: vuelve a cobrarse sola.' );
			$P::alert_admin( 'renovación automática reanudada: ' . self::svc( $id, 'domain' ), 'La suscripción de ' . self::svc( $id, 'domain' ) . ' se reanudó en Mercado Pago: el siguiente periodo se cobra solo.' );
			return;
		}
		if ( 'authorized' === $was && 'paused' === $sub['status'] ) {
			self::log( $id, 'la suscripción del ' . $part . ' quedó pausada en Mercado Pago; mientras tanto ese periodo se paga con enlace.' );
			$P::alert_admin( 'renovación automática pausada: ' . self::svc( $id, 'domain' ), 'La suscripción de ' . self::svc( $id, 'domain' ) . ' quedó pausada en Mercado Pago. Mientras esté así, el periodo se paga con el pedido y su enlace. El cliente la ve en Mi cuenta y puede cancelarla.' );
			return;
		}
		if ( in_array( $was, array( 'authorized', 'paused' ), true ) && 'canceled' === $sub['status'] ) {
			$still = false; foreach ( self::subs( $id ) as $s ) if ( 'authorized' === ( $s['status'] ?? '' ) ) $still = true;
			$what = 'canceled' === $sub['status'] ? 'cancelada en Mercado Pago (por el cliente o tras 3 cobros rechazados)' : 'pausada en Mercado Pago';
			if ( ! $still ) self::to_manual( $id, $what, true ); else self::log( $id, 'la suscripción del ' . $part . ' quedó ' . $what . '; esa parte renueva con enlace.' );
			$P::alert_admin( 'renovación automática ' . ( 'canceled' === $sub['status'] ? 'cancelada' : 'pausada' ) . ': ' . self::svc( $id, 'domain' ), 'La suscripción de ' . self::svc( $id, 'domain' ) . ' quedó ' . $what . '. El servicio sigue hasta su vencimiento y renueva con el pedido y su enlace de pago.' );
		}
	}

	// ── Revisión diaria: conciliación, cobro que no llegó, monto, reanudación e invitaciones ────────────────────

	/** Los modos (live/test) de las suscripciones vivas. */
	public static function modes_alive() {
		$out = array();
		$P = self::P();
		foreach ( $P::services() as $sid ) foreach ( self::subs( $sid ) as $sub ) if ( in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) && ! empty( $sub['mode'] ) ) $out[ $sub['mode'] ] = $sub['mode'];
		return array_values( $out );
	}

	/** ¿Hay alguna suscripción viva de Mercado Pago? */
	public static function mp_subs_alive() {
		if ( ! self::subs_alive() ) return false;
		$P = self::P();
		foreach ( $P::services() as $sid ) if ( self::has_live_mp( $sid ) ) return true;
		return false;
	}

	/** ¿Hay alguna suscripción viva (autorizada o pausada) en algún servicio? */
	public static function subs_alive() {
		$i = get_option( self::INDEX, array() );
		// Sin el índice (perdido o borrado) se mira la marca que nunca se borra (revisión final 2).
		if ( ( ! is_array( $i ) || ! $i ) && ! get_option( self::EVER ) ) return false; // nunca hubo una suscripción aquí
		$P = self::P();
		foreach ( $P::services() as $sid ) if ( self::has_live( $sid ) ) return true;
		return false;
	}

	public static function ensure_daily() {
		if ( ! function_exists( 'wp_next_scheduled' ) ) return;
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
		if ( ! wp_next_scheduled( self::HOOK_HOURLY ) ) wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::HOOK_HOURLY );
	}

	/**
	 * ¿El servicio está cerca de un cobro? Desde un día antes de la fecha de cobro hasta que se cierra la ventana de
	 * reintentos de Mercado Pago (10 días) más uno: ahí se concilia cada hora.
	 */
	public static function near_charge( $id, $now ) {
		$parts = self::parts( $id );
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) || empty( $parts[ $part ] ) ) continue;
			$c = self::charge_date( max( (int) $parts[ $part ]['due'], (int) ( $sub['first_due'] ?? 0 ) ), $parts[ $part ]['freq'], $sub );
			if ( $now >= $c - DAY_IN_SECONDS && $now <= $c + ( self::RETRY_DAYS + 2 ) * DAY_IN_SECONDS ) return true;
		}
		return false;
	}

	/**
	 * La revisión de cada hora (sin webhook es la que trae los cobros a tiempo; investigación §2.2 y documentación de
	 * Suscripciones: POST /preapproval no acepta notification_url). Concilia sólo lo que lo necesita: los servicios cerca de
	 * su fecha de cobro, los que esperan una cuota (N3), las conciliaciones pendientes tras confirmar la dirección (N2) y
	 * los servicios dados de baja con una suscripción todavía viva. Con tope por pasada.
	 */
	const HOURLY_CAP = 40;

	public static function hourly( $now = null ) {
		self::health_alerts();
		if ( ! empty( self::settings()['confirm_pending'] ) ) self::after_confirm();
		self::wc_pass( $now );
		if ( ! self::working() ) return;
		$P = self::P();
		$now = $now ? (int) $now : time();
		$n = 0;
		// El tope por pasada empieza donde se quedó la anterior: nadie queda siempre al final de la fila (revisión final 5, 5).
		$all = array_values( (array) $P::services() );
		$count = count( $all );
		$start = $count ? (int) get_option( 'digitalisimo_hosting_mp_hourly_pos', 0 ) % $count : 0;
		$order = array_merge( array_slice( $all, $start ), array_slice( $all, 0, $start ) );
		$pos = 0;
		foreach ( $order as $pos => $id ) {
			if ( $n >= self::HOURLY_CAP ) { update_option( 'digitalisimo_hosting_mp_hourly_pos', ( $start + $pos ) % $count, false ); return; }
			if ( ! self::subs( $id ) ) continue;
			try {
				if ( self::confirming( $id ) ) { $c = (array) self::svc( $id, 'mp_confirm' ); if ( (int) ( $c['next'] ?? 0 ) <= $now ) { self::run_confirm( $id ); $n++; } continue; }
				if ( 'cancelled' === self::svc( $id, 'status' ) ) { if ( self::sweepable( $id ) ) { self::sweep_cancelled( $id ); $n++; } continue; }
				if ( self::near_charge( $id, $now ) || self::later_hold( $id ) ) { self::reconcile( $id, $now ); $n++; }
			} catch ( Throwable $e ) { $P::svc_log( $id, 'Renovación automática: error en la revisión de cada hora: ' . $e->getMessage() ); }
		}
	}

	/**
	 * Los cobros de una pasarela de WooCommerce (los dispara la tienda): en la fecha de cobro, el pedido de renovación de ese
	 * periodo se cobra con la tarjeta guardada; si la pasarela lo rechaza se reintenta una vez al día y, al cerrar la ventana
	 * de reintentos (o si la tarjeta ya no existe), ese periodo cae a pago con enlace con todas las formas de pago. Nunca en
	 * una copia ni con la dirección sin confirmar (cobraría tarjetas reales dos veces).
	 */
	public static function store_cycle( $id, $now = null ) {
		$now = $now ? (int) $now : time();
		if ( ! self::wc_store_ok() || 'cancelled' === self::svc( $id, 'status' ) ) return;
		// Con candado: la revisión diaria y la de cada hora no deben cobrar el mismo pedido a la vez (revisión final 8).
		if ( ! self::lock( 'charge' . (int) $id ) ) return;
		try { self::store_cycle_locked( (int) $id, $now ); } finally { self::unlock( 'charge' . (int) $id ); }
	}

	private static function store_cycle_locked( $id, $now ) {
		$P = self::P();
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( self::is_mp( $sub ) || 'authorized' !== ( $sub['status'] ?? '' ) ) continue;
			$parts = self::parts( $id );
			if ( empty( $parts[ $part ] ) ) continue;
			$info = $parts[ $part ];
			if ( ! self::covers( $id, $part, $info['due'] ) ) continue;
			// El cambio de tarifa se avisa también con una pasarela (cobra el total del pedido de hoy; revisión final 8, 4).
			self::amount_sync( $id, $part, $info, $now );
			$sub = self::sub( $id, $part );
			$charge = self::charge_date( $info['due'], $info['freq'], $sub );
			if ( $now < $charge ) continue;
			if ( self::cycle_paid( $id, $part ) ) continue;
			$tries = isset( $sub['tries'] ) && is_array( $sub['tries'] ) && (int) ( $sub['tries']['cycle'] ?? 0 ) === (int) $info['due'] ? $sub['tries'] : array( 'cycle' => (int) $info['due'], 'n' => 0, 'last' => 0, 'order' => 0 );
			// Siempre el MISMO pedido del periodo (el del enlace del correo): si la pasarela lo dejó «fallido» vuelve a
			// «pendiente» y se reintenta sobre él; nunca otro pedido del mismo periodo (revisión final 8, 2).
			$order = ! empty( $tries['order'] ) && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $tries['order'] ) : null;
			if ( $order && 'failed' === $order->get_status() ) $order->update_status( 'pending', 'DIGITALÍSIMO Hosting: la pasarela rechazó el cobro; el pedido sigue abierto para el reintento o para pagarlo con el enlace.' );
			if ( ! $order || in_array( $order->get_status(), array( 'cancelled', 'refunded', 'trash' ), true ) ) $order = 'main' === $part ? $P::renewal_order( $id ) : $P::domain_renewal_order( $id );
			if ( ! $order ) continue;
			// Una pasarela asíncrona lo dejó «en espera» sin confirmar: no es cobrado ni se reintenta (podría cobrar dos veces).
			if ( 'on-hold' === $order->get_status() ) { if ( $now >= $charge + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) self::wc_uncertain( $id, $order, 'la pasarela lo dejó «en espera» sin confirmar el cobro' ); continue; }
			if ( ! empty( $tries['uncertain'] ) ) {
				// Nunca reintentar a ciegas. Aviso diario al dueño y, al cerrarse la ventana, el enlace al cliente con todas las
				// formas de pago (si la pasarela sí cobró, el segundo pago se detiene con la guarda por periodo; revisión final 9).
				self::wc_uncertain( $id, $order, 'la pasarela falló a medias y no se sabe si cobró' );
				if ( $now >= $charge + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS && $order->needs_payment() ) self::fallback( $id, $part, 'no se sabe si la pasarela cobró', $now, 'unknown' );
				continue;
			}
			if ( $now >= $charge + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) { self::fallback( $id, $part, 'la pasarela no logró cobrar en ' . self::RETRY_DAYS . ' días', $now ); continue; }
			if ( time() - (int) $tries['last'] < 20 * HOUR_IN_SECONDS || (int) $tries['n'] >= 4 ) continue;
			if ( ! $order->needs_payment() ) continue;
			$tries['n']++; $tries['last'] = time(); $tries['order'] = $order->get_id(); $sub['tries'] = $tries; self::save_sub( $id, $part, $sub );
			try { $r = self::charger_for( $sub )->pay_order( $sub, $order ); }
			catch ( Throwable $e ) {
				// La pasarela falló a medias: pudo haber cobrado. No se reintenta; decide el dueño.
				$sub = self::sub( $id, $part ); $sub['tries']['uncertain'] = time(); self::save_sub( $id, $part, $sub );
				self::wc_uncertain( $id, $order, 'la pasarela falló al cobrar (' . sanitize_text_field( $e->getMessage() ) . ')' );
				continue;
			}
			if ( 'ok' === $r['kind'] ) { self::log( $id, 'la pasarela cobró el pedido #' . $order->get_id() . ' con ' . self::card_text( $id ) . '.' ); continue; }
			if ( 'pending' === $r['kind'] ) { self::log( $id, 'la pasarela dejó el pedido #' . $order->get_id() . ' en espera de confirmar el cobro.' ); continue; }
			if ( 'data' === $r['kind'] ) { self::fallback( $id, $part, (string) $r['message'], $now ); continue; }
			$fresh = function_exists( 'wc_get_order' ) ? wc_get_order( $order->get_id() ) : $order;
			if ( $fresh && 'failed' === $fresh->get_status() ) $fresh->update_status( 'pending', 'DIGITALÍSIMO Hosting: la pasarela rechazó el cobro; el pedido sigue abierto para el reintento o para pagarlo con el enlace.' );
			self::log( $id, 'la pasarela rechazó el cobro del pedido #' . $order->get_id() . ' (intento ' . (int) $tries['n'] . ' de 4).' );
			if ( 1 === (int) $tries['n'] ) self::mail( $id, 'No pudimos cobrar tu renovación: ' . self::svc( $id, 'domain' ), array( 'No pudimos cobrar la renovación de ' . self::svc( $id, 'domain' ) . ' a ' . self::card_text( $id ) . '. Lo volveremos a intentar en los próximos días.', 'Si tu tarjeta cambió o venció, actualízala en Mi cuenta → Métodos de pago y en Mis servicios. Si prefieres, paga ya con el enlace y cualquier forma de pago (es el mismo pedido: no se cobrará dos veces).' ), array( 'Pagar la renovación', $order->get_checkout_payment_url() ) );
		}
	}

	/** Un cobro de pasarela que no se sabe si pasó: aviso al dueño (una vez por pedido), sin reintentar ni pedir pagar. */
	private static function wc_uncertain( $id, $order, $why ) {
		// Una vez al día mientras siga sin resolverse (revisión final 9).
		if ( time() - (int) $order->get_meta( '_digitalisimo_wc_uncertain' ) < DAY_IN_SECONDS ) return;
		$order->update_meta_data( '_digitalisimo_wc_uncertain', time() ); $order->save();
		self::log( $id, 'cobro con pasarela sin confirmar en el pedido #' . $order->get_id() . ': ' . $why . '.' );
		Digitalisimo_Hosting_Provisioning::alert_admin( 'revisa un cobro con pasarela: ' . self::svc( $id, 'domain' ), 'No se sabe si la pasarela cobró el pedido #' . $order->get_id() . ' de ' . self::svc( $id, 'domain' ) . ': ' . $why . '. No se reintenta solo para no cobrar dos veces. Revisa en la pasarela: si cobró, marca el pedido como pagado; si no, el cliente puede pagarlo con el enlace.' );
	}

	/**
	 * La identidad de ESTA instalación: su base de datos (nombre, servidor y prefijo de tablas) y su carpeta. Es estable en
	 * contenedores (EasyPanel, Docker), donde el nombre de la máquina cambia en cada despliegue pero la configuración no, y
	 * cambia en una copia o un respaldo restaurado en otro lado, que casi siempre usa otra base de datos: ésos no deben
	 * cobrar tarjetas reales con una pasarela (revisiones finales 8 y 9). Filtro `digitalisimo_hosting_install_id`.
	 */
	public static function install_id() {
		global $wpdb;
		$raw = ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . ( defined( 'DB_HOST' ) ? DB_HOST : '' ) . '|' . ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix : '' ) . '|' . ( defined( 'ABSPATH' ) ? ABSPATH : __DIR__ );
		return (string) ( function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_hosting_install_id', substr( md5( $raw ), 0, 12 ) ) : substr( md5( $raw ), 0, 12 ) );
	}

	/** ¿Esta instalación es la que cobra con pasarela? (La anota el dueño en los ajustes; se anota sola al elegir la pasarela.) */
	public static function wc_store_ok() {
		if ( ! self::store_ok() ) return false;
		$c = (string) ( self::settings()['charging_install'] ?? '' );
		if ( '' === $c ) { $o = get_option( self::OPTION, array() ); $o = is_array( $o ) ? $o : array(); $o['charging_install'] = self::install_id(); update_option( self::OPTION, $o, false ); return true; }
		return hash_equals( $c, self::install_id() );
	}

	/** Los cobros de pasarelas de WooCommerce, con o sin credenciales de Mercado Pago. */
	private static function wc_pass( $now ) {
		if ( ! self::subs_alive() || ! self::wc_subs_alive() || ! self::wc_store_ok() ) return;
		$P = self::P();
		foreach ( $P::services() as $id ) { if ( ! self::has_wc( $id ) ) continue; try { self::store_cycle( $id, $now ); } catch ( Throwable $e ) { $P::svc_log( $id, 'Renovación automática: error al cobrar con la pasarela: ' . $e->getMessage() ); } }
	}

	/** ¿Hay alguna suscripción viva de una pasarela de WooCommerce? */
	public static function wc_subs_alive() { if ( ! self::subs_alive() ) return false; $P = self::P(); foreach ( $P::services() as $sid ) if ( self::has_wc( $sid ) ) return true; return false; }

	/** ¿Se atiende Mi cuenta y el alta? Con Mercado Pago, sus credenciales; con una pasarela, que la tienda pueda cobrar aquí. */
	public static function reachable() { return self::working() || ( self::store_ok() && ( ! self::uses_mp() || self::wc_subs_alive() ) ); }

	/** ¿Todas las suscripciones vivas del servicio son de una pasarela de WooCommerce? */
	public static function only_wc_live( $id ) { $any = false; foreach ( self::subs( $id ) as $sub ) { if ( ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused', 'pending' ), true ) ) continue; if ( self::is_mp( $sub ) ) return false; $any = true; } return $any; }

	/** ¿Tiene alguna suscripción viva de una pasarela de WooCommerce? */
	public static function has_wc( $id ) { foreach ( self::subs( $id ) as $sub ) if ( ! self::is_mp( $sub ) && 'authorized' === ( $sub['status'] ?? '' ) ) return true; return false; }

	/** Para la revisión de cada hora: con suscripción viva y sin el «último aviso» (ésas sólo las barre la diaria). */
	private static function sweepable( $id ) { $ct = self::svc( $id, 'mp_cancel_tries' ); return self::has_live( $id ) && ! ( is_array( $ct ) && ! empty( $ct['final'] ) ); }

	/**
	 * Un servicio dado de baja con su suscripción todavía viva (Mercado Pago no confirmó la cancelación): lo que cobre se
	 * concilia y se reembolsa (sin pedirle nada al cliente) y se reintenta cancelar (revisión final 2, N5; ronda 4, N5).
	 * Tras el «ÚLTIMO AVISO» ya no se reintenta cancelar, pero la diaria sigue conciliando para reembolsar (revisión final 5).
	 */

	private static function sweep_cancelled( $id ) {
		foreach ( self::subs( $id ) as $part => $sub ) if ( in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused', 'pending' ), true ) ) self::reconcile_part( $id, $part );
		$ct = self::svc( $id, 'mp_cancel_tries' );
		if ( self::has_live( $id ) && empty( $ct['final'] ) ) self::run_cancel( $id );
	}

	public static function daily( $now = null ) {
		self::health_alerts();
		if ( ! empty( self::settings()['confirm_pending'] ) ) self::after_confirm();
		self::wc_pass( $now );
		if ( ! self::working() ) return;
		$P = self::P();
		$now = $now ? (int) $now : time();
		foreach ( $P::services() as $id ) {
			try {
				self::cancel_detached( $id );
				if ( self::confirming( $id ) ) continue; // lo atiende su propia conciliación (y la revisión de cada hora)
				// Un servicio dado de baja cuya suscripción no se pudo cancelar: se concilia (reembolsos) y se reintenta cancelar.
				if ( 'cancelled' === self::svc( $id, 'status' ) ) { if ( self::has_live( $id ) ) self::sweep_cancelled( $id ); continue; }
				if ( self::subs( $id ) ) self::reconcile( $id, $now );
				if ( self::inviting() ) self::maybe_invite( $id );
			} catch ( Throwable $e ) { $P::svc_log( $id, 'Renovación automática: error en la revisión diaria: ' . $e->getMessage() ); }
		}
	}

	/** Todo lo de un servicio: el estado allá, sus cuotas, el cobro que no llegó, el monto vigente y la reanudación. */
	public static function reconcile( $id, $now = null, $all_ages = false ) {
		if ( ! self::working() ) return;
		$now = $now ? (int) $now : time();
		self::retake( $id );
		// El servicio viejo de un dominio recontratado no debe seguir cobrando.
		$P = self::P();
		if ( ! $P::owns_account( $id ) && 'auto' === self::billing( $id ) ) { self::deactivate( $id, 'un servicio más nuevo del mismo dominio', false ); return; }
		$later = false;
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( in_array( (string) ( $sub['status'] ?? '' ), array( 'canceled', 'moved' ), true ) ) continue;
			// Sólo con la consulta completa se concluye algo (cobro que no llegó, monto, reanudación). Si Mercado Pago no
			// contestó bien (red, token, 404 tras cambiar de modo, respuesta rara), nada se le pide al cliente: se avisa al
			// dueño y la suspensión sigue retenida mientras dure (revisión final, A2).
			$k = self::reconcile_part( $id, $part, $all_ages );
			if ( 'later' === $k ) { $later = true; continue; } // una cuota espera a que corra la renovación anterior (R3)
			if ( 'ok' !== $k ) {
				self::trouble( $k, $id, $part );
				// Decisión del dueño («más alternativas de pago»): si no se puede consultar y la ventana de reintentos ya cerró,
				// el cliente recibe el enlace con todas las formas de pago (un cobro de Mercado Pago de ese periodo se reembolsa al
				// volver). Con un cobro que no cuadra no: ahí Mercado Pago sí cobró.
				$parts_k = self::parts( $id );
				if ( 'odd' !== $k && ! empty( $parts_k[ $part ] ) && self::covers( $id, $part, $parts_k[ $part ]['due'] ) && $now >= max( (int) $parts_k[ $part ]['due'], self::charge_date( $parts_k[ $part ]['due'], $parts_k[ $part ]['freq'], self::sub( $id, $part ) ) + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) && ! self::cycle_paid( $id, $part ) ) self::fallback( $id, $part, 'no se pudo consultar a Mercado Pago (' . $k . ')', $now, 'unknown' );
				continue;
			}
			self::trouble( 'ok', $id, $part );
			$parts = self::parts( $id );
			if ( empty( $parts[ $part ] ) ) continue;
			$info = $parts[ $part ];
			$sub = self::sub( $id, $part );
			// Pausada por nosotros para saltar un periodo ya pagado: se reanuda justo antes del siguiente cobro.
			if ( ! empty( $sub['skip_until'] ) && $now >= (int) $sub['skip_until'] ) {
				$r = ( new Digitalisimo_Hosting_Charger_Preapproval( self::api() ) )->resume( $sub, (int) $sub['skip_until'] );
				if ( 'ok' === $r['kind'] ) { unset( $sub['skip_until'] ); $sub['mp_status'] = 'authorized'; self::save_sub( $id, $part, $sub ); self::log( $id, 'suscripción reanudada para el cobro del ' . self::date( self::charge_date( $info['due'], $info['freq'], $sub ) ) . '.' ); }
			}
			if ( ! self::covers( $id, $part, $info['due'] ) ) continue;
			$charge = self::charge_date( $info['due'], $info['freq'], $sub );
			// Pagos automáticos: la tienda dispara el cobro en su fecha.
			if ( 'automatic' === ( $sub['type'] ?? '' ) && $now >= $charge && (int) ( $sub['charged_cycle'] ?? 0 ) !== (int) $info['due'] ) { self::store_charge( $id, $part, $info ); continue; }
			// Ningún cobro aprobado al cerrar la ventana de reintentos: ese periodo cae a manual.
			if ( $now >= $charge + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) { if ( ! self::cycle_paid( $id, $part ) ) self::fallback( $id, $part, 'no llegó ningún cobro aprobado de Mercado Pago', $now ); continue; }
			self::amount_sync( $id, $part, $info, $now );
		}
		// Mientras una cuota espera, no se suspende; al terminar la renovación anterior se vuelve a conciliar (N3).
		$l = self::svc( $id, 'mp_later' );
		if ( $later && ! is_array( $l ) ) self::set( $id, array( 'mp_later' => array( 't' => time(), 'all' => (bool) $all_ages ) ) );
		elseif ( $later && is_array( $l ) && empty( $l['t'] ) ) self::set( $id, array( 'mp_later' => array( 't' => time(), 'all' => (bool) $all_ages ) ) );
		elseif ( ! $later && is_array( $l ) && ! empty( $l['t'] ) ) self::set( $id, array( 'mp_later' => array() ) );
	}

	/**
	 * Un cobro reclamado que quedó a medias (PHP se cortó entre el reclamo y el pedido pagado): se retoma a los 10 minutos,
	 * sin cobrar de nuevo ni mandar enlace (revisión crítica, 2).
	 */
	private static function retake( $id ) {
		$c = self::svc( $id, 'mp_charges' );
		if ( ! is_array( $c ) ) return;
		// Con candado: dos conciliaciones a la vez (cada hora, diaria, aviso) no deben crear dos pedidos (revisión final 5).
		$pending = false; foreach ( $c as $row ) if ( 'applying' === ( $row['status'] ?? '' ) ) $pending = true;
		if ( ! $pending || ! self::lock( 'retake' . (int) $id ) ) return;
		try { self::retake_locked( $id ); } finally { self::unlock( 'retake' . (int) $id ); }
	}

	private static function retake_locked( $id ) {
		$c = self::svc( $id, 'mp_charges' );
		if ( ! is_array( $c ) ) return;
		foreach ( $c as $apid => $row ) {
			if ( 'applying' !== ( $row['status'] ?? '' ) || time() - (int) ( $row['t'] ?? 0 ) < 10 * MINUTE_IN_SECONDS ) continue;
			$part = (string) ( $row['part'] ?? 'main' );
			$order = null;
			foreach ( self::cycle_orders( $id, $part ) as $o ) { $m = $o->get_meta( '_digitalisimo_mp_charge' ); if ( is_array( $m ) && (string) ( $m['authorized_payment'] ?? '' ) === (string) $apid ) $order = $o; }
			$parts = self::parts( $id );
			if ( ! $order && ! empty( $parts[ $part ] ) ) $order = self::charge_order( $id, $part, $parts[ $part ], (float) ( $row['amount'] ?? 0 ), (string) ( $row['payment'] ?? '' ), (string) $apid );
			elseif ( $order && $order->needs_payment() ) $order->payment_complete( (string) ( $row['payment'] ?? '' ) );
			if ( ! $order ) {
				// No se puede completar (producto borrado, pedido que no se crea): un aviso al dueño, una vez (revisión final 6).
				if ( time() - (int) ( $row['t'] ?? 0 ) >= DAY_IN_SECONDS && empty( $row['alerted'] ) ) {
					self::record( $id, $apid, array( 'alerted' => time() ) );
					Digitalisimo_Hosting_Provisioning::alert_admin( 'cobro automático a medias sin pedido: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró ' . self::money( (float) ( $row['amount'] ?? 0 ) ) . ' (pago ' . ( $row['payment'] ?? '' ) . ') por ' . self::svc( $id, 'domain' ) . ', pero desde hace más de un día no se puede crear su pedido de renovación (¿producto borrado?). Se sigue intentando; para no esperar, renuévalo con «Registrar pago manual».' );
				}
				continue;
			}
			self::record( $id, $apid, array( 'status' => 'applied', 'order' => $order->get_id() ) );
			self::log( $id, 'se retomó el cobro ' . ( $row['payment'] ?? '' ) . ' que había quedado a medias: pedido #' . $order->get_id() . '.' );
		}
	}

	/** Lee la suscripción y sus cuotas recientes (lo aprobado que falte se aplica; un aviso perdido no deja a nadie sin renovar). */
	public static function reconcile_part( $id, $part, $all_ages = false ) {
		$sub = self::sub( $id, $part );
		if ( ! $sub || 'preapproval' !== ( $sub['type'] ?? 'preapproval' ) ) return 'ok';
		$api = self::api();
		$g = $api->get_preapproval( $sub['id'] );
		if ( 'ok' !== $g['kind'] ) return $g['kind'];
		self::apply_preapproval( $id, $part, (array) $g['data'] );
		$s = $api->search_authorized_payments( $sub['id'] );
		if ( 'ok' !== $s['kind'] ) return $s['kind'];
		$P = self::P();
		$worst = 'ok';
		$list = array_values( array_filter( (array) ( $s['data']['results'] ?? array() ), 'is_array' ) );
		usort( $list, function ( $a, $b ) { return strcmp( (string) ( $a['debit_date'] ?? '' ), (string) ( $b['debit_date'] ?? '' ) ); } );
		foreach ( $list as $ap ) {
			if ( ! is_array( $ap ) || empty( $ap['id'] ) || self::claimed( (string) $ap['id'] ) ) continue;
			// Un cobro viejo que ya se avisó como «no se aplica ni se reembolsa sola» lo resolvió el dueño: se respeta, también
			// en las conciliaciones sin límite (revisión final 7, 7).
			if ( $all_ages && get_option( 'digitalisimo_hosting_mp_old_' . $ap['id'] ) ) continue;
			$debit = isset( $ap['debit_date'] ) ? (int) strtotime( (string) $ap['debit_date'] ) : time();
			if ( ! $all_ages && 'approved' === ( $ap['payment']['status'] ?? '' ) && time() - $debit > self::RECENT_DAYS * DAY_IN_SECONDS ) {
				if ( ! get_option( 'digitalisimo_hosting_mp_old_' . $ap['id'] ) ) { update_option( 'digitalisimo_hosting_mp_old_' . $ap['id'], time(), false ); $P::alert_admin( 'cobro automático viejo sin aplicar: ' . self::svc( $id, 'domain' ), 'La conciliación encontró la cuota ' . sanitize_text_field( (string) $ap['id'] ) . ' de ' . self::svc( $id, 'domain' ) . ', aprobada el ' . self::date( $debit ) . ' y nunca aplicada. Por ser de hace más de ' . self::RECENT_DAYS . ' días no se aplica ni se reembolsa sola: revísala.' ); }
				continue;
			}
			// Lo que devuelve cada cuota cuenta: si no se pudo consultar su pago, no se concluye nada (revisión final 2, N2).
			$k = self::process_ap( $ap, 'conciliación' );
			// Una cuota por pasada: la siguiente se juzga cuando corrió la renovación de ésta (R3).
			if ( 'later' === $k ) { if ( 'ok' === $worst ) $worst = 'later'; break; }
			if ( 'ok' !== $k ) $worst = $k;
		}
		return $worst;
	}

	/** Días sin poder consultar tras los que el aviso al dueño pasa a URGENTE (el servicio sigue sin suspenderse solo). */
	const TROUBLE_URGENT_DAYS = 15;

	/** Los problemas de consulta por parte (los de antes, de todo el servicio, cuentan como de `main`). */
	public static function troubles( $id ) {
		$t = self::svc( $id, 'mp_trouble' );
		if ( ! is_array( $t ) ) return array();
		if ( isset( $t['since'] ) ) return array( 'main' => $t );
		return $t;
	}

	/**
	 * Anota (o borra) que la conciliación no pudo consultar a Mercado Pago, POR PARTE (el «ok» del dominio no borra el
	 * problema del hosting; revisión final 2, N3). Avisa al dueño una vez al día; pasados 15 días el aviso es URGENTE: el
	 * servicio no se suspende solo porque el cliente pudo haber pagado, lo decide el dueño.
	 */
	private static function trouble( $kind, $id, $part = 'main' ) {
		$P = self::P();
		$all = self::troubles( $id );
		if ( 'ok' === $kind ) { if ( isset( $all[ $part ] ) ) { unset( $all[ $part ] ); self::set( $id, array( 'mp_trouble' => $all ) ); } return; }
		$t = isset( $all[ $part ] ) && ! empty( $all[ $part ]['since'] ) ? $all[ $part ] : array( 'since' => time(), 'alerted' => 0 );
		// Un problema de red no pisa un cobro que no cuadra: Mercado Pago sí cobró y no se le debe pedir pagar (revisión final 8).
		if ( 'odd' !== ( $t['kind'] ?? '' ) || 'odd' === $kind ) $t['kind'] = $kind;
		$t['last'] = time();
		// También las fallas de red, 5xx y 429 a partir de 2 días (R5); pasados 30 días, un último aviso y después semanal.
		$age = time() - (int) $t['since'];
		$every = $age >= 30 * DAY_IN_SECONDS && ! empty( $t['final'] ) ? 7 * DAY_IN_SECONDS : DAY_IN_SECONDS;
		if ( ( 'net' !== $kind || $age >= 2 * DAY_IN_SECONDS ) && time() - (int) $t['alerted'] >= $every ) {
			$t['alerted'] = time();
			if ( $age >= 30 * DAY_IN_SECONDS ) $t['final'] = 1;
			$urgent = $age >= self::TROUBLE_URGENT_DAYS * DAY_IN_SECONDS;
			if ( 'odd' === $kind ) $P::alert_admin( ( $urgent ? 'URGENTE: ' : '' ) . 'cobro automático que no cuadra sin aplicar: ' . self::svc( $id, 'domain' ), 'Mercado Pago cobró la renovación automática de ' . self::svc( $id, 'domain' ) . ' (' . $part . '), pero el cobro no cuadra con la tienda (modo de prueba/producción, moneda o cuenta) y no se aplica. Mientras tanto no se le pide pagar al cliente ni se suspende el servicio. Revisa el modo y la cuenta de Mercado Pago' . ( self::official() ? ' en el plugin de Mercado Pago' : '' ) . '; si no se corrige, decide tú: reembolsa ese cobro desde Mercado Pago o registra el pago a mano.' );
			else $P::alert_admin( ( $urgent ? 'URGENTE: ' : '' ) . 'no se pudo consultar a Mercado Pago: ' . self::svc( $id, 'domain' ), 'La revisión diaria de la renovación automática de ' . self::svc( $id, 'domain' ) . ' (' . $part . ') no pudo consultar a Mercado Pago (' . $kind . ')' . ( $urgent ? ' desde hace más de ' . self::TROUBLE_URGENT_DAYS . ' días' : '' ) . '. Mientras tanto no se le pide pagar al cliente ni se suspende el servicio solo (pudo haber pagado). Revisa el access token y el modo en Digitalisimo → Hosting → Renovación automática' . ( $urgent ? '; si el cliente no pagó, suspéndelo a mano en WooCommerce → Servicios de hosting.' : '.' ) );
		}
		$all[ $part ] = $t;
		self::set( $id, array( 'mp_trouble' => $all ) );
	}

	/** Pagos automáticos: el cobro lo dispara la tienda (una vez por periodo, con clave de idempotencia). */
	private static function store_charge( $id, $part, array $info ) {
		$sub = self::sub( $id, $part );
		$amount = (float) ( $sub['amount'] ?? 0 );
		$r = self::charger( 'automatic' )->charge( $sub, $amount, self::currency(), self::ref( $id, $part ), Digitalisimo_Hosting_MercadoPago::idem( 'charge|' . $id . '|' . $part . '|' . (int) $info['due'] ) );
		if ( 'net' === $r['kind'] ) return;
		$sub['charged_cycle'] = (int) $info['due'];
		self::save_sub( $id, $part, $sub );
		$pay = (array) ( $r['data']['transactions']['payments'][0] ?? array() );
		if ( 'ok' !== $r['kind'] || empty( $pay['id'] ) ) { self::fallback( $id, $part, 'Pagos automáticos no cobró: ' . $r['message'] ); return; }
		$ap = array( 'id' => 'ord-' . sanitize_key( (string) ( $r['data']['id'] ?? $pay['id'] ) ), 'preapproval_id' => $sub['id'], 'status' => 'processed', 'debit_date' => gmdate( 'c' ), 'payment' => array( 'id' => (string) $pay['id'], 'status' => (string) ( $pay['status'] ?? '' ) ) );
		if ( 'approved' === $ap['payment']['status'] ) self::process_ap( $ap, 'cobro de la tienda' );
		elseif ( in_array( $ap['payment']['status'], array( 'rejected', 'cancelled' ), true ) ) self::fallback( $id, $part, 'la tarjeta rechazó el cobro (' . sanitize_text_field( (string) ( $pay['status_detail'] ?? '' ) ) . ')' );
	}

	/**
	 * El monto vigente (decisión del dueño: se cobra la tarifa vigente, avisando antes y nunca con pérdida). Si cambia, se
	 * avisa al cliente y el monto nuevo se pone en Mercado Pago tras el plazo del primer aviso del periodo (30 días en el
	 * anual, 15 en el trimestral, 10 en el mensual); una baja, en seguida. Nunca dentro de la ventana de un cobro.
	 */
	private static function amount_sync( $id, $part, array $info, $now ) {
		$P = self::P();
		$sub = self::sub( $id, $part );
		$want = self::estimate( $id, $part );
		if ( ! $sub || null === $want || $want <= 0 ) return;
		$cur = (float) ( $sub['amount'] ?? 0 );
		if ( ! self::is_mp( $sub ) ) { self::amount_sync_wc( $id, $part, $info, $now, $sub, $want ); return; }
		if ( abs( $want - $cur ) < 0.01 ) { if ( ! empty( $sub['pending_amount'] ) ) { unset( $sub['pending_amount'] ); self::save_sub( $id, $part, $sub ); } return; }
		$charge = self::charge_date( $info['due'], $info['freq'], $sub );
		$lead = $P::notice_days( $info['freq'] )[0];
		$pending = isset( $sub['pending_amount'] ) && is_array( $sub['pending_amount'] ) ? $sub['pending_amount'] : null;
		if ( ! $pending || abs( (float) $pending['amount'] - $want ) >= 0.01 ) {
			$sub['pending_amount'] = array( 'amount' => $want, 't' => $now );
			self::save_sub( $id, $part, $sub );
			$when = $want < $cur || $now + $lead * DAY_IN_SECONDS <= $charge - 2 * DAY_IN_SECONDS ? $charge : self::charge_date( self::next_due( $id, $info['due'], $info ), $info['freq'], $sub );
			self::log( $id, 'la tarifa del ' . self::part_label( $id, $info ) . ' cambió de ' . self::money( $cur ) . ' a ' . self::money( $want ) . '; se avisa al cliente y se aplica desde el cargo del ' . self::date( $when ) . '.' );
			self::mail( $id, 'Cambio en el monto de tu renovación: ' . self::svc( $id, 'domain' ), array( 'La tarifa de renovación de ' . self::svc( $id, 'domain' ) . ' (' . self::part_label( $id, $info ) . ') cambia de ' . self::money( $cur ) . ' a ' . self::money( $want ) . ', IVA incluido.', 'El nuevo monto se cargará a ' . self::card_text( $id ) . ' a partir del ' . self::date( $when ) . '.', 'Si prefieres no renovar automáticamente, puedes cambiar a pago con enlace o cancelar en Mi cuenta → Mis servicios.' ), array( 'Mis servicios', self::account_url() ) );
			return;
		}
		if ( $now >= $charge - 2 * DAY_IN_SECONDS && $now <= $charge + ( self::RETRY_DAYS + 1 ) * DAY_IN_SECONDS ) return;
		if ( $want > $cur && $now < (int) $pending['t'] + $lead * DAY_IN_SECONDS ) return;
		$r = self::charger_for( $sub )->set_amount( $sub, $want, self::currency() );
		if ( 'ok' !== $r['kind'] ) { self::log( $id, 'no se pudo poner el monto nuevo en Mercado Pago: ' . $r['message'] ); return; }
		$sub['amount'] = $want; unset( $sub['pending_amount'] );
		self::save_sub( $id, $part, $sub );
		self::log( $id, 'monto actualizado en Mercado Pago: ' . self::money( $want ) . '.' );
	}

	/**
	 * Con una pasarela se cobra el total del pedido de renovación del periodo. Ese pedido queda fijo desde su aviso (el de
	 * 30 días): si la tarifa cambia después, se aplica desde el periodo siguiente; si todavía no existe, desde este cobro. El
	 * correo dice el monto y la fecha que de verdad se cobrarán (revisión final 9, D).
	 */
	private static function amount_sync_wc( $id, $part, array $info, $now, array $sub, $want ) {
		$P = self::P();
		$oid = (int) self::svc( $id, 'main' === $part ? 'renewal_order' : 'domain_renewal_order' );
		$o = $oid && function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
		$frozen = $o && $o->needs_payment() ? round( (float) $o->get_total(), 2 ) : null;
		$cur = (float) ( $sub['amount'] ?? 0 );
		// Lo que se cobrará en este periodo es el pedido (si ya existe).
		if ( null !== $frozen && abs( $frozen - $cur ) >= 0.01 ) { $sub['amount'] = $frozen; self::save_sub( $id, $part, $sub ); $cur = $frozen; }
		if ( abs( $want - $cur ) < 0.01 ) { if ( ! empty( $sub['pending_amount'] ) ) { unset( $sub['pending_amount'] ); self::save_sub( $id, $part, $sub ); } return; }
		$pending = isset( $sub['pending_amount'] ) && is_array( $sub['pending_amount'] ) ? $sub['pending_amount'] : null;
		if ( $pending && abs( (float) $pending['amount'] - $want ) < 0.01 ) return;
		$charge = self::charge_date( $info['due'], $info['freq'], $sub );
		$when = null === $frozen && $charge > $now ? $charge : self::charge_date( self::next_due( $id, $info['due'], $info ), $info['freq'], $sub );
		$sub['pending_amount'] = array( 'amount' => $want, 't' => $now );
		if ( null === $frozen && $charge > $now ) $sub['amount'] = $want;
		self::save_sub( $id, $part, $sub );
		self::log( $id, 'la tarifa del ' . self::part_label( $id, $info ) . ' cambia de ' . self::money( $cur ) . ' a ' . self::money( $want ) . '; se cobra desde el cargo del ' . self::date( $when ) . '.' );
		self::mail( $id, 'Cambio en el monto de tu renovación: ' . self::svc( $id, 'domain' ), array( 'La tarifa de renovación de ' . self::svc( $id, 'domain' ) . ' (' . self::part_label( $id, $info ) . ') cambia de ' . self::money( $cur ) . ' a ' . self::money( $want ) . ', IVA incluido.', 'El nuevo monto se cargará a ' . self::card_text( $id ) . ' a partir del ' . self::date( $when ) . ( null !== $frozen ? '; el cargo de este periodo sigue siendo de ' . self::money( $frozen ) . '.' : '.' ), 'Si prefieres no renovar automáticamente, puedes cambiar a pago con enlace o cancelar en Mi cuenta → Mis servicios.' ), array( 'Mis servicios', self::account_url() ) );
	}

	/**
	 * El periodo se pagó por otro lado (enlace, «Registrar pago manual»): el siguiente cobro se mueve al periodo nuevo. Si
	 * Mercado Pago no lo mueve (sin verificar en sandbox), la suscripción se pausa hasta ese cobro y la revisión diaria la
	 * reanuda. Si aun así llegara un cobro de un periodo pagado, se reembolsa solo.
	 */
	public static function reschedule( $id ) {
		if ( ! self::working() || 'auto' !== self::billing( $id ) ) return;
		$parts = self::parts( $id );
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( 'authorized' !== ( $sub['status'] ?? '' ) || empty( $parts[ $part ] ) || ! self::is_mp( $sub ) ) continue; // una pasarela cobra según el vencimiento de hoy
			$info = $parts[ $part ];
			$target = self::charge_date( $info['due'], $info['freq'], $sub );
			if ( $target <= time() + HOUR_IN_SECONDS ) continue;
			if ( 'automatic' === ( $sub['type'] ?? '' ) ) { $sub['next'] = $target; self::save_sub( $id, $part, $sub ); continue; }
			$api = self::api();
			$g = $api->get_preapproval( $sub['id'] );
			$next = 'ok' === $g['kind'] && ! empty( $g['data']['next_payment_date'] ) ? (int) strtotime( (string) $g['data']['next_payment_date'] ) : 0;
			if ( $next && abs( $next - $target ) <= 2 * DAY_IN_SECONDS ) continue;
			$c = new Digitalisimo_Hosting_Charger_Preapproval( $api );
			$r = $c->reschedule( $sub, $target, Digitalisimo_Hosting_Provisioning::add_months( $target, 120 ) );
			$g2 = 'ok' === $r['kind'] ? $api->get_preapproval( $sub['id'] ) : null;
			$next2 = $g2 && 'ok' === $g2['kind'] && ! empty( $g2['data']['next_payment_date'] ) ? (int) strtotime( (string) $g2['data']['next_payment_date'] ) : 0;
			if ( $next2 && abs( $next2 - $target ) <= 2 * DAY_IN_SECONDS ) { $sub['next'] = $next2; self::save_sub( $id, $part, $sub ); self::log( $id, 'siguiente cobro movido al ' . self::date( $target ) . '.' ); continue; }
			$p = $c->pause( $sub, $target );
			if ( 'ok' === $p['kind'] ) { $sub['skip_until'] = $target - DAY_IN_SECONDS; $sub['mp_status'] = 'paused'; self::save_sub( $id, $part, $sub ); self::log( $id, 'Mercado Pago no movió la fecha: la suscripción queda en pausa hasta el ' . self::date( $sub['skip_until'] ) . ' para no cobrar el periodo ya pagado.' ); continue; }
			self::log( $id, 'no se pudo mover el siguiente cobro (' . $p['message'] . '); si llega un cobro de un periodo pagado se reembolsa solo.' );
		}
	}

	public static function on_renewed( $id, $order ) {
		if ( ! $order ) return;
		if ( self::METHOD !== $order->get_payment_method() ) { self::reschedule( $id ); return; }
		// Terminó la renovación de un cobro y quedó otra cuota esperando: se concilia ya, sin esperar a la siguiente pasada (N3).
		$l = self::svc( $id, 'mp_later' );
		if ( is_array( $l ) && ! empty( $l['t'] ) ) {
			$args = array( (int) $id, 0, ! empty( $l['all'] ) );
			if ( function_exists( 'as_enqueue_async_action' ) ) { if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( self::HOOK_SYNC, $args, Digitalisimo_Hosting_Provisioning::GROUP ) ) as_enqueue_async_action( self::HOOK_SYNC, $args, Digitalisimo_Hosting_Provisioning::GROUP ); }
			elseif ( function_exists( 'wp_schedule_single_event' ) ) wp_schedule_single_event( time(), self::HOOK_SYNC, $args );
		}
	}
	public static function on_manual_payment( $id, $result ) {
		// Retenido por la dirección sin confirmar: se anota, para no reembolsar luego el cobro que ese pago representa.
		$odd = false; foreach ( self::troubles( $id ) as $t ) if ( 'odd' === ( $t['kind'] ?? '' ) ) $odd = true;
		// También sin credenciales y con un cobro que no cuadra abierto: nunca reembolsar el único cobro (revisión final 6, 2).
		// Sin credenciales y con suscripción (viva o no): siempre, sin depender de la retención (revisión final 7, 4).
		if ( self::retained( $id ) || self::confirming( $id ) || $odd || ( '' === self::access_token() && self::subs( $id ) ) ) {
			$list = self::svc( $id, 'mp_manual_held' ); $list = is_array( $list ) ? $list : array();
			$list[] = array( 'order' => (int) ( $result['order'] ?? 0 ), 't' => time() );
			self::set( $id, array( 'mp_manual_held' => array_slice( $list, -6 ) ) );
			self::log( $id, 'pago manual registrado con la renovación automática retenida: si Mercado Pago cobró ese periodo, no se reembolsa solo (se avisa).' );
		}
		self::reschedule( $id ); // con la dirección sin confirmar no hace nada (no trabaja)
	}

	/** Baja del servicio en el panel: también se cancelan sus suscripciones (en segundo plano). */
	public static function on_service_cancelled( $id ) {
		if ( ! self::subs( $id ) ) return;
		if ( function_exists( 'as_enqueue_async_action' ) ) as_enqueue_async_action( self::HOOK_CANCEL, array( (int) $id ), Digitalisimo_Hosting_Provisioning::GROUP );
		else self::run_cancel( $id );
	}
	public static function run_cancel( $id ) {
		$r = self::deactivate( $id, 'la baja del servicio', false, false, false );
		if ( $r['ok'] || ! self::has_live( $id ) ) return;
		// No se pudo (sin token, dirección sin confirmar, Mercado Pago no contestó): se dice y la revisión diaria reintenta.
		$tries = self::svc( $id, 'mp_cancel_tries' ); $tries = is_array( $tries ) ? $tries : array( 'first' => time(), 'final' => 0 );
		if ( ! empty( $tries['final'] ) ) return;
		if ( time() - (int) self::svc( $id, 'mp_cancel_alert' ) < DAY_IN_SECONDS ) return;
		self::set( $id, array( 'mp_cancel_alert' => time() ) );
		$domain = self::svc( $id, 'domain' );
		// En una copia (dirección sin confirmar) NO se pide cancelar a mano: es la suscripción de un cliente real (R7).
		if ( self::site_moved() ) {
			self::set( $id, array( 'mp_cancel_tries' => $tries ) );
			Digitalisimo_Hosting_Provisioning::alert_admin( 'baja sin cancelar en Mercado Pago (dirección sin confirmar): ' . $domain, 'Diste de baja ' . $domain . ' en un sitio cuya dirección cambió y no está confirmada (' . self::site_ident() . '). Por eso NO se tocó su suscripción de Mercado Pago. Si esto es una copia, no hagas nada en Mercado Pago: es la suscripción de un cliente real del sitio original (y quita aquí el access token). Si es el sitio real, confirma la dirección en Digitalisimo → Hosting y la suscripción se cancela sola.' );
			return;
		}
		// Tras 14 días sin lograrlo (p. ej. una suscripción del otro modo, que aquí da 404), un último aviso y se deja de insistir.
		$final = time() - (int) $tries['first'] >= 14 * DAY_IN_SECONDS;
		if ( $final ) $tries['final'] = time();
		self::set( $id, array( 'mp_cancel_tries' => $tries ) );
		Digitalisimo_Hosting_Provisioning::alert_admin( ( $final ? 'ÚLTIMO AVISO: ' : '' ) . 'cancela a mano la renovación automática de ' . $domain, 'Diste de baja ' . $domain . ', pero su suscripción de Mercado Pago no se pudo cancelar ' . ( $final ? 'en 14 días' : 'ahora' ) . ' (' . $r['message'] . '). Mientras siga viva puede cobrarse (la revisión diaria sigue buscando esos cobros y los reembolsa). ' . ( $final ? 'Ya no se reintenta sola: cancélala en tu cuenta de Mercado Pago (Suscripciones).' : 'La revisión diaria lo vuelve a intentar; para no esperar, cancélala en tu cuenta de Mercado Pago (Suscripciones).' ) );
	}

	public static function on_blocked( $code ) {
		Digitalisimo_Hosting_Provisioning::alert_admin( 'Mercado Pago rechazó el access token', 'Mercado Pago respondió HTTP ' . (int) $code . ' con el access token de la renovación automática. Se detuvieron todas las llamadas (ningún cobro nuevo, ninguna consulta) hasta que haya un token correcto: ' . ( self::official() ? 'revisa las credenciales del plugin de Mercado Pago (WooCommerce → Ajustes → Pagos → Mercado Pago) y, ya corregidas, marca «Ya corregí la causa» en Digitalisimo → Hosting → Renovación automática.' : 'guárdalo en Digitalisimo → Hosting → Renovación automática.' ) );
	}

	// ── Ganchos en la renovación de siempre ─────────────────────────────────────────────────────────────────────

	/**
	 * Antes de cada aviso de vencimiento: si ese periodo lo cobra la renovación automática, el aviso dice cuándo y cuánto
	 * se cargará a qué tarjeta (y que puede pagar de otra forma o cancelar), sin enlace de pago. Si no, el de siempre.
	 */
	public static function pre_send( $pre, $order, $id, $type, $what, $expires ) {
		if ( null !== $pre ) return $pre;
		// La suscripción la tomó otra instalación: ésta no le pide pagar al cliente (lo atiende la otra; ronda 4, N1).
		if ( self::moved_away( $id ) ) return 'held';
		// Sin credenciales (dirección confirmada, no copia): la misma regla que hold(), en el mismo paso (revisión final 7, 5).
		if ( self::mp_blocked() && self::has_live_mp( $id ) && ! self::site_moved() && ! self::copy_here() ) {
			self::no_token_step( $id ); self::token_alert();
			$np = self::parts( $id ); $npart = 'domain' === $what && isset( $np['domain'] ) ? 'domain' : 'main';
			if ( isset( $np[ $npart ] ) && self::fell_back( $id, $npart, $np[ $npart ]['due'] ) ) return $pre; // el aviso de siempre, con enlace
			// Un periodo que no es de la suscripción (alta tardía): el aviso de siempre, con enlace (revisión final 9, A).
			if ( isset( $np[ $npart ] ) && ! self::in_sub_period( self::sub( $id, $npart ), $np[ $npart ]['due'] ) ) return $pre;
		}
		if ( 'auto' === self::billing( $id ) && ( self::retained( $id ) || self::confirming( $id ) ) ) {
			if ( self::site_moved() ) self::move_alert();
			self::token_alert();
			// Retenido, no enviado: no se anota como enviado (sale al confirmar o en la revisión siguiente; R2).
			$parts = self::parts( $id ); $part = 'domain' === $what && isset( $parts['domain'] ) ? 'domain' : 'main';
			$held = self::svc( $id, 'mp_held' ); $held = is_array( $held ) ? $held : array();
			if ( isset( $parts[ $part ] ) ) { $held[ $part ] = (int) $parts[ $part ]['due']; self::set( $id, array( 'mp_held' => $held ) ); }
			self::log( $id, 'aviso de vencimiento retenido: ' . ( self::held_no_token( $id ) ? 'no hay credenciales de Mercado Pago (' . self::token_cause() . ')' : 'la dirección del sitio cambió sin confirmarse' ) . ' y Mercado Pago pudo haber cobrado.' );
			return 'held';
		}
		if ( 'auto' !== self::billing( $id ) || ( ! self::working() && ! self::store_ok() ) ) return $pre; // covers() decide por tipo
		$parts = self::parts( $id );
		$part = 'domain' === $what && isset( $parts['domain'] ) ? 'domain' : 'main';
		if ( empty( $parts[ $part ] ) ) return $pre;
		$info = $parts[ $part ];
		if ( ! self::covers( $id, $part, $info['due'] ) ) return $pre;
		if ( isset( self::retries( $id )[ $part ] ) ) return true; // ya sabe que debe actualizar su tarjeta
		$sub = self::sub( $id, $part );
		$charge = self::charge_date( $info['due'], $info['freq'], $sub );
		// Con una pasarela se anuncia el total del pedido que se va a cobrar (revisión final 9, D).
		$amount = ! self::is_mp( $sub ) && $order && method_exists( $order, 'get_total' ) ? round( (float) $order->get_total(), 2 ) : (float) $sub['amount'];
		$first = $charge > time() ? 'El ' . self::date( $charge ) . ' cargaremos ' . self::money( $amount ) . ' (IVA incluido) a ' . self::card_text( $id ) . ' por la renovación de ' . self::svc( $id, 'domain' ) . ' (' . self::part_label( $id, $info ) . '), que vence el ' . self::date( $info['due'] ) . '.' : 'Estamos procesando el cargo de ' . self::money( $amount ) . ' a ' . self::card_text( $id ) . ' por la renovación de ' . self::svc( $id, 'domain' ) . '.';
		self::mail( $id, 'Próximo cargo de tu renovación: ' . self::svc( $id, 'domain' ), array( $first, 'No tienes que hacer nada. Si prefieres pagar de otra forma (OXXO, transferencia, depósito o tarjeta) o no renovar, cámbialo en Mi cuenta → Mis servicios antes de esa fecha.' ), array( 'Mis servicios', self::account_url() ) );
		return true;
	}

	/** No se suspende mientras la renovación automática cobra el periodo, ni antes de la gracia si cayó a manual. */
	public static function hold( $hold, $id, $now ) {
		if ( $hold ) return $hold;
		// La suspensión la decide la parte principal: si la cobra una pasarela, su ventana de reintentos manda aunque el
		// dominio sea de Mercado Pago y falten sus credenciales (partes mezcladas; revisión final 8).
		$m0 = self::sub( $id, 'main' ); $main_wc = $m0 && ! self::is_mp( $m0 ) && 'authorized' === ( $m0['status'] ?? '' );
		// Sin credenciales (dirección confirmada, no copia): el enlace y la gracia se ponen aquí mismo antes de decidir.
		if ( ! $main_wc && self::mp_blocked() && self::has_live_mp( $id ) && ! self::site_moved() && ! self::copy_here() ) {
			self::no_token_step( $id ); self::token_alert();
			$parts = self::parts( $id ); $fb = self::fallback_of( $id, 'main' ); $P = self::P(); $ms = self::sub( $id, 'main' );
			if ( $fb && ! empty( $parts['main'] ) && self::fell_back( $id, 'main', (int) $parts['main']['due'] ) ) {
				$end = (int) $fb['at'] + $P::grace_for( $parts['main']['freq'], (int) ( Digitalisimo_Hosting::settings()['grace_days'] ?? 7 ) ) * DAY_IN_SECONDS;
				self::grace_reminder( $id, 'main', $fb, $end, (int) $now );
				return (int) $now < $end;
			}
			if ( ! $ms || ! self::is_mp( $ms ) || ! in_array( (string) ( $ms['status'] ?? '' ), array( 'authorized', 'paused' ), true ) ) return $hold;
			if ( ! empty( $parts['main'] ) && ! self::in_sub_period( $ms, $parts['main']['due'] ) ) return $hold; // alta tardía: lo de siempre
			return true; // todavía no llega su vencimiento
		}
		if ( ! $main_wc && self::retained( $id ) ) { self::move_alert(); self::token_alert(); return true; }
		// Conciliación pendiente tras confirmar la dirección (N2), otra instalación atiende la suscripción (N1), o una cuota
		// cobrada espera a que corra la renovación anterior (N3: dos o más periodos acumulados).
		if ( self::confirming( $id ) || self::moved_away( $id ) || self::later_hold( $id ) ) return true;
		// Una pasarela de WooCommerce no depende de las credenciales de Mercado Pago; Mercado Pago sí.
		$msub = self::sub( $id, 'main' ); $wc = $msub && ! self::is_mp( $msub );
		if ( '' === self::access_token() && ! $wc ) return $hold;
		if ( 'auto' !== self::billing( $id ) || ( $wc ? ! self::wc_store_ok() : ! self::working() ) ) return $hold;
		// Pasarela con el pedido del periodo «en espera» (cobro sin confirmar): no se suspende a quien pudo haber pagado; el
		// dueño recibe aviso diario hasta resolverlo (revisión final 9).
		if ( $wc ) { $ro = (int) self::svc( $id, 'renewal_order' ); $roo = $ro && function_exists( 'wc_get_order' ) ? wc_get_order( $ro ) : null; if ( $roo && 'on-hold' === $roo->get_status() && $roo->get_meta( '_digitalisimo_wc_uncertain' ) ) return true; }
		$P = self::P();
		$parts = self::parts( $id );
		if ( empty( $parts['main'] ) ) return $hold;
		$due = (int) $parts['main']['due'];
		$grace = $P::grace_for( $parts['main']['freq'], (int) ( Digitalisimo_Hosting::settings()['grace_days'] ?? 7 ) );
		// Mientras Mercado Pago cobra y reintenta, pero con tope: si la revisión diaria no corrió (cron perdido, API caída),
		// al cerrar la ventana de reintentos más la gracia se suspende como siempre (revisión crítica, 5).
		if ( self::covers( $id, 'main', $due ) ) {
			// Sin poder consultar a Mercado Pago no se sabe si cobró: se retiene mientras dure (el dueño ya tiene el aviso).
			$tr = self::troubles( $id )['main'] ?? null;
			if ( is_array( $tr ) && ! empty( $tr['last'] ) && time() - (int) $tr['last'] < 2 * DAY_IN_SECONDS ) return true;
			return (int) $now < self::charge_date( $due, $parts['main']['freq'], self::sub( $id, 'main' ) ) + ( self::RETRY_DAYS + 1 + $grace ) * DAY_IN_SECONDS;
		}
		$fb = self::fallback_of( $id, 'main' );
		if ( $fb && self::fell_back( $id, 'main', $due ) ) { self::grace_reminder( $id, 'main', $fb, (int) $fb['at'] + $grace * DAY_IN_SECONDS, (int) $now ); return (int) $now < (int) $fb['at'] + $grace * DAY_IN_SECONDS; } // con recordatorio antes de suspender (revisión final 9)
		return $hold;
	}

	/** Un recordatorio (una vez) antes de suspender a quien recibió el enlace sin poder confirmar el cobro automático. */
	private static function grace_reminder( $id, $part, array $fb, $end, $now ) {
		if ( ! empty( $fb['reminded'] ) || $now < $end - 2 * DAY_IN_SECONDS || $now >= $end || self::cycle_paid( $id, $part ) ) return;
		$all = self::svc( $id, 'mp_fallback' ); $all = is_array( $all ) ? $all : array();
		if ( isset( $all[ $part ] ) ) { $all[ $part ]['reminded'] = time(); self::set( $id, array( 'mp_fallback' => $all ) ); }
		$P = self::P();
		$order = 'main' === $part ? $P::renewal_order( $id ) : $P::domain_renewal_order( $id );
		$url = $order && $order->needs_payment() ? $order->get_checkout_payment_url() : self::account_url();
		self::mail( $id, 'Recordatorio: paga tu renovación: ' . self::svc( $id, 'domain' ), array( 'Tu servicio ' . self::svc( $id, 'domain' ) . ' se suspenderá el ' . self::date( $end ) . ' si no se registra el pago de su renovación.', 'Págala con la forma que prefieras: tarjeta, OXXO, transferencia, depósito o las demás formas de pago de la tienda. Si ya se te hizo el cargo automático y además pagas aquí, te devolvemos el cargo duplicado.' ), array( 'Pagar la renovación', $url ) );
	}

	/** ¿Alguna suscripción del servicio la tomó otra instalación? */
	public static function moved_away( $id ) { foreach ( self::subs( $id ) as $sub ) if ( 'moved' === ( $sub['status'] ?? '' ) ) return true; return false; }

	/** ¿Una cuota ya cobrada espera a que corra la renovación anterior? (Hasta 7 días: después decide la revisión de siempre.) */
	public static function later_hold( $id ) { $l = self::svc( $id, 'mp_later' ); return is_array( $l ) && ! empty( $l['t'] ) && time() - (int) $l['t'] < 7 * DAY_IN_SECONDS; }

	/** En el aviso con enlace (renovación manual): una línea que invita a la automática, sin forzarla. */
	public static function email_extra( $extra, $order, $data, $plain = false ) {
		if ( ! self::inviting() || ! ctype_digit( (string) ( $data['type'] ?? '' ) ) || ! $order ) return $extra;
		$id = (int) $order->get_meta( Digitalisimo_Hosting_Provisioning::META_RENEWAL );
		if ( ! $id || 'auto' === self::billing( $id ) || ! (int) self::svc( $id, 'customer' ) ) return $extra;
		$text = '¿Prefieres que se renueve solo? Activa la renovación automática con tu tarjeta en Mi cuenta → Mis servicios. Es opcional: siempre puedes pagar con el enlace.';
		return $extra . ( $plain ? "\n" . $text . ' ' . self::account_url() . "\n" : '<p>' . esc_html( $text ) . ' <a href="' . esc_url( self::account_url() ) . '">Mis servicios</a></p>' );
	}

	// ── Invitaciones ────────────────────────────────────────────────────────────────────────────────────────────

	/** Los servicios nuevos (desde el encendido) reciben una invitación, una vez. Nunca se cobra sin autorización. */
	private static function maybe_invite( $id ) {
		$since = (int) self::settings()['since'];
		if ( ! $since || 'auto' === self::billing( $id ) || self::svc( $id, 'mp_invited' ) || 'active' !== self::svc( $id, 'status' ) ) return;
		if ( (int) self::svc( $id, 'created' ) < $since || ! (int) self::svc( $id, 'customer' ) || ! self::parts( $id ) ) return;
		self::invite( $id );
	}

	public static function invite( $id ) {
		if ( ! self::parts( $id ) || 'auto' === self::billing( $id ) ) return false;
		self::set( $id, array( 'mp_invited' => time() ) );
		self::log( $id, 'invitación enviada a ' . self::svc( $id, 'email' ) . '.' );
		return self::mail( $id, '¿Quieres que ' . self::svc( $id, 'domain' ) . ' se renueve solo?', array( 'Puedes activar la renovación automática de ' . self::svc( $id, 'domain' ) . ': autorizas tu tarjeta una vez y te avisamos antes de cada cargo.', 'Es opcional. Si prefieres, sigue pagando con el enlace que te mandamos antes de cada vencimiento (tarjeta, OXXO, transferencia o depósito). Nunca cobramos sin tu autorización.' ), array( 'Activar la renovación automática', self::account_url() ) );
	}

	// ── Correos ─────────────────────────────────────────────────────────────────────────────────────────────────

	public static function money( $v ) { return class_exists( 'Digitalisimo_Hosting_Finder' ) && method_exists( 'Digitalisimo_Hosting_Finder', 'money' ) ? Digitalisimo_Hosting_Finder::money( (float) $v ) : '$' . number_format( (float) $v, 2, '.', ',' ); }
	public static function date( $ts ) { return Digitalisimo_Hosting_Provisioning::date( $ts ); }

	/** Un correo al cliente del servicio, con la plantilla de WooCommerce si está (nunca lleva tokens ni claves). */
	private static function mail( $id, $subject, array $paragraphs, $button = null ) {
		$to = (string) self::svc( $id, 'email' );
		if ( '' === $to ) return false;
		$mailer = function_exists( 'WC' ) && WC() && method_exists( WC(), 'mailer' ) ? WC()->mailer() : null;
		if ( $mailer && method_exists( $mailer, 'wrap_message' ) && method_exists( $mailer, 'send' ) ) {
			$html = '';
			foreach ( $paragraphs as $p ) $html .= '<p>' . esc_html( $p ) . '</p>';
			if ( $button ) $html .= '<p><a class="button" href="' . esc_url( $button[1] ) . '">' . esc_html( $button[0] ) . '</a></p>';
			return (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $subject, $html ) );
		}
		$text = implode( "\n\n", $paragraphs ) . ( $button ? "\n\n" . $button[0] . ': ' . $button[1] : '' );
		return (bool) wp_mail( $to, $subject, $text );
	}

	// ── Mi cuenta → Mis servicios ───────────────────────────────────────────────────────────────────────────────

	/**
	 * ¿Este usuario ve Mi cuenta → Mis servicios? Si se ofrece a todos (encendida) o, apagada para clientes nuevos, si tiene
	 * una renovación automática viva: quien paga solo conserva ver, cambiar la tarjeta y cancelar (revisión final, M1).
	 */
	public static function self_service( $user_id ) {
		// Con la dirección sin confirmar, quien tiene una suscripción viva al menos la ve y la puede cancelar (sospechado R3).
		if ( ! self::reachable() && ! ( '' !== self::access_token() && self::site_moved() ) ) return false;
		if ( ! self::reachable() ) { foreach ( self::services_of( $user_id ) as $sid ) if ( self::has_live( $sid ) ) return true; return false; }
		if ( self::offered_to( $user_id ) ) return true;
		foreach ( self::services_of( $user_id ) as $sid ) if ( self::has_live( $sid ) ) return true;
		return false;
	}

	/** ¿El servicio tiene alguna suscripción viva (autorizada o pausada)? */
	public static function has_live_mp( $id ) {
		foreach ( self::subs( $id ) as $sub ) if ( self::is_mp( $sub ) && in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) ) return true;
		return false;
	}

	public static function has_live( $id ) {
		foreach ( self::subs( $id ) as $sub ) if ( in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused' ), true ) ) return true;
		return false;
	}

	public static function query_vars( $vars ) { if ( ( '' !== self::access_token() || ! self::uses_mp() || self::wc_subs_alive() ) && ( self::on() || self::subs_alive() ) ) $vars[ self::ENDPOINT ] = self::ENDPOINT; return $vars; }

	public static function menu_items( $items ) {
		if ( ! self::self_service( function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0 ) ) return $items;
		$out = array();
		foreach ( (array) $items as $k => $v ) { if ( 'customer-logout' === $k ) $out[ self::ENDPOINT ] = 'Mis servicios'; $out[ $k ] = $v; }
		if ( ! isset( $out[ self::ENDPOINT ] ) ) $out[ self::ENDPOINT ] = 'Mis servicios';
		return $out;
	}

	/** Las reglas de reescritura del endpoint, una vez por versión (al encender o actualizar). */
	public static function maybe_flush() {
		// La revisión diaria propia se reprograma sola si se perdió (revisión crítica, 5).
		if ( '' !== self::access_token() && ( ! empty( self::settings()['enabled'] ) || self::subs_alive() ) ) self::ensure_daily();
		if ( ! self::working() || ( ! self::on() && ! self::subs_alive() ) || get_option( 'digitalisimo_hosting_mp_rewrite' ) === self::ENDPOINT . '1' ) return;
		if ( function_exists( 'flush_rewrite_rules' ) ) flush_rewrite_rules( false );
		update_option( 'digitalisimo_hosting_mp_rewrite', self::ENDPOINT . '1', false );
	}

	/** Los servicios del usuario (sólo los suyos). */
	public static function services_of( $user_id ) {
		$P = self::P(); $out = array();
		if ( ! (int) $user_id ) return $out;
		foreach ( $P::services() as $id ) if ( (int) self::svc( $id, 'customer' ) === (int) $user_id && 'cancelled' !== self::svc( $id, 'status' ) ) $out[] = (int) $id;
		return $out;
	}

	public static function owns( $id, $user_id ) { $P = self::P(); return (int) $user_id > 0 && $P::is_service( $id ) && (int) self::svc( $id, 'customer' ) === (int) $user_id; }

	/** Lo que el cliente ve de cada servicio (también lo usa la prueba): nada de ids de Mercado Pago ni datos internos. */
	public static function view( $id ) {
		$P = self::P();
		$parts = self::parts( $id );
		$auto = 'auto' === self::billing( $id );
		$next = array();
		foreach ( $parts as $part => $info ) {
			$sub = self::sub( $id, $part );
			// Sólo lo que de verdad se va a cobrar: una pasarela en una instalación que no cobra no promete un cargo (revisión final 9, C).
			if ( $auto && $sub && 'authorized' === ( $sub['status'] ?? '' ) && ( self::is_mp( $sub ) || self::wc_store_ok() ) ) $next[] = ucfirst( self::part_label( $id, $info ) ) . ': ' . self::money( (float) $sub['amount'] ) . ' el ' . self::date( self::charge_date( max( (int) $info['due'], (int) ( $sub['first_due'] ?? 0 ) ), $info['freq'], $sub ) );
		}
		$pay = '';
		foreach ( array( 'main' => (int) self::svc( $id, 'renewal_order' ), 'domain' => (int) self::svc( $id, 'domain_renewal_order' ) ) as $part => $oid ) {
			$o = $oid ? wc_get_order( $oid ) : null;
			$covered = ( isset( $parts[ $part ] ) && self::covers( $id, $part, $parts[ $part ]['due'] ) ) || self::retained( $id ) || self::confirming( $id ) || self::moved_away( $id );
			if ( $o && $o->needs_payment() && ! $covered ) { $pay = $o->get_checkout_payment_url(); break; }
		}
		$dd = $P::domain_due( $id ); $exp = (int) self::svc( $id, 'expires' );
		return array(
			'id' => (int) $id, 'domain' => (string) self::svc( $id, 'domain' ),
			'plan' => $P::has_hosting( $id ) ? trim( (string) self::svc( $id, 'plan' ) . ' · ' . Digitalisimo_Hosting_Products::period_label( $P::service_period( $id ) ) ) : 'Dominio',
			'status' => 'suspended' === self::svc( $id, 'status' ) ? 'Suspendido' : 'Activo',
			'expires' => $exp ? self::date( $exp ) : '', 'domain_expires' => $dd && $P::has_hosting( $id ) && abs( $dd - $exp ) >= 2 * DAY_IN_SECONDS ? self::date( $dd ) : '',
			'billing' => $auto ? 'auto' : 'manual',
			'billing_text' => $auto ? ( $next ? 'Automática con ' . self::card_text( $id ) . '. Próximo cargo: ' . implode( '; ', $next ) : ( self::has_wc( $id ) ? 'Automática en pausa: por ahora cada periodo se paga con el enlace del aviso.' : 'Automática en pausa (desde tu cuenta de Mercado Pago): mientras siga así, cada periodo se paga con el enlace del aviso.' ) ) : 'Con enlace de pago: te avisamos antes de cada vencimiento y pagas con la forma que prefieras.',
			'parts' => array_keys( array_filter( $parts, function ( $i ) { return '' === $i['blocked']; } ) ),
			// Las partes sin suscripción autorizada (tras un alta parcial, p. ej. el dominio): se pueden activar después.
			'missing' => array_values( array_filter( array_keys( array_filter( $parts, function ( $i ) { return '' === $i['blocked']; } ) ), function ( $p ) use ( $id ) { $x = self::sub( $id, $p ); return ! $x || 'authorized' !== ( $x['status'] ?? '' ); } ) ),
			'blocked' => implode( ' ', array_filter( array_column( $parts, 'blocked' ) ) ),
			'pay_url' => $pay,
		);
	}

	public static function account_page() {
		if ( ! function_exists( 'get_current_user_id' ) || ! self::self_service( get_current_user_id() ) ) return;
		$ids = self::services_of( get_current_user_id() );
		echo '<div class="digitalisimo-mis-servicios">';
		if ( ! $ids ) { echo '<p>Todavía no tienes servicios de hosting o dominios.</p></div>'; return; }
		if ( self::test_gate() && self::offered_to() ) echo '<p class="dh-test" style="border-left:4px solid #dba617;padding:8px 12px">' . esc_html( self::uses_mp() ? 'Modo de prueba de Mercado Pago: sólo los administradores ven «Activar renovación automática» y los cargos son de prueba (no cobran de verdad, pero la renovación del servicio sí se aplica). Para ofrecerla a los clientes, pon el plugin de Mercado Pago en producción.' : 'Pasarela en prueba: sólo los administradores ven «Activar renovación automática». Si la pasarela está en su modo de prueba, sus cargos no son reales, pero la renovación del servicio sí se aplica. Para ofrecerla a los clientes, ponla en producción y márcala como probada en los ajustes.' ) . '</p>';
		if ( ! self::working() && self::site_moved() ) echo '<p class="dh-moved" style="border-left:4px solid #b32d2e;padding:8px 12px">' . esc_html( 'Este sitio está en revisión: por ahora sólo se puede cancelar la renovación automática, y cancelarla aquí cancela la real en Mercado Pago.' ) . '</p>';
		foreach ( $ids as $id ) {
			$v = self::view( $id );
			echo '<section class="dh-svc" data-service="' . (int) $id . '" data-parts="' . esc_attr( implode( ',', $v['parts'] ) ) . '" style="border:1px solid #ddd;border-radius:8px;padding:16px;margin:0 0 16px">';
			echo '<h3 style="margin-top:0">' . esc_html( $v['domain'] ) . '</h3>';
			echo '<p>' . esc_html( $v['plan'] ) . ' · ' . esc_html( $v['status'] ) . ( $v['expires'] ? ' · vence el ' . esc_html( $v['expires'] ) : '' ) . ( $v['domain_expires'] ? ' · dominio: ' . esc_html( $v['domain_expires'] ) : '' ) . '</p>';
			echo '<p><strong>Renovación:</strong> ' . esc_html( $v['billing_text'] ) . '</p>';
			if ( '' !== $v['blocked'] ) echo '<p class="description">' . esc_html( $v['blocked'] ) . '</p>';
			echo '<p>';
			if ( '' !== $v['pay_url'] ) echo '<a class="button" href="' . esc_url( $v['pay_url'] ) . '">Pagar la renovación</a> ';
			if ( 'manual' === $v['billing'] && $v['parts'] && self::offered_to() ) echo '<button type="button" class="button dh-open" data-op="activate">Activar renovación automática</button> ';
			if ( 'auto' === $v['billing'] && $v['missing'] && self::offered_to() ) echo '<button type="button" class="button dh-open" data-op="activate" data-parts="' . esc_attr( implode( ',', $v['missing'] ) ) . '">Activar también la renovación automática del ' . esc_html( in_array( 'domain', $v['missing'], true ) ? 'dominio' : 'hosting' ) . '</button> ';
			// Con la dirección sin confirmar sólo se ofrece cancelar (cambiar la tarjeta espera a que el sitio esté en orden).
			if ( ( 'auto' === $v['billing'] || self::has_live( $id ) ) && self::working() ) echo '<button type="button" class="button dh-open" data-op="card">Cambiar tarjeta</button> ';
			if ( 'auto' === $v['billing'] || self::has_live( $id ) ) echo '<button type="button" class="button dh-cancel" data-op="cancel">Pagar con enlace en lugar de automática</button>';
			echo '</p><p class="dh-msg" role="status" aria-live="polite"></p></section>';
		}
		$wc = self::charger();
		if ( $wc instanceof Digitalisimo_Hosting_Charger_WC ) {
			// Con una pasarela de WooCommerce: el cliente elige una de sus tarjetas guardadas en esa pasarela.
			$cards = $wc->tokens_of( get_current_user_id() );
			echo '<form id="dh-card-form" data-charger="wc" hidden style="border:1px solid #ccc;border-radius:8px;padding:16px;max-width:480px"><h3>Tu tarjeta</h3>';
			if ( $cards ) {
				echo '<p><label>Elige una de tus tarjetas guardadas<br><select id="dh-wc-token">';
				foreach ( $cards as $tid => $c ) echo '<option value="' . (int) $tid . '">' . esc_html( ucfirst( (string) $c['brand'] ) . ' •••• ' . (string) $c['last4'] . ( '' !== (string) $c['exp'] ? ' (' . (string) $c['exp'] . ')' : '' ) ) . '</option>';
				echo '</select></label></p>';
			}
			$add = function_exists( 'wc_get_account_endpoint_url' ) ? (string) wc_get_account_endpoint_url( 'add-payment-method' ) : '';
			echo '<p class="description">' . esc_html( $cards ? 'La tarjeta la guarda la pasarela de pago; nosotros sólo vemos la marca y los últimos 4 dígitos.' : 'Todavía no tienes tarjetas guardadas.' ) . ( '' !== $add ? ' <a href="' . esc_url( $add ) . '">' . esc_html( 'Agregar una tarjeta' ) . '</a>' : '' ) . '</p>';
			echo '<p>' . ( $cards ? '<button type="submit" class="button button-primary">Usar esta tarjeta</button> ' : '' ) . '<button type="button" class="button dh-close">Cancelar</button></p><p class="dh-form-msg" role="status" aria-live="polite"></p></form>';
			echo '</div>';
			$config = array( 'charger' => 'wc', 'publicKey' => '', 'rest' => function_exists( 'rest_url' ) ? rest_url( self::NS . '/autorenew' ) : '', 'nonce' => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '', 'confirmCancel' => '¿Pagar con enlace en lugar de renovación automática? Dejaremos de cobrar tu tarjeta guardada. Tu servicio sigue igual y te avisaremos antes de cada vencimiento.', 'moved' => false, 'confirmCancelMoved' => self::MOVED_CANCEL_TEXT );
			if ( function_exists( 'wp_enqueue_script' ) && defined( 'DIGITALISIMO_HOSTING_URL' ) ) {
				wp_enqueue_script( 'digitalisimo-hosting-autorenew', DIGITALISIMO_HOSTING_URL . 'assets/autorenew.js', array(), defined( 'DIGITALISIMO_HOSTING_VERSION' ) ? DIGITALISIMO_HOSTING_VERSION : null, true );
				wp_localize_script( 'digitalisimo-hosting-autorenew', 'digitalisimoAutorenew', $config );
			}
			return;
		}
		echo '<form id="dh-card-form" hidden style="border:1px solid #ccc;border-radius:8px;padding:16px;max-width:480px"><h3>Tu tarjeta</h3><p class="description">La tarjeta la guarda Mercado Pago; nosotros sólo vemos la marca y los últimos 4 dígitos. Se hace un cargo mínimo de validación que se devuelve.</p>';
		echo '<p><label>Nombre como aparece en la tarjeta<br><input type="text" id="dh-holder" autocomplete="cc-name" required></label></p>';
		echo '<p><label>Número de tarjeta</label><div id="dh-card-number" style="height:40px;border:1px solid #ccc;border-radius:4px;padding:0 8px"></div></p>';
		echo '<p><label>Vencimiento (MM/AA)</label><div id="dh-card-exp" style="height:40px;border:1px solid #ccc;border-radius:4px;padding:0 8px"></div></p>';
		echo '<p><label>Código de seguridad</label><div id="dh-card-cvv" style="height:40px;border:1px solid #ccc;border-radius:4px;padding:0 8px"></div></p>';
		echo '<p><button type="submit" class="button button-primary">Autorizar tarjeta</button> <button type="button" class="button dh-close">Cancelar</button></p><p class="dh-form-msg" role="status" aria-live="polite"></p></form>';
		echo '</div>';
		$config = array( 'publicKey' => self::public_key(), 'rest' => function_exists( 'rest_url' ) ? rest_url( self::NS . '/autorenew' ) : '', 'nonce' => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '', 'confirmCancel' => '¿Pagar con enlace en lugar de renovación automática? Cancelaremos el cargo automático en Mercado Pago. Tu servicio sigue igual y te avisaremos antes de cada vencimiento.', 'moved' => ! self::working() && self::site_moved(), 'confirmCancelMoved' => self::MOVED_CANCEL_TEXT );
		if ( function_exists( 'wp_enqueue_script' ) && defined( 'DIGITALISIMO_HOSTING_URL' ) ) {
			wp_enqueue_script( 'mercadopago-sdk', 'https://sdk.mercadopago.com/js/v2', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_script( 'digitalisimo-hosting-autorenew', DIGITALISIMO_HOSTING_URL . 'assets/autorenew.js', array( 'mercadopago-sdk' ), defined( 'DIGITALISIMO_HOSTING_VERSION' ) ? DIGITALISIMO_HOSTING_VERSION : null, true );
			wp_localize_script( 'digitalisimo-hosting-autorenew', 'digitalisimoAutorenew', $config );
		}
	}

	/** POST …/autorenew (cookie con nonce wp_rest): activar, cambiar tarjeta o volver al enlace. Sólo el dueño del servicio. */
	public static function account_action( $request ) {
		$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( ! $uid ) return self::rest( array( 'ok' => false, 'message' => 'Inicia sesión.' ), 401 );
		// Apagada (sin token, o de otro sitio): nada cambia ni se manda (revisión final, M2). Con la dirección sin confirmar,
		// sólo «cancelar» (el cliente decide sobre lo suyo).
		$moved_cancel = ! self::working() && '' !== self::access_token() && self::site_moved() && 'cancel' === sanitize_key( (string) $request->get_param( 'op' ) );
		if ( ! self::reachable() && ! $moved_cancel ) return self::rest( array( 'ok' => false, 'message' => 'La renovación automática no está disponible por ahora.' ), 503 );
		if ( ! Digitalisimo_Hosting::rate_limit( 'mp_account_' . $uid, 10, 10 * MINUTE_IN_SECONDS ) ) return self::rest( array( 'ok' => false, 'message' => 'Demasiados intentos. Espera unos minutos.' ), 429 );
		$id = absint( $request->get_param( 'service' ) );
		if ( ! self::owns( $id, $uid ) ) return self::rest( array( 'ok' => false, 'message' => 'Servicio no encontrado.' ), 404 );
		$op = sanitize_key( (string) $request->get_param( 'op' ) );
		// Con la dirección sin confirmar (¿una copia de prueba?), cancelar toca la suscripción REAL del cliente en Mercado
		// Pago: sólo con una segunda confirmación explícita, que la pantalla pide con un aviso claro (ronda 4, N4).
		if ( $moved_cancel && empty( $request->get_param( 'confirm_moved' ) ) ) return self::rest( array( 'ok' => false, 'moved' => true, 'message' => self::MOVED_CANCEL_TEXT ), 409 );
		$tokens = array();
		foreach ( (array) $request->get_param( 'tokens' ) as $part => $t ) if ( in_array( $part, array( 'main', 'domain' ), true ) && Digitalisimo_Hosting_MercadoPago::valid_id( $t ) ) $tokens[ $part ] = (string) $t;
		$brand = sanitize_key( (string) $request->get_param( 'brand' ) );
		if ( 'activate' === $op && ! self::offered_to( $uid ) ) return self::rest( array( 'ok' => false, 'message' => 'La renovación automática no está disponible por ahora.' ), 403 );
		if ( 'activate' === $op ) $r = self::activate( $id, $tokens, $brand );
		elseif ( 'card' === $op ) $r = self::change_card( $id, $tokens, $brand );
		elseif ( 'cancel' === $op ) $r = self::deactivate( $id, 'el cliente desde Mi cuenta', true, $moved_cancel );
		else return self::rest( array( 'ok' => false, 'message' => 'Acción no válida.' ), 400 );
		return self::rest( array( 'ok' => (bool) $r['ok'], 'message' => (string) $r['message'] ), (int) ( $r['status'] ?? ( $r['ok'] ? 200 : 400 ) ) );
	}

	/** Lo que se le dice a quien cancela con la dirección del sitio sin confirmar (N4). */
	const MOVED_CANCEL_TEXT = 'Atención: este sitio está en revisión (su dirección cambió y no se ha confirmado; puede ser una copia de prueba). Si continúas, se cancela tu renovación automática REAL en Mercado Pago y renovarás con enlace de pago. Si sólo estás probando una copia, no continúes.';

	/** Página de «gracias»: la invitación (opcional) a renovar solo. */
	public static function thankyou( $order_id ) {
		if ( ! self::inviting() || ! function_exists( 'wc_get_order' ) ) return;
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( Digitalisimo_Hosting_Provisioning::META_RENEWAL ) ) return;
		$items = Digitalisimo_Hosting_Provisioning::items( $order );
		if ( ! $items['hosting'] && ! $items['domains'] && ! $items['transfers'] ) return;
		echo '<section class="digitalisimo-autorenew-cta" style="border:1px solid #ddd;border-radius:8px;padding:16px;margin:16px 0"><h2>¿Quieres que se renueve solo?</h2><p>Cuando tu servicio quede listo, puedes activar la renovación automática con tu tarjeta en Mi cuenta → Mis servicios. Es opcional: también puedes renovar con el enlace que te mandaremos antes de cada vencimiento, con tarjeta, OXXO, transferencia o depósito.</p><p><a class="button" href="' . esc_url( self::account_url() ) . '">Mis servicios</a></p></section>';
	}

	// ── Panel: columna «Cobro», acciones y ajustes ──────────────────────────────────────────────────────────────

	/** La celda «Cobro» de WooCommerce → Servicios de hosting. */
	public static function admin_cell( $id ) {
		if ( 'auto' !== self::billing( $id ) ) {
			echo esc_html( 'Manual (enlace de pago)' ) . ( self::svc( $id, 'mp_invited' ) ? '<br><span class="description">' . esc_html( 'Invitado el ' . self::date( (int) self::svc( $id, 'mp_invited' ) ) ) . '</span>' : '' );
			return;
		}
		$parts = self::parts( $id ); $rows = array();
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( 'canceled' === ( $sub['status'] ?? '' ) || empty( $parts[ $part ] ) ) continue;
			$rows[] = ucfirst( self::part_label( $id, $parts[ $part ] ) ) . ': ' . self::money( (float) $sub['amount'] ) . ' el ' . self::date( self::charge_date( max( (int) $parts[ $part ]['due'], (int) ( $sub['first_due'] ?? 0 ) ), $parts[ $part ]['freq'], $sub ) ) . ( 'authorized' !== ( $sub['status'] ?? '' ) ? ' (' . $sub['status'] . ')' : '' ) . ( ! empty( $sub['semaphore'] ) ? ' · semáforo ' . $sub['semaphore'] : '' ) . ( ! empty( $sub['skip_until'] ) ? ' · en pausa hasta el ' . self::date( $sub['skip_until'] ) : '' ) . ( ! empty( $sub['pending_amount'] ) ? ' · monto nuevo avisado: ' . self::money( (float) $sub['pending_amount']['amount'] ) : '' );
		}
		echo '<strong>' . esc_html( 'Automático · ' . self::card_text( $id ) ) . '</strong>';
		foreach ( $rows as $r ) echo '<br><span class="description">' . esc_html( $r ) . '</span>';
		$fb = self::fallback_of( $id, 'main' );
		if ( $fb && self::fell_back( $id, 'main', (int) self::svc( $id, 'expires' ) ) ) echo '<br><span class="description">' . esc_html( 'Este periodo cayó a pago con enlace (' . self::date( (int) $fb['at'] ) . ').' ) . '</span>';
		if ( self::retries( $id ) ) echo '<br><span class="description">' . esc_html( 'Cobro rechazado; Mercado Pago reintenta.' ) . '</span>';
	}

	public static function nonce_action( $op, $id ) { return self::ADMIN_ACTION . '_' . $op . '_' . (int) $id; }

	private static function admin_button( $op, $id, $label, $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 4px 4px 0"' . ( $confirm ? ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ADMIN_ACTION ) . '"><input type="hidden" name="service" value="' . (int) $id . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		wp_nonce_field( self::nonce_action( $op, $id ), '_wpnonce', false );
		echo '<button type="submit" class="button button-small">' . esc_html( $label ) . '</button></form>';
	}

	/** Los botones de la fila del servicio. */
	public static function admin_buttons( $id ) {
		if ( 'cancelled' === self::svc( $id, 'status' ) ) return;
		// Sin credenciales, o con suscripciones del otro modo: sacarla de la automática sólo en el sitio (revisión final 6, 3).
		if ( self::detachable( $id ) ) self::admin_button( 'local_manual', $id, 'Pasar a pago con enlace (sólo en el sitio)', '¿Pasar ' . self::svc( $id, 'domain' ) . ' a pago con enlace? Desde aquí no se puede cancelar en Mercado Pago (no hay credenciales o la suscripción es del otro modo): cancélala también en tu cuenta de Mercado Pago (Suscripciones). El cliente recibe un aviso y renovará con el enlace de pago.' );
		if ( ! self::working() ) return;
		if ( self::subs( $id ) ) self::admin_button( 'sync', $id, 'Sincronizar con Mercado Pago' );
		if ( 'auto' === self::billing( $id ) ) self::admin_button( 'cancel_auto', $id, 'Pasar a pago con enlace', '¿Cancelar la renovación automática de ' . self::svc( $id, 'domain' ) . '? Se cancela en Mercado Pago (no se puede deshacer allá) y renovará con el enlace de pago. El cliente recibe un aviso.' );
		elseif ( self::inviting() && self::parts( $id ) && (int) self::svc( $id, 'customer' ) ) self::admin_button( 'invite', $id, self::svc( $id, 'mp_invited' ) ? 'Invitar otra vez a la renovación automática' : 'Invitar a la renovación automática' );
	}

	/** ¿Tiene suscripciones vivas que el sitio no puede cancelar en Mercado Pago (sin credenciales o de otro modo)? */
	public static function detachable( $id ) {
		if ( self::site_moved() || self::copy_here() ) return false; // en una copia o sin confirmar, nada (revisión final 7, 3)
		$cur = self::live() ? 'live' : 'test';
		foreach ( self::subs( $id ) as $sub ) {
			if ( ! self::is_mp( $sub ) || ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused', 'pending' ), true ) ) continue; // sólo Mercado Pago (revisión final 8, 6)
			if ( '' === self::access_token() || ( ! empty( $sub['mode'] ) && $cur !== $sub['mode'] ) ) return true;
		}
		return false;
	}

	/**
	 * «Pasar a pago con enlace (sólo en el sitio)»: las suscripciones quedan «separadas» (dejan de retener y de cobrarse
	 * aquí) y el servicio renueva con enlace. Si un cobro de ellas llega después, se concilia como siempre (se aplica o, si
	 * el periodo ya se pagó con enlace, se reembolsa). Cuando el sitio vuelve a poder (credenciales o modo), las cancela allá.
	 */
	public static function detach( $id ) {
		if ( ! self::detachable( $id ) ) return false;
		$cur = self::live() ? 'live' : 'test'; $n = 0;
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( ! self::is_mp( $sub ) || ! in_array( (string) ( $sub['status'] ?? '' ), array( 'authorized', 'paused', 'pending' ), true ) ) continue;
			if ( '' !== self::access_token() && ( empty( $sub['mode'] ) || $cur === $sub['mode'] ) ) continue;
			$sub['status'] = 'detached'; $sub['detached'] = time();
			self::save_sub( $id, $part, $sub ); $n++;
		}
		if ( ! $n ) return false;
		if ( ! self::has_live( $id ) && 'auto' === self::billing( $id ) ) self::to_manual( $id, 'pasada a pago con enlace por el administrador (sin poder cancelarla en Mercado Pago desde aquí)', true );
		return true;
	}

	/**
	 * Suscripciones reemplazadas por un alta nueva cuando todavía no se podían cancelar (separadas del otro modo): se
	 * concilian y se cancelan en cuanto el sitio puede (revisión final 7, sospechado).
	 */
	private static function cancel_retired( $id ) {
		$list = self::svc( $id, 'mp_retired' );
		if ( ! is_array( $list ) || ! $list ) return;
		$cur = self::live() ? 'live' : 'test'; $keep = array();
		foreach ( $list as $sub ) {
			if ( ! is_array( $sub ) || empty( $sub['id'] ) || ( ! empty( $sub['mode'] ) && $cur !== $sub['mode'] ) ) { $keep[] = $sub; continue; }
			// Antes de cancelarla, lo que cobró (sin límite de antigüedad): se aplica o, si el periodo ya se pagó, se reembolsa
			// (revisión final 8, 1). Sólo con la consulta completa se cancela.
			if ( 'ok' !== self::reconcile_retired( $id, $sub ) ) { $keep[] = $sub; continue; }
			$r = self::charger_for( $sub )->cancel( $sub );
			if ( 'api' === $r['kind'] ) { $g = self::api()->get_preapproval( $sub['id'] ); if ( 'ok' === $g['kind'] && 'canceled' === ( $g['data']['status'] ?? '' ) ) $r['kind'] = 'ok'; }
			if ( 'ok' === $r['kind'] ) self::log( $id, 'se canceló en Mercado Pago la suscripción reemplazada ' . $sub['id'] . '.' ); else $keep[] = $sub;
		}
		self::set( $id, array( 'mp_retired' => $keep ) );
	}

	/** Las cuotas aprobadas de una suscripción reemplazada se aplican o reembolsan como las de la vigente de esa parte. */
	private static function reconcile_retired( $id, array $sub ) {
		if ( ! self::is_mp( $sub ) || 'preapproval' !== ( $sub['type'] ?? 'preapproval' ) ) return 'ok';
		$s = self::api()->search_authorized_payments( (string) $sub['id'] );
		if ( 'ok' !== $s['kind'] ) return $s['kind'];
		$part = (string) ( $sub['part'] ?? 'main' );
		$worst = 'ok';
		foreach ( (array) ( $s['data']['results'] ?? array() ) as $ap ) {
			if ( ! is_array( $ap ) || empty( $ap['id'] ) || self::claimed( (string) $ap['id'] ) || 'approved' !== ( $ap['payment']['status'] ?? '' ) ) continue;
			if ( get_option( 'digitalisimo_hosting_mp_old_' . $ap['id'] ) ) continue; // ya resuelto por el dueño (revisión final 9)
			$k = self::apply_charge( $id, $part, $ap, 'conciliación' );
			if ( 'ok' !== $k ) $worst = $k;
		}
		return $worst;
	}

	/** Las suscripciones separadas se cancelan en Mercado Pago en cuanto el sitio puede (credenciales y modo). */
	private static function cancel_detached( $id ) {
		if ( ! self::working() ) return;
		$cur = self::live() ? 'live' : 'test';
		self::cancel_retired( $id );
		foreach ( self::subs( $id ) as $part => $sub ) {
			if ( 'detached' !== ( $sub['status'] ?? '' ) || ( ! empty( $sub['mode'] ) && $cur !== $sub['mode'] ) ) continue;
			// Antes de cancelarla, sus cobros (sin límite de antigüedad): se aplican o, si el periodo ya se pagó por otra vía,
			// se reembolsan. Sólo con la consulta completa se cancela (revisión final 7, 1).
			if ( 'ok' !== self::reconcile_part( $id, $part, true ) ) continue;
			$r = self::charger_for( $sub )->cancel( $sub );
			if ( 'api' === $r['kind'] ) { $g = self::api()->get_preapproval( $sub['id'] ); if ( 'ok' === $g['kind'] && 'canceled' === ( $g['data']['status'] ?? '' ) ) $r['kind'] = 'ok'; }
			if ( 'ok' !== $r['kind'] ) continue;
			$sub['status'] = 'canceled'; $sub['canceled'] = time();
			self::save_sub( $id, $part, $sub );
			self::log( $id, 'la suscripción separada del ' . $part . ' se canceló en Mercado Pago.' );
		}
	}

	/** Debajo de la tabla: invitar a todos los que renuevan con enlace y no han sido invitados. */
	public static function admin_footer() {
		if ( ! self::inviting() ) return;
		self::admin_button( 'invite_all', 0, 'Invitar a la renovación automática a todos los que pagan con enlace (sólo a quien no se invitó)', '¿Mandar la invitación a todos los clientes con renovación manual que aún no la recibieron? Nadie queda con cobro automático sin autorizarlo él mismo.' );
	}

	public static function admin_handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'No tienes permiso.', 403 );
		$id = absint( $_POST['service'] ?? 0 );
		$op = sanitize_key( (string) ( $_POST['op'] ?? '' ) );
		if ( ! in_array( $op, array( 'sync', 'cancel_auto', 'invite', 'invite_all', 'local_manual' ), true ) ) wp_die( 'Acción no válida.', 400 );
		check_admin_referer( self::nonce_action( $op, $id ) );
		$P = self::P();
		$msg = '';
		if ( 'invite_all' === $op ) {
			$n = 0;
			if ( ! self::inviting() ) wp_die( 'Las invitaciones no se mandan en modo prueba.', 400 );
			foreach ( $P::services() as $sid ) if ( 'cancelled' !== self::svc( $sid, 'status' ) && 'auto' !== self::billing( $sid ) && ! self::svc( $sid, 'mp_invited' ) && (int) self::svc( $sid, 'customer' ) && self::invite( $sid ) ) $n++;
			$msg = $n . ' invitaciones enviadas.';
		} else {
			if ( ! $P::is_service( $id ) ) wp_die( 'Servicio no encontrado.', 404 );
			if ( 'sync' === $op ) { $msg = self::reclaim( $id ) . 'Sincronizado con Mercado Pago.'; self::reconcile( $id ); }
			elseif ( 'invite' === $op ) $msg = self::inviting() && self::invite( $id ) ? 'Invitación enviada.' : 'No se pudo enviar la invitación.';
			elseif ( 'local_manual' === $op ) $msg = self::detach( $id ) ? 'Pasó a pago con enlace en el sitio. Cancela su suscripción también en tu cuenta de Mercado Pago.' : 'No había nada que pasar a pago con enlace.';
			else { $r = self::deactivate( $id, 'el administrador' ); $msg = $r['message']; }
			$P::svc_log( $id, 'Acción manual «' . $op . '» de renovación automática.' );
		}
		if ( function_exists( 'set_transient' ) ) set_transient( 'digitalisimo_hosting_manual_msg_' . (int) get_current_user_id(), array( 'success', $msg ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=digitalisimo-hosting-services&done=manual' ) );
		exit;
	}

	public static function admin_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_woocommerce' ) ) return;
		$sub = (string) ( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $sub, array( 'digitalisimo-hosting', 'digitalisimo-hosting-services' ), true ) ) return;
		$msgs = array();
		// Con suscripciones vivas, lo que deja de atenderlas se dice en grande (Mercado Pago sigue cobrando).
		$alive = self::subs_alive();
		if ( self::store_ok() && ! self::wc_store_ok() && self::wc_subs_alive() ) $msgs[] = 'esta instalación cambió de base de datos o de carpeta (¿una copia o un respaldo restaurado?): no cobra con la pasarela las tarjetas guardadas de los clientes. Si ésta es la tienda real, márcalo en Digitalisimo → Hosting → Renovación automática («Esta instalación es la que cobra con la pasarela»).';
		if ( self::copy_here() ) $msgs[] = 'esta instalación está marcada como copia («Esta instalación es una copia»): no toca Mercado Pago, y los servicios con renovación automática no reciben enlaces de pago ni se suspenden. Si este es el sitio real, desmarca la casilla en Digitalisimo → Hosting → Renovación automática.';
		elseif ( $alive && '' === self::access_token() ) $msgs[] = 'no hay access token ' . ( self::live() ? 'de producción' : 'de prueba' ) . ' y hay renovaciones automáticas vivas: ' . self::token_cause() . '. Mercado Pago sigue cobrándolas y el sitio NO las aplica; mientras tanto esos servicios no reciben enlaces de pago ni se suspenden.';
		if ( $alive && '' !== self::access_token() && self::modes_alive() && ! in_array( self::live() ? 'live' : 'test', self::modes_alive(), true ) ) $msgs[] = 'cambiaste al modo ' . ( self::live() ? 'producción' : 'prueba' ) . ' y hay renovaciones automáticas vivas del otro modo: sus cobros no se aplican hasta que vuelvas a ese modo.';
		if ( $alive && ! self::site_ok() && ! self::copy_here() ) $msgs[] = 'la dirección del sitio cambió desde que se guardaron sus ajustes (¿es una copia?): no se concilia, aplica ni reembolsa nada, y esos servicios no reciben enlaces de pago ni se suspenden. Tampoco se cancela nada, salvo que el propio cliente lo pida desde Mi cuenta con una segunda confirmación (eso cancela su suscripción real). Si esto es una copia, quita aquí el access token de Mercado Pago o marca «Esta instalación es una copia» (Digitalisimo → Hosting → Renovación automática) y no la confirmes. Si es el sitio real, escribe la dirección nueva en «Confirmar la dirección» y guarda.';
		// Apagar «Ofrecer» no cancela lo que ya cobra Mercado Pago: se sigue atendiendo, y se dice.
		if ( empty( self::settings()['enabled'] ) ) { if ( self::working() && self::subs_alive() ) $msgs[] = 'está apagada para clientes nuevos, pero hay renovaciones automáticas vivas en Mercado Pago que siguen cobrando (y se siguen aplicando). Para detenerlas, usa «Pasar a pago con enlace» en cada servicio de WooCommerce → Servicios de hosting.'; }
		else {
			if ( '' === self::access_token() && ! self::copy_here() ) $msgs[] = ( self::official_active() ? 'El plugin de Mercado Pago no tiene credenciales de ' . ( self::live() ? 'producción' : 'prueba' ) . ' (ni hay aquí unas propias)' : 'Falta el access token de ' . ( self::live() ? 'producción' : 'prueba' ) ) . ': la renovación automática no corre.';
			if ( self::api()->stopped() ) $msgs[] = 'Mercado Pago rechazó el access token: se detuvieron todos los cobros automáticos hasta que guardes uno correcto.';
			$b = get_option( 'digitalisimo_hosting_mp_badsig', array() );
			if ( is_array( $b ) && ( $b['day'] ?? '' ) === gmdate( 'Y-m-d' ) && (int) $b['n'] >= 10 ) $msgs[] = 'Hoy llegaron ' . (int) $b['n'] . ' avisos con firma inválida: revisa que la clave secreta sea la de la aplicación correcta (o alguien está probando el webhook).';
		}
		// Con la X de WordPress y el cierre recordado (ayudante de avisos de los siete plugins); vuelve si cambia el mensaje.
		foreach ( $msgs as $m ) {
			$html = '<p><strong>Renovación automática:</strong> ' . esc_html( $m ) . '</p>';
			if ( class_exists( 'Digitalisimo_Notices' ) ) Digitalisimo_Notices::show( Digitalisimo_Notices::site( 'hosting-mp-' . substr( md5( $m ), 0, 8 ) ), 'warning', $html, array( 'hash' => gmdate( 'Y-m-d' ), 'cap' => 'manage_woocommerce' ) );
			else echo '<div class="notice notice-warning is-dismissible">' . $html . '</div>';
		}
	}

	/**
	 * La sección «Renovación automática (Mercado Pago)» de Digitalisimo → Hosting (sus campos van en hosting_mp[…]). Con el
	 * plugin oficial de Mercado Pago activo y con credenciales, sólo dice qué cuenta usa y el interruptor «Ofrecer…»: nada de
	 * claves (pedido del dueño del 2026-11-30). Si no, los campos propios de siempre, como respaldo.
	 */
	public static function settings_section( $o = array() ) {
		$s = self::settings();
		$name = function ( $k ) { return 'hosting_mp[' . $k . ']'; };
		$official = self::official();
		echo '<h2>Renovación automática (Mercado Pago)</h2>';
		echo '<p class="description">El cliente elige en Mi cuenta → Mis servicios: renovación automática con su tarjeta (Mercado Pago cobra cada periodo, avisando antes) o manual con el enlace de pago y todas las formas de pago de la tienda. Vale para todos los periodos. La primera compra va por el checkout normal. Necesita la venta automática encendida.</p>';
		if ( $official ) {
			$site = self::official_site();
			echo '<p><strong>' . esc_html( 'Usando la cuenta del plugin de Mercado Pago (' . ( self::live() ? 'producción' : 'prueba' ) . ( $site ? ' · ' . $site[0] : '' ) . ').' ) . '</strong> ' . esc_html( 'No hay que poner claves: se toman de WooCommerce → Ajustes → Pagos → Mercado Pago, con su modo.' ) . '</p>';
			if ( $site && $site[1] !== self::currency() ) echo '<p class="description"><strong>' . esc_html( 'Ojo: la cuenta del plugin es de ' . $site[0] . ' (' . $site[1] . ') y la tienda cobra en ' . self::currency() . '. Mercado Pago no cobra en otra moneda: la renovación automática no se aplicará hasta que coincidan.' ) . '</strong></p>';
			if ( ! self::live() && 0 === strpos( self::access_token(), 'TEST-' ) ) echo '<p class="description">' . esc_html( 'Modo prueba: las suscripciones de Mercado Pago se prueban con las credenciales de un usuario de prueba (empiezan con APP_USR-); con las TEST- del plugin Mercado Pago puede rechazar el alta.' ) . '</p>';
		} elseif ( self::official_active() ) {
			echo '<p class="description">' . esc_html( 'El plugin de Mercado Pago está activo pero no tiene credenciales de ' . ( self::official_live() ? 'producción' : 'prueba' ) . ' (su modo actual). En cuanto las tenga, se usa su cuenta y estas claves sobran. Mientras tanto, las de abajo.' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html( 'Si instalas y configuras el plugin «Mercado Pago payments for WooCommerce», se usa su cuenta y no hace falta poner claves aquí. Sin él, pon las de tu aplicación de Mercado Pago.' ) . '</p>';
		}
		echo '<p><label><input type="hidden" name="' . esc_attr( $name( 'enabled' ) ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name( 'enabled' ) ) . '" value="1" ' . checked( ! empty( $s['enabled'] ), true, false ) . '> <strong>Ofrecer la renovación automática con tarjeta</strong></label></p>';
		// Con qué se cobra: Mercado Pago es una opción más; cualquier pasarela con cobro recurrente aparece aquí (decisión del dueño).
		$chargers = self::chargers();
		echo '<p><label><strong>Con qué se cobra la renovación automática</strong><br><select name="' . esc_attr( $name( 'charger' ) ) . '">';
		foreach ( $chargers as $k => $label ) echo '<option value="' . esc_attr( $k ) . '"' . ( $k === (string) $s['charger'] ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		echo '</select></label><br><span class="description">' . esc_html( 'Aparecen Mercado Pago y las pasarelas activas de WooCommerce que cobran con tarjeta guardada. Con una pasarela, el cliente elige una de sus tarjetas guardadas (Mi cuenta → Métodos de pago) y la tienda cobra en cada fecha; pruébala antes en su modo de prueba. Sea cual sea, el cliente siempre puede pagar con el enlace y todas las formas de pago.' ) . '</span></p>';
		if ( ! self::uses_mp() ) {
			// Una pasarela en prueba hasta que el dueño la marque: mientras, sólo quien administra la tienda la ve (revisión final 8, 3).
			$wcg = self::charger();
			if ( $wcg instanceof Digitalisimo_Hosting_Charger_WC && $wcg->in_sandbox() ) echo '<p class="description"><strong>' . esc_html( 'La pasarela está en su modo de prueba (sandbox): sus cobros no son reales, pero la renovación del servicio sí (se extiende y se renueva el dominio). Úsala sólo con servicios de prueba; no se puede marcar como probada ni ofrecer a clientes hasta ponerla en producción.' ) . '</strong></p>';
			echo '<p><label><input type="hidden" name="' . esc_attr( $name( 'wc_tested' ) ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name( 'wc_tested' ) ) . '" value="1" ' . checked( ! self::test_gate(), true, false ) . '> <strong>Ya probé esta pasarela: ofrecerla a los clientes</strong></label><br><span class="description">' . esc_html( 'Mientras no la marques, sólo los administradores ven «Activar renovación automática» (para probarla con su modo de prueba) y no se invita a los clientes.' ) . '</span></p>';
		}
		if ( ( ! self::uses_mp() || self::wc_subs_alive() ) && self::store_ok() && ! self::wc_store_ok() ) echo '<p><label><input type="checkbox" name="' . esc_attr( $name( 'charging_here' ) ) . '" value="1"> <strong>' . esc_html( 'Esta instalación es la que cobra con la pasarela' ) . '</strong></label><br><span class="description">' . esc_html( 'Esta instalación cambió de base de datos o de carpeta (¿una copia, un respaldo restaurado o una mudanza?), así que no cobra tarjetas guardadas. Márcala sólo si ésta es la tienda real; en una copia, déjala sin marcar.' ) . '</span></p>';
		echo '<p class="description">' . esc_html( 'Sin configurar nada en Mercado Pago: cada hora se revisan los servicios cerca de su fecha de cobro y una vez al día todos. La primera alta confirma que la cuenta acepta Suscripciones; si Mercado Pago la rechaza, te llega un correo con el motivo.' ) . '</p>';
		if ( ! $official ) {
			echo '<p><label><strong>Modo</strong><br><select name="' . esc_attr( $name( 'mode' ) ) . '"><option value="test"' . ( 'live' !== $s['mode'] ? ' selected' : '' ) . '>Prueba (credenciales de prueba)</option><option value="live"' . ( 'live' === $s['mode'] ? ' selected' : '' ) . '>Producción (cobros reales)</option></select></label></p>';
			self::key_fields( $s, $name, array( 'live_public_key' => 'Clave pública de producción', 'live_access_token' => 'Access token de producción', 'test_public_key' => 'Clave pública de prueba', 'test_access_token' => 'Access token de prueba' ) );
		}
		$url = function_exists( 'rest_url' ) ? rest_url( self::NS . '/mercadopago' ) : '';
		echo '<details' . ( '' !== self::webhook_secret() ? ' open' : '' ) . '><summary><strong>Opcional: avisos inmediatos (webhook)</strong></summary>';
		echo '<p class="description">No hace falta: la revisión de cada hora trae los cobros. Si quieres que se apliquen al instante, en la aplicación de Mercado Pago (Tus integraciones → Webhooks → Configurar notificaciones) pega <code>' . esc_html( $url ) . '</code>, marca «Planes y suscripciones» y «Pagos», guarda y copia aquí la clave secreta. Sin clave secreta los avisos se ignoran.</p>';
		self::key_fields( $s, $name, array( 'webhook_secret' => 'Clave secreta del webhook' ) );
		echo '</details>';
		echo '<details><summary><strong>Ajustes avanzados</strong></summary>';
		foreach ( array( 'days_before' => array( 'Días antes del vencimiento en que se cobra', 'Para que quepan los reintentos de Mercado Pago (hasta 4 en 10 días). De fábrica 12.' ), 'days_before_monthly' => array( 'Días antes en el plan mensual', 'De fábrica 3.' ) ) as $k => $t ) echo '<p><label><strong>' . esc_html( $t[0] ) . '</strong><br><input type="number" min="1" max="' . ( 'days_before' === $k ? 60 : 20 ) . '" class="small-text" name="' . esc_attr( $name( $k ) ) . '" value="' . (int) $s[ $k ] . '"></label><br><span class="description">' . esc_html( $t[1] ) . '</span></p>';
		echo '<p><label><strong>Planes bianuales y trianuales con renovación automática</strong><br><select name="' . esc_attr( $name( 'long_periods' ) ) . '">';
		foreach ( self::LONG_PERIODS as $k => $label ) echo '<option value="' . esc_attr( $k ) . '"' . ( $k === $s['long_periods'] ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		echo '</select></label></p>';
		if ( Digitalisimo_Hosting_Charger_Automatic::allowed() && ! Digitalisimo_Hosting_Charger_Automatic::usable() ) echo '<p class="description"><strong>Pagos automáticos:</strong> la constante está definida, pero esta versión todavía no aplica sus cobros (falta verificar en sandbox la respuesta de /v1/orders). Se sigue cobrando con Suscripciones.</p>';
		echo '</details>';
		if ( self::api()->stopped() ) echo '<p><label><input type="checkbox" name="' . esc_attr( $name( 'unblock' ) ) . '" value="1"> <strong>Ya corregí la causa:</strong> volver a intentar con el mismo access token</label></p>';
		if ( self::copy_here() ) echo '<p><label><input type="hidden" name="' . esc_attr( $name( 'copy_here' ) ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name( 'copy_here' ) ) . '" value="1" checked> <strong>Esta instalación es una copia:</strong> no toca Mercado Pago en esta dirección (' . esc_html( self::site_ident() ) . ').</label></p>';
		elseif ( self::site_moved() && self::subs_alive() ) {
			echo '<p><label><strong>Confirmar la dirección:</strong> la dirección cambió de ' . esc_html( (string) ( $s['site_host'] ?? '' ) ?: 'la anterior' ) . ' a ' . esc_html( self::site_ident() ) . '. Si este es el sitio real, escríbela aquí tal cual y guarda. ' . esc_html( self::OLD_SITE_TEXT ) . ' <strong>Si esto es una copia, no escribas nada: quita el access token de arriba o marca la casilla de abajo.</strong><br><input type="text" class="regular-text" autocomplete="off" name="' . esc_attr( $name( 'confirm_site' ) ) . '" value="" placeholder="' . esc_attr( self::site_ident() ) . '"></label></p>';
			echo '<p><label><input type="hidden" name="' . esc_attr( $name( 'copy_here' ) ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name( 'copy_here' ) ) . '" value="1"> <strong>Esta instalación es una copia</strong> (staging, pruebas, respaldo): que no toque Mercado Pago ni avise.</label></p>';
		}
	}

	/** Campos de credenciales propias (enmascaradas; las de wp-config.php sólo se nombran). */
	private static function key_fields( array $s, $name, array $fields ) {
		foreach ( $fields as $k => $label ) {
			if ( defined( self::CONSTANTS[ $k ] ) ) { echo '<p><strong>' . esc_html( $label ) . '</strong><br><span class="description">Definida en wp-config.php (' . esc_html( self::CONSTANTS[ $k ] ) . ').</span></p>'; continue; }
			$secret = in_array( $k, self::SECRETS, true );
			$has = '' !== (string) ( $s[ $k ] ?? '' );
			echo '<p><label><strong>' . esc_html( $label ) . '</strong><br><input type="' . ( $secret ? 'password' : 'text' ) . '" class="regular-text" autocomplete="off" name="' . esc_attr( $name( $k ) ) . '" value="' . esc_attr( $secret ? ( $has ? Digitalisimo_Hosting::MASK : '' ) : (string) ( $s[ $k ] ?? '' ) ) . '"></label>';
			if ( $secret && $has ) echo '<br><label><input type="checkbox" name="' . esc_attr( $name( $k . '_remove' ) ) . '" value="1"> Quitar</label>';
			echo '</p>';
		}
	}

	/** Guarda la sección (la pantalla ya comprobó el nonce y la capacidad). */
	public static function settings_save() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$in = isset( $_POST['hosting_mp'] ) && is_array( $_POST['hosting_mp'] ) ? (array) wp_unslash( $_POST['hosting_mp'] ) : null;
		if ( null === $in ) return;
		self::store( $in );
	}

	/** Valida y guarda (sólo lo que llega). */
	public static function store( array $in ) {
		$o = get_option( self::OPTION, array() ); $o = is_array( $o ) ? $o : array();
		$old_token = self::access_token();
		$was = ! empty( $o['enabled'] );
		if ( array_key_exists( 'enabled', $in ) ) $o['enabled'] = empty( $in['enabled'] ) ? 0 : 1;
		if ( isset( $in['mode'] ) && in_array( $in['mode'], array( 'test', 'live' ), true ) ) $o['mode'] = $in['mode'];
		foreach ( array( 'live_public_key', 'test_public_key' ) as $k ) if ( array_key_exists( $k, $in ) ) $o[ $k ] = substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $in[ $k ] ), 0, 100 );
		foreach ( self::SECRETS as $k ) {
			if ( ! array_key_exists( $k, $in ) ) continue;
			$typed = trim( sanitize_text_field( str_replace( '•', '', (string) $in[ $k ] ) ) );
			if ( '' !== $typed ) $o[ $k ] = Digitalisimo_Hosting_Provisioning::encrypt( $typed );
			elseif ( ! empty( $in[ $k . '_remove' ] ) ) $o[ $k ] = '';
		}
		if ( isset( $in['days_before'] ) ) $o['days_before'] = max( 1, min( 60, absint( $in['days_before'] ) ) );
		if ( isset( $in['days_before_monthly'] ) ) $o['days_before_monthly'] = max( 1, min( 20, absint( $in['days_before_monthly'] ) ) );
		if ( isset( $in['long_periods'] ) && isset( self::LONG_PERIODS[ $in['long_periods'] ] ) ) $o['long_periods'] = $in['long_periods'];
		if ( isset( $in['charger'] ) && is_scalar( $in['charger'] ) && isset( self::chargers()[ (string) $in['charger'] ] ) ) $o['charger'] = (string) $in['charger'];
		// La instalación que cobra con pasarela: se anota al elegirla, o la adopta el dueño a propósito (copia o servidor nuevo).
		if ( ( 0 === strpos( (string) ( $o['charger'] ?? '' ), Digitalisimo_Hosting_Charger_WC::PREFIX ) && empty( $o['charging_install'] ) ) || ! empty( $in['charging_here'] ) ) $o['charging_install'] = self::install_id();
		// «Ya probé esta pasarela»: hasta entonces se ofrece sólo a quien administra la tienda (revisión final 8, 3).
		if ( array_key_exists( 'wc_tested', $in ) && 0 === strpos( (string) ( $o['charger'] ?? '' ), Digitalisimo_Hosting_Charger_WC::PREFIX ) ) { $t = isset( $o['wc_tested'] ) && is_array( $o['wc_tested'] ) ? $o['wc_tested'] : array(); $g = substr( (string) $o['charger'], strlen( Digitalisimo_Hosting_Charger_WC::PREFIX ) ); if ( ! empty( $in['wc_tested'] ) && ! ( new Digitalisimo_Hosting_Charger_WC( $g ) )->in_sandbox() ) $t[ $g ] = time(); elseif ( empty( $in['wc_tested'] ) ) unset( $t[ $g ] ); $o['wc_tested'] = $t; }
		if ( ! $was && ! empty( $o['enabled'] ) ) $o['since'] = time();
		// Guardar los ajustes en ESTE sitio lo identifica. Con suscripciones vivas, una dirección nueva sólo se adopta con la
		// confirmación explícita (un clon que guarda sus ajustes no toma el lugar del sitio real; revisión final 2, N1).
		$moved = '' !== (string) ( $o['site'] ?? '' ) && ! hash_equals( (string) $o['site'], self::site_key() ) && ! hash_equals( (string) $o['site'], self::legacy_key() );
		// Confirmar exige ESCRIBIR la dirección nueva (una casilla se marca por error en una copia; revisión final 3, R6).
		$typed = isset( $in['confirm_site'] ) && is_scalar( $in['confirm_site'] ) ? self::site_ident( (string) $in['confirm_site'] ) : '';
		$confirmed = $moved && '' !== $typed && $typed === self::site_ident();
		// «Esta instalación es una copia»: no toca Mercado Pago en ESTA dirección (con la cuenta del plugin oficial no hay un
		// token propio que quitar). Se marca por dirección: confirmar la dirección la desmarca.
		// Sólo con la dirección cambiada (sin cambio no es una copia: en el sitio real dejaría de aplicar cobros; revisión
		// final 5, 2).
		if ( array_key_exists( 'copy_here', $in ) ) { if ( ! empty( $in['copy_here'] ) && $moved && ! $confirmed ) $o['copy_here'] = self::site_key(); else unset( $o['copy_here'] ); }
		if ( $confirmed ) unset( $o['copy_here'] );
		if ( ! $moved || ! self::subs_alive() || $confirmed ) {
			if ( $moved ) $o['site_history'] = array_values( array_unique( array_merge( (array) ( $o['site_history'] ?? array() ), array( (string) $o['site'] ) ) ) );
			$o['site'] = self::site_key(); $o['site_host'] = self::site_ident();
			if ( $moved ) delete_option( 'digitalisimo_hosting_mp_move_alert' );
		}
		// Confirmada la dirección, la conciliación de cada servicio se encola (nunca dentro de este guardado; ronda 4, N2) y
		// la marca va en la misma escritura que la dirección: si algo corta aquí, la revisión de cada hora la retoma.
		if ( $confirmed ) $o['confirm_pending'] = time();
		update_option( self::OPTION, $o, false );
		if ( $confirmed ) self::after_confirm();
		$new_token = self::access_token();
		if ( ! empty( $in['unblock'] ) || ( '' !== $new_token && ! hash_equals( $old_token, $new_token ) ) ) Digitalisimo_Hosting_MercadoPago::forget();
		if ( ! empty( $o['enabled'] ) ) self::ensure_daily();
		return $o;
	}
}
