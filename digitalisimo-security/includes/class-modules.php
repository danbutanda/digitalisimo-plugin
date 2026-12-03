<?php
/**
 * Registro de módulos de DIGITALÍSIMO Seguridad (docs/SEGURIDAD.md): cada amenaza importante, un módulo con buenos
 * valores de fábrica. Hoy trabaja «Comentarios» (encendido de fábrica); los demás figuran como «Próximamente».
 *
 * Encendido y apagado por sitio; en una red, la red define el valor que heredan los sitios que no lo eligieron
 * (sitio → red → valor de fábrica).
 */
namespace Digitalisimo\Security;

defined( 'ABSPATH' ) || exit;

final class Modules {
	const OPTION  = 'digitalisimo_security_modules';
	const NETWORK = 'digitalisimo_security_modules_network';

	/** @var string[] */
	private static $loaded = array();

	public static function definitions() {
		$defs = array(
			'comments'  => array( 'name' => 'Comentarios', 'description' => 'Frena el spam de comentarios sin capchas: campo trampa, ficha de tiempo, límite por conexión y reglas de contenido; ajustes seguros en un clic, aviso si llega una ola y limpieza con respaldo y «Deshacer».', 'file' => 'modules/comments/module.php', 'default' => true, 'available' => true ),
			'login'     => array( 'name' => 'Acceso', 'description' => 'Límite de intentos con bloqueo temporal, verificación en dos pasos para administradores, ruta privada de acceso y sin listar usuarios.', 'file' => '', 'default' => true, 'available' => false ),
			'hardening' => array( 'name' => 'Endurecimiento', 'description' => 'Cabeceras de seguridad, sin editor de archivos, sin PHP en las subidas y aviso de contraseñas débiles.', 'file' => '', 'default' => true, 'available' => false ),
			'integrity' => array( 'name' => 'Integridad', 'description' => 'Compara WordPress, plugins y temas con sus archivos oficiales y avisa si algo cambió.', 'file' => '', 'default' => true, 'available' => false ),
			'firewall'  => array( 'name' => 'Cortafuegos básico', 'description' => 'Reglas propias contra los ataques más comunes, sin servicios externos y sin frenar a los buscadores.', 'file' => '', 'default' => true, 'available' => false ),
			'audit'     => array( 'name' => 'Auditoría y alertas', 'description' => 'Quién entró y qué cambió en plugins y usuarios, con aviso por correo.', 'file' => '', 'default' => true, 'available' => false ),
		);
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'digitalisimo_security_module_definitions', $defs ) : $defs;
	}

	private static function stored( $network ) {
		$value = $network ? ( is_multisite() ? get_site_option( self::NETWORK, array() ) : array() ) : get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/** ¿Está encendido en este sitio? sitio → red → valor de fábrica. */
	public static function is_enabled( $id, $network = false ) {
		$defs = self::definitions();
		if ( empty( $defs[ $id ]['available'] ) ) return false;
		if ( ! $network ) {
			$site = self::stored( false );
			if ( array_key_exists( $id, $site ) ) return (bool) $site[ $id ];
		}
		$net = self::stored( true );
		if ( array_key_exists( $id, $net ) ) return (bool) $net[ $id ];
		return ! empty( $defs[ $id ]['default'] );
	}

	/** Carga los módulos encendidos (al cargar el plugin). */
	public static function load() {
		foreach ( self::definitions() as $id => $def ) {
			if ( in_array( $id, self::$loaded, true ) || empty( $def['file'] ) || ! self::is_enabled( $id ) ) continue;
			$file = DIGITALISIMO_SECURITY_DIR . $def['file'];
			if ( ! is_file( $file ) ) continue;
			require_once $file;
			self::$loaded[] = $id;
		}
	}

	public static function is_loaded( $id ) {
		return in_array( $id, self::$loaded, true );
	}

	/** Enciende o apaga un módulo en el sitio (o el valor de la red). Apagarlo no borra nada. */
	public static function set( $id, $on, $network = false ) {
		$defs = self::definitions();
		if ( empty( $defs[ $id ]['available'] ) ) return false;
		$stored        = self::stored( $network );
		$stored[ $id ] = (bool) $on;
		if ( $network ) update_site_option( self::NETWORK, $stored ); else update_option( self::OPTION, $stored, true );
		return true;
	}

	/** Vuelve a heredar de la red (sólo sitios de una red). */
	public static function inherit( $id ) {
		$stored = self::stored( false );
		unset( $stored[ $id ] );
		update_option( self::OPTION, $stored, true );
	}

	public static function inherits( $id ) {
		return is_multisite() && ! array_key_exists( $id, self::stored( false ) );
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$loaded = array();
	}
}
