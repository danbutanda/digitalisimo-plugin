# DIGITALÍSIMO Seguridad

Noveno plugin (`digitalisimo-security/`, archivo principal `digitalisimo-security.php`, versión inicial 1.0.0). Decisión
del dueño del 2026-12-03, a raíz del spam de comentarios en cuatro sitios de clientes: un plugin propio de seguridad,
**ligero y enfocado** («no metas todo Wordfence, solo lo importante»), que **proteja igual, pero simplificado en
funciones**: cubrir las mismas amenazas importantes que los plugins de seguridad de mercado, con pocas pantallas, buenos
valores de fábrica encendidos al instalar, un botón «Aplicar recomendado» y lenguaje llano en lugar de decenas de
ajustes. Código propio (GPL v3, con `COPYING`, `NOTICES.md` y `DIGITALISIMO_CHANGES.md` como Tienda), sin rastro visible
de terceros y sin servicios externos de pago (D-0060).

## Principio: proteger al máximo sin chocar con el SEO

Regla del dueño para todo el plugin (2026-12-03): «proteger al máximo los sitios, pero sin chocar con el SEO».

- Nunca se bloquea ni se frena a los buscadores y rastreadores de IA legítimos (Googlebot, Bingbot, Applebot,
  DuckDuckBot, YandexBot, GPTBot y OAI-SearchBot, ClaudeBot, PerplexityBot…), **verificados por DNS inverso y directo**,
  no sólo por su agente (un falso Googlebot sí se bloquea). Los límites por IP y el cortafuegos no se aplican a los
  verificados.
- Nunca se bloquean `sitemap.xml`, `robots.txt`, `llms.txt`, el archivo de clave de IndexNow, los feeds, ni la REST y el
  oEmbed que usan el SEO y el MCP.
- Un bloqueo responde 403 o 429 con `Retry-After`; nunca 404 ni una redirección para una página real. Nada de pantallas
  intermedias, capchas ni JavaScript obligatorio en páginas públicas (sólo dentro del formulario de comentarios o de
  acceso).
- Las cabeceras de seguridad no rompen el dibujo de la página (CSP en modo informe, o sin bloquear recursos propios), y
  nada cambia canonical, robots ni noindex.
- Cada fase incluye una prueba de «no rompe SEO»: un Googlebot verificado entra con 200 a la portada, una entrada, el
  sitemap y robots.txt aunque el sitio esté en modo protegido.

## Fases

| Fase | Amenaza | Cómo se cubre, en simple | Estado |
| --- | --- | --- | --- |
| 0 | — | Plugin, actualizador compartido, diseño compartido, avisos con la X, candado «mismo sitio», registro de módulos con la pantalla Digitalisimo → Seguridad (sitio y red), catálogos, empaquetado y CI. | Hecha (rama `tools/comentarios-antispam`, sin publicar) |
| 1 | Spam de comentarios | Módulo «Comentarios», encendido de fábrica (detalle abajo). | Hecha (misma rama) |
| 2 | Acceso | Límite de intentos con bloqueo temporal de IP (y lista blanca), verificación en dos pasos para administradores, mudar «Ocultar acceso» desde Tools (sin romper la ruta de los sitios que ya la usan), sin enumeración de usuarios (`?author=`, REST de usuarios sin sesión) y XML-RPC apagado salvo lo que se use. | Pendiente |
| 3 | Endurecimiento básico | Cabeceras de seguridad (sin romper el dibujo, CSP en informe), sin editor de archivos, sin PHP en las subidas (`.htaccess` y la regla equivalente de OpenLiteSpeed), aviso de contraseñas débiles de administradores. Todo con «Aplicar recomendado». | Pendiente |
| 4 | Integridad | WordPress, plugins y temas comparados con sus sumas oficiales (los de DIGITALÍSIMO con su Release), con aviso. | Pendiente |
| 5 | Ataques comunes | Reglas propias y simples de cortafuegos en PHP (inyección SQL, XSS e inclusión de archivos en parámetros; agentes maliciosos conocidos), sin servicio externo, sin aplicarlas a los buscadores verificados ni a las rutas del SEO. | Pendiente |
| 6 | Auditoría y alertas | Inicios de sesión, cambios de plugins y de usuarios, con correo al administrador y freno para no repetir. | Pendiente |

Fuera de alcance (decisión del dueño): escáner de malware completo, tráfico en vivo, bloqueo por país y cualquier
servicio en la nube.

## Fase 1 · Comentarios

Contexto real (producción, 2026-12-03): comentarios abiertos con la moderación apagada en cuatro sitios. Uno con 579 mil
comentarios auto-aprobados (artículos de 56 a 65 MB, unos 950 GB al mes de transferencia), otro con 152 mil en una sola
entrada (más de 90 s por página), otros con 1,415 de casinos publicados y 2,426 pendientes. El patrón: 99 % con enlaces,
la mitad en cirílico, autor y correo distintos en cada uno, decenas por hora y enviados directo a `wp-comments-post.php`.

**Prevención** (`Guard`, encendida de fábrica al instalar o actualizar):

