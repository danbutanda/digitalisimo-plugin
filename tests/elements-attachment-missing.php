<?php
/**
 * Adjunto borrado o que no es imagen: `wp_get_attachment_image_src()` devuelve `false` y el código propio de Elements
 * no debe leer `[0]` de ese `false` («Trying to access array offset on false», un aviso por visita que llenó el
 * registro de errores de un sitio de noticias con entradas cuya imagen destacada ya no existía).
 *
 * - Imagen destacada (`post-featured-image`): usa el respaldo, como sin imagen destacada.
 * - Logo del sitio (`site-logo`): el marcador, sin el id viejo.
 * - Imagen de categoría y de producto de WooCommerce: `[]`, como sin imagen.
 * - ACF imagen (formato id) y ACF URL (campo imagen con formato id): vacío, para que aplique el respaldo.
 * - Galería de PRO (`gallery`): el pintado estático salta la imagen y `get_image_data()` toma la miniatura si el tamaño
 *   completo falla.
 * - Lista de precios (`price-list`): la URL guardada en el elemento.
 *
 * Cada caso corre también con un adjunto que sí existe, para que el arreglo no cambie lo que ya funcionaba. Cualquier
 * aviso de PHP (E_WARNING, E_NOTICE) hace fallar la prueba.
 */
namespace {
	require_once __DIR__ . '/fixtures/php74.php';
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'ELEMENTOR_PRO_ASSETS_URL', 'https://example.test/assets/' );

	// Adjuntos: 10 es una imagen; 20 ya no existe (o no es imagen).
	function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) {
		if ( 10 === (int) $id ) {
			return array( 'https://example.test/foto-' . ( is_string( $size ) ? $size : 'custom' ) . '.jpg', 800, 600, false );
		}
		return false;
	}
	$GLOBALS['digi_thumbnail_id'] = 0;
	$GLOBALS['digi_theme_mods']   = array();
	$GLOBALS['digi_term_meta']    = array();
	function get_post_thumbnail_id() { return $GLOBALS['digi_thumbnail_id']; }
	function get_theme_mod( $name, $default = false ) { return $GLOBALS['digi_theme_mods'][ $name ] ?? $default; }
	function get_term_meta( $term, $key, $single = false ) { return $GLOBALS['digi_term_meta'][ $term ][ $key ] ?? ''; }
	function get_post_meta( $id, $key, $single = false ) { return 'alt ' . $id; }
	function is_product_category() { return true; }
	function is_product() { return false; }
	function get_queried_object_id() { return 5; }
	function esc_html__( $text, $domain = '' ) { return $text; }
	function esc_url( $url ) { return (string) $url; }
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
	function wp_kses_post( $text ) { return (string) $text; }
}

namespace Elementor {
	class Controls_Manager { const MEDIA = 'media'; const TEXT = 'text'; }
	class Group_Control_Image_Size {
		public static function get_attachment_image_src( $id, $key, $settings ) { return 10 === (int) $id ? 'https://example.test/foto-a-medida.jpg' : ''; }
	}
}

namespace Elementor\Core\DynamicTags {
	abstract class Data_Tag {
		public $settings = array();
		public function get_settings( $key = null ) { return null === $key ? $this->settings : ( $this->settings[ $key ] ?? null ); }
	}
}

namespace ElementorPro\Modules\DynamicTags {
	class Module { const POST_GROUP = 'post'; const SITE_GROUP = 'site'; const IMAGE_CATEGORY = 'image'; const MEDIA_CATEGORY = 'media'; }
}

namespace ElementorPro\Modules\DynamicTags\Tags\Base {
	abstract class Pro_Data_Tag extends \Elementor\Core\DynamicTags\Data_Tag {}
	trait Tag_Trait {
		protected function get_data_id_from_taxonomy_loop_query() { return 0; }
	}
}

namespace ElementorPro\Modules\LoopBuilder\Providers {
	class Taxonomy_Loop_Provider { public static function is_loop_taxonomy_strict() { return false; } }
}

namespace ElementorPro\Modules\Woocommerce {
	class Module { const WOOCOMMERCE_GROUP = 'woocommerce'; }
}

