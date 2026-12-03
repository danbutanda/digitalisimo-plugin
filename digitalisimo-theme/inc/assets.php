<?php
/**
 * DIGITALÍSIMO: hojas del tema. En paridad, las tres hojas de Hello sin cambios (con las mismas condiciones), alias
 * de sus handles para que lo que dependía de ellas siga imprimiéndose y, si Hello usaba su cabecera y pie
 * configurables, el CSS del kit en todas las páginas, como hacía Hello; fuera de paridad, sólo base.css.
 * El tema no encola JavaScript.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'digitalisimo_theme_enqueue_styles', 10 ); // El constructor encola en 20.

/** Encola las hojas del tema. */
function digitalisimo_theme_enqueue_styles() {
	$uri     = get_template_directory_uri() . '/assets/css/';
	$version = DIGITALISIMO_THEME_VERSION;
	if ( ! digitalisimo_theme_parity() ) {
		if ( apply_filters( 'digitalisimo_theme_enqueue_style', true, 'digitalisimo-theme' ) ) {
			wp_enqueue_style( 'digitalisimo-theme', $uri . 'base.css', array(), $version );
		}
		return;
	}
	$sheets = array(
		'digitalisimo-theme-parity-reset'         => array( 'parity/reset.css', ! digitalisimo_theme_hello_off( 'hello_style' ) && digitalisimo_theme_hello_filter( 'hello_elementor_enqueue_style', true ) ),
		'digitalisimo-theme-parity'               => array( 'parity/theme.css', ! digitalisimo_theme_hello_off( 'hello_theme' ) && digitalisimo_theme_hello_filter( 'hello_elementor_enqueue_theme_style', true ) ),
		'digitalisimo-theme-parity-header-footer' => array( 'parity/header-footer.css', digitalisimo_theme_show_header_footer( 'header' ) || digitalisimo_theme_show_header_footer( 'footer' ) ),
	);
	$marca = digitalisimo_theme_marca();
	foreach ( $sheets as $handle => $sheet ) {
		if ( apply_filters( 'digitalisimo_theme_enqueue_style', (bool) $sheet[1], $handle ) ) {
			$css = $marca ? digitalisimo_theme_sheet( $sheet[0] ) : '';
			if ( '' === $css ) {
				wp_enqueue_style( $handle, $uri . $sheet[0], array(), $version );
				continue;
			}
			// Marca propia: la misma hoja, en línea, para que la capa del front la renombre con el HTML.
			wp_register_style( $handle, false, array(), $version );
			wp_enqueue_style( $handle );
			wp_add_inline_style( $handle, $css );
		}
	}
	// Alias sin archivo: un estilo de terceros que dependa de una hoja de Hello no se descarta (sólo se registran).
	$aliases = array(
		'hello-elementor'               => 'digitalisimo-theme-parity-reset',
		'hello-elementor-theme-style'   => 'digitalisimo-theme-parity',
		'hello-elementor-header-footer' => 'digitalisimo-theme-parity-header-footer',
	);
	foreach ( $aliases as $alias => $handle ) {
		if ( ! wp_style_is( $alias, 'registered' ) ) {
			wp_register_style( $alias, false, wp_style_is( $handle, 'enqueued' ) ? array( $handle ) : array(), $version );
		}
	}
	// Con la cabecera y el pie configurables de Hello, Hello cargaba en todas las páginas el CSS del kit (colores y
	// tipografías globales): se conserva también mientras la conversión está pendiente o con todo oculto.
	$record = digitalisimo_theme_switch_record();
	$kit    = ! empty( $record['header_footer']['experiment'] ) && ! digitalisimo_theme_hello_off( 'header_footer' ) && digitalisimo_theme_hello_filter( 'hello_elementor_header_footer', true );
	if ( apply_filters( 'digitalisimo_theme_enqueue_style', $kit, 'elementor-kit' ) && did_action( 'elementor/loaded' ) && class_exists( 'Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->kits_manager ) && is_callable( array( \Elementor\Plugin::$instance->kits_manager, 'frontend_before_enqueue_styles' ) ) ) {
		\Elementor\Plugin::$instance->kits_manager->frontend_before_enqueue_styles();
	}
	// Con la cabecera generada desde la de Hello, su última regla (la altura mínima del contenido corto).
	$generated = $record['generated']['header'] ?? array();
	if ( is_array( $generated ) && ! empty( $generated['id'] ) && empty( $generated['retired'] ) && wp_style_is( 'digitalisimo-theme-parity', 'enqueued' ) ) {
		wp_add_inline_style( 'digitalisimo-theme-parity', '.elementor-location-header:has(>.dynamic-header)+.elementor,.dg-location-header:has(>.dynamic-header)+.dg{min-height:calc(100vh - 320px)}' );
	}
}

/**
 * ¿Está en vigor la marca propia de DIGITALÍSIMO Elements en esta petición (docs/MARCA_PROPIA.md)? Con ella, el HTML y
 * los bloques `<style>` del front salen con `dg-` en lugar de `elementor-`, pero las hojas de otros que se piden por URL
 * no se renombran: las de paridad, que buscan las clases del constructor, se imprimen entonces en línea.
 */
function digitalisimo_theme_marca() {
	$on = class_exists( 'Digitalisimo\\Elements\\Marca\\Toggle', false ) && is_callable( array( 'Digitalisimo\\Elements\\Marca\\Toggle', 'active' ) ) && call_user_func( array( 'Digitalisimo\\Elements\\Marca\\Toggle', 'active' ) );
	return (bool) apply_filters( 'digitalisimo_theme_marca', $on );
}

/**
 * El contenido de una hoja de paridad que nombra al constructor (para imprimirla en línea con la marca propia); '' si
 * no lo nombra (se sigue enlazando el archivo) o no se puede leer. Sus archivos siguen siendo los originales, byte a byte.
 */
function digitalisimo_theme_sheet( $file ) {
	static $cache = array();
	if ( ! isset( $cache[ $file ] ) ) {
		$path            = get_template_directory() . '/assets/css/' . $file;
		$css             = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- hoja propia del tema.
		$cache[ $file ] = false !== stripos( $css, 'elementor' ) ? $css : '';
	}
	return $cache[ $file ];
}
