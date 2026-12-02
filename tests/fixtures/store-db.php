<?php
/**
 * Lo que agregan las pruebas de los módulos «Complementos de producto» y «Códigos QR por pedido» de DIGITALÍSIMO Tienda
 * al WordPress simulado de tests/fixtures/store-wp.php (que se carga antes):
 * - una base de datos simulada ($wpdb) que entiende sólo las consultas de estos módulos: el candado (INSERT IGNORE,
 *   UPDATE condicionado y DELETE en la tabla de opciones), las metas de pedidos con y sin las tablas propias de
 *   WooCommerce y los conteos de complementos en uso;
 * - pedidos con metas que se guardan aparte del objeto (como la base real: un objeto cargado antes no ve lo que otro
 *   guardó después), notas, estado y renglones;
 * - productos con metas y precios, entradas (los grupos), categorías y renglones de pedido.
 * Nada sale de la máquina.
 */
$GLOBALS['store_db'] = array( 'options' => array(), 'orders_meta' => array(), 'orders' => array(), 'posts' => array(), 'post_meta' => array(), 'terms' => array(), 'object_terms' => array(), 'termmeta' => array(), 'next_post' => 500, 'queries' => array(), 'results' => array() );

class Store_Test_Wpdb {
	public $prefix = 'wp_', $options = 'wp_options', $posts = 'wp_posts', $postmeta = 'wp_postmeta', $termmeta = 'wp_termmeta', $term_taxonomy = 'wp_term_taxonomy';
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $query );
	}
	private function values( $query ) { preg_match_all( "/'((?:[^'\\\\]|\\\\.)*)'/", $query, $m ); return array_map( 'stripslashes', $m[1] ); }
	public function query( $query ) {
		$GLOBALS['store_db']['queries'][] = $query;
		$db = &$GLOBALS['store_db'];
		$v  = $this->values( $query );
		if ( 0 === strpos( $query, 'INSERT IGNORE INTO wp_options' ) ) {
			if ( array_key_exists( $v[0], $db['options'] ) ) return 0;
			$db['options'][ $v[0] ] = $v[1];
			return 1;
		}
		if ( 0 === strpos( $query, 'UPDATE wp_options SET option_value' ) ) {
			if ( isset( $db['options'][ $v[1] ] ) && $db['options'][ $v[1] ] === $v[2] ) { $db['options'][ $v[1] ] = $v[0]; return 1; }
			return 0;
		}
		// Cuenta atómica de usos de campañas: UPDATE condicionado (sube sólo si queda; baja sin pasar de 0).
		if ( preg_match( "/^UPDATE wp_termmeta SET meta_value = meta_value ([+-]) 1 WHERE term_id = (\\d+) AND meta_key = '([^']+)'(?: AND meta_value \\+ 0 ([<>]) (\\d+))?$/", $query, $m ) ) {
			if ( ! isset( $db['termmeta'][ (int) $m[2] ][ $m[3] ] ) ) return 0;
			$now = (int) $db['termmeta'][ (int) $m[2] ][ $m[3] ];
			if ( isset( $m[4] ) && '' !== $m[4] && ( '<' === $m[4] ? ! ( $now < (int) $m[5] ) : ! ( $now > (int) $m[5] ) ) ) return 0;
			$db['termmeta'][ (int) $m[2] ][ $m[3] ] = (string) ( '+' === $m[1] ? $now + 1 : $now - 1 );
			return 1;
		}
		if ( 0 === strpos( $query, 'DELETE FROM wp_options' ) ) {
			$suffix = substr( $v[1], 1 );
			if ( isset( $db['options'][ $v[0] ] ) && substr( $db['options'][ $v[0] ], -strlen( $suffix ) ) === $suffix ) { unset( $db['options'][ $v[0] ] ); return 1; }
			return 0;
		}
		throw new RuntimeException( 'Consulta no simulada: ' . $query );
	}
	public function get_var( $query ) {
		$GLOBALS['store_db']['queries'][] = $query;
		$db = $GLOBALS['store_db'];
		$v  = $this->values( $query );
		if ( 0 === strpos( $query, 'SELECT option_value FROM wp_options' ) ) return $db['options'][ $v[0] ] ?? null;
		if ( preg_match( '/^SELECT meta_value FROM wp_termmeta WHERE term_id = (\d+) AND meta_key = /', $query, $m ) ) return $db['termmeta'][ (int) $m[1] ][ $v[0] ] ?? null;
		if ( 0 === strpos( $query, 'SELECT COUNT(DISTINCT m.term_id) FROM wp_termmeta' ) ) {
			$n = 0;
			foreach ( $db['termmeta'] as $term => $meta ) if ( array_filter( array_intersect_key( $meta, array_flip( array( '_digitalisimo_campaign_start', '_digitalisimo_campaign_end', '_digitalisimo_campaign_limit' ) ) ), 'strlen' ) ) $n++;
			return $n;
		}
		if ( preg_match( '/^SELECT meta_value FROM wp_(?:wc_orders_meta|postmeta) WHERE (?:order_id|post_id) = (\d+) AND meta_key = /', $query, $m ) ) {
			$this->check_table( $query );
			return $db['orders_meta'][ (int) $m[1] ][ $v[0] ] ?? null;
		}
		if ( false !== strpos( $query, 'woocommerce_order_itemmeta' ) ) {
			$n = 0;
			foreach ( $GLOBALS['store_db']['item_meta_values'] ?? array() as $value ) if ( false !== strpos( $value, $v[0] ? trim( $v[0], '%' ) : '' ) ) $n++;
			return $n;
		}
		if ( preg_match( '/^SELECT (?:status FROM wp_wc_orders WHERE id|post_status FROM wp_posts WHERE ID) = (\d+)/', $query, $m ) ) {
			$this->check_table( $query );
			return isset( $db['orders'][ (int) $m[1] ] ) ? 'wc-' . $db['orders'][ (int) $m[1] ]['status'] : null;
		}
		if ( false !== strpos( $query, "post_type = 'global_product_addon' AND post_status = 'publish'" ) ) {
			return count( array_filter( $db['posts'], function ( $p ) { return 'global_product_addon' === $p->post_type && 'publish' === $p->post_status; } ) );
		}
		if ( false !== strpos( $query, "m.meta_key = '_product_addons'" ) ) {
			$n = 0;
			foreach ( $GLOBALS['store_products'] ?? array() as $product ) if ( ! empty( $product->meta['_product_addons'] ) ) $n++;
			return $n;
		}
		return 0;
	}
	/** Las consultas de informes devuelven las filas que la prueba dejó en store_db['results'][<texto que identifica la consulta>]. */
	public function get_results( $query, $output = 'OBJECT' ) {
		$GLOBALS['store_db']['queries'][] = $query;
		foreach ( $GLOBALS['store_db']['results'] as $needle => $rows ) if ( false !== strpos( $query, $needle ) ) { $this->check_table( $query ); return $rows; }
		return array();
	}
	public function get_col( $query ) {
		$GLOBALS['store_db']['queries'][] = $query;
		$v = $this->values( $query );
		if ( false !== strpos( $query, 'BINARY m.meta_value' ) ) {
			$this->check_table( $query );
			$out = array();
			foreach ( $GLOBALS['store_db']['orders_meta'] as $id => $meta ) if ( isset( $meta[ $v[0] ] ) && $meta[ $v[0] ] === $v[1] && 'trash' !== ( $GLOBALS['store_db']['orders'][ $id ]['status'] ?? '' ) ) $out[] = $id;
			return $out;
		}
		return array();
	}
	/** La consulta debe ir a la tabla del modo de pedidos en uso. */
	private function check_table( $query ) {
		$hpos = 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' );
		if ( $hpos !== ( false !== strpos( $query, 'wc_orders' ) ) ) throw new RuntimeException( 'Tabla equivocada para el modo de pedidos: ' . $query );
	}
}
$GLOBALS['wpdb'] = new Store_Test_Wpdb();

