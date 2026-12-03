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
}
