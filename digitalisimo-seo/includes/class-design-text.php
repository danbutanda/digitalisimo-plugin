<?php
defined( 'ABSPATH' ) || exit;

/**
 * El texto de una página hecha con el constructor (DIGITALÍSIMO Elements).
 *
 * El constructor guarda el diseño en una meta y, cuando se guarda desde su editor, deja en `post_content` el texto
 * legible de la página (lo que leen las búsquedas, los extractos y los análisis). Hay caminos que cambian el diseño sin
 * rehacer ese texto: publicar por el MCP los cambios pendientes de una página ya publicada copia las metas del diseño y
 * `post_content` se queda con lo de antes, y lo mismo si la meta llega por la REST o por una importación. Encargo de la
 * agencia del 2026-12-04: páginas cuyo análisis leía el texto de otra página o frases que ya no se dicen.
 *
 * Aquí se lee el texto del diseño actual con la rutina del propio constructor (la que usa al guardar; sin guardar nada),
 * se sabe si el texto guardado quedó atrás y, sólo cuando alguien lo pide (`refresh-content-text`), se rehace con esa
 * misma rutina. Nada corre solo: ni en el front, ni al guardar, ni en el escritorio. Sin el constructor cargado no hay
 * nada que leer y vale el texto guardado.
 */
class Digitalisimo_Integrations_Design_Text {
	/** Metas del constructor: el modo («builder» = la página la pinta el diseño, no `post_content`) y el diseño. */
	const MODE = '_elementor_edit_mode';
	const DATA = '_elementor_data';

	/** @var array<int, array{0:string,1:?string}> Texto del diseño ya leído en esta petición: huella del diseño y resultado. */
	private static $rendered = array();

	/** ¿La página la pinta el constructor y tiene diseño? Sólo entonces `post_content` es una copia del diseño. */
	public static function built( $post_id ) {
		if ( 'builder' !== get_post_meta( (int) $post_id, self::MODE, true ) ) return false;
		$data = get_post_meta( (int) $post_id, self::DATA, true );
		if ( is_array( $data ) ) return (bool) $data;
		return is_string( $data ) && ! in_array( trim( $data ), array( '', '[]', 'null' ), true );
	}

	/** El constructor cargado, con lo que aquí se usa de él; null si no está. */
	private static function builder() {
		if ( ! class_exists( '\Elementor\Plugin', false ) ) return null;
		$plugin = \Elementor\Plugin::$instance;
		return is_object( $plugin ) && isset( $plugin->db ) && is_object( $plugin->db ) && method_exists( $plugin->db, 'get_plain_text' ) && method_exists( $plugin->db, 'save_plain_text' ) ? $plugin : null;
	}

	public static function available() { return null !== self::builder(); }

