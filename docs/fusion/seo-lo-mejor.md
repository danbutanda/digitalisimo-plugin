# SEO: lo mejor de cada plugin para DIGITALÍSIMO SEO

> Estado: estudio del 2026-11-30 sobre las copias de `reference/plugins/seo/` (que no entran en Git), leídas sin
> ejecutarlas. Pedido del dueño: «revisa qué hacen para mejorar el nuestro agarrando lo mejor de los demás, como lo
> hicimos con el constructor Elements». Completa `docs/fusion/mercado-seo-seguridad.md` (estudio por familias) y
> `docs/SEO_RANKMATH_OBJECTIVE.md` (RM1–RM16, ya publicado): aquí no se repite lo de Rank Math salvo para comparar.
> Lo nuestro se comprobó en el código de `digitalisimo-seo/` (SEO 1.0.268), no en la documentación.

## Copias estudiadas

| Copia | Versión | Licencia que declara el ZIP |
|---|---|---|
| `wordpress-seo.28.9.zip` (Yoast SEO) | 28.9 | GPL v3 o posterior (cabecera de `wp-seo.php` y `license.txt`) |
| `wordpress-seo-premium.zip` (Yoast SEO Premium) | 28.9 | GPL v3 o posterior (cabecera de `wp-seo-premium.php` y `license.txt`) |
| `wp-seopress.10.4.zip` (SEOPress) | 10.4 | GPLv3 o posterior (cabecera de `seopress.php` y `readme.txt`) |
| `wp-seopress-pro.zip` (SEOPress PRO) | 10.4 | GPLv3 o posterior (cabecera de `seopress-pro.php` y `readme.txt`) |
| `wp-schema-pro.zip` (Schema Pro) | 2.12.5 | «GPL2» en la cabecera; el archivo `LICENSE` es el texto de la GPL v3 |
| `schema-premium.zip` (Schema Premium) | 1.2.7.3 | GPL v2 o posterior (cabecera y `license.txt`) |
| `seo-by-rank-math.zip` / `seo-by-rank-math-pro-2.zip` | 1.0.279 / 3.0.123 | GPL-3.0+ (el PRO enlaza el texto de la GPL-2.0) |

## 1. Matriz función por función

Leyenda de la columna «Nosotros»: **Tiene** (verificado en el código), **A medias** (existe pero con un hueco
concreto), **Falta**. «Mejor» dice quién lo resuelve mejor hoy y por qué.

### Contenido

| Función | Yoast (+Premium) | SEOPress (+PRO) | Schema Pro / Premium | Nosotros | Mejor y por qué |
|---|---|---|---|---|---|
| Análisis SEO del contenido | 21 chequeos (`keyphraseDensity`, `introductionKeyword`, `subheadingsKeyword`, `imageKeyphrase`, `textCompetingLinks`…) en el editor, en vivo | 7 chequeos sobre el HTML renderizado (enlaces, Hn, medios, legibilidad básica) | — | **Tiene**: 17 comprobaciones al guardar (`class-content-analysis.php`), puntuación en la columna, keyword repetida en otro contenido | Yoast: más chequeos y en vivo. Lo nuestro ya cubre los de más peso y añade la keyword repetida («canibalización»), que Yoast sólo da en Premium |
| Legibilidad en español | Sí, con datos propios de `es` (`js/dist/languages/es.js`): oraciones largas, palabras de transición, voz pasiva perifrástica, comienzos repetidos, fórmula por sílabas tipo Fernández-Huerta | Sin fórmula ni lista de transiciones; PRO trae sólo palabras vacías en 38 idiomas (`templates/stop-words/spanish.json`) | — | **Tiene** (fase 3): `class-readability.php` con reglas y listas propias (oraciones de más de 25 palabras, párrafos, pasiva perifrástica y «se» como aviso, transiciones, comienzos repetidos, subtítulos cada 300 palabras e índice Szigriszt-Pazos con la escala INFLESZ y silabeo propio), con su puntuación aparte | **Yoast**, por mucho: es el único con reglas del español. Se puede reescribir con listas propias (sin copiar su JS) |
| Palabra clave principal y adicionales | Principal gratis; hasta 5 adicionales en Premium (`_yoast_wpseo_focuskeywords`, JSON) | Varias, separadas por coma (`_seopress_analysis_target_kw`) | — | **Tiene** (fase 3): cada secundaria se analiza (texto, subtítulos, densidad, que no compita con la principal ni sea la principal de otra página) | Yoast Premium: analiza cada adicional por separado |
| Formas de palabra (plural, género) | Gratis para `es` («word form recognition»); Premium descarga morfología de `my.yoast.com` | No | — | **Tiene** (fase 3): reglas propias sin descargas en `class-keyword-match.php` (plural -s/-es/-ces, género sólo de oficios y personas, invariables, sin artículos ni preposiciones y sin cruzar el fin de oración), sólo con texto en español | Yoast. Plurales y género del español son reglas cortas que podemos escribir |
| Sinónimos | Premium (`_yoast_wpseo_keywordsynonyms`) | No | — | **Falta** | Yoast Premium |
| Enlazado interno sugerido | Premium: índice de «palabras prominentes» (tabla propia con raíz y peso) y huérfanos | PRO: «palabras significativas» del contenido | — | **Tiene**: `Links::suggest()` por keywords, recuentos, huérfanas y pilares sin enlaces (RM7) | Empate práctico. El índice de Yoast encuentra relaciones sin keywords escritas, a costa de una tabla grande; lo nuestro es más ligero |
| Contenido pilar | Cornerstone y «cornerstone desactualizado» (Premium) | — | — | **Tiene** pilar y secundarios; **falta** el aviso de pilar sin actualizar | Yoast Premium por el aviso de antigüedad |
| Vista previa en Google y redes | Sí (Google, Facebook, X) | Sí | — | **Tiene** la de Google en el editor; social sin vista previa | Yoast/SEOPress por la vista previa social |

