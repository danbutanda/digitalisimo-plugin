# Pruebas en WordPress Playground

Pruebas que levantan un WordPress efímero con [WordPress Playground](https://wordpress.github.io/wordpress-playground/)
y montan las carpetas del repositorio como plugins (IA Tools se monta como `digitalisimo.chatbot/`, la carpeta que
tiene en los sitios). No forman parte de los workflows: se corren a mano antes de publicar un cambio que las afecte.

| Script | Qué comprueba |
| --- | --- |
| `legacy-ab.sh`, `migrate.sh`, `legacy-repair.sh`, `migration-report.sh` | Adaptadores y conversión de Element Pack con DIGITALÍSIMO Migración. |
| `core-switch.sh`, `brand-audit.sh` | Núcleo de Elementor incluido e identidad propia del constructor. |
| `interaction.sh`, `slider.sh`, `front-budget.sh`, `form-submit.sh`, `conditions.sh` | Widgets en Chrome real, presupuesto del front (con la puerta de PRO, sus modos y Lighthouse), formularios y condiciones de visualización. |
| `front-network.sh` | Ajustes «Rendimiento» de DIGITALÍSIMO Elements en una red Multisite sin Chrome: herencia, transición por sitio, permisos y vaciados (N1–N7). |
| `admin-perf.sh` | Auditoría del escritorio de Elements y Migración: cada pantalla de WordPress y las propias sin plugins, con ellos y con el código base (`ANTES_*`), en mediana de varias cargas (tiempo, consultas por origen, memoria, peticiones salientes con GitHub simulado al día y caído, avisos de PHP, recursos encolados, WP-Cron y opciones con carga automática), el editor de bloques y el del constructor en Chrome, y el MCP del navegador a demanda. `MULTI=1` en una red; `NATIVE=1` con PHP nativo, OPcache y SQLite (`php -S`). |
| `admin-perf-all.sh` | Escritorio con los siete plugins y el tema (auditoría de la rama a3): sin ninguno, cada pieza sola, Backups + Tools + tema y todos juntos, en un sitio individual y una red con contenido realista, `WP_DEBUG` y `SAVEQUERIES`. La sonda `admin-perf-all/probe.php` elige el conjunto de cada petición por cookie y anota tiempo, hitos, consultas (con el perfil, cuáles y de qué plugin), memoria pico, HTTP saliente (GitHub y api.wordpress.org con datos fijos, sin red), avisos de PHP por dueño, recursos de cada plugin en cada pantalla y el costo de cada callback propio. Chrome recorre las pantallas (mediana de `LOADS` cargas) con sus errores de JavaScript, heartbeat, la REST del editor, la consulta de 30 s de Backups, los actualizadores con la caché vacía, llena y con GitHub caído, una vuelta de WP-Cron, guardar una entrada, subir una imagen y actualizar un plugin. `SRC` monta otra copia de los plugins (p. ej. `git archive` de main para «antes»); `PHP=7.4` para la corrida de compatibilidad. Resumen en `$OUT/<LABEL>/<modo>-php<versión>/summary.md`. Puertos 9671–9677. Se corre en la PC con `pc-run.sh`. |
| `admin-notices.sh` | Avisos de DIGITALÍSIMO en Chrome (queja del propietario del 2026-11-22: «no poder quitarlas… no las pongas en el contenido»), en un sitio y en una red (`PHASES`): con los siete plugins y la sonda `admin-notices/probe.php` (el aviso real de Tools «la caché de objetos está devolviendo datos de otro sitio», sin escribir en `wp-config.php`), cada pantalla DIGITALÍSIMO tiene `<hr class="wp-header-end">` y el aviso queda tras ella y antes del contenido, con la X; al pulsarla y recargar ya no sale ahí ni en las demás pantallas (en la red, cerrado en la red tampoco sale en el sitio); vuelve si cambia la situación y al pasar su plazo (error: un día). Puertos 9781 y 9782. Se corre en la PC con `pc-run.sh`. |
| `shared-ui.sh` | Diseño compartido de los siete plugins. |
| `tools-catalog.sh`, `tools-php.sh` | Catálogo de plugins y código PHP de DIGITALÍSIMO Tools. |
| `catalog-install-all.sh` | «Instalar todos» del catálogo de plugins (Tools y SEO) con el instalador real de WordPress y ZIP locales. |
| `migration-full.sh` (`SCENARIO=network`) | «Migrar» lo hace todo con DIGITALÍSIMO Migración sola: respaldo real, instalación desde ZIP locales, importación de Rank Math, tema propio en lugar de Hello y borrado de lo reemplazado, conducido por AJAX (doble clic, pantalla cerrada a mitad). |
| `migration-full.sh` (`SCENARIO=yoast` y `SCENARIO=seopress`) | Fase 2b de `docs/fusion/seo-lo-mejor.md`: Yoast SEO con Premium (o SEOPress con PRO) en lugar de Rank Math, con metas, ajustes, un código de Google y dos redirecciones. Un primer clic cuya importación se rompe a la mitad no retira nada y DIGITALÍSIMO SEO no duplica metas mientras el plugin de antes sigue activo; el segundo importa sin duplicar, comprueba el `<head>` y una redirección importada, retira y borra el plugin de antes, y DIGITALÍSIMO SEO publica lo importado. |
| `theme-switch.sh` | A/B en Chrome del tema DIGITALÍSIMO frente a Hello 3.5.1 (sitio individual, `WOO=1`): escenarios S1–S5, S3c y S3h; fases A–F2; 15 comprobaciones por URL y ancho. |
| `ia-assistant.sh` | Asistente IA de DIGITALÍSIMO IA Tools (`docs/ASSISTANT.md`) con DIGITALÍSIMO Elements y su MCP activos, en un sitio individual y en una red (sitio 2 en `/sitio2/`), en Playground y Chrome. La sonda `ia-assistant/probe.php` contesta por `api.openai.com` con el formato real de `chat/completions` y llamadas a herramientas, y registra tres abilities de prueba (leer, crear y borrar). El conductor `ia-assistant/run.cjs` comprueba T: que el Asistente lista exactamente las herramientas del MCP (`tools/list` de `/wp-json/elementor/mcp` más lo que descubre el servidor genérico del adaptador, por JSON-RPC con contraseña de aplicación) y que son las que recibe el modelo; C: menú «Asistente IA», nada del Asistente en el Escritorio, respuesta simulada, leer directo como dato y sin claves, crear con confirmación y en borrador, borrar con confirmación explícita, bitácora, apariencia Modern y oscura que se conserva al recargar con la conversación, un atajo `/herramienta` sin modelo y la consola sin errores; O: `digitalisimo-ia/open-assistant` por MCP (URL del sitio, mensaje escrito y nunca enviado); N: en la red, sin menú en el escritorio de la red y el sitio 2 con su MCP, sus herramientas y su historial. `PHPS` (por defecto 8.2) y `PHASES` (`single network`). Puertos 9741 y 9742 (bloque 9740–9749). Se corre en la PC con `pc-run.sh`. |
| `ia-site-wizard.sh` | «Crear mi sitio» de IA Tools (`docs/ASSISTANT.md`, «Sitio desde cero») en un WordPress VACÍO con DIGITALÍSIMO Elements, IA Tools, SEO y el tema DIGITALÍSIMO, sin red: la sonda `ia-site-wizard/probe.php` contesta por `api.anthropic.com` con el formato real (los textos del sitio, con una cifra inventada a propósito, y dos pedidos al Asistente) y el conductor `ia-site-wizard/run.cjs` recorre la pantalla en Chrome: lo mínimo, giro y sugerencias, contacto y horario, logo y fotos con el selector de medios, paletas del logo, el costo antes de crear, «Crear mi sitio con IA» (una llamada), la vista previa con encabezado, pie y colores (1 280 y 390 px), «agrega una página de precios…» y «otra foto en el inicio» por la REST del Asistente sin tarjeta, «Publicar todo» y la portada como visitante. Capturas en `$OUT/run/`. Puerto 9921 (bloque 9920–9929). Se corre en la PC con `pc-run.sh`, dentro de una unidad `digi-pg-wizard*`. |
| `ia-provider-body.sh` | El cuerpo EXACTO que el Asistente IA manda a Anthropic, OpenAI y Google en un sitio con tienda (WooCommerce 11.2.1 fijado, DIGITALÍSIMO Elements con su MCP y el de WooCommerce en sólo lectura, IA Tools, SEO, Tools y Backups), sin red: la sonda `ia-provider-body/probe.php` manda «Que puedes hacer por mi en este sitio web ?» por la ruta real del Asistente y captura en `pre_http_request` lo que saldría al proveedor; `ia-provider-body/validate.mjs` lo valida con las reglas de cada API (sin oneOf/anyOf/allOf en la raíz, nombres de propiedad, `required` como lista, `items` y `additionalProperties` como objeto o booleano, `enum` no vacío, tipos válidos, nombres de herramienta únicos). Regresión del «Claude no respondió (HTTP 400).» de IA Tools 1.0.70 (`woocommerce/product-create` y `product-update` con oneOf en la raíz). Después, el proveedor contesta 400 sobre una herramienta y el Asistente la quita, repite y responde. Puerto 9751 (bloque 9750–9759). Se corre en la PC con `pc-run.sh`. |
| `ms-settings.sh` | Ajustes de DIGITALÍSIMO SEO e IA Tools en una red Multisite real sin Chrome: el sitio principal con el SEO propio apagado y sus claves, el sitio 2 que hereda; cada pantalla se envía como un navegador y se comprueba en un proceso nuevo que la red guarda sin copiar al principal, que dejar de heredar conserva lo visto, que las claves se ven como •••• y que cada guardado queda en su sitio. |
| `theme-network.sh` | Tema DIGITALÍSIMO en una red Multisite sin Chrome: cobertura de Tools, sección «Tema», actualización con la carpeta conservada (N1–N6 y N3f). |
| `seo-rankmath.sh` | Lo que DIGITALÍSIMO SEO trae de Rank Math (RM1–RM16) en red y sitio individual sin Chrome: importación por lotes de datos sintéticos (repetirla no duplica), redirecciones en el front (con categoría, programación y CSV), enlaces rotos con respuestas HTTP simuladas, vídeo de la biblioteca y de Vimeo (oEmbed simulado) en el sitemap de vídeo y el VideoObject, vigilante de enlaces sin bucles, sitemap con imágenes, robots avanzados (también por término), texto del RSS, alt de avatares, verificación, migas con categoría principal, variables y plantillas por tipo, por taxonomía y por archivo, schema (marca, GTIN importado y entidad por defecto, con WooCommerce 11.2.1 en el sitio individual), sitemap de noticias y mapa HTML, enlaces internos (recuentos, huérfanas, pilar y sugerencias), análisis de contenido, edición rápida y masiva y CSV, productos ocultos y 301 de las URL sin base, abilities con sus permisos, pantallas del sitio y de la red, guardado de red y herencia. |
| `seo-brand.sh` | Marca, schema y plantillas de DIGITALÍSIMO SEO (auditoría del 2026-11-24, A1–A3) en un sitio individual y en un sitio de una red que hereda la imagen social de la red, sin Chrome: imagen social en un dominio que no existe y logo de demo (el front no hace peticiones; el cron comprueba, confirma el fallo una hora después y entonces og:image, twitter:image y el logo del schema usan el logo del tema), nombres sin emoji, sin teléfono ni horario inventados, sameAs con Google Business, descripción generada sin «\|» y ≤ 155, lo escrito a mano intacto, el aviso en el Escritorio y en get-site-status del MCP, y un tercer sitio con Rank Math instalado de wordpress.org (ni comprobación, ni peticiones, ni avisos). |
| `seo-index.sh` | A4 y A5 de la auditoría SEO del 2026-11-24 en un sitio individual sin Chrome: una página renombrada por la REST en un sitio que importó de Rank Math con el vigilante apagado responde 301 tras la migración; cambio de slug y de padre con subpáginas y nietas, cadenas A→B→C en un salto, A→B→A sin bucle y un contenido nuevo en una dirección vieja; el monitor de 404 anota sin consultas, vuelca agregado, respeta el tope y sugiere destino; las páginas con shortcodes sin resolver salen del sitemap y llevan noindex, salvo «Mantener indexable», y apagar el ajuste deja todo como antes. |
| `backups-coverage.sh` | Cobertura de DIGITALÍSIMO Backups en sitio individual y red, sin Chrome, por HTTP real: la API REST con la autenticación de WordPress (sin sesión, cookie sin nonce, nonce falso y válido, contraseñas de aplicación de una editora, de un administrador de sitio que no administra la red y de admin), respaldo en la cola de «Trabajos» (202, 409 duplicado, `POST /jobs/tick` y cancelar un trabajo en cola, con el loopback de WP-Cron cortado para que la cola sólo avance cuando el ensayo lo pide), verificación y restauración reales, «Seguridad» con un `.dgbk` cifrado con una frase que el sitio no tiene (error claro sin ella, frase equivocada sin repetirla y validación de lo descifrado, en REST y WP-CLI), medios de un subsitio fuera de `ABSPATH` rechazados en la red, y WP-CLI real (ayuda del PHPDoc, `--confirm` obligatorio, `--network` y sitio principal, `create` hasta terminar y con `--async`, `jobs list` y `jobs cancel`). La copia del plugin y el almacén privado se montan desde `$OUT`: una restauración nunca escribe en el repositorio. Puertos 9461 y 9462. |
| `design.sh` | Capacidades de diseño de DIGITALÍSIMO Elements (F7a, DS1–DS13): presets, degradados, máscaras y patrones, «Visitó la página», prioridad del Theme Builder, controles de documento, sticky «al fijarse», caché de elementos, plugin original, v4, red y vuelta a 4.3.0.163. |
| `kit-roundtrip.sh`, `brand-audit.sh STATE=kit` | Kits de Elementor con DIGITALÍSIMO Elements (etapa K): ida y vuelta, terceros, «sólo agregar», red, reversión, entradas hostiles y marca. Obligatorias antes de publicar K y después de cada `sync-elementor-core.sh`. |
| `woo-flow.sh` | WooCommerce visual de DIGITALÍSIMO Elements (F4-Woo, W0–W13) con WooCommerce 11.2.1 fijado: tienda de prueba, compra en modo de prueba y, cuando existan los widgets, lista de deseos, vista rápida, muestras, barra de envío, cupón, filtros y vuelta atrás. |
| `woo-mcp.sh` | WooCommerce en el MCP de DIGITALÍSIMO Elements (`docs/ELEMENTS_MCP_WOO.md`) con WooCommerce 11.2.1 fijado, sin Chrome, por JSON-RPC real contra `/wp-json/elementor/mcp` con contraseñas de aplicación (`initialize`, `tools/list`, `tools/call`). Modo `single`: las siete herramientas sólo con WooCommerce y modo distinto de apagado, modos read (rechaza escrituras diciendo dónde se cambia), off y write, catálogo, producto variable con variaciones y stock, cupón, cliente, pedido con estado, nota y reembolso manual, papelera y borrado con `force`, ajustes, zona de envío, impuestos, pasarela con clave enmascarada, informes, bitácora sin datos personales y permisos (gerente sí; editora y suscriptora no). Modo `multisite`: herencia del modo de la red, cada sitio con su tienda y un sitio sin WooCommerce. La sonda `woo-mcp/probe.php` prepara y lee el estado (`?digi_wm=`) y corta la red hacia fuera. Puertos 9521 y 9522 (bloque 9520–9529). Borra al terminar los secretos del ensayo. Se corre en la PC con `pc-run.sh`. |
| `hosting-provision.sh` | Venta automática de DIGITALÍSIMO Hosting con WooCommerce 11.2.1 fijado, sin Chrome: la sonda `hosting-provision/probe.php` simula Webuzo, Namecheap, Banxico y Frankfurter por `pre_http_request` (nada sale a internet; correos a un archivo que se borra) y `hosting-provision/run.mjs` compra por la Store API (dominio con `?domain_name=` como el formulario, pago con cheque marcado como pagado por el administrador), corre la cola real de Action Scheduler y comprueba cuenta de Webuzo con el paquete del producto, dominio registrado con los datos del cliente y los nameservers propios, correo de accesos, notas sin contraseña, idempotencia, precios de dominios con el FIX (y el respaldo), la guarda de costo, la parada por clave rechazada sin reintentos y su levantamiento, renovación con pedido pagable, suspensión y reactivación, y la pantalla de servicios. Puerto 9781 (bloque 9780–9789). Se corre en la PC con `pc-run.sh` (con `reference/` copiado al worktree). |
| `skydropx-mcp.sh` | `digitalisimo-woo/skydropx` del MCP de DIGITALÍSIMO Elements (`docs/ELEMENTS_MCP_WOO.md`, sección «Skydropx») con WooCommerce 11.2.1 y Skydropx 2.1.5 reales (copias oficiales de `reference/` comprobadas por sha256), sin Chrome, por JSON-RPC real contra `/wp-json/elementor/mcp`. La sonda `skydropx-mcp/probe.php` simula la plataforma con `pre_http_request` (cotización, guía firmada que comprueba la firma, webhooks; nada sale a internet) y hace lo que la plataforma deja al vincular (clave del plugin, cotización con su URL y zona, webhooks). Comprueba que la herramienta sólo aparece con Skydropx, status, auditar y corregir productos (gramos y milímetros), cotizar con el método del plugin y su caché sin tocar ningún carrito guardado, envíos, registrar el rastreo de un envío hecho a mano sin recalcular totales (webhook incluido) y verlo en la caja del plugin en la pantalla del pedido, el enlace de la guía con la sesión del administrador hasta el PDF, reenviar un pedido, permisos, bitácora sin valores y modos. Puerto 9545 (bloque 9545–9549). Se corre en la PC con `pc-run.sh` (con `reference/` copiado al worktree). |
| `elements-mcp-css.sh` | El CSS tras cada escritura del MCP de DIGITALÍSIMO Elements (`docs/ELEMENTS_MCP_CSS.md`), sin Chrome salvo M9, por JSON-RPC real contra `/wp-json/elementor/mcp` con una contraseña de aplicación, en PHP 7.4, 8.2 y 8.5 (`PHPS`). Tras cada escritura abre el borrador como su administradora (hoja `preview`), un enlace firmado nuevo de `create-preview-link` y la página publicada como visitante (hoja `frontend`), y exige que cada clase `e-…` y global del HTML tenga regla en el CSS cargado y que el `ver` cambie: M1 tres reconstrucciones con `build-composition` (`replace_children`, plantilla lienzo: el incidente del 2026-11-13), M2 `append` y `replace_children` en un contenedor, M3 `manage-elements`, M4 un enlace viejo abierto después de otra reconstrucción, M5 `update-page-settings`, M6 `publish-document` (publicar, autoguardado de una publicada y su promoción), M7 variables, clases globales y estilos predeterminados, M8 una página clásica y M9 `font-family` con varias familias y el `\n` literal (estilos calculados en Chrome, si hay puppeteer-core). R1–R6, de la revisión adversarial: lo que recibe el HTML ya entregado de una publicada (el de una caché de página) tras abrir un enlace firmado de sus cambios pendientes y su `ver`, un enlace viejo abierto tras publicar (también el de un borrador), el mismo enlace abierto cuatro veces, un proceso largo tras una herramienta que falla (paso `stuck` de la sonda), un componente usado por otra página y los ganchos de purga (`save_post`, `edit_post`, `post_updated`, `clean_post_cache`) de la promoción de `publish-document`. `ELEMENTS_ZIP=dist/digitalisimo-elements-4.3.0.185.zip EXPECT_FAIL=1` comprueba que con el código anterior fallan exactamente las comprobaciones esperadas. Las páginas y sus hojas quedan en `$OUT/php-<versión>/pages/`. Puerto 9551 (bloque 9550–9559). Se corre en la PC con `pc-run.sh`. |
| `elements-mcp-preview.sh` | El enlace de vista previa de `create-preview-link` de DIGITALÍSIMO Elements (punto 9 del dueño, 2026-11-27) de punta a punta, por JSON-RPC real con contraseñas de aplicación (administradora y autora), en PHP 7.4 y 8.2 (`PHPS`), con Hello 3.5.1 si está su ZIP de `reference/`. C: el enlace carga las mismas hojas y scripts que la publicada (salvo las que pinta en línea por diseño) y, en Chrome, sin peticiones fallidas, con el mismo JavaScript (la cuenta regresiva de PRO corre) y los mismos estilos calculados, también con enlaces bonitos, portada estática, una cabecera del constructor de temas, una página V4 del MCP, la sesión de la administradora iniciada, un widget que sólo tiene la instantánea y un enlace viejo de un borrador. A: pinta el autoguardado más nuevo que la página (también con una revisión posterior), la página si el autoguardado es viejo, y un enlace emitido sigue con su instantánea aunque el autoguardado cambie o se publique. B: 24 h por defecto, `expires_in_minutes` con tope de 7 días. S: token alterado, de otra página o con la caducidad alargada, autora sin permiso (sin revisión nueva) y cabeceras privadas. `ELEMENTS_DIR=<copia vieja> EXPECT_FAIL=1 BEFORE_FIX=…` para el código anterior. Puerto 9891 (bloque 9890–9899). Siempre como unidad systemd `digi-*`. |
| `elements-mcp-settings.sh` | Los ajustes que escribe `update-page-settings` del MCP de DIGITALÍSIMO Elements (`docs/ELEMENTS_MCP_CSS.md`, «Ajustes del documento») por JSON-RPC real contra `/wp-json/elementor/mcp` con una contraseña de aplicación y WooCommerce 11.2.1 (copia fijada, `woocommerce-pin.sh`), en PHP 7.4 y 8.5 (`PHPS`): S0 la definición; S1 kit completo y sólo `custom_css` (el resto del kit igual, leído de la base, y la página carga el CSS del kit con `--e-global-color-*` y `--e-global-typography-*`); S2 un global; S3 una página con diseño, fondo y CSS; S4 borrar con `null`; S5 ninguna opción de WordPress ni WooCommerce cambia con `post_status: publish` salvo la que se manda; S6 una publicada con un cambio pendiente de `build-composition`: `update-page-settings` no borra el autoguardado y `publish-document` publica los dos. `ELEMENTS_ZIP=dist/<zip anterior>` muestra qué falla antes del arreglo. Puerto 9771 (bloque 9770–9779). Se corre en la PC con `pc-run.sh`. |
| `elements-background-video.sh` | Vídeos de fondo de DIGITALÍSIMO Elements (`docs/ELEMENTS_FRONT_OBJECTIVE.md`, «Vídeos de fondo»: auditoría de digitalisimo.lat del 2026-11-24, la cabecera bajaba un MP4 de 8,1 MB también en el celular) en Chrome: con MP4 de 3 MB y de 1 MB y seis páginas (con y sin «Reproducir en móvil», con y sin imagen de respaldo), como visitante a 390 px y a 1 280 px, cuenta las peticiones al MP4 con cada política del sitio: U «automático» (predeterminado: el de 3 MB con imagen de respaldo no se descarga en el celular aunque lo pida, el ligero y el que no tiene imagen sí), D «lo decide cada elemento», N «nunca en el celular» (salvo el que no tiene imagen) y A «también en el celular»; E el aviso del editor (peso 3 MB > 2 MB, si se descarga en el celular, la falta de imagen de respaldo también en uno ligero). La sonda `elements-background-video/probe.php` cambia la política como la pantalla. `ELEMENTS_DIR` prueba otra copia. Puerto 9811 (bloque 9810–9819). Se corre en la PC con `pc-run.sh`. |
| `elements-page-template.sh` | La plantilla de página (`_wp_page_template`) de DIGITALÍSIMO Elements (`docs/ELEMENTS_MCP_CSS.md`, «Plantilla de página»), sin Chrome, por JSON-RPC real contra `/wp-json/elementor/mcp` y la REST de WordPress (`/wp/v2/pages/<id>`) con una contraseña de aplicación, en PHP 7.4 y 8.5 (`PHPS`): T1 y T2 `update-page-settings` con `post_title` y con `post_name` (el slug cambia y no queda como ajuste), T3 y T4 la REST con `slug` y con `title`, T5 la REST sobre un cambio pendiente de `build-composition` y `publish-document`, T6 la plantilla pedida con un autoguardado pendiente sobrevive a `publish-document`, T7 un borrador con lienzo reconstruido, retitulado y publicado, T8 `post_status: publish` con título y T9 la página pública con `page-template-elementor_canvas`; en todos, la plantilla `elementor_canvas` y los ajustes de la página quedan. La sonda `elements-page-template/probe.php` crea las páginas, lee el estado de la base y deja cada escritura de `_wp_page_template` con su pila en `template-writes.log`. `ELEMENTS_ZIP=dist/<zip anterior>` muestra qué falla antes del arreglo (4.3.0.195: T2.3, T2.4, T5.1, T6.2 y T6.3). Puerto 9801 (bloque 9800–9809). Se corre en la PC con `pc-run.sh`. |
| `elements-tanda-b.sh` | Tanda B de DIGITALÍSIMO Elements (auditoría de digitalisimo.lat del 2026-11-24) en Chrome, con WooCommerce 11.2.1 fijado (`WOO_ZIP`), DIGITALÍSIMO SEO y el tema DIGITALÍSIMO: G, plantillas globales pesadas (`docs/ELEMENTS_FRONT_OBJECTIVE.md`): el cálculo sólo en WP-Cron (apagado en el blueprint) y los avisos en «Rendimiento», en el editor del pie y de la plantilla que incrusta y en el «Análisis SEO»; H, un solo H1 en la ficha de un producto real con «Etiqueta en las fichas de producto» (`docs/fusion/f4woo.md`, §8); M, la marquesina atómica por JSON-RPC real contra `/wp-json/elementor/mcp` (`docs/ELEMENTS_MCP_CSS.md`, «Movimiento»), su pista cuando un estilo trae `animation`, y en Chrome el movimiento, el botón de pausa y «reducir movimiento». Puerto 9831 (bloque 9830–9839). Manual, en la PC. |
| `sales-kit.sh` | Kit de ventas de DIGITALÍSIMO Elements (`docs/ELEMENTS_SALES_KIT.md`) con JSON-RPC real contra `/wp-json/elementor/mcp` (contraseñas de aplicación) y Chrome: las tres herramientas `digitalisimo-sales/*` con su entrada cerrada, `create-page` de las ocho plantillas con contenedores y, con el experimento apagado, con secciones (borrador, lienzo, todos los widgets, IDs nuevos), urgencia y bloques, candados (URLs de otros sitios, cierre, enlaces, precios, WhatsApp, otro estado) sin crear nada, permisos (editora sí; autora y editora sin `edit_pages` no), cada página a 1 280 y 390 px (HTTP, JavaScript, 404/500, peticiones fuera del sitio, avisos de PHP, desborde, widgets pintados y su CSS) y el aviso al importar un ZIP sin la carga de archivos sin filtrar. La sonda `sales-kit/probe.php` lee el estado (`?digi_sk=`) y corta la red hacia fuera. Puerto 9641 (bloque 9640–9649). Borra al terminar los secretos del ensayo. Se corre en la PC con `pc-run.sh`. |
| `f8.sh` | Element Pack 10.x y Prime Slider en DIGITALÍSIMO Migración (F8, P0–P10): A/B de Prime Slider Lite y Element Pack Lite oficiales, Prime Slider Pro y Element Pack sintéticos (plugins falsos con sólo la cabecera y la cabecera simulada *clean-room*), una cabecera y un pie en cada paso de «Migrar», barrera de red, marcadores de K, presupuesto, interacción, marca, vuelta atrás y reversión. Bloque de puertos 9510–9519. |
| `backups-destinations.sh` | Destinos remotos de DIGITALÍSIMO Backups contra servidores reales que levanta quien lo corre (variables `DIGI_LIVE_CA`, `DIGI_LIVE_S3`, `DIGI_LIVE_FTPS`, `DIGI_LIVE_WEBDAV`): S3 compatible (MinIO), FTPS explícito y WebDAV sobre HTTPS con TLS verificado por una CA de prueba. `single`: las conexiones se guardan por «Servidores» (WebDAV como conexión adicional) sin secretos en claro en la base de datos, «Probar conexión» por admin-post, «Crear respaldo» hacia cada destino avanzado por ticks hasta «success» tras «transfer», «Traer al almacén» con la copia local borrada, descarga verificada por SHA-256, restauración por admin-post que revierte un cambio y «Eliminar» que borra también la copia remota. `multisite`: lo mismo con MinIO desde la red. `MODES` elige los modos. Por el semáforo de corridas pesadas y con `systemd-run --user`. |
| `backups-security.sh` | Seguridad de DIGITALÍSIMO Backups (SQLite, sin libsodium nativo: el sodium_compat de WordPress), sin Chrome. Cada modo arranca su Playground; los guardados, los respaldos y las restauraciones pasan por los handlers `admin-post` reales, con nonce y capacidad, y cada respaldo es un trabajo de la cola que la sonda avanza por ticks, como WP-Cron. `single`: frase guardada sin alterarse (comillas, barra, `<` y `&`), nonce inválido rechazado, pestaña sin secretos, respaldo firmado y restauración que revierte un cambio con el llavero conservado y fuera de `database.sql` (S1), copia manipulada rechazada sin copia previa (S3), archivo suelto sin firma con `RESTAURAR SIN FIRMA` y «sólo firmados» (S4), claves de `wp-config.php` cambiadas: fallo cerrado sin archivos y nueva escritura de la frase (S7), un respaldo creado y registrado por la clase de la versión anterior (`LEGACY_VERSION`, por defecto 1.0.58, de `dist/` o `rollback/`) restaurado con el código actual (S8) y, con `ENCRYPT=1`, respaldo cifrado restaurado en «otro servidor» escribiendo la frase (S2; con sodium_compat en php-wasm cifrar tarda unos 11 s por MiB). `multisite`: lo mismo desde la red (también S8), con el llavero en `sitemeta`, y un subsitio que no puede gestionar la seguridad (S5). `constant`: `DIGITALISIMO_BACKUPS_KEY` obliga a cifrar, la pestaña muestra su huella y nunca su valor, rechaza una frase y firma la copia previa (S6). `MODES` elige los modos. En el servidor de desarrollo se corre por el semáforo de corridas pesadas y con `systemd-run --user`. |
| `backups-steps.sh` | Tramos cortos de DIGITALÍSIMO Backups (T2) con los límites de la pila del propietario, sin Chrome ni WP-CLI, por HTTP real: un sitio de unos 200 MB (JPEG y MP4 aleatorios, textos comprimibles y miles de archivos pequeños en muchas carpetas, más unas 3 000 entradas con metadatos) se respalda con `max_execution_time=30` y `memory_limit=64M` (también para admin y WP-Cron) encolado desde la pantalla y avanzado sólo con los ticks del navegador (AJAX, con las esperas de `manual-progress.js`) y con llamadas a `wp-cron.php` (loopback cortado, como un cron del sistema por HTTP; una petición de más de 100 s se corta como Cloudflare). Mata tres peticiones a mitad de un tramo (base de datos, empaquetado y verificación) y comprueba que el trabajo sigue desde su punto de control, que ninguna petición pasó de 30 s ni de 64 MB, que las fases avanzaron por tramos y, con `unzip -t` y el `zipfile` de Python, que el ZIP es íntegro y coincide con su manifiesto. `SIZE_MB` fija los megabytes de medios. Puerto 9463. En el servidor de desarrollo se corre por el semáforo de corridas pesadas y con `systemd-run --user`. |
| `backups-backuply.sh` | Importar respaldos reales de Backuply (I9): descarga Backuply 1.6.0 de wordpress.org (versión fija), lo activa junto a DIGITALÍSIMO Backups en `origen.test` y le hace hacer un respaldo completo con su propio código, tramo a tramo (Playground no tiene MySQL: en la copia de Backuply sólo cambia la elección de su controlador de base de datos, y `backups-backuply/backuply-shim.php` le da `mysql_*` sobre el SQLite de Playground). Backups lo detecta, lo importa por REST y `verify` lo da por «sin firma»; después lo restaura con `RESTAURAR SIN FIRMA` en `destino.test` (prefijo `dst_`) y comprueba entradas, imágenes, la base de datos sin `origen.test` (salvo `guid`) e inicio de sesión. Deja el formato real en `$OUT/<modo>/formato/`. Modos `single` y `multisite`. Puerto 9581. |
| `backups-updraft.sh` | Importar y restaurar conjuntos reales de UpdraftPlus (brecha #7): descarga UpdraftPlus 1.26.14 de wordpress.org (versión fija), lo activa en `origen.test` con contenido que lleva su dirección (entrada con enlace e imagen de la biblioteca, página, plugin y mu-plugin propios) y le hace hacer un respaldo completo con su propio código (`boot_backup()`); deja su formato real en `$OUT/<modo>/formato/`. En `destino.test` (prefijo `dst_`), con Chrome y por la pantalla: sube cada pieza por «Subir un respaldo», importa el conjunto desde Herramientas, comprueba la fila «Importado» y la restaura desde la lista con `RESTAURAR SIN FIRMA`; el sitio queda con el contenido del origen y la dirección del destino, la imagen carga, nada menciona `origen.test` y quien restaura sigue dentro. Modos `single` (individual → individual), `red` (una red con el subsitio «uno» → un individual, su sitio principal) y `a-red` (individual → una red, como sitio nuevo). puppeteer-core de `PUPPETEER_PATH`, de la caché de npx o instalado (25.12.0). Puerto 9661. Se corre en la PC con `pc-run.sh`. |
| `backups-screens.sh` | Pantallas de administración de DIGITALÍSIMO Backups y, como referencia, de Backuply 1.6.0 (versión fija de wordpress.org) en Chrome sin interfaz, para la ronda «interfaz simple»: `backuply` (cada pestaña y ventana sin respaldos, un respaldo hecho con su botón «Create Backup» y su progreso, y las pestañas con él), `single` y `multisite` (cada pestaña de Backups sin respaldos, dos respaldos desde la pantalla y cada pestaña con respaldos; en la red, también el sitio principal y un subsitio). Capturas de página completa a 1 280 px en `$OUT/<modo>/shots/$LABEL/` con `metrics.json` (alto, bloques, encabezados, botones, campos, palabras, textos más largos y los `confirm()`). El sitio lleva `AUTH_KEY` y `SECURE_AUTH_KEY` propias, como uno real (setup.php reescribe las de ejemplo de wp-config.php). Detecta las pestañas de la pantalla (las cinco de antes de 1.0.74 o las cuatro de la «interfaz simple»; con éstas, también «Añadir destino», «Migrar» abierto y «Restaurar» abierto bajo su fila), así que sirve para la versión anterior y la nueva. Las metas de la pantalla se comprueban en `tests/backups-simple-screen-chrome.mjs`: aquí falla sólo si una pantalla no carga o hay un error de PHP. `LABEL=antes`/`despues` para comparar. puppeteer-core de `PUPPETEER_PATH`, de la caché de npx o instalado (25.12.0). Puerto 9591. Se corre en la PC con `pc-run.sh`. |
| `backups-e2fix.sh` | Hallazgos H9, H10 y H16 del ensayo real E2 de DIGITALÍSIMO Backups con los límites del hosting del propietario en cada petición (`max_execution_time=30`, `memory_limit=64M` y el búfer de salida de PHP activo y sin límite, como `output_buffering=On` en el PHP de Webuzo), sin Chrome, por HTTP real. Un origen (`origen.test`) con su almacén registrado en `/origen-store` (sin la constante, como otro servidor) hace un respaldo por REST; en el destino (`destino.test`, almacén en `/digi-store`) un respaldo de `BIG_MB` MiB (100 por defecto, más que `memory_limit`) se descarga con «Descargar» desde la pantalla (200, `Content-Length` y SHA-256 exactos) y se copia a SFTP en una petición web (php-wasm no tiene ssh2: la simula el mu-plugin del ensayo con un envoltorio de flujos hacia una carpeta montada), y el respaldo del origen, suelto en el almacén, se restaura por REST en el otro dominio: después, el almacén sigue siendo `/digi-store`, `status` no informa problemas del almacén y la copia previa sale disponible y restaurable. Puertos 9491 y 9492. Se corre en la PC con `pc-run.sh`, una corrida pesada a la vez. |
| `elements-installer.sh` | Instalador de DIGITALÍSIMO Elements de punta a punta en Chrome, por las pantallas reales de WordPress, con los límites de subida de un hosting típico (`upload_max_filesize = 2M`, `post_max_size = 8M`, escritos en el php.ini de php-wasm y aplicados al forzar la rotación de su runtime con peticiones a `/digi-ping.php`). `single`: el ZIP de Elements (31 MB) no entra por Subir plugin («The link you followed has expired»), el instalador sí; al activarlo con el índice inaccesible (503) explica la causa, ofrece la alternativa manual y «Reintentar» y se queda; «Reintentar» con el índice de vuelta instala y activa Elements y el instalador se borra. `network`: activado en toda la red, Elements activo en toda la red. `site`: subido en la red y activado sólo en el subsitio «uno», Elements activo sólo ahí. El índice (de `scripts/release-manifest.mjs` con los 8 ZIP de `dist/`) y el ZIP de Elements los sirve `elements-installer/server.cjs` en 127.0.0.1: el instalador sólo los acepta con el filtro de pruebas del mu-plugin del ensayo, que la lista blanca de producción no admite. `MODES=github` (opcional) instala desde la última Release real. `$OUT/<modo>/summary.json` y capturas en `shots/`. Puertos 9531–9534 y 9539. Se corre en la PC con `pc-run.sh`. |
| `pro-settings.sh` | Ajustes de los widgets de PRO que no son suyos (caso real del 2026-11-18, datos sembrados en `_elementor_data`), sin Chrome: primero con la versión publicada de Elements y Migración (ZIP de `dist/` o `rollback/`, `OLD_ELEMENTS_ZIP` y `OLD_MIGRATION_ZIP`, montados como `-publicado`) y después con la del repositorio en el mismo sitio. Un mu-plugin hace de otro plugin de condiciones de visualización. Comprueba lo pintado (`get_builder_content_for_display`) y lo guardado: con la publicada se pierden `content_width`, las condiciones apagadas y los subcampos, y una cita oculta se ve; con la nueva, Migrar recupera desde la copia, devuelve el widget de PRO con su condición encendida (oculto otra vez), una página nueva no pierde nada, el informe no tiene `pro.unmapped` y, sin WooCommerce, no pide actualizar Elements. Se corre en la PC con `pc-run.sh`. |
| `f7b.sh` | Capacidades de F7b en DIGITALÍSIMO Elements (B0–B12): acciones con destino, interacciones PRO, consultas guardadas y contextos, «Desvincular» y borrado bloqueado, filtros nuevos (también con F4-Woo, `WOO=1`), destino «Archivo», sobrescrituras del Template, datos dentro del texto, formulario condicional, slider anidado y presentación, y vuelta a 4.3.0.168. Bloque de puertos 9500–9509. |

## WooCommerce en los arneses (F4-Woo)

Todo arnés que instala WooCommerce usa la copia oficial **11.2.1** de `reference/woocommerce.11.2.1.zip` (descargada de
`https://downloads.wordpress.org/plugin/woocommerce.11.2.1.zip`, anotada en `reference/OFFICIAL-SOURCES.txt`, que no se
versiona). Su suma se copia aquí y en `tests/playground/woocommerce-pin.sh`:

```
woocommerce.11.2.1.zip  sha256 5317434cb381b5fdc7c1dd6ee258324f08c390976aaf8d1199f2a0e9a3ab8586
```

`tests/playground/woocommerce-pin.sh` (se carga con «.») hace lo mismo en todos: busca el ZIP en `reference/` del
repositorio y, en un worktree, en el del repositorio principal (o `WOO_ZIP`); comprueba la sha256 contra la anotada para
ese nombre en `OFFICIAL-SOURCES.txt` junto al ZIP (o `WOO_SOURCES`) y, para 11.2.1, también contra la copia de arriba;
lo extrae en `$OUT/woocommerce/plugin/` y lo **monta** como `wp-content/plugins/woocommerce` (`--mount`; el blueprint
sólo lo activa con `activatePlugin`, o lo activa el PHP del arnés). Deja `$OUT/woocommerce.json` (`source`, `version`,
`sha256`, `zip`, `note`), que cada arnés copia a su resumen.

- Una suma distinta, un ZIP sin anotar, una cabecera `Version:` que no coincide con el nombre o un `WOO_ZIP` que no
  existe detienen el arnés.
- Sin copia local (y sin `WOO_ZIP`), los arneses existentes instalan, como antes, la última versión de wordpress.org y lo
  anotan (`source: "wordpress.org"`): esa corrida no vale para F4-Woo. `woo-flow.sh` exige la copia (`WOO_REQUIRE=1`).
- Sólo hay 11.2.1: no existe una versión mínima hasta que haya otra copia oficial anotada.

| Arnés | WooCommerce | Resumen |
|---|---|---|
| `front-budget.sh WOO=1` | montado; `front-budget/activate.php` lo activa | `front-budget-woo*.json` → `woocommerce` (con `loaded`, la versión que cargó el sitio: otra hace fallar) |
| `interaction.sh` | montado y activo | `interaction.json` → `woocommerce` |
| `kit-roundtrip.sh WOO=1` | extraído una vez y montado en A, B y la red | `summary.json` → `woocommerce` |
| `theme-switch.sh` (`WOO=1` por defecto) | montado y activo | `theme-switch.json` → `woocommerce` |
| `conditions.sh WOO=1` | montado y activo | salida; falla si la versión cargada no es la montada |
| `design.sh WOO=1` | montado; `design/setup.php` lo activa | `summary.json` → `woocommerce` |
| `woo-flow.sh` | montado y activo; obligatorio | `summary.json` → `woocommerce` |

`brand-audit.sh` y `form-submit.sh` no instalan WooCommerce.

### WooCommerce visual (`woo-flow.sh`)

Arranca Playground en modo servidor con un solo proceso, WooCommerce 11.2.1 fijado y obligatorio, una **copia fija** de
`digitalisimo-elements/` (o `ELEMENTS_DIR`) y `digitalisimo-theme/` (`$OUT/src`; `LIVE=1` monta el árbol) y el tema
DIGITALÍSIMO activo (`THEME=block` deja el de bloques de Playground). El blueprint sólo activa los plugins y, con `NET=1`,
crea `/dos/` y `/tres/`; la tienda de cada sitio se prepara después en una petición propia de ese sitio
(`?digi_wf=setup`, `woo-flow/store.php`, idempotente): España y euros sin impuestos, compra como invitado, dos
categorías, seis productos simples (12–60 €), `pa_color` y `pa_talla` sin muestras y un variable con sus seis
combinaciones; zona «España» con «Tarifa plana» (5 €) y «Envío gratuito» desde 50 € y la zona 0 sin métodos; cupones
`DIGI10` (10 %) y `DIGIENVIO` (envío gratuito); «Contra reembolso» como pago fuera de línea; páginas clásicas
`digi-wf-carrito` y `digi-wf-pago` junto a las de bloques que crea WooCommerce; la tabla de búsqueda de atributos activa
y con actualización directa. «Retener existencias» queda vacío: la reserva de WooCommerce usa
`NOW() + INTERVAL n MINUTE`, que la base SQLite de Playground no traduce, y el pago fallaría sin él.

Cada grupo de escenarios vive en su archivo: `woo-flow/scenarios/<grupo>.cjs` (`module.exports = (api) => ({ W1: async (s) => {…} })`, con la API del conductor: `request`, `probe`, `check`, `pending`, `visitor`, `shot`, `settled`, `purchase`…), `woo-flow/setup/<grupo>.php` (preparación de cada sitio, `function( array $out, callable $fail ): array`) y `woo-flow/ops/<grupo>.php` (operaciones de la sonda, `array( op => callable )`); los grupos son `wishlist` (W1, W2, W12), `quickview` (W4, W5, W11), `swatchescart` (W6, W7, W8), `filters` (W9, W10) y `resilience` (W0.8–W0.10, W3, W13). W0–W13 juntos no caben en el tope de un escenario con la máquina cargada: se corren por grupos (`SCENARIOS`), y W11 por pago (`QV_W11=clasico|bloques`). El conductor `woo-flow/run.cjs` escribe `$OUT/summary.json` (SHA, modo, Elements, `woocommerce`, preparación de cada
sitio y, por escenario, sus comprobaciones con estado `ok`, `falla` o `pendiente`; el del escenario es `falla`,
`pendiente`, `parcial` u `ok`). Chrome sólo resuelve el sitio de prueba: nada sale a internet. La sonda
(`woo-flow/probe.php`, mu-plugin con el token de `mode.json`) atiende `?digi_wf=ping|setup|state|orders` y da por enviados
los correos.

| Escenario | Estado | Qué comprueba |
|---|---|---|
| W0 · Preparación y sin WooCommerce | ok | WooCommerce es la copia fijada y está al día en cada sitio; catálogo, zona, cupones y pago; compra de invitado; `woo/*` en 404 y nada en el front sin WooCommerce; los siete widgets conservados al guardar desde el editor sin WooCommerce (W0.8); un kit con ellos importado en sitios sin WooCommerce por los tres caminos deja los mismos marcadores (W0.9); con `NET=1`, la primera petición anónima a un sitio nuevo responde 200 (W0.10) |
| W1 · Lista de deseos de invitado | ok (también `NET=1`) | Nada en `localStorage` antes del clic; guardar, recargar, quitar con foco, otra pestaña sincronizada; ninguna petición con IDs en la URL; sin cookies; en red, un sitio no ve la lista del otro |
| W2 · Lista con sesión | ok (también `NET=1`) | «A invitado, B inicia sesión» con y sin «Añadir», «Descartar»; exportar y borrar con las acciones reales de privacidad; con `product_wishlist` de WooCommerce: Store API, mudanza, un solo exportador; en red, quitar al usuario del sitio |
| W3 · Caché de página | ok | Dos visitantes con su carrito y su lista: Chrome sirve al segundo el HTML del primero y cada uno ve su estado tras hidratar |
| W4 · Vista rápida accesible | ok (también `CORE=plugin`) | Teclado y ratón, foco al título, Tab sin salir, Escape, nombre accesible, `aria-busy` y región viva, en los dos modos y tres anchos; Ctrl+clic y sin JavaScript abren la ficha |
| W5 · Vista rápida y compra | ok (también `CORE=plugin`) | El variable en una página sin variaciones (B6: precio, imagen, disponibilidad y compra), galería en la plantilla, compra con redirección tras el POST |
| W6 · Muestras | ok (`THEME=block` para W6.4b; también `NET=1` y la línea base de 4.3.0.165) | Muestras con las metas de WooCommerce, `<select>` byte a byte, sincronía, «Limpiar», modo AJAX, sin CLS; convivencia con `wc-visual` en un tema de bloques |
| W7 · Barra de envío | ok | Cada estado frente a las tarifas que WooCommerce ofrece (calculadora del carrito clásico y Store API): «Te faltan», «Tienes envío gratis», filtros ajenos, `min_amount` convertido, dos paquetes, `requires = coupon`, sin destino y sin país |
| W8 · Cupón en el mini carrito | ok | Aplicar y quitar con foco y texto conservados, nonce caducado, avisos de WooCommerce |
| W9 · Filtros en el Loop Grid | ok (también `CORE=plugin`) | 59 comprobaciones: el mismo conjunto que la tienda nativa con y sin tabla de atributos y con «Ocultar agotados» (matriz en una petición y contrastes por HTTP), atributos con guion, sólo `digi_price_min` con el filtro de PRO, dos categorías con «O», orden por precio, cinco cambios en 200 ms = una petición, Atrás y Adelante, coordinador propio y sólo donde hay un filtro F4-Woo |
| W10 · Filtros en la tienda | ok (también `CORE=plugin`) | El widget Productos con «Consulta actual» se filtra con los parámetros nativos, la paginación conserva el filtro, «Limpiar» con `nofollow`; un Loop Grid con «Consulta actual» no se filtra y el editor lo dice |
| W11 · Compra en modo de prueba | ok (`QV_W11=clasico` y `bloques`, también `CORE=plugin`) | Vista rápida → mini carrito sin barra (sin destino) → calculadora → mini carrito con la barra → cupón → pago con «Contra reembolso» → pedido recibido, con el pago clásico y con el de bloques |
| W12 · Seguridad | ok (también `NET=1`) | `GET woo/cards` 405; `woo/wishlist` 409, 401 y 403 según el caso sin escribir; `woo/quick-view` 403 con un `widget_id` ajeno y 404 con un producto privado; nonces y permisos |
| W13 · Vuelta atrás | ok | Con 4.3.0.165 los widgets nuevos no pintan nada, el bucle con `digi_price_*` queda vacío y el editor los borra al guardar; recuperación por revisiones; desde 4.3.0.166 la guarda hacia delante conserva un widget futuro al guardar |

| Variable | Por defecto | Qué hace |
|---|---|---|
| `SCENARIOS` | W0–W13 | escenarios a correr |
| `KEEP=1` | — | prepara las tiendas y deja el sitio arrancado (`$OUT/env.json` sirve para correr `run.cjs` a mano) |
| `CORE=plugin`, `ELEMENTOR_PIN` | `bundled`, `4.3.5` | plugin Elementor de downloads.wordpress.org junto a Elements |
| `NET=1` | — | red de subdirectorios servida como `http://playground.test` (Chrome y Node la resuelven al puerto) |
| `CACHE=1` | — | caché de elementos del núcleo a 24 h (si no, desactivada) |
| `THEME` | `digitalisimo` | `block`: el tema de bloques de Playground (W6, convivencia con `wc-visual`) |
| `QUICK=1` | — | un solo ancho; no vale para la aceptación |
| `PORT` | 9491; 9492 con `NET=1`; 9493 con `CORE=plugin` | el bloque 9490–9499 es de este arnés (9494, el sitio sin WooCommerce de W0); cualquier otro puerto se rechaza, y `design.sh` y `kit-roundtrip.sh` rechazan este bloque |
| `OUT`, `TMPDIR` | `/var/tmp/digi-f4/woo-flow-<modo>`, `/var/tmp/digi-f4/tmp` | resultados y temporales (2 GB libres) |

```bash
SCENARIOS=W0 bash tests/playground/woo-flow.sh                 # → /var/tmp/digi-f4/woo-flow-normal/summary.json
KEEP=1 bash tests/playground/woo-flow.sh                       # tienda lista en http://127.0.0.1:9491
```

## A/B de adaptadores de Element Pack

`legacy-ab.sh` comprueba en WordPress Playground (red Multisite con un subsitio) que una página guardada con un widget `bdt-*` se ve igual con Element Pack activo que sólo con DIGITALÍSIMO Elements. Necesita la copia local de referencia en `reference/bdthemes-element-pack/`, que no se versiona ni se publica.

```bash
bash tests/playground/legacy-ab.sh                  # todos los widgets con casos en tests/legacy/
bash tests/playground/legacy-ab.sh bdt-accordion    # uno o varios, separados por comas
```

Fases por widget, caso y sitio:

- **A**: Element Pack 9.9.1 activo con todos sus módulos encendidos; se guarda la firma de contenido (textos visibles, enlaces e imágenes) y el `_elementor_data` original.
- **B**: Element Pack desactivado en la red; la misma página se muestra con el adaptador. Se compara la firma, se verifica que el editor recibe los ajustes ya traducidos y que el CSS regenerado contiene los fragmentos de `_expect_css`.
- **C**: la herramienta de migración traduce el documento; la firma debe seguir igual.
- **E**: con DIGITALÍSIMO Migración desactivado, el documento convertido se pinta sólo con DIGITALÍSIMO Elements y no conserva identificadores heredados.
- **D**: se restaura la copia y el `_elementor_data` debe ser idéntico al original.

Cada `tests/legacy/bdt-*.json` es un objeto `caso → ajustes guardados`. `_expect_css` lista fragmentos de CSS esperados y `_known` documenta diferencias deliberadas por tipo (`text`, `links`, `images`), que se informan pero no fallan. La caché de elementos de Elementor se desactiva en la prueba: Element Pack no marca como dinámicos sus widgets.

Opciones de los casos (`tests/legacy/*.json`):

- `_widget`: tipo de widget del caso cuando el archivo no es `bdt-*` (extensiones `ext-*.json`).
- `_section`: ajustes de la sección que contiene el widget (figuras del Shape Builder en secciones).
- `_expect_html`: fragmentos que deben aparecer en el HTML de la fase B.
- `_acf`: valores de ACF que se guardan en la página del caso con `update_field()` (clave del campo => valor; requiere `EXTRA_PLUGINS=secure-custom-fields`).
- `BLOG=1` o `BLOG=2` limita las cuatro fases a un sitio, en su propio proceso: bbPress arrastra estado entre sitios y entre shortcodes de un mismo proceso, así que sus listas se validan sueltas y, si hace falta, por sitio.
- Fase B, guardado desde el editor: cada página se vuelve a guardar con `ajax_save()` a partir de lo que carga el editor y debe seguir pintando lo mismo con el widget heredado aún en el documento (`editor_resave`); después se restaura el `_elementor_data` original para las fases C y D.
- `_options`: opciones del sitio que se fijan sólo durante el caso y se restauran después (por ejemplo, la clave de Google Maps de Element Pack).
- `__TEMPLATE__` y `__POST__` en cualquier valor se sustituyen por el ID de la plantilla de Elementor y de la entrada de prueba que crea `legacy-setup.php` en cada sitio, junto con el menú «Principal».

Con `FAKE_PLUGINS=1`, `legacy-ab.sh` monta los plugins de `tests/playground/fake-plugins/` en las rutas que Element Pack exige a sus widgets de integración (Contact Form 7, Give, Charitable, EDD, WPForms…). Sólo registran el shortcode del plugin e imprimen sus atributos, así que la fase A y la B se comparan por el shortcode exacto que arma cada una. No se publican.

Con `EXTRA_PLUGINS=slug,…`, `legacy-ab.sh` instala esos plugins reales de wordpress.org y los activa en la red; `legacy-content.php` crea después su contenido de prueba en cada sitio y deja sus IDs como marcadores: `bbpress` (foro, tema, respuesta y etiqueta: `__BBP_FORUM__`, `__BBP_TOPIC__`, `__BBP_REPLY__`, `__BBP_TAG__`) `secure-custom-fields` (grupo «Digi A/B» en páginas: repetidor `field_digi_ab_faq` con `question`, `answer`, `photo` y `target`, galería `field_digi_ab_gallery` y dos adjuntos: `__ACF_IMAGE_1__`, `__ACF_IMAGE_2__`) y `woocommerce` (instala WooCommerce en cada sitio y crea cuatro productos con categoría, uno destacado y otro en oferta: `__WC_PRODUCT__`). Por ejemplo:

```bash
EXTRA_PLUGINS=woocommerce bash tests/playground/legacy-ab.sh bdt-wc-products,bdt-wc-add-to-cart
```

`migrate.sh` prueba «Migrar toda la red» de punta a punta en Chrome real: una red de Playground servida como `http://playground.test` (una red no admite puertos; Chrome la resuelve al puerto local con `--host-resolver-rules`), con Elementor activado en toda la red y Element Pack en cada sitio. Firma cada página de los dos sitios (textos, enlaces, imágenes y, en los alias, el estilo calculado de cada elemento), pulsa el único botón de la pantalla de red, espera al resumen y comprueba que cada sitio queda sin esos plugins, sobre el núcleo incluido, con el contenido de Element Pack, su revisión y los alias convertidos con copia del original, y con las mismas páginas; en el subsitio, el CSS adicional que nombra las clases de la Cuadrícula de marcas mantiene ese alias y el informe lo explica. Necesita la copia de referencia de Element Pack (`EP_DIR`).

`migration-report.sh` comprueba en Playground Multisite la pantalla de red (Red → Ajustes → Migrar a DIGITALÍSIMO), con su único botón «Migrar toda la red» y el estado de cada sitio con el enlace a su herramienta, y la del sitio, con su único botón «Migrar» y el motivo de cada widget sin adaptador.

`form-submit.sh` envía en Playground Multisite (sin Element Pack) una página con `bdt-contact-form`, otra con `bdt-webhook-form` y otra con `bdt-mailchimp` por el AJAX de PRO Elements en cada sitio, y comprueba el correo (destinatario, asunto, `Reply-To`, mensaje), la petición al webhook (URL y campos) y la llamada a la API de Mailchimp (audiencia y clave que Element Pack guardaba en sus ajustes, correo y `FNAME`).

`interaction.sh` incluye además una página por widget fusionado y por alias (`digitalisimo-logos`, `digitalisimo-brand-carousel`, `digitalisimo-brand-grid`, `digitalisimo-logo-grid`, `digitalisimo-advanced-button`, `digitalisimo-creative-button`, `digitalisimo-icon-nav`, `digitalisimo-icon-mobile-menu`, `digitalisimo-fancy-tabs`, `digitalisimo-content-switcher`) con ajustes del esquema de antes: comprueba que el alias traduce sus ajustes, conserva sus clases CSS y responde igual (carrusel, detalles, globo, aspecto del botón, barra, pestañas con plantilla).

`interaction.sh` arranca Playground en modo servidor (sitio simple, porque Multisite no admite puertos personalizados) y, con Chrome sin interfaz (`puppeteer-core`, ruta en `PUPPETEER_PATH`), comprueba en una página por widget heredado que el acordeón abre su segundo elemento, las pestañas cambian de panel, el deslizador propio, el carrusel de logos, el carrusel de medios y el deslizador de diapositivas avanzan con la flecha, la marquesina se pausa, el comparador de imágenes responde al teclado, el menú vertical despliega su submenú, el botón de desplazamiento vuelve al inicio y el panel lateral se abre con su botón y se cierra con Escape; en cada página exige que no haya errores de JavaScript, recursos 404 ni widgets ocultos por una animación de entrada que no empieza. Los casos están en `interaction/cases.json` (`__SITE__` y `__TEMPLATE__` se sustituyen al crearlos).

## Núcleo de Elementor incluido

DIGITALÍSIMO Elements trae el núcleo de Elementor (`digitalisimo-elements/elementor/`). Por defecto los arneses instalan además el plugin Elementor de wordpress.org, que manda y deja inactivo el núcleo incluido. Con `CORE=bundled`, `legacy-ab.sh`, `interaction.sh`, `form-submit.sh` y `migration-report.sh` no lo instalan y todo corre sobre el núcleo incluido: es el escenario final de un sitio que ya retiró Elementor, Elementor Pro y Element Pack. En `legacy-ab.sh` Element Pack se activa en la fase A sobre ese mismo núcleo.

```bash
CORE=bundled FAKE_PLUGINS=1 EXTRA_PLUGINS=woocommerce,secure-custom-fields bash tests/playground/legacy-ab.sh
CORE=bundled bash tests/playground/interaction.sh
```

`interaction.sh` abre además el editor de Elementor como administrador y exige panel, vista previa y ninguna respuesta de error; un mu-plugin de prueba deja en `fatal.log` los errores fatales de cada petición, también las AJAX del editor.

`slider.sh` arranca Playground en modo servidor con el núcleo incluido y una página con cinco Slider Optimizado (onda de diez copias de una imagen en modo múltiple con espejo, doce logotipos distintos, onda repetida con espejo, logotipos en una sola pasada y una instancia lejana tras un separador de 3000 px), con imágenes PNG creadas como adjuntos. Chrome comprueba en escritorio y en móvil que no hay errores ni recursos 404, que las instancias cercanas arrancan pronto y la lejana al llegar, que la pista de la onda se recorta a dos mitades con la duración en proporción (la velocidad de sus ocho copias en 60 s) mientras los doce logotipos distintos se conservan enteros, que la pasada única conserva el final, que la pista mide dos grupos exactos y el cierre del bucle salta un grupo, que el movimiento no pierde fotogramas, que al pasar a tableta vuelven los elementos apartados, que ningún grupo mide más que sus elementos (Firefox dejaba un hueco al medir por contenido), que sin JavaScript el movimiento arranca solo a los tres segundos y, si hay Firefox instalado (`/snap/bin/firefox`, `/usr/bin/firefox` o `FIREFOX_PATH`), repite en él las comprobaciones de marcha, uniones y cierre del bucle.

`core-switch.sh` instala el plugin Elementor en la versión fijada `ELEMENTOR_PIN` (por defecto 4.3.5, la del núcleo incluido; desde downloads.wordpress.org), crea en una red páginas con widgets de Elementor, Pro y DIGITALÍSIMO bajo el plugin Elementor, lo borra (con sus traducciones) y comprueba que el núcleo incluido las pinta igual (texto, enlaces, imágenes y CSS), en español, con un kit por sitio, aceptando los complementos que exigen `elementor` y sirviendo desde el núcleo las rutas antiguas guardadas en el contenido. Cada sitio se pinta en su propia petición: Elementor guarda en caché los documentos por ID sin distinguir el sitio. Con Elementor instalado pero desactivado, la lista de plugins (`WP_Plugins_List_Table`) lo sigue llamando «Elementor» por «Elementor.com» con su nota, sin que la identidad lo convierta en un segundo «DIGITALÍSIMO Elements», no lo cuenta como desinstalable, y el paso siguiente lo borra con el núcleo incluido cargado. En cada sitio y fase comprueba además el valor por defecto de `font-display` de F-front: `default_option_elementor_font_display` no existe con el plugin Elementor (ni antes ni después de la transición) y existe, con `swap`, sobre el núcleo incluido tras la transición (D3).

## Identidad propia del constructor

`brand-audit.sh` arranca un sitio en español sólo con DIGITALÍSIMO Elements y su núcleo incluido (Playground con un solo worker), y lo recorre en Chrome en español y en inglés. La fila del plugin Elementor original instalado queda fuera de esta auditoría a propósito (sus cabeceras se muestran tal cual); la cubre `core-switch.sh`.

- Todas las pantallas del menú del constructor, el escritorio, los plugins, las páginas y el editor de bloques.
- La app de kits.
- El editor del constructor: su pantalla de carga, su menú y la biblioteca de plantillas.
- El frontal, como administrador y como visitante.

Anota cada aparición visible de «Elementor» (textos, títulos, atributos accesibles, imágenes y logotipos, incluidos el icono del menú y los SVG de las barras superiores) y la meta `generator` del HTML público. Guarda capturas y el marcado de las barras en `$OUT` y falla si queda alguna. Los registros técnicos de «Información del sistema» (rutas y clases PHP) no cuentan: son identificadores.

También mide los colores calculados de cada elemento visible de la administración y del editor (texto, fondo, degradados, bordes, contorno, sombras, relleno y trazo de SVG, con `::before` y `::after`) y falla si uno es de la paleta de Elementor: así una versión nueva del núcleo no puede reintroducirla sin que se note.

### Nada hacia los plugins de origen

La misma corrida falla si algo apunta a un plugin de origen. `brand-audit/vendors.json` es la lista única de dominios: Elementor, Elementor Pro, PRO Elements, Element Pack, Prime Slider y los futuros (Divi, Betheme, GeneratePress, Bricks). También incluye:

- Mixpanel, sólo si lo llama el núcleo.
- Las fichas y descargas de wordpress.org de los plugins y temas de origen.
- Los vídeos de muestra del proveedor. `vendors.cjs` los regenera desde el código en cada corrida.

La clasificación es siempre por host. Por eso los identificadores internos (clases, slugs, `admin.php?page=elementor*`, rutas de `digitalisimo-elements/elementor/assets/`) nunca cuentan.

| Fuente | Qué se registra | Severidad |
|---|---|---|
| Navegador | Toda petición, también la de iframes de otro origen (sin aislamiento de sitios); navegaciones, redirecciones y ventanas nuevas (`popup`, `window.open`). Chrome resuelve todo host externo a `NOTFOUND`, así que nada sale a internet. | Falla |
| DOM | `href`, `src`, `srcset`, `action`, `poster`, `data-*`, `style`, `on*`, valores de campos, estilos calculados con `url()` (también `::before`/`::after`), texto con un dominio del proveedor, shadow DOM abierto y `<template>`. Se revisa en cada marco del sitio, en `about:blank` y en `srcdoc`, visible u oculto. | Falla |
| Latente | Scripts en línea y plantillas (`script#handle-js-extra`/`-js-before` lleva a la llamada PHP), datos globales del constructor y respuestas AJAX/REST con URL del proveedor. | Informe; con `LATENT=fail`, falla |
| Servidor | `probe-http.php`, un mu-plugin de la prueba, registra con `pre_http_request` (prioridad `PHP_INT_MAX`) cada petición con su pantalla (cookie `digi_screen`), contexto (AJAX, REST, cron) y llamador. También `wp_redirect`, la cabecera `Location` y `pre_wp_mail`. Va a `$OUT/http.jsonl`. | «salió», redirección y correo fallan; «bloqueada» (otra guarda ya respondió) es informe |
| Cron | `brand-audit/cron.php` ejecuta los eventos programados de los plugins y la telemetría del núcleo al terminar cada idioma. | Como el servidor |
| Sondeo | Los enlaces propios que redirigen (`go_*`, `elementor-one-upgrade`, `elementor-connect`, `action=authorize`) y las páginas `admin.php?page=` no visitadas se piden sin seguir la redirección. Nunca se piden `admin-post.php` ni acciones. | Falla |
| Netlog | `$OUT/netlog.json` de Chrome: hosts del proveedor que nadie atribuyó a una pantalla (workers, preconexiones). | Falla |

Una URL de YouTube, Vimeo, Dailymotion o VideoPress en el contenido (frontal y vista previa), o en los datos y plantillas de los widgets de vídeo, es un servicio: sólo falla si es un vídeo del proveedor. En la administración, cualquier vídeo que se cargue falla.

Opciones:

- `SCOPE=quick` recorre las pantallas de siempre, más la red, el DOM, el servidor y el cron. El frontal como visitante se revisa en una sesión sin cookies, con red, DOM y cabeceras HTTP. `SCOPE=full`, por defecto, añade:
  - pantallas de conexión, apps, roles, información del sistema, MCP, envíos y tipos de contenido del constructor;
  - pantallas de WordPress: temas, actualizaciones, medios y entrada nueva;
  - Migración, montado y activo;
  - cada pestaña de Ajustes y Herramientas, el diálogo «Añadir plantilla» y cada botón de la barra superior de Editor One;
  - las rutas de la app de kits y del Theme Builder;
  - en el editor: cada pestaña de la biblioteca, el panel de un widget seleccionado (con su enlace de ayuda), los vídeos con su valor por defecto, los ajustes del sitio y de la página, revisiones, navegador, atajos, buscador, notas, el menú contextual y cada botón de su barra;
  - las pantallas de F7a: la sección «Preset de estilo» y el menú contextual de presets (con el diálogo «Guardar estilo como preset…»), la pestaña «Presets de estilo» de Ajustes del sitio (con el diálogo de borrar), el degradado avanzado, «Máscara», el popover «Patrón», el aviso y el estado del sticky, los controles de documento y, en la cabecera, la prioridad de la plantilla; un control o una sección que no aparece es un error. Antes de cada paso, `reset` deja el editor limpio (cancela los diálogos, cierra sólo los paneles laterales abiertos, vuelve al modo edición y abre el panel) y `settle` espera a que haya documento actual y ningún elemento de la vista previa con su render remoto pendiente: si el del widget de vídeo vuelve mientras se abre o se cierra «Ajustes del sitio», el núcleo lanza en `onModelRemoteRender` y el editor queda sin documento para el resto de los pasos (también se espera, sin anotar nada, antes de cada estado previo del editor). El menú contextual se abre con el evento `contextmenu` sobre el elemento de la vista previa (el clic derecho queda de respaldo). Con un tema de bloques, la vista previa de la cabecera no se adjunta: si el panel no tiene «Ajustes de la página», la prioridad se comprueba en la configuración del documento (etiqueta y ayuda) y queda una nota. La sección «Privacidad» de «Rendimiento» se audita aparte. El paso `setup-f7a.php` siembra el preset `marca-titulo`;
  - un popup y una cabecera en el editor;
  - cada menú de la barra de administración del frontal.
- `STATE=kit` importa un kit sintético de terceros y audita la App de importación, la pantalla «Kits» y las páginas importadas (ver «Kits de Elementor»).
- `STATE=migrado` prepara un sitio que viene de Elementor: telemetría y beta activas, instalación de hace 60 días, cuenta conectada con un token ficticio y las cachés remotas guardadas. Las cachés (`brand-audit/migrado.json`) las descarga el arnés con `curl`; si una falla, se guarda un ejemplo con URL del proveedor.
- `ORIGINAL=1` instala el plugin Elementor de wordpress.org, inactivo, y un Elementor Pro con sólo sus cabeceras. Sus filas (`tr[data-plugin]`, la tabla de actualizaciones y su ventana de detalles) quedan excluidas, y también las imágenes que piden. La nota propia `digitalisimo-plugin-note` no se excluye. La exclusión debe aplicarse al menos una vez en `plugins.php`; si no, la corrida falla. En el servidor sólo se permite que WordPress consulte en wordpress.org las actualizaciones y traducciones del plugin instalado.
- `LATENT=fail` hace fallar también lo latente.

Las excepciones van en `brand-audit/allow.json`, cada una con pantalla, URL, fuente y motivo. Una excepción que no se use en toda la corrida falla. El informe agrupa las fallas por fuente, pantalla y dominio, con dos ejemplos y su ubicación (selector, script o llamador PHP). Después resume por dominio. El detalle completo queda en `$OUT/vendor-urls.json`, con un resumen por dominio y por pantalla.

```bash
OUT=/tmp/aud LOCALES=es_MX PORT=9449 bash tests/playground/brand-audit.sh            # completa, un idioma
SCOPE=quick STATE=migrado bash tests/playground/brand-audit.sh                         # sitio que viene de Elementor
ORIGINAL=1 bash tests/playground/brand-audit.sh                                        # con el plugin original instalado
```

`tests/elements-vendor-static.mjs` hace la misma revisión sin Playground sobre el código editable de DIGITALÍSIMO Elements. Busca los dominios de `vendors.json` y los vídeos del proveedor en `core/`, `modules/`, `license/`, `assets/js` (fuente y minificado), `plugin.php`, `pro-elements.php` y `digitalisimo-*.php`. Los comentarios no cuentan. Las excepciones, cada una con su motivo, están en `tests/elements-vendor-static.allow.json`; una excepción sin uso falla. El núcleo incluido (`elementor/`) no se revisa ahí.

## Kits de Elementor (etapa K)

`kit-roundtrip.sh` prueba el importador y el exportador de kits de DIGITALÍSIMO Elements en Playground (modo servidor, un worker por sitio) y Chrome sin interfaz. Nada sale a internet: Chrome resuelve `a.test`, `b.test` y `playground.test` a sus puertos y todo lo demás a `NOTFOUND`, y en PHP el simulador de red (`kit-roundtrip/net-sim.php`, en `pre_http_request` con prioridad `PHP_INT_MAX - 1`, después del proxy de medios de K) anota cada petición que el producto deja salir, con su host, si el contexto de K estaba activo y quién la pidió. Sólo sirve los hosts de demostración de los kits sintéticos desde `$OUT/shared/remote/`; el sitio A y el proveedor reciben un error.

- **A** (`http://a.test`, puerto 9461) se prepara una vez con `kit-roundtrip/cases.json`: cada documento se guarda con `Document::save()`, como el editor. Tiene los 44 widgets propios visibles, el Slider Optimizado y los 7 alias, los rasgos, los tres motores de condiciones, el Theme Builder en cinco ubicaciones, popup, loop con plantilla alterna y filtro de taxonomía, formulario, menús, fuente e iconos propios, kit con globales, valores por defecto y fondo con imagen, separadores `digi-*` y máscaras. `setup-a.php` vuelca además los controles de todos los widgets registrados (inventario en tiempo de ejecución, §9.2) y las referencias que anotó (`refs.json`): todo control que parece guardar un ID (consultas, plantillas, menús, usuarios) tiene que estar en el registro de referencias de K, en lo que el núcleo ya traduce (según el método de importación de cada widget, que se vuelca como `import`: el rasgo de PRO filtra por nombre y Loop Grid, Plantilla y Nav Menu sólo traducen lo suyo) o en `tests/sources/kits/no-reference.json` con su motivo, y nunca en dos de esos sitios a la vez, y A exporta su kit por REST (el cuerpo de la App) y por `wp digitalisimo-elements kit export`.
- **B** (`http://b.test`, puerto 9462) es un sitio nuevo en cada escenario: sin el contenido por defecto y con los autoincrementos de entradas y términos desplazados a 100000, así un ID de A sin traducir nunca coincide por azar (`unresolved:<id>`).
- **La red** de R6 (`http://playground.test`, puerto 9463) tiene el sitio 2 en `/sub/` y el 3 en `/tercero/`, un administrador del sitio 2 sin `unfiltered_html` y `upload_filetypes` sin SVG.

| Escenario | Qué comprueba |
| --- | --- |
| R1 | Ida y vuelta en «nuevo» por la pantalla «Kits» y por `--mode=fresh`: firma de datos de A igual a la de B (con IDs de elemento y referencias resueltas), export(A) = export(B), REST = WP-CLI (también el kit exportado: los mismos archivos y el mismo JSON), render en 360, 768 y 1280 px (≤ 0,5 % de píxeles, sin errores JS ni 404) y ninguna petición al host de A (A1, A2, A4, A6). |
| R1c | El cuerpo exacto de la App, capturado en Chrome (la prueba no sale de la App hasta que termina su último runner), y una variante con selección parcial (CV-14). |
| R2, R3, R3b | Kits de terceros sintéticos (marketplace, Pro 3.x en 2.0 y 1.x) en «agregar» sobre B vacío, frente al `expect` de su spec; R2 aplica después los ajustes del kit y R3 abre el editor con un widget desconocido (A3, A4, A14). |
| R4, R4v4 | «Sólo agregar» sobre B con contenido de choque (y, en R4v4, variables y clases v4): lo previo no cambia y el kit se compara campo a campo (A6, A7). |
| R5 | Reimportar el mismo kit no crea filas ni archivos (A8). |
| R6 | Importación en el sitio 2 de la red: los sitios 1 y 3 y `sitemeta` no cambian (A9). |
| R7 | Sin proveedor: `file_url`, `source=cloud` y `process-media` responden 403 y nadie llega a sus dominios (A5). |
| R8 | Revertir deja B como su instantánea; cada documento que creó la sesión sale de B, como hace el núcleo: páginas y entradas a la papelera (D16) y plantillas borradas del todo (`Document::delete()`), y lo que B ya tenía no cambia (A10). |
| R9 | Permisos (una editora recibe un rechazo: 404 del núcleo, o 401/403) y ZIP hostiles construidos en la prueba (A11). |
| R10 | Un kit subido en Plantillas llega al importador de kits con un token de un solo uso (CV-16). |
| R13 | Con `SLOW=1`: cien imágenes en un host lento; ninguna petición REST pasa de 25 s (A13). |

Los tres sitios usan el tema DIGITALÍSIMO (`digitalisimo-theme/` del repositorio, montado y activado en la preparación, antes de cualquier instantánea) y la misma identidad (nombre y descripción), que nunca viaja en un kit: un tema de bloques pinta su propia navegación de reserva y no imprime las ubicaciones del Theme Builder, así que la comparación de capturas mediría el tema y no el kit. Una editora no ve las rutas del importador (el núcleo sólo registra el módulo de kits con `manage_options`): recibe 404, no 403, y R9 lo acepta como rechazo.

Opciones: `SCENARIOS=R1,R4`, `QUICK=1` (R1 sólo por REST, R4 y R9; no vale para la aceptación), `CORE=plugin` (el plugin Elementor de wordpress.org instalado y activo; para R1 y R3), `WOO=1` (WooCommerce: plantillas de producto, productos, variaciones e imagen de categoría), `SLOW=1`, `KIT_GOLDEN=write` (reescribe `kit-roundtrip/golden/` con la firma de R1, que las corridas siguientes comparan) y `PREPARE=a|b` (sólo prepara ese sitio y lo deja arrancado). Con `WOO=1` (F4-Woo) una corrida completa pasa de los 10 min, así que se reparte: `R1_VIA=pantalla|wp-cli` (R1 sólo por esa vía, sin la comparación REST = WP-CLI), `RENDER=<regex>` (R1 captura sólo la portada y las páginas cuya clave cumple la expresión), `REUSE_A=<OUT>` (reutiliza el kit, la firma y las referencias de A de otra corrida del mismo árbol para R4, R4w, R5, R6 y R8), `R4w` en `SCENARIOS` (el paso de R4 con la versión anterior a F4-Woo en B: los widgets quedan como marcadores y no entra ningún atributo, variación ni muestra), `PREV_ZIP` o `PREV_ELEMENTS` (ese paquete anterior; por defecto el de `dist/`), `EXPORT_POST_TYPES` (lo que exporta A, como la App con «Editar contenido» y WP-CLI con `--post-types`; con `WOO=1` vale `post,product`, y vacío reproduce el defecto de K que pierde las taxonomías de los tipos propios) y `ELEMENTS_DIR` (otra carpeta de Elements para A, B y la red, p. ej. un ZIP publicado extraído, para comparar con la versión anterior). Los puertos son 9461, 9462 y 9463 (`PORT_A`, `PORT_B`, `PORT_NET`); el arnés rechaza los de otros arneses y sólo libera un puerto ocupado por una corrida anterior suya. `OUT` (por defecto `/var/tmp/digi-k/kit-roundtrip`) y `TMPDIR` necesitan 2 GB libres. WP-CLI corre dentro del sitio (`kit-roundtrip/cli.php`) con `wp-cli.phar`, que el arnés descarga una vez a `KIT_CACHE` (o `WP_CLI_PHAR`). Los sitios montan una copia fija de `digitalisimo-elements/` y `digitalisimo-theme/` tomada al empezar (`$OUT/src`, con la lista de archivos sin confirmar en `summary.json`), así un cambio en el árbol a mitad de corrida no mezcla versiones entre escenarios; `LIVE=1` monta el árbol de trabajo.

`SCENARIOS=RX KIT=<ZIP>` es un diagnóstico que no cuenta para A1–A14: importa ese ZIP en «agregar» sobre un B vacío y anota cada runner y los errores fatales (sirve, por ejemplo, para aislar qué parte de un kit rompe una importación).

`$OUT/summary.json` guarda el SHA (y, en `src`, los archivos sin confirmar de la copia montada), los escenarios con su duración y sus problemas, la petición REST más lenta de toda la corrida (A13 suma cada escenario: `rest-all.jsonl`) y el estado de A1 a A14; un error fatal de cualquier escenario (`fatal-all.log`) hace fallar la corrida; antes de publicar se copia a `docs/fusion/k-kits-evidence.json`. Las diferencias aceptadas entre A y B están en `kit-roundtrip/known.json` (una entrada puede limitarse a unos valores con `valor_a` y `valor_b`; y, en su lista «opciones», las opciones que WordPress o el constructor escriben solos, como `fresh_site`, `*_children` o `elementor_log`, cada una con su motivo). Las cachés derivadas (condiciones del Theme Builder y conjuntos de iconos) no se aceptan por nombre: la instantánea las guarda decodificadas y se comparan por contenido, iguales o, en «agregar», sólo con entradas nuevas. Las metas del kit también se comparan por contenido, sin las marcas que el constructor reescribe en cada guardado (versión, índice de clases globales). En `uploads` sólo se aceptan los temporales de K (`digitalisimo-elements/tmp/<token>/`) con su `.htaccess` y su `index.php` y con la limpieza `digitalisimo_elements_kits_cleanup` programada; la copia extraída del núcleo (`elementor/tmp/`) debe desaparecer. R1 compara además capturas con zonas quitadas (`display: none` en A y en B) declaradas en `known.json` («capturas»: el código QR, la caja de autor, autor y comentarios de una entrada), cada una con su motivo y lo que nunca debe viajar en un kit propio (opciones internas, metas efímeras, correos, comentarios, contraseñas, webhooks) en `kit-roundtrip/not-exported.json`, cada entrada con su motivo; una entrada que no se usa hace fallar la corrida. Los kits de terceros son sintéticos y deterministas (`tests/sources/kits/`, con `build.mjs` y `fixtures.lock.json`): ningún kit real entra en el repositorio.

```bash
OUT=/var/tmp/digi-kits bash tests/playground/kit-roundtrip.sh
SCENARIOS=R1 QUICK=1 bash tests/playground/kit-roundtrip.sh
SCENARIOS=R2,R3 CORE=plugin bash tests/playground/kit-roundtrip.sh
SCENARIOS=R6 bash tests/playground/kit-roundtrip.sh
SCENARIOS=RX KIT=/var/tmp/digi-k/mi-kit.zip bash tests/playground/kit-roundtrip.sh
SCENARIOS=R1 SLOW=1 bash tests/playground/kit-roundtrip.sh
OUT=/var/tmp/digi-aud-kit PORT=9464 SCOPE=quick STATE=kit bash tests/playground/brand-audit.sh
OUT=/var/tmp/digi-aud-kit-full PORT=9464 SCOPE=full STATE=kit bash tests/playground/brand-audit.sh
OUT=/var/tmp/digi-aud-kit-envato PORT=9464 SCOPE=quick STATE=kit KIT_FIXTURE=tercero-envato bash tests/playground/brand-audit.sh
```

`brand-audit.sh STATE=kit` (puerto 9464 por defecto) importa el kit sintético `KIT_FIXTURE` (por defecto `tercero-pro3`) con `wp digitalisimo-elements kit import`, con el sitio ya en marcha (`brand-audit/kit-cli.php` y el `wp-cli.phar` local de `KIT_CACHE`), y, con cualquier `SCOPE`, recorre además la App de importación (`#/import-customization`, `/content` y `/complete`), la pantalla «Kits» con el informe de esa sesión y cada documento importado (la vista previa de los borradores de «agregar»).

## Presupuesto del front y puerta de PRO (F-front)

`front-budget.sh` arranca Playground en modo servidor (`PORT`, por defecto 9441: no correrlo a la vez que `brand-audit.sh`) con una **copia fija** del plugin tomada al empezar (`$OUT/src`, como `kit-roundtrip.sh`; `LIVE=1` monta el árbol), crea una página `digi-fb-<caso>` por caso de `front-budget/cases.json` y mide cada una en Chrome sin caché. Con el modo normal compara con `front-budget/baseline.json`; los demás modos sólo exigen su `expect` y guardan `front-budget-<modo>.json`. Cada resultado anota la versión y la huella de `ELEMENTS_DIR`, el SHA de git, el modo y la duración.

| Variable | Por defecto | Qué hace |
|---|---|---|
| `ELEMENTS_DIR` | `digitalisimo-elements/` | carpeta del plugin medido (p. ej. el ZIP publicado de una versión anterior, extraído) |
| `BASELINE_FILE`, `BASELINE=write` | `front-budget/baseline.json` | línea base del modo normal; `write` la guarda (con `LIGHTHOUSE=1`, en la misma pasada) |
| `EXPECT=0` | `1` | sólo mide: no exige `expect` ni compara (la medición «antes» de una versión sin la puerta) |
| `CASES=a,b` | los del modo | casos a medir; por defecto los que nombran el modo en `modes` (sin `modes`, sólo el normal) |
| `LIGHTHOUSE=1`, `LIGHTHOUSE_PATH` | la carpeta de `puppeteer-core` | Lighthouse móvil en `empty`, `all-own` y `pro-heavy`; exige 13.5.0 (`lhr.lighthouseVersion`) y un `{error}` hace fallar |
| `ELEMENTOR_PIN` | `4.3.5` | versión del plugin Elementor de `CORE=plugin` |
| `NORMAL_FILE` | `$OUT/front-budget.json` | medición normal con la que `LAZY=1` compara el CLS de `lottie-above` |
| `KEEP=1` | — | sólo prepara el sitio y lo deja arrancado (depuración) |
| `COMPARE_FILE`, `COMPARE_STRICT` | —, `empty,all-own` (con `WOO=1`, `woo-empty,all-own,woo-loop-filter-pro,woo-pro-existing`) | `front-budget[-modo].json` de otra corrida del mismo modo (p. ej. el ZIP 4.3.0.163 extraído en `ELEMENTS_DIR`): cada caso sin `since` debe dar el mismo HTML y CSS normalizados; en `COMPARE_STRICT`, además los mismos bytes, peticiones, handles y `$wpdb->num_queries` (F7a, criterios 1 y 2) |
| `WOO_ZIP` | `reference/woocommerce.11.2.1.zip` | WooCommerce de `WOO=1` (ver «WooCommerce en los arneses») |

| Modo | Qué hace | `expect` propio |
|---|---|---|
| normal | sitio nuevo con el núcleo incluido | la tabla de casos y la línea base |
| `CACHE=1` | sin `elementor_element_cache_ttl` (caché de elementos activa); cada página se visita dos veces y se mide la segunda | las mismas decisiones de la puerta |
| `CORE=plugin` | Elementor `ELEMENTOR_PIN` de downloads.wordpress.org, activo junto a Elements | las mismas decisiones; ningún filtro `default_option_` del módulo (`?digi_probe=state`) |
| `SEO=1` | DIGITALÍSIMO SEO con `perf_js_jquery_mode = defer` | `defer` en jQuery y `elementor-frontend` (`empty`) y en `pro-elements-handlers` (`pro-popup`), popup visible, `digitalisimo_performance_js_fallback` vacía |
| `SEO=guard` | SEO con el blindaje de fuentes (`auto`, modo seguro apagado), fuentes de Google locales, sitio antiguo y el kit en Lato 400/700 (archivos estáticos por peso: con una fuente variable como Roboto el blindaje no tiene nada que recortar y, con razón, no crea copias). Tras la medición previa, la sonda hace lo de «Optimizar fuentes» (`?digi_probe=fontguard`) y se exige la copia servida | tras la transición, una visita y dos pasadas de cron (cada una espera a que venza el evento de SEO, agendado a `time() + 10`), el `<link>` apunta a una copia `digitalisimo-` nueva con `swap` |
| `THEME=1` | tema `digitalisimo-theme`; una cabecera del Theme Builder con un encabezado del núcleo y otra con el Menú de PRO, activadas de una en una por la sonda | `tb-header-core` sin paquetes y `tb-header-pro` con ellos en página, archivo, búsqueda, 404 y página clásica |
| `MIGRATION=1` | DIGITALÍSIMO Migración activo: `bdt-navbar`, `bdt-contact-form` y `bdt-countdown` | `reason: class:` y menú, formulario y cuenta atrás funcionando |
| `LAZY=1` | `lazy_libs` elegido en el sitio (con `THEME=1`, sobre el tema clásico; la referencia de CLS es entonces una corrida `THEME=1` en `NORMAL_FILE`) | `lottie-below` y `code-below` cargan al desplazar; `lottie-above` con CLS ≤ normal + 0,005 |
| `V4=1` | experimento atómico activo; página `v4-only` | sin paquetes y con `elementor-frontend` (D19) |
| `WOO=1` | WooCommerce 11.2.1 fijado y activo, tienda sin «Próximamente», dos categorías de producto con tres simples cada una y un variable con un atributo global sin muestras (`pa_digi-fb-talla`, tres variaciones; `__WC_VARIABLE__` es su ID). Sólo corren los casos que nombran `woo` (o `woo+cache`, `plugin+woo`, `v4+woo`); la página de referencia de las diferencias es `woo-empty` | `woo-empty` sin paquetes; `woo-loop-filter-pro` (filtro de taxonomía de PRO sobre un Loop Grid de productos) con `class:` y el bucle cambiado tras el clic; `woo-pro-existing` (Menú del carrito, Productos con «Elegir qué partes mostrar» y «Añadir al carrito» de PRO del variable) con `class:woocommerce-menu-cart`; `all-own` como en normal |
| `DEFAULTS=old` | sitio instalado con 3.16.0 (historial), sin `elementor_font_display` ni experimento de iconos. Mide antes de la transición (`pre`), comprueba que la primera visita agenda el evento, ejecuta `wp-cron.php` y vuelve a medir | `swap` tras el cron; iconos sin cambio |
| `DEFAULTS=old-applied` | `old` y «Aplicar» por la acción real (sesión, pantalla «Rendimiento», formulario con nonce) | sin Font Awesome ni `eicons`, con SVG; con `CACHE=1`, `icons` se calienta con `<i>` antes de aplicar (`warm`) |
| `DEFAULTS=old-dirty` | `old` en una red (`http://digi-fb.test`, que Chrome y Node resuelven al puerto) con `.fa-star{}` en el CSS adicional y `svg_icons` pedido por la red | no se aplica; el hallazgo aparece en `?digi_probe=state` |
| `DEFAULTS=old-inactive` | `old` con el experimento guardado `inactive` y «Aplicar» | no cambia: manda la elección del sitio |
| `DEFAULTS=off` | `old` con los seis interruptores apagados | paquetes en `empty` y `display=auto` |

**Casos** (`front-budget/cases.json`, documentos construidos por `front-budget/lib.php`, el mismo código que usa la prueba de CI `tests/elements-front-cases.php`): `widgets` dentro de un contenedor (`container`: sus ajustes) tras el encabezado de referencia, o `elements` (árbol crudo), o `classic` (sin contenido del constructor); `extra` (popups con disparadores, condiciones y `timing`, plantillas, plantillas de bucle, cabeceras, widget global); `actions` (`click`, `scroll`, `wait`, `waitFor`, `waitCount` —hasta que haya al menos `min` elementos—, `mark` y `waitChange` —hasta que cambie su texto—, `hover`, `openSubmenu` —abre un submenú del menú de PRO con la API de SmartMenus, que en Chrome sin interfaz no reconoce un puntero simulado—, `viewport`, `fill`, `fillAll`); `sequence` (casos que se visitan antes en un perfil limpio, para los contadores de popups); `views` (URL medidas en `THEME=1`); `viewport`; `runtime` (lo decide la petición, no los datos: la prueba de CI lo omite); `pending` (contrato pendiente, se omite); `modes` y `expect`. `expect` se indexa por modo (`*` vale para todos; `old-applied+cache` para la combinación) y por instantánea: `pre` (antes de la transición), `warm` (caché caliente antes de aplicar), la carga y `after` (tras las acciones, con `changed` y `grew` frente a la carga). `reason` se compara por prefijo con cualquiera de las razones; `">0"`, `"<=0.005"` son comparaciones numéricas. Marcadores: `__SITE__`, `__IMAGE__`, `__MENU__` y, por caso, `__SELF__`, `__POPUP__`, `__TEMPLATE__`, `__LOOP__` y `__DOC:<key>__`.

**Casos de F7a.** `since` (versión que los trae: no cuentan en `COMPARE_FILE`), `presets` (se siembran en la opción del sitio con `Store::replace()`), `front_settings` (claves propias de «Rendimiento», p. ej. `page_visits_no_consent`), `page_settings` y `thumbnail` (ajustes del documento e imagen destacada), `save: document` (además se guarda por `Document::save()`, para que corran `save/data` y `after_save`), `styles` (valor calculado, también de `::before`/`::after`), `counts`, `visible`, `hits` (`elementFromPoint` en el centro), `cssCount` (coincidencias en las hojas del mismo origen y en los `<style>`), `assets` (bytes de las peticiones que coinciden), `volatile` (expresiones extra de lo que depende de la hora, que la comparación sustituye; el horario ya lo normaliza `compare-lib.cjs`) y la acción `reload`. Cada medición guarda `queries` (consultas hasta el pie), `queriesWarm` (tres visitas más en `COMPARE_STRICT`), `queriesShutdown`, `handles`, `jsFiles`, `hash`, `pageFile` y la página y su CSS normalizados en `$OUT/pages/`. `front-budget/compare-lib.cjs` normaliza (origen y puerto, `ver=`, nonces, tokens de campos ocultos, JSON y `data-*`, reloj, fecha, `data-today` y estado del horario, y `volatile`) y compara; `node tests/playground/front-budget/compare.cjs <ref.json> <actual.json>` compara dos corridas ya hechas (`CASES_FILE`, `COMPARE_STRICT`, `COMPARE_OUT`).

**Casos de F4-Woo** (`WOO=1`, `since` 4.3.0.166: un caso por widget, las partes de Productos, el rasgo del Menú del carrito, los filtros, la ficha con muestras y la vista rápida con plantilla). `setup.php` crea lo que necesitan **después** de las páginas, sus documentos y el menú (el atributo `pa_color` con muestras, el variable `digi-fb-muestras` y una zona con envío gratuito desde 50), así los casos anteriores conservan sus IDs, y deja en `$OUT/markers.json` los marcadores `__WC_SIMPLE__` (el primer producto simple), `__WC_VARIABLE__`, `__WC_SWATCH__` (el variable con muestras) y `__TOKEN__` (el de la sonda) para las URL de `views` y de las acciones; la sonda quita el producto nuevo de las consultas de productos de las páginas sin `since`, y `woocommerce_newly_installed` queda en `no` (si no, el primer `admin-ajax.php` del Menú del carrito con productos lo dispara a mitad de corrida y el tema de bloques pinta el mini carrito en la cabecera). Claves de caso: `isolate` (perfil de navegador propio: lo que cambia el carrito o el almacenamiento no altera los casos siguientes), la acción `visit` (otra URL en el mismo perfil, p. ej. `?add-to-cart=__WC_SIMPLE__&digi_fb_ship=1&token=__TOKEN__`, que deja el carrito y simula el destino conocido de la barra de envío) y `click` con `js: true` (clic por `el.click()`, sin puntero: lo que WordPress precarga al pulsar no se dispara), `inlineParts` (`{ nombre: { id, key } }`: bytes impresos del valor JSON de una clave dentro de un script en línea, p. ej. la configuración de variaciones de la vista rápida, `inlinePart:variation`), `delta.<campo>` en `expect` (diferencia con `woo-empty` de la misma corrida: el CLS de cada caso se juzga relativo a la página vacía) y, en cada medición, `inline:<id>` (bytes de cada script en línea) y `otherFiles` (las peticiones AJAX del mismo origen con su tamaño; la respuesta de `?wc-ajax=get_refreshed_fragments` es lo que distingue `woo-pro-existing` con la bandera de fragmentos encendida). Una corrida completa con `WOO=1` tarda unos 8,5 min; con `CACHE=1`, `CORE=plugin` o `V4=1` no cabe en el tope de 10, así que se parte en dos con `CASES` llevando `woo-empty` en cada parte (la primera página medida paga el favicon y las consultas de la primera visita: la comparación válida es la de la parte que no empieza por el caso comparado).

**Sonda** (`front-budget/probe.php`, mu-plugin sólo de Playground con el token de `mode.json`): imprime `<!-- digitalisimo-pro-gate {…} -->` con `Pro_Gate::reasons()` en `wp_footer` 99, atiende `?digi_probe=state` (aplicado, efectivo, pendiente, `wp_next_scheduled()`, análisis de iconos, filtros `default_option_`, filas del núcleo, respaldo de JavaScript de SEO), `?digi_probe=header&key=<caso>` (`THEME=1`) y `?digi_probe=fontguard` (`SEO=guard`), fuerza `…_needed` en `digi-fb-forced`, da por enviados los correos y apaga el disparo de WP-Cron desde las visitas: el arnés ejecuta `wp-cron.php` hasta que no queda nada de la transición, así la medición no depende del lazo de red de Playground. El complemento falso `front-budget/fake-addon/` registra un widget de terceros, otro que su filtro declara libre y, en `digi-fb-third-party-script`, un script que depende de `elementor-pro-frontend`.

Procedimiento de la Fase 2 (§5.7): la medición «antes» se toma con el arnés de la rama sobre el ZIP publicado (`ELEMENTS_DIR=<ZIP extraído> EXPECT=0 BASELINE=write BASELINE_FILE=… LIGHTHOUSE=1`), la rama se mide en modo normal (`BASELINE=write LIGHTHOUSE=1`, línea base nueva) y en cada modo con su `CASES` por defecto, y la tabla queda en `docs/measurements/`.

```bash
OUT=/var/tmp/digi-fb PORT=9471 BASELINE=write LIGHTHOUSE=1 bash tests/playground/front-budget.sh
OUT=/var/tmp/digi-fb-cache PORT=9472 CACHE=1 bash tests/playground/front-budget.sh
OUT=/var/tmp/digi-fb-lazy PORT=9473 LAZY=1 NORMAL_FILE=/var/tmp/digi-fb/front-budget.json bash tests/playground/front-budget.sh
OUT=/var/tmp/digi-fb-apply PORT=9474 DEFAULTS=old-applied CACHE=1 bash tests/playground/front-budget.sh
```

**Línea base de F4-Woo** (V.16.3): la corrida previa se toma con el arnés de la rama sobre el asset 4.3.0.164 de la
Release `v2026.10.22.418` (sha256 `2b3f25ab7e2200aa5bcd293c394e3b8108ced97a2ed074fd90a07ef2cb0fa60e`, el `digest` de
GitHub), extraído en una carpeta propia, y se guarda como `front-budget-woo-4.3.0.164.json` junto a su `pages/`; la de
4.3.0.165 la usa como `COMPARE_FILE` (los casos sin `since` deben dar el mismo HTML y CSS, y los cuatro estrictos, los
mismos bytes, peticiones, handles y consultas):

```bash
OUT=/var/tmp/digi-f4/fb-woo-164 PORT=9471 WOO=1 ELEMENTS_DIR=/var/tmp/digi-f4/rel164/elements/digitalisimo-elements bash tests/playground/front-budget.sh
cp /var/tmp/digi-f4/fb-woo-164/front-budget-woo.json /var/tmp/digi-f4/fb-woo-164/front-budget-woo-4.3.0.164.json
OUT=/var/tmp/digi-f4/fb-woo PORT=9472 WOO=1 COMPARE_FILE=/var/tmp/digi-f4/fb-woo-164/front-budget-woo-4.3.0.164.json bash tests/playground/front-budget.sh
```

`front-network.sh` (run-blueprint con Multisite, sin Chrome) cubre la red: cada paso de `front-network/probe.php` es una petición propia al sitio que le toca (front, el wp-cron de ese blog o `admin-post.php` con usuario y nonce, con `wp_redirect` y `wp_die` capturados) y `front-network/report.cjs` juzga N1–N7: herencia del sitio 2 con el evento en su blog, el sitio 1 que personaliza, el sitio 3 creado después, rechazos 403 (editor, administrador de sitio en la red, nonce de otro sitio) y redirección a la misma superficie, «Heredar de la red» sólo en la pantalla del sitio (otro blueprint comprueba el sitio único), un vaciado `elementor/core/files/clear_cache` por sitio que cambia y ninguno en los demás, y las pantallas sin «Elementor», enlaces externos ni dominios de `brand-audit/vendors.json`. La clave de privacidad `page_visits_no_consent` (F7a) recorre los mismos pasos: el sitio 1 la personaliza apagada, `post-network-privacy` la enciende en la red, los sitios 2 y 3 la heredan sin evento de transición ni vaciado, y su casilla y la sección «Privacidad» aparecen en las tres pantallas, con «Heredar de la red» sólo en el sitio de la red.

```bash
OUT=/var/tmp/digi-front-network bash tests/playground/front-network.sh
```

### Casos de F7b

Los casos con `since` 4.3.0.169 miden F7b: `f7b-action` (acción «abrir popup» con la puerta de PRO activa y un popup sin
condiciones; `runtime` en `tests/elements-front-cases.php`, porque la acción pide los paquetes al pintar), `f7b-hidden-initial`
(«Oculto al cargar»: `hidden`, `<noscript>`, la regla `[hidden]` una vez en el CSS del documento y CLS ≤ 0,01),
`f7b-loop-in-loop` y su control `f7b-loop-in-loop-base` (bucle en bucle con y sin consulta guardada: consultas SQL de los
dos en el mismo resultado), `f7b-inline-tags` (0 peticiones y 0 bytes de JS frente a `empty`), `f7b-presentation`,
`nested-slider`, `f7b-form-conditions` y `f7b-filters`, en `normal` y `cache`, y `f7b-user-tag-header` en `theme` (junto a
`tb-header-core`). Un caso puede declarar `queries` (slug → entrada de `Queries\Store::save()`): `setup.php` crea esas
consultas después de reservar páginas, documentos y menú (los IDs de los casos anteriores no cambian, así la comparación con
4.3.0.168 es posible) y sustituye `__QUERY:<slug>__` por su ID; sin F7b vale «0». Una corrida normal completa no cabe en
10 min con la máquina cargada: la comparación con 4.3.0.168 se hace en dos mitades (`CASES`, cada una con `empty`; la
segunda con `COMPARE_STRICT=empty`):

```bash
unzip -q dist/digitalisimo-elements-4.3.0.168.zip -d /var/tmp/digi-f7b/rel168
OUT=/var/tmp/digi-f7b/pg-fb-168-A PORT=9503 EXPECT=0 ELEMENTS_DIR=/var/tmp/digi-f7b/rel168/digitalisimo-elements CASES=<mitad A> bash tests/playground/front-budget.sh
OUT=/var/tmp/digi-f7b/pg-fb-169-A PORT=9503 COMPARE_FILE=/var/tmp/digi-f7b/pg-fb-168-A/front-budget.json CASES=<mitad A> bash tests/playground/front-budget.sh
```

## Diseño compartido

`shared-ui.sh` monta los siete plugins en un sitio y, con un mu-plugin que filtra los plugins activos por petición (cookie `digi_ui_plugins`), abre la pantalla de cada uno con ese plugin solo (Migración junto a Elements, que necesita; de Elements, «Acerca de», «Rendimiento» y, desde F7b, «Consultas» con su formulario nuevo y «Dónde se usa») y después con los siete activos. En cada una comprueba que haya una sola hoja compartida `digitalisimo-ui`, la clase de body `digitalisimo-admin`, el token `--digi-gradient` válido, el botón primario con el degradado propio y ningún color de la paleta de Elementor; en «Rendimiento», además, la sección «Privacidad» visible con su casilla (F7a), con captura de página entera. Guarda capturas en `$OUT`.

## Código PHP de DIGITALÍSIMO Tools

`tools-php.sh` arranca Playground en modo servidor con un solo proceso (`PORT`, por defecto 9451), primero en un sitio individual con la ruta privada de acceso y después en una red servida como `http://playground.test` con los sitios 2 y 3. Monta Tools, el plugin falso `fake-plugins/digitalisimo-php-redirect` (con su bandera, la portada redirige una vez) y la sonda `tools-php/probe.php` (mu-plugin): banderas por sitio en la opción `digi_php_probe_flags` para `DIGITALISIMO_TOOLS_PHP_SAFE_MODE`, `DISALLOW_FILE_EDIT` y `SAVEQUERIES` (en una opción y no en archivos, porque Playground conserva entre peticiones la caché de rutas de PHP), captura de correos con `pre_wp_mail` y `?digi_php_probe=state|tamper|import|cron|mails` para leer o preparar el estado. El conductor `tools-php/run.mjs` hace lo que haría el navegador del administrador con un tarro de cookies: los tres pasos de «Guardar y activar» (prepare, abrir el escritorio con la sesión y cada portada sin cookies, activate con su reintento) sin que el servidor se pida nada a sí mismo, y juzga por los códigos HTTP, las cabeceras que añaden los fragmentos y el estado de la sonda. Cubre los escenarios de la especificación: fragmento válido, sintaxis, fatal al cargarse, fatal diferido con su conciliación, correo y cron, salida al cargarse, portada que redirige, la constante, el enlace de rescate con la ruta privada (página, cookie, acceso, modo reducido, cookie falsificada o de otro sitio, petición pública limitada), la red (aislamiento, pausa sólo en un sitio, un solo correo, «Reanudar en todos los sitios»), una alteración directa de la base de datos, `DISALLOW_FILE_EDIT`, las consultas sin fragmentos, una importación con `status=active` y el escape de un título y un error con `<script>`.

```bash
OUT=/tmp/digi-tools-php PORT=9451 bash tests/playground/tools-php.sh
```

Todos los arneses cargan `playground-cleanup.sh`: al salir borran las copias temporales del sitio (`node-playground-cli-site-*`, unos 400 MB) que Playground deja cuando su proceso termina por la fuerza, sin tocar las de otra prueba en marcha.

## Condiciones de visualización

`conditions.sh` crea páginas reales con los tres motores (Display Conditions nativo, reglas propias `digitalisimo_visibility_*` y reglas heredadas `ep_display_conditions_*`), en widgets y en contenedores con hijos, con «Mostrar» y «Ocultar», con reglas de sesión, tipo de contenido, página especial y URL, combinadas con el enlace del elemento y las figuras, dentro de plantillas incrustadas (acordeón propio y shortcode de plantilla), y las pinta como visitante, con sesión, otra vez como visitante y en la vista previa del editor, con la caché de elementos de Elementor desactivada y activada. Comprueba que lo oculto no aparece en el HTML y lo visible sí; que quien llena la caché primero (un administrador) no decide lo que ven los visitantes; y que quien llena la caché primero (un administrador) no decide lo que ven los visitantes. `probe-save.php`, en una segunda petición PHP (como el guardado AJAX real), guarda cada página desde el editor como administrador con la caché activa y comprueba que el primer visitante no ve lo que sólo él podía ver. `probe-cache.php` se ejecuta en un proceso PHP limpio por página (una petición de visitante con su consulta principal y `template_redirect`) y comprueba que la página con elementos condicionados pide quedar fuera de la caché de página antes de la salida (`DONOTCACHEPAGE` y, si el SAPI las expone, las cabeceras HTTP) y que una página sin condiciones no lo pide.

Las siete condiciones de F7a (cookie, «Visitó la página», campo, campo del usuario, autor, búsqueda y existencias de productos) se pintan en las mismas dos cachés, como visitante y con sesión, en cada variante de cookie y de consulta, en la vista previa del editor y después como visitante. Comprueban que una lista vacía nunca se cumple, que el centinela `digitalisimo_special_page` deja igual un grupo y que ningún valor (cookie, meta o término buscado) llega al HTML. En `probe-cache.php`, cookie, visitas y existencias sacan la página de la caché de página y las otras cuatro no. Con `WOO=1` el blueprint monta WooCommerce 11.2.1 fijado y las existencias se miden con dos productos reales; sin WooCommerce no se cumplen nunca.

`legacy-repair.sh` reproduce el caso real de una portada estática con una regla heredada «ocultar en la página de inicio estática» y la opción `element_pack_elementor_extend` guardada sin la clave de Visibility Controls (activa por defecto en Element Pack): el motor heredado oculta el título en la portada y lo muestra en una interna, la conversión conserva el comportamiento, un documento convertido que perdió las reglas se repara desde su copia original (`Migration::repair_conditions`) y, con la extensión apagada expresamente, la conversión guarda las reglas desactivadas; un documento que sólo conserva un widget sin adaptador se cuenta aparte (`Migration::classify`) y no vuelve a entrar en los lotes; las revisiones no entran en pendientes, una página sobrescrita por la conversión de una revisión se detecta (`Migration::overwritten_parents`) y se recupera desde su última revisión guardada, y convertir una revisión escribe en la revisión y no en la página; sin revisión guardada (autoguardado de una plantilla) se recupera desde la copia original o se da por revisada.


## Capacidades de diseño (F7a)

`design.sh` arranca Playground en modo servidor con un solo proceso (`PORT`, 9481 en un sitio y 9482 con `NET=1`; rechaza los puertos de los demás arneses) y una **copia fija** de `digitalisimo-elements/`, `digitalisimo-theme/` y `digitalisimo-seo/` (`$OUT/src`; `LIVE=1` monta el árbol). Activa el tema DIGITALÍSIMO, crea los documentos de `design/cases.json` con `Document::save()` (corren `save/data` y `after_save`: centinela de las condiciones, copia saneada de los SVG, guardas de presets) y deja los de `at: ajax` para que el conductor los guarde por `elementor_ajax` como el editor. Los presets y degradados salen de las fixtures compartidas con las unitarias (`tests/sources/design/{presets,gradients}.json`). El conductor `design/run.cjs` (con `design/scenarios.cjs`) habla con el sitio por HTTP con tarros de cookies por usuario, mide en Chrome sin interfaz (front y vista previa del editor) y escribe `$OUT/summary.json` con el SHA, el modo, cada comprobación con un nombre estable y la duración de cada escenario y del total. Antes de publicar F7a, los `summary.json` de cada modo van a `docs/fusion/f7a-evidence.json`.

| Modo | Escenarios | Qué cambia |
|---|---|---|
| normal | DS1–DS8, DS13 | núcleo incluido, caché de elementos apagada |
| `CACHE=1` | DS1–DS9 | caché de elementos a 24 h; cada visita se hace dos veces y se exige la misma decisión |
| `CORE=plugin ELEMENTOR_PIN=…` | DS1–DS8 rápidos y DS10 (con una versión < 4.3, sólo DS10) | plugin Elementor de downloads.wordpress.org; compara cada comprobación con el `summary.json` del modo normal (`COMPARE_SUMMARY`, por defecto `/var/tmp/digi-f7a/design-normal/summary.json`) |
| `V4=1` | DS11 | experimento atómico y caché de elementos activos |
| `NET=1` | DS12 | red de subdirectorios (`/uno/`, `/dos/`, IDs repetidos) servida como `http://playground.test`, que Chrome resuelve con `--host-resolver-rules` |
| `WOO=1` | DS1 con un widget de WooCommerce | WooCommerce 11.2.1 fijado (ver «WooCommerce en los arneses») |

`SCENARIOS=DS1,DS5` elige escenarios y `QUICK=1` mide un solo ancho (1280 px) sin abrir el editor. `KEEP=1` deja el sitio arrancado y escribe `$OUT/env.json`, con el que `ENV_FILE=$OUT/env.json SCENARIOS=DS3 node tests/playground/design/run.cjs` corre escenarios a mano contra él (la sonda se carga desde la carpeta montada, así que un arreglo del arnés llega sin preparar el sitio otra vez). DS7 monta Hello 3.5.1 desde `reference/hello-elementor.3.5.1.zip` (copia oficial anotada, comprobada por su sha256) y cambia de tema sin `switch_theme()`: volver desde Hello con la activación nativa dejaría el tema en paridad. DS13 extrae el asset `digitalisimo-elements-4.3.0.163.zip` de la Release `v2026.10.21.417` (`OLD_ZIP`, comprobado por su sha256 y `unzip -t`) y lo instala sobre el resultado reemplazando la copia montada entre dos peticiones, como una actualización en el sitio; con `LIVE=1` no se corre.

**Sonda** (`design/probe.php`, mu-plugin sólo de Playground con el token de `mode.json`): imprime `<!-- digi-design-probe {…} -->` (`DONOTCACHEPAGE`, contenido consultado, tema, RTL, las cabeceras y pies del Theme Builder con el filtro de prioridad y sin él, que es el orden de 4.3.0.163, y las razones de la puerta de PRO), fuerza RTL en los documentos `rtl`, imprime un marcador en `digitalisimo_before_header`, anota `litespeed_purge_post`, simula la WP Consent API (bandera `consent_api`: `wp_has_consent()` en PHP y en el navegador, con el evento `wp_listen_for_consent_change`) y atiende `?digi_design=` (`ping`, `ids`, `tree`, `data`, `save`, `controls`, `flag`, `front`, `theme`, `clearcss`, `kitimported`, `file`, `state`, `sitemeta`, `blogopts`). Un mu-plugin aparte anota los errores fatales en `fatal.log` y los avisos de PHP de Elements (fuera de `elementor/`) en `php-errors.log`.

| Escenario | Qué comprueba |
|---|---|
| DS1 | Crea los presets por `elementor_ajax` (su `code`, no el estado HTTP) y guarda los documentos vinculados; en 360, 768 y 1280 px el estilo calculado del elemento vinculado es igual al de su referencia (lo local más lo que aporta el preset) y distinto del de sólo lo local cuando el preset aporta algo, también en RTL; la vista previa del editor da lo mismo en cada modo de dispositivo; «Usar sólo el preset» y «Desvincular y copiar estilos» desde el menú contextual real dejan el mismo aspecto (píxeles ≤ 0,5 %); borrar con usos da 409; actualizar un preset regenera el CSS; un editor y un rol con la restricción `design` reciben 403 en las cuatro acciones y su guardado conserva el vínculo; el CSS del kit no cambia |
| DS2 | `background-image` calculado de cada degradado en tres anchos y en hover, frente a la fixture (con las diferencias declaradas de un sitio real), y la vista previa igual al front |
| DS3 | `mask-image` y `-webkit-mask-image` con `data:` en porcentaje en contenedor, sección, columna y SVG del sitio; SVG hostil sin regla y visible; una definición por variable; ninguna petición a SVG; la copia `masks/<sha8>.svg` y su control oculto; la vista previa |
| DS4 | `::after` del patrón, clic sobre el botón y el desplegable del menú sobre el contenedor siguiente (aprueba o reprueba con «Elevar» por defecto; con «Elevar» apagado se anota); 20 usos con una sola variable; cabecera con patrón |
| DS5 | Índice de páginas rastreadas (borrador, revisión e importación fuera; purga), cookie y script con la opción, con el filtro, con la WP Consent API sin y con consentimiento; caché de página; el valor de una cookie nunca en el HTML |
| DS6 | Sin manuales, el orden de 4.3.0.163; manual, número menor, ID mayor, `exclude` y `?theme_template_id=` |
| DS7 | Ocultar cabecera y pie (plantillas y respaldo del tema), el gancho `digitalisimo_before_header`, `og:image`, imagen destacada en la plantilla y en bucles; con Hello, sin esos controles y la página igual; el tema sin cambios |
| DS8 | Sin destello, `show`/`hide` y sus variantes de efectos, salto ≤ 1 px de la sección siguiente, CLS fuera del contenedor fijo, `bottom` sin oscilación, dispositivo fuera de `sticky_on`, hoja sólo donde se usa, editor |
| DS9 | Logotipo dinámico e hijo con condición dentro del fijo, imagen destacada en la plantilla compartida, en cualquier orden de visitas |
| DS10 | Núcleo del plugin original; con una versión < 4.3, guardas sin errores y F7a inerte; con 4.3.x, mismos resultados que el modo normal |
| DS11 | Sin controles de F7a en los atómicos; centinela en el prop v4; elemento v4 con condición dinámico con la caché a 24 h; el modal abierto desde v4 sin las condiciones de F7a |
| DS12 | Cookie y ruta por sitio sin cruce con IDs repetidos; presets, prioridad e índice en su sitio; `sitemeta` igual salvo `_site_transient_*` |
| DS13 | Con 4.3.0.163 sobre el resultado: lo condicionado por F7a no se ve, orden automático, cabecera y pie visibles; tras regenerar el CSS, sin máscaras ni patrones, degradado A → B, `show` visible y presets en sus valores locales; editor y páginas sin errores fatales ni avisos de PHP |

```bash
bash tests/playground/design.sh                                   # normal → /var/tmp/digi-f7a/design-normal
CACHE=1 bash tests/playground/design.sh                           # DS9
CORE=plugin ELEMENTOR_PIN=4.0.0 bash tests/playground/design.sh   # DS10, mínima admitida
CORE=plugin ELEMENTOR_PIN=4.3.5 bash tests/playground/design.sh   # DS10, última
V4=1 bash tests/playground/design.sh                              # DS11
NET=1 bash tests/playground/design.sh                             # DS12
WOO=1 bash tests/playground/design.sh                             # DS1 con WooCommerce
```

## Tema DIGITALÍSIMO

Los dos arneses del tema nunca montan `digitalisimo-theme/` del repositorio: lo construyen con `scripts/build-packages.sh` (que pasa la guarda `THEME PACKAGE CHECK`) y usan la copia extraída en `$OUT`. El sitio de prueba no sale a internet: un mu-plugin de la prueba responde o bloquea toda petición del servidor, y Chrome resuelve todo host externo a `NOTFOUND`.

Playground copia el sitio en `$TMPDIR` (unos 400 MB) y Chrome guarda allí su perfil. Con `/tmp` en un tmpfs casi lleno las escrituras fallan («Unknown system error -122», `errno=28`) y aparecen falsos fallos de carga, de CSS y de carrito; los dos arneses avisan si `$TMPDIR` u `$OUT` tienen menos de 2 GB libres. En ese caso: `TMPDIR=/var/tmp/digi OUT=/var/tmp/digi/out bash tests/playground/theme-switch.sh`.

### A/B frente a Hello (`theme-switch.sh`)

Arranca Playground en modo servidor (sitio simple, `--workers=1`, puerto `PORT`, por defecto 9453) con DIGITALÍSIMO Elements (núcleo incluido), SEO, Tools, WooCommerce, Hello Elementor 3.5.1 (copiado desde `reference/hello-elementor.3.5.1.zip`, que no se versiona; si el worktree no lo tiene se usa el del worktree principal, o `HELLO_ZIP`) y un hijo sintético de Hello. El contenido es el mismo en todas las fases: portada con encabezado, imagen, botón y Slider Optimizado; página del constructor; entrada con extracto, etiquetas, miniatura y comentarios anidados; la entrada más reciente con el título oculto por el constructor; categoría, blog (con paginación), búsqueda y 404; páginas Canvas, de ancho completo y corta; carrusel anidado; una página cuyo título oculta un fragmento con `hello_elementor_page_title`; y, con WooCommerce, tienda, producto sin plantilla y carrito con un producto (cada fase lo añade con `?wc-ajax=add_to_cart`, que no deja el aviso «añadido al carrito»: así ninguna fase lo ve en un ancho distinto que A).

```bash
bash tests/playground/theme-switch.sh                              # aceptación: S1-S5, S3c, S3h, D, E, F, F2, WOO=1, tres anchos
WOO=0 QUICK=1 SCENARIOS=S1,S3 bash tests/playground/theme-switch.sh   # iteración local (no vale para la aceptación)
MODE=measure BASE=https://staging.example PATHS=/,/blog/ bash tests/playground/theme-switch.sh   # sólo con autorización
```

Escenarios (cada uno parte de Hello sin rastro del anterior, con `?digi-ab=scenario`):

- **S1**: sin constructor de temas, cabecera clásica (el experimento de cabecera y pie de Hello apagado), con el fragmento de `hello_elementor_page_title` (FR-9).
- **S2**: plantillas del constructor de temas para cabecera, pie, entrada y archivo con `include/general`.
- **S3**: cabecera y pie dinámicos de Hello (experimento activo y ajustes `hello_header_*`/`hello_footer_*` en el kit). **S3c**: el cambio lo hace un administrador, pero la primera petición siguiente es anónima; el registro queda pendiente con el evento programado y `?digi-ab=cron` genera las plantillas. **S3h**: los tres interruptores de la cabecera apagados; no hay cabecera ni en A ni en B (se comprueba en cada URL).
- **S4**: hijo de Hello con reglas propias, un encolado que depende de `hello-elementor-theme-style`, un shortcode y una plantilla de página que sólo existen en él. Se comprueba el inventario «Antes de cambiar de tema» de Tools, la bitácora (`child`, `filters`, avisos) y `import --child-css` (las `url()` relativas pasan a absolutas).
- **S5**: como S1 sin SEO: A tiene una meta description (la de Hello) y B ninguna, declarada, con el aviso `description_lost` en la bitácora y en Tools.

Fases de cada escenario:

- **A**: Hello; captura cada URL en 360×800, 768×1024 y 1280×900 con `prefers-reduced-motion: reduce`.
- **B**: `switch_theme()` como administrador desde la ruta de prueba y una petición de calentamiento en la administración (en S3c, una visita anónima y el cron). Comprueba el registro (`origin.family = hello`, paridad, modo de cabecera y pie, plantillas generadas publicadas, tamaño y carga automática) y compara con A.
- **C**: `digitalisimo_theme_revert()`; las firmas (a 360 y 1280 px) vuelven a ser las de A, igual que el md5 de los mods de Hello (sin `sidebars_widgets`) y de `hello_elementor_settings_*`; en S3 las plantillas generadas quedan en la papelera.
- **C2**: otra vez al tema; las plantillas generadas vuelven a publicarse sin duplicados.
- **D** (S1): rodeo por `WP_DEFAULT_THEME` y vuelta (`origin` sigue en `hello`); con la paridad apagada por la prueba, sólo `base.css` (5 827 B y 1 399 B gzip como máximo), sin desplazamiento a 360 px y con la paginación en fila.
- **F** (S2, S3): la vista previa del editor de la cabecera responde 200 con su marcado una sola vez.
- **F2** (S1): con el tema activo, el AJAX `elementor_activate_hello_theme` y la ruta REST `elementor/v1/onboarding/install-theme` responden 403 y el tema sigue activo; el arnés lista las rutas REST del asistente que encuentra registradas.
- **E** (al final): sin DIGITALÍSIMO Elements, los respaldos `fallback/` (Canvas y ancho completo), el aviso en Temas y ningún error fatal.

Comprobaciones por URL y ancho (B frente a A): estado HTTP; firma (texto visible, enlaces e imágenes visibles, y los `meta name`/`link rel` del `<head>`); número de meta description; número de `h1`; cajas de la cabecera, `main`, el pie y `.page-header h1` (±2 px); `scrollWidth` sin desbordar (con los elementos que desbordan); errores de consola y 404 propios; diferencia de píxeles de 0,5 % como máximo (canal con diferencia mayor de 16; salvo portada y carrusel); hojas del tema sólo `digitalisimo-theme*` y sin más bytes que las de A; nodos del DOM como mucho A + 5; la hoja de un tercero que depende de `hello-elementor-theme-style` sigue impresa (alias P-4); ninguna URL del DOM ni de la red hacia un plugin de origen (`brand-audit/vendors.cjs`); en S3, color, tamaño, peso y familia del título, el lema y el primer enlace del menú; tienda y producto sin `#sidebar`; un solo `#content` al que llega el enlace de salto. Además, el registro de PHP (`php.jsonl`: avisos, obsolescencias y `_doing_it_wrong`) no puede tener en B nada que no tuviera A, ni nada nacido en el tema, ni el `_deprecated_file` de `theme-compat`; y `fatal.log` debe quedar vacío.

Las diferencias aceptadas están en `theme-switch/known.json`, cada una con escenario, fase, URL, ancho, comprobación, detalle y motivo, y opcionalmente un tope (`max`) para la magnitud aceptada (por ejemplo, cuántos nodos de más). Una entrada que no se use en la corrida hace fallar la prueba (con `WOO=0` no cuentan las marcadas `woo`, y con `QUICK=1` las marcadas `full`).

Variables:

| Variable | Valor por defecto | Uso |
|---|---|---|
| `WOO` | `1` | `1` instala WooCommerce (obligatorio para la aceptación, FR-1); `0` sólo para corridas rápidas |
| `SCENARIOS` | `S1,S2,S3,S3c,S3h,S4,S5` | escenarios a ejecutar; `SKIP_E=1` omite la fase E |
| `QUICK` | — | `1`: siete URL (diez con WooCommerce) y dos anchos, C en un ancho (iteración local) |
| `OUT` | `/tmp/digi-theme-switch` | `theme-switch.json`, capturas `shots/{A,B}-<escenario>-<url>-<ancho>.png` y `shots/D-…png` (píxeles distintos en rojo), `php.jsonl`, `http.jsonl`, `fatal.log` |
| `PORT` | `9453` | puerto del servidor de Playground |
| `HELLO_ZIP` | `reference/hello-elementor.3.5.1.zip` | ZIP de Hello 3.5.1 (se comprueba su sha256) |
| `MODE` | `ab` | `measure`: mide `BASE` sin Playground y sin cambiar el tema |
| `BASE`, `PATHS`, `RUNS` | —, `/`, `5` | con `MODE=measure`: sitio de staging (sólo con autorización), rutas y corridas en frío y en caliente; mediana de TTFB, LCP y CLS, bytes por hoja o script y nodos en `$OUT/theme-measure.json` |

La ruta de prueba (`?digi-ab=<op>&token=…`, mu-plugin `theme-switch/mu-ab.php`) sólo existe en el sitio de Playground y exige el token aleatorio que el arnés deja en `$OUT/token`.

### Red Multisite (`theme-network.sh`)

`run-blueprint` sin Chrome: una red con el sitio principal en el tema por defecto y un subsitio que tiene activa la segunda copia del tema, `digitalisimo-theme-1.0.0` (carpeta con punto, RL-8). DIGITALÍSIMO Tools está activo en la red; ambos salen de `build-packages.sh`: Tools se monta desde `$OUT` y las dos copias del tema se copian al sitio (así la actualización puede reemplazarlas sin tocar un montaje). Un mu-plugin de la prueba sirve un índice de Releases falso con `plugins` en las versiones de las cabeceras (ninguna se ofrece como nueva, P-5) y `themes.digitalisimo-theme` en la versión siguiente, cuyo ZIP es el mismo tema con la versión cambiada; responde vacío a wordpress.org, anota toda consulta a `api.github.com`, bloquea lo demás y apaga `auto_update_plugin` y `auto_update_core`.

```bash
bash tests/playground/theme-network.sh            # todos los pasos
ONLY=setup,n5 bash tests/playground/theme-network.sh   # depuración de un paso («setup» siempre hace falta)
```

| Paso | Qué comprueba |
|---|---|
| **N1** | Con el actualizador del tema sin cargar (sitio principal) y otra vez desde el subsitio (RL-12), `update_themes->response` tiene las dos copias como array con `package`, sin `autoupdate`, con el `id` del tema; ninguna consulta a la API de GitHub |
| **N2** | La sección «Tema» de la red tiene una fila por copia con «Actualización disponible», Actualizar y Buscar actualizaciones, y nunca Activar ni Habilitar; la del subsitio sólo muestra el estado. Una URL de actualizar fabricada en el contexto del sitio y un nonce de otra copia terminan en `wp_die` |
| **N3** | «Actualizar» de Tools en la red deja la copia con punto en la versión siguiente en su misma carpeta; el tema del subsitio, el md5 de sus mods y `allowedthemes` (red y sitio) no cambian; `.maintenance` existió durante la instalación y no quedó después |
| **N3f** | Con un `$wp_filesystem` cuyo `move()` falla, el handler vuelve con `update_failed`, las dos carpetas siguen en su versión y el subsitio no cambia de tema (RL-1) |
| **N4** | `wp_maybe_auto_update()` no actualiza un tema que no está en `auto_update_themes` y sí tras añadirlo (la otra copia no se toca); con `requires` 99.0 en el índice la entrada lleva `disable_autoupdate` y no se instala sola (RL-9) |
| **N5** | La ficha `admin-post.php?action=digitalisimo_theme_details` lleva `digitalisimo-admin` en `body` y el enlace con `noopener`, sin avisos de PHP en la salida ni en el registro (RL-13) |
| **N6** | Con el tema activo en el sitio principal su actualizador escribe la entrada y Tools no la cambia; con los filtros del tema retirados (actualizador roto), Tools escribe la de respaldo (RL-3) |

En N2 y N5, además, ninguna URL de la pantalla va a un plugin de origen (`brand-audit/vendors.cjs`) y los avisos de PHP nuevos (o nacidos en Tools o en el tema) hacen fallar; un error fatal en cualquier paso (`fatal.log`) también. Resultado en `$OUT/result.json` (por defecto `/tmp/digi-theme-network`), con `http.jsonl`, `php.jsonl`, `upgrade.jsonl` y las pantallas guardadas.

## F7b (`f7b.sh`)

`f7b.sh` arranca Playground en modo servidor (un worker) con una **copia fija** de `digitalisimo-elements/` y
`digitalisimo-theme/` (`$OUT/src`; `LIVE=1` monta el árbol), el tema DIGITALÍSIMO activo, la sonda `f7b/probe.php`
(mu-plugin con el token de `mode.json`: `?digi_f7b=ping|ids|tree|data|save|option|scan|clearcss|meta|wpquery|outbox|posts`
y las operaciones de `f7b/ops/*.php`; captura correos y peticiones salientes y apaga WP-Cron) y los documentos de
`f7b/cases.json` (forma compacta de `f7b/lib.php`), guardados con `Document::save()` (banderas y usos al día); las consultas
guardadas, con `Queries\Store::save()` como la pantalla «Consultas». La preparación aplica la transición de «Rendimiento» (puerta
de PRO activa) y corre el recorrido por lotes de V.6 hasta el final. El conductor `f7b/run.cjs` (con `f7b/scenarios/*.cjs`)
habla con el sitio por HTTP con tarros de cookies por usuario (administrador, autora, suscriptora y editora), mide en Chrome
sin interfaz (front y editor real) y escribe `$OUT/summary.json` con cada comprobación (`ok`, `falla` o `pendiente` con su
motivo). B0 (preparación) corre siempre primero y vuelca el HTML de cada página en `$OUT/pages/`.

| Escenario | Qué comprueba |
|---|---|
| B1 | Acciones con destino: marcado del servidor y listas cerradas, `[hidden]` una vez en el CSS del documento, `display:none` en flex, grid, columna y widget en tres anchos y `<noscript>` sin JavaScript, recorrido sólo con teclado (foco devuelto, Intro y Espacio, `aria-expanded`/`aria-controls`, árbol de accesibilidad), `hover` con foco, Escape y 300 ms, popup y Off-Canvas por `runAction()` con la puerta de PRO, «Cargar más», «Ir a» con movimiento reducido, «al entrar» y «al cargar», y la segunda visita con la caché de elementos llena |
| B2 | Interacciones PRO con v4 activado sólo en este Playground: `pending` tras el recorrido, aviso con documentos y botón con nonce, `ack`, el script de PRO y el de movimiento reducido (≤ 150 B sin el `sourceURL` de WordPress), `skipAnimations` emulado, `clear` sin interacciones |
| B3 | Consultas guardadas = grupo de PRO (Loop Grid y Posts) y WP_Query directo; contexto actual y relaciones en «Entrada individual»; bucle en bucle (con su control sin F7b); contexto raíz con `data-digi-ctx` y B3+B5: `digi_ctx` en `refresh-loop` y forjado con una entrada privada o un borrador |
| B4 | «Desvincular» en el editor real (copia, un «Deshacer», aviso con contexto, guardar y front igual); «En uso (N)» en `edit.php`, «Consultas», «Dónde se usa» y la biblioteca del editor (`delete_template`); permisos de un suscriptor |
| B5–B7 | Filtros nuevos por GET = WP_Query, valores fuera de lista, teclado y región viva, `aria-pressed`, REST forjada; destino «Archivo» con `digi_f` y sus rechazos; con `WOO=1`, precio de F4-Woo con búsqueda y orden por precio de F7b |
| B8 | Sobrescrituras: cada `kind`, instancia sin sobrescrituras byte a byte igual, caché de la plantilla, plantilla dentro de plantilla, AJAX 403, y el editor (clave sólo en plantillas, aviso de duplicado, lista de claves) |
| B9 | Datos dentro del texto: escape, listas, lista negra, enlaces intactos, caché de elementos, `{user:…}` con y sin sesión (`DONOTCACHEPAGE`), «Insertar dato» con vista previa y «Deshacer» |
| B10 | Formulario condicional: estado inicial del servidor, regla `[hidden]`, Chrome (asterisco, Tab, envío real y reinicio), la visita servida desde la caché de elementos, envíos colados (correo y webhook capturados), contador a 0, y reglas en el editor real (añadir, borrar, deshacer, guardar y recargar) |
| B11 | Slider anidado en tres anchos (orden del foco, teclado, `inert`, `aria-current`, 24 px, CLS), autoplay y sus pausas, árbol de accesibilidad, caché de elementos, presentación de pestañas y acordeón, y el editor real (con las pestañas anidadas del núcleo como control) |
| B12 | Vuelta a 4.3.0.168 (`dist/`, sha256 comprobada) instalada sobre el resultado: las tres regresiones de V.11, nada roto, la limitación del bucle en bucle ya presente, y guardar desde su editor conserva lo nuevo (en el marcador de la guarda hacia delante) |

| Variable | Por defecto | Qué hace |
|---|---|---|
| `SCENARIOS` | B1–B6 y B8–B12 (B7 con `WOO=1`) | escenarios; B12 siempre al final (reemplaza la copia montada) |
| `APPEND=1` | — | conserva `$OUT/summary.json` y le suma los escenarios de esta corrida: la corrida completa no cabe en 10 min y se parte en tandas con el mismo `OUT` |
| `QUICK=1`, `B0_PAGES=0` | — | un solo ancho; B0 sólo visita `b1-actions` (iteración, no valen para la aceptación) |
| `WOO=1`, `WOO_ZIP` | — | WooCommerce 11.2.1 fijado y obligatorio (B7) |
| `OLD_ZIP` | `dist/digitalisimo-elements-4.3.0.168.zip` del repositorio principal | ZIP de B12 (sha256 comprobada) |
| `PORT` | 9501 (9502 con `WOO=1`) | el bloque 9500–9509 es de F7b: cualquier otro puerto se rechaza |
| `OUT`, `TMPDIR` | `/var/tmp/digi-f7b/pg-f7b-<modo>`, `/var/tmp/digi-f7b/tmp` | resultados y temporales (2 GB libres) |
| `KEEP=1`, `LIVE=1` | — | deja el sitio arrancado; monta el árbol de trabajo (sin B12) |

```bash
OUT=/var/tmp/digi-f7b/pg-f7b-final SCENARIOS=B1,B3 bash tests/playground/f7b.sh
OUT=/var/tmp/digi-f7b/pg-f7b-final APPEND=1 SCENARIOS=B2,B4 bash tests/playground/f7b.sh      # y B5,B6 · B8,B9 · B10 · B11 · B12
WOO=1 OUT=/var/tmp/digi-f7b/pg-f7b-final-woo bash tests/playground/f7b.sh
```

Ampliaciones de F7b en los demás arneses (todas en el bloque 9500–9509 cuando admiten `PORT`): `front-budget.sh` (casos
`since` 4.3.0.169 y `queries`, arriba), `interaction.sh` (casos `f7b-nested-slider`, `f7b-tabs-pills`, `f7b-accordion-boxed`
y `f7b-form-conditions`; `$widget` y `$elements` en `interaction/cases.json` crean un widget anidado con sus hijos dentro de
un contenedor; en el editor, la búsqueda «diapositivas» del panel), `brand-audit.sh` (`setup-f7b.php` y el recorrido del
editor de `digi-marca-f7b` con cada control nuevo seleccionado, el menú contextual «Aplicar a todos», la plantilla con su clave,
«Consultas», «Dónde se usa» y su frontal; `ONLY=f7b` sólo eso y los frontales, `ONLY=base` todo menos eso: cada mitad cabe en
10 min), `shared-ui.sh` («Consultas» y «Dónde se usa») y `woo-flow.sh` (acepta también 9500–9509 para W9 y W10).

## F8 (`f8.sh`)

`f8.sh` corre cada escenario en su propio Playground (modo servidor, un worker) con una **copia fija** de
`digitalisimo-elements/`, `digitalisimo-migration/` y `digitalisimo-theme/` (`$OUT/src`) en la que la cabecera y la
constante llevan las versiones que publica la etapa (Elements 4.3.0.170 y Migración 1.0.21; `STAMP=0` lo evita): Migración
exige Elements ≥ 4.3.0.170 y trata como «tarea de 1.0.20» la que crea una versión anterior a 1.0.21. Cada escenario vive en
`f8/pN.php` (preparación: `digi_f8_activate()`, `digi_f8_content()` y las operaciones de la sonda `digi_f8_ops()`) y
`f8/pN.cjs` (conductor); P5, P6, P7 y P10 delegan en otro arnés (`f8/pN.sh`) y su `pN.cjs` lee el resultado. La sonda
(`f8/probe.php`, mu-plugin con el token de `mode.json`) corta toda petición saliente (las de un dominio de `vendors.json`
hacen fallar), apaga WP-Cron (el conductor lo pide a mano) y atiende `?digi_f8=ping|ids|state|doc|posts|option|due|clearcss`
y las operaciones de cada escenario. «Migrar» se conduce por el mismo AJAX que la pantalla (`digitalisimo_migration_step`,
con el nonce de la herramienta), y `--revert` por WP-CLI dentro del sitio (`f8/cli.php`). Los registros de PHP de cada tanda
(`fatal.log`, `php-errors.log`, peticiones salientes) se conservan en `$OUT/logs/<P>-<tanda>-…`: nunca se vacían entre tandas.

Copias oficiales que se instalan **sólo en estos Playground efímeros**, con su sha256 comprobada contra
`reference/OFFICIAL-SOURCES.txt`: Prime Slider Lite 4.7.0 (P0, P1), Element Pack Lite 10.0.1 (P10, `ep-lite-pin.sh`) y
WooCommerce 11.2.1. Element Pack Pro, el Addon y Prime Slider Pro **nunca** se instalan: se simulan con datos sintéticos y
con los plugins falsos de `f8/fake-plugins/` (sólo la cabecera; el de Element Pack Pro define `BDTEP_VER`), y la cabecera y
el pie del origen los pinta `f8/mu-ep-header.php`, una imitación *clean-room* del comportamiento documentado (consulta por
ID descendente, activación por `_bdthemes_builder_<tipo>__<ID>`, la última coincidencia gana), más estricta que el origen
porque no descarta el `header.php` del tema. P8 usa los ZIP publicados de Elements 4.3.0.169 y Migración 1.0.20 (Release
v2026.11.01.444 o `dist/`, sha256 comprobada) y los sustituye en caliente en la copia montada.

| Escenario | Puerto | Qué comprueba |
|---|---|---|
| P0 | 9510 | A/B de Prime Slider Lite 4.7.0: A con Lite activo (texto, enlaces, imágenes, estilos computados, tres anchos), B tras «Migrar» (Lite convertido activo y retirado al final, nunca borrado); diferencias sólo las declaradas por familia; imágenes de demostración en Medios; ningún rastro del proveedor; editor, Loop Carousel y puerta de PRO. `P0_PART=a,b1,b2,c`; tandas de diagnóstico `ed` (editor de `P0_ED_KEYS`, uno a uno, con su traza), `svg` (imágenes de demostración con la subida sin filtrar) y `dump` (documentos convertidos y su HTML) |
| P1 | 9511 | Documentos con los 35 IDs de Prime Slider Pro (sin Pro, con Lite oficial): conversión sin errores, destinos que pintan, teclado y movimiento reducido del slider anidado |
| P2 | 9512 | Element Pack sintético en un sitio: Theme Builder (cabeceras con exclusión, pie heredado, entrada, archivo, búsqueda, 404, tienda y carrito), fuente, iconos, kit, CSS y JavaScript globales, barra lateral, contraseña de aplicación y las 18 extensiones; un sondeo de la portada y de una página especial **en cada paso** de «Migrar» (exactamente una cabecera y un pie); copias, condiciones y prioridades; sin secretos en ningún HTML; sin rastro del proveedor. `PRO=1`: con un «Elementor Pro» falso activo |
| P3 | 9513 | Red (`http://playground.test`): barrera con el sitio archivado y el que no tiene nada que preparar fuera, la pantalla cerrada tras el clic y todo con WP-Cron (`main`), plazo relativo con un sitio que no responde (`deadline`), sitio bloqueado (`blocked`), Addon en la red y Pro por sitio (`addon-net`) y al revés (`pro-net`), y `SITES=24` |
| P4 | 9514 | Kit sintético (`f8/p4.prebuild.mjs`) con widgets del origen importado sin Migración (marcadores); con Migración, el editor real los convierte o restaura y K recuenta; el front no convierte; «Migrar» deja 0; un kit exportado no lleva las metas de Migración |
| P5 | 9515 | `front-budget.sh` (`f8/p5.sh`): los casos existentes iguales a 4.3.0.169 (`COMPARE_FILE`, también con `CACHE=1`) y `f8-tooltip`, `f8-badge`, `f8-nested-counter` y `f8-marker` en su tope y con CLS 0. `P5_PARTS` |
| P6 | 9516 | `interaction.sh` (`f8/p6.sh`): `f8-tooltip` (foco y Escape), `f8-badge-rtl` y `f8-nested-counter` (autoplay y pausa con el foco), y los casos existentes |
| P7 | 9517 | `brand-audit.sh ONLY=f8` (`f8/p7.sh`, `setup-f8.php`): el editor de los rasgos nuevos y su frontal, una tanda por idioma (`P7_LOCALE=es_MX|en_US`) |
| P8 | 9518 | `P8_CASE=migration`: 1.0.20 hasta pasar `deactivate`, actualización a 1.0.21 (copias tardías, `tb.late`) y vuelta a 1.0.20 con las copias publicadas (límite declarado con el origen reactivado). `P8_CASE=elements`: 4.3.0.169 con una tarea en curso (pausa `core.elements_old`, el botón se niega) y con los rasgos guardados |
| P9 | 9519 | `--revert` tras la migración de P2: se niega sin el origen activo; con él, documentos, plantillas, fuentes, iconos, fragmentos, kit y barra lateral como antes, salvo la copia editada (omitida e informada) |
| P10 | 9510 | A/B con Element Pack Lite 10.0.1 (`f8/p10.sh`): `legacy-ab.sh` (`w1`, `w2`, `ext`; la firma de estilos computados de los mapas corregidos) y `migrate.sh` (`mg-base`, `mg-lite`). Comparte 9510 con P0 (cerrojo `/var/tmp/digi-f8/pg/port-9510.lock`) |

| Variable | Por defecto | Qué hace |
|---|---|---|
| `SCENARIOS` | P0–P10 | escenarios de la tanda; ninguna tanda pasa de 10 min, la corrida entera sí |
| `APPEND=1` | — | conserva `$OUT/summary.json` y le suma los escenarios de esta tanda |
| `OUT`, `TMPDIR` | `/var/tmp/digi-f8/pg/f8`, `/var/tmp/digi-f8/pg/tmp` | resultados y temporales (2 GB libres); dos tandas a la vez necesitan `OUT` distintos |
| `PRO=1`, `SITES`, `P3_CASE`, `P8_CASE` | — | variantes de P2, P3 y P8 (arriba) |
| `P0_PART`, `P5_PARTS`, `P7_LOCALE`, `P10_PART` | — | tandas de los escenarios que no caben en una llamada |
| `STAMP=0`, `LIVE=1`, `KEEP=1` | — | sin versiones de publicación; el árbol de trabajo montado; deja el sitio arrancado |

```bash
OUT=/var/tmp/digi-f8/pg/f8 SCENARIOS=P2 bash tests/playground/f8.sh
OUT=/var/tmp/digi-f8/pg/f8 APPEND=1 PRO=1 SCENARIOS=P2 bash tests/playground/f8.sh
for c in main deadline blocked addon-net pro-net; do OUT=/var/tmp/digi-f8/pg/f8 APPEND=1 P3_CASE=$c SCENARIOS=P3 bash tests/playground/f8.sh; done
```

`legacy-ab.sh` y `migrate.sh` montan desde F8 **Element Pack Lite 10.0.1 oficial** (`ep-lite-pin.sh`) en lugar de la copia
local de Pro (`EP_DIR` la sigue aceptando, pero Pro nunca se instala), y `interaction.sh`, `front-budget.sh` y
`brand-audit.sh` llevan los casos de F8 (`f8-*`, `setup-f8.php`, `ONLY=f8`); `kit-roundtrip/cases.json` lleva los rasgos
`tooltip`, `badge` y `export-skip` y la página `digi-k-tooltip-badge`.