	/**
	 * Corre $work con la página como documento en curso (como el guardado del editor), sin etiquetas dinámicas (como
	 * guarda él el texto) y con lo que se imprima descartado; al terminar deja todo como estaba. Devuelve su resultado,
	 * o null si algo falla: un widget roto no rompe la petición.
	 */
	private static function with_document( $plugin, $post_id, callable $work ) {
		$level    = ob_get_level();
		$switched = false;
		$document = null;
		$tags     = isset( $plugin->dynamic_tags ) && is_object( $plugin->dynamic_tags ) && method_exists( $plugin->dynamic_tags, 'get_parsing_mode' ) && method_exists( $plugin->dynamic_tags, 'set_parsing_mode' ) ? $plugin->dynamic_tags : null;
		$mode     = $tags ? $tags->get_parsing_mode() : null;
		try {
			if ( isset( $plugin->documents ) && is_object( $plugin->documents ) && method_exists( $plugin->documents, 'get' ) && method_exists( $plugin->documents, 'switch_to_document' ) && method_exists( $plugin->documents, 'restore_document' ) ) {
				$document = $plugin->documents->get( $post_id );
				if ( $document ) $plugin->documents->switch_to_document( $document );
			}
			if ( method_exists( $plugin->db, 'switch_to_post' ) && method_exists( $plugin->db, 'restore_current_post' ) ) { $plugin->db->switch_to_post( $post_id ); $switched = true; }
			if ( $tags ) $tags->set_parsing_mode( 'remove' ); // Manager::MODE_REMOVE del constructor.
			ob_start();
			$result = $work();
		} catch ( \Throwable $e ) {
			$result = null;
		}
		while ( ob_get_level() > $level ) ob_end_clean();
		try {
			if ( $tags ) $tags->set_parsing_mode( $mode );
			if ( $switched ) $plugin->db->restore_current_post();
			if ( $document ) $plugin->documents->restore_document();
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $result;
	}

	/**
	 * Texto del diseño actual tal como lo guardaría el constructor (HTML sencillo: títulos, párrafos, enlaces e
	 * imágenes). Null si la página no es del constructor o no se pudo leer. Nunca guarda nada.
	 *
	 * @param bool $again true lo vuelve a pintar aunque ya se haya leído en esta petición.
	 */
	public static function render( $post_id, $again = false ) {
		$post_id = (int) $post_id;
		$plugin  = self::builder();
		if ( ! $plugin || ! self::built( $post_id ) ) return null;
		$data = get_post_meta( $post_id, self::DATA, true );
		$mark = md5( is_string( $data ) ? $data : (string) wp_json_encode( $data ) );
		if ( ! $again && isset( self::$rendered[ $post_id ] ) && self::$rendered[ $post_id ][0] === $mark ) return self::$rendered[ $post_id ][1];
		$text = self::with_document( $plugin, $post_id, function() use ( $plugin, $post_id ) { return $plugin->db->get_plain_text( $post_id ); } );
		$text = is_string( $text ) ? $text : null;
		self::$rendered = array( $post_id => array( $mark, $text ) ); // Sólo la última: un lote no acumula el texto de cada página.
		return $text;
	}

	/** Lo que se lee de un HTML: sin etiquetas, entidades ni barras de escape, en minúsculas y con espacios simples. Pura. */
	public static function reading( $html ) {
		$text = html_entity_decode( strip_tags( str_replace( '<', ' <', (string) $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( '\\', "\xc2\xa0" ), array( '', ' ' ), $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Lo que el texto no dice y los análisis sí leen: a dónde va cada enlace, cada imagen con su texto alternativo y el
	 * nivel de cada título, en su orden. Pura.
	 */
	public static function marks( $html ) {
		$out = array();
		if ( ! preg_match_all( '#<(a|img|h[1-6])\b([^>]*)>#i', str_replace( '\\', '', (string) $html ), $tags, PREG_SET_ORDER ) ) return $out;
		$attr = function( $attrs, $name ) { return preg_match( '/\s' . $name . '\s*=\s*(["\'])(.*?)\1/is', ' ' . $attrs, $m ) ? trim( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : ''; };
		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[1] );
			if ( 'a' === $name ) { $href = $attr( $tag[2], 'href' ); if ( '' !== $href ) $out[] = 'a ' . $href; }
			elseif ( 'img' === $name ) $out[] = 'img ' . $attr( $tag[2], 'src' ) . ' ' . $attr( $tag[2], 'alt' );
			else $out[] = $name;
		}
		return $out;
	}

	/**
	 * ¿Dicen lo mismo? Compara lo que se lee y sus enlaces, imágenes y títulos, no el HTML letra por letra: guardar lo
	 * pasa por los filtros de WordPress (clases, estilos, entidades, barras) y lo deja distinto por fuera. Pura.
	 */
	public static function same( $stored, $fresh ) { return self::reading( $stored ) === self::reading( $fresh ) && self::marks( $stored ) === self::marks( $fresh ); }

	public static function words( $html ) { return (int) preg_match_all( '/[\p{L}\p{N}]+/u', self::reading( $html ) ); }

	/**
	 * El texto del diseño como lo dejaría WordPress al guardarlo ahora (sus filtros de guardado: sin el HTML que esta
	 * persona no puede guardar, por ejemplo). Así una página no parece atrasada para siempre por lo que WordPress quita.
	 */
	private static function as_saved( $fresh ) {
		if ( ! function_exists( 'apply_filters' ) ) return $fresh;
		$saved = apply_filters( 'content_save_pre', $fresh );
		return is_string( $saved ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $saved ) : stripslashes( $saved ) ) : $fresh;
	}

	/**
	 * Estado del texto guardado de un contenido, sin cambiar nada:
	 * - not_built: no es una página del constructor (su texto es el del editor: no se toca);
	 * - unavailable: el constructor no está cargado;
	 * - unreadable: el diseño no se pudo leer;
	 * - empty: el diseño no tiene texto (nunca se vacía un texto guardado);
	 * - current: el texto guardado dice lo mismo que el diseño, con los mismos enlaces, imágenes y títulos;
	 * - stale: quedó atrás.
	 *
	 * @return array{state:string,stored:string,fresh:?string}
	 */
	public static function state( $post ) {
		$stored = (string) ( $post->post_content ?? '' );
		$out    = array( 'state' => 'not_built', 'stored' => $stored, 'fresh' => null );
		if ( ! self::built( $post->ID ) ) return $out;
		if ( ! self::available() ) return array( 'state' => 'unavailable' ) + $out;
		$fresh = self::render( $post->ID );
		if ( null === $fresh ) return array( 'state' => 'unreadable' ) + $out;
		$out['fresh'] = $fresh;
		if ( '' === self::reading( $fresh ) ) return array( 'state' => 'empty' ) + $out;
		return array( 'state' => self::same( $stored, $fresh ) || self::same( $stored, self::as_saved( $fresh ) ) ? 'current' : 'stale' ) + $out;
	}

	/**
	 * El HTML que hay que analizar: el del diseño actual en una página del constructor que se pudo leer y tiene texto;
	 * si no, el guardado. Devuelve array( html, origen, estado ): origen «design» o «stored»; estado, el de state().
	 */
	public static function html( $post ) {
		$state = self::state( $post );
		return in_array( $state['state'], array( 'current', 'stale' ), true ) ? array( (string) $state['fresh'], 'design', $state['state'] ) : array( $state['stored'], 'stored', $state['state'] );
	}

	/** Lo que rehacer el texto nunca cambia de una entrada: sólo se escribe `post_content`. */
	const KEEP     = array( 'post_status', 'post_name', 'post_title', 'post_excerpt', 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt', 'post_parent', 'post_password', 'post_author', 'menu_order', 'comment_status', 'ping_status' );
	const TEMPLATE = '_wp_page_template';

	/**
	 * Rehace el texto guardado de una página del constructor con la rutina del propio constructor (`save_plain_text()`,
	 * la de su botón «Actualizar»: `wp_update_post()`, con sus avisos). Sólo si quedó atrás; nunca en una página que no
	 * pinta el constructor ni con un diseño sin texto, y tampoco si el diseño dice otra cosa cada vez que se pinta (una
	 * lista en orden aleatorio): se reescribiría en cada corrida. El diseño no se toca.
	 *
	 * Lo que protege al contenido:
	 * - **Encogimiento** (`shrunk`): si el texto nuevo tiene menos de la mitad de palabras que el guardado no se aplica
	 *   salvo `force`: puede ser el arreglo esperado (la página guardaba el texto de otra) o un complemento apagado que
	 *   dejó el diseño sin sus widgets.
	 * - **La entrada de ahora, no la de antes** (`changed`): leer el diseño tarda, y entre tanto otra petición pudo mandar
	 *   la página a la papelera, corregir su título o guardar otro texto. Justo antes de guardar se vuelve a leer la
	 *   entrada de la base: si ya no existe, no es del constructor, su texto ya no es el que se revisó o su estado no es
	 *   de los que se revisan, no se guarda. De la entrada sólo cambia `post_content`: el estado, el enlace, el título, el
	 *   extracto, las fechas (tampoco la de modificación) y la plantilla de página se conservan con los valores recién
	 *   leídos, aunque `wp_update_post()` o un filtro quieran recalcularlos.
	 * - **Lo que quedó guardado**: el constructor vuelve a pintar el diseño al guardar; después se lee la base y, si el
	 *   texto quedó vacío o no dice lo que se verificó, se devuelve el anterior tal cual y el resultado es `failed`. Si un
	 *   gancho de guardado falla después de escribir, no se da por perdido: se informa lo que de verdad quedó
	 *   (`updated` con `hook_error`).
	 *
	 * @param bool  $apply   false: sólo dice qué haría.
	 * @param array $options force (bool: aplica aunque el texto se encoja) y statuses (estados en los que se guarda; vacío, cualquiera).
	 * @return array result (el estado de state(), o unstable / shrunk / changed / updated / failed), words_before y
	 *               words_after; con updated, before (el texto anterior, para poder deshacer) y hook_error; con failed,
	 *               detail (not_saved, error o mismatch) y restored.
	 */
	public static function refresh( $post, $apply = false, array $options = array() ) {
		$state = self::state( $post );
		$out   = array( 'result' => $state['state'], 'words_before' => self::words( $state['stored'] ), 'words_after' => null === $state['fresh'] ? self::words( $state['stored'] ) : self::words( $state['fresh'] ) );
		if ( 'stale' !== $state['state'] ) return $out;
		$id       = (int) $post->ID;
		$verified = (string) $state['fresh'];
		$second   = self::render( $id, true );
		if ( null === $second || ! self::same( $verified, $second ) ) return array( 'result' => 'unstable' ) + $out;
		if ( empty( $options['force'] ) && 2 * $out['words_after'] < $out['words_before'] ) return array( 'result' => 'shrunk' ) + $out;
		if ( ! $apply ) return $out;
		// La entrada como está AHORA en la base: lo leído antes de pintar el diseño puede ser viejo.
		clean_post_cache( $id );
		$live     = get_post( $id );
		$statuses = array_filter( (array) ( $options['statuses'] ?? array() ) );
		if ( ! $live || (string) $live->post_content !== $state['stored'] || ( $post->post_type ?? '' ) !== ( $live->post_type ?? '' ) || ( $statuses && ! in_array( (string) $live->post_status, $statuses, true ) ) || ! self::built( $id ) ) return array( 'result' => 'changed' ) + $out;
		$plugin   = self::builder();
		$previous = (string) $live->post_content;
		$had      = metadata_exists( 'post', $id, self::TEMPLATE );
		$template = get_post_meta( $id, self::TEMPLATE, true );
		$keep     = function( $data, $postarr = array() ) use ( $live, $id ) {
			if ( ! is_array( $data ) || (int) ( is_array( $postarr ) ? ( $postarr['ID'] ?? 0 ) : 0 ) !== $id ) return $data;
			// Los datos de este filtro van escapados, como los espera wp_insert_post().
			foreach ( self::KEEP as $field ) if ( array_key_exists( $field, $data ) && isset( $live->$field ) ) $data[ $field ] = is_string( $live->$field ) ? wp_slash( $live->$field ) : $live->$field;
			return $data;
		};
		add_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX, 2 );
		$done = self::with_document( $plugin, $id, function() use ( $plugin, $id ) { $plugin->db->save_plain_text( $id ); return true; } );
		remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
		// wp_insert_post() pone «default» si la plantilla de la página no es válida para él en esta petición: se deja la que tenía.
		if ( $had ? get_post_meta( $id, self::TEMPLATE, true ) !== $template : metadata_exists( 'post', $id, self::TEMPLATE ) ) {
			if ( $had ) update_post_meta( $id, self::TEMPLATE, is_string( $template ) ? wp_slash( $template ) : $template ); else delete_post_meta( $id, self::TEMPLATE );
		}
		// Lo que de verdad quedó en la base, haya terminado bien el guardado o lo haya cortado un gancho.
		clean_post_cache( $id );
		$after = get_post( $id );
		$now   = $after ? (string) $after->post_content : $previous;
		if ( $now === $previous ) return array( 'result' => 'failed', 'detail' => true === $done ? 'not_saved' : 'error', 'restored' => false ) + $out;
		// El constructor pintó el diseño otra vez para guardar: vale sólo si dice lo que se verificó.
		if ( '' === self::reading( $now ) || ! ( self::same( $now, $verified ) || self::same( $now, self::as_saved( $verified ) ) ) ) {
			$restored = self::restore( $id, $previous );
			return array( 'result' => 'failed', 'detail' => 'mismatch', 'restored' => $restored, 'words_after' => self::words( $restored ? $previous : $now ) ) + $out;
		}
		return array( 'result' => 'updated', 'words_after' => self::words( $now ), 'before' => $previous, 'hook_error' => true !== $done ) + $out;
	}

	/**
	 * Devuelve a una entrada un texto guardado antes, letra por letra: directo en la base, sin los filtros de guardado
	 * (cambiarían lo que se quiere devolver) ni otro juego de avisos. Sólo escribe `post_content`.
	 */
	public static function restore( $post_id, $content ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'update' ) ) return false;
		$ok = false !== $wpdb->update( $wpdb->posts, array( 'post_content' => (string) $content ), array( 'ID' => (int) $post_id ) );
		clean_post_cache( (int) $post_id );
		return $ok;
	}
}
