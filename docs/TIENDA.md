# DIGITALÍSIMO Tienda · diseño

Estado: **fases 0, 1 y 2 publicadas** (Tienda 1.0.0, `v2026.12.01.546`: el plugin, su empaquetado y CI, el registro de
módulos, «Reglas de pago y envío» y el módulo Suscripciones; Tienda 1.0.1, `v2026.12.02.549`: «Complementos de producto»
y «Códigos QR por pedido» con su MCP). **Fase 3 implementada** en la rama `tienda/fase-3`, sin publicar (2026-12-02):
«Ofertas», «Pago en una página» y «Campañas de cupones» con su MCP y sus widgets de Elements. Lo demás sigue en diseño.

Pedido del dueño del 2026-11-30: partir de todas las extensiones de WooCommerce que subió a
`reference/plugins/woocommerce/` y hacer una sola cosa nuestra, más robusta. Son trece: Bookings, Accommodation
Bookings, Product Add-Ons, Gift Cards, Deposits, Pre-Orders, Conditional Shipping and Payments, Advanced Shipping
Packages, One Page Checkout, Box Office, Product Vendors, Coupon Campaigns y Order Barcodes.

Aclaración del dueño del mismo día: Tienda es **público** como los demás plugins (catálogos, plugin.digitalisimo.net e
«Instalar todos» cuando WooCommerce está activo); sólo Hosting es privado. Además debe cubrir **todas** las extensiones
de referencia, incluidas Product Vendors y las cuatro de `reference/plugins/embudos/` (WPFunnels, WPFunnels Pro, Global
Funnel y LMS Funnel), con todos los módulos diseñados y en orden de valor para México.

## Reparto final del dueño (2026-11-30)

Esta sección manda sobre lo que diga el resto del documento, que se escribió antes del reparto.

- **DIGITALÍSIMO Tienda es el único plugin nuevo** (el octavo) y es «nuestro Woo». Lleva **sólo** estos módulos, todos
  apagados de fábrica: suscripciones (`subscriptions`), reglas de pago y envío (`rules`, que más adelante suma la
  acción «dividir en paquetes» en vez de un módulo `packages` aparte), complementos de producto (`addons`), códigos QR
  por pedido (`codes`), ofertas (`offers`), pago en una página (`onepage`), campañas de cupones (`campaigns`), anticipos
  y preventas (`deferred`), tarjetas de regalo (`giftcards`) y embudos (`funnels`, sobre `offers`).
- **Suscripciones es un módulo de Tienda**, no un plugin aparte. El código de la rama `subscriptions/fase-1`
  (derivado de WooCommerce Subscriptions con la API `wcs_*` por dentro y la convivencia con el original) se mueve a
  `digitalisimo-store/modules/subscriptions/` cuando su agente termine los arreglos de la revisión (ver §2.3).
- **Fuera de Tienda:**
  - **CFDI**: no se hace en los plugins; el dueño lo hará en una app aparte. No hay módulo `invoice`.
  - **Cobro con Mercado Pago, OXXO y SPEI**: lo hace el plugin oficial de Mercado Pago; el cobrador automático de la
    preaprobación vive en el módulo Suscripciones de Tienda. No hay plugin de pagos propio.
  - **Nichos**, cada uno su propio plugin que exige Tienda: DIGITALÍSIMO Reservas (con hospedaje), DIGITALÍSIMO Boletos
    y DIGITALÍSIMO Vendedores (después), y los que vengan. No se construyen ahora; Tienda deja los ganchos (§2.4).
- **Sin WooCommerce no hace nada** (revisión crítica del 2026-12-01). Tienda no declara `Requires Plugins: woocommerce`
(con esa cabecera, WordPress no deja desactivar WooCommerce mientras Tienda esté activa): sin WooCommerce activo ningún
módulo se carga y su estado es «detenido» con el motivo. Pide WordPress 6.0 como los demás plugins; el módulo
Suscripciones exige 7.0 (como WooCommerce Subscriptions 9.4.2 y WooCommerce 11.2) y, en un sitio más viejo, queda
detenido con el motivo.

- **Principio para todo Tienda (regla del dueño del 2026-11-30): los productos y servicios no se limitan a un pago ni
  a una plataforma.** Ningún módulo (suscripciones, anticipos, preventas, ofertas, tarjetas de regalo, embudos) depende
  de una sola pasarela: siempre funciona con cualquier forma de pago activa en la tienda (tarjeta, OXXO, SPEI,
  transferencia, depósito y otras pasarelas). Lo que necesita cobro automático usa cualquier pasarela con soporte
  recurrente, con Mercado Pago como una más; si no hay ninguna, cae a pago por enlace (el pedido pendiente con su botón
  de pagar, que sirve con cualquier método). Las reglas de pago y envío sólo muestran u ocultan las formas de pago que
  el dueño eligió; nunca exigen una en particular.
- **Fase 1 de Tienda = fase 0 + reglas de pago y envío.**

**Lo que trae la fase 1** (rama `tienda/fase-1`). El motor de condiciones y las reglas se escribieron desde cero
(`includes/class-conditions.php` y `modules/rules/`), sin copiar código de Conditional Shipping and Payments: era más
corto que portar sus 12 000 líneas y deja el motor puro y probado con PHP 7.4 a 8.5. Del original se toma la idea y se
lee su formato guardado para importarlo. Condiciones: total o subtotal con o sin IVA (en reglas de pago, el total es lo que se paga; en las de envío y destino, el de los productos tras descuentos, porque WooCommerce cotiza el envío antes de tener el total); código postal por rangos,
prefijos y listas pegadas (de envío, o de facturación si no hay otra); estado o país (`MX:NL`, `MX`); zona de envío;
categoría y producto (`in`, `not-in` y «sólo hay de»); tipo de cliente (sin cuenta, con cuenta o por rol); forma de pago
y envío elegidos. Acciones: ocultar, «mostrar sólo si» y bloquear un destino con mensaje (sólo en pedidos que se envían). Los envíos se eligen por método (`flat_rate`), instancia (`skydropx:5`, que abarca las tarifas que genera), ID exacto o comodín (`*fedex*`). El cambio en un clic desde el original avisa cuántas reglas quedaron apagadas o no se pudieron traer, y si el original está activado en toda la red pide a quien administra la red que lo confirme, porque lo desactiva en todos los sitios. Se aplica con los filtros de
WooCommerce, que respetan el pago clásico y la Store API, con la versión de las reglas en la huella de los paquetes de
envío para que no se usen tarifas viejas. Tiene depurador (sólo para quien administra la tienda), papelera de 30 días,
registro de cambios con deshacer, «Probar una compra» y las herramientas MCP `digitalisimo-store/modules` y
`digitalisimo-store/rules` en el módulo `digitalisimo-elements/modules/digitalisimo-store/` de Elements.

**Lo que trae la fase 2** (rama `tienda/fase-2`, 2026-12-01). Como en la fase 1, los dos módulos se escribieron desde
cero sin copiar código de los originales (más corto que portar y limpiar sus 20 000 y 2 500 líneas, y sin rastro de
terceros), pero **con sus mismos datos**, así que el cambio en un clic no migra nada y se puede volver:

- **Complementos de producto** (`modules/addons/`): elegir una opción (lista, botones o imágenes), casillas, texto corto y
  largo (con mínimo, máximo y «sólo letras/números/correo»), cantidad que multiplica su precio, monto que pone el cliente,
  fecha, archivo (imagen o PDF, sólo desde la ficha) y título. Cobro por pieza, una vez por renglón o porcentaje del
  precio; se suma al precio del producto y lleva su IVA. Por producto (pestaña «Complementos» del editor) o en grupos
  para toda la tienda o por categoría (Digitalisimo → Tienda → Complementos, categorías elegidas por su nombre), con
  papelera y deshacer. Ficha (también la de Elements: su widget «Añadir al carrito» usa `woocommerce_template_single_add_to_cart`,
  así que el gancho `woocommerce_before_add_to_cart_button` llega), total en vivo, carrito, pago clásico y de bloques
  (Store API con `addons_configuration` {ID: valor}, como el original), pedido (`_pao_ids` y `_pao_total`), correos, Mi
  cuenta y «Pedir de nuevo». Datos: `_product_addons`, `_product_addons_exclude_global` y `global_product_addon` (con
  `_priority`, `_all_products` y las categorías). Robustez: el precio se recalcula con los campos de hoy al cargar el
  carrito y antes de cada total (un precio viejo o manipulado en la sesión no llega al pago); montos del cliente sin
  negativos ni absurdos; en la lista de productos, uno con complementos lleva a su ficha («Elegir opciones»).
- **Códigos QR por pedido** (`modules/codes/`): generador propio de QR (ISO/IEC 18004, nivel M, versiones 1 a 10, las
  ocho máscaras) y Code 128, PNG escrito a mano (sin GD) para los correos y SVG para la página; no hizo falta
  tc-lib-barcode. Un código único y aleatorio por pedido en `_barcode_text` (12 caracteres sin 0/O ni 1/I), creado una
  sola vez con el candado común (`includes/class-lock.php`); entrada y salida en `_checked_in` una sola vez y con nota
  en el pedido; nada se registra ni se completa sin pagar; el cliente lo ve sólo pagado (ajustable; con cualquier forma
  de pago). Correos (imagen o texto plano), gracias y Mi cuenta; imagen en `?digitalisimo_codigo=` y también en
  `?wc_barcode=` (correos que mandó el original); escáner `[digitalisimo_escaner_codigos]` (alias `[scan_barcode]`) con
  lector de teclado y cámara (BarcodeDetector), por la ruta REST `digitalisimo-store/v1/codes/scan` (quien gestiona
  pedidos); cuadro «Código del pedido» en el escritorio. El cambio en un clic adopta su tipo y sus colores (Data Matrix
  pasa a QR; Code 39 y 93 a Code 128).
- **MCP** (Elements): `digitalisimo-store/addons` (`edit_products`) y `digitalisimo-store/codes` (`edit_shop_orders`; sus
  ajustes, `manage_woocommerce`), cada una sólo con su módulo encendido.
- Pendiente para después: los widgets propios de Elements para la ficha y el escáner (hoy sirven el widget «Añadir al
  carrito» y el shortcode en el widget de shortcode), la edición de complementos en un pedido ya hecho desde el
  escritorio y el informe de cuántos códigos se escanearon.

**Lo que trae la fase 3** (rama `tienda/fase-3`, 2026-12-02). Igual que en las fases 1 y 2: código propio escrito
desde cero (sin copiar el de los embudos, One Page Checkout ni Coupon Campaigns), con **sus mismos datos**, así que el
cambio en un clic no migra nada y se puede volver. Los tres módulos vienen apagados, duermen con su original activo y
ofrecen el cambio en un clic. Nada dice el nombre de un tercero al cliente.

- **Ofertas** (`modules/offers/`). *En el carrito*: una casilla en el pago clásico (antes de las formas de pago), en el de
  bloques (antes del bloque de pago, por la Store API: `cart/extensions` con el namespace `digitalisimo-store-offers` y
  la lista de ofertas en la respuesta del carrito), con el shortcode `[digitalisimo_oferta_carrito]` o el widget «Oferta
  en el carrito». Entra como un renglón más del **mismo pedido**, así que sirve con cualquier forma de pago (OXXO, SPEI,
  transferencia, tarjeta). El precio y las piezas los pone el servidor antes de cada total (precio de hoy del producto
  con el descuento de hoy: ninguno, porcentaje o pesos menos por pieza; nunca negativo); un solo renglón por oferta
  aunque haya doble clic; si se apaga la oferta o el carrito deja de cumplir su condición (productos, categorías o monto),
  sale del carrito antes de cobrarse; una oferta con descuento no acumula cupones de producto ni de porcentaje (uno de
  monto fijo al carrito se reparte como siempre, sin dar más de su monto). El renglón lleva `_digitalisimo_offer` y la
  marca del original `_wpfunnels_order_bump`, y el pedido `_wpfunnels_order_bump_products`. *Tras la compra*: en la página
  de gracias (sola, con `[digitalisimo_oferta_tras_compra]` o con el widget «Oferta tras la compra»), sólo para el dueño
  del pedido (con las reglas de la página de gracias de la tienda: un cliente con cuenta, sólo con su sesión; un
  invitado, con la clave del pedido y el correo de su sesión o en los primeros 10 minutos), dentro de su ventana (un día
  de fábrica) y sólo en pedidos hechos después de crear la oferta, «Agregar con su propio pago» crea un **pedido hijo**
  (**sin** `parent`: con las tablas propias de pedidos, borrar el padre borraría el hijo pagado y los informes lo
  contarían como reembolso; la relación vive en `_digitalisimo_offer_parent`, `_digitalisimo_offer_id`, la clave
  `_digitalisimo_offer_key` padre:oferta y las metas del original `_wpfunnels_offer_*`; el padre recibe
  `_wpfunnels_offer_child_orders` y una nota) y lleva a pagarlo con la forma
  de pago que el cliente quiera (la del padre preseleccionada; con OXXO o SPEI, su propia ficha). El pedido padre **nunca**
  cambia de monto ni de renglones (una ficha OXXO ya emitida sigue valiendo) y nada se cobra solo. Un solo hijo por
  aceptación aunque haya doble clic o dos pestañas (candado por pedido y oferta, y la clave buscada en la base dentro del
  candado; la segunda petición espera y lleva al mismo hijo). Nunca cuesta $0 (se completaría sin pagar). «No, gracias»
  la quita. Si el padre se cancela, falla o se reembolsa, el hijo pendiente de pago se cancela (uno con su ficha emitida
  recibe una nota para revisarlo); un hijo que una petición cortada dejó a medias ($0, sin renglón) se borra y se crea
  completo. El renglón de la oferta va **sin complementos** (lo que el navegador mande no se cobra ni se regala). Sólo
  se ofrecen productos simples o variaciones de un producto variable (nada de suscripciones); el carrito recurrente de
  Suscripciones no se toca. El precio parte de `get_price()` con sus filtros, como el del carrito. Informe por oferta: aceptadas, pagadas (en proceso o completadas), pendientes, ingreso y «no, gracias».
  El cambio en un clic desde el plugin de embudos trae sus ofertas en el carrito (`order-bump-settings` de sus pasos)
  **apagadas** y, como desactivarlo apaga también sus embudos, el dueño debe aceptarlo antes.
