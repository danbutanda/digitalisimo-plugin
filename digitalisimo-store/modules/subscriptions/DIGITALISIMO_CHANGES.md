# DIGITALÍSIMO Suscripciones · cambios respecto de la versión base

Aviso de modificación (GPL v3, §5a). DIGITALÍSIMO Suscripciones es una obra derivada de **WooCommerce Subscriptions
9.4.2** (© 2025 WooCommerce, GPL v3). Este archivo dice qué se quitó, qué se cambió y desde qué fecha. El diseño completo
está en `docs/SUSCRIPCIONES.md` del repositorio. Cada archivo derivado que cambió lleva la línea «Modificado por
DIGITALÍSIMO, 2026-11-30» en su docblock.

La importación es reproducible: `scripts/subscriptions-import.sh` descomprime el ZIP original (que nunca se sube al
repositorio), quita lo de la lista, aplica los cambios mecánicos y el parche `scripts/subscriptions-import/digitalisimo.patch`
(los cambios a mano) y genera el mapa de clases. `scripts/subscriptions-import.sh check` comprueba que el árbol del plugin
es exactamente el que produce la importación.

## Dentro de DIGITALÍSIMO Tienda (2026-12-01, sin publicar)

Desde el 2026-12-01 es el módulo «Suscripciones» de DIGITALÍSIMO Tienda: vive en `digitalisimo-store/modules/subscriptions/`,
viene apagado de fábrica y se enciende en Digitalisimo → Tienda → Módulos. Ya no es un plugin aparte.

- El archivo principal propio pasa a ser `module.php` (lo carga Tienda); conserva el aviso de copyright del original y
  la licencia. Las copias compartidas (diseño, avisos, candado «mismo sitio» y actualizador) las trae Tienda.
- La convivencia con el original la reparte con Tienda: el aviso, el botón del cambio en un clic y el bloqueo del
  original en Plugins son de Tienda; aquí quedan reconocerlo antes de cargar una clase, saber si sus datos se pueden
  usar, contar las suscripciones vivas y confirmar las tareas programadas tras el cambio. En una red con el original
  activado en toda ella, el cambio exige el módulo encendido en cada sitio.
- La compatibilidad con HPOS y con el pago de bloques la declara Tienda.
- La traducción del JavaScript se nombra con su ruta dentro de Tienda (`modules/subscriptions/assets/...`).
- Apagar el módulo hace lo que hacía desactivar el plugin (borra `woocommerce_subscriptions_is_active` y regenera las
  direcciones de Mi cuenta); con suscripciones vivas pide confirmarlo.

## 1.0.0 (2026-11-30, sin publicar)

### Se quitó

- **All Products for Subscriptions**, **Regalos** y **Descargas por suscripción** (`includes/apfs`, `includes/gifting`,
  `includes/downloads` y sus plantillas, scripts y fuentes), la habilidad de suscripciones regaladas y las acciones
  masivas de planes. Con un plugin aparte de Regalos o de All Products, sus llamadas quedan con guarda.
- **PayPal Standard y Reference Transactions** (`includes/core/gateways/paypal`, `src/Internal/PayPal`, con el código de
  SkyVerge). `wcs_is_paypal_api_page()` se conserva.
- **Informes viejos** (flot, moment, jstz) y su caché.
- **API REST legacy, v1 y v2**; queda `wc/v3`. Los webhooks de esas versiones se sirven con v3.
- **Health Check** (`src/Internal/HealthCheck`, `includes/health-check`) y su borrador de privacidad.
- **Telemetría** (`src/Internal/Telemetry`, el rastreador de WooCommerce y `tracks.js`).
- **Ayudante, licencias y actualizaciones de woocommerce.com**: la cabecera `Woo:`, el estado de la cuenta de
  woocommerce.com en «Estado del sistema», las traducciones automáticas y la variante de la bandeja de entrada.
- **Enlaces** a la documentación, al soporte y al mercado del original (los textos quedan sin enlace) y la
  recomendación de pasarelas del mercado.
- **Datos de prueba por CLI** (`src/Internal/CLI`).
- **Avisos de actualización y pantallas «about»**.
- **Actualizaciones de datos de 1.2 a 8.5**: un sitio con datos del original anterior a 9.0 debe actualizar primero el
  original (aviso). Quedan la instalación nueva y las rutinas de 9.0.0 y 9.2.0 (sin la migración de All Products, la
  tabla de Descargas ni la migración de Regalos).
- **El disparador externo de la cola** (REST con token en la URL); la cola dedicada se queda, apagada de fábrica.
- **Los compilados de `build/` sin fuente** (GPL v3 §6) y **`vendor/`** (Composer y Jetpack Constants).
- **Capturas e imágenes** con la interfaz y el logotipo del original, `readme.txt`, `changelog.txt` y el `.pot`.

### Se cambió

- **Archivo principal propio** (`digitalisimo-subscriptions.php`): el del original pasa a ser
  `includes/class-wc-subscriptions.php` (sólo la clase `WC_Subscriptions`, con `$plugin_file` apuntando al propio).
  `WC_Subscriptions::$version` sigue informando la versión de compatibilidad, 9.4.2.
