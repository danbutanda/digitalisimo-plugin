<?php
/**
 * DIGITALÍSIMO Tienda en el MCP de DIGITALÍSIMO Elements (`modules/digitalisimo-store/`, docs/TIENDA.md §4.5), con el
 * DIGITALÍSIMO Tienda real detrás y WordPress simulado (tests/fixtures/store-wp.php):
 *   - registro con el registro de abilities del núcleo y sin él; sin Tienda, ninguna herramienta; la de reglas sólo con
 *     su módulo encendido; con el MCP del sitio apagado, nada;
 *   - permiso manage_woocommerce (true estricto), también dentro del ejecutor; lo denegado queda en la bitácora;
 *   - modules: list, enable (con dry_run), disable con confirmación si hay reglas encendidas;
 *   - rules: create con dry_run que no guarda, create, update que combina, simulate, delete a la papelera, undo;
 *   - bitácora sin valores (ni montos, ni códigos postales, ni nombres de reglas); esquemas cerrados.
 * Falla con el código anterior: el módulo no existe.
 */
namespace Elementor\Modules\Mcp\Abilities {
	class Ability_Definition {
		public $label, $description, $category, $output_schema, $meta, $permission_callback, $input_schema;
		public function __construct( $label, $description, $category, $output_schema, $meta, $permission_callback, $input_schema = array() ) {
			$this->label = $label; $this->description = $description; $this->category = $category; $this->output_schema = $output_schema;
			$this->meta = $meta; $this->permission_callback = $permission_callback; $this->input_schema = $input_schema;
		}
	}
	abstract class Abstract_Ability {
		abstract protected function get_ability_id(): string;
		abstract protected function get_definition(): Ability_Definition;
		abstract public function execute( $input = array() );
		final public function execute_guarded( $input = array() ) { $GLOBALS['ab']['guarded'][] = $this->get_id(); return $this->execute( $input ); }
		public function check_permission(): bool { return (bool) call_user_func( $this->get_definition()->permission_callback ); }
		public function register(): void {}
		public function get_id(): string { return $this->get_ability_id(); }
		public function is_exposed_via_proxy(): bool { return true; }
	}
}
namespace Elementor\Modules\Mcp\Registry {
	class Ability_Registry { public $abilities = array(); public function add( $ability ): void { $this->abilities[ $ability->get_id() ] = $ability; } }
}
namespace Elementor\Modules\Mcp {
	class Module { public $test_registry; public function registry() { return $this->test_registry; } }
}
namespace Elementor\MCP\Composer\Admin {
	class McpSettingsController { public static function is_enabled(): bool { return ! empty( $GLOBALS['ab']['mcp'] ); } }
}
namespace Elementor {
	class Plugin { public static $instance; }
}
namespace {
	require __DIR__ . '/fixtures/store-wp.php';
	require __DIR__ . '/fixtures/store-db.php';
	use Digitalisimo\Elements\Store\Mcp\Executor;
	use Digitalisimo\Elements\Store\Mcp\Module as SMod;
	use Digitalisimo\Elements\Store\Mcp\Tools;

	class Digi_Test_Modules { public $mcp; public function get_modules( $n ) { return 'mcp' === $n ? $this->mcp : null; } }
	\Elementor\Plugin::$instance = (object) array( 'modules_manager' => new Digi_Test_Modules() );
	$GLOBALS['ab'] = array( 'mcp' => true, 'abilities' => array(), 'categories' => array(), 'guarded' => array() );
	function wp_register_ability( $id, $args ) { $GLOBALS['ab']['abilities'][ $id ] = $args; }
	function wp_register_ability_category( $id, $args ) { $GLOBALS['ab']['categories'][ $id ] = $args; }
	function hooks_named( $name ) { return $GLOBALS['wp']['filters'][ $name ] ?? array(); }
	function log_entries() { return get_option( Executor::LOG, array() ); }

	$base = __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-store';
	require $base . '/class-module.php';
	\Digitalisimo\Elements\Store\Module::init();
	require_once $base . '/mcp/class-ability.php';
	store_check( isset( hooks_named( 'elementor/init' )[20] ), 'init: arranca en elementor/init' );

	// Sin DIGITALÍSIMO Tienda: ninguna herramienta.
	SMod::boot();
	store_check( ! SMod::abilities() && array() === Tools::available(), 'Sin DIGITALÍSIMO Tienda no hay herramientas.' );

