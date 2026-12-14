<?php
/**
 * Un documento del constructor nunca se pinta dentro de sí mismo (`Front\Render_Guard`). Sin WordPress: un
 * `get_builder_content()` de mentira que sigue paso a paso al del núcleo (`elementor/includes/frontend.php`: el filtro
 * `elementor/frontend/builder_content_data`, la acción `elementor/frontend/before_get_builder_content`, la salida si no
 * hay datos, `ob_start()`, el pintado, `ob_get_clean()`, `elementor/frontend/the_content` y la acción
 * `elementor/frontend/get_builder_content`), con un tope de profundidad que, si se alcanza, marca que la recursión no
 * se cortó (con el código anterior, en un sitio real, se agota la memoria).
 *   R1  una plantilla que se incluye a sí misma (Plantilla de PRO, código corto): se pinta una vez;
 *   R2  un ciclo de dos plantillas: cada una una vez;
 *   R3  un Elemento de bucle con una Cuadrícula que usa ese mismo Elemento: se anida mientras cambie la entrada y nunca
 *       con una entrada que ya se está pintando más arriba; con entradas siempre nuevas, lo cortan los topes;
 *   R4  la misma plantilla varias veces seguidas (cabecera, elementos de un bucle): no se corta;
 *   R5  una excepción a media plantilla, atrapada más arriba: la anotación se descarta y la plantilla se pinta luego;
 *   R6  el filtro llamado fuera de `get_builder_content()` (componentes, `get_template_data()`) no anota nada;
 *   R7  un documento sin elementos (el núcleo sale antes del búfer) no se anota: el mismo documento, ya con elementos,
 *       se pinta más abajo;
 *   R8  el módulo del front arranca la guarda (BOOT) y la autocarga encuentra su archivo;
 *   R9  `Template_Styles` (estilos de las plantillas incluidas, `elementor/post/render`) recorre cada entrada una vez
 *       por petición: una plantilla que se incluye a sí misma, o un ciclo, ya no lo dispara sin fin (con el código
 *       anterior se agota la memoria aunque el contenido no se pinte);
 *   R10 un widget que abre un `ob_start()` y no lo cierra no deja la guarda pegada: la Cuadrícula de bucle pinta todas
 *       sus tarjetas;
 *   R11 una excepción atrapada sin cerrar los búferes (arriba de todo o dentro de otra plantilla) tampoco: el mismo
 *       documento se vuelve a pintar;
 *   R12 un árbol (Elemento de bucle con una Cuadrícula de hijos que usa el mismo Elemento) pinta todos sus niveles;
 *   R13 un extracto cortado no deja contado el extracto en quien mira los datos al final del filtro (`Pro_Gate`);
 *   R14 si la pila no muestra ningún `get_builder_content()`, no se descarta nada: la guarda sigue cortando;
 *   R15 en el núcleo (`elementor/includes/frontend.php`), el filtro y las dos acciones están dentro de
 *       `get_builder_content()`, en el orden que la guarda supone (una sincronización del núcleo no la rompe en silencio);
 *   R16 `MAX_NESTED` cuenta por documento raíz, no por proceso: un árbol de 15 × 15 se pinta entero, también en la
 *       octava pasada del mismo proceso; el primer corte de la petición deja una sola línea en el registro.
 */
