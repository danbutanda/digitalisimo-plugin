# DIGITALÍSIMO Suscripciones · diseño

Estado: **fases 0 y 1 implementadas** (2026-11-30, rama `subscriptions/fase-1`, sin publicar; informe en `/var/tmp/digi-wt/subscriptions-reports/INFORME-FASE-1.md`). Las fases 2 a 4 siguen en diseño.

**Desde el 2026-12-01 es el módulo «Suscripciones» de DIGITALÍSIMO Tienda** (decisión del dueño: Suscripciones no es un
plugin aparte; ver `docs/TIENDA.md` §2.3). El código vive en `digitalisimo-store/modules/subscriptions/`, viene apagado de
fábrica y se enciende en Digitalisimo → Tienda → Módulos. Lo que cambió respecto de lo que sigue está en §1.6; donde este
documento dice «el plugin» o «el archivo principal», léase «el módulo» y `module.php`. Lo que se decía de «privado e
instalación a mano» ya no aplica: va dentro de Tienda, que es pública.

Pedido del dueño del 2026-11-30: «Te subí el plugin WooCommerce Subscriptions a reference; créame otro plugin de
suscripciones con base en este, métele lo que ya tenemos avanzado, fusiónalos y hazme uno solo totalmente nuestro, más
robusto».

Fuentes leídas (sin ejecutar nada):

- `reference/woocommerce-subscriptions.zip`: WooCommerce Subscriptions 9.4.2 (en adelante **WCS**), GPL v3, descomprimido
  en `/var/tmp/digi-wt/wcs-ref/`. Está en `.gitignore` y no entra al repositorio tal cual.
- Lo nuestro: la renovación manual o automática con Mercado Pago de DIGITALÍSIMO Hosting. La versión publicada es la
  1.0.42 (`v2026.11.30.538`), y las rondas 4 y 5 de revisión siguen en las ramas `hosting/suscripciones-mp-3` y
  `hosting/suscripciones-mp-4`, que saldrán como 1.0.43: cuenta del plugin oficial, sin webhook, revisión cada hora y
  retención sin credenciales. El código está en `digitalisimo-hosting/includes/class-hosting-subscriptions.php`,
  `class-hosting-mercadopago.php`, `class-hosting-chargers.php` y `class-hosting-provisioning.php`. El aprendizaje de
  las cinco revisiones críticas está en `/var/tmp/digi-wt/hosting-suscripciones-reports/`.

## 0. En pocas líneas

- Se toma el código de WCS 9.4.2 (GPL v3), se queda su núcleo (unas 88 000 de sus 162 000 líneas PHP) y se quitan sus
  extensiones fusionadas, la telemetría, los enlaces a woocommerce.com, PayPal y las actualizaciones históricas.
- Su API pública se conserva **por dentro**: `wcs_*`, `WC_Subscription`, `shop_subscription`, los ganchos
  `woocommerce_subscription_*` y las metas. Así siguen funcionando las pasarelas que ya saben cobrar suscripciones, y los
  datos de un sitio que usaba WCS sirven tal cual, en las dos direcciones. Lo que se ve **por fuera** es todo
  DIGITALÍSIMO: nombre, textos en español, menús, correos y slugs públicos. Es la misma regla que sigue Elements con
  Elementor (D-1 de `docs/MARCA_PROPIA.md`).
- Si en el sitio está activo el WCS original, el plugin nuevo no carga nada. Se queda dormido con un aviso y un botón que
  hace el cambio en un clic: los datos son los mismos.
- Lo nuestro entra como **cobradores** detrás de una sola interfaz:
  - la renovación automática con Mercado Pago (preapproval sin plan, cuenta del plugin oficial, sin webhook, conciliación
    cada hora y cada día);
  - la renovación manual con cualquier método (OXXO, SPEI, transferencia, depósito), con el pedido creado **antes** del
    vencimiento y con gracia, que WCS no tiene;
  - «Registrar pago manual».

  Las 68 protecciones de las cinco revisiones se vuelven reglas del plugin, no de Hosting.
- Hosting deja de cobrar por su cuenta. Sus servicios (hosting y dominio) se vuelven suscripciones del plugin nuevo y
  Hosting se queda con lo técnico: Webuzo, registrador, freno de pérdida y precio del monitor. Una migración idempotente
  y reversible pasa los servicios de 1.0.41–1.0.43 **sin volver a pedir la tarjeta**, porque cada preapproval de Mercado
  Pago se adopta con su id y su referencia original.
- Plan en cinco fases (0 a 4), unos 30 a 36 días de trabajo con las revisiones. Lo primero útil se puede publicar al
  cerrar la fase 1: suscripciones con renovación manual por cualquier método. La fase 2 agrega Mercado Pago automático y
  la fase 3 pasa Hosting al plugin nuevo.

## 1. Licencia, marca y compatibilidad

### 1.1 Qué es WCS legalmente

La cabecera de `woocommerce-subscriptions.php` dice `License: GNU General Public License v3.0`, enlaza `gpl-3.0.html` y
lleva `Copyright: © 2025 WooCommerce`. Es GPL v3, sin «o posterior». Lo que lleva dentro de terceros:

- `vendor/automattic/jetpack-constants`, GPL-2.0-or-later, con su `LICENSE.txt`;
- el cargador de Composer, MIT, con su `vendor/composer/LICENSE`;
- un aviso «Copyright (c) 2013-2015, SkyVerge, Inc.» en `includes/core/gateways/paypal/includes/abstracts/abstract-wcs-sv-api-base.php`;
- una fuente de iconos de fontello, «Copyright (C) 2019 by original authors @ fontello.com», en `assets/fonts/fa-apfs.*`.

**El ZIP no trae el texto de la GPL** ni un archivo `LICENSE` propio. Tampoco trae ningún mecanismo de licencia o
actualización. La línea `Woo: 27147:6115e6d7e297b623a169fdcf5728b224` de la cabecera no la lee ningún código del ZIP: es
para el actualizador de woocommerce.com, que vive dentro de WooCommerce.

### 1.2 Qué nos obliga la GPL v3 y qué hacemos

| Obligación (GPL v3) | Qué hace el plugin nuevo |
| --- | --- |
| La obra derivada se distribuye bajo la GPL v3 (§5c) | Cabecera `License: GPL-3.0` y `License URI`. Nuestro código propio (lo que viene de Hosting) entra con la misma licencia. |
| Entregar el texto de la licencia (§4) | `COPYING` con el texto completo de la GPL v3 y `license.txt`, como Elements. |
| Conservar los avisos de copyright y de licencia (§4) | Se conserva `Copyright: © 2025 WooCommerce` en la cabecera, debajo del nuestro («Copyright © 2026 DIGITALÍSIMO. Basado en WooCommerce Subscriptions 9.4.2, © 2025 WooCommerce, GPL v3»). Si se queda `jetpack-constants`, se quedan su `LICENSE.txt` y el de Composer. El aviso de SkyVerge y la fuente de fontello salen con lo que se quita (PayPal y APFS). Nunca se borra un `@copyright` o `@author` de un archivo que se queda: las docblocks `@package WooCommerce Subscriptions` pueden cambiar de paquete, pero el aviso de autor se queda. |
| Avisos claros de modificación, con fecha (§5a) | `DIGITALISIMO_CHANGES.md` en la raíz del plugin, como `digitalisimo-elements/DIGITALISIMO_CHANGES.md`: versión base (9.4.2), qué se quitó, qué se cambió y desde qué fecha. Cada archivo modificado lleva una línea `Modificado por DIGITALÍSIMO, AAAA-MM-DD` en su docblock. |
| Fuente correspondiente de lo que se distribuye compilado (§6) | Los bundles de `build/` (`index.js`, `settings-ui.js`, `admin.js` y otros) están minificados y su fuente no viene en el ZIP, así que **no se distribuyen**. Lo que hagan falta (integración con el checkout de bloques, ajustes) se reescribe en JavaScript propio y legible con `wp.element`, sin compilación, como el Asistente de IA Tools. Los JS sin minificar de `assets/js/` sí pueden quedarse, porque son su propia fuente; los `.min.js` de terceros (moment, flot, jstz) salen con los informes viejos. |
| No añadir restricciones (§7, §10) | Sin claves de licencia, sin activación y sin bloqueo por dominio. |
| La GPL no da derechos de marca (§7e) | Ni «WooCommerce Subscriptions», ni el logotipo, ni capturas con su interfaz (`assets/images/*.png`, `woocommerce_subscriptions_logo.png`) en nada que se vea. «WooCommerce» sólo aparece donde es nominativo e inevitable: `Requires Plugins: woocommerce` y el aviso «Requiere WooCommerce». |

La GPL no impide redistribuir aunque la copia se haya obtenido con una suscripción de woocommerce.com. Lo que se pierde
son las actualizaciones y el soporte de woocommerce.com, que de todos modos no se usan (ver la decisión D10).

Hay que agregar una fila a `docs/third-party-licenses.md`: «WooCommerce Subscriptions 9.4.2 · derivado GPL v3 ·
mantener `COPYING`, `license.txt` y `DIGITALISIMO_CHANGES.md`».

