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
 * Lo que faltaba de Apariencia, Menús (mandato del 2026-12-27: una limitación es un defecto), sin crecer el texto fijo:
 *   M13 options (sólo lee) dice qué se puede agregar en este sitio y qué ajustes hay; la descripción y el esquema no
 *       crecieron (viajan en cada petición);
 *   M14 edit cambia los ajustes de un elemento que ya está (otra pestaña, clases, texto al pasar el cursor, descripción,
 *       relación): la tarjeta sale de la diferencia real, sólo se guarda ese elemento y se lee lo guardado, no lo
 *       adornado por WordPress;
 *   M15 lo igual a lo de hoy no cuenta (todo igual: ni tarjeta ni cambio);
 *   M16 claves, ajustes y valores que no se conocen se rechazan diciendo lo que vale, sin escribir;
 *   M17 la dirección de un enlace suelto se cambia; la de una página, no (se dice cómo);
 *   M18 deshacer deja el elemento idéntico, o se niega si alguien lo cambió después;
 *   M19 «añadir páginas nuevas automáticamente» del menú: tarjeta, deshacer, y sigue al menú que se borra y se recrea;
 *   M20 se agregan tipos de contenido propios, etiquetas, taxonomías propias y la lista de todo un tipo, con ajustes;
 *   M21 un cambio que tocaría algo más que lo mostrado no se escribe;
 *   M22 si WordPress guarda otra cosa, se dice cómo quedó (ya escrito: nunca un «no se hizo») y se puede deshacer.
 * M1 a M12 fallan con el código de main f1680232 (IA Tools 1.0.93); M13 a M22, con el de 91306381.
 * Uso: php tests/ia-assistant-menus.php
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
			$item->title = '' !== $p->post_title ? $p->post_title : ( 'taxonomy' === $p->type ? ( $GLOBALS['terms'][ $p->object_id ]->name ?? '' ) : ( 'custom' === $p->type ? '' : ( 'post_type_archive' === $p->type ? ( $GLOBALS['nav_types'][ $p->object ]->labels->archives ?? '' ) : get_the_title( $p->object_id ) ) ) );
			// Como WordPress: la descripción y el texto al pasar el cursor se guardan tal cual (post_content y
			// post_excerpt) y al leerlos salen adornados (comillas curvas).
			$item->post_content = (string) $p->description;
			$item->post_excerpt = (string) $p->attr_title;
			$item->description  = str_replace( '"', '”', (string) $p->description );
			$item->attr_title   = str_replace( '"', '”', (string) $p->attr_title );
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
// Los tipos de contenido y las taxonomías que WordPress deja poner en un menú: los de siempre y los propios del sitio.
function t_type( $name, $singular, $plural, array $extra = array() ) { return (object) array_merge( array( 'name' => $name, 'label' => $plural, 'labels' => (object) array( 'name' => $plural, 'singular_name' => $singular, 'archives' => $plural ), 'show_in_nav_menus' => true, 'has_archive' => false ), $extra ); }
$GLOBALS['nav_types'] = array( 'post' => t_type( 'post', 'Entrada', 'Entradas' ), 'page' => t_type( 'page', 'Página', 'Páginas' ), 'product' => t_type( 'product', 'Producto', 'Productos', array( 'has_archive' => true ) ), 'proyecto' => t_type( 'proyecto', 'Proyecto', 'Proyectos', array( 'has_archive' => true, 'labels' => (object) array( 'name' => 'Proyectos', 'singular_name' => 'Proyecto', 'archives' => 'Todos los proyectos' ) ) ) );
$GLOBALS['nav_taxes'] = array( 'category' => t_type( 'category', 'Categoría', 'Categorías' ), 'post_tag' => t_type( 'post_tag', 'Etiqueta', 'Etiquetas' ), 'zona' => t_type( 'zona', 'Zona', 'Zonas' ) );
function get_post_types( $args = array(), $output = 'names' ) { $all = $GLOBALS['nav_types']; return 'objects' === $output ? $all : array_combine( array_keys( $all ), array_keys( $all ) ) + array( 'attachment' => 'attachment' ); }
function get_taxonomies( $args = array(), $output = 'names' ) { return 'objects' === $output ? $GLOBALS['nav_taxes'] : array_keys( $GLOBALS['nav_taxes'] ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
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
	if ( ! empty( $GLOBALS['mangle_classes'] ) ) $a['menu-item-classes'] = 'otra-cosa'; // Otro plugin que cambia lo que se guarda.
	$GLOBALS['item_writes'][] = array( $id, $a );
	$id = $id ? $id : $GLOBALS['next_id']++;
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => 'nav_menu_item', 'post_status' => $a['menu-item-status'] ?? '', 'menu_id' => (int) $menu, 'menu_item_parent' => (string) ( $a['menu-item-parent-id'] ?? 0 ), 'menu_order' => (int) ( $a['menu-item-position'] ?? 0 ), 'type' => $a['menu-item-type'] ?? 'custom', 'object' => $a['menu-item-object'] ?? '', 'object_id' => 'custom' === ( $a['menu-item-type'] ?? 'custom' ) ? $id : (int) ( $a['menu-item-object-id'] ?? 0 ) /* Como WordPress: un enlace suelto se apunta a sí mismo. */, 'post_title' => $a['menu-item-title'] ?? '', 'url' => $a['menu-item-url'] ?? '', 'description' => $a['menu-item-description'] ?? '', 'attr_title' => $a['menu-item-attr-title'] ?? '', 'target' => $a['menu-item-target'] ?? '', 'classes' => array_filter( explode( ' ', (string) ( $a['menu-item-classes'] ?? '' ) ) ), 'xfn' => $a['menu-item-xfn'] ?? '', 'post_modified_gmt' => current_time( 'mysql', true ) ) );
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

