<?php
/**
 * Marca propia (docs/MARCA_PROPIA.md, «Exportaciones»): el ZIP de varias plantillas y los kits salen con los nombres
 * propios con la marca en vigor, y al importar se aceptan los dos con la regla N-2. Sin WordPress ni el constructor:
 * - Z1 el ZIP de varias plantillas: `dg-<id>-<fecha>.json` dentro, plantilla de página propia y contenido igual;
 * - K1 el kit de salida: `digitalisimo_version`, plantillas de página, tipos y taxonomías del motor (claves, valores y
 *   rutas), metas `_dg_*` en el WXR y en `metadata`; el contenido del cliente y los medios igual;
 * - K2 ida y vuelta por el guardián y el normalizador reales (con la marca apagada): el kit limpio que lee el núcleo
 *   vuelve a tener los nombres del motor, entrada por entrada, como el original;
 * - K3 N-2: con todo apagado, un kit sin `digitalisimo_version` entra tal cual (una meta ajena `_dg_data` y un
 *   `digitalisimo_canvas` no cambian); con la marca en vigor se aceptan los dos nombres;
 * - K4 el filtro de la App (`elementor/export/kit/export-result`): con la marca apagada o para la nube, igual.
 * Falla con el código anterior (sin class-kit-names.php ni el ZIP de varias plantillas).
 */

namespace Elementor {
	class Plugin {
		public static $instance;
	}
}

namespace Elementor\Core {
	class Kit_Brand_Documents {
		public function get_document_type( $type, $fallback = true ) {
			return 'Elementor\Core\Kit_Brand_Doc';
		}
	}
	class Kit_Brand_Doc {
		public static function get_property( $name ) {
			return null;
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	$GLOBALS['fails']  = 0;
	$GLOBALS['checks'] = 0;
	function check( $ok, $what, $detail = '' ) {
		$GLOBALS['checks']++;
		if ( ! $ok ) {
			$GLOBALS['fails']++;
			echo 'FALLA ' . $what . ( '' !== $detail ? ' · ' . ( is_string( $detail ) ? $detail : json_encode( $detail, JSON_UNESCAPED_SLASHES ) ) : '' ) . "\n";
		}
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		echo "FALLA falta ZipArchive (nunca se omite)\n";
		exit( 1 );
	}
	$el = dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-marca';
	if ( ! is_file( $el . '/class-kit-names.php' ) ) {
		echo "FALLA no existe class-kit-names.php (código anterior: los kits salen con los nombres del motor)\n";
		exit( 1 );
	}
	function add_filter() {}
	function add_action() {}
	function apply_filters( $hook, $value ) {
		return $value;
	}
	function home_url() {
		return 'https://b.test';
	}
	function is_protected_meta( $key, $type = '' ) {
		return '' !== $key && '_' === $key[0];
	}
	function is_serialized( $data ) {
		return false;
	}
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
	function get_temp_dir() {
		return rtrim( sys_get_temp_dir(), '/' ) . '/';
	}
	function wp_json_encode( $value, $flags = 0 ) {
		return json_encode( $value, $flags );
	}
	function post_type_exists( $type ) {
		return in_array( $type, array( 'page', 'post', 'nav_menu_item', 'elementor_library' ), true );
	}
	function taxonomy_exists( $taxonomy ) {
		return in_array( $taxonomy, array( 'category', 'post_tag', 'nav_menu', 'elementor_library_category' ), true );
	}
	function get_allowed_mime_types() {
		return array( 'png' => 'image/png' );
	}
	\Elementor\Plugin::$instance            = new stdClass();
	\Elementor\Plugin::$instance->documents = new \Elementor\Core\Kit_Brand_Documents();

	foreach ( array( 'class-map.php', 'class-addons.php', 'class-toggle.php', 'class-transform.php', 'class-exports.php', 'class-kit-names.php' ) as $f ) {
		require $el . '/' . $f;
	}
	require dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-import/class-module.php';
	\Digitalisimo\Elements\Import\Module::register_autoloader();

	use Digitalisimo\Elements\Marca\Exports;
	use Digitalisimo\Elements\Marca\Kit_Names;
	use Digitalisimo\Elements\Marca\Map;
	use Digitalisimo\Elements\Import\Kits\Zip_Guard;
	use Digitalisimo\Elements\Import\Kits\Normalizer;

	Map::set_types( array( 'elementor_library_category' => 'digitalisimo_library_category', 'elementor_library_type' => 'digitalisimo_library_type', 'elementor_library' => 'digitalisimo_library' ) );

	$dir = sys_get_temp_dir() . '/digi-marca-kits-' . getmypid() . '-' . mt_rand();
	mkdir( $dir, 0700, true );
	$n   = 0;
	$zip = function ( array $files ) use ( $dir, &$n ) {
		$file = $dir . '/kit-' . ( ++$n ) . '.zip';
		$z    = new ZipArchive();
		$z->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		foreach ( $files as $path => $content ) {
			$z->addFromString( $path, is_string( $content ) ? $content : json_encode( $content, JSON_UNESCAPED_SLASHES ) );
		}
		$z->close();
		return $file;
	};
	$read = function ( string $file ) {
		$z   = new ZipArchive();
		$out = array();
		if ( true !== $z->open( $file ) ) {
			return $out;
		}
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$out[ $z->getNameIndex( $i ) ] = $z->getFromIndex( $i );
		}
		$z->close();
		ksort( $out );
		return $out;
	};