### Técnico

| Función | Yoast (+Premium) | SEOPress (+PRO) | Schema Pro / Premium | Nosotros | Mejor y por qué |
|---|---|---|---|---|---|
| Redirecciones | Premium: 301/302/307/410/451, simple o regex, en la opción `wpseo-premium-redirects-base`; exporta a Apache, `.htaccess`, nginx y CSV | PRO: 301/302/307/410/451 y regex como contenido `seopress_404`, contador de visitas | — | **Tiene** (RM2): 5 códigos, 5 comparaciones, categorías, programación, CSV, cadena A→B→C en un salto, bucles rechazados, 301 automática al cambiar un enlace | **Nosotros**, salvo la exportación a reglas del servidor (Yoast). Yoast Premium también crea la 301 al cambiar un enlace (con «deshacer» en el aviso); SEOPress sólo si se pide desde su aviso |
| Monitor 404 | Premium (sólo redirige; sin registro propio) | PRO: registro con limpieza por cron y correo de alerta | — | **Tiene** (RM3): registro, exclusiones, un clic a redirección | SEOPress por el correo de alerta |
| Sitemap XML e imágenes | Gratis, con imágenes | Gratis, con imágenes y mapa HTML | — | **Tiene** documentos, imágenes, mapa HTML | Empate |
| Sitemap de vídeo | Add-on aparte (no está en el ZIP) | PRO, con datos de YouTube | — | **Tiene** (opt-in, biblioteca y Vimeo); YouTube no, porque su oEmbed no da fecha | SEOPress (YouTube). Sin clave de API no hay forma honesta de dar la fecha |
| Sitemap de noticias | Add-on aparte | PRO | — | **Tiene** (RM4) | Empate con SEOPress PRO |
| robots.txt | Reglas por casillas (bloquear GPTBot, CCBot, Google-Extended…) | PRO: editor con revisiones | — | **Tiene**: reglas adicionales, política de bots de IA, vista previa | Empate; el editor libre de SEOPress es más arriesgado |
| llms.txt | Gratis | PRO | — | **Tiene** (`class-llms.php`) | Empate |
| IndexNow | Gratis (`api.indexnow.org`) | Gratis (`api.indexnow.org`); PRO añade la Indexing API de Google | — | **A medias**: el envío automático vive en `Digitalisimo_Integrations_SEO_AI`, que sólo se carga con IA Tools instalado (`digitalisimo-integrations.php`) | Yoast y SEOPress: funciona con el plugin solo |
| Limpieza del `<head>` | Gratis (`remove_*`: feeds, shortlinks, emojis, generator…) | Gratis (`seopress_advanced_advanced_*`) | — | **Tiene** (`class-seo-cleanup.php` y rendimiento) | Empate |
| Migas de pan | Gratis, bloque y función | PRO, bloque | Schema Pro: bloque | **Tiene**: shortcode, widget de Elements y BreadcrumbList | Empate |
| Verificación de buscadores | Google, Bing, Yandex, Baidu, Ahrefs, Pinterest | Google, Bing, Yandex, Baidu, Pinterest | — | **Tiene** Google, Bing, Baidu, Yandex, Pinterest, Norton y otras etiquetas | Empate |
| Rendimiento | Tablas «indexables» propias (consultas rápidas, migraciones pesadas) | Carga condicional, caché en memoria | — | **Tiene**: clases bajo demanda (`lazy-hooks.php`), y un módulo de rendimiento que ninguno trae (fuentes, imágenes, CSS, JS) | **Nosotros** |

