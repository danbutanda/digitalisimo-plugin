# DIGITALÍSIMO Tienda · diseño

Estado: **diseño, sin implementar** (2026-11-30). Nada de esto está en el código todavía.

Pedido del dueño del 2026-11-30: partir de todas las extensiones de WooCommerce que subió a
`reference/plugins/woocommerce/` y hacer una sola cosa nuestra, más robusta. Son trece: Bookings, Accommodation
Bookings, Product Add-Ons, Gift Cards, Deposits, Pre-Orders, Conditional Shipping and Payments, Advanced Shipping
Packages, One Page Checkout, Box Office, Product Vendors, Coupon Campaigns y Order Barcodes. A eso se suma lo mexicano
que ninguna trae: los datos de factura CFDI en el pago. La oferta en el carrito y la oferta tras la compra toman ideas
de `reference/plugins/embudos/` (WPFunnels).

Fuentes leídas (sin ejecutar nada):

- Las trece extensiones, cada ZIP descomprimido en su carpeta propia y vacía, `/var/tmp/digi-wt/tienda-ref/<nombre>/`.
  Para el reparto por paquetes también Skydropx 2.1.5 (`reference/plugins/woocommerce/skydropx.2.1.5.zip`), y para las
  ofertas WPFunnels 3.13.9 y WPFunnels Pro 2.10.4. `reference/` está en `.gitignore`: nada de eso entra al repositorio.
- Lo nuestro: `docs/fusion/mercado-woo-cobro.md`, `mercado-woo-catalogo.md` y `mercado-embudos-marketplace.md`; la
  sección «Brecha frente al mercado» del roadmap (rama `elements/pendientes-menores`, commit `618b0b5f`); el diseño
  hermano `docs/SUSCRIPCIONES.md` (rama `subscriptions/diseno`), que es el modelo de este documento; el MCP de la
  tienda (`digitalisimo-elements/modules/digitalisimo-woo/mcp/`, `docs/ELEMENTS_MCP_WOO.md`), el de Hosting
  (`digitalisimo-elements/modules/digitalisimo-hosting/mcp/`), el Asistente (`docs/ASSISTANT.md`) y la investigación de
  Mercado Pago de Hosting (`/var/tmp/digi-wt/hosting-suscripciones-reports/INVESTIGACION.md`).

## 0. En pocas líneas

- **Un solo plugin con módulos encendibles por separado**, todos apagados de fábrica. Las trece extensiones se reparten
  en diez módulos y uno opcional. Donde dos extensiones hacen casi lo mismo, se vuelven un módulo: reservas y hospedaje;
  anticipos y preventas; códigos por pedido y boletos (los boletos van encima de los códigos); reglas de pago y envío y
  paquetes de envío (un solo motor de condiciones).
- **Licencias.** Doce de las trece declaran GPL v3 en la cabecera. Advanced Shipping Packages **no declara licencia** en
  el plugin: sólo dice `GPL-2.0-or-later` en su `package.json`. Por eso se reescribe sin copiar su código. Sus 6 000
  líneas son sencillas, y el motor de reglas ya cubre casi todo. Las bibliotecas incluidas son MIT, BSD, Apache-2.0 o
  LGPL-3.0, salvo el SDK de PayPal, que tiene licencia propia y no se toma.
- **Sin rastro visible.** Sale la telemetría (7 archivos), las actualizaciones y traducciones de woocommerce.com
  (9 archivos), unos 170 enlaces a woocommerce.com y docs.woocommerce.com, unas 115 cadenas visibles que dicen
  «WooCommerce» y el intermediario `api.woocommerce.com/integrations` del calendario de Google. Unos **800 KB de
  JavaScript compilado sin su fuente** se reescriben legibles. El más grande es el formulario de reserva (250 KB).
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
  postal) y los datos de factura CFDI con validación. Es publicable sola. El timbrado con un PAC cuesta por factura y
  queda fuera hasta que el dueño lo apruebe (D-0060). Product Vendors (multivendedor) va como fase final **opcional**.
- **Plan en nueve fases (0 a 8)**: unos 53 a 68 días de trabajo sin Vendedores y 63 a 82 con Vendedores, contando las
  revisiones.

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

WPFunnels (libre, 3.13.9) es GPL-2.0+. WPFunnels Pro (2.10.4) declara GPL-2.0+ en la cabecera, pero trae un `LICENSE`
MIT de CODEREX y valida su licencia contra `license.getwpfunnels.com`. De los dos **sólo se toman ideas**, no código: la
oferta en el carrito como línea del mismo pedido, y la oferta tras la compra como pedido hijo enlazado. Así no hay que
resolver esa doble licencia.

### 1.2 Qué nos obliga la GPL v3 y qué hacemos

