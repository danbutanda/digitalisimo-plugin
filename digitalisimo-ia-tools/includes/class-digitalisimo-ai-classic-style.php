<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cómo se ve lo clásico del constructor (letra, color, alineación, espacios, ancho, disposición, menú en una sola línea):
 * las acciones `read_style` y `style` de `digitalisimo-ia/classic-content` (Digitalisimo_AI_Classic_Content). Las
 * herramientas del constructor sólo cambian el diseño de las piezas nuevas; casi todos los sitios están hechos con clásicas.
 *
 * Esta clase sólo sabe de ajustes: qué controles se pueden tocar, sus valores y cómo se dicen en llano. Leer el
 * documento, el candado, guardar sólo ese elemento dentro del JSON, la tarjeta y el deshacer son los de siempre
 * (Digitalisimo_AI_Classic_Content).
 *
 * Qué se puede cambiar (lista BLANCA, por familias de controles REALES del widget o del contenedor, así vale para
 * cualquier widget clásico, propio o de un complemento):
 * - de un grupo de tipografía: tamaño, grosor, mayúsculas, alto de renglón y separación entre letras (TYPO);
 * - los colores de la pestaña de estilo (y el fondo de un contenedor);
 * - tamaños, espacios, bordes redondeados y alineaciones de la pestaña de estilo, por el nombre del control (SPACE);
 * - la disposición, por nombre exacto (LAYOUT): horizontal o vertical, `menu_nowrap`, ancho y dirección del contenedor…;
 * - de la pestaña Avanzado, sólo lo de BASE: márgenes, relleno, ancho del widget y esconder por dispositivo.
 * Nunca CSS, clases, id, atributos, animaciones, posición, código ni unidades «custom» (admiten CSS). Cada valor se
 * comprueba contra el control: opciones reales, unidades reales, números y colores con forma de color. Filtro
 * `digitalisimo_ai_classic_style_allowed` ( bool, clave, control, tipo ) para quitar o admitir otra clave (las de
 * DENY no se admiten nunca).
 */
final class Digitalisimo_AI_Classic_Style {
	const TYPO   = array( 'font_size', 'font_weight', 'text_transform', 'line_height', 'letter_spacing' );
	const SPACE  = '/(?:^|_)(?:padding|margin|space|spacing|gap|width|height|size|align|alignment|radius|indent|distance|weight|position|columns?)(?:_|$)/';
	const LAYOUT = array( 'layout', 'align', 'text_align', 'align_items', 'toggle_align', 'icon_align', 'view', 'position', 'dropdown', 'menu_nowrap', 'content_width', 'boxed_width', 'width', 'min_height', 'height', 'gap', 'space', 'size', 'skin', 'columns', 'space_between', 'space_between_widgets', 'content_position', 'column_position', '_inline_size', 'flex_direction', 'flex_justify_content', 'flex_align_items', 'flex_align_content', 'flex_gap', 'flex_wrap', 'testimonial_alignment', 'alignment' );
	const BASE   = array( 'margin', 'padding', '_margin', '_padding', '_element_width', '_element_custom_width', 'hide_desktop', 'hide_tablet', 'hide_mobile' );
	/** Lo que nunca, aunque su nombre parezca de tamaño o un filtro lo admita. */
	const DENY   = '/(?:css|class|attribute|script|code|html|_id$|animation|transition|transform_|motion|mask|filter|blend|video|slideshow|shape|shadow|stroke|overlay|gradient|_stop$|angle|_[xy]pos|repeat|z_?index|offset|drop_cap|particula|pattern|notation|relief|bg_width|(?:background|color)(?:_[a-z]+)*_(?:position|size|image|attachment)(?:_|$))/';
	/** Clases de control que se saben comprobar. */
	const TYPES  = array( 'slider', 'dimensions', 'gaps', 'number', 'choose', 'select', 'switcher', 'color' );
	const DEVICES = array( 'desktop' => 'computadora', 'tablet' => 'tableta', 'mobile' => 'celular' );
	const DEVICE_WORDS = array( 'desktop' => 'desktop', 'computadora' => 'desktop', 'escritorio' => 'desktop', 'tablet' => 'tablet', 'tableta' => 'tablet', 'mobile' => 'mobile', 'celular' => 'mobile', 'movil' => 'mobile', 'móvil' => 'mobile' );
	/** Lo más grande que se admite por unidad (un número absurdo rompería la página). */
	const MAX    = array( 'px' => 2000, '%' => 200, 'em' => 60, 'rem' => 60, 'vw' => 100, 'vh' => 100, 'lh' => 20, 'rlh' => 20 );
	/** La letra más chica que se admite. */
	const MIN_FONT = array( 'px' => 8, 'em' => 0.5, 'rem' => 0.5, 'vw' => 0.5 );
	const ERR    = 'digitalisimo_ia_classic_content_';