// Pedidos.
class Store_Test_Item {
	public $name, $qty, $meta = array(), $product_id, $variation_id = 0, $total = 0.0, $subtotal = 0.0;
	public function __construct( $name = 'Producto', $qty = 1, $product_id = 0, $total = 0.0 ) { $this->name = $name; $this->qty = $qty; $this->product_id = $product_id; $this->total = (float) $total; $this->subtotal = (float) $total; }
	public function get_variation_id() { return $this->variation_id; }
	public function get_total() { return $this->total; }
	public function get_subtotal() { return $this->subtotal; }
	public function get_name() { return $this->name; }
	public function get_quantity() { return $this->qty; }
	public function get_product_id() { return $this->product_id; }
	public function add_meta_data( $key, $value ) { $this->meta[] = array( $key, $value ); }
	public function get_meta( $key, $single = true ) { foreach ( $this->meta as $m ) if ( $m[0] === $key ) return $m[1]; return ''; }
	public function update_meta_data( $key, $value ) { foreach ( $this->meta as $i => $m ) if ( $m[0] === $key ) { $this->meta[ $i ][1] = $value; return; } $this->meta[] = array( $key, $value ); }
	public function save() { return 1; }
}
class Store_Test_Order {
	public $id, $meta;
	public function __construct( $id ) { $this->id = $id; $this->meta = $GLOBALS['store_db']['orders_meta'][ $id ] ?? array(); }
	public function get_id() { return $this->id; }
	public function get_type() { return $GLOBALS['store_db']['orders'][ $this->id ]['type'] ?? 'shop_order'; }
	public function get_meta( $key, $single = true ) { return $this->meta[ $key ] ?? ''; }
	public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
	public function delete_meta_data( $key ) { unset( $this->meta[ $key ] ); }
	public function save_meta_data() { $GLOBALS['store_db']['orders_meta'][ $this->id ] = $this->meta; $GLOBALS['store_db']['orders'][ $this->id ]['saves'] = ( $GLOBALS['store_db']['orders'][ $this->id ]['saves'] ?? 0 ) + 1; }
	public function get_status() { return $GLOBALS['store_db']['orders'][ $this->id ]['status']; }
	public function is_paid() { return in_array( $this->get_status(), array( 'processing', 'completed' ), true ); }
	public function update_status( $status, $note = '' ) { $GLOBALS['store_db']['orders'][ $this->id ]['status'] = $status; if ( $note ) $this->add_order_note( $note ); }
	public function add_order_note( $note ) { $GLOBALS['store_db']['orders'][ $this->id ]['notes'][] = $note; }
	public function get_items( $type = 'line_item' ) { if ( 'coupon' === $type ) return $this->get_items_of( 'coupon' ); return $GLOBALS['store_db']['orders'][ $this->id ]['items'] ?? array( new Store_Test_Item( 'Taladro', 2 ) ); }
	public function get_customer_id() { return (int) ( $GLOBALS['store_db']['orders'][ $this->id ]['customer'] ?? 0 ); }
	public function get_order_key() { return 'wc_order_clave' . $this->id; }
	public function get_payment_method_title() { return $GLOBALS['store_db']['orders'][ $this->id ]['payment'] ?? 'Transferencia'; }
	public function get_billing_first_name() { return 'Ana'; }
	public function get_billing_last_name() { return 'Pérez'; }
	public function get_order_number() { return (string) $this->id; }
	public function get_formatted_order_total() { return '<span>$1,000.00</span>'; }
	// Lo que usan las ofertas tras la compra y las campañas (pedidos hijos, montos, cupones).
	private function row( $key, $default = null ) { return $GLOBALS['store_db']['orders'][ $this->id ][ $key ] ?? $default; }
	private function put( $key, $value ) { $GLOBALS['store_db']['orders'][ $this->id ][ $key ] = $value; }
	public function get_total() { return (float) $this->row( 'total', 1000.0 ); }
	public function get_parent_id() { return (int) $this->row( 'parent', 0 ); }
	public function set_parent_id( $id ) { $this->put( 'parent', (int) $id ); }
	public function get_currency() { return $this->row( 'currency', 'MXN' ); }
	public function set_currency( $c ) { $this->put( 'currency', $c ); }
	public function get_address( $type = 'billing' ) { return $this->row( 'address_' . $type, array( 'first_name' => 'Ana', 'country' => 'MX', 'postcode' => '64000' ) ); }
	public function set_address( $address, $type = 'billing' ) { $this->put( 'address_' . $type, $address ); }
	public function get_payment_method() { return $this->row( 'payment_method', '' ); }
	public function set_payment_method( $m ) { $this->put( 'payment_method', $m ); }
	public function set_payment_method_title( $t ) { $this->put( 'payment', $t ); }
	public function set_prices_include_tax( $v ) {}
	public function add_product( $product, $qty = 1, $args = array() ) {
		$items   = $this->row( 'items', array() );
		$items[] = new Store_Test_Item( $product->get_name(), $qty, $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), $args['total'] ?? 0 );
		$this->put( 'items', $items );
		return count( $items );
	}
	public function get_item( $id ) { $items = $this->row( 'items', array() ); return $items[ $id - 1 ] ?? null; }
	public function calculate_totals( $taxes = true ) { $t = 0.0; foreach ( $this->get_items() as $i ) $t += $i->get_total(); $this->put( 'total', round( $t, 2 ) ); return round( $t, 2 ); }
	public function set_status( $s ) { $this->put( 'status', $s ); }
	public function save() { $this->save_meta_data(); return $this->id; }
	public function get_checkout_payment_url() { return 'https://tienda.test/finalizar-compra/order-pay/' . $this->id . '/?pay_for_order=true&key=' . $this->get_order_key(); }
	public function get_checkout_order_received_url() { return 'https://tienda.test/finalizar-compra/order-received/' . $this->id . '/?key=' . $this->get_order_key(); }
	public function get_coupon_codes() { return array_keys( $this->row( 'coupons', array() ) ); }
	public function get_date_created() { return new Store_Test_Date( $this->row( 'created', time() ) ); }
	public function get_billing_email() { return $this->row( 'email', 'ana@example.test' ); }
	public function delete( $force = false ) { unset( $GLOBALS['store_db']['orders'][ $this->id ], $GLOBALS['store_db']['orders_meta'][ $this->id ] ); return true; }
	public function get_items_of( $type ) { $c = $this->row( 'coupons', array() ); return 'coupon' === $type ? array_map( function ( $code, $discount ) { return new Store_Test_Coupon_Item( $code, $discount ); }, array_keys( $c ), array_values( $c ) ) : $this->get_items(); }
}
class Store_Test_Date { public $t; public function __construct( $t ) { $this->t = (int) $t; } public function getTimestamp() { return $this->t; } }
class Store_Test_Coupon_Item { public $code, $discount; public function __construct( $c, $d ) { $this->code = $c; $this->discount = (float) $d; } public function get_code() { return $this->code; } public function get_discount() { return $this->discount; } }
function wc_create_order( $args = array() ) {
	$id = ++$GLOBALS['store_db']['next_post'];
	$GLOBALS['store_db']['orders'][ $id ]      = array( 'status' => 'pending', 'type' => 'shop_order', 'notes' => array(), 'items' => array(), 'total' => 0.0, 'parent' => (int) ( $args['parent'] ?? 0 ), 'customer' => (int) ( $args['customer_id'] ?? 0 ), 'created_via' => $args['created_via'] ?? '' );
	$GLOBALS['store_db']['orders_meta'][ $id ] = array();
	return new Store_Test_Order( $id );
}
function store_test_order( $id, $status = 'processing', $meta = array() ) {
	$GLOBALS['store_db']['orders'][ $id ]      = array( 'status' => $status, 'type' => 'shop_order', 'notes' => array() );
	$GLOBALS['store_db']['orders_meta'][ $id ] = $meta;
	return new Store_Test_Order( $id );
}
function is_user_logged_in() { return get_current_user_id() > 0; }
function wc_get_orders( $args ) { $out = array(); foreach ( $GLOBALS['store_db']['orders'] as $id => $o ) if ( ! isset( $args['billing_email'] ) || ( $o['email'] ?? '' ) === $args['billing_email'] ) $out[] = new Store_Test_Order( $id ); return $out; }
function wc_get_order( $id ) { $id = is_object( $id ) ? $id->get_id() : (int) $id; return isset( $GLOBALS['store_db']['orders'][ $id ] ) ? new Store_Test_Order( $id ) : false; }