Es la misma tabla de `docs/SUSCRIPCIONES.md` §1.2, aplicada a doce orígenes en vez de uno:

| Obligación | Qué hace el plugin |
| --- | --- |
| Distribuir la obra derivada bajo la GPL v3 (§5c) | Cabecera `License: GPL-3.0` y `License URI`. Lo propio (CFDI, motor de reglas mexicano, ofertas) entra con la misma licencia. |
| Entregar el texto de la licencia (§4) | `COPYING` con la GPL v3 completa y `license.txt`, como Elements. Para tc-lib-barcode, su `LICENSE` LGPL v3 en su carpeta `vendor/`. Para php-rrule, si se queda, su `LICENSE` MIT. |
| Conservar los avisos (§4) | `NOTICES.md` en la raíz con una fila por origen: «Basado en WooCommerce Bookings 3.17.0, © 2026 WooCommerce, GPL v3», y así las doce. Los `@copyright`, `@author` y avisos de cabecera de cada archivo que se queda **no se borran**. El `@package` puede cambiar, pero el autor se queda. Las bibliotecas MIT, BSD y LGPL conservan su aviso por dentro. |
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
| Product Vendors | 5 archivos, unos 31 KB en `build/` | Sólo si se hace la fase 8. |
| Deposits | 4 archivos, unos 11 KB (`build/admin.js`, `frontend.js`, `blocks.js` y `payment-plans.js`, de wp-scripts) | Se reescriben. |
| Conditional Shipping and Payments | `assets/dist/frontend/blocks.js` (9 KB) | Se reescribe. `assets/js/admin/meta-boxes.js` (28 KB) es legible y se adapta. |
| One Page Checkout | iFrame Resizer (15 KB minificado) | Sale. |
| Accommodation Bookings, Product Add-Ons, Order Barcodes, Coupon Campaigns, Advanced Shipping Packages | Sin compilados relevantes. Product Add-Ons trae `addons.js` (47 KB) y `admin.js` (51 KB) legibles, que son su propia fuente; su `admin.min.js` sale | Se adaptan. |

En total son **unos 800 KB de JS compilado** que no se distribuyen. De lo que se use, se reescribe más o menos la mitad:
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

La regla se comprueba con una prueba estática nueva, `tests/store-vendor-static.mjs`, en el estilo de
`tests/elements-vendor-static.mjs`. Falla si el paquete:

- nombra woocommerce.com, woo.com, `api.woocommerce.com`, `WC_Tracks`, `WC_Site_Tracking`, `WC_Helper`,
  `woocommerce_tracker_data`, `woothemes_queue_update` o `Woo:`;
- tiene «WooCommerce» en una cadena traducible, salvo «Requiere WooCommerce»;
- usa los espacios `Automattic\WooCommerce\Bookings` o `Automattic\WooCommerce_*`;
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
| **Product Vendors** (27 756 + SDK PayPal) | Vendedores como taxonomía `wcpv_product_vendors`, roles `wc_product_vendors_*`, comisiones (tabla `wcpv_commissions`), envío por producto, panel del vendedor y pagos por PayPal Payouts con webhook. | Sólo en la fase 8 opcional: taxonomía, roles, comisiones y panel. | PayPal Payouts y su SDK. | El JS (31 KB) y los pagos (ver 4.2). |

Lo que se toma de WPFunnels son ideas, no código:

- la oferta en el carrito entra como línea del **mismo** pedido, con una marca;
- la oferta tras la compra crea un **pedido hijo** con `parent` y metas de enlace, y cuenta vistas, aceptaciones e
  ingreso por oferta.

WPFunnels Pro cobra esa oferta con `off_session` sobre Stripe y otras pasarelas internacionales, y no trae Mercado
Pago, OXXO ni SPEI.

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
| Coupon Campaigns y ofertas de WPFunnels | Medir ingreso por campaña y por oferta. | Un módulo **Ofertas y campañas**: oferta en el carrito, oferta tras la compra y campañas de cupones, con un solo informe por campaña. Cada oferta puede pertenecer a una campaña. |
| One Page Checkout y el widget de pago de Elements | El pago en la misma vista. | Un widget de Elements dentro de **Ofertas y campañas**, con el shortcode viejo como alias. |
| Product Vendors y Bookings | Vendedores con productos reservables. | Sólo en la fase 8. |

### 2.3 Los módulos

Cada módulo es una carpeta `modules/<id>/` con su archivo de arranque y sus clases. Sólo se carga si está encendido.
Apagado, no engancha nada y sus datos quedan intactos. Si al apagarlo hay datos vivos (reservas futuras, saldos de
tarjetas, anticipos con saldo pendiente o preventas sin liberar), la pantalla dice cuántos son y pide confirmar. El
interruptor está en Digitalisimo → Tienda → Módulos, con tarjetas, dependencias y estado.