### 1.3 Limpieza obligatoria

| Qué se quita | Dónde está en WCS |
| --- | --- |
| Telemetría | `src/Internal/Telemetry/` (unas 2 200 líneas), `includes/core/class-wc-subscriptions-tracker.php` (filtro `woocommerce_tracker_data`), `WC_Tracks_Events` en `includes/class-wc-subscriptions-plugin.php:55`, `src/Internal/HealthCheck/Tracks.php`, `assets/js/admin/tracks.js` y `WC_Tracks::record_event` en `includes/admin/class-wcs-admin-reports.php`. |
| Ayudante, licencias y actualizaciones de woocommerce.com | La cabecera `Woo:`; `WC_Helper` y `WC_Helper_Options::get( 'auth' )` en `includes/core/admin/class-wcs-admin-system-status.php:285-304`; el filtro `woocommerce_translations_updates_for_woocommerce-subscriptions` (traducciones automáticas de woocommerce.com) en el archivo principal; `includes/class-wcs-upgrade-notice-manager.php` y las pantallas «about» de `includes/core/upgrades/templates/`. |
| Enlaces a woocommerce.com, docs.woocommerce.com y developer.woocommerce.com | Unas 85 apariciones en 40 archivos PHP. Salen o pasan a nuestra ayuda. |
| Marca en textos | 373 archivos dicen «WooCommerce Subscriptions» (la mayoría en docblocks) y hay al menos 58 cadenas visibles con «WooCommerce». Toda cadena visible pasa a «Suscripciones» o «DIGITALÍSIMO Suscripciones». |
| Dominio de texto | `woocommerce-subscriptions` pasa a `digitalisimo-subscriptions`. WCS sólo trae el `.pot` (2 390 cadenas) y no trae español. Después del recorte quedan unas 1 500, que llevan su traducción es_MX en el plugin, revisada a mano y sin servicios de pago. |
| Espacio de nombres | `Automattic\WooCommerce_Subscriptions\Internal\*` (todo `@internal`) pasa a `Digitalisimo\Subscriptions\Internal\*`. Las clases globales públicas no cambian (ver 1.4). |
| Escritura en opciones de WooCommerce.com o del original | La opción de versión propia es `digitalisimo_subscriptions_version`. Las opciones `wcs_*` y `woocommerce_subscriptions_*`, que son datos y ajustes compartidos con el original, se conservan (ver 1.4). |

La regla se comprueba con una prueba estática nueva, `tests/subscriptions-vendor-static.mjs`, en el estilo de
`tests/elements-vendor-static.mjs`. Falla si el paquete:

- nombra woocommerce.com, woo.com, `WC_Tracks`, `WC_Helper`, `woocommerce_tracker_data` o `Woo:`;
- tiene «WooCommerce Subscriptions» en una cadena traducible;
- usa el espacio `Automattic\WooCommerce_Subscriptions`;
- lleva un `.min.js` sin su fuente.

Además, los dominios se agregan a `tests/playground/brand-audit/vendors.json`.

### 1.4 Compatibilidad: se conserva la API pública (recomendado)

Tres razones para conservarla:

- **Pasarelas.** Las pasarelas que cobran suscripciones lo hacen contra la API de WCS: miran `class_exists( 'WC_Subscriptions' )`
  y a veces `WC_Subscriptions::$version`, declaran `supports` (`subscriptions`, `subscription_cancellation`,
  `subscription_amount_changes`, `subscription_date_changes`, `gateway_scheduled_payments`, …) y escuchan
  `woocommerce_scheduled_subscription_payment_{gateway_id}`. Es el caso del plugin oficial de Mercado Pago 8.x
  (`src/Hooks/Subscriptions.php` y `CustomGateway`, que lo activan sólo con WCS presente), de Stripe y de PayPal
  Payments. Renombrar los rompería a todos.
- **Datos.** Un sitio que hoy usa WCS pasa al nuestro sin migrar nada, y puede volver al original si quisiera. Los
  pedidos tipo `shop_subscription` (en `wc_orders` con HPOS o en entradas), las metas `_billing_period` y `_schedule_*`,
  y las acciones programadas `woocommerce_scheduled_subscription_*` son los mismos.
- **Costo.** Renombrar 225 funciones `wcs_*` y 756 ganchos sería mucho trabajo, y una capa de alias sería deuda
  permanente.

Qué se conserva **por dentro**:

- las funciones `wcs_*`;
- las clases globales `WC_Subscription*` y `WCS_*` que usan terceros;
- el tipo `shop_subscription` y sus estados `wc-active`, `wc-on-hold`, `wc-pending-cancel`, etc.;
- las metas de suscripción, producto y pedido;
- los ganchos `woocommerce_subscription*`, `woocommerce_scheduled_subscription_*` y `wcs_*`;
- las opciones de ajustes;
- las rutas REST `wc/v3/subscriptions*`, que usan integraciones, el MCP de WooCommerce y aplicaciones;
- los tipos de producto `subscription` y `variable-subscription`.

`WC_Subscriptions::$version` informa la **versión de compatibilidad** (`9.4.2`), que es distinta de la nuestra
(`DIGITALISIMO_SUBSCRIPTIONS_VERSION`, empezando en 1.0.0), porque las pasarelas comparan contra la primera.

Qué se renombra **por fuera**:

- el nombre del plugin, sus menús, títulos, textos, correos y ayudas;
- las clases CSS nuevas;
- los endpoints de Mi cuenta: de fábrica `suscripciones` y `ver-suscripcion` en instalaciones nuevas, configurables como
  siempre. Un sitio que ya tenía `subscriptions` lo conserva para no romper enlaces;
- los handles de los scripts propios;
- la carpeta, el archivo principal y el dominio de texto.

Las rutas REST no salen en el índice con otra marca porque son de WooCommerce (`wc/v3`). Si algún día se quiere una ruta
propia, va como alias en `digitalisimo-subscriptions/v1`, nunca en lugar de la otra.

La alternativa, renombrar todo con una capa de alias opcional, rompe las pasarelas cada vez que el alias no esté
cargado, choca igual con el original y duplica la superficie. No se recomienda.

### 1.5 Convivencia con el WCS original

Como las clases se llaman igual, **nunca pueden cargarse los dos**: PHP daría el error «Cannot declare class».

- **Detección temprana.** El archivo principal, antes de cargar una sola clase, lee `active_plugins` y
  `active_sitewide_plugins` directo de la base, igual que `Plugin_Health` de Tools. Si encuentra un plugin cuyo archivo
  declara `Woo: 27147:` o se llama `woocommerce-subscriptions.php`, en cualquier carpeta, o si `class_exists( 'WC_Subscriptions', false )`
  ya es verdadero, **no carga nada**. Se queda dormido y sólo pone su aviso.
- **Orden de carga.** `digitalisimo-store/` (antes `digitalisimo-subscriptions/`) va antes que `woocommerce-subscriptions/` en el orden alfabético de
  `active_plugins`. Por eso, si alguien activa el original con el nuestro ya activo, el error lo daría el original al
  activarse. Para evitarlo:
  - en Plugins, el enlace «Activar» del original se cambia por el texto «Usa DIGITALÍSIMO Suscripciones (son los mismos
    datos)»;
  - `load-plugins.php` intercepta `action=activate` y `activate-selected` cuando incluyen el original y explican por qué
    no se activa;
  - por WP-CLI, `activate_plugin()` falla en su sandbox con el error de PHP, que WordPress ya captura: el original no
    queda activo y no se pierde nada.
- **El cambio en un clic** (la regla «Migrar hace todo»). Con el original activo, el aviso del nuestro ofrece «Usar
  DIGITALÍSIMO Suscripciones». Ese botón:
  1. comprueba que `wcs_plugin_version` sea 9.0 o más (si es menor, pide actualizar primero el original, porque las
     actualizaciones de datos anteriores a la 9.0 no se traen);
  2. desactiva el original en el mismo ámbito (sitio o red);
  3. deja una marca para que la siguiente petición cargue el nuestro;
  4. comprueba que las acciones `woocommerce_scheduled_subscription_*` pendientes las atienden ahora nuestros
     manejadores: son los mismos nombres, así que no se reprograma nada.

  No borra el original: queda inactivo.
- **De vuelta.** Si alguien desactiva el nuestro y activa el original, éste encuentra sus datos. Lo único nuestro que
  el original no entendería son las metas `_digitalisimo_*` (cobradores, retenciones), que se quedan sin uso, y la
  pasarela «Mercado Pago (renovación automática)». Sus suscripciones pasan a manuales, porque WCS marca como manual una
  suscripción cuya pasarela no existe. Nadie se queda cobrado dos veces, pero Mercado Pago **seguiría cobrando** sin
  que nadie concilie. Por eso, al desactivar el nuestro con preapprovals vivos:
  - la desactivación lo dice y pide confirmación;
  - el desinstalador nunca cancela nada en Mercado Pago;
  - el dueño recibe un correo URGENTE con la lista.

