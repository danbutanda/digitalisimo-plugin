# Actualizaciones privadas: los plugins sólo para el hosting de DIGITALÍSIMO

Encargo del dueño del 2026-12-01 (D-0038 punto 4; en el cerebro, `decisiones/0038-se-vende-el-hosting-no-los-plugins.md`):
«todos los plugins privados, solo los usamos nosotros en nuestro servidor, no lo daremos a clientes fuera de nuestro
servidor». Los ocho plugins (SEO, IA Tools, Hosting, Backups, Tools, Elements, Migración y Tienda) y el tema dejan de ser
públicos.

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

Lo nuevo es `Digitalisimo_Update_Source`, una clase pequeña con copia idéntica en los ocho plugins y en el instalador de
Elements (`includes/class-digitalisimo-update-source.php`; en Elements, `digitalisimo-update-source.php`). Ninguna copia
declara la clase al cargarse: cada una se anota con su versión y, al empezar `plugins_loaded`, se carga **la de VERSION
más alta**, así que un plugin sin actualizar no impone una copia vieja. Engancha `pre_http_request` y **desvía esas
direcciones, y sólo esas, al servidor propio** con la clave del sitio. Así no hubo que tocar los 17 lectores de Releases
repartidos en los plugins y el tema, y cualquier lector nuevo queda cubierto (`tests/update-source.php` recorre el
código y falla si aparece una dirección del repositorio que el desvío no cubre).

- **Apagado por omisión.** `SERVER` está vacío: hasta que el servidor esté desplegado y comprobado, ningún sitio le
  manda nada (hoy `actualizaciones.digitalisimo.net` resuelve al comodín de Cloudflare: mandarle registros o claves
  sería mandárselos a quien conteste ahí). Se activa con la opción de red `digitalisimo_update_server` (la pone la
  conversación SERVIDOR con WP-CLI, sitio por sitio o en todos), con la constante `DIGITALISIMO_UPDATES_URL` en un sitio
  de pruebas, o con una publicación posterior que llene `SERVER`. Sólo admite https a un subdominio de digitalisimo.
- **Cabeceras**: `Authorization: Bearer <clave>`, `X-Digitalisimo-Site: <dominio><ruta>` y `X-Digitalisimo-Source:
  <versión>`. La conexión con el servidor no espera más de 5 s (una descarga puede tardar; conectarse, no).
- **Nada se instala sin firma.** El CI firma cada Release: `scripts/sign-release.mjs` escribe
  `digitalisimo-firmas.json` con el SHA-256 de cada ZIP y del índice, firmado con Ed25519 con la clave privada del
  secreto de Actions `DIGITALISIMO_RELEASE_SIGNING_KEY`. La clase lleva embebida la clave pública (`PUBLIC_KEY`, también en
  `scripts/release-signing-public.txt`) y, antes de devolver un índice o un ZIP del servidor, comprueba su SHA-256 contra
  las firmas de su Release (con sodium, o el `sodium_compat` de WordPress). Si no verifica (ZIP alterado, Release sin
  firmar, otra clave, otra etiqueta u otro repositorio): en la transición sigue a GitHub y no vuelve a probar el
  servidor en una hora; en la fase privada no instala. **El servidor decide quién recibe; la firma, qué se instala**: ni
  un servidor comprometido ni un DNS mal apuntado pueden meter código. La lista de la API de Releases no se firma, pero
  sólo nombra archivos que a su vez se comprueban.
- **Descargas en flujo**: el ZIP se escribe en el mismo archivo temporal que pidió WordPress, con el mismo tiempo y sin
  relajar `reject_unsafe_urls`; el SHA-256 se calcula sobre ese archivo.

### Cómo recibe cada sitio su clave (automático, nadie edita nada)

1. El sitio genera un token de 48 caracteres, lo guarda cinco minutos (transitorio de red) y hace
   `POST /v1/register {domain, path, token}`. Dominio y ruta son los de `home_url()` (en una red, los de la red): un
   WordPress en `cliente.mx/blog` es el sitio `cliente.mx/blog`, con su propia clave.
2. El servidor comprueba que la petición viene de una IP permitida y que el dominio es del hosting: está en la lista de
   dominios (`dominios.txt`) **o** la petición viene de un servidor del hosting con registro automático
   (`AUTO_REGISTER_IPS`, el Webuzo). Así una cuenta nueva del hosting no espera a que alguien la anote.