namespace ElementorPro\Modules\Woocommerce\Tags {
	abstract class Base_Data_Tag extends \Elementor\Core\DynamicTags\Data_Tag {}
}

namespace ElementorPro\Modules\Woocommerce\Tags\Traits {
	trait Tag_Product_Id {}
}

namespace ElementorPro\Modules\Woocommerce\Traits {
	trait Product_Id_Trait {
		public $product_image_id = 0;
		public function get_product( $product_id = false ) {
			$image_id = $this->product_image_id;
			return new class( $image_id ) {
				private $image_id;
				public function __construct( $image_id ) { $this->image_id = $image_id; }
				public function get_image_id() { return $this->image_id; }
			};
		}
	}
}

namespace ElementorPro\Modules\DynamicTags\ACF {
	class Module {
		public static $field = null;
		public static function get_tag_value_field( $tag ) { return array( self::$field, 'campo' ); }
	}
}

namespace ElementorPro\Modules\DynamicTags\ACF\Tags {
	abstract class Base_ACF_Tag extends \Elementor\Core\DynamicTags\Data_Tag {}
	function get_field( $key ) { return null; }
}

namespace ElementorPro\Base {
	abstract class Base_Widget {
		public $settings = array();
		public $attrs    = array();
		public function get_settings_for_display() { return $this->settings; }
		public function add_render_attribute( $element, $key = null, $value = null ) {
			foreach ( is_array( $key ) ? $key : array( $key => $value ) as $k => $v ) {
				$this->attrs[ $element ][ $k ] = $v;
			}
		}
	}
}

namespace {
	use ElementorPro\Modules\DynamicTags\Tags\Post_Featured_Image;
	use ElementorPro\Modules\DynamicTags\Tags\Site_Logo;
	use ElementorPro\Modules\Woocommerce\Tags\Category_Image;
	use ElementorPro\Modules\Woocommerce\Tags\Product_Image;
	use ElementorPro\Modules\DynamicTags\ACF\Tags\ACF_Image;
	use ElementorPro\Modules\DynamicTags\ACF\Tags\ACF_URL;
	use ElementorPro\Modules\DynamicTags\ACF\Module as ACF_Module;

	set_error_handler( function ( $severity, $message, $file, $line ) { throw new \ErrorException( $message, 0, $severity, $file, $line ); } );

	function check_am( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }

	$root = __DIR__ . '/../digitalisimo-elements/';
	require $root . 'modules/dynamic-tags/tags/post-featured-image.php';
	require $root . 'modules/dynamic-tags/tags/site-logo.php';
	require $root . 'modules/woocommerce/tags/category-image.php';
	require $root . 'modules/woocommerce/tags/product-image.php';
	require $root . 'modules/dynamic-tags/acf/tags/acf-image.php';
	require $root . 'modules/dynamic-tags/acf/tags/acf-url.php';
	require $root . 'modules/gallery/widgets/gallery.php';
	require $root . 'modules/pricing/widgets/price-list.php';

	$cases = 0;
	$run   = function ( $name, $fn ) use ( &$cases ) {
		try {
			$fn();
		} catch ( \ErrorException $e ) {
			throw new RuntimeException( "$name: aviso de PHP «" . $e->getMessage() . '» en ' . basename( $e->getFile() ) . ':' . $e->getLine() );
		}
		$cases++;
	};

	// Imagen destacada.
	$fallback = array( 'id' => 99, 'url' => 'https://example.test/respaldo.jpg' );
	$run( 'post-featured-image con adjunto borrado', function () use ( $fallback ) {
		$GLOBALS['digi_thumbnail_id'] = 20;
		$tag = new Post_Featured_Image();
		$tag->settings = array( 'fallback' => $fallback );
		check_am( $fallback === $tag->get_value(), 'La imagen destacada borrada debe dar el respaldo.' );
	} );
	$run( 'post-featured-image con imagen', function () use ( $fallback ) {
		$GLOBALS['digi_thumbnail_id'] = 10;
		$tag = new Post_Featured_Image();
		$tag->settings = array( 'fallback' => $fallback );
		check_am( array( 'id' => 10, 'url' => 'https://example.test/foto-full.jpg' ) === $tag->get_value(), 'Con imagen destacada, su id y su URL.' );
	} );
	$run( 'post-featured-image sin imagen', function () use ( $fallback ) {
		$GLOBALS['digi_thumbnail_id'] = 0;
		$tag = new Post_Featured_Image();
		$tag->settings = array( 'fallback' => $fallback );
		check_am( $fallback === $tag->get_value(), 'Sin imagen destacada, el respaldo.' );
	} );

