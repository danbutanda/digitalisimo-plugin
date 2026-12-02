<?php
/**
 * Convivencia con los plugins originales de cada módulo (docs/TIENDA.md §3.2).
 *
 * Las clases de Tienda tienen nombres propios, así que nunca hay un error fatal con un original activo; pero los dos
 * procesarían lo mismo (formas de pago ocultas dos veces, correos o tareas dobles). Por eso, mientras el original de un
 * módulo está activo, ese módulo se queda DORMIDO aunque esté encendido; los demás siguen. El aviso ofrece el cambio en
 * un clic (adoptar o importar sus datos, desactivar el original en el mismo ámbito y encender el módulo, sin borrar
 * nada), y con el módulo encendido el original no se deja activar desde Plugins.
 *
 * La detección lee los plugins activos de la base (los del sitio y, en una red, los de toda la red), antes de cargar
 * nada del módulo: por el nombre del archivo principal en cualquier carpeta (también las erratas de los originales) o
 * por la cabecera «Woo: <id>:» de una copia renombrada. Este archivo no carga nada de WooCommerce.
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Originals {
	const SWITCH_ACTION = 'digitalisimo_store_switch';

	/**
	 * Archivos principales y IDs de la cabecera «Woo:» de cada original, por módulo.
	 *
	 * @return array módulo => array( 'files' => string[], 'woo' => string[] )
	 */
	public static function map() {
		$map = array(
			'rules'         => array( 'files' => array( 'woocommerce-conditional-shipping-and-payments.php' ), 'woo' => array( '680253' ) ),
			'subscriptions' => array( 'files' => array( 'woocommerce-subscriptions.php', 'digitalisimo-subscriptions.php' ), 'woo' => array( '27147' ) ),
			'addons'        => array( 'files' => array( 'woocommerce-product-addons.php' ), 'woo' => array( '18618' ) ),
			'codes'         => array( 'files' => array( 'woocommerce-order-barcodes.php' ), 'woo' => array( '391708' ) ),
			'offers'        => array( 'files' => array( 'wpfnl.php', 'wpfnl-pro.php' ), 'woo' => array() ),
			'onepage'       => array( 'files' => array( 'woocommerce-one-page-checkout.php' ), 'woo' => array( '527886' ) ),
			'campaigns'     => array( 'files' => array( 'woocommerce-coupon-campaigns.php' ), 'woo' => array( '506329' ) ),
			'deferred'      => array( 'files' => array( 'woocommerce-deposits.php', 'woocommmerce-deposits.php', 'woocommerce-pre-orders.php' ), 'woo' => array( '977087', '178477' ) ),
			'giftcards'     => array( 'files' => array( 'woocommerce-gift-cards.php' ), 'woo' => array( '5571998' ) ),
			'funnels'       => array( 'files' => array( 'wpfnl.php', 'wpfnl-pro.php', 'wpfnl-pro-gb.php', 'wpfunnels-pro-lms.php' ), 'woo' => array() ),
		);
		// Los plugins de nicho declaran el original de sus módulos (sin pisar los propios).
		$extra = function_exists( 'apply_filters' ) ? apply_filters( 'digitalisimo_store_originals', array() ) : array();
		foreach ( is_array( $extra ) ? $extra : array() as $module => $spec ) {
			if ( is_string( $module ) && ! isset( $map[ $module ] ) && is_array( $spec ) ) {
				$map[ $module ] = array(
					'files' => array_values( array_filter( isset( $spec['files'] ) ? (array) $spec['files'] : array(), 'is_string' ) ),
					'woo'   => array_values( array_map( 'strval', isset( $spec['woo'] ) ? (array) $spec['woo'] : array() ) ),
				);
			}
		}
		return $map;
	}

	/** @var array|null módulo => archivo activo del original ('' si no hay). */
	private static $found = null;

	/** @var array IDs «Woo:» ya leídos en esta petición (archivo => string[]). */
	private static $heads = array();

	/** Opción con los IDs «Woo:» de los plugins activos (se renueva al cambiar la lista). */
	const WOO_CACHE = 'digitalisimo_store_woo_headers';

	public static function reset() {
		self::$found = null;
		if ( class_exists( __NAMESPACE__ . '\\Modules', false ) ) {
			Modules::forget();
		}
	}

	/**
	 * Archivo (relativo a la carpeta de plugins) del original activo de un módulo, o ''.
	 *
	 * @param string $module Módulo.
	 * @return string
	 */
	public static function active( $module ) {
		if ( null === self::$found ) {
			self::$found = array();
			$plugins     = self::active_plugins();
			foreach ( self::map() as $id => $spec ) {
				self::$found[ $id ] = '';
				foreach ( $plugins as $file ) {
					if ( self::is_original( $file, $spec ) ) {
						self::$found[ $id ] = $file;
						break;
					}
				}
			}
		}
		return isset( self::$found[ $module ] ) ? self::$found[ $module ] : '';
	}

	/**
	 * TODOS los archivos activos del original de un módulo (por ejemplo, el plugin de embudos y su versión Pro): el
	 * cambio en un clic los desactiva todos (revisión crítica A4).
	 *
	 * @param string $module Módulo.
	 * @return string[]
	 */
	public static function active_all( $module ) {
		$map = self::map();
		if ( ! isset( $map[ $module ] ) ) {
			return array();
		}
		$out = array();
		foreach ( self::active_plugins() as $file ) {
			if ( self::is_original( $file, $map[ $module ] ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/** Plugins activos de esta petición: los del sitio y, en una red, los de toda la red. */
	public static function active_plugins() {
		$plugins = array();
		$site    = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
		foreach ( is_array( $site ) ? $site : array() as $file ) {
			$plugins[] = str_replace( '\\', '/', (string) $file );
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$wide = get_site_option( 'active_sitewide_plugins', array() );
			foreach ( is_array( $wide ) ? array_keys( $wide ) : array() as $file ) {
				$plugins[] = str_replace( '\\', '/', (string) $file );
			}
		}
		return array_values( array_unique( $plugins ) );
	}

	/** ¿Está ese original activo en toda la red? */
	public static function network_wide( $file ) {
		if ( '' === $file || ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return false;
		}
		$wide = get_site_option( 'active_sitewide_plugins', array() );
		return is_array( $wide ) && isset( $wide[ $file ] );
	}

	/**
	 * ¿Es este archivo el original del módulo? Nunca Tienda misma. Un archivo activo que ya no existe no cuenta
	 * (WordPress no lo carga).
	 */
	private static function is_original( $file, array $spec ) {
		if ( '' === $file || ( defined( 'DIGITALISIMO_STORE_FILE' ) && function_exists( 'plugin_basename' ) && plugin_basename( DIGITALISIMO_STORE_FILE ) === $file ) ) {
			return false;
		}
		$exists = ! defined( 'WP_PLUGIN_DIR' ) || is_file( WP_PLUGIN_DIR . '/' . $file );
		if ( in_array( basename( $file ), $spec['files'], true ) ) {
			return $exists;
		}
		if ( ! $spec['woo'] || ! defined( 'WP_PLUGIN_DIR' ) || ! $exists ) {
			return false;
		}
		// Una copia renombrada (en cualquier carpeta, con cualquier nombre) se reconoce por su cabecera «Woo:».
		return (bool) array_intersect( $spec['woo'], self::woo_ids( $file ) );
	}

	/**
	 * IDs de la cabecera «Woo: <id>:» de un plugin. Los de los plugins activos se guardan en una opción y se vuelven a leer
	 * sólo cuando cambia la lista de activos (así no se lee la cabecera de cada plugin en cada visita); los demás (un
	 * plugin que se va a activar), una vez por petición.
	 *
	 * @param string $file Ruta relativa a la carpeta de plugins.
	 * @return string[]
	 */
	private static function woo_ids( $file ) {
		if ( ! isset( self::$heads[ $file ] ) ) {
			$active = self::active_plugins();
			$key    = md5( implode( "\n", $active ) );
			$saved  = function_exists( 'get_option' ) ? get_option( self::WOO_CACHE, array() ) : array();
			if ( in_array( $file, $active, true ) && is_array( $saved ) && isset( $saved['key'], $saved['ids'] ) && $saved['key'] === $key && is_array( $saved['ids'] ) ) {
				self::$heads += $saved['ids'];
			}
			if ( ! isset( self::$heads[ $file ] ) ) {
				self::$heads[ $file ] = self::read_woo_ids( $file );
				if ( in_array( $file, $active, true ) && function_exists( 'update_option' ) ) {
					$ids = array();
					foreach ( $active as $plugin ) {
						$ids[ $plugin ] = isset( self::$heads[ $plugin ] ) ? self::$heads[ $plugin ] : self::read_woo_ids( $plugin );
					}
					self::$heads += $ids;
					update_option( self::WOO_CACHE, array( 'key' => $key, 'ids' => $ids ), true );
				}
			}
		}
		return self::$heads[ $file ];
	}

	/** Lee los IDs «Woo:» de los primeros 8 KB de un plugin. */
	private static function read_woo_ids( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array();
		}
		$head = (string) file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- sólo la cabecera.
		preg_match_all( '/^[ \t\/*#@]*Woo:\s*(\d+):/mi', $head, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * ¿Es ese archivo de plugin un original del módulo (por su nombre o su cabecera «Woo:»)?
	 *
	 * @param string $module Módulo.
	 * @param string $file   Ruta relativa a la carpeta de plugins.
	 * @return bool
	 */
	public static function is_original_of( $module, $file ) {
		$map  = self::map();
		$file = str_replace( '\\', '/', (string) $file );
		return isset( $map[ $module ] ) && '' !== $file && self::is_original( $file, $map[ $module ] );
	}

	/** Nombre del original instalado (de su propia cabecera), para el aviso. */
	public static function name( $file ) {
		if ( '' === $file || ! defined( 'WP_PLUGIN_DIR' ) || ! function_exists( 'get_file_data' ) || ! is_file( WP_PLUGIN_DIR . '/' . $file ) ) {
			return $file;
		}
		$data = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'Name' => 'Plugin Name' ) );
		return '' !== $data['Name'] ? $data['Name'] : $file;
	}

	/* ---------------------------------------------------------------- Escritorio */

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_' . self::SWITCH_ACTION, array( __CLASS__, 'handle_switch' ) );
		add_action( 'admin_post_' . Modules::PAYPAL_ACTION, array( Modules::class, 'handle_paypal_manual' ) );
		add_action( 'load-plugins.php', array( __CLASS__, 'intercept_activation' ) );
		add_filter( 'plugin_action_links', array( __CLASS__, 'action_links' ), 20, 2 );
		add_filter( 'network_admin_plugin_action_links', array( __CLASS__, 'action_links' ), 20, 2 );
	}

	/** Módulos encendidos y dormidos por su original, con el archivo del original. */
	public static function sleeping() {
		$out = array();
		foreach ( Modules::enabled() as $module ) {
			$file = self::active( $module );
			if ( '' !== $file ) {
				$out[ $module ] = $file;
			}
		}
		return $out;
	}

	public static function notices() {
		if ( ! Modules::can_manage_plugins() ) {
			return;
		}
		foreach ( self::sleeping() as $module => $file ) {
			$defs = Modules::definitions();
			$name = isset( $defs[ $module ] ) ? $defs[ $module ]['name'] : $module;
			$text = sprintf(
				/* translators: 1: módulo, 2: plugin original */
				esc_html__( '%1$s está encendido pero dormido: %2$s sigue activo y los dos harían lo mismo. Con un clic Tienda trae sus datos, lo desactiva (sin borrar nada) y empieza a trabajar.', 'digitalisimo-store' ),
				'<strong>' . esc_html( $name ) . '</strong>',
				'<strong>' . esc_html( self::name( $file ) ) . '</strong>'
			);
			$button = '';
			$notes  = self::notes( $module );
			if ( '' !== $notes['blocked'] ) {
				// Lo que impide el cambio se dice y no se ofrece el botón.
				$text .= ' ' . esc_html( $notes['blocked'] );
			} elseif ( ! empty( $defs[ $module ]['switch'] ) ) {
				$args = array( 'action' => self::SWITCH_ACTION, 'module' => $module );
				if ( '' !== $notes['confirm'] ) {
					// Lo que deja de funcionar se dice antes y el botón lo acepta.
					$text           .= ' ' . esc_html( $notes['confirm'] );
					$args['confirm'] = 1;
				}
				$wide = false;
				foreach ( self::active_all( $module ) as $candidate ) {
					// Cualquiera de sus archivos activo en la red cuenta (revisión 2: el libre en el sitio y el Pro en la red).
					$wide = $wide || self::network_wide( $candidate );
				}
				if ( $wide ) {
					// Activado en toda la red: desactivarlo lo apaga en todos los sitios. Sólo quien administra la red, avisado.
					if ( current_user_can( 'manage_network_plugins' ) ) {
						$args['network'] = 1;
						$button          = ' ' . esc_html__( 'Está activado en toda la red: el cambio lo desactiva en todos los sitios, y los demás sitios pierden lo que hacía hasta que enciendan el módulo.', 'digitalisimo-store' );
					} else {
						$text .= ' ' . esc_html__( 'Está activado en toda la red: pide el cambio a quien administra la red.', 'digitalisimo-store' );
						$args  = array();
					}
				}
				if ( $args ) {
					$url     = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::SWITCH_ACTION . '_' . $module );
					$label   = empty( $args['confirm'] ) ? sprintf( 'Usar DIGITALÍSIMO Tienda para %s', $name ) : sprintf( 'Entiendo: usar DIGITALÍSIMO Tienda para %s', $name );
					// Lo que deja de funcionar se vuelve a preguntar en el navegador antes de hacerlo (D19).
					$ask     = '' !== $notes['confirm'] ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $notes['confirm'] . ' ¿Seguir?' ) ) . ');"' : '';
					$button .= ' <a class="button button-primary" href="' . esc_url( $url ) . '"' . $ask . '>' . esc_html( $label ) . '</a>';
				}
			}
			$content = '<p>' . $text . $button . '</p>';
			if ( class_exists( 'Digitalisimo_Notices' ) ) {
				\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'store-sleeping-' . $module ), 'warning', $content, array( 'hash' => md5( $file ), 'cap' => 'manage_woocommerce' ) );
			}
		}
		// Encendidos y despiertos, pero detenidos: no pueden trabajar en este sitio (por ejemplo, datos que no se pueden usar).
		foreach ( Modules::enabled() as $module ) {
			if ( isset( self::sleeping()[ $module ] ) || 'blocked' !== Modules::state( $module ) || ! class_exists( 'Digitalisimo_Notices' ) ) {
				continue;
			}
			$defs = Modules::definitions();
			$text = sprintf( '%1$s está encendido pero detenido: no se carga en este sitio. %2$s', '<strong>' . esc_html( $defs[ $module ]['name'] ) . '</strong>', esc_html( Modules::reason( $module ) ) );
			if ( 'subscriptions' === $module && false !== strpos( Modules::reason( $module ), 'PayPal' ) && Modules::can_manage_plugins() && current_user_can( 'manage_woocommerce' ) ) {
				// La salida, sin editar la base: confirmado que ya se cancelaron en PayPal, pasan a renovación manual con enlace.
				$url   = wp_nonce_url( add_query_arg( array( 'action' => Modules::PAYPAL_ACTION ), admin_url( 'admin-post.php' ) ), Modules::PAYPAL_ACTION );
				$text .= ' <a class="button" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Confirma que ya cancelaste esas suscripciones en PayPal: si no, PayPal seguiría cobrando además de los pedidos con enlace. ¿Pasarlas a renovación manual?' ) ) . ');">' . esc_html__( 'Ya las cancelé en PayPal: pasarlas a renovación manual con enlace', 'digitalisimo-store' ) . '</a>';
			}
			\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'store-blocked-' . $module ), 'error', '<p>' . $text . '</p>', array( 'hash' => md5( Modules::reason( $module ) ), 'cap' => 'manage_woocommerce' ) );
		}
		if ( isset( $_GET['digitalisimo_store_switched'] ) && class_exists( 'Digitalisimo_Notices' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo muestra el resultado.
			$module = sanitize_key( wp_unslash( $_GET['digitalisimo_store_switched'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$defs   = Modules::definitions();
			if ( isset( $defs[ $module ] ) ) {
				$summary = get_transient( 'digitalisimo_store_switched_' . get_current_user_id() );
				$extra   = '';
				if ( is_array( $summary ) && ( ! empty( $summary['disabled'] ) || ! empty( $summary['lost'] ) ) ) {
					$extra = ' ' . sprintf( 'Revisa las reglas: %d quedaron apagadas porque traían algo sin equivalente y %d no se pudieron traer (ya no se aplican, porque el original quedó desactivado).', (int) $summary['disabled'], (int) $summary['lost'] );
				}
				\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'store-switched-' . $module ), $extra ? 'warning' : 'success', '<p>' . esc_html( sprintf( 'Listo: %s ya trabaja con DIGITALÍSIMO Tienda. El plugin original quedó desactivado, con sus datos intactos.', $defs[ $module ]['name'] ) . $extra ) . ( $extra ? ' <a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG . '&tab=' . $module ) ) . '">' . esc_html__( 'Ver las reglas', 'digitalisimo-store' ) . '</a>' : '' ) . '</p>', array( 'hash' => (string) time(), 'cap' => 'manage_woocommerce' ) );
			}
		}
	}

	/**
	 * El cambio en un clic: adopta o importa los datos del original, lo desactiva en el mismo ámbito y enciende el
	 * módulo. No borra el original ni sus datos.
	 *
	 * Si el original está activado en toda la red, desactivarlo lo apaga en todos los sitios: hace falta confirmarlo
	 * ($network) y poder administrar los plugins de la red.
	 *
	 * Lo que el módulo dice antes del cambio (notes) manda: un motivo para no hacerlo lo impide, y lo que deja de
	 * funcionar hay que aceptarlo ($confirm).
	 *
	 * @param string $module  Módulo.
	 * @param bool   $network Confirmado que se desactiva en toda la red.
	 * @param bool   $confirm Aceptado lo que deja de funcionar.
	 * @return array|\WP_Error
	 */
	public static function switch_module( $module, $network = false, $confirm = false ) {
		$defs = Modules::definitions();
		if ( empty( $defs[ $module ]['switch'] ) || empty( $defs[ $module ]['available'] ) ) {
			return new \WP_Error( 'digitalisimo_store_switch', 'Ese módulo todavía no puede tomar el lugar de su original.', array( 'status' => 400 ) );
		}
		$notes = self::notes( $module );
		if ( '' !== $notes['blocked'] ) {
			return new \WP_Error( 'digitalisimo_store_switch_blocked', 'No se hizo el cambio: ' . $notes['blocked'], array( 'status' => 409 ) );
		}
		if ( '' !== $notes['confirm'] && ! $confirm ) {
			return new \WP_Error( 'digitalisimo_store_switch_confirm', 'No se hizo el cambio: ' . $notes['confirm'] . ' Acéptalo para seguir.', array( 'status' => 409 ) );
		}
		$file  = self::active( $module );
		$files = self::active_all( $module );
		$wide  = false;
		foreach ( $files as $candidate ) {
			$wide = $wide || self::network_wide( $candidate );
		}
		if ( $wide ) {
			if ( ! current_user_can( 'manage_network_plugins' ) ) {
				return new \WP_Error( 'digitalisimo_store_switch_network', 'El original está activado en toda la red: el cambio lo haría quien administra la red, porque lo desactiva en todos los sitios.', array( 'status' => 403 ) );
			}
			if ( ! $network ) {
				return new \WP_Error( 'digitalisimo_store_switch_network', 'El original está activado en toda la red: el cambio lo desactiva en todos los sitios. Confírmalo para seguir.', array( 'status' => 409 ) );
			}
		}
		$adopted = call_user_func( $defs[ $module ]['switch'] );
		if ( is_wp_error( $adopted ) ) {
			return $adopted;
		}
		if ( $files ) {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			// Cada archivo en su ámbito (sitio o red): si quedara uno, el módulo seguiría dormido.
			foreach ( $files as $candidate ) {
				deactivate_plugins( $candidate, false, self::network_wide( $candidate ) );
			}
		}
		self::reset();
		$still = self::active( $module );
		if ( '' !== $still ) {
			// Por ejemplo, activado a la vez en la red y en el sitio: sigue activo en el otro ámbito.
			return new \WP_Error( 'digitalisimo_store_switch_failed', sprintf( 'No se pudo desactivar %s (puede estar activado también en la red o en este sitio): desactívalo desde Plugins y vuelve a intentarlo.', self::name( $still ) ), array( 'status' => 409 ) );
		}
		$enabled = Modules::enable( $module );
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		return array( 'ok' => true, 'module' => $module, 'deactivated' => $file, 'deactivated_all' => $files, 'adopted' => $adopted );
	}

	public static function handle_switch() {
		$module = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '';
		if ( ! Modules::can_manage_plugins() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar plugins.', 'digitalisimo-store' ), 403 );
		}
		check_admin_referer( self::SWITCH_ACTION . '_' . $module );
		$result = self::switch_module( $module, ! empty( $_GET['network'] ), ! empty( $_GET['confirm'] ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		$adopted = is_array( $result['adopted'] ) ? $result['adopted'] : array();
		set_transient( 'digitalisimo_store_switched_' . get_current_user_id(), array( 'disabled' => (int) ( $adopted['disabled'] ?? 0 ), 'lost' => count( (array) ( $adopted['lost'] ?? array() ) ) + (int) ( $adopted['not_created'] ?? 0 ) ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'page' => Admin::SLUG, 'digitalisimo_store_switched' => $module ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Lo que el módulo dice antes del cambio desde su original.
	 *
	 * @param string $module Módulo.
	 * @return array{blocked: string, confirm: string}
	 */
	public static function notes( $module ) {
		$defs  = Modules::definitions();
		$notes = isset( $defs[ $module ] ) && $defs[ $module ]['notes'] ? call_user_func( $defs[ $module ]['notes'] ) : array();
		return array(
			'blocked' => isset( $notes['blocked'] ) ? (string) $notes['blocked'] : '',
			'confirm' => isset( $notes['confirm'] ) ? (string) $notes['confirm'] : '',
		);
	}

	/** Originales de los módulos encendidos (los que no se dejan activar). */
	private static function blocked_files() {
		$blocked = array();
		$map     = self::map();
		foreach ( Modules::enabled() as $module ) {
			foreach ( isset( $map[ $module ] ) ? $map[ $module ]['files'] : array() as $name ) {
				$blocked[ $name ] = $module;
			}
		}
		return $blocked;
	}

	/** Plugins: activar el original de un módulo encendido se explica y no se hace. */
	public static function intercept_activation() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress comprueba el nonce después; aquí sólo se detiene.
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! in_array( $action, array( 'activate', 'activate-selected' ), true ) ) {
			return;
		}
		$files   = 'activate' === $action ? array( isset( $_REQUEST['plugin'] ) ? (string) wp_unslash( $_REQUEST['plugin'] ) : '' ) : array_map( 'strval', (array) ( isset( $_REQUEST['checked'] ) ? wp_unslash( $_REQUEST['checked'] ) : array() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- rutas de plugins, sólo se comparan.
		$blocked = self::blocked_files();
		$defs    = Modules::definitions();
		foreach ( $files as $file ) {
			$file = str_replace( '\\', '/', $file );
			$base = basename( $file );
			if ( ! isset( $blocked[ $base ] ) ) {
				// Una copia renombrada se reconoce por su cabecera «Woo:».
				$map = self::map();
				foreach ( Modules::enabled() as $module ) {
					if ( isset( $map[ $module ] ) && $map[ $module ]['woo'] && self::is_original( $file, array( 'files' => array(), 'woo' => $map[ $module ]['woo'] ) ) ) {
						$blocked[ $base ] = $module;
					}
				}
			}
			if ( isset( $blocked[ $base ] ) ) {
				wp_die(
					'<p>' . esc_html( sprintf( 'No se activó %1$s: DIGITALÍSIMO Tienda ya hace esto con su módulo «%2$s». Si prefieres el original, apaga primero ese módulo en Digitalisimo → Tienda.', $base, $defs[ $blocked[ $base ] ]['name'] ) ) . '</p><p><a href="' . esc_url( self_admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Volver a Plugins', 'digitalisimo-store' ) . '</a></p>',
					esc_html__( 'Ya lo hace DIGITALÍSIMO Tienda', 'digitalisimo-store' ),
					array( 'response' => 200 )
				);
			}
		}
	}

	/** En la fila del original, «Activar» se cambia por la explicación. */
	public static function action_links( $links, $file ) {
		$blocked = self::blocked_files();
		$base    = basename( str_replace( '\\', '/', (string) $file ) );
		if ( isset( $blocked[ $base ] ) && is_array( $links ) && isset( $links['activate'] ) ) {
			$links['activate'] = '<span>' . esc_html__( 'Ya lo hace DIGITALÍSIMO Tienda', 'digitalisimo-store' ) . '</span>';
		}
		return $links;
	}
}
