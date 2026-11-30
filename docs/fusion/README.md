# Evidencia de la fusión de constructores

Informes de la revisión del 16 de octubre de 2026 que sostienen el plan de `docs/FUSION_OBJECTIVE.md`. Son la base para continuar cada incremento: formatos de origen, lo que Elements ya resuelve, riesgos y propuestas de integración con rutas y líneas.

Están **depurados para el repositorio público**:

- Sin código de Betheme (propietario): sus formatos están descritos con palabras propias (clean-room).
- Sin bundles JS de Divi ni bloques de su código: sólo rutas, claves, tablas de datos con atribución y, donde hace falta para la interoperabilidad, algún valor de su CSS (GPL).
- Sin ejemplos copiados de la documentación de Bricks.
- Sin rutas de la máquina, credenciales ni datos de clientes.
- Sin notas sobre la procedencia de las copias de referencia, que no entran en Git.

Cada informe empieza con una nota de estado y termina con «Decisiones posteriores» cuando el plan aprobado cambió una recomendación. **Si un informe y `docs/FUSION_OBJECTIVE.md` no coinciden, manda el objetivo.** Las líneas citadas son de la versión revisada (Elements 4.3.0.156, núcleo 4.3.5, Migración 1.0.18) y pueden moverse.

## Orígenes

| Informe | Qué cubre | Incremento |
|---|---|---|
| [divi.md](divi.md) | Divi 5.15.0: D4 (shortcodes) y D5 (bloques), presets, globales, Theme Builder, JSON de portabilidad, 115 módulos y su mapeo | F3 (y F7a) |
| [betheme.md](betheme.md) | Betheme 29.0.3 / BeBuilder: tres generaciones de `mfn-page-items`, plantillas y condiciones, opciones del tema, demos locales, WooCommerce | F4 (y F7a) |
| [gp.md](gp.md) | GP Premium 2.5.6: `gp_elements`, condiciones, layout por página, Site Library local, módulos | F5 |
| [bricks.md](bricks.md) | Bricks 2.x (sólo documentación pública): árbol plano, clases, variables, componentes, interacciones, consultas y filtros; qué exige muestras | F6 (y F7b) |
| [ep-prime.md](ep-prime.md) | Element Pack Pro 10.0.1 (88 IDs ausentes en 10.0.1, de los que el changelog declara 85 movidos al Addon; 28 extensiones sin tratar) y Prime Slider Pro 4.7.0. **Superado por [f8.md](f8.md)** donde chocan | F0.1 (y F8) |

## Destino y orquestación

| Informe | Qué cubre | Incremento |
|---|---|---|
| [elements-diseno.md](elements-diseno.md) | Sistema de diseño de Elements: kit, Default Styles, clases y variables v4, componentes, Global Widget, precedencia CSS, contratos v3/v4 | F2, F7a, F7b |
| [elements-runtime.md](elements-runtime.md) | Runtime: Theme Builder y prioridades, condiciones, popups, interacciones, etiquetas dinámicas, consultas y filtros, recursos, importador de kits y plantillas | F2, F7a, F7b |
| [migracion.md](migracion.md) | DIGITALÍSIMO Migración 1.0.18: etapas, cerrojo, red, informe, respaldo, DSL de mapas; propuesta de drivers y Migración v2 | F2 |
| [tema.md](tema.md) | Tema propio mínimo sin hijo: archivos, ubicaciones, estilos base, respaldos sin Elements, publicación y actualizador, paso desde Hello | F1 (y F1b) |
| [verificaciones.md](verificaciones.md) | Lo comprobado en el código por las críticas del plan y cómo se resolvió cada punto | Todos |

Desde el cambio de alcance del 20 de octubre de 2026, los informes de Divi, Betheme, GP y Bricks sólo sirven a las capacidades que se integran en Elements (F7a, F7b y F4-Woo): ya no se importan ni convierten esos orígenes.

## Kits de Elementor (K)

