<?php
/** RM15: las abilities de escritura, con permisos (sin interruptores desde el 2026-11-27), saneado del editor e historial para deshacer. */
define( 'ABSPATH', __DIR__ );
function add_action() {} function add_filter() {}
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $v ) ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function esc_url_raw( $v, $p = null ) { return preg_match( '#^https?://#i', (string) $v ) ? (string) $v : ''; }
require __DIR__ . '/../digitalisimo-seo/includes/class-settings.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities-write.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-settings-abilities.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$w    = Digitalisimo_Integrations_SEO_Abilities_Write::class;
$defs = $w::definitions();
check( array( 'update-post-seo', 'revert-post-seo', 'create-redirection', 'update-redirection', 'delete-redirection', 'revert-redirection', 'refresh-content-text' ) === array_keys( $defs ), 'Siete abilities de escritura.' );
foreach ( $defs as $name => $d ) {
	// Cambiar o borrar una redirección existente es destructivo (el Asistente pide la casilla); lo demás no.
	check( false === $d[5]['readonly'] && ( in_array( $name, array( 'update-redirection', 'delete-redirection', 'refresh-content-text' ), true ) ) === $d[5]['destructive'], "Anotadas como escritura, destructiva sólo al cambiar o borrar una redirección o al rehacer el texto guardado: $name" );
	check( false === $d[2]['additionalProperties'], "Entrada cerrada: $name" );
	check( in_array( $d[4][1], array( 'can_edit', 'can_manage' ), true ), "Permiso propio (la capacidad): $name" );
}
foreach ( array( 'create-redirection', 'update-redirection', 'delete-redirection', 'revert-redirection' ) as $name ) check( 'can_manage' === $defs[ $name ][4][1], "Las redirecciones exigen administrar el sitio: $name" );
// refresh-content-text (el texto guardado de las páginas del constructor): administrar el sitio, y sin apply no cambia nada.
check( 'can_manage' === $defs['refresh-content-text'][4][1] && array( 'post_id', 'after_id', 'limit', 'apply', 'force' ) === array_keys( $defs['refresh-content-text'][2]['properties'] ) && 'boolean' === $defs['refresh-content-text'][2]['properties']['apply']['type'] && ! isset( $defs['refresh-content-text'][2]['required'] ) && $w::REFRESH_MAX === $defs['refresh-content-text'][2]['properties']['limit']['maximum'], 'refresh-content-text: exige administrar el sitio, apply es opcional (sin él sólo informa) y el lote tiene tope.' );
check( ! isset( $defs['update-post-seo'][2]['properties']['content'], $defs['update-post-seo'][2]['properties']['status'], $defs['update-post-seo'][2]['properties']['slug'] ), 'Nunca el texto, el estado ni el enlace del contenido.' );
$changes = $w::changes( array( 'title' => 'Viejo', 'noindex' => '' ), array( 'title' => '<b>%title%</b> %sep% %date(Y)%', 'description' => '%description%', 'noindex' => true, 'nofollow' => false, 'keywords' => 'uno, dos,uno, tres', 'canonical' => 'javascript:alert(1)', 'otro' => 'x' ) );
check( array( 'Viejo', '%title% %sep% %date(Y)%' ) === $changes['title'] && array( '', '%description%' ) === $changes['description'], 'Las variables sobreviven al saneado: ' . json_encode( $changes ) );
check( array( '', '1' ) === $changes['noindex'] && ! isset( $changes['nofollow'] ) && ! isset( $changes['canonical'] ) && ! isset( $changes['otro'] ), 'Sólo cambia lo que cambia; una URL peligrosa queda vacía y no cuenta.' );
check( array( '', 'uno,dos,tres' ) === $changes['keywords'], 'Keywords únicas, como mucho cinco.' );
check( array() === $w::changes( array( 'title' => 'Igual' ), array( 'title' => 'Igual' ) ), 'Repetir el mismo valor no registra nada (idempotente).' );
// En el servidor MCP del sitio (el que enseña «Mostrar el prompt para vincular»): lectura y escritura, sin interruptores.
$tools = Digitalisimo_Integrations_SEO_Abilities::server_tools( array( 'elementor/otra' ) );
check( 20 === count( $tools ) && in_array( 'digitalisimo-seo/refresh-content-text', $tools, true ) && 'elementor/otra' === $tools[0] && in_array( 'digitalisimo-seo/update-post-seo', $tools, true ) && in_array( 'digitalisimo-seo/create-redirection', $tools, true ) && in_array( 'digitalisimo-seo/get-post-seo', $tools, true ), 'Las diecinueve abilities de SEO (con las de ajustes globales, las de redirecciones y get-clusters) en el servidor MCP del sitio: ' . json_encode( $tools ) );
echo "Abilities de escritura: permisos, saneado del editor e historial.\n";
