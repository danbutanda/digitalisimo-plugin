<?php
defined( 'ABSPATH' ) || exit;

/**
 * La consulta WHOIS por dentro: a quién se le pregunta y qué se entiende de la respuesta (la parte pública está en
 * class-hosting-whois.php).
 *
 * - **Fuentes, sólo gratuitas:** RDAP según el directorio de IANA (guardado una semana; si una copia nueva no sirve, sigue la
 *   anterior) y, para lo que no está ahí, WHOIS por el puerto 43 a los servidores de WHOIS. NIC México no tiene RDAP
 *   (comprobado el 2026-12-29: no figura en el directorio y rdap.mx y rdap.nic.mx no existen): .mx y .com.mx van por
 *   whois.mx. Si un día entra al directorio, se usa solo. .com y .net, los más buscados, tienen además de respaldo el
 *   puerto 43 de Verisign. Nunca una API de pago ni las claves del registrador.
 * - **El visitante nunca elige el servidor:** sale de la extensión. RDAP sólo por https con certificado verificado, a
 *   servidores del directorio, con la conexión fijada a una IP pública ya comprobada, sin redirecciones automáticas (las
 *   que manda un registro se siguen sólo a otro servidor del directorio) y con tope de tiempo y de tamaño. Lo que una
 *   respuesta recomienda consultar después (el RDAP o el WHOIS del registrador) no se sigue: sólo agrega contactos.
 * - **«Sin registrar» sólo con una respuesta inequívoca del registro.** Todo lo demás (red, límite, HTML, truncado, otro
 *   dominio, formato desconocido) es «error», nunca «disponible».
 * - **Lista blanca:** se copian registrador, fechas, DNS, DNSSEC y estados. El titular y los contactos no se leen, así que
 *   no hay nada que ocultar después.
 */
class Digitalisimo_Hosting_Whois_Lookup {
	const IANA      = 'https://data.iana.org/rdap/dns.json';
	const DIRECTORY = 'digitalisimo_hosting_rdap_directory';
	/** El directorio trae unas 1 200 extensiones: uno con menos de éstas está cortado o no es el directorio. */
	const DIRECTORY_MIN = 300;
	/** Segundos en total de una consulta, y bytes que se aceptan de cada fuente. */
	const SECONDS   = 8;
	/** Con respaldo por otra fuente, lo que se le da a cada una. */
	const SECONDS_BACKED = 5;
	const MAX_RDAP  = 262144;
	const MAX_WHOIS = 65536;
	const MAX_LIST  = 12;

	/** Las comunes, por si el directorio nunca ha cargado en este sitio. */
	const SEED = array(
		'com' => 'https://rdap.verisign.com/com/v1/', 'net' => 'https://rdap.verisign.com/net/v1/', 'org' => 'https://rdap.publicinterestregistry.org/rdap/',
		'lat' => 'https://rdap.centralnic.com/lat/', 'store' => 'https://rdap.radix.host/rdap/', 'online' => 'https://rdap.radix.host/rdap/', 'site' => 'https://rdap.radix.host/rdap/',
		'shop' => 'https://rdap.gmoregistry.net/rdap/', 'app' => 'https://pubapi.registry.google/rdap/', 'info' => 'https://rdap.identitydigital.services/rdap/',
	);
	/**
	 * Extensiones cuyo registro contesta RDAP aunque IANA no lo anuncie, comprobadas con un dominio registrado y uno libre.
	 * .us y .co no contestaron desde la oficina (2026-12-29): entran cuando se comprueben desde un servidor que los alcance.
	 */
	const EXTRA = array( 'io' => 'https://rdap.identitydigital.services/rdap/', 'me' => 'https://rdap.identitydigital.services/rdap/' );
	/**
	 * Registros comprobados que dicen «no existe» sin cumplir la norma: 'empty' = 404 vacío y sin tipo; 'named' = 404 con
	 * errorCode 404 y el nombre del dominio en el texto, pero sin rdapConformance o sin el tipo de RDAP.
	 */
	const LOOSE_404 = array( 'rdap.registro.br' => 'empty', 'rdap.nominet.uk' => 'named', 'rdap.gmoregistry.net' => 'named' );
	/**
	 * Extensiones institucionales donde «no existe» vale: su registro contestó por un dominio registrado en ellas
	 * (2026-12-29: salud.gob.mx y udem.edu.mx en whois.mx). En las demás puede administrarlas otra entidad.
	 */
	const INSTITUTIONAL_OK = array( '.gob.mx', '.edu.mx' );
	const RDAP_TYPE = '~^application/rdap\+json\s*(;|$)~i';

