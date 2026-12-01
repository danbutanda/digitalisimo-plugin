<?php
/**
 * Pantalla Digitalisimo → Tienda (diseño compartido digitalisimo-ui/): la pestaña «Módulos», con una tarjeta por módulo
 * (encender, apagar, dependencias, dormido por su original y «Próximamente»), y la pestaña de cada módulo encendido
 * (filtro `digitalisimo_store_admin_tabs`).
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const SLUG   = 'digitalisimo-store';
	const ACTION = 'digitalisimo_store_modules';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Submenú del menú Digitalisimo (lo crea si ningún otro plugin lo creó). */
	public static function menu() {
		if ( empty( $GLOBALS['admin_page_hooks']['digitalisimo'] ) ) {
			add_menu_page( 'Digitalisimo', 'Digitalisimo', 'manage_woocommerce', 'digitalisimo', array( __CLASS__, 'page' ), 'dashicons-chart-line', 56 );
			add_submenu_page( 'digitalisimo', 'Tienda · Digitalisimo', 'Tienda', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
			remove_submenu_page( 'digitalisimo', 'digitalisimo' );
			return;
		}
		add_submenu_page( 'digitalisimo', 'Tienda · Digitalisimo', 'Tienda', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/** Pestañas: «Módulos» y la de cada módulo cargado. */
	public static function tabs() {
		$tabs = array( 'modules' => array( 'label' => 'Módulos', 'render' => array( __CLASS__, 'modules_tab' ) ) );
		return apply_filters( 'digitalisimo_store_admin_tabs', $tabs );
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$tabs    = self::tabs();
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'modules'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige la pestaña.
		$current = isset( $tabs[ $current ] ) ? $current : 'modules';
		echo '<div class="wrap digitalisimo-ui"><h1>' . esc_html__( 'Tienda · Digitalisimo', 'digitalisimo-store' ) . '</h1><hr class="wp-header-end"><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $id => $tab ) {
			echo '<a class="nav-tab' . ( $id === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $id ) ) ) . '">' . esc_html( $tab['label'] ) . '</a>';
		}
		echo '</nav>';
		call_user_func( $tabs[ $current ]['render'] );
		echo '</div>';
	}

	public static function modules_tab() {
		$message = get_transient( 'digitalisimo_store_modules_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_store_modules_msg_' . get_current_user_id() );
			$error = 0 === strpos( $message, 'error:' );
			echo '<div class="notice inline ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( substr( $message, $error ? 6 : 3 ) ) . '</p></div>';
		}
		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="notice inline notice-warning"><p>' . esc_html__( 'Requiere WooCommerce: actívalo para que los módulos trabajen.', 'digitalisimo-store' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Cada módulo se enciende por separado. Todos vienen apagados: encender uno no cambia nada más de la tienda, y apagarlo no borra sus datos.', 'digitalisimo-store' ) . '</p>';
		echo '<div class="digitalisimo-store-modules" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px">';
		$labels = array( 'on' => 'Encendido', 'off' => 'Apagado', 'sleeping' => 'Dormido: el plugin original sigue activo', 'waiting' => 'Esperando a otro módulo', 'blocked' => 'Detenido: no puede trabajar en este sitio', 'unavailable' => 'Próximamente' );
		foreach ( Modules::overview() as $module ) {
			echo '<div class="card" style="max-width:none;margin:0"><h2>' . esc_html( $module['name'] ) . '</h2><p>' . esc_html( $module['description'] ) . '</p><p><strong>' . esc_html( $labels[ $module['state'] ] ) . '</strong>';
			if ( $module['original'] ) {
				echo '<br>' . esc_html( sprintf( 'Activo ahora: %s.', $module['original'] ) );
			}
			if ( '' !== $module['reason'] ) {
				echo '<br>' . esc_html( $module['reason'] );
			}
			if ( $module['depends'] ) {
				$defs  = Modules::definitions();
				$names = array();
				foreach ( $module['depends'] as $dependency ) {
					$names[] = $defs[ $dependency ]['name'];
				}
				echo '<br>' . esc_html( 'Necesita: ' . implode( ', ', $names ) . '.' );
			}
			echo '</p>';
			if ( $module['available'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::ACTION );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="module" value="' . esc_attr( $module['id'] ) . '"><input type="hidden" name="do" value="' . ( $module['enabled'] ? 'disable' : 'enable' ) . '">';
				if ( $module['enabled'] && $module['live'] > 0 ) {
					$what = 'subscriptions' === $module['id'] ? 'Sí, apagarlo aunque tenga %d suscripciones vivas. Mientras esté apagado no se renuevan ni se avisan (no se borran); al volver a encenderlo se cobra solo lo que venza en ese rato con menos de un periodo de atraso, y lo demás se te pregunta. Si vas a volver a WooCommerce Subscriptions, antes registra el pago o cancela los pedidos anticipados pendientes y suspende o cobra las suscripciones en gracia.' : 'Sí, apagarlo aunque tenga %d en uso (dejan de aplicarse; no se borran).';
					echo '<p><label><input type="checkbox" name="confirm" value="1"> ' . esc_html( sprintf( $what, $module['live'] ) ) . '</label></p>';
				}
				echo '<button type="submit" class="button ' . ( $module['enabled'] ? 'button-secondary' : 'button-primary' ) . '">' . esc_html( $module['enabled'] ? 'Apagar' : 'Encender' ) . '</button>';
				if ( 'on' === $module['state'] && isset( self::tabs()[ $module['id'] ] ) ) {
					echo ' <a class="button" href="' . esc_url( self::url( array( 'tab' => $module['id'] ) ) ) . '">' . esc_html__( 'Configurar', 'digitalisimo-store' ) . '</a>';
				}
				echo '</form>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar los módulos.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$module = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! Modules::can_toggle( $module ) ) {
			wp_die( esc_html__( 'Encender o apagar este módulo es como activar o desactivar un plugin: pídeselo a quien administra el sitio.', 'digitalisimo-store' ), 403 );
		}
		$result = 'disable' === $do ? Modules::disable( $module, ! empty( $_POST['confirm'] ) ) : Modules::enable( $module );
		$defs   = Modules::definitions();
		$name   = isset( $defs[ $module ] ) ? $defs[ $module ]['name'] : $module;
		$text   = is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'ok:' . sprintf( 'disable' === $do ? '«%s» quedó apagado.' : '«%s» quedó encendido.', $name ) . ( ! is_wp_error( $result ) && ! empty( $result['original_active'] ) ? ' Seguirá dormido mientras el plugin original esté activo.' : '' );
		set_transient( 'digitalisimo_store_modules_msg_' . get_current_user_id(), $text, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}
}