3. El servidor pide `https://<dominio><ruta>/?digitalisimo_update_challenge=<N>` (N aleatorio). El WordPress responde
   `HMAC-SHA256(N, token)` **sólo mientras su registro está pendiente** (en `plugins_loaded`, antes de que pinte nada
   otro plugin, sin caché). Quien no controla ese WordPress no puede obtener ni rotar su clave.
4. El servidor emite una clave aleatoria de 256 bits, guarda **su SHA-256** y la devuelve. El sitio la guarda en la opción
   de red `digitalisimo_update_key`, atada a su sitio y al servidor. En un clon o un sitio migrado a otro dominio la clave
   no vale y el sitio se registra por su cuenta.

El registro corre en WP-Cron, en WP-CLI o dentro de una acción del administrador (un formulario, «Buscar
actualizaciones», «Instalar», una actualización). **Una pantalla del escritorio nunca espera al registro**: lo programa
y sigue. Un registro fallido espera 15 minutos (una hora si el servidor lo rechazó). **Sin WP-Cron no se queda trabado**:
el catálogo cerrado (fase privada) muestra «Registrar ahora» al administrador (POST con nonce, `manage_options`; en una
red, `manage_network_options`), que registra en el acto.

**Sitios que no pueden responder el reto** (migrado con el DNS todavía en otro servidor, autenticación básica,
Cloudflare en «modo bajo ataque»): siguen con GitHub en la transición. Si deben usar el servidor antes de que su DNS
apunte aquí, la conversación SERVIDOR emite una clave a mano (`node admin.mjs emitir <dominio[/ruta]>`) y la pone en su
`wp-config.php` como `define( 'DIGITALISIMO_UPDATES_KEY', '…' );`. Cuando el DNS ya apunta aquí, el sitio se registra
solo y la clave manual sobra (borrar su línea de `manuales.txt` y la constante).

### Las dos fases

| | `transicion` (hoy, `PHASE` por omisión) | `privado` (tras el paso 3) |
| --- | --- | --- |
| Servidor sin activar | Todo como hoy (GitHub) | Error «no está activado» |
| Servidor caído, sin su cabecera, error 5xx | GitHub (5 min sin reintentar el servidor) | Error; los actualizadores conservan la última versión conocida |
| Algo no verifica con la firma, o la Release no está firmada | GitHub (una hora sin reintentar el servidor) | No se instala |
| Sitio sin clave todavía | GitHub, y programa el registro | Error «se registra solo en unos minutos» |
| Servidor dice «no es del hosting» o «revocado» | GitHub (una hora sin reintentar) | Error «sólo en el hosting» |
| Catálogos y «Instalar todos» | Como siempre | Sin clave o rechazado: «sólo en los sitios alojados en el hosting de DIGITALÍSIMO», sin tabla ni botones de instalar, con «Registrar ahora»; las acciones por URL se detienen |
| Instalador de Elements | Alternativa manual con enlace a la última Release | Alternativa manual sin enlace («pide a DIGITALÍSIMO el ZIP») |

En la transición **ningún sitio puede quedarse sin actualizaciones por culpa del servidor nuevo**: cualquier cosa
distinta de una respuesta del servidor que verifica con la firma cae en GitHub, igual que antes. La fase se cambia en una
publicación posterior (`const PHASE = 'privado'`), después del paso 3; `define( 'DIGITALISIMO_UPDATES_PHASE',
'privado' )` la adelanta en un sitio de prueba.

### El servidor (`update-server/`)

Node 20 o más, **sin dependencias de npm** (D-0060: nada que cueste). Archivos: `server.mjs` (servidor), `admin.mjs`
(administración), `lib/` (IP, sitios, GitHub, reto), `Dockerfile` (opcional) y `plugin-descarga.mjs` (el servicio de
`plugin.digitalisimo.net` con interruptor, paso 4).

Capas de cada petición, en orden:

1. **IP** (`ALLOWED_IPS`): fuera de la lista, o con un `X-Forwarded-For` que trae algo que no es una IP, `404 Not Found`
   sin la cabecera del servidor. Ante terceros el servidor ni se identifica.
2. **Clave por sitio** (o de operador, o manual): sin clave, de otro sitio, rotada o equivocada → `403` con
   `X-Digitalisimo-Reason: key` (el sitio pide una nueva). Sólo a quien trae una clave válida se le dice si su dominio
   está revocado (`revoked`) o dejó de ser del hosting (`domain`).