	// Z1 ------------------------------------------------------------------------------------------------------------
	if ( ! method_exists( Exports::class, 'templates_zip' ) ) {
		check( false, 'Z1 no existe Exports::templates_zip() (el ZIP de varias plantillas sale con los nombres del motor)' );
	} else {
		$tpl  = json_encode( array( 'content' => array( array( 'elType' => 'container', 'settings' => array( 'css_classes' => 'elementor-x' ) ) ), 'page_settings' => array( 'template' => 'elementor_header_footer' ), 'title' => 'Mi Elementor', 'type' => 'page' ) );
		$path = Exports::templates_zip( array( array( 'name' => 'elementor-12-2026-12-10.json', 'content' => $tpl ), array( 'name' => 'elementor-13-2026-12-10.json', 'content' => '{"content":[{"elType":"widget"}],"page_settings":[],"type":"section"}' ) ) );
		$got  = is_string( $path ) ? $read( $path ) : array();
		check( array( 'dg-12-2026-12-10.json', 'dg-13-2026-12-10.json' ) === array_keys( $got ), 'Z1 las plantillas van como dg-<id>-<fecha>.json', array_keys( $got ) );
		$one = json_decode( $got['dg-12-2026-12-10.json'] ?? '{}', true );
		check( 'digitalisimo_header_footer' === ( $one['page_settings']['template'] ?? '' ), 'Z1 la plantilla de página con nombre propio', $one );
		check( json_decode( $tpl, true )['content'] === ( $one['content'] ?? null ) && 'Mi Elementor' === ( $one['title'] ?? '' ), 'Z1 el contenido y el título del cliente no cambian', $one );
		check( 'dg-templates-2026-12-10.zip' === Exports::file_name( 'elementor-templates-2026-12-10.zip' ), 'Z1 el ZIP se llama dg-templates-<fecha>.zip' );
		check( 'x' === Exports::templates_bulk( 'x', 'trash', array( 1 ) ), 'Z1 otra acción en lote pasa igual' );
		if ( is_string( $path ) ) {
			unlink( $path );
		}
	}

