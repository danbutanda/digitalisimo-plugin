<?php
/**
 * IA Tools · el Asistente maneja la biblioteca de medios (`digitalisimo-ia/content-media`; mandato del dueño del
 * 2026-12-27, D-0072). Sin WordPress (archivos de verdad con GD en una carpeta temporal) y con el modelo simulado:
 *   M1  viaja a pedido; list filtra por nombre, tipo y fechas (los pide a WordPress), y lo que no vale se rechaza;
 *   M2  list con «sin usar», peso mínimo y orden por peso; get da los detalles y dónde se usa;
 *   M3  por nombre: uno, varios (dice cuáles) o ninguno; por número;
 *   M4  update de leyenda y descripción: tarjeta con el antes y el después, nada antes del «Sí», lo igual no cambia nada,
 *       título y texto alternativo se mandan a su herramienta, deshacer lo regresa y se niega si alguien cambió después;
 *   M5  delete: la tarjeta dice dónde se usa, no se puede deshacer y pide casilla; nada antes del «Sí»; borra el archivo
 *       y sus tamaños; varios de una vez; si falta uno no borra ninguno; por el MCP, en dos pasos;
 *   M6  replace: mismo tipo, conserva el adjunto y sus direcciones (también las de tamaños que ya no se generan), el
 *       nuevo se queda; deshacer deja cada archivo y cada dato byte a byte como estaba; otro tipo o él mismo, no;
 *   M7  la tarjeta va sellada: si el archivo cambió entre la tarjeta y el «Sí», no se escribe; deshacer se niega si
 *       alguien cambió después; un reemplazo cortado a medias se regresa desde su copia;
 *   M8  edit_image: girar, voltear y recortar como el editor de WordPress (archivo nuevo, el original se queda);
 *       deshacer deja todo idéntico; lo que no vale se rechaza; un sitio que escribe encima lo dice y pide casilla;
 *   M9  permisos y el prefijo de sus errores;
 *   M10 con la papelera de medios encendida, borrar manda a la papelera y se puede deshacer.
 * Falla con el código de 91306381 (la herramienta no existe). Uso: php tests/ia-assistant-contenido-medios.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
foreach ( array( 'image-files', 'content-media' ) as $part ) {
	if ( file_exists( $root . 'class-digitalisimo-ai-' . $part . '.php' ) ) require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
}
check( function_exists( 'imagecreatetruecolor' ), 'PHP necesita GD para esta prueba' );
define( 'UPLOADS', sys_get_temp_dir() . '/ia-medios-' . getmypid() . '-' . mt_rand() );
define( 'DIR', UPLOADS . '/2026/03/' );
mkdir( DIR, 0777, true );

function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => UPLOADS, 'path' => rtrim( DIR, '/' ), 'baseurl' => 'https://sitio.test/wp-content/uploads' ); }
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0777, true ); }
function wp_basename( $p ) { return basename( (string) $p ); }
function wp_delete_file( $f ) { $f = apply_filters( 'wp_delete_file', $f ); if ( $f && is_file( $f ) ) unlink( $f ); }
if ( ! function_exists( 'remove_filter' ) ) { function remove_filter( $h, $cb, $p = 10 ) { $GLOBALS['hooks'][ $h ] = array_values( array_filter( $GLOBALS['hooks'][ $h ] ?? array(), function ( $c ) use ( $cb ) { return $c !== $cb; } ) ); return true; } }
function rel_upload( $path ) { return ltrim( substr( $path, strlen( UPLOADS ) ), '/' ); }
function get_attached_file( $id, $unfiltered = false ) { $rel = (string) get_post_meta( (int) $id, '_wp_attached_file', true ); return '' === $rel ? '' : UPLOADS . '/' . $rel; }
function update_attached_file( $id, $file ) { return update_post_meta( (int) $id, '_wp_attached_file', rel_upload( $file ) ); }
function wp_get_attachment_url( $id ) { return 'https://sitio.test/wp-content/uploads/' . get_post_meta( (int) $id, '_wp_attached_file', true ); }
function wp_get_attachment_metadata( $id, $unfiltered = false ) { $m = get_post_meta( (int) $id, '_wp_attachment_metadata', true ); return is_array( $m ) ? $m : false; }
function wp_update_attachment_metadata( $id, $m ) { $GLOBALS['meta'][ (int) $id ]['_wp_attachment_metadata'] = $m; return true; }
function wp_attachment_is_image( $id ) { return 0 === strpos( (string) ( $GLOBALS['posts'][ (int) $id ]->post_mime_type ?? '' ), 'image/' ); }
function wp_get_original_image_path( $id, $unfiltered = false ) { $m = wp_get_attachment_metadata( $id ); return empty( $m['original_image'] ) ? get_attached_file( $id ) : dirname( get_attached_file( $id ) ) . '/' . $m['original_image']; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; }
function sanitize_post_field( $field, $value, $id, $context ) { return current_user_can( 'unfiltered_html' ) ? $value : preg_replace( array( '#<script\b.*?</script>#is', '#<[a-z0-9]+[.@][^>]*>#i' ), '', (string) $value ); }
function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) return $err ? new WP_Error( 'db', 'No.' ) : 0;
	foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $id ]->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	return $id;
}
function wp_trash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'trash'; return $GLOBALS['posts'][ $id ]; }
function wp_untrash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'inherit'; return $GLOBALS['posts'][ $id ]; }
function wp_delete_attachment( $id, $force = false ) {
	$GLOBALS['deleted_forced'][ (int) $id ] = $force;
	$main = get_attached_file( $id ); $m = wp_get_attachment_metadata( $id );
	foreach ( (array) ( $m['sizes'] ?? array() ) as $s ) wp_delete_file( dirname( $main ) . '/' . $s['file'] );
	foreach ( (array) get_post_meta( (int) $id, '_wp_attachment_backup_sizes', true ) as $s ) if ( ! empty( $s['file'] ) ) wp_delete_file( dirname( $main ) . '/' . $s['file'] );
	if ( ! empty( $m['original_image'] ) ) wp_delete_file( dirname( $main ) . '/' . $m['original_image'] );
	wp_delete_file( $main );
	return wp_delete_post( (int) $id, true );
}
/** El editor de imágenes de WordPress con GD (como WP_Image_Editor_GD): no agranda, gira contra el reloj. */
class Fake_Image_Editor {
	public $img;
	public function __construct( $f ) { $this->img = imagecreatefromstring( file_get_contents( $f ) ); }
	public function get_size() { return array( 'width' => imagesx( $this->img ), 'height' => imagesy( $this->img ) ); }
	public function resize( $w, $h, $crop = false ) {
		$sw = imagesx( $this->img ); $sh = imagesy( $this->img );
		if ( $crop ) {
			if ( $sw < $w || $sh < $h || ( $sw === $w && $sh === $h ) ) return new WP_Error( 'error_getting_dimensions', 'No.' );
			$r = max( $w / $sw, $h / $sh ); $cw = (int) round( $w / $r ); $ch = (int) round( $h / $r );
			return $this->crop( (int) ( ( $sw - $cw ) / 2 ), (int) ( ( $sh - $ch ) / 2 ), $cw, $ch, $w, $h );
		}
		if ( $sw <= $w ) return new WP_Error( 'error_getting_dimensions', 'No.' );
		$this->img = imagescale( $this->img, $w, (int) round( $sh * $w / $sw ) );
		return true;
	}
	public function crop( $x, $y, $w, $h, $dw = null, $dh = null ) { $out = imagecreatetruecolor( $dw ?: $w, $dh ?: $h ); imagecopyresampled( $out, $this->img, 0, 0, $x, $y, $dw ?: $w, $dh ?: $h, $w, $h ); $this->img = $out; return true; }
	public function rotate( $angle ) { $this->img = imagerotate( $this->img, $angle, 0 ); return true; }
	public function flip( $horz, $vert ) { imageflip( $this->img, $horz ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL ); return true; }
	public function save( $out ) {
		'png' === strtolower( pathinfo( $out, PATHINFO_EXTENSION ) ) ? imagepng( $this->img, $out ) : imagejpeg( $this->img, $out, 85 );
		return array( 'path' => $out, 'file' => basename( $out ), 'width' => imagesx( $this->img ), 'height' => imagesy( $this->img ) );
	}
}
function wp_get_image_editor( $file ) { return is_file( $file ) && @getimagesize( $file ) ? new Fake_Image_Editor( $file ) : new WP_Error( 'image_no_editor', 'Sin editor.' ); }
/** Como WordPress, en chico: más de 600 de ancho se escala («-scaled», guarda el original); miniatura y mediana. */
function wp_generate_attachment_metadata( $id, $file ) {
	if ( ! wp_attachment_is_image( $id ) ) return array( 'filesize' => filesize( $file ) );
	if ( ! empty( $GLOBALS['al_generar'] ) ) { $f = $GLOBALS['al_generar']; $GLOBALS['al_generar'] = null; $f(); }
	list( $w, $h ) = getimagesize( $file );
	$dir = dirname( $file ) . '/'; $name = pathinfo( $file, PATHINFO_FILENAME ); $ext = pathinfo( $file, PATHINFO_EXTENSION );
	$meta = array( 'width' => $w, 'height' => $h, 'file' => rel_upload( $file ), 'filesize' => filesize( $file ), 'sizes' => array() );
	if ( $w > 600 ) {
		$e = new Fake_Image_Editor( $file ); $e->resize( 600, 0 ); $s = $e->save( $dir . $name . '-scaled.' . $ext );
		$meta = array_merge( $meta, array( 'width' => $s['width'], 'height' => $s['height'], 'file' => rel_upload( $s['path'] ), 'filesize' => filesize( $s['path'] ), 'original_image' => basename( $file ) ) );
		update_attached_file( $id, $s['path'] );
	}
	foreach ( array( 'thumbnail' => array( 150, 150, true ), 'medium' => array( 300, 0, false ) ) as $size => $want ) {
		$e = new Fake_Image_Editor( $file );
		if ( true !== $e->resize( $want[0], $want[1], $want[2] ) ) continue;
		$dim = $e->get_size();
		$s   = $e->save( $dir . $name . '-' . $dim['width'] . 'x' . $dim['height'] . '.' . $ext );
		$meta['sizes'][ $size ] = array( 'file' => $s['file'], 'width' => $s['width'], 'height' => $s['height'] );
	}
	return $meta;
}
/** Como wp_save_image() del núcleo: lo pedido viene en la petición; archivo nuevo «-e…» y copias de antes anotadas. */
function wp_save_image( $id ) {
	$GLOBALS['saved'] = array( 'history' => json_decode( wp_unslash( $_REQUEST['history'] ?? '' ), true ), 'target' => $_REQUEST['target'] ?? null );
	$ret = new stdClass();
	if ( ! empty( $GLOBALS['save_fails'] ) ) { $ret->error = 'No.'; return $ret; }
	$path = get_attached_file( $id ); $img = new Fake_Image_Editor( $path );
	foreach ( json_decode( wp_unslash( $_REQUEST['history'] ) ) as $c ) {
		if ( isset( $c->r ) ) $img->rotate( $c->r );
		elseif ( isset( $c->f ) ) $img->flip( 0 !== ( $c->f & 1 ), 0 !== ( $c->f & 2 ) );
		elseif ( isset( $c->c ) ) { $s = isset( $c->c->r ) ? $c->c->r : 7; $img->crop( (int) ( $c->c->x * $s ), (int) ( $c->c->y * $s ), (int) ( $c->c->w * $s ), (int) ( $c->c->h * $s ) ); }
	}
	$meta = wp_get_attachment_metadata( $id ); $back = get_post_meta( $id, '_wp_attachment_backup_sizes', true ); $back = is_array( $back ) ? $back : array();
	$dir  = dirname( $path ) . '/'; $ext = pathinfo( $path, PATHINFO_EXTENSION ); $name = preg_replace( '/-e([0-9]+)$/', '', pathinfo( $path, PATHINFO_FILENAME ) );
	$n    = 1700000000000 + ( $GLOBALS['edit_n'] = ( $GLOBALS['edit_n'] ?? 0 ) + 1 );
	$over = ! empty( $GLOBALS['overwrite'] ) && isset( $back['full-orig'] ) && $back['full-orig']['file'] !== basename( $path );
	$new  = $over ? $path : $dir . $name . '-e' . $n . '.' . $ext;
	$img->save( $new );
	if ( ! $over ) $back[ isset( $back['full-orig'] ) ? 'full-' . $n : 'full-orig' ] = array( 'width' => $meta['width'], 'height' => $meta['height'], 'file' => basename( $path ) );
	update_attached_file( $id, $new );
	$size = $img->get_size();
	$meta = array_merge( $meta, array( 'file' => rel_upload( $new ), 'width' => $size['width'], 'height' => $size['height'] ) );
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $k => $row ) if ( ! $over ) $back[ isset( $back[ $k . '-orig' ] ) ? $k . '-' . $n : $k . '-orig' ] = $row;
	$meta['sizes'] = array();
	$e = new Fake_Image_Editor( $new );
	if ( true === $e->resize( 150, 150, true ) ) { $s = $e->save( $dir . pathinfo( $new, PATHINFO_FILENAME ) . '-150x150.' . $ext ); $meta['sizes']['thumbnail'] = array( 'file' => $s['file'], 'width' => 150, 'height' => 150 ); }
	wp_update_attachment_metadata( $id, $meta );
	update_post_meta( $id, '_wp_attachment_backup_sizes', $back );
	$ret->msg = 'ok';
	return $ret;
}
require __DIR__ . '/ia-assistant-agent/usos.php';

