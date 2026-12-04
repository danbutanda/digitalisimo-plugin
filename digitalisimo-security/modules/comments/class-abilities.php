<?php
/**
 * Comentarios en el MCP del sitio (Abilities API de WordPress y, con DIGITALÍSIMO Elements, su servidor
 * `/wp-json/elementor/mcp`, por el filtro `elementor/mcp/server/tools`, como la salud de plugins de Tools):
 *  - `digitalisimo-security/comments-report` (sólo lee, `moderate_comments`): el estado de la detección y el trabajo en curso.
 *  - `digitalisimo-security/comments-manage` (escribe, `manage_options`): aplicar o deshacer lo recomendado, cerrar o
 *    reabrir en todo el sitio, limpiar con respaldo (con simulación) y deshacer una limpieza. Una limpieza grande avanza
 *    unos segundos en la llamada y sigue sola en segundo plano; `status` dice cómo va.
 * La bitácora de escrituras del MCP de Elements anota sola cada llamada que escribe (ability sin `readonly`); la
 * simulación (`dry_run`) y `status` no se anotan.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Abilities {
	const CATEGORY = 'digitalisimo-security';
	const REPORT   = 'digitalisimo-security/comments-report';
	const MANAGE   = 'digitalisimo-security/comments-manage';
	const ACTIONS  = array( 'status', 'apply_recommended', 'revert_recommended', 'close_all', 'reopen', 'clean', 'undo' );

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) ) return;
		wp_register_ability_category( self::CATEGORY, array( 'label' => 'DIGITALÍSIMO Seguridad', 'description' => 'Protección del sitio: comentarios sin spam.' ) );
	}

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		foreach ( array( self::REPORT => self::report_definition(), self::MANAGE => self::manage_definition() ) as $name => $def ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) continue;
			wp_register_ability( $name, $def );
		}
	}

	public static function report_definition() {
		return array(
			'label'               => 'Comentarios: estado y spam',
			'description'         => 'Cuántos comentarios hay aprobados, pendientes y en spam, qué parte trae enlaces o está en un alfabeto que el sitio no usa, cuántos llegaron por hora en las últimas 24 horas, la entrada con más comentarios y lo que pesa, lo que bloqueó la protección, las alertas activas, los ajustes recomendados y la limpieza en curso. refresh: true recalcula ahora (consultas acotadas); si no, da lo calculado en segundo plano. No cambia nada.',
			'category'            => self::CATEGORY,
			'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array( 'refresh' => array( 'type' => 'boolean', 'default' => false ) ), 'additionalProperties' => false ),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'report' ),
			'permission_callback' => array( __CLASS__, 'can_read' ),
			'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ),
		);
	}

	public static function manage_definition() {
		return array(
			'label'               => 'Comentarios: proteger y limpiar',
			'description'         => 'action: status (cómo va la limpieza), apply_recommended (moderación, comentarios cerrados en entradas nuevas y viejas, por páginas), revert_recommended, close_all (cierra comentarios en todo el sitio; products: true incluye reseñas), reopen (run: el cierre a deshacer), clean (filter: spam | spam_pending | rules | all; all exige confirm "' . Cleaner::CONFIRM_ALL . '"; primero respalda y luego borra por partes; dry_run: true sólo cuenta) y undo (run: la limpieza a deshacer). Nunca toca notas de pedidos ni tipos internos. Una limpieza grande sigue sola en segundo plano: consulta con status.',
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'   => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'filter'   => array( 'type' => 'string', 'enum' => array_keys( Cleaner::FILTERS ) ),
					'confirm'  => array( 'type' => 'string' ),
					'products' => array( 'type' => 'boolean', 'default' => false ),
					'run'      => array( 'type' => 'string' ),
					'dry_run'  => array( 'type' => 'boolean', 'default' => false ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'manage' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ), 'digitalisimo' => array( 'dry_run' => true ) ),
		);
	}

	public static function can_read( $input = null ) {
		return is_user_logged_in() && current_user_can( 'moderate_comments' );
	}

	public static function can_manage( $input = null ) {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	public static function report( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$stats = Stats::stored();
		if ( ! empty( $input['refresh'] ) || ! $stats ) {
			$stats = Stats::compute();
			Stats::store( $stats );
		}
		$recommended = array();
		foreach ( Settings::recommended() as $option => $row ) $recommended[ $option ] = array( 'now' => (string) get_option( $option ), 'recommended' => $row[0] );
		return array(
			'site'        => home_url( '/' ),
			'stats'       => $stats,
			'alerts'      => Stats::alerts( $stats ),
			'protection'  => array( 'active' => (bool) Settings::get( 'protect' ), 'action' => (string) Settings::get( 'action' ), 'blocked_scripts' => Settings::rules_config()['scripts'], 'grace' => Settings::in_grace() ),
			'recommended' => array( 'applied' => Settings::recommended_applied(), 'options' => $recommended ),
			'job'         => Cleaner::progress(),
			'backups'     => array_map( static function ( $run ) { return array_intersect_key( $run, array_flip( array( 'id', 'kind', 'filter', 'date', 'count', 'status' ) ) ); }, Cleaner::runs() ),
		);
	}

	public static function manage( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		switch ( $action ) {
			case 'status':
				return array( 'ok' => true, 'job' => Cleaner::progress() );
			case 'apply_recommended':
				if ( ! empty( $input['dry_run'] ) ) return array( 'ok' => true, 'dry_run' => true, 'applied' => Settings::recommended_applied() );
				return array( 'ok' => true, 'changed' => Settings::apply_recommended() );
			case 'revert_recommended':
				if ( ! empty( $input['dry_run'] ) ) return array( 'ok' => true, 'dry_run' => true, 'previous' => get_option( Settings::PREVIOUS, array() ) );
				return array( 'ok' => true, 'changed' => Settings::revert_recommended() );
			case 'clean':
				if ( ! empty( $input['dry_run'] ) ) {
					$preview = Cleaner::preview( (string) ( $input['filter'] ?? '' ) );
					return is_wp_error( $preview ) ? $preview : array( 'ok' => true, 'dry_run' => true ) + $preview;
				}
				return self::run( 'clean', array( 'filter' => (string) ( $input['filter'] ?? '' ), 'confirm' => (string) ( $input['confirm'] ?? '' ) ) );
			case 'close_all':
				if ( ! empty( $input['dry_run'] ) ) return array( 'ok' => true, 'dry_run' => true, 'types' => Cleaner::closable_types( ! empty( $input['products'] ) ) );
				return self::run( 'close', array( 'products' => ! empty( $input['products'] ) ) );
			case 'undo':
			case 'reopen':
				if ( ! empty( $input['dry_run'] ) ) return array( 'ok' => true, 'dry_run' => true, 'run' => Cleaner::run( (string) ( $input['run'] ?? '' ) ) );
				return self::run( $action, array( 'run' => (string) ( $input['run'] ?? '' ) ) );
		}
		return new \WP_Error( 'digitalisimo_comments_action', 'Acción desconocida.' );
	}

	private static function run( $kind, array $args ) {
		$job = Cleaner::start( $kind, $args );
		if ( is_wp_error( $job ) ) return $job;
		$job = Cleaner::step( 15 );
		return array( 'ok' => true, 'job' => Cleaner::progress( $job ), 'note' => Cleaner::running( $job ) ? 'Sigue en segundo plano; consulta con action: status.' : '' );
	}

	/** El servidor MCP de DIGITALÍSIMO Elements las ofrece junto a las suyas. */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) ) foreach ( array( self::REPORT, self::MANAGE ) as $name ) if ( ! in_array( $name, $tools, true ) ) $tools[] = $name;
		return $tools;
	}
}
