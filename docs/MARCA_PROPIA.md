# Marca propia en DIGITALÍSIMO Elements: cero rastro de «elementor»

Objetivo del dueño (2026-11-27): **cero apariciones de «elementor»** (sin distinguir mayúsculas) en todo lo que ve un visitante, el cliente en su escritorio y en el editor, o una IA por MCP: HTML, CSS y JS servidos, URL del front y del escritorio, menús y textos, respuestas REST y MCP y el índice `/wp-json/`, nombres de archivos que se pueden pedir por URL, la carpeta del motor dentro del ZIP y las herramientas de desarrollo del navegador.

**Lo único que se conserva** son los nombres de almacenamiento interno (metas `_elementor_*`, opciones `elementor_*`, el tipo `elementor_library` y sus taxonomías) y los ganchos PHP: nadie los ve sin abrir la base de datos y cambiarlos rompería todos los sitios, kits y plantillas. Las exportaciones que el cliente descarga se renombran al salir y aceptan los dos nombres al entrar.

**Sin bifurcar el motor:** `digitalisimo-elements/elementor/` sigue siendo la copia sin cambios de wordpress.org (sumas oficiales y huella `tree_sha256` intactas). El renombre se hace con filtros, con una capa de marca en la salida y al empaquetar.

## Decisiones (D-1 a D-12)

| # | Decisión |
|---|---|
| D-1 | La regla de identificadores pasa a ser: «se conservan por dentro (base de datos, ganchos PHP) y se renombran en todo lo que sale» (AGENTS.md, `docs/ELEMENTOR_CORE.md`). |
| D-2 | `dg-` para clases, `data-dg-*`, `digitalisimoFrontendConfig`, `digitalisimoProFrontendConfig`, `digitalisimoFrontend`, `digitalisimoModules`; ruta `/wp-json/digitalisimo/mcp`, herramientas `digitalisimo-*`, recursos `digitalisimo://`; CSS generado en `uploads/digitalisimo-elements/css/`. |
| D-3 | Alias para todas las URL visibles del escritorio y del editor (`action=digitalisimo`, `page=digitalisimo-motor…`, `post_type=digitalisimo_library`); la URL vieja sigue funcionando pero ningún enlace la muestra. |
| D-4 | El experimento «Atomic Widgets» se llama «Componentes atómicos DIGITALÍSIMO» (`e_atomic_elements` se conserva). |
| D-5 | Con complementos de terceros que extienden el motor, la marca propia se bloquea por defecto, con la lista y la opción de forzarla bajo responsabilidad del administrador. Con el Elementor original activo no aplica. |
| D-6 | Los datos que devuelve el MCP también se renombran al salir (`elementor_library` → `digitalisimo_library`, `action=elementor` → `action=digitalisimo`, metas `_elementor_*` → `_dg_*`) y al entrar se aceptan los dos nombres. |
| D-7 | El alias `/wp-json/elementor/mcp` se retira el 2027-01-31 si lleva 14 días sin uso (con prórroga de 30 días) y mientras tanto no aparece en el índice REST. |
| D-8 | Se ocultan del índice `/wp-json/` (para todos) los espacios `elementor*`. El paquete no lleva `readme.txt` ni archivos de idioma con «elementor» en el nombre (se renombran al empaquetar con un mapeo de dominio de texto). |
| D-9 | La carpeta del motor cambia sólo en el ZIP: `digitalisimo-elements/motor/`. En el repositorio sigue `elementor/`. |
| D-10 | Sin doble clase: la transición es el interruptor por sitio. |
| D-11 | digitalisimo.mx pasa al tema DIGITALÍSIMO antes de encender la marca propia ahí. |
| D-12 | Lo que haga falta para el editor (globales JS, rutas en las herramientas del navegador) se resuelve con el espejo transformado al empaquetar, no editando `elementor/`. |

## Reglas

Viven en `digitalisimo-elements/marca/reglas.json`. `node scripts/marca-reglas.mjs` lee los CSS y JS que puede servir el front (núcleo, derivado de PRO y módulos propios), clasifica cada aparición de «elementor» (clases, atributos `data-elementor-*` y su forma `dataset.elementorX`, globales y propiedades JS, eventos, rutas REST, acciones AJAX, acciones de URL, `@keyframes`, variables CSS, ids) y falla si algo no tiene regla o si los bundles cambiaron desde la última derivación (huella). `--escribir` regenera las listas derivadas y conserva lo escrito a mano.

Lo que nunca se toca: `src`, `srcset`, `poster`, el `href` de enlaces (salvo `#elementor-action:`), el `action` de formularios y el texto visible del contenido. Una imagen llamada `elementor-banner.jpg` o un artículo que hable de Elementor salen como están.

### Respuestas del front que devuelven HTML (lista cerrada)

La capa de la fase 2 les aplica las mismas reglas; una respuesta nueva que devuelva HTML entra en `fragmentos.html` de `reglas.json`, o el front mezclaría nombres viejos con CSS nuevo.

| Respuesta | Origen | Qué |
|---|---|---|
| REST `elementor-pro/v1/refresh-loop` | `modules/loop-filter/` | Loop Grid filtrado (taxonomía, F4-Woo, F7b) |
| REST `elementor-pro/v1/refresh-search` | `modules/search/` | resultados en vivo de Búsqueda |
| REST `elementor-pro/v1/collection-loop/loop-preview` | `modules/collection-loop/` | paginación AJAX del bucle de colección |
| AJAX `elementor_menu_cart_fragments` y `wc-ajax` con `woocommerce_add_to_cart_fragments` | `modules/woocommerce/` y WooCommerce | fragmentos del Menú del carrito |
| REST `digitalisimo-elements/v1/woo/quick-view` y `…/wishlist` | `modules/digitalisimo-woo/` | vista rápida y tarjetas de la lista de deseos |
| AJAX `digitalisimo_elements_google_reviews` | `modules/digitalisimo-widgets/` | reseñas de Google |
| La página siguiente («Cargar más», scroll infinito) | `elements-handlers.min.js` | página completa: pasa por el buffer |
| AJAX `elementor_ajax` del editor | núcleo | sólo editor y vista previa (D-12) |

Devuelven JSON sin marcado (no necesitan la capa): los envíos de formularios (`elementor_pro_forms_send_form`, `elementor_pro_atomic_forms_send_form`, cuyo mensaje arma el JS del front), `elementor_send_clicks`, `elementor_woocommerce_checkout_login_user`, `elementor_wc_logout`, `digitalisimo_elements_interactions_play`, la búsqueda de DIGITALÍSIMO Navegación y `submit_stripe_form`.

## Fases