namespace ElementorPro {
	class Plugin {
		public static function elementor() {
			return (object) array( 'logger' => new class() {
				public function get_logger() {
					return new class() {
						public function error( $message ) { $GLOBALS['rg_ts_errors'][] = $message; }
					};
				}
			} );
		}
	}
}
namespace Elementor\Modules\AtomicWidgets\Styles\CacheValidity {
	class Cache_Validity {
		public function is_valid( $keys ) { return false; }
		public function get_meta( $keys ) { return null; }
		public function validate( $keys, $value = null ) {}
		public function invalidate( $keys ) {}
	}
}
namespace Elementor\Modules\AtomicWidgets\Utils {
	class Utils {
		public static function traverse_post_elements( $post_id, $callback ) {
			foreach ( $GLOBALS['rg_ts_docs'][ (int) $post_id ] ?? array() as $element ) {
				$callback( $element );
			}
		}
	}
}
namespace ElementorPro\Modules\Library\Classes {
	class Template_Shortcode_Utils {
		const RENDER_ACTION = 'elementor-pro/library/template-shortcode/render';
		const SHORTCODE     = 'elementor-template';
		public static function extract_template_ids_from_settings( array $settings ) { return array(); }
	}
}
namespace {
	require_once __DIR__ . '/fixtures/php74.php';
	define( 'ABSPATH', __DIR__ . '/' );
	set_error_handler(
		static function ( $severity, $message, $file, $line ) {
			throw new ErrorException( $message . ' en ' . basename( $file ) . ':' . $line, 0, $severity, $file, $line );
		}
	);

