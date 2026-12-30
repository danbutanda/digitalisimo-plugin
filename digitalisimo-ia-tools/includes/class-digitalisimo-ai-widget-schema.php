<?php
defined( 'ABSPATH' ) || exit;

/**
 * El esquema de cualquier widget del constructor salido de sus controles reales, y la validación de unos ajustes contra
 * ellos (docs/ASSISTANT.md, «Cualquier widget»). Sin estado y sin escribir nada: trabaja sobre el arreglo de controles
 * que da `Widget_Base::get_controls()` (clave => control con `type`, `tab`, `section`, `label`, `options`, `default`,
 * `condition`, `fields`, `size_units`, `dynamic`, `global`…), así que se prueba con controles de mentira.
 *
 * - describe(): un control en pocas claves (`key`, `type`, `label`, `default`, `options`, `if`, `devices`, `units`,
 *   `min`/`max`, `dynamic`, `global`, `fields`, `value`).
 * - page(): el esquema por partes, con tope de bytes (BUDGET): índice de pestañas y secciones, los controles pedidos y
 *   desde dónde seguir.
 * - validate(): unos ajustes parciales contra los controles. Clave que no existe, valor fuera de las opciones, tipo o
 *   unidad equivocados: error que nombra lo válido. Nada se descarta en silencio.
 */
final class Digitalisimo_AI_Widget_Schema {
	/** Tope de lo que devuelve una parte del esquema (bytes de JSON): el historial recorta los resultados a 12 000. */
	const BUDGET      = 8500;
	/** Opciones que se listan de un control; las demás se cuentan (se ven todas pidiendo ese control). */
	const MAX_OPTIONS = 30;
	const MAX_ITEMS   = 200;
	const MAX_TEXT    = 60000;
	/** Controles que sólo ordenan o adornan el panel: no guardan nada. */
	const UI_TYPES    = array( 'section', 'tab', 'tabs', 'heading', 'divider', 'raw_html', 'button', 'alert', 'notice', 'deprecated_notice', 'media-preview' );
	/** Tipos de control propios que se guardan igual que uno del núcleo (medidos en un sitio con todo: 2026-12-27). */
	const TYPE_ALIASES = array(
		'nested-elements-repeater'        => 'repeater',
		'form-fields-repeater'            => 'repeater',
		'hover_animation_contact_buttons' => 'hover_animation',
		'animation_slides_content'        => 'animation',
		'animation_menu_dropdown'         => 'animation',
		'query'                           => 'select2',
		'template_query'                  => 'select2',
	);
	/** Dispositivos de los ajustes por dispositivo (sufijo de la clave). */
	const DEVICES     = array( 'widescreen', 'laptop', 'tablet_extra', 'tablet', 'mobile_extra', 'mobile' );
	const BAD_SCHEMES = array( 'javascript', 'vbscript', 'data', 'file' );
	/** Cómo se escribe el valor de cada tipo de control (lo que lee el modelo junto al esquema). */
	const SHAPES = array(
		'text'             => 'texto',
		'textarea'         => 'texto',
		'wysiwyg'          => 'texto con HTML simple',
		'code'             => 'texto (código)',
		'number'           => 'número',
		'select'           => 'una de options',
		'choose'           => 'una de options (o "" para ninguna)',
		'visual_choice'    => 'una de options',
		'switcher'         => 'true o false',
		'popover_toggle'   => 'true (abre sus ajustes) o false',
		'select2'          => 'una de options, o una lista si multiple',
		'color'            => '"#1a2b3c", rgba(…) o var(--…); un color del sitio va en __globals__',
		'url'              => '{"url": "https://…", "is_external": true|false, "nofollow": true|false} o sólo la dirección',
		'media'            => '{"id": número de la biblioteca} o {"url": "https://…"}',
		'gallery'          => 'lista de {"id": número} o {"url": …}',
		'icons'            => '{"value": "fas fa-star", "library": "fa-solid"}',
		'slider'           => '{"size": número, "unit": una de units} o sólo el número',
		'dimensions'       => '{"top","right","bottom","left": números, "unit": una de units, "isLinked": true|false} o un número para los cuatro',
		'gaps'             => '{"column": número, "row": número, "unit": una de units} o un número para los dos',
		'image_dimensions' => '{"width": número, "height": número}',
		'box_shadow'       => '{"horizontal","vertical","blur","spread": números, "color": color}',
		'text_shadow'      => '{"horizontal","vertical","blur": números, "color": color}',
		'repeater'         => 'la lista COMPLETA de elementos, cada uno con las claves de fields (lee los actuales antes de cambiarla)',
		'date_time'        => '"2027-01-31 18:00"',
		'font'             => 'nombre de la tipografía',
		'animation'        => 'nombre de la animación (fadeIn, fadeInUp, zoomIn…) o ""',
		'hover_animation'  => 'nombre de la animación (grow, shrink, pulse…) o ""',
		'exit_animation'   => 'nombre de la animación (fadeOut…) o ""',
		'hidden'           => 'texto',
		'icon'             => 'clase del ícono',
		'wp_widget'        => 'objeto con los campos del widget de WordPress (title…)',
	);

	/* ------------------------------------------------------------------ */
	/* Los controles.                                                       */
	/* ------------------------------------------------------------------ */

