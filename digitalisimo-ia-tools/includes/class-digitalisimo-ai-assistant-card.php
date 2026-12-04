<?php
defined( 'ABSPATH' ) || exit;

/**
 * La tarjeta de confirmación en palabras del dueño (caso plomerito 4 del 2026-11-27: «el asistente lo veo muy técnico,
 * debe ser fácil de usar para el usuario sin nada de conocimientos que sólo quiere un sitio o tienda web»; la tarjeta
 * mostraba JSON crudo, «action», «per_page», «Agrandar los datos (54 caracteres)» y una casilla de «no tiene vuelta
 * atrás» para una simple revisión).
 *
 * El texto lo arma ESTE servidor a partir de la herramienta, la acción y los datos que se ejecutarán (plantillas por
 * acción y un respaldo genérico llano), nunca el modelo: así la tarjeta no puede decir algo distinto de lo que hará.
 * - `text`: una frase, «Voy a cambiar en el producto «X» el precio de oferta a $7,500.».
 * - `undo`: sólo cuando de verdad se puede deshacer desde el Asistente («Puedes deshacerlo después.»).
 * - `final`: una frase simple cuando de verdad no tiene vuelta atrás (borrar, un correo al cliente, dinero).
 * - `ack`: la casilla extra, SÓLO en lo que borra o mueve dinero (el servidor la exige al confirmar).
 * - `warnings`: lo arriesgado de los datos, en llano (enlaces a otros sitios, código, invisibles, claves).
 * - `details`: plegado en «Ver detalles», la lista corta de lo que cambia en español llano («Títulos principales: letra
 *   Lato, delgada», «Precio normal de «Camisa roja»: de $299 a $249»); lo que no se dice así se cuenta («y 3 cambios
 *   más de diseño»). Los datos técnicos, nunca en la tarjeta: en la bitácora del Asistente (resumidos) y, completos,
 *   en la acción guardada en la conversación.
 * Lo que no conoce sale con el respaldo genérico; si la entrada lleva algo que la plantilla no nombra, la frase lo dice
 * («y otros 2 datos»), nunca lo calla.
 */
final class Digitalisimo_AI_Assistant_Card {
	/** Cómo se llama cada dato para el dueño (productos, variaciones, catálogo, cupones y lo común). */
	const FIELDS = array(
		'name'                => 'el nombre',
		'title'               => 'el título',
		'regular_price'       => 'el precio normal',
		'sale_price'          => 'el precio de oferta',
		'price'               => 'el precio',
		'description'         => 'la descripción',
		'short_description'   => 'la descripción corta',
		'sku'                 => 'el código del producto',
		'stock_quantity'      => 'las existencias',
		'manage_stock'        => 'el control de existencias',
		'stock_status'        => 'la disponibilidad',
		'backorders'          => 'la venta sin existencias',
		'weight'              => 'el peso',
		'dimensions'          => 'las medidas',
		'length'              => 'el largo',
		'width'               => 'el ancho',
		'height'              => 'el alto',
		'images'              => 'las fotos',
		'image'               => 'la foto',
		'categories'          => 'las categorías',
		'tags'                => 'las etiquetas',
		'brands'              => 'las marcas',
		'featured'            => 'si sale como destacado',
		'catalog_visibility'  => 'dónde se muestra',
		'date_on_sale_from'   => 'el inicio de la oferta',
		'date_on_sale_to'     => 'el fin de la oferta',
		'shipping_class'      => 'el tipo de envío',
		'tax_status'          => 'los impuestos',
		'tax_class'           => 'los impuestos',
		'attributes'          => 'las opciones (talla, color…)',
		'default_attributes'  => 'las opciones elegidas al abrirlo',
		'slug'                => 'la dirección',
		'button_text'         => 'el texto del botón',
		'external_url'        => 'el enlace a la otra tienda',
		'menu_order'          => 'el orden',
		'reviews_allowed'     => 'si acepta reseñas',
		'purchase_note'       => 'la nota después de comprar',
		'parent'              => 'la categoría de arriba',
		'display'             => 'cómo se muestra',
		'code'                => 'el código',
		'amount'              => 'el descuento',
		'discount_type'       => 'el tipo de descuento',
		'date_expires'        => 'la fecha en que vence',
		'usage_limit'         => 'cuántas veces se puede usar',
		'free_shipping'       => 'el envío gratis',
		'minimum_amount'      => 'la compra mínima',
		'maximum_amount'      => 'la compra máxima',
		'individual_use'      => 'si se puede juntar con otros cupones',
		'enabled'             => 'si está activo',
		'value'               => 'el valor',
		'status'              => 'el estado',
		'note'                => 'la nota',
		'reason'              => 'el motivo',
		'first_name'          => 'el nombre',
		'last_name'           => 'el apellido',
		'email'               => 'el correo',
		'billing'             => 'los datos de cobro',
		'shipping'            => 'los datos de envío',
		'settings'            => 'la configuración',
		'locations'           => 'los lugares',
		'meta_data'           => 'datos internos',
		'downloads'           => 'los archivos para descargar',
		// SEO.
		'keywords'            => 'las palabras clave',
		'canonical'           => 'la dirección principal',
		'noindex'             => 'si se oculta de Google',
		'nofollow'            => 'si Google no sigue sus enlaces',
		'social_title'        => 'el título al compartir en redes',
		'social_description'  => 'la descripción al compartir en redes',
		'breadcrumb_title'    => 'su nombre en la ruta de navegación',
		'schema_type'         => 'el tipo de contenido que le dice a Google',
		'source'              => 'la dirección de antes',
		'target'              => 'la dirección nueva',
	);


	/**
	 * «Ver detalles» en español llano (queja del dueño del 2026-12-03: «la gente no necesita estas respuestas, no saben
	 * ni qué onda; puro idioma nivel primaria»; la tarjeta de estilos mostraba «Partes › #1 › Tag: h1», «Css: font-family…»
	 * y «Mode: patch»). Una lista corta de lo que cambia, dicho como lo diría una persona; lo que no se puede decir así se
	 * cuenta en una sola línea («y 3 cambios más de diseño»). Los datos técnicos quedan para el soporte (bitácora).
	 */
	const DETAIL_ROWS = 12;

	/** Las etiquetas de la página como las llama el dueño. */
	const TAGS = array(
		'h1'         => 'Títulos principales',
		'h2'         => 'Subtítulos',
		'h3'         => 'Títulos pequeños',
		'h4'         => 'Títulos más pequeños',
		'h5'         => 'Títulos más pequeños',
		'h6'         => 'Títulos más pequeños',
		'p'          => 'Texto',
		'span'       => 'Texto',
		'a'          => 'Enlaces',
		'button'     => 'Botones',
		'li'         => 'Listas',
		'ul'         => 'Listas',
		'ol'         => 'Listas',
		'blockquote' => 'Citas',
		'strong'     => 'Texto en negritas',
		'em'         => 'Texto en cursiva',
		'small'      => 'Texto pequeño',
		'label'      => 'Nombres de los campos',
		'figcaption' => 'Pies de foto',
		'body'       => 'Todo el sitio',
	);

	/** Tamaño de letra de cada etiqueta en los navegadores, para decir «más grande» o «más chica». */
	const TAG_SIZES = array( 'h1' => 32, 'h2' => 24, 'h3' => 18.72, 'h4' => 16, 'h5' => 13.28, 'h6' => 10.72, 'small' => 13.33 );

	/** Nombres de las filas que, con «si…» o en inglés, no se leen bien. */
	const DETAIL_LABELS = array(
		'featured'        => 'Destacado',
		'manage_stock'    => 'Control de existencias',
		'reviews_allowed' => 'Acepta reseñas',
		'individual_use'  => 'Sólo se usa sin otros cupones',
		'enabled'         => 'Activo',
		'noindex'         => 'Oculta en Google',
		'nofollow'        => 'Google no sigue sus enlaces',
		'free_shipping'   => 'Envío gratis',
	);

	/** Los datos de una dirección (cobro o envío). */
	const ADDRESS = array(
		'first_name' => 'Nombre',
		'last_name'  => 'Apellido',
		'company'    => 'Empresa',
		'address_1'  => 'Calle y número',
		'address_2'  => 'Colonia o interior',
		'city'       => 'Ciudad',
		'state'      => 'Estado',
		'postcode'   => 'Código postal',
		'country'    => 'País',
		'email'      => 'Correo',
		'phone'      => 'Teléfono',
	);

	/** Los ajustes de una forma de pago que se pueden nombrar. */
	const GATEWAY_SETTINGS = array(
		'title'           => 'el nombre que ven tus clientes',
		'description'     => 'la descripción',
		'instructions'    => 'las instrucciones',
		'email'           => 'el correo',
		'receiver_email'  => 'el correo que recibe los pagos',
		'account_details' => 'los datos de la cuenta',
		'account_name'    => 'el nombre de la cuenta',
		'account_number'  => 'el número de cuenta',
		'bank_name'       => 'el banco',
		'testmode'        => 'el modo de prueba',
		'sandbox'         => 'el modo de prueba',
	);

	/** Los ajustes de la tienda que se pueden nombrar (sin el «woocommerce_» de adelante). */
	const STORE_SETTINGS = array(
		'currency'                => 'la moneda',
		'currency_pos'            => 'dónde va el signo de la moneda',
		'price_thousand_sep'      => 'el separador de miles',
		'price_decimal_sep'       => 'el separador de decimales',
		'price_num_decimals'      => 'cuántos decimales lleva el precio',
		'store_address'           => 'la dirección',
		'store_address_2'         => 'la dirección (segunda línea)',
		'store_city'              => 'la ciudad',
		'store_postcode'          => 'el código postal',
		'default_country'         => 'el país',
		'allowed_countries'       => 'a qué países vendes',
		'ship_to_countries'       => 'a qué países envías',
		'calc_taxes'              => 'el cálculo de impuestos',
		'prices_include_tax'      => 'si los precios ya incluyen impuestos',
		'enable_coupons'          => 'el uso de cupones',
		'enable_reviews'          => 'las reseñas',
		'weight_unit'             => 'la unidad de peso',
		'dimension_unit'          => 'la unidad de medida',
		'manage_stock'            => 'el control de existencias',
		'notify_low_stock_amount' => 'el aviso de pocas existencias',
		'email_from_name'         => 'el nombre en los correos',
		'email_from_address'      => 'el correo que manda los avisos',
	);

	/** Lo que dice para qué es la llamada (qué, dónde, cuál): se usa en la frase, nunca es una fila. */
	const CONTEXT_KEYS = array( 'action', 'resource', 'product_id', 'variation_id', 'term_id', 'order_id', 'customer_id', 'coupon_id', 'post_id', 'document_id', 'change_id', 'force', 'per_page', 'page', 'dry_run', 'gateway_id', 'setting_id', 'group_id', 'zone_id', 'instance_id', 'method_id', 'id', 'api_refund', 'request_id', 'service' );

	/** Herramientas que la frase ya dice completas: sin «Ver detalles». */
	const SENTENCE_ONLY = array( 'elementor/publish-document', 'elementor/create-preview-link', 'elementor/build-composition', 'elementor/create-page', 'digitalisimo-sales/create-page', 'digitalisimo-seo/revert-post-seo', 'digitalisimo-hosting/domain-product' );

	/** Estados de un pedido, como los ve el dueño. */
	const ORDER_STATUS = array(
		'pending'    => 'Pendiente de pago',
		'processing' => 'Procesando',
		'on-hold'    => 'En espera',
		'completed'  => 'Completado',
		'cancelled'  => 'Cancelado',
		'refunded'   => 'Reembolsado',
		'failed'     => 'Fallido',
	);

	/** Lo que el respaldo genérico entiende como «borra» o «mueve dinero» en una acción desconocida. */
	const DELETE_VERBS = '/(^|[\s_\/-])(delete|remove|trash|purge|destroy|erase|drop|wipe|archive|reset|borrar|eliminar)([\s_\/-]|$)/i';
	const MONEY_VERBS  = '/(^|[\s_\/-])(refund|charge|pay|payment|purchase|buy|checkout|capture|cobrar|pagar|comprar|reembols)/i';
	const MAIL_VERBS   = '/(^|[\s_\/-])(send|mail|email|notify|correo|enviar)([\s_\/-]|$)/i';

