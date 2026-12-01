<?php
namespace Digitalisimo\Elements\Store\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Herramientas de DIGITALÍSIMO Tienda en el servidor MCP de DIGITALÍSIMO Elements (docs/TIENDA.md §4.5). Declarativo y
 * puro. Acceso total por defecto (decisión del dueño del 2026-11-27): sin interruptores, con la capacidad del usuario,
 * la bitácora (la propia de estas herramientas y la única del MCP), el registro de cambios con deshacer y la simulación
 * (`dry_run`, que el Asistente muestra antes de confirmar).
 *
 * - `digitalisimo-store/modules` (`manage_woocommerce`): list, enable y disable de los módulos; apagar uno con datos
 *   vivos exige `confirm: true` y responde cuántos son.
 * - `digitalisimo-store/rules` (`manage_woocommerce`): las reglas de pago y envío (sólo con ese módulo encendido).
 * La validación y el guardado viven en Tienda (`Digitalisimo\Store\Modules`, `Digitalisimo\Store\Rules\Api`): aquí
 * sólo el contrato MCP, el permiso y la bitácora.
 */
final class Tools {
	const PREFIX   = 'digitalisimo-store/';
	const CATEGORY = 'digitalisimo-store';

	const TOOLS = array( 'modules', 'rules' );

	const ACTIONS = array(
		'modules' => array( 'list', 'enable', 'disable', 'log' ),
		'rules'   => array( 'list', 'get', 'create', 'update', 'delete', 'restore', 'undo', 'changes', 'simulate', 'import', 'settings' ),
	);

	const WRITE_ACTIONS = array( 'enable', 'disable', 'create', 'update', 'delete', 'restore', 'undo', 'import', 'settings' );

	const LABELS = array(
		'modules' => 'Tienda: módulos',
		'rules'   => 'Tienda: reglas de pago y envío',
	);

	const DESCRIPTIONS = array(
		'modules' => 'Módulos de DIGITALÍSIMO Tienda en ESTE sitio (Digitalisimo → Tienda → Módulos). Todos vienen apagados; encender uno no cambia nada más de la tienda y apagarlo no borra sus datos. action list: cada módulo con id, name, description, available (si ya está en esta versión; los demás son «próximamente» y no se encienden), enabled, state (on | off | sleeping: su plugin original sigue activo y el módulo espera | waiting: falta un módulo del que depende | blocked: encendido pero no puede trabajar en este sitio, con reason | unavailable), depends, original (nombre del plugin original activo) y live (cuántos elementos en uso tiene). action enable: module (el id); con dry_run true sólo dice qué pasaría. action disable: module; si tiene elementos en uso responde el error digitalisimo_store_module_live con cuántos son y hay que repetir con confirm true (dejan de aplicarse; no se borran). action log: bitácora de escrituras de estas herramientas (fecha, usuario, acción, ids; nunca valores).',
		'rules'   => 'Reglas de pago y envío de DIGITALÍSIMO Tienda (sólo existe con ese módulo encendido). Una regla: name, enabled, target ("payment" formas de pago | "shipping" envíos | "destination" destinos bloqueados), action ("hide" oculta los items cuando se cumplen las condiciones | "show" los muestra SÓLO cuando se cumplen | "block" en destination: no deja pagar y muestra message), items (IDs de formas de pago como "cod" o "bacs", o de envíos: "flat_rate" abarca todas sus tarifas, "flat_rate:3" sólo ésa, una instancia como "skydropx:5" abarca las tarifas que genera ("skydropx:5_fedex_express") y se admiten comodines como "*fedex*"; vacío en destination), match ("all" | "any") y conditions: lista de {type, op, value} con type cart_total o cart_subtotal (op gte | gt | lte | lt, value en pesos, tax "incl" con IVA por defecto | "excl" sin IVA; en reglas de pago cart_total es lo que se paga, con envío; en reglas de envío y destino es el de los productos tras descuentos, sin envío), postcode (op in | not-in, value: códigos, rangos "64000-64999" y prefijos "64*", en lista o texto pegado; field "shipping" por defecto | "billing"), state (op in | not-in, value "MX:NL" o "MX" para todo el país; field), zone (IDs de zona de envío), category y product (op in | not-in | only, IDs), customer (op in | not-in, value guest | registered | role:<rol>), payment (forma de pago elegida) y shipping (envío elegido). Ejemplos: contra entrega sólo en el CP 64000-64999 = {target:"payment", action:"show", items:["cod"], conditions:[{type:"postcode", op:"in", value:"64000-64999"}]}; SPEI sólo desde $5,000 = {target:"payment", action:"show", items:["<id de SPEI>"], conditions:[{type:"cart_total", op:"gte", value:5000}]}. action list: las reglas (include_trash para ver la papelera), el catálogo (gateways activas, zonas con sus envíos y los tipos de condición) y los ajustes. get: rule_id. create: rule. update: rule_id y rule con sólo las claves que cambian (se combina). delete: rule_id (papelera 30 días; deja de contar al instante). restore: rule_id. undo: change_id (de changes). changes: los últimos cambios. simulate: cart {total, subtotal, postcode, state, country, billing_postcode…, customer, payment, shipping, categories, products, gateways y rates opcionales} y opcionalmente rule (una regla sin guardar) → qué formas de pago y envíos se verían, cuáles se ocultan y por qué, y si el destino queda bloqueado. import: trae las reglas del plugin de pagos y envíos condicionales que el sitio usaba (las suyas no se tocan; repetir no duplica; lo que no tiene equivalente entra apagado y se lista en review). settings: sin debug lee; con debug true|false enciende o apaga el depurador (lo ve sólo quien administra la tienda). create, update, delete, import y settings aceptan dry_run true: validan y responden lo que harían sin guardar.',
	);

