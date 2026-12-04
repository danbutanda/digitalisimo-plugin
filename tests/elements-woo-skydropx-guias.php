<?php
/**
 * Guías de Skydropx desde el Asistente y el MCP (`digitalisimo-woo/skydropx`, `mcp/class-skydropx-labels.php`): cotizar un
 * pedido y mostrar las opciones en llano, la tarjeta con el costo, hacer la guía sólo con confirmación, nunca dos guías
 * del mismo pedido (doble clic, clic simultáneo, guía ya hecha en el panel), saldo insuficiente, cancelar con su tarjeta
 * del reembolso, el lote de los pedidos pagados del día con el total y el tope de 20, permisos (`manage_woocommerce`) y
 * que el Client Secret y el token nunca salgan (D-0070).
 *
 * D-0060: NINGUNA llamada sale a Skydropx. `wp_remote_request()` es un doble que contesta como la API pública de
 * Skydropx PRO (`/api/v1`, según su documentación oficial) y anota cada petición; una ruta que no conoce hace fallar la
 * prueba. Sin WordPress, WooCommerce ni el plugin: dobles mínimos.
 */
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	set_error_handler(
		static function ( $severity, $message, $file, $line ) {
			throw new ErrorException( $message . ' en ' . basename( $file ) . ':' . $line, 0, $severity, $file, $line );
		}
	);
	$GLOBALS['g_checks'] = 0;
	function check( $ok, string $message ) {
		++$GLOBALS['g_checks'];
		if ( ! $ok ) {
			throw new RuntimeException( $message );
		}
	}

	const G_ID     = 'cid_GUIAS_0001';
	const G_SECRET = 'csk_SECRETO_GUIAS_9f8e7d6c5b4a';
	const G_TOKEN  = 'tok_ACCESO_GUIAS_1234567890';

	// -----------------------------------------------------------------------------------------------------------------
	// WordPress en memoria.
	class WP_Error {
		private $code;
		private $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
	function g_reset(): void {
		$GLOBALS['g'] = array(
			'options'    => array(
				'woocommerce_default_country' => 'MX:JAL',
				'woocommerce_store_address'   => 'Av. Vallarta 100',
				'woocommerce_store_address_2' => 'Col. Centro',
				'woocommerce_store_city'      => 'Guadalajara',
				'woocommerce_store_postcode'  => '44100',
				'blogname'                    => 'Tienda de Prueba',
				'admin_email'                 => 'tienda@example.test',
			),
			'transients' => array(),
			'caps'       => array( 'edit_shop_orders', 'read_private_shop_orders', 'edit_others_shop_orders', 'manage_woocommerce' ),
			'hooks'      => array(),
			'orders'     => array(),
			'http'       => array(),
			'api'        => array(),
			'next'       => array(),
		);
		g_api_defaults();
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['g']['hooks'][ $hook ][] = $callback;
	}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['g']['hooks'][ $hook ][] = $callback;
	}
	function apply_filters( $hook, $value, ...$args ) {
		foreach ( $GLOBALS['g']['hooks'][ $hook ] ?? array() as $callback ) {
			$value = call_user_func( $callback, $value, ...$args );
		}
		return $value;
	}
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['g']['options'] ) ? $GLOBALS['g']['options'][ $name ] : $default;
	}
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['g']['options'][ $name ] = $value;
		return true;
	}
	function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
		if ( isset( $GLOBALS['g']['on_lock'][ $name ] ) ) {
			$hook = $GLOBALS['g']['on_lock'][ $name ];
			unset( $GLOBALS['g']['on_lock'][ $name ] );
			$hook();
		}
		if ( array_key_exists( $name, $GLOBALS['g']['options'] ) ) {
			return false; // Como la columna única de wp_options: el segundo pierde.
		}
		$GLOBALS['g']['options'][ $name ] = $value;
		return true;
	}
	function delete_option( $name ) {
		unset( $GLOBALS['g']['options'][ $name ] );
		return true;
	}
	function get_transient( $name ) {
		return $GLOBALS['g']['transients'][ $name ] ?? false;
	}
	function set_transient( $name, $value, $ttl = 0 ) {
		$GLOBALS['g']['transients'][ $name ] = $value;
		return true;
	}
	function delete_transient( $name ) {
		unset( $GLOBALS['g']['transients'][ $name ] );
		return true;
	}
	function get_current_user_id() {
		return 7;
	}
	function get_current_blog_id() {
		return 1;
	}
	function current_user_can( $cap, ...$args ) {
		return in_array( $cap, $GLOBALS['g']['caps'], true );
	}
	function current_time( $format ) {
		return '2026-12-04';
	}
	function wp_json_encode( $value ) {
		return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
	function sanitize_textarea_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
	function esc_url_raw( $url ) {
		return (string) $url;
	}
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
	function wp_unslash( $value ) {
		return $value;
	}
	function wc_get_weight( $weight, $to, $from = '' ) {
		return (float) $weight; // La tienda pesa en kg.
	}
	function wc_get_dimension( $dimension, $to, $from = '' ) {
		return (float) $dimension; // La tienda mide en cm.
	}
	function wc_rest_check_post_permissions( $post_type, $context = 'read', $id = 0 ) {
		return current_user_can( 'edit_shop_orders' );
	}

	// -----------------------------------------------------------------------------------------------------------------
	// WooCommerce en memoria.
	class G_Product {
		public $p;
		public function __construct( array $p ) {
			$this->p = $p + array( 'virtual' => false );
		}
		public function get_name() {
			return $this->p['name'];
		}
		public function get_weight() {
			return $this->p['weight'];
		}
		public function get_length() {
			return $this->p['length'];
		}
		public function get_width() {
			return $this->p['width'];
		}
		public function get_height() {
			return $this->p['height'];
		}
		public function is_virtual() {
			return $this->p['virtual'];
		}
	}
	class G_Item {
		private $product;
		private $qty;
		public function __construct( $product, int $qty ) {
			$this->product = $product;
			$this->qty     = $qty;
		}
		public function get_product() {
			return $this->product;
		}
		public function get_quantity() {
			return $this->qty;
		}
	}
	class G_Line {
		public $meta = array();
		public function get_id() {
			return 900;
		}
		public function get_meta( $key, $single = true ) {
			return $this->meta[ $key ] ?? '';
		}
		public function update_meta_data( $key, $value ) {
			$this->meta[ $key ] = $value;
		}
	}
	class WC_Order {
		public $id;
		public $status;
		public $paid;
		public $meta  = array();
		public $notes = array();
		public $lines;
		public $items;
		public $addr;
		public $saves = 0;
		public function __construct( int $id, array $args = array() ) {
			$this->id     = $id;
			$this->status = $args['status'] ?? 'processing';
			$this->paid   = $args['paid'] ?? '2026-12-04';
			$this->lines  = array( new G_Line() );
			$this->items  = $args['items'] ?? array( new G_Item( new G_Product( array( 'name' => 'Taza', 'weight' => '0.8', 'length' => '20', 'width' => '15', 'height' => '10' ) ), 2 ) );
			$this->addr   = array_merge(
				array(
					'first_name' => 'Ana',
					'last_name'  => 'López',
					'company'    => '',
					'address_1'  => 'Calle Uno 12',
					'address_2'  => 'Col. Roma',
					'city'       => 'Ciudad de México',
					'state'      => 'CDMX',
					'postcode'   => '06700',
					'country'    => 'MX',
					'phone'      => '5512345678',
					'email'      => 'ana@example.test',
				),
				$args['addr'] ?? array()
			);
		}
		public function get_id() {
			return $this->id;
		}
		public function get_type() {
			return 'shop_order';
		}
		public function get_order_number() {
			return (string) $this->id;
		}
		public function get_status() {
			return $this->status;
		}
		public function get_meta( $key, $single = true ) {
			return $this->meta[ $key ] ?? '';
		}
		public function update_meta_data( $key, $value ) {
			$this->meta[ $key ] = $value;
		}
		public function get_items( $type = 'line_item' ) {
			return 'shipping' === $type ? $this->lines : $this->items;
		}
		public function add_order_note( $note, $is_customer_note = 0 ) {
			$this->notes[] = array( $note, $is_customer_note );
			return count( $this->notes );
		}
		public function save() {
			++$this->saves;
			return $this->id;
		}
		public function get_edit_order_url() {
			return 'https://tienda.test/wp-admin/post.php?post=' . $this->id . '&action=edit';
		}
		public function get_billing_phone() {
			return $this->addr['phone'];
		}
		public function get_billing_email() {
			return $this->addr['email'];
		}
		public function get_shipping_phone() {
			return $this->addr['phone'];
		}
	}
	foreach ( array( 'shipping', 'billing' ) as $g_kind ) {
		foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $g_field ) {
			// Los getters de WooCommerce existen de verdad (el código usa method_exists): se declaran en una subclase.
			$GLOBALS['g_getters'][] = "public function get_{$g_kind}_{$g_field}() { return \$this->addr['{$g_field}']; }";
		}
	}
	eval( 'class G_Order extends WC_Order { ' . implode( "\n", $GLOBALS['g_getters'] ) . ' }' );
	function wc_get_order( $id ) {
		if ( ! empty( $GLOBALS['g']['next'][ (int) $id ] ) ) {
			return array_shift( $GLOBALS['g']['next'][ (int) $id ] );
		}
		return $GLOBALS['g']['orders'][ (int) $id ] ?? false;
	}
	function wc_get_orders( $args ) {
		$out = array();
		foreach ( $GLOBALS['g']['orders'] as $order ) {
			if ( in_array( $order->status, (array) $args['status'], true ) && $order->paid === $args['date_paid'] ) {
				$out[] = $order->get_id();
			}
		}
		return $out;
	}
	class G_Wpdb {
		public $options = 'wp_options';
		public $rows    = array();
		public $kinds   = array();
		public function prepare( $query, ...$args ) {
			$i = 0;
			return preg_replace_callback( '/%s/', static function () use ( &$i, $args ) {
				return "'" . addslashes( (string) $args[ $i++ ] ) . "'";
			}, $query );
		}
		public function query( $sql ) {
			if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']*)', '([^']*)', 'no'\\)$/", $sql, $m ) ) {
				$this->kinds[] = 'INSERT';
				if ( isset( $this->rows[ $m[1] ] ) ) {
					return 0;
				}
				$this->rows[ $m[1] ] = $m[2];
				return 1;
			}
			if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
				$this->kinds[] = 'UPDATE';
				if ( ( $this->rows[ $m[2] ] ?? null ) !== $m[3] ) {
					return 0;
				}
				$this->rows[ $m[2] ] = $m[1];
				return 1;
			}
			check( false, 'SQL inesperado: ' . $sql );
		}
		public function get_var( $sql ) {
			preg_match( "/WHERE option_name = '([^']*)'$/", $sql, $m );
			return $this->rows[ $m[1] ] ?? null;
		}
		public function delete( $table, $where ) {
			unset( $this->rows[ $where['option_name'] ] );
			return 1;
		}
		public function replace( $table, $data ) {
			$this->kinds[]                     = 'REPLACE';
			$this->rows[ $data['option_name'] ] = (string) $data['option_value'];
			return 1;
		}
	}
	class G_Countries {
		public function get_states( $country ) {
			return 'MX' === $country ? array( 'JAL' => 'Jalisco', 'CDMX' => 'Ciudad de M&eacute;xico' ) : array();
		}
	}
	function WC() {
		static $wc;
		if ( ! $wc ) {
			$wc            = new stdClass();
			$wc->countries = new G_Countries();
		}
		return $wc;
	}
	function g_order( int $id, array $args = array() ) {
		$GLOBALS['g']['orders'][ $id ] = new G_Order( $id, $args );
		return $GLOBALS['g']['orders'][ $id ];
	}

	// -----------------------------------------------------------------------------------------------------------------
	// La API de Skydropx PRO, simulada (D-0060: nada sale a internet).
	function g_api_defaults(): void {
		$GLOBALS['g']['api'] = array(
			'balance'      => 5000.0,
			'credits_code' => 200,
			'rates'        => array(
				array( 'id' => 'rate-dhl', 'success' => true, 'provider_name' => 'dhl', 'provider_display_name' => 'DHL', 'provider_service_name' => 'Express', 'total' => '245.00', 'days' => 1, 'currency_code' => 'MXN' ),
				array( 'id' => 'rate-fedex', 'success' => true, 'provider_name' => 'fedex', 'provider_display_name' => 'FedEx', 'provider_service_name' => 'Estándar', 'total' => '187.50', 'days' => 2, 'currency_code' => 'MXN' ),
				array( 'id' => 'rate-bad', 'success' => false, 'provider_name' => 'estafeta', 'total' => '50.00', 'days' => 3, 'currency_code' => 'MXN' ),
			),
			'ship'         => null, // Respuesta de POST /shipments (callable o null: la normal).
			'cancel'       => array( 201, array( 'id' => 'c-1', 'reason' => 'Ya no es necesario', 'status' => 'reviewing', 'success' => true ) ),
			'shipments'    => array(),
			'seq'          => 0,
		);
	}
	/** Vuelven los precios de siempre, sin reiniciar la numeración ni los envíos ya hechos. */
	function g_api_defaults_keep_seq(): void {
		$keep = array( $GLOBALS['g']['api']['seq'], $GLOBALS['g']['api']['shipments'] );
		g_api_defaults();
		list( $GLOBALS['g']['api']['seq'], $GLOBALS['g']['api']['shipments'] ) = $keep;
	}
	function g_calls( string $match = '' ): array {
		return array_values(
			array_filter(
				$GLOBALS['g']['http'],
				static function ( $call ) use ( $match ) {
					return '' === $match || false !== strpos( $call['method'] . ' ' . $call['path'], $match );
				}
			)
		);
	}
	function wp_remote_request( $url, $args = array() ) {
		$method = $args['method'] ?? 'GET';
		$parts  = parse_url( $url );
		check( 'https' === $parts['scheme'] && 'api-pro.skydropx.com' === $parts['host'], 'Sólo la API de Skydropx PRO: ' . $url );
		$path = $parts['path'];
		$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$GLOBALS['g']['http'][] = array( 'method' => $method, 'path' => $path, 'body' => $body, 'headers' => $args['headers'] ?? array() );
		$api    = &$GLOBALS['g']['api'];
		$auth   = $args['headers']['Authorization'] ?? '';
		$answer = null;
		if ( 'POST /api/v1/oauth/token' === "$method $path" ) {
			$ok     = G_ID === ( $body['client_id'] ?? '' ) && G_SECRET === ( $body['client_secret'] ?? '' ) && 'client_credentials' === ( $body['grant_type'] ?? '' );
			$answer = $ok ? array( 200, array( 'access_token' => G_TOKEN, 'token_type' => 'Bearer', 'expires_in' => 7200 ) ) : array( 401, array( 'error' => 'invalid_client' ) );
		} elseif ( 'Bearer ' . G_TOKEN !== $auth ) {
			$answer = array( 401, array( 'error' => 'unauthorized' ) );
		} elseif ( 'POST /api/v1/quotations' === "$method $path" ) {
			check( isset( $body['quotation']['address_from']['postal_code'], $body['quotation']['address_to']['area_level3'], $body['quotation']['parcels'][0]['weight'] ), 'La cotización lleva origen, destino y paquete.' );
			$answer = array( 201, array( 'id' => 'q-' . ( ++$api['seq'] ), 'is_completed' => false, 'rates' => array() ) );
		} elseif ( 'GET' === $method && 0 === strpos( $path, '/api/v1/quotations/' ) ) {
			$qid    = substr( $path, 19 );
			$answer = array( 200, array( 'id' => $qid, 'is_completed' => true, 'rates' => array_map( static function ( $rate ) use ( $qid ) {
				$rate['id'] .= '-' . $qid; // Cada cotización trae sus propias tarifas.
				return $rate;
			}, $api['rates'] ) ) );
		} elseif ( 'GET /api/v1/finance/credits' === "$method $path" ) {
			$answer = array( $api['credits_code'], array( 'data' => array( 'balance' => $api['balance'], 'currency' => 'MXN' ) ) );
		} elseif ( 'POST /api/v1/shipments' === "$method $path" ) {
			$s = $body['shipment'];
			// Lo que exige la OpenAPI oficial de Skydropx PRO (POST /api/v1/shipments, «Envío nacional (MX)»).
			check( true === $s['unique_shipment'] && '' !== $s['rate_id'] && ! isset( $s['quotation_id'] ), 'El envío lleva rate_id y unique_shipment, y nada fuera del esquema.' );
			check( isset( $s['packages'][0] ) && '1' === $s['packages'][0]['package_number'] && '' !== $s['packages'][0]['consignment_note'] && '4G' === $s['packages'][0]['package_type'], 'El envío lleva packages con carta porte y empaque.' );
			foreach ( array( 'address_from' => array( 'street1', 'name', 'company', 'phone', 'email', 'reference' ), 'address_to' => array( 'street1', 'name', 'company', 'phone', 'email' ) ) as $side => $fields ) {
				foreach ( $fields as $field ) {
					check( '' !== ( $s[ $side ][ $field ] ?? '' ), "El envío lleva $field en $side." );
				}
				check( mb_strlen( $s[ $side ]['street1'] ) <= 45 && mb_strlen( $s[ $side ]['name'] ) <= 30 && mb_strlen( $s[ $side ]['company'] ) <= 60, "Largos de la especificación en $side." );
			}
			if ( is_callable( $api['ship'] ) ) {
				$answer = call_user_func( $api['ship'], $s );
			} else {
				// unique_shipment: la misma tarifa devuelve el mismo envío (sin cobrar otra vez).
				$id = $api['shipments'][ $s['rate_id'] ] ?? ( 'shp-' . ( ++$api['seq'] ) );
				$api['shipments'][ $s['rate_id'] ] = $id;
				$answer = array( 202, array( 'data' => array( 'id' => $id, 'type' => 'shipment', 'attributes' => array( 'workflow_status' => 'in_progress', 'carrier_name' => 'fedex', 'total' => '187.50' ) ), 'included' => array() ) );
			}
		} elseif ( 'GET' === $method && 0 === strpos( $path, '/api/v1/shipments/' ) && is_callable( $api['get_ship'] ?? null ) ) {
			$answer = call_user_func( $api['get_ship'], substr( $path, 18 ) );
		} elseif ( 'GET' === $method && 0 === strpos( $path, '/api/v1/shipments/' ) ) {
			$id     = substr( $path, 18 );
			$answer = array( 200, array( 'data' => array( 'id' => $id, 'type' => 'shipment', 'attributes' => array( 'workflow_status' => 'success', 'error_detail' => array( 'error_code' => null, 'error_message' => null ), 'carrier_name' => 'FedEx', 'master_tracking_number' => 'TRK' . strtoupper( substr( md5( $id ), 0, 8 ) ) ) ), 'included' => array( array( 'id' => 'p1', 'type' => 'package', 'attributes' => array( 'tracking_number' => 'TRK' . strtoupper( substr( md5( $id ), 0, 8 ) ), 'label_url' => 'https://labels.skydropx.test/' . $id . '.pdf', 'tracking_url_provider' => 'https://rastreo.skydropx.test/' . $id ) ) ) ) );
		} elseif ( 'POST' === $method && preg_match( '#^/api/v1/shipments/([^/]+)/cancellations$#', $path, $m ) ) {
			check( isset( $body['reason'], $body['shipment_id'] ) && $body['shipment_id'] === $m[1], 'La cancelación lleva el motivo y el envío.' );
			$answer = $api['cancel'];
		}
		check( null !== $answer, 'Petición que la prueba no conoce: ' . $method . ' ' . $path );
		return array( 'response' => array( 'code' => $answer[0] ), 'body' => json_encode( $answer[1] ) );
	}
	function wp_remote_retrieve_response_code( $response ) {
		return $response['response']['code'];
	}
	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}

	// -----------------------------------------------------------------------------------------------------------------
	// Elements: el módulo Woo con su autocarga, y el plugin de Skydropx «cargado».
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-woo/class-module.php';
	\Digitalisimo\Elements\Woo\Module::register_autoloader();
	define( 'SKYDROPX_VERSION', '2.1.5' );
	g_reset();
	$GLOBALS['g_pauses'] = 0;
	add_filter( 'digitalisimo_woo_skydropx_poll_wait', static function () {
		++$GLOBALS['g_pauses'];
		return 0;
	} );
	$GLOBALS['g_hooks_base'] = $GLOBALS['g']['hooks'];
}

