<?php
/**
 * Una entrada del blog es un artículo: sólo una señal explícita fuerte la vuelve Service.
 * Aceptación: noticias de un sitio migrado salían como Service (proveedor la organización) por un
 * Service heredado (importado o por defecto del tipo), nunca elegido a mano para esa entrada.
 */
define( 'ABSPATH', __DIR__ );
class Digitalisimo_Integrations_SEO_Suite { const P = 'digitalisimo_seo_'; }
$GLOBALS['schema_settings'] = array( 'seo_schema_unify' => 1 );
class Digitalisimo_Integrations_Settings { public static function get( $key, $default = '' ) { return $GLOBALS['schema_settings'][ $key ] ?? $default; } }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['schema_meta'][ $id ][ $key ] ?? ''; }
function taxonomy_exists( $taxonomy ) { return 'category' === $taxonomy; }
function get_the_terms( $id, $taxonomy ) { return 21 === $id ? array( (object) array( 'slug' => 'servicios' ) ) : array( (object) array( 'slug' => 'noticias' ) ); }
function wp_list_pluck( $list, $field ) { return array_map( function( $o ) use ( $field ) { return $o->$field; }, $list ); }
require __DIR__ . '/../digitalisimo-seo/includes/schema/class-schema-graph.php';
$g    = 'Digitalisimo_Integrations_Schema_Graph';
$fail = 0;
$check = function( $ok, $message ) use ( &$fail ) { if ( $ok ) { echo "OK: $message\n"; return; } $fail++; echo "FALLA: $message\n"; };
$key      = Digitalisimo_Integrations_SEO_Suite::P . 'schema_type';
$explicit = Digitalisimo_Integrations_SEO_Suite::P . 'schema_type_explicit';
$reset = function() { $r = new ReflectionProperty( 'Digitalisimo_Integrations_Schema_Graph', 'template_cache' ); $r->setAccessible( true ); $r->setValue( null, array() ); };

// 1. Service heredado (importado de otro plugin) en una noticia: es artículo.
$news = (object) array( 'ID' => 20, 'post_type' => 'post' );
$GLOBALS['schema_meta'][20][ $key ] = 'Service';
$check( 'BlogPosting' === $g::entity_type( $news ), 'un Service importado no convierte una noticia en servicio (' . var_export( $g::entity_type( $news ), true ) . ')' );
$check( '' === $g::effective_choice( $news ), 'la elección efectiva de esa entrada es la automática' );

// 2. El editor lo eligió a mano para esa entrada: señal explícita fuerte.
$GLOBALS['schema_meta'][20][ $explicit ] = '1';
$check( 'Service' === $g::entity_type( $news ), 'un Service elegido a mano en la entrada se respeta' );
unset( $GLOBALS['schema_meta'][20][ $explicit ] );

// 3. Service por defecto del tipo «Entradas» (importado del ajuste de Rank Math): no aplica a las entradas.
$GLOBALS['schema_meta'][20][ $key ] = '';
$GLOBALS['schema_settings']['seo_schema_type_defaults'] = array( 'post' => 'Service', 'servicio' => 'Service' );
$check( 'BlogPosting' === $g::entity_type( $news ), 'Service por defecto de las entradas cae a BlogPosting' );
$check( 'Service' === $g::entity_type( (object) array( 'ID' => 30, 'post_type' => 'servicio' ) ), 'un tipo propio de servicios sí declara Service por defecto' );
$check( array( 'servicio' => 'Service' ) === $g::sanitize_type_defaults( array( 'post' => 'Service', 'servicio' => 'Service' ) ), 'el ajuste no guarda Service como entidad por defecto de las entradas' );
$GLOBALS['schema_settings']['seo_schema_type_defaults'] = array( 'post' => 'NewsArticle' );
$GLOBALS['schema_meta'][20][ $key ] = 'Service';
$check( 'NewsArticle' === $g::entity_type( $news ), 'con un Service heredado manda el tipo por defecto de las entradas' );
$GLOBALS['schema_settings']['seo_schema_type_defaults'] = array();
$GLOBALS['schema_meta'][20][ $key ] = '';

// 4. Plantilla de Service sólo por tipo de contenido: demasiado amplia para las entradas.
$reset();
$GLOBALS['schema_settings']['seo_schema_templates'] = array( array( 'name' => 'Todo', 'type' => 'Service', 'post_types' => array( 'post', 'page' ), 'taxonomy' => '', 'terms' => array(), 'include' => array(), 'exclude' => array(), 'properties' => '' ) );
$check( 'BlogPosting' === $g::entity_type( $news ), 'una plantilla Service para todas las entradas no aplica a una noticia' );
$reset();
$check( 'Service' === $g::entity_type( (object) array( 'ID' => 40, 'post_type' => 'page' ) ), 'la misma plantilla sí aplica a una página' );

// 5. Plantilla con condición concreta (categoría o IDs): señal explícita.
$reset();
$GLOBALS['schema_settings']['seo_schema_templates'] = array( array( 'name' => 'Servicios', 'type' => 'Service', 'post_types' => array( 'post' ), 'taxonomy' => 'category', 'terms' => array( 'servicios' ), 'include' => array(), 'exclude' => array(), 'properties' => '' ) );
$check( 'Service' === $g::entity_type( (object) array( 'ID' => 21, 'post_type' => 'post' ) ), 'una plantilla Service por categoría de servicios se respeta' );
$check( 'BlogPosting' === $g::entity_type( $news ), 'y no toca las noticias de otra categoría' );
$reset();
$GLOBALS['schema_settings']['seo_schema_templates'] = array( array( 'name' => 'Una', 'type' => 'Service', 'post_types' => array( 'post' ), 'taxonomy' => '', 'terms' => array(), 'include' => array( 20 ), 'exclude' => array(), 'properties' => '' ) );
$check( 'Service' === $g::entity_type( $news ), 'una plantilla Service con la entrada por ID se respeta' );

echo $fail ? "FALLA: $fail comprobación(es)\n" : "Entradas como artículo: OK\n";
exit( $fail ? 1 : 0 );