	/**
	 * WHOIS por el puerto 43. Cada formato se comprobó con un dominio registrado y uno que no existe (2026-12-29); una
	 * extensión nueva entra sólo así. `name` debe aparecer siempre; `free` y `taken` deciden (los dos o ninguno: error).
	 * %d es el dominio consultado. `web`: la consulta en el sitio del registro, para cuando la nuestra no se puede.
	 */
	const WHOIS = array(
		'mx' => array( 'host' => 'whois.mx', 'web' => 'https://www.registry.mx/', 'free' => '~^\s*No_Se_Encontro_El_Objeto/Object_Not_Found\s*$~m', 'taken' => '~^Domain Name:\s+%d\s*$~mi', 'registrar' => '~^Registrar:[ \t]+(.+)$~m', 'created' => '~^Created On:\s+(\S+)~m', 'updated' => '~^Last Updated On:\s+(\S+)~m', 'expires' => '~^Expiration Date:\s+(\S+)~m', 'ns' => '~^[ \t]+DNS:[ \t]+(\S+)~m', 'signed' => '~^\s+DS Record:~m', 'unsigned' => '~^DNSSEC DS Records:~m' ),
		'cl' => array( 'host' => 'whois.nic.cl', 'web' => 'https://www.nic.cl/', 'free' => '~^%d: no entries found\.?\s*$~mi', 'taken' => '~^%% See \S+\?d=%d\s*$~mi', 'registrar' => '~^Registrar name:[ \t]+(.+)$~m', 'created' => '~^Creation date:\s+(\S+)~m', 'expires' => '~^Expiration date:\s+(\S+)~m', 'ns' => '~^Name server:[ \t]+(\S+)~m' ),
		'pe' => array( 'host' => 'kero.yachay.pe', 'web' => 'https://punto.pe/', 'name' => '~^Domain Name:\s+%d\s*$~mi', 'free' => '~^Domain Status:\s+No Object Found\s*$~m', 'taken' => '~^Sponsoring Registrar:~m', 'registrar' => '~^Sponsoring Registrar:[ \t]+(.+)$~m', 'ns' => '~^Name Server:[ \t]+(\S+)~m', 'status' => '~^Domain Status:[ \t]+([A-Za-z]+)~m' ),
		'do' => array( 'host' => 'whois.nic.do', 'web' => 'https://www.nic.do/', 'name' => '~^Domain Name:\s+%d\s*$~mi', 'free' => '~^The queried object does not exist: No Object Found\s*$~m', 'taken' => '~^Creation Date:~m', 'registrar' => '~^Registrar:[ \t]+(.+)$~m', 'created' => '~^Creation Date:\s+(\S+)~m', 'updated' => '~^Updated Date:\s+(\S+)~m', 'expires' => '~^Registry Expiry Date:\s+(\S+)~m', 'ns' => '~^Name Server:[ \t]+(\S+)~m', 'status' => '~^Domain Status:[ \t]+([A-Za-z]+)~m', 'signed' => '~^DNSSEC:\s+signed~mi', 'unsigned' => '~^DNSSEC:\s+unsigned~mi' ),
		've' => array( 'host' => 'whois.nic.ve', 'web' => 'https://nic.ve/', 'free' => '~^%ERROR:101: no entries found\s*$~m', 'taken' => '~^domain:\s+%d\s*$~mi', 'registrar' => '~^registrar:[ \t]+(.+)$~m', 'created' => '~^registered:\s+(\S+)~m', 'updated' => '~^changed:\s+(\S+)~m', 'expires' => '~^expire:\s+(\S+)~m', 'ns' => '~^nserver:[ \t]+(\S+)~m' ),
		'de' => array( 'host' => 'whois.denic.de', 'web' => 'https://www.denic.de/', 'query' => '-T dn ', 'name' => '~^Domain:\s+%d\s*$~mi', 'free' => '~^Status:\s+free\s*$~m', 'taken' => '~^Status:\s+connect\s*$~m', 'ns' => '~^Nserver:[ \t]+(\S+)~m' ),
		'it' => array( 'host' => 'whois.nic.it', 'web' => 'https://www.nic.it/', 'name' => '~^Domain:\s+%d\s*$~mi', 'free' => '~^Status:\s+AVAILABLE\s*$~m', 'taken' => '~^Created:~m', 'registrar' => '~^Registrar\s*\n\s+Organization:[ \t]+(.+)$~m', 'created' => '~^Created:\s+(\S+)~m', 'updated' => '~^Last Update:\s+(\S+)~m', 'expires' => '~^Expire Date:\s+(\S+)~m', 'status' => '~^Status:[ \t]+([A-Za-z]+)~m', 'signed' => '~^Signed:\s+yes~m', 'unsigned' => '~^Signed:\s+no~m' ),
		'eu' => array( 'host' => 'whois.eu', 'web' => 'https://whois.eurid.eu/', 'name' => '~^Domain:\s+%d\s*$~mi', 'free' => '~^Status:\s+AVAILABLE\s*$~m', 'taken' => '~^Registrar:\s*$~m', 'registrar' => '~^Registrar:\s*\n\s+Name:[ \t]+(.+)$~m' ),
	);
	/** Respaldo de RDAP por el puerto 43 (mismo registro, mismo criterio). «domain » evita que conteste un servidor DNS. */
	const BACKUP = array( 'com', 'net' );
	const VERISIGN = array( 'host' => 'whois.verisign-grs.com', 'query' => 'domain ', 'free' => '~^No match for (?:domain )?"%d"\.\s*$~mi', 'taken' => '~^\s*Domain Name:\s+%d\s*$~mi', 'registrar' => '~^\s*Registrar:[ \t]+(.+)$~m', 'created' => '~^\s*Creation Date:\s+(\S+)~m', 'updated' => '~^\s*Updated Date:\s+(\S+)~m', 'expires' => '~^\s*Registry Expiry Date:\s+(\S+)~m', 'ns' => '~^\s*Name Server:[ \t]+(\S+)~m', 'status' => '~^\s*Domain Status:[ \t]+([A-Za-z]+)~m', 'signed' => '~^\s*DNSSEC:\s+signedDelegation~mi', 'unsigned' => '~^\s*DNSSEC:\s+unsigned~mi' );
	/** El sitio del registro de una extensión que no ofrece consulta pública a otros sitios. */
	const WEB = array( 'es' => 'https://www.dominios.es/' );

