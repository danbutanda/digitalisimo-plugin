# Actualizaciones privadas: los plugins sólo para el hosting de DIGITALÍSIMO

Encargo del dueño del 2026-12-01 (D-0038 punto 4; en el cerebro, `decisiones/0038-se-vende-el-hosting-no-los-plugins.md`): «todos los plugins privados, solo los usamos nosotros en nuestro
servidor, no lo daremos a clientes fuera de nuestro servidor». Los ocho plugins (SEO, IA Tools, Hosting, Backups, Tools,
Elements, Migración y Tienda) y el tema dejan de ser públicos.

El orden es obligatorio, porque si el repositorio se cierra antes, los sitios del hosting dejan de actualizarse:

1. **Servidor de actualizaciones propio** que sólo atiende a los WordPress del hosting (este documento: diseño y guía de
   despliegue para la conversación SERVIDOR).
2. **Comprobar** que los sitios del hosting se actualizan desde ahí (plan abajo).
3. **El dueño pasa `danbutanda/digitalisimo-plugin` a privado** (qué avisarle y cuándo, abajo).
4. **Cerrar la descarga pública**: `plugin.digitalisimo.net`, el enlace del instalador de Elements a la última Release y
   los catálogos visibles fuera del hosting. Queda preparado con interruptores, sin activar.

## Diseño

### Qué cambia en los plugins (casi nada)

Los actualizadores, los catálogos «Plugins · Digitalisimo», «Instalar todos», «Migrar a DIGITALÍSIMO», el actualizador del
tema y el instalador de Elements siguen pidiendo **las mismas direcciones de siempre**: el índice
`github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json`, los ZIP
`…/releases/download/<etiqueta>/<archivo>` y, de respaldo, `api.github.com/repos/danbutanda/digitalisimo-plugin/releases`.
Sus listas blancas (sólo ZIP del plugin nombrado y de este repositorio) no cambian.

Lo nuevo es `Digitalisimo_Update_Source`, una clase pequeña con copia idéntica en los ocho plugins y en el
instalador de Elements (`includes/class-digitalisimo-update-source.php`; en Elements, `digitalisimo-update-source.php`).
Gana la primera copia que carga y su API sólo crece. Engancha `pre_http_request` y **desvía esas direcciones, y sólo
esas, al servidor propio** con la clave del sitio. Así no hubo que tocar los 17 lectores de Releases repartidos en los
plugins y el tema, y cualquier lector nuevo queda cubierto. `tests/update-source.php` recorre el código y falla si
aparece una dirección del repositorio que el desvío no cubre.

- **Servidor**: `https://actualizaciones.digitalisimo.net` (constante `SERVER`). Un sitio de pruebas puede usar otro con
  `define( 'DIGITALISIMO_UPDATES_URL', 'https://…' )` en `wp-config.php` (sólo https, o un bucle local).
- **Cabeceras**: `Authorization: Bearer <clave>`, `X-Digitalisimo-Site: <dominio>` y `X-Digitalisimo-Source: <versión>`.
- **Sólo respuestas firmadas**: se acepta lo que trae `X-Digitalisimo-Update-Server: 1`. Si ese nombre aún no existe en
  DNS, un comodín lo lleva al Webuzo y éste responde una página: sin la firma no se toma por un índice ni por un ZIP.
- **Descargas en flujo**: el ZIP se escribe en el mismo archivo temporal que pidió WordPress, con el mismo tiempo y sin
  relajar `reject_unsafe_urls`.

### Cómo recibe cada sitio su clave (automático, nadie edita nada)

1. El sitio genera un token de 48 caracteres, lo guarda cinco minutos (transitorio de red) y hace
   `POST /v1/register {domain, token}`. El dominio es el de `home_url()` (en una red, el de la red).
2. El servidor comprueba que la petición viene de una IP permitida y que el dominio es del hosting: está en la lista de
   dominios (`dominios.txt`) **o** la petición viene de un servidor del hosting con registro automático
   (`AUTO_REGISTER_IPS`, el Webuzo). Así una cuenta nueva del hosting no espera a que alguien la anote.