/** Un archivo de verdad en la carpeta de subidas y su adjunto. Las imágenes llevan una esquina marcada. */
function adjunto( $file, $title, $w = 0, $h = 0, $date = '2026-03-05 10:30:00' ) {
	$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$mime = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf' )[ $ext ];
	if ( 'pdf' === $ext ) {
		file_put_contents( DIR . $file, '%PDF-1.4 ' . str_repeat( $title . ' ', $w ?: 10 ) );
	} else {
		$img = imagecreatetruecolor( $w, $h );
		imagefill( $img, 0, 0, imagecolorallocate( $img, 20, 60, 200 ) );
		imagefilledrectangle( $img, 0, 0, (int) ( $w / 4 ), (int) ( $h / 4 ), imagecolorallocate( $img, 255, 0, 0 ) );
		for ( $i = 0; $w >= 100 && $i < $w; $i += 7 ) imageline( $img, $i, 0, $w - $i, $h, imagecolorallocate( $img, ( $i * 3 + strlen( $title ) * 31 ) % 255, 200, 90 ) );
		'png' === $ext ? imagepng( $img, DIR . $file ) : imagejpeg( $img, DIR . $file, 90 );
	}
	$id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => $title, 'post_content' => '', 'post_excerpt' => '', 'post_mime_type' => $mime, 'post_date' => $date, 'post_parent' => 0, 'post_author' => 1 ) );
	update_attached_file( $id, DIR . $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, DIR . $file ) );
	return $id;
}
/** Todos los archivos de la carpeta de subidas (sin las copias para deshacer) con su huella, y los datos del adjunto. */
function foto_de_todo( $id ) {
	$out = array();
	foreach ( glob( DIR . '*' ) as $f ) $out[ basename( $f ) ] = md5_file( $f );
	ksort( $out );
	return array( $out, $GLOBALS['meta'][ $id ] ?? null, (array) ( $GLOBALS['posts'][ $id ] ?? null ) );
}
function color_en( $file, $x, $y ) { $img = imagecreatefromstring( file_get_contents( $file ) ); $c = imagecolorsforindex( $img, imagecolorat( $img, $x, $y ) ); return $c['red'] > 180 && $c['green'] < 90 && $c['blue'] < 90 ? 'rojo' : 'otro'; }

