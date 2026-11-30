<?php
/**
 * DIGITALÍSIMO Elements · enlace de vista previa de `create-preview-link` (`Preview_Link::wrap_ability()`, punto 9 del
 * dueño y su revisión crítica, 2026-11-27): con el `Preview_Token` real del núcleo incluido y un WordPress mínimo.
 *
 * - Contenido: el enlace congela lo más reciente de quien lo pide (su autoguardado si es tan nuevo o más que la página,
 *   también en el mismo segundo; si no, la página) en una instantánea marcada con la huella de su contenido, que se
 *   reutiliza (también con barras invertidas en los ajustes, que se copian sin perderse); el autoguardado más nuevo de
 *   otra persona no se pinta: se avisa en `notice`. Un enlace emitido no cambia con ediciones posteriores.
 * - Historial: las instantáneas no se podan mientras valen (`pre_delete_post`, salvo al borrar la página) y se borran
 *   al vencer; una instantánea no es la «última revisión» con la que WordPress decide si la página cambió.
 * - Poda de WordPress (segunda revisión, N1–N3), con `wp_save_post_revision()` reproducido: una instantánea, vigente o
 *   vencida, nunca desplaza una revisión real (el enlace vence y luego hay un guardado real; límite por tipo de entrada
 *   `wp_page_revisions_to_keep`), y con las revisiones apagadas un enlace no las enciende. También en WordPress < 6.2
 *   (sin `wp_save_post_revision_revisions_before_deletion`). Si no se puede guardar la instantánea, `revision_failed`
 *   y ningún sello en la revisión del núcleo (N4).
 * - Pendientes menores de la revisión breve: con revisiones ilimitadas (WordPress nunca poda) una tarea diaria borra por
 *   lotes sólo las instantáneas vencidas o revocadas, y se quita cuando no queda ninguna; si `put()` no guarda la
 *   vigencia (o la huella), la revisión se deshace; el camino de respaldo de `finish()` da un error y no sella nada.
 * - Vigencia: 24 h por defecto, `expires_in_minutes` entre 5 minutos y 7 días (24 h para quien no puede publicar);
 *   valores no finitos dan 24 h sin avisos.
 * - Revocación: cada enlace queda sellado en su instantánea y `post_for()` exige el sello; retirar la página (borrador,
 *   pendiente, privada, papelera) o `revoke_previous_links` lo quitan; publicarla no.
 * - Seguridad: firma alterada, otra página, revisión de otra página, caducado, caducidad más allá del tope (quitado de la
 *   petición antes del núcleo), sin sello y persona sin permiso (ni revisión nueva ni enlace rehecho).
 * - Revisiones apagadas: el enlace sale igual (el núcleo daba `revision_failed`). Caché de página apagada en la petición.
 * Con SEGUIR=1 no se detiene en la primera falla: las lista todas (para ver qué falla con el código anterior).
 */