- **Pago en una página** (`modules/onepage/`): `[digitalisimo_pago_una_pagina]`, el widget «Pago en una página» de
  Elements (productos y categorías elegidos por su nombre) y el shortcode del original `[woocommerce_one_page_checkout]`
  como alias, con sus atributos (`product_ids`, `category_ids` y `template`: la de un producto pasa a «ficha», las demás a
  «lista»), y la meta `_wcopc` de páginas y productos. Arriba los productos con sus piezas; abajo el formulario de pago de
  la tienda (una vez por página), así que sirve con todas sus formas de pago. La página cuenta como de pago por sus datos
  (shortcode, `_wcopc` o el widget), no por la pila de llamadas; el carrito sólo acepta los productos de la página (lista
  firmada), hasta 999 piezas, y nunca más de una de un producto que se vende de uno en uno. La página no se guarda en
  la caché de páginas.
- **Campañas de cupones** (`modules/campaigns/`): la taxonomía `coupon_campaign` sobre los cupones (Marketing → Campañas de
  cupones y la caja de cada cupón) y, como el original al pagarse un pedido, `_coupons_processed`, la campaña en el pedido
  y los totales del cupón. Lo nuevo: fechas de inicio y fin (días incluidos, en la zona horaria del sitio) y un límite de
  pedidos para todos sus cupones juntos, en metas propias del término. La cuenta es a prueba de carreras: cada pedido toma
  su uso con un UPDATE condicionado al crearse (pago clásico y de bloques), antes de pagar; el que llega tarde al último
  recibe «ya se agotó» y no puede pagar (en el pago clásico su pedido no se crea; en el de bloques su borrador queda sin
  pagar). Reintentar no cuenta dos veces; cancelar, fallar, ir a la papelera o borrarse lo devuelve (también sin las
  tablas propias de pedidos). Un pendiente o en espera con más de 72 horas sin pagarse (configurable; una ficha de Mercado Pago, hasta que
  vence) suelta su uso; si después se paga, lo vuelve a tomar aunque pase el límite y queda anotado. Como los usos de cupones de la tienda, un pedido pendiente o en espera (OXXO) cuenta mientras no
  se cancele. Informe por campaña (cupones, usos, pedidos pagados y pendientes, ingreso con cada pedido una vez y
  descuento, más las ofertas de la campaña) y el alias `[coupon_info]`.
- **MCP** (Elements): `digitalisimo-store/offers` (list, get, create, update, delete, restore, stats, simulate) y
  `digitalisimo-store/campaigns` (list, get, create, update, delete con `confirm`, assign por código, stats), cada una sólo
  con su módulo encendido, con `manage_woocommerce` (sus informes, también con `view_woocommerce_reports`), simulación y la
  bitácora sin valores (ni montos, ni descuentos, ni nombres, ni fechas, ni códigos de cupón).
- **Widgets de Elements** (`digitalisimo-elements/modules/digitalisimo-store/widgets/`): «Pago en una página», «Oferta en
  el carrito» y «Oferta tras la compra», registrados con Tienda activo; con su módulo apagado no dibujan nada en la tienda
  y en el editor dicen cómo encenderlo.
- Pendiente para después: el pago de bloques dentro del widget de pago en una página (hoy usa el formulario clásico, que
  sirve con todas las formas de pago), las plantillas `pricing-table` del original con su diseño propio y el conteo de
  veces que se mostró cada oferta (para la tasa de aceptación; hoy se cuentan aceptadas, pagadas y rechazadas).

Fuentes leídas (sin ejecutar nada):

- Las trece extensiones, cada ZIP descomprimido en su carpeta propia y vacía, `/var/tmp/digi-wt/tienda-ref/<nombre>/`.
  Para el reparto por paquetes también Skydropx 2.1.5 (`reference/plugins/woocommerce/skydropx.2.1.5.zip`), y para
  ofertas y embudos WPFunnels 3.13.9, WPFunnels Pro 2.10.4, WPFunnels Pro Global Funnel 1.3.0 y WPFunnels Pro LMS
  Funnel 1.3.0. `reference/` está en `.gitignore`: nada de eso entra al repositorio.
- Lo nuestro: `docs/fusion/mercado-woo-cobro.md`, `mercado-woo-catalogo.md` y `mercado-embudos-marketplace.md`; la
  sección «Brecha frente al mercado» del roadmap (rama `elements/pendientes-menores`, commit `618b0b5f`); el diseño
  hermano `docs/SUSCRIPCIONES.md` (rama `subscriptions/diseno`), que es el modelo de este documento; el MCP de la
  tienda (`digitalisimo-elements/modules/digitalisimo-woo/mcp/`, `docs/ELEMENTS_MCP_WOO.md`), el de Hosting
  (`digitalisimo-elements/modules/digitalisimo-hosting/mcp/`), el Asistente (`docs/ASSISTANT.md`) y la investigación de
  Mercado Pago de Hosting (`/var/tmp/digi-wt/hosting-suscripciones-reports/INVESTIGACION.md`).

## 0. En pocas líneas

- **Un solo plugin público con módulos encendibles por separado**, todos apagados de fábrica. Las trece extensiones y
  los cuatro plugins de embudos se reparten en doce módulos. Donde dos extensiones hacen casi lo mismo, se vuelven un
  módulo: reservas y hospedaje;
  anticipos y preventas; códigos por pedido y boletos (los boletos van encima de los códigos); reglas de pago y envío y
  paquetes de envío (un solo motor de condiciones); las ofertas, las campañas, el pago en una página y los embudos.
- **Licencias.** Doce de las trece declaran GPL v3 en la cabecera. Los cuatro de embudos declaran GPL-2.0+, que por el
  «o posterior» se puede distribuir bajo la GPL v3. Advanced Shipping Packages **no declara licencia** en
  el plugin: sólo dice `GPL-2.0-or-later` en su `package.json`. Por eso se reescribe sin copiar su código. Sus 6 000
  líneas son sencillas, y el motor de reglas ya cubre casi todo. Las bibliotecas incluidas son MIT, BSD, Apache-2.0 o
  LGPL-3.0, salvo el SDK de PayPal, que tiene licencia propia y no se toma.
- **Sin rastro visible.** Sale la telemetría (7 archivos), las actualizaciones y traducciones de woocommerce.com
  (9 archivos), unos 170 enlaces a woocommerce.com y docs.woocommerce.com, unas 115 cadenas visibles que dicen
  «WooCommerce» y el intermediario `api.woocommerce.com/integrations` del calendario de Google. De los embudos salen
  su telemetría (PostHog y Appsero), su servidor de licencias, su biblioteca de plantillas y su asistente de IA
  externos. Unos **800 KB de JavaScript compilado sin su fuente** en las extensiones de WooCommerce, y **más de 14 MB**
  en los embudos (el lienzo, el constructor de correos y la automatización, en React compilado), no se distribuyen. Lo
  que se usa se reescribe legible. Lo más grande es el formulario de reserva (250 KB) y el editor de embudos.
- **Compatibilidad: los datos iguales, los nombres propios.** Se conservan los formatos de datos: tipos de entrada,
  metas, tablas, estados de pedido, tipos de línea de pedido, IDs de correos y nombres de las tareas programadas. Así un
  sitio que hoy usa una extensión pasa al nuestro sin migrar nada, y puede volver. A diferencia de Suscripciones, las
  clases y funciones PHP **sí se renombran**: aquí ninguna pasarela usada en México depende de ellas. Por eso cada
  módulo puede convivir con el original de otro módulo. El módulo cuyo original está activo se queda dormido y ofrece el
  cambio en un clic.
- **Mercado Pago, OXXO y SPEI.** La API pública de Mercado Pago **no permite cobrar una tarjeta guardada sin el cliente
  presente**: pide otra vez el CVV, salvo con su permiso comercial de «Pagos automáticos». Por eso las tres funciones que
  en los originales dependen de una tarjeta guardada se diseñan con enlace de pago, que sirve con cualquier método:
  - la preventa cobrada al liberar;
  - la oferta de un clic tras la compra;
  - el saldo del anticipo.

  El plan de pagos automático se hace con la preaprobación de Mercado Pago a través de DIGITALÍSIMO Suscripciones, que no
  pide permiso.
- **Primero lo de más valor en México.** La fase 1 trae las reglas de pago y envío (por monto, zona, estado y código
  postal). Es publicable sola. Los embudos completos van al final, porque son lo más grande y lo que menos clientes
  mexicanos piden hoy. Reservas, boletos y vendedores pasan a sus propios plugins de nicho (ver el reparto final).
- **Plan en once fases (0 a 10)**: unos 86 a 111 días de trabajo, contando las revisiones. Lo primero útil se publica
  al cerrar la fase 1, en el catálogo público.

## 1. Licencias, marca y limpieza

### 1.1 Qué es cada extensión legalmente

Datos leídos de la cabecera del archivo principal y de los archivos de licencia de cada ZIP. Las líneas PHP propias se
contaron con `wc -l`, sin `vendor/`, `lib/packages/` ni el SDK de PayPal.

| Extensión | Versión | Licencia declarada | Aviso de copyright | PHP propio | Bibliotecas incluidas | Veredicto |
| --- | --- | --- | --- | ---: | --- | --- |
| Bookings | 3.17.0 | GPL v3 (cabecera) | `© 2026 WooCommerce` | 63 151 | `lib/packages/` (7,6 MB): Google API Client y Auth (Apache-2.0); Guzzle, PSR, Monolog, phpseclib, paragonie, ralouphie, symfony-polyfill y php-rrule (MIT); firebase/php-jwt (BSD-3) | GPL v3. De `lib/` sólo se podría quedar php-rrule (MIT, con su `LICENSE`). Lo demás sale con Google Calendar. |
| Accommodation Bookings | 1.3.4 | GPL v3 | `© 2023 WooCommerce` | 3 168 | ninguna | GPL v3, con fuente JS en `src/` |
| Box Office | 1.9.0 | GPL v3 | `© 2023 WooCommerce` | 13 066 | ninguna | GPL v3 |
| Order Barcodes | 2.1.3 | GPLv3 | (autor WooCommerce) | 2 483 | `tecnickcom/tc-lib-barcode` y `tc-lib-color` (1,6 MB, **LGPL-3.0-or-later**, © 2001-2023 Nicola Asuni); `assets/js/onscan.js` **sin aviso de licencia** en el archivo | GPL v3. tc-lib puede quedarse sin modificar, con su `LICENSE` (la LGPL v3 es compatible). `onscan.js` se reescribe. |
| Product Vendors | 2.6.3 | GPL v3 | (autor WooCommerce) | 27 756 | SDK REST de PayPal en `includes/gateways/paypal-php-sdk/` (**licencia propia de PayPal, Inc.**, no GPL) | GPL v3. El SDK de PayPal **no se toma**. |
| One Page Checkout | 2.9.8 | GPL v3 o posterior (texto en el comentario del archivo principal; sin línea `License:`) | (autor Automattic) | 4 116 | iFrame Resizer 2.8.5 minificado (MIT, © 2015 David J. Bradshaw) | GPL v3. iFrame Resizer sale. |
| Product Add-Ons | 8.5.2 | GPL v3 | `© 2025 WooCommerce` | 20 071 | `assets/js/lib/pao-validation.js` (propio) | GPL v3 |
| Gift Cards | 2.11.1 | GPL v3 | (autor WooCommerce) | 39 897 | select2 (MIT) | GPL v3. select2 sale: se usa el selectWoo que ya trae WooCommerce. |
| Deposits | 2.4.8 | GPL v3 | `© 2023 WooCommerce` | 8 793 | ninguna | GPL v3 |
| Pre-Orders | 2.3.8 | GPL v3 | `© 2023 WooCommerce` | 12 030 | jQuery Countdown y jQuery UI Timepicker, minificados y sin su aviso | GPL v3. Las dos bibliotecas salen: hay contador en Elements y `datetime-local`. |
| Conditional Shipping and Payments | 3.3.2 | GPL v3 | (autor WooCommerce) | 24 467 | SelectSW 1.2.3 (`SELECTSW-LICENSE.txt`: GPL-3.0-or-later, de SomewhereWarm) | GPL v3. SelectSW sale y se usa selectWoo. |
| Coupon Campaigns | 1.2.43 | GPL v3 | (autor WooCommerce) | 2 665 | `vendor/woocommerce/grow` (comprobador de compatibilidad de Woo) y el cargador de Composer (MIT) | GPL v3. `vendor/` sale entero. |
| Advanced Shipping Packages | 1.2.4 | **ninguna en el plugin**; `package.json`: `GPL-2.0-or-later` | «Copyright © 2017 Jeroen Sormani» (en `libraries/wp-conditions`) | 6 082 | `libraries/wp-conditions` (GPL-2.0-or-later en su `package.json`) | **Se reescribe sin copiar código**, sólo con la idea (ver 2.1). Leer sus datos para importarlos no copia su código. |

En total son **unas 228 000 líneas PHP**. Ningún ZIP trae el texto de la GPL ni un mecanismo propio de licencia. La
línea `Woo: <id>:<hash>` de las cabeceras sólo la lee el actualizador de woocommerce.com, que vive dentro de WooCommerce.

Los cuatro plugins de embudos (autor «WPFunnels Team», de CODEREX/RexTheme):

| Plugin | Versión | Licencia declarada | PHP propio | Bibliotecas y servicios incluidos | Veredicto |
| --- | --- | --- | ---: | --- | --- |
| WPFunnels | 3.13.9 | GPL-2.0+ (cabecera y `LICENSE.txt` GPLv2 completa) | 133 202 | `vendor/`: Appsero (telemetría y licencias), PostHog (telemetría), Guzzle, Intervention, League, Spatie, Symfony, deliciousbrains (procesos de fondo), cweagans (parches) y otros | GPL-2.0+ se puede distribuir bajo GPL v3. Appsero, PostHog y los servicios de getwpfunnels.com salen. |
| WPFunnels Pro | 2.10.4 | GPL-2.0+ en la cabecera; trae además un `LICENSE` **MIT** (© 2021 CODEREX) y `LICENSE.txt` GPLv2 | 83 508 | `vendor/`: SDK de Mailchimp y de Sendinblue, Guzzle, Symfony y otros; valida su licencia contra `license.getwpfunnels.com/api/v1/licence` | Las dos licencias permiten derivar bajo GPL v3 (MIT es compatible). El servidor de licencias sale. Se conservan los avisos de CODEREX. |
| Global Funnel | 1.3.0 | GPL-2.0+ | 10 149 | Composer | Igual: el embudo global se porta. |
| LMS Funnel | 1.3.0 | GPL-2.0+ | 19 170 | Composer | Igual. Integra LearnDash y Creator LMS. |