**Procedimiento de vuelta** (fase 1): los pasos están en `digitalisimo-store/modules/subscriptions/DIGITALISIMO_CHANGES.md`, sección
«Volver al WooCommerce Subscriptions original» (pedidos anticipados pendientes, suscripciones en gracia, datos de 9.0–9.1
y la opción `woocommerce_subscriptions_is_active`).

### 1.6 Dentro de DIGITALÍSIMO Tienda (2026-12-01)

- **Carpeta y arranque.** `digitalisimo-store/modules/subscriptions/`, con `module.php` en lugar del archivo principal.
  Conserva su `COPYING`, `license.txt` y `DIGITALISIMO_CHANGES.md`, y el aviso de copyright del original en la cabecera de
  `module.php`. El diseño compartido, los avisos, el candado «mismo sitio» y el actualizador son los de Tienda (eran
  copias idénticas). La importación (`scripts/subscriptions-import.sh`) escribe ahí y su `check` sigue pasando.
- **Apagado de fábrica.** Tienda carga `module.php` al cargarse (antes de `plugins_loaded`, como el original) sólo con el
  módulo encendido y el original inactivo. `module.php` vuelve a mirar el original (y `class_exists( 'WC_Subscriptions',
  false )`) antes de declarar nada; si está, devuelve `false` y Tienda no lo cuenta como cargado.
- **Convivencia.** El aviso de dormido, el botón del cambio en un clic y el bloqueo del original en Plugins (archivo,
  copia renombrada con `Woo: 27147:` y activación de varios) son los de Tienda (`Digitalisimo\Store\Originals`), con
  las mismas reglas de antes: datos de 9.0 a 9.4.2; con suscripciones vivas de PayPal Standard o Reference no se ofrece;
  Regalos, All Products for Subscriptions y Descargas se dicen y hay que aceptarlo; se desactiva el original en su
  ámbito sin borrarlo y queda la marca para confirmar las tareas programadas en la carga siguiente. En una red con el
  original activado en toda ella, sólo quien administra la red, confirmándolo, con Tienda y el módulo encendidos en cada
  sitio activo y con datos que el módulo puede usar en cada uno (antes se exigía el plugin activado en toda la red); con
  más de 500 sitios no se ofrece. Si el original sigue activo en otro ámbito, el cambio no se da por hecho.
- **Detenido.** Encendido y sin el original, el módulo sólo se carga con datos que puede usar (9.0 a 9.4.2 y sin
  suscripciones vivas de PayPal Standard o Reference), también si el original se desactivó a mano sin el botón. Si no,
  queda «detenido» con su motivo en el aviso, en Digitalisimo → Tienda → Módulos y en el MCP. Lo comprobado se recuerda
  por versión de datos (el motivo, diez minutos); encender el módulo lo vuelve a revisar.
- **Apagar el módulo** hace lo que hacía desactivar el plugin (borra `woocommerce_subscriptions_is_active` y regenera las
  direcciones de Mi cuenta) y, con suscripciones vivas, pide confirmarlo. Dormido no toca nada (esas opciones son del
  original). Desactivar Tienda hace lo mismo con sus módulos cargados, y Plugins pide confirmarlo si hay suscripciones
  vivas.
- **Puesta al día** (`Resume`, revisión crítica del 2026-12-01: nunca se cobra solo lo que el dueño no vio). Mientras el
  módulo está apagado, Action Scheduler da por fallidas las tareas que vencen sin quien las atienda. Tienda guarda la
  hora del apagado (al apagar el módulo o desactivar Tienda, también en toda la red) y, al volver, deja la marca con esa
  hora. Entonces, recorriendo por ID, se reprograman las fechas futuras con el programador del núcleo; un vencimiento
  pasado se pone al día (no cobra); un cobro automático que venció **dentro de la ventana del apagado y con menos de un
  periodo de atraso** se cobra (es lo que habría corrido). Cualquier otro cobro automático atrasado (primer encendido,
  tras el cambio en un clic, de antes del apagado o con más de un periodo) no se cobra: queda en una lista y el aviso le
  pregunta al dueño si cobrarlo con su forma de pago, mandar el pago con enlace (pasa a renovación manual, que admite
  todas las formas de pago) o dejarlo así. Las de renovación manual no se tocan ahí (su pedido con enlace lo programa el
  relleno, sin facturas repetidas) y un fin de prueba pasado no se repite.
  La ventana no vale (sólo se lista) si el original trabajó en medio: el cambio en un clic y despertar del dormido dejan
  la marca sin ventana, activar el original borra la hora del apagado, `woocommerce_subscriptions_is_active` puesta otra
  vez delata al original, y si se completó alguna tarea de suscripciones después del apagado tampoco. Apagar el módulo
  detenido (nunca trabajó) no deja hora, y salir de «detenido» deja la marca sin ventana. La decisión del dueño vale sólo
  para la lista que vio (huella en el enlace y en el nonce), no se ofrece mientras la revisión sigue y pide lo mismo que
  encender el módulo; «pago con enlace» sólo se ofrece con la renovación manual encendida y es para los ciclos
  siguientes también. Si la lista se llena (1000), al decidir se vuelve a revisar sin ventana. Riesgo heredado del
  original: si WooCommerce (y con él Action Scheduler) se apaga, las tareas quedan pendientes y corren al volver.
  Revisión final (2026-12-01): salir de «detenido» deja siempre la marca sin ventana (también si había una vieja con
  ventana); la hora del apagado depende del estado del sitio, no de lo cargado en la petición (en una red, un sitio
  detenido no la recibe); activar el original deja sin ventana una marca pendiente; sólo anulan la ventana las tareas
  completadas entre el apagado y el reencendido (no las del propio módulo después); una suscripción atrasada no pasa por
  `update_status()`, así una revisión nueva no cancela un cobro ya aprobado; los avisos, el cambio en un clic y la salida
  por PayPal piden `activate_plugins` o `manage_options`, como encender; la salida por PayPal limpia la caché de pedidos y
  sólo corre si el módulo sigue detenido por PayPal.
- **PayPal y la salida de «detenido».** El conteo de PayPal deja fuera las suscripciones de renovación manual (sólo
  guardan el método con que se pagaron). Con PayPal automático vivo, el aviso de «detenido» ofrece la salida sin editar la
  base: confirmado que se cancelaron en PayPal, pasan a renovación manual con enlace.
- **Permisos.** Encender o apagar Suscripciones pide poder activar plugins o administrar el sitio (es como activar un
  plugin), en la pantalla y en el MCP; el resto de los módulos, administrar la tienda.
- **El plugin aparte** `digitalisimo-subscriptions` (si alguien lo instaló a mano) cuenta como original: el módulo duerme,
  Tienda no carga su clase de convivencia encima de la del plugin aparte, y el cambio en un clic lo desactiva.
- **Copia renombrada:** Tienda lee la cabecera `Woo:` de todos los plugins activos (guardada mientras no cambie la lista
  de activos), en cualquier carpeta.
- **Compatibilidad declarada** con HPOS y el pago de bloques: la declara Tienda (WooCommerce sólo acepta el archivo de un
  plugin).
- **Se queda igual:** el dominio de texto `digitalisimo-subscriptions` (su traducción es_MX revisada a mano está en
  `languages/` del módulo; cambiarlo obligaría a rehacerla), la API `wcs_*` por dentro, las habilidades
  `digitalisimo-subscriptions/*`, las opciones y metas, la pantalla Digitalisimo → Suscripciones y su prueba estática
  (`tests/subscriptions-vendor-static.mjs`, que ahora lee los dominios de `storeHosts`). La traducción del JavaScript se
  nombra con su ruta dentro de Tienda (`modules/subscriptions/assets/digitalisimo/blocks.js`), que es la que WordPress usa
  para buscarla.
- **Empaquetado.** No hay paquete `digitalisimo-subscriptions`: viaja dentro del ZIP de Tienda (el octavo plugin). El
  trabajo PHP 8.5 de los workflows cubre Tienda entera.

## 2. Mapa de WCS 9.4.2

Tamaños medidos con `wc -l` sobre `/var/tmp/digi-wt/wcs-ref/woocommerce-subscriptions/`. En total hay **161 700 líneas
PHP** en 764 archivos: `includes/` 126 200, `src/` 23 500, `templates/` 6 500 y `vendor/` 5 300.

