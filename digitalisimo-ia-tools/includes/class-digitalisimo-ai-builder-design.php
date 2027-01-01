<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-builder-tool.php';
require_once __DIR__ . '/class-digitalisimo-ai-popup-rules.php';

/**
 * Los ajustes generales de diseño del constructor (su «kit») y los de cada página, desde el Asistente y el MCP
 * (`digitalisimo-ia/builder-design`; docs/ASSISTANT.md, «El diseño general»):
 *
 * - `get`: sin nada más, el resumen del sitio (colores y tipografías globales con cuántas páginas los usan, botones, pantallas,
 *   mantenimiento y las pestañas que hay); con `tab`, `section`, `control` o `search`, el esquema real y los valores. Con
 *   `post_id`, los ajustes de esa página.
 * - `set`: cambia ajustes del sitio (se ve en cuanto se guarda) o, con `post_id`, los de esa página. Las listas globales
 *   (`system_colors`, `custom_colors`, `system_typography`, `custom_typography`) van fila por fila, por su `_id`: las que no
 *   se mandan se quedan; `{"_id": …, "_remove": true}` quita una propia.
 * - `maintenance`: la página de mantenimiento o «próximamente».
 * - `undo`: regresa cualquiera de esos cambios, y también los de variables, clases y estilos de fábrica
 *   (Digitalisimo_AI_Builder_Globals), si nadie los tocó después.
 *
 * El esquema y la validación son los de los widgets (Digitalisimo_AI_Widget_Schema), sobre los controles que el propio
 * documento registra. Escribe con `Document::save()` (así corren el CSS, los puntos de quiebre y las cachés) y después deja
 * la meta EXACTAMENTE como el plan: el constructor recalcula lo suyo, y nada más puede cambiar. Lo pendiente de otras
 * personas lo cuida Digitalisimo_AI_Pending_Guard.
 */
final class Digitalisimo_AI_Builder_Design extends Digitalisimo_AI_Builder_Tool {
	const NAME        = 'digitalisimo-ia/builder-design';
	const CHANGES     = 'digitalisimo_ai_builder_design_changes';
	const ERR         = 'digitalisimo_ia_builder_design_';
	const ACTIONS     = array( 'set', 'maintenance', 'undo' );
	const READS       = array( 'get' );
	const WHAT        = 'diseño general';
	const KEYS        = array(
		'get'         => array( 'post_id', 'tab', 'section', 'control', 'search', 'desde' ),
		'set'         => array( 'post_id', 'settings' ),
		'maintenance' => array( 'mode', 'template', 'who', 'roles' ),
		'undo'        => array( 'change_id' ),
	);
	const META     = '_elementor_page_settings';
	const LISTS    = array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' );
	/** Lo que el kit copia de WordPress o de la tienda: tiene su propia herramienta. */
	const OTHERS   = array(
		'/^site_(name|description)$/'  => 'El nombre y la descripción del sitio van con digitalisimo-ia/site-settings.',
		'/^site_(logo|favicon)$/'      => 'El logo y el ícono del sitio van con digitalisimo-ia/site-identity.',
		'/^woocommerce_.*_page_id$/'   => 'Las páginas de la tienda van con las herramientas de la tienda.',
		'/^post_(title|status|name|excerpt|featured_image|password)$|^menu_order$|^comment_status$/' => 'El título, el estado, la dirección y lo demás de la entrada van con digitalisimo-ia/post-manage.',
		'/^viewport_(md|lg)$/'         => 'Ese dato lo calcula el constructor: cambia viewport_mobile o viewport_tablet.',
	);
	/** Textos que el constructor mete tal cual en el CSS de todo el sitio, y lo que admiten: nada que cierre una regla. */
	const IN_CSS   = array(
		'page_title_selector'         => 'selector', // Digitalisimo_AI_Widget_Schema::is_css_selector()
		'stretched_section_container' => 'selector',
		'default_generic_fonts'       => '/^[\p{L}\p{M}\p{N} ,._-]{0,200}$/u',
	);
	const SCREENS  = array( 'mobile' => 'celular', 'mobile_extra' => 'celular grande', 'tablet' => 'tableta', 'tablet_extra' => 'tableta grande', 'laptop' => 'portátil', 'widescreen' => 'pantalla grande' );
	const WIDTHS   = array( 'mobile' => 767, 'mobile_extra' => 880, 'tablet' => 1024, 'tablet_extra' => 1200, 'laptop' => 1366, 'widescreen' => 2400 );
	const TABS     = array(
		'global-colors' => 'colores globales', 'global-typography' => 'tipografías globales', 'theme-style-typography' => 'textos, títulos y enlaces', 'theme-style-buttons' => 'botones', 'theme-style-images' => 'imágenes', 'theme-style-form-fields' => 'campos de formulario', 'settings-background' => 'fondo del sitio', 'settings-layout' => 'ancho, espaciado y puntos de quiebre', 'settings-lightbox' => 'imágenes ampliadas (lightbox)', 'settings-page-transitions' => 'transiciones', 'settings-custom-css' => 'CSS de todo el sitio',
	);
	const OPTION   = 'elementor_maintenance_mode_';
	const MODES    = array( 'off' => '', 'coming_soon' => 'coming_soon', 'maintenance' => 'maintenance' );

