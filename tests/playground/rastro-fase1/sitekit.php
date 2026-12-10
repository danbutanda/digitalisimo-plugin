<?php
/**
 * Plugin Name: Prueba de cabecera de terceros
 * Imita lo que imprime un plugin de analítica: su generator con una función anónima (no se puede desenganchar), sus
 * comentarios y sus etiquetas de verificación y de analítica, que se deben conservar.
 */
add_action(
	'wp_head',
	function () {
		echo '<meta name="generator" content="Site Kit by Google 1.165.0" />' . "\n";
		echo "<!-- Google tag (gtag.js) snippet added by Site Kit -->\n<script id=\"google_gtagjs-js-after\">window.dataLayer = window.dataLayer || [];</script>\n<!-- End Google tag (gtag.js) snippet added by Site Kit -->\n";
		echo '<meta name="google-site-verification" content="prueba-verificacion" />' . "\n";
	}
);
add_action( 'wp_footer', function () { echo "<!-- Google AdSense snippet added by Site Kit -->\n"; } );