	// ── La consulta ─────────────────────────────────────────────────────────────────────────────────────────────

	private static function blank( $status = 'error', $why = '' ) {
		return array( 'status' => $status, 'why' => $why, 'via' => '', 'server' => '', 'registrar' => '', 'created' => '', 'updated' => '', 'expires' => '', 'ns' => array(), 'dnssec' => null, 'ds' => array(), 'codes' => array(), 'partial' => false );
	}

	/** El sitio donde el registro ofrece su propia consulta, o ''. */
	public static function registry_url( $tld ) { return self::WHOIS[ $tld ]['web'] ?? self::WEB[ $tld ] ?? ''; }

	/** El servidor al que se le preguntaría por esa extensión ('' si a ninguno): con él se cuenta el cupo por registro. */
	public static function source( $domain ) {
		$tld = substr( strrchr( $domain, '.' ), 1 );
		$url = self::directory()[0][ $tld ] ?? self::EXTRA[ $tld ] ?? '';
		return '' !== $url ? self::host_of( $url ) : (string) ( self::WHOIS[ $tld ]['host'] ?? '' );
	}

	/**
	 * $domain: registrable, en ASCII y ya validado. status: registered | available | error (no se pudo consultar) |
	 * unsupported (la extensión no tiene consulta pública). Las fechas son 'AAAA-MM-DD' o ''.
	 */
	public static function lookup( $domain ) {
		$tld = substr( strrchr( $domain, '.' ), 1 );
		list( $map, $loaded ) = self::directory();
		$listed = isset( $map[ $tld ] );
		$url = $map[ $tld ] ?? self::EXTRA[ $tld ] ?? '';
		if ( '' !== $url ) {
			$backup = in_array( $tld, self::BACKUP, true );
			$rec = self::rdap( $url, $domain, $listed, $backup ? self::SECONDS_BACKED : self::SECONDS );
			if ( $backup && 'error' === $rec['status'] ) {
				$second = self::whois( self::VERISIGN, $domain, self::SECONDS_BACKED );
				if ( 'error' !== $second['status'] ) $rec = $second;
			}
		}
		elseif ( isset( self::WHOIS[ $tld ] ) ) $rec = self::whois( self::WHOIS[ $tld ], $domain );
		// Sin el directorio no se sabe si la extensión tiene consulta: es un fallo nuestro, no una afirmación.
		else return self::blank( $loaded || isset( self::WEB[ $tld ] ) ? 'unsupported' : 'error', $loaded ? '' : 'network' );
		// El registro no contesta (por ejemplo, el hosting bloquea la salida por el puerto 43) o dice que no existe: el DNS sólo
		// puede confirmar que SÍ está registrado. Hay registros que niegan nombres que no administran (Nominet, los .ac.uk).
		// Sin DNS, o si falla, no se deduce nada: hay dominios registrados que no lo tienen, y uno libre sigue libre.
		if ( 'registered' !== $rec['status'] ) {
			$ns = self::delegation( $domain );
			if ( $ns ) return array( 'status' => 'registered', 'via' => 'dns', 'ns' => $ns, 'partial' => true ) + self::blank();
			$ext = strstr( $domain, '.' );
			if ( 'available' === $rec['status'] && preg_match( Digitalisimo_Hosting_Whois::INSTITUTIONAL, $ext ) && ! in_array( $ext, self::INSTITUTIONAL_OK, true ) ) return self::blank( 'error', 'unclear' );
		}
		return $rec;
	}