3. El servidor pide `https://<dominio>/?digitalisimo_update_challenge=<N>` (N aleatorio). El WordPress de ese dominio
   responde `HMAC-SHA256(N, token)` **sólo mientras su registro está pendiente** (en `plugins_loaded`, antes de que
   pinte nada otro plugin, sin caché). Quien no controla ese WordPress no puede obtener ni rotar su clave.
4. El servidor emite una clave aleatoria de 256 bits, guarda **su SHA-256** con el dominio y la devuelve. El sitio la
   guarda en la opción de red `digitalisimo_update_key`, atada a su dominio y al servidor. En un clon o un sitio migrado a
   otro dominio la clave no vale y el sitio se registra por su cuenta.

El registro corre en WP-Cron, en WP-CLI o dentro de una acción del administrador (un formulario, «Buscar
actualizaciones», «Instalar», una actualización). **Una pantalla del escritorio nunca espera al registro**: lo programa
y sigue. Un registro fallido espera 15 minutos (una hora si el servidor lo rechazó).

### Las dos fases

| | `transicion` (hoy, `PHASE` por omisión) | `privado` (tras el paso 3) |
| --- | --- | --- |
| Servidor caído, respuesta sin firma, error 5xx | Sigue a GitHub público como siempre (5 min sin reintentar el servidor) | Error que lo explica; los actualizadores conservan la última versión conocida |
| Sitio sin clave todavía | Sigue a GitHub y programa el registro | Error «se registra solo en unos minutos» |
| Servidor dice «no es del hosting» o «revocado» | Sigue a GitHub (una hora sin reintentar) | Error «sólo en el hosting» |
| Catálogos y «Instalar todos» | Como siempre | Sin clave o rechazado: «Los plugins DIGITALÍSIMO se instalan y se actualizan sólo en los sitios alojados en el hosting de DIGITALÍSIMO», sin tabla ni botones, y las acciones por URL se detienen |
| Instalador de Elements | Alternativa manual con enlace a la última Release | Alternativa manual sin enlace («pide a DIGITALÍSIMO el ZIP») |

En la transición **ningún sitio puede quedarse sin actualizaciones por culpa del servidor nuevo**: cualquier cosa
distinta de una respuesta firmada y buena cae en GitHub, igual que antes. La fase se cambia en una publicación posterior
(`const PHASE = 'privado'`), después del paso 3; `define( 'DIGITALISIMO_UPDATES_PHASE', 'privado' )` la adelanta en un
sitio de prueba.

### El servidor (`update-server/`)

Node 20 o más, **sin dependencias de npm** (D-0060: nada que cueste). Archivos: `server.mjs` (servidor), `admin.mjs`
(administración), `lib/` (IP, sitios, GitHub, reto), `Dockerfile` (opcional) y `plugin-descarga.mjs` (el servicio de
`plugin.digitalisimo.net` con interruptor, paso 4).

Capas de cada petición, en orden:

1. **IP** (`ALLOWED_IPS`): fuera de la lista, `404 Not Found` sin la firma, para todo. Ante terceros el servidor ni se
   identifica.
2. **Clave por sitio**: sin clave, clave de otro dominio, rotada o equivocada → `403` firmado con `X-Digitalisimo-Reason:
   key` (el sitio pide una nueva). Dominio revocado → `revoked`. Dominio que dejó de ser del hosting → `domain`.
3. **Revocación** (`revocados.txt`): corta un dominio en segundos, también su registro nuevo.

Rutas (todas con clave salvo registro y salud): `POST /v1/register`, `GET /v1/salud`,
`GET /v1/gh/releases/latest/download/<archivo>`, `GET /v1/gh/releases/download/<etiqueta>/<archivo>`,
`GET /v1/gh/api/releases?per_page=N` y `GET /v1/gh/api/releases/latest`. Nada más existe.

