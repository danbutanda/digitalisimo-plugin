<?php
defined( 'ABSPATH' ) || exit;

/**
 * Legibilidad en español (fase 3 de docs/fusion/seo-lo-mejor.md). Pura: recibe el HTML del contenido y devuelve
 * comprobaciones en lenguaje llano; nunca cambia el texto. Corre sólo en el editor, el escritorio y el MCP (lo llama
 * `Digitalisimo_Integrations_Content_Analysis::analyze()`), nunca al servir una página.
 *
 * Reglas y listas propias, pensadas para el español escrito en la web (no traducidas de las del inglés):
 *
 *   - Oraciones largas: más de 25 palabras. El español usa más palabras de función (artículos, preposiciones) que el
 *     inglés para decir lo mismo, así que el umbral es algo mayor que los 20 habituales en inglés. Bien hasta el 25 %
 *     de las oraciones; aviso hasta el 40 %; más, mal.
 *   - Párrafos largos: más de 150 palabras ya no caben en una pantalla de celular (aviso); más de 200, mal.
 *   - Voz pasiva perifrástica: «ser» + participio («fue reparada»), con un adverbio en medio como mucho. En español es
 *     mucho menos frecuente que en inglés, así que se avisa desde el 10 % de las oraciones. La pasiva con «se» («se
 *     reparan fugas») es natural en español: sólo se informa, no puntúa.
 *   - Palabras de transición («además», «por eso», «sin embargo»…): bien desde el 20 % de las oraciones; aviso desde
 *     el 10 %. Con menos de tres oraciones no se mide.
 *   - Comienzos repetidos: tres o más oraciones seguidas que empiezan igual (con artículo o determinante, las dos
 *     primeras palabras). Las viñetas no cuentan: en una lista es normal empezar igual.
 *   - Subtítulos: más de 300 palabras sin ninguno, mal; una sección de más de 300 palabras sin subtítulo, aviso.
 *   - Índice de lectura: Szigriszt-Pazos (índice de perspicuidad, 1993) con la escala INFLESZ (Barrio-Cantalejo y
 *     otros, 2008). Se eligió frente a Fernández-Huerta (1959) porque su fórmula no tiene ambigüedad (Fernández-Huerta
 *     se publica con dos lecturas distintas del término de oraciones, que dan resultados opuestos) y porque INFLESZ es
 *     la escala validada con lectores y textos en español. Índice = 206,835 − 62,3 × (sílabas / palabras) −
 *     (palabras / oraciones). Para la web se pide al menos «normal» (55).
 *
 * El silabeo cuenta núcleos vocálicos: diptongos y triptongos son una sola sílaba; dos vocales fuertes (a, e, o) o
 * una débil con tilde junto a una fuerte («día», «oído») son hiato; la u de «que», «qui», «gue» y «gui» es muda; la
 * «ü» suena; la y final es vocal («rey», «Uruguay»).
 */
class Digitalisimo_Integrations_Readability {
	const LONG_SENTENCE  = 25;
	const LONG_PARAGRAPH = 150;
	const HUGE_PARAGRAPH = 200;
	const SECTION        = 300;
	const MIN_WORDS      = 50;

