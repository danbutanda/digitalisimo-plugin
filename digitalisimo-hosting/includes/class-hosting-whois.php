<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-hosting-whois-lookup.php';

/**
 * Consulta WHOIS pública (pedido del propietario del 2026-12-29: «quiero que en .lat me pongas una landing page para hacer
 * búsquedas whois»). Sirve en cualquier sitio con Hosting, con o sin WooCommerce.
 *
 * - **Qué dice:** registrado o sin registrar, registrador, alta, vencimiento (con los días que faltan) y última
 *   modificación, servidores DNS, DNSSEC y los estados en palabras sencillas; el detalle técnico va plegado. Tres
 *   respuestas que nunca se confunden: «no está registrado», «no se pudo consultar» y «todavía no podemos consultar esa
 *   extensión». De dónde salen y cuándo se da por libre un dominio: class-hosting-whois-lookup.php.
 * - **Privacidad:** nunca muestra al titular ni sus contactos (no se leen). Lo consultado se guarda poco tiempo con una
 *   clave irreversible y sin el nombre del dominio; no hay historial de lo que busca cada visitante.
 * - **Qué ofrece:** sólo lo que ya se vende (productos marcados como «Dominio» y su registrador): registrarlo u otras
 *   extensiones con el buscador de siempre, que se abre ahí mismo, o el producto de transferencia. Sin nada configurado no
 *   hay botones. Esta consulta no llama al registrador.
 * - **Punto público** POST digitalisimo-hosting/v1/whois: la ficha de la página o, en una página en caché, la cabecera
 *   propia desde el mismo sitio. Cada registro recibe hasta REGISTRY_RATE consultas por minuto; un visitante que pasa de su
 *   ritmo (o una petición sin ficha) sólo usa la primera mitad, así que ni una persona insistente ni muchos visitantes tras
 *   un mismo proxy dejan sin consulta a los demás. Hasta SLOTS consultas a la vez. Lo que sale de la caché no gasta cupo.
 * - **Dónde se pone:** [digitalisimo_whois] y el elemento «Consulta WHOIS» del editor atómico (`e-digitalisimo-whois`).
 *   `?dominio=ejemplo.com` abre la consulta hecha; esas direcciones llevan noindex.
 */