### Schema

| Función | Yoast (+Premium) | SEOPress (+PRO) | Schema Pro / Premium | Nosotros | Mejor y por qué |
|---|---|---|---|---|---|
| Grafo con `@id` | Sí (WebSite, WebPage, Organization/Person, Article, Breadcrumb…) | Sí (gratis, `SchemaGraph.php`) | No: un bloque por schema | **Tiene** un solo `@graph`, unificado con el de WooCommerce y validado | Empate Yoast/nosotros |
| Tipos disponibles | ~25 automáticos | PRO: 14 automáticos y 15 manuales | Schema Pro: 29 tipos; Schema Premium: ~230 (árbol de schema.org) | **Tiene** ~20 entidades + JSON propio por contenido | Schema Premium en cantidad; en la práctica Google sólo da resultados enriquecidos a una docena |
| Constructor y plantillas por condiciones | — | PRO: reglas por plantilla, mapeo a campos personalizados | Schema Pro: reglas de destino incluir/excluir (`bsf-aiosrs-schema-location`/`-exclusion`) y mapeo de cada propiedad a un campo; Premium: reglas de ACF y propiedades personalizadas | **Tiene** plantillas con condiciones (RM8: tipos, términos, IDs) y propiedades JSON con variables; **falta** mapear una propiedad a un campo personalizado sin escribir JSON | Schema Pro: el mapeo campo a campo sin JSON es lo más fácil para un cliente |
| Validación | Sin validador | Sin validador | Enlace a la prueba de resultados enriquecidos de Google | **Tiene** validación contra el vocabulario oficial de schema.org y auditoría del front | **Nosotros** |
| FAQ y HowTo | Bloques | PRO, manual | Bloques | FAQ desde los widgets de Elements y la unificación; HowTo no | Google retiró HowTo de los resultados (2023) y limitó FAQ: no compensa |

### Negocio local y tienda

| Función | Yoast (+Premium) | SEOPress (+PRO) | Schema Pro / Premium | Nosotros | Mejor y por qué |
|---|---|---|---|---|---|
| Negocio local | Add-on Local aparte (no está en el ZIP) | PRO: un negocio con horario y Place ID de Google, widget y bloque | LocalBusiness y subtipos | **Tiene** un negocio: tipo, dirección, coordenadas, lada por país, horario por día con horario partido (`class-local-business.php`) | Nosotros en horario; SEOPress por el bloque visible |
| Varias sucursales | Add-on Local | No verificado en el ZIP | Un schema por regla | **Falta**: el «catálogo de ubicaciones» es para orientar contenidos (País → Estado → Ciudad → Zona), no publica una sucursal | Rank Math PRO (estudiado en RM16) y el add-on de Yoast. Es lo que más piden los negocios con varias sucursales en México |
| Mapa | Add-on | Place ID (enlace a Google) | — | **Falta** | Un enlace o un iframe de Google Maps sin clave cubre el caso sin costo; la API JavaScript de Maps exige clave con cobro (D-0060) |
| WooCommerce: GTIN, MPN, ISBN | Add-on aparte (no está en el ZIP) | PRO: código de barras por variación (`seopress_barcode`) | Propiedades del tipo Product | **Tiene** (RM8/RM12): GTIN nativo, MPN e ISBN por producto y variación, estado del artículo | **Nosotros** |
| Marca | Add-on | PRO, campo | Propiedad | **Tiene**: taxonomía `product_brand` de WooCommerce o marca fija | Nosotros |
| Disponibilidad, precio, reseñas | Lo publica WooCommerce | PRO | Propiedades | **Tiene**: se fusiona con el marcado de WooCommerce sin duplicar | Nosotros |

### Gestión