$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'upload_files', 'edit_pages', 'unfiltered_html' ) );
$GLOBALS['users'][2]['caps'] = array_merge( $GLOBALS['users'][2]['caps'], array( 'upload_files' ) );
$fachada   = adjunto( 'fachada.jpg', 'Fachada', 300, 200, '2026-01-10 09:00:00' );
$mostrador = adjunto( 'mostrador.jpg', 'Mostrador', 300, 200, '2026-02-10 09:00:00' );
$bodega    = adjunto( 'bodega-grande.jpg', 'Bodega', 900, 600, '2026-03-01 09:00:00' );
$nueva     = adjunto( 'nueva-fachada.jpg', 'Fachada nueva', 400, 300, '2026-03-02 09:00:00' );
$precios   = adjunto( 'lista-de-precios.pdf', 'Lista de precios', 400 );
$catalogo  = adjunto( 'catalogo.pdf', 'Catálogo', 30 );
$manual    = adjunto( 'manual.pdf', 'Manual', 20 );
$marca     = adjunto( 'marca.png', 'Marca', 40, 20 );
$equipo_a  = adjunto( 'equipo.jpg', 'Equipo de ventas', 200, 160 );
$equipo_b  = adjunto( 'equipo-taller.jpg', 'Equipo del taller', 200, 160 );
$mk        = function ( array $d ) { return wp_insert_post( array_merge( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_author' => 1 ), $d ) ); };
$nos       = $mk( array( 'post_title' => 'Nosotros', 'post_content' => '<p>Somos una ferretería de barrio.</p><img src="https://sitio.test/wp-content/uploads/2026/03/fachada-150x150.jpg" alt="">' ) );
$nota      = $mk( array( 'post_type' => 'post', 'post_title' => 'Abrimos sucursal', 'post_content' => '<p>Te esperamos.</p>' ) );
$serv      = $mk( array( 'post_title' => 'Servicios', 'post_content' => '<img src="https://sitio.test/wp-content/uploads/2026/03/bodega-grande-scaled.jpg"><img src="https://sitio.test/wp-content/uploads/2026/03/bodega-grande-300x200.jpg">' ) );
$GLOBALS['meta'][ $nota ]['_thumbnail_id'] = (string) $fachada;
$GLOBALS['meta'][ $fachada ]['_wp_attachment_image_alt'] = 'La fachada de la ferretería';
Digitalisimo_AI_Assistant_Ability::register();
$NAME  = 'digitalisimo-ia-content-media';
$AB    = 'digitalisimo-ia/content-media';
$T     = 'Digitalisimo_AI_Assistant_Tools';
$P     = function ( $id ) { return $GLOBALS['posts'][ $id ] ?? null; };
$fail  = function ( array $ev ) { return ! t_card( $ev ) && 'ok' !== ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ); };
$said  = function () { return t_json( t_sent() ); };
$go    = function ( array $input ) use ( $NAME ) { $ev = t_ask( $NAME, $input ); return t_card( $ev ) ? t_yes( $ev ) : array(); };
$fresh = function () { if ( class_exists( 'Digitalisimo_AI_Image_Files' ) ) Digitalisimo_AI_Image_Files::forget(); };
$amd   = function ( $id ) { return $GLOBALS['meta'][ $id ]['_wp_attachment_metadata'] ?? array(); };
$afile = function ( $id ) { return (string) ( $GLOBALS['meta'][ $id ]['_wp_attached_file'] ?? '' ); };

/* ---------------- M1 ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'contenido' ) )[ $AB ] ) && in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'M1: existe, viaja sólo a pedido y el MCP la ofrece' );
check( array( 'contenido' ) === $T::asked_groups( 'enséñame mi biblioteca de medios' ) && array( 'contenido' ) === $T::asked_groups( '¿qué fotos tengo sin usar?' ) && array( 'contenido' ) === $T::asked_groups( 'reemplaza la foto de la fachada' ), 'M1: pedir la biblioteca, lo sin usar o un reemplazo trae el grupo: ' . t_json( $T::asked_groups( 'reemplaza la foto de la fachada' ) ) );
$GLOBALS['get_posts_args'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'list', 'search' => 'fachada', 'type' => 'imagen', 'after' => '2026-01-01', 'before' => '2026-03-31', 'order' => 'name' ), '¿qué imágenes de la fachada tengo?' );
$args = array_values( array_filter( $GLOBALS['get_posts_args'], function ( $a ) { return 'attachment' === ( $a['post_type'] ?? '' ); } ) )[0] ?? array();
$rows = t_sent()['datos']['archivos'] ?? array();
check( ! t_card( $ev ) && 'fachada' === ( $args['s'] ?? '' ) && 'image' === ( $args['post_mime_type'] ?? '' ) && 'inherit' === $args['post_status'] && array( array( 'after' => '2026-01-01 00:00:00', 'before' => '2026-03-31 23:59:59', 'inclusive' => true ) ) === ( $args['date_query'] ?? null ) && 'title' === $args['orderby'] && 'ASC' === $args['order'], 'M1: list le pide a WordPress el nombre, el tipo, las fechas y el orden: ' . t_json( $args ) );
$row = array_values( array_filter( $rows, function ( $r ) use ( $fachada ) { return $fachada === $r['media_id']; } ) )[0] ?? array();
check( array( 'media_id', 'titulo', 'archivo', 'tipo', 'kb', 'fecha', 'medidas', 'texto_alternativo' ) === array_keys( $row ) && 'fachada.jpg' === $row['archivo'] && 'image/jpeg' === $row['tipo'] && '300 × 200' === $row['medidas'] && $row['kb'] > 0 && '2026-01-10' === $row['fecha'] && 'La fachada de la ferretería' === $row['texto_alternativo'], 'M1: cada fila trae lo que hace falta para elegir: ' . t_json( $row ) );
$GLOBALS['get_posts_args'] = array();
t_ask( $NAME, array( 'action' => 'list', 'type' => 'document', 'page' => 2, 'limit' => 5 ) );
$args = array_values( array_filter( $GLOBALS['get_posts_args'], function ( $a ) { return 'attachment' === ( $a['post_type'] ?? '' ); } ) )[0] ?? array();
check( array( 'application', 'text' ) === ( $args['post_mime_type'] ?? null ) && 6 === $args['posts_per_page'] && 5 === $args['offset'], 'M1: documentos y páginas: ' . t_json( $args ) );
$GLOBALS['digi_sin_esquema'] = true; // WordPress ya rechaza estas entradas; aquí, lo que contesta la herramienta.
foreach ( array(
	'un tipo que no existe'  => array( array( 'action' => 'list', 'type' => 'planos' ), 'image, video, audio o document' ),
	'un orden que no existe' => array( array( 'action' => 'list', 'order' => 'color' ), 'date, size o name' ),
	'una fecha mal escrita'  => array( array( 'action' => 'list', 'after' => 'ayer' ), 'AAAA-MM-DD' ),
	'una clave desconocida'  => array( array( 'action' => 'list', 'autor' => 'ana' ), '«autor»' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ), 'M1: ' . $what . ' se rechaza diciendo lo que vale: ' . $said() );
}
$GLOBALS['digi_sin_esquema'] = false;
$ev = t_ask( $NAME, array( 'action' => 'options' ) );
$op = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && false !== strpos( $op['en_otra'] ?? '', 'image_text' ) && false !== strpos( $op['no_se_puede'] ?? '', 'dirección de internet' ) && false !== strpos( $op['edit_image'] ?? '', 'rotate' ), 'M1: options dice qué vale, qué va en otra herramienta y qué no se puede: ' . t_json( $op ) );

/* ---------------- M2 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'list', 'unused' => true ), '¿qué archivos no uso?' );
$sent = t_sent()['datos'] ?? array();
$ids  = array_column( $sent['archivos'] ?? array(), 'media_id' );
sort( $ids );
$want = array( $mostrador, $nueva, $marca, $equipo_a, $equipo_b, $precios, $catalogo, $manual );
sort( $want );
check( ! t_card( $ev ) && $want === $ids && false !== strpos( $sent['nota'] ?? '', 'no encontré en uso' ) && false !== strpos( $sent['nota'] ?? '', 'lugares que no puedo ver' ), 'M2: sin usar deja fuera lo que se usa por su dirección o por su número, y dice su límite: ' . t_json( $sent ) );
$ev   = t_ask( $NAME, array( 'action' => 'list', 'order' => 'size', 'limit' => 2 ) );
$sent = t_sent()['datos'] ?? array();
$kb   = array_column( $sent['archivos'] ?? array(), 'kb' );
check( 2 === count( $kb ) && $kb[0] >= $kb[1] && $nueva === $sent['archivos'][0]['media_id'] && ! empty( $sent['siguiente'] ), 'M2: por peso, lo más pesado primero y avisa que hay más: ' . t_json( $sent ) );
$ev   = t_ask( $NAME, array( 'action' => 'list', 'min_kb' => (int) floor( filesize( DIR . 'nueva-fachada.jpg' ) / 1024 ) ) );
check( array( $nueva ) === array_column( t_sent()['datos']['archivos'] ?? array(), 'media_id' ), 'M2: peso mínimo: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'get', 'media' => 'fachada.jpg' ), '¿dónde uso la foto de la fachada?' );
$sent = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && $fachada === ( $sent['media_id'] ?? 0 ) && 'https://sitio.test/wp-content/uploads/2026/03/fachada.jpg' === $sent['enlace'] && array( 'la página «Nosotros»', 'la entrada «Abrimos sucursal»' ) === $sent['se_usa_en'] && '' === $sent['leyenda'] && false === strpos( t_json( $sent ), '@' ), 'M2: get da los detalles y dónde se usa (por dirección y por número): ' . t_json( $sent ) );
$ev   = t_ask( $NAME, array( 'action' => 'get', 'media_id' => $mostrador ) );
check( array() === ( t_sent()['datos']['se_usa_en'] ?? null ) && 0 === strpos( t_sent()['datos']['nota_usos'] ?? '', 'No encontré dónde se use.' ), 'M2: lo que no se usa lo dice sin asegurar de más: ' . $said() );

/* ---------------- M3 ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'get', 'media' => 'equipo de' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'Equipo de ventas' ) && false !== strpos( $said(), 'Equipo del taller' ) && false !== strpos( $said(), 'cuál' ), 'M3: si coincide con varios dice cuáles y no elige: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'get', 'media' => 'Equipo de ventas' ) );
check( $equipo_a === ( t_sent()['datos']['media_id'] ?? 0 ), 'M3: el nombre exacto gana' );
$ev = t_ask( $NAME, array( 'action' => 'get', 'media' => 'logotipo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'No encontré' ) && false === strpos( $said(), 'Fachada' ), 'M3: lo que no existe lo dice, sin listar toda la biblioteca: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'get', 'media_id' => $nos ) );
check( $fail( $ev ) && false !== strpos( $said(), 'No encontré ese archivo' ), 'M3: un número que no es de la biblioteca no pasa: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'get' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'Falta qué archivo' ), 'M3: sin decir cuál, lo pide' );

/* ---------------- M4 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => 'El mostrador de la tienda.', 'description' => 'Foto tomada en la mañana.' ) ), 'ponle leyenda' );
$card = t_card( $ev );
check( $card && 'Voy a cambiar la imagen «Mostrador»: su leyenda dirá «El mostrador de la tienda.» y su descripción dirá «Foto tomada en la mañana.».' === $card['text'] && t_plain( $card['text'] ) && ! empty( $card['undo'] ) && empty( $card['ack'] ), 'M4: tarjeta en llano con lo que dirá: ' . ( $card['text'] ?? $said() ) );
check( '' === $P( $mostrador )->post_excerpt && '' === $P( $mostrador )->post_content, 'M4: nada antes del «Sí»' );
$r = t_yes( $ev );
check( 'ok' === ( $r['status'] ?? '' ) && 'El mostrador de la tienda.' === $P( $mostrador )->post_excerpt && 'Foto tomada en la mañana.' === $P( $mostrador )->post_content && 'Mostrador' === $P( $mostrador )->post_title, 'M4: se guarda la leyenda y la descripción, y nada más: ' . t_json( $r ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => 'El mostrador de la tienda.' ) ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'M4: lo mismo que ya tiene no cambia nada ni pide permiso: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => '' ) ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar la imagen «Mostrador»: se queda sin leyenda (hoy: «El mostrador de la tienda.»).' === $card['text'], 'M4: quitar la leyenda dice lo que hoy tiene: ' . ( $card['text'] ?? $said() ) );
foreach ( array(
	'el título'            => array( array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'title' => 'Otro' ) ), 'image_text' ),
	'el texto alternativo' => array( array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'alt' => 'x', 'caption' => 'y' ) ), 'image_text' ),
	'un set vacío'         => array( array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array() ), 'caption' ),
	'una clave de más'     => array( array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => 'y' ), 'rotate' => 'left' ), '«rotate»' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ) && 'El mostrador de la tienda.' === $P( $mostrador )->post_excerpt, 'M4: ' . $what . ' no se cambia aquí y lo dice: ' . $said() );
}
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz eso' );
$card = t_card( $ev );
check( $card && 'Voy a dejar la leyenda y la descripción de la imagen «Mostrador» como estaban antes de mi cambio.' === $card['text'], 'M4: la tarjeta de deshacer: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( '' === $P( $mostrador )->post_excerpt && '' === $P( $mostrador )->post_content, 'M4: deshacer deja la leyenda y la descripción como estaban' );
$r = $go( array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => 'Uno.' ) ) );
$P( $mostrador )->post_excerpt = 'Otra persona escribió esto.';
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ) && 'Otra persona escribió esto.' === $P( $mostrador )->post_excerpt, 'M4: deshacer se niega si alguien cambió después: ' . $said() );
$P( $mostrador )->post_excerpt = '';
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'description' => 'Hola <script>alert(1)</script>' ) ) );
check( $fail( $ev ) && '' === $P( $mostrador )->post_content, 'M4: lo que WordPress le quitaría a ese usuario no se guarda a medias: ' . $said() );
$GLOBALS['user'] = 1;

/* ---------------- M5 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'media' => 'Fachada' ), 'borra la foto de la fachada' );
$card = t_card( $ev );
check( $card && 'Voy a borrar para siempre la imagen «Fachada» (archivo fachada.jpg), con todos sus tamaños. Hoy se usa en la página «Nosotros» y la entrada «Abrimos sucursal»: ahí quedará un hueco. La búsqueda no puede asegurar que nadie más lo use. No se puede deshacer.' === $card['text'] && ! empty( $card['ack'] ) && empty( $card['undo'] ) && false !== strpos( $card['ack_label'] ?? '', 'para siempre' ), 'M5: la tarjeta dice dónde se usa, que no se puede deshacer y pide casilla: ' . t_json( $card ?: $said() ) );
check( null !== $P( $fachada ) && is_file( DIR . 'fachada.jpg' ) && is_file( DIR . 'fachada-150x150.jpg' ), 'M5: nada antes del «Sí»' );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'media_id' => $manual ), 'borra el manual' );
$card = t_card( $ev );
check( $card && 'Voy a borrar para siempre el archivo «Manual» (archivo manual.pdf), con todos sus tamaños. No encontré dónde se use, pero la búsqueda no puede asegurar que nadie lo use. No se puede deshacer.' === $card['text'] && ! empty( $card['ack'] ), 'M5: lo que no encontré en uso lo dice sin asegurar de más: ' . ( $card['text'] ?? $said() ) );
$r = t_yes( $ev );
check( 'ok' === ( $r['status'] ?? '' ) && null === $P( $manual ) && ! is_file( DIR . 'manual.pdf' ) && true === ( $GLOBALS['deleted_forced'][ $manual ] ?? null ), 'M5: con el «Sí» se borra el adjunto y su archivo: ' . t_json( $r ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'para siempre' ), 'M5: lo borrado para siempre no se deshace, y lo dice: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'delete', 'ids' => array( $equipo_a, 99999 ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'No borré nada' ) && null !== $P( $equipo_a ), 'M5: si uno de la lista no existe, no se borra ninguno: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'delete', 'ids' => array( $equipo_a ), 'media' => 'Marca' ) );
check( $fail( $ev ) && null !== $P( $equipo_a ) && null !== $P( $marca ), 'M5: la lista va sola, sin otro nombre: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'ids' => array( $equipo_a, $equipo_b ) ), 'borra las dos del equipo' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a borrar para siempre dos archivos de tu biblioteca: la imagen «Equipo de ventas» (archivo equipo.jpg) y la imagen «Equipo del taller» (archivo equipo-taller.jpg). No encontré dónde se usen' ) && false !== strpos( $card['ack_label'], 'estos archivos' ), 'M5: varios de una vez, con cada nombre: ' . ( $card['text'] ?? $said() ) );
$r = t_yes( $ev );
check( 'ok' === ( $r['status'] ?? '' ) && null === $P( $equipo_a ) && null === $P( $equipo_b ) && ! is_file( DIR . 'equipo.jpg' ) && ! is_file( DIR . 'equipo-150x150.jpg' ) && ! is_file( DIR . 'equipo-taller.jpg' ), 'M5: se borran los dos con sus tamaños: ' . t_json( $r ) );
$mcp = function ( array $input ) use ( $AB ) { return wp_get_ability( $AB )->execute( $input ); };
$in  = array( 'action' => 'delete', 'media_id' => $catalogo );
$r1  = $mcp( $in );
check( is_array( $r1 ) && true === ( $r1['needs_confirmation'] ?? null ) && false === ( $r1['done'] ?? null ) && false !== strpos( (string) ( $r1['text'] ?? '' ), 'borrar para siempre el archivo «Catálogo»' ) && null !== $P( $catalogo ) && is_file( DIR . 'catalogo.pdf' ), 'M5: por el MCP, la primera llamada no borra: devuelve el aviso y un código: ' . t_json( is_wp_error( $r1 ) ? $r1->get_error_message() : $r1 ) );
$GLOBALS['meta'][ $nota ]['_thumbnail_id'] = (string) $catalogo;
$fresh();
$r2 = $mcp( $in + array( 'confirm_code' => (string) ( is_array( $r1 ) ? $r1['confirm_code'] ?? '' : '' ) ) );
check( is_wp_error( $r2 ) && null !== $P( $catalogo ), 'M5: si desde el aviso empezó a usarse en otro lado, ese código ya no vale: ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : t_json( $r2 ) ) );
$GLOBALS['meta'][ $nota ]['_thumbnail_id'] = (string) $fachada;
$fresh();
$r1 = $mcp( $in );
$r2 = $mcp( $in + array( 'confirm_code' => (string) ( is_array( $r1 ) ? $r1['confirm_code'] ?? '' : '' ) ) );
check( is_array( $r2 ) && true === ( $r2['ok'] ?? null ) && null === $P( $catalogo ) && ! is_file( DIR . 'catalogo.pdf' ), 'M5: con el código de la primera, la segunda llamada lo borra: ' . t_json( is_wp_error( $r2 ) ? $r2->get_error_message() : $r2 ) );

/* ---------------- M6 ---------------- */
$fresh();
$antes = foto_de_todo( $bodega );
$ev    = t_ask( $NAME, array( 'action' => 'replace', 'media' => 'Bodega', 'with' => 'Fachada nueva' ), 'cambia la foto de la bodega por la nueva' );
$card  = t_card( $ev );
check( $card && 'Voy a reemplazar el archivo de la imagen «Bodega» (archivo bodega-grande-scaled.jpg) por el de la imagen «Fachada nueva» (archivo nueva-fachada.jpg). Conserva su lugar en la biblioteca y su dirección. Hoy se usa en la página «Servicios»: ahí se verá la nueva. Guardo una copia de la de antes; la imagen «Fachada nueva» se queda también en tu biblioteca.' === $card['text'] && ! empty( $card['undo'] ) && empty( $card['ack'] ), 'M6: la tarjeta nombra los dos archivos, dónde se verá y que hay copia: ' . ( $card['text'] ?? $said() ) );
check( $antes === foto_de_todo( $bodega ), 'M6: nada antes del «Sí»' );
$r   = t_yes( $ev );
$m   = $amd( $bodega );
$dim = function ( $f ) { $s = is_file( DIR . $f ) ? getimagesize( DIR . $f ) : array( 0, 0 ); return $s[0] . 'x' . $s[1]; };
check( 'ok' === ( $r['status'] ?? '' ) && '2026/03/bodega-grande.jpg' === $afile( $bodega ) && 400 === $m['width'] && 300 === $m['height'] && '400x300' === $dim( 'bodega-grande.jpg' ) && md5_file( DIR . 'bodega-grande.jpg' ) === md5_file( DIR . 'nueva-fachada.jpg' ) && 'bodega-grande-300x225.jpg' === $m['sizes']['medium']['file'] && '150x150' === $dim( 'bodega-grande-150x150.jpg' ), 'M6: el adjunto es el mismo y su archivo es el nuevo, con sus tamaños: ' . t_json( array( $r, $afile( $bodega ), $m ) ) );
check( '300x200' === $dim( 'bodega-grande-300x200.jpg' ) && md5_file( DIR . 'bodega-grande-300x200.jpg' ) !== $antes[0]['bodega-grande-300x200.jpg'] && '400x300' === $dim( 'bodega-grande-scaled.jpg' ), 'M6: las direcciones de antes que WordPress ya no genera siguen sirviendo, con la imagen nueva: ' . $dim( 'bodega-grande-300x200.jpg' ) . ' ' . $dim( 'bodega-grande-scaled.jpg' ) );
check( null !== $P( $nueva ) && is_file( DIR . 'nueva-fachada.jpg' ) && 'Bodega' === $P( $bodega )->post_title && $serv && false !== strpos( $P( $serv )->post_content, 'bodega-grande-scaled.jpg' ), 'M6: el archivo nuevo sigue en la biblioteca y nadie tocó las páginas' );
$keep = glob( UPLOADS . '/digitalisimo-ai-undo/*', GLOB_ONLYDIR );
check( 1 === count( $keep ) && is_file( $keep[0] . '/bodega-grande-scaled.jpg' ) && md5_file( $keep[0] . '/bodega-grande.jpg' ) === $antes[0]['bodega-grande.jpg'] && is_file( UPLOADS . '/digitalisimo-ai-undo/index.html' ), 'M6: la copia de los archivos de antes queda guardada aparte' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regresa la foto de antes' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a regresar la imagen «Bodega» a su archivo de antes' ), 'M6: la tarjeta de deshacer: ' . ( $card['text'] ?? $said() ) );
$r = t_yes( $ev );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $bodega ), 'M6: deshacer deja cada archivo y cada dato byte a byte como estaba: ' . t_json( array( $r, array_diff_assoc( foto_de_todo( $bodega )[0], $antes[0] ), array_diff_key( $antes[0], foto_de_todo( $bodega )[0] ) ) ) );
check( array() === glob( UPLOADS . '/digitalisimo-ai-undo/*', GLOB_ONLYDIR ), 'M6: y la copia se borra al deshacer' );
foreach ( array(
	'otro tipo de archivo' => array( array( 'action' => 'replace', 'media' => 'Bodega', 'with' => 'Lista de precios' ), 'es de otro tipo' ),
	'él mismo'             => array( array( 'action' => 'replace', 'media' => 'Bodega', 'with_id' => $bodega ), 'el mismo archivo' ),
	'sin decir con cuál'   => array( array( 'action' => 'replace', 'media' => 'Bodega' ), '(with)' ),
	'una dirección'        => array( array( 'action' => 'replace', 'media' => 'Bodega', 'url' => 'https://ejemplo.test/foto.jpg' ), '«url»' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ) && $antes === foto_de_todo( $bodega ), 'M6: reemplazar con ' . $what . ' se rechaza sin tocar nada: ' . $said() );
}

