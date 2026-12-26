<?php
/**
 * Sonda (mu-plugin) de ia-classic-style.sh: el modelo SIMULADO (`digitalisimo_ai_assistant_pre_model`; ninguna llamada sale
 * a una API) y el corte. Según lo que escribe la persona, el modelo intenta primero la vía que no sirve
 * (manage-elements sobre el menú clásico) y, con la respuesta del sitio, sigue por classic-content. Con la opción
 * `digi_corte` en `antes` o `despues`, el proceso muere a mitad de guardar la cabecera, como un «Maximum execution time».
 */
defined( 'ABSPATH' ) || exit;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) { return new WP_Error( 'digi_sin_red', 'Sin red en la prueba: ' . $url ); }, 1, 3 );
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) {
	$head = (int) ( json_decode( (string) file_get_contents( '/digi-estilo/ready.json' ), true )['cabecera'] ?? 0 );
	$ask  = '';
	$got  = array();
	foreach ( (array) $request['messages'] as $m ) {
		if ( 'user' === $m['role'] && ! preg_match( '/^\s*s[ií]\s*$/iu', (string) $m['text'] ) ) {
			$ask = (string) $m['text'];
			$got = array();
		} elseif ( 'tool' === $m['role'] ) {
			$got[] = (array) json_decode( (string) $m['content'], true );
		}
	}
	file_put_contents( '/digi-estilo/modelo.jsonl', wp_json_encode( array( 'pide' => $ask, 'ultimo' => end( $got ) ), JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND );
	$call  = function ( $name, array $input ) { return array( 'text' => 'Voy.', 'calls' => array( array( 'id' => 'toolu_' . wp_generate_password( 8, false ), 'name' => $name, 'input' => $input ) ) ); };
	$style = function ( array $changes ) use ( $call, $head ) { return $call( 'digitalisimo-ia-classic-content', array( 'action' => 'style', 'post_id' => $head, 'element_id' => 'menu001', 'changes' => $changes ) ); };
	if ( false !== strpos( $ask, 'menú en una línea' ) ) {
		switch ( count( $got ) ) {
			case 0:
				return $call( 'digitalisimo-manage-elements', array( 'post_id' => $head, 'operations' => array( array( 'action' => 'update', 'element_id' => 'menu001', 'style' => 'font-size: 13px;' ) ) ) );
			case 1:
				return $call( 'digitalisimo-ia-classic-content', array( 'action' => 'read_style', 'post_id' => $head, 'element_id' => 'menu001' ) );
			case 2:
				return $style( array( array( 'key' => 'menu_nowrap', 'value' => true ), array( 'key' => 'menu_typography_font_size', 'value' => '13px' ), array( 'key' => 'menu_typography_font_size', 'value' => '15px', 'device' => 'mobile' ), array( 'key' => 'padding_horizontal_menu_item', 'value' => '7px' ) ) );
		}
		return 'Menú cambiado.';
	}
	if ( preg_match( '/letra de (\d+)/', $ask, $m ) ) {
		return $got ? 'Terminé.' : $style( array( array( 'key' => 'menu_typography_font_size', 'value' => $m[1] . 'px' ) ) );
	}
	return 'Listo.';
}, 10, 2 );
$digi_morir = function ( $when, $key ) {
	if ( '_elementor_data' === $key && $when === get_option( 'digi_corte' ) ) {
		delete_option( 'digi_corte' );
		echo "\n<br />\n<b>Fatal error</b>:  Maximum execution time of 30 seconds exceeded\n";
		exit;
	}
};
add_filter( 'update_post_metadata', function ( $check, $id, $key ) use ( $digi_morir ) { $digi_morir( 'antes', $key ); return $check; }, 1, 3 );
add_action( 'updated_post_meta', function ( $mid, $id, $key ) use ( $digi_morir ) { $digi_morir( 'despues', $key ); }, 1, 3 );
add_action( 'rest_api_init', function () {
	register_rest_route( 'digi-prueba/v1', '/corte', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $r ) { update_option( 'digi_corte', (string) $r['cuando'], false ); return array( 'ok' => true ); } ) );
	// El menú sin botón en celular, con «Una sola línea» encendida o no (y como estaba, sin `boton`).
	register_rest_route( 'digi-prueba/v1', '/menu', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $r ) {
		$id   = (int) json_decode( (string) file_get_contents( '/digi-estilo/ready.json' ), true )['cabecera'];
		$data = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
		$set  = &$data[0]['elements'][1]['settings'];
		$set['dropdown']    = (string) $r['boton'];
		$set['menu_nowrap'] = (string) $r['linea'];
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		delete_post_meta( $id, '_elementor_element_cache' );
		// En la página y no en un archivo: el servidor de Playground contesta 500 a la hoja recién regenerada.
		update_option( 'elementor_css_print_method', 'internal' );
		\Elementor\Core\Files\CSS\Post::create( $id )->delete();
		return array( 'ok' => true );
	} ) );
	// Con los controles reales: cada pieza clásica del sitio da sus ajustes de diseño sin nada prohibido.
	register_rest_route( 'digi-prueba/v1', '/controles', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function () {
		wp_set_current_user( 1 );
		ini_set( 'memory_limit', '1024M' );
		$out = array( 'widgets' => 0, 'ajustes' => 0, 'mal' => array() );
		$all = array_map( function ( $n ) { return array( 'elType' => 'widget', 'widgetType' => $n, 'settings' => array() ); }, array_keys( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() ) );
		foreach ( array_merge( $all, array( array( 'elType' => 'container', 'settings' => array() ), array( 'elType' => 'section', 'settings' => array() ), array( 'elType' => 'column', 'settings' => array() ) ) ) as $el ) {
			$type = $el['widgetType'] ?? $el['elType'];
			if ( 0 === strpos( $type, 'e-' ) || false !== strpos( $type, 'global' ) ) {
				continue;
			}
			$fields = Digitalisimo_AI_Classic_Style::fields( $el );
			if ( is_wp_error( $fields ) ) {
				if ( 'digitalisimo_ia_classic_content_atomic' !== $fields->get_error_code() ) {
					$out['mal'][] = $type . ': ' . $fields->get_error_message();
				}
				continue;
			}
			++$out['widgets'];
			$out['ajustes'] += count( $fields );
			try {
				Digitalisimo_AI_Classic_Style::rows( $el, $fields );
			} catch ( Throwable $e ) {
				$out['mal'][] = $type . ': ' . $e->getMessage() . ' ' . basename( $e->getFile() ) . ':' . $e->getLine();
			}
			foreach ( $fields as $name => $f ) {
				if ( ( 'advanced' === $f['control']['tab'] && ! in_array( $name, Digitalisimo_AI_Classic_Style::BASE, true ) ) || preg_match( '/css|class|attribut|html_tag|script/', $name ) || ! in_array( $f['control']['type'], Digitalisimo_AI_Classic_Style::TYPES, true ) ) {
					$out['mal'][] = $type . '.' . $name;
				}
			}
		}
		return $out;
	} ) );
} );
