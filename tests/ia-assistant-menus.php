<?php
/**
 * IA Tools · el Asistente cambia los menús de WordPress (`digitalisimo-ia/menus`; pedido del dueño del 2026-12-04: que
 * pueda hacer todo y pregunte antes en llano). Sin WordPress y con el modelo simulado:
 *   M1  se ofrece al modelo y al MCP del sitio, anotada como destructiva (puede borrar un menú), y su guía va en la
 *       descripción, no en las instrucciones del Asistente;
 *   M2  list sólo lee (sin tarjeta): menús anidados, lugares del tema y la cabecera del constructor sin menú, en llano;
 *   M3  crear un menú y ponerlo en un lugar del tema: tarjeta en llano, nada antes de «Sí», deshacer lo borra;
 *   M4  agregar una página, una categoría y un enlace por su título, debajo de otro y en su lugar; un título que
 *       coincide con varios no cambia nada y pide cuál; lo que ya está no se repite;
 *   M5  renombrar, quitar (lo de debajo sube un nivel; la página no se borra) y mover; al guardar un elemento se mandan
 *       todos sus datos (WordPress deja en blanco los que faltan);
 *   M6  borrar el menú: «cambio importante» con casilla; deshacer lo vuelve a armar con sus elementos, anidados, y su
 *       lugar del tema;
 *   M7  sin permiso (edit_theme_options): ni tarjeta ni cambio; no deshace si alguien cambió el menú después;
 *   M8  la cabecera del constructor que sí muestra un menú lo dice;
 *   M9  (revisión crítica) el deshacer tampoco pisa un cambio posterior del destino, las clases, la descripción, el
 *       atributo de título o el XFN de un elemento;
 *   M10 renombrar el menú conserva su dirección interna (la cabecera del constructor lo sigue encontrando) y no promete
 *       «no cambia»; nombres y textos con barra o comillas llegan enteros (wp_slash);
 *   M11 deshacer un borrado aunque alguien reasignó su lugar: lo vuelve a crear, con su dirección, re-apunta los widgets
 *       «Menú de navegación» y dice en llano qué lugar no se le devuelve;
 *   M12 la copia para deshacer se guarda ANTES de borrar: si el borrado se corta a la mitad, se puede deshacer.
 * Falla con el código de main f1680232 (IA Tools 1.0.93). Uso: php tests/ia-assistant-menus.php
 */
$tool = 'menus';
require __DIR__ . '/ia-assistant-agent/cambios.php';

