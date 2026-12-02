<?php
/**
 * Pago en una página: arriba los productos (con sus piezas), abajo el formulario de pago de la tienda.
 *
 * - `[digitalisimo_pago_una_pagina product_ids="…" category_ids="…" template="…"]` y el alias del original
 *   `[woocommerce_one_page_checkout]` con los mismos atributos (sus plantillas `product-single` pasan a «ficha»; las demás,
 *   a «lista»). El widget de DIGITALÍSIMO Elements dibuja lo mismo.
 * - La página cuenta como página de pago para la tienda (carga sus scripts): la que tiene el shortcode, la marcada con
 *   `_wcopc` (como el original, también en la ficha de un producto) o la armada con el widget. Se detecta con datos de la
 *   página, no con trucos de la pila de llamadas.
 * - El navegador sólo dice qué producto y cuántas piezas; sólo se aceptan los productos que la página muestra (la lista
 *   va firmada) y el precio lo pone la tienda como en cualquier carrito.
 */
namespace Digitalisimo\Store\Onepage;

defined( 'ABSPATH' ) || exit;

final class Onepage {
	const SHORTCODE = 'digitalisimo_pago_una_pagina';
	const ALIAS     = 'woocommerce_one_page_checkout';
	const META      = '_wcopc';
	const AJAX      = 'digitalisimo_store_onepage';
	const NONCE     = 'digitalisimo-store-onepage';
	const WIDGET    = 'digitalisimo-store-onepage';
	const MAX       = 50;
	const MAX_QTY   = 999;

	/** @var bool */
	private static $initialized = false;

