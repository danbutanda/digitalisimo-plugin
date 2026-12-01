<?php
/**
 * Escritorio del módulo «Códigos QR por pedido»: la pestaña Digitalisimo → Tienda → Códigos (tipo, colores, dónde se
 * muestra y el escáner) y el cuadro «Código del pedido» en la pantalla del pedido, con la entrada o salida.
 */
namespace Digitalisimo\Store\Codes;

use Digitalisimo\Store\Admin as Store_Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const ACTION = 'digitalisimo_store_codes_save';
	const NONCE  = 'digitalisimo_store_code_box';

	public static function init() {
		add_filter( 'digitalisimo_store_admin_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_box' ), 40, 2 );
	}

	public static function tab( $tabs ) {
		$tabs['codes'] = array( 'label' => 'Códigos', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	public static function render() {
		$settings = Codes::settings();
		$message  = get_transient( 'digitalisimo_store_codes_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_store_codes_msg_' . get_current_user_id() );
			echo '<div class="notice inline notice-success"><p>' . esc_html( $message ) . '</p></div>';
		}
		echo '<h2>' . esc_html__( 'Códigos por pedido', 'digitalisimo-store' ) . '</h2>';
		echo '<p>' . esc_html__( 'Cada pedido lleva un código único para recogerlo o para validar la entrada. El cliente lo recibe en su correo y lo ve en Mi cuenta; tú lo escaneas con el escáner.', 'digitalisimo-store' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="digi-codes-type">' . esc_html__( 'Tipo de código', 'digitalisimo-store' ) . '</label></th><td><select id="digi-codes-type" name="type">';
		foreach ( array( 'qr' => 'Código QR (se lee con la cámara del teléfono)', 'code128' => 'Código de barras (para lectores de una línea)' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $settings['type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Colores', 'digitalisimo-store' ) . '</th><td><label>' . esc_html__( 'Código', 'digitalisimo-store' ) . ' <input type="color" name="foreground" value="' . esc_attr( $settings['foreground'] ) . '"></label> <label>' . esc_html__( 'Fondo', 'digitalisimo-store' ) . ' <input type="color" name="background" value="' . esc_attr( $settings['background'] ) . '"></label><p class="description">' . esc_html__( 'Deja buen contraste (código oscuro sobre fondo claro) para que se lea bien.', 'digitalisimo-store' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Dónde se muestra', 'digitalisimo-store' ) . '</th><td>';
		echo '<label><input type="checkbox" name="emails" value="1"' . checked( $settings['emails'], true, false ) . '> ' . esc_html__( 'En los correos del pedido', 'digitalisimo-store' ) . '</label><br>';
		echo '<label><input type="checkbox" name="account" value="1"' . checked( $settings['account'], true, false ) . '> ' . esc_html__( 'En la página de gracias y en Mi cuenta', 'digitalisimo-store' ) . '</label><br>';
		echo '<label><input type="checkbox" name="paid_only" value="1"' . checked( $settings['paid_only'], true, false ) . '> ' . esc_html__( 'Sólo cuando el pedido está pagado (recomendado: así nadie recoge un pedido sin pagar)', 'digitalisimo-store' ) . '</label>';
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Guardar', 'digitalisimo-store' ) );
		echo '</form>';
		echo '<h2>' . esc_html__( 'Escáner', 'digitalisimo-store' ) . '</h2>';
		echo '<p>' . esc_html__( 'Crea una página privada con este texto y ábrela en el teléfono o en la computadora del mostrador:', 'digitalisimo-store' ) . ' <code>[' . esc_html( Runtime::SHORTCODE ) . ']</code></p>';
		echo '<p>' . esc_html__( 'Sólo el personal de la tienda la puede usar. Con un lector de códigos basta con escanear; en el teléfono puedes usar la cámara.', 'digitalisimo-store' ) . '</p>';
		echo Runtime::scanner(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado y escapado en Runtime.
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar los códigos.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'qr';
		Codes::save_settings(
			array(
				'type'       => in_array( $type, array( 'qr', 'code128' ), true ) ? $type : 'qr',
				'foreground' => isset( $_POST['foreground'] ) ? sanitize_text_field( wp_unslash( $_POST['foreground'] ) ) : '#000000',
				'background' => isset( $_POST['background'] ) ? sanitize_text_field( wp_unslash( $_POST['background'] ) ) : '#ffffff',
				'emails'     => ! empty( $_POST['emails'] ),
				'account'    => ! empty( $_POST['account'] ),
				'paid_only'  => ! empty( $_POST['paid_only'] ),
			)
		);
		set_transient( 'digitalisimo_store_codes_msg_' . get_current_user_id(), 'Listo: los códigos quedaron guardados.', MINUTE_IN_SECONDS );
		wp_safe_redirect( Store_Admin::url( array( 'tab' => 'codes' ) ) );
		exit;
	}

	/** Cuadro «Código del pedido» (pedidos con o sin las tablas propias de WooCommerce). */
	public static function meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'digitalisimo-store-code', __( 'Código del pedido', 'digitalisimo-store' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	/** @param \WC_Order|\WP_Post $object Pedido. */
	public static function render_box( $object ) {
		$order = $object instanceof \WP_Post ? wc_get_order( $object->ID ) : $object;
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}
		$code = Codes::ensure( $order );
		if ( '' === $code ) {
			echo '<p>' . esc_html__( 'El código se está creando: recarga la página.', 'digitalisimo-store' ) . '</p>';
			return;
		}
		$settings = Codes::settings();
		echo '<div style="text-align:center">' . Image::svg( $code, $settings['type'], $settings['foreground'], $settings['background'], 'Código del pedido' ) . '<p style="font-family:monospace;font-size:14px">' . esc_html( $code ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG armado y escapado en Image.
		$checked = (string) $order->get_meta( Codes::CHECKED );
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<p><label for="digi-code-checked">' . esc_html__( 'Entrada', 'digitalisimo-store' ) . '</label><br><select id="digi-code-checked" name="digitalisimo_code_checked">';
		foreach ( array( '' => 'Sin registrar', 'yes' => 'Dentro (entró)', 'no' => 'Salió' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $checked, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><input type="hidden" name="digitalisimo_code_checked_was" value="' . esc_attr( $checked ) . '"></p>';
		if ( ! Codes::visible( $order ) ) {
			echo '<p class="description">' . esc_html__( 'El cliente todavía no lo ve: el pedido no está pagado.', 'digitalisimo-store' ) . '</p>';
		}
	}

	/**
	 * Guarda la entrada elegida en el cuadro (con el pedido).
	 *
	 * @param int   $order_id Pedido.
	 * @param mixed $post     Entrada o pedido.
	 */
	public static function save_box( $order_id, $post = null ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST['digitalisimo_code_checked'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$value = sanitize_key( wp_unslash( $_POST['digitalisimo_code_checked'] ) );
		$was   = isset( $_POST['digitalisimo_code_checked_was'] ) ? sanitize_key( wp_unslash( $_POST['digitalisimo_code_checked_was'] ) ) : '';
		// Sólo si la persona cambió la lista: si el escáner registró algo mientras el pedido estaba abierto, guardar el
		// pedido por otra razón no lo borra.
		if ( $value === $was ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! in_array( $value, array( '', 'yes', 'no' ), true ) || $value === (string) $order->get_meta( Codes::CHECKED ) ) {
			return;
		}
		if ( '' === $value ) {
			$order->delete_meta_data( Codes::CHECKED );
		} else {
			$order->update_meta_data( Codes::CHECKED, $value );
		}
		$order->save_meta_data();
		$order->add_order_note( 'Entrada del código cambiada a mano: ' . ( 'yes' === $value ? 'dentro' : ( 'no' === $value ? 'salió' : 'sin registrar' ) ) . '.' );
	}
}
