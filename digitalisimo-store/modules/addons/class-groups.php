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

	/**
	 * Limpia una lista guardada. Un campo sin ID (datos viejos del original) recibe uno fijo por su dueño y su lugar.
	 *
	 * @param mixed  $raw   Lista.
	 * @param string $owner Dueño (p<producto> o g<grupo>).
	 */
	private static function clean_list( $raw, $owner = '' ) {
		$out = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $position => $addon ) {
			list( $clean ) = Fields::normalize( $addon, 1 + ( crc32( $owner . '|' . $position . '|' . ( is_array( $addon ) && isset( $addon['name'] ) && is_scalar( $addon['name'] ) ? $addon['name'] : '' ) ) % 2147483647 ) );
			if ( $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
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
				foreach ( $group['addons'] as &$addon ) {
					$addon['field_name'] = $prefix . $addon['id'];
				}
				unset( $addon );
				$raw[ $group['priority'] ][ 'g' . $group['id'] ] = $group['addons'];
			}
		}
		ksort( $raw );
		$out     = array();
		$counter = 0;
		foreach ( $raw as $groups ) {
			foreach ( $groups as $addons ) {
				foreach ( $addons as $addon ) {
					if ( empty( $addon['field_name'] ) ) {
						$addon['field_name'] = $prefix . $counter;
						$counter++;
					}
					$out[] = $addon;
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
		$group = $before ? $before : array( 'id' => 0, 'name' => '', 'priority' => 10, 'all_products' => false, 'categories' => array(), 'addons' => array(), 'status' => 'publish' );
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
		self::write_group_meta( $group );
		self::log_change( $before ? 'update' : 'create', 'group', $group['id'], $before );
		self::reset();
		return self::group( $group['id'] );
	}

	private static function write_group_meta( array $group ) {
		update_post_meta( $group['id'], self::META, $group['addons'] );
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
		self::log_change( 'delete', 'group', $group['id'], $group );
		self::reset();
		return self::group( $group['id'] );
	}

	/** Saca un grupo de la papelera. */
	public static function restore_group( $id ) {
		$group = self::group( (int) $id );
		if ( ! $group || 'trash' !== $group['status'] ) {
			return new \WP_Error( 'digitalisimo_store_addons_group_missing', 'Ese grupo no está en la papelera.', array( 'status' => 404 ) );
		}
		wp_untrash_post( $group['id'] );
		wp_update_post( array( 'ID' => $group['id'], 'post_status' => 'publish' ) );
		self::log_change( 'restore', 'group', $group['id'], $group );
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
		$before = array( 'addons' => self::product_addons( $product->get_id() ), 'exclude_global' => '1' === (string) $product->get_meta( self::EXCLUDE ) );
		$after  = $before;
		if ( null !== $addons ) {
			list( $clean, $error ) = Fields::normalize_list( $addons );
			if ( null === $clean ) {
				return new \WP_Error( 'digitalisimo_store_addon_invalid', $error, array( 'status' => 400 ) );
			}
			$after['addons'] = $clean;
		}
		if ( null !== $exclude_global ) {
			$after['exclude_global'] = (bool) $exclude_global;
		}
		$result = array( 'product_id' => (int) $product->get_id(), 'addons' => $after['addons'], 'exclude_global' => $after['exclude_global'] );
		if ( $dry_run || $after === $before ) {
			return $result;
		}
		self::write_product( $product, $after );
		self::log_change( 'assign', 'product', (int) $product->get_id(), $before );
		self::reset();
		return $result;
	}

	private static function write_product( $product, array $state ) {
		if ( $state['addons'] ) {
			$product->update_meta_data( self::META, $state['addons'] );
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
	public static function undo( $change_id ) {
		$changes = (array) get_option( self::CHANGES, array() );
		foreach ( $changes as $i => $change ) {
			if ( ! is_array( $change ) || ! isset( $change['id'] ) || $change['id'] !== $change_id ) {
				continue;
			}
			if ( ! empty( $change['undone'] ) ) {
				return new \WP_Error( 'digitalisimo_store_addons_undone', 'Ese cambio ya se deshizo.', array( 'status' => 409 ) );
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
				self::write_group_meta( $before );
			}
			$changes[ $i ]['undone'] = time();
			update_option( self::CHANGES, $changes, false );
			self::reset();
			return array( 'ok' => true, 'undone' => $change_id, 'kind' => $change['kind'], 'object' => (int) $change['object'] );
		}
		return new \WP_Error( 'digitalisimo_store_addons_change_missing', 'No existe ese cambio.', array( 'status' => 404 ) );
	}
}
