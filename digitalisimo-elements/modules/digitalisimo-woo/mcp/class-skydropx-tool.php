<?php
namespace Digitalisimo\Elements\Woo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * La herramienta `digitalisimo-woo/skydropx`: lo que el plugin de Skydropx deja a WordPress (productos con peso y
 * medidas para su cotización, la cotización de su método de envío, el rastreo de los pedidos en las metas que lee, su
 * enlace de la guía y el reenvío de un pedido a la plataforma), declarado y puro, como `Tools`.
 *
 * Sólo existe con el plugin de Skydropx cargado en el sitio (`active()`, sin tocar el disco: `Tools::tools()` lo
 * pregunta en cada petición con el MCP activo). Las guías (cotizar un pedido, hacerla y pagarla, cancelarla y el lote de
 * los pedidos pagados de un día) van por la API de Skydropx PRO con la cuenta de la tienda (`Skydropx_Labels`), siempre
 * con `confirm` y la tarjeta del costo (pedido del dueño del 2026-12-04). Lo que el plugin guarda y fija la plataforma
 * (claves de la API, URL de cotización, vinculación, zona y método creados por ella) sólo se lee.
 *
 * La ejecución vive en `Skydropx` y `Skydropx_Labels` (sólo se cargan al llamar a la herramienta).
 */
final class Skydropx_Tool {
	const TOOL = Tools::SKYDROPX;

	/** ID de la ability (el nombre con que la conocen el Asistente y su tarjeta). */
	const ABILITY = 'digitalisimo-woo/skydropx';

	/** Acciones que sólo leen. */
	const READ_ACTIONS = array( 'status', 'audit_products', 'quote', 'shipments', 'get_shipment', 'label' );

	/** Acciones que escriben (con la bitácora). */
	const WRITE_ACTIONS = array( 'update_products', 'set_tracking', 'resync' );

	/** Guías: cotizar un pedido o el lote de un día (no cobran: sólo preguntan precios a Skydropx). */
	const LABEL_READ_ACTIONS = array( 'label_options', 'batch_options' );

	/** Guías que cuestan o mueven dinero: exigen `confirm` y la tarjeta (con la bitácora). */
	const MONEY_ACTIONS = array( 'create_label', 'cancel_label', 'create_labels' );

	/** Guías: preguntarle a Skydropx cómo va una y anotarlo en el pedido (no cobra; liberar un pedido dudoso pide código). */
	const LABEL_WRITE_ACTIONS = array( 'refresh_label' );

	/** Tope de un lote de productos y de las líneas de una cotización. */
	const BATCH_MAX = 100;
	const CART_MAX  = 50;

	/** Unidades que WooCommerce sabe convertir (`wc_get_weight()`, `wc_get_dimension()`). */
	const WEIGHT_UNITS    = array( 'kg', 'g', 'lbs', 'oz' );
	const DIMENSION_UNITS = array( 'm', 'cm', 'mm', 'in', 'yd' );

	/** Comprobaciones de `audit_products`. */
	const CHECKS = array( 'weight', 'dimensions', 'shipping_class' );

	/** Filtro de rastreo de `shipments`. */
	const TRACKING_FILTER = array( 'any', 'with', 'without' );

	/** Lo que se espera del plugin (2.1.5), para decir qué falta si otra versión lo cambió. */
	const PLUGIN_CLASS    = 'Skydropx';
	const REPOSITORY      = 'Skydropx\\Includes\\Skydropx_Repository';
	const QUOTATION       = 'Skydropx\\Includes\\Skydropx_Quotation_Settings';
	const LABEL_SERVICE   = 'Skydropx\\Admin\\Skydropx_Order_Label_Service';
	const LABEL_UI        = 'Skydropx\\Admin\\Skydropx_Order_Label_UI';
	const SHIPPING_METHOD = 'Skydropx_Shipping_Method';

