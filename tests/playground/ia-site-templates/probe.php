<?php
/**
 * Sonda del ensayo de plantillas (mu-plugin que instala setup.php). Una ruta REST con el token del arnés (cabecera
 * X-Digi-Tpl), como la administradora: POST /digi-tpl/v1/paso con `paso`:
 *   preparar    páginas, entradas, categorías y las plantillas de partida (con su texto de marca para reconocerlas)
 *   mensaje     una vuelta del chat por las rutas del Asistente: el modelo (simulado) pide `llamada`; devuelve la tarjeta
 *   respuesta   la persona dice sí o no a esa tarjeta
 *   mcp         una herramienta como cliente externo; con `confirmar`, también la segunda llamada
 *   peso        lo que pesa la definición de cada herramienta que ve el modelo
 *   foto        todo lo que hay guardado de las plantillas y del registro de condiciones, para comparar antes y después
 *   hacer       lo que otra persona haría entretanto (`que`)
 */
defined( 'ABSPATH' ) || exit;
@ini_set( 'memory_limit', '1024M' ); // phpcs:ignore

add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
	if ( in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ) {
		return $pre;
	}
	// Lo que WordPress y el Asistente consultan por su cuenta (versiones nuevas, el proveedor de IA) no es de esta herramienta.
	if ( ! in_array( $host, array( 'api.wordpress.org', 'api.anthropic.com' ), true ) ) {
		@file_put_contents( '/digi-tpl/llamadas-fuera.log', $host . "\n", FILE_APPEND );
	}
	return new WP_Error( 'digi_tpl_offline', 'El ensayo no sale a internet.' );
}, 1, 3 );

$GLOBALS['digi_tpl_errors'] = array();
set_error_handler( function ( $no, $text, $file = '', $line = 0 ) { // phpcs:ignore
	if ( ( error_reporting() & $no ) && ! ( $no & ( E_DEPRECATED | E_USER_DEPRECATED ) ) && preg_match( '#digitalisimo#', $file ) ) {
		$GLOBALS['digi_tpl_errors'][] = $text . ' @ ' . basename( $file ) . ':' . $line;
	}
	return false;
} );

/** «restringida»: administra el sitio pero no tiene HTML libre, como en una red o con DISALLOW_UNFILTERED_HTML. */
add_filter( 'map_meta_cap', function ( $caps, $cap, $user ) {
	$who = 'unfiltered_html' === $cap ? get_userdata( (int) $user ) : null;
	return $who && 'restringida' === $who->user_login ? array( 'do_not_allow' ) : $caps;
}, 10, 3 );

/** Deja rastro cada vez que corre: antes del sí no debe correr nunca. */
add_shortcode( 'digi_tpl_rastro', function () { update_option( 'digi_tpl_rastro', 1 + (int) get_option( 'digi_tpl_rastro', 0 ), false ); return 'corrió'; } );

add_action( 'rest_api_init', function () {
	register_rest_route( 'digi-tpl/v1', '/paso', array(
		'methods'             => 'POST',
		'callback'            => 'digi_tpl_step',
		'permission_callback' => function ( WP_REST_Request $r ) {
			$token = trim( (string) @file_get_contents( '/digi-tpl/token.txt' ) );
			if ( '' === $token || ! hash_equals( $token, (string) $r->get_header( 'x-digi-tpl' ) ) ) {
				return false;
			}
			$as = (string) $r->get_param( 'como' );
			wp_set_current_user( '' === $as ? 1 : (int) ( get_user_by( 'login', $as )->ID ?? 0 ) );
			return true;
		},
	) );
} );

