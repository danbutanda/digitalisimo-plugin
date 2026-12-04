<?php
/**
 * Protección de los comentarios al llegar (encendida de fábrica al instalar o actualizar).
 *
 * Capas, de la más barata a la más fina:
 *  1. Campo trampa: un campo oculto que una persona nunca ve; un robot que llena todo lo llena.
 *  2. Ficha de tiempo firmada (HMAC con la sal de este sitio, la entrada y el momento): el formulario la trae; si la
 *     página salió de una caché vieja, el navegador pide una nueva por la API al tocar el formulario. Sin ficha (un robot
 *     que manda directo a wp-comments-post.php) se rechaza; con una ficha falsa también; enviada en menos de unos
 *     segundos va a spam; auténtica pero de más de 7 días (página guardada en caché, sin JavaScript) espera moderación,
 *     nunca se publica sola. Durante las
 *     primeras horas tras activar la protección, lo que llega sin ficha espera moderación en vez de rechazarse (las
 *     páginas en caché de antes aún no la traen).
 *  3. Límite por conexión: N envíos por hora desde la misma IP real (sólo se cree a X-Forwarded-For y similares si la
 *     petición viene de un proxy de confianza: red local o el rango publicado de una CDN conocida). Pasado, 429.
 *  4. Reglas de contenido (Rules): enlaces, alfabetos que el sitio no usa, palabras típicas y web del autor.
 *  5. Pingbacks y trackbacks apagados (también pingback.ping de XML-RPC y la cabecera X-Pingback).
 *
 * Lo que no pasa va a spam (o se rechaza, según el ajuste), nunca a publicado. Nunca sube un comentario de estado: lo
 * que otro filtro ya mandó a moderación o a spam se queda así. Quien modera comentarios (administradores, editores) no
 * pasa por nada de esto; una persona con sesión iniciada nunca se rechaza: si su texto no pasa las reglas, espera
 * moderación. Sólo se juzgan los tipos que escribe una persona (Rules::TYPES): notas de pedidos, registros de tareas o
 * entregas de webhooks nunca pasan por aquí.
 *
 * SEO: no cambia nada de las páginas públicas (ni canonical, ni robots, ni el HTML de los comentarios publicados); el
 * campo trampa y la ficha sólo viven dentro del formulario, y la API de la ficha no se guarda en caché.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Guard {
	const TOKEN = 'digi_cmt_ficha';
	const TRAP  = 'digi_cmt_hp';
	const REST_NAMESPACE = 'digitalisimo-security/v1';
	const REST_ROUTE     = '/comment-token';
	/**
	 * Edad máxima de una ficha válida (segundos): 7 días, lo que suele durar una página en una caché de página, para que
	 * quien comenta sin JavaScript (o con la API bloqueada a visitantes) desde una página guardada no quede fuera. Una
	 * ficha auténtica más vieja no se rechaza: el comentario espera moderación (las reglas de contenido y el límite por
	 * conexión siguen valiendo). Sin ficha o con una falsa, sí se rechaza.
	 */
	const MAX_AGE = 604800;
	/** Contadores de lo bloqueado por hora: array( hora => array( motivo => n ) ), sin carga automática. */
	const BLOCKED = 'digitalisimo_security_comments_blocked';
	/** Última vez que una página imprimió un formulario hacia wp-comments-post.php sin la ficha (formulario hecho a mano). */
	const CUSTOM_FORM = 'digitalisimo_security_comments_custom_form';
	/** Última revisión del HTML de una entrada en busca de un formulario hecho a mano (una por hora como mucho). */
	const FORM_CHECK = 'digitalisimo_security_comments_form_check';
	/** Edad a partir de la cual el navegador cambia la ficha del HTML por una nueva (página guardada en caché). */
	const REFRESH_AFTER = 3600;

	/** Rangos publicados de una CDN conocida (proxy de confianza para su cabecera de IP del visitante). */
	const CDN_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
		'2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** @var int|null Entrada del envío por el formulario en curso (pre_comment_on_post); null si no vino del formulario. */
	private static $form = null;
	/** @var int Envíos de esta IP en la hora, contado este envío. */
	private static $rate = 0;
	/** @var array|null Último veredicto (para las pruebas y el diagnóstico). */
	private static $last = null;


	public static function init() {
		if ( ! Settings::get( 'protect' ) ) return;
		add_action( 'comment_form', array( __CLASS__, 'form_fields' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'watch_form' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'on_submission' ), 1 );
		add_filter( 'pre_comment_approved', array( __CLASS__, 'approve' ), 99, 2 );
		add_filter( 'pre_comment_user_ip', array( __CLASS__, 'user_ip' ), 5 );
		if ( Settings::get( 'block_author_url' ) ) add_filter( 'comment_form_default_fields', array( __CLASS__, 'drop_url_field' ), 99 );
		if ( Settings::get( 'no_pings' ) ) {
			add_filter( 'xmlrpc_methods', array( __CLASS__, 'xmlrpc_methods' ), 99 );
			add_filter( 'pings_open', '__return_false', 99 );
			add_filter( 'wp_headers', array( __CLASS__, 'headers' ), 99 );
			add_action( 'pre_ping', array( __CLASS__, 'no_outgoing_pings' ), 99 );
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$form     = null;
		self::$rate     = 0;
		self::$last     = null;
	}

	public static function last() {
		return self::$last;
	}

	/* ------------------------------------------------------------------ Ficha */

	private static function key() {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'digitalisimo';
		return 'digitalisimo-security-comments|' . $salt . '|' . ( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1 );
	}

	/** Ficha firmada para la entrada $post_id, emitida en $time. */
	public static function token( $post_id, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '.' . substr( hash_hmac( 'sha256', $time . '|' . (int) $post_id, self::key() ), 0, 32 );
	}

	/** Estado de una ficha: missing, invalid, fast, stale u ok, con su edad en segundos. */
	public static function verify( $token, $post_id, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$token = is_scalar( $token ) ? trim( (string) $token ) : '';
		if ( '' === $token ) return array( 'state' => 'missing', 'age' => 0 );
		if ( ! preg_match( '/^(\d{9,11})\.([a-f0-9]{32})$/', $token, $m ) ) return array( 'state' => 'invalid', 'age' => 0 );
		$time = (int) $m[1];
		if ( ! hash_equals( self::token( $post_id, $time ), $token ) || $time > $now + 60 ) return array( 'state' => 'invalid', 'age' => 0 );
		$age = $now - $time;
		$min = max( 1, (int) Settings::get( 'min_seconds' ) );
		if ( $age < $min ) return array( 'state' => 'fast', 'age' => $age );
		if ( $age > self::MAX_AGE ) return array( 'state' => 'stale', 'age' => $age );
		return array( 'state' => 'ok', 'age' => $age );
	}

	/** `comment_form`: campo trampa y ficha dentro del formulario, con el pedido de una ficha nueva al tocarlo. */
	public static function form_fields( $post_id = 0 ) {
		$post_id = (int) ( $post_id ? $post_id : ( function_exists( 'get_the_ID' ) ? get_the_ID() : 0 ) );
		$url     = function_exists( 'rest_url' ) ? add_query_arg( 'post', $post_id, rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) ) : '';
		echo '<p class="digi-cmt-hp" aria-hidden="true" style="position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important"><label>No escribas aquí <input type="text" name="' . esc_attr( self::TRAP ) . '" value="" tabindex="-1" autocomplete="off"></label></p>';
		echo '<input type="hidden" name="' . esc_attr( self::TOKEN ) . '" value="' . esc_attr( self::token( $post_id ) ) . '" data-digi-cmt="' . esc_url( $url ) . '">';
		// Sin JavaScript la ficha del HTML sirve 7 días; más vieja (página guardada en caché), el comentario espera moderación.
		// Al tocar el formulario el navegador pregunta la hora del servidor y, sólo si la ficha del HTML pasa de una hora (la
		// página salió de una caché), la cambia por una nueva. Si no, conserva la del HTML: el reloj no vuelve a cero.
		echo '<script>(function(){var s=document.currentScript,f=s&&s.closest?s.closest("form"):null,t=f?f.querySelector("input[name=' . esc_js( self::TOKEN ) . ']"):null;if(!t||!window.fetch)return;var asked=false;f.addEventListener("focusin",function(){if(asked)return;asked=true;fetch(t.getAttribute("data-digi-cmt"),{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.ok?r.json():null}).then(function(d){if(!d||!d.token)return;var issued=parseInt(String(t.value).split(".")[0],10)||0;if(!issued||d.now-issued>' . (int) self::REFRESH_AFTER . ')t.value=d.token}).catch(function(){})})})();</script>';
	}

	public static function routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array( 'post' => array( 'type' => 'integer', 'default' => 0 ) ),
				'callback'            => array( __CLASS__, 'rest_token' ),
			)
		);
	}

	/** Ficha nueva para un formulario que salió de una caché; nunca se guarda en caché. */
	public static function rest_token( $request ) {
		$post_id  = absint( is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'post' ) : 0 );
		$response = new \WP_REST_Response( array( 'token' => self::token( $post_id ), 'now' => time() ) );
		foreach ( (array) wp_get_nocache_headers() as $name => $value ) if ( $value ) $response->header( $name, (string) $value );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		do_action( 'litespeed_control_set_nocache', 'ficha de comentarios' );
		return $response;
	}

	/**
	 * `template_redirect`: como mucho una vez por hora, en una entrada pública con comentarios abiertos, mira el HTML que
	 * sale. Sólo si imprime un formulario hacia wp-comments-post.php sin la ficha (el tema lo hizo a mano, sin
	 * comment_form) se anota: lo que llegue sin ficha esperará moderación en vez de rechazarse, y se avisa. Las entradas con
	 * contraseña y las páginas que no pintan el formulario (reseñas sólo de compradores verificados, usuarios sin permiso)
	 * no cuentan: no imprimen ningún formulario.
	 */
	public static function watch_form() {
		if ( is_admin() || ! function_exists( 'is_singular' ) || ! is_singular() || ! comments_open() || post_password_required() ) return;
		if ( (int) get_option( self::FORM_CHECK, 0 ) > time() - HOUR_IN_SECONDS ) return;
		update_option( self::FORM_CHECK, time(), false );
		ob_start( array( __CLASS__, 'scan_html' ) );
	}

	/** Revisa el HTML de la página (sin cambiarlo) y anota si trae un formulario de comentarios sin la ficha. */
	public static function scan_html( $html ) {
		if ( self::has_custom_form( (string) $html ) && (int) get_option( self::CUSTOM_FORM, 0 ) < time() - DAY_IN_SECONDS ) update_option( self::CUSTOM_FORM, time(), false );
		return $html;
	}

	/** ¿Hay un formulario que manda a wp-comments-post.php sin la ficha de la protección? */
	public static function has_custom_form( $html ) {
		if ( false === stripos( $html, 'wp-comments-post.php' ) ) return false;
		if ( ! preg_match_all( '#<form\b[^>]*\baction\s*=\s*["\'][^"\']*wp-comments-post\.php[^"\']*["\'][^>]*>(.*?)</form>#is', $html, $forms ) ) return false;
		foreach ( $forms[1] as $inner ) if ( false === strpos( $inner, 'name="' . self::TOKEN . '"' ) ) return true;
		return false;
	}

	/** ¿Se vio en los últimos 30 días un formulario de comentarios hecho a mano? */
	public static function custom_form() {
		return (int) get_option( self::CUSTOM_FORM, 0 ) > time() - 30 * DAY_IN_SECONDS;
	}

	/* ------------------------------------------------------------------ IP real */

	/** ¿La IP es un proxy en el que se puede creer (red local, la propia máquina o una CDN conocida)? */
	public static function trusted_proxy( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) return false;
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) return true;
		$extra = function_exists( 'apply_filters' ) ? (array) apply_filters( 'digitalisimo_security_trusted_proxies', array() ) : array();
		foreach ( array_merge( self::CDN_RANGES, $extra ) as $range ) if ( self::in_range( $ip, (string) $range ) ) return true;
		return false;
	}

	public static function in_cdn( $ip ) {
		foreach ( self::CDN_RANGES as $range ) if ( self::in_range( $ip, $range ) ) return true;
		return false;
	}

	/** ¿$ip está en el rango CIDR $range (IPv4 o IPv6)? */
	public static function in_range( $ip, $range ) {
		$parts = explode( '/', $range, 2 );
		$net   = @inet_pton( $parts[0] );
		$addr  = @inet_pton( (string) $ip );
		if ( false === $net || false === $addr || strlen( $net ) !== strlen( $addr ) ) return false;
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		$full = intdiv( $bits, 8 );
		if ( substr( $net, 0, $full ) !== substr( $addr, 0, $full ) ) return false;
		$rest = $bits % 8;
		if ( 0 === $rest ) return true;
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $net[ $full ] & $mask ) === ( $addr[ $full ] & $mask );
	}

	/** IP real del visitante: REMOTE_ADDR, salvo que venga de un proxy de confianza que diga otra. */
	public static function client_ip( $server = null ) {
		$server = is_array( $server ) ? $server : $_SERVER;
		$remote = isset( $server['REMOTE_ADDR'] ) && filter_var( $server['REMOTE_ADDR'], FILTER_VALIDATE_IP ) ? (string) $server['REMOTE_ADDR'] : '';
		if ( '' === $remote || ! self::trusted_proxy( $remote ) ) return $remote;
		if ( self::in_cdn( $remote ) && ! empty( $server['HTTP_CF_CONNECTING_IP'] ) && filter_var( trim( (string) $server['HTTP_CF_CONNECTING_IP'] ), FILTER_VALIDATE_IP ) ) return trim( (string) $server['HTTP_CF_CONNECTING_IP'] );
		if ( ! empty( $server['HTTP_X_FORWARDED_FOR'] ) ) {
			// De derecha a izquierda: la primera dirección que no es un proxy de confianza es la del visitante.
			$chain = array_reverse( array_map( 'trim', explode( ',', (string) $server['HTTP_X_FORWARDED_FOR'] ) ) );
			foreach ( $chain as $hop ) {
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) break;
				if ( ! self::trusted_proxy( $hop ) ) return $hop;
			}
		}
		if ( ! empty( $server['HTTP_X_REAL_IP'] ) && filter_var( trim( (string) $server['HTTP_X_REAL_IP'] ), FILTER_VALIDATE_IP ) ) return trim( (string) $server['HTTP_X_REAL_IP'] );
		return $remote;
	}

	/** `pre_comment_user_ip`: el comentario guarda la IP real, no la del proxy. */
	public static function user_ip( $ip ) {
		$real = self::client_ip();
		return '' !== $real ? $real : $ip;
	}

	/* ------------------------------------------------------------------ Envío */

	private static function moderator( $user_id = 0 ) {
		if ( function_exists( 'current_user_can' ) && current_user_can( 'moderate_comments' ) ) return true;
		return $user_id > 0 && function_exists( 'user_can' ) && user_can( $user_id, 'moderate_comments' );
	}

	private static function logged_in( $user_id = 0 ) {
		return $user_id > 0 || ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
	}

	/** `pre_comment_on_post`: el envío viene de wp-comments-post.php; se cuenta para el límite por conexión. */
	public static function on_submission( $post_id ) {
		self::$form = (int) $post_id;
		self::$rate = 0;
		if ( self::logged_in() || ! (int) Settings::get( 'per_ip_hour' ) ) return;
		self::$rate = self::rate_hit( self::client_ip() );
	}

	/** Suma un envío de $ip en la hora en curso y devuelve cuántos lleva. */
	public static function rate_hit( $ip, $now = null ) {
		if ( '' === (string) $ip ) return 0;
		$now = null === $now ? time() : (int) $now;
		$key = 'dscm_rl_' . substr( md5( $ip . '|' . gmdate( 'YmdH', $now ) ), 0, 20 );
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, 3700 );
		return $n;
	}

	/**
	 * ¿El formulario de comentarios no es el de WordPress (no puede traer la ficha)? Un formulario del tema hecho a mano,
	 * uno por AJAX de otro plugin o
	 * los comentarios alojados del módulo «comments» de Jetpack: ahí lo que llega sin ficha espera moderación, no se rechaza.
	 */
	public static function foreign_form() {
		$foreign = self::custom_form() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( class_exists( 'Jetpack', false ) && method_exists( 'Jetpack', 'is_module_active' ) && \Jetpack::is_module_active( 'comments' ) );
		return (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_security_comments_foreign_form', $foreign ) : $foreign );
	}

	/**
	 * Veredicto para un comentario: pass, hold (moderación), spam o reject, con su motivo y el código HTTP del rechazo.
	 * $form: llegó por el formulario (wp-comments-post.php).
	 */
	public static function check( array $data, $form ) {
		$user_id = (int) ( $data['user_id'] ?? 0 );
		$type    = (string) ( $data['comment_type'] ?? '' );
		$action  = 'reject' === Settings::get( 'action' ) ? 'reject' : 'spam';
		if ( ! Rules::normal_type( $type ) || self::moderator( $user_id ) ) return array( 'verdict' => 'pass', 'reason' => '', 'status' => 0 );
		if ( in_array( $type, array( 'pingback', 'trackback' ), true ) && Settings::get( 'no_pings' ) ) return array( 'verdict' => 'reject', 'reason' => 'pings', 'status' => 403 );
		$reasons = Rules::evaluate( $data, Settings::rules_config() );
		if ( self::logged_in( $user_id ) ) return $reasons ? array( 'verdict' => 'hold', 'reason' => $reasons[0], 'status' => 0 ) : array( 'verdict' => 'pass', 'reason' => '', 'status' => 0 );
		$hold = '';
		if ( $form ) {
			$limit = (int) Settings::get( 'per_ip_hour' );
			if ( $limit > 0 && self::$rate > $limit ) return array( 'verdict' => 'reject', 'reason' => 'rate', 'status' => 429 );
			if ( isset( $_POST[ self::TRAP ] ) && '' !== trim( (string) wp_unslash( $_POST[ self::TRAP ] ) ) ) return array( 'verdict' => $action, 'reason' => 'honeypot', 'status' => 403 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- formulario público de comentarios.
			$token = self::verify( isset( $_POST[ self::TOKEN ] ) ? wp_unslash( $_POST[ self::TOKEN ] ) : '', (int) ( $data['comment_post_ID'] ?? self::$form ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( 'invalid' === $token['state'] ) return array( 'verdict' => 'reject', 'reason' => 'invalid', 'status' => 403 );
			if ( 'fast' === $token['state'] ) return array( 'verdict' => $action, 'reason' => 'fast', 'status' => 403 );
			if ( 'missing' === $token['state'] ) {
				if ( Settings::get( 'require_token' ) && ! Settings::in_grace() && ! self::foreign_form() ) return array( 'verdict' => 'reject', 'reason' => 'missing', 'status' => 403 );
				$hold = 'missing';
			}
			if ( 'stale' === $token['state'] ) $hold = 'stale';
		}
		if ( $reasons ) return array( 'verdict' => $action, 'reason' => $reasons[0], 'status' => 403 );
		if ( '' !== $hold ) return array( 'verdict' => 'hold', 'reason' => $hold, 'status' => 0 );
		return array( 'verdict' => 'pass', 'reason' => '', 'status' => 0 );
	}

	/** `pre_comment_approved` (al final): aplica el veredicto sin subir nunca el estado que ya traía el comentario. */
	public static function approve( $approved, $data = array() ) {
		$form       = self::$form;
		self::$form = null;
		if ( ! is_array( $data ) || ! Rules::normal_type( (string) ( $data['comment_type'] ?? '' ) ) ) return $approved;
		if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $approved ) ) || in_array( $approved, array( 'spam', 'trash' ), true ) ) return $approved;
		$verdict    = self::check( $data, null !== $form );
		self::$last = $verdict;
		if ( 'pass' === $verdict['verdict'] ) return $approved;
		self::record( $verdict['reason'] );
		if ( 'hold' === $verdict['verdict'] ) return 0;
		if ( 'spam' === $verdict['verdict'] ) return 'spam';
		if ( 429 === $verdict['status'] && ! headers_sent() ) header( 'Retry-After: 3600' );
		return new \WP_Error( 'digitalisimo_comment_rejected', self::message( $verdict['reason'] ), (int) $verdict['status'] );
	}

	/** Lo que ve quien envió un comentario rechazado. */
	public static function message( $reason ) {
		switch ( $reason ) {
			case 'rate':
				return 'Recibimos muchos comentarios desde tu conexión en poco tiempo. Espera un rato y vuelve a intentarlo.';
			case 'missing':
			case 'invalid':
			case 'stale':
				return 'No pudimos recibir tu comentario. Vuelve a la página, recárgala y envíalo desde el formulario.';
			case 'pings':
				return 'Este sitio no acepta pingbacks ni trackbacks.';
		}
		return 'Tu comentario parece publicidad no deseada y no se publicó. Si es un error, escríbenos por otro medio.';
	}

	/** Cuenta lo bloqueado por hora y motivo (últimas 48 horas). */
	public static function record( $reason, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$hour  = $now - $now % 3600;
		$key   = preg_replace( '/[:].*$/', '', (string) $reason );
		$data  = get_option( self::BLOCKED, array() );
		$data  = is_array( $data ) ? $data : array();
		$data[ $hour ][ $key ] = (int) ( $data[ $hour ][ $key ] ?? 0 ) + 1;
		foreach ( array_keys( $data ) as $h ) if ( (int) $h < $hour - 47 * 3600 ) unset( $data[ $h ] );
		update_option( self::BLOCKED, $data, false );
	}

	/** Lo bloqueado en las últimas $hours horas: motivo => n. */
	public static function blocked( $hours = 24, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$data = get_option( self::BLOCKED, array() );
		$out  = array();
		foreach ( is_array( $data ) ? $data : array() as $hour => $reasons ) {
			if ( (int) $hour < $now - $hours * 3600 ) continue;
			foreach ( (array) $reasons as $reason => $n ) $out[ $reason ] = (int) ( $out[ $reason ] ?? 0 ) + (int) $n;
		}
		arsort( $out );
		return $out;
	}

	/* ------------------------------------------------------------------ Pingbacks */

	public static function xmlrpc_methods( $methods ) {
		if ( is_array( $methods ) ) unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}

	public static function headers( $headers ) {
		if ( is_array( $headers ) ) unset( $headers['X-Pingback'] );
		return $headers;
	}

	/** `pre_ping`: tampoco se mandan avisos de enlaces a otros sitios. */
	public static function no_outgoing_pings( &$links ) {
		$links = array();
	}

	/** Sin el campo «Web» en el formulario (quien lo llenara, con la regla encendida, iría a spam). */
	public static function drop_url_field( $fields ) {
		if ( is_array( $fields ) ) unset( $fields['url'] );
		return $fields;
	}
}