**De dónde salen los ZIP: los trae el servidor de GitHub con un token de sólo lectura** (no se los manda el workflow de
publicación). Razones: no abre una ruta de escritura en un servidor expuesto ni pone otro secreto en GitHub Actions; si
el servidor estuvo caído durante una publicación, se pone al día solo (consulta la última Release cada 5 minutos y
precarga sus archivos); y funciona igual con el repositorio público o privado. El token viaja **sólo** a la API de GitHub:
la descarga a la que GitHub redirige se pide sin él (`tests/update-server.mjs` lo comprueba). Cada archivo se guarda en
`DATA_DIR/cache/<etiqueta>/` tras comprobar su tamaño y el SHA-256 que publica GitHub, y se sirve idéntico byte a byte
(misma huella y mismo CRC por entrada que el de la Release). Se conservan las seis etiquetas más recientes.

**Claves de operador** (`operadores.txt`): para herramientas internas del hosting que no son un WordPress, como el filtro
de Softaculous que instala los plugins en cada WordPress nuevo. Sólo descargan, desde las IP permitidas, con
`X-Digitalisimo-Operator: <etiqueta>` y `Authorization: Bearer <clave>`. Se guarda el SHA-256; borrar la línea la revoca.

**Registros** (salida estándar, y `LOG_FILE` si se define): una línea JSON por petición con hora, IP, método, ruta,
estado, bytes, milisegundos, dominio y motivo de rechazo. Nunca el token de GitHub, claves, tokens del reto ni cabeceras
de autenticación. `sitios.json` guarda por dominio el SHA-256 de su clave, alta, vía (lista o IP), último acceso, IP y
versión del actualizador.

### Seguridad: lo que se revisó

- **Un tercero con un ZIP viejo o una copia**: sin una IP del hosting recibe 404; con una IP del hosting necesita la clave
  de un dominio cuyo WordPress controle. Un cliente del hosting sí puede copiar los archivos de su propia cuenta: eso no lo
  impide ningún servidor y D-0038 lo acepta («el cliente conserva su WordPress entero»).
- **Robar o rotar la clave de otro sitio**: el reto sólo lo responde el WordPress del dominio con su token pendiente, y el
  token nunca sale publicado (se publica el HMAC de un número del servidor, no el token).
- **SSRF con el reto**: el servidor resuelve el dominio, rechaza toda dirección no pública (privada, bucle local, enlace
  local, CGNAT, documentación, multidifusión) y se conecta a la misma dirección comprobada; cuerpo máximo 1 KB, tres
  redirecciones como mucho y sólo si conservan el reto.
- **IP falsificada**: `X-Forwarded-For` sólo cuenta si el socket es un proxy de `TRUSTED_PROXIES`, y no arranca si
  `ALLOWED_IPS` o `AUTO_REGISTER_IPS` se solapan con los proxies (con un proxy delante, todo parecería permitido).
  `AUTO_REGISTER_IPS` debe caber en `ALLOWED_IPS`.
- **Rutas**: etiqueta y archivo con listas blancas de caracteres y sin `..`; nada del disco fuera de la caché.
- **Abuso del registro**: 30 registros por IP cada 10 minutos (600 para los servidores del hosting, que tienen decenas de
  sitios detrás de la misma IP) y 6 por dominio.
- **Respuestas falsas al sitio**: sólo cuenta la firma y TLS de `actualizaciones.digitalisimo.net`; el ZIP pasa además
  por las listas blancas de siempre y por el instalador de WordPress.

Lo que queda fuera: el tema sólo se actualiza por el servidor si hay algún plugin DIGITALÍSIMO activo (en el hosting
siempre lo hay); un sitio detrás de autenticación básica o de un «modo bajo ataque» de Cloudflare no responde el reto y
seguirá leyendo GitHub hasta revisarlo (el informe del paso 2 lo muestra).

## Paso 1 · Guía de despliegue (para la conversación SERVIDOR)

