# Mercado: embudos de venta y marketplace

> Estado: estudio del 2026-11-30, solo lectura de las copias de referencia (que no entran en Git), por patrones y no
> exhaustivo. Ningún fragmento de código de terceros se reproduce aquí. Regla del dueño: **nuestros plugins al 100 %,
> sin rastro visible de los orígenes** (2026-11-30).

Cubre un constructor de embudos (núcleo 3.13.9, Pro 2.10.4 y dos complementos: embudo global y cursos) y un
marketplace multivendedor en su versión de pago 5.3.7 (había dos copias de la de pago, 5.3.2 y 5.3.7; se estudió la
más reciente). El núcleo gratuito del marketplace no está en las copias de referencia, así que no se separa con
certeza qué es gratis y qué es de pago.

## Embudos

Un embudo es una secuencia de pasos (landing, pago, oferta tras la compra, oferta menor si la rechaza, gracias) unidos
en un lienzo visual. Lo que hace:

- **Para el comerciante:** lienzo de arrastrar y soltar, embudos de venta y de captación, plantillas, importar y
  exportar, asistente de IA y servidor MCP.
- **Para el cliente:** orden bump en el pago (un producto extra con una casilla), oferta tras la compra cobrada con un
  clic sobre la tarjeta guardada (crea un pedido hijo enlazado al principal), oferta menor si rechaza, descuento por
  tiempo limitado, tope de unidades.
- **Lógica:** rutas condicionales (si acepta, si rechaza, por total, por envío), A/B de pasos, un motor de
  automatización con disparadores, webhooks por evento.
- **Medición:** estadísticas por paso (vistas, aceptación, rechazo, ingreso).
- **Integraciones:** unos 18 servicios de correo y CRM, píxeles y constructores de página. Pagos con varias pasarelas
  internacionales; ninguna mexicana.

| Función | Estado | Dónde |
|---|---|---|
| Modelo de embudo y pasos | Falta | — |
| Lienzo visual | Falta | — |
| Plantillas de página de venta | A medias | Kit de ventas de Elements: 8 plantillas, sin pasos ni lógica |
| Orden bump | Falta | — |
| Oferta tras la compra con un clic y pedido hijo | Falta | «Ventas dirigidas» muestra productos en la ficha, no después de pagar |
| Rutas condicionales y A/B | Falta | Las condiciones de visualización no actúan sobre pedidos |
| Estadísticas por paso | A medias | El MCP de reportes de WooCommerce, sin desglose por paso |
| Correo y CRM | A medias | Las acciones de formularios ya cubren 7 servicios; faltan otros |
| Captación (opt-in) | Tiene | Formularios de Elements |

**Primero:** orden bump y oferta tras la compra (son lo que sube el ticket); después el modelo de embudo y pasos, que es
la base de todo lo demás; luego estadísticas por paso. La oferta con un clic exige tarjeta guardada: con Mercado Pago
hay que comprobar antes que su API lo permita.

## Marketplace

43 módulos activables: tienda y panel por vendedor; comisiones por vendedor, producto o categoría; saldo y retiros
programados (semanal a trimestral) con umbral; cobro dividido con varias pasarelas internacionales; planes de
suscripción para vendedores; cupones y descuentos por vendedor; aprobación de productos; reseñas por tienda, preguntas
y respuestas; verificación, insignias, personal de tienda, modo vacaciones; reembolsos por vendedor; 12 correos;
reportes por vendedor; cotizaciones, mayoreo, subastas y devoluciones.

| Función | Estado |
|---|---|
| Rol, tienda y panel de vendedor | Falta |
| Comisiones, saldo y retiros | Falta |
| Cobro dividido | Falta |
| Aprobación de productos, reseñas por tienda | Falta |
| Filtros, favoritos, vista rápida, muestras de color | Tiene (para un catálogo único) |

**Primero, solo si el dueño quiere marketplace:** comisión y saldo, rol y panel de vendedor, aprobación de productos,
reportes y correos. El cobro dividido va al final, porque mueve dinero real de terceros.
