<?php
/**
 * Sonda de «Crear mi sitio» (mu-plugin, sólo en Playground).
 * - Nada sale a internet. Lo que va a api.anthropic.com lo contesta la sonda con el formato real de la API:
 *   · la llamada de los textos del sitio (instrucciones «Eres quien redacta los textos del sitio web…») recibe un JSON
 *     de textos con algo inventado a propósito («15 años de experiencia») que el plugin debe cambiar;
 *   · el Asistente: «…página de precios…» pide digitalisimo-ia-site-edit add_page; «…otra foto en el inicio…» pide
 *     image con la última foto; después contesta en una línea.
 *   Cada petición queda resumida en digi_sw_seen (de quién es, cuántas herramientas lleva y si declara las del sitio).
 * - `?digi_sw=login&token=…` inicia la sesión de admin; `nonces` da los del Asistente; `state` devuelve lo creado y los
 *   ajustes del sitio. Un aviso de PHP de IA Tools queda en /digi-sw/php-errors.log.
 */
defined( 'ABSPATH' ) || exit;
const DIGI_SW_DIR = '/digi-sw';

add_filter( 'pre_wp_mail', '__return_true' );
set_error_handler(
	static function ( $no, $message, $file ) {
		if ( false !== strpos( (string) $file, 'digitalisimo.chatbot' ) ) {
			file_put_contents( DIGI_SW_DIR . '/php-errors.log', $no . ' ' . $message . ' @ ' . $file . "\n", FILE_APPEND );
		}
		return false;
	}
);