/* ---------------- M7 ---------------- */
copy( DIR . 'fachada-150x150.jpg', UPLOADS . '/miniatura-fachada.bak' );
$fresh();
$ev   = t_ask( $NAME, array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'la página «Nosotros» y la entrada «Abrimos sucursal»: ahí se verá la nueva' ), 'M7: la tarjeta dice todos los lugares donde se verá: ' . ( $card['text'] ?? $said() ) );
copy( DIR . 'mostrador.jpg', DIR . 'fachada.jpg' );
$otro = foto_de_todo( $fachada );
$r    = t_yes( $ev );
check( 'ok' !== ( $r['status'] ?? '' ) && $otro === foto_de_todo( $fachada ) && array() === glob( UPLOADS . '/digitalisimo-ai-undo/*', GLOB_ONLYDIR ) && false !== strpos( t_json( $r ) . $said(), 'cambió' ), 'M7: si el archivo cambió entre la tarjeta y el «Sí», no se escribe nada: ' . t_json( $r ) );
$antes = foto_de_todo( $fachada );
$r     = $go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
check( 'ok' === ( $r['status'] ?? '' ) && '400x300' === $dim( 'fachada.jpg' ) && '2026/03/fachada.jpg' === $afile( $fachada ) && '150x150' === $dim( 'fachada-150x150.jpg' ) && md5_file( DIR . 'fachada-150x150.jpg' ) !== $antes[0]['fachada-150x150.jpg'], 'M7: reemplazo en su lugar, con la miniatura que usa la página hecha de nuevo: ' . t_json( $r ) );
copy( DIR . 'mostrador.jpg', DIR . 'fachada.jpg' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ) && md5_file( DIR . 'fachada.jpg' ) === md5_file( DIR . 'mostrador.jpg' ), 'M7: deshacer se niega si alguien cambió el archivo después: ' . $said() );
copy( DIR . 'nueva-fachada.jpg', DIR . 'fachada.jpg' );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $fachada ), 'M7: y con el archivo como lo dejé, deshacer lo regresa todo: ' . t_json( $r ) );
// Un adjunto al que ya le faltaba un tamaño en el servidor: se reemplaza y se deshace igual.
unlink( DIR . 'fachada-150x150.jpg' );
$falta = foto_de_todo( $fachada );
$r     = $go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
check( 'ok' === ( $r['status'] ?? '' ) && '150x150' === $dim( 'fachada-150x150.jpg' ), 'M7: un tamaño que ya faltaba no impide reemplazar: ' . t_json( $r ) );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $falta === foto_de_todo( $fachada ), 'M7: ni deshacer, que deja lo que había (sin ese tamaño): ' . t_json( $r ) );
file_put_contents( DIR . 'fachada-150x150.jpg', file_get_contents( UPLOADS . '/miniatura-fachada.bak' ) );
// Un reemplazo cortado a medias: el registro quedó «a medias» y los archivos, sin terminar.
$r    = $go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
$rows = $GLOBALS['options']['digitalisimo_ai_content_media_changes'];
$rows[ count( $rows ) - 1 ]['after'] = 'a medias';
$rows[ count( $rows ) - 1 ]['made']  = array();
$GLOBALS['options']['digitalisimo_ai_content_media_changes'] = $rows;
unlink( DIR . 'fachada-150x150.jpg' );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $fachada ), 'M7: un reemplazo que se cortó a medias se regresa desde su copia: ' . t_json( array( $r, array_diff_assoc( foto_de_todo( $fachada )[0], $antes[0] ) ) ) );

// La copia de un cambio vencido se borra en el siguiente reemplazo; una recién hecha por otra persona, no.
$und = UPLOADS . '/digitalisimo-ai-undo/';
foreach ( array( 'vencida' => time() - 7200, 'reciente' => time() ) as $name => $when ) {
	mkdir( $und . $name );
	file_put_contents( $und . $name . '/x.jpg', 'x' );
	touch( $und . $name, $when );
}
$go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
check( ! is_dir( $und . 'vencida' ) && is_file( $und . 'reciente/x.jpg' ), 'M7: se borra la copia vencida y se respeta la recién hecha' );
$go( array( 'action' => 'undo' ) );
unlink( $und . 'reciente/x.jpg' );
rmdir( $und . 'reciente' );
check( $antes === foto_de_todo( $fachada ) && array() === glob( DIR . '*.tmp' ), 'M7: y no quedan archivos temporales en la biblioteca' );
// Un dato dañado que apunta fuera de la carpeta de subidas no saca la escritura de ahí.
$rel = $GLOBALS['meta'][ $fachada ]['_wp_attached_file'];
mkdir( UPLOADS . '-fuera' );
copy( DIR . 'mostrador.jpg', UPLOADS . '-fuera/x.jpg' );
$GLOBALS['meta'][ $fachada ]['_wp_attached_file'] = '../' . basename( UPLOADS ) . '-fuera/x.jpg';
$huella = md5_file( UPLOADS . '-fuera/x.jpg' );
$ev     = t_ask( $NAME, array( 'action' => 'replace', 'media_id' => $fachada, 'with' => 'Fachada nueva' ) );
check( $fail( $ev ) && $huella === md5_file( UPLOADS . '-fuera/x.jpg' ), 'M7: un archivo fuera de la carpeta de subidas no se reemplaza: ' . $said() );
$GLOBALS['meta'][ $fachada ]['_wp_attached_file'] = $rel;
unlink( UPLOADS . '-fuera/x.jpg' );
rmdir( UPLOADS . '-fuera' );