| Función | Yoast (+Premium) | SEOPress (+PRO) | Schema Pro / Premium | Nosotros | Mejor y por qué |
|---|---|---|---|---|---|
| Search Console y Analytics dentro de WordPress | Sólo a través de Site Kit de Google | PRO: Search Console (`webmasters.readonly`), GA4, Matomo, PageSpeed, inspección de URL | — | **Falta** (sólo lee los IDs de Site Kit para el rastreo) | SEOPress PRO. Usa OAuth de Google con un proyecto propio del sitio: las API son gratuitas con cuota, pero hay que confirmarlo con el dueño antes (D-0060) |
| Títulos y descripciones masivos | Editor masivo en tabla; Premium con IA | PRO: CSV de ida y vuelta; IA masiva | — | **Tiene** (RM14): edición rápida y masiva en los listados, filtro SEO y CSV | Empate; Yoast por el editor en tabla |
| Importadores desde otros plugins | AIOSEO, Rank Math, SEOPressor, SmartCrawl, Squirrly, The SEO Framework, WP Meta SEO… | Yoast, Rank Math, AIOSEO, SEO Framework, Slim SEO, Squirrly, Premium SEO Pack, WP Meta SEO, SEO Ultimate, SmartCrawl, SiteSEO, SureRank | Schema Premium quita el JSON-LD de Yoast si se le pide | **A medias**: Rank Math completo (RM1); Yoast sólo seis metas por contenido; SEOPress, Schema Pro y Schema Premium nada (ver sección 4) | SEOPress: el que más orígenes cubre |
| Roles y permisos | Rol propio `wpseo_manager` y capacidades `wpseo_*` | Páginas por rol | Schema Premium: `manage_schema_options` | **A medias**: `manage_options` para ajustes y `edit_post` por contenido | Yoast: un rol «gestor SEO» que no es administrador |
| IA | Generar títulos y descripciones con su servicio (`ai.yoa.st`, cuota «sparks») | PRO: OpenAI, Anthropic, Gemini, Mistral, DeepSeek con clave del cliente o su proxy `api.seopress.org` | — | **Tiene**: SEO usa los proveedores del cliente (OpenAI, DeepSeek, xAI) y lo grande vive en IA Tools | Ninguno gratis: todos cobran por uso. Lo nuestro ya respeta la clave del cliente y el registro de uso de IA Tools |
| Multisitio | Opciones de red (`wpseo_ms`) | PRO: página de red | — | **Tiene** paridad sitio/red en cada ajuste, importación por sitio con botón de red | **Nosotros** |
| Alertas por correo | — | PRO: 404, sitemap, auditoría | — | **Falta** | SEOPress PRO |
| Marca blanca | — | PRO | — | No aplica: el plugin ya es nuestro | — |

## 2. Lo que nos falta, por valor para clientes en México

El orden pesa cuántos sitios de clientes lo usan hoy y cuánto pierden sin ello. Esfuerzo: S (≤1 día), M (2–3 días),
L (una semana o más).

| # | Qué falta | Por qué vale | Esfuerzo |
|---|---|---|---|
| 1 | **Importador completo de Yoast SEO y Yoast Premium** | Yoast es el plugin SEO más instalado en los sitios que llegan. Hoy sólo se traen seis metas: las plantillas con `%%variables%%` llegan crudas (el título publicado muestra signos `%`), se pierden Open Graph, nofollow, categoría principal, migas, términos, plantillas globales, verificación, perfiles sociales y **las redirecciones de Premium** (URLs rotas). Por eso Migración deja Yoast activo | M |
| 2 | **Importador de SEOPress (y PRO)** | Segundo en frecuencia; Migración lo deja activo y DIGITALÍSIMO SEO queda mudo mientras tanto | M |
| 3 | **Migración retira Yoast, Yoast Premium y SEOPress** con los importadores completos | Cierra «Migrar hace todo» para SEO (`yoast_gaps()` y las filas sin reemplazo de `class-replacements.php`) | S (en Migración) |
| 4 | **Legibilidad en español**: oraciones largas, palabras de transición, voz pasiva perifrástica, comienzos repetidos, índice Fernández-Huerta | La mayoría de nuestros clientes escribe en español y hoy sólo avisamos de párrafos largos | M |
| 5 | **Formas de palabra y keywords adicionales**: plurales y género, y cada keyword secundaria analizada | «Plomero en Monterrey» debe encontrar «plomeros»; las secundarias ya se guardan y no se usan | S–M |
| 6 | **Varias sucursales**: cada una con dirección, horario, teléfono y mapa sin clave, en su página y en el schema | Negocios con varias sucursales (clínicas, refaccionarias, franquicias) | L |
| 7 | **IndexNow sin IA Tools** | Es gratis y hoy sólo funciona si IA Tools está instalado | S |
| 8 | **Exportar redirecciones a `.htaccess`** (LiteSpeed y OpenLiteSpeed, también Apache) | Para sitios grandes o al cambiar de dominio; Yoast Premium lo tiene. Nuestros servidores usan OpenLiteSpeed 1.8.5 (decisión del 2026-12-01: sin otros formatos). Pendiente: ver «Exportar a .htaccess: pendiente» | M |
| 9 | **Importador de Schema Pro y Schema Premium** a plantillas con condiciones (`seo_schema_templates`) | Sitios que usaban esos plugins pierden su schema al retirarlos | M |
| 10 | **Search Console dentro de WordPress** (consultas, posiciones, inspección de URL) | Lo que más pide un dueño para ver resultados; requiere OAuth y un proyecto de Google del sitio (confirmar con el dueño, D-0060) | L |

