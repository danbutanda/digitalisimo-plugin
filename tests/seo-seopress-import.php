<?php
/**
 * Fase 2 de docs/fusion/seo-lo-mejor.md: el importador de SEOPress y SEOPress PRO traduce sus datos (contenidos, términos,
 * ajustes y redirecciones) sin pisar lo editado en DIGITALÍSIMO SEO, con las lecciones de las revisiones de la fase 1
 * (robots sólo cuenta como decisión si vale 1; datos viejos con el plugin inactivo; ninguna redirección importada sale
 * activa a otro host), y sus fases escriben lo traducido.
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
function is_serialized( $data ) { return is_string( $data ) && preg_match( '/^(a|O|s|i|b|d|N):/', trim( $data ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function add_action() {}
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-variables.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-rankmath-import.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-yoast-import.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seopress-import.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$sp  = Digitalisimo_Integrations_SEOPress_Import::class;
$ctx = array( 'keyword_max' => 3 );

// Plantillas: las variables de SEOPress (%%x%%) pasan a las propias (%x%).
check( array( '%title% %sep% %sitename%', array() ) === $sp::translate_template( '%%post_title%% %%sep%% %%sitetitle%%' ), 'Las variables comunes se traducen.' );
check( array( '%term% | %description% %search_query% %customfield(ciudad)% %sitedesc% %currentdate(j)% %focuskw%', array() ) === $sp::translate_template( '%%term_title%% | %%term_description%% %%search_keywords%% %%_cf_ciudad%% %%tagline%% %%currentday%% %%target_keyword%%' ), 'Alias, campos personalizados y fechas: ' . json_encode( $sp::translate_template( '%%term_title%% | %%term_description%% %%search_keywords%% %%_cf_ciudad%% %%tagline%% %%currentday%% %%target_keyword%%' ) ) );
check( array( '%title% %sep% %sitename%', array( 'wc_price' ) ) === $sp::translate_template( '%%post_title%% %%sep%% %%wc_price%% %%sep%% %%sitetitle%%' ), 'Una variable sin destino se quita sin dejar dos separadores seguidos.' );
check( array( '%title%', array( '_ct_marca' ) ) === $sp::translate_template( '%%post_title%% %%sep%% %%_ct_marca%%' ), 'Una taxonomía propia no tiene equivalente: se quita y se informa.' );
check( array( '%title% %sep% %sitename%', array() ) === Digitalisimo_Integrations_Yoast_Import::translate_template( '%%title%% %%sep%% %%sitename%%' ), 'Yoast sigue traduciendo igual con el traductor compartido.' );

// Contenidos.
$meta = array(
	'_seopress_titles_title'           => '%%post_title%% %%sep%% %%sitetitle%%',
	'_seopress_titles_desc'            => 'Destapamos caños en %%_cf_ciudad%%',
	'_seopress_analysis_target_kw'     => 'plomero, plomero urgente,Plomero,destapes,otra',
	'_seopress_robots_canonical'       => 'https://sitio.test/c/',
	'_seopress_robots_index'           => 'yes',
	'_seopress_robots_follow'          => 'yes',
	'_seopress_robots_imageindex'      => 'yes',
	'_seopress_robots_snippet'         => '',
	'_seopress_robots_breadcrumbs'     => 'Miga',
	'_seopress_robots_primary_cat'     => '12',
	'_seopress_robots_primary_term_marca' => '7',
	'_seopress_social_fb_title'        => 'Social',
	'_seopress_social_fb_img'          => 'https://sitio.test/a.jpg',
	'_seopress_social_twitter_title'   => 'Otro',
	'_seopress_pro_rich_snippets_type' => 'articles',
	'_seopress_redirections_enabled'   => 'yes',
	'_seopress_redirections_type'      => '301',
	'_seopress_redirections_value'     => 'https://sitio.test/nueva/?a=1&amp;b=2',
	'_seopress_analysis_data'          => array( 'score' => 80 ),
);
$post = $sp::map_post( $meta, array(), $ctx );
$set  = $post['set'];
check( '%title% %sep% %sitename%' === $set['title'] && 'Destapamos caños en %customfield(ciudad)%' === $set['description'], 'Título y descripción se importan traducidos: ' . json_encode( $set, JSON_UNESCAPED_UNICODE ) );
check( 'plomero,plomero urgente,destapes' === $set['keywords'] && 'https://sitio.test/c/' === $set['canonical'], 'Keywords sin repetir hasta el máximo, y canonical: ' . $set['keywords'] );
check( '1' === $set['noindex'] && '1' === $set['nofollow'] && '1' === $set['noimageindex'] && ! isset( $set['nosnippet'] ), '«yes» es activado y vacío no.' );
check( 'Miga' === $set['breadcrumb_title'] && '12' === $set['primary_category'] && '7' === $set['primary_marca'], 'Miga y categoría principal por taxonomía.' );
check( 'Social' === $set['social_title'] && 'https://sitio.test/a.jpg' === $set['social_image'] && in_array( 'twitter_differs', $post['notes'], true ), 'Un solo juego social, el de Facebook.' );
check( in_array( 'schema_manual', $post['notes'], true ), 'El schema manual de PRO se informa.' );
check( array( 'to' => 'https://sitio.test/nueva/?a=1&b=2', 'code' => 301, 'enabled' => true, 'logged' => '' ) === $set['_redirect'], 'La redirección propia del contenido, con las entidades decodificadas: ' . json_encode( $set['_redirect'] ) );
check( ! isset( $set['analysis_data'] ) && ! isset( $set['score'] ), 'Los análisis de SEOPress no se copian.' );
check( '15' === ( $sp::map_post( array( '_seopress_robots_primary_cat' => '15' ), array(), $ctx + array( 'post_type' => 'product' ) )['set']['primary_product_cat'] ?? '' ), 'En un producto la categoría principal es de product_cat.' );
check( array() === $sp::map_post( array( '_seopress_robots_primary_cat' => 'none', '_seopress_robots_index' => 'no' ), array(), $ctx )['set'], '«none» y «no» no escriben nada.' );

$edited = $sp::map_post( $meta, array( 'title' => 'Mío', 'keywords' => 'propia', 'canonical' => 'x', 'social_title' => 'S', 'primary_category' => '3', 'breadcrumb_title' => 'B' ), $ctx );
foreach ( array( 'title', 'keywords', 'canonical', 'social_title', 'primary_category', 'breadcrumb_title' ) as $key ) check( ! isset( $edited['set'][ $key ] ), 'Nunca se pisa lo editado: ' . $key );

// Robots: las cinco metas vacías del editor no son una decisión del sitio; una en 1 sí, y lo que no coincide se informa.
$ed = $sp::map_post( array( '_seopress_robots_index' => 'yes' ), array( 'noindex' => '', 'nofollow' => '', 'noarchive' => '', 'noimageindex' => '', 'nosnippet' => '' ), $ctx );
check( '1' === ( $ed['set']['noindex'] ?? '' ), 'Robots vacíos del editor no bloquean el noindex de SEOPress: ' . json_encode( $ed ) );
$rk = $sp::map_post( array( '_seopress_robots_index' => 'yes' ), array( 'nofollow' => '1', 'noindex' => '' ), $ctx );
check( ! isset( $rk['set']['noindex'] ) && in_array( 'robots_kept', $rk['notes'], true ), 'Un robots propio en 1 conserva los demás y se informa: ' . json_encode( $rk ) );
check( ! in_array( 'robots_kept', $sp::map_post( array( '_seopress_robots_index' => 'yes' ), array( 'noindex' => '1' ), $ctx )['notes'], true ), 'Sin diferencia no hay nota.' );
check( ! isset( $sp::map_post( array( '_seopress_robots_index' => 'yes' ), array( 'robots' => array( 'noindex' ) ), $ctx )['set']['noindex'] ), 'La meta robots antigua con algo también es una decisión.' );

// Datos viejos: SEOPress inactivo y el contenido con datos de otro plugin SEO: robots y canonical no se importan.
$old = $sp::map_post( array( '_seopress_robots_index' => 'yes', '_seopress_robots_canonical' => 'https://sitio.test/c/', '_seopress_titles_title' => 'T' ), array(), $ctx + array( 'stale' => true ) );
check( ! isset( $old['set']['noindex'] ) && ! isset( $old['set']['canonical'] ) && 'T' === ( $old['set']['title'] ?? '' ) && in_array( 'stale_skipped', $old['notes'], true ), 'Robots y canonical viejos no pisan el estado vigente: ' . json_encode( $old ) );

// Los textos sociales con variables no se importan (el front los publica tal cual).
$sv = $sp::map_post( array( '_seopress_social_fb_title' => '%%post_title%%', '_seopress_social_fb_img' => 'https://sitio.test/i.jpg' ), array(), $ctx );
check( ! isset( $sv['set']['social_title'] ) && 'https://sitio.test/i.jpg' === ( $sv['set']['social_image'] ?? '' ) && in_array( 'social_vars', $sv['notes'], true ), 'Textos sociales con variables: ' . json_encode( $sv ) );
$tw = $sp::map_post( array( '_seopress_social_twitter_title' => 'Solo X', '_seopress_social_twitter_img' => 'https://sitio.test/x.jpg' ), array(), $ctx );
check( 'Solo X' === $tw['set']['social_title'] && 'https://sitio.test/x.jpg' === $tw['set']['social_image'] && ! in_array( 'twitter_differs', $tw['notes'], true ), 'Sin datos de Facebook se usan los de X.' );

// Términos.
$term = $sp::map_term( array( '_seopress_titles_title' => '%%term_title%% %%sep%% %%sitetitle%%', '_seopress_titles_desc' => 'Todo de %%term_title%%', '_seopress_robots_index' => 'yes', '_seopress_robots_follow' => 'yes', '_seopress_robots_breadcrumbs' => 'Zapatos', '_seopress_robots_canonical' => 'https://x.test/', '_seopress_social_fb_title' => 'S', '_seopress_redirections_value' => '/otra/', '_seopress_redirections_enabled' => 'yes' ), array(), $ctx );
check( array( 'title' => '%term% %sep% %sitename%', 'description' => 'Todo de %term%', 'noindex' => '1', 'nofollow' => '1', 'breadcrumb_title' => 'Zapatos', '_redirect' => array( 'to' => '/otra/', 'code' => 301, 'enabled' => true, 'logged' => '' ) ) === $term['set'], 'El término se importa: ' . json_encode( $term['set'] ) );
foreach ( array( 'term_canonical', 'term_social' ) as $note ) check( in_array( $note, $term['notes'], true ), 'Falta la nota ' . $note );
check( ! isset( $sp::map_term( array( '_seopress_robots_index' => 'yes' ), array( 'nofollow' => '1' ), $ctx )['set']['noindex'] ) && '1' === ( $sp::map_term( array( '_seopress_robots_index' => 'yes' ), array( 'noindex' => '' ), $ctx )['set']['noindex'] ?? '' ), 'En términos, el mismo criterio de robots.' );

// Ajustes.
$defaults = array( 'seo_separator' => '|', 'noindex_authors' => 1, 'noindex_date_archives' => 1, 'seo_disable_author_archives' => 0, 'seo_title_post' => '%title% %sep% %sitename%', 'seo_organization_name' => '', 'seo_redirect_attachments' => 1, 'seo_strip_category_base' => 0, 'seo_breadcrumbs_home_label' => 'Inicio', 'seo_twitter_card' => 'summary_large_image' );
$so = array(
	'titles' => array(
		'seopress_titles_sep' => '-', 'seopress_titles_home_site_title' => '%%sitetitle%% %%sep%% %%tagline%%', 'seopress_titles_home_site_desc' => '%%tagline%%',
		'seopress_titles_single_titles' => array( 'post' => array( 'title' => '%%post_title%% %%sep%% %%sitetitle%%', 'description' => '%%post_excerpt%%' ), 'page' => array( 'title' => '%%post_title%%' ), 'servicio' => array( 'title' => '%%post_title%% en %%_cf_ciudad%%', 'noindex' => '1' ), 'attachment' => array( 'title' => '%%post_title%%' ) ),
		'seopress_titles_archive_titles' => array( 'servicio' => array( 'title' => 'Servicios %%sep%% %%sitetitle%%' ) ),
		'seopress_titles_tax_titles' => array( 'category' => array( 'title' => '%%term_title%% %%sep%% %%sitetitle%%', 'description' => '%%term_description%%' ), 'post_tag' => array( 'title' => 'Etiqueta %%term_title%%', 'noindex' => '1' ) ),
		'seopress_titles_archives_author_title' => '%%post_author%% %%sep%% %%sitetitle%%', 'seopress_titles_archives_author_noindex' => '1', 'seopress_titles_archives_date_disable' => '1', 'seopress_titles_noindex' => '1',
	),
	'social' => array( 'seopress_social_knowledge_type' => 'Organization', 'seopress_social_knowledge_name' => 'Plomería Sol', 'seopress_social_knowledge_img' => 'https://sitio.test/logo.png', 'seopress_social_knowledge_email' => 'hola@sitio.test', 'seopress_social_accounts_facebook' => 'https://facebook.com/sol', 'seopress_social_accounts_twitter' => '@plomeriasol', 'seopress_social_accounts_extra' => "https://tiktok.com/@sol\nno-es-url", 'seopress_social_facebook_img' => 'https://sitio.test/og.jpg', 'seopress_social_twitter_card_img_size' => 'default' ),
	'advanced' => array( 'seopress_advanced_advanced_google' => 'g-code', 'seopress_advanced_advanced_bing' => 'b-code', 'seopress_advanced_advanced_seznam' => 's-code', 'seopress_advanced_advanced_category_url' => '1' ),
	'pro' => array( 'seopress_breadcrumbs_enable' => '1', 'seopress_breadcrumbs_i18n_home' => 'Inicio del sitio', 'seopress_breadcrumbs_i18n_search' => 'Buscaste:', 'seopress_breadcrumbs_i18n_404' => '404 - Page not found', 'seopress_breadcrumbs_remove_blog_page' => '1', 'seopress_local_business_street_address' => 'Av. 1', 'seopress_404_redirect_home' => 'home', 'seopress_robots_enable' => '1', 'seopress_robots_file' => "User-agent: *\nDisallow: /x" ),
	'indexing' => array( 'seopress_instant_indexing_bing_api_key' => 'abc' ),
);
$opt = $sp::map_options( $so, array( 'seo_organization_name' => 'Ya editado', 'seo_breadcrumbs_home_label' => 'Inicio' ), $defaults, array( 'active' => true, 'pro_active' => true, 'schemas' => true ) );
$s   = $opt['set'];
check( '-' === $s['seo_separator'] && '%sitename% %sep% %sitedesc%' === $s['seo_title_home'] && '%sitedesc%' === $s['seo_description_home'], 'Separador y portada: ' . json_encode( $s, JSON_UNESCAPED_UNICODE ) );
check( '%title% %sep% %sitename%' === $s['seo_title_post'] && '%excerpt%' === $s['seo_description_post'] && '%title%' === $s['seo_title_page'] && '%term% %sep% %sitename%' === $s['seo_title_taxonomy'] && '%description%' === $s['seo_description_taxonomy'] && '%name% %sep% %sitename%' === $s['seo_title_author'], 'Plantillas comunes.' );
check( array( 'servicio' => array( 'title' => '%title% en %customfield(ciudad)%', 'archive_title' => 'Servicios %sep% %sitename%' ) ) === $s['_type_templates'] && array( 'post_tag' => array( 'title' => 'Etiqueta %term%' ) ) === $s['_tax_templates'], 'Plantillas por tipo, su archivo y por taxonomía; los adjuntos no: ' . json_encode( array( $s['_type_templates'], $s['_tax_templates'] ) ) );
check( 1 === $s['noindex_authors'] && 0 === $s['noindex_date_archives'] && 1 === $s['seo_disable_date_archives'] && 0 === $s['seo_disable_author_archives'], 'Casillas: ausente es «no»: ' . json_encode( $s ) );
check( 'Organization' === $s['seo_organization_type'] && ! isset( $s['seo_organization_name'] ) && 'https://sitio.test/logo.png' === $s['seo_logo'] && 'hola@sitio.test' === $s['seo_organization_email'] && 'https://sitio.test/og.jpg' === $s['seo_default_image'] && 'summary' === $s['seo_twitter_card'] && '@plomeriasol' === $s['seo_twitter_user'], 'Identidad y social, sin pisar el nombre editado.' );
check( array( 'https://facebook.com/sol', 'https://tiktok.com/@sol', 'https://x.com/plomeriasol' ) === $s['_profiles'], 'Perfiles oficiales: ' . json_encode( $s['_profiles'] ) );
check( 'g-code' === $s['seo_verify_google'] && 'b-code' === $s['seo_verify_bing'] && 1 === $s['seo_strip_category_base'] && 0 === $s['seo_redirect_attachments'], 'Verificación, base de categorías y adjuntos.' );
check( 'Inicio del sitio' === $s['seo_breadcrumbs_home_label'] && 'Buscaste: %s' === $s['seo_breadcrumbs_search_format'] && ! isset( $s['seo_breadcrumbs_404_label'] ) && 0 === $s['seo_breadcrumbs_blog_page'], 'Migas de PRO sin los textos en inglés.' );
foreach ( array( 'type_noindex', 'tax_noindex', 'site_noindex', 'other_verify', 'local_business', 'fallback_404', 'robots_file', 'indexnow_key', 'schema_auto', 'option_kept' ) as $note ) check( in_array( $note, $opt['notes'], true ), 'Falta la nota de ajustes ' . $note . ': ' . json_encode( $opt['notes'] ) );
check( ! isset( $sp::map_options( $so, array(), $defaults, array( 'active' => true ) )['set']['seo_breadcrumbs_home_label'] ), 'Con PRO inactivo no hay migas que conservar.' );
check( in_array( 'separator', $sp::map_options( array( 'titles' => array( 'seopress_titles_sep' => '>' ) ), array(), $defaults, array( 'active' => true ) )['notes'], true ), 'Un separador sin equivalente se informa.' );
$stale = $sp::map_options( $so, array(), $defaults, array( 'active' => false, 'pro_active' => false ) );
check( array() === $stale['set'] && in_array( 'options_stale', $stale['notes'], true ), 'Con SEOPress inactivo no se importa ningún ajuste, tampoco los que el sitio nunca guardó.' );
$live = $sp::map_options( array( 'titles' => array( 'seopress_titles_sep' => '|' ) ), array( 'noindex_authors' => 1 ), $defaults, array( 'active' => true ) );
check( 0 === ( $live['set']['noindex_authors'] ?? null ), 'Con SEOPress activo, un ajuste en su valor por defecto toma el vigente de SEOPress: ' . json_encode( $live ) );

// Redirecciones de SEOPress PRO.
$rctx = array( 'home_path' => '/', 'home_host' => 'sitio.test', 'slash' => true, 'serving' => true );
$rr   = function( array $row, array $c = array() ) use ( $sp, $rctx ) { return $sp::map_redirection( $row + array( 'id' => 1, 'code' => 301, 'enabled' => true, 'regex' => false, 'logged' => 'both' ), $c + $rctx ); };
$r = $rr( array( 'origin' => 'vieja-pagina/', 'to' => 'https://sitio.test/nueva/' ) );
check( array( array( 'pattern' => 'vieja-pagina/', 'comparison' => 'exact', 'ignore' => 'case' ) ) === $r['sources'] && 'https://sitio.test/nueva/' === $r['url_to'] && 301 === $r['header_code'] && 'active' === $r['status'] && 'seopress' === $r['origin'] && 'seopress:' . md5( 'plain|vieja-pagina/' ) === $r['import_key'] && ! isset( $r['_note'] ), 'Redirección exacta, sin distinguir mayúsculas como SEOPress: ' . json_encode( $r ) );
check( '/nueva/' === $rr( array( 'origin' => 'a', 'to' => 'nueva' ) )['url_to'] && '/nueva/' === $rr( array( 'origin' => 'a', 'to' => '/sub/nueva' ), array( 'home_path' => '/sub/' ) )['url_to'], 'Destino relativo resuelto con la portada y sin la subcarpeta.' );
$rx = $rr( array( 'origin' => '^/blog/(.*)$', 'to' => '/articulos/$1', 'regex' => true ) );
check( '^blog(?:/(.*))?$' === $rx['sources'][0]['pattern'] && 'regex' === $rx['sources'][0]['comparison'] && 'case' === $rx['sources'][0]['ignore'] && 'active' === $rx['status'], 'Una regex se traduce a las rutas propias: ' . json_encode( $rx ) );
$doubt = $rr( array( 'origin' => '/a|/b', 'to' => '/x/', 'regex' => true ) );
check( 'inactive' === $doubt['status'] && 'redirect_regex_review' === $doubt['_note'], 'Una regex dudosa entra inactiva y con nota.' );
$ext = $rr( array( 'origin' => 'tienda', 'to' => 'https://otra-tienda.test/' ) );
check( 'inactive' === $ext['status'] && 'redirect_external_review' === $ext['_note'] && 'https://otra-tienda.test/' === $ext['url_to'], 'Ninguna redirección importada sale activa a otro host: ' . json_encode( $ext ) );
check( 'redirect_disabled' === $rr( array( 'origin' => 'a', 'to' => '/b/', 'enabled' => false ) )['_note'] && 'redirect_disabled' === $rr( array( 'origin' => '^/a', 'to' => '/b/', 'regex' => true, 'logged' => '' ) )['_note'], 'Desactivada, o regex sin estado de sesión (SEOPress no la servía): inactiva.' );
// Revisión 2: un http(s) sin host legible lo abre el navegador como otro dominio: es externo.
foreach ( array( 'https:///otro.test/x', 'http:/otro.test/x', 'https:\\\\otro.test/x' ) as $odd ) {
	$o = $rr( array( 'origin' => 'raro', 'to' => $odd ) );
	check( null === $o || ( 'inactive' === $o['status'] && 'redirect_external_review' === ( $o['_note'] ?? '' ) ), 'Un destino «' . $odd . '» nunca entra activo: ' . json_encode( $o ) );
	check( $sp::external( $odd, 'sitio.test' ), 'external() lo reconoce: ' . $odd );
}
check( ! $sp::external( '/local/', 'sitio.test' ) && ! $sp::external( 'https://SITIO.test/x', 'sitio.test' ), 'Rutas del sitio y el propio dominio no son externos.' );
// Revisión 3: «//sitio.test/x» es del propio dominio: entra activa como ruta del sitio; «//otro.test» sigue sin importarse.
check( ! $sp::external( '//sitio.test/x', 'sitio.test' ) && $sp::external( '//otro.test/x', 'sitio.test' ), 'Un destino relativo al protocolo se juzga por su host.' );
$own = $rr( array( 'origin' => 'propio', 'to' => '//sitio.test/x/' ) );
check( $own && 'active' === $own['status'] && '/x/' === $own['url_to'] && ! isset( $own['_note'] ), 'Un destino //sitio.test/x/ entra activo como /x/: ' . json_encode( $own ) );
check( null === $rr( array( 'origin' => 'ajeno', 'to' => '//otro.test/x' ) ), 'Un destino //otro.test sigue sin importarse.' );
check( 'redirect_logged_in' === $rr( array( 'origin' => 'a', 'to' => '/b/', 'logged' => 'only_logged_in' ) )['_note'] && 'active' === $rr( array( 'origin' => 'a', 'to' => '/b/', 'logged' => 'only_not_logged_in' ) )['status'] && 'active' === $rr( array( 'origin' => 'a', 'to' => '/b/', 'logged' => '' ) )['status'], 'Sólo para conectados: inactiva; para visitantes o sin estado (exacta): activa.' );
check( 'redirect_stale' === $rr( array( 'origin' => 'a', 'to' => '/b/' ), array( 'serving' => false ) )['_note'], 'SEOPress PRO o su módulo apagados: inactiva y con nota.' );
$gone = $rr( array( 'origin' => 'borrada', 'to' => 'algo', 'code' => 410 ) );
check( 410 === $gone['header_code'] && '' === $gone['url_to'] && 'active' === $gone['status'], 'Un 410 no lleva destino.' );
check( null === $rr( array( 'origin' => 'a', 'to' => 'b', 'code' => 0 ) ) && null === $rr( array( 'origin' => '', 'to' => 'b' ) ) && null === $rr( array( 'origin' => 'a', 'to' => '' ) ) && null === $rr( array( 'origin' => 'a', 'to' => 'javascript:alert(1)' ) ) && null === $rr( array( 'origin' => "a\nb", 'to' => '/b/' ) ) && null === $rr( array( 'origin' => 'a', 'to' => '//otro.test/x' ) ), 'Sin tipo (registro de 404), sin origen, sin destino, esquema que no es http, control o //otro: no se importan.' );
check( 'Ofertas' === $rr( array( 'origin' => 'a', 'to' => '/b/', 'category' => 'Ofertas' ) )['category'], 'La categoría de la redirección se conserva.' );
check( '' === $sp::own_redirect_note( array( 'to' => '/x/', 'enabled' => true, 'logged' => 'both' ), true, 'sitio.test' ) && 'redirect_external_review' === $sp::own_redirect_note( array( 'to' => 'https://otro.test/', 'enabled' => true ), true, 'sitio.test' ) && 'redirect_stale' === $sp::own_redirect_note( array( 'to' => '/x/', 'enabled' => true ), false, 'sitio.test' ) && 'redirect_disabled' === $sp::own_redirect_note( array( 'to' => '/x/', 'enabled' => false ), true, 'sitio.test' ), 'Estado de la redirección propia de un contenido.' );

// Red, trabajo detenido y huella.
check( $sp::should_queue( true, true, true, true ) && $sp::should_queue( true, false, false, false ) && ! $sp::should_queue( true, false, true, false ) && ! $sp::should_queue( true, false, false, true ) && ! $sp::should_queue( false, true, false, false ), 'La red sólo encola sitios con SEOPress activo o sin datos propios ni de otro plugin SEO.' );
check( $sp::stalled( array( 'status' => 'running', 'tick' => 1000 ), 1301 ) && ! $sp::stalled( array( 'status' => 'running', 'tick' => 1000 ), 1100 ) && $sp::give_up( array( 'stuck' => 5 ) ) && ! $sp::give_up( array( 'stuck' => 4 ) ), 'Trabajo detenido y tope de reintentos.' );
check( $sp::fingerprint( array( '_seopress_titles_title' => 'a' ) ) === $sp::fingerprint( array( '_seopress_titles_title' => 'a', '_seopress_analysis_data' => 'x', '_seopress_social_fb_img_attachment_id' => '5', '_seopress_search_console_analysis_clicks' => '3' ) ), 'La huella ignora lo que SEOPress recalcula solo.' );

/* ---------------------------------------------------------------------- */
/* Fases contra un WordPress de mentira: lo traducido llega a las metas.   */
/* ---------------------------------------------------------------------- */

