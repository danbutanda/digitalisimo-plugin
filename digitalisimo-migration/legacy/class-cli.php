<?php
namespace Digitalisimo\Elements\Legacy;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-migration.php';
require_once __DIR__ . '/class-runner.php';
Runner::load();

/**
 * Migrar en un clic desde la línea de órdenes (--run, en el sitio de --url o, con --network, en toda la red), y el
 * inventario, la conversión y las recuperaciones de Element Pack del sitio indicado con --url.
 */
final class Cli {
	/**
	 * Muestra el inventario o convierte/restaura los documentos del sitio.
	 *
	 * ## OPTIONS
	 *
	 * [--run]
	 * : Migración completa, como el botón Migrar: respaldo completo con DIGITALÍSIMO Backups, instalación de los plugins
	 * DIGITALÍSIMO que reemplazan a los del sitio, conversión del contenido (desactiva Element Pack, Elementor Pro, PRO
	 * Elements y Elementor), importación (SEO), tema DIGITALÍSIMO donde es seguro y, si todo salió bien, borrado de lo
	 * reemplazado. Con --network, lo mismo en toda la red (cada sitio en su propio proceso).
	 *
	 * [--convert]
	 * : Convierte todos los documentos pendientes al formato propio, con copia del original (Element Pack desactivado).
	 *
	 * [--revert]
	 * : Restaura lo convertido: primero la plataforma (plantillas, fuentes, iconos, fragmentos, kit, barra lateral),
	 * después los documentos. Exige Element Pack activo (si no, el sitio se quedaría sin cabecera) y omite lo editado
	 * después de migrar. Los plugins se reactivan a mano.
	 *
	 * [--run-id=<id>]
	 * : Interno: el clic del proceso que relanzó esta orden (con --run), para no empezar otra migración si ya terminó.
	 *
	 * [--force]
	 * : Con --revert: restaura también lo editado después de migrar, y sin Element Pack activo.
	 *
	 * [--network]
	 * : En Multisite: con --run, migra toda la red (cada sitio en su propio proceso); sin --run, sólo muestra el
	 * inventario de todos los sitios (no convierte ni restaura). Con --pro, el inventario de PRO de todos los sitios.
	 *
	 * [--pro]
	 * : Sólo muestra el inventario de los widgets de PRO del sitio (no convierte nada): por widget, su familia, elementos
	 * y documentos que lo usan (entradas, páginas, plantillas, popups y Loop Items), los de revisiones y autoguardados
	 * aparte, y si Migrar lo convierte a un widget propio o queda pendiente de su familia. Sirve para ordenar las
	 * familias por uso real.
	 *
	 * [--porto]
	 * : Tema Porto: convierte los widgets `porto_*` con equivalente (botón, caja de información, título con subtítulo,
	 * productos y categorías), crea la cabecera (desde su constructor) y el pie (desde sus áreas de widgets) como
	 * plantillas del Theme Builder y pasa colores, fuentes y ancho al kit. Copia de cada documento antes de escribir.
	 * Con --dry-run sólo informa; con --revert lo deshace.
	 *
	 * [--rename]
	 * : Con --porto: en un sitio convertido con Migración 1.0.48 o anterior, renombra lo que dejó a la vista (títulos de
	 * las plantillas y clases) por nombres neutros, con respaldo. Con --dry-run sólo dice qué cambiaría.
	 *
	 * [--rename-undo]
	 * : Con --porto: deshace el último --rename y borra su respaldo (sólo lo que nadie cambió después; con --force, todo).
	 *
	 * [--dry-run]
	 * : Con --porto: informa sin escribir.
	 *
	 * [--format=<format>]
	 * : Con --pro: `table` (por defecto) o `json`.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp digitalisimo-migration --run --url=https://sitio.example/
	 *     wp digitalisimo-migration --run --network
	 *     wp digitalisimo-migration --url=https://sitio.example/
	 *     wp digitalisimo-migration --convert --url=https://sitio.example/
	 *     wp digitalisimo-migration --repair --url=https://sitio.example/   (reglas de visibilidad perdidas, desde la copia original)
	 *     wp digitalisimo-migration --recover --url=https://sitio.example/  (páginas sobrescritas por la conversión de una revisión, desde su última revisión guardada)
	 *     wp digitalisimo-migration --network
	 *     wp digitalisimo-migration --pro --url=https://sitio.example/
	 *     wp digitalisimo-migration --pro --format=json --url=https://sitio.example/
	 *     wp digitalisimo-migration --pro --network --format=json
	 *     wp digitalisimo-migration --porto --dry-run --url=https://sitio.example/
	 */
	public function __invoke( $args, $assoc ) {
		if ( ! empty( $assoc['run'] ) ) {
			// En un sitio de una red (`--run --url=…`, lo que lanza `--run --network` para cada sitio), la tarea de contenido
			// de ese sitio, como siempre: la sustitución completa es de la red.
			if ( empty( $assoc['network'] ) && is_multisite() ) {
				self::run_site();
				return;
			}
			// «Migrar» lo hace todo (respaldo, instalación, contenido, importación, tema y limpieza): la tarea completa.
			if ( class_exists( '\\Digitalisimo\\Migration\\Full' ) ) {
				\Digitalisimo\Migration\Full::cli( ! empty( $assoc['network'] ), (string) ( $assoc['run-id'] ?? '' ) );
				return;
			}
			empty( $assoc['network'] ) ? self::run_site() : self::run_network();
			return;
		}
		if ( ! empty( $assoc['porto'] ) ) {
			require_once __DIR__ . '/class-porto.php';
			// Renombrar lo que dejó una conversión anterior (cero rastro), con respaldo; --rename-undo lo deja como estaba.
			if ( ! empty( $assoc['rename'] ) || ! empty( $assoc['rename-undo'] ) ) {
				require_once __DIR__ . '/class-porto-rename.php';
				// Por lotes: se repite mientras queden documentos (cada pasada con su presupuesto de tiempo).
				do {
					$result = ! empty( $assoc['rename-undo'] ) ? Porto_Rename::undo( ! empty( $assoc['force'] ) ) : Porto_Rename::apply( ! empty( $assoc['dry-run'] ) );
					if ( ! empty( $result['pending'] ) && empty( $assoc['dry-run'] ) ) {
						\WP_CLI::log( (string) $result['message'] );
					}
				} while ( ! empty( $result['ok'] ) && ! empty( $result['pending'] ) && empty( $assoc['dry-run'] ) );
				if ( empty( $result['ok'] ) ) {
					\WP_CLI::error( (string) $result['message'] );
				}
				\WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				return;
			}
			if ( ! empty( $assoc['revert'] ) ) {
				if ( '' !== Porto::alien() ) {
					\WP_CLI::error( Porto::alien() );
				}
				if ( empty( $assoc['force'] ) && '' !== Porto::revert_refusal() ) {
					\WP_CLI::error( Porto::revert_refusal() );
				}
				\WP_CLI::success( sprintf( 'Porto: %d documentos devueltos a su copia.', Porto::revert( ! empty( $assoc['force'] ) ) ) );
				return;
			}
			if ( ! Porto::present() ) {
				\WP_CLI::error( 'Este sitio no tiene rastro del tema Porto (ni activo ni sus opciones).' );
			}
			$result = Porto::apply( ! empty( $assoc['dry-run'] ) );
			if ( ! empty( $result['refused'] ) ) {
				\WP_CLI::error( (string) $result['refused'] );
			}
			unset( $result['refused'] );
			\WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		if ( ! empty( $assoc['pro'] ) ) {
			if ( ! empty( $assoc['convert'] ) || ! empty( $assoc['revert'] ) || ! empty( $assoc['repair'] ) || ! empty( $assoc['recover'] ) ) {
				\WP_CLI::error( '--pro sólo muestra el inventario: los widgets de PRO se convierten con --run (o con el botón Migrar).' );
			}
			self::pro( ! empty( $assoc['network'] ), 'json' === ( $assoc['format'] ?? 'table' ) ? 'json' : 'table' );
			return;
		}
		if ( ! empty( $assoc['network'] ) ) {
			if ( ! empty( $assoc['convert'] ) || ! empty( $assoc['revert'] ) || ! empty( $assoc['repair'] ) || ! empty( $assoc['recover'] ) ) {
				\WP_CLI::error( 'La conversión, la reparación, la recuperación y la restauración se lanzan sitio por sitio con --url.' );
			}
			$rows    = array();
			$without = array();
			foreach ( is_multisite() ? get_sites( array( 'number' => 0, 'fields' => 'ids' ) ) : array( get_current_blog_id() ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				foreach ( self::rows() as $row ) {
					$rows[] = array( 'sitio' => home_url( '/' ) ) + $row;
				}
				// Lo que la migración no convierte en ese sitio, como en la columna «Sin equivalente» de la pantalla de red.
				$line = Migration::without_summary( Runner::report() );
				if ( '' !== $line ) {
					$without[] = home_url( '/' ) . ': ' . $line;
				}
				restore_current_blog();
			}
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'sitio', 'widget', 'elementos', 'documentos', 'adaptador' ) );
			foreach ( $without as $line ) {
				\WP_CLI::warning( 'Sin equivalente en ' . $line . '. Detalle con --url en cada sitio.' );
			}
			return;
		}
		if ( ! empty( $assoc['repair'] ) ) {
			$totals = Migration::repair_all();
			\WP_CLI::success( sprintf( 'Reglas de visibilidad recuperadas en %d documentos (%d elementos).', $totals['documents'], $totals['elements'] ) );
			return;
		}
		if ( ! empty( $assoc['recover'] ) ) {
			$count = 0;
			foreach ( Migration::overwritten_parents() as $parent_id => $info ) {
				$count += '' !== Migration::recover_from_revision( $parent_id, $info['revision'] ) ? 1 : 0;
			}
			\WP_CLI::success( sprintf( 'Páginas recuperadas desde su última revisión guardada o su copia original: %d', $count ) );
			$left = count( Migration::overwritten_parents() );
			if ( $left ) {
				\WP_CLI::warning( sprintf( '%d páginas sin revisión guardada ni copia original distinta de la que las sobrescribió: revísalas en el editor (Herramientas → Migrar a DIGITALÍSIMO las lista).', $left ) );
			}
			return;
		}
		if ( ! empty( $assoc['revert'] ) ) {
			$result = Runner::revert( ! empty( $assoc['force'] ) );
			if ( $result['refused'] && ! empty( $result['porto'] ) ) {
				\WP_CLI::error( (string) $result['porto'] );
			}
			if ( $result['refused'] ) {
				\WP_CLI::error( 'Restaurar exige Element Pack activo en este sitio o en la red: sin él, el sitio se quedaría sin la cabecera y el pie de Element Pack. Actívalo y vuelve a ejecutar la orden, o usa --force.' );
			}
			foreach ( $result['codes'] as $code ) {
				if ( is_array( $code ) && 'core.revert_skipped' === ( $code[0] ?? '' ) ) {
					\WP_CLI::warning( sprintf( 'No se restauró el documento %d: cambió después de migrar (usa --force para restaurarlo igualmente).', (int) ( $code[1]['id'] ?? 0 ) ) );
				}
			}
			\WP_CLI::success( sprintf( 'Documentos restaurados: %d. Omitidos por haber cambiado después de migrar: %d.', (int) $result['documents'], (int) $result['skipped'] ) );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', self::rows(), array( 'widget', 'elementos', 'documentos', 'adaptador' ) );
		$figures = Migration::figures();
		if ( $figures['elements'] ) {
			\WP_CLI::log( sprintf( 'Máscaras y separadores de Element Pack: %d elementos en %d documentos.', $figures['elements'], $figures['documents'] ) );
		}
		if ( $figures['missing'] ) {
			\WP_CLI::warning( 'Sin archivo (la conversión los retira): ' . implode( ', ', $figures['missing'] ) . '. Mantén Element Pack instalado y desactivado hasta convertir.' );
		}
		// El análisis previo de F8, entero (en la pantalla va por trozos).
		$analysis = Migration::analyze_step( 0 );
		\WP_CLI::log( self::text( Report::render( (array) $analysis['report'], 'cli' ) ) );
		if ( empty( $assoc['convert'] ) ) {
			return;
		}
		if ( Translator::element_pack_active() ) {
			\WP_CLI::error( 'Desactiva Element Pack en este sitio antes de convertir: sus controles ocupan los mismos nombres.' );
		}
		$totals = array( 'native' => 0, 'documents' => 0 );
		foreach ( Migration::convertible() as $post_id ) {
			$stats = Migration::convert_document( $post_id );
			if ( ! empty( $stats['native'] ) ) {
				$totals['documents']++;
				$totals['native'] += $stats['native'];
			}
		}
		\WP_CLI::success( sprintf( '%d documentos convertidos (%d elementos): ya sólo usan widgets y ajustes propios.', $totals['documents'], $totals['native'] ) );
		$blocked = count( Migration::classify()['blocked'] );
		if ( $blocked ) {
			\WP_CLI::warning( sprintf( '%d documentos conservan sólo widgets sin adaptador y no cambian: sustitúyelos en el editor por la alternativa que indica la tabla.', $blocked ) );
		}
	}

	/**
	 * Migración del sitio en curso. Tras desactivar plugins, este proceso aún los tiene cargados: la tarea continúa en un
	 * proceso nuevo de WP-CLI (con los mismos parámetros globales, --url incluido), que ya arranca sin ellos.
	 */
	private static function run_site() {
		$reason = Runner::requirements();
		if ( null !== $reason ) {
			\WP_CLI::error( $reason );
		}
		$state = Runner::run( true, true );
		if ( ! empty( $state['busy'] ) ) {
			\WP_CLI::error( 'Otra petición está ejecutando la migración de este sitio: espera a que termine.' );
		}
		if ( ! empty( $state['wait_network'] ) && empty( $state['done'] ) ) {
			// La barrera de la red: este sitio ya preparó lo suyo y la red lo libera (aquí no se relanza nada).
			\WP_CLI::log( 'Esperando a la migración de la red.' );
			return;
		}
		if ( ! empty( $state['elements_old'] ) ) {
			\WP_CLI::error( (string) $state['elements_old'] );
		}
		if ( ! empty( $state['pause'] ) ) {
			\WP_CLI::log( 'Plugins desactivados: ' . implode( ', ', (array) $state['counts']['deactivated'] ) . '. La migración continúa en un proceso nuevo.' );
			// Si el proceso nuevo falla, esta orden termina con su mismo código de salida.
			\WP_CLI::runcommand( 'digitalisimo-migration --run', array( 'launch' => true, 'exit_error' => true, 'return' => false ) );
			return;
		}
		\WP_CLI::log( self::text( Runner::render( $state, 'cli' ) ) );
		if ( empty( $state['done'] ) ) {
			\WP_CLI::error( 'La migración no terminó: vuelve a ejecutar la orden; sigue donde quedó.' );
		}
		\WP_CLI::success( Runner::has_pending( $state ) ? 'Migración completada, con asuntos por revisar (arriba).' : 'Migración completada.' );
	}

	/**
	 * Migración de la red (V.6): arranca la de red, migra cada sitio en su propio proceso, libera la barrera (y relanza
	 * una vez los sitios sin preparar), migra cada sitio otra vez y cierra la red (Prime Slider al final).
	 */
	private static function run_network() {
		if ( ! is_multisite() ) {
			\WP_CLI::error( 'Esta instalación no es una red: usa --run sin --network.' );
		}
		$reason = Runner::requirements();
		if ( null !== $reason ) {
			\WP_CLI::error( $reason );
		}
		$job = Runner::network_start( true );
		if ( ! empty( $job['error'] ) ) {
			\WP_CLI::error( (string) $job['error'] );
		}
		self::run_sites( $job );
		$job = Runner::network_release();
		if ( ! empty( $job['barrier'] ) && empty( $job['released'] ) && empty( $job['done'] ) ) {
			// Sitios que aún no prepararon: se relanzan una vez y se aplica la misma regla.
			self::run_sites( Runner::network_summary( false ) );
			Runner::network_release();
		}
		self::run_sites( Runner::network_summary( false ) );
		Runner::network_finish();
		$job    = Runner::network_summary();
		$failed = array();
		foreach ( (array) ( $job['status'] ?? array() ) as $row ) {
			if ( 'done' !== $row['status'] ) {
				$failed[] = $row['url'];
			}
		}
		\WP_CLI::log( self::text( Runner::render_network( $job, 'cli' ) ) );
		if ( $failed || empty( $job['done'] ) ) {
			\WP_CLI::error( 'La migración de la red no terminó' . ( $failed ? ' (falta en ' . implode( ', ', $failed ) . ')' : '' ) . ': vuelve a ejecutar la orden; cada sitio sigue donde quedó (los que esperan a la red se liberan con el WP-Cron del sitio principal al vencer el plazo).' );
		}
		\WP_CLI::success( 'Migración de la red completada.' );
	}

	/**
	 * La etapa de contenido de la tarea completa en una red (Full::cli()): cada sitio en su propio proceso, la barrera
	 * y el cierre, como `--run --network` de siempre, sin el mensaje final (lo da la tarea completa).
	 */
	public static function network_content() {
		$job = Runner::network_start( true );
		if ( ! empty( $job['error'] ) ) {
			\WP_CLI::error( (string) $job['error'] );
		}
		self::run_sites( $job );
		$job = Runner::network_release();
		if ( ! empty( $job['barrier'] ) && empty( $job['released'] ) && empty( $job['done'] ) ) {
			self::run_sites( Runner::network_summary( false ) );
			Runner::network_release();
		}
		self::run_sites( Runner::network_summary( false ) );
		Runner::network_finish();
	}

	/** Cada sitio en marcha, en su propio proceso, con la salida en directo (el estado final de cada uno lo dice). */
	private static function run_sites( $job ) {
		foreach ( (array) ( $job['status'] ?? array() ) as $row ) {
			if ( 'running' !== $row['status'] ) {
				continue;
			}
			\WP_CLI::log( sprintf( '— %s (%s)', $row['name'], $row['url'] ) );
			\WP_CLI::runcommand( \WP_CLI\Utils\esc_cmd( 'digitalisimo-migration --run --url=%s', $row['url'] ), array( 'launch' => true, 'exit_error' => false, 'return' => false ) );
		}
	}

	/** El informe en texto para la terminal (el de la tarea completa si está cargada: el mismo resumen). */
	private static function text( $html ) {
		if ( class_exists( '\\Digitalisimo\\Migration\\Full' ) ) {
			return \Digitalisimo\Migration\Full::text( $html );
		}
		$text = str_replace( array( '</p>', '</li>', '</tr>', '</h3>', '</div>' ), "\n", (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( str_replace( '</td>', ' · ', $text ) ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( "/\n\s*\n+/", "\n", $text ) );
	}

	/**
	 * Inventario de los widgets de PRO del sitio en curso o, con $network, de cada sitio de la red (Pro::inventory(),
	 * por lotes). En tabla, una fila por widget y sitio, y los totales por familia de más a menos usada; en JSON, el
	 * inventario completo de cada sitio.
	 */
	private static function pro( $network, $format ) {
		$sites = $network && is_multisite() ? get_sites( array( 'number' => 0, 'fields' => 'ids' ) ) : array( get_current_blog_id() );
		$all   = array();
		foreach ( $sites as $site_id ) {
			$switch = (int) $site_id !== (int) get_current_blog_id();
			if ( $switch ) {
				switch_to_blog( (int) $site_id );
			}
			try {
				$inventory = Pro::inventory();
				unset( $inventory['report'] );
				$all[] = array( 'site' => home_url( '/' ) ) + $inventory;
			} finally {
				if ( $switch ) {
					restore_current_blog();
				}
			}
		}
		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $network ? $all : $all[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		if ( ! Pro::available() ) {
			\WP_CLI::error( 'Para contar los widgets de PRO hay que actualizar DIGITALÍSIMO Elements: esta versión no trae el núcleo de conversión.' );
		}
		$rows     = array();
		$families = array();
		foreach ( $all as $site ) {
			foreach ( $site['widgets'] as $row ) {
				$rows[] = ( $network ? array( 'sitio' => $site['site'] ) : array() ) + array(
					'familia'    => $row['family'],
					'widget'     => $row['widget'],
					'elementos'  => $row['elements'],
					'documentos' => $row['documents'],
					'revisiones' => $row['revision_elements'],
					'estado'     => $row['status'],
				);
			}
			foreach ( $site['families'] as $family => $row ) {
				$families[ $family ] = $families[ $family ] ?? array( 'label' => $row['label'], 'elements' => 0, 'documents' => 0 );
				$families[ $family ]['elements']  += $row['elements'];
				$families[ $family ]['documents'] += $row['documents'];
			}
			\WP_CLI::log( sprintf( '%s: %d documentos revisados; widgets de PRO en %d documentos y en %d revisiones o autoguardados.', $site['site'], $site['scanned'], $site['documents'], $site['revisions'] ) );
		}
		if ( ! $rows ) {
			\WP_CLI::success( 'Ningún documento usa widgets de PRO.' );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array_keys( $rows[0] ) );
		uasort( $families, static function ( $a, $b ) {
			return array( -$a['elements'], -$a['documents'] ) <=> array( -$b['elements'], -$b['documents'] );
		} );
		$lines = array();
		foreach ( $families as $family => $row ) {
			$lines[] = array( 'familia' => $family, 'nombre' => $row['label'], 'elementos' => $row['elements'], 'documentos' => $row['documents'] );
		}
		\WP_CLI::log( 'Por familia, de más a menos usada:' );
		\WP_CLI\Utils\format_items( 'table', $lines, array( 'familia', 'nombre', 'elementos', 'documentos' ) );
	}

	/** Inventario del sitio en curso; un widget sin adaptador muestra su motivo. */
	private static function rows() {
		$rows = array();
		foreach ( Migration::inventory() as $type => $row ) {
			$rows[] = array( 'widget' => $type, 'elementos' => $row['elements'], 'documentos' => $row['documents'], 'adaptador' => $row['map'] ? Translator::target( $type ) : 'sin adaptador: ' . Migration::reason( $type ) );
		}
		return $rows;
	}
}
