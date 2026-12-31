<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-popup-bar.php';

/**
 * Cuándo sale una ventana emergente (docs/ASSISTANT.md, «Plantillas, condiciones y ventanas emergentes»): sus
 * disparadores (`triggers`: al abrir, al bajar, al hacer clic, al salir…) y sus reglas (`rules`: cuántas veces, fechas,
 * dispositivos…). El constructor los guarda juntos en `_elementor_popup_display_settings` (`triggers` y `timing`), cada
 * grupo como `<grupo>: yes` más `<grupo>_<campo>`. Los grupos y campos salen de los controles reales, no de una lista de
 * aquí; esta clase los lee, comprueba un cambio parcial y los dice en llano. No escribe nada.
 */
final class Digitalisimo_AI_Popup_Rules {
	const META = '_elementor_popup_display_settings';
	/** Cómo se llama aquí cada parte y su clase del constructor. */
	const PARTS = array(
		'triggers' => array( 'triggers', '\ElementorPro\Modules\Popup\DisplaySettings\Triggers' ),
		'rules'    => array( 'timing', '\ElementorPro\Modules\Popup\DisplaySettings\Timing' ),
	);
	/** Campos sin los que ese grupo no hace nada. */
	const NEEDED = array( 'scrolling_to' => 'selector', 'url' => 'url', 'devices' => 'devices', 'sources' => 'sources' );
	/** Segundos que puede esperar quien visita para que aparezca cómo cerrarla, o para que se cierre sola. */
	const MAX_WAIT = 30;
	/** Y los que hacen falta sólo si ese grupo va «a elegir» (`custom`). */
	const CHOSEN = array( 'browsers' => array( 'browsers', 'browsers_options' ), 'logged_in' => array( 'users', 'roles' ) );
	/** Qué es cada grupo, para el modelo y para la tarjeta. */
	const WHAT = array(
		'page_load'         => 'al abrir la página',
		'scrolling'         => 'al bajar o subir por la página',
		'scrolling_to'      => 'al llegar a una parte de la página',
		'click'             => 'al hacer clic en cualquier parte',
		'inactivity'        => 'tras un rato sin actividad',
		'exit_intent'       => 'cuando el visitante va a salir (mueve el cursor fuera de la página; en celular no aplica)',
		'adblock_detection' => 'si el visitante bloquea anuncios',
		'page_views'        => 'sólo desde cierto número de páginas vistas',
		'sessions'          => 'sólo desde cierta visita',
		'times'             => 'cuántas veces como máximo a cada visitante',
		'url'               => 'según la página de donde viene',
		'sources'           => 'según de dónde llega (buscadores, otros sitios, este sitio)',
		'logged_in'         => 'no a quien inició sesión',
		'devices'           => 'sólo en ciertos dispositivos',
		'browsers'          => 'sólo en ciertos navegadores',
		'schedule'          => 'sólo entre dos fechas',
	);

	/** @var array<string,array> */
	private static $known = array();

	/** Los grupos de una parte: grupo => campos (campo => control). Vacío si el constructor no tiene ventanas. */
	public static function groups( $part ) {
		if ( ! isset( self::$known[ $part ] ) ) {
			$class = self::PARTS[ $part ][1];
			$all   = class_exists( $class ) ? Digitalisimo_AI_Widget_Schema::controls( new $class( array( 'id' => 0, 'settings' => array() ) ) ) : array();
			$out   = array();
			foreach ( $all as $key => $control ) {
				if ( 'switcher' === ( $control['type'] ?? '' ) && isset( $all[ $key . '_heading' ] ) ) {
					$out[ $key ] = array();
				}
			}
			// Del nombre más largo al más corto: «scrolling_to_selector» es de scrolling_to, no de scrolling.
			$names = array_keys( $out );
			usort( $names, function ( $a, $b ) { return strlen( $b ) <=> strlen( $a ); } );
			foreach ( $all as $key => $control ) {
				if ( isset( $out[ $key ] ) || Digitalisimo_AI_Widget_Schema::is_ui( $control ) || 'hidden' === ( $control['type'] ?? '' ) ) {
					continue;
				}
				foreach ( $names as $name ) {
					if ( 0 === strpos( $key, $name . '_' ) ) {
						$out[ $name ][ substr( $key, strlen( $name ) + 1 ) ] = $control;
						break;
					}
				}
			}
			self::$known[ $part ] = $out;
		}
		return self::$known[ $part ];
	}

