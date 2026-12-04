<?php
/**
 * IA Tools · el Asistente pone o quita el logo y el ícono del sitio (`digitalisimo-ia/site-identity`; pedido del dueño
 * del 2026-12-04). Sin WordPress y con el modelo simulado:
 *   I1  se ofrece al modelo y al MCP (no destructiva: la imagen se queda en la biblioteca), con su guía en la descripción;
 *   I2  get sólo lee: las imágenes de hoy por su título y su archivo, sin números;
 *   I3  poner el logo por el nombre de su archivo: tarjeta en llano (cuál y en lugar de cuál), nada antes de «Sí»;
 *       deshacer lo regresa;
 *   I4  el ícono por su título: avisa si la imagen no es cuadrada; quitarlo deja la imagen en la biblioteca;
 *   I5  un nombre que coincide con varias imágenes pide cuál; sin manage_options no cambia el ícono (sí el logo, con
 *       edit_theme_options); no deshace si alguien lo cambió después.
 * Falla con el código de main f1680232 (IA Tools 1.0.93). Uso: php tests/ia-assistant-identidad.php
 */
$tool = 'site-identity';
require __DIR__ . '/ia-assistant-agent/cambios.php';

$GLOBALS['users'][1]['caps'][] = 'edit_theme_options';
$GLOBALS['users'][4]          = array( 'name' => 'Diana Diseño', 'caps' => array( 'edit_posts', 'read', 'edit_theme_options' ) );
$GLOBALS['theme_mods']        = array();
function get_theme_mod( $k, $d = false ) { return $GLOBALS['theme_mods'][ $k ] ?? $d; }
function set_theme_mod( $k, $v ) { $GLOBALS['theme_mods'][ $k ] = $v; return true; }
function remove_theme_mod( $k ) { unset( $GLOBALS['theme_mods'][ $k ] ); }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['image_size'][ $id ] ?? array(); }
function image( $title, $file, $w, $h ) {
	$id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/png', 'post_title' => $title, 'post_date' => '2026-11-20 10:00:00' ) );
	update_post_meta( $id, '_wp_attached_file', 'uploads/' . $file );
	$GLOBALS['image_size'][ $id ] = array( 'width' => $w, 'height' => $h );
	return $id;
}
$viejo  = image( 'Logo viejo', 'logo-viejo.png', 400, 120 );
$azul   = image( 'Logo azul', 'logo-azul-horizontal.png', 600, 180 );
$isot   = image( 'Isotipo', 'isotipo.png', 512, 512 );
$banner = image( 'Banner de portada', 'banner.png', 1600, 600 );
image( 'Foto equipo', 'equipo-a.jpg', 800, 600 );
image( 'Foto equipo', 'equipo-b.jpg', 800, 600 );
wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'application/pdf', 'post_title' => 'Logo en PDF' ) );
set_theme_mod( 'custom_logo', $viejo );
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-site-identity';

