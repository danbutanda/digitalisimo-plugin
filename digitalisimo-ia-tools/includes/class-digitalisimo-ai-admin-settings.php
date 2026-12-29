<?php
defined( 'ABSPATH' ) || exit;

/**
 * Los demás ajustes de WordPress desde el Asistente y el MCP del sitio (D-0072: «una limitación es un defecto»). Lo que
 * `digitalisimo-ia/site-settings` no cubre de las pantallas de Ajustes:
 *
 * - Generales: correo de administración (con el correo de confirmación de WordPress: el cambio se hace cuando alguien
 *   abre su enlace), idioma del sitio, «cualquiera puede registrarse», rol de las cuentas nuevas y las dos direcciones
 *   (la del sitio y la de WordPress).
 * - Escritura: categoría y formato por omisión, publicar por correo (servidor, puerto, usuario y categoría; la
 *   contraseña del buzón nunca pasa por el chat) y los servicios de actualización.
 * - Lectura: cuántas entradas lleva el feed y si van completas o en resumen.
 * - Comentarios: todas las opciones de la pantalla, las listas de moderación y de bloqueo (se agregan y se quitan
 *   palabras; lo que parece un correo o una dirección IP no se le enseña al modelo) y los avatares.
 * - Medios: tamaños de imagen y carpetas por mes y año. Enlaces permanentes: bases de categoría y de etiqueta.
 *   Privacidad: la página de la política.
 *
 * La Ability `digitalisimo-ia/admin-settings` (grupo a pedido `ajustes`): `get` (cómo están, por pantalla), `options`
 * (qué clave es cada ajuste y qué valores admite: el detalle no va en la descripción), `update` con `set` {clave:
 * valor} y `undo`. Lista cerrada (fields()): nunca un update_option libre.
 *
 * Las direcciones del sitio pueden dejarlo inaccesible: sólo se cambian si la dirección nueva responde como ESTE sitio
 * (responds(): una petición a la dirección nueva que sólo este WordPress sabe contestar, atada al nombre con que
 * llega); si no se puede comprobar, se niega diciendo cómo. Esa petición sale sólo DESPUÉS del «Sí» sobre la tarjeta
 * que enseña la dirección entera y antes de escribir (nunca al planear: sería pedir lo que diga el modelo), y no va a
 * direcciones internas. Fijadas por constante (WP_HOME, WP_SITEURL) o en una red, se dice. La tarjeta se deriva de la
 * diferencia entre lo guardado y lo que quedaría (sentences()); un valor igual al de hoy no cambia nada.
 */
