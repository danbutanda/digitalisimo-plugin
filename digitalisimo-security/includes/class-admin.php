<?php
/**
 * Pantalla Digitalisimo → Seguridad (diseño compartido digitalisimo-ui/), en cada sitio y en la red: la pestaña de cada
 * módulo encendido (filtro `digitalisimo_security_admin_tabs`) y «Módulos», con una tarjeta por módulo.
 */
namespace Digitalisimo\Security;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const SLUG   = 'digitalisimo-security';
	const ACTION = 'digitalisimo_security_modules';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'network_admin_menu', array( __CLASS__, 'network_menu' ), 25 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Submenú del menú Digitalisimo (lo crea si ningún otro plugin lo creó). */
	public static function menu() {
		if ( empty( $GLOBALS['admin_page_hooks']['digitalisimo'] ) ) {
			add_menu_page( 'Digitalisimo', 'Digitalisimo', 'manage_options', 'digitalisimo', array( __CLASS__, 'page' ), 'dashicons-chart-line', 56 );
			add_submenu_page( 'digitalisimo', 'Seguridad · Digitalisimo', 'Seguridad', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
			remove_submenu_page( 'digitalisimo', 'digitalisimo' );
			return;
		}
		add_submenu_page( 'digitalisimo', 'Seguridad · Digitalisimo', 'Seguridad', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function network_menu() {
		if ( empty( $GLOBALS['admin_page_hooks']['digitalisimo-network'] ) ) {
			add_menu_page( 'Digitalisimo', 'Digitalisimo', 'manage_network_options', 'digitalisimo-network', array( __CLASS__, 'page' ), 'dashicons-chart-line', 56 );
			add_submenu_page( 'digitalisimo-network', 'Seguridad · Digitalisimo', 'Seguridad', 'manage_network_options', self::SLUG, array( __CLASS__, 'page' ) );
			remove_submenu_page( 'digitalisimo-network', 'digitalisimo-network' );
			return;
		}
		add_submenu_page( 'digitalisimo-network', 'Seguridad · Digitalisimo', 'Seguridad', 'manage_network_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	private static function network() {
		return is_multisite() && is_network_admin();
	}

	/** Pestañas: la de cada módulo cargado y «Módulos». */
	public static function tabs() {
		$tabs = (array) apply_filters( 'digitalisimo_security_admin_tabs', array() );
		$tabs['modules'] = array( 'label' => 'Módulos', 'render' => array( __CLASS__, 'modules_tab' ) );
		return $tabs;
	}

	public static function url( array $args = array(), $network = null ) {
		$network = null === $network ? self::network() : $network;
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), $network ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' ) );
	}

	public static function page() {
		$network = self::network();
		if ( ! current_user_can( $network ? 'manage_network_options' : 'manage_options' ) ) return;
		$tabs    = self::tabs();
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : (string) key( $tabs ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige la pestaña.
		$current = isset( $tabs[ $current ] ) ? $current : (string) key( $tabs );
		echo '<div class="wrap digitalisimo-ui"><h1>' . esc_html__( 'Seguridad · Digitalisimo', 'digitalisimo-security' ) . '</h1><hr class="wp-header-end"><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $id => $tab ) echo '<a class="nav-tab' . ( $id === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $id ) ) ) . '">' . esc_html( $tab['label'] ) . '</a>';
		echo '</nav>';
		call_user_func( $tabs[ $current ]['render'], $network );
		echo '</div>';
	}

	public static function modules_tab( $network = false ) {
		$message = get_transient( 'digitalisimo_security_modules_msg_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'digitalisimo_security_modules_msg_' . get_current_user_id() );
			echo '<div class="notice inline notice-success"><p>' . esc_html( $message ) . '</p></div>';
		}
		echo '<p>' . esc_html( $network ? 'Lo que elijas aquí lo heredan los sitios de la red que no eligieron otra cosa.' : 'Cada módulo cubre una amenaza con buenos valores de fábrica. Apagar uno no borra sus datos.' ) . '</p>';
		echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px">';
		foreach ( Modules::definitions() as $id => $def ) {
			$on = Modules::is_enabled( $id, $network );
			echo '<div class="card" style="max-width:none;margin:0"><h2>' . esc_html( $def['name'] ) . '</h2><p>' . esc_html( $def['description'] ) . '</p><p><strong>' . esc_html( empty( $def['available'] ) ? 'Próximamente' : ( $on ? 'Encendido' : 'Apagado' ) ) . '</strong>';
			if ( ! $network && ! empty( $def['available'] ) && Modules::inherits( $id ) ) echo '<br>' . esc_html( 'Hereda de la red.' );
			echo '</p>';
			if ( ! empty( $def['available'] ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::ACTION );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="module" value="' . esc_attr( $id ) . '"><input type="hidden" name="scope" value="' . ( $network ? 'network' : 'site' ) . '"><input type="hidden" name="do" value="' . ( $on ? 'disable' : 'enable' ) . '">';
				echo '<button type="submit" class="button ' . ( $on ? 'button-secondary' : 'button-primary' ) . '">' . esc_html( $on ? 'Apagar' : 'Encender' ) . '</button>';
				echo '</form>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	public static function handle() {
		$network = is_multisite() && 'network' === sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- se comprueba abajo.
		if ( ! current_user_can( $network ? 'manage_network_options' : 'manage_options' ) ) wp_die( esc_html__( 'No tienes permiso para cambiar los módulos de seguridad.', 'digitalisimo-security' ), 403 );
		check_admin_referer( self::ACTION );
		$id   = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
		$on   = 'enable' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$defs = Modules::definitions();
		if ( Modules::set( $id, $on, $network ) ) set_transient( 'digitalisimo_security_modules_msg_' . get_current_user_id(), sprintf( $on ? '«%s» quedó encendido.' : '«%s» quedó apagado.', $defs[ $id ]['name'] ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'tab' => 'modules' ), $network ) );
		exit;
	}
}