Después: alertas por correo (404 que se disparan, sitemap con errores) S–M; rol «Gestor SEO» con capacidades propias M;
mapeo de propiedades de schema a campos personalizados sin JSON M; aviso de pilar sin actualizar S; vista previa
social en el editor S.

## 3. Licencias, servicios de terceros y lo que no se usa

Las ocho copias declaran GPL (v2 o posterior, o v3 o posterior), también las de pago: Yoast Premium y SEOPress PRO
(GPL v3+), Rank Math PRO (GPL-3.0+), Schema Pro (GPL) y Schema Premium (GPL v2+). Las carpetas `vendor/` traen
bibliotecas de terceros con su propia licencia; se revisan una por una si alguna vez se copia algo de ahí.

Reglas para tomar algo de ellas (las mismas que RM y la regla del dueño del 2026-11-30):

- Se porta la **lógica**, no los archivos, con nuestras clases y nombres. Si un fragmento se adapta casi literal, se
  conserva su aviso de copyright dentro del archivo y se anota en `docs/third-party-licenses.md`.
- **Ningún rastro visible** para el cliente: ni nombres, ni enlaces, ni marcas, ni cabeceras (`X-Redirect-By`). El
  nombre del otro plugin sólo aparece donde el administrador lo necesita: «Importar desde Yoast SEO» y los avisos de
  convivencia.
- Lo que llama a servicios de pago o de terceros **no se usa sin confirmación del dueño (D-0060)**:

| Servicio | Quién lo usa | Costo | Decisión |
|---|---|---|---|
| IA de Yoast (`ai.yoa.st`), morfología de `my.yoast.com` | Yoast y Premium | Cuota de su suscripción | No se usa |
| SEMrush, Wincher, Algolia | Yoast y Premium | Cuentas de pago | No se usa |
| Proxy de IA `api.seopress.org`; OpenAI, Anthropic, Gemini, Mistral, DeepSeek | SEOPress PRO | Pago por uso | No se usa; nuestra IA sigue en IA Tools con la clave del cliente |
| «Insights» (enlaces entrantes, posiciones) | SEOPress | Servicio de pago | No se usa |
| Search Console, GA4, PageSpeed, Indexing API de Google | SEOPress PRO | API gratuitas con cuota y proyecto de Google | Fase 5, sólo con confirmación |
| Google Maps (API JavaScript, Places) | SEOPress PRO | Clave con cobro | No; sólo enlace o iframe sin clave |
| Métricas del fabricante (`metrics.brainstormforce.com`) y licencias | Schema Pro | — | No se usa |
| IndexNow (`api.indexnow.org`) | Yoast, SEOPress, nosotros | Gratis | Ya en uso (con IA Tools); fase 2 sin él |

## 4. Importadores: que nada se pierda al pasar a DIGITALÍSIMO SEO

| Origen | Hoy | Falta |
|---|---|---|
| **Rank Math** (y PRO) | Completo (RM1): contenidos, términos, ajustes, redirecciones con categorías y fechas, bases de URL, GTIN | Propiedades de cada `rank_math_schema_*` (pendiente de RM8) |
| **Yoast SEO** | `Digitalisimo_Integrations_SEO::import_legacy()`: título, descripción, keyword principal, canonical, noindex y pilar; los títulos se copian **sin traducir** `%%title%% %%sep%% %%sitename%%` | **Fase 1**: todo lo de la tabla siguiente |
| **Yoast SEO Premium** | Completo desde la fase 1; desde la fase 2b «Migrar» lo importa con el importador completo y lo retira con Yoast | — |
| **SEOPress** (y PRO) | Completo desde la fase 2; desde la fase 2b «Migrar» lo importa y lo retira | **Fase 2**: `_seopress_titles_*`, `_seopress_robots_*` (`'yes'` = activado: noindex, nofollow, noimageindex, nosnippet), `_seopress_social_*`, `_seopress_analysis_target_kw`, categoría principal, migas, términos con las mismas metas, `seopress_titles_option_name` (plantillas por tipo y taxonomía, con sus `%%variables%%`), `seopress_social_option_name` (organización y perfiles), verificación, y redirecciones del contenido `seopress_404` con `_seopress_redirections_*` |
| **Schema Pro** | Nada | **Fase 4**: cada `aiosrs-schema` con su tipo (`bsf-aiosrs-schema-type`) y reglas (`bsf-aiosrs-schema-location`/`-exclusion`) a una plantilla con condiciones; lo no traducible, al informe |
| **Schema Premium** | Nada | **Fase 4**: cada contenido `schema` (`_schema_type`, reglas `schema_locations`) a plantilla; propiedades `schema_properties_*` sólo si su valor es fijo |