- Campo trampa oculto y ficha de tiempo firmada (HMAC con la sal del sitio, la entrada y el momento). Sin ficha (envío
  directo) o con ficha falsa: rechazo 403. En menos de 3 s: spam. Ficha vieja (página en caché y sin JavaScript): espera
  moderación. Con la página en caché, el navegador pide una ficha nueva por `GET /wp-json/digitalisimo-security/v1/comment-token`
  (sin caché) al tocar el formulario. Durante las primeras 48 horas tras activarla, lo que llega sin ficha espera
  moderación en lugar de rechazarse (páginas guardadas antes). Al activarse vacía la caché de página conocida para que
  el formulario traiga la ficha.
- Límite por conexión (10 por hora de fábrica; 429 con `Retry-After`), con la IP real: `X-Forwarded-For` y similares sólo
  se creen si la petición viene de la red local o del rango publicado de una CDN conocida (el comentario guarda esa IP).
- Reglas de contenido: más de 1 enlace, alfabetos que el sitio no usa (automático por su idioma y los de su plugin de
  idiomas; un nombre suelto en otro alfabeto sí pasa), palabras típicas (editable) y la web del autor (el campo «Web»
  sale del formulario).
- Pingbacks y trackbacks apagados (también `pingback.ping` de XML-RPC, la cabecera `X-Pingback` y los avisos salientes).
- Lo que no pasa va a spam (o se rechaza, según el ajuste), nunca a publicado; nunca sube el estado de un comentario.
  Administradores y editores no pasan por filtros; un usuario con sesión nunca se rechaza (si su texto no pasa, espera
  moderación). Se aplica a reseñas de WooCommerce; nunca a notas de pedidos ni a otros tipos internos (lista blanca:
  `''`, `comment`, `review`, `pingback`, `trackback`).

**Ajustes recomendados**: moderación encendida, comentarios y avisos de enlaces cerrados en entradas nuevas, cerrar en
entradas de más de 30 días (los productos no se tocan) y comentarios por páginas de 50. «Aplicar recomendado» guarda lo
anterior y «Volver a como estaba» lo devuelve. «Cerrar comentarios en todo el sitio»: entradas, páginas y adjuntos (los
productos sólo si se marca), por partes y reversible desde la lista de respaldos.

**Detección y aviso** (`Stats`): cada hora en segundo plano y con «Actualizar ahora», con consultas acotadas. Aviso con
la X en el Escritorio, Comentarios, Plugins y las pantallas Digitalisimo, correo al administrador (uno por tipo cada 24
horas) y «Salud del sitio» (crítico con la moderación apagada y comentarios abiertos).

**Limpieza** (`Cleaner`): «Spam y papelera», «Spam, papelera y pendientes», «Los que no pasan las reglas» (no los de
usuarios registrados) o «Todos los comentarios normales» (escribiendo `BORRAR TODOS`; nunca reseñas ni comentarios de
productos). Primero el respaldo completo (comentarios y metas, JSON por líneas comprimido, en una carpeta al azar de
uploads con `.htaccess`, `web.config` e `index.php`, descargable sólo desde el escritorio), después el borrado por partes
de lo que está en el respaldo. Recalcula `comment_count` (y las calificaciones de WooCommerce por su gancho), limpia la
caché de objetos con la API de WordPress (sirve con Redis) y la de página conocida. «Deshacer» restaura con los mismos
IDs (o uno nuevo si el ID se ocupó, con sus respuestas). Los respaldos se borran solos a los 30 días.

**MCP y WP-CLI**: `digitalisimo-security/comments-report` (lee, `moderate_comments`) y
`digitalisimo-security/comments-manage` (escribe, `manage_options`, anotada en la bitácora del MCP de Elements; `dry_run`
y `status` no se anotan), en el servidor MCP del sitio por `elementor/mcp/server/tools` como la salud de plugins de
Tools. `wp digitalisimo comentarios estado | limpiar [--filtro=spam|spam-y-pendientes|reglas|todos] [--dry-run] [--yes] |
deshacer [<respaldo>]`.

**SEO**: no cambia nada de las páginas públicas; los comentarios y las reseñas siguen siendo HTML visible con su schema.
Paginar comentarios crea direcciones `/comment-page-N/`; hoy WordPress les pone canonical a sí mismas y DIGITALÍSIMO SEO
no las trata. Seguridad no lo pisa: queda como pendiente de SEO (canonical a la entrada o `noindex` en esas páginas).

**Pruebas**: `tests/security-comments.php` (protección), `tests/security-comments-cleanup.php` (limpieza sobre SQLite
real), `tests/security-static.mjs` (sin rastro de terceros) y `tests/playground/security-comments-load.sh` (600 mil
comentarios en Playground, robots, lectora real y Googlebot).

## Pendiente

- Publicar la fase 0 y 1 (`@NEXT_SECURITY@`); `Digitalisimo_Update_Source` (actualizaciones privadas) entra cuando su
  rama llegue a `main`.
- plugin.digitalisimo.net: `/security` ya funciona en cuanto el índice lo traiga; el alias `/seguridad` necesita una
  línea en el servicio (sin tocar el servicio en vivo desde aquí).
- SEO: canonical o `noindex` de `/comment-page-N/`.
- Fases 2 a 6.