1. **Fase 0 (hecha en `elements/marca-propia`):** la regla nueva (D-1), `reglas.json` derivado de los bundles, la lista cerrada de fragmentos, el prototipo medido (buffer en PHP, espejo con los trozos de webpack, lightbox transformado y ZIP con `motor/`) y la auditoría automática de cero rastro (`tests/brand-zero-trace.mjs` y `tests/playground/brand-zero-trace.sh`), que informa el conteo por capa y todavía falla en lo que cubre la fase 2.
2. **Fase 1 (hecha en `elements/marca-propia`):** MCP y escritorio con filtros, sin cambios visibles en el front. Ver abajo.
3. **Fase 2:** espejo de assets al empaquetar, capa de marca en la salida del front con el interruptor por sitio, copias de `post-N.css` y fuentes, alias AJAX y REST, carpeta `motor/` y archivos de idioma renombrados en el ZIP.
4. **Fase 3 (hecha en `marca/capa-front-validar`, 2026-12-09):** pruebas antes y después en Playground (nunca en producción), costo medido de la capa del front y direcciones del proveedor neutralizadas al empaquetar. Ver «Fase 3» abajo.
5. **Fase 4:** publicación por versiones (A: fase 1; B: fase 2 con el interruptor apagado; C: encendido por defecto sin complementos; D: retiro del MCP viejo). El plan de B y del encendido sitio por sitio está en «Fase 4» abajo.

## Fase 1: MCP y escritorio

### Servidor MCP con nombre propio

`modules/digitalisimo-mcp/class-brand-server.php` crea en `mcp_adapter_init` un segundo servidor del adaptador con las mismas herramientas, recursos y prompts del registro compartido del núcleo, el mismo interruptor del MCP del sitio (`McpSettingsController::is_enabled()`), el mismo transporte y los mismos permisos:

- id `digitalisimo-mcp-server`, ruta `/wp-json/digitalisimo/mcp`, nombre «DIGITALÍSIMO MCP» y descripción propia;
- herramientas `digitalisimo-<x>` (la herramienta `elementor-create-page` del servidor viejo es `digitalisimo-create-page`), recursos `digitalisimo://…`;
- descripciones, títulos, esquemas y respuestas pasan por el mapa de marca (`modules/digitalisimo-marca/class-map.php`): al salir, «Elementor» → «DIGITALÍSIMO Elements», `elementor://` → `digitalisimo://`, `elementor/<herramienta>` y `elementor-<herramienta>` → `digitalisimo-<herramienta>`, tipos y taxonomías `elementor_*` registrados → `digitalisimo_*`, metas del motor `_elementor_*` → `_dg_*` (sólo las de `Map::METAS`: `_dg_` es un prefijo común de terceros, así que una `_dg_precio` ajena nunca entra como meta del motor) y, **sólo con la marca propia en vigor** (`Map::active()`), `action=elementor` → `action=digitalisimo` y `page=elementor…` → `page=digitalisimo-motor…` (apagada, o con el Elementor original activo, los enlaces llevan los nombres de siempre, que son los que funcionan); al entrar se aceptan los dos nombres (el mapa inverso sólo deshace lo que el de salida produce, nunca toca `_digitalisimo_*` ni `digitalisimo_*` propios). El Asistente de IA Tools usa el mismo mapa para lo que ve el modelo, también sólo con la marca en vigor.

**Con la marca apagada** (N-3), el MCP nuevo y el Asistente no tocan el contenido del cliente: `Map::in_deep()` no reescribe lo que llega (sólo una dirección de recurso entera `digitalisimo://x` → `elementor://x`, que es un nombre que publica el MCP nuevo), y por eso lo que sale tampoco renombra identificadores: tipos, taxonomías, metas, plantillas y códigos salen con su nombre de siempre, también en los esquemas, y el cliente los manda de vuelta tal cual. Sólo cambian los nombres de herramientas (`digitalisimo-*`) y de recursos (`digitalisimo://`), y «Elementor» en los textos del motor. Los nombres de herramienta `digitalisimo-*` (y los viejos en el Asistente) siguen valiendo. Si el motor trae una herramienta `elementor-X` y ya hay una propia `digitalisimo-X`, la propia conserva su nombre y la del motor el original.

El servidor viejo (`/wp-json/elementor/mcp`, nombres `elementor-*`) sigue igual hasta su retiro (D-7): no aparece en el índice REST, su `initialize` agrega una nota con la ruta nueva y la fecha de retiro sólo con la marca propia en vigor o con el retiro habilitado (apagada, quien la usa no ve ningún cambio), y cada uso (herramientas, lecturas de recursos, prompts e `initialize`) queda contado en la opción `digitalisimo_elements_mcp_legacy` (fecha del último uso y en cuántos días se usó cada herramienta, sin datos personales; a lo sumo una escritura por herramienta y por día). La fecha se calcula desde ya (el 2027-01-31 si lleva 14 días sin uso; si sigue en uso, una prórroga de 30 días que «Rendimiento» avisa), pero **esta versión no la retira**: quitar sus rutas lo habilita la versión D de la fase 4 (`Legacy_Route::retire_enabled()`, filtro `digitalisimo_elements_mcp_legacy_retire`), para que ningún cliente que no cambió la dirección se quede sin MCP por una fecha.

El servidor nuevo sólo se construye cuando la petición es a su ruta (o en WP-CLI y peticiones REST internas): el adaptador arma sus servidores en cada `rest_api_init` y así no se duplica el trabajo en las llamadas a la API de los visitantes. En las respuestas, la marca en el texto («Elementor» → «DIGITALÍSIMO Elements») sólo se aplica a las herramientas del motor y a sus claves de mensajes (`message`, `error`, `hint`, `instructions`…); las herramientas propias (tienda, kit, Hosting) y el contenido del cliente sólo cambian identificadores.

### Escritorio

- **Alias de URL (D-3):** con el núcleo incluido, `post.php?post=N&action=digitalisimo`, `admin.php?page=digitalisimo-motor…` y `edit.php?post_type=digitalisimo_library` funcionan igual que las viejas: la petición se traduce al cargar el archivo principal de Elements, justo después del núcleo y antes de que el núcleo, sus guardas de widgets (`Unknown_Guard`, `Inert`) o su App lean `action` y `page` (el modo seguro del núcleo, un mu-plugin, decide antes y sólo reconoce la URL vieja). El script de los alias corre después de `load`, cuando los scripts del núcleo ya leyeron la dirección. Con la marca propia encendida, los enlaces del escritorio y del editor y la barra de direcciones muestran sólo los alias.
- **Experimento (D-4):** «Atomic Widgets» (y su traducción) se presenta como «Componentes atómicos DIGITALÍSIMO».
- **Script de identidad:** deja de imprimirse para los visitantes del front (sólo escritorio, editor, vista previa y barra de administración).
- **Índice REST (D-8):** con la marca propia encendida, `/wp-json/` no lista los espacios `elementor*`; las rutas siguen existiendo para el editor.

### Interruptor y complementos de terceros (D-5)

«Rendimiento» → «Marca propia en el sitio» (por sitio, con valor por defecto de red), **apagado por defecto**.

**Sólo DIGITALÍSIMO la enciende** (N-1 de la segunda revisión): el administrador del sitio no ve la sección. Se controla desde `wp-config.php`:

