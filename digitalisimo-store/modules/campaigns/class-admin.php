<?php
/**
 * Escritorio de «Campañas de cupones»: las campañas se crean y se editan en su pantalla de WordPress (Marketing →
 * Campañas de cupones), con sus fechas y su límite; cada cupón elige sus campañas en su editor (la caja de la
 * taxonomía). La pestaña «Campañas» de Digitalisimo → Tienda muestra el informe de cada una.
 */
namespace Digitalisimo\Store\Campaigns;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const NONCE = 'digitalisimo_store_campaign_term';

	public static function init() {
		add_filter( 'digitalisimo_store_admin_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( Campaigns::TAX . '_add_form_fields', array( __CLASS__, 'add_fields' ) );
		add_action( Campaigns::TAX . '_edit_form_fields', array( __CLASS__, 'edit_fields' ) );
		add_action( 'created_' . Campaigns::TAX, array( __CLASS__, 'save_term' ) );
		add_action( 'edited_' . Campaigns::TAX, array( __CLASS__, 'save_term' ) );
		add_filter( 'manage_edit-' . Campaigns::TAX . '_columns', array( __CLASS__, 'columns' ) );
		add_filter( 'manage_' . Campaigns::TAX . '_custom_column', array( __CLASS__, 'column' ), 10, 3 );
	}

	public static function tab( $tabs ) {
		$tabs['campaigns'] = array( 'label' => 'Campañas', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	public static function terms_url() {
		return admin_url( 'edit-tags.php?taxonomy=' . Campaigns::TAX . '&post_type=shop_coupon' );
	}

	/** Marketing → Campañas de cupones (junto a los cupones). */
	public static function menu() {
		add_submenu_page( 'woocommerce-marketing', __( 'Campañas de cupones', 'digitalisimo-store' ), __( 'Campañas de cupones', 'digitalisimo-store' ), 'manage_woocommerce', 'edit-tags.php?taxonomy=' . Campaigns::TAX . '&post_type=shop_coupon' );
	}

	private static function fields( array $s, $table ) {
		wp_nonce_field( self::NONCE, '_digitalisimo_campaign_nonce' );
		$rows = array(
			'digitalisimo_campaign_start' => array( 'Empieza', '<input type="date" id="digitalisimo_campaign_start" name="digitalisimo_campaign_start" value="' . esc_attr( $s['start'] ) . '">', 'Desde este día valen sus cupones (vacío: desde ya).' ),
			'digitalisimo_campaign_end'   => array( 'Termina', '<input type="date" id="digitalisimo_campaign_end" name="digitalisimo_campaign_end" value="' . esc_attr( $s['end'] ) . '">', 'Hasta este día, incluido (vacío: sin fin).' ),
			'digitalisimo_campaign_limit' => array( 'Límite de pedidos', '<input type="number" min="0" step="1" id="digitalisimo_campaign_limit" name="digitalisimo_campaign_limit" value="' . esc_attr( $s['limit'] ? (string) $s['limit'] : '' ) . '" style="width:8em">', sprintf( 'Cuántos pedidos pueden usar cupones de esta campaña, entre todos (vacío: sin límite). Usados: %d.', (int) $s['used'] ) ),
		);
		foreach ( $rows as $id => $row ) {
			if ( $table ) {
				echo '<tr class="form-field"><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $row[0] ) . '</label></th><td>' . $row[1] . '<p class="description">' . esc_html( $row[2] ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- campo armado arriba con esc_attr.
			} else {
				echo '<div class="form-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $row[0] ) . '</label>' . $row[1] . '<p>' . esc_html( $row[2] ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	public static function add_fields() {
		self::fields( array( 'start' => '', 'end' => '', 'limit' => 0, 'used' => 0 ), false );
	}

	public static function edit_fields( $term ) {
		self::fields( Campaigns::settings( $term->term_id ), true );
	}

	public static function save_term( $term_id ) {
		if ( ! isset( $_POST['_digitalisimo_campaign_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_digitalisimo_campaign_nonce'] ) ), self::NONCE ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$result = Campaigns::save_settings(
			$term_id,
			array(
				'start' => isset( $_POST['digitalisimo_campaign_start'] ) ? sanitize_text_field( wp_unslash( $_POST['digitalisimo_campaign_start'] ) ) : '',
				'end'   => isset( $_POST['digitalisimo_campaign_end'] ) ? sanitize_text_field( wp_unslash( $_POST['digitalisimo_campaign_end'] ) ) : '',
				'limit' => isset( $_POST['digitalisimo_campaign_limit'] ) && '' !== $_POST['digitalisimo_campaign_limit'] ? absint( $_POST['digitalisimo_campaign_limit'] ) : 0,
			)
		);
		if ( is_wp_error( $result ) && class_exists( 'WC_Admin_Settings' ) ) {
			set_transient( 'digitalisimo_store_campaign_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
	}

	public static function columns( $columns ) {
		$columns['digitalisimo_dates'] = __( 'Fechas y usos', 'digitalisimo-store' );
		return $columns;
	}

	public static function column( $content, $column, $term_id ) {
		if ( 'digitalisimo_dates' !== $column ) {
			return $content;
		}
		$s = Campaigns::settings( $term_id );
		return esc_html( ( '' !== $s['start'] || '' !== $s['end'] ? ( $s['start'] ? $s['start'] : '…' ) . ' → ' . ( $s['end'] ? $s['end'] : '…' ) : 'Sin fechas' ) . ' · ' . ( $s['limit'] ? $s['used'] . ' / ' . $s['limit'] : $s['used'] . ' usos' ) );
	}

	public static function render() {
		$error = get_transient( 'digitalisimo_store_campaign_error_' . get_current_user_id() );
		if ( $error ) {
			delete_transient( 'digitalisimo_store_campaign_error_' . get_current_user_id() );
			echo '<div class="notice inline notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Agrupa cupones en campañas, con fechas y un límite de pedidos para todos sus cupones juntos, y mide cuánto vendió cada una. Sólo cuentan como pagados los pedidos en proceso o completados.', 'digitalisimo-store' ) . ' <a class="button" href="' . esc_url( self::terms_url() ) . '">' . esc_html__( 'Crear o editar campañas', 'digitalisimo-store' ) . '</a></p>';
		$labels = array( '' => 'Vigente', 'not_started' => 'Todavía no empieza', 'ended' => 'Terminó', 'exhausted' => 'Agotada' );
		echo '<table class="widefat striped"><thead><tr><th>Campaña</th><th>Estado</th><th>Cupones</th><th>Usos</th><th>Pedidos pagados</th><th>Pendientes</th><th>Ingreso</th><th>Descuento</th></tr></thead><tbody>';
		$rows = Report::all();
		if ( ! $rows ) {
			echo '<tr><td colspan="8">' . esc_html__( 'Todavía no hay campañas.', 'digitalisimo-store' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td><a href="' . esc_url( admin_url( 'term.php?taxonomy=' . Campaigns::TAX . '&tag_ID=' . (int) $row['id'] . '&post_type=shop_coupon' ) ) . '"><strong>' . esc_html( $row['name'] ) . '</strong></a>';
			foreach ( $row['offers'] as $offer ) {
				echo '<br><small>' . esc_html( sprintf( 'Oferta «%1$s»: %2$d pagadas', $offer['name'], $offer['paid'] ) ) . ' · ' . wp_kses_post( wc_price( $offer['revenue'] ) ) . '</small>';
			}
			echo '</td><td>' . esc_html( $labels[ $row['status'] ] ?? $row['status'] ) . '</td><td>' . (int) $row['coupons'] . '</td><td>' . esc_html( $row['limit'] ? $row['used'] . ' / ' . $row['limit'] : (string) $row['used'] ) . '</td><td>' . (int) $row['orders'] . '</td><td>' . (int) $row['pending'] . '</td><td>' . wp_kses_post( wc_price( $row['revenue'] ) ) . '</td><td>' . wp_kses_post( wc_price( $row['discount'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
