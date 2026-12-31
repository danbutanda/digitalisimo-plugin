<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dónde está puesta una plantilla, o desde dónde se abre una ventana emergente, y qué pasa ahí si se apaga o se manda a la
 * papelera (docs/ASSISTANT.md, «Plantillas, condiciones y ventanas emergentes»). Sólo lee.
 *
 * No todas las vías son iguales: el widget de plantilla, los acordeones, el panel lateral, las diapositivas y las ventanas
 * dejan de salir; los listados, el buscador, el carrito, Mi cuenta, el código corto y el widget de las barras laterales la
 * pintan por su número SIN mirar si está encendida, también desde la papelera. Decir «dejaría de salir» de ésas es falso.
 *
 * Busca en el diseño guardado de páginas y plantillas (también en lo que alguien tiene sin publicar), en el texto de las
 * entradas, en los menús y en las barras laterales. Qué ajuste lleva una plantilla lo dice el registro de referencias del
 * importador (`Digitalisimo\Elements\Import\Kits\References`), más los que el propio constructor traduce al importar.
 */
final class Digitalisimo_AI_Template_Uses {
	const REFERENCES = '\Digitalisimo\Elements\Import\Kits\References';
	/** Widgets que la pintan aunque esté apagada. */
	const STAYS = '/loop|search|(^|-)cart$|my-account|shortcode|^text-editor$|^html$|^wp-widget/';
	/** Ajustes que guardan el número de una plantilla y que el constructor traduce solo (el registro no los repite). */
	const KEYS  = '/^(?:digitalisimo_)?template_id$|^(?:popup_action_)?popup(?:_id)?$|_template_select$|^customize_dashboard_select$/';
	const ROWS  = 100;
	const TURNS = 30;

	/**
	 * @return array<int,array{post:int,where:string,stays:bool,pending:string}> `post`: la entrada (0 si no es una);
	 *         `where`: «» si la persona sabe cuál es por `post`, o en llano; `pending`: de quién es el autoguardado.
	 */
	public static function find( $id ) {
		$db = $GLOBALS['wpdb'] ?? null;
		$id = (int) $id;
		if ( $id < 1 || ! is_object( $db ) || ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'esc_like' ) ) {
			return array();
		}
		$out  = array();
		$like = function ( array $texts, $column ) use ( $db ) {
			return '(' . implode( ' OR ', array_map( function ( $text ) use ( $db, $column ) { return $db->prepare( "$column LIKE %s", '%' . $db->esc_like( $text ) . '%' ); }, $texts ) ) . ')'; // phpcs:ignore WordPress.DB
		};
		$rows = self::sweep( $db, 'p.ID', $db->prepare( "SELECT p.ID, p.post_type, p.post_parent, p.post_author, m.meta_value FROM {$db->postmeta} m INNER JOIN {$db->posts} p ON p.ID = m.post_id LEFT JOIN {$db->posts} u ON u.ID = p.post_parent WHERE m.meta_key = '_elementor_data' AND p.ID <> %d AND p.post_parent <> %d AND ((p.post_type <> 'revision' AND p.post_status IN ('publish','private','draft','future','pending')) OR (p.post_type = 'revision' AND p.post_name LIKE %s AND p.post_modified_gmt > u.post_modified_gmt AND u.post_status <> 'trash')) AND ", $id, $id, '%-autosave-v1' ) . $like( array( '"' . $id . '"', '_id":' . $id, '%22' . $id . '%22', 'popup%22%3A' . $id, 'elementor-template ', 'elementor-action' ), 'm.meta_value' ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $row ) {
			$how = self::in_tree( json_decode( (string) $row->meta_value, true ), $id );
			if ( null !== $how ) {
				$auto  = 'revision' === $row->post_type;
				$out[] = array( 'post' => $auto ? (int) $row->post_parent : (int) $row->ID, 'where' => '', 'stays' => $how, 'pending' => $auto ? self::person( (int) $row->post_author ) : '' );
			}
		}
		$rows = self::sweep( $db, 'ID', "SELECT ID, post_content FROM {$db->posts} WHERE post_type NOT IN ('revision','elementor_library') AND post_status IN ('publish','private','draft','future','pending') AND " . $like( array( '[elementor-template ', 'elementor-action' ), 'post_content' ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $row ) {
			// En lo hecho con el constructor el texto sale del diseño, que ya se miró.
			if ( 'builder' !== get_post_meta( (int) $row->ID, '_elementor_edit_mode', true ) && null !== ( $how = self::in_text( (string) $row->post_content, $id ) ) ) {
				$out[] = array( 'post' => (int) $row->ID, 'where' => '', 'stays' => $how, 'pending' => '' );
			}
		}
		$rows = (array) $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_menu_item_url' AND " . $like( array( 'elementor-action' ), 'meta_value' ) . ' LIMIT 1000' ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $row ) {
			if ( null !== self::in_text( (string) $row->meta_value, $id ) ) {
				$menus = function_exists( 'wp_get_object_terms' ) ? wp_get_object_terms( (int) $row->post_id, 'nav_menu', array( 'fields' => 'names' ) ) : array();
				$out[] = array( 'post' => 0, 'where' => is_array( $menus ) && $menus ? 'el menú «' . (string) reset( $menus ) . '»' : 'un menú', 'stays' => false, 'pending' => '' );
			}
		}
		foreach ( self::in_sidebars( $id ) as $how ) {
			$out[] = array( 'post' => 0, 'where' => 'una barra lateral o el pie del tema', 'stays' => $how, 'pending' => '' );
		}
		return self::once( $out );
	}

