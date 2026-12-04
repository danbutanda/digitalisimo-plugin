<?php
/**
 * Arranque del módulo Comentarios: la protección (Guard), la detección (Stats), la limpieza en segundo plano
 * (Cleaner), la pestaña, el MCP y WP-CLI.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Module {
	/** @var bool */
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'plugins_loaded', array( __CLASS__, 'init' ), 20 );
	}

	public static function init() {
		Guard::init();
		Stats::init();
		Abilities::init();
		add_action( Cleaner::HOOK, array( Cleaner::class, 'background' ) );
		add_action( Cleaner::EXPIRE, array( Cleaner::class, 'expire' ) );
		add_action( 'init', array( __CLASS__, 'daily' ), 30 );
		add_filter( 'get_default_comment_status', array( Settings::class, 'product_reviews_default' ), 10, 3 );
		if ( is_admin() ) Admin::init();
		if ( defined( 'WP_CLI' ) && WP_CLI ) Cli::register();
	}

	/** Desde cuándo protege el sitio (la gracia de las páginas en caché) y la limpieza diaria de respaldos viejos. */
	public static function daily() {
		if ( Settings::get( 'protect' ) ) Settings::since();
		if ( ! wp_next_scheduled( Cleaner::EXPIRE ) ) wp_schedule_event( time() + 600, 'daily', Cleaner::EXPIRE );
	}
}