| Id | Módulo | Viene de | Depende de |
| --- | --- | --- | --- |
| `rules` | Reglas de pago y envío | CSP + condiciones mexicanas propias | — |
| `invoice` | Factura (datos CFDI) | Propio | — |
| `addons` | Complementos de producto | Product Add-Ons | — |
| `codes` | Códigos por pedido y escaneo | Order Barcodes | — |
| `offers` | Ofertas y campañas (oferta en el carrito, tras la compra, pago en una página y campañas) | Coupon Campaigns, One Page Checkout e ideas de WPFunnels | — |
| `deferred` | Cobro diferido (anticipos y preventas) | Deposits + Pre-Orders | — (usa Suscripciones si está) |
| `giftcards` | Tarjetas de regalo | Gift Cards | — |
| `packages` | Paquetes de envío | Propio (idea de ASP) | `rules` |
| `bookings` | Reservas y hospedaje | Bookings + Accommodation | — (usa `addons` y `deferred` si están) |
| `tickets` | Boletos | Box Office | `codes` (usa `addons` si está) |
| `vendors` | Vendedores (opcional, fase 8) | Product Vendors | — |

Servicios comunes en `includes/`:

- el registro de módulos;
- el motor de condiciones;
- el candado (INSERT IGNORE con token y caducidad, el patrón de `Subscription_Lock`);
- las claves de idempotencia;
- las copias de `Digitalisimo_Same_Site`, `Digitalisimo_Notices`, `Digitalisimo_Core` y `digitalisimo-ui/`;
- el actualizador;
- los correos sobre `WC_Email`;
- la bitácora de cada módulo para el MCP.

Lo nuevo y mexicano, el módulo `invoice`, se describe aquí porque no viene de ninguna extensión:

- **Campos.** «¿Requieres factura?» y, al marcarlo:
  - RFC;
  - nombre o razón social, como aparece en la Constancia de Situación Fiscal;
  - régimen fiscal (catálogo `c_RegimenFiscal`);
  - uso del CFDI (catálogo `c_UsoCFDI`);
  - código postal del domicilio fiscal;
  - correo para la factura (opcional).

  Se guardan en el cliente para la próxima compra y en el pedido como metas `_digitalisimo_cfdi_*`, por la API de
  pedidos de WooCommerce (HPOS).
- **Validación en el servidor**, en el pago clásico y en el de bloques:
  - formato del RFC: 12 caracteres para persona moral y 13 para física, con letras, fecha y homoclave;
  - el dígito verificador, que da aviso y no bloquea (ver 7);
  - que el régimen corresponda al tipo de persona;
  - que el uso del CFDI sea válido para ese régimen, según la matriz del catálogo;
  - que el código postal tenga 5 dígitos y exista en `c_CodigoPostal`;
  - los RFC genéricos: `XAXX010101000` para público en general, con régimen 616 y uso S01, y `XEXX010101000` para
    extranjeros.

  La razón social se pasa a mayúsculas y se avisa si trae «S.A. de C.V.», que CFDI 4.0 no lleva, pero no se bloquea.
- **Catálogos.** Los catálogos del SAT van como datos versionados en el plugin, con su fecha. Son públicos y gratis.
- **Pago de bloques.** Usa la API de campos adicionales del pago de WooCommerce
  (`woocommerce_register_additional_checkout_field`, con validación en PHP), así que no hace falta JS compilado. En el
  pago clásico se usan `woocommerce_checkout_fields` y `woocommerce_after_checkout_validation`.
- **Dónde se ve.** En el pedido del escritorio, en el correo al dueño, en Mi cuenta y en una exportación CSV por periodo
  para el contador. La exportación también lista los pedidos **sin** factura, para la factura global de público en
  general. Hay una ficha por pedido con botones de «copiar» para llenar el facturador gratuito del SAT, y se puede
  adjuntar a mano el PDF y el XML que el dueño timbre por su cuenta, para enviarlos al cliente.
- **Lo que se adelanta para el timbrado**, sin hacerlo: la forma de pago y el método se derivan de la pasarela (PUE si
  ya está pagado, PPD en planes de pago). Los anticipos y el saldo quedan relacionados para el CFDI de anticipo.
- **Privacidad.** Exportador y borrador de datos personales de WordPress. Los datos fiscales nunca entran en la
  bitácora.
- **El timbrado con PAC no se hace** (D7).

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
- tipos de producto (`booking`, `accommodation-booking`) y taxonomías (`coupon_campaign`, y `wcpv_product_vendors` si
  hay fase 8);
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
- **Si el original de un módulo está activo**, ese módulo se queda **dormido** con su aviso, aunque esté encendido. Los
  demás módulos funcionan. Como los nombres de PHP son distintos, no hay error fatal. Pero los dos procesarían los mismos
  datos (correos dobles, tareas dobles), por eso duerme.