function digi_tpl_w( $type, array $set, array $kids = array() ) { return array( 'id' => substr( md5( uniqid( '', true ) ), 0, 7 ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => $kids ); }
function digi_tpl_box( array $kids, array $set = array() ) { return array( 'id' => substr( md5( uniqid( '', true ) ), 0, 7 ), 'elType' => 'container', 'settings' => $set, 'elements' => $kids, 'isInner' => false ); }

/** Una página o plantilla hecha con el constructor de verdad. */
function digi_tpl_doc( $kind, $title, array $tree, $status = 'publish', $conditions = null, $date = '' ) {
	$lib = 'wp-page' !== $kind;
	$id  = wp_insert_post( array( 'post_type' => $lib ? 'elementor_library' : 'page', 'post_status' => $status, 'post_title' => $title, 'post_author' => 1 ) + ( $date ? array( 'post_date' => $date ) : array() ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', $kind );
	$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
	$doc->save( array( 'elements' => $tree ) );
	if ( null !== $conditions ) {
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $id, array_map( function ( $c ) { return explode( '/', $c ); }, $conditions ) );
	}
	return $id;
}

function digi_tpl_prepare() {
	// De una corrida anterior en el mismo sitio (HOLD=1).
	foreach ( get_posts( array( 'post_type' => array( 'elementor_library', 'page', 'post' ), 'post_status' => array( 'any', 'trash' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
		if ( 'kit' !== get_post_meta( $old, '_elementor_template_type', true ) ) {
			wp_delete_post( $old, true );
		}
	}
	delete_option( 'digitalisimo_ai_site_templates_changes' );
	$had = get_term_by( 'name', 'Noticias', 'category' );
	if ( $had ) {
		wp_delete_term( $had->term_id, 'category' );
	}
	$text = function ( $t ) { return digi_tpl_w( 'heading', array( 'title' => $t ) ); };
	$logo = wp_insert_attachment( array( 'post_title' => 'logo', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), wp_upload_dir()['basedir'] . '/logo.png' );
	$cat  = wp_insert_term( 'Noticias', 'category' )['term_id'];
	$out  = array( 'cat' => $cat );
	$out['inicio']   = digi_tpl_doc( 'wp-page', 'Inicio', array( digi_tpl_box( array( $text( 'Texto de inicio' ) ) ) ) );
	$out['contacto'] = digi_tpl_doc( 'wp-page', 'Contacto', array( digi_tpl_box( array( $text( 'Texto de contacto' ) ) ) ) );
	$out['noticia']  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Una noticia', 'post_content' => 'TEXTO DE LA NOTICIA', 'post_category' => array( $cat ), 'post_author' => 1 ) );
	$out['otra']     = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Otra entrada', 'post_content' => 'TEXTO DE LA OTRA', 'post_author' => 1 ) );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $out['inicio'] );
	$out['principal'] = digi_tpl_doc( 'header', 'Principal', array( digi_tpl_box( array( digi_tpl_w( 'image', array( 'image' => array( 'id' => $logo, 'url' => 'http://127.0.0.1/logo.png' ) ) ), $text( 'CABECERA PRINCIPAL' ) ) ) ), 'publish', array( 'include/general' ), '2026-01-10 10:00:00' );
	$out['pie']       = digi_tpl_doc( 'footer', 'Pie general', array( digi_tpl_box( array( $text( 'PIE GENERAL' ) ) ) ), 'publish', array( 'include/general' ), '2026-01-10 10:00:00' );
	$out['campana']   = digi_tpl_doc( 'header', 'Campaña', array( digi_tpl_box( array( digi_tpl_w( 'image', array( 'image' => array( 'id' => $logo, 'url' => 'http://127.0.0.1/logo.png' ) ) ), $text( 'CABECERA CAMPANA' ) ) ) ), 'draft' );
	$out['pelona']    = digi_tpl_doc( 'header', 'Sin logo', array( digi_tpl_box( array( $text( 'CABECERA PELONA' ) ) ) ), 'draft', array( 'include/general' ) );
	$out['guion']     = digi_tpl_doc( 'footer', 'Pie con guion', array( digi_tpl_box( array( $text( 'PIE CON GUION' ), digi_tpl_w( 'html', array( 'html' => '<script>window.medir=1</script>' ) ), digi_tpl_w( 'shortcode', array( 'shortcode' => '[digi_tpl_rastro]' ) ) ) ) ), 'draft', array( 'include/singular/page' ) );
	foreach ( array( 'autora' => 'author', 'editora' => 'editor', 'restringida' => 'administrator' ) as $login => $role ) {
		wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@ejemplo.test', 'display_name' => ucfirst( $login ), 'role' => $role ) );
	}
	if ( class_exists( 'WooCommerce', false ) ) {
		WC_Install::create_pages();
		$one = new WC_Product_Simple();
		$one->set_name( 'Martillo' );
		$one->set_regular_price( '100' );
		$out['producto'] = $one->save();
		$out['tienda']   = wc_get_page_id( 'shop' );
	}
	delete_option( 'digi_tpl_rastro' );
	return $out;
}

/** Todo lo guardado de las plantillas, menos lo que se calcula solo. */
function digi_tpl_photo() {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type IN ('elementor_library','page') ORDER BY ID", ARRAY_A ) as $row ) { // phpcs:ignore
		$meta = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_key, meta_id", $row['ID'] ), ARRAY_A ) as $m ) { // phpcs:ignore
			if ( ! preg_match( '/^_elementor_(css|page_assets|element_cache|controls_usage|migrations_state)|_edit_l|_cache$/', $m['meta_key'] ) ) {
				$meta[ $m['meta_key'] ][] = $m['meta_value'];
			}
		}
		$out[ $row['ID'] ] = array_diff_key( $row, array( 'comment_count' => 1 ) ) + array( 'meta' => $meta );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'elementor_pro_theme_builder_conditions', 'options' );
	return array( 'plantillas' => $out, 'registro' => get_option( 'elementor_pro_theme_builder_conditions' ), 'rastro' => (int) get_option( 'digi_tpl_rastro', 0 ), 'fuera' => (string) @file_get_contents( '/digi-tpl/llamadas-fuera.log' ) );
}

function digi_tpl_step( WP_REST_Request $r ) {
	$step = (string) $r->get_param( 'paso' );
	$out  = array();
	if ( 'preparar' === $step ) {
		$out = digi_tpl_prepare();
	} elseif ( 'foto' === $step ) {
		$out = digi_tpl_photo();
	} elseif ( 'peso' === $step ) {
		$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
		$weigh   = function ( array $tools ) { $sum = array(); foreach ( Digitalisimo_AI_Assistant_Tools::definitions( $tools ) as $one ) { $sum[ $one['name'] ] = strlen( (string) wp_json_encode( $one ) ); } return $sum; };
		$out     = array( 'todas' => $weigh( $catalog ), 'chat' => array_sum( $weigh( Digitalisimo_AI_Assistant_Tools::offered( $catalog, true ) ) ), 'largo' => mb_strlen( wp_get_ability( 'digitalisimo-ia/site-templates' )->get_description() ) );
	} elseif ( 'mcp' === $step ) {
		$tool = wp_get_ability( (string) ( $r->get_param( 'herramienta' ) ?: 'digitalisimo-ia/site-templates' ) );
		$in   = (array) $r->get_param( 'entrada' );
		$res  = $tool->execute( $in );
		if ( is_array( $res ) && ! empty( $res['needs_confirmation'] ) ) {
			$out['primera'] = array_intersect_key( $res, array_flip( array( 'text', 'final', 'done' ) ) );
			$res            = $r->get_param( 'confirmar' ) ? $tool->execute( $in + array( 'confirm_code' => $res['confirm_code'] ) ) : $res;
		}
		$out += is_wp_error( $res ) ? array( 'error' => $res->get_error_message(), 'codigo' => $res->get_error_code() ) : array( 'ok' => $res );
	} elseif ( 'hacer' === $step ) {
		$id = (int) $r->get_param( 'id' );
		switch ( (string) $r->get_param( 'que' ) ) {
			case 'renombrar':
				wp_update_post( array( 'ID' => $id, 'post_title' => (string) $r->get_param( 'valor' ) ) );
				break;
			case 'condiciones':
				\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $id, array_map( function ( $c ) { return explode( '/', $c ); }, (array) $r->get_param( 'valor' ) ) );
				break;
			case 'pendiente':
				// Un cambio de esta persona guardado sin publicar.
				sleep( 1 );
				$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $id, get_current_user_id() );
				\Elementor\Core\Utils\Document\Document_Mutator::instance()->save_as_draft( $doc, json_decode( str_replace( 'CABECERA PRINCIPAL', 'CABECERA PENDIENTE', wp_json_encode( $doc->get_elements_data() ) ), true ), true );
				break;
			case 've_pendiente':
				$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $id, get_current_user_id() );
				$out = array( 've' => false !== strpos( wp_json_encode( $doc->get_elements_data() ), 'PENDIENTE' ) );
				break;
			case 'sucia':
				// Una plantilla con lo que el saneado de WordPress quitaría: un mapa, un guion, un formulario y CSS con «>».
				$raw = '<iframe src="https://mapa.test/x"></iframe><script>window.medir=1</script><form action="/x"><input name="a"></form> TEXTO';
				$id  = digi_tpl_doc( (string) ( $r->get_param( 'tipo' ) ?: 'footer' ), (string) $r->get_param( 'valor' ), array( digi_tpl_box( array( digi_tpl_w( 'heading', array( 'title' => 'PIE SUCIO' ) ), digi_tpl_w( 'html', array( 'html' => $raw ) ) ) ) ), (string) ( $r->get_param( 'estado' ) ?: 'draft' ), array( 'include/singular/page/' . (int) $r->get_param( 'pagina' ) ), '2025-05-05 10:00:00' );
				$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => $raw, 'post_excerpt' => $raw ), array( 'ID' => $id ) );
				update_post_meta( $id, '_elementor_page_settings', array( 'custom_css' => '.menu > li{color:red}' ) );
				clean_post_cache( $id );
				$out = array( 'id' => $id );
				break;
			case 'plantilla':
				$out = array( 'id' => digi_tpl_doc( (string) $r->get_param( 'tipo' ), (string) $r->get_param( 'valor' ), (array) $r->get_param( 'arbol' ), (string) ( $r->get_param( 'estado' ) ?: 'draft' ), (array) $r->get_param( 'lugares' ) ) );
				if ( $r->get_param( 'ajustes' ) ) {
					update_post_meta( $out['id'], '_elementor_page_settings', (array) $r->get_param( 'ajustes' ) );
				}
				break;
			case 'usos':
				// Cada vía por la que una plantilla o una ventana sale en otro lado, con lo que guarda el constructor de verdad.
				$sec = (int) $r->get_param( 'seccion' );
				$url = '#elementor-action%3Aaction%3Dpopup%3Aopen%26settings%3D' . rawurlencode( base64_encode( wp_json_encode( array( 'id' => (string) $id, 'toggle' => false ) ) ) );
				$put = function ( $name, $type, $set ) { return digi_tpl_doc( 'wp-page', $name, array( digi_tpl_box( array( digi_tpl_w( $type, $set ) ) ) ) ); };
				$out['widget'] = $put( 'Con widget', 'template', array( 'template_id' => (string) $sec ) );
				$out['corto']  = $put( 'Con corto', 'shortcode', array( 'shortcode' => '[elementor-template css="true" id="' . $sec . '"]' ) );
				$out['enlace'] = $put( 'Con enlace', 'button', array( 'text' => 'Abre', 'link' => array( 'url' => $url ) ) );
				$menu = wp_create_nav_menu( 'Arriba ' . wp_rand() );
				wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Abrir', 'menu-item-url' => $url, 'menu-item-status' => 'publish' ) );
				update_option( 'widget_elementor-library', array( 2 => array( 'title' => '', 'template_id' => (string) $sec ), '_multiwidget' => 1 ) );
				$bars = wp_get_sidebars_widgets();
				$bars['sidebar-1'] = array( 'elementor-library-2' );
				wp_set_sidebars_widgets( $bars );
				if ( class_exists( 'WooCommerce', false ) ) {
					// Sin guardarlo por el constructor: al hacerlo pinta el carrito, que en esta ruta no existe.
					$out['carrito'] = $put( 'Con carrito', 'heading', array( 'title' => 'x' ) );
					update_post_meta( $out['carrito'], '_elementor_data', wp_slash( wp_json_encode( array( digi_tpl_box( array( digi_tpl_w( 'woocommerce-cart', array( 'additional_template_switch' => 'active', 'additional_template_select' => (string) $sec ) ) ) ) ) ) ) );
				}
				break;
			case 'recien':
				$out = array( 'pendiente' => 0 );
				sleep( 1 );
				$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
				$out['pendiente'] = $doc->get_autosave( get_current_user_id(), true )->get_post()->ID;
				\Elementor\Plugin::$instance->documents->get( $out['pendiente'], false )->save( array( 'elements' => $doc->get_elements_data(), 'settings' => array( 'post_status' => 'autosave' ) + (array) $r->get_param( 'ajustes' ) ) );
				break;
			case 'editor':
				$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $id, get_current_user_id() );
				$out = array( 'ancho' => $doc->get_settings( 'width' )['size'] ?? null );
				break;
			case 'blog':
				$out = array( 'id' => digi_tpl_doc( 'wp-page', 'Novedades', array( digi_tpl_box( array( digi_tpl_w( 'heading', array( 'title' => 'x' ) ) ) ) ) ) );
				update_option( 'page_for_posts', $out['id'] );
				break;
			case 'abrir':
				update_post_meta( $id, '_edit_lock', time() . ':' . (int) get_user_by( 'login', 'editora' )->ID );
				break;
			case 'cerrar':
				delete_post_meta( $id, '_edit_lock' );
				break;
			case 'pagina':
				$out = array( 'id' => digi_tpl_doc( 'wp-page', (string) $r->get_param( 'valor' ), (array) $r->get_param( 'arbol' ) ) );
				break;
			case 'arbol':
				$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $id, get_current_user_id() );
				$out = array( 'arbol' => $doc->get_elements_data() );
				break;
			case 'exportar':
				$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
				$d   = $doc->get_export_data();
				$out = array( 'json' => wp_json_encode( array( 'content' => $d['content'], 'page_settings' => $d['settings'], 'version' => '0.4', 'title' => get_the_title( $id ), 'type' => $doc->get_name() ) ) );
				break;
		}
	} elseif ( 'mensaje' === $step || 'respuesta' === $step ) {
		$call   = (array) $r->get_param( 'llamada' );
		$script = 'mensaje' === $step ? array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_' . wp_generate_password( 8, false ), 'name' => (string) ( $call['name'] ?? 'digitalisimo-ia-site-templates' ), 'input' => (array) $call['input'] ) ) ), 'Listo.' ) : array( 'Listo.' );
		$GLOBALS['digi_tpl_script'] = $script;
		add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['digi_tpl_tools'] = array_column( $request['tools'], 'name' ); return $GLOBALS['digi_tpl_script'] ? array_shift( $GLOBALS['digi_tpl_script'] ) : 'Listo.'; }, 10, 2 );
		add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
		$route = '';
		foreach ( array_keys( rest_get_server()->get_routes() ) as $path ) {
			$route = preg_match( 'mensaje' === $step ? '#/assistant/message$#' : '#/assistant/confirm$#', $path ) ? $path : $route;
		}
		$req = new WP_REST_Request( 'POST', $route );
		$req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$req->set_header( 'X-Digitalisimo-Assistant', wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) );
		$req->set_body_params( 'mensaje' === $step ? array( 'message' => (string) ( $r->get_param( 'dice' ) ?: 'Hazlo, por favor' ) ) + ( $r->get_param( 'conversacion' ) ? array( 'conversation' => (int) $r->get_param( 'conversacion' ) ) : array() ) : array( 'conversation' => (int) $r->get_param( 'conversacion' ), 'action' => (string) $r->get_param( 'accion' ), 'decision' => (string) $r->get_param( 'decision' ), 'explicit' => (string) $r->get_param( 'casilla' ) ) );
		$res  = rest_do_request( $req );
		$data = $res->get_data();
		$out  = array( 'http' => $res->get_status(), 'crudo' => isset( $data['events'] ) ? null : $data, 'herramientas' => $GLOBALS['digi_tpl_tools'] ?? array() );
		foreach ( (array) ( $data['events'] ?? array() ) as $e ) {
			if ( 'conversation' === ( $e['type'] ?? '' ) ) {
				$out['conversacion'] = $e['id'];
			} elseif ( 'confirm' === ( $e['type'] ?? '' ) ) {
				$out['tarjeta'] = array_intersect_key( $e['action'], array_flip( array( 'id', 'text', 'ack', 'final', 'details', 'kind' ) ) );
			} elseif ( 'tool' === ( $e['type'] ?? '' ) ) {
				$out['resultado'] = array( 'estado' => $e['message']['status'], 'clase' => $e['message']['kind'], 'detalle' => $e['message']['detail'], 'datos' => json_decode( (string) $e['message']['detail'], true ) );
			}
		}
	}
	return $out + array( 'php' => array_values( array_unique( $GLOBALS['digi_tpl_errors'] ) ) );
}
