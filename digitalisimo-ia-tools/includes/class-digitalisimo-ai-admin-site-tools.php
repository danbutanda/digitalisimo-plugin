<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las Herramientas de WordPress desde el Asistente y el MCP del sitio (D-0072: «una limitación es un defecto»): lo de
 * las pantallas Herramientas > Exportar, Importar, Salud del sitio, Exportar datos personales y Borrar datos
 * personales. La Ability `digitalisimo-ia/admin-site-tools` (grupo a pedido `sistema`):
 *
 * - `export` (lee): valida el contenido y los filtros como la pantalla (entradas: categoría, autor, meses y estado;
 *   páginas: autor, meses y estado; medios: meses), cuenta cuánto saldría y devuelve el enlace de descarga del propio
 *   WordPress (`export.php?download=true…`, con los mismos parámetros que manda el formulario). No se guarda ningún
 *   archivo en el servidor. El núcleo sólo pide el permiso `export` para esa descarga (no lleva nonce).
 * - `import` (lee): qué importadores hay, cuál está listo (con su enlace), cuál está apagado y cuál falta instalar
 *   (con el nombre del complemento, que se instala con la herramienta de complementos). La importación en sí pide
 *   subir un archivo y repartir autores en el navegador: aquí sólo se da el enlace y se dice.
 * - `site_health` (lee): el último estado guardado, las pruebas directas corridas aquí mismo (las que harían una
 *   petición de red sólo se nombran) y la información del sitio sin nada privado: fuera lo que el núcleo marca
 *   `private`, lo que parece una clave, los datos de conexión de la base, las rutas del servidor y los tamaños de
 *   carpetas. Mientras corre, ninguna petición sale del servidor (no_network()).
 * - `privacy_requests` (lee): las solicitudes de datos personales, con el correo enmascarado.
 * - `privacy_request_create`: registra una solicitud y manda el correo de confirmación de WordPress. Deshacer la quita
 *   mientras nadie la haya movido.
 * - `privacy_request_complete`: sólo una solicitud que la persona ya confirmó. Exportar: corre los exportadores página
 *   por página en el servidor, como el AJAX del núcleo, que arma el archivo y le manda el enlace por correo. Borrar:
 *   corre los borradores página por página; no tiene vuelta atrás. Las dos piden casilla.
 * - `privacy_request_remove`: quita una solicitud (no borra datos de la persona). Pide casilla: no se deshace.
 *
 * Las funciones del núcleo que terminan esas solicitudes están hechas para AJAX y cierran con wp_send_json_error(),
 * que mata el proceso: todo lo que validan se valida antes (plan()) y, mientras corren, WordPress cree que está en
 * AJAX y su «morir» lanza una excepción que se atrapa aquí (guarded()): sale un 500 con el motivo en llano.
 *
 * El correo de la persona nunca le llega al modelo si no lo escribió él en esa llamada: en las lecturas, los resultados,
 * los errores y la frase de la tarjeta va enmascarado (masked()), y en el registro de cambios no se guarda. Pero quien
 * confirma algo irreversible tiene que saber de quién es: la tarjeta de terminar o quitar dice siempre el número de la
 * solicitud y cuándo se pidió y se confirmó, y en el chat del escritorio «Ver detalles» (que sólo va al navegador de la
 * persona, nunca al modelo) lleva el correo completo y el enlace a la pantalla de WordPress con esa búsqueda. Fuera del
 * chat (el MCP externo: todo lo que se contesta lo lee otro modelo) el correo sigue tapado y el enlace va sin él, y
 * registrar una solicitud con correo de confirmación pide el segundo paso (in_chat()).
 */