/* ---------------- R: la revisión del 2026-12-29 ---------------- */
// R1. «Sin usar» y «dónde se usa»: cada forma de guardar una imagen por su número o por cualquiera de sus archivos.
$url   = 'https://sitio.test/wp-content/uploads/2026/03/';
$formas = array(
	'el constructor, versión 4'       => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['_elementor_data'] = json_encode( array( array( 'id' => 'abc1234', 'elType' => 'widget', 'settings' => array( 'image' => array( '$$type' => 'image', 'value' => array( 'src' => array( '$$type' => 'image-src', 'value' => array( 'id' => array( '$$type' => 'image-attachment-id', 'value' => $id ), 'url' => null ) ) ) ) ), 'elements' => array() ) ) ); return $p; },
	'una galería clásica'             => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => 'Fotos: [gallery columns="3" ids="7, ' . $id . '"]' ) ); },
	'una galería de un solo archivo'  => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => "[gallery ids='" . $id . "']" ) ); },
	'un campo de ACF'                 => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['principal'] = (string) $id; $GLOBALS['meta'][ $p ]['_principal'] = 'field_123'; return $p; },
	'una galería de ACF'              => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['trabajos'] = array( '5', (string) $id ); $GLOBALS['meta'][ $p ]['_trabajos'] = 'field_9'; return $p; },
	'un campo con nombre de foto'     => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['foto_principal'] = (string) $id; return $p; },
	'un bloque con mediaId'           => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:media-text {"mediaId":' . $id . ',"mediaType":"image"} --><div></div><!-- /wp:media-text -->' ) ); },
	'un bloque de portada'            => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:cover {"id":' . $id . '} --><div></div><!-- /wp:cover -->' ) ); },
	'un bloque de otro complemento'   => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:tienda/fotos {"ids":[4,' . $id . ']} /-->' ) ); },
	'la clase de la imagen'           => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<img class="alignnone wp-image-' . $id . '" src="https://cdn.ejemplo.test/x.jpg">' ) ); },
	'un campo de ACF con «edad»'      => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['imagen_propiedad'] = (string) $id; $GLOBALS['meta'][ $p ]['_imagen_propiedad'] = 'field_1'; return $p; },
	'un campo de ACF con «venta»'     => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['imagen_venta'] = (string) $id; $GLOBALS['meta'][ $p ]['_imagen_venta'] = 'field_1'; return $p; },
	'una galería de ACF con «edad»'   => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['galeria_propiedad'] = array( (string) $id ); $GLOBALS['meta'][ $p ]['_galeria_propiedad'] = 'field_2'; return $p; },
	'un campo suelto «imagen_hotel»'  => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['imagen_hotel'] = (string) $id; return $p; },
	'un campo «imagen_preview»'       => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['imagen_preview'] = (string) $id; return $p; },
	'un bloque de ACF'                => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:acf/ficha {"name":"acf/ficha","data":{"imagen_propiedad":' . $id . ',"_imagen_propiedad":"field_3"},"mode":"preview"} /-->' ) ); },
	'un bloque de ACF sin nombre'     => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:acf/ficha {"data":{"trabajos":["4","' . $id . '"],"_trabajos":"field_3"}} /-->' ) ); },
	'un código corto con corchetes'   => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '[vc_single_image image="' . $id . '" css=".vc_custom_1{a:b}[x]"]' ) ); },
	'la página del archivo'           => function ( $id ) use ( $mk ) { return $mk( array( 'post_title' => 'Lugar', 'post_content' => '<a href="https://sitio.test/?attachment_id=' . $id . '">ver</a>' ) ); },
	'el respaldo de un dato dinámico' => function ( $id ) use ( $mk ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['_elementor_data'] = json_encode( array( array( 'id' => 'aa', 'elType' => 'widget', 'settings' => array( '__dynamic__' => array( 'image' => '[elementor-tag id="1" name="post-featured-image" settings="' . rawurlencode( json_encode( array( 'fallback' => array( 'url' => '', 'id' => $id ) ) ) ) . '"]' ) ) ) ) ); return $p; },
	'ese respaldo por su dirección'   => function ( $id ) use ( $mk, $afile ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['_elementor_data'] = json_encode( array( array( 'id' => 'aa', 'elType' => 'widget', 'settings' => array( '__dynamic__' => array( 'image' => '[elementor-tag id="1" name="x" settings="' . rawurlencode( json_encode( array( 'fallback' => array( 'url' => 'https://sitio.test/wp-content/uploads/' . $afile( $id ) ) ) ) ) . '"]' ) ) ) ) ); return $p; },
	'la dirección escapada'           => function ( $id ) use ( $mk, $afile ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['datos'] = json_encode( array( 'img' => 'https://sitio.test/wp-content/uploads/' . $afile( $id ) ) ); return $p; },
	'un JSON dentro de otro JSON'     => function ( $id ) use ( $mk, $afile ) { $p = $mk( array( 'post_title' => 'Lugar' ) ); $GLOBALS['meta'][ $p ]['datos'] = json_encode( array( 'caja' => json_encode( array( 'img' => 'https://sitio.test/wp-content/uploads/' . $afile( $id ) ) ) ) ); return $p; },
);
foreach ( $formas as $forma => $poner ) {
	$pieza = adjunto( 'pieza.jpg', 'Pieza', 200, 160 );
	$lugar = $poner( $pieza );
	$fresh();
	t_ask( $NAME, array( 'action' => 'get', 'media_id' => $pieza ) );
	$ve = t_sent()['datos']['se_usa_en'] ?? null;
	t_ask( $NAME, array( 'action' => 'list', 'unused' => true ) );
	$sin = array_column( t_sent()['datos']['archivos'] ?? array(), 'media_id' );
	check( array( 'la página «Lugar»' ) === $ve && ! in_array( $pieza, $sin, true ), 'R1: usada en ' . $forma . ' no sale como «sin usar»: ' . t_json( $ve ) );
	unset( $GLOBALS['posts'][ $lugar ], $GLOBALS['meta'][ $lugar ] );
	wp_delete_attachment( $pieza, true );
}
foreach ( array(
	'un widget de galería' => array( 'widget_media_gallery', function ( $id ) { return array( 2 => array( 'title' => 'Fotos', 'ids' => array( 3, $id ) ), '_multiwidget' => 1 ); } ),
	'un widget de imagen'  => array( 'widget_media_image', function ( $id ) { return array( 2 => array( 'attachment_id' => $id, 'width' => 100 ), '_multiwidget' => 1 ); } ),
	'un widget de bloques' => array( 'widget_block', function ( $id ) { return array( 4 => array( 'content' => '<!-- wp:gallery {"ids":[' . $id . ']} --><figure></figure><!-- /wp:gallery -->' ), '_multiwidget' => 1 ); } ),
) as $forma => $caso ) {
	$pieza = adjunto( 'pieza.jpg', 'Pieza', 200, 160 );
	$GLOBALS['options'][ $caso[0] ] = $caso[1]( $pieza );
	$fresh();
	t_ask( $NAME, array( 'action' => 'get', 'media_id' => $pieza ) );
	check( 1 === count( t_sent()['datos']['se_usa_en'] ?? array() ), 'R1: usada en ' . $forma . ' se encuentra: ' . $said() );
	unset( $GLOBALS['options'][ $caso[0] ] );
	wp_delete_attachment( $pieza, true );
}
// Lo que no queda claro se dice como «quizá» y no sale como «sin usar»: también en un perfil y en los ajustes de un campo.
foreach ( array(
	'un nombre de imagen con una cantidad' => array( function ( $id, $p ) { $GLOBALS['meta'][ $p ]['foto_precio'] = (string) $id; }, 'quizá la página «Lugar»' ),
	'un campo sin nombre claro'            => array( function ( $id, $p ) { $GLOBALS['meta'][ $p ]['firma'] = (string) $id; }, 'quizá la página «Lugar»' ),
	'un campo de ACF que parece cantidad'  => array( function ( $id, $p ) { $GLOBALS['meta'][ $p ]['total'] = (string) $id; $GLOBALS['meta'][ $p ]['_total'] = 'field_7'; }, 'quizá la página «Lugar»' ),
	'un campo de ACF de una persona'       => array( function ( $id ) { $GLOBALS['usermeta'][1]['firma'] = (string) $id; $GLOBALS['usermeta'][1]['_firma'] = 'field_8'; }, 'el perfil de una persona' ),
	'una página de opciones de ACF'        => array( function ( $id ) { $GLOBALS['options']['options_firma'] = (string) $id; $GLOBALS['options']['_options_firma'] = 'field_9'; }, 'un ajuste de tu sitio (la cabecera, el pie o un bloque lateral)' ),
) as $forma => $caso ) {
	$pieza = adjunto( 'pieza.jpg', 'Pieza', 200, 160 );
	$lugar = $mk( array( 'post_title' => 'Lugar' ) );
	$antes = array( $GLOBALS['usermeta'] ?? array(), $GLOBALS['options'] );
	$caso[0]( $pieza, $lugar );
	$fresh();
	t_ask( $NAME, array( 'action' => 'get', 'media_id' => $pieza ) );
	$ve = t_sent()['datos']['se_usa_en'] ?? null;
	t_ask( $NAME, array( 'action' => 'list', 'unused' => true ) );
	check( array( $caso[1] ) === $ve && isset( t_sent()['datos']['revisados'] ) && ! in_array( $pieza, array_column( t_sent()['datos']['archivos'], 'media_id' ), true ), 'R1: ' . $forma . ': ' . t_json( $ve ) );
	list( $GLOBALS['usermeta'], $GLOBALS['options'] ) = $antes;
	unset( $GLOBALS['posts'][ $lugar ], $GLOBALS['meta'][ $lugar ] );
	wp_delete_attachment( $pieza, true );
}
// «Sin usar» recorre el contenido una sola vez, no una por archivo; si se corta, no dice nada de más y sigue donde iba.
$db    = $GLOBALS['wpdb'];
$lista = array();
for ( $i = 0; $i < 40; $i++ ) $lista[] = adjunto( "lote-$i.png", "Lote $i", 20, 10 );
$lugar = $mk( array( 'post_title' => 'Lugar', 'post_content' => '<img src="' . $url . 'lote-7.png">' ) );
$db->queries = 0;
t_ask( $NAME, array( 'action' => 'list', 'unused' => true, 'search' => 'Lote', 'limit' => 50 ) );
$sent = t_sent()['datos'] ?? array();
$ids  = array_column( $sent['archivos'] ?? array(), 'media_id' );
check( in_array( $lista[3], $ids, true ) && ! in_array( $lista[7], $ids, true ) && $db->queries <= 25, 'R1: una pasada para todos los archivos (' . $db->queries . ' consultas): ' . t_json( array( $ids, $sent['nota'] ?? '' ) ) );
$nada = function () { return 0; };
add_filter( 'digitalisimo_ai_unused_seconds', $nada );
$pide = array( 'action' => 'list', 'unused' => true, 'limit' => 50 );
t_ask( $NAME, $pide );
$sent = t_sent()['datos'] ?? array();
check( true === ( $sent['incompleto'] ?? null ) && array() === $sent['archivos'] && false !== strpos( $sent['nota'], 'sigo donde me quedé' ), 'R1: si no alcanza el tiempo lo dice y no nombra ninguno: ' . t_json( $sent ) );
for ( $veces = 1; $veces < 60 && ! empty( $sent['incompleto'] ); $veces++ ) { t_ask( $NAME, $pide ); $sent = t_sent()['datos'] ?? array(); }
$poco = $sent;
remove_filter( 'digitalisimo_ai_unused_seconds', $nada );
t_ask( $NAME, $pide );
check( $veces > 2 && empty( $poco['incompleto'] ) && ( t_sent()['datos']['sin_usar'] ?? -1 ) === $poco['sin_usar'] && $poco['sin_usar'] > 30, 'R1: repetir la llamada sigue y termina igual que de una vez (' . $veces . ' veces): ' . t_json( array( $poco['sin_usar'] ?? null, t_sent()['datos']['sin_usar'] ?? null ) ) );
// La página siguiente sale de la lista de hace un rato: lo que se empezó a usar después no se nombra.
$pide2 = array( 'action' => 'list', 'unused' => true, 'search' => 'Lote', 'limit' => 5 );
t_ask( $NAME, $pide2 );
$una   = t_sent()['datos'];
t_ask( $NAME, $pide2 + array( 'page' => 2 ) );
$dos   = array_column( t_sent()['datos']['archivos'], 'media_id' );
$tarde = $mk( array( 'post_title' => 'Tarde', 'post_content' => '<img src="' . wp_get_attachment_url( $dos[1] ) . '">' ) );
$fresh();
t_ask( $NAME, $pide2 + array( 'page' => 2 ) );
$sent  = t_sent()['datos'];
check( 5 === count( $dos ) && array( $dos[0], $dos[2], $dos[3], $dos[4] ) === array_column( $sent['archivos'], 'media_id' ) && $sent['sin_usar'] === $una['sin_usar'] - 1 && false !== strpos( $sent['nota'], 'Dejé fuera uno que ya se usa' ), 'R1: lo que se empezó a usar después de la primera página no se da por «sin usar»: ' . t_json( $sent ) );
add_filter( 'digitalisimo_ai_unused_seconds', $nada );
t_ask( $NAME, $pide2 + array( 'page' => 2 ) );
$sent  = t_sent()['datos'];
remove_filter( 'digitalisimo_ai_unused_seconds', $nada );
check( array() === $sent['archivos'] && false !== strpos( $sent['nota'], 'no alcancé a volver a comprobarlos' ), 'R1: y si no da tiempo de comprobarlos, no se nombran: ' . t_json( $sent ) );
// El consejo recorre los mismos archivos: con «la misma página y un limit menor» salían otros y ésos quedaban sin revisar.
foreach ( array( array( 2, 5 ), array( 3, 4 ), array( 2, 7 ), array( 4, 3 ), array( 2, 2 ) ) as $caso ) {
	add_filter( 'digitalisimo_ai_unused_seconds', $nada );
	t_ask( $NAME, array( 'page' => $caso[0], 'limit' => $caso[1] ) + $pide2 );
	$nota = (string) ( t_sent()['datos']['nota'] ?? '' );
	remove_filter( 'digitalisimo_ai_unused_seconds', $nada );
	t_ask( $NAME, array( 'page' => $caso[0], 'limit' => $caso[1] ) + $pide2 );
	$toca  = array_column( t_sent()['datos']['archivos'], 'media_id' );
	$salen = array();
	preg_match( '/limit (\d+)/', $nota, $tope );
	preg_match_all( '/page (\d+)|, (\d+)(?=,| y page)/', $nota, $pags );
	foreach ( array_filter( array_merge( $pags[1], $pags[2] ) ) as $una_pag ) {
		t_ask( $NAME, array( 'page' => (int) $una_pag, 'limit' => (int) ( $tope[1] ?? 0 ) ) + $pide2 );
		$salen = array_merge( $salen, array_column( t_sent()['datos']['archivos'] ?? array(), 'media_id' ) );
	}
	check( $toca && (int) ( $tope[1] ?? 99 ) < $caso[1] && ! array_diff( $toca, $salen ), 'R1: el consejo para los que faltaron (page ' . $caso[0] . ', limit ' . $caso[1] . ') pasa por los mismos archivos: ' . $nota );
}
unset( $GLOBALS['posts'][ $tarde ], $GLOBALS['meta'][ $tarde ] );
$fresh();
$db->db_down = true;
t_ask( $NAME, $pide );
$sent = t_sent()['datos'] ?? array();
$db->db_down = false;
check( true === ( $sent['incompleto'] ?? null ) && array() === $sent['archivos'], 'R1: si la base no contesta, no se da por revisado: ' . t_json( $sent ) );
foreach ( $lista as $id ) wp_delete_attachment( $id, true );
unset( $GLOBALS['posts'][ $lugar ], $GLOBALS['meta'][ $lugar ] );
// Lo tapado no se guarda, y el código en una descripción pide casilla.
$caps = $GLOBALS['users'][1]['caps'];
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'media_id' => $mostrador, 'set' => array( 'description' => 'Escribe a <ana@tienda.test>' ) ) );
check( ! t_card( $ev ) && false === strpos( $said(), 'código' ) && false !== strpos( $said(), 'sin esos signos' ), 'R1: un correo entre «<» y «>» no es código: ' . $said() );
$GLOBALS['users'][1]['caps'] = $caps;
$ev = t_ask( $NAME, array( 'action' => 'update', 'media_id' => $mostrador, 'set' => array( 'description' => 'Plano. password: [clave oculta]' ) ) );
check( ! t_card( $ev ) && false !== strpos( $said(), 'la clave de verdad se pierde' ), 'R1: una descripción con la clave tapada no llega ni a tarjeta: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'media_id' => $mostrador, 'set' => array( 'description' => 'Plano <img src="x" alt="a>b" onerror="a()">' ) ) );
check( ! empty( t_card( $ev )['ack'] ), 'R1: una descripción con código pide casilla: ' . t_json( t_card( $ev ) ) );

// Un número igual que no es la imagen: un precio, una cantidad, un ancho o la pieza de otro.
$pieza = adjunto( 'pieza.jpg', 'Pieza', 200, 160 );
$lugar = $mk( array( 'post_title' => 'Lugar', 'post_content' => '<!-- wp:block {"ref":' . $pieza . '} /--><!-- wp:columns {"columns":' . $pieza . '} --><div></div><!-- /wp:columns --><p>Vendimos ' . $pieza . ', y más.</p>[contact-form-7 id="' . $pieza . '"]' ) );
$GLOBALS['meta'][ $lugar ] = array( 'precio' => (string) $pieza, 'cantidad' => (string) $pieza, '_elementor_data' => json_encode( array( array( 'id' => (string) $pieza, 'elType' => 'section', 'settings' => array( 'image_width' => array( 'size' => $pieza ) ) ) ) ) );
$fresh();
t_ask( $NAME, array( 'action' => 'get', 'media_id' => $pieza ) );
check( array() === ( t_sent()['datos']['se_usa_en'] ?? null ), 'R1: el mismo número en un precio, un ancho o un formulario no es un uso: ' . $said() );
unset( $GLOBALS['posts'][ $lugar ], $GLOBALS['meta'][ $lugar ] );
wp_delete_attachment( $pieza, true );
// Tras girarla en WordPress, la página sigue usando el archivo de antes; y una foto de celular girada por WordPress.
$giro  = adjunto( 'giro.jpg', 'Giro', 400, 300 );
$lugar = $mk( array( 'post_title' => 'Lugar', 'post_content' => '<img src="' . $url . 'giro-300x225.jpg">' ) );
$fresh();
$go( array( 'action' => 'edit_image', 'media_id' => $giro, 'rotate' => 'left' ) );
$fresh();
t_ask( $NAME, array( 'action' => 'get', 'media_id' => $giro ) );
check( array( 'la página «Lugar»' ) === ( t_sent()['datos']['se_usa_en'] ?? null ), 'R1: girada en WordPress, sigue viéndose dónde se usa el archivo de antes: ' . $said() );
$celular = adjunto( 'celular.jpg', 'Celular', 400, 300 );
copy( DIR . 'celular.jpg', DIR . 'celular-rotated.jpg' );
$m = $amd( $celular );
$GLOBALS['meta'][ $celular ]['_wp_attached_file'] = '2026/03/celular-rotated.jpg';
$GLOBALS['meta'][ $celular ]['_wp_attachment_metadata'] = array( 'file' => '2026/03/celular-rotated.jpg', 'original_image' => 'celular.jpg' ) + $m;
$GLOBALS['posts'][ $lugar ]->post_content = '<img src="' . $url . 'celular-300x225.jpg">';
$fresh();
t_ask( $NAME, array( 'action' => 'get', 'media_id' => $celular ) );
check( array( 'la página «Lugar»' ) === ( t_sent()['datos']['se_usa_en'] ?? null ), 'R1: una foto de celular que WordPress giró se encuentra por sus tamaños: ' . $said() );
wp_delete_attachment( $celular, true );
@unlink( DIR . 'celular-rotated.jpg' );
unset( $GLOBALS['posts'][ $lugar ], $GLOBALS['meta'][ $lugar ] );

// R2. Reemplazar una imagen ya girada y deshacer: ningún archivo de antes se pierde ni cambia.
$antes = foto_de_todo( $giro );
$r     = $go( array( 'action' => 'replace', 'media_id' => $giro, 'with' => 'Fachada nueva' ) );
check( 'ok' === ( $r['status'] ?? '' ) && md5_file( DIR . 'giro.jpg' ) !== $antes[0]['giro.jpg'], 'R2: se reemplaza, también en la dirección de antes de girarla: ' . t_json( $r ) );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $giro ), 'R2: deshacer deja cada archivo y cada dato como estaba: ' . t_json( array( $r, array_diff_assoc( $antes[0], foto_de_todo( $giro )[0] ) ) ) );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && '2026/03/giro.jpg' === $afile( $giro ) && is_file( DIR . 'giro.jpg' ), 'R2: y todavía se puede deshacer el giro: ' . t_json( $r ) );
// Un archivo de otra ficha con el nombre de un tamaño que WordPress va a generar: no se pisa.
$otra  = adjunto( 'giro-300x226.jpg', 'Otra ficha', 90, 60 );
$ajeno = md5_file( DIR . 'giro-300x226.jpg' );
$raro  = adjunto( 'raro.jpg', 'Raro', 800, 602 );
$antes = foto_de_todo( $giro );
$r     = $go( array( 'action' => 'replace', 'media_id' => $giro, 'with_id' => $raro ) );
check( 'ok' === ( $r['status'] ?? '' ) && $ajeno === md5_file( DIR . 'giro-300x226.jpg' ), 'R2: un archivo de otra ficha con nombre parecido no se pisa: ' . t_json( $r ) );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $giro ), 'R2: ni deshacer lo borra: ' . t_json( array( $r, array_diff_assoc( $antes[0], foto_de_todo( $giro )[0] ), array_diff_key( foto_de_todo( $giro )[0], $antes[0] ) ) ) );
wp_delete_attachment( $otra, true );
wp_delete_attachment( $raro, true );