	// ── El directorio de IANA ───────────────────────────────────────────────────────────────────────────────────

	/** array( extensión => dirección RDAP, ¿es el directorio completo? ). */
	private static function directory() {
		$saved = get_site_option( self::DIRECTORY );
		$ok = is_array( $saved ) && is_array( $saved['map'] ?? null ) && count( $saved['map'] ) >= self::DIRECTORY_MIN;
		if ( $ok && (int) ( $saved['at'] ?? 0 ) > time() - 7 * DAY_IN_SECONDS ) return array( $saved['map'], true );
		if ( ! get_site_transient( self::DIRECTORY . '_wait' ) ) {
			set_site_transient( self::DIRECTORY . '_wait', 1, 15 ); // que las demás consultas no lo pidan a la vez
			$map = self::parse_directory( self::get( self::IANA, 1048576, 5 ) );
			if ( $map ) { update_site_option( self::DIRECTORY, array( 'at' => time(), 'map' => $map ) ); delete_site_transient( self::DIRECTORY . '_wait' ); return array( $map, true ); }
			set_site_transient( self::DIRECTORY . '_wait', 1, 10 * MINUTE_IN_SECONDS );
		}
		return $ok ? array( $saved['map'], true ) : array( self::SEED, false );
	}

	private static function parse_directory( $r ) {
		if ( 200 !== $r['code'] ) return array();
		$d = json_decode( $r['body'], true, 16 );
		$map = array();
		foreach ( is_array( $d ) && is_array( $d['services'] ?? null ) ? $d['services'] : array() as $s ) {
			if ( ! is_array( $s ) || ! is_array( $s[0] ?? null ) || ! is_array( $s[1] ?? null ) ) continue;
			$url = '';
			foreach ( $s[1] as $u ) if ( is_string( $u ) && '' !== self::host_of( $u ) ) { $url = rtrim( $u, '/' ) . '/'; break; }
			if ( '' === $url ) continue;
			foreach ( $s[0] as $tld ) if ( is_string( $tld ) && preg_match( '/^[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$/i', $tld ) ) $map[ strtolower( $tld ) ] = $url;
		}
		return count( $map ) >= self::DIRECTORY_MIN ? $map : array();
	}

	/** El servidor de una dirección aceptable (https, nombre de host, sin usuario ni otro puerto), o ''. */
	private static function host_of( $url ) {
		if ( ! preg_match( '~^https://((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9])(?::443)?(/[A-Za-z0-9._\~/%-]*)?$~i', $url, $m ) || strlen( $url ) > 500 ) return '';
		return strtolower( $m[1] );
	}

	// ── RDAP ────────────────────────────────────────────────────────────────────────────────────────────────────