final class Digitalisimo_AI_Admin_Settings extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-settings';
	const CHANGES     = 'digitalisimo_ai_admin_settings_changes';
	const ERR         = 'digitalisimo_ia_admin_settings_';
	const ACTIONS     = array( 'update', 'undo' );
	const READS       = array( 'get', 'options' );
	const DESTRUCTIVE = array();
	const WHAT        = 'los ajustes de WordPress';
	const INPUT       = array( 'action', 'change_id', 'screen', 'set' );
	const SCREENS     = array( 'generales', 'escritura', 'lectura', 'comentarios', 'medios', 'enlaces', 'privacidad' );
	/** El parámetro de la comprobación de una dirección nueva (address_probe()). */
	const PROBE       = 'digitalisimo_ai_address_check';
	/** Con estos permisos, un rol por omisión es un riesgo: se avisa fuerte y pide casilla. */
	const POWER_CAPS  = array( 'manage_options', 'edit_users', 'promote_users', 'activate_plugins', 'edit_theme_options', 'edit_others_posts', 'unfiltered_html', 'manage_woocommerce' );
	const LANGUAGES   = array( '' => 'inglés', 'en_US' => 'inglés', 'es_MX' => 'español de México', 'es_ES' => 'español de España', 'es_CO' => 'español de Colombia', 'es_AR' => 'español de Argentina', 'es_CL' => 'español de Chile', 'es_PE' => 'español de Perú', 'es_VE' => 'español de Venezuela', 'pt_BR' => 'portugués de Brasil', 'fr_FR' => 'francés' );

	private static $probe = false;
	/** Lo que contestó cada dirección comprobada en esta petición. */
	private static $checked = array();

	public static function hooks() {
		parent::hooks();
		if ( ! self::$probe && function_exists( 'add_action' ) ) {
			self::$probe = true;
			add_action( 'init', array( __CLASS__, 'address_probe' ), 0 );
		}
	}

	public static function definition() {
		return self::ability(
			'Más ajustes de WordPress',
			'Los ajustes de WordPress que no están en la herramienta de ajustes generales: correo de administración, idioma, registro de usuarios y rol por omisión, direcciones del sitio, escritura, feed, comentarios (con listas de moderación y bloqueo, y avatares), medios, bases de categoría y etiqueta, y página de privacidad. action get: cómo están (screen: ' . implode( ', ', self::SCREENS ) . '). options: la clave de cada ajuste y sus valores válidos; llámala antes de update. update: set {clave: valor}. undo: change_id o el último. La contraseña de un buzón nunca va por aquí.',
			array(
				'screen'    => array( 'type' => 'string' ),
				'set'       => array( 'type' => 'object' ),
				'change_id' => array( 'type' => 'string' ),
			),
			false
		);
	}

	/* ------------------------------------------------------------------ */
	/* La lista cerrada de ajustes.                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Clave de la entrada => `s` pantalla, `o` opción, `t` tipo (bool, int, enum, text o special), `say` cómo se dice;
	 * bool: `on`/`off` (la frase de la tarjeta) y `stored` (los dos valores guardados); int: `min`/`max`; enum: `values`
	 * (clave => valor guardado) y `words`; `single`: no existe en un sitio de una red; `cap`: su permiso.
	 */
	public static function fields() {
		$f = array(
			'admin_email'         => array( 's' => 'generales', 'o' => 'new_admin_email', 't' => 'special', 'say' => 'El correo de administración' ),
			'site_language'       => array( 's' => 'generales', 'o' => 'WPLANG', 't' => 'special', 'say' => 'El idioma del sitio' ),
			'anyone_can_register' => array( 's' => 'generales', 'o' => 'users_can_register', 't' => 'bool', 'single' => true, 'say' => 'Cualquiera puede registrarse', 'on' => 'Cualquier persona va a poder crear su propia cuenta en tu sitio', 'off' => 'Ya nadie va a poder crear una cuenta por sí mismo en tu sitio: sólo las que agregue quien lo administra' ),
			'default_role'        => array( 's' => 'generales', 'o' => 'default_role', 't' => 'special', 'single' => true, 'say' => 'El rol de las cuentas nuevas' ),
			'site_address'        => array( 's' => 'generales', 'o' => 'home', 't' => 'special', 'single' => true, 'say' => 'La dirección del sitio' ),
			'wordpress_address'   => array( 's' => 'generales', 'o' => 'siteurl', 't' => 'special', 'single' => true, 'say' => 'La dirección de WordPress' ),
			'default_category'    => array( 's' => 'escritura', 'o' => 'default_category', 't' => 'special', 'say' => 'La categoría de las entradas nuevas' ),
			'default_post_format' => array( 's' => 'escritura', 'o' => 'default_post_format', 't' => 'special', 'say' => 'El formato de las entradas nuevas' ),
			'mail_server'         => array( 's' => 'escritura', 'o' => 'mailserver_url', 't' => 'text', 'mail' => true, 'max' => 200, 'say' => 'El servidor del buzón para publicar por correo' ),
			'mail_port'           => array( 's' => 'escritura', 'o' => 'mailserver_port', 't' => 'int', 'mail' => true, 'min' => 1, 'max' => 65535, 'say' => 'El puerto del buzón para publicar por correo' ),
			'mail_login'          => array( 's' => 'escritura', 'o' => 'mailserver_login', 't' => 'text', 'mail' => true, 'max' => 200, 'say' => 'El usuario del buzón para publicar por correo' ),
			'mail_category'       => array( 's' => 'escritura', 'o' => 'default_email_category', 't' => 'special', 'mail' => true, 'say' => 'La categoría de lo que llega por correo' ),
			'update_services'     => array( 's' => 'escritura', 'o' => 'ping_sites', 't' => 'special', 'single' => true, 'say' => 'Los servicios a los que tu sitio avisa cuando publicas' ),
			'feed_items'          => array( 's' => 'lectura', 'o' => 'posts_per_rss', 't' => 'int', 'min' => 1, 'max' => 200, 'say' => 'Las entradas que lleva el feed' ),
			'feed_shows'          => array( 's' => 'lectura', 'o' => 'rss_use_excerpt', 't' => 'enum', 'values' => array( 'full' => '0', 'excerpt' => '1' ), 'words' => array( 'full' => 'el texto completo', 'excerpt' => 'sólo un resumen' ), 'say' => 'De cada entrada, el feed muestra' ),
			'pingback_out'        => array( 's' => 'comentarios', 'o' => 'default_pingback_flag', 't' => 'bool', 'say' => 'Avisar a los sitios que enlazas', 'on' => 'Tu sitio va a intentar avisar a los sitios que enlaces en una entrada', 'off' => 'Tu sitio ya no va a avisar a los sitios que enlaces en una entrada' ),
			'pingbacks_in'        => array( 's' => 'comentarios', 'o' => 'default_ping_status', 't' => 'bool', 'stored' => array( 'open', 'closed' ), 'say' => 'Recibir avisos de enlaces de otros sitios', 'on' => 'Las entradas nuevas van a aceptar avisos de enlaces desde otros sitios', 'off' => 'Las entradas nuevas ya no van a aceptar avisos de enlaces desde otros sitios' ),
			'comments_open'       => array( 's' => 'comentarios', 'o' => 'default_comment_status', 't' => 'bool', 'stored' => array( 'open', 'closed' ), 'say' => 'Comentarios en las entradas nuevas', 'on' => 'Las entradas nuevas van a aceptar comentarios (las que ya existen no cambian)', 'off' => 'Las entradas nuevas ya no van a aceptar comentarios (las que ya existen no cambian)' ),
			'require_name_email'  => array( 's' => 'comentarios', 'o' => 'require_name_email', 't' => 'bool', 'say' => 'Pedir nombre y correo para comentar', 'on' => 'Para comentar va a hacer falta escribir nombre y correo', 'off' => 'Se va a poder comentar sin escribir nombre ni correo' ),
			'comment_registration' => array( 's' => 'comentarios', 'o' => 'comment_registration', 't' => 'bool', 'say' => 'Sólo comentan quienes tienen cuenta', 'on' => 'Sólo va a poder comentar quien tenga cuenta en tu sitio y haya entrado', 'off' => 'Va a poder comentar cualquiera, sin tener cuenta en tu sitio' ),
			'close_old_comments'  => array( 's' => 'comentarios', 'o' => 'close_comments_for_old_posts', 't' => 'bool', 'say' => 'Cerrar los comentarios de las entradas viejas', 'on' => 'Los comentarios de las entradas viejas se van a cerrar solos', 'off' => 'Los comentarios de las entradas viejas ya no se van a cerrar solos' ),
			'close_after_days'    => array( 's' => 'comentarios', 'o' => 'close_comments_days_old', 't' => 'int', 'min' => 0, 'max' => 3650, 'say' => 'Los días tras los que se cierran los comentarios de una entrada' ),
			'cookies_opt_in'      => array( 's' => 'comentarios', 'o' => 'show_comments_cookies_opt_in', 't' => 'bool', 'say' => 'Casilla para recordar los datos de quien comenta', 'on' => 'El formulario de comentarios va a mostrar la casilla para recordar los datos de quien comenta', 'off' => 'El formulario de comentarios ya no va a mostrar la casilla para recordar los datos de quien comenta' ),
			'threaded'            => array( 's' => 'comentarios', 'o' => 'thread_comments', 't' => 'bool', 'say' => 'Respuestas anidadas', 'on' => 'Las respuestas a un comentario se van a ver debajo de él', 'off' => 'Las respuestas a un comentario ya no se van a ver debajo de él: todos salen en una sola lista' ),
			'thread_depth'        => array( 's' => 'comentarios', 'o' => 'thread_comments_depth', 't' => 'int', 'min' => 2, 'max' => 10, 'say' => 'Los niveles de respuestas anidadas' ),
			'paged'               => array( 's' => 'comentarios', 'o' => 'page_comments', 't' => 'bool', 'say' => 'Separar los comentarios en páginas', 'on' => 'Los comentarios se van a separar en páginas', 'off' => 'Los comentarios se van a ver todos en una sola página' ),
			'per_page'            => array( 's' => 'comentarios', 'o' => 'comments_per_page', 't' => 'int', 'min' => 1, 'max' => 1000, 'say' => 'Los comentarios por página' ),
			'first_page'          => array( 's' => 'comentarios', 'o' => 'default_comments_page', 't' => 'enum', 'values' => array( 'newest' => 'newest', 'oldest' => 'oldest' ), 'words' => array( 'newest' => 'la última', 'oldest' => 'la primera' ), 'say' => 'La página de comentarios que se ve primero' ),
			'order'               => array( 's' => 'comentarios', 'o' => 'comment_order', 't' => 'enum', 'values' => array( 'older' => 'asc', 'newer' => 'desc' ), 'words' => array( 'older' => 'los más antiguos', 'newer' => 'los más recientes' ), 'say' => 'Arriba de cada página de comentarios van' ),
			'notify_new'          => array( 's' => 'comentarios', 'o' => 'comments_notify', 't' => 'bool', 'say' => 'Correo cuando alguien comenta', 'on' => 'Va a llegar un correo cada vez que alguien comente', 'off' => 'Ya no va a llegar un correo cada vez que alguien comente' ),
			'notify_moderation'   => array( 's' => 'comentarios', 'o' => 'moderation_notify', 't' => 'bool', 'say' => 'Correo cuando un comentario espera revisión', 'on' => 'Va a llegar un correo cuando un comentario quede esperando revisión', 'off' => 'Ya no va a llegar un correo cuando un comentario quede esperando revisión' ),
			'notify_notes'        => array( 's' => 'comentarios', 'o' => 'wp_notes_notify', 't' => 'bool', 'notes' => true, 'say' => 'Correo cuando alguien deja una nota en el editor', 'on' => 'Va a llegar un correo cuando alguien deje una nota en el editor', 'off' => 'Ya no va a llegar un correo cuando alguien deje una nota en el editor' ),
			'hold_all'            => array( 's' => 'comentarios', 'o' => 'comment_moderation', 't' => 'bool', 'say' => 'Aprobar a mano cada comentario', 'on' => 'Ningún comentario se va a ver hasta que alguien lo apruebe', 'off' => 'Los comentarios ya no van a esperar a que alguien los apruebe uno por uno' ),
			'approved_before'     => array( 's' => 'comentarios', 'o' => 'comment_previously_approved', 't' => 'bool', 'say' => 'Publicar solo a quien ya tiene un comentario aprobado', 'on' => 'Sólo se va a publicar solo el comentario de quien ya tenga otro aprobado', 'off' => 'Ya no hará falta tener un comentario aprobado antes para que el siguiente se publique solo' ),
			'max_links'           => array( 's' => 'comentarios', 'o' => 'comment_max_links', 't' => 'int', 'min' => 0, 'max' => 100, 'say' => 'Los enlaces con los que un comentario se va a revisión' ),
			'moderation_add'      => array( 's' => 'comentarios', 'o' => 'moderation_keys', 't' => 'special', 'list' => 'add', 'say' => 'La lista de palabras que mandan un comentario a revisión' ),
			'moderation_remove'   => array( 's' => 'comentarios', 'o' => 'moderation_keys', 't' => 'special', 'list' => 'remove', 'say' => 'La lista de palabras que mandan un comentario a revisión' ),
			'blocklist_add'       => array( 's' => 'comentarios', 'o' => 'disallowed_keys', 't' => 'special', 'list' => 'add', 'say' => 'La lista de palabras que mandan un comentario a la papelera' ),
			'blocklist_remove'    => array( 's' => 'comentarios', 'o' => 'disallowed_keys', 't' => 'special', 'list' => 'remove', 'say' => 'La lista de palabras que mandan un comentario a la papelera' ),
			'avatars'             => array( 's' => 'comentarios', 'o' => 'show_avatars', 't' => 'bool', 'say' => 'Mostrar la foto de quien comenta', 'on' => 'Se va a ver la foto de quien comenta', 'off' => 'Ya no se va a ver la foto de quien comenta' ),
			'avatar_rating'       => array( 's' => 'comentarios', 'o' => 'avatar_rating', 't' => 'enum', 'values' => array( 'G' => 'G', 'PG' => 'PG', 'R' => 'R', 'X' => 'X' ), 'words' => array( 'G' => 'para todo público', 'PG' => 'para mayores de trece', 'R' => 'para mayores de diecisiete', 'X' => 'sólo para adultos' ), 'say' => 'Las fotos de quien comenta que se dejan ver son' ),
			'avatar_default'      => array( 's' => 'comentarios', 'o' => 'avatar_default', 't' => 'special', 'say' => 'La imagen de quien no tiene foto' ),
			'thumb_width'         => array( 's' => 'medios', 'o' => 'thumbnail_size_w', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El ancho de las miniaturas' ),
			'thumb_height'        => array( 's' => 'medios', 'o' => 'thumbnail_size_h', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El alto de las miniaturas' ),
			'thumb_crop'          => array( 's' => 'medios', 'o' => 'thumbnail_crop', 't' => 'bool', 'say' => 'Recortar las miniaturas a su medida exacta', 'on' => 'Las miniaturas nuevas se van a recortar a su medida exacta', 'off' => 'Las miniaturas nuevas ya no se van a recortar: conservan su proporción' ),
			'medium_width'        => array( 's' => 'medios', 'o' => 'medium_size_w', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El ancho máximo del tamaño medio' ),
			'medium_height'       => array( 's' => 'medios', 'o' => 'medium_size_h', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El alto máximo del tamaño medio' ),
			'large_width'         => array( 's' => 'medios', 'o' => 'large_size_w', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El ancho máximo del tamaño grande' ),
			'large_height'        => array( 's' => 'medios', 'o' => 'large_size_h', 't' => 'int', 'min' => 0, 'max' => 9999, 'say' => 'El alto máximo del tamaño grande' ),
			'month_folders'       => array( 's' => 'medios', 'o' => 'uploads_use_yearmonth_folders', 't' => 'bool', 'single' => true, 'say' => 'Guardar lo que subes en carpetas por mes y año', 'on' => 'Lo que subas se va a guardar en carpetas por mes y año', 'off' => 'Lo que subas se va a guardar en una sola carpeta, ya no por mes y año' ),
			'category_base'       => array( 's' => 'enlaces', 'o' => 'category_base', 't' => 'special', 'say' => 'La palabra de las direcciones de tus categorías' ),
			'tag_base'            => array( 's' => 'enlaces', 'o' => 'tag_base', 't' => 'special', 'say' => 'La palabra de las direcciones de tus etiquetas' ),
			'privacy_page'        => array( 's' => 'privacidad', 'o' => 'wp_page_for_privacy_policy', 't' => 'special', 'cap' => 'manage_privacy_options', 'say' => 'La página de la política de privacidad' ),
		);
		$multisite = function_exists( 'is_multisite' ) && is_multisite();
		$mail      = (bool) apply_filters( 'enable_post_by_email_configuration', true );
		$notes     = false !== get_option( 'wp_notes_notify', false ) || version_compare( (string) ( $GLOBALS['wp_version'] ?? '0' ), '6.9', '>=' );
		foreach ( $f as $key => $def ) {
			if ( ( ! empty( $def['mail'] ) && ! $mail ) || ( ! empty( $def['notes'] ) && ! $notes ) ) {
				unset( $f[ $key ] );
				continue;
			}
			$f[ $key ]['network'] = $multisite && ! empty( $def['single'] );
		}
		return $f;
	}

	protected static function can( $action, array $input ) {
		if ( current_user_can( 'manage_options' ) || current_user_can( 'manage_privacy_options' ) ) {
			return true;
		}
		return self::forbidden( 'Los ajustes del sitio sólo los puede ver y cambiar quien lo administra, y tu usuario no lo administra.' );
	}

	/** La dirección del sitio, el registro abierto, un rol con poder o las bases de las direcciones: «cambio importante». */
	protected static function delicate( array $input ) {
		$undo = 'undo' === (string) ( $input['action'] ?? '' );
		$plan = $undo ? self::undo_plan( $input ) : self::plan( $input );
		return is_array( $plan ) && '' !== self::sentences( $plan['changes'], (array) ( $plan['extra'] ?? array() ), $undo )['ack'];
	}

	/** Fuera del chat, también el correo de administración: con él se recupera la entrada al sitio. */
	protected static function second_step( array $input ) {
		if ( parent::second_step( $input ) ) {
			return true;
		}
		$plan = 'undo' === (string) ( $input['action'] ?? '' ) ? self::undo_plan( $input ) : self::plan( $input );
		return ! is_array( $plan ) || isset( $plan['changes']['new_admin_email'] );
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$screen = self::norm( (string) ( $input['screen'] ?? '' ) );
		if ( '' !== $screen && ! in_array( $screen, self::SCREENS, true ) ) {
			return self::error( 'screen', 'Esa pantalla de ajustes no existe: usa ' . self::join( self::SCREENS, ' o ' ) . '.' );
		}
		$out  = array();
		$seen = array();
		foreach ( self::fields() as $key => $f ) {
			if ( ( '' !== $screen && $screen !== $f['s'] ) || ! current_user_can( $f['cap'] ?? 'manage_options' ) ) {
				continue;
			}
			if ( 'options' === $action ) {
				$out[ $f['s'] ][ $key ] = array( 'que_es' => $f['say'], 'valores' => self::valid_words( $key, $f ) ) + ( $f['network'] ? array( 'nota' => 'En una red de sitios lo decide quien administra la red.' ) : array() );
				continue;
			}
			// Las dos claves de cada lista (agregar y quitar) se leen una sola vez, con el nombre de la lista.
			$name = isset( $f['list'] ) ? (string) preg_replace( '/_(add|remove)$/', '', $key ) : $key;
			if ( isset( $seen[ $name ] ) || $f['network'] ) {
				continue;
			}
			$seen[ $name ]           = true;
			$out[ $f['s'] ][ $name ] = self::shown( $key, $f );
		}
		if ( 'options' === $action ) {
			return array( 'ajustes' => $out, 'nota' => 'Cambia uno o varios con action update y set {clave: valor}. La contraseña del buzón para publicar por correo no va por aquí: se escribe en ' . admin_url( 'options-writing.php' ) . '.' );
		}
		$res  = array( 'ajustes' => $out );
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$res['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $res;
	}

	/** El valor de hoy de un ajuste, como se le dice al modelo (con la clave que vuelve a servir en `set`). */
	private static function shown( $key, array $f ) {
		$value = get_option( $f['o'] );
		switch ( $f['t'] ) {
			case 'bool':
				return self::is_on( $f, $value );
			case 'int':
				return (int) $value;
			case 'enum':
				$found = array_search( (string) $value, array_map( 'strval', $f['values'] ), true );
				return false === $found ? (string) $value : (string) $found;
			case 'text':
				return Digitalisimo_AI_Users::hide_emails( $value );
		}
		switch ( $f['o'] ) {
			case 'new_admin_email':
				$pending = self::pending_email();
				return array( 'actual' => Digitalisimo_AI_Users::masked_email( get_option( 'admin_email' ) ) ) + ( '' !== $pending ? array( 'pendiente_de_confirmar' => Digitalisimo_AI_Users::masked_email( $pending ) ) : array() ) + array( 'nota' => 'Los correos van tapados: completos sólo los ve la persona en su tarjeta.' );
			case 'WPLANG':
				return '' === (string) $value ? 'en_US' : (string) $value;
			case 'default_role':
				return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::role_word( (string) $value ) : (string) $value;
			case 'home':
			case 'siteurl':
				return array( 'direccion' => (string) $value ) + ( self::fixed( $f['o'] ) ? array( 'nota' => 'Está fijada en el archivo de configuración del sitio (wp-config.php): desde aquí no se puede cambiar.' ) : array() );
			case 'default_category':
			case 'default_email_category':
				return self::term_name( (int) $value );
			case 'default_post_format':
				return '' === (string) $value || '0' === (string) $value ? 'standard' : (string) $value;
			case 'ping_sites':
				return self::lines( (string) $value );
			case 'moderation_keys':
			case 'disallowed_keys':
				return self::list_shown( (string) $value );
			case 'avatar_default':
				return (string) $value;
			case 'category_base':
			case 'tag_base':
				return trim( (string) $value, '/' );
			case 'wp_page_for_privacy_policy':
				return (int) $value > 0 ? self::page_title( (int) $value ) : '';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** Qué admite cada clave, para `options`. */
	private static function valid_words( $key, array $f ) {
		switch ( $f['t'] ) {
			case 'bool':
				return 'true o false';
			case 'int':
				return 'un número de ' . $f['min'] . ' a ' . $f['max'];
			case 'enum':
				return $f['words'];
			case 'text':
				return 'un texto';
		}
		switch ( $f['o'] ) {
			case 'new_admin_email':
				return 'un correo; WordPress le manda un mensaje y el cambio se hace cuando alguien abre su enlace';
			case 'WPLANG':
				return array( 'instalados' => array_values( array_unique( array_merge( array( 'en_US' ), self::languages() ) ) ), 'nota' => 'El código del idioma (es_MX). Uno que no está instalado se descarga de WordPress.org si el sitio lo permite.' );
			case 'default_role':
				return array_values( array_map( array( __CLASS__, 'role_word' ), array_keys( self::offered_roles() ) ) );
			case 'home':
			case 'siteurl':
				return 'una dirección completa (https://…); sólo se cambia si el sitio ya responde en ella';
			case 'default_category':
			case 'default_email_category':
				return 'el nombre de una categoría que ya existe';
			case 'default_post_format':
				return array_keys( self::formats() );
			case 'ping_sites':
				return 'una lista de direcciones (https://…); vacía, ninguna';
			case 'moderation_keys':
			case 'disallowed_keys':
				return 'una lista de palabras, correos o direcciones';
			case 'avatar_default':
				return array_keys( self::avatars() );
			case 'category_base':
			case 'tag_base':
				return 'una palabra sin espacios; vacía, la de fábrica';
			case 'wp_page_for_privacy_policy':
				return 'el título de una página; vacío, ninguna';
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error `changes` (opción => [antes, después], sólo las que cambian) y `extra` (lo que la tarjeta
	 *                        tiene que decir además: el idioma que se descarga, las palabras de cada lista…).
	 */
	public static function plan( array $input ) {
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'missing', 'Falta qué ajuste cambiar: set con sus claves y valores. Con action options ves las claves.' );
		}
		$fields = self::fields();
		$to     = array();
		$extra  = array();
		foreach ( $set as $key => $value ) {
			$key = (string) $key;
			if ( preg_match( '/pass/i', $key ) ) {
				return self::error( 'password', 'Las contraseñas no pasan por el chat. La del buzón para publicar por correo se escribe en ' . admin_url( 'options-writing.php' ) . '.' );
			}
			if ( ! isset( $fields[ $key ] ) ) {
				return self::error( 'unknown_setting', 'No conozco el ajuste «' . self::clip( $key ) . '». Los que puedo cambiar aquí: ' . implode( ', ', array_keys( $fields ) ) . '.' );
			}
			$f = $fields[ $key ];
			if ( ! current_user_can( $f['cap'] ?? 'manage_options' ) ) {
				return self::forbidden( 'Tu usuario no puede cambiar ' . self::lower( $f['say'] ) . '.' );
			}
			if ( $f['network'] ) {
				return new WP_Error( self::ERR . 'network', self::ucfirst( self::lower( $f['say'] ) ) . ' no se cambia en un sitio de una red: lo decide quien administra la red de sitios.', array( 'status' => 403, 'digitalisimo_setting' => true ) );
			}
			if ( 'ping_sites' === $f['o'] && '1' !== (string) get_option( 'blog_public' ) ) {
				// WordPress no usa (ni deja leer) esa lista con el sitio oculto a los buscadores: su pantalla tampoco la ofrece.
				return new WP_Error( self::ERR . 'hidden', 'Los servicios de actualización sólo se usan cuando tu sitio es visible para los buscadores, y ahora está oculto: WordPress no deja cambiarlos así. Primero hay que hacerlo visible (en los ajustes de lectura).', array( 'status' => 403, 'digitalisimo_setting' => true ) );
			}
			$current = array_key_exists( $f['o'], $to ) ? $to[ $f['o'] ] : get_option( $f['o'] );
			$new     = self::value( $key, $f, $value, $current, $extra );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$to[ $f['o'] ] = $new;
		}
		$changes = array();
		foreach ( $to as $option => $new ) {
			$now = self::is_base( $option ) ? trim( (string) get_option( $option ), '/' ) : get_option( $option );
			$f   = self::field_of( $option, $fields );
			if ( 'new_admin_email' === $option ) {
				// Lo que cambia es el correo pendiente; pedir el que ya es, o el que ya está pedido, no cambia nada.
				if ( 0 === strcasecmp( (string) $new, (string) get_option( 'admin_email' ) ) || 0 === strcasecmp( (string) $new, self::pending_email() ) ) {
					continue;
				}
				$changes[ $option ] = array( (string) get_option( 'admin_email' ), (string) $new );
				continue;
			}
			if ( empty( $extra['download'] ) || 'WPLANG' !== $option ) {
				$new = self::stored( $option, $new );
			}
			$same = 'bool' === $f['t'] ? self::is_on( $f, $now ) === self::is_on( $f, $new ) : self::same( $now, $new );
			if ( 'WPLANG' === $option ) {
				$same = self::locale( $now ) === self::locale( $new );
			}
			if ( ! $same ) {
				$changes[ $option ] = array( is_scalar( $now ) ? (string) $now : '', (string) $new );
			}
		}
		if ( ! $changes ) {
			return self::error( 'nothing', 'Tu sitio ya está así: no hay nada que cambiar.' );
		}
		// Las direcciones nuevas NO se piden aquí: planear corre antes del «Sí» (permiso, tarjeta), y una petición a una
		// dirección que eligió el modelo sin que la persona la haya visto serviría para sacar datos o tocar la red
		// interna. Se comprueban en apply(), ya confirmada la tarjeta que enseña la dirección entera, y antes de escribir.
		$extra = array_intersect_key( $extra, array_flip( array( 'download', 'lists' ) ) );
		// Lo que la tarjeta afirma además de la diferencia (con qué permiso entran las cuentas nuevas, qué página es la de
		// privacidad y si está publicada) va en el plan: si cambia antes del «Sí», la tarjeta ya no vale.
		$seen = array();
		if ( isset( $changes['users_can_register'] ) && ! isset( $changes['default_role'] ) ) {
			$seen['role'] = (string) get_option( 'default_role' );
		}
		if ( isset( $changes['wp_page_for_privacy_policy'] ) && (int) $changes['wp_page_for_privacy_policy'][1] > 0 ) {
			$page         = get_post( (int) $changes['wp_page_for_privacy_policy'][1] );
			$seen['page'] = $page ? (string) $page->post_title . '|' . (string) $page->post_status : '';
		}
		if ( self::moves_mailbox( $changes ) && self::mailbox_pass() ) {
			$seen['pass'] = true;
		}
		if ( $seen ) {
			$extra['seen'] = $seen;
		}
		if ( ! isset( $changes['WPLANG'] ) ) {
			unset( $extra['download'] );
		}
		$says = self::sentences( $changes, $extra );
		if ( count( $says['lines'] ) < count( $changes ) ) {
			// Un cambio que la tarjeta no sabe nombrar no se hace.
			return self::error( 'unnamed', 'No pude decir en claro todo lo que cambiaría, así que no cambié nada.', 422 );
		}
		return array( 'changes' => $changes, 'extra' => $extra );
	}

	/** ¿El cambio apunta el buzón para publicar por correo a otro servidor o a otra cuenta? */
	private static function moves_mailbox( array $changes ) {
		return isset( $changes['mailserver_url'] ) || isset( $changes['mailserver_login'] );
	}

	/** ¿Hay una contraseña de buzón guardada? (Su valor no se lee para nada más: ni se dice ni se copia.) */
	private static function mailbox_pass() {
		return '' !== (string) get_option( 'mailserver_pass', '' );
	}

	/** El valor a guardar de una clave, validado; o el error que dice lo válido. */
	private static function value( $key, array $f, $value, $current, array &$extra ) {
		switch ( $f['t'] ) {
			case 'bool':
				$on = self::yes_no( $value );
				if ( null === $on ) {
					return self::error( 'value', self::ucfirst( self::lower( $f['say'] ) ) . ' (' . $key . ') sólo admite true o false.' );
				}
				$stored = $f['stored'] ?? array( '1', '0' );
				return $on ? $stored[0] : $stored[1];
			case 'int':
				if ( ! is_numeric( $value ) || (int) $value != $value || (int) $value < $f['min'] || (int) $value > $f['max'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- «10» y 10 valen lo mismo.
					return self::error( 'value', self::ucfirst( self::lower( $f['say'] ) ) . ' (' . $key . ') va de ' . $f['min'] . ' a ' . $f['max'] . '.' );
				}
				return (string) (int) $value;
			case 'enum':
				$one = self::one_of( $value, array_keys( $f['values'] ), $key );
				return is_wp_error( $one ) ? $one : (string) $f['values'][ $one ];
			case 'text':
				$text = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
				if ( strlen( $text ) > (int) $f['max'] || preg_match( '/[<>"\s]/', $text ) ) {
					return self::error( 'value', self::ucfirst( self::lower( $f['say'] ) ) . ' (' . $key . ') es un texto corto, sin espacios.' );
				}
				if ( Digitalisimo_AI_Users::kept_mask( $text, get_option( $f['o'] ) ) ) {
					return self::error( 'masked_email', Digitalisimo_AI_Users::MASKED_NOTE, 422 );
				}
				return $text;
		}
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';
		switch ( $f['o'] ) {
			case 'new_admin_email':
				$mail = function_exists( 'sanitize_email' ) ? sanitize_email( $text ) : $text;
				if ( '' === $mail || ! is_email( $mail ) ) {
					return self::error( 'value', 'Ese correo no es válido: hace falta uno completo, como nombre@ejemplo.com.' );
				}
				return $mail;
			case 'WPLANG':
				return self::language( $text, $extra );
			case 'default_role':
				return self::role( $text );
			case 'home':
			case 'siteurl':
				return self::address( $text, $f['o'] );
			case 'default_category':
			case 'default_email_category':
				return self::category( $text );
			case 'default_post_format':
				$formats = self::formats();
				$one     = self::one_of( $text, array_keys( $formats ), $key );
				return is_wp_error( $one ) ? $one : ( 'standard' === $one ? '0' : $one );
			case 'ping_sites':
				$urls = array();
				foreach ( self::items( $value ) as $url ) {
					if ( ! preg_match( '#^https?://[^\s<>"]+$#i', $url ) ) {
						return self::error( 'value', '«' . self::clip( $url ) . '» no es una dirección completa (https://…).' );
					}
					$urls[] = $url;
				}
				return implode( "\n", array_values( array_unique( $urls ) ) );
			case 'moderation_keys':
			case 'disallowed_keys':
				return self::list_change( $f, $value, (string) $current, $extra );
			case 'avatar_default':
				return self::one_of( $text, array_keys( self::avatars() ), $key );
			case 'category_base':
			case 'tag_base':
				return self::base( $text, $f );
			case 'wp_page_for_privacy_policy':
				return self::privacy_page( $text );
		}
		return self::error( 'value', 'No sé cómo cambiar ese ajuste.' );
	}

	private static function field_of( $option, array $fields ) {
		foreach ( $fields as $f ) {
			if ( $f['o'] === $option ) {
				return $f;
			}
		}
		return array( 'o' => $option, 't' => 'text', 's' => '', 'say' => 'Un ajuste' );
	}

	private static function is_on( array $f, $value ) {
		$stored = $f['stored'] ?? null;
		return $stored ? (string) $stored[0] === (string) $value : ! empty( $value ) && '0' !== (string) $value;
	}

	/** El valor como lo guarda WordPress (sanitize_option), para comparar con lo que ya hay. */
	/**
	 * Las palabras de las direcciones de categorías y etiquetas: WordPress las guarda con «/» delante, pero get_option()
	 * las da sin ella (_wp_filter_taxonomy_base()), así que aquí siempre se comparan sin la «/».
	 */
	private static function is_base( $option ) {
		return in_array( $option, array( 'category_base', 'tag_base' ), true );
	}

	private static function stored( $option, $value ) {
		if ( function_exists( 'sanitize_option' ) && ! in_array( $option, array( 'siteurl', 'home', 'category_base', 'tag_base' ), true ) ) {
			$clean = sanitize_option( $option, $value );
			return is_scalar( $clean ) ? (string) $clean : (string) $value;
		}
		return (string) $value;
	}

	/* ------------------------------------------------------------------ */
	/* Cada ajuste especial.                                                */
	/* ------------------------------------------------------------------ */

	/** El correo de administración que espera confirmación ('' si no hay). */
	private static function pending_email() {
		$hash = get_option( 'adminhash' );
		$mail = is_array( $hash ) ? (string) ( $hash['newemail'] ?? '' ) : '';
		return '' !== $mail && 0 !== strcasecmp( $mail, (string) get_option( 'admin_email' ) ) ? $mail : '';
	}

	private static function languages() {
		return function_exists( 'get_available_languages' ) ? array_values( array_map( 'strval', (array) get_available_languages() ) ) : array();
	}

	private static function locale( $value ) {
		return '' === (string) $value ? 'en_US' : (string) $value;
	}

	private static function language_word( $value ) {
		$code = self::locale( $value );
		return self::LANGUAGES[ $code ] ?? 'el de código ' . $code;
	}

	/** El idioma: uno instalado, o uno que se descarga al confirmar si el sitio lo permite. */
	private static function language( $text, array &$extra ) {
		$installed = self::languages();
		$wanted    = str_replace( '-', '_', $text );
		$names     = array_flip( array_map( array( __CLASS__, 'norm' ), self::LANGUAGES ) );
		if ( isset( $names[ self::norm( $text ) ] ) && '' !== $names[ self::norm( $text ) ] ) {
			$wanted = (string) $names[ self::norm( $text ) ];
		}
		if ( in_array( self::norm( $wanted ), array( 'en_us', 'en', 'ingles', 'english' ), true ) ) {
			return '';
		}
		foreach ( $installed as $code ) {
			if ( 0 === strcasecmp( $code, $wanted ) ) {
				return $code;
			}
		}
		if ( ! preg_match( '/^[a-z]{2,3}(_[A-Za-z]{2,4})?(_[a-z]+)?$/', $wanted ) ) {
			return self::error( 'value', 'El idioma va con su código, como es_MX o es_ES. Instalados en tu sitio: ' . self::join( array_merge( array( 'en_US' ), $installed ) ) . '.' );
		}
		self::load_admin( array( 'wp_can_install_language_pack' => 'translation-install.php', 'request_filesystem_credentials' => 'file.php' ) );
		if ( ! current_user_can( 'install_languages' ) || ! function_exists( 'wp_can_install_language_pack' ) || ! wp_can_install_language_pack() ) {
			return new WP_Error( self::ERR . 'language', 'El idioma ' . $wanted . ' no está instalado y tu sitio no deja descargar idiomas desde aquí. Instalados: ' . self::join( array_merge( array( 'en_US' ), $installed ) ) . '.', array( 'status' => 403, 'digitalisimo_setting' => true ) );
		}
		$extra['download'] = $wanted;
		return $wanted;
	}

	private static function roles() {
		self::load_admin( array( 'get_editable_roles' => 'user.php' ) );
		$roles = function_exists( 'get_editable_roles' ) ? (array) get_editable_roles() : array();
		return array_filter( $roles, 'is_array' );
	}

	/** Como la pantalla de Ajustes generales: administrador y editor no se ofrecen para las cuentas nuevas. */
	private static function offered_roles() {
		$out = (array) apply_filters( 'default_role_dropdown_excluded_roles', array( 'administrator', 'editor' ) );
		return array_diff_key( self::roles(), array_flip( array_filter( $out, 'is_string' ) ) );
	}

	public static function role_word( $slug ) {
		return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::role_word( (string) $slug ) : (string) $slug;
	}

	private static function role( $text ) {
		$all   = self::roles();
		$roles = self::offered_roles();
		$key   = self::norm( $text );
		$found = '';
		foreach ( array_keys( $all ) as $slug ) {
			if ( self::norm( $slug ) === $key || self::norm( self::role_word( $slug ) ) === $key ) {
				$found = (string) $slug;
				break;
			}
		}
		$alias = class_exists( 'Digitalisimo_AI_Users' ) ? ( Digitalisimo_AI_Users::ROLE_ALIASES[ $key ] ?? '' ) : '';
		if ( '' === $found && '' !== $alias && isset( $all[ $alias ] ) ) {
			$found = $alias;
		}
		if ( '' !== $found && isset( $roles[ $found ] ) ) {
			return $found;
		}
		if ( '' !== $found ) {
			return self::error( 'value', 'WordPress no deja que las cuentas nuevas entren con el permiso de ' . self::role_word( $found ) . ': cualquiera que se registrara podría cambiar tu sitio. Ese permiso se le da a una persona en particular, con la herramienta de usuarios. Para las cuentas nuevas hay: ' . self::join( array_map( array( __CLASS__, 'role_word' ), array_keys( $roles ) ) ) . '.' );
		}
		return self::error( 'value', 'No hay un rol «' . self::clip( $text ) . '». Los que hay: ' . self::join( array_map( array( __CLASS__, 'role_word' ), array_keys( $roles ) ) ) . '.' );
	}

	private static function powerful( $slug ) {
		$role = function_exists( 'get_role' ) ? get_role( (string) $slug ) : null;
		foreach ( self::POWER_CAPS as $cap ) {
			if ( $role && ! empty( $role->capabilities[ $cap ] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function category( $text ) {
		if ( '' === $text ) {
			return self::error( 'value', 'Falta el nombre de la categoría.' );
		}
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 500 ) );
		$names = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$names[ (int) $term->term_id ] = array( (string) $term->name, (string) $term->slug );
		}
		$id = self::pick( self::clean( $text ), $names, 'ninguna categoría' );
		return is_wp_error( $id ) ? $id : (string) (int) $id;
	}

	private static function term_name( $id ) {
		$term = $id > 0 ? get_term( $id, 'category' ) : null;
		return is_object( $term ) && ! is_wp_error( $term ) ? (string) $term->name : '';
	}

	private static function formats() {
		$all = function_exists( 'get_post_format_strings' ) ? (array) get_post_format_strings() : array( 'standard' => 'Estándar' );
		return array( 'standard' => $all['standard'] ?? 'Estándar' ) + $all;
	}

	private static function avatars() {
		$all = array( 'mystery' => 'una silueta gris', 'blank' => 'nada (en blanco)', 'gravatar_default' => 'el logo de Gravatar', 'identicon' => 'un dibujo geométrico propio de cada persona', 'wavatar' => 'una carita generada', 'monsterid' => 'un monstruo generado', 'retro' => 'un dibujo de píxeles generado', 'robohash' => 'un robot generado', 'initials' => 'sus iniciales', 'color' => 'un color' );
		$core = (array) apply_filters( 'avatar_defaults', array_fill_keys( array( 'mystery', 'blank', 'gravatar_default', 'identicon', 'wavatar', 'monsterid', 'retro', 'robohash' ), '' ) );
		$out  = array();
		foreach ( array_keys( $core ) as $key ) {
			$out[ (string) $key ] = $all[ $key ] ?? (string) $key;
		}
		return $out;
	}

	/** Una lista escrita como arreglo o como texto con comas o saltos de línea. */
	private static function items( $value ) {
		$items = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', is_scalar( $value ) ? (string) $value : '' );
		$out   = array();
		foreach ( (array) $items as $item ) {
			$item = is_scalar( $item ) ? trim( wp_strip_all_tags( (string) $item ) ) : '';
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	private static function lines( $text ) {
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/[\r\n]+/', (string) $text ) ), 'strlen' ) );
	}

	/** Lo que parece un correo o una dirección IP de una persona: no se le enseña al modelo. */
	private static function personal( $item ) {
		return (bool) preg_match( '/@|^\s*(?:\d{1,3}\.){1,3}[\d*]{0,3}(?:\/\d{1,3})?\s*$|^\s*[0-9a-f:]*:[0-9a-f:]+(?:\/\d{1,3})?\s*$/i', (string) $item );
	}

	private static function list_shown( $text ) {
		$all    = self::lines( $text );
		$hidden = array_filter( $all, array( __CLASS__, 'personal' ) );
		$words  = array_values( array_diff( $all, $hidden ) );
		$out    = array( 'total' => count( $all ), 'palabras' => array_slice( $words, 0, 200 ) );
		if ( $hidden ) {
			$out['ocultos'] = count( $hidden ) . ' (correos o direcciones IP: no se muestran aquí; se ven en ' . admin_url( 'options-discussion.php' ) . ')';
		}
		return $out;
	}

	/** Agregar o quitar entradas de una lista de comentarios; lo que ya está (o no está) no cambia nada. */
	private static function list_change( array $f, $value, $current, array &$extra ) {
		$have  = self::lines( $current );
		$items = self::items( $value );
		if ( ! $items ) {
			return self::error( 'value', 'Falta qué palabras ' . ( 'add' === $f['list'] ? 'agregar' : 'quitar' ) . '.' );
		}
		$lower = array_map( array( __CLASS__, 'low' ), $have );
		foreach ( $items as $item ) {
			if ( strlen( $item ) > 200 ) {
				return self::error( 'value', 'Cada palabra de la lista es corta: «' . self::clip( $item ) . '» no sirve.' );
			}
			$at = array_search( self::low( $item ), $lower, true );
			if ( 'add' === $f['list'] && false === $at ) {
				$have[]                         = $item;
				$lower[]                        = self::low( $item );
				$extra['lists'][ $f['o'] ]['add'][] = $item;
			} elseif ( 'remove' === $f['list'] ) {
				if ( false === $at ) {
					return self::error( 'value', '«' . self::clip( $item ) . '» no está en ' . self::lower( $f['say'] ) . ': no hay nada que quitar.' );
				}
				$extra['lists'][ $f['o'] ]['remove'][] = $have[ $at ];
				unset( $have[ $at ], $lower[ $at ] );
				$have  = array_values( $have );
				$lower = array_values( $lower );
			}
		}
		return implode( "\n", $have );
	}

	private static function low( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	/** La palabra de las direcciones de categorías o etiquetas, como la guarda la pantalla de Enlaces permanentes. */
	private static function base( $text, array $f ) {
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && is_main_site() && function_exists( 'is_subdomain_install' ) && ! is_subdomain_install() ) {
			return new WP_Error( self::ERR . 'network', 'En el sitio principal de una red de sitios, las direcciones las cambia quien administra la red: ahí llevan un prefijo propio.', array( 'status' => 403, 'digitalisimo_setting' => true ) );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) && '' !== $text ) {
			return self::error( 'value', 'Tu sitio usa las direcciones simples (con «?p=»), que no llevan esa palabra. Primero hay que elegir otra forma de direcciones en los ajustes generales.' );
		}
		$text = trim( $text, " /\t" );
		if ( '' === $text ) {
			return '';
		}
		if ( strlen( $text ) > 60 || ! preg_match( '#^[\p{L}\p{N}_-]+(/[\p{L}\p{N}_-]+)*$#u', $text ) || preg_match( '#^(wp-json|wp-admin|wp-content|wp-includes)(/|$)#i', $text ) ) {
			return self::error( 'value', self::ucfirst( self::lower( $f['say'] ) ) . ' es una palabra corta, sin espacios ni signos (por ejemplo «temas»), y no puede ser una carpeta del propio WordPress.' );
		}
		return $text;
	}

	private static function privacy_page( $text ) {
		if ( '' === $text || in_array( self::norm( $text ), array( 'ninguna', 'none', '0' ), true ) ) {
			return '0';
		}
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'no_found_rows' => true, 's' => self::clean( $text ), 'search_columns' => array( 'post_title' ) ) );
		$names = array();
		foreach ( (array) $pages as $page ) {
			if ( is_object( $page ) && 'page' === (string) $page->post_type ) {
				$names[ (int) $page->ID ] = trim( wp_strip_all_tags( (string) $page->post_title ) );
			}
		}
		$id = self::pick( self::clean( $text ), $names, 'ninguna página' );
		return is_wp_error( $id ) ? $id : (string) (int) $id;
	}

	private static function page_title( $id ) {
		$page = $id > 0 ? get_post( $id ) : null;
		return $page ? trim( wp_strip_all_tags( (string) $page->post_title ) ) : 'una página que ya no existe';
	}

	/* ------------------------------------------------------------------ */
	/* Las direcciones del sitio.                                           */
	/* ------------------------------------------------------------------ */

	private static function fixed( $option ) {
		return defined( 'home' === $option ? 'WP_HOME' : 'WP_SITEURL' );
	}

	/** Una dirección escrita completa, sin parámetros; fijada por constante, se dice. */
	private static function address( $text, $option ) {
		if ( self::fixed( $option ) ) {
			return new WP_Error( self::ERR . 'fixed', 'Esa dirección está fijada en el archivo de configuración del sitio (wp-config.php, ' . ( 'home' === $option ? 'WP_HOME' : 'WP_SITEURL' ) . '): desde aquí no se puede cambiar; hay que cambiarla en ese archivo.', array( 'status' => 403, 'digitalisimo_setting' => true ) );
		}
		$url   = rtrim( $text, '/' );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || preg_match( '/[\s<>"\']/', $url ) ) {
			return self::error( 'value', 'La dirección va completa y sin nada después: por ejemplo https://ejemplo.com o https://ejemplo.com/blog.' );
		}
		return $url;
	}

	/**
	 * Lo que sólo este WordPress sabe contestar para una marca de tiempo reciente (cinco minutos); null para cualquier
	 * otra cosa: no sirve para firmar nada más.
	 */
	public static function probe_body( $time, $host = '', $option = 'home', $path = '/' ) {
		$path = self::plain_path( $path );
		if ( ! in_array( $option, array( 'home', 'siteurl' ), true ) || '' === $path ) {
			return null;
		}
		$time = is_string( $time ) ? $time : '';
		$host = is_string( $host ) ? strtolower( trim( $host ) ) : '';
		if ( ! preg_match( '/^\d{9,11}$/', $time ) || abs( time() - (int) $time ) > 300 || ! preg_match( '/^[a-z0-9.\-\[\]:]{1,255}$/', $host ) ) {
			return null;
		}
		// Con el nombre (y puerto) con que LLEGÓ la petición: otro dominio que sólo reenvía la pregunta al sitio real
		// recibe la marca del nombre real, no la del suyo, y no pasa por «este sitio». Y con el archivo que de verdad
		// corrió (qué dirección es y en qué carpeta): index.php atiende cualquier carpeta, exista o no.
		return hash_hmac( 'sha256', 'digitalisimo-address-check|' . $time . '|' . $host . '|' . $option . '|' . $path, function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : self::NAME );
	}

	/** Una ruta para comparar: sin codificar y con las diagonales sencillas; '' si no empieza con una. */
	private static function plain_path( $path ) {
		$path = is_string( $path ) ? (string) preg_replace( '#/+#', '/', str_replace( '\\', '/', rawurldecode( $path ) ) ) : '';
		return '' !== $path && '/' === $path[0] ? $path : '';
	}

	/**
	 * La ruta que se firma cuando la comprobación dice cuál pidió: esa, si el archivo que corrió está en ella o si el
	 * servidor web manda la raíz del dominio a una subcarpeta («/wp-login.php» lo atiende «/sitio/wp-login.php»). Al
	 * revés no: a «/noexiste/» la atiende el index.php de la raíz y no hay ninguna carpeta que se llame así.
	 *
	 * @param string $ran   La ruta del archivo que corrió (probe_script()).
	 * @param mixed  $asked La que se pidió, o null si no la dice: se firma `$ran`.
	 */
	public static function probe_path( $ran, $asked = null ) {
		if ( null === $asked || '' === $ran ) {
			return $ran;
		}
		$asked = self::plain_path( $asked );
		return '' !== $asked && substr( $ran, -strlen( $asked ) ) === $asked ? $asked : '';
	}

	/**
	 * Qué dirección comprueba esta petición, por el ARCHIVO que está corriendo y no por la ruta que se pidió: el
	 * wp-login.php de este WordPress, la de WordPress; el index.php que carga el sitio, la del sitio. Con la carpeta de
	 * ese archivo en el servidor web: «/noexiste/wp-login.php» lo atiende el index.php de la raíz y no pasa.
	 *
	 * @param array $server Lo de $_SERVER.
	 * @return array{0:string,1:string} La opción (home, siteurl o '') y la ruta.
	 */
	public static function probe_script( array $server ) {
		$name = self::plain_path( $server['SCRIPT_NAME'] ?? '' );
		$file = is_string( $server['SCRIPT_FILENAME'] ?? null ) ? realpath( $server['SCRIPT_FILENAME'] ) : false;
		if ( '' === $name || false === $file ) {
			return array( '', '' );
		}
		if ( '/wp-login.php' === substr( $name, -13 ) && realpath( ABSPATH . 'wp-login.php' ) === $file ) {
			return array( 'siteurl', $name );
		}
		$admin = function_exists( 'is_admin' ) && is_admin();
		if ( ! $admin && '/index.php' === substr( $name, -10 ) && 'index.php' === basename( $file ) && defined( 'WP_USE_THEMES' ) ) {
			return array( 'home', substr( $name, 0, -9 ) );
		}
		return array( '', '' );
	}

	/** El nombre (con su puerto si no es el de siempre) que el navegador mandaría para esa dirección. */
	private static function host_of( $url ) {
		$parts = wp_parse_url( (string) $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$port  = (int) ( $parts['port'] ?? 0 );
		$usual = 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) ? 443 : 80;
		return $host . ( $port && $port !== $usual ? ':' . $port : '' );
	}

	/** En `init`: contesta la comprobación de una dirección nueva y termina. */
	public static function address_probe() {
		if ( ! isset( $_GET[ self::PROBE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- no cambia nada: sólo contesta una marca.
			return;
		}
		list( $option, $path ) = self::probe_script( $_SERVER );
		// phpcs:ignore WordPress.Security -- probe_path() sólo la compara con la del archivo que está corriendo.
		$path = self::probe_path( $path, $_GET[ self::PROBE . '_path' ] ?? null );
		// phpcs:ignore WordPress.Security -- probe_body() valida todo lo que recibe.
		$body = self::probe_body( $_GET[ self::PROBE ], isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '', $option, $path );
		if ( null === $body ) {
			return;
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- una huella en hexadecimal.
		exit;
	}

	/**
	 * ¿La dirección nueva responde como ESTE sitio? Se le pide, sin seguir redirecciones, lo que sólo este WordPress sabe
	 * contestar: la portada para la dirección del sitio y wp-login.php para la de WordPress (que lo atienda ese archivo,
	 * en esa carpeta: probe_script()). Para la de WordPress, además un archivo de wp-includes idéntico al de aquí: de ahí
	 * salen los estilos y programas del escritorio. Si no, el error dice cómo.
	 *
	 * @return true|WP_Error
	 */
	private static function responds( $url, $option ) {
		$key = $option . '|' . $url;
		if ( ! isset( self::$checked[ $key ] ) ) {
			$time = (string) time();
			$path = self::plain_path( (string) wp_parse_url( $url, PHP_URL_PATH ) . ( 'siteurl' === $option ? '/wp-login.php' : '/' ) );
			// `reject_unsafe_urls`: como wp_safe_remote_get(), no sale hacia direcciones internas ni puertos raros (salvo el
			// nombre y puerto que el sitio ya usa). Un sitio de red interna que cambia de nombre no se puede comprobar: se niega.
			$expect              = self::probe_body( $time, self::host_of( $url ), $option, $path );
			list( $got, $wrong ) = self::fetch( add_query_arg( array( self::PROBE => $time, self::PROBE . '_path' => rawurlencode( $path ) ), $url . ( 'siteurl' === $option ? '/wp-login.php' : '/' ) ) );
			if ( null !== $got && ( null === $expect || ! hash_equals( $expect, trim( $got ) ) ) ) {
				$wrong = 'contestó otra página, no este WordPress. O es otro sitio, o esa carpeta no es la de este WordPress, o un caché dio una copia guardada: revisa a qué carpeta del servidor apunta esa dirección y vacía el caché';
			}
			if ( '' === $wrong && 'siteurl' === $option ) {
				$wrong = self::files_wrong( $url, $time );
			}
			self::$checked[ $key ] = $wrong;
		}
		if ( '' === self::$checked[ $key ] ) {
			return true;
		}
		return self::error( 'unreachable', 'No cambié la dirección: pedí «' . self::clip( $url ) . '» y no me contestó este sitio. Lo que falló: ' . self::$checked[ $key ] . '. Si la cambiara así, tu sitio y este escritorio dejarían de abrir. Primero hay que lograr que esa dirección abra este mismo sitio; después lo vuelvo a intentar. No cambié nada.', 422 );
	}

	/**
	 * Lo que contesta esa dirección con un 200, sin seguir redirecciones; o qué falló y qué revisar.
	 *
	 * @return array{0:string|null,1:string}
	 */
	private static function fetch( $url ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array( null, 'este WordPress no me deja pedir páginas desde aquí' );
		}
		$res = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'reject_unsafe_urls' => true, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
		if ( is_wp_error( $res ) ) {
			$said = (string) $res->get_error_message();
			if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
				return array( null, 'es una dirección interna, no existe en internet o usa un puerto poco común, y WordPress no deja que la compruebe desde aquí: revisa que esté bien escrita y que su dominio ya apunte a este servidor' );
			}
			if ( preg_match( '/ssl|certificat|tls|cURL error (?:35|51|58|60)\b/i', $said ) ) {
				return array( null, 'su certificado de seguridad (https) no es válido: instálalo o renuévalo para ese nombre en tu hospedaje' );
			}
			if ( preg_match( '/cURL error 6\b|resolve/i', $said ) ) {
				return array( null, 'ese dominio no apunta a ningún servidor: revisa su DNS' );
			}
			return array( null, preg_match( '/cURL error 28\b|timed? ?out/i', $said ) ? 'tardó demasiado en contestar: revisa que el dominio apunte a este servidor' : 'nadie contestó en esa dirección: revisa que el dominio apunte a este servidor y que acepte conexiones' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 === $code ) {
			return array( (string) wp_remote_retrieve_body( $res ), '' );
		}
		if ( $code >= 300 && $code < 400 ) {
			$to = function_exists( 'wp_remote_retrieve_header' ) ? wp_remote_retrieve_header( $res, 'location' ) : '';
			$to = self::clip( (string) strtok( is_string( $to ) ? $to : '', '?#' ), 120 );
			return array( null, 'manda a otra dirección' . ( '' !== $to ? ' («' . $to . '»)' : '' ) . ' en lugar de contestar: usa esa, o quita la redirección' );
		}
		return array( null, 'contestó con el error ' . $code . ( in_array( $code, array( 401, 403, 429, 503 ), true ) ? ': algo la bloquea (una contraseña, un cortafuegos o el modo de mantenimiento); quítalo mientras se comprueba' : ( 404 === $code ? ': ahí no está este WordPress; revisa a qué carpeta del servidor apunta' : ': revisa el registro de errores del servidor' ) ) );
	}

	/**
	 * ¿Desde esa dirección se bajan los archivos de este WordPress? Uno chico de wp-includes, idéntico al del disco, con un
	 * parámetro único para que no conteste un caché. '' si está bien; si no, qué falló.
	 */
	private static function files_wrong( $url, $once ) {
		foreach ( array( 'js/wp-embed.min.js', 'js/wp-emoji-release.min.js', 'images/blank.gif' ) as $file ) {
			$path = ABSPATH . 'wp-includes/' . $file;
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			list( $got, $wrong ) = self::fetch( add_query_arg( array( 'ver' => $once ), $url . '/wp-includes/' . $file ) );
			if ( null === $got ) {
				return 'la página de entrada sí contestó, pero los archivos de WordPress no se bajan desde ahí (pedí wp-includes/' . $file . '): ' . $wrong;
			}
			return hash_equals( (string) hash_file( 'sha256', $path ), hash( 'sha256', $got ) ) ? '' : 'la página de entrada sí contestó, pero un archivo de WordPress (wp-includes/' . $file . ') no llega igual al de este sitio: apaga lo que comprime o cambia los archivos en ese dominio (un caché o un CDN), o revisa a qué carpeta apunta';
		}
		return 'no encontré en este servidor los archivos de WordPress con que se comprueba: hay que reinstalar WordPress';
	}

	/** Olvida las direcciones ya comprobadas (cada petición empieza sin ninguna; las pruebas corren varias en un proceso). */
	public static function reset() {
		self::$checked = array();
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		// Ya con el «Sí» sobre la tarjeta que enseña la dirección entera, y antes de escribir nada: ¿responde este sitio ahí?
		foreach ( array( 'home', 'siteurl' ) as $option ) {
			if ( isset( $plan['changes'][ $option ] ) ) {
				$ok = self::responds( (string) $plan['changes'][ $option ][1], $option );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
			}
		}
		$before = array();
		foreach ( array_keys( $plan['changes'] ) as $option ) {
			$before[ $option ] = self::raw( $option );
			if ( 'new_admin_email' === $option ) {
				$before['adminhash'] = self::raw( 'adminhash' );
			}
		}
		// En el registro no se guarda el pedido de correo que ya esperaba confirmación: lleva el código de su enlace.
		$id = self::begin( array( 'before' => array_diff_key( $before, array( 'new_admin_email' => 1, 'adminhash' => 1 ) ), 'after' => array(), 'waiting' => isset( $before['adminhash'] ) && '' !== self::pending_email() ? 1 : 0 ) );
		if ( ! empty( $plan['extra']['download'] ) ) {
			self::load_admin( array( 'wp_download_language_pack' => 'translation-install.php', 'request_filesystem_credentials' => 'file.php' ) );
			$got = function_exists( 'wp_download_language_pack' ) ? wp_download_language_pack( (string) $plan['extra']['download'] ) : false;
			if ( ! $got ) {
				// Todavía no se escribió ningún ajuste: es un «no se hizo».
				self::drop( $id );
				return self::error( 'download_failed', 'No pude descargar el idioma ' . $plan['extra']['download'] . ' de WordPress.org (revisa que el código exista, por ejemplo es_MX). No cambié ningún ajuste.', 422 );
			}
		}
		$done  = array();
		$after = array();
		// La contraseña del buzón se borra ANTES de apuntarlo a otro lado: nunca queda la de una cuenta con otro servidor.
		$pass = self::moves_mailbox( $plan['changes'] ) ? self::drop_mailbox_pass() : null;
		if ( false === $pass ) {
			self::drop( $id );
			return self::failed( 'No pude borrar la contraseña guardada del buzón', true );
		}
		foreach ( $plan['changes'] as $option => $pair ) {
			if ( ! self::write( $option, $pair[1] ) ) {
				$left = array();
				foreach ( array_reverse( array_merge( $done, array( $option ) ) ) as $back ) {
					if ( ! self::restore( $back, $before ) ) {
						$left[] = self::lower( self::field_of( $back, self::fields() )['say'] );
					}
				}
				if ( is_array( $pass ) && ! $left && ! self::put_back( 'mailserver_pass', $pass ) ) {
					$left[] = 'la contraseña del buzón (hay que escribirla otra vez)';
				}
				if ( ! $left ) {
					self::drop( $id );
				}
				return self::failed( 'No pude guardar ' . self::lower( self::field_of( $option, self::fields() )['say'] ), ! $left, self::join( $left ) );
			}
			$done[]           = $option;
			$after[ $option ] = 'new_admin_email' === $option ? (string) $pair[1] : self::raw( $option )['value'];
		}
		if ( array_intersect( array( 'category_base', 'tag_base', 'home', 'siteurl' ), $done ) ) {
			self::schedule_flush();
		}
		self::done( $id, array( 'after' => $after ) );
		$says = self::sentences( $plan['changes'], $plan['extra'], false, true );
		return array( 'ok' => true, 'change_id' => $id, 'hecho' => $says['lines'], 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** Borra la contraseña guardada del buzón. Devuelve su copia (sólo en memoria), null si no había o false si no se pudo. */
	private static function drop_mailbox_pass() {
		if ( ! self::mailbox_pass() ) {
			return null;
		}
		$had = self::raw( 'mailserver_pass' );
		update_option( 'mailserver_pass', '' );
		return self::mailbox_pass() ? false : $had;
	}

	/** Escribe un ajuste por el camino de WordPress; true si quedó guardado así. */
	private static function write( $option, $value ) {
		if ( 'new_admin_email' === $option ) {
			return self::ask_admin_email( (string) $value );
		}
		if ( self::is_base( $option ) ) {
			global $wp_rewrite;
			$method = 'category_base' === $option ? 'set_category_base' : 'set_tag_base';
			if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, $method ) ) {
				$wp_rewrite->$method( '' === (string) $value ? '' : '/' . $value );
				return trim( (string) get_option( $option ), '/' ) === (string) $value;
			}
		}
		update_option( $option, $value );
		return self::same( get_option( $option ), self::stored( $option, $value ) );
	}

	/**
	 * El cambio del correo de administración como lo hace la pantalla de Ajustes generales: queda pendiente y WordPress
	 * manda el mensaje de confirmación a la dirección nueva. Por REST el gancho del escritorio no está puesto: se llama
	 * a la misma función del núcleo.
	 */
	private static function ask_admin_email( $mail ) {
		$had = self::raw( 'new_admin_email' );
		$old = $had['exists'] ? $had['value'] : get_option( 'admin_email' );
		self::load_admin( array( 'update_option_new_admin_email' => 'misc.php' ) );
		update_option( 'new_admin_email', $mail );
		// En el escritorio el gancho del núcleo ya dejó el pedido y mandó el mensaje; por REST no está puesto (o el valor
		// guardado era el mismo, de un pedido viejo sin su mensaje): se llama a la misma función.
		if ( 0 !== strcasecmp( self::pending_email(), $mail ) && function_exists( 'update_option_new_admin_email' ) ) {
			update_option_new_admin_email( $old, $mail );
		}
		return 0 === strcasecmp( self::pending_email(), $mail );
	}

	private static function restore( $option, array $before ) {
		if ( self::is_base( $option ) && ! empty( $before[ $option ]['exists'] ) && '' !== (string) $before[ $option ]['value'] ) {
			// WordPress la guarda con su «/» delante y la lee sin ella: se regresa como la guarda.
			$was = trim( (string) $before[ $option ]['value'], '/' );
			update_option( $option, '/' . $was );
			$ok = trim( (string) get_option( $option ), '/' ) === $was;
		} else {
			$ok = self::put_back( $option, $before[ $option ] );
		}
		if ( 'new_admin_email' === $option && isset( $before['adminhash'] ) ) {
			$ok = self::put_back( 'adminhash', $before['adminhash'] ) && $ok;
		}
		if ( self::is_base( $option ) ) {
			global $wp_rewrite;
			if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'init' ) ) {
				$wp_rewrite->init();
			}
		}
		return $ok;
	}

	/** Las reglas de direcciones se regeneran en la petición siguiente, como hace la herramienta de ajustes generales. */
	private static function schedule_flush() {
		if ( class_exists( 'Digitalisimo_AI_Site_Settings' ) ) {
			update_option( Digitalisimo_AI_Site_Settings::FLUSH, time(), true );
			add_action( 'shutdown', array( 'Digitalisimo_AI_Site_Settings', 'drop_rules' ) );
		} else {
			delete_option( 'rewrite_rules' );
		}
	}

	protected static function undo_check( array $entry ) {
		$fields  = self::fields();
		$changes = array();
		$moved   = array();
		foreach ( (array) ( $entry['after'] ?? array() ) as $option => $after ) {
			$f = self::field_of( $option, $fields );
			if ( ! current_user_can( $f['cap'] ?? 'manage_options' ) ) {
				return self::forbidden( 'Tu usuario no puede cambiar ' . self::lower( $f['say'] ) . '.' );
			}
			$before = $entry['before'][ $option ] ?? array( 'exists' => false, 'value' => null );
			if ( 'new_admin_email' === $option ) {
				if ( 0 === strcasecmp( (string) get_option( 'admin_email' ), (string) $after ) ) {
					return self::error( 'confirmed', 'Ese cambio de correo ya se confirmó desde el mensaje: ya no se puede cancelar. Si quieres otro correo, dime cuál.', 409 );
				}
				if ( 0 !== strcasecmp( self::pending_email(), (string) $after ) ) {
					$moved[] = self::lower( $f['say'] );
				}
				$changes[ $option ] = array( (string) $after, '' );
				continue;
			}
			if ( ! self::same( get_option( $option ), $after ) ) {
				$moved[] = self::lower( $f['say'] );
			}
			$changes[ $option ] = array( is_scalar( $after ) ? (string) $after : '', empty( $before['exists'] ) || ! is_scalar( $before['value'] ) ? '' : (string) $before['value'] );
		}
		if ( $moved ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( array_unique( $moved ) ) . ': no lo deshago para no borrar ese cambio.', 409 );
		}
		if ( ! $changes ) {
			return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
		}
		$bad = self::undo_target( $changes );
		if ( $bad ) {
			return $bad;
		}
		// Volver a una dirección que ya no abre este sitio lo dejaría inaccesible: se comprueba igual que al cambiarla,
		// en apply_undo() (ya confirmado) y antes de escribir.
		foreach ( array( 'home', 'siteurl' ) as $option ) {
			if ( isset( $changes[ $option ] ) ) {
				if ( '' === $changes[ $option ][1] ) {
					return self::error( 'unreachable', 'No tengo la dirección de antes para regresarla.', 422 );
				}
			}
		}
		$extra = array();
		if ( self::moves_mailbox( $changes ) && self::mailbox_pass() ) {
			$extra['seen']['pass'] = true;
		}
		if ( isset( $changes['new_admin_email'] ) && ! empty( $entry['waiting'] ) ) {
			$extra['seen']['waiting'] = true;
		}
		return array( 'changes' => $changes, 'extra' => $extra );
	}

	/** Lo que el cambio directo no aceptaría (un permiso que no se ofrece, algo que ya no existe), deshacer tampoco. */
	private static function undo_target( array $changes ) {
		if ( isset( $changes['default_role'] ) && ! isset( self::offered_roles()[ $changes['default_role'][1] ] ) ) {
			return self::error( 'value', 'Las cuentas nuevas entraban antes con el permiso de ' . self::role_word( $changes['default_role'][1] ) . ', y WordPress no lo ofrece para eso: no lo regreso. Dime con cuál de estos: ' . self::join( array_map( array( __CLASS__, 'role_word' ), array_keys( self::offered_roles() ) ) ) . '.', 422 );
		}
		foreach ( array( 'default_category', 'default_email_category' ) as $option ) {
			if ( isset( $changes[ $option ] ) && (int) $changes[ $option ][1] > 0 && '' === self::term_name( (int) $changes[ $option ][1] ) ) {
				return self::error( 'gone', 'La categoría de antes ya no existe: no la puedo regresar. Dime cuál quieres.', 409 );
			}
		}
		$page = (int) ( $changes['wp_page_for_privacy_policy'][1] ?? 0 );
		$post = $page > 0 ? get_post( $page ) : null;
		if ( $page > 0 && ( ! $post || ! in_array( (string) $post->post_status, array( 'publish', 'draft' ), true ) ) ) {
			return self::error( 'gone', 'La página de privacidad de antes ya no está (o está en la papelera): no la puedo regresar. Dime cuál quieres.', 409 );
		}
		if ( isset( $changes['WPLANG'] ) && 'en_US' !== self::locale( $changes['WPLANG'][1] ) && ! in_array( (string) $changes['WPLANG'][1], self::languages(), true ) ) {
			return self::error( 'gone', 'El idioma de antes ya no está instalado en tu sitio: no lo puedo regresar. Pídeme el idioma que quieres.', 409 );
		}
		return null;
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		foreach ( array( 'home', 'siteurl' ) as $option ) {
			if ( isset( $plan['changes'][ $option ] ) ) {
				$ok = self::responds( (string) $plan['changes'][ $option ][1], $option );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
			}
		}
		$left  = array();
		$done  = 0;
		if ( self::moves_mailbox( $plan['changes'] ) && false === self::drop_mailbox_pass() ) {
			return self::error( 'undo_failed', 'No pude borrar la contraseña guardada del buzón, así que no regresé nada.', 500 );
		}
		foreach ( array_reverse( array_keys( (array) $entry['after'] ) ) as $option ) {
			if ( 'new_admin_email' === $option ) {
				// Como «Cancelar» en la pantalla de Ajustes generales. Si antes esperaba otro correo, ese pedido no vuelve (el
				// código de su enlace no se guarda): la tarjeta lo dice.
				delete_option( 'adminhash' );
				delete_option( 'new_admin_email' );
				$ok = '' === self::pending_email();
			} else {
				$ok = self::restore( $option, (array) $entry['before'] );
			}
			if ( $ok ) {
				++$done;
			} else {
				$left[] = self::lower( self::field_of( $option, self::fields() )['say'] );
			}
		}
		if ( array_intersect( array( 'category_base', 'tag_base', 'home', 'siteurl' ), array_keys( (array) $entry['after'] ) ) ) {
			self::schedule_flush();
		}
		if ( $left ) {
			return self::error( 'undo_partial', 'No pude regresar ' . self::join( $left ) . ' a como estaba' . ( $done ? '; lo demás sí quedó como antes' : '' ) . '. Revísalo antes de volver a intentarlo.', 500 );
		}
		return array( 'ok' => true, 'hecho' => self::sentences( $plan['changes'], $plan['extra'], true, true )['lines'] );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$says = self::sentences( $plan['changes'], $plan['extra'] );
		$card = array( 'text' => implode( ' ', $says['lines'] ), 'undo' => true, 'details' => self::email_rows( $plan['changes'] ) );
		return '' !== $says['ack'] ? $card + array( 'ack' => true, 'ack_label' => $says['ack'] ) : $card + array( 'ack' => false );
	}

	protected static function undo_card( array $plan ) {
		$says = self::sentences( $plan['changes'], $plan['extra'], true );
		$card = array( 'text' => 'Voy a dejar como estaba antes de mi cambio: ' . implode( ' ', $says['lines'] ), 'undo' => false, 'details' => self::email_rows( $plan['changes'], true ) );
		return '' !== $says['ack'] ? $card + array( 'ack' => true, 'ack_label' => $says['ack'] ) : $card + array( 'ack' => false );
	}

	/**
	 * Una frase por ajuste que cambia, de la diferencia entre lo guardado y lo que quedaría, y la casilla si algo es
	 * delicado. `$undo`: es un deshacer (el correo pendiente se cancela; las listas se dicen enteras). `$done`: es el
	 * resultado. Los correos van completos en la tarjeta que ve la persona y tapados en lo que vuelve al modelo
	 * (shown_text()), menos el que se pidió en esta misma llamada.
	 *
	 * @param array<string,array{0:string,1:string}> $changes Opción => [antes, después].
	 * @return array{lines:string[],ack:string}
	 */
	private static function sentences( array $changes, array $extra = array(), $undo = false, $done = false ) {
		$fields = self::fields();
		$lines  = array();
		$acks   = array();
		$quote  = function ( $text, $none = 'nada' ) {
			return '' !== (string) $text ? '«' . self::clip( (string) $text ) . '»' : $none;
		};
		$veil   = function ( $text ) use ( $quote ) {
			return '' !== (string) $text ? '«' . self::clip( Digitalisimo_AI_Users::shown_text( $text ), 160 ) . '»' : 'nada';
		};
		$given  = $undo || $done ? $veil : $quote;
		$moves  = self::moves_mailbox( $changes );
		foreach ( $fields as $key => $f ) {
			$option = $f['o'];
			if ( ! isset( $changes[ $option ] ) ) {
				continue;
			}
			list( $from, $to ) = $changes[ $option ];
			unset( $changes[ $option ] );
			if ( 'bool' === $f['t'] ) {
				$lines[] = ( self::is_on( $f, $to ) ? $f['on'] : $f['off'] ) . '.';
				if ( 'users_can_register' === $option && self::is_on( $f, $to ) ) {
					$lines[] = '¡Ojo! Cada cuenta nueva entra con el permiso de ' . self::role_word( isset( $changes['default_role'] ) ? (string) $changes['default_role'][1] : (string) get_option( 'default_role' ) ) . ', y los programas que crean cuentas falsas también van a poder registrarse.';
					$acks[]  = 'Sí, entiendo que cualquiera va a poder crear una cuenta en mi sitio.';
				}
				continue;
			}
			if ( 'int' === $f['t'] || 'text' === $f['t'] ) {
				$lines[] = $f['say'] . ': ' . ( '' !== (string) $to ? ( 'int' === $f['t'] ? (int) $to : $given( $to ) ) : 'nada' ) . ' (antes: ' . ( '' !== (string) $from ? ( 'int' === $f['t'] ? (int) $from : $veil( $from ) ) : 'nada' ) . ').';
				continue;
			}
			if ( 'enum' === $f['t'] ) {
				$word    = function ( $stored ) use ( $f ) {
					$found = array_search( (string) $stored, array_map( 'strval', $f['values'] ), true );
					return false === $found ? (string) $stored : $f['words'][ $found ];
				};
				$lines[] = $f['say'] . ' ' . $word( $to ) . ' (antes: ' . $word( $from ) . ').';
				continue;
			}
			switch ( $option ) {
				case 'new_admin_email':
					$lines[] = $undo
						? 'Voy a cancelar el cambio del correo de administración a ' . $veil( $from ) . ' que estaba esperando confirmación: sigue el de hoy.' . ( empty( $extra['seen']['waiting'] ) ? '' : ' El otro correo que esperaba antes no vuelve a quedar pendiente: si lo quieres, hay que pedirlo otra vez.' )
						: 'Voy a pedir que el correo de administración de ' . self::site() . ' sea ' . $given( $to ) . ' (hoy: ' . $veil( $from ) . '). WordPress le manda un mensaje a ese correo y el cambio se hace hasta que alguien abra el enlace de ese mensaje; mientras, sigue el de hoy.';
					break;
				case 'WPLANG':
					$lines[] = 'El idioma de tu sitio va a ser ' . self::language_word( $to ) . ' (antes: ' . self::language_word( $from ) . ').' . ( ! empty( $extra['download'] ) ? ' Antes lo voy a descargar de WordPress.org.' : '' );
					break;
				case 'default_role':
					$lines[] = 'Las cuentas nuevas van a entrar con el permiso de ' . self::role_word( $to ) . ' (antes: ' . self::role_word( $from ) . ').';
					if ( self::powerful( $to ) ) {
						$lines[] = '¡Ojo! Ese permiso deja cambiar cosas de tu sitio, y lo va a tener cada cuenta nueva.';
						$acks[]  = 'Sí, entiendo el permiso que van a tener las cuentas nuevas.';
					}
					break;
				case 'home':
				case 'siteurl':
					$lines[] = ( 'home' === $option ? 'La dirección de tu sitio (la que escriben tus visitantes)' : 'La dirección de WordPress (la del escritorio y sus archivos)' ) . ' va a ser ' . $quote( $to ) . ' (antes: ' . $quote( $from ) . '). Al confirmar, primero compruebo que tu sitio responde en esa dirección; si no responde, no cambio nada. ¡Ojo! Si algo falla después, tu sitio y este escritorio pueden dejar de abrir y habría que arreglarlo desde el servidor; y vas a tener que volver a entrar con tu usuario y tu contraseña.';
					$acks[]  = 'Sí, entiendo que mi sitio podría dejar de abrir.';
					break;
				case 'default_category':
					$lines[] = 'Las entradas nuevas van a quedar en la categoría ' . $quote( self::term_name( (int) $to ), 'de fábrica' ) . ' cuando no elijas otra (antes: ' . $quote( self::term_name( (int) $from ), 'la de fábrica' ) . ').';
					break;
				case 'default_email_category':
					$lines[] = 'Lo que llegue por correo va a quedar en la categoría ' . $quote( self::term_name( (int) $to ), 'de fábrica' ) . ' (antes: ' . $quote( self::term_name( (int) $from ), 'la de fábrica' ) . ').';
					break;
				case 'default_post_format':
					$formats = self::formats();
					$name    = function ( $v ) use ( $formats ) {
						$v = '' === (string) $v || '0' === (string) $v ? 'standard' : (string) $v;
						return '«' . ( $formats[ $v ] ?? $v ) . '»';
					};
					$lines[] = 'El formato de las entradas nuevas va a ser ' . $name( $to ) . ' (antes: ' . $name( $from ) . ').';
					break;
				case 'ping_sites':
					$say     = function ( $text ) {
						$urls = self::lines( $text );
						return $urls ? self::join( array_map( function ( $u ) { return '«' . self::clip( $u ) . '»'; }, array_slice( $urls, 0, 6 ) ) ) . ( count( $urls ) > 6 ? ' y ' . ( count( $urls ) - 6 ) . ' más' : '' ) : 'ninguno';
					};
					$lines[] = 'Cuando publiques, tu sitio va a avisar a: ' . $say( $to ) . ' (antes: ' . $say( $from ) . ').';
					break;
				case 'moderation_keys':
				case 'disallowed_keys':
					$added   = array_values( array_diff( self::lines( $to ), self::lines( $from ) ) );
					$removed = array_values( array_diff( self::lines( $from ), self::lines( $to ) ) );
					$veiled  = $undo || $done;
					$list    = function ( array $items, $veiled ) {
						// Lo que se pidió en esta llamada se dice tal cual; lo guardado, sin correos ni direcciones IP salvo en la
						// tarjeta que ve la persona.
						return self::join( array_map( function ( $i ) use ( $veiled ) { return $veiled && self::personal( $i ) ? Digitalisimo_AI_Users::shown( '«' . self::clip( $i ) . '»', false !== strpos( $i, '@' ) ? '«' . Digitalisimo_AI_Users::masked_email( $i ) . '»' : 'una dirección IP' ) : '«' . self::clip( $i ) . '»'; }, array_slice( $items, 0, 12 ) ) ) . ( count( $items ) > 12 ? ' y ' . ( count( $items ) - 12 ) . ' más' : '' );
					};
					$name    = 'moderation_keys' === $option ? 'la lista de palabras que mandan un comentario a revisión' : 'la lista de palabras que mandan un comentario directo a la papelera';
					$parts   = array();
					if ( $added ) {
						$parts[] = 'agregar a ' . $name . ': ' . $list( $added, $veiled );
					}
					if ( $removed ) {
						$parts[] = ( $added ? 'y quitar de ella: ' : 'quitar de ' . $name . ': ' ) . $list( $removed, true );
					}
					$lines[] = 'Voy a ' . implode( ' ', $parts ) . '.';
					break;
				case 'avatar_default':
					$avatars = self::avatars();
					$lines[] = 'A quien no tiene foto se le va a poner ' . ( $avatars[ $to ] ?? $quote( $to ) ) . ' (antes: ' . ( $avatars[ $from ] ?? $quote( $from ) ) . ').';
					break;
				case 'category_base':
				case 'tag_base':
					$what    = 'category_base' === $option ? 'categorías' : 'etiquetas';
					$default = 'category_base' === $option ? 'category' : 'tag';
					$lines[] = 'Las direcciones de tus ' . $what . ' van a llevar «/' . ( trim( (string) $to, '/' ) ?: $default ) . '/» (antes: «/' . ( trim( (string) $from, '/' ) ?: $default ) . '/»). ¡Ojo! Cambian las direcciones de todas tus ' . $what . ': los enlaces que ya compartiste o que tiene guardados Google pueden dejar de abrir.';
					$acks[]  = 'Sí, entiendo que cambian las direcciones de mis ' . $what . '.';
					break;
				case 'wp_page_for_privacy_policy':
					$page    = (int) $to > 0 ? get_post( (int) $to ) : null;
					$lines[] = ( (int) $to > 0 ? 'La página de la política de privacidad de tu sitio va a ser ' . $quote( self::page_title( (int) $to ) ) : 'Tu sitio se va a quedar sin página de política de privacidad' ) . ' (antes: ' . ( (int) $from > 0 ? $quote( self::page_title( (int) $from ) ) : 'no tenía' ) . ').' . ( $page && 'publish' !== (string) $page->post_status ? ' Esa página está en borrador: sus enlaces no se van a ver hasta que la publiques.' : '' );
					break;
			}
		}
		if ( $moves && ! empty( $extra['seen']['pass'] ) ) {
			// En la misma frase del buzón: cada cambio sigue contando por una (plan() compara cuántos se nombraron).
			$lines[ count( $lines ) - 1 ] .= ' ¡Ojo! La contraseña guardada de ese buzón se borra, para que no se le mande a otro servidor o a otra cuenta' . ( $undo ? '; la de antes no la tengo' : ', y deshacer no la regresa' ) . ': hay que escribirla otra vez en ' . admin_url( 'options-writing.php' ) . '.';
			$acks[]  = 'Sí, entiendo que hay que escribir otra vez la contraseña del buzón.';
		}
		$acks = array_values( array_unique( $acks ) );
		return array( 'lines' => $lines, 'ack' => 1 === count( $acks ) ? $acks[0] : ( $acks ? 'Sí, leí los avisos de esta tarjeta y quiero hacerlo.' : '' ) );
	}

	/** «Ver detalles»: los correos del cambio, completos donde sólo los ve la persona (email_for_person()). */
	private static function email_rows( array $changes, $undo = false ) {
		if ( ! isset( $changes['new_admin_email'] ) ) {
			return array();
		}
		list( $from, $to ) = $changes['new_admin_email'];
		return $undo ? array( array( 'Correo que se cancela', self::email_for_person( $from ) ), array( 'Correo de hoy', self::email_for_person( get_option( 'admin_email' ) ) ) ) : array( array( 'Correo nuevo', self::clip( (string) $to, 160 ) ), array( 'Correo de hoy', self::email_for_person( $from ) ) );
	}

	private static function lower( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : lcfirst( $text );
	}
}