Correspondencias de Yoast que implementa la fase 1 (destino `digitalisimo_seo_*` salvo indicación):

| Yoast | DIGITALÍSIMO SEO |
|---|---|
| `_yoast_wpseo_title`, `_yoast_wpseo_metadesc` | `title`, `description`, con las variables traducidas (`%%title%%` → `%title%`, `%%term_title%%` → `%term%`, `%%searchphrase%%` → `%search_query%`, `%%cf_x%%` → `%customfield(x)%`…); las que no tienen equivalente se quitan con su separador y van al informe |
| `_yoast_wpseo_focuskw` + `_yoast_wpseo_focuskeywords` (JSON) | `keywords` (principal primero, hasta el máximo del sitio) |
| `_yoast_wpseo_canonical`, `_yoast_wpseo_bctitle` | `canonical`, `breadcrumb_title` |
| `_yoast_wpseo_meta-robots-noindex` = 1, `-nofollow` = 1, `-adv` (noimageindex, noarchive, nosnippet) | `noindex`, `nofollow`, `noimageindex`, `noarchive`, `nosnippet` |
| `_yoast_wpseo_is_cornerstone` | `pillar` |
| `_yoast_wpseo_opengraph-*` (o `twitter-*` si no hay de Facebook) | `social_title`, `social_description`, `social_image` |
| `_yoast_wpseo_primary_<taxonomía>` | `primary_<taxonomía>` |
| `_yoast_wpseo_schema_page_type` FAQPage, `_schema_article_type` de la familia Article | `schema_type` |
| `_yoast_wpseo_redirect` (Premium) | Redirección 301 desde la URL del contenido |
| `wpseo_taxonomy_meta[tax][id]`: `wpseo_title`, `wpseo_desc`, `wpseo_noindex` = noindex, `wpseo_bctitle` | Metas del término `title`, `description`, `noindex`, `breadcrumb_title` |
| `wpseo_titles`: `separator`, `website_name`, `company_or_person`, `company_name`, `company_logo`, `org-email`, `title-*`/`metadesc-*` (portada, entradas, páginas, autor, categorías, cada tipo, sus archivos y cada taxonomía), `noindex-author-wpseo`, `noindex-archive-wpseo`, `disable-author`, `disable-date`, `disable-attachment`, `stripcategorybase`, `breadcrumbs-*` | Identidad, plantillas (`seo_title_*`, `seo_type_templates`, `seo_tax_templates`), robots de archivos, bases de URL y migas |
| `wpseo`: `googleverify`, `msverify`, `yandexverify`, `baiduverify`; `wpseo_social`: `pinterestverify`, `og_default_image`, `twitter_site`, `twitter_card_type`, `facebook_site`, `*_url`, `other_social_urls` | Verificación, imagen social, X y perfiles oficiales |
| `wpseo-premium-redirects-base` (`origin`, `url`, `type`, `format`) | Tabla de redirecciones (regex con `^/` se adapta a nuestras rutas sin barra inicial) |

Lo que no se importa queda en el informe: sinónimos de Premium (aún no hay análisis de sinónimos), noindex por tipo de
contenido (no hay ese ajuste), canonical y social de términos, verificación de Ahrefs, la clave IndexNow, separadores
sin equivalente y los complementos Local, News, Video y WooCommerce de Yoast si hay rastro de ellos.

## 5. Plan por fases

Cada fase sube sólo DIGITALÍSIMO SEO (salvo la 2b, Migración), lleva sus pruebas en `validate.yml` y `release.yml`, su
fila del roadmap, y se escribe primero la prueba que falla.

