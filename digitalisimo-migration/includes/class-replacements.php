<?php
namespace Digitalisimo\Migration;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/legacy/class-retire.php';

use Digitalisimo\Elements\Legacy\Retire;

/**
 * Mapa de reemplazos de «Migrar» (regla del propietario del 2026-11-18): qué plugin o tema del sitio sustituye de verdad
 * cada plugin DIGITALÍSIMO, qué se importa antes de retirarlo y cuándo puede borrarse. Sólo lo que el repositorio
 * sustituye con evidencia (código o documentación); lo demás no está aquí y nunca se toca.
 *
 * - La familia de Elementor (Elementor, Elementor Pro, PRO Elements, Element Pack Pro, Lite y Addon, Prime Slider Pro y
 *   Lite) la reconoce y la desactiva `Retire` (una sola fuente por regla); aquí sólo se añade cuándo puede borrarse.
 * - SEO: Rank Math (importador completo RM1, `Digitalisimo_Integrations_RankMath_Import`, que lee sus metas, opciones y
 *   tabla de redirecciones aunque esté desactivado), Yoast SEO con Premium (`Digitalisimo_Integrations_Yoast_Import`,
 *   fase 1 de docs/fusion/seo-lo-mejor.md) y SEOPress con PRO (`Digitalisimo_Integrations_SEOPress_Import`, fase 2): sus
 *   importadores completos, con cola por lotes, informe y sin duplicar al repetirse. Desde la fase 2b, Yoast y SEOPress
 *   se retiran como Rank Math, con dos barreras más: lo que no tiene destino en DIGITALÍSIMO SEO y está en uso (yoast_gaps(),
 *   seopress_gaps(), antes de importar) y lo que cambiaría al retirarlos después de importar (su `retire_gaps()`: códigos
 *   de verificación, bases de URL y redirecciones que servían). Con cualquiera de los dos, se quedan activos y el informe
 *   dice por qué.
 * - Backups: UpdraftPlus y Backuply. Backups lee sus conjuntos de respaldos en sus carpetas de `wp-content`
 *   (`Digitalisimo_Backups_Updraft_Import`, `Digitalisimo_Backups_Backuply_Import`) y los importa cuando se pide; Migrar
 *   nunca toca esas carpetas. La desinstalación de UpdraftPlus 1.26 sólo borra opciones (y sólo si su ajuste
 *   «borrar al desinstalar» está encendido); la de Backuply no está en las copias de referencia y no se borra nunca.
 * - Tema: Hello Elementor → `digitalisimo-theme`, que reproduce a Hello (paridad) y traslada sus ajustes.
 *
 * Reglas de borrado (`delete`), además de las barreras generales de Full::cleanup() (respaldo verificado, ninguna etapa
 * fallida, portada verificada, plugin desactivado en todas partes y su reemplazo activo):
 * - `content`: cuando la conversión de contenido terminó sin nada que lo necesite (informe de la tarea de Migrar).
 * - `import`: cuando su importador terminó en esta tarea, el plugin estaba activo al empezar la pasada y su <head> se
 *   comparó sin él, con eco, en esa misma pasada (uno desactivado al empezar nunca se borra), y (SEOPress) si su
 *   desinstalación no borra sus datos: con `SEOPRESS_UNINSTALL` se queda desactivado, sin borrar.
 * - `kept_data`: sólo si su desinstalación conserva lo que Backups necesita para seguir viendo sus respaldos.
 * - `never`: se desactiva y se queda instalado.
 * - `theme`: con el tema propio activo y verificado, si ningún sitio ni tema hijo lo usa.
 */
final class Replacements {
	/** Plugins DIGITALÍSIMO que Migrar puede instalar: slug del índice de la Release => archivo y nombre (los de su ZIP). */
	const OWN = array(
		'digitalisimo-backups'  => array( 'file' => 'digitalisimo-backups/digitalisimo-backups.php', 'label' => 'DIGITALÍSIMO Backups' ),
		'digitalisimo-elements' => array( 'file' => 'digitalisimo-elements/pro-elements.php', 'label' => 'DIGITALÍSIMO Elements' ),
		'digitalisimo-seo'      => array( 'file' => 'digitalisimo-seo/digitalisimo-integrations.php', 'label' => 'DIGITALÍSIMO SEO' ),
		// Dueño de «Código PHP»: lo instala, activa o actualiza la etapa del tema cuando el functions.php de un hijo de Hello
		// tiene PHP que pasar al tema propio (no reemplaza a ningún plugin, así que no está en ORDER).
		'digitalisimo-tools'    => array( 'file' => 'digitalisimo-tools/digitalisimo-tools.php', 'label' => 'DIGITALÍSIMO Tools' ),
	);
	/** WordPress mínimo de cada paquete (su «Requires at least»): Migrar no empieza por debajo del de lo que instalará. */
	const REQUIRES_WP = array( 'digitalisimo-backups' => '6.0', 'digitalisimo-elements' => '6.8', 'digitalisimo-seo' => '6.0', 'digitalisimo-tools' => '6.0', 'digitalisimo-theme' => '6.8' );
	/** Orden de instalación y activación: Backups (el respaldo va primero) y Elements antes que lo demás. */
	const ORDER = array( 'digitalisimo-backups', 'digitalisimo-elements', 'digitalisimo-seo' );
	/** Tema propio y el que reemplaza. */
	const THEME      = 'digitalisimo-theme';
	const THEME_URI  = 'https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-theme';
	const HELLO      = 'hello-elementor';
	/** Tema Porto (sus widgets, cabecera, pie, tienda y kit los convierte Legacy\Porto en la tarea de contenido). */
	const PORTO      = 'porto';

	/** Grupos de `Retire` (familia de Elementor) => fila del mapa. */
	const ELEMENTS_GROUPS = array(
		'element-pack' => array( 'key' => 'element-pack', 'label' => 'Element Pack', 'import' => 'Su contenido, plantillas, fuentes, iconos y ajustes pasan al formato propio (con copia de cada documento).' ),
		'pro'          => array( 'key' => 'elementor-pro', 'label' => 'Elementor Pro / PRO Elements', 'import' => 'Sus widgets pasan a los propios cuando tienen equivalente; sus funciones avanzadas ya vienen en DIGITALÍSIMO Elements.' ),
		'core'         => array( 'key' => 'elementor', 'label' => 'Elementor', 'import' => 'Nada: DIGITALÍSIMO Elements trae el mismo núcleo y lee el mismo contenido.' ),
		'prime-slider' => array( 'key' => 'prime-slider', 'label' => 'Prime Slider', 'import' => 'Sus sliders pasan a los widgets propios (con copia de cada documento).' ),
	);