// R3. La tarjeta de borrar varios nombra los usos de todos, no sólo de los primeros.
$lote = array(); $pag = array();
for ( $i = 1; $i <= 8; $i++ ) { $lote[] = adjunto( "lote$i.jpg", "Lote $i", 120, 90 ); $pag[] = $mk( array( 'post_title' => "Página del lote $i", 'post_content' => '<img src="' . $url . "lote$i.jpg" . '">' ) ); }
$fresh();
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'ids' => $lote ) );
$text = t_card( $ev )['text'] ?? '';
$hay  = 0;
for ( $i = 1; $i <= 8; $i++ ) $hay += false !== strpos( $text, "«Página del lote {$i}»" ) ? 1 : 0;
check( 8 === $hay && false !== strpos( $text, 'no puede asegurar' ), "R3: nombra los usos de los ocho ($hay): " . $text );
foreach ( $lote as $id ) wp_delete_attachment( $id, true );
foreach ( $pag as $id ) unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ] );

// R4. La portada de un PDF es una imagen: nunca queda con el PDF adentro.
$guia = adjunto( 'guia.pdf', 'Guía', 40 );
copy( DIR . 'fachada.jpg', DIR . 'guia-pdf.jpg' );
copy( DIR . 'fachada-150x150.jpg', DIR . 'guia-pdf-150x150.jpg' );
$GLOBALS['meta'][ $guia ]['_wp_attachment_metadata'] = array( 'sizes' => array( 'full' => array( 'file' => 'guia-pdf.jpg', 'width' => 300, 'height' => 200 ), 'thumbnail' => array( 'file' => 'guia-pdf-150x150.jpg', 'width' => 150, 'height' => 150 ) ), 'filesize' => 20 );
$antes = foto_de_todo( $guia );
$r     = $go( array( 'action' => 'replace', 'media_id' => $guia, 'with' => 'Lista de precios' ) );
check( 'ok' === ( $r['status'] ?? '' ) && md5_file( DIR . 'guia.pdf' ) === md5_file( DIR . 'lista-de-precios.pdf' ) && @getimagesize( DIR . 'guia-pdf.jpg' ) && @getimagesize( DIR . 'guia-pdf-150x150.jpg' ) && 'guia-pdf.jpg' === ( $amd( $guia )['sizes']['full']['file'] ?? '' ) && false !== strpos( $said() . t_json( t_sent() ) . t_json( $r ), 'portada' ), 'R4: la portada sigue siendo una imagen, y se dice que es la de antes: ' . substr( (string) file_get_contents( DIR . 'guia-pdf.jpg' ), 0, 8 ) . ' ' . t_json( $r ) . $said() );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $guia ), 'R4: y deshacer lo deja idéntico' );
wp_delete_attachment( $guia, true );
array_map( 'unlink', glob( DIR . 'guia*' ) );