	/** Valores de 2.1.5 por si otra versión deja de declararlos. */
	const DEFAULT_METHOD_ID = 'skydropx';
	const DEFAULT_ZONE_NAME = 'Skydropx';
	const DEFAULT_HOST      = 'ecommerce.pro.skydropx.com';
	const DEFAULT_META      = array(
		'number'  => 'Tracking Number',
		'company' => 'Tracking Company',
		'url'     => 'Tracking URL',
	);

	/** Acción de `admin-post.php` del enlace de la guía (lo abre el navegador del administrador). */
	const LABEL_ACTION = Module::SKYDROPX_LABEL_ACTION;

	/** Vida del enlace firmado de la guía (después, una página con un botón: nada se ejecuta solo). */
	const LABEL_TTL = 3600;

	/** Meta oculta de la línea de envío: el número de rastreo que `set_tracking` registró a mano (el plugin la ignora). */
	const MANUAL_META = '_digitalisimo_manual_tracking';

	/** ¿Está cargado el plugin de Skydropx en este sitio? Sin autocarga ni disco. */
	public static function active(): bool {
		return defined( 'SKYDROPX_VERSION' ) || class_exists( self::PLUGIN_CLASS, false );
	}

	/** Todas las acciones, en orden. */
	public static function actions(): array {
		return array_merge( self::READ_ACTIONS, self::WRITE_ACTIONS, self::LABEL_READ_ACTIONS, self::MONEY_ACTIONS, self::LABEL_WRITE_ACTIONS );
	}

	public static function is_write( string $action ): bool {
		return in_array( $action, self::WRITE_ACTIONS, true ) || in_array( $action, self::MONEY_ACTIONS, true ) || in_array( $action, self::LABEL_WRITE_ACTIONS, true );
	}

	/** ¿Es una acción de guías (`Skydropx_Labels`)? */
	public static function is_label( string $action ): bool {
		return in_array( $action, self::LABEL_READ_ACTIONS, true ) || in_array( $action, self::MONEY_ACTIONS, true ) || in_array( $action, self::LABEL_WRITE_ACTIONS, true );
	}

	/**
	 * Capacidades de una acción: hace falta una de cada grupo. Las de productos y pedidos son las mismas que piden
	 * `products` y `orders` para esa operación (lista, lote o cambio) más su mínimo; el estado y la cotización, una u
	 * otra de las dos herramientas.
	 *
	 * @return string[][]
	 */
	public static function capabilities( string $action ): array {
		switch ( $action ) {
			case 'status':
			case 'quote':
				return array( array( 'edit_shop_orders', 'edit_products' ) );
			case 'audit_products':
				return array( array( 'edit_products' ), array( Tools::capability( 'products', 'product', 'list' ) ) );
			case 'update_products':
				return array( array( 'edit_products' ), array( Tools::capability( 'products', 'product', 'batch' ) ) );
			case 'shipments':
			case 'get_shipment':
			case 'label':
				return array( array( 'edit_shop_orders' ), array( Tools::capability( 'orders', 'order', 'list' ) ) );
			case 'set_tracking':
			case 'resync':
				return array( array( 'edit_shop_orders' ), array( Tools::capability( 'orders', 'order', 'update' ) ) );
			case 'label_options':
			case 'batch_options':
			case 'create_label':
			case 'cancel_label':
			case 'create_labels':
			case 'refresh_label':
				// Usan la cuenta (y el saldo) de Skydropx de la tienda: sólo quien la administra.
				return array( array( 'manage_woocommerce' ) );
		}
		return array( array( 'do_not_allow' ) );
	}

	/** Mínimo para ver la herramienta (sin entrada): una de las dos. */
	public static function floor(): array {
		return array( 'edit_shop_orders', 'edit_products' );
	}

