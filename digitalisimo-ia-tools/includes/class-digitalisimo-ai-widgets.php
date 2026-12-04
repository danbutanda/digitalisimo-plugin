<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las áreas de widgets del tema (barras laterales, pie) desde el Asistente y el MCP (pedido del dueño del 2026-12-04).
 * La Ability `digitalisimo-ia/widgets` (Digitalisimo_AI_Change_Tool):
 *
 * - `list` (sólo lee): cada área con sus bloques, en llano (qué es y su título o el inicio de su texto).
 * - `add`: un bloque de texto o de HTML simple (pasa por wp_kses_post(): nada de scripts) en un área, en su lugar. Con
 *   el editor de bloques de widgets (WordPress 5.8 en adelante) se guarda como bloque; con el clásico, como el widget
 *   «Texto» o «HTML personalizado».
 * - `remove` (cambio importante, sin casilla: se puede deshacer): quita un bloque; su contenido se guarda para deshacer.
 * - `move`: a otro lugar de su área o a otra área.
 * - `undo`: deja las áreas y los bloques que tocó un cambio como estaban, si nadie los cambió después.
 *
 * Capacidad: `edit_theme_options`, como la pantalla de Widgets. Se escriben `sidebars_widgets` y `widget_<tipo>` (lo
 * mismo que wp_set_sidebars_widgets()).
 */
