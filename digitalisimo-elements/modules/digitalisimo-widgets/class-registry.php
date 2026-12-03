<?php
namespace Digitalisimo\Elements;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de componentes propios; Elementor solicita los assets sólo al usar el widget. Las entradas sin
 * `css` son alias ocultos de un widget fusionado (ver class-widget-alias.php): conservan su nombre y su
 * clase PHP para el contenido guardado y para los adaptadores de la Migración, y heredan sus recursos.
 */
final class Widget_Registry {
	private const WIDGETS = array(
		'digitalisimo-video-player' => array(
			'file'  => 'class-video-player.php',
			'class' => Video_Player_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/video-player.css',
		),
		'digitalisimo-user-register' => array(
			'file'  => 'class-user-register.php',
			'class' => User_Register_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/user-register.css',
		),
		'digitalisimo-total-count' => array(
			'file'  => 'class-total-count.php',
			'class' => Total_Count_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/total-count.css',
		),
		'digitalisimo-tags-cloud' => array(
			'file'  => 'class-tags-cloud.php',
			'class' => Tags_Cloud_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/tags-cloud.css',
		),
		'digitalisimo-table' => array(
			'file'  => 'class-table.php',
			'class' => Table_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/table.css',
		),
		'digitalisimo-qr-code' => array(
			'file'  => 'class-qr-code.php',
			'class' => QR_Code_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/qr-code.css',
		),
		'digitalisimo-product-grid' => array(
			'file'  => 'class-product-grid.php',
			'class' => Product_Grid_Widget::class,
			'css'   => 'modules/digitalisimo-widgets/assets/css/product-grid.css',
		),
		'digitalisimo-notification' => array(
			'file'  => 'class-notification.php',
			'class' => Notification_Widget::class,
			'css'   => 'assets/css/notification.css',
		),
		'digitalisimo-icon-nav' => array(
			'file'  => 'class-icon-nav.php',
			'class' => Icon_Nav_Widget::class,
			'css'   => 'assets/css/icon-nav.css',
		),
		'digitalisimo-chart' => array(
			'file'  => 'class-chart.php',
			'class' => Chart_Widget::class,
			'css'   => 'assets/css/chart.css',
		),
		'digitalisimo-map' => array(
			'file'  => 'class-map.php',
			'class' => Map_Widget::class,
			'css'   => 'assets/css/map.css',
		),
		'digitalisimo-marquee' => array(
			'file'  => 'class-marquee.php',
			'class' => Marquee_Widget::class,
			'css'   => 'assets/css/marquee.css',
		),
		'digitalisimo-timeline' => array(
			'file'  => 'class-timeline.php',
			'class' => Timeline_Widget::class,
			'css'   => 'assets/css/timeline.css',
		),
		'digitalisimo-audio-player' => array(
			'file'  => 'class-audio-player.php',
			'class' => Audio_Player_Widget::class,
			'css'   => 'assets/css/audio-player.css',
		),
		'digitalisimo-image-compare' => array(
			'file'  => 'class-image-compare.php',
			'class' => Image_Compare_Widget::class,
			'css'   => 'assets/css/image-compare.css',
		),
		'digitalisimo-business-hours' => array(
			'file'  => 'class-business-hours.php',
			'class' => Business_Hours_Widget::class,
			'css'   => 'assets/css/business-hours.css',
		),
		'digitalisimo-progress-bars' => array(
			'file'  => 'class-progress-bars.php',
			'class' => Progress_Bars_Widget::class,
			'css'   => 'assets/css/progress-bars.css',
		),
		'digitalisimo-reading-time' => array(
			'file'  => 'class-reading-time.php',
			'class' => Reading_Time_Widget::class,
			'css'   => 'assets/css/reading-time.css',
		),
		'digitalisimo-reading-progress' => array(
			'file'  => 'class-reading-progress.php',
			'class' => Reading_Progress_Widget::class,
			'css'   => 'assets/css/reading-progress.css',
		),
		'digitalisimo-offcanvas' => array(
			'file'  => 'class-offcanvas.php',
			'class' => Offcanvas_Widget::class,
			'css'   => 'assets/css/offcanvas.css',
		),
		'digitalisimo-vertical-menu' => array(
			'file'  => 'class-vertical-menu.php',
			'class' => Vertical_Menu_Widget::class,
			'css'   => 'assets/css/vertical-menu.css',
		),
		'digitalisimo-icon-mobile-menu' => array( 'file' => 'class-icon-mobile-menu.php', 'class' => Icon_Mobile_Menu_Widget::class ),
		'digitalisimo-google-reviews' => array(
			'file'  => 'class-google-reviews.php',
			'class' => Google_Reviews_Widget::class,
			'css'   => 'assets/css/google-reviews.css',
		),
		'digitalisimo-featured-box' => array(
			'file'  => 'class-featured-box.php',
			'class' => Featured_Box_Widget::class,
			'css'   => 'assets/css/featured-box.css',
		),
		'digitalisimo-fancy-tabs' => array(
			'file'  => 'class-fancy-tabs.php',
			'class' => Fancy_Tabs_Widget::class,
			'css'   => 'assets/css/fancy-tabs.css',
		),
		'digitalisimo-fancy-slider' => array(
			'file'  => 'class-fancy-slider.php',
			'class' => Fancy_Slider_Widget::class,
			'css'   => 'assets/css/fancy-slider.css',
		),
		'digitalisimo-fancy-icons' => array(
			'file'  => 'class-fancy-icons.php',
			'class' => Fancy_Icons_Widget::class,
			'css'   => 'assets/css/fancy-icons.css',
		),
		'digitalisimo-device-slider' => array(
			'file'  => 'class-device-slider.php',
			'class' => Device_Slider_Widget::class,
			'css'   => 'assets/css/device-slider.css',
		),
		'digitalisimo-fancy-card' => array(
			'file'  => 'class-fancy-card.php',
			'class' => Fancy_Card_Widget::class,
			'css'   => 'assets/css/fancy-card.css',
		),
		'digitalisimo-custom-gallery' => array(
			'file'  => 'class-custom-gallery.php',
			'class' => Custom_Gallery_Widget::class,
			'css'   => 'assets/css/custom-gallery.css',
		),
		'digitalisimo-creative-button' => array( 'file' => 'class-creative-button.php', 'class' => Creative_Button_Widget::class ),
		'digitalisimo-comparison-list' => array(
			'file'  => 'class-comparison-list.php',
			'class' => Comparison_List_Widget::class,
			'css'   => 'assets/css/comparison-list.css',
		),
		'digitalisimo-content-switcher' => array( 'file' => 'class-content-switcher.php', 'class' => Content_Switcher_Widget::class ),
		'digitalisimo-dual-button' => array(
			'file'  => 'class-dual-button.php',
			'class' => Dual_Button_Widget::class,
			'css'   => 'assets/css/dual-button.css',
		),
		'digitalisimo-call-out' => array(
			'file'  => 'class-call-out.php',
			'class' => Call_Out_Widget::class,
			'css'   => 'assets/css/call-out.css',
		),
		'digitalisimo-breadcrumbs' => array(
			'file'  => 'class-breadcrumbs.php',
			'class' => Breadcrumbs_Widget::class,
			'css'   => 'assets/css/breadcrumbs.css',
		),
		'digitalisimo-animated-heading' => array(
			'file'  => 'class-animated-heading.php',
			'class' => Animated_Heading_Widget::class,
			'css'   => 'assets/css/animated-heading.css',
		),
		'digitalisimo-advanced-icon-box' => array(
			'file'  => 'class-advanced-icon-box.php',
			'class' => Advanced_Icon_Box_Widget::class,
			'css'   => 'assets/css/advanced-icon-box.css',
		),
		'digitalisimo-advanced-divider' => array(
			'file'  => 'class-advanced-divider.php',
			'class' => Advanced_Divider_Widget::class,
			'css'   => 'assets/css/advanced-divider.css',
		),
		'digitalisimo-advanced-button' => array(
			'file'  => 'class-advanced-button.php',
			'class' => Advanced_Button_Widget::class,
			'css'   => 'assets/css/advanced-button.css',
		),
		'digitalisimo-accordion' => array(
			'file'  => 'class-accordion.php',
			'class' => Accordion_Widget::class,
			'css'   => 'assets/css/accordion.css',
		),
		'digitalisimo-animated-link' => array(
			'file'  => 'class-animated-link.php',
			'class' => Animated_Link_Widget::class,
			'css'   => 'assets/css/animated-link.css',
		),
		'digitalisimo-fancy-list' => array(
			'file'  => 'class-fancy-list.php',
			'class' => Fancy_List_Widget::class,
			'css'   => 'assets/css/fancy-list.css',
		),
		'digitalisimo-document-viewer' => array(
			'file'  => 'class-document-viewer.php',
			'class' => Document_Viewer_Widget::class,
			'css'   => 'assets/css/document-viewer.css',
		),
		'digitalisimo-logos' => array(
			'file'  => 'class-logos.php',
			'class' => Logos_Widget::class,
			'css'   => 'assets/css/logos.css',
		),
		'digitalisimo-brand-carousel' => array( 'file' => 'class-brand-carousel.php', 'class' => Brand_Carousel_Widget::class ),
		'digitalisimo-logo-carousel' => array( 'file' => 'class-logo-carousel.php', 'class' => Logo_Carousel_Widget::class ),
		'digitalisimo-advanced-heading' => array(
			'file'  => 'class-advanced-heading.php',
			'class' => Advanced_Heading_Widget::class,
			'css'   => 'assets/css/advanced-heading.css',
		),
		'digitalisimo-brand-grid' => array( 'file' => 'class-brand-grid.php', 'class' => Brand_Grid_Widget::class ),
		'digitalisimo-logo-grid' => array( 'file' => 'class-logo-grid.php', 'class' => Logo_Grid_Widget::class ),
		'digitalisimo-scroll-button' => array(
			'file'  => 'class-scroll-button.php',
			'class' => Scroll_Button_Widget::class,
			'css'   => 'assets/css/scroll-button.css',
		),
		'digitalisimo-blockquote' => array(
			'file'  => 'class-blockquote.php',
			'class' => Blockquote_Widget::class,
			'css'   => 'assets/css/blockquote.css',
		),
		'digitalisimo-red-neuronal' => array(
			'file'  => 'class-red-neuronal.php',
			'class' => Red_Neuronal_Widget::class,
			'css'   => 'assets/css/red-neuronal.css',
		),
	);