/* ================= Lo que faltaba de Apariencia, Menús ================= */
$M      = 'Digitalisimo_AI_Menus';
$detail = function ( array $ev ) { return (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ); };
$casa   = wp_insert_post( array( 'post_type' => 'proyecto', 'post_status' => 'publish', 'post_title' => 'Casa Roble' ) );
$ofertas = make_term( 'Ofertas', 'post_tag' );
$centro  = make_term( 'Centro', 'zona' );
$pie     = wp_create_nav_menu( 'Pie' );
$p_cont  = wp_update_nav_menu_item( $pie, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $contacto, 'menu-item-position' => 1, 'menu-item-status' => 'publish' ) );
$p_mapa  = wp_update_nav_menu_item( $pie, 0, array( 'menu-item-type' => 'custom', 'menu-item-object' => 'custom', 'menu-item-title' => 'Cómo llegar', 'menu-item-url' => 'https://ejemplo.test/mapa', 'menu-item-position' => 2, 'menu-item-status' => 'publish', 'menu-item-classes' => 'mapa' ) );
$PIE     = wp_get_nav_menu_object( $pie );
$row     = function ( $id ) { $p = $GLOBALS['posts'][ $id ]; return array( $p->type, $p->object, (int) $p->object_id, $p->post_title, $p->url, $p->target, implode( ' ', (array) $p->classes ), $p->description, $p->attr_title, $p->xfn, (string) $p->menu_item_parent ); };

/* ---------------- M13: options y el presupuesto ---------------- */
$def = $M::definition();
check( strlen( $def['description'] ) <= 953 && strlen( wp_json_encode( Digitalisimo_AI_Confirm::for_chat( $M::NAME, $def['input_schema'], '' )[0] ) ) <= 842, 'M13: la descripción y el esquema no crecieron (' . strlen( $def['description'] ) . ' y ' . strlen( wp_json_encode( Digitalisimo_AI_Confirm::for_chat( $M::NAME, $def['input_schema'], '' )[0] ) ) . ' caracteres; antes 953 y 842)' );
check( in_array( 'options', $M::READS, true ) && in_array( 'edit', $M::ACTIONS, true ) && false !== strpos( $def['description'], 'options' ) && false !== strpos( $def['description'], 'edit' ), 'M13: la descripción nombra options y edit' );
$ev   = t_ask( $NAME, array( 'action' => 'options' ), '¿qué le puedo poner al menú?' );
$opts = t_sent()['datos'] ?? array();
$can  = array_column( (array) ( $opts['se_puede_agregar'] ?? array() ), 'type' );
check( ! t_card( $ev ) && 'ok' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'M13: options sólo lee (sin tarjeta)' );
check( array( 'post', 'page', 'product', 'proyecto', 'category', 'post_tag', 'zona', 'archive', 'link' ) === $can, 'M13: dice qué se puede agregar en este sitio, también lo propio: ' . t_json( $can ) );
check( array( 'new_tab', 'classes', 'title_attr', 'description', 'rel' ) === array_keys( (array) ( $opts['ajustes_de_un_elemento'] ?? array() ) ) && array( 'auto_add' ) === array_keys( (array) ( $opts['ajustes_del_menu'] ?? array() ) ), 'M13: y los ajustes de un elemento y del menú: ' . t_json( $opts ) );

