<?php
defined( 'ABSPATH' ) || exit;

/**
 * El logo y el ícono del sitio desde el Asistente y el MCP (pedido del dueño del 2026-12-04). Va como herramienta
 * pequeña propia porque `digitalisimo-ia/site-settings` (ajustes generales) todavía no está en main. La Ability
 * `digitalisimo-ia/site-identity` (Digitalisimo_AI_Change_Tool):
 *
 * - `get` (sólo lee): qué imagen es hoy el logo y cuál el ícono (por su título y su archivo, sin números).
 * - `set`: pone una imagen de la biblioteca, buscada por su título o el nombre de su archivo, como logo
 *   (`custom_logo` del tema, el que también usan el widget «Logo del sitio» y el constructor) o como ícono
 *   (`site_icon`, la pestaña del navegador y Google). Si el ícono no es cuadrado, la tarjeta lo advierte.
 * - `remove`: lo quita (la imagen se queda en la biblioteca).
 * - `undo`: lo deja como estaba, si nadie lo cambió después.
 *
 * Capacidades, las de WordPress: el logo con `edit_theme_options`; el ícono con `manage_options`.
 */
final class Digitalisimo_AI_Site_Identity extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/site-identity';
	const CHANGES     = 'digitalisimo_ai_site_identity_changes';
	const ERR         = 'digitalisimo_ia_site_identity_';
	const ACTIONS     = array( 'set', 'remove', 'undo' );
	const READS       = array( 'get' );
	const DESTRUCTIVE = array();
	const WHAT        = 'logo o ícono';
	/** Qué cambia, su capacidad y cómo se dice. */
	const PARTS = array(
		'logo' => array( 'edit_theme_options', 'el logo' ),
		'icon' => array( 'manage_options', 'el ícono' ),
	);

	public static function definition() {
		return array(
			'label'               => 'Logo e ícono del sitio',
			'description'         => 'El logo del sitio (what logo: el de la cabecera, también el del widget Logo del sitio) y su ícono (what icon: el de la pestaña del navegador y Google). action get (sólo lee): las imágenes de hoy. set: pone una imagen de la biblioteca de medios, buscada por su título o el nombre de su archivo (image, tal como lo dijo la persona); remove: lo quita (la imagen se queda en la biblioteca); undo (change_id o el último). Si la imagen coincide con varias no cambia nada y dice cuáles: pregunta cuál. La persona confirma en pantalla y se puede deshacer.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'what'      => array( 'type' => 'string', 'enum' => array( 'logo', 'icon' ) ),
					'image'     => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Título o nombre del archivo de la imagen.' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function can( $action, array $input ) {
		if ( 'get' === $action || 'undo' === $action ) {
			return current_user_can( 'edit_theme_options' ) || current_user_can( 'manage_options' );
		}
		$what = self::what( $input );
		if ( '' === $what ) {
			return self::error( 'missing_what', 'Falta qué se cambia: el logo o el ícono del sitio.' );
		}
		return current_user_can( self::PARTS[ $what ][0] ) ? true : self::forbidden( 'Tu usuario no puede cambiar ' . self::PARTS[ $what ][1] . ' del sitio (eso lo puede hacer quien administra el sitio).' );
	}

	protected static function read( $action, array $input ) {
		$out = array();
		foreach ( array( 'logo' => 'logo', 'icon' => 'icono' ) as $what => $key ) {
			$id          = self::current( $what );
			$out[ $key ] = $id ? self::image_words( $id, false ) : 'ninguno';
		}
		if ( function_exists( 'current_theme_supports' ) && ! current_theme_supports( 'custom-logo' ) ) {
			$out['nota'] = 'Tu tema no muestra el logo de WordPress por su cuenta: se ve donde la cabecera del constructor use el widget del logo del sitio.';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan, aplicar y deshacer.                                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		$what   = self::what( $input );
		if ( '' === $what ) {
			return self::error( 'missing_what', 'Falta qué se cambia: el logo o el ícono del sitio.' );
		}
		$now = self::current( $what );
		if ( 'remove' === $action ) {
			if ( ! $now ) {
				return self::error( 'nothing', 'Tu sitio no tiene ' . self::PARTS[ $what ][1] . ' puesto: no hay nada que quitar.' );
			}
			return array( 'action' => $action, 'what' => $what, 'before' => $now, 'after' => 0 );
		}
		$image = self::find_image( self::clean( $input['image'] ?? '' ) );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( (int) $image === $now ) {
			return self::error( 'nothing', 'Esa imagen ya es ' . self::PARTS[ $what ][1] . ' de tu sitio.' );
		}
		return array( 'action' => $action, 'what' => $what, 'before' => $now, 'after' => (int) $image );
	}

	protected static function apply( array $plan ) {
		// La copia para deshacer, ANTES de escribir.
		$id = self::add( array( 'what' => $plan['what'], 'before' => (int) $plan['before'], 'after' => (int) $plan['after'] ) );
		self::store( $plan['what'], (int) $plan['after'] );
		if ( self::current( $plan['what'] ) !== (int) $plan['after'] ) {
			if ( self::current( $plan['what'] ) === (int) $plan['before'] ) {
				self::drop( $id );
			}
			return self::error( 'save_failed', 'No pude guardar ' . self::PARTS[ $plan['what'] ][1] . '.', 500 );
		}
		return array( 'ok' => true, 'change_id' => $id, 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	protected static function undo_check( array $entry ) {
		$what = (string) $entry['what'];
		if ( ! isset( self::PARTS[ $what ] ) || ! current_user_can( self::PARTS[ $what ][0] ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar ' . ( self::PARTS[ $what ][1] ?? 'eso' ) . ' del sitio.' );
		}
		if ( self::current( $what ) !== (int) $entry['after'] ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::PARTS[ $what ][1] . ' del sitio: no lo deshago para no borrar ese cambio.', 409 );
		}
		return array();
	}

	protected static function apply_undo( array $plan ) {
		self::store( (string) $plan['entry']['what'], (int) $plan['entry']['before'] );
		return array( 'ok' => true );
	}

	private static function store( $what, $id ) {
		if ( 'icon' === $what ) {
			update_option( 'site_icon', (int) $id );
		} elseif ( $id ) {
			set_theme_mod( 'custom_logo', (int) $id );
		} else {
			remove_theme_mod( 'custom_logo' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$part = self::PARTS[ $plan['what'] ][1];
		$also = 'icon' === $plan['what'] ? ' (la imagen pequeña de la pestaña del navegador y de Google)' : '';
		if ( 'remove' === $plan['action'] ) {
			return array( 'text' => 'Voy a quitar ' . $part . ' de tu sitio' . $also . ', que hoy es ' . self::image_words( $plan['before'] ) . '. La imagen se queda en tu biblioteca.', 'undo' => true );
		}
		$text = 'Voy a poner ' . self::image_words( $plan['after'] ) . ' como ' . preg_replace( '/^el /', '', $part ) . ' de tu sitio' . $also . ( $plan['before'] ? ', en lugar de ' . self::image_words( $plan['before'] ) : '' ) . '. Se verá enseguida.';
		if ( 'icon' === $plan['what'] && ! self::square( $plan['after'] ) ) {
			$text .= ' Ojo: esa imagen no es cuadrada y en la pestaña se verá apretada; lo mejor es una cuadrada.';
		}
		return array( 'text' => $text, 'undo' => true );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$part  = self::PARTS[ (string) $entry['what'] ][1];
		return array( 'text' => (int) $entry['before'] ? 'Voy a dejar otra vez ' . self::image_words( (int) $entry['before'] ) . ' como ' . preg_replace( '/^el /', '', $part ) . ' de tu sitio.' : 'Voy a quitar ' . $part . ' que puse: tu sitio se queda sin ' . preg_replace( '/^el /', '', $part ) . ', como antes.', 'undo' => false );
	}

	/* ------------------------------------------------------------------ */
	/* Imágenes.                                                            */
	/* ------------------------------------------------------------------ */

	private static function what( array $input ) {
		$what = self::norm( (string) ( $input['what'] ?? '' ) );
		$map  = array( 'logo' => 'logo', 'logotipo' => 'logo', 'icon' => 'icon', 'icono' => 'icon', 'favicon' => 'icon' );
		return $map[ $what ] ?? '';
	}

	private static function current( $what ) {
		return (int) ( 'icon' === $what ? get_option( 'site_icon', 0 ) : get_theme_mod( 'custom_logo', 0 ) );
	}

	/** La imagen de la biblioteca con ese título o ese nombre de archivo (con o sin extensión). */
	private static function find_image( $name ) {
		if ( '' === $name ) {
			return self::error( 'missing_image', 'Falta qué imagen: su título o el nombre de su archivo.' );
		}
		$base  = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 100, 'no_found_rows' => true, 'suppress_filters' => true );
		$lists = array(
			get_posts( $base + array( 'title' => $name ) ),
			get_posts( $base + array( 's' => $name ) ),
			get_posts( $base + array( 'meta_query' => array( array( 'key' => '_wp_attached_file', 'value' => $name, 'compare' => 'LIKE' ) ) ) ),
		);
		$names = array();
		$shown = array();
		foreach ( $lists as $list ) {
			foreach ( (array) $list as $post ) {
				if ( ! is_object( $post ) || 'attachment' !== $post->post_type || 0 !== strpos( (string) ( $post->post_mime_type ?? '' ), 'image/' ) ) {
					continue;
				}
				$file                   = self::file( (int) $post->ID );
				$names[ (int) $post->ID ] = array_filter( array( (string) $post->post_title, $file, (string) preg_replace( '/\.[a-z0-9]+$/i', '', $file ) ), 'strlen' );
				$shown[ (int) $post->ID ] = self::image_words( (int) $post->ID ) . ( ! empty( $post->post_date ) ? ', subida el ' . gmdate( 'd/m/Y', (int) strtotime( (string) $post->post_date ) ) : '' );
			}
		}
		return self::pick( $name, $names, 'ninguna imagen en tu biblioteca', $shown );
	}

	private static function file( $id ) {
		return basename( (string) get_post_meta( (int) $id, '_wp_attached_file', true ) );
	}

	/** «la imagen «Logo azul» (logo-azul.png)». */
	private static function image_words( $id, $article = true ) {
		$post  = get_post( (int) $id );
		$title = $post ? trim( wp_strip_all_tags( (string) $post->post_title ) ) : '';
		$file  = self::file( (int) $id );
		if ( ! $post ) {
			return $article ? 'una imagen que ya no está en tu biblioteca' : 'una imagen que ya no está en la biblioteca';
		}
		$said = '' !== $title ? '«' . self::clip( $title ) . '»' . ( '' !== $file && self::norm( $file ) !== self::norm( $title ) ? ' (' . self::clip( $file ) . ')' : '' ) : '«' . self::clip( $file ) . '»';
		return ( $article ? 'la imagen ' : '' ) . $said;
	}

	private static function square( $id ) {
		$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $id ) : array();
		$w    = (int) ( $meta['width'] ?? 0 );
		$h    = (int) ( $meta['height'] ?? 0 );
		return ! $w || ! $h || abs( $w - $h ) <= max( 2, (int) ( 0.02 * max( $w, $h ) ) );
	}
}
