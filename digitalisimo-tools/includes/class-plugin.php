<?php
namespace Digitalisimo\Tools;
defined( 'ABSPATH' ) || exit;

final class Plugin {
	public static function activate( $network_wide = false ) {
		if ( is_multisite() ) add_site_option( 'digitalisimo_tools_settings', array( 'master_blog_id' => get_main_site_id(), 'log_limit' => 200 ) );
	}
	public static function boot() { Updater::init(); Site_Options::init(); Media_SVG::init(); Media_WebP::init(); Php_Snippets\Admin::init(); Elementor_Network_Templates\Module::init(); Theme_Updates::init(); Theme_Catalog::init(); \Digitalisimo_Cache_Salt::init(); Cache_Notice::init(); Rest_Cache::init(); Plugin_Health::init(); Php_Errors::init(); Head_Trace::init(); }
}