- **Convivencia con el original** (`includes/digitalisimo/class-coexistence.php`): con el original activo no se carga
  ninguna clase; aviso con el botón «Usar DIGITALÍSIMO Suscripciones» (comprueba datos de 9.0 o más, desactiva el original
  en su ámbito sin borrarlo y confirma las tareas pendientes). Con este plugin activo, el original no se deja activar
  desde Plugins.
- **Espacio de nombres** `Automattic\WooCommerce_Subscriptions` → `Digitalisimo\Subscriptions` y **dominio de texto**
  `woocommerce-subscriptions` → `digitalisimo-subscriptions`; «WooCommerce Subscriptions» → «DIGITALÍSIMO Suscripciones»
  en el código y las cadenas (los comentarios conservan la historia y los avisos de autor).
- **Cargador de clases**: un mapa propio (`includes/digitalisimo/classmap.php`) en lugar del de Composer;
  `Jetpack\Constants` → `defined()`/`constant()`.
- **Compatibilidad declarada** con HPOS (`custom_order_tables`) y con el carrito y el pago de bloques
  (`cart_checkout_blocks`), que el original no declaraba.
- **Pago de bloques**: `assets/digitalisimo/blocks.js` y `blocks.css`, JavaScript propio y legible (sin compilación), en
  lugar de `build/index.js`.
- **Ajustes**: el renderizador «moderno» experimental queda apagado (su JavaScript compilado no se distribuye) y el
  clásico usa `assets/digitalisimo/settings-classic.css`, hoja propia.
- **Renovación manual con cualquier método** (`includes/digitalisimo/class-manual-renewal.php`): el pedido de renovación
  se crea antes del vencimiento (30, 15 o 10 días), la suscripción sigue activa durante la gracia (7 o 5 días) y sólo un
  pedido pagado (procesando o completado) la renueva, adelantando las fechas desde el vencimiento una vez por ciclo.
  `WC_Subscriptions_Manager::prepare_renewal()` gana el filtro `digitalisimo_subscriptions_skip_prepare_renewal`;
  `WCS_Cart_Renewal` (enlace de pago y botón «Pagar» de Mi cuenta), `digitalisimo_subscriptions_renewal_order_payable`, para
  que el pedido anticipado se pague con la suscripción activa; y `WC_Subscriptions_Renewal_Order`,
  `digitalisimo_subscriptions_fail_subscription_for_order`, para que un pago fallido del pedido anticipado no suspenda
  antes del vencimiento. Con el pedido del ciclo pendiente no se ofrece «Renovar ahora»; un pedido de ciclo que ya no
  corresponde (la fecha cambió) se cancela, y si aun así se paga, o se paga dos veces un periodo, no se adelanta nada y se
  avisa al dueño (URGENTE) para reembolsar. En una copia del sitio (staging) o con la caché de otro sitio no se crean
  pedidos ni se mandan avisos.
- **«Registrar pago manual»** (`includes/digitalisimo/class-manual-payment.php`) en la pantalla de la suscripción y en la
  lista, con vista previa de las fechas y clave contra duplicados.
- **Endpoints de Mi cuenta** en sitios nuevos: `suscripciones` y `ver-suscripcion` (un sitio que venía del original
  conserva los suyos).
- **Habilidades (MCP)** de sólo lectura renombradas a `digitalisimo-subscriptions/*`.
- **Avisos** por el ayudante común de DIGITALÍSIMO (con la X) y pantalla «Suscripciones» en el menú Digitalisimo.
- **Traducción es_MX** propia en `languages/`.
- PayPal: `gateway_supports_subscriptions()` ya no da por buena la pasarela `paypal` de WooCommerce sin `supports`.

## Volver al WooCommerce Subscriptions original

Los datos son los mismos, pero lo propio de este plugin no lo entiende el original. Antes de volver:

1. **Pedidos anticipados pendientes.** El original sólo deja pagar un pedido de renovación con la suscripción en on-hold o
   pendiente: registra el pago de los que ya se cobraron («Registrar pago manual») o cancela los que sigan pendientes.
2. **Suscripciones en gracia** (activas con el vencimiento pasado y el pedido sin pagar): el original no tiene acción de
   cobro para esa fecha. Suspéndelas (on-hold) o registra su pago antes del cambio.
3. **Datos de 9.0 o 9.1.** Este plugin no corre las partes de 9.2.0 de Descargas y Regalos, así que deja
   `wcs_plugin_version` como estaba: el original las corre al volver.
4. **Sitio que empezó con este módulo.** Apagar el módulo ya borra la opción `woocommerce_subscriptions_is_active`,
   así el original corre su instalación (la tabla de Descargas) al activarse.
5. Apaga el módulo Suscripciones en Digitalisimo → Tienda → Módulos y activa el original (con el módulo encendido,
   Tienda no lo deja activar). Las metas `_digitalisimo_*` quedan sin uso y no estorban.
