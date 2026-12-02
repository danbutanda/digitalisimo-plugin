<?php
defined( 'ABSPATH' ) || exit;

/**
 * Abilities de escritura para agentes de IA (RM15 de docs/SEO_RANKMATH_OBJECTIVE.md).
 *
 * Sin interruptores (decisión del dueño del 2026-11-27: el MCP trae acceso total de lectura y escritura). Los de antes
 * (`seo_abilities_write` y sus cuatro partes de la tanda B) ya no se leen y `Settings::forget_ability_switches()` los
 * borra. Lo mismo para un cliente MCP que para el Asistente IA del escritorio: decide la capacidad del usuario.
 * El registro de cambios (`LOG`) se agrupa por parte (títulos y descripciones, schema, indexación, redirecciones).
 * Cada ability exige el permiso de WordPress del objeto
 * (`edit_post` del contenido; `manage_options` para redirecciones), sanea igual que el editor y deja rastro: cada cambio
 * de un contenido guarda los valores anteriores en su historial (los 20 últimos), y `revert-post-seo` deshace el último.
 * Nunca publican, borran ni cambian el texto, el estado o el enlace de un contenido.
 *
 * Redirecciones (pedido del dueño del 2026-12-01): create-redirection, update-redirection, delete-redirection y
 * revert-redirection, con `manage_options`. Cambiar y borrar guardan antes la regla completa en su historial
 * (`REDIRECT_HISTORY`) y devuelven `change_id`; revert-redirection la deja exactamente como estaba. Las validaciones de
 * crear y cambiar son las mismas (`Redirections::check_rule()`). El registro de cambios guarda orígenes y destinos sin
 * contraseñas de la URL ni valores de parámetros secretos; la bitácora del MCP sólo el id.
 */
class Digitalisimo_Integrations_SEO_Abilities_Write {
	const HISTORY = 'digitalisimo_seo_history';
	const KEEP    = 20;
	/** Campo de la ability => tipo de saneado. */
	const FIELDS  = array( 'title' => 'template', 'description' => 'template_long', 'keywords' => 'keywords', 'canonical' => 'url', 'noindex' => 'flag', 'nofollow' => 'flag', 'social_title' => 'template', 'social_description' => 'template_long', 'breadcrumb_title' => 'text', 'schema_type' => 'schema_type' );
	/** Parte del registro => array( interruptor retirado, nombre visible ). */
	const PARTS = array(
		'meta'      => array( 'seo_abilities_write_meta', 'Títulos y descripciones' ),
		'schema'    => array( 'seo_abilities_write_schema', 'Schema y datos de marca' ),
		'index'     => array( 'seo_abilities_write_index', 'Sitemap e indexación' ),
		'redirects' => array( 'seo_abilities_write_redirects', 'Redirecciones' ),
		// Sin interruptor retirado: nació con el acceso total (update-settings y revert-settings, 2026-11-30).
		'settings'  => array( '', 'Ajustes globales' ),
	);
	/** Campo de update-post-seo => parte que lo gobierna. */
	const FIELD_PART = array( 'title' => 'meta', 'description' => 'meta', 'keywords' => 'meta', 'social_title' => 'meta', 'social_description' => 'meta', 'breadcrumb_title' => 'meta', 'schema_type' => 'schema', 'canonical' => 'index', 'noindex' => 'index', 'nofollow' => 'index' );
	/** Tipos de schema que el editor deja elegir en cada contenido ('' = automático). */
	const SCHEMA_TYPES = array( '', 'Article', 'WebPage', 'FAQPage', 'Service', 'Product', 'LocalBusiness', 'Person' );
	/** Registro de cambios de las abilities de escritura (sin autoload): las últimas LOG_KEEP entradas, con su parte. */
	const LOG      = 'digitalisimo_seo_ability_log';
	const LOG_KEEP = 200;
	/** Historial de cambios y borrados de redirecciones por ability (sin autoload), para revert-redirection. */
	const REDIRECT_HISTORY = 'digitalisimo_seo_redirect_changes';
	const REDIRECT_KEEP    = 100;
	/** Columna de la tabla => nombre en las abilities. */
	const REDIRECT_NAMES = array( 'sources' => 'source', 'url_to' => 'target', 'header_code' => 'code', 'status' => 'status', 'category' => 'category', 'starts' => 'starts', 'ends' => 'ends' );

	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/** Parte de cada campo enviado (sin post_id). */
	public static function parts_of( array $fields ) {
		$parts = array();
		foreach ( $fields as $field ) if ( isset( self::FIELD_PART[ $field ] ) ) $parts[ self::FIELD_PART[ $field ] ] = true;
		return array_keys( $parts );
	}

