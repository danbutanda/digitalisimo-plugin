<?php
/**
 * parse_blocks() y serialize_blocks() para las pruebas sin WordPress: lo que hace el analizador del núcleo con marcado
 * bien y mal formado (bloques anidados, bloques vacíos `/-->`, atributos en JSON, texto suelto entre bloques, un
 * bloque sin cerrar se cierra al final del documento) y el escritor del núcleo (sin `core/`, atributos con `--`, `<`,
 * `>`, `&` y `\"` escapados). La pasada real en Playground usa los del núcleo.
 */
function digi_test_block( $name, array $attrs, array $inner, $html, array $content ) {
	return array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => $inner, 'innerHTML' => $html, 'innerContent' => $content );
}
function parse_blocks( $content ) {
	$content = (string) $content;
	$re      = '/<!--\s+(\/)?wp:([a-z][a-z0-9_-]*\/)?([a-z][a-z0-9_-]*)\s+(\{(?:(?:[^}]+|\}+(?=\})|(?!\}\s+\/?-->).)*+)?\}\s+)?(\/)?-->/s';
	$out     = array();
	$stack   = array();
	$pos     = 0;
	$free    = function ( $text ) use ( &$out, &$stack ) {
		if ( '' === $text ) return;
		if ( $stack ) {
			$top                    = count( $stack ) - 1;
			$stack[ $top ]['html'] .= $text;
			$stack[ $top ]['content'][] = $text;
		} else {
			$out[] = digi_test_block( null, array(), array(), $text, array( $text ) );
		}
	};
	$push    = function ( array $block ) use ( &$out, &$stack ) {
		if ( $stack ) {
			$top                         = count( $stack ) - 1;
			$stack[ $top ]['inner'][]    = $block;
			$stack[ $top ]['content'][]  = null;
		} else {
			$out[] = $block;
		}
	};
	while ( preg_match( $re, $content, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$start  = $m[0][1];
		$closer = isset( $m[1] ) && '' !== $m[1][0];
		$name   = ( isset( $m[2] ) && '' !== $m[2][0] ? $m[2][0] : 'core/' ) . $m[3][0];
		$attrs  = isset( $m[4] ) && '' !== trim( $m[4][0] ) ? json_decode( $m[4][0], true ) : array();
		$void   = isset( $m[5] ) && '' !== $m[5][0];
		$free( substr( $content, $pos, $start - $pos ) );
		$pos = $start + strlen( $m[0][0] );
		if ( $void ) {
			$push( digi_test_block( $name, is_array( $attrs ) ? $attrs : array(), array(), '', array() ) );
		} elseif ( ! $closer ) {
			$stack[] = array( 'name' => $name, 'attrs' => is_array( $attrs ) ? $attrs : array(), 'inner' => array(), 'html' => '', 'content' => array() );
		} elseif ( $stack ) {
			// Un cierre que no es el del bloque abierto: el núcleo cierra igual el de arriba.
			$top = array_pop( $stack );
			$push( digi_test_block( $top['name'], $top['attrs'], $top['inner'], $top['html'], $top['content'] ) );
		} else {
			$free( $m[0][0] );
		}
	}
	$free( substr( $content, $pos ) );
	while ( $stack ) {
		$top = array_pop( $stack );
		$push( digi_test_block( $top['name'], $top['attrs'], $top['inner'], $top['html'], $top['content'] ) );
	}
	return $out;
}
function serialize_block( $block ) {
	$body = '';
	$i    = 0;
	foreach ( $block['innerContent'] as $chunk ) {
		$body .= is_string( $chunk ) ? $chunk : serialize_block( $block['innerBlocks'][ $i++ ] );
	}
	if ( null === $block['blockName'] ) {
		return $body;
	}
	$name  = 0 === strpos( $block['blockName'], 'core/' ) ? substr( $block['blockName'], 5 ) : $block['blockName'];
	$attrs = '';
	if ( ! empty( $block['attrs'] ) ) {
		$attrs = json_encode( $block['attrs'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$attrs = str_replace( array( '--', '<', '>', '&', '\\"' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), $attrs ) . ' ';
	}
	return '' === $body ? '<!-- wp:' . $name . ' ' . $attrs . '/-->' : '<!-- wp:' . $name . ' ' . $attrs . '-->' . $body . '<!-- /wp:' . $name . ' -->';
}
function serialize_blocks( $blocks ) { return implode( '', array_map( 'serialize_block', $blocks ) ); }
function has_blocks( $content ) { return false !== strpos( (string) $content, '<!-- wp:' ); }
