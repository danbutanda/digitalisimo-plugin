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
 * revert-redirection, con `manage_options` y bajo un candado de escritura (`Redirections::locked()`). Cambiar y borrar
 * guardan antes la regla completa en un respaldo propio (una opción por cambio, 90 días; los borrados aparte, hasta 2000),
 * lo releen y devuelven `change_id`; revert-redirection la deja exactamente como estaba. Las validaciones de
 * crear y cambiar son las mismas (`Redirections::check_rule()`). El registro de cambios guarda orígenes y destinos sin
 * contraseñas de la URL ni valores de parámetros secretos; la bitácora del MCP sólo el id.
 *
 * Clúster (pedido del 2026-12-02 desde la conversación de Metricool): update-post-seo también cambia `pillar` (la meta
 * `digitalisimo_seo_pillar`: 'on' o se borra) y `related_pillar` (la meta `_related_pillar`: id o se borra), con las
 * reglas de `Digitalisimo_Integrations_SEO_Clusters` (pilar publicado, marcado, de este sitio, sin ciclos; un pilar con
 * secundarios no se desmarca). Se valida antes de escribir nada; el historial guarda también qué metas no existían
 * (`absent`) para que revert-post-seo las borre en vez de dejarlas vacías, y escribir o deshacer el clúster vacía la
 * caché de página del contenido y de los pilares de antes y de ahora. El registro lo agrupa en «cluster».
 *
 * Texto guardado (encargo de la agencia del 2026-12-04): refresh-content-text rehace `post_content` de las páginas del
 * constructor cuando quedó atrás respecto de su diseño (`Digitalisimo_Integrations_Design_Text`). No contradice lo de
 * arriba: lo que la página dice es su diseño, que no se toca; `post_content` es ahí la copia que el constructor deja
 * para búsquedas, extractos y análisis, y se rehace con su propia rutina. Sin `apply` sólo informa; nunca corre solo.
 * El texto anterior de cada página rehecha se guarda aparte (una opción sin autoload por página, 90 días, las 300 más
 * recientes) y queda en el historial del contenido: revert-post-seo lo devuelve letra por letra, si no cambió después.
 */
