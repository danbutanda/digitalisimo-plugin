<?php
namespace Digitalisimo\Elements\Legacy;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-porto.php';

/**
 * Cero rastro en un sitio ya convertido desde Porto (decisión del dueño del 2026-12-03): renombra lo que dejó una
 * conversión de Migración 1.0.48 o anterior, con respaldo y «Deshacer». Nunca corre sola: la pide el administrador
 * desde «Migrar a DIGITALÍSIMO», por WP-CLI (`wp digitalisimo-migration --porto --rename [--dry-run]` y
 * `--porto --rename-undo`) o por MCP (`digitalisimo-migration/porto-rename`, acciones scan, apply y undo).
 *
 * Lo que cambia:
 * - los títulos «Cabecera (desde Porto)», «Tienda…», «Producto…», «Pie…» y «Carruseles y buscador (desde Porto)» de lo
 *   que creó la conversión (marca MADE) pasan a los neutros de ahora;
 * - las clases `digi-porto-*` (y `--digi-porto-slide`) pasan a `digi-tema-*` en el contenido de los documentos, en las
 *   plantillas, en el fragmento de JS y en el CSS del kit, y los comentarios y marcas del bloque del kit pasan a los
 *   de ahora; el CSS adicional del Personalizador pierde la nota «(Porto)»;
 * - STATE y la opción de las tarjetas guardan el prefijo neutro, así que lo que se vuelva a escribir e imprimir sale
 *   con él (Porto::class_prefix()).
 *
 * Respaldo: antes de tocar un documento se guarda su título, su contenido, su código y su huella en la meta
 * BACKUP_META; el kit, el CSS adicional y las dos opciones, en la opción LOG, que se escribe antes que nada. «Deshacer»
 * deja todo como estaba y borra el respaldo. Mientras haya un respaldo no se renombra otra vez.
 */
final class Porto_Rename {
	const LOG         = 'digitalisimo_porto_rename';
	const BACKUP_META = '_digitalisimo_porto_rename_backup';
	const ACTION      = 'digitalisimo_porto_rename';
	const ABILITY     = 'digitalisimo-migration/porto-rename';
	const CATEGORY    = 'digitalisimo-migration';

