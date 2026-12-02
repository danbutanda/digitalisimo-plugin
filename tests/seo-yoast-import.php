<?php
/**
 * Fase 1 de docs/fusion/seo-lo-mejor.md: el importador de Yoast SEO y Yoast SEO Premium traduce sus datos (contenidos,
 * términos, ajustes y redirecciones) sin pisar lo editado en DIGITALÍSIMO SEO, y sus fases escriben lo traducido.
 */
define( 'ABSPATH', __DIR__ );
define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/digi-seo-yoast-' . getmypid() );
register_shutdown_function( function () { exec( 'rm -rf ' . escapeshellarg( WP_PLUGIN_DIR ) ); } );
function is_serialized( $data ) { return is_string( $data ) && preg_match( '/^(a|O|s|i|b|d|N):/', trim( $data ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function add_action() {}
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-variables.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-rankmath-import.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-yoast-import.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$y   = Digitalisimo_Integrations_Yoast_Import::class;
$ctx = array( 'keyword_max' => 3 );

// Plantillas: las variables de Yoast (%%x%%) pasan a las propias (%x%); nunca quedan signos sueltos.
check( array( '%title% %page% %sep% %sitename%', array() ) === $y::translate_template( '%%title%% %%page%% %%sep%% %%sitename%%' ), 'Las variables comunes se traducen.' );
check( array( '%term% | %description% %search_query% %customfield(precio)% %category% %tags% %date(Y)%', array() ) === $y::translate_template( '%%term_title%% | %%category_description%% %%searchphrase%% %%cf_precio%% %%ct_category%% %%tag%% %%post_year%%' ), 'Los alias, los campos personalizados y la fecha con formato se traducen.' );
check( array( '%title% %sep% %sitename%', array( 'wc_price' ) ) === $y::translate_template( '%%title%% %%sep%% %%wc_price%% %%sep%% %%sitename%%' ), 'Una variable sin destino se quita sin dejar dos separadores seguidos.' );
check( array( '%title%', array( 'pagetotal' ) ) === $y::translate_template( '%%title%% %%sep%% %%pagetotal%%' ), 'El separador que queda en un extremo sobra.' );
check( array( 'Plomería 24 h en Monterrey', array() ) === $y::translate_template( 'Plomería 24 h en Monterrey' ), 'Un texto sin variables sale tal cual.' );
check( array( '50% de descuento %sep% %sitename%', array() ) === $y::translate_template( '50% de descuento %%sep%% %%sitename%%' ), 'Un % suelto del texto se conserva.' );

// Keywords: la principal primero y las adicionales de Premium (JSON), sin repetir y hasta el máximo del sitio.
check( 'macetas,macetas de barro,jardín' === $y::focus_keywords( 'macetas', '[{"keyword":"macetas de barro","score":"good"},{"keyword":"Macetas"},{"keyword":"jardín"},{"keyword":"otra"}]', 3 ), 'Keywords adicionales de Premium.' );
check( 'uno dos' === $y::focus_keywords( '', array( array( 'focuskw' => 'uno, dos' ) ), 5 ), 'El formato antiguo y una coma dentro de una keyword no la parten en dos.' );
check( '' === $y::focus_keywords( '', 'basura', 5 ), 'Un JSON ilegible no importa nada.' );

// Contenidos.
$meta = array(
	'_yoast_wpseo_title'                => '%%title%% %%sep%% %%sitename%%',
	'_yoast_wpseo_metadesc'             => 'Destapamos caños en %%cf_ciudad%%',
	'_yoast_wpseo_focuskw'              => 'plomero',
	'_yoast_wpseo_focuskeywords'        => '[{"keyword":"plomero urgente"}]',
	'_yoast_wpseo_canonical'            => 'https://sitio.test/c/',
	'_yoast_wpseo_meta-robots-noindex'  => '1',
	'_yoast_wpseo_meta-robots-nofollow' => '1',
	'_yoast_wpseo_meta-robots-adv'      => 'noimageindex,nosnippet',
	'_yoast_wpseo_is_cornerstone'       => '1',
	'_yoast_wpseo_opengraph-title'      => 'Social',
	'_yoast_wpseo_opengraph-image'      => 'https://sitio.test/a.jpg',
	'_yoast_wpseo_twitter-title'        => 'Otro',
	'_yoast_wpseo_bctitle'              => 'Miga',
	'_yoast_wpseo_primary_category'     => '12',
	'_yoast_wpseo_primary_product_cat'  => '0',
	'_yoast_wpseo_schema_article_type'  => 'BlogPosting',
	'_yoast_wpseo_redirect'             => 'https://sitio.test/nueva/',
	'_yoast_wpseo_keywordsynonyms'      => '["fontanero"]',
	'_yoast_wpseo_linkdex'              => '80',
);
$post = $y::map_post( $meta, array(), $ctx );
$set  = $post['set'];
check( '%title% %sep% %sitename%' === $set['title'] && 'Destapamos caños en %customfield(ciudad)%' === $set['description'], 'Título y descripción se importan traducidos.' );
check( 'plomero,plomero urgente' === $set['keywords'] && 'https://sitio.test/c/' === $set['canonical'], 'Keywords y canonical.' );
check( '1' === $set['noindex'] && '1' === $set['nofollow'] && '1' === $set['noimageindex'] && '1' === $set['nosnippet'] && ! isset( $set['noarchive'] ), 'Los robots se traducen uno a uno.' );
check( 'on' === $set['pillar'] && 'Social' === $set['social_title'] && 'https://sitio.test/a.jpg' === $set['social_image'] && 'Miga' === $set['breadcrumb_title'], 'Pilar, social y miga.' );
check( '12' === $set['primary_category'] && ! isset( $set['primary_product_cat'] ), 'La categoría principal se guarda por taxonomía; 0 no es una categoría.' );
check( 'Article' === $set['schema_type'] && 'https://sitio.test/nueva/' === $set['_redirect'], 'Artículo y redirección del contenido.' );
check( ! isset( $set['linkdex'] ) && ! isset( $set['score'] ), 'Las puntuaciones de Yoast no se copian.' );
foreach ( array( 'twitter_differs', 'synonyms' ) as $note ) check( in_array( $note, $post['notes'], true ), 'Falta la nota ' . $note );

$edited = $y::map_post( $meta, array( 'title' => 'Mío', 'keywords' => 'propia', 'noindex' => '1', 'schema_type' => 'WebPage', 'social_title' => 'S', 'primary_category' => '3' ), $ctx );
foreach ( array( 'title', 'keywords', 'noindex', 'nofollow', 'schema_type', 'social_title', 'primary_category' ) as $key ) check( ! isset( $edited['set'][ $key ] ), 'Nunca se pisa lo editado: ' . $key );
check( ! isset( $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ), array( 'robots' => array( 'noindex' ) ), $ctx )['set']['noindex'] ), 'Los robots de una importación anterior también son una decisión tomada.' );
check( array() === $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '2', '_yoast_wpseo_is_cornerstone' => 'false' ), array(), $ctx )['set'], '«Indexar» explícito y un cornerstone en false no escriben nada.' );
check( array() === $y::map_post( array( '_yoast_wpseo_meta-robots-nofollow' => '1', '_yoast_wpseo_meta-robots-adv' => 'noarchive' ), array( 'nofollow' => '1' ), $ctx )['set'], 'Una importación anterior que sólo trajo nofollow no se repite (idempotente).' );
$tw = $y::map_post( array( '_yoast_wpseo_twitter-title' => 'Solo X', '_yoast_wpseo_twitter-image' => 'https://sitio.test/x.jpg' ), array(), $ctx );
check( 'Solo X' === $tw['set']['social_title'] && 'https://sitio.test/x.jpg' === $tw['set']['social_image'] && ! in_array( 'twitter_differs', $tw['notes'], true ), 'Sin datos de Facebook se usan los de X.' );
check( 'FAQPage' === $y::map_post( array( '_yoast_wpseo_schema_page_type' => 'FAQPage', '_yoast_wpseo_schema_article_type' => 'Article' ), array(), $ctx )['set']['schema_type'], 'Una página de preguntas frecuentes gana al artículo.' );
$contact = $y::map_post( array( '_yoast_wpseo_schema_page_type' => 'ContactPage' ), array(), $ctx );
check( ! isset( $contact['set']['schema_type'] ) && in_array( 'schema_other', $contact['notes'], true ), 'Un tipo de página sin equivalente se informa.' );
check( array( 'pillar' => 'on' ) === $y::map_post( array( '_yoast_wpseo_is_cornerstone' => 'true' ), array(), $ctx )['set'], 'El cornerstone antiguo («true») también es pilar.' );