	/**
	 * Resto del mapa: clave => archivo principal (basename), «Plugin Name» y carpeta, qué lo reemplaza, qué se importa y
	 * cuándo puede borrarse. `group`: se desactivan y se borran juntos. `blocks`: su presencia deja ese grupo como está.
	 * Sin `by`, no hay reemplazo con importador: sólo se informa.
	 */
	const ROWS = array(
		'rank-math'     => array( 'file' => 'rank-math.php', 'folder' => 'seo-by-rank-math', 'name' => '/^Rank Math/i', 'label' => 'Rank Math SEO', 'by' => 'digitalisimo-seo', 'import' => 'seo_rankmath', 'delete' => 'import', 'group' => 'rank-math', 'imports' => 'Metas de cada contenido y término, ajustes, redirecciones y bases de URL (importador de Rank Math de DIGITALÍSIMO SEO; lo que no tiene equivalente queda en su informe).' ),
		'rank-math-pro' => array( 'file' => 'rank-math-pro.php', 'folder' => 'seo-by-rank-math-pro', 'name' => '/^Rank Math/i', 'label' => 'Rank Math SEO PRO', 'by' => 'digitalisimo-seo', 'import' => 'seo_rankmath', 'delete' => 'import', 'group' => 'rank-math', 'imports' => 'Lo mismo que Rank Math (PRO guarda sus datos en las mismas metas y opciones).' ),
		'yoast'         => array( 'file' => 'wp-seo.php', 'folder' => 'wordpress-seo', 'name' => '/^Yoast SEO$/i', 'label' => 'Yoast SEO', 'by' => 'digitalisimo-seo', 'import' => 'seo_yoast', 'delete' => 'import', 'group' => 'yoast', 'imports' => 'Todo lo de cada contenido y término (títulos con sus variables, descripción, keywords, canonical, robots, Open Graph, migas, categoría principal y schema), sus ajustes y plantillas, la verificación de buscadores y las redirecciones de Premium (importador de Yoast de DIGITALÍSIMO SEO; lo que no tiene destino queda en el informe).' ),
		'yoast-premium' => array( 'file' => 'wp-seo-premium.php', 'folder' => 'wordpress-seo-premium', 'name' => '/^Yoast SEO Premium/i', 'label' => 'Yoast SEO Premium', 'by' => 'digitalisimo-seo', 'import' => 'seo_yoast', 'delete' => 'import', 'group' => 'yoast', 'imports' => 'Lo mismo que Yoast SEO, con sus redirecciones y keywords adicionales.' ),
		'aioseo'        => array( 'file' => 'all_in_one_seo_pack.php', 'folder' => 'all-in-one-seo-pack', 'name' => '/^All in One SEO/i', 'label' => 'All in One SEO', 'by' => '', 'group' => 'aioseo', 'reason' => 'DIGITALÍSIMO SEO no tiene importador de All in One SEO: se queda, y DIGITALÍSIMO SEO no publica señales mientras esté activo.' ),
		'seopress'      => array( 'file' => 'seopress.php', 'folder' => 'wp-seopress', 'name' => '/^SEOPress$/i', 'label' => 'SEOPress', 'by' => 'digitalisimo-seo', 'import' => 'seo_seopress', 'delete' => 'import', 'group' => 'seopress', 'imports' => 'Todo lo de cada contenido y término (títulos con sus variables, descripción, keywords, canonical, robots, social, migas, categoría principal y su redirección propia), sus ajustes y plantillas, la verificación de buscadores y las redirecciones de PRO (importador de SEOPress de DIGITALÍSIMO SEO; lo que no tiene destino queda en el informe).' ),
		'seopress-pro'  => array( 'file' => 'seopress-pro.php', 'folder' => 'wp-seopress-pro', 'name' => '/^SEOPress PRO/i', 'label' => 'SEOPress PRO', 'by' => 'digitalisimo-seo', 'import' => 'seo_seopress', 'delete' => 'import', 'group' => 'seopress', 'imports' => 'Lo mismo que SEOPress, con sus redirecciones y sus migas.' ),
		'seo-framework' => array( 'file' => 'autodescription.php', 'folder' => 'autodescription', 'name' => '/^The SEO Framework/i', 'label' => 'The SEO Framework', 'by' => '', 'group' => 'seo-framework', 'reason' => 'DIGITALÍSIMO SEO no tiene importador de The SEO Framework: se queda, y DIGITALÍSIMO SEO no publica señales mientras esté activo.' ),
		'updraftplus'   => array( 'file' => 'updraftplus.php', 'folder' => 'updraftplus', 'name' => '/^UpdraftPlus/i', 'label' => 'UpdraftPlus', 'by' => 'digitalisimo-backups', 'import' => 'backups_sets', 'delete' => 'kept_data', 'group' => 'updraftplus', 'imports' => 'Sus respaldos se quedan en su carpeta y DIGITALÍSIMO Backups los muestra para importarlos o restaurarlos; sus respaldos programados los hace desde ahora DIGITALÍSIMO Backups.' ),
		'backuply'      => array( 'file' => 'backuply.php', 'folder' => 'backuply', 'name' => '/^Backuply/i', 'label' => 'Backuply', 'by' => 'digitalisimo-backups', 'import' => 'backups_sets', 'delete' => 'never', 'group' => 'backuply', 'imports' => 'Sus respaldos se quedan en wp-content/backuply y DIGITALÍSIMO Backups los muestra para importarlos o restaurarlos.' ),
	);