	// Logo del sitio.
	$run( 'site-logo con logo borrado', function () {
		$GLOBALS['digi_theme_mods'] = array( 'custom_logo' => 20 );
		$value = ( new Site_Logo() )->get_value();
		check_am( '' === $value['id'] && 'https://example.test/assets/images/logo-placeholder.png' === $value['url'], 'Logo borrado: el marcador sin el id viejo.' );
	} );
	$run( 'site-logo con logo', function () {
		$GLOBALS['digi_theme_mods'] = array( 'custom_logo' => 10 );
		check_am( array( 'id' => 10, 'url' => 'https://example.test/foto-full.jpg' ) === ( new Site_Logo() )->get_value(), 'Con logo, su id y su URL.' );
	} );

	// WooCommerce: categoría y producto.
	$run( 'category-image con adjunto borrado', function () {
		$GLOBALS['digi_term_meta'] = array( 5 => array( 'thumbnail_id' => 20 ) );
		check_am( array() === ( new Category_Image() )->get_value(), 'Imagen de categoría borrada: [].' );
	} );
	$run( 'category-image con imagen', function () {
		$GLOBALS['digi_term_meta'] = array( 5 => array( 'thumbnail_id' => 10 ) );
		check_am( array( 'id' => 10, 'url' => 'https://example.test/foto-full.jpg' ) === ( new Category_Image() )->get_value(), 'Con imagen de categoría, su id y su URL.' );
	} );
	$run( 'product-image con adjunto borrado', function () {
		$tag = new Product_Image();
		$tag->product_image_id = 20;
		check_am( array() === $tag->get_value(), 'Imagen de producto borrada: [].' );
	} );
	$run( 'product-image con imagen', function () {
		$tag = new Product_Image();
		$tag->product_image_id = 10;
		check_am( array( 'id' => 10, 'url' => 'https://example.test/foto-full.jpg' ) === $tag->get_value(), 'Con imagen de producto, su id y su URL.' );
	} );

	// ACF.
	$run( 'acf-image (id) con adjunto borrado', function () use ( $fallback ) {
		ACF_Module::$field = array( 'return_format' => 'id', 'value' => 20, 'preview_size' => 'medium' );
		$tag = new ACF_Image();
		$tag->settings = array( 'fallback' => $fallback );
		check_am( $fallback === $tag->get_value(), 'ACF imagen borrada: el respaldo.' );
	} );
	$run( 'acf-image (id) con imagen', function () use ( $fallback ) {
		ACF_Module::$field = array( 'return_format' => 'id', 'value' => 10, 'preview_size' => 'medium' );
		$tag = new ACF_Image();
		$tag->settings = array( 'fallback' => $fallback );
		check_am( array( 'id' => 10, 'url' => 'https://example.test/foto-medium.jpg' ) === $tag->get_value(), 'ACF imagen: su id y su URL.' );
	} );
	$run( 'acf-url (imagen, id) con adjunto borrado', function () {
		ACF_Module::$field = array( 'type' => 'image', 'return_format' => 'id', 'value' => 20 );
		$tag = new ACF_URL();
		$tag->settings = array( 'fallback' => 'https://example.test/respaldo' );
		check_am( 'https://example.test/respaldo' === $tag->get_value(), 'ACF URL de imagen borrada: el respaldo.' );
	} );
	$run( 'acf-url (imagen, id) con imagen', function () {
		ACF_Module::$field = array( 'type' => 'image', 'return_format' => 'id', 'value' => 10 );
		$tag = new ACF_URL();
		$tag->settings = array( 'fallback' => 'https://example.test/respaldo' );
		check_am( 'https://example.test/foto-full.jpg' === $tag->get_value(), 'ACF URL de imagen: su URL.' );
	} );