// Términos (wpseo_taxonomy_meta[taxonomía][id]).
$term = $y::map_term( array( 'wpseo_title' => '%%term_title%% %%sep%% %%sitename%%', 'wpseo_desc' => 'Todo de %%term_title%%', 'wpseo_noindex' => 'noindex', 'wpseo_bctitle' => 'Zapatos', 'wpseo_canonical' => 'https://x.test/', 'wpseo_opengraph-title' => 'S' ), array(), $ctx );
check( array( 'title' => '%term% %sep% %sitename%', 'description' => 'Todo de %term%', 'noindex' => '1', 'breadcrumb_title' => 'Zapatos' ) === $term['set'], 'El término se importa: ' . json_encode( $term['set'] ) );
foreach ( array( 'term_canonical', 'term_social' ) as $note ) check( in_array( $note, $term['notes'], true ), 'Falta la nota ' . $note );
check( array() === $y::map_term( array( 'wpseo_noindex' => 'index' ), array(), $ctx )['set'] && array() === $y::map_term( array( 'wpseo_title' => 'x', 'wpseo_noindex' => 'noindex' ), array( 'title' => 'y', 'noindex' => '1' ), $ctx )['set'], '«index» no escribe nada y lo editado en el término no se pisa.' );

// Ajustes del sitio (wpseo_titles, wpseo y wpseo_social).
$defaults = array( 'seo_separator' => '|', 'noindex_authors' => 1, 'noindex_date_archives' => 1, 'seo_title_post' => '%title% %sep% %sitename%', 'seo_title_page' => '%title%', 'seo_organization_name' => '', 'seo_redirect_attachments' => 1, 'seo_strip_category_base' => 0, 'seo_breadcrumbs_separator' => '›', 'seo_breadcrumbs_archive_format' => 'Archivo de %s' );
$site     = array( 'seo_organization_name' => 'Ya editado' );
$yo       = array(
	'titles' => array(
		'separator' => 'sc-ndash', 'website_name' => 'Plomería Sol', 'company_or_person' => 'company', 'company_name' => 'Plomería Sol SA', 'company_logo' => 'https://sitio.test/logo.png', 'org-email' => 'hola@sitio.test',
		'title-home-wpseo' => '%%sitename%% %%page%% %%sep%% %%sitedesc%%', 'metadesc-home-wpseo' => '', 'title-post' => '%%title%% %%page%% %%sep%% %%sitename%%', 'metadesc-post' => '',
		'title-page' => '%%title%% %%sep%% %%sitename%%', 'title-tax-category' => '%%term_title%% %%sep%% %%sitename%%', 'metadesc-tax-category' => '%%term_description%%',
		'title-author-wpseo' => '%%name%%, autor en %%sitename%%', 'title-archive-wpseo' => '%%date%% %%sep%% %%sitename%%', 'title-search-wpseo' => 'Buscaste %%searchphrase%%', 'title-404-wpseo' => 'No existe',
		'title-servicio' => '%%title%% en %%cf_ciudad%%', 'metadesc-servicio' => '%%excerpt%%', 'title-ptarchive-servicio' => 'Servicios %%sep%% %%sitename%%', 'title-attachment' => '%%title%%',
		'title-tax-post_tag' => 'Etiqueta %%term_title%%', 'metadesc-tax-product_cat' => '%%term_description%%', 'social-title-author-wpseo' => '%%name%%',
		'noindex-author-wpseo' => false, 'noindex-archive-wpseo' => true, 'noindex-servicio' => true, 'noindex-attachment' => true, 'noindex-tax-post_tag' => true, 'noindex-author-noposts-wpseo' => true,
		'disable-author' => false, 'disable-date' => true, 'disable-attachment' => true, 'stripcategorybase' => true,
		'breadcrumbs-enable' => false, 'breadcrumbs-sep' => '&raquo;', 'breadcrumbs-home' => 'Inicio del sitio', 'breadcrumbs-archiveprefix' => 'Archivo de', 'breadcrumbs-searchprefix' => '', 'breadcrumbs-404crumb' => 'No encontrado', 'breadcrumbs-display-blog-page' => false, 'breadcrumbs-prefix' => '',
	),
	'main'   => array( 'googleverify' => 'gcode', 'msverify' => 'bcode', 'ahrefsverify' => 'acode', 'index_now_key' => 'k' ),
	'social' => array( 'pinterestverify' => 'pcode', 'og_default_image' => 'https://sitio.test/og.jpg', 'twitter_site' => 'plomeriasol', 'twitter_card_type' => 'summary', 'facebook_site' => 'https://facebook.com/plomeriasol', 'instagram_url' => 'https://instagram.com/plomeriasol', 'other_social_urls' => array( 'https://www.tiktok.com/@plomeriasol', '' ) ),
);
$actx = $ctx + array( 'yoast_active' => true );
$opt = $y::map_options( $yo, $site, $defaults, $actx + array( 'addons' => array( 'Local SEO' ) ) );
$set = $opt['set'];
check( '–' === $set['seo_separator'] && 'Plomería Sol' === $set['seo_site_name'] && 'Organization' === $set['seo_organization_type'], 'Separador, nombre del sitio y tipo de entidad.' );
check( ! isset( $set['seo_organization_name'] ) && in_array( 'option_kept', $opt['notes'], true ), 'Un ajuste personalizado se conserva.' );
check( 'https://sitio.test/logo.png' === $set['seo_logo'] && 'hola@sitio.test' === $set['seo_organization_email'], 'Logo y correo de la organización.' );
check( '%sitename% %page% %sep% %sitedesc%' === $set['seo_title_home'] && ! isset( $set['seo_description_home'] ) && ! isset( $set['seo_description_post'] ), 'La portada se importa y una plantilla vacía no.' );
check( '%title% %page% %sep% %sitename%' === $set['seo_title_post'] && '%title% %sep% %sitename%' === $set['seo_title_page'] && '%term% %sep% %sitename%' === $set['seo_title_taxonomy'] && '%description%' === $set['seo_description_taxonomy'] && '%name%, autor en %sitename%' === $set['seo_title_author'], 'Plantillas comunes traducidas.' );
check( array( 'servicio' => array( 'title' => '%title% en %customfield(ciudad)%', 'description' => '%excerpt%', 'archive_title' => 'Servicios %sep% %sitename%' ) ) == $set['_type_templates'], 'Plantillas por tipo (sin adjuntos): ' . json_encode( $set['_type_templates'] ) );
check( array( 'post_tag' => array( 'title' => 'Etiqueta %term%' ), 'product_cat' => array( 'description' => '%description%' ) ) == $set['_tax_templates'], 'Plantillas por taxonomía: ' . json_encode( $set['_tax_templates'] ) );
check( 0 === $set['noindex_authors'] && 1 === $set['noindex_date_archives'] && 1 === $set['seo_disable_date_archives'] && 0 === $set['seo_disable_author_archives'] && 1 === $set['seo_redirect_attachments'] && 1 === $set['seo_strip_category_base'], 'Robots de archivos, archivos desactivados, adjuntos y base de categorías.' );
check( '»' === $set['seo_breadcrumbs_separator'] && 'Inicio del sitio' === $set['seo_breadcrumbs_home_label'] && 'Archivo de %s' === $set['seo_breadcrumbs_archive_format'] && ! isset( $set['seo_breadcrumbs_search_format'] ) && 'No encontrado' === $set['seo_breadcrumbs_404_label'] && 0 === $set['seo_breadcrumbs_blog_page'], 'Migas.' );
check( ! isset( $set['seo_breadcrumbs'] ), 'Las migas de Yoast apagadas no apagan el BreadcrumbList (Yoast lo publica siempre).' );
check( 'gcode' === $set['seo_verify_google'] && 'bcode' === $set['seo_verify_bing'] && 'pcode' === $set['seo_verify_pinterest'], 'Verificación de buscadores.' );
check( 'https://sitio.test/og.jpg' === $set['seo_default_image'] && '@plomeriasol' === $set['seo_twitter_user'] && 'summary' === $set['seo_twitter_card'], 'Imagen social, X y tarjeta.' );
check( array( 'https://facebook.com/plomeriasol', 'https://instagram.com/plomeriasol', 'https://www.tiktok.com/@plomeriasol', 'https://x.com/plomeriasol' ) === $set['_profiles'], 'Perfiles oficiales: ' . json_encode( $set['_profiles'] ) );
foreach ( array( 'type_noindex', 'tax_noindex', 'ahrefs_verify', 'indexnow_key', 'addons' ) as $note ) check( in_array( $note, $opt['notes'], true ), 'Falta la nota ' . $note );
$star = $y::map_options( array( 'titles' => array( 'separator' => 'sc-star' ) ), array(), $defaults, $actx );
check( ! isset( $star['set']['seo_separator'] ) && in_array( 'separator', $star['notes'], true ), 'Un separador sin equivalente no se importa y se informa.' );
$person = $y::map_options( array( 'titles' => array( 'company_or_person' => 'person', 'company_name' => 'X', 'company_logo' => 'https://sitio.test/l.png' ) ), array(), $defaults, $actx );
check( 'Person' === $person['set']['seo_organization_type'] && ! isset( $person['set']['seo_organization_name'] ) && ! isset( $person['set']['seo_logo'] ) && in_array( 'person', $person['notes'], true ), 'Una persona no hereda el nombre ni el logo de la empresa.' );
check( ! isset( $y::map_options( array( 'titles' => array( 'breadcrumbs-home' => 'Home', 'breadcrumbs-archiveprefix' => 'Archives for' ) ), array(), $defaults, $actx )['set']['seo_breadcrumbs_home_label'] ), 'Los textos por defecto de Yoast en inglés no se importan.' );

