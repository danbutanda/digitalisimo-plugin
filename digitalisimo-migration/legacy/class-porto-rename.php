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
 *
 * Revisión del 2026-12-03:
 * - las marcas con las que --porto --revert y la migración de contenido reconocen lo que escribieron (Porto::MARK y la
 *   F8, como la huella de las plantillas) siguen al contenido renombrado, y «Deshacer» las deja como estaban;
 * - el CSS adicional se escribe directo en su post, sin kses (`.menu > li` sigue siendo `>`), y se deshace byte a byte;
 * - por lotes con presupuesto de tiempo (`digitalisimo_porto_rename_budget`, 20 s): una pasada que no termina queda «a
 *   medias» y la siguiente sigue donde se quedó; lo que no son documentos se escribe al final;
 * - «Deshacer» sólo toca lo que sigue como lo dejó el renombrado; lo que alguien cambió después se queda y se avisa
 *   (con `force`, se deshace igual);
 * - nada se escribe con la caché de objetos de otro sitio (Porto::alien()), y al terminar se purga la caché de página.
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
		// Tipos explícitos: 'any' deja fuera los que no salen en búsquedas, como el fragmento (elementor_snippet).
		$types = self::types();
		foreach ( (array) get_posts( array( 'post_type' => $types, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => Porto::MADE ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$ids[ (int) $id ] = true;
		}
		$like = '%' . $wpdb->esc_like( Porto::LEGACY_CLS ) . '%';
		$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN ('_elementor_data','_elementor_code') AND p.post_type IN ({$in}) AND pm.meta_value LIKE %s", array_merge( $types, array( $like ) ) ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders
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
		$log = get_option( self::LOG );
		return array( 'documents' => $documents, 'kit' => $kit, 'custom_css' => $custom, 'options' => $options, 'total' => count( $documents ) + ( $kit ? 1 : 0 ) + ( $custom ? 1 : 0 ) + count( $options ), 'backup' => is_array( $log ), 'pending' => is_array( $log ) && 'running' === ( $log['state'] ?? '' ) ? count( (array) ( $log['pending'] ?? array() ) ) : 0, 'conflicts' => is_array( $log ) ? (array) ( $log['conflicts'] ?? array() ) : array() );
	}

	/** Tipos de contenido que se revisan: los del constructor, páginas, entradas y los públicos (sin adjuntos). */
	public static function types() {
		$types = array( 'elementor_library', 'elementor_snippet', 'page', 'post' );
		if ( function_exists( 'get_post_types' ) ) {
			$types = array_merge( $types, array_values( (array) get_post_types( array( 'public' => true ) ) ) );
		}
		return array_values( array_diff( array_unique( $types ), array( 'attachment', 'revision' ) ) );
	}

	/** ¿Hay en este sitio una conversión de Porto o un renombrado? (para enseñar la herramienta, también por MCP) */
	public static function available() {
		return (bool) get_option( Porto::STATE ) || (bool) get_option( self::LOG );
	}

	/** Segundos por pasada (filtrable; al menos un documento por pasada). */
	public static function budget() {
		return (float) ( function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_porto_rename_budget', 20 ) : 20 );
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

	/** Huella de un valor (texto o array) para saber si alguien lo cambió después. */
	private static function print_of( $value ) {
		return md5( is_string( $value ) ? $value : serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/** La marca F8 de un documento: la meta o, si no la hay, la de dentro de la copia de la migración de contenido. */
	private static function f8( $id ) {
		$f8 = json_decode( (string) get_post_meta( $id, Porto::EP_F8, true ), true );
		if ( ! is_array( $f8 ) ) {
			$ep = json_decode( (string) get_post_meta( $id, Porto::EP_BACKUP, true ), true );
			$f8 = is_array( $ep ) && is_array( $ep['f8'] ?? null ) ? $ep['f8'] : null;
		}
		return $f8;
	}

	/** Pone `$value` en la meta, o la borra si es ''. */
	private static function put_meta( $id, $key, $value ) {
		if ( '' === (string) $value ) {
			delete_post_meta( $id, $key );
		} else {
			update_post_meta( $id, $key, wp_slash( (string) $value ) );
		}
	}

	/**
	 * El CSS adicional, directo en su post: wp_update_custom_css_post() pasa por kses con un usuario sin
	 * `unfiltered_html` y cambiaría `>` por `&gt;`. Byte a byte, ida y vuelta.
	 */
	private static function write_custom_css( $id, $css ) {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => (string) $css ), array( 'ID' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
	}

	/** Renombra un documento con su respaldo; devuelve false si ya no había nada que cambiar. */
	private static function rename_document( $id ) {
		$changes = self::document_changes( $id );
		if ( ! $changes ) {
			return false;
		}
		$backup = array(
			'title' => function_exists( 'get_post_field' ) ? (string) get_post_field( 'post_title', $id ) : '',
			'hash'  => (string) get_post_meta( $id, Porto::MADE . '_hash', true ),
			'mark'  => (string) get_post_meta( $id, Porto::MARK, true ),
			'f8'    => (string) get_post_meta( $id, Porto::EP_F8, true ),
		);
		foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
			if ( isset( $changes[ $key ] ) ) {
				$backup[ $key ] = (string) get_post_meta( $id, $key, true );
			}
		}
		$backup['after'] = array( 'title' => $changes['title'] ?? $backup['title'] );
		foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
			if ( isset( $changes[ $key ] ) ) {
				$backup['after'][ $key ] = self::print_of( $changes[ $key ] );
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
		if ( isset( $changes['_elementor_data'] ) ) {
			$old = md5( $backup['_elementor_data'] );
			$new = md5( $changes['_elementor_data'] );
			// Las huellas que coincidían con el contenido de antes siguen al de ahora: la plantilla sin editar sigue siendo de
			// la conversión, y --porto --revert y la migración de contenido siguen reconociendo lo que escribieron.
			if ( $old === $backup['hash'] ) {
				update_post_meta( $id, Porto::MADE . '_hash', $new );
			}
			if ( $old === $backup['mark'] ) {
				update_post_meta( $id, Porto::MARK, $new );
			}
			$f8 = self::f8( $id );
			if ( is_array( $f8 ) && $old === (string) ( $f8['hash'] ?? '' ) ) {
				$f8['hash'] = $new;
				update_post_meta( $id, Porto::EP_F8, wp_slash( (string) wp_json_encode( $f8 ) ) );
			}
		}
		if ( isset( $changes['title'] ) ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => $changes['title'] ) );
		}
		delete_post_meta( $id, '_elementor_css' );
		delete_post_meta( $id, '_elementor_element_cache' );
		return true;
	}

	/**
	 * Renombra (o con `$dry`, sólo dice qué), por lotes: una pasada que se queda sin tiempo deja el registro «a medias» y
	 * la siguiente sigue donde se quedó. Con un renombrado terminado se niega: primero «Deshacer».
	 *
	 * @return array{ok:bool,message:string,pending?:int}
	 */
	public static function apply( $dry = false ) {
		$alien = Porto::alien();
		if ( '' !== $alien ) {
			return array( 'ok' => false, 'message' => $alien );
		}
		$log = get_option( self::LOG );
		if ( is_array( $log ) && 'running' !== ( $log['state'] ?? '' ) ) {
			return array( 'ok' => false, 'message' => 'Ya se renombró en este sitio: «Deshacer» antes de volver a hacerlo.', 'scan' => self::scan() );
		}
		if ( ! is_array( $log ) ) {
			$scan = self::scan();
			if ( $dry || ! $scan['total'] ) {
				return array( 'ok' => true, 'message' => $scan['total'] ? 'Esto se renombraría.' : 'No hay nada que renombrar en este sitio.', 'scan' => $scan );
			}
			// El registro va primero: si la petición muere a medias, la siguiente pasada y «Deshacer» saben qué falta.
			$log = array(
				'state'      => 'running',
				'time'       => time(),
				'user'       => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'pending'    => $scan['documents'],
				'documents'  => array(),
				'kit'        => (bool) $scan['kit'],
				'custom_css' => (bool) $scan['custom_css'],
				'options'    => $scan['options'],
				'conflicts'  => array(),
			);
			update_option( self::LOG, $log, false );
		} elseif ( $dry ) {
			return array( 'ok' => true, 'message' => 'Renombrado a medias: faltan ' . count( $log['pending'] ) . ' documentos.', 'pending' => count( $log['pending'] ) );
		}
		$start = microtime( true );
		$pass  = 0;
		while ( $log['pending'] ) {
			// Al menos un documento por pasada, así nunca se queda dando vueltas sin avanzar.
			if ( $pass && microtime( true ) - $start > self::budget() ) {
				update_option( self::LOG, $log, false );
				return array( 'ok' => true, 'message' => sprintf( 'Renombrado a medias: faltan %d documentos. Vuelve a pulsar «Continuar» (o repite la orden).', count( $log['pending'] ) ), 'pending' => count( $log['pending'] ) );
			}
			$id = (int) array_shift( $log['pending'] );
			$pass++;
			if ( self::rename_document( $id ) || '' !== (string) get_post_meta( $id, self::BACKUP_META, true ) ) {
				$log['documents'][] = $id;
			}
			update_option( self::LOG, $log, false );
		}
		// Lo que no son documentos, al final y de una vez (con su copia y su huella en el registro).
		list( $kit_id, $settings ) = self::kit();
		if ( true === $log['kit'] && $kit_id && self::needs( (string) ( $settings['custom_css'] ?? '' ) ) ) {
			$new        = self::map_text( (string) ( $settings['custom_css'] ?? '' ) );
			$log['kit'] = array( 'id' => $kit_id, 'custom_css' => (string) ( $settings['custom_css'] ?? '' ), 'after' => self::print_of( $new ) );
			update_option( self::LOG, $log, false );
			$settings['custom_css'] = $new;
			update_post_meta( $kit_id, '_elementor_page_settings', wp_slash( $settings ) );
			delete_post_meta( $kit_id, '_elementor_css' );
		} elseif ( ! is_array( $log['kit'] ) ) {
			$log['kit'] = null;
		}
		$post = self::custom_css_post();
		if ( true === $log['custom_css'] && $post && self::needs( (string) $post->post_content ) ) {
			$new               = self::map_text( (string) $post->post_content );
			$log['custom_css'] = array( 'id' => (int) $post->ID, 'content' => (string) $post->post_content, 'after' => self::print_of( $new ) );
			update_option( self::LOG, $log, false );
			self::write_custom_css( $post->ID, $new );
		} elseif ( ! is_array( $log['custom_css'] ) ) {
			$log['custom_css'] = null;
		}
		// Las opciones: primero lo de antes y la huella de lo nuevo en el registro, después la escritura.
		$options = array();
		foreach ( (array) $log['options'] as $key => $name ) {
			if ( ! is_int( $key ) ) {
				$options[ $key ] = $name; // Ya anotada en una pasada anterior.
				continue;
			}
			$value = get_option( $name );
			if ( is_array( $value ) ) {
				$options[ $name ] = array( 'before' => $value, 'after' => self::print_of( array_merge( $value, array( 'clases' => Porto::CLS ) ) ) );
			}
		}
		$log['options'] = $options;
		update_option( self::LOG, $log, false );
		foreach ( $options as $name => $saved ) {
			update_option( $name, array_merge( (array) $saved['before'], array( 'clases' => Porto::CLS ) ), Porto::FRONT === $name );
		}
		$log['state'] = 'done';
		update_option( self::LOG, $log, false );
		Porto::use_prefix( null );
		self::clear_css();
		return array( 'ok' => true, 'message' => sprintf( 'Renombrado: %d documentos, %s, %s y %d opciones. «Deshacer» lo deja como estaba.', count( $log['documents'] ), $log['kit'] ? 'el CSS del kit' : 'sin CSS del kit', $log['custom_css'] ? 'el CSS adicional' : 'sin CSS adicional', count( $options ) ), 'pending' => 0 );
	}

	/**
	 * Deshace el renombrado, por lotes: cada documento vuelve a lo respaldado (título, contenido, código y huellas), y el
	 * kit, el CSS adicional y las opciones, a lo del registro. Sólo lo que sigue como lo dejó el renombrado: lo que alguien
	 * cambió después se queda (en el registro, para un «Deshacer» con `$force`) y se avisa.
	 */
	public static function undo( $force = false ) {
		$alien = Porto::alien();
		if ( '' !== $alien ) {
			return array( 'ok' => false, 'message' => $alien );
		}
		$log = get_option( self::LOG );
		if ( ! is_array( $log ) ) {
			return array( 'ok' => false, 'message' => 'No hay un renombrado que deshacer en este sitio.' );
		}
		$conflicts = array();
		$keep      = array();
		$start     = microtime( true );
		$docs      = (array) ( $log['documents'] ?? array() );
		$done      = 0;
		while ( $docs ) {
			if ( $done && microtime( true ) - $start > self::budget() ) {
				$log['documents'] = array_merge( $keep, $docs );
				$log['conflicts'] = $conflicts;
				update_option( self::LOG, $log, false );
				return array( 'ok' => true, 'message' => sprintf( 'Deshacer a medias: faltan %d documentos. Vuelve a pulsar «Deshacer» (o repite la orden).', count( $docs ) ), 'pending' => count( $docs ) );
			}
			$id     = (int) array_shift( $docs );
			$backup = json_decode( (string) get_post_meta( $id, self::BACKUP_META, true ), true );
			if ( ! is_array( $backup ) ) {
				continue; // La petición murió antes de tocarlo: sigue como estaba.
			}
			$after = (array) ( $backup['after'] ?? array() );
			$same  = ( function_exists( 'get_post_field' ) ? (string) get_post_field( 'post_title', $id ) : '' ) === (string) ( $after['title'] ?? '' );
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $after[ $key ] ) && self::print_of( (string) get_post_meta( $id, $key, true ) ) !== $after[ $key ] ) {
					$same = false;
				}
			}
			// Si la petición murió antes de escribirlo, lo de ahora ya es lo de antes: se da por deshecho.
			$untouched = true;
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $backup[ $key ] ) && (string) get_post_meta( $id, $key, true ) !== $backup[ $key ] ) {
					$untouched = false;
				}
			}
			if ( ! $same && ! $force && ! $untouched ) {
				$conflicts[] = 'documento ' . $id;
				$keep[]      = $id;
				continue;
			}
			foreach ( array( '_elementor_data', '_elementor_code' ) as $key ) {
				if ( isset( $backup[ $key ] ) ) {
					update_post_meta( $id, $key, wp_slash( $backup[ $key ] ) );
				}
			}
			if ( isset( $backup['_elementor_data'] ) ) {
				self::put_meta( $id, Porto::MADE . '_hash', $backup['hash'] );
				self::put_meta( $id, Porto::MARK, $backup['mark'] );
				self::put_meta( $id, Porto::EP_F8, $backup['f8'] );
			}
			if ( '' !== (string) ( $backup['title'] ?? '' ) ) {
				wp_update_post( array( 'ID' => $id, 'post_title' => $backup['title'] ) );
			}
			delete_post_meta( $id, self::BACKUP_META );
			delete_post_meta( $id, '_elementor_css' );
			delete_post_meta( $id, '_elementor_element_cache' );
			$done++;
		}
		$log['documents'] = $keep;
		if ( is_array( $log['kit'] ?? null ) ) {
			$settings = get_post_meta( (int) $log['kit']['id'], '_elementor_page_settings', true );
			$settings = is_array( $settings ) ? $settings : array();
			$current  = self::print_of( (string) ( $settings['custom_css'] ?? '' ) );
			if ( $force || $current === $log['kit']['after'] || $current === self::print_of( (string) $log['kit']['custom_css'] ) ) {
				$settings['custom_css'] = (string) $log['kit']['custom_css'];
				update_post_meta( (int) $log['kit']['id'], '_elementor_page_settings', wp_slash( $settings ) );
				delete_post_meta( (int) $log['kit']['id'], '_elementor_css' );
				$log['kit'] = null;
			} else {
				$conflicts[] = 'el CSS del kit';
			}
		}
		if ( is_array( $log['custom_css'] ?? null ) ) {
			$post = self::custom_css_post();
			$current = $post ? self::print_of( (string) $post->post_content ) : '';
			if ( $post && ( $force || $current === $log['custom_css']['after'] || $current === self::print_of( (string) $log['custom_css']['content'] ) ) ) {
				self::write_custom_css( (int) $log['custom_css']['id'], (string) $log['custom_css']['content'] );
				$log['custom_css'] = null;
			} else {
				$conflicts[] = 'el CSS adicional';
			}
		}
		foreach ( (array) ( $log['options'] ?? array() ) as $name => $saved ) {
			if ( is_int( $name ) || ! is_array( $saved ) ) {
				unset( $log['options'][ $name ] ); // Un renombrado a medias no llegó a las opciones.
				continue;
			}
			$current = get_option( $name );
			if ( $force || self::print_of( $current ) === $saved['after'] || self::print_of( $current ) === self::print_of( $saved['before'] ) ) {
				update_option( $name, $saved['before'], Porto::FRONT === $name );
				unset( $log['options'][ $name ] );
			} else {
				$conflicts[] = $name;
			}
		}
		Porto::use_prefix( null );
		self::clear_css();
		if ( $conflicts ) {
			$log['state']     = 'done';
			$log['conflicts'] = $conflicts;
			update_option( self::LOG, $log, false );
			return array( 'ok' => false, 'message' => 'Se deshizo lo demás; esto cambió después del renombrado y se dejó como está: ' . implode( ', ', $conflicts ) . '. «Deshacer de todos modos» lo devuelve también.', 'conflicts' => $conflicts );
		}
		delete_option( self::LOG );
		return array( 'ok' => true, 'message' => sprintf( 'Deshecho: %d documentos y lo demás volvieron a como estaban.', $done ) );
	}

	/** El CSS generado se vuelve a hacer con los nombres de ahora. */
	private static function clear_css() {
		// La caché de página guardaría las páginas con los nombres de antes.
		if ( function_exists( 'has_action' ) && has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all', 'DIGITALÍSIMO Migración: nombres de la conversión' );
		}
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache' ) as $purge ) {
			if ( function_exists( $purge ) ) {
				call_user_func( $purge );
			}
		}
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
		if ( $scan['pending'] ) {
			$html .= '<p>' . esc_html( sprintf( 'El renombrado quedó a medias: faltan %d documentos. «Continuar» sigue donde se quedó; «Deshacer» devuelve lo ya renombrado.', $scan['pending'] ) ) . '</p><p>' . $form( 'apply', 'Continuar', true ) . $form( 'undo', 'Deshacer', false ) . '</p>';
			return $html;
		}
		if ( $scan['backup'] ) {
			$html .= '<p>Los nombres ya se cambiaron en este sitio. «Deshacer» los deja como estaban (sólo lo que nadie cambió después).</p><p>' . $form( 'undo', 'Deshacer', false );
			if ( $scan['conflicts'] ) {
				$html .= $form( 'force', 'Deshacer de todos modos', false ) . '</p><p class="description">' . esc_html( 'Cambió después del renombrado: ' . implode( ', ', $scan['conflicts'] ) . '.' );
			}
			return $html . '</p>';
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
		$result = 'undo' === $op || 'force' === $op ? self::undo( 'force' === $op ) : self::apply( false );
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
		if ( ! self::available() || ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY ) ) ) {
			return;
		}
		wp_register_ability( self::ABILITY, self::definition() );
	}

	public static function definition() {
		return array(
			'label'               => 'Renombrar lo migrado del tema anterior',
			'description'         => 'En un sitio convertido con una versión anterior de la migración, cambia los títulos de las plantillas creadas y las clases que llevaban el nombre del tema de origen por nombres neutros (digi-tema-*), con respaldo y deshacer. action=scan sólo dice qué cambiaría; apply renombra por lotes (si responde pending > 0, llámala otra vez; dry_run para ver sin cambiar); undo lo deja como estaba (sólo lo que nadie cambió después, salvo force). Nunca corre solo.',
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'action'  => array( 'type' => 'string', 'enum' => array( 'scan', 'apply', 'undo' ), 'default' => 'scan' ),
					'dry_run' => array( 'type' => 'boolean', 'default' => false ),
					'force'   => array( 'type' => 'boolean', 'default' => false, 'description' => 'Con undo: deshace también lo que cambió después del renombrado.' ),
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
			return self::undo( ! empty( $input['force'] ) );
		}
		if ( 'apply' === $action ) {
			return self::apply( ! empty( $input['dry_run'] ) );
		}
		return array( 'ok' => true, 'scan' => self::scan() );
	}
}
