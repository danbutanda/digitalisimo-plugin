<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pantalla de IndexNow: encenderlo, su clave, la cola y el registro (Digitalisimo_Integrations_IndexNow). Es de SEO y
 * funciona sin IA Tools; se abre desde SEO → Indexación y, con IA Tools, también desde SEO AI.
 */
class Digitalisimo_Integrations_SEO_AI_IndexNow_Tools {
	const OPTION = 'digitalisimo_integrations_options';
	public static function init() { add_action( 'admin_menu', array( __CLASS__, 'menu' ), 33 ); add_action( 'admin_post_digitalisimo_indexnow_tools', array( __CLASS__, 'action' ) ); }
	public static function menu() { add_submenu_page( null, 'IndexNow', 'IndexNow', 'manage_options', 'digitalisimo-seo-ai-indexnow', array( __CLASS__, 'page' ) ); }
	public static function action() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_indexnow_tools' ) ) wp_die( esc_html__( 'Solicitud no autorizada.', 'digitalisimo-integrations' ) );
		$action = sanitize_key( wp_unslash( $_POST['indexnow_action'] ?? '' ) ); $option = (array) get_option( self::OPTION, array() );
		if ( 'save' === $action ) {
			$option['seo_ai_indexnow_enabled'] = empty( $_POST['indexnow_enabled'] ) ? 0 : 1;
			$option['seo_ai_indexnow_auto']    = empty( $_POST['indexnow_auto'] ) ? 0 : 1;
			// Encenderlo sin clave la genera: sin clave no hay envío.
			$keys = array( 'seo_ai_indexnow_enabled', 'seo_ai_indexnow_auto' );
			if ( $option['seo_ai_indexnow_enabled'] && '' === (string) Digitalisimo_Integrations_Settings::get( 'seo_ai_indexnow_key' ) ) { $option['seo_ai_indexnow_key'] = wp_generate_password( 32, false, false ); $keys[] = 'seo_ai_indexnow_key'; }
			update_option( self::OPTION, $option, true );
			Digitalisimo_Integrations_Settings::personalize( $keys );
			Digitalisimo_Integrations_IndexNow::refresh_rewrites();
		}
		if ( 'generate' === $action ) { $option['seo_ai_indexnow_key'] = wp_generate_password( 32, false, false ); $option['seo_ai_indexnow_enabled'] = 1; update_option( self::OPTION, $option, true ); Digitalisimo_Integrations_Settings::personalize( array( 'seo_ai_indexnow_key', 'seo_ai_indexnow_enabled' ) ); Digitalisimo_Integrations_IndexNow::refresh_rewrites(); }
		if ( 'send' === $action ) wp_schedule_single_event( time() + 1, Digitalisimo_Integrations_IndexNow::HOOK );
		if ( 'resend' === $action ) { $url = esc_url_raw( wp_unslash( $_POST['indexnow_url'] ?? '' ) ); $kind = sanitize_key( wp_unslash( $_POST['indexnow_kind'] ?? 'update' ) ); if ( $url ) Digitalisimo_Integrations_IndexNow::queue_url( $url, $kind, true ); wp_schedule_single_event( time() + 1, Digitalisimo_Integrations_IndexNow::HOOK ); }
		wp_safe_redirect( add_query_arg( array( 'page' => 'digitalisimo-seo-ai-indexnow', 'updated' => $action ), admin_url( 'admin.php' ) ) ); exit;
	}
	private static function form_open( $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'; wp_nonce_field( 'digitalisimo_indexnow_tools' ); echo '<input type="hidden" name="action" value="digitalisimo_indexnow_tools"><input type="hidden" name="indexnow_action" value="' . esc_attr( $action ) . '">';
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) return; $option = Digitalisimo_Integrations_Settings::effective_over( (array) get_option( self::OPTION, array() ), array( 'seo_ai_indexnow_key', 'seo_ai_indexnow_enabled', 'seo_ai_indexnow_auto' ) ); $key = $option['seo_ai_indexnow_key'] ?? ''; $queue = (array) get_option( Digitalisimo_Integrations_IndexNow::QUEUE, array() ); $log = (array) get_option( Digitalisimo_Integrations_IndexNow::LOG, array() );
		echo '<div class="wrap"><h1>IndexNow</h1><hr class="wp-header-end"><p><a href="' . esc_url( admin_url( 'admin.php?page=digitalisimo-seo-indexing' ) ) . '">← Volver a SEO → Indexación</a></p><p>IndexNow avisa a los buscadores que lo admiten (Bing y otros) cuando publicas, cambias o retiras un contenido, para que lo visiten antes. Es gratuito. Una respuesta correcta confirma que recibieron el aviso, no que lo indexen.</p>';
		if ( '0' === (string) get_option( 'blog_public', '1' ) ) echo '<div class="notice notice-warning inline"><p>Este sitio pide a los buscadores que no lo indexen (Ajustes → Lectura): mientras siga así no se envía nada.</p></div>';
		self::form_open( 'save' );
		echo '<p><label><input type="checkbox" name="indexnow_enabled" value="1" ' . checked( ! empty( $option['seo_ai_indexnow_enabled'] ), true, false ) . '> Activar IndexNow</label><br><label><input type="checkbox" name="indexnow_auto" value="1" ' . checked( ! isset( $option['seo_ai_indexnow_auto'] ) || ! empty( $option['seo_ai_indexnow_auto'] ), true, false ) . '> Avisar automáticamente al publicar, cambiar o retirar un contenido</label></p>';
		submit_button( 'Guardar', 'primary', 'submit', false ); echo '</form>';
		echo '<p><strong>Clave:</strong> ' . ( $key ? '<code>' . esc_html( $key ) . '</code>' : 'Sin configurar (se genera al activar)' ) . '</p>';
		if ( $key ) echo '<p><strong>Archivo de la clave:</strong> <a href="' . esc_url( home_url( '/' . $key . '.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/' . $key . '.txt' ) ) . '</a></p>';
		self::form_open( 'generate' ); submit_button( 'Generar otra clave', 'secondary', 'submit', false ); echo '</form> '; self::form_open( 'send' ); submit_button( 'Procesar cola', 'secondary', 'submit', false ); echo '</form><h2>Cola (' . count( $queue ) . ')</h2><p>Los cambios se procesan en segundo plano por lotes, con hasta cuatro reintentos si el servicio no contesta o pide esperar.</p><h2>Últimos envíos</h2><table class="widefat striped"><thead><tr><th>URL</th><th>Acción</th><th>HTTP</th><th>Intentos</th><th>Resultado</th><th>Fecha</th><th></th></tr></thead><tbody>';
		foreach ( array_slice( array_reverse( $log ), 0, 50 ) as $row ) { echo '<tr><td>' . esc_html( $row['url'] ?? '' ) . '</td><td>' . esc_html( $row['action'] ?? '' ) . '</td><td>' . esc_html( $row['status'] ?? '' ) . '</td><td>' . esc_html( $row['tries'] ?? 0 ) . '</td><td>' . esc_html( $row['result'] ?? '' ) . '</td><td>' . esc_html( date_i18n( 'Y-m-d H:i', (int) ( $row['time'] ?? 0 ) ) ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'digitalisimo_indexnow_tools' ); echo '<input type="hidden" name="action" value="digitalisimo_indexnow_tools"><input type="hidden" name="indexnow_action" value="resend"><input type="hidden" name="indexnow_url" value="' . esc_attr( $row['url'] ?? '' ) . '"><input type="hidden" name="indexnow_kind" value="' . esc_attr( $row['action'] ?? 'update' ) . '"><button class="button button-small">Reenviar</button></form></td></tr>'; } echo '</tbody></table></div>';
	}
}
