<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-hosting-whois-lookup.php';

/**
 * Consulta WHOIS pública (pedido del propietario del 2026-12-29: «quiero que en .lat me pongas una landing page para hacer
 * búsquedas whois»). Sirve en cualquier sitio con Hosting, con o sin WooCommerce.
 *
 * - **Qué dice:** registrado o sin registrar, registrador, alta, vencimiento (con los días que faltan) y última
 *   modificación, servidores DNS, DNSSEC y los estados en palabras sencillas; el detalle técnico va plegado. Tres
 *   respuestas que nunca se confunden: «no está registrado», «no se pudo consultar» y «esa extensión no tiene consulta
 *   pública». De dónde salen y cuándo se da por libre un dominio: class-hosting-whois-lookup.php.
 * - **Privacidad:** nunca muestra al titular ni sus contactos (no se leen). Lo consultado se guarda poco tiempo con una
 *   clave irreversible y sin el nombre del dominio; no hay historial de lo que busca cada visitante.
 * - **Qué ofrece:** sólo lo que ya se vende (productos marcados como «Dominio» y su registrador): registrarlo u otras
 *   extensiones con el buscador de siempre, que se abre ahí mismo, o el producto de transferencia. Sin nada configurado no
 *   hay botones. Esta consulta no llama al registrador.
 * - **Punto público** POST digitalisimo-hosting/v1/whois: nonce o, en una página en caché, la cabecera propia desde el
 *   mismo sitio; límite por visitante y del sitio.
 * - **Dónde se pone:** [digitalisimo_whois] y el elemento «Consulta WHOIS» del editor atómico (`e-digitalisimo-whois`).
 *   `?dominio=ejemplo.com` abre la consulta hecha; esas direcciones llevan noindex.
 */
