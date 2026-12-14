<?php
/**
 * Cero rastro, fase 2 (docs/MARCA_PROPIA.md): el ZIP de Elements lleva el manifiesto del núcleo incluido, las reglas y el
 * vocabulario de la marca como `<nombre>.json.php` con `<?php __halt_compiler();` en la primera línea
 * (scripts/build-packages.sh, json_to_php), para que pedidos por URL no devuelvan nada. Quien los lee por PHP acepta las
 * dos formas: el `.json` del repositorio y el `.json.php` del paquete.
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['fails'] = 0;
$GLOBALS['total'] = 0;
function check( $ok, $message, $detail = null ) {
	++$GLOBALS['total'];
	if ( ! $ok ) {
		++$GLOBALS['fails'];
		echo 'FALLA ' . $message . ( null === $detail ? '' : ' · ' . substr( json_encode( $detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 300 ) ) . "\n";
	}
}

$repo = dirname( __DIR__ );
$dir  = sys_get_temp_dir() . '/digi-json-php-' . getmypid();
@mkdir( $dir, 0777, true );
$data = array( 'version' => '4.3.5', 'files' => 2, 'name' => 'Elementor' );
$json = json_encode( $data, JSON_PRETTY_PRINT ) . "\n";
file_put_contents( $dir . '/solo.json', $json );
file_put_contents( $dir . '/empaquetado.json.php', "<?php __halt_compiler();\n" . $json );
file_put_contents( $dir . '/sin-cabecera.json.php', $json );
file_put_contents( $dir . '/otra-cabecera.json.php', "<?php exit; ?>\n" . $json );
file_put_contents( $dir . '/los-dos.json', json_encode( array( 'version' => 'repo' ) ) );
file_put_contents( $dir . '/los-dos.json.php', "<?php __halt_compiler();\n" . json_encode( array( 'version' => 'paquete' ) ) );
file_put_contents( $dir . '/roto.json', json_encode( array( 'version' => 'repo' ) ) );
file_put_contents( $dir . '/roto.json.php', '<?php exit; ?>' );
file_put_contents( $dir . '/truncado.json', json_encode( array( 'version' => 'repo' ) ) );
file_put_contents( $dir . '/truncado.json.php', "<?php __halt_compiler();\n{\"version\":" );

// El catálogo del kit de ventas sin la clase del núcleo cargada (o, con opcache a medias al actualizar, la de antes, sin
// read_json()): lee a mano con la misma regla.
require $repo . '/digitalisimo-elements/modules/digitalisimo-sales/class-catalog.php';
$read = new ReflectionMethod( 'Digitalisimo\Elements\Sales\Catalog', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$read->setAccessible( true );
}
check( ! class_exists( 'Digitalisimo_Elements_Core', false ), 'el catálogo se prueba sin la clase del núcleo' );
foreach ( array( 'solo' => $data, 'empaquetado' => $data, 'los-dos' => array( 'version' => 'paquete' ), 'roto' => array( 'version' => 'repo' ), 'truncado' => array( 'version' => 'repo' ), 'sin-cabecera' => null, 'no-existe' => null ) as $name => $want ) {
	check( $want === $read->invoke( null, $dir . '/' . $name . '.json' ), "Catalog::read() sin el núcleo: {$name}", $read->invoke( null, $dir . '/' . $name . '.json' ) );
}

require $repo . '/digitalisimo-elements/digitalisimo-core.php';
require $repo . '/digitalisimo-elements/modules/digitalisimo-marca/class-transform.php';

foreach ( array( 'Digitalisimo_Elements_Core', 'Digitalisimo\Elements\Marca\Transform' ) as $class ) {
	if ( ! method_exists( $class, 'read_json' ) ) {
		check( false, "{$class}::read_json() no existe: el manifiesto del paquete (.json.php) no se leería" );
		continue;
	}
	check( $data === $class::read_json( $dir . '/solo.json' ), "{$class}: el .json del repositorio se lee igual" );
	check( $data === $class::read_json( $dir . '/empaquetado.json' ), "{$class}: sin .json, el .json.php del paquete se lee sin su primera línea", $class::read_json( $dir . '/empaquetado.json' ) );
	check( null === $class::read_json( $dir . '/sin-cabecera.json' ), "{$class}: un .json.php sin `__halt_compiler` no se toma por JSON" );
	check( null === $class::read_json( $dir . '/otra-cabecera.json' ), "{$class}: tampoco con otra primera línea" );
	check( null === $class::read_json( $dir . '/no-existe.json' ), "{$class}: sin ninguno de los dos, null" );
	check( array( 'version' => 'paquete' ) === $class::read_json( $dir . '/los-dos.json' ), "{$class}: con los dos (un .json viejo tras actualizar por FTP), manda el .json.php", $class::read_json( $dir . '/los-dos.json' ) );
	check( array( 'version' => 'repo' ) === $class::read_json( $dir . '/roto.json' ), "{$class}: un .json.php sin `__halt_compiler` no tapa al .json" );
	check( array( 'version' => 'repo' ) === $class::read_json( $dir . '/truncado.json' ), "{$class}: un .json.php con cabecera pero truncado (FTP cortado) no tapa al .json bueno", $class::read_json( $dir . '/truncado.json' ) );
}

// Los lectores reales usan read_json() y ya no leen el .json a mano (si no, el paquete con .json.php los dejaría vacíos).
$core = (string) file_get_contents( $repo . '/digitalisimo-elements/digitalisimo-core.php' );
check( false !== strpos( $core, "self::read_json( self::dir() . 'digitalisimo-core.json' )" ), 'version() lee el manifiesto con read_json()' );
$transform = (string) file_get_contents( $repo . '/digitalisimo-elements/modules/digitalisimo-marca/class-transform.php' );
check( false !== strpos( $transform, 'self::read_json( $file )' ), 'Transform::rules() lee reglas.json con read_json()' );
$editor = (string) file_get_contents( $repo . '/digitalisimo-elements/modules/digitalisimo-marca/class-editor-layer.php' );
check( false !== strpos( $editor, "Transform::read_json( \$dir . 'vocabulario.json' )" ), 'Editor_Layer::vocab() lee vocabulario.json con read_json()' );

// El kit de ventas lee sus plantillas y su manifiesto igual (también desde el .json.php del paquete).
$catalog = (string) file_get_contents( $repo . '/digitalisimo-elements/modules/digitalisimo-sales/class-catalog.php' );
check( 2 === substr_count( $catalog, '= self::read( $file );' ) && false !== strpos( $catalog, '\Digitalisimo_Elements_Core::read_json( $file )' ) && false !== strpos( $catalog, "method_exists( 'Digitalisimo_Elements_Core', 'read_json' )" ), 'Sales\Catalog lee el manifiesto y las plantillas con read() (y mira que read_json() exista)' );
$sales = $dir . '/ventas';
$src   = $repo . '/digitalisimo-elements/modules/digitalisimo-sales/templates';
foreach ( array( 'manifest.json', 'containers/01-pagina-de-venta-completa.json' ) as $rel ) {
	@mkdir( dirname( $sales . '/' . $rel ), 0777, true );
	file_put_contents( $sales . '/' . $rel . '.php', "<?php __halt_compiler();\n" . file_get_contents( $src . '/' . $rel ) );
}
check( json_decode( (string) file_get_contents( $src . '/manifest.json' ), true ) === Digitalisimo_Elements_Core::read_json( $sales . '/manifest.json' ), 'el manifiesto del kit de ventas se lee desde su .json.php' );
array_map( 'unlink', array_merge( glob( $sales . '/*/*.php' ), glob( $sales . '/*.php' ) ) );
@rmdir( $sales . '/containers' );
@rmdir( $sales );

// El empaquetado convierte esos tres (y el verificador de la Release acepta `<?php __halt_compiler();` + el original).
$build = (string) file_get_contents( $repo . '/scripts/build-packages.sh' );
check( false !== strpos( $build, 'ELEMENTS_JSON_TO_PHP=(elementor/digitalisimo-core.json marca/reglas.json marca/vocabulario.json)' ) && false !== strpos( $build, 'json_to_php "$archive" "$folder"' ) && false !== strpos( $build, 'modules/digitalisimo-sales/templates/.+' ), 'build-packages.sh pasa a .json.php el manifiesto, las reglas, el vocabulario y las plantillas de ventas' );

array_map( 'unlink', glob( $dir . '/*' ) );
@rmdir( $dir );
echo $GLOBALS['fails'] . ' fallos de ' . $GLOBALS['total'] . " comprobaciones\n";
exit( $GLOBALS['fails'] ? 1 : 0 );
