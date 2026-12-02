<?php
/**
 * Complementos en la ficha del producto: los campos antes del botón «Añadir al carrito» (también en la ficha armada con
 * DIGITALÍSIMO Elements, que usa el mismo formulario de WooCommerce) con su precio y el total en vivo.
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Display {
	/** @var bool */
	private static $initialized = false;

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'fields' ), 10 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		wp_register_script( 'digitalisimo-store-addons', plugins_url( 'assets/addons.js', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION, true );
		wp_register_style( 'digitalisimo-store-addons', false, array(), DIGITALISIMO_STORE_VERSION );
		wp_add_inline_style( 'digitalisimo-store-addons', '.digitalisimo-addons{margin:0 0 1em}.digitalisimo-addon{margin:0 0 .8em}.digitalisimo-addon label{display:block;font-weight:600}.digitalisimo-addon .digitalisimo-addon-choice{font-weight:400}.digitalisimo-addon input[type=text],.digitalisimo-addon input[type=number],.digitalisimo-addon input[type=date],.digitalisimo-addon textarea,.digitalisimo-addon select{width:100%;max-width:28em}.digitalisimo-addons-total{font-weight:600}' );
	}

	/** Precio con el formato de la tienda (sin HTML). */
	private static function money( $amount ) {
		return wp_strip_all_tags( html_entity_decode( wc_price( $amount ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** @var \WC_Product|null Producto de la ficha (para mostrar los montos con o sin IVA, como la tienda). */
	private static $product = null;

	/** Un monto del dueño como lo muestra la tienda en la ficha (con o sin IVA, según sus ajustes y el IVA del producto). */
	private static function shown( $amount ) {
		$amount = (float) $amount;
		if ( 0.0 === $amount || ! is_object( self::$product ) || ! function_exists( 'wc_get_price_to_display' ) ) {
			return $amount;
		}
		$value = (float) wc_get_price_to_display( self::$product, array( 'qty' => 1, 'price' => abs( $amount ) ) );
		return $amount < 0 ? -$value : $value;
	}

	private static function price_note( $amount, $type ) {
		if ( ! $amount ) {
			return '';
		}
		if ( 'percentage_based' === $type ) {
			return sprintf( ' (%s%s %%)', $amount > 0 ? '+' : '', wc_format_localized_decimal( $amount ) );
		}
		return sprintf( ' (%s%s%s)', $amount > 0 ? '+' : '', self::money( self::shown( $amount ) ), 'flat_fee' === $type ? ' una vez' : '' );
	}

	/** Precio para el total en vivo: un porcentaje queda igual (se aplica al precio mostrado); un monto, con su IVA. */
	private static function data_price( $amount, $type ) {
		return 'percentage_based' === $type ? (float) $amount : round( self::shown( $amount ), 6 );
	}

	/** Los campos del producto actual. */
	public static function fields() {
		global $product;
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$addons = Groups::for_product( $product->get_id() );
		if ( ! $addons ) {
			return;
		}
		self::$product = $product;
		wp_enqueue_script( 'digitalisimo-store-addons' );
		wp_enqueue_style( 'digitalisimo-store-addons' );
		$price = (float) wc_get_price_to_display( $product );
		echo '<div class="digitalisimo-addons" data-digitalisimo-addons data-base="' . esc_attr( $price ) . '" data-decimals="' . esc_attr( wc_get_price_decimals() ) . '" data-symbol="' . esc_attr( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) . '" data-thousand="' . esc_attr( wc_get_price_thousand_separator() ) . '" data-decimal="' . esc_attr( wc_get_price_decimal_separator() ) . '">';
		$has_file = false;
		foreach ( $addons as $addon ) {
			$has_file = $has_file || 'file_upload' === $addon['type'];
			self::field( $addon );
		}
		echo '<p class="digitalisimo-addons-summary" aria-live="polite">' . esc_html__( 'Complementos', 'digitalisimo-store' ) . ': <span class="digitalisimo-addons-extra">' . esc_html( self::money( 0 ) ) . '</span> · ' . esc_html__( 'Total', 'digitalisimo-store' ) . ': <span class="digitalisimo-addons-total">' . esc_html( self::money( $price ) ) . '</span></p>';
		echo '</div>';
		if ( $has_file ) {
			// El formulario de la ficha necesita enviar archivos.
			echo '<script>(function(s){var f=s&&s.closest("form");if(f){f.setAttribute("enctype","multipart/form-data");}})(document.currentScript);</script>';
		}
	}

	/** Un campo. Los nombres son los del original (addon-<field_name>), así los formularios en caché siguen sirviendo. */
	private static function field( array $addon ) {
		$name     = 'addon-' . $addon['field_name'];
		$id       = 'digi-addon-' . preg_replace( '/[^a-z0-9-]/i', '', $addon['field_name'] );
		$required = ! empty( $addon['required'] ) ? ' required' : '';
		$star     = ! empty( $addon['required'] ) ? ' <abbr class="required" title="' . esc_attr__( 'obligatorio', 'digitalisimo-store' ) . '">*</abbr>' : '';
		$data     = ' data-type="' . esc_attr( $addon['type'] ) . '" data-price="' . esc_attr( ! empty( $addon['adjust_price'] ) && 'custom_price' !== $addon['type'] ? self::data_price( $addon['price'], $addon['price_type'] ) : 0 ) . '" data-price-type="' . esc_attr( $addon['price_type'] ) . '"';
		echo '<div class="digitalisimo-addon digitalisimo-addon-' . esc_attr( $addon['type'] ) . '"' . $data . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba.
		if ( 'heading' === $addon['type'] ) {
			echo '<h3>' . esc_html( $addon['name'] ) . '</h3>';
			if ( ! empty( $addon['description_enable'] ) && '' !== $addon['description'] ) {
				echo '<p>' . wp_kses_post( $addon['description'] ) . '</p>';
			}
			echo '</div>';
			return;
		}
		$own_price = in_array( $addon['type'], array( 'custom_text', 'custom_textarea', 'datepicker', 'file_upload', 'input_multiplier' ), true ) && ! empty( $addon['adjust_price'] ) ? self::price_note( $addon['price'], $addon['price_type'] ) : '';
		$title     = esc_html( $addon['name'] ) . esc_html( $own_price ) . $star;
		$is_group  = in_array( $addon['type'], array( 'checkbox' ), true ) || ( 'multiple_choice' === $addon['type'] && 'select' !== $addon['display'] );
		echo $is_group ? '<fieldset><legend>' . $title . '</legend>' : '<label for="' . esc_attr( $id ) . '">' . $title . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba.
		if ( ! empty( $addon['description_enable'] ) && '' !== $addon['description'] ) {
			echo '<p class="digitalisimo-addon-description">' . wp_kses_post( $addon['description'] ) . '</p>';
		}
		$placeholder = '' !== $addon['placeholder'] ? ' placeholder="' . esc_attr( $addon['placeholder'] ) . '"' : '';
		switch ( $addon['type'] ) {
			case 'multiple_choice':
				if ( 'select' === $addon['display'] ) {
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $required . '><option value="">' . esc_html__( 'Elige una opción', 'digitalisimo-store' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					foreach ( $addon['options'] as $i => $option ) {
						if ( ! empty( $option['visibility'] ) ) {
							echo '<option value="' . esc_attr( $i ) . '" data-price="' . esc_attr( self::data_price( $option['price'], $option['price_type'] ) ) . '" data-price-type="' . esc_attr( $option['price_type'] ) . '"' . selected( (string) $addon['default'], (string) $i, false ) . '>' . esc_html( $option['label'] . self::price_note( $option['price'], $option['price_type'] ) ) . '</option>';
						}
					}
					echo '</select>';
					break;
				}
				// Opción única (o con imágenes).
				foreach ( $addon['options'] as $i => $option ) {
					if ( empty( $option['visibility'] ) ) {
						continue;
					}
					$image = 'images' === $addon['display'] && $option['image'] ? wp_get_attachment_image( (int) $option['image'], 'thumbnail' ) : '';
					echo '<label class="digitalisimo-addon-choice"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $i ) . '" data-price="' . esc_attr( self::data_price( $option['price'], $option['price_type'] ) ) . '" data-price-type="' . esc_attr( $option['price_type'] ) . '"' . $required . checked( (string) $addon['default'], (string) $i, false ) . '> ' . $image . esc_html( $option['label'] . self::price_note( $option['price'], $option['price_type'] ) ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				break;
			case 'checkbox':
				$defaults = array_map( 'trim', explode( ',', (string) $addon['default'] ) );
				foreach ( $addon['options'] as $i => $option ) {
					if ( ! empty( $option['visibility'] ) ) {
						echo '<label class="digitalisimo-addon-choice"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $i ) . '" data-price="' . esc_attr( self::data_price( $option['price'], $option['price_type'] ) ) . '" data-price-type="' . esc_attr( $option['price_type'] ) . '"' . ( in_array( (string) $i, $defaults, true ) ? ' checked' : '' ) . '> ' . esc_html( $option['label'] . self::price_note( $option['price'], $option['price_type'] ) ) . '</label>';
					}
				}
				break;
			case 'custom_textarea':
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="3"' . ( ! empty( $addon['restrictions'] ) && $addon['max'] > 0 ? ' maxlength="' . esc_attr( $addon['max'] ) . '"' : '' ) . $required . $placeholder . '></textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'input_multiplier':
				echo '<input type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( ! empty( $addon['restrictions'] ) ? $addon['min'] : 0 ) . '"' . ( ! empty( $addon['restrictions'] ) && $addon['max'] > 0 ? ' max="' . esc_attr( $addon['max'] ) . '"' : '' ) . ' step="1" value="' . esc_attr( $addon['default'] ) . '"' . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'custom_price':
				echo '<input type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( ! empty( $addon['restrictions'] ) ? $addon['min'] : 0 ) . '"' . ( ! empty( $addon['restrictions'] ) && $addon['max'] > 0 ? ' max="' . esc_attr( $addon['max'] ) . '"' : '' ) . ' step="0.01" value="' . esc_attr( $addon['default'] ) . '"' . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'datepicker':
				echo '<input type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'file_upload':
				echo '<input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"' . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			default:
				echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( ! empty( $addon['restrictions'] ) && $addon['max'] > 0 ? ' maxlength="' . esc_attr( $addon['max'] ) . '"' : '' ) . ( 'email' === $addon['restrictions_type'] ? ' inputmode="email"' : '' ) . $required . $placeholder . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo $is_group ? '</fieldset>' : '';
		echo '</div>';
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
	}
}