**Dónde**: en producción, en la VM `easypanel` (199.85.208.103), como una app más. No en la oficina: desde ahí GitHub
está bloqueado (hoy sale por el túnel SOCKS de la PC), la red se corta 14–21 minutos con el Wi-Fi y la IP es dinámica con
CGNAT. Si producción no conviene, cualquier servidor con salida estable a GitHub y Node 20+ sirve.

1. **Token de GitHub de sólo lectura** (lo crea el dueño en su cuenta; es gratis). GitHub → Settings → Developer settings
   → Fine-grained tokens → Generate new token. Resource owner `danbutanda`; Repository access «Only select repositories»
   → `digitalisimo-plugin`; Repository permissions → **Contents: Read-only** (Metadata queda en sólo lectura solo); nada
   más. Vencimiento: el más largo que permita, con recordatorio para renovarlo. **No usar** el token con el que se hace
   push (tiene escritura). Se guarda en el servidor como archivo `0600` del usuario del servicio, o como secreto de la app.
2. **Código**: copiar la carpeta `update-server/` de este repositorio (rama `infra/actualizaciones-privadas`, o `main`
   cuando se fusione). No necesita `npm install`.
3. **Datos persistentes**: un volumen o carpeta para `DATA_DIR` (claves, caché de ZIP ~60 MB por Release, listas).
   Permisos `0750`, dueño el usuario del servicio. Respaldarlo junto con lo demás de la VM (si se pierde, los sitios se
   registran solos otra vez; no es grave).
4. **Variables**:

   | Variable | Valor |
   | --- | --- |
   | `GITHUB_TOKEN_FILE` (o `GITHUB_TOKEN`) | Ruta del archivo con el token del punto 1 |
   | `ALLOWED_IPS` | Las IP con las que los sitios del hosting llegan al servidor: `199.85.208.102/32,199.85.208.103/32`, más lo que se vea en la comprobación (ver punto 7). Opcional: la IP pública actual de la oficina (dinámica) para sitios de pruebas |
   | `AUTO_REGISTER_IPS` | Las del Webuzo (y la VM si aloja WordPress): `199.85.208.102/32,199.85.208.103/32`. Debe caber en `ALLOWED_IPS` |
   | `TRUSTED_PROXIES` | La red de la que llega el proxy de EasyPanel (Traefik) a la app, p. ej. `10.0.0.0/8`. Nunca una red que se solape con `ALLOWED_IPS`. Traefik no debe confiar en `X-Forwarded-For` que venga de internet (su valor por omisión) |
   | `HOST` / `PORT` | `0.0.0.0` / `8790` en un contenedor; `127.0.0.1` / `8790` detrás de un proxy en la misma máquina |
   | `DATA_DIR` | La carpeta del punto 3 (`/datos` en el contenedor) |
   | `DOMAINS_FILE` | Opcional (por omisión `DATA_DIR/dominios.txt`): un dominio por línea, `*.dominio` vale. Recomendado generarlo desde Webuzo con todos los dominios de WordPress del hosting y refrescarlo con un temporizador: es la lista que compara el informe del paso 2, y la única vía para los sitios de la oficina |
   | `REVOKED_FILE`, `OPERATORS_FILE`, `LOG_FILE` | Opcionales (por omisión en `DATA_DIR`; sin `LOG_FILE` sólo a la salida estándar) |
   | `GITHUB_REPO`, `POLL_SECONDS` | No cambiar (`danbutanda/digitalisimo-plugin`, 300) |

5. **Arranque**: con Docker, `docker build -t digitalisimo-actualizaciones update-server/` y una app de EasyPanel con esa
   imagen, el volumen en `/datos`, el puerto 8790 y las variables; o con systemd, `node /ruta/update-server/server.mjs`
   con `Restart=always`, usuario sin privilegios y las variables en un `EnvironmentFile` `0600`. El servicio no arranca si
   falta el token o `ALLOWED_IPS`, o si las listas de IP se solapan con los proxies; el motivo sale en el registro.