	// Kit de origen, como lo escribe el núcleo con los runners de DIGITALÍSIMO Elements.
	$wxr = "<rss><channel><item>\n\t\t\t<title><![CDATA[Guía de Elementor]]></title>\n\t\t\t<wp:post_type><![CDATA[page]]></wp:post_type>\n"
		. "\t\t\t<category domain=\"elementor_library_category\" nicename=\"landing\"><![CDATA[Landing]]></category>\n"
		. "\t\t\t<wp:postmeta>\n\t\t\t\t<wp:meta_key><![CDATA[_wp_page_template]]></wp:meta_key>\n\t\t\t\t<wp:meta_value><![CDATA[elementor_canvas]]></wp:meta_value>\n\t\t\t</wp:postmeta>\n"
		. "\t\t\t<wp:postmeta>\n\t\t\t\t<wp:meta_key><![CDATA[_elementor_template_type]]></wp:meta_key>\n\t\t\t\t<wp:meta_value><![CDATA[wp-page]]></wp:meta_value>\n\t\t\t</wp:postmeta>\n"
		. "\t\t\t<wp:postmeta>\n\t\t\t\t<wp:meta_key><![CDATA[_elementor_de_otro]]></wp:meta_key>\n\t\t\t\t<wp:meta_value><![CDATA[x]]></wp:meta_value>\n\t\t\t</wp:postmeta>\n"
		. "</item></channel></rss>";
	$doc = array(
		'content'  => array( array( 'id' => 'a1', 'elType' => 'container', 'settings' => array( 'css_classes' => 'elementor-x', 'title' => 'elementor_canvas' ), 'elements' => array() ) ),
		'settings' => array( 'template' => 'elementor_canvas', 'hide_title' => 'yes' ),
		'metadata' => array( 'mi_meta' => 'elementor_library' ),
	);
	$original = array(
		'manifest.json'                                   => array(
			'name'              => 'kit',
			'title'             => 'Kit de Elementor',
			'version'           => '3.0',
			'elementor_version' => '4.3.5',
			'templates'         => array( '7' => array( 'title' => 'Cabecera', 'doc_type' => 'header' ) ),
			'content'           => array( 'page' => array( '9' => array( 'title' => 'Inicio', 'doc_type' => 'wp-page', 'terms' => array( array( 'taxonomy' => 'elementor_library_category', 'slug' => 'landing' ) ) ) ) ),
			'wp-content'        => array( 'page' => array( 11 ), 'elementor_library' => array( 12 ) ),
			'taxonomies'        => array( 'page' => array( 'elementor_library_category' ) ),
		),
		'site-settings.json'                              => array( 'settings' => array( 'default_page_template' => 'elementor_header_footer', 'container_width' => array( 'size' => 1140 ) ) ),
		'templates/7.json'                                => $doc,
		'content/page/9.json'                             => $doc,
		'taxonomies/elementor_library_category.json'      => array( array( 'term_id' => 3, 'name' => 'Landing', 'slug' => 'landing', 'taxonomy' => 'elementor_library_category' ) ),
		'digitalisimo/urls.json'                          => array( 'page:9' => '/inicio/', 'elementor_library:7' => '/?elementor_library=cabecera&elementor-preview=1' ),
		'wp-content/page/page.xml'                        => $wxr,
		'wp-content/elementor_library/elementor_library.xml' => str_replace( '[CDATA[page]]', '[CDATA[elementor_library]]', $wxr ),
	);
	$source = $zip( $original );

