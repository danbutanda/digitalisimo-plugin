<?php
/**
 * `wp digitalisimo comentarios estado | limpiar | deshacer` (WP-CLI). Usa el mismo motor por tramos que la pantalla:
 * respaldo completo antes de borrar, sin agotar memoria, y nunca toca notas de pedidos ni tipos internos.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

if ( class_exists( '\\WP_CLI\\Dispatcher\\CommandNamespace' ) && ! class_exists( __NAMESPACE__ . '\\Cli_Namespace', false ) ) {
	/** Herramientas de DIGITALÍSIMO por WP-CLI. */
	final class Cli_Namespace extends \WP_CLI\Dispatcher\CommandNamespace {}
}

final class Cli {
	const FILTERS = array( 'spam' => 'spam', 'spam-y-pendientes' => 'spam_pending', 'reglas' => 'rules', 'todos' => 'all' );

	public static function register() {
		if ( ! class_exists( '\\WP_CLI' ) ) return;
		// «wp digitalisimo» es un espacio de nombres común: sólo se crea si nadie lo creó antes.
		$root = \WP_CLI::get_root_command();
		$path = array( 'digitalisimo' );
		if ( ! $root->find_subcommand( $path ) && class_exists( __NAMESPACE__ . '\\Cli_Namespace' ) ) \WP_CLI::add_command( 'digitalisimo', Cli_Namespace::class );
		\WP_CLI::add_command( 'digitalisimo comentarios', __CLASS__ );
	}

	/**
	 * Estado de los comentarios: cifras, alertas y la limpieza en curso.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table o json.
	 * ---
	 * default: table
	 * ---
	 */
	public function estado( $args, $assoc ) {
		$stats = Stats::compute();
		Stats::store( $stats );
		$out = array(
			'aprobados'        => $stats['approved'],
			'pendientes'       => $stats['pending'],
			'spam'             => $stats['spam'],
			'con_enlaces'      => $stats['links_pct'] . '%',
			'otro_alfabeto'    => $stats['script_pct'] . '%',
			'ultima_hora'      => $stats['last_hour'],
			'entrada_mayor'    => $stats['top'] ? $stats['top']['title'] . ' (' . $stats['top']['count'] . ')' : '',
			'bloqueados_24h'   => array_sum( (array) $stats['blocked'] ),
			'alertas'          => implode( ' | ', Stats::alerts( $stats ) ),
			'limpieza'         => Cleaner::progress()['message'],
		);
		if ( 'json' === ( $assoc['format'] ?? 'table' ) ) {
			\WP_CLI::line( wp_json_encode( array( 'stats' => $stats, 'alerts' => Stats::alerts( $stats ), 'job' => Cleaner::progress(), 'backups' => Cleaner::runs() ) ) );
			return;
		}
		foreach ( $out as $key => $value ) \WP_CLI::line( str_pad( $key, 16 ) . ' ' . $value );
	}

	/**
	 * Limpia comentarios: primero guarda un respaldo de todo lo que se borrará y después borra por partes.
	 *
	 * ## OPTIONS
	 *
	 * [--filtro=<filtro>]
	 * : Qué borrar.
	 * ---
	 * default: spam
	 * options:
	 *   - spam
	 *   - spam-y-pendientes
	 *   - reglas
	 *   - todos
	 * ---
	 *
	 * [--dry-run]
	 * : Sólo cuenta lo que se borraría (en «reglas» revisa todos los comentarios).
	 *
	 * [--yes]
	 * : No pide confirmación (con «todos» también hace falta).
	 */
	public function limpiar( $args, $assoc ) {
		$filter = self::FILTERS[ $assoc['filtro'] ?? 'spam' ] ?? '';
		if ( '' === $filter ) \WP_CLI::error( 'Filtro desconocido.' );
		if ( ! empty( $assoc['dry-run'] ) ) {
			$preview = 'rules' === $filter ? array( 'count' => Cleaner::scan_rules() ) : Cleaner::preview( $filter );
			if ( is_wp_error( $preview ) ) \WP_CLI::error( $preview->get_error_message() );
			\WP_CLI::success( sprintf( 'Se borrarían %s comentarios (simulación: no se cambió nada).', number_format( (int) $preview['count'] ) ) );
			return;
		}
		\WP_CLI::confirm( 'Se guardará un respaldo y después se borrarán los comentarios elegidos. ¿Seguir?', $assoc );
		$confirm = '';
		if ( 'all' === $filter ) {
			\WP_CLI::confirm( 'Esto borra TAMBIÉN los comentarios buenos (no las reseñas de productos). ¿Seguro?', $assoc );
			$confirm = Cleaner::CONFIRM_ALL;
		}
		self::drive( Cleaner::start( 'clean', array( 'filter' => $filter, 'confirm' => $confirm ) ) );
	}

	/**
	 * Deshace una limpieza (o reabre un cierre) desde su respaldo. Sin ID, la limpieza más reciente que se puede deshacer.
	 *
	 * ## OPTIONS
	 *
	 * [<respaldo>]
	 * : ID del respaldo (ver «estado --format=json»).
	 *
	 * [--yes]
	 * : No pide confirmación.
	 */
	public function deshacer( $args, $assoc ) {
		$id  = (string) ( $args[0] ?? '' );
		$run = null;
		foreach ( Cleaner::runs() as $row ) if ( in_array( $row['status'], array( 'ready', 'failed' ), true ) && ( '' === $id ? 'clean' === $row['kind'] : $id === $row['id'] ) ) { $run = $row; break; }
		if ( ! $run ) \WP_CLI::error( 'No hay un respaldo que se pueda deshacer.' );
		\WP_CLI::confirm( sprintf( 'Se restaurará el respaldo %s (%s). ¿Seguir?', $run['id'], number_format( (int) $run['count'] ) ), $assoc );
		self::drive( Cleaner::start( 'clean' === $run['kind'] ? 'undo' : 'reopen', array( 'run' => $run['id'] ) ) );
	}

	private static function drive( $job ) {
		if ( is_wp_error( $job ) ) \WP_CLI::error( $job->get_error_message() );
		$last = '';
		do {
			$job      = Cleaner::step( 25 );
			$progress = Cleaner::progress( $job );
			if ( $progress['message'] !== $last ) \WP_CLI::line( $progress['percent'] . '% ' . $progress['message'] );
			$last = $progress['message'];
			if ( '' !== $progress['error'] && $progress['running'] ) \WP_CLI::error( $progress['error'] );
			if ( ! empty( $progress['busy'] ) ) sleep( 2 );
		} while ( $progress['running'] );
		if ( 'failed' === $progress['phase'] ) \WP_CLI::error( $progress['message'] );
		\WP_CLI::success( $progress['message'] );
	}
}
