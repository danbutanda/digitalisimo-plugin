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
 *   T6  «Ampliar sitio web» con IA sólo pide lo nuevo.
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

	$fallas = (int) ( $GLOBALS['fallas'] ?? 0 );
	echo $fallas ? "{$fallas} con FALLA\n" : "OK: {$checks} comprobaciones de la marca y los textos de «Crear mi sitio»\n";
	exit( $fallas ? 1 : 0 );
}
