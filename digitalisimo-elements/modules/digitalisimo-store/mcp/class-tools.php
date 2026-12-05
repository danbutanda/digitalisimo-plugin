<?php
namespace Digitalisimo\Elements\Store\Mcp;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/digitalisimo-mcp/class-confirm.php';

/**
 * Herramientas de DIGITALÍSIMO Tienda en el servidor MCP de DIGITALÍSIMO Elements (docs/TIENDA.md §4.5). Declarativo y
 * puro. Acceso total por defecto (decisión del dueño del 2026-11-27): sin interruptores, con la capacidad del usuario,
 * la bitácora (la propia de estas herramientas y la única del MCP), el registro de cambios con deshacer y la simulación
 * (`dry_run`, que el Asistente muestra antes de confirmar).
 *
 * - `digitalisimo-store/modules` (`manage_woocommerce`): list, enable y disable de los módulos; apagar uno con datos
 *   vivos exige `confirm: true` y responde cuántos son.
 * - `digitalisimo-store/rules` (`manage_woocommerce`): las reglas de pago y envío (sólo con ese módulo encendido).
 * - `digitalisimo-store/addons` (`edit_products`): los complementos de producto (sólo con ese módulo encendido).
 * - `digitalisimo-store/codes` (`edit_shop_orders`; sus ajustes, `manage_woocommerce`): los códigos por pedido.
 * - `digitalisimo-store/offers` y `digitalisimo-store/campaigns` (`manage_woocommerce`; sus informes, también
 *   `view_woocommerce_reports`): las ofertas y las campañas de cupones (cada una sólo con su módulo encendido).
 * La validación y el guardado viven en Tienda (`Digitalisimo\Store\Modules` y la `Api` de cada módulo): aquí
 * sólo el contrato MCP, el permiso y la bitácora.
 */
final class Tools {
	const PREFIX   = 'digitalisimo-store/';
	const CATEGORY = 'digitalisimo-store';

	const TOOLS = array( 'modules', 'rules', 'addons', 'codes', 'offers', 'campaigns' );

	const ACTIONS = array(
		'modules' => array( 'list', 'enable', 'disable', 'log' ),
		'rules'   => array( 'list', 'get', 'create', 'update', 'delete', 'restore', 'undo', 'changes', 'simulate', 'import', 'settings' ),
		'addons'  => array( 'list', 'get', 'create', 'update', 'delete', 'restore', 'assign', 'undo', 'changes', 'simulate' ),
		'codes'   => array( 'lookup', 'checkin', 'checkout', 'complete', 'regenerate', 'settings' ),
		'offers'    => array( 'list', 'get', 'create', 'update', 'delete', 'restore', 'stats', 'simulate' ),
		'campaigns' => array( 'list', 'get', 'create', 'update', 'delete', 'assign', 'stats' ),
	);

	/** Módulo de Tienda del que depende cada herramienta (sin él cargado, no existe). */
	const MODULES = array( 'rules' => 'rules', 'addons' => 'addons', 'codes' => 'codes', 'offers' => 'offers', 'campaigns' => 'campaigns' );

	/** Clase de la API de cada módulo en Tienda. */
	const APIS = array( 'rules' => 'Digitalisimo\\Store\\Rules\\Api', 'addons' => 'Digitalisimo\\Store\\Addons\\Api', 'codes' => 'Digitalisimo\\Store\\Codes\\Api', 'offers' => 'Digitalisimo\\Store\\Offers\\Api', 'campaigns' => 'Digitalisimo\\Store\\Campaigns\\Api' );

	const WRITE_ACTIONS = array( 'enable', 'disable', 'create', 'update', 'delete', 'restore', 'undo', 'import', 'settings', 'assign', 'checkin', 'checkout', 'complete', 'regenerate' );

	/** Acciones de lectura de informes: basta ver los informes de la tienda. */
	const REPORT_ACTIONS = array( 'stats' );

