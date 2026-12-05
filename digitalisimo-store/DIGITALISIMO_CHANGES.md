# DIGITALÍSIMO Tienda · cambios

Aviso de modificación (GPL v3, §5a): qué se tomó de cada origen, qué se quitó, qué se cambió y desde qué fecha. Los
orígenes y sus avisos están en `NOTICES.md`; el diseño, en `docs/TIENDA.md` del repositorio.

## 1.0.0 (2026-11-30, sin publicar)

- Fase 0: plugin propio (`digitalisimo-store/digitalisimo-store.php`) con el actualizador compartido de DIGITALÍSIMO,
  el diseño compartido (`digitalisimo-ui/`), el ayudante de avisos y el candado «mismo sitio»; registro de módulos
  (todos apagados de fábrica), pantalla Digitalisimo → Tienda → Módulos y convivencia con los originales (el módulo
  duerme mientras su original está activo, cambio en un clic y activación del original interceptada).
- Fase 1: módulo «Reglas de pago y envío» escrito por DIGITALÍSIMO, sin código de Conditional Shipping and Payments:
  motor de condiciones propio (montos con o sin IVA, códigos postales por rangos, prefijos y listas pegadas, estado o
  país, zona de envío, categoría, producto, tipo de cliente, forma de pago y envío elegidos), ocultar o mostrar formas
  de pago y envíos, destinos bloqueados con mensaje, depurador, extensión de la Store API e importador de las reglas
  guardadas por el original (lee sus datos; no los cambia).
- Módulo «Suscripciones» (2026-12-01): derivado de WooCommerce Subscriptions 9.4.2 (© 2025 WooCommerce, GPL v3), traído
  de la rama `subscriptions/fase-1` a `modules/subscriptions/`. Sus propios avisos (`COPYING`, `license.txt`,
  `DIGITALISIMO_CHANGES.md` con qué se quitó y qué se cambió) están en esa carpeta. Apagado de fábrica; duerme con el
  original activo, y el cambio en un clic de Tienda usa sus mismos datos.

## Fase 2 (2026-12-01, versión al publicar)

- Módulo «Complementos de producto» (`modules/addons/`), escrito por DIGITALÍSIMO sin código de Product Add-Ons: campos
  extra con costo (elegir una opción, casillas, texto, cantidad, monto libre, fecha, archivo y título) por producto o en
  grupos para toda la tienda o por categoría; precio por pieza, una vez por renglón o porcentaje, con el IVA del
  producto; carrito, pago clásico y de bloques (Store API con `addons_configuration`), pedido, correos, Mi cuenta y
  «Pedir de nuevo». Usa los mismos datos del original (`_product_addons`, `_product_addons_exclude_global`,
  `global_product_addon` y, en el pedido, `_pao_ids` y `_pao_total`). Más robusto: el precio se vuelve a calcular con
  los campos de hoy al cargar el carrito (un precio viejo o manipulado no llega al pago), los montos que escribe el
  cliente no pueden ser negativos ni absurdos, y cada cambio de grupos o productos se puede deshacer.
- Módulo «Códigos QR por pedido» (`modules/codes/`), escrito por DIGITALÍSIMO sin código de Order Barcodes ni de sus
  bibliotecas: generador propio de QR (nivel M, versiones 1 a 10) y Code 128, PNG sin GD para los correos y SVG para la
  página; un código único por pedido en `_barcode_text` (el mismo dato del original) creado una sola vez con candado,
  entrada y salida en `_checked_in` registradas una sola vez, nada sin pagar, escáner para lector de teclado o cámara,
  imagen también por la dirección del original (`?wc_barcode=`) y el alias `[scan_barcode]`.
- Candado común `includes/class-lock.php` (INSERT IGNORE con token y caducidad).
- Revisión crítica (2026-12-01): lo guardado de complementos se lee sin recortar y al guardar nunca se pierde lo que el
  módulo no entiende (queda marcado «no compatible») ni las claves desconocidas; IDs únicos entre grupos; la ficha con
  IVA; los archivos subidos entran en exportar y borrar datos personales y se limpian los huérfanos de más de 7 días. El
  código del pedido no se copia a suscripciones ni renovaciones y sólo lo ve el dueño con sesión o con la clave del
  pedido; un código heredado que no se puede dibujar se muestra como texto.

## Fase 3 (2026-12-02, versión al publicar)