// R5. Dos cambios al mismo archivo a la vez: el segundo espera su turno y el registro del otro proceso no se pierde.
$dentro = null;
$GLOBALS['al_generar'] = function () use ( $AB, $giro, $mostrador, &$dentro ) {
	$dentro = wp_get_ability( $AB )->execute( array( 'action' => 'replace', 'media_id' => $giro, 'with_id' => $mostrador ) );
	$GLOBALS['options']['digitalisimo_ai_content_media_changes'][] = array( 'id' => 'deotroproceso', 'time' => time(), 'user' => 9, 'undone' => 0, 'action' => 'replace', 'media' => 999, 'backup' => 'deotro', 'before' => array(), 'after' => 'x' );
};
$antes = foto_de_todo( $giro );
$r     = $go( array( 'action' => 'replace', 'media_id' => $giro, 'with' => 'Fachada nueva' ) );
$GLOBALS['al_generar'] = null;
check( 'ok' === ( $r['status'] ?? '' ) && is_wp_error( $dentro ) && $T::not_applied( $dentro ) && false !== strpos( $dentro->get_error_message(), 'otro cambio' ), 'R5: el segundo cambio al mismo archivo no escribe y lo dice: ' . ( is_wp_error( $dentro ) ? $dentro->get_error_message() : t_json( $dentro ) ) );
check( in_array( 'deotroproceso', array_column( $GLOBALS['options']['digitalisimo_ai_content_media_changes'], 'id' ), true ), 'R5: lo que anotó otro proceso mientras tanto sigue anotado' );
$GLOBALS['options']['digitalisimo_ai_content_media_changes'] = array_values( array_filter( $GLOBALS['options']['digitalisimo_ai_content_media_changes'], function ( $row ) { return 'deotroproceso' !== $row['id']; } ) );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $giro ), 'R5: y deshacer lo deja como al inicio' );

