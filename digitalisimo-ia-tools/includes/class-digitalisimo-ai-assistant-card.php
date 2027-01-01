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
		'type'                => 'el tipo de producto', // Sólo con un tipo conocido (VALUE_WORDS); si no, se cuenta.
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
		'debug'           => 'el registro de errores',
		'enabled'         => 'si está activa',
		'order_button_text'  => 'el texto del botón de pagar',
		'enable_for_virtual' => 'si se ofrece en productos sin envío',
		'enable_for_methods' => 'las formas de envío con que se ofrece',
		'invoice_prefix'     => 'el inicio del número de pedido',
		'paymentaction'      => 'cuándo se cobra',
		'sort_code'          => 'la CLABE',
		'iban'               => 'el IBAN',
		'bic'                => 'el código BIC',
	);

	/** Los datos de una cuenta de la transferencia bancaria, como se leen en un estado de cuenta. */
	const ACCOUNT_PARTS = array(
		'bank_name'      => 'Banco',
		'account_number' => 'Cuenta',
		'sort_code'      => 'CLABE',
		'iban'           => 'IBAN',
		'bic'            => 'BIC',
		'account_name'   => 'Titular',
	);

	/**
	 * Valores en inglés dichos en español, por dato (revisión del 2026-12-03: «yes», «left_space», «hidden», «notify»,
	 * «taxable», «percent»… salían tal cual). Lo que no está aquí y es sí o no sale con YES_NO.
	 */
	const VALUE_WORDS = array(
		'currency_pos'       => array( 'left' => 'antes del número ($99)', 'right' => 'después del número (99$)', 'left_space' => 'antes del número, con espacio ($ 99)', 'right_space' => 'después del número, con espacio (99 $)' ),
		'catalog_visibility' => array( 'visible' => 'en la tienda y en las búsquedas', 'catalog' => 'sólo en la tienda', 'search' => 'sólo en las búsquedas', 'hidden' => 'en ningún lado (oculto)' ),
		'backorders'         => array( 'no' => 'no se permite', 'notify' => 'sí, avisando al cliente', 'yes' => 'sí' ),
		'tax_status'         => array( 'taxable' => 'con impuestos', 'shipping' => 'sólo el envío lleva impuestos', 'none' => 'sin impuestos' ),
		'discount_type'      => array( 'percent' => 'porcentaje', 'fixed_cart' => 'cantidad fija al total del carrito', 'fixed_product' => 'cantidad fija por producto' ),
		'type'               => array( 'simple' => 'sencillo', 'variable' => 'con opciones (talla, color…)', 'grouped' => 'agrupado', 'external' => 'de otra tienda' ),
		'allowed_countries'  => array( 'all' => 'a todos los países', 'all_except' => 'a todos menos algunos', 'specific' => 'sólo a algunos países' ),
		'ship_to_countries'  => array( '' => 'a los mismos a los que vendes', 'all' => 'a todos los países', 'specific' => 'sólo a algunos países', 'disabled' => 'no hago envíos' ),
		'tax_display_shop'   => array( 'incl' => 'con impuestos incluidos', 'excl' => 'sin impuestos' ),
		'tax_display_cart'   => array( 'incl' => 'con impuestos incluidos', 'excl' => 'sin impuestos' ),
		'weight_unit'        => array( 'kg' => 'kilos', 'g' => 'gramos', 'lbs' => 'libras', 'oz' => 'onzas' ),
		'dimension_unit'     => array( 'm' => 'metros', 'cm' => 'centímetros', 'mm' => 'milímetros', 'in' => 'pulgadas', 'yd' => 'yardas' ),
		'paymentaction'      => array( 'sale' => 'al momento de la compra', 'authorization' => 'después: al comprar sólo se aparta el dinero' ),
	);

	/** Sí o no, venga como venga. */
	const YES_NO = array( 'yes' => 'sí', 'no' => 'no', 'true' => 'sí', 'false' => 'no', 'on' => 'sí', 'off' => 'no' );

	/** Palabras sueltas en inglés que llegan como valor de un ajuste sin nombre conocido («Otro ajuste»). */
	const VALUE_COMMON = array( 'gold' => 'dorado', 'silver' => 'plateado', 'blue' => 'azul', 'black' => 'negro', 'white' => 'blanco', 'red' => 'rojo', 'green' => 'verde', 'enabled' => 'activado', 'disabled' => 'desactivado', 'none' => 'ninguno', 'all' => 'todos', 'left' => 'a la izquierda', 'right' => 'a la derecha', 'center' => 'al centro', 'top' => 'arriba', 'bottom' => 'abajo', 'default' => 'el de siempre', 'auto' => 'automático' );

	/** Datos que son texto libre de la persona: nunca se «traducen» (un producto puede llamarse «No» o «Gold»). */
	const FREE_TEXT = array( 'name', 'title', 'description', 'short_description', 'sku', 'code', 'note', 'purchase_note', 'slug', 'button_text', 'reason', 'first_name', 'last_name', 'email', 'company', 'address_1', 'address_2', 'city', 'keywords', 'social_title', 'social_description', 'breadcrumb_title', 'customer_note' );

	/** Los ajustes de la venta de dominios y hosting (Elements → Hosting), como los nombra su pantalla. */
	const HOSTING_SETTINGS = array(
		'ask_domain'             => 'Preguntar antes de pagar si el dominio es nuevo o uno que ya tiene',
		'require_domain_hosting' => 'Exigir dominio y hosting juntos',
		'simplify_checkout'      => 'Pedir menos datos al pagar',
		'form_selector'          => 'Formulario donde se buscan dominios',
		'domain_field'           => 'Campo del dominio en ese formulario',
		'extension_field'        => 'Campo de la extensión en ese formulario',
		'webuzo_user_prefix'     => 'Inicio del nombre de usuario de cada hosting',
		'pricing_enabled'        => 'Actualizar a diario el precio de los dominios',
		'pricing_rounding'       => 'Redondeo de los precios',
		'registrar'              => 'Dónde se registran los dominios',
		'registrar_by_tld'       => 'Dónde se registra cada extensión',
		'finder_order'           => 'Orden de las extensiones en el buscador',
		'finder_requirements'    => 'Requisitos de cada extensión en el buscador',
		'finder_upsell'          => 'Planes que se ofrecen junto con el dominio',
		'enabled'                => 'Venta de dominios y hosting activa',
		'provision_enabled'      => 'Crear el hosting y registrar el dominio solos al pagarse',
		'own_domain_auto'        => 'Crear solo el hosting de quien ya tiene dominio',
		'grace_days'             => 'Días de gracia antes de suspender',
		'pricing_cushion'        => 'Colchón sobre el tipo de cambio',
		'pricing_margin'         => 'Margen',
		'pricing_fee'            => 'Comisión de la pasarela',
		'pricing_vat'            => 'IVA sobre el que cobra la pasarela',
		'pricing_min_margin'     => 'Margen mínimo al registrar o renovar',
	);
	const HOSTING_YES_NO   = array( 'ask_domain', 'require_domain_hosting', 'simplify_checkout', 'pricing_enabled', 'enabled', 'provision_enabled', 'own_domain_auto' );
	const HOSTING_PERCENT  = array( 'pricing_cushion', 'pricing_margin', 'pricing_fee', 'pricing_vat', 'pricing_min_margin' );
	const HOSTING_ROUNDING = array( '10' => 'Múltiplo de 10 (1,470)', '9' => 'Múltiplo de 9 (1,467)', 'end9' => 'Terminado en 9 (1,469)', 'none' => 'Sin redondeo (al peso)' );
	const REGISTRARS       = array( 'namecheap' => 'Namecheap', 'dynadot' => 'Dynadot', 'default' => 'el predeterminado' );

	/**
	 * Ajustes de una parte de página que son texto que se ve: [fila, cómo se dice en la frase]. Los textos nuevos de una
	 * página se muestran (revisión del 2026-12-03: «Un cambio de diseño» escondía el teléfono y el correo que se ponían).
	 */
	const TEXT_KEYS = array(
		'title'               => array( 'Título', 'el título' ),
		'heading'             => array( 'Título', 'el título' ),
		'headline'            => array( 'Título', 'el título' ),
		'title_text'          => array( 'Título', 'el título' ),
		'subtitle'            => array( 'Subtítulo', 'el subtítulo' ),
		'text'                => array( 'Texto', 'el texto' ),
		'paragraph'           => array( 'Texto', 'el texto' ),
		'editor'              => array( 'Texto', 'el texto' ),
		'content'             => array( 'Texto', 'el texto' ),
		'description'         => array( 'Texto', 'el texto' ),
		'description_text'    => array( 'Texto', 'el texto' ),
		'label'               => array( 'Texto', 'el texto' ),
		'html'                => array( 'Texto', 'el texto' ),
		'testimonial_content' => array( 'Texto', 'el texto' ),
		'button_text'         => array( 'Texto del botón', 'el texto del botón' ),
		'btn_text'            => array( 'Texto del botón', 'el texto del botón' ),
		'caption'             => array( 'Pie de foto', 'el pie de foto' ),
		'alt'                 => array( 'Descripción de la foto', 'la descripción de la foto' ),
		'placeholder'         => array( 'Texto de ayuda del campo', 'el texto de ayuda del campo' ),
	);
	/** Ajustes que son un enlace. */
	const LINK_KEYS = array( 'link', 'url', 'href', 'destination', 'website', 'external_url' );
	/** «Abrir en otra pestaña», como venga. */
	const NEW_TAB_KEYS = array( 'istargetblank', 'is_external', 'target_blank', 'new_tab' );
	/** Las filas de texto (para no llamar «cambios de diseño» a lo que cuenta textos). */
	const TEXT_ROWS = array( 'Título', 'Subtítulo', 'Texto', 'Texto del botón', 'Pie de foto', 'Descripción de la foto', 'Texto de ayuda del campo', 'Enlace', 'Correo', 'Teléfono', 'Se abre en otra pestaña', 'Una clave' );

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

	/**
	 * Herramientas que la frase ya dice completas: sin «Ver detalles». `digitalisimo-ia/post-terms` arma su propia frase
	 * en llano con el plan ya resuelto (entrada, autor, categorías y etiquetas por su nombre, las que se crean y las que
	 * se quitan): no hay nada más que decir y sus datos (`terms`, `taxonomy`, `mode`) no deben salir como filas.
	 */
	const SENTENCE_ONLY = array( 'elementor/publish-document', 'elementor/create-preview-link', 'elementor/create-page', 'digitalisimo-sales/create-page', 'digitalisimo-seo/revert-post-seo', 'digitalisimo-hosting/domain-product', 'digitalisimo-ia/post-terms' );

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
			// Va a la pantalla de la persona: a quien nombre, completo (Digitalisimo_AI_Users::for_person()). La frase que
			// además queda escrita en la conversación, y vuelve al modelo, se arma aparte con los correos tapados (`say`).
			$make = function () use ( $name, $input, $simulation ) {
				$card = apply_filters( 'digitalisimo_ai_assistant_card', null, $name, $input );
				return is_array( $card ) ? array( $card, true ) : array( self::template( $name, $input, is_array( $simulation ) ? $simulation : null ), false );
			};
			list( list( $card, $own ), $named ) = class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::for_person( $make ) : array( $make(), false );
			if ( is_array( $card ) && $named ) {
				$card['say'] = (string) ( $make()[0]['text'] ?? '' );
			}
		} catch ( \Throwable $e ) {
			$card = null;
		}
		// «Ver detalles»: la herramienta que dice su propia frase trae sus filas (o ninguna); si no, las arma este servidor.
		$details = $own ? array_values( array_filter( (array) ( $card['details'] ?? array() ), 'is_array' ) ) : self::details( $entry, $input, is_array( $simulation ) ? $simulation : null );
		if ( ! is_array( $card ) || '' === trim( (string) ( $card['text'] ?? '' ) ) ) {
			// «Lo que lleva está en «Ver detalles»» sólo si ahí está todo: ninguna fila que sólo cuenta (segunda revisión).
			$named = $details && ! array_filter(
				$details,
				function ( $row ) {
					return '' === (string) ( $row[0] ?? '' );
				}
			);
			$card  = self::generic( $entry, $input, (string) $kind, $named );
		}
		if ( ! $own && class_exists( 'Digitalisimo_AI_Confirm', false ) && class_exists( 'Digitalisimo_AI_Popup_Rules', false ) ) {
			// Publicar a la vista una ventana que quizá no se pueda cerrar en un celular: se dice y se marca.
			$card = Digitalisimo_AI_Popup_Rules::ask( $card, Digitalisimo_AI_Confirm::doubt( $name, $input ) );
		}
		$card = array_merge( array( 'undo' => false, 'final' => '', 'ack' => false, 'ack_label' => '' ), $card );
		// Lo que la herramienta pone en la entrada al confirmar (p. ej. el código de un solo uso de una guía que cobra):
		// lo arma el servidor, se guarda con la acción y nunca lo escribe el modelo ni se muestra.
		$card['server_input'] = self::server_input( $card['server_input'] ?? null );
		if ( $card['ack'] && '' === $card['ack_label'] ) {
			$card['ack_label'] = 'Sí, entiendo y quiero hacerlo.';
		}
		$stats            = Digitalisimo_AI_Assistant_Tools::card_stats( $input, $name );
		if ( 'digitalisimo-woo/store-settings' === $name && self::secret_setting( $input ) ) {
			// Un ajuste de la tienda que es una clave: su valor va en «value», que card_stats() no sabe secreto.
			$stats['hidden'] = max( 1, (int) $stats['hidden'] );
		}
		$card['warnings'] = self::warnings( $stats, self::emails( Digitalisimo_AI_Assistant_Tools::card_values( $input, $name ) ) );
		// Lo que la simulación dice que no saldría (un deshacer que ya no se puede), primero y en llano.
		if ( is_array( $simulation ) && false === ( $simulation['allowed'] ?? null ) && is_string( $simulation['reason'] ?? null ) && '' !== trim( $simulation['reason'] ) ) {
			array_unshift( $card['warnings'], self::plain_reason( $simulation['reason'], 'undo' === strtolower( self::scalar( $input['action'] ?? '' ) ) ) );
		}
		$card['details'] = $details;
		$card['text']    = self::sentence( self::honest( (string) $card['text'], $details ) );
		if ( isset( $card['say'] ) ) {
			$card['say'] = '' !== trim( $card['say'] ) ? self::sentence( self::honest( $card['say'], $details ) ) : 'Voy a hacer un cambio en tu sitio.';
		}
		return $card;
	}

	/** La frase de una tarjeta guardada para lo que vuelve al modelo: sin los correos completos que sólo ve la persona. */
	public static function said( array $card ) {
		return trim( (string) ( $card['say'] ?? $card['text'] ?? '' ) );
	}

	/** Sólo pares sencillos (nombre en minúsculas, valor booleano, número o texto corto). */
	private static function server_input( $extra ) {
		$out = array();
		foreach ( is_array( $extra ) ? $extra : array() as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^[a-z_]{1,40}$/', $key ) && ( is_bool( $value ) || is_int( $value ) || ( is_string( $value ) && strlen( $value ) <= 200 ) ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * La frase sólo manda a «Ver detalles» lo que ahí está: un texto recortado «…» (completo en «Ver detalles»)» cuya fila
	 * no está (o no lo trae entero) se queda sin esa promesa.
	 */
	private static function honest( $text, array $details ) {
		return (string) preg_replace_callback(
			'/«([^«»]{1,400})…» \(completo en «Ver detalles»\)/u',
			function ( $m ) use ( $details ) {
				foreach ( $details as $row ) {
					$value = is_array( $row ) ? (string) ( $row[1] ?? '' ) : '';
					if ( false !== strpos( $value, $m[1] ) && self::length( $value ) > self::length( $m[1] ) + 3 ) {
						return $m[0];
					}
				}
				return '«' . $m[1] . '…»';
			},
			$text
		);
	}

	/** Los correos que lleva la entrada, sin repetir (para nombrarlos en el aviso). «usuario:clave@servidor» de una dirección no es uno: ahí se leía la clave. */
	private static function emails( $value, array &$out = array() ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				self::emails( $item, $out );
			}
		} elseif ( is_string( $value ) && preg_match_all( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', (string) preg_replace( '#//[^\s/?\#"\'<>]*@#', '//', $value ), $m ) ) {
			foreach ( $m[0] as $mail ) {
				$out[ strtolower( $mail ) ] = $mail;
			}
		}
		return array_values( $out );
	}

	/**
	 * Por qué un deshacer no saldría, en llano (revisión del 2026-12-03: el filtro de lo técnico se comía «desde ese cambio
	 * se modificó regular_price» y la persona confirmaba algo que iba a fallar). Nunca nombres de campos ni «delete».
	 */
	private static function plain_reason( $reason, $undo = false ) {
		$r = trim( (string) preg_replace( '/\s+/u', ' ', (string) $reason ) );
		if ( preg_match( '/se modificó (.+?)\.?$/u', $r, $m ) ) {
			$fields = array_values( array_filter( array_map( 'trim', explode( ',', $m[1] ) ), 'strlen' ) );
			$named  = array();
			$other  = 0;
			foreach ( $fields as $field ) {
				if ( isset( self::FIELDS[ $field ] ) ) {
					$named[] = self::FIELDS[ $field ];
				} else {
					++$other;
				}
			}
			$named = array_values( array_unique( $named ) );
			if ( $other ) {
				$named[] = 1 === $other ? 'otro dato' : 'otros ' . $other . ' datos';
			}
			return 'No se puede deshacer: ' . ( $named ? self::join( $named ) : 'eso' ) . ' ya se ' . ( count( $fields ) > 1 ? 'cambiaron' : 'cambió' ) . ' después.';
		}
		$known = array(
			'/variaciones creadas después/u'               => 'No se puede deshacer: el producto tiene variaciones nuevas desde ese cambio.',
			'/la variación cambió después de crearla/u'    => 'No se puede deshacer: esa variación ya se cambió después de crearla.',
			'/cambió después de crearlo/u'                 => 'No se puede deshacer: ya se cambió después de crearlo. Si ya no lo quieres, pídeme que lo borre.',
			'/el atributo ya tiene términos/u'             => 'No se puede deshacer: esa opción de producto ya tiene valores.',
			'/no devolvió el ID/u'                         => 'No se puede deshacer: tu tienda no dijo qué se creó.',
			'/falta el objeto/u'                           => 'No se puede deshacer: ya no se sabe qué se cambió.',
			'/Cambia metadatos/u'                          => 'No se puede deshacer: cambió datos internos.',
			'/Cambia el tipo o los atributos/u'            => 'No se puede deshacer: cambió el tipo o las opciones (talla, color…) del producto.',
			'/Un lote no se deshace/u'                     => 'No se puede deshacer: fue un cambio de varias cosas a la vez.',
			'/demasiado grande/u'                          => 'No se puede deshacer: el cambio es demasiado grande para guardarlo.',
			'/WordPress no lo sacó de la papelera/u'       => 'No se puede deshacer: no se pudo sacar de la papelera.',
		);
		foreach ( $known as $pattern => $said ) {
			if ( preg_match( $pattern, $r ) ) {
				return $said;
			}
		}
		if ( preg_match( '/tiene (\d+) términos? hijos?/u', $r, $m ) ) {
			return 'No se puede deshacer: tiene ' . self::count_words( (int) $m[1], 'subcategoría', 'subcategorías', 'una' ) . '.';
		}
		$r = (string) preg_replace( '/^(Ese cambio no se puede deshacer|No se deshizo)\s*:\s*/u', 'No se puede deshacer: ', $r );
		if ( ! self::technical( $r ) ) {
			return self::clip( $r, 300 );
		}
		// Lo que no se puede decir igual: sin la parte técnica entre paréntesis, o sólo que no saldría.
		$bare = trim( (string) preg_replace( '/\s*\([^()]*\)/u', '', $r ) );
		if ( '' !== $bare && ! self::technical( $bare ) ) {
			return self::clip( $bare, 300 );
		}
		return $undo || preg_match( '/deshac|deshiz/iu', $r ) ? 'No se puede deshacer este cambio.' : 'No se podría hacer este cambio.';
	}

	/** ¿Delata un texto técnico (llaves, guiones bajos, palabras en inglés o nombres de campos)? */
	private static function technical( $text ) {
		if ( preg_match( self::TECHNICAL, (string) $text ) ) {
			return true;
		}
		return (bool) preg_match( '/\b(' . implode( '|', array_map( 'preg_quote', array_keys( self::FIELDS ) ) ) . ')\b/', (string) $text );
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

	/** Vigencia de los enlaces de vista previa, en minutos (como Preview_Link de Elements). */
	const PREVIEW_DEFAULT = 1440;
	const PREVIEW_MIN     = 5;
	const PREVIEW_MAX     = 10080;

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
		'digitalisimo-ia/post-terms'         => 'el autor, las categorías y las etiquetas',
		'digitalisimo-ia/menus'              => 'los menús de tu sitio',
		'digitalisimo-ia/widgets'            => 'los bloques de las barras laterales y el pie',
		'digitalisimo-ia/site-identity'      => 'el logo y el ícono de tu sitio',
		'digitalisimo-ia/contact-forms'      => 'tus formularios de contacto',
		'digitalisimo-ia/classic-content'    => 'los textos y el diseño de una página',
		'digitalisimo-ia/open-assistant'     => 'el Asistente',
		'digitalisimo-tools/plugin-health'   => 'que todo cargue bien en tu sitio',
		'elementor/list-posts'               => 'tus páginas y entradas',
		'elementor/get-page-structure'       => 'cómo está armada una página',
		'elementor/create-page'              => 'tu página en borrador',
		'elementor/publish-document'         => 'publicar una página',
	);
	/** Pasos de tienda que dicen más que su herramienta, por acción. */
	const STEP_ACTIONS = array(
		'digitalisimo-ia/classic-content' => array( 'read_style' => 'cómo se ve una parte de tu página', 'style' => 'cómo se ve una parte de tu página' ),
		'digitalisimo-woo/skydropx'       => array(
			'status'          => 'tu conexión con Skydropx',
			'audit_products'  => 'el peso y las medidas de tus productos para Skydropx',
			'quote'           => 'una cotización de envío con Skydropx',
			'label'           => 'la guía de un envío',
			'update_products' => 'el peso y las medidas de tus productos',
			'set_tracking'    => 'el rastreo de un pedido',
			'label_options'   => 'las opciones de guía de un pedido',
			'batch_options'   => 'las guías de tus pedidos pagados',
			'refresh_label'   => 'cómo va la guía de un pedido',
		),
		'digitalisimo-woo/store-settings' => array(),
	);

	/**
	 * El rótulo llano de un paso del trabajo (lo que la pantalla muestra plegado tras «Consulté», «Cambio»…). Lo que no
	 * conoce se queda con la etiqueta de la herramienta.
	 */
	public static function step( $ability, $input, $fallback = '' ) {
		$input  = is_array( $input ) ? $input : array();
		$action = strtolower( self::scalar( $input['action'] ?? '' ) );
		if ( isset( self::STEP_ACTIONS[ $ability ][ $action ] ) ) {
			return self::STEP_ACTIONS[ $ability ][ $action ];
		}
		if ( 'digitalisimo-woo/store-settings' === $ability ) {
			$resource = strtolower( self::scalar( $input['resource'] ?? '' ) );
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
		$action = strtolower( self::scalar( $input['action'] ?? '' ) );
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
				return 'update' === $action ? self::hosting_update( $input ) : null;
			case 'digitalisimo-hosting/domain-product':
				return self::domain_product( $action, $input );
			case 'digitalisimo-seo/update-post-seo':
				return self::seo_update( $input );
			case 'digitalisimo-ia/post-terms':
				return class_exists( 'Digitalisimo_AI_Post_Terms' ) ? Digitalisimo_AI_Post_Terms::card( $input ) : null;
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
				// Los textos que se ponen, dichos (revisión del 2026-12-03: la frase no decía qué se agregaba).
				$texts = self::element_phrase( self::composition( (array) Digitalisimo_AI_Assistant_Tools::card_values( $input ) )['texts'], ' ' )[0];
				$what  = $texts ? ': ' . self::join( $texts ) : '';
				return $replace ? array( 'text' => 'Voy a reemplazar contenido de ' . self::page( $input['post_id'] ?? 0 ) . ( $texts ? ' por' . $what : '' ), 'final' => 'Lo que había en esa parte de la página se quita.', 'ack' => true, 'ack_label' => 'Sí, entiendo que se quita lo que había.' ) : array( 'text' => $texts ? 'Voy a agregar a ' . self::page( $input['post_id'] ?? 0 ) . $what : 'Voy a agregar contenido a ' . self::page( $input['post_id'] ?? 0 ) );
			case 'elementor/manage-site-parts':
				$out = array( 'text' => 'Voy a cambiar la cabecera, el pie u otra parte que se repite en tu sitio' );
				foreach ( (array) ( is_array( $input['operations'] ?? null ) ? $input['operations'] : array() ) as $op ) {
					if ( is_array( $op ) && in_array( self::scalar( $op['action'] ?? '' ), array( 'delete', 'remove', 'trash' ), true ) ) {
						$out = array( 'text' => 'Voy a quitar la cabecera, el pie u otra parte que se repite en tu sitio', 'ack' => true, 'ack_label' => 'Sí, entiendo que se quita de todo el sitio.' );
					}
				}
				return $out;
			case 'elementor/manage-elements':
				return self::elements( $input );
			case 'elementor/create-preview-link':
				return self::preview_link( $input );
			case 'elementor/manage-classes':
			case 'elementor/manage-default-styles':
			case 'elementor/manage-global-variable':
			case 'elementor/reorder-classes':
			case 'elementor/manage-component':
				// Quién lo usa, su huella y si se puede deshacer: Digitalisimo_AI_Builder_Globals.
				return apply_filters( 'digitalisimo_ai_assistant_style_card', self::styles( $name, $input ), $name, $input );
		}
		return null;
	}

	/** Productos y variaciones. */
	private static function products( $action, array $input, $simulation ) {
		$variation = 'variation' === strtolower( self::scalar( $input['resource'] ?? '' ) );
		$data      = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$what      = $variation ? 'una variación de ' . self::product( $input['product_id'] ?? 0 ) : 'el producto ' . self::product( $input['product_id'] ?? 0 );
		switch ( $action ) {
			case 'update':
				// Borrar sin llamarse «borrar» (revisión crítica del 2026-12-04): `status: trash` manda a la papelera, y
				// cambiarle el tipo a un producto con variaciones las borra para siempre. Los dos, con la casilla.
				$lost = $variation ? 0 : self::lost_variations( array( array( 'id' => $input['product_id'] ?? 0 ) + $data ) );
				if ( ! $variation && self::trashes( $data ) ) {
					$out  = self::deletion( $what, false );
					$rest = array_diff_key( $data, array( 'status' => 1 ) );
					if ( $rest ) {
						$out['text'] .= ' y cambiar ' . self::changes( $rest, array() );
					}
					return $lost ? self::with_lost( $out, $lost ) : $out;
				}
				$parts = self::changes( $data, self::sim_from( $simulation ) );
				$out   = array(
					'text' => 'Voy a cambiar en ' . $what . ' ' . $parts,
					'undo' => self::woo_undo( 'products', 'update', $data ),
				);
				return $lost ? self::with_lost( $out, $lost ) : $out;
			case 'create':
				$label = '' !== self::scalar( $data['name'] ?? '' ) ? ' «' . self::clip( self::scalar( $data['name'] ), 60 ) . '»' : '';
				$draft = in_array( self::scalar( $data['status'] ?? 'draft' ), array( 'draft', 'pending' ), true );
				$price = '' !== self::scalar( $data['regular_price'] ?? '' ) ? ' de ' . self::money( $data['regular_price'] ) : '';
				$more  = self::unnamed( $data, array( 'name', 'regular_price', 'status' ) );
				return array(
					'text' => $variation ? 'Voy a crear una variación nueva' . $price . ' en ' . self::product( $input['product_id'] ?? 0 ) . $more : 'Voy a crear el producto' . $label . $price . $more . ( $draft ? ' en borrador: no se verá en tu tienda hasta que lo publiques' : ' y se verá en tu tienda' ),
					'undo' => self::woo_undo( 'products', 'create', $data ),
				);
			case 'delete':
				return self::deletion( $what, ! empty( $input['force'] ) || $variation );
			case 'batch':
				return self::batch( $data, 'producto', 'productos', true, ! $variation, ! $variation );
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
		$resource = strtolower( self::scalar( $input['resource'] ?? 'category' ) );
		$n        = $names[ $resource ] ?? array( 'el elemento del catálogo', 'elemento del catálogo' );
		$data     = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$label    = '' !== self::scalar( $data['name'] ?? '' ) ? ' «' . self::clip( self::scalar( $data['name'] ), 60 ) . '»' : '';
		$current  = self::term( $input['term_id'] ?? 0 );
		switch ( $action ) {
			case 'create':
				return array(
					'text' => 'Voy a crear ' . $n[0] . $label,
					'undo' => 'review' !== $resource && self::woo_undo( 'catalog', 'create', $data ),
				);
			case 'update':
				if ( 'review' === $resource && self::trashes( $data ) ) {
					// Mandar una reseña a la papelera por su estado es borrarla: la misma tarjeta que `delete`.
					return self::deletion( $n[0] . ( '' !== $current ? ' «' . $current . '»' : '' ), false );
				}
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
		$resource = strtolower( self::scalar( $input['resource'] ?? 'order' ) );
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
		$who  = isset( $input['customer_id'] ) ? self::whom( $input['customer_id'] ) : '';
		switch ( $action ) {
			case 'create':
				return array(
					'text'  => 'Voy a crear la cuenta de cliente' . ( isset( $data['email'] ) && is_scalar( $data['email'] ) ? ' de ' . self::clip( (string) $data['email'], 80 ) : '' ),
					'final' => 'Al cliente le llega un correo de bienvenida: eso no se puede deshacer.',
				);
			case 'update':
				return array( 'text' => 'Voy a cambiar en la cuenta de ' . ( '' !== $who ? $who : 'ese cliente' ) . ' ' . self::changes( $data, array() ) );
			case 'delete':
				return self::deletion( 'la cuenta de ' . ( '' !== $who ? $who : 'ese cliente' ), true );
		}
		return null;
	}

	private static function coupons( $action, array $input ) {
		$data  = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$code  = '' !== self::scalar( $data['code'] ?? '' ) ? '«' . self::clip( (string) $data['code'], 40 ) . '»' : '';
		$saved = isset( $input['coupon_id'] ) ? self::title( $input['coupon_id'] ) : '';
		$which = '' !== $saved ? 'el cupón «' . $saved . '»' : 'el cupón';
		switch ( $action ) {
			case 'create':
				$off = '';
				if ( isset( $data['amount'] ) ) {
					$off = ' de ' . self::discount( $data['amount'], $data['discount_type'] ?? '' );
				}
				return array(
					'text' => 'Voy a crear el cupón ' . ( '' !== $code ? $code : '' ) . $off . self::with_fields( $data, array( 'code', 'amount', 'discount_type' ) ),
					'undo' => self::woo_undo( 'coupons', 'create', $data ),
				);
			case 'update':
				if ( self::trashes( $data ) ) {
					// Mandarlo a la papelera por su estado es borrarlo: la misma tarjeta que `delete`.
					$out  = self::deletion( $which, false );
					$rest = array_diff_key( $data, array( 'status' => 1 ) );
					if ( $rest ) {
						$out['text'] .= ' y cambiar ' . self::changes( $rest, array() );
					}
					return $out;
				}
				return array(
					'text' => 'Voy a cambiar en ' . $which . ' ' . self::changes( $data, array() ),
					'undo' => self::woo_undo( 'coupons', 'update', $data ),
				);
			case 'delete':
				return self::deletion( $which, ! empty( $input['force'] ) );
			case 'batch':
				return self::batch( $data, 'cupón', 'cupones', false, true );
			case 'undo':
				return self::undo( 'tus cupones' );
		}
		return null;
	}

	private static function store_settings( $action, array $input ) {
		$resource = strtolower( self::scalar( $input['resource'] ?? '' ) );
		$data     = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		if ( 'payment_gateway' === $resource && 'update' === $action ) {
			$gateway = self::clip( self::scalar( $input['gateway_id'] ?? '' ), 40 );
			if ( array_key_exists( 'enabled', $data ) && 1 === count( $data ) ) {
				return array( 'text' => ( self::truthy( $data['enabled'] ) ? 'Voy a activar' : 'Voy a desactivar' ) . ' la forma de pago «' . self::gateway( $gateway ) . '» en tu tienda' );
			}
			$parts = array();
			foreach ( $data as $key => $value ) {
				if ( 'settings' === $key && is_array( $value ) ) {
					foreach ( $value as $sub => $v ) {
						$sub = (string) $sub;
						if ( Digitalisimo_AI_Assistant_Tools::card_secret( $sub ) ) {
							$parts[] = 'una clave a un valor nuevo (oculto)';
						} elseif ( 'account_details' === $sub && is_array( $v ) ) {
							// La cuenta que recibirá los pagos, completa (revisión del 2026-12-03: decía «a «»»).
							$accounts = self::accounts( $v )[0];
							$parts[]  = ( count( $accounts ) > 1 ? 'las cuentas para recibir pagos a ' : 'la cuenta para recibir pagos a ' ) . ( $accounts ? self::join( array_map( function ( $a ) { return '«' . $a . '»'; }, $accounts ) ) : '«ninguna»' );
						} elseif ( 'enabled' === $sub ) {
							$parts[] = self::truthy( $v ) ? 'activarla' : 'desactivarla';
						} else {
							$shown   = self::setting_words( $sub, $v, ! isset( self::GATEWAY_SETTINGS[ $sub ] ) );
							$parts[] = ( self::GATEWAY_SETTINGS[ $sub ] ?? 'otro ajuste' ) . ( '' === $shown ? ' en blanco' : ' a «' . self::clip( $shown, 120 ) . '»' );
						}
					}
				} elseif ( 'enabled' === $key ) {
					$parts[] = self::truthy( $value ) ? 'activarla' : 'desactivarla';
				} else {
					if ( Digitalisimo_AI_Assistant_Tools::card_secret( (string) $key ) ) {
						$parts[] = 'una clave a un valor nuevo (oculto)';
						continue;
					}
					$shown   = self::setting_words( (string) $key, $value, ! isset( self::FIELDS[ (string) $key ] ) );
					$parts[] = ( self::FIELDS[ (string) $key ] ?? 'otro ajuste' ) . ( '' === $shown ? ' en blanco' : ' a «' . self::clip( $shown, 120 ) . '»' );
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
				if ( self::secret_setting( $input ) ) {
					return array( 'text' => 'Voy a cambiar ' . $what . ' a un valor nuevo (oculto)' );
				}
				$word = self::word( self::scalar( $input['setting_id'] ?? '' ), (string) $data['value'], '' === $label );
				return array( 'text' => 'Voy a cambiar ' . $what . ' a «' . ( null !== $word ? $word : self::clip( self::strip( (string) $data['value'] ), 80 ) ) . '»' );
			}
		}
		switch ( $action ) {
			case 'create':
				return array( 'text' => 'Voy a crear ' . $what . ( isset( $data['name'] ) ? ' «' . self::clip( self::scalar( $data['name'] ), 60 ) . '»' : '' ) );
			case 'update':
				return array( 'text' => 'Voy a cambiar ' . $what . ( $data ? ': ' . self::changes( $data, array() ) : '' ) );
			case 'delete':
				return self::deletion( $what, true );
			case 'batch':
				$delete = is_array( $data['delete'] ?? null ) ? count( $data['delete'] ) : ( empty( $data['delete'] ) ? 0 : 1 );
				if ( $delete ) {
					// Un lote que borra (las tasas de impuesto) borra para siempre: con la casilla, como cualquier borrado.
					$words = 'tax_rate' === $resource ? array( 'tasa de impuesto', 'tasas de impuesto', 'una' ) : array( 'ajuste', 'ajustes', 'un' );
					$rest  = ( is_array( $data['create'] ?? null ) ? count( $data['create'] ) : 0 ) + ( is_array( $data['update'] ?? null ) ? count( $data['update'] ) : 0 );
					return array(
						'text'      => 'Voy a borrar ' . self::count_words( $delete, $words[0], $words[1], $words[2] ) . ' de tu tienda' . ( $rest ? ' y a crear o cambiar ' . ( 1 === $rest ? 'otra' : 'otras ' . $rest ) . ' en el mismo grupo' : '' ),
						'final'     => 'Lo que se borra en grupo se borra para siempre: no se puede recuperar.',
						'ack'       => true,
						'ack_label' => 'Sí, entiendo que se borra para siempre.',
					);
				}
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

	/** Un valor de un ajuste como texto: en español si es una palabra conocida, una lista corta o el texto tal cual. */
	private static function setting_words( $key, $value, $loose ) {
		if ( is_bool( $value ) ) {
			return $value ? 'sí' : 'no';
		}
		if ( is_array( $value ) ) {
			return self::listing( $value );
		}
		$word = self::word( $key, self::scalar( $value ), $loose );
		return null !== $word ? $word : trim( self::strip( self::scalar( $value ) ) );
	}

	/** Una lista de valores sueltos («.com, .mx»), o '' si no es una lista así. */
	private static function listing( array $value ) {
		$out = array();
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) || '' === trim( (string) $item ) ) {
				return '';
			}
			$out[] = self::clip( (string) $item, 60 );
		}
		return implode( ', ', $out );
	}

	/**
	 * Las cuentas de una transferencia bancaria, una por cuenta: «Banco: BBVA · Cuenta: 111 · CLABE: …». Lo que no tiene
	 * nombre se cuenta.
	 *
	 * @return array{0:string[],1:int}
	 */
	private static function accounts( array $list ) {
		$out  = array();
		$more = 0;
		foreach ( $list as $account ) {
			if ( ! is_array( $account ) ) {
				if ( is_scalar( $account ) && '' !== trim( (string) $account ) ) {
					$out[] = self::clip( (string) $account, 200 );
				} else {
					++$more;
				}
				continue;
			}
			$parts = array();
			foreach ( self::ACCOUNT_PARTS as $key => $label ) {
				$v = trim( self::scalar( $account[ $key ] ?? '' ) );
				if ( '' !== $v ) {
					$parts[] = $label . ': ' . self::clip( $v, 80 );
				}
			}
			foreach ( array_diff_key( $account, self::ACCOUNT_PARTS ) as $v ) {
				if ( is_array( $v ) || '' !== trim( self::scalar( $v ) ) ) {
					++$more;
				}
			}
			$out[] = $parts ? implode( ' · ', $parts ) : 'una cuenta sin datos';
		}
		return array( $out, $more );
	}

	/** Los ajustes de la venta de dominios y hosting: cada uno con su nombre y su valor. */
	private static function hosting_update( array $input ) {
		$data = is_array( $input['data'] ?? null ) ? Digitalisimo_AI_Assistant_Tools::card_values( $input['data'] ) : array();
		list( $items, $more ) = self::hosting_items( is_array( $data ) ? $data : array() );
		if ( ! $items ) {
			return array( 'text' => 'Voy a cambiar ' . self::count_words( $more, 'ajuste', 'ajustes' ) . ' de la venta de dominios y hosting de tu sitio' );
		}
		$parts = array();
		foreach ( array_slice( $items, 0, 4 ) as $item ) {
			$parts[] = self::lower_first( $item[0] ) . ( 'en blanco' === $item[2] ? ' en blanco' : ' a ' . $item[2] );
		}
		$rest = count( $items ) - count( $parts ) + $more;
		if ( $rest ) {
			$parts[] = self::count_words( $rest, 'ajuste más', 'ajustes más' );
		}
		return array( 'text' => 'Voy a cambiar en la venta de dominios y hosting de tu sitio: ' . self::join( $parts ) );
	}

	/**
	 * [nombre, valor en la fila, valor en la frase] de cada ajuste de Hosting (revisión del 2026-12-03: «3 ajustes»
	 * escondía un precio de $1 y los correos que reciben los pagos); lo que no se puede decir se cuenta.
	 *
	 * @return array{0:array,1:int}
	 */
	private static function hosting_items( array $data ) {
		$items = array();
		$more  = 0;
		foreach ( $data as $key => $value ) {
			$key   = (string) $key;
			$label = self::HOSTING_SETTINGS[ $key ] ?? self::guess_label( $key );
			if ( ( is_string( $value ) && 0 === strpos( $value, Digitalisimo_AI_Assistant_Tools::MASK ) ) || in_array( $key, self::hosting_secrets(), true ) || Digitalisimo_AI_Assistant_Tools::card_secret( $key ) ) {
				$items[] = array( isset( self::HOSTING_SETTINGS[ $key ] ) ? $label : 'Una clave', '(oculto)', 'un valor nuevo (oculto)' );
				continue;
			}
			$said = self::hosting_value( $key, $value );
			if ( null === $said ) {
				++$more;
				continue;
			}
			$items[] = array( $label, $said[0], $said[1] );
		}
		return array( $items, $more );
	}

	/** Las claves de Hosting (su lista SECRET_KEYS, y una copia por si el módulo no está cargado). */
	private static function hosting_secrets() {
		$own = array( 'api_key', 'webuzo_api_key', 'banxico_token', 'dynadot_api_key' );
		return class_exists( 'Digitalisimo_Hosting' ) && defined( 'Digitalisimo_Hosting::SECRET_KEYS' ) ? array_merge( $own, (array) constant( 'Digitalisimo_Hosting::SECRET_KEYS' ) ) : $own;
	}

	/** El valor de un ajuste de Hosting: [en la fila, en la frase], o null. */
	private static function hosting_value( $key, $value ) {
		$quote = function ( $text ) {
			return array( $text, '«' . self::clip( $text, 120 ) . '»' );
		};
		if ( in_array( $key, self::HOSTING_YES_NO, true ) || is_bool( $value ) ) {
			return $quote( self::truthy( $value ) ? 'sí' : 'no' );
		}
		if ( 'pricing_rounding' === $key && isset( self::HOSTING_ROUNDING[ self::scalar( $value ) ] ) ) {
			return $quote( self::HOSTING_ROUNDING[ self::scalar( $value ) ] );
		}
		if ( 'registrar' === $key && isset( self::REGISTRARS[ strtolower( self::scalar( $value ) ) ] ) ) {
			return $quote( self::REGISTRARS[ strtolower( self::scalar( $value ) ) ] );
		}
		if ( in_array( $key, array( 'registrar_by_tld', 'finder_requirements' ), true ) && is_array( $value ) ) {
			$pairs = array();
			foreach ( $value as $ext => $v ) {
				if ( ! is_scalar( $v ) ) {
					return null;
				}
				if ( 'registrar_by_tld' === $key ) {
					$pairs[] = self::clip( (string) $ext, 30 ) . ': ' . ( self::REGISTRARS[ strtolower( (string) $v ) ] ?? self::clip( (string) $v, 40 ) );
				} else {
					$pairs[] = self::clip( (string) $ext, 30 ) . ': ' . ( '' === trim( (string) $v ) ? 'sin aviso' : self::text_value( $v ) );
				}
			}
			$text = $pairs ? implode( '; ', $pairs ) : 'ninguna';
			return array( $text, $text );
		}
		if ( 'finder_upsell' === $key && is_array( $value ) ) {
			$names = array();
			foreach ( $value as $id ) {
				$name    = self::product_name( $id );
				$names[] = '' !== $name ? '«' . $name . '»' : 'un plan';
			}
			$text = $names ? self::join( $names ) : 'todos los planes';
			return array( $text, $text );
		}
		if ( is_array( $value ) ) {
			$list = self::listing( $value );
			if ( '' === $list && $value ) {
				return null;
			}
			$list = '' === $list ? 'ninguna' : $list;
			return array( $list, $list );
		}
		$raw = trim( self::scalar( $value ) );
		if ( in_array( $key, self::HOSTING_PERCENT, true ) && is_numeric( $raw ) ) {
			return array( self::number( $raw ) . ' %', self::number( $raw ) . ' %' );
		}
		if ( is_numeric( str_replace( ',', '', $raw ) ) && preg_match( '/price|precio|cost|amount|monto|importe/i', $key ) ) {
			return array( self::money( $raw ), self::money( $raw ) );
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return array( self::number( $value ), self::number( $value ) );
		}
		if ( '' === $raw ) {
			return array( 'en blanco', 'en blanco' );
		}
		$word = self::word( $key, $raw, true );
		if ( null !== $word ) {
			return $quote( $word );
		}
		$text = (string) self::text_value( $raw );
		return array( $text, '«' . self::clip( trim( self::strip( $raw ) ), 120 ) . '»' );
	}

	/** El nombre llano de un ajuste que no se conoce, por lo que su clave deja ver. */
	private static function guess_label( $key ) {
		if ( preg_match( '/price|precio|cost|amount|monto|importe/i', $key ) ) {
			return 'Un precio';
		}
		if ( preg_match( '/mail|correo|receiver/i', $key ) ) {
			return 'Un correo';
		}
		if ( preg_match( '/phone|tel|whatsapp/i', $key ) ) {
			return 'Un teléfono';
		}
		if ( preg_match( '/url|link|enlace/i', $key ) ) {
			return 'Una dirección';
		}
		return 'Otro ajuste';
	}

	/** «Días de gracia» → «días de gracia», pero «IVA…» se queda. */
	private static function lower_first( $text ) {
		$text = (string) $text;
		if ( function_exists( 'mb_substr' ) ) {
			$second = mb_substr( $text, 1, 1, 'UTF-8' );
			return $second === mb_strtoupper( $second, 'UTF-8' ) && $second !== mb_strtolower( $second, 'UTF-8' ) ? $text : mb_strtolower( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' );
		}
		return lcfirst( $text );
	}

	private static function domain_product( $action, array $input ) {
		$product = self::product( $input['product_id'] ?? 0 );
		if ( 'mark' === $action ) {
			$tld = trim( self::scalar( $input['tld'] ?? '' ) );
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
		$title = trim( self::scalar( $input['title'] ?? '' ) );
		return array( 'text' => 'Voy a crear la página ' . ( '' !== $title ? '«' . self::clip( $title, 80 ) . '» ' : '' ) . 'en borrador: no se verá en tu sitio hasta que la publiques' );
	}

	private static function page_settings( array $input ) {
		$page     = self::page( $input['post_id'] ?? 0 );
		$settings = is_array( $input['settings'] ?? null ) ? $input['settings'] : array_diff_key( $input, array( 'post_id' => 1 ) );
		// El kit activo son los estilos generales de TODO el sitio: se dice qué se cambia, y los colores de la marca de
		// cuáles a cuáles (queja del 2026-12-04). La herramienta combina las listas globales por _id (Elements,
		// Settings_Merge::merge()): lo no enviado se queda.
		$kit = (int) get_option( 'elementor_active_kit', 0 );
		if ( $kit && (int) ( $input['post_id'] ?? 0 ) === $kit && class_exists( 'Digitalisimo_AI_Site_Wizard' ) ) {
			$parts = array();
			if ( is_array( $settings['system_colors'] ?? null ) ) {
				$old = get_post_meta( $kit, '_elementor_page_settings', true );
				$old = array_column( is_array( $old ) ? (array) ( $old['system_colors'] ?? array() ) : array(), 'color', '_id' );
				$new = array_merge( $old, array_column( array_filter( $settings['system_colors'], 'is_array' ), 'color', '_id' ) );
				if ( $old !== $new ) {
					$parts[] = 'los colores de tu marca de ' . Digitalisimo_AI_Site_Wizard::swatches( $old ) . ' a ' . Digitalisimo_AI_Site_Wizard::swatches( $new );
				}
			}
			$groups = array(
				'tus otros colores guardados'   => '/^custom_colors$/',
				'la letra de tu sitio'          => '/^(system_typography|custom_typography|[a-z0-9]+_typography_[a-z_]+)$/',
				'los botones'                   => '/^button_/',
				'los títulos'                   => '/^h[1-6]_/',
				'el fondo y el color del texto' => '/^body_(background_[a-z_]+|color)$/',
				'los enlaces'                   => '/^link_/',
			);
			foreach ( $groups as $label => $re ) {
				foreach ( array_keys( $settings ) as $key ) {
					if ( preg_match( $re, (string) $key ) && ! in_array( $label, $parts, true ) ) {
						$parts[] = $label;
					}
				}
			}
			$parts = array_values( array_unique( $parts ) );
			if ( $parts ) {
				$last = array_pop( $parts );
				return array( 'text' => 'Voy a cambiar en los estilos generales de todo tu sitio ' . ( $parts ? implode( ', ', $parts ) . ' y ' : '' ) . $last . ': se nota en todas las páginas' );
			}
		}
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
		// Con lo secreto ya oculto: la frase nunca dice una clave.
		$ops     = is_array( $input['operations'] ?? null ) ? (array) Digitalisimo_AI_Assistant_Tools::card_values( $input['operations'] ) : array();
		$parsed  = self::element_ops( $ops );
		$deletes = $parsed['deletes'];
		$page    = self::page( $input['post_id'] ?? 0 );
		list( $texts, $removes ) = self::element_phrase( $parsed['texts'], ' a ' );
		if ( $texts || $removes || $parsed['moves'] || $parsed['copies'] ) {
			// Lo que se ve, dicho: los textos nuevos (completos en «Ver detalles»), lo que se mueve y lo que se quita.
			$parts = $texts ? array( 'cambiar en ' . $page . ' ' . self::join( $texts ) ) : array();
			if ( $removes ) {
				$parts[] = 'quitar ' . self::join( $removes ) . ( $texts ? '' : ' de ' . $page );
			}
			$rest  = count( $parsed['design'] ) + ( $texts ? $parsed['other'] : 0 );
			if ( ! $texts && ! $removes && ( $parsed['other'] || $parsed['design'] ) ) {
				$parts[] = 'cambiar el diseño de ' . $page;
			} elseif ( $rest ) {
				$parts[] = 'hacer ' . self::count_words( $rest, 'cambio de diseño', 'cambios de diseño' );
			}
			if ( $parsed['moves'] ) {
				$parts[] = 'mover de lugar ' . self::count_words( $parsed['moves'], 'parte', 'partes', 'una' ) . ( $texts ? '' : ' de ' . $page );
			}
			if ( $parsed['copies'] ) {
				$parts[] = 'duplicar ' . self::count_words( $parsed['copies'], 'parte', 'partes', 'una' );
			}
			if ( $deletes ) {
				$parts[] = 'quitar ' . self::count_words( $deletes, 'parte', 'partes', 'una' );
			}
			$out = array( 'text' => 'Voy a ' . self::join( $parts ) );
			if ( $deletes ) {
				$out['ack']       = true;
				$out['ack_label'] = 'Sí, entiendo que se quita de la página.';
			}
			return $out;
		}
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
			if ( is_array( $op ) && in_array( self::scalar( $op['action'] ?? '' ), array( 'delete', 'archive' ), true ) ) {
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

	/** ¿Esos datos mandan algo a la papelera por su estado (`status: trash`)? Es borrar sin llamarse «borrar». */
	public static function trashes( $data ) {
		return is_array( $data ) && isset( $data['status'] ) && is_scalar( $data['status'] ) && 'trash' === strtolower( trim( (string) $data['status'] ) );
	}

	/**
	 * Cuántas variaciones borraría WooCommerce con esos cambios de productos (cada uno con su `id`): al cambiar el tipo
	 * de un producto variable a otro, sus variaciones se borran para siempre.
	 */
	public static function lost_variations( array $items ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$ids = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['type'], $item['id'] ) && is_scalar( $item['type'] ) && is_numeric( $item['id'] ) && 'variable' !== strtolower( trim( (string) $item['type'] ) ) ) {
				$ids[] = (int) $item['id'];
			}
		}
		$lost = 0;
		foreach ( array_unique( $ids ) as $id ) {
			$product = $id > 0 ? wc_get_product( $id ) : null;
			if ( is_object( $product ) && method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_children' ) ) {
				$lost += count( (array) $product->get_children() );
			}
		}
		return $lost;
	}

	/** La tarjeta de un cambio que además borra variaciones para siempre: lo dice y pide la casilla. */
	private static function with_lost( array $out, $lost ) {
		$said             = 1 === (int) $lost ? 'su variación se borra' : 'sus ' . (int) $lost . ' variaciones se borran';
		$out['final']     = trim( ( isset( $out['final'] ) && '' !== $out['final'] ? rtrim( (string) $out['final'], '.' ) . '. ' : '' ) . 'Al dejar de ser un producto con variaciones, ' . $said . ' para siempre: no se pueden recuperar.' );
		$out['ack']       = true;
		$out['ack_label'] = 'Sí, entiendo que se borran sus variaciones.';
		$out['undo']      = false;
		return $out;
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
	private static function batch( array $data, $one, $many, $products = false, $trashable = false, $retype = false ) {
		$parts  = array();
		$create = is_array( $data['create'] ?? null ) ? count( $data['create'] ) : 0;
		// Productos: cuántos se publican (lo que el Asistente crea nace en borrador salvo que se pida otra cosa).
		$public = 0;
		foreach ( $products && $create ? $data['create'] : array() as $item ) {
			if ( is_array( $item ) && in_array( self::scalar( $item['status'] ?? 'draft' ), array( 'publish', 'future' ), true ) ) {
				++$public;
			}
		}
		$update = is_array( $data['update'] ?? null ) ? $data['update'] : array();
		$delete = is_array( $data['delete'] ?? null ) ? count( $data['delete'] ) : 0;
		// Lo que un lote tira sin llamarse «borrar»: `status: trash` en sus cambios, y cambiarle el tipo a un producto con
		// variaciones (WooCommerce las borra para siempre). Revisión crítica del 2026-12-04.
		$trash  = $trashable ? count( array_filter( $update, array( __CLASS__, 'trashes' ) ) ) : 0;
		$lost   = $retype ? self::lost_variations( $update ) : 0;
		if ( $create ) {
			$publish = '';
			if ( $products ) {
				$publish = $public === $create ? ( 1 === $create ? ' y publicarlo' : ' y publicarlos' ) : ( $public ? ' (' . ( 1 === $public ? 'uno se publica' : $public . ' se publican' ) . ')' : ' en borrador' );
			}
			$parts[] = 'crear ' . self::count_words( $create, $one, $many ) . $publish;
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
		if ( $trash ) {
			$parts[] = 'mandar a la papelera ' . self::count_words( $trash, $one, $many );
		}
		if ( $delete ) {
			$parts[] = 'borrar ' . self::count_words( $delete, $one, $many );
		}
		$out = array( 'text' => 'Voy a ' . ( $parts ? self::join( $parts ) : 'cambiar varios ' . $many . ' a la vez' ) );
		if ( $trash ) {
			$out['final']     = 'Lo que va a la papelera se puede recuperar de ahí.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo que se borra.';
		}
		if ( $delete ) {
			$out['final']     = 'Lo que se borra en grupo se borra para siempre: no se puede recuperar.';
			$out['ack']       = true;
			$out['ack_label'] = 'Sí, entiendo que se borra para siempre.';
		}
		return $lost ? self::with_lost( $out, $lost ) : $out;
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
			if ( ! isset( self::FIELDS[ $key ] ) || ( 'type' === $key && null === self::word( 'type', self::scalar( $value ) ) ) ) {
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
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) && 'status' === $key ) ) {
			return $label;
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
		if ( in_array( $key, array( 'regular_price', 'sale_price', 'price', 'minimum_amount', 'maximum_amount' ), true ) && is_numeric( str_replace( ',', '', self::scalar( $value ) ) ) ) {
			return self::money( $value );
		}
		$word = self::word( $key, $value );
		if ( null !== $word ) {
			return '«' . $word . '»';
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
			// Un texto largo: su principio, para que se vea qué dice (el resto en «Ver detalles» si ahí está: honest()).
			return self::length( $plain ) <= 80 ? '«' . self::clip( $plain, 80 ) . '»' : '«' . self::clip( $plain, 120 ) . '» (completo en «Ver detalles»)';
		}
		return null;
	}

	/**
	 * Un valor en inglés dicho en español («left_space» → «antes del número, con espacio ($ 99)», «yes» → «sí»), o null.
	 * El texto libre de la persona nunca se traduce; con $loose (un ajuste sin nombre) también palabras sueltas («gold»).
	 */
	private static function word( $key, $value, $loose = false ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$key = (string) preg_replace( '/^woocommerce_/', '', (string) $key );
		$v   = strtolower( trim( $value ) );
		if ( isset( self::VALUE_WORDS[ $key ][ $v ] ) ) {
			return self::VALUE_WORDS[ $key ][ $v ];
		}
		if ( in_array( $key, self::FREE_TEXT, true ) ) {
			return null;
		}
		return self::YES_NO[ $v ] ?? ( $loose ? ( self::VALUE_COMMON[ $v ] ?? null ) : null );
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
	private static function warnings( array $st, array $emails = array() ) {
		$out = array();
		if ( $st['hosts'] ) {
			$out[] = 'Lleva enlaces a otros sitios: ' . implode( ', ', array_slice( array_keys( $st['hosts'] ), 0, 6 ) ) . '. Si no los pediste tú, di que no.';
		}
		if ( $st['code'] ) {
			$out[] = 'Lleva código que se ejecutaría en tu página. Si no lo pediste tú, di que no.';
		}
		if ( $st['tagged'] ) {
			// Sin escribir los signos: los textos que vuelven al modelo se limpian de etiquetas y se iría la explicación.
			$out[] = ( 1 === count( $st['tagged'] ) ? 'Este correo no se verá' : 'Estos correos no se verán' ) . ' en la página: ' . self::join( array_map( function ( $one ) { return self::clip( trim( $one, '<>' ), 120 ); }, array_slice( $st['tagged'], 0, 4 ) ) ) . '. Va entre los signos de menor y mayor que, y el navegador lo toma por una etiqueta. Pídelo sin esos signos.';
		}
		if ( $st['invisible'] ) {
			$out[] = 'Lleva letras invisibles o muchos espacios seguidos. Si no lo pediste tú, di que no.';
		}
		if ( $st['hidden'] ) {
			$out[] = 'Lleva contraseñas o claves (no se muestran). Si no las pediste tú, di que no.';
		}
		if ( $emails ) {
			// El correo se nombra aquí mismo (revisión del 2026-12-03: el aviso mandaba a «Ver detalles», donde a veces no
			// estaba); más de 6 se cuentan.
			$shown = array_map(
				function ( $mail ) {
					return self::clip( $mail, 120 );
				},
				array_slice( $emails, 0, 6 )
			);
			$rest  = count( $emails ) - count( $shown );
			$out[] = ( 1 === count( $emails ) ? 'Lleva una dirección de correo: ' : 'Lleva ' . count( $emails ) . ' direcciones de correo: ' ) . self::join( $rest ? array_merge( $shown, array( $rest . ' más' ) ) : $shown ) . '. Revisa que ' . ( 1 === count( $emails ) ? 'sea la correcta' : 'sean las correctas' ) . '.';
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
		// (Lo que la simulación dice que no saldría va arriba, en los avisos: aquí se perdería en «y N datos más».)
		if ( count( $rows ) > self::DETAIL_ROWS ) {
			$cut   = array_slice( $rows, self::DETAIL_ROWS );
			$more += count( $cut );
			$rows  = array_slice( $rows, 0, self::DETAIL_ROWS );
			foreach ( $cut as $row ) {
				if ( self::NOUN_DESIGN === $noun && in_array( (string) ( $row[0] ?? '' ), self::TEXT_ROWS, true ) ) {
					// Lo que queda fuera lleva textos: no se llama «cambios de diseño».
					$noun = self::NOUN_CHANGE;
				}
			}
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
	const NOUN_CHANGE  = array( 'un cambio más', '%d cambios más', 'Un cambio', '%d cambios' );

	/** Lo que delata un texto técnico (para no mostrar un aviso de la simulación que no se entiende). */
	const TECHNICAL = '/[{}\[\]_›#<>]|\b(update|patch|replace|tag|css|mode|json|id|null|true|false|delete|trash|force|undo|route|resource|action|error|change_id|object)\b/i';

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
			case 'elementor/build-composition':
				$parsed = 'elementor/build-composition' === $name ? self::composition( $sh ) : self::element_ops( $ops );
				foreach ( self::element_rows( $parsed ) as $row ) {
					$rows[] = $row;
				}
				$more += $parsed['other'];
				return self::NOUN_DESIGN;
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
				$suffix = '' !== $coupon ? ' del cupón «' . self::clip( $coupon, 60 ) . '»' : '';
				foreach ( $data as $key => $value ) {
					if ( 'amount' === $key && is_numeric( str_replace( ',', '', self::scalar( $value ) ) ) ) {
						$rows[] = array( 'Descuento' . $suffix, str_replace( ' de descuento', '', self::discount( $value, $data['discount_type'] ?? '' ) ) );
					} else {
						self::field_rows( array( $key => $value ), $suffix, array(), $rows, $more );
					}
				}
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
				list( $items, $m ) = self::hosting_items( $data );
				foreach ( $items as $item ) {
					$rows[] = array( $item[0], $item[1] );
				}
				$more += $m;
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
		self::field_rows( array_diff_key( $sh, array_flip( self::CONTEXT_KEYS ) ), '', array(), $rows, $more, true );
		return self::NOUN_DATA;
	}

	/** «10 % de descuento», «$100 de descuento» o «$100 de descuento por producto». */
	private static function discount( $amount, $type ) {
		$type = self::scalar( $type );
		if ( 'percent' === $type ) {
			return self::number( $amount ) . ' % de descuento';
		}
		return self::money( $amount ) . ' de descuento' . ( 'fixed_product' === $type ? ' por producto' : '' );
	}

	/**
	 * Lo que cambia en las partes de una página (elementor/manage-elements): los textos nuevos, los enlaces, el diseño que
	 * se puede decir en llano y lo que se quita, mueve o duplica; lo demás se cuenta en `other` (revisión del 2026-12-03:
	 * todo salía como «Un cambio de diseño», también el teléfono y el correo que se ponían).
	 */
	private static function element_ops( array $ops ) {
		$out = array( 'deletes' => 0, 'moves' => 0, 'copies' => 0, 'texts' => array(), 'design' => array(), 'other' => 0 );
		foreach ( $ops as $op ) {
			if ( ! is_array( $op ) ) {
				++$out['other'];
				continue;
			}
			$action = strtolower( self::scalar( $op['action'] ?? ( $op['op'] ?? 'update' ) ) );
			if ( in_array( $action, array( 'delete', 'remove' ), true ) ) {
				++$out['deletes'];
				continue;
			}
			if ( 'move' === $action ) {
				++$out['moves'];
				continue;
			}
			if ( 'duplicate' === $action ) {
				++$out['copies'];
				continue;
			}
			$seen = count( $out['texts'] ) + count( $out['design'] ) + $out['other'];
			if ( isset( $op['settings'] ) ) {
				self::element_settings( $op['settings'], '', '', $out['texts'], $out['other'] );
			}
			if ( array_key_exists( 'style', $op ) ) {
				self::element_style( self::scalar( $op['style'] ), self::scalar( $op['style_apply_mode'] ?? '' ), $out );
			}
			foreach ( array( 'classes', 'interactions' ) as $key ) {
				if ( array_key_exists( $key, $op ) ) {
					++$out['other'];
				}
			}
			if ( count( $out['texts'] ) + count( $out['design'] ) + $out['other'] === $seen ) {
				++$out['other'];
			}
		}
		return $out;
	}

	/** Lo que agrega el constructor (elementor/build-composition): los textos de cada parte y su diseño. */
	private static function composition( array $in ) {
		$out   = array( 'deletes' => 0, 'moves' => 0, 'copies' => 0, 'texts' => array(), 'design' => array(), 'other' => 0 );
		$hints = array();
		if ( preg_match_all( '/<\s*([a-z0-9-]+)[^>]*\bconfiguration-id\s*=\s*["\']([^"\']+)["\']/i', self::scalar( $in['xml_structure'] ?? '' ), $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $tag ) {
				$hints[ $tag[2] ] = (string) preg_replace( '/^e-/', '', strtolower( $tag[1] ) );
			}
		}
		if ( is_array( $in['element_config'] ?? null ) ) {
			foreach ( $in['element_config'] as $id => $settings ) {
				self::element_settings( $settings, '', $hints[ (string) $id ] ?? '', $out['texts'], $out['other'] );
			}
		} else {
			// Otra forma de datos: se buscan los textos en todo lo que no es dónde ni cómo.
			$rest = array_diff_key( $in, array_flip( array_merge( self::CONTEXT_KEYS, array( 'xml_structure', 'style', 'classes', 'interactions', 'mode', 'parent_id' ) ) ) );
			if ( $rest ) {
				self::element_settings( $rest, '', '', $out['texts'], $out['other'] );
			}
		}
		foreach ( is_array( $in['style'] ?? null ) ? $in['style'] : array() as $css ) {
			self::element_style( self::scalar( $css ), '', $out );
		}
		foreach ( array( 'classes', 'interactions' ) as $key ) {
			foreach ( is_array( $in[ $key ] ?? null ) ? $in[ $key ] : array() as $list ) {
				++$out['other'];
			}
		}
		return $out;
	}

	/** El CSS de una parte, en llano (o contado). */
	private static function element_style( $css, $mode, array &$out ) {
		$before                = $out['other'];
		list( $said, $swatch ) = self::css_words( $css, 16, $out['other'] );
		if ( '' !== $said ) {
			$out['design'][] = '' !== $swatch ? array( 'Diseño de una parte', $said, $swatch ) : array( 'Diseño de una parte', $said );
		} elseif ( $before === $out['other'] ) {
			if ( '' === trim( $css ) && 'replace' === strtolower( $mode ) ) {
				$out['design'][] = array( 'Diseño de una parte', 'se le quita el estilo que tenía' );
			} else {
				++$out['other'];
			}
		}
	}

	/**
	 * Los textos de los ajustes de una parte: [fila, valor en la fila, cómo se dice en la frase, valor en la frase]. Todo
	 * texto que no es claramente de diseño (color, tamaño, alineación, clase o etiqueta) se muestra, con un nombre llano
	 * por su clave (segunda revisión del 2026-12-03: el teléfono, el precio y el botón de un bloque salían como «4 cambios
	 * de diseño»). Lo de diseño, números y sí o no suman a $other; las claves salen «(oculto)».
	 */
	private static function element_settings( $value, $key, $hint, array &$texts, &$other, $depth = 0 ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['$$type'] ) && array_key_exists( 'value', $value ) ) {
				// Un ajuste con tipo (V4: {"$$type":"string","value":"Hola"}) es su valor.
				self::element_settings( $value['value'], $key, $hint, $texts, $other, $depth + 1 );
				return;
			}
			if ( $depth > 8 || ! $value ) {
				++$other;
				return;
			}
			foreach ( $value as $k => $v ) {
				self::element_settings( $v, is_string( $k ) ? $k : $key, $hint, $texts, $other, $depth + 1 );
			}
			return;
		}
		$k = strtolower( (string) $key );
		if ( in_array( $k, array( 'component_id', 'element_id', '$$type' ), true ) ) {
			return; // Cuál bloque o parte es, no lo que cambia.
		}
		if ( in_array( $k, array( 'action', 'op', 'mode', 'type', 'tag', 'widget', 'widgettype', 'eltype', 'el_type', 'id', 'configuration-id' ), true ) ) {
			++$other; // Qué clase de parte es o qué se hace con ella: no es un texto que se lea.
			return;
		}
		if ( in_array( $k, self::NEW_TAB_KEYS, true ) || ( 'target' === $k && '_blank' === $value ) ) {
			$texts[] = array( 'Se abre en otra pestaña', self::truthy( $value ) || '_blank' === $value ? 'sí' : 'no', '', '' );
			return;
		}
		$named = self::text_key( $k );
		if ( null === $value || ( is_string( $value ) && '' === trim( self::strip( $value ) ) ) ) {
			if ( $named ) {
				$texts[] = array( $named[0], 'se quita', $named[1], '' );
			} else {
				++$other;
			}
			return;
		}
		if ( ! is_string( $value ) && ! ( is_numeric( $value ) && $named && $named[2] ) ) {
			++$other;
			return;
		}
		$value = (string) $value;
		if ( 0 === strpos( $value, Digitalisimo_AI_Assistant_Tools::MASK ) || Digitalisimo_AI_Assistant_Tools::card_secret( $k ) ) {
			$texts[] = array( 'Una clave', '(oculto)', 'una clave', 'un valor nuevo (oculto)' );
			return;
		}
		$plain   = trim( (string) preg_replace( '/\s+/u', ' ', self::strip( $value ) ) );
		$decoded = (string) preg_replace( '/[\s\x00-\x1f]+/', '', html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( preg_match( '/^javascript:/i', $decoded ) ) {
			// Un enlace que ejecuta código no se muestra como si fuera un sitio.
			$texts[] = array( 'Enlace', 'con código (no se abrirá)', 'el enlace', 'uno con código (no se abrirá)' );
		} elseif ( preg_match( '/^mailto:([^?]+)/i', $plain, $m ) ) {
			$texts[] = array( 'Correo', '«' . self::clip( $m[1], 120 ) . '»', 'el correo', '«' . self::clip( $m[1], 120 ) . '»' );
		} elseif ( preg_match( '/^tel:(.+)$/i', $plain, $m ) ) {
			$texts[] = array( 'Teléfono', '«' . self::clip( $m[1], 40 ) . '»', 'el teléfono', '«' . self::clip( $m[1], 40 ) . '»' );
		} elseif ( in_array( $k, self::LINK_KEYS, true ) || preg_match( '#^https?://#i', $plain ) ) {
			$texts[] = array( 'Enlace', self::address( $plain ), 'el enlace', self::clip( self::address( $plain ), 100 ) );
		} elseif ( preg_match( '/^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i', $plain ) ) {
			$texts[] = array( 'Correo', '«' . self::clip( $plain, 120 ) . '»', 'el correo', '«' . self::clip( $plain, 120 ) . '»' );
		} elseif ( ( $named && ( $named[2] || isset( self::TEXT_KEYS[ $k ] ) ) ) || ! self::design_value( $plain ) ) {
			list( $label, $say ) = $named ? $named : array( 'Texto', 'el texto' );
			if ( 'Texto' === $label && 'button' === $hint ) {
				list( $label, $say ) = array( 'Texto del botón', 'el texto del botón' );
			} elseif ( 'Texto' === $label && 'heading' === $hint ) {
				list( $label, $say ) = array( 'Título', 'el título' );
			}
			$texts[] = array( $label, (string) self::text_value( $value ), $say, '«' . self::clip( $plain, 100 ) . '»' . ( self::length( $plain ) > 100 ? ' (completo en «Ver detalles»)' : '' ) );
		} else {
			++$other;
		}
	}

	/**
	 * El nombre llano de un ajuste por su clave: [fila, cómo se dice, ¿se muestra siempre?], o null. Teléfono, WhatsApp,
	 * precio y correo se muestran aunque parezcan un número.
	 */
	private static function text_key( $key ) {
		if ( isset( self::TEXT_KEYS[ $key ] ) ) {
			return array( self::TEXT_KEYS[ $key ][0], self::TEXT_KEYS[ $key ][1], false );
		}
		$by = array(
			'/whats/u'                                                       => array( 'WhatsApp', 'el WhatsApp', true ),
			'/phone|(^|[_-])(tel|telefono|teléfono|celular|movil|móvil)/u'   => array( 'Teléfono', 'el teléfono', true ),
			'/e-?mail|correo/u'                                              => array( 'Correo', 'el correo', true ),
			'/price|precio|cost|tarifa|monto/u'                              => array( 'Precio', 'el precio', true ),
			'/(^|[_-])(cta|button|btn|boton|botón)/u'                        => array( 'Texto del botón', 'el texto del botón', false ),
			'/title|titulo|título|heading|headline/u'                        => array( 'Título', 'el título', false ),
			'/address|direcci|domicilio/u'                                   => array( 'Dirección', 'la dirección', false ),
			'/(^|[_-])(name|nombre)($|[_-])/u'                               => array( 'Nombre', 'el nombre', false ),
			'/text|texto|label|desc|mensaje|message|content|caption|copy|p[aá]rrafo/u' => array( 'Texto', 'el texto', false ),
		);
		foreach ( $by as $pattern => $named ) {
			if ( preg_match( $pattern, (string) $key ) ) {
				return $named;
			}
		}
		return null;
	}

	/** Palabras de diseño que no son texto que se lee. */
	const DESIGN_WORDS = array( 'left', 'right', 'center', 'justify', 'start', 'end', 'top', 'bottom', 'middle', 'stretch', 'baseline', 'row', 'column', 'wrap', 'nowrap', 'none', 'auto', 'inherit', 'initial', 'unset', 'normal', 'bold', 'italic', 'uppercase', 'lowercase', 'capitalize', 'block', 'inline', 'flex', 'grid', 'hidden', 'visible', 'cover', 'contain', 'repeat', 'solid', 'dashed', 'dotted', 'absolute', 'relative', 'fixed', 'sticky', 'yes', 'no', 'true', 'false', 'on', 'off', 'default', 'custom', 'full', 'boxed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span', 'section', 'header', 'footer', 'nav', 'a', 'button', 'small', 'large', 'medium', 'xs', 'sm', 'md', 'lg', 'xl', 'transparent', 'string', 'number', 'boolean', 'update', 'delete', 'patch', 'replace', 'append', 'create', 'move', 'duplicate', 'remove' );

	/** ¿Es claramente de diseño (color, tamaño, alineación, clase o etiqueta) y no un texto que se lee? */
	private static function design_value( $plain ) {
		$v = strtolower( trim( (string) $plain ) );
		if ( '' === $v || in_array( $v, self::DESIGN_WORDS, true ) || isset( self::COLOR_WORDS[ $v ] ) ) {
			return true;
		}
		if ( preg_match( '/^#[0-9a-f]{3,8}$|^(rgba?|hsla?)\(|var\(|[;{}]/', $v ) ) {
			return true;
		}
		// Un número con o sin unidad, o varios con unidad («10px 20px»); «55 1234 5678» es un teléfono, no un tamaño.
		$size = '(-?\d*\.?\d+(px|em|rem|%|vh|vw|vmin|vmax|pt|s|ms|deg|fr|x)|0)';
		if ( preg_match( '/^-?\d*\.?\d+\s*(px|em|rem|%|vh|vw|vmin|vmax|pt|s|ms|deg|fr|x)?$/', $v ) || preg_match( '/^' . $size . '(\s+' . $size . ')+$/', $v ) ) {
			return true;
		}
		// Clases, ids y nombres internos: palabras sueltas en minúsculas con guion, guion bajo o número («e-con mi-clase»).
		$tokens = preg_split( '/\s+/', $v );
		foreach ( $tokens as $token ) {
			if ( ! preg_match( '/^[a-z0-9_-]+$/', $token ) ) {
				return false;
			}
		}
		foreach ( $tokens as $token ) {
			if ( ( preg_match( '/[-_\d]/', $token ) && preg_match( '/[a-z]/', $token ) ) || in_array( $token, self::DESIGN_WORDS, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Las filas de «Ver detalles» de unas partes de página: lo que se quita, los textos, lo que se mueve y el diseño. */
	private static function element_rows( array $p ) {
		$rows = array();
		if ( $p['deletes'] ) {
			$rows[] = array( 'Se quita', self::count_words( $p['deletes'], 'parte de la página', 'partes de la página', 'una' ) );
		}
		foreach ( $p['texts'] as $text ) {
			$rows[] = array( $text[0], $text[1] );
		}
		if ( $p['moves'] ) {
			$rows[] = array( 'Se cambia de lugar', self::count_words( $p['moves'], 'parte de la página', 'partes de la página', 'una' ) );
		}
		if ( $p['copies'] ) {
			$rows[] = array( 'Se duplica', self::count_words( $p['copies'], 'parte de la página', 'partes de la página', 'una' ) );
		}
		return array_merge( $rows, $p['design'] );
	}

	/**
	 * Para la frase: [lo que se pone («el título a «X»», «el texto a «Y»» y «otros 2 textos»), lo que se quita («el
	 * título»)]; con $joiner ' ' al agregar.
	 */
	private static function element_phrase( array $texts, $joiner ) {
		$sets    = array();
		$removes = array();
		foreach ( $texts as $t ) {
			if ( '' === $t[2] ) {
				continue;
			}
			if ( '' === $t[3] ) {
				$removes[] = $t[2];
			} elseif ( 'Una clave' === $t[0] ) {
				$sets[] = 'una clave (oculta)';
			} else {
				$sets[] = $t[2] . $joiner . $t[3];
			}
		}
		$rest = count( $sets ) - 3;
		$sets = array_slice( $sets, 0, 3 );
		if ( $rest > 0 ) {
			$sets[] = 1 === $rest ? 'otro texto' : 'otros ' . $rest . ' textos';
		}
		return array( $sets, array_values( array_unique( $removes ) ) );
	}

	/** Cada dato con nombre llano (y «de antes a ahora» si la simulación lo dio); lo que no lo tiene, se cuenta. */
	private static function field_rows( array $shown, $suffix, array $from, array &$rows, &$more, $guess = false ) {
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
			if ( isset( self::FIELDS[ $key ] ) && ( 'type' !== $key || null !== self::word( 'type', self::scalar( $value ) ) ) ) {
				$said = self::detail_value( $key, $value, $from[ $key ] ?? null );
				if ( null !== $said ) {
					$rows[] = array( self::detail_label( $key ) . ( 0 === strpos( $said, '(oculto)' ) ? '' : $suffix ), $said );
					continue;
				}
			} elseif ( is_string( $value ) && preg_match( '/^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i', trim( $value ) ) ) {
				// Un correo siempre se ve: el aviso amarillo pide revisarlo.
				$rows[] = array( 'Correo', '«' . self::clip( $value, 120 ) . '»' );
				continue;
			} elseif ( $guess && ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) && '' !== trim( (string) $value ) && 0 !== strpos( (string) $value, Digitalisimo_AI_Assistant_Tools::MASK ) ) {
				// Una herramienta ajena: el teléfono, el WhatsApp, el precio o el texto, con su nombre por la clave.
				$named = self::text_key( strtolower( $key ) );
				if ( $named && ( $named[2] || ! self::design_value( (string) $value ) ) ) {
					$rows[] = array( $named[0] . $suffix, 'Precio' === $named[0] && is_numeric( str_replace( ',', '', (string) $value ) ) ? self::money( $value ) : (string) self::text_value( (string) $value ) );
					continue;
				}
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
		$say   = function ( $v ) use ( $key, $plain ) {
			$word = self::word( $key, $v );
			return null !== $word ? $word : ( $plain ? self::text_value( $v ) : self::value( $key, $v ) );
		};
		$now = $say( $value );
		if ( null === $now || '' === $now ) {
			return null;
		}
		$was = null !== $before && is_scalar( $before ) && '' !== (string) $before ? $say( (string) $before ) : '';
		return '' !== (string) $was && $was !== $now ? 'de ' . $was . ' a ' . $now : $now;
	}

	/** Un texto como lo lee la persona: sin etiquetas, entre comillas y casi completo. */
	private static function text_value( $text ) {
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', self::strip( self::scalar( $text ) ) ) );
		if ( '' === $plain ) {
			return null;
		}
		// Completo hasta TEXT_MAX letras; lo que pase de ahí se cuenta, no se calla.
		$rest = self::length( $plain ) - self::TEXT_MAX;
		return $rest > 0 ? '«' . self::clip( $plain, self::TEXT_MAX ) . '» (y ' . $rest . ' letras más)' : '«' . self::clip( $plain, self::TEXT_MAX + 100 ) . '»';
	}

	/** Hasta cuántas letras de un texto se ven en «Ver detalles». */
	const TEXT_MAX = 2000;

	/** Un lote: lo nuevo con su nombre, lo que cambia con el nombre de cada uno y lo que se borra. */
	private static function batch_rows( array $data, $new, array &$rows, &$more ) {
		$coupon = 'Cupón nuevo' === $new;
		foreach ( (array) ( is_array( $data['create'] ?? null ) ? $data['create'] : array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				++$more;
				continue;
			}
			// Cada uno con su nombre, su precio (o su descuento) y si se publica (revisión del 2026-12-03).
			$label = trim( self::scalar( $item['name'] ?? ( $item['code'] ?? '' ) ) );
			$parts = array( '' !== $label ? '«' . self::clip( $label, 60 ) . '»' : 'sin nombre' );
			$named = array( 'name', 'code' );
			if ( $coupon ) {
				if ( is_numeric( str_replace( ',', '', self::scalar( $item['amount'] ?? '' ) ) ) ) {
					$parts[] = self::discount( $item['amount'], $item['discount_type'] ?? '' );
					$named[] = 'amount';
					$named[] = 'discount_type';
				}
			} else {
				foreach ( array( 'regular_price' => 'precio normal ', 'sale_price' => 'precio de oferta ' ) as $key => $say ) {
					if ( is_numeric( str_replace( ',', '', self::scalar( $item[ $key ] ?? '' ) ) ) ) {
						$parts[] = $say . self::money( $item[ $key ] );
						$named[] = $key;
					}
				}
				$states  = array( 'publish' => 'se publica', 'future' => 'se publica en su fecha', 'draft' => 'en borrador', 'pending' => 'pendiente de revisión', 'private' => 'privado' );
				$status  = strtolower( self::scalar( $item['status'] ?? 'draft' ) );
				$parts[] = $states[ $status ] ?? 'en estado «' . self::clip( $status, 30 ) . '»';
				$named[] = 'status';
			}
			$rows[] = array( $new, implode( ', ', $parts ) );
			$more  += count( array_diff( array_map( 'strval', array_keys( $item ) ), $named ) );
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
						$sub   = (string) $sub;
						$label = ( isset( self::GATEWAY_SETTINGS[ $sub ] ) ? self::ucfirst( (string) preg_replace( '/^(el|la|los|las) /u', '', self::GATEWAY_SETTINGS[ $sub ] ) ) : 'Otro ajuste' ) . ' de ' . $gateway;
						if ( Digitalisimo_AI_Assistant_Tools::card_secret( $sub ) ) {
							$rows[] = array( 'Clave de ' . $gateway, '(oculto)' );
						} elseif ( 'account_details' === $sub && is_array( $v ) ) {
							// Cada cuenta que recibirá los pagos, en una fila (revisión del 2026-12-03).
							list( $accounts, $m ) = self::accounts( $v );
							foreach ( $accounts as $account ) {
								$rows[] = array( 'Cuenta de ' . $gateway, $account );
							}
							if ( ! $accounts && ! $m ) {
								$rows[] = array( 'Cuentas de ' . $gateway, 'ninguna: se quitan las que había' );
							}
							$more += $m;
						} elseif ( 'enabled' === $sub ) {
							$rows[] = array( 'Forma de pago ' . $gateway, self::truthy( $v ) ? 'activa' : 'apagada' );
						} elseif ( is_scalar( $v ) || is_array( $v ) ) {
							$word  = is_scalar( $v ) ? self::word( $sub, self::scalar( $v ), ! isset( self::GATEWAY_SETTINGS[ $sub ] ) ) : null;
							$shown = null !== $word ? $word : ( is_array( $v ) ? self::listing( $v ) : ( is_bool( $v ) ? ( $v ? 'sí' : 'no' ) : self::text_value( $v ) ) );
							if ( is_array( $v ) && '' === $shown && $v ) {
								++$more;
							} else {
								$rows[] = array( $label, null === $shown || '' === $shown ? 'en blanco' : $shown );
							}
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
			$word   = is_scalar( $data['value'] ) ? self::word( self::scalar( $in['setting_id'] ?? '' ), self::scalar( $data['value'] ), '' === $label ) : null;
			$value  = null !== $word ? $word : ( is_scalar( $data['value'] ) ? self::text_value( $data['value'] ) : null );
			$value  = self::secret_setting( $in ) ? '(oculto)' : $value;
			if ( null !== $value ) {
				$rows[] = array( '' !== $label ? self::ucfirst( (string) preg_replace( '/^(el|la|los|las) /u', '', $label ) ) . ' de tu tienda' : 'Ajuste de tu tienda', $value );
			} else {
				++$more;
			}
			unset( $data['value'] );
		}
		self::field_rows( $data, '', array(), $rows, $more );
	}

	/** ¿Es una clave el ajuste de la tienda que se cambia (woocommerce_…_api_key, …_secret…)? */
	private static function secret_setting( array $in ) {
		return 'setting' === strtolower( self::scalar( $in['resource'] ?? '' ) ) && Digitalisimo_AI_Assistant_Tools::card_secret( (string) preg_replace( '/^woocommerce_/', '', self::scalar( $in['setting_id'] ?? '' ) ) );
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
			// El enlace que recibe el cliente y el estado del pedido (revisión del 2026-12-03: no se veían).
			if ( isset( $tracking['url'] ) && '' !== trim( self::scalar( $tracking['url'] ) ) ) {
				$rows[] = array( 'Enlace de rastreo', self::address( self::scalar( $tracking['url'] ) ) );
			}
			$more += count( array_diff_key( $tracking, array( 'number' => 1, 'company' => 1, 'url' => 1 ) ) );
			if ( isset( $sh['order_status'] ) && is_scalar( $sh['order_status'] ) && '' !== (string) $sh['order_status'] ) {
				$status = strtolower( (string) preg_replace( '/^wc-/', '', (string) $sh['order_status'] ) );
				$rows[] = array( 'Estado del pedido', self::ORDER_STATUS[ $status ] ?? '«' . self::clip( (string) $sh['order_status'], 40 ) . '»' );
			}
			if ( array_key_exists( 'customer_note', $sh ) ) {
				$rows[] = array( 'Aviso al cliente por correo', self::truthy( $sh['customer_note'] ) ? 'sí' : 'no' );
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
				// Lo demás con nombre llano (la frase lo nombra y puede decir «completo en «Ver detalles»»); si no, se cuenta.
				self::field_rows( array( $key => $value ), '', array(), $rows, $more );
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
					$rows[] = array( $label, self::SITE_FONT === $family ? $family : 'letra ' . $family );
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
			$before                = $more;
			list( $said, $swatch ) = self::css_words( self::scalar( $op['css'] ?? '' ), self::TAG_SIZES[ $tag ] ?? 16, $more );
			if ( '' !== $said ) {
				$rows[] = '' !== $swatch ? array( $label, $said, $swatch ) : array( $label, $said );
			} elseif ( $before === $more ) {
				// Un estilo vacío o de puro comentario no desaparece (revisión del 2026-12-03): vaciar con «reemplazar» quita
				// el que tenía; lo demás se cuenta.
				$bare = trim( (string) preg_replace( '#/\*.*?\*/#s', '', self::scalar( $op['css'] ?? '' ) ) );
				if ( '' === $bare && 'replace' === strtolower( self::scalar( $op['mode'] ?? '' ) ) ) {
					$rows[] = array( $label, 'elementor/manage-classes' === $name ? 'se le quita su diseño' : 'se le quita el estilo que tenía' );
				} else {
					++$more;
				}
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
			$first   = '' !== $family ? $family : array_shift( $font );
			$parts[] = self::SITE_FONT === $first ? $first : 'letra ' . $first;
			$parts   = array_merge( $parts, $font );
		}
		// El color de la letra antes que el fondo, como lo diría una persona; la muestrita, del primero que se dice.
		return array( implode( ', ', array_merge( $parts, $colors['color'], $colors['background'], $other ) ), '' !== $swatch['color'] ? $swatch['color'] : $swatch['background'] );
	}

	/** «Lato», «sin remates»… o '' si no es un nombre de letra que se pueda decir. */
	const SITE_FONT = 'la misma letra del sitio';

	private static function font_family( $value ) {
		$first   = trim( explode( ',', (string) $value )[0], " \t\n\r\"'" );
		if ( in_array( strtolower( $first ), array( 'inherit', 'initial', 'unset', 'revert' ), true ) ) {
			return self::SITE_FONT;
		}
		$generic = array( 'sans-serif' => 'sin remates', 'serif' => 'con remates', 'monospace' => 'de máquina de escribir', 'cursive' => 'manuscrita', 'system-ui' => 'del sistema' );
		if ( isset( $generic[ strtolower( $first ) ] ) ) {
			return $generic[ strtolower( $first ) ];
		}
		return preg_match( '/^[\p{L}][\p{L}\p{N} .&]{0,39}$/u', $first ) ? $first : '';
	}

	/** Colores con nombre de CSS que se usan a mano. */
	const COLOR_WORDS = array( 'white' => 'ffffff', 'black' => '000000', 'red' => 'ff0000', 'green' => '008000', 'blue' => '0000ff', 'yellow' => 'ffff00', 'orange' => 'ffa500', 'purple' => '800080', 'pink' => 'ffc0cb', 'gray' => '808080', 'grey' => '808080', 'brown' => 'a52a2a', 'navy' => '000080', 'teal' => '008080', 'gold' => 'ffd700', 'silver' => 'c0c0c0' );

	/** El nombre llano de un color («#C8102E» → «rojo»), o '' si no es un color. */
	public static function color_name( $value ) {
		$c = self::color( $value );
		return $c ? (string) $c[0] : '';
	}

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
			if ( isset( $m[2] ) && '00' === $m[2] ) {
				return array( 'transparente', '' );
			}
		} elseif ( preg_match( '/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})\s*(?:[,\/]\s*([\d.]+)(%?)\s*)?\)$/', $v, $m ) ) {
			// Con alfa 0 no se ve: «transparente» (revisión del 2026-12-03: rgba(0,0,0,0) salía como «negro»).
			if ( isset( $m[4] ) && '' !== $m[4] && 0.0 === (float) $m[4] ) {
				return array( 'transparente', '' );
			}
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

	/**
	 * La vista previa: cuánto dura el enlace y si los de antes dejan de servir (dueño, 2026-12-07). Las mismas reglas
	 * que Elements (Preview_Link::minutes()): 24 horas si no se pide otra cosa; lo pedido, de 5 minutos a 7 días; hasta
	 * 24 horas para quien no puede publicar esa página.
	 */
	private static function preview_link( array $input ) {
		$id      = (int) self::scalar( $input['post_id'] ?? ( $input['document_id'] ?? 0 ) );
		$post    = $id > 0 && function_exists( 'get_post' ) ? get_post( $id ) : null;
		$type    = $post && function_exists( 'get_post_type_object' ) ? get_post_type_object( (string) $post->post_type ) : null;
		$cap     = $type && isset( $type->cap->publish_posts ) ? (string) $type->cap->publish_posts : 'publish_posts';
		$max     = function_exists( 'current_user_can' ) && current_user_can( $cap ) ? self::PREVIEW_MAX : self::PREVIEW_DEFAULT;
		$asked   = $input['expires_in_minutes'] ?? null;
		$minutes = is_numeric( $asked ) && is_finite( (float) $asked ) ? (int) max( self::PREVIEW_MIN, min( $max, round( (float) $asked ) ) ) : min( self::PREVIEW_DEFAULT, $max );
		$cut     = is_numeric( $asked ) && (float) $asked > $max ? ( self::PREVIEW_MAX === $max ? ' (lo más que se puede)' : ' (lo más que permite tu usuario)' ) : '';
		$revoke  = ! empty( $input['revoke_previous_links'] ) && 'false' !== $input['revoke_previous_links'];
		return array(
			'text' => 'Voy a crear un enlace para que cualquiera que lo tenga pueda ver ' . self::page( $id ) . ' sin entrar a tu escritorio. El enlace sirve durante ' . self::span( $minutes ) . $cut . '. '
				. ( $revoke ? 'Los enlaces que ya habías compartido de esta página dejan de funcionar.' : 'Los enlaces que ya habías compartido de esta página siguen funcionando.' ),
		);
	}

	/** Un lapso en palabras: «24 horas», «90 minutos» → «1 hora y 30 minutos», «7 días». */
	private static function span( $minutes ) {
		$minutes = max( 0, (int) $minutes );
		if ( 1440 === $minutes ) {
			return '24 horas';
		}
		$parts = array();
		foreach ( array( array( 1440, 'día', 'días' ), array( 60, 'hora', 'horas' ), array( 1, 'minuto', 'minutos' ) ) as $unit ) {
			$n        = intdiv( $minutes, $unit[0] );
			$minutes -= $n * $unit[0];
			if ( $n > 0 ) {
				$parts[] = $n . ' ' . ( 1 === $n ? $unit[1] : $unit[2] );
			}
		}
		return $parts ? self::join( $parts ) : '0 minutos';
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

	/** Alguien, para la frase: con su usuario y su correo, porque el nombre puede repetirse (Digitalisimo_AI_Users::person()). */
	private static function whom( $id ) {
		$name = self::user( $id );
		if ( '' === $name || ! class_exists( 'Digitalisimo_AI_Users' ) ) {
			return '' !== $name ? '«' . $name . '»' : '';
		}
		return Digitalisimo_AI_Users::person( get_userdata( (int) $id ), '«', '»' );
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
