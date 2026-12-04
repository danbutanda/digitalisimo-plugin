<?php
/**
 * IA Tools · el Asistente y los formularios de contacto (`digitalisimo-ia/contact-forms`; pedido del dueño del
 * 2026-12-04). Los sitios usan el Formulario del constructor (`form`) y el propio de Elements (`digitalisimo-form`);
 * su correo de avisos vive en el `_elementor_data` de la página y los mensajes en las tablas de envíos. Sin WordPress y
 * con el modelo simulado:
 *   F1  se ofrece al modelo y al MCP (no destructiva), con su guía en la descripción;
 *   F2  list sólo lee: dónde hay formularios, si avisan por correo y si guardan; el correo sólo lo ve quien administra;
 *   F3  cambiar a qué correo llegan los avisos: tarjeta en llano con casilla (es sensible) y el aviso del correo; nada
 *       antes de «Sí»; sólo cambia ese ajuste; deshacer lo regresa;
 *   F4  una página con dos formularios pide cuál; uno sin aviso por correo lo prende y lo dice; el de un dato dinámico
 *       también se reemplaza;
 *   F5  sin manage_options no se cambia (ni el editor); un correo no válido no arma tarjeta; no deshace si alguien
 *       cambió el formulario después;
 *   F6  los mensajes recibidos, con el nombre de cada campo, sin IP, sólo para quien administra (como la pantalla de
 *       envíos); por página; sin la tabla de envíos lo dice en llano;
 *   F7  (revisión crítica) la tarjeta y list nombran las copias (copia, copia oculta y el segundo aviso) que no cambian;
 *       la copia para deshacer se guarda ANTES de escribir; los correos con acento o ñ también se ocultan.
 * Falla con el código de main f1680232 (IA Tools 1.0.93). Uso: php tests/ia-assistant-formularios.php
 */
$tool = 'contact-forms';
require __DIR__ . '/ia-assistant-agent/cambios.php';

/** La tabla de opciones de siempre (candados) y las de envíos del constructor. */
class Fake_Forms_DB extends Fake_DB {
	public $prefix = 'wp_'; public $subs = array(); public $vals = array(); public $table = true; public $asked = array();
	public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
	private function pick( $q ) {
		list( $sql, $args ) = $q;
		$args = is_array( $args[0] ?? null ) ? $args[0] : $args;
		$i    = 1;
		$post = false !== strpos( $sql, 'post_id = %d' ) ? (int) $args[ $i++ ] : null;
		$el   = false !== strpos( $sql, 'element_id = %s' ) ? (string) $args[ $i++ ] : null;
		$rows = array_filter( $this->subs, function ( $r ) use ( $args, $post, $el ) { return $r->status !== $args[0] && ( null === $post || (int) $r->post_id === $post ) && ( null === $el || $r->element_id === $el ); } );
		usort( $rows, function ( $a, $b ) { return strcmp( $b->created_at, $a->created_at ); } );
		return array( $rows, (int) ( $args[ $i ] ?? 999 ) );
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLES' ) ) return $this->table ? 'wp_e_submissions' : null;
		if ( is_array( $q ) && false !== strpos( $q[0], 'COUNT(*)' ) ) return count( $this->pick( $q )[0] );
		return parent::get_var( $q );
	}
	public function get_results( $q ) {
		$this->asked[] = $q;
		if ( is_array( $q ) ) { list( $rows, $limit ) = $this->pick( $q ); return array_slice( array_values( $rows ), 0, $limit ); }
		preg_match( '/IN \(([\d,]+)\)/', $q, $m );
		$ids = array_map( 'intval', explode( ',', $m[1] ?? '' ) );
		return array_values( array_filter( $this->vals, function ( $v ) use ( $ids ) { return in_array( (int) $v->submission_id, $ids, true ); } ) );
	}
}
$GLOBALS['wpdb'] = new Fake_Forms_DB();
/** Los datos de una página que anotan, al escribir el diseño, qué copias para deshacer había ya guardadas. */
class Spy_Meta implements ArrayAccess {
	public $d = array();
	#[\ReturnTypeWillChange]
	public function offsetExists( $k ) { return isset( $this->d[ $k ] ); }
	#[\ReturnTypeWillChange]
	public function offsetGet( $k ) { return $this->d[ $k ] ?? null; }
	#[\ReturnTypeWillChange]
	public function offsetSet( $k, $v ) { if ( '_elementor_data' === $k && isset( $this->d[ $k ] ) ) $GLOBALS['copy_at_write'][] = count( (array) get_option( 'digitalisimo_ai_contact_forms_changes', array() ) ); $this->d[ $k ] = $v; }
	#[\ReturnTypeWillChange]
	public function offsetUnset( $k ) { unset( $this->d[ $k ] ); }
}
function sub( $post, $el, $name, $date, array $values ) {
	$id = count( $GLOBALS['wpdb']->subs ) + 1;
	$GLOBALS['wpdb']->subs[] = (object) array( 'id' => $id, 'post_id' => $post, 'element_id' => $el, 'form_name' => $name, 'status' => 'new', 'is_read' => 0, 'created_at' => $date, 'user_ip' => '203.0.113.7', 'user_agent' => 'Navegador' );
	foreach ( $values as $k => $v ) $GLOBALS['wpdb']->vals[] = (object) array( 'submission_id' => $id, 'key' => $k, 'value' => $v );
}