- **Dependencias cruzadas.** Si Bookings original está activo, Reservas duerme. Accommodation original sin Bookings no
  hace nada. Boletos duerme si Box Office está activo, y Códigos si Order Barcodes lo está.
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
  entendería son las metas `_digitalisimo_*` (factura, claves de idempotencia, enlaces de pago posterior), que se quedan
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
| `offers` | Coupon Campaigns y OPC | `coupon_campaign`, el shortcode y `_wcopc`. | — | — |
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
| Datos de factura | `invoice` | Para un pago armado con Elements. Si el pago es el de WooCommerce, los campos aparecen solos. |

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

**Regla común:** un pedido `on-hold` de OXXO, SPEI o transferencia nunca cuenta como pagado. Ni emite, ni confirma, ni
libera. Lo que se aparta (horario, cupo o unidad de preventa) dura lo que dura la ficha. El plazo de la ficha se lee del
pedido cuando la pasarela lo deja disponible; si no, se usa un valor configurable (de fábrica 3 días, por verificar en
la fase 4).

Ninguna prueba llama a Mercado Pago: se usa el doble que ya existe (`tests/fixtures/hosting-mercadopago.php`). Probar con
dinero real cuesta la comisión de cada cobro (3.49 % + IVA + $4 con tarjeta en Checkout, según la página citada en la
investigación de Hosting) y se pide confirmar con el monto antes (D-0060).

### 4.3 DIGITALÍSIMO Suscripciones

Tienda **no requiere** Suscripciones. Si está activo:

- los planes de pago del anticipo pueden volverse suscripciones con número fijo de cobros (manuales con enlace, o
  automáticos con la preaprobación de Mercado Pago);
- «Registrar pago manual» (su §3.4) se usa también para el saldo de un anticipo y para una reserva pagada en el
  mostrador, con la misma clave contra duplicados;
- los productos `subscription` pueden llevar complementos y estar en preventa. Pre-Orders ya contempla el tipo
  `subscription`.

Las dos usan el mismo candado, la misma copia de `Digitalisimo_Same_Site` y la misma regla de «pagado».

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
| `digitalisimo-store/modules` | `list`, `enable`, `disable` | `manage_woocommerce` | Apagar con datos vivos exige `confirm: true` y responde cuántos son. |
| `digitalisimo-store/rules` | `list`, `get`, `create`, `update`, `delete`, `simulate` (carrito, código postal y monto → qué pagos y envíos se verían y por qué), `import` (CSP) | `manage_woocommerce` | `delete` deja la regla apagada 30 días antes de borrarla. Se puede deshacer. |
| `digitalisimo-store/invoice` | `settings`, `order_get`, `order_update`, `export` (periodo), `pending` (pedidos que pidieron factura y no la tienen), `mark_issued` (folio o UUID que el dueño timbró por su cuenta) | `edit_shop_orders` y `manage_woocommerce` para los ajustes | Datos personales: nunca en la bitácora ni en `changes`. `export` devuelve un enlace temporal, no los datos en la respuesta. |
| `digitalisimo-store/addons` | grupos (`list`, `create`, `update`, `delete`) y asignación a productos | `edit_products` | Se puede deshacer. |
| `digitalisimo-store/codes` | `lookup`, `checkin`, `checkout`, `regenerate` | `edit_shop_orders` | `regenerate` exige `confirm`, porque invalida el código impreso. |
| `digitalisimo-store/offers` | ofertas y campañas (CRUD), `stats` | `manage_woocommerce` y `view_woocommerce_reports` para `stats` | — |
| `digitalisimo-store/deferred` | anticipo por producto, planes (CRUD), `pending` (saldos), `remind`, `manual_payment`, `release` (uno o en lote), `reschedule` (nueva fecha de preventa) | `edit_shop_orders` | `release` en lote y `reschedule` (avisan a clientes) exigen `confirm`. `manual_payment` usa la clave contra duplicados. Nunca mueve dinero en una pasarela. |
| `digitalisimo-store/giftcards` | `list`, `get`, `issue` (monto, destinatario, fecha), `adjust` (con motivo), `disable`, `activity`, `export` | `manage_woocommerce` | **Códigos enmascarados** (sólo los 4 últimos) en respuestas y registros, salvo `issue`, que lo devuelve una vez. `adjust` lleva motivo obligatorio y se puede deshacer si no se ha usado el saldo después. |
| `digitalisimo-store/packages` | reglas (CRUD), `simulate`, `import` (ASP) | `manage_woocommerce` | — |
| `digitalisimo-store/bookings` | `availability_get` y `availability_set`, `list` (por fecha, recurso o estado), `confirm`, `cancel`, `reschedule`, recursos (CRUD), `ics_link` | Las capacidades de `wc_booking` y `manage_woocommerce` para disponibilidad | `cancel` y `reschedule` con `notify` explícito. En lote, `confirm`. |
| `digitalisimo-store/tickets` | `attendees` (por producto o evento), `export`, `checkin`, `resend` | `edit_shop_orders` | `export` con enlace temporal (datos personales). |