	/** Hojas por variante: cada instancia declara sólo la suya (ver docs/ELEMENTS_FRONT_OBJECTIVE.md). */
	const VARIANT_STYLES = array(
		'digitalisimo-logos-grid'               => 'assets/css/logos-grid.css',
		'digitalisimo-device-slider-nav'        => 'assets/css/device-slider-nav.css',
		'digitalisimo-device-slider-arrows'     => 'assets/css/device-slider-arrows.css',
		'digitalisimo-device-slider-mobile'     => 'assets/css/device-slider-mobile.css',
		'digitalisimo-device-slider-tablet'     => 'assets/css/device-slider-tablet.css',
		'digitalisimo-device-slider-laptop'     => 'assets/css/device-slider-laptop.css',
		'digitalisimo-device-slider-desktop'    => 'assets/css/device-slider-desktop.css',
		'digitalisimo-device-slider-browser'    => 'assets/css/device-slider-browser.css',
		'digitalisimo-icon-nav-bar'             => 'assets/css/icon-nav-bar.css',
		'digitalisimo-advanced-button-effects'  => 'assets/css/advanced-button-effects.css',
		'digitalisimo-animated-link-carpo'      => 'assets/css/animated-link/carpo.css',
		'digitalisimo-animated-link-carme'      => 'assets/css/animated-link/carme.css',
		'digitalisimo-animated-link-dia'        => 'assets/css/animated-link/dia.css',
		'digitalisimo-animated-link-eirene'     => 'assets/css/animated-link/eirene.css',
		'digitalisimo-animated-link-elara'      => 'assets/css/animated-link/elara.css',
		'digitalisimo-animated-link-ersa'       => 'assets/css/animated-link/ersa.css',
		'digitalisimo-animated-link-helike'     => 'assets/css/animated-link/helike.css',
		'digitalisimo-animated-link-herse'      => 'assets/css/animated-link/herse.css',
		'digitalisimo-animated-link-io'         => 'assets/css/animated-link/io.css',
		'digitalisimo-animated-link-iocaste'    => 'assets/css/animated-link/iocaste.css',
		'digitalisimo-animated-link-kale'       => 'assets/css/animated-link/kale.css',
		'digitalisimo-animated-link-leda'       => 'assets/css/animated-link/leda.css',
		'digitalisimo-animated-link-metis'      => 'assets/css/animated-link/metis.css',
		'digitalisimo-animated-link-mneme'      => 'assets/css/animated-link/mneme.css',
		'digitalisimo-animated-link-thebe'      => 'assets/css/animated-link/thebe.css',
	);