| Informe | Qué cubre | Incremento |
|---|---|---|
| [k-kits.md](k-kits.md) | Diseño de K: hechos del núcleo con rutas y líneas, formato del kit, modos y estados, contextos y ganchos, seguridad de las entradas, runners, remapeo, kits de terceros, marcador `digitalisimo-unconverted` y registro extensible | K (y F7a, F7b, F4-Woo, F8) |
| [k-envato.md](k-envato.md) | Template Kits de Envato: estado (sintético), lecturas a confirmar y procedimiento con kits reales, que nunca entran en Git | K |

La evidencia de Playground de K se guarda en `k-kits-evidence.json`, el `summary.json` de `tests/playground/kit-roundtrip.sh`.

## Capacidades de Divi y Betheme en Elements (F7a)

| Informe | Qué cubre | Incremento |
|---|---|---|
| [f7a.md](f7a.md) | Diseño de F7a: comportamientos tomados de los orígenes (clean-room), hechos del núcleo con rutas y líneas, guardas, formato de la opción de presets, aplanado, biblioteca de formas y teselas, las siete condiciones, el centinela, la corrección de la caché v4, el consentimiento de «Visitó una página», ganchos y filtros nuevos, desviaciones de cada frente y límites | F7a (y K) |

La evidencia de Playground de F7a irá a `f7a-evidence.json`, con los `summary.json` de `tests/playground/design.sh` y de las ampliaciones de `front-budget.sh`, `conditions.sh`, `kit-roundtrip.sh` y `brand-audit.sh`.

## WooCommerce visual en Elements (F4-Woo)

| Informe | Qué cubre | Incremento |
|---|---|---|
| [f4woo.md](f4woo.md) | Diseño y evidencia de F4-Woo: hechos de WooCommerce 11.2.1 y de la WP Consent API verificados con archivo y línea (frente 0), la matriz corregida de V.2, la regla de eventos, el contrato del coordinador de filtros con el paquete de PRO (y su arranque), los formatos y ganchos nuevos, la privacidad de la lista de deseos, el presupuesto medido de los doce casos y las desviaciones de la especificación | F4-Woo (y K, F8) |

La evidencia de Playground de F4-Woo está en `f4woo-evidence.json`: el estado, los recuentos y la duración de `tests/playground/woo-flow.sh` (W0–W13, también `NET=1` y `CORE=plugin`), de `front-budget.sh WOO=1` en sus cuatro modos, de `kit-roundtrip.sh WOO=1` y de los arneses de regresión.

## Capacidades de Bricks en Elements (F7b)

| Informe | Qué cubre | Incremento |
|---|---|---|
| [f7b.md](f7b.md) | Diseño y evidencia de F7b: hechos del núcleo y de PRO verificados con archivo y línea (frente 0) y lo construido por cada frente, con sus contratos y formatos: base de contadores, usos y borrado bloqueado; acciones con destino e interacciones PRO; consultas guardadas y contextos; filtros ampliados en el módulo neutro; sobrescrituras del Template; slider anidado; presentación de anidados; «Aplicar a todos»; etiquetas dentro del texto; formularios condicionales; la parte `saved-queries` y las referencias de K; presupuesto medido, pruebas y desviaciones | F7b (y K) |

La evidencia de Playground de F7b está en `f7b-evidence.json`: el estado, los recuentos y la duración de `tests/playground/f7b.sh` (B1–B12) y de las ampliaciones de `front-budget.sh`, `kit-roundtrip.sh`, `interaction.sh` y `brand-audit.sh`, más las regresiones; lo que encontró esa validación y cómo se corrigió está en `f7b.md` §16.

## Element Pack 10.x y Prime Slider en Migración (F8)