	/**
	 * La tarjeta de una acción.
	 *
	 * @param array      $entry      Entrada del catálogo (Digitalisimo_AI_Assistant_Tools::catalog()).
	 * @param mixed      $input      La entrada que se ejecutará.
	 * @param string     $kind       write o destructive.
	 * @param array|null $simulation Lo que devolvió la simulación (`dry_run`), si la hubo.
	 * @return array{text:string,undo:bool,final:string,ack:bool,ack_label:string,warnings:string[],details:array}
	 */
	public static function build( array $entry, $input, $kind = 'destructive', $simulation = null ) {
		$input = is_array( $input ) ? $input : array();
		$name  = (string) ( $entry['name'] ?? '' );
		$card  = null;
		$own   = false;
		try {
			// Una herramienta que sabe decir en llano lo que hará (p. ej. publicar «Crear mi sitio»); si no, la plantilla.
			$card = apply_filters( 'digitalisimo_ai_assistant_card', null, $name, $input );
			$own  = is_array( $card );
			$card = $own ? $card : self::template( $name, $input, is_array( $simulation ) ? $simulation : null );
		} catch ( \Throwable $e ) {
			$card = null;
		}
		// «Ver detalles»: la herramienta que dice su propia frase trae sus filas (o ninguna); si no, las arma este servidor.
		$details = $own ? array_values( array_filter( (array) ( $card['details'] ?? array() ), 'is_array' ) ) : self::details( $entry, $input, is_array( $simulation ) ? $simulation : null );
		if ( ! is_array( $card ) || '' === trim( (string) ( $card['text'] ?? '' ) ) ) {
			$named = (bool) array_filter(
				$details,
				function ( $row ) {
					return '' !== (string) ( $row[0] ?? '' );
				}
			);
			$card  = self::generic( $entry, $input, (string) $kind, $named );
		}
		$card = array_merge( array( 'undo' => false, 'final' => '', 'ack' => false, 'ack_label' => '' ), $card );
		if ( $card['ack'] && '' === $card['ack_label'] ) {
			$card['ack_label'] = 'Sí, entiendo y quiero hacerlo.';
		}
		$stats            = Digitalisimo_AI_Assistant_Tools::card_stats( $input );
		$card['warnings'] = self::warnings( $stats );
		$card['details']  = $details;
		$card['text']     = self::sentence( (string) $card['text'] );
		return $card;
	}

