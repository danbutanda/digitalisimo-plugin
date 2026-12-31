<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lo que una persona confirmó y todavía no se publica no se pierde al guardar la página (docs/ASSISTANT.md, «El diseño
 * general»). El constructor (`Page\Manager::ajax_before_save_settings()`) borra el autoguardado más nuevo de una página
 * publicada cada vez que se guarda con sus ajustes: el botón «Actualizar» del editor, `update-page-settings` o cualquier
 * complemento que llame a `Document::save()`. Ese autoguardado puede tener cambios confirmados con el Asistente que quien
 * guarda ni siquiera vio (los hizo otra persona, o después de abrir el editor). El núcleo del constructor no se toca:
 *
 * - Al borrar (`pre_delete_post`), si ese autoguardado lleva cambios confirmados (BASE_META vale y su diseño no es el de su
 *   base), no se borra todavía.
 * - Al terminar de guardar (`elementor/document/after_save`) se decide por el DISEÑO, nunca por fechas:
 *   · la página quedó con ese mismo diseño (se publicó justo eso): se borra, como siempre;
 *   · la página sigue con el diseño sobre el que se hizo (sólo cambiaron ajustes): se queda pendiente, igual que estaba;
 *   · la página quedó con otro diseño: pasa al historial como una revisión más y se le avisa a su dueño.
 * - Un guardado que sólo toca los ajustes deja la página más nueva y el constructor ya no ve lo pendiente de otras
 *   herramientas suyas: antes de que pase se anota sobre qué diseño se hizo, para reconocerlo (`hidden_pending()`).
 *
 * El aviso: en el escritorio de su dueño (se puede quitar) y en la siguiente lectura de esa página por el Asistente.
 */
final class Digitalisimo_AI_Pending_Guard {
	/** Del usuario, por sitio: página => [ cuándo, revisión donde quedó ]. En sus datos, que ya vienen leídos: el aviso no cuesta consultas. */
	const NOTE = 'digitalisimo_ai_archivado';
	const SETTINGS = '_elementor_page_settings';
	const DAYS = 14;
	const TEXT = 'Tenías cambios confirmados sin publicar en %s y alguien la guardó desde el editor con otro diseño. No se perdieron: siguen en el historial de la página (en el editor, «Historial» → «Revisiones»), y se pueden recuperar.';

	/** @var array<int,int[]> Página => autoguardados que no se borraron en el guardado en curso. */
	private static $kept = array();
	/** @var int La página que se está guardando. */
	private static $saving = 0;
	/** @var array Sus ajustes de antes. */
	private static $had = array();
	/** @var bool Ya se decidió y ahora sí se borra. */
	private static $dropping = false;
	/** @var bool */
	private static $hooked = false;