/* ---------------- M14: los ajustes de un elemento ---------------- */
$before = $row( $p_cont );
$mapa   = $row( $p_mapa );
$writes = count( $GLOBALS['item_writes'] );
$set    = array( 'new_tab' => true, 'classes' => 'destacado grande', 'title_attr' => 'Escríbenos hoy', 'description' => 'Te contestamos "pronto"', 'rel' => 'nofollow' );
$ev     = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => $set ), 'que contacto abra en otra pestaña y resáltalo' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'M14: cambiar los ajustes de un elemento va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a cambiar «Contacto» del menú «Pie»: se abrirá en otra pestaña, le pongo la clase de estilo «destacado grande», le pongo la descripción «Te contestamos "pronto"», le pongo el texto que sale al pasar el cursor «Escríbenos hoy» y le pongo la relación del enlace «nofollow».' === $card['text'] && t_plain( $card['text'] ), 'M14: la tarjeta, de la diferencia real y en llano: ' . ( $card['text'] ?? '' ) );
check( $before === $row( $p_cont ) && $writes === count( $GLOBALS['item_writes'] ), 'M14: antes de «Sí» no cambia nada' );
$done = t_yes( $ev );
$sent = t_sent();
check( 'ok' === ( $done['status'] ?? '' ) && array( 'post_type', 'page', $contacto, '', '', '_blank', 'destacado grande', 'Te contestamos "pronto"', 'Escríbenos hoy', 'nofollow', '0' ) === $row( $p_cont ), 'M14: quedó con sus ajustes y lo demás igual: ' . t_json( $row( $p_cont ) ) );
check( $writes + 1 === count( $GLOBALS['item_writes'] ) && $p_cont === end( $GLOBALS['item_writes'] )[0] && $mapa === $row( $p_mapa ), 'M14: sólo se guardó ese elemento' );
check( true === ( $sent['datos']['elemento']['abre_en_otra_pestana'] ?? null ) && 'Te contestamos "pronto"' === ( $sent['datos']['elemento']['descripcion'] ?? '' ) && ! isset( $sent['datos']['aviso'] ), 'M14: la respuesta dice cómo quedó, leído de lo guardado (no de lo que WordPress adorna al mostrar): ' . t_json( $sent['datos'] ?? null ) );
$cid14 = (string) ( $sent['datos']['change_id'] ?? '' );
t_ask( $NAME, array( 'action' => 'list' ), 'menús' );
$listed = array_values( array_filter( t_sent()['datos']['menus'], function ( $m ) { return 'Pie' === $m['nombre']; } ) )[0]['elementos'][0] ?? array();
check( true === ( $listed['abre_en_otra_pestana'] ?? null ) && 'destacado grande' === ( $listed['clases'] ?? '' ) && 'nofollow' === ( $listed['rel'] ?? '' ), 'M14: y list lo enseña: ' . t_json( $listed ) );