	/** El catálogo, para el modelo: parte => grupo => qué hace y sus campos. */
	public static function catalog() {
		$out = array();
		foreach ( array_keys( self::PARTS ) as $part ) {
			foreach ( self::groups( $part ) as $group => $fields ) {
				$row = array( 'que' => self::WHAT[ $group ] ?? $group );
				foreach ( $fields as $name => $control ) {
					$one                    = Digitalisimo_AI_Widget_Schema::describe( array( 'name' => $name ) + $control );
					$row['campos'][ $name ] = array_intersect_key( $one, array_flip( array( 'type', 'label', 'default', 'options', 'min', 'max', 'multiple' ) ) );
				}
				$out[ $part ][ $group ] = $row;
			}
		}
		return $out;
	}

	/** Lo guardado, con la forma de aquí: parte => grupo => campos con su valor (los que están encendidos). */
	public static function read( $saved ) {
		$out = array( 'triggers' => array(), 'rules' => array() );
		foreach ( self::PARTS as $part => $where ) {
			$data = is_array( $saved ) && is_array( $saved[ $where[0] ] ?? null ) ? $saved[ $where[0] ] : array();
			foreach ( self::groups( $part ) as $group => $fields ) {
				if ( 'yes' !== ( $data[ $group ] ?? '' ) ) {
					continue;
				}
				$out[ $part ][ $group ] = array();
				foreach ( $fields as $name => $control ) {
					$out[ $part ][ $group ][ $name ] = $data[ $group . '_' . $name ] ?? ( $control['default'] ?? '' );
				}
			}
		}
		return $out;
	}

	/**
	 * Lo guardado con un cambio parcial encima: grupo => false (se quita), true (con sus valores de fábrica) o sus campos.
	 *
	 * @param array $wanted `triggers` y/o `rules`.
	 * @return array|string Lo que se guardaría, o el error en llano.
	 */
	public static function merge( $saved, array $wanted ) {
		$out = is_array( $saved ) ? $saved : array();
		foreach ( self::PARTS as $part => $where ) {
			$out[ $where[0] ] = is_array( $out[ $where[0] ] ?? null ) ? $out[ $where[0] ] : array();
			if ( ! isset( $wanted[ $part ] ) ) {
				continue;
			}
			$groups = self::groups( $part );
			if ( ! $groups ) {
				return 'Este sitio no tiene las ventanas emergentes del constructor.';
			}
			if ( ! is_array( $wanted[ $part ] ) || ( $wanted[ $part ] && array_keys( $wanted[ $part ] ) === range( 0, count( $wanted[ $part ] ) - 1 ) ) ) {
				return $part . ' va como un objeto, por ejemplo ' . ( 'triggers' === $part ? '{"page_load": {"delay": 3}, "exit_intent": true}' : '{"times": {"times": 1, "period": "day"}}' ) . '.';
			}
			foreach ( $wanted[ $part ] as $group => $value ) {
				if ( ! isset( $groups[ $group ] ) ) {
					return '«' . self::clip( $group ) . '» no va en ' . $part . ': van ' . implode( ', ', array_keys( $groups ) ) . '.';
				}
				$done = self::group( $out[ $where[0] ], (string) $group, $groups[ $group ], $value, $part );
				if ( is_string( $done ) ) {
					return $done;
				}
				$out[ $where[0] ] = $done;
			}
		}
		$bad = self::clash( $out );
		return '' !== $bad ? $bad : $out;
	}