// Redirecciones de Yoast Premium.
$r = $y::map_redirection( array( 'origin' => 'vieja-pagina', 'url' => 'nueva-pagina', 'type' => 301, 'format' => 'plain' ), '/', true );
check( array( array( 'pattern' => 'vieja-pagina', 'comparison' => 'exact', 'ignore' => '' ) ) === $r['sources'] && '/nueva-pagina/' === $r['url_to'] && 301 === $r['header_code'] && 'yoast' === $r['origin'] && 'yoast:' . md5( 'plain|vieja-pagina' ) === $r['import_key'], 'Redirección simple: ' . json_encode( $r ) );
$rx = $y::map_redirection( array( 'origin' => '^/blog/(.*)$', 'url' => '/articulos/$1', 'type' => '302', 'format' => 'regex' ), '/', true );
check( '^blog(?:/(.*))?$' === $rx['sources'][0]['pattern'] && 'regex' === $rx['sources'][0]['comparison'] && '/articulos/$1' === $rx['url_to'] && 302 === $rx['header_code'], 'Una regex con ^/ se adapta a las rutas sin barra inicial: ' . json_encode( $rx ) );
check( '^x(?:/(.*)|$)' === $y::map_redirection( array( 'origin' => '^\/x/(.*)', 'url' => 'y', 'type' => 301, 'format' => 'regex' ) )['sources'][0]['pattern'], 'Una regex con ^\/ al inicio también se adapta.' );
$gone = $y::map_redirection( array( 'origin' => 'borrada', 'url' => 'algo', 'type' => 410, 'format' => 'plain' ) );
check( 410 === $gone['header_code'] && '' === $gone['url_to'], 'Un 410 no lleva destino.' );
check( null === $y::map_redirection( array( 'origin' => 'a', 'url' => 'b', 'type' => 418, 'format' => 'plain' ) ) && null === $y::map_redirection( array( 'origin' => '', 'url' => 'b', 'type' => 301 ) ) && null === $y::map_redirection( array( 'origin' => 'a', 'url' => '', 'type' => 301 ) ), 'Código, origen o destino inválidos no se importan.' );
check( null === $y::map_redirection( array( 'origin' => "a\nb", 'url' => 'b', 'type' => 301 ) ) && null === $y::map_redirection( array( 'origin' => 'a', 'url' => 'javascript:alert(1)', 'type' => 301 ) ), 'Caracteres de control o un esquema que no es http no se importan.' );
check( 'https://otro.test/x' === $y::map_redirection( array( 'origin' => 'a', 'url' => 'https://otro.test/x', 'type' => 301 ) )['url_to'], 'Un destino absoluto se conserva.' );
check( '/nueva/' === $y::map_redirection( array( 'origin' => 'a', 'url' => 'sub/nueva', 'type' => 301 ), '/sub/', true )['url_to'] && '/archivo.pdf' === $y::map_redirection( array( 'origin' => 'a', 'url' => 'archivo.pdf', 'type' => 301 ), '/', true )['url_to'] && '/nueva' === $y::map_redirection( array( 'origin' => 'a', 'url' => 'nueva', 'type' => 301 ), '/', false )['url_to'], 'Destino relativo: sin la subcarpeta del sitio y con barra final sólo si los enlaces la llevan.' );
$rows = $y::redirect_rows( array( 'base' => array( array( 'origin' => 'a', 'url' => 'b', 'type' => 301, 'format' => 'plain' ), 'basura' ), 'plain' => array( 'viejo' => array( 'url' => 'x', 'type' => 302 ) ) ) );
check( 1 === count( $rows ) && 'a' === $rows[0]['origin'], 'La lista activa manda sobre el formato antiguo.' );
$rows = $y::redirect_rows( array( 'base' => null, 'plain' => array( 'viejo' => array( 'url' => 'x', 'type' => 302 ) ), 'regex' => array( '^r/(.*)' => array( 'url' => 'y/$1', 'type' => 301 ) ) ) );
check( array( array( 'origin' => 'viejo', 'url' => 'x', 'type' => 302, 'format' => 'plain' ), array( 'origin' => '^r/(.*)', 'url' => 'y/$1', 'type' => 301, 'format' => 'regex' ) ) === $rows, 'Sin lista activa se lee el formato antiguo: ' . json_encode( $rows ) );

/* ---------------------------------------------------------------------- */
/* Revisión 1 (seo-lo-mejor-reports/REVISION-1.md).                        */
/* ---------------------------------------------------------------------- */