3. **Revocación** (`revocados.txt`): corta un dominio (todas sus rutas) en segundos, también su registro nuevo.
4. **DIGITALÍSIMO Hosting se instala a mano**: su ZIP sólo se entrega a operadores y a los dominios de
   `hosting-plugin.txt` (el nuestro); a cualquier otro sitio, `403 hosting` (en la transición, ese sitio sigue con
   GitHub para Hosting).

Rutas (todas con clave salvo registro y salud): `POST /v1/register`, `GET /v1/salud`,
`GET /v1/gh/releases/latest/download/<archivo>`, `GET /v1/gh/releases/download/<etiqueta>/<archivo>`,
`GET /v1/gh/api/releases?per_page=N` y `GET /v1/gh/api/releases/latest`. Nada más existe. Una etiqueta sólo se busca en
la lista de las últimas 100 Releases: una etiqueta inventada no genera consultas a GitHub.

**De dónde salen los ZIP: los trae el servidor de GitHub con un token de sólo lectura** (no se los manda el workflow de
publicación). Razones: no abre una ruta de escritura en un servidor expuesto ni pone otro secreto en GitHub Actions; si
el servidor estuvo caído durante una publicación, se pone al día solo (consulta la última Release cada 5 minutos y
precarga sus archivos); y funciona igual con el repositorio público o privado. El token viaja **sólo** a la API de GitHub:
la descarga a la que GitHub redirige se pide sin él. Cada archivo se guarda en `DATA_DIR/cache/sha256/<huella>` tras
comprobar su tamaño y el SHA-256 que publica GitHub; si el archivo cambia en disco se vuelve a calcular y, si ya no
coincide, se vuelve a bajar. Una Release a medio subir (sin índice, o con un archivo del índice que aún no está) no se
toma como la última. Lo que nadie pide en 30 días se borra.

**Reto**: tiempo total de 15 s; el nombre se resuelve una vez por salto y la conexión va a esa dirección; todas las
direcciones del nombre deben ser públicas (fuera de redes privadas, bucle local, enlace local, CGNAT, documentación,
multidifusión, y de las IPv6 que envuelven o traducen una IPv4: mapeadas, compatibles, 6to4, Teredo, NAT64, o de sitio) y
estar fuera de `CHALLENGE_BLOCK_IPS` (la IP del propio servidor); hasta 3 redirecciones, sólo dentro del mismo dominio
(o su www) y conservando el reto; cuerpo máximo 1 KB.

**Límites**: sólo cuentan los **retos fallidos**: 30 por IP cada 10 minutos (600 para las IP del registro automático, que
tienen decenas de sitios detrás) y 6 por IP y sitio.

**Claves de operador** (`operadores.txt`): para herramientas internas del hosting que no son un WordPress, como el filtro
de Softaculous que instala los plugins en cada WordPress nuevo. Sólo descargan, desde las IP permitidas, con
`X-Digitalisimo-Operator: <etiqueta>` y `Authorization: Bearer <clave>`. Se guarda el SHA-256; borrar la línea la revoca.

**Registros** (salida estándar, y `LOG_FILE` si se define, que rota al llegar a `LOG_MAX_BYTES` con 3 copias): una línea
JSON por petición con hora, IP, método, ruta (recortada a 200 caracteres), estado, bytes, milisegundos, sitio y motivo de
rechazo. Los rechazos por IP: una línea por IP cada 10 minutos y sin la ruta. Nunca el token de GitHub, claves, tokens
del reto ni cabeceras de autenticación. Un error al escribir el registro o `sitios.json` no tumba el servicio (el
registro de un sitio que no se pudo guardar responde 500 y no entrega clave).

### Seguridad: lo que se revisó

- **Un tercero con un ZIP viejo o una copia**: sin una IP del hosting recibe 404; con una IP del hosting necesita la clave
  de un sitio cuyo WordPress controle. Un cliente del hosting sí puede copiar los archivos de su propia cuenta: eso no lo
  impide ningún servidor y D-0038 lo acepta («el cliente conserva su WordPress entero»).
- **Código ajeno instalado como actualización**: imposible sin la clave privada de firma, que sólo está en los secretos
  de Actions.