/* ---------------- M15: lo igual a lo de hoy no cuenta ---------------- */
$writes = count( $GLOBALS['item_writes'] );
$ev     = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => $set ), 'otra vez' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'ya está así' ) && $writes === count( $GLOBALS['item_writes'] ), 'M15: todo igual a lo de hoy: ni tarjeta ni cambio: ' . $detail( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'new_tab' => true, 'rel' => 'nofollow noopener' ) ), 'ponle noopener' );
$card = t_card( $ev );
check( $card && 'Voy a cambiar «Contacto» del menú «Pie»: cambio la relación del enlace de «nofollow» a «nofollow noopener».' === $card['text'], 'M15: de lo pedido, la tarjeta sólo nombra lo que de verdad cambia: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( 'nofollow noopener' === $GLOBALS['posts'][ $p_cont ]->xfn && '_blank' === $GLOBALS['posts'][ $p_cont ]->target && 'Escríbenos hoy' === $GLOBALS['posts'][ $p_cont ]->attr_title, 'M15: y lo demás sigue como estaba' );

/* ---------------- M16: lo que no se conoce se rechaza ---------------- */
$state  = array( $row( $p_cont ), $row( $p_mapa ) );
$writes = count( $GLOBALS['item_writes'] );
foreach ( array(
	'un ajuste que no existe'       => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'color' => 'rojo' ) ), 'Valen: new_tab, classes, title_attr, description, rel' ),
	'un valor que no es sí o no'    => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'new_tab' => 'si' ) ), 'va con true o false' ),
	'un texto que no es texto'      => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'classes' => array( 'a' ) ) ), 'va con un texto' ),
	'una clase que no es una clase' => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'classes' => 'gran!de' ) ), 'sólo letras, números y guiones' ),
	'un ajuste del menú en un elemento' => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'auto_add' => true ) ), 'No conozco el ajuste «auto_add» de un elemento' ),
	'un ajuste de elemento sin elemento' => array( array( 'action' => 'edit', 'menu' => 'Pie', 'settings' => array( 'new_tab' => true ) ), 'Valen: auto_add' ),
	'un dato que la herramienta no tiene' => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'colour' => 'red', 'settings' => array( 'new_tab' => false ) ), 'No conozco «colour»' ),
	'settings donde no va'          => array( array( 'action' => 'rename', 'menu' => 'Pie', 'item' => 'Contacto', 'name' => 'Llámanos', 'settings' => array( 'new_tab' => false ) ), 'settings sólo va con add' ),
	'edit con datos de otra acción' => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'name' => 'Llámanos', 'settings' => array( 'new_tab' => false ) ), 'El texto se cambia con rename' ),
	'edit sin nada que cambiar'     => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto' ), 'Falta qué cambiar' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0], 'cámbialo' );
	check( ! t_card( $ev ) && 'ok' !== ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $detail( $ev ), $case[1] ), 'M16: ' . $what . ' se rechaza diciendo lo que vale: ' . $detail( $ev ) );
}
check( $state === array( $row( $p_cont ), $row( $p_mapa ) ) && $writes === count( $GLOBALS['item_writes'] ), 'M16: y nada se escribió' );
$err = $M::plan( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'settings' => array( 'color' => 'rojo' ) ) );
check( is_wp_error( $err ) && Digitalisimo_AI_Assistant_Tools::not_applied( $err ), 'M16: para el Asistente es un «no se hizo» (' . ( is_wp_error( $err ) ? $err->get_error_code() : '' ) . ')' );