| Subsistema | Dónde | Líneas | Decisión |
| --- | --- | ---: | --- |
| Objeto suscripción, estados, fechas y funciones `wcs_*` | `includes/core/class-wc-subscription.php`, `wcs-functions.php`, `wcs-time-functions.php`, `wcs-order-functions.php`, `wcs-renewal-functions.php` y otros | ~9 500 | **Queda.** Es la API. |
| Tipo de pedido y almacenes (CPT y HPOS) | `includes/core/data-stores/` (incluye `class-wcs-orders-table-subscription-data-store.php`) | 3 544 | **Queda** sin cambios de formato. Se agrega la declaración de compatibilidad `cart_checkout_blocks`, que WCS no declara. |
| Producto suscripción y variable | `class-wc-subscriptions-product.php`, `class-wc-product-subscription*.php`, `wcs-product-functions.php` | ~2 900 | **Queda.** |
| Carrito, checkout, validador y renovación por carrito | `class-wc-subscriptions-cart.php`, `class-wcs-cart-renewal.php`, `class-wc-subscriptions-checkout.php`, `class-wc-subscriptions-cart-validator.php` | ~6 900 | **Queda.** Es lo más delicado de WCS y no se reescribe. |
| Store API y bloques | `class-wc-subscriptions-extend-store-endpoint.php`, `class-wcs-blocks-integration.php` y `build/index.js` | ~930 + JS | **El PHP queda; el JS se reescribe** sin minificar (ver 1.2). |
| Gestor, renovaciones y Action Scheduler | `class-wc-subscriptions-manager.php`, `class-wcs-action-scheduler.php`, `class-wc-subscriptions-renewal-order.php`, `includes/gateways/` | ~3 800 | **Queda, con cambios de robustez** (ver 4): candado e idempotencia en todo el camino del cobro y renovación manual anticipada. |
| Pasarelas (soporte genérico) | `includes/core/gateways/class-wc-subscriptions-core-payment-gateways.php` | 405 | **Queda.** Es por donde entran nuestros cobradores. |
| PayPal Standard y Reference Transactions | `includes/core/gateways/paypal/` y `src/Internal/PayPal/` | 7 164 | **Fuera.** No se usa en México y trae el código de SkyVerge. Las suscripciones viejas de PayPal Standard en un sitio que venga de WCS quedan manuales y con aviso (ver D5). |
| Reintentos | `includes/payment-retry/` (tabla `wcs_payment_retries`, reglas de 12, 12, 24, 48 y 72 h) | 2 845 | **Queda.** Sólo aplica a cobradores que dispara la tienda. Con Mercado Pago, los reintentos los hace Mercado Pago (hasta 4 en 10 días) y nosotros sólo los vigilamos. |
| Cambio de plan con prorrateo | `includes/switching/` | 5 270 | **Queda** (ver D5): sirve para subir o bajar de plan de hosting. |
| Renovación anticipada | `includes/early-renewal/` (usa `Subscription_Lock`) | 1 505 | **Queda.** Sirve a quien paga en efectivo antes de tiempo. |
| Sincronización de fechas | `class-wc-subscriptions-synchroniser.php` | 1 970 | **Queda, apagada de fábrica** como en WCS: está entrelazada con el carrito y quitarla cuesta más que dejarla. |
| Cupones recurrentes y límites | `class-wc-subscriptions-coupon.php`, `class-wcs-limited-recurring-coupon-manager.php`, `class-wcs-limiter.php` | ~2 800 | **Queda.** |
| Resuscripción y cambio de método de pago | `class-wcs-cart-resubscribe.php`, `class-wc-subscriptions-change-payment-gateway.php` | ~1 430 | **Queda.** El cambio de tarjeta de Mercado Pago entra por aquí. |
| Mi cuenta | `class-wcs-query.php`, `class-wcs-my-account-*.php`, `class-wcs-user-change-status-handler.php` y `templates/myaccount/` | ~1 300 + 670 | **Queda, con textos y marca propios.** |
| Correos | `includes/core/emails/` (19 clases), avisos previos (`class-wcs-action-scheduler-customer-notifications.php`) y `templates/emails/` | ~5 650 | **Quedan, en español y sin marca.** Se agregan los correos al dueño (URGENTE) de los cobradores. |
| Administración (pantallas, cajas, lista, estado del sistema) | `includes/core/admin/` e `includes/admin/` (sin informes) | ~8 500 | **Queda, recortada:** sin el estado de la cuenta de woocommerce.com, sin «about» y con `digitalisimo-ui/`. |
| Informes viejos (flot, moment, jstz) | `includes/admin/reports/` y `class-wcs-admin-reports.php` | 5 533 | **Fuera; se reescribe pequeño** en la fase 4: activas, por vencer, retenidas, ingreso recurrente mensual y fallidas, en una sola pantalla. |
| REST | `includes/api/` (v3, más `legacy/`, `v1/` y `v2/`) | 3 917 | **Queda v3** (`class-wc-rest-subscriptions-controller.php` y ajustes). **Salen** `legacy/`, `v1/` y `v2/` (unas 2 400 líneas). |
| Abilities (MCP) | `src/Internal/Abilities/` (siete de sólo lectura) | 1 628 | **Queda, renombrada** a `digitalisimo-subscriptions/*`, de sólo lectura. Encaja con el MCP de Elements. |
| Health Check | `src/Internal/HealthCheck/` e `includes/health-check/` (3 tablas propias) | 11 230 | **Se reescribe pequeño** (unas 1 500 líneas) como «vigía» (ver 4). Detecta suscripciones sin acción programada y renovaciones cobradas sin aplicar, sin tablas nuevas. |
| Cola dedicada y disparador externo | `src/Internal/Queue_Management/` (REST `wc/v3/subscriptions/job-queue?wcs_token=`) | 1 975 | **Queda la cola dedicada**, apagada de fábrica. **Sale el disparador externo**, porque es una superficie pública con token en la URL. |
| Candado por suscripción | `src/Internal/Concurrency/Subscription_Lock.php` (INSERT IGNORE con token y caducidad) | 289 | **Queda y se usa en todo el camino del cobro.** WCS sólo lo usa en la renovación anticipada. |
| Sitio duplicado (staging) | `includes/core/class-wcs-staging.php` (opción `wc_subscriptions_siteurl`) | 290 | **Se reescribe** con la identidad de sitio de Hosting (ver 3.5). |
| Privacidad | `includes/core/privacy/` | 1 092 | **Queda.** |
| Datos de prueba por CLI | `src/Internal/CLI/` | 1 633 | **Fuera** del paquete. Puede servir de idea para los fixtures de las pruebas. |
| Telemetría | `src/Internal/Telemetry/` y `class-wc-subscriptions-tracker.php` | 2 563 | **Fuera** (ver 1.3). |
| Actualizaciones históricas (1.2 a 9.2) y migradores de reintentos | `includes/core/upgrades/` y `includes/payment-retry/*migrator*` | 7 455 | **Fuera, salvo** las de 9.0.0 y 9.2.0. Si un sitio trae WCS anterior a la 9.0, se le pide actualizarlo primero (ver 1.5). |
| Funciones obsoletas | `includes/core/deprecated/`, `includes/deprecated/` y `wcs-deprecated-functions.php` | 1 399 | **Quedan** las que todavía llaman las pasarelas conocidas (se revisan Stripe, PayPal Payments y Mercado Pago 8.x). Las demás salen. |
| All Products for Subscriptions (planes en cualquier producto) | `includes/apfs/` y `templates/apfs/` (incluye la fuente fontello) | 17 515 | **Fuera** (ver D5). |
| Regalos | `includes/gifting/` y `templates/gifting/` | 9 603 | **Fuera.** |
| Descargas por suscripción | `includes/downloads/` (tabla propia) | 2 033 | **Fuera.** |

Queda un núcleo de **unas 88 000 líneas** de WCS más lo propio: cobradores, protecciones, vigía, informes y migración,
que se estiman en 8 000 a 10 000 líneas.

Cuatro comportamientos de WCS que el diseño cambia, todos verificados en el código:

1. **Manual = suspendida el día del vencimiento.** `WC_Subscriptions_Manager::process_renewal()` (línea 138) pone la
   suscripción en `on-hold` y recién entonces crea el pedido de renovación. No hay gracia ni pedido anticipado, y quien
   paga en OXXO no alcanza a pagar.
2. **`gateway_scheduled_payments`.** Si la pasarela programa sus propios cobros, que es el caso de Preapproval y de
   PayPal Standard, WCS no hace nada en la fecha de cobro: espera a que la pasarela avise. Nada vigila si el aviso nunca
   llega. Lo nuestro (conciliación, retención y caída a manual) llena ese hueco.
3. **Candado.** `Subscription_Lock` sólo protege la renovación anticipada. En el cobro programado se confía en
   `as_next_scheduled_action` y en que la pasarela omita un pedido ya pagado.
4. **Copias.** `WCS_Staging` compara host y ruta (sin puerto), vuelve manuales las suscripciones de la copia y calla los
   correos. Pero cuando la copia se confirma como «sitio nuevo», no impide que actúe sobre la pasarela real.

## 3. Fusión con lo nuestro

### 3.1 Modelo

- **La suscripción es el registro de cobro.** Un `shop_subscription` por lo que se cobra junto: precio, periodo, fechas,
  método y pedidos relacionados.
- **El cobrador decide quién cobra cada periodo.** Es la interfaz `Digitalisimo_Hosting_Charger` de
  `class-hosting-chargers.php`, generalizada a `Digitalisimo\Subscriptions\Charger`:

  `id()`, `store_driven()`, `enroll()`, `change_card()`, `cancel()`, `set_amount()`, `reschedule()`, `pause()`,
  `resume()`, `charge()`

  Todos devuelven `kind` = `ok`, `net`, `auth`, `api`, `data` o `config`, como ahora. Cada cobrador se registra como
  pasarela de WooCommerce y declara sus `supports`. Así la API de WCS lo trata igual que a Stripe.

