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
		'global-style-repeater'           => 'repeater', // Los colores y las letras globales del sitio.
		'global-style-switcher'           => 'switcher',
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
		'url'              => '{"url": "https://…", "is_external": true|false, "nofollow": true|false, "custom_attributes": "clave|valor"} o sólo la dirección',
		'media'            => '{"id": número de la biblioteca} o {"url": "https://…"}',
		'gallery'          => 'lista de {"id": número} o {"url": …}',
		'icons'            => '{"value": "fas fa-star", "library": "fa-solid"}',
		'slider'           => '{"size": número, "unit": una de units} o sólo el número',
		'dimensions'       => '{"top","right","bottom","left": números, "unit": una de units, "isLinked": true|false} o un número para los cuatro',
		'gaps'             => '{"column": número, "row": número, "unit": una de units} o un número para los dos',
		'image_dimensions' => '{"width": número, "height": número}',
		'box_shadow'       => '{"horizontal","vertical","blur","spread": números, "color": color}',
		'text_shadow'      => '{"horizontal","vertical","blur": números, "color": color}',
		'repeater'         => 'la lista COMPLETA de elementos, en su orden, cada uno con las claves de fields y el _id que ya tiene (action get con control los da en elementos). De uno con _id basta mandar lo que cambia: {"_id": "a1b2c3"} lo deja igual. Uno sin _id es nuevo; el que falte, se quita',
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
		$all = self::admin_controls( $widget );
		self::free_skins( $widget );
		foreach ( $all as $name => $control ) {
			if ( is_array( $control ) ) {
				$key         = (string) ( $control['name'] ?? $name );
				$out[ $key ] = self::normal( array( 'name' => $key ) + $control );
			}
		}
		return self::with_devices( $out );
	}

	/**
	 * Leer los controles deja las pieles de ese tipo (una sola por tipo, para toda la petición) atadas a la instancia que se leyó, que
	 * no tiene datos: guardar después una página con ese widget revienta si la piel le pide un ajuste. Se atan a una vacía, con datos.
	 */
	public static function free_skins( $widget ) {
		$plugin = class_exists( '\\Elementor\\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$skins  = $plugin && isset( $plugin->elements_manager ) && method_exists( $widget, 'get_skins' ) && method_exists( $plugin->elements_manager, 'create_element_instance' ) ? $widget->get_skins() : array();
		if ( ! $skins || ! is_array( $skins ) ) {
			return;
		}
		$blank = $plugin->elements_manager->create_element_instance( array( 'id' => '0', 'elType' => 'widget', 'widgetType' => (string) $widget->get_name(), 'settings' => array(), 'elements' => array() ) );
		foreach ( $blank ? $skins : array() as $skin ) {
			if ( is_object( $skin ) && method_exists( $skin, 'set_parent' ) ) {
				$skin->set_parent( $blank );
			}
		}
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
				unset( $one['default'], $one['is_responsive'], $one['device_args'] );
				// Lo propio de esa pantalla: una columna llega a 98 % en escritorio y a 100 % en tableta y celular.
				$one = array_merge( $one, (array) ( $control['device_args'][ $device ] ?? array() ) );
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

	/** ¿Ese tamaño de pantalla está encendido en el sitio? Lo escondido en uno apagado se ve. */
	public static function has_screen( $name ) {
		return 'desktop' === $name || in_array( $name, self::screens(), true );
	}

	/** Desde cuántos px de ancho manda ese tamaño de pantalla en este sitio; 0 si no se sabe o no lo usa. */
	public static function screen_from( $name ) {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$points = $plugin && isset( $plugin->breakpoints ) ? $plugin->breakpoints : null;
		return is_object( $points ) && method_exists( $points, 'get_device_min_breakpoint' ) && self::has_screen( $name ) ? (int) $points->get_device_min_breakpoint( $name ) : 0;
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
		return $cats ? $cats : self::usual_tags( (string) ( $control['type'] ?? '' ) );
	}

	/**
	 * Lo que admite un tipo de control cuando el widget sólo dice que acepta datos dinámicos: lo declara el propio control
	 * del constructor (un enlace, direcciones y acciones, como abrir una ventana emergente; una foto, imágenes).
	 */
	private static function usual_tags( $type ) {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$one    = $plugin && isset( $plugin->controls_manager ) && is_object( $plugin->controls_manager ) && method_exists( $plugin->controls_manager, 'get_control' ) ? $plugin->controls_manager->get_control( $type ) : null;
		$dyn    = is_object( $one ) && method_exists( $one, 'get_settings' ) ? $one->get_settings( 'dynamic' ) : null;
		$cats   = array_values( array_filter( array_map( 'strval', (array) ( is_array( $dyn ) ? ( $dyn['categories'] ?? array() ) : array() ) ), 'strlen' ) );
		return $cats ? $cats : ( array( 'url' => array( 'url' ), 'media' => array( 'image' ), 'gallery' => array( 'gallery' ), 'color' => array( 'color' ) )[ $type ] ?? array( 'text' ) );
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
			// Los topes de una pantalla que no son los de escritorio (el ancho de una columna).
			foreach ( $devices as $device ) {
				$other = array();
				foreach ( array( 'min', 'max' ) as $limit ) {
					$at = $all[ $key . '_' . $device ][ $limit ] ?? null;
					if ( is_numeric( $at ) && $at + 0 !== ( $out[ $limit ] ?? null ) ) {
						$other[ $limit ] = $at + 0;
					}
				}
				if ( $other ) {
					$out['limits_by_device'][ $device ] = $other;
				}
			}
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
				$seen         = self::seen( $key, $values[ $key ], $control );
				$out['value'] = self::brief( $seen, 'repeater' === $type ? 4000 : 600 );
				if ( $out['value'] !== $seen ) {
					$out['value_cut'] = 'Recortado: léelo entero con action get y control ' . $key . ' antes de cambiarlo.';
				}
			}
			foreach ( $devices as $device ) {
				if ( array_key_exists( $key . '_' . $device, $values ) ) {
					$out['value_by_device'][ $device ] = self::brief( self::seen( $key, $values[ $key . '_' . $device ], $control ), 200 );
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

	/** Cuánto de un valor va en cada parte al leer un solo ajuste (bytes). */
	const PART = 6000;

	/**
	 * El valor de un ajuste, entero y por partes: una lista, elemento por elemento, con el índice de todos (`elementos`: su
	 * _id y cómo se llama); un texto largo, por tramos. Vacío si cabe tal cual.
	 */
	private static function whole_value( $key, array $control, $value, $from ) {
		$value = self::seen( $key, $value, $control );
		if ( is_string( $value ) ) {
			$size = strlen( $value );
			if ( $size <= 600 ) {
				return array();
			}
			$from = min( $from, $size );
			$part = function_exists( 'mb_strcut' ) ? mb_strcut( $value, $from, self::PART, 'UTF-8' ) : substr( $value, $from, self::PART );
			$next = $from + strlen( $part );
			// La marca va en el propio texto: si vuelve en lo que se manda guardar, falta el resto (was_cut()).
			return array( 'value' => $part . ( $next < $size ? ' …(sigue en desde ' . $next . ')' : '' ), 'largo' => $size ) + ( $next < $size ? array( 'sigue_desde' => $next, 'nota' => 'Es sólo un tramo: pide lo mismo con desde ' . $next . '. Para cambiarlo hace falta el texto entero, sin las marcas «…(sigue en desde …)».' ) : array() );
		}
		if ( ! is_array( $value ) || ! $value || array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			return is_array( $value ) && strlen( (string) wp_json_encode( $value ) ) > 600 ? array( 'value' => $value ) : array();
		}
		$out  = array();
		$used = 0;
		$next = null;
		foreach ( $value as $i => $item ) {
			if ( $i < $from ) {
				continue;
			}
			$size = strlen( (string) wp_json_encode( $item ) );
			if ( $out && $used + $size > self::PART ) {
				$next = $i;
				break;
			}
			$out[] = $item;
			$used += $size;
		}
		$more = array( 'value' => $out, 'total' => count( $value ) );
		if ( 'repeater' === (string) ( $control['type'] ?? '' ) && ( 0 === $from || null !== $next ) ) {
			$more['elementos'] = array();
			foreach ( $value as $item ) {
				if ( is_array( $item ) ) {
					$more['elementos'][] = (string) ( $item['_id'] ?? '(sin _id)' ) . ' · ' . self::cut( self::item_name( $item ), 40 );
				}
			}
		}
		if ( null !== $next ) {
			$more['sigue_desde'] = $next;
			$more['nota']        = 'Hay más elementos: pide lo mismo con desde ' . $next . '. Al cambiar la lista van todos; de los que no cambian basta su _id.';
		}
		return $more;
	}

	/** Un valor como lo ve el modelo: sin claves, sin el secreto de un webhook y sin el correo entero de nadie. */
	public static function seen( $key, $value, $control = null ) {
		if ( is_array( $value ) ) {
			$value  = self::without_webhooks( $value, array( 'Digitalisimo_AI_Assistant_Tools', 'webhook_words' ), (string) $key );
			$fields = is_array( $control ) && 'repeater' === (string) ( $control['type'] ?? '' ) ? self::fields( $control ) : null;
			foreach ( $value as $k => $v ) {
				if ( null !== $fields && is_array( $v ) ) {
					foreach ( $v as $f => $one ) {
						$value[ $k ][ $f ] = self::seen( (string) $f, $one, $fields[ $f ] ?? null );
					}
					continue;
				}
				$value[ $k ] = self::seen( is_string( $k ) ? $k : $key, $v );
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		if ( '' !== self::webhook_host( $key, $value, $control ) ) {
			return self::webhook_host( $key, $value, $control ) . '/' . Digitalisimo_AI_Assistant_Tools::MASK;
		}
		if ( self::is_secret( $key, $control ) ) {
			return Digitalisimo_AI_Assistant_Tools::MASK;
		}
		return self::without_people( $key, self::covered( $key, $value, $control ) );
	}

	/** Un valor con las direcciones secretas que lleve adentro tapadas: en una lista, o en un JSON escrito como texto. */
	public static function covered( $key, $value, $control = null ) {
		$text = self::is_typed( $control ) || in_array( (string) ( $control['type'] ?? '' ), array( 'code', 'wysiwyg' ), true );
		return is_array( $value ) || ( is_string( $value ) && $text ) ? self::without_webhooks( $value, array( 'Digitalisimo_AI_Assistant_Tools', 'webhook_words' ), (string) $key ) : $value;
	}

	/** ¿Ese ajuste lleva puesta una clave viva (de un servicio, o la dirección secreta de un webhook)? */
	public static function live_secret( $key, $value, $control = null ) {
		if ( self::is_webhook( $key, $control ) ) {
			return '' !== self::webhook_host( $key, $value, $control ); // La misma pregunta que se hace la tarjeta: con o sin «https://».
		}
		if ( ! is_string( $value ) || strlen( trim( $value ) ) < 8 || preg_match( '/\s/', trim( $value ) ) ) {
			return false;
		}
		return self::is_secret( $key, $control );
	}

	/** Los tipos de control donde alguien escribe una clave. Una lista de opciones, un interruptor o un color no la guardan. */
	const TYPED = array( 'text', 'textarea', 'password', 'hidden', 'url' );

	private static function is_typed( $control ) {
		return ! is_array( $control ) || ! isset( $control['type'] ) || in_array( (string) $control['type'], self::TYPED, true );
	}

	private static function is_webhook( $key, $control = null ) {
		return self::is_typed( $control ) && 1 === preg_match( '/(^|_)webhooks?(_(url|endpoint))?(_\d+)?$/i', (string) $key );
	}

	/** El servidor de un webhook cuya dirección lleva algo más (su clave: la ruta, los datos, un usuario o lo que no sea del nombre del servidor); '' si no hay qué tapar. */
	public static function webhook_host( $key, $value, $control = null ) {
		if ( ! is_string( $value ) || ! self::is_webhook( $key, $control ) || ! preg_match( '#^([a-z][a-z0-9+.-]*:[/\\\\]+|[/\\\\]{2})?([^/?\#]*@)?([a-z0-9.\x80-\xff-]*(?::\d+(?![^/?\#]))?)(.*)$#is', trim( $value ), $m ) ) {
			return '';
		}
		return '' !== $m[2] || '' !== trim( $m[4], '/\\ ' ) ? ( '' !== $m[3] ? $m[1] . $m[3] : '…' ) : '';
	}

	/**
	 * Un dato con la dirección secreta de cada webhook cambiada por lo que diga `$with( dirección, servidor )`, venga como venga:
	 * suelta, en una lista, con su tipo (`{"$$type":"string","value":…}`, el editor nuevo), como pareja (`{"key":"webhooks","value":…}`)
	 * o dentro de un JSON escrito como texto, también el de un `<script>` (ahí `$with` recibe además true). Un texto que parece llevar
	 * una y no se puede leer con seguridad (una clave repetida, una coma de más, un programa) se cambia entero: servidor «…».
	 *
	 * @param string $key Cómo se llama el dato (o el que lo lleva adentro).
	 */
	public static function without_webhooks( $value, callable $with, $key = '', $depth = 0 ) {
		if ( is_object( $value ) ) {
			$value = json_decode( (string) wp_json_encode( $value ), true );
		}
		if ( is_array( $value ) ) {
			$named = '';
			foreach ( array( 'key', 'control', 'name', 'setting', 'field', 'option' ) as $one ) {
				$named = '' === $named && is_string( $value[ $one ] ?? null ) && false !== stripos( $value[ $one ], 'webhook' ) ? $value[ $one ] : $named;
			}
			foreach ( $depth < 32 ? $value : array() as $k => $one ) {
				$own         = is_string( $k ) && false !== stripos( $k, 'webhook' );
				$value[ $k ] = self::without_webhooks( $one, $with, $own ? $k : ( '' !== $named && ! in_array( $k, array( 'key', 'control', 'name', 'setting', 'field', 'option' ), true ) ? $named : $key ), $depth + 1 );
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		$says = false !== stripos( self::unescaped( $value ), 'webhook' ) || false !== stripos( (string) $key, 'webhook' );
		$data = $says && preg_match( '/^\s*[\[{]/', $value );
		if ( $data && is_array( json_decode( $value, true ) ) ) {
			$found = array();
			self::without_webhooks( json_decode( $value, true ), function ( $url ) use ( &$found ) { $found[ $url ] = ''; return ''; }, $key, $depth + 1 );
			foreach ( $found as $url => $none ) {
				$found[ $url ] = (string) call_user_func( $with, (string) $url, self::webhook_host( 'webhook', (string) $url ), true );
			}
			$hidden = $found || ! self::reads_whole( $value ) ? self::replace_in_json( $value, $found ) : $value;
			return null === $hidden && ( $found || self::may_hide( $value, true ) ) ? call_user_func( $with, $value, '…' ) : ( $hidden ?? $value ); // No se pudo seguro: se tapa el texto entero.
		}
		if ( $says ) {
			// Los datos que van en un `<script>`, uno por uno; si en lo demás puede haber otra, el texto entero.
			$rest = '';
			$at   = 0;
			$out  = '';
			preg_match_all( '#<script\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>(.*?)</script\s*>#is', $value, $m, PREG_OFFSET_CAPTURE );
			foreach ( $m[1] as list( $inside, $from ) ) {
				if ( ! preg_match( '/^\s*[\[{]/', $inside ) || ! is_array( json_decode( $inside, true ) ) ) {
					continue;
				}
				$new = self::without_webhooks( $inside, function ( $url, $host, $in = false ) use ( $with, &$whole ) { $whole = $whole || ! $in; return call_user_func( $with, $url, $host, true ); }, '', $depth + 1 );
				if ( ! empty( $whole ) ) {
					return call_user_func( $with, $value, '…' );
				}
				$rest .= substr( $value, $at, $from - $at );
				$out  .= substr( $value, $at, $from - $at ) . $new;
				$at    = $from + strlen( $inside );
			}
			if ( self::may_hide( $rest . substr( $value, $at ), $data ) ) {
				return call_user_func( $with, $value, '…' );
			}
			if ( $at ) {
				return $out . substr( $value, $at );
			}
		}
		// El nombre exacto de un webhook, con cualquier dirección; uno parecido (`webhook_label`), sólo si es una dirección completa.
		$host = self::is_webhook( $key ) || ( false !== stripos( (string) $key, 'webhook' ) && preg_match( '#^\s*(?:(?:[a-z][a-z0-9+.-]*:)?[/\\\\]{2}|[a-z0-9.-]+\.[a-z]{2,}(?::\d+)?/\S+\s*$)#i', $value ) ) ? self::webhook_host( 'webhook', $value ) : '';
		return '' !== $host ? call_user_func( $with, $value, $host ) : $value;
	}

	/** Un texto sin las formas de esconder una letra en un JSON o en un atributo: `\u0068`, `\/`, `\"`, `&quot;`. */
	private static function unescaped( $text ) {
		if ( false !== strpos( $text, '\\' ) ) {
			$text = (string) preg_replace_callback( '/\\\\+u00([2-7][0-9a-f])/i', function ( $m ) { return chr( hexdec( $m[1] ) ); }, $text );
			$text = (string) preg_replace( '#\\\\+(["\'/])#', '$1', $text );
		}
		return false !== strpos( $text, '&' ) ? html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $text;
	}

	/** ¿Ese texto, que no se puede leer como datos, puede llevar la dirección de un webhook? Su nombre puesto como dato y una dirección. */
	private static function may_hide( $text, $data = false ) {
		$text = self::unescaped( $text );
		return ( $data || preg_match( '#webhook[\w$.-]*(?:["\']\s*[:=]\s*(?:["\'`\[{]|(?:[a-z]+:)?//)|\s*[:=]\s*["\'`\[{]|\s*=\s*(?:[a-z]+:)?//)|[\[{(,:=]\s*["\'][\w$.-]*webhook[\w$.-]*["\']\s*[,}\])]#i', $text ) )
			&& preg_match( '#//[^\s"\'<>/]|[a-z0-9-]\.[a-z]{2,}(?::\d+)?/[^\s"\'<>]#i', $text );
	}

	/** Los textos de un JSON, con sus comillas. */
	const QUOTED = '/"(?:[^"\\\\]++|\\\\.)*+"/s';

	/** ¿Al leer ese JSON se ve todo? Con una clave repetida sólo se ve la última, y la otra se quedaría a la vista. */
	private static function reads_whole( $json ) {
		return preg_match_all( self::QUOTED, $json ) === preg_match_all( self::QUOTED, (string) wp_json_encode( json_decode( $json ) ) );
	}

	/**
	 * Un JSON escrito como texto con esos textos cambiados donde estén, uno por uno: la misma dirección dos veces, una que empieza
	 * igual que otra o escrita con otros escapes. Lo demás queda byte por byte. null si no se puede asegurar que no quede ninguna.
	 */
	private static function replace_in_json( $json, array $swap ) {
		if ( ! self::reads_whole( $json ) ) {
			return null;
		}
		// Dentro de otro texto, sólo lo que es largo: un dato corto sale en cualquier parte.
		$long = array_filter( $swap, function ( $one ) { return strlen( (string) $one ) > 8; }, ARRAY_FILTER_USE_KEY );
		return preg_replace_callback( self::QUOTED, function ( $m ) use ( $swap, $long ) {
			$was = json_decode( $m[0] );
			if ( ! is_string( $was ) ) {
				return $m[0];
			}
			$now = $swap[ $was ] ?? null;
			if ( null === $now && preg_match( '/^\s*[\[{]/', $was ) && is_array( json_decode( $was, true ) ) ) {
				$now = self::replace_in_json( $was, $swap ) ?? '';
			}
			$now = null === $now ? ( $long ? strtr( $was, $long ) : $was ) : $now;
			return $now === $was ? $m[0] : wp_json_encode( $now, ( false === strpos( $m[0], '\\/' ) ? JSON_UNESCAPED_SLASHES : 0 ) | ( preg_match( '/\\\\u[0-9a-f]{4}/i', $m[0] ) ? 0 : JSON_UNESCAPED_UNICODE ) );
		}, $json );
	}

	/**
	 * ¿Es el ajuste donde se escribe la clave de un servicio? Por su control (un campo de texto) y por cómo TERMINA su
	 * nombre: `mailchimp_api_key` sí; `mailchimp_api_key_source`, `password_label`, `rule_key` o `ep_condition_key`, no.
	 * Tomar por clave una condición de visibilidad la vaciaba al deshacer, y lo que era sólo para socios quedaba a la vista.
	 */
	public static function is_secret( $key, $control = null ) {
		return self::is_typed( $control ) && 1 === preg_match( '/(^|_)(api_?(key|token|secret)|(access|auth|sdk|bearer|refresh)token|token|((app|client|consumer)_)?secret(_?key)?|(private|license|consumer)_?key|password|passwd|passphrase)(_\d+)?$/i', (string) $key );
	}

	/**
	 * Los textos que un widget pinta como HTML: ahí un «<» o un «&» escritos con su entidad se ven igual. Es la lista de lo
	 * PERMITIDO, por tipo de control (editor de texto, o texto con uno de estos nombres exactos); todo lo demás (direcciones,
	 * webhooks, correos, asuntos, mapas, campos ocultos…) sólo es igual byte por byte. El ensayo real pinta cada uno.
	 */
	const PAINTED = '/^(title|heading|sub_title|sub_heading|text|description|content|title_text(_[ab])?|description_text(_[ab])?|sub_title_text|tab_title|tab_content|tab_sub_title|item_title|item_description|item_text|slide_title|button_text|link_text|readmore_text|caption|before_text|highlighted_text|after_text|ribbon_title|footer_additional_info|bio_heading|bio_title|bio_description|bio_about|announcement_text|alert_title|alert_description|testimonial_content|testimonial_name|testimonial_job|inner_text)$/';

	/** Los ajustes de un widget que pintan HTML: clave => true, o los campos de una lista. */
	public static function painted( array $controls, $widget = '' ) {
		$out = array();
		// Un código QR lleva su texto como dato.
		if ( preg_match( '/qr-?code/i', (string) $widget ) ) {
			return $out;
		}
		foreach ( $controls as $key => $control ) {
			$type = is_array( $control ) ? (string) ( $control['type'] ?? '' ) : '';
			if ( 'wysiwyg' === $type || ( in_array( $type, array( 'text', 'textarea' ), true ) && preg_match( self::PAINTED, (string) $key ) ) ) {
				$out[ $key ] = true;
			} elseif ( 'repeater' === $type ) {
				$fields = self::painted( self::fields( $control ) );
				if ( $fields ) {
					$out[ $key ] = $fields;
				}
			}
		}
		return $out;
	}

	/** Cómo se llama un elemento de una lista, para nombrarlo: su título, o el primer texto que traiga. */
	public static function item_name( array $item ) {
		foreach ( array( 'tab_title', 'item_title', 'title', 'field_label', 'name', 'label', 'text', 'heading', 'item_text', 'button_text', 'custom_id' ) as $key ) {
			if ( isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) && '' !== self::text( $item[ $key ] ) ) {
				return self::text( $item[ $key ] );
			}
		}
		foreach ( $item as $key => $value ) {
			if ( '_id' !== $key && is_string( $value ) && strlen( $value ) > 2 && preg_match( '/(title|name|text|label|content|description)$/', (string) $key ) && '' !== self::text( $value ) ) {
				return self::text( $value );
			}
		}
		foreach ( $item as $value ) {
			if ( is_array( $value ) && is_string( $value['url'] ?? null ) && '' !== $value['url'] ) {
				return basename( (string) strtok( $value['url'], '?#' ) );
			}
		}
		return '';
	}

	/**
	 * Cuál elemento de antes es cada uno de los nuevos: por su `_id`; sin él, por su nombre; y, si la lista sigue del mismo
	 * tamaño, por su lugar (le cambiaron el nombre). Si no viene ningún `_id` y faltan unos y sobran otros, no se adivina.
	 *
	 * @return array|string Posición nueva => posición de antes (o null: es nuevo), o por qué no se sabe.
	 */
	public static function pair( array $new, array $old ) {
		$new  = array_values( $new );
		$old  = array_values( $old );
		$map  = array();
		$used = array();
		$ids  = array();
		foreach ( $old as $i => $item ) {
			$id = is_array( $item ) && is_scalar( $item['_id'] ?? null ) ? (string) $item['_id'] : '';
			if ( '' !== $id && ! isset( $ids[ $id ] ) ) {
				$ids[ $id ] = $i;
			}
		}
		$loose = array();
		$by_id = false;
		foreach ( $new as $j => $item ) {
			$id        = is_array( $item ) && is_scalar( $item['_id'] ?? null ) ? (string) $item['_id'] : '';
			$map[ $j ] = '' !== $id && isset( $ids[ $id ] ) && ! isset( $used[ $ids[ $id ] ] ) ? $ids[ $id ] : null;
			if ( null !== $map[ $j ] ) {
				$used[ $map[ $j ] ] = true;
				$by_id              = true;
			} elseif ( '' === $id || ! $ids ) {
				$loose[] = $j;
			}
		}
		$named = array();
		foreach ( $old as $i => $item ) {
			$name = is_array( $item ) && ! isset( $used[ $i ] ) ? self::norm( self::item_name( $item ) ) : '';
			if ( '' !== $name ) {
				$named[ $name ][] = $i;
			}
		}
		foreach ( $loose as $n => $j ) {
			$name = is_array( $new[ $j ] ) ? self::norm( self::item_name( $new[ $j ] ) ) : '';
			if ( '' !== $name && 1 === count( $named[ $name ] ?? array() ) && ! isset( $used[ $named[ $name ][0] ] ) ) {
				$map[ $j ]                     = $named[ $name ][0];
				$used[ $named[ $name ][0] ]    = true;
				unset( $loose[ $n ] );
			}
		}
		// Quien llama ya dijo cuál es cuál con algún _id: lo que viene sin él y no se llama como ninguno es nuevo.
		if ( ! $loose || $by_id || count( $used ) === count( $old ) ) {
			return $map;
		}
		if ( count( $new ) === count( $old ) ) {
			foreach ( $loose as $j ) {
				if ( isset( $used[ $j ] ) ) {
					return self::NEEDS_ID;
				}
				$map[ $j ]  = $j;
				$used[ $j ] = true;
			}
			return $map;
		}
		return self::NEEDS_ID;
	}

	const NEEDS_ID = 'no se sabe cuál elemento es cuál. Mándala otra vez, sin preguntarle a la persona: completa y en su orden, cada elemento que se queda con el _id que ya tiene (de uno que no cambia basta {"_id": "…"}) y los nuevos con un _id distinto; el que falte, se quita.';

	/** « Los que hay: a1b2c3 · Envíos; d4e5f6 · Pagos.»: con qué corregir la lista sin volver a leerla. */
	public static function known_items( array $list ) {
		$out  = array();
		$used = 0;
		foreach ( array_values( $list ) as $i => $item ) {
			$row   = is_array( $item ) ? (string) ( $item['_id'] ?? '' ) . ' · ' . self::cut( self::item_name( $item ), 30 ) : '';
			$used += strlen( $row );
			if ( $used > 1500 ) {
				$out[] = '… y ' . ( count( $list ) - $i ) . ' más (action get con ese control)';
				break;
			}
			$out[] = $row;
		}
		return ' Los que hay: ' . implode( '; ', $out ) . '.';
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
			$row  = self::describe( $rows[ $one ], $controls, $values, true );
			$more = is_array( $values ) && array_key_exists( $one, $values ) ? self::whole_value( $one, $rows[ $one ], $values[ $one ], $from ) : array();
			if ( $more ) {
				unset( $row['value_cut'] );
				$row['value'] = $more['value'];
				unset( $more['value'] );
			}
			return array( 'controles' => array( $row ), 'formas' => self::shapes( array( $row ) ) ) + $more;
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
			if ( self::was_cut( $value, $out[ $key ] ?? null ) ) {
				$errors[] = '«' . self::cut( $key, 60 ) . '»: eso es el valor recortado que diste por leído, no el entero: se perdería el resto. Léelo completo (action get con control ' . self::cut( $key, 60 ) . ', y desde) y mándalo entero.';
				continue;
			}
			if ( self::brings_cover( $value, $out[ $key ] ?? null, $key, $control ) ) {
				$errors[] = '«' . self::cut( $key, 60 ) . '»: eso trae «' . Digitalisimo_AI_Assistant_Tools::MASK . '», que es donde te tapé la dirección secreta de un webhook: si lo guardo así, la de verdad se pierde. Pídele a la persona la dirección completa, o que lo cambie en el editor.';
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

	/** ¿Un valor nuevo trae la tapa con la que se dio a leer el que hay? */
	private static function brings_cover( $new, $old, $key, array $control ) {
		$has = function ( $value ) { return false !== strpos( (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE ), Digitalisimo_AI_Assistant_Tools::MASK ); };
		return $has( $new ) && ! $has( $old ) && $has( self::seen( $key, $old, $control ) );
	}

	/** ¿Un texto nuevo es la lectura recortada del que hay («…»)? Guardarlo borraría lo que no se vio. */
	private static function was_cut( $new, $old ) {
		if ( ! is_string( $new ) ) {
			return false;
		}
		if ( preg_match( '/…\(sigue en desde \d+\)/u', $new ) ) {
			return true;
		}
		$ends = function ( $text ) { return 1 === preg_match( '/(…|\.\.\.|\(recortado\))\s*(<\/[a-z0-9]+>\s*)*$/u', $text ); };
		if ( is_array( $old ) ) {
			return $ends( $new ) && strlen( (string) wp_json_encode( $old ) ) > strlen( $new );
		}
		return is_string( $old ) && $ends( $new ) && ! $ends( $old ) && strlen( $old ) > strlen( $new ) && strlen( $new ) > 150;
	}

	/** El nombre de una fuente propia. Va en el CSS entre comillas dobles: ni comillas dobles, ni barras invertidas, llaves, punto y coma, «<» o «*». */
	const FONT_NAME = '/^[\p{L}\p{N}][\p{L}\p{M}\p{N} _&\'()+\/-]{0,59}$/u';

	/** ¿Es, letra por letra, una fuente que ya está en este sitio? */
	private static function is_site_font( $name ) {
		if ( ! preg_match( self::FONT_NAME, $name ) || ! class_exists( '\Elementor\Fonts' ) || ! method_exists( '\Elementor\Fonts', 'get_fonts' ) ) {
			return false;
		}
		return array_key_exists( $name, (array) \Elementor\Fonts::get_fonts() );
	}

	/**
	 * ¿Es un selector (o una lista) y nada más? Se lee entero, pieza por pieza: etiqueta, #id, .clase, [atributo="valor"], :estado,
	 * :not(…) y los signos > + ~. Va tal cual en el CSS de todo el sitio: lo que no se reconoce, no pasa.
	 */
	public static function is_css_selector( $text ) {
		$text = is_scalar( $text ) ? trim( (string) $text ) : '-';
		if ( '' === $text ) {
			return true;
		}
		$name   = '(?>-{0,2}[\p{L}_][\p{L}\p{N}_-]*)';
		$quoted = '(?>"[^"\\\\<>{};\r\n\f]*"|\'[^\'\\\\<>{};\r\n\f]*\')';
		$part   = '(?>[\#.]' . $name . '|\[\s*' . $name . '\s*(?:[~|^$*]?=\s*(?:' . $name . '|' . $quoted . ')\s*[iIsS]?\s*)?\]|::?' . $name . '(?:\(\s*(?:odd|even|[0-9n+\s-]+)\))?(?!\())';
		$inner  = '(?:(?:' . $name . '|\*)' . $part . '*|' . $part . '+)';
		$part   = '(?>:(?:not|is|where)\(\s*' . $inner . '(?:\s*,\s*' . $inner . ')*\s*\)|' . $part . ')';
		$one    = '(?>(?:' . $name . '|\*)' . $part . '*|' . $part . '+)';
		$chain  = $one . '(?:(?>\s*[>+~]\s*|\s+)' . $one . ')*';
		return strlen( $text ) <= 300 && false === strpos( $text, '/*' ) && 1 === preg_match( '#^' . $chain . '(?:\s*,\s*' . $chain . ')*$#u', $text );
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
				// El nombre de una letra, y un texto que el control mete en una regla, van tal cual al CSS: uno con «";}» la
				// cerraba y ponía las suyas en toda la página (o en todo el sitio), sin parecer código.
				if ( 'font' === $type && (string) $value !== $old && ! preg_match( '/^[\p{L}\p{M}\p{N} ,._-]{0,200}$/u', (string) $value ) && ! self::is_site_font( (string) $value ) ) {
					return $bad( 'va el nombre de una letra: sólo letras, números, espacios, comas, puntos y guiones; con otro signo, sólo el nombre exacto de una fuente que ya esté en tu sitio.' );
				}
				if ( in_array( $type, array( 'text', 'textarea', 'hidden' ), true ) && ! empty( $control['selectors'] ) && (string) $value !== $old && preg_match( '#[{};<>\\\\]|/\*#', (string) $value ) && ! ( preg_match( '/(^|_)selector$/', $path ) && self::is_css_selector( $value ) ) ) {
					return $bad( 'ese dato va dentro del estilo de la pieza: sin llaves, punto y coma ni «<».' );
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
				$had  = array_values( array_filter( is_array( $old ) ? $old : array(), 'is_array' ) );
				$pair = self::pair( $value, $had );
				// Primero lo que está mal en un elemento; después, que no se sepa cuál es.
				$lost = is_string( $pair ) ? $pair : '';
				$pair = is_string( $pair ) ? array() : $pair;
				$list    = array();
				$seen    = array();
				$unknown = false;
				foreach ( $value as $i => $item ) {
					if ( ! is_array( $item ) ) {
						return $bad( 'cada elemento va como un objeto con las claves de fields.' );
					}
					$row  = null !== ( $pair[ $i ] ?? null ) ? $had[ $pair[ $i ] ] : array();
					if ( ! isset( $item['_id'] ) && isset( $row['_id'] ) ) {
						$item['_id'] = (string) $row['_id'];
					}
					$id   = isset( $item['_id'] ) && is_string( $item['_id'] ) && preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $item['_id'] ) && ! isset( $seen[ $item['_id'] ] ) ? $item['_id'] : substr( md5( $path . '|' . $i . '|' . wp_json_encode( $item ) . '|' . count( $seen ) ), 0, 7 );
					$seen[ $id ] = true;
					// Un elemento que ya existía conserva lo que no se menciona; uno nuevo sale con lo que trae.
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
				if ( '' !== $lost ) {
					return $bad( $lost . self::known_items( $had ) );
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

	/** Una etiqueta dinámica guardada (`[elementor-tag id="…" name="…" settings="…"]`) en sus partes, o null. */
	public static function tag_parts( $text ) {
		if ( ! is_string( $text ) || ! preg_match( '/^\[elementor-tag id="([A-Za-z0-9]{0,20})" name="([A-Za-z0-9_\-]{1,80})" settings="([^"\]]*)"\]$/', trim( $text ), $m ) ) {
			return null;
		}
		$settings = '' === $m[3] ? array() : json_decode( rawurldecode( $m[3] ), true );
		return is_array( $settings ) ? array( 'name' => $m[2], 'settings' => $settings ) : null;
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
			if ( is_string( $tag ) ) {
				// Escrita como la guarda el constructor: se comprueba igual que la otra forma.
				$parsed = self::tag_parts( $tag );
				if ( ! $parsed ) {
					return '«__dynamic__.' . $key . '» va como {"name": etiqueta, "settings": {}} (las etiquetas, con list y what dynamic_tags).';
				}
				if ( isset( $current[ $key ] ) && $current[ $key ] === $tag ) {
					continue;
				}
				$tag = $parsed;
			}
			$text = apply_filters( 'digitalisimo_ai_widget_dynamic_tag', null, $tag, $cats, $key );
			if ( is_wp_error( $text ) ) {
				return '«__dynamic__.' . $key . '»: ' . $text->get_error_message();
			}
			if ( ! is_string( $text ) ) {
				return '«__dynamic__.' . $key . '» va como {"name": etiqueta, "settings": {}} (las etiquetas, con list y what dynamic_tags).';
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
	public static function sensitive( array $changed, array $settings, array $controls, $widget = '', array $before = array() ) {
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
			$key   = (string) $key;
			$old   = $before[ $key ] ?? null;
			$value = $settings[ $key ] ?? null;
			if ( '__globals__' === $key ) {
				continue;
			}
			if ( '__dynamic__' === $key ) {
				foreach ( (array) $value as $name => $tag ) {
					if ( ( ( (array) $old )[ $name ] ?? null ) !== $tag ) {
						if ( self::shortcodes( array( $tag ) ) ) {
							$out[ $key ] = 'code';
							break;
						}
						// Las del propio constructor sólo muestran datos del sitio (un título, una fecha): no piden casilla.
						if ( apply_filters( 'digitalisimo_ai_widget_foreign_tag', false, self::tag_parts( $tag )['name'] ?? '' ) ) {
							$out[ $key ] = 'tag';
						}
					}
				}
				continue;
			}
			$type = (string) ( $controls[ $key ]['type'] ?? '' );
			$data = 'color' !== $type && preg_match( self::DATA_KEYS, $key ) && ! ( 'select' === $type && preg_match( self::NOT_DATA, $key ) );
			// Quitar a dónde llegan los mensajes de un formulario también es delicado: dejarían de llegar.
			if ( $data && self::taken_out( $old, $value ) ) {
				$out[ $key ] = 'lost';
				continue;
			}
			if ( '' === $value || array() === $value || null === $value ) {
				continue;
			}
			if ( self::is_secret( $key, $controls[ $key ] ?? null ) ) {
				$out[ $key ] = 'key';
			} elseif ( ( 'code' === $type && in_array( strtolower( (string) ( $controls[ $key ]['language'] ?? '' ) ), array( 'javascript', 'js', 'php' ), true ) ) || 'shortcode' === (string) $widget || preg_match( self::RUNS_BY_KEY, $key ) || $runs( $value ) || array_diff( self::shortcodes( $value ), self::shortcodes( $old ) ) ) {
				$out[ $key ] = 'code';
			} elseif ( $data ) {
				$out[ $key ] = 'data';
			} elseif ( self::has_tags( $value, $old ) ) {
				$out[ $key ] = 'tag';
			}
		}
		return $out;
	}

	/** A dónde se mandan datos: correos, avisos a otros servicios, a dónde se lleva a la persona. */
	const DATA_KEYS = '/(webhook|redirect|(^|_)e?mails?($|_)|(^|_)(to|cc|bcc)(_2)?$|submit_actions)/i';
	/** Listas que terminan en «to» y no mandan nada: a qué enlaza una foto, respecto a qué se mueve o a quién se muestra. */
	const NOT_DATA = '/(^|_)(link|relative|visibility|conditions)_to$/i';

	/** ¿Se vacía, o pierde algo de lo que tenía? (una lista de acciones, los correos separados por comas) */
	private static function taken_out( $old, $new ) {
		$parts = function ( $value ) {
			$value = is_array( $value ) ? $value : ( is_scalar( $value ) ? preg_split( '/[\s,;]+/', (string) $value ) : array() );
			return array_values( array_filter( array_map( function ( $one ) { return is_scalar( $one ) ? trim( (string) $one ) : ''; }, $value ), 'strlen' ) );
		};
		$had = $parts( $old );
		return $had && ( ! $parts( $new ) || ( is_array( $old ) && array_diff( $had, $parts( $new ) ) ) );
	}

	/**
	 * Los códigos cortos de un dato, con todo lo que tenga dentro: los registrados, con la expresión del propio WordPress, y
	 * los que tienen esa forma sin duda (con atributos, con su cierre o con guion bajo en el nombre), porque un complemento
	 * puede registrar el suyo sólo en la página pública. «[Ver más]», «[1]» o «[COVID-19]» no lo son.
	 *
	 * @return string[] Cada uno como está escrito.
	 */
	public static function shortcodes( $value ) {
		$out = array();
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $one ) {
				// Una etiqueta dinámica: lo que lleva en sus ajustes y, si es la de códigos cortos, ella misma.
				$parts = is_string( $one ) ? self::tag_parts( $one ) : null;
				$out   = array_merge( $out, self::shortcodes( $parts ? $parts['settings'] : $one ) );
				if ( $parts && preg_match( '/shortcode/i', $parts['name'] ) ) {
					$out[] = $one;
				}
			}
			return array_values( array_unique( $out ) );
		}
		if ( ! is_string( $value ) || false === strpos( $value, '[' ) ) {
			return $out;
		}
		$known = isset( $GLOBALS['shortcode_tags'] ) && is_array( $GLOBALS['shortcode_tags'] ) ? array_map( 'strval', array_keys( $GLOBALS['shortcode_tags'] ) ) : array();
		preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $value, $names );
		$here = array_values( array_intersect( $known, $names[1] ) );
		if ( $here && function_exists( 'get_shortcode_regex' ) ) {
			preg_match_all( '/' . get_shortcode_regex( $here ) . '/', $value, $m, PREG_SET_ORDER );
			foreach ( $m as $one ) {
				// `[[código]]` se muestra, no corre.
				if ( ! ( '[' === $one[1] && ']' === $one[6] ) ) {
					$out[] = $one[0];
				}
			}
		}
		preg_match_all( '/\[([A-Za-z][A-Za-z0-9_\-]*)((?:\s[^\[\]]*)?)\/?\]/', $value, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			if ( ! in_array( $one[1], $known, true ) && ( false !== strpos( $one[1], '_' ) || preg_match( '/\s[A-Za-z0-9_\-]+\s*=\s*["\']?\S/', $one[2] ) || false !== strpos( $value, '[/' . $one[1] . ']' ) ) ) {
				$out[] = $one[0];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** ¿Una lista trae en sus elementos una etiqueta dinámica de otro complemento que antes no? */
	private static function has_tags( $value, $old ) {
		$find = function ( $v ) use ( &$find ) {
			$out = array();
			foreach ( is_array( $v ) ? $v : array() as $k => $one ) {
				if ( '__dynamic__' === $k && is_array( $one ) ) {
					$out = array_merge( $out, array_values( array_filter( $one, 'is_string' ) ) );
				} elseif ( is_array( $one ) ) {
					$out = array_merge( $out, $find( $one ) );
				}
			}
			return $out;
		};
		foreach ( array_diff( $find( $value ), $find( $old ) ) as $tag ) {
			if ( apply_filters( 'digitalisimo_ai_widget_foreign_tag', false, self::tag_parts( $tag )['name'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Los ajustes cuyo texto corre aunque no lleve etiquetas. */
	const RUNS_BY_KEY = '/(custom_js|script|shortcode)/i';

	/** A quién le llegan los datos de un formulario no se le dice completo al modelo (Digitalisimo_AI_Users::hide_emails()). */
	private static function without_people( $key, $value ) {
		return is_string( $value ) && preg_match( '/(^|_)(e?mails?|to|cc|bcc|recipients?)($|_)/i', (string) $key ) && class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( $value ) : $value;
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