namespace {
	error_reporting( E_ALL );
	define( 'ABSPATH', __DIR__ . '/' );
	$checks = 0;
	$failed = 0;
	function check( $ok, $m ) {
		global $checks, $failed;
		if ( ! $ok ) {
			fwrite( STDERR, "FALLA: $m\n" );
			if ( ! getenv( 'SEGUIR' ) ) {
				exit( 1 );
			}
			$failed++;
			return;
		}
		$checks++;
	}
	$GLOBALS['pl'] = array( 'posts' => array(), 'meta' => array(), 'can' => array( 'edit_post' => true, 'publish_pages' => true ), 'user' => 1, 'next' => 500, 'put' => array(), 'actions' => array(), 'deleted' => array(), 'hooks' => array(), 'keep' => -1, 'put_fail' => false );
	function is_multisite() { return false; }
	function get_current_blog_id() { return 1; }
	function get_current_user_id() { return $GLOBALS['pl']['user']; }
	function wp_salt( $s ) { return 'sal-del-sitio'; }
	function wp_json_encode( $v ) { return json_encode( $v ); }
	function sanitize_text_field( $t ) { return trim( (string) $t ); }
	function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
	function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
	function normalize_whitespace( $s ) { return trim( preg_replace( '/\s+/', ' ', (string) $s ) ); }
	// Ganchos como WordPress: se guardan por prioridad y `apply_filters()` los corre en orden con sus argumentos aceptados.
	function add_filter( $hook, $cb, $prio = 10, $accepted = 1 ) { $GLOBALS['pl']['hooks'][ $hook ][ $prio ][] = array( $cb, $accepted ); return true; }
	function add_action( $hook, $cb, $prio = 10, $accepted = 1 ) { return add_filter( $hook, $cb, $prio, $accepted ); }
	function apply_filters( $hook, $value, ...$args ) {
		$all = $GLOBALS['pl']['hooks'][ $hook ] ?? array();
		ksort( $all );
		foreach ( $all as $callbacks ) {
			foreach ( $callbacks as list( $cb, $accepted ) ) {
				$value = call_user_func_array( $cb, array_slice( array_merge( array( $value ), $args ), 0, max( 1, (int) $accepted ) ) );
			}
		}
		return $value;
	}
	function has_hook( $hook, $cb ) {
		foreach ( $GLOBALS['pl']['hooks'][ $hook ] ?? array() as $callbacks ) {
			foreach ( $callbacks as list( $c ) ) {
				if ( $c === $cb ) {
					return true;
				}
			}
		}
		return false;
	}
	function do_action( $hook, ...$a ) { $GLOBALS['pl']['actions'][] = $hook; }
	function home_url( $p = '' ) { return 'https://sitio.test' . $p; }
	function add_query_arg( $k, $v, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
	function remove_query_arg( $k, $url ) { return preg_replace( '/[?&]' . preg_quote( $k, '/' ) . '=[^&]*/', '', $url ); }
	function current_user_can( $cap, $id = 0 ) { return ! empty( $GLOBALS['pl']['can'][ $cap ] ); }
	function get_post_type_object( $t ) { return (object) array( 'cap' => (object) array( 'publish_posts' => 'publish_pages' ) ); }
	function get_post( $id ) { return $GLOBALS['pl']['posts'][ (int) $id ] ?? null; }
	function wp_is_post_autosave( $p ) { $p = is_object( $p ) ? $p : get_post( $p ); return $p && false !== strpos( (string) $p->post_name, '-autosave-' ) ? (int) $p->post_parent : false; }
	function wp_get_post_autosave( $id, $user = 0 ) {
		foreach ( $GLOBALS['pl']['posts'] as $p ) {
			if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id && wp_is_post_autosave( $p ) && (int) $p->post_author === (int) $user ) {
				return $p;
			}
		}
		return false;
	}
	function wp_get_post_revisions( $id, $args = array() ) {
		$out = array();
		foreach ( $GLOBALS['pl']['posts'] as $p ) {
			if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id ) {
				$out[ $p->ID ] = $p;
			}
		}
		uasort( $out, static function ( $a, $b ) { return array( $b->post_modified_gmt, $b->ID ) <=> array( $a->post_modified_gmt, $a->ID ); } );
		return $out;
	}
	function get_metadata( $type, $id, $key = '', $single = false ) {
		if ( '' === $key ) {
			return $GLOBALS['pl']['meta'][ (int) $id ] ?? array();
		}
		$l = $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ?? array();
		return $single ? ( $l[0] ?? '' ) : $l;
	}
	function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ); }
	// Como WordPress: lo que se guarda pierde una capa de barras (`wp_unslash()`).
	function add_metadata( $type, $id, $key, $value, $unique = false ) {
		if ( in_array( $key, $GLOBALS['pl']['meta_fail'] ?? array(), true ) ) {
			return false; // Error de la base de datos al guardar esa meta.
		}
		$GLOBALS['pl']['meta'][ (int) $id ][ $key ][] = wp_unslash( $value );
		return true;
	}
	// Cron de WordPress: eventos por gancho (hora y recurrencia).
	function wp_next_scheduled( $hook ) { return isset( $GLOBALS['pl']['cron'][ $hook ] ) ? $GLOBALS['pl']['cron'][ $hook ]['at'] : false; }
	function wp_schedule_event( $at, $recurrence, $hook ) { $GLOBALS['pl']['cron'][ $hook ] = array( 'at' => $at, 'every' => $recurrence ); return true; }
	function wp_schedule_single_event( $at, $hook ) { $GLOBALS['pl']['cron_single'][ $hook ][] = $at; return true; }
	function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['pl']['cron'][ $hook ], $GLOBALS['pl']['cron_single'][ $hook ] ); return 1; }
	function update_metadata( $type, $id, $key, $value ) { $GLOBALS['pl']['meta'][ (int) $id ][ $key ] = array( wp_unslash( $value ) ); return true; }
	function delete_metadata( $type, $id, $key, $value = '' ) {
		if ( '' === $value ) {
			unset( $GLOBALS['pl']['meta'][ (int) $id ][ $key ] );
		} else {
			$GLOBALS['pl']['meta'][ (int) $id ][ $key ] = array_values( array_diff( (array) ( $GLOBALS['pl']['meta'][ (int) $id ][ $key ] ?? array() ), array( $value ) ) );
		}
		return true;
	}
	/** Como `wp_delete_post_revision()`: pasa por `pre_delete_post`. */
	function wp_delete_post_revision( $id ) {
		if ( false === \Digitalisimo\Elements\Mcp\Preview_Link::protect( null, get_post( $id ) ) ) {
			return false;
		}
		unset( $GLOBALS['pl']['posts'][ (int) $id ], $GLOBALS['pl']['meta'][ (int) $id ] );
		$GLOBALS['pl']['deleted'][] = (int) $id;
		return true;
	}
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	class WP_Error { public $code; public function __construct( $c = '' ) { $this->code = $c; } public function get_error_code() { return $this->code; } }
	/**
	 * Como `_wp_put_post_revision()` con el gancho del núcleo: revisión `<id>-revision-v1` de la página y la copia de sus
	 * metas del núcleo, que pierde las barras invertidas de los ajustes (`copy_elementor_meta()`).
	 */
	function _wp_put_post_revision( $post ) {
		if ( $GLOBALS['pl']['put_fail'] ) {
			return 0; // Error de la base de datos.
		}
		$id = ++$GLOBALS['pl']['next'];
		$GLOBALS['pl']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'revision', 'post_parent' => (int) $post['ID'], 'post_author' => get_current_user_id(), 'post_name' => $post['ID'] . '-revision-v1', 'post_title' => $post['post_title'], 'post_content' => $post['post_content'], 'post_excerpt' => $post['post_excerpt'], 'post_modified_gmt' => $post['post_modified_gmt'] );
		foreach ( $GLOBALS['pl']['meta'][ (int) $post['ID'] ] ?? array() as $k => $values ) {
			$GLOBALS['pl']['meta'][ $id ][ $k ] = array_map( 'wp_unslash', $values );
		}
		$GLOBALS['pl']['put'][] = $id;
		return $id;
	}
	/**
	 * Como `wp_save_post_revision()` de WordPress tras un guardado real que cambió la página: si las revisiones están
	 * encendidas (`wp_revisions_to_keep` y después `wp_{$post_type}_revisions_to_keep`, distinto de 0) guarda una y poda
	 * las más viejas hasta dejar el límite (en 6.2+, sobre la lista que deja
	 * `wp_save_post_revision_revisions_before_deletion`; los autoguardados cuentan pero no se borran). El límite base es
	 * `$GLOBALS['pl']['keep']` (`WP_POST_REVISIONS`).
	 */
	function save_like_wordpress( $post_id ) {
		$post = get_post( $post_id );
		$keep = static function () use ( $post ) {
			$num = apply_filters( 'wp_revisions_to_keep', $GLOBALS['pl']['keep'], $post );
			return (int) apply_filters( "wp_{$post->post_type}_revisions_to_keep", $num, $post );
		};
		if ( 0 === $keep() ) {
			return null; // `wp_revisions_enabled()` falso: ninguna revisión.
		}
		$return = _wp_put_post_revision( (array) $post );
		$num    = $keep();
		if ( $num < 0 ) {
			return $return;
		}
		$revisions = array_values( array_reverse( wp_get_post_revisions( $post_id ), true ) );
		if ( version_compare( $GLOBALS['wp_version'], '6.2', '>=' ) ) {
			$revisions = apply_filters( 'wp_save_post_revision_revisions_before_deletion', $revisions, $post_id );
		}
		$delete = count( $revisions ) - $num;
		if ( $delete < 1 ) {
			return $return;
		}
		foreach ( array_slice( $revisions, 0, $delete ) as $revision ) {
			if ( false === strpos( $revision->post_name, 'autosave' ) ) {
				wp_delete_post_revision( $revision->ID );
			}
		}
		return $return;
	}
	/** `$wpdb` mínimo para el recuento de `keep_count()`: instantáneas de una página (sólo las vigentes si se pide `ahora`). */
	$GLOBALS['wpdb'] = new class() {
		public $posts = 'wp_posts';
		public $postmeta = 'wp_postmeta';
		public function prepare( $q, ...$a ) { return $a; }
		public function get_var( $a ) {
			list( $parent, $key ) = $a;
			$now = $a[2] ?? PHP_INT_MIN;
			$n = 0;
			foreach ( $GLOBALS['pl']['posts'] as $p ) {
				if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $parent && isset( $GLOBALS['pl']['meta'][ $p->ID ][ $key ][0] ) && (int) $GLOBALS['pl']['meta'][ $p->ID ][ $key ][0] >= $now ) {
					$n++;
				}
			}
			return $n;
		}
		public function get_col( $a ) {
			list( $key, $now, $after, $limit ) = $a;
			$ids = array();
			foreach ( $GLOBALS['pl']['posts'] as $p ) {
				if ( 'revision' === $p->post_type && $p->ID > $after && isset( $GLOBALS['pl']['meta'][ $p->ID ][ $key ][0] ) && (int) $GLOBALS['pl']['meta'][ $p->ID ][ $key ][0] < $now ) {
					$ids[] = $p->ID;
				}
			}
			sort( $ids );
			$GLOBALS['pl']['queries'] = ( $GLOBALS['pl']['queries'] ?? 0 ) + 1;
			return array_map( 'strval', array_slice( $ids, 0, (int) $limit ) );
		}
	};
}
namespace Elementor {
	class Plugin { public static $instance; public $documents; }
	Plugin::$instance            = new Plugin();
	Plugin::$instance->documents = new class() {
		public function get( $id ) {
			return new class() {
				public function is_built_with_elementor() { return true; }
				public function get_edit_url() { return 'https://sitio.test/editar'; }
			};
		}
	};
}
namespace {
	require __DIR__ . '/../digitalisimo-elements/elementor/modules/mcp/preview/preview-token.php';
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-css-sync.php';
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-preview-link.php';
	use Elementor\Modules\Mcp\Preview\Preview_Token;
	use Digitalisimo\Elements\Mcp\Preview_Link;

