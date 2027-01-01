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
	 * ¿Cómo se quita esa ventana quien la ve, en cada tamaño de pantalla donde sale? '' si en alguno no hay forma: taparía el
	 * sitio. La tecla Esc no cuenta: en un celular no hay. «quizá»: sólo tocando fuera, y no se puede saber si en la pantalla
	 * queda un lugar libre (doubt()).
	 *
	 * @param array $settings Los ajustes de la ventana.
	 * @param array $tree     Sus piezas.
	 * @param mixed $saved    Sus reglas guardadas (META): en qué dispositivos sale. Sin ellas, en todos.
	 * @param array $where    Sale con las pantallas de la duda, si contesta «quizá»: lo que pide unsure().
	 */
	public static function way_out( array $settings, array $tree, $saved = null, &$where = null ) {
		$where = array();
		// Un botón que sale (o un cierre que llega) después de mucho rato es como si no estuviera.
		$soon = function ( $key ) use ( $settings ) { return is_numeric( $settings[ $key ] ?? 0 ) && (float) ( $settings[ $key ] ?? 0 ) <= self::MAX_WAIT; };
		if ( 'yes' === (string) ( $settings['close_button'] ?? 'yes' ) && ( empty( $settings['close_button_delay'] ) || $soon( 'close_button_delay' ) ) ) {
			return 'botón';
		}
		if ( (float) ( $settings['close_automatically'] ?? 0 ) > 0 && $soon( 'close_automatically' ) ) {
			return 'sola';
		}
		$on   = self::devices( $settings, $saved );
		$left = array_values( array_diff( $on, self::closing( $tree, $on ) ) );
		if ( ! $left ) {
			return 'pieza';
		}
		if ( Digitalisimo_AI_Popup_Bar::fits( $settings, $tree, $left ) ) {
			return 'barra';
		}
		if ( 'yes' !== (string) ( $settings['overlay'] ?? 'yes' ) || 'yes' === (string) ( $settings['prevent_close_on_background_click'] ?? '' ) ) {
			return '';
		}
		$way = 'fuera';
		foreach ( $left as $screen ) {
			$room = Digitalisimo_AI_Popup_Bar::room( $settings, $tree, $screen );
			if ( 'no' === $room ) {
				return '';
			}
			if ( '' === $room ) {
				$way     = 'quizá';
				$where[] = $screen;
			}
		}
		return $way;
	}

	/** En qué tamaños de pantalla (las claves de Popup_Bar::SCREENS, sólo los que el sitio usa) sale: los de su regla; si además se abre con un clic en algo de la página, todos. */
	private static function devices( array $settings, $saved ) {
		$all  = array_values( array_filter( array_keys( Digitalisimo_AI_Popup_Bar::SCREENS ), function ( $one ) { return Digitalisimo_AI_Widget_Schema::has_screen( '' === $one ? 'desktop' : $one ); } ) );
		$data = is_array( $saved ) && is_array( $saved['timing'] ?? null ) ? $saved['timing'] : array();
		$list = 'yes' === ( $data['devices'] ?? '' ) && is_array( $data['devices_devices'] ?? null ) ? $data['devices_devices'] : array();
		$list = array_values( array_intersect( $all, array_map( function ( $one ) { return 'desktop' === $one ? '' : $one; }, $list ) ) );
		return $list && '' === trim( (string) ( is_scalar( $settings['open_selector'] ?? '' ) ? $settings['open_selector'] ?? '' : '' ) ) ? $list : $all;
	}

	/**
	 * En cuáles de esas pantallas se ve una pieza que la cierra. Una escondida en el celular (ella, o la caja o la plantilla que la
	 * lleva) ahí no cuenta.
	 *
	 * @param string[] $on
	 * @return string[]
	 */
	private static function closing( array $tree, array $on, $depth = 0 ) {
		$out = array();
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) || $depth > 32 || array_values( $out ) === array_values( $on ) ) {
				continue;
			}
			$here = array_values( array_filter( $on, function ( $screen ) use ( $el ) { return self::shown( $el, $screen ); } ) );
			if ( ! $here ) {
				continue;
			}
			$linked = self::linked( $el );
			$found  = self::closes( $el ) ? $here : array_merge( self::closing( (array) ( $el['elements'] ?? array() ), $here, $depth + 1 ), $linked ? self::closing( $linked, $here, $depth + 8 ) : array() );
			$out    = array_intersect( $on, array_merge( $out, $found ) );
		}
		return array_values( $out );
	}

	/** ¿Esa pieza se ve en ese tamaño de pantalla? Lo escondido en uno que el sitio no usa, sí se ve. */
	public static function shown( array $el, $screen ) {
		$name = '' === $screen ? 'desktop' : $screen;
		return empty( $el['settings'][ 'hide_' . $name ] ) || ! Digitalisimo_AI_Widget_Schema::has_screen( $name );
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

	/**
	 * Por qué ese cambio dejaría una ventana ENCENDIDA (esa misma, o una que enlace esa plantilla) sin cómo cerrarla; '' si no.
	 * Una que ya estaba así no se estorba: puede ser justo para arreglarla. Lo preguntan todos los que publican o escriben a la
	 * vista: publicar un diseño, el texto de un widget, los ajustes de la página y apagar una plantilla.
	 *
	 * @param array $next Lo que cambia: `tree`, `settings` y/o `on`; lo que no trae, como está.
	 */
	public static function traps( $id, array $next ) {
		foreach ( self::windows( $id, $next ) as $one ) {
			if ( '' === $one['now']['way'] && ! ( $one['was_on'] && '' === $one['had']['way'] ) ) {
				return $one['name'] . ' ' . self::SHUT;
			}
		}
		return '';
	}

	/**
	 * Lo que hay que preguntar antes de un cambio que se ve: la ventana encendida que sólo se cerraría tocando fuera, sin saber si en
	 * esa pantalla queda dónde. '' si se sabe, o si ya estaba así y no crece. Lleva casilla (ask()); por MCP, el segundo paso.
	 *
	 * @param array $held Al deshacer, lo que anotó held() antes de ese cambio: volver justo a eso no se pregunta.
	 */
	public static function doubt( $id, array $next, $held = array() ) {
		foreach ( self::windows( $id, $next ) as $one ) {
			if ( 'quizá' === $one['now']['way'] && ! ( $one['was_on'] && ( '' === $one['had']['way'] || ( 'quizá' === $one['had']['way'] && ! self::grew( $one['had'], $one['now'] ) ) ) ) && ! self::is_held( $held, $one['id'], $one['now'] ) ) {
				return self::unsure( $one['name'], $one['now']['where'] );
			}
		}
		return '';
	}

	/** Cómo se cierra una ventana con esos ajustes, piezas y reglas: `way` y `where` (way_out()); `size`, lo que ocupa en cada pantalla del sitio; `exact`, una huella de todo eso. */
	public static function look( array $settings, array $tree, $saved ) {
		$way = self::way_out( $settings, $tree, $saved, $where );
		return array( 'way' => $way, 'where' => $where, 'size' => in_array( $way, array( '', 'quizá' ), true ) ? Digitalisimo_AI_Popup_Bar::gauge( $settings, $tree, self::devices( array(), null ) ) : array(), 'exact' => md5( (string) wp_json_encode( self::sorted( array( $settings, $tree, $saved ? $saved : null, self::parts( $tree ) ) ) ) ) );
	}

	/** Las plantillas que lleva adentro, y las que llevan ellas: si cambian, la ventana ya no es la misma. */
	private static function parts( array $tree, $depth = 0 ) {
		$out = array();
		foreach ( $depth > 32 ? array() : $tree as $el ) {
			if ( is_array( $el ) ) {
				$linked = self::linked( $el );
				$out    = array_merge( $out, null === $linked ? array() : array( $linked, self::parts( $linked, $depth + 8 ) ), self::parts( (array) ( $el['elements'] ?? array() ), $depth + 1 ) );
			}
		}
		return $out;
	}

	/** Lo mismo con sus claves en orden: guardarlas en otro no cambia nada. */
	private static function sorted( array $value ) {
		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return array_map( function ( $one ) { return is_array( $one ) ? self::sorted( $one ) : $one; }, $value );
	}

	/** Lo que puede crecer un texto que no se sabe medir sin volver a preguntar: unos renglones. */
	const WORDS = 100;

	/**
	 * ¿Con esto la duda es mayor que antes, en alguna de las pantallas donde la hay? Sale una pantalla que antes se sabía, deja de sobrar
	 * espacio a los lados, es más alta (unos renglones no cuentan), lleva más cosas que no se saben medir o cambió una de ellas (otra
	 * foto, otro alto en su CSS; un color, un margen chico o unas palabras, no: Digitalisimo_AI_Popup_Marks).
	 */
	public static function grew( array $was, array $now ) {
		foreach ( $now['where'] as $screen ) {
			if ( 'quizá' === $was['way'] && ! in_array( $screen, $was['where'], true ) ) {
				return true;
			}
			foreach ( $now['size'][ $screen ] ?? array() as $i => list( $beside, $high, $unknown, $marks ) ) {
				$old = $was['size'][ $screen ][ $i ] ?? array( true, 0, 0, array() );
				if ( ( $old[0] && ! $beside ) || $high > $old[1] + 40 || $unknown > $old[2] ) {
					return true;
				}
				foreach ( $marks as $sign => list( $times, $chars ) ) {
					list( $had, $words ) = $old[3][ $sign ] ?? array( 0, 0 );
					if ( $times > $had || $chars > $words + self::WORDS ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** Cómo está ahora cada ventana encendida con esa duda (esa misma, o las que enlazan esa plantilla): para reconocerla al deshacer. */
	public static function held( $id ) {
		$out = array();
		foreach ( self::windows( $id, array(), true ) as $one ) {
			if ( $one['was_on'] && 'quizá' === $one['had']['way'] ) {
				$out[ $one['id'] ] = self::print_of( $one['had'] );
			}
		}
		return $out;
	}

	/** ¿Esa ventana quedaría justo como held() la anotó, con sus mismos ajustes, piezas y plantillas? */
	public static function is_held( $held, $id, array $look ) {
		return is_array( $held ) && isset( $held[ (int) $id ] ) && $held[ (int) $id ] === self::print_of( $look );
	}

	private static function print_of( array $look ) {
		return md5( (string) wp_json_encode( $look ) );
	}

	/** Cómo se dice cada tamaño de pantalla, del más chico al más grande. */
	const SCREEN_WORDS = array( 'mobile' => 'un celular', 'mobile_extra' => 'un celular grande', 'tablet' => 'una tableta', 'tablet_extra' => 'una tableta grande', 'laptop' => 'una laptop', '' => 'una computadora', 'widescreen' => 'una pantalla muy ancha' );

	/** @param string[] $where En qué pantallas no se sabe (las claves de Popup_Bar::SCREENS), como salen de way_out(). */
	public static function unsure( $name, array $where = array( 'mobile' ) ) {
		$where = array_values( array_intersect_key( self::SCREEN_WORDS, array_flip( $where ) ) );
		$last  = array_pop( $where );
		return 'No pude saber cuánto ocupa ' . $name . ' en ' . ( $where ? implode( ', en ', $where ) . ' y en ' : '' ) . $last . '. No tiene botón para cerrarla: sólo se quita tocando fuera, y si tapa toda la pantalla quien visite tu sitio no podría quitarla. Antes de decir que sí, ábrela ahí, o ponle su botón para cerrar.';
	}

	const UNSURE_ACK = 'Sí, sé que hay que revisar que se pueda cerrar.';

	/** Una tarjeta con esa pregunta y su casilla. */
	public static function ask( array $card, $doubt ) {
		if ( '' === (string) $doubt ) {
			return $card;
		}
		$card['text'] = rtrim( (string) ( $card['text'] ?? '' ), ' .' ) . '. Ojo: ' . $doubt;
		return empty( $card['ack'] ) ? array( 'ack' => true, 'ack_label' => self::UNSURE_ACK ) + $card : $card;
	}

	/**
	 * Las ventanas que quedarían encendidas con ese cambio (esa misma, o las que enlazan esa plantilla), cómo se cerraban y cómo se
	 * cerrarían.
	 *
	 * @param bool $all También si ese cambio no cambia nada de la plantilla enlazada.
	 * @return array[] `id`, `name`, `was_on`, y `had` y `now` (look(), antes y después).
	 */
	private static function windows( $id, array $next, $all = false ) {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'elementor_library' !== ( $post->post_type ?? '' ) ) {
			return array();
		}
		$set  = function ( $one ) { $now = get_post_meta( (int) $one, '_elementor_page_settings', true ); return is_array( $now ) ? $now : array(); };
		$when = function ( $one ) { return get_post_meta( (int) $one, self::META, true ); };
		$was  = array( 'on' => 'publish' === $post->post_status, 'tree' => self::stored( $id ) );
		$will = array( 'on' => (bool) ( $next['on'] ?? $was['on'] ), 'tree' => is_array( $next['tree'] ?? null ) ? $next['tree'] : $was['tree'] );
		$name = function ( $title ) { return 'la ventana «' . self::clip( (string) $title ) . '»'; };
		if ( 'popup' === (string) get_post_meta( $id, '_elementor_template_type', true ) ) {
			if ( ! $will['on'] ) {
				return array();
			}
			$then = is_array( $next['settings'] ?? null ) ? $next['settings'] : $set( $id );
			return array( array( 'id' => $id, 'name' => $name( $post->post_title ), 'was_on' => $was['on'], 'had' => self::look( $set( $id ), $was['tree'], $when( $id ) ), 'now' => self::look( $then, $will['tree'], $when( $id ) ) ) );
		}
		if ( ( $was === $will && ! $all ) || ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 200, 'no_found_rows' => true, 'suppress_filters' => true, 'meta_key' => '_elementor_template_type', 'meta_value' => 'popup' ) ) as $popup ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( ! is_object( $popup ) || 'popup' !== (string) get_post_meta( (int) $popup->ID, '_elementor_template_type', true ) ) {
				continue;
			}
			$tree = self::stored( $popup->ID );
			$had           = self::look( $set( $popup->ID ), $tree, $when( $popup->ID ) );
			self::$instead = array( $id => $will );
			try {
				$has = self::look( $set( $popup->ID ), $tree, $when( $popup->ID ) );
			} finally {
				self::$instead = array();
			}
			$out[] = array( 'id' => (int) $popup->ID, 'name' => $name( $popup->post_title ) . ', que lleva esa plantilla,', 'was_on' => true, 'had' => $had, 'now' => $has );
		}
		return $out;
	}

	const SHUT = 'quedaría encendida sin cómo cerrarla en un celular (o en otro equipo donde sale), y puede tapar el sitio: déjale su botón para cerrar, o algo adentro que la cierre y que ahí no esté escondido. Sin eso sólo se admite una barra de aviso baja, arriba o abajo: un texto corto y un botón, con la letra en px.';
	/** Cómo se arregla, sólo para lo que lee el modelo: en la tarjeta de la persona no dice nada. */
	const HOW = ' (Su botón: digitalisimo-ia/site-templates, settings {"close_button": "yes"}.)';

	/** Ese motivo como lo lee el modelo: el arreglo va antes que el resto, porque el chat recorta los errores largos. */
	public static function told( $why ) {
		$at = strpos( $why, ' Sin eso sólo' );
		return false === $at ? $why . self::HOW : substr( $why, 0, $at ) . self::HOW . substr( $why, $at );
	}

	/** ¿Esa pieza la cierra? Un enlace o botón con la acción de cerrar, o un formulario que la cierra al enviarse. */
	private static function closes( array $el ) {
		$set = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		if ( 'close' === ( $set['popup_action'] ?? '' ) && in_array( 'popup', (array) ( $set['submit_actions'] ?? array() ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/%22action%22%3A%22(?:close|toggle)%22|"action":"popup_close"|popup(?:%3A|:)close/', (string) wp_json_encode( $set ) );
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

	/** Los ajustes de una ventana que no cambian cuánto tapa ni cuánto estorba (moverla de lugar, tampoco). */
	const HARMLESS = '/^(?:(?:vertical|horizontal|content)_position(?:_|$)|post_title|post_status|template|preview_|digitalisimo_tb_priority$|close_button|icon_size|close_automatically|entrance_|exit_|_?box_shadow|border_(?:radius|color)|background_(?!image)|a11y_navigation|overlay_background_)/';

	/** ¿Taparía o estorbaría más que con los ajustes de antes? Lo que no se sabe comparar, sí. */
	public static function is_bigger( array $now, array $next ) {
		// Su ancho y su alto, medidos en cada pantalla: achicarla no estorba aunque cambie de unidad o antes no dijera nada.
		$size = Digitalisimo_AI_Popup_Bar::shrinks( $now, $next );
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
			if ( $size && preg_match( '/^(?:width|height|height_type|padding|margin|border_width)(?:_(?:widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile))?$/', (string) $key ) ) {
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