- `define( 'DIGITALISIMO_ELEMENTS_MARCA_PANEL', true );` muestra la sección en «Rendimiento» (en el sitio y en la red) y deja guardarla. Sin la constante la sección no aparece y un envío a mano al formulario se rechaza sin guardar (`Toggle::panel()`).
- `define( 'DIGITALISIMO_ELEMENTS_MARCA', 'on' );` (u `'off'`, o `true`/`false`) fija la marca por encima de la opción del sitio y de la red (`Toggle::constant_mode()`); un valor no válido no cuenta. Con `'on'`, la casilla «forzarla» con complementos sigue saliendo de la opción guardada. Si la sección está visible, dice que la constante manda.
- La opción guardada sigue valiendo sin la sección: quitar `DIGITALISIMO_ELEMENTS_MARCA_PANEL` no apaga lo que ya se encendió.

No hay otro mecanismo parecido en Elements: las constantes de wp-config.php ya se usan así en otros plugins (`DIGITALISIMO_TOOLS_PHP_SAFE_MODE`, `DIGITALISIMO_ELEMENTS_FULL_HEARTBEAT`). Sin paquete transformado, guardar «Encendida» no purga las cachés de página ni recorre la red (`Package::remove_originals()` y `network_all_on()` no hacen nada sin `marca/indice.php`).

Estados:

- **No disponible** con el Elementor original activo (manda su marca) o sin el núcleo incluido.
- **Bloqueada** si hay complementos de terceros activos que extienden el motor (cabeceras `Elementor tested up to`, `Elementor Pro tested up to` o `Requires Plugins: elementor`, o funciones de otro plugin enganchadas a `elementor/widgets/register`, `elementor/init` o `elementor/frontend/after_register_scripts`): se muestra la lista y el administrador puede **forzarla** bajo su responsabilidad.
- **Encendida.**

Lectura sin consultas de más: la opción del sitio se lee de las de carga automática (un sitio que nunca la guardó no hace consulta) y, en una red, la de red se pide junto con las demás opciones de red que Elements lee en cada petición (`Digitalisimo_Elements_Admin_Load::prime()`, `wp_prime_site_option_caches()`, WordPress 6.6 o posterior): una sola consulta a `sitemeta` para todas (M-3). Con una caché de objetos persistente WordPress ya recuerda las que no existen. Con `DIGITALISIMO_ELEMENTS_MARCA` definida no se lee ninguna.

En la fase 1 el interruptor gobierna sólo lo visible de la fase 1: los enlaces y la barra de direcciones del escritorio y el índice REST. El MCP nuevo y los alias que aceptan las URL nuevas funcionan siempre.

### Desinstalar

Al borrar Elements (`digitalisimo-elements/uninstall.php`, el mismo patrón que IA Tools, sitio por sitio en una red) se borran `digitalisimo_elements_marca`, `digitalisimo_elements_marca_network`, `digitalisimo_elements_mcp_legacy`, el transitorio `digitalisimo_elements_marca_addons` y, del paquete transformado, `digitalisimo_elements_marca_despliegue` y la tarea `digitalisimo_elements_marca_limpiar`. También la carpeta de originales del paquete transformado (`uploads/digitalisimo-elements/base-*`, con sus temporales y cerrojos), y nada más de `uploads`. Lo demás del constructor y de Elements se conserva.

### Plan de reversa

Desde esta versión, «Mostrar el prompt para vincular» y las credenciales de la pantalla «MCP» dan la dirección nueva `/wp-json/digitalisimo/mcp` (nombre `<sitio>-digitalisimo`), aun con la marca apagada. **Si se vuelve a v529 o anterior**, esa ruta no existe: los clientes MCP vinculados después de actualizar (Claude, ChatGPT, Cursor…) reciben 404 y hay que volver a vincularlos con la dirección vieja `/wp-json/elementor/mcp` (o esperar a volver a esta versión). Los vinculados antes siguen con la vieja y no notan nada. Las opciones nuevas (`digitalisimo_elements_marca*`, `digitalisimo_elements_mcp_legacy`) se quedan en la base sin efecto hasta volver a actualizar.

## Auditoría de cero rastro

`tests/brand-zero-trace.mjs` (sin Playground: el paquete, los nombres de archivos que se pueden pedir por URL, el espejo y el MCP por PHP) y `tests/playground/brand-zero-trace.sh` (Playground con la marca propia encendida: front, escritorio, editor, MCP nuevo con lista de herramientas, recursos y respuestas, `/wp-json/` y URL directas) cuentan las apariciones de «elementor» por capa y fallan si encuentran una fuera de `excepciones_internas` de `reglas.json`. Mientras la fase 2 no esté hecha, fallan en el front, en los archivos del paquete y en el ZIP: el conteo dice cuánto falta.

### Los demás plugins y el tema (cero rastro común, 2026-12-03)

El pedido se extendió a todo: ningún plugin DIGITALÍSIMO ni el tema dejan ver nombres, enlaces ni huellas de los plugins y temas de referencia (los avisos de licencia, por dentro). `node tests/brand-zero-trace.mjs --todos` audita los nueve plugins (Seguridad, en cuanto llegue a main), el instalador y el tema con los términos y dominios de `tests/brand-zero-trace.json` (más los hosts de `tests/playground/brand-audit/vendors.json`): rutas del paquete, contenido de lo servible por URL y dominios en cualquier archivo; con `--dist` audita los ZIP construidos y exige que ningún `.md` ni `.txt` quede servible (`build-packages.sh` los pasa a `<nombre>.php` con `<?php exit; ?>` delante; en el tema, el `readme.txt` sale del ZIP). Cada excepción lleva su motivo y una que ya no se usa hace fallar la prueba. Los nombres internos cortos del constructor (`eicon`, `e-con`, `--e-global`, `e-n-tabs`, `data-e-type`…) se aceptan (decisión del dueño del 2026-12-03, `nombres_aceptados`): no dicen «elementor» y renombrarlos rompería contenido guardado; lo que diga «elementor», «pro-elements» o «proelements» sí se quita. Los textos visibles del PHP los vigilan `tests/{seo,ia,hosting,backups,tools,theme,elements}-brand-static.php` (`tests/lib/brand-static.php`, por tokens). `tests/playground/brand-zero-trace.sh` con `TODOS=1` monta y activa todo y cuenta esos términos en el front, `/wp-json/` y las pantallas «Digitalisimo».