final class Digitalisimo_AI_Widgets extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/widgets';
	const CHANGES     = 'digitalisimo_ai_widgets_changes';
	const ERR         = 'digitalisimo_ia_widgets_';
	const ACTIONS     = array( 'add', 'remove', 'move', 'undo' );
	const READS       = array( 'list' );
	const DESTRUCTIVE = array( 'remove' );
	const WHAT        = 'widgets';
	const CAP         = 'edit_theme_options';
	const INACTIVE    = 'wp_inactive_widgets';
	/** Cómo se dice cada widget clásico y cada bloque. */
	const WORDS = array(
		'text'            => 'texto',
		'custom_html'     => 'HTML',
		'media_image'     => 'imagen',
		'media_video'     => 'video',
		'media_gallery'   => 'galería',
		'recent-posts'    => 'entradas recientes',
		'recent-comments' => 'comentarios recientes',
		'search'          => 'buscador',
		'categories'      => 'categorías',
		'archives'        => 'archivo de entradas',
		'nav_menu'        => 'menú',
		'pages'           => 'lista de páginas',
		'calendar'        => 'calendario',
		'tag_cloud'       => 'nube de etiquetas',
		'meta'            => 'enlaces para entrar',
		'rss'             => 'noticias de otro sitio',
		'paragraph'       => 'texto',
		'html'            => 'HTML',
		'heading'         => 'texto',
		'image'           => 'imagen',
		'latest-posts'    => 'entradas recientes',
		'latest-comments' => 'comentarios recientes',
		'social-links'    => 'redes sociales',
		'navigation'      => 'menú',
		'page-list'       => 'lista de páginas',
		'tag-cloud'       => 'nube de etiquetas',
		'group'           => 'grupo',
		'shortcode'       => 'código corto',
	);

	public static function definition() {
		return array(
			'label'               => 'Widgets de barras laterales y pie',
			'description'         => 'Los bloques (widgets) de las áreas del tema: barras laterales y pie. action list (sólo lee): cada área con sus bloques. add (area; kind text o html; title opcional; content: el texto, o HTML simple sin scripts; position 1 = primero), remove (widget: su título o un pedazo de su texto, y area si hace falta), move (widget a area y position) y undo (change_id o el último). Si un nombre coincide con varios no cambia nada y dice cuáles: pregunta cuál. La persona confirma en pantalla y se puede deshacer. Si el tema no tiene áreas, la cabecera y el pie son del constructor: díselo en llano.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'area'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre del área (como lo da list).' ),
					'widget'    => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Título o un pedazo del texto del bloque.' ),
					'kind'      => array( 'type' => 'string', 'enum' => array( 'text', 'html' ) ),
					'title'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'content'   => array( 'type' => 'string', 'maxLength' => 5000 ),
					'position'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function can( $action, array $input ) {
		if ( ! current_user_can( self::CAP ) ) {
			return 'list' === $action ? false : self::forbidden( 'Tu usuario no puede cambiar los widgets del sitio (eso lo puede hacer quien administra el sitio).' );
		}
		return true;
	}

	protected static function read( $action, array $input ) {
		$areas = self::areas();
		if ( ! $areas ) {
			return array( 'areas' => array(), 'nota' => self::NO_AREAS );
		}
		$all = self::sidebars();
		$out = array( 'areas' => array() );
		foreach ( $areas as $id => $name ) {
			$rows = array();
			foreach ( (array) ( $all[ $id ] ?? array() ) as $wid ) {
				$d      = self::describe( (string) $wid );
				$rows[] = array_filter( array( 'tipo' => $d['type'], 'titulo' => $d['title'], 'texto' => $d['text'] ), 'strlen' );
			}
			$out['areas'][] = array( 'area' => $name, 'bloques' => $rows );
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	const NO_AREAS = 'Tu tema no tiene barras laterales ni pie con widgets: esas partes de tu sitio se arman con el constructor de páginas, en su diseño.';

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		$areas  = self::areas();
		if ( ! $areas ) {
			return self::error( 'no_areas', self::NO_AREAS );
		}
		$all  = self::sidebars();
		$plan = array( 'action' => $action, 'areas' => array(), 'instances' => array() );
		if ( 'add' === $action ) {
			$area = self::find_area( $input['area'] ?? '', $areas );
			if ( is_wp_error( $area ) ) {
				return $area;
			}
			$kind    = 'html' === ( $input['kind'] ?? '' ) ? 'html' : 'text';
			$title   = self::clean( $input['title'] ?? '' );
			$content = trim( (string) ( $input['content'] ?? '' ) );
			$content = 'html' === $kind ? trim( (string) wp_kses_post( $content ) ) : trim( sanitize_textarea_field( $content ) );
			if ( '' === $content ) {
				return self::error( 'missing_content', 'Falta el texto del bloque.' );
			}
			list( $base, $instance ) = self::build( $kind, $title, $content );
			$id   = $base . '-' . self::next_number( $base );
			$list = array_values( (array) ( $all[ $area ] ?? array() ) );
			$plan['areas'][ $area ]   = array( $list, self::put( $list, $id, (int) ( $input['position'] ?? 0 ) ) );
			$plan['instances'][ $id ] = array( null, $instance );
			return $plan + array( 'widget' => $id, 'area' => $area, 'kind' => $kind, 'title' => $title, 'content' => $content );
		}
		// Al mover, `area` es a dónde va: el bloque se busca en todas.
		$found = self::find_widget( $input['widget'] ?? '', 'move' === $action ? '' : ( $input['area'] ?? '' ), $areas, $all );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $wid, $from ) = $found;
		$plan['widget'] = $wid;
		$plan['from']   = $from;
		$list           = array_values( (array) $all[ $from ] );
		$without        = array_values( array_diff( $list, array( $wid ) ) );
		if ( 'remove' === $action ) {
			$plan['areas'][ $from ]   = array( $list, $without );
			$plan['instances'][ $wid ] = array( self::instance( $wid ), null );
			return $plan;
		}
		if ( 'move' === $action ) {
			$to = '' !== self::clean( $input['area'] ?? '' ) ? self::find_area( $input['area'], $areas ) : $from;
			if ( is_wp_error( $to ) ) {
				return $to;
			}
			if ( $to === $from ) {
				if ( empty( $input['position'] ) ) {
					return self::error( 'missing_place', 'Falta a dónde moverlo: el área (area) o el lugar (position).' );
				}
				$after = self::put( $without, $wid, (int) $input['position'] );
				if ( $after === $list ) {
					return self::error( 'nothing', 'Ese bloque ya está ahí.' );
				}
				$plan['areas'][ $from ] = array( $list, $after );
			} else {
				$target                 = array_values( (array) ( $all[ $to ] ?? array() ) );
				$plan['areas'][ $from ] = array( $list, $without );
				$plan['areas'][ $to ]   = array( $target, self::put( $target, $wid, (int) ( $input['position'] ?? 0 ) ) );
			}
			$plan['area'] = $to;
			return $plan;
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	/** El tipo de widget y su contenido: bloque (editor de bloques de widgets) o el widget clásico. */
	private static function build( $kind, $title, $content ) {
		$blocks = function_exists( 'wp_use_widgets_block_editor' ) && wp_use_widgets_block_editor();
		if ( ! $blocks ) {
			return 'html' === $kind ? array( 'custom_html', array( 'title' => $title, 'content' => $content ) ) : array( 'text', array( 'title' => $title, 'text' => self::paragraphs( $content ), 'filter' => true, 'visual' => true ) );
		}
		$html = '' !== $title ? "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . esc_html( $title ) . "</h3>\n<!-- /wp:heading -->\n\n" : '';
		if ( 'html' === $kind ) {
			$html .= "<!-- wp:html -->\n" . $content . "\n<!-- /wp:html -->";
		} else {
			foreach ( preg_split( '/\n\s*\n/', $content ) as $p ) {
				$html .= "<!-- wp:paragraph -->\n<p>" . nl2br( esc_html( trim( $p ) ), false ) . "</p>\n<!-- /wp:paragraph -->\n\n";
			}
		}
		return array( 'block', array( 'content' => trim( $html ) ) );
	}

	private static function paragraphs( $text ) {
		$out = '';
		foreach ( preg_split( '/\n\s*\n/', $text ) as $p ) {
			$out .= '<p>' . nl2br( esc_html( trim( $p ) ), false ) . '</p>';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		// La copia para deshacer (el bloque que se quita, con su contenido), ANTES de escribir.
		$id = self::add( array( 'action' => $plan['action'], 'areas' => $plan['areas'], 'instances' => $plan['instances'], 'label' => self::describe_instance( $plan['widget'], $plan['instances'][ $plan['widget'] ][1] ?? $plan['instances'][ $plan['widget'] ][0] ?? self::instance( $plan['widget'] ) )['label'] ) );
		self::write( $plan['areas'], $plan['instances'], 1 );
		return array( 'ok' => true, 'change_id' => $id, 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** Escribe las áreas y los bloques: `$side` 1 deja el «después» del cambio, 0 el «antes». */
	private static function write( array $areas, array $instances, $side ) {
		foreach ( $instances as $wid => $pair ) {
			list( $base, $number ) = self::split( $wid );
			$all = get_option( 'widget_' . $base, array() );
			$all = is_array( $all ) ? $all : array();
			if ( null === $pair[ $side ] ) {
				unset( $all[ $number ] );
			} else {
				$all[ $number ] = $pair[ $side ];
			}
			$all['_multiwidget'] = 1;
			update_option( 'widget_' . $base, $all );
		}
		$sidebars = self::sidebars();
		foreach ( $areas as $area => $pair ) {
			$sidebars[ $area ] = array_values( $pair[ $side ] );
		}
		$sidebars['array_version'] = $sidebars['array_version'] ?? 3;
		update_option( 'sidebars_widgets', $sidebars );
	}

	protected static function undo_check( array $entry ) {
		if ( ! current_user_can( self::CAP ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar los widgets del sitio.' );
		}
		$all = self::sidebars();
		foreach ( (array) $entry['areas'] as $area => $pair ) {
			if ( array_values( (array) ( $all[ $area ] ?? array() ) ) !== array_values( (array) $pair[1] ) ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::area_words( $area ) . ': no lo deshago para no borrar ese cambio.', 409 );
			}
		}
		foreach ( (array) $entry['instances'] as $wid => $pair ) {
			if ( wp_json_encode( self::instance( $wid ) ) !== wp_json_encode( $pair[1] ) ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió ese bloque: no lo deshago para no borrar ese cambio.', 409 );
			}
		}
		return array();
	}

	protected static function apply_undo( array $plan ) {
		self::write( (array) $plan['entry']['areas'], (array) $plan['entry']['instances'], 0 );
		return array( 'ok' => true );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$action = $plan['action'];
		if ( 'add' === $action ) {
			$after = $plan['areas'][ $plan['area'] ][1];
			$what  = 'html' === $plan['kind'] ? 'un bloque de HTML' : 'un bloque de texto';
			$what .= '' !== $plan['title'] ? ' con el título «' . self::clip( $plan['title'] ) . '»' : '';
			$text  = 'Voy a agregar ' . $what . ' a ' . self::area_words( $plan['area'] ) . self::place( $after, $plan['widget'] ) . ': «' . self::clip( self::plain_text( $plan['content'] ), 160 ) . '».';
			// Lo que el texto no deja ver: a dónde llevan sus enlaces.
			$links = 'html' === $plan['kind'] ? self::links( $plan['content'] ) : array();
			if ( $links ) {
				$text .= ' ' . ( 1 === count( $links ) ? 'Lleva un enlace a ' : 'Lleva enlaces a ' ) . self::join( array_map( function ( $u ) { return self::clip( $u, 120 ); }, array_slice( $links, 0, 6 ) ) ) . ( count( $links ) > 6 ? ' y otros más' : '' ) . '.';
			}
			return array( 'text' => $text . ' Se verá enseguida en tu sitio.', 'undo' => true );
		}
		$label = self::describe( $plan['widget'] )['label'];
		if ( 'remove' === $action ) {
			return array( 'text' => 'Voy a quitar ' . $label . ' de ' . self::area_words( $plan['from'] ) . '. Dejará de verse en tu sitio.', 'undo' => true );
		}
		$to    = $plan['area'];
		$after = $plan['areas'][ $to ][1];
		$where = $to === $plan['from'] ? ' dentro de ' . self::area_words( $to ) : ' a ' . self::area_words( $to );
		return array( 'text' => 'Voy a mover ' . $label . $where . self::place( $after, $plan['widget'] ) . '.', 'undo' => true );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$what  = (string) ( $entry['label'] ?? 'el bloque' );
		switch ( (string) $entry['action'] ) {
			case 'add':
				return array( 'text' => 'Voy a quitar ' . $what . ', que agregué en ese cambio.', 'undo' => false );
			case 'remove':
				return array( 'text' => 'Voy a volver a poner ' . $what . ' donde estaba.', 'undo' => false );
		}
		return array( 'text' => 'Voy a regresar ' . $what . ' a donde estaba.', 'undo' => false );
	}

	/** «, al principio», «, al final» o «, después de «X»». */
	private static function place( array $list, $wid ) {
		$labels = array_map(
			function ( $id ) {
				return self::describe( $id )['short'];
			},
			$list
		);
		$words  = self::place_words( $labels, (int) array_search( $wid, $list, true ) );
		return '' !== $words ? ', ' . $words : '';
	}

	/* ------------------------------------------------------------------ */
	/* Áreas y bloques.                                                     */
	/* ------------------------------------------------------------------ */

	/** Las áreas del tema: id => nombre (sin la de los inactivos). */
	private static function areas() {
		$out = array();
		foreach ( (array) ( $GLOBALS['wp_registered_sidebars'] ?? array() ) as $id => $area ) {
			if ( self::INACTIVE !== $id ) {
				$out[ (string) $id ] = trim( (string) ( is_array( $area ) ? ( $area['name'] ?? $id ) : $id ) );
			}
		}
		return $out;
	}

	private static function area_words( $id ) {
		return '«' . self::clip( self::areas()[ $id ] ?? $id ) . '»';
	}

	private static function sidebars() {
		$all = get_option( 'sidebars_widgets', array() );
		return is_array( $all ) ? $all : array();
	}

	private static function find_area( $wanted, array $areas ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			if ( 1 === count( $areas ) ) {
				return (string) key( $areas );
			}
			return self::error( 'missing_area', 'Falta en qué área: hay ' . self::join( array_map( function ( $n ) { return '«' . self::clip( $n ) . '»'; }, array_values( $areas ) ) ) . '.' );
		}
		$names = array();
		foreach ( $areas as $id => $name ) {
			$names[ $id ] = array( $name, $id, str_replace( array( '-', '_' ), ' ', $id ) );
		}
		$id = self::pick( $wanted, $names, 'ningún área de widgets' );
		return is_wp_error( $id ) ? $id : (string) $id;
	}

	/** @return array|WP_Error [id del widget, área donde está]. */
	private static function find_widget( $wanted, $area, array $areas, array $all ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_widget', 'Falta qué bloque: su título o un pedazo de su texto.' );
		}
		$in = '' !== self::clean( $area ) ? self::find_area( $area, $areas ) : '';
		if ( is_wp_error( $in ) ) {
			return $in;
		}
		$names = array();
		$shown = array();
		$where = array();
		foreach ( $areas as $id => $name ) {
			if ( '' !== $in && $in !== $id ) {
				continue;
			}
			foreach ( (array) ( $all[ $id ] ?? array() ) as $wid ) {
				$d              = self::describe( (string) $wid );
				$names[ $wid ]  = array_filter( array( $d['title'], $d['full'], $d['type'] ), 'strlen' );
				$shown[ $wid ]  = $d['label'] . ' (en «' . self::clip( $name ) . '»)';
				$where[ $wid ]  = $id;
			}
		}
		if ( ! $names ) {
			return self::error( 'empty', '' !== $in ? 'El área ' . self::area_words( $in ) . ' no tiene bloques.' : 'Las áreas de widgets de tu sitio están vacías.' );
		}
		$id = self::pick( $wanted, $names, 'ningún bloque', $shown );
		return is_wp_error( $id ) ? $id : array( (string) $id, $where[ $id ] );
	}

	private static function split( $wid ) {
		return preg_match( '/^(.+)-(\d+)$/', (string) $wid, $m ) ? array( $m[1], (int) $m[2] ) : array( (string) $wid, 0 );
	}

	private static function instance( $wid ) {
		list( $base, $number ) = self::split( $wid );
		$all = get_option( 'widget_' . $base, array() );
		return is_array( $all ) && isset( $all[ $number ] ) ? $all[ $number ] : null;
	}

	private static function next_number( $base ) {
		$all  = get_option( 'widget_' . $base, array() );
		$nums = array_filter( array_keys( is_array( $all ) ? $all : array() ), 'is_int' );
		return $nums ? max( $nums ) + 1 : 2;
	}

	/** Lo pone en `$position` (1 = primero; 0 o de más, al final). */
	private static function put( array $list, $id, $position ) {
		$index = $position > 0 ? min( $position - 1, count( $list ) ) : count( $list );
		array_splice( $list, $index, 0, array( $id ) );
		return array_values( $list );
	}

	private static function describe( $wid ) {
		return self::describe_instance( $wid, self::instance( $wid ) );
	}

	/** Tipo, título y texto de un bloque, en llano; `label` es cómo se nombra en la tarjeta. */
	private static function describe_instance( $wid, $inst ) {
		list( $base ) = self::split( $wid );
		$inst  = is_array( $inst ) ? $inst : array();
		$type  = self::WORDS[ $base ] ?? '';
		$title = trim( wp_strip_all_tags( (string) ( $inst['title'] ?? '' ) ) );
		$html  = (string) ( $inst['text'] ?? ( $inst['content'] ?? '' ) );
		if ( 'block' === $base ) {
			$type = preg_match( '/<!--\s*wp:(?:core\/)?([a-z0-9-]+)/', $html, $m ) ? ( self::WORDS[ $m[1] ] ?? 'bloque' ) : 'bloque';
			if ( preg_match( '/<!--\s*wp:(?:core\/)?heading[^>]*-->(.*?)<!--\s*\/wp:(?:core\/)?heading/s', $html, $m ) ) {
				$title = trim( wp_strip_all_tags( $m[1] ) );
				$html  = str_replace( $m[0], '', $html );
				$type  = preg_match( '/<!--\s*wp:(?:core\/)?([a-z0-9-]+)/', $html, $n ) ? ( self::WORDS[ $n[1] ] ?? 'bloque' ) : 'texto';
			}
		}
		if ( '' === $type ) {
			$reg  = $GLOBALS['wp_registered_widgets'][ $wid ]['name'] ?? '';
			$type = '' !== (string) $reg ? mb_strtolower( (string) $reg, 'UTF-8' ) : str_replace( array( '-', '_' ), ' ', $base );
		}
		$full  = self::plain_text( $html );
		$text  = self::clip( $full, 100 );
		$short = '' !== $title ? $title : ( '' !== $text ? self::clip( $full, 40 ) : $type );
		$label = 'el bloque de ' . $type . ( '' !== $title ? ' «' . self::clip( $title ) . '»' : ( '' !== $text ? ' que dice «' . self::clip( $full, 60 ) . '»' : '' ) );
		return array( 'type' => $type, 'title' => $title, 'text' => $text, 'full' => $full, 'short' => $short, 'label' => $label );
	}

	/** Las direcciones de los enlaces (y fuentes de imágenes) de un HTML, sin repetir. */
	private static function links( $html ) {
		preg_match_all( '/\b(?:href|src)\s*=\s*(["\'])(.*?)\1/i', (string) $html, $m );
		return array_values( array_unique( array_filter( array_map( 'trim', $m[2] ?? array() ), 'strlen' ) ) );
	}

	private static function plain_text( $html ) {
		$html = (string) preg_replace( '/<!--.*?-->/s', ' ', (string) $html );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( array( '<br', '</p>' ), array( ' <br', ' </p>' ), $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
