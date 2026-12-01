<?php
/**
 * Pestaña «Reglas de pago y envío» de Digitalisimo → Tienda: lista, alta y edición (seis filas de condiciones, o las
 * que tenga la regla más una; hasta 20), papelera, deshacer, depurador, importación desde el original y «Probar una
 * compra» (la simulación). Formularios HTML con nonce y `manage_woocommerce`; sin JavaScript compilado.
 */
namespace Digitalisimo\Store\Rules;

use Digitalisimo\Store\Admin as Store_Admin;
use Digitalisimo\Store\Conditions;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const ACTION = 'digitalisimo_store_rules';
	const ROWS   = 6;

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'digitalisimo_store_admin_tabs', array( __CLASS__, 'tab' ) );
	}

	public static function tab( $tabs ) {
		$tabs['rules'] = array( 'label' => 'Reglas de pago y envío', 'render' => array( __CLASS__, 'render' ) );
		return $tabs;
	}

	private static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Store_Admin::SLUG, 'tab' => 'rules' ), $args ), admin_url( 'admin.php' ) );
	}

	/** Guarda lo que llega de los formularios y vuelve a la pestaña con el resultado. */
	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar las reglas.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id     = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
		$result = null;
		$args   = array();
		switch ( $do ) {
			case 'save':
				$data   = self::posted_rule();
				$result = '' !== $id ? Rules::update( $id, $data ) : Rules::create( $data );
				if ( is_wp_error( $result ) ) {
					set_transient( 'digitalisimo_store_rules_draft_' . get_current_user_id(), $data, 10 * MINUTE_IN_SECONDS );
					$args['edit'] = '' !== $id ? $id : 'new';
				}
				break;
			case 'toggle':
				$rules  = Rules::all();
				$result = isset( $rules[ $id ] ) ? Rules::update( $id, array( 'enabled' => empty( $rules[ $id ]['enabled'] ) ) ) : new \WP_Error( 'missing', 'No existe esa regla.' );
				break;
			case 'delete':
				$result = Rules::delete( $id );
				break;
			case 'restore':
				$result = Rules::restore( $id );
				break;
			case 'undo':
				$result = Rules::undo( isset( $_POST['change_id'] ) ? sanitize_key( wp_unslash( $_POST['change_id'] ) ) : '' );
				break;
			case 'import':
				$result = Csp_Import::run();
				break;
			case 'settings':
				$result = Rules::save_settings( array( 'debug' => ! empty( $_POST['debug'] ) ) );
				break;
		}
		$message = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:' . self::done_text( $do, $result );
		set_transient( 'digitalisimo_store_rules_msg_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function done_text( $do, $result ) {
		if ( 'import' === $do && is_array( $result ) ) {
			return sprintf( 'Importación: %d regla(s) nuevas, %d ya estaban, %d quedaron apagadas para revisar.', $result['created'], $result['skipped'], $result['disabled'] );
		}
		$texts = array( 'save' => 'Regla guardada.', 'toggle' => 'Listo.', 'delete' => 'La regla está en la papelera 30 días; ya no cuenta.', 'restore' => 'Regla restaurada.', 'undo' => 'Cambio deshecho.', 'settings' => 'Ajustes guardados.' );
		return isset( $texts[ $do ] ) ? $texts[ $do ] : 'Listo.';
	}

	/** Regla desde el formulario (los textos pegados los separa el motor). */
	private static function posted_rule() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- el nonce se comprobó en handle().
		$post = wp_unslash( $_POST );
		$rule = array(
			'name'       => isset( $post['name'] ) ? sanitize_text_field( $post['name'] ) : '',
			'enabled'    => ! empty( $post['enabled'] ),
			'target'     => isset( $post['target'] ) ? sanitize_key( $post['target'] ) : '',
			'action'     => isset( $post['rule_action'] ) ? sanitize_key( $post['rule_action'] ) : '',
			'items'      => isset( $post['items'] ) ? array_map( 'sanitize_text_field', (array) $post['items'] ) : array(),
			'match'      => isset( $post['match'] ) && 'any' === $post['match'] ? 'any' : 'all',
			'message'    => isset( $post['message'] ) ? sanitize_text_field( $post['message'] ) : '',
			'conditions' => array(),
		);
		if ( 'destination' === $rule['target'] ) {
			$rule['action'] = 'block';
		}
		if ( ! empty( $post['items_extra'] ) ) {
			$rule['items'] = array_merge( $rule['items'], Conditions::split( sanitize_text_field( $post['items_extra'] ) ) );
		}
		foreach ( isset( $post['conditions'] ) && is_array( $post['conditions'] ) ? $post['conditions'] : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['type'] ) || ! isset( $row['value'] ) || '' === trim( (string) $row['value'] ) ) {
				continue;
			}
			$rule['conditions'][] = array(
				'type'  => sanitize_key( $row['type'] ),
				'op'    => isset( $row['op'] ) ? sanitize_text_field( $row['op'] ) : '',
				'value' => sanitize_textarea_field( (string) $row['value'] ),
				'field' => isset( $row['field'] ) ? sanitize_key( $row['field'] ) : 'shipping',
				'tax'   => isset( $row['tax'] ) ? sanitize_key( $row['tax'] ) : 'incl',
			);
		}
		// phpcs:enable
		return $rule;
	}

	public static function render() {
		$message = get_transient( 'digitalisimo_store_rules_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_store_rules_msg_' . get_current_user_id() );
			$error = 0 === strpos( $message, 'error:' );
			echo '<div class="notice inline ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( substr( $message, $error ? 6 : 3 ) ) . '</p></div>';
		}
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige qué mostrar.
		if ( '' !== $edit ) {
			self::form( $edit );
			return;
		}
		self::simulator();
		$rules = Rules::all();
		echo '<h2>' . esc_html__( 'Reglas', 'digitalisimo-store' ) . ' <a class="page-title-action" href="' . esc_url( self::url( array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Agregar regla', 'digitalisimo-store' ) . '</a></h2>';
		echo '<p class="description">' . esc_html__( 'Ocultar: se quita lo elegido cuando se cumplen las condiciones. Mostrar sólo si: se quita cuando NO se cumplen (por ejemplo, contra entrega sólo en tu ciudad). Destino bloqueado: no se deja pagar un pedido a esa dirección.', 'digitalisimo-store' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Regla', 'digitalisimo-store' ) . '</th><th>' . esc_html__( 'Qué hace', 'digitalisimo-store' ) . '</th><th>' . esc_html__( 'Condiciones', 'digitalisimo-store' ) . '</th><th>' . esc_html__( 'Estado', 'digitalisimo-store' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rules ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Todavía no hay reglas.', 'digitalisimo-store' ) . '</td></tr>';
		}
		foreach ( $rules as $rule ) {
			$state = ! empty( $rule['deleted'] ) ? 'En la papelera' : ( $rule['enabled'] ? 'Encendida' : 'Apagada' );
			echo '<tr><td><strong>' . esc_html( $rule['name'] ) . '</strong></td><td>' . esc_html( self::describe( $rule ) ) . '</td><td>' . esc_html( self::describe_conditions( $rule ) ) . '</td><td>' . esc_html( $state ) . '</td><td>';
			if ( empty( $rule['deleted'] ) ) {
				echo '<a class="button" href="' . esc_url( self::url( array( 'edit' => $rule['id'] ) ) ) . '">' . esc_html__( 'Editar', 'digitalisimo-store' ) . '</a> ';
				self::button( 'toggle', $rule['enabled'] ? 'Apagar' : 'Encender', array( 'rule_id' => $rule['id'] ) );
				self::button( 'delete', 'A la papelera', array( 'rule_id' => $rule['id'] ) );
			} else {
				self::button( 'restore', 'Restaurar', array( 'rule_id' => $rule['id'] ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		$changes = array_slice( Rules::changes(), 0, 5 );
		if ( $changes ) {
			echo '<h3>' . esc_html__( 'Últimos cambios', 'digitalisimo-store' ) . '</h3><ul>';
			foreach ( $changes as $change ) {
				echo '<li>' . esc_html( wp_date( 'Y-m-d H:i', (int) $change['time'] ) . ' · ' . $change['action'] . ' · ' . $change['rule'] ) . ' ';
				if ( empty( $change['undone'] ) ) {
					self::button( 'undo', 'Deshacer', array( 'change_id' => $change['id'] ) );
				} else {
					echo esc_html__( '(deshecho)', 'digitalisimo-store' );
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '<h3>' . esc_html__( 'Ajustes', 'digitalisimo-store' ) . '</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="settings"><label><input type="checkbox" name="debug" value="1"' . checked( Rules::settings()['debug'], true, false ) . '> ' . esc_html__( 'Depurador: en el carrito y el pago, quien administra la tienda ve qué reglas aplicaron y por qué (los clientes no lo ven).', 'digitalisimo-store' ) . '</label> ';
		submit_button( __( 'Guardar ajustes', 'digitalisimo-store' ), 'secondary', 'submit', false );
		echo '</form>';
		if ( Csp_Import::available() ) {
			echo '<h3>' . esc_html__( 'Importar reglas del plugin anterior', 'digitalisimo-store' ) . '</h3><p>' . esc_html__( 'Este sitio tiene reglas guardadas por el plugin de pagos y envíos condicionales que usabas antes. Se copian aquí (las suyas no se tocan); lo que no tenga equivalente entra apagado para que lo revises. Repetirlo no duplica nada.', 'digitalisimo-store' ) . '</p>';
			self::button( 'import', 'Importar reglas', array(), 'primary' );
		}
	}

	private static function button( $do, $label, array $fields = array(), $class = 'secondary' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $fields as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<button type="submit" class="button button-' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	public static function describe( array $rule ) {
		if ( 'destination' === $rule['target'] ) {
			return 'Bloquea el destino: «' . ( '' !== $rule['message'] ? $rule['message'] : 'Por ahora no enviamos a esta dirección.' ) . '»';
		}
		$what = 'payment' === $rule['target'] ? 'formas de pago' : 'envíos';
		return ( 'show' === $rule['action'] ? 'Muestra sólo si se cumple: ' : 'Oculta: ' ) . $what . ' ' . implode( ', ', $rule['items'] );
	}

	public static function describe_conditions( array $rule ) {
		if ( ! $rule['conditions'] ) {
			return 'Siempre';
		}
		$types = Conditions::types();
		$parts = array();
		foreach ( $rule['conditions'] as $c ) {
			$value   = is_array( $c['value'] ) ? implode( ', ', $c['value'] ) : number_format( (float) $c['value'], 2 ) . ( isset( $c['tax'] ) && 'excl' === $c['tax'] ? ' sin IVA' : '' );
			$parts[] = $types[ $c['type'] ]['label'] . ' ' . Conditions::op_label( $c['op'] ) . ' ' . $value;
		}
		return implode( 'any' === $rule['match'] ? ' · o · ' : ' · y · ', $parts );
	}

	private static function form( $edit ) {
		$rules = Rules::all();
		$draft = get_transient( 'digitalisimo_store_rules_draft_' . get_current_user_id() );
		delete_transient( 'digitalisimo_store_rules_draft_' . get_current_user_id() );
		$rule  = is_array( $draft ) ? $draft : ( isset( $rules[ $edit ] ) ? $rules[ $edit ] : array( 'name' => '', 'enabled' => true, 'target' => 'payment', 'action' => 'hide', 'items' => array(), 'match' => 'all', 'conditions' => array(), 'message' => '' ) );
		$catalog = Api::catalog();
		echo '<h2>' . esc_html( 'new' === $edit ? 'Nueva regla' : 'Editar regla' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="save"><input type="hidden" name="rule_id" value="' . esc_attr( 'new' === $edit ? '' : $edit ) . '">';
		echo '<table class="form-table"><tr><th><label for="dsr-name">Nombre</label></th><td><input id="dsr-name" class="regular-text" name="name" value="' . esc_attr( $rule['name'] ) . '"> <label><input type="checkbox" name="enabled" value="1"' . checked( ! empty( $rule['enabled'] ), true, false ) . '> Encendida</label></td></tr>';
		echo '<tr><th>Qué se decide</th><td><select name="target">';
		foreach ( array( 'payment' => 'Formas de pago', 'shipping' => 'Envíos', 'destination' => 'Destino bloqueado' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $rule['target'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <select name="rule_action">';
		foreach ( array( 'hide' => 'Ocultar cuando se cumpla', 'show' => 'Mostrar sólo si se cumple' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $rule['action'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">En «Destino bloqueado» no se elige nada: se bloquea el pedido cuando se cumplen las condiciones.</p></td></tr>';
		echo '<tr><th>Formas de pago o envíos</th><td><fieldset>';
		foreach ( $catalog['gateways'] as $id => $title ) {
			echo '<label style="margin-right:12px"><input type="checkbox" name="items[]" value="' . esc_attr( $id ) . '"' . checked( in_array( $id, (array) $rule['items'], true ), true, false ) . '> ' . esc_html( $title ) . ' <code>' . esc_html( $id ) . '</code></label>';
		}
		echo '<br>';
		foreach ( $catalog['zones'] as $zone ) {
			foreach ( $zone['methods'] as $method ) {
				echo '<label style="margin-right:12px"><input type="checkbox" name="items[]" value="' . esc_attr( $method['id'] ) . '"' . checked( in_array( $method['id'], (array) $rule['items'], true ), true, false ) . '> ' . esc_html( $zone['name'] . ': ' . $method['title'] ) . '</label>';
			}
		}
		$known = array_merge( array_keys( $catalog['gateways'] ) );
		foreach ( $catalog['zones'] as $zone ) {
			foreach ( $zone['methods'] as $method ) {
				$known[] = $method['id'];
			}
		}
		$extra = array_diff( (array) $rule['items'], $known );
		echo '</fieldset><p><label>Otros (separados por coma; «flat_rate» abarca todas sus tarifas): <input class="regular-text" name="items_extra" value="' . esc_attr( implode( ', ', $extra ) ) . '"></label></p></td></tr>';
		echo '<tr><th>Condiciones</th><td><select name="match"><option value="all"' . selected( $rule['match'], 'all', false ) . '>Que se cumplan todas</option><option value="any"' . selected( $rule['match'], 'any', false ) . '>Que se cumpla alguna</option></select>';
		echo '<p class="description">Códigos postales: uno por línea o separados por coma; rangos 64000-64999 y prefijos 64*. Estados: MX:NL (o MX para todo el país). Montos en pesos. Tipo de cliente: guest, registered o role:nombre.</p><table class="widefat"><tbody>';
		$conditions = array_values( (array) $rule['conditions'] );
		// Tantas filas como condiciones tenga la regla (más una libre): guardar nunca recorta las que vienen del MCP.
		$rows = max( self::ROWS, count( $conditions ) + 1 );
		for ( $i = 0; $i < $rows; $i++ ) {
			$c = isset( $conditions[ $i ] ) ? $conditions[ $i ] : array( 'type' => '', 'op' => '', 'value' => '', 'field' => 'shipping', 'tax' => 'incl' );
			echo '<tr><td><select name="conditions[' . (int) $i . '][type]"><option value="">—</option>';
			foreach ( $catalog['condition_types'] as $type => $def ) {
				echo '<option value="' . esc_attr( $type ) . '"' . selected( $c['type'], $type, false ) . '>' . esc_html( $def['label'] ) . '</option>';
			}
			echo '</select></td><td><select name="conditions[' . (int) $i . '][op]">';
			foreach ( array( 'gte', 'gt', 'lte', 'lt', 'in', 'not-in', 'only' ) as $op ) {
				echo '<option value="' . esc_attr( $op ) . '"' . selected( isset( $c['op'] ) ? $c['op'] : '', $op, false ) . '>' . esc_html( Conditions::op_label( $op ) ) . '</option>';
			}
			$value = isset( $c['value'] ) ? ( is_array( $c['value'] ) ? implode( "\n", $c['value'] ) : (string) $c['value'] ) : '';
			echo '</select></td><td><textarea name="conditions[' . (int) $i . '][value]" rows="2" cols="30">' . esc_textarea( $value ) . '</textarea></td><td><select name="conditions[' . (int) $i . '][field]"><option value="shipping"' . selected( isset( $c['field'] ) ? $c['field'] : 'shipping', 'shipping', false ) . '>de envío</option><option value="billing"' . selected( isset( $c['field'] ) ? $c['field'] : '', 'billing', false ) . '>de facturación</option></select> <select name="conditions[' . (int) $i . '][tax]"><option value="incl"' . selected( isset( $c['tax'] ) ? $c['tax'] : 'incl', 'incl', false ) . '>con IVA</option><option value="excl"' . selected( isset( $c['tax'] ) ? $c['tax'] : '', 'excl', false ) . '>sin IVA</option></select></td></tr>';
		}
		echo '</tbody></table></td></tr>';
		echo '<tr><th><label for="dsr-message">Mensaje (destino bloqueado)</label></th><td><input id="dsr-message" class="large-text" name="message" value="' . esc_attr( $rule['message'] ) . '"></td></tr></table>';
		submit_button( __( 'Guardar regla', 'digitalisimo-store' ) );
		echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancelar', 'digitalisimo-store' ) . '</a></form>';
	}

	/** «Probar una compra»: qué vería un cliente con estos datos, sin comprar nada. */
	private static function simulator() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- sólo lee y simula, no guarda nada.
		$get  = wp_unslash( $_GET );
		$cart = array();
		foreach ( array( 'total', 'postcode', 'state', 'customer', 'payment' ) as $key ) {
			if ( isset( $get[ 'sim_' . $key ] ) && '' !== $get[ 'sim_' . $key ] ) {
				$cart[ $key ] = sanitize_text_field( $get[ 'sim_' . $key ] );
			}
		}
		// phpcs:enable
		echo '<h2>' . esc_html__( 'Probar una compra', 'digitalisimo-store' ) . '</h2><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( Store_Admin::SLUG ) . '"><input type="hidden" name="tab" value="rules">';
		echo '<label>Total $ <input name="sim_total" size="8" value="' . esc_attr( isset( $cart['total'] ) ? $cart['total'] : '' ) . '"></label> <label>C.P. <input name="sim_postcode" size="6" value="' . esc_attr( isset( $cart['postcode'] ) ? $cart['postcode'] : '' ) . '"></label> <label>Estado <input name="sim_state" size="4" placeholder="NL" value="' . esc_attr( isset( $cart['state'] ) ? $cart['state'] : '' ) . '"></label> <label>Cliente <input name="sim_customer" size="10" placeholder="guest" value="' . esc_attr( isset( $cart['customer'] ) ? $cart['customer'] : '' ) . '"></label> ';
		submit_button( __( 'Probar', 'digitalisimo-store' ), 'secondary', '', false );
		echo '</form>';
		if ( ! $cart ) {
			return;
		}
		$result = Api::simulate( $cart );
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice inline notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			return;
		}
		echo '<div class="notice inline notice-info"><p><strong>Formas de pago que vería:</strong> ' . esc_html( $result['payment']['visible'] ? implode( ', ', $result['payment']['visible'] ) : 'ninguna' ) . '<br><strong>Envíos que vería:</strong> ' . esc_html( $result['shipping']['visible'] ? implode( ', ', $result['shipping']['visible'] ) : 'ninguno' ) . '</p><ul>';
		foreach ( array_merge( $result['payment']['trace'], $result['shipping']['trace'] ) as $row ) {
			$why = array();
			foreach ( $row['details'] as $detail ) {
				$why[] = ( $detail['ok'] ? '✓ ' : '✗ ' ) . $detail['why'];
			}
			echo '<li>' . esc_html( $row['name'] . ': ' . ( $row['applies'] ? 'aplica' . ( $row['hides'] ? ' (oculta ' . implode( ', ', $row['hides'] ) . ')' : '' ) : 'no aplica' ) . ( $why ? ' — ' . implode( '; ', $why ) : '' ) ) . '</li>';
		}
		foreach ( $result['blocked'] as $block ) {
			echo '<li>' . esc_html( 'Destino bloqueado por «' . $block['name'] . '»: ' . $block['message'] ) . '</li>';
		}
		echo '</ul></div>';
	}
}