Reembolsos: como en `digitalisimo-woo/orders`, se registran sin mover dinero salvo `api_refund: true` de primer nivel.
Una devolución a tarjeta de regalo es saldo interno y se puede deshacer.

### 4.6 Asistente

El Asistente toma el catálogo del MCP, así que las herramientas de 4.5 le llegan solas, con la tarjeta de confirmación
y la simulación. Se agregan atajos y ejemplos en español llano, sin jerga (regla «primero mostrar»):

- «que contra entrega salga sólo en Monterrey» → `rules/simulate` y luego `create`;
- «¿qué reservas hay mañana?» → `bookings/list`;
- «hazle una tarjeta de regalo de $500 a Ana para el viernes» → `giftcards/issue`;
- «¿quién pidió factura este mes?» → `invoice/pending`.

Todo pasa por la capacidad de quien chatea.

## 5. Robustez sobre los originales

| Mejora | Cómo | Prueba |
| --- | --- | --- |
| Sobreventa de horarios | Bookings aparta con el estado `in-cart` y revisa conflictos, sin un candado que impida que dos pagos simultáneos tomen el último lugar. Se agrega un candado por producto, recurso y franja (INSERT IGNORE con token y caducidad) desde «añadir al carrito» hasta el pedido, y una segunda comprobación dentro del candado al crear el pedido. | Dos pagos simultáneos por el último lugar: uno entra y el otro recibe «ya no está disponible». |
| Tareas que se pierden | Bookings trae tres ganchos para reparar eventos de cron perdidos (`woocommerce_bookings_repair_missing_cron_events`). Se sustituyen por un **vigía** diario: reprograma lo que falta (recordatorio, completar, liberar preventa, enviar tarjeta), avisa de lo raro y nunca duplica. | Un caso por detección. Repetir el vigía no cambia nada. |
| Idempotencia del dinero y de lo emitido | Claves `_digitalisimo_key` buscadas dentro del candado antes de crear:<br>• una tarjeta por línea y unidad;<br>• un boleto por asistente;<br>• un pedido de saldo por cuota del plan;<br>• una liberación por preventa (se conserva la marca del original);<br>• un pedido hijo por oferta aceptada;<br>• un código por pedido. | Doble ejecución simultánea, reintento de Action Scheduler tras una muerte a la mitad y doble clic. |
| Saldo de tarjeta atómico | El canje descuenta con un UPDATE condicional (`saldo = saldo - x WHERE saldo >= x`) y una fila de actividad con clave única por pedido. El reembolso es simétrico. Nunca se lee, se resta en PHP y se escribe. | Dos pedidos simultáneos con la misma tarjeta y saldo para uno solo. |
| HPOS de verdad | Los originales mezclan `get_post_meta` y `update_post_meta` con pedidos: Pre-Orders 15 y 12, Add-Ons 23 y 7 (parte son productos), Deposits 7, Coupon Campaigns 11, y el rastreador de CSP con SQL sobre `wp_postmeta`. Todo acceso a pedidos pasa por la API de WooCommerce. Se declara `custom_order_tables` en todo, y `cart_checkout_blocks` sólo cuando cada módulo pasa su prueba de bloques. | Playground con HPOS encendido, apagado y con sincronización. |
| Pago de bloques | One Page Checkout y Bookings no lo soportan, y Deposits, Pre-Orders y Box Office no lo declaran. Cada módulo trae su extensión de la Store API (PHP) y su JS legible. Los datos CFDI usan la API de campos adicionales. Las reglas filtran pagos y envíos con los mismos filtros, que la Store API respeta. | Cada módulo, en pago clásico y de bloques. |
| Mismo sitio y copias | En una copia del sitio, un recordatorio de reserva, el envío de una tarjeta, un aviso de saldo o la liberación de una preventa le escribirían a clientes reales. Toda tarea que manda correos o crea pedidos pasa por `Digitalisimo_Same_Site` y por la identidad del sitio de Suscripciones (copia = retener y avisar al dueño). | `tests/same-site-guard.php` con la copia nueva, y una copia del sitio que no manda nada. |
| Envíos masivos | Box Office manda correos por boleto desde el cron, y la liberación de preventas va en lote. Todo va en tandas de Action Scheduler (grupo `digitalisimo-store`), con tope por pasada, candado global por tanda y reanudación. | Muerte a la mitad de una tanda, y nada se manda dos veces. |
| Detección frágil | One Page Checkout detecta el pago con un *backtrace*. El widget nuevo usa los ganchos públicos. | — |
| Multisitio | Datos y módulos por sitio. Activado en la red, cada sitio programa sus tareas y la red nunca recorre sitios en una petición web. Ajustes `sitio → red → de fábrica` con paridad. Gift Cards ya tenía código de red en su proceso de fondo, que se revisa. | Playground en red: dos sitios con módulos distintos, sin cruces. |
| PHP 7.4 a 8.5 | `Requires PHP: 7.4`. Sintaxis y pruebas en 7.4, 8.2 y 8.5. Se corrigen los avisos de 8.4 y 8.5 (parámetros anulables implícitos y propiedades dinámicas) en lo que se queda. | `validate.yml` y `release.yml`. |
| WooCommerce | `WC requires at least: 11.1`, como Suscripciones. Se prueba con 11.2.1 de `reference/`. | Playground. |
| Sin llamadas fuera | Ninguna petición saliente, salvo Skydropx y la pasarela que el dueño eligió. | La prueba estática y una captura de peticiones en Playground. |
| Desinstalar | Nunca borra datos (tablas, metas, reservas, saldos) salvo «Borrar datos de Tienda», con la palabra escrita y la lista de lo que se borra. | `tests/store-uninstall.php`. |
| Avisos y diseño | `Digitalisimo_Notices`, `digitalisimo-ui/` en las pantallas propias y «Salud del sitio». Lo urgente (copia detectada, saldos de tarjeta que no cuadran, tareas atascadas) también por correo al dueño. | `tests/admin-notices.php` y `tests/digitalisimo-ui.mjs` con la copia nueva. |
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
| D2 | **Catálogo público o privado** | **Privado y a mano** (como Hosting: fuera de los catálogos, de «Instalar todos» y de Migración, pero en el índice de la Release para su actualizador) hasta cerrar la fase 2 y probarlo en una tienda nuestra. Después, **al catálogo público sin «Instalar todos»**: sólo sirve a sitios con WooCommerce. A diferencia de Suscripciones, casi cualquier tienda de cliente usa algún módulo. |
| D3 | **Un plugin con módulos o varios plugins** | Uno, con módulos encendibles y **todos apagados de fábrica**. Una pantalla inicial pregunta cuáles encender. Trece plugins serían trece actualizadores y trece entradas en la Release. |
| D4 | **Compatibilidad** | Los datos iguales y los nombres de PHP propios (3.1). Cada módulo duerme mientras su original esté activo y ofrece el cambio en un clic, que no borra nada (3.2). |
| D5 | **Qué módulos van primero** | 1) Reglas de pago y envío + Factura CFDI. 2) Complementos + Códigos. 3) Ofertas y campañas. 4) Cobro diferido + Tarjetas de regalo. 5) Paquetes con Skydropx. 6) Reservas y hospedaje. 7) Boletos. Es el orden de la brecha del roadmap, con la factura adelantada porque es lo mexicano que nadie trae. |
| D6 | **Product Vendors** | **No por ahora.** Queda como fase 8 opcional. Si se hace, sin PayPal Payouts: comisiones registradas y pagos a vendedores por transferencia, registrados a mano. El cobro dividido de Mercado Pago (marketplace) mueve dinero de terceros, pide su autorización y se decide aparte. |
| D7 | **Timbrado con PAC** | **Fuera** hasta que lo apruebes. Cobra por factura. **No sé el precio vigente**: suele venderse por paquetes de timbres y se cotiza antes de cualquier alta. Mientras tanto, gratis: los datos validados, la ficha para copiar al facturador gratuito del SAT, la exportación para tu contador y adjuntar a mano el PDF y el XML. |
| D8 | **«Pagos automáticos» de Mercado Pago** | No es necesario para nada de este diseño. Habilitaría el cobro de un clic tras la compra, la preventa cobrada al liberar y el saldo automático sin Suscripciones. No tiene costo fijo conocido, pero pide autorización comercial. Pedirlo sólo si las ventas lo justifican. |
| D9 | **Google Calendar en reservas** | Fuera al inicio: el original depende de un servidor de Woo. Gratis: el enlace ICS (el cliente y el dueño lo agregan a su calendario). Más adelante, conexión con una app de Google del propio dueño (gratuita dentro de las cuotas de Google, sin intermediario). |
| D10 | **Tratamiento fiscal de anticipos y tarjetas de regalo** | Consultar a tu contador si la tarjeta lleva IVA al venderse o al canjearse, y cómo se factura el anticipo. El módulo deja las dos opciones configurables y no decide por ti. |
| D11 | **Recordatorios por WhatsApp o SMS** | No: cuestan por mensaje. Sólo correo. |
| D12 | **Arreglos futuros de los originales** | Igual que la D10 de Suscripciones. Los arreglos de seguridad que salgan en versiones nuevas sólo llegan si subes los ZIP nuevos a `reference/`, y eso pide renovar la suscripción de woocommerce.com, que **cuesta** (no sé el precio vigente). No es necesario para usar ni publicar el plugin. |
| D13 | **«Migrar a DIGITALÍSIMO» reemplaza las extensiones** | Sí, al final (fase 7): una fila por módulo en el mapa de reemplazos de Migración, que usa el clic de 3.2, con respaldo primero. |