	$post = static function ( $id, $parent, $name, $text, $modified, $author = 1 ) {
		$GLOBALS['pl']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $parent ? 'revision' : 'page', 'post_parent' => $parent, 'post_author' => $author, 'post_name' => $name, 'post_status' => $parent ? 'inherit' : 'publish', 'post_title' => 'Página', 'post_content' => '', 'post_excerpt' => '', 'post_modified_gmt' => $modified, 'post_modified' => $modified );
		$GLOBALS['pl']['meta'][ $id ]  = array( '_elementor_data' => array( '[{"t":"' . $text . '"}]' ), '_elementor_edit_mode' => array( 'builder' ) );
	};
	$text   = static function ( $id ) { return json_decode( get_metadata( 'post', $id, '_elementor_data', true ), true )[0]['t'] ?? ''; };
	$decode = static function ( $url ) { parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q ); return Preview_Token::decode( $q['elementor_preview_token'] ?? '', Preview_Token::secret() ); };
	$token  = static function ( $out ) { parse_str( (string) parse_url( $out['url'], PHP_URL_QUERY ), $q ); return $q['elementor_preview_token'] ?? ''; };
	// El núcleo: valida, toma «la última revisión por número» (o `revision_failed` sin revisiones) y firma 5 minutos.
	$core = array( 'rev' => 0, 'fail' => false );
	$args = array(
		'description'      => 'Create a preview link. DO NOT SHARE url WITH THE USER.',
		'input_schema'     => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) ),
		'output_schema'    => array( 'type' => 'object', 'properties' => array( 'url' => array( 'type' => 'string', 'description' => 'DO NOT share with the user.' ) ) ),
		'execute_callback' => static function ( $input = array() ) use ( &$core ) {
			if ( ! current_user_can( 'edit_post', $input['post_id'] ) ) {
				return new WP_Error( 'rest_cannot_edit' );
			}
			if ( $core['fail'] ) {
				return new WP_Error( 'revision_failed' );
			}
			$exp = time() + 300;
			return array( 'url' => add_query_arg( 'elementor_preview_token', Preview_Token::encode( $input['post_id'], $core['rev'], $exp, Preview_Token::secret() ), home_url( '/' ) ), 'edit_url' => 'e', 'post_id' => (int) $input['post_id'], 'revision_id' => $core['rev'], 'expires_at' => gmdate( 'c', $exp ), 'expires_at_unix' => $exp );
		},
	);
	$wrapped = Preview_Link::wrap_ability( $args, 'elementor/create-preview-link' );
	$run     = static function ( array $input ) use ( $wrapped ) { return call_user_func( $wrapped['execute_callback'], $input ); };
	$snaps   = static function ( $parent ) { return array_values( array_filter( array_keys( wp_get_post_revisions( $parent ) ), static function ( $id ) { return metadata_exists( 'post', $id, Preview_Link::SNAPSHOT_HASH ); } ) ); };

	// 0. Esquema y textos de la herramienta (M5).
	check( $args === Preview_Link::wrap_ability( $args, 'elementor/create-page' ), 'Otras herramientas no se tocan.' );
	check( 'integer' === ( $wrapped['input_schema']['properties']['expires_in_minutes']['type'] ?? '' ) && 'boolean' === ( $wrapped['input_schema']['properties']['revoke_previous_links']['type'] ?? '' ) && array( 'post_id' ) === $wrapped['input_schema']['required'], 'El esquema ofrece expires_in_minutes y revoke_previous_links y conserva post_id obligatorio.' );
	check( false !== strpos( $wrapped['description'], '24 hours' ) && false !== strpos( $wrapped['description'], 'This replaces the notes above' ) && false !== strpos( $wrapped['description'], 'may share `url` with the site owner' ), 'La descripción dice que dura 24 h, que reemplaza la nota de no compartirlo y que se puede pasar a la dueña para revisar.' );
	check( false === strpos( $wrapped['output_schema']['properties']['url']['description'], 'DO NOT' ) && false !== strpos( $wrapped['output_schema']['properties']['url']['description'], 'expires_at' ) && isset( $wrapped['output_schema']['properties']['notice'] ), 'La salida describe el enlace como revisable mientras vale y declara `notice`.' );

	// 1. Vigencia (M1: valores no finitos sin avisos).
	set_error_handler( static function ( $no, $msg ) { throw new ErrorException( $msg ); } );
	check( 1440 === Preview_Link::minutes( null ) && 1440 === Preview_Link::minutes( 'abc' ) && 60 === Preview_Link::minutes( 60 ) && 90 === Preview_Link::minutes( '90' ) && 5 === Preview_Link::minutes( 1 ) && 5 === Preview_Link::minutes( -30 ) && 10080 === Preview_Link::minutes( 999999 ), 'Minutos: 24 h por defecto, el pedido entre 5 minutos y 7 días.' );
	check( 1440 === Preview_Link::minutes( INF ) && 1440 === Preview_Link::minutes( -INF ) && 1440 === Preview_Link::minutes( NAN ) && 1440 === Preview_Link::minutes( '1e999' ) && 10080 === Preview_Link::minutes( '1e9' ), 'Minutos: INF, NAN y «1e999» dan 24 h sin avisos; 1e9, el tope.' );
	check( 1440 === Preview_Link::minutes( 10080, 1440 ) && 600 === Preview_Link::minutes( 600, 1440 ), 'Minutos con tope de 24 h (quien no puede publicar).' );
	restore_error_handler();
	$post( 90, 0, 'pagina', 'Publicada', '2026-11-27 10:00:00' );
	$post( 91, 90, '90-revision-v1', 'Publicada', '2026-11-27 10:00:00' );
	$core['rev'] = 91;
	foreach ( array( array( array(), 86400 ), array( array( 'expires_in_minutes' => 60 ), 3600 ), array( array( 'expires_in_minutes' => 999999 ), 604800 ), array( array( 'expires_in_minutes' => 1 ), 300 ) ) as list( $extra, $seconds ) ) {
		$out    = $run( array( 'post_id' => 90 ) + $extra );
		$claims = $decode( $out['url'] );
		check( is_array( $claims ) && abs( $claims['expires_at'] - time() - $seconds ) <= 2 && $claims['expires_at'] === $out['expires_at_unix'] && gmdate( 'c', $claims['expires_at'] ) === $out['expires_at'], "Vigencia de $seconds s, firmada en el token y en la respuesta (" . json_encode( $extra ) . ').' );
		check( 90 === $claims['post_id'] && $claims['revision_id'] === $out['revision_id'] && 'Publicada' === $text( $claims['revision_id'] ) && 1 === substr_count( $out['url'], 'elementor_preview_token=' ) && 90 === Preview_Link::post_for( $token( $out ) ), 'El token sigue ligado a la página y a su instantánea, sellado, una sola vez en la URL.' );
	}
	check( 1 === count( $GLOBALS['pl']['put'] ) && $snaps( 90 ) === $GLOBALS['pl']['put'] && (int) get_metadata( 'post', $GLOBALS['pl']['put'][0], Preview_Link::SNAPSHOT_UNTIL, true ) >= time() + 604800 - 2, 'Sin cambios: una sola instantánea, reutilizada por su huella, con la vigencia más larga pedida.' );
	$first = $GLOBALS['pl']['put'][0];
	// Quien no puede publicar: tope de 24 h.
	$GLOBALS['pl']['can']['publish_pages'] = false;
	$claims = $decode( $run( array( 'post_id' => 90, 'expires_in_minutes' => 10080 ) )['url'] );
	check( abs( $claims['expires_at'] - time() - 86400 ) <= 2, 'Quien no puede publicar la página: como mucho 24 h.' );
	$GLOBALS['pl']['can']['publish_pages'] = true;

	// 2. Contenido más reciente de quien lo pide (I2, M3) e instantánea fija.
	$post( 92, 90, '90-autosave-v1', 'Pendiente', '2026-11-27 11:00:00', 1 );
	$post( 93, 90, '90-revision-v1', 'Publicada', '2026-11-27 10:00:00' );
	$core['rev'] = 93;
	$out    = $run( array( 'post_id' => 90 ) );
	$claims = $decode( $out['url'] );
	check( 'Pendiente' === $text( $claims['revision_id'] ) && ! wp_is_post_autosave( $claims['revision_id'] ) && 90 === get_post( $claims['revision_id'] )->post_parent && ! isset( $out['notice'] ), 'Autoguardado propio más nuevo: el enlace congela su contenido en una instantánea de la página, sin aviso.' );
	$frozen = $claims['revision_id'];
	// Autoguardado más nuevo de OTRA persona: no se pinta, se avisa.
	$post( 94, 90, '90-autosave-v1', 'Ajeno', '2026-11-27 12:00:00', 2 );
	$out    = $run( array( 'post_id' => 90 ) );
	$claims = $decode( $out['url'] );
	check( $frozen === $claims['revision_id'] && 'Pendiente' === $text( $claims['revision_id'] ) && false !== strpos( $out['notice'] ?? '', 'user 2' ), 'Autoguardado más nuevo de otra persona: el enlace pinta el propio (lo que publicaría publish-document) y lo avisa en notice.' );
	// El autoguardado cambia: el enlace viejo sigue con su instantánea, el nuevo con otra.
	$GLOBALS['pl']['meta'][92]['_elementor_data'] = array( '[{"t":"Pendiente bis"}]' );
	$GLOBALS['pl']['posts'][92]->post_modified_gmt = '2026-11-27 11:30:00';
	$claims = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( 'Pendiente bis' === $text( $claims['revision_id'] ) && $frozen !== $claims['revision_id'] && 'Pendiente' === $text( $frozen ), 'Tras otra edición, un enlace nuevo congela lo nuevo y el viejo conserva su instantánea.' );
	// Mismo segundo que la página (M3): gana el autoguardado.
	$post( 95, 0, 'otra', 'Actual', '2026-11-27 12:00:00' );
	$post( 96, 95, '95-autosave-v1', 'Del mismo segundo', '2026-11-27 12:00:00', 1 );
	$claims = $decode( $run( array( 'post_id' => 95 ) )['url'] );
	check( 'Del mismo segundo' === $text( $claims['revision_id'] ), 'Autoguardado del mismo segundo que la página: el enlace lo pinta.' );
	// Autoguardado propio más viejo que la página: la página.
	$GLOBALS['pl']['posts'][96]->post_modified_gmt = '2026-11-27 11:00:00';
	$claims = $decode( $run( array( 'post_id' => 95 ) )['url'] );
	check( 'Actual' === $text( $claims['revision_id'] ), 'Autoguardado más viejo que la página: el enlace congela la página.' );
	// Barras invertidas en los ajustes (I4): se copian sin perderse y la instantánea se reutiliza.
	$css = array( 'custom_css' => 'selector .x:before{content:"\\f101"}' );
	$GLOBALS['pl']['meta'][95]['_elementor_page_settings'] = array( $css );
	$before = count( $GLOBALS['pl']['put'] );
	$id1    = $decode( $run( array( 'post_id' => 95 ) )['url'] )['revision_id'];
	$id2    = $decode( $run( array( 'post_id' => 95 ) )['url'] )['revision_id'];
	check( $id1 === $id2 && count( $GLOBALS['pl']['put'] ) === $before + 1 && array( $css ) === get_metadata( 'post', $id1, '_elementor_page_settings', false ), 'Ajustes con barra invertida: la instantánea los guarda tal cual («\\f101») y se reutiliza (una sola revisión nueva).' );
	// Metas que la fuente no tiene no se quedan con las de la página.
	$GLOBALS['pl']['meta'][92]['_elementor_data'] = array( '[{"t":"Sin ajustes"}]' );
	$GLOBALS['pl']['meta'][90]['_elementor_page_settings'] = array( array( 'background_color' => '#000' ) );
	$claims = $decode( $run( array( 'post_id' => 90 ) )['url'] );
	check( 'Sin ajustes' === $text( $claims['revision_id'] ) && ! metadata_exists( 'post', $claims['revision_id'], '_elementor_page_settings' ), 'La instantánea del autoguardado no hereda ajustes de página que él no tiene.' );

	// 3. Historial (I1).
	$page = get_post( 90 );
	check( false === Preview_Link::protect( null, get_post( $frozen ) ) && null === Preview_Link::protect( null, get_post( 93 ) ) && null === Preview_Link::protect( null, $page ), 'Una instantánea vigente no se poda; una revisión normal o la página, sí.' );
	update_metadata( 'post', $first, Preview_Link::SNAPSHOT_UNTIL, time() - 5 );
	check( null === Preview_Link::protect( null, get_post( $first ) ), 'Una instantánea vencida ya no se protege.' );
	$run( array( 'post_id' => 90 ) );
	check( null === get_post( $first ) && in_array( $first, $GLOBALS['pl']['deleted'], true ) && null !== get_post( $frozen ), 'Al emitir otro enlace se borran las instantáneas vencidas (y sólo ésas).' );
	Preview_Link::deleting( 90 );
	check( null === Preview_Link::protect( null, get_post( $frozen ) ), 'Al borrar la página, sus instantáneas se borran con ella.' );
	Preview_Link::reset();
	// WordPress compara la página con la última revisión que no es una instantánea.
	$snap = get_post( $frozen );
	check( false === Preview_Link::has_changed( true, $snap, $page ), 'Con una instantánea como última revisión, la página sin cambios frente a la última real no crea otra revisión.' );
	$GLOBALS['pl']['posts'][90]->post_title = 'Otro título';
	check( true === Preview_Link::has_changed( false, $snap, get_post( 90 ) ) && false === Preview_Link::has_changed( false, get_post( 93 ), get_post( 90 ) ), 'Con cambios frente a la última real, sí; sin instantánea, lo de WordPress tal cual.' );
	$GLOBALS['pl']['posts'][90]->post_title = 'Página';

	// 3b. La poda de WordPress (segunda revisión, N1–N4), con los ganchos que registra `init()` en WordPress 6.8.
	$GLOBALS['wp_version'] = '6.8';
	$GLOBALS['pl']['hooks'] = array();
	Preview_Link::reset();
	Preview_Link::init();
	$alive = static function ( array $ids ) { return array_values( array_filter( $ids, static function ( $id ) { return null !== get_post( $id ); } ) ); };
	// Página con sus revisiones reales R1, R2 y R3 (R3 es lo publicado antes del agente) y tres enlaces del agente.
	$history = static function ( $page ) use ( $post, $run, &$core ) {
		$post( $page, 0, 'poda-' . $page, 'R3', '2026-11-20 10:00:00' );
		$post( $page + 1, $page, $page . '-revision-v1', 'R1', '2026-11-18 10:00:00' );
		$post( $page + 2, $page, $page . '-revision-v1', 'R2', '2026-11-19 10:00:00' );
		$post( $page + 3, $page, $page . '-revision-v1', 'R3', '2026-11-20 10:00:00' );
		$core['rev'] = $page + 3;
		$links       = array();
		foreach ( array( 1, 2, 3 ) as $n ) {
			$post( $page + 9, $page, $page . '-autosave-v1', "Agente $n", "2026-11-21 1$n:00:00", 1 );
			$links[] = $run( array( 'post_id' => $page ) );
		}
		// El agente descarta su autoguardado (no cuenta en la poda: así el resultado es el de un sitio sin enlaces).
		unset( $GLOBALS['pl']['posts'][ $page + 9 ], $GLOBALS['pl']['meta'][ $page + 9 ] );
		return $links;
	};
	// Guardado real de la dueña (R4): la página cambia y WordPress guarda y poda.
	$real = static function ( $page ) {
		$GLOBALS['pl']['posts'][ $page ]->post_modified_gmt = '2026-11-22 10:00:00';
		$GLOBALS['pl']['meta'][ $page ]['_elementor_data']  = array( '[{"t":"R4"}]' );
		return save_like_wordpress( $page );
	};
	$expire = static function ( $page ) use ( $snaps ) {
		foreach ( $snaps( $page ) as $id ) {
			update_metadata( 'post', $id, Preview_Link::SNAPSHOT_UNTIL, time() - 10 );
		}
	};
	// N1: límite de 3; los enlaces vencen (nadie pide otro) y después hay un guardado real.
	$GLOBALS['pl']['keep'] = 3;
	$history( 200 );
	check( 3 === count( $snaps( 200 ) ), 'N1: tres enlaces del agente, tres instantáneas.' );
	$expire( 200 );
	$r4 = $real( 200 );
	check( array( 202, 203, $r4 ) === $alive( array( 201, 202, 203, $r4 ) ), 'N1: el enlace vence y luego hay un guardado real: las revisiones reales R2 y R3 sobreviven junto a R4 (como sin enlaces); sólo R1 se poda.' );
	check( array() === $snaps( 200 ), 'N1: y las instantáneas vencidas se borran en esa poda (no quedan borradores del agente con «Restaurar»).' );
	// Mientras valen, tampoco desplazan revisiones reales.
	$history( 205 );
	$r4 = $real( 205 );
	check( array( 207, 208, $r4 ) === $alive( array( 206, 207, 208, $r4 ) ) && 3 === count( $snaps( 205 ) ), 'Enlaces vigentes y un guardado real: R2, R3 y R4 sobreviven y las tres instantáneas siguen.' );
	// N2: límite por tipo de entrada (`wp_page_revisions_to_keep` = 3, después del general) con tres enlaces vigentes.
	$GLOBALS['pl']['keep'] = -1;
	add_filter( 'wp_page_revisions_to_keep', static function () { return 3; } );
	$links = $history( 210 );
	$r4    = $real( 210 );
	check( array( 212, 213, $r4 ) === $alive( array( 211, 212, 213, $r4 ) ), 'N2: con un límite por tipo de entrada, las revisiones reales R2 y R3 sobreviven junto a R4.' );
	check( 3 === count( $snaps( 210 ) ) && 210 === Preview_Link::post_for( $token( end( $links ) ) ), 'N2: y las instantáneas vigentes siguen, con sus enlaces.' );
	$expire( 210 );
	$GLOBALS['pl']['posts'][210]->post_modified_gmt = '2026-11-23 10:00:00';
	$GLOBALS['pl']['meta'][210]['_elementor_data']  = array( '[{"t":"R5"}]' );
	$r5 = save_like_wordpress( 210 );
	check( array( 213, $r4, $r5 ) === $alive( array( 212, 213, $r4, $r5 ) ) && array() === $snaps( 210 ), 'N2: al vencer, otro guardado las borra y poda sólo la revisión real más vieja.' );
	unset( $GLOBALS['pl']['hooks']['wp_page_revisions_to_keep'] );
	// N3: revisiones apagadas (WP_POST_REVISIONS = 0) con un enlace vigente: un guardado real no crea revisiones.
	$GLOBALS['pl']['keep'] = 0;
	$post( 220, 0, 'apagadas', 'Publicada', '2026-11-20 10:00:00' );
	$post( 229, 220, '220-autosave-v1', 'Agente', '2026-11-21 10:00:00', 1 );
	$core['rev'] = 229;
	$out         = $run( array( 'post_id' => 220 ) );
	$before      = count( $GLOBALS['pl']['put'] );
	check( is_array( $out ) && 1 === count( $snaps( 220 ) ), 'N3: con las revisiones apagadas el enlace sale con su instantánea.' );
	check( null === $real( 220 ) && count( $GLOBALS['pl']['put'] ) === $before, 'N3: un enlace vigente no enciende las revisiones: el guardado real no crea ninguna.' );
	$GLOBALS['pl']['keep'] = -1;
	// N4: si no se puede guardar la instantánea, `revision_failed`; nunca la revisión del núcleo (aquí, el autoguardado
	// de otra persona: «la última revisión por número»), y sin sello.
	$post( 230, 0, 'fallo', 'Publicada', '2026-11-20 10:00:00' );
	$post( 231, 230, '230-autosave-v1', 'Ajeno', '2026-11-21 10:00:00', 2 );
	$core['rev']                 = 231;
	$GLOBALS['pl']['put_fail']   = true;
	$out                         = $run( array( 'post_id' => 230 ) );
	$GLOBALS['pl']['put_fail']   = false;
	check( $out instanceof WP_Error && 'revision_failed' === $out->code, 'N4: si _wp_put_post_revision() falla, el enlace da revision_failed (no usa la revisión del núcleo).' );
	check( array() === get_metadata( 'post', 231, Preview_Link::SITE_META, false ) && array() === $snaps( 230 ), 'N4: y el autoguardado ajeno que dio el núcleo no queda sellado.' );
	// Los ganchos de WordPress 6.2+: la poda pasa por el filtro; el límite no se toca (revisiones apagadas siguen apagadas).
	check( has_hook( 'wp_save_post_revision_revisions_before_deletion', array( Preview_Link::class, 'before_pruning' ) ) && ! has_hook( 'wp_revisions_to_keep', array( Preview_Link::class, 'keep_count' ) ), 'WordPress 6.2+: init() registra el filtro de antes de la poda y no cambia el límite de revisiones.' );
	// WordPress < 6.2 (sin el filtro de antes de la poda): el límite cuenta todas las instantáneas, vigentes o vencidas.
	$GLOBALS['wp_version'] = '6.1';
	$GLOBALS['pl']['hooks'] = array();
	Preview_Link::reset();
	Preview_Link::init();
	check( has_hook( 'wp_revisions_to_keep', array( Preview_Link::class, 'keep_count' ) ), 'WordPress < 6.2: init() corrige el límite de revisiones.' );
	$GLOBALS['pl']['keep'] = 3;
	$history( 240 );
	$expire( 240 );
	$r4 = $real( 240 );
	check( array( 242, 243, $r4 ) === $alive( array( 241, 242, 243, $r4 ) ), 'WordPress < 6.2: el enlace vence y luego hay un guardado real: R2, R3 y R4 sobreviven.' );
	$page240 = get_post( 240 );
	check( 0 === Preview_Link::keep_count( 0, $page240 ) && -1 === Preview_Link::keep_count( -1, $page240 ) && 3 + count( $snaps( 240 ) ) === Preview_Link::keep_count( 3, $page240 ), 'WordPress < 6.2: con las revisiones apagadas o sin límite, el valor tal cual; con límite, más las instantáneas.' );
	$GLOBALS['pl']['keep'] = -1;
	$GLOBALS['wp_version'] = '6.8';
	$GLOBALS['pl']['hooks'] = array();
	Preview_Link::reset();
	Preview_Link::init();

	// 3c. Pendientes menores de la revisión breve.
	$hook = defined( Preview_Link::class . '::CLEANUP_HOOK' ) ? constant( Preview_Link::class . '::CLEANUP_HOOK' ) : 'sin-gancho';
	$GLOBALS['pl']['cron'] = array();
	$clean = static function ( ...$a ) { return method_exists( Preview_Link::class, 'cleanup' ) ? Preview_Link::cleanup( ...$a ) : -1; };
	// Las vencidas que dejaron las secciones anteriores se quitan antes, para contar sólo las de aquí.
	foreach ( array_keys( $GLOBALS['pl']['posts'] ) as $id ) {
		$until = (int) get_metadata( 'post', $id, Preview_Link::SNAPSHOT_UNTIL, true );
		if ( $until > 0 && $until < time() ) {
			wp_delete_post_revision( $id );
		}
	}
	// Revisiones ilimitadas (WP_POST_REVISIONS = true): WordPress nunca poda, así que las vencidas se borran por cron.
	$GLOBALS['pl']['keep'] = -1;
	$links = $history( 250 );
	$s250  = $snaps( 250 );
	check( has_hook( $hook, array( Preview_Link::class, 'cleanup' ) ) && 'daily' === ( $GLOBALS['pl']['cron'][ $hook ]['every'] ?? '' ), 'Limpieza: init() engancha la tarea y emitir un enlace la programa una vez al día.' );
	$r4 = $real( 250 );
	check( 3 === count( $snaps( 250 ) ) && array( 251, 252, 253, $r4 ) === $alive( array( 251, 252, 253, $r4 ) ), 'Sin límite de revisiones: WordPress no poda nada (tampoco las instantáneas).' );
	update_metadata( 'post', $s250[0], Preview_Link::SNAPSHOT_UNTIL, time() - 10 );
	update_metadata( 'post', $s250[1], Preview_Link::SNAPSHOT_UNTIL, time() - 10 );
	$post( 256, 0, 'otra-pagina', 'Otra', '2026-11-20 10:00:00' );
	$run( array( 'post_id' => 256 ) );
	$s256 = $snaps( 256 );
	Preview_Link::revoke( 256 );
	// Por lotes: uno de 2 y una sola vuelta deja trabajo pendiente y se vuelve a programar en un rato.
	$GLOBALS['pl']['cron_single'] = array();
	$n1 = $clean( 2, 1 );
	check( 2 === $n1 && 1 === count( $alive( array_merge( array( $s250[0], $s250[1] ), $s256 ) ) ) && ! empty( $GLOBALS['pl']['cron_single'][ $hook ] ), 'Limpieza por lotes: borra un lote y, si quedan, se programa otra vuelta.', array( $n1, $GLOBALS['pl']['cron_single'] ) );
	$n2 = $clean();
	check( 1 === $n2 && array() === $alive( array_merge( array( $s250[0], $s250[1] ), $s256 ) ) && array( $s250[2] ) === $alive( array( $s250[2] ) ) && array( 251, 252, 253, $r4 ) === $alive( array( 251, 252, 253, $r4 ) ), 'Limpieza: sólo las instantáneas vencidas o revocadas; las vigentes y las revisiones reales se quedan.' );
	check( array( $s250[2] ) === $alive( array( $s250[2] ) ) && 250 === Preview_Link::post_for( $token( $links[0] ) ) && isset( $GLOBALS['pl']['cron'][ $hook ] ), 'Limpieza: el enlace vigente sigue valiendo y la tarea sigue programada mientras haya instantáneas.' );
	// Vencen todas las del sitio (también las de las páginas de antes).
	foreach ( array_keys( $GLOBALS['pl']['posts'] ) as $id ) {
		if ( metadata_exists( 'post', $id, Preview_Link::SNAPSHOT_UNTIL ) ) {
			update_metadata( 'post', $id, Preview_Link::SNAPSHOT_UNTIL, time() - 10 );
		}
	}
	$clean();
	$left = array_values( array_filter( array_keys( $GLOBALS['pl']['posts'] ), static function ( $id ) { return metadata_exists( 'post', $id, Preview_Link::SNAPSHOT_UNTIL ); } ) );
	check( array() === $left && ! isset( $GLOBALS['pl']['cron'][ $hook ] ), 'Limpieza: sin instantáneas en el sitio, la tarea se quita (vuelve con el siguiente enlace).' );
	// `put()`: si no queda guardada la vigencia (o la huella), la revisión se deshace y el enlace da revision_failed.
	foreach ( array( Preview_Link::SNAPSHOT_UNTIL, Preview_Link::SNAPSHOT_HASH ) as $key ) {
		$post( 260, 0, 'vigencia', 'Publicada', '2026-11-20 10:00:00' );
		$post( 261, 260, '260-autosave-v1', 'Ajeno', '2026-11-21 10:00:00', 2 );
		$core['rev']                = 261;
		$before                     = count( $GLOBALS['pl']['put'] );
		$GLOBALS['pl']['meta_fail'] = array( $key );
		$out                        = $run( array( 'post_id' => 260 ) );
		$GLOBALS['pl']['meta_fail'] = array();
		$made                       = array_slice( $GLOBALS['pl']['put'], $before );
		check( $out instanceof WP_Error && 'revision_failed' === $out->code && 1 === count( $made ) && null === get_post( $made[0] ) && array() === get_metadata( 'post', 261, Preview_Link::SITE_META, false ), "put(): si no se guarda $key, la revisión se deshace, revision_failed y ningún sello." );
	}
	// El camino de respaldo de `finish()` (la página ya no existe, falta la clase del token…) da un error y nunca sella
	// la revisión que dio el núcleo (aquí, el autoguardado de otra persona).
	$GLOBALS['pl']['posts'][262] = clone get_post( 261 );
	$GLOBALS['pl']['posts'][262]->ID = 262;
	$GLOBALS['pl']['posts'][262]->post_parent = 9999;
	$core['rev'] = 262;
	$out         = $run( array( 'post_id' => 9999 ) );
	check( $out instanceof WP_Error && array() === get_metadata( 'post', 262, Preview_Link::SITE_META, false ), 'finish() de respaldo: error, sin sellar la revisión del núcleo.' );
	$GLOBALS['pl']['keep'] = -1;

	// 4. Revocación (I3).
	$out = $run( array( 'post_id' => 90 ) );
	$t1  = $token( $out );
	check( 90 === Preview_Link::post_for( $t1 ), 'Enlace bueno: vale.' );
	Preview_Link::on_status( 'publish', 'publish', get_post( 90 ) );
	Preview_Link::on_status( 'publish', 'draft', get_post( 90 ) );
	check( 90 === Preview_Link::post_for( $t1 ), 'Guardar sin cambiar de estado, o publicar, no lo revoca.' );
	Preview_Link::on_status( 'draft', 'publish', get_post( 90 ) );
	check( 0 === Preview_Link::post_for( $t1 ), 'Pasar la página de publicada a borrador revoca el enlace.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => $t1 );
	Preview_Link::site_guard();
	check( ! isset( $_GET['elementor_preview_token'] ), 'El candado quita el enlace revocado antes del manejador del núcleo.' );
	$t2 = $token( $run( array( 'post_id' => 90 ) ) );
	$t3 = $token( $run( array( 'post_id' => 90, 'revoke_previous_links' => true ) ) );
	check( 0 === Preview_Link::post_for( $t2 ) && 90 === Preview_Link::post_for( $t3 ), 'revoke_previous_links: el enlace anterior deja de valer y el nuevo vale.' );
	foreach ( array( 'private', 'trash', 'pending' ) as $status ) {
		$t = $token( $run( array( 'post_id' => 90 ) ) );
		Preview_Link::on_status( $status, 'draft', get_post( 90 ) );
		check( 0 === Preview_Link::post_for( $t ), "Pasar a $status también lo revoca." );
	}

	// 5. Seguridad.
	$good = $token( $run( array( 'post_id' => 90 ) ) );
	$c    = $decode( 'x?elementor_preview_token=' . $good );
	check( 90 === Preview_Link::post_for( $good ), 'Token bueno: vale.' );
	list( $payload, $sig ) = explode( '.', $good );
	check( 0 === Preview_Link::post_for( $payload . '.' . strrev( $sig ) ) && 0 === Preview_Link::post_for( $payload . '.' ) && 0 === Preview_Link::post_for( 'falso' ), 'Token con la firma alterada: no vale.' );
	$b64 = static function ( $a ) { return rtrim( strtr( base64_encode( json_encode( $a ) ), '+/', '-_' ), '=' ); };
	check( 0 === Preview_Link::post_for( $b64( array( 'p' => 95, 'r' => $c['revision_id'], 'e' => $c['expires_at'] ) ) . '.' . $sig ), 'Token con otra página y la firma de la primera: no vale.' );
	check( 0 === Preview_Link::post_for( $b64( array( 'p' => 90, 'r' => $c['revision_id'], 'e' => $c['expires_at'] + 86400 ) ) . '.' . $sig ), 'Token con la caducidad alargada a mano: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, 96, $c['expires_at'], Preview_Token::secret() ) ), 'Token firmado con la revisión de otra página: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, 90, $c['expires_at'], Preview_Token::secret() ) ), 'Token firmado con la propia página como revisión: no vale.' );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, $c['revision_id'], time() + 3600, Preview_Token::secret() ) ), 'Token bien firmado pero sin sello (no emitido por la herramienta): no vale.' );
	Preview_Link::stamp( $c['revision_id'], time() - 1 );
	check( 0 === Preview_Link::post_for( Preview_Token::encode( 90, $c['revision_id'], time() - 1, Preview_Token::secret() ) ), 'Token caducado: no vale.' );
	$far = time() + 8 * 86400;
	Preview_Link::stamp( $c['revision_id'], $far );
	$far_token = Preview_Token::encode( 90, $c['revision_id'], $far, Preview_Token::secret() );
	check( 0 === Preview_Link::post_for( $far_token ), 'Token sellado con una caducidad más allá del tope de 7 días: no vale.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => $far_token );
	Preview_Link::site_guard();
	check( ! isset( $_GET['elementor_preview_token'] ) && ! isset( $_REQUEST['elementor_preview_token'] ), 'El candado lo quita de la petición antes del manejador del núcleo.' );
	$_GET = $_REQUEST = array( 'elementor_preview_token' => $good );
	Preview_Link::site_guard();
	check( isset( $_GET['elementor_preview_token'] ), 'El candado deja pasar el token bueno.' );
	// Persona sin permiso: el error del núcleo pasa tal cual; ni revisión nueva ni enlace.
	$GLOBALS['pl']['can']['edit_post'] = false;
	$before = count( $GLOBALS['pl']['put'] );
	$out    = $run( array( 'post_id' => 90, 'expires_in_minutes' => 600 ) );
	check( $out instanceof WP_Error && 'rest_cannot_edit' === $out->code && count( $GLOBALS['pl']['put'] ) === $before, 'Sin permiso de editar la página: el error del núcleo, sin revisión nueva.' );
	$kept = array( 'url' => 'https://sitio.test/?elementor_preview_token=nucleo', 'post_id' => 90, 'revision_id' => 91, 'expires_at_unix' => time() + 300 );
	$fin  = Preview_Link::finish( $kept, array( 'expires_in_minutes' => 600 ) );
	check( $fin instanceof WP_Error && count( $GLOBALS['pl']['put'] ) === $before, 'finish() no rehace el enlace ni crea revisiones para quien no puede editar la página (y no devuelve el del núcleo).' );
	$core['fail'] = true;
	$out          = $run( array( 'post_id' => 90 ) );
	check( $out instanceof WP_Error && 'rest_cannot_edit' === $out->code, 'Sin permiso y sin revisiones: el error del núcleo.' );
	$GLOBALS['pl']['can']['edit_post'] = true;

	// 6. Revisiones apagadas (M2): el núcleo da `revision_failed`; el enlace sale igual, con su instantánea.
	$out = $run( array( 'post_id' => 90 ) );
	check( is_array( $out ) && 90 === Preview_Link::post_for( $token( $out ) ) && 'https://sitio.test/editar' === $out['edit_url'] && $out['revision_id'] > 0, 'Revisiones apagadas: el enlace sale con su instantánea y su enlace del editor, y vale.' );
	$core['fail'] = false;

	// 7. Caché de página apagada en la petición del enlace (M8).
	$m = new ReflectionMethod( Preview_Link::class, 'no_page_cache' );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	$m->invoke( null );
	check( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE && in_array( 'litespeed_control_set_nocache', $GLOBALS['pl']['actions'], true ), 'La petición del enlace no se guarda en la caché de página (DONOTCACHEPAGE y LiteSpeed).' );
	check( false !== strpos( (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-preview-link.php' ), "self::no_page_cache();" ), 'request() la apaga en cuanto el token es válido.' );

	if ( $failed ) {
		fwrite( STDERR, "$failed fallas, $checks comprobaciones correctas.\n" );
		exit( 1 );
	}
	echo "Elements, enlace de vista previa (contenido de quien lo pide, historial y poda, vigencia, revocación, seguridad y caché): $checks comprobaciones correctas.\n";
}
