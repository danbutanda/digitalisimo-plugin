<?php
/**
 * Respaldo antes de actualizar, apagado por omisión (pedido del dueño del 2026-12-03), con el motor real.
 *
 * - Sin ajuste guardado, los tres tipos están en `off` y no hay ningún costo: las automáticas no se retienen ni encolan
 *   un respaldo, `upgrader_pre_download` y WP-CLI no esperan, no se carga el script de las pantallas de actualización y
 *   no sale aviso fijo, franja ni prueba de «Salud del sitio». La tarjeta lo dice en llano y cómo prenderlo.
 * - Con `all` guardado sigue funcionando como antes (retiene la automática y rechaza la manual sin respaldo).
 * - Puesta al día de una sola vez (upgrade()): un ajuste de antes (sin la marca), aunque dijera `all` o `auto`, queda en
 *   `off` con su antigüedad máxima; lo retenido o pospuesto se libera (vuelve a lanzar `wp_maybe_auto_update`) y su aviso
 *   desaparece; un respaldo previo en curso no se cancela, termina sin retener nada. Si después se vuelve a prender, no
 *   se toca otra vez. En una red, sobre el ajuste y el estado de la red (sitemeta).
 * - Apagar los tres tipos desde Ajustes también suelta lo retenido.
 */
$root = sys_get_temp_dir() . '/digitalisimo-preupd-off-' . bin2hex( random_bytes( 4 ) );
mkdir( $root . '/public', 0700, true );
$root = realpath( $root );
define( 'ABSPATH', $root . '/public/' );
define( 'WP_CONTENT_DIR', $root . '/public/wp-content' );
define( 'WP_PLUGIN_DIR', $root . '/public/wp-content/plugins' );
define( 'DIGITALISIMO_BACKUPS_STORAGE_DIR', $root . '/private' );
require __DIR__ . '/backups-coverage/cli.php';
require __DIR__ . '/backups-coverage/env.php';
digi_make_wordpress( $root . '/public' );

// Lo que este caso necesita y el entorno de cobertura no trae.
// El entorno de cobertura trae add_filter() desde la 1.0.66 (en $GLOBALS['digi']['filters']); si no, como add_action().
if ( ! function_exists( 'add_filter' ) ) { function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { return add_action( $hook, $callback, $priority, $args ); } }
/** Lo enganchado a una acción o un filtro. */
function digi_hooked( $hook ) { return array_merge( $GLOBALS['digi']['actions'][ $hook ] ?? array(), $GLOBALS['digi']['filters'][ $hook ] ?? array() ); }
$GLOBALS['doing'] = array();
function doing_action( $hook ) { return in_array( $hook, $GLOBALS['doing'], true ); }
$GLOBALS['single'] = array();
$GLOBALS['spawned'] = 0;
function wp_schedule_single_event( $timestamp, $hook, $args = array() ) { $GLOBALS['single'][] = $hook; return true; }
function spawn_cron() { $GLOBALS['spawned']++; return true; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $value ) { return (string) $value; }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $action ) . '">'; }
function is_email( $email ) { return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false; }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function plugins_url( $path, $file ) { return 'https://example.test/wp-content/plugins/digitalisimo-backups/includes/' . $path; }
$GLOBALS['scripts'] = array();
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) { $GLOBALS['scripts'][ $handle ] = array( 'src' => $src, 'deps' => $deps, 'footer' => $footer, 'inline' => '' ); }
function wp_add_inline_script( $handle, $data, $position = 'after' ) { $GLOBALS['scripts'][ $handle ]['inline'] .= $data; return true; }
$GLOBALS['mails'] = array();
function wp_mail( $to, $subject, $body ) { $GLOBALS['mails'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body ); return true; }
class Digi_Json extends Exception { public $ok; public $data; public $status; public function __construct( $ok, $data, $status ) { parent::__construct( 'json' ); $this->ok = $ok; $this->data = $data; $this->status = $status; } }
function wp_send_json_success( $data = null, $status = 200 ) { throw new Digi_Json( true, $data, $status ); }
function wp_send_json_error( $data = null, $status = 400 ) { throw new Digi_Json( false, $data, $status ); }
function check_ajax_referer( $action, $arg ) { if ( ( $_REQUEST[ $arg ] ?? '' ) !== 'nonce-' . $action ) throw new Digi_Die( 'Nonce AJAX inválido para ' . $action ); return 1; }
// Las clases de los actualizadores de WordPress (sólo importa de cuál es cada uno).
class WP_Upgrader {}
class Core_Upgrader extends WP_Upgrader {}
class Plugin_Upgrader extends WP_Upgrader {}
class Theme_Upgrader extends WP_Upgrader {}
class Language_Pack_Upgrader extends WP_Upgrader {}

