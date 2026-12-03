<?php
/**
 * Detección y aviso: cuántos comentarios hay aprobados, pendientes y en spam, qué parte trae enlaces o está escrita en
 * un alfabeto que el sitio no usa (muestra de los últimos 2,000), cuántos llegan por hora en las últimas 24 horas, la
 * entrada con más comentarios y lo que pesa, y lo que la protección bloqueó.
 *
 * Todo se calcula en segundo plano (WP-Cron cada hora, o al pulsar «Actualizar ahora») con consultas acotadas, y se
 * guarda sin carga automática: el Escritorio, el aviso y «Salud del sitio» sólo leen lo guardado.
 *
 * Alertas (aviso con la X en el Escritorio y correo al administrador, como mucho uno por tipo cada 24 horas): llegan más
 * de N por hora, una entrada pasa de N comentarios, o la moderación está apagada con comentarios abiertos (aviso fuerte).
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Stats {
	const OPTION  = 'digitalisimo_security_comments_stats';
	const ALERTED = 'digitalisimo_security_comments_alerted';
	const CRON    = 'digitalisimo_security_comments_stats';
	const REFRESH = 'digitalisimo_security_comments_refresh';
	const SAMPLE  = 2000;
	/** Bytes de HTML de cada comentario además de su texto (nombre, fecha, avatar, enlaces de responder…). */
	const MARKUP = 900;

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( self::REFRESH, array( __CLASS__, 'cron' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ), 30 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
	}

	public static function ensure_cron() {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CRON ) ) wp_schedule_event( time() + 120, 'hourly', self::CRON );
	}

	/** Pide recalcular pronto en segundo plano (tras una limpieza). */
	public static function schedule_refresh() {
		if ( ! wp_next_scheduled( self::REFRESH ) ) wp_schedule_single_event( time() + 30, self::REFRESH );
	}

	public static function cron() {
		$stats = self::compute();
		self::store( $stats );
		self::alert( $stats );
	}

	public static function stored() {
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) ? $stats : array();
	}

	public static function store( array $stats ) {
		update_option( self::OPTION, $stats, false );
	}

	/** Cálculo con consultas acotadas (para el segundo plano, el botón y el MCP). */
	public static function compute( $now = null ) {
		global $wpdb;
		$now   = null === $now ? time() : (int) $now;
		$c     = $wpdb->comments;
		$types = "('" . implode( "','", Rules::TYPES ) . "')";
		// Sin recorrer la tabla de comentarios: los aprobados salen del contador de cada contenido que WordPress mantiene
		// (sin pedidos); pendientes, spam y papelera, del índice por estado (unos miles aun bajo ataque).
		$by          = array( '1' => 0, '0' => 0, 'spam' => 0, 'trash' => 0 );
		$by['1']     = (int) $wpdb->get_var( "SELECT SUM(comment_count) FROM {$wpdb->posts} WHERE post_type NOT IN ('shop_order', 'shop_order_refund', 'shop_order_placehold', 'shop_subscription')" );
		foreach ( (array) $wpdb->get_results( "SELECT comment_approved AS s, COUNT(*) AS n FROM {$c} WHERE comment_approved IN ('0', 'spam', 'trash') GROUP BY comment_approved", ARRAY_A ) as $row ) {
			$by[ (string) $row['s'] ] = (int) $row['n'];
		}
		// Muestra de los últimos aprobados y pendientes.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT comment_author, comment_author_email, comment_author_url, comment_content, comment_type, user_id FROM {$c} WHERE comment_approved IN ('0','1') AND comment_type IN {$types} ORDER BY comment_ID DESC LIMIT %d", self::SAMPLE ), ARRAY_A );
		$config = Settings::rules_config();
		$sample = count( (array) $rows );
		$links  = 0;
		$script = 0;
		$rules  = 0;
		foreach ( (array) $rows as $row ) {
			if ( Rules::count_links( $row['comment_content'] . ' ' . $row['comment_author'] ) > 0 ) $links++;
			$hits = Rules::script_hits( $row['comment_content'] . ' ' . $row['comment_author'], $config['scripts'] );
			if ( $hits && Rules::script_heavy( $row['comment_content'] . ' ' . $row['comment_author'], $hits ) ) $script++;
			if ( Rules::evaluate( $row, $config ) ) $rules++;
		}
		unset( $rows );
		// Por hora, últimas 24 horas (la más reciente al final). Tope de 50,000 filas.
		$hours = array_fill( 0, 24, 0 );
		$start = $now - $now % 3600 - 23 * 3600;
		$dates = (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_date_gmt FROM {$c} WHERE comment_date_gmt >= %s AND comment_type IN {$types} LIMIT 50000", gmdate( 'Y-m-d H:i:s', $start ) ) );
		foreach ( $dates as $date ) {
			$t = strtotime( $date . ' UTC' );
			$i = (int) floor( ( $t - $start ) / 3600 );
			if ( $i >= 0 && $i < 24 ) $hours[ $i ]++;
		}
		$capped = count( $dates ) >= 50000;
		unset( $dates );
		// La entrada con más comentarios aprobados y lo que pesa su página.
		$top = $wpdb->get_row( "SELECT ID, post_title, post_type, comment_count FROM {$wpdb->posts} WHERE comment_count > 0 ORDER BY comment_count DESC LIMIT 1", ARRAY_A );
		$top_out = null;
		if ( $top ) {
			// Peso por muestra (los 200 más recientes) por el contador de la entrada: sin sumar 150 mil filas cada hora.
			$lengths = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT LENGTH(comment_content) + LENGTH(comment_author) + LENGTH(comment_author_url) FROM {$c} WHERE comment_post_ID = %d AND comment_approved = '1' ORDER BY comment_ID DESC LIMIT 200", (int) $top['ID'] ) ) );
			$n       = (int) $top['comment_count'];
			$each    = $lengths ? (int) ( array_sum( $lengths ) / count( $lengths ) ) + self::MARKUP : 0;
			$paged   = get_option( 'page_comments' ) ? min( $n, max( 1, (int) get_option( 'comments_per_page' ) ) ) : $n;
			$top_out = array( 'id' => (int) $top['ID'], 'title' => (string) $top['post_title'], 'type' => (string) $top['post_type'], 'count' => $n, 'page_bytes' => $paged * $each, 'all_bytes' => $n * $each, 'paged' => (bool) get_option( 'page_comments' ) );
		}
		$open = count( (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE comment_status = 'open' AND post_status = 'publish' AND post_type <> 'product' LIMIT 1000" ) );
		return array(
			'at'         => $now,
			'approved'   => $by['1'],
			'pending'    => $by['0'],
			'spam'       => $by['spam'],
			'trash'      => $by['trash'],
			'sample'     => $sample,
			'links_pct'  => $sample ? round( 100 * $links / $sample, 1 ) : 0,
			'script_pct' => $sample ? round( 100 * $script / $sample, 1 ) : 0,
			'rules_pct'  => $sample ? round( 100 * $rules / $sample, 1 ) : 0,
			'hours'      => $hours,
			'hours_capped' => $capped,
			'last_hour'  => $hours[23],
			'max_hour'   => max( $hours ),
			'top'        => $top_out,
			'open_posts' => $open,
			'blocked'    => Guard::blocked( 24, $now ),
		);
	}

	/** Situación de riesgo con los ajustes de hoy: alertas activas, tipo => texto. */
	public static function alerts( array $stats ) {
		$out   = array();
		$hour  = (int) Settings::get( 'alert_hour' );
		$post  = (int) Settings::get( 'alert_post' );
		$recent = isset( $stats['hours'] ) ? max( (int) $stats['hours'][23], (int) $stats['hours'][22] ) : 0;
		if ( $hour > 0 && $recent > $hour ) $out['rate'] = sprintf( 'Están llegando muchos comentarios: %s en una hora (el aviso salta con más de %s).', number_format_i18n( $recent ), number_format_i18n( $hour ) );
		if ( $post > 0 && ! empty( $stats['top'] ) && (int) $stats['top']['count'] > $post ) $out['post'] = sprintf( '«%s» tiene %s comentarios publicados y su página pesa unos %s.', wp_strip_all_tags( $stats['top']['title'] ), number_format_i18n( (int) $stats['top']['count'] ), size_format( (int) $stats['top']['page_bytes'] ) );
		if ( Settings::get( 'protect' ) && Guard::custom_form() ) $out['custom_form'] = 'El tema usa un formulario de comentarios hecho a mano, que no trae la ficha de la protección: lo que llegue sin ella espera tu aprobación en vez de rechazarse. Para el bloqueo completo, el formulario debe usar el de WordPress (comment_form).';
		if ( ! get_option( 'comment_moderation' ) && ( 'open' === get_option( 'default_comment_status' ) || ! empty( $stats['open_posts'] ) ) ) $out['open'] = 'La moderación de comentarios está apagada y hay comentarios abiertos: cualquier comentario se publica solo, también el spam.';
		return $out;
	}

	/** Correo al administrador (como mucho uno por tipo cada 24 horas). */
	public static function alert( array $stats, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! Settings::get( 'alert_email' ) ) return array();
		$alerts = self::alerts( $stats );
		$sent   = get_option( self::ALERTED, array() );
		$sent   = is_array( $sent ) ? $sent : array();
		$new    = array();
		unset( $alerts['custom_form'] ); // Sólo en el escritorio: no es urgente.
		foreach ( $alerts as $kind => $text ) if ( (int) ( $sent[ $kind ] ?? 0 ) < $now - DAY_IN_SECONDS ) $new[ $kind ] = $text;
		if ( ! $new ) return array();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = "Hola:\n\nEn " . home_url( '/' ) . " pasa esto con los comentarios:\n\n- " . implode( "\n- ", $new ) . "\n\nQué hacer, en un clic: Digitalisimo → Seguridad → Comentarios (" . admin_url( 'admin.php?page=digitalisimo-security&tab=comments' ) . "): «Aplicar recomendado» y, si hay mucho spam, «Limpiar» (con respaldo y Deshacer).\n\nDIGITALÍSIMO Seguridad";
		wp_mail( get_option( 'admin_email' ), '[' . $site . '] Aviso de comentarios', $body );
		foreach ( array_keys( $new ) as $kind ) $sent[ $kind ] = $now;
		update_option( self::ALERTED, $sent, false );
		return array_keys( $new );
	}

	/** Avisos en el Escritorio, Comentarios, Plugins y las pantallas Digitalisimo (lee lo guardado: ninguna consulta pesada). */
	public static function notices() {
		if ( ! current_user_can( 'moderate_comments' ) || ! class_exists( '\\Digitalisimo_Notices' ) ) return;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo decide si se muestra.
		if ( ! in_array( $id, array( 'dashboard', 'edit-comments', 'plugins' ), true ) && 0 !== strpos( $page, 'digitalisimo' ) ) return;
		$alerts = self::alerts( self::stored() );
		if ( ! $alerts ) return;
		$link = '<a href="' . esc_url( admin_url( 'admin.php?page=digitalisimo-security&tab=comments' ) ) . '">Revisar y corregir</a>';
		foreach ( $alerts as $kind => $text ) {
			\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'security-comments-' . $kind ), 'open' === $kind ? 'error' : 'warning', '<p><strong>DIGITALÍSIMO Seguridad:</strong> ' . esc_html( $text ) . ' ' . $link . '</p>', array( 'hash' => array( $kind, 'open' === $kind ? '' : gmdate( 'Ymd' ) ), 'cap' => 'moderate_comments' ) );
		}
	}

	public static function tests( $tests ) {
		$tests['direct']['digitalisimo_security_comments'] = array( 'label' => 'Comentarios protegidos contra el spam', 'test' => array( __CLASS__, 'health' ) );
		return $tests;
	}

	public static function health() {
		$stats  = self::stored();
		$alerts = $stats ? self::alerts( $stats ) : array();
		$result = array(
			'label'       => 'Los comentarios están protegidos contra el spam',
			'status'      => 'good',
			'badge'       => array( 'label' => 'Seguridad', 'color' => 'blue' ),
			'description' => '',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=digitalisimo-security&tab=comments' ) ) . '">Abrir Comentarios en DIGITALÍSIMO Seguridad</a></p>',
			'test'        => 'digitalisimo_security_comments',
		);
		if ( ! Settings::get( 'protect' ) ) {
			$result['label']  = 'La protección de comentarios está apagada';
			$result['status'] = 'recommended';
		}
		if ( isset( $alerts['rate'] ) || isset( $alerts['post'] ) ) {
			$result['label']  = 'Hay señales de spam en los comentarios';
			$result['status'] = 'recommended';
		}
		if ( isset( $alerts['open'] ) ) {
			$result['label']  = 'La moderación de comentarios está apagada con comentarios abiertos';
			$result['status'] = 'critical';
		}
		$lines = array();
		foreach ( $alerts as $text ) $lines[] = $text;
		if ( $stats ) {
			$lines[] = sprintf( 'Aprobados: %s · pendientes: %s · spam: %s. De los últimos %s, %s%% traen enlaces y %s%% están en un alfabeto que el sitio no usa. Última hora: %s comentarios. Bloqueados en 24 horas: %s.', number_format_i18n( (int) $stats['approved'] ), number_format_i18n( (int) $stats['pending'] ), number_format_i18n( (int) $stats['spam'] ), number_format_i18n( (int) $stats['sample'] ), $stats['links_pct'], $stats['script_pct'], number_format_i18n( (int) $stats['last_hour'] ), number_format_i18n( array_sum( (array) $stats['blocked'] ) ) );
		} else {
			$lines[] = 'Las cifras se calculan en segundo plano y aparecerán aquí en unos minutos.';
			self::schedule_refresh();
		}
		$result['description'] = '<p>' . implode( '</p><p>', array_map( 'esc_html', $lines ) ) . '</p>';
		return $result;
	}
}