	private static function rdap( $base, $domain, $listed, $seconds ) {
		$url = $base . 'domain/' . $domain;
		$first = self::host_of( $url );
		if ( '' === $first || self::paused( $first ) ) return self::blank( 'error', 'paused' );
		$deadline = microtime( true ) + $seconds;
		$allowed = null; $r = null; $host = $first;
		for ( $hop = 0; $hop < 3; $hop++ ) {
			$r = self::get( $url, self::MAX_RDAP, min( $seconds, $deadline - microtime( true ) ) );
			if ( ! in_array( $r['code'], array( 301, 302, 303, 307, 308 ), true ) ) break;
			// Una redirección del registro: sólo a otro servidor del directorio, por https, y a la ficha de ese mismo dominio
			// (una página de mantenimiento o de otro nombre no dice nada de éste).
			if ( preg_match( '~^/(?!/)~', $r['location'] ) ) $r['location'] = 'https://' . $host . $r['location'];
			$to = self::host_of( $r['location'] );
			if ( null === $allowed ) $allowed = array_flip( array_map( array( __CLASS__, 'host_of' ), array_merge( array_values( self::directory()[0] ), array_values( self::EXTRA ) ) ) );
			if ( '' === $to || ! isset( $allowed[ $to ] ) || $r['location'] === $url || '/domain/' . $domain !== strtolower( substr( $r['location'], -strlen( $domain ) - 8 ) ) ) return self::blank( 'error', 'answer' );
			$url = $r['location']; $host = $to;
		}
		// Contestó algo aunque se cortara: el registro no está caído y no descansa.
		if ( ! $r['code'] ) { if ( $r['reached'] ) self::worked( $first ); else self::failed( $first ); return self::blank( 'error', 'network' ); }
		self::worked( $first );
		if ( $r['code'] >= 500 ) return self::blank( 'error', 'network' );
		if ( 429 === $r['code'] ) return self::blank( 'error', 'busy' );
		$html = false !== stripos( $r['type'], 'html' );
		$d = $html || strlen( $r['body'] ) >= self::MAX_RDAP ? null : json_decode( $r['body'], true, 32 );
		if ( 404 === $r['code'] ) {
			// «No existe» lo dice el RDAP con su JSON de error (tipo RDAP y rdapConformance) o, si IANA lo anuncia, con un
			// cuerpo vacío de tipo RDAP (Verisign). Un 404 cualquiera puede ser de un equilibrador o de una ruta equivocada.
			$typed = 1 === preg_match( self::RDAP_TYPE, $r['type'] );
			$loose = self::LOOSE_404[ $host ] ?? '';
			$code = is_array( $d ) && is_scalar( $d['errorCode'] ?? null ) ? (int) $d['errorCode'] : null;
			$conforms = is_array( $d ) && is_array( $d['rdapConformance'] ?? null ) && $d['rdapConformance'] && 'domain' !== ( $d['objectClassName'] ?? '' );
			$names = 'named' === $loose && 404 === $code && false !== stripos( (string) wp_json_encode( array( $d['title'] ?? '', $d['description'] ?? '' ) ), $domain . ' not found' );
			$says = ( $typed && $conforms && ( null === $code || 404 === $code ) ) || $names;
			$empty = $listed && '' === trim( $r['body'] ) && ( $typed || ( 'empty' === $loose && '' === $r['type'] ) );
			return $says || $empty ? array( 'status' => 'available', 'via' => 'rdap', 'server' => $host ) + self::blank() : self::blank( 'error', 'answer' );
		}
		if ( 200 !== $r['code'] || ! is_array( $d ) || 'domain' !== ( $d['objectClassName'] ?? '' ) || ! is_string( $d['ldhName'] ?? null ) || rtrim( strtolower( $d['ldhName'] ), '.' ) !== $domain ) return self::blank( 'error', 'answer' );
		return self::from_rdap( $d, $host );
	}

	private static function from_rdap( array $d, $host ) {
		$rec = array( 'status' => 'registered', 'via' => 'rdap', 'server' => $host ) + self::blank();
		$list = function ( $v ) { return is_array( $v ) ? $v : array(); };
		foreach ( $list( $d['events'] ?? null ) as $e ) {
			$key = is_array( $e ) && is_string( $e['eventAction'] ?? null ) ? ( array( 'registration' => 'created', 'expiration' => 'expires', 'last changed' => 'updated' )[ $e['eventAction'] ] ?? '' ) : '';
			if ( '' !== $key && '' === $rec[ $key ] ) $rec[ $key ] = self::date( $e['eventDate'] ?? '' );
		}
		// Sólo la entidad con el papel de registrador, y de ella sólo el nombre.
		foreach ( $list( $d['entities'] ?? null ) as $e ) {
			if ( ! is_array( $e ) || ! in_array( 'registrar', $list( $e['roles'] ?? null ), true ) || in_array( 'registrant', $e['roles'], true ) ) continue;
			foreach ( $list( $e['vcardArray'][1] ?? null ) as $p ) if ( is_array( $p ) && 'fn' === ( $p[0] ?? '' ) && '' === $rec['registrar'] ) $rec['registrar'] = self::company( $p[3] ?? '' );
		}
		$ns = array();
		foreach ( $list( $d['nameservers'] ?? null ) as $n ) $ns[] = is_array( $n ) ? ( $n['ldhName'] ?? '' ) : '';
		$rec['ns'] = self::hosts( $ns );
		$rec['codes'] = self::codes( $list( $d['status'] ?? null ) );
		$sec = $list( $d['secureDNS'] ?? null );
		if ( is_bool( $sec['delegationSigned'] ?? null ) ) $rec['dnssec'] = $sec['delegationSigned'];
		foreach ( $list( $sec['dsData'] ?? null ) as $x ) if ( is_array( $x ) ) $rec['ds'][] = self::ds( $x['keyTag'] ?? '', $x['algorithm'] ?? '', $x['digestType'] ?? '', $x['digest'] ?? '' );
		$rec['ds'] = array_slice( array_values( array_filter( $rec['ds'] ) ), 0, 4 );
		return $rec;
	}

