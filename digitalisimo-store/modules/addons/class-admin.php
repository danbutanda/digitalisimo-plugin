<?php
/**
 * Escritorio de «Complementos de producto»: la pestaña «Complementos» en el editor de cada producto y, en Digitalisimo →
 * Tienda → Complementos, los grupos para toda la tienda o por categoría (se eligen por su nombre, sin IDs), con la
 * papelera y el registro de cambios con deshacer.
 */
namespace Digitalisimo\Store\Addons;

use Digitalisimo\Store\Admin as Store_Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const ACTION = 'digitalisimo_store_addons';
	const NONCE  = 'digitalisimo_store_addons_product';

	public static function init() {
		add_filter( 'digitalisimo_store_admin_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'product_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'product_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product' ), 20, 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		wp_register_script( 'digitalisimo-store-addons-admin', plugins_url( 'assets/addons-admin.js', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION, true );
	}

	/* ---------------------------------------------------------------- Editor de campos (compartido) */

	/**
	 * El editor de una lista de complementos: un bloque por campo, con sus opciones; «Agregar» copia la plantilla.
	 *
	 * @param array $addons Campos.
	 */
	public static function editor( array $addons ) {
		wp_enqueue_script( 'digitalisimo-store-addons-admin' );
		echo '<div class="digitalisimo-addons-editor" data-digitalisimo-addons-editor>';
		echo '<div class="digitalisimo-addons-list">';
		foreach ( array_values( $addons ) as $i => $addon ) {
			self::addon_block( $addon, (string) $i );
		}
		echo '</div><p><button type="button" class="button" data-add-addon>' . esc_html__( 'Agregar un complemento', 'digitalisimo-store' ) . '</button></p>';
		echo '<template data-addon-template>';
		self::addon_block( array(), '__i__' );
		echo '</template><template data-option-template>';
		self::option_row( array(), '__i__', '__j__' );
		echo '</template></div>';
	}

	private static function addon_block( array $addon, $i ) {
		$addon += array( 'id' => '', 'name' => '', 'type' => 'multiple_choice', 'display' => 'select', 'required' => 0, 'description' => '', 'price_type' => 'quantity_based', 'price' => '', 'adjust_price' => 0, 'min' => '', 'max' => '', 'options' => array( array() ), 'restrictions_type' => 'any_text', 'placeholder' => '' );
		$p = 'digitalisimo_addons[' . $i . ']';
		echo '<fieldset class="digitalisimo-addon-block" style="border:1px solid #c3c4c7;padding:12px;margin:0 0 12px;background:#fff">';
		echo '<input type="hidden" name="' . esc_attr( $p ) . '[id]" value="' . esc_attr( $addon['id'] ) . '">';
		// Lo que el editor no muestra se conserva tal cual al guardar.
		foreach ( array( 'placeholder', 'default', 'title_format' ) as $keep ) {
			echo '<input type="hidden" name="' . esc_attr( $p ) . '[' . esc_attr( $keep ) . ']" value="' . esc_attr( isset( $addon[ $keep ] ) ? $addon[ $keep ] : '' ) . '">';
		}
		echo '<p><label>' . esc_html__( 'Nombre que ve el cliente', 'digitalisimo-store' ) . '<br><input type="text" class="regular-text" name="' . esc_attr( $p ) . '[name]" value="' . esc_attr( $addon['name'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Tipo', 'digitalisimo-store' ) . '<br><select name="' . esc_attr( $p ) . '[type]" data-addon-type>';
		foreach ( Fields::TYPE_LABELS as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $addon['type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label data-for-types="multiple_choice">' . esc_html__( 'Cómo se ve', 'digitalisimo-store' ) . ' <select name="' . esc_attr( $p ) . '[display]">';
		foreach ( array( 'select' => 'Lista desplegable', 'radiobutton' => 'Botones de opción', 'images' => 'Con imágenes' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $addon['display'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><input type="checkbox" name="' . esc_attr( $p ) . '[required]" value="1"' . checked( ! empty( $addon['required'] ), true, false ) . '> ' . esc_html__( 'Obligatorio', 'digitalisimo-store' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Descripción (opcional)', 'digitalisimo-store' ) . '<br><input type="text" class="large-text" name="' . esc_attr( $p ) . '[description]" value="' . esc_attr( $addon['description'] ) . '"></label></p>';
		// Precio del campo (texto, número, fecha, archivo).
		echo '<p data-for-types="custom_text custom_textarea input_multiplier datepicker file_upload"><label>' . esc_html__( 'Precio (vacío o 0: sin costo)', 'digitalisimo-store' ) . ' <input type="text" inputmode="decimal" size="8" name="' . esc_attr( $p ) . '[price]" value="' . esc_attr( ! empty( $addon['adjust_price'] ) ? $addon['price'] : '' ) . '"></label> ';
		self::price_type_select( $p . '[price_type]', $addon['price_type'] );
		echo '</p>';
		echo '<p data-for-types="custom_text custom_textarea input_multiplier custom_price"><label>' . esc_html__( 'Mínimo', 'digitalisimo-store' ) . ' <input type="number" min="0" step="any" style="width:7em" name="' . esc_attr( $p ) . '[min]" value="' . esc_attr( $addon['min'] ? $addon['min'] : '' ) . '"></label> <label>' . esc_html__( 'Máximo', 'digitalisimo-store' ) . ' <input type="number" min="0" step="any" style="width:7em" name="' . esc_attr( $p ) . '[max]" value="' . esc_attr( $addon['max'] ? $addon['max'] : '' ) . '"></label> <span class="description">' . esc_html__( 'Letras en los textos, monto o cantidad en los números.', 'digitalisimo-store' ) . '</span></p>';
		echo '<p data-for-types="custom_text"><label>' . esc_html__( 'Qué se puede escribir', 'digitalisimo-store' ) . ' <select name="' . esc_attr( $p ) . '[restrictions_type]">';
		foreach ( array( 'any_text' => 'Cualquier texto', 'only_letters' => 'Sólo letras', 'only_numbers' => 'Sólo números', 'only_letters_numbers' => 'Letras y números', 'email' => 'Un correo' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $addon['restrictions_type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		// Opciones (lista y casillas).
		echo '<div data-for-types="multiple_choice checkbox"><p><strong>' . esc_html__( 'Opciones', 'digitalisimo-store' ) . '</strong></p><div class="digitalisimo-addon-options">';
		foreach ( array_values( $addon['options'] ) as $j => $option ) {
			self::option_row( (array) $option, $i, (string) $j );
		}
		echo '</div><p><button type="button" class="button button-small" data-add-option>' . esc_html__( 'Agregar opción', 'digitalisimo-store' ) . '</button></p></div>';
		echo '<p><button type="button" class="button-link button-link-delete" data-remove-addon>' . esc_html__( 'Quitar este complemento', 'digitalisimo-store' ) . '</button> · <button type="button" class="button-link" data-move-up>' . esc_html__( 'Subir', 'digitalisimo-store' ) . '</button></p>';
		echo '</fieldset>';
	}

	private static function option_row( array $option, $i, $j ) {
		$option += array( 'label' => '', 'price' => '', 'price_type' => 'quantity_based', 'image' => '', 'visibility' => 1 );
		$p = 'digitalisimo_addons[' . $i . '][options][' . $j . ']';
		echo '<p class="digitalisimo-addon-option"><input type="text" placeholder="' . esc_attr__( 'Nombre de la opción', 'digitalisimo-store' ) . '" name="' . esc_attr( $p ) . '[label]" value="' . esc_attr( $option['label'] ) . '"> <input type="text" inputmode="decimal" size="8" placeholder="' . esc_attr__( 'Precio', 'digitalisimo-store' ) . '" name="' . esc_attr( $p ) . '[price]" value="' . esc_attr( '' !== $option['price'] && 0.0 !== (float) $option['price'] ? $option['price'] : '' ) . '"> ';
		self::price_type_select( $p . '[price_type]', $option['price_type'] );
		$visible = ! isset( $option['visibility'] ) || ( 0 !== $option['visibility'] && '0' !== $option['visibility'] );
		echo '<input type="hidden" name="' . esc_attr( $p ) . '[image]" value="' . esc_attr( $option['image'] ) . '"><input type="hidden" name="' . esc_attr( $p ) . '[visibility]" value="' . ( $visible ? '1' : '0' ) . '" data-visibility> <label><input type="checkbox" data-visibility-toggle' . ( $visible ? '' : ' checked' ) . '> ' . esc_html__( 'Oculta', 'digitalisimo-store' ) . '</label> <button type="button" class="button-link button-link-delete" data-remove-option aria-label="' . esc_attr__( 'Quitar opción', 'digitalisimo-store' ) . '">×</button></p>';
	}

	private static function price_type_select( $name, $current ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( Fields::PRICE_LABELS as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Lo enviado por el editor, en el formato guardado (lo vacío se descarta).
	 *
	 * @param mixed $posted $_POST['digitalisimo_addons'].
	 * @return array
	 */
	public static function from_post( $posted ) {
		$out = array();
		foreach ( is_array( $posted ) ? $posted : array() as $raw ) {
			if ( ! is_array( $raw ) || '' === trim( (string) ( isset( $raw['name'] ) ? $raw['name'] : '' ) ) ) {
				continue;
			}
			$raw['adjust_price'] = isset( $raw['price'] ) && '' !== trim( (string) $raw['price'] ) && 0.0 !== (float) str_replace( ',', '.', (string) $raw['price'] ) ? 1 : 0;
			$raw['restrictions'] = ( isset( $raw['min'] ) && '' !== $raw['min'] ) || ( isset( $raw['max'] ) && '' !== $raw['max'] ) ? 1 : 0;
			if ( isset( $raw['options'] ) && is_array( $raw['options'] ) ) {
				$raw['options'] = array_values( array_filter( $raw['options'], static function ( $o ) { return is_array( $o ) && isset( $o['label'] ) && '' !== trim( (string) $o['label'] ); } ) );
			}
			if ( ! in_array( isset( $raw['type'] ) ? $raw['type'] : '', array( 'multiple_choice', 'checkbox' ), true ) ) {
				unset( $raw['options'] );
			}
			$out[] = $raw;
		}
		return $out;
	}

	/* ---------------------------------------------------------------- Producto */

	public static function product_tab( $tabs ) {
		$tabs['digitalisimo_addons'] = array( 'label' => __( 'Complementos', 'digitalisimo-store' ), 'target' => 'digitalisimo_addons_panel', 'class' => array(), 'priority' => 75 );
		return $tabs;
	}

	public static function product_panel() {
		global $post;
		$product = $post ? wc_get_product( $post->ID ) : null;
		$addons  = $product ? Groups::product_addons( $product->get_id() ) : array();
		echo '<div id="digitalisimo_addons_panel" class="panel woocommerce_options_panel hidden" style="padding:12px">';
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<p>' . esc_html__( 'Campos extra que el cliente llena o elige antes de agregar este producto, con su costo. Se suman al precio del producto (con su IVA).', 'digitalisimo-store' ) . '</p>';
		self::editor( $addons );
		echo '<p><label><input type="checkbox" name="digitalisimo_addons_exclude_global" value="1"' . checked( $product && '1' === (string) $product->get_meta( Groups::EXCLUDE ), true, false ) . '> ' . esc_html__( 'No usar en este producto los grupos de complementos de toda la tienda', 'digitalisimo-store' ) . '</label></p>';
		echo '</div>';
	}

	public static function save_product( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) || ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}
		$posted = isset( $_POST['digitalisimo_addons'] ) ? wp_unslash( $_POST['digitalisimo_addons'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fields::normalize limpia cada valor.
		$result = Groups::set_product( $post_id, self::from_post( $posted ), ! empty( $_POST['digitalisimo_addons_exclude_global'] ) );
		if ( is_wp_error( $result ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( 'Complementos: ' . $result->get_error_message() );
		}
	}

	/* ---------------------------------------------------------------- Tienda → Complementos */

	public static function tab( $tabs ) {
		$tabs['addons'] = array( 'label' => 'Complementos', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	public static function render() {
		$message = get_transient( 'digitalisimo_store_addons_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_store_addons_msg_' . get_current_user_id() );
			$error = 0 === strpos( $message, 'error:' );
			echo '<div class="notice inline ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( substr( $message, $error ? 6 : 3 ) ) . '</p></div>';
		}
		$edit = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige qué editar.
		if ( '' !== $edit ) {
			self::group_form( 'new' === $edit ? null : Groups::group( (int) $edit ) );
			return;
		}
		echo '<h2>' . esc_html__( 'Grupos de complementos', 'digitalisimo-store' ) . ' <a class="page-title-action" href="' . esc_url( Store_Admin::url( array( 'tab' => 'addons', 'group' => 'new' ) ) ) . '">' . esc_html__( 'Agregar grupo', 'digitalisimo-store' ) . '</a></h2>';
		echo '<p>' . esc_html__( 'Un grupo agrega los mismos campos a todos los productos o a los de unas categorías. Los campos de un solo producto se editan en la pestaña «Complementos» de ese producto.', 'digitalisimo-store' ) . '</p>';
		$groups = Groups::groups( true );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Grupo', 'digitalisimo-store' ) . '</th><th>' . esc_html__( 'Aplica a', 'digitalisimo-store' ) . '</th><th>' . esc_html__( 'Campos', 'digitalisimo-store' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $groups ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Todavía no hay grupos.', 'digitalisimo-store' ) . '</td></tr>';
		}
		foreach ( $groups as $group ) {
			$names = array();
			foreach ( $group['categories'] as $term_id ) {
				$term    = get_term( $term_id, 'product_cat' );
				$names[] = $term && ! is_wp_error( $term ) ? $term->name : '#' . $term_id;
			}
			echo '<tr><td>' . esc_html( $group['name'] ) . ( 'trash' === $group['status'] ? ' <em>(' . esc_html__( 'en la papelera', 'digitalisimo-store' ) . ')</em>' : '' ) . '</td><td>' . esc_html( $group['all_products'] ? 'Todos los productos' : implode( ', ', $names ) ) . '</td><td>' . esc_html( (string) count( $group['addons'] ) ) . '</td><td>';
			if ( 'trash' === $group['status'] ) {
				self::action_button( 'restore', $group['id'], __( 'Restaurar', 'digitalisimo-store' ) );
			} else {
				echo '<a class="button button-small" href="' . esc_url( Store_Admin::url( array( 'tab' => 'addons', 'group' => $group['id'] ) ) ) . '">' . esc_html__( 'Editar', 'digitalisimo-store' ) . '</a> ';
				self::action_button( 'delete', $group['id'], __( 'Mandar a la papelera', 'digitalisimo-store' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		$changes = array_slice( Groups::changes(), 0, 10 );
		if ( $changes ) {
			echo '<h3>' . esc_html__( 'Últimos cambios', 'digitalisimo-store' ) . '</h3><ul>';
			$verbs = array( 'create' => 'Grupo creado', 'update' => 'Grupo editado', 'delete' => 'Grupo a la papelera', 'restore' => 'Grupo restaurado', 'assign' => 'Complementos del producto cambiados' );
			foreach ( $changes as $change ) {
				echo '<li>' . esc_html( ( isset( $verbs[ $change['action'] ] ) ? $verbs[ $change['action'] ] : $change['action'] ) . ' · ' . get_date_from_gmt( str_replace( array( 'T', 'Z' ), array( ' ', '' ), $change['time'] ), 'Y-m-d H:i' ) ) . ' ';
				if ( ! $change['undone'] ) {
					self::action_button( 'undo', $change['change_id'], __( 'Deshacer', 'digitalisimo-store' ) );
				} else {
					echo '<em>' . esc_html__( 'deshecho', 'digitalisimo-store' ) . '</em>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
	}

	private static function action_button( $do, $id, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="target" value="' . esc_attr( $id ) . '"><button type="submit" class="button button-small">' . esc_html( $label ) . '</button></form>';
	}

	private static function group_form( $group ) {
		$group = $group ? $group : array( 'id' => 0, 'name' => '', 'priority' => 10, 'all_products' => true, 'categories' => array(), 'addons' => array() );
		echo '<h2>' . esc_html( $group['id'] ? 'Editar grupo' : 'Nuevo grupo de complementos' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="save"><input type="hidden" name="target" value="' . esc_attr( $group['id'] ) . '">';
		echo '<p><label>' . esc_html__( 'Nombre del grupo (sólo lo ves tú)', 'digitalisimo-store' ) . '<br><input type="text" class="regular-text" name="name" value="' . esc_attr( $group['name'] ) . '" required></label></p>';
		echo '<p><label><input type="radio" name="all_products" value="1"' . checked( $group['all_products'], true, false ) . '> ' . esc_html__( 'Todos los productos', 'digitalisimo-store' ) . '</label><br><label><input type="radio" name="all_products" value="0"' . checked( $group['all_products'], false, false ) . '> ' . esc_html__( 'Sólo los productos de estas categorías:', 'digitalisimo-store' ) . '</label></p>';
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 500 ) );
		echo '<div style="max-height:180px;overflow:auto;border:1px solid #dcdcde;padding:8px;background:#fff;max-width:30em">';
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			echo '<label style="display:block"><input type="checkbox" name="categories[]" value="' . esc_attr( $term->term_id ) . '"' . checked( in_array( (int) $term->term_id, $group['categories'], true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}
		echo '</div>';
		echo '<p><label>' . esc_html__( 'Orden respecto a los campos del producto', 'digitalisimo-store' ) . ' <select name="priority">';
		foreach ( array( 5 => 'Antes de los del producto', 10 => 'Después de los del producto', 20 => 'Al final' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $group['priority'] <= 5 ? 5 : ( $group['priority'] <= 10 ? 10 : 20 ), $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		self::editor( $group['addons'] );
		submit_button( __( 'Guardar grupo', 'digitalisimo-store' ) );
		echo '</form>';
	}

	public static function handle() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar los complementos.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		switch ( $do ) {
			case 'save':
				$data   = array(
					'name'         => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
					'priority'     => isset( $_POST['priority'] ) ? (int) $_POST['priority'] : 10,
					'all_products' => ! empty( $_POST['all_products'] ),
					'categories'   => isset( $_POST['categories'] ) ? array_map( 'intval', (array) $_POST['categories'] ) : array(),
					'addons'       => self::from_post( isset( $_POST['digitalisimo_addons'] ) ? wp_unslash( $_POST['digitalisimo_addons'] ) : array() ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fields::normalize limpia cada valor.
				);
				$result = Groups::save_group( $data, (int) $target ? (int) $target : null );
				$text   = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:Listo: el grupo quedó guardado.';
				break;
			case 'delete':
				$result = Groups::delete_group( (int) $target );
				$text   = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:El grupo quedó en la papelera (puedes restaurarlo o deshacer).';
				break;
			case 'restore':
				$result = Groups::restore_group( (int) $target );
				$text   = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:El grupo volvió.';
				break;
			case 'undo':
				$result = Groups::undo( $target );
				$text   = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:Cambio deshecho.';
				break;
			default:
				$text = 'error:Acción no válida.';
		}
		set_transient( 'digitalisimo_store_addons_msg_' . get_current_user_id(), $text, MINUTE_IN_SECONDS );
		wp_safe_redirect( Store_Admin::url( array( 'tab' => 'addons' ) ) );
		exit;
	}
}