De los embudos se porta el **modelo** (tipos `wpfunnels` y `wpfunnel_steps`, pasos, reglas de paso, oferta en el carrito
como línea del mismo pedido, oferta tras la compra como pedido hijo enlazado y analítica en `wpfnl_analytics` y
`wpfnl_analytics_meta`). Su JS no se puede portar: todo es React compilado sin fuente (ver 1.3).

### 1.2 Qué nos obliga la GPL v3 y qué hacemos

Es la misma tabla de `docs/SUSCRIPCIONES.md` §1.2, aplicada a dieciséis orígenes de código (doce extensiones de WooCommerce y cuatro de embudos) en vez de uno:

| Obligación | Qué hace el plugin |
| --- | --- |
| Distribuir la obra derivada bajo la GPL v3 (§5c) | Cabecera `License: GPL-3.0` y `License URI`. Lo propio (motor de reglas mexicano, ofertas) entra con la misma licencia. |
| Entregar el texto de la licencia (§4) | `COPYING` con la GPL v3 completa y `license.txt`, como Elements. Para tc-lib-barcode, su `LICENSE` LGPL v3 en su carpeta `vendor/`. Para php-rrule, si se queda, su `LICENSE` MIT. |
| Conservar los avisos (§4) | `NOTICES.md` en la raíz con una fila por origen **con código incluido** (revisión crítica del 2026-12-01: los orígenes sin código todavía no se listan, para no anticipar de dónde saldrá cada módulo). «Basado en WooCommerce Bookings 3.17.0, © 2026 WooCommerce, GPL v3», y así las doce. Los `@copyright`, `@author` y avisos de cabecera de cada archivo que se queda **no se borran**. El `@package` puede cambiar, pero el autor se queda. Las bibliotecas MIT, BSD y LGPL conservan su aviso por dentro. |
| Avisos de modificación con fecha (§5a) | `DIGITALISIMO_CHANGES.md` con la versión base de cada origen, qué se quitó, qué se cambió y desde cuándo. Cada archivo modificado lleva `Modificado por DIGITALÍSIMO, AAAA-MM-DD` en su docblock. |
| Fuente correspondiente de lo compilado (§6) | Ningún JS compilado sin su fuente entra al paquete (ver 1.3). Lo que haga falta se reescribe en JS legible con `wp.element` y los globales de WooCommerce (`wc.blocksCheckout`, `wc.wcSettings`), sin compilación, como el Asistente de IA Tools. |
| Sin restricciones añadidas (§7, §10) | Sin claves de licencia, sin activación y sin bloqueo por dominio. |
| La GPL no da derechos de marca (§7e) | Ni nombres de producto («WooCommerce Bookings», «Box Office»…), ni logotipos, ni capturas, ni las imágenes de plantillas de producto de `dist/images/`. «WooCommerce» sólo donde es nominativo e inevitable: `Requires Plugins: woocommerce` y «Requiere WooCommerce». |

Hay que agregar a `docs/third-party-licenses.md` una fila por origen con «derivado GPL v3 · mantener `COPYING`,
`license.txt`, `NOTICES.md` y `DIGITALISIMO_CHANGES.md`», y otra para tc-lib-barcode (LGPL-3.0-or-later, sin modificar).

### 1.3 JavaScript compilado sin fuente (se reescribe)

Medido por archivo: minificado o con el cargador de webpack, y sin `src/`, `package.json` ni TypeScript en el ZIP.

| Extensión | Compilado sin fuente | Qué se hace |
| --- | --- | --- |
| Bookings | 24 archivos, unos 433 KB: `dist/frontend.js` (250 KB: el calendario y los horarios del formulario de reserva), `dist/admin.js` (44 KB), `admin-time-picker.js` (22 KB), `admin-calendar-gutenberg.js` (17 KB), `admin-store-availability.js` (15 KB), `admin-edit-booking.js` (13 KB), `admin-calendar.js` y `admin-reschedule-booking.js` (10 KB cada uno) y otros | **Se reescribe**: formulario de reserva propio (calendario, horarios y costo por AJAX, más o menos 1 500 a 2 500 líneas legibles), calendario del escritorio dibujado en el servidor y edición de reserva. Los bloques de `block-types/` sí traen fuente TypeScript, pero son para temas de bloques y no se usan (ver 2.1). |
| Box Office | 13 archivos, unos 55 KB en `build/` (`multiple-tickets.js`, `ticket-form.js`, `admin-product.js`, `frontend.js` y seis bloques de administración) | Se reescribe. Los bloques se sustituyen por widgets de Elements y shortcodes. |
| Gift Cards | 10 archivos, unos 135 KB: `assets/dist/admin/analytics.js` (64 KB, React de WooCommerce Analytics) y los bloques interiores del resumen del carrito y del pago (unos 40 KB) | El informe se rehace pequeño en PHP. El total de tarjetas en el carrito y el pago de bloques, en JS legible. |
| Pre-Orders | Unos 83 KB en `build/`: admin, integración con el pago de bloques, pasarela «pagar después» y dos bibliotecas jQuery minificadas | Se reescriben las tres primeras. Las bibliotecas salen. |
| Product Vendors | 5 archivos, unos 31 KB en `build/` | Se reescriben en la fase 10. |
| Deposits | 4 archivos, unos 11 KB (`build/admin.js`, `frontend.js`, `blocks.js` y `payment-plans.js`, de wp-scripts) | Se reescriben. |
| Conditional Shipping and Payments | `assets/dist/frontend/blocks.js` (9 KB) | Se reescribe. `assets/js/admin/meta-boxes.js` (28 KB) es legible y se adapta. |
| One Page Checkout | iFrame Resizer (15 KB minificado) | Sale. |
| Accommodation Bookings, Product Add-Ons, Order Barcodes, Coupon Campaigns, Advanced Shipping Packages | Sin compilados relevantes. Product Add-Ons trae `addons.js` (47 KB) y `admin.js` (51 KB) legibles, que son su propia fuente; su `admin.min.js` sale | Se adaptan. |

| WPFunnels y Pro | Todo el escritorio es React compilado sin fuente: `admin/assets/dist/js/automation-canvas.min.js` (4,3 MB), `email-builder/main.min.js` (3,4 MB), los *chunks* del lienzo de embudos (`route-funnel-canvas`, 760 KB), del editor de automatizaciones (1,5 MB), de componentes de WordPress (2,9 MB), `wpfnl-react-admin.min.js` (370 KB), el PDF de analítica (350 KB) y `order-bump.min.js`. Más de 14 MB. | Se reescribe todo, mucho más pequeño (ver 2.1 y D14): editor de pasos con ramas, informes en PHP y correos sobre las plantillas de WooCommerce. |

En total son **unos 800 KB de JS compilado** en las extensiones de WooCommerce, más los de los embudos, que no se
distribuyen. De lo que se use, se reescribe más o menos la mitad:
el formulario de reserva, la edición de reservas, los boletos, el pago de bloques de tarjetas, anticipos y preventas, y
las reglas en el pago de bloques.

### 1.4 Limpieza obligatoria «sin rastro visible»

| Qué se quita | Dónde está |
| --- | --- |
| Telemetría | `woocommerce-bookings/includes/class-wc-bookings-tracker.php` (1 058 líneas) y `includes/admin/tracks/`; `woocommerce-gift-cards/includes/class-wc-gc-tracks.php` y `class-wc-gc-tracker.php`; `woocommerce-product-addons/includes/class-wc-product-addons-tracks.php` y `-tracker.php` (con `WC_Tracks` y `WC_Site_Tracking`); `woocommerce-conditional-shipping-and-payments/includes/class-wc-csp-tracker.php` (que además lee `wp_postmeta` con SQL directo). |
| Actualizaciones, traducciones y ayudante de woocommerce.com | La cabecera `Woo:` de las doce que la tienen; el filtro de traducciones automáticas en los archivos principales de Bookings, CSP, Gift Cards, Deposits, Pre-Orders, Add-Ons y Vendors; el actualizador heredado `woothemes_queue_update` de One Page Checkout (`woo-includes/woo-functions.php:22-23`, llamado en la línea 59); `vendor/woocommerce/grow` de Coupon Campaigns. |
| Intermediario externo | `WC_BOOKINGS_CONNECT_WOOCOMMERCE_URL` = `https://api.woocommerce.com/integrations` (`woocommerce-bookings.php:69`): la conexión con Google Calendar pasa por un servidor de Woo. Sale con Google Calendar (ver D9). |
| Notas en la bandeja de WooCommerce | `woocommerce-bookings/includes/admin/class-wc-bookings-inbox-notices.php`. |
| Enlaces | 91 a `woocommerce.com/document`, 23 a `/products`, 14 a la portada, 13 a `docs.woocommerce.com`, 9 a `/my-account` y otros sueltos (`woo.com`, `developer.woocommerce.com`, la política de soporte). Más o menos 170 en total: salen o pasan a nuestra ayuda. |
| Marca en textos | Unas 115 cadenas traducibles con «WooCommerce» (Bookings 29, Gift Cards 25, Vendors 12, Box Office 11, Coupon Campaigns 11, CSP 9, Add-Ons 9 y el resto de a una o tres). Pasan a «Tienda» o a «DIGITALÍSIMO Tienda». |
| Dominios de texto | Trece dominios (`woocommerce-bookings`, `wc_coupon_campaigns`…) pasan a uno: `digitalisimo-store`. Ninguno trae español. Se traduce a es_MX a mano, sin servicios de pago. |
| Espacios de nombres y prefijos | `Automattic\WooCommerce\Bookings\*` (incluido `Vendor\RRule`), y las clases `WC_Booking*`, `WC_Box_Office*`, `WC_GC_*`, `WC_CSP_*`, `WC_Deposits*`, `WC_Pre_Orders*`, `WC_Product_Addons*` y `WCPV_*`, pasan a `Digitalisimo\Store\<Módulo>\*`. Las funciones globales pasan a `digitalisimo_store_*`. Lo que no se renombra son los datos (ver 3.1). |
| Imágenes | Capturas, logotipos y plantillas de producto de Bookings (`dist/images/`), iconos con marca. |
| Embudos: telemetría, licencias y servicios | `includes/core/Tracking/class-wpfnl-telemetry.php` y `class-wpfnl-activity-trail.php`, `vendor/appsero` y `vendor/posthog` (19 archivos de rastreo en el libre y 13 en Pro); el servidor de licencias (`license.getwpfunnels.com`, también en Global y LMS); la biblioteca de plantillas remota (`getwpfunnels.com`, `oxygentemplates.getwpfunnels.com`); la cuenta (`useraccount.getwpfunnels.com`); el asistente de IA propio (`includes/core/ai`, tablas `wpfnl_ai_conversations` y `wpfnl_ai_messages`) y su servidor MCP (`includes/core/mcp`). Unos 90 enlaces a getwpfunnels.com y 22 a rextheme.com. Las plantillas pasan a las del kit de ventas de Elements, la IA al Asistente de IA Tools y el MCP al de Elements. |

La regla se comprueba con una prueba estática nueva, `tests/store-vendor-static.mjs`, en el estilo de
`tests/elements-vendor-static.mjs`. Falla si el paquete:

- nombra woocommerce.com, woo.com, `api.woocommerce.com`, `WC_Tracks`, `WC_Site_Tracking`, `WC_Helper`,
  `woocommerce_tracker_data`, `woothemes_queue_update` o `Woo:`;
- tiene «WooCommerce» en una cadena traducible, salvo «Requiere WooCommerce»;
- usa los espacios `Automattic\WooCommerce\Bookings` o `Automattic\WooCommerce_*`;
- nombra getwpfunnels.com, rextheme.com, Appsero, PostHog o «WPFunnels» en algo visible;
- lleva un `.min.js` sin su fuente, o un archivo con `__webpack_require__`.

Los dominios se agregan además a `tests/playground/brand-audit/vendors.json`.

## 2. Mapa de las extensiones

### 2.1 Qué hace cada una y qué pasa con ella