	public static function init() {
		require_once __DIR__ . '/class-backdrop-filter.php';
		Backdrop_Filter_Extension::init();
		require_once __DIR__ . '/class-floating-effects.php';
		Floating_Effects_Extension::init();
		require_once __DIR__ . '/class-notation.php';
		Notation_Extension::init();
		require_once __DIR__ . '/class-shape-builder.php';
		Shape_Builder_Extension::init();
		require_once __DIR__ . '/class-text-gradient.php';
		Text_Gradient_Extension::init();
		require_once __DIR__ . '/class-image-shadow.php';
		Image_Shadow_Extension::init();
		// Rasgos propios sobre widgets nativos y sobre cualquier elemento.
		foreach ( array( 'class-posts-terms.php' => Posts_Terms::class, 'class-products-parts.php' => Products_Parts::class, 'class-acf-source.php' => Acf_Source::class, 'class-slides-templates.php' => Slides_Templates::class, 'class-figures.php' => Figures::class, 'class-element-link.php' => Element_Link::class, 'class-author-box-extras.php' => Author_Box_Extras::class, 'class-media-text-extras.php' => Media_Text_Extras::class, 'class-cart-title.php' => Cart_Title::class, 'class-divider-shapes.php' => Divider_Shapes::class, 'class-tooltip.php' => Tooltip::class, 'class-badge.php' => Badge::class, 'class-shortcode-guard.php' => Shortcode_Guard::class, 'class-text-relief.php' => Text_Relief::class, 'class-export-skip.php' => Export_Skip::class, 'class-particles-background.php' => Particles_Background_Extension::class ) as $file => $class ) {
			require_once __DIR__ . '/' . $file;
			$class::init();
		}
		// Guarda hacia delante (F4-Woo, V.10.2): sólo en las peticiones del editor.
		require_once __DIR__ . '/class-unknown-guard.php';
		Unknown_Guard::init();
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ), 20 );
		add_action( 'elementor/frontend/after_register_styles', array( __CLASS__, 'styles' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'scripts' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ), 20 );
	}

	public static function category( $manager ) {
		$categories = method_exists( $manager, 'get_categories' ) ? $manager->get_categories() : array();
		if ( ! isset( $categories['digitalisimo'] ) ) {
			$manager->add_category( 'digitalisimo', array( 'title' => 'DIGITALÍSIMO', 'icon' => 'eicon-star' ) );
		}
	}

	public static function styles() {
		if ( ! wp_style_is( 'digitalisimo-carousel-engine', 'registered' ) ) {
			wp_register_style( 'digitalisimo-carousel-engine', plugins_url( 'assets/css/carousel-engine.css', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION );
		}
		foreach ( self::WIDGETS as $handle => $widget ) {
			if ( empty( $widget['css'] ) ) {
				continue;
			}
			if ( ! wp_style_is( $handle, 'registered' ) ) {
				wp_register_style( $handle, plugins_url( $widget['css'], DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION );
			}
		}
		foreach ( self::VARIANT_STYLES as $handle => $css ) {
			if ( ! wp_style_is( $handle, 'registered' ) ) {
				wp_register_style( $handle, plugins_url( $css, DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION );
			}
		}
	}

	public static function scripts() {
		if ( ! wp_script_is( 'digitalisimo-qr-vendor', 'registered' ) ) {
			wp_register_script( 'digitalisimo-qr-vendor', plugins_url( 'modules/digitalisimo-widgets/assets/js/third-party/qrcode-generator.min.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-qr-code', 'registered' ) ) {
			wp_register_script( 'digitalisimo-qr-code', plugins_url( 'modules/digitalisimo-widgets/assets/js/qr-code.js', DIGITALISIMO_ELEMENTS_FILE ), array( 'digitalisimo-qr-vendor' ), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-notification', 'registered' ) ) {
			wp_register_script( 'digitalisimo-notification', plugins_url( 'assets/js/notification.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-google-reviews', 'registered' ) ) {
			wp_register_script( 'digitalisimo-google-reviews', plugins_url( 'assets/js/google-reviews.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		foreach ( array( 'image-compare', 'business-hours', 'marquee', 'table', 'video-player', 'device-slider' ) as $script ) {
			if ( ! wp_script_is( 'digitalisimo-' . $script, 'registered' ) ) {
				wp_register_script( 'digitalisimo-' . $script, plugins_url( 'assets/js/' . $script . '.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}
		}
		if ( ! wp_script_is( 'digitalisimo-reading-progress', 'registered' ) ) {
			wp_register_script( 'digitalisimo-reading-progress', plugins_url( 'assets/js/reading-progress.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-offcanvas', 'registered' ) ) {
			wp_register_script( 'digitalisimo-offcanvas', plugins_url( 'assets/js/offcanvas.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-vertical-menu', 'registered' ) ) {
			wp_register_script( 'digitalisimo-vertical-menu', plugins_url( 'assets/js/vertical-menu.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-content-switcher', 'registered' ) ) {
			wp_register_script( 'digitalisimo-content-switcher', plugins_url( 'assets/js/content-switcher.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-animated-heading', 'registered' ) ) {
			wp_register_script( 'digitalisimo-animated-heading', plugins_url( 'assets/js/animated-heading.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-carousel-engine', 'registered' ) ) {
			wp_register_script( 'digitalisimo-carousel-engine', plugins_url( 'assets/js/carousel-engine.js', DIGITALISIMO_ELEMENTS_FILE ), array( 'elementor-frontend' ), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		// Red neuronal y «Partículas en el fondo»: el mismo motor; el puente del editor sólo en su vista previa.
		if ( ! wp_script_is( 'digitalisimo-red-neuronal', 'registered' ) ) {
			wp_register_script( 'digitalisimo-red-neuronal', plugins_url( 'assets/js/red-neuronal.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-red-neuronal-editor', 'registered' ) ) {
			wp_register_script( 'digitalisimo-red-neuronal-editor', plugins_url( 'assets/js/red-neuronal-editor.js', DIGITALISIMO_ELEMENTS_FILE ), array( 'digitalisimo-red-neuronal' ), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		if ( ! wp_script_is( 'digitalisimo-scroll-button', 'registered' ) ) {
			wp_register_script( 'digitalisimo-scroll-button', plugins_url( 'assets/js/scroll-button.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}

	public static function widgets( $manager ) {
		if ( ! class_exists( '\\Elementor\\Widget_Base' ) ) {
			return;
		}
		self::styles();
		self::scripts();
		foreach ( self::WIDGETS as $id => $widget ) {
			if ( method_exists( $manager, 'get_widget_types' ) && $manager->get_widget_types( $id ) ) {
				continue;
			}
			require_once __DIR__ . '/' . $widget['file'];
			$manager->register( new $widget['class']() );
		}
		self::atomic_widgets( $manager );
		self::atomic_red_neuronal( $manager );
	}

	/**
	 * Red neuronal atómica (`e-digitalisimo-red-neuronal`) para el editor v4 y el MCP: sólo con el núcleo atómico cargado
	 * y los elementos atómicos activos; si no, no se carga ningún archivo.
	 */
	public static function atomic_red_neuronal( $manager ): bool {
		if ( ! class_exists( '\\Elementor\\Modules\\AtomicWidgets\\Elements\\Base\\Atomic_Widget_Base' ) || ! self::atomic_active() ) {
			return false;
		}
		if ( method_exists( $manager, 'get_widget_types' ) && $manager->get_widget_types( 'e-digitalisimo-red-neuronal' ) ) {
			return false;
		}
		require_once __DIR__ . '/atomic/class-atomic-red-neuronal.php';
		$manager->register( new Atomic_Red_Neuronal() );
		return true;
	}

	/**
	 * Widgets atómicos propios (editor v4 y servidor MCP, que sólo acepta widgets atómicos): hoy la marquesina
	 * (`e-digitalisimo-marquee`, caso digitalisimo.lat 2026-11-24). Sólo con el núcleo atómico cargado y los elementos
	 * atómicos activos en el sitio; si no, no se carga ningún archivo y nada cambia.
	 */
	public static function atomic_widgets( $manager ): bool {
		if ( ! class_exists( '\\Elementor\\Modules\\AtomicWidgets\\Elements\\Base\\Atomic_Widget_Base' ) || ! self::atomic_active() ) {
			return false;
		}
		if ( method_exists( $manager, 'get_widget_types' ) && $manager->get_widget_types( 'e-digitalisimo-marquee' ) ) {
			return false;
		}
		require_once __DIR__ . '/atomic/class-atomic-marquee.php';
		$manager->register( new Atomic_Marquee() );
		return true;
	}

	/** ¿Están activos los elementos atómicos (`e_atomic_elements`) en este sitio? */
	private static function atomic_active(): bool {
		$plugin = class_exists( '\\Elementor\\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( ! is_object( $plugin ) || ! isset( $plugin->experiments ) || ! is_object( $plugin->experiments ) || ! method_exists( $plugin->experiments, 'is_feature_active' ) ) {
			return false;
		}
		return (bool) $plugin->experiments->is_feature_active( 'e_atomic_elements' );
	}
}