6. **Nombre y TLS**: `actualizaciones.digitalisimo.net` (ya está escrito en los plugins) con un registro **A** (sin AAAA,
   para que los sitios lleguen por IPv4 y su IP sea la de la lista) a 199.85.208.103, **sin el proxy de Cloudflare** (nube
   gris), y el certificado de Let's Encrypt de EasyPanel. Si se decide pasar por Cloudflare, sus rangos van en
   `TRUSTED_PROXIES` y no se pueden usar como IP permitidas. No apuntar el nombre a 127.0.0.1 ni a una IP privada en el
   `/etc/hosts` del Webuzo: WordPress rechaza descargar paquetes desde direcciones internas.
7. **Comprobación** (sin tocar ningún WordPress):
   - Desde el Webuzo: `curl -s https://actualizaciones.digitalisimo.net/v1/salud` → `{"ok":true,"release":"v…","sitios":0,"ip":"199.85.208.102"}`.
     Si responde `404`, el registro del servidor dice con qué IP llegó (`"r":"ip"`): esa IP va en `ALLOWED_IPS` (y en
     `AUTO_REGISTER_IPS` si es la del Webuzo). Puede ser la del puente de la VM si el tráfico no sale a internet.
   - Desde fuera (la oficina sin estar en la lista, o cualquier conexión): `curl -si …/v1/salud` → `404` y **sin** la
     cabecera `x-digitalisimo-update-server`.
   - Clave de operador de prueba: `node admin.mjs operador prueba` (muestra la clave una vez) y desde el Webuzo
     `curl -s -H 'X-Digitalisimo-Operator: prueba' -H 'Authorization: Bearer <clave>' https://actualizaciones.digitalisimo.net/v1/gh/releases/latest/download/digitalisimo-plugins.json | sha256sum`
     debe dar lo mismo que `curl -sL https://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json | sha256sum`.
     Igual con un ZIP (`…/releases/download/<etiqueta>/digitalisimo-tools-<versión>.zip`). Después, borrar la línea
     `prueba` de `operadores.txt`.
   - El registro del servidor muestra cada petición; ninguna línea lleva el token.
8. **Orden con la publicación de los plugins**: desplegar primero y publicar después (la publicación la hace la
   conversación de los plugins). Si se publica antes, no pasa nada: en la transición todo sigue en GitHub hasta que el
   servidor responda.

**Administración** (en el servidor, con las mismas variables): `node admin.mjs lista`, `node admin.mjs informe [días]`,
`node admin.mjs revocar <dominio>`, `node admin.mjs restaurar <dominio>`, `node admin.mjs operador <etiqueta>`.

## Paso 2 · Comprobar que el hosting se actualiza desde ahí

Cuando salga la publicación con el actualizador nuevo, cada sitio se actualiza desde GitHub como siempre, se registra
solo en la siguiente vuelta de su WP-Cron y desde entonces consulta el servidor propio.

1. **Registro** (horas): `node admin.mjs informe` debe terminar sin «Sin registrarse» ni «Registrados que no
   consultan». Un dominio que falta suele ser: un plugin DIGITALÍSIMO sin actualizar (versión anterior al actualizador
   nuevo), WP-Cron apagado sin cron del sistema, autenticación básica o Cloudflare bloqueando el reto, o un WordPress
   que ya no existe (sacarlo de `dominios.txt`).
2. **Por sitio** (WP-CLI en producción, sólo la conversación SERVIDOR):
   `wp eval 'print_r( Digitalisimo_Update_Source::status() );'` → `registered` 1, `down` vacío, `denied` vacío,
   `last_ok` reciente. No muestra la clave.
3. **Una publicación completa por el servidor**: con la siguiente Release normal, el registro del servidor debe mostrar,
   para cada dominio, `200` en el índice y `200` en `/v1/gh/releases/download/<etiqueta>/…zip` de cada plugin que se
   actualizó, y `wp plugin list` las versiones nuevas. Ésa es la prueba de que «se actualizan desde ahí».
4. **El filtro de Softaculous**: el que instala los plugins y el tema en cada WordPress nuevo hoy descarga de GitHub (o
   de `plugin.digitalisimo.net`). Antes del paso 3 debe descargar del servidor propio con una clave de operador
   (`node admin.mjs operador softaculous`) y las cabeceras de arriba. Probarlo creando un WordPress de prueba.