	$GLOBALS['rg_hooks'] = array();
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['rg_hooks'][ $hook ][ $priority ][] = array( $callback, $args ); return true; }
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) { return add_filter( $hook, $callback, $priority, $args ); }
	function apply_filters( $hook, $value, ...$rest ) {
		$all = $GLOBALS['rg_hooks'][ $hook ] ?? array();
		ksort( $all );
		foreach ( $all as $callbacks ) {
			foreach ( $callbacks as $c ) {
				$value = call_user_func_array( $c[0], array_slice( array_merge( array( $value ), $rest ), 0, $c[1] ) );
			}
		}
		return $value;
	}
	function do_action( $hook, ...$args ) {
		$all = $GLOBALS['rg_hooks'][ $hook ] ?? array();
		ksort( $all );
		foreach ( $all as $callbacks ) {
			foreach ( $callbacks as $c ) {
				call_user_func_array( $c[0], array_slice( $args, 0, $c[1] ) );
			}
		}
	}

	class RG_Document {
		public $id;
		public function __construct( $id ) { $this->id = $id; }
		public function get_main_id() { return $this->id; }
	}

	/**
	 * Documentos de mentira: id → lista de piezas (o una función que la da, para datos que cambian según el momento).
	 * Una pieza es texto, `array( 'doc', id )` (otra plantilla, como la Plantilla de PRO o el código corto),
	 * `array( 'loop', id, entradas )` (Cuadrícula de bucle: el Elemento `id` por cada entrada, con ella en curso),
	 * `array( 'tree', id )` (Cuadrícula de los hijos de la entrada en curso, `rg_children`), `array( 'fresh', id, n )`
	 * (Cuadrícula de `n` entradas siempre nuevas: no termina sola), `array( 'leak' )` (widget que abre un búfer y no lo
	 * cierra), `array( 'try', id )` (pinta `id` y atrapa su excepción sin cerrar búferes) o `array( 'throw' )`.
	 */
	$GLOBALS['rg_docs']      = array();
	$GLOBALS['rg_depth']     = 0;
	$GLOBALS['rg_runaway']   = false;
	$GLOBALS['rg_max_depth'] = 0;
	$GLOBALS['rg_post']      = 1;
	$GLOBALS['rg_children']  = array();
	$GLOBALS['rg_excerpt']   = false;
	$GLOBALS['rg_renders']   = array();
	function get_the_ID() { return $GLOBALS['rg_post']; }

	/** Cada pieza de una Cuadrícula: el Elemento `$id` con la entrada `$post` en curso, como `the_post()`. */
	function rg_item( $id, $post ) {
		$was                = $GLOBALS['rg_post'];
		$GLOBALS['rg_post'] = $post;
		$out                = '{' . rg_get_builder_content( $id ) . '}';
		$GLOBALS['rg_post'] = $was;
		return $out;
	}

	/** `Frontend::get_builder_content()`, en el mismo orden que el núcleo (la guarda busca este método en la pila). */
	class RG_Frontend {
		public function get_builder_content( $post_id, $with_css = false ) {
			if ( ! isset( $GLOBALS['rg_docs'][ $post_id ] ) ) {
				return '';
			}
			$document = new RG_Document( $post_id );
			$data     = $GLOBALS['rg_docs'][ $post_id ];
			$data     = $data instanceof Closure ? $data() : $data;
			$data     = apply_filters( 'elementor/frontend/builder_content_data', $data, $post_id );
			do_action( 'elementor/frontend/before_get_builder_content', $document, $GLOBALS['rg_excerpt'] );
			if ( empty( $data ) ) {
				return '';
			}
			$GLOBALS['rg_renders'][] = $post_id;
			ob_start();
			++$GLOBALS['rg_depth'];
			$GLOBALS['rg_max_depth'] = max( $GLOBALS['rg_max_depth'], $GLOBALS['rg_depth'] );
			try {
				if ( $GLOBALS['rg_depth'] > 25 ) {
					$GLOBALS['rg_runaway'] = true; // En un sitio real, aquí ya se agotó la memoria.
				} else {
					foreach ( $data as $piece ) {
						if ( is_string( $piece ) ) {
							echo $piece;
						} elseif ( 'doc' === $piece[0] ) {
							echo '[' . rg_get_builder_content( $piece[1] ) . ']';
						} elseif ( 'loop' === $piece[0] ) {
							foreach ( $piece[2] as $post ) {
								echo rg_item( $piece[1], $post );
							}
						} elseif ( 'tree' === $piece[0] ) {
							foreach ( $GLOBALS['rg_children'][ $GLOBALS['rg_post'] ] ?? array() as $post ) {
								echo rg_item( $piece[1], $post );
							}
						} elseif ( 'fresh' === $piece[0] ) {
							for ( $i = 1; $i <= $piece[2]; $i++ ) {
								echo rg_item( $piece[1], $GLOBALS['rg_post'] * 10 + $i );
							}
						} elseif ( 'leak' === $piece[0] ) {
							ob_start();
						} elseif ( 'try' === $piece[0] ) {
							try {
								echo '[' . rg_get_builder_content( $piece[1] ) . ']';
							} catch ( RuntimeException $e ) {
								echo '(!)';
							}
						} elseif ( 'throw' === $piece[0] ) {
							throw new RuntimeException( 'falla a media plantilla' );
						}
					}
				}
			} finally {
				--$GLOBALS['rg_depth'];
			}
			$content = ob_get_clean();
			$content = apply_filters( 'elementor/frontend/the_content', $content );
			do_action( 'elementor/frontend/get_builder_content', $document, $GLOBALS['rg_excerpt'], false );
			return $content;
		}
	}
	function rg_get_builder_content( $post_id ) {
		return empty( $GLOBALS['rg_plain'] ) ? ( new RG_Frontend() )->get_builder_content( $post_id ) : rg_plain_builder( $post_id );
	}
	/** Los mismos pasos desde una función suelta: un núcleo que ya no pinta desde `get_builder_content()` (R14). */
	function rg_plain_builder( $post_id ) {
		$document = new RG_Document( $post_id );
		$data     = apply_filters( 'elementor/frontend/builder_content_data', $GLOBALS['rg_docs'][ $post_id ], $post_id );
		do_action( 'elementor/frontend/before_get_builder_content', $document, false );
		if ( empty( $data ) ) {
			return '';
		}
		if ( ++$GLOBALS['rg_depth'] > 25 ) {
			$GLOBALS['rg_runaway'] = true;
			--$GLOBALS['rg_depth'];
			return '';
		}
		ob_start();
		foreach ( $data as $piece ) {
			echo is_string( $piece ) ? $piece : '[' . rg_get_builder_content( $piece[1] ) . ']';
		}
		$content = ob_get_clean();
		--$GLOBALS['rg_depth'];
		do_action( 'elementor/frontend/get_builder_content', $document, false, false );
		return $content;
	}

	$GLOBALS['rg_fail']  = array();
	$GLOBALS['rg_count'] = 0;
	function rg_check( $ok, string $message ) {
		++$GLOBALS['rg_count'];
		if ( ! $ok ) {
			$GLOBALS['rg_fail'][] = $message;
		}
	}

	$root   = __DIR__ . '/../digitalisimo-elements/';
	$module = $root . 'modules/digitalisimo-front/class-module.php';
	require_once $module;
	\Digitalisimo\Elements\Front\Module::register_autoloader();
	$guard = '\Digitalisimo\Elements\Front\Render_Guard';
	$has   = class_exists( $guard );
	rg_check( $has, 'R8: existe Front\Render_Guard (modules/digitalisimo-front/class-render-guard.php).' );
	rg_check( in_array( 'Render_Guard', \Digitalisimo\Elements\Front\Module::BOOT, true ), 'R8: el módulo del front arranca Render_Guard en cada petición (BOOT).' );
	// Como `Pro_Gate` (que arranca antes en BOOT): al final del filtro mira si hay datos y, en un extracto, cuenta uno
	// abierto que cierra la acción final. Se registra antes que la guarda, con la misma prioridad que `Pro_Gate`.
	$GLOBALS['rg_spy'] = array( 'data' => false, 'excerpt' => 0 );
	add_filter( 'elementor/frontend/builder_content_data', static function ( $data ) { $GLOBALS['rg_spy']['data'] = ! empty( $data ); return $data; }, PHP_INT_MAX, 1 );
	add_action( 'elementor/frontend/before_get_builder_content', static function ( $document, $is_excerpt = false ) { if ( $is_excerpt && $GLOBALS['rg_spy']['data'] ) { ++$GLOBALS['rg_spy']['excerpt']; } }, PHP_INT_MAX, 2 );
	add_action( 'elementor/frontend/get_builder_content', static function ( $document, $is_excerpt = false ) { if ( $is_excerpt && $GLOBALS['rg_spy']['excerpt'] > 0 ) { --$GLOBALS['rg_spy']['excerpt']; } }, 10, 2 );
	if ( $has ) {
		$guard::init();
	}
	$reset = static function () use ( $guard, $has ) {
		$GLOBALS['rg_runaway']   = false;
		$GLOBALS['rg_max_depth'] = 0;
		$GLOBALS['rg_post']      = 1;
		$GLOBALS['rg_renders']   = array();
		if ( $has ) {
			$guard::reset();
		}
	};
	$level = ob_get_level();
	// La línea que la guarda deja al cortar va a un archivo aparte, no a la salida de la prueba.
	$quiet = tempnam( sys_get_temp_dir(), 'rg-quiet' );
	ini_set( 'error_log', $quiet );

	// R1: la página 1 incluye la plantilla 10, que se incluye a sí misma.
	$reset();
	$GLOBALS['rg_docs'] = array( 1 => array( 'P', array( 'doc', 10 ) ), 10 => array( 'T', array( 'doc', 10 ) ) );
	$out = rg_get_builder_content( 1 );
	rg_check( ! $GLOBALS['rg_runaway'] && 'P[T[]]' === $out, 'R1: la plantilla que se incluye a sí misma se pinta una vez, sin anidarse sin fin: ' . substr( $out, 0, 80 ) );
	rg_check( $has && 1 === $guard::$blocked && array() === $guard::rendering(), 'R1: una vez cortada y sin anotaciones al terminar.' );

	// R2: ciclo 20 → 21 → 20.
	$reset();
	$GLOBALS['rg_docs'] = array( 2 => array( 'P', array( 'doc', 20 ) ), 20 => array( 'A', array( 'doc', 21 ) ), 21 => array( 'B', array( 'doc', 20 ) ) );
	$out = rg_get_builder_content( 2 );
	rg_check( ! $GLOBALS['rg_runaway'] && 'P[A[B[]]]' === $out, 'R2: en un ciclo de dos plantillas cada una se pinta una vez: ' . substr( $out, 0, 80 ) );

	// R3: Cuadrícula de las entradas 101 y 102 con el Elemento 30, que lleva la misma Cuadrícula con el mismo Elemento:
	// se anida con la otra entrada, nunca con una que ya se está pintando más arriba.
	$reset();
	$GLOBALS['rg_docs'] = array( 3 => array( 'P', array( 'loop', 30, array( 101, 102 ) ) ), 30 => array( 'L', array( 'loop', 30, array( 101, 102 ) ) ) );
	$out = rg_get_builder_content( 3 );
	rg_check( ! $GLOBALS['rg_runaway'] && 'P{L{}{L{}{}}}{L{L{}{}}{}}' === $out, 'R3: el Elemento se anida sólo con entradas que no se están pintando más arriba: ' . substr( $out, 0, 80 ) );
	// … y con entradas siempre nuevas (no termina sola): a lo hondo lo corta MAX_DEPTH, a lo ancho MAX_NESTED.
	$reset();
	$GLOBALS['rg_docs'] = array( 33 => array( 'P', array( 'fresh', 31, 2 ) ), 31 => array( 'L', array( 'fresh', 31, 2 ) ) );
	$out    = rg_get_builder_content( 33 );
	$count  = count( $GLOBALS['rg_renders'] );
	$limits = defined( $guard . '::MAX_DEPTH' ) ? array( constant( $guard . '::MAX_DEPTH' ), constant( $guard . '::MAX_NESTED' ) ) : array( 8, 200 );
	rg_check( ! $GLOBALS['rg_runaway'] && $GLOBALS['rg_max_depth'] <= 1 + $limits[0] && $count <= 1 + 2 + $limits[1], "R3: con entradas siempre nuevas la anidación tiene tope (profundidad {$GLOBALS['rg_max_depth']}, $count pintados)." );

	// R4: la misma plantilla seguida (cabecera dos veces, bucle de 4 sin anidar).
	$reset();
	$GLOBALS['rg_docs'] = array( 4 => array( 'P', array( 'doc', 40 ), array( 'doc', 40 ), array( 'loop', 41, array( 401, 402, 403, 404 ) ) ), 40 => array( 'H' ), 41 => array( 'I' ) );
	$out = rg_get_builder_content( 4 );
	rg_check( 'P[H][H]{I}{I}{I}{I}' === $out && ( ! $has || 0 === $guard::$blocked ), 'R4: repetir una plantilla seguida no se corta: ' . $out );

	// R5: la plantilla 50 lanza a media pintura; quien la llamó atrapa y cierra los búferes; luego se pinta otra vez.
	$reset();
	$GLOBALS['rg_docs'] = array( 50 => array( 'X', array( 'throw' ) ), 51 => array( 'Y', array( 'doc', 52 ) ), 52 => array( 'Z' ) );
	$outer = ob_get_level();
	try {
		ob_start();
		rg_get_builder_content( 50 );
	} catch ( RuntimeException $e ) {
		while ( ob_get_level() > $outer ) {
			ob_end_clean();
		}
	}
	$GLOBALS['rg_docs'][50] = array( 'X2', array( 'doc', 51 ) );
	$out = rg_get_builder_content( 50 );
	rg_check( 'X2[Y[Z]]' === $out && ( ! $has || 0 === $guard::$blocked ), 'R5: tras una excepción atrapada, la misma plantilla y lo que incluye se pintan: ' . $out );

	// R6: el filtro solo (componentes, get_template_data()) no anota: la plantilla 60 se pinta después, también anidada.
	$reset();
	$GLOBALS['rg_docs'] = array( 6 => array( 'P', array( 'doc', 61 ) ), 61 => array( 'Q', array( 'doc', 60 ) ), 60 => array( 'R' ) );
	$data = apply_filters( 'elementor/frontend/builder_content_data', array( 'R' ), 60 );
	$out  = rg_get_builder_content( 6 );
	rg_check( array( 'R' ) === $data && 'P[Q[R]]' === $out && ( ! $has || array() === $guard::rendering() ), 'R6: el filtro fuera de get_builder_content() no deja nada anotado: ' . $out );

	// R7: un documento vacío (sale antes del búfer) no se anota: el mismo documento, ya con elementos (un filtro que
	// depende del momento), se pinta más abajo, y lo que incluye también.
	$reset();
	$GLOBALS['rg_seen'] = 0;
	$GLOBALS['rg_docs'] = array(
		7  => array( 'P', array( 'doc', 70 ), array( 'doc', 71 ) ),
		70 => static function () { return 1 === ++$GLOBALS['rg_seen'] ? array() : array( 'V', array( 'doc', 72 ) ); },
		71 => array( 'S', array( 'doc', 70 ) ),
		72 => array( 'U' ),
	);
	$out = rg_get_builder_content( 7 );
	rg_check( 'P[][S[V[U]]]' === $out && ( ! $has || ( 0 === $guard::$blocked && array() === $guard::rendering() ) ), 'R7: un documento sin elementos no se anota; el mismo, con elementos, se pinta más abajo: ' . $out );

	// R10: Cuadrícula de 3 entradas; el Elemento 90 lleva un widget que deja un `ob_start()` abierto.
	$reset();
	$GLOBALS['rg_docs'] = array( 9 => array( 'P', array( 'loop', 90, array( 201, 202, 203 ) ) ), 90 => array( 'I', array( 'leak' ), 'i' ) );
	$lv = ob_get_level();
	rg_get_builder_content( 9 );
	while ( ob_get_level() > $lv ) {
		ob_end_clean();
	}
	rg_check( array( 9, 90, 90, 90 ) === $GLOBALS['rg_renders'] && ( ! $has || ( 0 === $guard::$blocked && array() === $guard::rendering() ) ), 'R10: un búfer que un widget deja abierto no corta las demás tarjetas: ' . implode( ',', $GLOBALS['rg_renders'] ) );

	// R11: la plantilla 55 lanza; quien la llamó atrapa sin cerrar búferes; luego se pinta otra vez, más adentro.
	$reset();
	$GLOBALS['rg_docs'] = array( 55 => array( 'X', array( 'throw' ) ) );
	$lv = ob_get_level();
	try {
		rg_get_builder_content( 55 );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$GLOBALS['rg_docs'][55] = array( 'X2' );
	ob_start();
	$out = rg_get_builder_content( 55 );
	while ( ob_get_level() > $lv ) {
		ob_end_clean();
	}
	rg_check( 'X2' === $out && ( ! $has || 0 === $guard::$blocked ), "R11: tras una excepción atrapada sin cerrar búferes, la plantilla se vuelve a pintar: '$out'" );
	// … y lo mismo dentro de otra plantilla: la 56 atrapa la excepción de la 57 y la vuelve a pintar.
	$reset();
	$GLOBALS['rg_seen'] = 0;
	$GLOBALS['rg_docs'] = array(
		56 => array( 'A', array( 'try', 57 ), array( 'doc', 57 ) ),
		57 => static function () { return 1 === ++$GLOBALS['rg_seen'] ? array( 'B', array( 'throw' ) ) : array( 'C' ); },
	);
	$lv = ob_get_level();
	ob_start();
	rg_get_builder_content( 56 );
	while ( ob_get_level() > $lv ) {
		ob_end_clean();
	}
	rg_check( array( 56, 57, 57 ) === $GLOBALS['rg_renders'] && ( ! $has || ( 0 === $guard::$blocked && array() === $guard::rendering() ) ), 'R11: dentro de otra plantilla, también: ' . implode( ',', $GLOBALS['rg_renders'] ) );

	// R12: árbol: la página 1000 lleva la Cuadrícula de sus hijos con el Elemento 80, que lleva la de los hijos de su
	// entrada con el mismo Elemento (1000 → 1, 2; 1 → 11, 12).
	$reset();
	$GLOBALS['rg_post']     = 1000;
	$GLOBALS['rg_children'] = array( 1000 => array( 1, 2 ), 1 => array( 11, 12 ) );
	$GLOBALS['rg_docs']     = array( 8 => array( 'P', array( 'tree', 80 ) ), 80 => array( 'N', array( 'tree', 80 ) ) );
	$out = rg_get_builder_content( 8 );
	rg_check( 'P{N{N}{N}}{N}' === $out && ( ! $has || 0 === $guard::$blocked ), 'R12: un árbol con el mismo Elemento en cada nivel se pinta entero: ' . $out );

	// R13: extracto de la página 13 con una plantilla que se incluye a sí misma: lo cortado no queda contado.
	$reset();
	$GLOBALS['rg_spy']['excerpt'] = 0;
	$GLOBALS['rg_excerpt']        = true;
	$GLOBALS['rg_docs']           = array( 13 => array( 'P', array( 'doc', 130 ) ), 130 => array( 'T', array( 'doc', 130 ) ) );
	$out = rg_get_builder_content( 13 );
	$GLOBALS['rg_excerpt'] = false;
	rg_check( 'P[T[]]' === $out && 0 === $GLOBALS['rg_spy']['excerpt'], "R13: el extracto cortado no queda contado al final del filtro ({$GLOBALS['rg_spy']['excerpt']} abiertos): $out" );

	// R9: Template_Styles con una plantilla que se incluye a sí misma (305) y un ciclo (320 → 321 → 320).
	define( 'ELEMENTOR_VERSION', '4.3.0' );
	require_once $root . 'modules/atomic-widgets/template-styles.php';
	$GLOBALS['rg_ts_docs']   = array(
		306 => array( array( 'settings' => array( 'template_id' => '305' ) ) ),
		305 => array( array( 'settings' => array( 'template_id' => '305' ) ) ),
		307 => array( array( 'settings' => array( 'template_id' => '320' ) ) ),
		320 => array( array( 'settings' => array( 'template_id' => '321' ) ) ),
		321 => array( array( 'settings' => array( 'template_id' => '320' ) ) ),
	);
	$GLOBALS['rg_ts_errors'] = array();
	$GLOBALS['rg_ts_calls']  = array();
	add_action(
		'elementor/post/render',
		static function ( $post_id ) {
			$GLOBALS['rg_ts_calls'][] = (int) $post_id;
			if ( count( $GLOBALS['rg_ts_calls'] ) > 200 ) {
				throw new RuntimeException( 'elementor/post/render sin fin' ); // Con el código anterior: la memoria.
			}
		}
	);
	( new \ElementorPro\Modules\AtomicWidgets\Template_Styles() )->register_hooks();
	do_action( 'elementor/post/render', 306 );
	rg_check( array( 306, 305, 305 ) === $GLOBALS['rg_ts_calls'] && ! $GLOBALS['rg_ts_errors'], 'R9: una plantilla que se incluye a sí misma se declara una vez (' . count( $GLOBALS['rg_ts_calls'] ) . ' llamadas; ' . implode( ' | ', array_slice( $GLOBALS['rg_ts_errors'], 0, 1 ) ) . ').' );
	$GLOBALS['rg_ts_calls'] = array();
	do_action( 'elementor/post/render', 307 );
	rg_check( array( 307, 320, 321, 320 ) === $GLOBALS['rg_ts_calls'] && ! $GLOBALS['rg_ts_errors'], 'R9: en un ciclo de dos plantillas cada una se declara una vez (' . count( $GLOBALS['rg_ts_calls'] ) . ' llamadas).' );
	$GLOBALS['rg_ts_calls'] = array();
	do_action( 'elementor/post/render', 306 );
	rg_check( array( 306 ) === $GLOBALS['rg_ts_calls'], 'R9: lo ya recorrido en la petición no se recorre otra vez.' );

	// R14: el mismo caso que R1 con un núcleo que ya no pinta desde `get_builder_content()`: se sigue cortando.
	$reset();
	$GLOBALS['rg_plain'] = true;
	$GLOBALS['rg_docs']  = array( 14 => array( 'P', array( 'doc', 140 ) ), 140 => array( 'T', array( 'doc', 140 ) ) );
	$out = rg_get_builder_content( 14 );
	$GLOBALS['rg_plain'] = false;
	rg_check( ! $GLOBALS['rg_runaway'] && 'P[T[]]' === $out, 'R14: sin `get_builder_content()` en la pila no se descarta nada y la plantilla se corta: ' . substr( $out, 0, 60 ) );

	// R15: el contrato con el núcleo.
	$frontend = (string) file_get_contents( $root . 'elementor/includes/frontend.php' );
	$start    = strpos( $frontend, 'public function get_builder_content(' );
	$end      = false === $start ? false : strpos( $frontend, "\n\t}\n", $start );
	$body     = false === $end ? '' : substr( $frontend, $start, $end - $start );
	$at       = array();
	foreach ( array( "apply_filters( 'elementor/frontend/builder_content_data'", "do_action( 'elementor/frontend/before_get_builder_content'", 'if ( empty( $data ) )', 'ob_start();', "do_action( 'elementor/frontend/get_builder_content'" ) as $needle ) {
		$at[] = '' === $body ? false : strpos( $body, $needle );
	}
	$ordered = ! in_array( false, $at, true ) && $at === array_values( array_unique( $at ) ) && $at == array_values( ( static function ( $a ) { sort( $a ); return $a; } )( $at ) );
	rg_check( $ordered && preg_match( '/public function get_builder_content\(\s*\$post_id\b/', $body ), 'R15: en el núcleo, `get_builder_content( $post_id, … )` aplica el filtro, dispara la acción inicial, sale si no hay datos, abre su búfer y dispara la acción final, en ese orden: ' . json_encode( $at ) );

	// R16: árbol de 15 × 15 (225 anidados con el mismo Elemento) en 8 pasadas del mismo proceso, sin reiniciar la guarda.
	$reset();
	$GLOBALS['rg_children'] = array( 1000 => range( 1, 15 ) );
	foreach ( range( 1, 15 ) as $c ) {
		$GLOBALS['rg_children'][ $c ] = range( 50000 + $c * 100, 50000 + $c * 100 + 14 );
	}
	$GLOBALS['rg_docs'] = array( 16 => array( 'P', array( 'tree', 160 ) ), 160 => array( 'N', array( 'tree', 160 ) ) );
	$counts = array();
	for ( $i = 1; $i <= 8; $i++ ) {
		$GLOBALS['rg_post']    = 1000;
		$GLOBALS['rg_renders'] = array();
		rg_get_builder_content( 16 );
		$counts[] = count( $GLOBALS['rg_renders'] );
	}
	rg_check( array_fill( 0, 8, 241 ) === $counts && ( ! $has || 0 === $guard::$blocked ), 'R16: el árbol de 15 × 15 se pinta entero en cada pasada (pintados por pasada: ' . implode( ',', $counts ) . ').' );
	// El primer corte de la petición deja una línea en el registro (sólo ids y el motivo); los siguientes, no.
	$reset();
	$log = tempnam( sys_get_temp_dir(), 'rg-log' );
	ini_set( 'error_log', $log );
	$GLOBALS['rg_docs'] = array( 1 => array( 'P', array( 'doc', 10 ), array( 'doc', 10 ) ), 10 => array( 'T', array( 'doc', 10 ) ) );
	rg_get_builder_content( 1 );
	ini_set( 'error_log', $quiet );
	$lines = array_values( array_filter( array_map( 'trim', (array) file( $log ) ) ) );
	@unlink( $log );
	rg_check( 1 === count( $lines ) && str_contains( $lines[0], 'documento 10' ) && str_contains( $lines[0], 'misma entrada' ) && ( ! $has || 2 === $guard::$blocked ), 'R16: dos cortes, una sola línea en el registro con el documento y el motivo: ' . json_encode( $lines ) );

	rg_check( ob_get_level() === $level, 'Los búferes quedan como estaban.' );
	@unlink( $quiet );

	if ( $GLOBALS['rg_fail'] ) {
		fwrite( STDERR, "FALLAS:\n- " . implode( "\n- ", $GLOBALS['rg_fail'] ) . "\n" );
		throw new RuntimeException( count( $GLOBALS['rg_fail'] ) . ' de ' . $GLOBALS['rg_count'] . ' comprobaciones fallaron.' );
	}
	echo 'DIGITALÍSIMO Elements: ninguna plantilla ni Elemento de bucle se pinta dentro de sí mismo (' . $GLOBALS['rg_count'] . " comprobaciones) validado.\n";
}