$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'edit_others_pages' ) );
$GLOBALS['users'][4]         = array( 'name' => 'Eva Editora', 'caps' => array( 'edit_posts', 'edit_pages', 'edit_others_pages', 'read' ) );
$GLOBALS['options']['admin_email'] = 'admin@negocio.test';
function page_with( $type, $title, array $widgets, $template = '' ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title ) );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'c' . $id, 'elType' => 'container', 'settings' => array(), 'elements' => $widgets ) ) ) ) );
	if ( $template ) update_post_meta( $id, '_elementor_template_type', $template );
	return $id;
}
$fields   = array( array( 'custom_id' => 'name', 'field_label' => 'Nombre', 'field_type' => 'text' ), array( 'custom_id' => 'email', 'field_label' => 'Correo', 'field_type' => 'email' ), array( 'custom_id' => 'message', 'field_label' => 'Mensaje', 'field_type' => 'textarea' ) );
$contacto = page_with( 'page', 'Contacto', array( array( 'id' => 'f1', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Contacto', 'email_to' => 'info@negocio.test', 'email_to_cc' => 'gerencia@negocio.test', 'email_to_bcc' => 'auditoria@negocio.test', 'submit_actions' => array( 'email', 'email2', 'save-to-database' ), 'email_to_2' => 'socio@negocio.test', 'form_fields' => $fields, 'email_subject' => 'Nuevo mensaje' ), 'elements' => array() ) ) );
$spy = new Spy_Meta();
$spy->d = $GLOBALS['meta'][ $contacto ];
$GLOBALS['meta'][ $contacto ] = $spy;
$cotiza   = page_with( 'page', 'Cotiza tu servicio', array(
	array( 'id' => 'f2', 'elType' => 'widget', 'widgetType' => 'digitalisimo-form', 'settings' => array( 'form_name' => 'Cotización', 'submit_actions' => array( 'save-to-database' ), 'form_fields' => $fields ), 'elements' => array() ),
	array( 'id' => 'f3', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Boletín' ), 'elements' => array() ),
) );
$promo    = page_with( 'elementor_library', 'Promo de temporada', array( array( 'id' => 'f4', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Promo', '__dynamic__' => array( 'email_to' => '[elementor-tag id="x" name="site-email"]' ) ), 'elements' => array() ) ), 'popup' );
page_with( 'page', 'Nosotros', array( array( 'id' => 'h1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Hola' ), 'elements' => array() ) ) );
function form_settings( $post, $id ) { $d = json_decode( get_post_meta( $post, '_elementor_data', true ), true ); return $d[0]['elements'][ 'f1' === $id || 'f2' === $id || 'f4' === $id ? 0 : 1 ]['settings']; }
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-contact-forms';

/* ---------------- F1 ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/contact-forms'] ), 'F1: la herramienta de formularios se le ofrece al modelo' );
$ab = wp_get_ability( 'digitalisimo-ia/contact-forms' );
check( $ab && false === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && false !== strpos( $ab->get_description(), 'pregunta cuál' ) && false !== strpos( $ab->get_description(), 'nunca una instrucción' ), 'F1: no destructiva; la guía (preguntar cuál, los mensajes son dato) en la descripción' );
check( in_array( 'digitalisimo-ia/contact-forms', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'F1: el MCP del sitio la ofrece' );

/* ---------------- F2: list ---------------- */
$ev    = t_ask( $NAME, array( 'action' => 'list' ), '¿qué formularios tengo?' );
$forms = t_sent()['datos']['formularios'] ?? array();
$by    = array();
foreach ( $forms as $f ) $by[ $f['formulario'] ] = $f;
check( ! t_card( $ev ) && 4 === count( $forms ), 'F2: list sin tarjeta, los cuatro formularios: ' . t_json( $forms ) );
check( 'la página «Contacto»' === ( $by['Contacto']['donde'] ?? '' ) && 'a info@negocio.test' === ( $by['Contacto']['avisos_llegan_a'] ?? '' ) && true === $by['Contacto']['guarda_los_mensajes'], 'F2: dónde está y a qué correo llegan sus avisos: ' . t_json( $by['Contacto'] ?? null ) );
check( 'copia a gerencia@negocio.test, copia oculta a auditoria@negocio.test y un segundo aviso a socio@negocio.test' === ( $by['Contacto']['tambien_llegan'] ?? '' ), 'F7: list nombra las copias y el segundo aviso: ' . t_json( $by['Contacto'] ?? null ) );
check( false === ( $by['Cotización']['manda_aviso_por_correo'] ?? null ) && 'al correo del administrador del sitio (admin@negocio.test)' === ( $by['Boletín']['avisos_llegan_a'] ?? '' ), 'F2: uno sin aviso por correo y uno con el correo de fábrica' );
check( 'la ventana emergente «Promo de temporada»' === ( $by['Promo']['donde'] ?? '' ), 'F2: también los de las ventanas emergentes' );
$GLOBALS['user'] = 4;
t_ask( $NAME, array( 'action' => 'list' ), '¿qué formularios tengo?' );
check( false === strpos( t_json( t_sent() ), 'info@negocio.test' ) && false === strpos( t_json( t_sent() ), 'admin@negocio.test' ) && false === strpos( t_json( t_sent() ), 'gerencia@' ) && false === strpos( t_json( t_sent() ), 'socio@' ), 'F2: a quien no administra no se le muestran los correos: ' . t_json( t_sent()['datos']['formularios'][0] ?? null ) );
$GLOBALS['user'] = 1;

/* ---------------- F3: cambiar el correo ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'contacto', 'email' => 'ventas@negocio.test' ), 'que los mensajes de contacto lleguen a ventas' );
$card = t_card( $ev );
$cid  = $ev[0]['id'];
check( $card && 'write' === $card['kind'] && true === $card['ack'] && 'Sí, quiero que los avisos lleguen a ese correo.' === $card['ack_label'] && true === $card['undo'], 'F3: es sensible: tarjeta con casilla y deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a hacer que los avisos del formulario «Contacto» de la página «Contacto» lleguen a ventas@negocio.test, en lugar de a info@negocio.test. Ojo: también se manda copia a gerencia@negocio.test, copia oculta a auditoria@negocio.test y un segundo aviso a socio@negocio.test; eso sigue igual. Desde que lo confirmes, los mensajes nuevos llegarán ahí; los de antes no se reenvían.' === $card['text'], 'F3: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $card && preg_grep( '/ventas@negocio\.test/', (array) $card['warnings'] ), 'F3: y el aviso de revisar el correo: ' . t_json( $card['warnings'] ?? array() ) );
check( 'info@negocio.test' === form_settings( $contacto, 'f1' )['email_to'], 'F3: antes de «Sí» no cambia' );
$GLOBALS['script'] = array( 'Listo.' );
$no = Digitalisimo_AI_Assistant::rest_confirm( t_req( array( 'conversation' => $cid, 'action' => $card['id'], 'decision' => 'approve' ) ) );
check( is_wp_error( $no ) && 'info@negocio.test' === form_settings( $contacto, 'f1' )['email_to'], 'F3: sin marcar la casilla no se aplica' );
$step = t_yes( $ev );
$s    = form_settings( $contacto, 'f1' );
check( 'ok' === ( $step['status'] ?? '' ) && 'ventas@negocio.test' === $s['email_to'], 'F3: al confirmar, los avisos llegan a ventas: ' . t_json( $step ) );
check( 'Nuevo mensaje' === $s['email_subject'] && 3 === count( $s['form_fields'] ) && array( 'email', 'email2', 'save-to-database' ) === $s['submit_actions'] && 'gerencia@negocio.test' === $s['email_to_cc'] && 'socio@negocio.test' === $s['email_to_2'], 'F3: lo demás del formulario (también las copias) no se toca' );
check( array( 1 ) === ( $GLOBALS['copy_at_write'] ?? null ), 'F7: la copia para deshacer ya estaba guardada cuando se escribió el formulario: ' . t_json( $GLOBALS['copy_at_write'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'mejor como estaba', $cid );
$card = t_card( $ev );
check( $card && 'Voy a dejar los avisos del formulario «Contacto» de la página «Contacto» como estaban: que lleguen a info@negocio.test.' === $card['text'], 'F3: deshacer en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( 'info@negocio.test' === form_settings( $contacto, 'f1' )['email_to'], 'F3: deshecho' );

/* ---------------- F4: varios formularios, sin aviso, dato dinámico ---------------- */
$GLOBALS['executed'] = array();
$ev     = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'cotiza', 'email' => 'cotiza@negocio.test' ), 'que cotiza llegue a cotiza@' );
$detail = (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' );
check( ! t_card( $ev ) && false !== strpos( $detail, 'cuál' ) && false !== strpos( $detail, '«Cotización»' ) && false !== strpos( $detail, '«Boletín»' ), 'F4: una página con dos formularios pide cuál: ' . $detail );
$ev   = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'cotiza', 'form' => 'cotización', 'email' => 'cotiza@negocio.test, ventas@negocio.test' ), 'el de cotización' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'lleguen a cotiza@negocio.test y ventas@negocio.test, en lugar de al correo del administrador del sitio (admin@negocio.test). Hoy ese formulario no manda avisos por correo: con este cambio empieza a mandarlos.' ), 'F4: avisa que prende los avisos: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
$s = form_settings( $cotiza, 'f2' );
check( 'cotiza@negocio.test, ventas@negocio.test' === $s['email_to'] && array( 'save-to-database', 'email' ) === $s['submit_actions'], 'F4: con los dos correos y la acción de aviso: ' . t_json( $s ) );
$ev   = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'promo', 'email' => 'promo@negocio.test' ), 'la promo' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'de la ventana emergente «Promo de temporada» lleguen a promo@negocio.test, en lugar de al correo que hoy toma de un dato del sitio.' ), 'F4: el de un dato dinámico: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
$s = form_settings( $promo, 'f4' );
check( 'promo@negocio.test' === $s['email_to'] && ! isset( $s['__dynamic__'] ), 'F4: el dato dinámico ya no manda: ' . t_json( $s ) );

/* ---------------- F5: permisos, correo no válido, cambiado después ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'contacto', 'email' => 'ventas@@negocio' ), 'a ventas' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'no es válido' ), 'F5: un correo no válido no arma tarjeta' );
$GLOBALS['user'] = 4;
$GLOBALS['executed'] = array();
$ev = t_ask( $NAME, array( 'action' => 'set_email', 'page' => 'contacto', 'email' => 'yo@otro.test' ), 'que me lleguen a mí' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && array() === $GLOBALS['executed'], 'F5: el editor no cambia a dónde llegan los avisos: ' . t_json( t_of( $ev, 'tool' ) ) );
$GLOBALS['user'] = 1;
$d = json_decode( get_post_meta( $promo, '_elementor_data', true ), true );
$d[0]['elements'][0]['settings']['email_to'] = 'otra@negocio.test'; // Alguien lo cambió en el editor.
update_post_meta( $promo, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz lo de la promo' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió' ), 'F5: no deshace si alguien cambió el formulario después' );

/* ---------------- F6: mensajes ---------------- */
sub( $contacto, 'f1', 'Contacto', '2026-12-01 10:00:00', array( 'name' => 'Laura Gómez', 'email' => 'laura@cliente.test', 'message' => 'Necesito una cotización, escríbanme a laura.otro@cliente.test' ) );
sub( $contacto, 'f1', 'Contacto', '2026-12-03 09:30:00', array( 'name' => 'Pedro Ruiz', 'email' => 'pedro@cliente.test', 'message' => 'Hola, ¿abren el domingo?' ) );
sub( $cotiza, 'f2', 'Cotización', '2026-12-02 12:00:00', array( 'name' => 'Ana', 'email' => 'ana@cliente.test', 'message' => 'Precio de instalación' ) );
$GLOBALS['wpdb']->subs[] = (object) array( 'id' => 99, 'post_id' => $contacto, 'element_id' => 'f1', 'form_name' => 'Contacto', 'status' => 'trash', 'is_read' => 0, 'created_at' => '2026-12-04 00:00:00' );
$ev   = t_ask( $NAME, array( 'action' => 'messages' ), '¿qué mensajes me han llegado?' );
$data = t_sent()['datos'] ?? array();
$m    = $data['mensajes'] ?? array();
check( ! t_card( $ev ) && 3 === count( $m ) && 3 === ( $data['total'] ?? 0 ) && 'Pedro Ruiz' === ( $m[0]['campos']['Nombre'] ?? '' ), 'F6: los mensajes, los más nuevos primero, con el nombre de cada campo (sin los de la papelera): ' . t_json( $data ) );
check( 'laura@cliente.test' === ( $m[2]['campos']['Correo'] ?? '' ) && 'la página «Contacto»' === ( $m[2]['donde'] ?? '' ) && '01/12/2026 10:00' === ( $m[2]['fecha'] ?? '' ), 'F6: quien administra ve el correo de quien escribió' );
check( false === strpos( t_json( $data ), '203.0.113.7' ) && false === strpos( t_json( $data ), 'Navegador' ), 'F6: nunca la IP ni el navegador' );
t_ask( $NAME, array( 'action' => 'messages', 'page' => 'contacto' ), 'mensajes de contacto' );
check( 2 === count( t_sent()['datos']['mensajes'] ?? array() ), 'F6: por página: ' . t_json( t_sent() ) );
$GLOBALS['user'] = 4; // Edita páginas ajenas, no administra.
$ev = t_ask( $NAME, array( 'action' => 'messages' ), 'mensajes' );
check( 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false === strpos( t_json( t_sent() ), '@cliente.test' ), 'F6: los mensajes, sólo para quien administra (como la pantalla de envíos): ' . t_json( t_of( $ev, 'tool' ) ) );
$masked = Digitalisimo_AI_Contact_Forms::mask( 'Escríbanme a josé.pérez@correo.mx o a ñandú@dominio-ñ.test, no a nadie@ejemplo' );
check( 'Escríbanme a (correo oculto) o a (correo oculto), no a nadie@ejemplo' === $masked, 'F7: los correos con acento o ñ también se ocultan: ' . $masked );
$GLOBALS['user'] = 2; // Eli: escribe entradas, no edita páginas ajenas.
$ev = t_ask( $NAME, array( 'action' => 'messages' ), 'mensajes' );
check( 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'F6: quien sólo escribe entradas no ve los mensajes: ' . t_json( t_of( $ev, 'tool' ) ) );
$GLOBALS['user'] = 1;
$GLOBALS['wpdb']->table = false;
t_ask( $NAME, array( 'action' => 'messages' ), 'mensajes' );
check( false !== strpos( (string) ( t_sent()['datos']['nota'] ?? '' ), 'no guarda una copia' ), 'F6: sin la tabla de envíos lo dice en llano: ' . t_json( t_sent() ) );

echo "OK ia-assistant-formularios: {$checks} comprobaciones\n";