	public static function hooks() {
		if ( self::$hooked || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$hooked = true;
		add_action( 'elementor/document/before_save', array( __CLASS__, 'before' ), 1, 2 );
		add_filter( 'pre_delete_post', array( __CLASS__, 'keep' ), 20, 2 );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'after' ), 1, 1 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** La entrada de un documento del constructor, si es la de verdad (no un autoguardado ni una revisión). */
	private static function main( $document ) {
		$post = is_object( $document ) && method_exists( $document, 'get_post' ) ? $document->get_post() : null;
		return is_object( $post ) && 'revision' !== ( $post->post_type ?? '' ) ? $post : null;
	}

	public static function before( $document, $data = array() ) {
		self::$saving = 0;
		$post         = self::main( $document );
		if ( ! $post || empty( $data['settings'] ) || ! function_exists( 'get_metadata' ) ) {
			return;
		}
		self::$saving                = (int) $post->ID;
		self::$kept[ self::$saving ] = array();
		self::$had                   = self::settings_of( $post->ID );
		if ( isset( $data['elements'] ) || ! in_array( (string) $post->post_status, array( 'publish', 'private' ), true ) ) {
			return;
		}
		// Sólo ajustes: lo pendiente de esta persona que el constructor ve HOY deja de verse en cuanto la página sea más nueva.
		$auto = function_exists( 'wp_get_post_autosave' ) ? wp_get_post_autosave( (int) $post->ID, get_current_user_id() ) : null;
		if ( ! $auto || (string) $auto->post_modified_gmt <= (string) $post->post_modified_gmt || '' !== Digitalisimo_AI_Change_Tool::base_of( $auto->ID ) ) {
			return;
		}
		$mine = Digitalisimo_AI_Change_Tool::design_of( $auto->ID );
		$base = Digitalisimo_AI_Change_Tool::design_of( $post->ID );
		if ( '' !== $mine && '' !== $base && $mine !== $base ) {
			update_metadata( 'post', (int) $auto->ID, Digitalisimo_AI_Change_Tool::BASE_META, array( 'base' => $base, 'suyo' => $mine ) );
		}
	}

	/** `pre_delete_post`: sólo mientras se guarda esa página, y sólo un autoguardado suyo con cambios confirmados. */
	public static function keep( $delete, $post = null ) {
		if ( null !== $delete || self::$dropping || ! self::$saving || ! is_object( $post ) || 'revision' !== ( $post->post_type ?? '' ) || (int) ( $post->post_parent ?? 0 ) !== self::$saving || false === strpos( (string) ( $post->post_name ?? '' ), '-autosave' ) ) {
			return $delete;
		}
		$base = Digitalisimo_AI_Change_Tool::base_of( $post->ID );
		if ( '' === $base || Digitalisimo_AI_Change_Tool::design_of( $post->ID ) === $base ) {
			return $delete;
		}
		self::$kept[ self::$saving ][] = (int) $post->ID;
		return false;
	}

	public static function after( $document ) {
		$post = self::main( $document );
		$id   = $post ? (int) $post->ID : 0;
		if ( ! $id || self::$saving !== $id ) {
			return;
		}
		self::$saving = 0;
		$kept         = self::$kept[ $id ] ?? array();
		unset( self::$kept[ $id ] );
		$now = $kept ? Digitalisimo_AI_Change_Tool::design_of( $id ) : '';
		foreach ( array_unique( $kept ) as $auto ) {
			$base = Digitalisimo_AI_Change_Tool::base_of( $auto );
			if ( Digitalisimo_AI_Change_Tool::design_of( $auto ) === $now ) {
				self::$dropping = true;
				wp_delete_post_revision( $auto );
				self::$dropping = false;
			} elseif ( $base !== $now ) {
				self::archive( $id, $auto );
			} else {
				self::sync( $id, $auto );
			}
		}
	}

	private static function settings_of( $id ) {
		$set = get_metadata( 'post', (int) $id, self::SETTINGS, true );
		return is_array( $set ) ? $set : array();
	}

	/**
	 * Lo que sigue pendiente lleva su copia de los ajustes de la página, y publicarlo la pone entera: sin esto regresaría el
	 * ajuste que alguien acaba de guardar. Sólo se le pasa lo que cambió y que ahí seguía como antes.
	 */
	public static function sync( $post_id, $auto, $had = null ) {
		$had  = is_array( $had ) ? $had : self::$had;
		$now  = self::settings_of( $post_id );
		$mine = self::settings_of( $auto );
		$out  = $mine;
		foreach ( array_unique( array_merge( array_keys( $had ), array_keys( $now ) ) ) as $key ) {
			if ( ( $had[ $key ] ?? null ) !== ( $now[ $key ] ?? null ) && ( $mine[ $key ] ?? null ) === ( $had[ $key ] ?? null ) ) {
				if ( array_key_exists( $key, $now ) ) {
					$out[ $key ] = $now[ $key ];
				} else {
					unset( $out[ $key ] );
				}
			}
		}
		if ( $out !== $mine ) {
			update_metadata( 'post', (int) $auto, self::SETTINGS, wp_slash( $out ) );
		}
	}

	/** Un autoguardado pasa a ser una revisión más de la página, y queda anotado para avisarle a su dueño. */
	private static function archive( $post_id, $auto ) {
		$row = get_post( $auto );
		if ( ! $row || ! isset( $GLOBALS['wpdb'] ) ) {
			return;
		}
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => (int) $post_id . '-revision-v1' ), array( 'ID' => (int) $auto ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( (int) $auto );
		$user               = (int) $row->post_author;
		$notes              = self::notes( $user );
		$notes[ (int) $post_id ] = array( time(), (int) $auto );
		update_user_meta( $user, self::key(), array_slice( $notes, -20, null, true ) );
	}

	private static function key() {
		return self::NOTE . ( is_multisite() ? '_' . get_current_blog_id() : '' );
	}

	/** @return array<int,array> Página => [ cuándo, revisión ], sin lo viejo. */
	private static function notes( $user ) {
		$rows = $user ? get_user_meta( (int) $user, self::key(), true ) : array();
		return array_filter( is_array( $rows ) ? $rows : array(), function ( $row ) { return is_array( $row ) && (int) ( $row[0] ?? 0 ) > time() - self::DAYS * DAY_IN_SECONDS; } );
	}

	/** Lo que hay que decirle a esta persona de esa página: la frase y la revisión, o null. */
	public static function told( $post_id ) {
		$row = function_exists( 'get_user_meta' ) ? ( self::notes( get_current_user_id() )[ (int) $post_id ] ?? null ) : null;
		return $row && get_post( (int) $row[1] ) ? array( 'texto' => sprintf( self::TEXT, 'esta página' ), 'revision_id' => (int) $row[1], 'cuando' => (int) $row[0] ) : null;
	}

	/** Se recuperó esa revisión: no se avisa más. */
	public static function forget( $post_id ) {
		$user  = (int) get_current_user_id();
		$notes = self::notes( $user );
		if ( ! isset( $notes[ (int) $post_id ] ) ) {
			return;
		}
		unset( $notes[ (int) $post_id ] );
		if ( $notes ) {
			update_user_meta( $user, self::key(), $notes );
		} else {
			delete_user_meta( $user, self::key() );
		}
	}

	/** El aviso del escritorio, sólo a quien le pasó. */
	public static function notice() {
		if ( ! class_exists( 'Digitalisimo_Notices' ) ) {
			return;
		}
		foreach ( array_keys( self::notes( get_current_user_id() ) ) as $id ) {
			$told = self::told( $id );
			if ( $told ) {
				Digitalisimo_Notices::show( Digitalisimo_Notices::site( 'ia-archivado-' . (int) $id ), 'warning', '<p>' . esc_html( sprintf( self::TEXT, '«' . get_the_title( (int) $id ) . '»' ) ) . '</p>', array( 'hash' => (string) $told['cuando'] ) );
			}
		}
	}
}
