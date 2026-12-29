<?php
defined( 'ABSPATH' ) || exit;

/**
 * El Asistente cambia la apariencia que NO es del constructor de páginas (`digitalisimo-ia/admin-theme`; mandato del
 * dueño del 2026-12-27 y D-0072): las opciones que el tema activo pone en el Personalizador, el «CSS adicional» de
 * WordPress y, en temas de bloques, los estilos globales, las plantillas y las partes de plantilla.
 *
 * Convivencia (qué es de quién; `get` lo dice en llano con lo que hay en ESTE sitio):
 *
 * - Del constructor (DIGITALÍSIMO Elements): su kit es una entrada del constructor y guarda los colores y tipografías
 *   globales, el estilo del sitio, la cabecera, el pie y el CSS del diseño. Nada de eso se lee ni se escribe aquí: va
 *   con las herramientas de diseño del sitio. Tampoco ninguna opción cuyo nombre empiece por `elementor` o
 *   `digitalisimo`.
 * - De esta herramienta: los `theme_mod` (y las opciones) que el tema ACTIVO o un complemento registran en el
 *   Personalizador con un control visible; el CSS adicional de WordPress (la entrada `custom_css` del tema, aparte del
 *   CSS del kit); y, sólo en temas de bloques, la configuración del USUARIO de los estilos globales
 *   (`wp_global_styles`) y las copias del usuario de plantillas y partes. El tema de DIGITALÍSIMO es clásico, con
 *   `theme.json` sólo de ajustes, y no registra opciones propias: ahí sólo queda lo que el núcleo ofrezca por lo que
 *   el tema declara y el CSS adicional.
 * - De otras herramientas: nombre, descripción y portada del sitio (site-settings), logo e ícono (site-identity),
 *   menús (menus) y widgets (widgets). Pedirlos aquí es un error que dice cuál usar.
 *
 * Cómo escribe:
 *
 * - Opciones del tema: se levanta un WP_Customize_Manager dentro de la petición (una sola vez, sólo cuando hace
 *   falta, sin los componentes de widgets ni menús y sin vista previa), se dispara `customize_register` y cada valor
 *   pasa por la validación y el saneado del PROPIO ajuste (`validate_setting_values()`, `post_value()`) y se guarda
 *   con `$setting->save()`, entre `customize_save` y `customize_save_after` como al publicar en el Personalizador. El
 *   global `$wp_customize` sólo existe mientras corre eso. Si el Personalizador no carga, se dice y no se toca nada.
 *   La imagen de cabecera va por su ajuste del núcleo (`header_image_data`), que escribe sus dos `theme_mod`.
 *   Deshacer deja cada `theme_mod` exacto (lo quita si no existía).
 * - CSS adicional: `wp_update_custom_css_post()`, con la regla del Personalizador (sin `</style`). Es «cambio
 *   importante». La copia para deshacer es el CSS anterior; si pasa de COPY_MAX no hay deshacer y la casilla lo dice.
 * - Lo que se guarda se ve antes: cada texto, CSS, plantilla o estilo sale ENTERO en la tarjeta (CARD_MAX; lo que no
 *   cabe se niega diciendo el tope), y después de guardar se relee: si el sitio lo cambió al guardarlo (un saneado),
 *   se regresa lo anterior y se dice. La copia para deshacer se comprueba guardada antes de escribir (open_entry())
 *   y lleva sólo la rama que cambia, no la opción entera.
 * - Plantillas y partes: por la REST interna (`/wp/v2/templates/<tema>//<nombre>` y `/wp/v2/template-parts/…`), que
 *   crea la copia del usuario con su tema y su área. Restablecer borra la copia (el tema vuelve a mandar).
 * - Estilos globales: `set` {ruta: valor} y `remove` [rutas] sobre la configuración del usuario, por la REST interna
 *   (`/wp/v2/global-styles/<id>`); la forma la valida WP_Theme_JSON. Deshacer regresa el JSON anterior.
 *
 * Fuera, a propósito: los ajustes del Personalizador de tipos propios (ni `theme_mod` ni opción: no hay cómo dejarlos
 * exactos al deshacer), las opciones que llevan varios valores juntos, crear o borrar plantillas propias, el CSS que
 * el editor del sitio guarda dentro de los estilos globales (`styles.css`) y cambiar de tema.
 */
