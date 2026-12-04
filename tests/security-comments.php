<?php
/**
 * DIGITALÍSIMO Seguridad · módulo Comentarios: la protección al llegar un comentario (docs/SEGURIDAD.md, fase 1).
 *
 * Casos reales del 2026-12-03 (cuatro sitios de clientes con moderación apagada: 579 mil comentarios auto-aprobados,
 * 152 mil en una sola entrada, casinos publicados): 99 % con enlaces, la mitad en cirílico, autor y correo distintos en
 * cada uno, decenas por hora y enviados directo a wp-comments-post.php.
 *
 * Comprueba: encendido de fábrica; campo trampa; ficha de tiempo (firma, demasiado rápida, vieja, falsa, de otra
 * entrada, del futuro); envío directo sin ficha rechazado (y en moderación durante la gracia); límite por conexión con la
 * IP real (sin creerle a X-Forwarded-For de cualquiera); reglas de contenido (enlaces, alfabetos según el idioma del
 * sitio, palabras, web del autor); tipos internos intocables (notas de pedidos, registros, webhooks); nunca sube el
 * estado; moderadores sin filtros y usuarios con sesión nunca rechazados; pingbacks y trackbacks apagados (también
 * XML-RPC); reseñas de WooCommerce; ajustes recomendados con «Volver a como estaba»; herencia de red; MCP.
 */
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DIGITALISIMO_SECURITY_DIR', dirname( __DIR__ ) . '/digitalisimo-security/' );
	$GLOBALS['t'] = array();
	function t_reset() {
		$GLOBALS['t'] = array( 'options' => array(), 'network' => array(), 'transients' => array(), 'hooks' => array(), 'multisite' => false, 'locale' => 'es_MX', 'caps' => array(), 'logged' => false, 'abilities' => array() );
		$_POST   = array();
		$_SERVER = array( 'REMOTE_ADDR' => '203.0.113.7' );
	}
	t_reset();
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = '' ) { $this->code = $code; $this->message = $message; $this->data = $data; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
		public function get_error_code() { return $this->code; }
	}
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t']['hooks'][ $hook ][] = array( $cb, $prio ); return true; }
	function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { return add_action( $hook, $cb, $prio, $args ); }
	function has_filter( $hook ) { return ! empty( $GLOBALS['t']['hooks'][ $hook ] ); }
	function has_action( $hook ) { return has_filter( $hook ); }
	function apply_filters( $hook, $value ) { return $value; }
	function do_action() {}
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['t']['options'] ) ? $GLOBALS['t']['options'][ $k ] : $d; }
	function update_option( $k, $v, $a = null ) { $GLOBALS['t']['options'][ $k ] = $v; return true; }
	function delete_option( $k ) { unset( $GLOBALS['t']['options'][ $k ] ); return true; }
	function get_site_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['t']['network'] ) ? $GLOBALS['t']['network'][ $k ] : $d; }
	function update_site_option( $k, $v ) { $GLOBALS['t']['network'][ $k ] = $v; return true; }
	function get_transient( $k ) { return $GLOBALS['t']['transients'][ $k ] ?? false; }
	function set_transient( $k, $v, $e = 0 ) { $GLOBALS['t']['transients'][ $k ] = $v; return true; }
	function delete_transient( $k ) { unset( $GLOBALS['t']['transients'][ $k ] ); return true; }
	function is_multisite() { return $GLOBALS['t']['multisite']; }
	function get_locale() { return $GLOBALS['t']['locale']; }
	function wp_salt( $s = '' ) { return 'sal-de-prueba-' . $s; }
	function get_current_blog_id() { return 1; }
	function is_user_logged_in() { return $GLOBALS['t']['logged']; }
	function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['t']['caps'], true ); }
	function user_can( $user, $cap ) { return false; }
	function wp_unslash( $v ) { return $v; }
	function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
	function esc_url( $v ) { return (string) $v; }
	function esc_js( $v ) { return (string) $v; }
	function add_query_arg( $k, $v, $url ) { return $url . '?' . $k . '=' . $v; }
	function rest_url( $p ) { return 'https://sitio.test/wp-json/' . $p; }
	function get_the_ID() { return 0; }
	function wp_doing_ajax() { return ! empty( $GLOBALS['t']['ajax'] ); }
	function is_singular() { return true; }
	function comments_open() { return true; }
	function is_admin() { return false; }
	function post_password_required() { return ! empty( $GLOBALS['t']['password'] ); }
	function home_url( $p = '' ) { return 'https://sitio.test' . $p; }
	function number_format_i18n( $n ) { return number_format( (float) $n ); }
	function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
	function size_format( $b ) { return $b . ' B'; }
	function wp_register_ability_category( $id, $args ) { $GLOBALS['t']['categories'][ $id ] = $args; }
	function wp_register_ability( $id, $args ) { $GLOBALS['t']['abilities'][ $id ] = $args; }

	$problems = array();
	function check( $ok, $message ) { if ( ! $ok ) $GLOBALS['problems'][] = $message; }

	$base = DIGITALISIMO_SECURITY_DIR . 'modules/comments/';
	foreach ( array( 'class-rules.php', 'class-settings.php', 'class-guard.php', 'class-cleaner.php', 'class-stats.php', 'class-abilities.php' ) as $file ) {
		if ( ! is_file( $base . $file ) ) { fwrite( STDERR, "FALLO: falta digitalisimo-security/modules/comments/$file\n" ); exit( 1 ); }
		require $base . $file;
	}
	$G = 'Digitalisimo\\Security\\Comments\\Guard';
	$S = 'Digitalisimo\\Security\\Comments\\Settings';
	$R = 'Digitalisimo\\Security\\Comments\\Rules';
	$A = 'Digitalisimo\\Security\\Comments\\Abilities';

	$clean   = array( 'comment_post_ID' => 5, 'comment_author' => 'María López', 'comment_author_email' => 'maria@example.com', 'comment_author_url' => '', 'comment_content' => 'Muy buena explicación, gracias. ¿Atienden los sábados?', 'comment_type' => 'comment', 'user_id' => 0 );
	$spam_ru = array_merge( $clean, array( 'comment_author' => 'Kazino', 'comment_content' => 'Лучшее онлайн казино с бонусами для новых игроков, заходите сейчас https://kazino.example/ru' ) );
	$links2  = array_merge( $clean, array( 'comment_content' => 'Mira esto https://a.example y también https://b.example' ) );
	/** Un envío por el formulario: pre_comment_on_post y luego pre_comment_approved. */
	function submit( array $data, array $post, $approved = 1 ) {
		$_POST = $post;
		Digitalisimo\Security\Comments\Guard::on_submission( (int) $data['comment_post_ID'] );
		return Digitalisimo\Security\Comments\Guard::approve( $approved, $data );
	}
	function after_grace() { $GLOBALS['t']['options']['digitalisimo_security_comments_since'] = time() - 4 * DAY_IN_SECONDS; }

	/* 1. Encendida de fábrica, sin nada guardado. */
	$G::init();
	foreach ( array( 'comment_form', 'pre_comment_on_post', 'pre_comment_approved', 'xmlrpc_methods', 'pings_open', 'wp_headers', 'pre_ping', 'rest_api_init', 'comment_form_default_fields' ) as $hook ) check( has_filter( $hook ), "Encendida de fábrica: falta el gancho $hook." );
	check( 99 === $GLOBALS['t']['hooks']['pre_comment_approved'][0][1], 'pre_comment_approved va al final (prioridad 99) para no subir lo que otro filtro bajó.' );

	/* 2. Ficha de tiempo. */
	$now = time();
	$tok = $G::token( 5, $now - 10 );
	check( 'ok' === $G::verify( $tok, 5, $now )['state'], 'Una ficha de hace 10 s es válida.' );
	check( 'fast' === $G::verify( $G::token( 5, $now - 1 ), 5, $now )['state'], 'Una ficha de hace 1 s es demasiado rápida (menos de 3 s).' );
	check( 'ok' === $G::verify( $G::token( 5, $now - 3 * DAY_IN_SECONDS ), 5, $now )['state'], 'Una ficha de hace 3 días sigue valiendo (páginas en caché hasta 7 días).' );
	check( 'stale' === $G::verify( $G::token( 5, $now - 8 * DAY_IN_SECONDS ), 5, $now )['state'], 'Una ficha de hace 8 días es vieja.' );
	check( 'invalid' === $G::verify( $G::token( 6, $now - 10 ), 5, $now )['state'], 'La ficha de otra entrada no vale.' );
	check( 'invalid' === $G::verify( substr( $tok, 0, -1 ) . ( 'a' === substr( $tok, -1 ) ? 'b' : 'a' ), 5, $now )['state'], 'Una firma alterada no vale.' );
	check( 'invalid' === $G::verify( $G::token( 5, $now + 600 ), 5, $now )['state'], 'Una ficha del futuro no vale.' );
	check( 'missing' === $G::verify( '', 5, $now )['state'] && 'invalid' === $G::verify( 'basura', 5, $now )['state'], 'Sin ficha: missing; con basura: invalid.' );
	ob_start(); $G::form_fields( 5 ); $html = ob_get_clean();
	check( false !== strpos( $html, 'name="digi_cmt_hp"' ) && false !== strpos( $html, 'name="digi_cmt_ficha"' ) && false !== strpos( $html, 'digitalisimo-security/v1/comment-token' ) && false !== strpos( $html, 'tabindex="-1"' ), 'El formulario lleva el campo trampa oculto, la ficha y la dirección para pedir una nueva.' );
	check( false !== strpos( $html, 'd.now-issued>3600' ) && false === strpos( $html, 'if(d&&d.token)t.value=d.token' ), 'Al tocar el formulario sólo se cambia la ficha del HTML si pasa de una hora (página en caché): el reloj no vuelve a cero.' );

	/* 3. Un comentario normal por el formulario pasa sin cambiar su estado. */
	after_grace();
	check( 1 === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ), 'digi_cmt_hp' => '' ) ), 'Un comentario normal, con ficha y sin trampa, pasa igual (aprobado si WordPress lo aprobó).' );
	check( 0 === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ), 0 ), 'Nunca sube el estado: lo que WordPress dejó en moderación sigue en moderación.' );

	/* 4. Campo trampa y demasiado rápido: a spam (o rechazo, según el ajuste). */
	check( 'spam' === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ), 'digi_cmt_hp' => 'http://bot.example' ) ), 'Campo trampa lleno: spam.' );
	check( 'spam' === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() ) ) ), 'Enviado en menos de 3 s: spam.' );

	$GLOBALS['t']['transients'] = array();
	/* 5. POST directo sin ficha: rechazado (403); durante la gracia, a moderación; ficha falsa: rechazada. */
	$r = submit( $clean, array() );
	check( is_wp_error( $r ) && 403 === $r->get_error_data(), 'POST directo sin ficha tras la gracia: rechazado con 403.' );
	$r = submit( $clean, array( 'digi_cmt_ficha' => '1700000000.' . str_repeat( 'a', 32 ) ) );
	check( is_wp_error( $r ) && 403 === $r->get_error_data(), 'Ficha falsa: rechazada.' );
	check( 1 === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 3 * DAY_IN_SECONDS ) ) ), 'Sin JavaScript (o con la API bloqueada a visitantes), una página en caché de 3 días comenta normal.' );
	check( 0 === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 9 * DAY_IN_SECONDS ) ) ), 'Ficha auténtica de más de 7 días: espera moderación (ni se rechaza ni se publica sola).' );
	check( 'spam' === submit( $spam_ru, array( 'digi_cmt_ficha' => $G::token( 5, time() - 9 * DAY_IN_SECONDS ) ) ), 'Ficha vieja con spam: a spam.' );
	$GLOBALS['t']['options']['digitalisimo_security_comments_since'] = time() - 3600;
	check( 0 === submit( $clean, array() ), 'Durante la gracia tras activar, sin ficha va a moderación (no se rechaza ni se publica).' );
	check( 'spam' === submit( $spam_ru, array() ), 'Durante la gracia, sin ficha y con spam: a spam, nunca a moderación ni publicado.' );
	after_grace();
	$GLOBALS['t']['ajax'] = true;
	check( 0 === submit( $clean, array() ), 'Un formulario por AJAX de otro plugin no trae la ficha: espera moderación, no se rechaza.' );
	$GLOBALS['t']['ajax'] = false;
	// Formularios hechos a mano: sólo cuando la página imprime un formulario hacia wp-comments-post.php sin la ficha.
	ob_start(); $G::form_fields( 5 ); $ours = ob_get_clean();
	$wp_form  = '<form action="https://sitio.test/wp-comments-post.php" method="post" id="commentform"><textarea name="comment"></textarea>' . $ours . '</form>';
	$hand     = '<form class="mi-form" method="post" action="/wp-comments-post.php"><input name="author"><textarea name="comment"></textarea></form>';
	check( ! $G::has_custom_form( $wp_form ) && $G::has_custom_form( $hand ) && $G::has_custom_form( $wp_form . $hand ), 'Detecta el formulario hecho a mano y no el de WordPress con la ficha.' );
	check( ! $G::has_custom_form( '<p>Sólo los compradores verificados pueden dejar una reseña.</p><form action="/?s=1"></form>' ), 'Sin formulario de comentarios (reseñas sólo de compradores, usuario sin permiso): no se marca.' );
	$G::scan_html( $wp_form );
	check( ! $G::custom_form(), 'Con el formulario de WordPress no se marca como hecho a mano.' );
	$G::scan_html( $hand );
	check( $G::custom_form() && 0 === submit( $clean, array() ), 'Formulario hecho a mano visto: lo que llega sin ficha espera moderación (no 403).' );
	unset( $GLOBALS['t']['options'][ $G::CUSTOM_FORM ] );
	$GLOBALS['t']['password'] = true;
	$level = ob_get_level();
	$G::watch_form();
	check( $level === ob_get_level() && ! isset( $GLOBALS['t']['options'][ $G::FORM_CHECK ] ), 'Una entrada con contraseña no se revisa (no imprime el formulario).' );
	$GLOBALS['t']['password'] = false;
	$G::watch_form();
	check( $level + 1 === ob_get_level(), 'Una entrada pública con comentarios abiertos se revisa (una vez por hora).' );
	ob_end_clean();
	$G::watch_form();
	check( $level === ob_get_level(), 'Dentro de la hora no se vuelve a revisar.' );
	$GLOBALS['t']['options']['digitalisimo_security_comments'] = array( 'values' => array( 'require_token' => 0 ), 'inherit' => array() );
	check( 0 === submit( $clean, array() ), 'Con «Rechazar lo que no sale del formulario» apagado, sin ficha espera moderación.' );
	unset( $GLOBALS['t']['options']['digitalisimo_security_comments'] );

	/* 6. Límite por conexión (10 por hora de fábrica) con la IP real. */
	$GLOBALS['t']['transients'] = array();
	$last = null;
	for ( $i = 1; $i <= 11; $i++ ) $last = submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) );
	check( is_wp_error( $last ) && 429 === $last->get_error_data(), 'El envío 11 de la misma conexión en una hora: 429.' );
	$_SERVER = array( 'REMOTE_ADDR' => '198.51.100.9' );
	check( 1 === submit( $clean, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Otra conexión sigue pudiendo comentar.' );
	$_SERVER = array( 'REMOTE_ADDR' => '198.51.100.9', 'HTTP_X_FORWARDED_FOR' => '192.0.2.44' );
	check( '198.51.100.9' === $G::client_ip(), 'X-Forwarded-For de una conexión cualquiera no se cree.' );
	$_SERVER = array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 192.0.2.44, 10.0.0.2' );
	check( '192.0.2.44' === $G::client_ip(), 'Detrás de un proxy local se usa la primera dirección no confiable desde la derecha (no la que el bot pone a la izquierda).' );
	$_SERVER = array( 'REMOTE_ADDR' => '104.16.1.1', 'HTTP_CF_CONNECTING_IP' => '192.0.2.55' );
	check( '192.0.2.55' === $G::client_ip(), 'Desde el rango de la CDN conocida se usa su cabecera de IP del visitante.' );
	$_SERVER = array( 'REMOTE_ADDR' => '198.51.100.9', 'HTTP_CF_CONNECTING_IP' => '192.0.2.55' );
	check( '198.51.100.9' === $G::client_ip(), 'Esa cabecera desde fuera de la CDN no se cree.' );
	$_SERVER = array( 'REMOTE_ADDR' => '::1', 'HTTP_X_REAL_IP' => '2001:db8::5' );
	check( '2001:db8::5' === $G::client_ip(), 'IPv6 local con X-Real-IP.' );
	check( $G::in_range( '2606:4700::1', '2606:4700::/32' ) && ! $G::in_range( '2606:4701::1', '2606:4700::/32' ) && $G::in_range( '172.70.1.1', '172.64.0.0/13' ) && ! $G::in_range( '172.72.0.1', '172.64.0.0/13' ), 'Rangos CIDR de IPv4 e IPv6.' );
	$_SERVER = array( 'REMOTE_ADDR' => '203.0.113.99' );

	/* 7. Reglas de contenido. */
	$GLOBALS['t']['transients'] = array();
	check( 'spam' === submit( $links2, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Dos enlaces (máximo 1 de fábrica): spam.' );
	check( 1 === submit( array_merge( $clean, array( 'comment_content' => 'Mi tienda https://mitienda.example es parecida.' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Un enlace: pasa.' );
	check( 'spam' === submit( $spam_ru, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Cirílico en un sitio en español: spam.' );
	check( 1 === submit( array_merge( $clean, array( 'comment_author' => 'Иван', 'comment_content' => 'Excelente servicio, los recomiendo mucho a todos mis amigos de la ciudad.' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Un nombre en cirílico dentro de un comentario en español sí pasa.' );
	check( array( 'script:han' ) === $R::evaluate( array( 'comment_content' => '这是一个很好的网站，我们提供最好的服务' ), array( 'scripts' => array( 'han', 'arabic' ), 'max_links' => 1 ) ), 'Chino bloqueado.' );
	check( array( 'script:arabic' ) === $R::evaluate( array( 'comment_content' => 'أفضل كازينو على الإنترنت مع مكافآت' ), array( 'scripts' => array( 'han', 'arabic' ), 'max_links' => 1 ) ), 'Árabe bloqueado.' );
	$GLOBALS['t']['locale'] = 'ru_RU';
	check( 1 === submit( array_merge( $spam_ru, array( 'comment_content' => 'Спасибо за статью, очень полезно и понятно.' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'En un sitio en ruso el cirílico no se bloquea.' );
	check( ! in_array( 'cyrillic', $S::rules_config()['scripts'], true ) && in_array( 'han', $S::rules_config()['scripts'], true ), 'Alfabetos automáticos según el idioma del sitio.' );
	$GLOBALS['t']['locale'] = 'es_MX';
	$GLOBALS['t']['options']['digitalisimo_security_comments'] = array( 'values' => array( 'words' => "préstamos" ), 'inherit' => array() );
	check( 'spam' === submit( array_merge( $clean, array( 'comment_content' => 'Los mejores PRÉSTAMOS rápidos sin buró' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Palabra agregada a la lista (con mayúsculas y acento): spam.' );
	unset( $GLOBALS['t']['options']['digitalisimo_security_comments'] );
	$GLOBALS['t']['transients'] = array();
	check( 'spam' === submit( array_merge( $clean, array( 'comment_content' => 'El mejor casino en línea' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'casino: spam.' );
	check( 1 === submit( array_merge( $clean, array( 'comment_content' => 'Ocasionalmente compro aquí' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Una palabra de la lista dentro de otra (Ocasionalmente) no cuenta.' );
	check( ! in_array( 'apuestas', $S::words(), true ) && ! in_array( 'préstamos', $S::words(), true ) && ! in_array( 'slots', $S::words(), true ), 'Sin «apuestas», «préstamos» ni «slots» en la lista de fábrica.' );
	foreach ( array( 'Si prestamos atención se entiende mejor.', 'Terminé el diplomado y la diplomacia del curso me encantó.', 'Mi tarjeta madre tiene 4 slots de RAM.', 'La pornografía infantil debe denunciarse siempre.', 'Ofrecen préstamos para pymes?', '¿Por qué apuestas por React en vez de Vue?' ) as $legit ) {
		$GLOBALS['t']['transients'] = array();
		check( 1 === submit( array_merge( $clean, array( 'comment_content' => $legit ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), "Texto legítimo no es spam: «{$legit}»" );
	}
	$GLOBALS['t']['transients'] = array();
	check( 'spam' === submit( array_merge( $clean, array( 'comment_content' => 'Viagra barata sin receta' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'viagra sigue siendo spam.' );
	check( 'spam' === submit( array_merge( $clean, array( 'comment_author_url' => 'https://mi-casino.example' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Web del autor con enlace: spam.' );
	check( ! isset( $G::drop_url_field( array( 'author' => 1, 'email' => 1, 'url' => 1 ) )['url'] ), 'El formulario ya no muestra el campo «Web».' );
	check( 3 === $R::count_links( 'a https://x.example b www.y.example c <a href="/z">z</a>' ) && 2 === $R::count_links( '<a href="https://x.example">https://x.example</a>' ) && 0 === $R::count_links( 'sin enlaces, correo a@b.com' ), 'Cuenta enlaces http, www y <a>.' );
	$GLOBALS['t']['options']['digitalisimo_security_comments'] = array( 'values' => array( 'action' => 'reject' ), 'inherit' => array() );
	$r = submit( $links2, array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) );
	check( is_wp_error( $r ) && 403 === $r->get_error_data(), 'Con «Rechazarlo», lo que no pasa se rechaza (403), no se guarda.' );
	unset( $GLOBALS['t']['options']['digitalisimo_security_comments'] );

	/* 8. Tipos internos: nunca. */
	foreach ( array( 'order_note', 'action_log', 'webhook_delivery', 'note', 'wc_admin_note' ) as $type ) {
		$_POST = array();
		$G::on_submission( 5 );
		check( 1 === $G::approve( 1, array_merge( $spam_ru, array( 'comment_type' => $type ) ) ), "El tipo $type nunca se juzga ni se cambia (aunque traiga spam y no traiga ficha)." );
	}
	check( $R::normal_type( '' ) && $R::normal_type( 'review' ) && ! $R::normal_type( 'order_note' ), 'Lista blanca de tipos.' );

	/* 9. Sin sesión, moderadores y usuarios con sesión. */
	$GLOBALS['t']['transients'] = array();
	$GLOBALS['t']['caps'] = array( 'moderate_comments' );
	$GLOBALS['t']['logged'] = true;
	check( 1 === submit( $links2, array() ), 'Un administrador o editor no pasa por filtros (sin ficha, con enlaces).' );
	$GLOBALS['t']['caps'] = array();
	$r = submit( array_merge( $spam_ru, array( 'user_id' => 7 ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() ) ) );
	check( 0 === $r, 'Un usuario con sesión nunca se rechaza: si su texto no pasa, espera moderación.' );
	check( 1 === submit( array_merge( $clean, array( 'user_id' => 7 ) ), array() ), 'Un usuario con sesión no necesita ficha.' );
	$GLOBALS['t']['logged'] = false;

	/* 10. Reseñas de WooCommerce. */
	$GLOBALS['t']['transients'] = array();
	check( 'spam' === submit( array_merge( $spam_ru, array( 'comment_type' => 'review' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Una reseña con spam: spam.' );
	check( 1 === submit( array_merge( $clean, array( 'comment_type' => 'review', 'comment_content' => 'Llegó rápido y bien empacado. Cinco estrellas.' ) ), array( 'digi_cmt_ficha' => $G::token( 5, time() - 20 ) ) ), 'Una reseña legítima pasa.' );

	/* 11. Pingbacks y trackbacks. */
	$r = $G::approve( 1, array_merge( $clean, array( 'comment_type' => 'pingback' ) ) );
	check( is_wp_error( $r ), 'Pingback rechazado.' );
	$r = $G::approve( 1, array_merge( $clean, array( 'comment_type' => 'trackback' ) ) );
	check( is_wp_error( $r ), 'Trackback rechazado.' );
	$methods = $G::xmlrpc_methods( array( 'pingback.ping' => 'x', 'pingback.extensions.getPingbacks' => 'y', 'wp.getPosts' => 'z' ) );
	check( array( 'wp.getPosts' => 'z' ) === $methods, 'XML-RPC sin pingback.ping.' );
	check( array( 'Content-Type' => 'x' ) === $G::headers( array( 'X-Pingback' => 'u', 'Content-Type' => 'x' ) ), 'Sin la cabecera X-Pingback.' );
	$links = array( 'https://otro.example' ); $G::no_outgoing_pings( $links );
	check( array() === $links, 'Tampoco se mandan pingbacks a otros sitios.' );
	$GLOBALS['t']['options']['digitalisimo_security_comments'] = array( 'values' => array( 'no_pings' => 0 ), 'inherit' => array() );
	check( 1 === $G::approve( 1, array_merge( $clean, array( 'comment_type' => 'pingback', 'comment_content' => 'Enlace desde https://x.example' ) ) ), 'Con los pingbacks permitidos, uno limpio pasa (su enlace no cuenta).' );
	unset( $GLOBALS['t']['options']['digitalisimo_security_comments'] );

	/* 12. Lo bloqueado se cuenta por motivo. */
	$blocked = $G::blocked( 24 );
	check( ( $blocked['honeypot'] ?? 0 ) >= 1 && ( $blocked['missing'] ?? 0 ) >= 1 && ( $blocked['rate'] ?? 0 ) >= 1 && ( $blocked['script'] ?? 0 ) >= 1, 'Lo bloqueado queda contado por motivo: ' . json_encode( $blocked ) );

	/* 13. Protección apagada: ningún gancho. */
	$GLOBALS['t']['hooks'] = array();
	$GLOBALS['t']['options']['digitalisimo_security_comments'] = array( 'values' => array( 'protect' => 0 ), 'inherit' => array() );
	$G::init();
	check( ! has_filter( 'pre_comment_approved' ) && ! has_filter( 'xmlrpc_methods' ), 'Con la protección apagada no se engancha nada.' );
	unset( $GLOBALS['t']['options']['digitalisimo_security_comments'] );

	/* 14. Ajustes recomendados y vuelta atrás. */
	$GLOBALS['t']['options'] += array( 'comment_moderation' => '0', 'default_comment_status' => 'open', 'default_ping_status' => 'open', 'close_comments_for_old_posts' => '0', 'close_comments_days_old' => '14', 'page_comments' => '0', 'comments_per_page' => '50' );
	$changed = $S::apply_recommended();
	check( '1' === get_option( 'comment_moderation' ) && 'closed' === get_option( 'default_comment_status' ) && '1' === get_option( 'close_comments_for_old_posts' ) && '30' === get_option( 'close_comments_days_old' ) && 'closed' === get_option( 'default_ping_status' ), 'Aplicar recomendado.' );
	check( '0' === get_option( 'page_comments' ) && ! in_array( 'page_comments', $changed, true ) && ! in_array( 'comments_per_page', $changed, true ) && $S::recommended_applied(), 'No pagina los comentarios (hasta que SEO trate /comment-page-N/) y sólo cambia lo que no estaba igual.' );
	check( 'open' === $S::product_reviews_default( 'closed', 'product', 'comment' ) && 'closed' === $S::product_reviews_default( 'closed', 'post', 'comment' ), 'Los productos nuevos conservan las reseñas abiertas; las entradas nuevas nacen cerradas.' );
	$S::revert_recommended();
	check( '0' === get_option( 'comment_moderation' ) && 'open' === get_option( 'default_comment_status' ) && '14' === get_option( 'close_comments_days_old' ) && '0' === get_option( 'page_comments' ) && false === get_option( 'digitalisimo_security_comments_recommended_prev' ), 'Volver a como estaba.' );

	/* 15. Red y sitio. */
	$GLOBALS['t']['multisite'] = true;
	$GLOBALS['t']['network']['digitalisimo_security_comments_network'] = array( 'action' => 'reject', 'per_ip_hour' => 5 );
	check( 'reject' === $S::get( 'action' ) && 5 === $S::get( 'per_ip_hour' ), 'El sitio hereda la red.' );
	$S::save_input( false, array( 'action' => 'spam', 'per_ip_hour' => '999', 'min_seconds' => '5', 'words' => "Casino\n\nCASINO\nbono" ), array( 'action' => 0, 'per_ip_hour' => 0, 'min_seconds' => 0, 'words' => 0 ) );
	check( 'spam' === $S::get( 'action' ) && 10 === $S::get( 'per_ip_hour' ) && 5 === $S::get( 'min_seconds' ) && array( 'casino', 'bono' ) === $S::words(), 'El sitio personaliza; un valor fuera de la lista se descarta; palabras limpias.' );
	check( 'reject' === $S::network_values()['action'], 'La red no cambia al personalizar el sitio.' );
	$GLOBALS['t']['multisite'] = false;

	/* 16. MCP: lectura y escritura con sus capacidades. */
	$A::register();
	$report = $GLOBALS['t']['abilities'][ $A::REPORT ] ?? array();
	$manage = $GLOBALS['t']['abilities'][ $A::MANAGE ] ?? array();
	check( true === ( $report['meta']['annotations']['readonly'] ?? null ) && false === ( $manage['meta']['annotations']['readonly'] ?? null ) && true === ( $manage['meta']['digitalisimo']['dry_run'] ?? null ), 'Lectura anotada readonly; escritura sin readonly (la bitácora la anota) y con simulación declarada.' );
	check( in_array( 'status', $manage['input_schema']['properties']['action']['enum'], true ) && in_array( 'clean', $manage['input_schema']['properties']['action']['enum'], true ), 'Acciones de escritura con status (lectura) en su enum.' );
	$GLOBALS['t']['logged'] = true; $GLOBALS['t']['caps'] = array( 'moderate_comments' );
	check( $A::can_read() && ! $A::can_manage(), 'Un editor (moderate_comments) lee pero no limpia.' );
	$GLOBALS['t']['caps'] = array( 'moderate_comments', 'manage_options' );
	check( $A::can_manage(), 'Un administrador limpia.' );
	check( array( 'x', $A::REPORT, $A::MANAGE ) === $A::server_tools( array( 'x' ) ), 'En el servidor MCP del sitio.' );

	foreach ( $problems as $p ) fwrite( STDERR, "FALLO: $p\n" );
	if ( $problems ) exit( 1 );
	echo "Seguridad · Comentarios (protección): OK\n";
}