	const LABELS = array(
		'modules' => 'Tienda: módulos',
		'rules'   => 'Tienda: reglas de pago y envío',
		'addons'  => 'Tienda: complementos de producto',
		'codes'   => 'Tienda: códigos por pedido',
		'offers'    => 'Tienda: ofertas en el carrito y tras la compra',
		'campaigns' => 'Tienda: campañas de cupones',
	);

	const DESCRIPTIONS = array(
		'modules' => 'Módulos de DIGITALÍSIMO Tienda en ESTE sitio (Digitalisimo → Tienda → Módulos). Todos vienen apagados; encender uno no cambia nada más de la tienda y apagarlo no borra sus datos. action list: cada módulo con id, name, description, available (si ya está en esta versión; los demás son «próximamente» y no se encienden), enabled, state (on | off | sleeping: su plugin original sigue activo y el módulo espera | waiting: falta un módulo del que depende | blocked: encendido pero no puede trabajar en este sitio, con reason | unavailable), depends, original (nombre del plugin original activo) y live (cuántos elementos en uso tiene). action enable: module (el id); con dry_run true sólo dice qué pasaría. action disable: module; si tiene elementos en uso responde el error digitalisimo_store_module_live con cuántos son y hay que repetir con confirm true (dejan de aplicarse; no se borran). action log: bitácora de escrituras de estas herramientas (fecha, usuario, acción, ids; nunca valores).',
		'rules'   => 'Reglas de pago y envío de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido). Una regla: name, enabled, target ("payment" formas de pago | "shipping" envíos | "destination" destinos bloqueados), action ("hide" oculta los items cuando se cumplen las condiciones | "show" los muestra SÓLO cuando se cumplen | "block" en destination: no deja pagar y muestra message), items (IDs de formas de pago como "cod" o "bacs", o de envíos: "flat_rate" abarca todas sus tarifas, "flat_rate:3" sólo ésa, una instancia como "skydropx:5" abarca las tarifas que genera ("skydropx:5_fedex_express") y se admiten comodines como "*fedex*"; vacío en destination), match ("all" | "any") y conditions: lista de {type, op, value} con type cart_total o cart_subtotal (op gte | gt | lte | lt, value en pesos, tax "incl" con IVA por defecto | "excl" sin IVA; en reglas de pago cart_total es lo que se paga, con envío; en reglas de envío y destino es el de los productos tras descuentos, sin envío), postcode (op in | not-in, value: códigos, rangos "64000-64999" y prefijos "64*", en lista o texto pegado; field "shipping" por defecto | "billing"), state (op in | not-in, value "MX:NL" o "MX" para todo el país; field), zone (IDs de zona de envío), category y product (op in | not-in | only, IDs), customer (op in | not-in, value guest | registered | role:<rol>), payment (forma de pago elegida) y shipping (envío elegido). Ejemplos: contra entrega sólo en el CP 64000-64999 = {target:"payment", action:"show", items:["cod"], conditions:[{type:"postcode", op:"in", value:"64000-64999"}]}; SPEI sólo desde $5,000 = {target:"payment", action:"show", items:["<id de SPEI>"], conditions:[{type:"cart_total", op:"gte", value:5000}]}. action list: las reglas (include_trash para ver la papelera), el catálogo (gateways activas, zonas con sus envíos y los tipos de condición) y los ajustes. get: rule_id. create: rule. update: rule_id y rule con sólo las claves que cambian (se combina). delete: rule_id (papelera 30 días; deja de contar al instante). restore: rule_id. undo: change_id (de changes). changes: los últimos cambios. simulate: cart {total, subtotal, postcode, state, country, billing_postcode…, customer, payment, shipping, categories, products, gateways y rates opcionales} y opcionalmente rule (una regla sin guardar) → qué formas de pago y envíos se verían, cuáles se ocultan y por qué, y si el destino queda bloqueado. import: trae las reglas del plugin de pagos y envíos condicionales que el sitio usaba (las suyas no se tocan; repetir no duplica; lo que no tiene equivalente entra apagado y se lista en review). settings: sin debug lee; con debug true|false enciende o apaga el depurador (lo ve sólo quien administra la tienda). create, update, delete, import y settings aceptan dry_run true: validan y responden lo que harían sin guardar.',
		'addons'  => 'Complementos de producto de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido): campos extra con costo que el cliente llena o elige en la ficha antes de agregar al carrito; se suman al precio del producto (con su IVA) y quedan en el pedido. Un complemento: name, type ("multiple_choice" elegir una opción | "checkbox" casillas | "custom_text" texto corto | "custom_textarea" texto largo | "input_multiplier" cantidad que multiplica su precio | "custom_price" monto que pone el cliente | "datepicker" fecha | "file_upload" archivo, sólo desde la ficha | "heading" título), required (true|false), description, display (en multiple_choice: "select" lista | "radiobutton" botones | "images"), price y price_type ("quantity_based" por pieza | "flat_fee" una vez por renglón | "percentage_based" porcentaje del precio del producto) para los de texto, número, fecha y archivo, min y max (letras, cantidad o monto), restrictions_type en custom_text (any_text | only_letters | only_numbers | only_letters_numbers | email) y options [{label, price, price_type}] en multiple_choice y checkbox. Ejemplo: {name:"Envoltura de regalo", type:"checkbox", options:[{label:"Sí, envolver", price:50, price_type:"flat_fee"}]}. Un grupo: name, all_products (true: todos los productos) o categories (nombres o claves de categorías, no hace falta el ID), priority (5 antes de los del producto, 10 después) y addons. action list: los grupos (include_trash para ver la papelera) y los tipos. get: group_id, o product_id (sus complementos propios, exclude_global y los que el cliente ve en la ficha, con los de los grupos). create: group. update: group_id y group con sólo lo que cambia (se combina). delete: group_id (a la papelera). restore: group_id. assign: product_id y addons (la lista completa de los complementos propios del producto; [] los quita) y/o exclude_global (true: el producto no usa los grupos de toda la tienda). undo: change_id (de changes). changes: los últimos cambios. simulate: product_id, quantity y selections {ID del complemento: valor; en las listas, el número de la opción (0, 1…) o su nombre} → precio por pieza y total del renglón, sin tocar ningún carrito. create, update, delete y assign aceptan dry_run true.',
		'codes'   => 'Códigos por pedido de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido): cada pedido lleva un código único (QR o de barras) que el cliente recibe en su correo y ve en Mi cuenta, para recoger su pedido o validar su entrada. action lookup: code (el texto del código) u order_id → el pedido (número, estado, si está pagado, cliente con nombre e inicial, productos, entrada) y, con order_id, su código. checkin: code (registra la entrada; si ya había entrado responde result "already" y no cambia nada; un pedido sin pagar no se registra). checkout: code (registra la salida). complete: code (marca el pedido como completado/entregado; uno sin pagar no). regenerate: code u order_id y confirm true (cambia el código: el que el cliente tiene impreso o en su correo deja de servir). settings: sin settings lee; con settings {type: "qr"|"code128", foreground y background "#rrggbb", emails, account y paid_only true|false} los cambia. checkin, checkout, complete, regenerate y settings aceptan dry_run true.',
		'offers'    => 'Ofertas de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido). Una oferta: name (sólo lo ve el dueño), type ("cart" una casilla en el pago que agrega el producto al MISMO pedido, con cualquier forma de pago | "after" en la página de gracias, un pedido APARTE con su propio botón de pago: el pedido de la compra nunca cambia, una ficha OXXO ya emitida sigue valiendo y nada se cobra solo), enabled, product_id (un producto simple o una variación concreta, sin complementos obligatorios), quantity (1 a 100, fija), discount_type ("none" | "percent" de más de 0 a 100 | "amount" pesos menos por pieza; el precio nunca baja de 0 y una oferta "after" no puede quedar en $0) y discount_value, title y description (lo que ve el cliente), triggers {products: [IDs], categories: [IDs], min_total: pesos de productos sin envío} (vacío: a todos; con productos o categorías basta uno del carrito o pedido) y campaign (ID de una campaña de cupones, opcional, para el informe). El precio SIEMPRE lo calcula la tienda con el precio de hoy del producto; una oferta con descuento no acumula cupones de producto ni de porcentaje. Ejemplo: {name:"Pilas con el taladro", type:"cart", product_id:12, discount_type:"percent", discount_value:20, title:"Agrega pilas con 20 %", triggers:{products:[10]}}. action list: las ofertas (include_trash para ver la papelera) con su precio por pieza de hoy. get: offer_id. create: offer. update: offer_id y offer con sólo lo que cambia (se combina). delete: offer_id (a la papelera 30 días; deja de ofrecerse al instante). restore: offer_id. stats: por oferta, aceptadas (renglones o pedidos aparte creados), pagadas (pedidos en proceso o completados), pendientes, ingreso y «no, gracias». simulate: cart {products: [{id, quantity}], total opcional} → qué ofertas vería ese carrito en el pago y tras la compra, con su precio. create, update, delete y restore aceptan dry_run true.',
		'campaigns' => 'Campañas de cupones de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido): agrupan cupones (la misma taxonomía coupon_campaign de antes) con fechas y un límite de pedidos para todos sus cupones juntos, contado sin carreras (dos clientes por el último uso: uno entra y el otro recibe «ya se agotó»). Una campaña: name, start y end (AAAA-MM-DD en la zona horaria del sitio, días incluidos; "" sin fecha), limit (pedidos; 0 sin límite) y description. Fuera de fechas o agotada, sus cupones no valen (con el motivo para el cliente). action list: las campañas con su estado ("" vigente | not_started | ended | exhausted), fechas, límite y usos (used: pedidos que tomaron un uso, también los pendientes de pago; al cancelarse o fallar lo devuelven). get: campaign_id (y los códigos de sus cupones). create: campaign. update: campaign_id y campaign con sólo lo que cambia. delete: campaign_id y confirm true (los cupones siguen, ya sin sus fechas ni su límite). assign: campaign_id y coupons (lista de códigos) y remove true para quitarlos. stats: por campaña (o la de campaign_id): cupones, pedidos pagados (en proceso o completados), pendientes, cancelados, ingreso (cada pedido una vez), descuento y las ofertas de esa campaña. create, update, delete y assign aceptan dry_run true.',
	);

