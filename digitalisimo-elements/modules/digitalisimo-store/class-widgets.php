<?php
namespace Digitalisimo\Elements\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Widgets de DIGITALÍSIMO Tienda en DIGITALÍSIMO Elements (docs/TIENDA.md §4.1): «Pago en una página», «Oferta en el
 * carrito» y «Oferta tras la compra». Se registran siempre que Tienda esté activo (así una página que los usa no pierde
 * sus datos al apagar un módulo); dibujan lo mismo que los shortcodes del módulo de Tienda, y con el módulo apagado no
 * dibujan nada en la tienda y, en el editor, dicen cómo encenderlo. Sin JavaScript propio en el editor.
 */
final class Widgets {
	/** nombre => array( archivo, clase, módulo de Tienda ). */
	const WIDGETS = array(
		'digitalisimo-store-onepage'     => array( 'widgets/class-onepage.php', 'Digitalisimo\\Elements\\Store\\Widgets\\Onepage', 'onepage' ),
		'digitalisimo-store-cart-offer'  => array( 'widgets/class-cart-offer.php', 'Digitalisimo\\Elements\\Store\\Widgets\\Cart_Offer', 'offers' ),
		'digitalisimo-store-after-offer' => array( 'widgets/class-after-offer.php', 'Digitalisimo\\Elements\\Store\\Widgets\\After_Offer', 'offers' ),
	);

	const NAMES = array(
		'onepage' => 'Pago en una página',
		'offers'  => 'Ofertas',
	);

	public static function init(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ), 20 );
		}
	}

	/** Registra los widgets (con Tienda activo y la base de widgets del núcleo). */
	public static function register( $manager ): void {
		if ( ! class_exists( 'Digitalisimo\\Store\\Modules', false ) || ! class_exists( '\\Elementor\\Widget_Base' ) || ! is_object( $manager ) ) {
			return;
		}
		require_once __DIR__ . '/widgets/class-base.php';
		foreach ( self::WIDGETS as $name => $widget ) {
			require_once __DIR__ . '/' . $widget[0];
			if ( class_exists( $widget[1], false ) ) {
				$manager->register( new $widget[1]() );
			}
		}
	}

	/** ¿Está cargado el módulo de Tienda de un widget? */
	public static function module_loaded( string $module ): bool {
		return class_exists( 'Digitalisimo\\Store\\Modules', false ) && \Digitalisimo\Store\Modules::is_loaded( $module );
	}

	/** El aviso del editor con el módulo apagado. */
	public static function notice( string $module ): string {
		return '<div class="elementor-alert elementor-alert-info">' . esc_html( sprintf( 'Enciende el módulo «%s» en Digitalisimo → Tienda → Módulos para que este widget se vea en la tienda.', self::NAMES[ $module ] ?? $module ) ) . '</div>';
	}

	/** ¿Se está dibujando en el editor o su vista previa? */
	public static function editing(): bool {
		if ( ! class_exists( '\\Elementor\\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) ) {
			return false;
		}
		$plugin = \Elementor\Plugin::$instance;
		return ( isset( $plugin->editor ) && is_object( $plugin->editor ) && method_exists( $plugin->editor, 'is_edit_mode' ) && $plugin->editor->is_edit_mode() ) || ( isset( $plugin->preview ) && is_object( $plugin->preview ) && method_exists( $plugin->preview, 'is_preview_mode' ) && $plugin->preview->is_preview_mode() );
	}
}