// Productos con metas y precios.
class Store_Test_Meta_Product {
	public $id, $meta = array(), $price, $regular, $sale = '', $type = 'simple', $parent = 0, $cats = array(), $saves = 0;
	public function __construct( $id, $price, $cats = array(), $meta = array() ) { $this->id = $id; $this->price = $price; $this->regular = $price; $this->cats = $cats; $this->meta = $meta; }
	public function get_id() { return $this->id; }
	public function get_parent_id() { return $this->parent; }
	public function get_category_ids() { return $this->cats; }
	public function is_type( $type ) { return $this->type === $type; }
	public function get_meta( $key, $single = true ) { return $this->meta[ $key ] ?? ''; }
	public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
	public function delete_meta_data( $key ) { unset( $this->meta[ $key ] ); }
	public function save() { $this->saves++; }
	public function get_price( $context = 'view' ) { return $this->price; }
	public function set_price( $price ) { $this->price = $price; }
	public function get_regular_price( $context = 'view' ) { return $this->regular; }
	public function set_regular_price( $price ) { $this->regular = $price; }
	public function get_sale_price( $context = 'view' ) { return $this->sale; }
	public function set_sale_price( $price ) { $this->sale = $price; }
	public function get_name() { return 'Producto ' . $this->id; }
}
/** Una copia del producto, como la que pone WooCommerce en cada renglón del carrito. */
function store_test_fresh( $id ) { return clone $GLOBALS['store_products'][ $id ]; }