	/** Todas las filas de esa consulta, de cien en cien: en un sitio grande casi cualquier página lleva algún enlace de acción. */
	private static function sweep( $db, $column, $sql ) {
		$last = 0;
		for ( $turn = 0; $turn < self::TURNS; $turn++ ) {
			$rows = (array) $db->get_results( $sql . " AND $column > " . (int) $last . " ORDER BY $column LIMIT " . self::ROWS ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $row ) {
				$last = (int) $row->ID;
				yield $row;
			}
			if ( count( $rows ) < self::ROWS ) {
				return;
			}
		}
	}

	/** ¿Se usa ahí? null no; true la pinta aunque esté apagada; false deja de salir. */
	private static function in_tree( $tree, $id ) {
		$found = null;
		foreach ( is_array( $tree ) ? $tree : array() as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$type = (string) ( $el['widgetType'] ?? ( $el['elType'] ?? '' ) );
			$set  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			$here = self::in_settings( $set, $id, self::paths( $type ) ) ? (bool) preg_match( self::STAYS, $type ) : null;
			$text = self::in_text( $set, $id );
			$kids = self::in_tree( $el['elements'] ?? array(), $id );
			foreach ( array( $here, $text, $kids ) as $how ) {
				$found = null === $how ? $found : ( $found || $how );
			}
		}
		return $found;
	}

	/** Las rutas de los ajustes de ese tipo de pieza que llevan una plantilla, según el registro del importador. @return string[] */
	private static function paths( $type ) {
		static $known = array();
		if ( ! isset( $known[ $type ] ) ) {
			$known[ $type ] = array();
			if ( '' !== $type && class_exists( self::REFERENCES ) && is_callable( array( self::REFERENCES, 'matching' ) ) ) {
				try {
					foreach ( (array) call_user_func( array( self::REFERENCES, 'matching' ), 'element', $type ) as $ref ) {
						if ( 'template' === ( $ref['kind'] ?? '' ) ) {
							$known[ $type ][] = (string) $ref['path'];
						}
					}
				} catch ( \Throwable $e ) {
					$known[ $type ] = array();
				}
			}
		}
		return $known[ $type ];
	}

	private static function in_settings( array $set, $id, array $paths, $at = '' ) {
		foreach ( $set as $key => $value ) {
			$path = '' === $at ? (string) $key : $at . '.' . ( is_int( $key ) ? '*' : $key );
			if ( is_array( $value ) ) {
				if ( self::in_settings( $value, $id, $paths, $path ) ) {
					return true;
				}
			} elseif ( is_scalar( $value ) && (string) $id === (string) $value && ( preg_match( self::KEYS, (string) $key ) || in_array( $path, $paths, true ) || in_array( $path . '.*', $paths, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** En un texto (o en todos los de unos ajustes): el código corto, la etiqueta que abre una ventana o su enlace ya hecho. */
	private static function in_text( $value, $id ) {
		if ( is_array( $value ) ) {
			$found = null;
			foreach ( $value as $one ) {
				$how   = self::in_text( $one, $id );
				$found = null === $how ? $found : ( $found || $how );
			}
			return $found;
		}
		if ( ! is_string( $value ) || strlen( $value ) < 8 ) {
			return null;
		}
		if ( preg_match( '/\[elementor-template\b[^\]]*?\bid\s*=\s*["\'\\\\]*' . $id . '(?!\d)/', $value ) ) {
			return true;
		}
		$tag = Digitalisimo_AI_Widget_Schema::tag_parts( $value );
		if ( $tag && 'popup' === $tag['name'] && (int) ( $tag['settings']['popup'] ?? 0 ) === $id ) {
			return false;
		}
		// El enlace que el constructor deja escrito: #elementor-action:action=popup:open&settings=<base64>.
		if ( false !== strpos( $value, 'elementor-action' ) && preg_match_all( '/popup(?:%3A|:)(?:open|toggle)(?:%26|&(?:amp;)?|&#0?38;)settings(?:%3D|=)([A-Za-z0-9+\/=%]+)/i', $value, $m ) ) {
			foreach ( $m[1] as $code ) {
				$data = json_decode( (string) base64_decode( rawurldecode( rawurldecode( $code ) ) ), true );
				if ( is_array( $data ) && (int) ( $data['id'] ?? 0 ) === $id ) {
					return false;
				}
			}
		}
		return null;
	}

	/** En los widgets que están puestos en alguna barra lateral. @return bool[] */
	private static function in_sidebars( $id ) {
		$out  = array();
		$bars = function_exists( 'wp_get_sidebars_widgets' ) ? (array) wp_get_sidebars_widgets() : array();
		unset( $bars['wp_inactive_widgets'] );
		foreach ( $bars as $widgets ) {
			foreach ( is_array( $widgets ) ? $widgets : array() as $name ) {
				if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $name, $m ) ) {
					continue;
				}
				$one = ( (array) get_option( 'widget_' . $m[1], array() ) )[ (int) $m[2] ] ?? null;
				if ( is_array( $one ) && 'elementor-library' === $m[1] && (int) ( $one['template_id'] ?? 0 ) === $id ) {
					$out[] = true;
				} elseif ( is_array( $one ) && null !== ( $how = self::in_text( $one, $id ) ) ) {
					$out[] = $how;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function person( $user ) {
		$who = get_userdata( (int) $user );
		return $who && '' !== (string) $who->display_name ? Digitalisimo_AI_Users::hide_emails( (string) $who->display_name ) : 'otra persona';
	}

	private static function once( array $rows ) {
		$seen = array();
		return array_values( array_filter( $rows, function ( $row ) use ( &$seen ) {
			$key          = wp_json_encode( $row );
			$new          = ! isset( $seen[ $key ] );
			$seen[ $key ] = true;
			return $new;
		} ) );
	}
}