	/** @var bool El formulario de pago ya se dibujó en esta petición (dos widgets en la página no lo repiten). */
	private static $checkout_done = false;

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
			add_shortcode( self::ALIAS, array( __CLASS__, 'shortcode' ) );
		}
		add_filter( 'woocommerce_is_checkout', array( __CLASS__, 'is_checkout' ), 20 );
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'product_page' ), 90 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ), 1 );
	}

	/**
	 * La página con el pago lleva el carrito de cada cliente: no se guarda en la caché de páginas (revisión crítica B3),
	 * como hace la tienda con su página de pago.
	 */
	public static function no_cache() {
		$post = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		if ( ! $post instanceof \WP_Post || ! self::is_onepage_post( $post ) ) {
			return;
		}
		if ( class_exists( 'WC_Cache_Helper' ) && method_exists( 'WC_Cache_Helper', 'set_nocache_constants' ) ) {
			\WC_Cache_Helper::set_nocache_constants();
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized   = false;
		self::$checkout_done = false;
	}

	public static function register_assets() {
		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script( 'digitalisimo-store-onepage', plugins_url( 'assets/onepage.js', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION, true );
			wp_register_style( 'digitalisimo-store-onepage', plugins_url( 'assets/onepage.css', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION );
		}
	}

	/* ---------------------------------------------------------------- Atributos y productos */

	/** IDs de una lista «1, 2, 3» o de un arreglo. */
	private static function ids( $value ) {
		$list = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $list ) ) ) ), 0, self::MAX );
	}

	/**
	 * Los atributos limpios (los del original y los propios).
	 *
	 * @param array|string $atts Atributos.
	 * @return array{product_ids: int[], category_ids: int[], layout: string}
	 */
	public static function atts( $atts ) {
		$atts     = is_array( $atts ) ? $atts : array();
		$template = isset( $atts['template'] ) ? sanitize_key( (string) $atts['template'] ) : '';
		$layout   = isset( $atts['layout'] ) ? sanitize_key( (string) $atts['layout'] ) : '';
		if ( '' === $layout ) {
			$layout = in_array( $template, array( 'product-single', 'ficha', 'single' ), true ) ? 'ficha' : 'lista';
		}
		return array(
			'product_ids'  => self::ids( isset( $atts['product_ids'] ) ? $atts['product_ids'] : '' ),
			'category_ids' => self::ids( isset( $atts['category_ids'] ) ? $atts['category_ids'] : '' ),
			'layout'       => 'ficha' === $layout ? 'ficha' : 'lista',
		);
	}

	/**
	 * Los productos que muestra la página: los elegidos (en su orden) o los de las categorías, sólo si se pueden comprar.
	 *
	 * @param array $atts Atributos limpios.
	 * @return \WC_Product[]
	 */
	public static function products( array $atts ) {
		$ids = $atts['product_ids'];
		if ( ! $ids && $atts['category_ids'] && function_exists( 'wc_get_products' ) ) {
			$slugs = array();
			foreach ( $atts['category_ids'] as $cat ) {
				$term = get_term( $cat, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
			}
			$ids = $slugs ? array_map( 'intval', (array) wc_get_products( array( 'category' => $slugs, 'status' => 'publish', 'limit' => self::MAX, 'return' => 'ids' ) ) ) : array();
		}
		$out = array();
		foreach ( $ids as $id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( ! $product || ( method_exists( $product, 'get_status' ) && 'publish' !== $product->get_status() && ! ( $product->get_parent_id() && 'publish' === get_post_status( $product->get_parent_id() ) ) ) ) {
				continue;
			}
			$out[] = $product;
		}
		return $out;
	}

	/** Firma de la lista de productos de la página: el carrito sólo acepta ésos. */
	public static function signature( array $ids ) {
		sort( $ids );
		return wp_hash( 'digitalisimo-onepage|' . implode( ',', array_map( 'intval', $ids ) ) );
	}

	/** Piezas de un producto en el carrito (sólo renglones simples: ni ofertas ni con complementos). */
	private static function cart_quantity( $product_id ) {
		$key = self::cart_line( $product_id );
		return '' !== $key ? (int) WC()->cart->get_cart()[ $key ]['quantity'] : 0;
	}

	private static function cart_line( $product_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$id = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
			if ( $id === (int) $product_id && ! isset( $item['digitalisimo_offer'] ) && empty( $item['addons'] ) ) {
				return (string) $key;
			}
		}
		return '';
	}

	/* ---------------------------------------------------------------- Dibujo */

	public static function shortcode( $atts = array() ) {
		return self::render( self::atts( $atts ) );
	}

	/**
	 * Los productos y, si el carrito tiene algo, el pago.
	 *
	 * @param array $atts Atributos limpios (atts()).
	 * @return string
	 */
	public static function render( array $atts ) {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}
		$products = self::products( $atts );
		if ( ! $products ) {
			return '<div class="digitalisimo-onepage"><p>' . esc_html__( 'No hay productos a la venta en esta sección.', 'digitalisimo-store' ) . '</p></div>';
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			self::register_assets();
			wp_enqueue_script( 'digitalisimo-store-onepage' );
			wp_enqueue_style( 'digitalisimo-store-onepage' );
		}
		$ids  = array_map( function ( $p ) {
			return (int) $p->get_id();
		}, $products );
		$ajax = class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( self::AJAX ) : home_url( '/?wc-ajax=' . self::AJAX );
		$html = '<div class="digitalisimo-onepage digitalisimo-onepage--' . esc_attr( $atts['layout'] ) . '" data-digitalisimo-onepage data-ajax="' . esc_url( $ajax ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '" data-ids="' . esc_attr( implode( ',', $ids ) ) . '" data-sig="' . esc_attr( self::signature( $ids ) ) . '">';
		foreach ( $products as $product ) {
			$html .= self::product_row( $product, $atts['layout'] );
		}
		$html .= '<div class="digitalisimo-onepage__checkout">' . self::checkout_html() . '</div>';
		return $html . '</div>';
	}

	private static function product_row( $product, $layout ) {
		$id    = (int) $product->get_id();
		$image = 'ficha' === $layout && method_exists( $product, 'get_image' ) ? $product->get_image( 'woocommerce_single' ) : ( method_exists( $product, 'get_image' ) ? $product->get_image( 'woocommerce_thumbnail' ) : '' );
		$html  = '<div class="digitalisimo-onepage__product" data-product="' . $id . '">';
		$html .= '<span class="digitalisimo-onepage__image">' . wp_kses_post( $image ) . '</span>';
		$html .= '<span class="digitalisimo-onepage__name"><strong>' . esc_html( $product->get_name() ) . '</strong><br>' . wp_kses_post( $product->get_price_html() ) . '</span>';
		if ( $product->is_type( 'variable' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			// Un producto con variaciones se elige en su ficha; uno agotado no se ofrece.
			$html .= $product->is_type( 'variable' ) ? '<a class="button" href="' . esc_url( $product->get_permalink() ) . '">' . esc_html__( 'Elegir opciones', 'digitalisimo-store' ) . '</a>' : '<span class="digitalisimo-onepage__soldout">' . esc_html__( 'Agotado', 'digitalisimo-store' ) . '</span>';
			return $html . '</div>';
		}
		$quantity = self::cart_quantity( $id );
		$label    = sprintf( __( 'Piezas de %s', 'digitalisimo-store' ), $product->get_name() );
		$html    .= '<input type="number" class="digitalisimo-onepage__qty input-text qty" min="0" max="' . self::MAX_QTY . '" step="1" value="' . (int) $quantity . '" data-onepage-qty aria-label="' . esc_attr( $label ) . '">';
		$html    .= ' <button type="button" class="button" data-onepage-add>' . esc_html( $quantity ? __( 'Actualizar', 'digitalisimo-store' ) : __( 'Agregar', 'digitalisimo-store' ) ) . '</button>';
		return $html . '</div>';
	}

	/** El formulario de pago de la tienda (una vez por página) o, con el carrito vacío, la invitación a elegir. */
	public static function checkout_html() {
		if ( self::$checkout_done ) {
			return '';
		}
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return '<p class="digitalisimo-onepage__empty">' . esc_html__( 'Elige un producto para ver el pago.', 'digitalisimo-store' ) . '</p>';
		}
		self::$checkout_done = true;
		return do_shortcode( '[woocommerce_checkout]' );
	}

	/** Ficha de un producto marcado con `_wcopc` (como el original): el pago debajo. */
	public static function product_page() {
		global $product;
		if ( ! is_object( $product ) || 'yes' !== get_post_meta( $product->get_id(), self::META, true ) ) {
			return;
		}
		echo '<div class="digitalisimo-onepage__checkout">' . self::checkout_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- el formulario de la tienda.
	}

	/* ---------------------------------------------------------------- Página de pago */

	/** ¿Es esta entrada una página de pago en una página? */
	public static function is_onepage_post( $post ) {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return false;
		}
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( false !== stripos( $content, '[' . self::SHORTCODE ) || false !== stripos( $content, '[' . self::ALIAS ) ) {
			return true;
		}
		if ( 'yes' === get_post_meta( $post->ID, self::META, true ) ) {
			return true;
		}
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, '"widgetType":"' . self::WIDGET . '"' );
	}

	/** Para la tienda, esta página es de pago: carga sus scripts y su formulario funciona. */
	public static function is_checkout( $is ) {
		if ( $is || ( function_exists( 'is_admin' ) && is_admin() ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! did_action( 'wp' ) ) {
			return $is;
		}
		$post = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		return $post instanceof \WP_Post ? self::is_onepage_post( $post ) : $is;
	}

	/* ---------------------------------------------------------------- Carrito */

	/**
	 * Pone las piezas de un producto de la página en el carrito (0 lo quita).
	 *
	 * @param int   $product_id Producto (o variación).
	 * @param int   $quantity   Piezas.
	 * @param array $ids        Productos que muestra la página.
	 * @param string $sig       Su firma.
	 * @return array|\WP_Error
	 */
	public static function set_quantity( $product_id, $quantity, array $ids, $sig ) {
		$ids = array_map( 'intval', $ids );
		if ( ! $ids || ! is_string( $sig ) || ! hash_equals( self::signature( $ids ), $sig ) || ! in_array( (int) $product_id, $ids, true ) ) {
			return new \WP_Error( 'digitalisimo_store_onepage_product', __( 'Ese producto no está en esta página.', 'digitalisimo-store' ), array( 'status' => 400 ) );
		}
		$quantity = max( 0, min( self::MAX_QTY, (int) $quantity ) );
		$product  = wc_get_product( (int) $product_id );
		if ( $product && method_exists( $product, 'is_sold_individually' ) && $product->is_sold_individually() ) {
			$quantity = min( 1, $quantity );
		}
		if ( ! $product || $product->is_type( 'variable' ) || ( $quantity > 0 && ( ! $product->is_purchasable() || ! $product->is_in_stock() ) ) ) {
			return new \WP_Error( 'digitalisimo_store_onepage_unavailable', __( 'Ese producto no está a la venta.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		$cart = WC()->cart;
		$key  = self::cart_line( (int) $product_id );
		if ( '' !== $key ) {
			if ( 0 === $quantity ) {
				$cart->remove_cart_item( $key );
			} else {
				$cart->set_quantity( $key, $quantity, true );
			}
		} elseif ( $quantity > 0 ) {
			$parent    = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
			$variation = $parent !== (int) $product->get_id() ? (int) $product->get_id() : 0;
			$attrs     = $variation && function_exists( 'wc_get_product_variation_attributes' ) ? wc_get_product_variation_attributes( $variation ) : array();
			try {
				$added = $cart->add_to_cart( $parent, $quantity, $variation, $attrs );
			} catch ( \Exception $e ) {
				return new \WP_Error( 'digitalisimo_store_onepage_add', $e->getMessage(), array( 'status' => 409 ) );
			}
			if ( ! $added ) {
				$notices = function_exists( 'wc_get_notices' ) ? wc_get_notices( 'error' ) : array();
				if ( function_exists( 'wc_clear_notices' ) ) {
					wc_clear_notices();
				}
				$first = $notices ? reset( $notices ) : null;
				return new \WP_Error( 'digitalisimo_store_onepage_add', is_array( $first ) && isset( $first['notice'] ) ? wp_strip_all_tags( $first['notice'] ) : __( 'No se pudo agregar ese producto.', 'digitalisimo-store' ), array( 'status' => 409 ) );
			}
		}
		return array( 'ok' => true, 'quantity' => self::cart_quantity( (int) $product_id ), 'empty' => $cart->is_empty() );
	}

	/** `?wc-ajax=digitalisimo_store_onepage`. */
	public static function ajax() {
		check_ajax_referer( self::NONCE, 'security' );
		$ids    = isset( $_POST['ids'] ) ? self::ids( sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) : array();
		$sig    = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		$result = self::set_quantity( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0, isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 0, $ids, $sig );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}
		wp_send_json_success( $result );
	}
}