	private static function group( array $data, $group, array $fields, $value, $part ) {
		if ( null === $value || false === $value || 'no' === $value || '' === $value ) {
			unset( $data[ $group ] );
			foreach ( array_keys( $fields ) as $name ) {
				unset( $data[ $group . '_' . $name ] );
			}
			return $data;
		}
		if ( true !== $value && 'yes' !== $value && ! is_array( $value ) ) {
			return $part . '.' . $group . ' va como true, false o un objeto con ' . ( $fields ? implode( ', ', array_keys( $fields ) ) : 'nada dentro' ) . '.';
		}
		$data[ $group ] = 'yes';
		foreach ( is_array( $value ) ? $value : array() as $name => $one ) {
			$name = 0 === strpos( (string) $name, $group . '_' ) && ! isset( $fields[ $name ] ) ? substr( (string) $name, strlen( $group ) + 1 ) : (string) $name;
			if ( ! isset( $fields[ $name ] ) ) {
				return '«' . self::clip( $name ) . '» no va en ' . $part . '.' . $group . ( $fields ? ': van ' . implode( ', ', array_keys( $fields ) ) : ', que no lleva nada dentro' ) . '.';
			}
			$done = Digitalisimo_AI_Widget_Schema::value( $fields[ $name ], $one, null, $part . '.' . $group . '.' . $name );
			if ( is_string( $done ) ) {
				return $done;
			}
			$data[ $group . '_' . $name ] = $done['value'];
		}
		$now  = function ( $name ) use ( $data, $group, $fields ) { return $data[ $group . '_' . $name ] ?? ( $fields[ $name ]['default'] ?? '' ); };
		$need = self::NEEDED[ $group ] ?? '';
		if ( '' !== $need && in_array( $now( $need ), array( '', array(), null ), true ) ) {
			return 'En ' . $part . '.' . $group . ' falta ' . $need . ': sin eso la ventana ' . ( 'triggers' === $part ? 'no saldría por ahí' : 'no saldría nunca' ) . '.';
		}
		if ( isset( self::CHOSEN[ $group ] ) && 'custom' === $now( self::CHOSEN[ $group ][0] ) && ! array_filter( (array) $now( self::CHOSEN[ $group ][1] ) ) ) {
			return 'En rules.' . $group . ' dijiste custom y falta cuáles, en ' . self::CHOSEN[ $group ][1] . '.';
		}
		if ( 'scrolling_to' === $group && ! self::is_selector( $now( 'selector' ) ) ) {
			return 'En triggers.scrolling_to, «' . self::clip( $now( 'selector' ) ) . '» no es un selector que la página entienda: va como #oferta o .oferta.';
		}
		if ( 'schedule' === $group ) {
			$bad = self::dates( $data, $now );
			if ( '' !== $bad ) {
				return $bad;
			}
			foreach ( array( 'start_date', 'end_date' ) as $side ) {
				if ( '' !== (string) $now( $side ) ) {
					$data[ 'schedule_' . $side ] = self::date( $now( $side ), 'end_date' === $side )->format( 'Y-m-d H:i' );
				}
			}
		}
		if ( 'url' === $group && 'regex' === $now( 'action' ) && false === @preg_match( '~' . str_replace( '~', '\~', (string) $now( 'url' ) ) . '~', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return 'En rules.url, «' . self::clip( $now( 'url' ) ) . '» no es una expresión regular que se pueda leer.';
		}
		return $data;
	}

	/** Una fecha como la guarda el constructor (la hora del sitio), o null. Un día sin hora, como fin, es hasta que termina. */
	private static function date( $text, $end = false ) {
		foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s', '!Y-m-d' ) as $format ) {
			$one = \DateTime::createFromFormat( $format, str_replace( 'T', ' ', trim( (string) $text ) ), wp_timezone() );
			if ( $one && $one->format( ltrim( $format, '!' ) ) === str_replace( 'T', ' ', trim( (string) $text ) ) ) {
				return '!Y-m-d' === $format && $end ? $one->setTime( 23, 59 ) : $one;
			}
		}
		return null;
	}