	/** Formas de «ser» (sin tildes). */
	const SER = array( 'ser', 'es', 'son', 'soy', 'eres', 'somos', 'sois', 'fue', 'fueron', 'fui', 'fuiste', 'fuimos', 'era', 'eran', 'eras', 'eramos', 'sera', 'seran', 'seras', 'seremos', 'seria', 'serian', 'sido', 'siendo', 'sea', 'sean', 'seas', 'seamos', 'fuera', 'fueran', 'fuese', 'fuesen' );
	/** Participios irregulares frecuentes (sin la vocal final: se completan con o, a, os, as). */
	const IRREGULAR = array( 'hech', 'dich', 'escrit', 'vist', 'puest', 'abiert', 'cubiert', 'rot', 'vuelt', 'muert', 'resuelt', 'impres', 'frit', 'provist', 'devuelt', 'descubiert', 'compuest', 'propuest', 'dispuest', 'expuest', 'impuest', 'satisfech', 'deshech', 'inscrit', 'descrit', 'suscrit', 'prescrit', 'previst', 'envuelt', 'absuelt', 'elect' );
	/** Palabras en -ado/-ido que tras «ser» casi nunca son pasiva (sustantivos y adjetivos). Sin la vocal final. */
	const NOT_PARTICIPLE = array( 'estad', 'lad', 'grad', 'mercad', 'abogad', 'pecad', 'soldad', 'helad', 'pescad', 'cuidad', 'tejad', 'bocad', 'prad', 'senad', 'legad', 'teclad', 'resultad', 'enfad', 'agrad', 'ruid', 'sonid', 'vestid', 'partid', 'contenid', 'sentid', 'apellid', 'marid', 'nid', 'olvid', 'pedid', 'adecuad', 'delicad', 'privad', 'pesad', 'sagrad', 'apropiad', 'divertid', 'atrevid', 'aburrid', 'complicad', 'rapid', 'solid', 'liquid', 'timid', 'valid', 'palid', 'lucid', 'acid', 'arid', 'nitid', 'esplendid', 'estupid', 'insipid', 'morbid', 'placid', 'frigid', 'rigid', 'torrid', 'humed', 'avid', 'intrepid', 'tibi', 'sordid', 'vivid', 'candid', 'fluid',
		// Participios que tras «ser» funcionan como adjetivo («es educado», «es casado», «el cupo es limitado»).
		'educad', 'casad', 'jubilad', 'limitad', 'cansad', 'ocupad', 'preocupad', 'interesad', 'enamorad', 'divorciad', 'titulad', 'licenciad', 'graduad', 'equivocad', 'encantad', 'emocionad', 'agotad', 'capacitad', 'calificad' );
	/** Lo que puede ir entre «ser» y el participio sin romper la pasiva. */
	const BETWEEN = array( 'ya', 'siempre', 'tambien', 'bien', 'mal', 'nunca', 'recien', 'luego', 'pronto' );
	/** Pronombres tras «se» que no son pasiva refleja («se lo dijo»). */
	const SE_PRONOUNS = array( 'la', 'le', 'lo', 'las', 'les', 'los', 'me', 'te', 'nos', 'os' );
	/** Artículos y determinantes: con ellos, el comienzo de la oración son sus dos primeras palabras. */
	const DETERMINERS = array( 'el', 'la', 'los', 'las', 'un', 'una', 'unos', 'unas', 'este', 'esta', 'estos', 'estas', 'ese', 'esa', 'esos', 'esas', 'aquel', 'aquella', 'mi', 'mis', 'tu', 'tus', 'su', 'sus', 'nuestro', 'nuestra', 'nuestros', 'nuestras', 'lo', 'al', 'del' );
	/** Palabras y expresiones de transición del español (sin tildes, en minúsculas). */
	const TRANSITIONS = array(
		'ademas', 'tambien', 'asimismo', 'igualmente', 'incluso', 'tampoco', 'encima', 'aparte', 'mas aun', 'ademas de', 'junto con', 'del mismo modo', 'de igual forma', 'de igual manera', 'al igual que', 'por otro lado', 'por otra parte', 'por un lado',
		'pero', 'sin embargo', 'no obstante', 'aunque', 'en cambio', 'por el contrario', 'al contrario', 'a pesar de', 'pese a', 'aun asi', 'si bien', 'sino', 'mientras que', 'en lugar de', 'en vez de',
		'porque', 'pues', 'puesto que', 'ya que', 'dado que', 'debido a', 'gracias a', 'a causa de', 'por eso', 'por ello', 'por lo tanto', 'por tanto', 'asi que', 'de modo que', 'de manera que', 'de forma que', 'en consecuencia', 'por consiguiente', 'consecuentemente', 'para que', 'con el fin de', 'a fin de',
		'es decir', 'o sea', 'en otras palabras', 'dicho de otro modo', 'por ejemplo', 'en concreto', 'en particular', 'concretamente', 'especialmente', 'sobre todo', 'en especial', 'de hecho', 'en efecto', 'desde luego', 'por supuesto', 'claro esta', 'ante todo', 'cabe destacar', 'hay que destacar', 'conviene',
		'primero', 'primeramente', 'segundo', 'tercero', 'en primer lugar', 'en segundo lugar', 'luego', 'despues', 'antes', 'entonces', 'posteriormente', 'previamente', 'anteriormente', 'a continuacion', 'mientras', 'mientras tanto', 'al final', 'finalmente', 'por ultimo', 'para terminar', 'para empezar', 'al principio', 'hoy en dia', 'actualmente', 'enseguida', 'inmediatamente',
		'en resumen', 'en conclusion', 'en definitiva', 'en suma', 'en sintesis', 'para concluir', 'en pocas palabras', 'en general', 'asi', 'siempre que', 'en caso de', 'a menos que', 'salvo que', 'con tal de que',
	);
	/** Palabras frecuentes de cada idioma, para saber si el texto está en español. */
	const ES_WORDS = array( 'de', 'la', 'que', 'el', 'en', 'y', 'los', 'se', 'del', 'las', 'un', 'por', 'con', 'no', 'una', 'su', 'para', 'es', 'al', 'lo', 'como', 'mas', 'pero', 'sus', 'le', 'ya', 'este', 'si', 'porque', 'esta', 'entre', 'cuando', 'muy', 'sin', 'sobre', 'tambien', 'me', 'hasta', 'hay', 'donde', 'desde', 'todo', 'nos', 'todos', 'ni', 'otros', 'eso', 'ante', 'esto', 'tu', 'te', 'tus', 'nuestro', 'nuestra', 'nuestros' );
	const EN_WORDS = array( 'the', 'of', 'and', 'to', 'is', 'you', 'that', 'it', 'for', 'on', 'with', 'are', 'as', 'this', 'be', 'at', 'by', 'your', 'from', 'or', 'have', 'an', 'was', 'we', 'our', 'can', 'will', 'not', 'they', 'which', 'every', 'in', 'so', 'make', 'makes', 'easy', 'help' );