| Extensión | Qué hace | Se queda | Se recorta | Se reescribe |
| --- | --- | --- | --- | --- |
| **Conditional Shipping and Payments** (24 467 líneas) | Reglas que ocultan pasarelas, métodos de envío y destinos según 39 condiciones: subtotal, total, cantidad, categoría, etiqueta, marca, clase de envío, código postal y estado de facturación y de envío, peso por paquete, rol, cliente, cupón, moneda, fecha y hora, existencias, en oferta, tarjeta de regalo y otras. Trae depurador y extensión de la Store API (`includes/api/class-wc-csp-store-api.php`). | El motor de condiciones, las tres restricciones, el depurador y la extensión de la Store API (PHP). Unas 12 000 líneas, adaptadas. | Las compatibilidades con plugins de SomewhereWarm, Memberships y suscripciones de otros (`includes/compatibility/`), el rastreador y SelectSW. | El JS de bloques (9 KB). La pantalla de reglas, con `digitalisimo-ui/`. |
| **Advanced Shipping Packages** (6 082) | Divide el carrito en paquetes según reglas (`woocommerce_cart_shipping_packages`), cada uno con su método y su costo. Guarda las reglas en el tipo `shipping_package`. | Nada de código (ver 1.1). | — | **Todo**, como acción «dividir en paquetes» del motor de reglas. Se estiman unas 800 líneas propias, más un importador que lee sus `shipping_package`. |
| **Product Add-Ons** (20 071) | Campos extra con costo en la ficha: casilla, lista, opción única, texto, número, archivo y fecha. Precio fijo, por porcentaje o por cantidad. Grupos globales (tipo `global_product_addon`), edición en pedidos ya hechos, total en vivo y extensión de la Store API. | Casi todo: tipos de campo, precios, grupos globales, carrito, pedido, edición en pedido, Store API y `addons.js` legible. Unas 16 000 líneas. | Telemetría, las rutas REST `wc-product-add-ons/v1` y `v2` (pasan a nuestra ruta y al MCP) y `admin.min.js`. | Los estilos, con `digitalisimo-ui/` en el escritorio. |
| **Order Barcodes** (2 483 + tc-lib) | Un código de barras o QR único por pedido (`_barcode_text`), en el detalle, los correos y Mi cuenta. Página de escaneo para consultar, completar o registrar entrada y salida. | La lógica y tc-lib-barcode sin modificar (se pueden recortar a QR y Code 128 los tipos que no se usan, con su `LICENSE`). | — | `onscan.js`, unas 100 líneas que detectan un lector que escribe como teclado. |
| **Box Office** (13 066) | Cada producto es un tipo de boleto, con un boleto por asistente (tipo `event_ticket`), campos propios, código, «Mis boletos» imprimible, contenido privado, correos por boleto y escaneo. Para el código depende de Order Barcodes (`function_exists( 'WC_Order_Barcodes' )`). | Tipo de entrada, campos, alta por pedido, correos, privacidad y exportación. Unas 9 000 líneas. | Los seis bloques de Gutenberg y su JS compilado. | El JS (55 KB) y el escaneo, que pasa al módulo Códigos. |
| **Bookings** (63 151 + `lib/` 7,6 MB) | Reservas por día, hora o noche: duración mínima y máxima, márgenes, recursos y personas con multiplicadores, reglas de disponibilidad, apartado en el carrito (60 minutos), confirmación manual con su «pasarela», recordatorios, correos, calendario, ICS y Google Calendar. Integra Add-Ons y Deposits (`includes/integrations/`). | El modelo (`wc_booking`, 8 estados, metas `_booking_*` y `_wc_booking_*`, tablas `wc_booking_relationships`, `wc_bookings_availability` y `wc_bookings_availabilitymeta`), el gestor de reglas, el cálculo de costo, el carrito, el pago y el pedido, la pasarela de confirmación, los correos, el ICS, los recursos, las personas, los recordatorios, la extensión de la Store API (PHP) y la REST v1. Unas 30 000 líneas. | Google Calendar (3 277 líneas más la mayor parte de `lib/`), telemetría (unas 1 100), bandeja de notas, WooCommerce Analytics, miembros del equipo y cotizaciones de la v2, CLI, plantillas de producto con imágenes y los bloques de `block-types/`. | `dist/frontend.js` (250 KB) y los JS del escritorio (ver 1.3). |
| **Accommodation Bookings** (3 168) | Producto `accommodation-booking` sobre Bookings: tarifa por noche o por fecha, entrada y salida, mínimo y máximo de noches. | Todo, como **modo hospedaje** del módulo Reservas. | — | Su `src/js/` se adapta al formulario propio. |
| **Deposits** (8 793) | Anticipo por porcentaje o monto fijo por producto. Planes de pago (tablas `wc_deposits_payment_plans` y `_schedule`) y estados `wc-partial-payment` y `wc-scheduled-payment`. Cada cuota es un pedido nuevo, creado por un cron horario (`woocommerce_invoice_scheduled_orders`), que se paga con enlace. Trae recordatorios y una integración con personas de Bookings. **No usa tarjeta guardada.** | Todo el modelo y el flujo. Unas 7 500 líneas. | — | El JS de wp-scripts (11 KB). |
| **Pre-Orders** (12 030) | Fecha de disponibilidad, estado `wc-pre-ordered`, cobro al pedir o al liberar, cuota por preventa, liberación manual, por fecha o en lote, 14 correos y una pasarela «pagar después». El cobro al liberar con tarjeta lo hace la pasarela que declare `pre-orders` (gancho `wc_pre_orders_process_pre_order_completion_payment_{pasarela}`). Tiene una marca idempotente: `_wc_pre_orders_release_payment_charged`. | El modelo, la liberación, los correos, «pagar después», la marca idempotente y el gancho por pasarela (cuesta poco dejarlo). Unas 9 500 líneas. | jQuery Countdown y Timepicker. | El JS (admin, bloques y pasarela). |
| **Gift Cards** (39 897) | Tarjeta con código y saldo en tablas propias (`woocommerce_gc_cards`, `_cardsmeta` y `_activity`), entrega programada con mensaje, canje en el pago como línea de pedido propia (`gift_card`), saldo en la cuenta, reembolso a la tarjeta, vencimiento con recordatorio, importación y exportación, y extensión de la Store API. | El modelo, la emisión, el canje, el saldo, los reembolsos, la actividad, el CSV y la Store API (PHP). Unas 30 000 líneas. | Telemetría, el informe de WooCommerce Analytics y select2. | El informe (PHP, pequeño) y los bloques del resumen. |
| **Coupon Campaigns** (2 665) | Taxonomía `coupon_campaign` sobre `shop_coupon`. Informe de pedidos, ingreso y descuento por campaña, y shortcode `coupon_info`. | Todo. | `vendor/`. | La pantalla del informe, con `digitalisimo-ui/`. |
| **One Page Checkout** (4 116) | Shortcode `woocommerce_one_page_checkout` y la meta `_wcopc`: elegir, añadir y pagar en la misma página. Detecta el pago con un *backtrace* (frágil) y declara `cart_checkout_blocks` en **false**. | Las ideas, el shortcode como alias (para no romper páginas) y la lectura de `_wcopc`. | Lo demás. | Todo, como widget de Elements «Pago en una página», que une la lista de productos con el widget de pago que ya existe. Unas 600 líneas. |
| **Product Vendors** (27 756 + SDK PayPal) | Vendedores como taxonomía `wcpv_product_vendors`, roles `wc_product_vendors_*`, comisiones (tabla `wcpv_commissions`), envío por producto, panel del vendedor y pagos por PayPal Payouts con webhook. | Taxonomía, roles, alta y aprobación de vendedores, comisiones por vendedor, producto o variación, envío por producto, panel y reportes. Unas 20 000 líneas. | PayPal Payouts, su SDK y su webhook. | El JS (31 KB) y los pagos a vendedores (ver 4.2). |

Y los cuatro de embudos:

| Plugin | Qué hace | Se queda | Se recorta | Se reescribe |
| --- | --- | --- | --- | --- |
| **WPFunnels** (133 202) | Embudos como secuencia de pasos (landing, pago, gracias y captación) unidos en un lienzo, oferta en el carrito (línea del mismo pedido marcada con `wpfnl_order_bump`), descuento por tiempo, plantillas remotas, analítica por paso, automatizaciones con un lienzo propio, constructor de correos, asistente de IA e integración con constructores de página. | El modelo de embudo y paso (`wpfunnels`, `wpfunnel_steps` y metas `_wpfnl_*`), la oferta en el carrito, el pago propio del embudo (productos y cupón por paso, `_wpfnl_checkout_products` y `_wpfnl_checkout_coupon`), la página de gracias con sus bloques de pedido, el descuento por tiempo y la analítica (`wpfnl_analytics`). | Telemetría, licencias, plantillas remotas, IA y MCP propios, el constructor de correos (los correos van sobre WooCommerce) y las integraciones con constructores que no son Elements. | Todo el escritorio (React compilado): editor de embudo, informes y automatizaciones. |
| **WPFunnels Pro** (83 508) | Oferta tras la compra y oferta menor si se rechaza, cobradas con un clic sobre la tarjeta guardada (`off_session` en Stripe y otras pasarelas internacionales, sin Mercado Pago, OXXO ni SPEI), pedido hijo con `parent` y metas `_wpfunnels_offer_*` (u «oferta en el pedido principal»), rutas condicionales (si acepta, si rechaza, por total o envío), pruebas A/B de pasos (`_wpfnl_ab_testing_*`), motor de automatización con disparadores (`_wpfnl_automation_*`), webhooks por evento e integraciones con Mailchimp, Sendinblue, Zoho, MailerLite y otros. | Oferta tras la compra y oferta menor con pedido hijo, rutas condicionales, A/B, webhooks y el motor de disparadores y acciones. | Los cobros con tarjeta guardada de pasarelas que no usamos, las integraciones de correo con SDK (se usan las acciones que ya tienen los formularios de Elements, siete servicios), el cifrado de credenciales de complementos y la licencia. | El escritorio y el cobro de la oferta (ver 4.2). |
| **Global Funnel** (10 149) | Un embudo que se aplica a cualquier compra que cumpla condiciones (producto, categoría, total), sin que el producto tenga su propio embudo. | Todo, como «embudo global» del mismo módulo. | Licencia. | Su pantalla. |
| **LMS Funnel** (19 170) | Embudos para vender cursos de LearnDash y Creator LMS: inscripción al pagar y pasos de curso. | La inscripción al pagar como **acción** del motor (con LearnDash y Creator LMS si están activos), y Tutor LMS y LifterLMS como acciones nuevas. | Licencia. | — |

### 2.2 Superposiciones y cómo se unifican

| Se pisan | Qué comparten | Cómo queda |
| --- | --- | --- |
| Bookings y Accommodation | Accommodation no funciona sin Bookings: comprueba incluso su archivo con la errata `woocommmerce-bookings.php`. Es otro tipo de producto sobre el mismo motor. | Un módulo **Reservas** con dos modos: por tiempo (día u hora) y hospedaje (noche, entrada y salida). El tipo `accommodation-booking` se conserva por los datos. |
| Box Office y Order Barcodes | Box Office usa el código de Order Barcodes. Los dos escriben `_barcode_text` y comparten `onscan.js` y la página de escaneo. | Un módulo **Códigos** (código por pedido y por boleto, imagen, escaneo, entrada y salida) y un módulo **Boletos** que requiere Códigos y le suma asistentes, campos, Mis boletos y contenido privado. |
| Deposits y Pre-Orders | Los dos cobran después: el saldo del anticipo y la preventa al liberar. Los dos tienen estados de pedido propios, recordatorios y un pedido o enlace posterior. | Un módulo **Cobro diferido** con un motor común de «pago posterior»: pedido pendiente con enlace, recordatorios, vencimiento, idempotencia y, si hay Suscripciones, plan automático. Anticipo y preventa son dos usos del mismo motor, que se encienden por separado dentro del módulo. |
| CSP y Advanced Shipping Packages | Los dos evalúan condiciones sobre el carrito o el paquete. | Un **motor de condiciones** compartido. El módulo **Reglas** oculta o muestra pagos, envíos y destinos, y el módulo **Paquetes** agrega la acción «dividir». |
| Add-Ons, Bookings y Box Office | Bookings suma el costo de los complementos (`class-wc-bookings-addons.php`). Los boletos pueden llevar extras. | **Complementos** es un servicio que Reservas y Boletos usan si está encendido. Sin él, no aparece la opción. |
| Deposits y Bookings | Anticipo por número de personas (`_wc_deposit_multiple_cost_by_booking_persons`). | Nativo: Cobro diferido conoce las personas de Reservas. |
| Gift Cards y CSP | CSP tiene la condición «paga con tarjeta de regalo» y la opción `wc_gc_gift_cards_as_gateway`. | El módulo **Tarjetas de regalo** registra sus condiciones en el motor. |
| Coupon Campaigns y ofertas de WPFunnels | Medir ingreso por campaña y por oferta. | Un módulo **Ofertas y campañas**: oferta en el carrito, oferta tras la compra, oferta menor y campañas de cupones, con un solo informe por campaña. Cada oferta puede pertenecer a una campaña. |
| Ofertas y embudos | WPFunnels mete la oferta en el carrito y la de tras la compra dentro de un embudo; aquí también deben existir solas, en cualquier tienda sin armar un embudo. | **Ofertas** funciona solo, sobre el pago y la página de gracias normales. **Embudos** (`funnels`) requiere Ofertas y le suma pasos, rutas, A/B, embudo global, automatizaciones y cursos: cada paso de oferta de un embudo es una oferta del módulo Ofertas. |
| Automatizaciones de WPFunnels y acciones de formularios de Elements | Mandar a un servicio de correo o CRM, webhooks. | El motor de automatización de Embudos usa como acciones las de los formularios de Elements y un webhook firmado. No se traen los SDK de Mailchimp ni de Sendinblue. |
| One Page Checkout y el widget de pago de Elements | El pago en la misma vista. | Un widget de Elements dentro de **Ofertas y campañas**, con el shortcode viejo como alias. |
| Product Vendors y Bookings | Vendedores con productos reservables. | Nativo en el módulo Vendedores: un vendedor puede tener productos de Reservas. |

### 2.3 Los módulos

Cada módulo es una carpeta `modules/<id>/` con su archivo de arranque y sus clases. Sólo se carga si está encendido.
Apagado, no engancha nada y sus datos quedan intactos. Si al apagarlo hay datos vivos (reservas futuras, saldos de
tarjetas, anticipos con saldo pendiente o preventas sin liberar), la pantalla dice cuántos son y pide confirmar. El
interruptor está en Digitalisimo → Tienda → Módulos, con tarjetas, dependencias y estado.

| Id | Módulo | Viene de | Depende de | Estado |
| --- | --- | --- | --- | --- |
| `rules` | Reglas de pago y envío (con «dividir en paquetes» después) | Idea de CSP y de ASP, código propio | — | **Hecho** en la fase 1 |
| `subscriptions` | Suscripciones | WooCommerce Subscriptions (sus mismos datos) | — | Hecho (2026-12-01) |
| `addons` | Complementos de producto | Idea de Product Add-Ons, código propio (sus mismos datos) | — | **Hecho** en la fase 2 |
| `codes` | Códigos QR por pedido y escaneo | Idea de Order Barcodes, código propio (sus mismos datos) | — | **Hecho** en la fase 2 |
| `offers` | Ofertas (en el carrito y tras la compra) | Idea de las ofertas de WPFunnels y Pro, código propio (sus mismas marcas de datos) | — | **Hecho** en la fase 3 |
| `onepage` | Pago en una página | Idea de One Page Checkout, código propio (su shortcode como alias y `_wcopc`) | — | **Hecho** en la fase 3 |
| `campaigns` | Campañas de cupones | Idea de Coupon Campaigns, código propio (sus mismos datos) | — | **Hecho** en la fase 3 |
| `deferred` | Anticipos y preventas | Deposits + Pre-Orders | — (usa `subscriptions` si está) | Próximamente |
| `giftcards` | Tarjetas de regalo | Gift Cards | — | Próximamente |
| `funnels` | Embudos (pasos, editor, rutas, A/B, embudo global, automatizaciones, cursos y analítica por paso) | WPFunnels, Pro, Global Funnel y LMS Funnel | `offers` | Próximamente |