	// Con Tienda cargado y el módulo de reglas apagado: sólo modules.
	define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
	define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
	foreach ( array( 'conditions', 'originals', 'modules', 'admin', 'plugin' ) as $part ) require DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';
	$registry = new \Elementor\Modules\Mcp\Registry\Ability_Registry();
	$mcp = new \Elementor\Modules\Mcp\Module(); $mcp->test_registry = $registry;
	\Elementor\Plugin::$instance->modules_manager->mcp = $mcp;
	SMod::reset(); SMod::boot();
	store_check( array( 'digitalisimo-store/modules' ) === array_keys( $registry->abilities ), 'Con el módulo de reglas apagado sólo existe digitalisimo-store/modules.' );
	$modules_tool = $registry->abilities['digitalisimo-store/modules'];
	store_check( false === $modules_tool->is_exposed_via_proxy() && true === $modules_tool->check_permission(), 'Fuera del proxy del editor; quien administra la tienda tiene permiso.' );
	$GLOBALS['wp']['filters']['wp_abilities_api_categories_init'][10][0]();
	store_check( isset( $GLOBALS['ab']['categories']['digitalisimo-store'] ), 'Categoría propia digitalisimo-store.' );

	// modules: list, enable con dry_run y enable.
	$list = Executor::run( 'modules', array( 'action' => 'list' ) );
	store_check( 10 === count( $list['modules'] ) && 'rules' === $list['modules'][0]['id'] && 'off' === $list['modules'][0]['state'], 'list: los diez módulos, reglas apagado.' );
	$dry = Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'rules', 'dry_run' => true ) );
	store_check( true === $dry['dry_run'] && array() === \Digitalisimo\Store\Modules::enabled() && true === log_entries()[0]['dry_run'], 'enable con dry_run no enciende nada (y la bitácora lo dice).' );
	$on = Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'rules' ) );
	store_check( $on['changed'] && 'rules' === log_entries()[0]['object'] && 'ok' === log_entries()[0]['result'], 'enable enciende reglas y lo anota.' );
	store_check( Executor::run( 'rules', array( 'action' => 'list' ) ) instanceof WP_Error, 'Sin cargar el módulo (en la próxima petición), la herramienta de reglas responde que está apagado.' );
	\Digitalisimo\Store\Modules::load();
	$GLOBALS['wp']['filters'] = array();
	SMod::reset(); SMod::init(); \Elementor\Plugin::$instance->modules_manager->mcp = null; SMod::boot();
	store_check( isset( hooks_named( 'wp_abilities_api_init' )[10] ) && isset( hooks_named( 'elementor/mcp/server/tools' )[10] ), 'Sin registro del núcleo: wp_abilities_api_init y el filtro del servidor.' );
	SMod::register_abilities();
	store_check( isset( $GLOBALS['ab']['abilities']['digitalisimo-store/rules'] ) && 'execute_guarded' === $GLOBALS['ab']['abilities']['digitalisimo-store/rules']['execute_callback'][1], 'Con el módulo encendido, también digitalisimo-store/rules (con execute_guarded).' );
	store_check( array( 'x', 'digitalisimo-store/modules', 'digitalisimo-store/rules' ) === SMod::tool_slugs( array( 'x' ) ), 'tool_slugs' );
	foreach ( Tools::TOOLS as $t ) {
		$schema = Tools::input_schema( $t );
		store_check( false === $schema['additionalProperties'] && array( 'action' ) === $schema['required'] && ! isset( $schema['properties']['post_id'] ), "Esquema cerrado de $t." );
		store_check( true === Tools::definition( $t )['meta']['digitalisimo']['dry_run'] && true === Tools::definition( $t )['meta']['annotations']['destructive'], "$t anuncia la simulación y pide confirmación." );
	}

	// Permisos.
	$GLOBALS['wp']['caps'] = array( 'edit_posts' );
	$e = Executor::run( 'rules', array( 'action' => 'create', 'rule' => array( 'target' => 'payment', 'items' => array( 'cod' ) ) ) );
	store_check( $e instanceof WP_Error && 'digitalisimo_store_mcp_forbidden' === $e->get_error_code() && array() === \Digitalisimo\Store\Rules\Rules::all(), 'Sin manage_woocommerce no se crea nada.' );
	store_check( 'denied' === log_entries()[0]['result'], 'Lo denegado queda en la bitácora.' );
	$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );

	// rules: dry_run, create, update, simulate, delete, undo.
	$rule = array( 'name' => 'Contra entrega en Monterrey 64000', 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000-64999' ) ) );
	$dry = Executor::run( 'rules', array( 'action' => 'create', 'rule' => $rule, 'dry_run' => true ) );
	store_check( true === $dry['dry_run'] && array() === \Digitalisimo\Store\Rules\Rules::all(), 'create con dry_run no guarda.' );
	$created = Executor::run( 'rules', array( 'action' => 'create', 'rule' => (object) $rule ) );
	$id = $created['rule']['id'];
	store_check( 1 === count( \Digitalisimo\Store\Rules\Rules::all() ) && $id === log_entries()[0]['object'], 'create (con la regla como objeto) guarda y anota el id.' );
	$updated = Executor::run( 'rules', array( 'action' => 'update', 'rule_id' => $id, 'rule' => array( 'enabled' => false ) ) );
	store_check( false === $updated['rule']['enabled'] && 'show' === $updated['rule']['action'], 'update combina.' );
	Executor::run( 'rules', array( 'action' => 'update', 'rule_id' => $id, 'rule' => array( 'enabled' => true ) ) );
	$sim = Executor::run( 'rules', array( 'action' => 'simulate', 'cart' => array( 'total' => 500, 'postcode' => '01000', 'gateways' => array( 'cod', 'bacs' ) ) ) );
	store_check( array( 'bacs' ) === $sim['payment']['visible'], 'simulate: en la CDMX no se ve contra entrega.' );
	$entries = count( log_entries() );
	Executor::run( 'rules', array( 'action' => 'list' ) );
	store_check( $entries === count( log_entries() ), 'Las lecturas no se anotan.' );
	$del = Executor::run( 'rules', array( 'action' => 'delete', 'rule_id' => $id ) );
	store_check( $del['rule']['deleted'] > 0 && array() === \Digitalisimo\Store\Rules\Rules::active(), 'delete manda a la papelera.' );
	$changes = Executor::run( 'rules', array( 'action' => 'changes' ) );
	$undo = Executor::run( 'rules', array( 'action' => 'undo', 'change_id' => $changes['changes'][0]['change_id'] ) );
	store_check( is_array( $undo ) && 1 === count( \Digitalisimo\Store\Rules\Rules::active() ), 'undo de delete regresa la regla.' );
	$off = Executor::run( 'modules', array( 'action' => 'disable', 'module' => 'rules' ) );
	store_check( $off instanceof WP_Error && 'digitalisimo_store_module_live' === $off->get_error_code() && \Digitalisimo\Store\Modules::is_enabled( 'rules' ), 'disable con reglas encendidas pide confirm.' );
	store_check( Executor::run( 'rules', array( 'action' => 'list', 'post_id' => 1 ) ) instanceof WP_Error && Executor::run( 'rules', array( 'action' => 'borrar' ) ) instanceof WP_Error, 'Parámetros o acciones fuera del esquema se rechazan.' );
	$serialized = serialize( log_entries() );
	foreach ( array( '64000', 'Monterrey', '01000', 'postcode' ) as $value ) store_check( false === strpos( $serialized, $value ), "La bitácora no guarda valores («{$value}»)." );
	$page = Executor::run( 'modules', array( 'action' => 'log', 'per_page' => 2 ) );
	store_check( 2 === count( $page['data'] ) && $page['total'] >= 6, 'log: la bitácora paginada.' );

	// Fase 2: complementos y códigos, cada uno sólo con su módulo cargado y con su propia capacidad.
	$GLOBALS['wp']['caps'] = array( 'manage_woocommerce', 'edit_products' );
	$off = Executor::run( 'addons', array( 'action' => 'list' ) );
	store_check( $off instanceof WP_Error && 'digitalisimo_store_mcp_module_off' === $off->get_error_code() && false !== strpos( $off->get_error_message(), 'module addons' ), 'Sin el módulo de complementos, su herramienta dice cómo encenderlo.' );
	Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'addons' ) );
	Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'codes' ) );
	\Digitalisimo\Store\Modules::load();
	$GLOBALS['wp']['filters'] = array();
	SMod::reset(); SMod::init(); \Elementor\Plugin::$instance->modules_manager->mcp = null; SMod::boot(); SMod::register_abilities();
	store_check( array( 'modules', 'rules', 'addons', 'codes' ) === Tools::available() && isset( $GLOBALS['ab']['abilities']['digitalisimo-store/addons'], $GLOBALS['ab']['abilities']['digitalisimo-store/codes'] ), 'Con sus módulos encendidos existen digitalisimo-store/addons y digitalisimo-store/codes.' );
	$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );
	$group = array( 'name' => 'Envoltura para todos', 'all_products' => true, 'addons' => array( array( 'name' => 'Envoltura de regalo', 'type' => 'checkbox', 'options' => array( array( 'label' => 'Sí', 'price' => 50, 'price_type' => 'flat_fee' ) ) ) ) );
	$e = Executor::run( 'addons', array( 'action' => 'create', 'group' => $group ) );
	store_check( $e instanceof WP_Error && 'digitalisimo_store_mcp_forbidden' === $e->get_error_code() && false !== strpos( $e->get_error_message(), 'edit_products' ), 'Complementos: hace falta poder editar productos.' );
	$GLOBALS['wp']['caps'] = array( 'edit_products' );
	$dry = Executor::run( 'addons', array( 'action' => 'create', 'group' => $group, 'dry_run' => true ) );
	store_check( true === $dry['dry_run'] && array() === \Digitalisimo\Store\Addons\Groups::groups(), 'addons create con dry_run no guarda.' );
	$made = Executor::run( 'addons', array( 'action' => 'create', 'group' => (object) $group ) );
	store_check( 1 === count( \Digitalisimo\Store\Addons\Groups::groups() ) && 'g' . $made['group']['id'] === log_entries()[0]['object'], 'addons create guarda y anota el grupo (g…).' );
	$undo = Executor::run( 'addons', array( 'action' => 'undo', 'change_id' => Executor::run( 'addons', array( 'action' => 'changes' ) )['changes'][0]['change_id'] ) );
	store_check( is_array( $undo ) && array() === \Digitalisimo\Store\Addons\Groups::groups(), 'addons undo del grupo creado lo manda a la papelera.' );
	store_check( Executor::run( 'addons', array( 'action' => 'list', 'rule_id' => 'x' ) ) instanceof WP_Error, 'addons: parámetros de otra herramienta se rechazan.' );
	update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
	store_test_order( 40, 'processing' );
	$e = Executor::run( 'codes', array( 'action' => 'lookup', 'order_id' => 40 ) );
	store_check( $e instanceof WP_Error && false !== strpos( $e->get_error_message(), 'edit_shop_orders' ), 'Códigos: hace falta poder gestionar pedidos.' );
	$GLOBALS['wp']['caps'] = array( 'edit_shop_orders' );
	$look = Executor::run( 'codes', array( 'action' => 'lookup', 'order_id' => 40 ) );
	$code = $look['code'];
	store_check( 12 === strlen( $code ) && 40 === $look['order']['id'], 'codes lookup por pedido da su código.' );
	$in = Executor::run( 'codes', array( 'action' => 'checkin', 'code' => $code ) );
	store_check( 'done' === $in['result'] && 'o40' === log_entries()[0]['object'] && 'checkin' === log_entries()[0]['action'], 'codes checkin registra la entrada y anota el pedido (o40).' );
	store_check( 'already' === Executor::run( 'codes', array( 'action' => 'checkin', 'code' => $code ) )['result'], 'codes checkin otra vez: ya había entrado.' );
	$no = Executor::run( 'codes', array( 'action' => 'regenerate', 'code' => $code ) );
	store_check( $no instanceof WP_Error && 'digitalisimo_store_codes_confirm' === $no->get_error_code() && 'error' === log_entries()[0]['result'], 'codes regenerate sin confirm: error anotado.' );
	$set = Executor::run( 'codes', array( 'action' => 'settings', 'settings' => array( 'type' => 'code128' ) ) );
	store_check( $set instanceof WP_Error && 'digitalisimo_store_mcp_forbidden' === $set->get_error_code(), 'codes settings (escribir): hace falta administrar la tienda.' );
	store_check( false === strpos( serialize( log_entries() ), $code ), 'La bitácora nunca guarda el código de un pedido.' );
	$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );

	// Fase 3: ofertas y campañas, cada una sólo con su módulo cargado; sus informes, también con view_woocommerce_reports.
	$off = Executor::run( 'offers', array( 'action' => 'list' ) );
	store_check( $off instanceof WP_Error && 'digitalisimo_store_mcp_module_off' === $off->get_error_code() && false !== strpos( $off->get_error_message(), 'module offers' ), 'Sin el módulo de ofertas, su herramienta dice cómo encenderlo.' );
	Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'offers' ) );
	Executor::run( 'modules', array( 'action' => 'enable', 'module' => 'campaigns' ) );
	\Digitalisimo\Store\Modules::load();
	$GLOBALS['wp']['filters'] = array();
	SMod::reset(); SMod::init(); \Elementor\Plugin::$instance->modules_manager->mcp = null; SMod::boot(); SMod::register_abilities();
	store_check( array( 'modules', 'rules', 'addons', 'codes', 'offers', 'campaigns' ) === Tools::available() && isset( $GLOBALS['ab']['abilities']['digitalisimo-store/offers'], $GLOBALS['ab']['abilities']['digitalisimo-store/campaigns'] ), 'Con sus módulos encendidos existen digitalisimo-store/offers y digitalisimo-store/campaigns.' );
	$GLOBALS['store_products'][11] = new Store_Test_Meta_Product( 11, '200' );
	$GLOBALS['store_products_only'] = true;
	$offer = array( 'name' => 'Pilas con el taladro', 'type' => 'cart', 'product_id' => 11, 'discount_type' => 'amount', 'discount_value' => 37.5 );
	$dry   = Executor::run( 'offers', array( 'action' => 'create', 'offer' => $offer, 'dry_run' => true ) );
	store_check( true === $dry['dry_run'] && 162.5 === $dry['offer']['unit_price'] && array() === \Digitalisimo\Store\Offers\Offers::all( true ), 'offers create con dry_run responde el precio calculado ($200 − $37.50) sin guardar.' );
	$made = Executor::run( 'offers', array( 'action' => 'create', 'offer' => (object) $offer ) );
	$oid  = $made['offer']['id'];
	store_check( 1 === count( \Digitalisimo\Store\Offers\Offers::all() ) && $oid === log_entries()[0]['object'] && 'create' === log_entries()[0]['action'], 'offers create guarda y anota el ID de la oferta.' );
	$GLOBALS['wp']['caps'] = array( 'view_woocommerce_reports' );
	$stats = Executor::run( 'offers', array( 'action' => 'stats' ) );
	$deny  = Executor::run( 'offers', array( 'action' => 'update', 'offer_id' => $oid, 'offer' => array( 'enabled' => false ) ) );
	store_check( true === $stats['ok'] && $deny instanceof WP_Error && 'digitalisimo_store_mcp_forbidden' === $deny->get_error_code() && \Digitalisimo\Store\Offers\Offers::get( $oid )['enabled'], 'Quien sólo ve informes lee stats pero no cambia ofertas.' );
	$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );
	$camp = Executor::run( 'campaigns', array( 'action' => 'create', 'campaign' => array( 'name' => 'Buen Fin', 'start' => '2026-11-13', 'end' => '2026-11-16', 'limit' => 100 ) ) );
	store_check( 'c' . $camp['campaign']['id'] === log_entries()[0]['object'] && 100 === $camp['campaign']['limit'], 'campaigns create guarda y anota la campaña (c…).' );
	$no = Executor::run( 'campaigns', array( 'action' => 'delete', 'campaign_id' => $camp['campaign']['id'] ) );
	store_check( $no instanceof WP_Error && 'digitalisimo_store_campaign_confirm' === $no->get_error_code() && 'error' === log_entries()[0]['result'], 'campaigns delete sin confirm: error anotado y nada borrado.' );
	store_check( Executor::run( 'campaigns', array( 'action' => 'list', 'offer_id' => 'x' ) ) instanceof WP_Error && Executor::run( 'offers', array( 'action' => 'list', 'campaign_id' => 1 ) ) instanceof WP_Error, 'Parámetros de la otra herramienta se rechazan.' );
	$serialized = serialize( log_entries() );
	foreach ( array( '37.5', '162.5', 'Pilas', 'Buen Fin', '2026-11-13' ) as $value ) store_check( false === strpos( $serialized, $value ), "La bitácora no guarda valores de ofertas ni campañas («{$value}»)." );

	$GLOBALS['wp']['filters'] = array(); $GLOBALS['ab']['mcp'] = false;
	SMod::reset(); SMod::boot();
	store_check( ! SMod::abilities() && ! hooks_named( 'wp_abilities_api_init' ), 'Con el MCP del sitio apagado no se registra nada.' );
	store_done( 'Elements, Tienda en el MCP' );
}