| Cobrador | Pasarela (`payment_method`) | Quién dispara el cobro | Estado |
| --- | --- | --- | --- |
| Manual (cualquier método) | ninguna: `requires_manual_renewal` | El cliente paga el pedido de renovación con cualquier pasarela del sitio (tarjeta, OXXO, SPEI, transferencia, depósito o saldo) | Fase 1 |
| Mercado Pago, renovación automática | `digitalisimo_mp_auto`, **el mismo id que ya usan los pedidos de Hosting** | Mercado Pago (preapproval sin plan): `supports` incluye `gateway_scheduled_payments`, `subscription_cancellation`, `subscription_suspension`, `subscription_reactivation`, `subscription_amount_changes`, `subscription_date_changes` y `subscription_payment_method_change_customer` | Fase 2 |
| Pagos automáticos de Mercado Pago (`/v1/orders`, sin CVV) | — | La tienda | **No se implementa** (ver D8). Si Mercado Pago aprueba la cuenta, se usa el soporte nativo del plugin oficial 8.x, que funciona gracias a 1.4. La clase `Charger_Automatic` de Hosting, cerrada con `VERIFIED = false`, no se trae. |
| Cualquier pasarela con soporte de WCS (Stripe, PayPal Payments, Mercado Pago oficial aprobado) | la suya | La tienda, por `woocommerce_scheduled_subscription_payment_{id}` | Funciona desde la fase 1, sin código nuestro |

### 3.2 El cobrador de Mercado Pago (desde Hosting, generalizado)

Se trae tal como quedó tras la ronda 5, cambiando «servicio y parte» por «suscripción».

- **Cuenta.** Por orden: las constantes de `wp-config.php` (`DIGITALISIMO_MP_ACCESS_TOKEN`, `DIGITALISIMO_MP_PUBLIC_KEY`,
  `DIGITALISIMO_MP_TEST_*` y el secreto opcional del webhook); después el plugin oficial activo (también en la red),
  leído en cada uso de `_mp_access_token_prod` / `_mp_public_key_prod` o `_test`, con su modo en
  `checkbox_checkout_test_mode` (valores leídos de la 6.x a la 8.10.4); por último las credenciales propias cifradas.
  Nunca se copian ni se muestran, y al navegador sólo va la clave pública. Los ajustes dicen «Usando la cuenta del
  plugin de Mercado Pago (producción · México)» y avisan si el país de la cuenta cobra en otra moneda.
- **Alta.**
  - El cliente autoriza su tarjeta una vez, en Mi cuenta → Suscripciones → «Activar renovación automática». Usa los
    campos seguros de MercadoPago.js, y al servidor sólo llega un token de un solo uso. Entra por el flujo de cambio de
    método de WCS (`woocommerce_subscription_payment_method_updated_to_digitalisimo_mp_auto`).
  - Se crea un `POST /preapproval` sin plan por suscripción, con `external_reference` = `dsu-{clave del sitio}-{id}`.
  - El primer cobro va siempre en el futuro: N días antes del siguiente vencimiento (12 en anual, 3 en mensual, como en
    Hosting).
  - El monto es el total recurrente con impuestos.
  - Para periodos de 24 y 36 meses se cobra cada año a la tarifa anual hasta verificar en sandbox esas frecuencias.
- **Sin webhook.** `POST /preapproval` no acepta `notification_url`. Se concilia por la API:
  - cada hora, las suscripciones cerca de su cobro y las pendientes, con un tope de 40 por pasada y un inicio que rota;
  - una vez al día, todas.

  Si hay secreto, el webhook firmado se usa (HMAC-SHA256, ±10 min, `ts` en segundos o milisegundos). Las tareas van en
  Action Scheduler, grupo `digitalisimo-subscriptions`.
- **Cada cobro aprobado.** Se reclama de forma atómica (opción con INSERT IGNORE por id de cuota). Después se confirma
  con `GET /v1/payments/{id}` (estado, moneda, modo, cobrador y referencia), se crea el pedido de renovación con
  `wcs_create_renewal_order()`, `payment_method = digitalisimo_mp_auto` y el número de pago, y se marca con
  `payment_complete()`. Con eso WCS adelanta las fechas y dispara `woocommerce_subscription_renewal_payment_complete`.
  Las cuotas acumuladas se aplican de una en una por pasada, la más vieja primero.
- **Fallos.** Si Mercado Pago agota sus reintentos, ese periodo **cae a manual**:
  - el pedido de renovación queda con enlace de pago;
  - la gracia cuenta desde ese momento;
  - la suscripción sigue activa hasta que venza la gracia.

  Si Mercado Pago pausa la suscripción, se muestra como «automática en pausa». Si la cancela, pasa a manual y avisa al
  cliente y al dueño.

### 3.3 Renovación manual con cualquier método (mejora sobre WCS)

- **Pedido anticipado.** El pedido de renovación se crea **antes** del vencimiento: de fábrica 30 días en anual, 15 en
  semestral y 10 en mensual. Es configurable por periodo y por producto, con un filtro para Hosting. Así OXXO, SPEI y la
  transferencia alcanzan.
- **Avisos.** Primer aviso con el enlace al crear el pedido, otro a 7 días y otro el día del vencimiento. Son los correos
  de WCS (`customer-renewal-invoice` y avisos previos), en español.
- **Estados.** La suscripción sigue `active` hasta `vencimiento + gracia` (de fábrica 5 días en mensual y 7 en anual).
  Después pasa a `on-hold`, que es la «suspensión» que oyen los demás módulos. Pagar el pedido la reactiva y adelanta las
  fechas desde el vencimiento, no desde la fecha de pago. Ése es el comportamiento de WCS con `next_payment`.
- **Pagos fuera de línea.** Un pedido `on-hold` de OXXO o de transferencia no reactiva nada. Sólo `processing` o
  `completed` cuentan como pagados, con la misma regla que `Digitalisimo_Hosting_Provisioning` aplica para aprovisionar.
- **Riesgo conocido.** Si el cliente paga una ficha OXXO ya generada del mismo periodo después de haber pagado de otra
  forma, quedan dos periodos pagados. Se detecta, se avisa al dueño para que reembolse, y nunca se adelantan dos periodos
  solos.

### 3.4 «Registrar pago manual»

Viene de Hosting 1.0.38 (`manual_payment()` con sus claves contra duplicados) y pasa a ser genérico, en la pantalla de la
suscripción y en la lista: «Registrar pago manual (efectivo, transferencia, depósito)».

- Pide monto, fecha, referencia y cuántos periodos cubre. Muestra una vista previa de las fechas nuevas, como
  `manual_preview()`.
- Crea un pedido de renovación con el método «Pago manual» y lo marca pagado.
- La clave contra duplicados es `suscripción | fecha | monto | referencia`: dos clics no crean dos pedidos.
- Si la suscripción es automática, mueve el siguiente cobro en Mercado Pago (`PUT start_date`, comprobado con `GET`). Si
  Mercado Pago no lo acepta, la pausa hasta esa fecha.
- Un cobro de Mercado Pago de un periodo ya pagado así **no se reembolsa solo** si el pago manual se registró durante una
  retención: se avisa al dueño para que decida. Ésa es la regla de la ronda 4.

### 3.5 Las protecciones de las cinco revisiones, como reglas del plugin

Las 68 protecciones del destilado de las cinco revisiones (INFORME.md y REVISION-FINAL 1 a 5) pasan a ser reglas del
plugin, de cualquier suscripción. Las pruebas `tests/hosting-subscriptions.php` (291 comprobaciones en la ronda 5) se
portan a `tests/subscriptions-mercadopago.php`, con el mismo doble de Mercado Pago (`tests/fixtures/hosting-mercadopago.php`
pasa a ser compartido).