	/** ¿Está DIGITALÍSIMO Tienda cargado con la API que usan estas herramientas? */
	public static function store_ready(): bool {
		return class_exists( 'Digitalisimo\\Store\\Modules', false ) && method_exists( 'Digitalisimo\\Store\\Modules', 'overview' );
	}

	/** ¿Está el módulo de reglas cargado (encendido y despierto)? */
	public static function rules_ready(): bool {
		return self::store_ready() && \Digitalisimo\Store\Modules::is_loaded( 'rules' ) && class_exists( 'Digitalisimo\\Store\\Rules\\Api', false );
	}

	/** Herramientas que existen ahora: la de reglas, sólo con su módulo cargado. */
	public static function available(): array {
		if ( ! self::store_ready() ) {
			return array();
		}
		return self::rules_ready() ? self::TOOLS : array( 'modules' );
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
			return array_key_exists( 'debug', $input );
		}
		return in_array( $action, self::WRITE_ACTIONS, true );
	}

	/** Capacidades: basta una. Las dos herramientas son de quien administra la tienda. */
	public static function capabilities( string $tool, string $action = '' ): array {
		return array( 'manage_woocommerce' );
	}

	public static function definition( string $tool ): array {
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
				'description' => 'modules' === $tool ? 'list lee; enable y disable cambian un módulo; log lee la bitácora.' : 'list, get, changes y simulate leen; create, update, delete, restore, undo, import y settings (con debug) escriben.',
			),
			'dry_run' => array( 'type' => 'boolean', 'description' => 'Sólo validar y responder lo que se haría, sin guardar.' ),
		);
		if ( 'modules' === $tool ) {
			$properties['module']   = array( 'type' => 'string', 'maxLength' => 40, 'description' => 'enable y disable: id del módulo (de list).' );
			$properties['confirm']  = array( 'type' => 'boolean', 'description' => 'disable: apagar aunque tenga elementos en uso.' );
			$properties['page']     = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo en log.' );
			$properties['per_page'] = array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Sólo en log (20 por defecto).' );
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