**Sin rastro aunque la marca esté apagada (fase 1 de «eliminar todo rastro», 2026-12-09):** con el núcleo incluido, el índice `/wp-json/` nunca lista los espacios `elementor*` (D-8 ya no espera al interruptor) y el índice de cada uno (`GET` u `OPTIONS /wp-json/elementor/v1`, en cualquier caja, porque WordPress empareja las rutas sin distinguir mayúsculas) responde a quien no puede editar (`edit_posts`) igual que una ruta inexistente: el GET 404 `rest_no_route` sin cabecera `Allow` y el OPTIONS 200 con `[]` sin `Allow`, lo que WordPress da a un OPTIONS sin ruta (se corta en `rest_pre_dispatch`, eligiendo la ruta como WordPress); pedido como parámetro (`/wp-json/wp/v2?namespace=elementor/v1`) responde como un espacio que no existe (`rest_invalid_namespace`, por `rest_namespace_index`); las rutas siguen registradas y responden igual a quien las llama directo (`Rest_Index`; el editor usa rutas fijas y nunca el índice). Los documentos del núcleo (`readme.txt`, `changelog.txt`, `license.txt`…) también pasan a `<nombre>.php` al empaquetar con `<?php __halt_compiler();` delante (PHP no lee lo que sigue, aunque traiga `<?php` o `<?xml`; la suite pasa `php -l` a todos), salvo las guías del MCP que su PHP lee como `.md` (`modules/mcp/static-resources/`, en «documentos_que_quedan»); el texto de las licencias sigue en el paquete (la GPL pide conservarlo, no servirlo por URL). `digitalisimo-elements/.htaccess` niega `.md` y `.txt` con `RedirectMatch 403` de mod_alias (no con `Require` ni `Deny`, que con `AllowOverride FileInfo` dan 500 a todo el plugin, ni con `RewriteEngine`, que anulaba dentro del plugin las reglas de reescritura del `.htaccess` de la raíz, como las de un plugin de seguridad; probado en Apache 2.4 con `tests/playground/elements-htaccess.sh`; LiteSpeed no se probó); con nginx esas guías siguen servibles hasta que el paquete transformado las enmascare. La cabecera y los feeds sin `generator` ni el texto de los comentarios de Site Kit los limpia Tools (`Head_Trace`) con filtros de la fuente (`the_generator`, `googlesitekit_generator` y su traducción `gettext_google-site-kit`), sin búfer propio, así que no choca con el búfer de otro plugin; de cada comentario queda un `<!--  -->` vacío. `digitalisimo_tools_clean_head` se lee en cada llamada.

**Sin rastro aunque la marca esté apagada, segunda parte (2026-12-14):** a quien no puede editar (`edit_posts`), con el núcleo incluido, `/wp-json/wp/v2/types` y `/wp-json/wp/v2/taxonomies` ya no listan el tipo de la biblioteca ni sus taxonomías (por clave o `rest_base` con «elementor», en `rest_post_dispatch`, que sólo toca respuestas HTTP: `rest_do_request` los ve completos), `GET`/`HEAD /wp-json/wp/v2/types/<tipo del motor>` responde 404 `rest_type_invalid` como un tipo que no existe (en `rest_pre_dispatch`, así que también a una petición interna con `rest_do_request` hecha sin `edit_posts`, a la que el núcleo ya respondía 401) y el índice `/wp-json/wp/v2` no trae sus rutas (`Rest_Index::type_route()`, `types()` y `namespace_param()`); para quien edita (el editor, el MCP) y con un Elementor original instalado aparte todo sigue igual. Los JSON propios que sólo lee PHP y que decían «elementor» por URL (el manifiesto del núcleo `elementor/digitalisimo-core.json`, `marca/reglas.json`, `marca/vocabulario.json` y las plantillas del kit de ventas con su manifiesto) salen del ZIP como `<nombre>.json.php` con `<?php __halt_compiler();` delante (`json_to_php` de `scripts/build-packages.sh`): pedidos por URL no devuelven nada en Apache, nginx ni LiteSpeed, sin depender del `.htaccess`; sus lectores aceptan las dos formas (`Digitalisimo_Elements_Core::read_json()`, `Transform::read_json()`, `Sales\Catalog::read()`) y, si están las dos (un `.json` viejo que dejó una actualización por FTP), manda el `.json.php` y el verificador de la Release los acepta como a los documentos (mismo contenido tras esa línea). En la versión B, `build-packages.sh` vuelve a escribir `marca/arbol.php` con el ZIP terminado (después de `docs_to_php` y `json_to_php`, `scripts/marca-arbol.mjs`) y lo comprueba; la CI también: con la huella de antes de convertir, «Salud del sitio» daba crítico en todo sitio con B. Quedan servibles con la marca apagada, por ser del núcleo (con su huella) o leídos por su nombre: las traducciones JSON de scripts (`elementor/languages/*.json`), los `composer.json`, `installed.json` y `phpcs.xml` de `elementor/vendor*`, `turbo.json`, `assets-manifest.json` e `index.html` de `wp-one-package`, los SVG del núcleo y las plantillas `.twig` (propias y del núcleo, que Twig busca por su nombre): los cubre el paquete transformado (versión B), que los renombra, los enmascara o los quita.

**Preparar el encendido:** el CSS y el JS de los otros plugins y del tema que buscan clases o atributos del constructor aceptan también su nombre propio (`dg-…`, `data-dg-…`, D-2): `base.css` del tema, la regla en línea de la cabecera generada, `legacy-extensions.css` y `legacy-shapes.css` de Migración, el buscador de dominios de Hosting y las auditorías de SEO. Las hojas de paridad del tema (copia byte a byte de las de referencia) se imprimen en línea con la marca en vigor, para que la capa del front las renombre con el HTML. Estos selectores dobles se quitan en la versión C, cuando la marca propia sea la única.

## Fase 2: paquete transformado (opción A de DECISIONES)

Con `MARCA_PAQUETE=1`, `scripts/build-packages.sh` transforma una copia ya verificada con `scripts/marca-empaquetar.mjs`. La Release sigue sin ella hasta publicar la versión B; la CI construye y audita ese ZIP en cada corrida sin publicarlo: `validate.yml` falla si no pasa, y `release.yml`, mientras B no se publique, sólo avisa (`continue-on-error` con un aviso visible) para no frenar la Release de otro plugin.
- `elementor/` pasa a `motor/`.
- Lo no PHP con «elementor» se publica transformado y renombrado (`elementor` → `dg` en cada tramo de la ruta).
- Las direcciones del proveedor se neutralizan (decisión del dueño del 2026-12-09): una URL entera pasa a `about:blank#digitalisimo-vendor-off` (URL válida para `new URL()` y `postMessage`, no pide nada, `vendor-free.js` la reconoce por la marca y la desactiva, `identity.css` oculta el enlace) y un host suelto (`.elementor.com` de una comprobación de origen) a `off.invalid`, un dominio reservado que nunca resuelve. El valor de `utm_*` con la palabra en enlaces a otros sitios cambia; su host y su ruta, no (B-4). `neutralizeVendor()` de `scripts/marca-transform.mjs`, con su prueba `tests/elements-marca-proveedor.mjs` (también que el JS y el JSON siguen analizándose igual). El `changelog.txt` del núcleo y el `installed.json` de Composer (nada los lee en tiempo de ejecución) ya no se publican: sólo quedan en los originales.
- Los originales van a `marca/originales.php`, que empieza con `<?php exit;`, así que no se sirven.
- El paquete lleva `marca/indice.php`, `marca/reglas.php` y `marca/arbol.php`, con la huella del árbol transformado.

