<?php
namespace ElementorPro\Modules\DynamicTags\Tags;

use ElementorPro\Modules\DynamicTags\Tags\Base\Pro_Data_Tag;
use ElementorPro\Modules\DynamicTags\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class Site_Logo extends Pro_Data_Tag {
	public function get_name() {
		return 'site-logo';
	}

	public function get_title() {
		return esc_html__( 'Site Logo', 'elementor-pro' );
	}

	public function get_group() {
		return Module::SITE_GROUP;
	}

	public function get_categories() {
		return [ Module::IMAGE_CATEGORY ];
	}

	public function get_value( array $options = [] ) {
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		// Un logo borrado (o que ya no es imagen) cuenta como sin logo: el marcador, sin el id viejo.
		$src = $custom_logo_id ? wp_get_attachment_image_src( $custom_logo_id, 'full' ) : false;

		if ( ! empty( $src[0] ) ) {
			$url = $src[0];
		} else {
			$custom_logo_id = '';
			$url = ELEMENTOR_PRO_ASSETS_URL . 'images/logo-placeholder.png';
		}

		return [
			'id' => $custom_logo_id,
			'url' => $url,
		];
	}
}
