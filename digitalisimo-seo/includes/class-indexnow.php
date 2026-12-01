<?php
defined( 'ABSPATH' ) || exit;

/**
 * IndexNow sin IA Tools (fase 2 de docs/fusion/seo-lo-mejor.md): avisa a los buscadores de lo publicado, cambiado o
 * retirado. Antes el envío vivía en SEO AI, que sólo se carga con IA Tools instalado; ahora es de SEO y funciona con el
 * plugin solo. Se carga sólo con IndexNow encendido. Mismos ajustes (`seo_ai_indexnow_*`), cola, registro y evento que
 * antes, así que un sitio que ya lo usaba sigue igual.
 *
 * La API de IndexNow es gratuita. Sólo se envía desde el cron del sitio, con su clave publicada en /<clave>.txt.
 */
class Digitalisimo_Integrations_IndexNow {
	const QUEUE    = 'digitalisimo_seo_ai_indexnow_queue';
	const LOG      = 'digitalisimo_seo_ai_indexnow_log';
	const HOOK     = 'digitalisimo_seo_ai_indexnow';
	const ENDPOINT = 'https://api.indexnow.org/indexnow';
	const VAR_KEY  = 'digitalisimo_indexnow_key';
	/** «clave|huella de las reglas» ya revisada desde el escritorio. */
	const FLUSHED  = 'digitalisimo_seo_indexnow_rewrite';
	/** Direcciones por envío (la API admite hasta 10 000; un lote corto falla menos). */
	const BATCH = 100;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'queue_post' ), 50, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'status_change' ), 20, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 20 );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_filter( 'query_vars', array( __CLASS__, 'vars' ) );
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_action( 'template_redirect', array( __CLASS__, 'endpoint' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_rewrite' ) );
	}

	private static function get( $key, $default = '' ) { return Digitalisimo_Integrations_Settings::get( $key, $default ); }

	/** Si el sitio está abierto a los buscadores: cerrado (Ajustes → Lectura) no se anuncia nada, tampoco lo retirado. */
	public static function site_public() { return '0' !== (string) get_option( 'blog_public', '1' ); }

	/**
	 * Si un contenido se puede anunciar: publicado, de un tipo visible y sin noindex, con la misma decisión que el <head>
	 * (`Digitalisimo_Integrations_SEO_Suite::post_noindex()`: su meta, la lista antigua de robots, «Slugs noindex», «IDs
	 * noindex» y las páginas que el sitio saca solo del índice).
	 */
	public static function announceable( $post ) {
		if ( ! $post || 'publish' !== ( $post->post_status ?? '' ) || wp_is_post_revision( $post->ID ) ) return false;
		if ( function_exists( 'is_post_type_viewable' ) && ! is_post_type_viewable( $post->post_type ) ) return false;
		if ( class_exists( 'Digitalisimo_Integrations_SEO_Suite' ) ) return ! Digitalisimo_Integrations_SEO_Suite::post_noindex( $post->ID );
		return '1' !== (string) get_post_meta( $post->ID, 'digitalisimo_seo_noindex', true );
	}

	/** Encola una dirección (sin repetirla con la misma acción) y programa el envío. `$manual`: aunque el envío automático esté apagado. */
	public static function queue_url( $url, $action, $manual = false ) {
		if ( ! self::get( 'seo_ai_indexnow_enabled' ) || ( ! self::get( 'seo_ai_indexnow_auto' ) && ! $manual ) || ! $url || ! self::site_public() ) return;
		$queue = (array) get_option( self::QUEUE, array() );
		foreach ( $queue as $item ) if ( isset( $item['url'] ) && $item['url'] === $url && ( $item['action'] ?? '' ) === $action ) return;
		$queue[] = array( 'url' => esc_url_raw( $url ), 'action' => sanitize_key( $action ), 'tries' => 0, 'not_before' => time() );
		update_option( self::QUEUE, $queue, false );
		if ( ! wp_next_scheduled( self::HOOK ) ) wp_schedule_single_event( time() + 30, self::HOOK );
	}

	public static function queue_post( $id, $post, $update ) {
		if ( ! self::announceable( $post ) ) return;
		self::queue_url( get_permalink( $id ), $update ? 'update' : 'publish' );
	}

	public static function status_change( $new, $old, $post ) {
		if ( ! $post || wp_is_post_revision( $post->ID ) || $new === $old ) return;
		if ( 'publish' === $old && 'publish' !== $new ) self::queue_url( get_permalink( $post ), 'remove' );
		elseif ( 'publish' === $new && self::announceable( $post ) ) self::queue_url( get_permalink( $post ), 'publish' );
	}

	public static function on_delete( $id ) {
		$post = get_post( $id );
		if ( $post && 'publish' === $post->post_status && ! wp_is_post_revision( $id ) ) self::queue_url( get_permalink( $post ), 'remove' );
	}

	/** Cuerpo del envío a la API (puro). */
	public static function payload( $host, $key, $key_location, array $urls ) {
		return array( 'host' => (string) $host, 'key' => (string) $key, 'keyLocation' => (string) $key_location, 'urlList' => array_values( $urls ) );
	}

	/**
	 * Procesa la cola: hasta BATCH direcciones listas por envío, con hasta cuatro reintentos (espera exponencial, máximo
	 * una hora) si la API no contesta, limita (429) o falla del lado del servidor (5xx). El registro guarda las últimas 200.
	 */
	public static function send() {
		$queue = (array) get_option( self::QUEUE, array() );
		if ( ! $queue ) return;
		$key = (string) self::get( 'seo_ai_indexnow_key' );
		if ( '' === $key || ! self::site_public() ) return; // Cerrado a buscadores: la cola espera a que se abra.
		$now     = time();
		$ready   = array();
		$pending = array();
		foreach ( $queue as $item ) {
			if ( (int) ( $item['not_before'] ?? 0 ) <= $now && count( $ready ) < self::BATCH ) $ready[] = $item;
			else $pending[] = $item;
		}
		if ( ! $ready ) { self::reschedule( $pending, $now ); return; }
		$response = wp_remote_post( self::ENDPOINT, array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( self::payload( wp_parse_url( home_url(), PHP_URL_HOST ), $key, home_url( '/' . $key . '.txt' ), wp_list_pluck( $ready, 'url' ) ) ),
		) );
		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$ok     = $status >= 200 && $status < 300;
		$log    = (array) get_option( self::LOG, array() );
		foreach ( $ready as $item ) {
			$tries = (int) ( $item['tries'] ?? 0 );
			if ( ! $ok && ( 0 === $status || 429 === $status || $status >= 500 ) && $tries < 4 ) {
				$item['tries']      = $tries + 1;
				$delay              = min( HOUR_IN_SECONDS, 60 * ( 2 ** $item['tries'] ) );
				$item['not_before'] = $now + $delay;
				$pending[]          = $item;
				$log[] = array( 'url' => $item['url'], 'action' => $item['action'], 'time' => $now, 'status' => $status, 'tries' => $item['tries'], 'result' => 'reintento en ' . $delay . ' s' );
			} else {
				$log[] = array( 'url' => $item['url'], 'action' => $item['action'], 'time' => $now, 'status' => $status, 'tries' => $tries, 'result' => $ok ? 'enviado' : 'fallido' );
			}
		}
		update_option( self::LOG, array_slice( $log, -200 ), false );
		update_option( self::QUEUE, $pending, false );
		self::reschedule( $pending, $now );
	}

	private static function reschedule( array $pending, $now ) {
		if ( ! $pending ) return;
		$next = min( array_map( function( $item ) use ( $now ) { return (int) ( $item['not_before'] ?? $now + 60 ); }, $pending ) );
		wp_schedule_single_event( max( $now + 30, $next ), self::HOOK );
	}

	/** El archivo de la clave (/<clave>.txt) que la API consulta para comprobar que el sitio es nuestro. */
	public static function rewrites() {
		$key = (string) self::get( 'seo_ai_indexnow_key' );
		if ( '' !== $key ) add_rewrite_rule( '^' . preg_quote( $key, '/' ) . '\\.txt$', 'index.php?' . self::VAR_KEY . '=' . rawurlencode( $key ), 'top' );
	}
	public static function refresh_rewrites() { self::rewrites(); flush_rewrite_rules(); }
	/**
	 * Si las reglas guardadas no traen el archivo de la clave (un sitio que lo dejó encendido y quitó IA Tools, o reglas
	 * regeneradas sin este módulo), se regeneran una vez desde el escritorio; nunca durante una visita pública.
	 */
	public static function ensure_rewrite() {
		$key = (string) self::get( 'seo_ai_indexnow_key' );
		// Con enlaces simples no hay reglas que regenerar.
		if ( '' === $key || '' === (string) get_option( 'permalink_structure', '' ) ) return;
		// Se recuerda la clave y una huella de las reglas: mientras no cambien no se vuelve a mirar; si cambiaron (otro
		// plugin, o se regeneraron con IndexNow apagado) y falta la regla, se repara.
		$rules = get_option( 'rewrite_rules' );
		if ( get_option( self::FLUSHED ) === $key . '|' . md5( serialize( $rules ) ) ) return;
		if ( ! ( is_array( $rules ) && isset( $rules[ '^' . preg_quote( $key, '/' ) . '\\.txt$' ] ) ) ) { self::refresh_rewrites(); $rules = get_option( 'rewrite_rules' ); }
		update_option( self::FLUSHED, $key . '|' . md5( serialize( $rules ) ), false );
	}
	public static function vars( $vars ) { $vars[] = self::VAR_KEY; return $vars; }
	public static function endpoint() {
		$key = (string) get_query_var( self::VAR_KEY );
		if ( '' === $key || ! hash_equals( (string) self::get( 'seo_ai_indexnow_key' ), $key ) ) return;
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $key );
		exit;
	}
}