En el sitio (`modules/digitalisimo-marca/class-package.php`):
- **Marca apagada o bloqueada:** los originales se despliegan una vez por versión en `uploads/digitalisimo-elements/base-<versión>/` y las URL del núcleo y de lo cambiado apuntan ahí. Se despliegan al actualizar (con la versión nueva leída del disco, aunque el gancho corra con el código anterior) o después de responder la primera petición web que los necesita (`deploy_later()`, en `shutdown`, con `fastcgi_finish_request` si existe; con mod_php, sin él, ese primer visitante espera la copia una vez); **nunca desde la línea de órdenes** (WP-CLI o `php wp-cron.php` del cron del sistema, `PHP_SAPI`: corrido como root dejaría carpetas que el servidor web no puede borrar).
  - **Cerrojo (P-2 de la revisión F3):** `flock` sobre `base-<versión>.lock`, que el sistema suelta si la petición muere; nunca queda colgado ni lo toman dos peticiones a la vez. Antes de empezar se anota el intento como fallo «no terminó»: si la petición muere por tiempo o por memoria, cuenta como fallo (espera creciente, aviso). Un cerrojo ocupado tres veces seguidas sin un intento anotado (un `flock` colgado en NFS o FUSE) también cuenta como fallo. Mientras el plugin está activo el archivo del cerrojo no se borra; al desactivarlo o desinstalarlo, sí.
  - **Copia:** en una carpeta temporal única (`.tmp-<pid>-<azar>`), validada contra el índice (cada archivo esperado con su tamaño, y nada de más) antes de escribir `.listo` (con la lista de lo copiado y sus tamaños) y cambiarla de una vez. Antes de escribir `.listo` (también al actualizar, porque `after_update()` llama a `deploy()`) se piden por HTTP, de la carpeta temporal, archivos que el front carga: `motor/assets/js/frontend.min.js`, `motor/assets/css/frontend.min.css`, un separador SVG y un JSON de `motor/assets/`, mirando también el `Content-Type` (revisión F3-3). Si `uploads` niega alguno (401, 403, 404, 406, 410 o 415, o un 200 con otro tipo; el JSON también vale como `text/plain`, porque el front lo lee con `fetch`, y con la cabecera repetida cuenta la última, como en el navegador), la copia aparece con `.sin-http` y el motivo, el fallo se anota y los originales siguen saliendo por PHP hasta que el servidor los sirva; nadie usa la copia antes de comprobarla. Un 5xx, una redirección o un sitio que no puede llamarse a sí mismo no se saben y se usa la copia. Se borran sólo los temporales muertos: los de la misma versión (con el cerrojo en mano) y, de otras versiones, los de más de una hora. «Salud del sitio» comprueba la copia desplegada contra esa lista (lo que otros agreguen, como un `index.php` de una herramienta de seguridad, no cuenta); si le falta algo, quita `.listo` y se vuelve a desplegar.
  - **Mientras no están desplegados (P-1):** se están desplegando, el despliegue falló o `uploads` no se puede escribir. La petición sigue con la marca **apagada**: el HTML de siempre, y los originales que cambiaron salen del propio paquete por PHP (`wp-admin/admin-ajax.php?digitalisimo_elements_original=<versión>/motor/…` o `…/p/…`, `Package::serve()`: nunca en una página, así una caché que no mire la consulta no guarda un CSS como la portada; sin cookies; `Cache-Control: private`, un año con `immutable` sólo si la versión de la URL es la instalada; `Content-Length` sólo si nadie comprime la salida; la doble barra que arma el JS del núcleo se colapsa). «Salud del sitio» pide uno por esa ruta y avisa en crítico si responde 401, 403 o 429. Lo que no cambió sale del plugin como siempre (es idéntico). Nunca se sirve el HTML original con los assets transformados (B-1), ni la marca encendida sin sus guardas (complementos de terceros, editor sin validar). Lo que sirve por PHP es una lista cerrada: nada ejecutable, ni idiomas, ni nombres publicados (tampoco sus variantes en mayúsculas), ni rutas con `..`, ni enlaces simbólicos hacia fuera de `motor/` (ruta real acotada), sólo tipos de assets, y sólo con la marca apagada. Las hojas servidas así llevan sus `url()` relativos resueltos, y `urls.assets` de la configuración apunta ahí para los trozos de webpack. Es más lento (cada archivo pasa por WordPress, con caché del navegador de un año) pero correcto; el aviso del escritorio y «Salud del sitio» (recomendado, no crítico) lo dicen así. Al quedar desplegados se purgan las cachés de página.
  - Un fallo queda en `digitalisimo_elements_marca_despliegue` con su motivo; el siguiente intento espera 5 min, 10, 20… hasta 6 h. Las carpetas de otras versiones quedan marcadas (`.retirar`) y se borran un día después; la limpieza y la petición que vuelve a usar una carpeta marcada usan el mismo cerrojo (una carpeta en uso nunca se borra). Nunca se copia a uploads nada que un servidor pueda ejecutar (`Package::EXECUTABLE`: `.php`, `.php7`, `.phtml`, `.phar`, `.pht`, `.phps`, sin distinguir mayúsculas).
  - **Con la marca apagada**, `urls.assets` (de donde webpack arma sus trozos) se corrige **en su origen**: `elementor/frontend/assets_url` y la clave `urls` de la configuración del front, de la consola, del editor y del escritorio (sólo `urls`; lo demás es del cliente). Los scripts y hojas encolados ya salen bien por `plugins_url`, `style_loader_src` y `script_loader_src`. Por eso **el escritorio y admin-ajax no llevan búfer**: nada de lo que el editor vuelve a guardar se reescribe y ninguna respuesta del escritorio se junta en memoria (I-7). El **front** lleva un solo búfer **entero** (guarda de reentrada; la revisión F3-2 mostró que uno por bloques desordena y pierde bytes cuando otro búfer de más arriba junta la página en `shutdown`, con búferes anidados y con `ob_end_clean`): cambian las URL de lo que el paquete transformó y la carpeta suelta `…/motor/assets/`, una URL guardada con la carpeta del repositorio (`…/elementor/assets/`, p. ej. la imagen de relleno en `_elementor_data`) sale con `motor/`, y la palabra enmascarada vuelve (`&#101;lementor` → `elementor`). Si otro búfer de más arriba junta la página con `ob_get_clean()`, PHP no pasa la página por el nuestro: sale entera y en orden, con lo encolado y `urls.assets` ya corregidos. Las **respuestas REST** (P-3) pasan por `rest_pre_echo_response` con las mismas URL, salvo con `context=edit` (datos que el cliente vuelve a guardar) y sin tocar la palabra enmascarada. En el núcleo, las URL de assets en REST salen de `ELEMENTOR_ASSETS_URL` (por ejemplo, la imagen de relleno de los controles en los esquemas del MCP); se midió por código, no en el editor.
  - Una **carpeta** del plugin (`…/motor/`, la de `Digitalisimo_Elements_Core::asset_paths()`) nunca se mapea a la copia: con ella se arman las URL que `old_asset_urls()` deja en `_elementor_data` y el 301 de `redirect_old_asset()`, y la copia lleva la versión y se borra al actualizar (revisión F3-3, N-2). Sólo los archivos van a los originales. En `redirect_old_asset()`, un archivo que el paquete cambió (o renombró) va con **302** a la URL que le toca según el modo (`Package::old_asset_url()`: con la marca apagada, su original; encendida, el nombre publicado), nunca con 301 a la copia transformada; lo demás sigue con el 301 de siempre. El contenido del constructor pasa además por `elementor/frontend/the_content`, por si otro búfer junta la página con `ob_get_clean()`, salvo dentro del transformador de componentes: lo que pinta un componente va a la caché de elementos (24 h) y no debe llevar la URL de `base-<versión>`; el filtro del documento entero corre después sobre todo.
  - Las hojas de PRO y de los módulos copiadas en `p/` llevan sus `url()` **sin dominio** (P-4): la copia es de toda la instalación y en una red cada sitio los pide a su propio dominio; tras un cambio de dominio no quedan URL viejas. Con el plugin en otro dominio que la copia (una CDN), van enteros.
  - **Salir del paquete transformado (P-5):** al actualizar al paquete de siempre, las carpetas `base-*` quedan para retirar (la limpieza programada corre también con el paquete de siempre) y se purgan las cachés; al desactivar Elements se borran (en una red, sólo al desactivarlo en toda la red); al desinstalarlo, también.