final class Digitalisimo_AI_Admin_Theme extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-theme';
	const CHANGES     = 'digitalisimo_ai_admin_theme_changes';
	const ERR         = 'digitalisimo_ia_admin_theme_';
	const ACTIONS     = array( 'set_options', 'set_css', 'set_styles', 'edit_template', 'reset_template', 'undo' );
	const READS       = array( 'get' );
	const DESTRUCTIVE = array( 'set_css', 'edit_template', 'reset_template' );
	const WHAT        = 'la apariencia de tu tema';
	const INPUT       = array( 'action', 'change_id', 'part', 'kind', 'name', 'set', 'remove', 'css', 'mode', 'content' );
	/** Las copias pueden pesar (CSS, plantillas): se guardan menos cambios que en otras herramientas. */
	const MAX         = 12;
	const PARTS       = array( 'options', 'css', 'templates', 'styles', 'template' );
	/** Lo más que pesa una copia para deshacer; arriba de esto el cambio se hace sin deshacer y con casilla. */
	const COPY_MAX    = 204800;
	/** Lo más que pesa el CSS adicional entero después de un cambio. */
	const TEXT_MAX    = 512000;
	/**
	 * Lo más que lleva «Ver detalles» de una tarjeta. La regla de toda la herramienta: lo que se guarda se enseña ENTERO
	 * (en la frase o en los detalles); lo que no cabe aquí se niega antes de la tarjeta diciendo el tope. Nunca un
	 * recorte callado.
	 */
	const CARD_MAX    = 60000;
	/** Lo más que se le enseña al modelo de un CSS o una plantilla. */
	const SHOWN_MAX   = 20000;
	/** Ajustes del Personalizador que no son opciones del tema (o que van dentro de otra). */
	const HIDDEN      = array( 'active_theme', 'installed_themes', 'wporg_themes', 'header_image_data', 'background_image_thumb', 'custom_css_post_id' );
	/** El filtro con que una prueba (o un entorno sin servidor REST) contesta las llamadas a la REST interna. */
	const REST_FILTER = 'digitalisimo_ai_admin_theme_rest';
	const TOKENS      = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	/** @var object|WP_Error|null El Personalizador de esta petición (o por qué no cargó). */
	private static $manager = null;
	/** @var array|null Las opciones del tema de esta petición. */
	private static $fields = null;
	/** @var int Ajustes del Personalizador de tipos propios, que no se cambian por aquí. */
	private static $others = 0;

	public static function definition() {
		return self::ability(
			'Opciones y CSS del tema',
			'La apariencia que no es del constructor de páginas: las opciones que el tema pone en el Personalizador, el CSS adicional de WordPress y, en temas de bloques, estilos globales, plantillas y partes. action get dice qué hay en este sitio y qué va con otra herramienta (part: options —con name busca una—, css, templates, styles, o template con name). set_options: set {id: valor} con los id de get; colores en hexadecimal, imágenes por título o archivo de la biblioteca, "" la quita. set_css: css y mode append o replace. Sólo temas de bloques: set_styles (set {ruta: valor} y remove [rutas], como styles.color.background), edit_template (kind template o part, name, content en bloques) y reset_template. undo con change_id. Logo, menús, widgets y lo del constructor van con sus herramientas.',
			array(
				'part'      => array( 'type' => 'string' ),
				'kind'      => array( 'type' => 'string' ),
				'name'      => array( 'type' => 'string' ),
				'set'       => array( 'type' => 'object' ),
				'remove'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'css'       => array( 'type' => 'string' ),
				'mode'      => array( 'type' => 'string' ),
				'content'   => array( 'type' => 'string' ),
				'change_id' => array( 'type' => 'string' ),
			)
		);
	}

	/** Olvida lo de la petición (cada petición levanta su propio Personalizador). */
	public static function reset() {
		self::$manager = null;
		self::$fields  = null;
		self::$others  = 0;
	}

	protected static function can( $action, array $input ) {
		if ( current_user_can( 'edit_theme_options' ) ) {
			return true;
		}
		return self::no_design();
	}

	private static function no_design() {
		return self::forbidden( 'La apariencia del tema sólo la puede ver y cambiar quien administra el sitio, y tu usuario no lo administra.' );
	}

	/**
	 * El CSS adicional se cambia en el Personalizador: además de `edit_css` hace falta poder abrirlo. Sólo `edit_css` no
	 * basta: en un sitio suelto equivale a `unfiltered_html`, que también tiene quien edita entradas.
	 */
	private static function may_css() {
		return current_user_can( 'edit_css' ) && current_user_can( 'edit_theme_options' ) && current_user_can( 'customize' );
	}

	private static function no_css() {
		return self::forbidden( 'Tu usuario no puede ver ni cambiar el CSS del sitio: WordPress sólo se lo permite a quien puede escribir código en él.' );
	}

	/* ------------------------------------------------------------------ */
	/* El tema y el reparto.                                                */
	/* ------------------------------------------------------------------ */

	private static function theme_name() {
		$theme = function_exists( 'wp_get_theme' ) ? wp_get_theme() : null;
		$name  = is_object( $theme ) && method_exists( $theme, 'get' ) ? self::clean( (string) $theme->get( 'Name' ), 60 ) : '';
		return '' !== $name ? $name : (string) get_stylesheet();
	}

	private static function is_block() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	/** ¿Está el constructor de páginas en este sitio? */
	private static function builder() {
		return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin', false );
	}

	/** @return true|WP_Error Lo de bloques sólo existe en un tema de bloques. */
	private static function need_block() {
		if ( self::is_block() ) {
			return true;
		}
		return self::error( 'classic', 'Tu tema «' . self::theme_name() . '» es un tema clásico: no tiene estilos globales ni plantillas que se cambien así. Por aquí puedo cambiar sus opciones (action set_options) y el CSS adicional (action set_css).' );
	}

	/** Lo que es de otra herramienta: la frase que dice cuál, o '' si es de aquí. */
	private static function elsewhere( $id ) {
		$base = (string) preg_replace( '/\[.*$/s', '', trim( (string) $id ) );
		if ( in_array( $base, array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts' ), true ) ) {
			return 'El nombre, la descripción y la portada del sitio van con la herramienta de ajustes del sitio (digitalisimo-ia/site-settings), no por aquí.';
		}
		if ( in_array( $base, array( 'custom_logo', 'site_icon', 'logo' ), true ) ) {
			return 'El logo y el ícono del sitio van con su herramienta (digitalisimo-ia/site-identity), no por aquí.';
		}
		if ( 0 === strpos( $base, 'nav_menu' ) ) {
			return 'Los menús van con la herramienta de menús (digitalisimo-ia/menus), no por aquí.';
		}
		if ( 'sidebars_widgets' === $base || 0 === strpos( $base, 'widget_' ) ) {
			return 'Los widgets van con la herramienta de widgets (digitalisimo-ia/widgets), no por aquí.';
		}
		if ( 'custom_css' === $base ) {
			return 'El CSS adicional va con action set_css de esta misma herramienta.';
		}
		if ( preg_match( '/^_?(elementor|digitalisimo)/i', $base ) ) {
			return 'Eso lo maneja el constructor de páginas: va con las herramientas de diseño del sitio, no por aquí.';
		}
		return '';
	}

	private static function sides() {
		$here = array( 'las opciones que tu tema pone en el Personalizador', 'el CSS adicional de WordPress' );
		if ( self::is_block() ) {
			$here[] = 'los estilos globales, las plantillas y las partes de plantilla del tema';
		}
		return array(
			'por_aqui'           => $here,
			'constructor'        => self::builder() ? 'Este sitio usa el constructor de páginas: los colores y tipografías globales, el estilo del sitio, la cabecera, el pie y el CSS del diseño son suyos y van con las herramientas de diseño del sitio, no por aquí. El CSS adicional de WordPress es aparte del CSS del diseño.' : 'En este sitio no está el constructor de páginas: el aspecto sale del tema.',
			'otras_herramientas' => 'Nombre, descripción y portada del sitio (digitalisimo-ia/site-settings), logo e ícono (digitalisimo-ia/site-identity), menús (digitalisimo-ia/menus) y widgets (digitalisimo-ia/widgets).',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$part = self::norm( is_scalar( $input['part'] ?? '' ) ? (string) ( $input['part'] ?? '' ) : '' );
		if ( '' !== $part && ! in_array( $part, self::PARTS, true ) ) {
			return self::error( 'part', 'Esa parte no existe: usa ' . self::join( self::PARTS, ' o ' ) . ', o ninguna para ver el resumen.' );
		}
		$design = current_user_can( 'edit_theme_options' );
		$css    = self::may_css() && function_exists( 'wp_get_custom_css_post' );
		if ( 'css' === $part ) {
			if ( ! $css ) {
				return self::no_css();
			}
			$now = self::css_now();
			return array( 'css' => array( 'lineas' => self::lines( $now ), 'texto' => self::cut( $now, self::SHOWN_MAX ), 'recortado' => strlen( $now ) > self::SHOWN_MAX ) );
		}
		if ( '' !== $part && ! $design ) {
			return self::no_design();
		}
		if ( 'options' === $part ) {
			$list = self::read_options( 120, self::norm( is_scalar( $input['name'] ?? '' ) ? (string) ( $input['name'] ?? '' ) : '' ) );
			return is_wp_error( $list ) ? $list : array( 'opciones' => $list );
		}
		if ( '' !== $part ) {
			$block = self::need_block();
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( 'templates' === $part ) {
			return array( 'plantillas' => self::read_templates( 'template' ), 'partes' => self::read_templates( 'part' ), 'nota' => 'Para ver el contenido de una: part template con su name.' );
		}
		if ( 'template' === $part ) {
			$found = self::locate( $input );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$text = self::raw_content( $found[1] );
			return array( 'plantilla' => array( 'kind' => $found[0], 'name' => (string) $found[1]->slug, 'titulo' => self::title( $found[1] ), 'personalizada' => 'custom' === (string) $found[1]->source, 'content' => self::cut( $text, self::SHOWN_MAX ), 'recortado' => strlen( $text ) > self::SHOWN_MAX ) );
		}
		if ( 'styles' === $part ) {
			$now = self::styles_now();
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			$flat = self::flat( $now['config'] );
			return array( 'estilos' => array_slice( $flat, 0, 150, true ), 'total' => count( $flat ), 'nota' => 'Sólo lo que se cambió sobre el tema; lo demás sale del tema. Cada clave es la ruta que sirve en set y en remove.' );
		}
		$out = array( 'tema' => array( 'nombre' => self::theme_name(), 'tipo' => self::is_block() ? 'de bloques' : 'clásico' ), 'reparto' => self::sides() );
		if ( $design ) {
			$list            = self::read_options( 25 );
			$out['opciones'] = is_wp_error( $list ) ? array( 'nota' => $list->get_error_message() ) : $list;
		}
		if ( $css ) {
			$out['css'] = array( 'lineas' => self::lines( self::css_now() ), 'nota' => 'Con part css ves el texto.' );
		}
		if ( $design && self::is_block() ) {
			$changed = array();
			foreach ( array( 'template', 'part' ) as $kind ) {
				foreach ( self::read_templates( $kind ) as $row ) {
					if ( ! empty( $row['personalizada'] ) ) {
						$changed[] = $row['titulo'];
					}
				}
			}
			$out['plantillas'] = array( 'con_cambios' => array_slice( $changed, 0, 20 ), 'nota' => 'Con part templates ves todas.' );
			$styles            = self::styles_now();
			$out['estilos']    = array( 'cambiados' => is_wp_error( $styles ) ? 0 : count( self::flat( $styles['config'] ) ), 'nota' => 'Con part styles ves cada uno.' );
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/** @return array|WP_Error Las opciones del tema con su valor de hoy, para el modelo. */
	private static function read_options( $limit, $search = '' ) {
		$fields = self::fields();
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$all = count( $fields );
		if ( '' !== $search ) {
			$fields = array_filter(
				$fields,
				static function ( $f ) use ( $search ) {
					return false !== strpos( self::norm( $f['id'] . ' ' . $f['label'] . ' ' . $f['section'] ), $search );
				}
			);
		}
		$words = array( 'color' => 'color', 'image' => 'imagen', 'header' => 'imagen', 'check' => 'casilla', 'choice' => 'lista', 'number' => 'número', 'page' => 'página', 'text' => 'texto' );
		$rows  = array();
		foreach ( array_slice( $fields, 0, (int) $limit, true ) as $id => $f ) {
			$row = array( 'id' => $id, 'etiqueta' => $f['label'], 'tipo' => $words[ $f['kind'] ] );
			if ( '' !== $f['section'] ) {
				$row['seccion'] = $f['section'];
			}
			try {
				$row['valor'] = self::secret( $f ) ? '(oculto)' : self::say( $f, self::now( $f ) );
			} catch ( \Throwable $e ) {
				$row['valor'] = '(no se pudo leer)';
			}
			if ( $f['choices'] ) {
				$row['opciones'] = array_slice( $f['choices'], 0, 30, true );
			}
			$rows[] = $row;
		}
		$out = array( 'total' => count( $fields ), 'lista' => $rows );
		if ( ! $all ) {
			$out['nota'] = 'Tu tema «' . self::theme_name() . '» no pone opciones propias en el Personalizador.';
		} elseif ( ! $fields ) {
			$out['nota'] = 'Ninguna opción del tema coincide con eso; sin name las ves todas.';
		} elseif ( count( $fields ) > count( $rows ) ) {
			$out['nota'] = 'Hay más: con part options las ves, y con name buscas una por su nombre o su sección.';
		}
		if ( self::$others > 0 ) {
			$out['solo_en_el_personalizador'] = self::count_words( self::$others, 'opción', 'opciones' ) . ' de otro tipo, que sólo se cambian en ' . admin_url( 'customize.php' ) . '.';
		}
		return $out;
	}

	private static function read_templates( $kind ) {
		$rows = array();
		foreach ( self::templates( $kind ) as $t ) {
			$custom = 'custom' === (string) $t->source;
			$row    = array( 'name' => (string) $t->slug, 'titulo' => self::title( $t ), 'personalizada' => $custom );
			if ( $custom && empty( $t->has_theme_file ) ) {
				$row['creada_aqui'] = true;
			}
			if ( 'part' === $kind && ! empty( $t->area ) ) {
				$row['area'] = (string) $t->area;
			}
			$rows[] = $row;
		}
		return array_slice( $rows, 0, 120 );
	}

	/* ------------------------------------------------------------------ */
	/* El Personalizador dentro de la petición.                             */
	/* ------------------------------------------------------------------ */

	/** @return object|WP_Error El Personalizador con los ajustes del tema registrados (una vez por petición). */
	private static function manager() {
		if ( null !== self::$manager ) {
			return self::$manager;
		}
		$fail = self::error( 'customizer', 'No pude abrir las opciones de tu tema: el Personalizador de WordPress no cargó aquí. No cambié nada; se pueden cambiar en ' . admin_url( 'customize.php' ) . '.', 422 );
		try {
			$open = $GLOBALS['wp_customize'] ?? null;
			if ( class_exists( 'WP_Customize_Manager', false ) && $open instanceof WP_Customize_Manager ) {
				// La petición ya es del Personalizador: sus ajustes ya están registrados.
				self::$manager = $open;
				return self::$manager;
			}
			if ( function_exists( 'did_action' ) && ! did_action( 'wp_loaded' ) ) {
				return $fail;
			}
			if ( ! class_exists( 'WP_Customize_Manager', false ) ) {
				$file = ABSPATH . ( defined( 'WPINC' ) ? WPINC : 'wp-includes' ) . '/class-wp-customize-manager.php';
				if ( ! file_exists( $file ) ) {
					self::$manager = $fail;
					return $fail;
				}
				require_once $file;
			}
			// Sin los componentes de widgets ni menús (son de otras herramientas) y sin vista previa de ningún ajuste.
			$none = static function () {
				return array();
			};
			add_filter( 'customize_loaded_components', $none, PHP_INT_MAX );
			try {
				$manager = new WP_Customize_Manager( array( 'settings_previewed' => false ) );
			} finally {
				remove_filter( 'customize_loaded_components', $none, PHP_INT_MAX );
			}
			self::scoped(
				$manager,
				static function () use ( $manager ) {
					$manager->wp_loaded();
				}
			);
			self::$manager = $manager;
		} catch ( \Throwable $e ) {
			self::$manager = $fail;
		}
		return self::$manager;
	}

	/** Corre algo con `$wp_customize` puesto (hay temas que lo leen del global) y lo deja como estaba. */
	private static function scoped( $manager, callable $run ) {
		$had  = array_key_exists( 'wp_customize', $GLOBALS );
		$prev = $GLOBALS['wp_customize'] ?? null;
		$GLOBALS['wp_customize'] = $manager;
		try {
			return $run();
		} finally {
			if ( $had ) {
				$GLOBALS['wp_customize'] = $prev;
			} else {
				unset( $GLOBALS['wp_customize'] );
			}
		}
	}

	/**
	 * Las opciones del tema: cada ajuste `theme_mod` u opción con un control visible que la persona puede usar.
	 *
	 * @return array<string,array>|WP_Error id => `label`, `section`, `kind` (color, image, header, check, choice, number,
	 *                                      page, text), `choices`, `by` (una imagen se guarda por `url` o por `id`),
	 *                                      `mime`, `min`, `max`, `type`, `base`, `setting`.
	 */
	private static function fields() {
		if ( null !== self::$fields ) {
			return self::$fields;
		}
		$manager = self::manager();
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$out    = array();
		$others = array();
		try {
			foreach ( (array) $manager->controls() as $control ) {
				if ( ! is_object( $control ) || ( method_exists( $control, 'check_capabilities' ) && ! $control->check_capabilities() ) ) {
					continue;
				}
				$settings = is_array( $control->settings ?? null ) ? $control->settings : array();
				foreach ( $settings as $key => $setting ) {
					if ( ! is_object( $setting ) ) {
						continue;
					}
					$id   = (string) $setting->id;
					$base = (string) preg_replace( '/\[.*$/s', '', $id );
					if ( in_array( $base, self::HIDDEN, true ) || '' !== self::elsewhere( $id ) ) {
						continue;
					}
					if ( ! in_array( (string) $setting->type, array( 'theme_mod', 'option' ), true ) ) {
						$others[ $id ] = true;
						continue;
					}
					// Un ajuste con varios controles se queda con el suyo (el del mismo id); si no, con el primero.
					if ( isset( $out[ $id ] ) && ( $out[ $id ]['control'] === $id || (string) $control->id !== $id ) ) {
						continue;
					}
					$out[ $id ] = self::field( $manager, $control, $setting, $key, count( $settings ) );
				}
			}
		} catch ( \Throwable $e ) {
			return self::error( 'customizer', 'No pude leer las opciones de tu tema. No cambié nada; se pueden ver en ' . admin_url( 'customize.php' ) . '.', 422 );
		}
		self::$others = count( $others );
		self::$fields = $out;
		return $out;
	}

	private static function field( $manager, $control, $setting, $key, $siblings ) {
		$type    = (string) ( $control->type ?? '' );
		$id      = (string) $setting->id;
		$section = method_exists( $manager, 'get_section' ) ? $manager->get_section( (string) ( $control->section ?? '' ) ) : null;
		$label   = self::clean( (string) ( $control->label ?? '' ), 80 );
		$label   = '' !== $label ? $label : $id;
		if ( $siblings > 1 && is_string( $key ) && 'default' !== $key ) {
			$label .= ' (' . self::clean( $key, 30 ) . ')';
		}
		$map     = array( 'color' => 'color', 'image' => 'image', 'upload' => 'image', 'background' => 'image', 'media' => 'image', 'cropped_image' => 'image', 'header' => 'header', 'checkbox' => 'check', 'select' => 'choice', 'radio' => 'choice', 'number' => 'number', 'range' => 'number', 'dropdown-pages' => 'page' );
		$kind    = $map[ $type ] ?? 'text';
		$choices = array();
		foreach ( is_array( $control->choices ?? null ) ? $control->choices : array() as $value => $name ) {
			// Una lista con grupos: cada grupo trae sus valores.
			foreach ( is_array( $name ) ? $name : array( $value => $name ) as $inner => $said ) {
				if ( is_scalar( $said ) ) {
					$choices[ (string) $inner ] = self::clean( (string) $said, 60 );
				}
			}
		}
		if ( 'choice' === $kind && ! $choices ) {
			$kind = 'text';
		}
		$attrs = is_array( $control->input_attrs ?? null ) ? $control->input_attrs : array();
		$mime  = (string) ( $control->mime_type ?? '' );
		return array(
			'id'      => $id,
			'control' => (string) $control->id,
			'label'   => $label,
			'section' => is_object( $section ) ? self::clean( (string) ( $section->title ?? '' ), 60 ) : '',
			'kind'    => $kind,
			'choices' => 'choice' === $kind ? $choices : array(),
			'by'      => in_array( $type, array( 'media', 'cropped_image' ), true ) ? 'id' : 'url',
			'mime'    => '' !== $mime ? $mime : ( 'upload' === $type ? '' : 'image' ),
			'min'     => is_numeric( $attrs['min'] ?? null ) ? $attrs['min'] + 0 : null,
			'max'     => is_numeric( $attrs['max'] ?? null ) ? $attrs['max'] + 0 : null,
			'type'    => (string) $setting->type,
			'base'    => (string) preg_replace( '/\[.*$/s', '', $id ),
			'setting' => $setting,
		);
	}

	/** Una opción que guarda una clave: su valor no llega al modelo ni se escribe por el chat. */
	private static function secret( array $f ) {
		return (bool) preg_match( '/pass|secret|token|api[\s_-]?key|private[\s_-]?key|clave|contrase|licen[cs]/i', $f['id'] . ' ' . $f['label'] );
	}

	/** «Color de fondo» (en «Colores») */
	private static function named( array $f ) {
		return '«' . $f['label'] . '»' . ( '' !== $f['section'] && self::norm( $f['section'] ) !== self::norm( $f['label'] ) ? ' (en «' . $f['section'] . '»)' : '' );
	}

	/** El valor de hoy de una opción, como lo lee WordPress. */
	private static function now( array $f ) {
		return $f['setting']->value();
	}

	private static function on( $value ) {
		return ! in_array( is_string( $value ) ? strtolower( trim( $value ) ) : $value, array( false, 0, 0.0, '', '0', null, 'false', 'off', 'no' ), true );
	}

	private static function no_image( $value ) {
		return in_array( $value, array( '', 0, '0', false, null, 'remove-header' ), true );
	}

	/** ¿El valor de hoy y el que quedaría son el mismo? */
	private static function equal( array $f, $a, $b ) {
		if ( 'check' === $f['kind'] ) {
			return self::on( $a ) === self::on( $b );
		}
		if ( 'color' === $f['kind'] && is_scalar( $a ) && is_scalar( $b ) ) {
			return strtolower( ltrim( (string) $a, '#' ) ) === strtolower( ltrim( (string) $b, '#' ) );
		}
		if ( in_array( $f['kind'], array( 'image', 'header' ), true ) && ( self::no_image( $a ) || self::no_image( $b ) ) ) {
			return self::no_image( $a ) && self::no_image( $b );
		}
		return self::same( $a, $b );
	}

	/** Un valor en llano, para la tarjeta y para el modelo. */
	private static function say( array $f, $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return 'varios valores';
		}
		switch ( $f['kind'] ) {
			case 'color':
				$text = trim( (string) $value );
				if ( '' === $text ) {
					return 'sin color';
				}
				if ( 'blank' === $text ) {
					return 'oculto';
				}
				return preg_match( '/^#?[0-9a-f]{3}([0-9a-f]{3})?$/i', $text ) ? '#' . strtolower( ltrim( $text, '#' ) ) : self::clip( $text, 40 );
			case 'check':
				return self::on( $value ) ? 'sí' : 'no';
			case 'choice':
				$key = is_bool( $value ) ? ( $value ? '1' : '' ) : (string) $value;
				if ( isset( $f['choices'][ $key ] ) && '' !== $f['choices'][ $key ] ) {
					return '«' . $f['choices'][ $key ] . '»';
				}
				return '' === $key ? 'nada' : '«' . self::clip( $key, 40 ) . '»';
			case 'image':
			case 'header':
				return self::image_say( $value );
			case 'page':
				$page = (int) $value > 0 ? get_post( (int) $value ) : null;
				return $page ? '«' . self::clip( (string) $page->post_title ) . '»' : 'ninguna';
			case 'number':
				return '' === trim( (string) $value ) ? 'nada' : (string) $value;
		}
		$text = trim( (string) $value );
		return '' === $text ? 'nada' : '«' . self::clip( $text, 80 ) . '»';
	}

	private static function image_say( $value ) {
		if ( self::no_image( $value ) ) {
			return 'ninguna';
		}
		if ( is_numeric( $value ) ) {
			$post = get_post( (int) $value );
			$name = $post ? trim( (string) $post->post_title ) : '';
			$name = '' !== $name ? $name : self::file( (int) $value );
			return $post && '' !== $name ? '«' . self::clip( $name ) . '»' : 'una imagen que ya no está en tu biblioteca';
		}
		if ( in_array( $value, array( 'random-default-image', 'random-uploaded-image' ), true ) ) {
			return 'una al azar';
		}
		$path = (string) wp_parse_url( (string) $value, PHP_URL_PATH );
		return '«' . self::clip( '' !== $path ? basename( $path ) : (string) $value ) . '»';
	}

	private static function file( $id ) {
		return basename( (string) get_post_meta( (int) $id, '_wp_attached_file', true ) );
	}

	/** @return mixed|WP_Error Lo que se le manda al ajuste para ese valor (todavía sin sanear), o el error en llano. */
	private static function want( array $f, $value ) {
		$name = self::named( $f );
		if ( is_array( $value ) || is_object( $value ) || null === $value ) {
			return self::error( 'value', $name . ' lleva un solo valor' . ( null === $value ? ' (usa "" para dejarla vacía)' : '' ) . '. Las opciones que llevan varios valores juntos sólo se cambian en ' . admin_url( 'customize.php' ) . '.' );
		}
		switch ( $f['kind'] ) {
			case 'color':
				$text = trim( (string) $value );
				if ( '' === $text ) {
					return '';
				}
				if ( ! preg_match( '/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', $text ) ) {
					return self::error( 'color', '«' . self::clip( $text, 40 ) . '» no es un color que pueda poner en ' . $name . ': va en hexadecimal, como #1a2b3c.' );
				}
				return '#' . strtolower( ltrim( $text, '#' ) );
			case 'check':
				$bool = self::yes_no( $value );
				return null === $bool ? self::error( 'value', $name . ' es una casilla: usa true o false.' ) : $bool;
			case 'choice':
				$key = is_bool( $value ) ? ( $value ? '1' : '' ) : trim( (string) $value );
				if ( isset( $f['choices'][ $key ] ) ) {
					return $key;
				}
				$hits = self::matches( $key, $f['choices'] );
				if ( 1 === count( $hits ) ) {
					return (string) $hits[0];
				}
				$valid = array();
				foreach ( array_slice( $f['choices'], 0, 20, true ) as $k => $said ) {
					$valid[] = '' !== $said && self::norm( $said ) !== self::norm( (string) $k ) ? $k . ' («' . $said . '»)' : (string) $k;
				}
				return self::error( 'value', '«' . self::clip( $key, 40 ) . '» no es una de las opciones de ' . $name . ': usa ' . self::join( $valid, ' o ' ) . '.' );
			case 'number':
				if ( ! is_numeric( $value ) ) {
					return self::error( 'value', $name . ' lleva un número.' );
				}
				$n = $value + 0;
				if ( ( null !== $f['min'] && $n < $f['min'] ) || ( null !== $f['max'] && $n > $f['max'] ) ) {
					return self::error( 'value', $name . ' va ' . ( null !== $f['min'] && null !== $f['max'] ? 'de ' . $f['min'] . ' a ' . $f['max'] : ( null !== $f['min'] ? 'de ' . $f['min'] . ' en adelante' : 'hasta ' . $f['max'] ) ) . '.' );
				}
				return $n;
			case 'image':
			case 'header':
				$text = self::clean( $value, 200 );
				if ( '' === $text || in_array( self::norm( $text ), array( 'ninguna', 'ninguno', 'quitar', 'nada' ), true ) ) {
					return 'header' === $f['kind'] ? 'remove-header' : '';
				}
				$id = self::find_media( $text, $f['mime'] );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				$url = (string) wp_get_attachment_url( $id );
				if ( 'header' === $f['kind'] ) {
					$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $id ) : array();
					return array( 'attachment_id' => (int) $id, 'url' => $url, 'width' => (int) ( $meta['width'] ?? 0 ), 'height' => (int) ( $meta['height'] ?? 0 ) );
				}
				return 'id' === $f['by'] ? (int) $id : $url;
			case 'page':
				$text = self::clean( $value, 200 );
				if ( '' === $text || '0' === $text ) {
					return 0;
				}
				$names = array();
				foreach ( (array) get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 200, 'no_found_rows' => true ) ) as $page ) {
					$names[ (int) $page->ID ] = (string) $page->post_title;
				}
				return self::pick( $text, $names, 'ninguna página publicada' );
		}
		if ( is_bool( $value ) ) {
			return self::error( 'value', $name . ' lleva un texto, no true o false.' );
		}
		$text = (string) $value;
		if ( strlen( $text ) > 20000 ) {
			return self::error( 'value', 'Ese texto es demasiado largo para ' . $name . '.' );
		}
		if ( ! current_user_can( 'unfiltered_html' ) && preg_match( '#<script[\s>]#i', $text ) ) {
			return self::forbidden( 'Ese texto trae un script, y tu usuario no puede poner código en el sitio.' );
		}
		return $text;
	}

	/** Una imagen (o archivo) de la biblioteca por su título o el nombre de su archivo. */
	private static function find_media( $name, $mime ) {
		if ( preg_match( '#^https?://#i', $name ) && function_exists( 'attachment_url_to_postid' ) ) {
			$id = (int) attachment_url_to_postid( $name );
			if ( $id > 0 ) {
				return $id;
			}
		}
		$base  = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 100, 'no_found_rows' => true, 'suppress_filters' => true ) + ( '' !== $mime ? array( 'post_mime_type' => $mime ) : array() );
		$lists = array(
			get_posts( $base + array( 'title' => $name ) ),
			get_posts( $base + array( 's' => $name ) ),
			get_posts( $base + array( 'meta_query' => array( array( 'key' => '_wp_attached_file', 'value' => $name, 'compare' => 'LIKE' ) ) ) ),
		);
		$names = array();
		$shown = array();
		foreach ( $lists as $list ) {
			foreach ( (array) $list as $post ) {
				if ( ! is_object( $post ) || 'attachment' !== $post->post_type || ( '' !== $mime && 0 !== strpos( (string) ( $post->post_mime_type ?? '' ), $mime ) ) ) {
					continue;
				}
				$file                     = self::file( (int) $post->ID );
				$names[ (int) $post->ID ] = array_filter( array( (string) $post->post_title, $file, (string) preg_replace( '/\.[a-z0-9]+$/i', '', $file ) ), 'strlen' );
				$shown[ (int) $post->ID ] = self::image_say( (int) $post->ID ) . ( '' !== $file ? ' (' . self::clip( $file ) . ')' : '' );
			}
		}
		return self::pick( $name, $names, 'image' === $mime ? 'ninguna imagen en tu biblioteca' : 'ningún archivo en tu biblioteca', $shown );
	}

	/** El ajuste que de verdad se guarda para una opción (la imagen de cabecera va por su ajuste de datos). */
	private static function save_id( array $f ) {
		return 'header' === $f['kind'] ? 'header_image_data' : $f['id'];
	}

	/**
	 * Las ramas que una opción escribe, por su clave en el registro («theme_mod:pie[texto]»): tipo, raíz y claves dentro
	 * de ella. La copia para deshacer lleva sólo esa rama, nunca a sus vecinas de la misma raíz.
	 */
	private static function branches( array $f ) {
		$out = array();
		foreach ( 'header' === $f['kind'] ? array( 'theme_mod:header_image', 'theme_mod:header_image_data' ) : array( $f['type'] . ':' . $f['id'] ) as $key ) {
			$out[ $key ] = self::branch_of( $key );
		}
		return $out;
	}

	/** «theme_mod:pie[texto]» → [theme_mod, pie, [texto]]. */
	private static function branch_of( $key ) {
		list( $type, $id ) = explode( ':', (string) $key, 2 ) + array( '', '' );
		$keys              = preg_split( '/\[/', str_replace( ']', '', $id ) );
		$base              = (string) array_shift( $keys );
		return array( $type, $base, $keys );
	}

	/** El valor exacto guardado de un `theme_mod` u opción, y si existía. */
	private static function root( $type, $base ) {
		if ( 'option' === $type ) {
			return self::raw( $base );
		}
		$mods = get_theme_mods();
		return is_array( $mods ) && array_key_exists( $base, $mods ) ? array( 'exists' => true, 'value' => $mods[ $base ] ) : array( 'exists' => false, 'value' => null );
	}

	/** El valor exacto guardado de una rama y si existía (`root`: si existía su raíz). */
	private static function branch( array $at ) {
		$root = self::root( $at[0], $at[1] );
		$none = array( 'exists' => false, 'value' => null, 'root' => ! empty( $root['exists'] ) );
		if ( empty( $root['exists'] ) ) {
			return $none;
		}
		$value = $root['value'];
		foreach ( $at[2] as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $none;
			}
			$value = $value[ $key ];
		}
		return array( 'exists' => true, 'value' => $value, 'root' => true );
	}

	/** Regresa una rama a su copia sin tocar a sus vecinas (la quita si no existía); true si quedó así. */
	private static function put_branch( array $at, array $before ) {
		list( $type, $base, $keys ) = $at;
		$whole                      = array( 'exists' => ! empty( $before['exists'] ), 'value' => $before['value'] ?? null );
		if ( $keys ) {
			$root  = self::root( $type, $base );
			$value = ! empty( $root['exists'] ) && is_array( $root['value'] ) ? $root['value'] : array();
			if ( ! empty( $before['exists'] ) ) {
				$value = self::with( $value, $keys, $before['value'] );
			} elseif ( self::has( $value, $keys ) ) {
				$value = self::without( $value, $keys );
			}
			// La raíz que no existía y vuelve a quedar vacía, se quita.
			$whole = array() === $value && empty( $before['root'] ) ? array( 'exists' => false, 'value' => null ) : array( 'exists' => true, 'value' => $value );
		}
		if ( 'option' === $type ) {
			self::put_back( $base, $whole );
		} elseif ( empty( $whole['exists'] ) ) {
			remove_theme_mod( $base );
		} else {
			set_theme_mod( $base, $whole['value'] );
		}
		return self::print_of( self::branch( $at ) ) === self::print_of( $before );
	}

	/** La copia para deshacer, guardada y COMPROBADA antes de escribir: su identificador, o el error (y no se escribe). */
	private static function open_entry( array $entry ) {
		$id   = self::begin( $entry );
		$kept = self::get( $id );
		if ( ! $kept || ! array_key_exists( 'before', $kept ) || ! self::same( $kept['before'], $entry['before'] ) ) {
			if ( $kept ) {
				self::drop( $id );
			}
			return self::error( 'no_copy', 'No pude guardar la copia para deshacer este cambio, así que no cambié nada.', 422 );
		}
		return $id;
	}

	private static function too_big( $what, $how = 'Mándalo en partes más chicas.' ) {
		return self::error( 'too_big', $what . ' de ' . number_format( self::CARD_MAX, 0, '', ' ' ) . ' caracteres, que es lo más que cabe en la tarjeta para verlo entero antes de aceptar. ' . $how, 422 );
	}

	/** La huella de un valor guardado (para saber si alguien lo cambió después). */
	private static function print_of( array $root ) {
		return md5( (string) wp_json_encode( array( ! empty( $root['exists'] ), ! empty( $root['exists'] ) ? $root['value'] : null ) ) );
	}

	/** @return mixed|WP_Error El valor como lo dejaría el propio ajuste (validado y saneado por él). */
	private static function sanitized( $manager, array $f, $raw ) {
		$save    = self::save_id( $f );
		$setting = $manager->get_setting( $save );
		$missing = new \stdClass();
		if ( ! is_object( $setting ) ) {
			return self::error( 'customizer', 'No encontré cómo guarda tu tema ' . self::named( $f ) . '. No cambié nada.', 422 );
		}
		if ( method_exists( $setting, 'check_capabilities' ) && ! $setting->check_capabilities() ) {
			return self::forbidden( 'Tu usuario no puede cambiar ' . self::named( $f ) . '.' );
		}
		try {
			$out = self::scoped(
				$manager,
				static function () use ( $manager, $setting, $save, $raw, $missing ) {
					$manager->set_post_value( $save, $raw );
					$valid = $manager->validate_setting_values( array( $save => $raw ) );
					$valid = is_array( $valid ) && array_key_exists( $save, $valid ) ? $valid[ $save ] : false;
					return true === $valid ? $setting->post_value( $missing ) : ( is_wp_error( $valid ) ? $valid : $missing );
				}
			);
		} catch ( \Throwable $e ) {
			$out = $missing;
		}
		if ( is_wp_error( $out ) || $missing === $out ) {
			$why = is_wp_error( $out ) ? self::clip( wp_strip_all_tags( (string) $out->get_error_message() ), 160 ) : '';
			return self::error( 'rejected', 'Tu tema no aceptó ese valor para ' . self::named( $f ) . ( '' !== $why ? ' («' . $why . '»)' : '' ) . '. No cambié nada.', 422 );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Planes.                                                              */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		switch ( is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '' ) {
			case 'set_options':
				return self::plan_options( $input );
			case 'set_css':
				return self::plan_css( $input );
			case 'set_styles':
				return self::plan_styles( $input );
			case 'edit_template':
				return self::plan_template( $input, false );
			case 'reset_template':
				return self::plan_template( $input, true );
		}
		return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( self::READS, self::ACTIONS ), ' o ' ) . '.' );
	}

	/** @return array|WP_Error `changes`: id => `label`, `from` y `to` (en llano), `value` (lo que se manda) y `expect`. */
	private static function plan_options( array $input ) {
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'missing', 'Falta qué opción cambiar: set con {id: valor}. Con action get y part options ves las que hay.' );
		}
		foreach ( array_keys( $set ) as $id ) {
			$where = self::elsewhere( (string) $id );
			if ( '' !== $where ) {
				return self::error( 'elsewhere', $where );
			}
		}
		if ( ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'customize' ) ) {
			return self::no_design();
		}
		$fields = self::fields();
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$manager = self::manager();
		$changes = array();
		$shown   = 0;
		foreach ( $set as $id => $value ) {
			$id = trim( (string) $id );
			if ( ! isset( $fields[ $id ] ) ) {
				$labels = array();
				foreach ( $fields as $key => $f ) {
					$labels[ $key ] = $f['label'];
				}
				$hits = self::matches( $id, $labels );
				if ( 1 !== count( $hits ) ) {
					$valid = array();
					foreach ( array_slice( $fields, 0, 8, true ) as $key => $f ) {
						$valid[] = $key . ' («' . self::clip( $f['label'], 30 ) . '»)';
					}
					return self::error( 'unknown_option', 'Tu tema no tiene la opción «' . self::clip( $id, 40 ) . '».' . ( $valid ? ' Las que puedo cambiar aquí: ' . implode( ', ', $valid ) . ( count( $fields ) > 8 ? ' y más (action get con part options las dice todas)' : '' ) . '.' : ' No pone opciones propias en el Personalizador.' ) );
				}
				$id = (string) $hits[0];
			}
			$f = $fields[ $id ];
			if ( self::secret( $f ) ) {
				return self::error( 'secret', 'Las claves no pasan por el chat: ' . self::named( $f ) . ' se escribe en ' . admin_url( 'customize.php' ) . '.' );
			}
			$raw = self::want( $f, $value );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			$new = self::sanitized( $manager, $f, $raw );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			// La imagen de cabecera se guarda con sus datos; lo que se ve y se compara es su dirección.
			$to  = 'header' === $f['kind'] ? ( is_array( $raw ) ? (string) $raw['url'] : '' ) : $new;
			$now = self::now( $f );
			if ( self::equal( $f, $now, $to ) ) {
				continue;
			}
			$changes[ $id ] = array( 'label' => self::named( $f ), 'from' => self::say( $f, $now ), 'to' => self::say( $f, 'header' === $f['kind'] && is_array( $raw ) ? $raw['attachment_id'] : $to ), 'value' => $raw, 'expect' => $to );
			// Un texto que la frase de la tarjeta no enseña tal cual va ENTERO a «Ver detalles»: nada se guarda sin verse.
			if ( 'text' === $f['kind'] && ( ! is_scalar( $to ) || self::clip( trim( (string) $to ), 80 ) !== (string) $to ) ) {
				$changes[ $id ]['full'] = is_scalar( $to ) ? (string) $to : (string) wp_json_encode( $to, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				$shown                 += strlen( $changes[ $id ]['full'] );
			}
		}
		if ( ! $changes ) {
			return self::error( 'nothing', 'Las opciones de tu tema ya están así: no hay nada que cambiar.' );
		}
		if ( $shown > self::CARD_MAX ) {
			return self::too_big( 'Esos textos pasan', 'Cámbialos de uno en uno.' );
		}
		return array( 'do' => 'set_options', 'changes' => $changes );
	}

	/** El CSS adicional de hoy, tal como está guardado. */
	private static function css_now() {
		$post = function_exists( 'wp_get_custom_css_post' ) ? wp_get_custom_css_post() : null;
		return is_object( $post ) ? (string) $post->post_content : '';
	}

	private static function lines( $text ) {
		$text = rtrim( str_replace( "\r\n", "\n", (string) $text ) );
		return '' === trim( $text ) ? 0 : substr_count( $text, "\n" ) + 1;
	}

	private static function cut( $text, $max ) {
		$text = (string) $text;
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		return function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
	}

	private static function line_words( $n ) {
		return self::count_words( $n, 'línea', 'líneas' );
	}

	private static function plan_css( array $input ) {
		if ( ! self::may_css() ) {
			return self::no_css();
		}
		if ( ! function_exists( 'wp_get_custom_css_post' ) || ! function_exists( 'wp_update_custom_css_post' ) ) {
			return self::error( 'no_css', 'Este WordPress no tiene CSS adicional.', 422 );
		}
		$mode = self::one_of( $input['mode'] ?? 'append', array( 'append', 'replace' ), 'mode' );
		if ( is_wp_error( $mode ) ) {
			return $mode;
		}
		if ( ! is_string( $input['css'] ?? null ) ) {
			return self::error( 'missing', 'Falta el CSS: css con el texto (con mode replace y css "" se quita todo).' );
		}
		$css = trim( str_replace( "\r\n", "\n", $input['css'] ) );
		if ( 'append' === $mode && '' === $css ) {
			return self::error( 'missing', 'Falta el CSS que se agrega.' );
		}
		// La regla del Personalizador: el CSS no puede cerrar su propia etiqueta; y aquí tampoco abre un script.
		if ( preg_match( '#</style(?:[\s/>]|$)#i', $css ) || preg_match( '#<script[\s>]|<\?php#i', $css ) ) {
			return self::error( 'markup', 'Eso no es sólo CSS: trae marcado («</style» o un script), y WordPress no lo acepta. No cambié nada.' );
		}
		if ( strlen( $css ) > self::CARD_MAX ) {
			return self::too_big( 'Ese CSS pasa', 'Mándalo en partes: la primera con el mode que querías y las demás con mode append.' );
		}
		$old = self::css_now();
		$new = 'replace' === $mode ? $css : ( '' !== trim( $old ) ? rtrim( $old ) . "\n\n" : '' ) . $css;
		if ( strlen( $new ) > self::TEXT_MAX ) {
			return self::error( 'too_big', 'Con eso, el CSS adicional de tu sitio pesaría demasiado para guardarlo por aquí.', 422 );
		}
		if ( $new === $old || ( '' === trim( $new ) && '' === trim( $old ) ) ) {
			return self::error( 'nothing', 'El CSS adicional de tu sitio ya está así: no hay nada que cambiar.' );
		}
		return array( 'do' => 'set_css', 'mode' => $mode, 'css' => $css, 'new' => $new, 'old' => md5( $old ), 'had' => self::lines( $old ), 'adds' => self::lines( $css ), 'left' => self::lines( $new ), 'undo' => strlen( $old ) <= self::COPY_MAX );
	}

	/* ---- Plantillas y partes ---- */

	private static function post_type( $kind ) {
		return 'part' === $kind ? 'wp_template_part' : 'wp_template';
	}

	private static function templates( $kind ) {
		$list = function_exists( 'get_block_templates' ) ? get_block_templates( array(), self::post_type( $kind ) ) : array();
		return array_values( array_filter( (array) $list, 'is_object' ) );
	}

	private static function by_id( $kind, $id ) {
		$t = function_exists( 'get_block_template' ) ? get_block_template( (string) $id, self::post_type( $kind ) ) : null;
		return is_object( $t ) ? $t : null;
	}

	private static function title( $t ) {
		$title = self::clean( is_scalar( $t->title ?? '' ) ? (string) ( $t->title ?? '' ) : '', 80 );
		return '' !== $title ? $title : (string) $t->slug;
	}

	/** «la plantilla «Página»» o «la parte «Cabecera»». */
	private static function tpl_words( $kind, $t ) {
		return ( 'part' === $kind ? 'la parte de plantilla «' : 'la plantilla «' ) . self::title( $t ) . '»';
	}

	/** El contenido tal como está guardado (la copia del usuario) o como lo trae el tema. */
	private static function raw_content( $t ) {
		if ( 'custom' === (string) $t->source && ! empty( $t->wp_id ) ) {
			$post = get_post( (int) $t->wp_id );
			if ( $post ) {
				return (string) $post->post_content;
			}
		}
		return (string) $t->content;
	}

	/** @return string|WP_Error template o part, como lo diga el modelo. */
	private static function kind_of( $value ) {
		$key = self::norm( is_scalar( $value ) ? (string) $value : '' );
		$map = array( 'template' => 'template', 'plantilla' => 'template', 'wp_template' => 'template', 'part' => 'part', 'parte' => 'part', 'template_part' => 'part', 'template-part' => 'part', 'wp_template_part' => 'part' );
		return $map[ $key ] ?? self::error( 'value', '«' . self::clip( $key, 30 ) . '» no sirve para kind: usa template o part.' );
	}

	private static function template( $kind, $name ) {
		$name = self::clean( $name, 120 );
		if ( '' === $name ) {
			return self::error( 'missing', 'Falta cuál: name con el nombre de la plantilla o de la parte (part templates las dice).' );
		}
		$names = array();
		$shown = array();
		$all   = array();
		foreach ( self::templates( $kind ) as $t ) {
			$all[ (string) $t->id ]   = $t;
			$names[ (string) $t->id ] = array( (string) $t->slug, self::title( $t ) );
			$shown[ (string) $t->id ] = '«' . self::title( $t ) . '» (' . $t->slug . ')';
		}
		$hit = self::pick( $name, $names, 'part' === $kind ? 'ninguna parte de plantilla' : 'ninguna plantilla', $shown );
		return is_wp_error( $hit ) ? $hit : $all[ $hit ];
	}

	/** @return array|WP_Error [kind, plantilla]: con kind, ahí; sin kind, entre las plantillas y luego entre las partes. */
	private static function locate( array $input ) {
		$given = is_scalar( $input['kind'] ?? '' ) ? trim( (string) ( $input['kind'] ?? '' ) ) : '';
		$kinds = array( 'template', 'part' );
		if ( '' !== $given ) {
			$kind = self::kind_of( $given );
			if ( is_wp_error( $kind ) ) {
				return $kind;
			}
			$kinds = array( $kind );
		}
		$found = null;
		foreach ( $kinds as $kind ) {
			$found = self::template( $kind, $input['name'] ?? '' );
			if ( ! is_wp_error( $found ) ) {
				return array( $kind, $found );
			}
			if ( self::ERR . 'not_found' !== $found->get_error_code() ) {
				return $found;
			}
		}
		return count( $kinds ) > 1 ? self::error( 'not_found', 'No encontré ninguna plantilla ni parte de plantilla que se llame «' . self::clip( self::clean( $input['name'] ?? '', 120 ) ) . '». Con part templates ves las que hay.' ) : $found;
	}

	/** @return int|WP_Error Cuántos bloques de primer nivel trae, o por qué ese contenido no sirve de plantilla. */
	private static function blocks( $content ) {
		preg_match_all( self::TOKENS, (string) $content, $found, PREG_SET_ORDER );
		$open = array();
		$top  = 0;
		foreach ( $found as $m ) {
			$name = ( '' !== (string) ( $m['namespace'] ?? '' ) ? $m['namespace'] : 'core/' ) . $m['name'];
			if ( '' !== (string) ( $m['attrs'] ?? '' ) && ! is_array( json_decode( trim( $m['attrs'] ), true ) ) ) {
				return self::error( 'broken_blocks', 'El bloque «' . self::clip( $name, 40 ) . '» trae sus datos mal escritos. No cambié nada.' );
			}
			if ( '' !== (string) ( $m['closer'] ?? '' ) ) {
				if ( array_pop( $open ) !== $name ) {
					return self::error( 'broken_blocks', 'Los bloques de ese contenido no cierran bien (sobra o falta el cierre de «' . self::clip( $name, 40 ) . '»). No cambié nada.' );
				}
				continue;
			}
			$top += $open ? 0 : 1;
			if ( '' === (string) ( $m['void'] ?? '' ) ) {
				$open[] = $name;
			}
		}
		if ( $open ) {
			return self::error( 'broken_blocks', 'Los bloques de ese contenido no cierran bien (falta el cierre de «' . self::clip( (string) end( $open ), 40 ) . '»). No cambié nada.' );
		}
		return 0 === $top ? self::error( 'no_blocks', 'El contenido de una plantilla va en bloques de WordPress (<!-- wp:… -->) y ahí no hay ninguno. No cambié nada.' ) : $top;
	}

	private static function plan_template( array $input, $reset ) {
		$block = self::need_block();
		if ( is_wp_error( $block ) ) {
			return $block;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return self::no_design();
		}
		$found = self::locate( $input );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $kind, $t ) = $found;
		$custom = 'custom' === (string) $t->source;
		$old    = self::raw_content( $t );
		$words  = self::tpl_words( $kind, $t );
		if ( $reset ) {
			if ( ! $custom ) {
				return self::error( 'nothing', self::ucfirst( $words ) . ' ya está como la trae tu tema: no tiene cambios que quitar.' );
			}
			if ( empty( $t->has_theme_file ) ) {
				return self::error( 'own', self::ucfirst( $words ) . ' se creó en el editor del sitio: tu tema no trae una versión a la cual volver, así que no la quito por aquí.', 422 );
			}
			return array( 'do' => 'reset_template', 'kind' => $kind, 'id' => (string) $t->id, 'words' => $words, 'old' => md5( $old ), 'undo' => strlen( $old ) <= self::COPY_MAX );
		}
		if ( ! is_string( $input['content'] ?? null ) || '' === trim( $input['content'] ) ) {
			return self::error( 'missing', 'Falta el contenido nuevo: content, en bloques de WordPress. Una plantilla vacía dejaría páginas en blanco.' );
		}
		$content = str_replace( "\r\n", "\n", $input['content'] );
		if ( strlen( $content ) > self::CARD_MAX ) {
			return self::too_big( 'Ese contenido pasa', 'Una plantilla así de grande se cambia en el editor del sitio.' );
		}
		$count = self::blocks( $content );
		if ( is_wp_error( $count ) ) {
			return $count;
		}
		if ( ! current_user_can( 'unfiltered_html' ) && preg_match( '#<script[\s>]#i', $content ) ) {
			return self::forbidden( 'Ese contenido trae un script, y tu usuario no puede poner código en el sitio.' );
		}
		if ( $content === $old ) {
			return self::error( 'nothing', self::ucfirst( $words ) . ' ya tiene ese contenido: no hay nada que cambiar.' );
		}
		$had = self::blocks( $old );
		return array( 'do' => 'edit_template', 'kind' => $kind, 'id' => (string) $t->id, 'words' => $words, 'old' => md5( $old ), 'was_custom' => $custom, 'content' => $content, 'had' => is_wp_error( $had ) ? 0 : $had, 'left' => $count, 'undo' => ! $custom || strlen( $old ) <= self::COPY_MAX );
	}

	/* ---- Estilos globales ---- */

	/** @return array|WP_Error `id` de la entrada del usuario (0 si no hay), `raw` (su JSON) y `config` (styles y settings). */
	private static function styles_now() {
		if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) || ! method_exists( 'WP_Theme_JSON_Resolver', 'get_user_data_from_wp_global_styles' ) ) {
			return self::error( 'no_styles', 'Este WordPress no tiene estilos globales.', 422 );
		}
		$cpt  = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$raw  = is_array( $cpt ) && isset( $cpt['post_content'] ) ? (string) $cpt['post_content'] : '';
		$data = '' !== $raw ? json_decode( $raw, true ) : array();
		$data = is_array( $data ) && ! empty( $data['isGlobalStylesUserThemeJSON'] ) ? $data : array();
		return array(
			'id'     => is_array( $cpt ) ? (int) ( $cpt['ID'] ?? 0 ) : 0,
			'raw'    => $raw,
			'config' => array( 'styles' => is_array( $data['styles'] ?? null ) ? $data['styles'] : array(), 'settings' => is_array( $data['settings'] ?? null ) ? $data['settings'] : array() ),
		);
	}

	/** @return string[]|WP_Error Las claves de una ruta como `styles.blocks.core/button.color.background`. */
	private static function path( $path ) {
		$keys = is_scalar( $path ) ? explode( '.', trim( (string) $path ) ) : array();
		if ( count( $keys ) < 2 || count( $keys ) > 9 || ! in_array( $keys[0], array( 'styles', 'settings' ), true ) ) {
			return self::error( 'path', '«' . self::clip( is_scalar( $path ) ? (string) $path : '', 60 ) . '» no es una ruta de estilo: empieza por styles o settings y va con puntos, como styles.color.background o styles.elements.link.color.text.' );
		}
		foreach ( $keys as $key ) {
			if ( ! preg_match( '#^[A-Za-z0-9_:/-]{1,60}$#', $key ) ) {
				return self::error( 'path', '«' . self::clip( (string) $path, 60 ) . '» no es una ruta de estilo: revisa «' . self::clip( $key, 30 ) . '».' );
			}
		}
		if ( in_array( 'css', array_map( 'strtolower', $keys ), true ) ) {
			return self::css_elsewhere();
		}
		return $keys;
	}

	private static function css_elsewhere() {
		return self::error( 'elsewhere', 'El CSS no se cambia dentro de los estilos globales por aquí: usa action set_css (el CSS adicional de WordPress).' );
	}

	private static function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/** @return true|WP_Error ¿Sirve ese valor (una hoja, o una lista entera) para un estilo? Sin CSS ni marcado en ningún nivel. */
	private static function style_value( $name, $value, $depth = 0 ) {
		$bad = self::error( 'value', 'Ese valor no sirve para «' . $name . '». Para quitar un estilo usa remove.' );
		if ( is_array( $value ) ) {
			if ( ! $value || $depth > 6 ) {
				return $bad;
			}
			foreach ( $value as $key => $inner ) {
				if ( 0 === strcasecmp( (string) $key, 'css' ) ) {
					return self::css_elsewhere();
				}
				if ( ! is_int( $key ) && ! preg_match( '#^[A-Za-z0-9_:/-]{1,60}$#', (string) $key ) ) {
					return $bad;
				}
				$ok = self::style_value( $name, $inner, $depth + 1 );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
			}
			return true;
		}
		if ( null === $value || is_object( $value ) || ( is_string( $value ) && ( strlen( $value ) > 2000 || preg_match( '#</style|<script#i', $value ) ) ) ) {
			return $bad;
		}
		return true;
	}

	/**
	 * Un valor como hojas: un objeto se cambia hoja por hoja (cada una con su frase en la tarjeta, y se mezcla con lo
	 * que ya había); una lista se reemplaza entera (y va entera a «Ver detalles»).
	 *
	 * @return array<string,array{0:string[],1:mixed}>|WP_Error ruta => [claves, valor].
	 */
	private static function leaves( array $keys, $value, $depth = 0 ) {
		$name = implode( '.', $keys );
		if ( is_array( $value ) && $value && ! self::is_list( $value ) ) {
			$out = array();
			foreach ( $value as $key => $inner ) {
				if ( $depth > 8 || ! preg_match( '#^[A-Za-z0-9_:/-]{1,60}$#', (string) $key ) ) {
					return self::error( 'path', '«' . self::clip( $name . '.' . $key, 60 ) . '» no es una ruta de estilo.' );
				}
				$more = self::path( $name . '.' . $key );
				$got  = is_wp_error( $more ) ? $more : self::leaves( $more, $inner, $depth + 1 );
				if ( is_wp_error( $got ) ) {
					return $got;
				}
				$out += $got;
			}
			return $out;
		}
		$ok = self::style_value( $name, $value );
		return is_wp_error( $ok ) ? $ok : array( $name => array( $keys, $value ) );
	}

	/** Una lista, hoja por hoja, para «Ver detalles»: [nombre (1, clave), valor]. */
	private static function list_rows( $label, $value, array $trail = array() ) {
		if ( ! is_array( $value ) ) {
			return array( array( $label . ( $trail ? ' (' . implode( ', ', $trail ) . ')' : '' ), is_bool( $value ) ? ( $value ? 'sí' : 'no' ) : (string) $value ) );
		}
		$rows = array();
		foreach ( $value as $key => $inner ) {
			$rows = array_merge( $rows, self::list_rows( $label, $inner, array_merge( $trail, array( is_int( $key ) ? $key + 1 : $key ) ) ) );
		}
		return $rows;
	}

	/**
	 * Las filas de «Ver detalles» con un nombre que la tarjeta no confunda: toma por filas viejas las que llevan «›»,
	 * «(número)» o se llaman «Herramienta», y las cambiaría por otras (legacy_details()): lo guardado dejaría de verse.
	 */
	private static function rows( array $rows ) {
		foreach ( $rows as $i => $row ) {
			$label          = str_replace( array( '›', '(número)' ), array( '/', '(numero)' ), (string) $row[0] );
			$rows[ $i ][0] = 'Herramienta' === $label ? '«Herramienta»' : $label;
		}
		return array_values( $rows );
	}

	/** ¿La frase de la tarjeta enseña ese texto tal cual (o lo nombra sin perder nada, como un valor del tema)? */
	private static function style_whole( $text ) {
		$text = (string) $text;
		return self::clip( trim( $text ), 60 ) === $text || preg_match( '/^var:preset\|[a-z-]+\|[a-z0-9-]+$/i', $text ) || preg_match( '/^var\(--wp--preset--[a-z-]+--[a-z0-9-]+\)$/i', $text );
	}

	private static function has( array $tree, array $keys ) {
		foreach ( $keys as $key ) {
			if ( ! is_array( $tree ) || ! array_key_exists( $key, $tree ) ) {
				return false;
			}
			$tree = $tree[ $key ];
		}
		return true;
	}

	private static function dig( array $tree, array $keys ) {
		foreach ( $keys as $key ) {
			$tree = $tree[ $key ];
		}
		return $tree;
	}

	private static function with( array $tree, array $keys, $value ) {
		$key = array_shift( $keys );
		if ( ! $keys ) {
			$tree[ $key ] = $value;
			return $tree;
		}
		$tree[ $key ] = self::with( isset( $tree[ $key ] ) && is_array( $tree[ $key ] ) ? $tree[ $key ] : array(), $keys, $value );
		return $tree;
	}

	/** Quita una ruta y los padres que queden vacíos. */
	private static function without( array $tree, array $keys ) {
		$key = array_shift( $keys );
		if ( ! $keys ) {
			unset( $tree[ $key ] );
			return $tree;
		}
		$tree[ $key ] = self::without( $tree[ $key ], $keys );
		if ( array() === $tree[ $key ] ) {
			unset( $tree[ $key ] );
		}
		return $tree;
	}

	/** Un árbol como ruta => valor (las listas, como JSON corto). */
	private static function flat( array $tree, $prefix = '' ) {
		$out = array();
		foreach ( $tree as $key => $value ) {
			$path = '' === $prefix ? (string) $key : $prefix . '.' . $key;
			if ( array() === $value ) {
				continue;
			}
			if ( is_array( $value ) && ! isset( $value[0] ) ) {
				$out += self::flat( $value, $path );
			} else {
				$json         = is_array( $value ) ? (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
				$out[ $path ] = is_array( $value ) ? ( strlen( $json ) > 300 ? self::cut( $json, 300 ) . '… (recortado)' : $json ) : $value;
			}
		}
		return $out;
	}

	private static function style_say( $value ) {
		if ( is_array( $value ) ) {
			// Lo que se guarda nunca se dice así sin más: una lista nueva va entera a «Ver detalles».
			return $value && self::is_list( $value ) ? 'una lista con ' . self::count_words( count( $value ), 'elemento', 'elementos' ) : self::count_words( count( self::flat( $value ) ), 'valor', 'valores' );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'sí' : 'no';
		}
		$text = trim( (string) $value );
		if ( preg_match( '/^var:preset\|[a-z-]+\|([a-z0-9-]+)$/i', $text, $m ) || preg_match( '/^var\(--wp--preset--[a-z-]+--([a-z0-9-]+)\)$/i', $text, $m ) ) {
			return '«' . $m[1] . '» de tu tema';
		}
		return '' === $text ? 'nada' : self::clip( $text, 60 );
	}

	/** Una ruta de estilo en llano: «El color de fondo del sitio», «El tamaño de letra de los títulos»… */
	private static function style_words( array $keys ) {
		$root = array_shift( $keys );
		$who  = '';
		$when = '';
		$els  = array( 'link' => 'los enlaces', 'button' => 'los botones', 'heading' => 'los títulos', 'caption' => 'los pies de imagen', 'cite' => 'las citas', 'h1' => 'los títulos de primer nivel', 'h2' => 'los títulos de segundo nivel', 'h3' => 'los títulos de tercer nivel', 'h4' => 'los títulos de cuarto nivel', 'h5' => 'los títulos de quinto nivel', 'h6' => 'los títulos de sexto nivel' );
		if ( 'blocks' === ( $keys[0] ?? '' ) && isset( $keys[1] ) ) {
			$who  = 'el bloque «' . preg_replace( '#^core/#', '', $keys[1] ) . '»';
			$keys = array_slice( $keys, 2 );
		}
		if ( 'elements' === ( $keys[0] ?? '' ) && isset( $keys[1] ) ) {
			$who  = ( $els[ $keys[1] ] ?? '«' . $keys[1] . '»' ) . ( '' !== $who ? ' de ' . $who : '' );
			$keys = array_slice( $keys, 2 );
		}
		if ( isset( $keys[0] ) && ':' === $keys[0][0] ) {
			$states = array( ':hover' => ' al pasar el cursor', ':focus' => ' al recibir el foco', ':active' => ' al presionar', ':visited' => ' ya visitados' );
			$when   = $states[ $keys[0] ] ?? ' (' . $keys[0] . ')';
			$keys   = array_slice( $keys, 1 );
		}
		$props = array(
			'color.background' => 'el color de fondo', 'color.text' => 'el color del texto', 'color.gradient' => 'el degradado de fondo', 'color.palette' => 'la paleta de colores',
			'typography.fontSize' => 'el tamaño de letra', 'typography.fontFamily' => 'el tipo de letra', 'typography.lineHeight' => 'el interlineado', 'typography.fontWeight' => 'el grosor de la letra', 'typography.fontStyle' => 'el estilo de la letra', 'typography.letterSpacing' => 'el espacio entre letras', 'typography.textTransform' => 'las mayúsculas', 'typography.textDecoration' => 'el subrayado', 'typography.fontFamilies' => 'los tipos de letra', 'typography.fontSizes' => 'los tamaños de letra',
			'spacing.blockGap' => 'la separación entre bloques', 'spacing.padding' => 'el espacio interior', 'spacing.margin' => 'el margen',
			'border.radius' => 'el redondeo de las esquinas', 'border.color' => 'el color del borde', 'border.width' => 'el grosor del borde', 'border.style' => 'el estilo del borde', 'shadow' => 'la sombra',
			'layout.contentSize' => 'el ancho del contenido', 'layout.wideSize' => 'el ancho amplio',
		);
		$sides = array( 'top' => ' de arriba', 'right' => ' de la derecha', 'bottom' => ' de abajo', 'left' => ' de la izquierda' );
		$rest  = implode( '.', $keys );
		$side  = '';
		if ( ! isset( $props[ $rest ] ) && count( $keys ) > 1 && isset( $sides[ end( $keys ) ] ) ) {
			$side = $sides[ end( $keys ) ];
			$rest = implode( '.', array_slice( $keys, 0, -1 ) );
		}
		$prop = isset( $props[ $rest ] ) ? $props[ $rest ] . $side : '«' . implode( ' · ', $keys ) . '»';
		if ( '' !== $who ) {
			$of = 0 === strpos( $who, 'el ' ) ? 'del ' . substr( $who, 3 ) : 'de ' . $who;
		} else {
			$of = 'settings' === $root ? 'en los ajustes del tema' : 'del sitio';
		}
		return self::ucfirst( $prop ) . ' ' . $of . $when;
	}

	private static function plan_styles( array $input ) {
		$block = self::need_block();
		if ( is_wp_error( $block ) ) {
			return $block;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return self::no_design();
		}
		$set    = is_array( $input['set'] ?? null ) ? $input['set'] : array();
		$remove = is_array( $input['remove'] ?? null ) ? $input['remove'] : array();
		if ( ! $set && ! $remove ) {
			return self::error( 'missing', 'Falta qué estilo cambiar: set con {ruta: valor} o remove con [rutas]. Con part styles ves lo que ya se cambió.' );
		}
		$now = self::styles_now();
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		if ( strlen( $now['raw'] ) > self::COPY_MAX ) {
			return self::error( 'too_big', 'Los estilos de tu sitio pesan demasiado para cambiarlos por aquí con su copia para deshacer: se cambian en el editor del sitio.', 422 );
		}
		$config  = $now['config'];
		$changes = array();
		$placed  = array();
		foreach ( $remove as $path ) {
			$keys = self::path( $path );
			if ( is_wp_error( $keys ) ) {
				return $keys;
			}
			if ( ! self::has( $config, $keys ) ) {
				return self::error( 'not_set', '«' . implode( '.', $keys ) . '» no está entre lo que se cambió sobre tu tema: ahí no hay nada que quitar.' );
			}
			$changes[ implode( '.', $keys ) ] = array( 'name' => self::style_words( $keys ), 'from' => self::style_say( self::dig( $config, $keys ) ), 'to' => null );
			$config                           = self::without( $config, $keys );
		}
		$rows = array();
		foreach ( $set as $path => $value ) {
			$keys   = self::path( $path );
			$leaves = is_wp_error( $keys ) ? $keys : self::leaves( $keys, $value );
			if ( is_wp_error( $leaves ) ) {
				return $leaves;
			}
			foreach ( $leaves as $name => $leaf ) {
				list( $at, $new ) = $leaf;
				$had              = self::has( $config, $at );
				$old              = $had ? self::dig( $config, $at ) : null;
				if ( $had && self::same( $old, $new ) && gettype( $old ) === gettype( $new ) ) {
					continue;
				}
				$words            = self::style_words( $at );
				$changes[ $name ] = array( 'name' => $words, 'from' => $had ? self::style_say( $old ) : null, 'to' => self::style_say( $new ) );
				// Lo que la frase no enseña tal cual va ENTERO a «Ver detalles»: una fila por hoja.
				if ( is_array( $new ) ) {
					$rows = array_merge( $rows, self::list_rows( $words, $new ) );
				} elseif ( is_string( $new ) && ! self::style_whole( $new ) ) {
					$rows[] = array( $words, $new );
				}
				$config          = self::with( $config, $at, $new );
				$placed[ $name ] = $at;
			}
		}
		if ( ! $changes ) {
			return self::error( 'nothing', 'Los estilos de tu tema ya están así: no hay nada que cambiar.' );
		}
		$shown = 0;
		foreach ( $rows as $row ) {
			$shown += strlen( $row[0] ) + strlen( $row[1] );
		}
		if ( $shown > self::CARD_MAX || count( $changes ) > 60 ) {
			return self::too_big( 'Esos estilos pasan', 'Cámbialos en varias veces.' );
		}
		// La forma la decide WordPress: lo que su esquema no reconoce, lo tira; eso no se guarda a medias.
		if ( $placed && class_exists( 'WP_Theme_JSON' ) ) {
			try {
				$json  = new WP_Theme_JSON( array_merge( array_filter( $config ), array( 'version' => WP_Theme_JSON::LATEST_SCHEMA ) ), 'custom' );
				$clean = $json->get_raw_data();
			} catch ( \Throwable $e ) {
				$clean = null;
			}
			foreach ( is_array( $clean ) ? $placed : array() as $name => $keys ) {
				if ( ! self::has( $clean, $keys ) ) {
					return self::error( 'path', 'WordPress no reconoce «' . $name . '» como un estilo del tema: revisa la ruta (por ejemplo styles.color.background o styles.elements.link.color.text).' );
				}
			}
		}
		return array( 'do' => 'set_styles', 'changes' => $changes, 'rows' => $rows, 'config' => $config, 'old' => md5( $now['raw'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['do'] ) {
			case 'set_options':
				return self::apply_options( $plan );
			case 'set_css':
				return self::apply_css( $plan );
			case 'set_styles':
				return self::apply_styles( $plan );
		}
		return self::apply_template( $plan );
	}

	private static function note( $id ) {
		return '' !== (string) $id ? array( 'change_id' => $id, 'nota' => 'Se puede deshacer con action undo y este change_id.' ) : array( 'nota' => 'Este cambio no se puede deshacer: la copia de antes pesaba demasiado.' );
	}

	private static function apply_options( array $plan ) {
		$manager = self::manager();
		$fields  = self::fields();
		if ( is_wp_error( $manager ) || is_wp_error( $fields ) ) {
			return is_wp_error( $manager ) ? $manager : $fields;
		}
		$at   = array();
		$said = array();
		foreach ( $plan['changes'] as $id => $change ) {
			$at    += self::branches( $fields[ $id ] );
			$said[] = array( $change['label'], $change['from'], $change['to'] );
		}
		$before = array();
		foreach ( $at as $key => $branch ) {
			$before[ $key ] = self::branch( $branch );
		}
		$entry = self::open_entry( array( 'do' => 'set_options', 'theme' => (string) get_stylesheet(), 'ids' => array_map( 'strval', array_keys( $plan['changes'] ) ), 'before' => $before, 'after' => array(), 'said' => $said ) );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$bad = '';
		try {
			self::scoped(
				$manager,
				static function () use ( $manager, $plan, $fields ) {
					// Como al publicar en el Personalizador: los temas rehacen sus cachés de estilos en estos avisos.
					do_action( 'customize_save', $manager );
					foreach ( $plan['changes'] as $id => $change ) {
						$save = self::save_id( $fields[ $id ] );
						$manager->set_post_value( $save, $change['value'] );
						$manager->get_setting( $save )->save();
					}
					do_action( 'customize_save_after', $manager );
				}
			);
		} catch ( \Throwable $e ) {
			$bad = 'las opciones de tu tema';
		}
		// Se relee: cada opción tiene que haber quedado como la tarjeta dijo.
		foreach ( $plan['changes'] as $id => $change ) {
			if ( '' === $bad && ! self::equal( $fields[ $id ], self::now( $fields[ $id ] ), $change['expect'] ) ) {
				$bad = $change['label'];
			}
		}
		if ( '' !== $bad ) {
			$left = array();
			foreach ( $at as $key => $branch ) {
				if ( ! self::put_branch( $branch, $before[ $key ] ) ) {
					$left[] = '«' . $branch[1] . '»';
				}
			}
			if ( ! $left ) {
				self::drop( $entry );
			}
			return self::failed( 'No pude guardar ' . $bad, ! $left, self::join( $left ) );
		}
		$after = array();
		foreach ( $at as $key => $branch ) {
			$after[ $key ] = self::print_of( self::branch( $branch ) );
		}
		self::done( $entry, array( 'after' => $after ) );
		return array( 'ok' => true, 'hecho' => self::option_lines( $said ) ) + self::note( $entry );
	}

	private static function apply_css( array $plan ) {
		$old   = self::css_now();
		$args  = array( 'stylesheet' => get_stylesheet() );
		$entry = '';
		if ( $plan['undo'] ) {
			$entry = self::open_entry( array( 'do' => 'set_css', 'theme' => (string) get_stylesheet(), 'before' => $old, 'after' => '' ) );
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
		}
		$saved = wp_update_custom_css_post( $plan['new'], $args );
		$now   = self::css_now();
		// Se relee: tiene que haber quedado el CSS que la tarjeta dijo, tal cual.
		if ( ! is_wp_error( $saved ) && $now === $plan['new'] ) {
			if ( '' !== $entry ) {
				self::done( $entry, array( 'after' => md5( $now ) ) );
			}
			return array( 'ok' => true, 'hecho' => self::css_line( $plan, true ), 'lineas' => self::lines( $now ) ) + self::note( $entry );
		}
		$wrote = $now !== $old;
		if ( $wrote ) {
			// El sitio lo cambió al guardarlo (un saneado): no se deja algo que la persona no vio.
			wp_update_custom_css_post( $old, $args );
		}
		$back = self::css_now() === $old;
		if ( $back && '' !== $entry ) {
			self::drop( $entry );
		}
		if ( ! $wrote ) {
			return self::error( 'not_saved', 'WordPress no dejó guardar el CSS' . ( is_wp_error( $saved ) ? ' («' . self::clip( (string) $saved->get_error_message(), 120 ) . '»)' : '' ) . '. No cambié nada.', 422 );
		}
		return self::failed( 'Tu sitio no dejó guardar ese CSS tal cual: lo cambia al guardarlo', $back, 'el CSS adicional quedó distinto de como estaba' );
	}

	/** Una llamada a la REST interna de WordPress: los datos que contesta, o su error. */
	private static function rest( $method, $route, array $params ) {
		$pre = apply_filters( self::REST_FILTER, null, $method, $route, $params );
		if ( null !== $pre ) {
			return $pre;
		}
		if ( ! function_exists( 'rest_do_request' ) || ! class_exists( 'WP_REST_Request' ) ) {
			return self::error( 'no_rest', 'La REST de WordPress no está disponible aquí.', 422 );
		}
		try {
			$request = new WP_REST_Request( $method, $route );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			$response = rest_do_request( $request );
			return $response->is_error() ? $response->as_error() : $response->get_data();
		} catch ( \Throwable $e ) {
			return self::error( 'rest_failed', 'La REST de WordPress falló.', 500 );
		}
	}

	private static function route( $kind, $id ) {
		$type = function_exists( 'get_post_type_object' ) ? get_post_type_object( self::post_type( $kind ) ) : null;
		$base = is_object( $type ) && ! empty( $type->rest_base ) ? (string) $type->rest_base : ( 'part' === $kind ? 'template-parts' : 'templates' );
		return '/wp/v2/' . $base . '/' . $id;
	}

	/** Cómo está hoy una plantilla: si tiene copia del usuario y su contenido. */
	private static function tpl_state( $kind, $id ) {
		$t = self::by_id( $kind, $id );
		return $t ? array( 'custom' => 'custom' === (string) $t->source, 'content' => self::raw_content( $t ), 'title' => is_scalar( $t->title ?? '' ) ? (string) ( $t->title ?? '' ) : '', 'description' => is_scalar( $t->description ?? '' ) ? (string) ( $t->description ?? '' ) : '' ) : null;
	}

	private static function apply_template( array $plan ) {
		$reset  = 'reset_template' === $plan['do'];
		$before = self::tpl_state( $plan['kind'], $plan['id'] );
		if ( ! $before ) {
			return self::error( 'not_found', 'Ya no encontré ' . $plan['words'] . '. No cambié nada.' );
		}
		$entry = '';
		if ( $plan['undo'] ) {
			$entry = self::open_entry( array( 'do' => $plan['do'], 'theme' => (string) get_stylesheet(), 'kind' => $plan['kind'], 'tpl' => $plan['id'], 'words' => $plan['words'], 'before' => $before, 'after' => '' ) );
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
		}
		$route = self::route( $plan['kind'], $plan['id'] );
		$res   = $reset ? self::rest( 'DELETE', $route, array( 'force' => true ) ) : self::rest( 'POST', $route, array( 'content' => $plan['content'] ) );
		$now   = self::tpl_state( $plan['kind'], $plan['id'] );
		$same  = self::tpl_same( $now, $before );
		// Se relee: restablecida, ya no tiene copia; editada, su copia dice lo que la tarjeta dijo, tal cual.
		if ( ! is_wp_error( $res ) && $now && ( $reset ? ! $now['custom'] : $now['custom'] && $now['content'] === $plan['content'] ) ) {
			if ( '' !== $entry ) {
				self::done( $entry, array( 'after' => $reset ? '' : md5( $now['content'] ) ) );
			}
			return array( 'ok' => true, 'hecho' => $reset ? self::ucfirst( $plan['words'] ) . ' volvió a quedar como la trae tu tema.' : 'Guardé el contenido nuevo de ' . $plan['words'] . '.' ) + self::note( $entry );
		}
		if ( ! $same ) {
			// Algo se escribió y no es lo que la persona vio (el sitio lo cambió al guardarlo): se regresa.
			self::tpl_back( $route, $before, $now );
			$now = self::tpl_state( $plan['kind'], $plan['id'] );
		}
		$back = self::tpl_same( $now, $before );
		if ( $back && '' !== $entry ) {
			self::drop( $entry );
		}
		if ( $same ) {
			return self::error( 'not_saved', 'WordPress no dejó ' . ( $reset ? 'quitar los cambios de ' : 'guardar ' ) . $plan['words'] . ( is_wp_error( $res ) ? ' («' . self::clip( (string) $res->get_error_message(), 120 ) . '»)' : '' ) . '. No cambié nada.', 422 );
		}
		return self::failed( $reset ? 'No pude quitar los cambios de ' . $plan['words'] : 'Tu sitio no dejó guardar ' . $plan['words'] . ' tal cual: cambia el contenido al guardarlo', $back, $plan['words'] . ' quedó distinta de como estaba' );
	}

	private static function tpl_same( $now, array $before ) {
		return is_array( $now ) && $now['custom'] === $before['custom'] && $now['content'] === $before['content'];
	}

	/** Deja una plantilla como dice su copia: sin la copia del usuario, o con el contenido que tenía. */
	private static function tpl_back( $route, array $before, $now ) {
		if ( empty( $before['custom'] ) ) {
			return self::rest( 'DELETE', $route, array( 'force' => true ) );
		}
		// La copia que hay que volver a crear lleva también su título y su descripción.
		return self::rest( 'POST', $route, array( 'content' => (string) $before['content'] ) + ( is_array( $now ) && ! empty( $now['custom'] ) ? array() : array( 'title' => (string) ( $before['title'] ?? '' ), 'description' => (string) ( $before['description'] ?? '' ) ) ) );
	}

	private static function fresh_styles() {
		return '{"version": ' . ( class_exists( 'WP_Theme_JSON' ) ? (int) WP_Theme_JSON::LATEST_SCHEMA : 3 ) . ', "isGlobalStylesUserThemeJSON": true }';
	}

	/** Deja la entrada de estilos del usuario con ese JSON exacto; true si quedó diciendo lo mismo. */
	private static function put_styles( $post, $raw ) {
		wp_update_post( wp_slash( array( 'ID' => (int) $post, 'post_content' => $raw ) ), true );
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
		$now = self::styles_now();
		return ! is_wp_error( $now ) && self::same( json_decode( $now['raw'], true ), json_decode( $raw, true ) );
	}

	private static function apply_styles( array $plan ) {
		$now = self::styles_now();
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		// La entrada del usuario se crea vacía si no existía (como hace el editor del sitio al abrirse).
		$post = (int) WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		if ( $post <= 0 ) {
			return self::error( 'not_saved', 'WordPress no dejó preparar los estilos de tu sitio. No cambié nada.', 422 );
		}
		$said = array();
		foreach ( $plan['changes'] as $change ) {
			$said[] = array( $change['name'], $change['from'], $change['to'] );
		}
		$before = $now['id'] > 0 ? $now['raw'] : self::fresh_styles();
		$entry  = self::open_entry( array( 'do' => 'set_styles', 'theme' => (string) get_stylesheet(), 'post' => $post, 'before' => $before, 'after' => '', 'said' => $said ) );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$res    = self::rest( 'POST', '/wp/v2/global-styles/' . $post, array( 'styles' => $plan['config']['styles'], 'settings' => $plan['config']['settings'] ) );
		$after  = self::styles_now();
		$lost   = array();
		foreach ( $plan['changes'] as $path => $change ) {
			$keys = explode( '.', $path );
			$has  = ! is_wp_error( $after ) && self::has( $after['config'], $keys );
			if ( null === $change['to'] ? $has : ! $has || ! self::same( self::dig( $after['config'], $keys ), self::dig( $plan['config'], $keys ) ) ) {
				$lost[] = $change['name'];
			}
		}
		if ( is_wp_error( $res ) || $lost ) {
			$unchanged = ! is_wp_error( $after ) && self::same( $after['config'], $now['config'] );
			$restored  = $unchanged || self::put_styles( $post, $before );
			if ( $restored ) {
				self::drop( $entry );
			}
			if ( $unchanged ) {
				return self::error( 'not_saved', 'WordPress no dejó guardar esos estilos' . ( is_wp_error( $res ) ? ' («' . self::clip( (string) $res->get_error_message(), 120 ) . '»)' : '' ) . '. No cambié nada.', 422 );
			}
			return self::failed( 'WordPress no guardó ' . self::lower( $lost ? $lost[0] : 'los estilos' ), $restored, 'los estilos de tu tema' );
		}
		self::done( $entry, array( 'after' => md5( $after['raw'] ) ) );
		return array( 'ok' => true, 'hecho' => self::style_lines( $said ) ) + self::note( $entry );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		$do = (string) ( $entry['do'] ?? '' );
		if ( 'set_css' === $do ? ! self::may_css() : ! current_user_can( 'edit_theme_options' ) ) {
			return 'set_css' === $do ? self::no_css() : self::no_design();
		}
		if ( (string) ( $entry['theme'] ?? '' ) !== (string) get_stylesheet() ) {
			return self::error( 'other_theme', 'Ese cambio se hizo con otro tema activo: con el tema de hoy no lo puedo deshacer.', 409 );
		}
		$moved = self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar lo mismo: no lo deshago para no borrar ese cambio.', 409 );
		switch ( $do ) {
			case 'set_options':
				if ( ! current_user_can( 'customize' ) ) {
					return self::no_design();
				}
				// La capacidad propia de cada ajuste, como al cambiarlo: fields() sólo trae lo que su usuario puede usar.
				$fields = self::fields();
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				foreach ( (array) ( $entry['ids'] ?? array() ) as $id ) {
					if ( ! isset( $fields[ $id ] ) ) {
						return self::forbidden( 'Ese cambio tocó una opción que tu usuario no puede cambiar (o que tu tema ya no tiene): no lo deshago.' );
					}
				}
				foreach ( (array) ( $entry['after'] ?? array() ) as $key => $print ) {
					if ( self::print_of( self::branch( self::branch_of( $key ) ) ) !== $print ) {
						return $moved;
					}
				}
				return array( 'do' => $do );
			case 'set_css':
				return md5( self::css_now() ) === (string) $entry['after'] ? array( 'do' => $do, 'had' => self::lines( self::css_now() ), 'left' => self::lines( (string) $entry['before'] ) ) : $moved;
			case 'set_styles':
				$now = self::styles_now();
				if ( is_wp_error( $now ) ) {
					return $now;
				}
				return md5( $now['raw'] ) === (string) $entry['after'] ? array( 'do' => $do ) : $moved;
			case 'edit_template':
			case 'reset_template':
				$block = self::need_block();
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				$now = self::tpl_state( (string) $entry['kind'], (string) $entry['tpl'] );
				if ( ! $now ) {
					return self::error( 'not_found', 'Ya no encontré ' . $entry['words'] . ' para dejarla como estaba.', 409 );
				}
				$ok = 'reset_template' === $do ? ! $now['custom'] : $now['custom'] && md5( $now['content'] ) === (string) $entry['after'];
				return $ok ? array( 'do' => $do ) : $moved;
		}
		return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$fail  = self::error( 'undo_partial', 'No pude dejar todo como estaba antes de mi cambio. Revísalo antes de volver a intentarlo.', 500 );
		switch ( $plan['do'] ) {
			case 'set_options':
				$left = 0;
				foreach ( array_reverse( (array) $entry['before'], true ) as $key => $before ) {
					$left += self::put_branch( self::branch_of( $key ), (array) $before ) ? 0 : 1;
				}
				// Los temas rehacen sus cachés de estilos con este aviso; si el Personalizador no carga, se queda sin él.
				$manager = self::manager();
				if ( ! is_wp_error( $manager ) ) {
					try {
						self::scoped(
							$manager,
							static function () use ( $manager ) {
								do_action( 'customize_save_after', $manager );
							}
						);
					} catch ( \Throwable $e ) {
						unset( $e );
					}
				}
				return $left ? $fail : array( 'ok' => true, 'hecho' => self::option_lines( (array) ( $entry['said'] ?? array() ), true ) );
			case 'set_css':
				$saved = wp_update_custom_css_post( (string) $entry['before'], array( 'stylesheet' => get_stylesheet() ) );
				return is_wp_error( $saved ) || self::css_now() !== (string) $entry['before'] ? $fail : array( 'ok' => true, 'hecho' => 'El CSS adicional de tu sitio quedó como estaba antes de mi cambio.' );
			case 'set_styles':
				return self::put_styles( (int) $entry['post'], (string) $entry['before'] ) ? array( 'ok' => true, 'hecho' => self::style_lines( (array) ( $entry['said'] ?? array() ), true ) ) : $fail;
		}
		$before = (array) $entry['before'];
		$res    = self::tpl_back( self::route( (string) $entry['kind'], (string) $entry['tpl'] ), $before, self::tpl_state( (string) $entry['kind'], (string) $entry['tpl'] ) );
		$now    = self::tpl_state( (string) $entry['kind'], (string) $entry['tpl'] );
		$ok     = ! is_wp_error( $res ) && $now && $now['custom'] === ! empty( $before['custom'] ) && ( ! $now['custom'] || $now['content'] === (string) $before['content'] );
		return $ok ? array( 'ok' => true, 'hecho' => self::ucfirst( (string) $entry['words'] ) . ' quedó como estaba antes de mi cambio.' ) : $fail;
	}

	/* ------------------------------------------------------------------ */
	/* Las tarjetas, en llano.                                              */
	/* ------------------------------------------------------------------ */

	private static function lower( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : lcfirst( $text );
	}

	/** Una frase por opción: «Color de fondo» (en «Colores»): #112233 (antes: #ffffff). */
	private static function option_lines( array $said, $undo = false ) {
		$lines = array();
		foreach ( $said as $row ) {
			$lines[] = $undo ? $row[0] . ': vuelve a ' . $row[1] . ' (ahora: ' . $row[2] . ').' : $row[0] . ': ' . $row[2] . ' (antes: ' . $row[1] . ').';
		}
		return $lines;
	}

	/** Una frase por estilo: «El color de fondo del sitio: #112233 (antes: el de tu tema).» */
	private static function style_lines( array $said, $undo = false ) {
		$lines = array();
		$theme = 'el de tu tema';
		foreach ( $said as $row ) {
			$from = null === $row[1] ? $theme : $row[1];
			$to   = null === $row[2] ? $theme : $row[2];
			if ( $undo ) {
				$lines[] = $row[0] . ': vuelve a ' . ( null === $row[1] ? 'ser ' . $theme : $from ) . ' (ahora: ' . $to . ').';
			} else {
				$lines[] = $row[0] . ': ' . ( null === $row[2] ? 'vuelve a ser ' . $theme : $to ) . ' (antes: ' . $from . ').';
			}
		}
		return $lines;
	}

	private static function css_line( array $plan, $done = false ) {
		$had  = (int) $plan['had'];
		$left = (int) $plan['left'];
		if ( 0 === $left ) {
			return ( $done ? 'Quité' : 'Voy a quitar' ) . ' todo el CSS adicional de tu sitio (' . self::line_words( $had ) . ').';
		}
		if ( 'append' === $plan['mode'] || 0 === $had ) {
			return ( $done ? 'Agregué ' : 'Voy a agregar ' ) . self::line_words( (int) $plan['adds'] ) . ' al CSS adicional de tu sitio (' . ( $had ? 'hoy tiene ' . self::line_words( $had ) : 'hoy no tiene' ) . ').';
		}
		return ( $done ? 'Reemplacé' : 'Voy a reemplazar' ) . ' todo el CSS adicional de tu sitio: ' . ( $done ? 'tenía ' : 'hoy tiene ' ) . self::line_words( $had ) . ( $done ? ' y quedaron ' : ' y quedarían ' ) . $left . '.';
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$heavy = 'La copia de hoy pesa demasiado para guardarla: este cambio no se puede deshacer.';
		switch ( $plan['do'] ) {
			case 'set_options':
				$said = array();
				$rows = array();
				foreach ( $plan['changes'] as $change ) {
					$said[] = array( $change['label'], $change['from'], $change['to'] );
					if ( isset( $change['full'] ) ) {
						$rows[] = array( $change['label'], $change['full'] );
					}
				}
				return array( 'text' => 'Voy a cambiar en las opciones de tu tema: ' . implode( ' ', self::option_lines( $said ) ), 'undo' => true, 'ack' => false, 'details' => self::rows( $rows ) );
			case 'set_styles':
				$said = array();
				foreach ( $plan['changes'] as $change ) {
					$said[] = array( $change['name'], $change['from'], $change['to'] );
				}
				return array( 'text' => 'Voy a cambiar en los estilos de tu tema: ' . implode( ' ', self::style_lines( $said ) ), 'undo' => true, 'ack' => false, 'details' => self::rows( $plan['rows'] ) );
			case 'set_css':
				return array(
					'text'      => self::css_line( $plan ),
					'undo'      => (bool) $plan['undo'],
					'final'     => 'Cambia cómo se ve todo tu sitio.' . ( $plan['undo'] ? '' : ' ' . $heavy ),
					'ack'       => true,
					'ack_label' => $plan['undo'] ? 'Sí, entiendo que cambia cómo se ve todo mi sitio.' : 'Sí, entiendo que no se puede deshacer.',
					'details'   => '' !== $plan['css'] ? array( array( 'replace' === $plan['mode'] ? 'El CSS nuevo' : 'El CSS que se agrega', $plan['css'] ) ) : array(),
				);
			case 'reset_template':
				return array(
					'text'      => 'Voy a quitar los cambios hechos a ' . $plan['words'] . ': vuelve a quedar como la trae tu tema.',
					'undo'      => (bool) $plan['undo'],
					'final'     => 'Cambia todas las páginas de tu sitio que la usan.' . ( $plan['undo'] ? '' : ' ' . $heavy ),
					'ack'       => true,
					'ack_label' => $plan['undo'] ? 'Sí, entiendo que se quitan sus cambios.' : 'Sí, entiendo que no se puede deshacer.',
					'details'   => array(),
				);
		}
		return array(
			'text'      => 'Voy a cambiar el contenido de ' . $plan['words'] . ' de tu tema: hoy tiene ' . self::count_words( (int) $plan['had'], 'bloque', 'bloques' ) . ' de primer nivel y quedaría con ' . self::count_words( (int) $plan['left'] ) . '.',
			'undo'      => (bool) $plan['undo'],
			'final'     => 'Cambia todas las páginas de tu sitio que la usan.' . ( $plan['undo'] ? '' : ' ' . $heavy ),
			'ack'       => true,
			'ack_label' => $plan['undo'] ? 'Sí, entiendo que cambia todas las páginas que la usan.' : 'Sí, entiendo que no se puede deshacer.',
			'details'   => array( array( 'El contenido nuevo', $plan['content'] ) ),
		);
	}

	/** Regresar el CSS o una plantilla también cambia cómo se ve todo el sitio: fuera del chat va en dos pasos. */
	protected static function second_step( array $input ) {
		if ( 'undo' === (string) ( $input['action'] ?? '' ) ) {
			$plan = static::undo_plan( $input );
			return ! is_array( $plan ) || in_array( (string) ( $plan['do'] ?? '' ), self::DESTRUCTIVE, true );
		}
		return parent::second_step( $input );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$lead  = 'Voy a dejar como estaba antes de mi cambio: ';
		switch ( $plan['do'] ) {
			case 'set_options':
				$text = $lead . implode( ' ', self::option_lines( (array) ( $entry['said'] ?? array() ), true ) );
				break;
			case 'set_styles':
				$text = $lead . implode( ' ', self::style_lines( (array) ( $entry['said'] ?? array() ), true ) );
				break;
			case 'set_css':
				$text = 'Voy a dejar el CSS adicional de tu sitio como estaba antes de mi cambio (' . ( $plan['left'] ? self::line_words( (int) $plan['left'] ) : 'sin nada' ) . '; hoy tiene ' . self::line_words( (int) $plan['had'] ) . ').';
				break;
			case 'reset_template':
				$text = 'Voy a volver a poner los cambios que tenía ' . $entry['words'] . ' antes de que los quitara.';
				break;
			default:
				$text = 'Voy a dejar ' . $entry['words'] . ' como estaba antes de mi cambio.';
		}
		return array( 'text' => $text, 'undo' => false, 'ack' => false, 'details' => array() );
	}
}