/* ---------------- M17: la dirección de un enlace suelto ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Cómo llegar', 'url' => 'https://ejemplo.test/ubicacion', 'settings' => array( 'classes' => '' ) ), 'cambia el enlace del mapa y quítale la clase' );
$card = t_card( $ev );
check( $card && 'Voy a cambiar «Cómo llegar» del menú «Pie»: su dirección cambia de https://ejemplo.test/mapa a https://ejemplo.test/ubicacion y le quito la clase de estilo («mapa»).' === $card['text'], 'M17: la tarjeta dice la dirección de antes y la nueva: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( 'https://ejemplo.test/ubicacion' === $GLOBALS['posts'][ $p_mapa ]->url && array() === array_values( (array) $GLOBALS['posts'][ $p_mapa ]->classes ) && 'Cómo llegar' === $GLOBALS['posts'][ $p_mapa ]->post_title, 'M17: el enlace quedó con su dirección nueva, sin la clase y con su texto' );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Contacto', 'url' => 'https://ejemplo.test/otra' ), 'que contacto lleve a otra' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'lleva a la página «Contacto»' ) && false !== strpos( $detail( $ev ), 'quítalo' ), 'M17: la dirección de una página no se cambia: se dice cómo hacerlo: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Cómo llegar', 'url' => 'javascript:alert(1)' ), 'ponle este enlace' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'no es válida' ) && 'https://ejemplo.test/ubicacion' === $GLOBALS['posts'][ $p_mapa ]->url, 'M17: una dirección con código no entra' );

/* ---------------- M18: deshacer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regresa lo del mapa' );
$card = t_card( $ev );
check( $card && 'Voy a dejar el menú «Pie» como estaba antes de mi cambio.' === $card['text'], 'M18: la tarjeta del deshacer: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( $mapa === $row( $p_mapa ), 'M18: deshacer deja el elemento idéntico (dirección y clase): ' . t_json( $row( $p_mapa ) ) );
$GLOBALS['posts'][ $p_cont ]->description = 'Alguien la cambió a mano';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid14 ), 'deshaz lo de contacto' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'alguien cambió el menú «Pie»' ) && 'Alguien la cambió a mano' === $GLOBALS['posts'][ $p_cont ]->description, 'M18: si alguien cambió el elemento después, no se deshace: ' . $detail( $ev ) );

/* ---------------- M19: páginas nuevas automáticamente ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'settings' => array( 'auto_add' => true ) ), 'que las páginas nuevas se agreguen solas al pie' );
$card = t_card( $ev );
check( $card && 'Voy a hacer que cada página nueva de primer nivel se agregue sola al menú «Pie».' === $card['text'] && true === $card['undo'] && t_plain( $card['text'] ), 'M19: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( ! isset( $GLOBALS['options']['nav_menu_options'] ), 'M19: antes de «Sí» no cambia nada' );
t_yes( $ev );
check( array( $pie ) === ( $GLOBALS['options']['nav_menu_options']['auto_add'] ?? null ), 'M19: quedó marcado, como la casilla de la pantalla de menús: ' . t_json( $GLOBALS['options']['nav_menu_options'] ?? null ) );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'settings' => array( 'auto_add' => true ) ), 'otra vez' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'ya se agregan solas' ), 'M19: si ya está así, ni tarjeta ni cambio: ' . $detail( $ev ) );
t_ask( $NAME, array( 'action' => 'list' ), 'menús' );
check( true === ( array_values( array_filter( t_sent()['datos']['menus'], function ( $m ) { return 'Pie' === $m['nombre']; } ) )[0]['paginas_nuevas_solas'] ?? null ), 'M19: list lo dice' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
$card = t_card( $ev );
check( $card && 'Voy a hacer que las páginas nuevas ya no se agreguen solas al menú «Pie», como antes.' === $card['text'], 'M19: la tarjeta del deshacer: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( array() === $GLOBALS['options']['nav_menu_options']['auto_add'], 'M19: deshacer lo deja como estaba' );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'settings' => array( 'auto_add' => true ) ), 'márcalo' );
t_yes( $ev );
$GLOBALS['options']['nav_menu_options']['auto_add'] = array();
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'alguien volvió a cambiar' ), 'M19: si alguien lo cambió después, no se deshace: ' . $detail( $ev ) );
$GLOBALS['options']['nav_menu_options']['auto_add'] = array( $pie );
$ev = t_ask( $NAME, array( 'action' => 'delete', 'menu' => 'Pie' ), 'borra el pie' );
t_yes( $ev );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
t_yes( $ev );
$PIE = menu_named( 'Pie' );
check( $PIE && (int) $PIE->term_id !== $pie && in_array( (int) $PIE->term_id, $GLOBALS['options']['nav_menu_options']['auto_add'], true ), 'M19: el menú borrado y vuelto a crear conserva su casilla' );
$pie = (int) $PIE->term_id;

/* ---------------- M20: tipos propios, etiquetas, taxonomías propias y la lista de un tipo ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'proyecto', 'title' => 'casa roble' ), 'agrega casa roble al pie' );
$card = t_card( $ev );
check( $card && 'Voy a agregar al menú «Pie» «Casa Roble» (Proyecto), al final.' === $card['text'], 'M20: un contenido de un tipo propio del sitio: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
$it = menu_item( $PIE, 'Casa Roble' );
check( $it && 'post_type' === $it->type && 'proyecto' === $it->object && $casa === (int) $it->object_id, 'M20: quedó apuntando a ese contenido' );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'etiqueta', 'title' => 'ofertas', 'settings' => array( 'new_tab' => true, 'description' => 'Lo de esta semana' ) ), 'agrega la etiqueta ofertas, en otra pestaña' );
$card = t_card( $ev );
check( $card && 'Voy a agregar al menú «Pie» la etiqueta «Ofertas», al final. Además, se abrirá en otra pestaña y le pongo la descripción «Lo de esta semana».' === $card['text'], 'M20: una etiqueta, con sus ajustes dichos en la tarjeta: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
$it = menu_item( $PIE, 'Ofertas' );
check( $it && 'taxonomy' === $it->type && 'post_tag' === $it->object && $ofertas === (int) $it->object_id && '_blank' === $it->target && 'Lo de esta semana' === $it->post_content, 'M20: quedó con sus ajustes' );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'Zonas', 'title' => 'Centro', 'position' => 1 ), 'agrega la zona centro, primero' );
$card = t_card( $ev );
check( $card && 'Voy a agregar al menú «Pie» «Centro» (Zona), al principio.' === $card['text'], 'M20: un término de una taxonomía propia, pedida como se llama en el escritorio: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'archive', 'title' => 'proyectos' ), 'agrega la lista de proyectos' );
$card = t_card( $ev );
check( $card && 'Voy a agregar al menú «Pie» la lista de «Proyectos», al final.' === $card['text'], 'M20: la lista de todo un tipo de contenido: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
$it = menu_item( $PIE, 'Todos los proyectos' );
check( $it && 'post_type_archive' === $it->type && 'proyecto' === $it->object && 0 === (int) $it->object_id && '' === $it->url, 'M20: quedó como la lista de ese tipo (WordPress pone su dirección)' );
$ev = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'archive', 'title' => 'proyectos' ), 'otra vez' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'La lista de «Proyectos» ya está en el menú «Pie»' ), 'M20: lo que ya está no se repite: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'archive', 'title' => 'páginas' ), 'la lista de páginas' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'ninguna lista de contenido' ), 'M20: un tipo sin lista propia lo dice: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'cosa', 'title' => 'Centro' ), 'agrega la cosa' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'se puede agregar (type): post, page, product, proyecto, category, post_tag, zona, archive, link' ), 'M20: un tipo que no existe se rechaza diciendo los que hay: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'page', 'title' => 'Servicios', 'url' => 'https://ejemplo.test/x' ), 'agrega servicios' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'sólo va con un enlace suelto' ), 'M20: una dirección con algo que no es un enlace suelto se rechaza: ' . $detail( $ev ) );
t_ask( $NAME, array( 'action' => 'list' ), 'menús' );
$goes = array_column( array_values( array_filter( t_sent()['datos']['menus'], function ( $m ) { return 'Pie' === $m['nombre']; } ) )[0]['elementos'], 'lleva_a' );
check( in_array( '«Centro» (Zona)', $goes, true ) && in_array( 'la etiqueta «Ofertas»', $goes, true ) && in_array( '«Casa Roble» (Proyecto)', $goes, true ) && in_array( 'la lista de «Proyectos»', $goes, true ), 'M20: list dice a dónde lleva cada uno, en llano: ' . t_json( $goes ) );

/* ---------------- M21: nada más que lo mostrado ---------------- */
$stray = new ReflectionMethod( $M, 'stray' );
$items = new ReflectionMethod( $M, 'items' );
if ( PHP_VERSION_ID < 80100 ) { $stray->setAccessible( true ); $items->setAccessible( true ); }
$now     = $items->invoke( null, $pie );
$desired = array_values( $now );
usort( $desired, function ( $a, $b ) { return $a['order'] - $b['order']; } );
$first   = (int) $desired[0]['id'];
$desired[0]['classes'] = 'nueva';
check( false === $stray->invoke( null, $now, $desired, $first, array( 'classes' ) ), 'M21: cambiar sólo ese dato de ese elemento pasa' );
check( true === $stray->invoke( null, $now, $desired, $first, array( 'target' ) ), 'M21: un dato que no se mostró no pasa' );
$desired[1]['description'] = 'Otra cosa que nadie pidió';
check( true === $stray->invoke( null, $now, $desired, $first, array( 'classes' ) ), 'M21: tocar otro elemento no pasa' );
$desired[1]['description'] = $now[ (int) $desired[1]['id'] ]['description'];
check( true === $stray->invoke( null, $now, array_reverse( $desired ), $first, array( 'classes' ) ), 'M21: otro orden no pasa' );