	/** ¿Está DIGITALÍSIMO Tienda cargado con la API que usan estas herramientas? */
	public static function store_ready(): bool {
		return class_exists( 'Digitalisimo\\Store\\Modules', false ) && method_exists( 'Digitalisimo\\Store\\Modules', 'overview' );
	}

	/** ¿Está el módulo de reglas cargado (encendido y despierto)? */
	public static function rules_ready(): bool {
		return self::store_ready() && \Digitalisimo\Store\Modules::is_loaded( 'rules' ) && class_exists( 'Digitalisimo\\Store\\Rules\\Api', false );
	}

	/** ¿Está cargado (encendido y despierto) el módulo de Tienda de esa herramienta? */
	public static function module_ready( string $tool ): bool {
		if ( 'modules' === $tool ) {
			return self::store_ready();
		}
		return isset( self::MODULES[ $tool ] ) && self::store_ready() && \Digitalisimo\Store\Modules::is_loaded( self::MODULES[ $tool ] ) && class_exists( self::APIS[ $tool ], false );
	}

	/** Herramientas que existen ahora: modules siempre (con Tienda); las demás, sólo con su módulo cargado. */
	public static function available(): array {
		if ( ! self::store_ready() ) {
			return array();
		}
		$out = array();
		foreach ( self::TOOLS as $tool ) {
			if ( self::module_ready( $tool ) ) {
				$out[] = $tool;
			}
		}
		return $out;
	}