// Entradas (los grupos), sus metas y las categorías.
function get_post( $id ) { return $GLOBALS['store_db']['posts'][ (int) $id ] ?? null; }
function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
function store_test_get_posts( $args ) {
	$status = (array) $args['post_status'];
	$out    = array();
	foreach ( $GLOBALS['store_db']['posts'] as $id => $post ) if ( $post->post_type === $args['post_type'] && in_array( $post->post_status, $status, true ) ) $out[] = $id;
	return $out;
}
function wp_insert_post( $postarr, $wp_error = false ) {
	$id = ++$GLOBALS['store_db']['next_post'];
	$GLOBALS['store_db']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $postarr['post_type'], 'post_status' => $postarr['post_status'], 'post_title' => $postarr['post_title'] );
	return $id;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$post = get_post( $postarr['ID'] );
	if ( ! $post ) return 0;
	foreach ( array( 'post_status', 'post_title' ) as $key ) if ( isset( $postarr[ $key ] ) ) $post->$key = $postarr[ $key ];
	return $post->ID;
}
function wp_trash_post( $id ) { $p = get_post( $id ); if ( $p ) $p->post_status = 'trash'; return $p; }
function wp_untrash_post( $id ) { $p = get_post( $id ); if ( $p ) $p->post_status = 'draft'; return $p; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['wp']['posts_meta'][ $id ][ $key ] = $value; return true; }
function wp_get_object_terms( $id, $taxonomy, $args = array() ) { return $GLOBALS['store_db']['object_terms'][ $id ] ?? array(); }
function wp_set_object_terms( $id, $terms, $taxonomy ) { $GLOBALS['store_db']['object_terms'][ $id ] = array_map( 'intval', (array) $terms ); return $terms; }
function get_term( $id, $taxonomy = '' ) { return $GLOBALS['store_db']['terms'][ (int) $id ] ?? null; }
function get_term_by( $field, $value, $taxonomy ) { foreach ( $GLOBALS['store_db']['terms'] as $term ) if ( ( 'slug' === $field && $term->slug === $value ) || ( 'name' === $field && $term->name === $value ) ) return $term; return false; }
function store_test_term( $id, $name, $taxonomy = 'product_cat' ) { $GLOBALS['store_db']['terms'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => sanitize_title( $name ), 'taxonomy' => $taxonomy ); }
function get_terms( $args = array() ) { $out = array(); foreach ( $GLOBALS['store_db']['terms'] as $term ) if ( ! isset( $args['taxonomy'] ) || ( $term->taxonomy ?? 'product_cat' ) === $args['taxonomy'] ) $out[] = $term; return $out; }
function wp_insert_term( $name, $taxonomy, $args = array() ) { foreach ( $GLOBALS['store_db']['terms'] as $t ) if ( $t->name === $name && ( $t->taxonomy ?? '' ) === $taxonomy ) return new WP_Error( 'term_exists', 'Ya existe una con ese nombre.' ); $id = ++$GLOBALS['store_db']['next_post']; store_test_term( $id, $name, $taxonomy ); return array( 'term_id' => $id, 'term_taxonomy_id' => $id ); }
function wp_update_term( $id, $taxonomy, $args ) { if ( isset( $GLOBALS['store_db']['terms'][ $id ], $args['name'] ) ) $GLOBALS['store_db']['terms'][ $id ]->name = $args['name']; return array( 'term_id' => $id ); }
function wp_delete_term( $id, $taxonomy ) { unset( $GLOBALS['store_db']['terms'][ $id ], $GLOBALS['store_db']['termmeta'][ $id ] ); foreach ( $GLOBALS['store_db']['object_terms'] as $o => $ts ) $GLOBALS['store_db']['object_terms'][ $o ] = array_values( array_diff( $ts, array( $id ) ) ); return true; }
function wp_remove_object_terms( $object, $terms, $taxonomy ) { $GLOBALS['store_db']['object_terms'][ $object ] = array_values( array_diff( $GLOBALS['store_db']['object_terms'][ $object ] ?? array(), array_map( 'intval', (array) $terms ) ) ); return true; }
function get_objects_in_term( $term, $taxonomy ) { $out = array(); foreach ( $GLOBALS['store_db']['object_terms'] as $o => $ts ) if ( in_array( (int) $term, $ts, true ) ) $out[] = $o; return $out; }
function get_term_meta( $id, $key, $single = false ) { return $GLOBALS['store_db']['termmeta'][ (int) $id ][ $key ] ?? ''; }
function update_term_meta( $id, $key, $value ) { $GLOBALS['store_db']['termmeta'][ (int) $id ][ $key ] = is_scalar( $value ) ? (string) $value : $value; return true; }
function add_term_meta( $id, $key, $value, $unique = false ) { if ( $unique && isset( $GLOBALS['store_db']['termmeta'][ (int) $id ][ $key ] ) ) return false; $GLOBALS['store_db']['termmeta'][ (int) $id ][ $key ] = (string) $value; return true; }
function delete_term_meta( $id, $key ) { unset( $GLOBALS['store_db']['termmeta'][ (int) $id ][ $key ] ); return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function post_type_exists( $type ) { return false; }
function register_post_type( $type, $args ) { $GLOBALS['wp']['post_types'][ $type ] = $args; }
function register_taxonomy_for_object_type( $taxonomy, $type ) { return true; }

// Funciones de texto y de la tienda que usan los módulos.
function sanitize_title( $text ) { $text = strtolower( remove_accents_simple( (string) $text ) ); return trim( preg_replace( '/[^a-z0-9]+/', '-', $text ), '-' ); }
function remove_accents_simple( $text ) { return strtr( $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N' ) ); }
function sanitize_text_field( $text ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function is_email( $email ) { return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ); }
function esc_url_raw( $url ) { return (string) $url; }
function wc_price( $amount ) { return '<span class="amount">$' . number_format( (float) $amount, 2 ) . '</span>'; }
function get_permalink( $id ) { return 'https://tienda.test/producto/' . $id . '/'; }
function home_url( $path = '' ) { return 'https://tienda.test' . $path; }
function add_query_arg( $key, $value = null, $url = '' ) { if ( is_array( $key ) ) { $url = $value; $args = $key; } else { $args = array( $key => $value ); } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function shortcode_exists( $tag ) { return isset( $GLOBALS['wp']['shortcodes'][ $tag ] ); }
function add_shortcode( $tag, $callback ) { $GLOBALS['wp']['shortcodes'][ $tag ] = $callback; }