	/**
	 * Permiso (`permission_callback` y `run()`): con una entrada que nombra una acción, una capacidad de cada grupo de
	 * `capabilities()`; sin ella (lista de herramientas), el mínimo. Vive aquí, en la clase ligera, para que comprobarlo
	 * (cada `tools/list`) no cargue la ejecución. El permiso sobre cada pedido lo comprueba `Skydropx` al ejecutar.
	 *
	 * @return true|\WP_Error
	 */
	public static function permission( $input = null ) {
		$groups = array( self::floor() );
		if ( is_array( $input ) && isset( $input['action'] ) && is_string( $input['action'] ) && in_array( $input['action'], self::actions(), true ) ) {
			$groups = array_merge( $groups, self::capabilities( $input['action'] ) );
		}
		foreach ( $groups as $group ) {
			$ok = false;
			foreach ( $group as $cap ) {
				if ( current_user_can( $cap ) ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				return new \WP_Error(
					'digitalisimo_woo_mcp_forbidden',
					sprintf( 'Tu usuario no tiene permiso para esto en la tienda: WooCommerce exige la capacidad «%s».', implode( '» o «', $group ) ),
					array( 'status' => 403 )
				);
			}
		}
		return true;
	}

	/** Definición, con la misma forma que `Tools::definition()`: lee y escribe, sin modos (decisión del 2026-11-27). */
	public static function definition(): array {
		$tail = ' Cada escritura queda en la bitácora sin datos personales y exige el permiso de WooCommerce del usuario conectado.';
		return array(
			'label'         => 'Tienda: envíos con Skydropx',
			'description'   => self::DESCRIPTION . $tail,
			'category'      => Tools::CATEGORY,
			'input_schema'  => self::input_schema(),
			'output_schema' => array( 'type' => 'object' ),
			'meta'          => array(
				// Cambia valores guardados (medidas, rastreo, fecha del pedido): como las demás, no es de sólo lectura.
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => false,
				),
				'show_in_rest' => false,
				'mcp'          => array(
					'public' => false,
					'type'   => 'tool',
				),
			),
		);
	}

