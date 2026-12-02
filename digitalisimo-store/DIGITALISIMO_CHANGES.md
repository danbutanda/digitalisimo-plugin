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