	/** El texto que se muestra y se guarda, en una frase que empieza en mayúscula y termina en punto. */
	private static function sentence( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' === $text ) {
			return '';
		}
		if ( ! preg_match( '/[.!?…]$/u', $text ) ) {
			$text .= '.';
		}
		return $text;
	}

	/** Cómo se llama cada paso del trabajo plegado («Consulté: tus pedidos»), por herramienta. */
	const STEPS = array(
		'digitalisimo-woo/products'          => 'tus productos',
		'digitalisimo-woo/catalog'           => 'tu catálogo',
		'digitalisimo-woo/orders'            => 'tus pedidos',
		'digitalisimo-woo/customers'         => 'tus clientes',
		'digitalisimo-woo/coupons'           => 'tus cupones',
		'digitalisimo-woo/store-settings'    => 'los ajustes de tu tienda',
		'digitalisimo-woo/reports'           => 'tus ventas',
		'digitalisimo-woo/skydropx'          => 'tus envíos con Skydropx',
		'digitalisimo-hosting/settings'      => 'la venta de dominios y hosting',
		'digitalisimo-hosting/domain-product' => 'los productos de dominios',
		'digitalisimo-seo/get-post-seo'      => 'cómo se ve una página en Google',
		'digitalisimo-seo/analyze-post'      => 'el texto de una página para Google',
		'digitalisimo-seo/get-post-schema'   => 'la información que una página le da a Google',
		'digitalisimo-seo/get-post-links'    => 'los enlaces de una página',
		'digitalisimo-seo/get-link-report'   => 'los enlaces entre tus páginas',
		'digitalisimo-seo/get-redirections'  => 'las direcciones que mandan a otra página',
		'digitalisimo-seo/get-404-log'       => 'las páginas que tus visitantes no encontraron',
		'digitalisimo-seo/get-site-status'   => 'cómo te encuentra Google',
		'digitalisimo-seo/get-clusters'      => 'cómo se agrupan tus páginas por tema',
		'digitalisimo-seo/update-post-seo'   => 'lo que muestra Google de una página',
		'digitalisimo-seo/revert-post-seo'   => 'lo que muestra Google de una página',
		'digitalisimo-seo/create-redirection' => 'una dirección que manda a otra página',
		'digitalisimo-sales/list-templates'  => 'los diseños de página',
		'digitalisimo-sales/guide'           => 'la guía de venta',
		'digitalisimo-sales/create-page'     => 'tu página en borrador',
		'digitalisimo-ia/read-page-text'     => 'el texto de una página',
		'digitalisimo-ia/site-contact'       => 'tus datos de contacto',
		'digitalisimo-ia/open-assistant'     => 'el Asistente',
		'digitalisimo-tools/plugin-health'   => 'que todo cargue bien en tu sitio',
		'elementor/list-posts'               => 'tus páginas y entradas',
		'elementor/get-page-structure'       => 'cómo está armada una página',
		'elementor/create-page'              => 'tu página en borrador',
		'elementor/publish-document'         => 'publicar una página',
	);
	/** Pasos de tienda que dicen más que su herramienta, por acción. */
	const STEP_ACTIONS = array(
		'digitalisimo-woo/skydropx'       => array(
			'status'          => 'tu conexión con Skydropx',
			'audit_products'  => 'el peso y las medidas de tus productos para Skydropx',
			'quote'           => 'una cotización de envío con Skydropx',
			'label'           => 'la guía de un envío',
			'update_products' => 'el peso y las medidas de tus productos',
			'set_tracking'    => 'el rastreo de un pedido',
		),
		'digitalisimo-woo/store-settings' => array(),
	);

	/**
	 * El rótulo llano de un paso del trabajo (lo que la pantalla muestra plegado tras «Consulté», «Cambio»…). Lo que no
	 * conoce se queda con la etiqueta de la herramienta.
	 */
	public static function step( $ability, $input, $fallback = '' ) {
		$input  = is_array( $input ) ? $input : array();
		$action = strtolower( (string) ( $input['action'] ?? '' ) );
		if ( isset( self::STEP_ACTIONS[ $ability ][ $action ] ) ) {
			return self::STEP_ACTIONS[ $ability ][ $action ];
		}
		if ( 'digitalisimo-woo/store-settings' === $ability ) {
			$resource = strtolower( (string) ( $input['resource'] ?? '' ) );
			$by       = array( 'payment_gateway' => 'tus formas de pago', 'shipping_zone' => 'tus zonas de envío', 'shipping_zone_method' => 'tus formas de envío', 'shipping_zone_location' => 'tus zonas de envío', 'shipping_method' => 'tus formas de envío', 'tax_rate' => 'tus impuestos', 'tax_class' => 'tus impuestos' );
			if ( isset( $by[ $resource ] ) ) {
				return $by[ $resource ];
			}
		}
		if ( isset( self::STEPS[ $ability ] ) ) {
			return self::STEPS[ $ability ];
		}
		if ( 0 === strpos( (string) $ability, 'elementor/' ) ) {
			return 'el diseño de tus páginas';
		}
		return '' !== (string) $fallback ? (string) $fallback : 'una función de tu sitio';
	}

	/* ------------------------------------------------------------------ */
	/* Plantillas por herramienta y acción.                                 */
	/* ------------------------------------------------------------------ */

	private static function template( $name, array $input, $simulation ) {
		$action = strtolower( (string) ( $input['action'] ?? '' ) );
		switch ( $name ) {
			case 'digitalisimo-woo/products':
				return self::products( $action, $input, $simulation );
			case 'digitalisimo-woo/catalog':
				return self::catalog( $action, $input );
			case 'digitalisimo-woo/orders':
				return self::orders( $action, $input );
			case 'digitalisimo-woo/customers':
				return self::customers( $action, $input );
			case 'digitalisimo-woo/coupons':
				return self::coupons( $action, $input );
			case 'digitalisimo-woo/store-settings':
				return self::store_settings( $action, $input );
			case 'digitalisimo-woo/skydropx':
				return self::skydropx( $action, $input );
			case 'digitalisimo-hosting/settings':
				if ( 'manual-payment' === $action ) {
					$months = (int) ( $input['months'] ?? 0 );
					$period = array( 1 => 'un mes', 3 => 'tres meses', 6 => 'seis meses', 12 => 'un año', 24 => 'dos años', 36 => 'tres años' );
					$text   = 'Voy a registrar un pago que recibiste por otro lado y extender el servicio ' . ( isset( $period[ $months ] ) ? $period[ $months ] : 'el periodo que tiene contratado' );
					if ( ! empty( $input['renewed_elsewhere'] ) ) $text .= ', tomando el dominio como ya renovado por ti (lo compruebo antes)';
					elseif ( ! array_key_exists( 'renew_domain', $input ) || ! empty( $input['renew_domain'] ) ) $text .= ' y, si el dominio vence en ese tiempo, renovarlo con su registrador (eso usa el saldo de tu cuenta)';
					return array( 'text' => $text, 'final' => 'El servicio se reactiva y se cancelan los avisos y la suspensión de ese periodo.', 'ack' => true, 'ack_label' => 'Sí, ya recibí ese pago.' );
				}
				return 'update' === $action ? array( 'text' => 'Voy a cambiar ' . self::count_words( is_array( $input['data'] ?? null ) ? count( $input['data'] ) : 0, 'ajuste', 'ajustes' ) . ' de la venta de dominios y hosting de tu sitio' ) : null;
			case 'digitalisimo-hosting/domain-product':
				return self::domain_product( $action, $input );
			case 'digitalisimo-seo/update-post-seo':
				return self::seo_update( $input );
			case 'digitalisimo-seo/revert-post-seo':
				return array( 'text' => 'Voy a regresar a como estaba lo que Google muestra de ' . self::page( $input['post_id'] ?? 0 ) );
			case 'digitalisimo-seo/create-redirection':
				return self::redirection( $input );
			case 'digitalisimo-sales/create-page':
			case 'elementor/create-page':
				return self::create_page( $input );
			case 'elementor/publish-document':
				return array( 'text' => 'Voy a publicar ' . self::page( $input['post_id'] ?? ( $input['document_id'] ?? 0 ) ) . ': se verá en tu sitio en cuanto lo confirmes' );
			case 'elementor/update-page-settings':
				return self::page_settings( $input );
			case 'elementor/build-composition':
				$replace = 'replace_children' === ( $input['mode'] ?? '' );
				return $replace ? array( 'text' => 'Voy a reemplazar contenido de ' . self::page( $input['post_id'] ?? 0 ), 'final' => 'Lo que había en esa parte de la página se quita.', 'ack' => true, 'ack_label' => 'Sí, entiendo que se quita lo que había.' ) : array( 'text' => 'Voy a agregar contenido a ' . self::page( $input['post_id'] ?? 0 ) );
			case 'elementor/manage-site-parts':
				$out = array( 'text' => 'Voy a cambiar la cabecera, el pie u otra parte que se repite en tu sitio' );
				foreach ( (array) ( is_array( $input['operations'] ?? null ) ? $input['operations'] : array() ) as $op ) {
					if ( is_array( $op ) && in_array( (string) ( $op['action'] ?? '' ), array( 'delete', 'remove', 'trash' ), true ) ) {
						$out = array( 'text' => 'Voy a quitar la cabecera, el pie u otra parte que se repite en tu sitio', 'ack' => true, 'ack_label' => 'Sí, entiendo que se quita de todo el sitio.' );
					}
				}
				return $out;
			case 'elementor/manage-elements':
				return self::elements( $input );
			case 'elementor/create-preview-link':
				return array( 'text' => 'Voy a crear un enlace para que cualquiera que lo tenga pueda ver ' . self::page( $input['post_id'] ?? 0 ) . ' sin entrar a tu escritorio' );
			case 'elementor/manage-classes':
			case 'elementor/manage-default-styles':
			case 'elementor/manage-global-variable':
			case 'elementor/reorder-classes':
			case 'elementor/manage-component':
				return self::styles( $name, $input );
		}
		return null;
	}

	/** Productos y variaciones. */
	private static function products( $action, array $input, $simulation ) {
		$variation = 'variation' === strtolower( (string) ( $input['resource'] ?? '' ) );
		$data      = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$what      = $variation ? 'una variación de ' . self::product( $input['product_id'] ?? 0 ) : 'el producto ' . self::product( $input['product_id'] ?? 0 );
		switch ( $action ) {
			case 'update':
				$parts = self::changes( $data, self::sim_from( $simulation ) );
				return array(
					'text' => 'Voy a cambiar en ' . $what . ' ' . $parts,
					'undo' => self::woo_undo( 'products', 'update', $data ),
				);
			case 'create':
				$label = '' !== (string) ( $data['name'] ?? '' ) ? ' «' . self::clip( (string) $data['name'], 60 ) . '»' : '';
				$draft = in_array( (string) ( $data['status'] ?? 'draft' ), array( 'draft', 'pending' ), true );
				$price = isset( $data['regular_price'] ) && '' !== (string) $data['regular_price'] ? ' de ' . self::money( $data['regular_price'] ) : '';
				$more  = self::unnamed( $data, array( 'name', 'regular_price', 'status' ) );
				return array(
					'text' => $variation ? 'Voy a crear una variación nueva' . $price . ' en ' . self::product( $input['product_id'] ?? 0 ) . $more : 'Voy a crear el producto' . $label . $price . $more . ( $draft ? ' en borrador: no se verá en tu tienda hasta que lo publiques' : ' y se verá en tu tienda' ),
					'undo' => self::woo_undo( 'products', 'create', $data ),
				);
			case 'delete':
				return self::deletion( $what, ! empty( $input['force'] ) || $variation );
			case 'batch':
				return self::batch( $data, 'producto', 'productos' );
			case 'undo':
				return self::undo( 'tu tienda' );
		}
		return null;
	}

	/** Categorías, etiquetas, marcas, atributos, clases de envío y reseñas. */
	private static function catalog( $action, array $input ) {
		$names    = array(
			'category'       => array( 'la categoría', 'categoría' ),
			'tag'            => array( 'la etiqueta', 'etiqueta' ),
			'brand'          => array( 'la marca', 'marca' ),
			'attribute'      => array( 'la opción de producto', 'opción de producto' ),
			'attribute_term' => array( 'el valor de opción', 'valor de opción' ),
			'shipping_class' => array( 'el tipo de envío', 'tipo de envío' ),
			'review'         => array( 'la reseña', 'reseña' ),
		);
		$resource = strtolower( (string) ( $input['resource'] ?? 'category' ) );
		$n        = $names[ $resource ] ?? array( 'el elemento del catálogo', 'elemento del catálogo' );
		$data     = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$label    = '' !== (string) ( $data['name'] ?? '' ) ? ' «' . self::clip( (string) $data['name'], 60 ) . '»' : '';
		$current  = self::term( $input['term_id'] ?? 0 );
		switch ( $action ) {
			case 'create':
				return array(
					'text' => 'Voy a crear ' . $n[0] . $label,
					'undo' => 'review' !== $resource && self::woo_undo( 'catalog', 'create', $data ),
				);
			case 'update':
				return array(
					'text' => 'Voy a cambiar en ' . $n[0] . ( '' !== $current ? ' «' . $current . '»' : '' ) . ' ' . self::changes( $data, array() ),
					'undo' => 'review' !== $resource && self::woo_undo( 'catalog', 'update', $data ),
				);
			case 'delete':
				return self::deletion( $n[0] . ( '' !== $current ? ' «' . $current . '»' : '' ), 'review' !== $resource || ! empty( $input['force'] ) );
			case 'undo':
				return self::undo( 'tu catálogo' );
		}
		return null;
	}

	/** Pedidos, sus notas y reembolsos. */
	private static function orders( $action, array $input ) {
		$resource = strtolower( (string) ( $input['resource'] ?? 'order' ) );
		$order    = isset( $input['order_id'] ) ? 'el pedido ' . (int) $input['order_id'] : 'un pedido';
		$data     = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		if ( 'refund' === $resource ) {
			if ( 'create' === $action ) {
				$amount = isset( $data['amount'] ) ? ' de ' . self::money( $data['amount'] ) : '';
				$api    = ! empty( $input['api_refund'] ) || ! empty( $data['api_refund'] );
				return array(
					'text'      => 'Voy a registrar un reembolso' . $amount . ' en ' . $order,
					'final'     => $api ? 'Se le devuelve el dinero al cliente por su forma de pago: eso no tiene vuelta atrás.' : 'Sólo queda anotado: no se le devuelve dinero al cliente por su forma de pago.',
					'ack'       => true,
					'ack_label' => $api ? 'Sí, entiendo que se le devuelve el dinero.' : 'Sí, entiendo y quiero anotarlo.',
				);
			}
			if ( 'delete' === $action ) {
				return self::deletion( 'el reembolso anotado en ' . $order, true );
			}
			return null;
		}
		if ( 'note' === $resource ) {
			if ( 'create' === $action ) {
				$customer = ! empty( $data['customer_note'] );
				return array(
					'text'  => 'Voy a agregar ' . ( $customer ? 'una nota para el cliente' : 'una nota interna' ) . ' en ' . $order . ( isset( $data['note'] ) ? ': «' . self::clip( (string) $data['note'], 120 ) . '»' : '' ),
					'final' => $customer ? 'Al cliente le llega por correo: eso no se puede deshacer.' : '',
				);
			}
			if ( 'delete' === $action ) {
				return self::deletion( 'una nota de ' . $order, true );
			}
			return null;
		}
		switch ( $action ) {
			case 'update':
				if ( isset( $data['status'] ) && is_scalar( $data['status'] ) ) {
					$status = strtolower( (string) preg_replace( '/^wc-/', '', (string) $data['status'] ) );
					$label  = self::ORDER_STATUS[ $status ] ?? (string) $data['status'];
					$rest   = array_diff_key( $data, array( 'status' => 1 ) );
					$out    = array( 'text' => 'Voy a marcar ' . $order . ' como «' . $label . '»' . ( $rest ? ' y cambiar ' . self::changes( $rest, array() ) : '' ) );
					if ( in_array( $status, array( 'processing', 'completed', 'on-hold', 'refunded', 'cancelled' ), true ) ) {
						$out['final'] = 'Tu tienda le avisa al cliente por correo: eso no se puede deshacer.';
					}
					if ( 'refunded' === $status ) {
						$out['ack']       = true;
						$out['ack_label'] = 'Sí, entiendo que queda como reembolsado.';
					}
					return $out;
				}
				return array( 'text' => 'Voy a cambiar en ' . $order . ' ' . self::changes( $data, array() ) );
			case 'create':
				return array(
					'text'  => 'Voy a crear un pedido nuevo' . ( ! empty( $data['set_paid'] ) ? ' marcado como pagado' : '' ) . self::unnamed( $data, array( 'set_paid' ) ),
					'final' => 'Tu tienda puede avisarle al cliente por correo.',
				);
			case 'delete':
				return self::deletion( $order, ! empty( $input['force'] ) );
		}
		return null;
	}

	private static function customers( $action, array $input ) {
		$data = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$who  = isset( $input['customer_id'] ) ? self::user( $input['customer_id'] ) : '';
		switch ( $action ) {
			case 'create':
				return array(
					'text'  => 'Voy a crear la cuenta de cliente' . ( isset( $data['email'] ) ? ' de ' . self::clip( (string) $data['email'], 80 ) : '' ),
					'final' => 'Al cliente le llega un correo de bienvenida: eso no se puede deshacer.',
				);
			case 'update':
				return array( 'text' => 'Voy a cambiar en la cuenta de ' . ( '' !== $who ? '«' . $who . '»' : 'ese cliente' ) . ' ' . self::changes( $data, array() ) );
			case 'delete':
				return self::deletion( 'la cuenta de ' . ( '' !== $who ? '«' . $who . '»' : 'ese cliente' ), true );
		}
		return null;
	}

	private static function coupons( $action, array $input ) {
		$data  = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$code  = '' !== (string) ( $data['code'] ?? '' ) ? '«' . self::clip( (string) $data['code'], 40 ) . '»' : '';
		$saved = isset( $input['coupon_id'] ) ? self::title( $input['coupon_id'] ) : '';
		$which = '' !== $saved ? 'el cupón «' . $saved . '»' : 'el cupón';
		switch ( $action ) {
			case 'create':
				$off = '';
				if ( isset( $data['amount'] ) ) {
					$off = 'percent' === ( $data['discount_type'] ?? 'fixed_cart' ) ? ' de ' . self::number( $data['amount'] ) . ' % de descuento' : ' de ' . self::money( $data['amount'] ) . ' de descuento';
				}
				return array(
					'text' => 'Voy a crear el cupón ' . ( '' !== $code ? $code : '' ) . $off . self::with_fields( $data, array( 'code', 'amount', 'discount_type' ) ),
					'undo' => self::woo_undo( 'coupons', 'create', $data ),
				);
			case 'update':
				return array(
					'text' => 'Voy a cambiar en ' . $which . ' ' . self::changes( $data, array() ),
					'undo' => self::woo_undo( 'coupons', 'update', $data ),
				);
			case 'delete':
				return self::deletion( $which, ! empty( $input['force'] ) );
			case 'batch':
				return self::batch( $data, 'cupón', 'cupones' );
			case 'undo':
				return self::undo( 'tus cupones' );
		}
		return null;
	}

	private static function store_settings( $action, array $input ) {
		$resource = strtolower( (string) ( $input['resource'] ?? '' ) );
		$data     = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		if ( 'payment_gateway' === $resource && 'update' === $action ) {
			$gateway = self::clip( (string) ( $input['gateway_id'] ?? '' ), 40 );
			if ( array_key_exists( 'enabled', $data ) && 1 === count( $data ) ) {
				return array( 'text' => ( self::truthy( $data['enabled'] ) ? 'Voy a activar' : 'Voy a desactivar' ) . ' la forma de pago «' . self::gateway( $gateway ) . '» en tu tienda' );
			}
			$parts = array();
			foreach ( $data as $key => $value ) {
				if ( 'settings' === $key && is_array( $value ) ) {
					foreach ( $value as $sub => $v ) {
						$secret  = preg_match( Digitalisimo_AI_Assistant_Tools::CARD_SECRETS, (string) $sub );
						$parts[] = ( $secret ? 'una clave' : ( self::GATEWAY_SETTINGS[ (string) $sub ] ?? 'otro ajuste' ) ) . ' a ' . ( $secret ? 'un valor nuevo (oculto)' : '«' . self::clip( self::scalar( $v ), 80 ) . '»' );
					}
				} elseif ( 'enabled' === $key ) {
					$parts[] = self::truthy( $value ) ? 'activarla' : 'desactivarla';
				} else {
					$parts[] = ( self::FIELDS[ (string) $key ] ?? 'otro ajuste' ) . ' a «' . self::clip( self::scalar( $value ), 80 ) . '»';
				}
			}
			return array(
				'text'      => 'Voy a cambiar en la forma de pago «' . self::gateway( $gateway ) . '» de tu tienda: ' . self::join( $parts ),
				'final'     => 'Cambia cómo te pagan tus clientes: revisa que la cuenta sea la tuya.',
				'ack'       => true,
				'ack_label' => 'Sí, revisé que la cuenta es la mía.',
			);
		}
		$names = array(
			'setting'                => 'un ajuste de tu tienda',
			'shipping_zone'          => 'una zona de envío',
			'shipping_zone_location' => 'los lugares de una zona de envío',
			'shipping_zone_method'   => 'una forma de envío',
			'tax_class'              => 'un tipo de impuesto',
			'tax_rate'               => 'una tasa de impuesto',
		);
		$what = $names[ $resource ] ?? 'la configuración de tu tienda';
		if ( 'setting' === $resource ) {
			$label = self::store_setting( $input['setting_id'] ?? '' );
			$what  = '' !== $label ? $label . ' de tu tienda' : 'un ajuste de tu tienda';
			if ( 'update' === $action && array( 'value' ) === array_keys( $data ) && is_scalar( $data['value'] ) ) {
				return array( 'text' => 'Voy a cambiar ' . $what . ' a «' . self::clip( self::strip( (string) $data['value'] ), 80 ) . '»' );
			}
		}
		switch ( $action ) {
			case 'create':
				return array( 'text' => 'Voy a crear ' . $what . ( isset( $data['name'] ) ? ' «' . self::clip( (string) $data['name'], 60 ) . '»' : '' ) );
			case 'update':
				return array( 'text' => 'Voy a cambiar ' . $what . ( $data ? ': ' . self::changes( $data, array() ) : '' ) );
			case 'delete':
				return self::deletion( $what, true );
			case 'batch':
				return array( 'text' => 'Voy a cambiar varios ajustes de tu tienda a la vez' );
		}
		return null;
	}

	private static function skydropx( $action, array $input ) {
		switch ( $action ) {
			case 'update_products':
				$items  = is_array( $input['items'] ?? null ) ? $input['items'] : array();
				$fields = array();
				foreach ( $items as $item ) {
					foreach ( array( 'weight' => 'el peso', 'length' => 'las medidas', 'width' => 'las medidas', 'height' => 'las medidas', 'shipping_class' => 'el tipo de envío' ) as $key => $label ) {
						if ( is_array( $item ) && array_key_exists( $key, $item ) && ! in_array( $label, $fields, true ) ) {
							$fields[] = $label;
						}
					}
				}
				$one = 1 === count( $items ) && is_array( $items[0] ?? null );
				return array( 'text' => 'Voy a poner ' . ( $fields ? self::join( $fields ) : 'los datos de envío' ) . ' a ' . ( $one ? self::product( $items[0]['product_id'] ?? 0 ) : self::count_words( count( $items ), 'producto', 'productos' ) ) . ' para que Skydropx pueda cotizar su envío' );
			case 'set_tracking':
				$tracking = is_array( $input['tracking'] ?? null ) ? $input['tracking'] : array();
				$mail     = ! empty( $input['customer_note'] );
				return array(
					'text'  => 'Voy a anotar el número de rastreo' . ( isset( $tracking['number'] ) ? ' «' . self::clip( (string) $tracking['number'], 60 ) . '»' : '' ) . ( isset( $tracking['company'] ) ? ' de ' . self::clip( (string) $tracking['company'], 40 ) : '' ) . ' en el pedido ' . (int) ( $input['order_id'] ?? 0 ) . ( isset( $input['order_status'] ) ? ' y marcarlo como «' . ( self::ORDER_STATUS[ preg_replace( '/^wc-/', '', (string) $input['order_status'] ) ] ?? (string) $input['order_status'] ) . '»' : '' ),
					'final' => $mail ? 'Al cliente le llega un correo con el aviso: eso no se puede deshacer.' : '',
				);
			case 'resync':
				return array( 'text' => 'Voy a volver a mandarle a Skydropx el pedido ' . (int) ( $input['order_id'] ?? 0 ) );
		}
		return null;
	}

	private static function domain_product( $action, array $input ) {
		$product = self::product( $input['product_id'] ?? 0 );
		if ( 'mark' === $action ) {
			$tld = trim( (string) ( $input['tld'] ?? '' ) );
			$ext = '' === $tld || '*' === $tld ? 'cualquier dominio' : 'los dominios ' . self::clip( $tld, 20 );
			return array( 'text' => 'Voy a usar ' . $product . ' para vender ' . ( 'transfer' === ( $input['kind'] ?? '' ) ? 'la transferencia de ' : '' ) . $ext );
		}
		if ( 'unmark' === $action ) {
			return array( 'text' => 'Voy a dejar de usar ' . $product . ' para vender dominios' );
		}
		return null;
	}

	/** SEO de una página: lo que Google muestra de ella. */
	private static function seo_update( array $input ) {
		$page  = self::page( $input['post_id'] ?? 0 );
		$parts = array();
		$known = array( 'post_id' );
		if ( array_key_exists( 'noindex', $input ) ) {
			$known[] = 'noindex';
			$parts[] = self::truthy( $input['noindex'] ) ? 'ocultar de Google ' . $page : 'volver a mostrar en Google ' . $page;
		}
		$texts = array();
		foreach ( array( 'title' => 'el título que muestra Google', 'description' => 'la descripción que muestra Google', 'keywords' => 'las palabras clave', 'social_title' => 'el título al compartirla en redes', 'social_description' => 'la descripción al compartirla en redes', 'breadcrumb_title' => 'su nombre en la ruta de navegación' ) as $key => $label ) {
			if ( array_key_exists( $key, $input ) ) {
				$known[] = $key;
				$value   = trim( (string) $input[ $key ] );
				$texts[] = '' === $value ? 'regresar ' . $label . ' a lo automático' : $label . ' a «' . self::clip( $value, 160 ) . '»';
			}
		}
		if ( $texts ) {
			$parts[] = 'cambiar en ' . $page . ' ' . self::join( $texts );
		}
		if ( array_key_exists( 'nofollow', $input ) ) {
			$known[] = 'nofollow';
			$parts[] = self::truthy( $input['nofollow'] ) ? 'pedirle a Google que no siga los enlaces de ' . $page : 'dejar que Google siga los enlaces de ' . $page;
		}
		if ( array_key_exists( 'canonical', $input ) ) {
			$known[] = 'canonical';
			$value   = trim( (string) $input['canonical'] );
			$parts[] = '' === $value ? 'regresar a lo automático la dirección principal de ' . $page : 'decirle a Google que la dirección principal de ' . $page . ' es ' . self::clip( $value, 120 );
		}
		if ( array_key_exists( 'schema_type', $input ) ) {
			$known[] = 'schema_type';
			$parts[] = 'decirle a Google que ' . $page . ' es de tipo «' . ( self::SCHEMA_TYPES[ self::scalar( $input['schema_type'] ) ] ?? 'otro' ) . '»';
		}
		// El clúster (SEO, 2026-12-02): la página principal de un tema y el tema al que pertenece una página.
		if ( array_key_exists( 'pillar', $input ) ) {
			$known[] = 'pillar';
			$parts[] = self::truthy( $input['pillar'] ) ? 'hacer de ' . $page . ' la página principal de su tema' : 'quitarle a ' . $page . ' el papel de página principal de su tema';
		}
		if ( array_key_exists( 'related_pillar', $input ) ) {
			$known[] = 'related_pillar';
			$main    = is_scalar( $input['related_pillar'] ) ? (int) $input['related_pillar'] : 0;
			$parts[] = $main > 0 ? 'poner ' . $page . ' dentro del tema de ' . self::page( $main ) . ', que aparecerá antes que ella en la ruta de navegación' : 'sacar ' . $page . ' del tema al que pertenecía';
		}
		if ( ! $parts ) {
			return null;
		}
		$other = count( array_diff( array_keys( $input ), $known ) );
		return array(
			'text' => 'Voy a ' . self::join( $other ? array_merge( $parts, array( 'cambiar ' . self::others( $other ) ) ) : $parts ),
			'undo' => true,
		);
	}

	private static function redirection( array $input ) {
		$from = self::address( self::scalar( $input['source'] ?? '' ) );
		$code = (int) ( is_scalar( $input['code'] ?? null ) ? $input['code'] : 301 );
		$mode = self::scalar( $input['comparison'] ?? 'exact' );
		$head = array(
			'start'    => 'todas las direcciones que empiezan con ',
			'end'      => 'todas las direcciones que terminan en ',
			'contains' => 'todas las direcciones que contienen ',
			'regex'    => 'las direcciones que cumplen el patrón ',
		);
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$out = array( 'text' => 'Voy a avisarle a Google que ' . ( isset( $head[ $mode ] ) ? $head[ $mode ] . $from . ' ya no existen' : 'la dirección ' . $from . ' ya no existe' ) );
		} else {
			$out = array( 'text' => 'Voy a hacer que quien entre a ' . ( $head[ $mode ] ?? '' ) . $from . ' llegue a ' . self::address( self::scalar( $input['target'] ?? '' ) ) );
		}
		if ( Digitalisimo_AI_Assistant_Tools::broad_redirection( 'digitalisimo-seo/create-redirection', $input ) ) {
			// Muchas páginas, o a otro sitio: lo que se le pierde a tu sitio es como borrarlo; se confirma con la casilla.
			$out['final']     = 'Tus visitantes dejarían de ver esas páginas de tu sitio.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo que mis visitantes se van a esa otra dirección.';
		}
		return $out;
	}

	private static function create_page( array $input ) {
		if ( isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ) {
			$title = self::title( $input['post_id'] );
			return array( 'text' => 'Voy a rehacer tu borrador' . ( '' !== $title ? ' «' . self::clip( $title, 80 ) . '»' : '' ) . ' encima de los cambios que le hiciste' );
		}
		$title = trim( (string) ( $input['title'] ?? '' ) );
		return array( 'text' => 'Voy a crear la página ' . ( '' !== $title ? '«' . self::clip( $title, 80 ) . '» ' : '' ) . 'en borrador: no se verá en tu sitio hasta que la publiques' );
	}

	private static function page_settings( array $input ) {
		$page     = self::page( $input['post_id'] ?? 0 );
		$settings = is_array( $input['settings'] ?? null ) ? $input['settings'] : array_diff_key( $input, array( 'post_id' => 1 ) );
		$status   = self::scalar( $settings['post_status'] ?? ( $settings['status'] ?? '' ) );
		$rest     = array_diff_key( $settings, array( 'post_status' => 1, 'status' => 1 ) );
		$more     = $rest ? ' y cambiar ' . self::changes( $rest, array() ) : '';
		if ( 'publish' === $status ) {
			return array( 'text' => 'Voy a publicar ' . $page . $more . ': se verá en tu sitio en cuanto lo confirmes' );
		}
		if ( '' !== $status ) {
			$states = array( 'draft' => 'borrador', 'private' => 'privada', 'pending' => 'pendiente de revisión', 'future' => 'programada' );
			return array( 'text' => 'Voy a pasar ' . $page . ' a «' . ( $states[ $status ] ?? $status ) . '»' . $more . ': si estaba publicada, deja de verse en tu sitio' );
		}
		return array( 'text' => 'Voy a cambiar en ' . $page . ' ' . self::changes( $settings, array() ) );
	}

	private static function elements( array $input ) {
		$ops     = is_array( $input['operations'] ?? null ) ? $input['operations'] : array();
		$deletes = 0;
		foreach ( $ops as $op ) {
			if ( is_array( $op ) && 'delete' === ( $op['action'] ?? ( $op['op'] ?? '' ) ) ) {
				++$deletes;
			}
		}
		$page = self::page( $input['post_id'] ?? 0 );
		$text = 'Voy a cambiar ' . self::count_words( count( $ops ) - $deletes, 'parte', 'partes', 'una' ) . ' de ' . $page;
		if ( $deletes ) {
			$text = ( count( $ops ) > $deletes ? $text . ' y quitar ' : 'Voy a quitar ' ) . self::count_words( $deletes, 'parte', 'partes', 'una' ) . ( count( $ops ) > $deletes ? '' : ' de ' . $page );
			return array(
				'text'      => $text,
				'ack'       => true,
				'ack_label' => 'Sí, entiendo que se quita de la página.',
			);
		}
		return array( 'text' => $text );
	}

	private static function styles( $name, array $input ) {
		$deletes = in_array( strtolower( self::scalar( $input['action'] ?? '' ) ), array( 'delete', 'archive' ), true ) ? 1 : 0;
		foreach ( (array) ( $input['operations'] ?? array() ) as $op ) {
			if ( is_array( $op ) && in_array( (string) ( $op['action'] ?? '' ), array( 'delete', 'archive' ), true ) ) {
				++$deletes;
			}
		}
		$text = 'elementor/manage-component' === $name ? 'Voy a cambiar un bloque que se repite en varias páginas de tu sitio' : 'Voy a cambiar los estilos generales de tu sitio: se nota en todas las páginas que los usan';
		if ( $deletes ) {
			return array( 'text' => $text . ' (y quitar ' . self::count_words( $deletes, 'estilo o bloque', 'estilos o bloques' ) . ')', 'ack' => true, 'ack_label' => 'Sí, entiendo que se quita.' );
		}
		return array( 'text' => $text );
	}

	/** Lo que el servidor no sabe nombrar: una frase llana con lo que se sabe (y «Ver detalles» si ahí hay algo que ver). */
	private static function generic( array $entry, array $input, $kind = 'destructive', $named = false ) {
		$label  = trim( (string) preg_replace( '/^[^:]{1,40}:\s*/u', '', (string) ( $entry['label'] ?? '' ) ) );
		$where  = 0 === strpos( (string) ( $entry['name'] ?? '' ), 'digitalisimo-woo/' ) || 0 === strpos( (string) ( $entry['name'] ?? '' ), 'woocommerce/' ) ? 'tu tienda' : 'tu sitio';
		// El verbo de primer nivel, el de cada operación anidada y el nombre de la herramienta, separados.
		$verbs = array( (string) ( $entry['name'] ?? '' ) );
		foreach ( array( 'action', 'operation', 'op', 'mode', 'type' ) as $key ) {
			if ( is_scalar( $input[ $key ] ?? null ) ) {
				$verbs[] = (string) $input[ $key ];
			}
		}
		foreach ( (array) ( is_array( $input['operations'] ?? null ) ? $input['operations'] : array() ) as $op ) {
			if ( is_array( $op ) && is_scalar( $op['action'] ?? ( $op['op'] ?? null ) ) ) {
				$verbs[] = (string) ( $op['action'] ?? $op['op'] );
			}
		}
		$verb = strtolower( ' ' . implode( ' ', $verbs ) . ' ' );
		$out  = array( 'text' => 'Voy a hacer un cambio en ' . $where . ( '' !== $label ? ' («' . self::clip( lcfirst( $label ), 80 ) . '»)' : '' ) . ( $named ? '. Lo que lleva está en «Ver detalles»' : '' ) );
		$st   = Digitalisimo_AI_Assistant_Tools::card_stats( $input );
		if ( $st['amounts'] ) {
			$out['text'] .= '; lleva cantidades de dinero';
		}
		if ( preg_match( self::DELETE_VERBS, $verb ) ) {
			$out['final']     = 'Borra algo de ' . $where . ': puede no tener vuelta atrás.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo que se borra.';
		} elseif ( preg_match( self::MONEY_VERBS, $verb ) ) {
			$out['final']     = 'Tiene que ver con dinero: puede no tener vuelta atrás.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo y quiero hacerlo.';
		} elseif ( preg_match( self::MAIL_VERBS, $verb ) ) {
			$out['final'] = 'Manda un aviso o un correo: eso no se puede deshacer.';
		}
		if ( 'destructive' === $kind && empty( $out['ack'] ) ) {
			// Lo que no se sabe describir no pierde la casilla que antes tenía.
			$out['ack']       = true;
			$out['ack_label'] = $named ? 'Sí, revisé los detalles y quiero hacerlo.' : 'Sí, entiendo y quiero hacerlo.';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Piezas.                                                              */
	/* ------------------------------------------------------------------ */

	/** Deshacer un cambio del registro de la tienda: si lo que se deshace es una creación, se borra. */
	private static function undo( $where ) {
		return array(
			'text'      => 'Voy a deshacer un cambio que se hizo antes en ' . $where,
			'final'     => 'Si ese cambio fue crear algo, al deshacerlo se borra.',
			'ack'       => true,
			'ack_label' => 'Sí, entiendo y quiero deshacerlo.',
		);
	}

	/** Borrar: una frase simple y la casilla. */
	private static function deletion( $what, $permanent ) {
		return array(
			'text'      => 'Voy a borrar ' . $what,
			'final'     => $permanent ? 'Se borra para siempre: no se puede recuperar.' : 'Va a la papelera: de ahí se puede recuperar.',
			'ack'       => true,
			'ack_label' => $permanent ? 'Sí, entiendo que se borra para siempre.' : 'Sí, entiendo que se borra.',
		);
	}

	/** Un lote de productos o cupones: cuántos se crean, cambian y borran (lo que se borra en lote es para siempre). */
	private static function batch( array $data, $one, $many ) {
		$parts  = array();
		$create = is_array( $data['create'] ?? null ) ? count( $data['create'] ) : 0;
		$update = is_array( $data['update'] ?? null ) ? $data['update'] : array();
		$delete = is_array( $data['delete'] ?? null ) ? count( $data['delete'] ) : 0;
		if ( $create ) {
			$parts[] = 'crear ' . self::count_words( $create, $one, $many );
		}
		if ( $update ) {
			$fields = array();
			foreach ( $update as $item ) {
				foreach ( is_array( $item ) ? array_keys( $item ) : array() as $key ) {
					if ( 'id' !== $key && ! in_array( $key, $fields, true ) ) {
						$fields[] = $key;
					}
				}
			}
			$labels  = array_map( array( __CLASS__, 'field' ), array_slice( $fields, 0, 4 ) );
			$parts[] = 'cambiar ' . ( $labels ? self::join( array_unique( $labels ) ) . ( count( $fields ) > 4 ? ' y otros datos' : '' ) . ' de ' : '' ) . self::count_words( count( $update ), $one, $many );
		}
		if ( $delete ) {
			$parts[] = 'borrar ' . self::count_words( $delete, $one, $many );
		}
		$out = array( 'text' => 'Voy a ' . ( $parts ? self::join( $parts ) : 'cambiar varios ' . $many . ' a la vez' ) );
		if ( $delete ) {
			$out['final']     = 'Lo que se borra en grupo se borra para siempre: no se puede recuperar.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo que se borra para siempre.';
		}
		return $out;
	}

	/**
	 * «el precio de oferta a $7,500 y el peso a 4 kg» (con «de $10,000» si la simulación dio el valor de antes). Lo que
	 * no tiene nombre se cuenta: «y otros 2 datos».
	 */
	private static function changes( array $data, array $from ) {
		$parts = array();
		$other = 0;
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, array( 'id' ), true ) ) {
				continue;
			}
			if ( ! isset( self::FIELDS[ $key ] ) ) {
				++$other;
				continue;
			}
			$parts[] = self::change( $key, $value, $from[ $key ] ?? null );
		}
		if ( ! $parts ) {
			return $other ? self::count_words( $other, 'dato', 'datos' ) : 'unos datos';
		}
		if ( $other ) {
			$parts[] = self::others( $other );
		}
		return self::join( $parts );
	}

	private static function change( $key, $value, $before ) {
		$label = self::FIELDS[ $key ];
		$was   = null !== $before && is_scalar( $before ) && '' !== (string) $before ? self::value( $key, $before ) : '';
		if ( in_array( $key, array( 'sale_price', 'regular_price', 'price', 'date_on_sale_from', 'date_on_sale_to', 'date_expires' ), true ) && ( null === $value || '' === $value ) ) {
			return 'quitar ' . $label;
		}
		if ( 'status' === $key ) {
			$states = array( 'publish' => 'publicado', 'draft' => 'borrador', 'pending' => 'pendiente de revisión', 'private' => 'privado' );
			return 'el estado a «' . ( $states[ self::scalar( $value ) ] ?? self::clip( self::scalar( $value ), 40 ) ) . '»';
		}
		$shown = self::value( $key, $value );
		if ( null === $shown ) {
			return $label . ( is_string( $value ) && '' !== $value ? ' por un texto nuevo' : '' );
		}
		return $label . ( '' !== $was && $was !== $shown ? ' de ' . $was : '' ) . ' a ' . $shown;
	}

	/** Un valor como lo lee el dueño, o null si no cabe en la frase (va en «Ver detalles»). */
	private static function value( $key, $value ) {
		if ( in_array( $key, array( 'regular_price', 'sale_price', 'price', 'minimum_amount', 'maximum_amount' ), true ) && is_numeric( str_replace( ',', '', (string) $value ) ) ) {
			return self::money( $value );
		}
		if ( 'weight' === $key && is_numeric( $value ) ) {
			return self::number( $value ) . ' ' . self::unit( 'woocommerce_weight_unit', 'kg' );
		}
		if ( 'dimensions' === $key && is_array( $value ) ) {
			$size = array();
			foreach ( array( 'length', 'width', 'height' ) as $side ) {
				if ( isset( $value[ $side ] ) && '' !== (string) $value[ $side ] ) {
					$size[] = self::number( $value[ $side ] );
				}
			}
			return $size ? implode( ' × ', $size ) . ' ' . self::unit( 'woocommerce_dimension_unit', 'cm' ) : null;
		}
		if ( in_array( $key, array( 'length', 'width', 'height' ), true ) && is_numeric( $value ) ) {
			return self::number( $value ) . ' ' . self::unit( 'woocommerce_dimension_unit', 'cm' );
		}
		if ( 'stock_status' === $key ) {
			$states = array( 'instock' => '«disponible»', 'outofstock' => '«agotado»', 'onbackorder' => '«sobre pedido»' );
			return $states[ (string) $value ] ?? '«' . self::clip( (string) $value, 40 ) . '»';
		}
		if ( is_bool( $value ) || in_array( $key, array( 'featured', 'manage_stock', 'enabled', 'reviews_allowed', 'free_shipping', 'individual_use', 'noindex', 'nofollow' ), true ) ) {
			return self::truthy( $value ) ? 'sí' : 'no';
		}
		if ( in_array( $key, array( 'images', 'categories', 'tags', 'brands', 'attributes', 'downloads' ), true ) && is_array( $value ) ) {
			return (string) count( $value ) . ' en total';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return self::number( $value );
		}
		if ( is_string( $value ) ) {
			$plain = trim( (string) preg_replace( '/\s+/u', ' ', self::strip( $value ) ) );
			if ( '' === $plain ) {
				return null;
			}
			// Un texto largo: su principio, para que se vea qué dice (el resto en «Ver detalles»).
			return self::length( $plain ) <= 80 ? '«' . self::clip( $plain, 80 ) . '»' : '«' . self::clip( $plain, 120 ) . '» (completo en «Ver detalles»)';
		}
		return null;
	}

	/** Lo que dio la simulación de un update, campo => valor de antes (sin secretos). */
	private static function sim_from( $simulation ) {
		$out     = array();
		$would   = is_array( $simulation['would'] ?? null ) ? $simulation['would'] : ( is_array( $simulation ) ? $simulation : array() );
		$changes = is_array( $would['changes'] ?? null ) ? $would['changes'] : array();
		foreach ( $changes as $change ) {
			if ( is_array( $change ) && isset( $change['field'] ) && empty( $change['masked'] ) && array_key_exists( 'from', $change ) ) {
				$out[ (string) $change['field'] ] = $change['from'];
			}
		}
		return $out;
	}

	/**
	 * ¿Se puede deshacer desde el Asistente? Sólo en la tienda de Elements con su registro de cambios: productos, catálogo
	 * y cupones creados o cambiados sin metadatos ni opciones. Si la tienda aún tiene modos de escritura y el de esa
	 * herramienta no la permite, el Asistente escribe pero no deshace: no se promete. Sin modos, se puede.
	 */
	private static function woo_undo( $tool, $action, array $data ) {
		$settings = 'Digitalisimo\\Elements\\Woo\\Mcp\\Settings';
		$changes  = 'Digitalisimo\\Elements\\Woo\\Mcp\\Changes';
		if ( ! class_exists( $changes ) || ! defined( $changes . '::TOOLS' ) || ! in_array( $tool, (array) constant( $changes . '::TOOLS' ), true ) ) {
			return false;
		}
		foreach ( array( 'meta_data', 'email_restrictions', 'used_by', 'type', 'attributes', 'default_attributes' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				return false;
			}
		}
		if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
			return false;
		}
		// Sin modos de escritura (el MCP con lectura y escritura siempre), el registro de cambios basta para deshacer.
		if ( ! class_exists( $settings ) || ! method_exists( $settings, 'can_write' ) ) {
			return true;
		}
		try {
			return (bool) call_user_func( array( $settings, 'can_write' ), $tool );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** Lo arriesgado de los datos, en llano. */
	private static function warnings( array $st ) {
		$out = array();
		if ( $st['hosts'] ) {
			$out[] = 'Lleva enlaces a otros sitios: ' . implode( ', ', array_slice( array_keys( $st['hosts'] ), 0, 6 ) ) . '. Si no los pediste tú, di que no.';
		}
		if ( $st['code'] ) {
			$out[] = 'Lleva código que se ejecutaría en tu página. Si no lo pediste tú, di que no.';
		}
		if ( $st['invisible'] ) {
			$out[] = 'Lleva letras invisibles o muchos espacios seguidos. Si no lo pediste tú, di que no.';
		}
		if ( $st['hidden'] ) {
			$out[] = 'Lleva contraseñas o claves (no se muestran). Si no las pediste tú, di que no.';
		}
		if ( $st['emails'] ) {
			$out[] = 1 === (int) $st['emails'] ? 'Lleva una dirección de correo: revisa en «Ver detalles» que sea la correcta.' : 'Lleva ' . (int) $st['emails'] . ' direcciones de correo: revisa en «Ver detalles» que sean las correctas.';
		}
		return $out;
	}

	/**
	 * «Ver detalles»: una lista corta de lo que cambia, en español llano. Cada fila es [etiqueta, valor] (con una
	 * muestrita de color #rrggbb de tercera si la hay); lo que no se puede decir así se cuenta en una última fila sin
	 * etiqueta («y 3 cambios más de diseño»). Nunca claves, números internos, CSS, etiquetas de HTML ni modos: los datos
	 * técnicos quedan para el soporte en la bitácora del Asistente.
	 *
	 * @return array<int,array>
	 */
	public static function details( array $entry, $input, $simulation = null ) {
		$name = (string) ( $entry['name'] ?? '' );
		if ( in_array( $name, self::SENTENCE_ONLY, true ) ) {
			return array();
		}
		$input = is_array( $input ) ? $input : array();
		$rows  = array();
		$more  = 0;
		$noun  = self::NOUN_DATA;
		try {
			$shown = Digitalisimo_AI_Assistant_Tools::card_values( $input );
			$noun  = self::detail_rows( $name, $input, is_array( $shown ) ? $shown : array(), is_array( $simulation ) ? $simulation : null, $rows, $more );
		} catch ( \Throwable $e ) {
			$rows = array();
			$more = 0;
		}
		if ( is_array( $simulation ) && isset( $simulation['allowed'], $simulation['reason'] ) && false === $simulation['allowed'] && is_string( $simulation['reason'] ) && ! preg_match( self::TECHNICAL, $simulation['reason'] ) ) {
			$rows[] = array( 'Ojo', self::clip( $simulation['reason'], 200 ) );
		}
		if ( count( $rows ) > self::DETAIL_ROWS ) {
			$more += count( $rows ) - self::DETAIL_ROWS;
			$rows  = array_slice( $rows, 0, self::DETAIL_ROWS );
		}
		if ( $more ) {
			$rows[] = array( '', $rows ? 'y ' . ( 1 === $more ? $noun[0] : sprintf( $noun[1], $more ) ) : ( 1 === $more ? $noun[2] : sprintf( $noun[3], $more ) ) );
		}
		return $rows;
	}

	/** ¿Son filas de «Ver detalles» de antes (con «Herramienta», «›» o «(número)»)? Así se guardaron hasta el 2026-12-03. */
	public static function legacy_details( $details ) {
		foreach ( (array) $details as $row ) {
			if ( ! is_array( $row ) || preg_match( '/›|^Herramienta$|\(número\)/u', (string) ( $row[0] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Cómo se cuenta lo que no se dice en llano: con «y … más» y sin filas antes. */
	const NOUN_DATA    = array( 'un dato más', '%d datos más', 'Un dato', '%d datos' );
	const NOUN_DESIGN  = array( 'un cambio más de diseño', '%d cambios más de diseño', 'Un cambio de diseño', '%d cambios de diseño' );
	const NOUN_SETTING = array( 'un ajuste más', '%d ajustes más', 'Un ajuste', '%d ajustes' );

	/** Lo que delata un texto técnico (para no mostrar un aviso de la simulación que no se entiende). */
	const TECHNICAL = '/[{}\[\]_›#<>]|\b(update|patch|replace|tag|css|mode|json|id|null|true|false)\b/i';

	/** Los tipos de contenido que se le dicen a Google. */
	const SCHEMA_TYPES = array( '' => 'automático', 'Article' => 'artículo', 'WebPage' => 'página', 'FAQPage' => 'preguntas frecuentes', 'Service' => 'servicio', 'Product' => 'producto', 'LocalBusiness' => 'negocio local', 'Person' => 'persona' );

	/** Las filas de cada herramienta; devuelve cómo se cuenta lo que no se pudo decir. */
	private static function detail_rows( $name, array $in, array $sh, $simulation, array &$rows, &$more ) {
		$action = strtolower( self::scalar( $in['action'] ?? '' ) );
		$data   = is_array( $sh['data'] ?? null ) ? $sh['data'] : array();
		$ops    = is_array( $sh['operations'] ?? null ) ? $sh['operations'] : array();
		switch ( $name ) {
			case 'elementor/manage-default-styles':
			case 'elementor/manage-classes':
			case 'elementor/manage-global-variable':
				self::style_rows( $name, $ops, $rows, $more );
				return self::NOUN_DESIGN;
			case 'elementor/manage-elements':
			case 'elementor/manage-site-parts':
			case 'elementor/manage-component':
			case 'elementor/reorder-classes':
				$more += max( 1, count( $ops ) );
				return self::NOUN_DESIGN;
			case 'digitalisimo-woo/products':
				if ( 'batch' === $action ) {
					self::batch_rows( $data, 'Producto nuevo', $rows, $more );
					return self::NOUN_DATA;
				}
				$product = 'create' === $action ? '' : self::product_name( $in['product_id'] ?? 0 );
				$suffix  = '' === $product ? '' : ( 'variation' === strtolower( self::scalar( $in['resource'] ?? '' ) ) ? ' de una variación de «' . $product . '»' : ' de «' . $product . '»' );
				self::field_rows( $data, $suffix, self::sim_from( $simulation ), $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/coupons':
				if ( 'batch' === $action ) {
					self::batch_rows( $data, 'Cupón nuevo', $rows, $more );
					return self::NOUN_DATA;
				}
				$coupon = 'create' === $action ? '' : self::title( $in['coupon_id'] ?? 0 );
				self::field_rows( $data, '' !== $coupon ? ' del cupón «' . self::clip( $coupon, 60 ) . '»' : '', array(), $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/catalog':
				$term = 'create' === $action ? '' : self::term( $in['term_id'] ?? 0 );
				self::field_rows( $data, '' !== $term ? ' de «' . $term . '»' : '', array(), $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/orders':
				$resource = strtolower( self::scalar( $in['resource'] ?? 'order' ) );
				$order    = isset( $in['order_id'] ) && is_scalar( $in['order_id'] ) ? ' del pedido ' . (int) $in['order_id'] : '';
				if ( 'refund' === $resource && isset( $data['amount'] ) && is_scalar( $data['amount'] ) ) {
					$rows[] = array( 'Dinero que se devuelve', self::money( $data['amount'] ) );
					unset( $data['amount'] );
				}
				if ( 'note' === $resource && isset( $data['note'] ) && is_scalar( $data['note'] ) ) {
					$rows[] = array( empty( $data['customer_note'] ) ? 'Nota interna' : 'Nota para el cliente', self::text_value( $data['note'] ) );
					unset( $data['note'], $data['customer_note'] );
				}
				self::field_rows( $data, $order, array(), $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/customers':
				$who = isset( $in['customer_id'] ) ? self::user( $in['customer_id'] ) : '';
				self::field_rows( $data, '' !== $who ? ' de «' . $who . '»' : '', array(), $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/store-settings':
				self::store_rows( $in, $data, $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-woo/skydropx':
				self::skydropx_rows( $action, $sh, $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-hosting/settings':
				if ( 'manual-payment' === $action ) {
					$period  = array( 1 => 'un mes', 3 => 'tres meses', 6 => 'seis meses', 12 => 'un año', 24 => 'dos años', 36 => 'tres años' );
					$methods = array( 'cash' => 'en efectivo', 'transfer' => 'por transferencia', 'deposit' => 'por depósito', 'other' => 'de otra forma' );
					$months  = (int) ( is_scalar( $in['months'] ?? null ) ? $in['months'] : 0 );
					if ( isset( $period[ $months ] ) ) {
						$rows[] = array( 'Tiempo pagado', $period[ $months ] );
					}
					if ( isset( $methods[ self::scalar( $in['method'] ?? '' ) ] ) ) {
						$rows[] = array( 'Cómo te pagaron', $methods[ self::scalar( $in['method'] ) ] );
					}
					if ( isset( $in['amount'] ) && is_numeric( str_replace( ',', '', self::scalar( $in['amount'] ) ) ) ) {
						$rows[] = array( 'Monto', self::money( $in['amount'] ) );
					}
					if ( isset( $sh['note'] ) && is_string( $sh['note'] ) && '' !== trim( $sh['note'] ) ) {
						$rows[] = array( 'Nota', self::text_value( $sh['note'] ) );
					}
					return self::NOUN_DATA;
				}
				$more += count( $data );
				return self::NOUN_SETTING;
			case 'digitalisimo-seo/update-post-seo':
				self::seo_rows( $in, $sh, $rows, $more );
				return self::NOUN_DATA;
			case 'digitalisimo-seo/create-redirection':
				$rows[] = array( 'Dirección de antes', self::address( self::scalar( $in['source'] ?? '' ) ) );
				$code   = (int) ( is_scalar( $in['code'] ?? null ) ? $in['code'] : 301 );
				$rows[] = in_array( $code, array( 410, 451 ), true ) ? array( 'Qué pasa', 'ya no existe' ) : array( 'Dirección nueva', self::address( self::scalar( $in['target'] ?? '' ) ) );
				return self::NOUN_DATA;
			case 'elementor/update-page-settings':
				self::page_rows( $in, $sh, $rows, $more );
				return self::NOUN_DATA;
		}
		// Lo demás (otras herramientas, otros plugins): lo que tiene nombre llano; lo otro se cuenta.
		self::field_rows( array_diff_key( $sh, array_flip( self::CONTEXT_KEYS ) ), '', array(), $rows, $more );
		return self::NOUN_DATA;
	}

	/** Cada dato con nombre llano (y «de antes a ahora» si la simulación lo dio); lo que no lo tiene, se cuenta. */
	private static function field_rows( array $shown, $suffix, array $from, array &$rows, &$more ) {
		foreach ( $shown as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, self::CONTEXT_KEYS, true ) ) {
				continue;
			}
			if ( ( 'billing' === $key || 'shipping' === $key ) && is_array( $value ) ) {
				$where = 'billing' === $key ? 'datos de cobro' : 'datos de envío';
				foreach ( $value as $sub => $v ) {
					if ( isset( self::ADDRESS[ (string) $sub ] ) && is_scalar( $v ) && '' !== trim( (string) $v ) ) {
						$rows[] = array( self::ADDRESS[ (string) $sub ] . ' (' . $where . ')', self::text_value( $v ) );
					} else {
						++$more;
					}
				}
				continue;
			}
			if ( isset( self::FIELDS[ $key ] ) ) {
				$said = self::detail_value( $key, $value, $from[ $key ] ?? null );
				if ( null !== $said ) {
					$rows[] = array( self::detail_label( $key ) . ( 0 === strpos( $said, '(oculto)' ) ? '' : $suffix ), $said );
					continue;
				}
			} elseif ( is_string( $value ) && preg_match( '/^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i', trim( $value ) ) ) {
				// Un correo siempre se ve: el aviso amarillo pide revisarlo.
				$rows[] = array( 'Correo', '«' . self::clip( $value, 120 ) . '»' );
				continue;
			}
			++$more;
		}
	}

	/** El nombre de la fila: «Precio de oferta», «Destacado»… */
	private static function detail_label( $key ) {
		if ( isset( self::DETAIL_LABELS[ $key ] ) ) {
			return self::DETAIL_LABELS[ $key ];
		}
		return self::ucfirst( (string) preg_replace( '/^(el|la|los|las|su|unos?|unas?) /u', '', self::FIELDS[ $key ] ) );
	}

	/** El valor de una fila en llano, o null si no se puede decir así. */
	private static function detail_value( $key, $value, $before ) {
		if ( is_string( $value ) && 0 === strpos( $value, Digitalisimo_AI_Assistant_Tools::MASK ) ) {
			return '(oculto)';
		}
		if ( in_array( $key, array( 'sale_price', 'regular_price', 'price', 'date_on_sale_from', 'date_on_sale_to', 'date_expires' ), true ) && ( null === $value || '' === $value ) ) {
			return 'se quita';
		}
		if ( 'status' === $key && is_scalar( $value ) ) {
			$status = strtolower( (string) preg_replace( '/^wc-/', '', (string) $value ) );
			$states = array( 'publish' => 'publicado', 'draft' => 'borrador', 'pending' => 'pendiente de revisión', 'private' => 'privado' );
			return self::ORDER_STATUS[ $status ] ?? ( $states[ $status ] ?? '«' . self::clip( (string) $value, 40 ) . '»' );
		}
		if ( in_array( $key, array( 'categories', 'tags', 'brands' ), true ) && is_array( $value ) ) {
			$names = array();
			foreach ( $value as $item ) {
				$id   = is_array( $item ) ? ( $item['id'] ?? 0 ) : $item;
				$name = is_array( $item ) && isset( $item['name'] ) && is_scalar( $item['name'] ) ? self::clip( (string) $item['name'], 40 ) : self::term( is_scalar( $id ) ? $id : 0 );
				if ( '' === $name ) {
					return 1 === count( $value ) ? 'una' : count( $value ) . ' en total';
				}
				$names[] = '«' . $name . '»';
			}
			return $names ? self::join( $names ) : 'ninguna';
		}
		if ( 'images' === $key && is_array( $value ) ) {
			return 1 === count( $value ) ? 'una foto' : count( $value ) . ' fotos';
		}
		$plain = is_string( $value ) && ! in_array( $key, array( 'regular_price', 'sale_price', 'price', 'minimum_amount', 'maximum_amount', 'weight', 'length', 'width', 'height', 'stock_status' ), true ) && ! in_array( $key, array( 'featured', 'manage_stock', 'enabled', 'reviews_allowed', 'free_shipping', 'individual_use', 'noindex', 'nofollow' ), true );
		$now   = $plain ? self::text_value( $value ) : self::value( $key, $value );
		if ( null === $now || '' === $now ) {
			return null;
		}
		$was = null !== $before && is_scalar( $before ) && '' !== (string) $before ? ( $plain ? self::text_value( $before ) : self::value( $key, $before ) ) : '';
		return '' !== (string) $was && $was !== $now ? 'de ' . $was . ' a ' . $now : $now;
	}

	/** Un texto como lo lee la persona: sin etiquetas, entre comillas y casi completo. */
	private static function text_value( $text ) {
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', self::strip( self::scalar( $text ) ) ) );
		return '' === $plain ? null : '«' . self::clip( $plain, 600 ) . '»';
	}

	/** Un lote: lo nuevo con su nombre, lo que cambia con el nombre de cada uno y lo que se borra. */
	private static function batch_rows( array $data, $new, array &$rows, &$more ) {
		foreach ( (array) ( is_array( $data['create'] ?? null ) ? $data['create'] : array() ) as $item ) {
			$label = is_array( $item ) ? self::scalar( $item['name'] ?? ( $item['code'] ?? '' ) ) : '';
			if ( '' !== trim( $label ) ) {
				$rows[] = array( $new, '«' . self::clip( $label, 60 ) . '»' );
			} else {
				++$more;
			}
		}
		foreach ( (array) ( is_array( $data['update'] ?? null ) ? $data['update'] : array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				++$more;
				continue;
			}
			$name = self::product_name( $item['id'] ?? 0 );
			self::field_rows( $item, '' !== $name ? ' de «' . $name . '»' : '', array(), $rows, $more );
		}
		foreach ( (array) ( is_array( $data['delete'] ?? null ) ? $data['delete'] : array() ) as $id ) {
			$name = self::product_name( is_array( $id ) ? ( $id['id'] ?? 0 ) : $id );
			if ( '' !== $name ) {
				$rows[] = array( 'Se borra', '«' . $name . '»' );
			} else {
				++$more;
			}
		}
	}

	/** Formas de pago y ajustes de la tienda. */
	private static function store_rows( array $in, array $data, array &$rows, &$more ) {
		$resource = strtolower( self::scalar( $in['resource'] ?? '' ) );
		if ( 'payment_gateway' === $resource ) {
			$gateway = '«' . self::gateway( self::clip( self::scalar( $in['gateway_id'] ?? '' ), 40 ) ) . '»';
			foreach ( $data as $key => $value ) {
				if ( 'enabled' === $key ) {
					$rows[] = array( 'Forma de pago ' . $gateway, self::truthy( $value ) ? 'activa' : 'apagada' );
				} elseif ( 'settings' === $key && is_array( $value ) ) {
					foreach ( $value as $sub => $v ) {
						$sub = (string) $sub;
						if ( preg_match( Digitalisimo_AI_Assistant_Tools::CARD_SECRETS, $sub ) ) {
							$rows[] = array( 'Clave de ' . $gateway, '(oculto)' );
						} elseif ( is_scalar( $v ) && null !== self::text_value( $v ) ) {
							$rows[] = array( ( isset( self::GATEWAY_SETTINGS[ $sub ] ) ? self::ucfirst( (string) preg_replace( '/^(el|la|los|las) /u', '', self::GATEWAY_SETTINGS[ $sub ] ) ) : 'Otro ajuste' ) . ' de ' . $gateway, self::text_value( $v ) );
						} else {
							++$more;
						}
					}
				} else {
					self::field_rows( array( $key => $value ), ' de ' . $gateway, array(), $rows, $more );
				}
			}
			return;
		}
		if ( 'setting' === $resource && array_key_exists( 'value', $data ) ) {
			$label  = self::store_setting( $in['setting_id'] ?? '' );
			$value  = is_scalar( $data['value'] ) ? self::text_value( $data['value'] ) : null;
			if ( null !== $value ) {
				$rows[] = array( '' !== $label ? self::ucfirst( (string) preg_replace( '/^(el|la|los|las) /u', '', $label ) ) . ' de tu tienda' : 'Ajuste de tu tienda', $value );
			} else {
				++$more;
			}
			unset( $data['value'] );
		}
		self::field_rows( $data, '', array(), $rows, $more );
	}

	/** El nombre llano de un ajuste de la tienda, o '' si no se conoce. */
	private static function store_setting( $id ) {
		return self::STORE_SETTINGS[ (string) preg_replace( '/^woocommerce_/', '', self::scalar( $id ) ) ] ?? '';
	}

	private static function skydropx_rows( $action, array $sh, array &$rows, &$more ) {
		if ( 'update_products' === $action ) {
			$sides = array( 'length' => 'largo', 'width' => 'ancho', 'height' => 'alto' );
			foreach ( (array) ( is_array( $sh['items'] ?? null ) ? $sh['items'] : array() ) as $item ) {
				$parts = array();
				foreach ( is_array( $item ) ? $item : array() as $key => $value ) {
					if ( 'weight' === $key && is_numeric( $value ) ) {
						$parts[] = 'peso ' . self::number( $value ) . ' ' . self::unit( 'woocommerce_weight_unit', 'kg' );
					} elseif ( isset( $sides[ $key ] ) && is_numeric( $value ) ) {
						$parts[] = $sides[ $key ] . ' ' . self::number( $value ) . ' ' . self::unit( 'woocommerce_dimension_unit', 'cm' );
					} elseif ( 'product_id' !== $key ) {
						++$more;
					}
				}
				$name = is_array( $item ) ? self::product_name( $item['product_id'] ?? 0 ) : '';
				if ( $parts ) {
					$rows[] = array( '' !== $name ? '«' . $name . '»' : 'Un producto', implode( ', ', $parts ) );
				}
			}
		} elseif ( 'set_tracking' === $action ) {
			$tracking = is_array( $sh['tracking'] ?? null ) ? $sh['tracking'] : array();
			if ( isset( $tracking['number'] ) && null !== self::text_value( $tracking['number'] ) ) {
				$rows[] = array( 'Número de rastreo', self::text_value( $tracking['number'] ) );
			}
			if ( isset( $tracking['company'] ) && null !== self::text_value( $tracking['company'] ) ) {
				$rows[] = array( 'Paquetería', self::text_value( $tracking['company'] ) );
			}
		}
	}

	/** Lo que Google muestra de una página. */
	private static function seo_rows( array $in, array $sh, array &$rows, &$more ) {
		$page = self::title( $in['post_id'] ?? 0 );
		if ( '' !== $page ) {
			$rows[] = array( 'Página', '«' . self::clip( $page, 80 ) . '»' );
		}
		$texts = array( 'title' => 'Título que muestra Google', 'description' => 'Descripción que muestra Google', 'keywords' => 'Palabras clave', 'social_title' => 'Título al compartir en redes', 'social_description' => 'Descripción al compartir en redes', 'breadcrumb_title' => 'Nombre en la ruta de navegación' );
		foreach ( array_diff_key( $sh, array_flip( self::CONTEXT_KEYS ) ) as $key => $value ) {
			if ( isset( $texts[ $key ] ) ) {
				$rows[] = array( $texts[ $key ], self::text_value( $value ) ?? 'el automático' );
			} elseif ( 'noindex' === $key || 'nofollow' === $key || 'pillar' === $key ) {
				$rows[] = array( array( 'noindex' => 'Oculta en Google', 'nofollow' => 'Google no sigue sus enlaces', 'pillar' => 'Página principal de su tema' )[ $key ], self::truthy( $value ) ? 'sí' : 'no' );
			} elseif ( 'canonical' === $key ) {
				$rows[] = array( 'Dirección principal', '' === trim( self::scalar( $value ) ) ? 'la automática' : self::address( self::scalar( $value ) ) );
			} elseif ( 'schema_type' === $key && is_scalar( $value ) && isset( self::SCHEMA_TYPES[ (string) $value ] ) ) {
				$rows[] = array( 'Tipo de contenido para Google', self::SCHEMA_TYPES[ (string) $value ] );
			} elseif ( 'related_pillar' === $key && is_scalar( $value ) ) {
				$main   = self::title( (int) $value );
				$rows[] = array( 'Tema al que pertenece', (int) $value > 0 ? ( '' !== $main ? '«' . self::clip( $main, 80 ) . '»' : 'el de otra página' ) : 'ninguno' );
			} else {
				++$more;
			}
		}
	}

	/** El estado y el título de una página. */
	private static function page_rows( array $in, array $sh, array &$rows, &$more ) {
		$page = self::title( $in['post_id'] ?? 0 );
		if ( '' !== $page ) {
			$rows[] = array( 'Página', '«' . self::clip( $page, 80 ) . '»' );
		}
		$settings = is_array( $sh['settings'] ?? null ) ? $sh['settings'] : array_diff_key( $sh, array_flip( self::CONTEXT_KEYS ) );
		$states   = array( 'publish' => 'publicada', 'draft' => 'borrador', 'private' => 'privada', 'pending' => 'pendiente de revisión', 'future' => 'programada' );
		foreach ( $settings as $key => $value ) {
			if ( ( 'post_status' === $key || 'status' === $key ) && is_scalar( $value ) && isset( $states[ (string) $value ] ) ) {
				$rows[] = array( 'Estado', $states[ (string) $value ] );
			} elseif ( ( 'post_title' === $key || 'title' === $key ) && is_scalar( $value ) && null !== self::text_value( $value ) ) {
				$rows[] = array( 'Título', self::text_value( $value ) );
			} else {
				++$more;
			}
		}
	}

	/** Estilos generales, estilos guardados y los colores y letras del sitio. */
	private static function style_rows( $name, array $ops, array &$rows, &$more ) {
		foreach ( $ops as $op ) {
			if ( ! is_array( $op ) ) {
				++$more;
				continue;
			}
			$action = strtolower( self::scalar( $op['action'] ?? 'update' ) );
			$gone   = in_array( $action, array( 'delete', 'archive', 'remove' ), true );
			if ( 'elementor/manage-global-variable' === $name ) {
				$type  = self::scalar( $op['type'] ?? '' );
				$label = array( 'global-color-variable' => 'Un color de tu sitio', 'global-font-variable' => 'Una letra de tu sitio' )[ $type ] ?? ( $gone ? 'Un color, letra o tamaño de tu sitio' : '' );
				if ( '' === $label ) {
					++$more;
				} elseif ( $gone ) {
					$rows[] = array( $label, 'se quita' );
				} elseif ( 'global-color-variable' === $type && ( $color = self::color( self::scalar( $op['value'] ?? '' ) ) ) ) {
					$rows[] = '' !== $color[1] ? array( $label, $color[0], $color[1] ) : array( $label, $color[0] );
				} elseif ( 'global-font-variable' === $type && '' !== ( $family = self::font_family( self::scalar( $op['value'] ?? '' ) ) ) ) {
					$rows[] = array( $label, 'letra ' . $family );
				} else {
					++$more;
				}
				continue;
			}
			$tag   = strtolower( trim( self::scalar( $op['tag'] ?? '' ) ) );
			$label = 'elementor/manage-classes' === $name ? 'Un estilo de tu sitio' : ( self::TAGS[ $tag ] ?? '' );
			if ( '' === $label ) {
				++$more;
				continue;
			}
			if ( $gone ) {
				$rows[] = array( $label, 'elementor/manage-classes' === $name ? 'se quita' : 'se le quita el estilo que tenía' );
				continue;
			}
			list( $said, $swatch ) = self::css_words( self::scalar( $op['css'] ?? '' ), self::TAG_SIZES[ $tag ] ?? 16, $more );
			if ( '' !== $said ) {
				$rows[] = '' !== $swatch ? array( $label, $said, $swatch ) : array( $label, $said );
			}
		}
	}

	/**
	 * Un CSS dicho en llano: «letra Lato, delgada», «color de letra blanco, fondo verde», «letra más grande». Cada cosa
	 * que no se puede decir así (alturas de línea, márgenes, bloques para el ratón o el teléfono…) suma uno a $more.
	 *
	 * @return array{0:string,1:string} lo dicho y la primera muestrita de color (#rrggbb) o ''.
	 */
	private static function css_words( $css, $size, &$more ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		for ( $i = 0; $i < 4 && false !== strpos( $css, '{' ); $i++ ) {
			$css = (string) preg_replace_callback(
				'/[^;{}]*\{[^{}]*\}/',
				function () use ( &$more ) {
					++$more;
					return ';';
				},
				$css
			);
		}
		if ( preg_match( '/[{}]/', $css ) ) {
			++$more;
			$css = str_replace( array( '{', '}' ), ';', $css );
		}
		$family = '';
		$font   = array();
		$colors = array( 'color' => array(), 'background' => array() );
		$swatch = array( 'color' => '', 'background' => '' );
		$other  = array();
		foreach ( explode( ';', $css ) as $decl ) {
			$decl = trim( $decl );
			if ( '' === $decl ) {
				continue;
			}
			if ( false === strpos( $decl, ':' ) ) {
				++$more;
				continue;
			}
			list( $prop, $val ) = array_map( 'trim', explode( ':', $decl, 2 ) );
			$prop = strtolower( $prop );
			$val  = trim( (string) preg_replace( '/\s*!important\s*$/i', '', $val ) );
			$low  = strtolower( $val );
			if ( '' === $val || 'null' === $low || false !== strpos( $low, 'var(' ) ) {
				++$more;
				continue;
			}
			$said = '';
			switch ( $prop ) {
				case 'font-family':
					$family = self::font_family( $val );
					$said   = $family;
					break;
				case 'font-weight':
					$weight = is_numeric( $low ) ? ( (int) $low <= 300 ? 'delgada' : ( (int) $low <= 500 ? 'normal' : 'gruesa' ) ) : ( array( 'normal' => 'normal', 'bold' => 'gruesa', 'bolder' => 'gruesa', 'lighter' => 'delgada' )[ $low ] ?? '' );
					$said   = $weight;
					if ( '' !== $weight ) {
						$font[] = $weight;
					}
					break;
				case 'font-size':
					if ( preg_match( '/^(\d*\.?\d+)\s*(px|rem|em|pt|%)$/i', $low, $m ) ) {
						$px     = (float) $m[1] * array( 'px' => 1, 'rem' => 16, 'em' => 16, 'pt' => 4 / 3, '%' => 0.16 )[ $m[2] ];
						$said   = $px > $size * 1.05 ? 'más grande' : ( $px < $size * 0.95 ? 'más chica' : 'de tamaño normal' );
						$font[] = $said;
					}
					break;
				case 'font-style':
					$said = array( 'italic' => 'cursiva', 'oblique' => 'cursiva', 'normal' => 'sin cursiva' )[ $low ] ?? '';
					if ( '' !== $said ) {
						$font[] = $said;
					}
					break;
				case 'color':
				case 'background-color':
				case 'background':
					$color = self::color( $val );
					if ( $color ) {
						$which              = 'color' === $prop ? 'color' : 'background';
						$said               = ( 'color' === $prop ? 'color de letra ' : 'fondo ' ) . $color[0];
						$colors[ $which ][] = $said;
						$swatch[ $which ]   = '' !== $swatch[ $which ] ? $swatch[ $which ] : $color[1];
					}
					break;
				case 'text-transform':
					$said = array( 'uppercase' => 'en mayúsculas', 'lowercase' => 'en minúsculas', 'capitalize' => 'con mayúscula al inicio de cada palabra', 'none' => 'sin mayúsculas forzadas' )[ $low ] ?? '';
					break;
				case 'text-decoration':
				case 'text-decoration-line':
					$said = false !== strpos( $low, 'underline' ) ? 'subrayado' : ( false !== strpos( $low, 'line-through' ) ? 'tachado' : ( 'none' === $low ? 'sin subrayado' : '' ) );
					break;
				case 'text-align':
					$said = array( 'center' => 'centrado', 'left' => 'alineado a la izquierda', 'start' => 'alineado a la izquierda', 'right' => 'alineado a la derecha', 'end' => 'alineado a la derecha', 'justify' => 'justificado' )[ $low ] ?? '';
					break;
			}
			if ( '' === $said ) {
				++$more;
			} elseif ( ! in_array( $prop, array( 'font-family', 'font-weight', 'font-size', 'font-style', 'color', 'background-color', 'background' ), true ) ) {
				$other[] = $said;
			}
		}
		$parts = array();
		if ( '' !== $family || $font ) {
			$parts[] = 'letra ' . ( '' !== $family ? $family : array_shift( $font ) );
			$parts   = array_merge( $parts, $font );
		}
		// El color de la letra antes que el fondo, como lo diría una persona; la muestrita, del primero que se dice.
		return array( implode( ', ', array_merge( $parts, $colors['color'], $colors['background'], $other ) ), '' !== $swatch['color'] ? $swatch['color'] : $swatch['background'] );
	}

	/** «Lato», «sin remates»… o '' si no es un nombre de letra que se pueda decir. */
	private static function font_family( $value ) {
		$first   = trim( explode( ',', (string) $value )[0], " \t\n\r\"'" );
		$generic = array( 'sans-serif' => 'sin remates', 'serif' => 'con remates', 'monospace' => 'de máquina de escribir', 'cursive' => 'manuscrita', 'system-ui' => 'del sistema' );
		if ( isset( $generic[ strtolower( $first ) ] ) ) {
			return $generic[ strtolower( $first ) ];
		}
		return preg_match( '/^[\p{L}][\p{L}\p{N} .&]{0,39}$/u', $first ) ? $first : '';
	}

	/** Colores con nombre de CSS que se usan a mano. */
	const COLOR_WORDS = array( 'white' => 'ffffff', 'black' => '000000', 'red' => 'ff0000', 'green' => '008000', 'blue' => '0000ff', 'yellow' => 'ffff00', 'orange' => 'ffa500', 'purple' => '800080', 'pink' => 'ffc0cb', 'gray' => '808080', 'grey' => '808080', 'brown' => 'a52a2a', 'navy' => '000080', 'teal' => '008080', 'gold' => 'ffd700', 'silver' => 'c0c0c0' );

	/**
	 * Un color con su nombre aproximado y su muestrita: «#16a34a» → [«verde», «#16a34a»].
	 *
	 * @return array{0:string,1:string}|null
	 */
	private static function color( $value ) {
		$v = strtolower( trim( (string) $value ) );
		if ( 'transparent' === $v ) {
			return array( 'transparente', '' );
		}
		$v = self::COLOR_WORDS[ $v ] ?? $v;
		if ( preg_match( '/^#?([0-9a-f]{3})$/', $v, $m ) ) {
			$v = $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		if ( preg_match( '/^#?([0-9a-f]{6})([0-9a-f]{2})?$/', $v, $m ) ) {
			$rgb = array( hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ) );
		} elseif ( preg_match( '/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})\s*([,\/]\s*[\d.]+%?\s*)?\)$/', $v, $m ) ) {
			$rgb = array( min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
		} else {
			return null;
		}
		list( $r, $g, $b ) = array( $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255 );
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		$hex = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
		if ( $l > 0.93 ) {
			return array( 'blanco', $hex );
		}
		if ( $l < 0.1 ) {
			return array( 'negro', $hex );
		}
		$s = $d / ( 1 - abs( 2 * $l - 1 ) );
		if ( $s < 0.15 ) {
			return array( $l > 0.7 ? 'gris claro' : ( $l < 0.3 ? 'gris oscuro' : 'gris' ), $hex );
		}
		if ( $max === $r ) {
			$h = 60 * fmod( ( $g - $b ) / $d, 6 );
		} elseif ( $max === $g ) {
			$h = 60 * ( ( $b - $r ) / $d + 2 );
		} else {
			$h = 60 * ( ( $r - $g ) / $d + 4 );
		}
		$h = $h < 0 ? $h + 360 : $h;
		if ( $h < 15 || $h >= 345 ) {
			$name = 'rojo';
		} elseif ( $h < 40 ) {
			$name = $l < 0.35 ? 'café' : 'naranja';
		} elseif ( $h < 65 ) {
			$name = 'amarillo';
		} elseif ( $h < 170 ) {
			$name = 'verde';
		} elseif ( $h < 195 ) {
			$name = 'turquesa';
		} elseif ( $h < 255 ) {
			$name = 'azul';
		} elseif ( $h < 290 ) {
			$name = 'morado';
		} else {
			$name = 'rosa';
		}
		if ( 'café' !== $name ) {
			$name .= $l > 0.75 ? ' claro' : ( $l < 0.25 ? ' oscuro' : '' );
		}
		return array( $name, $hex );
	}

	/* ------------------------------------------------------------------ */
	/* Nombres y formatos.                                                  */
	/* ------------------------------------------------------------------ */

	private static function field( $key ) {
		return self::FIELDS[ (string) $key ] ?? 'otros datos';
	}

	private static function product( $id ) {
		$name = self::product_name( $id );
		return '' !== $name ? '«' . $name . '»' : 'ese producto';
	}

	/** El nombre de un producto (recortado), o ''. */
	private static function product_name( $id ) {
		$id   = is_scalar( $id ) ? (int) $id : 0;
		$name = '';
		if ( $id > 0 && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			$name    = $product ? trim( self::strip( (string) $product->get_name() ) ) : '';
		}
		if ( '' === $name ) {
			$name = self::title( $id );
		}
		return '' !== $name ? self::clip( $name, 80 ) : '';
	}

	private static function page( $id ) {
		$title = self::title( $id );
		return '' !== $title ? 'la página «' . self::clip( $title, 80 ) . '»' : 'esa página';
	}

	private static function title( $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! function_exists( 'get_post' ) ) {
			return '';
		}
		$post = get_post( $id );
		return $post && isset( $post->post_title ) ? trim( self::strip( (string) $post->post_title ) ) : '';
	}

	private static function term( $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! function_exists( 'get_term' ) ) {
			return '';
		}
		$term = get_term( $id );
		return is_object( $term ) && ! is_wp_error( $term ) && isset( $term->name ) ? self::clip( (string) $term->name, 60 ) : '';
	}

	private static function user( $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! function_exists( 'get_userdata' ) ) {
			return '';
		}
		$user = get_userdata( $id );
		return $user && isset( $user->display_name ) ? self::clip( (string) $user->display_name, 60 ) : '';
	}

	private static function gateway( $id ) {
		$names = array( 'bacs' => 'Transferencia bancaria', 'cod' => 'Pago contra entrega', 'cheque' => 'Cheque', 'paypal' => 'PayPal', 'ppcp-gateway' => 'PayPal', 'stripe' => 'Tarjeta (Stripe)', 'woo-mercado-pago-basic' => 'Mercado Pago', 'woo-mercado-pago-custom' => 'Mercado Pago (tarjeta)' );
		if ( function_exists( 'WC' ) && is_object( WC() ) && method_exists( WC(), 'payment_gateways' ) ) {
			try {
				$all = WC()->payment_gateways()->payment_gateways();
				if ( isset( $all[ $id ] ) && is_object( $all[ $id ] ) && method_exists( $all[ $id ], 'get_title' ) && '' !== (string) $all[ $id ]->get_title() ) {
					return self::clip( self::strip( (string) $all[ $id ]->get_title() ), 60 );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return $names[ $id ] ?? $id;
	}

	private static function address( $path ) {
		$path = trim( $path );
		if ( '' === $path ) {
			return '(ninguna)';
		}
		if ( preg_match( '#^https?://#i', $path ) ) {
			return (string) preg_replace( '#^https?://(www\.)?#i', '', $path );
		}
		$host = function_exists( 'home_url' ) ? (string) preg_replace( '#^https?://(www\.)?#i', '', rtrim( home_url( '/' ), '/' ) ) : '';
		return $host . '/' . ltrim( $path, '/' );
	}

	private static function unit( $option, $fallback ) {
		$unit = function_exists( 'get_option' ) ? (string) get_option( $option, $fallback ) : $fallback;
		$map  = array( 'lbs' => 'libras', 'oz' => 'onzas', 'in' => 'pulgadas', 'yd' => 'yardas' );
		return $map[ $unit ] ?? ( '' !== $unit ? $unit : $fallback );
	}

	private static function money( $value ) {
		$raw = self::scalar( $value );
		$n   = function_exists( 'wc_format_decimal' ) ? (float) wc_format_decimal( $raw ) : (float) str_replace( ',', '', $raw );
		$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		return ( '' !== $sym ? $sym : '$' ) . number_format( $n, floor( $n ) == $n ? 0 : 2, '.', ',' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	private static function number( $value ) {
		$n = (float) str_replace( ',', '', self::scalar( $value ) );
		return floor( $n ) == $n ? number_format( $n, 0, '.', ',' ) : rtrim( rtrim( number_format( $n, 2, '.', ',' ), '0' ), '.' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	private static function truthy( $value ) {
		return true === $value || 1 === $value || in_array( strtolower( self::scalar( $value ) ), array( '1', 'true', 'yes', 'si', 'sí', 'on' ), true );
	}

	private static function count_words( $n, $one, $many, $article = 'un' ) {
		$n = (int) $n;
		return 1 === $n ? ltrim( $article . ' ' . $one ) : $n . ' ' . $many;
	}

	/** « (con 2 datos más)» por lo que la frase no nombra, o ''. */
	private static function unnamed( array $data, array $named ) {
		$n = count( array_diff( array_map( 'strval', array_keys( $data ) ), $named ) );
		return $n ? ' (con ' . ( 1 === $n ? 'un dato más' : $n . ' datos más' ) . ')' : '';
	}

	/** «, con el envío gratis a sí y cuántas veces se puede usar a 1» por lo que la plantilla de creación no nombra. */
	private static function with_fields( array $data, array $named ) {
		$rest = array_diff_key( $data, array_flip( $named ) );
		return $rest ? ', con ' . self::changes( $rest, array() ) : '';
	}

	/** Un valor suelto como texto (un arreglo no se convierte: ''). */
	private static function scalar( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** «otro dato» u «otros 2 datos». */
	private static function others( $n ) {
		return 1 === (int) $n ? 'otro dato' : 'otros ' . (int) $n . ' datos';
	}

	private static function join( array $parts ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}

	private static function clip( $text, $max ) {
		// Lo invisible o de dirección (U+202E…) se ve marcado también en la frase.
		$text = Digitalisimo_AI_Assistant_Tools::visible_text( is_scalar( $text ) ? (string) $text : '' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return self::length( $text ) > $max ? rtrim( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) : substr( $text, 0, $max - 1 ) ) . '…' : $text;
	}

	private static function strip( $text ) {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $text ) : strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	}

	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	private static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}
}
