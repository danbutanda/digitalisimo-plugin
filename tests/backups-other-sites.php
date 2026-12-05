<?php
/**
 * Otros sitios dentro de la carpeta y espacio antes de respaldar (caso real del 2026-12-03: la cuenta de un sitio de
 * ~250 MB hacía respaldos de 5,2 GB porque el ZIP llevaba otros diez WordPress que viven en subcarpetas, cada uno con su
 * wp-config.php y su dominio, y la cuenta llegó a 29 GB).
 *
 *   O1  El respaldo deja fuera, a cualquier profundidad, cada subcarpeta que es otra instalación (su propio wp-config.php
 *       de WordPress, o wp-load.php con wp-includes/), y nunca la raíz, una carpeta normal, un wp-config.php que no
 *       configura nada ni algo dentro de wp-content de este sitio. El manifiesto y el historial las nombran y la pantalla
 *       lo dice en llano.
 *   O2  «Incluir otros sitios que están dentro de esta carpeta» las vuelve a meter.
 *   O3  Restaurar (con un respaldo que las dejó fuera, o uno de antes que las traía) nunca toca esas carpetas en el
 *       destino; una carpeta normal sí vuelve a como estaba en el respaldo.
 *   E1  Si lo estimado no cabe con holgura (al empezar o con el inventario terminado), no se crea el respaldo, el trabajo
 *       falla con el motivo en llano y el aviso de fallos lo manda por correo.
 *   E2  Si no se puede medir el espacio (disk_free_space() deshabilitado), no se bloquea y la pantalla lo dice.
 *   E3  Ajustes: con lo que guardan las automatizaciones y el respaldo antes de actualizar, cuánto ocuparían frente a lo libre.
 */
$root = sys_get_temp_dir() . '/digitalisimo-other-sites-' . bin2hex( random_bytes( 4 ) );
mkdir( $root . '/public', 0700, true );
$root = realpath( $root );
define( 'ABSPATH', $root . '/public/' );
define( 'WP_CONTENT_DIR', $root . '/public/wp-content' );
define( 'WP_PLUGIN_DIR', $root . '/public/wp-content/plugins' );
define( 'DIGITALISIMO_BACKUPS_STORAGE_DIR', $root . '/private' );
require __DIR__ . '/backups-coverage/env.php';
digi_make_wordpress( $root . '/public' );
$GLOBALS['filters'] = array();
function apply_filters( $hook, $value, ...$args ) { return isset( $GLOBALS['filters'][ $hook ] ) ? call_user_func( $GLOBALS['filters'][ $hook ], $value, ...$args ) : $value; }
$GLOBALS['mails'] = array();
function wp_mail( $to, $subject, $body ) { $GLOBALS['mails'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body ); return true; }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $url ) { return (string) $url; } }
if ( ! function_exists( 'checked' ) ) { function checked( $a, $b = true, $echo = true ) { return (string) $a === (string) $b ? ' checked="checked"' : ''; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . $action . '">'; } }
if ( ! function_exists( 'is_email' ) ) { function is_email( $email ) { return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false; } }
update_option( 'admin_email', 'admin@example.test' );
update_option( 'blogname', 'Ejemplo' );