	/* ------------------------------------------------------------------ */
	/* Texto.                                                               */
	/* ------------------------------------------------------------------ */

	private static function lower( $text ) { return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text ); }

	/** Minúsculas y sin tildes (propio: no depende de remove_accents ni de intl). */
	public static function fold( $text ) {
		return strtr( self::lower( $text ), array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u' ) );
	}

	/** Palabras (letras y números) de un texto, tal cual. */
	public static function words( $text ) { return preg_match_all( '/[\p{L}\p{N}]+/u', (string) $text, $m ) ? $m[0] : array(); }

	/** Si un texto está en español: por sus palabras más frecuentes; si es muy corto o dudoso, por el idioma del sitio. */
	public static function is_spanish( $text, $locale = '' ) {
		$words = self::words( self::fold( $text ) );
		$es = 0; $en = 0;
		$es_set = array_flip( self::ES_WORDS ); $en_set = array_flip( self::EN_WORDS );
		foreach ( $words as $w ) { if ( isset( $es_set[ $w ] ) ) $es++; if ( isset( $en_set[ $w ] ) ) $en++; }
		if ( $es >= 3 && $es > 2 * $en ) return true;
		if ( $en >= 3 && $en >= $es ) return false;
		return 0 === strpos( strtolower( (string) $locale ), 'es' );
	}

	/**
	 * Bloques del HTML en orden: subtítulos (h), viñetas (li) y párrafos (p). Sin scripts, estilos ni comentarios; cada
	 * etiqueta de bloque corta, así un subtítulo sin punto no se pega al párrafo siguiente.
	 */
	public static function blocks( $html ) {
		$html = (string) preg_replace( '/<(script|style|noscript|template|svg)\b.*?<\/\1>/is', ' ', (string) $html );
		$html = (string) preg_replace( '/<!--.*?-->/s', ' ', $html );
		// Shortcodes ([gallery …], [boton]…[/boton]): no son texto que se lea; el contenido entre etiquetas se queda.
		$html = (string) preg_replace( '/\[\/?[a-zA-Z][\w\-]*(?:\s[^\]]*)?\]/', ' ', $html );
		$html = (string) preg_replace( '/<br\s*\/?>/i', ' ', $html );
		$html = (string) preg_replace( '/<h[1-6]\b[^>]*>/i', "\n\n\x02h\x03", $html );
		$html = (string) preg_replace( '/<li\b[^>]*>/i', "\n\n\x02li\x03", $html );
		$html = (string) preg_replace( '/<\/(h[1-6]|li)\s*>|<\/?(p|div|ul|ol|blockquote|section|article|header|footer|table|thead|tbody|tr|td|th|figure|figcaption|pre|dl|dt|dd)\b[^>]*>/i', "\n\n", $html );
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$out  = array();
		foreach ( preg_split( '/\n\s*\n/', $text ) as $chunk ) {
			$type = 'p';
			if ( preg_match( '/^\s*\x02(h|li)\x03/', $chunk, $m ) ) { $type = $m[1]; $chunk = preg_replace( '/^\s*\x02(h|li)\x03/', '', $chunk ); }
			$chunk = trim( (string) preg_replace( '/\s+/u', ' ', (string) $chunk ) );
			if ( '' !== $chunk ) $out[] = array( 'type' => $type, 'text' => $chunk );
		}
		return $out;
	}

	/**
	 * Oraciones de un bloque: corta en . ! ? … sin cortar abreviaturas («Dr.», «Lic.», «p. ej.») ni decimales. «no.» y
	 * «etc.» no se protegen: casi siempre cierran la oración («Le dije que no.»).
	 */
	public static function sentences( $text ) {
		$text = (string) preg_replace( '/\b(sr|sra|srta|dr|dra|lic|ing|arq|av|col|n[uú]m|p[aá]g|tel|ej|ud|uds|vs|aprox|m[aá]x|m[ií]n|p)\./iu', '$1', (string) $text );
		$text = (string) preg_replace( '/(\d)\.(\d)/', '$1,$2', $text );
		$out  = array();
		foreach ( preg_split( '/(?<=[.!?…])\s+/u', $text ) as $s ) { $s = trim( $s ); if ( self::words( $s ) ) $out[] = $s; }
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Silabeo e índice.                                                    */
	/* ------------------------------------------------------------------ */

	/** Sílabas de una palabra en español (núcleos vocálicos). */
	public static function syllables( $word ) {
		$w = self::lower( $word );
		if ( 'y' === $w ) return 1;
		$w = (string) preg_replace( '/y$/u', 'i', $w );
		$w = (string) preg_replace( '/(?<=[qg])u(?=[eéií])/u', '', $w );
		$class = function( $c ) {
			if ( in_array( $c, array( 'a', 'e', 'o', 'á', 'é', 'ó' ), true ) ) return 'S';
			if ( in_array( $c, array( 'í', 'ú' ), true ) ) return 'T';
			if ( in_array( $c, array( 'i', 'u', 'ü' ), true ) ) return 'W';
			return '';
		};
		$count = 0; $prev = '';
		foreach ( preg_split( '//u', $w, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
			$cls = $class( $c );
			if ( '' === $cls ) { $prev = ''; continue; }
			// Hiato: dos fuertes, o una débil con tilde junto a una fuerte.
			if ( '' === $prev || ( 'S' === $prev && 'S' === $cls ) || ( 'T' === $prev && 'S' === $cls ) || ( 'S' === $prev && 'T' === $cls ) ) $count++;
			$prev = $cls;
		}
		return max( 1, $count );
	}

	/** Índice de perspicuidad de Szigriszt-Pazos; null sin palabras u oraciones. */
	public static function szigriszt( $words, $syllables, $sentences ) {
		if ( $words < 1 || $sentences < 1 ) return null;
		return 206.835 - 62.3 * ( $syllables / $words ) - ( $words / $sentences );
	}

	/** Grado de la escala INFLESZ y a quién se le hace fácil. */
	public static function level( $index ) {
		if ( $index < 40 ) return array( 'label' => 'muy difícil', 'reader' => 'lo entiende sobre todo quien tiene estudios universitarios' );
		if ( $index < 55 ) return array( 'label' => 'algo difícil', 'reader' => 'cuesta a quien no lee textos técnicos' );
		if ( $index < 65 ) return array( 'label' => 'normal', 'reader' => 'lo entiende cualquier lector con secundaria' );
		if ( $index < 80 ) return array( 'label' => 'bastante fácil', 'reader' => 'se lee sin esfuerzo' );
		return array( 'label' => 'muy fácil', 'reader' => 'se lee de corrido, como un mensaje' );
	}

	/* ------------------------------------------------------------------ */
	/* Comprobaciones.                                                      */
	/* ------------------------------------------------------------------ */

	private static function check( $id, $label, $status, $detail ) { return array( 'id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail ); }
	private static function pct( $part, $total ) { return $total ? (int) round( 100 * $part / $total ) : 0; }
	private static function plural( $n, $one, $many ) { return 1 === (int) $n ? $one : $many; }

	/** Participio pasivo (sin tildes): regular en -ado/-ido o irregular frecuente, y que no sea un sustantivo o adjetivo común. */
	private static function participle( $w ) {
		if ( ! preg_match( '/^([a-z]+?)(os|as|o|a)$/', $w, $m ) ) return false;
		$stem = $m[1];
		if ( in_array( $stem, self::NOT_PARTICIPLE, true ) ) return false;
		if ( in_array( $stem, self::IRREGULAR, true ) ) return true;
		return (bool) preg_match( '/^[a-z]{2,}(ad|id)$/', $stem );
	}

	/** «ser» + participio en una oración (palabras sin tildes): lo encontrado («fue reparada») o ''. */
	private static function passive( array $folded, array $original ) {
		$n = count( $folded );
		for ( $i = 0; $i < $n - 1; $i++ ) {
			if ( ! in_array( $folded[ $i ], self::SER, true ) ) continue;
			$j = $i + 1;
			if ( $j < $n - 1 && ( in_array( $folded[ $j ], self::BETWEEN, true ) || preg_match( '/mente$/', $folded[ $j ] ) ) ) $j++;
			if ( self::participle( $folded[ $j ] ) ) return implode( ' ', array_slice( $original, $i, $j - $i + 1 ) );
		}
		return '';
	}

	/** «se» + verbo en tercera persona («se reparan»): pasiva refleja o impersonal. */
	private static function se_passive( array $folded ) {
		$n = count( $folded );
		for ( $i = 0; $i < $n - 1; $i++ ) {
			if ( 'se' !== $folded[ $i ] || in_array( $folded[ $i + 1 ], self::SE_PRONOUNS, true ) ) continue;
			if ( strlen( $folded[ $i + 1 ] ) >= 3 && preg_match( '/(an|en|a|e|o|aron|ieron|ia|ian|ara|aran|era|eran|ira|iran)$/', $folded[ $i + 1 ] ) ) return true;
		}
		return false;
	}

	private static function has_transition( $folded_sentence ) {
		$padded = ' ' . $folded_sentence . ' ';
		foreach ( self::TRANSITIONS as $t ) if ( false !== strpos( $padded, ' ' . $t . ' ' ) ) return true;
		return false;
	}

	/**
	 * Legibilidad de un contenido.
	 *
	 * @param string $html   Contenido.
	 * @param string $locale Idioma del sitio, para textos cortos o dudosos.
	 * @return array{language:string,applies:bool,score:?int,checks:array,stats:array,note:string}
	 */
	public static function analyze( $html, $locale = '' ) {
		$blocks = self::blocks( $html );
		$plain  = implode( ' ', array_column( $blocks, 'text' ) );
		$total  = count( self::words( $plain ) );
		$out    = array( 'language' => '', 'applies' => false, 'score' => null, 'checks' => array(), 'stats' => array( 'words' => $total ), 'note' => '' );
		if ( $total < self::MIN_WORDS ) { $out['note'] = sprintf( 'Escribe al menos %d palabras para medir la legibilidad (ahora hay %d).', self::MIN_WORDS, $total ); return $out; }
		if ( ! self::is_spanish( $plain, $locale ) ) { $out['note'] = 'La legibilidad se mide sólo en textos en español.'; return $out; }
		$out['language'] = 'es';
		$out['applies']  = true;

		// Oraciones (sin subtítulos), secciones y párrafos.
		$sentences = array(); $sections = array( 0 ); $paragraphs = array(); $headings = 0;
		foreach ( $blocks as $b ) {
			$count = count( self::words( $b['text'] ) );
			if ( 'h' === $b['type'] ) { $headings++; $sections[] = 0; continue; }
			$sections[ count( $sections ) - 1 ] += $count;
			if ( 'p' === $b['type'] ) $paragraphs[] = $count;
			foreach ( self::sentences( $b['text'] ) as $s ) $sentences[] = array( 'text' => $s, 'list' => 'li' === $b['type'] );
		}
		$n = count( $sentences );
		$words_in = 0; $syl = 0; $long = 0; $passive = 0; $example = ''; $se = 0; $trans = 0;
		$starts = array();
		foreach ( $sentences as $s ) {
			$orig   = self::words( $s['text'] );
			$folded = self::words( self::fold( $s['text'] ) );
			$words_in += count( $orig );
			foreach ( $orig as $w ) if ( ! preg_match( '/^\d+$/', $w ) ) $syl += self::syllables( $w );
			if ( count( $orig ) > self::LONG_SENTENCE ) $long++;
			$found = self::passive( $folded, $orig );
			if ( '' !== $found ) { $passive++; if ( '' === $example ) $example = $found; }
			if ( self::se_passive( $folded ) ) $se++;
			if ( self::has_transition( implode( ' ', $folded ) ) ) $trans++;
			$k = $folded ? ( in_array( $folded[0], self::DETERMINERS, true ) && isset( $folded[1] ) ? 2 : 1 ) : 0;
			$starts[] = $s['list'] ? null : array( implode( ' ', array_slice( $folded, 0, $k ) ), implode( ' ', array_slice( $orig, 0, $k ) ) );
		}
		$letters = 0;
		foreach ( $sentences as $s ) foreach ( self::words( $s['text'] ) as $w ) if ( ! preg_match( '/^\d+$/', $w ) ) $letters++;
		$index = self::szigriszt( $letters, $syl, $n );
		$checks = array();

		// Oraciones largas.
		$p = self::pct( $long, $n );
		$checks[] = self::check( 'sentence_length', 'Oraciones cortas', $p <= 25 ? 'pass' : ( $p <= 40 ? 'warn' : 'fail' ), $long
			? sprintf( '%d de %d oraciones (%d %%) pasan de %d palabras. %s', $long, $n, $p, self::LONG_SENTENCE, $p <= 25 ? 'Está bien así.' : 'En el celular se leen como un bloque: corta con un punto y seguido donde cambie la idea.' )
			: sprintf( 'Ninguna oración pasa de %d palabras.', self::LONG_SENTENCE ) );

		// Párrafos largos.
		$max = $paragraphs ? max( $paragraphs ) : 0;
		$over = count( array_filter( $paragraphs, function( $c ) { return $c > self::LONG_PARAGRAPH; } ) );
		$checks[] = self::check( 'paragraph_length', 'Párrafos que caben en la pantalla', $max > self::HUGE_PARAGRAPH ? 'fail' : ( $over ? 'warn' : 'pass' ), $over
			? sprintf( '%d %s más de %d palabras (el más largo, %d). Divídelos: en el celular un párrafo así ocupa más de una pantalla.', $over, self::plural( $over, 'párrafo tiene', 'párrafos tienen' ), self::LONG_PARAGRAPH, $max )
			: sprintf( 'Ningún párrafo pasa de %d palabras.', self::LONG_PARAGRAPH ) );

		// Voz pasiva.
		$p = self::pct( $passive, $n );
		$checks[] = self::check( 'passive_voice', 'Voz activa', $p <= 10 ? 'pass' : 'warn', $passive
			? sprintf( '%d %s en pasiva (%d %%), por ejemplo «%s». %s', $passive, self::plural( $passive, 'oración está', 'oraciones están' ), $p, $example, $p <= 10 ? 'Es poco: está bien.' : 'Di quién hace la acción: «el técnico reparó la tubería» se entiende mejor que «la tubería fue reparada».' )
			: 'Ninguna oración usa «ser» + participio («fue reparado»).' );
		if ( $se ) $checks[] = self::check( 'se_passive', 'Oraciones con «se»', 'info', sprintf( '%d %s «se» + verbo («se reparan fugas»). Es natural en español y no baja la puntuación; si abundan, prueba con un sujeto claro («reparamos fugas»).', $se, self::plural( $se, 'oración usa', 'oraciones usan' ) ) );

		// Transiciones.
		if ( $n >= 3 ) {
			$p = self::pct( $trans, $n );
			$checks[] = self::check( 'transition_words', 'Palabras de transición', $p >= 20 ? 'pass' : ( $p >= 10 ? 'warn' : 'fail' ), sprintf( '%d de %d oraciones (%d %%) usan palabras como «además», «por eso» o «sin embargo». %s', $trans, $n, $p, $p >= 20 ? 'Las ideas se enlazan bien.' : 'Úsalas para que el lector siga el hilo de una idea a la siguiente.' ) );
		}

		// Comienzos repetidos.
		$runs = 0; $word = ''; $run = 1;
		for ( $i = 1, $c = count( $starts ); $i <= $c; $i++ ) {
			$same = $i < $c && null !== $starts[ $i ] && null !== $starts[ $i - 1 ] && '' !== $starts[ $i ][0] && $starts[ $i ][0] === $starts[ $i - 1 ][0];
			if ( $same ) { $run++; continue; }
			if ( $run >= 3 ) { $runs++; if ( '' === $word ) $word = $starts[ $i - 1 ][1]; }
			$run = 1;
		}
		$checks[] = self::check( 'repeated_starts', 'Comienzos variados', $runs ? 'warn' : 'pass', $runs
			? sprintf( '%d %s de tres o más oraciones seguidas empiezan igual, por ejemplo «%s». Cambia el comienzo de alguna para que no suene repetitivo.', $runs, self::plural( $runs, 'grupo', 'grupos' ), $word )
			: 'No hay tres oraciones seguidas que empiecen igual.' );

		// Subtítulos.
		$longest = max( $sections );
		if ( $total <= self::SECTION ) $sub = array( 'pass', 'El texto es corto: no necesita subtítulos.' );
		elseif ( ! $headings ) $sub = array( 'fail', sprintf( 'Son %d palabras sin ningún subtítulo. Pon uno (H2 o H3) cada %d palabras más o menos: así se encuentra lo que se busca.', $total, self::SECTION ) );
		elseif ( $longest > self::SECTION ) $sub = array( 'warn', sprintf( 'Una sección tiene %d palabras sin subtítulo. Pon otro subtítulo para partirla (uno cada %d palabras más o menos).', $longest, self::SECTION ) );
		else $sub = array( 'pass', sprintf( 'Hay un subtítulo cada %d palabras o menos.', self::SECTION ) );
		$checks[] = self::check( 'subheading_distribution', 'Subtítulos repartidos', $sub[0], $sub[1] );

		// Índice.
		$level = self::level( (float) $index );
		$checks[] = self::check( 'reading_ease', 'Facilidad de lectura', $index >= 55 ? 'pass' : ( $index >= 40 ? 'warn' : 'fail' ), sprintf( 'Índice %s de 100: %s (%s). %s', number_format( (float) $index, 0 ), $level['label'], $level['reader'], $index >= 55 ? 'Bien para la web.' : 'Usa oraciones más cortas y palabras más sencillas.' ) );

		$points = 0; $graded = 0;
		foreach ( $checks as $c ) { if ( 'info' === $c['status'] ) continue; $graded++; $points += 'pass' === $c['status'] ? 1 : ( 'warn' === $c['status'] ? 0.5 : 0 ); }
		$out['score']  = $graded ? (int) round( 100 * $points / $graded ) : null;
		$out['checks'] = $checks;
		$out['stats']  = array( 'words' => $total, 'sentences' => $n, 'syllables' => $syl, 'words_per_sentence' => $n ? round( $words_in / $n, 1 ) : 0, 'syllables_per_word' => $letters ? round( $syl / $letters, 2 ) : 0, 'index' => null === $index ? null : round( $index, 1 ), 'level' => $level['label'], 'passive' => $passive, 'se_passive' => $se, 'long_sentences' => $long, 'headings' => $headings );
		return $out;
	}
}