	public static function definition() {
		return self::ability(
			'Diseño general del sitio',
			'Los ajustes generales de diseño del constructor, que valen para todo el sitio: colores y tipografías globales, títulos, botones, imágenes, formularios, fondo, ancho, espaciado, puntos de quiebre, CSS y la página de mantenimiento; y, con post_id, los de una página (plantilla, fondo, relleno, ocultar título, CSS). get: el resumen (con cuántas páginas usan cada color) o, con tab, section, control o search, los ajustes y sus valores. set: settings {clave: valor} sólo con lo que cambia (null lo quita); en system_colors, custom_colors, system_typography y custom_typography van sólo las filas que cambian, con su _id ({"_id","_remove":true} quita una propia; sin _id y con title es nueva). maintenance: mode off|coming_soon|maintenance, template, who logged_in|custom, roles. En un sitio ya hecho no cambies colores ni letras que no te pidieron. undo también deshace variables, clases y estilos de fábrica.',
			array(
				'post_id'  => array( 'type' => 'integer', 'minimum' => 1 ),
				'settings' => array( 'type' => 'object' ),
				'tab'      => array( 'type' => 'string', 'maxLength' => 60 ),
				'section'  => array( 'type' => 'string', 'maxLength' => 80 ),
				'control'  => array( 'type' => 'string', 'maxLength' => 120 ),
				'search'   => array( 'type' => 'string', 'maxLength' => 80 ),
				'desde'    => array( 'type' => 'integer', 'minimum' => 0 ),
				'mode'     => array( 'type' => 'string', 'enum' => array_keys( self::MODES ) ),
				'template' => array( 'type' => array( 'integer', 'string' ) ),
				'who'      => array( 'type' => 'string', 'enum' => array( 'logged_in', 'custom' ) ),
				'roles'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'maxItems' => 30 ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Quién puede.                                                         */
	/* ------------------------------------------------------------------ */

	protected static function can( $action, array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( ! self::plugin() ) {
			return self::no_builder();
		}
		if ( 'maintenance' === $action ) {
			return current_user_can( 'manage_options' ) ? true : self::forbidden( 'La página de mantenimiento sólo la cambia quien administra el sitio.' );
		}
		if ( 'undo' === $action ) {
			return current_user_can( 'edit_posts' ) ? true : self::forbidden( 'Tu usuario no puede cambiar el diseño del sitio.' );
		}
		$doc = self::doc( $input['post_id'] ?? 0 );
		return is_wp_error( $doc ) ? $doc : true;
	}

	/** El documento: el kit activo o, con número, esa página; el error si no existe o esta persona no puede cambiarlo. */
	private static function doc( $id = 0 ) {
		$plugin = self::plugin();
		if ( ! $plugin ) {
			return self::no_builder();
		}
		$kit_id = isset( $plugin->kits_manager ) ? (int) $plugin->kits_manager->get_active_id() : 0;
		$kit    = ! $id || (int) $id === $kit_id;
		$id     = $kit ? $kit_id : (int) $id;
		$post   = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || in_array( (string) $post->post_status, array( 'trash', 'auto-draft' ), true ) || 'revision' === $post->post_type ) {
			return $kit ? self::error( 'no_kit', 'Este sitio no tiene todavía ajustes generales de diseño: se crean al abrir el constructor una vez.', 409 ) : self::error( 'missing_post', 'No encontré esa página.', 404 );
		}
		if ( $kit ? ! current_user_can( 'edit_theme_options' ) : ! current_user_can( 'edit_post', $id ) ) {
			return self::forbidden( $kit ? 'El diseño general sólo lo cambia quien administra la apariencia del sitio.' : 'Tu usuario no puede editar esa página.' );
		}
		$doc = $plugin->documents->get( $id, false );
		if ( ! $doc || ! method_exists( $doc, 'get_controls' ) || ( ! $kit && 'builder' !== (string) get_post_meta( $id, '_elementor_edit_mode', true ) ) ) {
			return self::error( 'not_builder', 'Esa página no se hizo con el constructor: no tiene estos ajustes.', 409 );
		}
		if ( method_exists( $doc, 'is_editable_by_current_user' ) && ! $doc->is_editable_by_current_user() ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor ahí.' );
		}
		return $doc;
	}

	private static function is_kit( $id ) {
		$plugin = self::plugin();
		return $plugin && isset( $plugin->kits_manager ) && (int) $plugin->kits_manager->get_active_id() === (int) $id;
	}

	/** Lo guardado de verdad en ese documento, sin los valores de fábrica. */
	private static function stored( $id ) {
		$set = get_metadata( 'post', (int) $id, self::META, true );
		return is_array( $set ) ? $set : array();
	}

	/** Los controles del documento, con las listas globales como las pinta el sitio. */
	private static function controls( $doc ) {
		static $memo = array();
		$id = (int) $doc->get_post()->ID;
		if ( ! isset( $memo[ $id ] ) ) {
			$memo[ $id ] = Digitalisimo_AI_Widget_Schema::controls( $doc );
			if ( ! self::is_kit( $id ) && class_exists( '\Elementor\Utils' ) && ! isset( $memo[ $id ]['template'] ) ) {
				unset( $memo[ $id ]['template'] );
			}
		}
		return $memo[ $id ];
	}

	/** Lo guardado más lo que hace falta para leerlo bien: las listas globales de fábrica y la plantilla de la página. */
	private static function values( $id, array $controls ) {
		$set = self::stored( $id );
		if ( self::is_kit( $id ) ) {
			foreach ( array( 'system_colors', 'system_typography' ) as $key ) {
				if ( empty( $set[ $key ] ) && is_array( $controls[ $key ]['default'] ?? null ) ) {
					$set[ $key ] = array_values( $controls[ $key ]['default'] );
				}
			}
		} elseif ( isset( $controls['template'] ) ) {
			$now             = (string) get_metadata( 'post', (int) $id, '_wp_page_template', true );
			$set['template'] = '' !== $now ? $now : 'default';
		}
		return $set;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$doc = self::doc( $input['post_id'] ?? 0 );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$id       = (int) $doc->get_post()->ID;
		$kit      = self::is_kit( $id );
		$controls = self::controls( $doc );
		$values   = self::values( $id, $controls );
		$want     = array_filter( array_intersect_key( $input, array( 'tab' => 1, 'section' => 1, 'control' => 1, 'desde' => 1 ) ) );
		if ( '' !== self::norm( $input['search'] ?? '' ) ) {
			return self::search( $controls, $values, self::norm( $input['search'] ) );
		}
		if ( $kit && ! array_diff_key( $want, array( 'desde' => 1 ) ) ) {
			return self::overview( $controls, $values );
		}
		$page = Digitalisimo_AI_Widget_Schema::page( $controls, $want, $values );
		if ( is_wp_error( $page ) ) {
			return self::error( $page->get_error_code(), str_replace( 'Ese widget no tiene', $kit ? 'El diseño general no tiene' : 'Esa página no tiene', $page->get_error_message() ) );
		}
		return array( 'de' => $kit ? 'todo el sitio' : 'la página «' . self::clip( $doc->get_post()->post_title ) . '»' ) + $page;
	}

	/** Los ajustes cuyo nombre o etiqueta dice eso: clave, etiqueta, dónde está y su valor. */
	private static function search( array $controls, array $values, $text ) {
		$index = Digitalisimo_AI_Widget_Schema::index( $controls );
		$out   = array();
		foreach ( Digitalisimo_AI_Widget_Schema::rows( $controls ) as $key => $control ) {
			$tab     = (string) ( $control['tab'] ?? '' );
			$section = (string) ( $index[ $tab ][ (string) ( $control['section'] ?? '' ) ]['label'] ?? '' );
			if ( false === strpos( self::norm( $key . ' ' . ( $control['label'] ?? '' ) . ' ' . $section . ' ' . ( self::TABS[ $tab ] ?? $tab ) ), $text ) ) {
				continue;
			}
			$out[] = array_filter( array( 'key' => (string) $key, 'label' => self::clean( $control['label'] ?? '', 60 ), 'tab' => $tab, 'en' => self::clean( $section, 40 ), 'value' => isset( $values[ $key ] ) ? Digitalisimo_AI_Widget_Schema::brief( Digitalisimo_AI_Widget_Schema::seen( $key, $values[ $key ], $control ), 120 ) : null ), function ( $v ) { return null !== $v && '' !== $v; } );
		}
		return array( 'total' => count( $out ), 'controles' => array_slice( $out, 0, 40 ), 'nota' => $out ? 'Cómo se escribe cada uno, con get y control.' : 'Ningún ajuste se llama así: mira las pestañas con get.' );
	}

	private static function overview( array $controls, array $values ) {
		$out    = array( 'colores' => array(), 'tipografias' => array() );
		$things = array();
		foreach ( self::LISTS as $list ) {
			foreach ( array_values( (array) ( $values[ $list ] ?? array() ) ) as $n => $row ) {
				$things[ $list . '|' . $n ] = self::thing( $list, (array) $row );
			}
		}
		$uses = Digitalisimo_AI_Design_Uses::of( $things ); // Todos en una sola pasada.
		foreach ( self::LISTS as $list ) {
			foreach ( array_values( (array) ( $values[ $list ] ?? array() ) ) as $n => $row ) {
				$used  = $uses[ $list . '|' . $n ];
				$one   = array( 'lista' => $list, '_id' => (string) ( $row['_id'] ?? '' ), 'title' => (string) ( $row['title'] ?? '' ) );
				$color = false !== strpos( $list, 'color' );
				$one  += $color ? array( 'color' => (string) ( $row['color'] ?? '' ) ) : array( 'letra' => trim( ( $row['typography_font_family'] ?? '' ) . ' ' . ( $row['typography_font_weight'] ?? '' ) ) );
				$one  += array( 'paginas' => $used['count'] ) + ( $used['kit'] ? array( 'en_el_diseno_general' => count( $used['kit'] ) ) : array() ) + ( $used['by'] ? array( 'en_estilos_o_codigo' => count( $used['by'] ) ) : array() ) + ( $used['capped'] ? array( 'hay_mas_sin_contar' => true ) : array() );
				$out[ $color ? 'colores' : 'tipografias' ][] = $one;
			}
		}
		$out['colores']     = array_slice( $out['colores'], 0, 60 );
		$out['tipografias'] = array_slice( $out['tipografias'], 0, 40 );
		$out['pantallas']   = self::screens( $values );
		foreach ( Digitalisimo_AI_Widget_Schema::index( $controls ) as $tab => $sections ) {
			if ( 'settings-site-identity' !== $tab ) {
				$out['pestanas'][ $tab ] = self::TABS[ $tab ] ?? implode( ', ', array_slice( array_column( $sections, 'label' ), 0, 4 ) );
			}
		}
		$out['cambiados'] = array_slice( array_values( array_diff( array_map( 'strval', array_keys( $values ) ), self::LISTS, array( 'viewport_md', 'viewport_lg', 'site_name', 'site_description', 'site_logo', 'site_favicon' ) ) ), 0, 60 );
		if ( current_user_can( 'manage_options' ) ) {
			$out['mantenimiento'] = self::maintenance_now();
		}
		$out['nota'] = 'paginas: cuántas páginas y plantillas lo usan a propósito; en_el_diseno_general: cuántos ajustes de todo el sitio (botones, títulos, enlaces, CSS…) lo usan; en_estilos_o_codigo: variables, clases, estilos de fábrica y código propio que lo llevan; los colores y letras del sistema (primary, secondary, text, accent) los toman además de fábrica muchas piezas. cambiados: los ajustes que este sitio ya tiene puestos. El detalle, con get y tab, section, control o search.';
		return $out;
	}

	/** Las pantallas activas y desde qué ancho cuentan. */
	private static function screens( array $values ) {
		$active = is_array( $values['active_breakpoints'] ?? null ) && $values['active_breakpoints'] ? $values['active_breakpoints'] : array( 'viewport_mobile', 'viewport_tablet' );
		$out    = array();
		foreach ( self::WIDTHS as $name => $width ) {
			if ( in_array( 'viewport_' . $name, $active, true ) ) {
				$out[ 'viewport_' . $name ] = (int) ( ! empty( $values[ 'viewport_' . $name ] ) ? $values[ 'viewport_' . $name ] : $width );
			}
		}
		return $out;
	}

	/** Un color o una tipografía global, para contar quién lo usa. */
	private static function thing( $list, array $row ) {
		return array( 'kind' => false !== strpos( $list, 'color' ) ? 'color' : 'typography', 'id' => (string) ( $row['_id'] ?? '' ) );
	}

	/** Cómo se llaman en el panel esos ajustes del diseño general. @return string[] */
	public static function kit_labels( array $keys ) {
		$doc      = self::doc();
		$controls = is_wp_error( $doc ) ? array() : self::controls( $doc );
		$lists    = array( 'system_typography' => 'las letras globales', 'custom_typography' => 'las letras globales propias', 'custom_css' => 'el CSS de todo el sitio' );
		return array_values( array_unique( array_map( function ( $key ) use ( $controls, $lists ) { return $lists[ $key ] ?? self::label_of( $key, $controls ); }, $keys ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* El plan de `set`.                                                    */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$input = self::keys( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( 'maintenance' === ( $input['action'] ?? '' ) ) {
			return self::plan_maintenance( $input );
		}
		$doc = self::doc( $input['post_id'] ?? 0 );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$wanted = $input['settings'] ?? null;
		$wanted = is_object( $wanted ) ? (array) $wanted : $wanted;
		if ( ! is_array( $wanted ) || ! $wanted ) {
			return self::error( 'settings', 'Falta settings: los ajustes que cambian, como {clave: valor} (los que hay, con action get).' );
		}
		$id       = (int) $doc->get_post()->ID;
		$kit      = self::is_kit( $id );
		$controls = self::controls( $doc );
		foreach ( array_keys( $wanted ) as $key ) {
			foreach ( self::OTHERS as $pattern => $where ) {
				if ( preg_match( $pattern, (string) $key ) ) {
					return self::error( 'elsewhere', $where . ' No cambié nada.' );
				}
			}
			if ( isset( self::IN_CSS[ (string) $key ] ) && null !== $wanted[ $key ] && ( ! is_scalar( $wanted[ $key ] ) || ! ( 'selector' === self::IN_CSS[ (string) $key ] ? Digitalisimo_AI_Widget_Schema::is_css_selector( $wanted[ $key ] ) : preg_match( self::IN_CSS[ (string) $key ], (string) $wanted[ $key ] ) ) ) ) {
				return self::error( 'invalid_settings', '«' . $key . '» lleva sólo ' . ( 'default_generic_fonts' === (string) $key ? 'nombres de letras separados por comas (sans-serif)' : 'un selector de CSS (h1.entry-title, .pagina > h1:not(.x), [class*="titulo"])' ) . ', sin llaves ni punto y coma. No cambié nada.' );
			}
			if ( 'active_breakpoints' === (string) $key && array() === $wanted[ $key ] ) {
				$wanted[ $key ] = null; // Ninguna es como de fábrica: celular y tableta.
			}
			if ( 'custom_css' === (string) $key && ! current_user_can( 'unfiltered_html' ) ) {
				return self::forbidden( 'Tu usuario no puede poner código (CSS) en el sitio. Pídeselo a quien lo administra.' );
			}
		}
		$stored = self::stored( $id );
		$had    = self::values( $id, $controls );
		$rows   = array();
		foreach ( $kit ? self::LISTS : array() as $list ) {
			if ( array_key_exists( $list, $wanted ) ) {
				if ( 'repeater' !== (string) ( $controls[ $list ]['type'] ?? '' ) ) {
					return self::error( 'rows', 'Esta versión del constructor guarda los colores y las letras globales de otra forma: cámbialos en su editor. No cambié nada.', 409 );
				}
				$merged = self::merge_rows( $list, $wanted[ $list ], (array) ( $had[ $list ] ?? array() ) );
				if ( is_wp_error( $merged ) ) {
					return $merged;
				}
				$wanted[ $list ] = $merged;
				if ( self::hash( $merged ) === self::hash( array_map( function ( $row ) { return array( '_id' => (string) ( $row['_id'] ?? '' ) ); }, (array) ( $had[ $list ] ?? array() ) ) ) ) {
					unset( $wanted[ $list ] ); // Todas las filas se quedan igual.
				}
			}
		}
		$checked = Digitalisimo_AI_Widget_Schema::validate( $wanted, $controls, $had );
		if ( $checked['errors'] ) {
			return self::error( 'invalid_settings', 'No cambié nada: ' . str_replace( array( 'no existe en este widget', 'admite un dato dinámico' ), array( 'no existe aquí', 'admite un dato dinámico' ), implode( ' ', array_slice( $checked['errors'], 0, 6 ) ) ) . ' Los que hay, con action get.' );
		}
		// Lo que cambia contra lo que hay: una lista que se mandó igual no cuenta.
		$changed = array();
		foreach ( $checked['changed'] as $key ) {
			if ( self::hash( $had[ $key ] ?? null ) !== self::hash( $checked['settings'][ $key ] ?? null ) || array_key_exists( $key, $had ) !== array_key_exists( $key, $checked['settings'] ) ) {
				$changed[] = (string) $key;
			}
		}
		if ( ! $changed ) {
			return self::nothing( $kit ? 'El diseño general ya está así.' : 'Esa página ya tiene esos ajustes.' );
		}
		$bad = $kit ? self::bad_screens( $changed, $checked['settings'] ) : '';
		if ( '' !== $bad ) {
			return self::error( 'invalid_settings', 'No cambié nada: ' . $bad );
		}
		$css = in_array( 'custom_css', $changed, true ) ? (string) ( $checked['settings']['custom_css'] ?? '' ) : '';
		if ( preg_match( '#</style|<script|<\?php#i', $css ) ) {
			return self::error( 'css', 'Eso no es sólo CSS (lleva etiquetas): el código va con digitalisimo-ia/builder-code. No cambié nada.' );
		}
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			// WordPress 7.2 cambia el orden de los atributos al limpiar: eso no es perder nada.
			$tidy = function ( $v ) { return is_string( $v ) ? Digitalisimo_AI_Assistant_Tools::sort_attributes( $v ) : $v; };
			foreach ( $changed as $key ) {
				$new  = $checked['settings'][ $key ] ?? null;
				$kept = self::washed( array( $key => $new ), self::META, (string) $doc->get_post()->post_type )[ $key ] ?? null;
				if ( self::hash( map_deep( $kept, $tidy ) ) !== self::hash( map_deep( $new, $tidy ) ) ) {
					return self::forbidden( 'Tu usuario no puede guardar código ni caracteres especiales en «' . self::label_of( $key, $controls ) . '». Pídeselo a quien administra el sitio.' );
				}
				if ( array_key_exists( $key, $checked['settings'] ) ) {
					$checked['settings'][ $key ] = $kept; // Como va a quedar: se compara con lo que se lea después.
				}
			}
		}
		// Lo que se escribe: lo guardado, con SÓLO esas claves cambiadas (nunca los valores de fábrica que se usaron para leer).
		$target = $stored;
		foreach ( $changed as $key ) {
			if ( array_key_exists( $key, $checked['settings'] ) ) {
				$target[ $key ] = $checked['settings'][ $key ];
			} else {
				unset( $target[ $key ] );
			}
		}
		$dirty = self::scrubbed( $id, $target, $controls );
		if ( is_wp_error( $dirty ) ) {
			return $dirty;
		}
		$trap = $kit ? null : self::trapped( $id, $target );
		if ( $trap ) {
			return $trap;
		}
		$others = self::others_pending( $id );
		return array(
			'action'   => 'set',
			'id'       => $id,
			'kit'      => $kit,
			'title'    => self::clip( (string) $doc->get_post()->post_title ),
			'live'     => in_array( (string) $doc->get_post()->post_status, array( 'publish', 'private' ), true ),
			'changed'  => $changed,
			'before'   => array_intersect_key( $had, array_flip( $changed ) ),
			'after'    => array_intersect_key( $checked['settings'], array_flip( $changed ) ),
			'stored'   => $stored,
			'target'   => $target,
			'freed'    => $checked['freed'],
			'sensitive' => Digitalisimo_AI_Widget_Schema::sensitive( $changed, $checked['settings'], $controls, '', $had ),
			'hidden'   => Digitalisimo_AI_Widget_Schema::hidden( $changed, $checked['settings'], $controls ),
			'others'   => $others,
			'draft'    => $kit ? self::kit_draft( $id ) : '',
		);
	}

	/**
	 * Todo lo que se va a escribir, tal como quedaría: si a esta persona el sitio le cambia algo que ya estaba (el CSS que puso
	 * quien administra), no se escribe nada. También lo de antes, que hay que poder regresar.
	 *
	 * @return true|WP_Error
	 */
	private static function scrubbed( $id, array $target, array $controls ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return true;
		}
		$type = (string) get_post( $id )->post_type;
		foreach ( array( $target, self::stored( $id ) ) as $set ) {
			foreach ( self::would_alter( $set, self::META, $type ) as $key ) {
				return self::forbidden( 'Tu usuario no tiene permiso de HTML libre, y al guardar desde él el sitio cambiaría algo que ya estaba: «' . self::label_of( $key, $controls ) . '». No cambié nada. Pídeselo a quien administra el sitio.' );
			}
		}
		return true;
	}

	/** Esos ajustes se ven enseguida: por qué dejarían una ventana encendida sin cómo cerrarla, o null. */
	private static function trapped( $id, array $target ) {
		$trap = Digitalisimo_AI_Popup_Rules::traps( $id, array( 'settings' => $target ) );
		return '' !== $trap ? self::error( 'no_way_out', 'Así ' . Digitalisimo_AI_Popup_Rules::told( $trap ) . ' No cambié nada.', 409 ) : null;
	}

	/** ¿Alguien dejó cambios sin publicar en los ajustes generales, en el editor? Su nombre, o ''. */
	private static function kit_draft( $id ) {
		$auto = function_exists( 'wp_get_post_autosave' ) ? wp_get_post_autosave( $id ) : null;
		$post = $auto ? get_post( $id ) : null;
		if ( ! $post || (string) $auto->post_modified_gmt <= (string) $post->post_modified_gmt || self::hash( self::stored( $auto->ID ) ) === self::hash( self::stored( $id ) ) ) {
			return '';
		}
		$who = get_userdata( (int) $auto->post_author );
		return $who && '' !== (string) $who->display_name ? self::clip( $who->display_name, 60 ) : 'Alguien';
	}

	/** Las filas que se mandan de una lista global, sobre las que hay: la lista completa, sólo con lo que cambia en cada una. */
	private static function merge_rows( $list, $sent, array $had ) {
		$color = false !== strpos( $list, 'color' );
		$own   = 0 === strpos( $list, 'custom_' );
		$one   = $color ? 'color' : 'tipografía';
		if ( null === $sent || ! is_array( $sent ) || ( $sent && array_keys( $sent ) !== range( 0, count( $sent ) - 1 ) ) ) {
			return self::error( 'rows', $list . ' va como una lista con las filas que cambian: [{"_id": "primary", ' . ( $color ? '"color": "#1a2b3c"' : '"typography_font_family": "Lato"' ) . '}]. No cambié nada.' );
		}
		$ids = array_map( function ( $row ) { return (string) ( $row['_id'] ?? '' ); }, $had );
		$out = array_map( function ( $id ) { return array( '_id' => $id ); }, $ids );
		$new = array();
		foreach ( $sent as $row ) {
			$row = is_object( $row ) ? (array) $row : $row;
			$id  = is_array( $row ) && is_scalar( $row['_id'] ?? null ) ? (string) $row['_id'] : '';
			$at  = '' !== $id ? array_search( $id, $ids, true ) : false;
			if ( ! is_array( $row ) || ( '' !== $id && false === $at ) || ( '' === $id && ! $own ) ) {
				return self::error( 'rows', 'En ' . $list . ( '' !== $id ? ' no hay ' . ( $color ? 'ningún color' : 'ninguna tipografía' ) . ' con _id «' . self::clip( $id, 30 ) . '»' : ' cada fila lleva su _id' ) . '. Hay: ' . self::join( array_map( function ( $r ) { return ( $r['_id'] ?? '' ) . ' (' . self::clip( (string) ( $r['title'] ?? '' ), 30 ) . ')'; }, array_slice( $had, 0, 20 ) ) ) . '.' . ( $own ? ' Para crear uno nuevo, sin _id y con title.' : ' Uno nuevo va en custom_' . ( $color ? 'colors' : 'typography' ) . '.' ) . ' No cambié nada.' );
			}
			if ( ! empty( $row['_remove'] ) ) {
				if ( ! $own || false === $at ) {
					return self::error( 'rows', 'Los cuatro del sistema (primary, secondary, text, accent) no se quitan: se cambian. No cambié nada.' );
				}
				unset( $out[ $at ] );
				continue;
			}
			unset( $row['_remove'] );
			if ( false === $at ) {
				if ( '' === trim( (string) ( is_scalar( $row['title'] ?? null ) ? $row['title'] : '' ) ) || ( $color && empty( $row['color'] ) ) ) {
					return self::error( 'rows', ( $color ? 'Un color nuevo lleva' : 'Una tipografía nueva lleva' ) . ' title' . ( $color ? ' y color' : '' ) . '. No cambié nada.' );
				}
				$new[] = $color ? $row : $row + array( 'typography_typography' => 'custom' );
				continue;
			}
			$out[ $at ] = $row;
		}
		return array_values( array_merge( $out, $new ) );
	}

	/** Los puntos de quiebre van de menor a mayor, y celular y tableta no se apagan. '' si están bien. */
	private static function bad_screens( array $changed, array $settings ) {
		if ( ! preg_grep( '/^(viewport_|active_breakpoints$)/', $changed ) ) {
			return '';
		}
		$active = $settings['active_breakpoints'] ?? array( 'viewport_mobile', 'viewport_tablet' );
		if ( is_array( $active ) && $active && array_diff( array( 'viewport_mobile', 'viewport_tablet' ), $active ) ) {
			return 'celular (viewport_mobile) y tableta (viewport_tablet) no se pueden apagar.';
		}
		$last = 0;
		$name = '';
		foreach ( self::screens( $settings ) as $key => $width ) {
			if ( $width <= $last || $width < 320 ) {
				return 'los puntos de quiebre van de menor a mayor: ' . $key . ' quedaría en ' . $width . ( '' !== $name ? ' y ' . $name . ' en ' . $last : '' ) . '.';
			}
			$last = $width;
			$name = $key;
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Escribir.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function locks( array $plan ) {
		if ( ! empty( $plan['options'] ) || ! empty( $plan['entry']['options'] ) ) {
			return array( 'option|elementor_maintenance' );
		}
		return array( 'post|' . (int) ( $plan['id'] ?? ( $plan['entry']['doc'] ?? 0 ) ) );
	}

	protected static function refresh( array $plan ) {
		parent::refresh( $plan );
		foreach ( array( 'mode', 'exclude_mode', 'exclude_roles', 'template_id' ) as $name ) {
			self::reread( self::OPTION . $name );
		}
		$doc = (int) ( $plan['id'] ?? ( $plan['entry']['doc'] ?? 0 ) );
		if ( $doc ) {
			self::reread_post( $doc );
		}
	}

	protected static function apply( array $plan ) {
		if ( 'maintenance' === $plan['action'] ) {
			return self::apply_maintenance( $plan );
		}
		$id    = $plan['id'];
		$copy  = strlen( (string) wp_json_encode( $plan['before'] ) ) <= self::COPY_MAX;
		$lock  = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . $id, 60 ) : ''; // El mismo de las que escriben el diseño de esa página.
		if ( false === $lock ) {
			return self::error( 'busy', self::BUSY, 423 );
		}
		try {
			$entry = array( 'kind' => 'set', 'doc' => $id, 'kit' => $plan['kit'], 'title' => $plan['title'], 'pending' => 1, 'keys' => $plan['changed'], 'was' => array(), 'order' => array_map( 'strval', array_keys( $plan['stored'] ) ), 'had_meta' => self::has_meta( $id, self::META ) ? 1 : 0, 'template' => self::template_of( $id ), 'code' => in_array( 'code', $plan['sensitive'], true ) || in_array( 'custom_css', $plan['changed'], true ) ? 1 : 0 );
			foreach ( $plan['changed'] as $key ) {
				if ( array_key_exists( $key, $plan['stored'] ) ) {
					$entry['was'][ $key ] = $plan['stored'][ $key ];
				}
			}
			$entry += $plan['kit'] ? array() : array( 'held' => '' === Digitalisimo_AI_Popup_Rules::doubt( $id, array( 'settings' => $plan['target'] ) ) ? Digitalisimo_AI_Popup_Rules::held( $id ) : array() );
			$change = $copy ? self::add( $entry ) : '';
			$done   = self::write( $id, $plan['target'], $plan['changed'] );
			if ( is_wp_error( $done ) ) {
				if ( '' !== $change && 'restored' === ( $done->get_error_data()['state'] ?? '' ) ) {
					self::drop( $change );
				}
				return $done;
			}
			if ( '' !== $change ) {
				$extra = array_values( array_diff( $done, $plan['changed'] ) );
				$now   = self::stored( $id );
				$was   = $entry['was'];
				foreach ( $extra as $key ) {
					if ( array_key_exists( $key, $plan['stored'] ) ) {
						$was[ $key ] = $plan['stored'][ $key ];
					}
				}
				$keys = array_merge( $plan['changed'], $extra );
				self::update_entry( $change, array( 'pending' => 0, 'keys' => $keys, 'was' => $was, 'now' => self::hash( array_intersect_key( $now, array_flip( $keys ) ) ), 'template_now' => self::template_of( $id ) ) );
			}
			$notes = array( $plan['kit'] ? 'Ya se ve en todo el sitio.' : ( $plan['live'] ? 'Ya se ve en esa página.' : 'Quedó guardado en esa página.' ) );
			foreach ( $plan['hidden'] as $key => $condition ) {
				$notes[] = '«' . $key . '» se guardó, pero sólo cuenta cuando ' . ( is_array( $condition ) ? (string) wp_json_encode( $condition, JSON_UNESCAPED_UNICODE ) : (string) $condition ) . '.';
			}
			$notes[] = '' !== $change ? 'Se puede deshacer con action undo y este change_id.' : 'Por su tamaño no se guardó copia: no se puede deshacer desde aquí.';
			return array_filter( array( 'ok' => true, 'change_id' => $change, 'cambiados' => $plan['changed'], 'nota' => implode( ' ', $notes ) ) );
		} finally {
			self::free_lock( $lock );
		}
	}

	private static function template_of( $id ) {
		return self::has_meta( $id, '_wp_page_template' ) ? (string) get_metadata( 'post', $id, '_wp_page_template', true ) : null;
	}

	/**
	 * Guarda los ajustes con el constructor y deja la meta exactamente en `$target` (más lo que el propio kit recalcula). Si algo
	 * falla, regresa lo que había. Nunca un 4xx después de escribir.
	 *
	 * @param array|null $exact Al deshacer: la meta tal cual (o null si no existía), sin lo que el kit recalcula.
	 * @return string[]|WP_Error Las claves que cambiaron de verdad.
	 */
	private static function write( $id, array $target, array $changed, $exact = false ) {
		$before   = self::stored( $id );
		$existed  = self::has_meta( $id, self::META );
		$template = self::template_of( $id );
		$fell     = '';
		$plugin   = self::plugin();
		if ( self::is_kit( $id ) && '' !== self::kit_draft( $id ) ) {
			// Al guardar, el constructor borra lo que alguien dejó a medias en el editor: pasa al historial de esos ajustes.
			$draft = wp_get_post_autosave( $id );
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => (int) $id . '-revision-v1' ), array( 'ID' => (int) $draft->ID ) ); // phpcs:ignore WordPress.DB
			clean_post_cache( (int) $draft->ID );
		}
		try {
			$doc = $plugin->documents->get( $id, false );
			// Un arreglo vacío no se guarda (`! empty( $data['settings'] )`): lo deja la meta de abajo.
			$saved = $doc ? $doc->save( array( 'settings' => $target ? $target : array( 'template' => (string) $template ) ) ) : false;
			$fell  = is_wp_error( $saved ) ? $saved->get_error_message() : ( $saved ? '' : 'el constructor no guardó los ajustes' );
		} catch ( \Throwable $e ) {
			$fell = $e->getMessage();
			if ( isset( $doc ) && $doc && method_exists( $doc, 'set_is_saving' ) ) {
				$doc->set_is_saving( false );
			}
		}
		self::reread_post( $id );
		$now  = self::stored( $id );
		$want = $target;
		unset( $want['template'] );
		if ( false === $exact && self::is_kit( $id ) ) {
			// Lo que el propio kit recalcula al guardar (los puntos de quiebre de antes) es suyo.
			foreach ( array( 'viewport_md', 'viewport_lg' ) as $own ) {
				if ( isset( $now[ $own ] ) ) {
					$want[ $own ] = $now[ $own ];
				}
			}
		}
		$again = '' !== $fell || self::hash( $now ) !== self::hash( $want );
		if ( $again || false !== $exact ) {
			// El constructor (o la limpieza de WordPress) dejó otra cosa, o no llegó a guardar: queda lo del plan, y nada más.
			if ( $want || $existed ) {
				update_metadata( 'post', $id, self::META, wp_slash( $want ) );
			}
			if ( null === $exact ) {
				delete_metadata( 'post', $id, self::META );
			}
			self::reread_post( $id );
			$now = self::stored( $id );
		}
		if ( in_array( 'template', $changed, true ) && isset( $target['template'] ) ) {
			update_metadata( 'post', $id, '_wp_page_template', wp_slash( (string) $target['template'] ) );
		} elseif ( null === $template ) {
			delete_metadata( 'post', $id, '_wp_page_template' );
		} elseif ( self::template_of( $id ) !== $template ) {
			update_metadata( 'post', $id, '_wp_page_template', wp_slash( $template ) );
		}
		// Rehacer las hojas de los puntos de quiebre tarda: el constructor ya lo hizo al guardar, salvo si no llegó a hacerlo o si
		// lo que cambia es que ya no hay uno propio.
		$screens = preg_grep( '/^(viewport_(?!md$|lg$)|active_breakpoints$)/', $changed );
		self::fresh_css( $id, $screens && ( $again || array_diff( $screens, array_keys( $want ) ) || in_array( 'active_breakpoints', $screens, true ) ) );
		if ( self::hash( $now ) !== self::hash( $want ) ) {
			// Ni directo: algo impide guardar. Se regresa lo de antes y se dice.
			if ( $existed ) {
				update_metadata( 'post', $id, self::META, wp_slash( $before ) );
			} else {
				delete_metadata( 'post', $id, self::META );
			}
			self::reread_post( $id );
			self::fresh_css( $id, (bool) $screens );
			$ok = self::hash( self::stored( $id ) ) === self::hash( $before );
			return new WP_Error( self::ERR . 'save_failed', 'El sitio no dejó guardar esos ajustes' . ( '' !== $fell ? ' (' . self::clip( $fell, 160 ) . ')' : '' ) . '. ' . ( $ok ? 'Regresé lo que había.' : 'No pude confirmar cómo quedaron: revísalos antes de repetir.' ), array( 'status' => 500, 'state' => $ok ? 'restored' : 'unknown' ) );
		}
		if ( ! self::is_kit( $id ) && class_exists( 'Digitalisimo_AI_Pending_Guard' ) ) {
			// Lo que esta persona tiene pendiente en esa página lleva su propia copia de los ajustes.
			$auto = self::own_autosave( $id );
			if ( $auto ) {
				Digitalisimo_AI_Pending_Guard::sync( $id, $auto->ID, $before );
			}
		}
		$out = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $now ) ) ) as $key ) {
			if ( self::hash( $before[ $key ] ?? null ) !== self::hash( $now[ $key ] ?? null ) || array_key_exists( $key, $before ) !== array_key_exists( $key, $now ) ) {
				$out[] = (string) $key;
			}
		}
		return $out;
	}

	/** El CSS que sale de esos ajustes se vuelve a generar: el de esa página o, en el kit, el de todo el sitio. */
	private static function fresh_css( $id, $sheets ) {
		$plugin = self::plugin();
		try {
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				\Elementor\Core\Files\CSS\Post::create( $id )->delete();
			}
			delete_metadata( 'post', $id, '_elementor_element_cache' );
			if ( self::is_kit( $id ) ) {
				if ( $sheets && is_callable( array( '\Elementor\Core\Breakpoints\Manager', 'compile_stylesheet_templates' ) ) ) {
					if ( isset( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'refresh' ) ) {
						$plugin->breakpoints->refresh();
					}
					\Elementor\Core\Breakpoints\Manager::compile_stylesheet_templates();
				}
				$plugin->files_manager->clear_cache();
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // El CSS se regenera igual en la siguiente visita.
		}
	}

	/* ------------------------------------------------------------------ */
	/* La página de mantenimiento.                                          */
	/* ------------------------------------------------------------------ */

	private static function maintenance_now() {
		$mode = (string) get_option( self::OPTION . 'mode', '' );
		$tpl  = (int) get_option( self::OPTION . 'template_id', 0 );
		return array( 'mode' => '' === $mode ? 'off' : $mode, 'template' => $tpl, 'who' => (string) ( get_option( self::OPTION . 'exclude_mode', 'logged_in' ) ?: 'logged_in' ), 'roles' => array_values( (array) get_option( self::OPTION . 'exclude_roles', array() ) ) );
	}

	private static function plan_maintenance( array $input ) {
		$mode = (string) ( $input['mode'] ?? '' );
		if ( ! isset( self::MODES[ $mode ] ) ) {
			return self::error( 'mode', 'Falta mode: off (apagada), coming_soon (próximamente) o maintenance (en mantenimiento).' );
		}
		$now  = self::maintenance_now();
		$want = array( 'mode' => $mode ) + $now;
		if ( 'off' !== $mode ) {
			if ( ! empty( $input['template'] ) || ! $now['template'] || ! self::is_page_template( get_post( $now['template'] ) ) ) {
				$pages = array_filter( get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 200, 'meta_key' => '_elementor_template_type', 'meta_value' => 'page' ) ), array( __CLASS__, 'is_page_template' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$names = array();
				foreach ( $pages as $one ) {
					$names[ (int) $one->ID ] = (string) $one->post_title;
				}
				$which = $input['template'] ?? '';
				if ( is_numeric( $which ) && isset( $names[ (int) $which ] ) ) {
					$want['template'] = (int) $which;
				} elseif ( '' === (string) $which || is_numeric( $which ) ) {
					return self::error( 'template', $names ? 'Falta template: la plantilla de página que verán tus visitantes. Hay: ' . self::join( array_map( function ( $id ) use ( $names ) { return $id . ' = «' . self::clip( $names[ $id ], 40 ) . '»'; }, array_slice( array_keys( $names ), 0, 10 ) ) ) . '.' : 'Hace falta una plantilla de tipo página, publicada, para mostrar en su lugar, y este sitio no tiene ninguna.', 400 );
				} else {
					$id = self::pick( $which, $names, 'ninguna plantilla de página' );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					$want['template'] = (int) $id;
				}
			}
			if ( ! empty( $input['who'] ) ) {
				$want['who'] = (string) $input['who'];
			}
			if ( isset( $input['roles'] ) && $input['roles'] ) {
				$known = function_exists( 'wp_roles' ) ? array_keys( wp_roles()->roles ) : array( 'administrator' );
				$bad   = array_diff( array_map( 'strval', (array) $input['roles'] ), $known );
				if ( $bad ) {
					return self::error( 'roles', 'No hay ningún rol «' . self::clip( (string) reset( $bad ), 40 ) . '»: hay ' . self::join( $known ) . '.' );
				}
				$want['who']   = 'custom';
				$want['roles'] = array_values( array_unique( array_map( 'strval', $input['roles'] ) ) );
			}
			if ( 'custom' === $want['who'] && ! $want['roles'] ) {
				return self::error( 'roles', 'Con who custom, di en roles quiénes sí ven el sitio (por ejemplo administrator).' );
			}
			if ( 'custom' === $want['who'] && ! array_intersect( (array) wp_get_current_user()->roles, $want['roles'] ) && ! ( is_multisite() && is_super_admin() ) ) {
				return self::error( 'roles', 'Con esos roles tú tampoco verías tu sitio. Agrega el tuyo en roles.' );
			}
		} elseif ( array_filter( array_intersect_key( $input, array( 'template' => 1, 'who' => 1, 'roles' => 1 ) ) ) ) {
			return self::error( 'mode', 'Al apagarla no van template, who ni roles. No cambié nada.' );
		}
		if ( self::hash( $want ) === self::hash( $now ) ) {
			return self::nothing( 'off' === $mode ? 'La página de mantenimiento ya está apagada.' : 'La página de mantenimiento ya está así.' );
		}
		return array( 'action' => 'maintenance', 'options' => 1, 'want' => $want, 'now' => $now );
	}

	private static function is_page_template( $post ) {
		return is_object( $post ) && 'elementor_library' === $post->post_type && 'publish' === $post->post_status && 'page' === (string) get_post_meta( $post->ID, '_elementor_template_type', true );
	}

	private static function option_rows() {
		$rows = array();
		foreach ( array( 'mode', 'exclude_mode', 'exclude_roles', 'template_id' ) as $name ) {
			$value         = get_option( self::OPTION . $name, '__no__' );
			$rows[ $name ] = '__no__' === $value ? null : array( $value );
		}
		return $rows;
	}

	private static function put_options( array $rows ) {
		foreach ( $rows as $name => $row ) {
			if ( null === $row ) {
				delete_option( self::OPTION . $name );
			} else {
				update_option( self::OPTION . $name, $row[0] );
			}
		}
		foreach ( array_keys( $rows ) as $name ) {
			self::reread( self::OPTION . $name );
		}
		return self::hash( array_intersect_key( self::option_rows(), $rows ) ) === self::hash( $rows );
	}

	private static function apply_maintenance( array $plan ) {
		$was    = self::option_rows();
		$change = self::add( array( 'kind' => 'maintenance', 'options' => 1, 'was' => $was, 'pending' => 1 ) );
		$set    = array( 'mode' => array( self::MODES[ $plan['want']['mode'] ] ) );
		if ( 'off' !== $plan['want']['mode'] ) {
			// El modo, al final: hasta que no están los demás no se enciende.
			$set = array( 'template_id' => array( (string) $plan['want']['template'] ), 'exclude_mode' => array( $plan['want']['who'] ) ) + ( 'custom' === $plan['want']['who'] ? array( 'exclude_roles' => array( $plan['want']['roles'] ) ) : array() ) + $set;
		}
		if ( ! self::put_options( $set ) ) {
			$ok = self::put_options( $was );
			if ( $ok ) {
				self::drop( $change );
			}
			return self::error( 'save_failed', 'El sitio no dejó guardar la página de mantenimiento. ' . ( $ok ? 'Regresé lo que había.' : 'Revisa cómo quedó antes de repetir.' ), 500 );
		}
		self::update_entry( $change, array( 'pending' => 0, 'now' => self::hash( self::option_rows() ) ) );
		return array( 'ok' => true, 'change_id' => $change, 'mantenimiento' => self::maintenance_now(), 'nota' => ( 'off' === $plan['want']['mode'] ? 'Tus visitantes ya ven tu sitio.' : 'Tus visitantes ya ven esa página en lugar de tu sitio.' ) . ' Se puede deshacer con action undo y este change_id.' );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		if ( empty( $entry['pending'] ) ) {
			return true;
		}
		if ( 'maintenance' === ( $entry['kind'] ?? '' ) ) {
			return self::hash( self::option_rows() ) !== self::hash( $entry['was'] );
		}
		if ( 'set' === ( $entry['kind'] ?? '' ) ) {
			return self::hash( array_intersect_key( self::stored( $entry['doc'] ), array_flip( (array) $entry['keys'] ) ) ) !== self::hash( $entry['was'] );
		}
		return true;
	}

	protected static function undo_check( array $entry ) {
		$kind = (string) ( $entry['kind'] ?? '' );
		$late = self::error( 'changed_since', 'Después de ese cambio alguien cambió eso mismo: no lo deshago para no borrar lo suyo.', 409 );
		if ( ! self::took_effect( $entry ) ) {
			return self::error( 'never_saved', 'Ese cambio se cortó antes de guardarse: no quedó, así que no hay nada que deshacer.', 409 );
		}
		if ( 'maintenance' === $kind ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return self::forbidden( 'La página de mantenimiento sólo la cambia quien administra el sitio.' );
			}
			return empty( $entry['pending'] ) && self::hash( self::option_rows() ) !== (string) $entry['now'] ? $late : array( 'state' => self::option_rows() );
		}
		if ( 'globals' === $kind ) {
			return class_exists( 'Digitalisimo_AI_Builder_Globals' ) ? Digitalisimo_AI_Builder_Globals::undo_check( $entry, $late ) : $late;
		}
		$id  = (int) ( $entry['doc'] ?? 0 );
		$doc = self::doc( ! empty( $entry['kit'] ) ? 0 : $id );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		if ( (int) $doc->get_post()->ID !== $id ) {
			return self::error( 'gone', 'El sitio ya usa otros ajustes generales de diseño: ese cambio era de los de antes.', 409 );
		}
		if ( ! empty( $entry['code'] ) && ! current_user_can( 'unfiltered_html' ) ) {
			return self::forbidden( 'Deshacer eso regresa código (CSS), y tu usuario no puede ponerlo.' );
		}
		$now  = self::stored( $id );
		$keys = (array) $entry['keys'];
		if ( empty( $entry['pending'] ) && ( self::hash( array_intersect_key( $now, array_flip( $keys ) ) ) !== (string) $entry['now'] || ( in_array( 'template', $keys, true ) && self::template_of( $id ) !== $entry['template_now'] ) ) ) {
			return $late;
		}
		$target = self::in_order( array_diff_key( $now, array_flip( $keys ) ) + (array) $entry['was'], (array) $entry['order'] );
		$dirty  = self::scrubbed( $id, $target, self::controls( $doc ) );
		$dirty  = true === $dirty && empty( $entry['kit'] ) ? ( self::trapped( $id, $target ) ?? true ) : $dirty;
		return is_wp_error( $dirty ) ? $dirty : array( 'id' => $id, 'target' => $target, 'state' => self::hash( $now ) );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		if ( 'maintenance' === $entry['kind'] ) {
			return self::put_options( (array) $entry['was'] ) ? array( 'ok' => true, 'mantenimiento' => self::maintenance_now(), 'nota' => 'Quedó como estaba.' ) : self::error( 'save_failed', 'No pude dejarlo como estaba: revisa la página de mantenimiento.', 500 );
		}
		if ( 'globals' === $entry['kind'] ) {
			return Digitalisimo_AI_Builder_Globals::apply_undo( $plan );
		}
		$id     = $plan['id'];
		$target = $plan['target'];
		$keys   = (array) $entry['keys'];
		if ( in_array( 'template', $keys, true ) ) {
			$target['template'] = null === $entry['template'] ? 'default' : (string) $entry['template'];
		}
		$done = self::write( $id, $target, $keys, ! empty( $entry['had_meta'] ) || $plan['target'] ? $plan['target'] : null );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( in_array( 'template', $keys, true ) && null === $entry['template'] ) {
			delete_metadata( 'post', $id, '_wp_page_template' );
		}
		return array( 'ok' => true, 'nota' => ! empty( $entry['kit'] ) ? 'El diseño general quedó como estaba antes de ese cambio.' : 'Los ajustes de esa página quedaron como estaban antes de ese cambio.' );
	}

	/** El registro es de esta herramienta también para Digitalisimo_AI_Builder_Globals. */
	public static function log( array $entry ) {
		return self::add( $entry );
	}

	public static function log_done( $id, $fields ) {
		if ( null === $fields ) {
			self::drop( $id );
		} else {
			self::update_entry( $id, $fields );
		}
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	/** Una clave por su etiqueta del panel y, si es de una pantalla, cuál. */
	private static function label_of( $key, array $controls ) {
		if ( preg_match( '/^viewport_(\w+)$/', $key, $m ) && isset( self::SCREENS[ $m[1] ] ) ) {
			return 'Hasta qué ancho es ' . self::SCREENS[ $m[1] ];
		}
		$fixed = array( 'custom_css' => 'CSS', '__globals__' => 'colores y letras que siguen a los globales', '__dynamic__' => 'datos automáticos', 'template' => 'Plantilla de la página', 'active_breakpoints' => 'Pantallas que se ajustan aparte', 'container_width' => 'Ancho del contenido' );
		if ( isset( $fixed[ $key ] ) ) {
			return $fixed[ $key ];
		}
		$base    = Digitalisimo_AI_Widget_Schema::device_of( (string) $key, $controls );
		$control = $controls[ $base ? $base[0] : $key ] ?? array();
		$label   = self::clean( $control['label'] ?? '', 60 );
		$group   = self::clean( $controls[ (string) ( $control['section'] ?? '' ) ]['label'] ?? '', 40 );
		$label   = '' !== $label ? $label : str_replace( '_', ' ', (string) $key );
		return $label . ( '' !== $group && self::norm( $group ) !== self::norm( $label ) ? ' de ' . $group : '' ) . ( $base ? ' (' . ( self::SCREENS[ $base[1] ] ?? $base[1] ) . ')' : '' );
	}

	/** Un valor en llano. */
	private static function say( $value ) {
		if ( null === $value || '' === $value || array() === $value ) {
			return 'el de fábrica';
		}
		if ( is_array( $value ) ) {
			if ( isset( $value['size'] ) ) {
				return '' === $value['size'] ? 'el de fábrica' : $value['size'] . ( $value['unit'] ?? 'px' );
			}
			if ( isset( $value['url'] ) ) {
				return '' !== (string) $value['url'] ? '«' . self::clip( basename( (string) strtok( (string) $value['url'], '?' ) ), 60 ) . '»' : 'ninguna';
			}
			$parts = array();
			foreach ( $value as $k => $v ) {
				if ( is_scalar( $v ) && '' !== (string) $v && ! in_array( (string) $k, array( 'isLinked' ), true ) ) {
					$parts[] = ( is_int( $k ) ? '' : str_replace( array( 'top', 'right', 'bottom', 'left', 'column', 'row', 'unit' ), array( 'arriba', 'derecha', 'abajo', 'izquierda', 'entre columnas', 'entre filas', 'en' ), (string) $k ) . ' ' ) . $v;
				}
			}
			return $parts ? self::clip( implode( ', ', $parts ), 200 ) : 'el de fábrica';
		}
		return is_bool( $value ) ? ( $value ? 'sí' : 'no' ) : ( 'yes' === $value ? 'sí' : '«' . self::clip( (string) $value, 200 ) . '»' );
	}

	/** Qué filas de una lista global entran, salen y cambian: [ frases, filas de detalle, ¿se quita alguna en uso? ]. */
	private static function list_words( $list, array $was, array $now ) {
		$color = false !== strpos( $list, 'color' );
		$what  = $color ? 'el color' : 'la tipografía';
		$it    = $color ? 'lo' : 'la';
		$by    = function ( array $rows ) { $out = array(); foreach ( $rows as $row ) { $out[ (string) ( $row['_id'] ?? '' ) ] = $row; } return $out; };
		$a     = $by( $was );
		$b     = $by( $now );
		$text  = array();
		$rows  = array();
		$used  = false;
		foreach ( array_diff_key( $a, $b ) as $row ) {
			$uses   = Digitalisimo_AI_Design_Uses::of( array( self::thing( $list, $row ) ) )[0];
			$gone   = Digitalisimo_AI_Design_Uses::used( $uses );
			$used   = $used || $gone;
			$text[] = 'se quita ' . $what . ' «' . self::clip( $row['title'] ?? '', 40 ) . '» (' . Digitalisimo_AI_Design_Uses::words( $uses, $it ) . ( $gone ? ', y ahí se quedaría sin ' . ( $color ? 'él' : 'ella' ) : '' ) . ')';
			$rows[] = array( self::ucfirst( $what ) . ' «' . self::clip( $row['title'] ?? '', 40 ) . '»', 'se quita' );
		}
		foreach ( array_diff_key( $b, $a ) as $row ) {
			$text[] = 'se agrega ' . $what . ' «' . self::clip( $row['title'] ?? '', 40 ) . '»' . ( $color ? ', ' . self::clip( $row['color'] ?? '', 40 ) : '' );
			$rows[] = array( self::ucfirst( $what ) . ' «' . self::clip( $row['title'] ?? '', 40 ) . '»', self::row_words( array(), $row ) );
		}
		foreach ( array_intersect_key( $b, $a ) as $id => $row ) {
			if ( self::hash( $row ) === self::hash( $a[ $id ] ) ) {
				continue;
			}
			$name   = self::clip( $a[ $id ]['title'] ?? $id, 40 );
			$text[] = $what . ' «' . $name . '»: ' . self::row_words( $a[ $id ], $row ) . ' (' . Digitalisimo_AI_Design_Uses::words( Digitalisimo_AI_Design_Uses::of( array( self::thing( $list, $row ) ) )[0], $it ) . ( 0 === strpos( $list, 'system_' ) ? ', además de las piezas que ' . $it . ' toman de fábrica' : '' ) . ')';
			$rows[] = array( self::ucfirst( $what ) . ' «' . $name . '»', self::row_words( $a[ $id ], $row ) );
		}
		if ( ! $text ) {
			$text[] = $color ? 'el orden de los colores globales' : 'el orden de las tipografías globales';
		}
		return array( $text, $rows, $used );
	}

	/** Lo que cambia en una fila: «de #111 a #222», «letra de Roboto a Lato». */
	private static function row_words( array $was, array $now ) {
		$names = array( 'color' => '', 'title' => 'nombre ', 'typography_font_family' => 'letra ', 'typography_font_size' => 'tamaño ', 'typography_font_weight' => 'grosor ', 'typography_line_height' => 'alto de línea ', 'typography_letter_spacing' => 'espacio entre letras ', 'typography_text_transform' => 'mayúsculas ', 'typography_font_style' => 'estilo ', 'typography_text_decoration' => 'subrayado ', 'typography_word_spacing' => 'espacio entre palabras ' );
		$out   = array();
		foreach ( array_unique( array_merge( array_keys( $was ), array_keys( $now ) ) ) as $key ) {
			$key = (string) $key;
			if ( in_array( $key, array( '_id', 'typography_typography' ), true ) || self::hash( $was[ $key ] ?? null ) === self::hash( $now[ $key ] ?? null ) ) {
				continue;
			}
			$screen = '';
			$base   = $key;
			foreach ( self::SCREENS as $device => $word ) {
				if ( ! isset( $names[ $key ] ) && isset( $names[ substr( $key, 0, -strlen( $device ) - 1 ) ] ) && '_' . $device === substr( $key, -strlen( $device ) - 1 ) ) {
					$screen = ' (' . $word . ')';
					$base   = substr( $key, 0, -strlen( $device ) - 1 );
				}
			}
			$bare  = function ( $v ) { return trim( self::say( $v ), '«»' ); };
			$out[] = ( $names[ $base ] ?? str_replace( array( 'typography_', '_' ), array( '', ' ' ), $base ) . ' ' ) . ( $was ? 'de ' . $bare( $was[ $key ] ?? '' ) . ' a ' : '' ) . $bare( $now[ $key ] ?? '' ) . $screen;
		}
		return self::join( $out );
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		if ( 'maintenance' === $plan['action'] ) {
			return self::maintenance_card( $plan['want'] );
		}
		$controls = self::controls( self::doc( $plan['kit'] ? 0 : $plan['id'] ) );
		$parts    = array();
		$rows     = array();
		$used     = false;
		foreach ( $plan['changed'] as $key ) {
			$was = $plan['before'][ $key ] ?? null;
			$now = $plan['after'][ $key ] ?? null;
			if ( in_array( $key, self::LISTS, true ) ) {
				list( $text, $more, $gone ) = self::list_words( $key, (array) $was, (array) $now );
				$parts = array_merge( $parts, $text );
				$rows  = array_merge( $rows, $more );
				$used  = $used || $gone;
				continue;
			}
			$label = self::label_of( $key, $controls );
			if ( 'custom_css' === $key ) {
				$parts[] = $plan['kit'] ? 'el CSS de todo el sitio' : 'el CSS de esa página';
				$rows    = array_merge( $rows, self::code_rows( 'CSS nuevo', $now ), null === $was || '' === $was ? array() : self::code_rows( 'CSS de hoy', $was ) );
				continue;
			}
			if ( '__globals__' === $key || '__dynamic__' === $key ) {
				foreach ( array_unique( array_merge( array_keys( (array) $was ), array_keys( (array) $now ) ) ) as $one ) {
					$old = ( (array) $was )[ $one ] ?? '';
					$new = ( (array) $now )[ $one ] ?? '';
					if ( $old !== $new ) {
						$words   = '' === $new ? 'deja de seguir al global' : 'sigue ' . ( '__globals__' === $key ? 'al global «' . self::global_name( $new ) . '»' : 'un dato automático' );
						$parts[] = self::label_of( $one, $controls ) . ' ' . $words;
						$rows[]  = array( self::label_of( $one, $controls ), $words );
					}
				}
				continue;
			}
			$parts[] = $label . ', de ' . self::say( $was ) . ' a ' . self::say( $now );
			$rows[]  = array( $label, self::say( $now ) );
			$rows[]  = array( $label . ' (hoy)', self::say( $was ) );
		}
		$shown = array_slice( $parts, 0, 8 );
		if ( count( $parts ) > 8 ) {
			$shown[] = self::count_words( count( $parts ) - 8, 'cambio más', 'cambios más' ) . ' (todos en «Ver detalles»)';
		}
		$text = ( $plan['kit'] ? 'Voy a cambiar el diseño general de tu sitio: ' : 'Voy a cambiar los ajustes de la página «' . $plan['title'] . '»: ' ) . implode( '; ', $shown ) . '. ' . ( $plan['kit'] ? 'Se verá en todo tu sitio en cuanto digas que sí.' : ( $plan['live'] ? 'Se verá en esa página en cuanto digas que sí.' : '' ) );
		if ( $plan['others'] ) {
			$text .= ' Ojo: ' . self::join( $plan['others'] ) . ( count( $plan['others'] ) > 1 ? ' tienen' : ' tiene' ) . ' cambios sin publicar en esa página; no se pierden.';
		}
		if ( '' !== $plan['draft'] ) {
			$text .= ' Ojo: ' . $plan['draft'] . ' dejó cambios sin publicar en estos mismos ajustes, en el editor: al guardar esto dejan de estar a la mano y pasan al historial.';
		}
		$card = array( 'text' => trim( $text ), 'undo' => strlen( (string) wp_json_encode( $plan['before'] ) ) <= self::COPY_MAX, 'details' => array_slice( $rows, 0, 150 ) );
		$css  = in_array( 'custom_css', $plan['changed'], true );
		if ( $css || $plan['sensitive'] ) {
			$code          = $css ? (string) ( $plan['after']['custom_css'] ?? '' ) : '';
			$card['final'] = ( $css ? 'Es código (CSS): cambia cómo se ve ' . ( $plan['kit'] ? 'todo tu sitio' : 'esa página' ) . ' en el equipo de cada visitante.' . self::hosts_words( $code ) . self::long_words( $code ) . self::long_words( (string) ( $plan['before']['custom_css'] ?? '' ) ) : 'Lleva algo que se ejecuta o manda datos a otro lado.' ) . ' Confírmalo sólo si lo pediste tú y sabes de dónde viene.';
			$card['ack']   = true;
			$card['ack_label'] = self::CODE_ACK;
		} elseif ( $used || '' !== $plan['draft'] ) {
			$card['ack']       = true;
			$card['ack_label'] = $used ? 'Sí, quiero quitarlo aunque se use.' : 'Sí, aunque esos cambios sin publicar pasen al historial.';
		}
		return $plan['kit'] ? $card : Digitalisimo_AI_Popup_Rules::ask( $card, Digitalisimo_AI_Popup_Rules::doubt( $plan['id'], array( 'settings' => $plan['target'] ) ) );
	}

	/** El nombre de un color o tipografía global a partir de `globals/colors?id=…`. */
	private static function global_name( $ref ) {
		$id  = (string) preg_replace( '/^.*id=/', '', (string) $ref );
		$kit = self::plugin()->kits_manager->get_active_id();
		foreach ( self::LISTS as $list ) {
			foreach ( (array) ( self::stored( $kit )[ $list ] ?? array() ) as $row ) {
				if ( $id === (string) ( $row['_id'] ?? '' ) && false !== strpos( (string) $ref, false !== strpos( $list, 'color' ) ? 'colors' : 'typography' ) ) {
					return self::clip( $row['title'] ?? $id, 40 );
				}
			}
		}
		return self::clip( $id, 40 );
	}

	private static function maintenance_card( array $want ) {
		if ( 'off' === $want['mode'] ) {
			return array( 'text' => 'Voy a apagar la página de mantenimiento: tus visitantes volverán a ver tu sitio.', 'undo' => true );
		}
		$who = 'custom' === $want['who'] ? 'quien tenga estos permisos: ' . self::join( array_map( function ( $role ) { $all = function_exists( 'wp_roles' ) ? wp_roles()->role_names : array(); return function_exists( 'translate_user_role' ) && isset( $all[ $role ] ) ? translate_user_role( $all[ $role ] ) : $role; }, $want['roles'] ) ) : 'quien tenga su sesión iniciada';
		return array(
			'text'      => 'Voy a poner tu sitio ' . ( 'maintenance' === $want['mode'] ? 'en mantenimiento' : 'en «próximamente»' ) . ': en lugar de cualquier página, tus visitantes verán la plantilla «' . self::clip( get_the_title( $want['template'] ) ) . '». El sitio normal sólo lo verá ' . $who . '. ' . ( 'maintenance' === $want['mode'] ? 'A los buscadores se les dice que es temporal.' : 'Los buscadores también verán esa página.' ),
			'undo'      => true,
			'ack'       => true,
			'ack_label' => 'Sí, quiero que mis visitantes dejen de ver mi sitio por ahora.',
		);
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		if ( 'maintenance' === $entry['kind'] ) {
			$mode = (string) ( $entry['was']['mode'][0] ?? '' );
			return array( 'text' => '' === $mode ? 'Voy a dejar la página de mantenimiento como estaba: apagada. Tus visitantes volverán a ver tu sitio.' : 'Voy a volver a encender la página de mantenimiento: tus visitantes dejarán de ver tu sitio.', 'undo' => false ) + ( '' === $mode ? array() : array( 'ack' => true, 'ack_label' => 'Sí, quiero que mis visitantes dejen de ver mi sitio por ahora.' ) );
		}
		if ( 'globals' === $entry['kind'] ) {
			return Digitalisimo_AI_Builder_Globals::undo_card( $plan );
		}
		$controls = self::controls( self::doc( ! empty( $entry['kit'] ) ? 0 : $entry['doc'] ) );
		$names    = array_map( function ( $key ) use ( $controls ) { $lists = array( 'system_colors' => 'los colores globales', 'custom_colors' => 'los colores globales propios', 'system_typography' => 'las tipografías globales', 'custom_typography' => 'las tipografías globales propias' ); return $lists[ $key ] ?? self::label_of( $key, $controls ); }, array_values( array_diff( (array) $entry['keys'], array( 'viewport_md', 'viewport_lg' ) ) ) );
		$card     = array( 'text' => 'Voy a dejar ' . ( ! empty( $entry['kit'] ) ? 'el diseño general de tu sitio' : 'los ajustes de la página «' . (string) $entry['title'] . '»' ) . ' como estaba' . ( ! empty( $entry['kit'] ) ? '' : 'n' ) . ' antes de mi cambio: ' . self::join( array_slice( $names, 0, 8 ) ) . ( count( $names ) > 8 ? ' y ' . ( count( $names ) - 8 ) . ' más' : '' ) . '.' . ( ! empty( $entry['kit'] ) ? ' Se verá en todo tu sitio.' : '' ), 'undo' => false );
		if ( ! empty( $entry['code'] ) && '' !== trim( (string) ( $entry['was']['custom_css'] ?? '' ) ) ) {
			$css     = (string) $entry['was']['custom_css'];
			$card   += array( 'details' => self::code_rows( 'CSS que regresa', $css ), 'final' => 'Regresa código (CSS) que corre en el equipo de cada visitante.' . self::hosts_words( $css ) . self::long_words( $css ), 'ack' => true, 'ack_label' => self::CODE_ACK );
		}
		return ! empty( $entry['kit'] ) ? $card : Digitalisimo_AI_Popup_Rules::ask( $card, Digitalisimo_AI_Popup_Rules::doubt( $plan['id'], array( 'settings' => $plan['target'] ), $entry['held'] ?? array() ) );
	}
}