	public static function id( string $tool ): string {
		return self::PREFIX . $tool;
	}

	public static function tool_of( string $id ): string {
		if ( 0 !== strpos( $id, self::PREFIX ) ) {
			return '';
		}
		$tool = substr( $id, strlen( self::PREFIX ) );
		return in_array( $tool, self::TOOLS, true ) ? $tool : '';
	}

	public static function is_write( string $tool, string $action, array $input = array() ): bool {
		if ( 'settings' === $action ) {
			return 'codes' === $tool ? ! empty( $input['settings'] ) : array_key_exists( 'debug', $input );
		}
		return in_array( $action, self::WRITE_ACTIONS, true );
	}

	/**
	 * Capacidades: basta una. Módulos y reglas, quien administra la tienda; complementos, quien edita productos; códigos,
	 * quien gestiona pedidos (y sus ajustes, quien administra la tienda).
	 */
	public static function capabilities( string $tool, string $action = '' ): array {
		if ( in_array( $tool, array( 'offers', 'campaigns' ), true ) && in_array( $action, self::REPORT_ACTIONS, true ) ) {
			return array( 'view_woocommerce_reports', 'manage_woocommerce' );
		}
		if ( 'campaigns' === $tool && 'assign' === $action ) {
			return array( 'manage_woocommerce' );
		}
		if ( 'addons' === $tool ) {
			return array( 'edit_products' );
		}
		if ( 'codes' === $tool && 'settings' !== $action ) {
			return array( 'edit_shop_orders' );
		}
		return array( 'manage_woocommerce' );
	}

