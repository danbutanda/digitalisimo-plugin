<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-sealed-tool.php';

/**
 * Los menús de WordPress del sitio desde el Asistente y el MCP (pedido del dueño del 2026-12-04: que el Asistente
 * pueda hacer todo y pregunte antes en llano). La Ability `digitalisimo-ia/menus` (Digitalisimo_AI_Change_Tool):
 *
 * - `list` (sólo lee): los menús con sus enlaces (anidados), en qué lugar del tema se ve cada uno y, si la cabecera es
 *   del constructor de páginas, si usa un menú de WordPress o no (entonces los lugares del tema no cambian nada arriba).
 * - `create` (con su lugar del tema, si se pide), `assign` (ponerlo en un lugar del tema), `add` (una página, entrada,
 *   producto, categoría o enlace, por su título), `rename` (un elemento o, sin elemento, el menú), `remove` (quitar un
 *   elemento: lo que tenía debajo sube un nivel; la página no se borra), `move` (orden y anidado) y `delete` (el menú
 *   entero, «cambio importante» con casilla).
 * - `options` (sólo lee): qué se puede agregar en este sitio (cualquier tipo de contenido o taxonomía que WordPress
 *   deja poner en un menú, la lista de todo un tipo y enlaces sueltos) y los ajustes de un elemento y del menú.
 * - `edit`: los ajustes de un elemento que ya está (`settings`: abrir en otra pestaña, clases de estilo, texto al pasar
 *   el cursor, descripción y relación del enlace; `url` si es un enlace suelto) o, sin elemento, los del menú («añadir
 *   páginas nuevas automáticamente»). Los mismos ajustes valen al agregar. Sólo cambia lo pedido: lo que no se conoce se
 *   rechaza diciendo lo que vale, lo igual a lo de hoy no cuenta, y la tarjeta sale de la diferencia real.
 * - `undo`: deja el menú como estaba antes (lo vuelve a armar con sus elementos y sus lugares si se borró; lo borra si
 *   lo creó ese cambio) cuando nadie lo cambió después.
 *
 * Capacidad: `edit_theme_options`, como la pantalla de Menús. Al guardar un elemento que ya existe se mandan todos sus
 * datos (wp_update_nav_menu_item() deja en blanco lo que no se le manda). Se guarda para deshacer el menú de antes:
 * nombre, elementos (sin datos de otros plugins) y lugares.
 */
final class Digitalisimo_AI_Menus extends Digitalisimo_AI_Sealed_Tool {
	const NAME        = 'digitalisimo-ia/menus';
	const CHANGES     = 'digitalisimo_ai_menus_changes';
	const ERR         = 'digitalisimo_ia_menus_';
	const ACTIONS     = array( 'create', 'assign', 'add', 'edit', 'rename', 'remove', 'move', 'delete', 'undo' );
	const READS       = array( 'list', 'options' );
	const DESTRUCTIVE = array( 'delete' );
	const WHAT        = 'menús';
	const CAP         = 'edit_theme_options';
	const MAX_ITEMS   = 200;
	/** Widgets del constructor que muestran un menú de WordPress (su ajuste `menu` es la dirección del menú). */
	const MENU_WIDGETS = array( 'nav-menu', 'digitalisimo-nav-menu' );
	/** Cómo se dice lo más común que lleva un menú (tipo de contenido o taxonomía => con su artículo, y «ningún…»). */
	const WORDS = array(
		'page'        => array( 'la página', 'ninguna página publicada' ),
		'post'        => array( 'la entrada', 'ninguna entrada publicada' ),
		'product'     => array( 'el producto', 'ningún producto publicado' ),
		'category'    => array( 'la categoría', 'ninguna categoría' ),
		'post_tag'    => array( 'la etiqueta', 'ninguna etiqueta' ),
		'product_cat' => array( 'la categoría de productos', 'ninguna categoría de productos' ),
		'product_tag' => array( 'la etiqueta de productos', 'ninguna etiqueta de productos' ),
	);
	/** Otras formas de pedir un tipo (sin acentos ni mayúsculas) => su nombre en WordPress. */
	const ALIASES = array( 'pagina' => 'page', 'entrada' => 'post', 'producto' => 'product', 'categoria' => 'category', 'tag' => 'post_tag', 'etiqueta' => 'post_tag', 'enlace' => 'link', 'custom' => 'link', 'archivo' => 'archive', 'lista' => 'archive' );
	/** Lo único que la herramienta recibe; cualquier otra cosa se rechaza diciendo esto. */
	const PARAMS = array( 'action', 'menu', 'location', 'item', 'type', 'title', 'url', 'name', 'parent', 'position', 'top_level', 'settings', 'change_id' );
	/** Ajustes de un elemento (`settings` en add y edit): clave => [dato del elemento, tope, cómo se explica]. */
	const ITEM_SETTINGS = array(
		'new_tab'     => array( 'target', 0, 'true o false: que el enlace se abra en otra pestaña' ),
		'classes'     => array( 'classes', 200, 'clases de estilo (CSS), separadas por espacios; vacío las quita' ),
		'title_attr'  => array( 'attr_title', 200, 'el texto que sale al pasar el cursor por el enlace; vacío lo quita' ),
		'description' => array( 'description', 500, 'la descripción del elemento (sólo se ve si el tema la muestra); vacío la quita' ),
		'rel'         => array( 'xfn', 200, 'la relación del enlace (rel), por ejemplo nofollow; vacío la quita' ),
	);
	/** Ajustes del menú (`settings` en edit sin item). */
	const MENU_SETTINGS = array(
		'auto_add' => array( '', 0, 'true o false: que cada página nueva de primer nivel se agregue sola a este menú' ),
	);

