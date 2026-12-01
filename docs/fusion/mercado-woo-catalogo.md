# Mercado: extensiones de WooCommerce para catálogo, envío y operación

> Estado: estudio del 2026-11-30, solo lectura de las copias de referencia (que no entran en Git), por patrones y no
> exhaustivo. Ningún fragmento de código de terceros se reproduce aquí. Regla del dueño: **nuestros plugins al 100 %,
> sin rastro visible de los orígenes** (2026-11-30).

Cubre reservas (3.17.0) y su complemento de hospedaje (1.3.4), boletos de eventos (1.9.0), complementos de producto
(8.5.2), pago en una página (2.9.8), códigos de barras por pedido (2.1.3), multivendedor (2.6.3), envíos y pagos
condicionales (3.3.2) y paquetes de envío (1.2.4). Varios se apoyan entre sí: hospedaje usa reservas, reservas y
hospedaje usan los complementos de producto para el precio, y los boletos comparten lógica con los códigos por pedido.

## Qué hace cada uno

- **Reservas:** productos reservables por día, hora o noche; duración mínima y máxima; márgenes; recursos, personas y
  multiplicadores de precio; reglas de disponibilidad; bloqueo del horario durante el pago; confirmación manual;
  recordatorios y correos; calendario en Mi cuenta; exportación ICS y sincronización de calendario.
- **Hospedaje:** tarifas por noche o por fecha, entrada y salida en ficha, carrito y pedido.
- **Boletos:** cada producto es un tipo de boleto; un boleto por asistente con campos propios y código; «Mis boletos»
  imprimible; check-in desde el escritorio o una página de escaneo.
- **Complementos de producto:** casillas, listas, opción única, texto, cantidad, archivo y fecha, con precio fijo, por
  porcentaje o por cantidad; grupos globales reutilizables; edición en pedidos ya hechos; total actualizado en la ficha.
- **Pago en una página:** elegir, añadir y pagar en la misma vista, con tabla de productos o de precios.
- **Códigos por pedido:** código de barras o QR único por pedido, en el detalle y en los correos; escaneo para consultar,
  completar, registrar entrada o salida.
- **Multivendedor:** alta y aprobación de vendedores, roles, comisiones por vendedor, producto o variación, pagos a
  vendedores, panel del vendedor y reportes.
- **Envíos y pagos condicionales:** reglas que ocultan formas de pago, métodos y destinos de envío según subtotal,
  cantidad, rol, fecha, cupón, categoría, clase de envío, código postal, peso o atributos, con depurador.
- **Paquetes de envío:** divide el pedido en paquetes por reglas, cada uno con su método y su costo.

## Brecha frente a lo nuestro

| Función | Estado | Dónde |
|---|---|---|
| Reservas y hospedaje | Falta | — |
| Boletos por asistente con check-in | Falta | — |
| Complementos de producto con costo | Falta | Solo Hosting agrega datos al carrito, para dominios y hosting |
| Pago en una página | Falta | Hay widgets de carrito y de pago por separado |
| Código o QR por pedido y escaneo | Falta | Existe un widget QR genérico, no ligado al pedido |
| Multivendedor | Falta | — |
| Ocultar formas de pago o envíos por reglas | Falta | Ningún módulo propio filtra pasarelas ni tarifas |
| Dividir el pedido en paquetes | A medias | Skydropx cotiza, genera guías y rastrea, pero la barra de envío calcula un solo paquete |

**Lo nuestro que ellos no tienen:** Skydropx integrado (cotizar, guías y rastreo desde el MCP), 36 widgets de tienda
propios y el MCP de WooCommerce con simulación y «deshacer».

## Qué conviene primero, para México

1. **Envíos y pagos condicionales**: ocultar contra entrega donde no aplica, mostrar transferencia o SPEI desde cierto
   monto, limitar por estado o código postal. Esfuerzo medio, valor alto.
2. **Complementos de producto**: regalo, empaque, personalización, extras de restaurante o uniformes. Es la base de precio
   de reservas.
3. **Código o QR por pedido**: recoger en tienda y control de entrada; el QR ya existe y sirve luego para boletos.
4. **Reservas en versión mínima**: un recurso, duración fija, horario, confirmación manual y recordatorio por correo
   (un recordatorio por WhatsApp cuesta y se confirma antes con el dueño).
5. Paquetes de envío con Skydropx, pago en una página, boletos y hospedaje, en ese orden. Multivendedor solo si el dueño
   lo pide (ver `mercado-embudos-marketplace.md`).
