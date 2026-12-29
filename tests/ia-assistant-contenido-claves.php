<?php
/**
 * IA Tools · las claves nunca salen de un contenido, y lo que el texto de una página no deja ver (revisión del
 * 2026-12-29, decisión D-0070). Sin WordPress:
 *   C1  el nombre de un dato dice que guarda una clave, en inglés y en español, con separadores o pegado; los del SEO
 *       («palabra_clave», «focus_keyword») y las palabras normales («clavel», «monkey») no;
 *   C2  la forma del valor: claves de proveedores, conexiones con contraseña, avisos automáticos, tarjetas de pago; un
 *       identificador (UUID), una dirección, un SKU o un nombre con guiones no;
 *   C3  un solo filtro para datos con otros adentro (listas, objetos, ajustes de widgets), sin tocar lo demás;
 *   C4  para copiar un dato, se quitan sólo las claves;
 *   C5  lo que lleva una página: imágenes, videos, enlaces, recuadros, formularios, código, códigos cortos y bloques,
 *       también dentro de grupos, y qué se quita y qué se agrega.
 * Uso: php tests/ia-assistant-contenido-claves.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
$S = 'Digitalisimo_AI_Content_Secrets';
$X = 'Digitalisimo_AI_Content_Parts';
check( class_exists( $S ) && class_exists( $X ), 'El filtro de claves y la comparación de partes existen' );

/* ---------------- C1 ---------------- */
foreach ( array( 'nip', 'nip_tarjeta', 'claveapi', 'ClaveWifi', 'wifi_pass', 'passwd1', 'contrasenia', 'contraseña_wifi', 'accesskey', 'keyapi', 'consumer_key', 'mapkey', 'google_key', 'auth', 'api_key', 'apiKey', 'API-KEY', '_token_interno', 'secretToken', 'client_secret', 'licencia', 'license_key', 'llave_privada', 'pin', 'cvv', 'credenciales', 'smtp_password', 'claves' ) as $name ) {
	check( $S::name( $name ), "C1: «{$name}» guarda una clave" );
}
foreach ( array( 'palabra_clave', 'palabras-clave', 'frase_clave', 'focus_keyword', 'rank_math_focus_keyword', 'keywords', 'clavel_rojo', 'enclave', 'monkey', 'turkey_size', 'passenger', 'compass', 'pinterest', 'spinner', 'opinion', 'author', 'autor', 'color', 'max_tokens', 'site_key', 'contacto', 'horario', 'precio', '0', '' ) as $name ) {
	check( ! $S::name( $name ), "C1: «{$name}» no es una clave" );
}

/* ---------------- C2 ---------------- */
$claves = array(
	'la de un proveedor de IA'   => 'sk-ant-abcdefghijklmnopqrstuv',
	'la de cobros'               => 'rk_live_abcdefghijklmn',
	'la de una nube'             => 'AKIAIOSFODNN7EXAMPLE',
	'la de otra pasarela'        => 'APP_USR-1234567890',
	'una conexión'               => 'mysql://usuario:contra123@servidor/bd',
	'un aviso automático'        => 'https://hooks.ejemplo.test/T00/B00/XXXXabc123',
	'una dirección con token'    => 'https://ejemplo.test/aviso?token=abc123secreto',
	'una de mapas'               => 'pk.eyJ1IjoiZWplbXBsbyJ9',
	'un acceso en una nota'      => 'usuario: admin / contra: 1234',
	'una tarjeta de pago'        => '4111 1111 1111 1111',
	'una sesión'                 => 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.abcDEF123',
	'una llave privada'          => "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBg\n-----END PRIVATE KEY-----",
	'una cadena larga al azar'   => 'a8F3kQ9zLm2Xv7Rt5Yp1Wc6Nb4Hd0Js8Ge',
);
foreach ( $claves as $que => $valor ) {
	check( $S::value( $valor ), "C2: $que tiene forma de clave" );
}
foreach ( array( '550e8400-e29b-41d4-a716-446655440000', 'casa-en-venta-3-recamaras-monterrey', 'guia-para-elegir-tu-boiler-solar-en-2026', 'https://ejemplo.test/productos/bomba-de-agua-1-2-hp.html', '2026/03/fachada-de-la-tienda-300x200.jpg', 'Clave: TX-200', 'Clave del producto: 4500', 'La contraseña es personal.', '55 1234 5678', '4111 1111 1111 1112', 'azul', '100', 'wp-block-group-is-layout-flex-abc' ) as $valor ) {
	check( ! $S::value( $valor ), "C2: «{$valor}» no es una clave" );
}
$t = $S::text( 'Entra con mysql://usuario:contra123@servidor/bd y avisa en https://hooks.ejemplo.test/T00/B00/abc.' );
check( false === strpos( $t, 'contra123' ) && false === strpos( $t, 'B00' ) && false !== strpos( $t, 'Entra con mysql://usuario:' ) && false !== strpos( $t, '@servidor/bd' ), 'C2: del texto se tapa sólo la clave: ' . $t );
check( 'Precio: $1,500. Llama al 55 1234 5678.' === $S::text( 'Precio: $1,500. Llama al 55 1234 5678.' ), 'C2: un texto sin claves sale igual' );