Un módulo «próximamente» sale en la pantalla con su tarjeta y no se puede encender. El arranque de cada módulo se carga
al cargar Tienda (no en `plugins_loaded`), así un módulo que se engancha temprano, como Suscripciones, puede hacerlo como
el original; el arranque sólo registra ganchos y no llama a WooCommerce al cargarse.

**Cómo entra Suscripciones.** Su carpeta `digitalisimo-subscriptions/` pasa a `digitalisimo-store/modules/subscriptions/`
con un `module.php` que hace lo que hoy hace su archivo principal (el cargador de clases, la convivencia y el arranque),
sin las copias compartidas que Tienda ya trae (diseño, avisos, candado «mismo sitio» y actualizador). Se marca
`available` en `Modules::definitions()` y su original ya está en `Originals::map()`: WooCommerce Subscriptions
(`woocommerce-subscriptions.php` o la cabecera `Woo: 27147:`) y el plugin aparte `digitalisimo-subscriptions.php`, si
alguien lo instaló a mano; con cualquiera de los dos activo el módulo duerme (sus clases se llaman igual que las del
original y no pueden cargarse juntas). **Hecho el 2026-12-01** (detalle en `docs/SUSCRIPCIONES.md` §1.6): conserva su
dominio de texto `digitalisimo-subscriptions`, su traducción revisada a mano y su prueba estática, y antes del cambio en
un clic el módulo le dice a Tienda lo que lo impide (datos fuera de 9.0 a 9.4.2, PayPal vivo, sitios de la red sin el
módulo) o lo que hay que aceptar (Regalos, All Products, descargas). Los demás lo usan así:

- **Anticipos y planes de pago** (`deferred`): con Suscripciones encendido, un plan de pagos se vuelve una suscripción
  con número fijo de cobros (manuales con enlace, o automáticos con la preaprobación de Mercado Pago); sin él, cada
  cuota es un pedido con enlace.
- **«Registrar pago manual»** de Suscripciones sirve también para el saldo de un anticipo y para lo pagado en el
  mostrador, con la misma clave contra duplicados.
- **Renovaciones de Hosting**: DIGITALÍSIMO Hosting renueva sus servicios con las suscripciones de este módulo (pedido
  de renovación con enlace, o el cobrador automático de la preaprobación de Mercado Pago que vive aquí).
- Los productos `subscription` pueden llevar complementos y estar en preventa.

Servicios comunes en `includes/`:

- el registro de módulos;
- el motor de condiciones;
- el candado (INSERT IGNORE con token y caducidad, el patrón de `Subscription_Lock`);
- las claves de idempotencia;
- las copias de `Digitalisimo_Same_Site`, `Digitalisimo_Notices`, `Digitalisimo_Core` y `digitalisimo-ui/`;
- el actualizador;
- los correos sobre `WC_Email`;
- la bitácora de cada módulo para el MCP.

### 2.4 Plugins de nicho sobre Tienda

DIGITALÍSIMO Reservas (con hospedaje), DIGITALÍSIMO Boletos y DIGITALÍSIMO Vendedores serán plugins aparte que exigen
Tienda (`Requires Plugins: woocommerce, digitalisimo-store`). Lo diseñado aquí para `bookings`, `tickets` y `vendors`
sirve de base para cada uno. Tienda les deja estos ganchos (prueba `tests/store-modules.php`):

- `digitalisimo_store_module_definitions` (filtro): el nicho agrega sus módulos con `name`, `description`, `file` (ruta
  absoluta de su arranque), `depends` (módulos de Tienda o suyos), `live` (cuántos datos vivos tiene, para pedir
  confirmación al apagar) y `switch` (el cambio en un clic desde su original). No puede pisar un módulo propio, su id
  se valida y, si depende de algo que no existe, no se enciende.
- `digitalisimo_store_originals` (filtro): los archivos y los ids `Woo:` de su original, para dormir mientras esté
  activo y para no dejarlo activar con el módulo encendido.
- Sus módulos aparecen en Digitalisimo → Tienda → Módulos y en `digitalisimo-store/modules` del MCP, se encienden por
  sitio igual que los propios y se cargan en `plugins_loaded` (prioridad 5), cuando ya cargaron todos los plugins.
- `digitalisimo_store_loaded` (acción, prioridad 6) avisa que Tienda está lista y pasa `Plugin::API_VERSION` (hoy 1;
  sube sólo si un gancho cambia de forma incompatible). Un nicho que no recibe el aviso no hace nada.
- `digitalisimo_store_admin_tabs` (filtro): la pestaña de cada módulo en la pantalla de Tienda.
- El motor de condiciones (`Digitalisimo\Store\Conditions`) es puro y público: un nicho puede evaluar condiciones con
  el mismo formato que las reglas.

## 3. Compatibilidad y convivencia

### 3.1 Los datos iguales, los nombres propios (recomendado)

En Suscripciones se conservó la API de WCS **por las pasarelas**: el plugin oficial de Mercado Pago, Stripe y PayPal
cobran contra `WC_Subscriptions`. Aquí no pasa eso:

- de las trece, sólo Pre-Orders tiene pasarelas que la llaman: las que declaran `pre-orders`, como Stripe, WooPayments
  y PayPal Payments según lo que se conoce de su código (se verifica en la fase 4). Ninguna de ellas se usa en nuestras
  tiendas;
- el plugin oficial de Mercado Pago no las conoce;
- las integraciones cruzadas (Bookings con Add-Ons y Deposits, Box Office con Barcodes, CSP con Gift Cards) quedan
  dentro del mismo plugin.

Por eso **se conservan los datos, pero no los nombres de PHP**.

Qué se conserva tal cual (es interno y no se ve):

- tipos de entrada (`wc_booking`, `bookable_resource`, `bookable_person`, `event_ticket`, `event_ticket_email` y
  `global_product_addon`) y su `capability_type`;
- tipos de producto (`booking`, `accommodation-booking`) y taxonomías (`coupon_campaign` y `wcpv_product_vendors`);
- los tipos `wpfunnels` y `wpfunnel_steps`, sus metas `_wpfnl_*` y `_wpfunnels_offer_*`, y la tabla `wpfnl_analytics`;
- metas de producto, de pedido, de línea y de reserva (`_booking_*`, `_wc_booking_*`, `_product_addons`, `_wc_deposit_*`,
  `_deposit_*`, `_wc_pre_orders_*`, `_wc_gc_*`, `wc_gc_giftcard_*`, `_ticket_*`, `_barcode_text`, `_wcopc` y `_wcpv_*`);
- tablas: `wc_booking_relationships`, `wc_bookings_availability*`, `woocommerce_gc_cards`, `_cardsmeta`, `_activity` y
  `wc_deposits_payment_plans*`;
- estados de pedido (`wc-partial-payment`, `wc-scheduled-payment` y `wc-pre-ordered`) y de reserva (`unpaid`,
  `pending-confirmation`, `confirmed`, `paid`, `complete`, `cancelled`, `in-cart` y `was-in-cart`), con etiquetas
  nuestras;
- el tipo de línea de pedido `gift_card`;
- **los IDs de los correos**, para que sus ajustes guardados (`woocommerce_<id>_settings`) sigan valiendo;
- **los nombres de las tareas programadas**: `wc-booking-reminder`, `wc-booking-complete`,
  `wc-booking-remove-inactive-cart`, `woocommerce_invoice_scheduled_orders`, `wc_pre_orders_completion_check`,
  `wc_pre_orders_process_batch`, `wc_pre_orders_complete_pre_order`, las de envío de tarjetas y las de Box Office. Así
  las acciones pendientes que dejó el original las atiende el nuestro, sin reprogramar nada.

Qué se conserva **como alias**, para no romper páginas:

- los shortcodes `woocommerce_one_page_checkout`, `tickets`, `my_ticket`, `user_tickets`, `order_tickets`,
  `scan_ticket`, `ticket_private_content`, `scan_barcode`, `coupon_info` y `woocommerce_pre_order_countdown`;
- las plantillas sobrescritas por el tema en las carpetas de los originales, que se leen como segunda opción;
- la REST `wc-bookings/v1`, sólo si se detecta que un sitio la usa (decisión en la fase 6). Si no, se usa nuestra ruta
  `digitalisimo-store/v1`.

Qué se renombra:

- clases, funciones, ganchos públicos nuevos y handles de scripts;
- el dominio de texto, los menús y los textos;
- los endpoints de Mi cuenta en sitios nuevos (`reservas`, `boletos`, `tarjetas-de-regalo`). Un sitio que ya tenía los
  del original los conserva.

Los ajustes del original (por ejemplo `wccsp_restrictions_global_settings` o las opciones de Bookings) se **copian** a
`digitalisimo_store_<módulo>` al adoptarlos y no se borran. Así volver al original es posible.

La alternativa, conservar también las clases como en Suscripciones, obliga a que todo el plugin duerma si cualquiera de
las trece está activa, porque PHP fallaría con «Cannot declare class». No se recomienda. Si aparece un tercero
necesario que mire una clase del original, se agrega una fachada mínima sólo para él, detrás de la detección de 3.2.

### 3.2 Convivencia con el original activo

- **Detección temprana por módulo**, antes de cargar nada del módulo. Se lee `active_plugins` y
  `active_sitewide_plugins` directo de la base, como `Plugin_Health` de Tools. Se busca un archivo principal cuya
  cabecera diga `Woo: <id>:` o que se llame como el original, en cualquier carpeta, incluidas las erratas
  `woocommmerce-bookings.php` y `woocommmerce-deposits.php`. Los ids son: Bookings 390890, Box Office 1628717, CSP 680253,
  Coupon Campaigns 506329, Deposits 977087, Gift Cards 5571998, One Page Checkout 527886, Order Barcodes 391708,
  Pre-Orders 178477, Add-Ons 18618, Vendors 219982 y ASP 1922995. Accommodation no tiene id: se busca por su archivo.
  Los embudos se buscan por sus archivos: `wpfnl.php`, `wpfnl-pro.php`, `wpfnl-pro-gb.php` y `wpfunnels-pro-lms.php`.
- **Si el original de un módulo está activo**, ese módulo se queda **dormido** con su aviso, aunque esté encendido. Los
  demás módulos funcionan. Como los nombres de PHP son distintos, no hay error fatal. Pero los dos procesarían los mismos
  datos (correos dobles, tareas dobles), por eso duerme.
- **Dependencias cruzadas.** Si Bookings original está activo, Reservas duerme. Accommodation original sin Bookings no
  hace nada. Boletos duerme si Box Office está activo, y Códigos si Order Barcodes lo está. Con WPFunnels activo duerme
  Embudos y, dentro de Ofertas, la oferta en el carrito y la de tras la compra (para no ofrecer dos veces). Las campañas
  y el pago en una página siguen.
- **El cambio en un clic** («Migrar hace todo»). El aviso ofrece «Usar DIGITALÍSIMO Tienda para Reservas». El botón:
  1. comprueba que la versión de datos del original sea compatible (la base de este diseño; si es más vieja, pide
     actualizar primero el original);
  2. hace la adopción de 3.3 (copiar ajustes e importar lo que no es formato igual);
  3. desactiva el original en el mismo ámbito (sitio o red);
  4. enciende el módulo;
  5. comprueba que las tareas pendientes del original tienen manejador.

  No borra el original: queda inactivo. Si el sitio tiene Backups, ofrece antes un respaldo.
- **Activar el original con el módulo encendido.** En Plugins, el enlace «Activar» del original se cambia por «Ya lo
  hace DIGITALÍSIMO Tienda (son los mismos datos)». `load-plugins.php` intercepta `activate` y `activate-selected` y lo
  explica. Por WP-CLI no hay error fatal, así que se avisa al cargar y el módulo se duerme.
- **De vuelta.** Si alguien apaga el módulo y activa el original, éste encuentra sus datos. Lo único nuestro que no
  entendería son las metas `_digitalisimo_*` (claves de idempotencia, enlaces de pago posterior), que se quedan
  sin uso. Antes de apagar un módulo con trabajo pendiente (recordatorios, liberaciones o envíos de tarjetas
  programados), se avisa: el original los atenderá, porque los nombres de las tareas son los mismos.

### 3.3 Qué se adopta y qué se importa, por módulo

| Módulo | Desde | Se adopta en sitio (mismo formato) | Se importa (lee lo suyo y escribe lo nuestro; lo suyo queda) | Se pierde |
| --- | --- | --- | --- | --- |
| `rules` | CSP | — | `_wccsp_restrictions` de los productos y `wccsp_restrictions_global_settings`, cada regla con sus condiciones. Lo que no tenga equivalente se lista y queda apagado. | Las condiciones de plugins que no usamos (membresías y suscripciones de otros). |
| `packages` | ASP | — | Las entradas `shipping_package` con sus condiciones. | — |
| `addons` | Add-Ons | Todo (`_product_addons`, `global_product_addon` y las líneas de pedidos viejos). | — | — |
| `codes` | Order Barcodes | `_barcode_text` y el estado de entrada y salida. | — | — |
| `tickets` | Box Office | `event_ticket`, `event_ticket_email` y `_ticket_*`. | — | Los bloques de Gutenberg en páginas: se sustituyen por shortcodes o widgets (se listan las páginas que los usan). |
| `bookings` | Bookings y Accommodation | `wc_booking`, recursos, personas, tablas, metas, estados y correos. | — | **Google Calendar**: los tokens del intermediario de Woo no sirven y hay que reconectar con app propia (D9). Miembros del equipo y cotizaciones de la v2, si se usaban: se listan. |
| `deferred` | Deposits y Pre-Orders | Planes, cuotas, estados y metas. | — | — |
| `giftcards` | Gift Cards | Tablas, líneas `gift_card` y saldos. | — | — |
| `offers` | WPFunnels | Las marcas de sus renglones y pedidos hijos (`_wpfunnels_order_bump*`, `_wpfunnels_offer_*`). | Sus ofertas en el carrito (`order-bump-settings` de sus pasos de pago), como ofertas de Tienda **apagadas**. | Sus embudos dejan de funcionar al desactivarlo (el módulo Embudos llega después): se dice cuántos hay y el dueño lo acepta. Sus ofertas tras la compra viven dentro de sus embudos y no se traen. |
| `onepage` | One Page Checkout | Su shortcode `woocommerce_one_page_checkout` (alias) y `_wcopc`. | — | Las plantillas de su tabla de precios (se dibujan como «lista»). |
| `campaigns` | Coupon Campaigns | `coupon_campaign`, `_coupons_processed`, la campaña en el pedido y los totales del cupón. | — | — |
| `funnels` | WPFunnels, Pro, Global y LMS | `wpfunnels`, `wpfunnel_steps`, metas `_wpfnl_*`, pedidos hijos `_wpfunnels_offer_*` y la analítica de `wpfnl_analytics`. | Las reglas de A/B y las rutas condicionales, a nuestro formato de ramas. Las páginas de los pasos hechas con Elements se quedan como están. | Las automatizaciones de su lienzo (tablas `mint_automations`), las plantillas del constructor de correos, las conversaciones de su IA y las credenciales de sus integraciones (se vuelven a poner en las acciones de Elements). Se listan antes del cambio. |
| `vendors` | Vendors | Taxonomía, roles, comisiones y metas. | — | La configuración de PayPal Payouts. |

