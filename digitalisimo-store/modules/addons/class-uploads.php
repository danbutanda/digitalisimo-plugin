<?php
/**
 * Archivos que sube el cliente en un complemento «Archivo» (sólo desde la ficha del producto, como el original): imágenes
 * y PDF de hasta 10 MB (o el límite del sitio si es menor), con el tipo comprobado por su contenido, en una carpeta con
 * nombre al azar dentro de `uploads/digitalisimo-complementos/` (sin listado de carpeta).
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Uploads {
	const DIR       = 'digitalisimo-complementos';
	const MAX_BYTES = 10485760;
	const MIMES     = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf' );

	/** Archivos que un cliente (su sesión de la tienda) puede subir por hora. */
	const MAX_PER_HOUR = 20;
	/** Archivos por hora desde una misma dirección (una oficina detrás de un proxy comparte la suya). */
	const MAX_PER_ADDRESS = 200;
	/** Días que se guarda un archivo que ningún pedido usa (se subió y el cliente no compró). */
	const ORPHAN_DAYS = 7;
	const CLEANUP_HOOK = 'digitalisimo_store_addons_cleanup';

	/**
	 * ¿Puede este cliente subir otro archivo? Cuenta la subida por su sesión de la tienda (o, sin sesión, por su dirección)
	 * y, además, por su dirección con un tope mayor.
	 */
	public static function allow() {
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sólo se usa su huella.
		$session = function_exists( 'WC' ) && WC() && isset( WC()->session ) && is_object( WC()->session ) && method_exists( WC()->session, 'get_customer_id' ) ? (string) WC()->session->get_customer_id() : '';
		$keys    = array( 'digitalisimo_store_uploads_' . md5( '' !== $session ? 's|' . $session : 'ip|' . $ip ) => self::MAX_PER_HOUR );
		if ( '' !== $session ) {
			$keys[ 'digitalisimo_store_uploads_' . md5( 'ip|' . $ip ) ] = self::MAX_PER_ADDRESS;
		}
		foreach ( $keys as $key => $max ) {
			if ( (int) get_transient( $key ) >= $max ) {
				return false;
			}
		}
		foreach ( $keys as $key => $max ) {
			set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
		}
		return true;
	}

	/** Carpeta base de las subidas. */
	private static function base() {
		$dirs = wp_upload_dir();
		return array( rtrim( $dirs['basedir'], '/' ) . '/' . self::DIR, rtrim( $dirs['baseurl'], '/' ) . '/' . self::DIR );
	}

	/**
	 * Tarea diaria: borra las carpetas de subidas de más de ORPHAN_DAYS días que ningún renglón de pedido usa (el cliente
	 * subió el archivo y no compró). Lo de un pedido no se toca.
	 *
	 * @return int Carpetas borradas.
	 */
	public static function cleanup() {
		global $wpdb;
		list( $dir ) = self::base();
		if ( ! is_dir( $dir ) || ! is_object( $wpdb ) ) {
			return 0;
		}
		$deleted = 0;
		foreach ( (array) scandir( $dir ) as $name ) {
			$folder = $dir . '/' . $name;
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $name ) || ! is_dir( $folder ) || filemtime( $folder ) > time() - self::ORPHAN_DAYS * DAY_IN_SECONDS ) {
				continue;
			}
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_value LIKE %s", '%' . self::DIR . '/' . $name . '/%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $used ) {
				continue;
			}
			foreach ( (array) scandir( $folder ) as $file ) {
				if ( is_file( $folder . '/' . $file ) ) {
					unlink( $folder . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			if ( @rmdir( $folder ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				$deleted++;
			}
		}
		return $deleted;
	}

	/** Archivos subidos en los pedidos de un correo: array( pedido, renglón, nombre, dirección ). */
	private static function files_of( $email ) {
		$out = array();
		if ( ! function_exists( 'wc_get_orders' ) || '' === (string) $email ) {
			return $out;
		}
		foreach ( (array) wc_get_orders( array( 'billing_email' => $email, 'limit' => -1, 'type' => 'shop_order' ) ) as $order ) {
			foreach ( $order->get_items() as $item ) {
				$ids = $item->get_meta( '_pao_ids', true );
				foreach ( is_array( $ids ) ? $ids : array() as $index => $entry ) {
					if ( is_array( $entry ) && 'file_upload' === ( isset( $entry['field_type'] ) ? $entry['field_type'] : '' ) && isset( $entry['value'] ) && false !== strpos( (string) $entry['value'], '/' . self::DIR . '/' ) ) {
						$out[] = array( $order, $item, $index, $entry );
					}
				}
			}
		}
		return $out;
	}

	/** Exportar datos personales (Herramientas → Exportar datos personales): los archivos que subió el cliente. */
	public static function export( $email, $page = 1 ) {
		$data = array();
		foreach ( self::files_of( $email ) as $found ) {
			list( $order, $item, $index, $entry ) = $found;
			$data[] = array(
				'group_id'    => 'digitalisimo-store-addons',
				'group_label' => 'Archivos de complementos',
				'item_id'     => 'pedido-' . $order->get_id() . '-' . $index,
				'data'        => array(
					array( 'name' => 'Pedido', 'value' => (string) $order->get_order_number() ),
					array( 'name' => isset( $entry['key'] ) ? (string) $entry['key'] : 'Archivo', 'value' => (string) $entry['value'] ),
				),
			);
		}
		return array( 'data' => $data, 'done' => true );
	}

	/** Borrar datos personales: borra los archivos y quita su dirección del pedido. */
	public static function erase( $email, $page = 1 ) {
		list( $dir, $url ) = self::base();
		$removed = 0;
		foreach ( self::files_of( $email ) as $found ) {
			list( $order, $item, $index, $entry ) = $found;
			$value = (string) $entry['value'];
			if ( 0 === strpos( $value, $url . '/' ) ) {
				$path = realpath( $dir . '/' . substr( $value, strlen( $url ) + 1 ) );
				if ( $path && 0 === strpos( $path, realpath( $dir ) . '/' ) && is_file( $path ) ) {
					unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			$gone = '(archivo borrado)';
			$ids  = $item->get_meta( '_pao_ids', true );
			$ids[ $index ]['value']     = $gone;
			$ids[ $index ]['raw_value'] = $gone;
			$item->update_meta_data( '_pao_ids', $ids );
			if ( isset( $entry['key'] ) ) {
				$item->update_meta_data( (string) $entry['key'], $gone );
			}
			$item->save();
			$removed++;
		}
		return array( 'items_removed' => $removed, 'items_retained' => 0, 'messages' => array(), 'done' => true );
	}

	/** Registra el exportador y el borrador de datos personales y la limpieza diaria. */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', static function ( $list ) {
			$list['digitalisimo-store-addons'] = array( 'exporter_friendly_name' => 'Archivos de complementos (DIGITALÍSIMO Tienda)', 'callback' => array( __CLASS__, 'export' ) );
			return $list;
		} );
		add_filter( 'wp_privacy_personal_data_erasers', static function ( $list ) {
			$list['digitalisimo-store-addons'] = array( 'eraser_friendly_name' => 'Archivos de complementos (DIGITALÍSIMO Tienda)', 'callback' => array( __CLASS__, 'erase' ) );
			return $list;
		} );
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/** @var string Carpeta al azar de esta subida. */
	private static $folder = '';

	/**
	 * Sube el archivo y devuelve su dirección.
	 *
	 * @param array $addon Campo.
	 * @param array $file  Entrada de $_FILES.
	 * @return string
	 * @throws \Exception Con el motivo.
	 */
	public static function handle( array $addon, $file ) {
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'], $file['size'], $file['name'] ) || ! empty( $file['error'] ) ) {
			throw new \Exception( esc_html( sprintf( '«%s»: no se pudo subir el archivo.', $addon['name'] ) ) );
		}
		$limit = function_exists( 'wp_max_upload_size' ) ? min( self::MAX_BYTES, (int) wp_max_upload_size() ) : self::MAX_BYTES;
		if ( (int) $file['size'] <= 0 || (int) $file['size'] > $limit ) {
			throw new \Exception( esc_html( sprintf( '«%1$s»: el archivo pasa del límite de %2$s MB.', $addon['name'], round( $limit / 1048576, 1 ) ) ) );
		}
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		self::$folder = bin2hex( random_bytes( 12 ) );
		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		$result = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => self::MIMES, 'unique_filename_callback' => array( __CLASS__, 'file_name' ) ) );
		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		if ( ! is_array( $result ) || isset( $result['error'] ) || empty( $result['url'] ) ) {
			throw new \Exception( esc_html( sprintf( '«%s»: sube una imagen (JPG, PNG, GIF o WebP) o un PDF.', $addon['name'] ) ) );
		}
		$base = dirname( dirname( $result['file'] ) );
		if ( ! file_exists( $base . '/index.html' ) ) {
			file_put_contents( $base . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- evita el listado de la carpeta.
		}
		return (string) $result['url'];
	}

	/** Carpeta propia y al azar de la subida. */
	public static function upload_dir( $dirs ) {
		$sub            = '/' . self::DIR . '/' . self::$folder;
		$dirs['subdir'] = $sub;
		$dirs['path']   = $dirs['basedir'] . $sub;
		$dirs['url']    = $dirs['baseurl'] . $sub;
		return $dirs;
	}

	/** Nombre del archivo: al azar, con la extensión que WordPress comprobó. */
	public static function file_name( $dir, $name, $ext ) {
		return bin2hex( random_bytes( 8 ) ) . strtolower( (string) $ext );
	}
}