// 1. Una regex de Yoast Premium se compara con la petición entera («/blog/x/»); la propia, con la ruta sin barras de los
// extremos («blog/x»). La traducción conserva su semántica; lo que no se traduce con certeza entra inactivo y con nota.
$rgx = function( $origin, $target = '/n/$1' ) use ( $y ) { return $y::map_redirection( array( 'origin' => $origin, 'url' => $target, 'type' => 301, 'format' => 'regex' ), '/', true ); };
$hit = function( array $data, $path, &$c = null ) { return 1 === preg_match( '@' . str_replace( '@', '\\@', $data['sources'][0]['pattern'] ) . '@' . ( 'case' === $data['sources'][0]['ignore'] ? 'i' : '' ), $path, $c ); };
$m1 = $rgx( '/blog/(.*)', '/noticias/$1' );
check( 'active' === $m1['status'] && $hit( $m1, 'blog/hola' ) && $hit( $m1, 'tienda/blog/hola', $c ) && 'hola' === $c[1] && ! $hit( $m1, 'microblog/hola' ), 'Una / inicial sin ancla es un límite de segmento: no se quita (/microblog/ no coincide): ' . json_encode( $m1 ) );
$m2 = $rgx( '^/categoria/(.*)/$', '/temas/$1/' );
check( 'active' === $m2['status'] && $hit( $m2, 'categoria/plomeria', $c ) && 'plomeria' === $c[1], 'Un /$ final coincide con la ruta propia, que no lleva barra final: ' . json_encode( $m2 ) );
$m3 = $rgx( '(?i)^/Promo', '/ofertas/' );
check( 'active' === $m3['status'] && 'case' === $m3['sources'][0]['ignore'] && $hit( $m3, 'promo-verano' ), '(?i) al inicio pasa a «sin distinguir mayúsculas»: ' . json_encode( $m3 ) );
$m4 = $rgx( '/x/' );
check( $hit( $m4, 'x' ) && $hit( $m4, 'a/x/b' ) && ! $hit( $m4, 'xy' ) && ! $hit( $m4, 'ax' ), 'Una / final sin ancla también es un límite de segmento: ' . json_encode( $m4 ) );
$m5 = $rgx( '^/viejo/?$', '/nuevo/' );
check( 'active' === $m5['status'] && $hit( $m5, 'viejo' ) && ! $hit( $m5, 'viejo/x' ), 'Un /?$ final se conserva: ' . json_encode( $m5 ) );
foreach ( array( '^blog/(.*)', '/a|/b', '(?x)^/a', '^/a/(.*)' ) as $doubt ) {
	$d = '^/a/(.*)' === $doubt ? $rgx( $doubt, '/b/$2' ) : $rgx( $doubt );
	check( 'inactive' === $d['status'] && 'redirect_regex_review' === ( $d['_note'] ?? '' ), 'Una regex que no se traduce con certeza entra inactiva y con nota: ' . $doubt . ' · ' . json_encode( $d ) );
}
check( 'active' === $y::map_redirection( array( 'origin' => 'vieja', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ) )['status'], 'Una redirección simple entra activa.' );

// 2. Las cinco metas de robots vacías que guarda el editor no son una decisión del sitio: el noindex de Yoast se importa.
$ed = $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1', '_yoast_wpseo_meta-robots-nofollow' => '1' ), array( 'noindex' => '', 'nofollow' => '', 'noarchive' => '', 'noimageindex' => '', 'nosnippet' => '' ), $ctx );
check( '1' === ( $ed['set']['noindex'] ?? '' ) && '1' === ( $ed['set']['nofollow'] ?? '' ), 'Robots vacíos del editor no bloquean el noindex de Yoast: ' . json_encode( $ed ) );
check( '1' === ( $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ), array( 'robots' => array() ), $ctx )['set']['noindex'] ?? '' ), 'Una meta robots antigua vacía tampoco.' );

// 3. Datos viejos: con Yoast inactivo y el contenido con datos de Rank Math, sus robots y su canonical no se importan.
$old = $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1', '_yoast_wpseo_canonical' => 'https://sitio.test/c/', '_yoast_wpseo_title' => 'T' ), array(), $ctx + array( 'stale' => true ) );
check( ! isset( $old['set']['noindex'] ) && ! isset( $old['set']['canonical'] ) && 'T' === ( $old['set']['title'] ?? '' ) && in_array( 'stale_skipped', $old['notes'], true ), 'Robots y canonical viejos no pisan el estado vigente: ' . json_encode( $old ) );
$raw = $y::map_post( array( '_yoast_wpseo_title' => '%%title%% %%sep%% %%sitename%%' ), array( 'title' => '%%title%% %%sep%% %%sitename%%' ), $ctx );
check( '%title% %sep% %sitename%' === ( $raw['set']['title'] ?? '' ), 'Un título que una importación anterior dejó con %%title%% crudo se repara: ' . json_encode( $raw ) );
$keep = $y::map_options( array( 'titles' => array( 'noindex-author-wpseo' => false, 'disable-attachment' => false ) ), array( 'noindex_authors' => 1, 'seo_redirect_attachments' => 1 ), $defaults, $ctx );
check( ! isset( $keep['set']['noindex_authors'] ) && ! isset( $keep['set']['seo_redirect_attachments'] ) && in_array( 'options_stale', $keep['notes'], true ), 'Con Yoast inactivo, un ajuste guardado en su valor por defecto no se pisa: ' . json_encode( $keep ) );
$live = $y::map_options( array( 'titles' => array( 'noindex-author-wpseo' => false, 'disable-attachment' => false ) ), array( 'noindex_authors' => 1, 'seo_redirect_attachments' => 1 ), $defaults, $ctx + array( 'yoast_active' => true ) );
check( 0 === ( $live['set']['noindex_authors'] ?? null ) && 0 === ( $live['set']['seo_redirect_attachments'] ?? null ), 'Con Yoast activo sus ajustes vigentes sí se importan sobre los valores por defecto: ' . json_encode( $live ) );
check( $y::should_queue( true, true, true, true ) && $y::should_queue( true, false, false, false ) && ! $y::should_queue( true, false, true, false ) && ! $y::should_queue( true, false, false, true ) && ! $y::should_queue( false, true, false, false ), 'La red sólo encola sitios con Yoast activo o sin datos propios ni de Rank Math.' );

// 4. El noindex por taxonomía y por archivo de tipo no tiene destino: se informa.
$tax = $y::map_options( array( 'titles' => array( 'noindex-ptarchive-servicio' => true ) ), array(), $defaults, $ctx );
check( in_array( 'tax_noindex', $tax['notes'], true ), 'El noindex de un archivo de tipo se informa.' );

// 5. Los textos sociales no admiten variables en el front: con variables no se importan (manda el título SEO) y se informa.
$sv = $y::map_post( array( '_yoast_wpseo_opengraph-title' => '%%title%% %%sep%% %%category%%', '_yoast_wpseo_opengraph-description' => '%%excerpt%%', '_yoast_wpseo_opengraph-image' => 'https://sitio.test/i.jpg' ), array(), $ctx );
check( ! isset( $sv['set']['social_title'] ) && ! isset( $sv['set']['social_description'] ) && 'https://sitio.test/i.jpg' === ( $sv['set']['social_image'] ?? '' ) && in_array( 'social_vars', $sv['notes'], true ), 'Textos sociales con variables: ' . json_encode( $sv ) );

// 7. Un trabajo sin avance en cinco minutos se considera detenido (la red y la pantalla lo reprograman).
check( $y::stalled( array( 'status' => 'running', 'tick' => 1000 ), 1301 ) && ! $y::stalled( array( 'status' => 'running', 'tick' => 1000 ), 1100 ) && ! $y::stalled( array( 'status' => 'done', 'tick' => 0 ), 5000 ), 'Trabajo detenido.' );