5. **Criterio para pasar al paso 3**: siete días con el informe limpio, una Release entregada por el servidor a todos los
   sitios y el filtro de Softaculous cambiado.

## Paso 3 · Pasar el repositorio a privado (lo hace el dueño)

**Cuándo avisarle**: sólo cuando se cumpla el criterio del paso 2. Antes no.

**Qué decirle**: que ya puede ir a GitHub → `danbutanda/digitalisimo-plugin` → Settings → General → Danger Zone → Change
repository visibility → Private, y qué deja de funcionar ese mismo día:

- **GitHub Actions deja de ser gratis sin límite.** En un repositorio público los minutos no cuentan; en uno privado,
  GitHub Free da 2,000 minutos al mes (Pro, 3,000). Entre el 21-nov y el 2-dic hubo 49 publicaciones (~27 min cada una)
  y 51 validaciones (~15 min), más los trabajos de PHP 7.4 y 8.5 en paralelo: del orden de **6,000 a 9,000 minutos al
  mes**. Pasado el cupo, GitHub detiene los workflows (o cobra el excedente si hay método de pago, a unos USD 0.006–0.008
  por minuto de Linux: ~USD 30–60 al mes con este ritmo, a confirmar en la página de facturación). **Es un cobro: el dueño
  decide (D-0060).** Alternativas sin costo: un *runner* propio en la PC de pruebas (los minutos de un runner propio no se
  cobran y la PC ya corre la misma suite con `ci-en-pc.sh`), o dejar `validate.yml` sólo con `workflow_dispatch` y la
  suite completa en la PC antes de publicar. Hay que decidirlo **antes** de pasar a privado.
- `plugin.digitalisimo.net` deja de descargar (GitHub responde 404): pasar al paso 4 ese mismo día.
- Los enlaces públicos (`README.md`, notas de cada Release y cualquier página que enlace el instalador de Elements o un ZIP)
  dejan de funcionar para quien no tenga acceso.
- Las conversaciones que leen la API de GitHub sin token (estado de Actions con curl) necesitan el token del servidor.
- Nada cambia en `release.yml`: publica y verifica con `GITHUB_TOKEN`.

## Paso 4 · Cerrar la descarga pública (preparado, sin activar)

1. **`plugin.digitalisimo.net`**: `update-server/plugin-descarga.mjs` es el mismo servicio de la oficina
   (`~/.local/share/digitalisimo-plugin-descarga/server.mjs`, puerto 8771) con el interruptor `DESCARGA_PUBLICA`:
   `abierta` (como hoy) o `cerrada` (toda ruta redirige a `DESCARGA_CERRADA_URL`, por omisión `https://digitalisimo.mx/`;
   nunca a GitHub ni a un ZIP). Lo despliega la conversación SERVIDOR reemplazando el archivo y poniendo
   `DESCARGA_PUBLICA=cerrada` en el servicio, o retira el servicio y la regla del túnel.
2. **Plugins en fase `privado`**: una publicación con `const PHASE = 'privado';` en las nueve copias de
   `Digitalisimo_Update_Source` (y `tests/update-source.php`, que hoy exige `transicion`). Quita el respaldo de GitHub,
   cierra los catálogos y «Instalar todos» a los sitios sin clave y quita el enlace del instalador de Elements.
3. **Textos públicos**: quitar de las notas de la Release (`release.yml`, «Preparar etiqueta numerada y notas») la línea
   del instalador, y de `README.md` el enlace permanente del instalador.

## Pruebas

`tests/update-server.mjs` (servidor), `tests/plugin-descarga.mjs` (interruptor de `plugin.digitalisimo.net`),
`tests/update-source.php` (origen en los plugins, en las dos fases) y `tests/plugin-catalog-private.php` (catálogos e
instalador de Elements en las dos fases), en `validate.yml` y `release.yml`.
