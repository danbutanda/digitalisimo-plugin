<?php
/**
 * Arranque de DIGITALÍSIMO Seguridad: la pantalla Digitalisimo → Seguridad y la carga de los módulos encendidos.
 */
namespace Digitalisimo\Security;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	/** @var bool */
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		Modules::load();
		if ( is_admin() ) Admin::init();
	}

	/** Tareas programadas de los módulos (se quitan al desactivar; los ajustes y los respaldos se quedan). */
	const HOOKS = array( 'digitalisimo_security_comments_stats', 'digitalisimo_security_comments_refresh', 'digitalisimo_security_comments_step', 'digitalisimo_security_comments_expire' );

	/** Desactivar: detiene las tareas programadas (en cada sitio si se desactiva en toda la red) y suelta el candado. */
	public static function deactivate( $network_wide = false ) {
		$clean = static function () {
			foreach ( self::HOOKS as $hook ) {
				wp_clear_scheduled_hook( $hook );
				if ( function_exists( 'as_unschedule_all_actions' ) ) as_unschedule_all_actions( $hook );
			}
			delete_option( 'digitalisimo_security_comments_lock' );
		};
		if ( ! $network_wide || ! is_multisite() ) {
			$clean();
			return;
		}
		foreach ( (array) get_sites( array( 'fields' => 'ids', 'number' => 1000, 'network_id' => get_current_network_id() ) ) as $id ) {
			switch_to_blog( (int) $id );
			$clean();
			restore_current_blog();
		}
	}
}