	/** Cómo se llama cada pieza en la tarjeta. */
	const NOUNS = array(
		'nav-menu' => 'el menú', 'mega-menu' => 'el menú', 'vertical-menu' => 'el menú', 'icon-nav' => 'el menú', 'icon-mobile-menu' => 'el menú',
		'site-logo' => 'el logo', 'site-title' => 'el nombre del sitio', 'search-form' => 'el buscador', 'search' => 'el buscador',
		'heading' => 'el título', 'page-title' => 'el título', 'post-title' => 'el título', 'archive-title' => 'el título', 'advanced-heading' => 'el título', 'animated-headline' => 'el título',
		'text-editor' => 'el texto', 'post-content' => 'el texto', 'post-excerpt' => 'el resumen', 'button' => 'el botón', 'advanced-button' => 'el botón', 'image' => 'la imagen', 'featured-image' => 'la imagen', 'post-featured-image' => 'la imagen',
		'icon' => 'el ícono', 'icon-list' => 'la lista', 'icon-box' => 'la caja', 'image-box' => 'la caja', 'social-icons' => 'los íconos de redes', 'form' => 'el formulario', 'divider' => 'la línea divisoria', 'spacer' => 'el espacio',
		'container' => 'el bloque', 'section' => 'la sección', 'column' => 'la columna',
	);

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => (int) $status ) );
	}

	/** El tipo de un elemento sin los prefijos propios: `digitalisimo-nav-menu` y `theme-site-logo` → `nav-menu`, `site-logo`. */
	public static function type( array $el ) {
		$type = 'widget' === ( $el['elType'] ?? '' ) ? (string) ( $el['widgetType'] ?? '' ) : (string) ( $el['elType'] ?? '' );
		return (string) preg_replace( '/^(?:digitalisimo|theme)-/', '', $type );
	}

	/** «el menú», «el botón «Comprar»», «el bloque que lleva «Bienvenido»». */
	public static function noun( array $el ) {
		$type = self::type( $el );
		$noun = self::NOUNS[ $type ] ?? 'una pieza';
		if ( false !== strpos( $noun, 'menú' ) || in_array( $type, array( 'site-logo', 'site-title', 'search-form', 'search' ), true ) ) {
			return $noun;
		}
		$text = self::text( $el );
		return $noun . ( '' === $text ? '' : ( 'widget' === ( $el['elType'] ?? '' ) ? ' «' : ' que lleva «' ) . $text . '»' );
	}

	/** El primer texto de un elemento (o de lo que lleva dentro), para reconocerlo. */
	public static function text( array $el, $depth = 0 ) {
		$s = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		foreach ( array( 'title', 'text', 'title_text', 'editor', 'heading', 'button_text', 'menu_name', 'placeholder', 'menu' ) as $key ) {
			$text = is_string( $s[ $key ] ?? null ) ? trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $s[ $key ] ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
			if ( '' !== $text ) {
				return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( $text ), 50 );
			}
		}
		foreach ( $depth > 6 || ! is_array( $el['elements'] ?? null ) ? array() : $el['elements'] as $child ) {
			$text = is_array( $child ) ? self::text( $child, $depth + 1 ) : '';
			if ( '' !== $text ) {
				return $text;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Qué se puede tocar.                                                  */
	/* ------------------------------------------------------------------ */

	/** Todos los controles reales de un elemento clásico, o el error (cerrado si no se sabe). */
	private static function controls( array $el ) {
		static $cache = array();
		$is_widget = 'widget' === ( $el['elType'] ?? '' );
		$type      = $is_widget ? (string) ( $el['widgetType'] ?? '' ) : (string) ( $el['elType'] ?? '' );
		if ( 0 === strpos( $type, 'e-' ) ) {
			return self::error( 'atomic', 'Ese es un elemento del constructor nuevo: su diseño se cambia con elementor/manage-elements.' );
		}
		if ( in_array( $type, Digitalisimo_AI_Classic_Content::GLOBAL_TYPES, true ) ) {
			$tpl = is_numeric( $el['templateID'] ?? null ) ? (int) $el['templateID'] : 0;
			return self::error( 'global_widget', 'Ese es un widget global: se cambia en su plantilla' . ( $tpl ? ' (post_id ' . $tpl . ')' : '' ) . ', y el cambio se verá en todas las páginas que lo usan.' );
		}
		if ( class_exists( '\Elementor\Core\Frontend\Performance' ) && \Elementor\Core\Frontend\Performance::should_optimize_controls() ) {
			return self::error( 'unsafe_context', 'Aquí no se puede saber qué ajustes son de diseño. Usa la herramienta por el Asistente o el MCP del sitio.', 409 );
		}
		$plugin  = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$manager = $plugin ? ( $is_widget ? ( $plugin->widgets_manager ?? null ) : ( $plugin->elements_manager ?? null ) ) : null;
		if ( ! $manager ) {
			return self::error( 'no_builder', 'El constructor de páginas no está activo en este sitio.', 503 );
		}
		$key = ( $is_widget ? 'w:' : 'e:' ) . $type;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$object = $is_widget ? $manager->get_widget_types( $type ) : $manager->get_element_types( $type );
		if ( ! is_object( $object ) ) {
			return self::error( 'unknown_widget', 'La pieza «' . Digitalisimo_AI_Assistant_Tools::clip( $type, 60 ) . '» no está disponible en este sitio (su complemento no está activo): no la cambio.', 409 );
		}
		if ( is_a( $object, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base' ) || is_a( $object, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Element_Base' ) ) {
			return self::error( 'atomic', 'Ese es un elemento del constructor nuevo: su diseño se cambia con elementor/manage-elements.' );
		}
		$all = array();
		$read = (array) $object->get_controls();
		require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';
		Digitalisimo_AI_Widget_Schema::free_skins( $object );
		foreach ( $read as $name => $control ) {
			if ( is_array( $control ) ) {
				$all[ (string) ( $control['name'] ?? $name ) ] = $control;
			}
		}
		foreach ( $all as $name => $control ) {
			$section = is_scalar( $control['section'] ?? null ) ? (string) $control['section'] : '';
			$all[ $name ]['digi_section'] = '' !== $section ? (string) ( $all[ $section ]['label'] ?? '' ) : '';
		}
		$cache[ $key ] = $all;
		return $all;
	}

	/** ¿Ese control es de los que se cambian aquí? */
	private static function allowed( $name, array $control, $type ) {
		$tab  = (string) ( $control['tab'] ?? '' );
		$kind = (string) ( $control['type'] ?? '' );
		if ( '' === $tab || ! in_array( $kind, self::TYPES, true ) || preg_match( self::DENY, $name ) ) {
			return false;
		}
		if ( 'advanced' === $tab ) {
			// Avanzado: sólo lo de BASE, por nombre exacto (sin el filtro).
			return in_array( $name, self::BASE, true );
		}
		if ( 'typography' === ( $control['groupType'] ?? '' ) ) {
			$ok = in_array( substr( $name, strlen( (string) ( $control['groupPrefix'] ?? '' ) ) ), self::TYPO, true );
		} elseif ( 'color' === $kind ) {
			$ok = 'style' === $tab;
		} else {
			$ok = in_array( $name, self::LAYOUT, true ) || ( 'style' === $tab && in_array( $kind, array( 'slider', 'dimensions', 'gaps', 'choose', 'select' ), true ) && preg_match( self::SPACE, $name ) );
		}
		return (bool) apply_filters( 'digitalisimo_ai_classic_style_allowed', (bool) $ok, $name, $control, $type );
	}

	/** El control de esa clave en ese dispositivo (los responsivos van en un solo control o en uno por dispositivo). */
	private static function has_device( array $control, $name, array $all, $device ) {
		if ( 'desktop' === $device ) {
			return true;
		}
		return isset( $all[ $name . '_' . $device ] ) || ( ! empty( $control['is_responsive'] ) && in_array( $device, self::active_devices(), true ) );
	}

	private static function active_devices() {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$points = $plugin && isset( $plugin->breakpoints ) && is_object( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'get_active_breakpoints' ) ? array_keys( (array) $plugin->breakpoints->get_active_breakpoints() ) : array( 'tablet', 'mobile' );
		return array_values( array_intersect( array( 'tablet', 'mobile' ), $points ) );
	}

	/**
	 * Los ajustes de diseño de un elemento: clave => `control`, `all` y `devices`.
	 *
	 * @return array|WP_Error
	 */
	public static function fields( array $el ) {
		$all = self::controls( $el );
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$out = array();
		foreach ( $all as $name => $control ) {
			if ( preg_match( '/^(.+)_(?:tablet|mobile|laptop|widescreen|tablet_extra|mobile_extra)$/', $name, $m ) && isset( $all[ $m[1] ] ) && isset( $control['responsive'] ) ) {
				continue; // La versión por dispositivo de otra clave.
			}
			if ( ! self::allowed( $name, $control, self::type( $el ) ) ) {
				continue;
			}
			$devices = array( 'desktop' );
			foreach ( array( 'tablet', 'mobile' ) as $device ) {
				if ( self::has_device( $control, $name, $all, $device ) ) {
					$devices[] = $device;
				}
			}
			$out[ $name ] = array( 'control' => $control, 'all' => $all, 'devices' => $devices );
		}
		return $out;
	}

	/** Los ajustes que hay que encender para que esa clave se vea: `{grupo}_typography` en custom, `{grupo}_background` en classic. */
	private static function switches( $name, array $control, array $all ) {
		if ( 'typography' === ( $control['groupType'] ?? '' ) ) {
			$switch = (string) $control['groupPrefix'] . 'typography';
			return isset( $all[ $switch ] ) ? array( $switch => 'custom' ) : array();
		}
		foreach ( array_keys( (array) ( $control['condition'] ?? array() ) ) as $key ) {
			if ( 'color' === ( $control['type'] ?? '' ) && preg_match( '/_background$/', (string) $key ) && isset( $all[ $key ]['options']['classic'] ) ) {
				return array( (string) $key => 'classic' );
			}
		}
		return array();
	}

	/* ------------------------------------------------------------------ */
	/* Colores y tipografías del sitio.                                     */
	/* ------------------------------------------------------------------ */

	/** Los del kit activo: `colors` (id => nombre y color) y `fonts` (id => sus campos). Filtro para las pruebas. */
	public static function site() {
		$out  = array( 'colors' => array(), 'fonts' => array() );
		$kits = class_exists( '\Elementor\Plugin' ) ? ( \Elementor\Plugin::$instance->kits_manager ?? null ) : null;
		$kit  = is_object( $kits ) && method_exists( $kits, 'get_active_kit_for_frontend' ) ? $kits->get_active_kit_for_frontend() : null;
		foreach ( is_object( $kit ) && method_exists( $kit, 'get_settings_for_display' ) ? array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' ) : array() as $list ) {
			foreach ( (array) $kit->get_settings_for_display( $list ) as $row ) {
				$id = is_array( $row ) && is_scalar( $row['_id'] ?? null ) ? (string) $row['_id'] : '';
				if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $id ) ) {
					continue;
				}
				if ( isset( $row['color'] ) ) {
					$out['colors'][ $id ] = array( 'nombre' => Digitalisimo_AI_Assistant_Tools::clip( (string) ( $row['title'] ?? $id ), 40 ), 'color' => (string) $row['color'] );
				} else {
					$out['fonts'][ $id ] = $row;
				}
			}
		}
		$out = apply_filters( 'digitalisimo_ai_classic_style_site', $out );
		return array( 'colors' => (array) ( $out['colors'] ?? array() ), 'fonts' => (array) ( $out['fonts'] ?? array() ) );
	}

	private static function global_id( $ref, $kind ) {
		return is_string( $ref ) && preg_match( '#^globals/' . $kind . '\?id=([A-Za-z0-9_\-]+)$#', $ref, $m ) ? $m[1] : '';
	}

	/** La tipografía del sitio que ese grupo usa ahora (elegida o la de fábrica), o null si tiene la suya. */
	private static function site_font( $prefix, array $settings, array $all ) {
		$switch = $prefix . 'typography';
		$id     = self::global_id( $settings['__globals__'][ $switch ] ?? '', 'typography' );
		if ( '' === $id && empty( $settings[ $switch ] ) ) {
			$id = self::global_id( $all[ $switch ]['global']['default'] ?? '', 'typography' );
		}
		return '' !== $id ? ( self::site()['fonts'][ $id ] ?? null ) : null;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	/** Las filas de `read_style` de un elemento: clave => qué es, su valor por dispositivo y qué admite. */
	public static function rows( array $el, array $fields ) {
		$settings = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$rows     = array();
		foreach ( $fields as $name => $f ) {
			$probe = $settings;
			foreach ( self::switches( $name, $f['control'], $f['all'] ) as $switch => $on ) {
				$probe[ $switch ] = ! empty( $probe[ $switch ] ) ? $probe[ $switch ] : $on;
			}
			if ( ! Digitalisimo_AI_Classic_Content::visible( $f['control'], $probe, $f['all'] ) ) {
				continue;
			}
			$row = array( 'que' => self::label( $name, $f['control'] ) );
			foreach ( $f['devices'] as $device ) {
				$shown = self::current( $name, $device, $settings, $f );
				if ( '' !== $shown ) {
					$row[ $device ] = $shown;
				}
			}
			if ( 1 < count( $f['devices'] ) ) {
				$row['por_dispositivo'] = true;
			}
			$row['admite'] = self::accepts( $f['control'] );
			$rows[ $name ] = $row;
		}
		return $rows;
	}

	/** El valor vigente, dicho: «16px», «center», «#fff (color del sitio «Texto», id text)», «18px (tipografía del sitio)». */
	private static function current( $name, $device, array $settings, array $f ) {
		$control = $f['control'];
		$key     = 'desktop' === $device ? $name : $name . '_' . $device;
		$value   = $settings[ $key ] ?? null;
		if ( 'color' === $control['type'] ) {
			$id = self::global_id( $settings['__globals__'][ $key ] ?? '', 'colors' );
			if ( '' === $id && self::blank( $value ) ) {
				$id = self::global_id( $control['global']['default'] ?? '', 'colors' );
			}
			if ( '' !== $id ) {
				$site = self::site()['colors'][ $id ] ?? null;
				return $site ? $site['color'] . ' (color del sitio «' . $site['nombre'] . '», id ' . $id . ')' : 'color del sitio ' . $id;
			}
			return self::shown( $control, $value );
		}
		if ( 'typography' === ( $control['groupType'] ?? '' ) ) {
			$prefix = (string) $control['groupPrefix'];
			$font   = self::site_font( $prefix, $settings, $f['all'] );
			if ( $font ) {
				$shown = self::shown( $control, $font[ 'typography_' . substr( $key, strlen( $prefix ) ) ] ?? null );
				return '' !== $shown ? $shown . ' (tipografía del sitio)' : '';
			}
		}
		if ( self::blank( $value ) && 'desktop' === $device ) {
			$value = $control['default'] ?? null;
		}
		return self::shown( $control, $value );
	}

	/** ¿Sin valor? (también un deslizador o un relleno sin números). */
	private static function blank( $value ) {
		if ( is_array( $value ) ) {
			return '' === implode( '', array_map( 'strval', array_filter( array_intersect_key( $value, array_flip( array( 'size', 'top', 'right', 'bottom', 'left', 'column', 'row' ) ) ), 'is_scalar' ) ) );
		}
		return null === $value || '' === $value;
	}

	/** Un valor guardado como texto corto («13px», «10px 20px», «center»). */
	public static function shown( array $control, $value ) {
		if ( self::blank( $value ) ) {
			return '';
		}
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? Digitalisimo_AI_Assistant_Tools::clip( (string) $value, 60 ) : '';
		}
		$unit = is_string( $value['unit'] ?? null ) && preg_match( '/^[a-z%]{1,6}$/', $value['unit'] ) ? $value['unit'] : 'px';
		if ( isset( $value['size'] ) && ! isset( $value['column'] ) ) {
			return $value['size'] . $unit;
		}
		$sides = isset( $value['column'] ) || isset( $value['row'] ) ? array( 'row', 'column' ) : array( 'top', 'right', 'bottom', 'left' );
		$parts = array();
		foreach ( $sides as $side ) {
			$parts[] = ( '' === (string) ( $value[ $side ] ?? '' ) ? '0' : (string) $value[ $side ] ) . $unit;
		}
		if ( 1 === count( array_unique( $parts ) ) ) {
			return $parts[0];
		}
		if ( 4 === count( $parts ) && $parts[0] === $parts[2] && $parts[1] === $parts[3] ) {
			$parts = array_slice( $parts, 0, 2 );
		}
		return implode( ' ', $parts );
	}

	/** Las unidades del control sin `custom` (admite CSS). */
	private static function units( array $control ) {
		$units = array_values( array_intersect( array_map( 'strval', (array) ( $control['size_units'] ?? array() ) ), array_keys( self::MAX ) ) );
		return $units ? $units : array( 'px' );
	}

	private static function options( array $control ) {
		$out = array();
		foreach ( (array) ( $control['options'] ?? array() ) as $key => $option ) {
			$out[] = (string) $key;
		}
		return $out;
	}

	private static function accepts( array $control ) {
		switch ( $control['type'] ) {
			case 'color':
				return 'color';
			case 'switcher':
				return 'true o false';
			case 'choose':
			case 'select':
				return implode( ' | ', array_filter( self::options( $control ), 'strlen' ) );
			case 'number':
				return 'número';
			case 'dimensions':
				return 'arriba derecha abajo izquierda (' . implode( ' ', self::units( $control ) ) . ')';
			case 'gaps':
				return 'entre filas y entre columnas (' . implode( ' ', self::units( $control ) ) . ')';
		}
		return 'medida (' . implode( ' ', self::units( $control ) ) . ')';
	}

	/* ------------------------------------------------------------------ */
	/* El cambio.                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Los ajustes nuevos de un elemento con esos cambios [{key, value, device}], sin escribir nada.
	 *
	 * @return array|WP_Error `after` (los ajustes) y `done` (cada cambio, para la tarjeta).
	 */
	public static function change( array $el, array $fields, array $changes ) {
		$before = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$after  = $before;
		$done   = array();
		foreach ( $changes as $change ) {
			$change = is_array( $change ) ? $change : array();
			if ( ! array_key_exists( 'value', $change ) || array_key_exists( 'find', $change ) || array_key_exists( 'replace', $change ) || ! is_string( $change['key'] ?? null ) ) {
				return self::error( 'bad_change', 'Cada cambio de diseño lleva key (como la da read_style), value y, si es sólo para un dispositivo, device.' );
			}
			$device = strtolower( trim( is_scalar( $change['device'] ?? null ) ? (string) $change['device'] : '' ) );
			$name   = trim( $change['key'] );
			if ( ! isset( $fields[ $name ] ) && preg_match( '/^(.+)_(tablet|mobile)$/', $name, $m ) && isset( $fields[ $m[1] ] ) && ( '' === $device || $device === $m[2] ) ) {
				$name   = $m[1];
				$device = $m[2];
			}
			$device = '' === $device ? 'desktop' : ( self::DEVICE_WORDS[ $device ] ?? '' );
			if ( ! isset( $fields[ $name ] ) ) {
				return self::error( 'unknown_key', 'Aquí no se cambia «' . Digitalisimo_AI_Assistant_Tools::clip( $name, 60 ) . '»: usa las claves que da action read_style de esa pieza.' );
			}
			if ( ! in_array( $device, $fields[ $name ]['devices'], true ) ) {
				return self::error( 'bad_device', $name . ': ese ajuste es el mismo en todos los dispositivos; mándalo sin device.' );
			}
			$control = $fields[ $name ]['control'];
			$all     = $fields[ $name ]['all'];
			$key     = 'desktop' === $device ? $name : $name . '_' . $device;
			$old     = self::current( $name, $device, $after, $fields[ $name ] );
			$value   = self::normalize( $name, $control, $change['value'], $after[ $key ] ?? null );
			if ( is_wp_error( $value ) ) {
				return new WP_Error( $value->get_error_code(), $name . ': ' . $value->get_error_message(), $value->get_error_data() );
			}
			if ( null !== $value['value'] || '' !== $value['global'] ) {
				if ( 'typography' === ( $control['groupType'] ?? '' ) ) {
					self::own_font( $after, (string) $control['groupPrefix'], $all );
				}
				foreach ( self::switches( $name, $control, $all ) as $switch => $on ) {
					if ( empty( $after[ $switch ] ) ) {
						$after[ $switch ] = $on;
					}
				}
			}
			if ( null === $value['value'] ) {
				unset( $after[ $key ] );
			} elseif ( ! array_key_exists( $key, $after ) || self::shown( $control, $after[ $key ] ) !== self::shown( $control, $value['value'] ) || self::blank( $after[ $key ] ) ) {
				$after[ $key ] = $value['value'];
			}
			// Un color del sitio manda sobre el valor guardado; un dato dinámico, también: se quitan para que lo nuevo se vea.
			foreach ( array( '__globals__' => $value['global'], '__dynamic__' => '' ) as $map => $new ) {
				if ( '' !== $new ) {
					$after[ $map ]         = is_array( $after[ $map ] ?? null ) ? $after[ $map ] : array();
					$after[ $map ][ $key ] = $new;
				} elseif ( isset( $after[ $map ][ $key ] ) ) {
					unset( $after[ $map ][ $key ] );
					if ( ! $after[ $map ] ) {
						unset( $after[ $map ] );
					}
				}
			}
			$done[] = array( 'key' => $name, 'device' => $device, 'control' => $control, 'many' => count( $fields[ $name ]['devices'] ) > 1, 'old' => $old, 'field' => $fields[ $name ] );
		}
		foreach ( $done as $n => $c ) {
			// Con todo ya puesto: ¿ese ajuste cuenta para algo? (el ancho a mano de un contenedor sólo vale a lo ancho).
			if ( ! Digitalisimo_AI_Classic_Content::visible( $c['control'], $after, $c['field']['all'] ) ) {
				return self::error( 'hidden', $c['key'] . ' no hace nada con la configuración actual de esa pieza' . self::needs( $c['control'] ) . '. No cambié nada.' );
			}
			$done[ $n ]['new'] = self::current( $c['key'], $c['device'], $after, $c['field'] );
			unset( $done[ $n ]['field'] );
		}
		return array( 'after' => $after, 'done' => $done );
	}

	/** « (depende de content_width: full)». */
	private static function needs( array $control ) {
		$out = array();
		foreach ( (array) ( $control['condition'] ?? array() ) as $key => $value ) {
			$out[] = preg_replace( '/!$/', ' distinto de', (string) $key ) . ': ' . ( is_array( $value ) ? implode( ' o ', array_map( 'strval', $value ) ) : ( '' === (string) $value ? 'vacío' : (string) $value ) );
		}
		return $out ? ' (depende de ' . Digitalisimo_AI_Assistant_Tools::clip( implode( '; ', $out ), 160 ) . '; si lo quieres, mándalo en el mismo cambio)' : '';
	}

	/**
	 * Un grupo que usa la tipografía del sitio pasa a tener la suya: se copian sus demás campos (familia, grosor…) para que
	 * sólo cambie lo pedido, como hace el editor.
	 */
	private static function own_font( array &$settings, $prefix, array $all ) {
		$font   = self::site_font( $prefix, $settings, $all );
		$switch = $prefix . 'typography';
		if ( $font ) {
			foreach ( $font as $key => $value ) {
				$name = 0 === strpos( (string) $key, 'typography_' ) && 'typography_typography' !== $key ? $prefix . substr( $key, strlen( 'typography_' ) ) : '';
				if ( '' !== $name && isset( $all[ (string) preg_replace( '/_(tablet|mobile)$/', '', $name ) ] ) && ! self::blank( $value ) && self::blank( $settings[ $name ] ?? null ) ) {
					$settings[ $name ] = $value;
				}
			}
		}
		if ( isset( $settings['__globals__'][ $switch ] ) ) {
			unset( $settings['__globals__'][ $switch ] );
			if ( ! $settings['__globals__'] ) {
				unset( $settings['__globals__'] );
			}
		}
	}

	/**
	 * Lo mismo para quien manda los ajustes por su clave (`digitalisimo-ia/page-widgets`): si se pide un campo de una
	 * tipografía que hoy es la del sitio, el constructor no lo aplicaría. Devuelve lo que hay que mandar además para que
	 * cuente: el grupo en propio y sus demás campos como están en el sitio. Nada si el grupo ya es propio o si el mismo
	 * cambio dice qué tipografía usar.
	 *
	 * @return array Clave => valor (con `__globals__` a null para la que se suelta).
	 */
	public static function own_fonts( array $wanted, array $controls, array $current ) {
		$out = array();
		foreach ( $wanted as $key => $value ) {
			$control = $controls[ $key ] ?? null;
			$prefix  = is_array( $control ) && 'typography' === ( $control['groupType'] ?? '' ) ? (string) ( $control['groupPrefix'] ?? '' ) : '';
			$switch  = $prefix . 'typography';
			if ( '' === $prefix || null === $value || $key === $switch || ! isset( $controls[ $switch ] ) || array_key_exists( $switch, $wanted ) || ! empty( $wanted['__globals__'][ $switch ] ) || isset( $out[ $switch ] ) ) {
				continue;
			}
			$linked = ! empty( $current['__globals__'][ $switch ] );
			if ( ! $linked && ! empty( $current[ $switch ] ) ) {
				continue;
			}
			$after = $current;
			self::own_font( $after, $prefix, $controls );
			foreach ( $after as $name => $copied ) {
				if ( '__globals__' !== $name && ! array_key_exists( $name, $current ) && ! array_key_exists( $name, $wanted ) ) {
					$out[ $name ] = $copied;
				}
			}
			$out[ $switch ] = 'custom';
			if ( $linked ) {
				$out['__globals__'][ $switch ] = null;
			}
		}
		return $out;
	}

	/**
	 * El valor en la forma que guarda el constructor, comprobado contra el control.
	 *
	 * @return array|WP_Error `value` (null: como de fábrica) y `global` (la referencia a un color del sitio, o '').
	 */
	private static function normalize( $name, array $control, $value, $old ) {
		$type = (string) $control['type'];
		$out  = array( 'value' => null, 'global' => '' );
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
			return $out;
		}
		if ( 'switcher' === $type ) {
			$yes = in_array( is_string( $value ) ? strtolower( trim( $value ) ) : $value, array( true, 1, '1', 'true', 'yes', 'si', 'sí', 'on', strtolower( (string) ( $control['return_value'] ?? 'yes' ) ) ), true );
			if ( ! $yes && ! in_array( is_string( $value ) ? strtolower( trim( $value ) ) : $value, array( false, 0, '0', 'false', 'no', 'off' ), true ) ) {
				return self::error( 'bad_value', 'el valor es true o false.' );
			}
			$out['value'] = $yes ? (string) ( $control['return_value'] ?? 'yes' ) : '';
			return $out;
		}
		if ( 'color' === $type ) {
			return self::color( $value );
		}
		if ( in_array( $type, array( 'choose', 'select' ), true ) ) {
			$options = self::options( $control );
			$pick    = is_scalar( $value ) ? trim( (string) $value ) : '';
			// La alineación tiene dos vocabularios según el widget: izquierda y derecha, o inicio y final.
			$twin    = array( 'left' => 'start', 'start' => 'left', 'right' => 'end', 'end' => 'right', 'flex-start' => 'start', 'flex-end' => 'end' );
			if ( ! in_array( $pick, $options, true ) && isset( $twin[ $pick ] ) && in_array( $twin[ $pick ], $options, true ) ) {
				$pick = $twin[ $pick ];
			}
			if ( ! in_array( $pick, $options, true ) ) {
				return self::error( 'bad_value', '«' . Digitalisimo_AI_Assistant_Tools::clip( $pick, 40 ) . '» no es una de sus opciones (' . implode( ', ', array_filter( $options, 'strlen' ) ) . ').' );
			}
			$out['value'] = $pick;
			return $out;
		}
		$is_font = 'typography' === ( $control['groupType'] ?? '' ) && preg_match( '/font_size$/', $name );
		$minus   = preg_match( '/margin|letter_spacing/', $name ) || (float) ( $control['range']['px']['min'] ?? 0 ) < 0;
		if ( 'number' === $type ) {
			if ( ! is_numeric( $value ) || (float) $value < 0 || (float) $value > self::MAX['px'] ) {
				return self::error( 'bad_value', 'el valor es un número.' );
			}
			$out['value'] = $value + 0;
			return $out;
		}
		$units = self::units( $control );
		$unit  = is_array( $old ) && ! self::blank( $old ) && in_array( $old['unit'] ?? '', $units, true ) ? $old['unit'] : ( in_array( 'px', $units, true ) ? 'px' : $units[0] );
		if ( 'slider' === $type ) {
			$one = self::measure( is_array( $value ) ? ( $value['size'] ?? '' ) . ( $value['unit'] ?? '' ) : $value, $unit, $units, $minus );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			if ( $is_font && $one[0] < ( self::MIN_FONT[ $one[1] ] ?? 0 ) ) {
				return self::error( 'bad_value', 'una letra de ' . $one[0] . $one[1] . ' no se puede leer (mínimo ' . ( self::MIN_FONT[ $one[1] ] ?? 0 ) . $one[1] . ').' );
			}
			$out['value'] = array( 'unit' => $one[1], 'size' => $one[0], 'sizes' => array() );
			return $out;
		}
		// dimensions (cuatro lados) y gaps (filas y columnas), como en CSS: «10px», «10px 20px», «1px 2px 3px 4px» o un objeto.
		$sides = 'gaps' === $type ? array( 'row', 'column' ) : array( 'top', 'right', 'bottom', 'left' );
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $sides as $side ) {
				$had     = is_array( $old ) && ( $old['unit'] ?? $unit ) === ( $value['unit'] ?? $unit ) ? (string) ( $old[ $side ] ?? '' ) : '';
				$own     = is_scalar( $value[ $side ] ?? null ) ? (string) $value[ $side ] : $had;
				$parts[] = ( '' === $own ? '0' : $own ) . ( is_numeric( '' === $own ? '0' : $own ) ? (string) ( $value['unit'] ?? $unit ) : '' );
			}
		} else {
			$parts = is_scalar( $value ) ? (array) preg_split( '/\s+/', trim( (string) $value ) ) : array();
			if ( 'gaps' === $type ) {
				$parts = 1 === count( $parts ) ? array( $parts[0], $parts[0] ) : $parts;
			} else {
				$parts = 1 === count( $parts ) ? array_fill( 0, 4, $parts[0] ) : ( 2 === count( $parts ) ? array( $parts[0], $parts[1], $parts[0], $parts[1] ) : $parts );
			}
		}
		if ( count( $parts ) !== count( $sides ) ) {
			return self::error( 'bad_value', 'faltan medidas: una para todo, o ' . ( 'gaps' === $type ? 'dos (entre filas y entre columnas)' : 'dos (arriba y abajo, lados) o cuatro (arriba, derecha, abajo, izquierda)' ) . '.' );
		}
		// Un 0 sin unidad vale con cualquiera; las demás medidas van todas en la misma.
		foreach ( $parts as $part ) {
			if ( preg_match( '/[a-z%]+$/i', (string) $part, $m ) ) {
				$unit = strtolower( $m[0] );
				break;
			}
		}
		$new = array( 'unit' => $unit );
		foreach ( $sides as $i => $side ) {
			$one = self::measure( $parts[ $i ], $unit, $units, $minus );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			if ( $one[1] !== $unit ) {
				return self::error( 'bad_value', 'todas las medidas van en la misma unidad.' );
			}
			$new[ $side ] = (string) $one[0];
		}
		$new['isLinked'] = 1 === count( array_unique( array_intersect_key( $new, array_flip( $sides ) ) ) );
		$out['value']    = $new;
		return $out;
	}

	/** «13px», «13» o 13 → [13, 'px'], con una unidad del control y un tamaño razonable. */
	private static function measure( $raw, $unit, array $units, $minus ) {
		$text = is_scalar( $raw ) && ! is_bool( $raw ) ? strtolower( str_replace( ',', '.', trim( (string) $raw ) ) ) : '';
		if ( ! preg_match( '/^(-?\d{1,5}(?:\.\d{1,3})?)\s*([a-z%]*)$/', $text, $m ) ) {
			return self::error( 'bad_value', 'es una medida, por ejemplo 13px (' . implode( ', ', $units ) . ').' );
		}
		$unit = '' !== $m[2] ? $m[2] : $unit;
		$size = $m[1] + 0;
		if ( ! in_array( $unit, $units, true ) ) {
			return self::error( 'bad_value', 'la unidad «' . $unit . '» no vale aquí (' . implode( ', ', $units ) . ').' );
		}
		if ( $size < 0 && ! $minus ) {
			return self::error( 'bad_value', 'no puede ser menos que cero.' );
		}
		if ( abs( $size ) > self::MAX[ $unit ] ) {
			return self::error( 'bad_value', $size . $unit . ' es demasiado (máximo ' . self::MAX[ $unit ] . $unit . ').' );
		}
		return array( $size, $unit );
	}

	/** Un color: el id o el nombre de uno del sitio (queda ligado a él), o #hex, rgb() o rgba(). */
	private static function color( $value ) {
		$raw  = is_array( $value ) ? ( $value['global'] ?? ( $value['id'] ?? ( $value['color'] ?? '' ) ) ) : $value;
		$raw  = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		$site = self::site()['colors'];
		$name = strtolower( (string) preg_replace( '#^globals/colors\?id=#', '', $raw ) );
		foreach ( $site as $id => $row ) {
			if ( $name === strtolower( (string) $id ) || $name === strtolower( (string) $row['nombre'] ) || ( '#' === substr( $name, 0, 1 ) && $name === strtolower( (string) $row['color'] ) ) ) {
				return array( 'value' => '', 'global' => 'globals/colors?id=' . $id );
			}
		}
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $raw ) || preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d{1,3})\s*)?\)$/i', $raw ) ) {
			return array( 'value' => $raw, 'global' => '' );
		}
		return self::error( 'bad_value', 'es un color: #1a2b3c, rgba(0,0,0,.5) o el id de uno del sitio' . ( $site ? ' (' . implode( ', ', array_slice( array_keys( $site ), 0, 12 ) ) . ')' : '' ) . '.' );
	}

	/* ------------------------------------------------------------------ */
	/* ¿Cabe el menú?                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que ocupan, más o menos, los enlaces de un menú horizontal en una sola línea con esos ajustes, para el modelo: así
	 * baja la letra o los espacios lo que hace falta. '' si no es un menú o no se sabe.
	 */
	public static function menu_note( array $el, array $settings, array $fields ) {
		if ( 'nav-menu' !== self::type( $el ) || ! function_exists( 'wp_get_nav_menu_items' ) || ! isset( $fields['menu_typography_font_size'] ) || 'horizontal' !== ( $settings['layout'] ?? 'horizontal' ) ) {
			return '';
		}
		$menu  = $settings['menu'] ?? ( $fields['menu_typography_font_size']['all']['menu']['default'] ?? '' );
		$items = '' !== (string) $menu ? wp_get_nav_menu_items( $menu ) : array();
		$px    = function ( $name, $default ) use ( $settings, $fields ) {
			$text = isset( $fields[ $name ] ) ? self::current( $name, 'desktop', $settings, $fields[ $name ] ) : '';
			return preg_match( '/^(\d+(?:\.\d+)?)(px|r?em)/', $text, $m ) ? $m[1] * ( 'px' === $m[2] ? 1 : 16 ) : $default;
		};
		$size  = $px( 'menu_typography_font_size', 16 );
		$chars = 0;
		$top   = 0;
		$subs  = array();
		foreach ( (array) $items as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			if ( (int) ( $item->menu_item_parent ?? 0 ) ) {
				$subs[ (int) $item->menu_item_parent ] = true;
				continue;
			}
			++$top;
			$chars += mb_strlen( wp_strip_all_tags( (string) ( $item->title ?? '' ) ), 'UTF-8' );
		}
		if ( ! $top ) {
			return '';
		}
		$wide  = 'uppercase' === ( $settings['menu_typography_text_transform'] ?? '' ) ? 0.68 : 0.55;
		$total = $chars * $size * $wide + $top * 2 * $px( 'padding_horizontal_menu_item', 20 ) + ( $top - 1 ) * $px( 'menu_space_between', 0 ) + count( $subs ) * ( 10 + $size * 0.6 );
		return 'En una sola línea, los ' . $top . ' enlaces de este menú ocupan más o menos ' . ( 10 * (int) ceil( $total / 10 ) ) . ' px de ancho en computadora (letra de ' . $size . ' px). Si su espacio es menor, baja menu_typography_font_size, padding_horizontal_menu_item o menu_space_between en el mismo cambio. menu_nowrap sólo cuenta en computadora: en tableta y celular el menú ' . ( 'none' === ( $settings['dropdown'] ?? 'tablet' ) ? 'no tiene botón y pasa a otra fila si no cabe' : 'sale detrás de su botón o pasa a otra fila si no cabe' ) . '.';
	}

	/* ------------------------------------------------------------------ */
	/* En llano.                                                            */
	/* ------------------------------------------------------------------ */

	/** Qué es ese ajuste: «Menú principal · Separación». */
	private static function label( $name, array $control ) {
		$parts = array_filter( array( (string) ( $control['digi_section'] ?? '' ), (string) ( $control['label'] ?? '' ) ), 'strlen' );
		return Digitalisimo_AI_Assistant_Tools::clip( implode( ' · ', array_unique( $parts ) ), 70 );
	}

	const WEIGHTS = array( '100' => 'muy delgada', '200' => 'muy delgada', '300' => 'delgada', '400' => 'normal', 'normal' => 'normal', '500' => 'mediana', '600' => 'seminegrita', '700' => 'negrita', 'bold' => 'negrita', '800' => 'muy gruesa', '900' => 'muy gruesa' );
	const CASES   = array( 'uppercase' => 'en mayúsculas', 'lowercase' => 'en minúsculas', 'capitalize' => 'con mayúscula al inicio de cada palabra', 'none' => 'tal como se escribió' );
	/** Las palabras de las opciones de alineación y disposición. */
	const PLACES  = array( 'left' => 'a la izquierda', 'start' => 'a la izquierda', 'flex-start' => 'al inicio', 'center' => 'al centro', 'right' => 'a la derecha', 'end' => 'a la derecha', 'flex-end' => 'al final', 'justify' => 'de lado a lado', 'stretch' => 'de lado a lado', 'space-between' => 'repartido de lado a lado', 'space-around' => 'repartido', 'space-evenly' => 'repartido' );

	/** «13px» → «13 px»; «#fff (color del sitio «Texto», id text)» → «color «Texto» del sitio». */
	private static function value_words( $shown ) {
		if ( preg_match( '/\(color del sitio «([^»]*)»/u', $shown, $m ) ) {
			return 'el color «' . $m[1] . '» de tu sitio';
		}
		$shown = (string) preg_replace( '/ \((?:tipografía|color) del sitio[^)]*\)/u', '', $shown );
		return (string) preg_replace( '/(\d)(px|em|rem|vw|vh)\b/', '$1 $2', $shown );
	}

	/** Un cambio en palabras: [`how` | `with`, la frase]. `how`: «en una sola línea»; `with`: «letra de 13 px». */
	private static function phrase( array $c, array $all_changes ) {
		$name = (string) $c['key'];
		$new  = (string) $c['new'];
		$raw  = self::value_words( $new );
		$was  = '' !== $c['old'] && $c['old'] !== $new ? ' (antes ' . self::value_words( (string) $c['old'] ) . ')' : '';
		$part = preg_match( '/dropdown/', $name ) && 'dropdown' !== $name ? ' de los submenús' : '';
		$when = preg_match( '/hover/', $name ) ? ' al pasar el ratón' : ( preg_match( '/active/', $name ) ? ' en la página en que está la persona' : '' );
		$dev  = '';
		if ( 'desktop' !== $c['device'] ) {
			$dev = ' en ' . self::DEVICES[ $c['device'] ];
		} elseif ( $c['many'] && array_filter( $all_changes, function ( $o ) use ( $c ) { return $o['key'] === $c['key'] && 'desktop' !== $o['device']; } ) ) {
			$dev = ' en ' . self::DEVICES['desktop'];
		}
		$tail = $part . $when . $dev;
		if ( preg_match( '/^hide_(desktop|tablet|mobile)$/', $name, $m ) ) {
			return array( 'how', ( '' !== $new ? 'escondido' : 'a la vista' ) . ' en ' . self::DEVICES[ $m[1] ] );
		}
		if ( 'menu_nowrap' === $name ) {
			return array( 'how', '' !== $new ? 'en una sola línea en computadora' : 'en varias líneas cuando no quepa' );
		}
		if ( 'flex_wrap' === $name ) {
			return array( 'how', ( 'nowrap' === $new ? 'con todo en una sola fila' : 'en varias filas cuando no quepa' ) . $dev );
		}
		if ( 'flex_direction' === $name || 'layout' === $name ) {
			$ways = array( 'horizontal' => 'en horizontal', 'vertical' => 'en vertical', 'dropdown' => 'detrás de un botón', 'row' => 'en fila', 'row-reverse' => 'en fila, al revés', 'column' => 'uno debajo de otro', 'column-reverse' => 'uno debajo de otro, al revés' );
			if ( isset( $ways[ $new ] ) ) {
				return array( 'how', $ways[ $new ] . $dev );
			}
		}
		if ( 'dropdown' === $name ) {
			$from = array( 'tablet' => 'con el botón de menú en tableta y celular', 'mobile' => 'con el botón de menú sólo en celular', 'none' => 'sin botón de menú en celular' );
			return array( 'how', $from[ $new ] ?? 'con otro punto para el botón de menú' );
		}
		if ( isset( self::PLACES[ $new ] ) && preg_match( '/align|justify|position/', $name ) ) {
			$what = preg_match( '/^toggle/', $name ) ? 'el botón de menú ' : ( preg_match( '/icon/', $name ) ? 'los íconos ' : '' );
			return '' !== $what ? array( 'with', $what . self::PLACES[ $new ] . $dev ) : array( 'how', ( 'justify' === $new ? '' : 'alineado ' ) . self::PLACES[ $new ] . $dev );
		}
		if ( '' === $new ) {
			$raw = 'el valor de fábrica';
			$was = '';
		}
		if ( 'typography' === ( $c['control']['groupType'] ?? '' ) ) {
			$field = substr( $name, strlen( (string) $c['control']['groupPrefix'] ) );
			if ( 'font_size' === $field ) {
				return array( 'with', '' === $new ? 'el tamaño de letra de fábrica' . $tail : 'letra' . $part . ' de ' . $raw . $when . $dev . $was );
			}
			if ( 'font_weight' === $field ) {
				return array( 'with', 'letra' . $part . ' ' . ( self::WEIGHTS[ $new ] ?? 'de grosor ' . $raw ) . $when . $dev );
			}
			if ( 'text_transform' === $field ) {
				return array( 'with', 'letra' . $part . ' ' . ( self::CASES[ $new ] ?? 'como de fábrica' ) );
			}
			return array( 'with', ( 'line_height' === $field ? 'alto de renglón' : 'separación entre letras' ) . $part . ' de ' . $raw . $when . $dev . $was );
		}
		if ( 'color' === $c['control']['type'] ) {
			$what = preg_match( '/background|_bg/', $name ) ? 'fondo' : ( preg_match( '/border|divider/', $name ) ? 'líneas' : ( preg_match( '/pointer/', $name ) ? 'la raya de los enlaces' : ( preg_match( '/icon|toggle/', $name ) ? 'íconos' : 'letra' ) ) );
			return array( 'with', $what . $part . ' en ' . $raw . $when . $was );
		}
		$names = array(
			'/^padding_horizontal/'                 => 'espacio a los lados de cada enlace',
			'/^padding_vertical/'                   => 'espacio arriba y abajo de cada enlace',
			'/padding/'                             => 'espacio por dentro',
			'/margin/'                              => 'espacio alrededor',
			'/radius/'                              => 'esquinas redondeadas',
			'/border.*width|divider_weight/'        => 'grosor de línea',
			'/space_between|spacing|gap|space/'     => 'separación',
			'/icon.*size|toggle_size/'              => 'íconos',
			'/height/'                              => 'alto',
			'/width|_inline_size/'                  => 'ancho',
			'/size/'                                => 'tamaño',
		);
		$fixed = array( 'full' => 'a todo lo ancho', 'boxed' => 'con el ancho normal del sitio', 'inherit' => 'a todo lo ancho', 'auto' => 'con el ancho justo de su contenido', 'initial' => 'con un ancho a la medida' );
		if ( isset( $fixed[ $new ] ) && preg_match( '/width/', $name ) ) {
			return array( 'how', $fixed[ $new ] . $dev );
		}
		foreach ( $names as $pattern => $words ) {
			if ( preg_match( $pattern, $name ) && ( '' === $new || preg_match( '/\d/', $new ) ) ) {
				return array( 'with', $words . $part . ( '' === $new ? ' como de fábrica' : ' de ' . $raw . ( '_inline_size' === $name ? ' %' : '' ) ) . $when . $dev . $was );
			}
		}
		$label = (string) ( $c['control']['label'] ?? '' );
		return array( 'with', ( '' !== $label ? '«' . Digitalisimo_AI_Assistant_Tools::clip( $label, 40 ) . '»' : 'un ajuste de diseño' ) . $part . ' en «' . $raw . '»' . $dev );
	}

	/** «poner el menú en una sola línea, con letra de 13 px (antes 18 px)». */
	public static function sentence( array $el, array $done ) {
		$how  = array();
		$with = array();
		foreach ( array_slice( $done, 0, 8 ) as $c ) {
			list( $kind, $text ) = self::phrase( $c, $done );
			if ( 'how' === $kind ) {
				$how[] = $text;
			} else {
				$with[] = $text;
			}
		}
		if ( count( $done ) > 8 ) {
			$with[] = 'otros ' . ( count( $done ) - 8 ) . ' ajustes';
		}
		$join = function ( array $parts ) {
			$last = array_pop( $parts );
			return $parts ? implode( ', ', $parts ) . ' y ' . $last : (string) $last;
		};
		$text = 'poner ' . self::noun( $el );
		$text .= $how ? ' ' . $join( $how ) : '';
		return $text . ( $with ? ( $how ? ', ' : ' ' ) . 'con ' . $join( $with ) : '' );
	}

	/** Las filas de «Ver detalles»: qué ajuste, su valor nuevo y el de antes, con la muestra si es un color. */
	public static function details( array $done ) {
		$rows = array();
		foreach ( $done as $c ) {
			$label = trim( (string) ( $c['control']['digi_section'] ?? '' ) );
			$own   = trim( (string) ( $c['control']['label'] ?? '' ) );
			$label = Digitalisimo_AI_Assistant_Tools::clip( '' !== $own && $own !== $label ? trim( $label . ', ' . $own, ', ' ) : ( '' !== $label ? $label : 'Ajuste' ), 80 );
			$value = 'switcher' === $c['control']['type'] ? ( '' !== $c['new'] ? 'sí' : 'no' ) : ( '' !== $c['new'] ? self::value_words( (string) $c['new'] ) : 'como de fábrica' );
			$value .= 'switcher' !== $c['control']['type'] && '' !== $c['old'] && $c['old'] !== $c['new'] ? ' (antes ' . self::value_words( (string) $c['old'] ) . ')' : '';
			$row   = array( $label . ( $c['many'] ? ' en ' . self::DEVICES[ $c['device'] ] : '' ), $value );
			if ( 'color' === $c['control']['type'] && preg_match( '/^#[0-9a-f]{6}\b/i', (string) $c['new'], $m ) ) {
				$row[] = $m[0];
			}
			$rows[] = $row;
		}
		return $rows;
	}
}
