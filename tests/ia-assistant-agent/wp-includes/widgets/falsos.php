<?php
/**
 * Widgets como los de WordPress (viven en wp-includes/widgets, y por eso su update() se puede probar antes de confirmar).
 * Los de complementos van en la prueba.
 */
class Fake_Widget { public $id_base; public $name; public function __construct( $base, $name ) { $this->id_base = $base; $this->name = $name; } }
class Fake_Recent extends Fake_Widget { public function update( $new, $old ) { $i = $old; $i['title'] = sanitize_text_field( $new['title'] ); $i['number'] = max( 1, (int) $new['number'] ); $i['show_date'] = isset( $new['show_date'] ) ? (bool) $new['show_date'] : false; return $i; } }
class Fake_Search extends Fake_Widget { public function update( $new, $old ) { $i = $old; $i['title'] = sanitize_text_field( $new['title'] ?? '' ); return $i; } }
class Fake_Text extends Fake_Widget { public function update( $new, $old ) { $i = array_merge( array( 'title' => '', 'text' => '' ), $old ); $i['title'] = sanitize_text_field( $new['title'] ?? '' ); $i['text'] = wp_kses_post( $new['text'] ?? '' ); $i['filter'] = ! empty( $new['filter'] ); $i['visual'] = ! empty( $new['visual'] ); return $i; } }
// El de HTML: a quien puede publicar cualquier HTML le deja el código.
class Fake_Html extends Fake_Widget { public function update( $new, $old ) { return array( 'title' => sanitize_text_field( $new['title'] ?? '' ), 'content' => (string) ( $new['content'] ?? '' ) ); } }
// El de noticias: si la dirección es otra, va a buscarla.
class Fake_Rss extends Fake_Widget {
	public function update( $new, $old ) {
		$error = false;
		if ( isset( $new['url'] ) && ( ! isset( $old['url'] ) || $new['url'] !== $old['url'] ) ) {
			$GLOBALS['fetched'][] = $new['url'];
			$error = false !== strpos( $new['url'], 'roto' ) ? 'No respondió' : false;
		}
		return array( 'title' => sanitize_text_field( $new['title'] ?? '' ), 'url' => (string) ( $new['url'] ?? '' ), 'items' => max( 1, (int) ( $new['items'] ?? 10 ) ), 'error' => $error );
	}
}