/* ---------------------------------------------------------------------- */
/* Revisión 2 (seo-lo-mejor-reports/REVISION-2.md).                        */
/* ---------------------------------------------------------------------- */

// N4. Las regex que en Yoast cubrían el índice de la sección («/blog/» con «/blog/(.*)») lo siguen cubriendo.
$m6 = $rgx( '/blog/(.*)', '/noticias/$1' );
check( $hit( $m6, 'blog', $c ) && '' === ( $c[1] ?? '' ) && ! $hit( $m6, 'blogger' ) && $hit( $m6, 'blog/hola', $c ) && 'hola' === $c[1], 'El índice de la sección sigue cubierto: ' . json_encode( $m6 ) );
$m7 = $rgx( '^/blog/(.*)$', '/noticias/$1' );
check( 'active' === $m7['status'] && $hit( $m7, 'blog' ) && $hit( $m7, 'blog/hola' ) && ! $hit( $m7, 'blogs/x' ), 'Con ancla final también: ' . json_encode( $m7 ) );
$m8 = $rgx( '^/old/.*', '/nuevo/' );
check( 'active' === $m8['status'] && $hit( $m8, 'old' ) && $hit( $m8, 'old/x' ) && ! $hit( $m8, 'older' ), '«/old/.*» cubre «/old/»: ' . json_encode( $m8 ) );
$m9 = $y::map_redirection( array( 'origin' => '^/sub/blog/(.*)', 'url' => '/noticias/$1', 'type' => 301, 'format' => 'regex' ), '/sub/', true );
check( 'inactive' === $m9['status'] && 'redirect_regex_review' === ( $m9['_note'] ?? '' ) && $hit( $m9, 'blog/x' ), 'En un sitio en subcarpeta no se adivina cómo compara Yoast: la regex entra inactiva y con nota: ' . json_encode( $m9 ) );
check( 'inactive' === $y::map_redirection( array( 'origin' => '^/otra/blog/(.*)', 'url' => '/n/$1', 'type' => 301, 'format' => 'regex' ), '/sub/', true )['status'], 'Un ^/ con otra carpeta en un sitio en subcarpeta nunca coincidía: entra inactiva.' );
$m10 = $rgx( '^/buscar/\?q=(.*)$', '/?s=$1' );
check( 'active' === $m10['status'] && $hit( $m10, 'buscar?q=tubo', $c ) && 'tubo' === $c[1], 'Una regex con la query coincide con «ruta?query»: ' . json_encode( $m10 ) );
check( 'inactive' === $rgx( '/$', '/x/' )['status'], 'Una regex que queda vacía al traducirse entra inactiva.' );
check( 'active' === $rgx( '^/(en|fr)/(.*)$', '/$2' )['status'] && 'active' === $rgx( '^/[a|b]/x', '/y/' )['status'], 'Una alternativa dentro de un grupo o una clase no es dudosa (sólo la de primer nivel).' );
check( 'active' === $rgx( '^/(a)(b)(c)(d)(e)(f)(g)(h)(i)(j)$', '/x/$10' )['status'], 'Las referencias de dos dígitos cuentan como tales.' );

// N5. Con Yoast inactivo no se importa ningún ajuste, tampoco los que el sitio nunca guardó (pueden ser viejos).
$none = $y::map_options( array( 'titles' => array( 'noindex-author-wpseo' => false, 'title-post' => '%%title%%' ) ), array(), $defaults, $ctx );
check( array() === $none['set'] && in_array( 'options_stale', $none['notes'], true ), 'Ajustes nunca guardados con Yoast inactivo: ' . json_encode( $none ) );

// N6. Un robots propio en 1 conserva los demás como están: se informa qué no entró de Yoast.
$rk = $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ), array( 'nofollow' => '1', 'noindex' => '' ), $ctx );
check( ! isset( $rk['set']['noindex'] ) && in_array( 'robots_kept', $rk['notes'], true ), 'Robots propios que bloquean los de Yoast se informan: ' . json_encode( $rk ) );
check( ! in_array( 'robots_kept', $y::map_post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ), array( 'noindex' => '1' ), $ctx )['notes'], true ), 'Sin diferencia no hay nota.' );

// Revisión final: una / o un ^/ inicial dentro de un grupo no se puede traducir: inactiva.
check( 'inactive' === $rgx( '(/blog)/(.*)', '/n/$2' )['status'] && 'inactive' === $rgx( '(?:^/a|^/b)/x', '/y/' )['status'], 'Barra inicial dentro de un grupo.' );
// La huella no cambia por los datos que Yoast recalcula solo.
check( $y::fingerprint( array( '_yoast_wpseo_title' => 'a' ) ) === $y::fingerprint( array( '_yoast_wpseo_title' => 'a', '_yoast_wpseo_estimated-reading-time-minutes' => '3', '_yoast_wpseo_wordproof_timestamp' => '1', '_yoast_wpseo_linkdex' => '80' ) ), 'La huella ignora tiempo de lectura, WordProof y puntuaciones.' );

// Reintento: tras cinco lotes seguidos sin avanzar (un fatal en el mismo contenido) el trabajo se detiene con su error.
check( $y::give_up( array( 'stuck' => 5 ) ) && ! $y::give_up( array( 'stuck' => 4 ) ) && ! $y::give_up( array() ), 'Tope de reintentos.' );

/* ---------------------------------------------------------------------- */
/* Fases contra un WordPress de mentira: lo traducido llega a las metas.   */
/* ---------------------------------------------------------------------- */

