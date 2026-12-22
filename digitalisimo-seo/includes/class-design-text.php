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
	 */
	public static function render( $post_id ) {
		$post_id = (int) $post_id;
		$plugin  = self::builder();
		if ( ! $plugin || ! self::built( $post_id ) ) return null;
		$data = get_post_meta( $post_id, self::DATA, true );
		$mark = md5( is_string( $data ) ? $data : (string) wp_json_encode( $data ) );
		if ( isset( self::$rendered[ $post_id ] ) && self::$rendered[ $post_id ][0] === $mark ) return self::$rendered[ $post_id ][1];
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

	/** ¿Dicen lo mismo? Compara lo que se lee: guardar pasa el HTML por los filtros de WordPress y lo deja distinto por fuera. Pura. */
	public static function same( $stored, $fresh ) { return self::reading( $stored ) === self::reading( $fresh ); }

	public static function words( $html ) { return (int) preg_match_all( '/[\p{L}\p{N}]+/u', self::reading( $html ) ); }

	/**
	 * Estado del texto guardado de un contenido, sin cambiar nada:
	 * - not_built: no es una página del constructor (su texto es el del editor: no se toca);
	 * - unavailable: el constructor no está cargado;
	 * - unreadable: el diseño no se pudo leer;
	 * - empty: el diseño no tiene texto (nunca se vacía un texto guardado);
	 * - current: el texto guardado dice lo mismo que el diseño;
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
		return array( 'state' => self::same( $stored, $fresh ) ? 'current' : 'stale' ) + $out;
	}

	/**
	 * El HTML que hay que analizar: el del diseño actual en una página del constructor que se pudo leer y tiene texto;
	 * si no, el guardado. Devuelve array( html, origen, estado ): origen «design» o «stored»; estado, el de state().
	 */
	public static function html( $post ) {
		$state = self::state( $post );
		return in_array( $state['state'], array( 'current', 'stale' ), true ) ? array( (string) $state['fresh'], 'design', $state['state'] ) : array( $state['stored'], 'stored', $state['state'] );
	}

	/**
	 * Rehace el texto guardado de una página del constructor con la rutina del propio constructor (lo que hace su
	 * botón «Actualizar» con `post_content`: `wp_update_post()`, con su revisión y sus avisos). Sólo si quedó atrás;
	 * nunca en una página que no pinta el constructor, nunca con un diseño sin texto. El diseño no se toca.
	 *
	 * @param bool $apply false: sólo dice qué haría.
	 * @return array{result:string,words_before:int,words_after:int}  result: el estado de state(), o updated / failed.
	 */
	public static function refresh( $post, $apply = false ) {
		$state = self::state( $post );
		$out   = array( 'result' => $state['state'], 'words_before' => self::words( $state['stored'] ), 'words_after' => null === $state['fresh'] ? self::words( $state['stored'] ) : self::words( $state['fresh'] ) );
		if ( 'stale' !== $state['state'] || ! $apply ) return $out;
		$plugin = self::builder();
		$id     = (int) $post->ID;
		$done   = self::with_document( $plugin, $id, function() use ( $plugin, $id ) { $plugin->db->save_plain_text( $id ); return true; } );
		clean_post_cache( $id );
		$after = get_post( $id );
		$now   = $after ? (string) $after->post_content : $state['stored'];
		$out['result']      = true === $done && $now !== $state['stored'] ? 'updated' : 'failed';
		$out['words_after'] = self::words( $now );
		return $out;
	}
}