	public static function definition() {
		return array(
			'label'               => 'Menús del sitio',
			'description'         => 'Los menús de WordPress (los enlaces de arriba o del pie del tema). action list (sólo lee): los menús, sus enlaces, dónde se ven y si la cabecera es del constructor. options (sólo lee): type y settings que valen. create (name; location si se pide), assign (menu en location), add (en menu: type page, post, category, link u otro de options; title tal como lo dijo la persona; url si es link; name si el texto es otro; parent: debajo de cuál; position 1 = primero), edit (settings de item o, sin item, del menú), rename (item y name; sin item, el menú), remove (item: sale del menú, la página no se borra), move (item con position, parent o top_level), delete (todo el menú) y undo (change_id o el último). Todo va por nombre; si coincide con varios no cambia nada y dice cuáles: pregunta cuál. La persona confirma cada cambio y se puede deshacer. Si la cabecera es del constructor y no usa un menú, dilo y ofrece cambiarla en su diseño.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'menu'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre del menú (o de su lugar).' ),
					'location'  => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Lugar del tema (como lo da list).' ),
					'item'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Texto del elemento del menú.' ),
					'type'      => array( 'type' => 'string', 'maxLength' => 40 ),
					'title'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'url'       => array( 'type' => 'string', 'maxLength' => 500 ),
					'name'      => array( 'type' => 'string', 'maxLength' => 100 ),
					'parent'    => array( 'type' => 'string', 'maxLength' => 200 ),
					'position'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'top_level' => array( 'type' => 'boolean' ),
					'settings'  => array( 'type' => 'object' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
					'seal'      => array( 'type' => 'string', 'maxLength' => 64 ),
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
			return in_array( $action, self::READS, true ) ? false : self::forbidden( 'Tu usuario no puede cambiar los menús del sitio (eso lo puede hacer quien administra el sitio).' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		if ( 'options' === $action ) {
			return self::options_out();
		}
		$out       = array( 'menus' => array(), 'lugares_del_tema' => array() );
		$locations = self::locations();
		$assigned  = self::assigned();
		foreach ( self::menus() as $menu ) {
			$items = self::items( (int) $menu->term_id );
			$where = array();
			foreach ( $assigned as $slug => $id ) {
				if ( (int) $id === (int) $menu->term_id && isset( $locations[ $slug ] ) ) {
					$where[] = $locations[ $slug ];
				}
			}
			$row = array( 'nombre' => (string) $menu->name, 'se_ve_en' => $where );
			if ( self::auto_add( (int) $menu->term_id ) ) {
				$row['paginas_nuevas_solas'] = true;
			}
			$out['menus'][] = $row + array( 'elementos' => self::tree_out( $items, self::kids( $items ), 0 ) );
		}
		foreach ( $locations as $slug => $label ) {
			$menu                      = isset( $assigned[ $slug ] ) ? self::menu_by_id( (int) $assigned[ $slug ] ) : null;
			$out['lugares_del_tema'][] = array( 'lugar' => $label, 'menu' => $menu ? (string) $menu->name : '' );
		}
		if ( ! $locations ) {
			$out['nota_lugares'] = 'Tu tema no tiene lugares para menús de WordPress.';
		}
		$note = self::header_note();
		if ( '' !== $note ) {
			$out['cabecera'] = $note;
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'menu' => (string) ( $last['name'] ?? '' ) );
		}
		return $out;
	}

	/** Lo que `options` le explica al modelo: qué se puede agregar en este sitio y qué ajustes hay. */
	private static function options_out() {
		$types = array();
		foreach ( self::nav_types() as $name => $type ) {
			$types[] = array( 'type' => $name, 'que' => self::WORDS[ $name ][0] ?? 'contenido de «' . self::type_label( $type, false ) . '»', 'title' => 'su título' );
		}
		foreach ( self::nav_taxonomies() as $name => $tax ) {
			$types[] = array( 'type' => $name, 'que' => self::WORDS[ $name ][0] ?? 'de «' . self::type_label( $tax, false ) . '»', 'title' => 'su nombre' );
		}
		$lists = array();
		foreach ( self::nav_types() as $name => $type ) {
			if ( ! empty( $type->has_archive ) ) {
				$lists[] = self::type_label( $type, true );
			}
		}
		if ( $lists ) {
			$types[] = array( 'type' => 'archive', 'que' => 'la página que lista todo un tipo de contenido', 'title' => 'cuál: ' . self::join( $lists, ' o ' ) );
		}
		$types[] = array( 'type' => 'link', 'que' => 'un enlace suelto', 'title' => 'el texto que se verá (y url, la dirección)' );
		$explain = function ( array $table ) {
			return array_map(
				function ( $row ) {
					return $row[2];
				},
				$table
			);
		};
		return array(
			'se_puede_agregar'       => $types,
			'ajustes_de_un_elemento' => $explain( self::ITEM_SETTINGS ),
			'ajustes_del_menu'       => $explain( self::MENU_SETTINGS ),
			'como'                   => 'settings es un objeto, por ejemplo {"new_tab": true, "classes": "destacado"}. En add, los ajustes del elemento nuevo. En edit con item, los de ese elemento (y url, sólo si es un enlace suelto); en edit sin item, los del menú. Sólo cambia lo que mandes; lo que ya está igual no cuenta. list dice cómo está cada elemento hoy.',
		);
	}

	/** Los ajustes de un elemento que no están de fábrica, como los da list. */
	private static function settings_out( array $item ) {
		$out = array();
		if ( '_blank' === $item['target'] ) {
			$out['abre_en_otra_pestana'] = true;
		}
		foreach ( array( 'classes' => 'clases', 'attr_title' => 'texto_al_pasar_el_cursor', 'description' => 'descripcion', 'xfn' => 'rel' ) as $field => $key ) {
			if ( '' !== trim( (string) $item[ $field ] ) ) {
				$out[ $key ] = (string) $item[ $field ];
			}
		}
		return $out;
	}

	private static function tree_out( array $items, array $kids, $parent, $depth = 0 ) {
		$out = array();
		foreach ( $kids[ $parent ] ?? array() as $id ) {
			$row = array( 'texto' => self::label( $items[ $id ] ), 'lleva_a' => self::target_words( $items[ $id ] ) ) + self::settings_out( $items[ $id ] );
			if ( $depth < 4 && ! empty( $kids[ $id ] ) ) {
				$row['debajo'] = self::tree_out( $items, $kids, $id, $depth + 1 );
			}
			$out[] = $row;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan (sin escribir nada).                                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		$known  = self::known( $input, $action );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		if ( 'create' === $action ) {
			return self::plan_create( $input );
		}
		$menu = self::find_menu( $input['menu'] ?? '' );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$plan = array( 'action' => $action, 'menu' => $menu );
		$menu_only = 'assign' === $action || ( 'edit' === $action && '' === self::clean( $input['item'] ?? '' ) );
		if ( ! $menu_only && count( self::items( (int) $menu->term_id ) ) > self::MAX_ITEMS ) {
			// Para deshacer se guarda el menú entero: uno enorme no se cambia desde aquí.
			return self::error( 'too_big', 'El menú «' . self::clip( $menu->name ) . '» es demasiado grande para cambiarlo desde aquí sin riesgo: hazlo en Apariencia, Menús.' );
		}
		if ( 'assign' === $action ) {
			$loc = self::find_location( $input['location'] ?? '' );
			if ( is_wp_error( $loc ) ) {
				return $loc;
			}
			$assigned = self::assigned();
			$was      = (int) ( $assigned[ $loc ] ?? 0 );
			if ( $was === (int) $menu->term_id ) {
				return self::error( 'nothing', 'El menú «' . self::clip( $menu->name ) . '» ya está en ' . self::location_words( $loc ) . '.' );
			}
			return $plan + array( 'location' => $loc, 'was' => $was );
		}
		if ( 'delete' === $action ) {
			// Dónde se muestra hoy (los lugares del tema y la cabecera): es parte de lo que la persona confirma, y de la
			// huella del segundo paso del MCP; si el menú cambia de lugar entre la tarjeta y el sí, ya no es lo mismo.
			return $plan + array( 'items' => self::items( (int) $menu->term_id ), 'locations' => self::state( (int) $menu->term_id )['locations'], 'in_header' => in_array( (string) $menu->slug, self::header()['menus'], true ) );
		}
		$items = self::items( (int) $menu->term_id );
		$kids  = self::kids( $items );
		$plan += array( 'items' => $items, 'kids' => $kids, 'new' => null );
		if ( 'edit' === $action ) {
			return self::plan_edit( $plan, $input );
		}
		if ( 'rename' === $action && '' === self::clean( $input['item'] ?? '' ) ) {
			$name = self::clean( $input['name'] ?? '', 100 );
			if ( '' === $name ) {
				return self::error( 'missing_name', 'Falta el nombre nuevo.' );
			}
			if ( self::norm( $name ) === self::norm( $menu->name ) ) {
				return self::error( 'nothing', 'El menú ya se llama así.' );
			}
			if ( self::menu_named( $name, (int) $menu->term_id ) ) {
				return self::error( 'name_taken', 'Ya hay otro menú que se llama «' . self::clip( $name ) . '».' );
			}
			return $plan + array( 'rename_menu' => $name );
		}
		if ( 'add' === $action ) {
			return self::plan_add( $plan, $input );
		}
		$item = self::find_item( $input['item'] ?? '', $items, $menu );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$plan['item']       = $item;
		$plan['item_label'] = self::label( $items[ $item ] );
		if ( 'rename' === $action ) {
			$name = self::clean( $input['name'] ?? '', 100 );
			if ( '' === $name ) {
				return self::error( 'missing_name', 'Falta el texto nuevo.' );
			}
			if ( $name === self::label( $items[ $item ] ) ) {
				return self::error( 'nothing', 'Ese elemento ya dice «' . self::clip( $name ) . '».' );
			}
			$plan['items'][ $item ]['title'] = $name;
			$plan['items'][ $item ]['label'] = $name;
			$plan['old_label']               = self::label( $items[ $item ] );
			return $plan;
		}
		if ( 'remove' === $action ) {
			$plan['moved_up'] = array_map(
				function ( $id ) use ( $items ) {
					return self::label( $items[ $id ] );
				},
				$kids[ $item ] ?? array()
			);
			$plan['kids'] = self::remove_node( $kids, $item, $items );
			unset( $plan['items'][ $item ] );
			return $plan;
		}
		if ( 'move' === $action ) {
			$parent = self::parent_of( $item, $items, $kids );
			if ( ! empty( $input['top_level'] ) ) {
				$parent = 0;
			} elseif ( '' !== self::clean( $input['parent'] ?? '' ) ) {
				$parent = self::find_item( $input['parent'], $items, $menu );
				if ( is_wp_error( $parent ) ) {
					return $parent;
				}
				if ( $parent === $item || in_array( $parent, self::descendants( $kids, $item ), true ) ) {
					return self::error( 'loop', 'No puedo poner «' . self::clip( self::label( $items[ $item ] ) ) . '» debajo de sí mismo.' );
				}
			} elseif ( empty( $input['position'] ) ) {
				return self::error( 'missing_place', 'Falta a dónde moverlo: el lugar (position), debajo de qué elemento (parent) o al primer nivel (top_level).' );
			}
			$kids = self::detach( $kids, $item );
			$kids = self::insert( $kids, $item, $parent, (int) ( $input['position'] ?? 0 ) );
			if ( self::flatten( $kids ) === self::flatten( $plan['kids'] ) && self::parent_of( $item, $items, $kids ) === self::parent_of( $item, $items, $plan['kids'] ) ) {
				return self::error( 'nothing', '«' . self::clip( self::label( $items[ $item ] ) ) . '» ya está ahí.' );
			}
			$plan['kids']   = $kids;
			$plan['parent'] = $parent;
			return $plan;
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	/** Los lugares del tema son un solo dato para todos los menús: un cambio de menús a la vez. */
	protected static function locks( array $plan ) {
		$out = array( 'menus|todos' );
		if ( 'delete' === ( $plan['entry']['action'] ?? '' ) ) {
			$out[] = 'option|widget_nav_menu';
		}
		return $out;
	}

	/** De un menú, el plan sólo lleva quién es a la huella: aquí van su nombre y si se ve, que también dice la tarjeta. */
	protected static function seal_state( array $plan ) {
		$menu = $plan['menu'] ?? null;
		return is_object( $menu ) ? array( (string) $menu->name, (string) $menu->slug, self::is_live( $menu ) ) : null;
	}

	protected static function refresh( array $plan ) {
		parent::refresh( $plan );
		foreach ( array( 'nav_menu_options', 'theme_mods_' . get_option( 'stylesheet' ) ) as $option ) {
			self::reread( $option );
		}
		$menu = $plan['menu'] ?? null;
		if ( ! is_object( $menu ) || ! function_exists( 'wp_cache_delete' ) || ! function_exists( 'wp_cache_set' ) ) {
			return;
		}
		wp_cache_delete( (int) $menu->term_id, 'terms' );
		foreach ( array_keys( self::items( (int) $menu->term_id ) ) as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
		// Las listas que WordPress ya tenía leídas (los elementos del menú y los menús que hay).
		wp_cache_set( 'last_changed', microtime(), 'posts' );
		wp_cache_set( 'last_changed', microtime(), 'terms' );
	}

	private static function plan_create( array $input ) {
		$name = self::clean( $input['name'] ?? ( $input['menu'] ?? '' ), 100 );
		if ( '' === $name ) {
			return self::error( 'missing_name', 'Falta el nombre del menú nuevo.' );
		}
		if ( self::menu_named( $name, 0 ) ) {
			return self::error( 'name_taken', 'Ya hay un menú que se llama «' . self::clip( $name ) . '».' );
		}
		$plan = array( 'action' => 'create', 'name' => $name, 'location' => '', 'was' => 0 );
		if ( '' !== self::clean( $input['location'] ?? '' ) ) {
			$loc = self::find_location( $input['location'] );
			if ( is_wp_error( $loc ) ) {
				return $loc;
			}
			$plan['location'] = $loc;
			$plan['was']      = (int) ( self::assigned()[ $loc ] ?? 0 );
		}
		return $plan;
	}

	private static function plan_add( array $plan, array $input ) {
		$type = trim( (string) ( $input['type'] ?? '' ) );
		$url  = trim( (string) ( $input['url'] ?? '' ) );
		$kind = self::resolve_type( '' === $type ? ( '' !== $url ? 'link' : 'page' ) : $type );
		if ( is_wp_error( $kind ) ) {
			return $kind;
		}
		list( $kind, $object ) = $kind;
		if ( 'custom' !== $kind && '' !== $url ) {
			return self::error( 'url_where', 'La dirección (url) sólo va con un enlace suelto (type link); lo demás se busca por su título.' );
		}
		$title = self::clean( $input['title'] ?? '' );
		$name  = self::clean( $input['name'] ?? '', 100 );
		$new   = array( 'id' => -1, 'parent' => 0, 'order' => 0, 'type' => $kind, 'object' => $object, 'object_id' => 0, 'title' => '', 'label' => '', 'url' => '', 'description' => '', 'attr_title' => '', 'target' => '', 'classes' => '', 'xfn' => '' );
		if ( 'custom' === $kind ) {
			$text = '' !== $name ? $name : $title;
			if ( '' === $url || '' === $text ) {
				return self::error( 'missing_link', 'Para un enlace hacen falta la dirección y el texto que se verá.' );
			}
			$safe = self::safe_url( $url );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
			$new['url']   = $safe;
			$new['title'] = $text;
			$new['label'] = $text;
			$target       = $safe;
		} else {
			if ( 'post_type_archive' === $kind ) {
				$found = self::find_archive( $title );
			} else {
				$found = 'taxonomy' === $kind ? self::find_term( $title, $object ) : self::find_post( $title, $object );
			}
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( 'post_type_archive' === $kind ) {
				// La lista de todo un tipo de contenido: el «qué» es el tipo, sin número de contenido.
				$new['object'] = (string) $found[0];
				$object        = (string) $found[0];
				$shown         = (string) $found[2];
			} else {
				$new['object_id'] = (int) $found[0];
				$shown            = (string) $found[1];
			}
			$target       = (string) $found[1];
			$new['label'] = '' !== $name ? $name : $shown;
			$new['title'] = '' !== $name && $name !== $shown ? $name : '';
			foreach ( $plan['items'] as $have ) {
				if ( $have['type'] === $kind && $have['object'] === $object && (int) $have['object_id'] === (int) $new['object_id'] ) {
					return self::error( 'already', self::ucfirst( self::thing( $new, $target ) ) . ' ya está en el menú «' . self::clip( $plan['menu']->name ) . '» (como «' . self::clip( self::label( $have ) ) . '»).' );
				}
			}
		}
		// Los ajustes del elemento nuevo, con las mismas reglas que al cambiarlos.
		$set = self::settings( $input['settings'] ?? null, self::ITEM_SETTINGS, 'de un elemento' );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		foreach ( $set as $field => $value ) {
			$new[ $field ] = $value;
		}
		$parent = 0;
		if ( '' !== self::clean( $input['parent'] ?? '' ) ) {
			$parent = self::find_item( $input['parent'], $plan['items'], $plan['menu'] );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
		}
		$new['parent']        = $parent;
		$plan['items'][-1]    = $new;
		$plan['kids']         = self::insert( $plan['kids'], -1, $parent, (int) ( $input['position'] ?? 0 ) );
		$plan['new']          = $new;
		$plan['new_type']     = 'custom' === $kind ? 'link' : $kind;
		$plan['new_target']   = $target;
		$plan['parent']       = $parent;
		return $plan;
	}

	/**
	 * Cambiar los ajustes de un elemento que ya está (o, sin elemento, los del menú). Sólo lo pedido: el plan lleva la
	 * diferencia real entre el elemento de hoy y el que quedaría, y de ella sale la tarjeta.
	 */
	private static function plan_edit( array $plan, array $input ) {
		$menu = $plan['menu'];
		$url  = trim( (string) ( $input['url'] ?? '' ) );
		foreach ( array( 'type', 'title', 'name', 'parent', 'position', 'top_level', 'location' ) as $key ) {
			if ( isset( $input[ $key ] ) && '' !== $input[ $key ] && false !== $input[ $key ] ) {
				return self::error( 'edit_params', 'edit sólo lleva menu, item, settings y url. El texto se cambia con rename y el lugar con move.' );
			}
		}
		if ( '' === self::clean( $input['item'] ?? '' ) ) {
			if ( '' !== $url ) {
				return self::error( 'missing_item', 'Falta de qué elemento del menú es esa dirección (item).' );
			}
			$set = self::settings( $input['settings'] ?? null, self::MENU_SETTINGS, 'del menú' );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
			if ( ! array_key_exists( 'auto_add', $set ) ) {
				return self::error( 'missing_settings', 'Falta qué cambiar: con item, los ajustes de ese elemento (' . implode( ', ', array_keys( self::ITEM_SETTINGS ) ) . ') o su url; sin item, auto_add del menú. Van en settings; action options los explica.' );
			}
			$was = self::auto_add( (int) $menu->term_id );
			if ( $was === $set['auto_add'] ) {
				return self::error( 'nothing', $was ? 'Las páginas nuevas ya se agregan solas al menú «' . self::clip( $menu->name ) . '».' : 'El menú «' . self::clip( $menu->name ) . '» ya está así: las páginas nuevas no se le agregan solas.' );
			}
			return array( 'action' => 'edit', 'menu' => $menu, 'auto' => array( $was, $set['auto_add'] ) );
		}
		$item = self::find_item( $input['item'], $plan['items'], $menu );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$set = self::settings( $input['settings'] ?? null, self::ITEM_SETTINGS, 'de un elemento' );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$row = $plan['items'][ $item ];
		if ( '' !== $url ) {
			if ( 'custom' !== $row['type'] ) {
				return self::error( 'not_link', '«' . self::clip( self::label( $row ) ) . '» lleva a ' . self::target_words( $row ) . ', no a una dirección suelta: para que lleve a otro lado, quítalo (remove) y agrega lo otro (add).' );
			}
			$safe = self::safe_url( $url );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
			$set['url'] = $safe;
		}
		if ( ! $set ) {
			return self::error( 'missing_settings', 'Falta qué cambiar de «' . self::clip( self::label( $row ) ) . '»: en settings, ' . implode( ', ', array_keys( self::ITEM_SETTINGS ) ) . '; o url si es un enlace suelto. action options los explica.' );
		}
		$after = array_merge( $row, $set );
		$diff  = self::item_diff( $row, $after );
		if ( ! $diff ) {
			return self::error( 'nothing', '«' . self::clip( self::label( $row ) ) . '» ya está así.' );
		}
		if ( array_diff( array_keys( $diff ), array_keys( $set ) ) ) {
			return self::error( 'unexpected', 'No lo hice: ese cambio habría tocado algo que no se pidió. No cambié nada.' );
		}
		$plan['items'][ $item ] = $after;
		$plan['item']           = $item;
		$plan['item_label']     = self::label( $row );
		$plan['diff']           = $diff;
		return $plan;
	}

	/** Sólo lo que la herramienta conoce: una clave de más se rechaza diciendo las que valen. */
	private static function known( array $input, $action ) {
		$extra = array_values( array_diff( array_map( 'strval', array_keys( $input ) ), self::PARAMS ) );
		if ( $extra ) {
			return self::error( 'unknown_param', 'No conozco «' . self::clip( $extra[0] ) . '» en los menús. Valen: ' . implode( ', ', array_diff( self::PARAMS, array( 'action' ) ) ) . '.' );
		}
		if ( isset( $input['settings'] ) && array() !== $input['settings'] && ! in_array( $action, array( 'add', 'edit' ), true ) ) {
			return self::error( 'settings_where', 'settings sólo va con add (los ajustes del elemento nuevo) y con edit.' );
		}
		return true;
	}

	/**
	 * Los ajustes pedidos, comprobados uno por uno, ya como datos del elemento (dato => valor limpio). Lo que no se
	 * conoce o no tiene la forma debida se rechaza diciendo lo que vale: nada se adivina.
	 *
	 * @param array<string,array> $table ITEM_SETTINGS o MENU_SETTINGS.
	 * @return array|WP_Error
	 */
	private static function settings( $raw, array $table, $of ) {
		if ( null === $raw || array() === $raw ) {
			return array();
		}
		$valid = 'Valen: ' . implode( ', ', array_keys( $table ) ) . ' (action options los explica).';
		if ( ! is_array( $raw ) ) {
			return self::error( 'settings', 'settings va como un objeto con los ajustes ' . $of . '. ' . $valid );
		}
		$out = array();
		foreach ( $raw as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $table[ $key ] ) ) {
				return self::error( 'unknown_setting', 'No conozco el ajuste «' . self::clip( $key ) . '» ' . $of . '. ' . $valid );
			}
			list( $field, $max ) = $table[ $key ];
			if ( 0 === $max ) {
				if ( ! is_bool( $value ) ) {
					return self::error( 'bad_setting', 'El ajuste ' . $key . ' va con true o false.' );
				}
				$out[ '' !== $field ? $field : $key ] = 'target' === $field ? ( $value ? '_blank' : '' ) : $value;
				continue;
			}
			if ( ! is_string( $value ) ) {
				return self::error( 'bad_setting', 'El ajuste ' . $key . ' va con un texto (vacío para quitarlo).' );
			}
			$value = sanitize_text_field( $value );
			if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) ) > $max ) {
				return self::error( 'bad_setting', 'El ajuste ' . $key . ' es demasiado largo: caben hasta ' . $max . ' letras.' );
			}
			if ( 'classes' === $field || 'xfn' === $field ) {
				// WordPress guarda cada palabra como nombre de clase: una que no lo es no se corrige en silencio.
				$words = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
				foreach ( $words as $word ) {
					if ( self::html_class( $word ) !== $word ) {
						return self::error( 'bad_setting', ( 'classes' === $field ? 'La clase' : 'La relación' ) . ' «' . self::clip( $word ) . '» no vale: sólo letras, números y guiones, separadas por espacios.' );
					}
				}
				$value = implode( ' ', $words );
			}
			$out[ $field ] = $value;
		}
		return $out;
	}