/* ---------------- C3 ---------------- */
$dato = array( 'title' => 'Mapa', 'google_key' => 'valor-secreto-1', 'zoom' => 12, 'datos' => array( 'api_key' => 'valor-secreto-2', 'lista' => array( (object) array( 'auth' => 'valor-secreto-3', 'nombre' => 'Uno' ) ) ), 'sitio' => 'sk-ant-abcdefghijklmnopqrstuv', 'activo' => true, 'nada' => null );
$f    = $S::filter( $dato );
check( false === strpos( t_json( $f ), 'valor-secreto' ) && false === strpos( t_json( $f ), 'abcdefghij' ) && 'Mapa' === $f['title'] && 12 === $f['zoom'] && 'Uno' === $f['datos']['lista'][0]['nombre'] && true === $f['activo'] && null === $f['nada'], 'C3: tapa las claves a cualquier nivel y deja lo demás: ' . t_json( $f ) );
$f = $S::filter( array( 'claves' => array( 'title', 'zoom' ), 'texto' => 'token: abc1234' ), '', false );
check( array( 'title', 'zoom' ) === $f['claves'] && false === strpos( $f['texto'], 'abc1234' ), 'C3: en lo que arma una herramienta sólo cuenta la forma del valor' );
check( $S::holds( $dato ) && ! $S::holds( array( 'title' => 'Mapa', 'zoom' => 12 ) ), 'C3: dice si un dato lleva alguna' );
check( $S::masked( $S::text( 'sk-ant-abcdefghijklmnopqrstuv' ) ) && $S::masked( array( 'a' => array( '******' ) ) ) && ! $S::masked( 'Hola' ), 'C3: reconoce lo que ya viene tapado' );

/* ---------------- C4 ---------------- */
list( $limpio, $n ) = $S::strip( $dato );
check( 3 <= $n && '' === $limpio['google_key'] && '' === $limpio['datos']['api_key'] && 'Mapa' === $limpio['title'] && 12 === $limpio['zoom'] && true === $limpio['activo'], 'C4: la copia va sin claves y con lo demás: ' . t_json( $limpio ) );
check( array( null, 1 ) === $S::strip( 'tok_123', '_token' ) && array( '1', 0 ) === $S::strip( '1', 'usar_clave' ), 'C4: un interruptor con ese nombre no es una clave' );

/* ---------------- C5 ---------------- */
$GLOBALS['shortcodes'] = array( 'gallery', 'reservas' );
function shortcode_exists( $tag ) { return in_array( $tag, $GLOBALS['shortcodes'], true ); }
$grupo = "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>Hola</p>\n<!-- /wp:paragraph -->\n\n%s</div>\n<!-- /wp:group -->";
$foto  = "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://ejemplo.test/a.jpg\" alt=\"\"/></figure>\n<!-- /wp:image -->";
check( ' Se quita: la imagen «a.jpg».' === $X::words( sprintf( $grupo, $foto ), sprintf( $grupo, '' ) ), 'C5: una imagen dentro de un grupo: ' . $X::words( sprintf( $grupo, $foto ), sprintf( $grupo, '' ) ) );
check( '' === $X::words( sprintf( $grupo, $foto ), $foto . sprintf( $grupo, '' ) ), 'C5: cambiar de lugar no quita ni agrega' );
check( ' Se quita: la imagen «a.jpg».' === $X::words( $foto . $foto, $foto ), 'C5: de dos iguales, se quita una' );
foreach ( array(
	'un video'            => array( '<video src="https://ejemplo.test/taller.mp4"></video>', 'el video o audio «taller.mp4»' ),
	'un recuadro'         => array( '<iframe src="https://mapas.ejemplo.test/x"></iframe>', 'el recuadro de mapas.ejemplo.test' ),
	'un formulario'       => array( '<form action="https://otro.test/f"><input type="hidden" name="a"><input name="b"></form>', 'el formulario de un dato que envía a otro.test' ),
	'un código corto'     => array( '[reservas sala="2"]', 'el código corto «reservas»' ),
	'un bloque de otro'   => array( '<!-- wp:tienda/mapa {"zoom":3} /-->', 'el bloque «tienda/mapa»' ),
	'un script'           => array( '<script src="https://codigo.test/x.js"></script>', 'el código que trae de codigo.test' ),
	'un atributo'         => array( '<p onmouseover=enviar()>x</p>', 'el código que corre solo al ver o tocar algo' ),
	'estilos'             => array( '<style>p{color:red}</style>', 'los estilos escritos ahí' ),
) as $que => $caso ) {
	check( ' Se agrega: ' . $caso[1] . '.' === $X::words( '<p>x</p>', '<p>x</p>' . $caso[0] ), "C5: $que se nombra: " . $X::words( '<p>x</p>', '<p>x</p>' . $caso[0] ) );
}
check( '' === $X::words( '<p>Uno [nota] dos</p>', '<p>Uno dos</p>' ), 'C5: un texto entre corchetes no es un código corto' );
$muchas = '';
for ( $i = 1; $i <= 9; $i++ ) $muchas .= '<img src="/f' . $i . '.jpg">';
check( ' Se quita: 9 imágenes («f1.jpg», «f2.jpg», «f3.jpg», «f4.jpg», «f5.jpg», «f6.jpg» y 3 más).' === $X::words( $muchas, '' ), 'C5: muchas se cuentan todas: ' . $X::words( $muchas, '' ) );
foreach ( array( '<script>a()</script>', '<img src=x onerror=a()>', '<a href=" java&#115;cript:a()">x</a>', '<iframe srcdoc="<b>x</b>"></iframe>', '<svg/onload=a()>', '<!-- wp:tienda/html {"html":"\u003cscript\u003ea()\u003c/script\u003e"} /-->', '<form action="javascript:a()"></form>' ) as $malo ) {
	check( array() !== $X::code( '<p>x</p>', $malo ), 'C5: es código: ' . $malo );
}
check( array() === $X::code( '', '<p class="on" data-on="1">on = 1</p><a href="https://ejemplo.test/javascript:x">x</a>' ), 'C5: esto no es código' );

echo "OK ia-assistant-contenido-claves: {$GLOBALS['checks']} comprobaciones\n";