	/** Texto de cada regla de borrado para el análisis y el informe. */
	const DELETE_TEXT = array(
		'content'   => 'Se borra al final si todo salió bien y ningún contenido lo necesita.',
		'import'    => 'Se borra al final si todo salió bien y su importación terminó.',
		'kept_data' => 'Se borra al final si todo salió bien y su desinstalación conserva sus respaldos; si no, se queda desactivado.',
		'never'     => 'Se desactiva y se queda instalado: su desinstalación no está verificada y podría borrar sus respaldos.',
		'theme'     => 'Se borra al final si el tema propio quedó activo, la portada responde igual y ningún sitio lo usa.',
	);

	/** Etiqueta de un plugin DIGITALÍSIMO o del tema propio. */
	public static function own_label( $slug ) {
		if ( self::THEME === $slug ) {
			return 'Tema DIGITALÍSIMO';
		}
		return self::OWN[ $slug ]['label'] ?? (string) $slug;
	}

	/** Archivo de un plugin DIGITALÍSIMO del mapa. */
	public static function own_file( $slug ) {
		return self::OWN[ $slug ]['file'] ?? '';
	}

	/** ¿Casa un plugin instalado (archivo y cabecera) con una fila de ROWS? Por archivo principal, nombre y carpeta. */
	public static function matches( array $rule, $file, array $data ) {
		$file   = (string) $file;
		$folder = false !== strpos( $file, '/' ) ? strstr( $file, '/', true ) : '';
		if ( basename( $file ) !== $rule['file'] || ! preg_match( (string) $rule['name'], (string) ( $data['Name'] ?? '' ) ) ) {
			return false;
		}
		return '' === (string) ( $rule['folder'] ?? '' ) || 0 === strpos( (string) $folder, (string) $rule['folder'] );
	}