$B = 'Digitalisimo_Backups';
$S = 'Digitalisimo_Backups_Space';
$wp = $root . '/public/';
$store = $root . '/private';
$put = function( $relative, $content = 'x' ) use ( $wp ) {
	@mkdir( dirname( $wp . $relative ), 0700, true );
	file_put_contents( $wp . $relative, $content );
};
$config = "<?php\ndefine( 'DB_NAME', 'otro_sitio' );\n\$table_prefix = 'wp_';\nrequire_once ABSPATH . 'wp-settings.php';\n";
// Otros WordPress dentro de la carpeta: con su wp-config.php, sólo con su núcleo (wp-load.php y wp-includes/), y uno a
// tres niveles con el núcleo en una subcarpeta y su wp-config.php un nivel arriba.
$others = array(
	'tienda/wp-config.php' => $config,
	'tienda/wp-content/uploads/2026/foto-tienda.jpg' => random_bytes( 2048 ),
	'tienda/index.php' => '<?php // portada de la tienda',
	'blog/wp-load.php' => '<?php // núcleo del blog',
	'blog/wp-includes/version.php' => '<?php $wp_version = "6.8";',
	'blog/wp-content/themes/t/style.css' => '/* blog */',
	'clientes/2024/sitio-viejo/wp-config.php' => $config,
	'clientes/2024/sitio-viejo/wordpress/wp-load.php' => '<?php // núcleo',
	'clientes/2024/sitio-viejo/wordpress/wp-includes/version.php' => '<?php // versión',
);
// Lo que sí es de este sitio, aunque se parezca.
$own = array(
	'descargas/catalogo.pdf' => random_bytes( 1024 ),
	'descargas/2026/lista.txt' => 'lista',
	'clientes/notas.txt' => 'la carpeta que contiene un sitio no es un sitio',
	'notas/wp-config.php' => "Copia de seguridad de una nota, sin configuración\n",
	'wp-content/uploads/2026/12/foto.jpg' => random_bytes( 1024 ),
	// Dentro de wp-content de ESTE sitio nada es «otro sitio», aunque lo parezca.
	'wp-content/uploads/2026/12/demo/wp-config.php' => $config,
	'wp-content/plugins/ejemplo/vendor/wp/wp-load.php' => '<?php // de un plugin',
	'wp-content/plugins/ejemplo/vendor/wp/wp-includes/x.php' => '<?php // de un plugin',
);
foreach ( $others + $own as $relative => $content ) $put( $relative, $content );
$open = function( $file ) use ( $store ) {
	$zip = new ZipArchive();
	digi_assert( true === $zip->open( $store . '/' . $file ), 'No se pudo abrir el ZIP del respaldo.' );
	$names = array();
	for ( $i = 0; $i < $zip->numFiles; $i++ ) $names[] = $zip->getNameIndex( $i );
	$manifest = json_decode( (string) $zip->getFromName( 'manifest.json' ), true );
	$zip->close();
	return array( $names, $manifest );
};
$row = function( $file ) use ( $B ) {
	foreach ( (array) get_option( $B::HISTORY, array() ) as $item ) if ( ( $item['file'] ?? '' ) === $file ) return $item;
	return array();
};
$under = function( array $names, $folder ) { return (bool) preg_grep( '#^wordpress/' . preg_quote( $folder, '#' ) . '/#', $names ); };
$include = function( $on ) use ( $S ) { Digitalisimo_Backups_Keys::put( 'digitalisimo_backups_files', array( 'include_other_sites' => (bool) $on ) ); };
// Cada caso corre aunque falle otro (con el código de antes fallan todos, cada uno por lo suyo).
$failures = array();
$case = function( $label, callable $test ) use ( &$failures ) {
	try { $test(); echo "ok   $label\n"; }
	catch ( Throwable $e ) { $failures[] = $label; echo "FALLA $label: " . $e->getMessage() . "\n"; }
};
$backup = null;
$all = null;

