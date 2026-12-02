<?php
/**
 * Dónde viven los complementos (los mismos datos del original, para que un sitio que lo usaba no pierda nada):
 * - en cada producto, la meta `_product_addons` (lista de campos) y `_product_addons_exclude_global` ('1': el producto no
 *   usa los grupos de toda la tienda);
 * - grupos para toda la tienda o por categoría: entradas `global_product_addon` con `_product_addons`, `_priority`
 *   (orden; el producto va en 10) y `_all_products` ('1') o las categorías del producto asignadas a la entrada.
 *
 * Cada cambio (crear, editar, borrar a la papelera, restaurar, asignar a un producto) deja su «antes» en
 * `digitalisimo_store_addons_changes` (los últimos 100) y se puede deshacer. Todo lo que escribe acepta simulación.
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Groups {
	const CPT         = 'global_product_addon';
	const META        = '_product_addons';
	const EXCLUDE     = '_product_addons_exclude_global';
	const CHANGES     = 'digitalisimo_store_addons_changes';
	const CHANGES_MAX = 100;
	const MAX_GROUPS  = 200;

	/** @var array Campos de producto ya calculados en esta petición. */
	private static $cache = array();

	/** @var array|null Grupos publicados de esta petición (la lista de la tienda no los vuelve a leer por producto). */
	private static $published = null;

	public static function reset() {
		self::$cache     = array();
		self::$published = null;
	}

	/** El tipo de entrada de los grupos (el mismo del original; no se ve en el menú). */
	public static function register() {
		if ( function_exists( 'post_type_exists' ) && post_type_exists( self::CPT ) ) {
			return;
		}
		register_post_type(
			self::CPT,
			array(
				'public'              => false,
				'show_ui'             => false,
				'capability_type'     => 'product',
				'map_meta_cap'        => true,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'hierarchical'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'show_in_nav_menus'   => false,
				'label'               => 'Grupos de complementos',
			)
		);
		register_taxonomy_for_object_type( 'product_cat', self::CPT );
	}

	/* ---------------------------------------------------------------- Lectura */

	/** Los campos de un producto tal como se guardaron (limpios). */
	public static function product_addons( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}
		return self::clean_list( $product->get_meta( self::META ), 'p' . $product_id );
	}

	/** ID fijo de un campo guardado sin ID: por su dueño, su lugar y su nombre. */
	private static function fallback_id( $owner, $position, $entry ) {
		$name = is_array( $entry ) && isset( $entry['name'] ) && is_scalar( $entry['name'] ) ? (string) $entry['name'] : '';
		return 1 + ( crc32( $owner . '|' . $position . '|' . $name ) % 2147483647 );
	}

	/**
	 * Lee una lista guardada sin perder nada: los campos que se entienden, limpios (sin recortar), y los que no.
	 *
	 * @param mixed  $raw   Lista guardada.
	 * @param string $owner Dueño (p<producto> o g<grupo>).
	 * @return array array( campos, no compatibles: array( position, name, reason ) )
	 */
	public static function read_list( $raw, $owner = '' ) {
		$ok  = array();
		$bad = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $position => $entry ) {
			list( $clean, $error ) = Fields::normalize( $entry, self::fallback_id( $owner, $position, $entry ), false );
			if ( $clean ) {
				$ok[] = $clean;
			} else {
				$bad[] = array( 'position' => $position, 'name' => is_array( $entry ) && isset( $entry['name'] ) && is_scalar( $entry['name'] ) ? (string) $entry['name'] : '', 'reason' => $error );
			}
		}
		return array( $ok, $bad );
	}

	private static function clean_list( $raw, $owner = '' ) {
		return self::read_list( $raw, $owner )[0];
	}

	/** Lo guardado que el módulo no entiende (se conserva tal cual y se marca «no compatible»). */
	public static function incompatible( $raw, $owner = '' ) {
		return self::read_list( $raw, $owner )[1];
	}

	/**
	 * Lo que se guarda: los campos nuevos sobre lo que ya estaba (cada campo y cada opción conservan sus claves
	 * desconocidas) y, al final, lo que el módulo no entiende, tal cual. Nunca se pierde lo que no se pudo leer.
	 *
	 * @param array  $clean  Campos limpios que quedan (de la pantalla o del MCP).
	 * @param mixed  $stored Lista guardada.
	 * @param string $owner  Dueño.
	 * @return array
	 */
	private static function merge_for_write( array $clean, $stored, $owner ) {
		$by_id = array();
		$keep  = array();
		foreach ( is_array( $stored ) ? array_values( $stored ) : array() as $position => $entry ) {
			list( $read ) = Fields::normalize( $entry, self::fallback_id( $owner, $position, $entry ), false );
			if ( $read ) {
				$by_id[ (string) $read['id'] ] = $entry;
			} else {
				$keep[] = $entry;
			}
		}
		$out = array();
		foreach ( $clean as $addon ) {
			$base   = isset( $by_id[ (string) $addon['id'] ] ) ? $by_id[ (string) $addon['id'] ] : array();
			$merged = array_merge( $base, $addon );
			if ( isset( $addon['options'], $base['options'] ) && is_array( $base['options'] ) ) {
				$old = array();
				foreach ( $base['options'] as $option ) {
					if ( is_array( $option ) && isset( $option['label'] ) && is_scalar( $option['label'] ) && ! isset( $old[ trim( wp_strip_all_tags( (string) $option['label'] ) ) ] ) ) {
						$old[ trim( wp_strip_all_tags( (string) $option['label'] ) ) ] = $option;
					}
				}
				foreach ( $addon['options'] as $i => $option ) {
					if ( isset( $old[ $option['label'] ] ) ) {
						$merged['options'][ $i ] = array_merge( $old[ $option['label'] ], $option );
					}
				}
			}
			$out[] = $merged;
		}
		return array_merge( $out, $keep );
	}

	/**
	 * Grupos publicados (también los de la papelera con $trash), en su orden.
	 *
	 * @return array id => array( id, name, priority, all_products, categories, addons, status )
	 */
	public static function groups( $trash = false ) {
		if ( ! $trash && null !== self::$published ) {
			return self::$published;
		}
		$ids = get_posts( array( 'post_type' => self::CPT, 'post_status' => $trash ? array( 'publish', 'trash' ) : 'publish', 'numberposts' => self::MAX_GROUPS, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true ) );
		$out = array();
		foreach ( (array) $ids as $id ) {
			$group = self::group( (int) $id );
			if ( $group ) {
				$out[ $group['id'] ] = $group;
			}
		}
		uasort( $out, static function ( $a, $b ) { return $a['priority'] === $b['priority'] ? $a['id'] - $b['id'] : $a['priority'] - $b['priority']; } );
		if ( ! $trash ) {
			self::$published = $out;
		}
		return $out;
	}

	/** Un grupo, o null. */
	public static function group( $id ) {
		$post = get_post( $id );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return null;
		}
		$terms = wp_get_object_terms( $post->ID, 'product_cat', array( 'fields' => 'ids' ) );
		return array(
			'id'           => (int) $post->ID,
			'name'         => (string) $post->post_title,
			'priority'     => (int) get_post_meta( $post->ID, '_priority', true ),
			'all_products' => '1' === (string) get_post_meta( $post->ID, '_all_products', true ),
			'categories'   => is_array( $terms ) ? array_map( 'intval', $terms ) : array(),
			'addons'       => self::clean_list( get_post_meta( $post->ID, self::META, true ), 'g' . $post->ID ),
			'incompatible' => self::incompatible( get_post_meta( $post->ID, self::META, true ), 'g' . $post->ID ),
			'status'       => (string) $post->post_status,
		);
	}

	/**
	 * Los campos que ve el cliente en la ficha de un producto, en orden y con su field_name (el del original, así los
	 * formularios en caché siguen sirviendo): los grupos con prioridad menor a 10, los del producto (y de su padre, si es
	 * una variación) y los de prioridad 10 o más.
	 *
	 * @param int $product_id Producto o variación.
	 * @return array
	 */
	public static function for_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( isset( self::$cache[ $product_id ] ) ) {
			return self::$cache[ $product_id ];
		}
		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return array();
		}
		if ( $product->get_parent_id() && method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) {
			return self::$cache[ $product_id ] = self::for_product( $product->get_parent_id() );
		}
		$raw            = array();
		$raw[10]['own'] = self::product_addons( $product_id );
		$prefix         = $product_id . '-';
		if ( '1' !== (string) $product->get_meta( self::EXCLUDE ) ) {
			$categories = array_map( 'intval', (array) $product->get_category_ids() );
			foreach ( self::groups() as $group ) {
				if ( ! $group['all_products'] && ! array_intersect( $group['categories'], $categories ) ) {
					continue;
				}
				$raw[ $group['priority'] ][ 'g' . $group['id'] ] = $group['addons'];
			}
		}
		ksort( $raw );
		$out     = array();
		$counter = 0;
		$seen    = array();
		foreach ( $raw as $groups ) {
			foreach ( $groups as $key => $addons ) {
				foreach ( $addons as $addon ) {
					// Dos grupos (o el producto y un grupo) pueden repetir un ID: el segundo recibe uno fijo propio, para que
					// el formulario, la Store API y el carrito nunca confundan uno con otro.
					if ( isset( $seen[ (string) $addon['id'] ] ) ) {
						$addon['id'] = 1 + ( crc32( $key . '|' . $addon['id'] ) % 2147483647 );
						while ( isset( $seen[ (string) $addon['id'] ] ) ) {
							$addon['id'] = 1 + ( crc32( $key . '|' . $addon['id'] ) % 2147483647 );
						}
					}
					$seen[ (string) $addon['id'] ] = true;
					// Los de un grupo se llaman por su ID (como el original); los del producto, numerados.
					$addon['field_name'] = 'own' === $key ? $prefix . $counter++ : $prefix . $addon['id'];
					$out[]               = $addon;
				}
			}
		}
		return self::$cache[ $product_id ] = $out;
	}

	/* ---------------------------------------------------------------- Escritura */

	/**
	 * Crea o cambia un grupo. En update se combina lo que llega con lo guardado.
	 *
	 * @param array    $data    name, priority, all_products, categories (IDs, nombres o claves), addons.
	 * @param int|null $id      Grupo que cambia (null: nuevo).
	 * @param bool     $dry_run Sólo validar.
	 * @return array|\WP_Error El grupo.
	 */
	public static function save_group( array $data, $id = null, $dry_run = false ) {
		$before = null;
		if ( null !== $id ) {
			$before = self::group( (int) $id );
			if ( ! $before || 'trash' === $before['status'] ) {
				return new \WP_Error( 'digitalisimo_store_addons_group_missing', 'No existe ese grupo de complementos.', array( 'status' => 404 ) );
			}
		} elseif ( count( self::groups() ) >= self::MAX_GROUPS ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_limit', 'Ya hay demasiados grupos de complementos: borra alguno antes.', array( 'status' => 400 ) );
		}
		$group  = $before ? $before : array( 'id' => 0, 'name' => '', 'priority' => 10, 'all_products' => false, 'categories' => array(), 'addons' => array(), 'status' => 'publish' );
		$stored = $before ? get_post_meta( $before['id'], self::META, true ) : array();
		$write  = $stored;
		if ( $before ) {
			$before['raw_addons'] = $stored;
		}
		if ( isset( $data['name'] ) ) {
			$group['name'] = trim( wp_strip_all_tags( (string) $data['name'] ) );
		}
		if ( '' === $group['name'] ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_name', 'El grupo necesita un nombre.', array( 'status' => 400 ) );
		}
		if ( isset( $data['priority'] ) ) {
			$group['priority'] = max( 0, min( 1000, (int) $data['priority'] ) );
		}
		if ( isset( $data['all_products'] ) ) {
			$group['all_products'] = (bool) $data['all_products'] && 'no' !== $data['all_products'];
		}
		if ( isset( $data['categories'] ) ) {
			$categories = self::categories( $data['categories'] );
			if ( is_wp_error( $categories ) ) {
				return $categories;
			}
			$group['categories'] = $categories;
		}
		if ( isset( $data['addons'] ) ) {
			list( $addons, $error ) = Fields::normalize_list( $data['addons'] );
			if ( null === $addons ) {
				return new \WP_Error( 'digitalisimo_store_addon_invalid', $error, array( 'status' => 400 ) );
			}
			$group['addons'] = $addons;
			$write           = self::merge_for_write( $addons, $stored, 'g' . $group['id'] );
		}
		if ( ! $group['all_products'] && ! $group['categories'] ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_scope', 'Elige a qué productos aplica: a todos o a una o más categorías.', array( 'status' => 400 ) );
		}
		if ( $dry_run ) {
			return $group;
		}
		$postarr = array( 'post_type' => self::CPT, 'post_status' => 'publish', 'post_title' => $group['name'] );
		if ( $group['id'] ) {
			$postarr['ID'] = $group['id'];
			$saved         = wp_update_post( $postarr, true );
		} else {
			$saved = wp_insert_post( $postarr, true );
		}
		if ( is_wp_error( $saved ) || ! $saved ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_save', 'No se pudo guardar el grupo.', array( 'status' => 500 ) );
		}
		$group['id'] = (int) $saved;
		self::write_group_meta( $group, $write );
		self::log_change( $before ? 'update' : 'create', 'group', $group['id'], $before );
		self::reset();
		return self::group( $group['id'] );
	}

	/**
	 * Guarda los datos de un grupo. La lista se guarda tal cual llega en $raw (lo guardado combinado con lo nuevo).
	 *
	 * @param array      $group Grupo.
	 * @param mixed|null $raw   Lista que se guarda (null: la limpia del grupo).
	 */
	private static function write_group_meta( array $group, $raw = null ) {
		update_post_meta( $group['id'], self::META, null !== $raw ? ( is_array( $raw ) ? $raw : array() ) : $group['addons'] );
		update_post_meta( $group['id'], '_priority', $group['priority'] );
		update_post_meta( $group['id'], '_all_products', $group['all_products'] ? '1' : '0' );
		wp_set_object_terms( $group['id'], $group['all_products'] ? array() : $group['categories'], 'product_cat' );
	}

	/**
	 * Categorías por ID, nombre o clave (nunca hace falta saber el ID).
	 *
	 * @return int[]|\WP_Error
	 */
	public static function categories( $list ) {
		$list = is_string( $list ) ? array_map( 'trim', explode( ',', $list ) ) : (array) $list;
		$out  = array();
		foreach ( $list as $item ) {
			if ( ! is_scalar( $item ) || '' === trim( (string) $item ) ) {
				continue;
			}
			$term = is_numeric( $item ) ? get_term( (int) $item, 'product_cat' ) : get_term_by( 'slug', sanitize_title( (string) $item ), 'product_cat' );
			if ( ( ! $term || is_wp_error( $term ) ) && ! is_numeric( $item ) ) {
				$term = get_term_by( 'name', (string) $item, 'product_cat' );
			}
			if ( ! $term || is_wp_error( $term ) ) {
				return new \WP_Error( 'digitalisimo_store_addons_category', sprintf( 'No existe la categoría «%s».', $item ), array( 'status' => 400 ) );
			}
			$out[] = (int) $term->term_id;
		}
		return array_values( array_unique( $out ) );
	}

	/** Manda un grupo a la papelera (se puede restaurar o deshacer). */
	public static function delete_group( $id, $dry_run = false ) {
		$group = self::group( (int) $id );
		if ( ! $group || 'trash' === $group['status'] ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_missing', 'No existe ese grupo de complementos.', array( 'status' => 404 ) );
		}
		if ( $dry_run ) {
			return $group;
		}
		wp_trash_post( $group['id'] );
		self::log_change( 'delete', 'group', $group['id'], $group + array( 'raw_addons' => get_post_meta( $group['id'], self::META, true ) ) );
		self::reset();
		return self::group( $group['id'] );
	}

	/** Saca un grupo de la papelera. */
	public static function restore_group( $id, $dry_run = false ) {
		$group = self::group( (int) $id );
		if ( ! $group || 'trash' !== $group['status'] ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_missing', 'Ese grupo no está en la papelera.', array( 'status' => 404 ) );
		}
		if ( $dry_run ) {
			return array_merge( $group, array( 'status' => 'publish' ) );
		}
		wp_untrash_post( $group['id'] );
		wp_update_post( array( 'ID' => $group['id'], 'post_status' => 'publish' ) );
		self::log_change( 'restore', 'group', $group['id'], $group + array( 'raw_addons' => get_post_meta( $group['id'], self::META, true ) ) );
		self::reset();
		return self::group( $group['id'] );
	}

	/**
	 * Cambia los complementos propios de un producto.
	 *
	 * @param int        $product_id     Producto (no variación).
	 * @param array|null $addons         Campos (null: no cambian).
	 * @param bool|null  $exclude_global No usar los grupos de toda la tienda (null: no cambia).
	 * @param bool       $dry_run        Sólo validar.
	 * @return array|\WP_Error array( product_id, addons, exclude_global )
	 */
	public static function set_product( $product_id, $addons, $exclude_global = null, $dry_run = false ) {
		$product = wc_get_product( (int) $product_id );
		if ( ! $product || ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) ) {
			return new \WP_Error( 'digitalisimo_store_addons_product', 'No existe ese producto (los complementos van en el producto, no en sus variaciones).', array( 'status' => 404 ) );
		}
		$stored  = $product->get_meta( self::META );
		$exclude = '1' === (string) $product->get_meta( self::EXCLUDE );
		$before  = array( 'raw' => $stored, 'exclude_global' => $exclude );
		$write   = $stored;
		$clean   = self::product_addons( $product->get_id() );
		if ( null !== $addons ) {
			list( $clean, $error ) = Fields::normalize_list( $addons );
			if ( null === $clean ) {
				return new \WP_Error( 'digitalisimo_store_addon_invalid', $error, array( 'status' => 400 ) );
			}
			$write = self::merge_for_write( $clean, $stored, 'p' . $product->get_id() );
		}
		$after_exclude = null !== $exclude_global ? (bool) $exclude_global : $exclude;
		$result        = array( 'product_id' => (int) $product->get_id(), 'addons' => $clean, 'exclude_global' => $after_exclude, 'incompatible' => self::incompatible( $write, 'p' . $product->get_id() ) );
		if ( $dry_run || ( $write === $stored && $after_exclude === $exclude ) ) {
			return $result;
		}
		self::write_product( $product, array( 'raw' => $write, 'exclude_global' => $after_exclude ) );
		self::log_change( 'assign', 'product', (int) $product->get_id(), $before );
		self::reset();
		return $result;
	}

	/**
	 * Guarda los complementos de un producto tal cual (lo combinado o, al deshacer, lo que había).
	 *
	 * @param \WC_Product $product Producto.
	 * @param array       $state   raw (lista guardada; las entradas viejas del registro traen addons) y exclude_global.
	 */
	private static function write_product( $product, array $state ) {
		$raw = array_key_exists( 'raw', $state ) ? $state['raw'] : ( isset( $state['addons'] ) ? $state['addons'] : array() );
		if ( is_array( $raw ) ? $raw : ( '' !== (string) $raw ) ) {
			$product->update_meta_data( self::META, $raw );
		} else {
			$product->delete_meta_data( self::META );
		}
		if ( $state['exclude_global'] ) {
			$product->update_meta_data( self::EXCLUDE, '1' );
		} else {
			$product->delete_meta_data( self::EXCLUDE );
		}
		$product->save();
	}

	/* ---------------------------------------------------------------- Cambios y deshacer */

	private static function log_change( $action, $kind, $id, $before ) {
		$changes = get_option( self::CHANGES, array() );
		$changes = is_array( $changes ) ? $changes : array();
		array_unshift(
			$changes,
			array(
				'id'     => 'c' . strtolower( substr( bin2hex( random_bytes( 6 ) ), 0, 10 ) ),
				'time'   => time(),
				'user'   => (int) get_current_user_id(),
				'action' => $action,
				'kind'   => $kind,
				'object' => (int) $id,
				'before' => $before,
			)
		);
		update_option( self::CHANGES, array_slice( $changes, 0, self::CHANGES_MAX ), false );
	}

	/** Los últimos cambios (sin el «antes»). */
	public static function changes() {
		$out = array();
		foreach ( (array) get_option( self::CHANGES, array() ) as $change ) {
			if ( is_array( $change ) && isset( $change['id'] ) ) {
				$out[] = array( 'change_id' => $change['id'], 'time' => gmdate( 'Y-m-d\TH:i:s\Z', (int) $change['time'] ), 'user' => (int) $change['user'], 'action' => $change['action'], 'kind' => $change['kind'], 'object' => (int) $change['object'], 'undone' => ! empty( $change['undone'] ) );
			}
		}
		return $out;
	}

	/**
	 * Deshace un cambio: deja el grupo o el producto como estaba antes (un grupo creado se manda a la papelera).
	 *
	 * @param string $change_id Cambio.
	 * @return array|\WP_Error
	 */
	public static function undo( $change_id, $dry_run = false ) {
		$changes = (array) get_option( self::CHANGES, array() );
		foreach ( $changes as $i => $change ) {
			if ( ! is_array( $change ) || ! isset( $change['id'] ) || $change['id'] !== $change_id ) {
				continue;
			}
			if ( ! empty( $change['undone'] ) ) {
				return new \WP_Error( 'digitalisimo_store_addons_undone', 'Ese cambio ya se deshizo.', array( 'status' => 409 ) );
			}
			if ( $dry_run ) {
				return array( 'ok' => true, 'dry_run' => true, 'would_undo' => $change_id, 'kind' => $change['kind'], 'object' => (int) $change['object'], 'action' => $change['action'] );
			}
			if ( 'product' === $change['kind'] ) {
				$product = wc_get_product( (int) $change['object'] );
				if ( ! $product ) {
					return new \WP_Error( 'digitalisimo_store_addons_product', 'Ese producto ya no existe.', array( 'status' => 404 ) );
				}
				self::write_product( $product, (array) $change['before'] );
			} elseif ( 'create' === $change['action'] ) {
				wp_trash_post( (int) $change['object'] );
			} else {
				$before = (array) $change['before'];
				if ( ! get_post( (int) $change['object'] ) ) {
					return new \WP_Error( 'digitalisimo_store_addons_group_missing', 'Ese grupo ya no existe.', array( 'status' => 404 ) );
				}
				if ( 'trash' === get_post_status( (int) $change['object'] ) ) {
					wp_untrash_post( (int) $change['object'] );
				}
				wp_update_post( array( 'ID' => (int) $change['object'], 'post_title' => $before['name'], 'post_status' => 'restore' === $change['action'] ? 'trash' : 'publish' ) );
				self::write_group_meta( $before, array_key_exists( 'raw_addons', $before ) ? $before['raw_addons'] : null );
			}
			$changes[ $i ]['undone'] = time();
			update_option( self::CHANGES, $changes, false );
			self::reset();
			return array( 'ok' => true, 'undone' => $change_id, 'kind' => $change['kind'], 'object' => (int) $change['object'] );
		}
		return new \WP_Error( 'digitalisimo_store_addons_change_missing', 'No existe ese cambio.', array( 'status' => 404 ) );
	}
}