	/** Títulos de antes → los de ahora (los que pone Porto::apply_site() desde 1.0.49). */
	const TITLES = array(
		'Cabecera (desde Porto)'              => 'Cabecera migrada',
		'Tienda (desde Porto)'                => 'Tienda migrada',
		'Producto (desde Porto)'              => 'Producto migrado',
		'Pie (desde Porto)'                   => 'Pie migrado',
		'Carruseles y buscador (desde Porto)' => 'Carruseles y buscador migrados',
	);

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_ability' ) );
	}

	/**
	 * Pura: un texto (contenido JSON, CSS o JS) con las clases, comentarios y marcas de antes → los de ahora. Lo que no
	 * escribió la conversión (el texto del cliente) no cambia salvo una clase `digi-porto-` suya, que es de la conversión.
	 */
	public static function map_text( $text ) {
		$text = str_replace(
			array(
				Porto::LEGACY_CSS_BEGIN,
				Porto::LEGACY_CSS_END,
				'/* DIGITALÍSIMO Migración: carruseles de Porto, buscador como icono, barra de la tienda */',
				'/* Carruseles de sección de Porto (DIGITALÍSIMO Migración).',
				'/* Utilidades de Porto y mosaico de categorías (DIGITALÍSIMO Migración) */',
				'/* Fuentes propias de Porto (Redux), con los archivos de este sitio */',
				Porto::LEGACY_CLS,
			),
			array(
				Porto::CSS_BEGIN,
				Porto::CSS_END,
				'/* DIGITALÍSIMO Migración: carruseles, buscador como icono, barra de la tienda */',
				'/* Carruseles de sección (DIGITALÍSIMO Migración).',
				'/* Utilidades de espaciado y mosaico de categorías (DIGITALÍSIMO Migración) */',
				'/* Fuentes propias del tema anterior, con los archivos de este sitio */',
				Porto::CLS,
			),
			(string) $text
		);
		$text = (string) preg_replace( '#/\* style\.css de [^*\n]*? \(hijo de Porto\) \*/#', '/* style.css del tema hijo anterior */', $text );
		return (string) preg_replace( '#/\* CSS adicional de [^*\n]*? \(Porto\), copiado por DIGITALÍSIMO Migración \*/#', '/* CSS adicional del tema anterior, copiado por DIGITALÍSIMO Migración */', $text );
	}

	/** ¿Tiene `$text` algo que map_text() cambiaría? Pura. */
	public static function needs( $text ) {
		return self::map_text( $text ) !== (string) $text;
	}

	/** El kit activo y su CSS. */
	private static function kit() {
		$id       = (int) get_option( 'elementor_active_kit' );
		$settings = $id ? get_post_meta( $id, '_elementor_page_settings', true ) : array();
		return array( $id, is_array( $settings ) ? $settings : array() );
	}

	/** El CSS adicional del Personalizador del tema activo (post `custom_css`), o null. */
	private static function custom_css_post() {
		return function_exists( 'wp_get_custom_css_post' ) ? wp_get_custom_css_post() : null;
	}

	/**
	 * Qué cambiaría en este sitio: documentos (contenido, código del fragmento o título), kit, CSS adicional y opciones.
	 *
	 * @return array{documents:int[],kit:int,custom_css:int,options:string[],total:int,backup:bool}
	 */
	public static function scan() {
		global $wpdb;
		$ids = array();
		// Lo que creó la conversión (plantillas y fragmento) y todo contenido con una clase de antes.
		foreach ( (array) get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => Porto::MADE ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$ids[ (int) $id ] = true;
		}
		$like = '%' . $wpdb->esc_like( Porto::LEGACY_CLS ) . '%';
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN ('_elementor_data','_elementor_code') AND p.post_type <> 'revision' AND pm.meta_value LIKE %s", $like ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids[ (int) $id ] = true;
		}
		$documents = array();
		foreach ( array_keys( $ids ) as $id ) {
			if ( self::document_changes( $id ) ) {
				$documents[] = $id;
			}
		}
		sort( $documents );
		list( $kit_id, $settings ) = self::kit();
		$kit     = $kit_id && self::needs( (string) ( $settings['custom_css'] ?? '' ) ) ? $kit_id : 0;
		$post    = self::custom_css_post();
		$custom  = $post && self::needs( (string) $post->post_content ) ? (int) $post->ID : 0;
		$options = array();
		foreach ( array( Porto::STATE, Porto::FRONT ) as $name ) {
			$value = get_option( $name );
			if ( is_array( $value ) && $value && Porto::CLS !== ( $value['clases'] ?? '' ) ) {
				$options[] = $name;
			}
		}
		$backup = is_array( get_option( self::LOG ) );
		return array( 'documents' => $documents, 'kit' => $kit, 'custom_css' => $custom, 'options' => $options, 'total' => count( $documents ) + ( $kit ? 1 : 0 ) + ( $custom ? 1 : 0 ) + count( $options ), 'backup' => $backup );
	}

	/** Lo que cambia en un documento: [ meta => valor nuevo ] y, si cambia, 'title'. Vacío si nada. */
	private static function document_changes( $id ) {
		$out = array();
		foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
			$value = (string) get_post_meta( $id, $key, true );
			if ( '' !== $value && self::needs( $value ) ) {
				$out[ $key ] = self::map_text( $value );
			}
		}
		$title = function_exists( 'get_post_field' ) ? (string) get_post_field( 'post_title', $id ) : '';
		if ( isset( self::TITLES[ $title ] ) && '' !== (string) get_post_meta( $id, Porto::MADE, true ) ) {
			$out['title'] = self::TITLES[ $title ];
		}
		return $out;
	}

	/**
	 * Renombra (o con `$dry`, sólo dice qué). Con un respaldo anterior se niega: primero «Deshacer».
	 *
	 * @return array{ok:bool,message:string,changed?:array}
	 */
	public static function apply( $dry = false ) {
		$scan = self::scan();
		if ( $scan['backup'] ) {
			return array( 'ok' => false, 'message' => 'Ya se renombró en este sitio: «Deshacer» antes de volver a hacerlo.', 'scan' => $scan );
		}
		if ( $dry || ! $scan['total'] ) {
			return array( 'ok' => true, 'message' => $scan['total'] ? 'Esto se renombraría.' : 'No hay nada que renombrar en este sitio.', 'scan' => $scan );
		}
		list( $kit_id, $settings ) = self::kit();
		$post = self::custom_css_post();
		// El registro va primero: si la petición muere a medias, «Deshacer» sabe qué revisar.
		$log = array(
			'time'       => time(),
			'user'       => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			'documents'  => $scan['documents'],
			'kit'        => $scan['kit'] ? array( 'id' => $kit_id, 'custom_css' => (string) ( $settings['custom_css'] ?? '' ) ) : null,
			'custom_css' => $scan['custom_css'] ? array( 'id' => (int) $post->ID, 'content' => (string) $post->post_content ) : null,
			'options'    => array(),
		);
		foreach ( $scan['options'] as $name ) {
			$log['options'][ $name ] = get_option( $name );
		}
		update_option( self::LOG, $log, false );
		foreach ( $scan['documents'] as $id ) {
			$changes = self::document_changes( $id );
			if ( ! $changes ) {
				continue;
			}
			$backup = array(
				'title' => function_exists( 'get_post_field' ) ? (string) get_post_field( 'post_title', $id ) : '',
				'hash'  => (string) get_post_meta( $id, Porto::MADE . '_hash', true ),
			);
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $changes[ $key ] ) ) {
					$backup[ $key ] = (string) get_post_meta( $id, $key, true );
				}
			}
			if ( '' === (string) get_post_meta( $id, self::BACKUP_META, true ) ) {
				update_post_meta( $id, self::BACKUP_META, wp_slash( wp_json_encode( $backup ) ) );
			}
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $changes[ $key ] ) ) {
					update_post_meta( $id, $key, wp_slash( $changes[ $key ] ) );
				}
			}
			// Una plantilla que nadie editó (su huella coincide) sigue reconociéndose como de la conversión.
			if ( isset( $changes['_elementor_data'] ) && '' !== $backup['hash'] && md5( $backup['_elementor_data'] ) === $backup['hash'] ) {
				update_post_meta( $id, Porto::MADE . '_hash', md5( $changes['_elementor_data'] ) );
			}
			if ( isset( $changes['title'] ) ) {
				wp_update_post( array( 'ID' => $id, 'post_title' => $changes['title'] ) );
			}
			delete_post_meta( $id, '_elementor_css' );
		}
		if ( $log['kit'] ) {
			$settings['custom_css'] = self::map_text( (string) ( $settings['custom_css'] ?? '' ) );
			update_post_meta( $kit_id, '_elementor_page_settings', wp_slash( $settings ) );
			delete_post_meta( $kit_id, '_elementor_css' );
		}
		if ( $log['custom_css'] && function_exists( 'wp_update_custom_css_post' ) ) {
			wp_update_custom_css_post( self::map_text( $log['custom_css']['content'] ) );
		}
		foreach ( $log['options'] as $name => $value ) {
			update_option( $name, array_merge( (array) $value, array( 'clases' => Porto::CLS ) ), Porto::FRONT === $name );
		}
		Porto::use_prefix( null );
		self::clear_css();
		return array( 'ok' => true, 'message' => sprintf( 'Renombrado: %d documentos, %s, %s y %d opciones. «Deshacer» lo deja como estaba.', count( $scan['documents'] ), $log['kit'] ? 'el CSS del kit' : 'sin CSS del kit', $log['custom_css'] ? 'el CSS adicional' : 'sin CSS adicional', count( $log['options'] ) ), 'scan' => $scan );
	}

	/**
	 * Deshace el último renombrado: cada documento vuelve a lo respaldado (título, contenido, código y huella), y el kit,
	 * el CSS adicional y las opciones, a lo del registro. Borra el respaldo.
	 */
	public static function undo() {
		$log = get_option( self::LOG );
		if ( ! is_array( $log ) ) {
			return array( 'ok' => false, 'message' => 'No hay un renombrado que deshacer en este sitio.' );
		}
		$restored = 0;
		foreach ( (array) ( $log['documents'] ?? array() ) as $id ) {
			$backup = json_decode( (string) get_post_meta( (int) $id, self::BACKUP_META, true ), true );
			if ( ! is_array( $backup ) ) {
				continue; // La petición murió antes de tocarlo: sigue como estaba.
			}
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $backup[ $key ] ) ) {
					update_post_meta( (int) $id, $key, wp_slash( $backup[ $key ] ) );
				}
			}
			if ( '' !== (string) ( $backup['hash'] ?? '' ) ) {
				update_post_meta( (int) $id, Porto::MADE . '_hash', $backup['hash'] );
			}
			if ( '' !== (string) ( $backup['title'] ?? '' ) ) {
				wp_update_post( array( 'ID' => (int) $id, 'post_title' => $backup['title'] ) );
			}
			delete_post_meta( (int) $id, self::BACKUP_META );
			delete_post_meta( (int) $id, '_elementor_css' );
			$restored++;
		}
		if ( ! empty( $log['kit']['id'] ) ) {
			$settings               = get_post_meta( (int) $log['kit']['id'], '_elementor_page_settings', true );
			$settings               = is_array( $settings ) ? $settings : array();
			$settings['custom_css'] = (string) $log['kit']['custom_css'];
			update_post_meta( (int) $log['kit']['id'], '_elementor_page_settings', wp_slash( $settings ) );
			delete_post_meta( (int) $log['kit']['id'], '_elementor_css' );
		}
		if ( ! empty( $log['custom_css'] ) && function_exists( 'wp_update_custom_css_post' ) ) {
			wp_update_custom_css_post( (string) $log['custom_css']['content'] );
		}
		foreach ( (array) ( $log['options'] ?? array() ) as $name => $value ) {
			update_option( $name, $value, Porto::FRONT === $name );
		}
		delete_option( self::LOG );
		Porto::use_prefix( null );
		self::clear_css();
		return array( 'ok' => true, 'message' => sprintf( 'Deshecho: %d documentos y lo demás volvieron a como estaban.', $restored ) );
	}

	/** El CSS generado se vuelve a hacer con los nombres de ahora. */
	private static function clear_css() {
		if ( class_exists( '\\Elementor\\Plugin', false ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/* ------------------------------------------------------------------ Escritorio */

	/** Sección de «Migrar a DIGITALÍSIMO»: sólo con algo que renombrar o un renombrado que deshacer. */
	public static function panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$scan = self::scan();
		if ( ! $scan['total'] && ! $scan['backup'] ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo muestra el resultado.
		$done = isset( $_GET['porto_rename'] ) ? sanitize_text_field( wp_unslash( $_GET['porto_rename'] ) ) : '';
		$html = '<h2>Nombres de la conversión del tema anterior</h2>';
		if ( '' !== $done ) {
			$html .= '<div class="notice notice-info inline"><p>' . esc_html( $done ) . '</p></div>';
		}
		$form = function ( $op, $label, $primary ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false ) . '<button class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
		};
		if ( $scan['backup'] ) {
			$html .= '<p>Los nombres ya se cambiaron en este sitio. «Deshacer» los deja como estaban.</p><p>' . $form( 'undo', 'Deshacer', false ) . '</p>';
			return $html;
		}
		$html .= '<p>' . esc_html( sprintf( 'Esta conversión dejó nombres del tema anterior a la vista: %d documentos o plantillas%s%s. Renombrar los cambia por nombres neutros, con respaldo y «Deshacer».', count( $scan['documents'] ), $scan['kit'] ? ', el CSS del kit' : '', $scan['custom_css'] ? ', el CSS adicional' : '' ) ) . '</p><p>' . $form( 'apply', 'Renombrar', true ) . '</p>';
		return $html;
	}

	/** admin-post: renombrar o deshacer, con nonce y `manage_options`. */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No tienes permiso para hacer esto.' );
		}
		check_admin_referer( self::ACTION );
		$op     = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$result = 'undo' === $op ? self::undo() : self::apply( false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'digitalisimo-ep-migration', 'porto_rename' => rawurlencode( $result['message'] ) ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ MCP */

	public static function register_category() {
		if ( function_exists( 'wp_register_ability_category' ) && ! ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) ) {
			wp_register_ability_category( self::CATEGORY, array( 'label' => 'DIGITALÍSIMO Migración', 'description' => 'Herramientas de la migración de este sitio.' ) );
		}
	}

	public static function register_ability() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY ) ) ) {
			return;
		}
		wp_register_ability( self::ABILITY, self::definition() );
	}

	public static function definition() {
		return array(
			'label'               => 'Renombrar lo migrado del tema anterior',
			'description'         => 'En un sitio convertido con una versión anterior de la migración, cambia los títulos de las plantillas creadas y las clases que llevaban el nombre del tema de origen por nombres neutros (digi-tema-*), con respaldo y deshacer. action=scan sólo dice qué cambiaría; apply renombra (dry_run para ver sin cambiar); undo lo deja como estaba. Nunca corre solo.',
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'action'  => array( 'type' => 'string', 'enum' => array( 'scan', 'apply', 'undo' ), 'default' => 'scan' ),
					'dry_run' => array( 'type' => 'boolean', 'default' => false ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	public static function permission( $input = null ) {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? 'scan' );
		if ( 'undo' === $action ) {
			return self::undo();
		}
		if ( 'apply' === $action ) {
			return self::apply( ! empty( $input['dry_run'] ) );
		}
		return array( 'ok' => true, 'scan' => self::scan() );
	}
}