- **Marca encendida:** las URL salen con el nombre publicado y los originales desplegados se borran.

**Requisitos antes de encender el paquete transformado en un sitio** (revisión F3-2):
- **URL guardadas en el contenido.** Lo que el editor guarda con `ELEMENTOR_ASSETS_URL` (p. ej. la imagen de relleno en `_elementor_data`) lleva la carpeta del paquete en uso: `elementor/` con el paquete de siempre, `motor/` con el transformado. Desde la fase 3 ya no hace falta reemplazarlas: al leer `_elementor_data` y `_elementor_page_settings` (front y editor) y en la redirección de assets viejos, cada paquete acepta también la carpeta del otro (`Digitalisimo_Elements_Core::sibling_asset_path()`), en los dos sentidos. Sólo al volver a una versión anterior a esa hay que correr el `wp search-replace` de «Fase 4».
- **`/wp-admin/` restringido y `robots.txt`.** Mientras los originales salen por PHP, el front los pide a `wp-admin/admin-ajax.php`. Un `/wp-admin/` restringido por IP o contraseña tiene que dejar pasar `admin-ajax.php`, y un `robots.txt` con `Disallow: /wp-admin/` tiene que llevar `Allow: /wp-admin/admin-ajax.php`, o Google no ve los estilos. «Salud del sitio» avisa del 401, 403 o 429. Esa prueba es asíncrona (REST `digitalisimo-elements/v1/salud-archivos`, sólo con `view_site_health_checks`): pide un archivo por HTTP y no frena la carga de la pantalla.
- **Encender por la constante.** Con `DIGITALISIMO_ELEMENTS_MARCA = 'on'` en wp-config.php no pasa por «Guardar», así que no se purgan las cachés: las páginas guardadas antes siguen pidiendo los originales y `serve()` responde 404 con la marca encendida. Al cambiar la constante, hay que purgar la caché de página y la del CDN.

Con el paquete transformado, la marca propia no se enciende hasta que se valide la capa del escritorio y del editor (D-12). El 2026-11-27 pasó en Playground el recorrido del editor con la marca encendida y el paquete transformado, y la fase 3 (2026-12-09) lo repitió con el paquete construido como en la Release. Desde entonces, en la versión B se enciende **sólo con `DIGITALISIMO_ELEMENTS_MARCA` en `'on'`** en wp-config.php (sitio por sitio, lo decide DIGITALÍSIMO); la opción guardada sola sigue «no disponible» hasta la versión C. El filtro `digitalisimo_elements_marca_editor_ready` sigue sirviendo para las pruebas.

Con la marca apagada, el núcleo calcula `ELEMENTOR_URL` al incluirse (antes de que el paquete filtre `plugins_url`): la salida del front, del escritorio y de AJAX cambia `…/motor/assets/` por la carpeta de los originales desplegados (`Package::off_urls()`), así los trozos de webpack y las librerías que arma su configuración también salen de los originales.

### Una sola transformación para el JS, el HTML y los datos

El JS se transforma **por contexto** (`scripts/marca-transform.mjs`, analizador léxico): los identificadores de código (`elementor` → `digitalisimo`, `elementorFrontend` → `digitalisimoFrontend`), las cadenas, plantillas y expresiones regulares con las reglas de clases y datos (`.elementor-x` → `.dg-x`, `elementor/…` y `elementor-pro/…` → `digitalisimo/…`, `elementor_x` → `digitalisimo_x`, dominios de texto `elementor` → `dg`), `el.dataset.elementorX` → `dgX` (el atributo `data-dg-*`) y los alias de URL del escritorio. El servidor (`Transform::str`, `ident`, `lex`) aplica exactamente las mismas reglas al JS en línea, a la configuración del editor (`var X = {json}` como datos: el contenido de `elements`, títulos, textos y CSS del cliente no cambia) y a las respuestas de AJAX y de la API. `tests/elements-marca-paridad.mjs` compara las 1 900 cadenas reales de los bundles en Node y en PHP: tienen que dar lo mismo, o el JS busca un nombre y el HTML trae otro.

### El editor (D-12)

`Editor_Layer`, sólo con el paquete transformado y la marca en vigor:
- **entra**: la acción AJAX `digitalisimo_<x>` → `elementor_<x>` si el motor la registró; las rutas `digitalisimo…/…` → el espacio del motor que las produce; las metas `_digitalisimo_x`/`_dg_x` de `wp/v2` y la plantilla de página; claves y valores con su forma exacta en el vocabulario (`marca/vocabulario.json`, derivado del JS por `scripts/marca-vocabulario.mjs`, con su prueba). Nunca el texto libre ni `elements`;
- **sale**: las respuestas de los espacios del motor, de AJAX y de `wp/v2` (claves de `meta`, plantilla) con las reglas; el índice `/wp-json/` y los `OPTIONS` con sus esquemas renombrados; la vista previa abre con `dg-preview`.

### Lo que el servidor lee para pintar

Se publica **el contenido original, con la palabra enmascarada** en una forma que su lector decodifica igual, así sirve con la marca encendida y apagada sin desplegar nada:
- SVG de separadores y HTML: `&#101;lementor` (la capa lo reconoce en las clases);
- Twig de los componentes atómicos: en el código, la cadena partida `('elemen' ~ 'tor/macros')` (Twig y Twing la unen igual); en el HTML, la entidad; los comentarios con la palabra se quitan;
- JSON del kit de ventas: `\u0065lementor` (`json_decode` da lo de siempre);
- guías Markdown del MCP: un separador invisible (U+200D) dentro de la palabra, que el mapa del MCP, la ruta vieja y el proxy del editor quitan al responder.

**Huella (P-5):** `marca/arbol.php` lleva la huella del árbol publicado y la lista de sus archivos. «Salud del sitio» sólo mira esos archivos (lo que otros plugins escriben en la carpeta no lo marca como crítico) y recalcula la huella sólo si cambian tamaños y fechas, o una vez al día.