	private static function dates( array $data, callable $now ) {
		$from = $now( 'start_date' );
		$to   = $now( 'end_date' );
		if ( '' === (string) $from && '' === (string) $to ) {
			return 'En rules.schedule falta start_date o end_date, como "2027-01-31 18:00" (hora del sitio).';
		}
		foreach ( array( 'start_date' => $from, 'end_date' => $to ) as $side => $text ) {
			if ( '' !== (string) $text && ! self::date( $text ) ) {
				return 'En rules.schedule, ' . $side . ' «' . self::clip( $text ) . '» no es una fecha que exista: va como "2027-01-31 18:00" (hora del sitio).';
			}
		}
		if ( '' !== (string) $to && self::date( $to, true )->getTimestamp() <= time() ) {
			return 'La fecha de fin (' . self::clip( $to ) . ') ya pasó: la ventana no saldría nunca.';
		}
		return '' !== (string) $from && '' !== (string) $to && self::date( $from ) >= self::date( $to, true ) ? 'La ventana terminaría antes de empezar: end_date va después de start_date.' : '';
	}

	/** ¿Es un selector que el navegador entiende y que apunta a algo concreto? «a[» rompe el código de la página; «body», se abre con todo. */
	public static function is_selector( $text ) {
		$text = trim( (string) $text );
		if ( strlen( $text ) > 200 ) {
			return false;
		}
		// Lo que va entre comillas («[href="/oferta"]») y un signo escapado («.md\:x») valen por una letra; lo demás se revisa igual.
		$text = (string) preg_replace( '/=\s*(?:"[^"\\\\<>\r\n]*"|\'[^\'\\\\<>\r\n]*\')(?=\s*(?:[iI]\s*)?\])/u', '=x', $text );
		$text = (string) preg_replace( '/\\\\(?:[0-9a-fA-F]{1,6}\s?|[^0-9a-fA-F\s<>])/u', 'x', $text );
		if ( '' === $text || ! preg_match( '/^[\p{L}\p{N}_\-#.,\s>+~:*="\'()\[\]^$|]+$/u', $text ) || preg_match( '/^[,>+~]|[,>+~#.:]$|,\s*,|[#.](?![\p{L}_\-])/u', $text ) ) {
			return false;
		}
		foreach ( array( '[]', '()' ) as $pair ) {
			if ( substr_count( $text, $pair[0] ) !== substr_count( $text, $pair[1] ) ) {
				return false;
			}
		}
		if ( substr_count( $text, '"' ) % 2 || substr_count( $text, "'" ) % 2 ) {
			return false;
		}
		foreach ( explode( ',', $text ) as $one ) {
			if ( in_array( strtolower( trim( $one ) ), array( '', '*', 'html', 'body', 'div', 'main' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/** Lo que se contradice entre sí: con esto no saldría nunca. '' si no hay nada. */
	private static function clash( array $saved ) {
		$now = self::read( $saved );
		$on  = array_keys( $now['triggers'] );
		if ( array( 'exit_intent' ) === $on && isset( $now['rules']['devices'] ) && ! array_intersect( array( 'desktop', 'laptop', 'widescreen' ), (array) $now['rules']['devices']['devices'] ) ) {
			return 'Así no saldría nunca: «cuando va a salir» sólo se nota con un cursor, y dijiste que sólo en celular o tableta. Para el celular usa page_load, scrolling o inactivity.';
		}
		return '';
	}

	/**
	 * ¿Cómo se quita esa ventana quien la ve, en computadora y en celular? '' si no hay forma: taparía el sitio. La tecla Esc
	 * no cuenta: en un celular no hay.
	 *
	 * @param array $settings Los ajustes de la ventana.
	 * @param array $tree     Sus piezas.
	 */
	public static function way_out( array $settings, array $tree ) {
		// Un botón que sale (o un cierre que llega) después de mucho rato es como si no estuviera.
		$soon = function ( $key ) use ( $settings ) { return is_numeric( $settings[ $key ] ?? 0 ) && (float) ( $settings[ $key ] ?? 0 ) <= self::MAX_WAIT; };
		if ( 'yes' === (string) ( $settings['close_button'] ?? 'yes' ) && ( empty( $settings['close_button_delay'] ) || $soon( 'close_button_delay' ) ) ) {
			return 'botón';
		}
		if ( (float) ( $settings['close_automatically'] ?? 0 ) > 0 && $soon( 'close_automatically' ) ) {
			return 'sola';
		}
		$pieces = self::pieces( $tree );
		if ( self::closes( $pieces ) ) {
			return 'pieza';
		}
		if ( Digitalisimo_AI_Popup_Bar::fits( $settings, $tree ) ) {
			return 'barra';
		}
		$size = is_array( $settings['height'] ?? null ) ? $settings['height'] : array();
		$full = 'fit_to_screen' === ( $settings['height_type'] ?? 'auto' ) || ( 'custom' === ( $settings['height_type'] ?? 'auto' ) && 'vh' === ( $size['unit'] ?? '' ) && (float) ( $size['size'] ?? 0 ) >= 95 );
		return 'yes' === (string) ( $settings['overlay'] ?? 'yes' ) && 'yes' !== (string) ( $settings['prevent_close_on_background_click'] ?? '' ) && ! $full ? 'fuera' : '';
	}

	/** @var array<int,array{on:bool,tree:array}> Plantillas como quedarían con el cambio que se está mirando (traps()). */
	private static $instead = array();

	/** Las piezas de la plantilla o del widget global que esa pieza enlaza: [] si está apagada (no se pinta), null si no enlaza nada. */
	public static function linked( array $el ) {
		$type = (string) ( $el['widgetType'] ?? '' );
		$id   = in_array( $type, array( 'template', 'digitalisimo-template' ), true ) ? ( $el['settings']['template_id'] ?? 0 ) : ( in_array( $type, array( 'global', 'digitalisimo-global' ), true ) ? ( $el['templateID'] ?? 0 ) : 0 );
		$id   = is_scalar( $id ) ? (int) $id : 0;
		if ( ! $id ) {
			return null;
		}
		if ( isset( self::$instead[ $id ] ) ) {
			return self::$instead[ $id ]['on'] ? self::$instead[ $id ]['tree'] : array();
		}
		return 'publish' === get_post_status( $id ) ? self::stored( $id ) : array();
	}

	private static function stored( $id ) {
		$raw  = get_post_meta( (int) $id, '_elementor_data', true );
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $tree ) ? array_values( array_filter( $tree, 'is_array' ) ) : array();
	}

	/** Todas las piezas, también las de las plantillas y los widgets globales que lleve enlazados y se vean (encendidos). @return array[] */
	private static function pieces( array $tree, $depth = 0 ) {
		$out = array();
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$out[] = $el;
			$out   = array_merge( $out, self::pieces( (array) ( $el['elements'] ?? array() ), $depth ) );
			$more  = $depth < 3 ? self::linked( $el ) : null;
			$out   = $more ? array_merge( $out, self::pieces( $more, $depth + 1 ) ) : $out;
		}
		return $out;
	}

	/**
	 * Por qué ese cambio dejaría una ventana ENCENDIDA (esa misma, o una que enlace esa plantilla) sin cómo cerrarla; '' si no.
	 * Una que ya estaba así no se estorba: puede ser justo para arreglarla. Lo preguntan todos los que publican o escriben a la
	 * vista: publicar un diseño, el texto de un widget, los ajustes de la página y apagar una plantilla.
	 *
	 * @param array $next Lo que cambia: `tree`, `settings` y/o `on`; lo que no trae, como está.
	 */
	public static function traps( $id, array $next ) {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'elementor_library' !== ( $post->post_type ?? '' ) ) {
			return '';
		}
		$set  = function ( $one ) { $now = get_post_meta( (int) $one, '_elementor_page_settings', true ); return is_array( $now ) ? $now : array(); };
		$was  = array( 'on' => 'publish' === $post->post_status, 'tree' => self::stored( $id ) );
		$will = array( 'on' => (bool) ( $next['on'] ?? $was['on'] ), 'tree' => is_array( $next['tree'] ?? null ) ? $next['tree'] : $was['tree'] );
		$name = function ( $title ) { return 'la ventana «' . self::clip( (string) $title ) . '»'; };
		if ( 'popup' === (string) get_post_meta( $id, '_elementor_template_type', true ) ) {
			if ( ! $will['on'] || '' !== self::way_out( is_array( $next['settings'] ?? null ) ? $next['settings'] : $set( $id ), $will['tree'] ) ) {
				return '';
			}
			return $was['on'] && '' === self::way_out( $set( $id ), $was['tree'] ) ? '' : $name( $post->post_title ) . ' ' . self::SHUT;
		}
		if ( $was === $will || ! function_exists( 'get_posts' ) ) {
			return '';
		}
		foreach ( (array) get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 200, 'no_found_rows' => true, 'suppress_filters' => true, 'meta_key' => '_elementor_template_type', 'meta_value' => 'popup' ) ) as $popup ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( ! is_object( $popup ) || 'popup' !== (string) get_post_meta( (int) $popup->ID, '_elementor_template_type', true ) ) {
				continue;
			}
			$tree = self::stored( $popup->ID );
			$had  = self::way_out( $set( $popup->ID ), $tree );
			self::$instead = array( $id => $will );
			try {
				$has = '' === $had ? '' : self::way_out( $set( $popup->ID ), $tree );
			} finally {
				self::$instead = array();
			}
			if ( '' !== $had && '' === $has ) {
				return $name( $popup->post_title ) . ', que lleva esa plantilla, ' . self::SHUT;
			}
		}
		return '';
	}