	// K1 ------------------------------------------------------------------------------------------------------------
	Kit_Names::set_active( true );
	$out_file = $dir . '/salida.zip';
	copy( $source, $out_file );
	check( true === Kit_Names::zip_out( $out_file ), 'K1 el ZIP del kit se reescribe' );
	$out = $read( $out_file );
	$want_paths = array( 'content/page/9.json', 'digitalisimo/urls.json', 'manifest.json', 'site-settings.json', 'taxonomies/digitalisimo_library_category.json', 'templates/7.json', 'wp-content/digitalisimo_library/digitalisimo_library.xml', 'wp-content/page/page.xml' );
	check( $want_paths === array_keys( $out ), 'K1 las rutas con tipos y taxonomías del motor salen con nombre propio', array_keys( $out ) );
	$man = json_decode( $out['manifest.json'] ?? '{}', true );
	check( isset( $man['digitalisimo_version'] ) && ! isset( $man['elementor_version'] ) && '4.3.5' === $man['digitalisimo_version'], 'K1 elementor_version → digitalisimo_version', $man );
	check( isset( $man['wp-content']['digitalisimo_library'] ) && array( 'digitalisimo_library_category' ) === $man['taxonomies']['page'] && 'digitalisimo_library_category' === $man['content']['page']['9']['terms'][0]['taxonomy'], 'K1 tipos y taxonomías del manifiesto con nombre propio', $man );
	check( 'Kit de Elementor' === $man['title'], 'K1 el título del kit (del cliente) no cambia' );
	$site = json_decode( $out['site-settings.json'] ?? '{}', true );
	check( 'digitalisimo_header_footer' === ( $site['settings']['default_page_template'] ?? '' ), 'K1 la plantilla de página por defecto del sitio con nombre propio', $site );
	foreach ( array( 'templates/7.json', 'content/page/9.json' ) as $p ) {
		$d = json_decode( $out[ $p ] ?? '{}', true );
		check( 'digitalisimo_canvas' === ( $d['settings']['template'] ?? '' ) && $doc['content'] === ( $d['content'] ?? null ) && $doc['metadata'] === ( $d['metadata'] ?? null ), "K1 {$p}: plantilla de página propia; elementos y metadata del cliente igual", $d );
	}
	$urls = json_decode( $out['digitalisimo/urls.json'] ?? '{}', true );
	check( array( 'page:9' => '/inicio/', 'digitalisimo_library:7' => '/?digitalisimo_library=cabecera&elementor-preview=1' ) === $urls, 'K1 urls.json: la clave <tipo>:<id> y la variable de consulta del tipo con nombre propio (lo demás igual)', $urls );
	$tax = json_decode( $out['taxonomies/digitalisimo_library_category.json'] ?? '[]', true );
	check( 'digitalisimo_library_category' === ( $tax[0]['taxonomy'] ?? '' ) && 'Landing' === $tax[0]['name'], 'K1 la taxonomía del archivo de términos', $tax );
	$x = $out['wp-content/page/page.xml'] ?? '';
	foreach ( array( 'domain="digitalisimo_library_category"', '<wp:meta_value><![CDATA[digitalisimo_canvas]]>', '<wp:meta_key><![CDATA[_dg_template_type]]>', '<wp:meta_key><![CDATA[_elementor_de_otro]]>', 'Guía de Elementor' ) as $want ) {
		check( false !== strpos( $x, $want ), "K1 el WXR lleva «{$want}»", $x );
	}
	check( false !== strpos( $out['wp-content/digitalisimo_library/digitalisimo_library.xml'] ?? '', '<wp:post_type><![CDATA[digitalisimo_library]]>' ), 'K1 el tipo del WXR con nombre propio' );
	$left = 0;
	foreach ( $out as $p => $text ) {
		$text  = str_replace( array( 'Guía de Elementor', 'Kit de Elementor', 'elementor-x', 'elementor_de_otro', '"title":"elementor_canvas"', '"mi_meta":"elementor_library"', 'elementor-preview' ), '', $text );
		$left += substr_count( strtolower( $text . $p ), 'elementor' );
	}
	check( 0 === $left, 'K1 fuera del contenido del cliente (y de una meta ajena) no queda «elementor»', $left );
	Kit_Names::set_active( false );
	$same = $dir . '/apagada.zip';
	copy( $source, $same );
	Kit_Names::export_file( $same );
	check( $read( $same ) === $read( $source ), 'K1 con la marca apagada, WP-CLI deja el kit igual' );

	// K2 ------------------------------------------------------------------------------------------------------------
	$clean = function ( string $file ) use ( $dir, $read ) {
		$inspection = Zip_Guard::inspect( $file );
		try {
			$normalized = Normalizer::run( $inspection );
			$target     = $dir . '/limpio-' . mt_rand() . '.zip';
			$normalized->write_zip( $target );
			return array( $read( $target ), $normalized );
		} finally {
			$inspection->cleanup();
		}
	};
	try {
		list( $back, $normalized ) = $clean( $out_file );
		list( $plain ) = $clean( $source );
		check( array_keys( $plain ) === array_keys( $back ), 'K2 el kit limpio tiene las rutas del motor', array_keys( $back ) );
		foreach ( $plain as $p => $text ) {
			check( isset( $back[ $p ] ) && $text === $back[ $p ], "K2 {$p}: igual que el kit exportado con la marca apagada", array( $text, $back[ $p ] ?? null ) );
		}
		check( '4.3.5' === ( $normalized->manifest()['elementor_version'] ?? '' ), 'K2 el manifiesto que lee el importador trae elementor_version', $normalized->manifest() );
	} catch ( \Throwable $e ) {
		check( false, 'K2 el guardián o el normalizador rechazaron el kit con nombres propios', $e->getMessage() );
	}

