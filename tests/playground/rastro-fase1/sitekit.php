<?php
/**
 * Plugin Name: Prueba de cabecera de terceros
 * Imita lo que imprime Site Kit en una portada con etiquetas (su código de la 1.193.0): los comentarios con su texto
 * traducible alrededor de la etiqueta y su verificación, que se debe conservar. Y un plugin que reescribe el título con
 * un búfer abierto en template_redirect y cerrado en wp_footer (no debe recibir 0 bytes).
 */
add_action(
	'wp_head',
	function () {
		printf( "\n<!-- %s -->\n", esc_html__( 'Google tag (gtag.js) snippet added by Site Kit', 'google-site-kit' ) );
		echo "<script id=\"google_gtagjs-js-after\">window.dataLayer = window.dataLayer || [];</script>\n";
		printf( "\n<!-- %s -->\n", esc_html__( 'End Google tag (gtag.js) snippet added by Site Kit', 'google-site-kit' ) );
		echo '<meta name="google-site-verification" content="prueba-verificacion" />' . "\n";
	}
);
add_action( 'wp_footer', function () { printf( "\n<!-- %s -->\n", esc_html__( 'Google AdSense snippet added by Site Kit', 'google-site-kit' ) ); } );