	/**
	 * Filas del mapa presentes en esta instalación, con sus archivos. Pura respecto de sus argumentos: `$plugins` es lo de
	 * get_plugins(), `$elements` lo de Retire::installed() (archivo => datos con `group` y `label`).
	 *
	 * @return array<string,array> clave => fila.
	 */
	public static function rows( array $plugins, array $elements ) {
		$rows = array();
		foreach ( $elements as $file => $info ) {
			$group = (string) ( $info['group'] ?? '' );
			if ( ! isset( self::ELEMENTS_GROUPS[ $group ] ) ) {
				continue;
			}
			$def = self::ELEMENTS_GROUPS[ $group ];
			$key = $def['key'];
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array( 'key' => $key, 'kind' => 'plugin', 'label' => $def['label'], 'files' => array(), 'by' => 'digitalisimo-elements', 'import' => 'content', 'imports' => $def['import'], 'delete' => 'content', 'group' => $group, 'reason' => '' );
			}
			$rows[ $key ]['files'][ (string) $file ] = (string) ( $info['label'] ?? $file );
		}
		// Una fila por grupo (Rank Math con su PRO): se desactivan en una escritura, PRO antes, y se borran juntos.
		foreach ( self::ROWS as $rule ) {
			$key = (string) $rule['group'];
			foreach ( $plugins as $file => $data ) {
				if ( ! self::matches( $rule, (string) $file, (array) $data ) ) {
					continue;
				}
				if ( ! isset( $rows[ $key ] ) ) {
					$rows[ $key ] = array( 'key' => $key, 'kind' => 'plugin', 'label' => $rule['label'], 'files' => array(), 'by' => (string) $rule['by'], 'import' => (string) ( $rule['import'] ?? '' ), 'imports' => (string) ( $rule['imports'] ?? '' ), 'delete' => '' === (string) $rule['by'] ? '' : (string) ( $rule['delete'] ?? 'never' ), 'group' => $key, 'reason' => (string) ( $rule['reason'] ?? '' ) );
				}
				$rows[ $key ]['files'][ (string) $file ] = $rule['label'];
				$rows[ $key ]['label']                   = implode( ' y ', array_values( array_unique( $rows[ $key ]['files'] ) ) );
			}
		}
		// Un plugin que bloquea un grupo (Yoast Premium) deja ese grupo como está, con su motivo.
		foreach ( self::ROWS as $rule ) {
			if ( isset( $rows[ $rule['group'] ] ) && ! empty( $rule['blocks'] ) && isset( $rows[ $rule['blocks'] ] ) ) {
				$rows[ $rule['blocks'] ]['by']     = '';
				$rows[ $rule['blocks'] ]['delete'] = '';
				$rows[ $rule['blocks'] ]['reason'] = (string) $rule['reason'];
			}
		}
		return $rows;
	}

	/**
	 * Plugins instalados fuera de la fila que la declaran como dependencia (`Requires Plugins`, WordPress 6.5+): con
	 * alguno, la fila no se desactiva ni se borra (el dependiente se quedaría sin ella). Pura: `$plugins` es get_plugins().
	 *
	 * @return string[] nombres de los dependientes.
	 */
	public static function dependents( array $row, array $plugins ) {
		$slugs = array();
		foreach ( array_keys( (array) $row['files'] ) as $file ) {
			$slugs[] = false !== strpos( (string) $file, '/' ) ? strstr( (string) $file, '/', true ) : basename( (string) $file, '.php' );
		}
		$out = array();
		foreach ( $plugins as $file => $data ) {
			if ( isset( $row['files'][ $file ] ) ) {
				continue;
			}
			$requires = array_filter( array_map( 'trim', explode( ',', (string) ( $data['RequiresPlugins'] ?? '' ) ) ) );
			if ( array_intersect( $slugs, $requires ) ) {
				$out[] = (string) ( $data['Name'] ?? $file );
			}
		}
		return $out;
	}

	/** Filas de plugins SEO (con o sin importador): uno activo hace viejos los datos de los demás desactivados. */
	const SEO_KEYS = array( 'rank-math', 'yoast', 'seopress', 'aioseo', 'seo-framework' );

	/** Grupos de SEO con barreras propias antes de importar => [función de este sitio, plugins que dependen de ellos]. */
	const SEO_GAPS = array(
		'yoast'    => array( 'yoast_gaps', '/^Yoast SEO:|^Yoast (Local|News|Video|WooCommerce) SEO/i' ),
		'seopress' => array( 'seopress_gaps', '/^SEOPress (?!PRO$)/i' ),
	);

	/**
	 * Lo que Yoast SEO publica en este sitio y DIGITALÍSIMO SEO no puede publicar igual (fase 2b): con algo de esto, retirar
	 * Yoast cambiaría lo que ve Google o los visitantes, así que se queda activo y no se importa. Sólo lo que de verdad no
	 * tiene destino: ocultar de Google un tipo de contenido, una taxonomía o un archivo de tipo entero (DIGITALÍSIMO SEO
	 * sólo tiene noindex por contenido y por término), el canonical propio de un término, sus bloques dinámicos que no son
	 * las migas en un contenido publicado y sus funciones en el PHP de un tema hijo. Su shortcode y su bloque de migas no
	 * retienen: DIGITALÍSIMO SEO los pinta con sus migas (`Digitalisimo_Integrations_Breadcrumbs::register_compat()`). Lo que se importa (títulos, plantillas,
	 * base de las categorías, verificación, redirecciones de Premium…) ya no lo retiene: lo comprueba después de importar
	 * su `retire_gaps()`. Un tipo o una taxonomía sin nada publicado no cuenta (no hay qué ocultar).
	 *
	 * @return string[]
	 */
	public static function yoast_gaps( array $files = array() ) {
		$gaps   = array();
		$titles = (array) get_option( 'wpseo_titles', array() );
		$on     = static function ( $value ) {
			return in_array( $value, array( true, 1, '1', 'on', 'true' ), true );
		};
		foreach ( $titles as $key => $value ) {
			if ( ! $on( $value ) || ! preg_match( '/^noindex-(tax-|ptarchive-)?([a-z0-9_-]+)$/', (string) $key, $m ) ) {
				continue;
			}
			if ( 'tax-' === $m[1] ) {
				$what = self::hidden_taxonomy( $m[2] );
			} elseif ( in_array( $m[2], array( 'author-wpseo', 'author-noposts-wpseo', 'archive-wpseo', 'subpages-wpseo', 'attachment' ), true ) ) {
				continue; // Autores, fechas y adjuntos sí tienen ajuste propio (los trae el importador).
			} else {
				$what = self::hidden_type( $m[2], 'ptarchive-' === $m[1] );
			}
			if ( '' !== $what ) {
				$gaps[] = sprintf( 'Yoast oculta de Google %s y DIGITALÍSIMO SEO no tiene ese ajuste para todo el grupo', $what );
			}
		}
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			foreach ( (array) $terms as $values ) {
				if ( is_array( $values ) && '' !== trim( (string) ( $values['wpseo_canonical'] ?? '' ) ) ) {
					$gaps[] = 'categorías o etiquetas con canonical propio (los términos aún no lo tienen en DIGITALÍSIMO SEO)';
					break 2;
				}
			}
		}
		// Su shortcode y su bloque de migas ya tienen equivalente (DIGITALÍSIMO SEO los pinta con sus migas); sus otros bloques
		// dinámicos no. Las funciones de su API en un tema hijo, tampoco: no se imitan (otros plugins las usan para saber
		// si Yoast está).
		$blocks = array();
		foreach ( array( 'ai-summarize', 'estimated-reading-time', 'related-links', 'siblings', 'subpages', 'table-of-contents' ) as $block ) {
			$blocks[] = '<!-- wp:yoast-seo/' . $block;
		}
		// Sus bloques de preguntas frecuentes y de pasos se ven igual, pero su schema (FAQPage, HowTo) lo publica Yoast.
		$blocks[] = '<!-- wp:yoast/faq-block';
		$blocks[] = '<!-- wp:yoast/how-to-block';
		return array_merge( $gaps, self::used_in_site( $blocks, array( 'yoast_breadcrumb(' ), 'bloques o funciones de Yoast' ) );
	}

	/**
	 * Lo mismo para SEOPress (fase 2b): ocultar de Google todo el sitio, un tipo de contenido, un archivo o una taxonomía
	 * enteros, el canonical propio de un término, su robots.txt propio de PRO y sus shortcodes o bloques en un contenido
	 * publicado o en el PHP de un tema hijo.
	 *
	 * @return string[]
	 */
	public static function seopress_gaps( array $files = array() ) {
		global $wpdb;
		$gaps   = array();
		$titles = (array) get_option( 'seopress_titles_option_name', array() );
		$yes    = static function ( $value ) {
			return is_scalar( $value ) && in_array( strtolower( trim( (string) $value ) ), array( 'yes', '1', 'on', 'true' ), true );
		};
		if ( $yes( $titles['seopress_titles_noindex'] ?? '' ) ) {
			$gaps[] = 'SEOPress oculta de Google todo el sitio';
		}
		foreach ( array( 'seopress_titles_single_titles' => false, 'seopress_titles_archive_titles' => true ) as $option => $archive ) {
			foreach ( (array) ( $titles[ $option ] ?? array() ) as $type => $row ) {
				$what = is_array( $row ) && $yes( $row['noindex'] ?? '' ) && 'attachment' !== $type ? self::hidden_type( (string) $type, $archive ) : '';
				if ( '' !== $what ) {
					$gaps[] = sprintf( 'SEOPress oculta de Google %s y DIGITALÍSIMO SEO no tiene ese ajuste para todo el grupo', $what );
				}
			}
		}
		foreach ( (array) ( $titles['seopress_titles_tax_titles'] ?? array() ) as $tax => $row ) {
			$what = is_array( $row ) && $yes( $row['noindex'] ?? '' ) ? self::hidden_taxonomy( (string) $tax ) : '';
			if ( '' !== $what ) {
				$gaps[] = sprintf( 'SEOPress oculta de Google %s y DIGITALÍSIMO SEO no tiene ese ajuste para todo el grupo', $what );
			}
		}
		if ( isset( $wpdb->termmeta ) && $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 1", '_seopress_robots_canonical' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$gaps[] = 'categorías o etiquetas con canonical propio (los términos aún no lo tienen en DIGITALÍSIMO SEO)';
		}
		$pro = (array) get_option( 'seopress_pro_option_name', array() );
		// PRO en la carpeta que tenga en este sitio (la fila del mapa la reconoce también en otra carpeta).
		// Con dos copias de PRO, la activa (revisión crítica 2).
		$pro_file = 'wp-seopress-pro/seopress-pro.php';
		foreach ( $files as $file ) {
			if ( 'seopress-pro.php' === basename( (string) $file ) && ( self::is_active( (string) $file ) || ! self::is_active( $pro_file ) ) ) {
				$pro_file = (string) $file;
			}
		}
		if ( $yes( $pro['seopress_robots_enable'] ?? '' ) && '' !== trim( (string) ( $pro['seopress_robots_file'] ?? '' ) ) && self::is_active( $pro_file ) ) {
			$gaps[] = 'su robots.txt propio de SEOPress PRO (pásalo a SEO → Robots)';
		}
		// Su analítica (revisión crítica B3): el GA4 se importa a la medición propia; Matomo, Clarity, Google Ads y el código
		// propio de head, body o footer no tienen destino.
		$toggles = (array) get_option( 'seopress_toggle', array() );
		$ga      = (array) get_option( 'seopress_google_analytics_option_name', array() );
		if ( '1' === (string) ( $toggles['toggle-google-analytics'] ?? '' ) ) {
			$lost = array();
			if ( $yes( $ga['seopress_google_analytics_matomo_enable'] ?? '' ) ) {
				$lost[] = 'Matomo';
			}
			if ( $yes( $ga['seopress_google_analytics_clarity_enable'] ?? '' ) ) {
				$lost[] = 'Microsoft Clarity';
			}
			if ( '' !== trim( (string) ( $ga['seopress_google_analytics_ads'] ?? '' ) ) ) {
				$lost[] = 'Google Ads';
			}
			// Su Google Analytics sólo se importa en el caso simple (revisión crítica 2, A1): GA4 «G-…» sin consentimiento,
			// sin roles excluidos, sin eventos de tienda o de seguimiento, sin dimensiones y sin dominios enlazados. Las
			// mismas reglas que Digitalisimo_Integrations_SEOPress_Import::analytics_issues() (que aquí puede no estar).
			$ga4 = strtoupper( trim( (string) ( $ga['seopress_google_analytics_ga4'] ?? '' ) ) );
			if ( '1' === (string) ( $ga['seopress_google_analytics_enable'] ?? '' ) && '' !== $ga4 ) {
				$set = static function ( $key ) use ( $ga ) {
					$v = $ga[ 'seopress_google_analytics_' . $key ] ?? '';
					return is_array( $v ) ? (bool) array_filter( $v ) : ( '' !== trim( (string) $v ) && '0' !== trim( (string) $v ) );
				};
				$issues = array();
				if ( $set( 'disable' ) || $set( 'half_disable' ) ) {
					$issues[] = 'consentimiento de cookies';
				}
				if ( $set( 'roles' ) ) {
					$issues[] = 'roles excluidos';
				}
				foreach ( array( 'purchases', 'add_to_cart', 'remove_from_cart', 'begin_checkout', 'view_product', 'view_item_list', 'select_item', 'not_found_tracking', 'download_tracking_enable', 'link_tracking_enable', 'affiliate_tracking_enable', 'phone_tracking' ) as $key ) {
					if ( $set( $key ) ) {
						$issues[] = 'eventos de tienda o de seguimiento';
						break;
					}
				}
				foreach ( array( 'cd_author', 'cd_category', 'cd_tag', 'cd_post_type', 'cd_logged_in_user' ) as $key ) {
					$v = $ga[ 'seopress_google_analytics_' . $key ] ?? '';
					if ( is_scalar( $v ) && '' !== trim( (string) $v ) && 'none' !== trim( (string) $v ) ) {
						$issues[] = 'dimensiones personalizadas';
						break;
					}
				}
				if ( $set( 'linker_domains' ) ) {
					$issues[] = 'dominios enlazados';
				}
				if ( ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $ga4 ) ) {
					$issues[] = 'un ID que no es G-';
				}
				if ( $issues ) {
					$lost[] = 'Google Analytics con ' . implode( ', ', $issues );
				}
			}
			foreach ( array( 'seopress_google_analytics_other_tracking', 'seopress_google_analytics_other_tracking_body', 'seopress_google_analytics_other_tracking_footer' ) as $key ) {
				if ( '' !== trim( (string) ( $ga[ $key ] ?? '' ) ) ) {
					$lost[] = 'código propio en head, body o footer';
					break;
				}
			}
			if ( $lost ) {
				$gaps[] = sprintf( 'SEOPress publica %s y DIGITALÍSIMO SEO no lo tiene', implode( ', ', $lost ) );
			}
		}
		// Como en Yoast: sus migas tienen equivalente; su mapa en HTML, su «fuente preferida» y sus otros bloques, no.
		$needles = array( '[seopress_html_sitemap', '[seopress_preferred_source' );
		foreach ( array( 'faq-block', 'how-to', 'local-business', 'preferred-source', 'sitemap', 'table-of-contents' ) as $block ) {
			$needles[] = '<!-- wp:wpseopress/' . $block;
		}
		return array_merge( $gaps, self::used_in_site( $needles, array( 'seopress_display_breadcrumbs(' ), 'shortcodes, bloques o funciones de SEOPress' ) );
	}

	/**
	 * «los contenidos de tipo X» si ese tipo (o su archivo) es público y tiene algo publicado; '' si no hay qué ocultar. Por
	 * SQL: en una red, con el sitio conmutado, los tipos registrados son los del sitio principal.
	 */
	private static function hidden_type( $type, $archive ) {
		global $wpdb;
		$object = function_exists( 'get_post_type_object' ) ? get_post_type_object( $type ) : null;
		if ( $object && ( empty( $object->public ) || ( $archive && empty( $object->has_archive ) ) ) ) {
			return '';
		}
		if ( ! isset( $wpdb->posts ) || ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' LIMIT 1", $type ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return '';
		}
		return sprintf( $archive ? 'el archivo de «%s»' : 'los contenidos de tipo «%s»', $type );
	}

	/** «las páginas de la taxonomía X» si es pública y tiene algún término en uso; '' si no. */
	private static function hidden_taxonomy( $taxonomy ) {
		global $wpdb;
		$object = function_exists( 'get_taxonomy' ) ? get_taxonomy( $taxonomy ) : null;
		if ( $object && empty( $object->public ) ) {
			return '';
		}
		if ( ! isset( $wpdb->term_taxonomy ) || ! $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND count > 0 LIMIT 1", $taxonomy ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return '';
		}
		return sprintf( 'las páginas de la taxonomía «%s»', $taxonomy );
	}

	/**
	 * Un shortcode o un bloque dinámico del plugin SEO en un contenido publicado (o en el contenido de Elementor), o una de
	 * sus funciones en el PHP del tema hijo activo: sin el plugin, ese contenido mostraría el shortcode tal cual o nada.
	 * El tema padre no se lee: los temas comerciales llaman a esas funciones sólo si existen y si se eligió en sus ajustes.
	 *
	 * @return string[]
	 */
	private static function used_in_site( array $needles, array $functions, $what ) {
		global $wpdb;
		$gaps = array();
		if ( isset( $wpdb->posts, $wpdb->postmeta ) ) {
			$content = array();
			$meta    = array();
			foreach ( $needles as $needle ) {
				$content[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
				$meta[]    = $wpdb->prepare( 'meta_value LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
			}
			$found = $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future') AND post_type <> 'revision' AND ( " . implode( ' OR ', $content ) . ' ) LIMIT 1' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- partes preparadas arriba.
				|| $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND ( ", '_elementor_data' ) . implode( ' OR ', $meta ) . ' ) LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $found ) {
				$gaps[] = sprintf( 'contenidos que usan %s (sin él se verían rotos o perderían su schema)', $what );
			}
		}
		if ( isset( $wpdb->options ) ) {
			// Los widgets (de texto, HTML o bloques) también pueden llevarlos.
			$widget = array();
			foreach ( $needles as $needle ) {
				$widget[] = $wpdb->prepare( 'option_value LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s AND ( ", $wpdb->esc_like( 'widget_' ) . '%' ) . implode( ' OR ', $widget ) . ' ) LIMIT 1' ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$gaps[] = sprintf( 'widgets que usan %s', $what );
			}
		}
		$template   = function_exists( 'get_template' ) ? (string) get_template() : '';
		$stylesheet = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
		if ( '' !== $stylesheet && $stylesheet !== $template && function_exists( 'get_theme_root' ) ) {
			foreach ( self::php_files( trailingslashit( get_theme_root( $stylesheet ) ) . $stylesheet ) as $file ) {
				$code = (string) @file_get_contents( $file, false, null, 0, 1048576 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				foreach ( $functions as $function ) {
					if ( false !== stripos( $code, $function ) ) {
						$gaps[] = sprintf( 'el tema hijo «%s» pinta %s', $stylesheet, $what );
						break 2;
					}
				}
			}
		}
		return $gaps;
	}

	/** Archivos PHP de una carpeta (hasta 300, sin seguir enlaces). */
	private static function php_files( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$out = array();
		try {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
					$out[] = $file->getPathname();
					if ( count( $out ) >= 300 ) {
						break;
					}
				}
			}
		} catch ( \Exception $e ) {
			return $out;
		}
		return $out;
	}

	/**
	 * Estado de UpdraftPlus que decide si puede borrarse: destino remoto, conjuntos de su historial y programación.
	 *
	 * @return array{remote:bool, history:int, interval:string}
	 */
	public static function updraft_state() {
		$get     = static function ( $key, $default ) {
			return is_multisite() ? get_site_option( $key, $default ) : get_option( $key, $default );
		};
		$service = $get( 'updraft_service', '' );
		$remote  = array_diff( array_filter( array_map( 'strval', (array) $service ) ), array( 'none', '' ) );
		$history = $get( 'updraft_backup_history', array() );
		$interval = (string) $get( 'updraft_interval', 'manual' );
		return array( 'remote' => (bool) $remote, 'history' => is_array( $history ) ? count( $history ) : 0, 'interval' => '' === $interval ? 'manual' : $interval );
	}

	/** Plugins DIGITALÍSIMO que hacen falta para las filas con reemplazo (y Backups siempre: el respaldo va primero). */
	public static function needs( array $rows, $theme_row = false ) {
		$needs = array( 'digitalisimo-backups' => true );
		foreach ( $rows as $row ) {
			if ( '' !== (string) $row['by'] && isset( self::OWN[ $row['by'] ] ) ) {
				$needs[ $row['by'] ] = true;
			}
		}
		if ( $theme_row ) {
			// El paso desde Hello (o desde Porto) convierte su cabecera y su pie en plantillas del Theme Builder de Elements.
			$needs['digitalisimo-elements'] = true;
		}
		return array_values( array_filter( self::ORDER, static function ( $slug ) use ( $needs ) {
			return isset( $needs[ $slug ] );
		} ) );
	}

	/** Plan de este sitio (o de la red con $network): filas, lo que hay que instalar y el tema. Sólo lee. */
	public static function plan( $network = false ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = (array) get_plugins();
		$rows    = self::rows( $plugins, Retire::installed() );
		foreach ( $rows as $key => $row ) {
			$rows[ $key ]['active'] = self::active_files( array_keys( $row['files'] ), $network );
			// Un plugin de terceros que depende de esta fila impide borrarla y, salvo en la familia de Elementor (cuyos
			// complementos siguen funcionando con el núcleo incluido en Elements), también desactivarla.
			$dependents                  = '' !== (string) $row['by'] ? self::dependents( $row, $plugins ) : array();
			$rows[ $key ]['dependents'] = $dependents;
			if ( $dependents && 'content' !== $row['import'] ) {
				$rows[ $key ]['by']     = '';
				$rows[ $key ]['delete'] = '';
				$rows[ $key ]['reason'] = sprintf( 'Lo necesita %s («Requires Plugins»): se queda como está.', implode( ', ', $dependents ) );
			}
		}
		// Yoast y SEOPress con algo en uso que DIGITALÍSIMO SEO no puede publicar igual (o un complemento suyo activo que
		// depende de ellos) se quedan activos y no se importan, en cada sitio de la red donde estén activos: donde no lo
		// están no publican nada, así que nada los retiene.
		foreach ( self::SEO_GAPS as $key => $check ) {
			if ( ! isset( $rows[ $key ] ) || '' === (string) $rows[ $key ]['by'] ) {
				continue;
			}
			$gaps   = array();
			$addons = array();
			foreach ( $plugins as $file => $data ) {
				if ( ! isset( $rows[ $key ]['files'][ $file ] ) && preg_match( $check[1], (string) ( $data['Name'] ?? '' ) ) && self::active_files( array( (string) $file ), $network ) ) {
					$addons[] = (string) $data['Name'];
				}
			}
			if ( $addons ) {
				$gaps[] = sprintf( '%s, activo, lo necesita', implode( ', ', $addons ) );
			}
			foreach ( $network && is_multisite() ? Retire::sites() : array( (int) get_current_blog_id() ) as $site_id ) {
				$switch = is_multisite() && (int) $site_id !== (int) get_current_blog_id();
				if ( $switch ) {
					switch_to_blog( (int) $site_id );
				}
				try {
					$here = array_filter( array_keys( $rows[ $key ]['files'] ), array( __CLASS__, 'is_active' ) );
					$gaps = array_merge( $gaps, $here ? (array) call_user_func( array( __CLASS__, $check[0] ), array_keys( $rows[ $key ]['files'] ) ) : array() );
				} finally {
					if ( $switch ) {
						restore_current_blog();
					}
				}
			}
			if ( $gaps ) {
				$rows[ $key ]['by']     = '';
				$rows[ $key ]['delete'] = '';
				$rows[ $key ]['reason'] = sprintf( '%s tiene en uso lo que DIGITALÍSIMO SEO no puede publicar igual (%s): se queda activo, sin importar, para no cambiar URL, metas ni lo que se ve.', $rows[ $key ]['label'], implode( '; ', array_values( array_unique( $gaps ) ) ) );
			}
		}
		// Un plugin SEO desactivado (residuo) con otro activo (revisión crítica B4): sus datos son viejos y, importados antes,
		// ganarían a los vigentes (los importadores nunca pisan lo ya escrito). No se importa ni se toca: se queda instalado.
		$live = array();
		foreach ( self::SEO_KEYS as $key ) {
			if ( isset( $rows[ $key ] ) && ! empty( $rows[ $key ]['active'] ) ) {
				$live[] = $rows[ $key ]['label'];
			}
		}
		foreach ( array( 'rank-math', 'yoast', 'seopress' ) as $key ) {
			if ( $live && isset( $rows[ $key ] ) && empty( $rows[ $key ]['active'] ) && '' !== (string) $rows[ $key ]['by'] ) {
				$rows[ $key ]['by']     = '';
				$rows[ $key ]['delete'] = '';
				$rows[ $key ]['reason'] = sprintf( '%s está desactivado y %s está activo: sus datos pueden ser viejos y pisarían a los vigentes, así que no se importan; se queda instalado, sin tocar (bórralo a mano si ya no lo usas).', $rows[ $key ]['label'], implode( ', ', $live ) );
			}
		}
		$theme = self::theme_state();
		return array(
			'rows'  => $rows,
			'needs' => self::needs( $rows, $theme['hello'] || $theme['porto'] ),
			'theme' => $theme,
		);
	}

	/** Archivos activos en este sitio o en toda la red (con $network, también activados por sitio en algún sitio). */
	public static function active_files( array $files, $network = false ) {
		$active = array();
		foreach ( $files as $file ) {
			if ( self::is_active( $file ) || ( $network && is_multisite() && Retire::active_on_any_site( $file ) ) ) {
				$active[] = $file;
			}
		}
		return $active;
	}

	/** ¿Activo en este sitio o en toda la red? */
	public static function is_active( $file ) {
		if ( in_array( $file, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $file ] );
	}

	/** ¿Instalado? */
	public static function installed( $file ) {
		return '' !== (string) $file && defined( 'WP_PLUGIN_DIR' ) && is_file( WP_PLUGIN_DIR . '/' . $file );
	}

	/** Tema del sitio en curso: plantilla, hoja, si es Hello sin hijo, si es un hijo de Hello y si ya es el propio. */
	public static function theme_state() {
		$template   = function_exists( 'get_template' ) ? (string) get_template() : '';
		$stylesheet = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
		$own        = self::is_own_theme( $stylesheet );
		return array(
			'template'   => $template,
			'stylesheet' => $stylesheet,
			'name'       => function_exists( 'wp_get_theme' ) ? (string) wp_get_theme()->get( 'Name' ) : $stylesheet,
			'own'        => $own,
			'hello'      => ! $own && self::HELLO === $template,
			// Porto o un hijo suyo: se cambia al tema propio cuando su conversión de este sitio dejó cabecera y pie.
			'porto'      => ! $own && self::PORTO === $template,
			'child'      => ! $own && in_array( $template, array( self::HELLO, self::PORTO ), true ) && $stylesheet !== $template,
		);
	}

	/** ¿Es el tema propio? Por su carpeta habitual o por su `Update URI` (una copia en otra carpeta es el mismo tema). */
	public static function is_own_theme( $stylesheet ) {
		if ( self::THEME === (string) $stylesheet ) {
			return true;
		}
		if ( '' === (string) $stylesheet || ! function_exists( 'wp_get_theme' ) ) {
			return false;
		}
		$theme = wp_get_theme( (string) $stylesheet );
		return $theme->exists() && self::THEME_URI === (string) $theme->get( 'UpdateURI' );
	}

	/**
	 * ¿Puede borrarse ya esta fila? Pura: `$facts` trae lo que la tarea comprobó. Devuelve [bool, motivo]. Las barreras
	 * generales (respaldo, etapas, portada) las comprueba antes Full::cleanup().
	 *
	 * Hechos: active (algún archivo sigue activo en algún sitio), by_active (su reemplazo está activo), imported (su
	 * importación terminó en esta tarea), content (resumen del informe de contenido: done, ep_needed, late_kept, blocked,
	 * failed, review), keeps_data (UpdraftPlus: su desinstalación conserva lo necesario), uninstall_safe (ninguna rutina
	 * de desinstalación cargaría código junto al núcleo incluido), seo_compared (plugin SEO: true si estaba activo al
	 * empezar la pasada y se comparó sin él con eco; si no, el motivo).
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function deletable( array $row, array $facts ) {
		if ( '' === (string) ( $row['by'] ?? '' ) || '' === (string) ( $row['delete'] ?? '' ) ) {
			return array( false, '' !== (string) ( $row['reason'] ?? '' ) ? (string) $row['reason'] : 'No tiene reemplazo en DIGITALÍSIMO.' );
		}
		$dependents = array_values( array_unique( array_merge( (array) ( $row['dependents'] ?? array() ), (array) ( $facts['dependents'] ?? array() ) ) ) );
		if ( $dependents ) {
			return array( false, sprintf( 'Lo necesita %s («Requires Plugins»): se queda instalado.', implode( ', ', $dependents ) ) );
		}
		if ( ! empty( $facts['active'] ) ) {
			return array( false, 'Sigue activo en algún sitio.' );
		}
		if ( empty( $facts['by_active'] ) ) {
			return array( false, sprintf( '%s no está activo.', self::own_label( $row['by'] ) ) );
		}
		switch ( $row['delete'] ) {
			case 'never':
				return array( false, self::DELETE_TEXT['never'] );
			case 'import':
				if ( empty( $facts['imported'] ) ) {
					return array( false, 'Su importación no terminó.' );
				}
				// Verificación de 1bb15c4d: un plugin SEO sólo se borra si estaba activo al empezar la pasada y su <head> se
				// comparó sin él, con eco, en esa misma pasada (Full::seo_compared()). Sin el dato, tampoco.
				if ( true !== ( $facts['seo_compared'] ?? false ) ) {
					return array( false, is_string( $facts['seo_compared'] ?? null ) && '' !== $facts['seo_compared'] ? (string) $facts['seo_compared'] : 'No consta que estuviera activo al empezar esta pasada ni que se comparara lo que ve Google sin él: Migrar sólo borra un plugin SEO así. Quedó instalado; bórralo a mano si ya no lo usas.' );
				}
				if ( ! empty( $facts['wipes'] ) ) {
					return array( false, is_string( $facts['wipes'] ) ? $facts['wipes'] : 'Su desinstalación borraría todos sus datos (SEOPRESS_UNINSTALL está activado en wp-config.php) y, en una red, los de todos los sitios: se queda desactivado, sin borrar. Sus datos ya están importados en DIGITALÍSIMO SEO; bórralo desde Plugins si ya no los necesitas.' );
				}
				if ( ! empty( $facts['partial'] ) ) {
					// Revisión crítica M1: con el plugin (o una parte, como Premium) desactivado, la importación es parcial.
					return array( false, sprintf( 'Estaba desactivado (o una parte suya, como Premium) y sus datos pueden ser viejos: se importó lo seguro y lo demás quedó inactivo o sin importar (%s). Se queda instalado, sin borrar, para que lo revises.', implode( ', ', (array) $facts['partial'] ) ) );
				}
				if ( ! empty( $facts['unverified'] ) ) {
					// Revisiones críticas 2, A6 y A8: lo que ve Google sin él no se pudo comprobar.
					return array( false, sprintf( 'No se pudo comprobar lo que ve Google sin él (%s): queda desactivado, sin borrar. Comprueba esas páginas y vuelve a pulsar Migrar.', (string) $facts['unverified'] ) );
				}
				if ( ! empty( $facts['skipped_sites'] ) ) {
					// Revisión crítica M3: sitios de la red que Migrar no toca, con datos suyos sin importar.
					return array( false, sprintf( 'En la red hay sitios archivados, marcados como spam o borrados con datos suyos que Migrar no importó (%s): se queda desactivado, sin borrar, para que puedas importarlos si vuelven.', implode( ', ', (array) $facts['skipped_sites'] ) ) );
				}
				return array( true, '' );
			case 'kept_data':
				if ( empty( $facts['imported'] ) ) {
					return array( false, 'DIGITALÍSIMO Backups no comprobó sus respaldos.' );
				}
				if ( ! empty( $facts['remote'] ) ) {
					return array( false, 'Tiene un destino remoto configurado: sus copias remotas y su programación no pasan a DIGITALÍSIMO Backups. Se queda desactivado, sin borrar, para que puedas recuperar esas copias desde él.' );
				}
				if ( (int) ( $facts['unseen'] ?? 0 ) > 0 ) {
					return array( false, sprintf( 'Su historial tiene %d respaldos que DIGITALÍSIMO Backups no ve en su carpeta. Se queda desactivado, sin borrar.', (int) $facts['unseen'] ) );
				}
				return empty( $facts['keeps_data'] ) ? array( false, 'Su ajuste «borrar los datos al desinstalar» está encendido y su carpeta de respaldos no es la habitual: al borrarlo, DIGITALÍSIMO Backups dejaría de encontrar sus respaldos. Se queda desactivado.' ) : array( true, '' );
			case 'content':
				$content = (array) ( $facts['content'] ?? array() );
				if ( empty( $content['done'] ) ) {
					return array( false, 'La conversión del contenido no terminó.' );
				}
				if ( empty( $facts['uninstall_safe'] ) ) {
					return array( false, 'Su rutina de desinstalación cargaría su código junto al núcleo incluido en DIGITALÍSIMO Elements.' );
				}
				if ( 'element-pack' === $row['group'] && ( ! empty( $content['ep_needed'] ) || ! empty( $content['blocked'] ) || ! empty( $content['failed'] ) || ! empty( $content['review'] ) ) ) {
					return array( false, 'Queda contenido de Element Pack por convertir o por revisar (el informe dice cuál): Element Pack sigue haciendo falta.' );
				}
				if ( 'prime-slider' === $row['group'] && ( ! empty( $content['late_kept'] ) || ! empty( $content['failed'] ) ) ) {
					return array( false, 'Quedan widgets de Prime Slider sin convertir (el informe dice cuáles).' );
				}
				if ( 'core' === $row['group'] && empty( $facts['core_ready'] ) ) {
					return array( false, 'El núcleo incluido en DIGITALÍSIMO Elements no está disponible en esta instalación.' );
				}
				return array( true, '' );
			case 'theme':
				return empty( $facts['theme_ok'] ) ? array( false, (string) ( $facts['theme_reason'] ?? 'El tema propio no quedó activo.' ) ) : array( true, '' );
		}
		return array( false, 'Regla de borrado desconocida.' );
	}
}
