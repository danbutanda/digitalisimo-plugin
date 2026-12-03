<?php
/**
 * Pestaña Digitalisimo → Seguridad → Comentarios: estado (lo guardado por la detección), ajustes recomendados en un
 * clic, la protección (con herencia de la red), cerrar en todo el sitio, limpiar con respaldo y la lista de respaldos
 * con «Descargar» y «Deshacer». En la red sólo se definen los valores que heredan los sitios.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const AJAX     = 'digitalisimo_security_comments';
	const SAVE     = 'digitalisimo_security_comments_save';
	const RECOMMEND = 'digitalisimo_security_comments_recommended';
	const REFRESH  = 'digitalisimo_security_comments_refresh';
	const DOWNLOAD = 'digitalisimo_security_comments_download';
	const FORGET   = 'digitalisimo_security_comments_forget';

	public static function init() {
		add_filter( 'digitalisimo_security_admin_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		foreach ( array( self::SAVE => 'save', self::RECOMMEND => 'recommend', self::REFRESH => 'refresh', self::DOWNLOAD => 'download', self::FORGET => 'forget' ) as $action => $method ) add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
	}

	public static function tab( $tabs ) {
		$tabs['comments'] = array( 'label' => 'Comentarios', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	private static function url( $network = false, array $args = array() ) {
		$base = $network ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' );
		return add_query_arg( array_merge( array( 'page' => 'digitalisimo-security', 'tab' => 'comments' ), $args ), $base );
	}

	private static function flash( $text ) {
		set_transient( 'digitalisimo_security_comments_msg_' . get_current_user_id(), (string) $text, MINUTE_IN_SECONDS );
	}

	private static function post_form( $action, $inner, $network = false ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="scope" value="' . ( $network ? 'network' : 'site' ) . '">' . $inner . '</form>';
	}

	/* ------------------------------------------------------------------ Pantalla */

	public static function render( $network = false ) {
		$message = get_transient( 'digitalisimo_security_comments_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_security_comments_msg_' . get_current_user_id() );
			$error = 0 === strpos( $message, 'error:' );
			echo '<div class="notice inline ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $error ? substr( $message, 6 ) : $message ) . '</p></div>';
		}
		if ( $network ) {
			echo '<h2>Comentarios: valores de la red</h2><p>Lo que definas aquí lo heredan todos los sitios; cada sitio puede personalizarlo en su propia pantalla de Seguridad. La limpieza y los ajustes recomendados se hacen en cada sitio.</p>';
			self::settings_form( true );
			return;
		}
		self::status_box();
		self::recommended_box();
		echo '<h2>Protección</h2><p>Encendida de fábrica. Lo que no pasa va a spam (o se rechaza), nunca se publica. Administradores y editores no pasan por estos filtros; quien tiene sesión iniciada nunca se rechaza: si algo no pasa, su comentario espera tu aprobación.</p>';
		self::settings_form( false );
		self::clean_box();
		self::close_box();
		self::runs_box();
		self::script();
	}

	private static function status_box() {
		$stats = Stats::stored();
		echo '<h2>Estado</h2>';
		if ( ! $stats ) {
			echo '<p>Las cifras se calculan en segundo plano cada hora.</p>';
		} else {
			$alerts = Stats::alerts( $stats );
			foreach ( $alerts as $kind => $text ) echo '<div class="notice inline ' . ( 'open' === $kind ? 'notice-error' : 'notice-warning' ) . '"><p>' . esc_html( $text ) . '</p></div>';
			$rows = array(
				'Aprobados'                         => number_format_i18n( (int) $stats['approved'] ),
				'Pendientes de aprobar'             => number_format_i18n( (int) $stats['pending'] ),
				'En spam'                           => number_format_i18n( (int) $stats['spam'] ),
				'Con enlaces (últimos ' . number_format_i18n( (int) $stats['sample'] ) . ')' => $stats['links_pct'] . ' %',
				'En un alfabeto que el sitio no usa' => $stats['script_pct'] . ' %',
				'No pasarían las reglas de spam'    => $stats['rules_pct'] . ' %',
				'Llegados en la última hora'        => number_format_i18n( (int) $stats['last_hour'] ) . ' (máximo en 24 horas: ' . number_format_i18n( (int) $stats['max_hour'] ) . ( ! empty( $stats['hours_capped'] ) ? ', más de 50,000 en el día' : '' ) . ')',
				'Bloqueados en 24 horas'            => number_format_i18n( array_sum( (array) $stats['blocked'] ) ),
			);
			if ( ! empty( $stats['top'] ) ) $rows['Entrada con más comentarios'] = sprintf( '«%s»: %s publicados; su página pesa unos %s%s', wp_strip_all_tags( $stats['top']['title'] ), number_format_i18n( (int) $stats['top']['count'] ), size_format( (int) $stats['top']['page_bytes'] ), $stats['top']['paged'] ? ' (por páginas)' : ' (todos en una página)' );
			echo '<table class="widefat striped" style="max-width:820px"><tbody>';
			foreach ( $rows as $label => $value ) echo '<tr><th scope="row" style="width:40%">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			echo '</tbody></table>';
			$why = array();
			foreach ( (array) $stats['blocked'] as $reason => $n ) $why[] = Rules::describe( $reason ) . ': ' . number_format_i18n( (int) $n );
			if ( $why ) echo '<p class="description">Por qué se bloquearon: ' . esc_html( implode( ' · ', $why ) ) . '.</p>';
			echo '<p class="description">Calculado el ' . esc_html( wp_date( 'j/m/Y H:i', (int) $stats['at'] ) ) . '.</p>';
		}
		echo '<p>' . self::post_form( self::REFRESH, '<button class="button">Actualizar ahora</button>' ) . '</p>';
	}

	private static function recommended_box() {
		$labels = array( 'comment_moderation' => 'Aprobar cada comentario', 'default_comment_status' => 'Comentarios en entradas nuevas', 'default_ping_status' => 'Avisos de enlaces en entradas nuevas', 'close_comments_for_old_posts' => 'Cerrar en entradas viejas', 'page_comments' => 'Comentarios por páginas' );
		$plain  = array( '1' => 'Sí', '0' => 'No', '' => 'No', 'open' => 'Abiertos', 'closed' => 'Cerrados' );
		echo '<h2>Ajustes recomendados</h2><table class="widefat striped" style="max-width:820px"><thead><tr><th>Ajuste</th><th>Ahora</th><th>Recomendado</th><th>Por qué</th></tr></thead><tbody>';
		foreach ( Settings::recommended() as $option => $row ) {
			if ( ! isset( $labels[ $option ] ) ) continue;
			$now  = (string) get_option( $option );
			$want = $row[0];
			if ( 'close_comments_for_old_posts' === $option ) {
				$now  = $now ? 'Sí, a los ' . (int) get_option( 'close_comments_days_old' ) . ' días' : 'No';
				$want = 'Sí, a los ' . (int) Settings::get( 'close_days' ) . ' días';
			} elseif ( 'page_comments' === $option ) {
				$now  = $now ? 'Sí, ' . (int) get_option( 'comments_per_page' ) . ' por página' : 'No, todos en una página';
				$want = 'Sí, 50 por página';
			} else {
				$now  = $plain[ $now ] ?? $now;
				$want = $plain[ $want ] ?? $want;
			}
			echo '<tr><td>' . esc_html( $labels[ $option ] ) . '</td><td>' . esc_html( $now ) . '</td><td>' . esc_html( $want ) . '</td><td>' . esc_html( $row[1] ) . '</td></tr>';
		}
		echo '</tbody></table><p>';
		if ( Settings::recommended_applied() ) echo '<strong>Ya está todo como se recomienda.</strong> ';
		else echo self::post_form( self::RECOMMEND, '<input type="hidden" name="do" value="apply"><button class="button button-primary">Aplicar recomendado</button>' ) . ' ';
		if ( get_option( Settings::PREVIOUS ) ) echo self::post_form( self::RECOMMEND, '<input type="hidden" name="do" value="revert"><button class="button">Volver a como estaba</button>' );
		echo '</p>';
	}

	private static function settings_form( $network ) {
		$values = $network ? Settings::network_values() : Settings::all();
		$fields = array(
			'protect'          => array( 'checkbox', 'Proteger los comentarios', 'Campo trampa, ficha de tiempo, límite por conexión y reglas de contenido.' ),
			'require_token'    => array( 'checkbox', 'Rechazar lo que no sale del formulario del sitio', 'Los robots mandan comentarios directo, sin abrir la página. Apágalo sólo si tu tema usa un formulario hecho a mano: entonces esos comentarios esperarán tu aprobación.' ),
			'min_seconds'      => array( 'select', 'Tiempo mínimo para escribir', 'Un comentario enviado antes de este tiempo lo mandó un robot.' ),
			'per_ip_hour'      => array( 'select', 'Comentarios por hora desde una misma conexión', 'Pasado el límite se rechazan con «espera un rato».' ),
			'max_links'        => array( 'select', 'Enlaces permitidos en un comentario', 'Casi todo el spam trae enlaces.' ),
			'scripts_auto'     => array( 'checkbox', 'Bloquear alfabetos que el sitio no usa (automático según su idioma)', 'Si lo apagas, elige abajo cuáles bloquear.' ),
			'scripts'          => array( 'scripts', 'Alfabetos a bloquear', 'Sólo cuenta si el automático está apagado.' ),
			'words'            => array( 'textarea', 'Palabras de spam', 'Una por línea. Un comentario que las contenga no pasa.' ),
			'block_author_url' => array( 'checkbox', 'Quitar el campo «Web» del formulario', 'Si alguien lo manda igual, no pasa.' ),
			'no_pings'         => array( 'checkbox', 'Apagar pingbacks y trackbacks', 'Avisos automáticos de enlaces entre sitios: hoy los usa casi sólo el spam.' ),
			'action'           => array( 'select', 'Qué hacer con lo que no pasa', 'En spam lo puedes revisar; rechazado no se guarda.' ),
			'alert_hour'       => array( 'select', 'Avisar si llegan', 'Aviso en el escritorio y correo al administrador (uno al día como mucho).' ),
			'alert_post'       => array( 'select', 'Avisar si una entrada tiene', 'Comentarios publicados en una sola entrada.' ),
			'alert_email'      => array( 'checkbox', 'Mandar los avisos por correo', 'Al correo de administración del sitio.' ),
			'close_days'       => array( 'select', 'Entradas viejas: cerrar a los', 'Lo usa «Aplicar recomendado».' ),
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '"><input type="hidden" name="scope" value="' . ( $network ? 'network' : 'site' ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields as $key => $field ) {
			list( $type, $label, $help ) = $field;
			$inherit = ! $network && Settings::inherits( $key );
			$id      = 'dsc_' . $key;
			$name    = 'values[' . $key . ']';
			$dis     = $inherit ? ' disabled' : '';
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'checkbox' === $type ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $values[ $key ] ), true, false ) . $dis . '> Activar</label>';
			} elseif ( 'select' === $type ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $dis . '>';
				foreach ( Settings::choices( $key ) as $value => $text ) echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $values[ $key ], (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
				echo '</select>';
			} elseif ( 'scripts' === $type ) {
				echo '<fieldset id="' . esc_attr( $id ) . '"' . $dis . '>';
				foreach ( Rules::SCRIPTS as $script => $row ) echo '<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="values[scripts][]" value="' . esc_attr( $script ) . '"' . checked( in_array( $script, (array) $values['scripts'], true ), true, false ) . '> ' . esc_html( $row[0] ) . '</label>';
				echo '</fieldset>';
				if ( ! $network ) echo '<p class="description">Con el automático, hoy se bloquean: ' . esc_html( implode( ', ', array_map( static function ( $k ) { return Rules::SCRIPTS[ $k ][0]; }, Rules::blocked_scripts( Settings::site_locales() ) ) ) ) . '.</p>';
			} else {
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="6" cols="40"' . $dis . '>' . esc_textarea( (string) $values[ $key ] ) . '</textarea>';
			}
			echo '<p class="description">' . esc_html( $help ) . '</p>';
			if ( is_multisite() && ! $network ) echo '<p><input type="hidden" name="inherit[' . esc_attr( $key ) . ']" value="0"><label><input type="checkbox" class="digitalisimo-security-inherit" data-field="' . esc_attr( $id ) . '" name="inherit[' . esc_attr( $key ) . ']" value="1"' . checked( $inherit, true, false ) . '> Heredar de la red</label></p>';
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button( $network ? 'Guardar valores de red' : 'Guardar protección' );
		echo '</form>';
	}

	private static function clean_box() {
		echo '<h2>Limpiar</h2><p>Primero se guarda un respaldo de todo lo que se va a borrar (comentarios y sus datos), y sólo después se borra, por partes, sin trabar el sitio. Puedes descargar el respaldo o deshacer la limpieza durante ' . (int) Cleaner::KEEP_DAYS . ' días. Nunca se tocan las notas de pedidos ni otros registros internos.</p>';
		echo '<p><label for="dsc-filter">Qué borrar</label> <select id="dsc-filter">';
		foreach ( Cleaner::FILTERS as $key => $label ) echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		echo '</select> <button type="button" class="button" id="dsc-preview">Contar</button></p>';
		echo '<p id="dsc-confirm-row" style="display:none"><label>Esto borra también los comentarios buenos. Para seguir escribe <strong>' . esc_html( Cleaner::CONFIRM_ALL ) . '</strong>: <input type="text" id="dsc-confirm" autocomplete="off"></label></p>';
		echo '<div id="dsc-preview-out" aria-live="polite"></div>';
		echo '<p><button type="button" class="button button-primary" id="dsc-clean">Limpiar</button></p>';
		echo '<div id="dsc-progress" style="display:none;max-width:640px"><div class="digitalisimo-progress"><div id="dsc-bar" class="digitalisimo-progress__bar"></div></div><p id="dsc-status" aria-live="polite"></p></div>';
	}

	private static function close_box() {
		echo '<h2>Cerrar comentarios en todo el sitio</h2><p>Cierra los comentarios y los avisos de enlaces de todas las entradas, páginas y adjuntos que los tengan abiertos, por partes. Lo publicado no se borra y se puede reabrir tal como estaba desde la lista de abajo.</p>';
		echo '<p><label><input type="checkbox" id="dsc-products"> Cerrar también las reseñas de los productos</label></p><p><button type="button" class="button" id="dsc-close">Cerrar comentarios en todo el sitio</button></p>';
	}

	private static function runs_box() {
		$runs = Cleaner::runs();
		echo '<h2>Respaldos</h2>';
		if ( ! $runs ) {
			echo '<p>Todavía no hay limpiezas ni cierres.</p>';
			return;
		}
		$status = array( 'running' => 'En curso', 'ready' => 'Listo', 'restored' => 'Deshecho', 'failed' => 'Se detuvo (se puede deshacer lo hecho)' );
		echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>Fecha</th><th>Qué</th><th>Cuántos</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
		foreach ( $runs as $run ) {
			$what = 'clean' === $run['kind'] ? 'Limpieza: ' . ( Cleaner::FILTERS[ $run['filter'] ] ?? $run['filter'] ) : 'Cierre de comentarios' . ( ! empty( $run['products'] ) ? ' (con productos)' : '' );
			echo '<tr><td>' . esc_html( wp_date( 'j/m/Y H:i', (int) $run['date'] ) ) . '</td><td>' . esc_html( $what ) . '</td><td>' . esc_html( number_format_i18n( (int) $run['count'] ) ) . ( ! empty( $run['bytes'] ) ? ' · ' . esc_html( size_format( (int) $run['bytes'] ) ) : '' ) . '</td><td>' . esc_html( $status[ $run['status'] ] ?? $run['status'] ) . '</td><td>';
			if ( in_array( $run['status'], array( 'ready', 'failed' ), true ) ) {
				if ( 'clean' === $run['kind'] ) echo self::post_form( self::DOWNLOAD, '<input type="hidden" name="run" value="' . esc_attr( $run['id'] ) . '"><button class="button">Descargar</button>' ) . ' ';
				echo '<button type="button" class="button dsc-undo" data-kind="' . ( 'clean' === $run['kind'] ? 'undo' : 'reopen' ) . '" data-run="' . esc_attr( $run['id'] ) . '">' . ( 'clean' === $run['kind'] ? 'Deshacer' : 'Reabrir' ) . '</button> ';
			}
			if ( 'running' !== $run['status'] ) echo self::post_form( self::FORGET, '<input type="hidden" name="run" value="' . esc_attr( $run['id'] ) . '"><button class="button-link" onclick="return confirm(\'¿Borrar este respaldo? Ya no se podrá deshacer.\')">Borrar respaldo</button>' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function script() {
		$data = array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::AJAX ), 'action' => self::AJAX, 'running' => Cleaner::running(), 'confirmAll' => Cleaner::CONFIRM_ALL );
		echo '<script>(function(){var D=' . wp_json_encode( $data ) . ',$=function(i){return document.getElementById(i)};function call(p){p.action=D.action;p.nonce=D.nonce;return fetch(D.url,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8"},body:new URLSearchParams(p).toString()}).then(function(r){return r.json()}).then(function(r){if(!r.success)throw new Error((r.data&&r.data.message)||"No se pudo completar.");return r.data})}var running=false;function show(d){$("dsc-progress").style.display="block";$("dsc-bar").style.width=(d.percent||0)+"%";$("dsc-status").textContent=d.message||""}function loop(){call({op:"step"}).then(function(d){show(d);if(d.running){setTimeout(loop,d.busy?3000:300)}else{running=false;setTimeout(function(){location.reload()},2500)}}).catch(function(e){running=false;$("dsc-status").textContent=e.message+" Puedes volver a intentarlo: lo hecho no se pierde."})}function start(p,ask){if(running)return;if(ask&&!confirm(ask))return;running=true;$("dsc-progress").style.display="block";$("dsc-status").textContent="Empezando…";call(Object.assign({op:"start"},p)).then(function(d){show(d);loop()}).catch(function(e){running=false;$("dsc-status").textContent=e.message})}var f=$("dsc-filter");if(f){f.addEventListener("change",function(){$("dsc-confirm-row").style.display=f.value==="all"?"block":"none"});$("dsc-preview").addEventListener("click",function(){$("dsc-preview-out").textContent="Contando…";call({op:"preview",filter:f.value}).then(function(d){var t=(d.exact?"Se borrarían ":"Se borrarían unos ")+Number(d.count).toLocaleString()+" comentarios.";(d.sample||[]).forEach(function(s){t+="\n· "+s.author+": "+s.excerpt+(s.why?" ("+s.why+")":"")});$("dsc-preview-out").innerText=t}).catch(function(e){$("dsc-preview-out").textContent=e.message})});$("dsc-clean").addEventListener("click",function(){start({kind:"clean",filter:f.value,confirm:($("dsc-confirm")||{}).value||""},"Se guardará un respaldo y después se borrarán los comentarios elegidos. ¿Seguir?")})}var c=$("dsc-close");if(c)c.addEventListener("click",function(){start({kind:"close",products:$("dsc-products").checked?"1":""},"Se cerrarán los comentarios en todo el sitio (se pueden reabrir). ¿Seguir?")});document.querySelectorAll(".dsc-undo").forEach(function(b){b.addEventListener("click",function(){start({kind:b.dataset.kind,run:b.dataset.run},b.dataset.kind==="undo"?"Se restaurarán los comentarios de este respaldo. ¿Seguir?":"Se reabrirán los comentarios tal como estaban. ¿Seguir?")})});document.querySelectorAll(".digitalisimo-security-inherit").forEach(function(b){b.addEventListener("change",function(){var x=$(b.dataset.field);if(x)x.disabled=b.checked})});if(D.running){running=true;loop()}})();</script>';
	}

	/* ------------------------------------------------------------------ Acciones */

	private static function guard( $action, $network = false ) {
		if ( ! current_user_can( $network ? 'manage_network_options' : 'manage_options' ) ) wp_die( esc_html__( 'No tienes permiso para cambiar la seguridad de los comentarios.', 'digitalisimo-security' ), 403 );
		check_admin_referer( $action );
	}

	private static function scope() {
		return is_multisite() && 'network' === sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- se comprueba en guard().
	}

	public static function save() {
		$network = self::scope();
		self::guard( self::SAVE, $network );
		Settings::save_input( $network, (array) wp_unslash( $_POST['values'] ?? array() ), (array) wp_unslash( $_POST['inherit'] ?? array() ) );
		self::flash( 'Protección guardada.' );
		wp_safe_redirect( self::url( $network ) );
		exit;
	}

	public static function recommend() {
		self::guard( self::RECOMMEND );
		if ( 'revert' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
			Settings::revert_recommended();
			self::flash( 'Los ajustes de comentarios volvieron a como estaban.' );
		} else {
			$changed = Settings::apply_recommended();
			self::flash( $changed ? 'Ajustes recomendados aplicados.' : 'Ya estaba todo como se recomienda.' );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function refresh() {
		self::guard( self::REFRESH );
		Stats::store( Stats::compute() );
		self::flash( 'Cifras actualizadas.' );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function download() {
		self::guard( self::DOWNLOAD );
		if ( ! Cleaner::stream( sanitize_text_field( wp_unslash( $_POST['run'] ?? '' ) ) ) ) wp_die( esc_html__( 'Ese respaldo no existe.', 'digitalisimo-security' ), 404 );
		exit;
	}

	public static function forget() {
		self::guard( self::FORGET );
		$ok = Cleaner::forget( sanitize_text_field( wp_unslash( $_POST['run'] ?? '' ) ) );
		self::flash( $ok ? 'Respaldo borrado.' : 'error:No se puede borrar un respaldo mientras se usa.' );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'No tienes permiso.' ), 403 );
		check_ajax_referer( self::AJAX, 'nonce' );
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( 'preview' === $op ) {
			$result = Cleaner::preview( sanitize_key( wp_unslash( $_POST['filter'] ?? '' ) ) );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			wp_send_json_success( $result );
		}
		if ( 'start' === $op ) {
			$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
			$job  = Cleaner::start( $kind, array( 'filter' => sanitize_key( wp_unslash( $_POST['filter'] ?? '' ) ), 'confirm' => sanitize_text_field( wp_unslash( $_POST['confirm'] ?? '' ) ), 'products' => ! empty( $_POST['products'] ), 'run' => sanitize_text_field( wp_unslash( $_POST['run'] ?? '' ) ) ) );
			if ( is_wp_error( $job ) ) wp_send_json_error( array( 'message' => $job->get_error_message() ) );
			wp_send_json_success( Cleaner::progress( $job ) );
		}
		if ( 'step' === $op ) wp_send_json_success( Cleaner::progress( Cleaner::step( 8 ) ) );
		wp_send_json_success( Cleaner::progress() );
	}
}