try {
	// O1. Por omisión, fuera los tres otros sitios; dentro lo demás.
	$case( 'O1 deja fuera otros sitios', function() use ( &$backup, $B, $S, $open, $row, $under, $own ) {
	$backup = digi_backup();
	digi_assert( ! is_wp_error( $backup ), 'O1: no se creó el respaldo: ' . ( is_wp_error( $backup ) ? $backup->get_error_message() : '' ) );
	list( $names, $manifest ) = $open( $backup['file'] );
	foreach ( array( 'tienda', 'blog', 'clientes/2024/sitio-viejo' ) as $folder ) digi_assert( ! $under( $names, $folder ), 'O1: el respaldo lleva el otro sitio /' . $folder . '.' );
	foreach ( array_keys( $own ) as $relative ) digi_assert( in_array( 'wordpress/' . $relative, $names, true ), 'O1: el respaldo dejó fuera ' . $relative . ', que es de este sitio.' );
	foreach ( array( 'wp-config.php', 'wp-load.php', 'wp-settings.php', 'wp-includes/version.php' ) as $relative ) digi_assert( in_array( 'wordpress/' . $relative, $names, true ), 'O1: falta el archivo de la raíz ' . $relative . '.' );
	$listed = (array) ( $manifest['other_sites']['folders'] ?? array() );
	sort( $listed );
	digi_assert( array( 'blog/', 'clientes/2024/sitio-viejo/', 'tienda/' ) === $listed && 3 === (int) ( $manifest['other_sites']['count'] ?? 0 ), 'O1: el manifiesto no nombra los otros sitios: ' . json_encode( $manifest['other_sites'] ?? null ) );
	digi_assert( (int) $manifest['file_count'] === count( preg_grep( '#^wordpress/#', $names ) ), 'O1: el recuento de archivos del manifiesto no coincide con el ZIP.' );
	$verified = $B::service_verify( $backup['file'] );
	digi_assert( ! is_wp_error( $verified ) && true === $verified['verified'], 'O1: el respaldo sin los otros sitios no se verifica.' );
	$text = $S::other_sites_text( $row( $backup['file'] ) );
	digi_assert( 0 === strpos( $text, 'Se dejaron fuera 3 carpetas porque son otros sitios: ' ) && false !== strpos( $text, '/tienda' ) && false !== strpos( $text, '/blog' ) && false !== strpos( $text, '/clientes/2024/sitio-viejo' ), 'O1: la pantalla no lo dice en llano: ' . $text );
	// La lista de exclusiones de B8 no cambia: el filtro sólo quita reglas y la restauración conserva lo de siempre.
	foreach ( array( 'wp-content/cache/', '*.log' ) as $rule ) digi_assert( in_array( $rule, (array) $manifest['excluded'], true ), 'O1: el manifiesto perdió la exclusión ' . $rule . '.' );
	} );

	// O2. Con la opción, entran.
	$case( 'O2 la opción los incluye', function() use ( &$all, $S, $open, $row, $include, $others ) {
	$include( true );
	$all = digi_backup();
	digi_assert( ! is_wp_error( $all ), 'O2: no se creó el respaldo con los otros sitios.' );
	list( $names, $manifest ) = $open( $all['file'] );
	foreach ( array_keys( $others ) as $relative ) digi_assert( in_array( 'wordpress/' . $relative, $names, true ), 'O2: con la opción prendida falta ' . $relative . '.' );
	digi_assert( ! isset( $manifest['other_sites'] ) && '' === $S::other_sites_text( $row( $all['file'] ) ), 'O2: con la opción prendida el respaldo dice que dejó sitios fuera.' );
	$include( false );
	} );
	$include( false );
	if ( ! $all || is_wp_error( $all ) ) $all = digi_backup(); // con el código de antes, cualquier respaldo los trae
	if ( ! $backup || is_wp_error( $backup ) ) $backup = $all;

	// O3. Restaurar nunca toca los otros sitios del destino; una carpeta normal sí vuelve a como estaba.
	$case( 'O3 restaurar no toca otros sitios', function() use ( $all, $backup, $B, $put, $wp, $config, $others ) {
	$later = array(
		'tienda/wp-config.php' => $config . "// cambiado después del respaldo\n",
		'tienda/nuevo-pedido.txt' => 'creado después del respaldo',
		'blog/wp-includes/version.php' => '<?php $wp_version = "6.9";',
		'clientes/2024/sitio-viejo/wordpress/wp-load.php' => '<?php // actualizado',
	);
	foreach ( $later as $relative => $content ) $put( $relative, $content );
	$put( 'descargas/2026/lista.txt', 'cambiada después del respaldo' );
	// Primero el respaldo de antes (O2, que traía los otros sitios): sus archivos no deben volver a esa fecha.
	foreach ( array( 'O3 (respaldo que los traía)' => $all['file'], 'O3 (respaldo sin ellos)' => $backup['file'] ) as $label => $file ) {
		$restored = $B::service_restore( $file, array( 'confirm' => 'RESTAURAR' ) );
		digi_assert( ! is_wp_error( $restored ) && ! empty( $restored['restored'] ), $label . ': no se restauró: ' . ( is_wp_error( $restored ) ? $restored->get_error_message() : json_encode( $restored ) ) );
		foreach ( $later as $relative => $content ) digi_assert( is_file( $wp . $relative ) && $content === file_get_contents( $wp . $relative ), $label . ': la restauración tocó ' . $relative . ', de otro sitio.' );
		foreach ( array( 'tienda/index.php', 'tienda/wp-content/uploads/2026/foto-tienda.jpg', 'blog/wp-load.php', 'clientes/2024/sitio-viejo/wp-config.php' ) as $relative ) digi_assert( $others[ $relative ] === @file_get_contents( $wp . $relative ), $label . ': la restauración borró o cambió ' . $relative . ', de otro sitio.' );
		digi_assert( 'lista' === file_get_contents( $wp . 'descargas/2026/lista.txt' ), $label . ': una carpeta normal no volvió a como estaba en el respaldo.' );
		$put( 'descargas/2026/lista.txt', 'cambiada después del respaldo' );
	}
	// La decisión se toma con la opción de este sitio ANTES de importar el SQL: el SQL de un respaldo hecho con la opción
	// prendida la trae prendida (aquí se simula prendiéndola al entrar en la fase de archivos), y aun así no se tocan.
	$J = 'Digitalisimo_Backups_Jobs';
	$J::$phase_runner = function( $phase, $job ) {
		if ( 'files' === $phase ) Digitalisimo_Backups_Keys::put( 'digitalisimo_backups_files', array( 'include_other_sites' => true ) );
		return Digitalisimo_Backups_Restore_Job::run_phase( $phase, $job );
	};
	try {
		$restored = $B::service_restore( $all['file'], array( 'confirm' => 'RESTAURAR' ) );
	} finally {
		$J::$phase_runner = null;
		Digitalisimo_Backups_Keys::put( 'digitalisimo_backups_files', array( 'include_other_sites' => false ) );
	}
	digi_assert( ! is_wp_error( $restored ) && ! empty( $restored['restored'] ), 'O3: no se restauró con la opción cambiada a mitad.' );
	foreach ( $later as $relative => $content ) digi_assert( $content === @file_get_contents( $wp . $relative ), 'O3: con la opción que trae el SQL del respaldo, la restauración tocó ' . $relative . ', de otro sitio.' );
	$said = is_array( $restored ) ? (string) ( $restored['notice'] ?? '' ) : '';
	digi_assert( false !== strpos( $said, 'No se tocaron 3 carpeta(s) de otros sitios que el respaldo traía' ), 'O3: el informe de la restauración no dice qué carpetas de otros sitios no tocó: ' . $said );
	// Un sitio que ya no está en el destino (un desastre) sí vuelve desde el respaldo que lo traía.
	digi_rmtree( $wp . 'clientes/2024/sitio-viejo' );
	$restored = $B::service_restore( $all['file'], array( 'confirm' => 'RESTAURAR' ) );
	digi_assert( ! is_wp_error( $restored ) && $others['clientes/2024/sitio-viejo/wp-config.php'] === @file_get_contents( $wp . 'clientes/2024/sitio-viejo/wp-config.php' ) && is_file( $wp . 'clientes/2024/sitio-viejo/wordpress/wp-includes/version.php' ), 'O3: una carpeta que ya no existe en el destino no volvió desde el respaldo que la traía.' );
	} );

	// E1. No cabe al empezar: ni la base de datos con su holgura. No se crea, falla con el motivo y se avisa por correo.
	$case( 'E1 sin espacio no se crea y se avisa', function() use ( $store ) {
	$before = digi_stored( $store );
	$GLOBALS['mails'] = array();
	$GLOBALS['filters']['digitalisimo_backups_backup_free_space'] = function( $free ) { return 10.0 * 1048576; };
	$full = digi_backup();
	digi_assert( is_wp_error( $full ) && 0 === strpos( $full->get_error_message(), 'No se creó el respaldo: no cabe en el disco.' ) && false !== strpos( $full->get_error_message(), 'quedan 10 MB' ), 'E1: sin espacio se creó el respaldo o el motivo no es claro: ' . ( is_wp_error( $full ) ? $full->get_error_message() : json_encode( $full ) ) );
	digi_assert( 'failed' === ( $full->get_error_data()['job']['status'] ?? '' ), 'E1: el trabajo no terminó fallido.' );
	digi_assert( $before === digi_stored( $store ), 'E1: quedó un ZIP en el almacén.' );
	Digitalisimo_Backups_Notify::flush_jobs();
	$mail = implode( "\n", array_map( function( $m ) { return $m['subject'] . "\n" . $m['body']; }, $GLOBALS['mails'] ) );
	digi_assert( false !== strpos( $mail, 'no cabe en el disco' ), 'E1: el aviso de fallos no mandó el motivo por correo: ' . json_encode( $GLOBALS['mails'] ) );
	// Cabe la base, pero no los archivos con su holgura: se detiene con el inventario, antes de escribir el ZIP.
	$GLOBALS['filters']['digitalisimo_backups_backup_free_space'] = function( $free ) { return (float) ( Digitalisimo_Backups_Space::MARGIN + 100 ); };
	$full = digi_backup();
	digi_assert( is_wp_error( $full ) && 0 === strpos( $full->get_error_message(), 'No se creó el respaldo: no cabe en el disco. Ocupará unos ' ) && 'pack' === ( $full->get_error_data()['job']['phase'] ?? '' ), 'E1: con los archivos sin espacio no se detuvo en el inventario: ' . ( is_wp_error( $full ) ? $full->get_error_message() . ' · ' . json_encode( $full->get_error_data()['job']['phase'] ?? null ) : 'se creó' ) );
	digi_assert( $before === digi_stored( $store ), 'E1: quedó un ZIP en el almacén tras el inventario.' );
	$id = (string) ( $full->get_error_data()['job']['id'] ?? '' );
	digi_assert( '' !== $id && ! is_dir( Digitalisimo_Backups_Job_Store::directory( $id ) . '/' . Digitalisimo_Backups_Job_Store::STAGING ), 'E1: el área de trabajo del respaldo que no cabía (con su SQL) no se limpió.' );
	// La cuota de la cuenta, si el hosting la da, manda sobre el disco.
	unset( $GLOBALS['filters']['digitalisimo_backups_backup_free_space'] );
	$GLOBALS['filters']['digitalisimo_backups_quota_free'] = function() { return 1024.0; };
	$full = digi_backup();
	digi_assert( is_wp_error( $full ) && false !== strpos( $full->get_error_message(), 'no cabe en el disco' ), 'E1: la cuota de la cuenta no se tomó en cuenta.' );
	unset( $GLOBALS['filters']['digitalisimo_backups_quota_free'] );
	} );
	$GLOBALS['filters'] = array();

	// E2. Sin poder medir no se bloquea, y la pantalla lo dice.
	$case( 'E2 sin medir no bloquea', function() use ( $B, $S ) {
	$GLOBALS['filters']['digitalisimo_backups_backup_free_space'] = function() { return null; };
	$unknown = digi_backup();
	digi_assert( ! is_wp_error( $unknown ), 'E2: sin poder medir el espacio se bloqueó el respaldo: ' . ( is_wp_error( $unknown ) ? $unknown->get_error_message() : '' ) );
	$projection = $S::projection( (array) get_option( $B::HISTORY, array() ) );
	digi_assert( null === $projection['free'] && 0 === strpos( $S::projection_text( $projection ), 'No se pudo medir el espacio libre (disk_free_space() deshabilitado)' ), 'E2: la pantalla no avisa que no se pudo medir.' );
	unset( $GLOBALS['filters']['digitalisimo_backups_backup_free_space'] );
	} );
	$GLOBALS['filters'] = array();

	// E3. Ajustes: mensual ×4 y antes de actualizar ×3 = 7 respaldos como el último, frente a lo libre.
	$case( 'E3 Ajustes: espacio y opción', function() use ( $B, $S ) {
	Digitalisimo_Backups_Keys::put( Digitalisimo_Backups_Pre_Update::OPTION, array( 'core' => 'all', 'plugin' => 'all', 'theme' => 'all', 'max_age' => 24, 'format' => 2 ) );
	$history = (array) get_option( $B::HISTORY, array() );
	$GLOBALS['filters']['digitalisimo_backups_backup_free_space'] = function() { return 1.0; };
	$projection = $S::projection( $history );
	digi_assert( 7 === $projection['kept'] && $projection['each'] > 0 && $projection['total'] === 7 * $projection['each'] && $projection['over'], 'E3: la estimación de la retención no cuadra: ' . json_encode( $projection ) );
	$text = $S::projection_text( $projection );
	digi_assert( 0 === strpos( $text, 'Con lo que guardas, los respaldos ocuparían unos ' ) && false !== strpos( $text, ' y te quedan 0 MB libres (7 como el último).' ) && false !== strpos( $text, 'No alcanza' ), 'E3: el texto de Ajustes no es el esperado: ' . $text );
	// Una línea de la pantalla nunca pasa de 140 caracteres, aunque las carpetas tengan nombres largos.
	$long = $S::other_sites_text( array( 'other_sites' => array( 'count' => 12, 'folders' => array( 'clientes/2019/una-carpeta-con-un-nombre-largo', 'clientes/2020/otra-carpeta-con-un-nombre-largo', 'tienda', 'blog' ) ) ) );
	digi_assert( 0 === strpos( $long, 'Se dejaron fuera 12 carpetas porque son otros sitios: /clientes/2019/' ) && mb_strlen( $long, 'UTF-8' ) <= 140 && '….' === mb_substr( $long, -2, null, 'UTF-8' ), 'E3: la línea de otros sitios no cabe en 140 caracteres: ' . $long );
	ob_start();
	$S::panel( false, $history );
	$html = (string) ob_get_clean();
	digi_assert( false !== strpos( $html, 'Incluir otros sitios que están dentro de esta carpeta' ) && false === strpos( $html, 'checked' ) && false !== strpos( $html, 'digitalisimo-backups-space-over' ), 'E3: el panel no ofrece la opción apagada o no marca el aviso.' );
	$GLOBALS['filters']['digitalisimo_backups_backup_free_space'] = function() { return 500.0 * 1073741824; };
	digi_assert( ! $S::projection( $history )['over'], 'E3: con espacio de sobra se avisa igual.' );
	unset( $GLOBALS['filters']['digitalisimo_backups_backup_free_space'] );
	// Guardar la opción por su handler (nonce y permiso) y volver a «Ajustes → Espacio».
	$save = function( array $post ) use ( $S ) {
		$_POST = $post;
		$_REQUEST = array_merge( $post, array( '_wpnonce' => 'nonce-' . $S::ACTION_SAVE ) );
		try { $S::save(); } catch ( Digi_Redirect $redirect ) { return $redirect->query; }
		throw new RuntimeException( 'FALLA: el handler no redirigió.' );
	};
	$query = $save( array( 'digitalisimo_backups_files' => array( 'include_other_sites' => '1' ), 'digitalisimo_backups_return' => 'settings:space' ) );
	digi_assert( $S::include_other_sites() && 'settings' === ( $query['tab'] ?? '' ) && 'space' === ( $query['open'] ?? '' ), 'E3: el handler no guardó la opción o no volvió a su sección: ' . json_encode( $query ) );
	$save( array( 'digitalisimo_backups_return' => 'settings:space' ) );
	digi_assert( ! $S::include_other_sites(), 'E3: el handler no apagó la opción.' );
	} );

} finally {
	digi_rmtree( $root );
}
if ( $failures ) { echo 'FALLAS: ' . implode( ', ', $failures ) . "\n"; exit( 1 ); }
echo "OK: otros sitios dentro de la carpeta y espacio antes de respaldar\n";