	private static function html_class( $word ) {
		return function_exists( 'sanitize_html_class' ) ? (string) sanitize_html_class( $word ) : (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $word );
	}

	/** @return string|WP_Error La dirección de un enlace suelto, o por qué no vale. */
	private static function safe_url( $url ) {
		$safe = function_exists( 'esc_url_raw' ) ? esc_url_raw( $url, array( 'http', 'https', 'mailto', 'tel' ) ) : $url;
		if ( '' === (string) $safe || ! preg_match( '#^(https?://|mailto:|tel:|/|\#)#i', (string) $safe ) ) {
			return self::error( 'bad_url', 'Esa dirección no es válida para un enlace.' );
		}
		return (string) $safe;
	}

	/** Los datos de un elemento que difieren entre dos estados: dato => [antes, después]. */
	private static function item_diff( array $a, array $b ) {
		$out = array();
		foreach ( array( 'type', 'object', 'object_id', 'title', 'url', 'target', 'classes', 'description', 'attr_title', 'xfn' ) as $key ) {
			if ( 'url' === $key && 'custom' !== $a['type'] && 'custom' !== $b['type'] ) {
				continue;
			}
			if ( (string) ( $a[ $key ] ?? '' ) !== (string) ( $b[ $key ] ?? '' ) ) {
				$out[ $key ] = array( (string) ( $a[ $key ] ?? '' ), (string) ( $b[ $key ] ?? '' ) );
			}
		}
		return $out;
	}