final class Digitalisimo_AI_Admin_Site_Tools extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-site-tools';
	const CHANGES     = 'digitalisimo_ai_admin_site_tools_changes';
	const ERR         = 'digitalisimo_ia_admin_site_tools_';
	const ACTIONS     = array( 'privacy_request_create', 'privacy_request_complete', 'privacy_request_remove', 'undo' );
	const READS       = array( 'export', 'import', 'site_health', 'privacy_requests' );
	const DESTRUCTIVE = array( 'privacy_request_complete', 'privacy_request_remove' );
	const WHAT        = 'las solicitudes de datos personales';
	const INPUT       = array( 'action', 'change_id', 'content', 'author', 'category', 'from', 'to', 'status', 'section', 'part', 'type', 'email', 'send_confirmation', 'request_id' );
	const SECTIONS    = array( 'status', 'tests', 'info' );
	/** El tipo de solicitud como lo guarda WordPress. */
	const TYPES       = array( 'export' => 'export_personal_data', 'erase' => 'remove_personal_data' );
	/** El estado de una solicitud: la palabra corta y lo que quiere decir. */
	const STATES      = array(
		'request-pending'   => array( 'pendiente', 'la persona todavía no confirma desde su correo' ),
		'request-confirmed' => array( 'confirmada', 'la persona ya confirmó: se puede terminar' ),
		'request-failed'    => array( 'fallida', 'la persona no confirmó a tiempo' ),
		'request-completed' => array( 'completada', 'ya se atendió' ),
	);
	/** Los importadores que WordPress ofrece (su lista fija; la de WordPress.org no se consulta: es una petición de red). */
	const IMPORTERS   = array(
		'wordpress'   => array( 'WordPress', 'wordpress-importer', 'WordPress Importer', 'entradas, páginas, comentarios, campos, categorías y etiquetas de un archivo de exportación de WordPress' ),
		'blogger'     => array( 'Blogger', 'blogger-importer', 'Blogger Importer', 'entradas, comentarios y usuarios de un blog de Blogger' ),
		'wp-cat2tag'  => array( 'Convertir categorías y etiquetas', 'wpcat2tag-importer', 'Categories and Tags Converter', 'pasar categorías a etiquetas o al revés' ),
		'livejournal' => array( 'LiveJournal', 'livejournal-importer', 'LiveJournal Importer', 'entradas de LiveJournal' ),
		'mt'          => array( 'Movable Type y TypePad', 'movabletype-importer', 'Movable Type and TypePad Importer', 'entradas y comentarios de un blog de Movable Type o TypePad' ),
		'rss'         => array( 'RSS', 'rss-importer', 'RSS Importer', 'entradas de un feed RSS' ),
		'tumblr'      => array( 'Tumblr', 'tumblr-importer', 'Tumblr Importer', 'entradas y medios de Tumblr' ),
	);
	/** Datos de la información del sitio que no salen aunque el núcleo no los marque privados. */
	const INFO_DROP   = array( 'database_user', 'database_host', 'database_name', 'database_prefix', 'dotorg_communication' );
	/** Las partes de la información del sitio, como las pide la persona. */
	const PARTS       = array(
		'wp-core'             => 'wordpress',
		'wp-dropins'          => 'archivos especiales',
		'wp-active-theme'     => 'tema activo',
		'wp-parent-theme'     => 'tema padre',
		'wp-themes-inactive'  => 'temas inactivos',
		'wp-mu-plugins'       => 'complementos obligatorios',
		'wp-plugins-active'   => 'complementos activos',
		'wp-plugins-inactive' => 'complementos inactivos',
		'wp-media'            => 'medios',
		'wp-server'           => 'servidor',
		'wp-database'         => 'base de datos',
		'wp-constants'        => 'constantes',
		'wp-filesystem'       => 'permisos de archivos',
	);
	/** Cuánto corre una pasada de exportadores o borradores (llamadas y segundos); lo que falte, en otra pasada. */
	const PAGES       = 60;
	const SECONDS     = 20;
	/** Dónde va una exportación de datos personales que no cupo en una pasada (meta de la solicitud). */
	const PROGRESS    = '_digitalisimo_ai_export_next';
	/** Dónde va un borrado que no cupo en una pasada: borrador, página y si ya quitó o conservó algo. */
	const ERASING     = '_digitalisimo_ai_erase_next';
	/** El mensaje de la excepción que sustituye al «morir» de WordPress. */
	const STOP        = 'digitalisimo-ai-site-tools-stop';

	/** Peticiones de red que se impidieron en la prueba de salud que está corriendo. */
	private static $blocked = 0;

	public static function definition() {
		return self::ability(
			'Herramientas de WordPress',
			'Las Herramientas de WordPress: exportar e importar contenido, Salud del sitio y solicitudes de datos personales. action export: cuánto saldría y el enlace para bajar el archivo (content: all, posts, pages, media u otro tipo de contenido; filtros author, category, from y to como AAAA-MM, y status). import: qué importadores hay y qué falta; la importación se hace en su pantalla. site_health: section status, tests o info (part: una parte de info). privacy_requests: las solicitudes (type, status). privacy_request_create: type export o erase, email, send_confirmation. privacy_request_complete y privacy_request_remove: request_id, o email y type. undo: change_id o el último.',
			array(
				'content'           => array( 'type' => 'string' ),
				'author'            => array( 'type' => 'string' ),
				'category'          => array( 'type' => 'string' ),
				'from'              => array( 'type' => 'string' ),
				'to'                => array( 'type' => 'string' ),
				'status'            => array( 'type' => 'string' ),
				'section'           => array( 'type' => 'string' ),
				'part'              => array( 'type' => 'string' ),
				'type'              => array( 'type' => 'string' ),
				'email'             => array( 'type' => 'string' ),
				'send_confirmation' => array( 'type' => 'boolean' ),
				'request_id'        => array( 'type' => 'integer' ),
				'change_id'         => array( 'type' => 'string' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Permisos: los mismos que pide cada pantalla.                         */
	/* ------------------------------------------------------------------ */

	protected static function can( $action, array $input ) {
		$privacy = self::may( 'export' ) || self::may( 'erase' );
		switch ( $action ) {
			case 'export':
				return current_user_can( 'export' ) ? true : self::forbidden( 'Exportar el contenido del sitio sólo lo puede hacer quien lo administra, y tu usuario no tiene ese permiso.' );
			case 'import':
				return current_user_can( 'import' ) ? true : self::forbidden( 'Importar contenido al sitio sólo lo puede hacer quien lo administra, y tu usuario no tiene ese permiso.' );
			case 'site_health':
				return current_user_can( 'view_site_health_checks' ) ? true : self::forbidden( 'La salud del sitio sólo la puede ver quien lo administra' . ( is_multisite() ? ' (en una red de sitios, quien administra la red)' : '' ) . ', y tu usuario no tiene ese permiso.' );
			case 'privacy_requests':
			case 'privacy_request_create':
			case 'privacy_request_complete':
			case 'privacy_request_remove':
			case 'undo':
				return $privacy ? true : self::forbidden( 'Las solicitudes de datos personales sólo las puede atender quien administra el sitio' . ( is_multisite() ? ' (en una red de sitios, quien administra la red)' : '' ) . ', y tu usuario no tiene ese permiso.' );
		}
		// Una acción que no existe: quien puede algo de esto recibe el error que dice las válidas.
		return $privacy || current_user_can( 'export' ) || current_user_can( 'import' ) || current_user_can( 'view_site_health_checks' ) ? true : self::forbidden( 'Las herramientas de WordPress sólo las puede usar quien administra el sitio.' );
	}

	/** ¿Puede atender solicitudes de ese tipo? Como las pantallas: borrar pide además poder quitar usuarios. */
	private static function may( $type ) {
		return 'erase' === $type ? current_user_can( 'erase_others_personal_data' ) && current_user_can( 'delete_users' ) : current_user_can( 'export_others_personal_data' );
	}

	/** @return WP_Error|null */
	private static function need( $type ) {
		if ( self::may( $type ) ) {
			return null;
		}
		return self::forbidden( 'erase' === $type ? 'Tu usuario no tiene permiso para borrar los datos personales de otras personas.' : 'Tu usuario no tiene permiso para exportar los datos personales de otras personas.' );
	}

	protected static function read( $action, array $input ) {
		switch ( $action ) {
			case 'export':
				return self::export( $input );
			case 'import':
				return self::import();
			case 'site_health':
				return self::site_health( $input );
		}
		return self::requests( $input );
	}

	/* ------------------------------------------------------------------ */
	/* Exportar.                                                            */
	/* ------------------------------------------------------------------ */

	private static function export( array $input ) {
		$what = self::export_content( $input['content'] ?? '' );
		if ( is_wp_error( $what ) ) {
			return $what;
		}
		$allowed = array( 'posts' => array( 'category', 'author', 'from', 'to', 'status' ), 'pages' => array( 'author', 'from', 'to', 'status' ), 'attachment' => array( 'from', 'to' ) );
		$allowed = $allowed[ $what['key'] ] ?? array();
		$names   = array( 'category' => 'category (categoría)', 'author' => 'author (autor)', 'from' => 'from (desde qué mes)', 'to' => 'to (hasta qué mes)', 'status' => 'status (estado)' );
		foreach ( array_keys( $names ) as $key ) {
			if ( '' !== self::text( $input[ $key ] ?? '' ) && ! in_array( $key, $allowed, true ) ) {
				return self::error( 'filter', 'Para ' . $what['say'] . ( $allowed ? ' sólo sirven estos filtros: ' . self::join( array_values( array_intersect_key( $names, array_flip( $allowed ) ) ) ) . '.' : ' no hay filtros: sale completo. Los filtros son para entradas, páginas y medios.' ) );
			}
		}
		$filters = array();
		$said    = array();
		$query   = array();
		if ( '' !== self::text( $input['category'] ?? '' ) ) {
			$term = self::category( $input['category'] );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
			$filters['category']     = (int) $term->term_id;
			$said['categoria']       = (string) $term->name;
			$query['category__in']   = array( (int) $term->term_id );
		}
		if ( '' !== self::text( $input['author'] ?? '' ) ) {
			$user = self::author( $input['author'] );
			if ( is_wp_error( $user ) ) {
				return $user;
			}
			$filters['author'] = (int) $user->ID;
			$said['autor']     = Digitalisimo_AI_Users::hide_emails( $user->display_name, $user );
			$query['author']   = (int) $user->ID;
		}
		foreach ( array( 'from' => 'desde', 'to' => 'hasta' ) as $key => $word ) {
			if ( '' === self::text( $input[ $key ] ?? '' ) ) {
				continue;
			}
			$month = self::month( $input[ $key ] );
			if ( is_wp_error( $month ) ) {
				return $month;
			}
			$filters[ $key ] = $month;
			$said[ $word ]   = $month;
		}
		if ( isset( $filters['from'], $filters['to'] ) && strcmp( $filters['from'], $filters['to'] ) > 0 ) {
			return self::error( 'dates', 'El mes de inicio (' . $filters['from'] . ') va después del mes final (' . $filters['to'] . '): dalos al revés.' );
		}
		if ( '' !== self::text( $input['status'] ?? '' ) ) {
			$status = self::post_status( $input['status'] );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
			$filters['status'] = $status[0];
			$said['estado']    = $status[1];
		}
		// Los mismos parámetros que manda el formulario de Herramientas > Exportar (el núcleo los lee sin isset()).
		$args = array( 'download' => 'true', 'content' => $what['key'] );
		if ( 'posts' === $what['key'] ) {
			$args += array( 'cat' => $filters['category'] ?? 0, 'post_author' => $filters['author'] ?? 0, 'post_start_date' => $filters['from'] ?? 0, 'post_end_date' => $filters['to'] ?? 0, 'post_status' => $filters['status'] ?? 0 );
		} elseif ( 'pages' === $what['key'] ) {
			$args += array( 'page_author' => $filters['author'] ?? 0, 'page_start_date' => $filters['from'] ?? 0, 'page_end_date' => $filters['to'] ?? 0, 'page_status' => $filters['status'] ?? 0 );
		} elseif ( 'attachment' === $what['key'] ) {
			$args += array( 'attachment_start_date' => $filters['from'] ?? 0, 'attachment_end_date' => $filters['to'] ?? 0 );
		}
		// Cuánto saldría: lo mismo que filtra export_wp() (todo estado menos los borradores automáticos, o el pedido).
		$statuses = array_values( array_diff( array_map( 'strval', (array) get_post_stati() ), array( 'auto-draft' ) ) );
		$query   += array(
			'post_type'              => $what['types'],
			'post_status'            => isset( $filters['status'] ) ? array( $filters['status'] ) : $statuses,
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'orderby'                => 'none',
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$dates = array();
		if ( isset( $filters['from'] ) ) {
			$dates[] = array( 'after' => $filters['from'] . '-01 00:00:00', 'inclusive' => true );
		}
		if ( isset( $filters['to'] ) ) {
			$dates[] = array( 'before' => gmdate( 'Y-m-d', (int) strtotime( '+1 month', (int) strtotime( $filters['to'] . '-01 00:00:00 UTC' ) ) ) . ' 00:00:00', 'inclusive' => false );
		}
		if ( $dates ) {
			$query['date_query'] = $dates;
		}
		$found = new WP_Query( $query );
		$count = (int) $found->found_posts;
		$out   = array( 'contenido' => $what['say'], 'cuantos' => $count );
		if ( $said ) {
			$out['filtros'] = $said;
		}
		if ( $count < 1 ) {
			$out['nota'] = 'Con eso no saldría nada: no hay contenido que cumpla' . ( $said ? ' esos filtros' : '' ) . '. No doy enlace.';
			return $out;
		}
		$out['enlace'] = add_query_arg( $args, admin_url( 'export.php' ) );
		$out['nota']   = 'No guardé ningún archivo en el servidor. El enlace baja el archivo de WordPress (.xml) a la computadora de quien lo abra con su sesión de administrador: dáselo tal cual.' . ( in_array( $what['key'], array( 'all', 'attachment' ), true ) ? '' : ' Además de lo contado, lleva los datos de las imágenes de ese contenido.' ) . ' Las imágenes no van dentro del archivo: sólo sus datos y direcciones.';
		return $out;
	}

	/** @return array{key:string,types:string[],say:string}|WP_Error Qué contenido se exporta, como lo entiende export.php. */
	private static function export_content( $value ) {
		$key   = self::norm( self::text( $value ) );
		$fixed = array(
			'all'        => array( '', 'all', 'todo', 'todos', 'todo el contenido', 'todo el sitio', 'completo' ),
			'posts'      => array( 'posts', 'post', 'entradas', 'entrada', 'blog', 'articulos' ),
			'pages'      => array( 'pages', 'page', 'paginas', 'pagina' ),
			'attachment' => array( 'media', 'medios', 'attachment', 'attachments', 'adjuntos', 'imagenes', 'biblioteca de medios' ),
		);
		$custom = get_post_types( array( '_builtin' => false, 'can_export' => true ), 'objects' );
		$custom = is_array( $custom ) ? array_filter( $custom, 'is_object' ) : array();
		// Un tipo propio que se llame igual que una de las palabras fijas gana por su nombre exacto.
		foreach ( $custom as $type ) {
			if ( '' !== $key && $key === self::norm( (string) $type->name ) ) {
				return array( 'key' => (string) $type->name, 'types' => array( (string) $type->name ), 'say' => '«' . self::clip( (string) ( $type->label ?? $type->name ) ) . '»' );
			}
		}
		foreach ( $fixed as $name => $words ) {
			if ( in_array( $key, $words, true ) ) {
				$all = array_values( array_map( 'strval', (array) get_post_types( array( 'can_export' => true ) ) ) );
				$say = array( 'all' => 'todo el contenido', 'posts' => 'las entradas', 'pages' => 'las páginas', 'attachment' => 'los medios' );
				$one = array( 'posts' => 'post', 'pages' => 'page', 'attachment' => 'attachment' );
				return array( 'key' => $name, 'types' => 'all' === $name ? $all : array( $one[ $name ] ), 'say' => $say[ $name ] );
			}
		}
		$names = array();
		foreach ( $custom as $type ) {
			$names[ (string) $type->name ] = array_values( array_filter( array( (string) ( $type->label ?? '' ), (string) ( $type->labels->singular_name ?? '' ), (string) $type->name ), 'strlen' ) );
		}
		$hits = self::matches( $key, $names );
		if ( 1 === count( $hits ) ) {
			$type = $custom[ $hits[0] ];
			return array( 'key' => (string) $type->name, 'types' => array( (string) $type->name ), 'say' => '«' . self::clip( (string) ( $type->label ?? $type->name ) ) . '»' );
		}
		return self::error( 'content', 'No hay ningún contenido que se pueda exportar y se llame «' . self::clip( self::text( $value ) ) . '»: usa ' . self::join( array_merge( array( 'all (todo)', 'posts (entradas)', 'pages (páginas)', 'media (medios)' ), array_slice( array_keys( $names ), 0, 20 ) ), ' o ' ) . '.' );
	}

	/** @return object|WP_Error La categoría (por nombre o por su nombre corto). */
	private static function category( $value ) {
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) );
		$names = array();
		$byid  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( is_object( $term ) && isset( $term->term_id ) ) {
				$names[ (int) $term->term_id ] = array( (string) $term->name, (string) ( $term->slug ?? '' ) );
				$byid[ (int) $term->term_id ]  = $term;
			}
		}
		$id = self::pick( self::clean( $value ), $names, 'ninguna categoría' );
		return is_wp_error( $id ) ? $id : $byid[ $id ];
	}

	/** @return object|WP_Error La persona del sitio (por su nombre o su nombre de usuario). */
	private static function author( $value ) {
		$text  = self::clean( $value );
		$only  = Digitalisimo_AI_Users::only_number( $text );
		if ( $only ) {
			$user = is_user_member_of_blog( $only ) ? get_user_by( 'id', $only ) : null;
			return $user ? $user : self::error( 'not_found', Digitalisimo_AI_Users::no_number( $only ) );
		}
		$users = get_users( array( 'search' => '*' . $text . '*', 'search_columns' => array( 'user_login', 'user_nicename', 'display_name' ), 'number' => 20, 'fields' => array( 'ID', 'display_name', 'user_login' ) ) );
		$names = array();
		$byid  = array();
		foreach ( is_array( $users ) ? $users : array() as $user ) {
			if ( is_object( $user ) && isset( $user->ID ) ) {
				$names[ (int) $user->ID ] = array( (string) $user->display_name, (string) $user->user_login );
				$byid[ (int) $user->ID ]  = $user;
			}
		}
		// «cuenta 12» es la persona 12; si otra se llama justo así, se pregunta.
		$number = Digitalisimo_AI_Users::by_number( $text );
		$named  = $number && is_user_member_of_blog( $number ) ? get_user_by( 'id', $number ) : null;
		if ( $named ) {
			$names[ $number ] = array( (string) $named->display_name, (string) $named->user_login, $text );
			$byid[ $number ]  = $named;
		}
		$shown = array_map( function ( $user ) { return '«' . self::foreign( $user->display_name, 60, $user ) . '» (su usuario es ' . Digitalisimo_AI_Users::handle( $user ) . ')'; }, $byid );
		$id    = self::numbered( self::pick( $text, $names, 'a ninguna persona de tu sitio', $shown ), $text );
		return is_wp_error( $id ) ? $id : $byid[ $id ];
	}

	/** @return string|WP_Error El mes como lo manda la pantalla: AAAA-MM (de una fecha completa se toma su mes). */
	private static function month( $value ) {
		$text = self::text( $value );
		if ( preg_match( '/^(\d{4})-(\d{1,2})(?:-\d{1,2})?$/', $text, $m ) && checkdate( (int) $m[2], 1, (int) $m[1] ) ) {
			return sprintf( '%04d-%02d', (int) $m[1], (int) $m[2] );
		}
		return self::error( 'dates', '«' . self::clip( $text ) . '» no es un mes: la exportación se filtra por meses completos, como AAAA-MM (por ejemplo 2026-03).' );
	}

	/** @return array{0:string,1:string}|WP_Error El estado como lo guarda WordPress y como se dice. */
	private static function post_status( $value ) {
		$words = array( 'publish' => 'publicado', 'draft' => 'borrador', 'pending' => 'pendiente de revisión', 'private' => 'privado', 'future' => 'programado', 'trash' => 'en la papelera' );
		$alias = array( 'publicado' => 'publish', 'publicados' => 'publish', 'publicada' => 'publish', 'publicadas' => 'publish', 'borrador' => 'draft', 'borradores' => 'draft', 'pendiente' => 'pending', 'pendientes' => 'pending', 'pendiente de revision' => 'pending', 'privado' => 'private', 'privados' => 'private', 'privada' => 'private', 'privadas' => 'private', 'programado' => 'future', 'programados' => 'future', 'programada' => 'future', 'programadas' => 'future', 'papelera' => 'trash', 'en la papelera' => 'trash' );
		$key   = self::norm( self::text( $value ) );
		$key   = $alias[ $key ] ?? $key;
		$valid = array_values( array_map( 'strval', (array) get_post_stati( array( 'internal' => false ) ) ) );
		if ( in_array( $key, $valid, true ) ) {
			return array( $key, $words[ $key ] ?? $key );
		}
		$show = array();
		foreach ( $valid as $name ) {
			$show[] = isset( $words[ $name ] ) ? $name . ' (' . $words[ $name ] . ')' : $name;
		}
		return self::error( 'status', '«' . self::clip( self::text( $value ) ) . '» no es un estado del contenido: usa ' . self::join( array_slice( $show, 0, 12 ), ' o ' ) . '.' );
	}

	/* ------------------------------------------------------------------ */
	/* Importar.                                                            */
	/* ------------------------------------------------------------------ */

	private static function import() {
		self::load_admin( array( 'get_importers' => 'import.php', 'get_plugins' => 'plugin.php' ) );
		$plugins    = function_exists( 'get_plugins' ) ? (array) get_plugins() : array();
		$registered = function_exists( 'get_importers' ) ? (array) get_importers() : array();
		$list       = array();
		$missing    = '';
		foreach ( self::IMPORTERS as $id => $known ) {
			$file = '';
			foreach ( array_keys( $plugins ) as $path ) {
				if ( dirname( (string) $path ) === $known[1] ) {
					$file = (string) $path;
				}
			}
			$active = isset( $registered[ $id ] ) || ( '' !== $file && function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) );
			$row    = array( 'nombre' => $known[0], 'trae' => $known[3], 'complemento' => $known[2], 'slug' => $known[1], 'estado' => $active ? 'listo' : ( '' !== $file ? 'instalado pero apagado' : 'falta instalarlo' ) );
			if ( $active ) {
				$row['enlace'] = admin_url( 'admin.php?import=' . $id );
			}
			if ( 'wordpress' === $id && ! $active ) {
				$missing = '' !== $file
					? 'Para importar un archivo de WordPress el complemento «' . $known[2] . '» ya está instalado, pero apagado: falta activarlo con la herramienta de complementos (digitalisimo-ia/plugins, action activate), con su tarjeta.'
					: 'Para importar un archivo de WordPress falta el complemento «' . $known[2] . '» (slug ' . $known[1] . '): se instala y se activa con la herramienta de complementos (digitalisimo-ia/plugins, action install con ese slug y luego activate), con su tarjeta.';
			}
			$list[] = $row;
		}
		// Los que registró otro complemento (sólo se ven cuando ese complemento los registra en esta petición).
		foreach ( $registered as $id => $data ) {
			if ( isset( self::IMPORTERS[ $id ] ) || ! is_array( $data ) ) {
				continue;
			}
			$list[] = array( 'nombre' => self::safe_text( (string) ( $data[0] ?? $id ), 80 ), 'trae' => self::safe_text( (string) ( $data[1] ?? '' ), 160 ), 'estado' => 'listo', 'enlace' => admin_url( 'admin.php?import=' . rawurlencode( (string) $id ) ) );
		}
		$out = array( 'importadores' => $list, 'pantalla' => admin_url( 'import.php' ) );
		if ( '' !== $missing ) {
			$out['falta'] = $missing;
		}
		$out['nota'] = 'La importación en sí no se hace desde aquí: hay que subir el archivo en el navegador y decir a qué persona del sitio se le asigna cada autor. Dale a la persona el enlace del importador que esté listo y dile eso.';
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Salud del sitio.                                                     */
	/* ------------------------------------------------------------------ */

	private static function site_health( array $input ) {
		$alias   = array( 'estado' => 'status', 'pruebas' => 'tests', 'informacion' => 'info', 'datos' => 'info' );
		$section = self::norm( self::text( $input['section'] ?? '' ) );
		$section = $alias[ $section ] ?? $section;
		if ( '' !== $section && ! in_array( $section, self::SECTIONS, true ) ) {
			return self::error( 'section', 'Esa parte de la salud del sitio no existe: usa ' . self::join( self::SECTIONS, ' o ' ) . '.' );
		}
		if ( '' !== self::text( $input['part'] ?? '' ) && 'info' !== $section ) {
			return self::error( 'section', '«part» sólo sirve con section info.' );
		}
		if ( 'status' !== $section ) {
			// Como WP_Site_Health::wp_cron_scheduled_check(): fuera del escritorio, las pruebas piden sus funciones.
			if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/admin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/admin.php';
			}
			self::load_admin( array( 'WP_Site_Health' => 'class-wp-site-health.php', 'WP_Debug_Data' => 'class-wp-debug-data.php' ) );
		}
		$out = array();
		if ( '' === $section || 'status' === $section ) {
			$out['estado'] = self::health_status();
		}
		if ( '' === $section || 'tests' === $section ) {
			$tests = self::health_tests();
			if ( is_wp_error( $tests ) ) {
				return $tests;
			}
			$out['pruebas'] = $tests;
		}
		if ( 'info' === $section ) {
			$info = self::health_info( self::text( $input['part'] ?? '' ) );
			if ( is_wp_error( $info ) ) {
				return $info;
			}
			$out['informacion'] = $info;
			$out['nota']        = 'No salen los datos privados (claves, conexión de la base de datos, carpetas del servidor) ni el tamaño de las carpetas: eso se ve en la pantalla.';
		} elseif ( '' === $section ) {
			$out['nota'] = 'La información técnica (versiones, servidor, base de datos, complementos) sale con section info.';
		}
		$out['pantalla'] = admin_url( 'site-health.php' );
		return $out;
	}

	/** El último estado que guardó WordPress (lo calcula la pantalla, o solo una vez por semana). */
	private static function health_status() {
		$raw    = get_transient( 'health-check-site-status-result' );
		$counts = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $counts ) ) {
			return array( 'resumen' => 'WordPress todavía no ha guardado un estado: lo calcula al abrir la pantalla Salud del sitio, o solo una vez por semana.' );
		}
		$good     = max( 0, (int) ( $counts['good'] ?? 0 ) );
		$should   = max( 0, (int) ( $counts['recommended'] ?? 0 ) );
		$critical = max( 0, (int) ( $counts['critical'] ?? 0 ) );
		// La misma cuenta que hace la pantalla.
		$total  = $good + $should + $critical * 1.5;
		$failed = $should * 0.5 + $critical * 1.5;
		$score  = $total > 0 ? 100 - (int) ceil( $failed / $total * 100 ) : 100;
		return array( 'resumen' => $score >= 80 && 0 === $critical ? 'bien' : 'debería mejorar', 'bien' => $good, 'recomendadas' => $should, 'criticas' => $critical, 'nota' => 'Es el último estado que guardó WordPress.' );
	}

	/** Las pruebas directas, corridas aquí; las que piden una petición de red sólo se nombran. */
	private static function health_tests() {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae la salud del sitio.', 422 );
		}
		$tests  = WP_Site_Health::get_tests();
		$health = WP_Site_Health::get_instance();
		$found  = array( 'critical' => array(), 'recommended' => array(), 'good' => array() );
		$later  = array();
		$guard  = array( __CLASS__, 'no_network' );
		$level  = ob_get_level();
		add_filter( 'pre_http_request', $guard, PHP_INT_MAX, 3 );
		try {
			foreach ( (array) ( is_array( $tests ) ? ( $tests['direct'] ?? array() ) : array() ) as $key => $test ) {
				if ( ! is_array( $test ) ) {
					continue;
				}
				$label = self::safe_text( (string) ( $test['label'] ?? $key ), 120 );
				// Como la revisión semanal del núcleo: las que piden una petición a este mismo sitio no se corren aquí.
				if ( ! empty( $test['skip_cron'] ) ) {
					$later[] = $label;
					continue;
				}
				$call = null;
				if ( is_string( $test['test'] ?? null ) && method_exists( $health, 'get_test_' . $test['test'] ) && is_callable( array( $health, 'get_test_' . $test['test'] ) ) ) {
					$call = array( $health, 'get_test_' . $test['test'] );
				} elseif ( is_callable( $test['test'] ?? null ) ) {
					$call = $test['test'];
				}
				if ( null === $call ) {
					continue;
				}
				self::$blocked = 0;
				ob_start();
				try {
					$result = apply_filters( 'site_status_test_result', call_user_func( $call ) );
				} catch ( \Throwable $e ) {
					$result = null;
				}
				while ( ob_get_level() > $level ) {
					ob_end_clean();
				}
				if ( self::$blocked || ! is_array( $result ) ) {
					$later[] = $label;
					continue;
				}
				$status = in_array( (string) ( $result['status'] ?? '' ), array( 'critical', 'recommended' ), true ) ? (string) $result['status'] : 'good';
				$title  = self::safe_text( (string) ( $result['label'] ?? $label ), 160 );
				$found[ $status ][] = 'good' === $status ? $title : array( 'que' => $title, 'detalle' => self::safe_text( (string) ( $result['description'] ?? '' ), 320 ) );
			}
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( 'pre_http_request', $guard, PHP_INT_MAX );
		}
		foreach ( (array) ( is_array( $tests ) ? ( $tests['async'] ?? array() ) : array() ) as $key => $test ) {
			$later[] = self::safe_text( (string) ( is_array( $test ) ? ( $test['label'] ?? $key ) : $key ), 120 );
		}
		$out = array(
			'resumen'      => count( $found['critical'] ) . ' críticas, ' . count( $found['recommended'] ) . ' recomendadas y ' . count( $found['good'] ) . ' bien',
			'criticas'     => $found['critical'],
			'recomendadas' => $found['recommended'],
			'bien'         => $found['good'],
		);
		if ( $later ) {
			$out['se_revisan_en_la_pantalla'] = array_values( array_unique( array_filter( $later, 'strlen' ) ) );
			$out['por_que']                   = 'Esas pruebas hacen peticiones por Internet o al propio sitio: aquí no se corren. Se ven al abrir la pantalla Salud del sitio.';
		}
		return $out;
	}

	/** Mientras corren las pruebas y la información del sitio no sale ninguna petición (filtro `pre_http_request`). */
	public static function no_network( $pre = false, $args = array(), $url = '' ) {
		++self::$blocked;
		return new WP_Error( 'digitalisimo_ai_no_network', 'Sin peticiones de red en esta lectura.' );
	}

	/** La información del sitio (WP_Debug_Data) sin nada privado. */
	private static function health_info( $part ) {
		if ( ! class_exists( 'WP_Debug_Data' ) || ! is_callable( array( 'WP_Debug_Data', 'debug_data' ) ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae la información del sitio.', 422 );
		}
		$guard = array( __CLASS__, 'no_network' );
		$level = ob_get_level();
		add_filter( 'pre_http_request', $guard, PHP_INT_MAX, 3 );
		ob_start();
		try {
			$info = WP_Debug_Data::debug_data();
		} catch ( \Throwable $e ) {
			$info = null;
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( 'pre_http_request', $guard, PHP_INT_MAX );
		}
		if ( ! is_array( $info ) ) {
			return self::error( 'unavailable', 'No pude leer la información del sitio: algo de tu sitio falló al armarla. Se ve en la pantalla Salud del sitio.', 422 );
		}
		$sections = array();
		$names    = array();
		foreach ( $info as $key => $section ) {
			// Fuera lo privado entero y las carpetas con sus tamaños (rutas del servidor, y medirlas es lento).
			if ( ! is_array( $section ) || ! empty( $section['private'] ) || 'wp-paths-sizes' === $key || empty( $section['fields'] ) || ! is_array( $section['fields'] ) ) {
				continue;
			}
			$sections[ (string) $key ] = $section;
			$names[ (string) $key ]    = array_values( array_filter( array( self::PARTS[ $key ] ?? '', (string) $key, (string) preg_replace( '/^wp-/', '', (string) $key ), self::safe_text( (string) ( $section['label'] ?? '' ), 80 ) ), 'strlen' ) );
		}
		$max = 20;
		if ( '' !== $part ) {
			$shown = array();
			foreach ( $names as $key => $aliases ) {
				$shown[ $key ] = '«' . $aliases[0] . '»';
			}
			$one = self::pick( $part, $names, 'ninguna parte de la información del sitio', $shown );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$sections = array( $one => $sections[ $one ] );
			$max      = 100;
		}
		$out = array();
		foreach ( $sections as $key => $section ) {
			$rows = array();
			$more = 0;
			foreach ( $section['fields'] as $name => $field ) {
				$row = self::info_field( (string) $name, $field );
				if ( null === $row ) {
					continue;
				}
				if ( count( $rows ) >= $max ) {
					++$more;
					continue;
				}
				$rows[ $row[0] ] = $row[1];
			}
			if ( ! $rows ) {
				continue;
			}
			$entry = array( 'parte' => self::PARTS[ $key ] ?? (string) preg_replace( '/^wp-/', '', $key ), 'titulo' => self::safe_text( (string) ( $section['label'] ?? $key ), 80 ), 'datos' => $rows );
			if ( $more ) {
				$entry['y_mas'] = $more . ' más: pídela sola con part.';
			}
			$out[] = $entry;
		}
		return $out;
	}

	/** @return array{0:string,1:string}|null Un dato de la información del sitio (etiqueta y valor), o null si no debe salir. */
	private static function info_field( $name, $field ) {
		if ( ! is_array( $field ) || ! empty( $field['private'] ) || in_array( $name, self::INFO_DROP, true ) ) {
			return null;
		}
		$label = self::safe_text( (string) ( $field['label'] ?? $name ), 80 );
		$T     = 'Digitalisimo_AI_Assistant_Tools';
		if ( $T::is_secret( $name ) || $T::is_secret( str_replace( ' ', '_', $label ) ) ) {
			return null;
		}
		$value = $field['value'] ?? '';
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $k => $v ) {
				$parts[] = ( is_string( $k ) ? $k . ': ' : '' ) . ( is_scalar( $v ) ? (string) $v : (string) wp_json_encode( $v ) );
			}
			$value = implode( ', ', $parts );
		}
		$value = is_bool( $value ) ? ( $value ? 'sí' : 'no' ) : ( is_scalar( $value ) ? (string) $value : '' );
		$plain = trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
		// Una ruta del servidor, un correo, una dirección IP o algo con forma de clave: el dato no sale.
		if ( self::has_path( $plain ) || preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $plain ) || preg_match( '/\b\d{1,3}(?:\.\d{1,3}){3}\b/', $plain ) || preg_match( '/[A-Za-z0-9_\-]{32,}/', $plain ) ) {
			return null;
		}
		return array( '' !== $label ? $label : $name, self::safe_text( $plain, 200 ) );
	}

	/** ¿Lleva una ruta absoluta del servidor? */
	private static function has_path( $text ) {
		$text = (string) preg_replace( '~https?://\S+~i', '', (string) $text );
		foreach ( self::roots() as $root ) {
			if ( false !== strpos( $text, $root ) ) {
				return true;
			}
		}
		return (bool) preg_match( self::path_pattern(), $text );
	}

	private static function path_pattern() {
		return '~(?<![\w:/.])/(?:[\w.\-]+/)+[\w.\-]*|\b[A-Za-z]:\\\\[^\s"\'<>]+~';
	}

	/** Las carpetas del sitio en el servidor. */
	private static function roots() {
		$roots = array();
		foreach ( array( defined( 'ABSPATH' ) ? ABSPATH : '', defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '', defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '' ) as $dir ) {
			$dir = rtrim( (string) $dir, '/\\' );
			if ( strlen( $dir ) > 3 ) {
				$roots[] = $dir;
			}
		}
		return array_values( array_unique( $roots ) );
	}

	/** Un texto de WordPress para el modelo: sin etiquetas, sin rutas del servidor, sin correos ni claves, y recortado. */
	private static function safe_text( $text, $max = 200 ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		foreach ( self::roots() as $root ) {
			$text = (string) preg_replace( '~' . preg_quote( $root, '~' ) . '[^\s"\'<>,;)]*~', '(una carpeta del servidor)', $text );
		}
		$text = (string) preg_replace( self::path_pattern(), '(una carpeta del servidor)', $text );
		$text = self::hide_emails( $text );
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::scrub( $text ), $max );
	}

	/* ------------------------------------------------------------------ */
	/* Solicitudes de datos personales: leer.                               */
	/* ------------------------------------------------------------------ */

	/** Primera letra, puntos y el dominio: lo único del correo de una persona que ve el modelo. */
	public static function masked( $email ) {
		$email = trim( (string) $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at || 0 === $at ) {
			return '•••';
		}
		$first = function_exists( 'mb_substr' ) ? mb_substr( $email, 0, 1, 'UTF-8' ) : substr( $email, 0, 1 );
		return $first . '•••' . substr( $email, $at );
	}

	/** Un texto con todos los correos que lleve, enmascarados. */
	private static function hide_emails( $text ) {
		return (string) preg_replace_callback(
			'/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
			function ( $m ) {
				return self::masked( $m[0] );
			},
			(string) $text
		);
	}

	/** Lo que escribió el modelo en una clave de texto, o '' (un arreglo no es un texto). */
	private static function text( $value ) {
		return is_scalar( $value ) && ! is_bool( $value ) ? trim( (string) $value ) : '';
	}

	/** @return string|WP_Error `export` o `erase`. */
	private static function type( $value ) {
		$key   = self::norm( self::text( $value ) );
		$alias = array(
			'export' => array( 'export', 'exportar', 'copia', 'descargar', 'export_personal_data', 'exportacion' ),
			'erase'  => array( 'erase', 'borrar', 'eliminar', 'remove', 'delete', 'remove_personal_data', 'borrado' ),
		);
		foreach ( $alias as $type => $words ) {
			if ( in_array( $key, $words, true ) ) {
				return $type;
			}
		}
		return self::error( 'value', ( '' === $key ? 'Falta type' : '«' . self::clip( self::text( $value ) ) . '» no sirve para type' ) . ': usa export (mandarle a la persona una copia de sus datos) o erase (borrar sus datos).' );
	}

	/** El tipo (`export` o `erase`) de una solicitud guardada, o ''. */
	private static function type_of( $post ) {
		$type = array_search( (string) ( $post->post_name ?? '' ), self::TYPES, true );
		return false === $type ? '' : (string) $type;
	}

	private static function type_word( $type ) {
		return 'erase' === $type ? 'borrar sus datos personales' : 'recibir una copia de sus datos personales';
	}

	/** Las solicitudes guardadas (las más nuevas primero); con correo, sólo las de ese correo. */
	private static function all_requests( $email = '' ) {
		$args = array( 'post_type' => 'user_request', 'post_status' => array_keys( self::STATES ), 'posts_per_page' => 200, 'orderby' => 'date', 'order' => 'DESC' );
		if ( '' !== $email ) {
			$args['title'] = $email;
		}
		$posts = get_posts( $args );
		$out   = array();
		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
			if ( is_object( $post ) && 'user_request' === ( $post->post_type ?? '' ) && '' !== self::type_of( $post ) && ( '' === $email || 0 === strcasecmp( (string) $post->post_title, $email ) ) ) {
				$out[] = $post;
			}
		}
		return $out;
	}

	private static function requests( array $input ) {
		$type = '';
		if ( '' !== self::text( $input['type'] ?? '' ) ) {
			$type = self::type( $input['type'] );
			if ( is_wp_error( $type ) ) {
				return $type;
			}
			$deny = self::need( $type );
			if ( $deny ) {
				return $deny;
			}
		}
		$state = '';
		if ( '' !== self::text( $input['status'] ?? '' ) ) {
			$key = self::norm( self::text( $input['status'] ) );
			foreach ( self::STATES as $status => $words ) {
				if ( in_array( $key, array( $words[0], $status, str_replace( 'request-', '', $status ), rtrim( $words[0], 'a' ) . 'o', $words[0] . 's' ), true ) ) {
					$state = $status;
				}
			}
			if ( '' === $state ) {
				return self::error( 'status', '«' . self::clip( self::text( $input['status'] ) ) . '» no es un estado de solicitud: usa ' . self::join( array_column( self::STATES, 0 ), ' o ' ) . '.' );
			}
		}
		$rows  = array();
		$total = 0;
		foreach ( self::all_requests() as $post ) {
			$kind = self::type_of( $post );
			if ( ! self::may( $kind ) || ( '' !== $type && $kind !== $type ) || ( '' !== $state && $post->post_status !== $state ) ) {
				continue;
			}
			++$total;
			if ( count( $rows ) < 50 ) {
				$rows[] = self::shown( $post );
			}
		}
		$out = array( 'solicitudes' => $rows, 'total' => $total );
		if ( $total > count( $rows ) ) {
			$out['aviso'] = 'Sólo van las 50 más nuevas: filtra con type o status.';
		}
		$out['nota'] = 'El correo de cada persona va tapado. Una solicitud pendiente espera a que la persona abra el enlace de su correo; una confirmada se termina con action privacy_request_complete y su request_id.';
		$out['pantallas'] = array( 'exportar' => admin_url( 'export-personal-data.php' ), 'borrar' => admin_url( 'erase-personal-data.php' ) );
		return $out;
	}

	/** Una solicitud como se le dice al modelo: sin el correo completo. */
	private static function shown( $post ) {
		$state = self::STATES[ (string) $post->post_status ] ?? array( (string) $post->post_status, '' );
		$row   = array(
			'request_id' => (int) $post->ID,
			'tipo'       => 'erase' === self::type_of( $post ) ? 'borrar' : 'exportar',
			'estado'     => $state[0],
			'quiere_decir' => $state[1],
			'correo'     => self::masked( (string) $post->post_title ),
			'pedida'     => self::day( strtotime( (string) ( $post->post_date_gmt ?? '' ) . ' UTC' ) ),
		);
		foreach ( array( 'confirmada' => '_wp_user_request_confirmed_timestamp', 'completada' => '_wp_user_request_completed_timestamp' ) as $word => $meta ) {
			$time = (int) get_post_meta( $post->ID, $meta, true );
			if ( $time > 0 ) {
				$row[ $word ] = self::day( $time );
			}
		}
		return $row;
	}

	private static function day( $time ) {
		return $time ? wp_date( 'Y-m-d H:i', (int) $time ) : '';
	}

	/**
	 * La solicitud de la que habla la llamada: por `request_id`, o por `email` y `type`.
	 *
	 * @param bool $confirmed Entre varias del mismo correo y tipo, la confirmada (la que se puede terminar).
	 * @return object|WP_Error
	 */
	private static function find( array $input, $confirmed = false ) {
		$id = is_scalar( $input['request_id'] ?? '' ) ? absint( $input['request_id'] ?? 0 ) : 0;
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! is_object( $post ) || 'user_request' !== ( $post->post_type ?? '' ) || '' === self::type_of( $post ) || ! isset( self::STATES[ (string) $post->post_status ] ) ) {
				return self::error( 'not_found', 'No encontré esa solicitud de datos personales. Las que hay salen con action privacy_requests.', 404 );
			}
			return $post;
		}
		$email = sanitize_email( self::text( $input['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return self::error( 'value', 'Hace falta decir cuál solicitud: su request_id (sale con action privacy_requests), o el correo completo de la persona con type.' );
		}
		$type = self::type( $input['type'] ?? '' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$hits = array();
		foreach ( self::all_requests( $email ) as $post ) {
			if ( self::type_of( $post ) === $type ) {
				$hits[] = $post;
			}
		}
		if ( $confirmed && count( $hits ) > 1 ) {
			$ready = array_values(
				array_filter(
					$hits,
					function ( $post ) {
						return 'request-confirmed' === $post->post_status;
					}
				)
			);
			$hits  = 1 === count( $ready ) ? $ready : $hits;
		}
		if ( ! $hits ) {
			return self::error( 'not_found', 'No hay ninguna solicitud para ' . self::type_word( $type ) . ' con ese correo. Las que hay salen con action privacy_requests.', 404 );
		}
		if ( count( $hits ) > 1 ) {
			$list = array();
			foreach ( array_slice( $hits, 0, 8 ) as $post ) {
				$list[] = 'la ' . (int) $post->ID . ' (' . ( self::STATES[ (string) $post->post_status ][0] ?? '' ) . ')';
			}
			return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' solicitudes así con ese correo: ' . self::join( $list ) . '. Hace falta saber cuál es: dame su request_id.' );
		}
		return $hits[0];
	}

	/* ------------------------------------------------------------------ */
	/* Solicitudes de datos personales: el plan de cada cambio.             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		switch ( is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '' ) {
			case 'privacy_request_create':
				return self::plan_create( $input );
			case 'privacy_request_complete':
				return self::plan_complete( $input );
			case 'privacy_request_remove':
				return self::plan_remove( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( self::READS, self::ACTIONS ), ' o ' ) . '.' );
	}

	private static function plan_create( array $input ) {
		$type = self::type( $input['type'] ?? '' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$deny = self::need( $type );
		if ( $deny ) {
			return $deny;
		}
		$email = sanitize_email( self::text( $input['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return self::error( 'value', 'Hace falta el correo completo de la persona (por ejemplo nombre@ejemplo.com).' );
		}
		$send = array_key_exists( 'send_confirmation', $input ) ? self::yes_no( $input['send_confirmation'] ) : true;
		if ( null === $send ) {
			return self::error( 'value', 'send_confirmation es true (mandarle el correo para que confirme) o false (dejarla confirmada sin preguntarle).' );
		}
		// Lo mismo que revisa wp_create_user_request(): una igual sin terminar.
		foreach ( self::all_requests( $email ) as $post ) {
			if ( self::type_of( $post ) === $type && in_array( (string) $post->post_status, array( 'request-pending', 'request-confirmed' ), true ) ) {
				return self::error( 'duplicate', 'Ya hay una solicitud igual sin terminar para ese correo: la ' . (int) $post->ID . ', ' . self::STATES[ (string) $post->post_status ][0] . ' (' . self::STATES[ (string) $post->post_status ][1] . '). Termínala o quítala antes de registrar otra.' );
			}
		}
		if ( ! function_exists( 'wp_create_user_request' ) || ! function_exists( 'wp_send_user_request' ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae las solicitudes de datos personales.', 422 );
		}
		return array( 'do' => 'create', 'type' => $type, 'email' => $email, 'send' => (bool) $send );
	}

	private static function plan_complete( array $input ) {
		$post = self::find( $input, true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type = self::type_of( $post );
		$deny = self::need( $type );
		if ( $deny ) {
			return $deny;
		}
		$status = (string) $post->post_status;
		if ( 'request-pending' === $status ) {
			return self::error( 'pending', 'Esa solicitud todavía no la confirma la persona: tiene que abrir el enlace del correo que le llegó. Hasta entonces no se puede terminar.' );
		}
		if ( 'request-completed' === $status ) {
			return self::error( 'nothing', 'Esa solicitud ya está terminada: no hay nada más que hacer.' );
		}
		if ( 'request-confirmed' !== $status ) {
			return self::error( 'failed_request', 'La persona no confirmó esa solicitud a tiempo y ya no se puede terminar: quítala y registra otra.' );
		}
		$email = (string) $post->post_title;
		if ( ! is_email( $email ) ) {
			return self::error( 'value', 'Esa solicitud no tiene un correo válido: no se puede terminar. Quítala y registra otra.', 422 );
		}
		self::load_admin( array( 'wp_privacy_process_personal_data_export_page' => 'privacy-tools.php' ) );
		$export = 'export' === $type;
		if ( ! function_exists( $export ? 'wp_privacy_process_personal_data_export_page' : 'wp_privacy_process_personal_data_erasure_page' ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae lo que termina las solicitudes de datos personales.', 422 );
		}
		$workers = apply_filters( $export ? 'wp_privacy_personal_data_exporters' : 'wp_privacy_personal_data_erasers', array() );
		$name    = $export ? 'exporter_friendly_name' : 'eraser_friendly_name';
		if ( ! is_array( $workers ) || ! $workers ) {
			return self::error( 'unavailable', $export ? 'En tu sitio no hay nada registrado que sepa reunir datos personales: no se puede armar el archivo.' : 'En tu sitio no hay nada registrado que sepa borrar datos personales.', 422 );
		}
		foreach ( $workers as $worker ) {
			if ( ! is_array( $worker ) || ! isset( $worker[ $name ] ) || ! isset( $worker['callback'] ) || ! is_callable( $worker['callback'] ) ) {
				return self::error( 'unavailable', 'Un complemento de tu sitio registró mal su parte de los datos personales' . ( is_array( $worker ) && is_scalar( $worker[ $name ] ?? null ) ? ' («' . self::safe_text( (string) $worker[ $name ], 60 ) . '»)' : '' ) . ': así WordPress no puede terminar la solicitud. Hay que arreglar o apagar ese complemento.', 422 );
			}
		}
		if ( $export ) {
			// Lo que wp_privacy_generate_personal_data_export_file() revisa antes de morir.
			if ( ! class_exists( 'ZipArchive' ) ) {
				return self::error( 'unavailable', 'El servidor de tu sitio no puede armar archivos comprimidos (le falta la extensión Zip de PHP): pídesela a tu hosting. Sin eso WordPress no puede armar la copia de los datos.', 422 );
			}
			$dir = function_exists( 'wp_privacy_exports_dir' ) ? (string) wp_privacy_exports_dir() : '';
			$at  = rtrim( $dir, '/\\' );
			// La carpeta existe y se puede escribir, o no existe todavía y se puede crear en la de arriba.
			$can = '' !== $at && ( is_dir( $at ) ? self::writable( $at ) : ( is_dir( dirname( $at ) ) && self::writable( dirname( $at ) ) ) );
			if ( ! $can ) {
				return self::error( 'unavailable', 'WordPress no puede escribir en la carpeta donde arma las copias de datos personales (dentro de la carpeta de subidas): revisa los permisos de esa carpeta con tu hosting.', 422 );
			}
		}
		return array( 'do' => 'complete', 'type' => $type, 'request' => (int) $post->ID, 'status' => $status, 'email' => $email, 'given' => self::gave( $input, $email ) ) + self::dates( $post );
	}

	private static function plan_remove( array $input ) {
		$post = self::find( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type = self::type_of( $post );
		$deny = self::need( $type );
		if ( $deny ) {
			return $deny;
		}
		return array( 'do' => 'remove', 'type' => $type, 'request' => (int) $post->ID, 'status' => (string) $post->post_status, 'email' => (string) $post->post_title, 'given' => self::gave( $input, (string) $post->post_title ) ) + self::dates( $post );
	}

	/** ¿La persona escribió ese mismo correo en esta llamada? (sólo entonces la tarjeta lo dice completo). */
	private static function gave( array $input, $email ) {
		return '' !== $email && 0 === strcasecmp( sanitize_email( self::text( $input['email'] ?? '' ) ), (string) $email );
	}

	/** Cuándo se pidió y cuándo la confirmó la persona (0: no hay fecha guardada): lo que la tarjeta dice de la solicitud. */
	private static function dates( $post ) {
		return array( 'asked' => (int) strtotime( (string) ( $post->post_date_gmt ?? '' ) . ' UTC' ), 'confirmed' => (int) get_post_meta( $post->ID, '_wp_user_request_confirmed_timestamp', true ) );
	}

	private static function writable( $dir ) {
		return function_exists( 'wp_is_writable' ) ? wp_is_writable( $dir ) : is_writable( $dir );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( (string) ( $plan['do'] ?? '' ) ) {
			case 'create':
				return self::apply_create( $plan );
			case 'complete':
				return 'export' === $plan['type'] ? self::run_export( $plan ) : self::run_erase( $plan );
			case 'remove':
				return self::apply_remove( $plan );
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	private static function apply_create( array $plan ) {
		$status = $plan['send'] ? 'pending' : 'confirmed';
		$mask   = self::masked( $plan['email'] );
		// La copia para deshacer no lleva el correo: sólo cuál solicitud es y cómo nació.
		$id      = self::begin( array( 'kind' => 'create', 'type' => $plan['type'], 'request' => 0, 'status' => 'request-' . $status ) );
		$request = wp_create_user_request( $plan['email'], self::TYPES[ $plan['type'] ], array(), $status );
		if ( is_wp_error( $request ) || ! $request ) {
			// No se escribió nada: es un «no se hizo».
			self::drop( $id );
			$code = is_wp_error( $request ) ? (string) $request->get_error_code() : '';
			return self::error( 'duplicate_request' === $code ? 'duplicate' : 'create_failed', 'duplicate_request' === $code ? 'Ya hay una solicitud igual sin terminar para ese correo. No registré otra.' : 'WordPress no pudo registrar la solicitud. No se registró nada.', 422 );
		}
		$request = (int) $request;
		self::update_entry( $id, array( 'request' => $request ) );
		if ( $plan['send'] ) {
			$sent = wp_send_user_request( $request );
			if ( true !== $sent ) {
				// Sin el correo la persona nunca podría confirmar: la solicitud no se deja a medias.
				wp_delete_post( $request, true );
				$gone = ! get_post( $request );
				if ( $gone ) {
					self::drop( $id );
				} else {
					self::done( $id );
				}
				return self::failed( 'No pude mandar el correo de confirmación: revisa que tu sitio pueda enviar correos', $gone, 'la solicitud quedó registrada sin que le llegara el correo' );
			}
		}
		self::done( $id );
		$what = 'erase' === $plan['type'] ? 'borrar los datos personales de ' . $mask : 'mandarle a ' . $mask . ' una copia de sus datos personales';
		return array(
			'ok'         => true,
			'change_id'  => $id,
			'request_id' => $request,
			'hecho'      => 'Registré la solicitud para ' . $what . '.' . ( $plan['send'] ? ' Le mandé el correo para que confirme.' : ' Quedó confirmada sin preguntarle: no se le mandó ningún correo.' ),
			'nota'       => $plan['send'] ? 'Todavía no se hace nada con sus datos: cuando la persona confirme desde su correo, se termina con action privacy_request_complete. Se puede deshacer con action undo mientras no confirme.' : 'Se termina con action privacy_request_complete. Se puede deshacer con action undo mientras nadie la mueva.',
		);
	}

	private static function apply_remove( array $plan ) {
		wp_delete_post( (int) $plan['request'], true );
		if ( get_post( (int) $plan['request'] ) ) {
			return self::error( 'apply_failed', 'No pude quitar la solicitud: sigue en tu sitio.', 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Quité la solicitud de ' . self::masked( $plan['email'] ) . ' para ' . self::type_word( $plan['type'] ) . '. No se borró ningún dato de la persona.' );
	}

	/** Reúne los datos con los exportadores, página por página; el núcleo arma el archivo y manda el enlace. */
	private static function run_export( array $plan ) {
		$id    = (int) $plan['request'];
		$email = (string) $plan['email'];
		$mask  = self::masked( $email );
		$again = ' La solicitud sigue confirmada: se puede volver a intentar.';
		$out   = self::guarded(
			function () use ( $id, $email, $again ) {
				$workers = (array) apply_filters( 'wp_privacy_personal_data_exporters', array() );
				$keys    = array_keys( $workers );
				$total   = count( $keys );
				list( $index, $page ) = self::progress( $id, $total );
				$calls = 0;
				$start = time();
				while ( $index <= $total ) {
					if ( $calls >= self::PAGES || time() - $start >= self::SECONDS ) {
						update_post_meta( $id, self::PROGRESS, $index . ':' . $page );
						return array( 'ok' => true, 'terminado' => false, 'hecho' => 'Reuní una parte de los datos, pero son muchos y no terminé en esta pasada. Todavía no se manda nada.', 'nota' => 'Repite la misma acción para seguir donde me quedé.' );
					}
					$key      = $keys[ $index - 1 ];
					$response = call_user_func( $workers[ $key ]['callback'], $email, $page );
					++$calls;
					if ( is_wp_error( $response ) || ! is_array( $response ) || ! isset( $response['data'] ) || ! is_array( $response['data'] ) || ! array_key_exists( 'done', $response ) ) {
						return self::error( 'exporter_failed', 'Una parte de tu sitio («' . self::safe_text( (string) ( $workers[ $key ]['exporter_friendly_name'] ?? $key ), 60 ) . '») no entregó los datos como WordPress los pide. No se mandó nada.' . $again, 500 );
					}
					$response = apply_filters( 'wp_privacy_personal_data_export_page', $response, $index, $email, $page, $id, true, $key );
					if ( is_wp_error( $response ) || ! is_array( $response ) ) {
						return self::error( 'exporter_failed', 'WordPress no pudo juntar los datos de «' . self::safe_text( (string) ( $workers[ $key ]['exporter_friendly_name'] ?? $key ), 60 ) . '». No se mandó nada.' . $again, 500 );
					}
					if ( ! empty( $response['done'] ) ) {
						++$index;
						$page = 1;
					} else {
						++$page;
					}
				}
				delete_post_meta( $id, self::PROGRESS );
				return true;
			},
			array(
				array( 'wp_privacy_personal_data_export_page', 'wp_privacy_process_personal_data_export_page', 10, 7 ),
				array( 'wp_privacy_personal_data_export_file', 'wp_privacy_generate_personal_data_export_file', 10, 1 ),
			),
			'No pude terminar de armar la copia de los datos',
			$again,
			$email
		);
		if ( true !== $out ) {
			if ( is_wp_error( $out ) ) {
				// Lo que quedó a medias no se retoma: la siguiente pasada empieza de nuevo (el núcleo vacía lo reunido).
				delete_post_meta( $id, self::PROGRESS );
			}
			return $out;
		}
		$post = get_post( $id );
		if ( ! is_object( $post ) || 'request-completed' !== $post->post_status ) {
			return self::error( 'apply_failed', 'Reuní los datos, pero WordPress no dejó la solicitud como terminada: no puedo asegurar que el correo con el enlace haya salido. Revísala en la pantalla de exportar datos personales.', 500 );
		}
		return array( 'ok' => true, 'terminado' => true, 'hecho' => 'Reuní los datos personales de ' . $mask . ' y le mandé por correo el enlace para descargarlos. La solicitud quedó terminada.', 'nota' => 'El enlace del correo sirve unos días: después WordPress borra el archivo solo. Esto no se puede deshacer.' );
	}

	/** Corre los borradores, página por página. Lo borrado no regresa. */
	private static function run_erase( array $plan ) {
		$id       = (int) $plan['request'];
		$email    = (string) $plan['email'];
		$mask     = self::masked( $email );
		$again    = ' Puede que una parte de sus datos ya se haya borrado. La solicitud sigue sin terminar: se puede volver a intentar.';
		$removed  = false;
		$retained = false;
		$notes    = array();
		$out      = self::guarded(
			function () use ( $id, $email, $again, &$removed, &$retained, &$notes ) {
				$workers = (array) apply_filters( 'wp_privacy_personal_data_erasers', array() );
				$keys    = array_keys( $workers );
				$total   = count( $keys );
				// Lo que no cupo en la pasada anterior sigue donde se quedó: empezar siempre de nuevo no terminaría nunca
				// si las primeras páginas son de datos que se conservan.
				list( $index, $page, $removed, $retained ) = self::erasing( $id, $total );
				$calls = 0;
				$start = time();
				while ( $index <= $total ) {
					if ( $calls >= self::PAGES || time() - $start >= self::SECONDS ) {
						update_post_meta( $id, self::ERASING, $index . ':' . $page . ':' . (int) $removed . ':' . (int) $retained );
						return array( 'ok' => true, 'terminado' => false, 'hecho' => 'Borré una parte de los datos, pero son muchos y no terminé en esta pasada. La solicitud sigue sin terminar.', 'nota' => 'Repite la misma acción para seguir. Lo que ya se borró no regresa.' );
					}
					$key      = $keys[ $index - 1 ];
					$response = call_user_func( $workers[ $key ]['callback'], $email, $page );
					++$calls;
					if ( is_wp_error( $response ) || ! is_array( $response ) || ! array_key_exists( 'items_removed', $response ) || ! array_key_exists( 'items_retained', $response ) || ! isset( $response['messages'] ) || ! is_array( $response['messages'] ) || ! array_key_exists( 'done', $response ) ) {
						return self::error( 'eraser_failed', 'Una parte de tu sitio («' . self::safe_text( (string) ( $workers[ $key ]['eraser_friendly_name'] ?? $key ), 60 ) . '») no contestó como WordPress lo pide.' . $again, 500 );
					}
					$removed  = $removed || ! empty( $response['items_removed'] );
					$retained = $retained || ! empty( $response['items_retained'] );
					foreach ( $response['messages'] as $message ) {
						if ( is_scalar( $message ) && count( $notes ) < 20 ) {
							$notes[] = str_ireplace( $email, self::masked( $email ), self::safe_text( (string) $message, 200 ) );
						}
					}
					$response = apply_filters( 'wp_privacy_personal_data_erasure_page', $response, $index, $email, $page, $id, $key );
					if ( is_wp_error( $response ) || ! is_array( $response ) ) {
						return self::error( 'eraser_failed', 'WordPress no pudo terminar el borrado en «' . self::safe_text( (string) ( $workers[ $key ]['eraser_friendly_name'] ?? $key ), 60 ) . '».' . $again, 500 );
					}
					if ( ! empty( $response['done'] ) ) {
						++$index;
						$page = 1;
					} else {
						++$page;
					}
				}
				delete_post_meta( $id, self::ERASING );
				return true;
			},
			array(
				array( 'wp_privacy_personal_data_erasure_page', 'wp_privacy_process_personal_data_erasure_page', 10, 5 ),
				array( 'wp_privacy_personal_data_erased', '_wp_privacy_send_erasure_fulfillment_notification', 10, 1 ),
			),
			'No pude terminar el borrado',
			$again,
			$email
		);
		$facts = array( 'se_quitaron_datos' => $removed, 'se_conservaron_datos' => $retained ) + ( $notes ? array( 'avisos' => array_values( array_unique( $notes ) ) ) : array() );
		if ( is_array( $out ) ) {
			return $out + $facts;
		}
		if ( true !== $out ) {
			// Lo que falló a medias no se retoma: la siguiente pasada empieza de nuevo (lo ya borrado no vuelve a salir).
			delete_post_meta( $id, self::ERASING );
			return $out;
		}
		$post = get_post( $id );
		if ( ! is_object( $post ) || 'request-completed' !== $post->post_status ) {
			return self::error( 'apply_failed', 'Corrí el borrado, pero WordPress no dejó la solicitud como terminada. Revísala en la pantalla de borrar datos personales.', 500 );
		}
		return array(
			'ok'        => true,
			'terminado' => true,
			'hecho'     => ( $removed ? 'Borré o dejé anónimos los datos personales de ' . $mask . ' que había en tu sitio.' : 'No encontré datos personales de ' . $mask . ' que borrar en tu sitio.' ) . ( $retained ? ' Hubo datos que tu sitio conservó (mira los avisos).' : '' ) . ' La solicitud quedó terminada.',
		) + $facts + array( 'nota' => 'No se puede deshacer. Si la persona tiene una cuenta de usuario en tu sitio, sigue ahí: se quita con la herramienta de usuarios.' );
	}

	/** Dónde seguir un borrado que no cupo en una pasada: [borrador, página, ya quitó algo, ya conservó algo]. */
	private static function erasing( $id, $total ) {
		$saved = (string) get_post_meta( $id, self::ERASING, true );
		if ( preg_match( '/^(\d+):(\d+):([01]):([01])$/', $saved, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= $total && (int) $m[2] >= 1 ) {
			return array( (int) $m[1], (int) $m[2], '1' === $m[3], '1' === $m[4] );
		}
		return array( 1, 1, false, false );
	}

	/** Dónde seguir una exportación que no cupo en una pasada: [exportador, página]; si no hay nada a medias, desde el principio. */
	private static function progress( $id, $total ) {
		$saved = (string) get_post_meta( $id, self::PROGRESS, true );
		$raw   = get_post_meta( $id, '_export_data_raw', true );
		if ( preg_match( '/^(\d+):(\d+)$/', $saved, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= $total && (int) $m[2] >= 1 && is_array( $raw ) && ! ( 1 === (int) $m[1] && 1 === (int) $m[2] ) ) {
			return array( (int) $m[1], (int) $m[2] );
		}
		return array( 1, 1 );
	}

	/**
	 * Corre algo del núcleo que puede terminar en wp_send_json_error() sin que el proceso muera: mientras corre,
	 * WordPress cree que atiende una petición AJAX (así su «morir» pasa por `wp_die_ajax_handler`) y ese «morir» lanza
	 * una excepción. Pone también los ganchos del núcleo que sólo existen en el escritorio, si faltan, y al final quita
	 * todo lo que puso.
	 *
	 * @param callable $run   Lo que se corre; devuelve true, un resultado o un WP_Error.
	 * @param array    $hooks Ganchos del núcleo que hacen falta: [gancho, función, prioridad, argumentos].
	 * @param string   $what  Qué no se pudo, para el error.
	 * @param string   $left  Cómo quedó, para el error.
	 * @param string   $email El correo de la persona, que no debe salir en el motivo.
	 */
	private static function guarded( callable $run, array $hooks, $what, $left, $email = '' ) {
		$added = array();
		foreach ( $hooks as $hook ) {
			if ( function_exists( $hook[1] ) && false === has_filter( $hook[0], $hook[1] ) ) {
				add_filter( $hook[0], $hook[1], $hook[2], $hook[3] );
				$added[] = $hook;
			}
		}
		$ajax  = array( __CLASS__, 'as_ajax' );
		$die   = array( __CLASS__, 'die_handler' );
		$level = ob_get_level();
		$said  = '';
		$out   = null;
		$died  = false;
		add_filter( 'wp_doing_ajax', $ajax, PHP_INT_MAX );
		add_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
		ob_start();
		try {
			$out = call_user_func( $run );
		} catch ( \Throwable $e ) {
			$died = self::STOP === $e->getMessage();
			$out  = null;
		} finally {
			while ( ob_get_level() > $level ) {
				$said = (string) ob_get_clean() . $said;
			}
			remove_filter( 'wp_doing_ajax', $ajax, PHP_INT_MAX );
			remove_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
			foreach ( $added as $hook ) {
				remove_filter( $hook[0], $hook[1], $hook[2] );
			}
		}
		if ( null !== $out ) {
			return $out;
		}
		$why = $died ? self::reason( $said, $email ) : '';
		return self::error( $died ? 'core_stopped' : 'core_failed', $what . ( '' !== $why ? ': WordPress dijo «' . $why . '»' : ': algo de tu sitio falló a medio proceso' ) . '.' . $left, 500 );
	}

	/** Lo que WordPress iba a contestar antes de «morir» ({"success":false,"data":…}), en una frase sin datos personales. */
	private static function reason( $said, $email ) {
		$start = strpos( (string) $said, '{' );
		$json  = false === $start ? null : json_decode( substr( (string) $said, $start ), true );
		$data  = is_array( $json ) ? ( $json['data'] ?? '' ) : '';
		if ( is_array( $data ) ) {
			$first = reset( $data );
			$data  = is_array( $first ) ? ( $first['message'] ?? '' ) : $first;
		}
		$text = is_scalar( $data ) ? (string) $data : '';
		if ( '' !== $email ) {
			$text = str_ireplace( $email, self::masked( $email ), $text );
		}
		return rtrim( self::safe_text( $text, 160 ), '. ' );
	}

	public static function as_ajax() {
		return true;
	}

	public static function die_handler() {
		return array( __CLASS__, 'stop' );
	}

	public static function stop() {
		throw new \RuntimeException( self::STOP );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer: quitar la solicitud que se registró, si nadie la movió.    */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		$id   = (int) ( $entry['request'] ?? 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( 'create' !== ( $entry['kind'] ?? '' ) || ! is_object( $post ) || 'user_request' !== ( $post->post_type ?? '' ) ) {
			return self::error( 'no_change', 'Esa solicitud ya no está en tu sitio: no hay nada que deshacer.' );
		}
		$type = self::type_of( $post );
		$deny = self::need( $type );
		if ( $deny ) {
			return $deny;
		}
		$status = (string) $post->post_status;
		if ( $status !== (string) ( $entry['status'] ?? '' ) ) {
			$why = array(
				'request-confirmed' => 'La persona ya confirmó esa solicitud desde su correo: no la quito sola. Si de verdad hay que quitarla, pídemelo con action privacy_request_remove.',
				'request-completed' => 'Esa solicitud ya se terminó: no se puede deshacer.',
				'request-failed'    => 'Esa solicitud ya venció sin que la persona confirmara: se quita con action privacy_request_remove.',
			);
			return self::error( 'changed_since', $why[ $status ] ?? 'Esa solicitud cambió después de que la registré: no la quito sola.', 409 );
		}
		return array( 'do' => 'undo', 'type' => $type, 'request' => $id, 'status' => $status, 'email' => (string) $post->post_title );
	}

	protected static function apply_undo( array $plan ) {
		wp_delete_post( (int) $plan['request'], true );
		if ( get_post( (int) $plan['request'] ) ) {
			return self::error( 'undo_failed', 'No pude quitar la solicitud: sigue en tu sitio.', 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Quité la solicitud de ' . self::masked( $plan['email'] ) . ' que había registrado.' . ( 'request-pending' === $plan['status'] ? ' El correo que ya le llegó no se puede recoger, pero su enlace ya no sirve.' : '' ) );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$chat = self::in_chat();
		if ( 'create' === $plan['do'] ) {
			// El correo lo escribió la persona en esta llamada: la tarjeta lo dice completo.
			$who  = self::clip( $plan['email'], 120 );
			$text = 'erase' === $plan['type'] ? 'Voy a registrar una solicitud para borrar los datos personales de ' . $who . '.' : 'Voy a registrar una solicitud para mandarle a ' . $who . ' una copia de sus datos personales.';
			if ( $plan['send'] ) {
				// Sale un correo a quien diga la llamada: en el chat lo aprueba la persona con la tarjeta; fuera del chat
				// (el MCP externo) pide el segundo paso, como todo lo que no se puede recoger.
				return array( 'text' => $text . ' Le va a llegar un correo para que confirme que fue quien la pidió.' . ( 'erase' === $plan['type'] ? ' Todavía no se borra nada: eso se hace después, cuando confirme y tú me lo pidas.' : ' Sus datos se le mandan después, cuando confirme y tú me lo pidas.' ), 'final' => 'El correo sale enseguida y no se puede recoger. Si te arrepientes, puedo quitar la solicitud mientras la persona no confirme.', 'undo' => true, 'details' => array() ) + ( $chat ? array( 'ack' => false ) : array( 'ack' => true, 'ack_label' => 'Sí, entiendo que le llega un correo que no se puede recoger.' ) );
			}
			return array( 'text' => $text . ' Queda confirmada sin preguntarle a la persona: no le llega ningún correo.' . ( 'erase' === $plan['type'] ? ' Todavía no se borra nada: eso se hace cuando tú me lo pidas.' : ' Sus datos se le mandan cuando tú me lo pidas.' ), 'undo' => true, 'ack' => false, 'details' => array() );
		}
		// Terminar o quitar: el correo completo sólo en la frase si lo escribió la persona en esta misma llamada; si no,
		// tapado, con el número y las fechas de la solicitud, y completo donde sólo lo ve ella («Ver detalles» del chat).
		$who   = ! empty( $plan['given'] ) ? self::clip( $plan['email'], 120 ) : self::masked( $plan['email'] );
		$which = self::which( $plan );
		$check = ! empty( $plan['given'] ) ? '' : ( $chat ? ' Su correo completo está en «Ver detalles»: revisa que sea la persona correcta.' : ' Revisa en la pantalla de solicitudes de WordPress que sea la persona correcta.' );
		$rows  = self::rows( $plan, $chat );
		if ( 'remove' === $plan['do'] ) {
			return array(
				'text'      => 'Voy a quitar la ' . $which . ', de ' . $who . ' para ' . self::type_word( $plan['type'] ) . ', que está ' . self::STATES[ $plan['status'] ][0] . '. No se borra ningún dato de la persona: sólo la solicitud.' . $check,
				'final'     => 'Quitarla no se puede deshacer: si hace falta, habría que registrarla otra vez.',
				'undo'      => false,
				'ack'       => true,
				'ack_label' => 'Sí, entiendo que la solicitud se quita y no se recupera.',
				'details'   => $rows,
			);
		}
		if ( 'export' === $plan['type'] ) {
			return array(
				'text'      => 'Voy a reunir los datos personales de ' . $who . ' que hay en tu sitio y a mandarle por correo un enlace para descargarlos. Es la ' . $which . '. La solicitud queda terminada.' . $check,
				'final'     => 'Se le mandan sus datos personales por correo: eso no se puede deshacer.',
				'undo'      => false,
				'ack'       => true,
				'ack_label' => 'Sí, entiendo que se le mandan sus datos por correo.',
				'details'   => $rows,
			);
		}
		return array(
			'text'      => 'Voy a borrar los datos personales de ' . $who . ' en tu sitio: sus comentarios y sus datos se borran o se vuelven anónimos. Su cuenta de usuario no se borra. Es la ' . $which . '. Al terminar le llega un correo avisándole.' . $check,
			'final'     => 'Lo que se borra se borra para siempre: no se puede recuperar ni deshacer.',
			'undo'      => false,
			'ack'       => true,
			'ack_label' => 'Sí, entiendo que sus datos se borran para siempre.',
			'details'   => $rows,
		);
	}

	/** «solicitud número N, pedida el … y confirmada por la persona el …»: cuál es, sin su correo. */
	private static function which( array $plan ) {
		$out = 'solicitud número ' . (int) $plan['request'] . ', pedida el ' . self::moment( $plan['asked'] );
		if ( ! empty( $plan['confirmed'] ) ) {
			return $out . ' y confirmada por la persona el ' . self::moment( $plan['confirmed'] );
		}
		return 'request-confirmed' === $plan['status'] ? $out . ' y registrada ya confirmada, sin preguntarle a la persona' : $out;
	}

	private static function moment( $time ) {
		return $time ? wp_date( 'd/m/Y H:i', (int) $time ) : 'una fecha que no quedó guardada';
	}

	/**
	 * «Ver detalles» de terminar o quitar una solicitud: cuál es y de quién. En el chat estas filas sólo van al
	 * navegador de la persona: llevan su correo completo y el enlace a la pantalla de WordPress que la busca. Fuera del
	 * chat las lee otro modelo: el correo va tapado y el enlace, sin él.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function rows( array $plan, $chat ) {
		$state = self::STATES[ $plan['status'] ] ?? array( (string) $plan['status'], '' );
		$query = array( 'filter-status' => (string) $plan['status'] );
		if ( $chat ) {
			$query = array( 's' => rawurlencode( (string) $plan['email'] ) ) + $query;
		}
		$rows = array(
			array( 'Solicitud', 'Número ' . (int) $plan['request'] ),
			array( 'Correo de la persona', $chat ? self::clip( $plan['email'], 160 ) : self::masked( $plan['email'] ) . ' (completo en la pantalla de WordPress)' ),
			array( 'Qué pide', self::ucfirst( self::type_word( $plan['type'] ) ) ),
			array( 'Estado', self::ucfirst( $state[0] ) . ( '' !== $state[1] ? ': ' . $state[1] : '' ) ),
			array( 'Se pidió', self::moment( $plan['asked'] ) ),
		);
		if ( ! empty( $plan['confirmed'] ) ) {
			$rows[] = array( 'La persona confirmó', self::moment( $plan['confirmed'] ) );
		}
		$rows[] = array( 'Verla en WordPress', add_query_arg( $query, admin_url( 'erase' === $plan['type'] ? 'erase-personal-data.php' : 'export-personal-data.php' ) ) );
		return $rows;
	}

	protected static function undo_card( array $plan ) {
		return array(
			'text'    => 'Voy a quitar la solicitud de ' . self::masked( $plan['email'] ) . ' para ' . self::type_word( $plan['type'] ) . ', que registré antes.' . ( 'request-pending' === $plan['status'] ? ' El correo que ya le llegó no se puede recoger, pero su enlace dejará de servir.' : '' ),
			'undo'    => false,
			'ack'     => false,
			'details' => array(),
		);
	}
}