// R6. Dos fichas con el mismo archivo (una traducción): borrar una no le quita el archivo a la otra; reemplazar cambia las dos.
$gemela = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'Turn', 'post_content' => '', 'post_excerpt' => '', 'post_mime_type' => 'image/jpeg', 'post_date' => '2026-03-05 10:30:00', 'post_author' => 1 ) );
$GLOBALS['meta'][ $gemela ] = array( '_wp_attached_file' => $afile( $giro ), '_wp_attachment_metadata' => $amd( $giro ) );
$fresh();
$antes = array( foto_de_todo( $giro ), foto_de_todo( $gemela ) );
$ev    = t_ask( $NAME, array( 'action' => 'replace', 'media_id' => $giro, 'with' => 'Fachada nueva' ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', 'Otra ficha de tu biblioteca usa el mismo archivo: también cambiará ahí' ), 'R6: la tarjeta del reemplazo dice que hay otra ficha: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( $amd( $giro ) == $amd( $gemela ) && $afile( $giro ) === $afile( $gemela ), 'R6: las dos fichas quedan con los datos del archivo nuevo' );
$go( array( 'action' => 'undo' ) );
check( $antes === array( foto_de_todo( $giro ), foto_de_todo( $gemela ) ), 'R6: deshacer regresa las dos' );
$fresh();
$ev = t_ask( $NAME, array( 'action' => 'delete', 'media_id' => $giro ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', 'esa se queda, con su archivo' ), 'R6: la tarjeta de borrar dice que la otra se queda: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( null === $P( $giro ) && is_file( get_attached_file( $gemela ) ) && is_file( DIR . 'giro-150x150.jpg' ), 'R6: borrar una ficha no borra el archivo que usa la otra' );
$fresh();
$go( array( 'action' => 'delete', 'media_id' => $gemela ) );
check( ! is_file( DIR . 'giro.jpg' ), 'R6: la última sí se lo lleva' );

// R7. Los títulos que esta persona no puede leer no se dicen: sólo cuántos son.
$despidos = $mk( array( 'post_title' => 'Despidos de enero', 'post_status' => 'private', 'post_content' => '<img src="' . $url . 'mostrador.jpg">' ) );
$GLOBALS['no_read'] = array( $despidos );
$fresh();
t_ask( $NAME, array( 'action' => 'get', 'media_id' => $mostrador ) );
check( false === strpos( $said(), 'Despidos' ) && array( 'un contenido que tu usuario no puede ver' ) === ( t_sent()['datos']['se_usa_en'] ?? null ), 'R7: un contenido privado se cuenta sin decir su título: ' . $said() );
$GLOBALS['no_read'] = array();
unset( $GLOBALS['posts'][ $despidos ], $GLOBALS['meta'][ $despidos ] );
$fresh();

// R8. Deshacer a medias no cuenta como deshecho ni pierde la copia: se puede volver a intentar.
$antes = foto_de_todo( $fachada );
$go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
unlink( DIR . 'fachada-150x150.jpg' );
mkdir( DIR . 'fachada-150x150.jpg' );
$rows = $GLOBALS['options']['digitalisimo_ai_content_media_changes'];
$r    = $go( array( 'action' => 'undo' ) );
$fila = end( $GLOBALS['options']['digitalisimo_ai_content_media_changes'] );
check( 'ok' !== ( $r['status'] ?? '' ) && empty( $fila['undone'] ) && is_dir( UPLOADS . '/digitalisimo-ai-undo/' . $fila['backup'] ) && false !== strpos( t_json( $r ) . $said(), 'No pude regresar todo' ), 'R8: si un archivo no pudo volver, lo dice, no se marca deshecho y la copia sigue: ' . t_json( $r ) . $said() );
rmdir( DIR . 'fachada-150x150.jpg' );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $fachada ), 'R8: y al volver a pedirlo queda todo como estaba: ' . t_json( array( $r, array_diff_assoc( $antes[0], foto_de_todo( $fachada )[0] ) ) ) );
// Un reemplazo a medias sobre el que alguien ya trabajó después no se deshace a ciegas.
$go( array( 'action' => 'replace', 'media' => 'Fachada', 'with' => 'Fachada nueva' ) );
$rows = $GLOBALS['options']['digitalisimo_ai_content_media_changes'];
$rows[ count( $rows ) - 1 ]['after'] = 'a medias';
$rows[ count( $rows ) - 1 ]['time'] -= 7200;
$GLOBALS['options']['digitalisimo_ai_content_media_changes'] = $rows;
copy( DIR . 'mostrador.jpg', DIR . 'fachada.jpg' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( $fail( $ev ) && md5_file( DIR . 'fachada.jpg' ) === md5_file( DIR . 'mostrador.jpg' ), 'R8: a medias y con el archivo cambiado mucho después, no se deshace: ' . $said() );
$rows[ count( $rows ) - 1 ]['time'] += 7200;
$GLOBALS['options']['digitalisimo_ai_content_media_changes'] = $rows;
$go( array( 'action' => 'undo' ) );
check( $antes === foto_de_todo( $fachada ), 'R8: la fachada quedó como al inicio' );

/* ---------------- M8 ---------------- */
$antes = foto_de_todo( $marca );
check( 'rojo' === color_en( DIR . 'marca.png', 1, 1 ) && 'otro' === color_en( DIR . 'marca.png', 38, 18 ), 'M8: la imagen de prueba lleva su marca arriba a la izquierda' );
$ev   = t_ask( $NAME, array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'left' ), 'gira la marca a la izquierda' );
$card = t_card( $ev );
check( $card && 'Voy a girar un cuarto de vuelta a la izquierda la imagen «Marca». WordPress guarda la imagen cambiada con otra dirección y conserva la original.' === $card['text'] && t_plain( $card['text'] ) && ! empty( $card['undo'] ) && empty( $card['ack'] ), 'M8: tarjeta en llano: ' . ( $card['text'] ?? $said() ) );
check( $antes === foto_de_todo( $marca ), 'M8: nada antes del «Sí»' );
$r   = t_yes( $ev );
$now = basename( $afile( $marca ) );
check( 'ok' === ( $r['status'] ?? '' ) && array( array( 'r' => 90 ) ) === $GLOBALS['saved']['history'] && 'all' === $GLOBALS['saved']['target'] && 1 === preg_match( '/^marca-e\d+\.png$/', $now ) && '20x40' === $dim( $now ) && 'rojo' === color_en( DIR . $now, 1, 38 ) && 'otro' === color_en( DIR . $now, 1, 1 ), 'M8: girar a la izquierda lleva la esquina de arriba a la izquierda hacia abajo: ' . t_json( array( $r, $GLOBALS['saved'], $now, $dim( $now ) ) ) );
check( is_file( DIR . 'marca.png' ) && md5_file( DIR . 'marca.png' ) === $antes[0]['marca.png'] && ! isset( $_REQUEST['history'] ) && ! isset( $_REQUEST['do'] ), 'M8: el original se queda y la petición queda limpia' );
$r = $go( array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $antes === foto_de_todo( $marca ), 'M8: deshacer deja los archivos y los datos idénticos: ' . t_json( array( $r, foto_de_todo( $marca ) ) ) );
$r   = $go( array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'right' ) );
$now = basename( $afile( $marca ) );
check( array( array( 'r' => -90 ) ) === $GLOBALS['saved']['history'] && 'rojo' === color_en( DIR . $now, 18, 1 ), 'M8: a la derecha, la esquina marcada queda arriba a la derecha: ' . t_json( $GLOBALS['saved'] ) );
$go( array( 'action' => 'undo' ) );
$r   = $go( array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'horizontal' ) );
$now = basename( $afile( $marca ) );
check( array( array( 'f' => 2 ) ) === $GLOBALS['saved']['history'] && 'rojo' === color_en( DIR . $now, 38, 1 ) && 'otro' === color_en( DIR . $now, 1, 1 ), 'M8: voltear como espejo cambia izquierda y derecha: ' . t_json( $GLOBALS['saved'] ) );
$go( array( 'action' => 'undo' ) );
$r   = $go( array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'vertical' ) );
$now = basename( $afile( $marca ) );
check( array( array( 'f' => 1 ) ) === $GLOBALS['saved']['history'] && 'rojo' === color_en( DIR . $now, 1, 18 ), 'M8: voltear de cabeza cambia arriba y abajo: ' . t_json( $GLOBALS['saved'] ) );
$go( array( 'action' => 'undo' ) );
check( $antes === foto_de_todo( $marca ), 'M8: tras cada deshacer todo sigue idéntico' );
$ev   = t_ask( $NAME, array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 20, 'y' => 0, 'width' => 20, 'height' => 20 ) ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a recortar a 20 × 20 píxeles (hoy mide 40 × 20) la imagen «Marca».' ), 'M8: la tarjeta del recorte dice la medida de hoy y la nueva: ' . ( $card['text'] ?? $said() ) );
$r   = t_yes( $ev );
$now = basename( $afile( $marca ) );
check( array( array( 'c' => array( 'x' => 20, 'y' => 0, 'w' => 20, 'h' => 20, 'r' => 1 ) ) ) === $GLOBALS['saved']['history'] && '20x20' === $dim( $now ) && 'otro' === color_en( DIR . $now, 1, 1 ), 'M8: el recorte va en píxeles reales: ' . t_json( array( $GLOBALS['saved'], $dim( $now ) ) ) );
$go( array( 'action' => 'undo' ) );
foreach ( array(
	'un recorte que se sale'      => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 30, 'y' => 0, 'width' => 20, 'height' => 20 ) ), 'se sale de la imagen' ),
	'un recorte incompleto'       => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 0, 'width' => 20 ) ), 'x, y, width y height' ),
	'un recorte con otra clave'   => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 0, 'y' => 0, 'width' => 20, 'height' => 20, 'zoom' => 2 ) ), 'x, y, width y height' ),
	'dos cosas a la vez'          => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'left', 'flip' => 'vertical' ), 'una sola' ),
	'ninguna'                     => array( array( 'action' => 'edit_image', 'media' => 'Marca' ), 'una sola' ),
	'un giro que no existe'       => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'poquito' ), 'left' ),
	'un volteo que no existe'     => array( array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'diagonal' ), 'horizontal' ),
	'algo que no es imagen'       => array( array( 'action' => 'edit_image', 'media' => 'Lista de precios', 'rotate' => 'left' ), 'no es una imagen' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ) && $antes === foto_de_todo( $marca ), 'M8: ' . $what . ' se rechaza sin tocar nada: ' . $said() );
}
$ev = t_ask( $NAME, array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 0, 'y' => 0, 'width' => 40, 'height' => 20 ) ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'M8: recortar a la medida que ya tiene no cambia nada' );
$GLOBALS['save_fails'] = true;
$r = $go( array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'half' ) );
check( 'ok' !== ( $r['status'] ?? '' ) && $antes === foto_de_todo( $marca ) && array() === array_filter( $GLOBALS['options']['digitalisimo_ai_content_media_changes'], function ( $row ) { return 'edit_image' === $row['action'] && empty( $row['undone'] ); } ), 'M8: si WordPress no pudo guardar, lo dice y no queda nada anotado: ' . t_json( $r ) );
$GLOBALS['save_fails'] = false;
$r = $go( array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'half' ) );
copy( DIR . 'mostrador.jpg', DIR . basename( $afile( $marca ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ), 'M8: deshacer se niega si alguien cambió la imagen después: ' . $said() );
// Un sitio que escribe encima al editar (IMAGE_EDIT_OVERWRITE) una imagen ya editada: sin vuelta atrás, con casilla.
define( 'IMAGE_EDIT_OVERWRITE', true );
$GLOBALS['overwrite'] = true;
$fresh();
$ev   = t_ask( $NAME, array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'vertical' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'escribe encima de la imagen' ) && false !== strpos( $card['text'], 'No se puede deshacer.' ) && ! empty( $card['ack'] ) && empty( $card['undo'] ), 'M8: donde WordPress escribe encima, la tarjeta lo dice y pide casilla: ' . t_json( $card ?: $said() ) );
$r  = t_yes( $ev );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( 'ok' === ( $r['status'] ?? '' ) && $fail( $ev ) && false !== strpos( $said(), 'no se puede deshacer' ), 'M8: y después no ofrece deshacerlo: ' . $said() );

/* ---------------- M9 ---------------- */
$GLOBALS['user'] = 3;
check( true !== Digitalisimo_AI_Content_Media::permission( array( 'action' => 'list' ) ) && true !== Digitalisimo_AI_Content_Media::permission( array( 'action' => 'get', 'media_id' => $mostrador ) ), 'M9: quien no puede usar la biblioteca ni la lee' );
$r = Digitalisimo_AI_Content_Media::permission( array( 'action' => 'delete', 'media_id' => $mostrador ) );
check( is_wp_error( $r ) && null !== $P( $mostrador ), 'M9: ni borra' );
$GLOBALS['users'][3]['caps'][] = 'upload_files';
$r = Digitalisimo_AI_Content_Media::permission( array( 'action' => 'delete', 'media_id' => $mostrador ) );
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'no puede borrar' ) && true === Digitalisimo_AI_Content_Media::permission( array( 'action' => 'get', 'media_id' => $mostrador ) ), 'M9: quien sube pero no puede borrar ese archivo lo ve y no lo borra: ' . ( is_wp_error( $r ) ? $r->get_error_message() : '' ) );
$r = Digitalisimo_AI_Content_Media::permission( array( 'action' => 'replace', 'media_id' => $mostrador, 'with_id' => $nueva ) );
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'no puede cambiar' ), 'M9: ni lo reemplaza' );
$GLOBALS['user'] = 1;
$err = Digitalisimo_AI_Content_Media::permission( array( 'action' => 'replace', 'media' => 'Bodega', 'with' => 'Lista de precios' ) );
check( is_wp_error( $err ) && 0 === strpos( $err->get_error_code(), 'digitalisimo_ia_content_media_' ) && $T::not_applied( $err ), 'M9: un rechazo es un «no se hizo» para el Asistente (' . ( is_wp_error( $err ) ? $err->get_error_code() : '' ) . ')' );
$def = Digitalisimo_AI_Content_Media::definition();
check( false === $def['input_schema']['additionalProperties'] && ! isset( $def['input_schema']['properties']['url'] ) && false !== strpos( $def['description'], 'no se puede' ), 'M9: la herramienta no acepta direcciones de internet y lo dice' );

/* ---------------- M10 ---------------- */
define( 'MEDIA_TRASH', true );
$fresh();
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'media' => 'Mostrador' ), 'quita el mostrador' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a mandar a la papelera de medios la imagen «Mostrador»' ) && false === strpos( $card['text'], 'No se puede deshacer' ) && ! empty( $card['undo'] ) && empty( $card['ack'] ), 'M10: con la papelera de medios, la tarjeta dice papelera y que se puede deshacer: ' . t_json( $card ?: $said() ) );
$r = t_yes( $ev );
check( 'ok' === ( $r['status'] ?? '' ) && 'trash' === $P( $mostrador )->post_status && is_file( DIR . 'mostrador.jpg' ), 'M10: va a la papelera y su archivo sigue: ' . t_json( $r ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a sacar de la papelera de medios un archivo («Mostrador»).' ), 'M10: la tarjeta de deshacer: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( 'inherit' === $P( $mostrador )->post_status, 'M10: deshacer lo regresa a la biblioteca' );

/* ---------------- R9: al desinstalar se van las copias y sus registros, y nada más ---------------- */
@mkdir( UPLOADS . '/digitalisimo-ai-undo/abc', 0777, true );
file_put_contents( UPLOADS . '/digitalisimo-ai-undo/abc/foto.jpg', 'x' );
file_put_contents( UPLOADS . '/digitalisimo-ai-undo/index.php', 'x' );
file_put_contents( DIR . 'queda.jpg', 'x' );
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public function query( $sql ) { return 0; } };
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) { function wp_clear_scheduled_hook( $h ) { return 0; } }
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; } }
define( 'WP_UNINSTALL_PLUGIN', true );
include dirname( __DIR__ ) . '/digitalisimo-ia-tools/uninstall.php';
check( ! file_exists( UPLOADS . '/digitalisimo-ai-undo' ) && ! isset( $GLOBALS['options'][ Digitalisimo_AI_Content_Media::CHANGES ] ) && is_file( DIR . 'queda.jpg' ), 'R9: desinstalar borra las copias para deshacer y su registro, no los archivos del sitio' );

// Limpieza de la carpeta temporal.
foreach ( array_merge( glob( DIR . '*' ), glob( UPLOADS . '/digitalisimo-ai-undo/*/*' ), glob( UPLOADS . '/digitalisimo-ai-undo/*' ) ) as $f ) is_dir( $f ) ? @rmdir( $f ) : @unlink( $f );

echo "OK ia-assistant-contenido-medios: {$GLOBALS['checks']} comprobaciones\n";