**Pruebas que deben fallar antes** (`tests/store-coexistence.php` y `tests/store-adoption.php`):

- un original falso con la misma cabecera, uno por módulo, porque los ZIP reales no pueden ir a la CI;
- dormido con el original, y los demás módulos despiertos;
- el clic que desactiva y adopta;
- la activación interceptada;
- las tareas pendientes del original atendidas una sola vez;
- la vuelta, con los datos intactos;
- la importación de CSP y ASP idempotente, repetida dos veces y cortada a la mitad.

## 4. Integración con lo nuestro

### 4.1 Widgets de DIGITALÍSIMO Elements

Van en un módulo nuevo de Elements, `digitalisimo-elements/modules/digitalisimo-store/`, que sólo se activa si existe
la clase de Tienda. Es el patrón de `modules/digitalisimo-hosting/`, sin tocar `digitalisimo-elements/elementor/`.
Llevan la marca y el estilo de los 36 widgets de tienda que ya existen, y cada cambio en Elements sube su propia
versión.

| Widget | Módulo | Nota |
| --- | --- | --- |
| Formulario de reserva | `bookings` | El JS propio de 1.3, con estilos de Elements. |
| Mis reservas, Mis boletos y Saldo de tarjetas | `bookings`, `tickets` y `giftcards` | Para Mi cuenta armada con Elements. |
| Canjear tarjeta de regalo | `giftcards` | En carrito y pago, junto al cupón que ya existe. |
| Oferta en el carrito | `offers` | Casilla con producto, imagen y precio. Entra en el **mismo** pedido. |
| Oferta tras la compra | `offers` | Para la página de gracias. Ver 4.2. |
| Pago en una página | `offers` | Une la lista de productos con el widget de pago. |
| Cuenta regresiva de preventa | `deferred` | Reusa el contador de Elements. |
| Escáner de códigos | `codes` y `tickets` | Página de escaneo con la cámara o con un lector que escribe como teclado. |
| Pasos de embudo: pago del embudo, oferta, oferta menor y gracias (con resumen del pedido, datos de facturación y de envío) | `funnels` | Cada paso es una página de Elements. Las plantillas de partida son las del kit de ventas, no las remotas del original. Etiquetas dinámicas para el producto, el precio y el tiempo restante del descuento. |
| Registro de vendedor, lista de vendedores y ficha del vendedor | `vendors` | Sustituyen los shortcodes `wcpv_registration`, `wcpv_vendor_list` y `wcpv_vendor_details`, que quedan como alias. |

Hay que verificar al empezar (ver 7) que el widget «Añadir al carrito» de Elements llama a
`woocommerce_before_add_to_cart_button`. Por ahí entran los complementos y el formulario de reserva. Si no lo llama, se
agrega el gancho en Elements.

### 4.2 Mercado Pago, OXXO y SPEI

Hechos de la investigación de Hosting (`INVESTIGACION.md` §1.2, fuentes de Mercado Pago citadas ahí):

- con tarjetas guardadas de la API pública (`/v1/customers/{id}/cards`), **hay que volver a pedir el CVV** en cada cobro:
  no se puede cobrar sin el cliente presente;
- el cobro sin CVV que decide la tienda es «Pagos automáticos» (`/v1/orders`) y pide autorización del equipo de ventas;
- la preaprobación (`/preapproval`, Suscripciones) **no pide permiso**, pero quien decide fecha y monto es Mercado Pago;
- el plugin oficial 8.x sólo declara soporte de suscripciones con WCS presente y la credencial de vendedor preaprobado.
  No declara `pre-orders` ni `tokenization` para terceros.

| Función | ¿Tarjeta guardada en el original? | ¿La API pública de Mercado Pago lo permite? | Cómo se hace |
| --- | --- | --- | --- |
| Oferta en el carrito | No: es una línea del mismo pedido | Sí, sin nada especial | Igual con todos los métodos, incluidos OXXO y SPEI. |
| Oferta tras la compra «de un clic» | Sí: cobra `off_session` | **No** sin «Pagos automáticos». Con CVV, sería oferta de dos toques. | **Pedido hijo** enlazado (`_digitalisimo_offer_parent`) con su botón «Pagar». Con Mercado Pago (Checkout Pro), quien tiene cuenta paga con su tarjeta guardada en su cuenta en uno o dos toques. Con OXXO o SPEI, el hijo genera **su propia** ficha o referencia. Nunca se cambia el monto del pedido padre después de generar una ficha OXXO, porque la invalidaría. Si se aprueba «Pagos automáticos» (D8), se agrega el cobro de un clic como cobrador. |
| Saldo del anticipo | No: crea un pedido nuevo que se paga con enlace | Sí | Igual que el original: pedido del saldo con enlace, recordatorios a 7, 3 y 0 días y vencimiento. Sirve con OXXO, SPEI y transferencia. «Registrar pago manual» de Suscripciones cubre el efectivo. |
| Plan de pagos automático | — | Sí, con preaprobación | Si DIGITALÍSIMO Suscripciones está activo, el plan se vuelve una suscripción con número fijo de cobros (fase 2 de Suscripciones). Sin Suscripciones, cada cuota es un pedido con enlace. Alternativa para tarjeta de crédito: meses sin intereses en el mismo pago. |
| Preventa cobrada al liberar | Sí: la pasarela con `pre-orders` | **No** sin «Pagos automáticos» | Dos opciones por producto: «cobrar al pedir», con cualquier método, o «pagar al liberar», con la pasarela «Pagar después», que envía el enlace al liberar con plazo para pagar. Si el plazo vence, se libera la unidad. |
| Reserva con confirmación | No: «pasarela» de confirmación sin cobro | Sí | Al confirmar se envía el enlace. El horario queda apartado hasta el vencimiento del enlace. |
| Tarjeta de regalo | No: saldo interno | No aplica | Se vende con cualquier método. **Se emite sólo con el pedido pagado** (`processing` o `completed`). Un OXXO en `on-hold` no la emite: la misma regla que Hosting y Suscripciones usan para aprovisionar. |
| Boletos | No | No aplica | Se emiten con el pedido pagado. Un OXXO pendiente no los emite, pero aparta el cupo hasta que vence la ficha. |
| Oferta menor (si rechaza) y pasos de embudo | Sí, como la oferta tras la compra | **No** sin «Pagos automáticos» | Igual que la oferta tras la compra: pedido hijo con su botón de pago. En un embudo con pago por OXXO o SPEI, las ofertas posteriores se muestran como «agrégalo con su propio pago» o se saltan, según el embudo. |
| Pagos a vendedores | PayPal Payouts | La API de marketplace de Mercado Pago cobra con la cuenta del vendedor vinculada por OAuth y retiene la comisión del sitio (`marketplace_fee`). Se verifica en el sandbox (ver 8). | De fábrica, **sin mover dinero**: la tienda cobra todo, el módulo calcula la comisión y el saldo de cada vendedor, y el dueño registra el pago por SPEI o transferencia (con clave contra duplicados). El cobro dividido con Mercado Pago es una opción posterior (D16). |

**Regla común:** un pedido `on-hold` de OXXO, SPEI o transferencia nunca cuenta como pagado. Ni emite, ni confirma, ni
libera. Lo que se aparta (horario, cupo o unidad de preventa) dura lo que dura la ficha. El plazo de la ficha se lee del
pedido cuando la pasarela lo deja disponible; si no, se usa un valor configurable (de fábrica 3 días, por verificar en
la fase 4).

Ninguna prueba llama a Mercado Pago: se usa el doble que ya existe (`tests/fixtures/hosting-mercadopago.php`). Probar con
dinero real cuesta la comisión de cada cobro (3.49 % + IVA + $4 con tarjeta en Checkout, según la página citada en la
investigación de Hosting) y se pide confirmar con el monto antes (D-0060).

### 4.3 Módulo Suscripciones

Suscripciones es un módulo de Tienda (ver el reparto final y §2.3). Ningún otro módulo lo exige. Si está encendido:

- los planes de pago del anticipo pueden volverse suscripciones con número fijo de cobros (manuales con enlace, o
  automáticos con la preaprobación de Mercado Pago);
- «Registrar pago manual» (su §3.4) se usa también para el saldo de un anticipo y para una reserva pagada en el
  mostrador, con la misma clave contra duplicados;
- los productos `subscription` pueden llevar complementos y estar en preventa. Pre-Orders ya contempla el tipo
  `subscription`.

Todos los módulos usan el mismo candado, la misma copia de `Digitalisimo_Same_Site` y la misma regla de «pagado».

### 4.4 Skydropx

- **Reglas por código postal.** Ocultar Skydropx donde no hay cobertura o donde el dueño entrega por su cuenta, mostrar
  «recoger en tienda» sólo en su ciudad, y ocultar contra entrega fuera de la zona. Condiciones de `rules`.
- **Paquetes.** Hallazgo de esta revisión: el método de Skydropx 2.1.5 (`calculate_shipping()` en
  `includes/class-skydropx-shipping-method.php:106`) cotiza con `build_items_from_cart()`, que lee **todo el carrito**
  (`Helper::get_items_from_cart( WC()->cart )`) y no el contenido del paquete, y no trae filtros. Si se divide el carrito
  en dos paquetes, cada uno cotizaría el carrito entero: el cliente pagaría dos veces el envío de todo. La solución
  reusa la técnica de `Skydropx_Cart` del MCP de Elements: por cada paquete se pone un carrito temporal con sólo sus
  líneas mientras Skydropx cotiza, y después se devuelve el original. Su caché de 2 minutos usa una huella del paquete y
  de los artículos, así que distingue paquetes. Sin esa envoltura, `packages` no ofrece Skydropx en carritos divididos.
- **Peso.** Un complemento con peso (por ejemplo, empaque de regalo) suma al paquete. Las reservas, los boletos y las
  tarjetas de regalo son virtuales y no generan envío.
- **MCP.** `digitalisimo-woo/skydropx` sigue igual. `digitalisimo-store/packages` con `simulate` dice qué paquetes y qué
  tarifas daría un carrito y un código postal.

### 4.5 MCP

Las herramientas viven en el módulo de Elements de 4.1, en `mcp/`, con el contrato de `Ability` y `Executor` del MCP de
la tienda. Si Tienda o el módulo están apagados, la herramienta no existe. La validación y el guardado viven en Tienda
(métodos `mcp_*` de cada módulo), como hace Hosting.

**Acceso total por defecto** (decisión del 2026-11-27): sin interruptores, con la capacidad del usuario, y además:

- bitácora única `digitalisimo_mcp_write_log`, sin valores;
- registro de cambios con «deshacer» donde se pueda;
- simulación (`meta.digitalisimo.dry_run`), que el Asistente muestra antes de confirmar.

| Herramienta | Acciones | Capacidad | Guardas |
| --- | --- | --- | --- |
| `digitalisimo-store/modules` | `list`, `enable`, `disable` | `manage_woocommerce`; encender o apagar Suscripciones, además `activate_plugins` o `manage_options` (es como activar un plugin) | Apagar con datos vivos exige `confirm: true` y responde cuántos son. |
| `digitalisimo-store/rules` | `list`, `get`, `create`, `update`, `delete`, `simulate` (carrito, código postal y monto → qué pagos y envíos se verían y por qué), `import` (CSP) | `manage_woocommerce` | `delete` deja la regla apagada 30 días antes de borrarla. Se puede deshacer. |
| `digitalisimo-store/addons` | grupos (`list`, `get`, `create`, `update`, `delete`, `restore`), `assign` (los de un producto), `undo`, `changes`, `simulate` | `edit_products` | Se puede deshacer. |
| `digitalisimo-store/codes` | `lookup`, `checkin`, `checkout`, `complete`, `regenerate`, `settings` | `edit_shop_orders` (ajustes: `manage_woocommerce`) | `regenerate` exige `confirm`, porque invalida el código impreso. Nada se registra sin pagar. La bitácora nunca guarda el código. |
| `digitalisimo-store/offers` | ofertas (`list`, `get`, `create`, `update`, `delete`, `restore`), `stats`, `simulate` (qué ofertas vería un carrito y a qué precio) | `manage_woocommerce`; `stats` también con `view_woocommerce_reports` | `delete` deja la oferta 30 días en la papelera. El precio siempre lo calcula la tienda. Hecho en la fase 3. |
| `digitalisimo-store/campaigns` | campañas (`list`, `get`, `create`, `update`, `delete`), `assign` (cupones por código), `stats` | `manage_woocommerce`; `stats` también con `view_woocommerce_reports` | `delete` exige `confirm` (los cupones siguen, ya sin fechas ni límite). Hecho en la fase 3. |
| `digitalisimo-store/deferred` | anticipo por producto, planes (CRUD), `pending` (saldos), `remind`, `manual_payment`, `release` (uno o en lote), `reschedule` (nueva fecha de preventa) | `edit_shop_orders` | `release` en lote y `reschedule` (avisan a clientes) exigen `confirm`. `manual_payment` usa la clave contra duplicados. Nunca mueve dinero en una pasarela. |
| `digitalisimo-store/giftcards` | `list`, `get`, `issue` (monto, destinatario, fecha), `adjust` (con motivo), `disable`, `activity`, `export` | `manage_woocommerce` | **Códigos enmascarados** (sólo los 4 últimos) en respuestas y registros, salvo `issue`, que lo devuelve una vez. `adjust` lleva motivo obligatorio y se puede deshacer si no se ha usado el saldo después. |
| `digitalisimo-store/packages` | reglas (CRUD), `simulate`, `import` (ASP) | `manage_woocommerce` | — |
| `digitalisimo-store/bookings` | `availability_get` y `availability_set`, `list` (por fecha, recurso o estado), `confirm`, `cancel`, `reschedule`, recursos (CRUD), `ics_link` | Las capacidades de `wc_booking` y `manage_woocommerce` para disponibilidad | `cancel` y `reschedule` con `notify` explícito. En lote, `confirm`. |
| `digitalisimo-store/tickets` | `attendees` (por producto o evento), `export`, `checkin`, `resend` | `edit_shop_orders` | `export` con enlace temporal (datos personales). |