## 7. Plan por fases

Cada fase va en su rama (`store/fase-N`) con la regla del repositorio: primero las pruebas que fallan, después el
código. Las fases que tocan dinero, saldos o datos de clientes (4, 6 y 8) llevan revisión crítica con
`revisor-critico` antes de publicar. Las demás llevan `revisor`. Ninguna prueba llama a Mercado Pago, a Skydropx ni a
un PAC de verdad.

| Fase | Contenido | Pruebas que fallan antes | Estimación | ¿Se publica algo útil? |
| --- | --- | --- | --- | --- |
| **0 · Plugin nuevo** | Carpeta, archivo principal, actualizador, registro de módulos con su pantalla, `COPYING`, `license.txt`, `NOTICES.md`, `DIGITALISIMO_CHANGES.md`, copias de `digitalisimo-ui/`, `Digitalisimo_Notices` y `Digitalisimo_Same_Site`, la prueba estática de marca y el módulo vacío de Elements. Los guiones de empaquetado pasan a un plugin más. Si la fase 0 de Suscripciones ya pasó de siete a una lista única, aquí sólo se agrega una fila. | `release-manifest` y `verify-release` con el plugin nuevo; el catálogo no lo ofrece (D2); `updater-real-folder`; copias idénticas; `store-vendor-static.mjs`. | 2 días (1 si Suscripciones ya hizo su fase 0) | No: sólo infraestructura. |
| **1 · Reglas + Factura** | `rules`: el motor de condiciones portado de CSP con las condiciones mexicanas (código postal por rangos, prefijos y listas pegadas; estado; zona de envío; «pide factura»; monto con o sin IVA), ocultar o mostrar pagos y envíos, bloquear destinos con motivo, depurador, Store API, importador de CSP y su herramienta MCP. `invoice`: campos, validación, catálogos, pago clásico y de bloques, pedido, correo, Mi cuenta, exportación, ficha para el facturador del SAT, privacidad y MCP. | Contra entrega oculto fuera del CP 64000–64999 y visible dentro; SPEI sólo desde $5 000; reglas en pago clásico y de bloques; importación de CSP con un original falso. RFC de física y de moral, genéricos, régimen que no corresponde, uso no permitido, CP inexistente, y los datos en el pedido con HPOS encendido y apagado. PHP 7.4, 8.2 y 8.5. | 7 a 9 días | **Sí, privado.** Es lo de más valor para México y se puede usar en nuestras tiendas en cuanto sale. |
| **2 · Complementos + Códigos** | `addons` portado (grupos globales, precios, Store API y edición en pedido). `codes`: código por pedido, imagen con tc-lib, correos, Mi cuenta, página de escaneo y lector de teclado propio. Widgets de Elements para la ficha y el escáner. | Precio con complementos en carrito, pedido e IVA; grupos globales; un código único por pedido aunque se guarde dos veces; escaneo que marca entrada una sola vez; adopción con originales falsos. | 7 a 9 días | Sí. Al cerrar esta fase se puede pasar al catálogo (D2). |
| **3 · Ofertas y campañas** | Oferta en el carrito (misma línea de pedido), oferta tras la compra con pedido hijo y su botón de pago, pago en una página (widget y shortcode alias), campañas de cupones y un informe por campaña y por oferta. | La oferta en el carrito entra en el mismo pedido con OXXO y con tarjeta; un hijo por aceptación aunque haya doble clic; el padre con ficha OXXO no cambia de monto; el alias `woocommerce_one_page_checkout` dibuja el widget. | 6 a 8 días | Sí. |
| **4 · Cobro diferido + Tarjetas de regalo** | `deferred`: anticipo, planes, saldo con enlace y recordatorios, preventa con «cobrar al pedir» o «pagar al liberar», liberación en lote y enganche con Suscripciones si está. `giftcards`: emisión al pagar, entrega programada, canje atómico, saldo en la cuenta, reembolso a la tarjeta, vencimiento y CSV. MCP de los dos. | Saldo pagado con OXXO (`on-hold` no libera nada; `processing` sí); un pedido de saldo por cuota con dos crons a la vez; liberación en lote cortada a la mitad; dos canjes simultáneos con saldo para uno; tarjeta no emitida con OXXO pendiente; copia del sitio que no manda tarjetas ni recordatorios. | 10 a 12 días, con dos rondas de `revisor-critico` | Sí. |
| **5 · Paquetes con Skydropx** | `packages`: la acción «dividir», el método por paquete, la envoltura de carrito temporal para Skydropx, el importador de ASP y `simulate`. | Dos paquetes cotizan cada uno sus artículos y no el carrito entero; sin envoltura no se ofrece Skydropx en un carrito dividido; importación de ASP con un original falso. | 3 a 4 días | Sí. |
| **6 · Reservas y hospedaje** | El núcleo de Bookings portado y recortado (sin Google, telemetría, v2 ni bloques), el modo hospedaje, el formulario de reserva propio (el JS de 250 KB reescrito), el calendario del escritorio, el candado por franja, los recordatorios por el vigía, el ICS, la confirmación manual con enlace y su MCP. | Último lugar con dos pagos simultáneos; apartado que caduca a los 60 minutos y con la ficha OXXO; entrada y salida con tarifas por fecha; adopción de reservas de un Bookings falso con sus tareas pendientes atendidas una vez; pago clásico y de bloques; red con dos sitios. | 14 a 18 días, con `revisor` y `revisor-critico` para la adopción | Sí. |
| **7 · Boletos y cierre** | `tickets` sobre `codes`: asistentes, campos, Mis boletos, contenido privado, correos en tandas y check-in. Las filas de Migración (D13). La red con paridad de ajustes. | Un boleto por asistente aunque el pedido se procese dos veces; correos en tandas que no se repiten; check-in de un código de otro sitio rechazado; Migración que reemplaza cada original con respaldo. | 4 a 6 días | Sí. Es la versión completa para ofrecer a clientes. |
| **8 · Vendedores (opcional)** | Sólo si el dueño lo pide (D6): taxonomía, roles, panel, comisiones con clave única por línea y pagos registrados a mano. | Comisión una sola vez por línea con reembolsos parciales; el vendedor no ve pedidos de otro; adopción de un Vendors falso. | 10 a 14 días, con `revisor-critico` | Sí, si se hace. |