$GLOBALS['pm'] = array(
	5 => array( '_yoast_wpseo_title' => '%%title%% %%sep%% %%sitename%%', '_yoast_wpseo_meta-robots-noindex' => '1', '_yoast_wpseo_redirect' => 'https://sitio.test/destino/' ),
	6 => array( '_yoast_wpseo_metadesc' => 'Descripción', 'digitalisimo_seo_description' => 'Mía' ),
	7 => array( 'otra' => 'x' ),
	9 => array( '_yoast_wpseo_redirect' => 'https://otro.test/x' ),
);
$GLOBALS['tm']   = array( 3 => array() );
$GLOBALS['opt']  = array(
	'wpseo_taxonomy_meta'          => array( 'category' => array( 3 => array( 'wpseo_title' => '%%term_title%% en oferta', 'wpseo_noindex' => 'noindex' ), 99 => array( 'wpseo_title' => 'Borrado' ) ) ),
	'wpseo-premium-redirects-base' => array( array( 'origin' => 'vieja', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ), array( 'origin' => 'mala', 'url' => '', 'type' => 301, 'format' => 'plain' ), array( 'origin' => 'ocupada', 'url' => 'otra', 'type' => 301, 'format' => 'plain' ), array( 'origin' => '^blog/(.*)', 'url' => '/n/$1', 'type' => 301, 'format' => 'regex' ), array( 'origin' => str_repeat( 'a', 79 ) . 'ñandú', 'url' => '', 'type' => 301, 'format' => 'plain' ) ),
	'permalink_structure'          => '/%postname%/',
);
$GLOBALS['saved'] = array();
function get_post_meta( $id, $key = '', $single = false ) { $all = $GLOBALS['pm'][ $id ] ?? array(); if ( '' === $key ) { return array_map( function( $v ) { return array( $v ); }, $all ); } return $all[ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['pm'][ $id ][ $key ] = $value; return true; }
function get_term_meta( $id, $key = '', $single = false ) { $all = $GLOBALS['tm'][ $id ] ?? array(); if ( '' === $key ) { return array_map( function( $v ) { return array( $v ); }, $all ); } return $all[ $key ] ?? ''; }
function update_term_meta( $id, $key, $value ) { $GLOBALS['tm'][ $id ][ $key ] = $value; return true; }
/** `unregistered`: términos de una taxonomía que sólo registra el subsitio (desde la red, get_term() da invalid_taxonomy). */
function get_term( $id ) { if ( in_array( $id, (array) ( $GLOBALS['unregistered'] ?? array() ), true ) ) return new WP_Error( 'invalid_taxonomy', 'Taxonomía no válida.' ); return isset( $GLOBALS['tm'][ $id ] ) ? (object) array( 'term_id' => $id ) : null; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { private $c; public function __construct( $c = '', $m = '' ) { $this->c = $c; } public function get_error_code() { return $this->c; } }
function update_meta_cache() {}
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opt'][ $key ] = $value; return true; }
function get_option( $key, $default = false ) { return $GLOBALS['opt'][ $key ] ?? $default; }
function esc_url_raw( $url ) { return preg_match( '#^https?://#', (string) $url ) ? (string) $url : ''; }
/** Como en WordPress: sin etiquetas y sin octetos «%xx» (lo que rompía %description% al importar). */
function sanitize_textarea_field( $s ) { $s = strip_tags( (string) $s ); while ( preg_match( '/%[a-f0-9]{2}/i', $s, $m ) ) $s = str_replace( $m[0], '', $s ); return trim( $s ); }
function sanitize_text_field( $s ) { return preg_replace( '/[\r\n\t ]+/', ' ', sanitize_textarea_field( $s ) ); }
function get_post_status( $id ) { return 'publish'; }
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
	public $postmeta = 'wp_postmeta';
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { $i = 0; return preg_replace_callback( '/%[sd]/', function( $m ) use ( $args, &$i ) { $v = $args[ $i++ ]; return '%d' === $m[0] ? (string) (int) $v : "'" . $v . "'"; }, $sql ); }
	public function get_col( $sql ) {
		$after = preg_match( '/post_id > (\d+)/', $sql, $m ) ? (int) $m[1] : 0;
		$ids   = array();
		foreach ( $GLOBALS['pm'] as $id => $meta ) foreach ( array_keys( $meta ) as $key ) if ( $id > $after && 0 === strpos( $key, '_yoast_wpseo_' ) ) { $ids[] = $id; break; }
		return $ids;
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
check( true === $y::phase_posts( $job ), 'Los contenidos caben en un lote.' );
check( '%title% %sep% %sitename%' === $GLOBALS['pm'][5]['digitalisimo_seo_title'] && '1' === $GLOBALS['pm'][5]['digitalisimo_seo_noindex'], 'La fase de contenidos escribe lo traducido.' );
check( 'Mía' === $GLOBALS['pm'][6]['digitalisimo_seo_description'], 'La fase de contenidos no pisa lo editado.' );
check( isset( $GLOBALS['saved']['yoast-post:5'] ) && 'entrada-5' === $GLOBALS['saved']['yoast-post:5']['sources'][0]['pattern'] && 'https://sitio.test/destino/' === $GLOBALS['saved']['yoast-post:5']['url_to'], 'La redirección del contenido sale de su URL.' );
check( 'inactive' === ( $GLOBALS['saved']['yoast-post:5']['status'] ?? '' ) && isset( $job['notes']['redirect_post_review'] ), 'La redirección de un contenido (Yoast ya no la usa) entra inactiva y con nota: ' . json_encode( $GLOBALS['saved']['yoast-post:5'] ?? null ) );
check( ! isset( $GLOBALS['saved']['yoast-post:9'] ) && isset( $job['notes']['redirect_external'] ), 'Una redirección de contenido a otro dominio no se importa (Yoast la frenaba con wp_safe_redirect).' );
check( 1 === $job['done']['posts'] && 1 === $job['done']['redirections'], 'Recuentos de la fase de contenidos: ' . json_encode( $job ) );
unset( $GLOBALS['saved']['yoast-post:5'] );
$GLOBALS['pm'][5]['digitalisimo_seo_title'] = '';
$again = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_posts( $again );
check( '' === $GLOBALS['pm'][5]['digitalisimo_seo_title'] && ! isset( $GLOBALS['saved']['yoast-post:5'] ), 'Volver a importar no rellena lo que el dueño vació ni recrea la redirección que borró.' );
check( empty( $again['done']['posts'] ), 'Repetir la importación no duplica nada: ' . json_encode( $again ) );
check( 3 === ( $again['notes']['already_imported']['count'] ?? 0 ), 'Los contenidos ya importados sin cambios en Yoast se cuentan en el informe: ' . json_encode( $again ) );
$GLOBALS['pm'][5]['_yoast_wpseo_metadesc'] = 'Nueva en Yoast';
$changed = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_posts( $changed );
check( 'Nueva en Yoast' === ( $GLOBALS['pm'][5]['digitalisimo_seo_description'] ?? '' ), 'Si las metas de Yoast cambiaron desde la importación, el contenido se vuelve a importar.' );
$GLOBALS['pm'][5]['digitalisimo_seo_title'] = '';
$forced = array( 'cursor' => 0, 'done' => array(), 'notes' => array(), 'force' => 1 );
$y::phase_posts( $forced );
check( '%title% %sep% %sitename%' === $GLOBALS['pm'][5]['digitalisimo_seo_title'], '«Importar todo de nuevo» ignora la marca.' );

$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
check( true === $y::phase_terms( $job ), 'Los términos caben en un lote.' );
check( '%term% en oferta' === $GLOBALS['tm'][3]['digitalisimo_seo_title'] && '1' === $GLOBALS['tm'][3]['digitalisimo_seo_noindex'] && ! isset( $GLOBALS['tm'][99] ), 'La fase de términos escribe lo traducido y salta los términos que ya no existen.' );

// Revisión crítica M2: desde la red, un término de una taxonomía que sólo registra el subsitio (get_term() da
// invalid_taxonomy) existe en las tablas del sitio: se importa, no se salta en silencio.
$saved_meta = $GLOBALS['opt']['wpseo_taxonomy_meta'] ?? null;
$GLOBALS['opt']['wpseo_taxonomy_meta'] = array( 'zona' => array( 77 => array( 'wpseo_title' => 'Zona norte' ) ) );
$GLOBALS['tm'][77] = array();
$GLOBALS['unregistered'] = array( 77 );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_terms( $job );
check( 'Zona norte' === ( $GLOBALS['tm'][77]['digitalisimo_seo_title'] ?? '' ), 'Un término de una taxonomía sólo del subsitio también se importa: ' . json_encode( $GLOBALS['tm'][77] ) );
$GLOBALS['unregistered'] = array();
$GLOBALS['opt']['wpseo_taxonomy_meta'] = $saved_meta;
check( '1' === ( $y::map_term( array( 'wpseo_noindex' => 'noindex' ), array( 'noindex' => '' ), $ctx )['set']['noindex'] ?? '' ), 'El noindex vacío que guarda el editor del término no bloquea el de Yoast.' );
$GLOBALS['tm'][3]['digitalisimo_seo_title'] = '';
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_terms( $job );
check( '' === $GLOBALS['tm'][3]['digitalisimo_seo_title'], 'Volver a importar no rellena el término que el dueño vació.' );

$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array(), 'refresh' => 1 );
check( true === $y::phase_redirections( $job ), 'Las redirecciones caben en un lote.' );
check( isset( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|vieja' ) ] ) && '/nueva/' === $GLOBALS['saved'][ 'yoast:' . md5( 'plain|vieja' ) ]['url_to'] && 2 === $job['done']['redirections'] && isset( $job['notes']['redirect_invalid'] ), 'La fase de redirecciones importa las válidas e informa las inválidas: ' . json_encode( $job ) );
check( 1 === Digitalisimo_Integrations_Redirections::$refreshed, 'El índice de redirecciones se rehace una vez al terminar.' );
check( 'inactive' === ( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|vieja' ) ]['status'] ?? '' ) && isset( $job['notes']['redirect_stale'] ), 'Con Yoast inactivo, las redirecciones de Premium entran inactivas y con nota.' );
check( ! isset( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|ocupada' ) ] ) && isset( $job['notes']['redirect_origin_taken'] ), 'No se crea una regla con un origen que ya tiene otra regla.' );
$doubt = $GLOBALS['saved'][ 'yoast:' . md5( 'regex|^blog/(.*)' ) ] ?? null;
check( $doubt && 'inactive' === $doubt['status'] && ! isset( $doubt['_note'] ) && isset( $job['notes']['redirect_regex_review'] ), 'Una regex dudosa se guarda inactiva y se informa: ' . json_encode( $doubt ) );
check( mb_check_encoding( implode( '', (array) ( $job['notes']['redirect_invalid']['where'] ?? array() ) ), 'UTF-8' ), 'Los ejemplos del informe no cortan un carácter UTF-8 a la mitad.' );
unset( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|vieja' ) ] );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( ! isset( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|vieja' ) ] ), 'Volver a importar no recrea una redirección que el dueño borró.' );
// Revisión crítica 2: una regla guardada por una importación cortada (en la tabla, sin anotar) se anota con su nota.
$GLOBALS['saved'][ 'yoast:' . md5( 'plain|ocupada2' ) ] = array( 'status' => 'active' );
$GLOBALS['opt']['wpseo-premium-redirects-base'][] = array( 'origin' => 'ocupada2', 'url' => 'x', 'type' => 301, 'format' => 'plain' );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( isset( $job['notes']['redirect_repaired'] ) && isset( $GLOBALS['opt'][ $y::KEYS ][ 'yoast:' . md5( 'plain|ocupada2' ) ] ) && isset( $y::note_labels()['redirect_repaired'] ), 'Una regla de una importación cortada se anota con su nota: ' . json_encode( $job['notes'] ) );

// Revisión de la fase 2b: las redirecciones de Premium sólo las sirve Premium. Con Yoast gratuito activo y Premium
// desactivado nadie las servía: entran inactivas (lista y formato antiguo), como con Yoast desactivado.
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo/wp-seo.php' );
$GLOBALS['opt']['wpseo-premium-redirects-base'] = array( array( 'origin' => 'sin-premium', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ) );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( 'inactive' === ( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|sin-premium' ) ]['status'] ?? '' ) && isset( $job['notes']['redirect_premium_off'] ) && isset( $y::note_labels()['redirect_premium_off'] ), 'Con Premium desactivado, la lista de Premium entra inactiva y con su nota: ' . json_encode( array( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|sin-premium' ) ] ?? null, $job['notes'] ) ) );
unset( $GLOBALS['opt']['wpseo-premium-redirects-base'] );
$GLOBALS['opt']['wpseo-premium-redirects'] = array( 'formato-antiguo' => array( 'url' => 'nueva', 'type' => 301 ) );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( 'inactive' === ( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|formato-antiguo' ) ]['status'] ?? '' ), 'Y el formato antiguo también: ' . json_encode( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|formato-antiguo' ) ] ?? null ) );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' );
$GLOBALS['opt']['wpseo-premium-redirects-base'] = array( array( 'origin' => 'con-premium', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ) );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( 'active' === ( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|con-premium' ) ]['status'] ?? '' ) && ! isset( $job['notes']['redirect_premium_off'] ), 'Con Yoast y Premium activos entran activas.' );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo-premium/wp-seo-premium.php' );
$GLOBALS['opt']['wpseo-premium-redirects-base'] = array( array( 'origin' => 'premium-solo', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ) );
$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
$y::phase_redirections( $job );
check( 'inactive' === ( $GLOBALS['saved'][ 'yoast:' . md5( 'plain|premium-solo' ) ]['status'] ?? '' ), 'Premium sin Yoast gratuito no carga: tampoco las servía.' );
// Revisión crítica B1: Yoast en una carpeta que no es la habitual (`wordpress-seo-old/`) sigue siendo Yoast activo; y un
// Yoast SEO Premium antiguo autónomo (trae Yoast dentro: `wp-seo-main.php` en su carpeta) sirve sus redirecciones solo.
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo-old/wp-seo.php' );
check( $y::yoast_active() && $y::source_active() && ! $y::premium_active(), 'Yoast en otra carpeta está activo.' );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo-old/wp-seo.php', 'wordpress-seo-premium-2/wp-seo-premium.php' );
check( $y::premium_active(), 'Premium en otra carpeta, con Yoast en otra, sirve sus redirecciones.' );
@mkdir( WP_PLUGIN_DIR . '/wordpress-seo-premium-viejo', 0777, true );
file_put_contents( WP_PLUGIN_DIR . '/wordpress-seo-premium-viejo/wp-seo-main.php', '<?php' );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo-premium-viejo/wp-seo-premium.php' );
check( $y::yoast_active() && $y::premium_active(), 'Un Premium antiguo autónomo, solo, es Yoast activo y sirve sus redirecciones.' );
unset( $GLOBALS['opt']['active_plugins'], $GLOBALS['opt']['wpseo-premium-redirects-base'], $GLOBALS['opt']['wpseo-premium-redirects'] );

// Ajustes saneados con las reglas del formulario (las del importador de Rank Math, que comparten los dos importadores).
require __DIR__ . '/../digitalisimo-seo/includes/class-settings.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-verification.php';
$clean = Digitalisimo_Integrations_RankMath_Import::sanitize_options( array( 'seo_description_taxonomy' => '%description%', 'seo_title_post' => '%date(Y)% %category% %title%', 'seo_site_name' => 'Plomería <b>Sol</b>', 'noindex_authors' => 0 ), array() );
check( '%description%' === $clean['seo_description_taxonomy'] && '%date(Y)% %category% %title%' === $clean['seo_title_post'], 'Las plantillas importadas conservan %description%, %date% y %category%: ' . json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
check( 'Plomería Sol' === $clean['seo_site_name'] && 0 === $clean['noindex_authors'], 'El resto de los ajustes se sanea como antes.' );
// 6. Rank Math también: título y descripción por contenido y por término conservan %category%, %date% y %description%.
$rmc = Digitalisimo_Integrations_RankMath_Import::class;
check( '%category% %date% %description%' === $rmc::clean_meta( 'title', '%category% %date% %description%' ) && '%description%' === $rmc::clean_meta( 'description', '%description%' ) && 'https://sitio.test/a' === $rmc::clean_meta( 'canonical', 'https://sitio.test/a' ), 'El saneado de las metas de Rank Math conserva las variables.' );
$GLOBALS['pm'][8] = array( '_yoast_wpseo_title' => '%%title%% en %%category%%', '_yoast_wpseo_metadesc' => '%%date%% · %%category_description%%' );
$y::import_post( 8, $ctx );
check( '%title% en %category%' === $GLOBALS['pm'][8]['digitalisimo_seo_title'] && '%date% · %description%' === $GLOBALS['pm'][8]['digitalisimo_seo_description'], 'El título y la descripción de un contenido conservan sus variables al sanearse: ' . json_encode( $GLOBALS['pm'][8], JSON_UNESCAPED_UNICODE ) );

// Revisión final: si se omitieron robots o canonical por viejos, no se marca: al activar Yoast se pueden importar.
$GLOBALS['pm'][11] = array( '_yoast_wpseo_meta-robots-noindex' => '1', 'rank_math_title' => 'RM' );
$y::import_post( 11, $ctx );
check( ! isset( $GLOBALS['pm'][11][ $y::DONE_META ] ), 'Sin marca cuando hubo datos omitidos por viejos.' );
// Fase 2: los datos de SEOPress también hacen viejos los robots de Yoast con Yoast desactivado.
$GLOBALS['pm'][13] = array( '_yoast_wpseo_meta-robots-noindex' => '1', '_seopress_titles_title' => 'SP' );
$y::import_post( 13, $ctx );
check( ! isset( $GLOBALS['pm'][13]['digitalisimo_seo_noindex'] ) && ! isset( $GLOBALS['pm'][13][ $y::DONE_META ] ), 'Con datos de SEOPress y Yoast desactivado, el noindex de Yoast no se importa.' );

// Fase 2b (DIGITALÍSIMO Migración retira Yoast): lo que dejaría de publicarse igual al retirarlo, con los valores
// efectivos de DIGITALÍSIMO SEO (sitio → red → defecto). Vacío = se puede retirar sin cambiar nada para Google.
$yo   = array( 'titles' => array( 'stripcategorybase' => true ), 'main' => array( 'googleverify' => 'g-1', 'msverify' => '<meta name="msvalidate.01" content="b-1" />', 'ahrefsverify' => 'a-1' ), 'social' => array( 'pinterestverify' => 'p-1' ) );
$ours = array( 'seo_verify_google' => 'g-1', 'seo_verify_bing' => 'b-1', 'seo_verify_pinterest' => 'p-1', 'seo_strip_category_base' => 1, 'seo_redirect_enabled' => 1 );
$ok   = array( 'served' => true, 'missing' => array() );
check( array() === $y::retire_gaps_from( $yo, $ours, $ok ), 'Con todo importado igual, retirar Yoast no cambia nada (Ahrefs no bloquea: va al informe): ' . json_encode( $y::retire_gaps_from( $yo, $ours, $ok ), JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( $yo, array( 'seo_verify_google' => 'otro' ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'Google' ) && false === strpos( $gaps[0], 'Bing' ), 'Un código de verificación distinto (editado o heredado de la red) no deja retirar Yoast: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( $yo, array( 'seo_strip_category_base' => 0 ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'base de las categorías' ), 'Si DIGITALÍSIMO SEO no quita la base de las categorías como Yoast, sus URL cambiarían: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( array( 'titles' => array() ) + $yo, $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'base de las categorías' ), 'Y al revés: si la red le hace quitar la base que Yoast dejaba, también: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( $yo, $ours, array( 'served' => true, 'missing' => array( 'vieja', '^blog/(.*)' ) ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], '2 redirecciones' ) && false !== strpos( $gaps[0], 'vieja' ), 'Las redirecciones de Premium que no quedaron activas no dejan retirarlo: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( $yo, array( 'seo_redirect_enabled' => 0 ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'apagad' ), 'Con las redirecciones de DIGITALÍSIMO SEO apagadas, las de Premium dejarían de funcionar: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( array() === $y::retire_gaps_from( $yo, array( 'seo_redirect_enabled' => 0 ) + $ours, array( 'served' => false, 'missing' => array() ) ), 'Sin Premium sirviendo redirecciones, el módulo apagado no importa.' );
// Revisión crítica B2: DIGITALÍSIMO SEO apagado (enable_seo) o sin sitemap con el de Yoast encendido: el sitio se quedaría
// sin SEO o sin mapa al retirarlo.
$gaps = $y::retire_gaps_from( $yo, array( 'enable_seo' => 0 ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'apagado' ), 'Con DIGITALÍSIMO SEO apagado no se retira Yoast: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
$gaps = $y::retire_gaps_from( $yo, array( 'sitemap_enabled' => 0 ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'mapa del sitio' ), 'Sin el mapa del sitio propio, con el de Yoast encendido, tampoco: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( array() === $y::retire_gaps_from( array( 'main' => array( 'enable_xml_sitemap' => false ) + $yo['main'] ) + $yo, array( 'sitemap_enabled' => 0 ) + $ours, $ok ), 'Con el mapa de Yoast apagado, el propio apagado no cambia nada.' );
// Revisión crítica M4: robots de los archivos (autores, fechas) y adjuntos que Yoast publicaba distinto.
$gaps = $y::retire_gaps_from( array( 'titles' => array( 'stripcategorybase' => true, 'noindex-author-wpseo' => true, 'disable-date' => true, 'disable-attachment' => true ) ) + $yo, array( 'noindex_authors' => 0, 'seo_disable_date_archives' => 1, 'seo_redirect_attachments' => 0 ) + $ours, $ok );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'autores' ) && false !== strpos( $gaps[0], 'adjuntos' ) && false === strpos( $gaps[0], 'fechas' ), 'Los robots de archivos y adjuntos distintos (conservados o heredados de la red) no dejan retirarlo: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
// Menor: con las migas propias apagadas, sus shortcodes o bloques de migas no pintarían nada.
$gaps = $y::retire_gaps_from( $yo, array( 'seo_breadcrumbs' => 0 ) + $ours, $ok, array( 'breadcrumbs_used' => true ) );
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], 'migas' ), 'Migas en uso con las propias apagadas: ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
check( array() === $y::retire_gaps_from( $yo, array( 'seo_breadcrumbs' => 0 ) + $ours, $ok, array( 'breadcrumbs_used' => false ) ), 'Sin migas de Yoast en uso, da igual.' );

// La misma pregunta contra el sitio: Yoast inactivo no publica nada; con Premium activo cuenta cada redirección.
// (PHP declara la clase al cargar el archivo: antes de esta línea contesta los valores por defecto.)
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $fallback = null ) { $ours = $GLOBALS['ours'] ?? array(); return array_key_exists( $key, $ours ) ? $ours[ $key ] : $fallback; } }
Digitalisimo_Integrations_Redirections::$serving = array();
$GLOBALS['ours'] = $ours;
$GLOBALS['opt']  = array( 'wpseo_titles' => $yo['titles'], 'wpseo' => $yo['main'], 'wpseo_social' => $yo['social'], 'permalink_structure' => '/%postname%/', 'wpseo-premium-redirects-base' => array( array( 'origin' => 'vieja', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ), array( 'origin' => 'mala', 'url' => '', 'type' => 301, 'format' => 'plain' ) ) );
check( array() === $y::retire_gaps(), 'Con Yoast inactivo no hay nada que cambie al retirarlo.' );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' );
$gaps = $y::retire_gaps();
check( 1 === count( $gaps ) && false !== strpos( $gaps[0], '1 redirecci' ) && false !== strpos( $gaps[0], 'vieja' ), 'Con Premium activo, una redirección suya que DIGITALÍSIMO SEO no sirve no deja retirarlo (la inválida, que Premium tampoco servía, no cuenta): ' . json_encode( $gaps, JSON_UNESCAPED_UNICODE ) );
Digitalisimo_Integrations_Redirections::$serving[ 'yoast:' . md5( 'plain|vieja' ) ] = true;
check( array() === $y::retire_gaps(), 'Ya activa en DIGITALÍSIMO SEO, se puede retirar: ' . json_encode( $y::retire_gaps(), JSON_UNESCAPED_UNICODE ) );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo/wp-seo.php' );
Digitalisimo_Integrations_Redirections::$serving = array();
check( array() === $y::retire_gaps(), 'Sin Premium activo sus redirecciones no se servían: no cuentan.' );
$GLOBALS['opt']['active_plugins'] = array( 'wordpress-seo-premium/wp-seo-premium.php' );
check( array() === $y::retire_gaps(), 'Premium sin Yoast gratuito tampoco servía nada: no exige que sus redirecciones (importadas inactivas) estén activas.' );

echo "Importador de Yoast SEO: plantillas, contenidos, términos, ajustes, redirecciones y fases correctos.\n";