| Informe | Qué cubre | Incremento |
|---|---|---|
| [f8.md](f8.md) | Diseño y evidencia de F8: hechos del código verificados con archivo y línea, lo que el plan decía y resultó falso, decisiones del propietario y lo construido por cada frente con sus contratos y formatos (etapas y protocolo de avance, retirada por grupos y ámbitos, barrera de red, informe, registro, modo restringido y reversión; generador y mapas de estilo; las 28 extensiones; información emergente, distintivo, contador y `Export_Skip` en Elements; Prime Slider estático y dinámico; Theme Builder con publicación perezosa; fuentes, iconos, Mega Menu, kit, código, barra lateral, muestras y etiquetas; marcadores de K), datos nuevos, presupuesto, pruebas, límites y la lista de los 48 mapas podados | F8 (y K) |

La evidencia de Playground de F8 está en `f8-evidence.json`: el estado, los recuentos y la duración de `tests/playground/f8.sh` (los 18 escenarios P0–P10 en verde, con Prime Slider Lite 4.7.0 y Element Pack Lite 10.0.1 oficiales) y de las ampliaciones de `front-budget.sh`, `kit-roundtrip.sh`, `interaction.sh` y `brand-audit.sh`; lo que encontró esa validación y cómo se corrigió está en `f8.md` §17. La decisión de cada widget de Prime Slider está en `docs/prime-slider-map.json` (generado desde sus mapas) y su inventario en `docs/prime-slider-inventory.json`.

## Sin rastro de los plugins de origen (F0.2, resuelto)

| Informe | Qué cubre |
|---|---|
| [origen-cuentas-servicios.md](origen-cuentas-servicios.md) | Cuentas, Connect, biblioteca remota, kits, nube, IA, Angie, telemetría y peticiones del núcleo incluido |
| [origen-enlaces-videos.md](origen-enlaces-videos.md) | Enlaces, vídeos y accesos de cuenta visibles en la administración, el editor y la App |
| [origen-otros-plugins.md](origen-otros-plugins.md) | Textos y enlaces hacia los plugins de origen en SEO, IA, Hosting, Backups, Tools, Migración y los textos propios de Elements |
| [origen-verificacion.md](origen-verificacion.md) | Diseño de la verificación automática: red del navegador, DOM, servidor, cron, estados y exclusiones |

Estos cuatro siguen siendo útiles para repetir la revisión en cada `sync-elementor-core.sh` y para añadir los dominios de Divi, Betheme, GeneratePress y Bricks a `tests/playground/brand-audit/vendors.json` cuando entren en Migración.

## Mercado: lo que hacen los plugins de terceros y lo que nos falta

Estudio del 2026-11-30 de las copias de referencia, por familias, con la brecha frente a nuestros plugins y el orden
sugerido para México. No están atados a un incremento de la fusión: alimentan el roadmap. Regla del dueño: nuestros
plugins al 100 %, sin rastro visible de los orígenes.

| Informe | Qué cubre |
|---|---|
| [mercado-woo-cobro.md](mercado-woo-cobro.md) | Suscripciones, anticipos, preventas, tarjetas de regalo y campañas de cupones |
| [mercado-woo-catalogo.md](mercado-woo-catalogo.md) | Reservas y hospedaje, boletos, complementos de producto, pago en una página, códigos por pedido, multivendedor, envíos y pagos condicionales, paquetes de envío |
| [mercado-embudos-marketplace.md](mercado-embudos-marketplace.md) | Embudos de venta (orden bump, oferta tras la compra, rutas, A/B) y marketplace multivendedor |
| [mercado-seo-seguridad.md](mercado-seo-seguridad.md) | Dos suites de SEO, dos plugins de schema, seguridad (cortafuegos, escáner, segundo factor) y respaldos |

## Reglas al ampliar esta carpeta

- Nada de código de Betheme ni de Bricks, ni de bundles de Divi; formatos descritos con palabras propias, rutas y claves.
- Las muestras reales del usuario no entran en Git: aquí sólo su descripción; los fixtures que lleguen a `tests/sources/` serán sintéticos o anonimizados.
- Ningún dato de clientes, credenciales ni rutas de la máquina.
- Un informe nuevo se añade a este índice y se enlaza desde el incremento que lo usa en `docs/FUSION_OBJECTIVE.md`.
