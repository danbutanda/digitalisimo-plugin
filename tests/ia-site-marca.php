<?php
/**
 * IA Tools · «Crear mi sitio»: que el sitio salga con la marca de quien lo crea y con sus textos completos (2026-12-24;
 * al comparar sitios hechos con tres modelos, lo mismo falló en los tres). Sin WordPress y sin la API real: contesta un
 * servidor simulado que, como la API, cuenta el razonamiento dentro de `max_tokens` y corta la respuesta al llegar.
 *   T1  el sitio más completo, con todos sus textos al largo máximo y un modelo que razona mucho, llega entero;
 *   T2  una respuesta cortada se detecta: lo completo se conserva y se piden, una sola vez, sólo las partes que faltan;
 *   T3  si aun así falta algo, queda con textos de base y se dice cuáles (pantalla, función del Asistente y contexto);
 *   T4  una respuesta que es puro razonamiento, dañada o rechazada; partial() con cortes en cualquier byte;
 *   T5  el costo: lo que se estima, lo más que puede costar y que nunca se pase de dos llamadas;
 *   T6  «Ampliar sitio web» con IA sólo pide lo nuevo;
 *   M1  el color principal de una marca naranja llega a los botones y a la llamada final, con texto legible, y la orilla
 *       difuminada del logo no cuenta como color; M2 el acento elegido a mano también; M3 un sitio que ya existía, uno
 *       hecho antes de esta regla y una entidad pública siguen como estaban;
 *   H1  un solo H1: el tema no repite el título en las páginas del asistente (y sí en las demás); H2 el idioma del país;
 *       H3 ningún título repetido ni salto de nivel; H4 textos alternativos sin pisar los de la persona; H5 celular.
 * Uso: php tests/ia-site-marca.php
 */