- **Robar o rotar la clave de otro sitio**: el reto sólo lo responde el WordPress del sitio con su token pendiente, y el
  token nunca sale publicado (se publica el HMAC de un número del servidor, no el token).
- **SSRF con el reto, IP falsificada, rutas, abuso del registro**: ver «Reto» y «Límites» arriba; `X-Forwarded-For` sólo
  cuenta si el socket es un proxy de `TRUSTED_PROXIES` (direcciones exactas), y el servicio no arranca si esas listas se
  solapan con `ALLOWED_IPS` o si hay IP privadas permitidas sin proxies declarados.

Lo que queda fuera: el tema sólo se actualiza por el servidor si hay algún plugin DIGITALÍSIMO activo (en el hosting
siempre lo hay).

## Paso 1 · Guía de despliegue (para la conversación SERVIDOR)

**Dónde**: en producción, en la VM `easypanel` (199.85.208.103), como una app más. No en la oficina: desde ahí GitHub
está bloqueado (hoy sale por el túnel SOCKS de la PC), la red se corta 14–21 minutos con el Wi-Fi y la IP es dinámica con
CGNAT.

1. **Token de GitHub de sólo lectura** (lo crea el dueño en su cuenta; es gratis). GitHub → Settings → Developer settings
   → Fine-grained tokens → Generate new token. Resource owner `danbutanda`; Repository access «Only select repositories»
   → `digitalisimo-plugin`; Repository permissions → **Contents: Read-only** (Metadata queda en sólo lectura solo); nada
   más. Vencimiento: el más largo que permita, con recordatorio para renovarlo. **No usar** el token con el que se hace
   push (tiene escritura). Se guarda en el servidor como archivo `0600` del usuario del servicio, o como secreto de la app.
2. **Código**: copiar la carpeta `update-server/` de este repositorio. No necesita `npm install`.
3. **Datos persistentes**: un volumen o carpeta para `DATA_DIR` (claves, caché ~60 MB por Release, listas). Permisos
   `0750`, dueño el usuario del servicio. Respaldarlo con lo demás de la VM (si se pierde, los sitios se registran solos
   otra vez).
4. **Variables**:

   | Variable | Valor |
   | --- | --- |
   | `GITHUB_TOKEN_FILE` (o `GITHUB_TOKEN`) | Ruta del archivo con el token del punto 1 |
   | `ALLOWED_IPS` | Las IP con las que los sitios del hosting llegan al servidor: `199.85.208.102/32,199.85.208.103/32`, más la que se vea en la comprobación (punto 7). Nada más |
   | `AUTO_REGISTER_IPS` | `199.85.208.102/32` (el Webuzo; añade `199.85.208.103/32` sólo si la VM aloja WordPress). Debe caber en `ALLOWED_IPS` |
   | `TRUSTED_PROXIES` | **La dirección exacta** (`/32`) con la que el proxy de EasyPanel (Traefik) llega a la app: se ve en el registro del servicio como la IP del socket. Nunca una red (el servicio no arranca con rangos), nunca una IP que esté en `ALLOWED_IPS`. Traefik no debe confiar en el `X-Forwarded-For` que venga de internet (su valor por omisión). Si la IP de Traefik cambia al reiniciar, el servicio lo dice en su registro («Llegó X-Forwarded-For desde … que no está en TRUSTED_PROXIES») y todos reciben 404 hasta corregirla: falla cerrado |
   | `CHALLENGE_BLOCK_IPS` | `199.85.208.103/32` (el propio servidor: el reto nunca se conecta a sí mismo). **No** poner la `.102`: ahí están los WordPress que deben responder el reto |
   | `HOST` / `PORT` | `0.0.0.0` / `8790` en un contenedor; `127.0.0.1` / `8790` detrás de un proxy en la misma máquina |
   | `DATA_DIR` | La carpeta del punto 3 (`/datos` en el contenedor) |
   | `DOMAINS_FILE` | Opcional (por omisión `DATA_DIR/dominios.txt`): un dominio por línea, `*.dominio` vale. Recomendado generarlo desde Webuzo con todos los dominios de WordPress del hosting y refrescarlo con un temporizador: es la lista que compara el informe del paso 2 |
   | `HOSTING_PLUGIN_FILE` | Por omisión `DATA_DIR/hosting-plugin.txt`: los dominios que sí reciben el ZIP de DIGITALÍSIMO Hosting (el nuestro, donde está instalado) |
   | `REVOKED_FILE`, `OPERATORS_FILE`, `MANUAL_KEYS_FILE`, `LOG_FILE`, `LOG_MAX_BYTES` | Opcionales (por omisión en `DATA_DIR`; sin `LOG_FILE` sólo a la salida estándar; 20 MB por archivo) |
   | `GITHUB_REPO`, `POLL_SECONDS` | No cambiar (`danbutanda/digitalisimo-plugin`, 300) |

   El servicio no arranca si falta el token o `ALLOWED_IPS`, si `TRUSTED_PROXIES` trae una red, si las listas de IP se
   solapan con los proxies, o si hay IP privadas permitidas sin `TRUSTED_PROXIES`; el motivo sale en el registro.