Las licencias se conservan enteras (la GPL pide no quitar los avisos) en un `.php` que pedido por URL no devuelve nada. Las cuatro fuentes con la palabra en los nombres de glifos (`eicons` y `fa-brands`, `.ttf` y `.eot`) se corrigen con una palabra del mismo largo y las sumas de comprobación recalculadas. Los idiomas `elementor-<idioma>.l10n.php` salen como `dg-<idioma>.l10n.php` (`lang_dir_for_domain`, `load_translation_file`); con la marca apagada, las traducciones de los scripts se leen del original (sus claves son las del JS original).

### Redes

La carpeta de originales es una por instalación (`wp-content/uploads/digitalisimo-elements/base-<versión>/`), compartida por todos los sitios porque los archivos del plugin también lo son. Al encender la marca, en un sitio o en la red, y sólo si en todos los sitios queda en vigor (`Package::network_all_on()` mira el estado de cada sitio, no sólo el valor guardado: bloqueada o no disponible cuenta como apagada; hasta 500 sitios; sólo lee la lista de complementos que cada sitio ya tiene en caché, sin calcularla ni escribirla, y un sitio sin ella cuenta como apagado), se purgan las cachés de página conocidas y la carpeta queda para retirar: se borra un día después, porque las páginas en caché la siguen pidiendo. Si antes un sitio la vuelve a usar, se desmarca; si ya se borró, su primera petición la vuelve a desplegar. Mientras algún sitio de la red la necesite, sus archivos se pueden pedir por URL desde cualquier sitio de la red.

### Exportaciones

Con la marca en vigor: la plantilla suelta sale como `dg-<id>-<fecha>.json` con la plantilla de página propia; el WXR de Herramientas → Exportar con `digitalisimo_library`, sus taxonomías y `_dg_*`; al importar se aceptan los dos nombres sólo si el archivo trae el tipo o una taxonomía con nombre propio (`digitalisimo_library`…, visto en `import_start`) o con la marca en vigor: con todo apagado, un WXR cualquiera entra como siempre y una meta ajena `_dg_data` no pasa a `_elementor_data` (N-2). Escribir `digitalisimo_canvas` en `_wp_page_template` guarda `elementor_canvas`. Pendientes: el ZIP de varias plantillas y los kits.

### Peso del ZIP

El paquete transformado no publica el JS ni el CSS sin minificar del motor que tienen su `.min` (sólo se cargan con `SCRIPT_DEBUG`; la URL sirve el `.min`). Medido el 2026-11-27: ZIP normal 31,8 MB, transformado 35,2 MB (antes de la poda, 52 MB).

## Fase 3: validación del paquete transformado (2026-12-09)

Todo en Playground con el paquete construido como en la Release (`MARCA_PAQUETE=1 bash scripts/build-packages.sh`), nunca en producción. El recorrido es `tests/playground/brand-zero-trace.sh` (variables `PAQUETE=1`, `MARCA=on|off`, `OUT`, `PORT`); `compare.cjs`, en la misma carpeta, compara dos corridas.

- **Construcción:** el ZIP transformado pesa 37 MB; neutraliza 505 direcciones del proveedor en 39 archivos y la auditoría `tests/brand-zero-trace.mjs --zip` da 0 en todas las capas que fallan. La capa informativa `nombres_php` cuenta 83 archivos PHP del núcleo con la palabra en el nombre (`motor/elementor.php`, el vendor de Composer); no se sirven, y renombrarlos es parte de lo delicado.
- **Editor:** con la marca encendida y con la marca apagada se abre, se edita un texto, se guarda, se publica un borrador con su plantilla de página y el front muestra lo editado, sin errores de consola y sin pedir nada al proveedor ni a `off.invalid` (comprobaciones E1–E7, V1 y V2).
- **El front se ve igual:** se comparan el DOM, con los nombres de clase normalizados, más los estilos calculados de cada elemento y la captura de la página entera de la portada, de una página de prueba y de una página pesada (la plantilla de venta completa, 335 KB y 1769 elementos). La portada y la página de prueba quedan idénticas píxel por píxel entre el paquete de siempre, el transformado apagado y el transformado encendido. En la página pesada sólo cambia qué contenedores ya recibieron `e-lazyloaded` al tomar la captura: varía de una corrida a otra también sin la marca (24, 25 o 26 de 31), porque depende del momento del IntersectionObserver.
- **Corrida final (R7, con todos los arreglos):** el editor pasa E1–E7, el front no da ningún 404 ni error de consola aunque la transición de los ajustes vacíe la caché en la primera visita, y frente al paquete de siempre la portada y la página de prueba quedan idénticas píxel por píxel; en la página pesada, el DOM y los estilos sólo difieren en el orden de dos clases que el JS agrega en momentos distintos.
- **Peticiones:** con la marca encendida, el front, el escritorio y el editor no piden nada al proveedor ni a la dirección neutra.
- **Arreglado en esta fase:**
  - El id del lightbox de vídeo va en JSON dentro de `data-settings` y en base64 dentro de `#elementor-action`; ahora cambia también ahí.
  - `return_to` del escritorio ya sale con el alias.
  - Las URL guardadas con la carpeta del otro paquete siguen funcionando (`sibling_asset_path()`).
  - Hasta la versión C, la compuerta del editor (D-12) sólo se abre con la constante.
  - Las copias del CSS generado ya no se borran al vaciar la caché del constructor. En la primera visita, la transición de los ajustes del front (`Front\Transition`, por wp-cron) vaciaba la caché justo después de mandar la página, y sus `post-N.css` daban 404. Ahora se marcan viejas, la página siguiente las rehace y sólo se borran las que siguen viejas en el vaciado siguiente, como los originales desplegados (I-6).
  - La lista de hosts de `digitalisimoVendorFree`, que se imprime en cada pantalla del escritorio y del editor, sale invertida y los dos scripts la voltean.
- **Lo que queda en el escritorio y el editor con la marca encendida** (sólo lo ve el administrador en el código fuente; el front, la API, el MCP, las direcciones y los textos visibles dan 0):
  - En el escritorio, de 20 a 30 apariciones por pantalla: nombres de opciones y de metas de la base (`elementor_cpt_support`, `_elementor_template_sub_type` en los enlaces de crear plantilla), el script de alias y la configuración de `wp-core-commands`. Renombrar identificadores de la base es lo delicado que queda fuera de esta fase.
  - En el editor, unas 3300 apariciones: casi todas son nombres de controles y selectores de la configuración del editor (`elementor-group-control-…`, `{{WRAPPER}} .elementor-…`), que el servidor arma para el panel. El editor funciona con ellos (E1–E7). Cambiarlos sin romper los selectores del CSS que ya está guardado en cada sitio es trabajo de otra fase.

### Costo de la capa del front

Es `Front_Layer::page()`, medido dentro de la petición con la mediana de 15 vueltas. La memoria es el pico adicional.

| Página | Tamaño | Apariciones | Tiempo | Memoria |
|---|---|---|---|---|
| Portada de prueba (Playground) | 98 KB | 145 | 3,3 a 5,8 ms | +0,3 MB |
| Página pesada (Playground) | 335 KB | 2335 | 10,6 a 14,6 ms | +1,0 MB |
| Portada del .lat, HTML real (php-wasm) | 266 KB | — | 21 → 14 ms | +0,7 MB |
| Portada del .mx, HTML real (php-wasm) | 406 KB | — | 23 → 15 ms | +1,1 MB |