namespace {
	require __DIR__ . '/ia-assistant-agent/wp.php';
	define( 'ELEMENTOR_VERSION', '3.99.0' );
	define( 'MB_IN_BYTES', 1048576 );
	$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'upload_files', 'unfiltered_html' ) );
	$GLOBALS['users'][2]['caps'][] = 'edit_pages';

	function get_theme_mod( $k, $d = false ) { return $GLOBALS['theme_mods'][ $k ] ?? $d; }
	function set_theme_mod( $k, $v ) { $GLOBALS['theme_mods'][ $k ] = $v; }
	function get_registered_nav_menus() { return array( 'menu-1' => 'Header', 'menu-2' => 'Footer' ); }
	function wp_update_post( $d, $err = false ) { $p = $GLOBALS['posts'][ (int) $d['ID'] ] ?? null; if ( ! $p ) return 0; foreach ( $d as $k => $v ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v; return (int) $d['ID']; }
	function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
	function get_preview_post_link( $p ) { $p = get_post( $p ); return 'https://sitio.test/?page_id=' . $p->ID . '&preview=true'; }
	function wp_get_attachment_url( $id ) { $p = get_post( $id ); return $p && 'attachment' === $p->post_type ? 'https://sitio.test/wp-content/uploads/' . $p->post_title . '.png' : false; }
	function wp_get_attachment_image_url( $id, $size = '' ) { return wp_get_attachment_url( $id ); }
	function get_attached_file( $id ) { return $GLOBALS['files'][ $id ] ?? ''; }
	function wp_get_attachment_metadata( $id ) { return array( 'width' => 600, 'height' => 600 ); }
	function esc_url( $u ) { return (string) $u; }
	function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
	function wp_create_nav_menu( $name ) { $id = $GLOBALS['next_id']++; $GLOBALS['navmenus'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => sanitize_title( $name ) ); return $id; }
	function wp_get_nav_menu_object( $m ) { foreach ( $GLOBALS['navmenus'] ?? array() as $o ) if ( $o->term_id === $m || $o->name === $m ) return $o; return false; }
	function wp_update_nav_menu_item( $menu, $item, $data ) { $id = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => $data['menu-item-title'] ) ); $GLOBALS['menu_items'][ $menu ][] = (object) array( 'ID' => $id, 'object_id' => (int) $data['menu-item-object-id'], 'title' => $data['menu-item-title'] ); return $id; }
	function menu_ids( $menu ) { return array_values( array_map( function ( $i ) { return $i->object_id; }, array_filter( $GLOBALS['menu_items'][ $menu ] ?? array(), function ( $i ) { return isset( $GLOBALS['posts'][ $i->ID ] ); } ) ) ); }
	function wp_trash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'trash'; return $GLOBALS['posts'][ $id ]; }
	function is_singular() { return ! empty( $GLOBALS['singular'] ); }
	function get_queried_object_id() { return (int) ( $GLOBALS['singular'] ?? 0 ); }
	function get_current_blog_id() { return 1; }
	function wp_max_upload_size() { return 8388608; }
	// DIGITALÍSIMO SEO instalado (sólo su opción).
	class Digitalisimo_Integrations_Settings { const OPTION = 'digitalisimo_integrations_options'; }

	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
	foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) {
		require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
	}
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant-learning.php';
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage-prices.php';
	foreach ( array( 'profile', 'look', 'texts', 'design', 'sections', 'layout', 'builder', 'wizard' ) as $part ) {
		$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-' . $part . '.php';
		if ( ! is_readable( $file ) ) {
			echo "FALLA: no existe «Crear mi sitio» ({$part})\n";
			exit( 1 );
		}
		require $file;
	}
	$P = 'Digitalisimo_AI_Site_Profile';
	$B = 'Digitalisimo_AI_Site_Builder';
	$W = 'Digitalisimo_AI_Site_Wizard';

	$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
	$GLOBALS['options']['blogname']                = 'Mi sitio';
	$GLOBALS['options']['blogdescription']         = 'Otro sitio realizado con WordPress';
	$GLOBALS['options']['show_on_front']           = 'posts';
	add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => $GLOBALS['per_day'] ?? 0, 'concurrent' => 1 ); } );
	Digitalisimo_AI_Assistant::init();
	Digitalisimo_AI_Site_Wizard::init();
	do_action( 'wp_abilities_api_init' );
	$GLOBALS['options']['digitalisimo_ai_site_build_ai'] = 0;
	$GLOBALS['model_calls'] = array();
	$GLOBALS['reply']       = '';
	function wp_safe_remote_head( $url, $args = array() ) { return array( 'headers' => array( 'location' => '' ) ); }
	function wp_remote_retrieve_header( $res, $h ) { return $res['headers'][ $h ] ?? ''; }
	if ( ! function_exists( 'wp_delete_nav_menu' ) ) { function wp_delete_nav_menu( $m ) { return true; } }
	$L  = 'Digitalisimo_AI_Site_Look';
	$D  = 'Digitalisimo_AI_Site_Design';

	$X = 'Digitalisimo_AI_Site_Texts';
	function is_feed() { return false; }
	function is_embed() { return false; }
	function post_password_required( $p = null ) { return ! empty( $GLOBALS['locked'] ); }
	if ( ! function_exists( 'in_the_loop' ) ) { function in_the_loop() { return ! empty( $GLOBALS['loop'] ); } }
	if ( ! function_exists( 'is_main_query' ) ) { function is_main_query() { return true; } }
	if ( ! function_exists( 'doing_filter' ) ) { function doing_filter( $h = null ) { return false; } }
	/* ---------------- El servidor simulado ---------------- */
	/** Un texto de $n caracteres con palabras del negocio (para llegar al largo máximo de cada campo). */
	$fill = function ( $n, $seed = '' ) {
		return rtrim( mb_substr( str_repeat( trim( $seed . ' revisamos la instalación contigo y te explicamos cada paso' ) . ' ', 60 ), 0, $n ) );
	};
	/** Los textos completos de cada parte, al largo máximo que pide SYSTEM. */
	$full = function ( array $profile ) use ( $fill, $X ) {
		$pair = function ( $a, $b, $k = 'titulo', $v = 'texto' ) use ( $fill ) { return array( $k => $fill( $a ), $v => $fill( $b ) ); };
		$out  = array( 'inicio' => array( 'titulo' => 'IA inicio ' . $fill( 48 ), 'subtitulo' => $fill( 160, 'Atención' ), 'boton' => 'Quiero que revisen mi casa', 'eyebrow' => $fill( 40 ), 'intro_titulo' => $fill( 60 ), 'intro' => $fill( 400 ), 'beneficios_titulo' => $fill( 60 ), 'beneficios' => array_fill( 0, 4, $pair( 40, 120 ) ), 'servicios_titulo' => $fill( 60 ), 'servicios_intro' => $fill( 160 ), 'proceso_titulo' => $fill( 60 ), 'proceso' => array_fill( 0, 3, $pair( 40, 120 ) ), 'galeria_titulo' => $fill( 60 ), 'para_quien' => array_fill( 0, 5, $fill( 90, 'Buscas' ) ), 'oferta_titulo' => $fill( 60 ), 'oferta_texto' => $fill( 200 ), 'cta_titulo' => $fill( 60 ), 'cta_texto' => $fill( 160 ) ) );
		foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $page ) {
			if ( 0 === strpos( $page, 'servicio-' ) ) {
				$out[ $page ] = array( 'titulo' => 'IA ' . $fill( 55 ), 'intro' => $fill( 700 ) );
			}
		}
		$out['blog']      = array_fill( 0, 3, array( 'titulo' => 'IA ' . $fill( 60 ), 'texto' => $fill( 1800 ) ) );
		$out['nosotros']  = array( 'titulo' => 'IA ' . $fill( 55 ), 'texto' => $fill( 700 ), 'valores_titulo' => $fill( 60 ), 'valores' => array_fill( 0, 3, $pair( 40, 120 ) ) );
		$out['servicios'] = array( 'titulo' => 'IA ' . $fill( 55 ), 'intro' => $fill( 200 ), 'items' => array_map( function ( $o ) use ( $fill ) { return array( 'nombre' => $o, 'texto' => $fill( 160 ) ); }, $profile['offers'] ) );
		foreach ( array( 'tienda', 'precios', 'galeria', 'citas', 'contacto' ) as $page ) {
			$out[ $page ] = array( 'titulo' => 'IA ' . $fill( 55 ), 'intro' => $fill( 'galeria' === $page ? 160 : 200 ) );
		}
		$out['preguntas'] = array( 'titulo' => 'IA ' . $fill( 55 ), 'items' => array_fill( 0, 5, $pair( 100, 300, 'pregunta', 'respuesta' ) ) );
		$out              = array_intersect_key( $out, array_flip( array_merge( Digitalisimo_AI_Site_Profile::pages( $profile ), 'detallado' === Digitalisimo_AI_Site_Profile::level( $profile ) ? array( 'blog' ) : array() ) ) );
		foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $page ) {
			$out['seo'][ $page ] = array( 'titulo' => 'IA ' . $fill( 55 ), 'descripcion' => $fill( 155 ) );
		}
		$out['diseno'] = array( 'hero' => 'split' );
		return $out;
	};
	/**
	 * La API: escribe las partes pedidas, razona $think tokens antes y corta al llegar a `max_tokens` (2,8 caracteres por
	 * token). $cap fuerza un tope menor (para probar el corte con cualquier presupuesto).
	 */
	$serve = function ( $think, $cap = 0 ) use ( $full, $P ) {
		$GLOBALS['bodies'] = array();
		$GLOBALS['spent']  = array( 'input' => 0, 'output' => 0 );
		$GLOBALS['http_server'] = function ( $url, $args ) use ( $think, $cap, $full, $P ) {
			$body = json_decode( $args['body'], true );
			$n    = count( $GLOBALS['bodies'] );
			$GLOBALS['bodies'][] = $body;
			$ask  = is_array( $body['messages'][0]['content'] ) ? (string) $body['messages'][0]['content'][0]['text'] : (string) $body['messages'][0]['content'];
			$all  = $full( $P::get() );
			if ( preg_match( '/^Escribe SÓLO estas partes[^:]*: ([^.]+)\./u', $ask, $m ) ) {
				$all = array_intersect_key( $all, array_flip( explode( ', ', $m[1] ) ) );
			}
			$text  = (string) json_encode( $all, JSON_UNESCAPED_UNICODE );
			$t     = is_array( $think ) ? ( $think[ $n ] ?? end( $think ) ) : $think;
			$max   = min( (int) $body['max_tokens'], $cap ? ( is_array( $cap ) ? ( $cap[ $n ] ?? end( $cap ) ) : $cap ) : PHP_INT_MAX );
			$t     = min( $t, $max );
			$need  = (int) ceil( mb_strlen( $text ) / 2.8 );
			$cut   = $t + $need > $max;
			$text  = $cut ? mb_substr( $text, 0, (int) floor( ( $max - $t ) * 2.8 ) ) : $text;
			$usage = array( 'input_tokens' => (int) ceil( strlen( $args['body'] ) / 3 ), 'output_tokens' => $cut ? $max : $t + $need );
			$GLOBALS['spent']['input']  += $usage['input_tokens'];
			$GLOBALS['spent']['output'] += $usage['output_tokens'];
			$content = $t ? array( array( 'type' => 'thinking', 'thinking' => '', 'signature' => 'x' ) ) : array();
			if ( '' !== $text ) {
				$content[] = array( 'type' => 'text', 'text' => $text );
			}
			return array( 'code' => 200, 'body' => json_encode( array( 'type' => 'message', 'content' => $content, 'stop_reason' => $cut ? 'max_tokens' : 'end_turn', 'usage' => $usage ) ) );
		};
	};
	$wipe = function () {
		$GLOBALS['posts'] = array_filter( $GLOBALS['posts'], function ( $p ) { return ! in_array( $p->post_type, array( 'page', 'post', 'elementor_library', 'nav_menu_item' ), true ); } );
		foreach ( array( 'digitalisimo_ai_site_build', 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_design_active', 'digitalisimo_ai_site_look', 'page_on_front', 'elementor_active_kit' ) as $o ) {
			unset( $GLOBALS['options'][ $o ] );
		}
	};
	$biz  = array( 'name' => 'Servicios Rivera', 'giro' => 'hogar', 'tone' => 'cercano', 'city' => 'Torreón', 'country' => 'MX', 'whatsapp' => '8715550102', 'phone' => '8715550101', 'email' => 'hola@ejemplo.test', 'about' => 'Plomería y electricidad para casas y negocios.', 'offers' => array( 'Reparación de fugas', 'Instalaciones eléctricas', 'Mantenimiento', 'Servicio de urgencia' ) );
	$make = function ( array $profile ) use ( $wipe, $P, $B ) {
		$wipe();
		$P::save( $profile );
		$s = $B::run_all( true );
		return array( $s, $B::get() );
	};
	/** Las partes cuyos textos escribió la IA (los del servidor simulado empiezan con «IA»). */
	$from_ai = function ( array $texts ) {
		$out = array();
		foreach ( $texts as $k => $v ) {
			$first = 'blog' === $k ? ( $v[0]['titulo'] ?? '' ) : ( 'seo' === $k ? ( reset( $v )['titulo'] ?? '' ) : ( $v['titulo'] ?? '' ) );
			if ( 0 === strpos( (string) $first, 'IA ' ) ) {
				$out[] = $k;
			}
		}
		return $out;
	};

	/* ---------------- T1: el sitio más completo llega entero ---------------- */
	foreach ( array( 'esencial', 'completo', 'detallado' ) as $nivel ) {
		foreach ( array( 1000, 3500 ) as $think ) {
			$serve( $think );
			list( $s, $r ) = $make( $biz + array( 'nivel' => $nivel ) );
			$parts = method_exists( $X, 'parts' ) ? $X::parts( $P::get() ) : array( 'inicio' );
			check( ! empty( $s['done'] ) && 'ia' === $r['source'] && ! array_diff( $parts, $from_ai( $r['texts'] ) ), "T1: nivel {$nivel}, con todos los textos al largo máximo y {$think} tokens de razonamiento, la IA los entrega completos (de la IA: " . implode( ', ', $from_ai( $r['texts'] ) ) . ')' );
			check( 1 === count( $GLOBALS['bodies'] ) && ! preg_grep( '/La IA/', (array) $s['notes'] ), "T1: nivel {$nivel}: en una sola llamada y sin avisos (" . count( $GLOBALS['bodies'] ) . ", salida {$GLOBALS['spent']['output']}, tope {$GLOBALS['bodies'][0]['max_tokens']})" );
			check( 'low' === ( $GLOBALS['bodies'][0]['output_config']['effort'] ?? '' ), "T1: nivel {$nivel}: con esfuerzo bajo" );
		}
	}

	/* ---------------- T2: cortada, se conserva lo completo y se pide lo que falta ---------------- */
	$serve( array( 5000, 500 ), array( 7000, 100000 ) );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'completo' ) );
	$ask = function ( $i ) { $c = $GLOBALS['bodies'][ $i ]['messages'][0]['content'] ?? ''; return is_array( $c ) ? (string) $c[0]['text'] : (string) $c; };
	check( 2 === count( $GLOBALS['bodies'] ), 'T2: una respuesta cortada se vuelve a pedir, una sola vez (' . count( $GLOBALS['bodies'] ) . ')' );
	check( 0 === strpos( $ask( 1 ), 'Escribe SÓLO estas partes' ) && false === strpos( strtok( $ask( 1 ), "\n" ), 'inicio' ) && false !== strpos( strtok( $ask( 1 ), "\n" ), 'contacto' ), 'T2: la segunda pide sólo lo que faltaba, no la portada que ya llegó completa (' . substr( $ask( 1 ), 0, 160 ) . ')' );
	check( ! array_diff( $X::parts( $P::get() ), $from_ai( $r['texts'] ) ) && 'ia' === $r['source'] && '' === $s['base_texts'], 'T2: el sitio queda con todos los textos de la IA' );
	check( array() === (array) $s['notes'], 'T2: y sin avisos: no quedó nada de base (' . implode( ' ', (array) $s['notes'] ) . ')' );
	check( (int) ( $r['usage']['output'] ?? 0 ) === $GLOBALS['spent']['output'], 'T2: el gasto anotado suma las dos llamadas (' . ( $r['usage']['output'] ?? 0 ) . ' de ' . $GLOBALS['spent']['output'] . ')' );
	check( ! empty( $s['done'] ) && 100 === $s['progress'] && ! empty( $r['pages']['contacto'] ), 'T2: el sitio se termina igual' );
	$GLOBALS['options']['digitalisimo_ai_site_build']['cursor'] = 0;
	check( 'Completando los textos que faltaron' === $B::step_label( 'texts_rest' ), 'T2: la pantalla dice lo que está haciendo' );

	/* ---------------- T3: si aun así falta algo, se dice ---------------- */
	$serve( 5000, array( 7000, 5300 ) );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'completo' ) );
	$ai   = $from_ai( $r['texts'] );
	$note = implode( ' ', (array) $s['notes'] );
	check( 2 === count( $GLOBALS['bodies'] ), 'T3: nunca más de dos llamadas' );
	check( in_array( 'inicio', $ai, true ) && ! in_array( 'contacto', $ai, true ) && 'Contacto' === $r['texts']['contacto']['titulo'], 'T3: lo que llegó se queda y lo que falta sale de los textos de base' );
	check( false !== strpos( $note, 'La IA no alcanzó a escribir' ) && false !== strpos( $note, '«Contacto»' ) && false !== strpos( $note, 'los textos para Google' ) && false === strpos( $note, '«Inicio»' ), 'T3: la pantalla dice qué partes quedaron con textos de base (' . $note . ')' );
	check( false === strpos( $note, 'servicio-' ) && false === strpos( $note, 'seo' ), 'T3: con los nombres de las páginas, no con claves' );
	$prof = Digitalisimo_AI_Site_Wizard::ability_profile();
	check( false !== strpos( $prof['creado']['base_texts'], '«Contacto»' ), 'T3: la función del Asistente lo trae' );
	check( false !== strpos( Digitalisimo_AI_Site_Wizard::context( '' ), 'La IA no alcanzó a escribir' ), 'T3: y el Asistente lo sabe para decirlo' );

	$B::edit( array( 'action' => 'text', 'page' => 'contacto', 'field' => 'titulo', 'value' => 'Hablemos de tu casa' ) );
	check( false === strpos( $B::summary()['base_texts'], '«Contacto»' ) && '' !== $B::summary()['base_texts'], 'T3: al corregir esa página deja de contarse entre las de base (' . $B::summary()['base_texts'] . ')' );

	$B::expand( '', false );
	for ( $i = 0, $s = array(); $i < 60 && empty( $s['done'] ); $i++ ) {
		$s = $B::step();
	}
	check( false !== strpos( (string) $s['base_texts'], '«Preguntas frecuentes»' ), 'T3: ampliar el sitio gratis no borra ese aviso (' . $s['base_texts'] . ')' );
	check( 'detallado' === $P::level( $P::get() ) && 3 === count( (array) $B::get()['posts'] ) && isset( $B::get()['texts']['blog'][2]['texto'] ), 'T3: y de Completo a Detallado se crean los tres artículos (antes: error fatal)' );
	$B::start( false );
	$s = $B::step();
	check( '' === $s['base_texts'], 'T3: volver a crear sin IA, sí: ahí los textos de base son lo que se pidió' );

	/* ---------------- T4: puro razonamiento, dañada, rechazada ---------------- */
	$serve( 1000000 );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'esencial' ) );
	check( 2 === count( $GLOBALS['bodies'] ) && 'plantilla' === $r['source'] && ! empty( $s['done'] ), 'T4: si el razonamiento se come todo, se reintenta una vez y el sitio se arma con los textos de base' );
	check( false !== strpos( implode( ' ', $s['notes'] ), 'tu sitio lleva los textos de base' ), 'T4: y se dice que todo el sitio lleva textos de base (' . implode( ' ', $s['notes'] ) . ')' );
	$bad = function ( $text, $stop ) { $GLOBALS['bodies'] = array(); $GLOBALS['http_server'] = function () use ( $text, $stop ) { $GLOBALS['bodies'][] = 1; return array( 'code' => 200, 'body' => json_encode( array( 'content' => $text ? array( array( 'type' => 'text', 'text' => $text ) ) : array(), 'stop_reason' => $stop, 'usage' => array( 'input_tokens' => 10, 'output_tokens' => 10 ) ) ) ); }; };
	$bad( '', 'refusal' );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'esencial' ) );
	check( 1 === count( $GLOBALS['bodies'] ) && 'plantilla' === $r['source'] && '' !== $s['base_texts'], 'T4: si la IA se niega no se insiste, y se dice' );
	$bad( '{"inicio":{"titulo":"IA portada"},"nosotros":{"titulo":"IA "dañado""}}', 'end_turn' );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'esencial' ) );
	check( 2 === count( $GLOBALS['bodies'] ) && 'IA portada' === $r['texts']['inicio']['titulo'], 'T4: de una respuesta dañada se rescata la parte que sí se lee' );
	$json = '{"inicio":{"titulo":"a \"b\" {c}","l":["x","y"]},"nosotros":{"titulo":"d\\\\"},"seo":{"inicio":{"titulo":"é"}}}';
	$okp  = true;
	for ( $i = 0; $i <= strlen( $json ); $i++ ) {
		$got = $X::partial( '```json' . "\n" . substr( $json, 0, $i ) );
		foreach ( $got as $k => $v ) {
			$okp = $okp && json_decode( $json, true )[ $k ] === $v;
		}
		$okp = $okp && count( $got ) === ( $i >= strlen( $json ) - 1 ? 3 : ( $i >= strpos( $json, ',"seo"' ) ? 2 : ( $i >= strpos( $json, ',"nosotros"' ) ? 1 : 0 ) ) );
	}
	check( $okp, 'T4: cortada en cualquier byte, sólo salen partes completas e idénticas' );

	/* ---------------- T5: el costo ---------------- */
	$price = Digitalisimo_AI_Usage_Prices::find( 'claude-haiku-5-5' );
	foreach ( array( 'esencial', 'completo', 'detallado' ) as $nivel ) {
		$wipe();
		$p   = $P::save( $biz + array( 'nivel' => $nivel ) );
		$est = $B::estimate( $p );
		$tok = $X::estimate_tokens( $p );
		check( 2 === $est['max_calls'] && $est['max_usd'] >= $est['usd'] && $est['max_usd'] > 0 && $est['max_usd'] < 0.03, "T5: nivel {$nivel}: se sabe lo más que puede costar (estimado {$est['usd']}, máximo {$est['max_usd']} US$)" );
		foreach ( array( 1000, 1000000 ) as $think ) {
			$serve( $think );
			$make( $biz + array( 'nivel' => $nivel ) );
			$cost = (float) Digitalisimo_AI_Usage_Prices::cost( $price, $GLOBALS['spent'] + array( 'cache_read' => 0, 'cache_write' => 0 ) );
			check( $cost <= $est['max_usd'] + 0.0001 && $GLOBALS['spent']['output'] <= $tok['max_output'], "T5: nivel {$nivel}: con {$think} tokens de razonamiento lo gastado (" . round( $cost, 5 ) . ') no pasa del máximo dicho' );
		}
		echo "costo {$nivel}: entrada {$tok['input']}, salida {$tok['output']}, salida máxima {$tok['max_output']}, estimado {$est['usd']} US$, máximo {$est['max_usd']} US$ · {$est['max_text']}\n";
	}

	/* ---------------- T6: «Ampliar» con IA sólo pide lo nuevo ---------------- */
	$serve( 500 );
	$make( $biz + array( 'nivel' => 'esencial' ) );
	$had = $B::get()['texts'];
	$serve( 500 );
	$B::expand( '', true );
	for ( $i = 0, $s = array(); $i < 60 && empty( $s['done'] ); $i++ ) {
		$s = $B::step();
	}
	$r     = $B::get();
	$first = strtok( $ask( 0 ), "\n" );
	check( 1 === count( $GLOBALS['bodies'] ) && 0 === strpos( $first, 'Escribe SÓLO' ) && ! preg_match( '/[ ,]inicio[,.]/', $first ), 'T6: al ampliar no se vuelven a pagar los textos de las páginas que ya estaban (' . $first . ')' );
	check( ! array_diff( $X::parts( $P::get() ), $from_ai( $r['texts'] ) ) && $had['inicio']['titulo'] === $r['texts']['inicio']['titulo'], 'T6: lo nuevo lleva textos de la IA y lo que había no cambia' );

	/* ---------------- M1: una marca naranja ---------------- */
	unset( $GLOBALS['http_server'] );
	$draw = function ( array $colors ) {
		$im = imagecreatetruecolor( 600, 300 );
		imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
		$c = array_map( function ( $h ) use ( $im ) { return imagecolorallocate( $im, hexdec( substr( $h, 1, 2 ) ), hexdec( substr( $h, 3, 2 ) ), hexdec( substr( $h, 5, 2 ) ) ); }, $colors );
		imagefilledellipse( $im, 150, 150, 240, 240, $c[0] );
		imagefilledrectangle( $im, 300, 110, 560, 190, $c[1] ?? $c[0] );
		if ( isset( $c[2] ) ) {
			imagefilledrectangle( $im, 300, 210, 560, 250, $c[2] );
		}
		$file = tempnam( sys_get_temp_dir(), 'logo' );
		imagepng( $im, $file );
		return $file;
	};
	$logo = function ( array $colors ) use ( $draw ) {
		$id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'logo', 'post_mime_type' => 'image/png' ) );
		$GLOBALS['files'][ $id ] = $draw( $colors );
		return $id;
	};
	$free = function ( array $profile ) use ( $wipe, $P, $B ) {
		$wipe();
		$P::save( $profile );
		$B::run_all( false );
		return $B::get();
	};
	/** Los widgets de un documento, con la sección de la que cuelgan. */
	$widgets = function ( $id ) {
		$out  = array();
		$walk = function ( $els, $sec ) use ( &$walk, &$out ) {
			foreach ( (array) $els as $e ) {
				$name = $sec ? $sec : (string) ( $e['settings']['css_classes'] ?? '' );
				if ( isset( $e['widgetType'] ) ) {
					$out[] = array( 'type' => $e['widgetType'], 's' => $e['settings'], 'sec' => $name );
				}
				$walk( $e['elements'] ?? array(), $name );
			}
		};
		$walk( json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true ), '' );
		return $out;
	};
	/** El color de un control: el hex del kit al que apunta. */
	$hex = function ( array $r, array $settings, $key ) {
		$link = (string) ( $settings['__globals__'][ $key ] ?? '' );
		$kit  = get_post_meta( (int) $r['kit'], '_elementor_page_settings', true );
		$map  = array_column( array_merge( (array) $kit['system_colors'], (array) $kit['custom_colors'] ), 'color', '_id' );
		return strtoupper( (string) ( $map[ str_replace( 'globals/colors?id=', '', $link ) ] ?? ( $settings[ $key ] ?? '' ) ) );
	};
	$solid = function ( array $r, $page = 'inicio' ) use ( $widgets, $hex ) {
		$out = array();
		foreach ( $widgets( (int) $r['pages'][ $page ] ) as $w ) {
			if ( 'button' === $w['type'] && 'transparent' !== ( $w['s']['background_color'] ?? '' ) ) {
				$out[] = array( $hex( $r, $w['s'], 'background_color' ), $hex( $r, $w['s'], 'button_text_color' ), $w['sec'] );
			}
		}
		return $out;
	};
	$found = $P::file_colors( $draw( array( '#F97316', '#1E3A8A' ) ) );
	check( array( '#F97316', '#1E3A8A' ) === $found, 'M1: del logo salen sus dos colores, no la orilla difuminada (' . implode( ' ', $found ) . ')' );
	$found = $P::file_colors( $draw( array( '#F97316', '#1E3A8A', '#0E9F6E' ) ) );
	check( 3 === count( $found ), 'M1: un tercer color de verdad sí cuenta (' . implode( ' ', $found ) . ')' );
	$r   = $free( $biz + array( 'logo' => $logo( array( '#F97316', '#1E3A8A' ) ) ) );
	$btn = $solid( $r );
	check( in_array( '#F97316', array_column( $btn, 0 ), true ), 'M1: con un logo naranja y azul, el naranja llega a los botones (' . wp_json_encode( array_column( $btn, 0 ) ) . ')' );
	$bad = array_filter( $btn, function ( $b ) use ( $P ) { return $P::contrast( $b[0], $b[1] ) < 4.5; } );
	check( ! $bad, 'M1: y el texto de cada botón se lee (4,5:1)' );
	$kit = get_post_meta( (int) $r['kit'], '_elementor_page_settings', true );
	check( '#F97316' === strtoupper( $kit['button_background_color'] ) && $P::contrast( $kit['button_background_color'], $kit['button_text_color'] ) >= 4.5, 'M1: también los botones del kit' );
	check( $P::contrast( $kit['link_normal_color'], '#FFFFFF' ) >= 4.5 && in_array( strtoupper( $kit['link_normal_color'] ), array( '#F97316', '#1E3A8A' ), true ), 'M1: los enlaces, en un color de la marca que se lee (' . $kit['link_normal_color'] . ')' );
	$bands = array();
	foreach ( array( 'overlay', 'split', 'band' ) as $i => $v ) {
		$spec = Digitalisimo_AI_Site_Sections::page( 'inicio', $P::get(), array(), array( 'style' => array_replace_recursive( $B::style( $r, $P::get() ), array( 'variant' => array( 'cta' => $v ) ) ) ) );
		foreach ( $spec as $sec ) {
			if ( 'cta' === $sec['name'] ) {
				$bands[] = 'split' === $sec['variant'] ? $sec['children'][0]['bg'] ?? '' : $sec['bg'];
			}
		}
	}
	check( array( 'band' ) === array_values( array_unique( $bands ) ) && '#F97316' === strtoupper( array_column( $kit['custom_colors'], 'color', '_id' )['digi_band'] ), 'M1: la llamada final va en el naranja de la marca' );
	foreach ( array( array( '#E8B04B', '#5B2245' ), array( '#FACC15', '#111111' ), array( '#C8102E', '#111111' ), array( '#0E7C86', '#F4A259' ) ) as $two ) {
		$r   = $free( $biz + array( 'logo' => $logo( $two ) ) );
		$pal = $B::style( $r, $P::get() )['palette'];
		$use = array_map( 'strtoupper', array( $pal['heading'], $pal['button'], $pal['band'] ) );
		check( in_array( $two[0], $use, true ) && $P::colorful( $pal['button'] ), 'M1: el color más presente del logo siempre se ve, y los botones llevan un color con tono (' . implode( ' ', $two ) . ' → ' . implode( ' ', $use ) . ')' );
	}

	/* ---------------- M2: el acento elegido a mano ---------------- */
	$pick = array( 'primary' => '#1E3A8A', 'secondary' => '#111827', 'accent' => '#F97316', 'text' => '#1F2933' );
	$r    = $free( $biz + array( 'colors' => $pick ) );
	foreach ( array_keys( $r['pages'] ) as $page ) {
		$btn = $solid( $r, $page );
		// Sobre la llamada final, que ya va en ese color, el botón es el oscuro.
		$rest = array_filter( $btn, function ( $b ) { return false === strpos( $b[2], 'dsw-cta' ); } );
		check( ! $rest || in_array( '#F97316', array_column( $rest, 0 ), true ), "M2: «{$page}»: el color elegido para «Botones» es el de los botones (" . wp_json_encode( array_column( $btn, 0 ) ) . ')' );
	}
	$r = $free( $biz + array( 'colors' => array( 'accent' => '#FFF8E1' ) + $pick ) );
	check( ! in_array( '#FFF8E1', array_column( $solid( $r ), 0 ), true ), 'M2: un crema que no se vería sobre blanco no se usa de botón' );

	$html = Digitalisimo_AI_Site_Layout::html( array( array( 'items' => array( array( 'type' => 'button', 'text' => 'Quiero cotizar', 'url' => 'https://sitio.test/' ), array( 'type' => 'button', 'text' => 'Ver más', 'url' => 'https://sitio.test/', 'variant' => 'outline' ) ) ) ), $D::palette( $P::sanitize( $biz + array( 'colors' => $pick ) ) ) );
	check( 1 === substr_count( $html, 'style="color:#14181f;background-color:#f97316"' ) && false !== strpos( $html, '{"style":{"color":{"background":"#f97316","text":"#14181f"}}}' ) && 1 === substr_count( $html, 'class="wp-block-button is-style-outline"' ), 'M2: sin el constructor, los botones de bloques también llevan ese color' );

	/* ---------------- M3: lo que ya existía no cambia ---------------- */
	$own = array( 'primary' => '#1E3A8A', 'secondary' => '#111827', 'accent' => '#F97316', 'text' => '#1F2933' );
	$wipe();
	$sys = array();
	foreach ( $own as $id => $c ) {
		$sys[] = array( '_id' => $id, 'title' => $id, 'color' => $c );
	}
	$site = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit del sitio' ) );
	update_post_meta( $site, '_elementor_template_type', 'kit' );
	update_post_meta( $site, '_elementor_page_settings', array( 'system_colors' => $sys ) );
	$GLOBALS['options']['elementor_active_kit'] = $site;
	$P::save( $biz );
	$B::run_all( false );
	$r = $B::get();
	check( ! empty( $r['keep_style'] ) && ! in_array( '#F97316', array_column( $solid( $r ), 0 ), true ) && in_array( '#1E3A8A', array_column( $solid( $r ), 0 ), true ), 'M3: un sitio que ya tenía sus colores conserva la regla de siempre en sus botones (' . wp_json_encode( array_column( $solid( $r ), 0 ) ) . ')' );
	$r = $free( $biz + array( 'colors' => $pick ) );
	unset( $r['lively'] );
	$GLOBALS['options']['digitalisimo_ai_site_build'] = $r;
	$old = $B::style( $r, $P::get() );
	check( '#1E3A8A' === strtoupper( $old['palette']['button'] ) && empty( $old['lively'] ), 'M3: a un sitio hecho antes de esta regla no se le cambian los botones al agregarle algo' );
	$r = $free( array( 'giro' => 'entidad', 'clase' => 'institucion', 'colors' => $pick ) + $biz );
	check( ! $B::style( $r, $P::get() )['lively'], 'M3: una entidad pública conserva el contraste reforzado' );

	/* ---------------- H1 y H2: un solo H1 y el idioma ---------------- */
	$r    = $free( $biz + array( 'nivel' => 'detallado' ) );
	$home = (int) $r['pages']['inicio'];
	$GLOBALS['singular'] = $home;
	$GLOBALS['loop']     = true;
	check( 1 === substr_count( get_post( $home )->post_content, '<h1' ), 'H1: la página trae su propio H1' );
	check( false === apply_filters( 'digitalisimo_theme_page_title', true ) && false === apply_filters( 'hello_elementor_page_title', true ), 'H1: el tema no pone encima «Inicio»' );
	check( 'Inicio' === apply_filters( 'the_title', 'Inicio', $home ), 'R1: el título de la página nunca se vacía: un menú, una miga o un widget dentro del bucle lo necesitan (y WordPress guarda el menú)' );
	check( '<h1>Inicio</h1>' === apply_filters( 'render_block_core/post-title', '<h1>Inicio</h1>', array(), (object) array( 'context' => array( 'postId' => $home ) ) ), 'R1: ni el bloque de título' );
	/** Lo que recibe quien visita: la página impresa por un tema, por la puerta de plantilla. */
	$visit = function ( $theme ) use ( $B ) {
		$level = ob_get_level();
		ob_start();
		do_action( 'template_redirect' );
		echo $theme;
		while ( ob_get_level() > $level + 1 ) {
			ob_end_flush();
		}
		return ob_get_clean();
	};
	/** Los H1 que se leen (con texto o con una imagen que lo diga). */
	$h1s = function ( $html ) {
		preg_match_all( '#<h1\b[^>]*>(.*?)</h1>#is', $html, $m );
		return $m[1];
	};
	$body = get_post( $home )->post_content;
	preg_match( '#<h1[^>]*>(.*?)</h1>#s', $body, $own );
	$out = $visit( '<header><ul><li><a href="/">Inicio</a></li></ul></header><nav class="migas">Inicio</nav><h1 class="t">Inicio</h1>' . $body . '<p>Inicio</p>' );
	check( array( $own[1] ) === $h1s( $out ), 'R6: un tema clásico que escribe <h1> con el título: queda uno solo, el de la portada, y ninguno vacío (' . implode( ' | ', $h1s( $out ) ) . ')' );
	check( false !== strpos( $out, '<li><a href="/">Inicio</a></li>' ) && false !== strpos( $out, '<nav class="migas">Inicio</nav>' ) && false !== strpos( $out, '<p>Inicio</p>' ), 'R6: el menú, las migas y lo demás siguen con su título' );
	$out = $visit( '<header><h1 class="site-title"><a href="/">Servicios Rivera</a></h1></header>' . $body );
	check( array( '<a href="/">Servicios Rivera</a>' ) === $h1s( $out ) && 1 === preg_match( '#<h2[^>]*>' . preg_quote( $own[1], '#' ) . '</h2>#', $out ), 'R6: si el tema ya pone otro H1 (el nombre del sitio), se queda el suyo y el de la portada baja a H2' );
	$out = $visit( '<header><h1 class="logo"><img src="l.png" alt="Servicios Rivera"></h1></header><h1>Inicio</h1>' . $body );
	check( 1 === count( $h1s( $out ) ) && false !== strpos( $out, 'class="logo"' ), 'R6: también si ese H1 es el logo' );
	// El logo nunca se quita del encabezado, aunque el H1 de la portada diga lo mismo (textos de base, giro «otro»).
	$h1s_all = function ( $html ) use ( $h1s ) { return array_map( 'trim', array_map( 'wp_strip_all_tags', $h1s( $html ) ) ); };
	$same    = trim( wp_strip_all_tags( $own[1] ) );
	$logo    = '<a href="/"><img src="logo.png" alt="' . $same . '">' . $own[1] . '</a>';
	$out     = $visit( '<header class="site-header"><h1 class="site-title">' . $logo . '</h1></header><main>' . $body . '</main>' );
	check( false !== strpos( $out, '<h1 class="site-title">' . $logo . '</h1>' ), 'S1: el H1 del encabezado que dice lo mismo que la portada conserva su logo, su nombre y su enlace' );
	check( 1 === count( $h1s( $out ) ) && 1 === preg_match( '#<h2[^>]*>' . preg_quote( $own[1], '#' ) . '</h2>#', $out ), 'S1: y el de la portada baja a H2: sigue habiendo uno solo' );
	$out = $visit( '<h1 class="site-title">' . $logo . '</h1>' . $body );
	check( false !== strpos( $out, '<h1 class="site-title">' . $logo . '</h1>' ) && 1 === count( $h1s( $out ) ), 'S1: también en un tema sin <header>' );
	$out = $visit( '<main>' . $body . '</main><footer class="site-footer"><h1 class="pie" data-x="1">' . $logo . '</h1></footer>' );
	check( array( $same ) === $h1s_all( $out ) && strpos( $out, '<h1' ) < strpos( $out, '<footer' ), 'S1: si el pie repite el mismo H1, el título principal es el del contenido' );
	check( false !== strpos( $out, '<div class="pie" data-x="1">' . $logo . '</div></footer>' ), 'S1: y el del pie sólo cambia de etiqueta: mismos atributos, logo y enlace' );
	$out = $visit( $body . '<div id="footer"><div><h1>' . $same . '</h1></div></div>' );
	check( strpos( $out, '<h1' ) < strpos( $out, 'id="footer"' ) && false !== strpos( $out, '<div><div>' . $same . '</div></div>' ), 'S1: igual con un pie hecho con <div>' );
	$out = $visit( '<header class="site-header"><h1 class="site-title">' . $logo . '</h1></header><header class="page-header"><h1 class="t">Inicio</h1></header>' . $body . '<footer><h1>Otro nombre</h1></footer>' );
	check( 1 === count( $h1s( $out ) ) && false !== strpos( $out, $logo ) && false !== strpos( $out, 'Otro nombre' ) && false !== strpos( $out, 'class="t"' ), 'S1: con tres H1 del tema queda uno y nada se pierde' );
	$out = $visit( '<header class="site-header"><h1 class="site-title">Inicio</h1></header>' . $body );
	check( array( 'Inicio' ) === $h1s( $out ), 'S1: el nombre del sitio en el encabezado se ve aunque sea igual al de la página' );
	$out = $visit( '<article><header class="entry-header"><h1 class="entry-title">Inicio</h1></header>' . $body . '</article>' );
	check( array( $own[1] ) === $h1s( $out ) && false !== strpos( $out, '<div class="entry-title" hidden>Inicio</div>' ), 'S1: el título de la página que sólo repite su nombre deja de ser H1 y no se ve encima de la portada, pero no se borra' );
	$svg = '<h1 class="site-title"><a href="/"><svg><style>.a{}</style></svg><!-- logo -->' . $same . '</a></h1>';
	$out = $visit( '<footer>' . $svg . '</footer>' . $body );
	check( false !== strpos( $out, str_replace( array( '<h1', '</h1>' ), array( '<div', '</div>' ), $svg ) ), 'S1: un logo SVG con su estilo dentro queda completo' );
	$t0  = microtime( true );
	$out = $visit( '<script>' . str_repeat( 'var a="<div>";', 100000 ) . '</script>' . str_repeat( '<div class="x">', 200 ) . str_repeat( '<div class="y"><p>z</p></div>', 20000 ) . str_repeat( '</div>', 200 ) . $body . '<footer><h1>' . $logo . '</h1></footer>' );
	check( array( $same ) === $h1s_all( $out ) && false !== strpos( $out, '<footer><div>' ) && microtime( true ) - $t0 < 3, 'S1: una página enorme también, y sin tardar (' . round( microtime( true ) - $t0, 2 ) . ' s)' );
	// Sólo se oculta lo que imprime el tema: un H1 que la persona escribió con el nombre de la página se sigue viendo.
	$page  = get_post( $home );
	$title = '<h1 class="entry-title">Inicio</h1>';
	$mine  = '<h2>Otra cosa</h2><h1 class="mio">Inicio</h1>';
	$page->post_content = $body . $mine;
	$out = $visit( $page->post_content );
	check( array( $own[1] ) === $h1s( $out ) && false === strpos( $out, ' hidden' ) && false !== strpos( $out, '<div class="mio">Inicio</div>' ), 'S4: la persona agrega más abajo un H1 con el nombre de la página: deja de ser H1 y se sigue viendo' );
	$out = $visit( $title . $page->post_content );
	check( array( $own[1] ) === $h1s( $out ) && 1 === substr_count( $out, ' hidden' ) && false !== strpos( $out, '<div class="entry-title" hidden>' ) && false !== strpos( $out, '<div class="mio">Inicio</div>' ), 'S4: si además el tema imprime su título, se oculta sólo el del tema' );
	$page->post_content = $body;
	$out = $visit( $body . '<aside><h1 class="w">Inicio</h1></aside>' );
	check( false === strpos( $out, ' hidden' ) && false !== strpos( $out, '<div class="w">Inicio</div>' ), 'S4: lo que va después de la portada (un widget, un patrón reutilizable) no se oculta' );
	$page->post_content = '<h1 class="uno">Inicio</h1><p>x</p><h1 class="dos">Inicio</h1>'; // La portada dice lo mismo que el nombre, dos veces (Contacto; o escritorio y celular).
	$out = $visit( $page->post_content );
	check( '<h1 class="uno">Inicio</h1><p>x</p><div class="dos">Inicio</div>' === $out, 'S4: el mismo H1 dos veces: el de arriba es el título y ninguno se oculta' );
	$out = $visit( $title . $page->post_content );
	check( '<div class="entry-title" hidden>Inicio</div><h1 class="uno">Inicio</h1><p>x</p><div class="dos">Inicio</div>' === $out, 'S4: con el título del tema encima, sobra sólo ése' );
	$page->post_content = $body;
	// Una página desmedida se entrega como está: mejor dos H1 que quedarse sin memoria.
	foreach ( array( 'etiquetas' => str_repeat( '<div class="y"></div>', 80000 ), 'tamaño' => str_repeat( 'texto ', 700000 ) ) as $what => $fill ) {
		$raw  = $title . $fill . $body;
		$used = memory_get_peak_usage();
		$same_out = $raw === $visit( $raw );
		$used = ( memory_get_peak_usage() - $used ) / 1048576;
		check( $same_out && $used < 32, "S5: con demasiado HTML ({$what}) no se toca ni gasta memoria (" . round( $used ) . ' MB)' );
	}
	$fill = str_repeat( '<div class="y"></div>', 20000 );
	$used = memory_get_peak_usage();
	$out  = $visit( $title . $fill . $body );
	$used = ( memory_get_peak_usage() - $used ) / 1048576;
	check( array( $own[1] ) === $h1s( $out ) && $used < 16, 'S5: una grande pero posible sí se corrige, con poca memoria (' . round( $used ) . ' MB)' );
	$raw = '<script>var t = "<h1>Inicio</h1>";</script><!-- <h1>Inicio</h1> -->' . $body;
	check( $raw === $visit( $raw ), 'R6: lo que dice un script o un comentario no cuenta ni se toca' );
	$GLOBALS['locked'] = true;
	check( true === apply_filters( 'digitalisimo_theme_page_title', true ), 'R5: una página con contraseña conserva el título del tema (quien visita ve el formulario)' );
	check( array( 'Protegido: Inicio' ) === $h1s( $visit( '<h1>Protegido: Inicio</h1><form></form>' ) ), 'R5: y en cualquier otro tema' );
	$GLOBALS['locked'] = false;
	$GLOBALS['posts'][ $home ]->post_content = '<!-- wp:paragraph --><p>Otra cosa</p><!-- /wp:paragraph -->';
	check( true === apply_filters( 'digitalisimo_theme_page_title', true ), 'H1: si la persona quitó ese H1, vuelve el título del tema' );
	$GLOBALS['singular'] = (int) $r['posts'][0];
	check( true === apply_filters( 'digitalisimo_theme_page_title', true ), 'H1: un artículo del blog conserva su título' );
	$other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'De la persona', 'post_content' => '<h1>Hola</h1>' ) );
	$GLOBALS['singular'] = $other;
	check( true === apply_filters( 'digitalisimo_theme_page_title', true ) && 'De la persona' === apply_filters( 'the_title', 'De la persona', $other ) && 'lang="en-US"' === apply_filters( 'language_attributes', 'lang="en-US"' ), 'H1 y H2: una página que no hizo el asistente no cambia en nada' );
	$GLOBALS['singular'] = (int) $r['pages']['contacto'];
	check( 'dir="ltr" lang="es-MX"' === apply_filters( 'language_attributes', 'dir="ltr" lang="en-US"' ) && 'lang="es-MX"' === apply_filters( 'language_attributes', '' ), 'H2: un negocio de México: es-MX, aunque WordPress esté en inglés' );
	check( 'es-MX' === apply_filters( 'digitalisimo_seo_language', 'en-US' ), 'R7: DIGITALÍSIMO SEO recibe ese mismo idioma' );
	$GLOBALS['singular'] = $other;
	check( 'en-US' === apply_filters( 'digitalisimo_seo_language', 'en-US' ), 'R7: y el de WordPress en una página ajena' );
	$GLOBALS['singular'] = (int) $r['pages']['contacto'];
	$P::save( array( 'country' => 'CO' ) );
	check( 'lang="es-CO"' === apply_filters( 'language_attributes', 'lang="es-ES"' ), 'H2: uno de Colombia: es-CO' );
	$GLOBALS['singular'] = 0;

	/* ---------------- H3: títulos ---------------- */
	foreach ( array( $biz, array( 'giro' => 'belleza' ) + $biz, array( 'giro' => 'independiente', 'clase' => 'personal', 'name' => 'Laura Fe' ) + $biz, array( 'giro' => 'ong', 'clase' => 'institucion', 'testimonials' => 'Gracias por todo — Ana' ) + $biz ) as $p ) {
		$r    = $free( $p + array( 'nivel' => 'detallado', 'testimonials' => "Muy bien — Ana\nRápidos — Luis" ) );
		$all  = $P::get();
		$tops = $widgets( (int) $r['footer'] );
		foreach ( $r['pages'] as $page => $id ) {
			$seen = array();
			$last = 0;
			$jump = array();
			foreach ( array_merge( $widgets( (int) $id ), $tops ) as $w ) {
				$tag = 'heading' === $w['type'] ? $w['s']['header_size'] : ( in_array( $w['type'], array( 'icon-box', 'image-box' ), true ) ? $w['s']['title_size'] : '' );
				if ( ! preg_match( '/^h([1-6])$/', $tag, $m ) ) {
					continue;
				}
				if ( $last && (int) $m[1] > $last + 1 ) {
					$jump[] = "h{$last}→{$tag}";
				}
				$last = (int) $m[1];
				if ( 'heading' === $w['type'] && false === strpos( $w['sec'], 'dsw-footer' ) && $last < 3 ) {
					$seen[] = mb_strtolower( $w['s']['title'] );
				}
			}
			check( ! $jump, "H3: {$all['giro']} «{$page}»: los títulos no saltan de nivel (" . implode( ', ', $jump ) . ')' );
			check( count( $seen ) === count( array_unique( $seen ) ), "H3: {$all['giro']} «{$page}»: ningún título se repite (" . implode( ' | ', array_diff_assoc( $seen, array_unique( $seen ) ) ) . ')' );
		}
	}

	/* ---------------- H4: textos alternativos ---------------- */
	$photos = array();
	for ( $i = 1; $i <= 9; $i++ ) {
		$photos[] = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'IMG_' . ( 4820 + $i ), 'post_mime_type' => 'image/jpeg' ) );
	}
	update_post_meta( $photos[0], '_wp_attachment_image_alt', 'Mi equipo frente al taller' );
	$r    = $free( $biz + array( 'images' => $photos ) );
	$alts = array_map( function ( $id ) { return (string) get_post_meta( $id, '_wp_attachment_image_alt', true ); }, $photos );
	check( 'Mi equipo frente al taller' === $alts[0], 'H4: el texto alternativo que escribió la persona no se toca' );
	$bare = array();
	foreach ( $r['pages'] as $page => $id ) {
		foreach ( $widgets( (int) $id ) as $w ) {
			foreach ( array_filter( array_merge( array( $w['s']['image']['id'] ?? 0 ), array_column( $w['s']['wp_gallery'] ?? ( $w['s']['carousel'] ?? array() ), 'id' ) ) ) as $img ) {
				if ( '' === (string) get_post_meta( $img, '_wp_attachment_image_alt', true ) ) {
					$bare[] = $page . ':' . $img;
				}
			}
		}
	}
	check( ! $bare && 4 < count( array_filter( $alts ) ) && ! preg_grep( '/IMG_/', $alts ), 'H4: toda foto que se muestra como imagen lleva texto alternativo y nunca el nombre del archivo (' . implode( ' | ', $alts ) . ' · sin: ' . implode( ', ', $bare ) . ')' );

	/* ---------------- H5: celular ---------------- */
	$head = $widgets( (int) $r['header'] );
	$foot = $widgets( (int) $r['footer'] );
	$nav  = array_values( array_filter( $head, function ( $w ) { return 'nav-menu' === $w['type']; } ) )[0]['s'];
	check( $nav['toggle_size']['size'] * 1.5 >= 44, 'H5: el botón del menú mide 44 px o más' );
	$links = array_filter( $foot, function ( $w ) { return 'icon-list' === $w['type'] && array_filter( array_column( $w['s']['icon_list'], 'link' ) ); } );
	check( $links && ! array_filter( $links, function ( $w ) { return 44 !== ( $w['s']['icon_typography_line_height_mobile']['size'] ?? 0 ) || isset( $w['s']['__globals__']['icon_typography_typography'] ) || ( 'inline' === ( $w['s']['view'] ?? '' ) && $w['s']['space_between_mobile']['size'] < 10 ); } ), 'H5: los enlaces del pie, en renglones de 44 px en el teléfono' );
	$eyes = array_filter( $widgets( (int) $r['pages']['inicio'] ), function ( $w ) { return 'uppercase' === ( $w['s']['typography_text_transform'] ?? '' ) && 'p' === $w['s']['header_size']; } );
	check( $eyes && ! array_filter( $eyes, function ( $w ) { return ( $w['s']['typography_font_size_mobile']['size'] ?? 0 ) < 16; } ), 'H5: la letra más chica, de 16 px en el teléfono' );

	$fallas = (int) ( $GLOBALS['fallas'] ?? 0 );
	$serve( 500 );
	$make( $biz + array( 'nivel' => 'completo' ) );
	$serve( 500 );
	$B::expand( '', true );
	for ( $i = 0, $s = array(); $i < 60 && empty( $s['done'] ); $i++ ) {
		$s = $B::step();
	}
	check( 1 === count( $GLOBALS['bodies'] ) && 0 === strpos( (string) $B::get()['texts']['blog'][0]['titulo'], 'IA ' ) && false !== strpos( strtok( $ask( 0 ), "\n" ), 'blog' ), 'T6: de Completo a Detallado con IA, también los artículos los escribe la IA' );

	/* ---------------- Revisión del 2026-12-26 ---------------- */
	$say = function ( $fn ) use ( $full, $P ) {
		$GLOBALS['bodies'] = array();
		$GLOBALS['http_server'] = function ( $u, $a ) use ( $fn, $full, $P ) {
			$n = count( $GLOBALS['bodies'] );
			$GLOBALS['bodies'][] = json_decode( $a['body'], true );
			$x = $fn( $full( $P::get() ), $n );
			if ( isset( $x['code'] ) ) {
				return $x;
			}
			return array( 'code' => 200, 'body' => json_encode( array( 'content' => array( array( 'type' => 'text', 'text' => is_string( $x ) ? $x : json_encode( $x, JSON_UNESCAPED_UNICODE ) ) ), 'stop_reason' => is_string( $x ) ? 'max_tokens' : 'end_turn', 'usage' => array( 'input_tokens' => 10, 'output_tokens' => 10 ) ) ) );
		};
	};
	$cut = function ( array $j, $part ) { $t = json_encode( $j, JSON_UNESCAPED_UNICODE ); return mb_substr( $t, 0, (int) ( mb_strlen( $t ) * $part ) ); };
	$go  = function () use ( $B ) { for ( $i = 0, $s = array(); $i < 60 && empty( $s['done'] ); $i++ ) { $s = $B::step(); if ( is_wp_error( $s ) ) { return $s; } } return $s; };

	/* R2: lo que quedó de base se mide por lo que de verdad se usó */
	$cases = array(
		'dos artículos en vez de tres'               => array( 'detallado', 'los artículos del blog', function ( $j ) { array_pop( $j['blog'] ); return $j; } ),
		'un artículo con una cifra inventada'        => array( 'detallado', 'los artículos del blog', function ( $j ) { $j['blog'][1]['titulo'] = 'Un boiler de 10 años'; return $j; } ),
		'«Conócenos» sin sus campos'                 => array( 'completo', '«Conócenos»', function ( $j ) { $j['nosotros'] = array( 'nota' => 'x' ); return $j; } ),
		'el texto de «Conócenos», inventado'         => array( 'completo', '«Conócenos»', function ( $j ) { $j['nosotros']['texto'] = 'Más de 500 clientes nos recomiendan.'; return $j; } ),
		'preguntas sin respuesta'                    => array( 'completo', '«Preguntas frecuentes»', function ( $j ) { $j['preguntas']['items'] = array( array( 'pregunta' => '¿Sí?' ) ); return $j; } ),
		'textos para Google de una sola página'      => array( 'completo', 'los textos para Google', function ( $j ) { $j['seo'] = array( 'inicio' => $j['seo']['inicio'] ); return $j; } ),
	);
	foreach ( $cases as $what => $case ) {
		$say( $case[2] );
		list( $s, $r ) = $make( $biz + array( 'nivel' => $case[0] ) );
		check( $case[1] === $s['base_texts'] && false !== strpos( implode( ' ', $s['notes'] ), $case[1] ), "R2: {$what}: se avisa, y sólo de eso (dice «{$s['base_texts']}»)" );
		check( 1 === count( $GLOBALS['bodies'] ), "R2: {$what}: sin pagar otra llamada (la respuesta llegó completa)" );
	}
	$say( function ( $j ) { $j['inicio']['galeria_titulo'] = ''; $j['contacto']['titulo'] = 'Contacto'; return $j; } );
	list( $s ) = $make( $biz + array( 'nivel' => 'completo' ) );
	check( '' === $s['base_texts'], 'R2: el nombre de una sección, o un texto de la IA que coincide con el de base, no es un aviso (' . $s['base_texts'] . ')' );

	/* R3 y R4 */
	$say( function ( $j, $n ) use ( $cut ) { return $n ? array( 'code' => 529, 'body' => '{}' ) : $cut( $j, .6 ); } );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'completo' ) );
	$note = implode( ' ', $s['notes'] );
	$ai   = $from_ai( $r['texts'] );
	check( in_array( 'inicio', $ai, true ) && false === strpos( $note, 'Inicio' ) && false !== strpos( $note, $s['base_texts'] ) && false === strpos( $note, 'usé los textos de base' ), 'R4: si la segunda llamada falla, el aviso nombra sólo lo que falta (' . $note . ')' );
	$GLOBALS['per_day'] = 1;
	delete_transient( 'digitalisimo_ai_asis_day_1_' . gmdate( 'Ymd' ) );
	$say( function ( $j ) use ( $cut ) { return $cut( $j, .6 ); } );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'completo' ) );
	$note = implode( ' ', $s['notes'] );
	check( 1 === count( $GLOBALS['bodies'] ) && false === strpos( $note, 'Inicio' ) && false !== strpos( $note, $s['base_texts'] ) && false !== strpos( $note, 'Ya se usaron todas las llamadas' ), 'R4: lo mismo con el cupo agotado, y dice por qué (' . $note . ')' );
	$GLOBALS['per_day'] = 0;
	foreach ( $r['base_texts'] as $page ) {
		if ( 'seo' !== $page ) {
			$B::edit( array( 'action' => 'text', 'page' => $page, 'field' => 'titulo', 'value' => 'Título mío ' . $page ) );
		}
	}
	$s = $B::summary();
	check( 'los textos para Google' === $s['base_texts'] && false === strpos( implode( ' ', $s['notes'] ), '«' . $P::page_label( 'contacto', $P::get() ) . '»' ), 'R3: al corregir las páginas, la pantalla deja de nombrarlas (' . implode( ' ', $s['notes'] ) . ')' );
	$say( function ( $j ) { $j['nosotros'] = array(); return $j; } );
	$make( $biz + array( 'nivel' => 'completo' ) );
	$B::edit( array( 'action' => 'text', 'page' => 'nosotros', 'field' => 'titulo', 'value' => 'Somos de aquí' ) );
	check( array() === $B::summary()['notes'], 'R3: y sin nada de base no queda aviso' );

	/* R9: contra el fondo claro real */
	$light = function ( array $pal, $lively ) use ( $P ) { return min( $P::contrast( $pal['heading'], $pal['light'] ), $P::contrast( $pal['ink'], $pal['light'] ), $P::contrast( $lively ? $pal['mark'] : $pal['heading'], $pal['light'] ) ); };
	$grey  = array( 'primary' => '#767676', 'secondary' => '#111111', 'accent' => '#E8B04B', 'text' => '#767676' );
	foreach ( array( 'hogar' => $biz, 'entidad' => array( 'giro' => 'entidad', 'clase' => 'institucion' ) + $biz ) as $g => $p ) {
		$pal = $D::palette( $P::sanitize( $p + array( 'colors' => $grey ) ), 0, false );
		check( $light( $pal, 'hogar' === $g ) >= 4.5, "R9: {$g}: títulos, texto y enlaces se leen también sobre el fondo claro (" . round( $light( $pal, 'hogar' === $g ), 2 ) . ')' );
	}
	check( '#767676' === strtoupper( $D::palette( $P::sanitize( $biz + array( 'colors' => $grey ) ), 0, true )['heading'] ), 'R9: en un sitio que ya existía, como estaba' );
	foreach ( array( '#67E8F9', '#F97316', '#0E7C86' ) as $accent ) {
		$quotes = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$r = $free( array( 'name' => 'Servicios R' . $i, 'giro' => 'belleza', 'testimonials' => 'Muy bien — Ana', 'colors' => array( 'accent' => $accent ) + $pick ) + $biz );
			foreach ( $r['pages'] as $id ) {
				foreach ( $widgets( (int) $id ) as $w ) {
					if ( 'icon' === $w['type'] && 'default' === $w['s']['view'] ) {
						$quotes[] = $P::contrast( $hex( $r, $w['s'], 'primary_color' ), $B::style( $r, $P::get() )['palette']['light'] );
					}
				}
			}
		}
		check( $quotes && min( $quotes ) >= 3, "R9: las comillas se ven sobre el fondo claro con {$accent} (" . ( $quotes ? round( min( $quotes ), 2 ) : 'ninguna' ) . ')' );
	}

	/* R10: el hosting corta la espera; la creación sigue en el servidor */
	$tab = array();
	$say( function ( $j, $n ) use ( $B, &$tab ) { if ( ! $n ) { $tab = array( $B::start( true ), $B::step() ); } return $j; } );
	list( $s, $r ) = $make( $biz + array( 'nivel' => 'completo' ) );
	check( is_wp_error( $tab[0] ) && 'digitalisimo_site_busy' === $tab[0]->get_error_code() && is_wp_error( $tab[1] ), 'R10: «Crear» otra vez mientras la IA escribe: no empieza otra' );
	check( 1 === count( $GLOBALS['bodies'] ) && ! empty( $s['done'] ), 'R10: y la primera termina, con una sola llamada' );
	eval( 'class Digi_Req extends WP_REST_Request { private $json; public function __construct( array $json ) { parent::__construct( $json ); $this->json = $json; } public function get_json_params() { return $this->json; } }' ); // phpcs:ignore
	// Otra pestaña guarda otros datos durante la creación: el sitio saldría con el perfil nuevo y las páginas viejas.
	$W     = 'Digitalisimo_AI_Site_Wizard';
	$tab   = array();
	$other = new Digi_Req( array( 'profile' => array( 'name' => 'Otro negocio', 'giro' => 'legal' ) ) );
	$say( function ( $j, $n ) use ( $W, $other, &$tab ) { if ( ! $n ) { $tab[] = $W::rest_profile( $other ); } return $j; } );
	$wipe();
	$P::save( $biz + array( 'nivel' => 'completo' ) );
	$B::start( true );
	$B::step();
	$tab[] = $W::rest_profile( $other ); // Entre un paso y otro, sin nadie con el candado.
	foreach ( $tab as $i => $answer ) {
		check( is_wp_error( $answer ) && 'digitalisimo_site_busy' === $answer->get_error_code() && 409 === $answer->get_error_data()['status'] && false !== strpos( $answer->get_error_message(), 'cuando termine' ), 'S2: ' . ( $i ? 'entre dos pasos' : 'con la IA escribiendo' ) . ', otra pestaña no cambia los datos y se le dice cuándo podrá' );
	}
	check( 2 === count( $tab ) && $biz['name'] === $P::get()['name'] && $biz['giro'] === $P::get()['giro'], 'S2: los datos siguen siendo los de esa creación' );
	$go();
	check( ! is_wp_error( $W::rest_profile( $other ) ) && 'Otro negocio' === $P::get()['name'], 'S2: al terminar sí se guardan' );
	$held = Digitalisimo_AI_Assistant_Guard::lock( $B::LOCK, 60 );
	check( is_wp_error( $W::rest_profile( $other ) ), 'S2: tampoco mientras se publica o se corrige' );
	Digitalisimo_AI_Assistant_Guard::unlock( $held );
	$say( function ( $j ) { return $j; } );
	$wipe();
	$P::save( $biz + array( 'nivel' => 'completo' ) );
	$B::start( true );
	$B::step();
	$B::step();
	$at = $B::get()['cursor'];
	$P::save( $biz + array( 'nivel' => 'completo' ) ); // La pantalla guarda los datos antes de «Crear».
	$s  = $B::start( true );
	check( ! is_wp_error( $s ) && $at === $B::get()['cursor'] && 1 === count( $GLOBALS['bodies'] ), 'R10: «Crear» con los mismos datos y a medias: sigue donde iba (paso ' . $B::get()['cursor'] . ' de ' . $at . ')' );
	$go();
	check( 1 === count( $GLOBALS['bodies'] ), 'R10: sin pagar otra vez los textos (' . count( $GLOBALS['bodies'] ) . ')' );
	$say( function ( $j ) { return $j; } );
	$B::start( true );
	$go();
	check( 1 === count( $GLOBALS['bodies'] ), 'R10: ya terminado, «volver a crear» sí es otra creación' );
	$B::start( true );
	$P::save( array( 'about' => 'Ahora también gas.' ) );
	$B::step();
	$B::start( true );
	check( 0 === $B::get()['cursor'], 'R10: con otros datos se empieza de nuevo' );
	// El hosting mata el proceso con la llamada en curso: la que se perdió cuenta.
	$wipe();
	$P::save( $biz + array( 'nivel' => 'completo' ) );
	$say( function ( $j, $n ) { throw new Exception( 'proceso muerto' ); } );
	$B::start( true );
	$seen = array();
	for ( $i = 0; $i < 4; $i++ ) {
		try {
			$seen[] = $B::step();
		} catch ( Exception $e ) {
			unset( $e );
		}
	}
	$s = $go();
	check( 2 === count( $GLOBALS['bodies'] ) && ! empty( $s['done'] ), 'R10: si el hosting mata el proceso cada vez, nunca hay más de dos llamadas y el sitio se termina (' . count( $GLOBALS['bodies'] ) . ')' );
	check( false !== strpos( implode( ' ', $s['notes'] ), 'La conexión con la IA se cortó' ), 'R10: con los textos de base y dicho (' . implode( ' ', $s['notes'] ) . ')' );
	check( false !== strpos( implode( ' ', $s['notes'] ), 'volver a crear' ), 'S3: en borrador el aviso ofrece volver a crear' );
	$r = $B::get();
	$GLOBALS['options'][ $B::OPTION ]['published'] = time();
	$note = implode( ' ', $B::summary()['notes'] );
	check( false === strpos( $note, 'volver a crear' ) && false !== strpos( $note, 'Pídele al Asistente' ), 'S3: ya publicado sólo remite al Asistente, porque ese botón no está' );
	$GLOBALS['options'][ $B::OPTION ] = $r;
	$say( function ( $j ) { return $j; } );
	$B::expand( '', true );
	$go();
	check( 1 === count( $GLOBALS['bodies'] ), 'R10: una ampliación tiene sus propias dos llamadas' );

	$fallas = (int) ( $GLOBALS['fallas'] ?? 0 );
	echo $fallas ? "{$fallas} con FALLA\n" : "OK: {$checks} comprobaciones de la marca y los textos de «Crear mi sitio»\n";
	exit( $fallas ? 1 : 0 );
}