5. **Arranque**: con Docker, `docker build -t digitalisimo-actualizaciones update-server/` y una app de EasyPanel con esa
   imagen, el volumen en `/datos`, el puerto 8790 y las variables; o con systemd, `node /ruta/update-server/server.mjs`
   con `Restart=always`, usuario sin privilegios y las variables en un `EnvironmentFile` `0600`.
6. **Nombre y TLS**: `actualizaciones.digitalisimo.net` con un registro **A** (sin AAAA, para que los sitios lleguen por
   IPv4) a 199.85.208.103, **sin el proxy de Cloudflare** (nube gris; hoy ese nombre cae en el comodín de Cloudflare), y
   el certificado de Let's Encrypt de EasyPanel. No apuntar el nombre a 127.0.0.1 ni a una IP privada en el `/etc/hosts`
   del Webuzo: WordPress rechaza descargar paquetes desde direcciones internas.
7. **Comprobación** (sin tocar ningún WordPress):
   - `dig +short actualizaciones.digitalisimo.net` → `199.85.208.103` (no una IP de Cloudflare).
   - Desde el Webuzo: `curl -s https://actualizaciones.digitalisimo.net/v1/salud` → `{"ok":true,"release":"v…","sitios":0,"ip":"199.85.208.102"}`.
     Si responde `404`, el registro del servicio dice con qué IP llegó (`"r":"ip"`): si es la del Webuzo vista por otro
     camino, esa IP va en `ALLOWED_IPS` y `AUTO_REGISTER_IPS`; si es la de Traefik, falta `TRUSTED_PROXIES`.
   - Desde cualquier otra conexión: `curl -si …/v1/salud` → `404` y **sin** la cabecera `x-digitalisimo-update-server`.
   - Clave de operador de prueba: `node admin.mjs operador prueba` (muestra la clave una vez) y desde el Webuzo
     `curl -s -H 'X-Digitalisimo-Operator: prueba' -H 'Authorization: Bearer <clave>' https://actualizaciones.digitalisimo.net/v1/gh/releases/latest/download/digitalisimo-plugins.json | sha256sum`
     debe dar lo mismo que `curl -sL https://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json | sha256sum`.
     Igual con un ZIP (`…/releases/download/<etiqueta>/digitalisimo-tools-<versión>.zip`). Después, borrar la línea
     `prueba` de `operadores.txt`.
   - El registro del servicio muestra cada petición; ninguna línea lleva el token.
8. **Firma de las Releases** (antes de activar): el secreto `DIGITALISIMO_RELEASE_SIGNING_KEY` debe estar en GitHub
   Actions del repositorio (lo agrega el dueño: Settings → Secrets and variables → Actions → New repository secret, con
   el contenido del archivo PEM que le entrega la conversación de los plugins). La siguiente Release debe traer
   `digitalisimo-firmas.json`. Sin firmas, los sitios ignoran el servidor (siguen con GitHub).
9. **Activación** (sólo después de los puntos 7 y 8, y con los plugins ya publicados con el actualizador nuevo): primero
   en uno o dos sitios nuestros con WP-CLI, `wp option update digitalisimo_update_server https://actualizaciones.digitalisimo.net`
   (en una red, `wp site option update …`), y revisar `wp eval 'print_r( Digitalisimo_Update_Source::status() );'` →
   `registered` 1, `down` vacío, `sodium` 1. Después, en todos los WordPress del hosting con el mismo comando, o pedir a
   la conversación de los plugins una publicación con `SERVER` lleno (cubre también los sitios nuevos).

