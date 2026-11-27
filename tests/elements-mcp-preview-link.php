<?php
/**
 * DIGITALÍSIMO Elements · enlace de vista previa de `create-preview-link` (`Preview_Link::wrap_ability()`, revisión
 * 2026-11-27, punto 9 del dueño): con el `Preview_Token` real del núcleo incluido y un WordPress mínimo.
 *
 * - Contenido: el enlace congela lo más reciente en una revisión normal: el autoguardado más nuevo que la página (aunque
 *   después haya una revisión de lo publicado) o, si el autoguardado es más viejo, la página; nunca queda ligado al
 *   autoguardado (cambia con cada edición y se borra al publicar); reutiliza una revisión que ya guarda ese contenido.
 *   El núcleo tomaba la última revisión por número (el autoguardado viejo o la revisión de lo publicado).
 * - Vigencia: 24 h por defecto (el núcleo daba 5 minutos) y `expires_in_minutes` entre 5 minutos y 7 días.
 * - Seguridad: token con la firma alterada, de otra página, con la revisión de otra página, caducado o con una caducidad
 *   más allá del tope (quitado de la petición antes del núcleo), y persona sin permiso de editar la página (ni revisión
 *   nueva ni enlace rehecho); un error del núcleo pasa tal cual.
 */
namespace {
	error_reporting( E_ALL );
	define( 'ABSPATH', __DIR__ . '/' );
	$checks = 0;
	function check( $ok, $m ) { global $checks; if ( ! $ok ) { fwrite( STDERR, "FALLA: $m\n" ); exit( 1 ); } $checks++; }
	$GLOBALS['pl'] = array( 'posts' => array(), 'meta' => array(), 'can' => true, 'next' => 500, 'put' => array(), 'copied' => array() );
	function is_multisite() { return false; }
	function wp_salt( $s ) { return 'sal-del-sitio'; }
	function wp_json_encode( $v ) { return json_encode( $v ); }
	function sanitize_text_field( $t ) { return trim( (string) $t ); }
	function wp_unslash( $v ) { return $v; }
	function add_action( ...$a ) { return true; }
	function add_filter( ...$a ) { return true; }
	function home_url( $p = '' ) { return 'https://sitio.test' . $p; }
	function add_query_arg( $k, $v, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
	function remove_query_arg( $k, $url ) { return preg_replace( '/[?&]' . preg_quote( $k, '/' ) . '=[^&]*/', '', $url ); }
	function current_user_can( $cap, $id = 0 ) { return $GLOBALS['pl']['can'] && 'edit_post' === $cap; }
	function get_post( $id ) { return $GLOBALS['pl']['posts'][ (int) $id ] ?? null; }
	function wp_is_post_autosave( $p ) { $p = is_object( $p ) ? $p : get_post( $p ); return $p && false !== strpos( (string) $p->post_name, '-autosave-' ) ? (int) $p->post_parent : false; }
	function wp_get_post_revisions( $id, $args = array() ) {
		$out = array();
		foreach ( $GLOBALS['pl']['posts'] as $p ) {
			if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id ) {
				$out[ $p->ID ] = $p;
			}
		}
		krsort( $out );
		return $out;
	}
	function get_metadata( $type, $id, $key, $single = false ) { $l = $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ?? array(); return $single ? ( $l[0] ?? '' ) : $l; }
	function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ); }
	function add_metadata( $type, $id, $key, $value ) { $GLOBALS['pl']['meta'][ (int) $id ][ $key ][] = $value; return true; }
	function delete_metadata( $type, $id, $key, $value = '' ) { unset( $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ); return true; }
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	class WP_Error { public $code; public function __construct( $c = '' ) { $this->code = $c; } }
	/** Como `_wp_put_post_revision()`: revisión `<id>-revision-v1` de la página y, como el gancho del núcleo, sus metas. */
	function _wp_put_post_revision( $post ) {
		$id = ++$GLOBALS['pl']['next'];
		$GLOBALS['pl']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'revision', 'post_parent' => (int) $post['ID'], 'post_name' => $post['ID'] . '-revision-v1', 'post_title' => $post['post_title'], 'post_content' => $post['post_content'], 'post_excerpt' => $post['post_excerpt'], 'post_modified_gmt' => $post['post_modified_gmt'] );
		$GLOBALS['pl']['meta'][ $id ] = $GLOBALS['pl']['meta'][ (int) $post['ID'] ] ?? array();
		$GLOBALS['pl']['put'][] = $id;
		return $id;
	}
}
namespace Elementor {
	class Db {
		public function copy_elementor_meta( $from, $to ) {
			$GLOBALS['pl']['copied'][] = array( $from, $to );
			foreach ( $GLOBALS['pl']['meta'][ (int) $from ] ?? array() as $k => $v ) {
				if ( 0 === strpos( $k, '_elementor' ) ) {
					$GLOBALS['pl']['meta'][ (int) $to ][ $k ] = $v;
				}
			}
		}
	}
	class Plugin { public static $instance; public $db; }
	Plugin::$instance     = new Plugin();
	Plugin::$instance->db = new Db();
}
namespace {
	require __DIR__ . '/../digitalisimo-elements/elementor/modules/mcp/preview/preview-token.php';
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-css-sync.php';
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-preview-link.php';
	use Elementor\Modules\Mcp\Preview\Preview_Token;
	use Digitalisimo\Elements\Mcp\Preview_Link;