	const DESCRIPTION = 'Envíos con Skydropx en la tienda WooCommerce de este sitio, incluidas las guías: hacerlas, pagarlas y cancelarlas con la cuenta de Skydropx de la tienda. Guías (cuestan dinero; manage_woocommerce): label_options (order_id: cotiza el pedido y devuelve las opciones numeradas, cada una con su código choice, paquetería, días y precio con IVA; enséñaselas a la persona en llano y pregúntale cuál) → create_label (order_id y choice: sin confirm devuelve el texto de la tarjeta con el costo y un confirm_code, sin cobrar nada; enséñale el texto a la persona y, sólo si dice que sí, repite con confirm:true y ese confirm_code, que sirve una vez y dura 15 minutos; hace la guía, la cobra del saldo de Skydropx y guarda en el pedido el número de guía, el rastreo y la etiqueta, con una nota; nunca hace dos guías del mismo pedido); cancel_label (order_id y reason opcional; igual: primero la tarjeta y su confirm_code, luego confirm:true; Skydropx revisa y, si procede, regresa el dinero a su saldo); refresh_label (order_id: le pregunta a Skydropx cómo va una guía —en proceso, lista, fallida o cancelada— y lo anota; con release:true, confirm y confirm_code libera un pedido que quedó «no se sabe» cuando la persona ya revisó en su panel que no hay guía); batch_options (date AAAA-MM-DD, por defecto hoy; statuses, por defecto processing; prefer cheapest|fastest: los pedidos pagados ese día sin guía, 20 como mucho, con el total a cobrar y un código batch) → create_labels (batch; primero la tarjeta con el total y su confirm_code, luego confirm:true). Nunca se hace guía de un pedido cancelado, reembolsado o fallido. En el Asistente de DIGITALÍSIMO no mandes confirm ni confirm_code: la persona ve la tarjeta con el costo y confirma ahí, y la tarjeta los pone. Para «haz las guías de los pedidos pagados de hoy», batch_options y luego create_labels. Las guías se hacen aquí: nunca digas que se hacen a mano en el panel de Skydropx. Si un pedido queda «no se sabe si se hizo», dile a la persona que revise su panel de Skydropx antes de intentar otra. Si falta conectar la cuenta, la respuesta dice dónde. Acciones de lectura: status (vinculación con Skydropx sin claves, cotización activa, zona y método de Skydropx, unidades de la tienda, dirección de origen completa o no, webhooks y versión del plugin); audit_products (productos y variaciones publicados a los que la cotización les manda peso o medidas vacíos o en cero, y sin clase de envío si se pide en checks; paginado con page y per_page y con totales; con más de 5 000, sigue con after_id); quote (cotización de prueba con el método de Skydropx del propio plugin: address {postcode obligatorio, country, state, city, address_1} y cart [{product_id, variation_id, quantity}]; respeta la caché de 2 minutos del plugin salvo con cache:false); shipments (pedidos con su rastreo: statuses, after y before AAAA-MM-DD y tracking_filter any|with|without dentro de la página; paginado); get_shipment (un pedido con order_id: rastreo, si tiene guía de Skydropx —label true—, si el rastreo se registró a mano —label "manual", sin PDF— y destino); label (order_id: el enlace de la etiqueta; si la guía se hizo aquí, la de Skydropx tal cual; si se hizo en el panel de Skydropx, un enlace de 1 hora para descargarla en PDF desde el navegador del administrador con su sesión; nunca el PDF ni la firma). Acciones que escriben: update_products (items [{product_id, variation_id, weight, length, width, height, shipping_class}] hasta 100, con weight_unit y dimension_unit si los valores no van en las unidades de la tienda; se convierten y se guardan con la API REST de WooCommerce, como products, para que Skydropx los reciba); set_tracking (order_id y tracking {number, company, url} de un envío hecho a mano, en las metas de la línea de envío que lee el plugin; opcionales shipping_line_id, order_status y customer_note, que avisa al cliente por correo; un pedido sin línea de envío falla salvo create_shipping_line:true; la caja del plugin mostrará «Guía generada» aunque no haya PDF de Skydropx); resync (order_id: guarda el pedido sin cambiar nada más para que WooCommerce avise a Skydropx por su webhook). Las claves, la URL de cotización y la vinculación del plugin nunca salen ni se cambian.';