| Tema | Regla en el plugin nuevo |
| --- | --- |
| Identidad del sitio | La identidad es el host sin esquema ni «www», más el puerto si no es 80 o 443, más la ruta normalizada. La clave es `md5` de 6 hexadecimales. Cada referencia externa la lleva (`dsu-{clave}-{id}`) y cada suscripción guarda la referencia con que nació (los cobros se aplican contra ésa). Las claves viejas de Hosting (`dhs-…` y la `legacy_key()` de 1.0.41) se aceptan siempre. Sustituye a `WCS_Staging`. |
| Mudanzas y copias | Si la dirección cambia con suscripciones automáticas vivas, todo se **retiene**: ni enlaces de pago, ni caída a manual, ni suspensión, ni reembolsos, ni cancelaciones, ni cambios de monto. El dueño recibe un correo URGENTE diario («si es una copia, quita aquí el access token»). Confirmar la mudanza exige escribir la dirección nueva y concilia en cola. «Esta instalación es una copia» sólo se acepta con la dirección cambiada, mantiene la retención y se nombra en el escritorio. Una copia confirmada sólo adopta una suscripción por clave histórica si coinciden el dominio y el correo. Cancelar desde una copia pide una segunda confirmación (409 en la REST). Mi cuenta sigue permitiendo cancelar. |
| Consultas fallidas o a medias | Un 401, 404, 5xx, 429, fallo de red o dato raro **nunca** se interpreta como «no llegó el cobro». La suscripción se retiene (sin enlace ni suspensión), el problema se anota en la suscripción y el dueño recibe aviso a los 2 días, URGENTE a los 15 y semanal después de 30. Sólo un 401 confirmado con `GET /users/me` detiene la integración. Esa parada guarda una huella no reversible del token, con un tope de 10 consultas por 10 minutos. |
| Duplicados y reembolsos | La suscripción vigente nunca se trata como huérfana: si se pierde el índice, se rehace desde las suscripciones. La tolerancia de fecha es de 10 días de calendario. Un cobro de un periodo ya pagado se reembolsa solo, con clave de idempotencia; si el reembolso falla, el correo dice «REEMBOLSA a mano» con el número de pago. La marca de pago manual retenido vence a los 90 días. |
| Retenciones | Un aviso retenido no cuenta como enviado. Un periodo retenido sin cobro cae a manual con su enlace y la gracia empieza desde que se libera. Con el token vacío o el plugin oficial desactivado y suscripciones vivas, se retiene igual y llega un URGENTE diario que nombra la causa. Al volver la cuenta, los cobros se aplican solos. |
| Cambio de tarifa | Un precio nuevo se avisa antes de aplicarse (30, 15 o 10 días, según el periodo). En Mercado Pago se cambia sólo tras ese plazo y nunca dentro de la ventana de cobro. La tarifa de renovación es la normal, no la de oferta. Hosting pone la suya con su monitor (ver 3.6). |
| Pausas y bajas | Una pausa hecha desde la cuenta de Mercado Pago se ve como «automática en pausa». Pausada y luego cancelada, pasa a manual con aviso. Una baja que no pudo cancelar en Mercado Pago avisa y se reintenta cada día; a los 14 días llega un «ÚLTIMO AVISO», y la revisión diaria sigue reembolsando lo que llegue. Nada se hace con la función apagada. |
| Modo prueba | Con el plugin oficial en modo prueba, el alta es sólo para quien tiene `manage_woocommerce` (403 a los clientes, Mi cuenta lo dice y no se mandan invitaciones). Un cobro que no cuadra en modo, moneda o cuenta se anota, se retiene y se avisa. Nunca termina en «Paga tu renovación». |
| Candados | El candado por suscripción (`Subscription_Lock`) cubre el alta, el cambio de tarjeta, la conciliación, la reanudación de un cobro a medias (`retake`), el registro de pago manual y el cobro programado. Antes de escribir desde el cron, la comprobación `Digitalisimo_Same_Site` (copia idéntica, ver 4). |
| Mensajes | Nunca se muestran detalles internos al cliente (como «rechazó el access token»). El token se guarda cifrado y sale enmascarado, y no viaja por REST ni por MCP. |
| Pendientes de la ronda 5 | Mudanza con `external_reference` rechazado (queda pendiente y avisado). Original vivo tras una mudanza: el texto de confirmación pide quitar el token en la instalación anterior. Bajas tras el último aviso. Esto se cierra en la fase 2, con pruebas que fallen antes. |

### 3.6 Hosting sobre Suscripciones

**Reparto.** Suscripciones cobra. Hosting aprovisiona. El servicio (`digi_hosting_service`, metas `_dhs_*`) sigue siendo
el registro técnico: cuenta de Webuzo, dominio y registrador, estado técnico, EPP y suspensión en Webuzo.

| Hoy en Hosting | Con Suscripciones |
| --- | --- |
| `expires` / `domain_expires` y avisos a 30 y 7 días con pedido pagable | Una suscripción por parte: «hosting» y «dominio». Si el hosting anual y el dominio anual vencen juntos, va **una** suscripción con dos líneas (la regla de las «partes» de Hosting). Los avisos y el pedido anticipado son los de 3.3, con los días que Hosting pase por el filtro `digitalisimo_subscriptions_advance_days`. |
| Cobro manual o automático (`_dhs_billing`, `mp_subs`) | `requires_manual_renewal` y la pasarela `digitalisimo_mp_auto` de la suscripción. |
| Renovación al pagarse (`paid()` → `HOOK_RENEW`) | Hosting escucha `woocommerce_subscription_renewal_payment_complete( $sub, $order )` y encola su `HOOK_RENEW` para el servicio y la parte del pedido. El paso técnico no cambia: renovar el dominio, extender en Webuzo y reactivar. |
| Suspensión tras la gracia (`check_service`) | Hosting escucha la transición a `on-hold` por vencimiento más gracia (`woocommerce_subscription_status_on-hold` con la marca `_digitalisimo_overdue`) y suspende en Webuzo. Ante una retención del cobrador (`digitalisimo_subscriptions_is_held( $sub )`), no suspende: es el `hold()` de hoy. Pagar reactiva (`woocommerce_subscription_status_active`) y cancela cualquier suspensión pendiente. |
| Baja del servicio | Hosting llama a `$sub->update_status( 'pending-cancel' )` o `'cancelled'`, y el cobrador cancela en Mercado Pago con su reintento diario. |
| Precio de renovación del monitor | Hosting pide el cambio con `digitalisimo_subscriptions_schedule_price( $sub, $lineas, $desde )`, que aplica el aviso y el plazo de 3.5. El **freno de pérdida** se queda en Hosting, en el paso técnico: antes de renovar el dominio compara el costo real con lo cobrado en el pedido de renovación. Si deja pérdida, no registra y avisa, como hoy. |
| Alta de un servicio nuevo | El carrito de estilo registrador, los productos sin ID con periodos y el checkout de Hosting **no cambian**. Al aprovisionar con el cobro confirmado, Hosting crea la suscripción por API (`wcs_create_subscription()` con `parent_id` = el pedido, periodo, fechas y líneas). Así no hace falta convertir los productos de hosting en productos «suscripción». |
| Mi cuenta → Mis servicios | Se queda para lo técnico (accesos y dominio) y enlaza a «Suscripciones» para pagar, cambiar la tarjeta o cancelar. |
| «Registrar pago manual» en WooCommerce → Servicios | El botón llama a 3.4. |

**Hosting solo** (la regla «cada módulo se instala solo»): sin Suscripciones, Hosting conserva la renovación **manual**
de siempre. La automática pasa a ser la mejora opcional que da Suscripciones. El código de Mercado Pago de Hosting se
retira en la fase 4, cuando la migración ya corrió en todos nuestros sitios (ver D6).

### 3.7 Migración de los datos de Hosting 1.0.41–1.0.43

La renovación automática se publicó apagada y está pendiente de la prueba real del dueño, así que lo más probable es que
haya pocas o ninguna suscripción viva en Mercado Pago. La migración se diseña igual para el caso con datos, porque **una
tarjeta autorizada no se puede volver a pedir sin molestar al cliente**.

**Principio: cada preapproval tiene un solo dueño.** El servicio lleva `_dhs_billing_owner` = `hosting` o
`subscriptions`, que se escribe con un UPDATE condicional (el mismo patrón de `_dhs_status`). La conciliación de Hosting
salta los servicios de Suscripciones. La de Suscripciones no toca una referencia `dhs-…` cuyo servicio no le pertenece.
Así las dos pueden estar activas a la vez durante el paso.

**Mapa de campos** (servicio → suscripción):

| Servicio (`_dhs_*`) | Suscripción |
| --- | --- |
| `customer`, `email`, `name` | cliente y facturación (del pedido de alta si falta) |
| `order` | `parent_id` |
| `period` (meses), `expires`, `domain_expires`, `hosting_product`, `domain_product` | `billing_period`/`billing_interval` (12 → año 1, 24 → año 2, 36 → año 3, 1 → mes 1), `schedule_next_payment` = vencimiento y líneas recurrentes con el precio de renovación vigente. Una o dos suscripciones según las partes. |
| `billing` = `auto` + `mp_subs[parte]` (`id`, `ref`, `status`, `collector`, `next`) | `payment_method = digitalisimo_mp_auto`, `requires_manual_renewal = false` y la meta `_digitalisimo_mp` con el id del preapproval **y su referencia original `dhs-…`**, que no se cambia en Mercado Pago. |
| `billing` = `manual` | `requires_manual_renewal = true` |
| `mp_charges`, opciones de reclamo `dh_mp_ap_*` | Se copian a `_digitalisimo_mp_charges`. Las opciones de reclamo se **leen** con los dos prefijos, para no aplicar nunca dos veces una cuota. |
| `mp_trouble`, `mp_retry`, `mp_fallback`, `mp_held`, `mp_manual_held`, `mp_cancel_tries`, `mp_cancel_alert`, `mp_invited`, `mp_card` | Sus equivalentes `_digitalisimo_mp_*` en la suscripción, por parte. |
| `renewal_order`, `domain_renewal_order`, `domain_pending_order`, `last_renewal_order` y pedidos con `_digitalisimo_renewal_of` | Relación `renewal` de WCS (`_subscription_renewal` en el pedido). La meta de Hosting se conserva. |
| `status`: `active`, `suspended` o `cancelled` | `active`, `on-hold` (con `_digitalisimo_overdue`) o `cancelled` (`pending-cancel` si queda tiempo pagado). Lo `pending` (sin aprovisionar) espera a aprovisionarse. |
| Opción `digitalisimo_hosting_mp` (`site`, `site_host`, `since`, `enabled`, historial de direcciones) | La identidad del sitio de Suscripciones (`digitalisimo_subscriptions_site`), con las claves confirmadas. La opción vieja **no se borra**: queda como respaldo, como la migración desde Ecommerce. |
| Opciones `digitalisimo_hosting_mp_index` y `_ever`; eventos `digitalisimo_hosting_mp_hourly`, `_daily`, `_event`, `_cancel` y `_sync` | El índice se rehace. Los eventos de Hosting se desprograman sólo cuando ya no queda ningún servicio cuyo cobro le pertenezca. |