En total son **53 a 68 días de trabajo** de la fase 0 a la 7, contando las revisiones, y **63 a 82** con la fase 8. En
calendario, unas 11 a 14 semanas si se trabaja una fase a la vez. Lo primero útil sale **al cerrar la fase 1**: reglas de
pago y envío más factura, en unos 9 a 11 días desde el arranque. La fase 0 puede empezar ya, y conviene hacerla después
de la fase 0 de Suscripciones, que generaliza los guiones de siete plugins.

Riesgos:

- **El formulario de reserva** es la pieza más grande que se reescribe. Mientras no esté, Reservas no sale. Por eso va
  en la fase 6.
- **Los catálogos del SAT cambian.** Se guardan con su fecha, y el vigía avisa cuando hay una versión nueva publicada en
  el repositorio.
- **Los originales no son públicos.** Los arreglos futuros dependen de D12.
- **Varias conversaciones tocan Elements.** El módulo `digitalisimo-store/` de Elements es nuevo, así que no pisa
  archivos de nadie.

## 8. Pendientes de verificar al empezar

- La API de campos adicionales del pago en WooCommerce 11.2.1: claves de meta que escribe, validación cruzada entre
  campos (régimen contra uso), visibilidad condicionada a «¿Requieres factura?», y cómo sale en correos y en el pedido.
  Fase 1.
- El algoritmo del dígito verificador del RFC contra RFC reales del dueño. Hasta comprobarlo, sólo avisa y no bloquea.
- Los ids de las pasarelas del plugin oficial de Mercado Pago 8.x en México (tarjeta, Checkout Pro, OXXO y otras en
  efectivo, SPEI si lo ofrece) para las condiciones de `rules`, y si el pedido trae la fecha de vencimiento de la ficha
  OXXO. Se lee su ZIP público sin activarlo.
- Si el widget «Añadir al carrito» de Elements llama a `woocommerce_before_add_to_cart_button` (4.1).
- Si la envoltura de carrito temporal de `Skydropx_Cart` sirve para el cotizador por paquete sin tocar la sesión del
  cliente (4.4).
- Qué recorta tc-lib-barcode sin romper QR y Code 128, para bajar su 1,6 MB.
- Si php-rrule sigue haciendo falta sin Google Calendar: el gestor de reglas de Bookings lo usa en
  `class-wc-product-booking-rule-manager.php:1570-1586`. Fase 6.
- Si algún sitio nuestro usa hoy alguna de las trece extensiones. Eso decide el orden de la adopción y si hace falta el
  alias REST `wc-bookings/v1`.