| Fase | Contenido | Pruebas que fallan antes |
|---|---|---|
| **1** · ahora | Importador completo de Yoast y Yoast Premium: pantalla «Importar desde Yoast SEO» en SEO → Importar, botón de red, cola por lotes con cerrojo e informe; y el importador sin pantalla que usa Migración trae ya todas las metas de cada contenido con las variables traducidas | `tests/seo-yoast-import.php` (correspondencias, plantillas, redirecciones, nunca pisar lo editado, fases por lotes); `tests/seo-legacy-import.php` con un título `%%title%% %%sep%% %%sitename%%` que hoy queda crudo y un Open Graph que hoy no se importa |
| **2** | Importador de SEOPress (+PRO); IndexNow sin IA Tools; exportar redirecciones a `.htaccess` | `tests/seo-seopress-import.php`; prueba de que el envío se encola sin `Digitalisimo_AI`; prueba de las reglas exportadas |
| **2b** (Migración) | Migración usa los importadores completos y retira Yoast, Yoast Premium y SEOPress; `yoast_gaps()` sólo conserva lo que de verdad no tiene destino | `tests/migration-full.php` con un sitio Yoast Premium con redirecciones; revisión crítica (borra plugins) |
| **3** | Análisis en español: legibilidad, formas de palabra y keywords adicionales | `tests/seo-content-analysis.php` con textos en español de referencia |
| **4** | Varias sucursales (página, shortcode, schema por sucursal, mapa sin clave) e importadores de Schema Pro y Schema Premium | Pruebas de schema por sucursal contra el vocabulario y de plantillas importadas |
| **5** | Search Console en WordPress, alertas por correo, rol «Gestor SEO» | Sólo tras la confirmación del dueño para Google (D-0060) |

## Estado

| Fase | Estado |
|---|---|
| 1 | Implementada en la rama `seo/lo-mejor` (fila del roadmap con `1.0.270`): `Digitalisimo_Integrations_Yoast_Import` en SEO → Importar y en la pestaña Importar de la red; `import_legacy()` pasa cada contenido de Yoast por el mismo mapeo, así que «Migrar» ya trae todas las metas de cada contenido. Migración todavía deja Yoast activo cuando hay términos, verificación, base de categorías o Premium (`yoast_gaps()`): retirarlo es la fase 2b, porque borra plugins y necesita su revisión crítica |
| 2 | Implementada en la rama `seo/fase-2` (fila del roadmap con `1.0.272`): `Digitalisimo_Integrations_SEOPress_Import` en SEO → Importar y en la pestaña Importar de la red, con las mismas reglas que el de Yoast (cola por lotes con cerrojo, huella por contenido y término, nunca pisa lo editado, robots sólo cuenta como decisión si vale 1, datos viejos con SEOPress desactivado, informe); sus redirecciones (`seopress_404`) y las propias de cada contenido y término entran activas sólo si SEOPress las servía y van a este sitio, y las dudosas o hacia otro dominio entran inactivas con nota. IndexNow pasa a `Digitalisimo_Integrations_IndexNow`, que funciona sin IA Tools (pantalla en SEO → Indexación → IndexNow). La exportación de redirecciones a `.htaccess` salió de esta versión (revisión 2; ver «Exportar a .htaccess: pendiente»). `import_legacy()` («Migrar») todavía no trae SEOPress: es parte de la fase 2b |
| 2b | Implementada en la rama `seo/fase-2b` (fila del roadmap con Migración `1.0.46` y SEO `1.0.274`): «Migrar» usa los importadores completos de Yoast (con Premium) y de SEOPress (con PRO) y los retira como a Rank Math, con dos barreras más. Antes de importar, `Replacements::yoast_gaps()` y `seopress_gaps()` sólo conservan lo que de verdad no tiene destino y está en uso donde el plugin está activo (noindex de un tipo, un archivo o una taxonomía con algo publicado; todo el sitio en SEOPress; canonical de términos; robots.txt de PRO; sus bloques dinámicos que no son las migas, o sus funciones en un tema hijo; un complemento suyo activo); sus shortcodes y bloques de migas los pinta DIGITALÍSIMO SEO con las suyas. Las redirecciones de Premium con Premium desactivado entran inactivas (nadie las servía). La revisión crítica 1 añadió: reconocimiento por carpeta, `<head>` y una redirección comprobados tras retirar (si cambia, se reactiva), GA4 de SEOPress a la medición propia, residuos desactivados sin importar, importaciones parciales y sitios archivados sin borrar, y robots, schemas y negocio local que retienen. La revisión crítica 2: analítica de SEOPress sólo en el caso simple, un solo SEO vigente por sitio en las redes, reactivación con ganchos y nueva comparación, índice de redirecciones siempre rehecho, intención guardada antes de desactivar, huellas del `<head>` frescas (formato 3) y caché detectada. La verificación de 1bb15c4d: sólo se borra un plugin SEO activo al empezar la pasada y comparado con eco en ella (uno desactivado al empezar se puede importar, pero queda instalado), intención que se junta y se suelta por fila, y redirección de muestra sin respuesta como no comprobada; en una red, tampoco se borra con datos suyos en un sitio donde estaba desactivado ni con más de 100 sitios. La revisión crítica 3: reactivación también con páginas rotas, intención de reactivar en su propia opción (siguiente clic y aviso; la revisión 4 quitó el cron) y prueba positiva de frescura por cabecera. Después de importar, el `retire_gaps()` de cada importador compara con los valores efectivos (sitio → red → defecto) la verificación de buscadores, las bases de categorías y cada redirección que el plugin servía contra las reglas activas: con algo distinto, el plugin se queda activo y va a «Necesita tu atención». Una importación que falla a la mitad no retira nada; repetir no duplica; `SEOPRESS_UNINSTALL` lo deja desactivado sin borrar. Revisión crítica pendiente (borra plugins) |
| 3 | Implementada en la rama `seo/fase-3` (fila del roadmap «fase 3 de lo mejor de cada plugin SEO»): `Digitalisimo_Integrations_Readability` (legibilidad en español con reglas y listas propias; índice Szigriszt-Pazos con la escala INFLESZ, elegido frente a Fernández-Huerta porque su fórmula no es ambigua y la escala está validada con lectores en español; silabeo propio con diptongos, hiatos y tildes), formas de palabra en `Keyword_Match` (sólo con texto en español: en inglés el resultado no cambia), análisis de cada keyword secundaria, canibalización también por formas y por el texto casi igual del análisis del sitio, y la puntuación de legibilidad guardada al publicar. Se ve en el cuadro «Análisis SEO» del editor y en `digitalisimo-seo/analyze-post` (`readability`, `secondary`, `language`). En la misma rama: canonical, título y descripción de la tienda y de los archivos (barra final y paginado del sitio) y columnas SEO en los listados. Prueba: `tests/seo-content-analysis.php` |
| 4–5 | Pendientes |