**Cómo corre:**

- Por tandas de 20 servicios en Action Scheduler, con candado global (INSERT IGNORE con token) y la comprobación
  `Digitalisimo_Same_Site` en cada tanda.
- Es idempotente: el servicio lleva `_dhs_subscription_ids` y la suscripción `_digitalisimo_hosting_service`, así que
  repetirla no crea nada nuevo.
- Antes de cambiar de dueño, cada servicio automático se concilia **en Hosting**. Si queda un `later`, una retención o un
  problema anotado, ese servicio espera a la siguiente tanda: nunca se mueve uno a medias.
- Tras pasarlo, la primera conciliación la hace Suscripciones y compara el estado en Mercado Pago (`GET /preapproval/{id}`)
  con lo copiado. Si algo no cuadra, se retiene y se avisa.
- No borra metas de Hosting, no llama a `PUT` en Mercado Pago (ni monto, ni referencia, ni fecha) y no manda correos a
  los clientes.
- Con la dirección del sitio sin confirmar, o sin credenciales, **no empieza**: se avisa.

**De vuelta.** «Devolver el cobro a Hosting» existe sólo por WP-CLI (`wp digitalisimo-subscriptions hosting-handback --service=<id>`).
Copia de vuelta las metas de cobro y cambia de dueño. Si Suscripciones se desactiva con servicios suyos, Hosting
**no los retoma solo**, porque Suscripciones pudo haber aplicado cobros que Hosting no conoce: los retiene (ni enlace ni
suspensión) y manda un URGENTE diario.

**Pruebas que deben fallar antes:** `tests/subscriptions-hosting-migration.php` con los escenarios

- manual;
- automático con una parte;
- automático con dos partes;
- con cuota reclamada en Hosting;
- con `later`;
- con retención;
- dirección cambiada;
- dos migraciones a la vez;
- petición cortada a mitad de una tanda;
- servicio cancelado con baja pendiente en Mercado Pago;
- vuelta por WP-CLI.

Además, el Playground con WooCommerce real y los datos sembrados con el Hosting 1.0.43 real.

## 4. Robustez sobre WCS

| Mejora | Cómo | Prueba |
| --- | --- | --- |
| Idempotencia del ciclo | Cada pedido de renovación lleva `_digitalisimo_cycle` = `id de suscripción | vencimiento que cubre`, buscado antes de crear, dentro del candado. Ningún camino (cobro programado, reintento, Mercado Pago, pago manual, renovación anticipada, vigía) crea dos pedidos para el mismo periodo. El adelanto de fechas se hace una vez por ciclo pagado. | Dos ejecuciones simultáneas del mismo cobro, el reintento de Action Scheduler tras una muerte a la mitad y una cuota que llega dos veces. |
| Candado en todo el camino del cobro | `Subscription_Lock` (ya existe y ya resuelve la toma de un candado caducado con compare-and-set) en `prepare_renewal`, `maybe_retry_payment`, conciliación, `retake`, pago manual y cambio de tarjeta. Sin él no se cobra: se reprograma en 5 minutos. | Las carreras de arriba más un candado caducado. |
| Claves de idempotencia hacia fuera | Todo POST o PUT a Mercado Pago lleva `X-Idempotency-Key` derivada de la operación y la referencia (`Digitalisimo_Hosting_MercadoPago::idem()`), y los reembolsos también. | El doble de Mercado Pago comprueba que dos llamadas iguales lleven la misma clave. |
| Vigía en lugar del Health Check de 11 000 líneas | Una revisión diaria (y al abrir la pantalla) que: reprograma la acción que falta a una suscripción activa (lo seguro); encola la aplicación de una renovación pagada y no aplicada; avisa de un pedido de renovación cobrado dos veces en un periodo; avisa de un `on-hold` sin motivo y de una automática cuya pasarela ya no existe. Lo que no es seguro sólo se avisa, en el Escritorio, en «Salud del sitio» y por correo al dueño. | Un caso por detección; cada reparación es idempotente. |
| Retención en lugar de conclusión | Ninguna falla de consulta lleva a «no pagó» (ver 3.5). Se generaliza a cualquier cobrador con `gateway_scheduled_payments`. | Las de 3.5. |
| Mismo sitio | Copia idéntica de `includes/class-digitalisimo-same-site.php` (la cuarta, tras Backups, Migración y Tools; `tests/same-site-guard.php` la comprueba): con caché externa, nada de cron escribe si la caché da otro `home`. Ningún `wp_cache_flush()`. | `tests/same-site-guard.php` con la copia nueva. |
| Multisitio | Las suscripciones son de cada sitio. Activado en la red, cada sitio programa sus propias acciones y la red nunca recorre sitios en una petición web. Ajustes con resolución `sitio → red → default` y paridad (días de anticipo, gracia, «Ofrecer renovación automática»). Las credenciales de Mercado Pago son siempre del sitio: las del plugin oficial son por sitio. Ninguna pantalla mezcla sitios. | Playground en red: dos sitios con suscripciones, cron de uno sin tocar el otro y herencia de ajustes. |
| PHP 8.0 a 8.5 | `Requires PHP: 8.0` (era 7.4 hasta el 2026-12-04, cuando el mínimo de todos los plugins y del tema pasó a PHP 8.0 y la CI dejó de probar con 7.4). CI con sintaxis y pruebas en 8.2 y 8.5. Se corrigen los avisos de 8.4 y 8.5 (parámetros anulables implícitos, propiedades dinámicas) en lo que se queda de WCS. | `validate.yml` y `release.yml`. |
| WooCommerce y HPOS | `WC requires at least: 11.1`, como WCS. Se declaran `custom_order_tables` y `cart_checkout_blocks`. Se prueba con HPOS encendido y apagado (con sincronización) y con checkout clásico y de bloques. | Playground con WooCommerce 11.2.1 de `reference/`. |
| Sin telemetría ni llamadas fuera | Ninguna petición saliente salvo a la pasarela que el dueño eligió. | `tests/subscriptions-vendor-static.mjs` y una captura de peticiones en Playground. |
| Avisos | Todos por `Digitalisimo_Notices` (con la X y la huella), con el `<hr class="wp-header-end">` y en «Salud del sitio». Lo urgente también por correo. | `tests/admin-notices.php` con el plugin nuevo. |
| Diseño | `digitalisimo-ui/` en sus pantallas propias (la octava copia). Las pantallas de WooCommerce que se quedan (lista y edición de la suscripción) siguen con el estilo de WooCommerce. | `tests/digitalisimo-ui.mjs`. |
| Pruebas | Unitarias con un WordPress simulado (el estilo de `tests/fixtures/hosting-wp.php`): ciclo manual, automático, reintentos, cambio de plan, renovación anticipada y migración. Playground con WooCommerce real para el checkout de una suscripción, la renovación manual con transferencia, el pago con OXXO simulado (el pedido `on-hold` no reactiva y `processing` sí), Mercado Pago simulado, la convivencia con un WCS simulado (un plugin falso con la misma cabecera, porque el ZIP real no puede ir a la CI) y la marca. Cada arreglo lleva una prueba que falla con el código anterior. | — |

## 5. Decisiones que necesita el dueño