class Digitalisimo_Hosting_Whois {
	const NONCE  = 'digitalisimo_hosting_whois';
	const HANDLE = 'digitalisimo-hosting-whois';
	/** Cabecera propia: un navegador en otro sitio no la puede mandar sin el permiso CORS que la REST no da. */
	const HEADER = 'x-digitalisimo-whois';
	/** Consultas por minuto y por hora de un visitante (IP; en IPv6, su /64). */
	const RATE = 10;
	const RATE_HOUR = 60;
	/** Consultas a los registros por minuto y por hora de TODO el sitio (las que no salen de la caché). */
	const GLOBAL_MINUTE = 30;
	const GLOBAL_HOUR   = 400;
	/** Cuánto vale una respuesta: un registro cambia poco; uno libre lo puede tomar alguien. Los fallos no se guardan. */
	const KEEP = array( 'registered' => HOUR_IN_SECONDS, 'available' => 300 );
	/** Lo que es parte de una extensión de país y no un dominio (gob.ar, com.tr), además de los sufijos conocidos. */
	const SUFFIX_LABELS = array( 'com', 'net', 'org', 'edu', 'gob', 'gov', 'gub', 'mil', 'nom', 'co', 'ac' );
	const MONTHS = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );

	/** Estado (sin client/server, que sólo dicen quién lo puso) => array( título, explicación ). */
	const STATES = array(
		'ok'                 => array( 'Activo', 'El dominio funciona con normalidad y no tiene bloqueos.' ),
		'active'             => array( 'Activo', 'El dominio funciona con normalidad y no tiene bloqueos.' ),
		'connect'            => array( 'Activo', 'El dominio está registrado y funcionando.' ),
		'transferprohibited' => array( 'Protegido contra transferencias', 'No se puede cambiar de empresa registradora mientras tenga este candado. Quien lo administra puede quitarlo.' ),
		'deleteprohibited'   => array( 'Protegido contra borrado', 'Nadie puede eliminarlo por error o sin autorización.' ),
		'updateprohibited'   => array( 'Protegido contra cambios', 'Sus datos y sus DNS no se pueden modificar mientras tenga este candado.' ),
		'renewprohibited'    => array( 'Renovación bloqueada', 'Por ahora no se puede renovar. Hay que preguntarle a la empresa donde está registrado.' ),
		'hold'               => array( 'Suspendido', 'Está registrado, pero lo desconectaron: su página y su correo no funcionan.' ),
		'inactive'           => array( 'Sin servidores DNS', 'Está registrado, pero no apunta a ningún lado: no tiene página ni correo.' ),
		'addperiod'          => array( 'Recién registrado', 'Se registró hace unos días.' ),
		'autorenewperiod'    => array( 'Renovado automáticamente', 'Venció hace poco y el registro lo renovó. Su dueño todavía puede perderlo si no paga la renovación.' ),
		'renewperiod'        => array( 'Recién renovado', 'Se renovó hace unos días.' ),
		'transferperiod'     => array( 'Recién transferido', 'Cambió de empresa registradora hace unos días.' ),
		'redemptionperiod'   => array( 'Vencido, en rescate', 'Venció y lo dieron de baja. Sólo su dueño puede recuperarlo, por lo general pagando un cargo extra.' ),
		'pendingrestore'     => array( 'En recuperación', 'Su dueño pidió rescatarlo y falta que el registro lo confirme.' ),
		'pendingdelete'      => array( 'Por liberarse', 'Se va a eliminar en unos días y después cualquiera podrá registrarlo.' ),
		'pendingtransfer'    => array( 'En transferencia', 'Se está cambiando de empresa registradora.' ),
		'pendingcreate'      => array( 'Registro en trámite', 'Alguien pidió registrarlo y falta que el registro lo confirme.' ),
		'pendingrenew'       => array( 'Renovación en trámite', 'Se pidió renovarlo y falta que el registro lo confirme.' ),
		'pendingupdate'      => array( 'Cambio en trámite', 'Se pidió modificar sus datos y falta que el registro lo confirme.' ),
		'locked'             => array( 'Bloqueado', 'El registro no permite cambios en este dominio por ahora.' ),
	);

	public static function init() {
		add_shortcode( 'digitalisimo_whois', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'digitalisimo_consulta_whois', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 4 ); // antes que el buscador (5): puede necesitar su script
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 999 );
		add_action( 'send_headers', array( __CLASS__, 'robots_header' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'atomic_widget' ), 20 );
	}

	private static function on() { $o = Digitalisimo_Hosting::settings(); return ! empty( $o['enabled'] ); }

	// ── Lo que escribió el visitante ────────────────────────────────────────────────────────────────────────────

	/** array( domain (ASCII), ext, display (con acentos o ñ), error ). La limpieza es la del buscador de dominios. */
	public static function parse( $raw ) {
		$fail = function ( $m ) { return array( 'domain' => '', 'ext' => '', 'display' => '', 'error' => $m ); };
		$ask = 'Escribe el dominio completo, con su extensión, por ejemplo ejemplo.com o ejemplo.com.mx.';
		$raw = (string) $raw;
		if ( '' === trim( $raw ) ) return $fail( $ask );
		$p = Digitalisimo_Hosting_Finder::parse( $raw );
		if ( '' !== $p['error'] ) return $fail( ! empty( $p['subdomain'] ) ? 'Escribe sólo el dominio principal, sin lo que va antes: ejemplo.com en lugar de tienda.ejemplo.com.' : ( strlen( $raw ) <= 300 && false === strpos( $raw, '.' ) ? $ask : $p['error'] ) );
		if ( '' === $p['ext'] || ! preg_match( '/^(\.[a-z0-9][a-z0-9-]*)?\.(?!\d+$)[a-z0-9][a-z0-9-]*[a-z0-9]$/', $p['ext'] ) ) return $fail( $ask );
		$domain = $p['label'] . $p['ext'];
		if ( in_array( $domain, Digitalisimo_Hosting_Provisioning::SECOND_LEVEL, true ) || ( 1 === substr_count( $domain, '.' ) && 3 === strlen( $p['ext'] ) && in_array( $p['label'], self::SUFFIX_LABELS, true ) ) ) return $fail( '«' . $domain . '» es una extensión, no un dominio. ' . $ask );
		return array( 'domain' => $domain, 'ext' => $p['ext'], 'display' => '' !== $p['display'] ? $p['display'] . $p['ext'] : $domain, 'error' => '' );
	}

	// ── La consulta ─────────────────────────────────────────────────────────────────────────────────────────────

	/** La clave no se puede volver al nombre; el valor lo lleva cambiado por «*» donde aparece (ns1.ejemplo.com → ns1.*). */
	private static function cache_key( $domain ) { return 'digitalisimo_whois_' . substr( hash_hmac( 'sha256', $domain, wp_salt( 'nonce' ) ), 0, 40 ); }

	private static function cached( $domain ) {
		$v = get_site_transient( self::cache_key( $domain ) );
		if ( ! is_array( $v ) || ! isset( $v['status'], $v['ns'] ) ) return null;
		foreach ( $v['ns'] as $i => $h ) $v['ns'][ $i ] = preg_replace( '/\*$/', $domain, $h );
		return $v;
	}

	private static function remember( $domain, array $rec ) {
		$ttl = $rec['partial'] ? self::KEEP['available'] : ( self::KEEP[ $rec['status'] ] ?? 0 );
		if ( ! $ttl ) return;
		foreach ( $rec['ns'] as $i => $h ) if ( $h === $domain || '.' . $domain === substr( $h, -strlen( $domain ) - 1 ) ) $rec['ns'][ $i ] = substr( $h, 0, -strlen( $domain ) ) . '*';
		set_site_transient( self::cache_key( $domain ), $rec, $ttl );
	}

	/** Cupo del sitio para preguntar a los registros; sin el nonce de la consulta sólo se usa la mitad. */
	private static function global_slot( $trusted ) {
		$limits = (array) apply_filters( 'digitalisimo_hosting_whois_global', array( 'minute' => self::GLOBAL_MINUTE, 'hour' => self::GLOBAL_HOUR ) );
		$now = array();
		foreach ( array( 'minute' => MINUTE_IN_SECONDS, 'hour' => HOUR_IN_SECONDS ) as $k => $ttl ) {
			$v = get_site_transient( 'digitalisimo_whois_slot_' . $k );
			$now[ $k ] = is_array( $v ) ? $v : array( 'n' => 0, 'until' => time() + $ttl );
			$limit = (int) ( $limits[ $k ] ?? PHP_INT_MAX );
			if ( (int) $now[ $k ]['n'] >= ( $trusted ? $limit : (int) floor( $limit / 2 ) ) ) return false;
		}
		foreach ( $now as $k => $v ) { $v['n']++; set_site_transient( 'digitalisimo_whois_slot_' . $k, $v, max( 1, (int) $v['until'] - time() ) ); }
		return true;
	}

	/** La respuesta para lo escrito, lista para pintarse como texto, o WP_Error si no es un dominio o no hay cupo. */
	public static function search( $raw, $trusted = true ) {
		$p = self::parse( $raw );
		if ( '' !== $p['error'] ) return new WP_Error( 'digitalisimo_whois_invalid', $p['error'], array( 'status' => 400 ) );
		$rec = self::cached( $p['domain'] );
		if ( ! $rec ) {
			if ( ! self::global_slot( $trusted ) ) return new WP_Error( 'digitalisimo_whois_busy', 'Hay muchas consultas en este momento. Intenta de nuevo en un minuto.', array( 'status' => 429 ) );
			$rec = Digitalisimo_Hosting_Whois_Lookup::lookup( $p['domain'] );
			self::remember( $p['domain'], $rec );
		}
		return self::present( $p, $rec );
	}

	// ── En palabras ─────────────────────────────────────────────────────────────────────────────────────────────

	private static function date_text( $ymd ) { list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) ); return $d . ' de ' . self::MONTHS[ $m ] . ' de ' . $y; }

	private static function date_out( $ymd ) { return '' === $ymd ? null : array( 'date' => $ymd, 'text' => self::date_text( $ymd ) ); }

	/** El vencimiento con los días que faltan, contados hoy (nunca se guardan). */
	private static function expiry( $ymd ) {
		if ( '' === $ymd ) return null;
		$now = (int) apply_filters( 'digitalisimo_hosting_whois_now', time() );
		$days = (int) round( ( strtotime( $ymd . ' 00:00:00 UTC' ) - strtotime( gmdate( 'Y-m-d', $now ) . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
		$n = abs( $days );
		$text = 0 === $days ? 'Vence hoy' : ( $days > 0 ? ( 1 === $n ? 'Falta 1 día' : 'Faltan ' . number_format( $n ) . ' días' ) : 'Venció hace ' . number_format( $n ) . ( 1 === $n ? ' día' : ' días' ) );
		return self::date_out( $ymd ) + array( 'days' => $days, 'days_text' => $text, 'state' => $days < 0 ? 'past' : ( $days <= 30 ? 'soon' : 'ok' ) );
	}

	private static function states( array $codes ) {
		$out = array();
		foreach ( $codes as $c ) {
			$s = self::STATES[ preg_replace( '/^(client|server)/', '', strtolower( $c ) ) ] ?? array( 'Otro estado del registro', 'El registro usa un estado propio; su nombre está en el detalle técnico.' );
			$out[ $s[0] ] = array( 'title' => $s[0], 'text' => $s[1] );
		}
		return array_values( $out );
	}

	private static function present( array $p, array $rec ) {
		$name = $p['display'];
		$tld = strrchr( $p['domain'], '.' );
		$registered = 'registered' === $rec['status'];
		$out = array(
			'domain' => $p['domain'], 'display' => $name, 'ext' => $p['ext'], 'status' => $rec['status'], 'partial' => (bool) $rec['partial'], 'retry' => false, 'registry_url' => '',
			'headline' => '', 'message' => '', 'registrar' => $rec['registrar'], 'created' => self::date_out( $rec['created'] ), 'expires' => self::expiry( $rec['expires'] ), 'updated' => self::date_out( $rec['updated'] ),
			'nameservers' => $rec['ns'], 'dnssec' => null, 'states' => self::states( $rec['codes'] ), 'technical' => array(), 'offers' => array(),
		);
		if ( $registered ) {
			$out['headline'] = 'Este dominio ya está registrado';
			if ( $rec['partial'] ) $out['message'] = 'El registro no contestó, así que faltan el registrador y las fechas. Sabemos que está registrado porque tiene servidores DNS funcionando.';
			else {
				$sec = array( true => array( 'on', 'Activo', 'Las respuestas de su DNS van firmadas y es más difícil suplantarlo.' ), false => array( 'off', 'Sin activar', 'Es una protección opcional contra la suplantación del dominio.' ) );
				$is = null === $rec['dnssec'] ? array( 'unknown', 'El registro no lo informa', '' ) : $sec[ $rec['dnssec'] ];
				$out['dnssec'] = array( 'state' => $is[0], 'title' => $is[1], 'text' => $is[2] );
			}
		} elseif ( 'available' === $rec['status'] ) {
			$out['headline'] = 'Este dominio no está registrado';
			$out['message'] = 'Parece que lo puedes registrar. Algunos nombres están reservados o tienen un precio especial, así que se confirma al momento de registrarlo.';
		} elseif ( 'unsupported' === $rec['status'] ) {
			$out['headline'] = 'La extensión ' . $tld . ' no tiene consulta pública';
			$out['message'] = 'Su registro no ofrece estos datos a otros sitios, o la extensión no existe. No sabemos si el dominio está registrado.';
			$out['registry_url'] = Digitalisimo_Hosting_Whois_Lookup::registry_url( ltrim( $tld, '.' ) );
		} else {
			$out['headline'] = 'No pudimos consultar este dominio';
			$out['message'] = ( 'busy' === $rec['why'] ? 'El registro de ' . $tld . ' está recibiendo muchas consultas.' : 'El registro de ' . $tld . ' no nos dio una respuesta clara.' ) . ' Esto no quiere decir que esté libre. Intenta de nuevo en un minuto.';
			$out['retry'] = true;
			$out['registry_url'] = Digitalisimo_Hosting_Whois_Lookup::registry_url( ltrim( $tld, '.' ) );
		}
		$tech = array();
		if ( $registered || 'available' === $rec['status'] ) {
			$tech[] = array( 'Dominio consultado', $p['domain'] );
			$tech[] = array( 'Fuente', 'dns' === $rec['via'] ? 'DNS (el registro no contestó)' : ( 'rdap' === $rec['via'] ? 'RDAP' : 'WHOIS' ) . ' de ' . $rec['server'] );
			foreach ( array( 'created' => 'Alta', 'expires' => 'Vencimiento', 'updated' => 'Última modificación' ) as $k => $label ) if ( '' !== $rec[ $k ] ) $tech[] = array( $label, $rec[ $k ] );
			if ( $rec['codes'] ) $tech[] = array( 'Estados', implode( ', ', $rec['codes'] ) );
			foreach ( $rec['ds'] as $ds ) $tech[] = array( 'Registro DS', $ds );
		}
		foreach ( $tech as $t ) $out['technical'][] = array( 'label' => $t[0], 'value' => $t[1] );
		$out['offers'] = $registered || 'available' === $rec['status'] ? self::offers( $p['ext'], $registered ) : array();
		return $out;
	}

	// ── Lo que se ofrece ────────────────────────────────────────────────────────────────────────────────────────

	/** Extensiones que el buscador puede vender ahora: producto que se puede comprar y su registrador configurado. */
	private static function sellable() {
		if ( ! function_exists( 'wc_get_product' ) ) return array();
		$map = Digitalisimo_Hosting::domain_products();
		return array_values( array_filter( Digitalisimo_Hosting_Finder::ordered(), function ( $e ) use ( $map ) {
			return Digitalisimo_Hosting_Finder::prices( $map[ $e ] ) && Digitalisimo_Hosting_Registrars::make( Digitalisimo_Hosting_Registrars::id_for_ext( $e ) )->configured();
		} ) );
	}

	/** register (esa extensión se vende), others (otras extensiones) y transfer (el producto de transferencia). */
	private static function offers( $ext, $registered ) {
		$sold = self::sellable(); $out = array();
		if ( ! $registered && in_array( $ext, $sold, true ) ) return array( 'register' => true );
		if ( $sold ) $out['others'] = true;
		if ( ! $registered || ! function_exists( 'wc_get_product' ) ) return $out;
		$all = Digitalisimo_Hosting_Products::transfers();
		$id = (int) ( $all[ $ext ] ?? $all['*'] ?? 0 );
		$price = $id ? Digitalisimo_Hosting_Finder::prices( $id ) : null;
		$url = $price ? (string) get_permalink( $id ) : '';
		if ( '' !== $url ) $out['transfer'] = array( 'url' => esc_url_raw( $url ), 'price_text' => $price['price_text'] );
		return $out;
	}

	// ── Punto público (REST) ────────────────────────────────────────────────────────────────────────────────────

	public static function routes() {
		register_rest_route( 'digitalisimo-hosting/v1', '/whois', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest' ), 'permission_callback' => array( __CLASS__, 'permission' ), 'args' => array( 'q' => array( 'required' => true, 'type' => 'string' ) ) ) );
	}

	private static function nonce_ok( $request ) {
		$nonce = $request->get_param( 'nonce' );
		return is_string( $nonce ) && '' !== $nonce && (bool) wp_verify_nonce( $nonce, self::NONCE );
	}

	/** Como el buscador: el nonce o, en una página en caché con el nonce vencido, la cabecera propia desde este sitio. */
	public static function permission( $request ) {
		if ( self::nonce_ok( $request ) ) return true;
		if ( '1' === (string) $request->get_header( self::HEADER ) && Digitalisimo_Hosting_Finder::same_origin( (string) $request->get_header( 'origin' ) ) ) return true;
		return new WP_Error( 'digitalisimo_whois_forbidden', 'Recarga la página e intenta de nuevo.', array( 'status' => 403 ) );
	}

	public static function rest( $request ) {
		if ( ! self::on() ) return new WP_Error( 'digitalisimo_whois_off', 'La consulta de dominios no está disponible.', array( 'status' => 503 ) );
		$q = $request->get_param( 'q' );
		if ( ! is_string( $q ) ) return new WP_Error( 'digitalisimo_whois_invalid', 'Escribe el dominio que quieres consultar.', array( 'status' => 400 ) );
		if ( ! Digitalisimo_Hosting::rate_limit( 'whois', (int) apply_filters( 'digitalisimo_hosting_whois_rate', self::RATE ) ) ) return new WP_Error( 'digitalisimo_whois_rate', 'Hiciste muchas consultas seguidas. Espera un minuto e intenta de nuevo.', array( 'status' => 429 ) );
		if ( ! Digitalisimo_Hosting::rate_limit( 'whois-hour', (int) apply_filters( 'digitalisimo_hosting_whois_rate_hour', self::RATE_HOUR ), HOUR_IN_SECONDS ) ) return new WP_Error( 'digitalisimo_whois_rate', 'Hiciste muchas consultas en la última hora. Intenta de nuevo más tarde.', array( 'status' => 429 ) );
		$r = self::search( $q, self::nonce_ok( $request ) );
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	// ── Sin páginas indexables por dominio ──────────────────────────────────────────────────────────────────────

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- sólo se mira si viene el parámetro o se rellena el campo.
	private static function linked() { return isset( $_GET['dominio'] ) && self::on(); }

	/** `?dominio=` es un resultado, no una página: noindex por el mecanismo de WordPress… */
	public static function robots( $robots ) {
		if ( ! self::linked() ) return $robots;
		unset( $robots['index'] );
		return array( 'noindex' => true ) + (array) $robots;
	}

	/** …y por cabecera, por si otro plugin de SEO imprime su propia etiqueta. */
	public static function robots_header() { if ( self::linked() && ! headers_sent() ) header( 'X-Robots-Tag: noindex, follow', false ); }

	// ── Pintar la consulta ──────────────────────────────────────────────────────────────────────────────────────

	public static function register_assets() {
		if ( ! function_exists( 'wp_register_script' ) ) return;
		wp_register_style( self::HANDLE, DIGITALISIMO_HOSTING_URL . 'assets/whois.css', array(), DIGITALISIMO_HOSTING_VERSION );
		wp_register_script( self::HANDLE, DIGITALISIMO_HOSTING_URL . 'assets/whois.js', array(), DIGITALISIMO_HOSTING_VERSION, true );
	}

	/**
	 * Si la página lleva la consulta: su configuración y, sólo si hay algo que vender, el buscador de dominios dentro de un
	 * <template> (inerte: no se ve ni busca nada hasta que el visitante pide registrar o ver otras extensiones).
	 */
	public static function footer() {
		if ( ! function_exists( 'wp_script_is' ) || ! wp_script_is( self::HANDLE, 'enqueued' ) ) return;
		wp_add_inline_script( self::HANDLE, 'window.digitalisimoWhois=' . wp_json_encode( array( 'endpoint' => rest_url( 'digitalisimo-hosting/v1/whois' ), 'nonce' => wp_create_nonce( self::NONCE ) ) ) . ';', 'before' );
		if ( ! wp_style_is( self::HANDLE, 'enqueued' ) ) wp_enqueue_style( self::HANDLE );
		if ( ! self::sellable() ) return;
		Digitalisimo_Hosting_Finder::enqueue();
		echo '<template id="digitalisimo-whois-finder">' . Digitalisimo_Hosting_Finder::html() . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapa todo.
	}

	public static function enqueue() {
		if ( ! function_exists( 'wp_enqueue_script' ) ) return;
		if ( function_exists( 'wp_script_is' ) && ! wp_script_is( self::HANDLE, 'registered' ) ) self::register_assets();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/** El mismo marcado que la plantilla del elemento atómico. Sin JavaScript el formulario recarga con ?dominio=. */
	public static function html( array $a = array() ) {
		static $n = 0;
		$id = 'dhw-' . ( ++$n );
		$text = function ( $key, $default ) use ( $a ) { $v = trim( (string) ( $a[ $key ] ?? '' ) ); return '' !== $v ? $v : $default; };
		$value = isset( $_GET['dominio'] ) && is_string( $_GET['dominio'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['dominio'] ) ), 0, 253 ) : '';
		return '<div class="digitalisimo-whois" data-digitalisimo-whois>'
			. '<form class="digitalisimo-whois__form" role="search" method="get" action="">'
			. '<label class="digitalisimo-whois__label" for="' . esc_attr( $id ) . '">' . esc_html( $text( 'title', '¿Qué dominio quieres consultar?' ) ) . '</label>'
			. '<div class="digitalisimo-whois__bar">'
			. '<input id="' . esc_attr( $id ) . '" class="digitalisimo-whois__input" type="search" name="dominio" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $text( 'placeholder', 'ejemplo.com' ) ) . '" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="253" required aria-describedby="' . esc_attr( $id ) . '-hint">'
			. '<button class="digitalisimo-whois__submit" type="submit">' . esc_html( $text( 'button', 'Consultar' ) ) . '</button>'
			. '</div>'
			. '<p class="digitalisimo-whois__hint" id="' . esc_attr( $id ) . '-hint">Escríbelo completo, con su extensión: ejemplo.com o ejemplo.com.mx.</p>'
			. '</form>'
			. '<div class="digitalisimo-whois__status" role="status" aria-live="polite"></div>'
			. '<div class="digitalisimo-whois__results" aria-busy="false"></div>'
			. '</div>';
	}
	// phpcs:enable

	/** [digitalisimo_whois titulo="¿Qué dominio quieres consultar?" placeholder="ejemplo.com" boton="Consultar"] */
	public static function shortcode( $atts = array() ) {
		if ( ! self::on() ) return '';
		$atts = is_array( $atts ) ? $atts : array();
		self::enqueue();
		return self::html( array( 'placeholder' => $atts['placeholder'] ?? '', 'button' => $atts['boton'] ?? ( $atts['button'] ?? '' ), 'title' => $atts['titulo'] ?? ( $atts['title'] ?? '' ) ) );
	}

	/** Se registra sólo con el núcleo atómico cargado y los elementos atómicos activos; si no, no carga nada. */
	public static function atomic_widget( $manager ) {
		if ( ! class_exists( '\\Elementor\\Modules\\AtomicWidgets\\Elements\\Base\\Atomic_Widget_Base' ) || ! is_object( $manager ) ) return false;
		$plugin = class_exists( '\\Elementor\\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( ! is_object( $plugin ) || ! isset( $plugin->experiments ) || ! is_object( $plugin->experiments ) || ! method_exists( $plugin->experiments, 'is_feature_active' ) || ! $plugin->experiments->is_feature_active( 'e_atomic_elements' ) ) return false;
		if ( method_exists( $manager, 'get_widget_types' ) && $manager->get_widget_types( 'e-digitalisimo-whois' ) ) return false;
		if ( ! self::on() ) return false;
		self::register_assets();
		require_once __DIR__ . '/atomic/class-atomic-whois.php';
		$manager->register( new \Digitalisimo\Hosting\Atomic_Whois() );
		return true;
	}
}
