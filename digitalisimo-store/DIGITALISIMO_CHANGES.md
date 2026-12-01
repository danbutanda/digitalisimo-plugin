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