	// K3 ------------------------------------------------------------------------------------------------------------
	$foreign = $original;
	unset( $foreign['wp-content/elementor_library/elementor_library.xml'], $foreign['taxonomies/elementor_library_category.json'] );
	$foreign['manifest.json']['wp-content'] = array( 'page' => array( 11 ) );
	unset( $foreign['manifest.json']['taxonomies'] );
	$foreign['wp-content/page/page.xml'] = str_replace( array( '_elementor_template_type', 'elementor_canvas' ), array( '_dg_data', 'digitalisimo_canvas' ), $wxr );
	$foreign['templates/7.json']['settings']['template'] = 'digitalisimo_canvas';
	$foreign_file = $zip( $foreign );
	try {
		Kit_Names::set_active( false );
		list( $kept ) = $clean( $foreign_file );
		check( false !== strpos( $kept['wp-content/page/page.xml'] ?? '', '<wp:meta_key><![CDATA[_dg_data]]>' ) && false !== strpos( $kept['wp-content/page/page.xml'] ?? '', 'digitalisimo_canvas' ), 'K3 con todo apagado, un kit sin digitalisimo_version entra tal cual (meta ajena _dg_data)', $kept['wp-content/page/page.xml'] ?? '' );
		check( 'digitalisimo_canvas' === ( json_decode( $kept['templates/7.json'] ?? '{}', true )['settings']['template'] ?? '' ), 'K3 con todo apagado, los ajustes de un kit ajeno no cambian' );
		Kit_Names::set_active( true );
		list( $taken ) = $clean( $foreign_file );
		check( false !== strpos( $taken['wp-content/page/page.xml'] ?? '', '<wp:meta_key><![CDATA[_elementor_data]]>' ) && false !== strpos( $taken['wp-content/page/page.xml'] ?? '', '<wp:meta_value><![CDATA[elementor_canvas]]>' ), 'K3 con la marca en vigor se aceptan los dos nombres', $taken['wp-content/page/page.xml'] ?? '' );
		check( 'elementor_canvas' === ( json_decode( $taken['templates/7.json'] ?? '{}', true )['settings']['template'] ?? '' ), 'K3 con la marca en vigor, la plantilla de página propia entra con la del motor' );
		check( '_dg_precio' === Kit_Names::id_in( '_dg_precio' ) && 'digitalisimo_otra' === Kit_Names::id_in( 'digitalisimo_otra' ), 'K3 la vuelta nunca toca nombres propios ajenos' );
	} catch ( \Throwable $e ) {
		check( false, 'K3 el kit ajeno no pasó el guardián o el normalizador', $e->getMessage() );
	}

	// K4 ------------------------------------------------------------------------------------------------------------
	$result = array( 'manifest' => $original['manifest.json'], 'file' => base64_encode( (string) file_get_contents( $source ) ) );
	Kit_Names::set_active( false );
	check( $result === Kit_Names::export_result( $result, 'file' ), 'K4 con la marca apagada, la App recibe el kit de siempre' );
	Kit_Names::set_active( true );
	check( $result === Kit_Names::export_result( $result, 'cloud' ), 'K4 la exportación a la nube pasa igual' );
	$branded = Kit_Names::export_result( $result, 'file' );
	$file    = $dir . '/app.zip';
	file_put_contents( $file, base64_decode( $branded['file'] ) );
	check( $read( $file ) === $out && isset( $branded['manifest']['digitalisimo_version'] ), 'K4 con la marca en vigor, la App baja el mismo kit que WP-CLI y ve el manifiesto propio' );
	Kit_Names::set_active( null );