| `digitalisimo-store/funnels` | embudos y pasos (CRUD), `duplicate`, rutas y A/B, `stats` (por paso: vistas, aceptación, rechazo, ingreso), automatizaciones (CRUD, `test` con un pedido de ejemplo sin enviar nada) | `manage_woocommerce` y `view_woocommerce_reports` para `stats` | Activar un embudo o una automatización exige el paso de simulación del Asistente. Una automatización nunca manda correos ni webhooks reales en `test`. |
| `digitalisimo-store/vendors` | vendedores (`list`, `get`, `approve`, `suspend`), comisiones (`list`, `summary`), `register_payout` (pago manual), ajustes de comisión | `manage_woocommerce`; un vendedor sólo ve lo suyo con su propio rol | `register_payout` con clave contra duplicados y sin mover dinero. Datos de clientes de otros vendedores nunca salen. |

Reembolsos: como en `digitalisimo-woo/orders`, se registran sin mover dinero salvo `api_refund: true` de primer nivel.
Una devolución a tarjeta de regalo es saldo interno y se puede deshacer.

Por el MCP, todo lo que estas herramientas cambian va en dos pasos (decisión del dueño del 2026-12-04; en el chat del
Asistente cada cambio suyo pide la casilla): la primera llamada no hace nada y devuelve el aviso con un `confirm_code`
de un solo uso (15 minutos); sólo la segunda, con el código, ejecuta. Leer y simular (`dry_run`) siguen en una llamada
(`docs/ELEMENTS_MCP_WOO.md`, «Lo delicado: segundo paso»). **Simular nunca escribe**: toda acción que escribe respeta
`dry_run` (también `restore` y `undo` de las reglas, que antes se ejecutaban), y `tests/store-dry-run.php` compara el
sitio entero antes y después de simular cada una.

### 4.6 Asistente

El Asistente toma el catálogo del MCP, así que las herramientas de 4.5 le llegan solas, con la tarjeta de confirmación
y la simulación. Se agregan atajos y ejemplos en español llano, sin jerga (regla «primero mostrar»):

- «que contra entrega salga sólo en Monterrey» → `rules/simulate` y luego `create`;
- «¿qué reservas hay mañana?» → `bookings/list`;
- «hazle una tarjeta de regalo de $500 a Ana para el viernes» → `giftcards/issue`;

Todo pasa por la capacidad de quien chatea.

## 5. Robustez sobre los originales

| Mejora | Cómo | Prueba |
| --- | --- | --- |
| Sobreventa de horarios | Bookings aparta con el estado `in-cart` y revisa conflictos, sin un candado que impida que dos pagos simultáneos tomen el último lugar. Se agrega un candado por producto, recurso y franja (INSERT IGNORE con token y caducidad) desde «añadir al carrito» hasta el pedido, y una segunda comprobación dentro del candado al crear el pedido. | Dos pagos simultáneos por el último lugar: uno entra y el otro recibe «ya no está disponible». |
| Tareas que se pierden | Bookings trae tres ganchos para reparar eventos de cron perdidos (`woocommerce_bookings_repair_missing_cron_events`). Se sustituyen por un **vigía** diario: reprograma lo que falta (recordatorio, completar, liberar preventa, enviar tarjeta), avisa de lo raro y nunca duplica. | Un caso por detección. Repetir el vigía no cambia nada. |
| Idempotencia del dinero y de lo emitido | Claves `_digitalisimo_key` buscadas dentro del candado antes de crear:<br>• una tarjeta por línea y unidad;<br>• un boleto por asistente;<br>• un pedido de saldo por cuota del plan;<br>• una liberación por preventa (se conserva la marca del original);<br>• un pedido hijo por oferta aceptada;<br>• un código por pedido. | Doble ejecución simultánea, reintento de Action Scheduler tras una muerte a la mitad y doble clic. |
| Saldo de tarjeta atómico | El canje descuenta con un UPDATE condicional (`saldo = saldo - x WHERE saldo >= x`) y una fila de actividad con clave única por pedido. El reembolso es simétrico. Nunca se lee, se resta en PHP y se escribe. | Dos pedidos simultáneos con la misma tarjeta y saldo para uno solo. |
| HPOS de verdad | Los originales mezclan `get_post_meta` y `update_post_meta` con pedidos: Pre-Orders 15 y 12, Add-Ons 23 y 7 (parte son productos), Deposits 7, Coupon Campaigns 11, y el rastreador de CSP con SQL sobre `wp_postmeta`. Todo acceso a pedidos pasa por la API de WooCommerce. Se declara `custom_order_tables` en todo, y `cart_checkout_blocks` sólo cuando cada módulo pasa su prueba de bloques. | Playground con HPOS encendido, apagado y con sincronización. |
| Pago de bloques | One Page Checkout y Bookings no lo soportan, y Deposits, Pre-Orders y Box Office no lo declaran. Cada módulo trae su extensión de la Store API (PHP) y su JS legible. Las reglas filtran pagos y envíos con los mismos filtros, que la Store API respeta. | Cada módulo, en pago clásico y de bloques. |
| Mismo sitio y copias | En una copia del sitio, un recordatorio de reserva, el envío de una tarjeta, un aviso de saldo o la liberación de una preventa le escribirían a clientes reales. Toda tarea que manda correos o crea pedidos pasa por `Digitalisimo_Same_Site` y por la identidad del sitio de Suscripciones (copia = retener y avisar al dueño). | `tests/same-site-guard.php` con la copia nueva, y una copia del sitio que no manda nada. |
| Envíos masivos | Box Office manda correos por boleto desde el cron, y la liberación de preventas va en lote. Todo va en tandas de Action Scheduler (grupo `digitalisimo-store`), con tope por pasada, candado global por tanda y reanudación. | Muerte a la mitad de una tanda, y nada se manda dos veces. |
| Detección frágil | One Page Checkout detecta el pago con un *backtrace*. El widget nuevo usa los ganchos públicos. | — |
| Multisitio | Datos y módulos por sitio. Activado en la red, cada sitio programa sus tareas y la red nunca recorre sitios en una petición web. Ajustes `sitio → red → de fábrica` con paridad. Gift Cards ya tenía código de red en su proceso de fondo, que se revisa. | Playground en red: dos sitios con módulos distintos, sin cruces. |
| PHP 8.0 a 8.5 | `Requires PHP: 8.0` (era 7.4 hasta el 2026-12-04, cuando el mínimo de todos los plugins y del tema pasó a PHP 8.0 y la CI dejó de probar con 7.4). Sintaxis y pruebas en 8.2 y 8.5. Se corrigen los avisos de 8.4 y 8.5 (parámetros anulables implícitos y propiedades dinámicas) en lo que se queda. | `validate.yml` y `release.yml`. |
| WooCommerce | `WC requires at least: 11.1`, como Suscripciones. Se prueba con 11.2.1 de `reference/`. | Playground. |
| Sin llamadas fuera | Ninguna petición saliente, salvo Skydropx y la pasarela que el dueño eligió. | La prueba estática y una captura de peticiones en Playground. |
| Desinstalar | Nunca borra datos (tablas, metas, reservas, saldos) salvo «Borrar datos de Tienda», con la palabra escrita y la lista de lo que se borra. | `tests/store-uninstall.php`. |
| Avisos y diseño | `Digitalisimo_Notices`, `digitalisimo-ui/` en las pantallas propias y «Salud del sitio». Lo urgente (copia detectada, saldos de tarjeta que no cuadran, tareas atascadas) también por correo al dueño. | `tests/admin-notices.php` y `tests/digitalisimo-ui.mjs` con la copia nueva. |
| Embudos: A/B y caché | La variante se asigna una vez por visitante (cookie propia y meta en el pedido), con la página de paso fuera de la caché de página. Las vistas se cuentan en lotes y no en cada petición. Una prueba A/B se cierra sola con un mínimo de visitas y nunca cambia la variante de quien ya la vio. | Dos visitas del mismo visitante ven la misma variante; caché de página activa sin cruces. |
| Vendedores: aislamiento | Un vendedor sólo ve sus productos, sus líneas de pedido y los datos de envío necesarios; nunca correos ni teléfonos de clientes de otros. La comisión se calcula una vez por línea con clave única, y los reembolsos parciales la ajustan con una fila nueva, nunca reescribiendo. | Vendedor A no ve nada de B, por pantalla, REST ni MCP; comisión con reembolso parcial. |
| Rendimiento | Un módulo apagado no carga nada. Los scripts se cargan sólo en la ficha, el carrito, el pago o la pantalla que los usa. | `tests/playground/admin-perf` con todos los módulos encendidos. |

Las pruebas siguen el estilo del repositorio:

- unitarias con un WordPress simulado (el de `tests/fixtures/hosting-wp.php`);
- Playground con WooCommerce real para cada flujo de compra;
- los originales simulados con un plugin falso con la misma cabecera.

Cada arreglo lleva una prueba que falla con el código anterior. Las corridas pesadas van a la PC con
`/var/tmp/digi-wt/pc-run.sh <wt> -- <cmd>`, nunca al servidor.

## 6. Decisiones que necesita el dueño

| # | Decisión | Recomendación |
| --- | --- | --- |
| D1 | **Nombre y slug** | «DIGITALÍSIMO Tienda». Carpeta y archivo `digitalisimo-store/digitalisimo-store.php`, en inglés como los demás (`digitalisimo-backups`, `digitalisimo-subscriptions`), con dominio de texto `digitalisimo-store`. Una vez publicado, la carpeta no cambia nunca. |
| D2 | **Catálogo público o privado** | **Decidido por el dueño (2026-11-30): público**, como los demás plugins. Va en los catálogos, en plugin.digitalisimo.net y en «Instalar todos» **cuando WooCommerce está activo** (sin WooCommerce, el catálogo lo muestra con «Requiere WooCommerce» y no lo instala). Sólo Hosting es privado. |
| D3 | **Un plugin con módulos o varios plugins** | Uno, con módulos encendibles y **todos apagados de fábrica**. Una pantalla inicial pregunta cuáles encender. Como entra en «Instalar todos», apagado de fábrica es lo que evita sorpresas en tiendas que no lo pidieron. Doce plugins serían doce actualizadores y doce entradas en la Release. |
| D4 | **Compatibilidad** | Los datos iguales y los nombres de PHP propios (3.1). Cada módulo duerme mientras su original esté activo y ofrece el cambio en un clic, que no borra nada (3.2). |
| D5 | **Orden de los módulos** | **Decidido por el dueño (reparto final del 2026-11-30)**: 1) Reglas de pago y envío (hecho). 2) Suscripciones (mover su rama). 3) Complementos + Códigos QR. 4) Ofertas, pago en una página y campañas. 5) Anticipos y preventas + Tarjetas de regalo. 6) Dividir en paquetes con Skydropx (dentro de Reglas). 7) Embudos. 8) Automatizaciones y cursos. Reservas, boletos y vendedores van en sus plugins de nicho. |
| D6 | **Product Vendors** | **Decidido por el dueño: plugin de nicho aparte, después** (DIGITALÍSIMO Vendedores, exige Tienda; §2.4). Sin PayPal Payouts. De fábrica, comisiones calculadas y pagos a vendedores por transferencia registrados a mano. El cobro dividido es D16. |
| D7 | **Factura CFDI y timbrado** | **Decidido por el dueño: fuera de los plugins.** Lo hará en una app aparte. Tienda no pide ni guarda datos fiscales. |
| D8 | **«Pagos automáticos» de Mercado Pago** | No es necesario para nada de este diseño. Habilitaría el cobro de un clic tras la compra, la preventa cobrada al liberar y el saldo automático sin Suscripciones. No tiene costo fijo conocido, pero pide autorización comercial. Pedirlo sólo si las ventas lo justifican. |
| D9 | **Google Calendar en reservas** | Fuera al inicio: el original depende de un servidor de Woo. Gratis: el enlace ICS (el cliente y el dueño lo agregan a su calendario). Más adelante, conexión con una app de Google del propio dueño (gratuita dentro de las cuotas de Google, sin intermediario). |
| D10 | **Tratamiento fiscal de anticipos y tarjetas de regalo** | Consultar a tu contador si la tarjeta lleva IVA al venderse o al canjearse, y cómo se factura el anticipo. El módulo deja las dos opciones configurables y no decide por ti. |
| D11 | **Recordatorios por WhatsApp o SMS** | No: cuestan por mensaje. Sólo correo. |
| D12 | **Arreglos futuros de los originales** | Igual que la D10 de Suscripciones. Los arreglos de seguridad que salgan en versiones nuevas sólo llegan si subes los ZIP nuevos a `reference/`, y eso pide renovar la suscripción de woocommerce.com, que **cuesta** (no sé el precio vigente). No es necesario para usar ni publicar el plugin. |
| D13 | **«Migrar a DIGITALÍSIMO» reemplaza las extensiones** | Sí, al final (fase 10): una fila por módulo en el mapa de reemplazos de Migración, que usa el clic de 3.2, con respaldo primero. |
| D14 | **Editor de embudos** | El original es un lienzo libre de nodos (React compilado, más de 14 MB con la automatización y los correos). Recomiendo un **editor de pasos en columna con ramas** («si acepta → …», «si rechaza → …», «variante B»), en JS legible y sin compilar. Hace lo mismo para embudos de venta reales, pesa una fracción y se puede probar. El lienzo libre se puede agregar después, si hace falta. |
| D15 | **Cursos (LMS Funnel)** | Se cubre como acción «inscribir en el curso al pagar», con LearnDash y Creator LMS (los del original), más Tutor LMS y LifterLMS. Sólo se activa si uno de ellos está instalado. No instalamos ni compramos ningún LMS: varios cuestan, y eso se pregunta aparte. |
| D16 | **Cobro dividido con Mercado Pago para vendedores** | Fuera de la primera versión. Mueve dinero de terceros, pide una aplicación de Mercado Pago con OAuth por vendedor y cobra la comisión de Mercado Pago en cada venta. Se decide cuando haya un marketplace real, y su prueba con dinero se confirma antes con el monto. |
| D17 | **Envío de la oferta tras la compra** | Hoy el pedido hijo **no cobra envío**: se manda junto con el pedido principal. Si el principal ya salió, ese envío lo absorbe la tienda. Recomiendo dejarlo así para productos ligeros o digitales y, si el dueño lo prefiere, agregar después la opción «cobrar envío» por oferta (el hijo cotizaría su envío como un pedido nuevo). |
| D18 | **Cupones sobre ofertas** | Una oferta **con descuento** no acumula cupones de producto ni de porcentaje (no se da doble descuento); un cupón de monto fijo al carrito se reparte como siempre. Una oferta sin descuento sí acepta cupones. Se puede abrir por oferta si el dueño lo pide. |
| D19 | **Ofertas y el plugin de embudos** | Con «Ofertas» encendido, el plugin de embudos original no se deja activar (haría lo mismo dos veces), y el cambio en un clic lo desactiva y apaga sus embudos hasta que llegue el módulo Embudos (paso 7 del orden del dueño, D5). Si el sitio vive de esos embudos, conviene esperar a Embudos para cambiar. |
| D20 | **Usos de campaña con OXXO pendiente** (**pendiente del dueño**) | Hoy: un pedido pendiente o en espera (OXXO, SPEI o transferencia sin pagar) ocupa su uso de la campaña, como los usos de cupones de la tienda, pero **sólo 72 horas** (opción `digitalisimo_store_campaigns_hold_hours`) o, si es una ficha de efectivo de Mercado Pago, hasta que vence (los días de su ajuste «vencimiento», 3 de fábrica, más uno de margen para que su aviso de pago llegue; el plugin de Mercado Pago no guarda el vencimiento en el pedido) o el que deje otra pasarela en `_digitalisimo_payment_expires` (filtro `digitalisimo_store_campaign_hold_expires`). Después suelta su uso, con nota. Si esa ficha se paga más tarde, el pedido entra igual (ya pagó) aunque la campaña pase su límite, y queda anotado (elegido sobre rechazarlo, porque el dinero ya entró). Decide el dueño: dejar 72 horas, otro plazo, o contar sólo los pedidos pagados (entonces el límite podría pasarse si varias fichas se pagan al final). |

