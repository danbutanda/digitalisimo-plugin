<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dónde se ve cada plantilla del constructor (docs/ASSISTANT.md, «Plantillas, condiciones y ventanas emergentes»): las
 * condiciones que este sitio tiene registradas, si una lista de ellas vale para un tipo de plantilla, cómo se dicen en
 * llano y, cuando varias plantillas del mismo lugar coinciden, cuál gana. Sólo lee.
 *
 * Una condición es el texto que guarda el constructor: `include|exclude/<nombre>[/<subnombre>[/<id>]]`.
 *
 * Quién gana (winner()) repite la regla de `Conditions_Manager::get_location_templates()`: el número más bajo, y a igual
 * número la que va primero en su registro, que se rehace por fecha, de la más nueva a la más vieja; encima, la prioridad
 * manual de DIGITALÍSIMO (`Digitalisimo\Elements\Design\Theme_Builder\Priority`). Se calcula por «lugares» (los que
 * nombra alguna condición, todo el sitio y la portada), no página por página.
 */
final class Digitalisimo_AI_Template_Places {
	const META     = '_elementor_conditions';
	const MODULE   = '\ElementorPro\Modules\ThemeBuilder\Module';
	const PRIORITY = 'digitalisimo_elements_tb_priority';
	const MAX      = 40;
	/** La portada, como un lugar más. */
	const FRONT    = 'include/singular/front_page';

	/** @var string La última razón por la que una condición no vale. */
	private static $why = '';

	private static function manager() {
		$module = class_exists( self::MODULE ) ? call_user_func( array( self::MODULE, 'instance' ) ) : null;
		return is_object( $module ) ? $module->get_conditions_manager() : null;
	}

	public static function condition( $name ) {
		$manager = self::manager();
		$one     = $manager && '' !== (string) $name ? $manager->get_condition( (string) $name ) : null;
		return is_object( $one ) ? $one : null;
	}

	/** @return array{type:string,name:string,sub_name:string,sub_id:string} */
	public static function parse( $text ) {
		list( $type, $name, $sub_name, $sub_id ) = array_pad( explode( '/', (string) $text, 4 ), 4, '' );
		return compact( 'type', 'name', 'sub_name', 'sub_id' );
	}

	/** Lo que se guardó como condiciones, sólo textos. @return string[] */
	public static function clean( $raw ) {
		return array_values( array_filter( is_array( $raw ) ? $raw : array(), function ( $one ) { return is_string( $one ) && '' !== trim( $one ); } ) );
	}

	/* ------------------------------------------------------------------ */
	/* Las condiciones que hay.                                             */
	/* ------------------------------------------------------------------ */

	/** Las de adentro de una condición, con las de adentro de ésas. @return string[] */
	private static function below( $name, $depth = 0 ) {
		$one = self::condition( $name );
		$out = array();
		foreach ( $one && $depth < 4 ? (array) $one->get_sub_conditions() : array() as $key => $value ) {
			$kid   = (string) ( is_string( $value ) ? $value : $key );
			$out[] = $kid;
			$out   = array_merge( $out, self::below( $kid, $depth + 1 ) );
		}
		return array_values( array_unique( $out ) );
	}

	/** Los nombres con que puede empezar una condición de un tipo de plantilla cuya raíz es ésa: ella y las que agrupa. */
	private static function tops( $root ) {
		$tops = array( (string) $root );
		$one  = 'general' === $root ? self::condition( $root ) : null;
		foreach ( $one ? (array) $one->get_sub_conditions() : array() as $key => $value ) {
			$tops[] = (string) ( is_string( $value ) ? $value : $key );
		}
		return array_values( array_filter( $tops, array( __CLASS__, 'condition' ) ) );
	}

	/** Lo que se elige en una condición: `post` (con sus tipos), `tax` (con su taxonomía) o `author`; null si nada. */
	public static function item( $name ) {
		$one = self::condition( $name );
		if ( ! $one || ! method_exists( $one, 'get_controls' ) ) {
			return null;
		}
		foreach ( (array) $one->get_controls() as $control ) {
			$auto = is_array( $control ) ? ( $control['autocomplete'] ?? null ) : null;
			if ( ! is_array( $auto ) ) {
				continue;
			}
			$object = (string) ( $auto['object'] ?? '' );
			$query  = (array) ( $auto['query'] ?? array() );
			if ( 'post' === $object ) {
				return array( 'post', array_values( array_map( 'strval', (array) ( $query['post_type'] ?? array() ) ) ) );
			}
			if ( 'tax' === $object ) {
				return array( 'tax', (string) ( is_array( $query['taxonomy'] ?? '' ) ? reset( $query['taxonomy'] ) : $query['taxonomy'] ) );
			}
			if ( 'author' === $object ) {
				return array( 'author', '' );
			}
		}
		return null;
	}