	/**
	 * ¿Lo que se va a guardar difiere del menú de hoy en algo más que esos datos de ese elemento (otro elemento, otro
	 * orden, otro padre, otro dato)? Entonces no se escribe.
	 */
	private static function stray( array $current, array $desired, $item, array $fields ) {
		$kids = self::kids( $current );
		$ids  = array_map(
			function ( $row ) {
				return (int) $row['id'];
			},
			$desired
		);
		if ( self::flatten( $kids ) !== $ids ) {
			return true;
		}
		foreach ( $desired as $row ) {
			$id = (int) $row['id'];
			if ( self::parent_of( $id, $current, $kids ) !== (int) $row['parent'] ) {
				return true;
			}
			$diff = array_keys( self::item_diff( $current[ $id ], $row ) );
			if ( $id === (int) $item ? array_diff( $diff, $fields ) : $diff ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Se agregan solas a este menú las páginas nuevas de primer nivel? (La casilla de Apariencia, Menús.) */
	private static function auto_add( $menu_id ) {
		$all  = get_option( 'nav_menu_options', array() );
		$list = is_array( $all ) && is_array( $all['auto_add'] ?? null ) ? array_map( 'intval', $all['auto_add'] ) : array();
		return in_array( (int) $menu_id, $list, true );
	}

	private static function set_auto_add( $menu_id, $on ) {
		$all  = get_option( 'nav_menu_options', array() );
		$all  = is_array( $all ) ? $all : array();
		$list = is_array( $all['auto_add'] ?? null ) ? array_map( 'intval', $all['auto_add'] ) : array();
		$list = array_values( array_diff( $list, array( (int) $menu_id ) ) );
		if ( $on ) {
			$list[] = (int) $menu_id;
		}
		$all['auto_add'] = $list;
		update_option( 'nav_menu_options', $all );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		$action = $plan['action'];
		if ( 'create' === $action ) {
			// Nada que perder: la copia para deshacer es «no existía».
			$id = wp_create_nav_menu( wp_slash( $plan['name'] ) );
			if ( is_wp_error( $id ) || ! $id ) {
				return self::error( 'create_failed', 'No pude crear el menú. No cambié nada.', 500 );
			}
			$locs = array();
			if ( '' !== $plan['location'] ) {
				$locs[ $plan['location'] ] = array( (int) $plan['was'], (int) $id );
			}
			$change = self::begin( 'create', (int) $id, null, $locs, $plan['name'] );
			if ( '' !== $plan['location'] ) {
				self::set_location( $plan['location'], (int) $id );
			}
			return self::finish( $change, (int) $id );
		}
		$menu = $plan['menu'];
		$mid  = (int) $menu->term_id;
		if ( 'assign' === $action ) {
			$change = self::begin( 'assign', $mid, null, array( $plan['location'] => array( (int) $plan['was'], $mid ) ), (string) $menu->name );
			self::set_location( $plan['location'], $mid );
			return self::finish( $change, $mid );
		}
		if ( isset( $plan['auto'] ) ) {
			// La casilla del menú: lo que había queda anotado antes de escribir.
			$change = self::add( array( 'action' => 'auto_add', 'menu' => $mid, 'name' => (string) $menu->name, 'before' => null, 'after' => '', 'locations' => array(), 'auto' => array( (bool) $plan['auto'][0], (bool) $plan['auto'][1] ) ) );
			self::set_auto_add( $mid, (bool) $plan['auto'][1] );
			return array( 'ok' => true, 'change_id' => $change, 'menu' => (string) $menu->name, 'paginas_nuevas_solas' => self::auto_add( $mid ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
		}
		// La copia para deshacer se guarda ANTES de tocar el menú.
		$before = self::state( $mid );
		if ( 'delete' === $action ) {
			$locs = array();
			foreach ( $before['locations'] as $loc ) {
				$locs[ $loc ] = array( $mid, 0 );
			}
			$change = self::begin( 'delete', $mid, $before, $locs, (string) $menu->name );
			$done   = wp_delete_nav_menu( $mid );
			if ( is_wp_error( $done ) || ! $done ) {
				if ( self::menu_by_id( $mid ) ) {
					self::drop( $change );
					return self::error( 'delete_failed', 'No pude borrar el menú. No cambié nada.', 500 );
				}
				return self::error( 'delete_failed', 'No pude confirmar que el menú se borró por completo. Se puede deshacer.', 500 );
			}
			return self::finish( $change, 0 );
		}
		$desired = array();
		if ( ! isset( $plan['rename_menu'] ) ) {
			foreach ( self::flatten( $plan['kids'] ) as $id ) {
				$row           = $plan['items'][ $id ];
				$row['parent'] = self::parent_of( $id, $plan['items'], $plan['kids'] );
				$desired[]     = $row;
			}
			// Cambiar los ajustes de un elemento sólo toca esos datos de ese elemento: si lo que se guardaría difiere del
			// menú de hoy en cualquier otra cosa, no se escribe.
			if ( 'edit' === $action && self::stray( self::items( $mid ), $desired, (int) $plan['item'], array_keys( $plan['diff'] ) ) ) {
				return self::error( 'unexpected', 'No lo hice: ese cambio habría tocado algo más del menú que lo que te mostré. No cambié nada.' );
			}
		}
		$change = self::begin( $action, $mid, $before, array(), (string) $menu->name );
		if ( isset( $plan['rename_menu'] ) ) {
			$done = self::rename_menu( $menu, $plan['rename_menu'] );
			if ( is_wp_error( $done ) ) {
				self::drop( $change );
				return $done;
			}
			return self::finish( $change, $mid );
		}
		$synced = self::sync( $mid, $desired );
		$out    = self::finish( $change, $mid );
		if ( 'edit' === $action && ! is_wp_error( $synced ) ) {
			// Cómo quedó de verdad: si WordPress guardó otra cosa, se dice (ya está escrito: no es un «no se hizo»).
			$now             = self::items( $mid )[ (int) $plan['item'] ] ?? null;
			$out['elemento'] = $now ? array( 'texto' => self::label( $now ), 'lleva_a' => self::target_words( $now ) ) + self::settings_out( $now ) : null;
			if ( ! $now || self::item_diff( $plan['items'][ $plan['item'] ], $now ) ) {
				$out['aviso'] = 'WordPress guardó este elemento distinto de lo pedido: dile a la persona cómo quedó (elemento). Se puede deshacer.';
			}
		}
		// Si quedó a medias, lo hecho hasta aquí se puede deshacer (la huella es la de cómo quedó).
		return is_wp_error( $synced ) ? $synced : $out;
	}

	/** Guarda la copia para deshacer antes de escribir (la huella de cómo queda se agrega al terminar). */
	private static function begin( $action, $menu_id, $before, array $locs, $name ) {
		return self::add( array( 'action' => $action, 'menu' => (int) $menu_id, 'name' => (string) $name, 'before' => $before, 'after' => '', 'locations' => $locs ) );
	}

	/** Anota cómo quedó el menú y arma lo que se le contesta al modelo. */
	private static function finish( $change, $menu_id ) {
		$after = $menu_id && self::menu_by_id( $menu_id ) ? self::state( $menu_id ) : null;
		self::update_entry( $change, $after ? array( 'after' => self::fingerprint( $after ), 'name' => $after['name'] ) : array() );
		$entry = self::get( $change );
		$out   = array( 'ok' => true, 'change_id' => $change, 'menu' => (string) ( $entry['name'] ?? '' ) );
		if ( $after ) {
			$items            = self::items( $menu_id );
			$out['elementos'] = self::tree_out( $items, self::kids( $items ), 0 );
		}
		$out['nota'] = 'Se puede deshacer con action undo y este change_id.';
		return $out;
	}

	/**
	 * Cambia el nombre del menú sin cambiar su dirección interna (slug): wp_update_nav_menu_object() la recalcula del
	 * nombre, y la cabecera del constructor busca su menú por esa dirección; se le devuelve la de antes.
	 */
	private static function rename_menu( $menu, $name ) {
		$mid  = (int) $menu->term_id;
		$slug = (string) $menu->slug;
		$done = wp_update_nav_menu_object( $mid, wp_slash( array( 'menu-name' => $name, 'description' => (string) ( $menu->description ?? '' ) ) ) );
		if ( is_wp_error( $done ) || ! $done ) {
			return self::error( 'rename_failed', 'No pude cambiar el nombre del menú. No cambié nada.', 500 );
		}
		$now = self::menu_by_id( $mid );
		if ( '' !== $slug && $now && (string) $now->slug !== $slug && function_exists( 'wp_update_term' ) ) {
			wp_update_term( $mid, 'nav_menu', array( 'slug' => $slug ) );
		}
		return true;
	}

	/**
	 * Deja el menú con estos elementos, en este orden (padres antes que sus hijos): borra los que sobran, crea los nuevos
	 * (id negativo, o uno que ya no existe al deshacer) y guarda los que cambian con todos sus datos.
	 *
	 * @return array|WP_Error Id de antes (o temporal) => id nuevo.
	 */
	private static function sync( $menu_id, array $desired ) {
		$current = self::items( $menu_id );
		$keep    = array();
		foreach ( $desired as $row ) {
			if ( (int) $row['id'] > 0 && isset( $current[ (int) $row['id'] ] ) ) {
				$keep[ (int) $row['id'] ] = true;
			}
		}
		foreach ( array_keys( $current ) as $id ) {
			if ( ! isset( $keep[ $id ] ) ) {
				wp_delete_post( $id, true );
			}
		}
		$map   = array();
		$order = 0;
		foreach ( $desired as $row ) {
			++$order;
			$id     = (int) $row['id'];
			$parent = (int) $row['parent'];
			$parent = isset( $map[ $parent ] ) ? (int) $map[ $parent ] : ( $parent < 0 ? 0 : $parent );
			$exists = isset( $keep[ $id ] );
			if ( $exists ) {
				$now = $current[ $id ];
				if ( $now['parent'] === $parent && $now['order'] === $order && self::same( $now, $row ) ) {
					continue;
				}
			}
			$saved = wp_update_nav_menu_item( (int) $menu_id, $exists ? $id : 0, wp_slash( self::args( $row, $parent, $order ) ) );
			if ( is_wp_error( $saved ) || ! $saved ) {
				return self::error( 'save_failed', 'No pude terminar de guardar el menú: quedó a medias. Se puede deshacer.', 500 );
			}
			if ( ! $exists ) {
				$map[ $id ] = (int) $saved;
			}
		}
		return $map;
	}

	private static function same( array $a, array $b ) {
		foreach ( array( 'type', 'object', 'title', 'url', 'target', 'classes', 'description', 'attr_title', 'xfn' ) as $key ) {
			if ( (string) $a[ $key ] !== (string) $b[ $key ] && ( 'url' !== $key || 'custom' === $a['type'] ) ) {
				return false;
			}
		}
		return self::points_to( $a ) === self::points_to( $b );
	}

	/** A qué apunta un elemento. Uno de enlace suelto no apunta a nada: ahí WordPress guarda el número del propio elemento, que al volver a crearlo es otro. */
	private static function points_to( array $row ) {
		return 'custom' === (string) $row['type'] ? 0 : (int) $row['object_id'];
	}

	/** Todos los datos del elemento (los que no se mandan, WordPress los deja en blanco). */
	private static function args( array $row, $parent, $order ) {
		return array(
			'menu-item-object-id'   => (int) $row['object_id'],
			'menu-item-object'      => (string) $row['object'],
			'menu-item-parent-id'   => (int) $parent,
			'menu-item-position'    => (int) $order,
			'menu-item-type'        => (string) $row['type'],
			'menu-item-title'       => (string) $row['title'],
			'menu-item-url'         => 'custom' === $row['type'] ? (string) $row['url'] : '',
			'menu-item-description' => (string) $row['description'],
			'menu-item-attr-title'  => (string) $row['attr_title'],
			'menu-item-target'      => (string) $row['target'],
			'menu-item-classes'     => (string) $row['classes'],
			'menu-item-xfn'         => (string) $row['xfn'],
			'menu-item-status'      => 'publish',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		if ( ! current_user_can( self::CAP ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar los menús del sitio.' );
		}
		$action   = (string) $entry['action'];
		$assigned = self::assigned();
		$blocked  = array();
		foreach ( (array) $entry['locations'] as $loc => $pair ) {
			if ( (int) ( $assigned[ $loc ] ?? 0 ) === (int) $pair[1] ) {
				continue;
			}
			if ( 'delete' !== $action ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió qué menú se ve en ' . self::location_words( $loc ) . ': no lo deshago para no borrar ese cambio.', 412 );
			}
			// El menú borrado se vuelve a crear igual; sólo ese lugar, que ya muestra otro menú, no se le devuelve.
			$blocked[ $loc ] = (int) $assigned[ $loc ];
		}
		if ( 'delete' === $action ) {
			if ( self::menu_named( (string) $entry['name'], 0 ) ) {
				return self::error( 'name_taken', 'Ya hay otro menú que se llama «' . self::clip( $entry['name'] ) . '»: no puedo volver a crear el que se borró con el mismo nombre.', 412 );
			}
			return array( 'menu' => null, 'blocked' => $blocked );
		}
		$menu = self::menu_by_id( (int) $entry['menu'] );
		if ( ! $menu ) {
			return self::error( 'gone', 'Ese menú ya no existe.', 412 );
		}
		if ( 'auto_add' === $action ) {
			if ( self::auto_add( (int) $menu->term_id ) !== (bool) ( $entry['auto'][1] ?? false ) ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar si las páginas nuevas se agregan solas al menú «' . self::clip( $menu->name ) . '»: no lo deshago para no borrar ese cambio.', 412 );
			}
			return array( 'menu' => $menu, 'blocked' => array() );
		}
		if ( 'assign' !== $action && self::fingerprint( self::state( (int) $menu->term_id ) ) !== (string) $entry['after'] ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió el menú «' . self::clip( $menu->name ) . '»: no lo deshago para no borrar ese cambio.', 412 );
		}
		if ( 'create' === $action && self::auto_add( (int) $menu->term_id ) ) {
			return self::error( 'changed_since', 'Después de crearlo, alguien puso que las páginas nuevas se agreguen solas al menú «' . self::clip( $menu->name ) . '»: no lo borro para no perder ese cambio.', 412 );
		}
		return array( 'menu' => $menu, 'blocked' => array() );
	}

	const HALF = ' Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.';

	/** Un deshacer que no terminó: queda anotado cómo está hoy, para que se pueda pedir otra vez. */
	private static function half( array $entry, $mid, $message ) {
		if ( $mid && self::menu_by_id( $mid ) ) {
			self::update_entry( (string) $entry['id'], array( 'after' => self::fingerprint( self::state( $mid ) ) ) );
		}
		return self::error( 'undo_partial', $message . self::HALF, 500 );
	}

	/** ¿El menú tiene hoy el nombre y los elementos de esa copia? Los que se volvieron a crear tienen otro número. */
	private static function is_as( $mid, array $before ) {
		$shape = function ( array $state ) {
			$at   = array( 0 => 0 );
			$rows = array();
			foreach ( $state['items'] as $i => $row ) {
				$at[ (int) $row['id'] ] = $i + 1;
				$rows[]                 = array( $at[ (int) $row['parent'] ] ?? 0, $row['type'], $row['object'], self::points_to( $row ), $row['title'], 'custom' === $row['type'] ? $row['url'] : '', $row['target'], $row['classes'], $row['description'], $row['attr_title'], $row['xfn'] );
			}
			return wp_json_encode( array( (string) $state['name'], $rows ) );
		};
		return $shape( self::state( $mid ) ) === $shape( $before );
	}

	protected static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$action = (string) $entry['action'];
		$mid    = $plan['menu'] ? (int) $plan['menu']->term_id : 0;
		if ( 'create' === $action ) {
			// Primero el menú: si no se deja borrar, el sitio sigue como estaba y se puede pedir otra vez.
			$done = wp_delete_nav_menu( $mid );
			if ( self::menu_by_id( $mid ) ) {
				return self::half( $entry, $mid, 'No pude borrar el menú que creé.' );
			}
			unset( $done );
			self::restore_locations( $entry, 0, 0 );
			return array( 'ok' => true, 'menu' => (string) $entry['name'], 'nota' => 'El menú que creé se borró.' );
		}
		if ( 'assign' === $action ) {
			self::restore_locations( $entry, 0, 0 );
			foreach ( (array) $entry['locations'] as $loc => $pair ) {
				if ( (int) ( self::assigned()[ $loc ] ?? 0 ) !== (int) $pair[0] ) {
					return self::half( $entry, 0, 'No pude regresar el menú que se veía en ' . self::location_words( $loc ) . '.' );
				}
			}
			return array( 'ok' => true, 'menu' => (string) $entry['name'] );
		}
		if ( 'auto_add' === $action ) {
			self::set_auto_add( $mid, (bool) ( $entry['auto'][0] ?? false ) );
			if ( self::auto_add( $mid ) !== (bool) ( $entry['auto'][0] ?? false ) ) {
				return self::half( $entry, 0, 'No pude dejar ese ajuste del menú como estaba.' );
			}
			return array( 'ok' => true, 'menu' => (string) $plan['menu']->name, 'paginas_nuevas_solas' => self::auto_add( $mid ) );
		}
		$before = (array) $entry['before'];
		$out    = array( 'ok' => true, 'menu' => (string) $before['name'] );
		if ( 'delete' === $action ) {
			$made = wp_create_nav_menu( wp_slash( (string) $before['name'] ) );
			if ( is_wp_error( $made ) || ! $made ) {
				return self::error( 'create_failed', 'No pude volver a crear el menú.', 500 );
			}
			$mid  = (int) $made;
			$menu = self::menu_by_id( $mid );
			// La misma dirección interna de antes: la cabecera del constructor lo vuelve a encontrar.
			if ( $menu && '' !== (string) ( $before['slug'] ?? '' ) && (string) $menu->slug !== (string) $before['slug'] && function_exists( 'wp_update_term' ) ) {
				wp_update_term( $mid, 'nav_menu', array( 'slug' => (string) $before['slug'] ) );
			}
			if ( ! empty( $before['auto_add'] ) ) {
				// El menú vuelto a crear tiene otro número: su casilla de «páginas nuevas solas» va con él.
				self::set_auto_add( $mid, true );
			}
		} elseif ( (string) $plan['menu']->name !== (string) $before['name'] ) {
			self::rename_menu( $plan['menu'], (string) $before['name'] );
		}
		$synced = self::sync( $mid, (array) $before['items'] );
		if ( is_wp_error( $synced ) || ! self::is_as( $mid, $before ) ) {
			if ( 'delete' === $action ) {
				// Un menú a medias con el mismo nombre estorbaría para volver a intentarlo.
				wp_delete_nav_menu( $mid );
				return self::half( $entry, 0, 'No pude volver a armar el menú que se borró: lo quité para no dejarlo a medias.' );
			}
			return self::half( $entry, $mid, 'El menú no quedó del todo como estaba.' );
		}
		if ( 'delete' === $action ) {
			self::restore_locations( $entry, (int) $entry['menu'], $mid, array_keys( $plan['blocked'] ) );
			self::repoint_widgets( (int) $entry['menu'], $mid );
			if ( $plan['blocked'] ) {
				$out['nota'] = self::blocked_words( $plan['blocked'] );
			}
		}
		$items            = self::items( $mid );
		$out['elementos'] = self::tree_out( $items, self::kids( $items ), 0 );
		return $out;
	}

	/** «No le devolví «Menú principal» de tu tema: ahora muestra el menú «Otro».» */
	private static function blocked_words( array $blocked ) {
		$parts = array();
		foreach ( $blocked as $loc => $id ) {
			$other   = self::menu_by_id( (int) $id );
			$parts[] = self::location_words( $loc ) . ( $other ? ' (ahora muestra el menú «' . self::clip( $other->name ) . '»)' : '' );
		}
		return 'No le devuelvo ' . self::join( $parts ) . ': alguien puso ahí otro menú después de borrarlo y no lo quito.';
	}

	/** Los widgets «Menú de navegación» que mostraban el menú borrado, al menú vuelto a crear. */
	private static function repoint_widgets( $old_id, $new_id ) {
		$all = get_option( 'widget_nav_menu', array() );
		if ( ! is_array( $all ) ) {
			return;
		}
		$changed = false;
		foreach ( $all as $n => $inst ) {
			if ( is_array( $inst ) && (int) ( $inst['nav_menu'] ?? 0 ) === (int) $old_id ) {
				$all[ $n ]['nav_menu'] = (int) $new_id;
				$changed               = true;
			}
		}
		if ( $changed ) {
			update_option( 'widget_nav_menu', $all );
		}
	}

	/** Cada lugar del tema que tocó el cambio, como estaba (el menú borrado y vuelto a crear, con su número nuevo). */
	private static function restore_locations( array $entry, $old_id, $new_id, array $skip = array() ) {
		$all = self::assigned();
		foreach ( (array) $entry['locations'] as $loc => $pair ) {
			if ( in_array( $loc, $skip, true ) ) {
				continue;
			}
			$was         = (int) $pair[0];
			$all[ $loc ] = $old_id && $was === (int) $old_id ? (int) $new_id : $was;
			if ( ! $all[ $loc ] ) {
				unset( $all[ $loc ] );
			}
		}
		set_theme_mod( 'nav_menu_locations', $all );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$action = $plan['action'];
		if ( 'create' === $action ) {
			$text = 'Voy a crear el menú «' . self::clip( $plan['name'] ) . '», vacío por ahora';
			if ( '' !== $plan['location'] ) {
				$text .= ', y ponerlo en ' . self::location_words( $plan['location'] ) . self::instead( $plan['was'] );
			}
			return array( 'text' => $text . '.' . self::header_warning( '' !== $plan['location'] ), 'undo' => true );
		}
		$menu  = $plan['menu'];
		$named = 'el menú «' . self::clip( $menu->name ) . '»';
		if ( 'assign' === $action ) {
			return array( 'text' => 'Voy a poner ' . $named . ' en ' . self::location_words( $plan['location'] ) . self::instead( $plan['was'] ) . '.' . self::header_warning( true ), 'undo' => true );
		}
		if ( 'delete' === $action ) {
			$count = count( $plan['items'] );
			$text  = 'Voy a borrar ' . $named . ( $count ? ' con ' . self::count_words( $count, 'enlace', 'enlaces' ) : ', que está vacío' ) . '.';
			$where = array_map( array( __CLASS__, 'location_words' ), (array) $plan['locations'] );
			if ( $where ) {
				$text .= ' Hoy se ve en ' . self::join( $where ) . ': ese lugar se quedará sin menú.';
			}
			if ( ! empty( $plan['in_header'] ) ) {
				$text .= ' La cabecera de tu sitio lo muestra: se quedará sin esos enlaces.';
			}
			return array( 'text' => $text . ' Las páginas no se borran.', 'undo' => true, 'ack' => true, 'ack_label' => 'Sí, quiero borrar este menú.' );
		}
		if ( isset( $plan['auto'] ) ) {
			return array( 'text' => $plan['auto'][1] ? 'Voy a hacer que cada página nueva de primer nivel se agregue sola al menú «' . self::clip( $menu->name ) . '».' : 'Voy a hacer que las páginas nuevas ya no se agreguen solas al menú «' . self::clip( $menu->name ) . '». Las que ya están en él se quedan.', 'undo' => true );
		}
		if ( isset( $plan['rename_menu'] ) ) {
			return array( 'text' => 'Voy a cambiar el nombre del menú «' . self::clip( $menu->name ) . '» a «' . self::clip( $plan['rename_menu'] ) . '». Sus enlaces siguen iguales y se sigue viendo donde está hoy, también en la cabecera.', 'undo' => true );
		}
		$live = self::is_live( $menu ) ? ' Ese menú se ve en tu sitio: el cambio se verá enseguida.' : '';
		$of   = 'del menú «' . self::clip( $menu->name ) . '»';
		if ( 'add' === $action ) {
			$new  = $plan['new'];
			$what = 'link' === $plan['new_type'] ? 'un enlace a ' . self::clip( $plan['new_target'], 120 ) . ' con el texto «' . self::clip( $new['label'] ) . '»' : self::thing( $new, $plan['new_target'] ) . ( '' !== $new['title'] ? ' con el texto «' . self::clip( $new['title'] ) . '»' : '' );
			// Sus ajustes, de la diferencia con un elemento recién hecho (sin nada).
			$more = self::setting_words( self::item_diff( array_merge( $new, array( 'target' => '', 'classes' => '', 'description' => '', 'attr_title' => '', 'xfn' => '' ) ), $new ) );
			return array( 'text' => 'Voy a agregar al menú «' . self::clip( $menu->name ) . '» ' . $what . self::where_words( $plan, -1 ) . '.' . ( $more ? ' Además, ' . self::join( $more ) . '.' : '' ) . $live, 'undo' => true );
		}
		if ( 'edit' === $action ) {
			return array( 'text' => 'Voy a cambiar «' . self::clip( $plan['item_label'] ) . '» ' . $of . ': ' . self::join( self::setting_words( $plan['diff'] ) ) . '.' . $live, 'undo' => true );
		}
		$label = '«' . self::clip( 'rename' === $action ? $plan['items'][ $plan['item'] ]['label'] : $plan['item_label'] ) . '»';
		if ( 'rename' === $action ) {
			return array( 'text' => 'Voy a cambiar el texto «' . self::clip( $plan['old_label'] ) . '» ' . $of . ' por ' . $label . '.' . $live, 'undo' => true );
		}
		if ( 'remove' === $action ) {
			$text = 'Voy a quitar ' . $label . ' ' . $of . '.';
			if ( $plan['moved_up'] ) {
				$text .= ' Lo que estaba debajo (' . self::join( array_map( function ( $l ) { return '«' . self::clip( $l ) . '»'; }, $plan['moved_up'] ) ) . ') sube un nivel.';
			}
			return array( 'text' => $text . ' La página no se borra: sólo deja de verse en el menú.' . $live, 'undo' => true );
		}
		if ( 'move' === $action ) {
			return array( 'text' => 'Voy a mover ' . $label . ' en ' . $named . self::where_words( $plan, $plan['item'] ) . '.' . $live, 'undo' => true );
		}
		return null;
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$named = 'el menú «' . self::clip( $entry['name'] ) . '»';
		switch ( (string) $entry['action'] ) {
			case 'create':
				return array( 'text' => 'Voy a borrar ' . $named . ', que creé en ese cambio.', 'undo' => false );
			case 'assign':
				$parts = array();
				foreach ( (array) $entry['locations'] as $loc => $pair ) {
					$was     = self::menu_by_id( (int) $pair[0] );
					$parts[] = self::location_words( $loc ) . ( $was ? ' vuelve a mostrar el menú «' . self::clip( $was->name ) . '»' : ' se queda sin menú' );
				}
				return array( 'text' => 'Voy a dejar los lugares del tema como estaban: ' . self::join( $parts ) . '.', 'undo' => false );
			case 'auto_add':
				$to = 'al menú «' . self::clip( $entry['name'] ) . '»';
				return array( 'text' => empty( $entry['auto'][0] ) ? 'Voy a hacer que las páginas nuevas ya no se agreguen solas ' . $to . ', como antes.' : 'Voy a hacer que las páginas nuevas vuelvan a agregarse solas ' . $to . ', como antes.', 'undo' => false );
			case 'delete':
				$count = count( (array) $entry['before']['items'] );
				$where = array_map( array( __CLASS__, 'location_words' ), array_diff( array_keys( (array) $entry['locations'] ), array_keys( $plan['blocked'] ) ) );
				return array( 'text' => 'Voy a volver a crear ' . $named . ( $count ? ' con sus ' . self::count_words( $count ) . ' enlaces' : '' ) . ', como estaba antes de borrarlo' . ( $where ? ', y ponerlo otra vez en ' . self::join( $where ) : '' ) . '.' . ( $plan['blocked'] ? ' ' . self::blocked_words( $plan['blocked'] ) : '' ), 'undo' => false );
		}
		return array( 'text' => 'Voy a dejar ' . $named . ' como estaba antes de mi cambio.', 'undo' => false );
	}

	/**
	 * Cada dato que cambia de un elemento, en llano (de la diferencia real: dato => [antes, después]).
	 *
	 * @return string[]
	 */
	private static function setting_words( array $diff ) {
		$names = array( 'classes' => 'la clase de estilo', 'attr_title' => 'el texto que sale al pasar el cursor', 'description' => 'la descripción', 'xfn' => 'la relación del enlace' );
		$out   = array();
		foreach ( $diff as $field => $pair ) {
			list( $was, $now ) = $pair;
			if ( 'target' === $field ) {
				$out[] = '_blank' === $now ? 'se abrirá en otra pestaña' : 'se abrirá en la misma pestaña';
			} elseif ( 'url' === $field ) {
				$out[] = 'su dirección cambia de ' . self::clip( $was, 120 ) . ' a ' . self::clip( $now, 120 );
			} elseif ( isset( $names[ $field ] ) ) {
				$name  = $names[ $field ];
				$out[] = '' === $was ? 'le pongo ' . $name . ' «' . self::clip( $now ) . '»' : ( '' === $now ? 'le quito ' . $name . ' («' . self::clip( $was ) . '»)' : 'cambio ' . $name . ' de «' . self::clip( $was ) . '» a «' . self::clip( $now ) . '»' );
			} else {
				$out[] = 'cambia otro dato suyo';
			}
		}
		return $out;
	}

	/** « debajo de «Servicios», al final» o « al principio» (dónde queda un elemento en el plan). */
	private static function where_words( array $plan, $id ) {
		$parent   = self::parent_of( $id, $plan['items'], $plan['kids'] );
		$siblings = $plan['kids'][ $parent ] ?? array();
		$index    = (int) array_search( $id, $siblings, true );
		$labels   = array_map(
			function ( $sid ) use ( $plan ) {
				return self::label( $plan['items'][ $sid ] );
			},
			$siblings
		);
		$parts = array();
		$parts[] = $parent ? 'debajo de «' . self::clip( self::label( $plan['items'][ $parent ] ) ) . '»' : ( 'move' === $plan['action'] ? 'al primer nivel' : '' );
		$parts[] = self::place_words( $labels, $index );
		$parts   = array_values( array_filter( $parts, 'strlen' ) );
		return $parts ? ', ' . implode( ', ', $parts ) : '';
	}

	private static function instead( $was ) {
		$menu = $was ? self::menu_by_id( (int) $was ) : null;
		return $menu ? ', en lugar del menú «' . self::clip( $menu->name ) . '»' : '';
	}

	/** Si la cabecera es del constructor, el lugar del tema puede no verse: se dice. */
	private static function header_warning( $placing ) {
		$header = self::header();
		if ( ! $placing || ! $header['builder'] ) {
			return '';
		}
		return $header['menus'] ? ' Ojo: la cabecera de tu sitio está hecha con el constructor de páginas y muestra su propio menú; este lugar del tema puede no verse arriba.' : ' Ojo: la cabecera de tu sitio está hecha con el constructor de páginas y no usa menús de WordPress; este lugar del tema puede no verse arriba.';
	}

	private static function header_note() {
		$header = self::header();
		if ( ! $header['builder'] ) {
			return '';
		}
		if ( ! $header['menus'] ) {
			return 'La cabecera de tu sitio está hecha con el constructor de páginas y no usa ningún menú de WordPress: lo que cambies en estos menús no se verá arriba. Los enlaces de la cabecera se cambian en su diseño.';
		}
		$names = array();
		foreach ( self::menus() as $menu ) {
			if ( in_array( (string) $menu->slug, $header['menus'], true ) ) {
				$names[] = '«' . $menu->name . '»';
			}
		}
		return 'La cabecera de tu sitio está hecha con el constructor de páginas y muestra ' . ( $names ? 'el menú ' . self::join( $names ) : 'un menú que ya no existe' ) . ': los lugares del tema no cuentan para ella.';
	}

	/* ------------------------------------------------------------------ */
	/* Buscar menús, lugares, elementos y lo que se agrega.                 */
	/* ------------------------------------------------------------------ */

	private static function menus() {
		$out = array();
		foreach ( function_exists( 'wp_get_nav_menus' ) ? (array) wp_get_nav_menus() : array() as $menu ) {
			if ( is_object( $menu ) && isset( $menu->term_id ) ) {
				$out[ (int) $menu->term_id ] = $menu;
			}
		}
		return $out;
	}

	private static function menu_by_id( $id ) {
		return self::menus()[ (int) $id ] ?? null;
	}

	private static function menu_named( $name, $except ) {
		foreach ( self::menus() as $id => $menu ) {
			if ( (int) $id !== (int) $except && self::norm( $menu->name ) === self::norm( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/** El menú por su nombre o por el lugar del tema donde se ve; si hay uno solo y no se dijo cuál, ése. */
	private static function find_menu( $wanted ) {
		$menus  = self::menus();
		$wanted = self::clean( $wanted );
		if ( ! $menus ) {
			return self::error( 'no_menus', 'Tu sitio no tiene menús de WordPress todavía.' . ( '' !== self::header_note() ? ' ' . self::header_note() : '' ) );
		}
		if ( '' === $wanted ) {
			if ( 1 === count( $menus ) ) {
				return reset( $menus );
			}
			return self::error( 'missing_menu', 'Falta qué menú: hay ' . self::join( array_map( function ( $m ) { return '«' . self::clip( $m->name ) . '»'; }, array_values( $menus ) ) ) . '.' );
		}
		$names     = array();
		$locations = self::locations();
		foreach ( $menus as $id => $menu ) {
			$names[ $id ] = array( (string) $menu->name );
		}
		$hits = self::matches( $wanted, $names );
		if ( ! $hits ) {
			// Por el lugar del tema («el menú de arriba», «Menú principal»).
			foreach ( self::assigned() as $slug => $id ) {
				if ( isset( $menus[ (int) $id ], $locations[ $slug ] ) ) {
					$names[ (int) $id ][] = $locations[ $slug ];
					$names[ (int) $id ][] = $slug;
				}
			}
		}
		$id = self::pick( $wanted, $names, 'ningún menú', array() );
		return is_wp_error( $id ) ? $id : $menus[ (int) $id ];
	}

	/** Los lugares del tema: dirección => cómo se llaman. */
	private static function locations() {
		$out = array();
		foreach ( function_exists( 'get_registered_nav_menus' ) ? (array) get_registered_nav_menus() : array() as $slug => $label ) {
			$out[ (string) $slug ] = '' !== trim( (string) $label ) ? (string) $label : (string) $slug;
		}
		return $out;
	}

	/** Qué menú hay en cada lugar del tema. */
	private static function assigned() {
		$all = function_exists( 'get_nav_menu_locations' ) ? get_nav_menu_locations() : get_theme_mod( 'nav_menu_locations' );
		return array_filter( array_map( 'intval', is_array( $all ) ? $all : array() ) );
	}

	private static function set_location( $slug, $menu_id ) {
		$all          = self::assigned();
		$all[ $slug ] = (int) $menu_id;
		set_theme_mod( 'nav_menu_locations', $all );
	}

	private static function find_location( $wanted ) {
		$locations = self::locations();
		if ( ! $locations ) {
			$note = self::header_note();
			return self::error( 'no_locations', 'Tu tema no tiene lugares para poner menús de WordPress.' . ( '' !== $note ? ' ' . $note : '' ) );
		}
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_location', 'Falta en qué lugar del tema: hay ' . self::join( array_map( function ( $l ) { return '«' . self::clip( $l ) . '»'; }, array_values( $locations ) ) ) . '.' );
		}
		$names = array();
		foreach ( $locations as $slug => $label ) {
			$names[ $slug ] = array( $label, $slug, str_replace( array( '-', '_' ), ' ', $slug ) );
		}
		return self::pick( $wanted, $names, 'ningún lugar del tema' );
	}

	private static function location_words( $slug ) {
		$label = self::locations()[ $slug ] ?? $slug;
		return '«' . self::clip( $label ) . '» de tu tema';
	}

	/** @return array<int,array> Los elementos del menú por su número, con todos sus datos. */
	private static function items( $menu_id ) {
		$out = array();
		foreach ( (array) wp_get_nav_menu_items( (int) $menu_id, array( 'update_post_term_cache' => false ) ) as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$id         = (int) ( $item->db_id ?? $item->ID );
			$out[ $id ] = array(
				'id'          => $id,
				'parent'      => (int) ( $item->menu_item_parent ?? 0 ),
				'order'       => (int) ( $item->menu_order ?? 0 ),
				'type'        => (string) ( $item->type ?? 'custom' ),
				'object'      => (string) ( $item->object ?? 'custom' ),
				'object_id'   => (int) ( $item->object_id ?? 0 ),
				'title'       => (string) ( $item->post_title ?? '' ),
				'label'       => (string) ( $item->title ?? '' ),
				'url'         => (string) ( $item->url ?? '' ),
				// Tal como están guardados (WordPress los adorna al leerlos: comillas curvas, recorte): al volver a guardar un
				// elemento van igual que estaban, y lo pedido se compara con lo guardado.
				'description' => (string) ( $item->post_content ?? ( $item->description ?? '' ) ),
				'attr_title'  => (string) ( $item->post_excerpt ?? ( $item->attr_title ?? '' ) ),
				'target'      => (string) ( $item->target ?? '' ),
				'classes'     => trim( implode( ' ', array_filter( array_map( 'strval', (array) ( $item->classes ?? array() ) ) ) ) ),
				'xfn'         => (string) ( $item->xfn ?? '' ),
			);
		}
		return $out;
	}

	/** El texto que se ve del elemento. */
	private static function label( array $item ) {
		$text = '' !== trim( (string) $item['label'] ) ? $item['label'] : $item['title'];
		return trim( wp_strip_all_tags( (string) $text ) );
	}

	/** A dónde lleva, en llano: «la página «Contacto»», «la categoría «Noticias»», «la lista de «Proyectos»» o la dirección. */
	private static function target_words( array $item ) {
		if ( 'post_type_archive' === $item['type'] ) {
			$type = self::nav_types()[ $item['object'] ] ?? null;
			return $type ? self::thing( $item, self::type_label( $type, true ) ) : (string) $item['url'];
		}
		if ( 'taxonomy' === $item['type'] || 'post_type' === $item['type'] ) {
			$name = 'taxonomy' === $item['type'] ? self::term_name( (int) $item['object_id'] ) : get_the_title( (int) $item['object_id'] );
			$name = trim( wp_strip_all_tags( (string) $name ) );
			if ( isset( self::WORDS[ $item['object'] ] ) || '' !== $name ) {
				return self::thing( $item, $name );
			}
		}
		return (string) $item['url'];
	}

	/** «la página «Contacto»», «la lista de «Proyectos»» o, de un tipo propio del sitio, ««Casa Roble» (Proyecto)». */
	private static function thing( array $item, $name ) {
		if ( 'post_type_archive' === $item['type'] ) {
			return 'la lista de «' . self::clip( $name ) . '»';
		}
		if ( isset( self::WORDS[ $item['object'] ] ) ) {
			return self::WORDS[ $item['object'] ][0] . ' «' . self::clip( $name ) . '»';
		}
		$type = self::nav_types()[ $item['object'] ] ?? ( self::nav_taxonomies()[ $item['object'] ] ?? null );
		return '«' . self::clip( $name ) . '»' . ( $type ? ' (' . self::type_label( $type, false ) . ')' : '' );
	}

	/** Los tipos de contenido que WordPress deja poner en un menú: nombre => su objeto. */
	private static function nav_types() {
		$out = array();
		foreach ( function_exists( 'get_post_types' ) ? (array) get_post_types( array( 'show_in_nav_menus' => true ), 'objects' ) : array() as $name => $type ) {
			if ( is_object( $type ) ) {
				$out[ (string) ( $type->name ?? $name ) ] = $type;
			}
		}
		return $out;
	}

	/** Las taxonomías (categorías, etiquetas y las propias del sitio) que WordPress deja poner en un menú. */
	private static function nav_taxonomies() {
		$out = array();
		foreach ( function_exists( 'get_taxonomies' ) ? (array) get_taxonomies( array( 'show_in_nav_menus' => true ), 'objects' ) : array() as $name => $tax ) {
			if ( is_object( $tax ) ) {
				$out[ (string) ( $tax->name ?? $name ) ] = $tax;
			}
		}
		return $out;
	}

	/** Cómo se llama un tipo de contenido o una taxonomía en el escritorio (en singular o en plural). */
	private static function type_label( $type, $plural ) {
		$labels = isset( $type->labels ) ? (array) $type->labels : array();
		$label  = trim( (string) ( $labels[ $plural ? 'name' : 'singular_name' ] ?? '' ) );
		$label  = '' !== $label ? $label : trim( (string) ( $type->label ?? '' ) );
		return '' !== $label ? $label : (string) ( $type->name ?? '' );
	}

	/**
	 * Qué se pide agregar: un enlace suelto, la lista de todo un tipo de contenido, o un contenido o un término de los
	 * que WordPress deja poner en un menú (por su nombre interno o como se llama en el escritorio).
	 *
	 * @return array|WP_Error [clase del elemento, tipo de contenido o taxonomía].
	 */
	private static function resolve_type( $type ) {
		$key = self::norm( $type );
		$key = self::ALIASES[ $key ] ?? $key;
		if ( 'link' === $key ) {
			return array( 'custom', 'custom' );
		}
		if ( 'archive' === $key ) {
			return array( 'post_type_archive', '' );
		}
		$types = self::nav_types();
		$taxes = self::nav_taxonomies();
		foreach ( array( 'post_type' => $types, 'taxonomy' => $taxes ) as $kind => $all ) {
			foreach ( $all as $name => $obj ) {
				if ( in_array( $key, array( self::norm( $name ), self::norm( self::type_label( $obj, false ) ), self::norm( self::type_label( $obj, true ) ) ), true ) ) {
					return array( $kind, (string) $name );
				}
			}
		}
		return self::error( 'type', 'No sé qué es «' . self::clip( $type ) . '». En este sitio se puede agregar (type): ' . implode( ', ', array_merge( array_keys( $types ), array_keys( $taxes ), array( 'archive', 'link' ) ) ) . '.' );
	}

	/** @return array|WP_Error [tipo de contenido, cómo se llama en plural, el texto de su enlace] de la lista pedida. */
	private static function find_archive( $wanted ) {
		$names = array();
		$types = self::nav_types();
		foreach ( $types as $name => $type ) {
			if ( ! empty( $type->has_archive ) ) {
				$names[ $name ] = array( self::type_label( $type, true ), self::type_label( $type, false ), (string) $name );
			}
		}
		if ( ! $names ) {
			return self::error( 'no_archives', 'En este sitio ningún tipo de contenido tiene una página que lo liste entero.' );
		}
		if ( '' === $wanted ) {
			return self::error( 'missing_title', 'Falta de qué es la lista (title): hay ' . self::join( array_map( function ( $n ) { return '«' . self::clip( $n[0] ) . '»'; }, array_values( $names ) ), ' o ' ) . '.' );
		}
		$id = self::pick( $wanted, $names, 'ninguna lista de contenido' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$labels = isset( $types[ $id ]->labels ) ? (array) $types[ $id ]->labels : array();
		$text   = trim( (string) ( $labels['archives'] ?? '' ) );
		return array( (string) $id, $names[ $id ][0], '' !== $text ? $text : $names[ $id ][0] );
	}

	private static function term_name( $id ) {
		$term = function_exists( 'get_term' ) ? get_term( (int) $id ) : null;
		return is_object( $term ) && ! is_wp_error( $term ) ? (string) $term->name : '';
	}

	private static function find_item( $wanted, array $items, $menu ) {
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_item', 'Falta qué elemento del menú.' );
		}
		$names = array();
		$shown = array();
		$kids  = self::kids( $items );
		foreach ( $items as $id => $item ) {
			if ( $id < 0 ) {
				continue;
			}
			$names[ $id ] = array( self::label( $item ) );
			$parent       = self::parent_of( $id, $items, $kids );
			$shown[ $id ] = '«' . self::clip( self::label( $item ) ) . '»' . ( $parent ? ' (debajo de «' . self::clip( self::label( $items[ $parent ] ) ) . '»)' : ' (en el primer nivel)' );
		}
		if ( ! $names ) {
			return self::error( 'empty_menu', 'El menú «' . self::clip( $menu->name ) . '» está vacío.' );
		}
		$id = self::pick( $wanted, $names, 'nada en el menú «' . self::clip( $menu->name ) . '»', $shown );
		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/** @return array|WP_Error [número, título] de la página, entrada o producto publicado con ese título. */
	private static function find_post( $title, $type ) {
		if ( '' === $title ) {
			return self::error( 'missing_title', 'Falta el título de lo que se agrega.' );
		}
		$known = self::nav_types()[ $type ] ?? null;
		if ( ! $known ) {
			return self::error( 'type', 'Tu sitio no tiene ese tipo de contenido.' );
		}
		$base  = array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 50, 'no_found_rows' => true, 'suppress_filters' => true );
		$found = array();
		foreach ( array( get_posts( $base + array( 'title' => $title ) ), get_posts( $base + array( 's' => $title ) ) ) as $list ) {
			foreach ( (array) $list as $post ) {
				if ( is_object( $post ) && $type === $post->post_type && 'publish' === $post->post_status ) {
					$found[ (int) $post->ID ] = trim( wp_strip_all_tags( (string) $post->post_title ) );
				}
			}
		}
		$shown = array();
		foreach ( $found as $id => $name ) {
			$shown[ $id ] = '«' . self::clip( $name ) . '»';
		}
		$id = self::pick( $title, $found, self::WORDS[ $type ][1] ?? 'nada publicado en «' . self::clip( self::type_label( $known, true ) ) . '»', $shown );
		return is_wp_error( $id ) ? $id : array( (int) $id, $found[ $id ] );
	}

	private static function find_term( $name, $taxonomy ) {
		if ( '' === $name ) {
			return self::error( 'missing_title', 'Falta el nombre de lo que se agrega.' );
		}
		$found = array();
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $name, 'number' => 50 ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( is_object( $term ) ) {
				$found[ (int) $term->term_id ] = (string) $term->name;
			}
		}
		$tax = self::nav_taxonomies()[ $taxonomy ] ?? null;
		$id  = self::pick( $name, $found, self::WORDS[ $taxonomy ][1] ?? 'nada en «' . self::clip( $tax ? self::type_label( $tax, true ) : $taxonomy ) . '»' );
		return is_wp_error( $id ) ? $id : array( (int) $id, $found[ $id ] );
	}

	/* ------------------------------------------------------------------ */
	/* El árbol del menú: padre => hijos en orden.                          */
	/* ------------------------------------------------------------------ */

	private static function kids( array $items ) {
		$sorted = $items;
		uasort(
			$sorted,
			function ( $a, $b ) {
				return ( $a['order'] <=> $b['order'] ) ?: ( $a['id'] <=> $b['id'] );
			}
		);
		$kids = array( 0 => array() );
		foreach ( $sorted as $id => $item ) {
			$parent            = isset( $items[ (int) $item['parent'] ] ) && (int) $item['parent'] !== (int) $id ? (int) $item['parent'] : 0;
			$kids[ $parent ][] = (int) $id;
		}
		// Un ciclo (dato roto) no se pierde: lo que no cuelga de la raíz sube al primer nivel.
		$reached = array_flip( self::flatten( $kids ) );
		foreach ( array_keys( $sorted ) as $id ) {
			if ( ! isset( $reached[ (int) $id ] ) ) {
				foreach ( $kids as $p => $list ) {
					$kids[ $p ] = array_values( array_diff( $list, array( (int) $id ) ) );
				}
				$kids[0][] = (int) $id;
				$reached   = array_flip( self::flatten( $kids ) );
			}
		}
		return $kids;
	}

	/** Los elementos en orden de lectura (cada padre antes que sus hijos). */
	private static function flatten( array $kids, $parent = 0, array &$seen = array() ) {
		$out = array();
		foreach ( $kids[ $parent ] ?? array() as $id ) {
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = $id;
			$out         = array_merge( $out, self::flatten( $kids, $id, $seen ) );
		}
		return $out;
	}

	private static function parent_of( $id, array $items, array $kids ) {
		foreach ( $kids as $parent => $list ) {
			if ( in_array( $id, $list, true ) ) {
				return (int) $parent;
			}
		}
		return 0;
	}

	private static function descendants( array $kids, $id ) {
		$out = array();
		foreach ( $kids[ $id ] ?? array() as $kid ) {
			$out[] = $kid;
			$out   = array_merge( $out, self::descendants( $kids, $kid ) );
		}
		return $out;
	}

	private static function detach( array $kids, $id ) {
		foreach ( $kids as $parent => $list ) {
			$kids[ $parent ] = array_values( array_diff( $list, array( $id ) ) );
		}
		return $kids;
	}

	/** Pone un elemento entre los hijos de `$parent`, en el lugar `$position` (1 = primero; 0 o de más, al final). */
	private static function insert( array $kids, $id, $parent, $position ) {
		$list  = $kids[ $parent ] ?? array();
		$index = $position > 0 ? min( $position - 1, count( $list ) ) : count( $list );
		array_splice( $list, $index, 0, array( $id ) );
		$kids[ $parent ] = $list;
		return $kids;
	}

	/** Quita un elemento: sus hijos suben a su lugar. */
	private static function remove_node( array $kids, $id, array $items ) {
		$parent = self::parent_of( $id, $items, $kids );
		$list   = $kids[ $parent ];
		$index  = array_search( $id, $list, true );
		array_splice( $list, (int) $index, 1, $kids[ $id ] ?? array() );
		$kids[ $parent ] = $list;
		unset( $kids[ $id ] );
		return $kids;
	}

	/* ------------------------------------------------------------------ */
	/* Estado del menú (para deshacer) y la cabecera del constructor.       */
	/* ------------------------------------------------------------------ */

	/** Nombre, elementos en orden (con su padre) y lugares del tema de un menú. */
	private static function state( $menu_id ) {
		$menu  = self::menu_by_id( (int) $menu_id );
		$items = self::items( (int) $menu_id );
		$kids  = self::kids( $items );
		$list  = array();
		foreach ( self::flatten( $kids ) as $id ) {
			$row           = $items[ $id ];
			$row['parent'] = self::parent_of( $id, $items, $kids );
			$list[]        = $row;
		}
		$locs = array();
		foreach ( self::assigned() as $slug => $id ) {
			if ( (int) $id === (int) $menu_id ) {
				$locs[] = (string) $slug;
			}
		}
		sort( $locs );
		return array( 'name' => $menu ? (string) $menu->name : '', 'slug' => $menu ? (string) $menu->slug : '', 'items' => $list, 'locations' => $locs, 'auto_add' => self::auto_add( (int) $menu_id ) );
	}

	private static function fingerprint( array $state ) {
		$rows = array();
		foreach ( $state['items'] as $row ) {
			// Todo lo que el deshacer volvería a escribir: si alguien cambió cualquiera de esos datos, no se pisa.
			$rows[] = array( $row['id'], $row['parent'], $row['type'], $row['object'], $row['object_id'], $row['title'], 'custom' === $row['type'] ? $row['url'] : '', $row['target'], $row['classes'], $row['description'], $row['attr_title'], $row['xfn'] );
		}
		return md5( (string) wp_json_encode( array( $state['name'], $rows, $state['locations'] ) ) );
	}

	/** ¿Se ve el menú en el sitio (en un lugar del tema o en la cabecera del constructor)? */
	private static function is_live( $menu ) {
		return in_array( (int) $menu->term_id, array_map( 'intval', self::assigned() ), true ) || in_array( (string) $menu->slug, self::header()['menus'], true );
	}

	/**
	 * La cabecera del constructor de páginas, si el sitio tiene una en uso: `builder` y las direcciones de los menús de
	 * WordPress que muestran sus widgets de menú.
	 */
	private static function header() {
		$out = array( 'builder' => false, 'menus' => array() );
		if ( ! function_exists( 'get_posts' ) ) {
			return $out;
		}
		$posts = get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 20, 'no_found_rows' => true, 'suppress_filters' => true, 'meta_key' => '_elementor_template_type', 'meta_value' => 'header' ) );
		foreach ( (array) $posts as $post ) {
			if ( ! is_object( $post ) || 'header' !== (string) get_post_meta( $post->ID, '_elementor_template_type', true ) || ! get_post_meta( $post->ID, '_elementor_conditions', true ) ) {
				continue;
			}
			$out['builder'] = true;
			$data           = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
			$out['menus']   = array_values( array_unique( array_merge( $out['menus'], self::menu_widgets( is_array( $data ) ? $data : array() ) ) ) );
		}
		return $out;
	}

	private static function menu_widgets( array $elements ) {
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( in_array( (string) ( $el['widgetType'] ?? '' ), self::MENU_WIDGETS, true ) && is_string( $el['settings']['menu'] ?? null ) && '' !== $el['settings']['menu'] ) {
				$out[] = (string) $el['settings']['menu'];
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out = array_merge( $out, self::menu_widgets( $el['elements'] ) );
			}
		}
		return $out;
	}
}