namespace Digitalisimo\Elements\Woo\Mcp {
	// El plugin no está: sus metas son las de 2.1.5 (`Skydropx::meta_keys()` las usa si no encuentra sus clases).
}

namespace {
	use Digitalisimo\Elements\Woo\Mcp\Executor;
	use Digitalisimo\Elements\Woo\Mcp\Skydropx_Tool;
	use Digitalisimo\Elements\Woo\Mcp\Skydropx_Labels;
	use Digitalisimo\Elements\Woo\Mcp\Module as Mcp;

	$outputs = array();
	$run     = static function ( array $input ) use ( &$outputs ) {
		$result    = Executor::run( 'skydropx', $input );
		if ( 'label_options' === $input['action'] && is_array( $result ) && ! empty( $result['data']['options'] ) ) {
			$GLOBALS['g_choice'][ $input['order_id'] ] = array_column( $result['data']['options'], 'choice' );
		}
		$outputs[] = is_wp_error( $result ) ? $result->get_error_code() . ' ' . $result->get_error_message() : json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return $result;
	};
	$ok      = static function ( $result, string $what ) {
		check( ! is_wp_error( $result ), $what . ( is_wp_error( $result ) ? ' · ' . $result->get_error_code() . ': ' . $result->get_error_message() : '' ) );
		return $result;
	};
	$err     = static function ( $result, string $code, string $what ) {
		check( is_wp_error( $result ) && $code === $result->get_error_code(), $what . ' · ' . ( is_wp_error( $result ) ? $result->get_error_code() . ': ' . $result->get_error_message() : 'sin error: ' . json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );
		return $result;
	};
	$card    = static function ( array $input ) use ( &$outputs ) {
		$card      = Mcp::skydropx_card( null, 'digitalisimo-woo/skydropx', $input );
		$outputs[] = json_encode( $card, JSON_UNESCAPED_UNICODE );
		return $card;
	};
	$connect = static function () {
		$GLOBALS['g']['options'][ Skydropx_Labels::OPTION ] = array(
			'client_id'        => G_ID,
			'client_secret'    => G_SECRET,
			'sender_phone'     => '3311112222',
			'consignment_note' => '53102400',
			'package_type'     => '4G',
		);
	};
	// Lo que hace un cliente del MCP: primero la tarjeta (con su código de un solo uso) y, con el «sí», la misma llamada
	// con confirm:true y ese código.
	$pay = static function ( array $input ) use ( $run ) {
		$first = $run( array_diff_key( $input, array( 'confirm' => 1, 'confirm_code' => 1 ) ) );
		if ( is_wp_error( $first ) || empty( $first['needs_confirmation'] ) || '' === ( $first['data']['confirm_code'] ?? '' ) ) {
			return $first;
		}
		return $run( $input + array( 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) );
	};
	$N  = 'digitalisimo_woo_skydropx_guia_';
	$ch = static function ( int $order, int $n = 1 ): string {
		return $GLOBALS['g_choice'][ $order ][ $n - 1 ] ?? 'abcdef0123';
	};

	// =================================================================================================================
	// G0 · Las acciones existen y la descripción ya no manda «a mano al panel».
	$actions = Skydropx_Tool::actions();
	foreach ( array( 'label_options', 'create_label', 'cancel_label', 'batch_options', 'create_labels' ) as $action ) {
		check( in_array( $action, $actions, true ), "G0: la acción $action existe." );
	}
	$def = Skydropx_Tool::definition();
	check( false === strpos( $def['description'], 'se hace a mano en su panel' ) && false !== strpos( $def['description'], 'confirm:true' ), 'G0: la descripción ya no dice «se hace a mano en su panel» y pide confirm:true.' );
	check( $def['input_schema']['properties']['action']['enum'] === $actions, 'G0: el enum es el de las acciones.' );
	foreach ( array( 'create_label', 'cancel_label', 'create_labels' ) as $action ) {
		check( Skydropx_Tool::is_write( $action ) && array( array( 'manage_woocommerce' ) ) === Skydropx_Tool::capabilities( $action ), "G0: $action escribe y pide manage_woocommerce." );
	}
	check( ! Skydropx_Tool::is_write( 'label_options' ) && ! Skydropx_Tool::is_write( 'batch_options' ), 'G0: cotizar no escribe.' );

	// =================================================================================================================
	// G1 · Permisos: sin manage_woocommerce nada de guías, y ninguna llamada a Skydropx.
	$connect();
	g_order( 101 );
	$GLOBALS['g']['caps'] = array( 'edit_shop_orders', 'read_private_shop_orders' );
	foreach ( array(
		array( 'action' => 'label_options', 'order_id' => 101 ),
		array( 'action' => 'create_label', 'order_id' => 101, 'choice' => 'abcdef0123', 'confirm' => true ),
		array( 'action' => 'cancel_label', 'order_id' => 101, 'confirm' => true ),
		array( 'action' => 'batch_options' ),
		array( 'action' => 'create_labels', 'batch' => 'abcdef012345', 'confirm' => true ),
	) as $input ) {
		$err( $run( $input ), 'digitalisimo_woo_mcp_forbidden', 'G1: sin manage_woocommerce, ' . $input['action'] . ' se niega.' );
	}
	check( array() === g_calls(), 'G1: con el permiso negado no se llama a Skydropx.' );
	check( 'denied' === Digitalisimo\Elements\Woo\Mcp\Log::entries()[0]['result'], 'G1: la negativa queda en la bitácora.' );
	$GLOBALS['g']['caps'] = array( 'edit_shop_orders', 'read_private_shop_orders', 'edit_others_shop_orders', 'manage_woocommerce' );

	// G2 · Sin conectar la cuenta: dice dónde, sin llamar.
	unset( $GLOBALS['g']['options'][ Skydropx_Labels::OPTION ] );
	$e = $err( $run( array( 'action' => 'label_options', 'order_id' => 101 ) ), $N . 'connect', 'G2: sin Client ID y Client Secret' );
	check( false !== strpos( $e->get_error_message(), 'Guías de Skydropx' ) && array() === g_calls(), 'G2: dice dónde conectarla y no llama a Skydropx.' );
	$connect();

	// =================================================================================================================
	// G3 · Cotizar: las opciones en llano, de la más barata a la más cara, sin las que fallaron.
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 101 ) ), 'G3: label_options' );
	$o = $r['data']['options'];
	check( 2 === count( $o ) && 1 === $o[0]['option'] && 1 === preg_match( '/^[a-f0-9]{10}$/', $o[0]['choice'] ) && $o[0]['choice'] !== $o[1]['choice'] && 'FedEx' === $o[0]['carrier'] && 187.5 === $o[0]['price'] && 2 === $o[0]['days'], 'G3: FedEx primero (la más barata), sin la tarifa fallida: ' . json_encode( $o, JSON_UNESCAPED_UNICODE ) );
	check( 'FedEx (Estándar), llega en 2 días, $187.50 MXN con IVA' === $o[0]['text'] && 'DHL (Express), llega en 1 día, $245.00 MXN con IVA' === $o[1]['text'], 'G3: cada opción en llano: ' . $o[0]['text'] );
	check( false !== strpos( $r['notice'], 'confirm:true' ) && 5000.0 === $r['data']['balance'], 'G3: dice cómo seguir y el saldo.' );
	$quote = g_calls( 'POST /api/v1/quotations' )[0]['body']['quotation'];
	check( 'Jalisco' === $quote['address_from']['area_level1'] && 'Ciudad de México' === $quote['address_to']['area_level1'] && '' === $quote['address_to']['area_level3'] && '' === $quote['address_from']['area_level3'], 'G3: estados con su nombre; sin colonia conocida, vacía (la segunda línea de la dirección no es la colonia).' );
	check( array( 'length' => 20, 'width' => 15, 'height' => 20, 'weight' => 1.6 ) === $quote['parcels'][0], 'G3: un paquete con el peso de todo y las medidas apiladas: ' . json_encode( $quote['parcels'][0] ) );
	$token_calls = g_calls( '/oauth/token' );
	check( 1 === count( $token_calls ), 'G3: el token se pide una vez y se reutiliza.' );
	foreach ( g_calls() as $call ) {
		if ( false === strpos( $call['path'], '/oauth/token' ) ) {
			check( false === strpos( json_encode( $call ), G_SECRET ), 'G3: el Client Secret sólo viaja al pedir el token: ' . $call['path'] );
		}
	}

	// G4 · La tarjeta: lo sensible, muy claro.
	$c = $card( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => true ) );
	check( 'Voy a hacer la guía de envío del pedido 101 con FedEx (Estándar), que llega en 2 días' === $c['text'], 'G4: texto de la tarjeta: ' . $c['text'] );
	check( 'Esta guía cuesta $187.50 MXN (IVA incluido) y se cobra de tu cuenta de Skydropx. No se puede deshacer; si la cancelas después, Skydropx decide si te regresa el dinero.' === $c['final'], 'G4: el costo y que no se deshace: ' . $c['final'] );
	check( true === $c['ack'] && 'Sí, quiero pagar $187.50 MXN por esta guía.' === $c['ack_label'], 'G4: casilla extra con el monto.' );
	check( 'otra' === Mcp::skydropx_card( 'otra', 'digitalisimo-woo/orders', array() ), 'G4: otras herramientas, sin tocar.' );
	check( false !== strpos( $Mcp_card_str = json_encode( Mcp::skydropx_card( null, 'digitalisimo-woo/skydropx', array( 'action' => 'create_label', 'order_id' => '101', 'choice' => $ch( 101 ) ) ), JSON_UNESCAPED_UNICODE ), '$187.50 MXN' ), 'G4: con order_id como texto, la tarjeta dice el mismo costo.' );
	// G4b · Alguien vuelve a cotizar (otra pestaña, el MCP) y los precios cambian: la tarjeta y el cobro siguen atados a
	// la opción que vio la persona, no a la «opción 1» de la cotización nueva.
	$old_choice                    = $ch( 101 );
	$GLOBALS['g']['api']['rates'][1]['total'] = '199.00';
	$GLOBALS['g']['api']['rates'][0]['total'] = '150.00';
	$r2 = $ok( $run( array( 'action' => 'label_options', 'order_id' => 101 ) ), 'G4b: cotizar otra vez' );
	check( 'DHL' === $r2['data']['options'][0]['carrier'] && $old_choice !== $r2['data']['options'][0]['choice'], 'G4b: la nueva opción 1 es otra.' );
	$c = $card( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $old_choice ) );
	check( false !== strpos( $c['final'], '$187.50 MXN' ) && false !== strpos( $c['text'], 'FedEx' ), 'G4b: la tarjeta de la opción elegida no cambia: ' . $c['final'] );
	g_api_defaults_keep_seq();
	$GLOBALS['g_choice'][101] = array( $old_choice );

	// G5 · Sin confirmación no se hace nada.
	$before = count( g_calls() );
	$r      = $ok( $run( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ) ) ), 'G5: sin confirm' );
	check( ! empty( $r['needs_confirmation'] ) && false === $r['data']['done'] && $c['final'] === $r['data']['final'], 'G5: devuelve la tarjeta (el mismo texto) y no hace nada.' );
	check( count( g_calls() ) === $before && array() === g_calls( 'POST /api/v1/shipments' ) && '' === g_order_meta( 101 ), 'G5: ni una llamada a Skydropx ni nada en el pedido.' );
	check( 'create_label' !== ( Digitalisimo\Elements\Woo\Mcp\Log::entries()[0]['action'] ?? '' ), 'G5: la bitácora no anota un cobro que no hubo.' );
	$r = $ok( $run( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => false ) ), 'G5: confirm false' );
	check( ! empty( $r['needs_confirmation'] ) && array() === g_calls( 'POST /api/v1/shipments' ), 'G5: confirm false tampoco hace nada.' );

	// G6 · Cotizar → confirmar → crear.
	$r = $ok( $pay( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => true ) ), 'G6: create_label' );
	$d = $r['data'];
	$post = g_calls( 'POST /api/v1/shipments' );
	check( 1 === count( $post ) && 'rate-fedex-q-1' === $post[0]['body']['shipment']['rate_id'], 'G6: una sola guía con la tarifa que vio la persona (la de la primera cotización): ' . $post[0]['body']['shipment']['rate_id'] );
	check( 'Ana López' === $post[0]['body']['shipment']['address_to']['name'] && '3311112222' === $post[0]['body']['shipment']['address_from']['phone'], 'G6: destinatario y remitente.' );
	$sid = wc_get_order( 101 )->get_meta( Skydropx_Labels::META )['shipment_id'];
	check( $d['ready'] && 0 === strpos( $d['label_number'], 'TRK' ) && 'https://labels.skydropx.test/' . $sid . '.pdf' === $d['label_url'] && 187.5 === $d['cost'], 'G6: número de guía, etiqueta y costo: ' . json_encode( $d ) );
	check( 0 === strpos( $d['text'], 'Listo: hice la guía del pedido 101 con FedEx. Número de guía: TRK' ) && false !== strpos( $d['text'], 'Costó $187.50 MXN (IVA incluido) de tu saldo de Skydropx.' ), 'G6: lo dice en llano: ' . $d['text'] );
	$order = wc_get_order( 101 );
	$meta  = $order->get_meta( Skydropx_Labels::META );
	check( 'active' === $meta['status'] && 0 === strpos( $meta['shipment_id'], 'shp-' ) && $d['label_number'] === $meta['tracking'] && $d['label_url'] === $meta['label_url'], 'G6: el pedido guarda la guía.' );
	check( $d['label_number'] === $order->lines[0]->meta['Tracking Number'] && 'FedEx' === $order->lines[0]->meta['Tracking Company'] && 'https://rastreo.skydropx.test/' . $sid === $order->lines[0]->meta['Tracking URL'], 'G6: y el rastreo donde lo lee el plugin.' );
	check( 1 === count( $order->notes ) && 0 === $order->notes[0][1] && false !== strpos( $order->notes[0][0], 'número de guía ' . $d['label_number'] ) && false !== strpos( $order->notes[0][0], '$187.50 MXN (IVA incluido)' ), 'G6: nota privada en el pedido: ' . $order->notes[0][0] );
	check( ! array_filter( array_keys( $GLOBALS['g']['options'] ), static function ( $k ) { return 0 === strpos( $k, Skydropx_Labels::LOCK ); } ), 'G6: el candado se suelta.' );
	check( 2 === $order->saves, 'G6: el pedido anota la tarifa ANTES de pagar y la guía después.' );
	check( 'ok' === Digitalisimo\Elements\Woo\Mcp\Log::entries()[0]['result'] && 'create_label' === Digitalisimo\Elements\Woo\Mcp\Log::entries()[0]['action'], 'G6: queda en la bitácora.' );
	$label = $ok( $run( array( 'action' => 'label', 'order_id' => 101 ) ), 'G6: label' );
	check( $d['label_url'] === $label['data']['url'], 'G6: label da la etiqueta de la guía hecha aquí.' );

	// G7 · Doble clic: el segundo no hace otra.
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => true ) ), $N . 'has_label', 'G7: segundo clic' );
	check( 1 === count( g_calls( 'POST /api/v1/shipments' ) ) && false !== strpos( $e->get_error_message(), 'No hice otra ni se cobró nada' ), 'G7: no hay segunda guía: ' . $e->get_error_message() );
	$c = $card( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => true ) );
	check( empty( $c['ack'] ) && false !== strpos( $c['text'], 'ya tiene guía' ) && false !== strpos( $c['final'], 'ni se cobra nada' ), 'G7: la tarjeta también lo dice: ' . $c['text'] );
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 101 ) ), 'G7: label_options con guía' );
	check( true === $r['data']['has_label'] && array() === $r['data']['options'], 'G7: label_options no ofrece otra.' );

	// G8 · Clic simultáneo: otro proceso tiene el candado del mismo pedido y cotización.
	g_order( 102 );
	$ok( $run( array( 'action' => 'label_options', 'order_id' => 102 ) ), 'G8: opciones del 102' );
	// Otra petición tiene el candado del PEDIDO (con otra opción, desde otra pestaña o un lote): ésta no paga.
	add_option( Skydropx_Labels::lock_name( 102 ), (string) time() );
	$posts = count( g_calls( 'POST /api/v1/shipments' ) );
	foreach ( array( 1, 2 ) as $n ) {
		$err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102, $n ), 'confirm' => true ) ), $N . 'busy', "G8: el otro clic llegó primero (opción $n)" );
	}
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts && '' === g_order_meta( 102 ), 'G8: no se manda otra guía, con ninguna opción.' );
	delete_option( Skydropx_Labels::lock_name( 102 ) );
	// Otra petición pagó la guía justo antes de que ésta tomara el candado: con él, se lee el registro del pedido en la
	// base (no la copia que esta petición ya tenía) y no se paga otra.
	$six = g_order( 106 );
	$ok( $run( array( 'action' => 'label_options', 'order_id' => 106 ) ), 'G8: opciones del 106' );
	$first = $run( array( 'action' => 'create_label', 'order_id' => 106, 'choice' => $ch( 106 ) ) );
	$GLOBALS['g']['on_lock'][ Skydropx_Labels::lock_name( 106 ) ] = static function () {
		update_option( Skydropx_Labels::ledger_name( 106 ), json_encode( array( 's' => 'paid', 'key' => 'otra', 't' => time(), 'sid' => 'shp-otra' ) ) );
	};
	$e = $err( $run( array( 'action' => 'create_label', 'order_id' => 106, 'choice' => $ch( 106 ), 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) ), $N . 'has_label', 'G8: la otra petición ganó' );
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts && ! array_filter( array_keys( $GLOBALS['g']['options'] ), static function ( $k ) { return 0 === strpos( $k, Skydropx_Labels::LOCK ); } ), 'G8: no paga y suelta el candado: ' . $e->get_error_message() );
	unset( $GLOBALS['g']['orders'][106] );

	// G9 · Pedido con guía hecha en el panel de Skydropx (el plugin ya muestra su rastreo).
	$panel = g_order( 103 );
	$panel->lines[0]->meta = array( 'Tracking Number' => 'PANEL777', 'Tracking Company' => 'Estafeta', 'Tracking URL' => 'https://rastreo.test/PANEL777' );
	$calls = count( g_calls() );
	$r     = $ok( $run( array( 'action' => 'label_options', 'order_id' => 103 ) ), 'G9: opciones con guía del panel' );
	check( true === $r['data']['has_label'] && 'PANEL777' === $r['data']['label']['label_number'] && count( g_calls() ) === $calls, 'G9: avisa la guía existente sin cotizar.' );
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 103, 'choice' => $ch( 103 ), 'confirm' => true ) ), $N . 'has_label', 'G9: no hace otra' );
	check( false !== strpos( $e->get_error_message(), 'PANEL777' ) && count( g_calls() ) === $calls, 'G9: nombra la guía y no llama.' );

	// G10 · Saldo insuficiente, antes (saldo leído) y en Skydropx (no se pudo leer el saldo).
	$GLOBALS['g']['api']['balance'] = 50.0;
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102 ), 'confirm' => true ) ), $N . 'balance', 'G10: el saldo no alcanza' );
	check( 'Tu saldo de Skydropx es de $50.00 MXN y esta guía cuesta $187.50 MXN. No alcanza, así que no hice la guía ni se cobró nada. Recarga saldo en Skydropx y vuelve a intentarlo.' === $e->get_error_message(), 'G10: en llano: ' . $e->get_error_message() );
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts, 'G10: sin saldo no se intenta.' );
	$GLOBALS['g']['api']['credits_code'] = 500;
	$GLOBALS['g']['api']['ship']         = static function () {
		return array( 422, array( 'errors' => 'No tienes los créditos suficientes para este envío. Agrega créditos y continúa.' ) );
	};
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102 ), 'confirm' => true ) ), $N . 'rejected', 'G10: Skydropx dice que no alcanza' );
	check( 'Tu saldo de Skydropx no alcanza para esta guía ($187.50 MXN). Recarga saldo en Skydropx y vuelve a intentarlo. No se cobró nada.' === $e->get_error_message(), 'G10: Skydropx sin saldo, en llano: ' . $e->get_error_message() );
	check( 'rejected' === g_order_meta( 102 )['status'] && null === Skydropx_Labels::existing( wc_get_order( 102 ) ) && ! array_filter( array_keys( $GLOBALS['g']['options'] ), static function ( $k ) { return 0 === strpos( $k, Skydropx_Labels::LOCK ); } ), 'G10: el pedido sigue sin guía y el candado se suelta.' );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 422, array( 'error' => 'Cuenta bloqueada', 'error_code' => 'DEBT_LIMIT_REACHED' ) );
	};
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102 ), 'confirm' => true ) ), $N . 'rejected', 'G10: cuenta detenida por deuda' );
	check( false !== strpos( $e->get_error_message(), 'cargos extra pendientes' ), 'G10: la deuda, en llano.' );
	check( Digitalisimo_test_not_applied( $e ), 'G10: el Asistente sabe que no se hizo nada (prefijo y 4xx).' );

	// G11 · Skydropx no respondió: no se sabe; repetir usa la misma tarifa y Skydropx no cobra otra.
	$GLOBALS['g']['api']['credits_code'] = 200;
	$GLOBALS['g']['api']['balance']      = 5000.0;
	$GLOBALS['g']['api']['ship']         = static function () {
		return array( 503, array( 'message' => 'Service Unavailable' ) );
	};
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102 ), 'confirm' => true ) ), Skydropx_Labels::UNKNOWN, 'G11: sin respuesta' );
	$unknown = wc_get_order( 102 )->get_meta( Skydropx_Labels::META );
	check( 'unknown' === $unknown['status'] && false !== strpos( $e->get_error_message(), 'revisa en tu panel de Skydropx si ya existe una guía de este pedido' ), 'G11: el pedido recuerda la tarifa y pide revisar el panel: ' . $e->get_error_message() );
	check( ! Digitalisimo_test_not_applied( $e ), 'G11: el Asistente no lo da por no hecho.' );
	$GLOBALS['g']['api']['ship'] = null;
	// Enseguida, con otra opción: el candado sigue y lo explica; nada se manda.
	$posts = count( g_calls( 'POST /api/v1/shipments' ) );
	$e     = $err( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'choice' => $ch( 102, 2 ), 'confirm' => true ) ), Skydropx_Labels::UNKNOWN, 'G11: reintento inmediato' );
	check( false !== strpos( $e->get_error_message(), 'Otra petición está revisando' ) && count( g_calls( 'POST /api/v1/shipments' ) ) === $posts, 'G11: explica la espera y sigue dudoso: ' . $e->get_error_message() );
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 102 ) ), 'G11: opciones con resultado dudoso' );
	check( array() === $r['data']['options'] && false !== strpos( $r['notice'], 'se está haciendo en este momento; espera unos minutos' ), 'G11: no ofrece otras opciones; con el intento aún vigente dice que se está haciendo: ' . $r['notice'] );
	$err( $pay( array( 'action' => 'cancel_label', 'order_id' => 102, 'confirm' => true ) ), Skydropx_Labels::UNKNOWN, 'G11: cancelar un dudoso lo explica, sin «no se cobró nada»' );
	update_option( Skydropx_Labels::lock_name( 102 ), (string) ( time() - 700 ) ); // Pasaron más de 10 minutos.
	unset( $GLOBALS['g']['transients'][ Skydropx_Labels::QUOTE_CACHE . '7_1_102' ] ); // Y las opciones vencieron.
	$c = $card( array( 'action' => 'create_label', 'order_id' => 102 ) );
	check( false !== strpos( $c['final'], '$187.50 MXN' ) && true === $c['ack'], 'G11: la tarjeta del reintento dice el costo de la misma tarifa.' );
	$r    = $ok( $pay( array( 'action' => 'create_label', 'order_id' => 102, 'confirm' => true ) ), 'G11: repetir' );
	$last = g_calls( 'POST /api/v1/shipments' );
	$last = end( $last );
	check( $r['data']['ready'] && $unknown['rate']['rate_id'] === $last['body']['shipment']['rate_id'] && true === $last['body']['shipment']['unique_shipment'], 'G11: repite con la misma tarifa y unique_shipment.' );

	// G12 · Cotización vencida: no se cobra.
	g_order( 104 );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 104, 'choice' => $ch( 104 ), 'confirm' => true ) ), $N . 'expired', 'G12: sin opciones guardadas' );
	$c = $card( array( 'action' => 'create_label', 'order_id' => 104, 'choice' => $ch( 104 ) ) );
	check( empty( $c['ack'] ) && false !== strpos( $c['final'], 'no se cobrará nada' ), 'G12: la tarjeta dice que no se cobrará.' );

	// G13 · Faltan datos del cliente: en llano, sin cobrar.
	g_order( 105, array( 'addr' => array( 'phone' => '', 'address_1' => '' ) ) );
	$ok( $run( array( 'action' => 'label_options', 'order_id' => 105 ) ), 'G13: cotizar no pide teléfono' );
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 105, 'choice' => $ch( 105 ), 'confirm' => true ) ), $N . 'data', 'G13: faltan calle y teléfono' );
	check( false !== strpos( $e->get_error_message(), 'la calle del cliente y el teléfono del cliente' ), 'G13: dice qué falta: ' . $e->get_error_message() );

	// =================================================================================================================
	// G14 · Cancelar: tarjeta del reembolso, sin confirm nada, con confirm la pide.
	$c = $card( array( 'action' => 'cancel_label', 'order_id' => 101, 'confirm' => true ) );
	$tracking = wc_get_order( 101 )->get_meta( Skydropx_Labels::META )['tracking'];
	check( 'Voy a pedirle a Skydropx que cancele la guía ' . $tracking . ' del pedido 101' === $c['text'], 'G14: texto: ' . $c['text'] );
	check( 'La guía ya no servirá para mandar el paquete. Skydropx revisa la cancelación; si procede, el dinero vuelve a tu saldo de Skydropx. Skydropx no dice en cuántos días.' === $c['final'] && true === $c['ack'], 'G14: el reembolso, claro: ' . $c['final'] );
	$r = $ok( $run( array( 'action' => 'cancel_label', 'order_id' => 101 ) ), 'G14: sin confirm' );
	check( ! empty( $r['needs_confirmation'] ) && array() === g_calls( '/cancellations' ), 'G14: sin confirm no se cancela.' );
	$r = $ok( $pay( array( 'action' => 'cancel_label', 'order_id' => 101, 'confirm' => true ) ), 'G14: cancelar' );
	check( 1 === count( g_calls( 'POST /api/v1/shipments/' . $sid . '/cancellations' ) ) && false === $r['data']['approved'], 'G14: se pide a Skydropx.' );
	check( false !== strpos( $r['data']['text'], 'Skydropx revisa la cancelación. Si procede, el dinero vuelve a tu saldo de Skydropx' ), 'G14: en llano: ' . $r['data']['text'] );
	check( 'cancel_requested' === wc_get_order( 101 )->get_meta( Skydropx_Labels::META )['status'] && 2 === count( wc_get_order( 101 )->notes ), 'G14: el pedido lo anota.' );
	$err( $pay( array( 'action' => 'cancel_label', 'order_id' => 101, 'confirm' => true ) ), $N . 'cancel_requested', 'G14: no se pide dos veces' );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 101, 'choice' => $ch( 101 ), 'confirm' => true ) ), $N . 'has_label', 'G14: en revisión, no se hace otra' );
	// Aprobada: libera el pedido y quita el rastreo que veía el plugin.
	$GLOBALS['g']['api']['cancel'] = array( 201, array( 'id' => 'c-2', 'status' => 'approved', 'success' => true ) );
	$r = $ok( $pay( array( 'action' => 'cancel_label', 'order_id' => 102, 'confirm' => true ) ), 'G14: cancelación aprobada' );
	check( true === $r['data']['approved'] && 'cancelled' === wc_get_order( 102 )->get_meta( Skydropx_Labels::META )['status'] && '' === wc_get_order( 102 )->lines[0]->meta['Tracking Number'], 'G14: aprobada libera el pedido.' );
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 102 ) ), 'G14: después de cancelar' );
	check( false === $r['data']['has_label'] && $r['data']['options'], 'G14: ya se puede hacer otra.' );
	$GLOBALS['g']['api']['cancel'] = array( 422, array( 'error' => 'El envío ya fue recolectado' ) );
	$e = $err( $pay( array( 'action' => 'cancel_label', 'order_id' => 103, 'confirm' => true ) ), $N . 'cancel_rejected', 'G14: Skydropx no deja' );
	check( false !== strpos( $e->get_error_message(), 'El envío ya fue recolectado' ) && 1 === count( g_calls( 'POST /api/v1/shipments/PANEL777/cancellations' ) ), 'G14: la guía del panel se cancela por su número y el rechazo se explica.' );
	$err( $pay( array( 'action' => 'cancel_label', 'order_id' => 104, 'confirm' => true ) ), $N . 'no_label', 'G14: sin guía no hay qué cancelar' );

	// =================================================================================================================
	// G15 · Lote: los pagados de hoy, con el total y el tope de 20.
	for ( $i = 201; $i <= 223; $i++ ) {
		g_order( $i );
	}
	g_order( 224, array( 'paid' => '2026-12-03' ) ); // Ayer: no entra.
	g_order( 225, array( 'status' => 'pending' ) ); // Sin pagar: no entra.
	$with = g_order( 226 );
	$with->lines[0]->meta = array( 'Tracking Number' => 'YA123' );
	$GLOBALS['g_pauses'] = 0;
	$r = $ok( $run( array( 'action' => 'batch_options' ) ), 'G15: batch_options' );
	$b = $r['data'];
	check( 1 === $GLOBALS['g_pauses'], 'G15: las 20 cotizaciones se esperan juntas (una pausa, no veinte): ' . $GLOBALS['g_pauses'] );
	check( 20 === $b['count'] && 20 === $b['limit'] && 1 === preg_match( '/^[a-f0-9]{12}$/', $b['batch'] ), 'G15: 20 guías como mucho: ' . $b['count'] );
	// Del día y sin guía: 102 (cancelada y aprobada), 104 y 201-223 (25); 105 no tiene calle; 101, 103 y 226 tienen guía.
	check( 5 === $b['remaining'], 'G15: avisa los que quedan para otro lote: ' . $b['remaining'] );
	check( 187.5 * 20 === $b['total'] && '$3,750.00 MXN (IVA incluido)' === $b['total_text'], 'G15: el total: ' . $b['total_text'] );
	check( in_array( array( 'order_number' => '226', 'reason' => 'ya tiene guía' ), $b['skipped'], true ), 'G15: omite el que ya tiene guía.' );
	check( false !== strpos( $r['notice'], 'se hacen 20 como mucho por vez' ), 'G15: explica el tope: ' . $r['notice'] );
	$c = $card( array( 'action' => 'create_labels', 'batch' => $b['batch'], 'confirm' => true ) );
	check( 0 === strpos( $c['text'], 'Voy a hacer 20 guías de envío de los pedidos ' ) && false !== strpos( $c['text'], ' y 12 más, pagados el 4 de diciembre' ), 'G15: la tarjeta dice cuántas: ' . $c['text'] );
	check( 'En total cuestan $3,750.00 MXN (IVA incluido) y se cobran de tu cuenta de Skydropx. No se puede deshacer; si cancelas alguna después, Skydropx decide si te regresa el dinero. Hago 20 guías como mucho por vez, para que siempre veas el total antes de pagar.' === $c['final'], 'G15: y el TOTAL: ' . $c['final'] );
	check( true === $c['ack'] && 'Sí, quiero pagar $3,750.00 MXN por 20 guías.' === $c['ack_label'], 'G15: casilla con el total.' );
	$posts = count( g_calls( 'POST /api/v1/shipments' ) );
	$r     = $ok( $run( array( 'action' => 'create_labels', 'batch' => $b['batch'] ) ), 'G15: sin confirm' );
	check( ! empty( $r['needs_confirmation'] ) && count( g_calls( 'POST /api/v1/shipments' ) ) === $posts, 'G15: sin confirm no se hace ninguna.' );
	$GLOBALS['g']['api']['balance'] = 3000.0;
	$e = $err( $pay( array( 'action' => 'create_labels', 'batch' => $b['batch'], 'confirm' => true ) ), $N . 'balance', 'G15: el saldo no alcanza para el total' );
	check( false !== strpos( $e->get_error_message(), 'no hice ninguna ni se cobró nada' ) && count( g_calls( 'POST /api/v1/shipments' ) ) === $posts, 'G15: ninguna si no alcanza: ' . $e->get_error_message() );
	$GLOBALS['g']['api']['balance'] = 9000.0;
	$GLOBALS['g_pauses'] = 0;
	$r = $ok( $pay( array( 'action' => 'create_labels', 'batch' => $b['batch'], 'confirm' => true ) ), 'G15: crear el lote' );
	check( 1 === $GLOBALS['g_pauses'] && 20 === count( array_filter( array_column( $r['data']['created'], 'ready' ) ) ), 'G15: las 20 guías se esperan juntas y quedan listas: ' . $GLOBALS['g_pauses'] );
	check( 'active' === wc_get_order( 223 - 5 )->get_meta( Skydropx_Labels::META )['status'] && '' !== wc_get_order( 218 )->lines[0]->meta['Tracking Number'], 'G15: cada pedido guarda su guía.' );
	check( 20 === count( $r['data']['created'] ) && array() === $r['data']['failed'] && 3750.0 === $r['data']['charged'] && count( g_calls( 'POST /api/v1/shipments' ) ) === $posts + 20, 'G15: 20 guías, $3,750.00: ' . $r['data']['text'] );
	check( 'Hice 20 guías por $3,750.00 MXN (IVA incluido) de tu saldo de Skydropx.' === $r['data']['text'], 'G15: en llano.' );
	$e = $err( $pay( array( 'action' => 'create_labels', 'batch' => $b['batch'], 'confirm' => true ) ), $N . 'batch_used', 'G15: el mismo lote no se cobra dos veces' );
	check( false !== strpos( $e->get_error_message(), 'ya se usó' ), 'G15: lo dice: ' . $e->get_error_message() );
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts + 20, 'G15: repetir el lote no manda nada.' );
	$r = $ok( $run( array( 'action' => 'batch_options' ) ), 'G15: el siguiente lote' );
	check( 5 === $r['data']['count'] && 0 === $r['data']['remaining'], 'G15: quedan los 5 de después.' );

	// G16 · Entrada: choice con su forma (sin él no hay opción que pagar); batch con su forma.
	g_order( 107, array( 'paid' => '2026-12-01' ) );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 107, 'confirm' => true ) ), $N . 'expired', 'G16: sin choice no hay opción que pagar' );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 107, 'choice' => 'XYZ', 'confirm' => true ) ), 'digitalisimo_woo_mcp_input', 'G16: choice mal formado' );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 107, 'option' => 1, 'confirm' => true ) ), 'digitalisimo_woo_mcp_input', 'G16: option ya no existe' );
	$err( $pay( array( 'action' => 'create_labels', 'batch' => 'nada', 'confirm' => true ) ), 'digitalisimo_woo_mcp_input', 'G16: batch mal formado' );
	$err( $run( array( 'action' => 'create_label', 'order_id' => 107, 'choice' => $ch( 104 ), 'confirm' => 'sí' ) ), 'digitalisimo_woo_mcp_input', 'G16: confirm sólo booleano' );

	// =================================================================================================================
	// G18 · El candado con la base de datos: INSERT IGNORE (atómico) y uno abandonado lo toma sólo quien cambia su valor.
	$GLOBALS['wpdb'] = new G_Wpdb();
	g_order( 108, array( 'paid' => '2026-12-01' ) );
	$ok( $run( array( 'action' => 'label_options', 'order_id' => 108 ) ), 'G18: opciones' );
	$GLOBALS['wpdb']->rows[ Skydropx_Labels::lock_name( 108 ) ] = (string) time();
	$posts = count( g_calls( 'POST /api/v1/shipments' ) );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 108, 'choice' => $ch( 108 ), 'confirm' => true ) ), $N . 'busy', 'G18: candado tomado en la base' );
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts, 'G18: no se paga.' );
	$GLOBALS['wpdb']->rows[ Skydropx_Labels::lock_name( 108 ) ] = (string) ( time() - 700 );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 108, 'choice' => $ch( 108 ), 'confirm' => true ) ), 'G18: candado abandonado' );
	check( count( g_calls( 'POST /api/v1/shipments' ) ) === $posts + 1 && ! isset( $GLOBALS['wpdb']->rows[ Skydropx_Labels::lock_name( 108 ) ] ) && in_array( 'UPDATE', $GLOBALS['wpdb']->kinds, true ), 'G18: lo toma con UPDATE condicionado, paga una y lo suelta.' );
	unset( $GLOBALS['wpdb'] );

	// G19 · Skydropx dice que el envío falló: no se da por «no se hizo nada» y se pide revisar el saldo.
	g_order( 109, array( 'paid' => '2026-12-01' ) );
	$ok( $run( array( 'action' => 'label_options', 'order_id' => 109 ) ), 'G19: opciones' );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 202, array( 'data' => array( 'id' => 'shp-falla', 'attributes' => array( 'workflow_status' => 'failed', 'error_detail' => array( 'error_message' => 'Dirección no válida' ) ) ), 'included' => array() ) );
	};
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 109, 'choice' => $ch( 109 ), 'confirm' => true ) ), 'digitalisimo_woo_mcp_skydropx_label_failed', 'G19: envío fallido' );
	check( ! Digitalisimo_test_not_applied( $e ) && false !== strpos( $e->get_error_message(), 'Dirección no válida' ) && false !== stripos( $e->get_error_message(), 'revisa en tu saldo' ), 'G19: en llano y sin prometer que no se cobró: ' . $e->get_error_message() );
	$GLOBALS['g']['api']['ship'] = null;

	// =================================================================================================================
	// Revisión crítica de 6090da70 (casos A a L del revisor). Cada bloque falla con ese código.
	$fresh = static function () use ( $connect ) {
		g_reset();
		$connect();
		$GLOBALS['g_choice'] = array();
		$r = new ReflectionProperty( Skydropx_Labels::class, 'token' );
		if ( PHP_VERSION_ID < 80100 ) {
			$r->setAccessible( true );
		}
		$r->setValue( null, '' );
	};
	$last_post = static function () use ( &$posted ): array {
		$all = $posted();
		return end( $all );
	};
	$posted  = static function (): array {
		return array_values( array_filter( g_calls( 'POST /api/v1/shipments' ), static function ( $c ) {
			return '/api/v1/shipments' === $c['path'];
		} ) );
	};
	$nothing = static function ( $e ): bool {
		return is_wp_error( $e ) && 0 === strpos( $e->get_error_code(), 'digitalisimo_woo_skydropx_guia_' );
	};

	// G20 · Bloqueante 1 (caso A): un pedido «no se sabe» sigue dudoso aunque el reintento reciba un «no» de Skydropx;
	// nunca dice «no se cobró nada», no se libera y no deja pagar con otra tarifa.
	$fresh();
	g_order( 401 );
	$run( array( 'action' => 'label_options', 'order_id' => 401 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 504, array() );
	};
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 401, 'choice' => $ch( 401 ) ) ), Skydropx_Labels::UNKNOWN, 'G20: primer intento sin respuesta' );
	update_option( Skydropx_Labels::lock_name( 401 ), (string) ( time() - 700 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 422, array( 'errors' => array( 'rate_id' => array( 'has expired' ) ) ) );
	};
	$e = $pay( array( 'action' => 'create_label', 'order_id' => 401 ) );
	check( is_wp_error( $e ) && Skydropx_Labels::UNKNOWN === $e->get_error_code() && ! $nothing( $e ) && false === strpos( $e->get_error_message(), 'No se cobró nada' ), 'G20: el «no» al repetir no se vuelve «no se cobró nada»: ' . ( is_wp_error( $e ) ? $e->get_error_message() : 'sin error' ) );
	check( false !== strpos( $e->get_error_message(), 'revisa en tu panel de Skydropx si ya existe una guía de este pedido' ), 'G20: le dice en llano que revise su panel.' );
	check( 'unknown' === wc_get_order( 401 )->get_meta( Skydropx_Labels::META )['status'] && null !== Skydropx_Labels::existing( wc_get_order( 401 ) ), 'G20: el pedido sigue dudoso, no libre.' );
	$GLOBALS['g']['api']['ship'] = null;
	$before = count( $posted() );
	unset( $GLOBALS['g_choice'][401] );
	$run( array( 'action' => 'label_options', 'order_id' => 401 ) );
	check( empty( $GLOBALS['g_choice'][401] ), 'G20: no ofrece opciones nuevas.' );
	$e = $pay( array( 'action' => 'create_label', 'order_id' => 401, 'choice' => 'abcdef0123' ) );
	check( count( $posted() ) === $before + 1 && 0 === strpos( $last_post()['body']['shipment']['rate_id'], 'rate-fedex' ), 'G20: con otra opción, repite la MISMA tarifa (nunca otra guía).' );
	// Más de 96 horas: ya no repite; pide revisar a mano.
	$fresh();
	g_order( 402 );
	$run( array( 'action' => 'label_options', 'order_id' => 402 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 504, array() );
	};
	$pay( array( 'action' => 'create_label', 'order_id' => 402, 'choice' => $ch( 402 ) ) );
	$GLOBALS['g']['api']['ship'] = null;
	$meta                        = wc_get_order( 402 )->get_meta( Skydropx_Labels::META );
	$meta['started_ts']          = time() - 97 * 3600;
	wc_get_order( 402 )->update_meta_data( Skydropx_Labels::META, $meta );
	update_option( Skydropx_Labels::lock_name( 402 ), (string) ( time() - 700 ) );
	$before = count( $posted() );
	$e      = $pay( array( 'action' => 'create_label', 'order_id' => 402 ) );
	check( is_wp_error( $e ) && Skydropx_Labels::UNKNOWN === $e->get_error_code() && false !== strpos( $e->get_error_message(), 'más de 4 días' ) && count( $posted() ) === $before, 'G20: después de 96 horas no repite y pide revisar el panel: ' . ( is_wp_error( $e ) ? $e->get_error_message() : 'sin error' ) );

	// G21 · Bloqueante 1 (caso H): dudoso y el saldo ya no alcanza (pudo cobrarse ya): nunca «no alcanza, no se cobró nada».
	$fresh();
	g_order( 403 );
	$GLOBALS['g']['api']['balance'] = 200.0;
	$run( array( 'action' => 'label_options', 'order_id' => 403 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		$GLOBALS['g']['api']['balance'] = 12.5;
		return array( 504, array() );
	};
	$pay( array( 'action' => 'create_label', 'order_id' => 403, 'choice' => $ch( 403 ) ) );
	$GLOBALS['g']['api']['ship'] = null;
	update_option( Skydropx_Labels::lock_name( 403 ), (string) ( time() - 700 ) );
	$r = $pay( array( 'action' => 'create_label', 'order_id' => 403 ) );
	check( ! $nothing( $r ) && ! ( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'No alcanza' ) ), 'G21: con una guía dudosa el saldo no dice «no alcanza, no se cobró nada».' );
	check( ! is_wp_error( $r ) && $r['data']['ready'], 'G21: repite la misma tarifa (Skydropx devuelve la misma o la hace).' );

	// G22 · Bloqueante 1 (caso I): dudoso y el token falla al repetir: sigue dudoso, sin el 401 inventado como «no».
	$fresh();
	g_order( 404 );
	$run( array( 'action' => 'label_options', 'order_id' => 404 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 504, array() );
	};
	$pay( array( 'action' => 'create_label', 'order_id' => 404, 'choice' => $ch( 404 ) ) );
	$GLOBALS['g']['api']['ship'] = null;
	update_option( Skydropx_Labels::lock_name( 404 ), (string) ( time() - 700 ) );
	$GLOBALS['g']['transients'] = array_filter( $GLOBALS['g']['transients'], static function ( $k ) {
		return false === strpos( $k, 'token' );
	}, ARRAY_FILTER_USE_KEY );
	$tok = new ReflectionProperty( Skydropx_Labels::class, 'token' );
	if ( PHP_VERSION_ID < 80100 ) {
		$tok->setAccessible( true );
	}
	$tok->setValue( null, '' );
	$GLOBALS['g']['options'][ Skydropx_Labels::OPTION ]['client_secret'] = 'otro_secreto_mal_escrito';
	$e = $pay( array( 'action' => 'create_label', 'order_id' => 404 ) );
	check( is_wp_error( $e ) && Skydropx_Labels::UNKNOWN === $e->get_error_code() && false !== strpos( $e->get_error_message(), 'Client Secret' ), 'G22: sin token, sigue dudoso y lo dice: ' . ( is_wp_error( $e ) ? $e->get_error_code() . ' ' . $e->get_error_message() : 'sin error' ) );
	check( 'unknown' === wc_get_order( 404 )->get_meta( Skydropx_Labels::META )['status'], 'G22: el pedido no se libera.' );
	$connect();
	$run( array( 'action' => 'label_options', 'order_id' => 404 ) );
	$before = count( $posted() );
	$pay( array( 'action' => 'create_label', 'order_id' => 404, 'choice' => 'abcdef0123' ) );
	$rates = array_map( static function ( $c ) {
		return $c['body']['shipment']['rate_id'];
	}, array_slice( $posted(), $before ) );
	check( ! array_filter( $rates, static function ( $id ) {
		return 0 === strpos( $id, 'rate-dhl' );
	} ), 'G22: con la clave corregida no se paga otra paquetería: ' . json_encode( $rates ) );

	// G23 · Bloqueante 2 (caso D): otra copia del pedido, cargada antes de que la primera pagara, no paga otra guía.
	$fresh();
	g_order( 405 );
	$stale = clone wc_get_order( 405 );
	$run( array( 'action' => 'label_options', 'order_id' => 405 ) );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 405, 'choice' => $ch( 405, 1 ) ) ), 'G23: la primera paga' );
	$copies = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$copy        = clone $stale;
		$copy->lines = array( new G_Line() );
		$copies[]    = $copy;
	}
	$GLOBALS['g']['next'][405] = $copies;
	$r = $pay( array( 'action' => 'create_label', 'order_id' => 405, 'choice' => $ch( 405, 2 ) ) );
	$GLOBALS['g']['next'][405] = array();
	check( 1 === count( $posted() ), 'G23: con la copia vieja no sale una segunda guía: ' . count( $posted() ) );
	check( false !== strpos( is_wp_error( $r ) ? $r->get_error_message() : $r['notice'], 'pagada' ), 'G23: dice que ya está pagada.' );

	// G24 · Importante 3 (caso J): por el MCP, confirm:true sin el código de la tarjeta no cobra; el código sirve una vez,
	// sólo para ese pedido, esa tarifa y ese precio, y vence.
	$fresh();
	g_order( 406 );
	g_order( 407 );
	$run( array( 'action' => 'label_options', 'order_id' => 406 ) );
	$run( array( 'action' => 'label_options', 'order_id' => 407 ) );
	$err( $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ), 'confirm' => true ) ), $N . 'confirm_code', 'G24: confirm:true a la primera' );
	$first = $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ) ) );
	$code  = $first['data']['confirm_code'];
	check( 1 === preg_match( '/^[a-f0-9]{16}$/', $code ) && 15 === $first['data']['expires_in_minutes'] && false !== strpos( $first['data']['final'], '$187.50 MXN' ), 'G24: la tarjeta trae su código.' );
	$err( $run( array( 'action' => 'create_label', 'order_id' => 407, 'choice' => $ch( 407 ), 'confirm' => true, 'confirm_code' => $code ) ), $N . 'confirm_code', 'G24: el código de otro pedido no sirve' );
	$first = $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ) ) );
	$err( $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406, 2 ), 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) ), $N . 'confirm_code', 'G24: el código de otra tarifa no sirve' );
	$first = $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ) ) );
	$key   = Skydropx_Labels::CODE_CACHE . '7_' . $first['data']['confirm_code'];
	$GLOBALS['g']['transients'][ $key ]['expires'] = time() - 1;
	$err( $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ), 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) ), $N . 'confirm_code', 'G24: el código vencido no sirve' );
	check( array() === $posted(), 'G24: nada se cobró.' );
	$first = $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ) ) );
	$ok( $run( array( 'action' => 'create_label', 'order_id' => 406, 'choice' => $ch( 406 ), 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) ), 'G24: con su código, cobra' );
	g_order( 408 );
	$run( array( 'action' => 'label_options', 'order_id' => 408 ) );
	$again = $run( array( 'action' => 'create_label', 'order_id' => 408, 'choice' => $ch( 408 ), 'confirm' => true, 'confirm_code' => $first['data']['confirm_code'] ) );
	check( is_wp_error( $again ) && 1 === count( $posted() ), 'G24: un código no se usa dos veces.' );
	// El Asistente: la tarjeta guarda confirm y el código (server_input) y se ejecutan con lo que propuso el modelo.
	$c = $card( array( 'action' => 'create_label', 'order_id' => 408, 'choice' => $ch( 408 ) ) );
	check( true === $c['server_input']['confirm'] && 1 === preg_match( '/^[a-f0-9]{16}$/', $c['server_input']['confirm_code'] ), 'G24: la tarjeta del Asistente trae su código.' );
	$ok( $run( array_merge( array( 'action' => 'create_label', 'order_id' => 408, 'choice' => $ch( 408 ) ), $c['server_input'] ) ), 'G24: el Asistente cobra con el código de su tarjeta' );
	// El lote, igual.
	g_order( 409 );
	g_order( 410 );
	$b = $run( array( 'action' => 'batch_options' ) );
	$err( $run( array( 'action' => 'create_labels', 'batch' => $b['data']['batch'], 'confirm' => true ) ), $N . 'confirm_code', 'G24: el lote sin código' );
	check( 2 === count( $posted() ), 'G24: el lote sin código no cobra.' );
	$ok( $pay( array( 'action' => 'create_labels', 'batch' => $b['data']['batch'] ) ), 'G24: el lote con su código' );

	// G25 · Importante 4 (caso E): nada se recorta en silencio; la colonia no es la segunda línea de la dirección.
	$fresh();
	g_order( 411, array( 'addr' => array( 'address_1' => 'Prolongación Boulevard Venustiano Carranza Oriente número 4321 interior 12-B', 'address_2' => 'Depto 4 tocar timbre rojo' ) ) );
	$r = $run( array( 'action' => 'label_options', 'order_id' => 411 ) );
	check( false !== strpos( $r['notice'], 'la dirección es muy larga para la paquetería' ), 'G25: avisa antes de pagar: ' . $r['notice'] );
	$e = $err( $pay( array( 'action' => 'create_label', 'order_id' => 411, 'choice' => $ch( 411 ) ) ), $N . 'too_long', 'G25: la calle larga' );
	check( false !== strpos( $e->get_error_message(), 'acórtalo en el pedido' ) || false !== stripos( $e->get_error_message(), 'Acórtalo en el pedido' ), 'G25: dice qué hacer: ' . $e->get_error_message() );
	check( false !== strpos( $e->get_error_message(), 'No se cobró nada' ) && array() === $posted(), 'G25: no se cobra.' );
	g_order( 412, array( 'addr' => array( 'first_name' => 'María Guadalupe Fernanda', 'last_name' => 'Rodríguez Hernández' ) ) );
	$run( array( 'action' => 'label_options', 'order_id' => 412 ) );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 412, 'choice' => $ch( 412 ) ) ), $N . 'too_long', 'G25: el nombre largo' );
	$q = g_calls( 'POST /api/v1/quotations' )[0]['body']['quotation']['address_to'];
	check( '' === $q['area_level3'], 'G25: «Depto 4…» no va como colonia.' );
	$with = g_order( 413 );
	$with->meta['_shipping_colonia'] = 'Roma Norte';
	$run( array( 'action' => 'label_options', 'order_id' => 413 ) );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 413, 'choice' => $ch( 413 ) ) ), 'G25: pedido normal' );
	$to = $last_post()['body']['shipment']['address_to'];
	check( 'Roma Norte' === $to['area_level3'] && 'Col. Roma' === $to['reference'] && 'Calle Uno 12' === $to['street1'] && 'Ana López' === $to['name'], 'G25: la colonia real, la segunda línea como referencia y todo completo: ' . json_encode( $to, JSON_UNESCAPED_UNICODE ) );

	// G26 · Importante 5 (casos B y C): refresh_label saca de los estados sin salida.
	$fresh();
	g_order( 414 );
	$GLOBALS['g']['api']['get_ship'] = static function ( $id ) {
		return array( 200, array( 'data' => array( 'id' => $id, 'attributes' => array( 'workflow_status' => 'in_progress' ) ), 'included' => array() ) );
	};
	$run( array( 'action' => 'label_options', 'order_id' => 414 ) );
	$r = $ok( $pay( array( 'action' => 'create_label', 'order_id' => 414, 'choice' => $ch( 414 ) ) ), 'G26: pagada y en proceso' );
	check( false === $r['data']['ready'], 'G26: todavía sin etiqueta.' );
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 414 ) ), 'G26: opciones de una guía en proceso' );
	check( array() === $r['data']['options'] && false !== strpos( $r['notice'], 'refresh_label' ), 'G26: no ofrece pagar otra mientras se genera.' );
	$GLOBALS['g']['api']['get_ship'] = static function ( $id ) {
		return array( 200, array( 'data' => array( 'id' => $id, 'attributes' => array( 'workflow_status' => 'failed', 'error_detail' => array( 'error_message' => 'Direccion invalida' ) ) ), 'included' => array() ) );
	};
	$r = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 414 ) ), 'G26: revisar la guía fallida' );
	check( 'failed' === $r['data']['state'] && false !== stripos( $r['data']['text'], 'revisa en tu saldo de Skydropx' ) && false !== strpos( $r['data']['text'], 'Direccion invalida' ), 'G26: la fallida se dice en llano: ' . $r['data']['text'] );
	$GLOBALS['g']['api']['get_ship'] = null;
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 414 ) ), 'G26: después de fallar' );
	check( $r['data']['options'], 'G26: ya se puede hacer otra.' );
	// La cancelación en revisión.
	g_order( 415 );
	$run( array( 'action' => 'label_options', 'order_id' => 415 ) );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 415, 'choice' => $ch( 415 ) ) ), 'G26: guía lista' );
	$r = $ok( $pay( array( 'action' => 'cancel_label', 'order_id' => 415 ) ), 'G26: cancelar (en revisión)' );
	check( false !== strpos( $r['data']['text'], 'revisa la guía del pedido 415' ), 'G26: dice cómo saber cómo va.' );
	$r = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 415 ) ), 'G26: revisar la cancelación' );
	check( 'cancel_requested' === $r['data']['state'] && false !== strpos( $r['data']['text'], 'sigue revisando' ), 'G26: en revisión, qué hacer: ' . $r['data']['text'] );
	$GLOBALS['g']['api']['get_ship'] = static function ( $id ) {
		return array( 200, array( 'data' => array( 'id' => $id, 'attributes' => array( 'workflow_status' => 'success', 'tracking_status' => 'canceled' ) ), 'included' => array() ) );
	};
	$r = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 415 ) ), 'G26: cancelación aplicada' );
	check( 'cancelled' === $r['data']['state'] && '' === wc_get_order( 415 )->lines[0]->meta['Tracking Number'], 'G26: cancelada, sin el rastreo que veía el cliente.' );
	$GLOBALS['g']['api']['get_ship'] = null;
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 415 ) ), 'G26: tras la cancelación' );
	check( $r['data']['options'], 'G26: ya se puede hacer otra.' );
	// Un dudoso que la persona revisó a mano: se libera sólo con su tarjeta y su código.
	g_order( 416 );
	$run( array( 'action' => 'label_options', 'order_id' => 416 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 504, array() );
	};
	$pay( array( 'action' => 'create_label', 'order_id' => 416, 'choice' => $ch( 416 ) ) );
	$GLOBALS['g']['api']['ship'] = null;
	$r = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 416 ) ), 'G26: revisar un dudoso' );
	check( true === $r['data']['needs_check'] && false !== strpos( $r['data']['text'], 'panel de Skydropx' ), 'G26: pide revisar el panel.' );
	// Recién intentado: ni la tarjeta ni la acción lo liberan.
	$c = $card( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true ) );
	check( empty( $c['ack'] ) && empty( $c['server_input'] ) && false !== strpos( $c['final'], 'se está haciendo en este momento' ), 'G26: con el intento vigente la tarjeta no ofrece liberar: ' . $c['final'] );
	$err( $pay( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true ) ), $N . 'release_wait', 'G26: no libera con el intento vigente' );
	update_option( Skydropx_Labels::lock_name( 416 ), (string) ( time() - 700 ) );
	$c = $card( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true ) );
	check( empty( $c['ack'] ) && false !== strpos( $c['final'], 'espera 15 minutos' ), 'G26: tampoco antes de 15 minutos desde el último intento: ' . $c['final'] );
	$meta             = wc_get_order( 416 )->get_meta( Skydropx_Labels::META );
	$meta['last_try'] = time() - 16 * 60;
	$meta['started_ts'] = time() - 16 * 60;
	wc_get_order( 416 )->update_meta_data( Skydropx_Labels::META, $meta );
	$c = $card( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true ) );
	check( true === $c['ack'] && false !== strpos( $c['final'], 'cobrará las dos' ), 'G26: pasado el plazo, la tarjeta de liberar avisa el riesgo: ' . $c['final'] );
	$err( $run( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true, 'confirm' => true ) ), $N . 'confirm_code', 'G26: liberar sin código' );
	$r = $ok( $pay( array( 'action' => 'refresh_label', 'order_id' => 416, 'release' => true ) ), 'G26: liberar con su código' );
	check( 'released' === $r['data']['state'] && null === Skydropx_Labels::existing( wc_get_order( 416 ) ), 'G26: el pedido queda libre.' );

	// G27 · Menores: lote con un dudoso (caso K), un 3xx en el lote (caso L), pedidos cancelados o reembolsados (caso G)
	// y la descripción de label.
	$fresh();
	g_order( 417 );
	g_order( 418 );
	$b = $run( array( 'action' => 'batch_options' ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		static $n = 0;
		return 1 === ++$n ? array( 504, array() ) : array( 202, array( 'data' => array( 'id' => 'shp-k' . $n, 'attributes' => array( 'workflow_status' => 'in_progress' ) ), 'included' => array() ) );
	};
	$pay( array( 'action' => 'create_labels', 'batch' => $b['data']['batch'] ) );
	$GLOBALS['g']['api']['ship'] = null;
	$b2 = $run( array( 'action' => 'batch_options' ) );
	check( in_array( array( 'order_number' => '417', 'reason' => 'no se sabe si se hizo su guía; revísalo en tu panel de Skydropx' ), $b2['data']['skipped'], true ), 'G27: el dudoso sale como «no se sabe»: ' . json_encode( $b2['data']['skipped'], JSON_UNESCAPED_UNICODE ) );
	$fresh();
	g_order( 419 );
	g_order( 420 );
	g_order( 421 );
	$b = $run( array( 'action' => 'batch_options' ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		static $n = 0;
		return 2 === ++$n ? array( 302, array() ) : array( 202, array( 'data' => array( 'id' => 'shp-l' . $n, 'attributes' => array( 'workflow_status' => 'in_progress' ) ), 'included' => array() ) );
	};
	$r = $pay( array( 'action' => 'create_labels', 'batch' => $b['data']['batch'] ) );
	$GLOBALS['g']['api']['ship'] = null;
	check( ! is_wp_error( $r ) && 2 === count( $r['data']['created'] ) && 1 === count( $r['data']['failed'] ), 'G27: un 3xx no tumba el lote: ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['notice'] ) );
	check( 'unknown' === wc_get_order( 420 )->get_meta( Skydropx_Labels::META )['status'] && in_array( wc_get_order( 421 )->get_meta( Skydropx_Labels::META )['status'], array( 'pending', 'active' ), true ), 'G27: el del 3xx queda dudoso y el siguiente se hace.' );
	$fresh();
	g_order( 422, array( 'status' => 'refunded' ) );
	$err( $run( array( 'action' => 'label_options', 'order_id' => 422 ) ), $N . 'order_status', 'G27: reembolsado, sin opciones' );
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 422, 'choice' => 'abcdef0123' ) ), $N . 'order_status', 'G27: reembolsado, sin guía' );
	g_order( 423, array( 'status' => 'cancelled' ) );
	$b = $run( array( 'action' => 'batch_options', 'statuses' => array( 'refunded', 'cancelled' ) ) );
	check( 0 === $b['data']['count'] && in_array( array( 'order_number' => '423', 'reason' => 'está cancelado' ), $b['data']['skipped'], true ), 'G27: el lote no incluye cancelados ni reembolsados.' );
	check( false !== strpos( Skydropx_Tool::definition()['description'], 'label (order_id: el enlace de la etiqueta; si la guía se hizo aquí, la de Skydropx tal cual' ), 'G27: la descripción de label dice lo que entrega.' );

	// =================================================================================================================
	// Segunda revisión crítica de 1c1f3a5b (casos T1 a T6). Cada bloque falla con ese código.

	// G28 · Frena (caso T2): Skydropx dice «en proceso» (409) y no se puede liberar el pedido enseguida.
	$fresh();
	g_order( 430 );
	$run( array( 'action' => 'label_options', 'order_id' => 430 ) );
	$GLOBALS['g']['api']['ship'] = static function () {
		return array( 409, array( 'message' => 'processing' ) );
	};
	$err( $pay( array( 'action' => 'create_label', 'order_id' => 430, 'choice' => $ch( 430 ) ) ), Skydropx_Labels::UNKNOWN, 'G28: en proceso' );
	$GLOBALS['g']['api']['ship'] = null;
	$c = $card( array( 'action' => 'refresh_label', 'order_id' => 430, 'release' => true ) );
	check( empty( $c['ack'] ) && empty( $c['server_input'] ), 'G28: la tarjeta no ofrece liberar.' );
	$e = $err( $pay( array( 'action' => 'refresh_label', 'order_id' => 430, 'release' => true ) ), $N . 'release_wait', 'G28: no libera' );
	check( 'unknown' === wc_get_order( 430 )->get_meta( Skydropx_Labels::META )['status'] && false !== strpos( $e->get_error_message(), 'No se cambió nada' ), 'G28: el pedido sigue dudoso: ' . $e->get_error_message() );
	$run( array( 'action' => 'label_options', 'order_id' => 430 ) );
	$before = count( $posted() );
	$pay( array( 'action' => 'create_label', 'order_id' => 430, 'choice' => $ch( 430, 2 ) ) );
	check( ! array_filter( array_slice( $posted(), $before ), static function ( $c ) {
		return 0 === strpos( $c['body']['shipment']['rate_id'], 'rate-dhl' );
	} ), 'G28: no se paga otra paquetería.' );

	// G29 · Frena (caso T3): con la petición original todavía en vuelo, otra pestaña ve «se está haciendo» y no libera.
	$fresh();
	g_order( 431 );
	$run( array( 'action' => 'label_options', 'order_id' => 431 ) );
	$GLOBALS['g_t3'] = array();
	$GLOBALS['g']['api']['ship'] = static function () use ( $run, $pay ) {
		static $depth = 0;
		if ( 0 === $depth++ ) {
			$GLOBALS['g_t3']['options'] = $run( array( 'action' => 'label_options', 'order_id' => 431 ) );
			$GLOBALS['g_t3']['release'] = $pay( array( 'action' => 'refresh_label', 'order_id' => 431, 'release' => true ) );
		}
		return array( 202, array( 'data' => array( 'id' => 'shp-t3-' . $depth, 'attributes' => array( 'workflow_status' => 'in_progress' ) ), 'included' => array() ) );
	};
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 431, 'choice' => $ch( 431 ) ) ), 'G29: la petición original' );
	$GLOBALS['g']['api']['ship'] = null;
	check( false !== strpos( $GLOBALS['g_t3']['options']['notice'], 'se está haciendo en este momento; espera unos minutos' ) && false === strpos( $GLOBALS['g_t3']['options']['notice'], 'no respondió bien' ), 'G29: en llano, se está haciendo: ' . $GLOBALS['g_t3']['options']['notice'] );
	check( is_wp_error( $GLOBALS['g_t3']['release'] ) && $N . 'release_wait' === $GLOBALS['g_t3']['release']->get_error_code(), 'G29: la otra pestaña no lo libera.' );
	check( in_array( wc_get_order( 431 )->get_meta( Skydropx_Labels::META )['status'], array( 'pending', 'active' ), true ) && 1 === count( $posted() ), 'G29: queda la guía de la petición original, una sola.' );

	// G30 · Menor (caso T4): un registro «pagada» sin la guía en el pedido se consulta a Skydropx y se completa.
	$fresh();
	g_order( 432 );
	update_option( Skydropx_Labels::ledger_name( 432 ), json_encode( array( 's' => 'paid', 'key' => 'x', 't' => time() - 30 * 86400, 'sid' => 'shp-viejo' ) ) );
	$gets = count( g_calls( 'GET /api/v1/shipments/' ) );
	$r    = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 432 ) ), 'G30: revisar el registro huérfano' );
	check( count( g_calls( 'GET /api/v1/shipments/shp-viejo' ) ) === 1 && false === strpos( $r['notice'], 'otra ventana' ), 'G30: le pregunta a Skydropx en vez de decir «otra ventana»: ' . $r['notice'] );
	check( 'active' === $r['data']['state'] && 'active' === wc_get_order( 432 )->get_meta( Skydropx_Labels::META )['status'] && '' !== wc_get_order( 432 )->lines[0]->meta['Tracking Number'], 'G30: el pedido queda con su guía.' );

	// G31 · Menor (caso T5): una guía con número y etiqueta no se vuelve fallida por un error_detail con avisos.
	$fresh();
	g_order( 433 );
	$run( array( 'action' => 'label_options', 'order_id' => 433 ) );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 433, 'choice' => $ch( 433 ) ) ), 'G31: guía lista' );
	$GLOBALS['g']['api']['get_ship'] = static function ( $id ) {
		return array( 200, array( 'data' => array( 'id' => $id, 'attributes' => array( 'workflow_status' => 'completed', 'master_tracking_number' => 'TRK1', 'error_detail' => array( 'error_message' => 'aviso de la paquetería' ) ) ), 'included' => array( array( 'attributes' => array( 'tracking_number' => 'TRK1', 'label_url' => 'https://labels.skydropx.test/x.pdf' ) ) ) ) );
	};
	$r = $ok( $run( array( 'action' => 'refresh_label', 'order_id' => 433 ) ), 'G31: revisar' );
	$GLOBALS['g']['api']['get_ship'] = null;
	check( 'active' === $r['data']['state'] && 'active' === wc_get_order( 433 )->get_meta( Skydropx_Labels::META )['status'] && '' !== wc_get_order( 433 )->lines[0]->meta['Tracking Number'], 'G31: sigue vigente con su rastreo.' );

	// G32 · Menor: el registro por pedido va por la base (`$wpdb->replace`) y se lee de ahí.
	$fresh();
	$GLOBALS['wpdb'] = new G_Wpdb();
	g_order( 434 );
	$run( array( 'action' => 'label_options', 'order_id' => 434 ) );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 434, 'choice' => $ch( 434 ) ) ), 'G32: guía con la base' );
	$row = json_decode( $GLOBALS['wpdb']->rows[ Skydropx_Labels::ledger_name( 434 ) ] ?? '', true );
	check( in_array( 'REPLACE', $GLOBALS['wpdb']->kinds, true ) && 'paid' === ( $row['s'] ?? '' ) && ! isset( $GLOBALS['g']['options'][ Skydropx_Labels::ledger_name( 434 ) ] ), 'G32: el registro se escribe con REPLACE en la base.' );
	$copy = new G_Order( 434 );
	check( 'pending' === Skydropx_Labels::existing( $copy )['status'], 'G32: una copia sin la guía la ve por el registro de la base.' );
	unset( $GLOBALS['wpdb'] );

	// G33 · Menores: sin colonia no se bloquea pero se avisa, y los avisos mencionan el código de la tarjeta.
	$fresh();
	g_order( 435 );
	$r = $ok( $run( array( 'action' => 'label_options', 'order_id' => 435 ) ), 'G33: opciones sin colonia' );
	check( isset( $r['data']['warnings'][0] ) && false !== strpos( $r['data']['warnings'][0], 'colonia' ) && false !== strpos( $r['notice'], 'podría pedirla' ), 'G33: avisa que falta la colonia.' );
	check( false !== strpos( $r['notice'], 'confirm_code' ), 'G33: el aviso de las opciones menciona el código.' );
	$ok( $pay( array( 'action' => 'create_label', 'order_id' => 435, 'choice' => $ch( 435 ) ) ), 'G33: sin colonia, la guía se hace' );
	g_order( 436 );
	$b = $run( array( 'action' => 'batch_options' ) );
	check( false !== strpos( $b['notice'], 'confirm_code' ), 'G33: el aviso del lote menciona el código.' );

	// =================================================================================================================
	// G17 · La clave nunca sale (D-0070): respuestas, errores, tarjetas, notas, metas del pedido y bitácora.
	$visible = implode( "\n", $outputs );
	foreach ( $GLOBALS['g']['orders'] as $order ) {
		$visible .= json_encode( array( $order->notes, $order->meta, array_map( static function ( $l ) { return $l->meta; }, $order->lines ) ), JSON_UNESCAPED_UNICODE );
	}
	$visible .= json_encode( Digitalisimo\Elements\Woo\Mcp\Log::entries() );
	foreach ( array( G_SECRET, G_TOKEN, substr( G_SECRET, 4, 12 ), substr( G_TOKEN, 4, 12 ) ) as $secret ) {
		check( false === strpos( $visible, $secret ), 'G17: la clave o el token no aparecen: ' . substr( $secret, 0, 4 ) );
	}
	// Ajustes: el campo del secreto nunca imprime el valor guardado, y vacío conserva el guardado.
	ob_start();
	Mcp::skydropx_secret_field( array( 'id' => Skydropx_Labels::OPTION . '[client_secret]', 'title' => 'Client Secret', 'desc' => 'x' ) );
	$html = ob_get_clean();
	check( false === strpos( $html, G_SECRET ) && false !== strpos( $html, 'value=""' ), 'G17: el campo no muestra la clave.' );
	check( G_SECRET === Mcp::skydropx_sanitize( '', array( 'id' => Skydropx_Labels::OPTION . '[client_secret]' ), '' ) && 'nueva' === Mcp::skydropx_sanitize( 'nueva', array( 'id' => Skydropx_Labels::OPTION . '[client_secret]' ), 'nueva' ), 'G17: vacío conserva; uno nuevo reemplaza.' );
	$fields = Mcp::skydropx_fields( array(), 'digitalisimo_skydropx' );
	check( false === strpos( json_encode( $fields ), G_SECRET ) && 'digitalisimo_secret' === $fields[2]['type'], 'G17: los ajustes no llevan la clave.' );
	check( array( 'x' => 1 ) === Mcp::skydropx_fields( array( 'x' => 1 ), 'otra' ), 'G17: otras secciones, sin tocar.' );

	echo 'OK elements-woo-skydropx-guias: ' . $GLOBALS['g_checks'] . " comprobaciones.\n";
}

namespace {
	function g_order_meta( int $id ) {
		return wc_get_order( $id )->get_meta( \Digitalisimo\Elements\Woo\Mcp\Skydropx_Labels::META );
	}
	/** La regla de IA Tools (`Digitalisimo_AI_Assistant_Tools::not_applied()`) para los errores de las guías. */
	function Digitalisimo_test_not_applied( $error ): bool {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		return 0 === strpos( $error->get_error_code(), 'digitalisimo_woo_skydropx_guia_' ) && $status >= 400 && $status < 500 && ! in_array( $status, array( 408, 409, 425, 429 ), true );
	}
}
