<?php
/**
 * Prueba estática de marca (cero rastro, pedido del dueño del 2026-12-03): los textos del PHP de un plugin o del tema
 * que el cliente o un visitante puede ver no nombran los plugins ni los temas de referencia.
 *
 * Lee cada .php con token_get_all() (sin ejecutarlo): sólo cuentan las cadenas y el HTML en línea, nunca los
 * comentarios. Un nombre de referencia escrito como se ve en un texto (con mayúsculas: «Elementor», «Rank Math»,
 * «Site Kit»…) cuenta como palabra, también solo o dentro de HTML; dentro de un identificador interno
 * (`elementor/frontend/after_render`, `_elementor_data`, `rank_math_title`, `\\Elementor\\Plugin`, `X-LiteSpeed-Cache`) no,
 * porque nadie lo ve sin abrir el código o la base de datos.
 *
 * Cada aparición tiene que estar en la lista de permitidas de la prueba con su motivo (una pantalla que sólo sale
 * con datos de ese plugin, un aviso de licencia…); una permitida que ya no se usa hace fallar la prueba, para que la
 * lista no envejezca.
 */

/** Nombres de referencia tal como se escriben en un texto visible. */
function brand_static_names() {
	return '/\bElementor\b|Element ?Pack|BdThemes|bdthemes|Prime ?Slider|PRO Elements|Pro Elements|ProElements|\bHello(?: Elementor| Biz| Commerce| Theme)?\b|\bPorto\b|Rank ?Math|\bYoast\b|SEOPress|Site ?Kit|Custom Code|LiteSpeed|Backuply|UpdraftPlus|Woo(?:Commerce)? Subscriptions/';
}

/** brand_static_names() como palabras sueltas: sin letras, cifras, `_`, `-`, `\\`, `/` ni `$` pegados. */
function brand_static_names_as_words() {
	return '/(?<![\\\\\/_$A-Za-z0-9-])(?:' . substr( brand_static_names(), 1, -1 ) . ')(?![\\\\_A-Za-z0-9-])/';
}

/** Archivos .php de $dir (recursivo), sin las carpetas que no se empaquetan o no son del producto. */
function brand_static_files( $dir, array $skip = array() ) {
	$out = array();
	$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = str_replace( '\\', '/', $file->getPathname() );
		if ( '.php' !== substr( $path, -4 ) ) continue;
		$rel = substr( $path, strlen( rtrim( $dir, '/' ) ) + 1 );
		foreach ( $skip as $re ) if ( preg_match( $re, $rel ) ) continue 2;
		$out[] = $rel;
	}
	sort( $out );
	return $out;
}

/**
 * Apariciones: [ archivo relativo, línea, nombre, texto ] de cada cadena o HTML en línea con un nombre de referencia.
 */
function brand_static_hits( $dir, array $skip = array() ) {
	$hits = array();
	foreach ( brand_static_files( $dir, $skip ) as $rel ) {
		$tokens = token_get_all( (string) file_get_contents( $dir . '/' . $rel ) );
		foreach ( $tokens as $t ) {
			if ( ! is_array( $t ) || ! in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) continue;
			// Un nombre como palabra: también solo ('Yoast'), en una etiqueta ('<th>Elementor</th>') o pegado a una
			// puntuación; no dentro de un identificador (`\\Elementor\\Plugin`, `X-LiteSpeed-Cache`, `Foo_RankMath_Bar`).
			if ( preg_match_all( brand_static_names_as_words(), $t[1], $m ) ) {
				foreach ( array_unique( $m[0] ) as $name ) $hits[] = array( $rel, $t[2], $name, $t[1] );
			}
		}
	}
	return $hits;
}

/**
 * Corre la prueba: $allow = [ [ regex del archivo, regex del texto (o null: cualquiera), motivo ], … ]. Devuelve la
 * lista de fallas (vacía si todo está bien).
 */
function brand_static_check( $dir, array $allow, array $skip = array() ) {
	$fails = array();
	$used  = array_fill( 0, count( $allow ), 0 );
	foreach ( $allow as $i => $a ) if ( empty( $a[2] ) ) $fails[] = 'Permitida sin motivo: ' . json_encode( $a );
	foreach ( brand_static_hits( $dir, $skip ) as $hit ) {
		list( $rel, $line, $name, $text ) = $hit;
		$ok = false;
		foreach ( $allow as $i => $a ) {
			if ( preg_match( $a[0], $rel ) && ( null === $a[1] || preg_match( $a[1], $text ) ) ) { $used[ $i ]++; $ok = true; break; }
		}
		if ( ! $ok ) $fails[] = sprintf( '%s:%d nombra «%s» en un texto visible: %s', $rel, $line, $name, trim( mb_substr( preg_replace( '/\s+/', ' ', $text ), 0, 160 ) ) );
	}
	foreach ( $allow as $i => $a ) if ( ! $used[ $i ] ) $fails[] = 'Permitida que ya no se usa (quitarla): ' . $a[0] . ( null === $a[1] ? '' : ' · ' . $a[1] );
	return $fails;
}