$GLOBALS['pm'] = array(
	5  => array( '_seopress_titles_title' => '%%post_title%% %%sep%% %%sitetitle%%', '_seopress_robots_index' => 'yes', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/destino/' ),
	6  => array( '_seopress_titles_desc' => 'Descripción', 'digitalisimo_seo_description' => 'Mía' ),
	7  => array( 'otra' => 'x' ),
	9  => array( '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_type' => '302', '_seopress_redirections_value' => 'https://otro.test/x' ),
	11 => array( '_seopress_robots_index' => 'yes', '_yoast_wpseo_title' => 'Y' ),
	// Reglas y registro de SEOPress PRO: sus metas no son de un contenido.
	50 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/nueva/', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_logged_status' => 'both', '_seopress_redirections_param' => 'exact_match' ),
	51 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/n/$1', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_enabled_regex' => 'yes', '_seopress_redirections_logged_status' => 'both' ),
	52 => array( 'seopress_404_count' => '3' ),
	53 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/z/', '_seopress_redirections_logged_status' => 'both' ),
	54 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/q/', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_logged_status' => 'both' ),
);
$GLOBALS['types'] = array( 5 => 'post', 6 => 'page', 7 => 'post', 9 => 'post', 11 => 'post', 50 => 'seopress_404', 51 => 'seopress_404', 52 => 'seopress_404', 53 => 'seopress_404', 54 => 'seopress_404' );
$GLOBALS['titles'] = array( 50 => 'vieja/', 51 => '^/blog/(.*)$', 52 => 'no-existe', 53 => 'apagada', 54 => 'ocupada' );
$GLOBALS['tm']   = array( 3 => array( '_seopress_titles_title' => '%%term_title%% en oferta', '_seopress_robots_index' => 'yes' ), 4 => array( 'otra' => 'x' ) );
$GLOBALS['opt']  = array( 'seopress_toggle' => array( 'toggle-404' => '1' ), 'permalink_structure' => '/%postname%/', 'active_plugins' => array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ) );
$GLOBALS['saved'] = array();
function get_post_meta( $id, $key = '', $single = false ) { $all = $GLOBALS['pm'][ $id ] ?? array(); if ( '' === $key ) { return array_map( function( $v ) { return array( $v ); }, $all ); } return $all[ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['pm'][ $id ][ $key ] = $value; return true; }
function get_term_meta( $id, $key = '', $single = false ) { $all = $GLOBALS['tm'][ $id ] ?? array(); if ( '' === $key ) { return array_map( function( $v ) { return array( $v ); }, $all ); } return $all[ $key ] ?? ''; }
function update_term_meta( $id, $key, $value ) { $GLOBALS['tm'][ $id ][ $key ] = $value; return true; }
/** `unregistered`: términos de una taxonomía que sólo registra el subsitio (desde la red, get_term() da invalid_taxonomy). */
function get_term( $id ) { if ( in_array( $id, (array) ( $GLOBALS['unregistered'] ?? array() ), true ) ) return new WP_Error( 'invalid_taxonomy', 'Taxonomía no válida.' ); return isset( $GLOBALS['tm'][ $id ] ) ? (object) array( 'term_id' => $id ) : null; }
function get_term_link( $id ) { if ( in_array( $id, (array) ( $GLOBALS['unregistered'] ?? array() ), true ) ) return new WP_Error( 'invalid_taxonomy', 'Taxonomía no válida.' ); return 'https://sitio.test/categoria/t-' . $id . '/'; }
function ms_is_switched() { return ! empty( $GLOBALS['switched'] ); }
function get_post_type( $id ) { return $GLOBALS['types'][ $id ] ?? 'post'; }
function wp_get_object_terms() { return array(); }
function wp_list_pluck( $list, $field ) { return array_map( function( $row ) use ( $field ) { return is_array( $row ) ? $row[ $field ] : $row->$field; }, $list ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { private $c; public function __construct( $c = '', $m = '' ) { $this->c = $c; } public function get_error_code() { return $this->c; } }
function update_meta_cache() {}
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opt'][ $key ] = $value; return true; }
function get_option( $key, $default = false ) { return $GLOBALS['opt'][ $key ] ?? $default; }
function is_multisite() { return false; }
function esc_url_raw( $url ) { return preg_match( '#^https?://#', (string) $url ) ? (string) $url : ''; }
function sanitize_textarea_field( $s ) { $s = strip_tags( (string) $s ); while ( preg_match( '/%[a-f0-9]{2}/i', $s, $m ) ) $s = str_replace( $m[0], '', $s ); return trim( $s ); }
function sanitize_text_field( $s ) { return preg_replace( '/[\r\n\t ]+/', ' ', sanitize_textarea_field( $s ) ); }
function get_post_status( $id ) { return $GLOBALS['status'][ $id ] ?? 'publish'; }
function get_permalink( $id ) { return 'https://sitio.test/entrada-' . $id . '/'; }
function home_url( $path = '' ) { return 'https://sitio.test' . $path; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
class Digitalisimo_Integrations_Redirections {
	public static $refreshed = 0;
	public static function table() { return 'wp_digitalisimo_redirections'; }
	public static function maybe_install() {}
	public static function refresh_index() { self::$refreshed++; }
	public static function origin_taken( array $source ) { return 'ocupada' === $source['pattern']; }
	public static function relative( $uri, $home_path = '/' ) { return array( trim( (string) parse_url( $uri, PHP_URL_PATH ), '/' ), '' ); }
	public static function save( array $data, $id = 0, $refresh = true ) { if ( '' === $data['url_to'] && ! in_array( $data['header_code'], array( 410, 451 ), true ) ) return new WP_Error(); $GLOBALS['saved'][ $data['import_key'] ] = $data; return 1; }
	/** Fase 2b: reglas que DIGITALÍSIMO SEO sirve (por clave de importación). */
	public static $serving = array();
	public static function serves( $import_key, array $source ) { return ! empty( self::$serving[ $import_key ] ); }
}
final class Fake_Wpdb {
	public $postmeta = 'wp_postmeta', $posts = 'wp_posts', $termmeta = 'wp_termmeta', $options = 'wp_options';
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { $i = 0; return preg_replace_callback( '/%[sd]/', function( $m ) use ( $args, &$i ) { $v = $args[ $i++ ]; return '%d' === $m[0] ? (string) (int) $v : "'" . $v . "'"; }, $sql ); }
	public function get_col( $sql ) {
		$after = preg_match( '/(?:post_id|term_id) > (\d+)/', $sql, $m ) ? (int) $m[1] : 0;
		$terms = false !== strpos( $sql, 'termmeta' );
		$ids   = array();
		foreach ( $terms ? $GLOBALS['tm'] : $GLOBALS['pm'] as $id => $meta ) {
			if ( $id <= $after || ( ! $terms && preg_match( "/NOT IN \\(([^)]*)\\)/", $sql, $not ) && false !== strpos( $not[1], "'" . get_post_type( $id ) . "'" ) ) ) continue;
			foreach ( array_keys( $meta ) as $key ) if ( 0 === strpos( $key, '_seopress_' ) ) { $ids[] = $id; break; }
		}
		return $ids;
	}
	public function get_results( $sql ) {
		$GLOBALS['results_sql'][] = $sql;
		$after = preg_match( '/ID > (\d+)/', $sql, $m ) ? (int) $m[1] : 0;
		$rows  = array();
		foreach ( $GLOBALS['types'] as $id => $type ) if ( 'seopress_404' === $type && $id > $after ) $rows[] = array( 'ID' => $id, 'post_title' => $GLOBALS['titles'][ $id ] );
		return $rows;
	}
	public $term_taxonomy = 'wp_term_taxonomy';
	public function get_var( $sql ) {
		if ( preg_match( '/term_taxonomy WHERE term_id = (\d+)/', $sql, $m ) ) return isset( $GLOBALS['tm'][ (int) $m[1] ] ) ? (int) $m[1] : null;
		if ( false !== strpos( $sql, 'post_content LIKE' ) ) { $GLOBALS['content_sql'] = $sql; return $GLOBALS['content_found'] ?? null; }
		return preg_match( "/import_key = '([^']*)'/", $sql, $m ) && isset( $GLOBALS['saved'][ $m[1] ] ) ? 1 : null;
	}
}
$GLOBALS['wpdb'] = new Fake_Wpdb();

$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
check( true === $sp::phase_posts( $job ), 'Los contenidos caben en un lote.' );
check( '%title% %sep% %sitename%' === $GLOBALS['pm'][5]['digitalisimo_seo_title'] && '1' === $GLOBALS['pm'][5]['digitalisimo_seo_noindex'], 'La fase de contenidos escribe lo traducido.' );
check( 'Mía' === $GLOBALS['pm'][6]['digitalisimo_seo_description'], 'La fase de contenidos no pisa lo editado.' );
check( ! isset( $GLOBALS['pm'][50]['digitalisimo_seo_title'] ) && ! isset( $GLOBALS['pm'][50][ $sp::DONE_META ] ), 'Las reglas de SEOPress PRO no se tratan como contenidos.' );
$own = $GLOBALS['saved']['seopress-post:5'] ?? null;
check( $own && 'entrada-5' === $own['sources'][0]['pattern'] && 'https://sitio.test/destino/' === $own['url_to'] && 'active' === $own['status'] && 'seopress' === $own['origin'], 'La redirección propia de un contenido (SEOPress la servía) entra activa desde su URL: ' . json_encode( $own ) );
check( 'inactive' === ( $GLOBALS['saved']['seopress-post:9']['status'] ?? '' ) && isset( $job['notes']['redirect_external_review'] ), 'La de un contenido hacia otro dominio entra inactiva y con nota.' );
check( '1' === ( $GLOBALS['pm'][11]['digitalisimo_seo_noindex'] ?? '' ), 'Con SEOPress activo, los datos de Yoast del mismo contenido no hacen viejos los de SEOPress.' );
check( 2 === $job['done']['posts'] && 2 === $job['done']['redirections'] && ! empty( $job['refresh'] ), 'Recuentos de la fase de contenidos y el índice pendiente de rehacer: ' . json_encode( $job ) );
unset( $GLOBALS['saved']['seopress-post:5'] );
$GLOBALS['pm'][5]['digitalisimo_seo_title'] = '';
$again = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$sp::phase_posts( $again );
check( '' === $GLOBALS['pm'][5]['digitalisimo_seo_title'] && ! isset( $GLOBALS['saved']['seopress-post:5'] ) && empty( $again['done']['posts'] ), 'Volver a importar no rellena lo vaciado ni recrea la redirección borrada: ' . json_encode( $again ) );
check( 4 === ( $again['notes']['already_imported']['count'] ?? 0 ), 'Los ya importados sin cambios se cuentan: ' . json_encode( $again ) );
$GLOBALS['pm'][5]['_seopress_titles_desc'] = 'Nueva en SEOPress';
$changed = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$sp::phase_posts( $changed );
check( 'Nueva en SEOPress' === ( $GLOBALS['pm'][5]['digitalisimo_seo_description'] ?? '' ), 'Si las metas de SEOPress cambiaron, el contenido se vuelve a importar.' );
$GLOBALS['pm'][5]['digitalisimo_seo_title'] = '';
$forced = array( 'cursor' => 0, 'done' => array(), 'notes' => array(), 'force' => 1 );
$sp::phase_posts( $forced );
check( '%title% %sep% %sitename%' === $GLOBALS['pm'][5]['digitalisimo_seo_title'], '«Importar todo de nuevo» ignora la marca.' );

// Con SEOPress inactivo y datos de otro plugin, robots y canonical quedan fuera y el contenido no se marca.
$GLOBALS['opt']['active_plugins'] = array();
$GLOBALS['pm'][12] = array( '_seopress_robots_index' => 'yes', 'rank_math_title' => 'RM' );
$GLOBALS['types'][12] = 'post';
$stale_job = array( 'cursor' => 11, 'done' => array(), 'notes' => array() );
$sp::phase_posts( $stale_job );
check( ! isset( $GLOBALS['pm'][12]['digitalisimo_seo_noindex'] ) && ! isset( $GLOBALS['pm'][12][ $sp::DONE_META ] ) && isset( $stale_job['notes']['stale_skipped'] ), 'Datos viejos: no se importan ni se marca el contenido: ' . json_encode( $stale_job ) );
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );

$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
check( true === $sp::phase_terms( $job ), 'Los términos caben en un lote.' );
check( '%term% en oferta' === $GLOBALS['tm'][3]['digitalisimo_seo_title'] && '1' === $GLOBALS['tm'][3]['digitalisimo_seo_noindex'] && ! isset( $GLOBALS['tm'][4]['digitalisimo_seo_title'] ), 'La fase de términos escribe lo traducido.' );
// Revisión crítica M2: desde la red, un término de una taxonomía que sólo registra el subsitio se importa igual.
$GLOBALS['tm'][78] = array( '_seopress_titles_title' => 'Zona sur' );
$GLOBALS['unregistered'] = array( 78 );
$zona = array( 'cursor' => 77, 'done' => array(), 'notes' => array() );
$sp::phase_terms( $zona );
check( 'Zona sur' === ( $GLOBALS['tm'][78]['digitalisimo_seo_title'] ?? '' ), 'Un término de una taxonomía sólo del subsitio también se importa: ' . json_encode( $GLOBALS['tm'][78] ) );
$GLOBALS['unregistered'] = array();
unset( $GLOBALS['tm'][78] );
$GLOBALS['tm'][3]['digitalisimo_seo_title'] = '';
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$sp::phase_terms( $job );
check( '' === $GLOBALS['tm'][3]['digitalisimo_seo_title'], 'Volver a importar no rellena el término que el dueño vació.' );

$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array(), 'refresh' => 1 );
check( true === $sp::phase_redirections( $job ), 'Las redirecciones caben en un lote.' );
$plain = $GLOBALS['saved'][ 'seopress:' . md5( 'plain|vieja/' ) ] ?? null;
$regex = $GLOBALS['saved'][ 'seopress:' . md5( 'regex|^/blog/(.*)$' ) ] ?? null;
$off   = $GLOBALS['saved'][ 'seopress:' . md5( 'plain|apagada' ) ] ?? null;
check( $plain && 'active' === $plain['status'] && 'https://sitio.test/nueva/' === $plain['url_to'] && $regex && 'active' === $regex['status'] && '^blog(?:/(.*))?$' === $regex['sources'][0]['pattern'], 'La fase de redirecciones importa las reglas de la lista: ' . json_encode( array( $plain, $regex ) ) );
check( $off && 'inactive' === $off['status'] && isset( $job['notes']['redirect_disabled'] ), 'Una desactivada entra inactiva.' );
check( ! isset( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|ocupada' ) ] ) && isset( $job['notes']['redirect_origin_taken'] ), 'No se crea una regla con un origen ya ocupado.' );
check( 1 === ( $job['notes']['log_404']['count'] ?? 0 ) && ! isset( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|no-existe' ) ] ), 'El registro de 404 de SEOPress no se importa y se informa.' );
check( 3 === $job['done']['redirections'] && 1 === Digitalisimo_Integrations_Redirections::$refreshed && ! isset( $job['refresh'] ), 'El índice se rehace una vez al terminar: ' . json_encode( $job ) );
unset( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|vieja/' ) ] );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$sp::phase_redirections( $job );
check( ! isset( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|vieja/' ) ] ) && 2 === Digitalisimo_Integrations_Redirections::$refreshed, 'Volver a importar no recrea la borrada; el índice se rehace siempre al terminar (revisión crítica 2, A4: una pasada cortada lo dejaba viejo).' );
// Playground de la fase 2b: una importación cortada después de guardar sus reglas y antes de anotarlas dejaba el índice
// sin rehacer, y la siguiente (que las encuentra guardadas) tampoco lo rehacía: las reglas activas no se servían.
$GLOBALS['saved'][ 'seopress:' . md5( 'plain|vieja/' ) ] = array( 'status' => 'active' );
$keys = $GLOBALS['opt'][ $sp::KEYS ];
unset( $keys[ 'seopress:' . md5( 'plain|vieja/' ) ] );
$GLOBALS['opt'][ $sp::KEYS ] = $keys;
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$sp::phase_redirections( $job );
check( 3 === Digitalisimo_Integrations_Redirections::$refreshed && isset( $GLOBALS['opt'][ $sp::KEYS ][ 'seopress:' . md5( 'plain|vieja/' ) ] ) && isset( $job['notes']['redirect_repaired'] ), 'Una regla guardada por una importación cortada se anota (con su nota, porque cambia lo que se sirve) y el índice se rehace: ' . json_encode( $job['notes'] ) );
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php' );
$GLOBALS['titles'][55] = 'sin-pro'; $GLOBALS['types'][55] = 'seopress_404'; $GLOBALS['pm'][55] = $GLOBALS['pm'][50];
$job = array( 'cursor' => 54, 'done' => array(), 'notes' => array() );
$sp::phase_redirections( $job );
check( 'inactive' === ( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|sin-pro' ) ]['status'] ?? '' ) && isset( $job['notes']['redirect_stale'] ), 'Sin SEOPress PRO activo las reglas de la lista entran inactivas.' );


/* ---------------------------------------------------------------------- */
/* Revisión 1 de la fase 2 (seo-f2-reports/REVISION-1.md).                 */
/* ---------------------------------------------------------------------- */

// Un borrador con redirección no se marca como importado: al publicarlo, «Volver a importar» trae su redirección.
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );
$GLOBALS['pm'][60] = array( '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_type' => '301', '_seopress_redirections_value' => '/destino-borrador/' );
$GLOBALS['types'][60] = 'post'; $GLOBALS['status'][60] = 'draft';
$draft = array( 'cursor' => 59, 'done' => array(), 'notes' => array() );
$sp::phase_posts( $draft );
check( isset( $draft['notes']['redirect_unpublished'] ) && ! isset( $GLOBALS['pm'][60][ $sp::DONE_META ] ), 'Un borrador con redirección no queda marcado: ' . json_encode( $draft ) );
$GLOBALS['status'][60] = 'publish';
$draft = array( 'cursor' => 59, 'done' => array(), 'notes' => array() );
$sp::phase_posts( $draft );
check( isset( $GLOBALS['saved']['seopress-post:60'] ) && isset( $GLOBALS['pm'][60][ $sp::DONE_META ] ), 'Ya publicado, la siguiente importación trae su redirección.' );

// SEOPress PRO sólo servía sus redirecciones con su módulo en '1': sin el interruptor entran inactivas.
unset( $GLOBALS['opt']['seopress_toggle'] );
$GLOBALS['titles'][61] = 'sin-interruptor'; $GLOBALS['types'][61] = 'seopress_404'; $GLOBALS['pm'][61] = $GLOBALS['pm'][54];
$job = array( 'cursor' => 60, 'done' => array(), 'notes' => array() );
$sp::phase_redirections( $job );
check( 'inactive' === ( $GLOBALS['saved'][ 'seopress:' . md5( 'plain|sin-interruptor' ) ]['status'] ?? '' ) && isset( $job['notes']['redirect_stale'] ), 'Sin toggle-404 en 1 las reglas entran inactivas: ' . json_encode( $job ) );
$GLOBALS['opt']['seopress_toggle'] = array( 'toggle-404' => '0' );
check( ! $sp::serving(), 'Con el módulo apagado tampoco se servían.' );
$GLOBALS['opt']['seopress_toggle'] = array( 'toggle-404' => '1' );
check( $sp::serving(), 'Con el módulo en 1, sí.' );

// Los datos de términos de Yoast viven en la opción wpseo_taxonomy_meta: con SEOPress inactivo hacen viejos sus robots.
$GLOBALS['opt']['active_plugins'] = array();
$GLOBALS['opt']['wpseo_taxonomy_meta'] = array( 'category' => array( 8 => array( 'wpseo_noindex' => 'index' ) ) );
$GLOBALS['tm'][8] = array( '_seopress_robots_index' => 'yes', '_seopress_titles_title' => 'T8' );
$sp::import_term( 8 );
check( ! isset( $GLOBALS['tm'][8]['digitalisimo_seo_noindex'] ) && 'T8' === ( $GLOBALS['tm'][8]['digitalisimo_seo_title'] ?? '' ) && ! isset( $GLOBALS['tm'][8][ $sp::DONE_META ] ), 'Términos con datos de Yoast y SEOPress inactivo: robots viejos fuera y sin marca.' );
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );

// Parámetros: SEOPress sólo redirigía la dirección exacta sin parámetros («exact_match») o los quitaba; DIGITALÍSIMO también
// redirige con parámetros y los pasa al destino: se informa.
$params = $sp::map_redirection( array( 'id' => 1, 'origin' => 'a', 'to' => '/b/', 'code' => 301, 'enabled' => true, 'regex' => false, 'logged' => 'both', 'param' => 'exact_match' ), array( 'home_path' => '/', 'home_host' => 'sitio.test', 'slash' => true, 'serving' => true ) );
check( 'active' === $params['status'] && 'redirect_params' === ( $params['_info'] ?? '' ), 'exact_match se importa activa y con nota informativa: ' . json_encode( $params ) );
check( ! isset( $sp::map_redirection( array( 'id' => 1, 'origin' => 'a', 'to' => '/b/', 'code' => 301, 'enabled' => true, 'logged' => 'both', 'param' => 'with_ignored_param' ), array( 'home_host' => 'sitio.test', 'serving' => true ) )['_info'] ), 'with_ignored_param se comporta igual: sin nota.' );
check( isset( $sp::note_labels()['redirect_params'] ), 'La nota de parámetros tiene su texto.' );
$GLOBALS['titles'][62] = 'con-parametros'; $GLOBALS['types'][62] = 'seopress_404'; $GLOBALS['pm'][62] = $GLOBALS['pm'][50];
$job = array( 'cursor' => 61, 'done' => array(), 'notes' => array() );
$sp::phase_redirections( $job );
check( isset( $job['notes']['redirect_params'] ), 'La fase lee _seopress_redirections_param y lo informa: ' . json_encode( $job ) );

/* ---------------------------------------------------------------------- */
/* Fase 2b: DIGITALÍSIMO Migración retira SEOPress sólo si nada cambia.     */
/* ---------------------------------------------------------------------- */

// La base de las categorías de productos de SEOPress también se importa (como la de Rank Math).
$woo = $sp::map_options( array( 'advanced' => array( 'seopress_advanced_advanced_product_cat_url' => '1' ) ), array(), $defaults + array( 'seo_strip_product_cat_base' => 0 ), array( 'active' => true ) );
check( 1 === ( $woo['set']['seo_strip_product_cat_base'] ?? null ) && 0 === ( $woo['set']['seo_strip_category_base'] ?? null ), 'Quitar /product-category/ pasa a DIGITALÍSIMO SEO: ' . json_encode( $woo ) );

$so2  = array( 'advanced' => array( 'seopress_advanced_advanced_google' => 'g-1', 'seopress_advanced_advanced_pinterest' => 'p-1', 'seopress_advanced_advanced_seznam' => 's-1', 'seopress_advanced_advanced_category_url' => '1', 'seopress_advanced_advanced_product_cat_url' => '1' ) );
$ours = array( 'seo_verify_google' => 'g-1', 'seo_verify_pinterest' => 'p-1', 'seo_strip_category_base' => 1, 'seo_strip_product_cat_base' => 1, 'seo_redirect_enabled' => 1 );
$ok   = array( 'served' => 3, 'missing' => array() );
check( array() === $sp::retire_gaps_from( $so2, $ours, $ok, array( 'woo' => true ) ), 'Con todo importado igual, retirar SEOPress no cambia nada (Seznam no bloquea: va al informe).' );
$gaps = $sp::retire_gaps_from( $so2, array( 'seo_verify_pinterest' => '' ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'Pinterest' ), 'Un código de verificación que no quedó igual no deja retirarlo: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $sp::retire_gaps_from( $so2, array( 'seo_strip_category_base' => 0 ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'base de las categorías' ), 'La base de las categorías distinta cambiaría URL: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $sp::retire_gaps_from( $so2, array( 'seo_strip_product_cat_base' => 0 ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'productos' ), 'La base de las categorías de productos distinta cambiaría URL: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( array() === $sp::retire_gaps_from( $so2, array( 'seo_strip_product_cat_base' => 0 ) + $ours, $ok, array( 'woo' => false ) ), 'Sin WooCommerce, la base de productos no publica nada.' );
$gaps = $sp::retire_gaps_from( $so2, $ours, array( 'served' => 3, 'missing' => array( 'vieja/', 'entrada-5' ) ), array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], '2 redirecciones' ) && false !== strpos( $gaps[0], 'entrada-5' ), 'Las redirecciones que SEOPress servía y no quedaron activas no dejan retirarlo: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $sp::retire_gaps_from( $so2, array( 'seo_redirect_enabled' => 0 ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'apagad' ), 'Con las redirecciones de DIGITALÍSIMO SEO apagadas, las de SEOPress dejarían de funcionar.' );
// Revisión crítica B2: DIGITALÍSIMO SEO apagado o sin mapa del sitio con el de SEOPress encendido.
$gaps = $sp::retire_gaps_from( $so2, array( 'enable_seo' => 0 ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'apagado' ), 'Con DIGITALÍSIMO SEO apagado no se retira SEOPress.' );
$xml  = array( 'sitemap' => array( 'seopress_xml_sitemap_general_enable' => '1' ) ) + $so2;
$gaps = $sp::retire_gaps_from( $xml, array( 'sitemap_enabled' => 0 ) + $ours, $ok, array( 'woo' => true, 'toggles' => array( 'toggle-xml-sitemap' => '1' ) ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'mapa del sitio' ), 'Sin mapa propio y con el de SEOPress encendido, tampoco: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( array() === $sp::retire_gaps_from( $xml, array( 'sitemap_enabled' => 0 ) + $ours, $ok, array( 'woo' => true, 'toggles' => array( 'toggle-xml-sitemap' => '0' ) ) ), 'Con el módulo de mapas de SEOPress apagado, no.' );
// Revisión crítica M4: robots de archivos y adjuntos distintos.
$arch = array( 'titles' => array( 'seopress_titles_archives_author_noindex' => '1' ) ) + $so2;
$gaps = $sp::retire_gaps_from( $arch, array( 'noindex_authors' => 0, 'noindex_date_archives' => 0, 'seo_disable_author_archives' => 0, 'seo_disable_date_archives' => 0, 'seo_redirect_attachments' => 0 ) + $ours, $ok, array( 'woo' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'autores' ), 'Los robots de archivos distintos no dejan retirarlo: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
// Revisión crítica B3: Google Analytics de SEOPress (GA4) pasa a DIGITALÍSIMO SEO; si no lo publicaría igual, no se retira.
$ga  = array( 'analytics' => array( 'seopress_google_analytics_enable' => '1', 'seopress_google_analytics_ga4' => 'G-ABC123XYZ' ) );
$opt = $sp::map_options( $ga, array(), $defaults + array( 'perf_tracking_enabled' => 0, 'perf_ga4_id' => '' ), array( 'active' => true, 'toggles' => array( 'toggle-google-analytics' => '1' ) ) );
check( 'G-ABC123XYZ' === ( $opt['set']['perf_ga4_id'] ?? '' ) && 1 === ( $opt['set']['perf_tracking_enabled'] ?? null ), 'El GA4 de SEOPress se importa y enciende la medición propia: ' . json_encode( $opt ) );
check( ! isset( $sp::map_options( $ga, array(), $defaults, array( 'active' => true, 'toggles' => array( 'toggle-google-analytics' => '0' ) ) )['set']['perf_ga4_id'] ), 'Con el módulo de analítica de SEOPress apagado, no (no lo publicaba).' );
$track = array( 'perf_tracking_enabled' => 1, 'perf_ga4_id' => 'G-ABC123XYZ' ) + $ours;
check( array() === $sp::retire_gaps_from( $ga + $so2, $track, $ok, array( 'woo' => true, 'toggles' => array( 'toggle-google-analytics' => '1' ), 'tracking_conflict' => '' ) ), 'Con la medición propia lista y el mismo GA4, se puede retirar.' );
$gaps = $sp::retire_gaps_from( $ga + $so2, array( 'perf_ga4_id' => '' ) + $track, $ok, array( 'woo' => true, 'toggles' => array( 'toggle-google-analytics' => '1' ), 'tracking_conflict' => '' ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'Google Analytics' ), 'Sin el mismo GA4 en la medición propia, no: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $sp::retire_gaps_from( $ga + $so2, $track, $ok, array( 'woo' => true, 'toggles' => array( 'toggle-google-analytics' => '1' ), 'tracking_conflict' => 'Falta analizar Custom Code' ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'Custom Code' ), 'Si la medición propia no saldría (su comprobación de duplicados), tampoco: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( $sp::serves_analytics_from( $ga['analytics'], array( 'toggle-google-analytics' => '1' ) ) && ! $sp::serves_analytics_from( $ga['analytics'], array() ), 'SEOPress publica la analítica sólo con su módulo encendido (la medición propia se calla mientras tanto).' );
// Menor: migas en uso con las propias apagadas.
$gaps = $sp::retire_gaps_from( $so2, array( 'seo_breadcrumbs' => 0 ) + $ours, $ok, array( 'woo' => true, 'breadcrumbs_used' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'migas' ), 'Migas en uso con las propias apagadas.' );

// Contra el sitio: lo que SEOPress servía (lista de PRO con su módulo y las propias de cada contenido) frente a lo activo.
// (PHP declara la clase al cargar el archivo: antes de esta línea contesta los valores por defecto.)
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $fallback = null ) { $ours = $GLOBALS['ours'] ?? array(); return array_key_exists( $key, $ours ) ? $ours[ $key ] : $fallback; } }
Digitalisimo_Integrations_Redirections::$serving = array();
$GLOBALS['ours'] = array( 'seo_strip_category_base' => 0, 'seo_redirect_enabled' => 1 );
$GLOBALS['opt']  = array( 'seopress_toggle' => array( 'toggle-404' => '1' ), 'permalink_structure' => '/%postname%/', 'active_plugins' => array() );
$GLOBALS['pm']    = array(
	5  => array( '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_type' => '301', '_seopress_redirections_value' => '/destino/' ),
	6  => array( '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_type' => '301', '_seopress_redirections_value' => '/solo-sesion/', '_seopress_redirections_logged_status' => 'only_logged_in' ),
	7  => array( '_seopress_redirections_value' => '/apagada/' ),
	50 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/nueva/', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_logged_status' => 'both' ),
	53 => array( '_seopress_redirections_type' => '301', '_seopress_redirections_value' => 'https://sitio.test/z/', '_seopress_redirections_logged_status' => 'both' ),
);
$GLOBALS['types']  = array( 5 => 'post', 6 => 'post', 7 => 'post', 50 => 'seopress_404', 53 => 'seopress_404' );
$GLOBALS['titles'] = array( 50 => 'vieja/', 53 => 'apagada' );
$GLOBALS['tm']     = array();
$GLOBALS['status'] = array();
check( array() === $sp::retire_gaps(), 'Con SEOPress inactivo no hay nada que cambie al retirarlo.' );
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );
$gaps = $sp::retire_gaps();
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], '2 redirecciones' ) && false !== strpos( $gaps[0], 'vieja/' ) && false !== strpos( $gaps[0], 'entrada-5' ) && false === strpos( $gaps[0], 'apagada' ) && false === strpos( $gaps[0], 'entrada-6' ), 'Cuentan la regla de la lista que PRO servía y la propia del contenido; no la desactivada ni la de sólo usuarios conectados: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
Digitalisimo_Integrations_Redirections::$serving[ 'seopress:' . md5( 'plain|vieja/' ) ] = true;
Digitalisimo_Integrations_Redirections::$serving['seopress-post:5'] = true;
check( array() === $sp::retire_gaps(), 'Ya activas en DIGITALÍSIMO SEO, se puede retirar: ' . json_encode( $sp::retire_gaps(), JSON_UNESCAPED_UNICODE ) );
$GLOBALS['opt']['seopress_toggle'] = array( 'toggle-404' => '0' );
Digitalisimo_Integrations_Redirections::$serving = array( 'seopress-post:5' => true );
check( array() === $sp::retire_gaps(), 'Con el módulo de redirecciones de PRO apagado, su lista no se servía: no cuenta.' );
// Revisión crítica M6: la lista de PRO se lee filtrada por tipo (sin el registro de 404) y con presupuesto de tiempo.
$GLOBALS['opt']['seopress_toggle'] = array( 'toggle-404' => '1' );
$GLOBALS['results_sql'] = array();
$sp::retire_gaps();
check( (bool) preg_grep( '/_seopress_redirections_type/', (array) $GLOBALS['results_sql'] ), 'La consulta de la lista filtra por tipo: ' . json_encode( $GLOBALS['results_sql'] ) );
$sp::$retire_budget = 0;
$gaps = $sp::retire_gaps();
check( $gaps && false !== strpos( implode( ' ', $gaps ), 'no se terminó' ), 'Sin tiempo para comprobarlas todas, no se retira: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$sp::$retire_budget = 15;
// Revisión crítica 2 (A1): sólo el caso simple de su analítica se importa y deja retirar SEOPress: GA4 «G-…», sin
// consentimiento, sin roles excluidos, sin eventos de tienda o seguimiento, sin dimensiones ni dominios enlazados.
$simple = array( 'seopress_google_analytics_enable' => '1', 'seopress_google_analytics_ga4' => 'G-ABC123XYZ' );
$on     = array( 'toggle-google-analytics' => '1' );
check( array() === $sp::analytics_issues( $simple ) && 'G-ABC123XYZ' === $sp::ga4_from( $simple, $on ), 'El caso simple se importa.' );
foreach ( array(
	'consentimiento'      => array( 'seopress_google_analytics_disable' => '1' ),
	'roles'               => array( 'seopress_google_analytics_roles' => array( 'administrator' => '1' ) ),
	'eventos'             => array( 'seopress_google_analytics_purchases' => '1' ),
	'eventos '            => array( 'seopress_google_analytics_download_tracking_enable' => '1' ),
	' eventos'            => array( 'seopress_google_analytics_view_item_list' => '1' ),
	' eventos '           => array( 'seopress_google_analytics_select_item' => '1' ),
	'eventos  '           => array( 'seopress_google_analytics_not_found_tracking' => '1' ),
	'dimensiones'         => array( 'seopress_google_analytics_cd_author' => 'dimension1' ),
	'dominios'            => array( 'seopress_google_analytics_linker_domains' => 'otro.test' ),
	'G-'                  => array( 'seopress_google_analytics_ga4' => 'UA-123-1' ),
) as $what => $extra ) {
	$issues = $sp::analytics_issues( $extra + $simple );
	check( $issues && false !== strpos( implode( ' ', $issues ), trim( $what ) ) && '' === $sp::ga4_from( $extra + $simple, $on ), 'Con ' . trim( $what ) . ' no se importa: ' . json_encode( $issues, JSON_UNESCAPED_UNICODE ) );
}
check( array() === $sp::analytics_issues( array( 'seopress_google_analytics_cd_author' => 'none' ) + $simple ), 'Una dimensión en «none» no cuenta.' );
$same = array( 'seo_verify_google' => 'g-1', 'seo_verify_pinterest' => 'p-1', 'seo_strip_category_base' => 1, 'seo_strip_product_cat_base' => 1, 'seo_redirect_enabled' => 1, 'perf_tracking_enabled' => 1, 'perf_ga4_id' => 'G-ABC123XYZ' );
$gaps = $sp::retire_gaps_from( array( 'analytics' => array( 'seopress_google_analytics_disable' => '1' ) + $simple ) + $so2, $same, $ok, array( 'woo' => true, 'toggles' => $on, 'tracking_conflict' => '' ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'consentimiento' ), 'Con consentimiento no se retira aunque la medición propia tenga el mismo GA4: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
// Revisión crítica B1: SEOPress y PRO en otras carpetas siguen activos y sirviendo.
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress-10/seopress.php', 'wp-seopress-pro-viejo/seopress-pro.php' );
check( $sp::active() && $sp::source_active() && $sp::serving(), 'SEOPress y PRO en otras carpetas están activos y PRO sirve su lista.' );
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );

// Revisión crítica 2 (menor): desde la red, el término de una taxonomía sólo del subsitio con redirección propia queda
// pendiente («impórtalas desde la pantalla de cada sitio») y sin marca, no como inválida.
$GLOBALS['opt']['active_plugins'] = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' );
$GLOBALS['tm'][79] = array( '_seopress_titles_title' => 'Zona este', '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_value' => '/este/' );
$GLOBALS['unregistered'] = array( 79 );
$GLOBALS['switched'] = true;
$res = $sp::import_term( 79 );
check( in_array( 'redirect_network', $res['notes'], true ) && ! isset( $GLOBALS['tm'][79][ $sp::DONE_META ] ), 'Pendiente de su sitio y sin marca: ' . json_encode( $res ) );
$GLOBALS['switched'] = false;
$GLOBALS['unregistered'] = array();

echo "Importador de SEOPress: plantillas, contenidos, términos, ajustes, redirecciones y fases correctos.\n";