/* ---------------- I1 ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/site-identity'] ), 'I1: la herramienta del logo y el ícono se le ofrece al modelo' );
$ab = wp_get_ability( 'digitalisimo-ia/site-identity' );
check( $ab && false === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && false !== strpos( $ab->get_description(), 'pregunta cuál' ), 'I1: no destructiva, con su guía en la descripción' );
check( in_array( 'digitalisimo-ia/site-identity', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'I1: el MCP del sitio la ofrece' );

/* ---------------- I2 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'get' ), '¿qué logo tengo?' );
$data = t_sent();
check( ! t_card( $ev ) && '«Logo viejo» (logo-viejo.png)' === ( $data['datos']['logo'] ?? '' ) && 'ninguno' === ( $data['datos']['icono'] ?? '' ), 'I2: get sin tarjeta, en llano: ' . t_json( $data ) );

/* ---------------- I3: el logo por el nombre de su archivo ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set', 'what' => 'logo', 'image' => 'logo-azul-horizontal.png' ), 'pon el logo azul' );
$card = t_card( $ev );
$cid  = $ev[0]['id'];
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'I3: va a la tarjeta, sin casilla, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a poner la imagen «Logo azul» (logo-azul-horizontal.png) como logo de tu sitio, en lugar de la imagen «Logo viejo» (logo-viejo.png). Se verá enseguida.' === $card['text'] && t_plain( $card['text'] ), 'I3: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $viejo === get_theme_mod( 'custom_logo' ), 'I3: antes de «Sí» no cambia' );
t_yes( $ev );
check( $azul === get_theme_mod( 'custom_logo' ), 'I3: al confirmar, el logo es el azul' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regresa el anterior', $cid );
$card = t_card( $ev );
check( $card && 'Voy a dejar otra vez la imagen «Logo viejo» (logo-viejo.png) como logo de tu sitio.' === $card['text'], 'I3: deshacer en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( $viejo === get_theme_mod( 'custom_logo' ), 'I3: deshecho, el logo de antes' );

/* ---------------- I4: el ícono ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set', 'what' => 'icon', 'image' => 'banner de portada' ), 'usa el banner de ícono' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'como ícono de tu sitio (la imagen pequeña de la pestaña del navegador y de Google)' ) && false !== strpos( $card['text'], 'no es cuadrada' ), 'I4: el ícono, con el aviso de que no es cuadrada: ' . ( $card['text'] ?? '' ) );
$ev   = t_ask( $NAME, array( 'action' => 'set', 'what' => 'icon', 'image' => 'isotipo' ), 'usa el isotipo de ícono' );
$card = t_card( $ev );
check( $card && false === strpos( $card['text'], 'cuadrada' ), 'I4: con una cuadrada, sin aviso: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( $isot === get_option( 'site_icon' ), 'I4: el ícono quedó puesto' );
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'what' => 'icon' ), 'quita el ícono' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a quitar el ícono de tu sitio' ) && false !== strpos( $card['text'], 'La imagen se queda en tu biblioteca.' ), 'I4: quitar en llano: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( 0 === (int) get_option( 'site_icon' ) && get_post( $isot ), 'I4: sin ícono, la imagen sigue en la biblioteca' );

/* ---------------- I5 ---------------- */
$GLOBALS['executed'] = array();
$ev     = t_ask( $NAME, array( 'action' => 'set', 'what' => 'logo', 'image' => 'foto equipo' ), 'pon la foto del equipo de logo' );
$detail = (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' );
check( ! t_card( $ev ) && false !== strpos( $detail, 'cuál' ) && false !== strpos( $detail, 'equipo-a.jpg' ) && false !== strpos( $detail, 'equipo-b.jpg' ), 'I5: dos imágenes con el mismo título: pide cuál, con su archivo: ' . $detail );
$ev = t_ask( $NAME, array( 'action' => 'set', 'what' => 'logo', 'image' => 'Logo en PDF' ), 'pon el pdf' );
check( ! t_card( $ev ), 'I5: un archivo que no es imagen no sirve' );
$GLOBALS['user'] = 4; // Diseña el sitio (edit_theme_options) pero no lo administra.
$ev = t_ask( $NAME, array( 'action' => 'set', 'what' => 'icon', 'image' => 'isotipo' ), 'pon el ícono' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'I5: sin manage_options no cambia el ícono: ' . t_json( t_of( $ev, 'tool' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'set', 'what' => 'logo', 'image' => 'Logo azul' ), 'pon el logo azul' );
check( null !== t_card( $ev ), 'I5: el logo sí (edit_theme_options)' );
t_yes( $ev );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'set', 'what' => 'logo', 'image' => 'Logo viejo' ), 'pon el logo viejo' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'I5: quien sólo escribe entradas no cambia el logo' );
$GLOBALS['user'] = 4;
set_theme_mod( 'custom_logo', $banner ); // Alguien lo cambió a mano.
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz el logo' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió el logo' ), 'I5: no deshace si alguien lo cambió después: ' . t_json( t_of( $ev, 'tool' ) ) );

echo "OK ia-assistant-identidad: {$checks} comprobaciones\n";