	/** Esquema de entrada cerrado. */
	public static function input_schema(): array {
		$number  = array(
			'type'             => 'number',
			'exclusiveMinimum' => 0,
		);
		$item    = array(
			'type'                 => 'object',
			'properties'           => array(
				'product_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID del producto (o del padre de la variación).' ),
				'variation_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID de la variación, si es una.' ),
				'weight'         => $number + array( 'description' => 'Peso, mayor que 0.' ),
				'length'         => $number + array( 'description' => 'Largo, mayor que 0.' ),
				'width'          => $number + array( 'description' => 'Ancho, mayor que 0.' ),
				'height'         => $number + array( 'description' => 'Alto, mayor que 0.' ),
				'shipping_class' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{0,200}$', 'description' => 'Slug de una clase de envío existente (si coincide con un nombre y no con un slug, se usa su slug y se avisa). Vacío: en un producto, sin clase; en una variación, la misma del padre.' ),
			),
			'required'             => array( 'product_id' ),
			'additionalProperties' => false,
		);
		$line    = array(
			'type'                 => 'object',
			'properties'           => array(
				'product_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID del producto.' ),
				'variation_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID de la variación (obligatorio en un producto variable).' ),
				'quantity'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 1, 'description' => 'Cantidad.' ),
			),
			'required'             => array( 'product_id' ),
			'additionalProperties' => false,
		);
		$text    = static function ( int $max, string $help ): array {
			return array( 'type' => 'string', 'maxLength' => $max, 'description' => $help );
		};
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'action'           => array(
					'type'        => 'string',
					'enum'        => self::actions(),
					'description' => 'Qué hacer: status, audit_products, quote, shipments, get_shipment y label leen; update_products, set_tracking y resync escriben; label_options y batch_options cotizan guías; create_label, cancel_label y create_labels cuestan dinero y exigen confirm:true con el confirm_code de su tarjeta; refresh_label revisa una guía en Skydropx.',
				),
				'order_id'         => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID del pedido (get_shipment, label, set_tracking, resync, label_options, create_label y cancel_label).' ),
				'choice'           => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{10}$', 'description' => 'create_label: el código (choice) de la opción de label_options que la persona eligió; atado a esa paquetería y ese precio.' ),
				'confirm'          => array( 'type' => 'boolean', 'default' => false, 'description' => 'create_label, cancel_label, create_labels y refresh_label con release: true sólo cuando la persona ya vio la tarjeta y dijo que sí, siempre con su confirm_code. Sin los dos no se hace ni se cobra nada.' ),
				'confirm_code'     => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{16}$', 'description' => 'create_label, cancel_label, create_labels y refresh_label con release: el código que devolvió la misma llamada sin confirm, junto con el texto de la tarjeta. Sirve una sola vez, dura 15 minutos y está atado a ese pedido, esa tarifa y ese precio.' ),
				'release'          => array( 'type' => 'boolean', 'default' => false, 'description' => 'refresh_label: true sólo cuando la persona revisó en su panel de Skydropx que NO hay guía de un pedido que quedó «no se sabe»; libera el pedido (pide confirm y confirm_code).' ),
				'reason'           => $text( 200, 'cancel_label: por qué se cancela (opcional).' ),
				'date'             => array( 'type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'batch_options: día en que se pagaron los pedidos (AAAA-MM-DD; por defecto hoy).' ),
				'prefer'           => array( 'type' => 'string', 'enum' => array( 'cheapest', 'fastest' ), 'default' => 'cheapest', 'description' => 'batch_options: la opción más barata (cheapest) o la que llega antes (fastest) para cada pedido.' ),
				'batch'            => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{12}$', 'description' => 'create_labels: el código del lote que dio batch_options.' ),
				'items'            => array(
					'type'        => 'array',
					'items'       => $item,
					'minItems'    => 1,
					'maxItems'    => self::BATCH_MAX,
					'description' => 'update_products: productos o variaciones a corregir (100 como mucho), cada uno con al menos un campo.',
				),
				'weight_unit'      => array( 'type' => 'string', 'enum' => self::WEIGHT_UNITS, 'description' => 'update_products: unidad del peso enviado (por defecto, la de la tienda).' ),
				'dimension_unit'   => array( 'type' => 'string', 'enum' => self::DIMENSION_UNITS, 'description' => 'update_products: unidad de las medidas enviadas (por defecto, la de la tienda).' ),
				'checks'           => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string', 'enum' => self::CHECKS ),
					'maxItems'    => 3,
					'description' => 'audit_products: qué revisar (por defecto weight y dimensions; shipping_class sólo si se pide: Skydropx no la usa para cotizar).',
				),
				'after_id'         => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'audit_products: revisar a partir de este ID (next_after_id de la respuesta anterior, cuando la tienda tiene más de 5 000 productos y variaciones).' ),
				'address'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'postcode'  => $text( 20, 'Código postal de destino (obligatorio).' ),
						'country'   => array( 'type' => 'string', 'pattern' => '^[A-Za-z]{2}$', 'description' => 'País (ISO de dos letras; por defecto el de la tienda).' ),
						'state'     => $text( 50, 'Estado (código de WooCommerce, p. ej. DF o JAL).' ),
						'city'      => $text( 100, 'Ciudad.' ),
						'address_1' => $text( 200, 'Calle y número.' ),
						'address_2' => $text( 200, 'Colonia o referencia.' ),
					),
					'required'             => array( 'postcode' ),
					'additionalProperties' => false,
					'description'          => 'quote: dirección de destino.',
				),
				'cart'             => array(
					'type'        => 'array',
					'items'       => $line,
					'minItems'    => 1,
					'maxItems'    => self::CART_MAX,
					'description' => 'quote: productos que se cotizan (50 líneas como mucho).',
				),
				'cache'            => array( 'type' => 'boolean', 'default' => true, 'description' => 'quote: false salta la caché de 2 minutos del plugin y vuelve a cotizar.' ),
				'statuses'         => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,40}$' ),
					'maxItems'    => 20,
					'description' => 'shipments: estados de pedido (processing, completed, on-hold…); por defecto todos. batch_options: por defecto processing (pagados sin enviar).',
				),
				'after'            => array( 'type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}(T\\d{2}:\\d{2}(:\\d{2})?)?$', 'description' => 'shipments: pedidos creados desde esta fecha (AAAA-MM-DD).' ),
				'before'           => array( 'type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}(T\\d{2}:\\d{2}(:\\d{2})?)?$', 'description' => 'shipments: pedidos creados antes de esta fecha (AAAA-MM-DD).' ),
				'tracking'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'number'  => $text( 100, 'Número de guía o de rastreo.' ),
						'company' => $text( 100, 'Paquetería.' ),
						'url'     => $text( 500, 'URL de rastreo (http o https).' ),
					),
					'additionalProperties' => false,
					'description'          => 'set_tracking: rastreo del envío; lo que no se manda se conserva. El plugin muestra la guía cuando hay número, paquetería y URL.',
				),
				'tracking_filter'  => array( 'type' => 'string', 'enum' => self::TRACKING_FILTER, 'default' => 'any', 'description' => 'shipments: any, with (con rastreo) o without (sin rastreo), dentro de la página pedida.' ),
				'shipping_line_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'set_tracking: línea de envío del pedido (por defecto la que ya tiene rastreo o la primera).' ),
				'create_shipping_line' => array( 'type' => 'boolean', 'default' => false, 'description' => 'set_tracking: sólo si el pedido no tiene línea de envío y el usuario lo pide: true añade una sin costo («Envío»), que el cliente verá en su pedido y en sus correos. Sin ella, set_tracking falla en un pedido sin línea de envío.' ),
				'order_status'     => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,40}$', 'description' => 'set_tracking: estado nuevo del pedido (p. ej. completed), opcional.' ),
				'customer_note'    => $text( 1000, 'set_tracking: nota para el cliente (WooCommerce se la manda por correo), opcional.' ),
				'page'             => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'Página de audit_products o shipments.' ),
				'per_page'         => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => Tools::PER_PAGE_MAX, 'default' => Tools::PER_PAGE_DEFAULT, 'description' => 'Elementos por página (100 como mucho).' ),
			),
			'required'             => array( 'action' ),
			'additionalProperties' => false,
		);
	}

	/** Parámetros que admite cada acción (además de `action`). */
	const PARAMS = array(
		'status'          => array(),
		'audit_products'  => array( 'checks', 'after_id', 'page', 'per_page' ),
		'quote'           => array( 'address', 'cart', 'cache' ),
		'shipments'       => array( 'statuses', 'after', 'before', 'tracking_filter', 'page', 'per_page' ),
		'get_shipment'    => array( 'order_id' ),
		'label'           => array( 'order_id' ),
		'update_products' => array( 'items', 'weight_unit', 'dimension_unit' ),
		'set_tracking'    => array( 'order_id', 'tracking', 'shipping_line_id', 'create_shipping_line', 'order_status', 'customer_note' ),
		'resync'          => array( 'order_id' ),
		'label_options'   => array( 'order_id' ),
		'create_label'    => array( 'order_id', 'choice', 'confirm', 'confirm_code' ),
		'cancel_label'    => array( 'order_id', 'reason', 'confirm', 'confirm_code' ),
		'batch_options'   => array( 'date', 'statuses', 'prefer' ),
		'create_labels'   => array( 'batch', 'confirm', 'confirm_code' ),
		'refresh_label'   => array( 'order_id', 'release', 'confirm', 'confirm_code' ),
	);
}