	/** ¿Sin elegir nada nunca se cumple? (por autor, en subcategorías de…) */
	private static function needs_item( $name ) {
		return (bool) preg_match( '/(^|_)by_author$|^in_.+_children$/', (string) $name );
	}

	/** El catálogo para una raíz: filas `condicion`, `donde` y, si lleva, `admite`. */
	public static function catalog( $root ) {
		$out = array();
		foreach ( self::tops( $root ) as $top ) {
			$out[] = array( 'condicion' => $top, 'donde' => self::words( 'include/' . $top ) );
			if ( 'general' === $top ) {
				continue;
			}
			foreach ( self::below( $top ) as $sub ) {
				$item = self::item( $sub );
				$row  = array( 'condicion' => $top . '/' . $sub, 'donde' => self::words( 'include/' . $top . '/' . $sub ) );
				if ( $item ) {
					$what          = array( 'post' => 'un contenido', 'tax' => 'una categoría o etiqueta', 'author' => 'una persona' );
					$row['admite'] = '/' . ( self::needs_item( $sub ) ? '(obligatorio) ' : '' ) . 'nombre o número de ' . $what[ $item[0] ];
				}
				$out[] = $row;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Comprobar una lista.                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Una lista de condiciones pedida, comprobada y como se guarda.
	 *
	 * @param mixed  $raw  Textos; lo último puede ser el nombre en vez del número.
	 * @param string $root La raíz del tipo de plantilla (`condition_type`).
	 * @return string[]|string La lista, o el error en llano.
	 */
	public static function check( $raw, $root ) {
		if ( ! is_array( $raw ) || ( $raw && array_keys( $raw ) !== range( 0, count( $raw ) - 1 ) ) ) {
			return 'conditions va como una lista de textos, por ejemplo ["include/general", "exclude/singular/page/Contacto"]. Una lista vacía es «en ningún lado».';
		}
		if ( count( $raw ) > self::MAX ) {
			return 'Son demasiadas condiciones (máximo ' . self::MAX . ').';
		}
		$out = array();
		foreach ( $raw as $text ) {
			if ( ! is_string( $text ) || '' === trim( $text, "/ \t\n" ) ) {
				return 'Cada condición va como un texto, por ejemplo "include/singular/post". No vale una vacía.';
			}
			$one = self::one( trim( $text, "/ \t\n" ), $root );
			if ( null === $one ) {
				return self::$why;
			}
			$out[] = $one;
		}
		$out = array_values( array_unique( $out ) );
		if ( $out && ! preg_grep( '#^include/#', $out ) ) {
			return 'Sólo dijiste dónde NO se ve: hace falta al menos un include, por ejemplo "include/general" (todo el sitio).';
		}
		foreach ( $out as $one ) {
			if ( 0 === strpos( $one, 'exclude/' ) && in_array( 'include/' . substr( $one, 8 ), $out, true ) ) {
				return 'Pides que se vea y que no se vea en lo mismo (' . self::words( $one ) . '). Deja sólo una.';
			}
		}
		return $out;
	}

	private static function one( $text, $root ) {
		$see = ' Pide list con what conditions y ese type para ver las que hay.';
		$c   = self::parse( $text );
		if ( ! in_array( $c['type'], array( 'include', 'exclude' ), true ) ) {
			self::$why = '«' . self::clip( $text ) . '»: una condición empieza con include (se ve) o exclude (no se ve), por ejemplo "include/singular/post".';
			return null;
		}
		$tops = self::tops( $root );
		if ( ! in_array( $c['name'], $tops, true ) ) {
			// «include/front_page» o «include/category/Noticias»: le falta el grupo donde vive.
			$name = $c['name'];
			$home = array_values( array_filter( $tops, function ( $top ) use ( $name ) { return 'general' !== $top && in_array( $name, self::below( $top ), true ); } ) );
			if ( ! $home ) {
				self::$why = '«' . self::clip( $text ) . '» no vale para este tipo de plantilla: puede empezar con ' . implode( ', ', array_map( function ( $top ) { return 'include/' . $top; }, $tops ) ) . '.' . $see;
				return null;
			}
			$rest = explode( '/', $text, 3 )[2] ?? '';
			$c    = array( 'type' => $c['type'], 'name' => $home[0], 'sub_name' => $name, 'sub_id' => $rest );
			// «include/product_archive/product_cat/5» o «include/product/product/36»: lo segundo es la condición de verdad.
			list( $next, $more ) = array_pad( explode( '/', $rest, 2 ), 2, '' );
			if ( '' !== $next && in_array( $next, self::below( $home[0] ), true ) ) {
				$c['sub_name'] = $next;
				$c['sub_id']   = $more;
			}
		}
		if ( 'general' === $c['name'] && '' !== $c['sub_name'] ) {
			self::$why = '«' . self::clip( $text ) . '»: general es todo el sitio y no lleva nada después.' . $see;
			return null;
		}
		if ( '' !== $c['sub_name'] && ! in_array( $c['sub_name'], self::below( $c['name'] ), true ) ) {
			self::$why = '«' . self::clip( $text ) . '»: dentro de ' . $c['name'] . ' no hay «' . self::clip( $c['sub_name'] ) . '» en este sitio.' . $see;
			return null;
		}
		if ( '' === $c['sub_name'] ) {
			return $c['type'] . '/' . $c['name'];
		}
		if ( 'front_page' === $c['sub_name'] && '' === $c['sub_id'] ) {
			return self::listing( $c, self::front(), 'La portada de este sitio', $tops );
		}
		$item = self::item( $c['sub_name'] );
		if ( '' === $c['sub_id'] ) {
			if ( self::needs_item( $c['sub_name'] ) ) {
				self::$why = '«' . self::clip( $text ) . '»: falta de cuál. Agrega al final su nombre o su número.';
				return null;
			}
			return $c['type'] . '/' . $c['name'] . '/' . $c['sub_name'];
		}
		if ( ! $item ) {
			self::$why = '«' . self::clip( $text ) . '»: ahí no se elige nada, así que «' . self::clip( $c['sub_id'] ) . '» sobra.';
			return null;
		}
		$id = self::find( $item, $c['sub_id'] );
		if ( $id && 'page' === $c['sub_name'] && '' !== self::special( $id ) ) {
			return self::listing( $c, self::special( $id ), 'La página «' . self::clip( self::name_of( 'post', array(), $id ) ) . '»', $tops );
		}
		return $id ? $c['type'] . '/' . $c['name'] . '/' . $c['sub_name'] . '/' . $id : null;
	}

	/** Una página que en realidad es un listado, donde ninguna condición de «página» se cumple: `shop`, `blog` o ''. */
	private static function special( $id ) {
		if ( function_exists( 'wc_get_page_id' ) && (int) wc_get_page_id( 'shop' ) === (int) $id ) {
			return 'shop';
		}
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === (int) $id ? 'blog' : '';
	}

	/** Qué es la portada: '' una página normal, `blog` las últimas entradas, `shop` la tienda. */
	private static function front() {
		$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		return $id ? self::special( $id ) : 'blog';
	}

	/** Dónde se cumple de verdad cada uno. */
	const LISTINGS = array( 'shop' => 'woocommerce/shop_page', 'blog' => 'archive/post_archive' );

	/** La condición que sí se cumple en ese lugar; si este tipo de plantilla no puede ir ahí, null y por qué. */
	private static function listing( array $c, $what, $name, array $tops ) {
		if ( '' === $what ) {
			return $c['type'] . '/' . $c['name'] . '/' . $c['sub_name'];
		}
		list( $top, $sub ) = explode( '/', self::LISTINGS[ $what ] );
		foreach ( $tops as $one ) {
			// En una plantilla de la tienda la raíz es «product_archive», que también la contiene.
			if ( 'general' !== $one && in_array( $sub, self::below( $one ), true ) && ( $one === $top || ! in_array( $top, $tops, true ) ) ) {
				return $c['type'] . '/' . $one . '/' . $sub;
			}
		}
		self::$why = $name . ' es ' . ( 'shop' === $what ? 'el listado de tus productos' : 'el listado de tus entradas' ) . ', no una página como las demás: ahí este tipo de plantilla no se ve. Usa una de tipo ' . ( 'shop' === $what ? 'product-archive' : 'archive' ) . '.';
		return null;
	}

	/** El número de lo que se nombra en una condición, comprobado; 0 y la razón en $why si no se sabe cuál es. */
	private static function find( array $item, $text ) {
		$text = trim( (string) $text );
		list( $kind, $arg ) = $item;
		if ( ctype_digit( $text ) ) {
			if ( '' !== self::name_of( $kind, $arg, (int) $text ) ) {
				return (int) $text;
			}
			self::$why = 'No encontré ' . self::noun( $kind, $arg ) . ' con el número ' . $text . '.';
			return 0;
		}
		$found = array();
		if ( 'post' === $kind ) {
			foreach ( (array) get_posts( array( 'post_type' => $arg ? $arg : 'any', 'post_status' => array( 'publish', 'private', 'draft', 'future', 'pending' ), 'posts_per_page' => 20, 'title' => $text, 'no_found_rows' => true, 'suppress_filters' => true ) ) as $post ) {
				if ( Digitalisimo_AI_Change_Tool::norm( $post->post_title ) === Digitalisimo_AI_Change_Tool::norm( $text ) ) {
					$found[ (int) $post->ID ] = (string) $post->post_title;
				}
			}
		} elseif ( 'tax' === $kind ) {
			$terms = get_terms( array( 'taxonomy' => $arg, 'name' => $text, 'hide_empty' => false, 'number' => 20 ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$found[ (int) $term->term_id ] = (string) $term->name;
			}
		} else {
			foreach ( (array) get_users( array( 'number' => 200, 'capability' => 'edit_posts', 'fields' => array( 'ID', 'display_name', 'user_login' ) ) ) as $user ) {
				if ( in_array( Digitalisimo_AI_Change_Tool::norm( $text ), array( Digitalisimo_AI_Change_Tool::norm( $user->display_name ), Digitalisimo_AI_Change_Tool::norm( $user->user_login ) ), true ) ) {
					$found[ (int) $user->ID ] = (string) $user->display_name;
				}
			}
		}
		if ( 1 === count( $found ) ) {
			return (int) key( $found );
		}
		self::$why = $found ? 'Hay ' . count( $found ) . ' que se llaman «' . self::clip( $text ) . '» (números ' . implode( ', ', array_keys( $found ) ) . '): di cuál con su número.' : 'No encontré ' . self::noun( $kind, $arg ) . ' que se llame exactamente «' . self::clip( $text ) . '».';
		return 0;
	}

	/** Cómo se llama lo elegido, o '' si no existe. */
	private static function name_of( $kind, $arg, $id ) {
		if ( 'post' === $kind ) {
			$post = get_post( (int) $id );
			if ( ! $post || 'trash' === $post->post_status || ( $arg && ! in_array( (string) $post->post_type, $arg, true ) ) ) {
				return '';
			}
			$title = trim( wp_strip_all_tags( (string) $post->post_title ) );
			return '' !== $title ? $title : '(sin título)';
		}
		if ( 'tax' === $kind ) {
			$term = get_term( (int) $id, $arg );
			return is_object( $term ) && ! is_wp_error( $term ) ? (string) $term->name : '';
		}
		$user = get_userdata( (int) $id );
		// Nunca un correo: esto va también a la huella de la tarjeta, que no puede depender de quién la lee.
		return $user ? ( class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( (string) $user->display_name ) : (string) $user->display_name ) : '';
	}

	private static function noun( $kind, $arg ) {
		return 'post' === $kind ? ( array( 'page' ) === $arg ? 'ninguna página' : ( array( 'post' ) === $arg ? 'ninguna entrada' : 'ningún contenido' ) ) : ( 'tax' === $kind ? 'nada en ' . self::tax_word( $arg, true ) : 'a nadie' );
	}

	/* ------------------------------------------------------------------ */
	/* En llano.                                                            */
	/* ------------------------------------------------------------------ */

	private static function tax_word( $tax, $many = false ) {
		$known = array( 'category' => array( 'la categoría', 'categorías' ), 'product_cat' => array( 'la categoría de productos', 'categorías de productos' ), 'post_tag' => array( 'la etiqueta', 'etiquetas' ), 'product_tag' => array( 'la etiqueta de productos', 'etiquetas de productos' ) );
		if ( isset( $known[ $tax ] ) ) {
			return $known[ $tax ][ $many ? 1 : 0 ];
		}
		$one = function_exists( 'get_taxonomy' ) ? get_taxonomy( $tax ) : null;
		return '«' . self::clip( (string) ( $one->label ?? $tax ), 40 ) . '»';
	}

	private static function type_word( $type ) {
		$known = array( 'page' => 'todas las páginas', 'post' => 'todas las entradas', 'product' => 'todas las fichas de producto', 'attachment' => 'las páginas de los archivos' );
		if ( isset( $known[ $type ] ) ) {
			return $known[ $type ];
		}
		$one = get_post_type_object( $type );
		return 'todo lo de «' . self::clip( (string) ( $one->label ?? $type ), 40 ) . '»';
	}

	const FIXED = array(
		'general'         => 'todo el sitio',
		'singular'        => 'todas las páginas, entradas y demás contenidos',
		'archive'         => 'todos los listados (blog, categorías, etiquetas…)',
		'front_page'      => 'la página de inicio',
		'not_found404'    => 'la página de error (cuando algo no existe)',
		'search'          => 'los resultados de búsqueda',
		'date'            => 'los listados por fecha',
		'woocommerce'     => 'toda la tienda',
		'product_archive' => 'los listados de productos',
		'shop_page'       => 'la página de la tienda',
		'product_search'  => 'la búsqueda de productos',
		'post_archive'    => 'el blog',
	);

	/** Un lugar, en llano: «la página «Contacto»», «todas las entradas»… */
	public static function words( $text ) {
		$c    = self::parse( $text );
		$name = '' !== $c['sub_name'] ? $c['sub_name'] : $c['name'];
		if ( 'post_archive' === $name && 'blog' === self::front() ) {
			return 'la portada, con tus últimas entradas';
		}
		// Puesta así desde el editor, no se cumple nunca: se dice, en vez de dar por hecho que sale.
		$never = 'front_page' === $name ? self::front() : ( 'page' === $name && '' !== $c['sub_id'] ? self::special( $c['sub_id'] ) : '' );
		if ( '' !== $never ) {
			return ( 'front_page' === $name ? 'la página de inicio' : 'la página «' . self::clip( self::name_of( 'post', array(), $c['sub_id'] ) ) . '»' ) . ' (así puesta ahí no se cumple: es un listado)';
		}
		if ( isset( self::FIXED[ $name ] ) ) {
			return self::FIXED[ $name ];
		}
		$item  = self::item( $name );
		$which = '' !== $c['sub_id'] && $item ? self::name_of( $item[0], $item[1], $c['sub_id'] ) : '';
		$which = '' !== $c['sub_id'] ? ( '' !== $which ? '«' . self::clip( $which ) . '»' : 'algo que ya no existe (número ' . self::clip( $c['sub_id'], 20 ) . ')' ) : '';
		$tax   = $item && 'tax' === $item[0] ? $item[1] : '';
		$has   = '' !== $which;
		if ( 'child_of' === $name || 'any_child_of' === $name ) {
			return $has ? ( 'child_of' === $name ? 'las páginas que están justo dentro de ' : 'todas las páginas que están dentro de ' ) . $which : 'las páginas que están dentro de otra';
		}
		if ( 'author' === $name ) {
			return $has ? 'el listado de lo que escribió ' . $which : 'los listados de cada autor';
		}
		if ( preg_match( '/^(?:(.+)_)?by_author$/', $name, $m ) ) {
			return ( ! empty( $m[1] ) ? self::type_word( $m[1] ) . ' que escribió ' : 'todo lo que escribió ' ) . ( $has ? $which : 'una persona' );
		}
		if ( '' !== $tax ) {
			if ( 'in_' . $tax === $name ) {
				return $has ? 'lo que está en ' . self::tax_word( $tax ) . ' ' . $which : 'lo que tenga ' . self::tax_word( $tax, true );
			}
			if ( 'in_' . $tax . '_children' === $name ) {
				return 'lo que está dentro de lo que cuelga de ' . self::tax_word( $tax ) . ( $has ? ' ' . $which : '' );
			}
			if ( $tax === $name ) {
				return $has ? 'el listado de ' . self::tax_word( $tax ) . ' ' . $which : 'los listados de ' . self::tax_word( $tax, true );
			}
			return 'los listados de lo que cuelga de ' . self::tax_word( $tax ) . ( $has ? ' ' . $which : '' );
		}
		if ( $item && 'post' === $item[0] ) {
			$one = array( 'page' => 'la página ', 'post' => 'la entrada ', 'product' => 'el producto ' );
			return $has ? ( $one[ $name ] ?? 'el contenido ' ) . $which : self::type_word( $name );
		}
		if ( preg_match( '/^(.+)_archive$/', $name, $m ) && get_post_type_object( $m[1] ) ) {
			return 'el listado de «' . self::clip( (string) ( get_post_type_object( $m[1] )->label ?? $m[1] ), 40 ) . '»';
		}
		$one = self::condition( $name );
		return $one ? '«' . self::clip( wp_strip_all_tags( (string) $one->get_label() ), 60 ) . '»' : 'un lugar que este sitio ya no reconoce («' . self::clip( $text, 60 ) . '»)';
	}

	/** ¿La lista nueva no pasa de los lugares de la de antes? Lo que no se sabe comparar cuenta como que sí pasa. */
	public static function within( array $new, array $old ) {
		$in = function ( $one, $of ) {
			list( $one, $of ) = array( substr( $one, 8 ), substr( $of, 8 ) );
			return $one === $of || 'general' === $of || 0 === strpos( $one, $of . '/' );
		};
		$pick = function ( array $list, $type ) { return array_filter( $list, function ( $one ) use ( $type ) { return 0 === strpos( $one, $type . '/' ); } ); };
		foreach ( $pick( $new, 'include' ) as $one ) {
			if ( ! array_filter( $pick( $old, 'include' ), function ( $of ) use ( $in, $one ) { return $in( $one, $of ); } ) ) {
				return false;
			}
		}
		// Una excepción de antes tiene que seguir (o ser más ancha), salvo que ya no quede ningún lugar.
		foreach ( $pick( $new, 'include' ) ? $pick( $old, 'exclude' ) : array() as $one ) {
			if ( ! array_filter( $pick( $new, 'exclude' ), function ( $of ) use ( $in, $one ) { return $in( $one, $of ); } ) ) {
				return false;
			}
		}
		return true;
	}

	/** La búsqueda de productos es de la tienda, no de «los resultados de búsqueda»: una frase para la tarjeta, o ''. */
	private static function shop_search( array $list ) {
		if ( ! function_exists( 'wc_get_page_id' ) || (int) wc_get_page_id( 'shop' ) < 1 ) {
			return '';
		}
		if ( preg_grep( '#^(include|exclude)/archive(/search)?$#', $list ) && ! preg_grep( '#/(product_search|product_archive|woocommerce)$#', $list ) ) {
			return 'la búsqueda de productos no entra ahí: cuenta como parte de la tienda.';
		}
		return preg_grep( '#^(include|exclude)/(woocommerce|product_archive|woocommerce/product_archive)$#', $list ) ? 'eso incluye también la búsqueda de productos.' : '';
	}

	/** Lo que la lista no dice y conviene saber: qué páginas no cuentan como tales y de quién es la búsqueda de productos. */
	public static function not_pages( array $list ) {
		$out = array_filter( array( self::not_counted( $list ), self::shop_search( $list ) ) );
		return implode( ' Y ', $out );
	}

	/** Si la lista habla de «todas las páginas», las que no cuentan como tales: una frase, o ''. */
	private static function not_counted( array $list ) {
		if ( ! preg_grep( '#^(include|exclude)/singular(/page)?$#', $list ) ) {
			return '';
		}
		$out  = array();
		$blog = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		foreach ( array( $blog, $shop ) as $id ) {
			$name = $id > 0 ? self::name_of( 'post', array(), $id ) : '';
			if ( '' !== $name ) {
				$out[] = '«' . self::clip( $name ) . '»';
			}
		}
		return $out ? self::some( $out ) . ( 1 === count( $out ) ? ' no cuenta: es un listado, no una página.' : ' no cuentan: son listados, no páginas.' ) : '';
	}

	/** «en todo el sitio, menos en la página «Contacto»»; «en ningún lado» sin condiciones. */
	public static function say( array $list, $max = 6 ) {
		$in = $out = array();
		foreach ( $list as $one ) {
			if ( 0 === strpos( $one, 'exclude/' ) ) {
				$out[] = 'en ' . self::words( $one );
			} else {
				$in[] = 'en ' . self::words( $one );
			}
		}
		return $in ? self::some( $in, $max ) . ( $out ? ', menos ' . self::some( $out, $max ) : '' ) : 'en ningún lado';
	}

	/** «A, B y C», con lo que no cabe contado. */
	public static function some( array $parts, $max = 6 ) {
		$parts = array_values( array_unique( $parts ) );
		$more  = count( $parts ) - $max;
		if ( $more > 0 ) {
			$parts   = array_slice( $parts, 0, $max );
			$parts[] = $more . ( 1 === $more ? ' lugar más' : ' lugares más' );
		}
		$last = array_pop( $parts );
		return $parts ? implode( ', ', $parts ) . ' y ' . $last : (string) $last;
	}

	/* ------------------------------------------------------------------ */
	/* Quién gana.                                                          */
	/* ------------------------------------------------------------------ */

	/** ¿En esa ubicación se muestran todas las que coinciden? (ventanas emergentes); si no, sólo una. */
	public static function shows_all( $location ) {
		$module   = class_exists( self::MODULE ) ? call_user_func( array( self::MODULE, 'instance' ) ) : null;
		$settings = $module && '' !== (string) $location ? (array) $module->get_locations_manager()->get_location( (string) $location ) : array();
		return ! empty( $settings['multiple'] );
	}

	/**
	 * Las plantillas encendidas de una ubicación, en el orden en que las lee el sitio: id => `list`, `date`, `priority`
	 * (manual; 0 es automática).
	 */
	public static function rows( $location ) {
		$manager = self::manager();
		$index   = get_option( self::PRIORITY, array() );
		$out     = array();
		foreach ( $manager ? (array) $manager->get_cache()->get_by_location( (string) $location ) : array() as $id => $list ) {
			$post = get_post( (int) $id );
			if ( $post && 'publish' === $post->post_status ) {
				$out[ (int) $id ] = array( 'list' => self::clean( $list ), 'date' => (string) $post->post_date, 'priority' => (int) ( is_array( $index ) ? ( $index[ $id ] ?? 0 ) : 0 ) );
			}
		}
		return $out;
	}

	/** Las mismas, en el orden en que quedan cuando el registro se rehace: por fecha, la más nueva primero. */
	public static function sorted( array $rows ) {
		$place = array_flip( array_keys( $rows ) );
		uksort( $rows, function ( $a, $b ) use ( $rows, $place ) { return strcmp( $rows[ $b ]['date'], $rows[ $a ]['date'] ) ?: $place[ $a ] <=> $place[ $b ]; } );
		return $rows;
	}

	/** Los lugares que hay que mirar: los que nombra alguna de esas plantillas, todo el sitio y la portada. @return string[] */
	public static function spots( array ...$sets ) {
		$out = array( 'include/general', self::FRONT );
		foreach ( $sets as $rows ) {
			foreach ( $rows as $row ) {
				foreach ( $row['list'] as $one ) {
					$out[] = 'include/' . substr( $one, 8 );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** La plantilla que se ve en ese lugar, o 0. */
	public static function winner( array $rows, $spot ) {
		$place = self::spot( $spot );
		$fit   = array();
		$nth   = 0;
		foreach ( $rows as $id => $row ) {
			$number = null;
			foreach ( $row['list'] as $one ) {
				$c = self::parse( $one );
				if ( ! self::covers( $c, $place ) ) {
					continue;
				}
				if ( 'exclude' === $c['type'] ) {
					continue 2; // Excluir manda, venga antes o después.
				}
				$number = self::number( $c ); // Como el constructor: la última que coincide.
			}
			if ( null !== $number ) {
				$fit[] = $row['priority'] > 0 ? array( $row['priority'], 0, - $id, $id ) : array( $number, 1, $nth++, $id );
			}
		}
		sort( $fit );
		return $fit ? (int) $fit[0][3] : 0;
	}

	/** La prioridad automática de una condición, como `Conditions_Manager::get_condition_priority()`. */
	private static function number( array $c ) {
		$top    = self::condition( $c['name'] );
		$number = $top ? (int) $top::get_priority() : 100;
		$sub    = '' !== $c['sub_name'] ? self::condition( $c['sub_name'] ) : null;
		if ( $sub ) {
			$number = min( $number, (int) $sub::get_priority() ) - 10;
			if ( '' !== $c['sub_id'] ) {
				$number -= 10;
			} elseif ( ! $sub->get_sub_conditions() ) {
				$number -= 5;
			}
		}
		return $number;
	}

	/** Un lugar, con a qué familias pertenece y si es la portada. */
	private static function spot( $text ) {
		$c          = self::parse( $text );
		$c['front'] = false;
		$leaf       = '' !== $c['sub_name'] ? $c['sub_name'] : $c['name'];
		if ( 'front_page' === $leaf ) {
			$what = self::front();
			$c    = self::parse( '' === $what ? 'include/singular/page/' . (int) get_option( 'page_on_front' ) : 'include/' . self::LISTINGS[ $what ] ) + array( 'front' => true );
			$leaf = $c['sub_name'];
		} elseif ( 'page' === $leaf && '' !== $c['sub_id'] && '' !== self::special( $c['sub_id'] ) ) {
			$c    = self::parse( 'include/' . self::LISTINGS[ self::special( $c['sub_id'] ) ] ) + array( 'front' => false );
			$leaf = $c['sub_name'];
		}
		$c['leaf'] = $leaf;
		if ( 'general' === $leaf ) {
			$c['families'] = array( 'general' );
		} elseif ( 'product' === $leaf || in_array( $leaf, self::below( 'product' ), true ) ) {
			$c['families'] = array( 'general', 'singular', 'woocommerce', 'product' );
		} elseif ( 'product_archive' === $leaf || in_array( $leaf, self::below( 'product_archive' ), true ) ) {
			$c['families'] = array( 'general', 'woocommerce', 'product_archive' );
		} else {
			$c['families'] = array_values( array_unique( array( 'general', $c['name'] ) ) );
		}
		return $c;
	}

	/** ¿Esa condición se cumple en todo ese lugar? */
	private static function covers( array $c, array $spot ) {
		if ( ! in_array( $c['name'], $spot['families'], true ) ) {
			return false;
		}
		if ( '' === $c['sub_name'] ) {
			return true;
		}
		$leaf = $c['sub_name'];
		$id   = (int) $c['sub_id'];
		if ( 'front_page' === $leaf ) {
			return $spot['front'];
		}
		if ( $leaf === $spot['leaf'] ) {
			return 0 === $id || $id === (int) $spot['sub_id'];
		}
		// Los listados de productos son la tienda, su búsqueda, sus categorías…
		if ( 'product_archive' === $leaf ) {
			return in_array( $spot['leaf'], self::below( 'product_archive' ), true );
		}
		$one = self::condition( $leaf );
		// «Todas las entradas» incluye las de una categoría; el blog no incluye el listado de una categoría.
		if ( $one && 'singular' === $one::get_type() && 0 === $id && in_array( $spot['leaf'], self::below( $leaf ), true ) ) {
			return true;
		}
		$there = self::item( $spot['leaf'] );
		if ( $id && $there && 'tax' === $there[0] && $spot['leaf'] === $there[1] && (int) $spot['sub_id'] && preg_match( '/^(any_)?child_of_(.+)$/', $leaf, $m ) && $m[2] === $there[1] ) {
			$term = get_term( (int) $spot['sub_id'], $there[1] );
			return is_object( $term ) && ! is_wp_error( $term ) && ( '' === $m[1] ? (int) $term->parent === $id : in_array( $id, array_map( 'intval', (array) get_ancestors( (int) $term->term_id, $there[1], 'taxonomy' ) ), true ) );
		}
		$post  = (int) $spot['sub_id'] && $there && 'post' === $there[0] && ! in_array( $spot['leaf'], array( 'child_of', 'any_child_of' ), true ) ? get_post( (int) $spot['sub_id'] ) : null;
		if ( ! $post ) {
			return false;
		}
		// El lugar es un contenido concreto: se mira ese contenido.
		if ( 'child_of' === $leaf ) {
			return $id ? (int) $post->post_parent === $id : (int) $post->post_parent > 0;
		}
		if ( 'any_child_of' === $leaf ) {
			$up = array_map( 'intval', (array) get_post_ancestors( $post ) );
			return $id ? in_array( $id, $up, true ) : (bool) $up;
		}
		if ( preg_match( '/^(?:(.+)_)?by_author$/', $leaf, $m ) ) {
			return ( empty( $m[1] ) || $m[1] === $post->post_type ) && (int) $post->post_author === $id;
		}
		$item = self::item( $leaf );
		if ( $item && 'tax' === $item[0] && 0 === strpos( $leaf, 'in_' ) ) {
			$terms = 'in_' . $item[1] === $leaf ? $id : get_term_children( $id, $item[1] );
			return is_wp_error( $terms ) || array() === $terms ? false : (bool) has_term( $terms, $item[1], $post );
		}
		return false;
	}

	private static function clip( $text, $max = 80 ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), $max );
	}
}