## 7. Plan por fases

Cada fase va en su rama (`store/fase-N`) con la regla del repositorio: primero las pruebas que fallan, después el
código. Las fases que tocan dinero, saldos o datos de clientes (4, 6 y 10) llevan revisión crítica con
`revisor-critico` antes de publicar. Las demás llevan `revisor`. Ninguna prueba llama a Mercado Pago, a Skydropx ni a
un PAC de verdad.

| Fase | Contenido | Pruebas que fallan antes | Estimación | ¿Se publica algo útil? |
| --- | --- | --- | --- | --- |
| **0 · Plugin nuevo** | Carpeta, archivo principal, actualizador, registro de módulos con su pantalla, `COPYING`, `license.txt`, `NOTICES.md`, `DIGITALISIMO_CHANGES.md`, copias de `digitalisimo-ui/`, `Digitalisimo_Notices` y `Digitalisimo_Same_Site`, la prueba estática de marca y el módulo vacío de Elements. Los guiones de empaquetado pasan a un plugin más. Si la fase 0 de Suscripciones ya pasó de siete a una lista única, aquí sólo se agrega una fila. | `release-manifest` y `verify-release` con el plugin nuevo; el catálogo y plugin.digitalisimo.net lo ofrecen, e «Instalar todos» lo instala sólo con WooCommerce activo (`plugin-catalog-install-all.php`, D2); `updater-real-folder`; copias idénticas; `store-vendor-static.mjs`. | 2 días (1 si Suscripciones ya hizo su fase 0) | No: sólo infraestructura. |
| **1 · Reglas de pago y envío** | `rules`: motor de condiciones propio (montos con o sin IVA; código postal por rangos, prefijos y listas pegadas; estado o país; zona de envío; categoría; producto; tipo de cliente; forma de pago y envío elegidos), ocultar o mostrar pagos y envíos, bloquear destinos con motivo, depurador, extensión de la Store API, papelera de 30 días y deshacer, importador de CSP, pantalla con «Probar una compra» y sus herramientas MCP (`digitalisimo-store/modules` y `digitalisimo-store/rules`, en Elements). | Contra entrega oculto fuera del CP 64000–64999 y visible dentro; SPEI sólo desde $5 000; reglas en pago clásico y de bloques (Playground con WooCommerce 11.2.1, HPOS encendido y apagado); importación de CSP con un original falso, repetida y cortada; módulos apagados de fábrica; dormido con el original y cambio en un clic. PHP 7.4, 8.2 y 8.5. | 7 a 9 días | **Sí, en el catálogo público.** Es lo de más valor para México. Antes se prueba en una tienda nuestra. |
| **2 · Complementos + Códigos** | `addons` portado (grupos globales, precios, Store API y edición en pedido). `codes`: código por pedido, imagen con tc-lib, correos, Mi cuenta, página de escaneo y lector de teclado propio. Widgets de Elements para la ficha y el escáner. | Precio con complementos en carrito, pedido e IVA; grupos globales; un código único por pedido aunque se guarde dos veces; escaneo que marca entrada una sola vez; adopción con originales falsos. | 7 a 9 días | Sí. |
| **3 · Ofertas y campañas** (**hecha** en la rama `tienda/fase-3`, 2026-12-02) | Oferta en el carrito (misma línea de pedido), oferta tras la compra con pedido hijo y su botón de pago, pago en una página (widget y shortcode alias), campañas de cupones y un informe por campaña y por oferta. | La oferta en el carrito entra en el mismo pedido con OXXO y con tarjeta; un hijo por aceptación aunque haya doble clic; el padre con ficha OXXO no cambia de monto; el alias `woocommerce_one_page_checkout` dibuja el widget. | 6 a 8 días | Sí. |
| **4 · Cobro diferido + Tarjetas de regalo** | `deferred`: anticipo, planes, saldo con enlace y recordatorios, preventa con «cobrar al pedir» o «pagar al liberar», liberación en lote y enganche con Suscripciones si está. `giftcards`: emisión al pagar, entrega programada, canje atómico, saldo en la cuenta, reembolso a la tarjeta, vencimiento y CSV. MCP de los dos. | Saldo pagado con OXXO (`on-hold` no libera nada; `processing` sí); un pedido de saldo por cuota con dos crons a la vez; liberación en lote cortada a la mitad; dos canjes simultáneos con saldo para uno; tarjeta no emitida con OXXO pendiente; copia del sitio que no manda tarjetas ni recordatorios. | 10 a 12 días, con dos rondas de `revisor-critico` | Sí. |
| **5 · Paquetes con Skydropx** | `packages`: la acción «dividir», el método por paquete, la envoltura de carrito temporal para Skydropx, el importador de ASP y `simulate`. | Dos paquetes cotizan cada uno sus artículos y no el carrito entero; sin envoltura no se ofrece Skydropx en un carrito dividido; importación de ASP con un original falso. | 3 a 4 días | Sí. |
| **6 · Reservas y hospedaje** | **Pasa a su plugin de nicho** (DIGITALÍSIMO Reservas, Boletos o Vendedores, que exige Tienda; §2.4). Lo que sigue queda como su diseño. El núcleo de Bookings portado y recortado (sin Google, telemetría, v2 ni bloques), el modo hospedaje, el formulario de reserva propio (el JS de 250 KB reescrito), el calendario del escritorio, el candado por franja, los recordatorios por el vigía, el ICS, la confirmación manual con enlace y su MCP. | Último lugar con dos pagos simultáneos; apartado que caduca a los 60 minutos y con la ficha OXXO; entrada y salida con tarifas por fecha; adopción de reservas de un Bookings falso con sus tareas pendientes atendidas una vez; pago clásico y de bloques; red con dos sitios. | 14 a 18 días, con `revisor` y `revisor-critico` para la adopción | Sí. |
| **7 · Boletos** | **Pasa a su plugin de nicho** (DIGITALÍSIMO Reservas, Boletos o Vendedores, que exige Tienda; §2.4). Lo que sigue queda como su diseño. `tickets` sobre `codes`: asistentes, campos, Mis boletos, contenido privado, correos en tandas y check-in. | Un boleto por asistente aunque el pedido se procese dos veces; correos en tandas que no se repiten; check-in de un código de otro sitio rechazado. | 4 a 6 días | Sí. |
| **8 · Embudos** | `funnels`: modelo de embudo y paso (adoptando `wpfunnels` y `wpfunnel_steps`), pago propio del embudo, oferta y oferta menor como pasos (sobre Ofertas), gracias con bloques de pedido, descuento por tiempo, rutas condicionales, A/B, embudo global, editor de pasos con ramas (D14), analítica por paso e informe, widgets de Elements y MCP. | Embudo de landing → pago → oferta → oferta menor → gracias con OXXO y con tarjeta; rama «si rechaza»; variante A/B estable por visitante con caché de página; embudo global que se aplica sólo a lo que cumple su condición; adopción de un WPFunnels falso con sus pedidos hijos. | 14 a 18 días | Sí. |
| **9 · Automatizaciones y cursos** | Motor de disparadores (pedido pagado, oferta aceptada o rechazada, paso visto, carrito abandonado en un embudo) y acciones (las de los formularios de Elements, webhook firmado, etiqueta o nota en el pedido, inscribir en curso con LearnDash, Creator LMS, Tutor LMS o LifterLMS si están, D15). Tareas en Action Scheduler con idempotencia por evento. | Un evento dispara una sola vez aunque se reintente; webhook con firma; `test` que no manda nada; inscripción en curso con un LMS simulado; copia del sitio que no dispara nada. | 7 a 9 días | Sí. |
| **10 · Vendedores y cierre** | **Pasa a su plugin de nicho** (DIGITALÍSIMO Reservas, Boletos o Vendedores, que exige Tienda; §2.4). Lo que sigue queda como su diseño. `vendors`: alta y aprobación, roles, panel, comisiones por vendedor, producto o variación, envío por producto, reportes, pagos registrados a mano y reservas de vendedores. Las filas de Migración (D13). La red con paridad de ajustes. | Comisión una sola vez por línea con reembolsos parciales; el vendedor no ve pedidos ni clientes de otro (pantalla, REST y MCP); adopción de un Vendors falso; Migración que reemplaza cada original con respaldo. | 12 a 16 días, con `revisor-critico` | Sí. Es la versión completa. |

En total son **86 a 111 días de trabajo** de la fase 0 a la 10, contando las revisiones. En calendario, unas 18 a 23
semanas si se trabaja una fase a la vez. Cada fase publica una versión nueva del mismo plugin, así que lo de más valor
llega antes y los embudos y el multivendedor no frenan nada. Lo primero útil sale **al cerrar la fase 1**: reglas de
pago y envío. La fase 0 puede empezar ya, y conviene hacerla después
de la fase 0 de Suscripciones, que generaliza los guiones de siete plugins.

Riesgos:

- **El formulario de reserva** es la pieza más grande que se reescribe. Mientras no esté, Reservas no sale. Por eso va
  en la fase 6.
- **Los catálogos del SAT cambian.** Se guardan con su fecha, y el vigía avisa cuando hay una versión nueva publicada en
  el repositorio.
- **El editor de embudos** es la otra pieza grande. D14 lo acota a un editor de pasos con ramas.
- **Los originales no son públicos.** Los arreglos futuros dependen de D12.
- **Varias conversaciones tocan Elements.** El módulo `digitalisimo-store/` de Elements es nuevo, así que no pisa
  archivos de nadie.

## 8. Pendientes de verificar al empezar

- Los ids de las pasarelas del plugin oficial de Mercado Pago 8.x en México (tarjeta, Checkout Pro, OXXO y otras en
  efectivo, SPEI si lo ofrece) para las condiciones de `rules`, y si el pedido trae la fecha de vencimiento de la ficha
  OXXO. Se lee su ZIP público sin activarlo.
- ~~Si el widget «Añadir al carrito» de Elements llama a `woocommerce_before_add_to_cart_button` (4.1).~~ Sí: llama a
  `woocommerce_template_single_add_to_cart` (fase 2).
- La API de marketplace de Mercado Pago (`marketplace_fee` con OAuth del vendedor) en el sandbox, gratis, antes de
  decidir D16.
- Qué guarda WPFunnels en cada meta `_wpfnl_*` de rutas y A/B, para el convertidor de la fase 8, con datos sembrados
  por su propio código en Playground (sin activar su licencia ni su telemetría: se corta la salida a internet).
- Si la envoltura de carrito temporal de `Skydropx_Cart` sirve para el cotizador por paquete sin tocar la sesión del
  cliente (4.4).
- ~~Qué recorta tc-lib-barcode sin romper QR y Code 128, para bajar su 1,6 MB.~~ No hace falta: la fase 2 trae su propio
  generador de QR y Code 128.
- Si php-rrule sigue haciendo falta sin Google Calendar: el gestor de reglas de Bookings lo usa en
  `class-wc-product-booking-rule-manager.php:1570-1586`. Fase 6.
- Si algún sitio nuestro usa hoy alguna de las trece extensiones. Eso decide el orden de la adopción y si hace falta el
  alias REST `wc-bookings/v1`.
