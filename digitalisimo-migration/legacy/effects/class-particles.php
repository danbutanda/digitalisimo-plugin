<?php
namespace Digitalisimo\Elements\Legacy\Effects;

defined( 'ABSPATH' ) || exit;

/**
 * particles → «Partículas en el fondo» de DIGITALÍSIMO Elements (`digitalisimo_particulas*`, en la pestaña Estilo de
 * la sección o el contenedor; `ELE/modules/digitalisimo-widgets/class-particles-background.php`).
 *
 * Element Pack guardaba el interruptor `section_particles_on` y, en `section_particles_js`, la configuración de la
 * librería de partículas en JSON libre (vacío: la de su demostración). Aquí se leen sólo números, interruptores y
 * colores de ese JSON; nada se carga (las imágenes y las formas raras se dibujan como puntos redondos y van al
 * informe). Lo propio no tiene: animación de la opacidad o del tamaño, dirección, rebote y atracción del movimiento,
 * efectos al hacer clic, opacidad y grosor propios de las líneas e índice z (la capa siempre va detrás del contenido).
 */
final class Particles {
	/** La configuración de la demostración de la librería (la que se ve con el JSON vacío). */
	const DEMO = array(
		'number'      => array( 'value' => 80 ),
		'color'       => array( 'value' => '#ffffff' ),
		'shape'       => array( 'type' => 'circle' ),
		'opacity'     => array( 'value' => 0.5 ),
		'size'        => array( 'value' => 3 ),
		'line_linked' => array( 'enable' => true, 'distance' => 150, 'color' => '#ffffff', 'opacity' => 0.4, 'width' => 1 ),
		'move'        => array( 'enable' => true, 'speed' => 6, 'direction' => 'none', 'out_mode' => 'out' ),
	);
	const DEMO_EVENTS = array( 'onhover' => array( 'enable' => true, 'mode' => 'repulse' ), 'onclick' => array( 'enable' => true, 'mode' => 'push' ) );

	const P = 'digitalisimo_particulas';

	/** Colores con nombre de CSS que se aceptan del JSON (se guardan tal cual; el navegador los entiende). */
	const NAMED = 'aliceblue antiquewhite aqua aquamarine azure beige bisque black blanchedalmond blue blueviolet brown burlywood cadetblue chartreuse chocolate coral cornflowerblue cornsilk crimson cyan darkblue darkcyan darkgoldenrod darkgray darkgreen darkgrey darkkhaki darkmagenta darkolivegreen darkorange darkorchid darkred darksalmon darkseagreen darkslateblue darkslategray darkslategrey darkturquoise darkviolet deeppink deepskyblue dimgray dimgrey dodgerblue firebrick floralwhite forestgreen fuchsia gainsboro ghostwhite gold goldenrod gray green greenyellow grey honeydew hotpink indianred indigo ivory khaki lavender lavenderblush lawngreen lemonchiffon lightblue lightcoral lightcyan lightgoldenrodyellow lightgray lightgreen lightgrey lightpink lightsalmon lightseagreen lightskyblue lightslategray lightslategrey lightsteelblue lightyellow lime limegreen linen magenta maroon mediumaquamarine mediumblue mediumorchid mediumpurple mediumseagreen mediumslateblue mediumspringgreen mediumturquoise mediumvioletred midnightblue mintcream mistyrose moccasin navajowhite navy oldlace olive olivedrab orange orangered orchid palegoldenrod palegreen paleturquoise palevioletred papayawhip peachpuff peru pink plum powderblue purple rebeccapurple red rosybrown royalblue saddlebrown salmon sandybrown seagreen seashell sienna silver skyblue slateblue slategray slategrey snow springgreen steelblue tan teal thistle tomato turquoise violet wheat white whitesmoke yellow yellowgreen';

	/** @var bool|null Pruebas: fuerza la detección de «Partículas en el fondo» en Elements (null: se detecta). */
	public static $ready = null;