	public static function definition( string $tool ): array {
		// Lo que cambia algo va en dos pasos: `confirm_code` se anuncia aquí; el esquema de `input_schema()`, con el que
		// `Executor::run()` rechaza lo desconocido, no lo lleva (`Executor::call()` lo quita antes).
		return \Digitalisimo\Elements\Mcp\Confirm::announce( self::plain_definition( $tool ) );
	}

	private static function plain_definition( string $tool ): array {
		return array(
			'label'         => self::LABELS[ $tool ],
			'description'   => self::DESCRIPTIONS[ $tool ],
			'category'      => self::CATEGORY,
			'input_schema'  => self::input_schema( $tool ),
			'output_schema' => array( 'type' => 'object' ),
			'meta'          => array(
				// Encender módulos y cambiar reglas cambia lo que ven los clientes: el cliente debe pedir confirmación.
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
				// La bitácora única no anota las simulaciones (dry_run) de las herramientas que la anuncian.
				'digitalisimo' => array( 'dry_run' => true ),
			),
		);
	}

	public static function input_schema( string $tool ): array {
		$properties = array(
			'action'  => array(
				'type'        => 'string',
				'enum'        => self::ACTIONS[ $tool ],
				'description' => array(
					'modules' => 'list lee; enable y disable cambian un módulo; log lee la bitácora.',
					'rules'   => 'list, get, changes y simulate leen; create, update, delete, restore, undo, import y settings (con debug) escriben.',
					'addons'  => 'list, get, changes y simulate leen; create, update, delete, restore, assign y undo escriben.',
					'codes'   => 'lookup lee; checkin, checkout, complete, regenerate y settings (con settings) escriben.',
					'offers'    => 'list, get, stats y simulate leen; create, update, delete y restore escriben.',
					'campaigns' => 'list, get y stats leen; create, update, delete y assign escriben.',
				)[ $tool ],
			),
			'dry_run' => array( 'type' => 'boolean', 'description' => 'Sólo validar y responder lo que se haría, sin guardar.' ),
		);
		if ( 'modules' === $tool ) {
			$properties['module']   = array( 'type' => 'string', 'maxLength' => 40, 'description' => 'enable y disable: id del módulo (de list).' );
			$properties['confirm']  = array( 'type' => 'boolean', 'description' => 'disable: apagar aunque tenga elementos en uso.' );
			$properties['page']     = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo en log.' );
			$properties['per_page'] = array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Sólo en log (20 por defecto).' );
		} elseif ( 'addons' === $tool ) {
			$properties['group_id']       = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'get, update, delete y restore: el grupo (de list).' );
			$properties['product_id']     = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'get, assign y simulate: el producto.' );
			$properties['group']          = array( 'type' => 'object', 'description' => 'create: el grupo completo; update: sólo lo que cambia.' );
			$properties['addons']         = array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => 'assign: la lista completa de complementos propios del producto ([] los quita).' );
			$properties['exclude_global'] = array( 'type' => 'boolean', 'description' => 'assign: true si el producto no usa los grupos de toda la tienda.' );
			$properties['change_id']      = array( 'type' => 'string', 'maxLength' => 30, 'description' => 'undo: el cambio que se deshace (de changes).' );
			$properties['selections']     = array( 'type' => 'object', 'description' => 'simulate: {ID del complemento: valor}.' );
			$properties['quantity']       = array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'description' => 'simulate: piezas (1 por defecto).' );
			$properties['include_trash']  = array( 'type' => 'boolean', 'description' => 'list: incluir los grupos de la papelera.' );
		} elseif ( 'offers' === $tool ) {
			$properties['offer_id']      = array( 'type' => 'string', 'maxLength' => 30, 'description' => 'get, update, delete y restore: la oferta (de list).' );
			$properties['offer']         = array( 'type' => 'object', 'description' => 'create: la oferta completa; update: sólo lo que cambia.' );
			$properties['cart']          = array( 'type' => 'object', 'description' => 'simulate: {products: [{id, quantity}], total}.' );
			$properties['include_trash'] = array( 'type' => 'boolean', 'description' => 'list: incluir las ofertas de la papelera.' );
		} elseif ( 'campaigns' === $tool ) {
			$properties['campaign_id'] = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'get, update, delete, assign y stats: la campaña (de list).' );
			$properties['campaign']    = array( 'type' => 'object', 'description' => 'create: {name, start, end, limit, description}; update: sólo lo que cambia.' );
			$properties['coupons']     = array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'maxItems' => 200, 'description' => 'assign: códigos de los cupones.' );
			$properties['remove']      = array( 'type' => 'boolean', 'description' => 'assign: quitar esos cupones de la campaña.' );
			$properties['confirm']     = array( 'type' => 'boolean', 'description' => 'delete: confirmar que se borra la campaña.' );
		} elseif ( 'codes' === $tool ) {
			$properties['code']     = array( 'type' => 'string', 'maxLength' => 64, 'description' => 'El texto del código (lo que dice debajo del QR o de las barras).' );
			$properties['order_id'] = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'lookup y regenerate: el pedido (en lugar del código).' );
			$properties['confirm']  = array( 'type' => 'boolean', 'description' => 'regenerate: confirmar que el código actual deja de servir.' );
			$properties['settings'] = array( 'type' => 'object', 'description' => 'settings: lo que cambia (type, foreground, background, emails, account, paid_only).' );
		} else {
			$properties['rule_id']       = array( 'type' => 'string', 'maxLength' => 30, 'description' => 'get, update, delete y restore.' );
			$properties['change_id']     = array( 'type' => 'string', 'maxLength' => 30, 'description' => 'undo: el cambio que se deshace (de changes).' );
			$properties['rule']          = array( 'type' => 'object', 'description' => 'create: la regla completa; update: sólo las claves que cambian; simulate: una regla sin guardar (opcional).' );
			$properties['cart']          = array( 'type' => 'object', 'description' => 'simulate: el carrito de ejemplo.' );
			$properties['include_trash'] = array( 'type' => 'boolean', 'description' => 'list: incluir las reglas de la papelera.' );
			$properties['debug']         = array( 'type' => 'boolean', 'description' => 'settings: encender o apagar el depurador.' );
		}
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => array( 'action' ),
			'additionalProperties' => false,
		);
	}
}