**Administración** (en el servidor, con las mismas variables): `node admin.mjs lista`, `node admin.mjs informe [días]`,
`node admin.mjs revocar <dominio>`, `node admin.mjs restaurar <dominio>`, `node admin.mjs emitir <dominio[/ruta]>`,
`node admin.mjs operador <etiqueta>`.

## Paso 2 · Comprobar que el hosting se actualiza desde ahí

1. **Registro** (horas después de activar): `node admin.mjs informe` debe terminar sin «Sin registrarse» ni
   «Registrados que no consultan». Un dominio que falta suele ser: un plugin DIGITALÍSIMO sin actualizar (versión anterior
   al actualizador nuevo), WP-Cron apagado sin cron del sistema (pulsar «Registrar ahora» o correr `wp cron event run
   digitalisimo_update_register`), autenticación básica o Cloudflare bloqueando el reto, DNS todavía en otro servidor (clave
   manual), o un WordPress que ya no existe (sacarlo de `dominios.txt`).
2. **Por sitio** (WP-CLI en producción, sólo la conversación SERVIDOR):
   `wp eval 'print_r( Digitalisimo_Update_Source::status() );'` → `registered` 1, `down` vacío, `denied` vacío,
   `last_ok` reciente, `sodium` 1. No muestra la clave.
3. **Una publicación completa por el servidor**: con la siguiente Release firmada, el registro del servicio debe mostrar,
   para cada sitio, `200` en el índice, en `digitalisimo-firmas.json` y en `/v1/gh/releases/download/<etiqueta>/…zip` de
   cada plugin que se actualizó, y `wp plugin list` las versiones nuevas. Ésa es la prueba de que «se actualizan desde ahí».
4. **El filtro de Softaculous**: el que instala los plugins y el tema en cada WordPress nuevo hoy descarga de GitHub (o
   de `plugin.digitalisimo.net`). Antes del paso 3 debe descargar del servidor propio con una clave de operador
   (`node admin.mjs operador softaculous`) y las cabeceras de arriba, y comprobar cada ZIP contra
   `digitalisimo-firmas.json` (o, como mínimo, contra el SHA-256 que publica GitHub). Probarlo creando un WordPress de prueba.
5. **Criterio para pasar al paso 3**: siete días con el informe limpio, una Release firmada entregada por el servidor a
   todos los sitios y el filtro de Softaculous cambiado.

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
- Nada cambia en `release.yml`: publica, firma y verifica con `GITHUB_TOKEN` y el secreto de firma.

## Paso 4 · Cerrar la descarga pública (preparado, sin activar)

1. **`plugin.digitalisimo.net`**: `update-server/plugin-descarga.mjs` es el mismo servicio de la oficina
   (`~/.local/share/digitalisimo-plugin-descarga/server.mjs`, puerto 8771) con el interruptor `DESCARGA_PUBLICA`:
   `abierta` (como hoy) o `cerrada` (toda ruta redirige a `DESCARGA_CERRADA_URL`, por omisión `https://digitalisimo.mx/`;
   nunca a GitHub ni a un ZIP). Lo despliega la conversación SERVIDOR reemplazando el archivo y poniendo
   `DESCARGA_PUBLICA=cerrada` en el servicio, o retira el servicio y la regla del túnel.
2. **Plugins en fase `privado`**: una publicación con `const PHASE = 'privado';` (y `SERVER` lleno) en las nueve copias de
   `Digitalisimo_Update_Source`, y `scripts/sign-release.mjs --exigir` en `release.yml` (sin firma no se publica). Quita
   el respaldo de GitHub, cierra los catálogos y «Instalar todos» a los sitios sin clave y quita el enlace del instalador
   de Elements.
3. **Textos públicos**: quitar de las notas de la Release (`release.yml`, «Preparar etiqueta numerada y notas») la línea
   del instalador, y de `README.md` el enlace permanente del instalador.

## Pruebas

`tests/update-server.mjs` (servidor y camino real de red del reto), `tests/plugin-descarga.mjs` (interruptor de
`plugin.digitalisimo.net`), `tests/release-signature.mjs` (firma de la Release), `tests/update-source.php` (origen en los
plugins: transición, fase privada y clave manual) y `tests/plugin-catalog-private.php` (catálogos e instalador de
Elements en las dos fases, sin WP-Cron en la privada), en `validate.yml` y `release.yml`.
