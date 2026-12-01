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

	/** Archivos que un visitante puede subir por hora (un formulario no puede llenar el disco). */
	const MAX_PER_HOUR = 20;

	/** ¿Puede este visitante subir otro archivo? Cuenta la subida. */
	public static function allow() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sólo se usa su huella.
		$key = 'digitalisimo_store_uploads_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= self::MAX_PER_HOUR ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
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