	/** Los controles de un widget, clave => control (sólo arreglos, con su `name`). */
	public static function controls( $widget ) {
		$out = array();
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_controls' ) ) {
			return $out;
		}
		foreach ( self::admin_controls( $widget ) as $name => $control ) {
			if ( is_array( $control ) ) {
				$key         = (string) ( $control['name'] ?? $name );
				$out[ $key ] = self::normal( array( 'name' => $key ) + $control );
			}
		}
		return self::with_devices( $out );
	}

	/**
	 * Los controles como los registra el editor. El Asistente y el MCP llegan por REST, donde `is_admin()` es falso, y hay
	 * widgets que sólo arman ahí la lista de sus opciones (las plantillas de un panel lateral): sin esto salía vacía y la
	 * herramienta decía «este sitio no tiene ninguna». Si ya estaban registrados en esta petición, se registran otra vez.
	 */
	private static function admin_controls( $widget ) {
		if ( ! function_exists( 'is_admin' ) || is_admin() ) {
			return (array) $widget->get_controls();
		}
		$had    = array_key_exists( 'current_screen', $GLOBALS );
		$screen = $GLOBALS['current_screen'] ?? null;
		$plugin = class_exists( '\\Elementor\\Plugin' ) ? \Elementor\Plugin::$instance : null;
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- se devuelve en cuanto se leen los controles.
		$GLOBALS['current_screen'] = new class() {
			public $id        = 'post';
			public $base      = 'post';
			public $action    = '';
			public $post_type = 'page';
			public $taxonomy  = '';
			public function in_admin( $admin = null ) {
				return empty( $admin ) || 'site' === $admin;
			}
			public function is_block_editor( $set = null ) {
				return false;
			}
		};
		try {
			if ( $plugin && isset( $plugin->controls_manager ) && method_exists( $plugin->controls_manager, 'delete_stack' ) && method_exists( $widget, 'get_unique_name' ) ) {
				$plugin->controls_manager->delete_stack( $widget );
			}
			return (array) $widget->get_controls();
		} finally {
			if ( $had ) {
				$GLOBALS['current_screen'] = $screen;
			} else {
				unset( $GLOBALS['current_screen'] );
			}
		}
		// phpcs:enable
	}

	/**
	 * Las variantes por dispositivo que el constructor no registra: con las pantallas adicionales encendidas (lo normal)
	 * deja un solo control con `is_responsive` y las variantes las crea el editor en JavaScript
	 * (Controls_Stack::add_responsive_control()). Aquí se agregan con su clave de siempre (`align_mobile`), para las
	 * pantallas activas del sitio; si no, un ajuste para celular se rechazaría como inexistente.
	 */
	private static function with_devices( array $controls ) {
		$screens = self::screens();
		$out     = array();
		foreach ( $controls as $key => $control ) {
			$out[ $key ] = $control;
			if ( empty( $control['is_responsive'] ) ) {
				continue;
			}
			$only = $control['responsive']['devices'] ?? null;
			foreach ( is_array( $only ) && $only ? array_intersect( $screens, $only ) : $screens as $device ) {
				$name = $key . '_' . $device;
				if ( isset( $controls[ $name ] ) ) {
					continue;
				}
				$one = array( 'name' => $name ) + $control;
				unset( $one['default'], $one['is_responsive'] );
				if ( array_key_exists( $device . '_default', $control ) ) {
					$one['default'] = $control[ $device . '_default' ];
				}
				$out[ $name ] = $one;
			}
		}
		return $out;
	}

	/** Las pantallas activas del sitio, sin la de escritorio, en el orden de DEVICES. */
	private static function screens() {
		static $known = null;
		if ( null !== $known ) {
			return $known;
		}
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$points = $plugin && isset( $plugin->breakpoints ) && is_object( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'get_active_breakpoints' ) ? array_keys( (array) $plugin->breakpoints->get_active_breakpoints() ) : array( 'tablet', 'mobile' );
		$known  = array_values( array_intersect( self::DEVICES, $points ) );
		return $known;
	}

	/** Un control con su tipo ya traducido (TYPE_ALIASES); el original queda en `own_type`. */
	public static function normal( array $control ) {
		$type = (string) ( $control['type'] ?? '' );
		if ( isset( self::TYPE_ALIASES[ $type ] ) ) {
			$control['own_type'] = $type;
			$control['type']     = self::TYPE_ALIASES[ $type ];
		}
		return $control;
	}

	/** ¿Los controles dicen su pestaña? En el frente el núcleo la quita (Performance::should_optimize_controls()). */
	public static function complete( array $controls ) {
		foreach ( $controls as $control ) {
			if ( 'section' === ( $control['type'] ?? '' ) ) {
				return isset( $control['tab'] );
			}
		}
		return false;
	}

	public static function is_ui( array $control ) {
		return in_array( (string) ( $control['type'] ?? '' ), self::UI_TYPES, true );
	}

	/** El control base y el dispositivo de una clave por dispositivo (`align_mobile` → [`align`, `mobile`]), o null. */
	public static function device_of( $key, array $controls ) {
		foreach ( self::DEVICES as $device ) {
			$tail = '_' . $device;
			if ( strlen( $key ) > strlen( $tail ) && substr( $key, - strlen( $tail ) ) === $tail ) {
				$base = substr( $key, 0, - strlen( $tail ) );
				if ( isset( $controls[ $base ] ) ) {
					return array( $base, $device );
				}
			}
		}
		return null;
	}

	/** Los dispositivos en los que un control tiene variante (las claves `clave_tablet`, `clave_mobile`… que existen). */
	public static function devices( $key, array $controls ) {
		$out = array();
		foreach ( self::DEVICES as $device ) {
			if ( isset( $controls[ $key . '_' . $device ] ) ) {
				$out[] = $device;
			}
		}
		return $out;
	}

	/** Las opciones de un control: valor => etiqueta (también las de `groups` y las de choose, que traen `title`). */
	public static function options( array $control ) {
		$out = array();
		$add = function ( $options ) use ( &$out ) {
			foreach ( (array) $options as $value => $label ) {
				$out[ (string) $value ] = is_array( $label ) ? (string) ( $label['title'] ?? ( $label['label'] ?? $value ) ) : (string) $label;
			}
		};
		if ( isset( $control['options'] ) && is_array( $control['options'] ) ) {
			$add( $control['options'] );
		}
		foreach ( (array) ( $control['groups'] ?? array() ) as $group ) {
			if ( is_array( $group ) && is_array( $group['options'] ?? null ) ) {
				$add( $group['options'] );
			}
		}
		return $out;
	}

	/** Las unidades que admite un control de tamaño (`px` si no dice). */
	public static function units( array $control ) {
		$units = array_values( array_filter( array_map( 'strval', (array) ( $control['size_units'] ?? array() ) ), 'strlen' ) );
		return $units ? $units : array( 'px' );
	}

	/** ¿Admite un dato dinámico? Sus categorías (`text`, `url`, `image`…) o una lista vacía. */
	public static function dynamic( array $control ) {
		$dyn = $control['dynamic'] ?? null;
		if ( ! is_array( $dyn ) || empty( $dyn['active'] ) ) {
			return array();
		}
		$cats = array_values( array_filter( array_map( 'strval', (array) ( $dyn['categories'] ?? array() ) ), 'strlen' ) );
		return $cats ? $cats : array( 'text' );
	}

	/** ¿Admite un color o una tipografía global del sitio? `color`, `typography` o ''. */
	public static function global_kind( array $control ) {
		$type = (string) ( $control['type'] ?? '' );
		if ( is_array( $control['global'] ?? null ) && false === ( $control['global']['active'] ?? true ) ) {
			return '';
		}
		if ( 'color' === $type ) {
			return 'color';
		}
		if ( 'popover_toggle' === $type && 'typography' === (string) ( $control['groupType'] ?? '' ) ) {
			return 'typography';
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Describir.                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Un control en pocas claves, para el modelo.
	 *
	 * @param array      $all    Todos los controles del widget (para los dispositivos).
	 * @param array|null $values Los ajustes actuales del elemento (entonces sale `value` si lo tiene puesto).
	 * @param bool       $full   Todas las opciones (si no, hasta MAX_OPTIONS y cuántas faltan).
	 */
	public static function describe( array $control, array $all = array(), $values = null, $full = false ) {
		$key  = (string) ( $control['name'] ?? '' );
		$type = (string) ( $control['type'] ?? '' );
		$out  = array( 'key' => $key, 'type' => $type );
		$text = self::text( $control['label'] ?? '' );
		if ( '' !== $text ) {
			$out['label'] = $text;
		}
		if ( array_key_exists( 'default', $control ) && '' !== $control['default'] && array() !== $control['default'] && null !== $control['default'] && 'repeater' !== $type ) {
			$out['default'] = self::brief( $control['default'] );
		}
		$options = self::options( $control );
		if ( $options ) {
			$shown = $full ? $options : array_slice( $options, 0, self::MAX_OPTIONS, true );
			$list  = array();
			foreach ( $shown as $value => $label ) {
				$label          = self::text( $label );
				$list[ $value ] = '' === $label || $label === (string) $value ? '' : self::cut( $label, 40 );
			}
			// Si ninguna etiqueta dice algo más que su valor, basta la lista de valores.
			$out['options'] = array_filter( $list, 'strlen' ) ? $list : array_map( 'strval', array_keys( $list ) );
			if ( count( $options ) > count( $shown ) ) {
				$out['more_options'] = count( $options ) - count( $shown );
			}
		}
		if ( ! empty( $control['multiple'] ) ) {
			$out['multiple'] = true;
		}
		if ( in_array( $type, array( 'slider', 'dimensions', 'gaps' ), true ) ) {
			$out['units'] = self::units( $control );
		}
		foreach ( array( 'min', 'max' ) as $limit ) {
			if ( isset( $control[ $limit ] ) && is_numeric( $control[ $limit ] ) ) {
				$out[ $limit ] = $control[ $limit ] + 0;
			}
		}
		if ( ! empty( $control['condition'] ) && is_array( $control['condition'] ) ) {
			$out['if'] = self::brief( $control['condition'] );
		} elseif ( ! empty( $control['conditions'] ) ) {
			$out['if'] = 'condición compuesta';
		}
		$devices = self::devices( $key, $all );
		if ( $devices ) {
			$out['devices'] = $devices;
		}
		$dynamic = self::dynamic( $control );
		if ( $dynamic ) {
			$out['dynamic'] = $dynamic;
		}
		$global = self::global_kind( $control );
		if ( '' !== $global ) {
			$out['global'] = $global;
		}
		if ( 'repeater' === $type ) {
			$fields = array();
			$all_fields = self::fields( $control );
			foreach ( self::rows( $all_fields ) as $field ) {
				if ( '_id' !== ( $field['name'] ?? '' ) ) {
					$fields[] = self::describe( $field, $all_fields, null, $full );
				}
			}
			$out['fields'] = $fields;
			if ( is_array( $control['default'] ?? null ) && $control['default'] ) {
				$out['default_items'] = count( $control['default'] );
			}
		}
		if ( is_array( $values ) ) {
			if ( array_key_exists( $key, $values ) ) {
				$out['value'] = self::is_secret( $key ) && '' !== $values[ $key ] ? Digitalisimo_AI_Assistant_Tools::MASK : self::brief( self::without_people( $key, $values[ $key ] ), 'repeater' === $type ? 4000 : 600 );
			}
			foreach ( $devices as $device ) {
				if ( array_key_exists( $key . '_' . $device, $values ) && ! self::is_secret( $key ) ) {
					$out['value_by_device'][ $device ] = self::brief( $values[ $key . '_' . $device ], 200 );
				}
			}
			if ( isset( $values['__globals__'][ $key ] ) && '' !== $values['__globals__'][ $key ] ) {
				$out['value_global'] = (string) $values['__globals__'][ $key ];
			}
			if ( isset( $values['__dynamic__'][ $key ] ) && '' !== $values['__dynamic__'][ $key ] ) {
				$out['value_dynamic'] = self::cut( (string) $values['__dynamic__'][ $key ], 200 );
			}
		}
		return $out;
	}

	/** Los campos de un repetidor: clave => control. */
	public static function fields( array $control ) {
		$out = array();
		foreach ( (array) ( $control['fields'] ?? array() ) as $name => $field ) {
			if ( is_array( $field ) ) {
				$key         = (string) ( $field['name'] ?? $name );
				$out[ $key ] = self::normal( array( 'name' => $key ) + $field );
			}
		}
		return self::with_devices( $out );
	}

	/** Las pestañas y secciones de un widget, en su orden: pestaña => [ sección => { label, controls, if } ]. */
	public static function index( array $controls ) {
		$out = array();
		foreach ( $controls as $key => $control ) {
			if ( 'section' !== ( $control['type'] ?? '' ) ) {
				continue;
			}
			$tab                 = (string) ( $control['tab'] ?? 'content' );
			$out[ $tab ][ $key ] = array( 'label' => self::text( $control['label'] ?? $key ), 'controls' => 0 );
			if ( ! empty( $control['condition'] ) || ! empty( $control['conditions'] ) ) {
				$out[ $tab ][ $key ]['if'] = ! empty( $control['condition'] ) && is_array( $control['condition'] ) ? self::brief( $control['condition'] ) : 'condición compuesta';
			}
		}
		foreach ( self::rows( $controls ) as $control ) {
			$tab     = (string) ( $control['tab'] ?? 'content' );
			$section = (string) ( $control['section'] ?? '' );
			// Un ajuste suelto, sin sección (el formulario de un widget de WordPress): su pestaña existe igual.
			if ( ! isset( $out[ $tab ][ $section ] ) ) {
				$out[ $tab ][ $section ] = array( 'label' => 'Sin sección', 'controls' => 0 );
			}
			++$out[ $tab ][ $section ]['controls'];
		}
		// Contenido primero, como en el panel.
		if ( isset( $out['content'] ) ) {
			$out = array( 'content' => $out['content'] ) + $out;
		}
		return $out;
	}

	/**
	 * Los controles que guardan algo, en su orden: sin los de adorno ni las variantes por dispositivo (van como `devices`
	 * de su control base).
	 */
	public static function rows( array $controls ) {
		$out = array();
		foreach ( $controls as $key => $control ) {
			if ( self::is_ui( $control ) || null !== self::device_of( (string) $key, $controls ) ) {
				continue;
			}
			$out[ $key ] = $control;
		}
		return $out;
	}

	/**
	 * Una parte del esquema, con tope.
	 *
	 * @param array $want `tab`, `section`, `control` (uno solo, con todas sus opciones) y `desde` (posición).
	 * @return array|WP_Error `secciones` (sólo en la primera parte sin filtro), `controles`, `sigue_desde`, `formas`.
	 */
	public static function page( array $controls, array $want = array(), $values = null, $budget = self::BUDGET ) {
		$index   = self::index( $controls );
		$rows    = self::rows( $controls );
		$tab     = (string) ( $want['tab'] ?? '' );
		$section = (string) ( $want['section'] ?? '' );
		$one     = (string) ( $want['control'] ?? '' );
		$from    = max( 0, (int) ( $want['desde'] ?? 0 ) );
		$out     = array();
		if ( '' !== $one ) {
			$base = self::device_of( $one, $controls );
			$one  = $base ? $base[0] : $one;
			if ( ! isset( $rows[ $one ] ) ) {
				return new WP_Error( 'unknown_control', 'Ese widget no tiene el ajuste «' . self::cut( $one, 60 ) . '».' . self::suggest( $one, array_keys( $rows ) ) );
			}
			$row = self::describe( $rows[ $one ], $controls, $values, true );
			return array( 'controles' => array( $row ), 'formas' => self::shapes( array( $row ) ) );
		}
		if ( '' !== $tab && ! isset( $index[ $tab ] ) ) {
			return new WP_Error( 'unknown_tab', 'Ese widget no tiene la pestaña «' . self::cut( $tab, 40 ) . '»: tiene ' . implode( ', ', array_keys( $index ) ) . '.' );
		}
		if ( '' !== $section ) {
			$found = false;
			foreach ( $index as $sections ) {
				$found = $found || isset( $sections[ $section ] );
			}
			if ( ! $found ) {
				$all = array();
				foreach ( $index as $sections ) {
					$all = array_merge( $all, array_keys( $sections ) );
				}
				return new WP_Error( 'unknown_section', 'Ese widget no tiene la sección «' . self::cut( $section, 60 ) . '».' . self::suggest( $section, $all ) );
			}
		}
		// Sin filtro: el índice de todo y los ajustes de contenido (lo que casi siempre se pide); lo demás, por pestaña.
		$plain = '' === $tab && '' === $section;
		if ( $plain && 0 === $from ) {
			$out['secciones'] = $index;
		}
		$tab  = $plain ? ( isset( $index['content'] ) ? 'content' : (string) key( $index ) ) : $tab;
		$list = array();
		foreach ( $rows as $key => $control ) {
			if ( '' !== $section ? (string) ( $control['section'] ?? '' ) !== $section : (string) ( $control['tab'] ?? 'content' ) !== $tab ) {
				continue;
			}
			$list[] = $control;
		}
		$used  = strlen( (string) wp_json_encode( $out ) );
		$shown = array();
		$last  = '';
		$next  = null;
		foreach ( $list as $i => $control ) {
			if ( $i < $from ) {
				continue;
			}
			$row = self::describe( $control, $controls, $values );
			$sec = (string) ( $control['section'] ?? '' );
			if ( $sec !== $last ) {
				$row  = array( 'section' => $sec ) + $row;
				$last = $sec;
			}
			$size = strlen( (string) wp_json_encode( $row ) ) + 1;
			if ( $shown && $used + $size > $budget ) {
				$next = $i;
				break;
			}
			if ( $size > $budget ) {
				// Un solo control que no cabe (un repetidor con muchos campos): sus campos van resumidos.
				$row = self::slim( $row, $budget );
			}
			$shown[] = $row;
			$used   += $size;
		}
		$out['controles'] = $shown;
		if ( null !== $next ) {
			$out['sigue_desde'] = $next;
			$out['nota']        = 'Hay más ajustes: pide lo mismo con desde ' . $next . '.';
		} elseif ( $plain ) {
			$others = array_values( array_diff( array_keys( $index ), array( $tab ) ) );
			if ( $others ) {
				$out['nota'] = 'Éstos son los de la pestaña ' . $tab . '. Los de ' . implode( ' y ', $others ) . ', con tab o con section.';
			}
		}
		$out['formas'] = self::shapes( $shown );
		return $out;
	}

	/** Cómo se escribe el valor de los tipos que aparecen en esas filas. */
	public static function shapes( array $rows ) {
		$out  = array();
		$walk = function ( array $list ) use ( &$walk, &$out ) {
			foreach ( $list as $row ) {
				$type = (string) ( $row['type'] ?? '' );
				if ( isset( self::SHAPES[ $type ] ) && ! in_array( $type, array( 'text', 'textarea', 'number', 'hidden' ), true ) ) {
					$out[ $type ] = self::SHAPES[ $type ];
				}
				if ( ! empty( $row['devices'] ) ) {
					$out['devices'] = 'en otro dispositivo, la misma clave con sufijo: clave_tablet, clave_mobile';
				}
				if ( ! empty( $row['global'] ) ) {
					$out['global'] = '"__globals__": {"clave": "globals/colors?id=primary"} (o globals/typography?id=…) usa un color o tipografía del sitio';
				}
				if ( ! empty( $row['dynamic'] ) ) {
					$out['dynamic'] = '"__dynamic__": {"clave": {"name": etiqueta, "settings": {}}} usa un dato del sitio (list con what dynamic_tags)';
				}
				if ( ! empty( $row['if'] ) ) {
					$out['if'] = 'el ajuste sólo cuenta si esos otros ajustes valen eso («clave!» es distinto de)';
				}
				if ( ! empty( $row['fields'] ) ) {
					$walk( $row['fields'] );
				}
			}
		};
		$walk( $rows );
		return $out;
	}

	/** Un control demasiado grande para una parte: sus campos, sólo con clave, tipo y etiqueta. */
	private static function slim( array $row, $budget ) {
		if ( ! empty( $row['fields'] ) ) {
			$row['fields'] = array_map(
				function ( $f ) {
					return array_intersect_key( $f, array( 'key' => 1, 'type' => 1, 'label' => 1 ) );
				},
				$row['fields']
			);
			$row['nota']   = 'Campos resumidos por tamaño: pide este ajuste con control para verlos completos.';
		}
		if ( isset( $row['value'] ) && strlen( (string) wp_json_encode( $row ) ) > $budget ) {
			$row['value'] = self::brief( $row['value'], 1500 );
		}
		if ( isset( $row['options'] ) && strlen( (string) wp_json_encode( $row ) ) > $budget ) {
			$row['more_options'] = count( $row['options'] ) - 10 + (int) ( $row['more_options'] ?? 0 );
			$row['options']      = array_slice( $row['options'], 0, 10, true );
		}
		return $row;
	}

	/* ------------------------------------------------------------------ */
	/* Validar.                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Unos ajustes parciales contra los controles de un widget.
	 *
	 * @param array $settings Lo que se pide: clave => valor (null quita la clave); `__globals__` y `__dynamic__`, por clave.
	 * @param array $current  Los ajustes actuales del elemento.
	 * @return array{settings: array, errors: string[], changed: string[], unknown: string[], freed: string[]} Los ajustes
	 *               que quedarían (los actuales con lo pedido encima), los errores, las claves que cambian, los tipos de
	 *               control que no se conocen (se guardan tal cual) y las claves que dejan de seguir un color del sitio o
	 *               un dato automático porque ahora llevan valor propio.
	 */
	public static function validate( array $settings, array $controls, array $current = array() ) {
		$out     = $current;
		$errors  = array();
		$changed = array();
		$unknown = array();
		$freed   = array();
		$keys    = array_keys( array_filter( $controls, function ( $c ) { return ! self::is_ui( $c ); } ) );
		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if ( '__globals__' === $key || '__dynamic__' === $key ) {
				$done = '__globals__' === $key ? self::globals( $value, $controls, (array) ( $out[ $key ] ?? array() ) ) : self::dynamics( $value, $controls, (array) ( $out[ $key ] ?? array() ) );
				if ( is_string( $done ) ) {
					$errors[] = $done;
					continue;
				}
				if ( $done['value'] !== ( $out[ $key ] ?? array() ) ) {
					$changed[] = $key;
				}
				if ( $done['value'] ) {
					$out[ $key ] = $done['value'];
				} else {
					unset( $out[ $key ] );
				}
				continue;
			}
			$control = $controls[ $key ] ?? null;
			if ( ! is_array( $control ) ) {
				$errors[] = 'El ajuste «' . self::cut( $key, 60 ) . '» no existe en este widget.' . self::suggest( $key, $keys );
				continue;
			}
			if ( self::is_ui( $control ) ) {
				$errors[] = '«' . $key . '» es ' . ( 'section' === $control['type'] ? 'una sección del panel' : 'un adorno del panel' ) . ', no un ajuste: no guarda nada.';
				continue;
			}
			if ( null === $value ) {
				if ( array_key_exists( $key, $out ) ) {
					unset( $out[ $key ] );
					$changed[] = $key;
				}
				continue;
			}
			$done = self::value( $control, $value, $out[ $key ] ?? null, $key );
			if ( is_string( $done ) ) {
				$errors[] = $done;
				continue;
			}
			if ( ! empty( $done['unknown'] ) ) {
				$unknown[ (string) ( $control['type'] ?? '' ) ] = true;
			}
			if ( ! array_key_exists( $key, $out ) || wp_json_encode( $out[ $key ] ) !== wp_json_encode( $done['value'] ) ) {
				$changed[] = $key;
			}
			$out[ $key ] = $done['value'];
			// Un color o una tipografía del sitio, o un dato automático, mandan sobre el valor propio: si se quedan, el
			// cambio se guarda y no se ve. Se sueltan, salvo que el mismo cambio los pida.
			foreach ( array( '__globals__', '__dynamic__' ) as $map ) {
				if ( isset( $out[ $map ] ) && is_array( $out[ $map ] ) && ! empty( $out[ $map ][ $key ] ) && empty( $settings[ $map ][ $key ] ) ) {
					unset( $out[ $map ][ $key ] );
					if ( ! $out[ $map ] ) {
						unset( $out[ $map ] );
					}
					$changed[] = $map;
					$freed[]   = $key;
				}
			}
		}
		return array( 'settings' => $out, 'errors' => $errors, 'changed' => array_values( array_unique( $changed ) ), 'unknown' => array_keys( $unknown ), 'freed' => $freed );
	}

	/**
	 * El valor de un control, comprobado y en la forma en que el constructor lo guarda.
	 *
	 * @return array{value: mixed, unknown?: bool}|string El valor, o el error en llano.
	 */
	public static function value( array $control, $value, $old = null, $path = '' ) {
		$type = (string) ( $control['type'] ?? '' );
		$path = '' !== $path ? $path : (string) ( $control['name'] ?? '' );
		$bad  = function ( $why ) use ( $path, $type ) {
			return '«' . $path . '» (' . $type . '): ' . $why;
		};
		switch ( $type ) {
			case 'text':
			case 'textarea':
			case 'wysiwyg':
			case 'code':
			case 'hidden':
			case 'font':
			case 'date_time':
			case 'icon':
			case 'animation':
			case 'hover_animation':
			case 'exit_animation':
				if ( is_bool( $value ) || ! is_scalar( $value ) ) {
					return $bad( 'va un texto.' );
				}
				if ( strlen( (string) $value ) > self::MAX_TEXT ) {
					return $bad( 'el texto es demasiado largo.' );
				}
				return array( 'value' => (string) $value );
			case 'number':
				if ( '' === $value ) {
					return array( 'value' => '' );
				}
				if ( is_bool( $value ) || ! is_numeric( $value ) ) {
					return $bad( 'va un número.' );
				}
				$n = $value + 0;
				if ( isset( $control['min'] ) && is_numeric( $control['min'] ) && $n < $control['min'] ) {
					return $bad( 'el mínimo es ' . $control['min'] . '.' );
				}
				if ( isset( $control['max'] ) && is_numeric( $control['max'] ) && $n > $control['max'] ) {
					return $bad( 'el máximo es ' . $control['max'] . '.' );
				}
				return array( 'value' => $n );
			case 'select':
			case 'choose':
			case 'visual_choice':
				if ( is_bool( $value ) || ! is_scalar( $value ) ) {
					return $bad( 'va una de sus opciones.' . self::options_hint( $control ) );
				}
				$options = self::options( $control );
				$value   = (string) $value;
				if ( $options && ! isset( $options[ $value ] ) && ! ( '' === $value && 'select' !== $type ) && ! ( '' === $value && '' === (string) ( $control['default'] ?? '' ) ) ) {
					// La persona dice la etiqueta («Izquierda») y no el valor (`left`): si sólo una coincide, es ésa.
					$hits = array_keys( array_filter( $options, function ( $label ) use ( $value ) { return self::norm( $label ) === self::norm( $value ); } ) );
					if ( 1 !== count( $hits ) ) {
						return $bad( '«' . self::cut( $value, 40 ) . '» no es una de sus opciones.' . self::options_hint( $control ) );
					}
					$value = (string) $hits[0];
				}
				return array( 'value' => $value );
			case 'switcher':
			case 'popover_toggle':
				$on = (string) ( $control['return_value'] ?? 'yes' );
				if ( is_bool( $value ) ) {
					return array( 'value' => $value ? $on : '' );
				}
				if ( is_scalar( $value ) && in_array( strtolower( (string) $value ), array( $on, 'yes', 'on', 'true', '1', 'sí', 'si' ), true ) ) {
					return array( 'value' => $on );
				}
				if ( is_scalar( $value ) && in_array( strtolower( (string) $value ), array( '', 'no', 'off', 'false', '0' ), true ) ) {
					return array( 'value' => '' );
				}
				return $bad( 'va true o false.' );
			case 'select2':
				$options = self::options( $control );
				$multi   = ! empty( $control['multiple'] );
				$list    = is_array( $value ) ? array_values( $value ) : array( $value );
				if ( ! $multi && 1 !== count( $list ) ) {
					return $bad( 'va una sola opción.' . self::options_hint( $control ) );
				}
				foreach ( $list as $i => $item ) {
					if ( is_bool( $item ) || ! is_scalar( $item ) ) {
						return $bad( 'va ' . ( $multi ? 'una lista de opciones' : 'una opción' ) . '.' . self::options_hint( $control ) );
					}
					if ( $options && '' !== (string) $item && ! isset( $options[ (string) $item ] ) ) {
						return $bad( '«' . self::cut( (string) $item, 40 ) . '» no es una de sus opciones.' . self::options_hint( $control ) );
					}
					$list[ $i ] = (string) $item;
				}
				return array( 'value' => $multi ? $list : $list[0] );
			case 'color':
				if ( ! is_string( $value ) || ( '' !== $value && ! self::is_color( $value ) ) ) {
					return $bad( 'va un color como #1a2b3c, rgba(0,0,0,0.5) o var(--nombre); un color del sitio va en __globals__.' );
				}
				return array( 'value' => trim( $value ) );
			case 'url':
				$base = is_array( $old ) ? $old : array( 'url' => '', 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' );
				$in   = is_array( $value ) ? $value : array( 'url' => $value );
				if ( ! is_scalar( $in['url'] ?? '' ) || is_bool( $in['url'] ?? '' ) || array_diff( array_keys( $in ), array( 'url', 'is_external', 'nofollow', 'custom_attributes' ) ) ) {
					return $bad( 'va ' . self::SHAPES['url'] . '.' );
				}
				$url = self::safe_url( (string) ( $in['url'] ?? ( $base['url'] ?? '' ) ) );
				if ( null === $url ) {
					return $bad( 'esa dirección no se admite (nada de javascript:, data: ni archivos).' );
				}
				$base['url'] = $url;
				foreach ( array( 'is_external', 'nofollow' ) as $flag ) {
					if ( array_key_exists( $flag, $in ) ) {
						$base[ $flag ] = ( true === $in[ $flag ] || in_array( $in[ $flag ], array( 'on', 'yes', 'true', 1, '1' ), true ) ) ? 'on' : '';
					}
				}
				if ( array_key_exists( 'custom_attributes', $in ) ) {
					if ( ! is_string( $in['custom_attributes'] ) || preg_match( '/(^|[,\s])on[a-z]+\s*\|/i', $in['custom_attributes'] ) ) {
						return $bad( 'custom_attributes va como "clave|valor" y sin eventos (onclick…).' );
					}
					$base['custom_attributes'] = $in['custom_attributes'];
				}
				return array( 'value' => $base );
			case 'media':
				$media = self::media( $value );
				return is_string( $media ) ? $bad( $media ) : array( 'value' => $media + ( is_array( $old ) ? array_diff_key( $old, array( 'id' => 1, 'url' => 1 ) ) : array() ) );
			case 'gallery':
				if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
					return $bad( 'va una ' . self::SHAPES['gallery'] . '.' );
				}
				$list = array();
				foreach ( $value as $item ) {
					$media = self::media( $item );
					if ( is_string( $media ) ) {
						return $bad( $media );
					}
					$list[] = $media;
				}
				return array( 'value' => $list );
			case 'icons':
				if ( is_string( $value ) && '' !== $value ) {
					$libs  = array( 'fas' => 'fa-solid', 'far' => 'fa-regular', 'fab' => 'fa-brands', 'eicon' => 'eicons' );
					$first = strtok( $value, ' -' );
					if ( ! isset( $libs[ $first ] ) ) {
						return $bad( 'va ' . self::SHAPES['icons'] . '.' );
					}
					$value = array( 'value' => $value, 'library' => $libs[ $first ] );
				}
				if ( '' === $value || array() === $value ) {
					return array( 'value' => array( 'value' => '', 'library' => '' ) );
				}
				if ( ! is_array( $value ) || ! array_key_exists( 'value', $value ) || ! is_string( $value['library'] ?? null ) || array_diff( array_keys( $value ), array( 'value', 'library' ) ) ) {
					return $bad( 'va ' . self::SHAPES['icons'] . '.' );
				}
				if ( is_array( $value['value'] ) ) {
					$media = self::media( $value['value'] );
					if ( is_string( $media ) || 'svg' !== $value['library'] ) {
						return $bad( 'un ícono subido va como {"value": {"id": número}, "library": "svg"}.' );
					}
					return array( 'value' => array( 'value' => $media, 'library' => 'svg' ) );
				}
				if ( ! is_string( $value['value'] ) || ! preg_match( '/^[A-Za-z0-9 _\-]{0,120}$/', $value['value'] ) || ! preg_match( '/^[A-Za-z0-9_\-]{0,60}$/', $value['library'] ) ) {
					return $bad( 'va ' . self::SHAPES['icons'] . '.' );
				}
				return array( 'value' => array( 'value' => $value['value'], 'library' => $value['library'] ) );
			case 'slider':
				$units = self::units( $control );
				$base  = is_array( $old ) ? $old : ( is_array( $control['default'] ?? null ) ? $control['default'] : array() );
				$in    = is_array( $value ) ? $value : array( 'size' => $value );
				if ( array_diff( array_keys( $in ), array( 'size', 'unit', 'sizes' ) ) || ( isset( $in['size'] ) && '' !== $in['size'] && ( is_bool( $in['size'] ) || ! is_numeric( $in['size'] ) ) ) ) {
					return $bad( 'va ' . self::SHAPES['slider'] . ' (units: ' . implode( ', ', $units ) . ').' );
				}
				$unit = (string) ( $in['unit'] ?? ( $base['unit'] ?? $units[0] ) );
				if ( ! in_array( $unit, $units, true ) ) {
					if ( isset( $in['unit'] ) ) {
						return $bad( 'la unidad «' . self::cut( $unit, 12 ) . '» no se admite: usa ' . implode( ', ', $units ) . '.' );
					}
					$unit = $units[0];
				}
				$size = array_key_exists( 'size', $in ) ? $in['size'] : ( $base['size'] ?? '' );
				$err  = self::in_range( $control, $unit, $size );
				if ( '' !== $err ) {
					return $bad( $err );
				}
				return array( 'value' => array( 'unit' => $unit, 'size' => '' === $size ? '' : $size + 0, 'sizes' => is_array( $in['sizes'] ?? null ) ? $in['sizes'] : ( is_array( $base['sizes'] ?? null ) ? $base['sizes'] : array() ) ) );
			case 'dimensions':
			case 'gaps':
				$sides = 'gaps' === $type ? array( 'column', 'row' ) : array( 'top', 'right', 'bottom', 'left' );
				$units = self::units( $control );
				$base  = is_array( $old ) ? $old : ( is_array( $control['default'] ?? null ) ? $control['default'] : array() );
				if ( ! is_array( $value ) ) {
					if ( is_bool( $value ) || ! is_numeric( $value ) ) {
						return $bad( 'va ' . self::SHAPES[ $type ] . '.' );
					}
					$value = array_fill_keys( $sides, $value ) + array( 'isLinked' => true );
				}
				if ( array_diff( array_keys( $value ), array_merge( $sides, array( 'unit', 'isLinked' ) ) ) ) {
					return $bad( 'va ' . self::SHAPES[ $type ] . '.' );
				}
				$unit = (string) ( $value['unit'] ?? ( $base['unit'] ?? $units[0] ) );
				if ( ! in_array( $unit, $units, true ) ) {
					if ( isset( $value['unit'] ) ) {
						return $bad( 'la unidad «' . self::cut( $unit, 12 ) . '» no se admite: usa ' . implode( ', ', $units ) . '.' );
					}
					$unit = $units[0];
				}
				$out = array( 'unit' => $unit );
				foreach ( $sides as $side ) {
					$n = array_key_exists( $side, $value ) ? $value[ $side ] : ( $base[ $side ] ?? '' );
					if ( '' !== $n && ( is_bool( $n ) || ! is_numeric( $n ) ) ) {
						return $bad( $side . ' va como número.' );
					}
					$out[ $side ] = '' === $n ? '' : (string) ( $n + 0 );
				}
				$out['isLinked'] = array_key_exists( 'isLinked', $value ) ? (bool) $value['isLinked'] : ( 1 === count( array_unique( array_intersect_key( $out, array_flip( $sides ) ) ) ) );
				return array( 'value' => $out );
			case 'image_dimensions':
			case 'box_shadow':
			case 'text_shadow':
				$keys = array( 'image_dimensions' => array( 'width', 'height' ), 'box_shadow' => array( 'horizontal', 'vertical', 'blur', 'spread', 'color' ), 'text_shadow' => array( 'horizontal', 'vertical', 'blur', 'color' ) );
				$base = is_array( $old ) ? $old : ( is_array( $control['default'] ?? null ) ? $control['default'] : array() );
				if ( ! is_array( $value ) || array_diff( array_keys( $value ), $keys[ $type ] ) ) {
					return $bad( 'va ' . self::SHAPES[ $type ] . '.' );
				}
				foreach ( $value as $k => $v ) {
					if ( 'color' === $k ? ( ! is_string( $v ) || ( '' !== $v && ! self::is_color( $v ) ) ) : ( '' !== $v && ( is_bool( $v ) || ! is_numeric( $v ) ) ) ) {
						return $bad( $k . ' no vale: va ' . self::SHAPES[ $type ] . '.' );
					}
					$base[ $k ] = 'color' === $k || '' === $v ? $v : $v + 0;
				}
				return array( 'value' => $base );
			case 'repeater':
				if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
					return $bad( 'va ' . self::SHAPES['repeater'] . '.' );
				}
				if ( count( $value ) > self::MAX_ITEMS ) {
					return $bad( 'son demasiados elementos (máximo ' . self::MAX_ITEMS . ').' );
				}
				if ( ! $value && ! empty( $control['prevent_empty'] ) ) {
					return $bad( 'necesita al menos un elemento.' );
				}
				$fields = self::fields( $control );
				$names  = array_keys( array_filter( $fields, function ( $f ) { return ! self::is_ui( $f ); } ) );
				$old_by = array();
				foreach ( is_array( $old ) ? $old : array() as $item ) {
					if ( is_array( $item ) && isset( $item['_id'] ) ) {
						$old_by[ (string) $item['_id'] ] = $item;
					}
				}
				$list    = array();
				$seen    = array();
				$unknown = false;
				foreach ( $value as $i => $item ) {
					if ( ! is_array( $item ) ) {
						return $bad( 'cada elemento va como un objeto con las claves de fields.' );
					}
					$id   = isset( $item['_id'] ) && is_string( $item['_id'] ) && preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $item['_id'] ) && ! isset( $seen[ $item['_id'] ] ) ? $item['_id'] : substr( md5( $path . '|' . $i . '|' . wp_json_encode( $item ) . '|' . count( $seen ) ), 0, 7 );
					$seen[ $id ] = true;
					// Un elemento que ya existía conserva lo que no se menciona; uno nuevo sale con lo que trae.
					$row  = isset( $item['_id'], $old_by[ $item['_id'] ] ) ? $old_by[ $item['_id'] ] : array();
					unset( $item['_id'] );
					$done = self::validate( $item, $fields, $row );
					if ( $done['errors'] ) {
						return '«' . $path . '[' . $i . ']»: ' . preg_replace( '/no existe en este widget/u', 'no existe en los elementos de esta lista', $done['errors'][0] );
					}
					$unknown        = $unknown || (bool) $done['unknown'];
					$done           = $done['settings'];
					$done['_id']    = $id;
					$list[]         = $done;
				}
				return array( 'value' => $list ) + ( $unknown ? array( 'unknown' => true ) : array() );
			case 'wp_widget':
				if ( ! is_array( $value ) ) {
					return $bad( 'va ' . self::SHAPES['wp_widget'] . '.' );
				}
				foreach ( $value as $v ) {
					if ( null !== $v && ! is_scalar( $v ) ) {
						return $bad( 'cada campo va como texto, número o true/false.' );
					}
				}
				return array( 'value' => $value );
			case 'structure':
				return $bad( 'la estructura de columnas no se cambia por aquí.' );
		}
		// Un tipo de control propio de un complemento: se guarda tal cual (texto, número, lista u objeto de datos simples).
		if ( ! self::plain( $value ) ) {
			return $bad( 'va un dato simple (texto, número, lista u objeto).' );
		}
		return array( 'value' => $value, 'unknown' => true );
	}

	/** `__globals__`: clave => `globals/colors?id=…` o `globals/typography?id=…` ('' o null lo quita). */
	private static function globals( $value, array $controls, array $current ) {
		if ( ! is_array( $value ) ) {
			return '«__globals__» va como {"clave": "globals/colors?id=primary"}.';
		}
		foreach ( $value as $key => $ref ) {
			$key     = (string) $key;
			$control = $controls[ $key ] ?? null;
			$kind    = is_array( $control ) ? self::global_kind( $control ) : '';
			if ( '' === $kind ) {
				return '«__globals__.' . self::cut( $key, 60 ) . '»: ese ajuste ' . ( is_array( $control ) ? 'no admite un color ni una tipografía del sitio.' : 'no existe en este widget.' . self::suggest( $key, array_keys( array_filter( $controls, array( __CLASS__, 'global_kind' ) ) ) ) );
			}
			if ( null === $ref || '' === $ref ) {
				unset( $current[ $key ] );
				continue;
			}
			$want = 'color' === $kind ? 'colors' : 'typography';
			if ( ! is_string( $ref ) || ! preg_match( '#^globals/' . $want . '\?id=[A-Za-z0-9_\-]{1,60}$#', $ref ) ) {
				return '«__globals__.' . $key . '» va como "globals/' . $want . '?id=…" (el id del ' . ( 'color' === $kind ? 'color' : 'estilo de texto' ) . ' del sitio: primary, secondary, text, accent o uno propio).';
			}
			$current[ $key ] = $ref;
		}
		return array( 'value' => $current );
	}

	/** `__dynamic__`: clave => el texto de la etiqueta o {name, settings} ('' o null lo quita). */
	private static function dynamics( $value, array $controls, array $current ) {
		if ( ! is_array( $value ) ) {
			return '«__dynamic__» va como {"clave": {"name": "post-title", "settings": {}}}.';
		}
		foreach ( $value as $key => $tag ) {
			$key     = (string) $key;
			$control = $controls[ $key ] ?? null;
			$cats    = is_array( $control ) ? self::dynamic( $control ) : array();
			if ( ! $cats ) {
				return '«__dynamic__.' . self::cut( $key, 60 ) . '»: ese ajuste ' . ( is_array( $control ) ? 'no admite un dato dinámico.' : 'no existe en este widget.' );
			}
			if ( null === $tag || '' === $tag ) {
				unset( $current[ $key ] );
				continue;
			}
			$text = apply_filters( 'digitalisimo_ai_widget_dynamic_tag', null, $tag, $cats, $key );
			if ( is_wp_error( $text ) ) {
				return '«__dynamic__.' . $key . '»: ' . $text->get_error_message();
			}
			if ( ! is_string( $text ) ) {
				if ( ! is_string( $tag ) || ! preg_match( '/^\[elementor-tag id="[A-Za-z0-9]{1,20}" name="[A-Za-z0-9_\-]{1,80}" settings="[^"\]]*"\]$/', $tag ) ) {
					return '«__dynamic__.' . $key . '» va como {"name": etiqueta, "settings": {}} (las etiquetas, con list y what dynamic_tags).';
				}
				$text = $tag;
			}
			$current[ $key ] = $text;
		}
		return array( 'value' => $current );
	}

	/* ------------------------------------------------------------------ */
	/* Visibilidad, lo delicado y ayudas.                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Las claves de `$keys` que, con esos ajustes, su condición esconde (se guardan, pero no cuentan todavía): clave =>
	 * la condición. Usa la misma regla que el constructor (Digitalisimo_AI_Classic_Content::visible()).
	 */
	public static function hidden( array $keys, array $settings, array $controls ) {
		$out = array();
		if ( ! class_exists( 'Digitalisimo_AI_Classic_Content' ) ) {
			return $out;
		}
		foreach ( $keys as $key ) {
			$control = $controls[ $key ] ?? null;
			if ( ! is_array( $control ) || ( empty( $control['condition'] ) && empty( $control['conditions'] ) ) ) {
				continue;
			}
			if ( ! Digitalisimo_AI_Classic_Content::visible( $control, $settings, $controls ) ) {
				$out[ $key ] = ! empty( $control['condition'] ) && is_array( $control['condition'] ) ? self::brief( $control['condition'] ) : 'condición compuesta';
			}
		}
		return $out;
	}

	/**
	 * Lo delicado de unos ajustes que cambian (D-0072): `code` (código que se ejecuta en el sitio), `data` (a dónde se
	 * mandan datos: correos, webhooks, redirecciones) y `key` (una clave de un servicio). Clave del ajuste => clase.
	 */
	public static function sensitive( array $changed, array $settings, array $controls, $widget = '' ) {
		$out  = array();
		// Qué es código que corre lo decide un solo lugar para todas las herramientas (Content_Parts::runs()); aquí sólo se
		// agrega lo que corre por ir en ese ajuste: JavaScript suelto o un código corto.
		$runs = function ( $value ) use ( &$runs ) {
			foreach ( is_array( $value ) ? $value : array() as $k => $v ) {
				if ( ( is_string( $k ) && is_string( $v ) && '' !== $v && preg_match( self::RUNS_BY_KEY, $k ) ) || ( is_array( $v ) && $runs( $v ) ) ) {
					return true;
				}
			}
			return Digitalisimo_AI_Content_Parts::runs( $value );
		};
		foreach ( $changed as $key ) {
			if ( '__globals__' === $key || '__dynamic__' === $key || ! array_key_exists( $key, $settings ) ) {
				continue;
			}
			$type  = (string) ( $controls[ $key ]['type'] ?? '' );
			$value = $settings[ $key ];
			if ( '' === $value || array() === $value || null === $value ) {
				continue;
			}
			if ( preg_match( '/(api_?key|secret|token|passw|(^|_)(key|sdk)($|_))/i', $key ) ) {
				$out[ $key ] = 'key';
			} elseif ( ( 'code' === $type && in_array( strtolower( (string) ( $controls[ $key ]['language'] ?? '' ) ), array( 'javascript', 'js', 'php' ), true ) ) || 'shortcode' === (string) $widget || preg_match( self::RUNS_BY_KEY, $key ) || $runs( $value ) ) {
				$out[ $key ] = 'code';
			} elseif ( preg_match( '/(webhook|redirect|(^|_)e?mails?($|_)|(^|_)(to|cc|bcc)$|submit_actions)/i', $key ) ) {
				$out[ $key ] = 'data';
			}
		}
		return $out;
	}

	/** Los ajustes cuyo texto corre aunque no lleve etiquetas. */
	const RUNS_BY_KEY = '/(custom_js|script|shortcode)/i';

	/** A quién le llegan los datos de un formulario no se le dice completo al modelo (Digitalisimo_AI_Users::hide_emails()). */
	private static function without_people( $key, $value ) {
		return is_string( $value ) && preg_match( '/(^|_)(e?mails?|to|cc|bcc|recipients?)($|_)/i', (string) $key ) && class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( $value ) : $value;
	}

	public static function is_secret( $key ) {
		return (bool) preg_match( '/(api_?key|secret|token|passw|(^|_)(key|sdk)($|_))/i', (string) $key );
	}

	/** ¿Tiene forma de color? */
	public static function is_color( $value ) {
		$value = trim( (string) $value );
		return (bool) preg_match( '/^(#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8}|(rgb|hsl)a?\(\s*[0-9.,%\s\/a-z-]+\)|var\(\s*--[A-Za-z0-9_\-]+\s*(,[^)]*)?\)|transparent|currentcolor|inherit)$/i', $value );
	}

	/** La dirección limpia, o null si no se admite (javascript:, data:…, también disfrazada). */
	public static function safe_url( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$flat = strtolower( (string) preg_replace( '/[\s\x00-\x1f]+/', '', html_entity_decode( rawurldecode( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		foreach ( self::BAD_SCHEMES as $scheme ) {
			if ( 0 === strpos( $flat, $scheme . ':' ) ) {
				return null;
			}
		}
		$clean = function_exists( 'esc_url_raw' ) ? esc_url_raw( $raw ) : $raw;
		return '' === $clean ? null : $clean;
	}

	/** Una imagen: {id} de la biblioteca (se le pone su dirección) o {url}. Devuelve el valor o el error. */
	private static function media( $value ) {
		if ( is_string( $value ) ) {
			$value = array( 'url' => $value );
		} elseif ( is_int( $value ) ) {
			$value = array( 'id' => $value );
		}
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'id', 'url', 'alt', 'source', 'size' ) ) ) {
			return 'va ' . self::SHAPES['media'] . '.';
		}
		$id = isset( $value['id'] ) && is_numeric( $value['id'] ) ? (int) $value['id'] : 0;
		if ( $id > 0 ) {
			$url = function_exists( 'wp_get_attachment_url' ) ? wp_get_attachment_url( $id ) : '';
			if ( ! $url || 'attachment' !== get_post_type( $id ) ) {
				return 'no hay ningún archivo con el número ' . $id . ' en la biblioteca.';
			}
			return array( 'id' => $id, 'url' => (string) $url ) + array_intersect_key( $value, array( 'alt' => 1, 'source' => 1, 'size' => 1 ) );
		}
		if ( ! is_string( $value['url'] ?? null ) ) {
			return 'va ' . self::SHAPES['media'] . '.';
		}
		$url = self::safe_url( $value['url'] );
		if ( null === $url ) {
			return 'esa dirección de imagen no se admite.';
		}
		return array( 'id' => '', 'url' => $url ) + array_intersect_key( $value, array( 'alt' => 1, 'source' => 1, 'size' => 1 ) );
	}

	/** Un tamaño fuera del rango del control en esa unidad: el error ('' si cabe o no hay rango). */
	private static function in_range( array $control, $unit, $size ) {
		$range = $control['range'][ $unit ] ?? null;
		if ( '' === $size || ! is_array( $range ) ) {
			return '';
		}
		// El rango del constructor es el del deslizador, no un tope: sólo se rechaza lo absurdo (cien veces fuera).
		$max = isset( $range['max'] ) && is_numeric( $range['max'] ) ? abs( $range['max'] ) * 100 : null;
		return null !== $max && $max > 0 && abs( $size + 0 ) > $max ? 'ese tamaño está muy fuera de lo que admite (hasta ' . $range['max'] . ' ' . $unit . ' en su control).' : '';
	}

	/** Un dato simple (texto, número, lista u objeto de datos simples), sin objetos de PHP ni demasiada profundidad. */
	private static function plain( $value, $depth = 0 ) {
		if ( null === $value || is_scalar( $value ) ) {
			return true;
		}
		if ( ! is_array( $value ) || $depth > 6 || count( $value ) > 500 ) {
			return false;
		}
		foreach ( $value as $v ) {
			if ( ! self::plain( $v, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	private static function options_hint( array $control ) {
		$options = array_keys( self::options( $control ) );
		if ( ! $options ) {
			return '';
		}
		$shown = array_slice( $options, 0, 20 );
		return ' Opciones: ' . implode( ', ', array_map( function ( $o ) { return '' === (string) $o ? '""' : (string) $o; }, $shown ) ) . ( count( $options ) > 20 ? '… (' . count( $options ) . ' en total)' : '' ) . '.';
	}

	/** « ¿Quisiste decir a, b o c?» con las claves más parecidas. */
	public static function suggest( $key, array $keys ) {
		$key   = strtolower( (string) $key );
		$score = array();
		foreach ( $keys as $have ) {
			$have = (string) $have;
			$low  = strtolower( $have );
			if ( '' === $low || '__' === substr( $low, 0, 2 ) ) {
				continue;
			}
			$d = false !== strpos( $low, $key ) || false !== strpos( $key, $low ) ? 1 : levenshtein( substr( $key, 0, 60 ), substr( $low, 0, 60 ) );
			if ( $d <= max( 2, (int) ( strlen( $key ) / 3 ) ) ) {
				$score[ $have ] = $d;
			}
		}
		asort( $score );
		$near = array_slice( array_keys( $score ), 0, 5 );
		return $near ? ' Parecidos: ' . implode( ', ', $near ) . '.' : ' Pide su esquema (action get) para ver los que tiene.';
	}

	/** Un valor en corto para mostrarlo (los textos largos, recortados). */
	public static function brief( $value, $max = 300 ) {
		if ( is_string( $value ) ) {
			return self::cut( $value, $max );
		}
		if ( is_array( $value ) ) {
			$json = (string) wp_json_encode( $value );
			if ( strlen( $json ) <= $max ) {
				return $value;
			}
			return self::cut( $json, $max ) . ' (recortado)';
		}
		return $value;
	}

	private static function text( $value ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' ) ) );
	}

	private static function cut( $text, $max ) {
		return Digitalisimo_AI_Assistant_Tools::clip( (string) $text, $max );
	}

	private static function norm( $text ) {
		return class_exists( 'Digitalisimo_AI_Change_Tool' ) ? Digitalisimo_AI_Change_Tool::norm( $text ) : strtolower( trim( (string) $text ) );
	}
}