$P = 'Digitalisimo_Backups_Pre_Update';
$B = 'Digitalisimo_Backups';
$J = 'Digitalisimo_Backups_Jobs';
update_option( 'admin_email', 'admin@example.test' );
// La rotación ordena por fecha de modificación y estos respaldos nacen en el mismo segundo: sin rotar.
update_option( $B::OPTION, array( 'retention' => '100' ) );
Digitalisimo_Backups_Cli::$sleep = function() {};

/** Una pasada de las actualizaciones automáticas de WordPress (dentro de `wp_maybe_auto_update`). */
$auto = function( $type, $item, $update = true ) use ( $P ) {
	$GLOBALS['doing'][] = 'wp_maybe_auto_update';
	try {
		return call_user_func( array( $P, 'auto_' . $type ), $update, (object) $item );
	} finally {
		array_pop( $GLOBALS['doing'] );
	}
};
/** Trabajos de respaldo sin terminar. */
$active = function() use ( $J ) { return $J::active(); };
/** Envejece todas las filas del historial (un respaldo «de hace» $seconds). */
$age = function( $seconds ) use ( $B ) {
	$history = (array) get_option( $B::HISTORY, array() );
	foreach ( $history as &$row ) $row['date'] = gmdate( 'Y-m-d H:i:s', time() - $seconds );
	unset( $row );
	update_option( $B::HISTORY, $history );
	// El último respaldo previo bueno envejece igual (la ventana del respaldo reciente).
	$state = Digitalisimo_Backups_Keys::get( Digitalisimo_Backups_Pre_Update::STATE, array() );
	if ( is_array( $state ) && ! empty( $state['last_ok'] ) ) { $state['last_ok'] = time() - $seconds; Digitalisimo_Backups_Keys::put( Digitalisimo_Backups_Pre_Update::STATE, $state ); }
};
$fail_database = function( $phase, $job ) {
	if ( 'database' === $phase ) throw new Digitalisimo_Backups_Permanent_Error( 'Sin espacio en /home/usuario/privado/almacen para el respaldo de prueba.' );
	return Digitalisimo_Backups_Backup_Job::run_phase( $phase, $job );
};
$state = function() use ( $P ) { return get_option( $P::STATE, array() ); };
$auto_runs = function() { return count( array_filter( $GLOBALS['single'], function( $hook ) { return 'wp_maybe_auto_update' === $hook; } ) ); };
$ajax = function( $handler, array $post ) use ( $P ) {
	$_POST = $post;
	$_REQUEST = $post;
	try {
		call_user_func( array( $P, $handler ) );
	} catch ( Digi_Json $reply ) {
		return array( $reply->ok, $reply->data, $reply->status );
	}
	throw new RuntimeException( 'FALLA: ' . $handler . ' terminó sin responder JSON.' );
};
$admin_post = function( $handler, $action, array $post ) use ( $P ) {
	$_POST = $post;
	$_REQUEST = array_merge( $post, array( '_wpnonce' => 'nonce-' . $action ) );
	try {
		call_user_func( array( $P, $handler ) );
	} catch ( Digi_Redirect $redirect ) {
		return $redirect->query;
	}
	throw new RuntimeException( 'FALLA: ' . $handler . ' terminó sin redirigir.' );
};
/** Lo que vería quien administra: aviso fijo del escritorio, franja de la pantalla de Backups y Salud del sitio. */
$visible = function() use ( $P ) {
	ob_start();
	$P::notice();
	$notice = trim( (string) ob_get_clean() );
	$health = $P::health_tests( array( 'direct' => array() ) );
	return array( 'notice' => $notice, 'strip' => $P::strip_item(), 'health' => isset( $health['direct']['digitalisimo_backups_pre_update'] ) );
};
$panel = function() use ( $P ) { ob_start(); $P::panel( false ); return (string) ob_get_clean(); };
$all = array( 'core' => 'all', 'plugin' => 'all', 'theme' => 'all' );
$off = array( 'core' => 'off', 'plugin' => 'off', 'theme' => 'off' );
/** Retiene las tres automáticas con `all` (deja un respaldo previo encolado y el estado con lo retenido). */
$hold_three = function() use ( $auto ) {
	return array( $auto( 'core', array( 'current' => '6.9.1' ) ), $auto( 'plugin', array( 'plugin' => 'hello/hello.php', 'new_version' => '2.0' ) ), $auto( 'theme', array( 'theme' => 'twentytwentysix', 'new_version' => '1.2' ) ) );
};
/** El ajuste o el estado tal como lo dejaba la versión anterior: sin la marca `format` y sin la puesta al día hecha. */
$as_before = function( $name ) {
	$value = Digitalisimo_Backups_Keys::get( $name, array() );
	unset( $value['format'] );
	Digitalisimo_Backups_Keys::put( $name, $value );
	delete_option( 'digitalisimo_backups_pre_update_off_done' );
	unset( $GLOBALS['digi']['site_options']['digitalisimo_backups_pre_update_off_done'] );
};
$clean = function() use ( $P, $J ) {
	foreach ( $J::active() as $job ) $J::cancel( $job['id'] );
	$J::tick();
	// Sin la marca de la puesta al día: como un sitio que viene de la versión anterior.
	foreach ( array( $P::OPTION, $P::STATE, 'digitalisimo_backups_pre_update_off_done' ) as $name ) { delete_option( $name ); unset( $GLOBALS['digi']['site_options'][ $name ] ); }
	$GLOBALS['single'] = array();
	$GLOBALS['scripts'] = array();
	$GLOBALS['digi']['multisite'] = false;
	$GLOBALS['digi']['main'] = true;
	$GLOBALS['digi']['caps'] = array( 'manage_options' => true );
};