	// K5 (revisión): una meta ajena `_dg_css` junto a `_elementor_css` en la misma entrada no choca, ni al salir ni al
	// volver; el contenido del cliente (nombre y slug de un término, títulos, partes propias) no se renombra.
	$h_wxr = "<rss><channel><item>\n<title><![CDATA[Entrada]]></title>\n<wp:post_type><![CDATA[post]]></wp:post_type>\n"
		. "<wp:postmeta>\n<wp:meta_key><![CDATA[_dg_css]]></wp:meta_key>\n<wp:meta_value><![CDATA[ajeno]]></wp:meta_value>\n</wp:postmeta>\n"
		. "<wp:postmeta>\n<wp:meta_key><![CDATA[_elementor_css]]></wp:meta_key>\n<wp:meta_value><![CDATA[motor]]></wp:meta_value>\n</wp:postmeta>\n"
		. "</item>\n<item>\n<wp:post_type><![CDATA[page]]></wp:post_type>\n"
		. "<wp:postmeta>\n<wp:meta_key><![CDATA[_elementor_css]]></wp:meta_key>\n<wp:meta_value><![CDATA[sola]]></wp:meta_value>\n</wp:postmeta>\n"
		. "</item></channel></rss>";
	$metas = function ( string $xml ) {
		preg_match_all( '#<wp:meta_key><!\[CDATA\[([^\]]*)\]\]></wp:meta_key>\s*<wp:meta_value><!\[CDATA\[([^\]]*)#', $xml, $m, PREG_SET_ORDER );
		return array_map( static function ( $x ) { return $x[1] . '=' . $x[2]; }, $m );
	};
	$h_out = Exports::wxr( $h_wxr );
	check( array( '_dg_css=ajeno', '_elementor_css=motor', '_dg_css=sola' ) === $metas( $h_out ), 'K5 al salir, la meta del motor junto a una ajena con el nombre propio se queda como está (la otra entrada sí se renombra)', $metas( $h_out ) );
	check( array( '_dg_css=ajeno', '_elementor_css=motor', '_elementor_css=sola' ) === $metas( Kit_Names::wxr_in( $h_out ) ), 'K5 al volver, la meta ajena no se vuelve otra _elementor_css', $metas( Kit_Names::wxr_in( $h_out ) ) );
	$both = "<rss><channel><item>\n<wp:postmeta>\n<wp:meta_key><![CDATA[_dg_css]]></wp:meta_key>\n<wp:meta_value><![CDATA[a]]></wp:meta_value>\n</wp:postmeta>\n<wp:postmeta>\n<wp:meta_key><![CDATA[_elementor_css]]></wp:meta_key>\n<wp:meta_value><![CDATA[b]]></wp:meta_value>\n</wp:postmeta>\n</item></channel></rss>";
	check( array( '_dg_css=a', '_elementor_css=b' ) === $metas( Kit_Names::wxr_in( $both ) ), 'K5 un WXR propio con las dos metas en una entrada no pierde ninguna al entrar', $metas( Kit_Names::wxr_in( $both ) ) );
	$imp = Exports::wxr_import(
		array(
			'post_type' => 'digitalisimo_library',
			'postmeta'  => array( array( 'key' => '_dg_css', 'value' => 'ajeno' ), array( 'key' => '_elementor_css', 'value' => 'motor' ), array( 'key' => '_dg_data', 'value' => '[]' ) ),
		)
	);
	check( array( '_dg_css', '_elementor_css', '_elementor_data' ) === array_column( $imp['postmeta'] ?? array(), 'key' ), 'K5 el importador de WordPress (wxr_import): la ajena _dg_css junto a _elementor_css entra igual; _dg_data sola pasa al motor', $imp['postmeta'] ?? null );