	// Galería de PRO: pintado estático (sin render()) y get_image_data().
	$gallery = new class() extends \ElementorPro\Modules\Gallery\Widgets\Gallery {
		public $rendered = false;
		protected function render() { $this->rendered = true; }
		public function static_render() { $this->render_static(); }
		public function image_data( ...$args ) { return $this->get_image_data( ...$args ); }
	};
	$run( 'gallery render_static con un adjunto borrado', function () use ( $gallery ) {
		$gallery->settings = array(
			'gallery_type'         => 'single',
			'gallery'              => array( array( 'id' => 20 ), array( 'id' => 10 ) ),
			'gap'                  => array( 'size' => 10, 'unit' => 'px' ),
			'columns'              => 3,
			'aspect_ratio'         => '3:2',
			'thumbnail_image_size' => 'medium',
		);
		$gallery->static_render();
		check_am( $gallery->rendered && ! isset( $gallery->attrs['gallery_item_image_20'] ), 'La imagen borrada no lleva fondo.' );
		check_am( "background-image: url('https://example.test/foto-medium.jpg');" === $gallery->attrs['gallery_item_image_10']['style'], 'La imagen que existe lleva su fondo.' );
	} );
	$run( 'gallery get_image_data sin tamaño completo', function () use ( $gallery ) {
		$attachment = (object) array( 'ID' => 20, 'post_excerpt' => 'c', 'post_content' => 'd', 'post_title' => 't' );
		$data = $gallery->image_data( $attachment, 20, array( 'https://example.test/mini.jpg', 150, 150 ), array( 'thumbnail_image_size' => 'thumbnail' ) );
		check_am( 'https://example.test/mini.jpg' === $data['media'] && 150 === $data['width'], 'Sin tamaño completo, la miniatura sirve de enlace.' );
	} );
	$run( 'gallery get_image_data con imagen', function () use ( $gallery ) {
		$attachment = (object) array( 'ID' => 10, 'post_excerpt' => 'c', 'post_content' => 'd', 'post_title' => 't' );
		$data = $gallery->image_data( $attachment, 10, array( 'https://example.test/mini.jpg', 150, 150 ), array( 'thumbnail_image_size' => 'thumbnail' ) );
		check_am( 'https://example.test/foto-full.jpg' === $data['media'], 'Con imagen, el enlace al tamaño completo.' );
	} );

	// Lista de precios.
	$price = new \ElementorPro\Modules\Pricing\Widgets\Price_List();
	$render_image = digi_test_accessible( new ReflectionMethod( $price, 'render_image' ) );
	$run( 'price-list con adjunto borrado', function () use ( $price, $render_image ) {
		$html = $render_image->invoke( $price, array( 'image' => array( 'id' => 20, 'url' => 'https://example.test/guardada.jpg' ), 'title' => 'Plato' ), array( 'image_size_size' => 'thumbnail' ) );
		check_am( str_contains( $html, 'src="https://example.test/guardada.jpg"' ), 'Lista de precios con adjunto borrado: la URL guardada. ' . $html );
	} );
	$run( 'price-list sin id', function () use ( $price, $render_image ) {
		$html = $render_image->invoke( $price, array( 'image' => array( 'id' => '', 'url' => 'https://example.test/externa.jpg' ), 'title' => 'Plato' ), array( 'image_size_size' => 'thumbnail' ) );
		check_am( str_contains( $html, 'src="https://example.test/externa.jpg"' ), 'Lista de precios sin id: la URL guardada.' );
	} );
	$run( 'price-list con imagen', function () use ( $price, $render_image ) {
		$html = $render_image->invoke( $price, array( 'image' => array( 'id' => 10, 'url' => 'https://example.test/guardada.jpg' ), 'title' => 'Plato' ), array( 'image_size_size' => 'thumbnail' ) );
		check_am( str_contains( $html, 'src="https://example.test/foto-thumbnail.jpg"' ), 'Lista de precios con imagen: el tamaño elegido.' );
	} );

	echo "DIGITALÍSIMO Elements: adjuntos borrados o que no son imagen sin avisos de PHP en etiquetas dinámicas, galería y lista de precios ($cases casos) validados.\n";
}