	/** Nombre => array( etiqueta, descripción, entrada, ejecutor, permiso, anotaciones[, meta de DIGITALÍSIMO] ). */
	public static function definitions() {
		$props = array( 'post_id' => array( 'type' => 'integer', 'description' => 'ID del contenido.' ) );
		foreach ( self::FIELDS as $field => $type ) $props[ $field ] = 'flag' === $type ? array( 'type' => 'boolean' ) : array( 'type' => 'string', 'maxLength' => 'template_long' === $type ? 1000 : 300 );
		$props['title']['description']       = 'Título SEO. Admite variables como %title% %sep% %sitename%. Cadena vacía vuelve a la plantilla.';
		$props['description']['description'] = 'Meta descripción. Cadena vacía vuelve a la plantilla.';
		$props['keywords']['description']    = 'Keywords separadas por comas; la primera es la principal.';
		$props['schema_type']                = array( 'type' => 'string', 'enum' => self::SCHEMA_TYPES, 'description' => 'Tipo de schema del contenido; cadena vacía vuelve al automático.' );
		$r_id     = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID de la regla (lo da get-redirections).' );
		$r_target = array( 'type' => 'string', 'maxLength' => 2000, 'description' => 'Ruta del sitio (/pagina-nueva/) o URL http(s). Vacío sólo con 410 o 451.' );
		$r_code   = array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 410, 451 ), 'description' => '301 permanente, 302 o 307 temporal, 410 eliminado, 451 no disponible por motivos legales (410 y 451 sin destino).' );
		$r_cmp    = array( 'type' => 'string', 'enum' => array( 'exact', 'start', 'end', 'contains', 'regex' ), 'description' => 'Cómo se compara el origen: exact (igual), start (empieza por), end (termina en), contains (contiene) o regex (expresión regular).' );
		return array(
			'update-post-seo'    => array( 'Cambiar los metadatos SEO de un contenido', 'Cambia sólo los campos enviados (título SEO, descripción, keywords, canonical, noindex, nofollow, datos sociales, título de miga, tipo de schema). Exige poder editar ese contenido. Guarda los valores anteriores en el historial del contenido para poder deshacerlo. No cambia el texto, el estado ni el enlace del contenido.', array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => $props, 'additionalProperties' => false ), array( __CLASS__, 'update_post_seo' ), array( __CLASS__, 'can_edit' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			'revert-post-seo'    => array( 'Deshacer el último cambio SEO de un contenido', 'Restaura los valores anteriores al último cambio registrado en el historial del contenido (hecho por una ability).', array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => $props['post_id'] ), 'additionalProperties' => false ), array( __CLASS__, 'revert_post_seo' ), array( __CLASS__, 'can_edit' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
			'create-redirection' => array( 'Crear una redirección', 'Crea una redirección del sitio (301 por defecto). Si el origen ya tiene una regla, por defecto responde error con el id y los datos de la existente, sin tocarla; con if_exists: "update" le pone este destino y este código y la activa (devuelve change_id), y con "return" la devuelve sin cambiarla. Rechaza bucles, cadenas (un destino que ya redirige), expresiones regulares inválidas, destinos cuyo dominio pondría una captura ($1) y 410/451 con destino.', array( 'type' => 'object', 'required' => array( 'source' ), 'properties' => array( 'source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Ruta de origen, como /pagina-anterior/, o la expresión regular con comparison "regex".' ), 'target' => $r_target, 'code' => $r_code, 'comparison' => $r_cmp, 'if_exists' => array( 'type' => 'string', 'enum' => array( 'error', 'update', 'return' ), 'description' => 'Qué hacer si el origen ya tiene regla: "error" (por defecto), "update" o "return".' ) ), 'additionalProperties' => false ), array( __CLASS__, 'create_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			'update-redirection' => array( 'Cambiar una redirección', 'Cambia una sola regla, elegida por id o por source (su origen tal como lo devuelve get-redirections; si ese origen lo tienen varias reglas, responde error con sus id). Cambia sólo lo que se envía: target (destino), code, status (active o inactive), new_source (nuevo origen) y comparison. Valida igual que create-redirection: sin bucles ni cadenas, expresión regular válida, ningún dominio puesto por una captura, 410/451 sin destino (al pasar a 410 o 451 el destino se quita) y ningún origen que ya tenga otra regla. Guarda la regla anterior y devuelve change_id para deshacerlo con revert-redirection. Con dry_run: true sólo valida y responde el antes y el después, sin guardar.', array( 'type' => 'object', 'properties' => array( 'id' => $r_id, 'source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Origen de la regla a cambiar, como lo devuelve get-redirections (otra forma de elegirla, en lugar de id o junto con id si la regla tiene varios orígenes).' ), 'new_source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Nuevo origen.' ), 'comparison' => $r_cmp, 'target' => $r_target, 'code' => $r_code, 'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ), 'description' => 'active la aplica; inactive la deja guardada sin aplicarla.' ), 'dry_run' => array( 'type' => 'boolean', 'description' => 'Sólo validar y mostrar el antes y el después, sin guardar.' ) ), 'additionalProperties' => false ), array( __CLASS__, 'update_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ), array( 'dry_run' => true ) ),
			'delete-redirection' => array( 'Borrar una redirección', 'Borra la regla id. Antes guarda una copia completa (orígenes, destino, código, estado, visitas, fechas, categoría y programación) y devuelve change_id: revert-redirection la vuelve a poner igual, con el mismo id.', array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array( 'id' => $r_id ), 'additionalProperties' => false ), array( __CLASS__, 'delete_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ) ),
			'revert-redirection' => array( 'Deshacer un cambio de redirección', 'Deshace un update-redirection o un delete-redirection por su change_id: deja la regla exactamente como estaba (una borrada vuelve con el mismo id, sus visitas y sus fechas). Si la regla cambió después, no hace nada y dice qué cambió, salvo force: true. Nunca deja dos reglas con el mismo origen: si otra lo ocupó después, responde error con su id.', array( 'type' => 'object', 'required' => array( 'change_id' ), 'properties' => array( 'change_id' => array( 'type' => 'string', 'maxLength' => 64, 'description' => 'Id del cambio, como «red_3f9a…».' ), 'force' => array( 'type' => 'boolean', 'description' => 'Deshacer aunque la regla haya cambiado después.' ) ), 'additionalProperties' => false ), array( __CLASS__, 'revert_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
		);
	}

	/** Las de escritura y las de los ajustes globales (`Digitalisimo_Integrations_SEO_Settings_Abilities`), con su propia anotación. */
	public static function register() {
		$settings = class_exists( 'Digitalisimo_Integrations_SEO_Settings_Abilities' ) ? Digitalisimo_Integrations_SEO_Settings_Abilities::definitions() : array();
		foreach ( array_merge( self::definitions(), $settings ) as $name => $d ) {
			wp_register_ability( Digitalisimo_Integrations_SEO_Abilities::CATEGORY . '/' . $name, array(
				'label'               => $d[0],
				'description'         => $d[1],
				'category'            => Digitalisimo_Integrations_SEO_Abilities::CATEGORY,
				'input_schema'        => $d[2],
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => $d[3],
				'permission_callback' => $d[4],
				// `digitalisimo.dry_run`: la bitácora del MCP no anota una llamada con dry_run: true (sólo valida).
				'meta'                => array( 'show_in_rest' => true, 'annotations' => $d[5], 'mcp' => array( 'public' => true ) ) + ( isset( $d[6] ) ? array( 'digitalisimo' => $d[6] ) : array() ),
			) );
		}
	}

	/** Cambiar o deshacer metadatos: poder editar ese contenido. Redirecciones: administrar el sitio. */
	public static function can_edit( $input = array() ) { return Digitalisimo_Integrations_SEO_Abilities::can_edit( $input ); }
	public static function can_manage() { return current_user_can( 'manage_options' ); }

	/** La ability de `$names` que está ejecutando el Asistente IA del escritorio ahora ('' si ninguna). */
	public static function assistant( array $names = array( 'update-post-seo', 'revert-post-seo', 'create-redirection', 'update-redirection', 'delete-redirection', 'revert-redirection' ) ) {
		$context = 'Digitalisimo_AI_Assistant_Context';
		if ( ! class_exists( $context, false ) || ! method_exists( $context, 'allows' ) ) return '';
		foreach ( $names as $name ) if ( call_user_func( array( $context, 'allows' ), Digitalisimo_Integrations_SEO_Abilities::CATEGORY . '/' . $name ) ) return $name;
		return '';
	}

	private static function post( $input ) {
		$post = get_post( absint( $input['post_id'] ?? 0 ) );
		return $post && in_array( $post->post_type, Digitalisimo_Integrations_Editorial::content_types(), true ) && 'trash' !== $post->post_status ? $post : null;
	}

	/** Valor saneado de un campo, igual que el editor. Pura salvo los saneadores de WordPress. */
	public static function clean( $field, $value ) {
		switch ( self::FIELDS[ $field ] ?? '' ) {
			case 'template': return Digitalisimo_Integrations_Settings::sanitize_template( $value );
			case 'template_long': return Digitalisimo_Integrations_Settings::sanitize_template( $value, true );
			case 'url': return esc_url_raw( (string) $value, array( 'http', 'https' ) );
			case 'flag': return $value ? '1' : '';
			case 'keywords': return implode( ',', array_slice( array_values( array_unique( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( (string) $value ) ) ) ) ) ), 0, 5 ) );
			case 'text': return sanitize_text_field( (string) $value );
			case 'schema_type':
				// Igual que el selector del editor: un tipo fuera de la lista no se escribe.
				$value = sanitize_text_field( (string) $value );
				return in_array( $value, self::SCHEMA_TYPES, true ) ? $value : null;
		}
		return null;
	}

	/**
	 * Cambios reales: campo => array( anterior, nuevo ). Lo que no cambia no se escribe ni se registra.
	 *
	 * @param array $current Campo => valor guardado.
	 * @param array $input   Entrada de la ability.
	 */
	public static function changes( array $current, array $input ) {
		$out = array();
		foreach ( self::FIELDS as $field => $type ) {
			if ( ! array_key_exists( $field, $input ) ) continue;
			$new = self::clean( $field, $input[ $field ] );
			$old = (string) ( $current[ $field ] ?? '' );
			if ( null !== $new && $new !== $old ) $out[ $field ] = array( $old, $new );
		}
		return $out;
	}

	public static function update_post_seo( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID.' );
		$current = array();
		foreach ( array_keys( self::FIELDS ) as $field ) $current[ $field ] = (string) get_post_meta( $post->ID, 'digitalisimo_seo_' . $field, true );
		$changes = self::changes( $current, (array) $input );
		foreach ( $changes as $field => $pair ) self::write( $post->ID, $field, $pair[1] );
		if ( $changes ) {
			$history   = get_post_meta( $post->ID, self::HISTORY, true );
			$history   = is_array( $history ) ? $history : array();
			$history[] = array( 'time' => time(), 'user' => get_current_user_id(), 'via' => '' !== self::assistant( array( 'update-post-seo' ) ) ? 'assistant' : 'ability', 'before' => array_map( function( $pair ) { return $pair[0]; }, $changes ) );
			update_post_meta( $post->ID, self::HISTORY, array_slice( $history, -self::KEEP ) );
			self::log( 'update-post-seo', 'post', $post->ID, $changes );
		}
		$seo = Digitalisimo_Integrations_SEO_Abilities::get_post_seo( array( 'post_id' => $post->ID ) );
		return array( 'post_id' => $post->ID, 'changed' => array_keys( $changes ), 'seo' => $seo );
	}

	public static function revert_post_seo( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID.' );
		$history = get_post_meta( $post->ID, self::HISTORY, true );
		if ( ! is_array( $history ) || ! $history ) return new WP_Error( 'digitalisimo_seo_no_history', 'Este contenido no tiene cambios que deshacer.' );
		$last   = end( $history );
		$before = array_intersect_key( (array) ( $last['before'] ?? array() ), self::FIELDS );
		array_pop( $history );
		$changes = array();
		foreach ( $before as $field => $value ) {
			$changes[ $field ] = array( (string) get_post_meta( $post->ID, 'digitalisimo_seo_' . $field, true ), (string) $value );
			self::write( $post->ID, $field, (string) $value );
		}
		$history ? update_post_meta( $post->ID, self::HISTORY, $history ) : delete_post_meta( $post->ID, self::HISTORY );
		if ( $changes ) self::log( 'revert-post-seo', 'post', $post->ID, $changes );
		return array( 'post_id' => $post->ID, 'restored' => array_keys( (array) ( $last['before'] ?? array() ) ), 'remaining' => count( $history ) );
	}

	/**
	 * Registro de cambios por parte: una entrada por parte tocada, con quién, por dónde (Asistente o cliente MCP), sobre
	 * qué y los valores de antes y de después (recortados). Sin autoload: sólo lo lee la pantalla de Indexación.
	 *
	 * @param array $changes Campo => array( anterior, nuevo ).
	 */
	public static function log( $ability, $object, $id, array $changes ) {
		$by_part = array();
		foreach ( $changes as $field => $pair ) {
			$part = 'redirection' === $object ? 'redirects' : ( 'settings' === $object ? 'settings' : ( self::FIELD_PART[ $field ] ?? '' ) );
			if ( '' === $part ) continue;
			// Orígenes y destinos sin contraseñas de la URL ni valores de parámetros secretos (?token=…).
			if ( 'redirection' === $object && class_exists( 'Digitalisimo_Integrations_Redirections' ) ) $pair = array( Digitalisimo_Integrations_Redirections::redact( $pair[0] ), Digitalisimo_Integrations_Redirections::redact( $pair[1] ) );
			$clip = function( $v ) { $v = (string) $v; return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 160, 'UTF-8' ) : substr( $v, 0, 160 ); };
			$by_part[ $part ][ $field ] = array( $clip( $pair[0] ), $clip( $pair[1] ) );
		}
		if ( ! $by_part ) return;
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		$via = '' !== self::assistant( array( $ability ) ) ? 'assistant' : 'mcp';
		foreach ( $by_part as $part => $fields ) $log[] = array( 'time' => time(), 'user' => (int) get_current_user_id(), 'via' => $via, 'part' => $part, 'ability' => $ability, 'object' => $object, 'id' => (int) $id, 'fields' => $fields );
		update_option( self::LOG, array_slice( $log, -self::LOG_KEEP ), false );
	}

	/** Entradas del registro de una parte, de la más reciente a la más antigua. */
	public static function log_entries( $part, $limit = 10 ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();
		return array_slice( array_values( array_filter( $log, function( $row ) use ( $part ) { return is_array( $row ) && ( $row['part'] ?? '' ) === $part; } ) ), 0, (int) $limit );
	}

	/** Registro en «Agentes de IA» (sólo en el sitio: los cambios son de cada sitio). */
	public static function render_log() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		echo '<tr><th scope="row">Registro de cambios</th><td><p class="description">Lo último que cambiaron las abilities de escritura en este sitio, por parte: quién, desde dónde (el Asistente del escritorio o un cliente MCP externo) y qué había antes.</p>';
		foreach ( self::PARTS as $part => $def ) {
			$rows = self::log_entries( $part );
			echo '<h4 style="margin:12px 0 4px">' . esc_html( $def[1] ) . '</h4>';
			if ( ! $rows ) { echo '<p class="description">Sin cambios registrados.</p>'; continue; }
			echo '<table class="widefat striped"><thead><tr><th>Fecha</th><th>Quién</th><th>Vía</th><th>Sobre</th><th>Cambio</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$user  = (int) ( $row['user'] ?? 0 ) ? get_userdata( (int) $row['user'] ) : null;
				$what  = 'post' === ( $row['object'] ?? '' ) ? ( get_the_title( (int) $row['id'] ) ?: '#' . (int) $row['id'] ) : ( 'settings' === ( $row['object'] ?? '' ) ? 'Ajustes globales' : 'Redirección #' . (int) ( $row['id'] ?? 0 ) );
				$parts = array();
				foreach ( (array) ( $row['fields'] ?? array() ) as $field => $pair ) $parts[] = $field . ': «' . (string) ( $pair[0] ?? '' ) . '» → «' . (string) ( $pair[1] ?? '' ) . '»';
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) ( $row['time'] ?? 0 ) ) ) . '</td><td>' . esc_html( $user ? $user->display_name : '—' ) . '</td><td>' . esc_html( 'assistant' === ( $row['via'] ?? '' ) ? 'Asistente' : 'Cliente MCP' ) . '</td><td>' . esc_html( $what ) . '</td><td>' . esc_html( implode( ' · ', $parts ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</td></tr>';
	}

	private static function write( $post_id, $field, $value ) {
		if ( '' === $value ) delete_post_meta( $post_id, 'digitalisimo_seo_' . $field );
		else update_post_meta( $post_id, 'digitalisimo_seo_' . $field, $value );
	}

	/* ------------------------------------------------------------------ */
	/* Redirecciones.                                                       */
	/* ------------------------------------------------------------------ */

	private static function forbidden() { return new WP_Error( 'digitalisimo_seo_forbidden', 'Hace falta poder administrar el sitio (manage_options) para las redirecciones.', array( 'status' => 403 ) ); }

	private static function home_path() { return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ); }

	public static function create_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		$R         = 'Digitalisimo_Integrations_Redirections';
		$if_exists = (string) ( $input['if_exists'] ?? 'error' );
		if ( ! in_array( $if_exists, array( 'error', 'update', 'return' ), true ) ) return new WP_Error( 'digitalisimo_seo_redirect_if_exists', 'if_exists admite "error", "update" o "return".', array( 'status' => 400 ) );
		$comparison = (string) ( $input['comparison'] ?? 'exact' );
		$code       = array_key_exists( 'code', $input ) ? (int) $input['code'] : $R::sanitize_code( Digitalisimo_Integrations_SEO_Resolver::option( 'seo_redirect_default_code', 301 ) );
		$source     = $R::sanitize_source( array( 'pattern' => (string) ( $input['source'] ?? '' ), 'comparison' => $comparison ), self::home_path() );
		if ( ! $source ) return new WP_Error( 'digitalisimo_seo_source', 'El origen está vacío, es la portada o no es válido (una expresión regular rota).', array( 'status' => 400 ) );
		$R::maybe_install();
		// Un origen ya ocupado (activa o inactiva, misma comparación) nunca se duplica ni se devuelve en silencio.
		$existing = $R::rules_with_source( $source );
		if ( $existing ) {
			$id   = (int) $existing[0];
			$view = $R::view( (array) $R::raw( $id ) );
			if ( 'return' === $if_exists ) return array( 'id' => $id, 'created' => false, 'rule' => $view );
			if ( 'update' === $if_exists ) {
				$change = array( 'id' => $id, 'status' => 'active' );
				foreach ( array( 'target', 'code' ) as $key ) if ( array_key_exists( $key, $input ) ) $change[ $key ] = $input[ $key ];
				$result = self::update_redirection( $change );
				return is_wp_error( $result ) ? $result : array( 'id' => $id, 'created' => false, 'updated' => ! empty( $result['change_id'] ) ) + $result;
			}
			return new WP_Error( 'digitalisimo_seo_redirect_exists', 'Ya existe la regla #' . $id . ' para el origen ' . $view['source'] . ' (destino ' . ( '' !== $view['target'] ? $view['target'] : 'ninguno' ) . ', código ' . $view['code'] . ', ' . ( 'active' === $view['status'] ? 'activa' : 'inactiva' ) . '). No se cambió nada: usa update-redirection con id ' . $id . ', o repite con if_exists: "update".', array( 'status' => 409, 'id' => $id, 'existing' => $view ) );
		}
		$raw = trim( (string) ( $input['target'] ?? '' ) );
		$to  = $R::sanitize_target( $raw );
		if ( '' !== $raw && '' === $to ) return new WP_Error( 'digitalisimo_seo_redirect_target', 'El destino debe ser una ruta del sitio (/pagina/) o una URL http(s).', array( 'status' => 400 ) );
		$check = $R::check_rule( array( $source ), $to, $code, 'active', 0, false );
		if ( is_wp_error( $check ) ) return $check;
		$id = $R::save( array( 'sources' => array( $source ), 'url_to' => $to, 'header_code' => $code, 'origin' => 'ability' ) );
		if ( is_wp_error( $id ) ) return $id;
		self::log( 'create-redirection', 'redirection', (int) $id, array( 'source' => array( '', $R::label( $source ) ), 'target' => array( '', $to ), 'code' => array( '', (string) $code ) ) );
		$out = array( 'id' => (int) $id, 'created' => true, 'rule' => $R::view( (array) $R::raw( $id ) ) );
		if ( $check ) $out['warnings'] = $check;
		return $out;
	}

	/**
	 * La regla que nombra la entrada (id, source o los dos) y la posición del origen elegido (null si se eligió por id).
	 *
	 * @return array{0:array,1:int|null}|WP_Error
	 */
	private static function pick_redirection( array $input ) {
		$R    = 'Digitalisimo_Integrations_Redirections';
		$id   = absint( $input['id'] ?? 0 );
		$text = is_scalar( $input['source'] ?? null ) ? trim( (string) $input['source'] ) : '';
		if ( ! $id && '' === $text ) return new WP_Error( 'digitalisimo_seo_redirect_pick', 'Indica la regla con id o con source.', array( 'status' => 400 ) );
		$slot = null;
		if ( '' !== $text ) {
			$found = $R::rules_by_source( $text );
			if ( $id ) {
				if ( ! isset( $found[ $id ] ) ) return new WP_Error( 'digitalisimo_seo_redirect_not_found', 'La regla #' . $id . ' no tiene el origen ' . $text . '.', array( 'status' => 404 ) );
				$found = array( $id => $found[ $id ] );
			}
			if ( ! $found ) return new WP_Error( 'digitalisimo_seo_redirect_not_found', 'Ninguna regla tiene el origen ' . $text . '.', array( 'status' => 404 ) );
			if ( count( $found ) > 1 ) {
				$ids = array_keys( $found );
				return new WP_Error( 'digitalisimo_seo_redirect_ambiguous', 'El origen ' . $text . ' lo tienen varias reglas (#' . implode( ', #', $ids ) . '): elige una con id.', array( 'status' => 409, 'ids' => $ids, 'rules' => array_map( function( $rid ) use ( $R ) { return $R::view( (array) $R::raw( $rid ) ); }, $ids ) ) );
			}
			$id   = (int) key( $found );
			$slot = (int) current( $found );
		}
		$row = $R::raw( $id );
		if ( ! $row || ! in_array( $row['status'], array( 'active', 'inactive' ), true ) ) return new WP_Error( 'digitalisimo_seo_redirect_not_found', 'No hay una redirección con el id ' . $id . '.', array( 'status' => 404 ) );
		return array( $row, $slot );
	}

	public static function update_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		$R = 'Digitalisimo_Integrations_Redirections';
		$R::maybe_install();
		$picked = self::pick_redirection( $input );
		if ( is_wp_error( $picked ) ) return $picked;
		list( $row, $slot ) = $picked;
		if ( ! array_intersect( array_keys( $input ), array( 'target', 'code', 'status', 'new_source', 'comparison' ) ) ) return new WP_Error( 'digitalisimo_seo_redirect_empty', 'No llegó nada que cambiar: envía target, code, status, new_source o comparison.', array( 'status' => 400 ) );

		// Orígenes: sólo cambia el elegido (por source) o el único de la regla; los demás quedan tal cual.
		$sources = array_values( array_filter( (array) json_decode( (string) $row['sources'], true ), 'is_array' ) );
		$touch   = array_key_exists( 'new_source', $input ) || array_key_exists( 'comparison', $input );
		if ( $touch ) {
			if ( null === $slot ) {
				if ( 1 !== count( $sources ) ) return new WP_Error( 'digitalisimo_seo_redirect_many_sources', 'La regla #' . (int) $row['id'] . ' tiene ' . count( $sources ) . ' orígenes (' . implode( ', ', array_map( array( $R, 'label' ), $sources ) ) . '): elige con source el que quieres cambiar.', array( 'status' => 409 ) );
				$slot = 0;
			}
			$current = $sources[ $slot ];
			$clean   = $R::sanitize_source( array( 'pattern' => array_key_exists( 'new_source', $input ) ? (string) $input['new_source'] : $R::label( $current ), 'comparison' => (string) ( $input['comparison'] ?? $current['comparison'] ), 'ignore' => $current['ignore'] ?? '' ), self::home_path() );
			if ( ! $clean ) return new WP_Error( 'digitalisimo_seo_redirect_source', 'El origen está vacío, es la portada o no es válido (una expresión regular rota). No se cambió nada.', array( 'status' => 400 ) );
			$sources[ $slot ] = $clean;
		}
		$json = $touch ? (string) wp_json_encode( $sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $row['sources'];

		$code = array_key_exists( 'code', $input ) ? (int) $input['code'] : (int) $row['header_code'];
		$gone = in_array( $code, array( 410, 451 ), true );
		if ( array_key_exists( 'target', $input ) ) {
			$raw = trim( (string) $input['target'] );
			$to  = $R::sanitize_target( $raw );
			if ( '' !== $raw && '' === $to ) return new WP_Error( 'digitalisimo_seo_redirect_target', 'El destino debe ser una ruta del sitio (/pagina/) o una URL http(s).', array( 'status' => 400 ) );
		} else {
			$to = $gone ? '' : (string) $row['url_to']; // Al pasar a 410/451 el destino se quita.
		}
		$status = array_key_exists( 'status', $input ) ? (string) $input['status'] : (string) $row['status'];
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) return new WP_Error( 'digitalisimo_seo_redirect_status', 'status admite "active" o "inactive".', array( 'status' => 400 ) );

		$after   = array( 'sources' => $json, 'url_to' => $to, 'header_code' => $code, 'status' => $status );
		$changed = array();
		foreach ( $after as $key => $value ) if ( (string) $value !== (string) $row[ $key ] ) $changed[] = $key;
		$names = array_map( function( $key ) { return self::REDIRECT_NAMES[ $key ]; }, $changed );
		if ( ! $changed ) return array( 'change_id' => null, 'id' => (int) $row['id'], 'changed' => array(), 'rule' => $R::view( $row ), 'message' => 'Nada que cambiar: la regla ya era así.' );

		// Sólo desactivar no valida nada más: una regla vieja con un destino que hoy se rechazaría también se puede apagar.
		$redirects = (bool) array_intersect( $changed, array( 'sources', 'url_to', 'header_code' ) ) || ( in_array( 'status', $changed, true ) && 'active' === $status );
		$check     = $redirects ? $R::check_rule( $sources, $to, $code, $status, (int) $row['id'], in_array( 'sources', $changed, true ) ) : array();
		if ( is_wp_error( $check ) ) return $check;
		if ( true === ( $input['dry_run'] ?? null ) ) return array( 'dry_run' => true, 'change_id' => null, 'id' => (int) $row['id'], 'changed' => $names, 'before' => $R::view( $row ), 'after' => $R::view( array_merge( $row, $after ) ), 'warnings' => $check, 'message' => 'Simulación: no se guardó nada.' );

		// Primero el historial (la regla completa de antes) y después la escritura.
		$cid = self::remember_redirection( 'update', $row );
		$R::change( (int) $row['id'], $after );
		$now = (array) $R::raw( (int) $row['id'] );
		self::settle_redirection( $cid, $now );
		self::log( 'update-redirection', 'redirection', (int) $row['id'], self::redirection_fields( $row, $now ) );
		return array( 'change_id' => $cid, 'id' => (int) $row['id'], 'changed' => $names, 'before' => $R::view( $row ), 'after' => $R::view( $now ), 'warnings' => $check, 'revert' => 'revert-redirection con change_id «' . $cid . '» la deja como estaba.' );
	}

	public static function delete_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		$R  = 'Digitalisimo_Integrations_Redirections';
		$R::maybe_install();
		$id  = absint( $input['id'] ?? 0 );
		$row = $R::raw( $id );
		if ( ! $row ) return new WP_Error( 'digitalisimo_seo_redirect_not_found', 'No hay una redirección con el id ' . $id . '.', array( 'status' => 404 ) );
		$cid = self::remember_redirection( 'delete', $row );
		$R::remove( $id );
		self::log( 'delete-redirection', 'redirection', $id, self::redirection_fields( $row, null ) );
		return array( 'change_id' => $cid, 'deleted' => $R::view( $row ), 'revert' => 'revert-redirection con change_id «' . $cid . '» la vuelve a poner igual, con el id ' . $id . '.' );
	}

	public static function revert_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		$R   = 'Digitalisimo_Integrations_Redirections';
		$cid = is_scalar( $input['change_id'] ?? null ) ? (string) $input['change_id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $cid ) ) return new WP_Error( 'digitalisimo_seo_redirect_change', 'change_id no es válido.', array( 'status' => 400 ) );
		$history = self::redirection_history();
		$index   = null;
		foreach ( $history as $i => $entry ) if ( ( $entry['id'] ?? '' ) === $cid ) $index = $i;
		if ( null === $index ) return new WP_Error( 'digitalisimo_seo_redirect_change', 'No hay un cambio de redirección con ese id (se guardan los ' . self::REDIRECT_KEEP . ' últimos).', array( 'status' => 404 ) );
		$entry = $history[ $index ];
		if ( ! empty( $entry['reverted'] ) ) return new WP_Error( 'digitalisimo_seo_redirect_reverted', 'Ese cambio ya se deshizo el ' . gmdate( 'Y-m-d H:i', (int) $entry['reverted'] ) . ' UTC.', array( 'status' => 409 ) );
		$R::maybe_install();
		$before    = (array) ( $entry['before'] ?? array() );
		$rid       = (int) ( $entry['rule'] ?? 0 );
		$deleted   = 'delete' === ( $entry['action'] ?? '' );
		$now       = $R::raw( $rid );
		$conflicts = array();
		if ( $deleted && $now ) return new WP_Error( 'digitalisimo_seo_redirect_conflict', 'Ya hay una regla con el id #' . $rid . ': no se volvió a poner la borrada.', array( 'status' => 409 ) );
		if ( ! $deleted ) {
			if ( ! $now ) return new WP_Error( 'digitalisimo_seo_redirect_gone', 'La regla #' . $rid . ' ya no existe. Si se borró con delete-redirection, deshaz ese borrado con su change_id.', array( 'status' => 409 ) );
			$after = (array) ( $entry['after'] ?? array() );
			foreach ( $R::EDITABLE as $key ) if ( (string) ( $now[ $key ] ?? '' ) !== (string) ( $after[ $key ] ?? '' ) ) $conflicts[] = self::REDIRECT_NAMES[ $key ];
			if ( $conflicts && true !== ( $input['force'] ?? null ) ) return new WP_Error( 'digitalisimo_seo_redirect_conflict', 'No se deshizo nada: la regla #' . $rid . ' cambió después (' . implode( ', ', $conflicts ) . '). Reenvía con force: true para volver de todos modos a como estaba.', array( 'status' => 409, 'conflicts' => $conflicts, 'rule' => $R::view( $now ) ) );
		}
		// Nunca dos reglas con el mismo origen, ni con force.
		foreach ( array_filter( (array) json_decode( (string) ( $before['sources'] ?? '' ), true ), 'is_array' ) as $source ) {
			$taken = $R::rules_with_source( $source, $rid );
			if ( $taken ) return new WP_Error( 'digitalisimo_seo_redirect_exists', 'No se deshizo nada: el origen ' . $R::label( $source ) . ' lo tiene ahora la regla #' . implode( ', #', $taken ) . '. Cámbiala o bórrala antes.', array( 'status' => 409, 'ids' => $taken, 'id' => (int) $taken[0] ) );
		}
		if ( ! $R::put_back( $before, $deleted ) ) return new WP_Error( 'digitalisimo_seo_redirect_write', 'No se pudo escribir la regla en la base de datos.', array( 'status' => 500 ) );
		$history[ $index ]['reverted']    = time();
		$history[ $index ]['reverted_by'] = (int) get_current_user_id();
		self::save_redirection_history( $history );
		$restored = (array) $R::raw( $rid );
		self::log( 'revert-redirection', 'redirection', $rid, self::redirection_fields( (array) $now, $restored ) );
		return array( 'change_id' => $cid, 'id' => $rid, 'restored' => $deleted ? 'deleted' : 'updated', 'rule' => $R::view( $restored ), 'forced_over' => $conflicts );
	}

	/** Historial de cambios de redirecciones (sin autoload). */
	public static function redirection_history() { $h = get_option( self::REDIRECT_HISTORY, array() ); return is_array( $h ) ? array_values( array_filter( $h, 'is_array' ) ) : array(); }

	private static function save_redirection_history( array $history ) {
		$history = array_slice( array_values( $history ), -self::REDIRECT_KEEP );
		if ( false === get_option( self::REDIRECT_HISTORY, false ) ) add_option( self::REDIRECT_HISTORY, $history, '', false ); else update_option( self::REDIRECT_HISTORY, $history, false );
	}

	/** Anota la regla completa de antes de cambiarla o borrarla (quién, cuándo y por dónde) y devuelve el id del cambio. */
	private static function remember_redirection( $action, array $before ) {
		$id        = 'red_' . substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 16 );
		$user      = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$history   = self::redirection_history();
		$history[] = array(
			'id'       => $id,
			'time'     => time(),
			'user'     => $user && isset( $user->ID ) ? (int) $user->ID : (int) get_current_user_id(),
			'login'    => $user && isset( $user->user_login ) ? (string) $user->user_login : '',
			'via'      => '' !== self::assistant( array( 'update-redirection', 'delete-redirection' ) ) ? 'assistant' : 'mcp',
			'action'   => $action,
			'rule'     => (int) $before['id'],
			'before'   => $before,
			'after'    => null,
			'reverted' => 0,
		);
		self::save_redirection_history( $history );
		return $id;
	}

	/** Completa el cambio con la regla como quedó (para notar si alguien la cambió después). */
	private static function settle_redirection( $cid, array $after ) {
		$history = self::redirection_history();
		foreach ( $history as $i => $entry ) if ( ( $entry['id'] ?? '' ) === $cid ) $history[ $i ]['after'] = $after;
		self::save_redirection_history( $history );
	}

	/** Lo que cambió entre dos versiones de una regla (null = no existe), para el registro: nombre => array( antes, después ). */
	private static function redirection_fields( array $before, $after ) {
		$R    = 'Digitalisimo_Integrations_Redirections';
		$text = function( $row, $key ) use ( $R ) {
			if ( ! is_array( $row ) || ! $row ) return '';
			if ( 'sources' === $key ) return implode( ' · ', array_map( array( $R, 'label' ), array_filter( (array) json_decode( (string) $row['sources'], true ), 'is_array' ) ) );
			return (string) ( $row[ $key ] ?? '' );
		};
		$out = array();
		foreach ( array( 'sources', 'url_to', 'header_code', 'status' ) as $key ) {
			$old = $text( $before, $key );
			$new = $text( $after, $key );
			if ( $old !== $new ) $out[ self::REDIRECT_NAMES[ $key ] ] = array( $old, $new );
		}
		return $out;
	}
}