- Módulo «Ofertas» (`modules/offers/`), escrito por DIGITALÍSIMO sin código de los plugins de embudos: oferta en el
  carrito (un renglón del mismo pedido, en el pago clásico, en el de bloques por la Store API, con shortcode y widget) y
  oferta tras la compra (un pedido hijo con su propio pago; el pedido padre nunca cambia). Marca los renglones y los
  pedidos hijos con los mismos datos del original (`_wpfunnels_order_bump`, `_wpfunnels_order_bump_products`,
  `_wpfunnels_offer_*`). Más robusto: precio y piezas puestos por el servidor antes de cada total, un solo renglón o un
  solo hijo aunque haya doble clic (candado y clave padre:oferta), nunca un hijo de $0, sin acumular cupones de producto o
  porcentaje en una oferta con descuento, sin cobro con tarjeta guardada (el cliente paga el hijo con la forma de pago que
  quiera) y el hijo pendiente se cancela con su padre. El cambio en un clic trae, apagadas, las ofertas en el carrito
  guardadas por el original (`order-bump-settings`).
- Módulo «Pago en una página» (`modules/onepage/`), escrito sin código de One Page Checkout ni su iFrame Resizer: su
  shortcode `woocommerce_one_page_checkout` como alias (con sus atributos) y su meta `_wcopc`; la página de pago se
  detecta por sus datos y no con la pila de llamadas; el carrito sólo acepta los productos de la página.
- Módulo «Campañas de cupones» (`modules/campaigns/`), escrito sin código de Coupon Campaigns ni su `vendor/`: la misma
  taxonomía `coupon_campaign` y lo que el original anota al pagarse un pedido (`_coupons_processed`, la campaña en el
  pedido y los totales del cupón), más fechas, un límite de pedidos por campaña contado sin carreras y su informe; alias
  `[coupon_info]`.
- Revisión de dinero (2026-12-02): el renglón de la oferta trae su precio desde que se carga la sesión; el hijo guarda su
  clave al crearse; el uso de una campaña se guarda en seguida en el borrador del pago de bloques y se devuelve al borrarse
  el pedido; un producto que se vende de uno en uno no pasa de 1 pieza en el pago en una página.
- Hallazgos del ensayo con WooCommerce real: con un grupo de complementos opcionales para toda la tienda no se podía crear
  ninguna oferta (ahora sólo se rechazan productos con complementos obligatorios), y el informe contaba dos veces los
  pedidos hijos de las ofertas tras la compra.
- Revisión crítica (2026-12-02): el pedido hijo de la oferta tras la compra ya no usa `parent` (con las tablas propias de
  pedidos, borrar el padre borraba el hijo pagado); la oferta en el carrito va sin complementos; quién ve la oferta tras
  la compra sigue las reglas de la página de gracias de la tienda, con ventana de un día y sólo para pedidos posteriores a
  la oferta; sólo productos simples o variaciones (nada de suscripciones); el cambio en un clic desactiva todos los
  archivos del original y su botón pide confirmar; los usos de campaña de pendientes viejos se sueltan a las 72 horas o al vencer la ficha de Mercado Pago,
  la papelera sin HPOS los devuelve y un pago tardío que pasa el límite queda anotado; la página de pago en una página
  no se guarda en caché; un hijo a medias se limpia, el padre reembolsado cancela el hijo pendiente y el precio usa
  `get_price()` con sus filtros.
- Revisión 2 (2026-12-02): un hijo a medias de la misma oferta se espera o se repara en vez de dar la oferta por
  aceptada; el padre a la papelera o borrado cancela su hijo pendiente; en el carrito la oferta parte del precio
  guardado (los filtros de la tienda se aplican una sola vez); un producto que deja de ser ofertable deja de ofrecerse; el
  aviso del cambio en un clic mira todos los archivos del original para saber si está en la red.

## @NEXT_STORE@ (2026-12-04): simular no escribe

- Reglas de pago y envío: `restore` y `undo` respetan `dry_run` (`Rules::restore( $id, $dry_run )`,
  `Rules::undo( $change_id, $dry_run )` y `Rules\Api::run()`). Antes se ejecutaban aunque llegara `dry_run: true`: el
  Asistente simula cada cambio ANTES de enseñar su tarjeta, así que sacaba una regla de la papelera o deshacía un cambio
  sin que la persona hubiera confirmado, y por el MCP se saltaban el segundo paso (revisión crítica del 2026-12-04). La
  simulación de `undo` responde cómo quedaría la regla, sin guardarla ni marcar el cambio como deshecho.
- `Rules\Api::SIMULATES`: las acciones que escriben y respetan `dry_run`. DIGITALÍSIMO Elements la mira antes de mandar
  la simulación de `restore` o `undo` (a un Tienda anterior no se la manda).
- Las demás acciones que escriben (módulos, complementos, códigos, ofertas y campañas) ya simulaban sin escribir; ahora
  lo comprueba `tests/store-dry-run.php`, acción por acción, comparando el sitio entero antes y después.