	/**
	 * GET por https a un servidor ya permitido: array( code (0 = sin respuesta que sirva), body, type, location, reached
	 * (el servidor alcanzó a contestar) ).
	 */
	private static function get( $url, $max, $seconds ) {
		$none = array( 'code' => 0, 'body' => '', 'type' => '', 'location' => '', 'reached' => false );
		$host = self::host_of( $url );
		$ips = '' !== $host && $seconds >= 1 ? self::ips( $host ) : array();
		if ( ! $ips ) return $none;
		// La conexión queda fijada a las IP ya comprobadas (que el DNS conteste otra cosa después no cambia el destino).
		$live = null; $cut = null;
		$pin = static function ( $handle ) use ( $host, $ips, &$live ) {
			$live = $handle;
			if ( defined( 'CURLOPT_RESOLVE' ) ) curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':443:' . implode( ',', $ips ) ) );
			if ( defined( 'CURLOPT_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS );
		};
		// Verisign contesta «no existe» sin decir el tamaño y corta la conexión sin despedirse; cURL con OpenSSL 3 lo da por
		// error 56 y WordPress descarta la respuesta. Aquí se mira, antes de que la descarte, qué alcanzó a llegar.
		$look = static function () use ( &$live, &$cut ) {
			if ( ! $live || 0 === curl_errno( $live ) ) return;
			$cut = array( 'errno' => curl_errno( $live ), 'code' => (int) curl_getinfo( $live, CURLINFO_HTTP_CODE ), 'type' => (string) curl_getinfo( $live, CURLINFO_CONTENT_TYPE ), 'got' => (float) curl_getinfo( $live, CURLINFO_SIZE_DOWNLOAD ), 'said' => (float) curl_getinfo( $live, CURLINFO_CONTENT_LENGTH_DOWNLOAD ) );
		};
		add_action( 'http_api_curl', $pin, 99 );
		add_action( 'requests-curl.after_send', $look, 10, 0 );
		add_action( 'requests-requests.before_parse', array( __CLASS__, 'keep_packed' ), 10, 1 );
		$r = wp_safe_remote_get( $url, array( 'timeout' => (int) max( 1, floor( $seconds ) ), 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => $max, 'user-agent' => 'DIGITALISIMO-Hosting', 'headers' => array( 'Accept' => 'application/rdap+json, application/json', 'Accept-Encoding' => 'identity' ) ) );
		remove_action( 'http_api_curl', $pin, 99 );
		remove_action( 'requests-curl.after_send', $look, 10 );
		$live = null;
		remove_action( 'requests-requests.before_parse', array( __CLASS__, 'keep_packed' ), 10 );
		if ( is_wp_error( $r ) ) {
			// Sólo vale el caso exacto: 404 de RDAP, sin tamaño anunciado y sin un solo byte de cuerpo. Un cuerpo a medias, otro
			// código u otro tipo siguen siendo un fallo.
			if ( $cut && 56 === $cut['errno'] && 404 === $cut['code'] && 0.0 === $cut['got'] && $cut['said'] < 0 && preg_match( self::RDAP_TYPE, $cut['type'] ) ) return array( 'code' => 404, 'type' => $cut['type'], 'reached' => true ) + $none;
			return array( 'reached' => $cut && $cut['code'] > 0 ) + $none;
		}
		$h = function ( $name ) use ( $r ) { $v = wp_remote_retrieve_header( $r, $name ); return is_string( $v ) ? $v : ''; };
		return array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ), 'type' => $h( 'content-type' ), 'location' => $h( 'location' ), 'reached' => true );
	}

	/**
	 * Se pide sin comprimir. Si aun así llega comprimida, se deja como está (y se descarta por no ser JSON): al
	 * descomprimirla, unos KB podrían volverse cientos de MB, y el tope de tamaño cuenta lo recibido.
	 */
	public static function keep_packed( &$raw ) {
		$end = is_string( $raw ) ? strpos( $raw, "\r\n\r\n" ) : false;
		if ( false !== $end && preg_match( '/^content-encoding:/mi', substr( $raw, 0, $end ) ) ) $raw = preg_replace( '/^content-encoding:/mi', 'X-Packed:', substr( $raw, 0, $end ) ) . substr( $raw, $end );
	}

	/** Las IPv4 del servidor, si TODAS son públicas; si no, ninguna. */
	private static function ips( $host ) {
		/** Para pruebas y redes con DNS propio: una lista de IP evita la resolución (se comprueba igual). */
		$ips = apply_filters( 'digitalisimo_hosting_whois_ips', null, $host );
		if ( ! is_array( $ips ) ) $ips = function_exists( 'gethostbynamel' ) ? (array) @gethostbynamel( $host ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$ips = array_values( array_filter( $ips, 'is_string' ) );
		foreach ( $ips as $ip ) if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) || ! Digitalisimo_Hosting_Webuzo::public_ip( $ip ) || (int) $ip >= 224 ) return array();
		return array_slice( $ips, 0, 4 );
	}

	// ── WHOIS por el puerto 43 ──────────────────────────────────────────────────────────────────────────────────

	private static function whois( array $s, $domain, $seconds = self::SECONDS ) {
		if ( self::paused( $s['host'] ) ) return self::blank( 'error', 'paused' );
		$text = self::ask( $s['host'], ( $s['query'] ?? '' ) . $domain, $seconds );
		if ( ! is_string( $text ) ) { if ( 'network' === $text['error'] ) self::failed( $s['host'] ); return self::blank( 'error', (string) $text['error'] ); }
		self::worked( $s['host'] );
		$text = str_replace( array( "\r\n", "\r" ), "\n", self::utf8( $text ) );
		$has = function ( $key ) use ( $s, $text, $domain ) { return isset( $s[ $key ] ) && 1 === preg_match( str_replace( '%d', preg_quote( $domain, '~' ), $s[ $key ] ), $text ); };
		if ( isset( $s['name'] ) && ! $has( 'name' ) ) return self::blank( 'error', 'answer' );
		$free = $has( 'free' ); $taken = $has( 'taken' );
		if ( $free === $taken ) return self::blank( 'error', 'answer' );
		$rec = array( 'status' => $free ? 'available' : 'registered', 'via' => 'whois', 'server' => $s['host'] ) + self::blank();
		if ( $free ) return $rec;
		$one = function ( $key ) use ( $s, $text ) { return isset( $s[ $key ] ) && preg_match( $s[ $key ], $text, $m ) ? $m[1] : ''; };
		$rec['registrar'] = self::company( $one( 'registrar' ) );
		foreach ( array( 'created', 'updated', 'expires' ) as $k ) $rec[ $k ] = self::date( $one( $k ) );
		if ( isset( $s['ns'] ) ) preg_match_all( $s['ns'], $text, $m );
		// .it y .eu los dan en un bloque con sangría.
		elseif ( preg_match( '~^Name ?servers:?[ \t]*\n((?:[ \t]+\S.*\n?)+)~mi', $text, $b ) ) preg_match_all( '~^[ \t]+(\S+)~m', $b[1], $m );
		$rec['ns'] = self::hosts( $m[1] ?? array() );
		if ( isset( $s['status'] ) && preg_match_all( $s['status'], $text, $m ) ) $rec['codes'] = self::codes( $m[1] );
		if ( $has( 'signed' ) ) $rec['dnssec'] = true; elseif ( $has( 'unsigned' ) ) $rec['dnssec'] = false;
		if ( preg_match_all( '~^\s+DS Record:\s+(\d+), (\d+)[^,\n]*, (\d+)[^,\n]*, ([0-9A-F]+)\s*$~mi', $text, $m, PREG_SET_ORDER ) ) foreach ( array_slice( $m, 0, 4 ) as $x ) $rec['ds'][] = self::ds( $x[1], $x[2], $x[3], $x[4] );
		return $rec;
	}

	/** El texto que contesta el servidor, o array( error => network | big ). $query ya viene validada (sin saltos de línea). */
	private static function ask( $host, $query, $seconds ) {
		/** Para pruebas: un texto o array( 'error' => … ) evita la conexión. */
		$pre = apply_filters( 'digitalisimo_hosting_whois_pre', null, $host, $query );
		if ( is_string( $pre ) || is_array( $pre ) ) return $pre;
		$fail = array( 'error' => 'network' );
		if ( ! function_exists( 'stream_socket_client' ) || preg_match( '/[^a-z0-9. T-]/', $query ) ) return $fail;
		$deadline = microtime( true ) + $seconds;
		foreach ( array_slice( self::ips( $host ), 0, 2 ) as $ip ) {
			$left = min( 3, $deadline - microtime( true ) );
			if ( $left <= 0 ) break;
			$s = @stream_socket_client( 'tcp://' . $ip . ':43', $errno, $error, $left ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $s ) continue;
			if ( false === @fwrite( $s, $query . "\r\n" ) ) { fclose( $s ); continue; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return self::read( $s, $deadline );
		}
		return $fail;
	}

	/** Lee hasta que el servidor cierre, con tope de tiempo total (también si contesta gota a gota) y de tamaño. */
	public static function read( $stream, $deadline ) {
		$text = ''; $done = false;
		while ( ( $left = $deadline - microtime( true ) ) > 0 ) {
			stream_set_timeout( $stream, (int) $left, (int) ( ( $left - (int) $left ) * 1000000 ) );
			$chunk = @fread( $stream, 8192 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_string( $chunk ) ) $text .= $chunk;
			if ( strlen( $text ) > self::MAX_WHOIS ) { fclose( $stream ); return array( 'error' => 'big' ); }
			if ( feof( $stream ) ) { $done = true; break; }
			if ( false === $chunk || ! empty( stream_get_meta_data( $stream )['timed_out'] ) ) break;
		}
		fclose( $stream );
		return $done ? $text : array( 'error' => 'network' );
	}

	/** Los servidores DNS que publica el dominio según el DNS del sitio; array() si no hay o no se pudo saber. */
	private static function delegation( $domain ) {
		$pre = apply_filters( 'digitalisimo_hosting_whois_pre_dns', null, $domain );
		if ( is_array( $pre ) ) return self::hosts( $pre );
		if ( ! function_exists( 'dns_get_record' ) ) return array();
		$out = array();
		foreach ( (array) @dns_get_record( $domain . '.', DNS_NS ) as $r ) if ( is_array( $r ) && 'NS' === ( $r['type'] ?? '' ) && rtrim( strtolower( (string) ( $r['host'] ?? '' ) ), '.' ) === $domain ) $out[] = $r['target'] ?? ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return self::hosts( $out );
	}

	// ── Un registro caído descansa ──────────────────────────────────────────────────────────────────────────────

	private static function pause_key( $host ) { return 'digitalisimo_whois_down_' . md5( $host ); }
	/** Tras tres fallos seguidos no se vuelve a esperar a ese servidor durante un minuto. */
	private static function paused( $host ) { return (int) get_site_transient( self::pause_key( $host ) ) >= 3; }
	private static function failed( $host ) { set_site_transient( self::pause_key( $host ), (int) get_site_transient( self::pause_key( $host ) ) + 1, MINUTE_IN_SECONDS ); }
	private static function worked( $host ) { if ( get_site_transient( self::pause_key( $host ) ) ) delete_site_transient( self::pause_key( $host ) ); }

	// ── Limpieza de cada dato ───────────────────────────────────────────────────────────────────────────────────

	private static function utf8( $s ) {
		if ( 1 === preg_match( '//u', $s ) ) return $s;
		return function_exists( 'mb_convert_encoding' ) ? (string) mb_convert_encoding( $s, 'UTF-8', 'ISO-8859-1' ) : preg_replace( '/[^\x00-\x7F]/', '?', $s );
	}

	/** El nombre de una empresa como texto llano (sin etiquetas, controles ni texto invertido); '' si es un contacto. */
	private static function company( $v ) {
		if ( ! is_string( $v ) || strlen( $v ) > 5000 ) return '';
		$v = preg_replace( '/[\p{Cc}\p{Cf}]+/u', ' ', self::utf8( $v ) );
		$v = trim( str_replace( array( '<', '>' ), '', sanitize_text_field( (string) $v ) ) );
		if ( false !== strpos( $v, '@' ) || preg_match( '/\d(?:[\s().-]*\d){6,}/', $v ) ) return ''; // un correo o un teléfono
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 120 ) : substr( $v, 0, 120 );
	}

	/** 'AAAA-MM-DD' de una fecha ISO o DD.MM.AAAA (.ve), o '' si no es una fecha posible. */
	private static function date( $v ) {
		if ( ! is_string( $v ) ) return '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?!\d)/', $v, $m ) ) list( , $y, $mo, $d ) = $m;
		elseif ( preg_match( '/^(\d{2})\.(\d{2})\.(\d{4})(?!\d)/', $v, $m ) ) list( , $d, $mo, $y ) = $m;
		else return '';
		return $y >= 1983 && $y <= 2150 && checkdate( (int) $mo, (int) $d, (int) $y ) ? "$y-$mo-$d" : '';
	}

	/** Nombres de servidor válidos, en minúsculas, sin repetir y con tope (un dominio admite 13). */
	private static function hosts( array $list ) {
		$out = array();
		foreach ( $list as $h ) {
			$h = is_string( $h ) ? rtrim( strtolower( trim( $h ) ), '.' ) : '';
			if ( strlen( $h ) <= 253 && preg_match( '/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $h ) && ! in_array( $h, $out, true ) ) $out[] = $h;
			if ( count( $out ) >= 13 ) break;
		}
		return $out;
	}

	/** «client transfer prohibited» y «clientTransferProhibited» → clientTransferProhibited. */
	private static function codes( array $list ) {
		$out = array();
		foreach ( $list as $c ) {
			if ( ! is_string( $c ) || ! preg_match( '/^[A-Za-z][A-Za-z ]{1,50}$/', $c ) ) continue;
			$c = false !== strpos( $c, ' ' ) ? lcfirst( str_replace( ' ', '', ucwords( strtolower( $c ) ) ) ) : lcfirst( $c );
			if ( ! in_array( $c, $out, true ) ) $out[] = $c;
			if ( count( $out ) >= self::MAX_LIST ) break;
		}
		return $out;
	}

	private static function ds( $tag, $alg, $type, $digest ) {
		foreach ( array( $tag, $alg, $type ) as $n ) if ( ! is_scalar( $n ) || ! preg_match( '/^\d{1,5}$/', (string) $n ) ) return '';
		return is_string( $digest ) && preg_match( '/^[0-9a-f]{32,128}$/i', $digest ) ? "$tag $alg $type " . strtoupper( $digest ) : '';
	}
}