/* ---------------- Menús de WordPress mínimos ---------------- */
$GLOBALS['users'][1]['caps'][] = 'edit_theme_options';
$GLOBALS['users'][4]          = array( 'name' => 'Pepe Editor', 'caps' => array( 'edit_posts', 'read' ) );
$GLOBALS['menus_nav']         = array();
$GLOBALS['theme_mods']        = array();
$GLOBALS['locations']         = array( 'primary' => 'Menú principal', 'footer' => 'Menú del pie' );
$GLOBALS['terms']             = array();
/** Los elementos de cada menú, armados de las entradas `nav_menu_item` como lo hace WordPress. */
class Fake_Menu_Items implements ArrayAccess {
	#[\ReturnTypeWillChange]
	public function offsetExists( $menu ) { return true; }
	#[\ReturnTypeWillChange]
	public function offsetGet( $menu ) {
		$out = array();
		foreach ( $GLOBALS['posts'] as $p ) {
			if ( 'nav_menu_item' !== $p->post_type || (int) $p->menu_id !== (int) $menu ) continue;
			$item        = clone $p;
			$item->db_id = $p->ID;
			$item->title = '' !== $p->post_title ? $p->post_title : ( 'taxonomy' === $p->type ? ( $GLOBALS['terms'][ $p->object_id ]->name ?? '' ) : ( 'custom' === $p->type ? '' : get_the_title( $p->object_id ) ) );
			$out[]       = $item;
		}
		usort( $out, function ( $a, $b ) { return $a->menu_order - $b->menu_order; } );
		return $out;
	}
	#[\ReturnTypeWillChange]
	public function offsetSet( $k, $v ) {}
	#[\ReturnTypeWillChange]
	public function offsetUnset( $k ) {}
}
$GLOBALS['menu_items'] = new Fake_Menu_Items();
function get_registered_nav_menus() { return $GLOBALS['locations']; }
function get_theme_mod( $k, $d = false ) { return $GLOBALS['theme_mods'][ $k ] ?? $d; }
function set_theme_mod( $k, $v ) { $GLOBALS['theme_mods'][ $k ] = $v; $GLOBALS['theme_mod_writes'][] = $k; return true; }
function get_nav_menu_locations() { return (array) get_theme_mod( 'nav_menu_locations', array() ); }
function wp_get_nav_menu_object( $id ) { foreach ( $GLOBALS['menus_nav'] as $m ) if ( (int) $m->term_id === (int) $id ) return $m; return false; }
function wp_create_nav_menu( $name ) {
	$name = wp_unslash( $name ); // Como wp_insert_term(): llega con barras.
	foreach ( $GLOBALS['menus_nav'] as $m ) if ( $m->name === $name ) return new WP_Error( 'menu_exists', 'Ya existe.' );
	$id = $GLOBALS['next_id']++;
	$GLOBALS['menus_nav'][] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => sanitize_title( remove_accents( $name ) ), 'count' => 0 );
	return $id;
}
// Como WordPress: quita las barras y recalcula la dirección (slug) del nombre nuevo.
function wp_update_nav_menu_object( $id, $data ) { foreach ( $GLOBALS['menus_nav'] as $m ) if ( (int) $m->term_id === (int) $id ) { $m->name = wp_unslash( $data['menu-name'] ); $m->slug = sanitize_title( remove_accents( $m->name ) ); $m->description = wp_unslash( $data['description'] ?? '' ); return $id; } return new WP_Error( 'x', 'no' ); }
function wp_update_term( $id, $tax, $args ) { foreach ( $GLOBALS['menus_nav'] as $m ) if ( (int) $m->term_id === (int) $id ) { if ( isset( $args['slug'] ) ) $m->slug = $args['slug']; return array( 'term_id' => $id ); } return new WP_Error( 'x', 'no' ); }
function wp_delete_nav_menu( $id ) {
	$GLOBALS['undo_copy_at_delete'] = get_option( Digitalisimo_AI_Menus::CHANGES );
	$GLOBALS['menus_nav'] = array_values( array_filter( $GLOBALS['menus_nav'], function ( $m ) use ( $id ) { return (int) $m->term_id !== (int) $id; } ) );
	foreach ( $GLOBALS['posts'] as $pid => $p ) if ( 'nav_menu_item' === $p->post_type && (int) $p->menu_id === (int) $id ) unset( $GLOBALS['posts'][ $pid ] );
	$locs = get_nav_menu_locations();
	foreach ( $locs as $k => $v ) if ( (int) $v === (int) $id ) unset( $locs[ $k ] );
	$GLOBALS['theme_mods']['nav_menu_locations'] = $locs;
	return empty( $GLOBALS['delete_fails'] ) ? true : new WP_Error( 'db', 'Se cortó a la mitad.' );
}
// Como WordPress: lo que no se manda queda en blanco.
function wp_update_nav_menu_item( $menu, $id, $a ) {
	$a = wp_unslash( $a );
	$GLOBALS['item_writes'][] = array( $id, $a );
	$id = $id ? $id : $GLOBALS['next_id']++;
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => 'nav_menu_item', 'post_status' => $a['menu-item-status'] ?? '', 'menu_id' => (int) $menu, 'menu_item_parent' => (string) ( $a['menu-item-parent-id'] ?? 0 ), 'menu_order' => (int) ( $a['menu-item-position'] ?? 0 ), 'type' => $a['menu-item-type'] ?? 'custom', 'object' => $a['menu-item-object'] ?? '', 'object_id' => (int) ( $a['menu-item-object-id'] ?? 0 ), 'post_title' => $a['menu-item-title'] ?? '', 'url' => $a['menu-item-url'] ?? '', 'description' => $a['menu-item-description'] ?? '', 'attr_title' => $a['menu-item-attr-title'] ?? '', 'target' => $a['menu-item-target'] ?? '', 'classes' => array_filter( explode( ' ', (string) ( $a['menu-item-classes'] ?? '' ) ) ), 'xfn' => $a['menu-item-xfn'] ?? '', 'post_modified_gmt' => current_time( 'mysql', true ) ) );
	return $id;
}
function get_terms( $args = array() ) { return array_values( array_filter( $GLOBALS['terms'], function ( $t ) use ( $args ) { return $t->taxonomy === ( $args['taxonomy'] ?? $t->taxonomy ) && ( ! isset( $args['search'] ) || false !== mb_stripos( $t->name, $args['search'] ) ); } ) ); }
function get_term( $id, $tax = '' ) { return $GLOBALS['terms'][ (int) $id ] ?? null; }
function make_term( $name, $tax ) { $id = $GLOBALS['next_id']++; $GLOBALS['terms'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'taxonomy' => $tax ); return $id; }
function menu_named( $name ) { foreach ( $GLOBALS['menus_nav'] as $m ) if ( $m->name === $name ) return $m; return null; }
/** Los elementos de un menú como «texto>padre», en orden. */
function menu_shape( $menu ) {
	$items = $GLOBALS['menu_items'][ $menu->term_id ];
	$by    = array();
	foreach ( $items as $i ) $by[ $i->ID ] = $i->title;
	return array_map( function ( $i ) use ( $by ) { return $i->title . ( $i->menu_item_parent ? '>' . ( $by[ (int) $i->menu_item_parent ] ?? '?' ) : '' ); }, $items );
}
function menu_item( $menu, $title ) { foreach ( $GLOBALS['menu_items'][ $menu->term_id ] as $i ) if ( $i->title === $title ) return $i; return null; }