| # | Decisión | Recomendación |
| --- | --- | --- |
| D1 | **Nombre y slug** | **Decidido después (2026-12-01): módulo `subscriptions` de Tienda, en `digitalisimo-store/modules/subscriptions/module.php`** (§1.6). Recomendación original: «DIGITALÍSIMO Suscripciones». Carpeta y archivo `digitalisimo-subscriptions/digitalisimo-subscriptions.php` (en inglés, como los demás: `digitalisimo-backups`, `digitalisimo-migration`), con dominio de texto `digitalisimo-subscriptions`. Una vez publicado, la carpeta no cambia nunca. |
| D2 | **¿Catálogo público e «Instalar todos», o a mano como Hosting?** | **Decidido después (2026-11-30): no es un plugin aparte**; va como módulo encendible de DIGITALÍSIMO Tienda (`digitalisimo-store/modules/subscriptions/`). Recomendación original: **privado y a mano** (como Hosting: fuera de los catálogos, de «Instalar todos» y de Migración, pero dentro del índice de la Release para su actualizador) hasta cerrar la fase 2 con el sandbox y tu prueba real. Después, al catálogo **sin** «Instalar todos», porque sólo sirve a tiendas que venden suscripciones. |
| D3 | **API compatible o renombrada** | **Compatible por dentro, propia por fuera** (1.4). Renombrar rompe las pasarelas, incluido el plugin oficial de Mercado Pago, y los datos. |
| D4 | **Convivencia con el original** | Dormido mientras el original esté activo, más el botón «Usar DIGITALÍSIMO Suscripciones», que desactiva el original y no borra nada (1.5). |
| D5 | **Qué se queda** | Fuera: Regalos, «All Products for Subscriptions», Descargas, PayPal Standard y Reference, informes viejos, telemetría y la API REST v1, v2 y legacy. Se quedan: cambio de plan con prorrateo (sirve para subir de plan de hosting), renovación anticipada (sirve para el pago en efectivo) y sincronización de fechas, apagada de fábrica. Si algún cliente usa PayPal para suscripciones, se decide aparte. |
| D6 | **Hosting** | La renovación automática de Hosting pasa a requerir Suscripciones como mejora opcional; solo, Hosting sigue con la manual. Su código de Mercado Pago se retira en la fase 4, cuando la migración haya corrido en todos nuestros sitios. |
| D7 | **Cuándo migrar Hosting** | Después de tu prueba real de Hosting 1.0.43, que no se frena por esto, y del sandbox de Suscripciones, en un sitio a la vez, empezando por uno sin suscripciones vivas. |
| D8 | **Pagos automáticos de Mercado Pago (`/v1/orders`)** | No implementarlos nosotros. Si Mercado Pago aprueba tu cuenta («pre-approved sellers»), se activa el soporte nativo del plugin oficial 8.x, que funciona gracias a D3. |
| D9 | **«Migrar a DIGITALÍSIMO» reemplaza WCS** | Sí, en la fase 4: una fila en el mapa de reemplazos de Migración (WCS → Suscripciones) que usa el cambio en un clic de 1.5, con respaldo primero como siempre. |
| D10 | **Actualizaciones de seguridad de WCS** | El código base no es público. Para traer arreglos futuros hace falta que subas a `reference/` un ZIP nuevo de WCS cuando salga, y se portan a mano siguiendo `DIGITALISIMO_CHANGES.md`. Renovar la licencia de woocommerce.com para recibir esos ZIP **cuesta**: no sé el precio vigente, tendrías que verlo en tu cuenta. No es necesario para usar ni para publicar el plugin; sin ella, el plugin queda en 9.4.2 más nuestros arreglos. |
| D11 | **Slugs de Mi cuenta** | `suscripciones` y `ver-suscripcion` en sitios nuevos; un sitio que ya tenga los de WCS los conserva. |

## 6. Plan por fases

Cada fase va en su rama (`subscriptions/fase-N`) con la regla del repositorio: primero las pruebas que fallan, después
el código. Las fases que tocan dinero o datos (2 y 3) llevan revisión crítica con `revisor-critico` antes de publicar.
Las corridas pesadas (Playground, la suite de la CI) van a la PC con `pc-run.sh`, nunca al servidor. Ninguna prueba
llama a Mercado Pago de verdad: todas usan el doble.

| Fase | Contenido | Pruebas que fallan antes | Estimación | ¿Se publica algo útil? |
| --- | --- | --- | --- | --- |
| **0 · Octavo plugin** | Carpeta, archivo principal y actualizador propio. `scripts/build-packages.sh`, `scripts/release-manifest.mjs`, `scripts/verify-release.mjs` y `scripts/changed-modules.sh` pasan de siete a ocho plugins (la Release lleva 9 ZIP + índice + instalador = 11 archivos). Copias de `digitalisimo-ui/`, `Digitalisimo_Notices` y `Digitalisimo_Same_Site`. Fuera de los catálogos, como Hosting. Hermanos en `digitalisimo-sibling-updates.php`. `COPYING`, `license.txt`, `DIGITALISIMO_CHANGES.md` y la fila de licencias. Unas 30 pruebas enumeran hoy los siete plugins (`release-manifest`, `plugin-catalog-*`, `updater-*`, `digitalisimo-ui*`, `admin-notices`, `same-site-guard`, `update-in-place`, …). | `release-manifest` y `verify-release` con ocho; el catálogo no lo ofrece; `updater-real-folder`; copias idénticas de UI y avisos. | 2 días | No (plugin vacío; sólo infraestructura). |
| **1 · Núcleo limpio** | Importar WCS 9.4.2 con un guion reproducible (`scripts/subscriptions-import.sh`: descomprime en una carpeta temporal, quita lo de la sección 2, renombra el espacio de nombres y el dominio de texto, y deja la lista en `DIGITALISIMO_CHANGES.md`). Limpieza de 1.3, convivencia de 1.5, JS propio para el checkout de bloques, renovación manual anticipada con gracia (3.3), «Registrar pago manual» (3.4), candado e idempotencia del ciclo (4), textos y correos en español, menú y avisos. | Estática de marca y vendedores; sin `.min.js` sin fuente; convivencia con un WCS simulado (dormido, botón, activación interceptada); manual anticipada (pedido N días antes, sigue activa en la gracia, OXXO `on-hold` no reactiva); idempotencia con dos cobros a la vez; Playground de compra y renovación manual con HPOS encendido y apagado y checkout de bloques; PHP 7.4, 8.2 y 8.5. | 8 a 9 días | **Sí, privado**: suscripciones con renovación manual por cualquier método, y automáticas con cualquier pasarela que ya soporte WCS. |
| **2 · Cobrador Mercado Pago y protecciones** | La interfaz de cobradores, la pasarela `digitalisimo_mp_auto` (alta en Mi cuenta, conciliación cada hora y cada día, cambio de tarjeta, pausas y bajas, caída a manual), la identidad del sitio y las retenciones (3.5), el cambio de tarifa con aviso y los correos URGENTE al dueño. Cierra los pendientes de la ronda 5. | Las 291 comprobaciones de `hosting-subscriptions.php` portadas a una suscripción genérica, más una por cada pendiente de la ronda 5; el Playground de Mercado Pago con el plugin oficial simulado en modo prueba y producción. | 9 a 11 días, con dos rondas de revisión crítica | **Sí, privado**: renovación automática con Mercado Pago para cualquier tienda nuestra. Antes de abrirla a clientes, el sandbox (gratis) y tu prueba real. Esa prueba **cuesta la comisión de Mercado Pago** de cada cobro real (Suscripciones: 3.19 % + IVA al instante, según su página) y se te pedirá confirmar con el monto antes. |
| **3 · Hosting sobre Suscripciones** | El reparto de 3.6 en Hosting (alta por API, escucha de renovación y suspensión, monitor de precios y freno de pérdida), el dueño único de cada preapproval y la migración de 3.7 con su vuelta por WP-CLI. Hosting solo sigue con la manual. | `subscriptions-hosting-migration.php` (los escenarios de 3.7), las pruebas de Hosting de siempre en verde con y sin Suscripciones, y Playground con datos sembrados por Hosting 1.0.43. | 7 a 8 días, con dos rondas de revisión crítica (`revisor-critico`: puede perder datos) | **Sí, privado**: Hosting 1.1 más Suscripciones en nuestros sitios, un sitio a la vez (D7). |
| **4 · Cierre** | El vigía (4), los informes pequeños, la red con paridad de ajustes, las Abilities y el MCP de sólo lectura, la fila de Migración (D9) y el retiro del código de Mercado Pago de Hosting (D6). Al catálogo según D2. | Las del vigía, la paridad en la red y `catalog-install-all` según D2. | 4 a 6 días | Sí. Es la versión que se puede ofrecer a clientes. |

En total son **30 a 36 días de trabajo** contando las rondas de revisión; en calendario, unas 6 a 8 semanas si se trabaja
una fase a la vez. Las fases 0 y 1 pueden empezar ya sin esperar a la prueba real de Hosting 1.0.43. La fase 3 espera a
D7.

Riesgos:

- El carrito y el checkout de WCS son lo más frágil: no se reescriben y se prueban con bloques y clásico en cada fase.
- El código base no es público, así que los arreglos futuros dependen de D10.
- La primera migración real de Hosting se hace en un sitio con respaldo (Backups) y con la vuelta probada.

## 7. Pendientes de verificar al empezar

- Cómo detecta exactamente el plugin oficial de Mercado Pago 8.x la presencia de WCS (`src/Hooks/Subscriptions.php`):
  qué clase o función mira. Se verifica en la fase 1 con su ZIP público, sin activar nada.
- Qué funciones `wcs_*` obsoletas llaman Stripe, PayPal Payments y Mercado Pago 8.x, para no quitarlas (sección 2).
- Cómo reactiva `WC_Subscription::payment_complete()` una suscripción `on-hold` con la gracia nueva, para que la
  renovación manual anticipada no adelante las fechas dos veces.
- Las frecuencias de 24 y 36 meses, `PUT start_date` y la comisión real en el sandbox de Mercado Pago. Siguen pendientes
  desde Hosting (INFORME.md, «Lo que falta verificar»).
