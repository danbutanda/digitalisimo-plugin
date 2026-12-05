<?php
defined( 'ABSPATH' ) || exit;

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
 * - `undo`: deja el menú como estaba antes (lo vuelve a armar con sus elementos y sus lugares si se borró; lo borra si
 *   lo creó ese cambio) cuando nadie lo cambió después.
 *
 * Capacidad: `edit_theme_options`, como la pantalla de Menús. Al guardar un elemento que ya existe se mandan todos sus
 * datos (wp_update_nav_menu_item() deja en blanco lo que no se le manda). Se guarda para deshacer el menú de antes:
 * nombre, elementos (sin datos de otros plugins) y lugares.
 */
final class Digitalisimo_AI_Menus extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/menus';
	const CHANGES     = 'digitalisimo_ai_menus_changes';
	const ERR         = 'digitalisimo_ia_menus_';
	const ACTIONS     = array( 'create', 'assign', 'add', 'rename', 'remove', 'move', 'delete', 'undo' );
	const READS       = array( 'list' );
	const DESTRUCTIVE = array( 'delete' );
	const WHAT        = 'menús';
	const CAP         = 'edit_theme_options';
	const MAX_ITEMS   = 200;
	/** Widgets del constructor que muestran un menú de WordPress (su ajuste `menu` es la dirección del menú). */
	const MENU_WIDGETS = array( 'nav-menu', 'digitalisimo-nav-menu' );
	/** Lo que se puede agregar: tipo => tipo de contenido o taxonomía, y cómo se dice. */
	const TYPES = array(
		'page'     => array( 'post_type', 'page', 'la página' ),
		'post'     => array( 'post_type', 'post', 'la entrada' ),
		'product'  => array( 'post_type', 'product', 'el producto' ),
		'category' => array( 'taxonomy', 'category', 'la categoría' ),
		'link'     => array( 'custom', 'custom', 'el enlace' ),
	);

	public static function definition() {
		return array(
			'label'               => 'Menús del sitio',
			'description'         => 'Los menús de WordPress (los enlaces de arriba o del pie que arma el tema). action list (sólo lee): los menús con sus enlaces, en qué lugar del tema se ve cada uno y si la cabecera es del constructor. create (name y, si se pide, location), assign (menu en location), add (en menu: type page, post, product, category o link, con title tal como lo dijo la persona y url si es link; name si el texto debe ser otro; parent para ponerlo debajo de otro; position 1 = primero), rename (item y name; sin item renombra el menú), remove (item: sólo sale del menú, la página no se borra), move (item con position, parent o top_level), delete (borra el menú entero) y undo (change_id o el último). Todo va por nombre; si coincide con varios no cambia nada y dice cuáles: pregunta cuál. La persona confirma cada cambio en pantalla y se puede deshacer. Si la cabecera es del constructor y no usa un menú, díselo en llano y ofrece cambiarla en su diseño.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'menu'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre del menú (o del lugar donde se ve).' ),
					'location'  => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Lugar del tema (como lo da list).' ),
					'item'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Texto del elemento del menú.' ),
					'type'      => array( 'type' => 'string', 'enum' => array_keys( self::TYPES ) ),
					'title'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'url'       => array( 'type' => 'string', 'maxLength' => 500 ),
					'name'      => array( 'type' => 'string', 'maxLength' => 100 ),
					'parent'    => array( 'type' => 'string', 'maxLength' => 200 ),
					'position'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'top_level' => array( 'type' => 'boolean' ),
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
			return 'list' === $action ? false : self::forbidden( 'Tu usuario no puede cambiar los menús del sitio (eso lo puede hacer quien administra el sitio).' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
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
			$out['menus'][] = array( 'nombre' => (string) $menu->name, 'se_ve_en' => $where, 'elementos' => self::tree_out( $items, self::kids( $items ), 0 ) );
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

	private static function tree_out( array $items, array $kids, $parent, $depth = 0 ) {
		$out = array();
		foreach ( $kids[ $parent ] ?? array() as $id ) {
			$row = array( 'texto' => self::label( $items[ $id ] ), 'lleva_a' => self::target_words( $items[ $id ] ) );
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
		if ( 'create' === $action ) {
			return self::plan_create( $input );
		}
		$menu = self::find_menu( $input['menu'] ?? '' );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$plan = array( 'action' => $action, 'menu' => $menu );
		if ( 'assign' !== $action && count( self::items( (int) $menu->term_id ) ) > self::MAX_ITEMS ) {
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
		$type = (string) ( $input['type'] ?? '' );
		$url  = trim( (string) ( $input['url'] ?? '' ) );
		$type = '' === $type ? ( '' !== $url ? 'link' : 'page' ) : $type;
		if ( ! isset( self::TYPES[ $type ] ) ) {
			return self::error( 'type', 'Sólo puedo agregar una página, una entrada, un producto, una categoría o un enlace.' );
		}
		$title = self::clean( $input['title'] ?? '' );
		$name  = self::clean( $input['name'] ?? '', 100 );
		list( $kind, $object ) = self::TYPES[ $type ];
		$new = array( 'id' => -1, 'parent' => 0, 'order' => 0, 'type' => $kind, 'object' => $object, 'object_id' => 0, 'title' => '', 'label' => '', 'url' => '', 'description' => '', 'attr_title' => '', 'target' => '', 'classes' => '', 'xfn' => '' );
		if ( 'link' === $type ) {
			$text = '' !== $name ? $name : $title;
			if ( '' === $url || '' === $text ) {
				return self::error( 'missing_link', 'Para un enlace hacen falta la dirección y el texto que se verá.' );
			}
			$safe = function_exists( 'esc_url_raw' ) ? esc_url_raw( $url, array( 'http', 'https', 'mailto', 'tel' ) ) : $url;
			if ( '' === $safe || ! preg_match( '#^(https?://|mailto:|tel:|/|\#)#i', $safe ) ) {
				return self::error( 'bad_url', 'Esa dirección no es válida para un enlace.' );
			}
			$new['url']   = $safe;
			$new['title'] = $text;
			$new['label'] = $text;
		} else {
			$found = 'taxonomy' === $kind ? self::find_term( $title, $object ) : self::find_post( $title, $object );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$new['object_id'] = (int) $found[0];
			$new['label']     = '' !== $name ? $name : (string) $found[1];
			$new['title']     = '' !== $name && $name !== (string) $found[1] ? $name : '';
			foreach ( $plan['items'] as $have ) {
				if ( $have['object'] === $object && (int) $have['object_id'] === (int) $found[0] ) {
					return self::error( 'already', self::ucfirst( self::TYPES[ $type ][2] ) . ' «' . self::clip( $found[1] ) . '» ya está en el menú «' . self::clip( $plan['menu']->name ) . '» (como «' . self::clip( self::label( $have ) ) . '»).' );
				}
			}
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
		$plan['new_type']     = $type;
		$plan['new_target']   = 'link' === $type ? $new['url'] : (string) $found[1];
		$plan['parent']       = $parent;
		return $plan;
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
		$change = self::begin( $action, $mid, $before, array(), (string) $menu->name );
		if ( isset( $plan['rename_menu'] ) ) {
			$done = self::rename_menu( $menu, $plan['rename_menu'] );
			if ( is_wp_error( $done ) ) {
				self::drop( $change );
				return $done;
			}
			return self::finish( $change, $mid );
		}
		$desired = array();
		foreach ( self::flatten( $plan['kids'] ) as $id ) {
			$row           = $plan['items'][ $id ];
			$row['parent'] = self::parent_of( $id, $plan['items'], $plan['kids'] );
			$desired[]     = $row;
		}
		$synced = self::sync( $mid, $desired );
		$out    = self::finish( $change, $mid );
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
		return (int) $a['object_id'] === (int) $b['object_id'];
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
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió qué menú se ve en ' . self::location_words( $loc ) . ': no lo deshago para no borrar ese cambio.', 409 );
			}
			// El menú borrado se vuelve a crear igual; sólo ese lugar, que ya muestra otro menú, no se le devuelve.
			$blocked[ $loc ] = (int) $assigned[ $loc ];
		}
		if ( 'delete' === $action ) {
			if ( self::menu_named( (string) $entry['name'], 0 ) ) {
				return self::error( 'name_taken', 'Ya hay otro menú que se llama «' . self::clip( $entry['name'] ) . '»: no puedo volver a crear el que se borró con el mismo nombre.', 409 );
			}
			return array( 'menu' => null, 'blocked' => $blocked );
		}
		$menu = self::menu_by_id( (int) $entry['menu'] );
		if ( ! $menu ) {
			return self::error( 'gone', 'Ese menú ya no existe.', 409 );
		}
		if ( 'assign' !== $action && self::fingerprint( self::state( (int) $menu->term_id ) ) !== (string) $entry['after'] ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió el menú «' . self::clip( $menu->name ) . '»: no lo deshago para no borrar ese cambio.', 409 );
		}
		return array( 'menu' => $menu, 'blocked' => array() );
	}

	protected static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$action = (string) $entry['action'];
		$mid    = $plan['menu'] ? (int) $plan['menu']->term_id : 0;
		if ( 'create' === $action ) {
			self::restore_locations( $entry, 0, 0 );
			$done = wp_delete_nav_menu( $mid );
			return is_wp_error( $done ) || ! $done ? self::error( 'delete_failed', 'No pude borrar el menú que creé.', 500 ) : array( 'ok' => true, 'menu' => (string) $entry['name'], 'nota' => 'El menú que creé se borró.' );
		}
		if ( 'assign' === $action ) {
			self::restore_locations( $entry, 0, 0 );
			return array( 'ok' => true, 'menu' => (string) $entry['name'] );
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
		} elseif ( (string) $plan['menu']->name !== (string) $before['name'] ) {
			self::rename_menu( $plan['menu'], (string) $before['name'] );
		}
		$synced = self::sync( $mid, (array) $before['items'] );
		if ( 'delete' === $action ) {
			self::restore_locations( $entry, (int) $entry['menu'], $mid, array_keys( $plan['blocked'] ) );
			self::repoint_widgets( (int) $entry['menu'], $mid );
			if ( $plan['blocked'] ) {
				$out['nota'] = self::blocked_words( $plan['blocked'] );
			}
		}
		if ( is_wp_error( $synced ) ) {
			return $synced;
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
		if ( isset( $plan['rename_menu'] ) ) {
			return array( 'text' => 'Voy a cambiar el nombre del menú «' . self::clip( $menu->name ) . '» a «' . self::clip( $plan['rename_menu'] ) . '». Sus enlaces siguen iguales y se sigue viendo donde está hoy, también en la cabecera.', 'undo' => true );
		}
		$live = self::is_live( $menu ) ? ' Ese menú se ve en tu sitio: el cambio se verá enseguida.' : '';
		$of   = 'del menú «' . self::clip( $menu->name ) . '»';
		if ( 'add' === $action ) {
			$new  = $plan['new'];
			$what = 'link' === $plan['new_type'] ? 'un enlace a ' . self::clip( $plan['new_target'], 120 ) . ' con el texto «' . self::clip( $new['label'] ) . '»' : self::TYPES[ $plan['new_type'] ][2] . ' «' . self::clip( $plan['new_target'] ) . '»' . ( '' !== $new['title'] ? ' con el texto «' . self::clip( $new['title'] ) . '»' : '' );
			return array( 'text' => 'Voy a agregar al menú «' . self::clip( $menu->name ) . '» ' . $what . self::where_words( $plan, -1 ) . '.' . $live, 'undo' => true );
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
			case 'delete':
				$count = count( (array) $entry['before']['items'] );
				$where = array_map( array( __CLASS__, 'location_words' ), array_diff( array_keys( (array) $entry['locations'] ), array_keys( $plan['blocked'] ) ) );
				return array( 'text' => 'Voy a volver a crear ' . $named . ( $count ? ' con sus ' . self::count_words( $count ) . ' enlaces' : '' ) . ', como estaba antes de borrarlo' . ( $where ? ', y ponerlo otra vez en ' . self::join( $where ) : '' ) . '.' . ( $plan['blocked'] ? ' ' . self::blocked_words( $plan['blocked'] ) : '' ), 'undo' => false );
		}
		return array( 'text' => 'Voy a dejar ' . $named . ' como estaba antes de mi cambio.', 'undo' => false );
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
				'description' => (string) ( $item->description ?? '' ),
				'attr_title'  => (string) ( $item->attr_title ?? '' ),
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

	/** A dónde lleva, en llano: «la página «Contacto»», «la categoría «Noticias»» o la dirección. */
	private static function target_words( array $item ) {
		if ( 'custom' === $item['type'] ) {
			return (string) $item['url'];
		}
		foreach ( self::TYPES as $type ) {
			if ( $type[1] === $item['object'] ) {
				$name = 'taxonomy' === $type[0] ? self::term_name( (int) $item['object_id'] ) : get_the_title( (int) $item['object_id'] );
				return $type[2] . ' «' . trim( wp_strip_all_tags( (string) $name ) ) . '»';
			}
		}
		return (string) $item['url'];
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
		if ( ! function_exists( 'get_post_type_object' ) || ! get_post_type_object( $type ) ) {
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
		$word  = array( 'page' => 'ninguna página publicada', 'post' => 'ninguna entrada publicada', 'product' => 'ningún producto publicado' );
		$shown = array();
		foreach ( $found as $id => $name ) {
			$shown[ $id ] = '«' . self::clip( $name ) . '»';
		}
		$id = self::pick( $title, $found, $word[ $type ] ?? 'nada', $shown );
		return is_wp_error( $id ) ? $id : array( (int) $id, $found[ $id ] );
	}

	private static function find_term( $name, $taxonomy ) {
		if ( '' === $name ) {
			return self::error( 'missing_title', 'Falta el nombre de la categoría.' );
		}
		$found = array();
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $name, 'number' => 50 ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( is_object( $term ) ) {
				$found[ (int) $term->term_id ] = (string) $term->name;
			}
		}
		$id = self::pick( $name, $found, 'ninguna categoría' );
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
		return array( 'name' => $menu ? (string) $menu->name : '', 'slug' => $menu ? (string) $menu->slug : '', 'items' => $list, 'locations' => $locs );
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
