<?php
/**
 * Prepara el sitio de la sonda en un paso aparte (así el paso siguiente arranca ya con el tema cargado por WordPress):
 * un tema clásico mínimo con dos áreas de widgets, dos lugares de menú, imagen destacada y formatos de entrada.
 */
require '/wordpress/wp-load.php';
$theme = WP_CONTENT_DIR . '/themes/clasico-de-prueba';
wp_mkdir_p( $theme );
file_put_contents( $theme . '/style.css', "/*\nTheme Name: Clásico de prueba\n*/" );
file_put_contents( $theme . '/index.php', '<?php wp_head(); if ( have_posts() ) { the_post(); the_content(); } dynamic_sidebar( "lateral" ); wp_footer();' );
file_put_contents( $theme . '/functions.php', '<?php add_action( "widgets_init", function () { register_sidebar( array( "name" => "Barra lateral", "id" => "lateral" ) ); register_sidebar( array( "name" => "Pie", "id" => "pie" ) ); } ); add_action( "after_setup_theme", function () { register_nav_menus( array( "principal" => "Menú principal", "pie" => "Menú del pie" ) ); add_theme_support( "post-thumbnails" ); add_theme_support( "post-formats", array( "aside", "gallery" ) ); } );' );
wp_clean_themes_cache();
switch_theme( 'clasico-de-prueba' );