class Digitalisimo_Hosting_Whois {
	const NONCE  = 'digitalisimo_hosting_whois';
	const HANDLE = 'digitalisimo-hosting-whois';
	/** Cabecera propia: un navegador en otro sitio no la puede mandar sin el permiso CORS que la REST no da. */
	const HEADER = 'x-digitalisimo-whois';
	/** Ritmo normal de un visitante (IP; en IPv6, su /64) por minuto y por hora. */
	const RATE = 10;
	const RATE_HOUR = 60;
	/** Y el de las redes IPv6 más grandes que puede tener una sola persona: bits => por minuto, por hora. */
	const WIDE = array( 56 => array( 20, 120 ), 48 => array( 40, 240 ) );
	/** Consultas por minuto que se le hacen a UN registro desde todo el sitio. */
	const REGISTRY_RATE = 60;
	/** Consultas a los registros al mismo tiempo: cada una ocupa un proceso de PHP mientras espera. */
	const SLOTS = 4;
	/** Cuánto vale una respuesta: un registro cambia poco; uno libre lo puede tomar alguien. Los fallos no se guardan. */
	const KEEP = array( 'registered' => HOUR_IN_SECONDS, 'available' => 300 );
	/** Segundo nivel de cada país (ejemplo.gob.pe es un dominio, gob.pe no), además de los sufijos de la venta. */
	const SUFFIXES = array(
		'mx' => 'com org net edu gob', 'ar' => 'com org net gob gov edu int mil tur coop mutual', 'bo' => 'com net org edu gob mil int tv web', 'br' => 'com net org gov edu mil art blog eco ind adv eng med tv wiki',
		'cl' => 'gob gov mil co', 'co' => 'com net org nom edu gov mil', 'cr' => 'co or fi go ed sa ac', 'cu' => 'com net org edu gob inf nat', 'do' => 'com net org gob gov edu mil art sld web', 'ec' => 'com net org edu gob gov mil info fin med pro',
		'es' => 'com nom org gob edu', 'gt' => 'com net org edu gob mil ind', 'hn' => 'com net org edu gob mil', 'ni' => 'com net org edu gob mil nom co ac biz info web in', 'pa' => 'com net org edu gob ac sld med nom ing abo', 'pe' => 'com net org nom gob edu mil',
		'pr' => 'com net org edu gov isla pro biz info name', 'py' => 'com net org edu gov mil coop una', 'sv' => 'com org edu gob red', 'uy' => 'com net org edu gub mil', 've' => 'com net org co info web edu gob gov mil arts bib firm int nom rar rec store tec',
		'ae' => 'co net org sch ac gov mil', 'au' => 'com net org edu gov asn id', 'cn' => 'com net org gov edu ac mil', 'eg' => 'com net org edu gov', 'gr' => 'com net org edu gov', 'hk' => 'com net org edu gov idv', 'id' => 'co or ac go web sch net my biz', 'il' => 'co org net ac gov muni',
		'in' => 'co net org gen firm ind ac edu res gov mil', 'it' => 'gov edu', 'jp' => 'co or ne ac ad ed go gr lg', 'ke' => 'co or ne go ac sc', 'kr' => 'co or ne re pe go ac', 'my' => 'com net org edu gov mil name biz', 'ng' => 'com net org edu gov mil name sch', 'nz' => 'co net org govt ac geek gen school',
		'ph' => 'com net org edu gov mil', 'pk' => 'com net org edu gov', 'pt' => 'com org edu gov', 'sa' => 'com net org edu gov med sch', 'sg' => 'com net org edu gov per', 'th' => 'co or ac go in net mi', 'tr' => 'com net org gov edu gen web info biz name tel bel pol k12 av dr bbs tv', 'tw' => 'com net org edu gov idv mil',
		'ua' => 'com net org edu gov in', 'uk' => 'co org me ltd plc net sch', 'vn' => 'com net org edu gov int ac biz info name', 'za' => 'co net org gov ac web nom law edu',
	);
	/** Las que administra una entidad distinta del registro del país, que las niega: ni se consultan ni son un dominio. */
	const ELSEWHERE = array( 'ac.uk', 'gov.uk', 'nhs.uk' );
	/** Extensiones reservadas a instituciones: nunca se ofrece registrarlas ni transferirlas. */
	const INSTITUTIONAL = '/^\.(gob|gov|gub|go|govt|edu|ed|ac|mil|sch|k12)\.[a-z]{2}$/';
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
		$suffixes = self::suffixes();
		$p = Digitalisimo_Hosting_Finder::parse( $raw, $suffixes );
		$ext = ! empty( $p['subdomain'] ) && preg_match( '/^[^.]+\.([^.]+\.[^.]+)$/', Digitalisimo_Hosting_Checkout::clean_domain( $raw ), $m ) ? $m[1] : '';
		if ( in_array( $ext, self::ELSEWHERE, true ) ) return $fail( 'Todavía no podemos consultar dominios .' . $ext . '. No sabemos si está registrado.' );
		if ( '' !== $p['error'] ) return $fail( ! empty( $p['subdomain'] ) ? 'Escribe sólo el dominio principal, sin lo que va antes: ejemplo.com en lugar de tienda.ejemplo.com.' : ( strlen( $raw ) <= 300 && false === strpos( $raw, '.' ) ? $ask : $p['error'] ) );
		if ( '' === $p['ext'] || ! preg_match( '/^(\.[a-z0-9][a-z0-9-]*)?\.(?!\d+$)[a-z0-9][a-z0-9-]*[a-z0-9]$/', $p['ext'] ) ) return $fail( $ask );
		$domain = $p['label'] . $p['ext'];
		if ( in_array( $domain, $suffixes, true ) || in_array( $domain, self::ELSEWHERE, true ) ) return $fail( '«' . $domain . '» es una extensión, no un dominio. ' . $ask );
		return array( 'domain' => $domain, 'ext' => $p['ext'], 'display' => '' !== $p['display'] ? $p['display'] . $p['ext'] : $domain, 'error' => '' );
	}

	private static function suffixes() {
		static $all = null;
		if ( null !== $all ) return $all;
		$all = Digitalisimo_Hosting_Provisioning::SECOND_LEVEL;
		foreach ( self::SUFFIXES as $tld => $labels ) foreach ( explode( ' ', $labels ) as $l ) $all[] = $l . '.' . $tld;
		return $all;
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

	/** ¿El visitante va a su ritmo normal? Se cuentan todas las redes aunque una ya se haya pasado. */
	private static function at_pace() {
		$ok = Digitalisimo_Hosting::rate_limit( 'whois', (int) apply_filters( 'digitalisimo_hosting_whois_rate', self::RATE ) );
		$ok = Digitalisimo_Hosting::rate_limit( 'whois-hour', (int) apply_filters( 'digitalisimo_hosting_whois_rate_hour', self::RATE_HOUR ), HOUR_IN_SECONDS ) && $ok;
		if ( false !== strpos( Digitalisimo_Hosting::visitor_ip(), ':' ) ) foreach ( self::WIDE as $bits => $max ) {
			$ok = Digitalisimo_Hosting::rate_limit( 'whois-' . $bits, $max[0], MINUTE_IN_SECONDS, $bits ) && $ok;
			$ok = Digitalisimo_Hosting::rate_limit( 'whois-hour-' . $bits, $max[1], HOUR_IN_SECONDS, $bits ) && $ok;
		}
		return $ok;
	}

	/** Cupo de este minuto para preguntarle a un registro; $full: puede usar también la mitad reservada. */
	private static function registry_slot( $host, $full ) {
		$limit = (int) apply_filters( 'digitalisimo_hosting_whois_registry_rate', self::REGISTRY_RATE, $host );
		$key = 'digitalisimo_whois_slot_' . md5( $host );
		$v = get_site_transient( $key );
		$v = is_array( $v ) ? $v : array( 'n' => 0, 'until' => time() + MINUTE_IN_SECONDS );
		if ( (int) $v['n'] >= ( $full ? $limit : (int) floor( $limit / 2 ) ) ) return false;
		$v['n']++;
		set_site_transient( $key, $v, max( 1, (int) $v['until'] - time() ) );
		return true;
	}

	/**
	 * Un lugar entre las consultas en curso: el archivo bloqueado (se suelta al cerrarlo o al morir el proceso), false si
	 * están todos ocupados, o null si este servidor no puede bloquear archivos (entonces no hay tope: vale más consultar).
	 * Sin $full sólo se usa la mitad: con un registro lento, un solo visitante no ocupa todos los lugares.
	 */
	private static function slot( $full = true ) {
		$n = max( 1, (int) apply_filters( 'digitalisimo_hosting_whois_slots', self::SLOTS ) );
		if ( ! $full ) $n = max( 1, intdiv( $n, 2 ) );
		$busy = false;
		$path = get_temp_dir() . 'digi-whois-' . substr( hash_hmac( 'sha256', ABSPATH, wp_salt( 'nonce' ) ), 0, 24 ) . '-';
		for ( $i = 0; $i < $n; $i++ ) {
			$f = @fopen( $path . $i . '.lock', 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $f ) continue;
			if ( flock( $f, LOCK_EX | LOCK_NB, $taken ) ) return $f;
			fclose( $f );
			if ( $taken ) $busy = true;
		}
		return $busy ? false : null;
	}

	/** La respuesta para lo escrito, lista para pintarse como texto, o WP_Error si no es un dominio o no hay cupo. $trusted: con ficha. */
	public static function search( $raw, $trusted = true ) {
		$p = self::parse( $raw );
		if ( '' !== $p['error'] ) return new WP_Error( 'digitalisimo_whois_invalid', $p['error'], array( 'status' => 400 ) );
		$rec = self::cached( $p['domain'] );
		if ( ! $rec ) {
			$ext = strrchr( $p['domain'], '.' );
			$host = Digitalisimo_Hosting_Whois_Lookup::source( $p['domain'] );
			$slot = null;
			if ( '' !== $host ) {
				$pace = self::at_pace();
				$slot = self::slot( $trusted && $pace );
				if ( false === $slot ) return new WP_Error( 'digitalisimo_whois_busy', 'Hay varias consultas al mismo tiempo. Intenta de nuevo en unos segundos.', array( 'status' => 429 ) );
			}
			try {
				if ( '' !== $host && ! self::registry_slot( $host, $trusted && $pace ) ) return $pace
					? new WP_Error( 'digitalisimo_whois_busy', 'Hay muchas consultas de dominios ' . $ext . ' en este momento. Intenta de nuevo en un minuto.', array( 'status' => 429 ) )
					: new WP_Error( 'digitalisimo_whois_rate', 'Desde tu conexión se hicieron muchas consultas seguidas de dominios ' . $ext . '. Espera un minuto e intenta de nuevo.', array( 'status' => 429 ) );
				$rec = Digitalisimo_Hosting_Whois_Lookup::lookup( $p['domain'] );
			} finally {
				if ( $slot ) fclose( $slot );
			}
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

	/** Los estados explicados, sin los que contradicen a otro dato (el código completo sigue en el detalle técnico). */
	private static function states( array $codes, $has_ns ) {
		$is = array();
		foreach ( $codes as $c ) $is[ $c ] = preg_replace( '/^(client|server)/', '', strtolower( $c ) );
		// «Funciona con normalidad y no tiene bloqueos» sólo si es lo único que dice el registro.
		if ( array_diff( $is, array( 'ok', 'active', 'connect' ) ) ) $is = array_diff( $is, array( 'ok', 'active', 'connect' ) );
		// En rescate el registro manda también pendingDelete, pero todavía no se libera.
		if ( array_intersect( $is, array( 'redemptionperiod', 'pendingrestore' ) ) ) $is = array_diff( $is, array( 'pendingdelete' ) );
		if ( $has_ns ) $is = array_diff( $is, array( 'inactive' ) );
		$codes = array_keys( $is );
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
			'nameservers' => $rec['ns'], 'dnssec' => null, 'states' => self::states( $rec['codes'], (bool) $rec['ns'] ), 'technical' => array(), 'offers' => array(),
		);
		if ( $registered ) {
			$out['headline'] = 'Este dominio ya está registrado';
			if ( $rec['partial'] ) $out['message'] = 'El registro no nos dio sus datos, así que faltan el registrador y las fechas. Sabemos que está registrado porque tiene servidores DNS funcionando.';
			else {
				$sec = array( true => array( 'on', 'Activo', 'Las respuestas de su DNS van firmadas y es más difícil suplantarlo.' ), false => array( 'off', 'Sin activar', 'Es una protección opcional contra la suplantación del dominio.' ) );
				$is = null === $rec['dnssec'] ? array( 'unknown', 'El registro no lo informa', '' ) : $sec[ $rec['dnssec'] ];
				$out['dnssec'] = array( 'state' => $is[0], 'title' => $is[1], 'text' => $is[2] );
			}
		} elseif ( 'available' === $rec['status'] ) {
			$out['headline'] = 'Este dominio no está registrado';
			$out['message'] = 'Parece que lo puedes registrar. Algunos nombres están reservados o tienen un precio especial, así que se confirma al momento de registrarlo.';
		} elseif ( 'unsupported' === $rec['status'] ) {
			$out['headline'] = 'Todavía no podemos consultar la extensión ' . $tld;
			$out['message'] = 'Revisa que esté bien escrita. No sabemos si el dominio está registrado.';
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
			$tech[] = array( 'Fuente', 'dns' === $rec['via'] ? 'DNS (el registro no dio datos)' : ( 'rdap' === $rec['via'] ? 'RDAP' : 'WHOIS' ) . ' de ' . $rec['server'] );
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

	/**
	 * register (esa extensión se vende), others (otras extensiones) y transfer (el producto de transferencia). El producto
	 * para todas («*») vale sólo en las que se venden: son las que el carrito acepta transferir.
	 */
	private static function offers( $ext, $registered ) {
		$sold = self::sellable(); $out = array();
		$ours = in_array( $ext, $sold, true ) && ! preg_match( self::INSTITUTIONAL, $ext );
		if ( ! $registered && $ours ) return array( 'register' => true );
		if ( $sold ) $out['others'] = true;
		if ( ! $registered || ! function_exists( 'wc_get_product' ) || preg_match( self::INSTITUTIONAL, $ext ) ) return $out;
		$all = Digitalisimo_Hosting_Products::transfers();
		$id = (int) ( $all[ $ext ] ?? ( $ours ? $all['*'] ?? 0 : 0 ) );
		$price = $id ? Digitalisimo_Hosting_Finder::prices( $id ) : null;
		$url = $price ? (string) get_permalink( $id ) : '';
		if ( '' !== $url ) $out['transfer'] = array( 'url' => esc_url_raw( $url ), 'price_text' => $price['price_text'] );
		return $out;
	}

	// ── Punto público (REST) ────────────────────────────────────────────────────────────────────────────────────

	public static function routes() {
		register_rest_route( 'digitalisimo-hosting/v1', '/whois', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest' ), 'permission_callback' => array( __CLASS__, 'permission' ), 'args' => array( 'q' => array( 'required' => true, 'type' => 'string' ) ) ) );
	}

	/**
	 * La ficha que lleva la página: prueba que se cargó hace menos de un día. No es un nonce de WordPress porque ese depende
	 * del usuario, y a quien tiene la sesión iniciada la REST lo recibe sin usuario: su nonce nunca valdría. La consulta es
	 * pública y no cambia nada, así que no hace falta atarla a nadie.
	 */
	public static function token( $ago = 0 ) { return substr( hash_hmac( 'sha256', self::NONCE . '|' . ( (int) wp_nonce_tick() - $ago ), wp_salt( 'nonce' ) ), 0, 32 ); }

	private static function nonce_ok( $request ) {
		$t = $request->get_param( 'nonce' );
		return is_string( $t ) && ( hash_equals( self::token(), $t ) || hash_equals( self::token( 1 ), $t ) );
	}

	/** La ficha o, en una página en caché con la ficha vencida, la cabecera propia desde este sitio. */
	public static function permission( $request ) {
		if ( self::nonce_ok( $request ) ) return true;
		if ( '1' === (string) $request->get_header( self::HEADER ) && Digitalisimo_Hosting_Finder::same_origin( (string) $request->get_header( 'origin' ) ) ) return true;
		return new WP_Error( 'digitalisimo_whois_forbidden', 'Recarga la página e intenta de nuevo.', array( 'status' => 403 ) );
	}

	public static function rest( $request ) {
		if ( ! self::on() ) return new WP_Error( 'digitalisimo_whois_off', 'La consulta de dominios no está disponible.', array( 'status' => 503 ) );
		$q = $request->get_param( 'q' );
		if ( ! is_string( $q ) ) return new WP_Error( 'digitalisimo_whois_invalid', 'Escribe el dominio que quieres consultar.', array( 'status' => 400 ) );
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
		wp_add_inline_script( self::HANDLE, 'window.digitalisimoWhois=' . wp_json_encode( array( 'endpoint' => rest_url( 'digitalisimo-hosting/v1/whois' ), 'nonce' => self::token() ) ) . ';', 'before' );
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