class Digitalisimo_Integrations_SEO_Abilities_Write {
	const HISTORY = 'digitalisimo_seo_history';
	const KEEP    = 20;
	/** Campos del clúster => su meta (no llevan el prefijo digitalisimo_seo_ de los demás). */
	const CLUSTER = array( 'pillar' => 'digitalisimo_seo_pillar', 'related_pillar' => '_related_pillar' );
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
		// Pilar y pilar relacionado de cada contenido (2026-12-02).
		'cluster'   => array( '', 'Clústeres: pilar y pilar relacionado' ),
		// La copia del texto de las páginas del constructor (refresh-content-text).
		'content'   => array( '', 'Texto guardado de las páginas del constructor' ),
	);
	/** Campo de update-post-seo => parte que lo gobierna. */
	const FIELD_PART = array( 'title' => 'meta', 'description' => 'meta', 'keywords' => 'meta', 'social_title' => 'meta', 'social_description' => 'meta', 'breadcrumb_title' => 'meta', 'schema_type' => 'schema', 'canonical' => 'index', 'noindex' => 'index', 'nofollow' => 'index', 'pillar' => 'cluster', 'related_pillar' => 'cluster', 'content_text' => 'content' );
	/** Tipos de schema que el editor deja elegir en cada contenido ('' = automático). */
	const SCHEMA_TYPES = array( '', 'Article', 'WebPage', 'FAQPage', 'Service', 'Product', 'LocalBusiness', 'Person' );
	/** Registro de cambios de las abilities de escritura (sin autoload): las últimas LOG_KEEP entradas, con su parte. */
	const LOG      = 'digitalisimo_seo_ability_log';
	const LOG_KEEP = 200;
	/** Respaldos para revert-redirection: una opción sin autoload por cambio (prefijo + tipo + change_id). */
	const UNDO_PREFIX = 'digitalisimo_seo_redirect_undo_';
	/** Días que se guarda cada respaldo (como la bitácora del MCP) y cuántos de cada tipo como mucho. */
	const UNDO_DAYS = 90;
	const UNDO_KEEP = array( 'update' => 500, 'delete' => 2000 );
	/** refresh-content-text: páginas por llamada (por defecto y tope) y segundos que una llamada dedica a leer diseños. */
	const REFRESH_LIMIT   = 20;
	const REFRESH_MAX     = 50;
	const REFRESH_SECONDS = 20;
	/**
	 * Estados de los contenidos que se revisan. Los programados (future) no: guardar uno vuelve a programar su
	 * publicación, y uno cuya hora ya pasó sin publicarse saldría publicado.
	 */
	const REFRESH_STATUSES = array( 'publish', 'draft', 'pending', 'private' );
	/**
	 * El texto anterior de una página rehecha: una opción sin autoload por página (prefijo + ID) con el texto, cuándo,
	 * quién y la huella de lo que quedó escrito, y un índice (ID => fecha) para caducarlas sin leerlas.
	 */
	const TEXT_UNDO       = 'digitalisimo_seo_text_undo_';
	const TEXT_UNDO_INDEX = 'digitalisimo_seo_text_undo_index';
	const TEXT_UNDO_KEEP  = 300;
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
		$props['pillar']                     = array( 'type' => 'boolean', 'description' => 'true lo marca como contenido pilar; false quita la marca (se rechaza si aún es el pilar relacionado de otros: cámbiales antes el suyo).' );
		$props['related_pillar']             = array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Id del pilar relacionado: un contenido publicado de este sitio, marcado como pilar, que no sea éste ni haga un ciclo. 0 lo quita.' );
		$r_id     = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID de la regla (lo da get-redirections).' );
		$r_target = array( 'type' => 'string', 'maxLength' => 2000, 'description' => 'Ruta del sitio (/pagina-nueva/) o URL http(s). Vacío sólo con 410 o 451.' );
		$r_code   = array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 410, 451 ), 'description' => '301 permanente, 302 o 307 temporal, 410 eliminado, 451 no disponible por motivos legales (410 y 451 sin destino).' );
		$r_cmp    = array( 'type' => 'string', 'enum' => array( 'exact', 'start', 'end', 'contains', 'regex' ), 'description' => 'Cómo se compara el origen: exact (igual), start (empieza por), end (termina en), contains (contiene) o regex (expresión regular).' );
		return array(
			'update-post-seo'    => array( 'Cambiar los metadatos SEO de un contenido', 'Cambia sólo los campos enviados (título SEO, descripción, keywords, canonical, noindex, nofollow, datos sociales, título de miga, tipo de schema y clúster). Clúster: pillar (true marca el contenido como pilar; false quita la marca, y se rechaza si aún es el pilar relacionado de otros contenidos) y related_pillar (id del pilar del que cuelga: publicado, de este sitio, marcado como pilar, distinto del propio contenido y sin ciclos; un pilar puede colgar de otro pilar general; 0 lo quita). Las migas y su BreadcrumbList ponen el pilar relacionado entre Inicio y el contenido. Si algo no vale responde error y no cambia nada. Al cambiar el clúster vacía la caché de página del contenido y de los pilares de antes y de ahora (cache en la respuesta). Exige poder editar ese contenido. Guarda los valores anteriores en el historial del contenido para poder deshacerlo exacto con revert-post-seo. No cambia el texto, el estado ni el enlace del contenido.', array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => $props, 'additionalProperties' => false ), array( __CLASS__, 'update_post_seo' ), array( __CLASS__, 'can_edit' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			'revert-post-seo'    => array( 'Deshacer el último cambio SEO de un contenido', 'Restaura los valores anteriores al último cambio registrado en el historial del contenido (hecho por una ability), también el pilar y el pilar relacionado (una meta que no existía vuelve a no existir), y vacía la caché de página si el clúster cambió. Si el último cambio fue rehacer el texto guardado de la página (refresh-content-text), devuelve el texto anterior letra por letra; si ese texto cambió después o su copia caducó, no lo toca y lo avisa (warnings).', array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => $props['post_id'] ), 'additionalProperties' => false ), array( __CLASS__, 'revert_post_seo' ), array( __CLASS__, 'can_edit' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
			'create-redirection' => array( 'Crear una redirección', 'Crea una redirección del sitio (301 por defecto). Si el origen ya tiene una regla, por defecto responde error con el id y los datos de la existente, sin tocarla; con if_exists: "update" le pone este destino y este código y la activa (devuelve change_id), y con "return" la devuelve sin cambiarla. Rechaza bucles, cadenas (un destino que ya redirige), expresiones regulares inválidas, destinos cuyo dominio pondría una captura ($1) y 410/451 con destino.', array( 'type' => 'object', 'required' => array( 'source' ), 'properties' => array( 'source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Ruta de origen, como /pagina-anterior/, o la expresión regular con comparison "regex".' ), 'target' => $r_target, 'code' => $r_code, 'comparison' => $r_cmp, 'if_exists' => array( 'type' => 'string', 'enum' => array( 'error', 'update', 'return' ), 'description' => 'Qué hacer si el origen ya tiene regla: "error" (por defecto), "update" o "return".' ) ), 'additionalProperties' => false ), array( __CLASS__, 'create_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
			'update-redirection' => array( 'Cambiar una redirección', 'Cambia una sola regla, elegida por id o por source (su origen tal como lo devuelve get-redirections; si ese origen lo tienen varias reglas, responde error con sus id). Cambia sólo lo que se envía: target (destino), code, status (active o inactive), new_source (nuevo origen) y comparison. Valida igual que create-redirection: sin bucles ni cadenas, expresión regular válida, ningún dominio puesto por una captura, 410/451 sin destino (al pasar a 410 o 451 el destino se quita) y ningún origen que ya tenga otra regla. Guarda la regla anterior y devuelve change_id para deshacerlo con revert-redirection. Con dry_run: true sólo valida y responde el antes y el después, sin guardar.', array( 'type' => 'object', 'properties' => array( 'id' => $r_id, 'source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Origen de la regla a cambiar, como lo devuelve get-redirections (otra forma de elegirla, en lugar de id o junto con id si la regla tiene varios orígenes).' ), 'new_source' => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Nuevo origen.' ), 'comparison' => $r_cmp, 'target' => $r_target, 'code' => $r_code, 'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ), 'description' => 'active la aplica; inactive la deja guardada sin aplicarla.' ), 'dry_run' => array( 'type' => 'boolean', 'description' => 'Sólo validar y mostrar el antes y el después, sin guardar.' ) ), 'additionalProperties' => false ), array( __CLASS__, 'update_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), array( 'dry_run' => true ) ),
			'delete-redirection' => array( 'Borrar una redirección', 'Borra la regla id. Antes guarda una copia completa (orígenes, destino, código, estado, visitas, fechas, categoría y programación) y devuelve change_id: durante 90 días (hasta los 2000 borrados más recientes) revert-redirection la vuelve a poner igual, con el mismo id (o con uno nuevo si ese id ya es de otra regla). Responde también cuántas copias de borrados quedan (backups).', array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array( 'id' => $r_id ), 'additionalProperties' => false ), array( __CLASS__, 'delete_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ) ),
			'revert-redirection' => array( 'Deshacer un cambio de redirección', 'Deshace un update-redirection o un delete-redirection por su change_id: deja la regla exactamente como estaba (una borrada vuelve con el mismo id, sus visitas y sus fechas). Si la regla cambió después, no hace nada y dice qué cambió, salvo force: true. Nunca deja dos reglas con el mismo origen: si otra lo ocupó después, responde error con su id. Si el id de una regla borrada ya lo tiene otra, vuelve con un id nuevo. Avisa si lo restaurado hace un bucle o una cadena con las reglas de ahora, y, al deshacer un cambio, devuelve undo_change_id para deshacer el propio deshacer (al deshacer un borrado no hay: se vuelve a borrar con delete-redirection).', array( 'type' => 'object', 'required' => array( 'change_id' ), 'properties' => array( 'change_id' => array( 'type' => 'string', 'maxLength' => 64, 'description' => 'Id del cambio, como «red_3f9a…».' ), 'force' => array( 'type' => 'boolean', 'description' => 'Deshacer aunque la regla haya cambiado después.' ) ), 'additionalProperties' => false ), array( __CLASS__, 'revert_redirection' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
			'refresh-content-text' => array( 'Rehacer el texto guardado de las páginas del constructor', 'Las páginas hechas con el constructor guardan, además de su diseño, una copia de su texto (post_content) que usan las búsquedas del sitio, los extractos, las descripciones automáticas y los análisis. Esa copia queda atrás cuando el diseño cambia sin pasar por el editor (por ejemplo, al publicar por el MCP los cambios de una página ya publicada). Sin apply sólo revisa y responde cuáles quedaron atrás (result: stale, con sus palabras de antes y de después), sin cambiar nada. Con apply: true rehace esa copia con la rutina del propio constructor (la de su botón «Actualizar»). De la entrada sólo cambia post_content: el estado, el enlace, el título, el extracto, las fechas (tampoco la de modificación) y la plantilla de página se conservan como estén en ese momento; como en todo guardado, se avisa a los buscadores si IndexNow está encendido. El texto anterior de cada página rehecha se guarda 90 días (las 300 más recientes) y revert-post-seo, con el post_id de esa página, lo devuelve letra por letra si no cambió después. Si el texto nuevo tiene menos de la mitad de palabras que el guardado no se aplica (shrunk): puede ser lo esperado (la página guardaba el texto de otra) o un complemento apagado que dejó el diseño sin sus widgets; revísala y repite con force: true. Si la página cambió mientras se revisaba (otro texto, papelera, programada) no se guarda (changed). Tras guardar se comprueba lo que quedó en la base: si no dice lo verificado se devuelve el texto anterior (failed), y si un gancho de guardado falló después de escribir se informa (hook_error). Nunca toca el diseño ni una página que no sea del constructor, nunca deja vacío un texto (un diseño sin texto se salta: empty) y no reescribe una página cuyo diseño dice otra cosa cada vez que se pinta, como una lista en orden aleatorio (unstable). Los contenidos programados y los de la papelera no se revisan. Recorre el sitio por lotes: limit (20 por defecto, 50 como máximo) y after_id (el next_after_id de la respuesta anterior) hasta que responde done: true; con post_id revisa sólo ese contenido. Exige poder administrar el sitio.', array( 'type' => 'object', 'default' => array(), 'properties' => array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo este contenido.' ), 'after_id' => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Sigue después de este ID (next_after_id de la respuesta anterior).' ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::REFRESH_MAX, 'description' => 'Páginas por llamada (20 por defecto).' ), 'apply' => array( 'type' => 'boolean', 'description' => 'true rehace el texto guardado de las que quedaron atrás; sin él sólo informa.' ), 'force' => array( 'type' => 'boolean', 'description' => 'true rehace también las páginas cuyo texto nuevo tiene menos de la mitad de palabras que el guardado (shrunk).' ) ), 'additionalProperties' => false ), array( __CLASS__, 'refresh_content_text' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ) ),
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
		$input = (array) $input;
		$post  = self::post( $input );
		if ( ! $post ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID.' );
		// El clúster se valida antes de escribir nada: con un error no cambia ni el resto de la llamada.
		$cluster = self::cluster_changes( $post, $input );
		if ( is_wp_error( $cluster ) ) return $cluster;
		$current = array();
		foreach ( array_keys( self::FIELDS ) as $field ) $current[ $field ] = (string) get_post_meta( $post->ID, 'digitalisimo_seo_' . $field, true );
		// El tipo de schema se compara con lo efectivo, como el editor (Schema_Graph::choice_change): un Service heredado
		// sin marca cuenta como «Automático». El historial guarda la meta cruda y la marca para deshacer exacto.
		$graph     = class_exists( 'Digitalisimo_Integrations_Schema_Graph' ) && method_exists( 'Digitalisimo_Integrations_Schema_Graph', 'choice_change' );
		$effective = $current;
		if ( $graph ) $effective['schema_type'] = Digitalisimo_Integrations_Schema_Graph::effective_choice( $post );
		$changes  = self::changes( $effective, $input );
		$explicit = null;
		if ( isset( $changes['schema_type'] ) ) {
			$changes['schema_type'][0] = $current['schema_type'];
			// Con el mismo tipo crudo (un Service heredado elegido a mano) lo que cambia es la marca.
			if ( $graph ) $explicit = (string) get_post_meta( $post->ID, Digitalisimo_Integrations_SEO_Suite::P . Digitalisimo_Integrations_Schema_Graph::EXPLICIT_META, true );
		}
		foreach ( $changes as $field => $pair ) self::write( $post->ID, $field, $pair[1] );
		if ( null !== $explicit ) Digitalisimo_Integrations_Schema_Graph::write_explicit( $post->ID, '' === $changes['schema_type'][1] ? '' : '1' );
		$absent = array();
		foreach ( $cluster as $field => $pair ) {
			if ( ! metadata_exists( 'post', $post->ID, self::CLUSTER[ $field ] ) ) $absent[] = $field;
			self::write_cluster( $post->ID, $field, $pair[1] );
		}
		$changes += $cluster;
		if ( $changes ) {
			$history   = get_post_meta( $post->ID, self::HISTORY, true );
			$history   = is_array( $history ) ? $history : array();
			$history[] = array( 'time' => time(), 'user' => get_current_user_id(), 'via' => '' !== self::assistant( array( 'update-post-seo' ) ) ? 'assistant' : 'ability', 'before' => array_map( function( $pair ) { return $pair[0]; }, $changes ) ) + ( $absent ? array( 'absent' => $absent ) : array() ) + ( null !== $explicit ? array( 'schema_explicit' => $explicit ) : array() );
			update_post_meta( $post->ID, self::HISTORY, array_slice( $history, -self::KEEP ) );
			self::log( 'update-post-seo', 'post', $post->ID, $changes );
		}
		$out = array( 'post_id' => $post->ID, 'changed' => array_keys( $changes ) );
		if ( $cluster ) $out['cache'] = Digitalisimo_Integrations_SEO_Clusters::purge( Digitalisimo_Integrations_SEO_Clusters::affected( $post->ID, $cluster ) );
		$out['seo'] = Digitalisimo_Integrations_SEO_Abilities::get_post_seo( array( 'post_id' => $post->ID ) );
		return $out;
	}

	/**
	 * Cambios reales del clúster (campo => array( anterior, nuevo ), con '' para «sin marca» o «sin pilar»), o el error que
	 * impide hacerlos. No escribe nada.
	 *
	 * @return array|WP_Error
	 */
	private static function cluster_changes( $post, array $input ) {
		$want = array_intersect_key( $input, self::CLUSTER );
		if ( ! $want ) return array();
		if ( ! class_exists( 'Digitalisimo_Integrations_SEO_Clusters' ) ) return new WP_Error( 'digitalisimo_seo_cluster_unavailable', 'El módulo de clústeres no está disponible.', array( 'status' => 500 ) );
		$C   = 'Digitalisimo_Integrations_SEO_Clusters';
		$out = array();
		if ( array_key_exists( 'pillar', $want ) ) {
			$old = (string) get_post_meta( $post->ID, $C::PILLAR, true );
			$new = self::flag( $want['pillar'] ) ? 'on' : '';
			if ( ( 'on' === $old ) !== ( 'on' === $new ) ) {
				if ( '' === $new && ( $error = $C::check_unmark( $post->ID ) ) ) return $error;
				$out['pillar'] = array( $old, $new );
			}
		}
		if ( array_key_exists( 'related_pillar', $want ) ) {
			$raw = $want['related_pillar'];
			if ( null !== $raw && '' !== $raw && ( ! is_numeric( $raw ) || (int) $raw < 0 || (float) $raw !== (float) (int) $raw ) ) return new WP_Error( 'digitalisimo_seo_cluster_invalid', 'related_pillar es el id de un contenido pilar (0 lo quita).', array( 'status' => 400 ) );
			$new = absint( $raw );
			$old = (string) get_post_meta( $post->ID, $C::RELATED, true );
			if ( $new && ( $error = $C::check_related( $post->ID, $new ) ) ) return $error;
			if ( $new ? absint( $old ) !== $new || (string) $new !== $old : '' !== $old ) $out['related_pillar'] = array( $old, $new ? (string) $new : '' );
		}
		return $out;
	}

	/** Escribe un campo del clúster como el editor: 'on' o el id; '' borra la meta. */
	private static function write_cluster( $post_id, $field, $value ) {
		$key = self::CLUSTER[ $field ];
		if ( '' === (string) $value ) delete_post_meta( $post_id, $key );
		else update_post_meta( $post_id, $key, 'related_pillar' === $field ? absint( $value ) : (string) $value );
	}

	public static function revert_post_seo( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID.' );
		$history = get_post_meta( $post->ID, self::HISTORY, true );
		if ( ! is_array( $history ) || ! $history ) return new WP_Error( 'digitalisimo_seo_no_history', 'Este contenido no tiene cambios que deshacer.' );
		$last   = end( $history );
		$before = array_intersect_key( (array) ( $last['before'] ?? array() ), self::FIELDS + self::CLUSTER );
		$absent = (array) ( $last['absent'] ?? array() );
		array_pop( $history );
		$changes = array();
		$cluster = array();
		// El último cambio fue rehacer el texto guardado (refresh-content-text): vuelve el anterior, si no cambió después.
		$text = null;
		if ( isset( $last['before']['content_text'] ) ) {
			$text = self::revert_text( $post, (string) $last['before']['content_text'] );
			if ( $text[0] ) $changes['content_text'] = array( 'texto rehecho', 'texto anterior' );
		}
		foreach ( $before as $field => $value ) {
			if ( isset( self::CLUSTER[ $field ] ) ) {
				// Exacto: una meta que no existía se borra; una vacía o con valor vuelve tal cual.
				$key               = self::CLUSTER[ $field ];
				$cluster[ $field ] = array( (string) get_post_meta( $post->ID, $key, true ), (string) $value );
				$changes[ $field ] = $cluster[ $field ];
				if ( in_array( $field, $absent, true ) ) delete_post_meta( $post->ID, $key );
				else update_post_meta( $post->ID, $key, 'related_pillar' === $field && '' !== (string) $value ? absint( $value ) : (string) $value );
				continue;
			}
			$changes[ $field ] = array( (string) get_post_meta( $post->ID, 'digitalisimo_seo_' . $field, true ), (string) $value );
			self::write( $post->ID, $field, (string) $value );
			// La marca de elección a mano vuelve como estaba (cambios guardados antes de existir la marca no la traen).
			if ( 'schema_type' === $field && array_key_exists( 'schema_explicit', $last ) && class_exists( 'Digitalisimo_Integrations_Schema_Graph' ) ) Digitalisimo_Integrations_Schema_Graph::write_explicit( $post->ID, (string) $last['schema_explicit'] );
		}
		$history ? update_post_meta( $post->ID, self::HISTORY, $history ) : delete_post_meta( $post->ID, self::HISTORY );
		if ( $changes ) self::log( 'revert-post-seo', 'post', $post->ID, $changes );
		$out = array( 'post_id' => $post->ID, 'restored' => array_keys( (array) ( $last['before'] ?? array() ) ), 'remaining' => count( $history ) );
		if ( $text && ! $text[0] ) {
			$out['restored']   = array_values( array_diff( $out['restored'], array( 'content_text' ) ) );
			$out['warnings'][] = array( 'code' => 'content_text_not_restored', 'message' => $text[1] );
		}
		if ( $cluster && class_exists( 'Digitalisimo_Integrations_SEO_Clusters' ) ) {
			$C            = 'Digitalisimo_Integrations_SEO_Clusters';
			$out['cache'] = $C::purge( $C::affected( $post->ID, $cluster ) );
			// Deshacer es exacto aunque deje el clúster inconsistente con lo que cambió después: se avisa.
			if ( ! $C::is_pillar( $post->ID ) && ( $secondaries = $C::secondaries( $post->ID, 50 ) ) ) $out['warnings'][] = array( 'code' => 'secondaries_without_pillar', 'message' => 'Ya no es pilar, pero sigue siendo el pilar relacionado de #' . implode( ', #', $secondaries ) . '.', 'secondaries' => $secondaries );
			if ( null !== ( $issue = $C::issue( $post->ID ) ) ) $out['warnings'][] = array( 'code' => 'related_pillar_' . $issue, 'message' => 'El pilar relacionado restaurado no es válido ahora (' . $issue . '); revisa get-clusters.' );
		}
		return $out;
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
	/* Texto guardado de las páginas del constructor.                       */
	/* ------------------------------------------------------------------ */

	/** IDs de las páginas del constructor con SEO, de menor a mayor a partir de $after, y cuántas hay en total. */
	private static function builder_pages( $after, $limit ) {
		global $wpdb;
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) Digitalisimo_Integrations_Editorial::content_types() ) ) );
		if ( ! $types ) return array( array(), 0 );
		$in_types  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$in_status = implode( ',', array_fill( 0, count( self::REFRESH_STATUSES ), '%s' ) );
		$from      = "FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s WHERE p.post_type IN ($in_types) AND p.post_status IN ($in_status)";
		$args      = array_merge( array( Digitalisimo_Integrations_Design_Text::MODE, 'builder' ), $types, self::REFRESH_STATUSES );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Sólo marcadores %s y %d generados aquí.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) $from", $args ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID $from AND p.ID > %d ORDER BY p.ID ASC LIMIT %d", array_merge( $args, array( (int) $after, (int) $limit ) ) ) );
		// phpcs:enable
		return array( array_map( 'intval', (array) $ids ), $total );
	}

	public static function refresh_content_text( $input ) {
		$input = is_array( $input ) ? $input : array();
		$text  = 'Digitalisimo_Integrations_Design_Text';
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'digitalisimo_seo_forbidden', 'Hace falta poder administrar el sitio (manage_options) para rehacer el texto guardado de las páginas. No se cambió nada.', array( 'status' => 403 ) );
		if ( ! class_exists( $text ) || ! $text::available() ) return new WP_Error( 'digitalisimo_seo_builder_unavailable', 'El constructor de páginas no está activo en este sitio: no hay diseños que leer. No se cambió nada.', array( 'status' => 409 ) );
		$apply = self::flag( $input['apply'] ?? false );
		$limit = min( self::REFRESH_MAX, max( 1, absint( $input['limit'] ?? 0 ) ?: self::REFRESH_LIMIT ) );
		$one   = absint( $input['post_id'] ?? 0 );
		$after = absint( $input['after_id'] ?? 0 );
		if ( $one ) {
			$post = get_post( $one );
			if ( ! $post || ! in_array( $post->post_type, Digitalisimo_Integrations_Editorial::content_types(), true ) || ! in_array( $post->post_status, self::REFRESH_STATUSES, true ) ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID, o está programado o en la papelera. No se cambió nada.', array( 'status' => 404 ) );
			$ids   = array( $one );
			$total = 1;
		} else {
			list( $ids, $total ) = self::builder_pages( $after, $limit );
		}
		$force   = self::flag( $input['force'] ?? false );
		$count   = array( 'checked' => 0, 'current' => 0, 'stale' => 0, 'updated' => 0, 'shrunk' => 0, 'skipped' => 0, 'failed' => 0 );
		$pages   = array();
		$started = microtime( true );
		$last    = $after;
		$cut     = false;
		$errors  = 0;
		foreach ( $ids as $id ) {
			// El tiempo se mira antes de cada página (no de la primera): una llamada siempre avanza.
			if ( $count['checked'] && microtime( true ) - $started > self::REFRESH_SECONDS ) { $cut = true; break; }
			$last = (int) $id;
			$post = get_post( $id );
			if ( ! $post ) continue;
			$r = $text::refresh( $post, $apply, array( 'force' => $force, 'statuses' => self::REFRESH_STATUSES ) );
			$count['checked']++;
			if ( 'current' === $r['result'] ) { $count['current']++; continue; }
			if ( in_array( $r['result'], array( 'stale', 'shrunk', 'updated', 'failed' ), true ) ) $count['stale']++;
			$row = array( 'post_id' => (int) $id, 'title' => wp_strip_all_tags( (string) get_the_title( $post ) ), 'status' => (string) $post->post_status, 'result' => $r['result'], 'words_before' => (int) $r['words_before'], 'words_after' => (int) $r['words_after'] );
			if ( 'updated' === $r['result'] ) {
				$count['updated']++;
				$row['can_undo'] = self::remember_text( (int) $id, (string) $r['before'] );
				if ( ! empty( $r['hook_error'] ) ) { $errors++; $row['hook_error'] = true; }
				self::log( 'refresh-content-text', 'post', (int) $id, array( 'content_text' => array( $r['words_before'] . ' palabras', $r['words_after'] . ' palabras' ) ) );
			} elseif ( 'failed' === $r['result'] ) {
				$count['failed']++;
				$row['detail']   = (string) ( $r['detail'] ?? '' );
				$row['restored'] = ! empty( $r['restored'] );
			} elseif ( 'shrunk' === $r['result'] ) {
				$count['shrunk']++;
			} elseif ( 'stale' !== $r['result'] ) {
				$count['skipped']++;
			}
			$pages[] = $row;
		}
		$more = ! $one && ( $cut || count( $ids ) >= $limit );
		$left = $count['stale'] - $count['updated'] - $count['failed'] - $count['shrunk'];
		if ( $apply ) $note = $count['updated'] ? 'Se rehízo el texto guardado de ' . $count['updated'] . ' página(s) con la rutina del constructor; el diseño no cambió. El texto anterior de cada una se guarda 90 días: revert-post-seo con su post_id lo devuelve.' : 'No se rehízo nada en este lote.';
		else $note = $left ? 'Simulación: no se cambió nada. ' . $left . ' página(s) de este lote tienen el texto guardado atrasado; repite con apply: true (y los mismos post_id o after_id) para rehacerlo.' : 'Simulación: no se cambió nada' . ( $count['shrunk'] ? '.' : ' y ninguna página de este lote quedó atrás.' );
		if ( $count['shrunk'] ) $note .= ' ' . $count['shrunk'] . ' no se ' . ( $apply ? 'rehicieron' : 'rehacen' ) . ' sin force (shrunk): su texto nuevo tiene menos de la mitad de palabras que el guardado. Revisa que la página se vea completa (un complemento apagado deja el diseño sin sus widgets) y repite con force: true.';
		if ( $errors ) $note .= ' En ' . $errors . ' el texto sí quedó guardado, pero un gancho de guardado de otro plugin falló después (hook_error): revisa el registro de errores de PHP.';
		if ( $count['failed'] ) $note .= ' ' . $count['failed'] . ' no se rehicieron (failed): not_saved o error, WordPress no guardó el texto; mismatch, lo guardado no decía lo verificado y se devolvió el texto anterior (restored).';
		if ( $count['skipped'] ) $note .= ' ' . $count['skipped'] . ' se saltaron: empty (su diseño no tiene texto), unreadable (el diseño no se pudo leer), unstable (el diseño dice otra cosa cada vez que se pinta), changed (la página cambió mientras se revisaba) o not_built (no es una página del constructor).';
		if ( $more ) $note .= ' Quedan páginas por revisar: repite con after_id ' . $last . '.';
		return array( 'applied' => $apply, 'total' => (int) $total ) + $count + array( 'pages' => $pages, 'next_after_id' => $more ? $last : null, 'done' => ! $more, 'note' => $note );
	}

	/**
	 * Guarda el texto anterior de una página recién rehecha para poder devolverlo: la opción de la página (la última vez
	 * que se rehízo), su lugar en el índice y una entrada en el historial del contenido, el mismo que deshace
	 * revert-post-seo. Caduca lo viejo. Devuelve si quedó guardado.
	 */
	private static function remember_text( $post_id, $before ) {
		$now     = get_post( $post_id );
		$written = $now ? sha1( (string) $now->post_content ) : '';
		// add_option() no pisa una opción que ya existe (y fija el autoload): la anterior de esta página se quita antes.
		delete_option( self::TEXT_UNDO . $post_id );
		if ( ! add_option( self::TEXT_UNDO . $post_id, array( 'time' => time(), 'user' => (int) get_current_user_id(), 'content' => $before, 'written' => $written ), '', false ) ) return false;
		$index = get_option( self::TEXT_UNDO_INDEX, array() );
		$index = is_array( $index ) ? $index : array();
		unset( $index[ $post_id ] );
		$index[ $post_id ] = time();
		$limit = time() - self::UNDO_DAYS * DAY_IN_SECONDS;
		$drop  = array();
		foreach ( $index as $id => $time ) if ( (int) $time < $limit ) $drop[] = $id;
		$drop  = array_merge( $drop, array_slice( array_diff( array_keys( $index ), $drop ), 0, max( 0, count( $index ) - count( $drop ) - self::TEXT_UNDO_KEEP ) ) );
		foreach ( $drop as $id ) { delete_option( self::TEXT_UNDO . (int) $id ); unset( $index[ $id ] ); }
		update_option( self::TEXT_UNDO_INDEX, $index, false );
		$history   = get_post_meta( $post_id, self::HISTORY, true );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array( 'time' => time(), 'user' => get_current_user_id(), 'via' => '' !== self::assistant( array( 'refresh-content-text' ) ) ? 'assistant' : 'ability', 'before' => array( 'content_text' => sha1( $before ) ) );
		update_post_meta( $post_id, self::HISTORY, array_slice( $history, -self::KEEP ) );
		return true;
	}

	/**
	 * Deshace un refresh-content-text (lo llama revert-post-seo cuando el último cambio del historial es ése): devuelve
	 * el texto anterior letra por letra, sólo si el guardado no cambió desde entonces y la copia sigue ahí y es la de ese
	 * cambio. Devuelve array( ¿restaurado?, motivo si no ).
	 */
	private static function revert_text( $post, $hash ) {
		$saved = get_option( self::TEXT_UNDO . $post->ID, null );
		if ( ! is_array( $saved ) || ! is_string( $saved['content'] ?? null ) || sha1( $saved['content'] ) !== (string) $hash ) return array( false, 'La copia del texto anterior ya no está (se guardan 90 días y las 300 páginas más recientes): no se cambió el texto.' );
		if ( sha1( (string) $post->post_content ) !== (string) ( $saved['written'] ?? '' ) ) return array( false, 'El texto guardado de la página cambió después de rehacerlo: no se devolvió el anterior para no pisar ese cambio.' );
		if ( ! class_exists( 'Digitalisimo_Integrations_Design_Text' ) || ! Digitalisimo_Integrations_Design_Text::restore( $post->ID, $saved['content'] ) ) return array( false, 'No se pudo escribir el texto anterior.' );
		delete_option( self::TEXT_UNDO . $post->ID );
		$index = get_option( self::TEXT_UNDO_INDEX, array() );
		if ( is_array( $index ) && isset( $index[ $post->ID ] ) ) { unset( $index[ $post->ID ] ); update_option( self::TEXT_UNDO_INDEX, $index, false ); }
		return array( true, '' );
	}

	/* ------------------------------------------------------------------ */
	/* Redirecciones.                                                       */
	/* ------------------------------------------------------------------ */

	private static function forbidden() { return new WP_Error( 'digitalisimo_seo_forbidden', 'Hace falta poder administrar el sitio (manage_options) para las redirecciones.', array( 'status' => 403 ) ); }

	private static function home_path() { return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ); }

	/** Casilla de la entrada como la lee la REST: «true», «1» y 1 valen sí; «false», «0» y '' valen no. */
	private static function flag( $value ) {
		if ( function_exists( 'rest_sanitize_boolean' ) ) return (bool) rest_sanitize_boolean( $value );
		if ( is_string( $value ) ) return ! in_array( strtolower( trim( $value ) ), array( '', 'false', '0' ), true );
		return (bool) $value;
	}

	public static function create_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		return Digitalisimo_Integrations_Redirections::locked( function() use ( $input ) { return self::create_locked( $input ); } );
	}

	private static function create_locked( array $input ) {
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
			if ( 'return' === $if_exists ) return array( 'id' => $id, 'created' => false, 'rule' => $view ) + ( count( $existing ) > 1 ? array( 'ids' => $existing ) : array() );
			if ( count( $existing ) > 1 ) {
				$code_name = 'update' === $if_exists ? 'digitalisimo_seo_redirect_ambiguous' : 'digitalisimo_seo_redirect_exists';
				return new WP_Error( $code_name, 'El origen ' . $R::label( $source ) . ' ya lo tienen varias reglas (#' . implode( ', #', $existing ) . '). No se cambió nada: elige una y cámbiala con update-redirection y su id.', array( 'status' => 409, 'id' => $id, 'ids' => $existing, 'rules' => array_map( function( $rid ) use ( $R ) { return $R::view( (array) $R::raw( $rid ) ); }, $existing ) ) );
			}
			if ( 'update' === $if_exists ) {
				$change = array( 'id' => $id, 'status' => 'active' );
				foreach ( array( 'target', 'code' ) as $key ) if ( array_key_exists( $key, $input ) ) $change[ $key ] = $input[ $key ];
				$result = self::update_locked( $change );
				if ( is_wp_error( $result ) ) return $result;
				if ( ! empty( $view['sources'] ) ) {
					$result['warnings']   = isset( $result['warnings'] ) ? (array) $result['warnings'] : array();
					$result['warnings'][] = array( 'code' => 'many_sources', 'message' => 'La regla #' . $id . ' tiene ' . count( $view['sources'] ) . ' orígenes (' . implode( ', ', array_column( $view['sources'], 'source' ) ) . '): el destino, el código y el estado valen para todos.' );
				}
				return array( 'id' => $id, 'created' => false, 'updated' => ! empty( $result['change_id'] ) ) + $result;
			}
			return new WP_Error( 'digitalisimo_seo_redirect_exists', 'Ya existe la regla #' . $id . ' para el origen ' . $view['source'] . ' (destino ' . ( '' !== $view['target'] ? $view['target'] : 'ninguno' ) . ', código ' . $view['code'] . ', ' . ( 'active' === $view['status'] ? 'activa' : 'inactiva' ) . '). No se cambió nada: usa update-redirection con id ' . $id . ', o repite con if_exists: "update".', array( 'status' => 409, 'id' => $id, 'ids' => $existing, 'existing' => $view ) );
		}
		$raw = trim( (string) ( $input['target'] ?? '' ) );
		$to  = $R::sanitize_target( $raw );
		if ( '' !== $raw && '' === $to ) return new WP_Error( 'digitalisimo_seo_redirect_target', 'El destino debe ser una ruta del sitio (/pagina/) o una URL http(s).', array( 'status' => 400 ) );
		$check = $R::check_rule( array( $source ), $to, $code, 'active', 0, false );
		if ( is_wp_error( $check ) ) return $check;
		// save() limpia el origen: recibe el que llegó (limpiarlo dos veces lo decodificaría dos veces: %2520 → %20 → « »).
		$id = $R::save( array( 'sources' => array( array( 'pattern' => (string) ( $input['source'] ?? '' ), 'comparison' => $comparison ) ), 'url_to' => $to, 'header_code' => $code, 'origin' => 'ability' ) );
		if ( is_wp_error( $id ) ) return $id;
		if ( ! $id ) return new WP_Error( 'digitalisimo_seo_redirect_write', 'No se pudo guardar la regla en la base de datos.', array( 'status' => 500 ) );
		self::log( 'create-redirection', 'redirection', (int) $id, array( 'source' => array( '', $R::label( $source ) ), 'target' => array( '', $to ), 'code' => array( '', (string) $code ) ) );
		$out = array( 'id' => (int) $id, 'created' => true, 'rule' => $R::view( (array) $R::raw( $id ) ) );
		if ( $check ) $out['warnings'] = $check;
		self::prune_redirections( 'delete' );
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
		return Digitalisimo_Integrations_Redirections::locked( function() use ( $input ) { return self::update_locked( $input ); } );
	}

	private static function update_locked( array $input ) {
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
			$cmp     = (string) ( $input['comparison'] ?? $current['comparison'] );
			if ( array_key_exists( 'new_source', $input ) ) {
				$clean = $R::sanitize_source( array( 'pattern' => (string) $input['new_source'], 'comparison' => $cmp, 'ignore' => $current['ignore'] ?? '' ), self::home_path() );
			} else {
				// Sólo cambia la comparación: el patrón guardado queda tal cual (sin volver a decodificarlo ni ponerle «/»).
				$pattern = (string) ( $current['pattern'] ?? '' );
				$clean   = array_key_exists( $cmp, $R::comparisons() ) && '' !== $pattern && ( 'regex' !== $cmp || $R::valid_regex( $pattern ) ) ? array( 'pattern' => $pattern, 'comparison' => $cmp, 'ignore' => 'case' === ( $current['ignore'] ?? '' ) ? 'case' : '' ) : null;
			}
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
		if ( self::flag( $input['dry_run'] ?? false ) ) return array( 'dry_run' => true, 'change_id' => null, 'id' => (int) $row['id'], 'changed' => $names, 'before' => $R::view( $row ), 'after' => $R::view( array_merge( $row, $after ) ), 'warnings' => $check, 'message' => 'Simulación: no se guardó nada.' );

		// Primero el respaldo (la regla completa de antes, guardado y releído) y después sólo las columnas que cambian.
		$cid = self::remember_redirection( 'update', $row );
		if ( is_wp_error( $cid ) ) return $cid;
		if ( ! $R::change( (int) $row['id'], array_intersect_key( $after, array_flip( $changed ) ) ) ) {
			self::forget_redirection( 'update', $cid );
			return new WP_Error( 'digitalisimo_seo_redirect_write', 'No se pudo escribir la regla en la base de datos. No se cambió nada.', array( 'status' => 500 ) );
		}
		$now = (array) $R::raw( (int) $row['id'] );
		self::settle_redirection( 'update', $cid, $now );
		self::prune_redirections( 'update' );
		self::prune_redirections( 'delete' );
		self::log( 'update-redirection', 'redirection', (int) $row['id'], self::redirection_fields( $row, $now ) );
		return array( 'change_id' => $cid, 'id' => (int) $row['id'], 'changed' => $names, 'before' => $R::view( $row ), 'after' => $R::view( $now ), 'warnings' => $check, 'revert' => 'revert-redirection con change_id «' . $cid . '» la deja como estaba.' );
	}

	public static function delete_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		return Digitalisimo_Integrations_Redirections::locked( function() use ( $input ) { return self::delete_locked( $input ); } );
	}

	private static function delete_locked( array $input ) {
		$R   = 'Digitalisimo_Integrations_Redirections';
		$R::maybe_install();
		$id  = absint( $input['id'] ?? 0 );
		$row = $R::raw( $id );
		if ( ! $row ) return new WP_Error( 'digitalisimo_seo_redirect_not_found', 'No hay una redirección con el id ' . $id . '.', array( 'status' => 404 ) );
		// Nunca se borra sin el respaldo guardado y releído.
		$cid = self::remember_redirection( 'delete', $row );
		if ( is_wp_error( $cid ) ) return $cid;
		if ( ! $R::remove( $id ) ) {
			self::forget_redirection( 'delete', $cid );
			return new WP_Error( 'digitalisimo_seo_redirect_write', 'No se pudo borrar la regla de la base de datos. No se cambió nada.', array( 'status' => 500 ) );
		}
		$kept = self::prune_redirections( 'delete' );
		self::prune_redirections( 'update' );
		self::log( 'delete-redirection', 'redirection', $id, self::redirection_fields( $row, null ) );
		return array( 'change_id' => $cid, 'deleted' => $R::view( $row ), 'backups' => array( 'kept' => $kept, 'days' => self::UNDO_DAYS, 'max' => self::UNDO_KEEP['delete'] ), 'revert' => 'revert-redirection con change_id «' . $cid . '» la vuelve a poner igual, con el id ' . $id . ', durante ' . self::UNDO_DAYS . ' días.' );
	}

	public static function revert_redirection( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return self::forbidden();
		return Digitalisimo_Integrations_Redirections::locked( function() use ( $input ) { return self::revert_locked( $input ); } );
	}

	private static function revert_locked( array $input ) {
		$R   = 'Digitalisimo_Integrations_Redirections';
		$cid = is_scalar( $input['change_id'] ?? null ) ? (string) $input['change_id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $cid ) ) return new WP_Error( 'digitalisimo_seo_redirect_change', 'change_id no es válido.', array( 'status' => 400 ) );
		$found = self::find_redirection_change( $cid );
		if ( ! $found ) return new WP_Error( 'digitalisimo_seo_redirect_change', 'No hay un cambio de redirección con ese id (los cambios se guardan ' . self::UNDO_DAYS . ' días; los borrados, hasta ' . self::UNDO_KEEP['delete'] . ').', array( 'status' => 404 ) );
		list( $kind, $entry ) = $found;
		if ( ! empty( $entry['reverted'] ) ) return new WP_Error( 'digitalisimo_seo_redirect_reverted', 'Ese cambio ya se deshizo el ' . gmdate( 'Y-m-d H:i', (int) $entry['reverted'] ) . ' UTC.', array( 'status' => 409 ) );
		$R::maybe_install();
		$force     = self::flag( $input['force'] ?? false );
		$before    = (array) ( $entry['before'] ?? array() );
		$rid       = (int) ( $entry['rule'] ?? 0 );
		$deleted   = 'delete' === $kind;
		$now       = $R::raw( $rid );
		$same      = $now && (string) ( $now['created'] ?? '' ) === (string) ( $before['created'] ?? '' );
		$new_id    = false;
		$conflicts = array();
		if ( $deleted && $now ) {
			// Su id lo tiene otra regla (el autoincremento se reinició): vuelve con un id nuevo, sin tocar la otra.
			if ( $same ) return new WP_Error( 'digitalisimo_seo_redirect_conflict', 'La regla #' . $rid . ' ya está puesta otra vez: no hay nada que deshacer.', array( 'status' => 409 ) );
			$new_id = true;
		}
		if ( ! $deleted ) {
			if ( ! $now ) return new WP_Error( 'digitalisimo_seo_redirect_gone', 'La regla #' . $rid . ' ya no existe. Si se borró con delete-redirection, deshaz ese borrado con su change_id.', array( 'status' => 409 ) );
			if ( ! $same ) return new WP_Error( 'digitalisimo_seo_redirect_conflict', 'El id #' . $rid . ' ahora es de otra regla (creada el ' . (string) $now['created'] . ' UTC): no se toca, ni con force.', array( 'status' => 409, 'rule' => $R::view( $now ) ) );
			$after = (array) ( $entry['after'] ?? array() );
			foreach ( $R::EDITABLE as $key ) if ( (string) ( $now[ $key ] ?? '' ) !== (string) ( $after[ $key ] ?? '' ) ) $conflicts[] = self::REDIRECT_NAMES[ $key ];
			if ( $conflicts && ! $force ) return new WP_Error( 'digitalisimo_seo_redirect_conflict', 'No se deshizo nada: la regla #' . $rid . ' cambió después (' . implode( ', ', $conflicts ) . '). Reenvía con force: true para volver de todos modos a como estaba; lo que se pise se podrá recuperar con el change_id que devuelva.', array( 'status' => 409, 'conflicts' => $conflicts, 'rule' => $R::view( $now ) ) );
		}
		// Nunca dos reglas con el mismo origen, ni con force.
		$sources = array_values( array_filter( (array) json_decode( (string) ( $before['sources'] ?? '' ), true ), 'is_array' ) );
		foreach ( $sources as $source ) {
			$taken = $R::rules_with_source( $source, $new_id ? 0 : $rid );
			if ( $taken ) return new WP_Error( 'digitalisimo_seo_redirect_exists', 'No se deshizo nada: el origen ' . $R::label( $source ) . ' lo tiene ahora la regla #' . implode( ', #', $taken ) . '. Cámbiala o bórrala antes.', array( 'status' => 409, 'ids' => $taken, 'id' => (int) $taken[0] ) );
		}
		// Lo restaurado se valida como una regla nueva: no se bloquea (es lo que había), pero se avisa de bucles y cadenas.
		$warnings = array();
		$check    = $R::check_rule( $sources, (string) ( $before['url_to'] ?? '' ), (int) ( $before['header_code'] ?? 301 ), (string) ( $before['status'] ?? 'active' ), $new_id ? 0 : $rid, false );
		if ( is_wp_error( $check ) ) $warnings[] = array( 'code' => $check->get_error_code(), 'message' => $check->get_error_message() );
		else $warnings = $check;
		// Deshacer un cambio también se puede deshacer (y con force, recupera lo que se pisó).
		$undo = null;
		if ( ! $deleted ) {
			$undo = self::remember_redirection( 'update', (array) $now );
			if ( is_wp_error( $undo ) ) return $undo;
		}
		$id = $R::put_back( $before, $deleted, $new_id );
		if ( ! $id ) {
			if ( $undo ) self::forget_redirection( 'update', $undo );
			return new WP_Error( 'digitalisimo_seo_redirect_write', 'No se pudo escribir la regla en la base de datos. No se cambió nada.', array( 'status' => 500 ) );
		}
		$restored = (array) $R::raw( $id );
		if ( $undo ) self::settle_redirection( 'update', $undo, $restored );
		foreach ( array_keys( self::UNDO_KEEP ) as $type ) self::prune_redirections( $type ); // Toda escritura poda los dos tipos.
		$entry['reverted']    = time();
		$entry['reverted_by'] = (int) get_current_user_id();
		update_option( self::undo_name( $kind, $cid ), $entry, false );
		self::log( 'revert-redirection', 'redirection', $id, self::redirection_fields( $deleted ? array() : (array) $now, $restored ) );
		$out = array( 'change_id' => $cid, 'id' => $id, 'restored' => $deleted ? 'deleted' : 'updated', 'rule' => $R::view( $restored ), 'forced_over' => $conflicts, 'warnings' => $warnings );
		if ( $new_id ) $out += array( 'new_id' => true, 'message' => 'El id #' . $rid . ' ya lo tenía otra regla: ésta volvió con el id #' . $id . '.' );
		if ( $undo ) $out['undo_change_id'] = $undo;
		return $out;
	}

	/*
	 * Respaldos para deshacer: una opción sin autoload por cambio (así dos escrituras nunca se pisan el historial), con la
	 * fecha en el id para descartar las viejas sin leerlas: `UNDO_PREFIX . tipo . '_' . change_id`. Los cambios y los
	 * borrados se guardan aparte (muchos cambios nunca se llevan el respaldo de un borrado): UNDO_DAYS días y, como mucho,
	 * UNDO_KEEP de cada tipo.
	 */

	private static function undo_name( $kind, $cid ) { return self::UNDO_PREFIX . $kind . '_' . $cid; }

	/** El cambio con ese id: array( tipo, entrada ) o null. */
	private static function find_redirection_change( $cid ) {
		foreach ( array_keys( self::UNDO_KEEP ) as $kind ) {
			$entry = get_option( self::undo_name( $kind, $cid ), null );
			if ( is_array( $entry ) ) return array( $kind, $entry );
		}
		return null;
	}

	/** Guarda la regla completa de antes (quién, cuándo y por dónde), la relee y devuelve el id del cambio o un WP_Error. */
	private static function remember_redirection( $kind, array $before ) {
		$cid   = 'red_' . gmdate( 'YmdHis' ) . '_' . substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 8 );
		$user  = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$entry = array(
			'id'       => $cid,
			'kind'     => $kind,
			'time'     => time(),
			'user'     => $user && isset( $user->ID ) ? (int) $user->ID : (int) get_current_user_id(),
			'login'    => $user && isset( $user->user_login ) ? (string) $user->user_login : '',
			'via'      => '' !== self::assistant( array( 'update-redirection', 'delete-redirection', 'revert-redirection' ) ) ? 'assistant' : 'mcp',
			'rule'     => (int) $before['id'],
			'before'   => $before,
			'after'    => null,
			'reverted' => 0,
		);
		$name = self::undo_name( $kind, $cid );
		$ok   = add_option( $name, $entry, '', 'no' );
		if ( function_exists( 'wp_cache_delete' ) ) wp_cache_delete( $name, 'options' );
		if ( ! $ok || get_option( $name, null ) != $entry ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- la base puede devolver los números como texto.
			delete_option( $name );
			return new WP_Error( 'digitalisimo_seo_redirect_backup', 'No se pudo guardar el respaldo de la regla para deshacer: no se cambió nada.', array( 'status' => 500 ) );
		}
		return $cid;
	}

	/** Completa el cambio con la regla como quedó (para notar si alguien la cambió después). */
	private static function settle_redirection( $kind, $cid, array $after ) {
		$entry = get_option( self::undo_name( $kind, $cid ), null );
		if ( ! is_array( $entry ) ) return;
		$entry['after'] = $after;
		update_option( self::undo_name( $kind, $cid ), $entry, false );
	}

	private static function forget_redirection( $kind, $cid ) { delete_option( self::undo_name( $kind, $cid ) ); }

	/** Descarta los respaldos de ese tipo de más de UNDO_DAYS días y los que pasan de UNDO_KEEP; devuelve cuántos quedan. */
	private static function prune_redirections( $kind ) {
		global $wpdb;
		$prefix = self::undo_name( $kind, 'red_' );
		$names  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC", $wpdb->esc_like( $prefix ) . '%' ) );
		$limit  = gmdate( 'YmdHis', time() - self::UNDO_DAYS * 86400 );
		$keep   = array();
		foreach ( $names as $name ) {
			$stamp = preg_match( '/_red_(\d{14})_/', (string) $name, $m ) ? $m[1] : '';
			if ( '' !== $stamp && $stamp < $limit ) delete_option( $name ); else $keep[] = $name;
		}
		$over = count( $keep ) - (int) self::UNDO_KEEP[ $kind ];
		for ( $i = 0; $i < $over; $i++ ) delete_option( $keep[ $i ] );
		return max( 0, count( $keep ) - max( 0, $over ) );
	}

	/** Lo que cambió entre dos versiones de una regla (vacía = no existe), para el registro: nombre => array( antes, después ). */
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
