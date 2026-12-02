<?php
/**
 * Pestaña «Ofertas» de Digitalisimo → Tienda: la lista con su informe (aceptadas, pagadas, ingreso y «no, gracias»),
 * alta y edición (el producto y los productos que la activan se buscan por su nombre; las categorías se eligen por su
 * nombre; nada de IDs), encender o apagar, papelera y restaurar. Formularios HTML con nonce y `manage_woocommerce`.
 */
namespace Digitalisimo\Store\Offers;

use Digitalisimo\Store\Admin as Store_Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const ACTION = 'digitalisimo_store_offers';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'digitalisimo_store_admin_tabs', array( __CLASS__, 'tab' ) );
	}

	public static function tab( $tabs ) {
		$tabs['offers'] = array( 'label' => 'Ofertas', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	private static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Store_Admin::SLUG, 'tab' => 'offers' ), $args ), admin_url( 'admin.php' ) );
	}

	/** Lo que llega del formulario de edición. */
	private static function posted() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle() ya comprobó el nonce.
		$get = function ( $key ) {
			return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		};
		$ids = function ( $key ) {
			return isset( $_POST[ $key ] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST[ $key ] ) ) ) ) : array();
		};
		$data = array(
			'name'           => sanitize_text_field( $get( 'name' ) ),
			'type'           => sanitize_key( $get( 'type' ) ),
			'enabled'        => ! empty( $_POST['enabled'] ),
			'product_id'     => absint( $get( 'product_id' ) ),
			'quantity'       => absint( $get( 'quantity' ) ),
			'discount_type'  => sanitize_key( $get( 'discount_type' ) ),
			'discount_value' => '' === $get( 'discount_value' ) ? 0 : (float) str_replace( ',', '.', (string) $get( 'discount_value' ) ),
			'title'          => sanitize_text_field( $get( 'title' ) ),
			'description'    => sanitize_textarea_field( $get( 'description' ) ),
			'triggers'       => array(
				'products'   => $ids( 'trigger_products' ),
				'categories' => $ids( 'trigger_categories' ),
				'min_total'  => '' === $get( 'min_total' ) ? 0 : (float) str_replace( ',', '.', (string) $get( 'min_total' ) ),
			),
			'campaign'       => absint( $get( 'campaign' ) ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $data;
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar las ofertas.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id     = isset( $_POST['offer_id'] ) ? sanitize_key( wp_unslash( $_POST['offer_id'] ) ) : '';
		$args   = array();
		$result = new \WP_Error( 'digitalisimo_store_offers_action', 'Acción no válida.' );
		if ( 'save' === $do ) {
			$data   = self::posted();
			$result = Offers::save( $data, '' !== $id ? $id : null );
			if ( is_wp_error( $result ) ) {
				set_transient( 'digitalisimo_store_offers_draft_' . get_current_user_id(), $data, 10 * MINUTE_IN_SECONDS );
				$args['edit'] = '' !== $id ? $id : 'new';
			}
		} elseif ( 'toggle' === $do ) {
			$offer  = Offers::get( $id );
			$result = $offer ? Offers::save( array( 'enabled' => ! $offer['enabled'] ), $id ) : new \WP_Error( 'missing', 'No existe esa oferta.' );
		} elseif ( 'delete' === $do ) {
			$result = Offers::delete( $id );
		} elseif ( 'restore' === $do ) {
			$result = Offers::restore( $id );
		}
		$texts = array( 'save' => 'Oferta guardada.', 'toggle' => 'Listo.', 'delete' => 'La oferta quedó en la papelera (se puede restaurar 30 días).', 'restore' => 'Oferta restaurada.' );
		set_transient( 'digitalisimo_store_offers_msg_' . get_current_user_id(), is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:' . ( isset( $texts[ $do ] ) ? $texts[ $do ] : 'Listo.' ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function button( $do, $id, $label, $class = 'button-link' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="offer_id" value="' . esc_attr( $id ) . '"><button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function render() {
		$message = get_transient( 'digitalisimo_store_offers_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_store_offers_msg_' . get_current_user_id() );
			$error = 0 === strpos( $message, 'error:' );
			echo '<div class="notice inline ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( substr( $message, $error ? 6 : 3 ) ) . '</p></div>';
		}
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige qué editar.
		if ( '' !== $edit ) {
			self::form( 'new' === $edit ? null : Offers::get( $edit ) );
			return;
		}
		echo '<p>' . esc_html__( 'En el carrito: una casilla en el pago que agrega el producto al MISMO pedido (sirve con cualquier forma de pago). Tras la compra: en la página de gracias, un pedido aparte con su propio pago (la compra no cambia; nada se cobra solo).', 'digitalisimo-store' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Nueva oferta', 'digitalisimo-store' ) . '</a></p>';
		$report = array();
		foreach ( Stats::report() as $row ) {
			$report[ $row['id'] ] = $row;
		}
		echo '<table class="widefat striped"><thead><tr><th>Oferta</th><th>Dónde</th><th>Producto y precio</th><th>Aceptada</th><th>Pagada</th><th>Ingreso</th><th>No, gracias</th><th></th></tr></thead><tbody>';
		$all = Offers::all( true );
		if ( ! $all ) {
			echo '<tr><td colspan="8">' . esc_html__( 'Todavía no hay ofertas.', 'digitalisimo-store' ) . '</td></tr>';
		}
		foreach ( $all as $offer ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $offer['product_id'] ) : null;
			$row     = isset( $report[ $offer['id'] ] ) ? $report[ $offer['id'] ] : array( 'accepted' => 0, 'paid' => 0, 'revenue' => 0, 'declined' => 0 );
			$state   = $offer['deleted'] ? 'En la papelera' : ( $offer['enabled'] ? 'Encendida' : 'Apagada' );
			echo '<tr><td><strong>' . esc_html( $offer['name'] ) . '</strong><br><small>' . esc_html( $state ) . '</small></td>';
			echo '<td>' . esc_html( 'cart' === $offer['type'] ? 'En el carrito' : 'Tras la compra' ) . '</td>';
			echo '<td>' . esc_html( $product ? $product->get_name() : '—' ) . ( $offer['quantity'] > 1 ? ' × ' . (int) $offer['quantity'] : '' ) . '<br>' . wp_kses_post( wc_price( Offers::unit_price( $offer, $product ) ) ) . '</td>';
			echo '<td>' . (int) $row['accepted'] . '</td><td>' . (int) $row['paid'] . '</td><td>' . wp_kses_post( wc_price( $row['revenue'] ) ) . '</td><td>' . (int) $row['declined'] . '</td><td>';
			if ( $offer['deleted'] ) {
				self::button( 'restore', $offer['id'], 'Restaurar' );
			} else {
				echo '<a href="' . esc_url( self::url( array( 'edit' => $offer['id'] ) ) ) . '">Editar</a> · ';
				self::button( 'toggle', $offer['id'], $offer['enabled'] ? 'Apagar' : 'Encender' );
				echo ' · ';
				self::button( 'delete', $offer['id'], 'A la papelera' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Pagada = el pedido está en proceso o completado (un OXXO, SPEI o transferencia en espera todavía no). Ingreso: el renglón sin IVA en las del carrito; el pedido aparte en las de tras la compra.', 'digitalisimo-store' ) . '</p>';
	}

	/** Un producto en un buscador por nombre (el de WooCommerce), con su nombre ya puesto. */
	private static function product_picker( $name, array $ids, $multiple ) {
		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
		echo '<select class="wc-product-search" style="width:100%;max-width:420px" name="' . esc_attr( $name . ( $multiple ? '[]' : '' ) ) . '"' . ( $multiple ? ' multiple="multiple"' : '' ) . ' data-placeholder="' . esc_attr__( 'Escribe el nombre del producto…', 'digitalisimo-store' ) . '" data-action="woocommerce_json_search_products_and_variations">';
		foreach ( $ids as $id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( $product ) {
				echo '<option value="' . (int) $id . '" selected>' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
			}
		}
		echo '</select>';
	}

	private static function form( $offer ) {
		$draft = get_transient( 'digitalisimo_store_offers_draft_' . get_current_user_id() );
		if ( is_array( $draft ) ) {
			delete_transient( 'digitalisimo_store_offers_draft_' . get_current_user_id() );
		}
		$o = is_array( $draft ) ? $draft + ( $offer ? $offer : array() ) : ( $offer ? $offer : array() );
		$o += array( 'name' => '', 'type' => 'cart', 'enabled' => true, 'product_id' => 0, 'quantity' => 1, 'discount_type' => 'none', 'discount_value' => '', 'title' => '', 'description' => '', 'triggers' => array(), 'campaign' => 0 );
		$o['triggers'] += array( 'products' => array(), 'categories' => array(), 'min_total' => '' );
		echo '<h2>' . esc_html( $offer ? 'Editar oferta' : 'Nueva oferta' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="save"><input type="hidden" name="offer_id" value="' . esc_attr( $offer ? $offer['id'] : '' ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th><label for="dso-name">Nombre (sólo lo ves tú)</label></th><td><input id="dso-name" class="regular-text" name="name" value="' . esc_attr( $o['name'] ) . '" required></td></tr>';
		echo '<tr><th>Dónde se ofrece</th><td><label><input type="radio" name="type" value="cart"' . checked( 'cart', $o['type'], false ) . '> En el carrito: una casilla en el pago, en el mismo pedido</label><br><label><input type="radio" name="type" value="after"' . checked( 'after', $o['type'], false ) . '> Tras la compra: en la página de gracias, con su propio pago</label></td></tr>';
		echo '<tr><th>Producto que se ofrece</th><td>';
		self::product_picker( 'product_id', $o['product_id'] ? array( (int) $o['product_id'] ) : array(), false );
		echo ' <label>Piezas <input type="number" min="1" max="100" name="quantity" value="' . (int) $o['quantity'] . '" style="width:5em"></label></td></tr>';
		echo '<tr><th>Descuento</th><td><select name="discount_type">';
		foreach ( array( 'none' => 'Sin descuento (precio normal)', 'percent' => 'Porcentaje', 'amount' => 'Pesos menos por pieza' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $value, $o['discount_type'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="text" inputmode="decimal" name="discount_value" value="' . esc_attr( (string) $o['discount_value'] ) . '" style="width:7em"><p class="description">Una oferta con descuento no acumula cupones de producto ni de porcentaje.</p></td></tr>';
		echo '<tr><th><label for="dso-title">Título para el cliente</label></th><td><input id="dso-title" class="regular-text" name="title" value="' . esc_attr( $o['title'] ) . '" placeholder="¡Agrégalo a tu pedido!"></td></tr>';
		echo '<tr><th><label for="dso-desc">Texto para el cliente</label></th><td><textarea id="dso-desc" class="large-text" rows="2" name="description">' . esc_textarea( $o['description'] ) . '</textarea></td></tr>';
		echo '<tr><th>A quién se le ofrece</th><td><p>Si el carrito o el pedido trae alguno de estos productos (vacío: a todos):</p>';
		self::product_picker( 'trigger_products', (array) $o['triggers']['products'], true );
		$cats = function_exists( 'get_terms' ) ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 300 ) ) : array();
		if ( is_array( $cats ) && $cats ) {
			echo '<p>…o de estas categorías:</p><div style="max-height:160px;overflow:auto;border:1px solid #c3c4c7;padding:6px 10px;max-width:420px">';
			foreach ( $cats as $cat ) {
				echo '<label style="display:block"><input type="checkbox" name="trigger_categories[]" value="' . (int) $cat->term_id . '"' . ( in_array( (int) $cat->term_id, array_map( 'intval', (array) $o['triggers']['categories'] ), true ) ? ' checked' : '' ) . '> ' . esc_html( $cat->name ) . '</label>';
			}
			echo '</div>';
		}
		echo '<p><label>Desde un monto de productos de <input type="text" inputmode="decimal" name="min_total" value="' . esc_attr( (string) $o['triggers']['min_total'] ) . '" style="width:7em"> (vacío: cualquier monto)</label></p></td></tr>';
		$campaigns = function_exists( 'get_terms' ) && function_exists( 'taxonomy_exists' ) && taxonomy_exists( 'coupon_campaign' ) ? get_terms( array( 'taxonomy' => 'coupon_campaign', 'hide_empty' => false ) ) : array();
		if ( is_array( $campaigns ) && $campaigns ) {
			echo '<tr><th>Campaña</th><td><select name="campaign"><option value="0">Ninguna</option>';
			foreach ( $campaigns as $campaign ) {
				echo '<option value="' . (int) $campaign->term_id . '"' . selected( (int) $campaign->term_id, (int) $o['campaign'], false ) . '>' . esc_html( $campaign->name ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '<tr><th>Encendida</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( ! empty( $o['enabled'] ), true, false ) . '> Se ofrece a los clientes</label></td></tr>';
		echo '</tbody></table><p><button type="submit" class="button button-primary">Guardar</button> <a class="button" href="' . esc_url( self::url() ) . '">Volver</a></p></form>';
	}
}