// El sitio: páginas, una categoría, un menú «Principal» en el lugar principal y una cabecera del constructor sin menú.
$inicio    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio' ) );
$servicios = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicios' ) );
$contacto  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto' ) );
$plomeria  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Plomería' ) );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Precios' ) );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Precios' ) );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Borrador secreto' ) );
$noticias  = make_term( 'Noticias', 'category' );
$principal = wp_create_nav_menu( 'Principal' );
$m_inicio  = wp_update_nav_menu_item( $principal, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $inicio, 'menu-item-position' => 1, 'menu-item-status' => 'publish', 'menu-item-classes' => 'boton-destacado', 'menu-item-target' => '_blank' ) );
$m_serv    = wp_update_nav_menu_item( $principal, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $servicios, 'menu-item-position' => 2, 'menu-item-status' => 'publish' ) );
$m_plom    = wp_update_nav_menu_item( $principal, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $plomeria, 'menu-item-parent-id' => $m_serv, 'menu-item-position' => 3, 'menu-item-status' => 'publish' ) );
set_theme_mod( 'nav_menu_locations', array( 'primary' => $principal ) );
$header = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Cabecera' ) );
update_post_meta( $header, '_elementor_template_type', 'header' );
update_post_meta( $header, '_elementor_conditions', array( 'include/general' ) );
update_post_meta( $header, '_elementor_data', wp_json_encode( array( array( 'elType' => 'container', 'elements' => array( array( 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Llámanos' ) ) ) ) ) ) );
Digitalisimo_AI_Assistant_Ability::register();
$P    = wp_get_nav_menu_object( $principal );
$NAME = 'digitalisimo-ia-menus';

/* ---------------- M1: se ofrece, anotada, con su guía en la descripción ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/menus'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/menus'] ), 'M1: la herramienta de menús está en el catálogo y se le ofrece al modelo' );
$ab = wp_get_ability( 'digitalisimo-ia/menus' );
check( $ab && true === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && false === ( $ab->get_meta()['annotations']['readonly'] ?? null ), 'M1: anotada como destructiva (puede borrar un menú)' );
check( $ab && false !== stripos( $ab->get_description(), 'pregunta cuál' ) && false !== stripos( $ab->get_description(), 'constructor' ), 'M1: la guía (preguntar cuál, la cabecera del constructor) va en la descripción' );
check( false === strpos( Digitalisimo_AI_Assistant::system_prompt(), 'digitalisimo-ia/menus' ), 'M1: y no en las instrucciones del Asistente (están en su tope)' );
check( in_array( 'digitalisimo-ia/menus', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'M1: el servidor MCP del sitio la ofrece' );

/* ---------------- M2: list sólo lee ---------------- */
$GLOBALS['executed'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'list' ), '¿qué menús tengo?' );
$data = t_sent();
check( ! t_of( $ev, 'confirm' ) && 'ok' === ( $data['estado'] ?? '' ), 'M2: list corre sin tarjeta: ' . t_json( $data ) );
$m = $data['datos']['menus'][0] ?? array();
check( 'Principal' === ( $m['nombre'] ?? '' ) && array( 'Menú principal' ) === ( $m['se_ve_en'] ?? null ) && 'Servicios' === ( $m['elementos'][1]['texto'] ?? '' ) && 'Plomería' === ( $m['elementos'][1]['debajo'][0]['texto'] ?? '' ) && 'la página «Contacto»' !== ( $m['elementos'][0]['lleva_a'] ?? '' ), 'M2: el menú con sus elementos anidados y dónde se ve: ' . t_json( $m ) );
check( false !== strpos( (string) ( $data['datos']['cabecera'] ?? '' ), 'no usa ningún menú de WordPress' ), 'M2: dice en llano que la cabecera del constructor no usa un menú: ' . t_json( $data['datos']['cabecera'] ?? '' ) );
check( 2 === count( $data['datos']['lugares_del_tema'] ?? array() ) && '' === ( $data['datos']['lugares_del_tema'][1]['menu'] ?? 'x' ), 'M2: los lugares del tema, con el que está libre' );

/* ---------------- M3: crear y poner en un lugar del tema; deshacer lo borra ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'create', 'name' => 'Pie de página', 'location' => 'menú del pie' ), 'crea un menú para el pie' );
$card = t_card( $ev );
$cid  = $ev[0]['id'];
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'M3: crear va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ) );
check( 0 === strpos( (string) $card['text'], 'Voy a crear el menú «Pie de página», vacío por ahora, y ponerlo en «Menú del pie» de tu tema.' ) && t_plain( $card['text'] ), 'M3: la tarjeta en llano: ' . $card['text'] );
check( false !== strpos( (string) $card['text'], 'no usa menús de WordPress' ), 'M3: y avisa que con la cabecera del constructor el lugar puede no verse arriba' );
check( ! menu_named( 'Pie de página' ), 'M3: antes de «Sí» no se crea nada' );
$step = t_yes( $ev );
$pie  = menu_named( 'Pie de página' );
check( 'ok' === ( $step['status'] ?? '' ) && $pie && (int) $pie->term_id === (int) ( get_nav_menu_locations()['footer'] ?? 0 ), 'M3: al confirmar, el menú existe y está en el pie: ' . t_json( $step ) );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'mejor no', $cid );
$card   = t_card( $ev );
check( $card && 'Voy a borrar el menú «Pie de página», que creé en ese cambio.' === $card['text'], 'M3: deshacer lo dice en llano: ' . t_json( $card ) );
t_yes( $ev );
check( ! menu_named( 'Pie de página' ) && ! isset( get_nav_menu_locations()['footer'] ), 'M3: deshecho, el menú ya no existe y el pie queda sin menú' );

/* ---------------- M4: agregar por título ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'principal', 'type' => 'page', 'title' => 'contacto', 'position' => 2 ), 'agrega contacto al menú, segundo' );
$card = t_card( $ev );
check( $card && 'Voy a agregar al menú «Principal» la página «Contacto», después de «Inicio». Ese menú se ve en tu sitio: el cambio se verá enseguida.' === $card['text'], 'M4: la tarjeta dice qué y dónde, en llano: ' . ( $card['text'] ?? t_json( $ev ) ) );
check( $card && t_plain( $card['text'] ) && 'write' === $card['kind'], 'M4: sin números ni palabras técnicas' );
check( array( 'Inicio', 'Servicios', 'Plomería>Servicios' ) === menu_shape( $P ), 'M4: antes de «Sí» el menú sigue igual' );
t_yes( $ev );
check( array( 'Inicio', 'Contacto', 'Servicios', 'Plomería>Servicios' ) === menu_shape( $P ), 'M4: la página quedó segunda: ' . t_json( menu_shape( $P ) ) );
check( 'boton-destacado' === implode( ' ', menu_item( $P, 'Inicio' )->classes ) && '_blank' === menu_item( $P, 'Inicio' )->target, 'M4: al reordenar, «Inicio» conserva su estilo y que abre en otra pestaña (se mandan todos sus datos)' );
$add_change = t_sent()['datos']['change_id'] ?? '';
// Debajo de otro, una categoría; y un enlace.
$ev   = t_ask( $NAME, array( 'action' => 'add', 'type' => 'category', 'title' => 'noticias', 'parent' => 'servicios', 'position' => 1 ), 'pon noticias dentro de servicios, primero' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a agregar al menú «Principal» la categoría «Noticias», debajo de «Servicios», al principio.' ), 'M4: una categoría debajo de otro elemento (con un solo menú no hace falta decir cuál): ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( array( 'Inicio', 'Contacto', 'Servicios', 'Noticias>Servicios', 'Plomería>Servicios' ) === menu_shape( $P ), 'M4: quedó debajo de Servicios, primero: ' . t_json( menu_shape( $P ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Principal', 'type' => 'link', 'title' => 'Promociones', 'url' => 'https://ejemplo.test/promociones' ), 'agrega un enlace a promociones' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a agregar al menú «Principal» un enlace a https://ejemplo.test/promociones con el texto «Promociones», al final.' ), 'M4: un enlace: ' . ( $card['text'] ?? '' ) );
check( $card && preg_grep( '/otros sitios/', (array) $card['warnings'] ), 'M4: y avisa que lleva a otro sitio: ' . t_json( $card['warnings'] ?? array() ) );
t_yes( $ev );
check( 'https://ejemplo.test/promociones' === menu_item( $P, 'Promociones' )->url, 'M4: el enlace quedó con su dirección' );
// Ambiguo, borrador y repetido: sin tarjeta y sin cambio.
$GLOBALS['executed'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'add', 'type' => 'page', 'title' => 'Servi' ), 'agrega servi' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'ya está en el menú' ), 'M4: lo que ya está en el menú no se repite: ' . t_json( t_of( $ev, 'tool' ) ) );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Precios de mayoreo' ) );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Precios al público' ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'type' => 'page', 'title' => 'precios al' ), 'agrega precios' );
check( null !== t_card( $ev ), 'M4: un título parcial que coincide con una sola página sí: ' . t_json( t_of( $ev, 'tool' ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'type' => 'page', 'title' => 'precios de' ), 'agrega precios' );
check( null !== t_card( $ev ), 'M4: otra parcial única' );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Precios' ) );
$ev     = t_ask( $NAME, array( 'action' => 'add', 'type' => 'page', 'title' => 'Precios' ), 'agrega precios' );
$detail = (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' );
check( ! t_card( $ev ) && false !== strpos( $detail, 'cuál' ) && array() === array_filter( $GLOBALS['executed'], function ( $e ) { return 'digitalisimo-ia/menus' === $e[0]; } ), 'M4: dos páginas con el mismo título: no cambia nada y pide cuál: ' . $detail );
$ev = t_ask( $NAME, array( 'action' => 'add', 'type' => 'page', 'title' => 'Borrador secreto' ), 'agrega el borrador' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'No encontré' ), 'M4: una página sin publicar no se agrega' );

/* ---------------- M5: renombrar, quitar y mover ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'rename', 'item' => 'contacto', 'name' => 'Escríbenos' ), 'cambia contacto por escríbenos' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a cambiar el texto «Contacto» del menú «Principal» por «Escríbenos».' ) && t_plain( $card['text'] ), 'M5: renombrar en llano: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( in_array( 'Escríbenos', menu_shape( $P ), true ) && 'Contacto' === get_the_title( $contacto ), 'M5: el menú dice «Escríbenos»; la página sigue llamándose igual' );
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'item' => 'Servicios' ), 'quita servicios' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Voy a quitar «Servicios» del menú «Principal». Lo que estaba debajo («Noticias» y «Plomería») sube un nivel. La página no se borra' ) && 'write' === $card['kind'], 'M5: quitar en llano: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( array( 'Inicio', 'Escríbenos', 'Noticias', 'Plomería', 'Promociones' ) === array_slice( menu_shape( $P ), 0, 5 ) && get_post( $servicios ), 'M5: se quitó y lo de debajo subió a su lugar: ' . t_json( menu_shape( $P ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'move', 'item' => 'Promociones', 'parent' => 'Plomería' ), 'pon promociones debajo de plomería' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a mover «Promociones» en el menú «Principal», debajo de «Plomería».' ), 'M5: mover debajo de otro: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( in_array( 'Promociones>Plomería', menu_shape( $P ), true ), 'M5: quedó debajo: ' . t_json( menu_shape( $P ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'move', 'item' => 'Promociones', 'top_level' => true, 'position' => 1 ), 'promociones primero' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a mover «Promociones» en el menú «Principal», al primer nivel, al principio.' ), 'M5: al primer nivel, primero: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( 'Promociones' === menu_shape( $P )[0], 'M5: quedó primero' );
$ev = t_ask( $NAME, array( 'action' => 'move', 'item' => 'Plomería', 'parent' => 'Plomería' ), 'mueve plomería dentro de sí' );
check( ! t_card( $ev ), 'M5: no se puede poner algo debajo de sí mismo' );

/* ---------------- M7: deshacer no pisa; sin permiso ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $add_change ), 'deshaz cuando agregaste contacto' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió el menú' ), 'M7: no deshace si el menú cambió después: ' . t_json( t_of( $ev, 'tool' ) ) );
$GLOBALS['user'] = 4;
$GLOBALS['executed'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'item' => 'Inicio' ), 'quita inicio' );
$tool = t_of( $ev, 'tool' );
check( ! t_card( $ev ) && 'denied' === ( $tool[0]['message']['status'] ?? '' ) && 'permiso' === ( t_sent()['motivo'] ?? '' ) && array() === $GLOBALS['executed'], 'M7: sin edit_theme_options, ni tarjeta ni cambio: ' . t_json( $tool ) );
$GLOBALS['user'] = 1;

/* ---------------- M6: borrar el menú y deshacer ---------------- */
$shape = menu_shape( $P );
$ev    = t_ask( $NAME, array( 'action' => 'delete', 'menu' => 'Principal' ), 'borra el menú principal' );
$card  = t_card( $ev );
$cid   = $ev[0]['id'];
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && 'Sí, quiero borrar este menú.' === $card['ack_label'], 'M6: borrar es un cambio importante, con casilla: ' . t_json( $card ) );
check( 0 === strpos( (string) $card['text'], 'Voy a borrar el menú «Principal» con cinco enlaces. Hoy se ve en «Menú principal» de tu tema: ese lugar se quedará sin menú. Las páginas no se borran.' ) && t_plain( $card['text'] ) && true === $card['undo'], 'M6: dice cuántos enlaces y dónde se ve, en llano: ' . $card['text'] );
check( menu_named( 'Principal' ), 'M6: antes de «Sí» no se borra' );
t_yes( $ev );
check( ! menu_named( 'Principal' ) && ! get_nav_menu_locations(), 'M6: borrado, y el lugar quedó sin menú' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz el borrado', $cid );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a volver a crear el menú «Principal» con sus cinco enlaces, como estaba antes de borrarlo, y ponerlo otra vez en «Menú principal» de tu tema.' ) && 'write' === $card['kind'], 'M6: deshacer el borrado, en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
$again = menu_named( 'Principal' );
check( $again && $shape === menu_shape( $again ), 'M6: el menú volvió con sus elementos, en orden y anidados: ' . t_json( $again ? menu_shape( $again ) : null ) );
check( $again && (int) $again->term_id === (int) ( get_nav_menu_locations()['primary'] ?? 0 ), 'M6: y otra vez en su lugar del tema' );
check( $again && 'boton-destacado' === implode( ' ', menu_item( $again, 'Inicio' )->classes ), 'M6: con los datos de cada elemento' );

/* ---------------- M8: la cabecera del constructor que sí muestra un menú ---------------- */
update_post_meta( $header, '_elementor_data', wp_json_encode( array( array( 'elType' => 'widget', 'widgetType' => 'digitalisimo-nav-menu', 'settings' => array( 'menu' => 'principal' ) ) ) ) );
t_ask( $NAME, array( 'action' => 'list' ), 'menús' );
check( false !== strpos( (string) ( t_sent()['datos']['cabecera'] ?? '' ), 'muestra el menú «Principal»' ), 'M8: la cabecera del constructor que muestra un menú lo dice: ' . t_json( t_sent()['datos']['cabecera'] ?? '' ) );

/* ---------------- M9: el deshacer no pisa otros datos del elemento ---------------- */
foreach ( array( 'target' => '_blank', 'classes' => array( 'resaltado' ), 'description' => 'Escríbenos hoy', 'attr_title' => 'Contacto directo', 'xfn' => 'nofollow' ) as $field => $value ) {
	$ev     = t_ask( $NAME, array( 'action' => 'move', 'item' => 'Escríbenos', 'position' => 1 ), 'escríbenos primero' );
	t_yes( $ev );
	$item   = menu_item( $again, 'Escríbenos' );
	$keep   = $GLOBALS['posts'][ $item->ID ]->$field;
	$GLOBALS['posts'][ $item->ID ]->$field = $value; // Alguien lo cambió en Apariencia, Menús.
	$ev     = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz lo último' );
	check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió el menú' ), "M9: no deshace si alguien cambió «{$field}» del elemento después: " . t_json( t_of( $ev, 'tool' ) ) );
	$GLOBALS['posts'][ $item->ID ]->$field = $keep;
	$ev = t_ask( $NAME, array( 'action' => 'move', 'item' => 'Escríbenos', 'position' => 3 ), 'regrésalo' );
	t_yes( $ev );
}

/* ---------------- M10: renombrar conserva la dirección; barras y comillas enteras ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'rename', 'menu' => 'Principal', 'name' => 'Menú de arriba' ), 'llama al menú «Menú de arriba»' );
$card = t_card( $ev );
check( $card && false === strpos( $card['text'], 'no cambia' ) && 0 === strpos( $card['text'], 'Voy a cambiar el nombre del menú «Principal» a «Menú de arriba». Sus enlaces siguen iguales y se sigue viendo donde está hoy, también en la cabecera.' ), 'M10: la tarjeta no promete «no cambia»: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
$again = menu_named( 'Menú de arriba' );
check( $again && 'principal' === $again->slug, 'M10: al renombrar conserva su dirección interna: ' . t_json( $again ) );
t_ask( $NAME, array( 'action' => 'list' ), 'menús' );
check( false !== strpos( (string) ( t_sent()['datos']['cabecera'] ?? '' ), 'muestra el menú «Menú de arriba»' ), 'M10: la cabecera del constructor lo sigue encontrando' );
$odd = 'Ofertas \ "Hoy" y mañana';
$ev  = t_ask( $NAME, array( 'action' => 'add', 'type' => 'link', 'title' => $odd, 'url' => 'https://ejemplo.test/ofertas' ), 'agrega ofertas' );
t_yes( $ev );
check( null !== menu_item( $again, $odd ), 'M10: un texto con barra y comillas llega entero: ' . t_json( menu_shape( $again ) ) );
$ev = t_ask( $NAME, array( 'action' => 'create', 'name' => 'Pie A\B' ), 'crea el menú Pie A\B' );
t_yes( $ev );
check( null !== menu_named( 'Pie A\B' ), 'M10: un nombre de menú con barra llega entero' );

/* ---------------- M11: deshacer un borrado con su lugar reasignado ---------------- */
$old = (int) $again->term_id;
$GLOBALS['options']['widget_nav_menu'] = array( 3 => array( 'title' => 'Navega', 'nav_menu' => $old ), 4 => array( 'title' => 'Otro', 'nav_menu' => 999 ), '_multiwidget' => 1 );
$shape = menu_shape( $again );
$ev    = t_ask( $NAME, array( 'action' => 'delete', 'menu' => 'Menú de arriba' ), 'bórralo' );
$cid   = $ev[0]['id'];
t_yes( $ev );
$otro = wp_create_nav_menu( 'Temporal' );
set_theme_mod( 'nav_menu_locations', array( 'primary' => $otro ) ); // Alguien puso otro menú en su lugar.
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo', $cid );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Voy a volver a crear el menú «Menú de arriba»' ) && false !== strpos( $card['text'], 'No le devuelvo «Menú principal» de tu tema (ahora muestra el menú «Temporal»)' ), 'M11: el deshacer no se niega y dice qué lugar no se le devuelve: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
$back = menu_named( 'Menú de arriba' );
check( $back && $shape === menu_shape( $back ) && 'principal' === $back->slug, 'M11: volvió con sus elementos y su dirección de antes: ' . t_json( $back ) );
check( $back && (int) $otro === (int) get_nav_menu_locations()['primary'], 'M11: el lugar sigue con el menú que alguien puso' );
check( $back && (int) $back->term_id === (int) $GLOBALS['options']['widget_nav_menu'][3]['nav_menu'] && 999 === $GLOBALS['options']['widget_nav_menu'][4]['nav_menu'], 'M11: el widget «Menú de navegación» apunta al menú vuelto a crear (los demás, igual)' );

/* ---------------- M12: la copia se guarda antes de borrar ---------------- */
$tmp = wp_get_nav_menu_object( $otro );
wp_update_nav_menu_item( $otro, 0, array( 'menu-item-type' => 'custom', 'menu-item-object' => 'custom', 'menu-item-title' => 'Blog', 'menu-item-url' => 'https://ejemplo.test/blog', 'menu-item-position' => 1, 'menu-item-status' => 'publish' ) );
$GLOBALS['delete_fails'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'menu' => 'Temporal' ), 'borra el temporal' );
$cid  = $ev[0]['id'];
$step = t_yes( $ev );
$copy = array_values( array_filter( (array) $GLOBALS['undo_copy_at_delete'], function ( $e ) use ( $otro ) { return 'delete' === $e['action'] && (int) $e['menu'] === (int) $otro; } ) );
check( 1 === count( $copy ) && 'Blog' === ( $copy[0]['before']['items'][0]['title'] ?? '' ), 'M12: cuando empieza a borrar, la copia ya está guardada: ' . t_json( $copy ) );
check( 'ok' !== ( $step['status'] ?? '' ), 'M12: el borrado cortado no se da por bueno: ' . t_json( $step ) );
$GLOBALS['delete_fails'] = false;
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo', $cid );
t_yes( $ev );
check( menu_named( 'Temporal' ) && array( 'Blog' ) === menu_shape( menu_named( 'Temporal' ) ), 'M12: y se puede deshacer' );

echo "OK ia-assistant-menus: {$checks} comprobaciones\n";
