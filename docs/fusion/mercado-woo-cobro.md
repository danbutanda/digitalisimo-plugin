# Mercado: extensiones de WooCommerce para cobrar

> Estado: estudio del 2026-11-30, solo lectura de las copias de referencia (que no entran en Git), por patrones y no
> exhaustivo. Ningún fragmento de código de terceros se reproduce aquí: lo que hacen está descrito con palabras propias.
> Regla del dueño para todo lo que salga de este estudio: **nuestros plugins al 100 %, sin rastro visible de los
> orígenes**. Se puede partir de código GPL, pero el cliente nunca ve sus nombres, enlaces ni marcas (2026-11-30).

Cubre suscripciones (9.4.2), anticipos (2.4.8), preventas (2.3.8), tarjetas de regalo (2.11.1) y campañas de cupones
(1.2.43). Todos son GPL v3 y exigen WooCommerce 10.9 a 11.2. **Ninguno trae Mercado Pago, OXXO ni SPEI**: dependen de
pasarelas con pagos por referencia (tarjeta guardada) de otros proveedores, transferencia o cheque.

## Qué hace cada uno

**Suscripciones.** Producto con periodo (día, semana, mes, año), prueba gratis y cuota de alta, cambio de plan, ciclo
de estados (activa, en espera, pendiente, por cancelar, cancelada, expirada, cambiada), reintentos de cobro escalonados
(medio día, un día, dos, tres) que pasan la suscripción a «en espera» tras el primer fallo, 21 correos (renovación,
reintento, prueba por vencer, en espera…), informes de ingreso recurrente y retención, Mi cuenta con cambio de método
de pago, API REST y tareas en Action Scheduler.

**Anticipos.** Anticipo por porcentaje o monto fijo por producto, planes de pago con fechas, pedido de saldo programado,
recordatorios del saldo, exclusión de pasarelas y valores globales por defecto.

**Preventas.** Fecha de disponibilidad, cobro al pedir o al liberar (con la tarjeta guardada), cuota por preventa,
cuenta regresiva, cambio de fecha con aviso, liberación en lote y 14 correos.

**Tarjetas de regalo.** Código único con monto fijo o libre, vencimiento, entrega programada al destinatario con
mensaje, canje en el pago o saldo guardado en la cuenta, importación y exportación, actividad por tarjeta y recordatorio
de vencimiento.

**Campañas de cupones.** Agrupa cupones en campañas y reporta pedidos, ingreso y descuento de cada una.

## Brecha frente a lo nuestro

| Función | Estado | Dónde |
|---|---|---|
| Producto recurrente con ciclo de estados | En construcción | Plugin privado DIGITALÍSIMO Suscripciones, ramas `subscriptions/*` (derivado GPL, ver `docs/SUSCRIPCIONES.md`) |
| Renovación automática con Mercado Pago | A medias | Hosting renueva con enlace de pago; la renovación automática con Mercado Pago está en las ramas `hosting/suscripciones-mp-*` |
| Reintentos de cobro con correos | Falta | — |
| Anticipo y saldo, planes de pago | Falta | — |
| Preventa con cobro al liberar | Falta | — |
| Tarjeta de regalo y canje | Falta | Solo hay campo de cupón en carrito y pago |
| Campañas de cupones con informe | Falta | — |

## Qué conviene primero, para México

1. **Renovación recurrente con Mercado Pago y su ciclo de estados**, que ya está en curso. Lo que ningún plugin del
   mercado resuelve es justo lo mexicano: Mercado Pago, MXN e IVA.
2. **Reintentos con correos**: es lo que sostiene la retención.
3. **Anticipo con saldo por transferencia o SPEI y recordatorio**: útil para servicios y pedidos grandes.
4. **Tarjetas de regalo**: para temporadas (Buen Fin, Navidad).
5. Preventas y campañas de cupones, después. El cobro diferido automático solo funciona con tarjeta guardada: OXXO y SPEI
   no lo permiten.