	$post = static function ( $id, $type, $parent, $name, $text, $modified ) {
		$GLOBALS['pl']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $type, 'post_parent' => $parent, 'post_name' => $name, 'post_title' => 'Página', 'post_content' => '', 'post_excerpt' => '', 'post_modified_gmt' => $modified, 'post_modified' => $modified );
		$GLOBALS['pl']['meta'][ $id ]  = array( '_elementor_data' => array( '[{"t":"' . $text . '"}]' ), '_elementor_edit_mode' => array( 'builder' ) );
	};
	$text   = static function ( $id ) { return json_decode( get_metadata( 'post', $id, '_elementor_data', true ), true )[0]['t'] ?? ''; };
	$decode = static function ( $url ) { parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q ); return Preview_Token::decode( $q['elementor_preview_token'] ?? '', Preview_Token::secret() ); };
	// El núcleo: valida, crea o toma «la última revisión por número» y firma 5 minutos.
	$core_rev = 0;
	$args     = array(
		'description'      => 'Create a preview link.',
		'input_schema'     => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) ),
		'execute_callback' => static function ( $input = array() ) use ( &$core_rev ) {
			if ( ! current_user_can( 'edit_post', $input['post_id'] ) ) {
				return new WP_Error( 'rest_cannot_edit' );
			}
			$exp = time() + 300;
			return array( 'url' => add_query_arg( 'elementor_preview_token', Preview_Token::encode( $input['post_id'], $core_rev, $exp, Preview_Token::secret() ), home_url( '/' ) ), 'edit_url' => 'e', 'post_id' => (int) $input['post_id'], 'revision_id' => $core_rev, 'expires_at' => gmdate( 'c', $exp ), 'expires_at_unix' => $exp );
		},
	);
	$wrapped = Preview_Link::wrap_ability( $args, 'elementor/create-preview-link' );
	$run     = static function ( array $input ) use ( $wrapped ) { return call_user_func( $wrapped['execute_callback'], $input ); };

	// 0. Esquema y descripción.
	check( $args === Preview_Link::wrap_ability( $args, 'elementor/create-page' ), 'Otras herramientas no se tocan.' );
	check( 'integer' === ( $wrapped['input_schema']['properties']['expires_in_minutes']['type'] ?? '' ) && isset( $wrapped['input_schema']['properties']['post_id'] ) && array( 'post_id' ) === $wrapped['input_schema']['required'], 'El esquema ofrece expires_in_minutes y conserva post_id como obligatorio.' );
	check( false !== strpos( $wrapped['description'], '24 hours' ) && false !== strpos( $wrapped['description'], 'autosave' ), 'La descripción dice que el enlace dura 24 h y pinta el autoguardado más reciente.' );

	// 1. Vigencia.
	check( 1440 === Preview_Link::minutes( null ) && 1440 === Preview_Link::minutes( 'abc' ) && 60 === Preview_Link::minutes( 60 ) && 90 === Preview_Link::minutes( '90' ) && 5 === Preview_Link::minutes( 1 ) && 5 === Preview_Link::minutes( -30 ) && 10080 === Preview_Link::minutes( 999999 ), 'Minutos: 24 h por defecto, el pedido entre 5 minutos y 7 días.' );
	$post( 90, 'page', 0, 'pagina', 'Publicada', '2026-11-27 10:00:00' );
	$post( 91, 'revision', 90, '90-revision-v1', 'Publicada', '2026-11-27 10:00:00' );
	$core_rev = 91;
	foreach ( array( array( array(), 86400 ), array( array( 'expires_in_minutes' => 60 ), 3600 ), array( array( 'expires_in_minutes' => 999999 ), 604800 ), array( array( 'expires_in_minutes' => 1 ), 300 ) ) as list( $extra, $seconds ) ) {
		$out    = $run( array( 'post_id' => 90 ) + $extra );
		$claims = $decode( $out['url'] );
		check( is_array( $claims ) && abs( $claims['expires_at'] - time() - $seconds ) <= 2 && $claims['expires_at'] === $out['expires_at_unix'] && gmdate( 'c', $claims['expires_at'] ) === $out['expires_at'], "Vigencia de $seconds s, firmada en el token y en la respuesta (" . json_encode( $extra ) . ').' );
		check( 90 === $claims['post_id'] && 91 === $claims['revision_id'] && 91 === $out['revision_id'] && 1 === substr_count( $out['url'], 'elementor_preview_token=' ), 'El token sigue ligado a la página y a su revisión, una sola vez en la URL.' );
	}
	check( array() === $GLOBALS['pl']['put'], 'Sin cambios pendientes: reutiliza la revisión que ya guarda lo publicado (ninguna nueva).' );

	// 2. Contenido más reciente.
	// 2a. Autoguardado más nuevo que la página y una revisión de lo publicado más nueva (por número) que él.
	$post( 92, 'revision', 90, '90-autosave-v1', 'Pendiente', '2026-11-27 11:00:00' );
	$post( 93, 'revision', 90, '90-revision-v1', 'Publicada', '2026-11-27 10:00:00' );
	$core_rev = 93;
	$out      = $run( array( 'post_id' => 90 ) );
	$claims   = $decode( $out['url'] );
	check( 'Pendiente' === $text( $claims['revision_id'] ) && ! wp_is_post_autosave( $claims['revision_id'] ) && 90 === get_post( $claims['revision_id'] )->post_parent, 'Autoguardado más nuevo: el enlace congela su contenido en una revisión normal de la página (' . $text( $claims['revision_id'] ) . ').' );
	check( array( $claims['revision_id'] ) === $GLOBALS['pl']['put'] && in_array( array( 92, $claims['revision_id'] ), $GLOBALS['pl']['copied'], true ), 'Crea una revisión y le copia las metas del autoguardado.' );
	$frozen = $claims['revision_id'];
	// Otro enlace sin cambios: reutiliza esa instantánea.
	$claims = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( $frozen === $claims['revision_id'] && 1 === count( $GLOBALS['pl']['put'] ), 'Otro enlace con el mismo autoguardado reutiliza la instantánea.' );
	// El autoguardado cambia: el enlace viejo sigue con su instantánea, el nuevo con otra.
	$GLOBALS['pl']['meta'][92]['_elementor_data'] = array( '[{"t":"Pendiente bis"}]' );
	$GLOBALS['pl']['posts'][92]->post_modified_gmt = '2026-11-27 11:30:00';
	$claims = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( 'Pendiente bis' === $text( $claims['revision_id'] ) && $frozen !== $claims['revision_id'] && 'Pendiente' === $text( $frozen ), 'Tras otra edición, un enlace nuevo congela lo nuevo y el viejo conserva su instantánea.' );
	// 2b. El núcleo devolvió el propio autoguardado: nunca queda ligado a él.
	$core_rev = 92;
	$claims   = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( 92 !== $claims['revision_id'] && ! wp_is_post_autosave( $claims['revision_id'] ) && 'Pendiente bis' === $text( $claims['revision_id'] ), 'Aunque el núcleo tome el autoguardado, el enlace queda ligado a una revisión normal.' );
	// 2c. Autoguardado más viejo que la página: la página, no el autoguardado.
	$post( 95, 'page', 0, 'otra', 'Actual', '2026-11-27 12:00:00' );
	$post( 96, 'revision', 95, '95-revision-v1', 'Antigua', '2026-11-27 09:00:00' );
	$post( 97, 'revision', 95, '95-autosave-v1', 'Vieja', '2026-11-27 11:00:00' );
	$core_rev = 97;
	$before   = count( $GLOBALS['pl']['put'] );
	$claims   = $decode( $run( array( 'post_id' => 95 ) )['url'] );
	check( 'Actual' === $text( $claims['revision_id'] ) && 95 === $claims['post_id'] && count( $GLOBALS['pl']['put'] ) === $before + 1, 'Autoguardado más viejo que la página: el enlace congela la página (' . $text( $claims['revision_id'] ) . ').' );
	// Metas que el autoguardado no tiene no se quedan con las de la página.
	$GLOBALS['pl']['meta'][90]['_elementor_page_settings'] = array( array( 'background_color' => '#000' ) );
	$GLOBALS['pl']['meta'][92]['_elementor_data'] = array( '[{"t":"Sin ajustes"}]' );
	$GLOBALS['pl']['posts'][92]->post_modified_gmt = '2026-11-27 11:45:00';
	$claims = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( 'Sin ajustes' === $text( $claims['revision_id'] ) && ! metadata_exists( 'post', $claims['revision_id'], '_elementor_page_settings' ), 'La instantánea del autoguardado no hereda ajustes de página que él no tiene.' );

	// 3. Seguridad.
	$exp   = time() + 3600;
	$token = Preview_Token::encode( 90, $frozen, $exp, Preview_Token::secret() );
	check( 90 === Preview_Link::post_for( $token ), 'Token bueno: vale.' );
	list( $payload, $sig ) = explode( '.', $token );
	check( 0 === Preview_Link::post_for( $payload . '.' . strrev( $sig ) ) && 0 === Preview_Link::post_for( $payload . '.' ) && 0 === Preview_Link::post_for( 'falso' ), 'Token con la firma alterada: no vale.' );
	$other = rtrim( strtr( base64_encode( json_encode( array( 'p' => 95, 'r' => $frozen, 'e' => $exp ) ) ), '+/', '-_' ), '=' );
	check( 0 === Preview_Link::post_for( $other . '.' . $sig ), 'Token con otra página y la firma de la primera: no vale.' );
	$longer = rtrim( strtr( base64_encode( json_encode( array( 'p' => 90, 'r' => $frozen, 'e' => $exp + 86400 ) ) ), '+/', '-_' ), '=' );
	check( 0 === Preview_Link::post_for( $longer . '.' . $sig ), 'Token con la caducidad alargada a mano: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, 96, $exp, Preview_Token::secret() ) ), 'Token firmado con la revisión de otra página: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, 90, $exp, Preview_Token::secret() ) ), 'Token firmado con la propia página como revisión: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, $frozen, time() - 1, Preview_Token::secret() ) ), 'Token caducado: no vale.' );
	$far = Preview_Token::encode( 90, $frozen, time() + 8 * 86400, Preview_Token::secret() );
	check( 0 === Preview_Link::post_for( $far ), 'Token firmado con una caducidad más allá del tope de 7 días: no vale.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => $far );
	Preview_Link::site_guard();
	check( ! isset( $_GET['elementor_preview_token'] ) && ! isset( $_REQUEST['elementor_preview_token'] ), 'El candado lo quita de la petición antes del manejador del núcleo.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => $token );
	Preview_Link::site_guard();
	check( isset( $_GET['elementor_preview_token'] ), 'El candado deja pasar el token bueno.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => Preview_Token::encode( 90, $frozen, time() + 7 * 86400, Preview_Token::secret() ) );
	Preview_Link::site_guard();
	check( isset( $_GET['elementor_preview_token'] ), 'Y el del tope de 7 días.' );
	// Persona sin permiso: el error del núcleo pasa tal cual; ni revisión nueva ni enlace.
	$GLOBALS['pl']['can'] = false;
	$before = count( $GLOBALS['pl']['put'] );
	$out    = $run( array( 'post_id' => 90, 'expires_in_minutes' => 600 ) );
	check( $out instanceof WP_Error && 'rest_cannot_edit' === $out->code && count( $GLOBALS['pl']['put'] ) === $before, 'Sin permiso de editar la página: el error del núcleo, sin revisión nueva.' );
	$kept = array( 'url' => 'https://sitio.test/?elementor_preview_token=nucleo', 'post_id' => 90, 'revision_id' => 91, 'expires_at_unix' => 1 );
	check( $kept === Preview_Link::finish( $kept, array( 'expires_in_minutes' => 600 ) ) && count( $GLOBALS['pl']['put'] ) === $before, 'finish() no rehace el enlace ni crea revisiones para quien no puede editar la página.' );
	$GLOBALS['pl']['can'] = true;

	echo "Elements, enlace de vista previa (contenido más reciente, 24 h y seguridad del token): $checks comprobaciones correctas.\n";
}