function digi_sw_reply( array $content, $stop = 'end_turn' ) {
	return array( 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'msg_sw', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5', 'content' => $content, 'stop_reason' => $stop, 'usage' => array( 'input_tokens' => 2000, 'output_tokens' => 900 ) ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( 'api.anthropic.com' !== $host ) {
			return in_array( $host, array( $home, '127.0.0.1', 'localhost' ), true ) ? $pre : new WP_Error( 'digi_sw_offline', 'Sin red en el ensayo.' );
		}
		$body   = json_decode( (string) $args['body'], true );
		$system = is_array( $body['system'] ?? null ) ? implode( "\n", array_column( $body['system'], 'text' ) ) : (string) ( $body['system'] ?? '' );
		$texts  = false !== strpos( $system, 'Eres quien redacta los textos del sitio web' );
		$users  = array();
		$after  = false;
		foreach ( (array) $body['messages'] as $m ) {
			foreach ( (array) $m['content'] as $block ) {
				if ( 'user' === $m['role'] && 'text' === ( $block['type'] ?? '' ) ) {
					$users[] = (string) $block['text'];
					$after   = false;
				}
				if ( 'tool_result' === ( $block['type'] ?? '' ) ) {
					$after = true;
				}
			}
		}
		$names = array_column( (array) ( $body['tools'] ?? array() ), 'name' );
		$seen  = get_option( 'digi_sw_seen', array() );
		$seen[] = array( 'kind' => $texts ? 'textos' : 'asistente', 'tools' => count( $names ), 'site_tools' => array_values( array_intersect( $names, array( 'digitalisimo-ia-site-profile', 'digitalisimo-ia-site-edit', 'digitalisimo-ia-site-publish' ) ) ), 'wizard_rules' => false !== strpos( $system, 'Crear mi sitio paso a paso' ), 'context' => false !== strpos( $system, 'Sitio hecho con «Crear mi sitio»' ), 'last_user' => mb_substr( (string) end( $users ), 0, 80 ) );
		update_option( 'digi_sw_seen', $seen, false );
		if ( $texts ) {
			$json = array(
				'inicio'    => array( 'titulo' => 'Plomería en Torreón sin sorpresas', 'subtitulo' => 'Reparamos fugas e instalamos calentadores. Escríbenos por WhatsApp y te respondemos hoy.', 'boton' => 'Quiero cotizar', 'intro_titulo' => 'Conoce Plomería Hidalgo', 'intro' => 'Con 15 años de experiencia en la ciudad.', 'beneficios' => array( 'Te decimos el precio antes de empezar', 'Atención por WhatsApp', 'Trabajamos en casas y negocios' ), 'cta_titulo' => '¿Tienes una fuga?', 'cta_texto' => 'Mándanos una foto por WhatsApp y te decimos qué necesita.' ),
				'servicios' => array( 'titulo' => 'Lo que arreglamos', 'intro' => 'Trabajos de plomería para casas y negocios.', 'items' => array( array( 'nombre' => 'Reparación de fugas', 'texto' => 'Encontramos la fuga y la reparamos sin romper de más.' ) ) ),
				'contacto'  => array( 'titulo' => 'Hablemos', 'intro' => 'Escríbenos por WhatsApp o llámanos.' ),
				'seo'       => array( 'inicio' => array( 'titulo' => 'Plomería Hidalgo en Torreón', 'descripcion' => 'Reparación de fugas e instalaciones en Torreón. Escríbenos por WhatsApp.' ) ),
			);
			return digi_sw_reply( array( array( 'type' => 'text', 'text' => wp_json_encode( $json, JSON_UNESCAPED_UNICODE ) ) ) );
		}
		$last = strtolower( (string) end( $users ) );
		if ( $after ) {
			return digi_sw_reply( array( array( 'type' => 'text', 'text' => 'Listo, ya quedó en el borrador de tu sitio.' ) ) );
		}
		$ready = json_decode( (string) @file_get_contents( DIGI_SW_DIR . '/ready.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false !== strpos( $last, 'precios' ) ) {
			$input = array( 'action' => 'add_page', 'page' => 'precios', 'texts' => array( 'titulo' => 'Precios', 'items' => array( array( 'nombre' => 'Destape de drenaje', 'precio' => 'Desde $450' ), array( 'nombre' => 'Instalación de calentador', 'precio' => '$1,200' ) ) ) );
		} elseif ( false !== strpos( $last, 'foto' ) ) {
			$input = array( 'action' => 'image', 'page' => 'inicio', 'slot' => 'portada', 'image_id' => (int) end( $ready['photos'] ) );
		} else {
			return digi_sw_reply( array( array( 'type' => 'text', 'text' => 'Dime qué quieres cambiar de tu sitio.' ) ) );
		}
		return digi_sw_reply( array( array( 'type' => 'tool_use', 'id' => 'toolu_' . substr( md5( microtime() ), 0, 16 ), 'name' => 'digitalisimo-ia-site-edit', 'input' => $input ) ), 'tool_use' );
	},
	10,
	3
);

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_GET['digi_sw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_SW_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			wp_send_json( array( 'error' => 'token' ), 403 );
		}
		$what  = sanitize_key( (string) $_GET['digi_sw'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ready = json_decode( (string) @file_get_contents( DIGI_SW_DIR . '/ready.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( 'login' === $what ) {
			wp_set_auth_cookie( (int) $ready['admin'], false );
			wp_send_json( array( 'ok' => true ) );
		}
		if ( 'nonces' === $what ) {
			wp_send_json( array( 'rest' => wp_create_nonce( 'wp_rest' ), 'assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) );
		}
		if ( 'state' === $what ) {
			$build = get_option( 'digitalisimo_ai_site_build', array() );
			$pages = array();
			foreach ( (array) ( $build['pages'] ?? array() ) as $key => $id ) {
				$data          = (string) get_post_meta( $id, '_elementor_data', true );
				$pages[ $key ] = array( 'id' => (int) $id, 'status' => get_post_status( $id ), 'title' => get_the_title( $id ), 'data' => wp_json_encode( json_decode( $data, true ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 'url' => get_permalink( $id ) );
			}
			$kit = (int) get_option( 'elementor_active_kit' );
			wp_send_json(
				array(
					'profile'   => get_option( 'digitalisimo_ai_site_profile' ),
					'build'     => array_diff_key( (array) $build, array( 'texts' => 1, 'previous' => 1 ) ),
					'texts'     => $build['texts'] ?? array(),
					'pages'     => $pages,
					'header'    => array( 'id' => (int) ( $build['header'] ?? 0 ), 'status' => get_post_status( (int) ( $build['header'] ?? 0 ) ), 'conditions' => get_post_meta( (int) ( $build['header'] ?? 0 ), '_elementor_conditions', true ) ),
					'footer'    => array( 'id' => (int) ( $build['footer'] ?? 0 ), 'status' => get_post_status( (int) ( $build['footer'] ?? 0 ) ) ),
					'options'   => array( 'blogname' => get_option( 'blogname' ), 'blogdescription' => get_option( 'blogdescription' ), 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => (int) get_option( 'page_on_front' ), 'custom_logo' => (int) get_theme_mod( 'custom_logo' ), 'menus' => get_theme_mod( 'nav_menu_locations' ) ),
					'kit'       => $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : null,
					'seo'       => array_intersect_key( (array) get_option( 'digitalisimo_integrations_options', array() ), array_flip( array( 'seo_organization_name', 'seo_logo', 'seo_default_image', 'seo_local_enabled', 'seo_local_type', 'seo_local_city', 'seo_local_phone', 'seo_social_profiles', 'seo_title_home', 'seo_description_home' ) ) ),
					'seen'      => get_option( 'digi_sw_seen', array() ),
					'published' => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' AND post_status = 'publish'" ),
					'ready'     => $ready,
				)
			);
		}
	}
);