try {
	$P::$cli = false;
	$P::init();

	// 1. Sin ajuste guardado: apagado en los tres tipos y ningún costo. Una instalación nueva hace la puesta al día al
	// cargar por primera vez el escritorio: sólo anota que ya corrió, sin guardar un ajuste.
	$P::upgrade();
	digi_assert( false === Digitalisimo_Backups_Keys::get( $P::OPTION, false ), 'La prueba no empezó sin ajuste guardado (o la puesta al día guardó uno).' );
	digi_assert( $off + array( 'max_age' => 24 ) === $P::settings() && ! $P::enabled(), 'Sin ajuste guardado, el respaldo previo no está apagado: ' . json_encode( $P::settings() ) );
	$start = microtime( true );
	foreach ( $hold_three() as $decision ) digi_assert( true === $decision, 'Apagado, una actualización automática se retuvo.' );
	digi_assert( ! $active() && ! get_option( $B::HISTORY ) && 0 === $auto_runs(), 'Apagado, una actualización automática encoló o hizo un respaldo.' );
	digi_assert( ! digi_hooked( 'send_core_update_notification_email' ), 'Apagado, se calló el correo del núcleo.' );
	foreach ( array( array( new Core_Upgrader(), array() ), array( new Plugin_Upgrader(), array( 'plugin' => 'hello/hello.php', 'type' => 'plugin', 'action' => 'update' ) ), array( new Theme_Upgrader(), array( 'theme' => 'twentytwentysix', 'type' => 'theme', 'action' => 'update' ) ) ) as $manual ) {
		digi_assert( false === $P::gate_download( false, '', $manual[0], $manual[1] ), 'Apagado, una actualización manual (' . get_class( $manual[0] ) . ') esperó un respaldo.' );
	}
	$P::$cli = true;
	$P::$cli_args = array( array(), array() );
	digi_assert( false === $P::gate_download( false, '', new Plugin_Upgrader(), array( 'plugin' => 'hello/hello.php' ) ), 'Apagado, WP-CLI esperó un respaldo.' );
	foreach ( array( 'core', 'plugin', 'theme' ) as $type ) $P::cli_before( $type );
	$P::$cli = false;
	$P::$cli_args = null;
	digi_assert( null === $P::$cli_failure && ! $active() && ! get_option( $B::HISTORY ), 'Apagado, WP-CLI hizo o encoló un respaldo antes de actualizar.' );
	digi_assert( microtime( true ) - $start < 3, 'Apagado, decidir las actualizaciones tardó: no debe esperar nada.' );
	digi_assert( array() === $P::script_config(), 'Apagado, las pantallas de actualización cargan el script del respaldo previo.' );
	$P::enqueue( 'plugins.php' );
	digi_assert( ! isset( $GLOBALS['scripts']['digitalisimo-backups-pre-update'] ), 'Apagado, se encoló el script del respaldo previo.' );
	$seen = $visible();
	digi_assert( '' === $seen['notice'] && null === $seen['strip'] && ! $seen['health'], 'Apagado, hay aviso fijo, franja o prueba de Salud del sitio: ' . json_encode( $seen ) );
	$html = $panel();
	digi_assert( false !== strpos( $html, 'Apagado: no se hace un respaldo antes de actualizar. Para prenderlo, abre «Cambiar» y elige cuándo.' ), 'La tarjeta no dice en llano que está apagado y cómo prenderlo: ' . strip_tags( $html ) );
	digi_assert( false === Digitalisimo_Backups_Keys::get( $P::OPTION, false ), 'Mirar la tarjeta guardó el ajuste.' );

	// 2. Con `all` guardado explícitamente, como antes: retiene la automática y rechaza la manual sin respaldo.
	digi_assert( ! is_wp_error( $P::store( $all ) ) && $all + array( 'max_age' => 24 ) === $P::settings() && $P::enabled(), 'No se guardó `all`.' );
	digi_assert( array( false, false, false ) === $hold_three() && 1 === count( $active() ), 'Con `all` guardado, las automáticas no se retuvieron con un respaldo previo.' );
	$blocked = $P::gate_download( false, '', new Plugin_Upgrader(), array( 'plugin' => 'hello/hello.php', 'type' => 'plugin', 'action' => 'update' ) );
	digi_assert( is_wp_error( $blocked ) && 'digitalisimo_backups_pre_update' === $blocked->get_error_code(), 'Con `all` guardado, la manual no esperó el respaldo.' );
	digi_assert( array( 'core' => true, 'plugin' => true, 'theme' => true ) === ( $P::script_config()['types'] ?? null ), 'Con `all` guardado, no hay script para las manuales.' );
	$seen = $visible();
	digi_assert( '' !== $seen['notice'] && null !== $seen['strip'] && $seen['health'], 'Con `all` guardado y automáticas retenidas, no se ve el aviso: ' . json_encode( $seen ) );
	digi_assert( false !== strpos( $panel(), 'Activo para WordPress, plugins y temas (manuales y automáticas)' ), 'La tarjeta no dice lo activo con `all`.' );
	$P::upgrade();
	digi_assert( $all + array( 'max_age' => 24 ) === $P::settings() && 3 === count( $P::service_status()['retained'] ), 'La puesta al día tocó un ajuste guardado con la versión nueva.' );

	// 3. Apagar los tres tipos en Ajustes suelta lo retenido; el respaldo en curso no se cancela.
	$running = $active()[0];
	$GLOBALS['single'] = array();
	$query = $admin_post( 'save', $P::ACTION_SAVE, array( 'digitalisimo_backups_pre_update' => $off ) );
	digi_assert( 'ok' === ( $query['backup'] ?? '' ) && ! $P::enabled(), 'La pantalla no apagó el respaldo previo.' );
	$status = $P::service_status();
	digi_assert( ! $status['retained'] && 1 === $auto_runs(), 'Al apagarlo, las automáticas retenidas no se liberaron: ' . json_encode( $status ) );
	digi_assert( 1 === count( $active() ) && $running['id'] === $active()[0]['id'] && empty( $active()[0]['cancel_requested_at'] ), 'Al apagarlo, se canceló el respaldo previo en curso.' );
	$seen = $visible();
	digi_assert( '' === $seen['notice'] && null === $seen['strip'] && ! $seen['health'], 'Al apagarlo, sigue el aviso: ' . json_encode( $seen ) );
	$clean();

	digi_assert( (bool) preg_grep( '/upgrade_on_load/', array_map( 'json_encode', digi_hooked( 'init' ) ) ), 'La puesta al día no se engancha a init.' );
	// 4. Puesta al día de un sitio con `all` guardado por la versión anterior, automáticas retenidas y el respaldo en marcha.
	$P::store( $all + array( 'max_age' => 12 ) );
	$hold_three();
	$running = $active()[0];
	$as_before( $P::OPTION );
	$as_before( $P::STATE );
	$raw = Digitalisimo_Backups_Keys::get( $P::OPTION, array() );
	digi_assert( 'all' === $raw['core'] && ! isset( $raw['format'] ), 'La prueba no dejó el ajuste como lo guardaba la versión anterior.' );
	// Antes de la puesta al día ya no cuenta (p. ej. una petición REST): nada se retiene ni espera.
	digi_assert( $off + array( 'max_age' => 12 ) === $P::settings() && true === $auto( 'plugin', array( 'plugin' => 'akismet/akismet.php' ) ), 'Un ajuste de la versión anterior siguió prendido antes de la puesta al día.' );
	$GLOBALS['single'] = array();
	$P::upgrade();
	$raw = Digitalisimo_Backups_Keys::get( $P::OPTION, array() );
	digi_assert( 'off' === $raw['core'] && 'off' === $raw['plugin'] && 'off' === $raw['theme'] && 12 === (int) $raw['max_age'] && $P::FORMAT === (int) $raw['format'], 'La puesta al día no dejó `off` con su antigüedad: ' . json_encode( $raw ) );
	$status = $P::service_status();
	digi_assert( ! $status['retained'] && ! $status['postponed'] && 1 === $auto_runs(), 'La puesta al día no liberó las automáticas retenidas: ' . json_encode( $status ) );
	digi_assert( 1 === count( $active() ) && $running['id'] === $active()[0]['id'] && empty( $active()[0]['cancel_requested_at'] ) && $running['id'] === $status['job']['id'], 'La puesta al día canceló o dejó de mirar el respaldo previo en curso.' );
	$seen = $visible();
	digi_assert( '' === $seen['notice'] && null === $seen['strip'] && ! $seen['health'], 'Tras la puesta al día sigue el aviso fijo: ' . json_encode( $seen ) );
	// El respaldo en curso termina bien, sin volver a lanzar ni retener nada.
	$done = digi_drive( $running['id'] );
	$P::after_tick();
	digi_assert( 'success' === $done['status'] && 1 === $auto_runs() && ! $P::service_status()['retained'], 'El respaldo en curso no terminó limpio tras la puesta al día: ' . json_encode( $done['status'] ) );
	// Una sola vez: si se vuelve a prender, no se apaga otra vez ni se sueltan sus retenidas.
	$P::store( $all );
	$age( 30 * 3600 ); // El respaldo recién hecho ya no evita otro.
	$hold_three();
	$retained = $P::service_status()['retained'];
	$GLOBALS['single'] = array();
	$P::upgrade();
	$P::upgrade();
	digi_assert( $all + array( 'max_age' => 12 ) === $P::settings() && $retained && $retained === $P::service_status()['retained'] && 0 === $auto_runs(), 'La puesta al día volvió a tocar un sitio que lo prendió después: ' . json_encode( $P::settings() ) );
	$clean();

	// 5. `auto` guardado por la versión anterior y la ventana sin respaldo del tope: también quedan en `off` y sin aviso.
	Digitalisimo_Backups_Keys::put( $P::OPTION, array( 'core' => 'auto', 'plugin' => 'auto', 'theme' => 'all', 'max_age' => 6 ) );
	Digitalisimo_Backups_Keys::put( $P::STATE, array( 'auto' => false, 'bypass_until' => time() + 3600, 'bypass_reason' => '2 respaldos previos fallidos seguidos', 'bypass_items' => array( 'Plugin hello/hello.php 2.0' ), 'failure' => 'Sin espacio.', 'failed_at' => time(), 'fails' => 2 ) );
	$P::upgrade();
	$status = $P::service_status();
	digi_assert( $off + array( 'max_age' => 6 ) === $P::settings() && '' === $status['bypass_until'] && '' === $status['failure'] && 0 === $auto_runs(), 'La puesta al día no apagó `auto` ni quitó la ventana sin respaldo: ' . json_encode( $status ) );
	$clean();

	// 6. Un sitio que nunca guardó el ajuste pero tenía automáticas retenidas (el `all` de antes por omisión).
	Digitalisimo_Backups_Keys::put( $P::STATE, array( 'auto' => true, 'items' => array( 'Plugin hello/hello.php 2.0' ), 'since' => time() - 3600, 'failure' => 'Sin espacio.', 'failed_at' => time() - 60, 'fails' => 1 ) );
	$P::upgrade();
	digi_assert( false === Digitalisimo_Backups_Keys::get( $P::OPTION, false ), 'La puesta al día guardó un ajuste donde no había (un sitio sin configuración propia la perdería al restaurar).' );
	digi_assert( ! $P::service_status()['retained'] && 1 === $auto_runs() && $P::FORMAT === (int) get_option( $P::DONE ), 'Las pospuestas de un sitio sin ajuste guardado no se liberaron.' );
	$clean();

	// 7. Red: la puesta al día es de la red (sitemeta), aunque corra desde un subsitio.
	$GLOBALS['digi']['multisite'] = true;
	$GLOBALS['digi']['caps'] = array( 'manage_network_options' => true );
	digi_assert( $off + array( 'max_age' => 24 ) === $P::settings() && true === $auto( 'plugin', array( 'plugin' => 'hello/hello.php' ) ) && ! $active(), 'En una red sin ajuste guardado, el respaldo previo no está apagado.' );
	update_site_option( $P::OPTION, $all + array( 'max_age' => 48 ) );
	update_site_option( $P::STATE, array( 'auto' => true, 'items' => array( 'Plugin hello/hello.php 2.0' ), 'since' => time() - 600 ) );
	$GLOBALS['digi']['main'] = false;
	$P::upgrade();
	$GLOBALS['digi']['main'] = true;
	$raw = $GLOBALS['digi']['site_options'][ $P::OPTION ];
	digi_assert( 'off' === $raw['core'] && 'off' === $raw['plugin'] && 'off' === $raw['theme'] && 48 === (int) $raw['max_age'] && $P::FORMAT === (int) $raw['format'], 'En una red la puesta al día no apagó el ajuste de la red: ' . json_encode( $raw ) );
	digi_assert( empty( $GLOBALS['digi']['site_options'][ $P::STATE ]['auto'] ) && 1 === $auto_runs(), 'En una red no se liberaron las retenidas.' );
	$P::store( $all );
	$P::upgrade();
	digi_assert( $all + array( 'max_age' => 48 ) === $P::settings(), 'En una red la puesta al día apagó otra vez lo que se prendió después.' );
	$clean();

	// 8. Revisión de cdea7e67: una escritura del estado antes de la puesta al día (REST «sin respaldo», un tick de REST que
	// anota un fallo) no la salta. Si la saltara, al volver a prenderlo el tope abriría al instante la ventana sin respaldo.
	Digitalisimo_Backups_Keys::put( $P::OPTION, $all + array( 'max_age' => 24 ) );
	Digitalisimo_Backups_Keys::put( $P::STATE, array( 'auto' => true, 'items' => array( 'Plugin hello/hello.php 2.0' ), 'since' => time() - 50 * 3600 ) );
	$P::service_skip( array( 'via' => 'rest' ) );
	$P::upgrade();
	$raw = Digitalisimo_Backups_Keys::get( $P::STATE, array() );
	digi_assert( empty( $raw['auto'] ) && ! $raw['items'] && ! $raw['since'] && 1 === $auto_runs(), 'Una escritura del estado antes de la puesta al día dejó las retenidas de antes: ' . json_encode( $raw ) );
	$P::store( $all );
	$GLOBALS['mails'] = array();
	$decision = $auto( 'plugin', array( 'plugin' => 'akismet/akismet.php', 'new_version' => '9' ) );
	$status = $P::service_status();
	digi_assert( false === $decision && '' === $status['bypass_until'] && ! $GLOBALS['mails'] && 1 === count( $active() ), 'Al volver a prenderlo se abrió la ventana sin respaldo o llegó un correo: ' . json_encode( array( $decision, $status['bypass_reason'], count( $GLOBALS['mails'] ) ) ) );
	$clean();
	// Lo mismo si lo vuelven a prender por REST antes de cualquier carga del escritorio: guardar hace antes la puesta al día.
	Digitalisimo_Backups_Keys::put( $P::OPTION, $all + array( 'max_age' => 24 ) );
	Digitalisimo_Backups_Keys::put( $P::STATE, array( 'auto' => true, 'items' => array( 'Plugin hello/hello.php 2.0' ), 'since' => time() - 50 * 3600 ) );
	$P::service_skip( array( 'via' => 'rest' ) );
	$P::store( $all );
	$decision = $auto( 'plugin', array( 'plugin' => 'akismet/akismet.php', 'new_version' => '9' ) );
	digi_assert( false === $decision && '' === $P::service_status()['bypass_until'] && ! $GLOBALS['mails'], 'Prenderlo por REST antes de la puesta al día abrió la ventana sin respaldo.' );
	$clean();

	// 9. Con todo apagado, la tarjeta no enseña retenidas, un fallo viejo ni «Actualizar sin respaldo».
	Digitalisimo_Backups_Keys::put( $P::STATE, array( 'auto' => true, 'items' => array( 'Plugin hello/hello.php 2.0' ), 'since' => time() - 3600, 'failure' => 'Sin espacio.', 'failed_at' => time() - 60, 'fails' => 1, 'skip_until' => time() + 600, 'skip_user' => 0 ) );
	$html = $panel();
	foreach ( array( 'en espera del respaldo', 'pospuestas', 'Último respaldo previo fallido', 'Actualizar sin respaldo', 'sin respaldo previo hasta' ) as $needle ) digi_assert( false === strpos( $html, $needle ), 'Apagado, la tarjeta enseña «' . $needle . '».' );
	digi_assert( false !== strpos( $html, 'Apagado: no se hace un respaldo antes de actualizar.' ), 'Apagado, la tarjeta no lo dice.' );
	$clean();

	echo "Respaldo antes de actualizar apagado por omisión: sin costo con todo en off, `all` guardado sigue igual, puesta al día de una sola vez (libera lo retenido sin cancelar el respaldo en curso) y red: OK\n";
} finally {
	digi_rmtree( $root );
}
