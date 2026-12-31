<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-design-uses.php';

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

	/**
	 * Los lugares los recorre la única cuenta de usos (Digitalisimo_AI_Design_Uses::each()); aquí se dice qué pasa en cada uno.
	 *
	 * @return array<int,array{post:int,where:string,stays:bool,pending:string}> `post`: la entrada (0 si no es una);
	 *         `where`: «» si la persona sabe cuál es por `post`, o en llano; `pending`: de quién es el autoguardado.
	 */
	public static function find( $id ) {
		$id  = (int) $id;
		$out = array();
		if ( $id < 1 ) {
			return $out;
		}
		$capped = Digitalisimo_AI_Design_Uses::each( array( 'kind' => 'template', 'id' => $id ), function ( $post, $text, $who, $by ) use ( $id, &$out ) {
			// Lo que la plantilla lleva adentro no es usarla; y en lo hecho con el constructor el texto de la entrada sale del diseño.
			if ( $post && ( (int) $post->ID === $id || ( '' === $by && self::is_copy( $post, $text ) ) ) ) {
				return;
			}
			$out[] = array( 'post' => '' === $by ? (int) $post->ID : 0, 'where' => $by, 'stays' => (bool) self::how( $text, $id ), 'pending' => $who ? self::person( $who ) : '' );
		} );
		if ( $capped ) {
			$out[] = array( 'post' => 0, 'where' => 'quizá otras páginas (son muchas y dejé de buscar)', 'stays' => false, 'pending' => '' );
		}
		return self::once( $out );
	}

	/** Lo que aparta candidatos en la base. @return string[] */
	public static function likes( $id ) {
		return array( '"' . $id . '"', '_id":' . $id, '%22' . $id . '%22', 'popup%22%3A' . $id, 'elementor-template ', 'elementor-action' );
	}

	private static function is_copy( $post, $text ) {
		return ! preg_match( '/^\s*(?:[\[{]"|\[\]|\[\{|a:\d+:)/', $text ) && 'builder' === get_post_meta( (int) $post->ID, '_elementor_edit_mode', true );
	}

	/** ¿La lleva ese dato guardado (un diseño, unos ajustes, un widget o un texto)? null no; true la pinta aunque esté apagada; false deja de salir. */
	public static function how( $raw, $id ) {
		$raw  = (string) $raw;
		$data = preg_match( '/^a:\d+:\{/', $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : json_decode( $raw, true ); // phpcs:ignore WordPress.PHP
		if ( ! is_array( $data ) ) {
			return self::in_text( $raw, $id );
		}
		if ( 'elementor-library' === ( $data['widget'] ?? '' ) && (int) ( $data['template_id'] ?? 0 ) === $id ) {
			return true;
		}
		return isset( $data[0]['elType'] ) ? self::in_tree( $data, $id ) : self::in_text( $data, $id );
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