	const SHUT = 'quedaría encendida sin cómo cerrarla en un celular, y puede tapar el sitio: déjale su botón para cerrar (digitalisimo-ia/site-templates, settings {"close_button": "yes"}), o algo adentro que la cierre. Sin eso sólo se admite una barra de aviso baja, arriba o abajo: un texto corto y un botón, con la letra en px.';

	/** ¿Alguna de esas piezas la cierra? Un enlace o botón con la acción de cerrar, o un formulario que la cierra al enviarse. */
	private static function closes( array $pieces ) {
		foreach ( $pieces as $el ) {
			$set = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			if ( 'close' === ( $set['popup_action'] ?? '' ) && in_array( 'popup', (array) ( $set['submit_actions'] ?? array() ), true ) ) {
				return true;
			}
			if ( preg_match( '/%22action%22%3A%22(?:close|toggle)%22|"action":"popup_close"|popup(?:%3A|:)close/', (string) wp_json_encode( $set ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Saldría antes o por más motivos que con los disparadores de antes? Lo que no se sabe comparar, sí. */
	public static function is_pushier( array $now, array $next ) {
		$least = array( 'page_load' => 'delay', 'scrolling' => 'offset', 'click' => 'times', 'inactivity' => 'time' );
		foreach ( $next as $group => $new ) {
			$old = $now[ $group ] ?? null;
			if ( null === $old ) {
				return true;
			}
			if ( $new === $old ) {
				continue;
			}
			$key = $least[ $group ] ?? '';
			// Todo lo demás igual, y esa espera, mayor o igual.
			if ( '' === $key || array_diff_key( $old, array( $key => 1 ) ) !== array_diff_key( $new, array( $key => 1 ) ) || ! is_numeric( $new[ $key ] ?? '' ) || (float) $new[ $key ] < (float) ( $old[ $key ] ?? 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/** Los ajustes de una ventana que no cambian cuánto tapa ni cuánto estorba. */
	const HARMLESS = '/^(?:post_title|post_status|template|preview_|digitalisimo_tb_priority$|close_button|icon_size|close_automatically|entrance_|exit_|_?box_shadow|border_(?:radius|color)|background_(?!image)|a11y_navigation|overlay_background_)/';

	/** ¿Taparía o estorbaría más que con los ajustes de antes? Lo que no se sabe comparar, sí. */
	public static function is_bigger( array $now, array $next ) {
		foreach ( array_unique( array_merge( array_keys( $now ), array_keys( $next ) ) ) as $key ) {
			$old = $now[ $key ] ?? null;
			$new = $next[ $key ] ?? null;
			if ( $old === $new || wp_json_encode( $old ) === wp_json_encode( $new ) || preg_match( self::HARMLESS, (string) $key ) ) {
				continue;
			}
			// Un estorbo que se quita: el fondo oscuro, no dejar bajar, no dejar cerrar.
			if ( preg_match( '/^(?:overlay|prevent_scroll|prevent_close_on_background_click|prevent_close_on_esc_key)$/', (string) $key ) && in_array( $new, array( '', 'no' ), true ) || 'avoid_multiple_popups' === $key && 'yes' === $new ) {
				continue;
			}
			if ( 'height_type' === $key && 'fit_to_screen' === $old && in_array( $new, array( '', 'auto', null ), true ) ) {
				continue;
			}
			$size = is_array( $old ) && is_array( $new ) && preg_match( '/^(?:width|height)(?:_|$)/', (string) $key ) && ( $old['unit'] ?? '' ) === ( $new['unit'] ?? '' ) && is_numeric( $old['size'] ?? '' ) && is_numeric( $new['size'] ?? '' );
			if ( $size && (float) $new['size'] <= (float) $old['size'] && (float) $new['size'] > 0 ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/** ¿Con esos límites saldría más que con los de antes? Quitar uno, subir las veces, alargar las fechas… Lo que no se sabe comparar, sí. */
	public static function is_looser( array $now, array $next ) {
		foreach ( $now as $group => $old ) {
			$new = $next[ $group ] ?? null;
			if ( null === $new ) {
				return true;
			}
			if ( $new === $old ) {
				continue;
			}
			$same = function ( ...$keys ) use ( $old, $new ) { foreach ( $keys as $key ) { if ( ( $old[ $key ] ?? '' ) !== ( $new[ $key ] ?? '' ) ) { return false; } } return true; };
			$num  = function ( $key ) use ( $old, $new ) { return array( (float) ( $old[ $key ] ?? 0 ), (float) ( $new[ $key ] ?? 0 ) ); };
			$sub  = function ( $key ) use ( $old, $new ) { return ! array_diff( (array) ( $new[ $key ] ?? array() ), (array) ( $old[ $key ] ?? array() ) ); };
			$ok   = false;
			if ( 'times' === $group ) {
				list( $had, $has ) = $num( 'times' );
				$ok                = $same( 'period', 'count' ) && $has >= 1 && ( $has <= $had );
			} elseif ( 'page_views' === $group || 'sessions' === $group ) {
				list( $had, $has ) = $num( 'page_views' === $group ? 'views' : 'sessions' );
				$ok                = $has >= $had;
			} elseif ( 'devices' === $group || 'sources' === $group ) {
				$ok = $sub( $group );
			} elseif ( 'schedule' === $group ) {
				$a  = array( self::date( $old['start_date'] ?? '' ), self::date( $new['start_date'] ?? '' ) );
				$b  = array( self::date( $old['end_date'] ?? '', true ), self::date( $new['end_date'] ?? '', true ) );
				$ok = $same( 'timezone' ) && ( ! $a[0] || ( $a[1] && $a[1] >= $a[0] ) ) && ( ! $b[0] || ( $b[1] && $b[1] <= $b[0] ) );
			}
			if ( ! $ok ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* En llano.                                                            */
	/* ------------------------------------------------------------------ */

	/** Frases de lo encendido: `triggers` (cuándo sale) y `rules` (con qué límites). @return array{triggers:string[],rules:string[]} */
	public static function say( $saved ) {
		$out = array( 'triggers' => array(), 'rules' => array() );
		foreach ( self::read( $saved ) as $part => $groups ) {
			foreach ( $groups as $group => $fields ) {
				$out[ $part ][ $group ] = self::phrase( $group, $fields );
			}
		}
		return $out;
	}

	private static function phrase( $group, array $f ) {
		$n    = function ( $value ) { return rtrim( rtrim( number_format( (float) $value, 1, '.', '' ), '0' ), '.' ); };
		$secs = function ( $value ) use ( $n ) { return $n( $value ) . ( 1.0 === (float) $value ? ' segundo' : ' segundos' ); };
		$many = function ( $value, $one, $all ) { return (int) $value . ' ' . ( 1 === (int) $value ? $one : $all ); };
		$list = function ( $values, array $words ) { return Digitalisimo_AI_Template_Places::some( array_map( function ( $v ) use ( $words ) { return $words[ $v ] ?? (string) $v; }, (array) $values ), 8 ); };
		switch ( $group ) {
			case 'page_load':
				return (float) $f['delay'] > 0 ? 'a los ' . $secs( $f['delay'] ) . ' de abrir la página' : 'en cuanto se abre la página';
			case 'scrolling':
				return 'up' === $f['direction'] ? 'cuando el visitante sube por la página' : 'cuando ya bajó el ' . (int) $f['offset'] . ' % de la página';
			case 'scrolling_to':
				return 'cuando llega a la parte «' . self::clip( $f['selector'] ) . '» de la página';
			case 'click':
				return 'cuando hace ' . $many( $f['times'], 'clic', 'clics' ) . ' en cualquier parte de la página';
			case 'inactivity':
				return 'tras ' . $secs( $f['time'] ) . ' sin actividad';
			case 'exit_intent':
				return 'cuando va a salir de la página (en computadora)';
			case 'adblock_detection':
				return 'si el visitante bloquea anuncios';
			case 'page_views':
				return 'sólo a quien ya vio ' . $many( $f['views'], 'página', 'páginas' );
			case 'sessions':
				return 'sólo desde la visita número ' . (int) $f['sessions'];
			case 'times':
				$per = array( 'session' => ' por visita', 'day' => ' al día', 'week' => ' a la semana', 'month' => ' al mes' );
				return 'como máximo ' . $many( $f['times'], 'vez', 'veces' ) . ( $per[ $f['period'] ?? '' ] ?? ' en total' ) . ' a cada visitante' . ( 'close' === ( $f['count'] ?? '' ) ? ' (se cuenta cuando la cierra)' : '' );
			case 'url':
				return ( 'hide' === $f['action'] ? 'no a quien viene de «' : 'sólo a quien viene de «' ) . self::clip( $f['url'] ) . '»' . ( 'regex' === $f['action'] ? ' (como patrón)' : '' );
			case 'sources':
				return 'sólo a quien llega desde ' . $list( $f['sources'], array( 'search' => 'buscadores', 'external' => 'otros sitios', 'internal' => 'otra página de tu sitio' ) );
			case 'logged_in':
				return 'custom' === $f['users'] ? 'no a quien inició sesión como ' . $list( $f['roles'], array( 'administrator' => 'administrador', 'editor' => 'editor', 'author' => 'autor', 'contributor' => 'colaborador', 'subscriber' => 'suscriptor', 'customer' => 'cliente', 'shop_manager' => 'gerente de la tienda' ) ) : 'no a quien inició sesión';
			case 'devices':
				return 'sólo en ' . $list( $f['devices'], array( 'desktop' => 'computadora', 'widescreen' => 'pantallas muy anchas', 'laptop' => 'laptop', 'tablet_extra' => 'tableta grande', 'tablet' => 'tableta', 'mobile_extra' => 'celular grande', 'mobile' => 'celular' ) );
			case 'browsers':
				return 'custom' === $f['browsers'] ? 'sólo en ' . $list( $f['browsers_options'], array( 'ie' => 'Internet Explorer', 'chrome' => 'Chrome', 'edge' => 'Edge', 'firefox' => 'Firefox', 'safari' => 'Safari' ) ) : 'en cualquier navegador';
			case 'schedule':
				$who = 'visitor' === $f['timezone'] ? ' (hora de cada visitante)' : ' (hora de tu sitio)';
				return trim( ( '' !== (string) $f['start_date'] ? 'desde el ' . $f['start_date'] : '' ) . ( '' !== (string) $f['end_date'] ? ' hasta el ' . $f['end_date'] : '' ) ) . $who;
		}
		return self::WHAT[ $group ] ?? $group;
	}

	private static function clip( $text, $max = 80 ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( is_scalar( $text ) ? (string) $text : '' ), $max );
	}
}