Los rangos de Playground son de tres corridas, con la carga del servidor distinta en cada una. La flecha es antes → después de la optimización de esta fase: las etiquetas sin la palabra se saltan y las repetidas se recuerdan por documento, hasta 4000. Las etiquetas eran la mayor parte del costo. php-wasm es entre 1,5 y 3 veces más lento que PHP nativo, así que en el servidor serán unos 5 a 10 ms por página sin caché. Con la caché de página, el costo es cero, porque la capa sólo corre al generar la página. La respuesta completa en Playground no cambia más allá del ruido: medianas de 2,4 a 3,4 s con la marca y sin ella.

## Fase 4: publicación y encendido (plan, 2026-12-09)

Nada de esto se enciende en producción sin la orden del dueño. Orden: versión B en todos los sitios → encender sitio por sitio por la constante (primero el sitio de prueba de cliente, después el .lat, al final el .mx) → versión C.

### Versión B: paquete transformado con la marca apagada

- **Publicarla** es un cambio de una línea: construir Elements con `MARCA_PAQUETE=1` en la Release (`release.yml`, paso que arma los ZIP de la suite). La CI ya construye y audita ese paquete en cada push (paso «Paquete transformado de Elements»: `MARCA_PAQUETE=1 bash scripts/build-packages.sh` y `node tests/brand-zero-trace.mjs --zip`, que falla con cualquier «elementor» servible o dirección del proveedor). Al publicar B, en `release.yml` se quitan `continue-on-error` y el aviso de ese paso, para que vuelva a frenar.
- Con la marca apagada el sitio funciona como hoy: al actualizar se despliegan los originales en `uploads/digitalisimo-elements/base-<versión>/` (o salen por PHP mientras tanto, P-1) y el HTML no cambia. Lo validó la corrida R2 de la fase 3.
- **Antes de publicarla en un sitio:** `/wp-admin/admin-ajax.php` accesible y, si `robots.txt` bloquea `/wp-admin/`, con `Allow: /wp-admin/admin-ajax.php` (los originales pueden salir por ahí mientras se despliegan); «Salud del sitio» lo avisa.
- **URL guardadas con `motor/`:** desde esta rama ya no hace falta reemplazar nada en la base: al leer `_elementor_data` y `_elementor_page_settings`, y en la redirección de assets viejos, cada paquete acepta también la carpeta del otro (`Digitalisimo_Elements_Core::sibling_asset_path()`). Si se quiere dejar la base limpia (por ejemplo, antes de volver a una versión anterior a esta), con WP-CLI en el sitio (en una red, con `--url=` o `--network`), dos pasadas porque el JSON guarda las barras escapadas:
  ```
  wp search-replace '/plugins/digitalisimo-elements/motor/assets/' '/plugins/digitalisimo-elements/elementor/assets/' --precise --dry-run
  wp search-replace '\/plugins\/digitalisimo-elements\/motor\/assets\/' '\/plugins\/digitalisimo-elements\/elementor\/assets\/' --precise --dry-run
  ```
  (sin `--dry-run` para aplicarlo; al revés para ir de `elementor/` a `motor/`). Después: Elements → Herramientas → «Regenerar CSS» y purgar la caché de página y del CDN.

### Encender un sitio (por la constante, sitio por sitio)

Requisitos del sitio: versión B instalada y con los originales desplegados («Salud del sitio» sin aviso de la marca), tema DIGITALÍSIMO (D-11; el tema «Hello» deja `themes/hello-elementor/` en cada página), sin complementos de terceros que extiendan el constructor (si los hay, la marca queda «bloqueada»: probarlos antes en staging con «forzarla») y un respaldo reciente.

1. En `wp-config.php`, antes de «That's all, stop editing»:
   ```php
   define( 'DIGITALISIMO_ELEMENTS_MARCA', 'on' );
   ```
   Con el paquete transformado, la constante en `'on'` es lo que habilita la capa validada del editor (D-12) en ese sitio; la opción del panel sola sigue sin encenderla hasta la versión C.

   **En una red (multisitio) la constante enciende TODOS los sitios a la vez:** `wp-config.php` es uno para toda la red y la constante manda sobre la opción de cada sitio (`Toggle::values()`). Para encender un solo sitio de una red, no se pone la constante:
   - Se abre la compuerta sólo para ese sitio con un mu-plugin `wp-content/mu-plugins/digitalisimo-marca.php`, con el ID del sitio:
     ```php
     <?php
     add_filter( 'digitalisimo_elements_marca_editor_ready', static function () {
         return in_array( get_current_blog_id(), array( 7 ), true );
     } );
     ```
   - Se guarda la marca en la opción de ese sitio, que en una red no hereda si trae su propio valor: `wp option update digitalisimo_elements_marca '{"mode":"on","force":false}' --format=json --url=<sitio>`.
   - Los demás sitios siguen apagados: sin la compuerta abierta, su estado es «no disponible» aunque hereden «on» de la red.
   - Los originales desplegados, que son uno por instalación, sólo se borran cuando todos los sitios de la red quedan encendidos (`Package::network_all_on()`).
   - Para apagarlo, se quita el ID del mu-plugin o se pone la opción en `off`; después se purgan las cachés.

   `define( 'DIGITALISIMO_ELEMENTS_MARCA', 'off' );` apaga la marca en todo el sitio o en toda la red, aunque esté guardada en «on». La pantalla lo dice como «Apagada por constante».
2. Purgar la caché de página y del CDN (la constante no pasa por «Guardar», que es lo que purga).
3. Comprobar como visitante: portada y dos páginas internas sin «elementor» en el código fuente (fuera del contenido del cliente), sin errores de consola; un formulario enviado; el carrito o la búsqueda si los hay. Como administrador: abrir el editor en una página, cambiar un texto, actualizar y ver el cambio en el front.
4. Vigilar un día los 404 (SEO → registro de 404) y los errores de PHP.

Orden: el sitio de prueba de cliente (tema DIGITALÍSIMO, sin complementos del constructor: sin bloqueos), el .lat (antes cambiar a tema DIGITALÍSIMO: hoy usa Hello), el .mx al final (D-11, también con Hello).

### Revertir

- **Apagar la marca** (sigue la versión B): quitar la constante o ponerla en `'off'` y purgar las cachés. Los originales se vuelven a desplegar en la primera petición (mientras tanto salen por PHP).
- **Volver al paquete de siempre** (versión anterior o ZIP sin transformar): instalarlo por encima; las carpetas `base-*` quedan para retirar y se borran un día después (P-5); las URL guardadas con `motor/` siguen funcionando con esta versión o posterior (si se vuelve a una anterior a esta rama, correr antes el `search-replace` de arriba de `motor/` a `elementor/`).
- Volver a v529 o anterior rompe el MCP nuevo (ver «Plan de reversa»).