## Exportar a .htaccess: pendiente

Salió de la fase 2 por decisión del 2026-12-01 (revisión 2 de la rama `seo/fase-2`): sin pantalla, botón ni texto. El
código puro (`Digitalisimo_Integrations_Redirections::server_rules()`, `server_line()` y `server_skip_labels()`) se
quedó sin nada que lo llame y su prueba vive fuera de la CI, en `tests/pendientes/seo-redirect-export.php`. Se retoma
cuando se pueda probar en un OpenLiteSpeed real de staging (producción sirve OpenLiteSpeed 1.8.5; Apache está instalado
pero apagado).

Ya resuelto en la revisión 1: sólo destinos fijos (una captura podía llevar CR LF a `Location`), exclusiones del
escritorio, `wp-login.php`, la REST, XML-RPC y la ruta privada, cadenas y bucles contra todas las reglas activas, regex
sólo sin barra final y sólo `RewriteEngine`, `RewriteCond` y `RewriteRule` con `R=301/302`, `L`, `NE` y `NC`.

Falta (revisión 2):

| Gravedad | Hallazgo | Arreglo propuesto |
|---|---|---|
| Alto | Una regla que casa con `index.php` redirige todo el sitio en la segunda pasada de mod_rewrite, tras `RewriteRule . /index.php` de WordPress (por ejemplo «termina en .php» → /); las condiciones de REST y acceso no protegen en esa pasada | Dejar en WordPress cualquier patrón que case con `index.php` |
| Alto | Las reglas alcanzan archivos reales: subidas, `wp-comments-post.php`, `wp-cron.php`, `.well-known/acme-challenge` | `RewriteCond %{REQUEST_FILENAME} !-f` y `!-d` antes de cada regla |
| Alto (red) | Sin `HTTP_HOST` ni prefijo de carpeta, las reglas de un subsitio afectan a todos los sitios de la red | Condición de host y carpeta por sitio, o no ofrecerla en redes |
| Medio | Una regla exportada tapa a otra que se queda en WordPress y allí gana (410 exacta frente a «empieza por», regex reciente frente a prefijo antiguo, exacta programada) | Exportar sólo si ninguna regla que se queda en WordPress puede ganarle a la misma petición |
| Medio | No se probó en OpenLiteSpeed real (escape `\%` en el destino) | Prueba en staging con OpenLiteSpeed 1.8.5 |
| Bajo | Costo cuadrático de la detección de cadenas (2000 reglas: 3,8 s); destino relativo frente a `home_url()`; origen duplicado con `NC`; ruta privada no ASCII; «(1 reglas)» | — |