/* ---------------- M22: si WordPress guarda otra cosa, se dice ---------------- */
$GLOBALS['mangle_classes'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Casa Roble', 'settings' => array( 'classes' => 'obra' ) ), 'ponle la clase obra' );
$done = t_yes( $ev );
$sent = t_sent();
$GLOBALS['mangle_classes'] = false;
check( 'ok' === ( $done['status'] ?? '' ) && false !== strpos( (string) ( $sent['datos']['aviso'] ?? '' ), 'distinto de lo pedido' ) && 'otra-cosa' === ( $sent['datos']['elemento']['clases'] ?? '' ), 'M22: ya escrito, no es un «no se hizo»: dice cómo quedó de verdad: ' . t_json( $sent['datos'] ?? null ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
t_yes( $ev );
check( array() === array_values( (array) menu_item( $PIE, 'Casa Roble' )->classes ), 'M22: y se puede deshacer' );

/* ================= Revisión del 2026-12-28 ================= */
$msg  = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : t_json( $r ); };
$look = function () { return serialize( array( $GLOBALS['menus_nav'], array_filter( $GLOBALS['posts'], function ( $p ) { return 'nav_menu_item' === $p->post_type; } ), $GLOBALS['theme_mods'], $GLOBALS['options']['nav_menu_options'] ?? null ) ); };

/* ---------------- M23: el sello, en todas las acciones ---------------- */
$otro = wp_create_nav_menu( 'Otro' );
foreach ( array(
	'assign' => array( array( 'action' => 'assign', 'menu' => 'Otro', 'location' => 'footer' ), function () use ( $pie ) { $locs = get_nav_menu_locations(); $locs['footer'] = (int) ( $locs['footer'] ?? 0 ) === $pie ? 0 : $pie; set_theme_mod( 'nav_menu_locations', $locs ); } ),
	'add'    => array( array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'link', 'title' => 'Mapa', 'url' => 'https://ejemplo.test/mapa' ) ),
	'edit'   => array( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Centro', 'settings' => array( 'new_tab' => true ) ) ),
	'rename' => array( array( 'action' => 'rename', 'menu' => 'Pie', 'item' => 'Centro', 'name' => 'El centro' ) ),
	'move'   => array( array( 'action' => 'move', 'menu' => 'Pie', 'item' => 'Centro', 'position' => 3 ) ),
	'remove' => array( array( 'action' => 'remove', 'menu' => 'Pie', 'item' => 'Centro' ) ),
	'delete' => array( array( 'action' => 'delete', 'menu' => 'Pie' ) ),
) as $what => $case ) {
	$ev   = t_ask( $NAME, $case[0], 'hazlo' );
	$ok   = null !== t_card( $ev );
	foreach ( $GLOBALS['posts'] as $p ) { if ( 'nav_menu_item' === $p->post_type && $pie === (int) $p->menu_id ) { $p->attr_title = 'alguien ' . $what; break; } }
	if ( 'assign' === $what ) $case[1]();
	$was  = $look();
	$done = t_yes( $ev );
	check( $ok && 'ok' !== ( $done['status'] ?? '' ) && $was === $look() && false !== strpos( t_json( t_sent() ), 'la tarjeta' ), 'M23: ' . $what . ': si algo cambió después de la tarjeta, no se hace: ' . t_json( t_sent() ) . t_json( $done ) );
}
$held = Digitalisimo_AI_Assistant_Guard::lock( 'obj_' . substr( md5( 'menus|todos' ), 0, 16 ) );
$was  = $look();
$r    = $M::execute( array( 'action' => 'create', 'name' => 'Dos a la vez' ) );
Digitalisimo_AI_Assistant_Guard::unlock( $held );
check( is_wp_error( $r ) && 'digitalisimo_ia_menus_busy' === $r->get_error_code() && Digitalisimo_AI_Assistant_Tools::not_applied( $r ) && $was === $look(), 'M23: dos cambios a la vez no se pisan: ' . $msg( $r ) );

/* ---------------- M24: un deshacer a medias no cuenta como deshecho ---------------- */
$did = $M::execute( array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Casa Roble', 'settings' => array( 'new_tab' => true ) ) );
$GLOBALS['mangle_classes'] = true;
$r   = $M::execute( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
$GLOBALS['mangle_classes'] = false;
check( is_wp_error( $r ) && 'digitalisimo_ia_menus_undo_partial' === $r->get_error_code() && empty( $M::get( $did['change_id'] ?? '' )['undone'] ), 'M24: a medias, se dice y no se marca: ' . $msg( $r ) );
$r = $M::execute( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
check( is_array( $r ) && ! empty( $r['ok'] ) && '' === (string) menu_item( $PIE, 'Casa Roble' )->target && array() === array_values( (array) menu_item( $PIE, 'Casa Roble' )->classes ), 'M24: pedido otra vez, termina: ' . $msg( $r ) );
$did = $M::execute( array( 'action' => 'create', 'name' => 'Nuevo' ) );
$GLOBALS['options']['nav_menu_options'] = array( 'auto_add' => array( (int) end( $GLOBALS['menus_nav'] )->term_id ) );
$r = $M::execute( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
check( is_wp_error( $r ) && 'Nuevo' === end( $GLOBALS['menus_nav'] )->name, 'M24: un menú creado que alguien ya usó no se borra al deshacer: ' . $msg( $r ) );

/* ---------------- M25: un enlace suelto vuelto a crear tiene otro número (revisión del 2026-12-29) ---------------- */
$suelto = wp_create_nav_menu( 'Con WhatsApp' );
wp_update_nav_menu_item( $suelto, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $contacto, 'menu-item-position' => 1, 'menu-item-status' => 'publish' ) );
wp_update_nav_menu_item( $suelto, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'WhatsApp', 'menu-item-url' => 'https://wa.me/5210000000', 'menu-item-position' => 2, 'menu-item-status' => 'publish' ) );
$did = $M::execute( array( 'action' => 'remove', 'menu' => 'Con WhatsApp', 'item' => 'WhatsApp' ) );
$r   = $M::execute( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
check( is_array( $r ) && ! empty( $r['ok'] ) && 'https://wa.me/5210000000' === ( menu_item( menu_named( 'Con WhatsApp' ), 'WhatsApp' )->url ?? '' ), 'M25: quitar un enlace suelto se deshace: ' . $msg( $r ) );
$did = $M::execute( array( 'action' => 'delete', 'menu' => 'Con WhatsApp' ) );
check( null === menu_named( 'Con WhatsApp' ), 'M25: el menú se borra' );
$r = $M::execute( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
$m = menu_named( 'Con WhatsApp' );
check( is_array( $r ) && ! empty( $r['ok'] ) && $m && array( 'Contacto', 'WhatsApp' ) === menu_shape( $m ) && ! empty( $M::get( $did['change_id'] ?? '' )['undone'] ), 'M25: recuperar un menú con un enlace suelto lo deja como estaba: ' . $msg( $r ) );

/* ---------------- M26: lo que se ve tapado no se guarda (punto común de las herramientas que cambian algo) ---------------- */
$was = $look();
$ev  = t_ask( $NAME, array( 'action' => 'edit', 'menu' => 'Con WhatsApp', 'item' => 'WhatsApp', 'settings' => array( 'description' => 'Entrada. password: [clave oculta]' ) ), 'cámbialo' );
check( ! t_card( $ev ) && $was === $look() && false !== strpos( t_json( t_sent() ), 'la clave de verdad se pierde' ), 'M26: no hay ni tarjeta: ' . t_json( t_sent() ) );

echo "OK ia-assistant-menus: {$checks} comprobaciones\n";