	$h_kit = array(
		'manifest.json'            => array( 'name' => 'k', 'title' => 'elementor_library', 'version' => '3.0', 'elementor_version' => '4.3.5', 'wp-content' => array( 'post' => array( 1 ) ), 'taxonomies' => array( 'post' => array( array( 'name' => 'category', 'label' => 'elementor_library_category' ) ), 'elementor_library' => array( array( 'name' => 'elementor_library_category', 'label' => 'Categorías' ) ) ), 'content' => array( 'post' => array( '1' => array( 'title' => 'elementor_canvas', 'terms' => array( array( 'taxonomy' => 'category', 'slug' => 'elementor_library' ), array( 'taxonomy' => 'elementor_library_category', 'slug' => 'landing' ) ) ) ) ) ),
		'site-settings.json'       => array( 'settings' => array( 'template' => 'elementor_canvas', 'site_name' => 'elementor_library' ), 'theme' => array( 'slug' => 'elementor_library' ) ),
		'taxonomies/category.json' => array( array( 'term_id' => 3, 'name' => 'elementor_canvas', 'slug' => 'elementor_library', 'taxonomy' => 'category', 'description' => 'elementor_library_category' ) ),
		'taxonomies/elementor_library_category.json' => array( array( 'term_id' => 4, 'name' => 'elementor_library', 'slug' => 'elementor_library', 'taxonomy' => 'elementor_library_category' ) ),
		'digitalisimo/parte.json'  => array( 'elementor_library' => array( 'tipo' => 'elementor_library' ) ),
		'wp-content/post/post.xml' => $h_wxr,
	);
	$h_src = $zip( $h_kit );
	Kit_Names::set_active( true );
	Kit_Names::zip_out( $h_src );
	$h = $read( $h_src );
	Kit_Names::set_active( false );
	$hj = function ( string $p ) use ( $h ) {
		return json_decode( $h[ $p ] ?? 'null', true );
	};
	check( array( array( 'term_id' => 3, 'name' => 'elementor_canvas', 'slug' => 'elementor_library', 'taxonomy' => 'category', 'description' => 'elementor_library_category' ) ) === $hj( 'taxonomies/category.json' ), 'K5 el nombre, el slug y la descripción de un término (del cliente) no cambian', $hj( 'taxonomies/category.json' ) );
	check( array( array( 'term_id' => 4, 'name' => 'elementor_library', 'slug' => 'elementor_library', 'taxonomy' => 'digitalisimo_library_category' ) ) === $hj( 'taxonomies/digitalisimo_library_category.json' ), 'K5 de un término del motor sólo cambia su taxonomía (y la ruta)', $hj( 'taxonomies/digitalisimo_library_category.json' ) );
	$hm = $hj( 'manifest.json' );
	check( 'elementor_library' === ( $hm['title'] ?? '' ) && 'elementor_canvas' === ( $hm['content']['post']['1']['title'] ?? '' ) && 'elementor_library' === ( $hm['content']['post']['1']['terms'][0]['slug'] ?? '' ) && 'elementor_library_category' === ( $hm['taxonomies']['post'][0]['label'] ?? '' ), 'K5 manifiesto: títulos, etiquetas y slugs del cliente igual', $hm );
	check( 'digitalisimo_library_category' === ( $hm['content']['post']['1']['terms'][1]['taxonomy'] ?? '' ) && 'digitalisimo_library_category' === ( $hm['taxonomies']['digitalisimo_library'][0]['name'] ?? '' ) && isset( $hm['digitalisimo_version'] ), 'K5 manifiesto: lo estructural con nombre propio', $hm );
	$hs = $hj( 'site-settings.json' );
	check( 'digitalisimo_canvas' === ( $hs['settings']['template'] ?? '' ) && 'elementor_library' === ( $hs['settings']['site_name'] ?? '' ) && 'elementor_library' === ( $hs['theme']['slug'] ?? '' ), 'K5 site-settings: sólo la plantilla de página', $hs );
	check( $h_kit['digitalisimo/parte.json'] === $hj( 'digitalisimo/parte.json' ), 'K5 una parte propia de digitalisimo/ sale como está', $hj( 'digitalisimo/parte.json' ) );
	try {
		list( $h_back ) = $clean( $h_src );
		list( $h_plain ) = $clean( $zip( $h_kit ) );
		check( $h_plain === $h_back, 'K5 ida y vuelta: el kit limpio es el mismo que sin la marca (las dos metas y los términos del cliente intactos)', array_keys( array_diff_assoc( $h_plain, $h_back ) ) );
	} catch ( \Throwable $e ) {
		check( false, 'K5 el kit con choque de metas no pasó el guardián o el normalizador', $e->getMessage() );
	}

	array_map( 'unlink', glob( $dir . '/*' ) );
	rmdir( $dir );
	echo "\n$GLOBALS[fails] fallos de $GLOBALS[checks] comprobaciones\n";
	exit( $GLOBALS['fails'] ? 1 : 0 );
}