	/**
	 * ¿Tiene el DIGITALÍSIMO Elements cargado «Partículas en el fondo»? Sin Elements cargado (las pruebas unitarias) se da
	 * por hecho, como `Traits::relief_ready()`.
	 */
	private static function ready(): bool {
		if ( null !== self::$ready ) {
			return (bool) self::$ready;
		}
		return ! defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) || class_exists( '\\Digitalisimo\\Elements\\Particles_Background_Extension', false );
	}

	public static function convert( Out $out ): bool {
		$raw    = trim( (string) Values::get( $out->orig, 'section_particles_js', '' ) );
		$json   = '' === $raw ? array() : json_decode( $raw, true );
		$events = self::DEMO_EVENTS;
		if ( ! is_array( $json ) ) {
			$out->loss( __( 'su configuración no se pudo leer (JSON con errores): se usan los valores por defecto', 'digitalisimo-migration' ) );
			$json = array();
		}
		$p = is_array( $json['particles'] ?? null ) ? $json['particles'] : array();
		if ( isset( $json['interactivity']['events'] ) && is_array( $json['interactivity']['events'] ) ) {
			$events = array_replace_recursive( $events, $json['interactivity']['events'] );
		}
		$p = array_replace_recursive( self::DEMO, $p );

		$puntos = self::num( $p['number']['value'] ?? null, 80, 10, 600 );
		$set    = array(
			self::P                  => 'yes',
			self::P . '_puntos'       => (int) round( $puntos ),
			self::P . '_puntos_movil' => (int) max( 10, round( $puntos / 2 ) ),
			self::P . '_tamano'       => array( 'unit' => 'px', 'size' => self::num( $p['size']['value'] ?? null, 3, 0.5, 12 ), 'sizes' => array() ),
			self::P . '_opacidad'     => array( 'unit' => 'px', 'size' => self::num( $p['opacity']['value'] ?? null, 0.5, 0.05, 1 ), 'sizes' => array() ),
			self::P . '_senales'      => '',
		);

		// Movimiento: la velocidad de la librería (6 en su demostración) pasa a un multiplicador de 0,1 a 4.
		$move = (array) $p['move'];
		if ( false === self::bool( $move['enable'] ?? true ) ) {
			$set[ self::P . '_velocidad' ] = array( 'unit' => 'px', 'size' => 0.1, 'sizes' => array() );
			$out->loss( __( 'partículas quietas: aquí se mueven muy despacio', 'digitalisimo-migration' ) );
		} else {
			$set[ self::P . '_velocidad' ] = array( 'unit' => 'px', 'size' => round( self::num( $move['speed'] ?? null, 6, 0.4, 16 ) / 4, 2 ), 'sizes' => array() );
		}
		if ( ! in_array( (string) ( $move['direction'] ?? 'none' ), array( 'none', '' ), true ) || 'bounce' === ( $move['out_mode'] ?? 'out' ) || self::bool( $move['attract']['enable'] ?? false ) || self::bool( $move['straight'] ?? false ) ) {
			$out->loss( __( 'dirección, rebote o atracción del movimiento: flotan en cualquier dirección', 'digitalisimo-migration' ) );
		}

		// Colores: el primero y el segundo de la lista; «random» o un valor raro, la paleta del sitio.
		$colors = self::colors( $p['color']['value'] ?? null );
		if ( $colors ) {
			$set[ self::P . '_color' ]         = $colors[0];
			$set[ self::P . '_color_2' ]       = $colors[1] ?? $colors[0];
			$set[ self::P . '_color_senales' ] = $colors[0];
		} else {
			$out->loss( __( 'colores al azar o no válidos: se usa la paleta del sitio', 'digitalisimo-migration' ) );
		}

		// Formas: siempre puntos redondos; nunca se cargan imágenes.
		$odd = array_values( array_diff( self::words( $p['shape']['type'] ?? 'circle' ), array( 'circle' ) ) );
		if ( $odd ) {
			$out->loss( in_array( 'image', $odd, true )
				? __( 'partículas con imagen: se dibujan puntos redondos (nunca se cargan imágenes)', 'digitalisimo-migration' )
				: __( 'formas distintas del círculo: se dibujan puntos redondos', 'digitalisimo-migration' ) );
		}
		if ( self::bool( $p['opacity']['anim']['enable'] ?? false ) || self::bool( $p['size']['anim']['enable'] ?? false ) ) {
			$out->loss( __( 'animación de la opacidad o del tamaño', 'digitalisimo-migration' ) );
		}
		if ( self::bool( $p['number']['density']['enable'] ?? false ) ) {
			$out->loss( __( 'número de partículas según el área: aquí es fijo, con la mitad en el celular', 'digitalisimo-migration' ) );
		}
		if ( self::bool( $p['opacity']['random'] ?? false ) || self::bool( $p['size']['random'] ?? false ) ) {
			$out->loss( __( 'tamaño u opacidad al azar: aquí el tamaño varía un poco y la opacidad es la misma para todas', 'digitalisimo-migration' ) );
		}

		// Líneas entre puntos.
		$lines = (array) $p['line_linked'];
		if ( self::bool( $lines['enable'] ?? true ) ) {
			$set[ self::P . '_lineas' ]    = 'yes';
			$set[ self::P . '_distancia' ] = (int) round( self::num( $lines['distance'] ?? null, 150, 20, 400 ) );
			$line_colors                   = self::colors( $lines['color'] ?? null );
			if ( $line_colors ) {
				$set[ self::P . '_color_lineas' ] = $line_colors[0];
			}
			if ( abs( self::num( $lines['opacity'] ?? null, 0.4, 0, 1 ) - 0.4 ) > 0.05 || abs( self::num( $lines['width'] ?? null, 1, 0, 20 ) - 1 ) > 0.25 ) {
				$out->loss( __( 'opacidad y grosor propios de las líneas', 'digitalisimo-migration' ) );
			}
		} else {
			$set[ self::P . '_lineas' ] = '';
		}

		// Cursor: al pasar, aquí se apartan y se unen con líneas; los efectos al hacer clic no se reproducen.
		$hover                      = (array) ( $events['onhover'] ?? array() );
		$set[ self::P . '_cursor' ] = self::bool( $hover['enable'] ?? false ) ? 'yes' : '';
		if ( 'yes' === $set[ self::P . '_cursor' ] && array_diff( self::words( $hover['mode'] ?? 'repulse' ), array( 'repulse', 'grab' ) ) ) {
			$out->loss( __( 'modo del cursor: aquí las partículas se apartan y se unen al cursor con líneas', 'digitalisimo-migration' ) );
		}
		if ( self::bool( $events['onclick']['enable'] ?? false ) ) {
			$out->loss( __( 'efectos al hacer clic', 'digitalisimo-migration' ) );
		}
		$z = Values::get( $out->orig, 'section_particles_z_index', '' );
		if ( '' !== (string) ( is_array( $z ) ? ( $z['size'] ?? '' ) : $z ) ) {
			$out->loss( __( 'índice z propio: la capa va siempre detrás del contenido', 'digitalisimo-migration' ) );
		}
		if ( ! $out->set_all( $set ) ) {
			return false;
		}
		if ( ! self::ready() ) {
			// Las claves quedan guardadas y se encienden solas al actualizar Elements; hasta entonces, el informe lo dice.
			$out->loss( __( 'este sitio tiene un DIGITALÍSIMO Elements sin «Partículas en el fondo»: no se ven hasta actualizarlo (la conversión ya queda guardada)', 'digitalisimo-migration' ) );
		}
		return true;
	}

	/** Palabras sueltas de un valor del JSON (texto o listas, también anidadas), sin avisos de PHP. */
	private static function words( $value ): array {
		$out = array();
		if ( is_array( $value ) ) {
			array_walk_recursive(
				$value,
				static function ( $v ) use ( &$out ) {
					if ( is_scalar( $v ) ) {
						$out[] = strtolower( trim( (string) $v ) );
					}
				}
			);
		} elseif ( is_scalar( $value ) ) {
			$out[] = strtolower( trim( (string) $value ) );
		}
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	/** Número del JSON (también como texto), acotado; el defecto si no lo es. */
	private static function num( $value, float $default, float $min, float $max ): float {
		$value = is_numeric( $value ) ? (float) $value : $default;
		return max( $min, min( $max, $value ) );
	}

	/** Verdadero del JSON (true, 1, "true", "yes"). */
	private static function bool( $value ): bool {
		return true === $value || 1 === $value || in_array( strtolower( (string) $value ), array( '1', 'true', 'yes' ), true );
	}

	/** Colores válidos de un valor del JSON: texto, lista de textos u objeto {r,g,b}; nunca «random». */
	private static function colors( $value ): array {
		$list = array();
		if ( is_array( $value ) && isset( $value['r'], $value['g'], $value['b'] ) ) {
			$value = sprintf( '#%02x%02x%02x', max( 0, min( 255, (int) $value['r'] ) ), max( 0, min( 255, (int) $value['g'] ) ), max( 0, min( 255, (int) $value['b'] ) ) );
		}
		foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
			if ( ! is_string( $one ) ) {
				continue;
			}
			$one   = trim( $one );
			$name  = strtolower( $one );
			$color = preg_match( '/^[a-z]+$/', $name ) && in_array( $name, explode( ' ', self::NAMED ), true ) ? $name : Css_Value::color( $one );
			if ( null !== $color && preg_match( '/^(#|rgb|hsl|[a-z]+$)/', $color ) && ! in_array( strtolower( $color ), array( 'transparent', 'currentcolor', 'inherit', 'initial', 'unset' ), true ) ) {
				$list[] = $color;
			}
		}
		return array_slice( $list, 0, 2 );
	}
}
