# DIGITALÍSIMO Backups

Objetivo, estado vigente, arquitectura y almacenamiento del plugin `digitalisimo-backups/`. El historial de cada
versión publicada está en [PLUGIN_ROADMAP.md](PLUGIN_ROADMAP.md) y en el historial de Git.

## Objetivo

Un respaldo es **la instalación completa de WordPress, tratada como una unidad indivisible**: archivos del núcleo,
`wp-content`, configuración y base de datos. En Multisite, un respaldo completo incluye la red entera, sus sitios y
tablas. Un archivo parcial no puede llamarse respaldo completo.

**Decisión del propietario (2026-11-13): no hay respaldos parciales.** La pregunta I2 (respaldos «sólo base de datos» o
«sólo archivos», como los de Backuply) se cierra con **no**: todo respaldo, manual o automático, es siempre completo.
Lo que sí se elige es qué parte de un respaldo completo vuelve al sitio: **restaurar por partes** (ver «Restaurar por
partes»), «para restaurar únicamente lo que se necesita en un caso dado». Los incrementales (rama
`backups/incremental`) son puntos de restauración completos, nunca respaldos parciales.

El objetivo sigue **abierto** hasta demostrar respaldo, verificación, transferencia, restauración y migración
completos, incluso a otro servidor o dominio, sin depender del hosting de origen. Cada cambio conserva los datos
existentes y las funciones utilizables mientras sustituye los caminos inseguros.

Condiciones de aceptación:

1. Un trabajo persistente avanza por `QUEUED`, `RUNNING`, `VERIFYING` y, si aplica, `TRANSFERRING`, hasta `SUCCESS`,
   `FAILED` o `CANCELLED`, y sólo llega a `SUCCESS` tras verificar todas las partes en todos los destinos exigidos.
2. El paquete lleva un manifiesto versionado, inventario íntegro y sumas criptográficas. Una copia incompleta,
   ilegible, truncada, alterada o sin piezas requeridas se rechaza antes de tocar el sitio de destino.
3. La restauración completa es portable entre servidor, ruta y dominio; conserva datos serializados, cambia URL con
   seguridad y se recupera de fallos. La prueba decisiva es una restauración extremo a extremo en otro entorno.
4. Automatización, incrementales con base válida, respaldo previo a actualizaciones, retención consciente de cadenas,
   varios destinos, reintentos, cifrado, SFTP real e instalaciones grandes y Multisite comparten un mismo motor.
5. Interfaz, REST y WP-CLI muestran el mismo estado real, con registros, alertas y comprobaciones de restaurabilidad.
   WordPress individual y una red funcionan sin otro plugin DIGITALÍSIMO activo.
6. Las condiciones se verifican con pruebas automatizadas, inyección de fallos y ensayos reales; ningún ZIP por sí solo
   prueba que el objetivo terminó.

Prioridad: integridad de datos → restaurabilidad → seguridad → portabilidad → fiabilidad → recuperación ante fallos →
automatización → compatibilidad → rendimiento → experiencia de usuario.

## Estado vigente

**Implementado y cubierto por pruebas** (`tests/backups-*.php`, en la suite de los dos workflows):

| Garantía | Desde | Prueba |
| --- | --- | --- |
| El respaldo manual y las automatizaciones nuevas crean sólo un ZIP integral (instalación o red completa); las políticas parciales antiguas quedan desactivadas y sus archivos se conservan. | 1.0.38 | `backups-policies.php` |
| Manifiesto v3 con tamaño y SHA-256 de SQL y archivos; el ZIP se vuelve a leer antes de registrarlo. Errores de tabla, archivo, cierre o CRC rechazan el respaldo y borran el ZIP fallido. | 1.0.37–1.0.38 | `backups-integrity.php`, `backups-manifest.php` |
| SQL por filas a un temporal e importación por sentencias; instantánea InnoDB o bloqueo de lectura con tablas no transaccionales; paginación por clave primaria con DB drop-ins; SQLite oficial con su transacción. | 1.0.41, 1.0.45 | `backups-streaming.php` |
| La restauración comprueba el SHA-256 registrado, rechaza alcances incompatibles, crea una copia previa bloqueada, escribe cada archivo mediante temporal verificado y, si falla, recupera desde la copia previa y retira los archivos nuevos que escribió. | 1.0.39–1.0.43 | `backups-manifest.php`, `backups-integrity.php` |
| SFTP por SSH2 con huella SHA-1 obligatoria de la clave del servidor, escritura temporal y comparación SHA-256 antes de publicar. | 1.0.36, 1.0.42 | `backups-sftp.php` |
| Google Drive y OneDrive vuelven a descargar la copia subida y comparan tamaño y SHA-256 antes de aceptarla. | 1.0.47 | `backups-cloud-verification.php` |
| Almacén local privado fuera de la raíz web (ver «Almacenamiento local»), con migración verificada del almacén anterior. | 1.0.44 | `backups-storage.php`, `backups-manifest.php` |
| Bloqueo exclusivo del almacén durante respaldos, cron, políticas y restauraciones. | 1.0.46 | `backups-operation-lock.php` |
| Avance del respaldo manual por base de datos, archivos y verificación; comprobación de alcance y archivos esenciales antes de iniciar; `wp-config.php` en la carpeta superior incluido. | 1.0.49 | `backups-manual-progress.php` |
| Actualizador propio por el índice de la Release, en la carpeta real del plugin y conservándola al actualizar. | 1.0.48–1.0.55 | `backups-updater.php`, `backups-updater-manifest.php`, `updater-real-folder.php` |
| **Trabajos persistentes (T1).** Todo respaldo (manual por AJAX o formulario, «Ejecutar ahora», automatizaciones y hooks de cron anteriores) es un trabajo en cola con estado en el almacén privado (`jobs/<uuid>/job.json`, escritura atómica, carpetas `0700` y archivos `0600`), no en la base de datos. Estados `queued → running → verifying → transferring → success \| failed \| cancelled`; sólo llega a `success` después de verificar el ZIP y, con destino remoto, la copia remota. Fases `preflight`, `database`, `pack`, `verify`, `publish`, `transfer` y `prune`, cada una un paso con punto de control: tras una muerte (proceso matado, tiempo agotado, reinicio) el trabajo repite sólo la fase interrumpida y nunca lo confirmado (una base de datos exportada no se exporta otra vez; un ZIP verificado no se reconstruye si falla la copia remota). Todo lo intermedio vive en `jobs/<uuid>/staging/` y el nombre final sólo nace de un `rename()` tras verificar; el SQL ya no pasa por `/tmp`. El latido escribe en el almacén, nunca dentro de la instantánea de la base de datos. Detector: un arrendamiento de este servidor con el cerrojo libre es un proceso muerto (el kernel libera `flock`); uno vivo nunca se toca aunque su latido sea viejo («sin señal»); el de otro servidor sólo se toma tras 30 min sin latido, con fencing. Reintentos con espera de 1, 5 y 15 min ±20 % y tope por fase (2 base de datos, 3 las demás, 5 transferencia); errores permanentes (requisitos, credenciales, huella SFTP) fallan al momento; caducidad a las 24 h. Cancelación desde la tarjeta «Trabajos» (AJAX y formulario sin JavaScript, con capability, nonce propio y contexto de sitio o red): revierte la instantánea, borra lo intermedio y, durante la transferencia, retira la sesión remota y conserva el ZIP local verificado; tras registrar el respaldo ya no se cancela. Disparadores: el navegador mientras la pantalla está abierta, un tick único de WP-Cron mientras quede trabajo y un watchdog horario (colgados, tick perdido tras restaurar la base de datos, restos de versiones anteriores de más de 24 h). La restauración se niega con un trabajo activo y su copia previa usa el mismo motor. La retención, global o de una política, nunca borra el ZIP de un trabajo sin terminar (el verificado que espera el reintento de su copia remota, o el recién creado con la misma fecha que otro); un tick que encuentra el cerrojo ocupado, el detector y la restauración dejan programado el siguiente tick; y el historial se lee de la base de datos (nunca de la caché de la petición) después de calcular el SHA-256 del ZIP, y cada cambio suyo (registro, estado de la copia remota, bloqueo, eliminación y retención) va con el cerrojo corto del almacén, así que un «Bloquear» pulsado durante un proceso largo (WP-CLI o varios trabajos seguidos) no se pierde, la retención no borra ese respaldo y registrar otra vez el mismo ZIP conserva su bloqueo. Una copia de Google Drive u OneDrive que sube completa pero no supera la verificación se retira del destino antes de reintentar, así que ningún intento deja allí una copia sin verificar con el nombre del respaldo. En una red, la cola es de toda la instalación: sólo el sitio principal (o la administración de red) la hace avanzar, pasa el detector o cancela, y en un subsitio la tarjeta «Trabajos» sólo informa. Un área de trabajo que sea un enlace simbólico nunca recibe el SQL ni el ZIP. | 1.0.59 | `backups-job-store.php`, `backups-job-states.php`, `backups-job-heartbeat.php`, `backups-job-resume.php`, `backups-job-cancel.php`, `backups-job-compat.php`, `backups-job-kill.php`, `backups-jobs-ui.mjs` |
| Validación de archivos no confiables antes de la copia previa y de cualquier consulta o escritura: rutas (`..`, absolutas, unidades, NUL, `\` sin firma, raíces desconocidas), enlaces y archivos especiales, entradas cifradas, métodos de compresión, duplicados, colisiones de mayúsculas, número de entradas, esquema estricto del manifiesto v3 y espacio en disco. La extracción nunca escribe más de lo declarado. UpdraftPlus pasa por la misma validación y el mismo escritor seguro. | 1.0.59 | `backups-untrusted-archive.php` |
| Guardián SQL: un solo divisor por fragmentos (idéntico al anterior) y una lista blanca de sentencias, en seco antes de la copia previa y por sentencia al importar. Acepta todo lo que escribió cualquier versión del exportador; en un archivo no confiable rechaza GRANT, LOAD DATA, INTO OUTFILE, funciones o SELECT en INSERT, DATA/INDEX DIRECTORY, CONNECTION, motores remotos (también escritos como texto o entre comillas invertidas: `ENGINE='CONNECT'`), tablas fuera del manifiesto y comentarios ejecutables ajenos. Lee los comentarios como MySQL: «--» seguido de un carácter de control (también DEL) es comentario, y un `/*!` de seis dígitos sólo se salta si también lo es leído con cinco (MySQL puede leer `/*!900000` como 9.0.0). UpdraftPlus usa el dialecto mysqldump, por fragmentos y sin cargar el SQL en memoria. | 1.0.59 | `backups-sql-guard.php` |
| Firma HMAC-SHA512/256 de los bytes exactos del manifiesto con la clave del sitio, verificada al crear y al restaurar. Tres niveles de confianza: firmado, registrado en este sitio (fila del historial con el mismo SHA-256) y sin firma, que pide `RESTAURAR SIN FIRMA` o se bloquea con «Restaurar sólo respaldos firmados». | 1.0.59 | `backups-manifest-auth.php` |
| Clave de los respaldos: constante `DIGITALISIMO_BACKUPS_KEY` o frase del administrador (PBKDF2-SHA256, 600 000 iteraciones) guardada envuelta con AUTH_KEY y SECURE_AUTH_KEY; ni la frase ni la clave vuelven al navegador ni entran en ningún respaldo. Llavero con claves retiradas que siguen sirviendo para restaurar; una restauración (también la de UpdraftPlus) nunca lo pierde ni debilita la protección, y los reconstruye en cuanto termina el SQL, antes de extraer los archivos. Pestaña «Seguridad». | 1.0.59 | `backups-keys.php` |
| Cifrado autenticado opcional (contenedor DGBK v1, `crypto_secretstream_xchacha20poly1305`, libsodium o el sodium_compat de WordPress): el ZIP verificado se cifra al final de la fase «verify» de su trabajo, dentro de su área de trabajo (`jobs/<uuid>/staging/`), se descifra completo para comprobarlo y sólo entonces se publica en el almacén con `rename()`; el ZIP en claro nunca sale del área de trabajo y se borra al publicar. Lo que deja en `.staging/` (el ZIP descifrado de una restauración) o en un `*.part` un proceso interrumpido lo borra la operación siguiente, cifre o no, al tomar el bloqueo, y el área de un trabajo fallido o cancelado se borra con él. Se restaura con la clave del sitio o escribiendo la frase en otro servidor. Falla cerrado: nunca sale en claro un respaldo que debía cifrarse. Sin la clave no se puede restaurar, y la interfaz lo dice antes de intentarlo: la columna «Seguridad» del historial marca «falta la clave» y la lista de Restaurar pide «escribe su frase o su clave», también para un `.dgbk` suelto o renombrado. | 1.0.59 | `backups-encryption.php` |
| Compatibilidad: los respaldos de todas las versiones con manifiesto v3 que conserva el repositorio (19, de 1.0.38 a 1.0.58) se siguen restaurando, con su fila como propios y sin ella como no confiables, y dejan el mismo estado que antes; los de red anteriores a v3 (13 versiones, de 1.0.1 a 1.0.37, sin SHA-256 en su fila), como no confiables; 1.0.58 restaura un respaldo nuevo firmado sin cifrar y su rotación no borra los `.dgbk`. | 1.0.59 | `backups-compat-legacy.php` |
| Restauración interrumpida: antes del SQL se escribe en el almacén un diario sin secretos (historial con la copia previa, seguridad y la parte pública del llavero: huellas y parámetros de cada frase). Si el proceso muere mientras corre el SQL, la operación siguiente (o la pantalla de Backups) lo aplica al tomar el bloqueo: el historial vuelve, la seguridad nunca queda más débil y cada clave vuelve sin su envoltura, así que el cifrado falla cerrado hasta volver a escribir la frase, que abre la misma clave. Sin diario no se restaura. | 1.0.59 | `backups-interrupted-restore.php` |
| **Seguridad dentro de los trabajos.** La especificación inmutable de cada trabajo fija al encolarse si se cifra y la huella de la clave (`security: {encrypt, key_id}`), nunca la clave ni la frase, y el nombre final (`.dgbk` si se cifra). Con el cifrado activo y sin clave no se encola nada. Cada fase vuelve a abrir esa clave por su huella: «pack» firma el manifiesto aunque entretanto se haya activado otra frase, «verify» comprueba la firma y, si el trabajo cifra, sella el DGBK en el área de trabajo, y «publish» lo publica y registra una sola vez aunque el proceso muera tras el `rename()`. Una muerte durante el sellado repite la verificación y el sellado sin volver a empaquetar. Si la clave fijada deja de abrirse (se quitó del llavero o cambiaron las claves de `wp-config.php`), un trabajo cifrado falla cerrado y de forma permanente sin publicar nada; uno sin cifrar vuelve a empaquetarse sin firma. La copia previa a una restauración usa el mismo motor y nunca se cifra: se firma si hay clave. | 1.0.59 | `backups-job-security.php` y, por el motor real, `backups-encryption.php`, `backups-keys.php`, `backups-manifest-auth.php`, `backups-interrupted-restore.php` y `backups-compat-legacy.php` |
| REST (`digitalisimo-backups/v1`) y WP-CLI (`wp digitalisimo-backups`) usan los casos de uso de la pantalla (`Digitalisimo_Backups_Service`) sobre el motor de «Trabajos» y «Seguridad»: estado, historial, crear, verificar, restaurar, automatizaciones y la cola (listar, consultar, avanzar y cancelar). La pantalla («Crear respaldo completo» por AJAX o formulario, «Ejecutar ahora» y «Restaurar») pasa por los mismos casos de uso. Crear y ejecutar una automatización encolan un trabajo y nunca lo duplican: REST responde 202 con el trabajo (409 con el que ya estaba pendiente) y `POST /jobs/tick` lo hace avanzar como el navegador; WP-CLI lo hace avanzar en su proceso hasta terminar (o sólo lo encola con `--async`), y `wp digitalisimo-backups jobs list|cancel|run` opera sobre la misma cola. Restaurar y verificar abren el paquete como la pantalla: aceptan `.dgbk`, piden `RESTAURAR` o `RESTAURAR SIN FIRMA` según su confianza («Restaurar sólo respaldos firmados» responde 403) y `verify` hace las mismas comprobaciones del paquete que la restauración. Un respaldo cifrado cuya clave no tiene el sitio responde, antes de tomar el bloqueo, `secret_required` con la huella corta y dónde va la frase: en REST sólo en el cuerpo (en la URL, 400); en WP-CLI por `--secret-file` o `--secret-stdin` (`--secret` es un error). Ninguna respuesta ni salida lleva la frase, la clave, su envoltura ni la huella completa, tampoco al rechazar una frase equivocada. REST pide la capability de la pantalla con la autenticación de WordPress (401 sin sesión, 403 sin permiso). En una red sólo responde el sitio principal (con varias redes, el de la red principal, porque el respaldo las abarca todas; el motor tampoco exporta desde una red secundaria), y crear, restaurar o ejecutar exigen el alcance de red explícito. Otra operación en curso o un trabajo activo impiden restaurar (409). Los resúmenes no llevan la ruta del almacén ni identificadores remotos (ruta SFTP o identificador de Google Drive y OneDrive); un aviso que impide respaldar nombra la carpeta que hay que corregir (ver «REST y WP-CLI»). Ensayado en Playground: WordPress 7.1.4, sitio individual y red (`tests/playground/backups-coverage.sh`). | 1.0.60 | `backups-service.php`, `backups-rest.php`, `backups-cli.php` |
| Rutas externas. `wp-config.php` en la carpeta superior o enlazado (archivos compartidos de un despliegue) se respalda; la restauración nunca lo escribe ni crea otro en `ABSPATH`. Fuera de `ABSPATH` o tras un enlace simbólico, wp-content, plugins, mu-plugins, medios (en una red, también los de cada sitio con `upload_path` propio, salvo con la constante `UPLOADS`, que hace a WordPress ignorarlo) o un directorio de temas se rechazan antes de exportar nada (al crear o ejecutar desde la pantalla, REST o WP-CLI, antes de encolar el trabajo), con la carpeta, quién la define y qué hacer; antes, plugins, medios y temas externos se omitían sin aviso. La restauración se detiene antes de tocar el sitio, un `ABSPATH` que es enlace de despliegue (`current → releases/N`) funciona y otro enlace dentro de `ABSPATH` hace fallar el trabajo al momento (error permanente, sin reintentos) con su destino, sin dejar ZIP. | 1.0.60 | `backups-layout.php`, `backups-external-config.php` |
| **Credenciales de los destinos cifradas que viajan en el respaldo (S4).** La contraseña de SFTP y el Client secret y el Refresh token de Google Drive y OneDrive viven en `digitalisimo_backups_credentials` (de la red en Multisite), cada uno cifrado con AEAD XChaCha20-Poly1305 (libsodium o el sodium_compat de WordPress) con una clave que sale de `AUTH_KEY` y `SECURE_AUTH_KEY` con su propia separación de dominio, y un dato adicional que lo ata a su campo. `digitalisimo_backups_settings` ya no guarda ninguno en claro: guardar «Servidores», la conexión OAuth (refresh token) y la migración de los sitios que vienen de 1.0.60 o anteriores (al cargar el escritorio, el cron o WP-CLI, sin ninguna consulta cuando no queda nada en claro, y después de cada restauración) pasan por el almacén, que comprueba cada valor antes de retirar el texto en claro; el navegador nunca recibe un valor. El almacén sí entra en `database.sql`: restaurar deja los destinos funcionando con las credenciales del respaldo, que mandan sobre las que tenía el servidor. En otro servidor (otras salts) se vuelven a cifrar con las de éste usando las del `wp-config.php` que va dentro del propio respaldo (sólo `define()` con literales de cadena, leídos con el tokenizador de PHP; el archivo nunca se ejecuta ni se incluye). Si no se pueden leer (`getenv()`, otro archivo) o cambiaron las salts de este servidor, el destino queda en «vuelve a escribir la contraseña / conéctalo de nuevo» en la pantalla, en `status` de REST y WP-CLI, en el aviso de la restauración y en el error permanente del trabajo con destino remoto; nunca se cae al texto en claro. Sin `AUTH_KEY` y `SECURE_AUTH_KEY` propias se guardan como hasta ahora, con aviso. Una restauración que muere entre el SQL y el nuevo cifrado lo termina con el diario. El dato adicional ata cada secreto también a su conexión (host, puerto, usuario y huella SSH; Client ID), así que una escritura directa que cambie el host no lo desvía. Ningún respaldo lleva un secreto en claro si hay salts propias (se migra antes del volcado y cada fila de ajustes sale sin ellos, también la de un subsitio); los ajustes van con autoload, así que la comprobación al cargar no cuesta consultas y detecta lo que 1.0.60 reescriba tras volver desde `rollback/`. En una red sólo el sitio principal lee y escribe el almacén; un sitio convertido en red lo adopta; «Olvidar las credenciales guardadas» retira las de un destino que ya no se usa; un almacén con datos que no son texto pide volver a escribir sin romper nada, y un `wp-config.php` de más de 64 KiB no se analiza. Cada secreto (del formulario o del retorno de OAuth) se guarda exactamente como se escribió, sin las barras de `$_POST` y sin saneado ni recorte: antes, comillas y barras invertidas ganaban barras, y `<…>`, `%xx` y los espacios al borde se perdían; sólo se rechazan, con un mensaje que no repite el valor y sin cambiar nada, NUL, los caracteres de control y más de 8192 bytes. | 1.0.61 | `backups-credentials.php`, `backups-credentials-surfaces.php`, `backups-credentials-nokeys.php`, `backups-credentials-exact.php`, `backups-credentials-hardening.php` y, en Playground, S9 de `tests/playground/backups-security.sh` |
| **Restauración por pasos (H1–H4 del ensayo real).** La restauración es un trabajo del motor de trabajos (cola, fases con punto de control, arrendamiento, latido y reanudación), como un respaldo: verificación, copia previa, mantenimiento, base de datos, archivos, cambio, direcciones y limpieza (ver «Restauración por pasos»). El SQL se importa por tramos a tablas temporales con el prefijo del sitio (`<prefijo>dgbkr_<marca>_<n>`) y las tablas pasan de viejas a nuevas de una vez (MySQL: un solo `RENAME TABLE`, atómico; el SQLite de WordPress: una transacción); hasta ese cambio el sitio se sirve de sus tablas, intactas. Los archivos que cambian se preparan en un área de trabajo y se mueven con `rename()` (cada carpeta de código —wp-admin, wp-includes, cada plugin y tema, mu-plugins— de una vez; este plugin y los `.htaccess`, al final). Tras una muerte (corte de la petición, recarga del servidor web, memoria, `kill -9`), la operación siguiente (pantalla, WP-Cron, `POST /jobs/tick` o WP-CLI) la reanuda desde el último punto de control; si falla después del cambio, encola la vuelta a la copia previa, que la restaura entera con el mismo motor. La pantalla y `status` avisan mientras no termina, y el modo de mantenimiento deja pasar sólo los ticks con el testigo de la restauración. Lo que no estaba en el respaldo no sobrevive dentro de las raíces que gestiona (núcleo, plugins, temas, mu-plugins y medios): queda en la copia previa y en el informe. El manifiesto se lee por partes a un índice en disco y cada fase avanza por tramos con el presupuesto de T2: un sitio de 40 008 entradas se verifica y se restaura con `memory_limit=64M` y 38 MB ya ocupados. Las tablas de otra aplicación que traiga el respaldo no se tocan; la red y las direcciones se fijan en las tablas temporales antes del cambio; las sentencias más grandes pasan por la reubicación antes de la copia previa; `.user.ini`, `php.ini` y `.htaccess` con rutas o el dominio del origen se corrigen, y un `auto_prepend_file` que aquí no existiría se desactiva. Tras una revisión adversaria: que el cambio de tablas se hizo lo decide la base de datos (no el error del `RENAME`) y nunca se borran las tablas de antes de una restauración sin confirmar; una vuelta a la copia previa que falla deja el sitio en mantenimiento con «Volver a la copia previa» (pantalla) y `wp digitalisimo-backups jobs rollback`; el mantenimiento deja pasar `wp-cron.php` y el tick con WordPress mínimo (sólo este plugin), WP-Cron sólo corre lo suyo y las visitas despiertan la restauración; las tablas y todo el código cambian en un paso y este plugin, al final; una carpeta que no llega a su sitio vuelve; lo que carga un `.user.ini` se queda; lo creado después de empezar se aparta en el almacén; `cache/`, `node_modules/` y los ejecutables de la raíz también se retiran; sin SHA-256 se reescribe siempre. | 1.0.64 | `backups-restore-steps.php`, `backups-restore-memory.php` y, en Playground, `tests/playground/backups-restore.sh` |
| **Destinos remotos: todos los de Backuply.** FTP y FTPS (explícito e implícito, pasivo o activo), SFTP (también con clave privada y huella SHA-256), WebDAV, Google Drive, OneDrive, Dropbox (PKCE y sesiones de subida), Amazon S3, S3 compatibles (DigitalOcean Spaces, Wasabi, Cloudflare R2, Backblaze B2, Akamai/Linode, Vultr y otros como MinIO) y pCloud, sobre un contrato común (`put`/`get`/`size`/`delete`/`list`/`verify`/`test`): subida a un nombre temporal, verificación (descarga y SHA-256, o el `content_hash` de Dropbox y el `checksumfile` de pCloud) y publicación sólo después; TLS verificado (CA propia admitida), S3 sólo con SigV4 y carga firmada, sin cabeceras ni URL firmadas en ningún mensaje. Credenciales de todos por el almacén cifrado de S4, atadas a todo lo que decide adónde van los bytes (servidor, bucket, estilo, endpoint, carpeta, TLS); recibos del historial confinados a la carpeta de su conexión; nada al servicio de metadatos de la nube; varias conexiones con nombre del mismo tipo; pantalla con campos guiados y «Probar conexión»; reanudación de S3 multipart, Dropbox y FTP en el área del trabajo y abandono (multipart abortado, temporal retirado) al fallar o cancelar, fuera del cerrojo del registro de trabajos; «Traer al almacén» y descarga verificadas. Ver «Destinos remotos». | 1.0.62 | `backups-destinations.php`, `backups-destinations-protocols.php`, `backups-destinations-screen.php`, `backups-destinations-live.php`, `backups-sftp.php`, `backups-cloud-verification.php` |
| **Restaurar en otro dominio, otra ruta y otro prefijo (E1).** Un respaldo de otra dirección, de otra carpeta del servidor o con otro prefijo de tablas ya no se rechaza ni deja el sitio apuntando al origen: por defecto el sitio conserva **sus** direcciones (las de este servidor) y las del respaldo se reescriben al restaurar; «Conservar las direcciones del respaldo» es una opción explícita (pantalla, `addresses=backup` en REST, `--addresses=backup` en WP-CLI). El motor, `Digitalisimo_Backups_Relocate`, cambia URL y rutas del servidor dentro de PHP serializado sin llamar nunca a `unserialize()` (recorre el formato y recalcula cada longitud en bytes, también anidado y con multibyte; ningún objeto del respaldo se instancia), JSON con barras escapadas (el `_elementor_data` de Elements), URL codificadas, `http` y `https`, `//dominio`, con y sin `www`; un dominio sólo coincide completo (`origen.com` no toca `origen.com.mx`, `miorigen.com` ni un correo). Se aplica fila por fila durante la importación, con memoria constante, sobre los literales que comprobó el guardián SQL. Otro prefijo renombra las tablas (también en `REFERENCES`) y las claves que lo llevan (`{prefijo}user_roles`, `{prefijo}capabilities`…), y los permisos de otra instalación que traiga el respaldo no se aplican; las tablas sin el prefijo del origen no se restauran y las de este servidor no se tocan. En una red (subdominios o subdirectorios) cambian `site`, `sitemeta`, `blogs` y las direcciones de cada sitio, durante la importación (cortar el proceso después del SQL deja la red accesible); una red de otro tipo o un `wp-config.php` que declara otro dominio se rechazan antes de tocar nada diciendo qué cambiar. Después se vacían transitorios, reglas de reescritura, el CSS generado de Elements/Elementor, las cachés de página y la caché de objetos, se pide a LiteSpeed que purgue la suya, y al extraer `.htaccess` y `.user.ini` toman las rutas de este servidor (un `auto_prepend_file` que aquí no existe queda comentado); una comprobación final cuenta lo que quedó del origen (0 salvo `guid` y lo declarado). La pantalla dice «Origen → este sitio» antes de confirmar y guarda el informe por tabla. Ver «Restaurar en otro dominio». | 1.0.63 | `backups-relocate.php`, `backups-relocate-interrupted.php` y, en Playground, `tests/playground/backups-relocate.sh` |
| **Extraer un sitio de la red como WordPress individual.** En la administración de la red (sólo un superadministrador, alcance de red explícito), «Extraer como WordPress individual» encola un trabajo del mismo motor que los respaldos completos (cola, fases, reanudación y verificación) que deja un paquete con el alcance explícito `extracted-site` en el manifiesto v3, cifrado y firmado sólo con una frase propia de esa extracción (nunca con la clave de la red; obligatoria si la red cifra sus respaldos). Lleva las tablas del sitio con su prefijo de la red (`wp_N_`) y `wp_N_users`/`wp_N_usermeta` sólo con sus usuarios: los miembros con todos sus datos y el hash de su contraseña; los superadministradores que no son miembros, ninguno por defecto (`managing`: sólo quien tiene el correo de administración del sitio; escribir o comentar no cuenta); los usuarios bloqueados en la red (`spam`/`deleted`) nunca como miembros; los autores sin cuenta, sólo con su nombre público. Sus roles (`wp_N_user_roles`), sus medios (`uploads/sites/N/` → `uploads/`), los plugins activos en el sitio y en la red, su tema y padre, mu-plugins (con aviso), idiomas y el núcleo por lista blanca: ningún archivo de configuración de la raíz ni drop-ins. Los ajustes de red de los plugins DIGITALÍSIMO activos en el sitio se materializan por lista blanca (las claves y cuentas de la red, sólo si se pide); el paquete sólo cuenta lo que no viaja y nombra los `sitemeta` de otros plugins, mu-plugins y drop-ins. Se restaura sólo en un WordPress individual, con la copia previa, la recuperación y el motor de reubicación (E1), que pasa el prefijo, las URL (también las de los medios en la red y `/files/`) y las rutas a las del destino; la configuración de Backups del destino, con sus credenciales, se conserva. El alcance `site` de la vía antigua `create_site()` sigue rechazado. REST `POST /sites/<id>/extract` y `wp digitalisimo-backups extract <id> --network`. | 1.0.63 | `backups-site-extract.php` y, en Playground, `tests/playground/backups-site-extract.sh` |
| **Un respaldo copiado a un destino remoto sigue restaurable desde su ZIP local (B1, defecto).** La fase «transfer» cambiaba el `destination` de la fila al proveedor: el respaldo desaparecía de «Restaurar» (y tampoco salía como «sin registro»), REST y WP-CLI lo daban por no restaurable aunque su ZIP siguiera en el almacén, «Descargar» iba al remoto y «Eliminar» borraba sólo la copia remota y dejaba el ZIP local huérfano. Ahora la fila es la del ZIP local (`destination` = `local`) y la copia remota va en `transfer_destination`, `transfer` y `remote`; las filas de 1.0.59 a 1.0.61 (proveedor en `destination`) y las anteriores (sin `transfer`) se leen igual. Mientras el ZIP local exista se restaura desde él (con la confianza de un respaldo registrado aquí), en la pantalla, en REST y en WP-CLI (`restorable`, y `copies` con la copia local y la remota y su estado); «Descargar» sirve el ZIP local si existe; «Eliminar» retira la copia remota verificada, el ZIP local y la fila, y si el destino no confirma no cambia nada. `copies` sólo lista las copias que existen (la local y la remota verificada o anterior sin identificador): una copia pendiente, fallida o cancelada va sólo en `transfer`, y `destination` de REST nombra el destino remoto sólo si esa copia existe. Una fila sin ZIP local y sin copia remota que exista (la copia falló y la retención de su automatización borró el ZIP) se rotula «Sin copias: …» y conserva «Eliminar», que retira la fila sin pedir nada al destino. Volver a 1.0.61 o antes desde `rollback/` lee las filas nuevas como locales (restaurables). | 1.0.63 | `backups-remote-copy.php` |
| **Avisos por correo (B7).** Pestaña «Avisos»: fallo de un respaldo, de su copia remota o de una restauración (activo por defecto) y éxito (opcional), al correo configurado o al de administración del sitio (en una red, el de la red; los ajustes van en `sitemeta`, y un subsitio no los cambia). Sólo avisa el fallo definitivo: un reintento con espera nunca envía correo. Un trabajo terminado queda marcado en su estado del almacén (`notice: pending`) y el aviso se reclama con el cerrojo de los trabajos antes de enviarse fuera de él (al final de cada tick y en el watchdog), así que ni dos procesos ni un proceso que muere después de terminar lo repiten o lo pierden; la copia previa de una restauración nunca avisa. La restauración avisa al terminar, al rechazar el paquete o al fallar (no por un error de quien la pide), con los ajustes de antes del SQL; una restauración interrumpida avisa cuando la operación siguiente aplica el diario. Ningún correo lleva una credencial, una clave de `wp-config.php` ni una ruta del servidor (`Digitalisimo_Backups_Notify::clean()`: también rutas con espacios, de Windows, con esquema como `file:` o `phar://` y listas de `open_basedir`); el detalle de una sentencia SQL fallida, que cita valores de las filas, no va, y lo que va entre comillas se tapa. `status` de REST y WP-CLI dice si están activos y si el correo es propio (nunca la dirección). Botón «Guardar y enviar un correo de prueba». | 1.0.63 | `backups-notify.php`, `backups-maintenance.php` |
| **Subir un respaldo desde el navegador o por REST, por fragmentos (B3).** Tarjeta «Subir un respaldo» y `POST /uploads`: cada sesión vive en el almacén privado (`incoming/<uuid>/`, `0700`/`0600`), nunca en `uploads` ni en una ruta servida. Los fragmentos son de como mucho 8 MiB y por debajo de `upload_max_filesize` y `post_max_size` (136 KB con un límite de 200 KB; con los 20 MB del hosting del propietario, 8 MiB); cada uno se anexa sólo en el byte que la sesión espera (si no, 409 con lo recibido y el cliente sigue desde ahí), nunca pasa del tamaño declarado y una escritura a medias se deshace. El navegador reintenta con espera y, tras recargar, elegir el mismo archivo continúa donde se quedó (su avance, desde la rama `backups/upload-progress`, en el panel de avance de la pantalla: ver «Pantalla» → «Subir e importar con el mismo panel»). Al terminar, el archivo pasa dentro de su sesión toda la validación de archivos no confiables de «Seguridad» (la de `verify`, con el plan «Origen → este sitio» y el informe de `wp-config.php`) y sólo entonces entra en el almacén con `rename()` y, desde la rama `backups/uploaded-in-list`, en la lista de respaldos con su fila «Subido» (ver la fila siguiente; hasta 1.0.77 entraba «sin registro» y pedía `RESTAURAR SIN FIRMA` salvo firma válida de una clave de este sitio); sólo un archivo hostil, alterado o con otro SHA-256 declarado se descarta: si el motivo no es el archivo (falta sitio para descifrarlo, la frase es equivocada, el servidor falla) la subida se conserva con su motivo en el estado, para volver a cerrarla o descartarla. Un `.dgbk` reserva al empezar, además de su tamaño, el sitio para descifrarlo. El cierre es idempotente y reanudable: repetirlo devuelve el mismo resultado y nunca duplica el archivo; mientras otro proceso la comprueba responde 202 y el navegador consulta el estado (la comprobación sigue aunque el proxy corte la conexión); si el proceso muere comprobándola, se reanuda al cerrarla otra vez, y tras tres cortes responde 504 y pide `wp digitalisimo-backups upload finish <id>`, que no tiene ese límite. Nunca toma el nombre de un archivo ni de una fila del historial. Un `.dgbk` cifrado con una clave que este sitio no tiene se acepta tras comprobar su cabecera (se comprueba entero al restaurarlo con su frase, o al subirlo si se escribe; una frase equivocada no descarta la subida); sin su frase queda en el almacén «sin registro», sin fila (revisión M5: «da su frase para agregarlo a la lista»). Capability y nonce propio (pantalla) o la autenticación de REST; sólo la cuenta que la empezó continúa o cierra una sesión desde la pantalla o REST (`wp … upload finish` cierra cualquiera), pero cualquier cuenta con la capability las ve y las descarta («Subidas sin terminar» en la tarjeta, `GET /uploads`, `wp digitalisimo-backups upload list\|cancel`); en una red, desde el sitio principal; tres subidas sin terminar por cuenta y diez en el sitio; caducan a las 24 h sin actividad (watchdog). La retención global nunca cuenta ni borra un archivo «sin registro» ni uno subido (ver «Almacenamiento local»). | 1.0.63 | `backups-upload.php`, `backups-upload-ui.mjs`, `backups-upload-cli.php`, `backups-upload-retention.php` |
| **Lo subido queda en la lista de respaldos, como uno hecho aquí (pedido del propietario, 2026-11-15).** «El respaldo que se sube debe quedar en el listado de respaldos ya cargado, como si se hubiera hecho ahí mismo […], y borrarse y todo igual.» Al cerrarse bien una subida (pantalla, `POST /uploads/<id>/finish` o `wp … upload finish`), después de toda la validación de archivos no confiables, que no cambia, el respaldo entra en el almacén **y** en el historial con su fila (`origin` = `uploaded`, `policy` = `uploaded`): la fecha de creación de su manifiesto, su tamaño, su SHA-256 exacto (calculado sobre los bytes validados), su tipo (completo o punto incremental, con el bloque `chain` de su manifiesto), su alcance (`installation`, `network` o `extracted-site`, el de su origen) y el bloque `upload` (cuándo, por qué vía, el nombre con que se subió, de qué dirección viene, si se verificó entero, su firma, si está firmado con una clave de este sitio, si es de este mismo sitio, el SHA-256 de su manifiesto y los avisos de la validación). Un `.dgbk` cifrado con una clave que este sitio no tiene y subido sin su frase **no** entra en la lista (sin descifrarlo no se sabe si es un completo o un punto incremental, ni de qué depende): queda en el almacén «sin registro», con su nombre, y el aviso propone «Agregar al listado» con su frase, que lo registra con su tipo y su cadena (revisión M5). Si después se vuelve a subir el mismo archivo (mismo SHA-256), con su frase o sin ella, no se guarda otra copia: se usa el suelto, con su nombre, que es el que nombran los puntos de su cadena (N4 de la verificación). Va arriba de la lista (es lo último que llegó al almacén) con la etiqueta discreta «Subido» (su origen en el título y en «⋯») y con todas las acciones de una fila: restaurar (también por partes), verificar, descargar, enviar a un destino, bloquear, traer al almacén y borrar; REST (`GET /backups`: `origin` y `uploaded`) y WP-CLI (`list`, columna `origin`) lo listan igual. **Confianza:** se restaura escribiendo `RESTAURAR`, sin la frase de sin firma, porque subirlo (una cuenta con la capability, o WP-CLI) ya fue el acto de aceptar su origen; sin una firma válida de una clave de este sitio sigue siendo `untrusted` para la validación de la restauración (entradas y guardián SQL estrictos, `vouched` = `uploaded`), y su fila está atada a su SHA-256: un archivo que cambia después en el almacén se rechaza (ver «Seguridad» → «Respaldos subidos»). «Restaurar sólo respaldos firmados» sigue bloqueando el subido sin firma, y la fila lo dice. **Sigue siendo de otro sitio** para H23, «Conservar mi acceso» y la reubicación (`keep_config_same_installation()` lo excluye aunque tenga fila). **No cambia:** «Último respaldo» (pantalla y `status.last_backup`) es el último de este sitio, no el subido; ninguna retención (la global ni la de una automatización) lo cuenta ni lo borra; el tope del historial cuenta aparte las filas subidas y agregadas (guarda las 100 más recientes hechas aquí y las 100 más recientes subidas o agregadas, más las bloqueadas y las bases de las que dependen), así que una subida nunca saca del historial la fila de un respaldo hecho aquí (revisión M3); al pasar de 100 subidas sale la más antigua de ellas y su archivo queda en el almacén «sin registro», y una fila subida o agregada que se quedó sin ninguna copia (su archivo se borró fuera de Backups y no tiene copia remota) sale en la siguiente retención, global o de una automatización (N3 de la verificación); la retención remota nunca borra su copia remota; «Respaldo reciente válido» sólo lo cuenta si es de este mismo sitio firmado con su clave (`upload.same_site`). **Cadenas (revisión M1):** un punto incremental subido busca su cadena por los nombres de su manifiesto. Si no tiene una firma válida de una clave de este sitio, su manifiesto lo escribió cualquiera: sólo se apoya en las filas que son **exactamente** el eslabón que nombra, por su identidad (`backup_id`, SHA-256 de su manifiesto y posición en la cadena: el bloque `chain` de una fila hecha aquí o de un punto subido, o el SHA-256 de manifiesto que se anotó al validar una base subida o agregada), nunca en otro archivo con ese nombre ni en un archivo suelto. Esa identidad no se adivina sin tener ya el respaldo: un incremental propio sin firma, descargado y vuelto a subir, se apoya otra vez en su base de aquí, la fija y se restaura (N1 de la verificación). Si su manifiesto sólo nombra un respaldo (de aquí o subido) sin su identidad exacta, ese respaldo **no** queda anclado (se borra con «Borrar» y la retención lo trata como siempre; N2) y el punto queda «Cadena incompleta»; si nombra un archivo que falta o que está suelto, también, y la fila dice cuáles («súbelos con ese mismo nombre» o agrégalos a la lista). Un incremental de este sitio firmado con su clave y vuelto a subir se apoya en su base y sus eslabones de aquí (y en los sueltos), como uno hecho aquí. La lista sólo ofrece «Restaurar» de un punto cuya cadena se verificó así, y restaurarlo sin ella responde `chain_incomplete`. Una red (o un sitio individual) subida a la otra clase de instalación se lista pero no se restaura aquí, con el motivo («No se restaura aquí»). El mismo contenido (SHA-256 y tamaño) que ya está en la lista no se duplica (`duplicate`). El cierre sigue siendo idempotente: si el proceso muere después de mover el archivo al almacén, cerrar otra vez termina la fila (`placing` en la sesión). **«Agregar al listado»** (Herramientas → «Restaurar un archivo suelto», `POST /backups/<archivo>/register`, `wp digitalisimo-backups register <archivo> --confirm=…`) pasa a la lista, con la misma validación completa, un archivo «sin registro» que ya estaba en el almacén (subido con 1.0.77 o antes, traído de un destino, importado de Backuply o copiado a mano); uno que no la pasa, o del mismo contenido que otro de la lista, se queda en el almacén como estaba. A diferencia de una subida, nadie sabe quién puso ese archivo en el almacén (revisión M2): pide escribir `AGREGAR SIN FIRMA` con el aviso «No sabemos quién puso este archivo en el almacén: agrégalo sólo si sabes de dónde viene» (basta `AGREGAR` si está firmado con una clave de este sitio), y esa confirmación es la que sustituye a la de restaurar. La fila queda con `origin` = `added` y la etiqueta «Agregado» (pantalla, REST y WP-CLI: «agregado a mano»), no «Subido». Un `.dgbk` de una clave que este sitio no tiene se agrega sólo con su frase (`register_secret`). Los sueltos no se registran solos al actualizar: nada en el almacén dice quién puso cada uno (las sesiones de subida se borran a las 24 h; uno copiado por FTP no deja rastro) y la validación de un archivo grande no cabe en una carga de página. **«Enviar a un destino»** («⋯» de la fila, `POST /backups/<archivo>/send`, `wp digitalisimo-backups destinations send <archivo> --to=<destino>`) copia a un destino remoto cualquier respaldo de la lista que aún no tenga copia remota (hecho aquí o subido), con el trabajo `send` (comprobación del SHA-256 de su fila, copia por tramos reanudable y verificada por el destino; un fallo o una cancelación retira lo que quedó a medias). La fila sólo se marca «en camino» cuando empieza la copia, con el trabajo que la hace (`transfer_job`): cancelar el envío en cualquier fase la deja como estaba y fallar dice «la copia falló»; en los dos casos se puede volver a enviar, y una marca «en camino» sin trabajo vivo (un proceso que murió) no bloquea (revisión M4). El SHA-256 completo del archivo se calcula una sola vez, al empezar, y tiene que ser el de su fila; antes de cada tramo de la copia se compara sólo su identidad barata (inodo, tamaño y fecha de modificación) con la de ese momento; y al terminar, el SHA-256 del recibo del destino (el que el destino comprobó sobre la copia remota) tiene que ser el de la fila: si el archivo cambia durante el envío, no sale o la copia se retira y no se registra (revisión B3, N5 de la verificación). Backuply y UpdraftPlus siguen su ruta de importación: el `.tar.gz` de Backuply subido va a `backuply/` del almacén y su conversión entra «sin registro» (es otro archivo, hecho por la importación, que también puede venir de la carpeta de Backuply o de un destino); «Agregar al listado» la pasa a la lista si se quiere. | rama `backups/uploaded-in-list` | `backups-uploaded-list.php`, `backups-uploaded-chain.php`, `backups-uploaded-review.php`, `backups-upload.php`, `backups-upload-retention.php`, `backups-upload-cli.php`, `backups-upload-ui.mjs`; en Playground con Chrome, `tests/playground/backups-uploaded-list.sh` |
| **Importar y restaurar los respaldos de Backuply (I9).** Los `.tar.gz` que ya hizo Backuply (su carpeta `wp-content/backuply/backups-*`, uno subido por fragmentos en «Subir un respaldo» o traído de un destino con `backuply fetch`) se convierten, como archivos no confiables y por el motor de trabajos (fases `unpack`, `scan`, `database`, `files` y `finish`, por tramos y reanudables), en un ZIP de Backups **sin firma** (`digitalisimo-backuply-<nombre>.zip`) que aparece en «Restaurar» como «sin registro» y se restaura con la restauración por pasos y la reubicación de E1 escribiendo `RESTAURAR SIN FIRMA`, también en otro dominio, otra ruta y otro prefijo (o, si se agrega al listado tras su validación escribiendo `AGREGAR SIN FIRMA`, como un respaldo «Agregado»). Nada del archivo se ejecuta ni se deserializa: cada cabecera del tar se comprueba (suma, tipo, tamaño, rutas sin `..`, absolutas, unidades, NUL ni barra invertida; enlaces duros y dispositivos se rechazan), las entradas y el tamaño quedan acotados, el JSON de información se lee con `json_decode()` y `wp-config.php` con `token_get_all()`. El `softsql.sql` (volcado al estilo de phpMyAdmin) pasa por un analizador propio al SQL del exportador (un INSERT por fila con columnas, cadenas de `sql_value()`); cada DROP y CREATE pasa ya por el guardián SQL, y al restaurar todo pasa otra vez. No se importan vistas, disparadores, eventos, rutinas ni claves foráneas (avisados en el manifiesto y en «Trabajos»), ni las claves de Backups del sitio de origen, ni `wp-content/backuply/`. Sólo respaldos completos: uno «sólo archivos» o «sólo base de datos» se rechaza diciéndolo. La pantalla muestra «Respaldos de Backuply» cuando detecta Backuply. Tras la revisión adversaria: los nombres reales de Backuply (`wp_midominio.com.mx_…`) no pasan por `sanitize_file_name()` (también en una red sin `tar` en `upload_filetypes`); una fila grande se traduce en una pasada sin copias, con un tope de dos quintos de la memoria libre y, si no cabe, el aviso de usar WP-CLI o el cron del sistema (nunca un error fatal con 64 MB); la descompresión sigue en su miembro gzip sin volver al principio; red reconocida también por sus tablas `blogs` y `site`; respaldos sin `wp-config.php` (encima de ABSPATH) aceptados con aviso; una muerte tras publicar no deja huérfanos; el tar se lee como `tar` y Python (marca de fin, `size` de PAX); y el guardián SQL (1.0.67) rechaza en cualquier archivo sin firma, también al restaurar, `CREATE TABLE … TABLE`, `… VALUES ROW()` y una clave foránea a otra base de datos. Tras la segunda revisión, la descompresión vigila el disco por bytes escritos y no pasa de 50 veces el tamaño del `.tar.gz` (una bomba de ceros para con un error claro y sin dejar nada). Ver «Importar respaldos de Backuply». | 1.0.68 | `backups-backuply-import.php` y, en Playground, `tests/playground/backups-backuply.sh` con Backuply 1.6.0 de wordpress.org |
| **Importar un WordPress de un respaldo de cuenta de Webuzo (pedido del propietario, 2026-11-18).** El `.tar.gz` completo de una cuenta que hace el panel (`<usuario>_backup_full[_auto]_remote_<fecha>.tar.gz`: `backuply-data/` y el home), del home de la cuenta, subido o traído de un destino, se analiza por tramos: qué WordPress trae (carpeta, dominio, versión, prefijo, red, su base y su tamaño). Con uno solo va solo; con varios, la persona elige cuál. El elegido se convierte en un ZIP sin firma que entra en la lista como «Importado» (como los de UpdraftPlus) y se restaura con la restauración por pasos. Sólo sus archivos y las tablas de su prefijo: nada de `backuply-data`, `ssl`, `.acme.sh`, el correo ni otro sitio, ni su `wp-config.php`. Un WordPress sin su base en el respaldo no se ofrece. Se reconoce solo aunque se suba como uno de Backuply, y al revés. Ver «Importar respaldos de cuenta de Webuzo». |
| **Hora fija en las automatizaciones.** Diaria, semanal y mensual pueden llevar una hora del sitio (`HH:MM`, en su zona horaria): la primera ejecución es la próxima vez que el reloj del sitio marca esa hora y, antes de cada ejecución, se realinea (WP-Cron suma el intervalo en UTC; el cambio de horario de verano o de zona horaria la desplazaría una hora). Si WP-Cron corre tarde (un sitio con poco tráfico), la siguiente sigue a la hora elegida del día que le toca: nunca se salta un día. Sin hora, como antes. Guardar una automatización ya no adelanta las demás (se conserva el evento de las que no cambiaron). Una automatización activa sin evento de WP-Cron (la «Completo mensual» que viene activa por defecto en un sitio donde nunca se guardó la pantalla, H8 del laboratorio) se programa al cargar WordPress, a su hora o a las 03:00 del sitio, sólo en el sitio principal de la red principal (en otra red de la misma instalación el respaldo completo fallaría cada vez) y sólo cuando el almacén privado se puede resolver (con WP-CLI o el cron del sistema sin `DOCUMENT_ROOT`, antes de abrir la pantalla o definir `DIGITALISIMO_BACKUPS_STORAGE_DIR`, espera en vez de fallar y avisar cada mes). `time` en `GET /automations` y en `wp … automation list`. | 1.0.63 | `backups-schedule-time.php`, `backups-default-schedule.php` |
| **Modo de mantenimiento durante la restauración (I8).** Desde el SQL hasta el final (también mientras se recupera la copia previa), `ABSPATH/.maintenance` hace que el sitio, o la red entera, responda «en mantenimiento». Se renueva cada minuto mientras avanzan el SQL, los archivos y, al revertir, la verificación de la copia previa (WordPress lo ignora a los 10 minutos), así que si el proceso muere el sitio vuelve solo; la operación siguiente lo retira con el diario y avisa por correo. Se retira siempre, también si la restauración falla. El `.maintenance` que traiga un respaldo nunca se restaura y uno que sea un enlace simbólico nunca se sigue. También en la restauración de UpdraftPlus. | 1.0.63 | `backups-maintenance.php` |
| **Informe de diferencias de `wp-config.php` (I10).** La restauración nunca escribe `wp-config.php`. `verify` (REST y WP-CLI, antes de confirmar), la subida, el resultado y el aviso de la restauración y su correo dicen qué constantes define el respaldo y este servidor no, cuáles sólo define este servidor y cuáles tienen otro valor (`wp_config`). Los dos archivos se leen con el tokenizador (sólo `define()`; nunca se ejecutan): un valor que no es un literal se informa como «expresión». Sólo se muestra el valor de las constantes conocidas de WordPress (límites, depuración, caché, cron, actualizaciones, direcciones, red y edición) que no son secretas ni rutas del servidor; de las demás (`DB_*` salvo `DB_CHARSET` y `DB_COLLATE`, cualquier nombre con `PASS`, `KEY`, `SALT`, `SECRET`, `TOKEN`, `AUTH`, `NONCE`, `LICENSE`…, y las de los plugins, que suelen llevar licencias o tokens con nombres cualesquiera), sólo que difieren; el correo sólo lleva los nombres. `wp … verify` muestra «Origen → este sitio» y las diferencias juntas (un respaldo de otro servidor suele traer las dos) y, con un respaldo incompatible, el motivo y nunca la reubicación. | 1.0.63 | `backups-config-diff.php`, `backups-cli-verify.php` |
| **Hallazgos del laboratorio Webuzo (H5 a H7).** H5: todo archivo del almacén es `0600` (antes `0644`; php-wasm, `0666`): el respaldo publicado (ZIP o DGBK, que llevan `wp-config.php` y la base de datos), el SQL y el ZIP del área de trabajo mientras se escriben, el DGBK sellado, el ZIP descifrado para restaurar, la copia previa, la verificación de una copia en la nube, los cerrojos y la protección del almacén; uno de una versión anterior se corrige en la operación siguiente. H6: Backups no reescribe un archivo que ya tiene el contenido correcto (ver «Archivos que Backups escribe fuera del almacén»). H7: la ayuda de `wp help digitalisimo-backups automation` y `… jobs` ya no muestra las marcas del comentario. | 1.0.63 | `backups-private-files.php`, `backups-no-rewrite.php`, `backups-cli-help.php` |
| **Pasos cortos dentro de la exportación, el empaquetado y la verificación (T2).** Para la pila del propietario (OpenLiteSpeed con 30 s y 64 MB, detrás de Cloudflare) sin WP-CLI ni cron del sistema. «database», «pack» y «verify» avanzan por tramos: cada uno trabaja hasta el fin del presupuesto del tick (la mitad de `max_execution_time`, entre 5 y 20 s, en la web), nunca más allá del límite real de la petición menos un margen (el `max_execution_time` leído antes de que el motor llame a `set_time_limit(0)`; `digitalisimo_backups_request_limit` para un proxy), se detiene antes si quedan menos de max(4 MB, 1/16 de `memory_limit`) libres (la exportación, sólo si ya casi no queda) y guarda su punto de control en el trabajo (`checkpoint.<fase>.resume`; el empaquetado y la verificación, al menos cada 5 s). Tras una muerte (tiempo o memoria agotados, proceso matado, recarga del servidor web) el tramo siguiente trunca lo escrito después del punto de control y sigue desde ahí; trabaja la mitad y vuelve a crecer al avanzar, y los intentos de una fase cuentan fallos seguidos sin avanzar, no tramos; las vueltas de «verify» a «pack» cuentan aparte y agotan sus 3 intentos. **Exportación:** cada tabla sale **entera de una sola instantánea** (InnoDB, bloqueo de lectura de las tablas no transaccionales o la transacción de SQLite), por lotes en el orden de la clave primaria: paginación por clave para enteros, decimales, binarios y texto, y por desplazamiento (exacto dentro de la instantánea) para ENUM, SET, FLOAT, DOUBLE, TIMESTAMP y otros tipos que no se comparan como se ordenan; el lote se adapta al tamaño de las filas y a la memoria libre. Entre tablas el tramo se cierra al vencer el presupuesto del tick; una tabla empezada sigue hasta el límite real de la petición y, si no termina, se descarta (el SQL se trunca a su comienzo) y se repite entera en el tramo siguiente; si no cabe en una petición entera tres veces, la fase falla nombrando la tabla y pidiendo WP-CLI o el cron del sistema. Así una tabla nunca mezcla dos instantáneas: una fila borrada y vuelta a crear entre tramos (un transitorio que caduca, con el mismo `option_name`) o un cambio de esquema a mitad (`dbDelta`) ya no dejan un SQL que no se importa. Coherencia: si toda la exportación cabe en un tramo (siempre en WP-CLI y en el cron del sistema por PHP CLI, que no tienen plazo) es la instantánea única de siempre; si no, entre tablas puede haber diferencias de segundos o minutos, el manifiesto lo declara (`database_consistency`: `transaction-per-table` o `lock-per-table`) y el respaldo queda «Completo con avisos». **Antes de empaquetarlo, el SQL se comprueba** por tablas y por tramos: sólo sentencias del exportador, cada INSERT con exactamente las columnas de su CREATE y un valor por cada una, la clave primaria entera estrictamente creciente y ningún valor repetido en una clave única (hasta 200 000 por índice y tabla, o lo que quepa en la reserva de memoria). Uno que no se importaría hace empezar la exportación de nuevo (a la tercera, falla con el motivo), y la verificación exige que el `database.sql` del ZIP sea ese SQL comprobado (su SHA-256). El SQL es idéntico byte a byte al del exportador de un paso, con las defensas de S4 (lo que quede en claro se cifra antes de cada tramo y cada fila pasa por `export_row()`). No se respaldan las tablas temporales de una restauración que murió a mitad (`<prefijo>dgbkr_*` y `<prefijo>dgbko_*`). La extracción de un sitio de la red (1.0.63) sigue exportando y empaquetando en un paso: su exportador elige las tablas del sitio y deja el informe que lee el empaquetado. **Empaquetado:** escritor ZIP propio de sólo añadir (`Digitalisimo_Backups_Zip_Writer`) en lugar de `ZipArchive::close()`, que escribe todo el archivo de una vez y no se puede partir: inventario por carpetas, con su cola y su lista de archivos en el área de trabajo (con `fsync`); cada entrada terminada se anota con su posición, CRC, tamaños y SHA-256; una entrada grande queda a medias entre tramos (deflate termina el tramo con un vaciado completo y el siguiente sigue con un compresor nuevo; el estado de CRC-32 y SHA-256 se guarda serializado o, en PHP 7.4, se reconstruye leyendo lo escrito), y lo ya escrito no se reescribe (sólo los 12 bytes de CRC y tamaños de la cabecera de la entrada abierta, al terminarla). Lo que ya viene comprimido (JPEG, PNG, WebP, MP4, ZIP, fuentes…) y lo de 2 GiB o más se guarda sin comprimir; Zip64 sólo cuando hace falta. Las carpetas de código (raíz, `wp-admin`, `wp-includes`, `plugins`, `themes` y `mu-plugins`) anotan su fecha al inventariarse: si alguna cambió al terminar la escritura (el actualizador de WordPress crea `.maintenance` en la raíz y reemplaza la carpeta del plugin) o le falta un archivo, se empaqueta otra vez desde el inventario; si sigue cambiando, el respaldo queda «Completo con avisos» y nombra las carpetas. Un archivo que desaparece fuera de ellas (uploads, cachés) se omite con un aviso visible; uno obligatorio hace fallar la fase. Una entrada a medias cuyo archivo cambió (tamaño, fechas de modificación y de cambio, o inodo) vuelve a empezar; tras dos vueltas (un `debug.log` al que escribe cada petición) se copia de corrido en un tramo, y si dos peticiones mueren copiándola la fase falla nombrando el archivo. El manifiesto v3 se escribe por partes desde la lista de entradas (los mismos bytes que `wp_json_encode( …, JSON_PRETTY_PRINT )`, con `packer: digitalisimo-zip/1` y, si los hay, los avisos en `notices`) y su firma se calcula a la vez (la misma que `sodium_crypto_auth`). **Verificación por tramos:** estructura con ZipArchive (CHECKCONS), número de entradas y firma; después cada entrada contra su CRC, sus tamaños y su SHA-256 (las de 256 MB o más, por partes y retomables, descomprimiendo de 4 KB comprimidos en 4 KB para que la memoria quede acotada aunque los datos se compriman mucho). El manifiesto se comprueba siempre como lo hará la restauración por pasos (firma y esquema estricto, leídos por partes con memoria constante), así que «verificado» prueba que la restauración podrá leerlo en ese servidor, sea cual sea su tamaño (hasta la integración con la restauración por pasos se decodificaba entero si cabía y, si no, el respaldo quedaba «Completo con avisos» con la memoria que necesitaría). Al registrar el respaldo, un manifiesto de más de 1 MB se lee por partes. El sellado DGBK sigue al final de «verify». **Avisos visibles:** lo que cambia lo que es el respaldo (varias instantáneas, archivos desaparecidos, código que cambió) deja el trabajo en «Completo con avisos» con el texto en la tarjeta de trabajos y en la barra de progreso; la fila del historial guarda la coherencia de la base (`consistency`) y los avisos (`notices`), que se ven en el historial (insignia «Con avisos»), en la lista de restauración, en REST y en WP-CLI (`create` los imprime como `Warning:`, también con `--porcelain`, y `list` tiene la columna `notices`). Mismo motor para la pantalla, WP-Cron, `POST /jobs/tick` y WP-CLI. El formato es el de siempre: lo restauran sin cambios el código actual y el publicado de 1.0.58, 1.0.60, 1.0.61 y 1.0.62, también con Zip64, cifrado y avisos en el manifiesto. | 1.0.64 | `backups-steps.php`, `backups-steps-review.php`, `backups-steps-compat.php` y, en Playground, `tests/playground/backups-steps.sh` |
| **PHP 7.4, el mínimo que declaraba el plugin (hasta el 2026-12-04; desde entonces el mínimo de todos los plugins y del tema es PHP 8.0).** Dos fallos que sólo aparecían en PHP 7.4 (publicados en 1.0.62 y 1.0.63). (1) `strpos()` con una aguja vacía devuelve `false` en PHP 7.4 y `0` en PHP 8: en una conexión de Amazon S3 o S3 compatible sin carpeta (prefijo `''`, la raíz del bucket) `own_key()` rechazaba todo recibo («La copia remota no está en el bucket y la carpeta de esta conexión…»), así que cada subida fallaba de forma permanente al verificarse y las copias no se podían descargar, consultar ni borrar. El mismo patrón con `$table_prefix = ''` (WordPress lo admite): el respaldo de un sitio no cambiaba el prefijo de origen por `wp_` y la extracción del sitio principal de una red no llevaba tablas (`site_tables()`, `global_plugin_tables()`). Los prefijos se comparan ahora con `strncmp()`, que acepta el prefijo vacío en cualquier versión sin depender de los polyfills de WordPress. (2) La prueba del modo de mantenimiento simula la muerte con `exit` y ejecuta «la operación siguiente» en una función de cierre de la misma petición: PHP 8 destruye las variables locales al ejecutar `exit`, PHP 7.4 no, y el bloqueo de operaciones de `service_restore()` seguía tomado. En producción esa operación es otra petición, cuando PHP o el sistema ya cerraron los descriptores de la que murió: el producto no cambia y la prueba cierra ese descriptor como lo haría el final de la petición. Revisado el resto del plugin en PHP 7.4: ninguna función, clase ni constante de PHP 8 sin protección (sólo `fsync()`, tras `function_exists()`), sin errores de sintaxis ni de compilación, comparaciones e `in_array()` estrictos; `parse_url()` sólo difiere con una consulta o un fragmento vacíos (`https://h/dav?`), que los validadores de WebDAV y S3 descartan al reconstruir la URL. La batería de Backups del workflow pasa en PHP 7.4, 8.2 y 8.5 (php-wasm). | 1.0.64 | `backups-destinations.php`, `backups-maintenance.php`, `backups-integrity.php`, `backups-site-extract.php` |
| **Destinos, segunda tanda: retención en el remoto, «sólo en el remoto», SFTP sin la extensión ssh2 y el catálogo anterior de servidores (B6, I4, I5 e I7 frente a Backuply).** **B6:** la retención que retira un respaldo (la de su automatización o la global de los manuales) borra también su copia remota, pero sólo la que registró este sitio: fila creada aquí por el motor de trabajos, de origen distinto de `imported`, copia verificada con su recibo y el SHA-256 del recibo igual al de la fila; nunca lista el destino para borrar y nunca toca un respaldo bloqueado. Con el cerrojo del historial sólo se anota; el borrado ocurre fuera, en el tick, en los siguientes y en el vigilante horario, con esperas de 20 s como máximo; un fallo pasajero se reintenta (5 min a 6 h) y uno permanente (conexión eliminada, credenciales) queda a la vista y vuelve a intentarse con la siguiente retención. La fila queda «la retención borró la copia en …» (`transfer` = `pruned`). **I4:** «Sólo en el remoto» en el respaldo manual (pantalla, REST `remote_only`, WP-CLI `--remote-only`) y en cada automatización: el ZIP local se borra en cuanto la copia remota está verificada, con el aviso de que restaurar exige traerla antes (`fetch`); si la copia remota falla, el ZIP se queda. **I5:** SFTP sin la extensión ssh2 con phpseclib 3.0.58 incluido con prefijo propio (`DigitalisimoBackups\Vendor\`, también sus constantes globales), elegido solo si la extensión falta o no puede con la conexión; huella SHA-256 y SHA-1 siempre, y si la clave negociada no está fijada prueba los demás tipos de clave del servidor; clave privada OpenSSH, PEM o PuTTY, también con frase (se abre una vez al guardar y queda sin frase dentro del almacén cifrado de S4); la clave pública se calcula si falta; memoria acotada (72 MiB con `memory_limit=64M`, pico de 12 MiB) y cancelación entre paquetes sin dejar el temporal. **I7:** las conexiones con nombre existen desde 1.0.62; ahora el catálogo «Servidores creados» de versiones anteriores (con «Editar» y «Eliminar» deshabilitados) se retira y lo que tuviera pasa a conexiones con nombre, sin perder ninguna. Además, la retención global desempata por el orden del historial los respaldos con la misma fecha (varios en el mismo segundo). **Revisión adversaria:** el cliente incluido ya no negocia los cifrados que activan la reconexión automática de phpseclib ni los algoritmos heredados, no reconecta solo y vuelve a comprobar la clave del servidor tras el login y antes de cada operación (un atacante en medio recibía la contraseña o el respaldo, H1); la clave privada nunca va sin cifrar al disco (H6); la frase equivocada y los `.ppk` se tratan al guardar (H7, H8); la retención remota vuelve a comprobar el bloqueo con el cerrojo del historial justo antes de cada borrado (H2), sólo borra filas con la identidad de esta instalación (H3) y con los dos SHA-256 (H4), y nunca mientras se trae la copia al almacén (H5); sin OpenSSL, aviso y sin respaldos grandes por el cliente incluido (P2). **H20 del ensayo E3** (45–55 s para 183–198 MB en un solo tick, y una muerte a mitad volvía a subirlo todo): la transferencia SFTP va por tramos con los dos motores; cada tick sube hasta el plazo de su tramo desde el tamaño que el servidor ya tiene del temporal, la verificación compara bloque a bloque también por tramos y sólo al final se comprueba el tamaño y se renombra. | 1.0.71 | `backups-remote-retention.php`, `backups-sftp-phpseclib.php`, `backups-sftp-keys.php` |
| **Restaurar desde un destino remoto (B1b).** «Traer al almacén» (historial, pantalla, `POST /backups/<archivo>/fetch`, `wp digitalisimo-backups destinations fetch`) es un trabajo `fetch` del motor de trabajos (cola, fases con punto de control, arrendamiento, latido, reintentos, cancelación y avance por los ticks de la pantalla, WP-Cron, REST y WP-CLI), no una petición larga: descarga por fragmentos con `Range` (8 MiB por defecto, adaptativo entre 64 KiB y 32 MiB, filtro `digitalisimo_backups_fetch_chunk`) al área privada del trabajo, siempre desde lo que ya está en disco, así que un corte de red, una muerte del proceso o el fin del tramo se reanudan donde quedó (sin gastar un intento si hubo avance). Un fragmento sólo se anexa si es exactamente el pedido (`206` con `Content-Range` desde ese byte y ese largo; un servidor que ignora el rango a mitad es un error permanente). Al terminar, el tamaño y el SHA-256 del historial; una copia alterada no entra en el almacén y el trabajo falla sin reintentos. Después se restaura con la restauración por pasos de 1.0.64; `wp digitalisimo-backups restore <archivo> --from=<destino>` hace las dos cosas. Contrato: `ranged()` y `get_range()` en S3 y compatibles, WebDAV, Dropbox, pCloud, Google Drive, OneDrive y SFTP (`fseek`, bloques de 1 MiB); FTP descarga entero en un paso. Tras la revisión adversaria: una muerte del proceso con bytes nuevos en disco no gasta un intento (sólo cuentan las muertes seguidas sin avance) y el tramo siguiente empieza con la mitad del fragmento; ninguna petición de un fragmento espera más de lo que le queda al tramo (como mucho 120 s, al menos 5); nunca se escribe más de lo pedido, ni desde el byte 0 (como mucho el tamaño que listó el destino: cURL deja de escribir al pasarlo, la API de WordPress usa `limit_response_size` y FTP corta el `RETR` y borra lo recibido); un `Content-Range` con otro total es un archivo que cambió; `restore --from` siempre trae del destino; traer otra vez lo que ya está (mismo tamaño y SHA-256) no lo duplica, y si el proceso muere justo después de colocarlo, el reintento lo reconoce; una fila sin SHA-256 se trae como «sin registro» con la validación de archivo no confiable; la extensión sale del contenido; lo traído «sin registro» que nadie usa se borra del almacén a los 7 días (filtro `digitalisimo_backups_fetched_keep_days`; sigue en el destino), y traerlo otra vez renueva el plazo; ese registro (`digitalisimo_backups_fetched`) es de este almacén y, como el historial, viaja en el diario de la restauración y vuelve tras el SQL. | 1.0.69 | `backups-remote-restore.php`, `backups-remote-review.php`, `backups-remote-net.php` |
| **Listar y sincronizar los respaldos de un destino, también los de otro sitio (B2, I13).** «Respaldos en los destinos remotos» dentro de «Restaurar», `GET /destinations/<id>/backups`, `POST`/`GET /destinations/sync`, `wp digitalisimo-backups sync [<destino>]` y `wp digitalisimo-backups destinations backups <destino>` listan con el `list()` del contrato, sin descargar, sólo los respaldos de DIGITALÍSIMO (ni temporales `.part-`, ni la prueba de conexión, ni otros archivos): nombre, tamaño, el sitio y la fecha que dice su nombre (una pista), si este sitio lo registró (`registered`, `local`) o es `importable` (de otro sitio que comparte el destino o sin fila, sin verificar). La sincronización guarda un índice (`digitalisimo_backups_remote_index`, de la red en Multisite) sin rutas, identificadores remotos ni secretos, destino a destino y con el tiempo que le queda a la petición (los destinos que no caben quedan en `pending`); `registered` y `local` se recalculan al leerlo; traer un archivo vuelve a listar el destino. Un respaldo importable se trae con el mismo trabajo `fetch` (`POST /destinations/<id>/backups/<nombre>/fetch`, «Traer al almacén» de la lista, `destinations fetch --from`) y pasa toda la validación de archivos no confiables de la subida (B3): firma, descifrado completo de un `.dgbk` con una clave de este sitio, entradas, CRC y SHA-256 contra el manifiesto y el SQL en seco. Un archivo hostil se descarta sin llegar al almacén; uno válido entra «sin registro» (nunca en el historial) y pide `RESTAURAR SIN FIRMA` salvo firma válida de una clave de este sitio; «Agregar al listado» lo pasa a la lista escribiendo `AGREGAR SIN FIRMA` (ver «Lo subido queda en la lista»). En una red, traer pide el alcance de red. | 1.0.69 | `backups-remote-restore.php` |
| **Exclusiones por defecto (B8).** El respaldo completo ya no lleva las carpetas de otros plugins de respaldo (en wp-content: `backuply`, `updraft`, `ai1wm-backups`, `backup-migration` y `backup-migration-<aleatorio>`, `backups-dup-lite`, `backups-dup-pro`, `wpvividbackups`; en los medios: `uploads/backwpup-*` y `uploads/backupbuddy_backups`), la caché de páginas (`wp-content/cache`) ni los registros (`*.log` y `error_log`, sin distinguir mayúsculas) fuera del código: en wp-admin, wp-includes, plugins, temas y mu-plugins un `.log` puede ser parte del código y entra. Vale para el empaquetado por tramos y el de un paso; el manifiesto lo declara en `excluded` (las versiones anteriores lo ignoran). Una regla de carpeta sólo coincide con carpetas (nunca con `object-cache.php` ni otro archivo de ese nombre) y una regla de archivo nunca excluye código (`.php`, `.phtml`, `.phar`…). El filtro `digitalisimo_backups_default_exclusions` sólo puede QUITAR reglas de la lista (`__return_empty_array` lo incluye todo); lo que añada se ignora. Por eso la restauración, que nunca retira lo que la lista fija excluye, nunca borra algo que el respaldo dejó fuera. | 1.0.69 | `backups-default-exclusions.php` |
| **Otros sitios dentro de la carpeta y espacio antes de respaldar** (caso real del 2026-12-03: la cuenta de un sitio de ~250 MB hacía respaldos de 5,2 GB porque su carpeta tenía otros diez WordPress, cada uno con su wp-config.php y su dominio, y una carpeta vieja de 1,1 GB; la cuenta llegó a 29 GB). El respaldo completo deja fuera, a cualquier profundidad, cada subcarpeta que es otra instalación de WordPress (su propio wp-config.php que configura un WordPress, o wp-load.php con wp-includes/); nunca la raíz ni wp-admin, wp-includes, wp-content, plugins, mu-plugins, temas o medios de este sitio. El manifiesto (`other_sites`) y el historial las nombran y la pantalla lo dice en llano («Se dejaron fuera N carpetas porque son otros sitios: /tienda, /blog…»); «Ajustes → Espacio y qué se respalda» tiene «Incluir otros sitios que están dentro de esta carpeta» (apagado). La restauración nunca toca esas carpetas: no las recorre y, con un respaldo de antes que las traía, tampoco escribe encima de ellas. Antes de crear un respaldo (manual, automatización o antes de actualizar) se estima lo que ocupará y, si no cabe con holgura (1,2 × lo estimado + 500 MB) en el disco del almacén o en la cuota que diga el hosting, no se crea y el trabajo falla con el motivo, que también llega por el aviso de fallos; sin poder medir (`disk_free_space()` deshabilitado) no se bloquea y se avisa. «Ajustes» dice cuánto ocuparían los respaldos que se guardan frente a lo libre. | 1.0.93 | `backups-other-sites.php` |
| **Hallazgos del ensayo real E2** (restaurar en otro servidor y otro dominio en el hosting del propietario: Webuzo con OpenLiteSpeed, `memory_limit=64M`, 30 s). **H9:** SFTP copia por bloques de 1 MiB en las dos direcciones (subida, verificación y descarga), con la memoria acotada sea cual sea el respaldo y lo copiado comparado con el tamaño esperado (una descarga que se corta a mitad ya no se acepta); antes `stream_copy_to_stream()` mapeaba el ZIP entero y se lo daba de una vez a libssh2: con 64 MB ningún respaldo llegaba al SFTP desde la pantalla (el proceso moría por el límite duro del hosting). Revisados los demás destinos: FTP, Dropbox, S3, Google Drive y OneDrive ya van por fragmentos y WebDAV y pCloud en streaming con cURL; sin cURL, la API de WordPress recibe el cuerpo entero y ahora un archivo que no cabe en un cuarto de la memoria libre se rechaza con un mensaje claro antes de leerlo (antes, hasta 32 MB). **H10:** restaurar un respaldo de otro servidor conserva el registro del almacén privado de éste (`digitalisimo_backups_private_storage`; en una red, en `sitemeta`): el de aquí se escribe en la tabla temporal antes del cambio de tablas, así que ninguna muerte deja en la base el del otro servidor (revisión C1: en un clon de la misma cuenta su carpeta existe aquí), y además lo reponen `after_restore_sql()`, lo primero, y el diario. Backups sigue usando su carpeta y la copia previa sigue visible y restaurable (antes apuntaba a la carpeta del origen, con la raíz de aquí que dejaba la reubicación, y quedaba inservible). Un registro cuya carpeta no existe aquí cede a la carpeta de esta instalación, y si la de esta instalación tiene el diario de una restauración suya interrumpida, ésa manda aunque la otra exista (sin `DOCUMENT_ROOT`, en WP-CLI o el cron del sistema, el registro se usa como antes). La carpeta de esta instalación nunca queda dentro de la raíz pública de otro sitio (revisión C6): si junto a la raíz pública hay otra (un dominio adicional en `public_html/<dominio>`), sube hasta una que no lo sea y, si no la hay, pide `DIGITALISIMO_BACKUPS_STORAGE_DIR`. Ninguna otra opción de Backups guarda rutas del servidor. **H16:** «Descargar» (de la copia local o de la remota) cierra los búferes de salida, anuncia `Content-Length` y envía bloques de 1 MiB: un respaldo mayor que `memory_limit` se descarga (antes `readfile()` con `output_buffering=On`, el del hosting, lo acumulaba entero: error 500; y lo que se hubiera impreso antes iba al principio del archivo). Con un búfer de otro plugin que no se puede quitar: si es el único, se vacía antes y recibe un bloque cada vez; si hay otro debajo o no se puede vaciar, la descarga no empieza y lo dice (revisiones C2 y C3: antes se acumulaba en el de abajo o salía dañada en silencio). Si el navegador corta, el envío termina y el temporal de una copia remota se borra, y los `.download-*` y `*.part-*` que dejara un proceso muerto se retiran en la operación siguiente pasadas 6 horas (C5). REST y WP-CLI no tienen descarga (ver «Pendiente»). **H11:** una ruta del servidor dentro de una URL `file://` que es el valor entero (el directorio aprobado de descargas de WooCommerce, `wc_product_download_directories.url`) se reubica; dentro de un texto, no. **H12:** la huella SFTP que no coincide dice el tipo de clave que negoció la extensión ssh2 (con libssh2 en EL9, ECDSA aunque el servidor tenga ED25519), su SHA-1 como la muestra `ssh-keygen -E sha1` (`SHA1:…`) y con dos puntos, y cómo comprobarla por un canal independiente; el campo acepta `SHA1:…` y varias huellas (las líneas de `ssh-keygen -l` tal cual) y vale la de la clave que presente el servidor. **H13:** «Probar conexión» sin JavaScript prueba y no guarda. **H14:** los `.part-*` de intentos que murieron sin limpiar se retiran al terminar bien la transferencia o al abandonarla. **H15:** «Eliminar» de «Archivos del almacén sin registro» acepta un paquete `extracted-site-*` suelto, con las mismas validaciones. **H17:** cada operación y la pantalla «Restaurar» dejan en `0600` cualquier archivo del almacén que una versión anterior dejó en `0644`. **H18 (fase B):** si la restauración la termina otro proceso (WP-Cron, otra pestaña, WP-CLI), el tick de la pestaña que la seguía recibe el estado final de esa restauración (sólo ella) en vez de un 403 que `manual-progress.js` reintentaba cada 30 s sin fin: completo con la sesión de quien gestiona Backups; sin ella, sólo con el testigo de la cookie de esa pestaña (no el de la URL, que lleva también el tick de WP-Cron), durante 15 minutos tras terminar y con un texto general, sin el error ni el archivo (revisión C4). | 1.0.65 | `backups-memory-64m.php`, `backups-e2-findings.php`, `backups-storage-clone.php`, `tests/playground/backups-e2fix.sh` |
| **Otra instalación de WordPress con un prefijo anidado en la misma base** (`wp_` y `wp_dev_`): sus tablas ya no se respaldan como propias ni se restauran encima, y la restauración lo avisa (defecto de 1.0.64 y anteriores, que respaldaban todas las tablas que empezaban por el prefijo). | 1.0.65 | `backups-restore-neighbors.php` |
| **Migración en un clic entre servidores y dominios, con staging y deshacer.** En el origen, Backups → Migrar → «Generar clave de migración» crea una clave de un solo uso que caduca (1 a 72 h, 24 por defecto), se revoca y se muestra una sola vez; en el destino (un WordPress recién instalado o un sitio que se reemplaza) se pega en «Migrar desde otro sitio» y basta un clic. El destino tira del origen por REST, autorizado por la clave en la cabecera `X-Digitalisimo-Migration` (nunca en la URL): el origen crea el paquete con su motor de trabajos (un respaldo completo en DGBK, con el manifiesto firmado, cifrado con una clave que sale de la clave de migración y nunca viaja), el destino lo descarga por fragmentos con `Range` y se reanuda tras un corte o una muerte, comprueba tamaño, SHA-256, cabecera, descifrado y firma, y lo restaura con la copia previa bloqueada y la reescritura de direcciones, rutas y prefijo de «Restaurar en otro dominio» (el destino conserva su dirección). «Deshacer la migración» restaura esa copia previa en un clic; el origen nunca cambia y su clave queda usada. Individual → individual y red → red del mismo tipo, con un mensaje antes de descargar si el `wp-config.php` del destino no declara la red. En la base de datos sólo queda la huella de la credencial; límite de intentos por clave (5), sin límite global que un anónimo pueda agotar; HTTPS y sólo sitios públicos salvo el laboratorio («Permitir HTTP y direcciones internas»); registro de cada uso; avance en «Trabajos». Pantalla, REST y WP-CLI (`wp digitalisimo-backups migrate --from-key-file=…`) sobre `Digitalisimo_Backups_Service`. Staging: la misma migración hacia una copia de pruebas y, para publicarla, en sentido contrario. | 1.0.66 | `backups-migrate.php`, `backups-migrate-surfaces.php` y, en Playground, `tests/playground/backups-migrate.sh` |
| **PHP 7.4 en la CI y muerte por memoria en PHP 7.4.** *Retirado el 2026-12-04: la CI ya no tiene el trabajo «PHP 7.4» y el mínimo que declaran los plugins y el tema pasó a PHP 8.0; lo que sigue queda como historial.* `validate.yml` y `release.yml` tenían un trabajo «PHP 7.4» (el mínimo que declaraban los plugins y el tema): la sintaxis de los ocho paquetes con PHP 7.4 y las pruebas PHP de «Probar la suite» con PHP 7.4, que `scripts/ci-php-suite.mjs` lee del propio workflow sin copiar la lista; la publicación espera a que pase y `repo-hygiene.mjs` lo exige en los dos. Corren todas las pruebas PHP de la lista (357 con Backups 1.0.66) y las dos de Node que lanzan PHP (las que leen `PHP_BIN`). Los dos workflows traen `origin/main` antes de la higiene, que compara la lista de pendientes con la de main. Con `d3ac3fa8` fallaban 150 en 7.4, casi todas por el arnés: reflexión sin `setAccessible()`, `str_contains()` sin el polyfill de WordPress, `token_get_all()` y `(string)` de tipos como en PHP 8. Se arreglaron en las pruebas con `tests/fixtures/php74.php` (los polyfills de `compat.php` de `wp-compat.php` y `digi_test_accessible()`, que llama a `setAccessible()` sólo antes de PHP 8.1, porque 8.5 la declara obsoleta), sin tocar el producto. `elements-loop-filter-parse.php` exige en 7.4 el aviso que PHP 8 convirtió en `TypeError`. En `scripts/ci-php74-pendientes.txt` queda sólo `tools-php-guard.php`, con su causa. Es un límite de PHP 7.4 en Tools, no del arnés: tras agotar la memoria no hay cierre, y el guardián no apaga el fragmento que la agotó al cargarse. Un marcador en la carpeta temporal se descartó en la revisión: la carpeta es predecible entre cuentas, y un `SIGTERM` apagaría fragmentos sanos. Cada pendiente lleva su causa y debe seguir fallando; la que ya pase hace fallar el trabajo. La higiene exige además que la lista no crezca respecto de la de `origin/main`. La sintaxis 7.4 omite sólo los `bootstrap80.php` de los polyfills de Symfony que trae Elementor, que su `bootstrap.php` carga únicamente con PHP 8. **Memoria agotada en PHP 7.4:** el gestor de memoria de PHP 7.4 (7.4.33 de deb.sury.org, el repositorio del que setup-php instala PHP en Ubuntu) imprime el error y termina el proceso con código 1 sin funciones de cierre, destructores ni registro de errores (con `E_USER_ERROR` o el tiempo agotado sí las ejecuta); ningún código PHP puede anotar esa muerte, así que el apagado del motor de trabajos no la ve (en PHP 8 sí: error fatal del paso, sin esperar al detector). El producto ya la cubre: el kernel suelta el cerrojo del proceso muerto, el detector la reconoce como interrupción del paso («reinicio, memoria agotada o límite del hosting»), descarta el SQL parcial, cuenta el intento y el trabajo termina. `backups-job-kill.php` pregunta al motor si ejecuta el cierre tras agotar la memoria (no a la versión ni al producto) y exige una vía u otra. Revisión de PHP 8 en los ocho paquetes: sin sintaxis ni tipos de PHP 8 (`php -l` con 7.4 y búsqueda de `mixed`, `never`, `readonly`, `enum`, clases de PHP 8 y atributos con código en la misma línea, que PHP 7.4 tomaría por comentario); funciones de PHP 8 sólo `str_contains()`, `str_starts_with()` y `str_ends_with()` en módulos de Elements (WordPress 6.8 las trae en `compat.php`), `fsync()` tras `function_exists()` y las de la copia de Elementor con sus polyfills de Symfony. Fallos de comportamiento con `strpos()` y una aguja vacía (`0` en PHP 8, `false` y aviso en PHP 7.4), corregidos en Migración (`class-legacy-rules.php`) y en Elements (`class-visibility-rules.php`). La regla «buscador» sin buscador elegido no aceptaba ninguna referencia, y «texto en la URL» vacío no aceptaba ninguna URL; ahora las dos lo hacen en cualquier versión. | CI de `v2026.11.10.470` (sin cambiar Backups) | `backups-job-kill.php`, `repo-hygiene.mjs`, `elements-legacy-visibility.php`, `elements-visitor-content.php` |
| **Respaldo antes de actualizar (I1).** Antes de actualizar WordPress, un plugin o un tema, en las actualizaciones manuales y en las automáticas, hay un respaldo completo reciente y válido o se crea uno con la cola de «Trabajos» (ver «Respaldo antes de actualizar»). Las automáticas se retienen sin bloquear la petición (el filtro sólo encola) y vuelven a lanzarse cuando el respaldo termina; si falla, quedan pospuestas y el correo de Backups lo dice. Las manuales esperan el respaldo en la pantalla y, si falla, preguntan; sin JavaScript se rechazan con el motivo y en WP-CLI el respaldo corre en el mismo proceso. Ajuste por tipo (`all`, `auto`, `off`; desde el 2026-12-03 viene en `off` en los tres y se prende en Ajustes) y antigüedad máxima; pantalla, REST y WP-CLI; en una red, ajustes en `sitemeta` y respaldo de la red entera desde el sitio principal. | 1.0.70 | `backups-pre-update.php`, `backups-pre-update-ui.mjs` |
| **La restauración conserva la configuración de Backups de este sitio (H23 del ensayo E4).** Restaurar el respaldo de otra instalación (traído de un destino remoto o subido: sin fila en el historial de aquí, o con otra identidad) ya no reemplaza la configuración de Backups de este sitio con la del respaldo: siguen los ajustes y destinos, las conexiones con nombre y sus credenciales (cifradas con las claves de este servidor y atadas a sus conexiones, sin mezclarse con las del origen), el catálogo de servidores, las automatizaciones (y sus eventos de WP-Cron: los del origen se retiran), los avisos, el respaldo antes de actualizar y el índice de los destinos. Viaja en el diario de la restauración (`config_kept`) y vuelve tras el SQL, también si el proceso muere. Un sitio sin configuración propia (una instalación nueva donde se recupera un sitio perdido) recibe la del respaldo, y un respaldo de esta misma instalación devuelve la de su momento, como hasta ahora (S4). Lo que el respaldo traía y no se aplicó queda pendiente con un aviso persistente (escritorio, tarjeta de Backups, `GET /restore-config`, `wp digitalisimo-backups restore-config`): «Aplicar la del respaldo» (sus automatizaciones en pausa, también las de serie si el respaldo no traía las suyas) o «Descartar», guardado cifrado entero y sin perderse si el proceso muere antes de retirar el diario; y tras cualquier restauración sin automatizaciones activas, el aviso lo dice. | 1.0.73 | `backups-restore-keeps-config.php`, `backups-restore-pending-config.php` |
| **Hallazgos del ensayo E4 (H22, H25).** H22: cuando la retención remota borra la copia de un respaldo que ya no tiene ZIP en el almacén («sólo en el remoto», o retirado por la retención local), su fila sale del historial en vez de quedarse para siempre como «Sin copias» (con una automatización diaria el historial crecía sin fin). H25: `wp digitalisimo-backups status` en formato tabla da el campo `restore` (estado y aviso) y cualquier otro campo compuesto en texto legible, sin «Array to string conversion». Y en una migración, el destino ya no dice «otra operación ocupa el almacén del origen» cuando quien lo tiene es el propio trabajo del paquete (otra petición o WP-Cron con su arrendamiento vivo): el paquete avanza. | 1.0.73 | `backups-remote-retention.php`, `backups-e4-findings.php` |
| **Pantalla simple, como Backuply («interfaz simple»).** Cuatro pestañas: «Respaldos» (estado del último respaldo y del próximo, «Respaldar ahora» y la lista con Restaurar, Descargar y Borrar en cada fila; Bloquear, Traer al almacén y los detalles en «⋯»; restaurar en un panel bajo la fila escribiendo `RESTAURAR`), «Ajustes» (programación de la automatización principal, avisos por correo, antes de actualizar y, plegado, cifrado y firma), «Destinos» (la lista y un solo formulario al pedirlo) y «Herramientas» (todo lo demás, plegado). Una sola franja de avisos. Las pestañas de antes (`servers`, `security`, `notifications`, `migrate`) abren su sitio nuevo; formularios, acciones, nonces, REST, WP-CLI y opciones no cambian. La principal cabe en 1 000 px con ≤ 150 palabras visibles y ningún texto visible pasa de 140 caracteres (ver «Pantalla»). | 1.0.74 | `backups-simple-screen.php`, `backups-simple-screen-chrome.mjs` y `backups-screen-ui.mjs` (fallan con `dede88f9`) |
| **Hallazgos del ensayo E5 (H26, H27).** H26: el aviso de la configuración del respaldo pendiente concuerda en número («1 automatización … que no se aplicó») y cuenta las automatizaciones como «Aplicar la del respaldo» (las activas de la configuración del respaldo, que quedan en pausa; antes decía 1 y después «2 en pausa»). Antes de aplicarla, la franja (a la vista, nunca plegado), el aviso del escritorio y `restore-config status` dicen lo que se pierde (las conexiones con nombre y las automatizaciones de este sitio que el respaldo no trae, con su nombre si cabe en 140 caracteres), y la pantalla sólo aplica escribiendo `APLICAR` (lo comprueba el handler; REST y WP-CLI siguen igual). H27: al actualizar, una sola vez, salen del historial las filas «Sin copias» que dejó 1.0.71 (sin ZIP ni copia remota registrada; nunca una bloqueada, con la marca de una migración o con algún archivo con su nombre), con la marca `digitalisimo_backups_data_version` en el ámbito del historial; y para que no vuelvan, la retención local (la de una automatización y la global de los manuales) retira en la misma pasada la fila cuyo ZIP borra si se queda sin ninguna copia (una con copia remota sigue hasta que H22 la retira). | 1.0.75 | `backups-restore-pending-config.php`, `backups-simple-screen.php`, `backups-simple-screen-chrome.mjs` y `backups-e5-findings.php` (fallan con `fd4423a3`) |
| **Quien restaura en otro sitio sigue entrando (incidente de /wp del 2026-11-12).** Con el respaldo de otra instalación (sin la identidad de H23: otro sitio, un sitio extraído o una migración), «Conservar mi acceso» (pantalla, encendido), `keep_access` (REST, por defecto `true`) y `--[no-]keep-access` (WP-CLI, con el usuario de `--user`; sin usuario, nadie) conservan la cuenta de quien lanza la restauración (una cuenta del paquete con su usuario que no era administradora sólo cambia de usuario; la decisión va al diario antes de escribir): su fila (hash y correo), sus sesiones y sus contraseñas de aplicación se apuntan cifradas en el diario antes del cambio de tablas y vuelven tras el SQL, también si el proceso muere entre medias; queda como administrador (y superadministrador en una red) y la cookie de su navegador sigue valiendo (las claves y sales que WordPress guarda en la base, si `wp-config.php` no las define, también se conservan). Sólo esa cuenta (desde 1.0.79, también los demás administradores de este sitio: ver la fila siguiente). En el mismo sitio no aplica: vuelven las cuentas del respaldo (tras un hackeo no se reviven las credenciales de ahora). La ruta privada de acceso (Tools/SEO) es la de este sitio, nunca la del respaldo, y el informe (pantalla, respuesta REST, `jobs get`, aviso persistente y correo, que sale siempre tras restaurar en otro sitio) empieza por «Cómo entrar ahora: <URL efectiva>» con quién puede entrar y qué cambió. Causa del 401 de las contraseñas de aplicación del paquete: `using_application_passwords` es una opción de red (en una red vive en `sitemeta`) y la extracción no la lleva; sin ella WordPress no mira ninguna contraseña de aplicación (`rest_not_logged_in`). Ahora cualquier restauración la activa si algún usuario las tiene. Ficha de lectura del trabajo (completa H18, que era sólo la cookie): `restore` y `migration/pull` la entregan una vez (`follow`); `GET /jobs/<id>` con la cabecera `X-Digitalisimo-Backups-Job-Token` lee sólo ese trabajo, sin sesión, también durante el mantenimiento (la puerta deja pasar sólo ese GET, con WordPress mínimo) y con otros usuarios, hasta 24 h después de terminar (7 días como mucho); sólo su SHA-256 se guarda. La barra de «Subir un respaldo» consulta el estado mientras se comprueba el archivo y llega a 100 % con «verificado» en cuanto `GET /uploads` dice `phase=done`, aunque la respuesta del cierre no llegue nunca; cada petición tiene plazo. Ver «Quien restaura sigue entrando». | 1.0.76 | `backups-keep-access.php`, `backups-upload-ui.mjs`, `backups-site-extract.php` y, en Playground, `tests/playground/backups-keep-access.sh` |
| **Los administradores de este sitio siguen entrando (pedido del propietario, 2026-11-16).** «Con Updraft es tan fácil como: creas el respaldo, luego te vas a una instalación diferente de WP, lo importas y te deja el sitio tal cual […] y sí respeta los usuarios existentes para no romper accesos admin.» Con el respaldo de otra instalación (los mismos casos que «Conservar mi acceso»; nunca en el mismo sitio ni en la vuelta a la copia previa), «Conservar los administradores de este sitio» (pantalla, encendida, con sus nombres; también en «Migrar»), `keep_admins` (REST `restore` y `migration/pull`, activo por defecto) y `--[no-]keep-admins` (WP-CLI `restore` y `migrate`) conservan, además de quien restaura, a cada administrador de este sitio (en un individual, el rol `administrator`; en una red, los superadministradores y los administradores del sitio desde el que se restaura; nunca una cuenta que aquí no lo sea, ni una marcada como spam o borrada): su usuario, su hash, su correo, sus sesiones y sus contraseñas de aplicación, como administradores del sitio restaurado con su prefijo final (`<prefijo>capabilities` y `<prefijo>user_level`, sin metas con el prefijo del respaldo) y, en una red, en `site_admins` de `sitemeta`. El mismo mecanismo y el mismo diario cifrado de 1.0.76 (`Digitalisimo_Backups_Restore_Access`, ahora con una lista de cuentas decidida junta y una API documentada para las restauraciones red ↔ individual). Choques (revisión M5): mismo correo → la misma persona (sólo si la cuenta del respaldo ya era administradora allí, o superadministradora si aquí lo es: revisión N1; si no, no se funden y se avisa del correo compartido), una sola cuenta con el ID y los datos del respaldo y el usuario, las credenciales, el segundo factor y el rol de aquí (lo del respaldo que abriría más de lo que tenía allí se retira: revisión A4); mismo usuario y otro correo → otra persona, la del respaldo cede su usuario («…-respaldo») y conserva todo lo demás. Mismo sitio (revisión A3): también el respaldo propio subido otra vez o sin fila, por la identidad firmada en su manifiesto; uno que sólo lo parece no conserva cuentas de ahora sin pedirlo. Sin claves propias en wp-config.php, la confirmación avisa del diario sin cifrar (B2). La confirmación (la fila «Restaurar» y `verify`, con `access`) dice quiénes seguirán entrando y el informe final (pantalla, REST, `jobs get`, aviso y correo) quiénes conservaron su acceso, cuáles se fusionaron y qué cuentas del respaldo cedieron su usuario, sólo con nombres de usuario. UpdraftPlus 1.26.14 no conserva a nadie del destino: reemplaza `users` y `usermeta`. Ver «Los administradores de este sitio siguen entrando». | 1.0.79 | `backups-keep-site-admins.php`, `backups-accounts-review.php`, `backups-accounts-nokeys.php` y, en Playground, `tests/playground/backups-keep-site-admins.sh` (Chrome) y `backups-keep-site-admins-red.sh` (red) |
| **Incrementales confiables (cadena íntegra).** Una automatización (o un respaldo manual pedido así) puede ser incremental: un completo empieza la cadena y cada incremental guarda sólo los archivos nuevos o cambiados (por SHA-256), la lista de borrados, el inventario completo del punto y la base de datos entera; nombra a todos sus antecesores por el SHA-256 de su manifiesto firmado. Cada incremental es un punto de restauración completo: restaurarlo (o verificarlo) comprueba antes la cadena entera y reconstruye por tramos (trabajo `chain`) el respaldo completo de ese momento, que entra en la restauración de siempre; sin historial (recuperación ante desastre) el punto y su cadena se reconocen por sus manifiestos, y «Traer al almacén» de un punto trae su cadena. La retención cuenta puntos y nunca borra un eslabón del que dependa un punto conservado (local, remota y manual); un completo nuevo cada N incrementales o D días; «Traer al almacén» de un punto trae su cadena. En una automatización incremental, «Conservar» cuenta respaldos (como siempre) o **cadenas enteras** («Conservar 2 cadenas»: la actual y una anterior completa como plan B), con la estimación de cuántos respaldos y cadenas guardará junto al campo, en REST y en WP-CLI (rama `backups/retain-chains`, sin publicar). Ver «Incrementales». | rama `backups/incremental` (sin publicar) | `backups-incremental.php`, `backups-incremental-remote.php`, `backups-retain-chains.php`, `backups-retain-chains-surfaces.php`, `backups-retain-chains-ui.mjs`, `tests/playground/backups-incremental.sh` |
| **Restaurar por partes (decisión del 2026-11-13).** De un respaldo completo (propio, subido, traído de un destino o importado de Backuply) se elige qué vuelve: base de datos, núcleo de WordPress (todo lo que está fuera de wp-content, nunca `wp-config.php`), plugins, temas, medios, mu-plugins y el resto de wp-content; dentro de plugins y temas, plugins o temas concretos (los que trae el respaldo), y en una red, los medios de un sitio. Es la misma restauración por pasos que la completa (la selección viaja en la especificación del trabajo, `parts`; sin ella, todo): la misma verificación del paquete entero (SHA-256, firma, SQL en seco), la copia previa **completa** bloqueada, el mantenimiento, la reanudación y la vuelta automática a la copia previa, que repone sólo las mismas partes; «Volver a la copia previa» igual. Lo que no se eligió no se recorre, ni se compara, ni se prepara, ni se cambia: sin la base de datos ninguna tabla se toca (ningún `RENAME`) y sin una parte de archivos ninguno de sus archivos. Con la base de datos rigen la reubicación de E1, la configuración de Backups de H23 y el acceso de quien restaura de 1.0.76, como en la completa. Los medios sin la base de datos conservan lo subido después (la biblioteca de ahora lo usa) salvo lo que PHP puede ejecutar. Avisos de coherencia (nunca bloquean) antes de confirmar; pantalla («Qué restaurar», plegado y con «Todo» marcado), REST (`parts`, `plugins`, `themes`, `sites` en `verify` y `restore`) y WP-CLI (`--parts`, `--plugins`, `--themes`, `--sites`) con el mismo caso de uso; el informe, el aviso y el correo dicen qué se restauró y qué no. Ver «Restaurar por partes». | sin publicar (rama `backups/selective-restore`) | `backups-restore-parts.php`, `backups-restore-parts-surfaces.php`, `backups-restore-parts-ui.mjs` y, en Playground, `tests/playground/backups-restore-parts.sh` |
| **Un solo panel de avance para respaldo y restauración (pedido del 2026-11-15).** La restauración se sigue en el mismo panel a todo lo ancho que el respaldo de «Respaldar ahora», en el mismo lugar (bajo el botón; arriba en las demás pestañas): porcentaje, la barra con sus tramos, las fases como pasos (hecha, en curso, pendiente), el paso dentro de la fase, el tiempo y «Cancelar» sólo antes del cambio; al terminar, qué se restauró, avisos, lo retirado y «Volver a la copia previa», o el error y la vuelta a la copia previa que sigue sola. Sobrevive al cambio de tablas (sesión o nonces que dejan de valer: pasa al tick por testigo, que da nonces nuevos a quien conserva su sesión), al 503 del mantenimiento, a cortes de red, a recargar la página y a que muera la petición que la empieza si PHP alcanza a responder (la cookie del testigo sale antes; ver «Quién recibe el testigo y cuándo llega»); si no puede seguir, lo dice y qué hacer. Una restauración que empezó en otra pestaña, por REST o WP-CLI entra al panel (que la sigue con la sesión: el testigo sólo lo tiene quien la empezó, y sólo abre la pantalla de Backups durante el mantenimiento). Con destino remoto, la barra de un respaldo ya no salta al 98 % al empezar la transferencia. Tras la revisión adversarial: «Volver a la copia previa» de una restauración por partes devuelve sólo esas partes; sin sesión de gestión, el tick por testigo sólo da esa restauración y sin rutas; la cookie dura 48 h, la renueva cada tick y se borra al terminar; la barra nunca retrocede. Ver «Pantalla» → «Avance». | sin publicar (rama `backups/restore-progress`) | `backups-progress.php`, `backups-progress-ui.mjs` (fallan con `77678f25`), `backups-restore-parts-ui.mjs` y, en Playground con Chrome, `tests/playground/backups-restore-progress.sh` |
| **El respaldo de una red se restaura en un WordPress individual (pedido del propietario, 2026-11-16).** «Subí un respaldo y no me deja restaurarlo en otro sitio: me sale la etiqueta “No se restaura aquí”.» Un respaldo de una red (subido, agregado, traído, cifrado, un punto incremental o el paquete de una migración con clave) ya no sale «No se restaura aquí» en un WordPress individual: al restaurarlo se elige **qué sitio de la red** (la lista de sus sitios con su dirección; por defecto, el principal) y ése queda como este WordPress, convertido como «Extraer como WordPress individual» pero **desde el respaldo** (`Digitalisimo_Backups_Site_Convert`, trabajo `convert` por tramos reanudables): sus tablas con el prefijo de aquí, sus miembros con su contraseña y su rol (y quien restaura), los plugins activados en la red en `active_plugins`, su tema, `uploads/sites/N` en `uploads/`, sus direcciones las de aquí y ninguna tabla de la red ni de otros sitios. Después, la restauración de siempre (verificación, copia previa, por pasos, mantenimiento, vuelta a la copia previa, H23, «Conservar mi acceso», por partes). REST y WP-CLI: `site` (`--site`) en `verify`, `restore` y `migrate`. Ver «Restaurar una red en un WordPress individual». | rama `backups/network-to-single` | `backups-network-to-single.php` (falla con `ad515c71`), `backups-progress-ui.mjs` (P15b) y, en Playground con Chrome, `tests/playground/backups-network-to-single.sh` |
| **Importar un WordPress individual en una red (pedido del propietario, 2026-11-16).** «Subí un respaldo y no me deja restaurarlo en otro sitio: me sale “No se restaura aquí”… déjalo igual que UpdraftPlus.» En una red, el respaldo de un WordPress individual (también un sitio extraído o la copia de un sitio de una red) se restaura desde la administración de la red **como sitio nuevo** (por defecto, con la dirección sugerida desde el respaldo: ruta o subdominio) o **reemplazando un sitio** que no es el principal. Es la restauración por pasos de siempre con `into`: tablas al prefijo `<base>N_` y E1 hacia ese sitio (los medios a `uploads/sites/N`, como par propio y antes que la URL del sitio); `users` y `usermeta` del respaldo se **funden** en los de la red dentro del paso del cambio, con diario (mismo usuario y correo, o mismo correo: la cuenta de la red; nombre ocupado por otra persona: uno libre; nadie de la red pierde su contraseña, su correo, sus metas globales ni su rol; los administradores del sitio que se reemplaza siguen siéndolo) y la autoría se reasigna a los ID de la red; los plugins y temas que faltan se instalan (activos o habilitados sólo en ese sitio; los que ya están no se reemplazan y se avisa la versión distinta); el núcleo, los mu-plugins, los drop-ins y el resto de wp-content nunca se mezclan; la configuración de Backups del respaldo y sus eventos de WP-Cron no quedan en el sitio. Copia previa sólo del sitio que se reemplaza (`site-copy-…`, alcance `network-site`); un sitio nuevo que falla tras empezar el cambio se borra con lo que añadió. Mantenimiento sólo de ese sitio. Pantalla, REST y WP-CLI (`into=new\|<id>`, `address`), verify, migración con clave e incrementales. Revisión de la rama de publicación 1.0.79: ningún usuario importado recibe metas de otro sitio de la red ni capacidades de red (se quitan de los roles y de cada usuario, y el informe lo dice); la copia de un sitio restaurada desde la lista no recrea cuentas borradas y reasigna la autoría; la respuesta dice que superadministradores y administradores del sitio reemplazado se conservan siempre. Ver «Importar un sitio en una red». | rama `backups/single-to-network` | `backups-site-import.php`, `backups-site-import-review.php`, `tests/playground/backups-site-import.sh` |
| **Subir e importar un respaldo externo con el mismo panel de avance (pedido del 2026-11-16).** «Al subir un respaldo la barra de progreso no es la misma que al generarlo […] usa esa misma, pero ahora para cuando se sube o importa un respaldo externo.» La tarjeta «Subir un respaldo» ya no pinta su `<progress>` ni su línea de estado: la subida, la importación de Backuply (desde su carpeta, desde una subida con «Importarlo ahora» o desde el almacén), «Traer al almacén» (de una fila o de «Respaldos guardados en los destinos») y «Enviar a un destino» se siguen en el mismo panel que el respaldo y la restauración (`assets/manual-progress.js`, marcado en `class-backups-progress.php`), con el mismo aspecto, a todo lo ancho, bajo «Respaldar ahora» o en el hueco de la sección donde se hizo la acción, que se abre. La subida tiene tres fases: «Subida» (bytes enviados de los totales, velocidad, tiempo restante y los reintentos a la vista), «Comprobación» (en el servidor y sin pasos medibles: lo subido queda lleno, el resto de la barra se mueve, sin `aria-valuenow`, y el panel dice en qué paso va, de lo que la validación anota en la sesión: abrir o descifrar, cada archivo contra el manifiesto con «Verificando archivo N de M», «Origen → este sitio») y «Registro»; termina en «Respaldo subido y verificado» con su fila y «Restaurarlo» (que abre esa fila en la lista), o con el motivo: «El respaldo se descartó», «Respaldo subido, sin registro» (un `.dgbk` sin su frase, con «Agregarlo a la lista»), «Respaldo de Backuply subido» (con «Importarlo ahora»), 507, 504 tras tres cortes (con la orden de WP-CLI). Conserva toda la robustez de la subida: fragmentos en el byte que espera el servidor, reintentos con espera, reanudar tras recargar con el mismo archivo, el cierre que responde 202 o no responde nunca (el proxy del ensayo de /wp) con el estado consultado a la vez, plazos por petición, «Cancelar» (sólo mientras se envían fragmentos). Al recargar, el panel vuelve a la comprobación en curso y la sigue; si nadie la comprueba ya, ofrece «Terminar la comprobación» (sin subir otra vez); una subida a medias se ve «en pausa» con qué hacer. La importación, traer y enviar se siguen con sus fases (las de `Digitalisimo_Backups_Import_Job`, `fetch` y `send`), sus cortes, «Cancelar» sólo cuando sirve y su resultado con lo que sigue; no se pierden al recargar (la acción vuelve con `?job=` y el panel toma al cargar el que está en curso). «Agregar al listado» dice en el panel, mientras su petición comprueba el archivo, que lo comprueba. La barra nunca retrocede. REST y WP-CLI no cambian (el paso de la comprobación sólo va en el estado de la pantalla por AJAX). Ver «Pantalla» → «Subir e importar con el mismo panel». | sin publicar (rama `backups/upload-progress`) | `backups-upload-ui.mjs`, `backups-progress-ui.mjs` (P29–P33), `backups-upload-progress.php` (fallan con `ad515c71`) y, en Playground con Chrome, `tests/playground/backups-upload-progress.sh` |
| **Archivos y lo de después al restaurar en otra instalación (estudio de UpdraftPlus del 2026-11-16, brechas 5, 6, 9, 12 y 17 a 22).** «Te vas a una instalación diferente de WP, lo importas y te deja el sitio tal cual.» **Drop-ins (5):** con el respaldo de otra instalación (la misma decisión que «Conservar mi acceso»: sin la identidad de H23, un sitio extraído, una red convertida en individual o una migración) los drop-ins de wp-content del origen (`db.php`, `object-cache.php`, `advanced-cache.php`, `sunrise.php`…) no se instalan: el de este servidor se queda y el informe los nombra; antes, un `object-cache.php` de Redis o un `db.php` de HyperDB del origen daba error fatal en cada petición. Con un respaldo del mismo sitio, como siempre. **Permisos (6), defecto confirmado:** cada carpeta preparada nacía `0700` (el área de trabajo es privada y `wp_mkdir_p()` hereda sus permisos) y una carpeta de código entera se ponía así con `rename()`; donde el servidor web no es el usuario de PHP, su CSS, JS e imágenes daban 403. Ahora lo preparado recibe los permisos de WordPress (`FS_CHMOD_DIR`/`FS_CHMOD_FILE` o su valor por defecto) sumados a los que tenía y a los de lo que reemplaza (nunca se quita uno), también en la copia entre discos y en la vuelta a la copia previa. **Caché (9, 20):** al terminar cualquier restauración (también del mismo sitio, tras un hackeo) se vacían `wp-content/cache`, `wphb-cache`, `endurance-page-cache`, `et-cache` (Divi) y `fusion-styles`/`fusion-scripts` de los medios (Avada), sin borrar sus `.htaccess`; el CSS generado de Elements/Elementor (archivos y metadatos) se vacía si la base de datos y los medios no vinieron juntos. **`.htaccess` (12):** con Apache o LiteSpeed y enlaces permanentes, si falta el bloque de WordPress (un respaldo de nginx) o es de otra ruta, se escribe al final, una sola vez y entre sus marcas, sin tocar las reglas propias. **Tema (19):** el que no existe vuelve al tema por defecto de WordPress que sí está (nunca al tema DIGITALÍSIMO) y se dice. **Este plugin (22):** un paquete que no trae DIGITALÍSIMO Backups (como uno importado de Backuply) ya no lo retira, y queda activo en la base de datos que entra antes del `RENAME` (sin eso, los ticks siguientes no lo cargaban y la restauración se quedaba en mantenimiento); otra copia suya activa en el respaldo se desactiva. **Avisos:** Jetpack conectado y la CDN de WP Rocket del origen (21), las tablas de este WordPress que el respaldo no trae (17: se quedan) y `DISALLOW_FILE_MODS` en el informe de wp-config.php (18: se avisa, no se bloquea). Al importar un sitio en una red, el tema y los avisos sólo miran ese sitio. Revisión bk-180: el tema se busca en las carpetas de temas de WordPress (también fuera de ABSPATH, Bedrock) y si el servidor usa `.htaccess` se decide en una petición web o por el `.htaccess` de aquí, así que el bloque se escribe igual aunque el último tramo corra en WP-CLI o en el cron (sin pistas, se dice). Ver «Restauración por pasos» → «Archivos y lo de después». | rama `backups/restore-files-compat` | `backups-restore-files-compat.php`, `tests/playground/backups-restore-files.sh` |
| **Restaurar en otro servidor de base de datos (MySQL ↔ MariaDB), como UpdraftPlus y sin sus atajos (brechas 4, 8, 10, 11, 14, 15 y 16 del estudio, rama `backups/restore-db-compat`).** La verificación, antes de la copia previa, compara lo que trae cada `CREATE TABLE` del respaldo con lo que este servidor tiene (`SHOW CHARACTER SET`, `SHOW COLLATION` con los nombres completos de MariaDB 10.10+, `SHOW ENGINES`, `@@max_allowed_packet`) y decide la sustitución: una intercalación que no tiene (`utf8mb4_0900_ai_ci` en MariaDB, `utf8mb4_uca1400_ai_ci` en MySQL) pasa a la más cercana con la misma sensibilidad y el mismo idioma (las genéricas, a `utf8mb4_unicode_520_ci`, la del núcleo), un juego de caracteres que falta a uno que no pierde nada (sin utf8mb4 sólo si ninguna fila trae caracteres de 4 bytes: si los trae, se rechaza), un motor que falta (Aria) a InnoDB, y se quitan las opciones de tabla del otro servidor (`PAGE_CHECKSUM`, `TRANSACTIONAL`, un `ROW_FORMAT` que InnoDB no admite como `PAGE` o `FIXED`; `PERSISTENT` pasa a `STORED`). El guardián lo aplica sobre los tokens exactos que leyó, también en un archivo confiable, y sigue rechazando todo lo que rechazaba. Una fila mayor que `max_allowed_packet` (también ya reubicada) se rechaza ahí, sin copia previa, con «súbelo a N MB». Cada tramo de la importación usa `NO_AUTO_VALUE_ON_ZERO` (y sin `NO_BACKSLASH_ESCAPES`) en su sesión, nunca `SET GLOBAL`. El exportador ya no escribe el valor de las columnas generadas (un respaldo anterior importa `DEFAULT`) y respalda las vistas aparte, al final del SQL y sin `DEFINER` (antes una vista hacía fallar el respaldo: no tiene motor); la restauración las crea al final del cambio con `SQL SECURITY INVOKER` y los nombres de este sitio (en un archivo sin firma, sólo las que leen tablas de ese respaldo por su nombre sin cualificar: nunca otra base de datos, aunque un alias o el manifiesto la nombren; revisión de 1.0.80, H1). Disparadores, rutinas y eventos no se respaldan: se avisa al respaldar y en la verificación. La verificación y el trabajo avisan también, sin bloquear, de las versiones del origen: PHP de otra serie, lo que piden el núcleo, los plugins y el tema activos del respaldo (`Requires PHP`), WordPress más nuevo al restaurar sólo la base y otro servidor de base de datos. Vale igual en la conversión red → individual (las vistas del sitio viajan en su paquete), la importación en una red y la vuelta a la copia previa. Tras la revisión adversarial de 1.0.80: el guardián de vistas sin firma decide por la posición en la sintaxis (H1); con el motor sustituido por InnoDB se quita todo `ROW_FORMAT` que InnoDB no admite (H5); una clave única NO PAD que pasa a PAD SPACE con valores que terminan en espacio se avisa antes de la copia previa (H4); la vuelta a la copia previa quita las vistas que creó la restauración (H10). Ver «Restaurar en otro servidor de base de datos». | sin publicar (rama `backups/restore-db-compat`) | `backups-db-compat.php` (falla con `ea9753ca`) y, con MySQL 8.0 y MariaDB 10.11 de verdad, `backups-db-compat-live.sh` |
| **Importar un respaldo de UpdraftPlus y restaurarlo con todas las garantías (brecha #7 del estudio de UpdraftPlus, 2026-11-16).** «Con Updraft es tan fácil como: creas el respaldo, te vas a una instalación diferente de WP, lo importas y te deja el sitio tal cual.» Un conjunto de UpdraftPlus (su `db.gz`, también cifrado con su frase, y sus ZIP de plugins, temas, medios, mu-plugins y «others», partidos o no; de un individual o de una red; de su carpeta, subido pieza a pieza o traído de un destino) se convierte con un trabajo `import` en un ZIP de Backups (manifiesto v3, SHA-256, sin firma) que entra en la lista como «Importado» y se restaura desde ahí con la restauración por pasos: verificación, copia previa y vuelta atrás, reubicación de E1, H23, conservar el acceso y a los administradores, por partes, red ↔ individual y el panel de avance. El núcleo de WordPress (que UpdraftPlus no respalda) y lo que el conjunto no trae se toman de este WordPress, así que restaurarlo los deja como están. La restauración directa de antes (una sola petición, sin copia previa ni reubicación) ya no existe. Revisión bk-180: un archivo de este WordPress que cambia durante la importación la hace fallar (nunca entra truncado), las piezas ZIP tienen tope de expansión y tope absoluto aunque `disk_free_space()` esté desactivada, y un descifrado que no cabe en 40 s de una petición web se para y pide WP-CLI. Ver «Importar de UpdraftPlus». | rama `backups/updraft-import` | `backups-updraft-import.php` (falla con `ea9753ca`) y, en Playground con Chrome y respaldos reales de UpdraftPlus 1.26.14, `tests/playground/backups-updraft.sh` |

Ensayos en WordPress Playground 7.1.2 (SQLite): respaldo y restauración de un sitio (ZIP de 37 MB, 3792 archivos) y
de una red con un segundo sitio; en ambos un cambio posterior al respaldo volvió a su valor anterior y el historial
conservó el ZIP original y la copia previa. No sustituyen ensayos con MySQL, Multisite en un servidor convencional,
migración a otro servidor ni destinos remotos reales.

Compatibilidad de los trabajos (1.0.59), probada con el código real de 1.0.58 tomado de su ZIP publicado: sus
respaldos se verifican y restauran con el motor nuevo, y los del motor nuevo (manifiesto v3 con las mismas claves
obligatorias más `job_id`, `packer`, `database_snapshot_at`, `files_started_at` y `files_completed_at`) pasan su
verificador y su restauración, así que volver a 1.0.58 sigue restaurando. Las filas antiguas del historial se leen igual
(las nuevas añaden `job`, `transfer`, `transfer_destination` y `transfer_error`); `digitalisimo_backups_full` y
`digitalisimo_backups_policy` conservan nombre y argumentos y ahora encolan; el AJAX de 1.0.58 (una pestaña abierta
durante la actualización) sigue funcionando con su forma de respuesta, y la opción `digitalisimo_backups_manual_job_<uid>`
ya no bloquea y se retira al abrir la pantalla. La muerte real con `SIGKILL` se ensayó con dos procesos de php-wasm
(trabajador bloqueado dentro de la exportación, `kill -9` y reanudación) y la CI la repite con PHP del sistema; igual se
ensayó un error fatal real dentro de la instantánea (memoria agotada), que el apagado de PHP anota y devuelve a la cola
antes de que pase el detector. En PHP 7.4 agotar la memoria termina el proceso sin funciones de cierre: esa muerte la
reconoce el detector, como un `SIGKILL` (ver «PHP 7.4 en la CI» en el estado vigente).

Ensayo de seguridad (1.0.59, `tests/playground/backups-security.sh`) en WordPress 7.1.4 sobre Playground (SQLite,
PHP 8.5 sin libsodium nativo, así que con el sodium_compat de WordPress), por los handlers `admin-post` reales con
nonce y capacidad. En un sitio individual, la frase (con comillas, barra, `<` y `&`) se guardó sin alterarse, un nonce
falso no cambió nada y ni la pestaña ni la redirección la devolvieron; un respaldo firmado de 36 MB se restauró y
revirtió un cambio con el llavero conservado y fuera de `database.sql`; una copia con un byte del manifiesto cambiado
se rechazó sin copia previa; un archivo suelto sin firma pidió `RESTAURAR SIN FIRMA` y «sólo firmados» lo bloqueó; con
la envoltura del llavero de otras claves de `wp-config.php`, el respaldo cifrado falló cerrado sin dejar archivos hasta
volver a escribir la frase. Un respaldo cifrado de 36 MB tardó unos 11 minutos en crearse, cifrarse y comprobarse, sin ZIP en claro ni restos y sin nombres de archivo legibles; en «otro servidor» (llavero vacío) la restauración sin frase y con una frase equivocada se rechazó sin cambios, y con la frase restauró el sitio en unos 6 minutos. En una red, el llavero quedó en `sitemeta`, la restauración lo conservó y un subsitio
no pudo cambiar la seguridad. Con `DIGITALISIMO_BACKUPS_KEY`, el cifrado fue obligatorio, la pestaña mostró la huella
y nunca el valor, rechazó una frase y la copia previa quedó en claro y firmada con la constante. Tras la revisión de
1.0.59 (guardián SQL, UpdraftPlus, huérfanos y diario de la restauración) se repitieron los tres modos: 247 s, todo correcto.

Ensayo conjunto de trabajos y seguridad (1.0.59, `tests/playground/backups-security.sh` con `ENCRYPT=1`: 1273 s,
todo correcto), con cada respaldo creado por el handler `admin-post` real de «Crear respaldo», que lo encola, y la cola
avanzada por ticks como WP-Cron. En un sitio individual, el respaldo firmado de 36 MB se creó en 17 s y se restauró; el
respaldo cifrado de 36 MB recorrió las fases del trabajo (firma en «pack», comprobación y sellado del DGBK en «verify»,
unos 11 minutos con sodium_compat sin perder el arrendamiento, y publicación con `rename()`) sin ZIP en claro ni restos,
y en «otro servidor» (llavero vacío) se restauró escribiendo la frase en unos 6 minutos. S8: un respaldo creado y
registrado por la clase de 1.0.58 (el código publicado antes de esta entrega, tomado de su ZIP) se restauró con el código
actual, revirtió el cambio y conservó el llavero, en el sitio individual y en una red con un subsitio. En la red, el
llavero quedó en `sitemeta` y un subsitio no pudo cambiar la seguridad; con `DIGITALISIMO_BACKUPS_KEY`, la copia previa
quedó en claro y firmada con la constante. Con el código unido se repitieron además, con procesos de php-wasm (PHP 8.2),
la muerte real con `SIGKILL` y el error fatal de `backups-job-kill.php`.

Ensayo de las credenciales de los destinos (1.0.61, S9 de `tests/playground/backups-security.sh`: 471 s junto con
S1, S3, S4, S6, S7 y S8) en WordPress 7.1.4 sobre Playground (SQLite, PHP 8.5 con el sodium_compat de WordPress), por los
handlers `admin-post` reales. En un sitio individual y en una red (almacén en `sitemeta`): las cinco credenciales
guardadas por «Servidores» no aparecen en claro en ninguna fila de `options` ni de `sitemeta`, y `status` las da por
cifradas con los tres destinos conectados; el `database.sql` de un respaldo de 36 MB lleva el almacén cifrado y ningún
secreto; tras cambiar la contraseña, restaurar devuelve las del respaldo, cifradas con las salts del servidor, y Google
renueva el acceso con ellas (la petición se intercepta; Playground no tiene SSH2); y un respaldo de «otro servidor»
(su `wp-config.php` con otras salts y su almacén cifrado con ellas) se restaura con las credenciales vueltas a cifrar
con las salts de éste, sin tocar su `wp-config.php`. Los ajustes quedan con autoload; reescritos en claro y sin autoload
(como lo haría 1.0.60 tras volver desde `rollback/`), la siguiente carga del escritorio los cifra y les devuelve el
autoload, también con `wp_set_option_autoload()` cuando no queda nada en claro. S8 identifica ahora el respaldo de la clase anterior por lo que
sólo escribe el motor de trabajos (`job_id`, `packer`): esa clase escribe en `plugin_version` la versión del plugin
cargado, así que compararla con 1.0.58 fallaba desde que el repositorio pasó de esa versión.

Ensayo de los tramos cortos (1.0.64, T2, `tests/playground/backups-steps.sh`) en WordPress 7.1.4 sobre
Playground (SQLite, PHP 8.5), con 1.0.63 fusionada y la pila del propietario simulada: `max_execution_time=30` y
`memory_limit=64M` en cada petición (también admin y WP-Cron) y sin WP-CLI. Un sitio de 300,1 MB (6 950 entradas: JPEG y
MP4 aleatorios, textos comprimibles y miles de archivos pequeños; base de 29 MB con 9 169 filas) se encoló desde la
pantalla y avanzó sólo con 29 peticiones del navegador (AJAX) y de `wp-cron.php` (el loopback de WP-Cron cortado), en
222 s. La más larga duró 11,5 s (10,8 s después de cargar WordPress) y ninguna pasó de 58,5 MB, con WordPress ocupando
ya 54,5. Con ticks de 0,1 s mientras se exporta (el ensayo los acorta para que una base que aquí sale en menos de 1 s se
reparta), la base salió en 4 instantáneas, cada tabla entera en una (`transaction-per-table`), y se comprobó antes de
empaquetarla; el empaquetado avanzó en 7 tramos y la verificación en 4. Se mataron tres peticiones a mitad de un tramo
retomado (exportación, con la tabla a medias repetida entera; empaquetado y verificación) y el trabajo siguió sin gastar
más de un intento. Terminó «Completo con avisos», con los dos textos en la pantalla: la base no salió de una instantánea
común y, con 64 MB, la verificación no pudo leer entero el manifiesto (1,4 MB; la restauración de 1.0.63 lo decodificaba
entero). Desde la integración con la restauración por pasos, la verificación y la restauración lo leen por partes y ese
segundo aviso ya no existe.
Con ticks normales la base cabe en un tramo y sale en una sola instantánea. `unzip -t` y el `zipfile` de Python
aceptaron el ZIP (cada SHA-256 igual al del manifiesto). Una corrida anterior, con la reserva de memoria de 1/8 que había
antes de 1.0.63, cerró la verificación tras cada entrada (3 731 tramos): con 1.0.63 WordPress ocupa más y la reserva pasó
a 1/16. Con procesos de php-wasm se repitió además la muerte real con `SIGKILL` a mitad de una tabla
(`backups-job-kill.php`): el tramo siguiente exportó la tabla entera desde su primera fila y el SQL salió idéntico al de
una exportación sin cortes.
**Pendiente:**

| Bloque | Brecha principal |
| --- | --- |
| Trabajos | Hecho en 1.0.59 con reanudación por fase (T1) y en 1.0.64 con tramos cortos dentro de la exportación, el empaquetado y la verificación (T2). Queda de T2 el sellado DGBK, que sigue siendo un paso por respaldo (con libsodium nativo cifra y comprueba unos 200 MB en pocos segundos; con sodium_compat, unos 11 s por MiB en php-wasm, no cabe en 30 s), repetir en un hosting con MySQL (webuzo-lab) el ensayo de Playground con 30 s y 64 MB, y un relanzamiento propio por loopback (como el de Backuply) para que un respaldo programado avance sin visitas: hoy, sin cron del sistema, cada tick de WP-Cron llega con una visita. **T3**, en parte desde 1.0.62: S3 multipart, Dropbox y FTP reanudan por fragmentos con el estado en el área del trabajo, y un trabajo que falla o se cancela en «transfer» retira lo que dejó en el destino (multipart abortado, temporal de SFTP, FTP, WebDAV o Dropbox). Desde 1.0.71 SFTP sube y verifica por tramos y reanuda desde lo que el servidor ya tiene (H20 del ensayo E3). Falta reanudar las sesiones de Google Drive y OneDrive (hoy repiten la subida entera), y la cancelación durante una subida WebDAV sólo llega cuando esa subida termina (S3, Dropbox, FTP, pCloud y WebDAV con cURL la comprueban entre fragmentos o durante la subida). Desde 1.0.60, REST y WP-CLI consultan, hacen avanzar y cancelan la misma cola (`wp digitalisimo-backups jobs cancel`, `POST /jobs/<id>/cancel`). Ensayo real pendiente: `kill -9` en un hosting con MySQL (en Playground, T2 ya mata peticiones a mitad de tramo con 30 s y 64 MB). Una restauración interrumpida ya no pierde el historial, la seguridad ni el llavero (diario del almacén), pero deja el sitio a medias: hay que restaurar la copia previa a mano, escribiendo la frase si el llavero volvió sin su envoltura. Desde T2 el empaquetado ya no depende del aviso de avance de `ZipArchive::close()`: late y guarda su punto de control al menos cada 5 s, así que otro servidor sin `flock` común ya no lo toma por muerto mientras avanza; un tramo que otro servidor retomó empieza su fase de nuevo (sólo se retoma un punto de control escrito en el mismo servidor) y, a la tercera vez, la fase falla. |
| Restauración | Desde 1.0.64, trabajo por pasos con tablas temporales y un cambio atómico, archivos preparados y movidos, mantenimiento, reanudación, vuelta automática a la copia previa y, si ésa falla, «Volver a la copia previa» en la pantalla y `wp digitalisimo-backups jobs rollback` (ver «Restauración por pasos»). Desde E1 la base de datos se reubica (dominio, ruta, prefijo, red) con datos serializados seguros, también por pasos. Desde 1.0.69, restaurar desde un destino remoto (B1b) y sincronizar sus respaldos, también los de otro sitio (B2), con un trabajo `fetch` por fragmentos. Falta reanudar una descarga tras un fallo definitivo del trabajo (lo descargado se retira; la siguiente empieza de cero), descargar por rangos de FTP (hoy, entera en un paso), comprobar por tramos un archivo importable grande en la web (la validación de archivo no confiable es un paso, como en la subida: con 30 s, WP-CLI), el ensayo con destinos reales y el ensayo con MySQL real y el corte del laboratorio (Webuzo con OpenLiteSpeed, 30 s, 64 MB y Cloudflare), la prueba extremo a extremo a otro servidor real (E2), la migración en un clic y restaurar UpdraftPlus por pasos. **H19 (fase B del ensayo E2) no es de Backups: es el opcache del servidor.** El 500 por memoria tras restaurar en otro dominio con `memory_limit=64M` venía de que el destino del laboratorio sirve cuatro WordPress (con WooCommerce y Elements) desde un solo pool de PHP-FPM con `opcache.memory_consumption=128`, que no alcanza ni para uno entero (front-end, REST y administración de un sitio suman unos 3 200 scripts y llenan los 128 MB). Si otro sitio llena el opcache primero, cada petición del sitio que no cupo compila o carga su código en su propia memoria: la portada pasa de 26 a 171 MiB y `/wp-json/` de 45 a 156 MiB, y con 64 MB todo da 500 (también con todas las cachés de la reubicación repuestas). Con el código en el opcache, la primera visita tras restaurar regenera las cachés vaciadas dentro de 45 MiB. La «pasada con 128 MB» lo arregló porque cambiar el pool reinició PHP-FPM y vació el opcache. OpenLiteSpeed de Webuzo da a cada cuenta su `lsphp` y su opcache; los pools de un mismo PHP-FPM comparten el suyo. Cada WordPress así (front-end, REST y administración) ocupa unos 130–150 MB de opcache: varios en una misma cuenta o en un mismo PHP-FPM necesitan esa cantidad por sitio o más `memory_limit` (con 512 MB y tráfico en los cuatro sitios del laboratorio, el patrón de B5 vuelve a salir). Playground no tiene opcache: por eso allí, con Elements, ninguna petición cabe en 64 MB. |
| Migración | Hecha en 1.0.66 (un clic, staging y deshacer). La restauración es la por pasos de 1.0.64 (se reanuda y vuelve sola a la copia previa). Falta: fusión de cambios entre dos sitios vivos (fuera de alcance, declarado); que la copia de pruebas apague sola las automatizaciones y los destinos que trajo del origen; y el ensayo entre dos servidores reales con MySQL y HTTPS (el de Playground usa HTTP con «Permitir HTTP»). |
| Seguridad | Argon2id opcional para la frase. Botón «Inspeccionar» con el informe de un archivo antes de restaurarlo (hoy la inspección completa ocurre al restaurar, antes de la copia previa). Ensayo del cifrado en un hosting real con libsodium nativo y MySQL. Sin la extensión, sodium_compat es lento: en php-wasm, unos 11 s por MiB (36 MB tardaron unos 11 minutos en cifrarse y comprobarse y unos 6 en descifrarse y restaurarse); la pestaña mide la velocidad del servidor y estima el tiempo del último respaldo. |
| Restauración (UpdraftPlus) | Desde 1.0.80 (brecha #7 del estudio de UpdraftPlus) un conjunto de UpdraftPlus ya no se restaura en una sola petición: se importa a un ZIP de Backups «Importado» y se restaura por pasos con todo lo demás (ver «Importar de UpdraftPlus»). Ensayado en Playground con respaldos reales de UpdraftPlus 1.26.14; no probado en MySQL real ni con UpdraftPlus Premium (su núcleo, `more` y bases externas no se importan). |
| Automatización | Hecho en 1.0.70: respaldo previo a las actualizaciones (I1, ver «Respaldo antes de actualizar»). Hechos en la rama `backups/incremental`: incrementales con borrados y cadena íntegra y retención que preserva dependencias (ver «Incrementales»). Quedan varios destinos por trabajo, el ensayo de las cadenas en un hosting con MySQL y 30 s, y reconstruir un punto por tramos (hoy es un paso, como descifrar un `.dgbk`). |
| Escala | Bases y archivos grandes reales, BLOBs, objetos SQL especiales y consistencia entre archivos y base de datos (WooCommerce). |
| Cobertura | Hecho en 1.0.60: REST y WP-CLI sobre los casos de uso de la pantalla, con la cola de «Trabajos» (crear y ejecutar encolan; WP-CLI hace avanzar la cola hasta terminar; listar, consultar, avanzar y cancelar trabajos) y la confianza y el cifrado de «Seguridad» (`.dgbk`, `RESTAURAR SIN FIRMA`, la frase sólo en el cuerpo de REST o por `--secret-file` o STDIN en WP-CLI, y un error claro sin la clave), y rutas externas que funcionan (`wp-config.php`) o fallan antes de exportar con un mensaje claro (carpetas). Falta respaldar de verdad wp-content, plugins, medios o temas fuera de `ABSPATH`, que necesita una raíz nueva del ZIP aceptada por el validador estricto de «Seguridad» y por el empaquetador de «Trabajos». Faltan en REST y WP-CLI bloquear, eliminar y descargar, y los ajustes de «Seguridad» (frase, cifrado y «sólo firmados»), que siguen sólo en la pantalla; también que la pantalla avise al abrirse de una estructura no respaldable y repetir en un hosting con MySQL el ensayo de REST y WP-CLI que ya pasa en Playground. |
| Ensayos reales | MySQL, Multisite convencional, almacén privado en hosting real, servidor SFTP real y cuentas reales de Google Drive, OneDrive, Dropbox, pCloud, Amazon S3, Backblaze B2, Cloudflare R2, Wasabi, DigitalOcean Spaces, Akamai/Linode y Vultr (hechos: MinIO, FTPS explícito y WebDAV reales, también en Playground). FTPS implícito real. |
| Destinos | Varios destinos por trabajo; verificación de S3 por la suma SHA-256 compuesta del servicio en vez de descargar (ahorra tráfico de salida); desde 1.0.71 la retención borra también en el remoto, hay «sólo en el remoto», SFTP funciona sin la extensión ssh2 y sube y verifica por tramos y reanuda por desplazamiento (H20); falta ensayar el cliente incluido contra el SFTP real del hosting (en la PC, contra OpenSSH 9.6). Desde 1.0.69 se restaura y se sincroniza desde el remoto sobre `list`/`get_range` (ver «Respaldos en los destinos remotos»): falta el `manifest.json` lateral junto a cada ZIP, que diría el sitio, la fecha y el SHA-256 sin descargarlo. |

Siguiente bloque: cerrar seguridad y restauración en entornos reales (MySQL, Multisite,
almacén privado y SFTP en un hosting real) y preparar la restauración transaccional; después, rutas externas, varios
destinos por trabajo y restaurar directamente desde un destino remoto.

## Arquitectura

| Componente | Función |
| --- | --- |
| `digitalisimo-backups.php` | Registra el módulo, el menú compartido y el actualizador propio. |
| `includes/destinations/` | Destinos remotos: contrato `Digitalisimo_Backups_Destination` y estado reanudable (`class-destination.php`), registro de tipos y conexiones (`class-destinations.php`), HTTP con TLS verificado (`class-http.php`), un archivo por proveedor (SFTP, FTP/FTPS con su cliente, WebDAV, Google Drive y OneDrive, Dropbox, S3 y compatibles, pCloud) y la pantalla «Servidores», el OAuth, «Probar conexión» y «Traer al almacén» (`trait-backups-destinations.php`). |
| `assets/destinations.js` | Campos de cada tipo y condicionales en «Servidores» y «Probar conexión» por AJAX. |
| `includes/class-backups.php` | Interfaz, ajustes, cron, ZIP/SQL, historial, retención y restauración (los destinos, en `includes/destinations/`); expone al motor de trabajos sus piezas (`job_preflight`, `job_export_database`, `job_build_package`, `job_verify_package`, `job_seal_package`, `job_register`, `job_transfer`, `job_prune`, `history_update`). Carga las clases de `includes/security/`. |
| `includes/class-backups-job-store.php` | `Digitalisimo_Backups_Job_Store`: estado de cada trabajo en `<almacén>/jobs/<uuid>/` (escritura atómica, `.jobs.lock`, lectura validada, registro de eventos acotado, marca de cancelación y poda). |
| `includes/class-backups-jobs.php` | `Digitalisimo_Backups_Jobs`: cola, máquina de estados, arrendamiento, latido, detector, reintentos, caducidad, cancelación, disparadores (tick único, watchdog horario, AJAX y admin-post) y vista pública. API `enqueue`, `tick`, `cancel`, `get`, `all` y `views`, que usan también REST y WP-CLI por `Digitalisimo_Backups_Service`. |
| `includes/class-backups-backup-job.php` | `Digitalisimo_Backups_Backup_Job`: fases del respaldo con su punto de control (`database`, `pack` y `verify` por tramos, con `checkpoint.<fase>.resume`) y `run_inline()` para la copia previa de una restauración. |
| `includes/steps/class-step-budget.php` | `Digitalisimo_Backups_Step_Budget` (T2): plazo de cada tramo (presupuesto del tick, mínimo para avanzar y límite real de la petición con margen), memoria libre frente a `memory_limit`, escala adaptativa tras una muerte y medida de cada tramo. |
| `includes/steps/class-sql-export.php` | `Digitalisimo_Backups_Sql_Export` (T2): fase «database» con cada tabla entera en una instantánea, por lotes con paginación por clave primaria o por desplazamiento; una tabla cortada en el límite de la petición se repite entera; comprobación del SQL (columnas, valores y claves) antes de empaquetarlo, y el modo de coherencia que declara el manifiesto. |
| `includes/steps/class-zip-writer.php` | `Digitalisimo_Backups_Zip_Writer` (T2): escritor ZIP de sólo añadir; entradas que se suspenden y retoman (vaciado completo de deflate y estado del hash), Zip64 cuando hace falta y directorio central desde la lista de entradas. |
| `includes/steps/class-packer.php` | `Digitalisimo_Backups_Packer` (T2): fase «pack» (inventario por carpetas, escritura, otra pasada si cambia el código, entradas que cambian copiadas de corrido y cierre con el manifiesto, sus avisos y su firma por partes) y verificación por tramos de «verify», con los avisos de lo que no pudo probar. |
| `includes/security/class-sodium.php` | libsodium nativo o el `sodium_compat` de `wp-includes`; qué funciones faltan. |
| `includes/security/class-keys.php` | Constante, PBKDF2, huella y subclaves (BLAKE2b con separación de dominio), llavero envuelto, clave y descriptor por huella, unión tras restaurar. |
| `includes/security/class-credentials.php` | `Digitalisimo_Backups_Credentials`: almacén cifrado de las credenciales de los destinos (`digitalisimo_backups_credentials`), clave desde AUTH_KEY y SECURE_AUTH_KEY (también desde valores dados), lectura de las salts literales del `wp-config.php` de un respaldo (hasta 64 KiB), contexto de conexión del dato adicional, nuevo cifrado tras restaurar, claves del origen para el diario, «Olvidar», adopción al convertir en red y estado público sin valores. |
| `includes/security/class-manifest-auth.php` | Bloque `auth` del manifiesto, comentario `DIGITALISIMO-AUTH/1` y estados de la firma. |
| `includes/security/class-encrypted-file.php` | Contenedor DGBK v1: cabecera, cifrado y descifrado por bloques con memoria constante. |
| `includes/security/class-archive-inspector.php` | Reglas de entradas, esquema estricto del manifiesto v3 y espacio en disco. |
| `includes/security/class-sql-guard.php` | Divisor de sentencias por fragmentos y lista blanca de los dialectos `exporter` y `mysqldump`. Para la reubicación, `rename_tables()` (cambia el identificador exacto que leyó, también en `REFERENCES`) y `on_insert()` (posición de cada literal de un INSERT comprobado). |
| `includes/security/class-security.php` | Costuras `seal()` (la llama la fase «verify» de un trabajo cifrado) y `open()`; `job_settings()` y `job_plan()`, el cifrado y la huella que fija la especificación de un trabajo y la clave que cada fase abre por esa huella; nivel de confianza y confirmación, pestaña «Seguridad» y sus acciones `admin-post`. |
| `includes/class-backups-chain.php` | `Digitalisimo_Backups_Chain`: incrementales (ver «Incrementales»): ajustes y plan de cada trabajo (continuar la cadena o consolidar con un completo), índice lateral de cada punto (`chains/`, cifrado si la cadena se cifra), retención consciente de cadenas (`keep_dependencies()`) y dependientes. `Digitalisimo_Backups_Chain_Lookup`: índice en disco del inventario del padre (memoria constante). |
| `includes/class-backups-chain-restore.php` | `Digitalisimo_Backups_Chain_Restore`: comprueba la cadena de un punto (eslabones, SHA-256, firma, manifiestos de los padres y orden; con historial o, sin él, por sus manifiestos) y reconstruye su respaldo completo v3 por tramos (`prepare`, `build_slice`, `seal`). |
| `includes/class-backups-chain-job.php` | `Digitalisimo_Backups_Chain_Job`: el trabajo `chain` (`preflight`, `build`, `seal`, `handoff`) que reconstruye un punto por tramos reanudables y lo entrega a la restauración por pasos. |
| `assets/manual-progress.js` | Encola, hace avanzar la cola con la pantalla abierta, pinta su estado como texto y cancela; el panel de avance de un respaldo, de una restauración y de lo que trae o envía un respaldo (la subida, la importación, «Traer al almacén», «Enviar a un destino»), en el lugar de la acción (ver «Pantalla» → «Avance» y «Subir e importar con el mismo panel»). Da a `assets/upload.js` su interfaz (`window.digitalisimoBackupsPanel`). |
| `assets/upload.js` | La subida por fragmentos de «Subir un respaldo» (reanudable, con reintentos, plazos y el cierre consultado por su estado); su avance y su resultado los pinta el panel de avance. |
| `includes/class-backups-progress.php` | `Digitalisimo_Backups_Progress`: el marcado del panel de avance (con «Importarlo ahora», el enlace a lo que sigue y «Terminar la comprobación») y el trabajo que sigue al cargar la pantalla (también la importación, traer o enviar en curso, y el de `?job=`). Sólo lo carga la pantalla, nunca un tick; lo que el panel recibe en cada tick es `Digitalisimo_Backups_Jobs::screen_view()`. |
| `includes/class-digitalisimo-core.php` | Integra el menú DIGITALÍSIMO sin exigir otro plugin. |
| `includes/class-digitalisimo-updater.php` | Actualizador por `Update URI` e índice de la Release, independiente de los demás plugins. |
| `includes/trait-backups-service.php` | `Digitalisimo_Backups_Service`: casos de uso compartidos por la pantalla, REST y WP-CLI (estado, historial, crear y ejecutar en cola, trabajos, verificar y restaurar con «Seguridad», y automatizaciones), con el alcance de sitio o red y el bloqueo del almacén. |
| `includes/class-backups-rest.php` | `Digitalisimo_Backups_Rest`: rutas `digitalisimo-backups/v1` con la capability de la pantalla; la frase de un respaldo, sólo en el cuerpo de la petición. |
| `includes/class-backups-cli.php` | `wp digitalisimo-backups`, `wp digitalisimo-backups automation` y `wp digitalisimo-backups jobs`; hace avanzar la cola en su proceso y lee la frase de un archivo o de STDIN. |
| `includes/class-backups-layout.php` | `Digitalisimo_Backups_Layout`: carpetas de WordPress que un respaldo completo debe contener; rechaza las externas o enlazadas antes de exportar. |
| `includes/class-backups-restore-job.php` | `Digitalisimo_Backups_Restore_Job`: fases de la restauración por pasos, etiquetas, tramos de la barra y qué fases se pueden cancelar; las fases las ejecuta el motor de `includes/restore/trait-backups-restore-engine.php`. |
| `includes/restore/trait-backups-restore-engine.php` | `Digitalisimo_Backups_Restore_Engine` (dentro de `Digitalisimo_Backups`): encolar y conducir la restauración, cada fase con su punto de control, tablas temporales y cambio, preparación y movimiento de archivos, archivos ajenos, vuelta a la copia previa y estado público (`restore_status()`). |
| `includes/restore/class-manifest-stream.php`, `class-manifest-index.php` | Lectura de `manifest.json` por partes con la semántica de `json_decode()` y su índice en disco por posición del ZIP (memoria constante). La usan la firma, el esquema estricto, la verificación del contenido y la restauración. |
| `includes/restore/class-restore-maintenance.php` | `.maintenance` de la restauración por pasos: deja pasar sólo los ticks con el testigo de la restauración; renovado en cada tick y sin caducar desde el cambio. |
| `includes/steps/class-step-budget.php` | Presupuesto de cada tramo (copiado tal cual de T2): plazo del tick, límite real de la petición, escala adaptativa tras una muerte y cupo de memoria. |
| `includes/class-backups-relocate.php` | `Digitalisimo_Backups_Relocate`: reescritor de valores (URL y rutas en serializado, JSON y URL codificadas, sin `unserialize()`), prefijo de tablas y claves, plan de origen a destino (sitio o red) con sus comprobaciones previas, aplicación en la importación (`attach()`) o sobre una base ya importada (`rewrite_tables()`), red, direcciones, cachés y comprobación final (`finish()`). `Digitalisimo_Backups_Relocate_Probe` lee del SQL en seco las direcciones y la red del origen. |
| `includes/class-backups-migrate.php` | `Digitalisimo_Backups_Migrate`: migración en un clic. Claves de migración (huella de la credencial en `digitalisimo_backups_vault_migration`, clave del paquete envuelta en `migrations/<id>.key` del almacén), su límite de intentos y su registro; la API del origen (`hello`, `package`, `step`, `download`, `finish`, `release`); el tipo de trabajo `migrate` del destino (fases `preflight`, `remote`, `download`, `check`, `restore` y `finish`, registrado con `Digitalisimo_Backups_Jobs::register_kind()`); deshacer; la pestaña «Migrar» y sus acciones `admin-post`. |
| `includes/class-backups-site-extract.php` | `Digitalisimo_Backups_Site_Extract`: «Extraer como WordPress individual» (alcance `extracted-site`): qué tablas, usuarios, metas, opciones y archivos de un sitio de la red viajan, los ajustes de red DIGITALÍSIMO que se materializan, el bloque `origin` y los pares de URL de los medios que añade al plan de reubicación, y la configuración de Backups del destino que se conserva al restaurar. `Digitalisimo_Backups_Site_Extract_Export` decide fila a fila dentro de la instantánea del exportador. |
| `includes/class-backups-site-convert.php`, `class-backups-site-convert-job.php`, `trait-backups-network-to-single.php` | El respaldo de una red en un WordPress individual: `Digitalisimo_Backups_Site_Convert` convierte el sitio N de un respaldo de red en un paquete de sitio extraído (las decisiones de la extracción sobre el SQL y los archivos del respaldo; se carga sólo al usarse), el trabajo `convert` lo hace por tramos y lo entrega a la restauración, y el trait reúne lo propio de la pantalla, los casos de uso, la cadena y la migración (ver «Restaurar una red en un WordPress individual»). |
| `assets/backups-admin.css` | Presentación propia sobre el diseño compartido `digitalisimo-ui/`. |

La configuración y el historial viven en opciones del sitio o de la red; el estado de los trabajos, en el almacén
privado. Hay acciones `admin-post`, eventos WP-Cron, creación manual y políticas automáticas; destinos local, FTP/FTPS,
SFTP, WebDAV, Google Drive, OneDrive, Dropbox, Amazon S3 y compatibles y pCloud; e importación de ZIP propio y de conjuntos de UpdraftPlus (convertidos en un ZIP propio, «Importar de UpdraftPlus»). Los formatos heredados (copia de base de
datos, copia por sitio, Updraft) siguen inventariados, pero no satisfacen el requisito de respaldo completo y no se
presentan como verificados.

Riesgos conocidos del flujo actual:

1. Desde T2 la exportación, el empaquetado y la verificación avanzan por tramos cortos, pero una base que no cabe en
   un tramo se exporta en varias instantáneas, cada tabla entera en una (declarado en el manifiesto y «Completo con
   avisos»): para una sola instantánea hay que usar WP-CLI o el cron del sistema por PHP CLI. Una tabla que no cabe en
   una petición (con 30 s, unos 20 s útiles) no se puede respaldar desde la web: la fase falla pidiendo WP-CLI. La
   comprobación del SQL compara bytes, así que no ve un duplicado que sólo lo es para la intercalación (mayúsculas y
   minúsculas en `utf8mb4_unicode_ci`), y por encima de 200 000 valores por índice se fía de la instantánea. Las
   carpetas de código se comparan por su fecha, en segundos: un archivo reescrito en su sitio sin crear ni borrar nada
   no se detecta (una actualización de WordPress sí, por `.maintenance`). Si la verificación no puede leer el manifiesto
   con la memoria libre, lo declara pero no lo prueba. Sólo se retoma un punto de control del mismo servidor: con
   varios servidores tras un balanceador, la fase empieza de nuevo en cada cambio y a la tercera falla. El sellado DGBK
   sigue siendo un paso, igual que la exportación y el empaquetado de «Extraer como WordPress individual»; la
   restauración sigue siendo una sola petición larga (fuera de T2).
2. Resuelto en la rama `backups/incremental` (ver «Incrementales»): el `create_incremental_site()` heredado (que elegía
   por fecha de modificación, no inventariaba borrados ni verificaba la cadena, y cuya retención podía borrar la base)
   quedó inerte y falla cerrado; los incrementales son ahora puntos de una cadena del motor de trabajos. Reconstruir un
   punto para restaurarlo es un paso, como descifrar un `.dgbk`: en la web, con 30 s, uno grande necesita WP-CLI.
3. `restore_digitalisimo_zip()` importa SQL antes de extraer archivos; la recuperación es de mejor esfuerzo, no atómica.
4. `database_sql()` heredado acumula SQL en memoria para exportaciones antiguas; el respaldo integral usa
   `database_sql_to_file()` e `import_zip_sql()`.

Arquitectura objetivo, por etapas compatibles: un motor único recibe una especificación de trabajo inmutable (sitio o
red, tipo, destinos, retención) y una cola persistente gestiona bloqueos, heartbeat, cancelación y reanudación. Los
exportadores escriben a un staging privado por lotes; el verificador reabre el paquete y compara todas las entradas
del manifiesto antes de transferir o registrar `SUCCESS`. Los destinos implementan `put/get/size/delete/list/verify` (hecho
desde 1.0.62, «Destinos remotos») y el trabajo guarda el recibo y el SHA-256 de cada copia; la retención trata cada cadena incremental como una unidad. La
restauración descarga y verifica en staging, respalda el destino, activa mantenimiento y aplica los cambios con
rollback, y nunca importa SQL de un archivo no verificado. Interfaz, REST y WP-CLI invocan el mismo motor, con
capability, nonce o autenticación, sin tareas largas durante el guardado.

## Pantalla

Desde 1.0.74 («interfaz simple») la pantalla imita la sencillez de Backuply sin quitar ninguna función. Antes
eran cinco pestañas y la inicial medía 4 737 px, con 8 tarjetas, 15 botones, 26 campos y 1 180 palabras; ahora mide unos
760 px, con 58 palabras y ningún campo a la vista. El «Dashboard» de Backuply mide 465 px, con 25 palabras. Mediciones y capturas: `tests/playground/backups-screens.sh` (antes y
después, sitio y red).

| Pestaña | Qué tiene |
| --- | --- |
| Respaldos (`tab=backups`) | «Último respaldo» (el último de este sitio: nunca uno subido) y «Próximo» (la automatización activa que antes toca, con «Cambiar»), el botón «Respaldar ahora» (su destino y «Sólo en el remoto», plegados en «Destino: …») y la lista: Restaurar, Descargar y Borrar en cada fila; Bloquear, Traer al almacén, «Enviar a» un destino (si la fila aún no tiene copia remota y hay un destino conectado) y los detalles (archivo, tipo, copias, firma o cifrado, origen, avisos) en «⋯». Un respaldo subido lleva la etiqueta discreta «Subido» (de dónde viene, en su título), uno agregado desde el almacén «Agregado» y, si no se puede restaurar aquí, «No se restaura aquí» o «Cadena incompleta» con el motivo. La tarjeta «Trabajos» sólo aparece con trabajos en curso que no sigue ya el panel de avance; si uno de ellos termina mal o se cancela, se queda con su estado final, y si todos terminan bien la página se recarga con la lista (sin los `?backup=`, `?message=` ni `?restore=` de antes). «Respaldos (N)» cuenta todo el historial; la lista enseña los 10 últimos. || Ajustes (`tab=settings`) | «Programación» (frecuencia, hora, cuántos conservar y destino de la automatización principal: la primera completa y activa, o la primera completa; sin ninguna, el formulario la crea y no ofrece «Desactivado»; una en pausa enseña su frecuencia y la casilla «Activa» sin marcar, y «Desactivado» deja sin programar sólo esa), «Espacio y qué se respalda» (cuánto ocuparían los respaldos que se guardan frente a lo libre, e «Incluir otros sitios que están dentro de esta carpeta»), «Avisos por correo», «Antes de actualizar» (una línea con lo activo y el formulario en «Cambiar») y «Cifrado y firma» plegado. |
| Destinos (`tab=servers`) | La lista (el hosting y cada conexión con su estado) con «Añadir destino». Un solo formulario a la vista y sólo al pedirlo: `add=1` (otra conexión), `connection=<id>` (editarla) o `edit=<tipo>` (la conexión principal, que se guarda con todos los tipos, como antes). Los campos de ajuste fino (motor SFTP, modo pasivo FTP, estilo y clase de S3) van en «Opciones avanzadas»; las ayudas largas, en «Cómo obtener …» y «Más». Plegado: «Respaldos guardados en los destinos» (sincronizar y traer). |
| Herramientas (`tab=tools`) | Plegado, cada uno con su resumen (lo que se sigue en el panel de avance abre su sección: una importación en curso, la subida que se está comprobando): Migrar, Importar de Backuply o UpdraftPlus, Subir un respaldo, Restaurar un archivo suelto (archivos sin registro, con «Agregar al listado» —escribiendo `AGREGAR SIN FIRMA` y, si es un `.dgbk` de otra clave, su frase— y «Borrar», de otro servidor o con su frase, y la última restauración en otro dominio), Automatizaciones (todas), Extraer un sitio de la red (sólo en la red) y Trabajos y registros. |

- **Restaurar.** «Restaurar» de una fila abre un panel bajo ella: una frase («Antes se guarda una copia del sitio actual;
  escribe RESTAURAR para confirmar»), el campo y el botón. Las direcciones del sitio y la frase o clave del respaldo
  van en «Opciones», abiertas solas si el respaldo está cifrado con una clave que este sitio no tiene o viene de otra
  dirección. Sin JavaScript, el enlace lleva `?restore=<archivo>` y PHP pinta el panel abierto. El formulario y su
  handler son los de siempre. Clics: respaldar 1; restaurar 2 más escribir la palabra; programar 3 («Ajustes»,
  frecuencia, «Guardar»); descargar 1; añadir un destino 3 más sus campos.
- **Avance (pedido del 2026-11-15: «la barra full width progresiva … hay que usarla igualmente en el avance de la
  restauración»; y del 2026-11-16: «usa esa misma, pero ahora para cuando se sube o importa un respaldo externo»).** Un
  solo panel (`assets/manual-progress.js`; su marcado, `includes/class-backups-progress.php`) sigue el respaldo de
  «Respaldar ahora», cualquier restauración (la de una fila, entera o por partes; «Restaurar un archivo suelto»; un punto
  incremental, su reconstrucción y después su restauración; «Volver a la copia previa» y la vuelta automática) y lo que
  trae o envía un respaldo (la subida, la importación de Backuply, «Traer al almacén», «Enviar a un destino»; ver «Subir e
  importar con el mismo panel»), en el sitio y en la red. Va a todo lo ancho bajo el botón, y restaurar vuelve a
  «Respaldos»; en las demás pestañas, una restauración en curso o terminada hace menos de 15 minutos se ve arriba. Enseña el título, el porcentaje,
  la barra (`role="progressbar"` con `aria-valuenow` y `aria-valuetext`) con las marcas de sus tramos, las fases como pasos
  (hecha, en curso con `aria-current="step"`, pendiente; las de `Digitalisimo_Backups_Restore_Job` o las del respaldo), el
  estado en una región viva («En curso · Base de datos (fase 3 de 7)»), el paso dentro de la fase («Importando la base de
  datos a tablas temporales (3 MB de 9 MB)», «Comparando archivo 120 de 5 000», «Exportando tabla 3 de 12»), cuándo empezó y
  cuánto lleva, «Cancelar» sólo cuando sirve (en las fases que se pueden cancelar, con la sesión de quien gestiona Backups
  y con el último tick bien) y, plegado, «Qué la hace avanzar». La barra nunca retrocede: ni cuando un reintento devuelve
  el porcentaje al comienzo de su fase (el servidor tampoco lo baja al encolarlo), ni con un fallo (se queda donde se
  detuvo, en rojo), ni cuando una fase vuelve atrás (un ZIP que no pasó la verificación: «vuelve a Archivos y ZIP: la barra
  sigue cuando pase de nuevo el 81 %»); la reconstrucción de un punto incremental ocupa su primer 20 % y su restauración,
  el resto. Al confirmar «Restaurar» dice ya que empieza (la petición trabaja hasta 25 s antes de volver; si tarda más de
  40 s, qué hacer si el navegador muestra un error) y un doble clic manda una sola restauración. Al terminar, sin
  recargar: qué se restauró (y qué partes), «Cómo entrar ahora», los avisos, lo retirado y la copia previa con «Volver a la
  copia previa»; o el error: antes del cambio, que el sitio sigue como estaba; a mitad del cambio, el panel sigue la vuelta
  a la copia previa y dice que el sitio volvió y por qué falló (también si la vuelta se pidió a mano: la causa es la de la
  restauración que falló); si la vuelta también falla, ofrece «Volver a la copia previa» (la misma acción que la franja).
  Al cargar la página retoma el trabajo en curso (o el resultado de la restauración que acaba de terminar); mientras sigue
  una restauración, la línea de la franja que repetía su estado se oculta y «Trabajos» sólo resume lo demás. Una
  restauración que empezó fuera de esta pestaña (otra pestaña, REST, WP-CLI u otro administrador) la toma el panel en
  cuanto la ve: en el sondeo de la cola o, sin trabajos, en la consulta del estado (`digitalisimo_backups_job_status` con
  `peek`: sólo lee, sin el cerrojo de los respaldos ni la limpieza del detector) que la pantalla hace cada 30 s sólo con
  la pestaña a la vista. Esa pestaña la sigue con su sesión, no con el testigo: durante el mantenimiento no ve el avance
  y lo dice, y tras el cambio de tablas, si su sesión o sus nonces ya no valen, dice que hay que recargar o iniciar
  sesión. Al terminar el mantenimiento enseña cómo acabó sólo si terminó hace menos de 15 minutos. El panel es una región (`role="region"`) y la nota y el resultado son regiones vivas que
  están siempre en la página, vacías (el CSS las pliega), para que un lector de pantalla anuncie lo que se escribe.
- **Subir e importar con el mismo panel (pedido del 2026-11-16).** Antes, la subida tenía su propio `<progress>` y una
  línea de estado en la tarjeta «Subir un respaldo», y la importación de Backuply, «Traer al almacén» y «Enviar a un
  destino» sólo se veían en la tabla «Trabajos» (una barra de 120 px). Ahora todo eso usa el panel de avance, con el mismo
  marcado y estilos, en el lugar de la acción: el panel es uno solo en la página y el script lo pone en el hueco
  (`data-progress-slot`) de la sección donde se hizo (la de la subida, «Importar», «Restaurar un archivo suelto» o
  «Respaldos guardados en los destinos»), que se abre; en «Respaldos» («Traer al almacén» o «Enviar a» de una fila), bajo
  «Respaldar ahora». Al pedir una importación, traer, enviar o «Agregar al listado», el panel dice ya que empieza (y un
  doble clic manda una sola petición); la acción vuelve a la pantalla con `?job=<trabajo>` y el panel lo sigue al cargar,
  también si terminó en esa misma petición (hasta 15 minutos después). Sin `?job=`, al cargar toma la importación, la
  descarga o el envío en curso (el primero de la cola) y, en el sondeo, uno que empezó en otra pestaña, por REST o WP-CLI
  si el panel no enseña nada. Una restauración en curso manda: el panel la sigue a ella y la subida espera.
  - **La subida** (`assets/upload.js`, que pinta en el panel por `window.digitalisimoBackupsPanel`) tiene tres fases:
    «Subida» llena la barra hasta el 85 % con los bytes enviados de los totales, la velocidad de los últimos 30 s y el
    tiempo restante («24,0 MB de 39,2 MB · 1,8 MB/s · quedan unos 8 s»); un corte dice «Se reintentará en 4 s (2 de 6); lo
    recibido no se sube otra vez» y la nota se va al volver. «Comprobación» no tiene pasos medibles: lo subido sigue lleno,
    el resto de la barra se mueve (`data-waiting`, sin `aria-valuenow`, con «sin pasos medibles» en `aria-valuetext`) y el
    paso dice en qué va: lo que la comprobación anota en la sesión (`check`: abrir el ZIP o descifrar el `.dgbk`, cada
    archivo contra el manifiesto y la base de datos en seco, «Origen → este sitio», el registro) y, dentro, lo que la
    validación informa al motor («Verificando archivo 120 de 5 000», como mucho cada 2 s, por
    `Digitalisimo_Backups_Jobs::$observer`, sólo mientras dura). «Registro» es el SHA-256 de lo comprobado y la fila. El
    panel nunca ofrece «Cancelar» mientras el servidor comprueba (no se podría).
  - **El resultado:** «Respaldo subido y verificado», qué fila quedó en la lista (fecha, tamaño, de dónde viene), cómo
    restaurarlo y «Restaurarlo», que abre esa fila con «Restaurar» desplegado (`?tab=backups&restore=<archivo>`). O el
    motivo: «El respaldo se descartó» (no es válido), «Respaldo subido, sin registro» (un `.dgbk` de otra clave sin su
    frase, con «Agregarlo a la lista»), «Respaldo de Backuply subido» con «Importarlo ahora» (la misma acción que su fila
    en «Respaldos de Backuply»: la importación se sigue en el mismo panel), 507 (sin espacio: la subida se conserva para
    continuarla o descartarla) y 504 tras tres cortes (con la orden de WP-CLI).
  - **Se conserva su robustez:** fragmentos en el byte que espera el servidor, reintentos con espera, el cierre que
    responde 202 o no responde (se consulta el estado a la vez y el panel lo dice), plazos por petición, la comprobación
    que nadie hace (se vuelve a cerrar y se dice). Recargar a media subida enseña «Subida en pausa» (lo recibido y qué
    hacer; elegir el mismo archivo sigue desde ahí sin que la barra retroceda); recargar a media comprobación vuelve a ella
    y la sigue hasta su resultado (la tarjeta lleva en `data-sessions` las subidas sin terminar de la cuenta, sin rutas, y
    la sección se abre); si nadie la comprueba ya, «La comprobación se interrumpió» con «Terminar la comprobación» (cierra
    sin subir otra vez; la frase, si hace falta, se escribe antes en la tarjeta). Lo que terminó mientras se recargaba se
    enseña una vez (este navegador recuerda su última subida).
  - **La importación, traer y enviar:** sus fases como pasos (las de `Digitalisimo_Backups_Import_Job`: descompresión,
    comprobación del archivo, base de datos, ZIP convertido, manifiesto; las de `fetch`: conexión con el destino, descarga,
    comprobación, entrada en el almacén; las de `send`: comprobación del respaldo, copia al destino), el paso dentro de la
    fase, los cortes («El trabajo sigue en el servidor aunque esta pestaña no lo vea»), «Cancelar» sólo en las fases que
    se pueden cancelar y, si la sesión deja de valer, que hay que recargar o entrar. Al terminar, sin recargar: lo
    importado o traído y dónde quedó («Ver en «Restaurar un archivo suelto»», o «Restaurarlo» si es una fila de este
    sitio), sus avisos, y «Ver la lista actualizada» cuando la lista cambió.
  - **Lo que no es un trabajo:** «Agregar al listado» comprueba el archivo en su propia petición (minutos con uno grande): el
    panel dice que lo comprueba (fases «Comprobación» y «Registro», indeterminada, con cuánto lleva y, pasados 40 s, qué
    hacer) y el resultado es el aviso de «Respaldos» y su fila. Un conjunto de UpdraftPlus se importa como uno de
    Backuply (el panel sigue el trabajo `import` con sus fases) y su resultado es una fila «Importado» de la lista.
- **«Volver a la copia previa» tras una restauración que terminó bien.** Abre la fila de la copia previa
  (`?restore=<copia>&undo=<trabajo>`) con lo mismo que se restauró ya marcado: tras restaurar por partes, sólo esas partes,
  plugins, temas o medios de sitios (`undo_parts`, `undo_plugins`, `undo_themes`, `undo_sites`), nunca «Todo», y el aviso
  de la fila dice qué vuelve y qué no se toca (y, si la copia previa no tiene un plugin o tema que trajo la restauración,
  que esta vuelta no lo retira); restaurada entera, que vuelve todo el sitio y se pierde lo que cambió después (pedidos,
  comentarios, entradas o usuarios nuevos). Lo mismo dicen el resultado del panel y el título del enlace. Se confirma con
  RESTAURAR, como cualquier restauración (`assets/screen.js`).
- **Que el avance no se pierda.** Con el testigo de la restauración (la cookie `digitalisimo_backups_restore`, `HttpOnly`,
  `SameSite=Lax`) el panel la sigue durante el mantenimiento y tras el cambio de tablas: si la sesión o el nonce dejan de
  valer («-1», «0», 401/403), pasa al tick por testigo (`admin-ajax.php?action=digitalisimo_backups_restore_tick`), que da
  a quien conserva su sesión de gestión («Conservar mi acceso») nonces nuevos (`nonces`: la cola, «Respaldar ahora» y
  «Volver a la copia previa») y dice si la conserva (`manager`); sin ella, al terminar pide iniciar sesión para ver el
  resultado completo. El 503 de la puerta del mantenimiento de una restauración trae la cabecera
  `X-Digitalisimo-Backups-Restore: maintenance`: sólo ése se dice como el mantenimiento de la restauración (una pestaña
  sin el testigo; se consulta cada 30 s y esas peticiones también despiertan la restauración); otro 503 (el hosting, una
  actualización de WordPress), un corte de red o un 5xx se dicen como «El servidor no responde» con la hora del último
  contacto y siguen reintentando; tras 5 fallos, qué hacer (con el 503 de la restauración, no recargar: se vería la página
  de mantenimiento de WordPress en lugar del panel). Si
  ni la sesión ni el testigo sirven, lo dice, ofrece «Iniciar sesión» y deja de consultar: nunca una barra quieta sin
  explicación. Lo que el panel recibe en cada tick es `Digitalisimo_Backups_Jobs::screen_view()` (tramos, tiempo, qué se
  restaura, copia previa, la restauración de la que es vuelta y por qué, la que la sigue, «a medio cambiar» y, sólo para
  quien gestiona Backups, el informe); REST y WP-CLI siguen con `view()`. Sin rutas del servidor ni el testigo.
- **Quién recibe el testigo y cuándo llega.** Sólo el navegador que pide la restauración (la pantalla; o el cliente de
  REST, con `maintenance_token`), en la cookie. Nadie más: ni otra pestaña u otro administrador al abrir la pantalla, ni
  la consulta del estado, ni el tick de la cola. El testigo es un pase del mantenimiento, y aun así sólo para la pantalla
  de Backups y sus llamadas (ver «Mantenimiento»). Nunca va en el HTML de la página (el script no lo necesita: el tick
  por testigo es del mismo origen y lo lleva la cookie). La pantalla lo manda **antes** de pedir la restauración (sólo
  sin otro trabajo en curso, para no pisar la cookie de otra) y el caso de uso encola con ese mismo testigo (también la
  reconstrucción de un punto incremental y su restauración). `setcookie()` sólo deja la cabecera en cola: **llega** si
  PHP alcanza a responder algo, la respuesta normal (a los 25 s como mucho), una redirección o la página de un error de
  PHP (memoria agotada, error fatal: PHP responde 500 con sus cabeceras). **No llega** si el proceso muere sin responder
  (el hosting lo mata con SIGKILL: LVE de CloudLinux, el límite de LiteSpeed/LSAPI, el OOM killer) o si un proxy o CDN
  corta antes (nginx o Cloudflare con 502/504): el navegador recibe la página de error del proxy. La restauración sigue
  igual en el servidor. Qué hacer entonces: volver a Backups; mientras no entra en mantenimiento (la verificación y la
  copia previa, que suelen durar minutos), el panel la toma y la sigue con la sesión; ya en mantenimiento, ese navegador
  ve la página de mantenimiento de WordPress hasta que termine (la terminan WP-Cron, las visitas y el cron del sistema, o
  `wp digitalisimo-backups jobs run`), y una pestaña de Backups que ya estaba abierta lo dice en su panel («esta pestaña
  no tiene su testigo… se vuelve a consultar cada 30 s») y, al terminar, dice cómo acabó o que hay que recargar o iniciar
  sesión. Mientras la petición que la empieza no responde, el panel dice que empieza y, pasados 40 s, qué hacer si el
  navegador muestra un error; a los 60 s, si la navegación se canceló, «Restaurar» vuelve a estar disponible.
- **Lo que da el tick por testigo sin sesión de gestión** (alguien sin sesión, con la de otro usuario o con la cookie de
  otro navegador): sólo esa restauración y lo que la sigue con el mismo testigo (su vuelta a la copia previa; en una
  migración, la migración que la espera): estado, fase, porcentaje, tramos, tiempo, partes, el nombre del respaldo que se
  restaura y el paso dentro de la fase, sin rutas del servidor ni otros nombres de archivo (quedan en «…»); nunca otros
  trabajos, errores, la copia previa, la causa de una vuelta ni nonces. Un reintento, o un paso que trae el texto de un
  error (de MySQL o del motor, con datos del sitio), dice sólo «Se reintentará (2 de 5) a las 10:20.» o «En curso: base
  de datos.»; los nombres con guion bajo (tablas) también quedan en «…». Terminada, durante 15 minutos, el estado, la fase
  donde se detuvo y un texto general («Entra al escritorio para ver el detalle»). El testigo vale en la cookie o en el
  cuerpo `POST` de la pantalla, nunca en la URL: el de la URL del tick de WP-Cron queda en los registros de acceso.
- **Cuánto dura la cookie.** 48 horas, y cada tick de esa restauración (o de la reconstrucción de su punto) que la trae la
  renueva, con sesión (el tick de la cola, la consulta del estado, abrir la pantalla) o con el testigo: así quien vuelve a
  una restauración que se quedó en mantenimiento sin visitas ni cron la sigue viendo. Terminada, se queda los 15 minutos
  en que sus pestañas sin sesión (también otra del mismo navegador) reciben el resultado y se borra en el primer tick
  después, o antes al abrir la pantalla (con sesión: el panel enseña el resultado). También se borra si la restauración no
  llega a empezar (un archivo que no está, un paquete que no sirve) o termina en la misma petición, y al cerrar sesión.
  Pero si terminó mal y el sitio quedó a medio cambiar (el mantenimiento sigue puesto con ese testigo), no se borra: la
  pantalla y los ticks la renuevan, porque con ella el navegador entra, llega a Backups y vuelve a la copia previa. Una
  respuesta que ya manda un testigo nuevo (la migración que encola su restauración) no lo borra.
- **Qué restaurar** (restaurar por partes): entre la confirmación y «Opciones», plegado («Qué restaurar: todo»), así que
  el panel sigue enseñando sólo la frase, la confirmación y el botón. Dentro, «Todo» marcado y las siete partes con lo
  que reemplaza cada una; en el panel abierto de un ZIP que se puede leer (`?restore=<archivo>`, o «Elegir plugins, temas
  o sitios concretos», que lo abre con `parts=1`), los plugins y temas del respaldo y, en una red, sus sitios con medios.
  El script marca y desmarca («Todo» marca las partes; una parte entera y sus concretos se excluyen), pone el resumen
  «Se restaura sólo: …. Lo demás no se toca.» junto a la confirmación y deja a la vista sólo los avisos de coherencia que
  aplican (sin JavaScript se leen todos y manda «Todo»). «Restaurar un archivo suelto» tiene las mismas partes enteras.
- **Franja de avisos.** Una sola `div.notice` arriba reúne, en una línea cada uno y con su detalle plegado:
  - el estado de una restauración (con «Volver a la copia previa» cuando el sitio quedó a medio cambiar);
  - la configuración pendiente o «sin automatizaciones activas» tras restaurar (H23), con «Aplicar la del respaldo»,
    «Programar» y «Descartar»; con lo pendiente, lo que se pierde al aplicarla va a la vista (nunca plegado) y aplicarla
    pide escribir `APLICAR` (H26, 1.0.75);
  - las credenciales de los destinos que no se abren o siguen sin cifrar;
  - las actualizaciones automáticas retenidas, pospuestas o sin respaldo previo.
  Los avisos de escritorio de esas dos últimas cosas no se repiten en la pantalla de Backups.
- **Pestañas de antes.** `security` y `notifications` abren «Ajustes» con su sección; `migrate` abre «Herramientas» con
  «Migrar» abierto (y `?open=<sección>` abre cualquier sección). Un formulario de «Ajustes», de «Herramientas», de la conexión principal o
  de «Respaldos guardados en los destinos» lleva `digitalisimo_backups_return` y, al guardar, vuelve a su pestaña y
  sección; una pestaña desconocida se ignora, y una sección que no es de esa pestaña también.
- **Subsitio de una red.** Una línea («Los respaldos de esta red se hacen desde la administración de red») y el
  enlace a Backups de la red: antes pintaba 4 179 px con el botón deshabilitado y los ZIP de la red como «sin
  registro».
- **Textos.** Ningún texto visible por defecto pasa de 140 caracteres: lo largo se pliega en «Más», «Detalle»,
  «Cómo obtener …» u «Opciones». Una advertencia nunca se pliega (con `<strong>`, la clase
  `digitalisimo-backups-warning` o un `notice`): se lee entera. Los mensajes que nombran la pantalla usan las rutas nuevas («Backups → Herramientas →
  Migrar», «Backups → Ajustes → Cifrado y firma», «Backups → Destinos», «Herramientas → «Restaurar un archivo
  suelto»»); en REST y WP-CLI sólo cambia ese texto, no el código ni la forma de la respuesta.
- **Sin cambios de fondo.** Los `name`, las acciones de admin-post, los nonces, las capabilities, REST, WP-CLI y las
  opciones son los de antes; los secretos siguen sin llegar al HTML. Los ID que usan los scripts se conservan.

## REST y WP-CLI

Las dos superficies llaman a los mismos casos de uso que la pantalla (`Digitalisimo_Backups_Service`), sin repetir pasos
del motor: alcance, comprobaciones previas, la cola de «Trabajos», la apertura del paquete de «Seguridad» y la
restauración con copia previa. Crear y ejecutar una automatización encolan un trabajo, como los botones de la pantalla;
restaurar y verificar trabajan en la misma petición.

| REST (`/wp-json/digitalisimo-backups/v1`) | WP-CLI | Qué hace |
| --- | --- | --- |
| `GET /status` | `wp digitalisimo-backups status [--format=json]` | Si la instalación puede respaldarse completa (y por qué no), operación y trabajos en curso, ubicación de `wp-config.php`, destinos, cifrado, «sólo firmados», origen de la clave (`wp-config`, `passphrase` o `none`), credenciales de los destinos (`credentials`: `none`, `encrypted`, `pending`, `unprotected` o `needs_reentry`, y `credentials_notice` con qué hacer, nunca un valor), último respaldo y automatizaciones. `restoring` y `restore` (`state`: `none`, `running`, `interrupted`, `rollback`, `failed`, `failed_midway`, `rolled_back` o `cancelled`, con fase, avance, copia previa y `notice`) dicen qué pasa con una restauración sin terminar o que no terminó bien. Desde 1.0.63, `notifications`: si avisan los fallos y los éxitos y si el correo es propio (`custom`) o el de administración (nunca la dirección). |
| `GET /backups` | `wp digitalisimo-backups list [--fields=…] [--format=…]` | Historial, del más reciente al más antiguo: tamaño, SHA-256, destino, alcance, contenedor (`zip` o `dgbk`), firma, huella corta de la clave, si falta la clave (`needs_secret`), bloqueo y si es restaurable aquí. `origin` dice si se hizo aquí (`created`), se subió (`uploaded`), se agregó a mano desde el almacén (`added`) o se importó; los dos primeros llevan `uploaded` (`origin`, la etiqueta «Subido» o «Agregado», cuándo, por qué vía, de qué dirección, si se verificó, si está firmado con una clave de este sitio, si es de este mismo sitio y si se restaura aquí). WP-CLI lo pone en la columna `origin` («subido de https://…», «agregado a mano»), sólo en `--format=table`: `csv`, `json` y `yaml` sin `--fields` dan las mismas columnas que antes (revisión B5). Desde 1.0.63, `copies` enumera las copias (la local, si el ZIP sigue en el almacén, y la remota con su estado: `ok`, `pending`, `failed`, `cancelled` o `legacy`), `destination` es a dónde se envió y `restorable` sólo exige el ZIP local completo (en WP-CLI, la columna `copies`: «local, google»). |
| `POST /backups` (`destination`, `network`, `incremental`, `full_every`, `full_days`) | `wp digitalisimo-backups create [--destination=…] [--incremental [--full-every=N] [--full-days=D]] [--network] [--async] [--porcelain]` | Encola el respaldo completo de la instalación o de la red (con `incremental`, un punto incremental de la cadena de los manuales, que también es un punto de restauración completo: ver «Incrementales»). REST responde 202 con el trabajo; WP-CLI lo hace avanzar hasta que queda verificado (y copiado, con destino remoto) o, con `--async`, sólo lo encola. |
| `GET\|POST /backups/<archivo>/verify` (`secret`, `addresses`, `parts`, `plugins`, `themes`, `sites`) | `wp digitalisimo-backups verify <archivo> [--secret-file=…\|--secret-stdin] [--addresses=current\|backup] [--parts=…] [--plugins=…] [--themes=…] [--sites=…]` | Sin tocar el sitio, las mismas comprobaciones del paquete que la restauración: SHA-256 del historial, firma o registro, descifrado completo de un `.dgbk`, entradas, CRC y SHA-256 de cada una contra el manifiesto, manifiesto v3 estricto y el SQL en seco. Informa la confianza, la confirmación que pedirá, si las condiciones de esta instalación lo admiten (`problems` dice qué cambiar) y, en `relocation`, «Origen → este sitio» y qué se reescribiría al restaurarlo (direcciones, rutas del servidor, prefijo, sitios de la red). Desde 1.0.63, `wp_config`: las constantes de `wp-config.php` que difieren entre el respaldo y este servidor (WP-CLI las lista, sin valores secretos ni rutas). Restaurar por partes: `parts` dice qué trae el respaldo (`available`: partes, plugins, temas y, en una red, sitios con medios), qué reemplazaría la selección pedida (`replaces`, con los plugins y temas que se retirarían y si están activos), qué no toca (`untouched`), lo elegido que el respaldo no trae (`missing`, también en `problems`) y los avisos de coherencia (`coherence`); WP-CLI lo imprime antes de la línea de éxito. |
| `POST /backups/<archivo>/restore` (`confirm`, `network`, `secret`, `adopt_secret`, `addresses`, `keep_access`, `keep_admins`, `parts`, `plugins`, `themes`, `sites`, `site`, `super_admins`, `network_secrets`, `into`, `address`) | `wp digitalisimo-backups restore <archivo> --confirm=… [--network] [--secret-file=…\|--secret-stdin] [--adopt-secret] [--addresses=current\|backup] [--[no-]keep-access] [--[no-]keep-admins] [--parts=…] [--plugins=…] [--themes=…] [--sites=…] [--site=<id>] [--super-admins=none\|managing\|all] [--network-secrets] [--into=new\|<id>] [--address=…] [--from=<destino>]` | Restauración por pasos (ver «Restauración por pasos») con la copia previa bloqueada. REST avanza lo que cabe en la petición y responde 202 con `restoring`, el trabajo (`job`) y `maintenance_token` (el testigo que deja pasar sus ticks durante el mantenimiento; también llega como cookie) si sigue, o 200 con el resultado si terminó; `POST /jobs/tick` o la pantalla la terminan. WP-CLI la hace avanzar hasta terminar. `RESTAURAR` para un archivo firmado o registrado aquí; `RESTAURAR SIN FIRMA` para uno sin firma ni registro. Con `adopt_secret` o `--adopt-secret`, la frase escrita firma y cifra los respaldos nuevos. Un respaldo de otra dirección, carpeta o prefijo se reubica: `addresses` `current` (por defecto, el sitio conserva sus direcciones) o `backup` (conserva las del respaldo); la respuesta lleva `relocation` con lo reescrito por tabla, las cachés vaciadas y la comprobación final, y el aviso lo resume. Otro valor responde 400 (`addresses`). Desde 1.0.76, `keep_access` (por defecto `true`; en WP-CLI, el usuario de `--user`) conserva la cuenta de quien restaura con el respaldo de otra instalación; la ruta de acceso de este sitio se conserva siempre en otro sitio (ver «Quien restaura sigue entrando»); la respuesta (202 tras 25 s de trabajo como mucho, o 200) lleva `follow`, la ficha de lectura del trabajo, y al terminar `access` con «Cómo entrar ahora». Desde 1.0.79, `keep_admins` conserva también a los administradores de este sitio (ver «Los administradores de este sitio siguen entrando»): `verify` lleva antes `access` (de qué instalación es, `identity`: `same`, `likely` u `other`; quiénes conservarían su acceso, `default`, `newer` y `unsealed`) y el `access` final, `kept_accounts`, `merged_accounts`, `merged_with`, `created_accounts`, `renamed_backup` y `likely_same` (sólo nombres de usuario). Sin decirlos, `keep_access` y `keep_admins` están activos salvo con un respaldo que parece de este mismo sitio (revisión A3: misma dirección, prefijo y carpeta o base de datos sin la identidad de esta instalación), donde hay que pedirlos (`true`, `--keep-access --keep-admins`). El respaldo de una red en un WordPress individual (ver «Restaurar una red en un WordPress individual»): `site` (el sitio de la red; por defecto el principal), `super_admins` (`none`, `managing`, `all`) y `network_secrets`; otro respaldo con ellos responde 400 (`site`). En una red, el respaldo de un sitio se importa como un sitio de la red (ver «Importar un sitio en una red»): `into` (`new`, por defecto, o el número del sitio que se reemplaza) y `address` (la del sitio nuevo). Restaurar por partes (ver «Restaurar por partes»): `parts` (lista o texto con comas: `database`, `core`, `plugins`, `themes`, `uploads`, `mu-plugins`, `content`; sin ella o con `all`, todo), `plugins` y `themes` (concretos) y `sites` (medios de sitios de la red); una selección inválida responde 400 (`parts`) y lo concreto que el respaldo no trae, 422, sin tocar nada; la respuesta lleva `parts` (qué se restaura, qué no y los avisos de coherencia). WP-CLI imprime antes qué reemplaza, qué no toca y los avisos. |
| `POST /backups/<archivo>/register` (`confirm`; `secret` y `network` en el cuerpo) | `wp digitalisimo-backups register <archivo> --confirm=<confirmación> [--secret-file=…\|--secret-stdin] [--network]` | «Agregar al listado»: un archivo del almacén sin fila pasa a la lista («Agregado», `origin` = `added`) tras la validación de archivos no confiables de la subida; 201 con lo mismo que `finish`. `confirm` es `AGREGAR SIN FIRMA` (o `AGREGAR` si está firmado con una clave de este sitio): sin ella, 400 `register_confirm` con el aviso «No sabemos quién puso este archivo en el almacén». En una red pide el alcance de red (`network`, `--network`; si no, 400 `scope`). 400 (`register_name`) si no es un nombre de respaldo del almacén, 400 `register_secret` si es un `.dgbk` de una clave que este sitio no tiene y falta su frase, 400 `secret_wrong` si la frase es equivocada, 404 si no está, 409 si ya está en la lista (`register_listed`), si su contenido ya está en ella con otro nombre (`register_duplicate`) o si su SHA-256 cambió entre antes y después de comprobarlo (`register_changed`), 422 si no pasa la validación (`register_invalid`: el archivo sigue en el almacén), 507 `upload_space` si no hay sitio para descifrarlo y 500 `upload_error` o `storage` si falla el servidor. |
| `POST /backups/<archivo>/send` (`destination`, `network`) | `wp digitalisimo-backups destinations send <archivo> --to=<destino> [--network]` | «Enviar a un destino»: copia al destino remoto un respaldo de la lista que aún no tiene copia remota, con el trabajo `send` (por tramos, reanudable y verificado por el destino); 200 con `sent` si terminó, 202 con el trabajo si sigue (WP-CLI espera a que termine). 404 si no está en la lista o el destino no existe, 409 (`send_copy`) si ya tiene su copia remota, si otro trabajo vivo la está copiando o si no tiene su archivo en el almacén, 502 (`send_failed`) si falló. Cancelado, la fila queda como estaba y se puede volver a enviar. En una red pide el alcance de red. |
| `POST /backups/<archivo>/fetch` (`network`) | `wp digitalisimo-backups destinations fetch <archivo> [--from=<destino>] [--network]` | Desde 1.0.62, «Traer al almacén»: descarga en streaming la copia remota de una fila del historial, la compara con su SHA-256 registrado y la deja en el almacén privado para verificarla o restaurarla; si ya está, no hace nada. Escribe en el almacén de toda la instalación: en una red pide el alcance de red, como crear o restaurar, y toma el cerrojo de operaciones (409 si hay otra en curso). Si la conexión de la fila se eliminó, responde 410 con qué hacer. Desde 1.0.69 es un trabajo `fetch` por fragmentos con reanudación: 200 con el resultado si terminó en la petición, 202 con el trabajo si sigue (lo terminan `POST /jobs/tick`, la pantalla o WP-Cron); WP-CLI espera a que termine. |
| `GET /destinations` | `wp digitalisimo-backups destinations list [--format=…]` | Desde 1.0.62: cada destino remoto (la conexión principal de cada tipo y las adicionales) con su tipo, nombre, si está listo y, si sus credenciales no se abren, qué volver a escribir; nunca un valor secreto. |
| `POST /destinations/<id>/test` | `wp digitalisimo-backups destinations test <id>` | Desde 1.0.62, «Probar conexión» de una conexión guardada: sube un archivo pequeño, lo verifica, lo descarga, lo busca al listar y lo borra (502 con el motivo si falla). |
| `GET /automations` | `wp digitalisimo-backups automation list` | Automatizaciones y su próxima ejecución. Con `time`, la hora fija del sitio (vacía si no tiene); `retain_unit` (`points` o `chains`) y `retain_estimate` (en WP-CLI, la columna `estimate`): lo que guarda «Conservar» (ver «Incrementales» → «Retención»). |
| `POST /automations` · `POST /automations/<id>` (`schedule`, `time`, `destination`, `retain`, `retain_unit`, `mode`, `full_every`, `full_days`, `remote_only`, `enabled`, `network`) | `wp digitalisimo-backups automation add\|update [<id>] [--schedule=…] [--time=…] [--destination=…] [--retain=…] [--retain-unit=points\|chains] [--mode=full\|incremental] [--full-every=…] [--full-days=…] [--[no-]remote-only] [--[no-]enabled] [--network] [--porcelain]` | Crear (201) o cambiar una automatización, como sus formularios (mismas reglas y el mismo tope de «Conservar», avisado en `notice`, como «cadenas» en una «Completo cada vez»); al cambiar, lo que no se envía se queda como está, y lo guardado se programa en WP-Cron. Una frecuencia, un destino, un modo o una unidad que no existen, un número que no es un entero de su rango (`retain` 1–100, `full_every` 1–60, `full_days` 1–90; igual en WP-CLI), una automatización parcial anterior o la 51.ª dan 400; en una red, `network`. |
| `POST /automations/<id>/run` (`network`) | `wp digitalisimo-backups automation run <id> [--network] [--async] [--porcelain]` | «Ejecutar ahora»: encola la automatización (202), como `create`. |
| `GET /jobs` (`limit`) · `GET /jobs/<id>` | `wp digitalisimo-backups jobs list [--limit=…] [--fields=…] [--format=…]` · `wp digitalisimo-backups jobs get <id> [--format=json]` | Trabajos sin terminar y los últimos terminados, con la vista de la tarjeta «Trabajos» (estado, fase, avance, reintento, archivo o error) más destino, automatización y si se cifra. Desde 1.0.76, `GET /jobs/<id>` también responde sin sesión a la ficha de lectura que dio `restore` o `migration/pull` (cabecera `X-Digitalisimo-Backups-Job-Token`, sin `Authorization`; en la URL, 400), aunque el sitio esté en mantenimiento o los usuarios hayan cambiado; `jobs get` da el estado y el informe de un trabajo (WP-CLI no depende de los usuarios de WordPress). |
| `POST /jobs/<id>/cancel` | `wp digitalisimo-backups jobs cancel <id>` | Como «Cancelar»: uno en cola termina ya; uno en curso se detiene en su siguiente punto de control; uno ya verificado y registrado no se cancela (409). |
| `POST /jobs/tick` | `wp digitalisimo-backups jobs run [--quiet]` | Hace avanzar la cola: REST da un paso con el presupuesto de una petición web, como el navegador con la pantalla abierta; WP-CLI sigue sin límite de tiempo hasta que no queda trabajo listo (sirve para el cron del sistema en un hosting que corta las peticiones largas). |
| — (pantalla: «Volver a la copia previa») | `wp digitalisimo-backups jobs rollback [--network]` | Desde 1.0.64: recupera un sitio que quedó a medio cambiar (una restauración que falló después del cambio y cuya vuelta a la copia previa no se pudo hacer o falló): encola otra vuelta a su copia previa, sin hacer otra, con el mismo testigo del mantenimiento, y la hace avanzar (WP-CLI hasta terminar). Sin una restauración a medio cambiar responde 409; sin su copia previa en el almacén, 422. |
| `POST /sites/<id>/extract` (`network`, `super_admins`, `network_secrets`, `destination`; en el cuerpo, `secret`) | `wp digitalisimo-backups extract <id> --network [--super-admins=none\|managing\|all] [--secret-file=…\|--secret-stdin] [--network-secrets] [--destination=…] [--async] [--porcelain]` | «Extraer como WordPress individual» (ver «Extraer un sitio de la red»): sólo en una red, desde el sitio principal, con el alcance de red y, en REST, un superadministrador. `super_admins` es `none` por defecto. La frase propia del paquete (`secret`) sólo en el cuerpo de la petición (en la URL, 400) o por archivo o entrada estándar; con el cifrado de la red activo es obligatoria. REST responde 202 con el trabajo (409 si ese sitio ya tiene una extracción pendiente); WP-CLI lo hace avanzar hasta que queda verificado. `verify` de un paquete así añade `extract` (sitio, usuarios, bloqueados, plugins, mu-plugins, drop-ins, ajustes materializados, claves no copiadas y lo que no viajó). |
| `POST /uploads` (`name`, `size`, `sha256`) · `GET /uploads` · `GET /uploads/<id>` · `POST\|PUT /uploads/<id>/chunk` (`offset`; cuerpo en bruto o archivo `chunk`) · `POST /uploads/<id>/finish` (`secret`) · `DELETE /uploads/<id>` | `wp digitalisimo-backups upload list [--format=…]` · `upload finish <id> [--secret-file=…\|--secret-stdin]` · `upload cancel <id>` (para subir, se copia el archivo al almacén) | Desde 1.0.63: subir un respaldo por fragmentos al almacén privado. `POST /uploads` responde 201 con `id`, `chunk_size` y `received`; cada fragmento va en `offset` = lo ya recibido (si no, 409 con `received`); `finish` lo valida como archivo no confiable y responde con el nombre en el almacén, la confianza, la palabra de confirmación, `problems`, `relocation` y `wp_config`, o 422 si se descartó; repetido, devuelve lo mismo. Desde la rama `backups/uploaded-in-list` el respaldo queda además en la lista: `registered` y `listed` (`true`), `date` (la de su creación), `origin` (`uploaded`), `vouched` (`uploaded` si no tiene una firma válida de este sitio), `confirmation` `RESTAURAR`, `restorable`, `uploaded` y `duplicate` (el mismo contenido ya estaba en la lista: no se guardó otra copia y `file` es el suyo). Con la subida conservada: 507 `upload_space`, 400 `secret_wrong`, 500 `upload_error`; 202 `upload_validating` mientras otro proceso la comprueba y 504 `upload_timeout` tras tres cortes (se termina con `wp … upload finish`, sin límite de tiempo). `GET /uploads/<id>` dice `phase` (`uploading`, `validating`, `done`, `rejected`), `validating`, `attempts`, `error` y, cerrada, `result`; `GET /uploads` lista las de todas las cuentas (`mine`). La frase de un `.dgbk` sólo va en el cuerpo de `finish`. |
| `GET /restore-config` · `POST /restore-config/apply` · `POST /restore-config/discard` (`network`) | `wp digitalisimo-backups restore-config status\|apply\|discard [--network]` | Desde 1.0.73 (H23): tras restaurar el respaldo de otra instalación, la configuración de Backups que traía y no se aplicó (automatizaciones y conexiones) y si el sitio quedó sin automatizaciones activas. Aplicar la deja con sus automatizaciones en pausa; descartar la olvida. Desde 1.0.75 (H26), `automations` cuenta las automatizaciones activas de la configuración del respaldo (las que `apply` deja en pausa y cuenta en `paused`) y `message` dice también lo que se pierde al aplicarla; la pantalla pide escribir `APLICAR`, REST y WP-CLI no (su orden ya es explícita). |
| `POST /destinations/sync` (`destination`) · `GET /destinations/sync` | `wp digitalisimo-backups sync [<destino>] [--format=…]` | Desde 1.0.69 (B2, I13): lista los respaldos de DIGITALÍSIMO de cada destino con conexión completa (o de uno) y guarda el índice que muestra la pantalla; `GET` devuelve lo último sincronizado sin llamar a los destinos. Por destino: nombre, fecha, recuento, `importable`, `registered`, `other_sites` y el error si no respondió (conserva su lista anterior). Ninguna ruta, identificador remoto ni secreto. |
| `GET /destinations/<id>/backups` | `wp digitalisimo-backups destinations backups <id> [--format=…]` | Desde 1.0.69: los respaldos de DIGITALÍSIMO del destino, listados ahora: `name`, `size`, `site` y `date` (lo que dice el nombre, una pista), `origin` (`this`, `other`, `unknown`), `registered`, `local` y `state` (`local`, `registered` o `importable`). |
| `POST /destinations/<id>/backups/<nombre>/fetch` (`network`) | `wp digitalisimo-backups destinations fetch <nombre> --from=<id> [--network]` · `wp digitalisimo-backups restore <nombre> --from=<id> --confirm=…` | Desde 1.0.69 (B1b, B2): trae al almacén un respaldo del destino, de este sitio o de otro, con el trabajo `fetch` (por fragmentos y con reanudación). Uno de este sitio se comprueba por el SHA-256 de su historial y entra con su nombre; uno de otro sitio pasa la validación de archivos no confiables y entra «sin registro» (`trust`, `confirmation`, `compatible`, `problems` en la respuesta). `restore --from` lo trae y lo restaura en la misma orden. |
| `GET /backuply` · `POST /backuply/import` (`name`, `source`) · `POST /backuply/fetch` (`connection`, `name`) · `DELETE /backuply/<nombre>` | `wp digitalisimo-backups backuply list [--format=…]` · `backuply import <nombre> [--source=backuply\|store] [--async] [--porcelain]` · `backuply fetch <destino> <nombre>` · `backuply delete <nombre>` | Desde 1.0.68 (I9): si Backuply está en el sitio (`detected`, `installed`, `active`) y sus respaldos que se pueden importar, de su carpeta (`source: backuply`) y de `backuply/` del almacén (`store`), con fecha, tamaño, si su archivo de información dice base de datos y archivos, la URL de origen y, si ya se importó, el ZIP (`imported`); nunca una ruta. `import` encola la conversión (202 con el trabajo, `kind: import`; 409 si ya se importa o hay una restauración en curso); WP-CLI la hace avanzar hasta terminar e imprime el ZIP y cómo restaurarlo. `fetch` trae un `.tar.gz` de un destino al almacén en una sola petición (los grandes, con WP-CLI). Ver «Importar respaldos de Backuply». |
| `GET /migration` | `wp digitalisimo-backups migration status [--format=json]` · `migration keys` | Migración: claves (identificador, estado, caducidad y destino; nunca su valor), migración en curso, la que se puede deshacer, «Permitir HTTP», el registro y las tablas apartadas (`kept_tables`: juegos, tamaño y cuándo se borran solas). |
| `POST /migration/keys` (`hours`, `network`) | `wp digitalisimo-backups migration create-key [--hours=…] [--key-file=…] [--network]` | Genera una clave de migración y la devuelve **una sola vez** (201, `Cache-Control: no-store`); WP-CLI la imprime o la deja en un archivo nuevo 0600. |
| `POST /migration/keys/<id>/revoke` | `wp digitalisimo-backups migration revoke <id>` | Revoca una clave: deja de servir, su paquete y su clave envuelta se borran y su trabajo se cancela. |
| `POST /migration/pull` (`key`, `confirm`=`MIGRAR`, `network`, `keep_access`, `keep_admins`, `site`, `into`, `address`) | `wp digitalisimo-backups migrate --from-key-file=…\|--from-key-stdin [--network] [--yes] [--async] [--porcelain] [--[no-]keep-access] [--[no-]keep-admins] [--site=<id>] [--into=new\|<id>] [--address=…]` | «Migrar desde otro sitio»: comprueba la clave con el origen y que los sitios son compatibles, y encola la migración (202); WP-CLI la hace avanzar hasta terminar. Quien migra y los administradores de este sitio siguen entrando (encendidos por defecto). Si el origen es una red y este WordPress es individual, `site` elige el sitio de la red que se migra (por defecto el principal); si el origen es un individual y este WordPress es una red, `into` y `address` dicen cómo entra (sitio nuevo o reemplazando uno, como al restaurar). La clave sólo en el cuerpo (en la URL, 400 `key_in_url`) o en un archivo o STDIN (`--from-key=` es un error). |
| `POST /migration/undo` (`confirm`=`DESHACER`, `network`) | `wp digitalisimo-backups migration undo [--network] [--yes]` | «Deshacer la migración»: restaura la copia previa de la última migración recibida. |
| `POST /migration/cleanup` (`dry_run`, `network`) | `wp digitalisimo-backups migration cleanup [--dry-run] [--network] [--yes] [--format=json]` | Desde 1.0.72: borra ya las tablas apartadas del registro (las de una migración o un «Deshacer»; nunca otra tabla ni las de una restauración en curso) y devuelve las borradas (`tables`, `count`, `bytes`), las que esperan (`kept`), los errores, las que tienen nombre de apartada y no están en el registro (`unregistered`) y lo que queda (`kept_tables`). `dry_run` sólo dice cuáles; borrar pide el alcance de red en una red. WP-CLI pide confirmación sin `--yes`. Ver «Tablas apartadas». |
| `POST /migrate/source/{hello,package,step,finish,release}` · `GET /migrate/source/download` | — | API del sitio de origen para el destino, autorizada sólo por la clave de migración (cabecera `X-Digitalisimo-Migration: <id>.<credencial>` y `X-Digitalisimo-Migration-Client: <trabajo>`), sin la sesión de WordPress. `download` responde 206 con los bytes del paquete (`Range`, hasta 16 MiB por fragmento, `X-Digitalisimo-Package-Sha256`). |
| `GET /pre-update` | `wp digitalisimo-backups pre-update status [--format=json]` | Desde 1.0.70, respaldo antes de actualizar: ajustes por tipo (`core`, `plugin`, `theme`: `all`, `auto` u `off`) y `max_age` (horas), el respaldo reciente válido (`fresh`), el trabajo que se espera (`job`), las actualizaciones automáticas retenidas (`retained`, `retained_since`), si están pospuestas por un fallo (`postponed`, `failure`, `failed_at`) y hasta cuándo las manuales no esperan (`skip_until`). |
| `POST /pre-update` (`core`, `plugin`, `theme`, `max_age`) | `wp digitalisimo-backups pre-update set [--core=…] [--plugin=…] [--theme=…] [--max-age=…]` | Guarda los ajustes; un valor desconocido responde 400 y no cambia nada. `max_age` admite 1, 6, 12, 24, 48 o 168 horas. |
| `POST /pre-update/backup` (`network`) | `wp digitalisimo-backups pre-update run [--network]` | El respaldo previo ahora: si ya hay uno reciente válido, 200 con `state=ready`; si no, lo encola (o espera al respaldo completo que ya está en curso) y responde 202 con el trabajo. WP-CLI lo hace avanzar hasta terminar. |
| `POST /pre-update/skip` (`minutes`, `network`) | `wp digitalisimo-backups pre-update skip [--minutes=…] [--network]` | «Actualizar sin respaldo»: durante 1 a 60 minutos (15 por defecto) las actualizaciones manuales no esperan respaldo. Las automáticas siguen esperando uno. |

- **Hora exacta con poco tráfico.** WP-Cron sólo corre cuando el sitio recibe visitas, así que una automatización con
  hora fija sale a esa hora o en la primera visita después. Para una hora exacta, programa el cron del sistema (en
  Webuzo, «Cron») con la cuenta del sitio: `*/5 * * * * cd /ruta/de/wordpress && wp cron event run --due-now --quiet`
  ejecuta lo vencido (las automatizaciones y el tick de la cola) y `wp digitalisimo-backups jobs run --quiet` hace
  avanzar la cola hasta vaciarla. Define `DISABLE_WP_CRON` sólo si ese cron corre siempre.
- **Autorización.** REST usa la autenticación de WordPress: con cookie exige el nonce `wp_rest` en `X-WP-Nonce`, y
  también sirven las contraseñas de aplicación. Cada ruta pide la capability de la pantalla (`manage_network_options`
  en una red, `manage_options` en un sitio individual): sin sesión responde 401 y sin permiso, 403. WP-CLI corre con la
  cuenta del sistema, que ya controla los archivos y `wp-config.php`; como cualquier comando que escribe archivos, debe
  ser la del servidor web: con `--allow-root`, los ZIP y lo restaurado quedarían de root y WordPress no podría
  reemplazarlos.
- **Contexto.** En una red, el historial, las automatizaciones y la cola son del sitio principal: un subsitio (otra URL
  de REST o `--url`) responde 400 y su `status` lo explica. Crear, restaurar y ejecutar abarcan todos los sitios y piden
  `network=true` o `--network`; en un sitio individual ese alcance se rechaza. Cancelar o hacer avanzar un trabajo no
  abarca más que la cola, así que no lo pide. Con varias redes en la misma base de datos, el respaldo las abarca todas:
  sólo responde el sitio principal de la red principal, porque administrar una red secundaria no autoriza a copiar ni a
  reemplazar las demás, y el motor tampoco exporta desde ella (vista con avance, cron y automatizaciones).
- **Cola.** Un respaldo manual o una automatización nunca tienen dos trabajos sin terminar: el segundo responde 409 con
  el identificador del primero (`data.job`). El trabajo anota su origen (`rest` o `cli`) y lo continúan el navegador,
  WP-Cron, `POST /jobs/tick` o WP-CLI; con otra operación en el almacén, un paso responde `busy` y WP-CLI espera y
  vuelve a probar. Restaurar se niega con un trabajo pendiente o en curso (409): hay que cancelarlo o esperar.
- **Frase o clave.** Sólo hace falta para un respaldo cifrado o firmado con una clave que este sitio no tiene, y se usa
  tal cual. En REST va en el cuerpo de la petición (JSON o formulario): en la cadena de consulta quedaría en los
  registros del servidor y del proxy, así que se rechaza (400, `secret_in_url`) sin usarla. En WP-CLI se lee de un
  archivo (`--secret-file`, hasta 64 KiB, sin el salto de línea final) o de la entrada estándar (`--secret-stdin`, sin
  eco en una terminal); `--secret=<valor>` es un error, porque quedaría en la lista de procesos y en el historial del
  shell. Un `.dgbk` cuya clave no tiene el sitio responde, sin la frase y antes de tomar el bloqueo, 400
  `secret_required` con la huella corta de la clave (`data.key`) y dónde va la frase en esa superficie.
- **Respuestas.** Los resúmenes (estado, historial, trabajos, verificación y automatizaciones) no llevan la ruta del
  almacén ni identificadores remotos: de una copia remota sólo se nombra el proveedor. Ninguna respuesta ni salida lleva
  la frase, la clave, su envoltura ni la huella completa (de una clave sólo se nombran sus 8 primeros caracteres),
  tampoco el error de una frase equivocada. Un aviso que impide respaldar nombra la carpeta que hay que corregir. Un
  archivo se busca sólo dentro del almacén: un nombre con ruta o un enlace simbólico que salga de él responde 404.
- **Errores.** Responden con el mensaje del motor y un código estable, `digitalisimo_backups_<motivo>` (los que vienen
  de una automatización conservan los suyos, `digitalisimo_backup_*`):
  - 400: alcance (`scope`, `main_site`), destino (con credenciales que no se abren, el mensaje dice qué volver a escribir), automatización parcial, confirmación (`confirm`, `confirm_unsigned`),
    `secret_required`, `secret_in_url` o identificador de trabajo no válido.
  - 403: sin permiso, o un archivo sin firma con «Restaurar sólo respaldos firmados» (`signed_only`).
  - 404: archivo, automatización o trabajo inexistente.
  - 409: otra operación en curso o un trabajo activo al restaurar (`busy`), respaldo ya pendiente (`duplicate`),
    automatización desactivada o trabajo que ya no se puede cancelar.
  - 422: instalación no respaldable (`not_ready`; también al restaurar, porque la copia previa es un respaldo completo,
    y con el cifrado activo y sin clave), paquete que no supera las comprobaciones o frase que no corresponde
    (`invalid`), y restauración rechazada antes de tocar el sitio (`restore_rejected`).
  - 500: fallo del motor o del almacén, y restauración que falla después de la copia previa (`restore_failed`, con lo
    que se recuperó).

  WP-CLI termina con código 1 y el mismo mensaje.
- **Almacén.** Sin `DOCUMENT_ROOT` (WP-CLI y cron), la carpeta privada sale de `DIGITALISIMO_BACKUPS_STORAGE_DIR` o de la
  ruta que registró la pantalla (ver «Almacenamiento local»).

Ensayo en WordPress Playground (`tests/playground/backups-coverage.sh`), sobre el motor de 1.0.59: WordPress 7.1.4,
PHP 8.5 y SQLite, en un sitio individual y en una red con un subsitio, todo por HTTP real. Pasaron 99 comprobaciones
(45 en el sitio individual y 54 en la red, 395 s). Con E1 (1.0.63) se repitió con `addresses` en `verify` y `restore` (REST con la validación de WordPress, WP-CLI
con la suya): 109 comprobaciones, 320 s, todo correcto. El ensayo corta el loopback de WP-Cron (un mu-plugin de `setup.php`)
para que la cola sólo avance cuando él lo pide; sin ese corte, en el sitio individual WP-Cron terminó por su cuenta el
trabajo encolado por REST y el de `create --async` antes de que el ensayo los cancelara.

| Qué | Resultado |
| --- | --- |
| Autenticación | Sin sesión, 401. Cookie sin nonce, 401 (WordPress la trata como anónima). Nonce falso, 403. Cookie con nonce, 200. |
| Contraseñas de aplicación | De admin, 200. De una editora, 403. En la red, de un administrador del sitio principal que no administra la red, 403. |
| Cola por REST | `POST /backups` responde 202 con el trabajo y un segundo, 409 con el identificador del primero. `GET /jobs` lo lista y `POST /jobs/tick` lo termina (ZIP de 39 MB en 21 a 25 s). `POST /jobs/<id>/cancel` cancela uno en cola, y repetirlo responde 409. |
| Respaldo y restauración por REST | El respaldo del trabajo queda en el historial, restaurable, y `verify` lo da por íntegro y registrado sin nombrar rutas del servidor. La frase en la URL se rechaza (400) sin repetirla. Un cambio posterior vuelve atrás al restaurar (25 a 28 s), con su copia previa. |
| «Seguridad» | Con un `.dgbk` pequeño cifrado con una frase que el sitio no tiene: `verify` y `restore` sin ella responden 400 `secret_required` con la huella corta y dónde va la frase, y WP-CLI nombra `--secret-file` y `--secret-stdin`. Una frase equivocada da 422 sin repetirla. Con la buena, en el cuerpo o en `--secret-file`, lo descifrado no es un ZIP: la validación lo rechaza (422) y `.staging` queda vacía. Ninguna respuesta lleva la frase ni la huella completa. |
| Red por REST | Sin `network=true`, 400. El subsitio responde 400 y su estado explica por qué. |
| WP-CLI real | Sinopsis tomadas del PHPDoc. `restore` sin `--confirm` no corre. `create --porcelain` hace avanzar la cola hasta terminar (19 a 20 s) y su respaldo aparece primero en el historial de REST. `create --async` deja el trabajo en cola, `jobs list` lo muestra primero y `jobs cancel` lo cancela. En la red, sin `--network` o desde el subsitio, falla con el motivo. |
| Medios de un subsitio | Con `upload_path` fuera de `ABSPATH`, el estado nombra el sitio, el ajuste y la carpeta que calcula WordPress, y `POST /backups` responde 422 sin exportar. Con su valor original, la red vuelve a estar lista. |

## Respaldo antes de actualizar

Desde 1.0.70 (brecha I1 frente a Backuply, que sólo lo hace con el núcleo): si está prendido, antes de actualizar
WordPress, un plugin o un tema hay un respaldo completo reciente y válido de la instalación (o de la red), o se crea uno con
la cola de «Trabajos». Código: `includes/class-backups-pre-update.php` y `assets/pre-update.js`.

**Apagado por omisión** (pedido del dueño del 2026-12-03: un respaldo completo antes de cada actualización, manual o
automática, resultaba muy molesto, sobre todo en sitios pesados). La función se queda, pero los tres tipos vienen en
`off`; quien la quiera la prende en «Ajustes → Antes de actualizar» (o con REST o `pre-update set`). Apagado no cuesta
nada: las automáticas no se retienen, `upgrader_pre_download` y WP-CLI no esperan, el script de las pantallas de
actualización no se carga y no hay aviso fijo, franja ni prueba de «Salud del sitio». La tarjeta lo dice en una línea:
«Apagado: no se hace un respaldo antes de actualizar. Para prenderlo, abre «Cambiar» y elige cuándo.» Lo guardado desde
este cambio lleva la marca `format` (2) en el ajuste. **Puesta al día de una sola vez** (`upgrade()`, en `init` del
escritorio, el cron y WP-CLI, y antes de guardar el ajuste por cualquier vía; la marca de que ya corrió es aparte,
`digitalisimo_backups_pre_update_off_done`, para que una escritura del estado anterior a ella, como «sin respaldo» por
REST, no la salte): un ajuste guardado antes, sin la marca, queda en `off` en los
tres tipos aunque dijera `all` o `auto` (conserva `max_age`; mientras no corre, `settings()` ya lo lee como `off`), y un
estado de antes libera las automáticas retenidas o pospuestas (vuelve a programar `wp_maybe_auto_update`), quita la
ventana sin respaldo del tope y el fallo anotado, y con eso el aviso fijo. Un respaldo previo en curso no se cancela:
termina y queda en el historial, sin retener nada. Un sitio que nunca guardó el ajuste no recibe uno (si no, al
restaurar parecería tener configuración propia). Lo que se guarde después lleva la marca y no se vuelve a tocar; en una
red, ajuste y estado son de la red (`sitemeta`). Apagar los tres tipos en Ajustes también suelta lo retenido, y apagado la tarjeta no enseña retenidas, la ventana sin respaldo, un fallo viejo ni «Actualizar sin respaldo». Restaurar
un respaldo de antes del cambio (de esta instalación) trae su ajuste sin la marca: se vuelve a apagar.

**Respaldo reciente válido.** Completo, de esta instalación (de la red, en Multisite), creado aquí (no importado ni una
copia previa a restaurar; uno subido sólo si es de este mismo sitio: firmado con una clave de su llavero y con su misma
dirección, ruta y prefijo, `upload.same_site`, y entonces cuenta la fecha de su creación), con fecha dentro de la antigüedad máxima (`max_age`: 1, 6, 12, 24, 48 o 168 horas; 24 por defecto; en
una tienda conviene 1 a 6 h) y con su ZIP en el almacén con el tamaño registrado y la estructura sana (empieza por una
cabecera local de ZIP y termina con el directorio central; un `.dgbk`, con la cabecera DGBK v1), o, si sólo queda en el
remoto, con su copia remota verificada. Los avisos de archivos que cambiaron o desaparecieron durante el respaldo
(`files_changed`, `files_missing`: una caché, un CSS regenerado) no lo descalifican; descartarlo repetiría respaldos
completos sin fin. Además, el respaldo previo que terminó bien dentro de la antigüedad máxima cuenta aunque su fila ya no
aparezca, siempre que su archivo siga en el almacén y sano; si se borró o se dañó, se permite **un** respaldo previo más
en esa ventana y, después, cuenta igual hasta que la ventana termina (nunca respaldos completos sin fin). El SHA-256 se
comprobó al crearlo; aquí no se relee el archivo entero. Si ya hay
un respaldo completo en curso (manual o de una automatización), se espera a ése en vez de hacer otro. Los respaldos
previos tienen su propia retención (tres) y no cuentan en la retención global de los respaldos del usuario.

**Ajuste por tipo.** Núcleo, plugins y temas por separado: «Manuales y automáticas» (`all`), «Sólo
automáticas» (`auto`) o «Nunca» (`off`, por defecto desde el 2026-12-03). Se configuran en la tarjeta «Antes de actualizar» de la pestaña Backups, por REST
o por WP-CLI (ver «REST y WP-CLI»). Ajustes y estado son de toda la instalación: `sitemeta` en una red, que se gestiona
desde la administración de red o el sitio principal. Consultar el estado (`GET /pre-update`, la tarjeta,
`pre-update status`) sólo lee: no encola ni libera nada.

**Actualizaciones automáticas.** Los filtros `auto_update_core`, `auto_update_plugin` y `auto_update_theme` (prioridad
100, después de los de otros plugins) sólo deciden dentro de `wp_maybe_auto_update` y sólo cuando WordPress iba a
actualizar; en las listas de plugins o en Salud del sitio no cambian nada, y nunca convierten un «no» en «sí». Sin respaldo
reciente, la actualización se retiene (el filtro devuelve `false`) y se encola **un** trabajo `pre-update` (destino local):
la petición no espera ni hace el respaldo, que avanza por ticks (WP-Cron, la pantalla, REST o WP-CLI) con el presupuesto
de siempre, por debajo de los 30 s del hosting, y que caduca a las 72 h en vez de a las 24 h del motor (un hosting lento
con poco cron). Al terminar bien, el tick vuelve a programar `wp_maybe_auto_update` y la siguiente pasada actualiza sin
otro respaldo. Si el respaldo falla o se cancela, las actualizaciones quedan **pospuestas**: no se relanza nada, el aviso
de fallo de Backups añade que están pospuestas y la siguiente comprobación de WordPress (unas dos veces al día) vuelve a
intentar el respaldo; un respaldo completo válido hecho entretanto las libera en el siguiente tick. Si ni siquiera puede
encolarse (por ejemplo, el cifrado activo sin clave), se posponen igual y llega un correo propio, como mucho uno cada 12
horas.

- **Tope.** Con **48 h** desde la primera retención o **dos respaldos previos fallidos seguidos**, WordPress actualiza
  igual: se abre una ventana de 24 h en la que las automáticas no esperan ni se reintenta el respaldo previo, y llega el
  correo «Actualizado sin respaldo previo» con el motivo y lo que esperaba, **aunque los avisos de fallos estén
  apagados**.
- **Nunca se retienen** el núcleo menor de la misma rama (`x.y.z` → `x.y.z+1`, las de seguridad), lo que WordPress.org
  fuerza (`autoupdate`) ni el propio Backups (la única vía para recibir el arreglo de un fallo de Backups; tampoco espera
  en una actualización manual). El filtro `digitalisimo_backups_pre_update_exempt` permite añadir otras.
- **Aviso fijo** en el escritorio (sitio y red), para quien gestiona los respaldos, mientras haya automáticas en espera o
  pospuestas y durante la ventana sin respaldo; no depende del correo.
- El correo de WordPress «hay una versión nueva» del núcleo sólo se calla mientras el primer respaldo está en marcha; con
  las actualizaciones ya pospuestas, WordPress avisa como siempre.
- En la red, sólo decide el sitio principal (donde WordPress corre las automáticas) y el respaldo abarca la red entera.

**Actualizaciones manuales.** En Escritorio → Actualizaciones, Plugins y Temas (también los de la red),
`assets/pre-update.js` retiene el botón «Actualizar» de los formularios (no «Ocultar esta actualización» ni «Mostrar de
nuevo») y la actualización por AJAX (`wp.updates.ajax`, también en lote) de un tipo con `all`, pide el respaldo previo y, si
hace falta, lo hace avanzar mostrando su avance (cada consulta es un tick corto dentro del límite de la petición); al
terminar, envía la actualización (sin `event.submitter`, con el campo `upgrade` que WordPress exige). Si falla, pregunta
si actualizar sin respaldo: con «Aceptar», el servidor deja actualizar sin respaldo durante 15 minutos (`skip`); con
«Cancelar», el formulario no sale y la página lo recuerda: no vuelve a pedir el respaldo ni a preguntar, y cada
actualización por AJAX (o un nuevo envío) la rechaza el servidor con el motivo del fallo, sin encolar otro respaldo. En el
servidor, `upgrader_pre_download` es la garantía para cualquier otro camino (sin JavaScript, un enlace directo de
`update.php`): sin respaldo reciente, encola el respaldo y rechaza esa actualización con un error que explica que el
respaldo está en marcha y dónde seguirlo; si el respaldo previo falló hace menos de 15 minutos, responde con ese motivo sin
encolar otro (lo reintentan «Crear el respaldo previo» en la pantalla, `POST /pre-update/backup` o `pre-update run`).
Instalar algo nuevo y las traducciones no esperan. «Actualizar sin respaldo» vale sólo para la cuenta que lo pidió en la
web y, pedido en WP-CLI, para la consola (con cualquier `--user`, nunca en la web); queda en el registro y nunca deja
pasar una automática. Sin `event.submitter`, el script usa el último botón pulsado del formulario; si no lo sabe, el
formulario sale tal cual y decide el servidor.

**WP-CLI.** En `wp core update`, `wp plugin update` y `wp theme update`, el respaldo previo se hace en `before_invoke`,
antes de que el actualizador ponga el sitio en mantenimiento, y sólo si hay algo que actualizar (sin contar Backups; en
`core update`, una oferta `upgrade`, una versión pedida o un paquete) y no es `--dry-run`,
en el mismo proceso, sin límite de tiempo y con su avance en la salida. La guarda de cada elemento nunca respalda con
`.maintenance` presente (los visitantes verían un 503): sin respaldo reciente, rechaza con el motivo. Si el respaldo
falla, el motivo queda para todo el proceso: cada elemento del lote se rechaza con él, sin otro respaldo, hasta
`wp digitalisimo-backups pre-update skip`. Con `--url` de un subsitio, el respaldo, la cola y el historial son los del
sitio principal, y la espera termina con el motivo si el respaldo no avanza en 20 minutos. El marcador `.maintenance` de
la raíz nunca entra en un respaldo.

**Pruebas.** `tests/backups-pre-update.php` y `tests/backups-pre-update-review.php` (motor real; la segunda, los
hallazgos de la revisión adversaria; las dos guardan `all` explícito), `tests/backups-pre-update-off.php` (apagado por
omisión sin ningún costo, `all` guardado igual que antes y la puesta al día de una sola vez, también en red), `tests/backups-pre-update-ui.mjs` (el script) y el ensayo
`tests/playground/backups-pre-update.sh` en un WordPress real, individual y en red, con los actualizadores de WordPress y
un plugin de prueba con paquetes locales: `Plugin_Upgrader` se rechaza hasta que la cola termina el respaldo y después
actualiza; `wp_maybe_auto_update` real retiene la automática, la cola respalda, vuelve a programarse y la pasada
siguiente actualiza sin otro respaldo; con el respaldo fallido queda pospuesta con correo y la siguiente pasada lo
reintenta; con dos fallos seguidos actualiza igual; el núcleo menor no espera; `bulk_upgrade()` de un plugin activo
desde WP-CLI no respalda con el sitio en mantenimiento, y desde un subsitio el respaldo es el del sitio principal.

**Límites.** La validez del respaldo reciente se mira por fecha, tamaño, estructura del ZIP y copia remota verificada, sin
releer su SHA-256. Un respaldo con `files_changed` (carpetas de código que cambiaron mientras se respaldaba, quizá con una
versión a medias) cuenta como válido, igual que uno con `files_missing`: es la contrapartida de no repetir respaldos
completos sin fin en un sitio con caché. Tras el respaldo previo de más que se permite en una ventana, uno borrado o dañado
cuenta igual hasta que esa ventana termina (24 h por defecto). Las automáticas sólo se retienen dentro de `wp_maybe_auto_update` (WP-Cron o `wp cron event run`); un
plugin que llame directamente a `WP_Automatic_Updater::run()` fuera de esa acción no pasa por aquí (el filtro
`digitalisimo_backups_pre_update_auto_context` lo permite), y un plugin que se actualice a sí mismo fuera de esa acción
cuenta como manual. Reemplazar un plugin o un tema subiendo un ZIP («Reemplazar el actual con el subido») cuenta como
instalación y no espera. Los gestores remotos (MainWP, ManageWP, Jetpack) ven el rechazo con el motivo hasta que el cron
termina el respaldo. `plugin-install.php` y el personalizador no cargan el script: su «Actualizar» lo frena el servidor
con el motivo, sin la espera con avance.

## Restaurar en otro dominio

Desde 1.0.63 (E1). Un respaldo completo se puede restaurar en otro servidor, otro dominio, otra ruta y con otro
prefijo de tablas, en un sitio individual o en una red. El motor es `Digitalisimo_Backups_Relocate`
(`includes/class-backups-relocate.php`), con su contrato en el PHPDoc; lo reutilizarán la migración en un clic y
«extraer un sitio de la red».

**Cuándo se aplica.** Al restaurar, se compara el origen del respaldo (su manifiesto y, sobre todo, lo que dice su
propio SQL: `home` y `siteurl` de cada sitio, `blogs`, `site` y `subdomain_install`, leídos en la pasada en seco del
guardián) con esta instalación. Si coinciden direcciones, rutas y prefijo, nada cambia respecto a versiones anteriores.
Si no:

- Por defecto, el sitio **conserva sus direcciones** (las de este servidor) y las del respaldo se cambian por ellas.
- «Conservar las direcciones del respaldo» (pantalla), `addresses=backup` (REST) o `--addresses=backup` (WP-CLI) deja
  las URL del respaldo. Las rutas del servidor y el prefijo de tablas siguen siempre a este servidor: son hechos de la
  instalación, no una preferencia. Si `wp-config.php` de este servidor define `WP_HOME` o `WP_SITEURL`, esas constantes
  son «las direcciones de este sitio» y siguen mandando después de restaurar, también con la opción del respaldo.
- La pantalla de Restaurar dice en cada archivo «origen … → este sitio» y, al elegirlo, qué se reescribirá; `verify`
  lo devuelve en `relocation` (REST) o lo escribe (WP-CLI). Después de restaurar, el aviso resume lo hecho y la pantalla
  muestra el informe por tabla («Última restauración en otro dominio», `digitalisimo_backups_last_relocation`).

**Qué se reescribe.**

- **URL**: `https://origen.com/ruta` → `https://destino.com/otra`, también `http://`, `//origen.com` (protocolo
  relativo, queda `//destino.com`), `www.origen.com`, JSON con barras escapadas una y dos veces (`https:\/\/…`, como el
  `_elementor_data` de Elements) y URL codificadas una y dos veces (`https%3A%2F%2F…`, `https%253A%252F%252F…`,
  conservando `%2f` o `%2F`, también con el puerto codificado, `localhost%3A8080`). Un puerto por defecto explícito
  (`https://origen.com:443/`, `http://origen.com:80/`) es el mismo origen. El host compara sin mayúsculas y sólo
  completo: `origen.com` no toca `origen.com.mx`, `miorigen.com`, `cdn.origen.com`, `origen.com:8443` ni
  `ftp://origen.com`. La ruta compara hasta un límite de segmento (`/blog` no toca `/blogs` ni `/blog.html`). Un sitio
  que se queda en su dirección (un par igual) no lo cambia el par más corto de su host.
- **PHP serializado**: se recorre el formato (nunca `unserialize()`, así que ningún objeto del respaldo se instancia y
  ningún `__wakeup` o `__destruct` corre) y cada cadena se reescribe con su longitud en bytes recalculada, también
  serializados dentro de cadenas serializadas (hasta 16 niveles) y con multibyte. Las claves de un array que son URL (un
  mapa de redirecciones) también cambian, salvo que chocaran con otra clave del mismo array.
- **Rutas del servidor**: `ABSPATH` (y su ruta real), `wp-content` y `uploads` del origen → las de este servidor, con
  límites (`/var/www/origen2` no se toca), sólo donde las guardan WordPress y los plugins: un valor que **es** una ruta
  (empieza por ella y no sigue texto), en cualquier tabla y dentro de un serializado; y, en ajustes y metas (`options`,
  `sitemeta`, `*meta`), una ruta dentro de un texto o JSON si va seguida de `/wp-content`, `/wp-includes`, `/wp-admin` o
  `/wp-config.php`. El contenido público (`post_content`, extractos, comentarios) y un tutorial que nombra la ruta no
  cambian, y un origen de un solo segmento (`/wordpress`, el de Playground) nunca se cambia dentro de un texto, porque
  se confunde con un enlace relativo (`href="/wordpress/"`). Un valor que es la URL `file://` de una ruta
  (`file:///home/…/wp-content/uploads/woocommerce_uploads/`, el directorio aprobado de descargas de WooCommerce en
  `wc_product_download_directories`) cuenta como la ruta misma, en cualquier tabla, también con barras de JSON (H11 del
  ensayo E2: quedaba con la ruta del origen y un producto descargable con archivo local quedaba fuera del directorio
  aprobado); un `file://` citado en un texto no cambia. El manifiesto trae las rutas desde 1.0.63 (bloque `origin`).
- **Prefijo de tablas**: cada tabla del origen se crea, vacía y llena con el prefijo de este sitio (el guardián cambia
  el identificador exacto que leyó, también en `REFERENCES` de una clave foránea). Cambian `{prefijo}user_roles` de cada
  sitio y en `usermeta` todas las claves que empiezan por el prefijo (`{prefijo}capabilities`, `{prefijo}N_user_level`,
  lo que escribe `update_user_option()`). Las claves de permisos que el respaldo ya traía con el prefijo de **este**
  sitio (`{prefijo-destino}capabilities`, `user_level` o `user_roles` de otra instalación: una tabla de usuarios
  compartida o un cambio de prefijo anterior) no se aplican, porque darían permisos que el usuario no tenía en el sitio
  restaurado; de otra clave repetida queda la del sitio restaurado. El otro WordPress que use en esta base el prefijo
  del origen no se toca. Un prefijo distinto ya no impide restaurar.
- **Tablas ajenas**: el respaldo guarda todas las tablas de la base del origen. Al restaurar en otro dominio, servidor o
  prefijo, las que no tienen el prefijo del origen (otra aplicación u otro WordPress de aquella base) **no se
  restauran**: las de este servidor con el mismo nombre no se borran ni se recrean. `verify`, la pantalla y el informe
  las nombran antes de confirmar. Restaurar en el mismo sitio, sin reubicar, las sigue restaurando como antes.
- **Red**: con el dominio y la ruta de la red de este servidor, `site`, `sitemeta.siteurl`, `blogs` y `home`/`siteurl` de
  cada sitio, todo **durante la importación**, fila por fila: ningún punto de la restauración deja unas tablas de la red
  en un dominio y otras en el otro. Por subdirectorios, `origen.com/uno/` pasa a `destino.com/<ruta de la red>uno/`; por subdominios,
  `uno.origen.com` pasa a `uno.destino.com`; también la meta `source_domain` de cada usuario (el dominio, sin esquema,
  del sitio donde se registró). Un sitio con dominio propio (`cliente.com`) se queda como está.
- **Cachés**: transitorios (`options` y `sitemeta`), `rewrite_rules` de cada sitio (WordPress las regenera en la
  siguiente visita: es `flush_rewrite_rules` sin depender del `$wp_rewrite` de otro sitio, que `switch_to_blog()` no
  cambia), las metas `_elementor_css`, `_elementor_element_cache` y `_elementor_page_assets`, las opciones
  `_elementor_assets_data`, `elementor-custom-breakpoints-files` y `_elementor_global_css`, los archivos de
  `uploads[/sites/N]/elementor/css/` (Elements los regenera) y la caché de objetos. El CSS de las fuentes locales de
  Google (`elementor/google-fonts/css/`) se reescribe. En un sitio individual cuya ruta cambia, el bloque de WordPress de
  `.htaccess` se regenera como al guardar los enlaces permanentes, como último paso: en algunos hostings escribir
  `.htaccess` recarga el servidor web (OpenLiteSpeed de Webuzo) y corta la petición en curso. Las cachés de página y de
  recursos optimizados que viajan en el respaldo (`wp-content/cache/`: WP Super Cache, W3TC, WP Rocket, Autoptimize;
  `wp-content/litespeed/`) llevan las direcciones del origen: con otras direcciones se vacían. Después de cualquier
  restauración se pide a LiteSpeed que purgue su caché (cabecera `X-LiteSpeed-Purge` y la acción del plugin LiteSpeed
  Cache); por WP-CLI sólo queda la acción del plugin.
- **Archivos de configuración del servidor** (en la raíz de WordPress: `.htaccess`, `.user.ini`, `php.ini`,
  `wordfence-waf.php`), al extraerlos: las rutas y las direcciones del origen cambian por las de este servidor (también
  el host escapado de un `RewriteCond`, `^www\.origen\.com$`), y un `auto_prepend_file` o `auto_append_file` cuyo
  archivo no existirá aquí queda comentado con un aviso: si no, PHP daría un error fatal en cada petición, también en el
  escritorio desde el que se restauraría la copia previa. El cortafuegos de Wordfence del respaldo queda apuntando a este
  servidor (su `wordfence-waf.php` viaja); si el del respaldo se desactiva y este servidor tenía uno que funcionaba en
  ese archivo, se conserva el de este servidor.

**Qué no se reescribe, y por qué.**

- La columna `guid` de las entradas: WordPress pide no cambiarla (identifica la entrada en los lectores de feeds).
- Los correos (`hola@origen.com`, `admin_email`, `user_email`): un buzón vive en el DNS del dominio, no en el servidor
  web; cambiarlo rompería el inicio de sesión por correo, los avisos y los pedidos.
- El dominio como texto, sin esquema ni `//` («visita origen.com»): es redacción, no una dirección.
- Un serializado dañado (longitudes que no cuadran): se deja intacto, porque reescribirlo como texto lo rompería más. Un
  objeto `C:` (Serializable: su contenido es un formato propio de la clase) y un anidamiento de más de 16 serializados o
  512 arrays también se dejan e informan.
- Las rutas del servidor en el contenido público y en textos libres (ver «Rutas del servidor»), y las de un origen en
  Windows (`C:\xampp\htdocs\…`).
- Base64, entidades HTML (`&#x2F;`) y otras codificaciones propias de un plugin.
- Las tablas dentro de comentarios ejecutables con otro prefijo: se rechazan antes de tocar nada. Las vistas sí cambian de
  prefijo: se crean al final del cambio (ver «Restaurar en otro servidor de base de datos»).
- Las rutas del servidor de un respaldo anterior a 1.0.63: su manifiesto no las trae (las URL sí se reescriben).
- Un conjunto de UpdraftPlus: se importa a un ZIP de Backups (con el origen de la cabecera de su SQL: dirección, ABSPATH,
  prefijo y red) y ese ZIP se reubica como cualquier otro (ver «Importar de UpdraftPlus»).
- Las reglas de nginx o del `.htaccess` de una red si cambia la ruta: se avisa.

La comprobación final busca en la base de datos (con `LIKE`) cada host y cada ruta del origen en las tablas de este
sitio y clasifica cada fila candidata con el mismo criterio: `urls` y `paths` (lo que la reescritura habría cambiado y
sigue ahí) deben ser 0; `guid`, `kept` (lo que se deja a propósito, también las rutas en el contenido público), `emails`
y `other` se informan. Un error de la base de datos en la comprobación se avisa; nunca cuenta como 0.

**Comprobaciones previas** (antes de la copia previa y de cualquier escritura, con qué cambiar): sitio individual ↔ red
(salvo el respaldo de una red en un WordPress individual, que restaura un sitio suyo: «Restaurar una red en un WordPress
individual»);
red por subdominios ↔ por subdirectorios («define SUBDOMAIN_INSTALL como …»); `DOMAIN_CURRENT_SITE` o
`PATH_CURRENT_SITE` definidas en `wp-config.php` con otro dominio o ruta que los que tendrá la red (los de este sitio o,
con «conservar las del respaldo», los del respaldo); `SITE_ID_CURRENT_SITE` o `BLOG_ID_CURRENT_SITE` que el respaldo no
tiene; un respaldo sin lista de tablas (formato anterior al v3) con otro prefijo; tablas que acabarían con el mismo
nombre o con más de 64 caracteres; una tabla dentro de un comentario ejecutable que no se puede renombrar
(`verify` responde lo mismo que la restauración); y un valor que menciona el origen y no cabe en la memoria de PHP para
reescribirlo (ver «Escala y fallos»).

**Escala y fallos.** La reubicación ocurre en la importación, sentencia por sentencia y con los literales que comprobó
el guardián, así que la memoria no depende del tamaño de las **tablas** ni hace falta clave primaria, y no hay una
segunda pasada sobre la base de datos. Sí depende del tamaño de cada **valor**: recorrer un serializado grande cuesta de
3 a 19 veces su tamaño. Por eso la pasada en seco mide cada valor que menciona el origen contra lo libre de
`memory_limit` (entre 24, como mucho 32 MiB) y, si alguno no cabe, rechaza la restauración antes de la copia previa
diciendo qué subir; en la importación, uno que se escapara haría fallar la sentencia y volver a la copia previa, nunca
dejaría el sitio a medias por un error fatal. Para una base ya importada, `rewrite_tables()` trabaja por lotes de clave
primaria (simple o compuesta, con el literal según el tipo de la columna), lee grupos de hasta 4 MiB y no toca una
tabla sin clave primaria (la informa). Si algo falla durante la importación, el sitio no cambió (desde 1.0.64 la importación va a tablas temporales);
si falla después del cambio (la red, las direcciones, los archivos), la restauración vuelve sola a la copia previa. La
restauración es un trabajo por pasos que se reanuda tras una muerte, y la red y las direcciones se fijan en las tablas
temporales antes del cambio, así que ningún punto intermedio deja una red sin cargar (ver «Restauración por pasos»;
`backups-relocate-interrupted.php` corta justo después del cambio).

Ensayo en WordPress Playground (`tests/playground/backups-relocate.sh`): WordPress 7.1.4, PHP 8.5, SQLite y núcleo de
Elements 4.3.5, todo por HTTP. Un sitio individual y una red por subdirectorios (con el subsitio `/uno/`), con páginas
de Elements con imagen de fondo, se respaldan por REST en `http://origen.test` (prefijo `wp_`) y se restauran por REST
como archivo suelto de otro servidor en `http://destino.test`, instalado con el prefijo `dst_` junto a otro WordPress
con `wp_` en la misma base. `verify` dice «Origen → este sitio»; después de restaurar (71 y 72 s con el servidor
cargado), las páginas y su CSS regenerado cargan sin `origen.test`, los enlaces internos van al dominio nuevo, ninguna
tabla del sitio menciona el origen salvo `guid` (7 y 13, que la comprobación final encuentra y deja), el otro WordPress
queda intacto, los sitios de la red tienen el dominio nuevo y se inicia sesión con la cuenta del respaldo, con el
escritorio (de la red) y sus permisos: 45 comprobaciones, 574 s, todo correcto. El cambio de ruta del sitio y de carpeta
del servidor y la red por subdominios no caben en Playground (sirve en la raíz, con `ABSPATH=/wordpress` y hosts por
cabecera) y se prueban en `backups-relocate.php`.

### Quien restaura sigue entrando

Desde 1.0.76. El 2026-11-12, en producción, el sitio 1 de la red de digitalisimo.mx se extrajo y se restauró en un
WordPress limpio en la subcarpeta `/wp` (prefijo `wpkx_`) por REST, con la contraseña de aplicación de «admin». El sitio
quedó bien, pero quien lo restauró quedó fuera: «admin» ya no existía, la contraseña de aplicación de «digitalisimo» (que
viajó en el paquete) respondía 401 `rest_not_logged_in`, `/wp/wp-login.php` daba 404 porque viajó la ruta privada de
acceso de la red y el cliente REST no pudo leer el estado final del trabajo. Lo que se hace ahora
(`Digitalisimo_Backups_Restore_Access`, `includes/restore/class-restore-access.php`):

- **La cuenta de quien restaura.** Con el respaldo de otra instalación (otro sitio, un sitio extraído de una red o una
  migración; ver «Mismo sitio» abajo), «Conservar mi acceso» (pantalla, encendido por defecto; también en «Migrar»),
  `keep_access` (REST, activo por defecto salvo con un respaldo que parece de este mismo sitio; en `POST /migration/pull`,
  `true` por defecto) y `--[no-]keep-access` (WP-CLI `restore` y
  `migrate`, con el usuario de `--user`) conservan la cuenta de quien lanza la restauración (en una migración, quien la
  empezó); en 1.0.76 y 1.0.78 sólo esa, y desde 1.0.79 también la de los demás administradores de este sitio (ver «Los
  administradores de este sitio siguen entrando»). Una restauración o migración lanzada sin usuario
  (WP-CLI sin `--user`) no conserva a nadie, aunque después dé un tick otro administrador con la pantalla abierta; el
  informe lo dice. Su fila (hash y correo), sus sesiones (`session_tokens`), sus
  contraseñas de aplicación y su perfil se apuntan en el diario de la restauración antes del cambio de tablas, cifrados
  con la clave de este servidor (AUTH_KEY y SECURE_AUTH_KEY; sin claves propias, tal cual en el diario, que es `0600` en
  el almacén privado, y desde la revisión B2 de 1.0.79 la confirmación lo avisa antes: ver «Los administradores de este
  sitio siguen entrando»), y vuelven tras el SQL, también si el proceso muere entre medias (el diario es idempotente). Queda
  como administrador (y superadministrador en una red, si lo era). Con el mismo hash, las mismas sesiones y las mismas
  claves de `wp-config.php` (que la restauración nunca escribe), la cookie de su navegador sigue valiendo. Las claves y
  sales que WordPress guarda en la base cuando `wp-config.php` no las define (`auth_key`, `logged_in_salt`, `nonce_key`…,
  `secret_key`) son de esta instalación como `wp-config.php`: al restaurar en otro sitio también se conservan (sin ellas,
  en un `wp-config.php` incompleto, la cookie y los nonces dejarían de valer; lo encontró el ensayo de Playground).
- **Choques.** La decisión se toma sobre las tablas restauradas antes de escribir nada y se anota (cifrada) en el diario:
  si el proceso muere a mitad, la pasada siguiente la sigue tal cual (nunca decide otra cosa sobre tablas ya tocadas ni
  suma contraseñas ajenas), y las contraseñas de aplicación, ya filtradas, se escriben primero. *Mismo usuario en el
  paquete y administradora allí* (del sitio o superadministradora): esa cuenta pasa a ser la de quien restaura (su
  contraseña, su correo y sus sesiones, sin marcas `spam`, `deleted` ni `user_status`; mismo ID, así que el contenido
  sigue siendo de esa cuenta) y conserva sus contraseñas de aplicación junto a las de quien restaura. *Mismo usuario y NO
  administradora* (un cliente, un suscriptor): esa cuenta no se toca salvo su usuario, que pasa a uno libre
  («<usuario>-respaldo»; su dueño también entra con su correo), y conserva su ID, su contraseña, su correo, su rol, sus
  contraseñas de aplicación y lo ligado a su ID (segundo factor, inicio social, claves de API de otras tablas); la de quien
  restaura se crea con su usuario y un ID libre. Se renombra la del paquete y no la de quien restaura porque así quien
  restaura conserva su usuario (su cookie y sus clientes REST lo nombran) y el dueño de la otra no gana ni pierde nada
  más que el nombre con el que entraba; fusionarlas daría permisos de administrador a quien inicie sesión en ella por
  otra vía (inicio social, claves de API). *Mismo correo en otra cuenta del paquete*: la cuenta de quien restaura se crea con
  su usuario y su correo, y el informe avisa que entre con el nombre de usuario (WordPress entraría por correo con
  cualquiera de las dos) y que cambie uno antes de editar su perfil. *IDs y autoría*: los IDs del paquete nunca cambian;
  una cuenta nueva toma el siguiente ID libre (el contenido del destino ya no existe, así que no hay autoría que mover).
  *Mismo sitio* es la identidad de la instalación, no la dirección ni el prefijo: la fila del historial hecha aquí con su
  identidad (H23, o una fila anterior a la identidad) y, desde la revisión A3 de 1.0.79, la identidad que lleva el
  manifiesto firmado de cada respaldo nuevo (`installation`: el identificador de installation_stamp(), la dirección y el
  prefijo), que sigue con el archivo aunque vuelva subido, agregado o sin fila. Con un respaldo de este mismo sitio (p.
  ej. tras un hackeo, también si el dueño lo sube otra vez porque el atacante borró el almacén) no se conserva nada:
  vuelven las cuentas, contraseñas y contraseñas de aplicación del respaldo, porque las de ahora pueden estar
  comprometidas (antes, subido, contaba como de otra instalación y conservaba también al administrador que puso el
  atacante). La misma identidad con otro prefijo (un respaldo propio de antes de cambiarlo) *parece* este sitio; y
  también uno sin identidad (de antes de 1.0.79) o con otra (el almacén privado se borró y su identificador cambió) que
  tiene la misma dirección, el mismo prefijo y la misma carpeta de WordPress o el mismo nombre de base de datos. Uno que
  parece este sitio se restaura como el mismo sitio salvo que se pida otra cosa: sin decir `keep_access` ni
  `keep_admins` (las casillas salen desmarcadas en su fila y la confirmación lo dice, con los administradores de ahora
  creados después de la fecha del respaldo), no se conserva ninguna cuenta de ahora; marcándolas (o con `true`), sí,
  porque puede ser otra instalación en la misma dirección (otro servidor). Lo demás (otra dirección, otro prefijo sin la
  identidad, un sitio extraído, una migración) cuenta como otro sitio: quien restaura ya administra este WordPress y lo
  peor que puede pasar es dejarle dentro con su propia cuenta (desmarcando la casilla no se conserva); lo contrario fue el
  incidente. La identidad incluye la dirección del sitio: un respaldo propio de antes de cambiar de dominio o de http a
  https cuenta como de otra instalación. La vuelta a la copia previa nunca conserva nada. H23 (la configuración de
  Backups) sigue decidiéndose sólo por la fila hecha aquí.
- **La ruta de acceso.** Con el respaldo de otra instalación o al reubicar, el sitio conserva siempre la suya (vacía si
  no tenía), con o sin «Conservar mi acceso»: Tools
  (`digitalisimo_tools_site_options`) y SEO (`seo_hide_login_slug`, que aplica mientras Tools no está activo) quedan con
  la de este sitio y la del respaldo no se aplica (en una red, también los valores de la red). Lo que el respaldo no trae
  no se crea, salvo la ruta de Tools si este sitio tenía una y el respaldo ninguna de las dos opciones. La URL de acceso
  efectiva (con la constante de emergencia `DIGITALISIMO_HIDE_LOGIN_DISABLE`) va siempre en el informe.
- **Las contraseñas de aplicación del paquete.** Causa del 401: `WP_Application_Passwords::is_in_use()` lee
  `using_application_passwords` con `get_network_option()`, que en una red vive en `sitemeta`; la extracción no lleva
  `sitemeta`, y sin esa opción `wp_authenticate_application_password()` devuelve sin mirar la cabecera (por eso
  `rest_not_logged_in` y no `incorrect_password`). El hash sí viajaba. Ahora, tras cualquier restauración, si algún
  usuario tiene contraseñas de aplicación, la opción queda activa (también para paquetes ya extraídos con 1.0.75).
- **Seguir el trabajo hasta el final.** `POST /backups/<archivo>/restore` y `POST /migration/pull` devuelven una vez
  `follow`: una ficha de lectura (48 caracteres hexadecimales; sólo se guarda su SHA-256 en el trabajo y en
  `.maintenance`). Con ella en la cabecera `X-Digitalisimo-Backups-Job-Token` (sin `Authorization`), `GET /jobs/<id>`
  lee sólo ese trabajo (y su vuelta a la copia previa, o la restauración de esa migración), sin sesión y sin reanudar
  nada: durante el mantenimiento la puerta deja pasar sólo ese GET al `index.php` de WordPress, sin PATH_INFO, con la
  ruta exacta (`<home>/wp-json/digitalisimo-backups/v1/jobs/<id>` o `?rest_route=` en la portada; ni `wp-login.php/…`, ni
  `admin-ajax.php`, ni `wp-admin/index.php/…`), con WordPress mínimo, y el plugin rechaza cualquier otra ruta con 503; como
  una visita, despierta la restauración; después, aunque los usuarios hayan cambiado. Vale
  mientras el trabajo sigue y 24 h después (7 días como mucho); en la URL responde 400. Para que llegue también detrás de
  un proxy que corta a los 100 s (Cloudflare), la respuesta de `restore` sale tras 25 s de trabajo como mucho
  (`digitalisimo_backups_restore_respond_after`) y lo demás sigue por ticks. Completa H18, que sólo servía a la
  cookie del navegador. WP-CLI no depende de los usuarios de WordPress: `wp digitalisimo-backups jobs get <id>`.
- **Cómo entrar ahora.** El informe (pantalla, respuesta REST, `jobs get`, el aviso persistente del escritorio y de la
  franja de Backups, y el correo) empieza por «Cómo entrar ahora: <URL>» y dice si se conservó el acceso de quien
  restauró, quién puede entrar (los administradores por su usuario y cuántos usuarios hay), qué pasó con la ruta de acceso
  y con las contraseñas de aplicación. Nunca lleva un hash, una contraseña ni la ruta privada del respaldo. Una
  restauración en otro sitio avisa por correo siempre al terminar (aunque los avisos de éxito estén apagados), a quien se
  avisaba en este sitio antes del SQL.
- **La barra de subida.** El cierre de «Subir un respaldo» comprueba el archivo en el servidor (minutos con 350 MB): si
  su respuesta no llegaba nunca (un proxy que retiene la conexión), la barra quedaba quieta aunque `GET /uploads` dijera
  `phase=done`. Ahora el estado se consulta a la vez, la barra queda indeterminada mientras se comprueba y llega a 100 %
  con «Respaldo subido y verificado» en cuanto el servidor termina; cada petición tiene plazo y, si nadie comprueba ya el
  archivo (el proceso murió), se vuelve a cerrar sin subirlo otra vez. Desde la rama `backups/upload-progress` esa barra
  es la del panel de avance de la pantalla (ver «Pantalla» → «Subir e importar con el mismo panel»), con la fase
  «Comprobación» y el paso en el que va.

**Backuply** (Backuply 1.6.0, ZIP oficial de wordpress.org, SHA-256
`1bcd6e28750040d2b83bc60198291ee3970b9513cf1678cebef7aa91ff086794`, leído sin instalarlo): no conserva la cuenta del
destino. Restaura su `wp-config.php` del respaldo (con sus claves) y sólo reescribe en él la base de datos y
`WP_HOME`/`WP_SITEURL` (`restore_ins.php`, `updating_config_file()`); al terminar una restauración «migrando» guarda una
clave de sesión de un solo uso con el ID de quien la lanzó (`main/ajax.php`, `backuply_restore_response()`) y el
navegador que la empezó la canjea por una sesión nueva del usuario **con ese mismo ID en la base restaurada** (o el 1, o
el primer administrador) en `backuply_creating_session()`. No conserva contraseñas ni contraseñas de aplicación ni ayuda a
un cliente REST, y su documentación avisa que «you may be asked to login again»
(https://backuply.com/docs/how-to/how-to-migrate-a-wordpress-site/). Lo pedido aquí (la misma cuenta, su contraseña y sus
contraseñas de aplicación, también por REST) va más allá y no inicia sesión como otra persona.

Límites: un plugin de segundo factor del paquete puede pedirle a la cuenta conservada que lo configure; la cuenta
conservada no recupera sus metas de otros plugins (sólo perfil, credenciales y rol); en una red, las rutas privadas
propias de los subsitios siguen siendo las del respaldo (la del sitio principal y la de la red, las de este sitio); con
`addresses=backup` la cookie del navegador cambia de nombre (otra dirección) y hay que entrar otra vez, con la misma
contraseña; mientras dura el mantenimiento, `GET /jobs/<id>` con la contraseña de aplicación (sin ficha) sigue
respondiendo 503, como cualquier petición sin el testigo.

Pruebas: `tests/backups-keep-access.php` (decisión, el caso de /wp, choques, idempotencia, diario cifrado, muerte tras el
cambio, ficha y puerta del mantenimiento), `tests/backups-upload-ui.mjs` (la barra) y, en Playground,
`tests/playground/backups-keep-access.sh` (el incidente de punta a punta: red con la ruta privada, «digitalisimo» con su
contraseña de aplicación y el MCP de Elements; extracción por REST, subida por `/uploads` en fragmentos y restauración por
REST en `/wp` con `addresses=current`).

### Los administradores de este sitio siguen entrando

Desde 1.0.79. Pedido del propietario del 2026-11-16: «Con Updraft es tan fácil como: creas el respaldo, luego te vas a
una instalación diferente de WP, lo importas y te deja el sitio tal cual como estaba en el otro […] y sí respeta los
usuarios existentes para no romper accesos admin». UpdraftPlus 1.26.14 (leído, sin instalar) en realidad restaura
`users` y `usermeta` como cualquier tabla, sin ningún código que conserve cuentas del destino, y la sesión de quien
restaura deja de valer a mitad (sigue por AJAX sin sesión): al terminar se entra con las credenciales del sitio de origen.
Aquí se hace lo contrario, que es lo que pide el propietario: no se rompe el acceso de los administradores del sitio donde
se restaura (`Digitalisimo_Backups_Restore_Access`, el mismo mecanismo de 1.0.76 generalizado a una lista de cuentas).

- **Quiénes.** Con el respaldo de otra instalación (los mismos casos que «Conservar mi acceso»: otro sitio, un sitio
  extraído, una migración; ver «Mismo sitio» arriba), «Conservar los administradores de este sitio» (pantalla, encendida
  y con sus nombres de usuario; también en «Migrar» y, una sola vez, en «Restaurar un archivo suelto»), `keep_admins`
  (REST `restore`, activo por defecto salvo con un respaldo que parece de este mismo sitio, y `migration/pull`, `true` por
  defecto) y `--[no-]keep-admins` (WP-CLI `restore` y `migrate`) conservan a cada
  administrador de este sitio: en un individual, las cuentas con el rol `administrator`; en una red, los
  superadministradores (`site_admins`) y los administradores del sitio desde el que se lanza la restauración (el
  principal, en la administración de la red). Nunca una cuenta que aquí no es administradora (un editor, un cliente), ni
  una marcada como spam o borrada, ni los administradores de otros sitios de la red. Quien restaura sigue la casilla
  «Conservar mi acceso»: desmarcada, su cuenta no se conserva aunque sea administradora (es una decisión sobre la suya). En
  una restauración del mismo sitio y en la vuelta a la copia previa no se conserva nadie, como en 1.0.76.
- **Qué.** De cada uno, lo mismo que de quien restaura: su fila (usuario, hash, correo), sus sesiones, sus contraseñas de
  aplicación, su segundo factor y su inicio social (revisión M5: las metas de los plugins conocidos, `FACTOR_META`, y las
  filas de Wordfence 2FA y de Nextend Social Login, `USER_TABLES`) y, si hay que crearla, su perfil. Una cuenta que se
  crea no hereda nada de lo que el respaldo dejó con su ID (metas o filas de una cuenta borrada). Queda administrador del sitio restaurado, escrito con el prefijo final
  (`<prefijo>capabilities` y `<prefijo>user_level` del sitio restaurado, después de la reubicación del prefijo: no queda
  ninguna meta con el prefijo del respaldo) y, en una red, si aquí era superadministrador, en `site_admins` de `sitemeta`
  (sin repetirse si el diario se aplica dos veces). Su navegador sigue dentro (mismo hash, mismas sesiones, mismas claves
  de `wp-config.php` y de la base) y sus clientes REST también.
- **Cómo.** Antes del cambio de tablas, las cuentas (quien restaura y los administradores) se apuntan cifradas con la
  clave de este servidor en el diario de la restauración. Tras el SQL, la decisión sobre todas se toma junta sobre las
  tablas restauradas antes de escribir nada (`plan_accounts()`: IDs nuevos consecutivos desde el siguiente libre y
  usuarios cedidos que no chocan con ninguna cuenta que se conserva), se anota cifrada en el diario y se aplica cuenta por
  cuenta, idempotente; si el proceso muere entre medias, la pasada siguiente sigue la decisión anotada, sin duplicar
  cuentas ni renombrar dos veces. Un diario de 1.0.78 o anterior (sin la decisión de los administradores) sólo repone a
  quien restaura. La cabecera de la clase documenta su API para quien restaure por su cuenta (las restauraciones de red a
  individual y de individual a red): `decide_admins()`, `capture_accounts()`, `apply()` con `blog_prefix`/`blog_id` (el
  sitio donde las cuentas quedan administradoras) y `preview()`. La forma de 1.0.76 (`keep_access` solo) sigue valiendo.
- **Choques** (regla de la revisión M5 de 1.0.79, decidida y probada; antes se fundía por el usuario). *Mismo correo →
  la misma persona*: una sola cuenta, la del respaldo con ese correo (la del mismo usuario primero), con su ID (la autoría
  no cambia), su nombre visible, su URL de autor, su alta y sus metas, y el usuario, la contraseña, el correo, las
  sesiones, el segundo factor, el inicio social y el rol de aquí, sin marcas de bloqueo. El segundo factor y el inicio
  social del respaldo se retiran (con Two Factor o Wordfence 2FA, la cuenta de aquí no pide el código del autenticador de
  la otra). Si su usuario en el respaldo era otro, toma el de aquí y el informe lo dice (`merged_with`): sus contraseñas de
  aplicación del respaldo que siguen valen con el usuario nuevo o con el correo (WordPress las acepta con cualquiera de los
  dos). Revisión A4: lo del respaldo nunca abre más de lo que tenía allí; sus contraseñas de aplicación y sus claves de la
  API de WooCommerce sólo siguen si allí era administradora y, si aquí es superadministradora, también allí (si no, se
  retiran y el informe lo dice), y el nivel de superadministrador sólo lo da este sitio (una cuenta del respaldo que lo
  era, fundida con una de aquí que no lo es, deja de serlo). *Mismo usuario y otro correo → otra persona*: no se funden;
  la del respaldo conserva todo (ID, contraseña, correo, rol, contraseñas de aplicación, segundo factor, inicio social y,
  en una red, su lugar de superadministradora con el usuario nuevo) y sólo cede su usuario («<usuario>-respaldo», o
  «…-respaldo-2» si ése es el de otra cuenta que se conserva); la de aquí se crea con su usuario y el informe lo dice.
  *Dos administradores de aquí que chocan con dos cuentas distintas del respaldo* → cada uno según lo anterior (las
  fusiones por correo se deciden antes que los usuarios cedidos). Los IDs del respaldo nunca cambian.
- **Confirmación e informe.** La fila «Restaurar» de un respaldo de otra instalación dice junto a RESTAURAR quiénes siguen
  entrando («“admin” (tú), “soporte”») y «Opciones» los nombra en la casilla (marcada, vale `auto`: lo decide la
  restauración); la de uno que parece de este mismo sitio lo avisa, nombra a los administradores de ahora creados después
  del respaldo y deja las casillas desmarcadas; «Restaurar un archivo suelto» lo dice en la lista. `verify` (REST y
  WP-CLI) lleva `access` (`applies`, `identity`, `default`, `you`, `admins`, `admins_total`, `newer`, `unsealed`, `text`).
  Revisión B2: sin AUTH_KEY y SECURE_AUTH_KEY propias en wp-config.php la confirmación (casillas, fila y `verify`) avisa
  que el diario guardaría sin cifrar los hashes, las sesiones y las contraseñas de aplicación de las cuentas que se
  conservan y las claves de la base. No se deriva una clave de las sales de la base: la restauración cambia la base (tras
  el cambio de tablas las sales son las del respaldo) y el diario se abre después, también tras una muerte, así que no
  podría abrirse; una clave guardada junto al diario no protegería nada. El informe final (pantalla, respuesta REST, `jobs get`, aviso
  persistente y correo) dice en «Cómo entrar ahora» quiénes conservaron su acceso, cuáles se fusionaron con la cuenta del
  respaldo y qué cuentas del respaldo cedieron su usuario; `access` lleva `admins_state`, `admins_kept`, `kept_accounts`,
  `merged_accounts`, `merged_with`, `created_accounts`, `renamed_backup` y `likely_same`. Sólo nombres de usuario: nunca un hash, un correo, una sesión
  ni una contraseña de aplicación (la prueba los busca en el registro de PHP, los eventos y archivos de los trabajos, el
  informe, las respuestas y el diario, que los lleva cifrados).

Límites: no se conservan los administradores de otros sitios de la red (sólo los del sitio desde el que se restaura y
los superadministradores); una cuenta que se crea no trae sus metas de otros plugins (sólo perfil, credenciales, rol,
segundo factor e inicio social de los plugins conocidos) y de los plugins de segundo factor o inicio social que no están
en la lista (o que guardan su secreto cifrado con una clave de su sitio), ni se retira el del respaldo ni viaja el de
aquí; otras credenciales que un plugin guarde en sus propias tablas (fuera de las claves de la API de WooCommerce) siguen
con la cuenta fundida; con más de 200
administradores se conservan los 200 primeros y el informe lo dice. Un conjunto de UpdraftPlus, desde 1.0.80, se importa
y se restaura con este mismo motor: conserva las cuentas como cualquier otro respaldo de otra instalación.

Pruebas: `tests/backups-keep-site-admins.php` (dos y tres administradores, choques por usuario y por correo, un usuario
del respaldo que no es administrador, una cuenta que aquí no lo es, red con superadministradores, mismo sitio, el motor
con y sin las opciones, el prefijo final, muertes a mitad y tras el cambio, un diario de 1.0.78, nada sensible en
registros y las superficies) y, en Playground, `tests/playground/backups-keep-site-admins.sh` (Chrome: el sitio A con
«dueno» y una editora hace un respaldo; el sitio B recién instalado, con «admin», «soporte» y un editor, lo sube y lo
restaura por la pantalla; después «admin», «soporte» y «dueno» entran con su contraseña como administradores) y
`tests/playground/backups-keep-site-admins-red.sh` (una red `wp_` restaurada por REST en otra red `dst_`: los
superadministradores en `site_admins`, los permisos con `dst_` y quién entra). La revisión de 1.0.79: `tests/backups-accounts-review.php` (A3: la
identidad en el manifiesto, el respaldo propio subido otra vez o sin fila, el hackeo, uno que sólo parece de este sitio y
su confirmación; A4: red → red con contraseñas de aplicación, claves de API y superadministradores; M5: Two Factor y
Wordfence 2FA al cambiar de usuario y al fundir por correo, cuentas nuevas sin restos del respaldo; M2: las casillas una
vez), `tests/backups-accounts-nokeys.php` (B2) y, para M1, `tests/backups-network-to-single.php` (N3, N10 y N11 con
`keep_admins` = false).

## Restaurar en otro servidor de base de datos

Rama `backups/restore-db-compat` (sin publicar). El estudio frente a UpdraftPlus 1.26.14
(`/var/tmp/digi-wt/ref-updraftplus-analisis/INFORME.md`, §2 y brechas 4, 8, 10, 11, 14, 15 y 16) encontró que la
brecha más grave para «muévelo a otro WordPress» era la base de datos: basta **una** tabla de un plugin creada sin
`$wpdb->get_charset_collate()` en MySQL 8 (`utf8mb4_0900_ai_ci`) para que su `CREATE TABLE` falle en MariaDB con
«Unknown collation», después de pagar la copia previa. Lo mismo al revés con `utf8mb4_uca1400_ai_ci` de MariaDB 10.10+
y con Aria, `PAGE_CHECKSUM` o `PERSISTENT` en MySQL. UpdraftPlus lo resuelve con un desplegable y búsquedas de texto;
aquí se decide solo, en la verificación, y se aplica sobre los tokens exactos que leyó el guardián. El código vive en
`Digitalisimo_Backups_Db_Compat` (`includes/restore/class-restore-db-compat.php`) y en la sección «Compatibilidad entre
servidores» del guardián (`includes/security/class-sql-guard.php`).

**Cuándo se decide.** La pasada en seco de la verificación (la misma que ya rechazaba lo peligroso) anota de cada
`CREATE TABLE` sus juegos de caracteres, intercalaciones, motores, opciones de tabla del otro servidor y columnas
generadas, la sentencia más grande, las vistas y, de las opciones, los plugins y el tema activos; también en un archivo
confiable, cuyo `CREATE TABLE` antes no se recorría. Al terminar, con lo que dice este servidor (`SHOW CHARACTER SET`,
`SHOW COLLATION` más `information_schema.COLLATION_CHARACTER_SET_APPLICABILITY`, porque MariaDB 10.10+ lista las UCA
14.0 como `uca1400_ai_ci` sin juego de caracteres; `SHOW ENGINES`; `@@max_allowed_packet`), la decisión queda en
`db-compat.json` del área de trabajo. Lo que no tiene arreglo seguro rechaza la restauración **antes de la copia
previa** y sin tocar nada; lo demás se aplica en cada tramo de la importación y se dice en `verify` (REST: `database`
con `changes`, `warnings`, `problems` y `views`; WP-CLI lo escribe), en el registro del trabajo al terminar la
verificación y en el informe final (`notice` y `database`). Una lista que el servidor no da (SQLite de Playground, una
cuenta sin permiso) es «no se sabe» y no se sustituye nada de esa clase: nunca se da por ausente lo que no se comprobó.

**Qué se sustituye.**

| Lo que trae el respaldo | En este servidor |
| --- | --- |
| Intercalación que no existe | La más cercana del mismo juego de caracteres: misma sensibilidad (sin mayúsculas, con acentos, con mayúsculas, binaria) y mismo idioma (`utf8mb4_es_0900_ai_ci` ↔ `utf8mb4_uca1400_spanish_ai_ci`, o `utf8mb4_spanish_ci`). Las genéricas sin mayúsculas (`0900_ai_ci`, `uca1400_ai_ci`, `unicode_520_nopad_ci`) van a `utf8mb4_unicode_520_ci`, la que WordPress da a sus tablas del núcleo; nunca a una que distinga menos que la original. El filtro `digitalisimo_backups_restore_collation` puede elegir otra, sólo si el servidor la tiene y es del mismo juego. `utf8_x` y `utf8mb3_x` son la misma. |
| Juego de caracteres que no existe | `utf8mb3` ↔ `utf8` (el mismo); cualquier otro → `utf8mb4` (el SQL ya viene en utf8mb4: no se pierde nada). `utf8mb4` en un servidor que no lo tiene → `utf8mb3` sólo si ninguna fila trae caracteres de 4 bytes; si alguna los trae (emojis), se rechaza antes de tocar nada: se perderían. |
| Motor que no existe (Aria, ARCHIVE, TokuDB…) | InnoDB (o el de serie si no hay InnoDB), no MyISAM como UpdraftPlus; con Aria se quitan `PAGE_CHECKSUM` y `TRANSACTIONAL`. Con el motor sustituido por InnoDB se quita además un `ROW_FORMAT` que InnoDB no admite (`FIXED`, `PAGE`, los de TokuDB; se quedan `DYNAMIC`, `COMPACT`, `REDUNDANT`, `COMPRESSED` y `DEFAULT`): con `innodb_strict_mode` (el de serie de MySQL 5.7 y 8 y de MariaDB 10.2.2+) el `CREATE TABLE` fallaría después de la copia previa (revisión de 1.0.80, H5). Con otro motor de destino sólo se quita `ROW_FORMAT=PAGE`. La verificación lo dice («Se quita ROW_FORMAT=FIXED (tablas): InnoDB no lo admite»). |
| Opciones de tabla del otro servidor | En MySQL se quitan las de MariaDB (`PAGE_CHECKSUM`, `TRANSACTIONAL`, `PAGE_COMPRESSED`, `PAGE_COMPRESSION_LEVEL`, `IETF_QUOTES`, `ENCRYPTED`, `ENCRYPTION_KEY_ID`, `SEQUENCE`); en MariaDB, las de MySQL (`SECONDARY_ENGINE`, `ENGINE_ATTRIBUTE`, `AUTOEXTEND_SIZE`, `COMPRESSION`, `ENCRYPTION`). `PERSISTENT` (MariaDB) es `STORED` en MySQL. |
| Columnas generadas | El exportador ya no escribe su valor (MySQL lo rechaza; mysqldump tampoco lo escribe) y su comprobación del SQL las excluye; un respaldo anterior que lo trae importa `DEFAULT` en ellas, sin que la reubicación toque ese valor. |
| Una fila mayor que `max_allowed_packet` | Se rechaza en la verificación con «súbelo a N MB» (también si la reubicación la haría crecer). Nunca `SET GLOBAL max_allowed_packet` como UpdraftPlus, y nunca se descarta una fila. El exportador y el traductor de Backuply escriben un `INSERT` por fila: no hay nada que partir. |

**Sesión de la importación.** Cada tramo pone en su sesión `NO_AUTO_VALUE_ON_ZERO` (una fila con 0 en su columna
`AUTO_INCREMENT`, el registro «por defecto» de algunos plugins, conserva el 0 en vez de recibir otro número) y quita
`NO_BACKSLASH_ESCAPES` (el SQL escapa con barra invertida, como lo lee el guardián: así el servidor ve exactamente las
sentencias que comprobó), y devuelve el modo de antes al terminar el tramo. Nunca `SET GLOBAL`. El exportador no lo
escribe en la cabecera del SQL: el guardián de las versiones 1.0.59 a 1.0.79 sólo admite ahí `SET NAMES` y
`SET foreign_key_checks`, y un respaldo nuevo dejaría de restaurarse en un sitio con una de ellas (justo el caso «otra
instalación»); quien lo importe con otra herramienta debe ponerlo (`mysql --init-command="SET SESSION
sql_mode=CONCAT_WS(',',@@sql_mode,'NO_AUTO_VALUE_ON_ZERO')"`).

**Vistas.** `SHOW TABLE STATUS` no da motor a una vista: con el exportador por tramos (desde 1.0.64) un sitio con una
vista no se podía respaldar. Ahora el exportador separa las vistas (`SHOW FULL TABLES`), respalda sus tablas como
siempre y escribe cada vista al final del SQL, antes del cierre, con su `SHOW CREATE VIEW` sin `DEFINER` (la cuenta de
la base del origen no existe en otro servidor) y sin el nombre de la base delante de sus tablas; el manifiesto las
nombra en `database_views` (las versiones anteriores lo ignoran y, con su guardián, rechazan la vista antes de tocar
nada, como antes). La restauración las comprueba en la verificación y no las ejecuta en las tablas temporales; al final
del cambio (fase «Direcciones y cachés»), con las tablas ya en su sitio, crea cada una con `CREATE OR REPLACE`, sin
`DEFINER`, con `SQL SECURITY INVOKER` y los nombres de este sitio (otro prefijo también), reintentando mientras alguna
avance (una vista puede usar otra). Lo que no se puede crear se informa y nunca hace fallar la restauración. Antes de
crearlas, la restauración anota en su área de trabajo cuáles crea y cuáles ya había (`db-views-planned.json`): si
después algo falla y se vuelve a la copia previa (sola o con «Volver a la copia previa»), esa vuelta quita con
`DROP VIEW` las que creó la restauración y no había antes, y la copia previa, que respalda las vistas como cualquier
respaldo, vuelve a crear las de antes con su definición de antes; el informe de la vuelta dice qué quitó. `DROP VIEW`
nunca borra una tabla, y una vista de antes que la copia previa no pudo leer (un permiso) no se borra: se queda como la
dejó la restauración (revisión de 1.0.80, H10; antes, la vista creada sobrevivía a la vuelta y el respaldo siguiente la
llevaba). En un archivo **sin firma** sólo se acepta una vista cuyo `SELECT` use palabras y funciones de una lista
cerrada (texto, números, fechas, JSON, control y agregados), sin variables ni comentarios ejecutables, y que sólo lea
tablas del respaldo; si no, el guardián rechaza el archivo como siempre. Desde la revisión de 1.0.80 (H1) eso se decide
por la posición en la sintaxis y no por nombres: donde va una tabla (tras `FROM`, `JOIN`, `STRAIGHT_JOIN` o una coma de
la lista del `FROM`, también en una subconsulta, una tabla derivada, un `UNION` o una lista entre paréntesis) sólo vale
el nombre **sin cualificar** de una tabla del respaldo (o de una vista suya); `otra`.`t`, `otra.t`,
`information_schema`.… o `mysql`.`user` se rechazan aunque la vista tenga un alias llamado `otra` o el manifiesto (que
en un archivo sin firma escribe su autor) liste `otra` entre sus tablas o vistas, con comillas o sin ellas, con
comentarios o espacios alrededor del punto. En una expresión, `a`.`b` sólo vale si `a` es una tabla o un alias que la
misma vista pone en su `FROM`; nunca tres partes, `a`.`b`( (una función de otra base) ni `nombre`( (una función por su
nombre entre comillas invertidas, que MySQL busca también entre las funciones instaladas en el servidor). Lo que el
análisis no reconoce se rechaza. Antes, un alias o el manifiesto con el nombre de otra base dejaban pasar `otra`.`tabla`
en el `FROM`, y la vista se creaba con `SQL SECURITY INVOKER`, es decir, con los permisos del usuario de WordPress sobre
las demás bases del servidor. Al crearla al final del cambio, una vista de un archivo sin firma sólo puede leer las
tablas que trae de verdad esa restauración (las de `tables.json`) y las vistas con su sentencia en el respaldo
(`Digitalisimo_Backups_Sql_Guard::view_sources()`): una tabla que el respaldo lista pero no se restaura (la de otra
aplicación que comparte la base) o una vista que sólo declara el manifiesto no se pueden leer; esa vista no se crea y el
informe lo dice. Un archivo firmado o registrado no cambia: su `SELECT` no se comprueba. Un respaldo anterior que
escribía la vista como tabla (su `DROP TABLE`, su `CREATE VIEW` y sus filas) se restaura igual: sólo cuenta la
definición. La conversión de una red lleva en el paquete del sitio sus vistas (las de su prefijo) y deja fuera las de
otros sitios, con un aviso en el manifiesto.

**Disparadores, rutinas y eventos.** No se respaldan, a propósito: necesitan permisos especiales (`TRIGGER`,
`CREATE ROUTINE` y, con el registro binario, `SUPER` o `log_bin_trust_function_creators`, que UpdraftPlus cambia con
`SET GLOBAL` y aquí no se toca), su cuerpo es SQL procedimental que el guardián no puede comprobar en un archivo sin
firma, corren con los permisos de su `DEFINER` en cada fila, y en WordPress casi no existen. El respaldo los lista
(`information_schema`) en `database_objects` del manifiesto y avisa en su registro y en su fila del historial; la
verificación y el informe de la restauración lo repiten en otro sitio («vuelve a crearlos a mano»).

**Versiones del origen (avisos, nunca bloquean).** En la verificación y en el registro del trabajo: PHP del respaldo
de otra serie; lo que piden el núcleo del respaldo (`$required_php_version`), sus plugins activos (también los de la
red) y su tema activo (cabeceras `Requires PHP` leídas dentro del ZIP) si este PHP es más viejo, porque tras una
restauración «correcta» darían error fatal al cargarse; una base de datos de un WordPress más nuevo al restaurar sólo
la base; y otro servidor de base de datos (el manifiesto guarda ahora `database_server`, la versión con su tipo).

**Los otros caminos.** La importación de un sitio en una red, la conversión red → individual (su paquete se restaura
con la restauración por pasos), la migración con clave y la vuelta a la copia previa pasan por la misma verificación e
importación, así que tienen lo mismo. También un conjunto de UpdraftPlus: desde 1.0.80 se importa a un ZIP de Backups
(«Importar de UpdraftPlus») y se restaura con la restauración por pasos; la ruta de una sola petición ya no existe.

**Pruebas.** `tests/backups-db-compat.php` (C1–C9: anotación, decisión, sustitución por tokens, el guardián sigue
rechazando lo mismo con todo activo, columnas generadas, vistas, sesión, versiones, de punta a punta con el motor real
de MySQL 8 a MariaDB y lo que dice el servidor) falla con el código de 1.0.79. `tests/backups-db-compat-live.sh`
descarga sin root los servidores de la distribución (`apt-get download` de MariaDB 10.11 y MySQL 8.0), los arranca con
su socket y corre `tests/backups-db-compat-live/check.php` contra ellos: L1 MySQL 8 → MariaDB con `utf8mb4_0900_ai_ci`,
columnas generadas y una fila con 0 en su `AUTO_INCREMENT`; L2 con una vista y un disparador; L3 MariaDB → MySQL 8 con
Aria y sus opciones, `utf8mb4_uca1400_ai_ci` y `PERSISTENT`; L4 `max_allowed_packet` de 2 MB contra una fila de 3 MB.
Ensayo en la PC (WSL Ubuntu 24.04, sin root) con MySQL 8.0.46 y MariaDB 10.11.14 de la distribución: los cuatro casos
en orden con esta rama. Con el código de 1.0.79 (`ea9753ca`) fallan los cuatro: L1 y L3 con «Unknown collation» en la
base de datos, después de la copia previa (el sitio queda intacto, pero la migración es imposible), L2 ya al respaldar
(«No se pudo determinar el motor de la tabla wp_v») y L4 sin comprobación previa. De los servidores reales salió además
que MariaDB 10.11 lista las intercalaciones UCA 14.0 sin juego de caracteres (`uca1400_ai_ci`, de ahí la consulta a
`COLLATION_CHARACTER_SET_APPLICABILITY`) y que MySQL 8 rechaza `PAGE_CHECKSUM`, `TRANSACTIONAL` y `PERSISTENT` con un
error de sintaxis. Las 33 mutaciones del código nuevo hacen fallar alguna prueba.

Tras la revisión adversarial de 1.0.80 (`/var/tmp/digi-wt/bk-180-review/REVISION.md`, H1, H3, H4, H5 y H10), la prueba
unitaria suma C10 (los seis casos del revisor y 30 variantes de una vista sin firma con otra base de datos: alias,
manifiesto, comillas, comentarios, mayúsculas, espacios, `information_schema`, `mysql.user`, la coma del `FROM`,
subconsultas, `UNION`, funciones de otra base o por su nombre entre comillas invertidas; en la pasada en seco y en la
reescritura, y lo legítimo sigue pasando), C11 (un respaldo anterior que lista una vista como tabla), C12 (la fila que
sólo reubicada no cabe en `max_allowed_packet`), C13 (al crearla, una vista sin firma sólo lee las tablas que trae la
restauración), C14 (`ROW_FORMAT` que InnoDB no admite), C15 (claves únicas NO PAD → PAD SPACE, también por tramos y en
`verify`) y C16 (la vuelta a la copia previa y las vistas); la real suma L5–L8. Con el código de `acda04b2` fallan C10,
C13, C14, C15, C16 y L5–L8, y con servidores de verdad se vio lo que el revisor sólo había deducido: MySQL 8 rechaza
`ROW_FORMAT=FIXED` con «Table storage engine … doesn't have this option» después de la copia previa (L5), MariaDB choca
con «Duplicate entry» al importar «abc» y «abc » (L6) y la vista sin firma con un alias llamado como otra base se
creaba y devolvía el secreto de esa base (L8). De las mutaciones, las 48 que aplican hacen fallar alguna prueba: 11 de
las 14 del revisor sobre la base de datos (entre ellas M08, M09 y M12, que sobrevivían) y las 37 de estos arreglos; M04,
M11 y M13 ya no aplican porque ese código se reescribió, y sus equivalentes mueren.

**Límites declarados.**

- Una intercalación sustituida puede comparar distinto. Lo que se detecta (revisión de 1.0.80, H4): las `_0900_` de
  MySQL 8 no rellenan con espacios al comparar (NO PAD) y las que las sustituyen en MariaDB (`utf8mb4_unicode_520_ci`,
  `utf8mb4_bin`) sí (PAD SPACE), así que «abc» y «abc » chocan en una clave única. Eso sólo puede pasar si algún valor
  de la clave termina en espacio: la pasada en seco mira, sólo en las claves únicas (y la primaria) con columnas de texto
  NO PAD, si algún valor termina en espacio, sin guardar ningún valor (también si las filas llegan en otro tramo que su
  `CREATE TABLE`). Si la decisión pasa esa intercalación a una PAD SPACE, `verify` y el registro del trabajo lo avisan
  antes de la copia previa con la tabla, la clave y cuántas filas, y proponen la intercalación NO PAD que el servidor
  tenga (`utf8mb4_unicode_520_nopad_ci` en MariaDB) con el filtro `digitalisimo_backups_restore_collation`, o quitar
  esos espacios en el origen; elegida una NO PAD, el aviso desaparece. No bloquea: sólo choca si el respaldo trae también
  el mismo valor sin los espacios, y saberlo con certeza exigiría guardar todas las claves de la tabla; si choca, la
  importación falla con «Duplicate entry» antes del cambio, con el sitio intacto (después de la copia previa). Lo que no
  se detecta: las tablas de pesos son de versiones distintas de Unicode (UCA 9.0.0 frente a 5.2.0), y dos valores
  distintos en el origen por otra diferencia de pesos podrían chocar igual (muy raro); tampoco se vigila una columna
  con otro juego de caracteres y sin intercalación (no se sabe cuál era la de serie en el origen) ni una clave sobre
  una expresión (índice funcional).
- Las particiones (`/*!50100 PARTITION BY … ENGINE = … */`) y las opciones dentro de comentarios ejecutables no se
  sustituyen; los índices funcionales de MySQL 8 (`KEY ((lower(x)))`), `SRID`, `COMPRESSED` de MariaDB y otras
  sintaxis de columna propias de un servidor tampoco.
- Una vista con funciones fuera de la lista no se restaura desde un archivo sin firma (el guardián lo rechaza, como
  antes); firmado o registrado, sí. Una vista que usa una tabla que el respaldo no trae no se puede crear y se avisa.
- La extracción de un sitio de la red viva (`Site_Extract`, exportador de un paso) no separa todavía las vistas: un
  sitio con una vista de su prefijo no se puede extraer (como antes).
- Disparadores, rutinas y eventos no viajan (decisión, ver arriba).

## Restauración por pasos

Desde 1.0.64. El ensayo en un hosting real (`/var/tmp/digi-wt/bk-lab/LAB.md`: Webuzo con OpenLiteSpeed,
`max_execution_time=30`, `memory_limit=64M`, Cloudflare que corta a los 100 s y un cron que recarga el servidor web al
cambiar un `.htaccess`) mostró cuatro fallos de la restauración en una sola petición: con 64 MB no se podía restaurar
desde la web (H1), una restauración cortada a mitad del SQL dejó una red a medias y sin aviso (H2), lo que no estaba en
el respaldo sobrevivía (H3) y la restauración entera duraba de 2 a 4 minutos en una petición (H4). Ahora la restauración
es un trabajo del mismo motor que los respaldos (`Digitalisimo_Backups_Restore_Job`). Una revisión adversaria
(`/var/tmp/digi-wt/bk-restore-review/REVIEW.md`) encontró después caminos que dejaban el sitio a medias o sin aviso; lo
que sigue ya los cubre (C1–C2, A1–A5, M1–M4, B1 y los plausibles, ver `tests/backups-restore-review.php`).

**Fases** (cada una con su punto de control en `jobs/<id>/job.json` y lo intermedio en su área de trabajo):

| Fase | Qué hace | Si el proceso muere |
| --- | --- | --- |
| Verificación del respaldo | Entradas del ZIP, manifiesto v3 leído por partes a un índice en disco, CRC y SHA-256 de cada entrada, espacio, el SQL en seco (guardián, sonda de la reubicación, tablas), el plan de origen a destino con el sitio intacto y las sentencias más grandes pasadas por la reubicación (memoria). Un sitio extraído de una red, con sus reglas (sólo en un WordPress individual). Un rechazo es permanente y no toca nada. | Sigue desde la entrada o la sentencia en que se quedó. |
| Copia previa | Un respaldo completo con las fases del respaldo (sus tramos, cuando T2 los tenga), bloqueado en el historial. La vuelta a la copia previa no hace otra. | Sigue desde la fase del respaldo en que se quedó. |
| Base de datos | Desde aquí, mantenimiento. El SQL va a tablas temporales `<prefijo>dgbkr_<marca>_<n>`; el sitio sigue sirviéndose de las suyas. Al terminar se fijan en ellas la red (`site`, `sitemeta`, `blogs`) y `home`/`siteurl` de cada sitio. | Repite sólo la tabla en curso desde su `DROP TABLE IF EXISTS` (lo ejecutado tras el último punto de control no consta). |
| Archivos | Recorre las raíces gestionadas (lo ajeno, al informe; dentro de una carpeta, por tramos), compara cada archivo con el sitio (tamaño y SHA-256 del manifiesto; sin él, se reescribe siempre) y prepara lo que cambia en un área de trabajo: una carpeta de código entera si algo suyo cambia, un medio o un archivo suelto, solo. Una carpeta de código preparada en otro disco que su sitio se copia ya junto a él. | Sigue desde la entrada en que se quedó; el recorrido se repite (sólo mira). |
| Cambio del sitio | En un solo paso, sin cortes: las tablas pasan de una vez (MySQL: un solo `RENAME TABLE`, atómico; el SQLite de WordPress: una transacción), se reponen historial, llavero, seguridad y credenciales y se pone **todo el código**: cada carpeta de código (wp-admin, wp-includes, cada plugin y tema, mu-plugins) con dos `rename()` (la vieja se aparta junto a la viva como `.digitalisimo-old-<marca>-<nombre>`, en su mismo disco) y los archivos sueltos fuera de los medios (los de la raíz, los drop-ins). Después, por tramos, los medios y lo ajeno. Desde aquí el mantenimiento no caduca. | Sigue; lo hecho lo dice la base de datos (no el error del `RENAME`) y cada carpeta lleva una marca de hecha; si murió justo tras el `RENAME`, el diario repone historial, llavero y credenciales al tomar el bloqueo. |
| Direcciones y cachés | `finish()` de la reubicación (E1): red, direcciones, cachés y comprobación final. | Se repite (idempotente). |
| Limpieza | Tablas viejas y temporales y carpetas apartadas (lo que cambió después de empezar se aparta en el almacén); al final, sin cortes, **este plugin** del respaldo y los `.htaccess` (una sola vez), el informe y el fin del mantenimiento. Nunca hace fallar la restauración. | Se repite; el último paso es de una vez. |

**Reanudar o volver.** Un tramo que muere se reconoce como en los respaldos (el detector, o el apagado de PHP) y la
operación siguiente lo reanuda: la pantalla abierta, WP-Cron (también el cron del sistema), `POST /jobs/tick` o
`wp digitalisimo-backups jobs run`. Una fase tiene 5 intentos seguidos sin avanzar (cada tramo guardado vuelve a contar
desde cero) con esperas de 10 s, 1 min y 5 min; también en WP-CLI (sólo la restauración dentro de un proceso, de las
pruebas, va sin reintentos). Si se agotan antes del cambio, o se cancela, se retiran las tablas temporales, el área de
trabajo y las copias junto a su sitio, y el sitio queda como estaba. Si falla después del cambio, se encola la **vuelta a
la copia previa**: una restauración de la copia previa con el mismo motor, sin reubicación, en mantenimiento sin caducar
desde su primera fase. Si también falla (antes o después de su propio cambio), el sitio **sigue en mantenimiento**, el
estado es «a medio cambiar» y el aviso dice cómo recuperarlo: «Volver a la copia previa» en la pantalla Backups (con el
navegador que la empezó) o `wp digitalisimo-backups jobs rollback`, que encolan otra vuelta con el mismo testigo; las
tablas de antes (`…dgbko_<marca>_*`) y las carpetas apartadas se conservan hasta entonces.

**Qué cambió de verdad (C1).** Que el `RENAME` se hizo lo decide la base de datos: si ya no queda ninguna tabla temporal,
el cambio está hecho aunque PHP recibiera un error (una conexión que se cae con el `RENAME` ya ejecutado, o un `RENAME`
que esperaba un bloqueo y terminó después); entonces se repone lo demás y se sigue. Las tablas viejas de otra
restauración sólo se borran si esa restauración terminó bien; las de una que no terminó pueden ser la única base de
datos de antes de ella: se quedan y el informe las nombra.

**Avisos.** Mientras no termina, la pantalla Backups muestra en todas sus pestañas qué fase lleva, si se interrumpió, qué
pasa con el sitio y qué la hace avanzar; `status` (REST y WP-CLI) lo da en `restore` y lo cuenta entre los `problems`
(los respaldos esperan a que termine). Una restauración que falló a mitad (`failed_midway`, con `recover`: la copia
previa que se puede volver a poner), que volvió a la copia previa o que se canceló se avisa durante 7 días. La tarjeta
«Trabajos» la lista («Restauración» o «Vuelta a la copia previa») y deja cancelarla antes del cambio; el panel de avance de
la pantalla la sigue fase por fase (ver «Pantalla» → «Avance»). Al terminar, el
aviso por correo (pestaña «Avisos») sale con los ajustes que había antes del SQL, pero nunca desde un tick con WordPress
mínimo (sin los plugins de SMTP del sitio, `wp_mail()` iría por `mail()` de PHP): queda pendiente y un tick de WP-Cron
programado a 60 s lo envía con WordPress entero.

**Mantenimiento.** Desde la base de datos hasta el final, `ABSPATH/.maintenance` pone el sitio en mantenimiento y es una
puerta: deja pasar `wp-cron.php` (sin testigo: el cron del sistema o el loopback), el tick por testigo de la pantalla
(`admin-ajax.php?action=digitalisimo_backups_restore_tick`, sin sesión: tras el cambio, las sesiones son las del
respaldo), a quien trae el testigo (la cookie `digitalisimo_backups_restore` del navegador que la empezó, o el parámetro
del mismo nombre, como `maintenance_token` de REST; en el archivo sólo va su SHA-256), y a ése sólo a la pantalla de
Backups (`admin.php?page=digitalisimo-backups` o la de la red) y sus llamadas (`admin-ajax.php` y `admin-post.php` con
una de las acciones que registra Backups —la lista exacta, sacada de los ganchos de WordPress al poner el mantenimiento,
no el prefijo— y su REST `/wp-json/digitalisimo-backups/v1/…`) y a `wp-login.php` sólo para entrar y salir (el
formulario, su POST y `action=logout`; nunca `register`, `lostpassword` ni otra acción): sin la sesión, que el cambio de
tablas puede haber dejado sin valor, la pantalla lleva ahí, y «Volver a la copia previa» de un sitio a medio cambiar la
necesita; al entrar, `redirect_to` vuelve a Backups (y no se pide confirmar el correo del administrador, que es otra
acción). El resto del escritorio y el sitio responden 503 también con el testigo, porque antes del cambio guardarían en la
base de datos que el cambio de tablas va a reemplazar (y después se servirían a medio cambiar); y WP-CLI. El 503 de la puerta lleva la cabecera
`X-Digitalisimo-Backups-Restore: maintenance`. Esas peticiones cargan
WordPress **mínimo**: sólo este plugin, sin los demás, sin mu-plugins (salvo `DIGITALISIMO_BACKUPS_RESTORE_MU_PLUGINS` en
`wp-config.php`, para un hosting que los necesite) y sin el tema; así ningún código de un plugin corre contra la base de
datos o el núcleo del otro lado. Mientras dura, WP-Cron sólo ejecuta el tick y el watchdog de Backups (nunca las
actualizaciones automáticas ni los eventos vencidos del cron del respaldo). Una petición que se queda fuera (un
visitante, otro administrador) despierta la restauración como mucho una vez por minuto (lanza `wp-cron.php` sin esperar):
cerrar el navegador no la detiene si el sitio recibe visitas o tiene cron del sistema (la pantalla da la línea:
`* * * * * curl -s -o /dev/null https://…/wp-cron.php`); sin ninguno de los dos, sigue cuando se vuelve a la pantalla o
con `wp digitalisimo-backups jobs run`. Cada tick deja programado el siguiente en cuanto toma el trabajo (WP-Cron ya
retiró el evento que lo lanzó): si muere a mitad, WP-Cron lo sigue al minuto sin esperar al watchdog horario. Hasta el
cambio el mantenimiento caduca solo a los 10 minutos si la restauración se detiene (el sitio sigue entero); desde el
cambio, y en una vuelta a la copia previa, no.

**Archivos ajenos (H3).** Dentro de las raíces que el respaldo gestiona —núcleo (`wp-admin`, `wp-includes` y, en la raíz,
todo archivo que PHP pueda ejecutar: `.php`, `.phtml`, `.phar`…), plugins, temas, mu-plugins y medios—, lo que no figura
en un manifiesto v3 se retira: un `.php` inyectado en uploads (también en una carpeta `cache`, `node_modules` o `.git`,
que el respaldo completo trae), un plugin instalado después. Nunca fuera de esas raíces (otra aplicación junto a
WordPress, `robots.txt`, `wp-content/languages` u otras carpetas de `wp-content`), nunca `wp-config.php`, el almacén ni
la base de datos SQLite activa, y nunca un archivo que cargue el `auto_prepend_file`/`auto_append_file` de un
`.user.ini`, `php.ini` o `.htaccess` de la raíz que se queda (un WAF instalado después): se conserva y el aviso lo dice.
Una carpeta de código con un enlace simbólico o un archivo especial, o que es un punto de montaje, no se cambia entera:
sus archivos van uno a uno. En un disco que no distingue mayúsculas, `Foto.JPG` del respaldo es el `foto.jpg` del sitio.
Un respaldo anterior al v3 no retira nada. Lo que se retira y no cambió desde que se encoló la restauración está en la
copia previa; lo que cambió después y no está igual en ella (tamaño y SHA-256) se aparta en el almacén privado
(`restore-kept-<marca>/`) en vez de borrarse. El resultado (`removed`, con `kept` y `kept_in`), el aviso y
`jobs/<id>/removed.txt` dicen la verdad de cada caso.

**Memoria (H1).** El manifiesto se lee por partes (`Digitalisimo_Backups_Manifest_Stream`, la misma semántica que
`json_decode()`) a un índice en disco por posición del ZIP; los duplicados los reconoce la tabla de nombres de libzip y
las colisiones de mayúsculas, sólo en un disco que no las distingue y con muchas entradas, una tabla en un archivo
temporal. Así lo hacen también la firma (HMAC por partes), el esquema estricto y la verificación del contenido de un
respaldo nuevo. Cada petición eleva la memoria con `wp_raise_memory_limit()`, pero las fases caben en 64 MB aunque no
suba: `backups-restore-memory.php` verifica y restaura un respaldo de 40 008 entradas con `memory_limit=64M` y 38 MB ya
ocupados, y `backups-restore-review.php` comprueba que 60 000 entradas no ocupan memoria por entrada.

**Presupuesto (H4).** Cada fase trabaja por tramos con el medidor de T2 (`Digitalisimo_Backups_Step_Budget`, copiado tal
cual): el plazo del tick, nunca más allá del límite real de la petición menos un margen, y la mitad tras un tramo que
murió. La memoria de un tramo se mide por lo que crece (cierra si creció más de 4 MB o si quedan menos de 4 MB hasta
`memory_limit`, el mínimo de la reserva de T2) y no con la reserva proporcional de T2: WordPress con sus plugins ya ocupa 52 a 56 de 64 MB en Playground, y la
reserva partía cada tramo en una sola unidad. El paso del cambio pone las tablas y todo el código sin cortes (son
`rename()`; lo que estaba en otro disco ya se copió antes). La copia previa usa las fases del respaldo, por tramos de T2
dentro de los ticks de la restauración, con lo mismo que un respaldo: tras una muerte el tramo siguiente trabaja la
mitad, las vueltas de «verify» a «pack» agotan sus 3 intentos (y la restauración falla sin tocar el sitio), y sus avisos
(una base que salió tabla por tabla) quedan en el trabajo y en su fila del historial; una vuelta a una copia previa así
lo dice.

**Garantías de la revisión de E1.** La red y las direcciones se fijan en las tablas temporales antes del cambio, así que
las tablas llegan de una vez coherentes (H1); de dos claves de `usermeta` que chocan al cambiar de prefijo queda la del
sitio restaurado, también resuelto en las temporales (`after_import()` de E1, con lo que cada tramo anota). Una tabla sin
el prefijo del WordPress que se restaura (otra aplicación u otro WordPress de la misma base) se comprueba con el guardián
pero nunca se borra ni se recrea, y se informa (H3). La sonda de E1 mide en la verificación los valores que mencionan el
origen y no cabrían en la memoria para reescribirlos (el plan los rechaza), y además las tres sentencias más grandes pasan
por la reubicación en seco: si no caben, la petición muere ahí, antes de la copia previa; y si algo muere en la
importación, el sitio sigue intacto (H4). Los archivos del servidor de la raíz (`.htaccess`, `.user.ini`, `php.ini`,
`wordfence-waf.php`) pasan por `server_file()` de E1 al prepararlos (rutas y dominio del origen, un `auto_prepend_file`
que aquí no existiría se desactiva y el de este servidor que sí, se conserva), y sin reubicación un `auto_prepend_file`
inexistente también se desactiva (P1); la limpieza avisa si alguno sigue apuntando a un archivo que no existe y vacía la
caché del servidor web (LSCache). El informe público no lleva rutas de este servidor (las de la raíz van relativas, el
almacén y la cuenta del hosting abreviados); las del servidor de origen que traía el respaldo se quedan.

**Ensayo en Playground** (`tests/playground/backups-restore.sh`, con `memory_limit=64M`, límite de 30 s por petición y
tick de 15 s; sitio individual y red por subdirectorios, 1 200 entradas y unas 5 340 entradas en el respaldo): el respaldo se
crea desde la pantalla, el sitio cambia (base de datos, plugin, tema, un `.php` inyectado en uploads, un plugin nuevo y
un archivo fuera de las raíces gestionadas) y la restauración se pide por REST (202) y avanza sólo con ticks web (el de
la pantalla con el testigo y `wp-cron.php` sin testigo, como el cron del sistema), con dos peticiones muertas a propósito a
mitad de la base de datos y a mitad de los archivos; en la red muere además la propia petición de REST ya en
mantenimiento, así que la restauración sólo sigue con `wp-cron.php`. Los dos terminan con el inventario (cada tabla y cada archivo con su hash) idéntico al
de después del respaldo (12 tablas y 5 350 archivos; 28 tablas y 5 351, con T2 integrado), lo inyectado y el plugin nuevo retirados e
informados, el archivo de fuera intacto, mantenimiento (503) para los visitantes y sin él al terminar. En la red, sin
trabajo ni testigo en el cliente, `wp-cron.php` la reanudó y, tras cada muerte dentro de WP-Cron, el tick de guardia la
siguió al minuto. En el sitio individual, una segunda restauración que falla al mover vuelve sola a la copia previa y deja
el sitio como estaba. Ninguna petición pasó de 30 s (con T2 integrado, la copia previa va por tramos dentro de los ticks: la más
larga, 21,2 s, una de la copia previa; las de las fases, 15,5 s) ni de 64 MB (pico 62,5 MB).

**Límites declarados.**

- Las vistas no van a tablas temporales: se crean al final del cambio y la vuelta a la copia previa quita las que creó
  (ver «Restaurar en otro servidor de base de datos»). Disparadores, rutinas y eventos no se respaldan ni se restauran. Una clave foránea con nombre que ya usa la tabla viva se crea con el nombre que
  pone MySQL. Una tabla viva que no está en el respaldo y tiene una clave foránea hacia una que sí sigue a su padre
  renombrado (InnoDB) y queda apuntando a la tabla vieja: la limpieza no puede borrarla y lo avisa (no probado en MySQL).
- La copia previa va por tramos de T2, así que su base de datos puede salir tabla por tabla con el sitio abierto (sin una
  instantánea común; el mantenimiento empieza después, en la base de datos de la restauración): se avisa, y una vuelta a
  ella lo dice. Su sellado DGBK, si se cifra, sigue en un paso (T2). Un `.dgbk` se descifra entero en la petición que
  pide restaurarlo, y `database.sql` se copia y se comprueba en un solo tramo.
- Con un prefijo de tablas en mayúsculas y sin guion bajo (p. ej. `WPX`) en un MySQL con `lower_case_table_names=1`, las
  tablas temporales vuelven de `SHOW TABLES` en minúsculas: ni la exportación las descarta ni la limpieza las encuentra
  (caso marginal, anterior a la 1.0.64).
- Un archivo muy grande se prepara entero en un tramo. Las carpetas apartadas (`.digitalisimo-old-<marca>-…`, con una
  marca aleatoria que no se puede adivinar) viven junto a las vivas hasta la limpieza.
- Una muerte justo después del `RENAME` deja el llavero sin su envoltura hasta volver a escribir la frase (el diario, como
  en 1.0.59); el resto se repone.
- El plugin del respaldo, si es de una versión sin la restauración por pasos, encuentra en el almacén el trabajo ya
  terminado y lo da por dañado (lo aparta); el sitio, el informe en `digitalisimo_backups_last_restore` y lo apartado se
  quedan. Volver a una versión anterior desde `rollback/` con una restauración sin terminar: lo mismo, sin terminarla.
- Un `.htaccess` dentro de una carpeta de plugin o de tema se escribe con su carpeta, en el paso del cambio.
- El aviso por correo de una restauración sale en la primera petición de WP-Cron con WordPress entero después de terminar
  (un tick programado a 60 s); un sitio sin visitas, sin cron del sistema y con `DISABLE_WP_CRON` lo envía cuando algo
  vuelva a correr WP-Cron o la cola.
- No probado en MySQL real ni en el hosting del laboratorio.

### Archivos y lo de después

Lo que UpdraftPlus hace al restaurar en otra instalación y nos faltaba (estudio del 2026-11-16,
`/var/tmp/digi-wt/ref-updraftplus-analisis/INFORME.md`, brechas 5, 6, 9, 12 y 17 a 22), dentro del motor por pasos y sin
sus atajos. Toda la lógica vive en `Digitalisimo_Backups_Restore_Compat` (`includes/restore/class-restore-compat.php`,
cargada con el plugin como la de restaurar por partes, por la revisión A1); el motor la llama con una línea en cada punto: al final de la verificación (`compat.json`), al recorrer
y preparar los archivos, justo antes del `RENAME`, en la limpieza (por tramos) y en el último paso.

| Qué | Cuándo | Qué hace |
| --- | --- | --- |
| Drop-ins del origen | Respaldo de otra instalación | `db.php`, `object-cache.php`, `advanced-cache.php`, `sunrise.php` y los demás de `Site_Extract::DROP_INS` del respaldo no se preparan ni se ponen (la regla de «Extraer un sitio de la red»); el de este servidor, si hay, se queda (los drop-ins están fuera de las raíces gestionadas: nunca se retiran). El informe dice cuáles no se instalaron y cuáles se conservaron. «Otra instalación» es la misma decisión que «Conservar mi acceso»: sin la identidad de H23 (sin fila o con otra), un sitio extraído (también una red convertida en individual) o una migración; nunca la vuelta a la copia previa. Con un respaldo del mismo sitio, como siempre: sus drop-ins eran de este servidor y vuelven al estado de entonces. Al importar un sitio en una red no se mezclan nunca (ver «Importar un sitio en una red»). |
| Permisos | Toda restauración y la vuelta a la copia previa | Cada archivo preparado y sus carpetas reciben `FS_CHMOD_FILE` y `FS_CHMOD_DIR` (o el valor que les da WordPress: los de `index.php` y de la raíz más `0644` y `0755`) **sumados** a los que tenían y a los del archivo o carpeta que reemplazan, con el bit setgid de una carpeta; nunca se quita un permiso. La carpeta raíz del área de trabajo sigue `0700`. La copia entre discos (`restore_copy_tree()`, `restore_rename_file()`) lleva los permisos de lo preparado. En Windows no se toca nada. |
| Este plugin | Un paquete sin él | Su carpeta no cuenta como «ajena» (no se retira) y, en la tabla temporal de opciones (o en `sitemeta` si aquí está activo en la red), queda activo como lo estaba aquí antes del `RENAME`: después del cambio los ticks sólo cargan este plugin si está activo, y sin eso la restauración se quedaba en mantenimiento. Otra copia de DIGITALÍSIMO Backups activa en el respaldo (otra carpeta, el mismo `digitalisimo-backups.php`) se desactiva: dos a la vez son un error fatal. |
| Caché de páginas | Al terminar cualquier restauración | Se vacían `wp-content/cache` (WP Super Cache, WP Rocket, W3TC, Cache Enabler, WP Fastest Cache, Autoptimize…), `wphb-cache`, `endurance-page-cache`, `et-cache` (Divi, o `ET_CORE_CACHE_DIR`) y `fusion-styles` y `fusion-scripts` de los medios de cada sitio (Avada), por tramos, sin seguir enlaces y sin borrar las carpetas ni sus `.htaccess` y `web.config`. Antes sólo se vaciaban al reubicar: tras restaurar el mismo sitio (después de un hackeo) se seguían sirviendo las páginas de antes, también las infectadas. |
| CSS de constructores | La base de datos sin los medios, o al revés | El CSS generado de Elements/Elementor (`uploads[/sites/N]/elementor/css`, las metas `_elementor_css`, `_elementor_element_cache`, `_elementor_page_assets` y las opciones `_elementor_global_css`, `elementor-custom-breakpoints-files`, `_elementor_assets_data`) se vacía y se regenera en la primera visita, como al reubicar. Con los dos juntos, nada. |
| Tema | Toda restauración | Si el tema activo de un sitio (o su padre) no existe o no es válido (sin `style.css`, o sin `index.php` ni plantilla de bloques), primero se corrige un nombre con otras mayúsculas que sí existe en minúsculas; si no, vuelve a `WP_DEFAULT_THEME` o al tema por defecto de WordPress más nuevo que esté instalado, como `validate_current_theme()`, pero escribiendo `template` y `stylesheet` (sin `switch_theme()`, cuyos ganchos correrían con WordPress mínimo) y **nunca al tema DIGITALÍSIMO** (lo activa el administrador). Sin ninguno instalado, se avisa. Al importar un sitio en una red, sólo ese sitio. Los temas se buscan donde los busca WordPress (revisión bk-180, H8): la carpeta de cada uno según `search_theme_directories()` (todas las registradas con `register_theme_directory()`), `get_theme_root()` y la de la raíz de WordPress; antes sólo la de la raíz, así que con los temas fuera de ABSPATH (Bedrock: `web/app/themes`) todo tema salía «inexistente» con un aviso falso. |
| `.htaccess` | Último paso, toda restauración | Con Apache o LiteSpeed (o el filtro `digitalisimo_backups_restore_htaccess` en `true`; `false` lo apaga), enlaces permanentes y WordPress en su carpeta: si al `.htaccess` de la raíz (el del respaldo ya preparado o el de aquí) le falta el bloque «WordPress» o sus reglas son de otra ruta, se escribe el de `WP_Rewrite::mod_rewrite_rules()` entre sus marcas, sin tocar lo de fuera; un bloque correcto no se toca (puede llevar lo que añaden los plugins). Una sola escritura y al final, por la recarga de OpenLiteSpeed (H6). En una red sólo se avisa si falta. **Quién decide si el servidor usa `.htaccess`** (revisión bk-180, H9): `$is_apache` sólo es verdadero en una petición web, así que antes, en el mismo Apache, la web escribía el bloque y WP-CLI o el cron del sistema (PHP CLI) no, sin decirlo. Ahora se decide una vez: en la petición web que encola la restauración (la pantalla, REST: `origin.web_server` del trabajo) o, si ésa fue de WP-CLI, en la de la verificación; sin ninguna petición web, cuenta el `.htaccess` de aquí (si tiene el bloque de WordPress, WordPress lo escribió porque el servidor lo usa). Queda en `compat.json` y el último tramo hace lo mismo corra donde corra. Sin ninguna pista (todo por WP-CLI y sin bloque de aquí) no se toca y el informe lo dice (`skipped_cli`: guardar los enlaces permanentes). |
| Servicios del origen | Respaldo de otra instalación con la base de datos | Se avisa (no se borra) si Jetpack sigue conectado con la identidad del origen y si WP Rocket sirve los archivos desde la CDN del origen (sus nombres). |
| Tablas de aquí | Respaldo de otra instalación | **Decisión (brecha 17): se quedan y se informan**, como en UpdraftPlus. Son de plugins de este sitio, no estorban y apartarlas como en la migración (que sí lo hace, porque deja el sitio idéntico al paquete) borraría los datos de un plugin que se vuelva a instalar; el informe dice cuántas y cuáles. |
| `DISALLOW_FILE_MODS` | verify, la subida, el resultado y el correo | **Decisión (brecha 18): se avisa, no se bloquea.** Restaurar es la recuperación que pide y confirma un administrador (tras un hackeo, también en un hosting que fija la constante); el informe de wp-config.php dice que restaurar reemplaza el núcleo, los plugins y los temas y que, si sólo hace falta el contenido, se restauren por partes la base de datos y los medios. |

El informe (`notice` y la clave `compat` del resultado de REST, WP-CLI y la pantalla) dice todo lo anterior sin rutas del
servidor. Lo comprueban `tests/backups-restore-files-compat.php` (motor real sobre SQLite, `wp_mkdir_p()` de WordPress y
permisos de hosting: con el código de 1.0.79 fallan 8 de sus casos, entre ellos la carpeta de un plugin restaurada con
`0700`; con el de 1.0.80 antes de la revisión bk-180, el caso n, del tema con la carpeta de temas fuera de ABSPATH, y el p,
del `.htaccess` con el último tramo en PHP CLI; el o prueba `activate()` en una red) y
`tests/playground/backups-restore-files.sh` (WordPress 7.1.4, PHP 8.5: el respaldo de un sitio con drop-ins se
restaura por REST en otro con su caché vieja y sin `.htaccess`; en Chrome, la portada y la página interna con su CSS, su JS
y su imagen en 200 y aplicados; después, sin el tema del origen, restaurar sólo la base de datos deja `twentytwentyfive`: 27
comprobaciones en 124 s). Con el código de 1.0.79 el mismo ensayo deja el destino entero en 500 tras «restaurar bien»: el
`object-cache.php` del origen corta cada petición, también REST, y ya no se puede volver a restaurar desde el escritorio.
Al reubicar, la caché de páginas también conserva sus `.htaccess` y `web.config` (`Relocate::empty_dir()`).

**Límites.** Playground no es Apache: el `.htaccess` se ensaya con el filtro. Un drop-in que el sitio necesita de verdad
(la caché de objetos de este servidor) se instala con su plugin. La caché de una red se vacía entera al importar uno de sus
sitios (se regenera). `web.config` (IIS) no se escribe.

### Lo que la restauración conserva de este sitio

La restauración reemplaza la base de datos y los archivos, pero hay cosas que son de esta instalación y no del momento
que se restaura. Se apuntan en el diario de la restauración antes del cambio de tablas y vuelven después del SQL, también
si el proceso muere entre medias:

- el historial, el llavero, el registro del almacén privado, el estado de la migración y lo traído de un destino;
- **desde 1.0.76, al restaurar en otro sitio** (reubicación, un sitio extraído o una migración), la cuenta de quien
  restaura (con «Conservar mi acceso», encendido por defecto) y la ruta privada de acceso de este sitio: ver «Quien
  restaura sigue entrando»; **desde 1.0.79**, también las cuentas de los administradores de este sitio (con «Conservar
  los administradores de este sitio», encendida por defecto): ver «Los administradores de este sitio siguen entrando»;
- **desde 1.0.73 (H23 del ensayo E4), la configuración de Backups** al restaurar el respaldo de otra instalación
  (sin fila en el historial de aquí, como uno traído de un destino, o con otra identidad; uno subido también, aunque
  esté en la lista con su fila «Subido»: estar en la lista no lo hace de esta instalación), si este sitio tiene
  una propia: una
  conexión con nombre, un destino principal con conexión completa, automatizaciones distintas de la de serie, avisos o
  el respaldo antes de actualizar. Eso abarca los ajustes y destinos, las conexiones con nombre y sus credenciales
  (`digitalisimo_backups_credentials`, cifradas con las claves de este servidor y atadas a sus conexiones), el catálogo
  de servidores, las automatizaciones (los eventos de WP-Cron de las del origen se retiran; los de las de aquí se
  reprograman), los avisos, el respaldo antes de actualizar y el índice de los destinos. En una red, cada opción en su
  ámbito (sitio principal o red).

Antes, el SQL de un respaldo de otra instalación traía la configuración del origen: desaparecía sin aviso la conexión con
nombre que se había creado para traerlo, y este sitio heredaba la automatización del origen hacia el mismo destino (los
dos respaldaban en la misma carpeta). Un sitio sin configuración propia (una instalación nueva donde se recupera un
sitio perdido) recibe la del respaldo, como hasta ahora: sus credenciales se vuelven a cifrar con las claves de este
servidor (S4). Un respaldo de esta misma instalación (su fila lleva la identidad de aquí) devuelve, como siempre, la
configuración de su momento («todo viaja en el respaldo», S4): las conexiones y automatizaciones creadas después del
respaldo no siguen.

**La configuración del respaldo que no se aplicó** queda pendiente: así, un sitio nuevo que sólo creó una conexión para
traer el respaldo de un sitio perdido no termina sin respaldos automáticos sin que nadie lo note. Si el respaldo traía
automatizaciones activas o conexiones que no se aplicaron, su configuración entera (con sus credenciales ya cifradas
con las claves de este servidor; las que no se pudieron abrir siguen sin abrirse) se guarda **cifrada entera** (AEAD
XChaCha20-Poly1305 con una clave derivada de `AUTH_KEY` y `SECURE_AUTH_KEY`: ni el correo de los avisos ni los hosts,
usuarios y rutas del origen quedan en claro en la base) en `digitalisimo_backups_restore_notice` (de la red en
Multisite). Se anota antes de devolver la configuración de aquí y marcada con el diario de esa restauración: si el
proceso muere antes de retirar el diario, la operación siguiente no la recalcula ni la borra. Un servidor sin claves
propias en `wp-config.php` sólo da los recuentos (no la guarda). Un aviso persistente en el escritorio y en la tarjeta
de Backups dice «Este sitio conservó su configuración de Backups; el respaldo restaurado traía N automatizaciones (y M
conexiones) del sitio de origen que no se aplicaron» (con una sola, «que no se aplicó»), con dos acciones (también
`GET /restore-config`, `POST /restore-config/apply|discard` y `wp digitalisimo-backups restore-config status|apply|discard`).
Desde 1.0.75 (H26 del ensayo E5) N son las automatizaciones activas de la configuración del respaldo, las mismas que
«Aplicar» deja en pausa y cuenta después (antes contaba sólo las distintas de las de aquí: «1 automatización» y, tras
aplicar, «2 en pausa» con «Completo mensual»); un aviso que anotó 1.0.73 o 1.0.74 se recuenta al enseñarlo. Antes de
aplicarla se dice lo que se pierde: «Aplicarla reemplaza la de este sitio: se pierden 1 conexión («…») y 1
automatización («…»)», las conexiones con nombre y las automatizaciones de aquí que el respaldo no trae, con su nombre
si la frase cabe en 140 caracteres (si no, sólo cuántas); en la franja de Backups va a la vista, nunca plegada.

- **Aplicar la del respaldo**: pasa a la configuración del respaldo (ajustes y destino manual, conexiones, avisos por
  correo y automatizaciones) con sus automatizaciones **en pausa** (sin eventos de WP-Cron) hasta activarlas a mano, para
  que dos sitios no respalden a la misma carpeta sin querer; el aviso lo recuerda. Nada se activa sin el usuario: si el
  respaldo no traía la opción de automatizaciones (el origen usaba las de serie), las de serie quedan también en pausa.
  Si las claves de este servidor cambiaron desde la restauración, lo pendiente no abre (409 `pending_locked`) y sólo
  queda «Descartar». En la pantalla (la franja y el aviso del escritorio) se confirma escribiendo `APLICAR` en
  `digitalisimo_backups_config_confirmation`, como `RESTAURAR` o `QUITAR`: lo comprueba el handler de
  `digitalisimo_backups_restore_config` (la misma acción y el mismo nonce) y, sin la palabra, no cambia nada. REST y
  `wp … restore-config apply` aplican sin pedirla, como antes.
- **Descartar**: olvida la configuración del respaldo; la de este sitio sigue como está.

Además, tras cualquier restauración (también de este mismo sitio) que deja el sitio sin ninguna automatización activa,
el aviso lo dice.

## Restaurar por partes

Decisión del propietario del 2026-11-13: los respaldos siguen siendo siempre completos (I2 = no, ver «Objetivo») y
**restaurar por partes, sí**, «para restaurar únicamente lo que se necesita en un caso dado». Se elige qué parte de un
respaldo completo vuelve al sitio; nunca se crea un archivo parcial.

**Qué se elige** (`Digitalisimo_Backups_Restore_Parts`, la única fuente de las partes, los avisos y el informe):

| Parte (`parts`) | Qué reemplaza |
| --- | --- |
| `database` | Todas las tablas de este WordPress, con las mismas reglas que la restauración completa (abajo). |
| `core` | wp-admin, wp-includes y lo demás fuera de wp-content (los archivos de la raíz, su `.htaccess`); nunca `wp-config.php`. |
| `plugins` | La carpeta de plugins entera: los que el respaldo no tiene (instalados después) se retiran. |
| `themes` | La carpeta de temas entera, igual. |
| `uploads` | Los medios del respaldo; con la base de datos se retira lo que el respaldo no tiene, sin ella se conserva lo subido después (la biblioteca de ahora lo usa) salvo lo que PHP puede ejecutar (`.php`, `.phtml`, `.phar`…), que nunca es un medio. |
| `mu-plugins` | La carpeta de mu-plugins entera. |
| `content` | El resto de wp-content: idiomas, drop-ins (`object-cache.php`, `advanced-cache.php`, `db.php`) y otras carpetas. Como en la completa, lo que el respaldo no tiene aquí se conserva. |

Además, **plugins o temas concretos** (`plugins`, `themes`: el nombre de su carpeta o, en un plugin de un solo archivo,
el del archivo): sólo esa carpeta se reemplaza entera, como en el respaldo; los demás no se tocan. Deben estar en el
respaldo (la lista sale de las entradas del ZIP: la pantalla la pinta, `verify` la da en `parts.available` y
`wp … verify` la imprime); si no, 422 antes de tocar nada. Y **en una red, los medios de un sitio** (`sites`: 1 es el
principal, cuyos medios son los que no están en `uploads/sites/`), salvo en una red con el sistema antiguo de
`blogs.dir` (`ms_files_rewriting`), donde sólo se eligen los medios enteros.

Una parte cuenta por la carpeta real de esta instalación (`restore_layout()`): la raíz más larga gana, así que unos
medios dentro de wp-content son medios y no «resto»; lo que está fuera de wp-content es núcleo. Una carpeta que el sitio
no tiene (un sitio nuevo sin mu-plugins) sigue siendo su parte, por su ruta configurada: sus archivos del respaldo nunca
cuentan como «resto» (revisión A2). Elegir una parte entera que el respaldo no trae se rechaza (422), como un plugin
concreto que no trae: retiraría lo de ahora sin traer nada. Una selección presente y vacía (`parts=`, `--plugins=`, la
pantalla con todo desmarcado) responde 400: nunca es «todo». Con «Todo» marcado, marcar un plugin, tema o sitio
concreto empieza de cero (sólo eso), en el navegador y sin JavaScript.

**Igual de segura que la completa.** Es la misma restauración por pasos (`Digitalisimo_Backups_Restore_Job`) con la
selección en la especificación del trabajo (`spec.parts`; null es todo, la de siempre): la restauración de un
incremental, que primero reconstruye un respaldo completo virtual, entra por el mismo `service_restore()` con la misma
selección.

- **Verificación:** el paquete se verifica entero, como siempre (entradas, CRC y SHA-256 de cada una contra el
  manifiesto, firma o registro, el SQL en seco con el guardián, el plan de origen a destino), aunque sólo se use una
  parte: un paquete con una parte alterada no se restaura por ninguna. El espacio libre cuenta sólo lo elegido. Un
  sitio extraído de una red se restaura entero (sus reglas de cuentas, plugins y ajustes son del paquete entero): por
  partes, 422; el sitio convertido de un respaldo de red (`converted_from`) sí se restaura por partes.
- **Copia previa:** la de siempre, un respaldo **completo** bloqueado en el historial. Contiene lo que se va a
  reemplazar (y lo demás). Una copia previa sólo de lo elegido sería un archivo parcial, que esta decisión excluye, y
  exigiría cambiar la creación de respaldos (otra rama en paralelo la está cambiando). Su coste es el de siempre.
- **Pasos, mantenimiento y reanudación:** las mismas fases, puntos de control, tramos y puerta del mantenimiento.
  Sin la base de datos, la fase «base de datos» no importa nada (`tables.json` vacío): ninguna tabla temporal, ningún
  `RENAME`, y el historial, el llavero, las credenciales, la configuración de Backups y las cuentas siguen como están;
  tampoco se aplica la reubicación de las tablas (son las de este sitio).
- **Lo que no se eligió no se toca:** ni se recorre (una carpeta que no lleva a lo elegido ni se abre: los medios de
  un sitio grande no se recorren al restaurar un plugin), ni se compara, ni se prepara, ni se mueve, ni se retira.
  `tests/backups-restore-parts.php` y `tests/playground/backups-restore-parts.sh` lo comprueban con la huella de cada
  archivo y de cada tabla antes y después.
- **Vuelta a la copia previa:** si falla después de empezar el cambio, la vuelta automática (y «Volver a la copia
  previa» o `wp digitalisimo-backups jobs rollback`) restaura desde la copia previa completa **sólo las mismas partes**
  (hereda `parts`): lo que la restauración trajo y la copia no tiene (un plugin que ya no estaba en el sitio, un medio
  borrado antes, también en «medios» sin la base) se retira,
  y lo no elegido no se toca tampoco al volver. Sin la base de datos, el sitio se da por cambiado en cuanto empieza el
  cambio (no hay tablas que lo decidan): ante la duda, se vuelve.
- **Con la base de datos**, las mismas reglas que la completa: reubicación de E1 (direcciones, rutas, prefijo, red),
  configuración de Backups de este sitio (H23), acceso de quien restaura y ruta de acceso (1.0.76) y el diario de una
  restauración interrumpida.

**Coherencia.** Restaurar sólo archivos de plugins sin la base, o la base sin archivos, puede dejar un sitio incoherente
(versiones de plugins y esquema). Antes de confirmar se avisa, sin bloquear (`RULES`): plugins, temas, núcleo o medios
sin la base de datos; la base sin todos los plugins, sin los temas, sin el núcleo o sin los medios; el resto de
wp-content (drop-ins) sin los plugins. Cada aviso dice el riesgo y qué conviene elegir junto. Con un ZIP legible, la
confirmación nombra además los plugins y temas que se retirarían por no estar en el respaldo y avisa si alguno está
activo. La pantalla evalúa las mismas reglas en el navegador (`tests/backups-restore-parts-ui.mjs` las lee del PHP).

**Superficies.** Pantalla: «Qué restaurar» del panel de cada fila y de «Restaurar un archivo suelto» (ver «Pantalla»).
REST: `parts`, `plugins`, `themes` y `sites` en `verify` y `restore`. WP-CLI: `--parts`, `--plugins`, `--themes` y
`--sites` en `verify` y `restore`. Las tres llaman a `service_restore()` y `service_verify()`.

**Informe.** El resultado (pantalla, REST, WP-CLI) lleva `parts`: `all`, `restored` (las partes y los concretos),
`not_restored`, `label` y `coherence`; el aviso empieza por «Restauración por partes: se restauró …; no se tocó …»,
que también lleva el correo de una restauración terminada; el de una que falla dice qué se pidió. El estado de una
restauración en curso y `digitalisimo_backups_last_restore` nombran la selección.

**Fuera, y por qué.**

- **La base de datos de un sitio de la red.** Las tablas de un sitio (`wp_N_*`) dependen de tablas globales que no
  serían del mismo momento: los usuarios y sus roles en ese sitio (`usermeta`, `wp_N_capabilities`), `blogs`, `site` y
  `sitemeta`. La reubicación de E1, el cambio atómico de tablas, H23 y la conservación del acceso están pensados para la
  base entera. Restaurar sólo esas tablas podría dejar entradas con autores que no existen o cuentas sin su rol, sin
  forma de detectarlo antes; no se ofrece. Los medios de un sitio sí (son archivos), y para recuperar un sitio entero
  está «Extraer un sitio de la red».
- **UpdraftPlus y Backuply** se restauran por partes desde 1.0.80 y 1.0.68: su importación deja un ZIP de Backups que se
  restaura por pasos.
- **Un respaldo cifrado** (`.dgbk`): la pantalla ofrece las partes enteras, pero sus plugins y temas concretos sólo se
  ven al descifrarlo (`verify` por REST o WP-CLI con la frase); se eligen por REST o WP-CLI.

**Memoria (64 MB).** El archivo de WP-CLI (`class-backups-cli.php`, unos 208 KB compilados) se carga sólo en WP-CLI,
que define `WP_CLI` antes de cargar los plugins. La clase de las partes se carga con el plugin, nunca a demanda (revisión
A1: el final de una restauración pone en su sitio la carpeta de Backups del respaldo, quizá de una versión sin ese
archivo, y después todavía escribe el informe), al final de `class-backups.php`, y la lógica de las partes vive en ella:
en Playground (php-wasm, sin opcache) la clase principal estaba al borde de un escalón de memoria. Medido con WordPress
cargado: el motor de la restauración (`trait-backups-restore-engine.php`) con entre 20 y 50 sentencias más, o con
6 KB más de literales, sube 0,8 MB **cada petición** (10,34 → 11,14 MB al incluir los plugins); 6 KB de comentarios
`//` no cambian nada y, en cambio, los docblocks `/** */` sí cuentan (PHP los guarda con cada método). Con esos 0,8 MB,
la verificación de una restauración y el empaquetado de un respaldo agotaban los 64 MB (`fread()` de 1 MiB por archivo)
donde main pasaba. Por eso los comentarios de la segunda mitad del motor son `//`: con todo lo de esta función, la carga
queda igual que en main (10 337 272 frente a 10 336 648 bytes). Cualquier cambio futuro del motor debe medirse así
(`tests/playground/backups-restore-parts.sh` anota la memoria de cada petición en `ctl/memory.jsonl`).

**Ensayo en Playground** (`tests/playground/backups-restore-parts.sh`, WordPress con los límites del propietario: 64 MB y
30 s, también al crear el respaldo de referencia; respaldo desde la pantalla, restauraciones por REST que avanzan sólo con
ticks web). Con la huella de cada tabla y de cada archivo antes y después: sólo la base de datos (las tablas como en el
respaldo, ningún archivo distinto), sólo el plugin «demo», sólo los medios (lo subido después se conserva, el `.php`
inyectado sale), sólo los temas (sale el instalado después), los plugins con una falla a mitad del cambio (la vuelta a la
copia previa deja todo idéntico) y, en otro sitio de otra dirección, sólo la base de datos del primero (E1: sus datos con
las direcciones de este sitio, 0 URL del origen pendientes, ningún archivo distinto, quien restaura sigue entrando).
Validado en 1 446 s y, con el código final (a113acd3), en 1 425 s (sitio y otra dirección) y 554 s (red); una petición de la verificación agotó los 64 MB y el trabajo siguió desde su punto de control, como
pasa con main. Una diferencia en `wp_options` sólo cuenta si no es de las que WordPress escribe solo (cachés,
`recovery_keys` tras un fatal). En una red: sólo los medios del subsitio (los del principal intactos) y sólo la base de
datos.

**Límites declarados.** La verificación y la copia previa cuestan lo mismo que en la completa (todo el paquete y todo
el sitio), aunque se restaure un plugin. El plan de reubicación se calcula y sus problemas rechazan el respaldo también
sin la base de datos (las mismas reglas). No probado en MySQL
real ni en el hosting del laboratorio.

## Extraer un sitio de la red

Desde 1.0.63. Saca un sitio de una red Multisite como paquete restaurable en un WordPress individual, en otro
servidor y otro dominio, que puede ser de otro dueño. El sitio sigue en la red: extraerlo no lo cambia ni lo retira.

**Cómo.** En la red, Backups → «Extraer un sitio como WordPress individual»: el sitio, qué hacer con los
superadministradores que no son miembros, la frase propia del paquete, si copiar las claves y cuentas que el sitio hereda
de la red y el destino. Encola un trabajo del mismo motor que los respaldos completos (tarjeta «Trabajos»: «Extracción de
red.test/dos como WordPress individual»), con sus fases, reintentos y verificación; el paquete
`extracted-site-<sitio>-<fecha>-<rand>` (`.zip`, o `.dgbk` con frase) queda en el historial de la red como «Sitio
extraído», se descarga como cualquier respaldo y no aparece en «Restaurar» de la red. En el destino, un WordPress
individual recién instalado con Backups: se copia a su almacén privado, aparece en «Restaurar» como archivo sin registro y
se restaura con su frase (`RESTAURAR`) o, sin frase, con `RESTAURAR SIN FIRMA`. Después se entra con un usuario del sitio
extraído y, con «Conservar mi acceso» y «Conservar los administradores de este sitio» (por defecto), también con la
cuenta de quien restauró y las de los administradores del destino; las demás cuentas que tenía el destino ya no existen
(ver «Quien restaura sigue entrando» y «Los administradores de este sitio siguen entrando»). REST `POST /sites/<id>/extract` y
`wp digitalisimo-backups extract <id> --network` usan el mismo caso de uso (`Digitalisimo_Backups::service_extract()`).

**Quién.** Es una acción de la red: sólo un superadministrador (en WP-CLI, la cuenta del sistema), desde el sitio
principal y con el alcance de red explícito (`network=true`, `--network` o el formulario de la administración de la red).
La tarjeta sólo existe en la administración de la red y el handler rechaza el envío sin ese contexto: un sitio no puede
extraer otros sitios. Una extracción pendiente de un sitio no se duplica (409).

**Cifrado: la frase del paquete, nunca la clave de la red.** La clave de la red abre todos sus respaldos (los datos de
todos los sitios), así que nunca cifra ni firma un sitio extraído. Con una frase propia (16 caracteres o más; en REST sólo
en el cuerpo, `secret`; en WP-CLI `--secret-file` o `--secret-stdin`) el paquete se cifra y se firma con una clave
derivada de ella como la de «Seguridad» (PBKDF2-SHA256 con su salt, que viaja en el paquete): en el destino basta esa
frase. Mientras dura el trabajo, la clave vive envuelta con `AUTH_KEY` y `SECURE_AUTH_KEY` en el almacén privado y se
borra al registrar el paquete; nunca entra en el llavero. Sin frase, el paquete sale sin cifrar y sin firma, salvo que la
red tenga el cifrado activo: entonces la frase es obligatoria (nunca sale en claro lo que debía cifrarse). La cabecera del
`.dgbk` dice `scope: extracted-site` y `multisite: false`, y debe coincidir con el manifiesto que lleva dentro.

### Qué lleva el paquete

El paquete es un WordPress individual cuyo prefijo de tablas es el que el sitio tenía en la red (`wp_N_`; el sitio
principal, `wp_`): así sus metas y sus roles ya llevan el prefijo de esa instalación, y al restaurar el motor de
reubicación (ver «Restaurar en otro dominio») los pasa al prefijo del destino junto con las URL y las rutas. La extracción
no reescribe ninguna URL, ruta ni prefijo: decide qué viaja, y todo por lista blanca.

| Parte | Qué viaja |
| --- | --- |
| Tablas | Las del sitio (`wp_N_*`; del sitio principal, las `wp_*` que no son globales de la red ni de otro sitio `wp_<n>_*`), más `wp_users` y `wp_usermeta` como `wp_N_users` y `wp_N_usermeta`, leídas sólo para los usuarios que viajan. Manifiesto v3 con `scope: extracted-site`, `multisite: false`, `table_prefix: wp_N_`, `home_url` del sitio, `origin` (el sitio descrito como el WordPress individual que será) y `extract` (el informe). |
| Usuarios | Los miembros del sitio (tienen `wp_N_capabilities`, aunque sea sin rol), con todos sus datos y el hash de su contraseña. Los superadministradores que no son miembros, según `super_admins`: `none` (por defecto) ninguno; `managing`, como administrador sólo quien tiene el correo de administración del sitio (quien tiene un rol con `manage_options` en el sitio ya es miembro); `all`, todos. Haber escrito una entrada, una revisión o un comentario no prueba que se administra el sitio: WordPress guarda como autor a quien edita, también como soporte. Un usuario bloqueado en la red (`spam` o `deleted`) nunca viaja como miembro ni como administrador, porque fuera de la red WordPress no comprueba esas marcas. |
| Autores sin cuenta | Quien escribió entradas o comentarios y no viaja como miembro ni como administrador (un usuario retirado del sitio, un superadministrador, un usuario bloqueado) viaja sólo con lo que pinta su autoría: usuario y nombre público, y de sus metas `nickname`, `first_name`, `last_name` y `description`. Sin contraseña, correo, web, rol ni ninguna otra meta (ni la facturación de otra tienda ni su segundo factor). |
| Metas de usuario | Las del sitio (`wp_N_*`) tal cual. No viajan las de otros sitios (`wp_<n>_*`), las de núcleo del sitio principal (`wp_capabilities`, `wp_user_level`, `wp_user-settings`, `wp_user-settings-time`, `wp_dashboard_quick_press_last_post_id`, `wp_persisted_preferences`, `wp_media_library_mode`), una del principal cuyo nombre ya tiene el sitio, ni `primary_blog` y `source_domain`. Las demás globales de los miembros viajan (también las de un plugin con el prefijo de la red sin número, `wp_2fa_…`, que nunca dan permisos), incluidas las que otros sitios de la red guardaron sobre ellos. |
| Roles | `wp_N_user_roles`, con sus roles y capacidades tal cual. |
| Opciones | `active_plugins` con los plugins activos en el sitio, los activados en la red y Backups (quien restaura); `upload_path` y `upload_url_path` vacías; los ajustes de red DIGITALÍSIMO que hereda, materializados (tabla siguiente). Las opciones `digitalisimo_backups_*` del sitio no viajan. |
| Archivos | Los archivos de la raíz que trae WordPress (`index.php`, `wp-*.php` del núcleo, `xmlrpc.php`, `license.txt`, `readme.html`, `wp-config-sample.php`), `wp-admin` y `wp-includes`; de `wp-content`, sólo `index.php`; mu-plugins (se avisan y se listan), idiomas, los plugins activos (del sitio y de la red), el tema y su padre, y los medios del sitio: `uploads/sites/N/` (o `blogs.dir/N/files`, o la carpeta que calcula WordPress para el sitio) pasa a `uploads/`; del sitio principal, `uploads/` sin `sites/`. Un nombre de tema o de plugin con `.`, `..` o una barra no se usa (el informe lo nombra) y cada carpeta debe quedar dentro de su raíz; la verificación rechaza cualquier entrada con `.` o `..` o fuera de las raíces de un respaldo. |

Ajustes de red que se materializan en las opciones del sitio, con la misma resolución de cada plugin
(`contenido → sitio → red → default`, ver `AGENTS.md`), leyendo sus datos aunque el plugin no esté cargado, **sólo si el
plugin está activo en el sitio** (por su archivo principal) y **por lista blanca**:

| Plugin | Opción del sitio · de la red | Cómo |
| --- | --- | --- |
| SEO | `digitalisimo_integrations_options` · la misma en `sitemeta` | Una clave que el sitio hereda (`digitalisimo_seo_network_inherit`, o `digitalisimo_module_network_inherit` para las de módulos) toma el valor de la red si la red lo tiene y está en la lista de ajustes de SEO; las de identidad del sitio nunca. Las reglas de rastreadores IA que el sitio marcó «heredar» toman la de la red. |
| Tools | `digitalisimo_tools_site_options` · `digitalisimo_tools_site_defaults` | Cada ajuste heredado (ruta privada de acceso, redirección de adjuntos, desplazamiento en móvil) toma el de la red; sin la opción del sitio, como la importaba Tools desde SEO. |
| Elements (front) | `digitalisimo_elements_front` · `digitalisimo_elements_front_defaults` | Cada interruptor que el sitio no personalizó (`own`) toma el de la red, o el neutro si la red no lo guardó; sólo booleanos. |
| Elements (Google Places) | `digitalisimo_elements_google_places_key` | La del sitio o, si no tiene, la de la red (de la cuenta de la red). |
| Hosting | `digitalisimo_hosting_options` | Con «heredar de la red», los ajustes de la lista; usuario, cuenta y clave de Namecheap son de la cuenta de la red. |
| IA Tools | `digitalisimo_ai_options` | Con «heredar de la red» (lo que hace un sitio sin opción), los ajustes de la lista y los proveedores sin su clave. |

Lo que es de la cuenta de la red (claves de API de SEO, de los proveedores IA, de Google Places, de Namecheap y de IPinfo,
la cuenta de Namecheap, la clave de IndexNow, los códigos de verificación de buscadores y los identificadores de
medición) **sólo** viaja con `network_secrets` («Copiar también las claves y cuentas de la red», `--network-secrets`): sin
marcarlo queda vacío y el informe dice cuáles. Una clave que no está en la lista (un ajuste nuevo de un plugin) no se
copia y el informe la nombra (`not_copied`): un secreto nuevo nunca viaja sin pedirlo. Un plugin inactivo en el sitio no
recibe nada de la red (el informe lo dice, `inactive`): si el nuevo dueño lo activa después, no entra en vigor, por
ejemplo, la ruta privada de acceso de la red. Las claves que el sitio guardó como suyas viajan siempre.

### Qué no lleva y por qué

- **Archivos de configuración de la raíz** (`wp-config.php`, `wp-config-*.php`, `wp-salt.php`, `.env` y todo lo que no es
  del núcleo): llevan la contraseña de la base de datos, las salts o claves de la red. El paquete trae el núcleo limpio y
  el destino conserva los suyos (una restauración nunca escribe `wp-config.php`).
- **Drop-ins** (`db.php`, `object-cache.php`, `advanced-cache.php`, `sunrise.php` y los demás): son del servidor de la red
  (HyperDB, Memcached, caché de página) y en otro servidor lo dejarían sin servicio. La pantalla y el informe los nombran;
  el destino conserva los suyos.
- **La configuración de Backups de la red** (destinos, credenciales, historial, automatizaciones): es del servidor de la
  red. Al restaurar, la del destino se conserva; antes, lo que siguiera en claro en sus ajustes pasa a su almacén cifrado,
  así que una restauración interrumpida tampoco la pierde (el diario lleva el almacén cifrado, nunca un secreto en claro).
- **Usuarios de otros sitios**, superadministradores que no son miembros (por defecto), usuarios bloqueados que no
  escribieron en el sitio, y la contraseña, el correo y las metas de los autores sin cuenta.
- **Plugins y temas que el sitio no usa**, otros archivos de la raíz y las carpetas de `wp-content` de otros plugins
  (cachés, registros), **tablas sin número de sitio que no son de WordPress** (de plugins del sitio principal o globales de
  un plugin): el paquete sólo lleva cuántos; los nombres se quedan en el historial de la red, porque pueden ser de otros
  clientes. En una red de más de 500 sitios las tablas no se listan.
- **Los `sitemeta` de otros plugins**: el informe del paquete los nombra para revisarlos.
- **Los fragmentos PHP de red de Tools**: son código firmado con las claves de cada servidor; se copian a mano en
  Herramientas → Código PHP del sitio extraído.

Viajan, con aviso en la pantalla y su lista en el informe, los **mu-plugins** de la red: pueden llevar personalizaciones
de otros sitios o claves de la agencia; revísalos antes de entregar el sitio.

### Restaurar el paquete

Sólo en un WordPress individual: una red rechaza el alcance `extracted-site` antes de tocar nada, y el alcance `site` de
la vía antigua sigue rechazado en todas partes. Pasa por lo mismo que cualquier restauración: comprobación previa (la
lista de «Restaurar» y `verify` lo dan por compatible y dicen «Origen → este sitio» con lo que se reescribirá), copia
previa, diario y recuperación. El motor de reubicación (ver «Restaurar en otro dominio») cambia el prefijo `wp_N_` por el del destino (tablas,
`wp_N_user_roles`, `wp_N_capabilities` y demás metas), las URL del sitio por las del destino y las rutas del servidor; la
extracción añade a su mismo plan los pares de la URL de los medios del sitio en la red (`…/wp-content/uploads/sites/N`, la
misma carpeta servida desde el dominio de la red y, en una red antigua con `ms_files_rewriting`, la URL `…/files`) a la
de los medios del destino, porque los archivos pasaron a `uploads/`. Después vacía el CSS generado de Elements, que se
regenera con las nuevas URL. Quedan, como en cualquier restauración en otro dominio, la columna `guid`, los correos y los
enlaces a otros sitios de la red (siguen apuntando a ellos). La respuesta y el aviso de la pantalla dicen con qué cuentas
se entra. Fuera de la red, administradores y editores recuperan `unfiltered_html` (en la red era sólo del
superadministrador): el aviso lo dice y sugiere `DISALLOW_UNFILTERED_HTML` si no se quiere. Con «Conservar las direcciones
del respaldo» (`addresses=backup`) el sitio queda con su dirección de la red y sólo cambian el prefijo, las rutas y la
carpeta de los medios.

### La vía antigua (`create_site()`)

La exportación v2 de un sitio (tablas renombradas a `wp_`, `migration.json` con el alcance `site` y
`MIGRAR-A-WORDPRESS-UNICO.txt` con pasos manuales) se conserva por compatibilidad: sólo la llama una automatización
incremental anterior a 1.0.38, sin botón, y su paquete nunca se restaura. Llevaba todos los usuarios de la red, dejaba
los roles como `wp_N_capabilities`, no movía `uploads/sites/N` ni dejaba activos los plugins de red. La vía recomendada
es «Extraer como WordPress individual».

Ensayo en WordPress Playground (`tests/playground/backups-site-extract.sh`): WordPress 7.1.4, PHP 8.5, SQLite y
DIGITALÍSIMO Elements. Una red por subdirectorios `red.test` con `/dos/` y `/tres/`, usuarios de cada tipo (dueña y
editora del sitio, un suscriptor, una administradora sólo del otro sitio, un superadministrador que escribió en el sitio
sin ser miembro y otro que no lo administra), un ajuste de red de Tools (inactivo en el sitio), una página de Elements con
fondo, imagen y enlaces y entradas creadas desde el sitio y desde el principal (las dos URL de los medios). La extracción
del sitio 2 por el formulario real de la red (superadministrador, nonce, alcance de red) y la cola por pasos tarda 37 s
(paquete de 63 MB); en otro WordPress individual (`http://127.0.0.1:<puerto>`, prefijo `wp_`, otras salts) se restaura
como archivo suelto en 36 s, con el plan de E1 (prefijo `wp_2_ → wp_`, dirección, las dos URL de los medios y la ruta
`uploads/sites/2 → uploads`; comprobación final con 0 URL y 0 rutas pendientes). 57 comprobaciones por HTTP, todas en
verde (198 s): cada miembro entra por `wp-login.php` con su contraseña de la red y abre lo que su rol permite; el
superadministrador que no es miembro no entra (viaja como autor sin contraseña) y los que no son del sitio no existen;
contenido y medios iguales, servidos desde `uploads/`; la página de Elements y su CSS regenerado con el dominio nuevo;
plugins activos; la configuración de Backups del destino intacta; ningún rastro de `red.test/dos` ni de `uploads/sites/2`.

Límites declarados: un plugin que guarda datos de cada sitio fuera de sus tablas `wp_N_*` y de `uploads/sites/N` (una
carpeta propia en `wp-content` o una tabla global) no los lleva. Una meta de usuario con el prefijo de la red y sin número
que no es de WordPress viaja con un miembro aunque fuera del sitio principal (no se distingue de una global de un plugin),
salvo que el sitio tenga una con el mismo nombre. `super_admins = none` no deja fuera a un superadministrador que es
miembro del sitio (viaja con su rol del sitio, como cualquier miembro). Al extraer el sitio principal, `SHOW TABLES`
recorre todas las tablas con el prefijo de la red. La URL `/files/` de una red con `ms_files_rewriting` se comprobó por
unidad, no en un ensayo con una red así.

## Restaurar una red en un WordPress individual

Pedido del propietario del 2026-11-16: «Subí un respaldo y no me deja restaurarlo en otro sitio: me sale la etiqueta “No
se restaura aquí”. Revisa a la perfección UpdraftPlus de referencia […] los sitios se podían respaldar entre varios WP sin
problemas». Desde la rama `backups/network-to-single`, el respaldo de una red se restaura en un WordPress individual igual
de simple que uno del mismo tipo: en la confirmación se elige **qué sitio de la red** queda como este WordPress.

**Cómo se ve.** La fila del respaldo de la red (subido, agregado, traído de un destino o hecho aquí) ya no lleva «No se
restaura aquí»: tiene «Restaurar» y su panel dice «Es el respaldo de una red y este WordPress es individual: se restaura
el sitio *X* de la red como este WordPress (sus tablas, sus usuarios con sus roles, sus plugins, su tema y sus medios); lo
demás de la red no entra», con la lista de sus sitios (dominio y ruta, el principal marcado y elegido por defecto). La lista
la guarda la fila al subirlo (`sites`, de la verificación de la subida); una fila anterior la calcula al abrir su panel y
la guarda; sin poder leerla (un `.dgbk` sin su clave) se pide el número del sitio. En «Más del sitio de la red», como al
extraer un sitio: los superadministradores que no son miembros (ninguno por defecto) y copiar las claves de la red (no por
defecto). «Restaurar un archivo suelto» pide el número (vacío: el principal). REST: `site`, `super_admins` y
`network_secrets` en `verify` y `restore` (y `site` en `POST /migration/pull`); `GET /backups` da `network_sites`; `verify`
añade `convert` (el sitio, su dirección, los de la red, el principal, sus usuarios, plugins y tema) y el «origen → este
sitio» con la dirección de ese sitio y su prefijo (`wp_2_ → dst_`). WP-CLI: `--site`, `--super-admins` y
`--network-secrets` en `verify` y `restore`, y `--site` en `migrate`. `site` en otro respaldo, o `sites` (medios de la red)
en un WordPress individual, responden 400; un sitio que la red no tiene, 422 con la lista de sus sitios, sin tocar nada.

**Qué queda.** Lo mismo que «Extraer como WordPress individual» aplicado a ese sitio **dentro del respaldo** (no a la red
viva, que puede no existir): las decisiones son las de `Digitalisimo_Backups_Site_Extract_Export` (ahora `prepare()` lee la
red viva y `from_facts()` recibe esos mismos datos leídos del SQL del respaldo) y el paquete es el de un sitio extraído
(alcance `extracted-site`, con `converted_from`):

- sus tablas (las `wp_N_*`; del principal, las `wp_*` que no son de la red ni de otro sitio) con el prefijo de aquí; ni
  `blogs`, `site`, `sitemeta`, `signups`… ni las de otros sitios;
- sus miembros con su contraseña y su rol (`wp_N_capabilities` → `<prefijo>capabilities`), los autores sin cuenta sólo con
  su perfil público, los bloqueados en la red (spam o deleted) nunca como miembros, sus metas propias ganan a las del
  principal; y quien restaura sigue entrando («Conservar mi acceso», 1.0.76). Los administradores de este WordPress los
  conserva la pieza común de la rama `backups/keep-site-admins`, en el mismo punto (esta rama no toca
  `class-restore-access.php`);
- `active_plugins` = los del sitio + **los activados en la red** (`active_sitewide_plugins`, regla dura: UpdraftPlus los
  pierde) + Backups; los ajustes de red DIGITALÍSIMO que hereda, materializados; su tema y su padre;
- archivos: el núcleo (sin `wp-config.php` ni otra configuración de la red), mu-plugins, idiomas, los plugins activos, sus
  temas y sus medios, que pasan de `uploads/sites/N` (o `blogs.dir/N/files`, o su `upload_path`) a `uploads/`; del
  principal, `uploads/` sin `sites/`. Los drop-ins de la red no viajan;
- la reubicación de E1 a la dirección, la ruta, las rutas del servidor y el prefijo de aquí, con las URL de sus medios en
  la red (también las servidas desde el dominio del principal) a `uploads/`.

**Cómo funciona.** La petición abre el respaldo como siempre (SHA-256, firma, descifrado de un `.dgbk`), pide su
confirmación (`RESTAURAR`, o `RESTAURAR SIN FIRMA` para uno sin firma ni registro) y encola el trabajo `convert`
(`Digitalisimo_Backups_Site_Convert_Job`, `includes/class-backups-site-convert-job.php`; la clase que convierte,
`includes/class-backups-site-convert.php`, se carga sólo al usarse), que por tramos reanudables y sin tocar el sitio:
copia `database.sql` comprobado contra su manifiesto; lee del SQL lo que la extracción lee de la red viva (sitios, opciones
del sitio, ajustes de la red, miembros, superadministradores, autores, bloqueados, metas propias; sólo las filas que hacen
falta, con el guardián SQL); escribe el SQL del sitio (cada sentencia por el guardián; usuarios, metas y opciones por el
exportador de la extracción); copia al ZIP cada archivo que viaja, **comprobado contra el SHA-256 del manifiesto de la
red**; cierra el manifiesto v3 del sitio, firmado con la clave del respaldo si este sitio la tiene, y lo entrega a la
restauración de siempre, que lo vuelve a comprobar entrada por entrada. La confianza es la del respaldo de la red (firmado
con una clave de aquí: firmado; con la frase escrita o registrado aquí: registrado; subido: «subido», basta `RESTAURAR`;
sin firma: `RESTAURAR SIN FIRMA`). La conversión cuenta como una restauración en la cola (ningún respaldo empieza mientras
dura) y se cancela sin que el sitio cambie. El panel de avance la sigue como el primer 20 % de la barra («Convirtiendo el
sitio de la red en este WordPress», con sus fases) y la restauración, el resto.

**Todo lo de siempre sigue valiendo:** verificación, copia previa completa y bloqueada, trabajo por pasos reanudable,
mantenimiento, vuelta automática a la copia previa (una falla después del cambio deja el sitio como estaba), H23 (la
configuración de Backups de aquí se conserva), «Conservar mi acceso», **restaurar por partes** (el sitio convertido sí lo
admite: sólo la base de datos, sólo los medios, plugins concretos de ese sitio…), incrementales (el punto de la red se
reconstruye, después se convierte su sitio y después se restaura), cifrado DGBK, subidos, agregados y traídos. La
**migración con clave** de una red a un WordPress individual ya no se rechaza: la restauración de la migración pasa por
la misma conversión del sitio elegido (`site`; por defecto el principal), con su copia previa marcada para «Deshacer». Un
respaldo de una red en una red sigue restaurando la red entera, como siempre.

**Reutilizable.** `Digitalisimo_Backups_Site_Convert::materialize( $report, $options, $almacén, $clave )` convierte en una
petición el sitio N de un respaldo de red abierto en un paquete de sitio extraído (con `prepare()`, `read_slice()`,
`sql_slice()`, `files_slice()` y `seal()` por tramos); `inspect_site()` lo describe sin convertirlo. La rama
`backups/single-to-network` lo usará para «un sitio de una red → otra red».

**UpdraftPlus 1.26.14** (leído, no copiado: `class-updraftplus.php` 5452-5455, `restorer.php`, `includes/migrator-lite.php`):
con un respaldo de red en un sitio individual sólo avisa «Only the first site of the network will be accessible» y lo
restaura **todo**: quedan `blogs`, `site`, `sitemeta` y las tablas de los demás sitios, los plugins activados en la red dejan
de estar activos, los superadministradores dejan de serlo, `uploads/sites/N` se queda en el disco y no se puede elegir otro
sitio que el primero. Aquí se elige el sitio, queda un WordPress individual limpio y equivalente, y todo pasa por la
restauración verificada, con copia previa y vuelta atrás. Su migración directa con clave exige el mismo tipo de instalación.

**Límites.** La conversión necesita espacio para el SQL del respaldo, el del sitio y su ZIP (se comprueba antes de copiar).
Las carpetas de plugins, temas y mu-plugins del respaldo se buscan en las de su `wp-content` (el manifiesto no guarda
`WP_PLUGIN_DIR` propios). Un archivo enorme se copia entero en un tramo (como al reconstruir un punto): con 30 s, WP-CLI.
La lista de sitios de la pantalla muestra los 500 primeros (los demás, por su número). Un sitio con dominio propio queda
con la dirección de aquí, como cualquier sitio extraído. Lo que la extracción ya declara: un plugin que guarda datos del
sitio fuera de sus tablas y de su carpeta de medios no los lleva, y `ms_files_rewriting` se comprobó por unidad.

**Pruebas.** `tests/backups-network-to-single.php` (falla con el código anterior: N1 a N11, la lista, verify, el sitio 2 y
el principal, por partes, rechazos, REST y WP-CLI, la vuelta a la copia previa, un `.dgbk`, un punto incremental y la
migración), `tests/backups-progress-ui.mjs` (P15b) y, en Playground con Chrome,
`tests/playground/backups-network-to-single.sh`: una red de subdirectorios con el principal y dos sitios (contenido,
medios, usuarios con roles distintos, un plugin activado en la red y uno por sitio, un tema por sitio), su respaldo
**subido** a un WordPress individual en otra dirección por «Subir un respaldo», y desde la pantalla el sitio 2 y después el
principal, con huellas del contenido, los medios servidos desde `uploads/`, los usuarios que entran con su contraseña, los
plugins activos, ninguna tabla de la red y la portada sin errores; y una restauración con una falla después del cambio que
vuelve sola a la copia previa.

## Importar un sitio en una red

Rama `backups/single-to-network` (pedido del propietario del 2026-11-16: «Subí un respaldo y no me deja restaurarlo en
otro sitio: me sale la etiqueta “No se restaura aquí”… déjalo igual que UpdraftPlus, sin importar multisite o WP
normal»). En una red, el **paquete de un sitio** —el respaldo de un WordPress individual, un sitio extraído de otra red
(«Extraer un sitio de la red») o la copia de un sitio de una red (alcance `network-site`, la copia previa de un
reemplazo)— se restaura desde la administración de la red (superadministrador, alcance de red explícito) **como sitio
nuevo de la red** o **reemplazando un sitio** que no es el principal. La fila subida ya no dice «No se restaura aquí»: su
«Restaurar» ofrece las dos opciones, con la dirección del sitio nuevo sugerida desde el respaldo (el primer nombre de su
dominio o el final de su ruta, libre en la red: `tienda`, `tienda-2`…; ruta en una red por subdirectorios, subdominio en
una por subdominios; sin los nombres reservados de WordPress). Lo mismo en «Restaurar un archivo suelto», REST
(`into=new|<id>`, `address`; verify responde `import`), WP-CLI (`--into`, `--address`) y la migración con clave de un
individual a una red. Un respaldo de red en una red sigue igual (la red entera).

**Cómo.** Es la restauración por pasos de siempre (verificación, copia previa, base de datos a tablas temporales, archivos
preparados, cambio, direcciones, limpieza; reanudable tras una muerte) con la especificación `into` del trabajo
(`Digitalisimo_Backups_Site_Import` decide; `Digitalisimo_Backups_Site_Import_Engine` lo conecta a cada fase):

| Parte | Qué pasa |
| --- | --- |
| Tablas | Las del respaldo pasan al prefijo del sitio (`<base>N_`, también `<base>N_user_roles` y las metas de usuario con prefijo) y el motor de E1 reescribe hacia ese sitio su dirección, sus rutas y la URL de sus medios (`…/wp-content/uploads` → `…/wp-content/uploads/sites/N`, como par propio y antes que la URL del sitio: la ruta más larga del mismo host manda), también en serializado, JSON y URL codificadas. Un sitio extraído lleva además sus medios de su red (`/sites/K` y su alias). El cambio es el de siempre: un `RENAME TABLE` (o la transacción de SQLite) sólo de las tablas del sitio. |
| Usuarios | `users` y `usermeta` del respaldo **no** se cambian por los de la red: se funden en ellos dentro del paso del cambio, con su diario (`users.json`), antes de que pasen las tablas. Mismo usuario y mismo correo: es esa cuenta de la red. Mismo correo y otro usuario: también (el correo identifica a la persona en WordPress). Mismo usuario y otro correo: es otra persona, que entra con un nombre libre (`socia-2`; también con su correo) y su contraseña del respaldo. Sin coincidencia: cuenta nueva con su contraseña del respaldo. Ninguna cuenta de la red pierde su contraseña, su correo, sus metas globales ni su rol en otro sitio; los superadministradores no cambian. Los roles del respaldo pasan a `<base>N_capabilities`; las sesiones del origen no viajan. **Sólo el sitio de destino:** ningún usuario del respaldo, creado o fundido, recibe una meta con el prefijo base de la red que no sea la de ese sitio (`wp_capabilities`, `wp_user_level`, `wp_user-settings` del principal, `wp_2_capabilities` de otro sitio, ni los permisos de otro sitio del origen ya con el prefijo del sitio, `wp_N_2_capabilities`): ningún privilegio en otro sitio de la red. El plan de E1 ya descarta esas claves de permisos (`site_scope()` con el prefijo de la red) y la fusión descarta todas. **Sin capacidades de red:** de cada `<base>N_capabilities` se quitan `manage_network`, `manage_network_users`, `manage_network_plugins`, `manage_network_themes`, `manage_network_options` (y cualquier otra `manage_network…`), `manage_sites`, `create_sites`, `delete_sites`, `upgrade_network` y `setup_network`: en una red sólo las tiene un superadministrador por serlo, y con `manage_network_users` en su rol del sitio un usuario podría cambiar la contraseña de cualquier otro de la red; el diario (`network_caps`) y el informe dicen a quién y cuáles. Al reemplazar, los administradores del sitio siguen siéndolo (aunque el respaldo les dé otro rol o no los traiga) y los demás miembros que el respaldo no trae dejan de serlo. Una muerte entre un `INSERT` y su anotación no crea a nadie dos veces: el nombre pendiente va antes al diario con una marca aleatoria (`dgbk-…` en `user_activation_key`, que se vacía al anotarlo), y la pasada siguiente (o la vuelta, que borra lo creado) sólo adopta la fila con ese nombre **y** esa marca: otra persona que se registre con el mismo nombre mientras tanto nunca se toma por creada (su cuenta no cambia y la del respaldo entra con otro nombre libre). |
| Autoría | Los ID del respaldo pasan a los de la red en las tablas temporales, antes del cambio: `post_author`, comentarios, enlaces, `_edit_last` y `_customer_user`, y las tablas de WooCommerce con un ID de usuario (filtro `digitalisimo_backups_site_import_user_columns`); `_edit_lock` se retira. Un ID que el respaldo no tiene (usuario borrado en el origen) pasa a 0: en la red sería el de otra persona. También la copia de un sitio (`network-site`) restaurada desde la lista o subida desde otra red: sólo la vuelta a la copia previa (`rollback`) la deja tal cual, porque sus ID ya son los de esta red; con cualquier otra, sus entradas, comentarios y pedidos serían de otras personas. Repetible tras una muerte: los valores nuevos se escriben desplazados (o marcados) y se quitan al final. UpdraftPlus Premium, en cambio, pasa todo el contenido a un solo autor. |
| Opciones del sitio | Los roles del sitio (`<base>N_user_roles`) pierden las capacidades de red (las mismas que en los usuarios; el informe nombra los roles y lo quitado); `upload_path`, `upload_url_path` y `fileupload_url` son las del sitio de la red; las `digitalisimo_backups_*` del respaldo y sus eventos de WP-Cron se quitan (la configuración de Backups es la de la red, como H23; el informe lo dice); el tema activo del respaldo (y su padre) queda habilitado sólo para ese sitio (`allowedthemes` del sitio, excepción declarada) si la red no lo habilita ya. |
| Archivos | Los medios del paquete van a la carpeta del sitio (`uploads/sites/N`); cada plugin y cada tema del respaldo que falta en la red se instala (el plugin queda activo sólo en ese sitio: viene en su `active_plugins`); los que ya están no se reemplazan, porque los comparten todos los sitios, y se avisa si su versión es otra. El núcleo de WordPress nunca se toca (como UpdraftPlus); los mu-plugins, los drop-ins, los idiomas, el resto de wp-content y los archivos de la raíz del respaldo no se mezclan en la red: el informe los nombra (los mu-plugins se cargarían en todos los sitios). El recorrido y la retirada de lo que el respaldo no trae se limitan a los medios de ese sitio. |
| Copia previa | Al reemplazar, sólo la de ese sitio: `site-copy-<sitio>-<fecha>.zip` (alcance `network-site`, bloqueada en el historial): sus tablas, de la red los usuarios con metas del sitio y sólo esas metas, y sus medios, con el manifiesto v3 y el SHA-256 de cada entrada, verificada antes de seguir. Se hace en un paso, como la extracción de un sitio (uno enorme, por WP-CLI). Un sitio nuevo no existía: no hay nada que copiar. Restaurada después desde la lista (no como vuelta), la copia funde a sus usuarios como cualquier importación pero **nunca recrea** a quien ya no está en la red (borrado, o que cambió de correo después): volvería con su contraseña de entonces; el informe dice quiénes no se recrearon y su contenido en el sitio queda sin autor. |
| Si falla | Antes del cambio nada de la red cambió (salvo el sitio nuevo vacío, que se borra). Desde la fusión de los usuarios, un reemplazo vuelve a su copia previa con el mismo motor (la copia vuelve exacta: las metas del sitio de cada usuario como estaban, sin crear ni conservar a nadie) y se quitan los usuarios que creó la importación y los plugins y temas que instaló: los usuarios de la red quedan exactamente como estaban. Un sitio nuevo se borra (`wp_delete_site()`, sus tablas, su carpeta de medios y las metas de su prefijo) con los usuarios que creó y lo que instaló. |
| Mantenimiento | Sólo el sitio que cambia: el `.maintenance` de la restauración lleva el dominio y la ruta del sitio y la puerta sólo actúa en las peticiones a ese sitio. El resto de la red, su administración, WP-Cron (que no se limita a la importación) y WP-CLI siguen igual: sus tablas y sus archivos no cambian. |
| Avance | El panel de avance de siempre, con «Copia previa del sitio» e «Importación en la red» (la fusión de usuarios y el cambio de las tablas del sitio). |

**Conservar mi acceso.** Quien importa es superadministrador de la red y su cuenta no cambia (la tabla de usuarios de la
red nunca se reemplaza): sigue entrando. La pieza común de la rama `backups/keep-site-admins`
(`Digitalisimo_Backups_Restore_Access`) no interviene: la importación cumple su regla (ninguna cuenta de la red pierde
su contraseña, su correo ni su rol; los administradores del sitio que se reemplaza siguen siéndolo) sin tocar ese archivo.
Los superadministradores y los administradores del sitio que se reemplaza se conservan **siempre**, y `keep_access` y
`keep_admins` no se aplican: lo dicen la confirmación de la pantalla, verify (`import.text`) y la respuesta final de la
pantalla, REST y WP-CLI (`import.access`: `super_admins_kept`, `site_admins_kept`, `keep_access`/`keep_admins` =
`not_applied` y lo que se pidió en `requested`; con `keep_admins=false` o `keep_access=false`, el texto dice que no
cambió nada y dónde quitar a quien no deba seguir entrando).

**Comparación con UpdraftPlus 1.26.14.** Su versión gratuita lo rechaza («To import an ordinary WordPress site into a
multisite installation requires UpdraftPlus Premium»); con Premium sólo importa como sitio nuevo, desactiva la
restauración atómica (escribe las tablas del sitio sin temporales ni copia previa), **descarta `users` y `usermeta`** del
respaldo (la autoría queda en ID que en la red son de otras personas, o se pasa todo a un solo autor), omite el núcleo,
borra sus opciones `updraft_%` y sus eventos, y la URL de los medios la reescribe como par propio. Aquí: sitio nuevo o
reemplazo, usuarios fundidos con su contraseña y su rol, autoría reasignada, cambio atómico con copia previa del sitio y
vuelta automática, plugins de la red nunca reemplazados, mantenimiento sólo del sitio, y todo lo de la restauración por
pasos (subidos, cifrado DGBK, incrementales, por partes, REST, WP-CLI y migración con clave).

**Por partes.** En una importación sólo se eligen la base de datos, los plugins, los temas y los medios (un sitio nuevo,
con su base de datos). Sin la base de datos no hay fusión de usuarios.

**Migración con clave.** De un individual a una red ya no se rechaza: «Migrar desde otro sitio» de la red (y
`POST /migration/pull`, `wp digitalisimo-backups migrate`) elige sitio nuevo o reemplazo (en la pantalla, dentro del
formulario de «Migrar a este sitio»); el paquete se importa con este motor. Su restauración va aparte (`aside`), como la
de una migración normal: el panel de avance sigue la migración, no una restauración suelta; lleva lo que la migración
pidió de `keep_access`/`keep_admins` para decirlo en su informe. «Deshacer la migración» no se ofrece para una
importación: un sitio nuevo se borra desde Sitios de la red y un
reemplazo vuelve con su copia previa del sitio desde la lista.

**Pruebas.** `tests/backups-site-import.php` (SQLite de verdad): alcance y fila subida, destino, plan de E1 (subdirectorios,
subdominios, sitio extraído, serializado y JSON, orden de los medios), reglas de los archivos, fusión de usuarios
(reemplazo, sitio nuevo, muerte a mitad, vuelta exacta), autoría, opciones del sitio, mantenimiento de un sitio, REST y
WP-CLI, la copia del sitio y la falla inyectada justo después de fundir los usuarios. `tests/backups-site-import-review.php`
(los hallazgos de la revisión de 1.0.79, con los casos que los reproducían): claves de otros sitios de la red en el plan
y en la fusión, capacidades de red en los roles y en los usuarios (también por el paso del cambio del motor), la copia de
un sitio restaurada desde la lista (no recrea, reasigna la autoría; la vuelta no), el «pendiente» de otra persona, la
respuesta sobre el acceso, «Migrar» de la red y la migración con clave que importa. Ensayo en Playground con Chrome:
`tests/playground/backups-site-import.sh`.

**Límites.** La copia previa del sitio, como la extracción, se hace en un paso. La dirección sugerida sale del dominio o
la ruta del respaldo, no de su nombre (el manifiesto no lo lleva). Un plugin que guarda la relación con un usuario en
otra columna o meta de las listadas conserva el ID del origen (se amplía con el filtro). Una red con
`ms_files_rewriting` (medios en `blogs.dir`) se comprobó sólo por unidad. Una meta global de un plugin que empiece por
el prefijo de la red (`wp_2fa_…`) no viaja si el origen tenía otro prefijo (se descarta con las de otros sitios) y, con
el mismo prefijo, queda del sitio (como antes). Quien en la red cambió de correo después de la copia de un sitio no
coincide con su cuenta de la copia: no se recrea y su contenido de la copia queda sin autor (como en la vuelta). «Un
sitio de una red → otra red» será la
conversión de la rama `backups/network-to-single` (el sitio N de un respaldo de red como paquete de un sitio) más esta
importación, que recibe ese paquete con el mismo formato que «sitio extraído».

## Importar respaldos de Backuply

Desde 1.0.68 (I9 del inventario de brechas). Un sitio que viene de Backuply conserva sus respaldos: Backups los
convierte en ZIP propios y los restaura con su motor, sin mantener Backuply instalado.

### Formato de Backuply

Leído en el código de Backuply 1.6.0 gratuito de wordpress.org (`backup_ins.php`, `backuplytar.php`, `functions.php`) y
comprobado con respaldos reales que hizo ese código en Playground (`tests/playground/backups-backuply.sh`):

- **Dónde.** `wp-content/backuply/backups-<aleatorio>/<nombre>.tar.gz`, con `<nombre>` = `wp_<SERVER_NAME>_<fecha>`
  (`sp_` en SitePad). Junto a cada uno, en `wp-content/backuply/backups_info-<aleatorio>/<nombre>.php`, su archivo de
  información; en un destino remoto va al lado del `.tar.gz` como `<nombre>.info` o `.php`. Mientras se escribe, el
  respaldo es `.<nombre>.tar.gz` (oculto) y sólo se renombra al terminar.
- **Contenedor.** gzip con **varios miembros** (cada tramo de 25 s de Backuply reabre el archivo para añadir) sobre un
  tar GNU (`ustar` + espacio, versión espacio): nombres de más de 99 bytes con una cabecera `././@LongLink` de tipo `L`,
  carpetas de tipo `5`, enlaces simbólicos de tipo `2` **sin destino** (el destino va en `softperms.txt`), permisos,
  UID y GID en octal, y al final 1024 bytes a cero. Rutas relativas a `ABSPATH`; excluye su propia carpeta
  (`wp-content/backuply/`), `ai1wm-backups/` y `updraft/`, y lo que el administrador excluyó.
- **Raíz del tar.** Primero `softsql.sql` (si se respaldó la base de datos); después el sitio; al final `softperms.txt`
  (permisos de cada entrada y `linkto=` de los enlaces), `softver.txt` (la versión de Backuply) y `<nombre>.php`:
  `<?php exit();?>` y un JSON con `name`, `backup_dir`, `backup_db`, `email`, `date_time`, `btime`, `auto_backup`,
  `ext`, `size`, `backup_site_url`, `backup_site_path` y, si va a un destino, `backup_location`.
- **Parciales.** Un respaldo puede ser sólo de archivos (`backup_db` vacío, sin `softsql.sql`) o sólo de la base de
  datos (sin los archivos de WordPress). No llevan sumas ni firma.
- **SQL.** El volcado de `backuply_mysql_fn()`, estilo phpMyAdmin: cabecera de comentarios «Softaculous SQL Dump»,
  `SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO"`, `SET time_zone`, `/*!40101 SET … */`; por tabla, `DROP TABLE IF EXISTS`, el
  `CREATE TABLE` de `SHOW CREATE TABLE` con su `AUTO_INCREMENT=N` y **sin las claves foráneas** (van al final como
  `ALTER TABLE … ADD CONSTRAINT`), e `INSERT INTO `t` VALUES` de varias filas **sin lista de columnas**, partido cuando
  los valores pasan de 50 000 caracteres o cuando un tramo de Backuply se queda sin tiempo; cadenas con `''` para la
  comilla y `\\`, `\0`, `\n`, `\r`, `\Z`; números sin comillas; `NULL`. Copia todas las tablas de la base de datos
  (también las de otros prefijos), las vistas, y entre `DELIMITER` los disparadores, eventos, funciones y
  procedimientos. Se conecta con mysqli usando las credenciales de `wp-config.php`.

### Cómo se importa

- **De dónde.** La carpeta de Backuply de este sitio (`source: backuply`, con `backups-*` comprobada dentro de
  `wp-content/backuply` y sin enlaces) o `backuply/` del almacén privado (`store`): ahí deja «Subir un respaldo» un
  `.tar.gz` (sólo se comprueba que sea gzip; la importación lo valida entero) y ahí lo trae `backuply fetch` de un
  destino (el contrato `list()` y `get()`, en streaming; tamaño comprobado; las descargas cortadas se limpian a las 6
  horas). Se pide por nombre, nunca por ruta, y el nombre **no pasa por `sanitize_file_name()`**: Backuply nombra sus
  respaldos con el servidor (`wp_midominio.com.mx_<fecha>.tar.gz`) y esa función añade «_» a cada «extensión»
  intermedia que no conoce (`.com_.mx`; en una red sin `tar` en `upload_filetypes`, también `.tar_.gz`). Una lista
  blanca propia (letras, números, `.`, `_`, `-`, sin rutas) lo valida en «Importar», en la subida, en REST y en WP-CLI;
  el ZIP convertido lleva el nombre sin puntos (`digitalisimo-backuply-wp_midominio-com-mx_<fecha>.zip`). Los `.tar.gz`
  de `backuply/` del almacén se borran desde la tarjeta («Eliminar»), `DELETE /backuply/<nombre>` y
  `wp digitalisimo-backups backuply delete`; los de la carpeta de Backuply son de Backuply y no se tocan.
- **Detección.** La pantalla muestra la tarjeta «Respaldos de Backuply» si el plugin está instalado (o activo) o existe
  su carpeta, con cada respaldo, si su archivo de información dice que es completo y un botón «Importar» (capability y
  nonce propios). Lo mismo en `GET /backuply` y `wp digitalisimo-backups backuply list`. Su avance y su resultado se
  siguen en el panel de avance de la pantalla, en la misma sección (ver «Pantalla» → «Subir e importar con el mismo
  panel»); tras subir un `.tar.gz` de Backuply, el panel ofrece «Importarlo ahora».
- **Trabajo.** Un tipo propio del motor de trabajos (`kind: import`), con la misma cola, arrendamiento, latido,
  reanudación y cancelación; no corre durante una restauración, nunca dos veces el mismo archivo y no avisa por correo.
  Todo vive en el área del trabajo y nada toca el sitio:
  1. `unpack`: descomprime una sola vez a `source.tar`, por tramos, con `inflate_add()` sobre trozos de 4 KB (salida
     acotada aunque los datos se compriman mucho). Backuply escribe un miembro gzip por cada tramo suyo (y en un destino,
     cada 2 MB): el punto de control guarda dónde empieza el miembro en curso y lo escrito, y el tramo siguiente (o tras
     una muerte) sólo vuelve a descomprimir, sin escribirlo, lo ya hecho de ese miembro; el plazo del tramo cuenta
     después. Lo que sigue al último miembro y no es gzip se ignora, como hace zlib. **Bombas de descompresión:** el
     espacio libre se mira por bytes escritos (cada 16 MB del tar y al cerrar cada tramo, con el margen de 64 MB del
     almacén), no por trozos de entrada (4 KB de ceros comprimidos dan 4 MB), y el tar no puede pasar de 50 veces el
     tamaño del `.tar.gz` (un sitio real se comprime de 1 a 10 veces; al menos 64 MB; filtro
     `digitalisimo_backups_import_max_ratio`) ni de 64 GB (`digitalisimo_backups_import_max_size`). Al pasarse, la
     importación falla con el motivo y su área de trabajo (lo descomprimido) se borra.
  2. `scan`: cada cabecera (suma de comprobación, tipo, tamaño, nombre largo GNU o PAX, rutas) sin leer los datos; un
     índice de los archivos que irán al ZIP. Rechaza enlaces duros, dispositivos y tuberías, rutas no permitidas, más
     de `DIGITALISIMO_BACKUPS_MAX_ENTRIES` entradas, nombres que no son UTF-8, un tar truncado o sin su marca de fin, y
     un respaldo sin `softsql.sql` («sólo archivos») o sin los archivos de WordPress («sólo base de datos»). Lee el tar
     como `tar` y Python: se detiene en la marca de fin (lo que sigue no se importa), aplica el `size` de una cabecera
     PAX, da al `path` de PAX preferencia sobre el nombre largo GNU (`L`), vaya antes o después, rechaza una cabecera PAX
     global (`g`) con `path` o `size` (tar y Python las aplican distinto; Backuply no las escribe), un archivo con datos
     cuyo nombre acaba en «/» (uno vacío es una carpeta al estilo v7), más de 8 cabeceras extendidas seguidas y un tamaño
     mayor que el tope (también en base-256). Salta la
     carpeta `backuply/` de la carpeta de contenido, se llame `wp-content` o no (`app/backuply/`), `.maintenance` y los
     enlaces simbólicos (avisados). Lee, sin ejecutarlos, el JSON de información (`json_decode()` con profundidad
     acotada), `$table_prefix` y las constantes de la red de los primeros 64 KB de `wp-config.php` (`token_get_all()`
     sin comentarios) y `$wp_version`. `wp-config.php` no es obligatorio: WordPress admite tenerlo encima de ABSPATH y
     Backuply sólo respalda ABSPATH; sin él, el prefijo sale de la tabla `*options` más corta, el ZIP lleva un
     `wp-config.php` de marcador (la restauración nunca lo escribe) y se avisa.
  3. `database`: un analizador propio del dialecto de Backuply (comillas con barra y duplicadas, comentarios `--`, `#` y
     `/* */`, ejecutables `/*!` y `DELIMITER`) lo reescribe al formato del exportador: `DROP TABLE IF EXISTS`, el
     `CREATE TABLE` sin su contador `AUTO_INCREMENT` y un `INSERT` por fila con sus columnas y cada valor como cadena
     de `sql_value()`. Cada DROP y CREATE pasa por el guardián SQL (dialecto del exportador, sin confianza: ni motores
     remotos, ni `DATA DIRECTORY`, ni `CONNECTION`…). Se rechaza cualquier otra sentencia (GRANT, LOAD DATA, un
     ejecutable que no es SET), otra base de datos, un INSERT en una tabla que el volcado no creó o con funciones, una
     fila con otro número de valores y una cadena sin cerrar. No se importan vistas, disparadores, eventos, rutinas ni
     claves foráneas (se cuentan y se avisan) ni las filas `digitalisimo_backups_vault_*` del origen. **Memoria:** la
     sentencia se lee entera en el búfer (lo único que ocupa su tamaño) y un INSERT se traduce en una pasada sobre él,
     sin copiarlo ni decodificar sus valores (los comentarios de antes, como «-- Dumping data for table …» delante del
     primer INSERT de cada tabla, tampoco hacen que se copie): cada cadena pasa del escape de Backuply al de `sql_value()` por trozos de
     256 KB que van directos a la salida. La sentencia más grande que se acepta es dos quintos de la memoria libre menos
     3 MB (como mucho 64 MB), comprobado antes de cada lectura: con 64 MB y 48 MB ocupados, unos 5 MB; una mayor se
     rechaza diciendo que se importe con WP-CLI o el cron del sistema, nunca con un error fatal. Punto de control en cada
     frontera de sentencia.
  4. `files`: el ZIP con el escritor de sólo añadir de T2: `database.sql` y cada archivo como `wordpress/<ruta>`; una
     entrada grande queda a medias entre tramos como en `pack`.
  5. `finish`: manifiesto v3 por partes (prefijo de `wp-config.php` o, si falta, el de la tabla `options`; tablas en el
     orden del volcado; `home_url` y el bloque `origin` con `backup_site_url` y `backup_site_path`; red si
     `wp-config.php` la declara o el volcado trae `blogs` y `site`; `imported_from` con el nombre, la versión de Backuply y
     `trust: untrusted`; los avisos en `notices`), **sin firma** (comentario del ZIP vacío), comprobado con el inspector de
     entradas y el esquema estricto, y publicado en el almacén con `rename()` como `digitalisimo-backuply-<nombre>.zip`.
     El nombre elegido se anota en el área de trabajo antes del `rename()`: si el proceso muere justo después, el
     intento siguiente encuentra ese ZIP (con su tamaño) y da la importación por terminada, sin huérfanos.
- **Guardián SQL.** Desde 1.0.67 (publicado aparte, a partir de esta rama) rechaza en un `CREATE TABLE` sin firma las
  formas de MySQL 8.0.19+ que llenan la tabla como `CREATE … SELECT` (`… TABLE otra`, `… VALUES ROW(…)`, también tras
  `IGNORE`/`REPLACE`) y una clave foránea a otra base de datos (`REFERENCES otra.tabla`, con o sin comillas); `VALUES
  LESS THAN` y `VALUES IN` de las particiones y `DEFAULT nextval(\`base\`.\`secuencia\`)` de MariaDB siguen valiendo.
  Vale para la importación y para la **restauración de cualquier archivo sin firma**; los respaldos firmados no pasan
  por esa comprobación.
- **Restaurar.** El ZIP es un archivo «sin registro» más: `verify` lo comprueba entero, la restauración por pasos lo
  importa a tablas temporales y la reubicación de E1 cambia dominio, rutas del servidor (las de `backup_site_path`) y
  prefijo, con `RESTAURAR SIN FIRMA`. Backups nunca escribe `wp-config.php`.

Ensayo en WordPress Playground (`tests/playground/backups-backuply.sh`): WordPress 7.1.4, PHP 8.5 y SQLite, Backuply
1.6.0 tal como lo publica wordpress.org (SHA-256 `1bcd6e28…6794`). Playground no tiene MySQL: en la copia de Backuply
sólo cambia la elección de su controlador de base de datos, y un mu-plugin del ensayo le da `mysql_*` sobre el SQLite de
Playground; el volcado, el tar, el gzip y el archivo de información los escribe su código. En un sitio individual y en una
red por subdirectorios con el subsitio «uno», Backuply hizo un respaldo completo (36 MB, 4 410 entradas, 2 miembros gzip,
nombres largos con `././@LongLink`, `wp_options` en dos INSERT) en 33–44 s; Backups lo detectó (`GET /backuply`), lo
importó por REST en 13–22 s y `verify` lo comprobó entero como «sin firma»; en `destino.test` (prefijo `dst_`, junto al
WordPress de Playground con `wp_`) `RESTAURAR` se rechazó y `RESTAURAR SIN FIRMA` lo restauró por pasos en 28–29 s:
entradas, imágenes y subsitio cargan en el dominio nuevo, la comprobación final cuenta 0 URL y 0 rutas del origen,
ninguna tabla menciona `origen.test` salvo `guid` (y el nombre del archivo importado, `wp_origen.test_…`, en el registro
de la restauración) y se inicia sesión con el escritorio (de la red) y sus permisos: 38 comprobaciones, 437 s.

**Límites declarados.** No se restauran vistas, disparadores, eventos, rutinas ni claves foráneas, ni los enlaces
simbólicos (Backuply los recrea desde `softperms.txt`; Backups no sigue ni crea enlaces), ni los permisos de
`softperms.txt`. Los valores `BIT` (Backuply los escribe como dígitos sin comillas) se importan como texto. Disco: hacen
falta el `.tar.gz`, el tar descomprimido y el ZIP a la vez (más el área de la restauración). Reanudar la descompresión
vuelve a descomprimir lo ya hecho del miembro gzip en curso: con los respaldos de Backuply (un miembro por tramo suyo,
y cada 2 MB en un destino) el coste por tramo queda acotado (5 miembros de 512 MB: 2 peticiones, 19 s; uno de 2,5 GB:
2 peticiones, 29 s). Un `.tar.gz` de **un solo miembro** de varios GB hecho con otra herramienta (o con un Backuply de
tramos largos) vuelve a descomprimir en cada tramo todo lo anterior de ese miembro: medido con 5,6 GB de texto, pasados
unos 3,9 GB cada petición avanza unos 7 MB en unos 26 s y alguna pasa de 30 s, así que por la web no termina; con
WP-CLI o el cron del sistema por PHP CLI, sí (no tienen plazo). Guardar el estado de zlib entre peticiones (como
`zran.c`) no es posible con las funciones de PHP. Diferencias con `tar` y Python que quedan: ninguna conocida en lo que
se importa (marca de fin, `size` y `path` de PAX, cabeceras globales y archivos v7 se tratan como arriba). Una fila de más de dos quintos de la
memoria libre se importa sólo con WP-CLI o el cron del sistema. `backuply fetch` es una sola petición (los respaldos grandes, con WP-CLI o la
sincronización de destinos). Los ajustes de Backuply (`backuply_remote_backup_locs` con credenciales en claro) viajan
como el resto de la base de datos: el ZIP convertido está en el almacén privado, como el `.tar.gz` original.

## Importar de UpdraftPlus

Desde 1.0.80 (brecha #7 del estudio de UpdraftPlus 1.26.14 del 2026-11-16).
Pedido del propietario: «creas el respaldo, te vas a una instalación diferente de WP, lo importas y te deja el sitio tal
cual […] que no rompa nada». Antes, un conjunto de UpdraftPlus se restauraba en una sola petición, con el SQL directo
sobre las tablas vivas: sin copia previa ni vuelta atrás, sin reubicar (el guardián exigía el prefijo de aquí y no leía
`# Backup of`), sin conservar el acceso, la configuración ni los administradores, y extrayendo encima. Con un conjunto de
otro dominio el sitio quedaba apuntando al origen y quien restauraba, fuera. Ahora el conjunto se **importa**, como uno
de Backuply, a un ZIP de Backups que entra en la lista como «Importado» y se restaura desde ahí con todo lo de la
restauración por pasos: verificación, copia previa y vuelta atrás, reubicación de E1, H23, conservar el acceso y los
administradores (1.0.76 y 1.0.79), por partes, red ↔ individual (1.0.79) y el panel de avance. La ruta de una sola
petición ya no existe: pedirla (el formulario de antes) se rechaza diciendo cómo importarlo.

### Formato de UpdraftPlus

Leído en su código 1.26.14 (GPL; `backup.php`, `class-updraftplus.php`, `restorer.php`,
`includes/class-updraftplus-encryption.php`) y comprobado con respaldos reales que hizo ese código en Playground
(`tests/playground/backups-updraft.sh`):

- **Nombres.** `backup_<AAAA-MM-DD-HHMM>_<sitio>_<nonce de 12 hexadecimales>-<entidad><n>.<ext>`: `db.gz` (o
  `db.gz.crypt`), `plugins.zip`, `themes.zip`, `uploads.zip`, `mu-plugins.zip` y `others.zip`. Una entidad se parte a los
  400 MB: `-uploads.zip`, `-uploads2.zip`, `-uploads3.zip`… Premium añade `wpcore`, `more` y bases externas
  (`-db1.gz`…).
- **ZIP.** `plugins/…`, `themes/…`, `mu-plugins/…` y `uploads/…` (la carpeta del origen con su nombre: su restauración la
  busca con `get_first_directory()`); `others` lleva el resto de wp-content sin carpeta delante (`languages/…`, los
  drop-ins) y, en versiones anteriores a su entidad propia, `mu-plugins/…`. Su restauración nunca saca de `others`
  plugins, temas, medios ni `upgrade`.
- **Base de datos.** gzip de **varios miembros** (la cabecera y cada tabla se escriben en archivos aparte y se
  concatenan). Empieza por comentarios `#` (`backup_db_header()`): «Created by UpdraftPlus version», «WordPress Version:
  …, running on PHP … MySQL …», «Backup of» (siteurl), «Home URL», «Content URL», «Uploads URL», «Table prefix», «ABSPATH»
  y «Site info: multisite=…», con, en una red, `multisite_data` (dominio, ruta, siteurl y home de cada sitio) y el sitio
  principal; después `/*!40101 SET … */`. Por tabla, `# Table:`, `DROP TABLE IF EXISTS`, el `CREATE TABLE` de `SHOW
  CREATE TABLE` seguido de « ;» (con sus claves foráneas dentro) e INSERT de varias filas separadas por «,\n »: enteros
  sin comillas (vacío o NULL, el valor por defecto de la columna), binarios `0x…`, BIT `b'…'`, cadenas con `\\`, `\'`,
  `\0`, `\n`, `\r` y `\Z`. Las tablas de más de 8 000 filas pueden venir de mysqldump (`LOCK TABLES`, `/*!40000 ALTER
  TABLE … DISABLE KEYS */`, `_binary '…'`). Vistas con `DROP VIEW IF EXISTS` y su `CREATE … VIEW`; disparadores y rutinas
  al final, entre `DELIMITER ;;`.
- **Cifrado.** Sólo la base de datos (`.gz.crypt`, una función de Premium que la versión gratuita sabe descifrar):
  Rijndael de bloque de 128 bits en CBC con vector cero; la clave es la frase completada con ceros hasta 16, 20, 24, 28
  o 32 bytes (o cortada a 32), así que según su longitud es AES o Rijndael de 160 o 224 bits; trozos de 2 MiB en un flujo
  continuo, relleno sólo en el último si no es múltiplo de 16. **Sin la frase no se puede descifrar**: se pide al
  importar.

### Cómo se importa

- **De dónde.** La carpeta de UpdraftPlus de este sitio (`source: updraft`: su opción `updraft_dir`, por defecto
  `wp-content/updraft`, sólo si queda dentro de wp-content y no es un enlace) o `updraft/` del almacén privado
  (`store`): ahí deja «Subir un respaldo» cada pieza (con su nombre exacto, sin `sanitize_file_name()`, que en una red sin
  `gz` en `upload_filetypes` lo cambiaría; sólo se comprueba que sea un ZIP o un gzip) y ahí las trae `updraft fetch` de un
  destino (las piezas con el nombre del conjunto, en streaming, con su tamaño). Las piezas se agrupan por conjunto. La
  lista (`GET /updraft`, `wp digitalisimo-backups updraft list` y la tarjeta «UpdraftPlus» de Herramientas → «Importar
  de Backuply o UpdraftPlus») dice de cada uno sus piezas, si trae la base de datos y si está cifrada, si se puede
  importar y por qué no (sin base de datos, una pieza ZIP cifrada, dos piezas para la misma parte, o UpdraftPlus todavía
  escribiéndolo: una pieza de su carpeta cambió hace menos de un minuto) y si ya se importó. Las piezas del almacén se
  borran desde la tarjeta, `DELETE /updraft/<conjunto>` y `updraft delete`; las de la carpeta de UpdraftPlus son suyas.
- **La frase.** Con la base cifrada, «Importar» pide la frase de cifrado de UpdraftPlus del origen (pantalla, `secret` en
  el cuerpo de `POST /updraft/import`, `--secret-file` o `--secret-stdin`). Se descifra en esa misma petición a una copia
  oculta del almacén (`updraft/.decrypted-<aleatorio>.gz`) y se comprueba que lo descifrado empiece como un gzip; con otra
  frase, 400 sin dejar nada. La frase nunca se guarda ni va al trabajo; la copia se borra al terminar (bien, mal o
  cancelada) y las que quedaran de un proceso muerto, a las 6 horas. **Tope de tiempo** (revisión bk-180, H6): como la
  frase no puede ir al trabajo, el descifrado no va por tramos; en una petición web tiene un tope de 40 s (por debajo de
  los 60 s de nginx y de los 100 s de Cloudflare; menos si PHP conserva un `max_execution_time` que no se pudo quitar;
  filtro `digitalisimo_backups_updraft_decrypt_seconds`) y se mide desde el primer trozo de 2 MiB: si lo que falta no
  cabe, se para enseguida (en la PC, a los 0,3–0,4 s), borra lo descifrado y responde 422 (`updraft_slow`) pidiendo
  WP-CLI (`wp digitalisimo-backups updraft import <conjunto> --secret-file=<archivo>`), que no tiene tope. Antes, un
  descifrado largo terminaba en un 504 del proxy y, si PHP-FPM mataba el proceso, con la copia a medias durante 6 horas.
  Medido en la PC (escritorio, WSL), en MB/s con PHP 7.4 / 8.2 / 8.5: claves de 128, 192 y 256 bits (frases de hasta 16,
  de 21 a 24 y de 29 o más caracteres; phpseclib usa OpenSSL) 290–420 (192 bits en 7.4: 77); de 160 bits (17 a 20
  caracteres) 2,7 / 5,9 / 2,8 y de 224 bits (25 a 28) 4,3 / 5,0 / 4,9, el Rijndael de PHP. Así, en 40 s caben unos
  110–240 MB cifrados de 160 o 224 bits (la base comprimida: un sitio muy grande) y varios GB con AES.
- **Trabajo.** El mismo trabajo `import` que Backuply (`format: updraft`), con su cola, arrendamiento, latido,
  reanudación, cancelación y panel de avance; su clase (`includes/import/class-updraft-import.php`) sólo se carga al
  usarse. Cada pieza se comprueba en cada fase con su tamaño y su fecha: si cambia, falla. Nada toca el sitio:
  1. `unpack`: la base de datos (o su copia descifrada) se descomprime a `source.sql` por tramos, miembro a miembro, con
     los mismos topes contra bombas de descompresión que Backuply; lo que sigue al último miembro (el relleno del
     cifrado) se ignora.
  2. `scan`: la cabecera del SQL (sin ella, «no es la base de datos de un respaldo de UpdraftPlus»; una base externa de
     Premium se rechaza); cada ZIP con el inspector de archivos no confiables y, por tramos, sus entradas al índice con
     su ruta **en esta instalación** (plugins, temas, mu-plugins y medios en sus carpetas de aquí; `others`, en
     wp-content). No se importan: `wp-config.php` (a ninguna profundidad), lo que su restauración tampoco saca de
     `others`, lo que Backups no respalda (las carpetas de otros plugins de respaldo, la caché de páginas, los
     registros: B8) ni una pieza ZIP con más de una carpeta de primer nivel (se rechaza). **Topes de expansión**
     (revisión bk-180, H7): las entradas se copian por su tamaño declarado y antes sólo se comparaban con el espacio
     libre, que no existe si el hosting desactiva `disk_free_space()` (un `uploads.zip` de 1 MB que declarara 1 GB
     escribía 1 GB). Ahora, con o sin espacio conocido, lo que declara cada pieza no pasa del tope de la base de datos (50
     veces su tamaño, al menos 64 MB; filtro `digitalisimo_backups_import_max_ratio`) y lo de todas juntas, de 64 GB
     (filtro `digitalisimo_backups_import_max_size`): se rechaza aquí, antes de escribir nada. Después, **lo que el conjunto no
     trae y la restauración dejaría como en el respaldo**: el núcleo de WordPress de este sitio (wp-admin, wp-includes y
     los archivos PHP de la raíz salvo wp-config.php; UpdraftPlus sin Premium no respalda el núcleo) y, si al conjunto
     le falta una parte gestionada (plugins, temas, medios o mu-plugins), la de este sitio. Así la restauración, que deja
     cada parte como en el respaldo, las deja como están, igual que UpdraftPlus deja lo que su respaldo no trae.
  3. `database`: el traductor del SQL de Backuply (mismo dialecto: comentarios `#`, ejecutables `/*!`, `DELIMITER`,
     INSERT de varias filas) al formato del exportador, con el guardián en cada CREATE. Entiende además los literales
     binarios `0x…` y `X'…'`, los BIT `b'…'` (pasan a sus bytes, como los escribe el exportador), el introductor
     `_binary` y `/*!40000 ALTER TABLE … DISABLE KEYS */` de mysqldump. No importa vistas, disparadores ni rutinas (se
     avisa) ni las filas `digitalisimo_backups_vault_*` del origen. El prefijo es el de la cabecera (o, si su `options`
     no está, el de la tabla `options` más corta).
  4. `files`: el ZIP con el escritor de T2: `database.sql`, un `wp-config.php` de marcador (la restauración nunca lo
     escribe) y cada entrada del índice como `wordpress/<ruta>`, leída del ZIP de la pieza o de este WordPress; una
     entrada grande queda a medias entre tramos y, al retomarla, su flujo se vuelve a leer hasta donde se quedó. **Un
     archivo de este WordPress que cambió** (revisión bk-180, H2) desde `scan` (entre medias pasa `database`, que en un
     sitio grande dura minutos u horas: una actualización automática de WordPress o de un plugin) hace fallar la
     importación: su tamaño y su fecha deben ser los del índice antes de abrirlo, al retomar su entrada a medias y después
     de copiarlo. Antes se leían los bytes del índice y nada más: un archivo que creció entraba truncado (y uno del mismo
     tamaño, mezclado) con su SHA-256 «correcto» en el manifiesto, y la restauración ponía un núcleo cortado (error fatal
     en todo el sitio). El SHA-256 del manifiesto es siempre el de los bytes copiados.
  5. `finish`: manifiesto v3 sin firma: `home_url`, `site_url`, `wordpress_version`, `php_version` y
     `database_version` de la cabecera, el bloque `origin` (ABSPATH y, de las URL de contenido y medios, sus carpetas;
     en una red, su sitio principal, y si es por subdominios), las tablas en el orden del volcado, `multisite`,
     `imported_from` (formato, versión de UpdraftPlus, conjunto, piezas, si estaba cifrado y qué se tomó de este
     WordPress) y los avisos. Se comprueba con el inspector y el esquema estricto, se publica en el almacén como
     `digitalisimo-updraft-<conjunto>.zip` (sin puntos: `sanitize_file_name()` no lo cambia) y **entra en la lista** con
     su fila «Importado» (`origin` = `imported` con su bloque `import`; en una red, con sus sitios para elegir cuál se
     restaura en un individual). Tras una muerte justo después de publicar, el intento siguiente encuentra el ZIP y
     registra la fila sin duplicarla.
- **Backups sigue activo.** Un conjunto de un sitio sin Backups trae un `active_plugins` sin él; tras el cambio de
  tablas, los ticks cargan WordPress mínimo con sólo este plugin y sólo si la base lo tiene activo, así que una
  restauración que necesitaba más de una petición se quedaba en mantenimiento (lo encontró el ensayo con peticiones
  cortas). Antes del cambio, el plugin queda activo en la tabla temporal de opciones (o, si aquí está activado en la red,
  en la de `sitemeta`), como UpdraftPlus, que se deja activo al restaurar. Vale para cualquier paquete que no lo traiga
  activo (también uno de Backuply).
- **La fila «Importado».** Se trata como una subida (`is_uploaded_row()`): fuera de la retención global y de las
  automatizaciones, con su propio tope, de **otra instalación** para H23, y su alcance decide dónde se restaura (una red
  en una red o, por 1.0.79, uno de sus sitios en un individual; un individual en un individual o como sitio de una red).
  «Conservar mi acceso» y «Conservar los administradores» la miran como cualquier otra (`restore_identity_of()`: sin
  identidad firmada, con la misma dirección, prefijo y carpeta de aquí parece de este mismo sitio). No está firmada:
  pide `RESTAURAR SIN FIRMA` (su panel «Restaurar» lo dice; no se restaura con «Restaurar sólo respaldos firmados»). Se
  descarga, se envía, se bloquea y se borra como las demás. Al terminar la importación, el panel de avance lleva a su fila
  («Restaurarlo»).
- **De paso, en la importación de Backuply:** cuando su `database.sql` quedaba a medias entre dos tramos, el marcador de
  `wp-config.php` (de un respaldo sin él) no se escribía y la verificación rechazaba el ZIP; ahora se escribe después,
  con su propio punto de control (las dos importaciones).

Superficies: la tarjeta «UpdraftPlus» (Importar, con la frase si está cifrada, y Eliminar), «Subir un respaldo» (acepta
las piezas y el panel lleva a importar el conjunto), `GET /updraft`, `POST /updraft/import`, `POST /updraft/fetch`,
`DELETE /updraft/<conjunto>` y `wp digitalisimo-backups updraft list|import|fetch|delete`.

**Límites declarados.** Lo de Premium: `wpcore` (se usa el núcleo de este WordPress), `more` y las bases externas no se
importan (se avisa). El núcleo del ZIP es el de este WordPress **al importar**: si WordPress se actualiza entre la
importación y la restauración, restaurarlo vuelve a ese núcleo (impórtalo otra vez); si se actualiza durante la
importación, ésta falla (impórtalo otra vez). Un conjunto al que le falta una parte la toma de este sitio en ese
momento. Vistas, disparadores y rutinas no se importan (como en Backuply). Las piezas ZIP se leen con su tamaño declarado
(con los topes de expansión) sin comprobar su CRC (la restauración comprueba el SHA-256 de lo convertido). Una base
cifrada con una frase de 17 a 20 o de 25 a 28 caracteres que no se descifra en 40 s sólo se importa con WP-CLI. Disco:
hacen falta las piezas, el SQL descomprimido y el ZIP a la vez. Subir un conjunto es subir cada pieza por separado.
`updraft fetch` es una sola petición (los grandes, con WP-CLI). No probado con UpdraftPlus Premium real ni en MySQL real.

## Importar respaldos de cuenta de Webuzo

Pedido del propietario (2026-11-18): «En el servidor tenemos la carpeta webuzo con respaldos completos: extrae de ahí un
respaldo e identifica su WordPress para ver cómo lo hizo; una vez identificado, hay que generar un importador de
respaldos de Webuzo de WordPress para agregarlo al plugin Backups y así poder restaurar respaldos creados desde la cuenta
de Webuzo general.» El panel de Webuzo respalda la cuenta entera (sitios, bases, correo, DNS, certificados); Backups toma
de ese archivo **un** WordPress con su base y lo convierte en uno de sus respaldos, que se restaura como cualquier otro.

### Formato del respaldo de cuenta

Comprobado en respaldos reales del panel (que no entran al repositorio) y en las copias rsync de las mismas cuentas:

- **Nombre.** `<usuario>_backup_full[_auto]_remote_<AAAA-MM-DD_hh-mm-ss>.tar.gz` (motor Backuply del panel, `tech: tar`,
  `backup_method: compressed`), a veces con un `<mismo>.tar.gz.json` al lado (`user`, `backup_contains`,
  `backuply_data.databases`…).
- **Contenedor.** tar GNU («ustar  », nombres largos con `././@LongLink` tipo L, carpetas, algún enlace simbólico) en
  **un solo miembro gzip**, con relleno final de 8 bloques a cero. Dos tramos, cada uno empieza por la carpeta `./` (sin
  marca de fin entre ellos): primero `backuply-data/`, después el home de la cuenta, con rutas relativas `./…`.
- **`backuply-data/`.** `info` (JSON: `user`, `homedir` = `/home/<usuario>`, `domains`), `domains` (JSON dominio →
  `{path, type, force_https}`, rutas absolutas), `mysql/<base>.sql.gz` (un volcado por base; vacía en algunos respaldos)
  y secretos de la cuenta: `ssl/*.pem` con llaves privadas, `shadow`, `grant_priv.json` (usuarios de MySQL con su hash),
  `ftp.json`, `emails`, `etc/<dominio>/…`, `dns_records/`, `ips`, `cronfile`…
- **Volcado.** `mysqldump` de MariaDB 11 con `--databases`: primera línea `/*M!999999\- enable the sandbox mode */`,
  comentarios `--`, ejecutables `/*!40101 SET … */` y `/*M!100616 … */`, `CREATE DATABASE /*!32312 IF NOT EXISTS*/
  \`<base>\` …;` y `USE \`<base>\`;`; por tabla `DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM o MEMORY, con
  `AUTO_INCREMENT=N`), `LOCK TABLES … WRITE`, `/*!40000 ALTER TABLE … DISABLE KEYS */`, `SET AUTOCOMMIT`, `INSERT` de
  varias filas sin columnas, `UNLOCK TABLES` y `COMMIT`; vistas en ejecutables (`/*!50001 CREATE VIEW …*/` temporal y la
  final en varios ejecutables seguidos), disparadores y rutinas entre `DELIMITER ;;`, `/*!50003 DROP PROCEDURE …*/` y
  `/*!50003 ALTER DATABASE …*/`. Una base puede traer tablas de más de un WordPress (otro prefijo) o de otra aplicación.
- **El home.** `public_html/` y los demás dominios en su carpeta (del `domains`), `.acme.sh/`, `ssl/`, `mail/`,
  `.softaculous/` (su `installations.php`), `tmp/`, `error_log`, respaldos viejos anidados (`*_backup_*.tar.gz`) y enlaces
  como `www → public_html`. Una cuenta puede tener **varios WordPress**: en varios dominios, en subcarpetas de
  `public_html` o uno dentro de otro. Cada uno se reconoce por su núcleo (`wp-load.php`, `wp-settings.php`,
  `wp-admin/index.php` y `wp-includes/version.php`) y su `wp-config.php` (`DB_NAME` y `$table_prefix`, que puede no ser
  `wp_`: hay `dig`, `01_`, `pcopO_`…); su base es `backuply-data/mysql/<DB_NAME>.sql.gz`.

### Cómo se importa

- **De dónde.** «Ya está en el servidor»: los `<usuario>_backup_*.tar.gz` del home de la cuenta (la carpeta de arriba de
  ABSPATH o el home del usuario de PHP, sólo si contiene a ABSPATH; sin enlaces y sólo si open_basedir la deja leer;
  filtro `digitalisimo_backups_webuzo_home_directories`, que nunca puede dar una carpeta que no contenga a ABSPATH); el
  almacén privado (`webuzo/`), donde lo deja «Subir un respaldo» (por tramos, como los de Backuply) y `webuzo fetch` de un
  destino (el contrato `list()` y `get()`, con tamaño y forma comprobados). Se pide por nombre (la lista blanca de
  Backuply, sin `sanitize_file_name()`), nunca por ruta. Uno del home que cambió hace menos de un minuto (el panel lo
  está escribiendo) no se importa todavía. Los del almacén se borran desde la tarjeta, `DELETE /webuzo/<nombre>` y `webuzo delete`; los del home son del
  panel y no se tocan.
- **Que no se confundan.** Por sus primeras entradas (sin descomprimirlo: 64 KB comprimidos): la carpeta `.` y después
  `backuply-data` es de Webuzo; `softsql.sql` o los archivos de WordPress en la raíz, del plugin Backuply. Un `.tar.gz`
  subido de Webuzo va a `webuzo/` aunque se suba como si fuera de Backuply, y su panel ofrece «Importarlo ahora». La
  importación de Backuply rechaza uno de Webuzo (y su `scan` lo reconoce si llega por otro camino) y la de Webuzo, uno de
  Backuply, diciendo adónde va cada uno. Uno de Webuzo que se subió antes de existir su importador quedó en `backuply/`:
  se muda solo a `webuzo/` al listar los de Webuzo o al intentar importarlo como de Backuply.
- **Trabajo.** El mismo trabajo `import` (`format: webuzo`), con su cola, arrendamiento, latido, reanudación, cancelación
  y panel de avance; su clase (`includes/import/class-webuzo-import.php`) sólo se carga al usarse. Nada toca el sitio:
  1. `unpack`: el `.tar.gz` **en flujo**, sin descomprimirlo entero al disco. Cada cabecera se comprueba con el lector de
     tar de Backuply (suma, tipo, tamaño también en base-256 y PAX, nombre largo GNU, rutas sin `..`, absolutas, unidades,
     NUL ni barra invertida, cadenas de cabeceras extendidas, la marca de fin) y con lo propio de este formato: empieza
     por `./`, el primer tramo es sólo `backuply-data/`; dispositivos, tuberías y enlaces duros se saltan fuera del
     WordPress elegido y dentro de él se rechazan, como un nombre con caracteres de control o que no es UTF-8 (fuera,
     esa carpeta nunca es un sitio); lo que se extrae, acotado por `DIGITALISIMO_BACKUPS_MAX_ENTRIES`, y el recorrido de
     toda la cuenta (el correo de un buzón grande cuenta) por 20 veces ese tope (filtro
     `digitalisimo_backups_webuzo_max_walk`); y el tope de expansión de Backuply (50 veces el `.tar.gz`, al menos 64 MB,
     nunca más de 64 GB). `info` y `domains` se leen enteros (hasta 1 MB); si no se pueden leer, se avisa (sin ellos no
     se excluyen las carpetas de otros dominios ni se reubican las rutas). Como la base va en el primer tramo y el `wp-config.php`
     que dice cuál es, en el segundo, va en **dos pasadas**: el **análisis** (lee `info`, `domains`, el tamaño de cada
     `.sql.gz` y, de cada WordPress, `wp-config.php` y `version.php` hasta 64 KB, sin ejecutarlos: `token_get_all()` y
     expresiones; nada más del `wp-config.php` se guarda) y la **extracción** del elegido (sus archivos a `files.bin` con
     su índice y su `.sql.gz`). El análisis se guarda en el almacén (`webuzo/.analysis-<huella>.json`, por nombre, tamaño
     y fecha del archivo) para la pantalla y para que importar el elegido sea una sola pasada. Sin WordPress elegido:
     ninguno falla; **uno solo va solo**; con varios el trabajo termina con la lista y la persona elige
     («Importar este WordPress», `--site`, `site`). Un WordPress sin su `wp-config.php`, sin `DB_NAME` o `$table_prefix`
     literales, con `DB_NAME` o `$table_prefix` definidos **más de una vez con valores distintos** (un `wp-config.php`
     condicional: no se adivina cuál usa) o **sin su base en el respaldo** no se ofrece: se dice por qué (no hay «sólo archivos»: Backups sólo
     restaura respaldos completos). No se ofrecen los que están en carpetas ocultas, `tmp`, `mail`, `ssl`,
     `softaculous_backups` ni `backuply-data`.
  2. `scan`: el `.sql.gz` extraído se descomprime a `source.sql`, con el tope de expansión, y se buscan otros WordPress
     de la misma base cuyo prefijo empieza por el del elegido (su tabla `<prefijo>options`: `wp_old_` de uno borrado
     junto a `wp_`; las `<prefijo><n>_` de los sitios de una red son suyas). Al cerrar, el `.sql.gz` se borra (y al cerrar
     `database`, `source.sql`): menos disco a la vez.
  3. `database`: el traductor de Backuply con el dialecto de mysqldump: se descartan la línea sandbox (un comentario),
     `CREATE DATABASE`, `USE` y `ALTER DATABASE` **de esa base** (otra base se rechaza), `LOCK`/`UNLOCK`, `SET`,
     `COMMIT` y `DISABLE KEYS`; las vistas y las rutinas se cuentan y se avisan (no se importan); y sólo pasan las tablas
     del **prefijo del elegido** (las de otro WordPress de la misma base, también si su prefijo empieza por el del elegido,
     como `wp_tienda_` frente a `wp_`, y las de otras aplicaciones se cuentan y se avisan). Cada CREATE pasa por el
     guardián SQL (sin confianza) y cada fila al formato del exportador; las filas `digitalisimo_backups_vault_*` del
     origen no viajan. De `<prefijo>options` se anotan `home` y `siteurl` para el manifiesto.
  4. `files`: el ZIP con el escritor de T2: `database.sql`, un `wp-config.php` de marcador y cada archivo del WordPress
     como `wordpress/<ruta relativa a su carpeta>`. **No van:** su `wp-config.php` ni ningún otro a otra profundidad, los
     otros WordPress anidados y las carpetas de otros dominios de la cuenta que caen dentro, los respaldos anidados
     (`*_backup_*.tar.gz`, `softaculous_backups/`), lo que Backups no respalda (otros plugins de respaldo, la caché, los
     registros: B8) ni los enlaces simbólicos. Fuera de su carpeta nada se extrae: ni `backuply-data`, ni `ssl`, ni
     `.acme.sh`, ni el correo.
  5. `finish`: manifiesto v3 sin firma (`home_url` y `site_url` del volcado o, si faltan, el dominio del panel; el bloque
     `origin` con `homedir/<carpeta>` como ABSPATH; red si `wp-config.php` la declara o el volcado trae `blogs` y
     `site`; `imported_from` con la cuenta, la carpeta, el dominio y la base; los avisos), comprobado con el inspector y el
     esquema estricto, publicado como `digitalisimo-webuzo-<respaldo>-<carpeta>.zip` (sin puntos) y en la lista con su
     fila **«Importado»** («Importado de Webuzo (<respaldo> → <carpeta>)»), como los de UpdraftPlus: fuera de la
     retención, de otra instalación para H23, sin firma (RESTAURAR SIN FIRMA) y con todo lo de la restauración por pasos
     (copia previa, vuelta atrás, reubicación de E1 con dominio, rutas del home y prefijo, conservar el acceso y los
     administradores, por partes, red ↔ individual, panel de avance).

Superficies: la tarjeta «Respaldo de cuenta de Webuzo» de Herramientas → «Importar de Backuply, UpdraftPlus o Webuzo»
(Importar o Analizar de nuevo; con el análisis, cada WordPress con su carpeta, dominio, red, versión, prefijo, base y
tamaño y su «Importar este WordPress»; Eliminar los del almacén), «Subir un respaldo», `GET /webuzo`,
`POST /webuzo/import` (`name`, `source`, `site`), `POST /webuzo/fetch`, `DELETE /webuzo/<nombre>` y
`wp digitalisimo-backups webuzo list|import [--site=]|fetch|delete`.

**Límites declarados.** Del respaldo de la cuenta sólo se importa un WordPress y su base: el correo, los certificados, el
DNS, el FTP, el cron y las demás bases no (se avisa). Vistas, disparadores, eventos y rutinas no se importan (como en
Backuply). Un WordPress con su `wp-config.php` fuera de su carpeta sólo se reconoce si está justo encima (como admite
WordPress) y esa carpeta no es otro WordPress. Un enlace duro dentro de la carpeta elegida hace fallar la importación (no
se sabe qué datos tendría; fuera de ella se ignora) y los enlaces simbólicos no se importan. El tar es de **un solo miembro gzip**: por la web, cada tramo vuelve a descomprimir lo
anterior (zlib no guarda su estado entre peticiones). Ese salto se mide: si pasa de la mitad del tiempo de la petición
(filtro `digitalisimo_backups_webuzo_skip_share`), la importación falla enseguida, sin dejar nada, y manda a WP-CLI.
La tarjeta, la lista y REST (`warning` al encolar) avisan por tamaño desde 2 GB comprimidos (filtro
`digitalisimo_backups_webuzo_web_max`): de 2 a 8 GB son normales en una cuenta. Con WP-CLI o el cron del sistema por
PHP CLI (sin plazo), cada pasada va de una vez, sin tramos y con su latido: el análisis y la extracción (una sola si ya
hay análisis), lineales. Disco: el `.tar.gz`, los
archivos del WordPress elegido, su SQL descomprimido y el ZIP a la vez. Los tamaños por WordPress del análisis son
aproximados (carpetas de hasta tres niveles). Las tablas de otra aplicación cuyo nombre empieza por el prefijo del elegido
(`digest_…` con `dig`) entran si no hay un `<prefijo>options` que las delate. `webuzo fetch` es una sola petición (los grandes, con WP-CLI). Probado con
respaldos sintéticos con la forma exacta del panel y con uno real de una cuenta pequeña en la PC; no en MySQL real.

## Migración entre servidores y dominios

Desde 1.0.66. Sustituye a «respaldar, descargar, subir y restaurar a mano»: un clic en el destino, que **tira**
del origen.

1. **Origen** (el sitio que se lleva): Backups → Migrar → «Generar clave de migración». La página que la muestra no se
   guarda en caché ni pasa por una redirección, y no se vuelve a mostrar.
2. **Destino** (un WordPress recién instalado con Backups, o un sitio existente que se reemplaza): Backups → Migrar →
   pega la clave en «Migrar desde otro sitio» y pulsa «Migrar a este sitio». Antes de encolar nada, el destino se
   presenta al origen y comprueba que la migración es posible (abajo); después el avance está en «Trabajos»
   («Conexión con el origen» → «Paquete en el origen» → «Descarga» → «Comprobación del paquete» → «Restauración» →
   «Cierre»; la restauración, con su propia tarjeta). Con la página abierta el navegador lo hace avanzar; si se cierra, WP-Cron o
   `wp digitalisimo-backups jobs run`. Al restaurar, los usuarios pasan a ser los del origen salvo quien migró, que con
   «Conservar mi acceso» (por defecto) sigue entrando con su cuenta y su sesión (ver «Quien restaura sigue entrando»), y
   los administradores del destino, que con «Conservar los administradores de este sitio» (por defecto) también siguen
   entrando con su cuenta (ver «Los administradores de este sitio siguen entrando»);
   sin ella, la sesión del navegador deja de valer y la pantalla pide iniciar sesión con un usuario del origen.
3. El destino conserva **su** dirección: la restauración reescribe URL, rutas del servidor y prefijo de tablas con el
   motor de «Restaurar en otro dominio» (datos serializados, JSON y URL codificadas), vacía el CSS generado de Elements
   y las cachés, y fija `home`/`siteurl` (en una red, también `site`, `blogs` y `sitemeta`).
4. **La restauración es la de «Restaurar»**, sin camino propio: la fase «Restauración» de la migración encola una
   restauración por pasos del paquete (ver «Restauración por pasos»: verificación, copia previa, tablas temporales y un
   cambio atómico, archivos preparados, mantenimiento, reanudación tras una muerte y vuelta automática a la copia previa
   si falla tras el cambio) y espera su resultado. El sitio queda **idéntico al paquete**: los archivos de las raíces
   gestionadas que el paquete no trae se retiran con el cambio, y las tablas de este WordPress (con su prefijo) que no
   trae se apartan con otro nombre (`<prefijo>dgbkk_<marca>_9…`, fuera de los respaldos) y se conservan hasta «Borrar
   ya» (ver «Tablas apartadas», abajo); todo eso está también en la copia previa. Nunca se tocan las tablas de otra instalación de WordPress que
   comparte la base con un prefijo que empieza igual (`wp_` y `wp_dev_`: la delata su `<prefijo>options` con `siteurl`;
   en una red, `<prefijo><número>_` son subsitios propios), con el mismo criterio que el respaldo y «Restaurar». Los
   drop-ins de `wp-content` (`db.php`, `object-cache.php`…) y `wp-config.php` del destino son de su servidor y se
   quedan. **Nunca con otro trabajo a medias:** si hay un respaldo (o cualquier trabajo) pendiente o en curso, la
   migración espera en «Comprobación del paquete», sin gastar intentos y todavía cancelable, a que termine; su
   restauración, una vez encolada, impide que empiece otro. El navegador que hace avanzar la migración recibe el testigo
   de su restauración (como «Restaurar») y la sigue durante el mantenimiento; WP-Cron también.

**Qué se comprueba antes de tocar el destino.** Individual → individual, red → red del mismo tipo (subdominios o
subdirectorios) y, desde la rama `backups/network-to-single`, red → individual: se migra el sitio de la red que se elige
(`site`; por defecto el principal), convertido como al restaurar el respaldo de una red en un WordPress individual; que la clave no sea de este mismo sitio; que el destino pueda hacer su copia previa (un respaldo
completo); espacio para descargar y descifrar. Después, antes de la copia previa: tamaño y SHA-256 anunciados por el
origen, cabecera DGBK con la clave de esta migración, descifrado autenticado completo, firma del manifiesto, la
inspección de archivos no confiables y el guardián SQL, y el plan de reubicación (con el `wp-config.php` de la red).

**Deshacer.** La copia previa que crea la restauración queda bloqueada y marcada con la migración (`migration` en su
fila del historial: origen, fecha, trabajo y estado: `restoring` al crearla, `migrated` sólo si la restauración terminó
bien, `rolled_back` si falló y volvió sola a la copia previa, `failed` si se rechazó antes de cambiar nada; la asienta
en el historial el final de cualquier restauración o la primera consulta; una marca sin asentar cuyo trabajo ya no
existe nunca se ofrece). «Deshacer la migración» (pantalla, `POST /migration/undo` con `DESHACER`,
`wp digitalisimo-backups migration undo`) sólo se ofrece para una migración aplicada y restaura esa copia con el mismo motor
por pasos —con su propia copia previa del estado migrado— dejando el sitio **idéntico** a ella: también retira lo que
trajo el origen y la copia no tiene, en archivos (núcleo, plugins, temas, mu-plugins, drop-ins de `wp-content` y
medios), y aparta las tablas que trajo, que se borran en cuanto el deshacer termina (ver «Tablas apartadas»). En la
web sigue en segundo plano (202 en REST, «Deshaciendo la
migración» en la pantalla, con el testigo del mantenimiento); en WP-CLI, hasta terminar. Antes de decidir, pasa por el
detector de procesos muertos y toma el cerrojo (que aplica el diario de una restauración interrumpida); mientras la
restauración de la migración siga (o se esté reanudando tras una caída) responde 409 diciendo que hay que esperar. Al
terminar, la marca queda `undone` y no se puede deshacer dos veces. El origen no cambia nunca: sólo crea el paquete en
su almacén privado (fuera del historial, de la retención y de Restaurar) y anota el uso de la clave.

**Tablas apartadas.** Desde 1.0.72 (K1 de la revisión de cierre). Cada juego de tablas que aparta una migración (las
propias que el paquete no trae) o un «Deshacer» (las que trajo el origen) queda en un **registro** dentro de
`digitalisimo_backups_vault_migration` (nunca viaja en un respaldo y sobrevive a las restauraciones como el resto de ese
estado): la marca de su restauración, si fue una migración o un deshacer, la migración y su origen, la fecha, su copia
previa, lo que era cada tabla y su tamaño aproximado (`information_schema`; `—` si el servidor no lo dice). Se anota al
verificar la restauración, antes de su copia previa y del cambio de tablas: si no se puede anotar, la verificación falla
y se repite, así que nunca se aparta una tabla sin registro. **Sólo las del registro se borran**, y sólo si siguen con el
nombre de una apartada de su marca (`<prefijo>dgbkk_<marca>_9…`, o sin prefijo sólo si con él no cabía en 64
caracteres): una entrada alterada que
nombre otra tabla no borra nada, y una tabla con ese nombre que no está en el registro se lista como «sin registro» y
nunca se toca.

- **Las del origen que apartó «Deshacer», en cuanto termina:** su limpieza, con el cambio ya hecho, las borra (son datos
  del origen que este sitio ya no usa; siguen en la copia previa de ese deshacer y en el origen). El aviso lo dice; lo
  que no se pudiera borrar queda en el registro y lo reintenta el vigilante.
- **Las de una migración no se borran solas:** entre las tablas propias que el paquete no trae puede haber una de otra
  aplicación que comparte la base con un prefijo que empieza por el de este WordPress (`wp_stats_*`, sin
  `<prefijo>options` con `siteurl`), que no se distingue de la de un plugin; borrarla sola le quitaría sus datos. Se
  conservan hasta «Borrar ya», y la tarjeta y el aviso de la migración nombran **todas** con su nombre de antes
  (`wp_stats_hits → wp_dgbkk_…`) para que el administrador las vea. Con el filtro
  `digitalisimo_backups_migration_kept_auto` (falso por defecto) también se borran solas, a los 7 días
  (`digitalisimo_backups_migration_kept_days`, de 1 a 365), y entonces la tarjeta y el aviso dicen el día.
- **El vigilante horario** del motor de trabajos sólo borra solos los juegos de un «Deshacer» (los datos del origen): el
  que no se pudo borrar al terminar, en cuanto lo ve; el de un deshacer que no terminó bien, a los 7 días. Y los de una
  migración sólo con el filtro anterior. Siempre **sólo si su copia previa sigue en el almacén** (nunca se borra solo lo
  único que queda de esas tablas; si falta, la lista lo dice y se borran a mano) y nunca las de una restauración en
  curso.
- **Ya, a mano:** la tarjeta «Tablas apartadas» de Backups → Herramientas → Migrar (qué las apartó, fecha, todas las tablas con su
  nombre de antes, tamaño y cuándo se borran solas o por qué no, con «Borrar ya las tablas apartadas»), `POST /migration/cleanup` (`dry_run` sólo las lista) y
  `wp digitalisimo-backups migration cleanup [--dry-run] [--yes]`; `GET /migration` y la pestaña las listan
  (`kept_tables`). Borrar pide la capability de la pantalla y, en una red, el alcance de red (las tablas son de la red);
  listar, no. Cada borrado queda en el registro de la migración («Tablas apartadas borradas»).
- Las que apartó una restauración de 1.0.66–1.0.70 (sin registro) se toman de su trabajo mientras siga en el almacén
  (sólo las tablas con el nombre de su marca, que sólo ese trabajo pudo crear); la consulta no escribe, el vigilante y
  «Borrar ya» las anotan. Sin su trabajo, quedan «sin registro» y nunca se tocan.

**Staging.** Es la misma migración: para una copia de pruebas (otro dominio o subdominio), la clave se genera en
producción y se migra desde el sitio de pruebas; para **publicarla**, la clave se genera en el sitio de pruebas y se
migra desde producción, que guarda su copia previa y se deshace igual. **Fuera de alcance:** fusionar cambios entre dos
sitios vivos (lo que cambie en producción mientras tanto se reemplaza). Las automatizaciones y los destinos remotos del
origen llegan con la migración: en una copia de pruebas hay que revisarlos para que no respalde sobre los de producción.
Si las dos copias viven en el mismo servidor, cada una necesita su propio almacén privado: con la misma
`DIGITALISIMO_BACKUPS_STORAGE_DIR` en los dos `wp-config.php` compartirían la cola de «Trabajos» (sin la constante, cada
instalación ya tiene su carpeta).

### Seguridad de la migración

- **La clave.** `DGMIG1.` + base64url de `{"v":1,"u":<API del origen>,"i":<id>,"s":<32 bytes aleatorios>}`. Con
  `H(m, k) = BLAKE2b-256(m, clave k)`: la credencial `A = H("DGBK1/migrate-auth", s)` y la clave raíz del paquete
  `K = H("DGBK1/migrate-root", s)`. El origen guarda en `digitalisimo_backups_vault_migration` (de la red en Multisite;
  como todo `digitalisimo_backups_vault_*`, nunca entra en un respaldo ni en el SQL) sólo la huella
  `hex(H("DGBK1/migrate-verifier", A))` y la huella pública de `K`, y `K` envuelta (secretbox, con una clave que sale de
  `AUTH_KEY` y `SECURE_AUTH_KEY`) en `migrations/<id>.key` del almacén privado, que se borra al usarla, revocarla, caducar
  o bloquearse. El destino guarda `A` y `K` envueltas con sus propias claves de `wp-config.php` mientras dura el trabajo.
  Sin `AUTH_KEY` y `SECURE_AUTH_KEY` propias no se genera ni se usa una clave.
- **El paquete.** Un respaldo completo del motor de trabajos en el contenedor DGBK de «Seguridad» con la clave `K`
  (descriptor `{"source":"migration"}`) y el manifiesto firmado con ella: `K` nunca viaja, así que el paquete va cifrado
  de extremo a extremo aunque la conexión no lo esté, y un paquete que no se cifró con la clave de esta migración, o que
  se alteró, se rechaza antes de tocar el destino.
- **Autenticación.** Cada petición lleva `X-Digitalisimo-Migration: <id>.<base64url(A)>` y, salvo la presentación, el
  identificador del trabajo del destino (`X-Digitalisimo-Migration-Client`); la clave en la cadena de consulta responde
  400 sin usarse. Comparación de tiempo constante con la huella. La primera petición de paquete **ata** la clave a ese
  trabajo, de forma atómica (con el cerrojo del almacén se comprueba otra vez que siga libre): otra migración con la
  misma clave responde 409. Si el destino abandona antes de restaurar, la libera; si no pudo liberarla (el origen no
  respondía), otro trabajo del destino la retoma cuando lleva 30 minutos sin señales y su paquete ya no se prepara,
  salvo que el paquete ya se haya entregado entero (entonces la clave nunca sirve a otro destino). Al terminar, la clave
  queda **usada** (410 en adelante).
- **Límites.** 5 credenciales equivocadas bloquean esa clave. No hay límite global: una petición sin una clave válida
  (sin cabecera, mal formada o de una clave que no existe o ya cerrada) nunca cierra la API ni gasta los intentos de
  nadie, y sólo suma a un contador aparte («Peticiones sin una clave válida» en el registro), sin desplazar los usos; se
  escribe en su propia opción, sin el cerrojo de la cola y como mucho una vez por minuto. Adivinar no es viable
  (identificador de 64 bits y credencial de 256). Caducidad de 1 a 72 horas para empezar; una clave en uso no caduca
  mientras su destino dé señales (una descarga larga nunca se corta a mitad) y caduca pasados 30 minutos sin ellas. En
  una red, la API del origen sólo responde en el sitio principal.
- **HTTPS y direcciones.** HTTPS exigido en los dos lados. El destino sólo se conecta a sitios públicos: nunca a
  loopback, red privada, enlace local (los metadatos de la nube), CGNAT ni direcciones reservadas, tampoco si el nombre
  resuelve a una de ellas, y un nombre que no resuelve (o un IPv6 con zona) se rechaza; la conexión va a la IP que se
  comprobó (cURL, `CURLOPT_RESOLVE`); sigue hasta 3 redirecciones sólo dentro del mismo host (la credencial no sale de
  él), validando cada salto igual; cada respuesta tiene tope (un fragmento, su largo pedido; el resto, 1 MiB), y de una
  respuesta que no es de la API de migración sólo muestra el código HTTP. «Permitir HTTP y direcciones internas»
  (Backups → Migrar → Laboratorio, en cada sitio) permite las dos cosas para pruebas en una red propia o entre dos
  sitios del mismo servidor: la credencial viajaría legible y quien vea el tráfico podría descargar el paquete (que
  sigue cifrado con `K`) o interrumpir la migración, pero no abrirlo.
- **Quién.** Generar, revocar, migrar y deshacer: la capability de la pantalla (superadministrador en una red,
  administrador en un sitio individual); en una red, desde el sitio principal y con el alcance de red explícito. La API
  del origen no usa la sesión de WordPress: la autoriza sólo la clave.
- **Registro.** Cada uso en el registro de la pestaña (fecha, huella corta de la clave, evento, IP y detalle): clave
  generada, presentación, paquete pedido y listo, descarga, migración terminada, liberada, revocada, caducada,
  bloqueada, intentos fallidos con una clave viva, clave retomada y deshacer. Nada del flujo deja la clave, la credencial
  ni `K` en registros, respuestas, URL, trabajos ni el navegador (salvo la página que la muestra una vez, y recargarla
  no crea otra clave: el formulario lleva un testigo de un solo uso). La clave se pega en un área de texto, que los
  gestores de contraseñas no ofrecen guardar.
- **Avisos por correo.** La migración avisa con su propio texto («Migración terminada», con la copia previa que la
  deshace, o «La migración falló», con la fase y si se cambió algo) a quien se avisaba en el destino antes de migrar (la
  foto se toma al encolarla: los ajustes de avisos que llegan con el SQL son los del origen). El paquete que prepara el
  origen no avisa como un respaldo: su uso queda en el registro de la clave.

**Escala.** El paquete lo crea el motor de trabajos del origen (fases con punto de control y reintentos); mientras tanto
el destino pregunta con una espera de hasta 10 minutos (`digitalisimo_backups_migration_step_timeout`) y, si se agota
porque el origen sigue en un paso largo o atiende otra petición, vuelve a preguntar en 30 s sin gastar intento (hasta 12
veces seguidas). El destino lo descarga en fragmentos de 4 MiB (`digitalisimo_backups_migration_chunk`) por pasos de 15
s, siempre desde lo que ya está en disco y con memoria constante en los dos lados (el origen envía el tramo leyendo el
archivo de 64 KiB en 64 KiB; el destino lo recibe directo a un archivo y lo añade copiando entre archivos, así que ni un
hosting de 64 MB guarda un fragmento entero en memoria): un corte de red, un fragmento incompleto o una muerte del
proceso reanudan donde quedó, y sólo los fallos seguidos sin avanzar gastan intentos (5). La restauración es un paso
largo, como «Restaurar»: en un hosting que corta las peticiones largas, usa WP-CLI o el cron del sistema; si muere a
mitad, la migración falla diciendo que «Deshacer la migración» devuelve el estado anterior (no se repite sola sobre un
sitio a medias).

Límites declarados: un plugin de seguridad que cierre la API REST a visitantes anónimos impide migrar desde ese origen
(la API del origen no usa la sesión); el estado de la migración del destino (sus propias claves y el registro) nunca
viaja en un respaldo: se guarda antes del cambio de tablas (también sellado en el almacén, para una muerte entre el
cambio y la reposición) y vuelve después; sin «Conservar mi acceso», la sesión del navegador del destino termina al cambiar las tablas (los
usuarios son los del origen) y el cierre con el origen lo hace el tick siguiente (WP-Cron, o la pantalla tras iniciar
sesión con un usuario del origen); un trabajo de la cola caduca a las 24 h (`EXPIRES_AFTER` del motor), lo que limita un
paquete enorme cifrado con sodium_compat; la conexión va a la IP comprobada sólo con el transporte cURL de WordPress y
sin proxy (`WP_PROXY_HOST`): con un proxy o con el transporte de streams, la petición vuelve a resolver el nombre (un DNS
que cambia entre la comprobación y la petición no se detecta), y con cURL se fija la primera dirección resuelta (todas
se validaron); en el laboratorio no se fija nada; la retirada de tablas propias usa el prefijo de este WordPress, igual
que la restauración: otra aplicación cuyas tablas empiecen por ese mismo prefijo se trataría como propia, y otra
instalación de WordPress con un prefijo anidado sin `siteurl` en su `<prefijo>options` (una a medio instalar) no se
reconoce como tal: sus tablas se apartan al migrar y ese otro sitio (o esa aplicación) deja de funcionar hasta
reponerlas. Se conservan apartadas, con su nombre de antes en la tarjeta «Tablas apartadas» y en el aviso de la
migración, y no se borran solas salvo con `digitalisimo_backups_migration_kept_auto`: devolverles su nombre las repone
(también están en la copia previa de la migración).

Ensayo en WordPress Playground (`tests/playground/backups-migrate.sh`): WordPress 7.1.4, PHP 8.5 sin libsodium nativo
(el paquete se cifra y se descifra con el sodium_compat de WordPress) y SQLite, dos servidores por modo, A (origen) y B
(destino), cada uno con su copia del plugin, su almacén privado y sus propias `AUTH_KEY` y `SECURE_AUTH_KEY`, por HTTP
entre dos puertos con el laboratorio («Permitir HTTP y direcciones internas»). El driver hace lo que haría el
administrador, por los handlers reales con su sesión y su nonce: en A genera la clave; en B la pega y hace un clic, con
la pestaña abierta. Un sitio individual y una red por subdirectorios (con el subsitio «uno»), cada uno por separado y
con un paquete de 32,6 MB: la migración tarda 1012 y 907 s y deshacer, 18 y 17 s; B conserva su dirección con el
contenido, los usuarios, la contraseña y los medios (byte a byte) de A, en la red con el subsitio «uno» en su dominio;
la clave se muestra una sola vez y no queda en ninguna base de datos ni almacén; la copia previa queda bloqueada y
marcada, y un clic devuelve a B su contenido, sus usuarios y su contraseña. El contenido de A (todas las tablas, cada
opción y cada archivo de `wp-content`) no cambia ni tras migrar ni tras deshacer: sólo su registro de uso de la clave.
31 y 34 comprobaciones, todo correcto, con unos 1,5 GB de memoria como máximo para los dos servidores. Con
`ELEMENTS=single`, A lleva además DIGITALÍSIMO Elements y una página suya, y B la muestra con sus medios y su CSS
regenerado con la dirección de B (paquete de 67 MB). Falta el ensayo entre dos servidores reales con MySQL y HTTPS.

## Incrementales

Decisión del propietario (2026-11-13): incrementales para ahorrar espacio, sin respaldos parciales. **Cada incremental
es un punto de restauración completo**: con su cadena se reconstruye el respaldo completo de su momento (archivos y base
de datos) y se restaura como cualquier completo; nunca se presenta ni se restaura como parcial.

### Cadena

- **Base.** Un respaldo completo de siempre (ZIP v3, `type` `full`, sin cambios de formato) empieza la cadena. Su fila
  del historial lleva el bloque `chain` (`sequence` 0) y su índice lateral.
- **Incremental.** Un ZIP con manifiesto v3 compatible (`format` `digitalisimo-backup/v3`, `type` `incremental`):
  - `database.sql`: la base de datos **entera** del punto. No se guardan diferencias de filas: no hay registro de
    cambios fiable por fila (cualquier plugin escribe en cualquier tabla, sin marcas de tiempo), la restauración importa
    un SQL completo y comprobado (guardián SQL, reubicación, tablas temporales y un solo cambio) y la base suele ser mucho
    menor que los archivos;
  - los archivos **nuevos o cambiados** respecto a su padre, en `wordpress/`, como en un completo;
  - `inventory.jsonl`: el **inventario completo del punto** (una línea por archivo con su tamaño, su SHA-256 y el
    eslabón `l` que guarda sus bytes) y, al final, los **borrados** desde el padre (`{"n": …, "x": 1}`). Es una entrada
    más del manifiesto (con su tamaño y SHA-256), así que la firma lo cubre;
  - en el manifiesto, el bloque `chain`: `id` (el `backup_id` de la base), `sequence`, `links` (todos los antecesores,
    del completo al padre, con su archivo, su `backup_id` y el **SHA-256 de su `manifest.json`**, firmado si el sitio tiene
    clave), `inventory` (archivos, bytes y borrados del punto) y `stats` (nuevos, cambiados, iguales y borrados).
  Una versión anterior del plugin rechaza un incremental suelto («paquete parcial … sin su cadena»): falla cerrado.
- **Qué cambió: por contenido.** Un archivo del mismo tamaño que en el padre se compara por su SHA-256 antes de copiarlo
  (lo que cuesta leerlo: no se comprime ni se escribe); si es igual, el inventario lo hereda con el eslabón que guarda sus
  bytes. Uno de otro tamaño, nuevo o renombrado se copia. Uno grande (desde 256 MiB) del mismo tamaño se copia sin
  comprimir por la escritura por tramos de siempre y, si resulta igual, se retira del ZIP. No se usa la fecha de
  modificación: un archivo reescrito en el mismo segundo, o con su fecha restablecida (`touch`, `rsync -t`, un
  despliegue), quedaría fuera; y una fecha nueva con el mismo contenido no ocupa espacio. Un renombrado ocupa como uno
  nuevo (sin deduplicar por contenido).
- **Índice lateral** (`<almacén>/chains/<backup_id>.jsonl`, `0600`): el inventario del punto, con el que el siguiente
  incremental compara **sin abrir el ZIP anterior** (que puede estar sólo en el remoto o cifrado). Su SHA-256 va en la
  fila; si falta o no coincide, el siguiente punto es un completo. En una cadena cifrada el índice es un DGBK con la clave
  del trabajo (un respaldo cifrado no deja nombres de archivos en claro). La retención retira los índices de las filas que
  ya no están.
- **Cuándo se consolida** (un completo nuevo empieza otra cadena): cada `full_every` incrementales (por defecto 6: con
  una automatización diaria, un completo por semana) o si el completo de la cadena tiene `full_days` días (por defecto 7);
  y siempre que la cadena anterior no sirva: el último respaldo de esa automatización no es de una cadena, otro alcance,
  otra clave o se activó o quitó el cifrado, falta un eslabón (sin copia local ni remota verificada, o fuera del
  historial) o falta su índice. Se decide en «preflight», con los trabajos anteriores de la misma automatización ya
  terminados, y queda en el punto de control del trabajo (el plan, con sus eslabones, que la retención no toca mientras
  el trabajo siga activo). Si el índice del padre desaparece después, el trabajo vuelve a «preflight» y sale un completo.
- **Trabajo por pasos.** El incremental usa las fases y los tramos de T2: el índice del padre se prepara por tramos
  (tabla de dispersión en disco, memoria constante), el inventario y la escritura retoman tras una muerte y una entrada
  igual al padre se retira del ZIP sin reescribir lo anterior. Cifrado DGBK, firma, transferencia y «sólo en el remoto»
  son los de siempre, eslabón a eslabón.

### Restaurar y verificar un punto

Restaurar (pantalla, `POST /backups/<archivo>/restore`, `wp digitalisimo-backups restore`) y verificar
(`verify`) un incremental es igual que un completo. Antes de tocar nada, en la petición que restaura,
`Digitalisimo_Backups_Chain_Restore::prepare()`:

1. comprueba que cada eslabón está en el almacén, con su fila del historial (si falta alguno: 422 `chain_incomplete` con
   qué traer; uno cuya fila no es la que nombra el punto: `chain_broken`) o, sin historial, por el nombre que le da el
   manifiesto del punto (ver «Recuperación ante desastre»);
2. abre cada eslabón como un respaldo (SHA-256 registrado si tiene fila, descifrado con la clave del sitio o la frase
   escrita —lo descifrado queda en el área del trabajo, como un `.dgbk` que se restaura—, firma);
3. comprueba que el manifiesto del punto es el registrado y que cada antecesor tiene **exactamente** el manifiesto que
   el punto nombra (SHA-256), su `backup_id`, su lugar en la cadena y la misma cadena (padres correctos y en orden), y
   el espacio: el punto sin comprimir (archivos **y base de datos**), lo descifrado y un margen;
4. pide la confirmación de la confianza de la cadena (`RESTAURAR`, o `RESTAURAR SIN FIRMA` si no tiene una firma de una
   clave de este sitio ni filas de aquí).

Después, el trabajo `chain` (`Digitalisimo_Backups_Chain_Job`) reconstruye el respaldo completo del punto **por tramos
reanudables** (fase `build`: la base de datos y cada archivo del inventario, sacado del eslabón que dice y comprobado
contra su tamaño y su SHA-256; tras una muerte sigue desde su punto de control), lo cierra con el manifiesto del punto como
completo (`seal`: `type` `full`, `materialized_from`, firmado con la clave de la cadena si este sitio la tiene) y lo entrega
(`handoff`) a la restauración de siempre por su punto de entrada (`restore_enqueue()`: `staged`, como un `.dgbk`
descifrado), con los argumentos, el testigo del mantenimiento y la ficha de lectura que fijó la petición. La restauración
lo vuelve a verificar entrada por entrada y hace la copia previa, el SQL, los archivos y la vuelta atrás como con
cualquier completo; la restauración por partes trabaja sobre ese mismo punto. Mientras dura la reconstrucción ningún
respaldo empieza (cuenta como una restauración); uno que una automatización encola entretanto espera en la cola y no
impide la entrega, y si el proceso muere justo después de entregar, la reconstrucción reconoce la restauración que ya
encoló (por su ficha de lectura). REST responde 202 con el trabajo en curso
(primero la reconstrucción, después la restauración), la pantalla lo sigue en «Trabajos» y WP-CLI lo hace avanzar hasta
terminar. Verificar un punto reconstruye y comprueba en la misma petición, como la verificación de un completo. La confianza del punto es la
de su cadena: firmada, registrada aquí o sin firma (`RESTAURAR SIN FIRMA`). Una cadena rota (un eslabón que falta, alterado,
otro padre, otro orden) se rechaza con un mensaje que nombra el eslabón («La cadena del punto … está rota: el incremental 1
(eslabón 2 de 3) …») y **No se cambió nada del sitio**. Los borrados se aplican como en un completo: lo que el punto no
tiene se retira de las raíces que gestiona la restauración (núcleo, plugins, temas, mu-plugins, medios y los PHP de la
raíz); fuera de ellas, igual que con un completo, se conserva.

### Recuperación ante desastre

Los eslabones se describen solos: el manifiesto (firmado si hay clave) de cada incremental nombra a sus antecesores por
archivo, `backup_id` y SHA-256 de su manifiesto. Sin el historial (base de datos perdida, WordPress reinstalado o un
servidor nuevo que trae los archivos de su destino), un punto se reconoce por su manifiesto y su cadena se busca en el
almacén por esos nombres:
- Una cadena nunca tiene más eslabones que el tope de «un completo cada N» (60): un manifiesto que nombra más se trata
  como un archivo cualquiera.
- «Traer al almacén» de un punto incremental listado en un destino («Respaldos en los destinos remotos», `POST
  /destinations/<id>/backups/<nombre>/fetch`, `wp digitalisimo-backups destinations fetch <nombre> --from=<id>`) lo trae
  como «sin registro» y trae también, del mismo destino y con sus nombres (sólo los que el destino lista), los archivos de su cadena que faltan (cada uno
  con su trabajo `fetch` comprobado). Subir un incremental lo comprueba entero y dice qué archivos de su cadena faltan;
  desde la rama `backups/uploaded-in-list` queda en la lista como punto incremental (con el bloque `chain` de su
  manifiesto) y se restaura en cuanto su cadena está en la lista. Sin una firma válida de una clave de este sitio, su
  cadena sólo cuenta con las filas que son exactamente el eslabón que nombra (`backup_id`, SHA-256 de su manifiesto y
  posición), hechas aquí o subidas: un respaldo que sólo nombre por su nombre no queda fijado por él ni lo sostiene, y
  un eslabón suelto hay que agregarlo a la lista; mientras tanto el punto queda «Cadena incompleta» (revisión M1, N1 y
  N2 de la verificación). Firmado con la clave de este sitio, se apoya también en los sueltos, como un punto propio.
- Verificar y restaurar comprueban la cadena por sus manifiestos igual que con historial; la confianza es la de su firma
  (con la clave de este sitio o la frase escrita) o, sin ella, «sin firma» (`RESTAURAR SIN FIRMA`), como un completo
  ajeno; si todos sus eslabones sin firma están en la lista (filas «Subido» o «Agregado» con su SHA-256, o hechas
  aquí), basta `RESTAURAR`. Con los eslabones cifrados hace falta su frase.

### Retención

La retención (local y remota) nunca borra una base ni un eslabón del que dependa un punto que se conserva. Por defecto
**cuenta puntos de restauración**: la de una automatización conserva sus N puntos más recientes y toda la cadena de la que
dependen; una cadena antigua sale **entera** cuando ya no le queda ningún punto conservado. Lo mismo la retención global de
los manuales, la de las copias remotas (también la global) y los puntos bloqueados (protegen a sus antecesores).

**Cada retención cuenta sólo lo suyo** (revisión A1 de la rama `backups/retain-chains`). La global de los ajustes, que
cierra cada respaldo manual, cuenta y borra sólo los manuales y los del programado anterior a las automatizaciones
(`global_retention_row()`, como ya hacía la remota); los de una automatización tienen su «Conservar» y un manual nunca los
cuenta ni los borra. Antes los contaba junto a los manuales: un manual con «Conservar 5» borraba la cadena anterior que
«Conservar 2 cadenas» guardaba como plan B (y también los respaldos de «Conservar N respaldos»).

**«Conservar» por cadenas** (pedido del propietario del 2026-11-18, rama `backups/retain-chains`). Contando puntos, con
respaldo diario, un completo cada 6 y «Conservar 4», casi toda la semana queda **una sola cadena**: si su base se daña, no
hay otra. Por eso «Conservar» de una automatización incremental elige la unidad (`retain_unit`):
- `points` («respaldos», por defecto y la de toda automatización anterior, que sigue igual): lo de arriba.
- `chains` («cadenas»): conserva sus N cadenas más recientes **enteras** (la actual, aunque esté a medias, cuenta como
  una) y una cadena sale entera en cuanto queda fuera de las N (`Digitalisimo_Backups_Chain::outside_chains()`). Un
  completo anterior a pasar a incremental (sin bloque `chain`) es una cadena él solo. «Conservar 2 cadenas» deja siempre
  una cadena anterior completa como plan B. Lo bloqueado no cuenta ni se borra y sigue protegiendo a sus antecesores (sin
  ocupar una de las N). La unidad viaja en el trabajo de la automatización (`spec.retain_unit` = `chains`, sólo en uno de
  retención `policy` e incremental; sin la clave, puntos) y la retención local y la de sus destinos remotos (que borra
  las copias de lo retirado) la respetan; lo que usa un trabajo en curso no se borra y sostiene su cadena. Con
  «Completo cada vez» la unidad no aplica (todo punto es completo) y no se guarda: pedir «cadenas» ahí se avisa al
  guardar (pantalla, `notice` de REST, aviso de WP-CLI).

**Tope.** El historial guarda 100 filas (y su tope nunca saca la fila de un eslabón del que depende una que se queda).
Con un completo cada M incrementales, «Conservar N respaldos» guarda como mucho N + M puntos (N ≤ 100 − M) y «Conservar N
cadenas», N × (M + 1) (N ≤ ⌊100 / (M + 1)⌋: 14 con un completo cada 6, 1 con uno cada 60). Al guardar se acota y se avisa
(««Conservar» quedó en 14 cadenas: …»). Un sitio (o la red) tiene como mucho 50 automatizaciones (`MAX_AUTOMATIONS`):
cada una es un respaldo completo con su frecuencia, y REST y WP-CLI ya pueden crearlas en serie; la 51.ª se rechaza en la
pantalla, en REST (400 `automation_limit`) y en WP-CLI, y cambiar las que hay sigue igual.

**Corte por días con el retraso de WP-Cron** (revisión M1). Una automatización con hora fija arranca cuando WP-Cron o la
cola pueden, unos minutos tarde y no siempre igual. Con la regla exacta («la base tiene D días»), el respaldo que caía
justo D días después de la base seguía la cadena si la base había empezado más tarde que él: semanal con un completo cada
7 días salía a veces incremental, y diario con uno cada 3 días daba cadenas de 4. Ahora `plan()` cierra la cadena cuando
la base tiene D días **menos un margen**: 6 horas o medio período de la automatización, lo menor (30 min cada hora, 3 h
cada 6 horas, 6 h diaria, semanal o mensual; 6 h sin programación o en un manual). El período viaja en el trabajo
(`spec.incremental.period`, de su `schedule`). Medio período nunca acorta la cadena de una frecuencia exacta (un período
cabe entero en D días o no) y 6 horas cubren el retraso habitual de WP-Cron; un retraso mayor entre la base y ese
respaldo sí la alarga uno (ver «Límites»). `chain_length()` y `assets/retention.js` cuentan con el mismo margen.

**Estimación** (`Digitalisimo_Backups_Chain::estimate()`; la misma cuenta y los mismos textos en `assets/retention.js`,
que la rehace al momento al cambiar la unidad, N, el modo, «un completo cada M o D días», la frecuencia, el destino o
«Sólo en el remoto»). Junto al campo, en REST (`retain_estimate`) y en WP-CLI (`estimate`). Una cadena tiene
L = min(M + 1, ⌈(D días − margen) / período de la frecuencia⌉) respaldos (cada hora, semanal o mensual se puede cortar
antes por días: semanal con un completo cada 7 días, cada respaldo sale completo; sin programación sólo cuenta M). Una vez
lleno el historial:
- N respaldos: entre N y N + L − 1, en 1 + ⌊(N − 1) / L⌋ o 1 + ⌈(N − 1) / L⌉ cadenas;
- N cadenas: entre (N − 1) × L + 1 y N × L, siempre N;
- «Completo cada vez»: N.
Todas las cadenas menos la actual están enteras, así que si el mínimo es una sola, el texto lo dice: «Hay días con una
sola cadena: si su base se daña, sólo queda la copia remota» (con destino local, «no hay otra copia»; con «Sólo en el
remoto», donde la remota es la única copia, «Hay días con una sola cadena y su única copia es la remota: conviene
«2 cadenas»»; con frecuencias de menos de un día, «Hay horas»). El texto a la vista (`text`) siempre tiene menos de 140
caracteres; el detalle (`detail`: cuántos respaldos tiene cada cadena y por qué, como «Con esta frecuencia la cadena se
corta por días (un completo cada 1 día): 24 respaldos.», y si «Conservar» quedará en su tope) va debajo, en la ayuda de
las cadenas. «Próximo», en la pestaña Respaldos, dice «se conservan 2 cadenas (8 a 14 respaldos)». Los números se leen
igual en PHP 7.4, 8.x y en el navegador (`Chain::integer()`): enteros o textos de dígitos; `1e1000`, decimales o
hexadecimal no cuentan como número. Ejemplos (diario, un completo cada 6): «Conservar 4 respaldos» → «Guardarás entre 4 y 10
respaldos en 1 o 2 cadenas. Hay días con una sola cadena…»; «Conservar 2 cadenas» → «Guardarás entre 8 y 14 respaldos en
2 cadenas. Siempre queda al menos una cadena anterior completa.». `tests/backups-retain-chains.php` simula días (diario,
cada hora y semanal; un completo cada 2, 6 o 30, o cada 1, 3 o 7 días; N = 1, 2 y 3; las dos unidades), a la hora
exacta y con retrasos de hasta 15 minutos, con la retención real, y comprueba que lo guardado es exactamente lo
estimado. «Borrar» un eslabón del que dependen puntos posteriores, o uno que usa un trabajo en curso (el padre
del incremental que se está haciendo), se niega; y si un eslabón desaparece mientras se hace un incremental, «publish»
lo detecta y el trabajo sale como un completo.

### Automatizaciones y respaldo manual

- **Automatización:** «Respaldo: Completo cada vez / Incremental: sólo lo nuevo o cambiado», con «Un completo cada N
  incrementales o cada D días» («Programación» y «Herramientas → Automatizaciones»). Se guarda en la automatización
  (`type` sigue siendo `full`; `mode` `incremental`, `full_every`, `full_days` y `retain_unit`, «Conservar N
  respaldos o N cadenas», ver «Retención»). Junto a «Conservar», la unidad (sólo en una incremental: con «Completo cada
  vez» se oculta y se ve «respaldos»; sin JavaScript aparece tras guardarla como incremental), la estimación y una ayuda
  corta: qué es una cadena y por qué conviene «2 cadenas» o más si importa tener plan B. Un formulario sin el campo de la
  unidad (uno anterior) la conserva, como el modo. Las automatizaciones parciales anteriores a 1.0.38 (`type`
  `incremental` o `database`) siguen desactivadas.
- **Manual:** completo, salvo que se pida incremental (`POST /backups` con `incremental`, `full_every` y `full_days`;
  `wp digitalisimo-backups create --incremental [--full-every=N] [--full-days=D]`): sigue la cadena de los manuales.
- **No aplica** (falla cerrado: siempre completo): la copia previa de una restauración, el respaldo antes de actualizar,
  «Extraer como WordPress individual» y el paquete de una migración. **Multisite**: la red completa se respalda en
  incrementales igual que un sitio (el alcance de la cadena es el de la instalación).

### Destinos remotos

Cada eslabón es un respaldo: se sube y se verifica en el destino como siempre, y con «sólo en el remoto» su ZIP local se
retira tras verificarlo (el siguiente incremental compara con el índice lateral). «Traer al almacén» de un punto (historial,
`POST /backups/<archivo>/fetch`, `wp digitalisimo-backups destinations fetch`) trae **lo que su cadena necesita**: cada
eslabón que falta en el almacén, del completo al punto, con su trabajo `fetch` comprobado por su SHA-256. La retención
remota borra las copias de una cadena sólo cuando ya no hay puntos que dependan de ella.

### Pantalla, REST y WP-CLI

- **Historial:** cada punto con su tipo (la etiqueta «Incremental» y, en «⋯», «incremental N (punto de restauración
  completo)», su base, los archivos de su cadena, lo que ocupa, lo que ahorra frente a un completo y cuántos archivos
  nuevos, cambiados y borrados trae). «Restaurar» aparece cuando la cadena entera está en el almacén; si le falta algo que
  está en el remoto, «Traer al almacén». Bajo «Último respaldo», el ahorro: «N puntos incrementales ocupan X: ahorran Y
  frente a respaldos completos».
- **REST:** `GET /backups` añade `type` (`incremental`) y `chain` (`sequence`, `role`, `base`, `links`, `point_bytes`,
  `chain_size`, `saved`, `added`, `changed`, `deleted`, `restorable`, `missing`); `GET /status`, `incremental` (`points`,
  `stored`, `saved`); `verify` de un punto, `chain`; `GET /automations`, `mode`, `full_every`, `full_days`,
  `retain_unit` y `retain_estimate` (`min`, `max`, `chains_min`, `chains_max`, `previous_min`, `chain_length`, `text`);
  `POST /automations` y `POST /automations/<id>` crean o cambian una (también `retain_unit`).
- **WP-CLI:** `list` con las columnas `type` y `chain` («incremental 2 (punto completo) · base … · ahorra …»);
  `automation list` con `mode`, `full_every`, `retain_unit` y `estimate`; `automation add` y `automation update`
  (`--retain-unit=points|chains`); `create --incremental`.

### Límites

- Al restaurar, descifrar los eslabones cifrados es un paso en la petición (como un `.dgbk`); la reconstrucción va por
  tramos, de un archivo entero por unidad (uno enorme que no quepa en un tramo necesita WP-CLI). Verificar un punto lo
  reconstruye en una petición, como la verificación de un completo. Ocupa temporalmente en el almacén el punto sin
  comprimir (y lo descifrado): se comprueba el espacio antes.
- «Descargar» un punto incremental baja su eslabón: para llevarlo a otro servidor, súbelo (o tráelo de su destino) junto
  con los archivos de su cadena, o usa la migración en un clic.
- Un renombrado ocupa como nuevo; no hay deduplicación por contenido entre rutas.
- Comparar por contenido lee todos los archivos en cada punto (no los comprime ni los escribe): ahorra espacio, no lectura.
- La estimación de «Conservar» es la del historial lleno: al empezar hay menos, y «Ejecutar ahora» suma puntos a la
  cadena del día. El corte por días aguanta hasta 6 horas (o medio período) de diferencia de retraso de WP-Cron entre la
  base y el respaldo que cae a los D días; con más (un sitio sin visitas durante horas), esa cadena sale con un respaldo
  más que la estimación. El tope de cadenas sale de «un completo cada M» (N × (M + 1)), aunque la frecuencia corte antes
  la cadena: un respaldo manual o «Ejecutar ahora» la alargan.

Pruebas: `tests/backups-incremental.php` (cadena, inventario y borrados, reconstrucción, restauración de cada punto,
cadenas rotas, retención y consolidación, cifrado y firma, reanudación por eslabón, superficies),
`tests/backups-retain-chains.php` («Conservar» por cadenas con días simulados, local y remoto, bloqueados, el motor real,
la estimación y la pantalla), `tests/backups-retain-chains-surfaces.php` (REST y WP-CLI),
`tests/backups-retain-chains-ui.mjs` (la estimación del navegador es la del servidor y cambia al momento),
`tests/backups-incremental-remote.php` (cadena hacia un SFTP real de OpenSSH con «sólo en el remoto», «Traer al almacén»
de la cadena y retención remota) y `tests/playground/backups-incremental.sh` (WordPress real en Playground: cambios y
borrados de archivos y filas, restauración de cada punto con huellas, cadena rota, retención por días, espacio ahorrado y
la cadena por SFTP).

## Almacenamiento local

Desde 1.0.44 los ZIP se guardan en una carpeta privada fuera de la raíz pública del servidor y de WordPress. Al abrir la
pantalla Backups, el plugin identifica la raíz web, crea la carpeta con permisos `0700` y traslada los archivos del
antiguo `wp-content/plugins/digitalisimo-backups-storage`. Los ZIP históricos conservan su nombre y siguen en el
historial; la migración compara SHA-256 antes de retirar una copia y se detiene ante archivos con el mismo nombre y
distinto contenido.

Si el hosting no permite crear una carpeta junto a la raíz web, define en `wp-config.php` una ruta absoluta privada y
escribible por PHP:

```php
define( 'DIGITALISIMO_BACKUPS_STORAGE_DIR', '/ruta/privada/digitalisimo-backups' );
```

La ruta debe quedar fuera del directorio público, de `ABSPATH`, de `WP_CONTENT_DIR` y de `WP_PLUGIN_DIR` (nunca
`uploads`, `plugins` ni otra carpeta que el servidor pueda servir). Sin una ruta segura, el plugin muestra el motivo y
no crea respaldos. En WP-CLI o cron sin `DOCUMENT_ROOT`, abre antes la pantalla Backups para registrar la ruta o
define la constante.

Junto a los ZIP, el almacén guarda `jobs/` (estado y área de trabajo de cada respaldo en curso; se conservan los
últimos 20 trabajos terminados o los de 30 días), `incoming/` (las subidas sin terminar: caducan a las 24 h sin actividad y cualquier administrador las descarta) y los
cerrojos `.operation.lock` y `.jobs.lock`. Nada de eso se incluye en un respaldo ni se puede descargar. Desde
1.0.63 todo archivo del almacén es `0600` y toda carpeta `0700` (H5 del laboratorio: antes los ZIP quedaban
`0644` y sólo los protegía la carpeta). Desde 1.0.65 también lo que dejó una versión anterior: cada operación
(con el bloqueo tomado) y la pantalla «Restaurar» pasan a `0600` todo archivo de la raíz del almacén que no lo esté (H17
del ensayo E2: un ZIP de 1.0.60 seguía en `0644`). Si cambias `DIGITALISIMO_BACKUPS_STORAGE_DIR` con un trabajo activo,
ese trabajo se queda en la carpeta anterior y no continúa: vuelve a iniciar el respaldo.

Sin la constante, la carpeta queda registrada en `digitalisimo_backups_private_storage` (en una red, en `sitemeta`) con
la raíz de WordPress a la que pertenece, para que WP-CLI y el cron del sistema, que no tienen `DOCUMENT_ROOT`, la
encuentren. Ese registro es de **este servidor**: viaja en el SQL de cada respaldo, pero una restauración escribe el de
aquí en la tabla temporal antes del cambio de tablas, así que el cambio ya lo trae, y después lo reponen
`after_restore_sql()` y el diario (H10 del ensayo E2: el respaldo de otro servidor traía su carpeta, la reubicación
cambiaba su raíz por la de aquí y Backups quedaba apuntando a una carpeta del otro servidor, sin historial ni copia
previa visibles; en un clon de la misma cuenta esa carpeta existe aquí, revisión C1). Además, un registro cuya carpeta no
existe en este servidor cede a la carpeta que corresponde a esta instalación, y la de esta instalación manda si tiene el
diario de una restauración suya interrumpida; sin `DOCUMENT_ROOT` no hay otra que calcular y se usa como antes. Esa
carpeta va junto a la raíz pública (`dirname(DOCUMENT_ROOT)`), salvo que ahí haya otra raíz pública (un dominio adicional
con la raíz en `public_html/<dominio>`: un índice, un WordPress o una carpeta `public_html`, `htdocs` o `httpdocs`): sube
hasta una que no lo sea y, si no la hay, pide `DIGITALISIMO_BACKUPS_STORAGE_DIR` (revisión C6). Un almacén que ya
estaba registrado no se mueve. Ninguna otra opción de Backups guarda rutas del servidor.

La retención global (la de los respaldos manuales, de la pantalla, REST o WP-CLI: el ajuste `retention`) sólo cuenta
y borra respaldos con fila en el historial hechos aquí, y nunca los bloqueados. Un archivo «sin registro» (copiado al
almacén por SSH, traído de un destino) o uno subido (con su fila «Subido» o «Agregado») no ocupa un hueco ni se borra
solo: antes contaba como el más nuevo y hacía borrar respaldos reales; tampoco lo toca la retención de una automatización
(no es suyo, aunque haya varios con su política `uploaded`). El tope del historial (100 filas) cuenta sólo los respaldos
hechos aquí; las filas subidas y agregadas van aparte, con su propio tope de 100, y nunca desplazan ni sacan una fila
propia (revisión M3: antes, 101 subidas dejaban sin fila los respaldos de aquí). Al pasar de 100 subidas sale del
historial la más antigua de ellas (nunca una bloqueada ni una de la que depende otra fila) y su archivo queda en el
almacén «sin registro». Cada retención (la global y la de una automatización) retira además las filas subidas o
agregadas que se quedaron sin ninguna copia, porque su archivo se borró fuera de Backups (FTP, SSH) y no tienen copia
remota; nunca una bloqueada ni la de un trabajo en curso (N3 de la verificación). Un punto subido sin firma de este
sitio sólo fija los eslabones que son exactamente los que nombra (revisión M1, N2). El subido se borra con «Borrar» de
su fila. «Restaurar» lista los sueltos en «Archivos
del almacén sin registro» con «Agregar al listado» y «Borrar» (capability y nonce; sólo nombres de respaldo del almacén
sin fila, también el paquete `extracted-site-*` de un sitio extraído copiado a mano: un respaldo registrado se elimina
desde su fila de la lista).

«Descargar» envía el archivo por bloques de 1 MiB con `Content-Length`, después de cerrar los búferes de salida de PHP
(H16 del ensayo E2: con `output_buffering=On`, el del hosting, `readfile()` acumulaba el respaldo entero y uno mayor que
`memory_limit` daba 500; y lo que otro código hubiera impreso antes quedaba al principio del archivo). Un búfer que no
se puede cerrar (de otro plugin) se vacía antes, si es el único y se puede vaciar, y recibe un bloque cada vez; si hay
otro debajo (`output_buffering=On`) o no se puede vaciar, la descarga no empieza y explica por qué (revisiones C2 y C3).
Si el navegador corta, el envío termina (`ignore_user_abort`) y el temporal de una copia remota se borra; los
`.download-*` y `*.part-*` que dejara un proceso muerto se retiran en la operación siguiente pasadas 6 horas (C5).

### Lo que el respaldo no lleva

Además del almacén privado y de la base SQLite activa (su `database.sql` es la copia lógica), desde 1.0.69 el
respaldo completo excluye por defecto (B8):

- las carpetas de otros plugins de respaldo: en wp-content, `backuply`, `updraft`, `ai1wm-backups`, `backup-migration`
  y `backup-migration-<aleatorio>`, `backups-dup-lite`, `backups-dup-pro` y `wpvividbackups`; en los medios,
  `uploads/backwpup-*` y `uploads/backupbuddy_backups`. Sin esto, el primer respaldo de un sitio que viene de Backuply
  arrastraba todos sus `.tar.gz`;
- la caché de páginas (`wp-content/cache`);
- los registros (`*.log` y `error_log`, sin distinguir mayúsculas) fuera del código: en la raíz, en wp-content y en los
  medios (`uploads/wc-logs`…). Dentro de wp-admin, wp-includes, plugins, temas y mu-plugins un `.log` puede ser parte del
  código, así que entra y se restaura con su carpeta.

Una regla de carpeta sólo coincide con carpetas y una regla de archivo nunca excluye código (`.php`, `.phtml`, `.phar`,
`.inc`…). Las reglas aplicadas van en el manifiesto (`excluded`). El filtro `digitalisimo_backups_default_exclusions`
sólo puede quitar reglas de la lista: `add_filter( 'digitalisimo_backups_default_exclusions', '__return_empty_array' );`
lo incluye todo, y devolver `folders` y `files` con parte de las reglas de serie incluye el resto; lo que añada se
ignora. La restauración nunca retira lo que la lista fija excluye, aunque el respaldo no lo traiga; como el filtro sólo
quita reglas, nunca borra algo que el respaldo dejó fuera.

### Otros sitios dentro de la carpeta

Desde 1.0.93 el respaldo completo deja fuera, por omisión y a cualquier profundidad, cada subcarpeta de la raíz
de WordPress que es **otra instalación**. El caso que lo pidió (2026-12-03): un sitio de ~250 MB en `public_html` con
otros diez WordPress en subcarpetas, cada uno con su wp-config.php y su dominio, hacía respaldos de 5,2 GB; con la
retención (antes de actualizar × 3 y mensual × 4) la cuenta iba a unos 35 GB. Código:
`Digitalisimo_Backups_Exclusions::other_site()` y `other_installation()`; ajuste y pantalla en
`includes/class-backups-space.php`.

**Criterio** (`other_installation()`). Una carpeta es otra instalación si:

- tiene el núcleo: `wp-load.php` y la carpeta `wp-includes/`. Así lo encuentra WordPress: `wp-load.php` define `ABSPATH`
  en su propia carpeta y carga `wp-includes/` desde ahí, o
- tiene su propio `wp-config.php` y ese archivo de verdad configura un WordPress (define `DB_NAME`, fija `$table_prefix`
  o carga `wp-settings.php`). Así sale entero un sitio con el núcleo en una subcarpeta (`blog/wp-config.php` con
  `blog/wordpress/`): WordPress busca wp-config.php en su `ABSPATH` y, si no está, un nivel arriba.

Nunca cuenta, aunque lo parezca: la raíz del respaldo (`ABSPATH`, también cuando el wp-config.php de este sitio está un
nivel arriba: el respaldo empieza en `ABSPATH`, así que esa carpeta de arriba nunca se recorre); `wp-admin`,
`wp-includes`, la carpeta de wp-content, plugins, mu-plugins, temas y medios de este sitio, lo que está dentro de ellas y
las carpetas que llevan a ellas (un sitio con wp-content en `app/wp-content` sigue entero aunque `app/` tuviera un
wp-config.php); un enlace simbólico (el respaldo sigue negándose a omitirlo sin avisar); y un `wp-config.php` que no
configura nada (una nota o una copia vacía). La duda se resuelve incluyendo: incluir de más sólo pesa, excluir de más
dejaría fuera archivos del sitio. Una carpeta que contiene otro sitio (`clientes/` con `clientes/2024/sitio/`) no es un
sitio: entra, menos la subcarpeta del sitio.

**Dónde se aplica.** El inventario por tramos (`Digitalisimo_Backups_Packer::scan()`) no entra en esas carpetas y las
anota (se cuentan todas; se nombran hasta 200); un inventario que empezó una versión anterior sigue como empezó. Lo mismo el recorrido de un paso (`add_full_files()`) y la vía antigua
`create_site()`. Un incremental también las deja fuera (el primero después de un completo que las traía las cuenta como
borradas; restaurarlo no las toca, ver abajo). La decisión se fija al empezar el inventario: cambiar el ajuste a mitad
de un respaldo no lo parte en dos.

**Manifiesto, historial y pantalla.** El manifiesto lleva `other_sites: {count, folders}` (carpetas con barra final; las
versiones anteriores lo ignoran, y el punto reconstruido de una cadena lo conserva) y la fila del historial lo mismo
(`other_sites`). «Respaldos» lo dice bajo «Último respaldo» y en «⋯» de cada fila: «Se dejaron fuera 3 carpetas porque
son otros sitios: /tienda, /blog, /clientes/2024/sitio-viejo.»

**Ajuste.** «Ajustes → Espacio y qué se respalda → Incluir otros sitios que están dentro de esta carpeta», apagado por
omisión (`digitalisimo_backups_files`, `include_other_sites`; de toda la instalación: `sitemeta` en una red, que se
gestiona desde la red o el sitio principal). Restaurar un respaldo de otra instalación conserva el de este sitio, como
el resto de la configuración de Backups.

**Restauración.** Nunca borra esas carpetas: sólo recorre (y retira lo ajeno de) las raíces gestionadas —núcleo,
plugins, temas, mu-plugins y medios— y los archivos de código sueltos de la raíz, y una subcarpeta de la raíz que no es
ninguna de ellas no se recorre. Además, con el ajuste apagado, una entrada del respaldo que cae dentro de una carpeta que
en el destino es otra instalación (mismo criterio) no se compara ni se escribe
(`restore_other_site()`): un respaldo de antes de este cambio trae esos sitios, y escribirlos devolvería sus archivos a
otra fecha sin su base de datos. El informe final lo dice («No se tocaron 3 carpeta(s) de otros sitios que el respaldo
traía (/tienda, …)»). Una carpeta que no existe en el destino no es otro sitio, así que un desastre se recupera entero
desde un respaldo que la traía; con el ajuste prendido se restauran como siempre. El ajuste que cuenta es el de este
sitio al empezar la restauración (se anota en `plan.json` en la inspección; la configuración del respaldo sólo llega
con el cambio de tablas, después de preparar los archivos, así que es una defensa más). Para recuperar uno de esos
sitios, se restaura con su propio respaldo: prender el ajuste y restaurar el de este sitio devolvería a esa fecha
todos los sitios de la carpeta. Restaurar un
respaldo de esta misma instalación trae su configuración de Backups, también este ajuste, como siempre; la pantalla
lo enseña.

### Espacio antes de respaldar

Desde 1.0.93, antes de crear un respaldo (manual, de una automatización, antes de actualizar, por REST o
WP-CLI) se comprueba que cabe con holgura: **1,2 × lo estimado + 500 MB** libres, para que el sitio siga funcionando
después. Lo libre es lo menor entre el disco del almacén (`disk_free_space()`) y lo que el hosting diga que queda de la
cuota de la cuenta, si lo dice (filtro `digitalisimo_backups_quota_free`, en bytes; PHP no tiene una forma general de
saber la cuota). El filtro `digitalisimo_backups_backup_free_space` permite corregir la medida del disco. Dos momentos:

- al empezar (fase «preflight»): sólo la base de datos, que es lo primero que se escribe (`DATA_LENGTH` de sus tablas en
  `information_schema`, sin los índices, que el volcado no lleva; el archivo en SQLite; 0 si no se sabe);
- con el inventario de archivos terminado, antes de escribir el ZIP: los archivos que entran más el SQL ya exportado; el
  doble si se cifra (el ZIP y el DGBK conviven un momento). Un incremental cuenta el SQL y lo que creció el sitio desde el
  punto anterior (lo que cambia sin crecer no se sabe hasta compararlo): prender «Incluir otros sitios» o subir varios
  GB de medios se nota. Un empaquetado que empezó una versión anterior no se comprueba a mitad.

Si no cabe, no se escribe nada más, el área de trabajo se limpia y el trabajo falla de una vez (sin reintentos) con el
motivo en llano: «No se creó el respaldo: no cabe en el disco. Ocupará unos 5,2 GB; con la holgura para que el sitio
siga funcionando hacen falta 6,7 GB libres y quedan 3,1 GB. Libera espacio: …» (si se incluyen los otros sitios, lo
sugiere apagar). Ese texto llega también por el correo de avisos de fallos (activo por omisión). Si el servidor no deja
medir (`disk_free_space()` deshabilitado o sin respuesta) nunca se bloquea: el registro del trabajo lo anota y
«Ajustes» lo dice. La copia previa de una restauración no pasa por aquí: conserva su mínimo de 64 MB, y la restauración
tiene su propia comprobación de espacio.

**Ajustes → Espacio y qué se respalda.** Una línea con lo que ocuparían los respaldos que se guardan: el último respaldo
completo de esta instalación (no uno subido ni un incremental) por cada uno que conservan las automatizaciones activas
con copia en este servidor (las de «sólo en el remoto» no cuentan) más tres si el respaldo antes de actualizar está
prendido, frente a lo libre: «Con lo que guardas, los respaldos ocuparían unos 1,7 GB y te quedan 40,2 GB libres (7 como
el último).» Si eso, más la holgura de 500 MB, pasa de lo libre más lo que ya ocupan los respaldos del almacén, la línea
sale como aviso, entera, y termina con «No alcanza: conserva menos o libera espacio.» Las líneas de esta sección y la de
otros sitios caben en 140 caracteres (las carpetas que quepan y «…»), como el resto de la pantalla simple.

**Pruebas.** `tests/backups-other-sites.php`: O1 a O3 (otros sitios: qué sale y qué no, la opción, restaurar con un
respaldo que los dejó fuera, con uno de antes que los traía, con el ajuste prendido por el SQL a mitad y tras perder la
carpeta) y E1 a E3 (sin espacio al
empezar, con el inventario y por la cuota: no se crea, falla con el motivo y llega el correo; sin poder medir no se
bloquea; la línea de Ajustes y su formulario). Fallan con el código anterior.

### Historial: copia local y copia remota

Desde 1.0.63 una fila del historial es la del ZIP del almacén (`destination` = `local`); su copia remota va en
`transfer_destination` (el destino), `transfer` (`pending`, `ok`, `failed` o `cancelled`) y `remote` (proveedor y
referencia, que nunca salen en REST ni en la pantalla). Las filas de 1.0.59 a 1.0.61 guardaban el proveedor en
`destination` tras copiar, y las anteriores no tienen `transfer` (sin `remote`, «sin identificador»): se leen igual.
Una fila es restaurable mientras su ZIP siga en el almacén (la retención de una automatización puede borrarlo y dejar
sólo la copia remota, que hoy se descarga pero no se restaura desde aquí: ver «Pendiente»). Desde 1.0.71 la
retención borra también la copia remota que registró este sitio (`transfer` = `pruned`) y «sólo en el remoto» borra el
ZIP local a propósito tras verificar la copia remota (`local` = `remote-only`); ver «Retención en el remoto y «sólo en
el remoto»». `copies` (REST y WP-CLI)
sólo lista las copias que existen: el ZIP local y la copia remota verificada o anterior sin identificador; una copia
pendiente, fallida o cancelada sólo aparece en `transfer`. Si no queda ninguna (la copia falló y la retención borró el
ZIP), la pantalla la rotula «Sin copias: …» y la fila se elimina sin pedir nada al destino. Desde 1.0.75 la retención
local ya no deja filas así: la de una automatización y la global de los manuales, dentro de su cerrojo, retiran del
historial la fila cuyo ZIP acaban de borrar si se queda sin ninguna copia (el criterio de la puesta al día de 1.0.75,
abajo); una fila con copia remota sigue hasta que la retención remota borra esa copia (H22), y las filas de otras
automatizaciones o que no rotaron en esa pasada no se tocan.

### Puesta al día de los datos al actualizar

Desde 1.0.75. `upgrade_data()` corre una sola vez cada puesta al día de datos más nueva que la opción
`digitalisimo_backups_data_version` (con carga automática, en el mismo ámbito que el historial: en una red, el sitio
principal; desde un subsitio no hace nada) y la anota al terminarla. Se engancha a `init` al cargar el escritorio, el
cron o WP-CLI (como la migración de las credenciales), nunca en una visita al sitio, y nunca lanza. Si no puede
comprobar lo que necesita (el almacén no se resuelve, hay un diario de restauración o un trabajo en curso, el cerrojo
del historial falla) no cambia nada ni anota la versión: se reintenta en la carga siguiente. Restaurar un respaldo
anterior trae el SQL sin la marca y vuelve a correrla, lo que es inocuo porque cada paso es idempotente.

- **1.0.75 (H27 del ensayo E5).** Retira del historial, con su cerrojo, las filas «Sin copias» que dejó 1.0.71 (antes
  de H22): sin ZIP en el almacén ni un archivo o enlace con su nombre, y sin ninguna copia remota registrada (ni
  verificada, ni anterior a 1.0.59 sin identificador, ni copia o borrado remoto pendientes o fallidos). Nunca una fila
  bloqueada, una con la marca de una migración (sin ella, «Deshacer» ofrecería una migración anterior) ni la del
  archivo de un trabajo en curso. Prueba: `backups-e5-findings.php`.

### Archivos que Backups escribe fuera del almacén

En Webuzo con OpenLiteSpeed, un cron recarga cada 2 minutos el servidor web de **todos** los sitios si algún
`.htaccess` de una cuenta cambió de fecha, y una de esas recargas cortó una restauración en el laboratorio (H6). Por eso
Backups nunca reescribe un archivo que ya tiene el contenido correcto:

- `index.php` y `.htaccess` («Deny from all») **del almacén**: defensa por si alguna vez quedara bajo una ruta servida
  (no debería: el almacén se rechaza dentro de cualquier raíz pública). Se escriben sólo si faltan o dicen otra cosa,
  con temporal y `rename()`, en `0600`; el primer respaldo de un sitio crea el `.htaccess` una sola vez.
- Los archivos **del sitio** sólo los escribe la restauración (los del respaldo) y, al reubicar en otra ruta (E1), el
  bloque de WordPress del `.htaccess`, como al guardar los enlaces permanentes. La restauración compara cada archivo que
  ya existe con el del respaldo, byte a byte (nunca por el CRC, que se puede falsificar), y no reescribe ni cambia de
  fecha el que es idéntico: un `.htaccess`, un `web.config` o un `index.php` iguales quedan intactos. `wp-config.php`
  nunca se escribe.
- `ABSPATH/.maintenance` durante la restauración (no es un `.htaccess`: no hace recargar el servidor web); el del
  respaldo nunca se restaura.

Después de actualizar, comprueba en Backups que aparecen los archivos históricos y descarga uno con la acción
autenticada. Si una migración no termina, los originales permanecen en su ubicación anterior y el plugin muestra el
error: corrige permisos o configura otra carpeta privada antes de reintentar.

## Destinos remotos

Desde 1.0.62. Petición del propietario: DIGITALÍSIMO Backups sustituye a Backuply, así que ofrece **todos** sus
destinos. Lista de Backuply según su documentación del 2026-11-09 (backuply.com/docs, «Backup Locations»;
backuply.com/pricing; wordpress.org/plugins/backuply, versión 1.6.0 del 22-10-2026): local, FTP, FTPS, SFTP, WebDAV,
Google Drive, Microsoft OneDrive, Dropbox, Amazon S3, «S3 Compatible Storages» (DigitalOcean Spaces, Linode Object
Storage, Vultr Object Storage, Cloudflare R2 y Wasabi), pCloud y Backuply Cloud. Se incorporan todos menos **Backuply
Cloud**, que es el almacenamiento comercial de su empresa. Se añaden **Backblaze B2** (por su API compatible con S3, que
el propietario pidió aunque Backuply no lo nombra) y **otro compatible con S3** (MinIO, Ceph, Garage…).

### Contrato

`Digitalisimo_Backups_Destination` (`includes/destinations/class-destination.php`) es el contrato de todos los destinos:

| Operación | Qué garantiza |
| --- | --- |
| `put( $archivo )` | Sube por fragmentos a `<nombre>.part-<aleatorio>`, verifica la copia y sólo entonces la publica con el nombre final; una copia que no supera la verificación se retira del destino. Los temporales de intentos anteriores que murieron sin limpiar (SIGKILL del hosting, tiempo agotado) quedan anotados en el estado reanudable (`stale`) cuando el intento siguiente empieza otro, y se retiran al publicar, al fallar la verificación o al abandonar (H14 del ensayo E2). Devuelve el recibo del historial: `provider`, `connection`, `path`/`key`/`id`, `sha256` y `size`, nunca un secreto ni una URL firmada. |
| `get( $recibo, $archivo )` | Descarga en streaming a un archivo (memoria constante), también Google Drive y OneDrive, que hasta 1.0.60 cargaban el respaldo entero en memoria al descargarlo. |
| `size( $recibo )` | Tamaño remoto o `false` si no existe (HEAD, PROPFIND, SIZE o metadatos). |
| `delete( $recibo )` | Borra; un archivo que ya no existe no es un error. |
| `list()` | Archivos de la carpeta del destino con nombre, tamaño y recibo para `get`/`delete`: los usan sincronizar y traer un respaldo de otro sitio. |
| `ranged()`, `get_range( $recibo, $archivo, $desde, $largo )` | Descarga por fragmentos (B1b): escribe en `$archivo` los bytes desde `$desde`, como mucho `$largo`, y devuelve cuántos. Por HTTP, `Range` y una respuesta `206` exacta (`Content-Range` desde ese byte, ese largo y lo que llegó); SFTP con `fseek`. Sin rangos (FTP), sólo desde 0 y el archivo entero. |
| `verify( $recibo, $archivo )` | Descarga y compara tamaño y SHA-256, o usa una suma que el proveedor calcula sobre lo guardado (ver la tabla). |
| `test()` | «Probar conexión»: sube un archivo pequeño, lo verifica, lo descarga, lo busca al listar y lo borra. |
| `abandon()` | Al fallar o cancelarse un trabajo en «transfer», retira lo que su subida dejó a medias según su estado (multipart, temporal). El motor, con el registro de trabajos bloqueado, sólo aparta ese estado a `jobs/<uuid>/abandon.json`, sin ninguna llamada de red; el siguiente tick o el vigilante lo retira del destino fuera de ese cerrojo, con esperas de 20 s como máximo por petición y un solo intento. |

`Digitalisimo_Backups_Destinations` registra los tipos y las conexiones; `Digitalisimo_Backups_Http` hace las peticiones
(TLS verificado, cURL en streaming para subidas y descargas de archivos, la API HTTP de WordPress para los fragmentos);
la pantalla, el OAuth, «Probar conexión» y «Traer al almacén» viven en `trait-backups-destinations.php`. La fase
«transfer» del motor de trabajos sigue igual (reintentos, cancelación, `success` sólo tras verificar) y ahora pasa el
identificador del trabajo para que el estado reanudable viva en su área (`jobs/<uuid>/staging/transfer.json`, `0600`).

### Cada destino

| Destino | Subida | Verificación | Publicación | Reanudación |
| --- | --- | --- | --- | --- |
| SFTP | Por tramos (H20 del ensayo E3), con la extensión ssh2 o con el cliente incluido: cada tick sube hasta el plazo de su tramo, por bloques de 1 MiB, al temporal `<nombre>.part-<aleatorio>`, siempre desde el tamaño que el servidor ya tiene de él (una muerte no repite lo subido) | Por tramos también: compara la copia remota con el ZIP local bloque a bloque desde donde quedó (el ZIP tiene el SHA-256 registrado) y comprueba el tamaño | `rename` de SFTP | Sí: temporal, desplazamiento y lo verificado en el estado del trabajo; un bloque distinto descarta el temporal y empieza de nuevo |
| FTP/FTPS | STOR al temporal; FTPS explícito (AUTH TLS) o implícito; pasivo (EPSV/PASV, siempre al servidor de control) o activo | Descarga (RETR) y SHA-256 | RNFR/RNTO (no sobrescribe) | Sí: SIZE del temporal y APPE desde ahí |
| WebDAV | PUT del archivo entero en streaming (MKCOL crea la carpeta) | Descarga y SHA-256 | MOVE con `Overwrite: F` | No: WebDAV no define subidas por partes |
| Google Drive y OneDrive | Sesión reanudable de 8 MiB y 3,1 MiB con el nombre final (como en 1.0.47) | Descarga y SHA-256; si no coincide se borra | — | No (como antes) |
| Dropbox | `upload_session/start`, `append_v2` de 8 MiB y `finish` al temporal | `content_hash` que Dropbox calcula sobre lo guardado (documentado para comprobar la integridad) y tamaño | `move_v2` sin renombrar | Sí: sesión y desplazamiento confirmado; `incorrect_offset` sigue desde `correct_offset`; una sesión caducada (48 h) empieza de nuevo |
| Amazon S3 y compatibles | PutObject o multipart (partes iguales de 8 MiB o más, hasta 9 000) al temporal; cada petición firma el SHA-256 de su cuerpo | Descarga y SHA-256 | CopyObject (UploadPartCopy por tramos de 1 GiB si pasa de 5 GiB), tamaño comprobado y temporal borrado | Sí: identificador del multipart y partes confirmadas; `NoSuchUpload` empieza de nuevo; cancelar o fallar aborta el multipart |
| pCloud | `uploadfile` por PUT en streaming con `nopartial=1` al temporal | `checksumfile`: SHA-256 (Europa) o SHA-1 (EE. UU.) que pCloud calcula, y tamaño | `renamefile` | No |

Regiones y endpoints guiados, de la documentación de cada proveedor del 2026-11-09: las 36 regiones de Amazon S3
(docs.aws.amazon.com/general/latest/gr/s3.html), las 13 de DigitalOcean Spaces (firma con `us-east-1`, la región va en
el host), las 16 de Wasabi, Cloudflare R2 con su Account ID y su jurisdicción (predeterminada, UE o FedRAMP; firma con
`auto`), y Backblaze B2 (`s3.<región>.backblazeb2.com`), Akamai/Linode (`<región>.linodeobjects.com`) y Vultr
(`<ubicación>.vultrobjects.com`) por el endpoint que muestra su panel, del que sale la región de la firma. El estilo de
ruta es «automático» (el que recomienda el proveedor; de ruta si el bucket lleva puntos), virtual o de ruta.

### Seguridad

- TLS 1.2 o superior verificado siempre (nombre y cadena) contra las autoridades de WordPress o una **CA propia** pegada
  en la conexión (FTPS, WebDAV y «otro compatible con S3»). No verificar el certificado y usar `http://` o FTP sin cifrar
  sólo con una opción explícita que lleva su advertencia en la pantalla; sin ella, el guardado se rechaza.
- S3 sólo con Signature Version 4 y carga firmada (`x-amz-content-sha256` con el SHA-256 del cuerpo: el servicio rechaza
  una parte alterada); nunca `UNSIGNED-PAYLOAD` ni URL prefirmadas. Las firmas coinciden con las de botocore
  (`backups-destinations-protocols.php`).
- Ningún mensaje, registro ni estado lleva una cabecera de autorización, una firma, un token ni una URL con su consulta
  (`Digitalisimo_Backups_Http::redact()`); los errores sólo nombran el servidor. Los errores de credenciales, permisos,
  bucket o región son permanentes (el trabajo no los reintenta).
- FTP propio sobre sockets de PHP (no la extensión `ftp`, cuyo `ftp_ssl_connect` no verifica el certificado ni hace
  FTPS implícito): AUTH TLS antes de USER, PBSZ 0 y PROT P antes de transferir, TLS también en el canal de datos.
- SFTP con contraseña o **clave privada** (en memoria con `ssh2_auth_pubkey` o en archivos `0600` de la carpeta privada
  que se borran al momento) y huella **SHA-256** de OpenSSH (`SHA256:…`) si la extensión la calcula, además de la SHA-1
  que ya se guardaba. La extensión ssh2 elige el tipo de clave del servidor al conectar y no siempre es el de OpenSSH
  (con libssh2 en EL9, ECDSA aunque el servidor tenga ED25519), así que el campo acepta **varias huellas**, una por cada
  clave del servidor (`SHA1:…` como la muestra `ssh-keygen -l -E sha1`, hexadecimal con o sin dos puntos, o
  `SHA256:…`; también las líneas de `ssh-keygen -l` pegadas tal cual), y vale la de la clave que presente: cada una
  fija una clave, como varias líneas de `known_hosts` para el mismo servidor, y ninguna se aprende sola al conectar. Una
  huella que no coincide dice qué tipo de clave presentó el servidor y su SHA-1 (y SHA-256 si la extensión la calcula),
  con la orden `ssh-keyscan -t <tipo> -p <puerto> <servidor> | ssh-keygen -l -E sha1 -f -` para comprobarla por un canal
  independiente (H12 del ensayo E2); nada se autentica antes de comprobarla. La contraseña y la clave están atadas a la huella:
  «Probar conexión» con otra huella sin guardarla pide volver a escribirlas, y «Guardar» las vuelve a cifrar con la nueva.
- **SFTP sin la extensión ssh2** (I5, desde 1.0.71). Casi ningún hosting compartido trae ssh2, así que Backups
  incluye phpseclib 3.0.58 (MIT, PHP 5.6 o superior) y constant_time_encoding 2.8.2 en `includes/lib/`, copiados por
  `scripts/vendor-phpseclib.sh` desde commits fijados con su SHA-256 y con prefijo propio: `phpseclib3\` pasa a
  `DigitalisimoBackups\Vendor\phpseclib3\` (también en las cadenas con que arma nombres de clase) y sus constantes
  globales (`NET_SSH2_LOGGING`, colas de SFTP…) a `DIGITALISIMO_BACKUPS_NET_…`, así que el phpseclib de otro plugin, o un
  `NET_SSH2_LOGGING` que guardaría en memoria cada paquete, no lo tocan. Se carga sólo al usarse. Se eligió phpseclib en
  vez de un cliente propio porque SSH exige criptografía revisada (intercambio de claves, firmas, cifrado autenticado) y
  phpseclib es la implementación en PHP puro mantenida y auditada; usa OpenSSL y libsodium de PHP si están.
  - **Algoritmos y reconexión** (revisión H1 y P3). phpseclib reconecta solo y repite el login cuando el primer paquete
    cifrado con arcfour256, aes192-ctr o aes256-ctr trae un largo inválido, y esa conexión nueva no comprobaba la clave
    del servidor: un atacante en medio que volteaba un bit recibía la contraseña o el respaldo (reproducido con dos sshd
    reales). Ahora el cliente incluido sólo negocia AES-GCM, ChaCha20-Poly1305 y aes128-ctr (con MAC SHA-2 o SHA-1, sin
    hmac-md5 ni los de 96 bits), intercambios sin diffie-hellman-group1-sha1 y firmas sin ssh-dss; la reconexión
    automática queda desactivada antes del login; y la clave del servidor se compara con la fijada tras el login, antes
    de cada operación y cada MiB transferido, y tras un nuevo intercambio de claves se valida otra vez su firma. Si
    cambió, se corta sin enviar nada más. Un servidor que sólo ofrece algoritmos heredados no conecta con el cliente
    incluido: el mensaje dice cuáles habilitar o que se use la extensión ssh2.
  - **La clave nunca va sin cifrar al disco** (revisión H6). Con la extensión ssh2, la clave privada sólo va a libssh2
    en memoria (`ssh2_auth_pubkey`); si la extensión sólo autentica desde un archivo, el motor automático usa el cliente
    incluido, salvo que la clave guardada siga cifrada con su frase (como se guardaba antes de esta versión): entonces
    el archivo temporal (`0600`, borrado al momento) sólo lleva el texto cifrado y la frase va aparte. El motor «ssh2»
    forzado con una clave sin frase se niega con un mensaje claro.
  - **Al guardar** (revisiones H7 y H8): una frase equivocada se rechaza aunque se pegue también la clave pública; un
    `.ppk` de PuTTY siempre se convierte (libssh2 no lo lee) y, sin la copia de phpseclib usable, se pide exportarlo como
    clave OpenSSH. Sólo una clave sin frase, con su clave pública, que el cliente incluido no sepa leer se guarda tal cual.
  - **Sin OpenSSL** (revisión P2): phpseclib cifraría en PHP puro, a unos 0,1 MiB/s (8 MiB tardan 71 s). Entonces la
    pantalla de SFTP lo avisa y el cliente incluido no sube ni descarga respaldos de más de 8 MiB; las operaciones
    pequeñas («Probar conexión», listar, borrar) siguen.
  - **Borrar** (revisión P1): sólo «no existe» (`SSH_FX_NO_SUCH_FILE`) cuenta como ya borrado; un permiso denegado es un
    error aunque `stat` tampoco vea el archivo.
  - **Falla cerrado** (segunda revisión, N3): la reconexión automática y la comprobación de la clave dependen de cuatro
    propiedades privadas de la clase `SSH2` de la copia fijada (`bad_key_size_fix`, `server_public_host_key`,
    `exchange_hash`, `signature_validated`). Si falta alguna (otra versión de phpseclib), el cliente incluido no conecta
    y lo dice; `scripts/vendor-phpseclib.sh` también lo comprueba al generar la copia.
  - **Subida por tramos, verificación y publicación** (H20; segunda revisión N1 y N2). Al terminar la subida, la fecha
    del temporal pasa a una marca propia (en el pasado y al azar) y se anota con su tamaño: cada tramo de la verificación
    y el renombre final comprueban que siguen iguales, así que una escritura en la zona ya verificada (otro proceso con la
    misma cuenta, un fallo del almacenamiento) descarta la copia y la sube de nuevo. Además, el SHA-256 de todo lo leído
    de la copia remota se acumula entre tramos y se compara con el del ZIP antes de publicar (en PHP 7.4, que no puede
    guardar el contexto del hash, sólo cuando la verificación cabe en un tramo; los bloques se comparan siempre uno a
    uno). Tras publicar, el respaldo recibe la **fecha de ahora** (revisión R1: con la marca, de hace más de un año, una
    limpieza del servidor por antigüedad como `find -mtime +30 -delete` lo habría borrado). Si el proceso muere justo
    después del renombre, la llamada siguiente encuentra el archivo final con el tamaño del ZIP, lo **verifica entero
    por su contenido**, por tramos, y lo da por publicado, sin volver a subir ni chocar con él. Un archivo final ajeno
    (otro tamaño u otro contenido, o uno que ya estaba con ese nombre) termina en un error permanente que lo dice, sin
    tocarlo ni repetir la subida.
- **Límites declarados de SFTP y de la retención remota** (segunda revisión):
  - **N4, del lado seguro.** La identidad de la instalación incluye la URL entera del sitio: al cambiar de dominio, de
    `http` a `https`, de `www` a sin `www`, de ruta del hosting o al migrar con el propio plugin, las filas anteriores
    pasan a «de otra instalación» y su copia remota ya no se rota sola (se borra con «Eliminar»). Nunca borra de más.
  - **N6.** El borrado remoto va dentro del cerrojo del historial (es lo que cierra H2): «Bloquear», «Eliminar» y las
    demás escrituras del historial pueden esperar hasta 20 s por cada borrado (como mucho 5 por tick); la cola no se
    bloquea, porque el tick ya tiene el cerrojo de operaciones.
  - **N7.** La identidad usa `home_url()`, que se puede filtrar: con un `WP_HOME` que dependa de la petición o un plugin
    multilingüe que lo filtre, las filas pueden quedar «de otra instalación» según la petición (lado seguro, como N4).
  - **N5, informativo.** En PHP 7.4, entre unas 70 y 180 llamadas seguidas a `put()` con el cliente incluido en un mismo
    proceso agotan 64 MB (las pruebas de tramos de la revisión, en `SFTP.php`; un error fatal, sin pérdida: el estado
    reanudable sigue); en 8.2 y 8.5 no. En la web cada tick hace una sola llamada y WP-CLI hace la fase en una sola
    llamada sin plazo, así que no ocurre en el uso normal.
  - **N1 residual.** La marca detecta cualquier escritura en el temporal mientras se verifica, salvo la de alguien que
    escriba y vuelva a poner la misma fecha (con permiso de escritura en esa carpeta, que también podría alterar el
    respaldo ya publicado). Si el servidor no deja cambiar fechas, la marca es la fecha que tenga el temporal y una
    escritura en el mismo segundo no se notaría.
  - **N8.** Un servidor que sólo ofrece `aes192-ctr`/`aes256-ctr`, con la extensión ssh2 sin `ssh2_auth_pubkey`, no tiene
    camino para autenticar con clave privada: el cliente incluido rechaza esos cifrados (H1) y la extensión no recibe una
    clave sin cifrar en un archivo (H6). Funcionan la contraseña con ssh2 o habilitar `aes128-ctr` o AES-GCM en el
    servidor; los mensajes lo dicen.
  - **Motor** (campo de la conexión): «Automático» usa la extensión si está y puede con la conexión (una clave privada
    con su clave pública; alguna huella SHA-1 o una extensión que calcule SHA-256) y si no, el cliente incluido;
    también se puede forzar uno. Las conexiones guardadas siguen igual: con la extensión, el mismo camino de siempre.
  - **Huella**: el cliente incluido calcula SHA-256 (la que muestra OpenSSH) y SHA-1 de la clave que presenta el
    servidor después de validar la firma del intercambio con ella, y la compara antes de enviar ninguna credencial. Si
    la clave negociada no es una de las fijadas, prueba los demás tipos de clave del servidor (ED25519, ECDSA, RSA,
    DSA), cada uno en una conexión nueva limitada a ese tipo: vale cualquier clave fijada, como varias líneas de
    `known_hosts`, y una huella SHA-1 guardada para la clave que negociaba libssh2 sigue sirviendo. Si ninguna coincide,
    el error lista cada clave que presentó con su SHA-256 y su SHA-1.
  - **Clave privada**: OpenSSH, PEM (PKCS#1 o PKCS#8) o PuTTY, también protegida con frase. Abrir una clave con frase en
    PHP puro cuesta segundos (bcrypt_pbkdf de OpenSSH: 5 s en PHP 8.2 y 10 s en 7.4 en la PC de pruebas), así que se
    abre una vez al guardar y queda sin frase **dentro del almacén cifrado de S4**, que ya guardaba la frase junto a
    ella (quien abriera el almacén tendría las dos); la frase equivocada se rechaza al guardar sin cambiar nada. Si falta
    la clave pública, se calcula de la privada. Una clave guardada con su frase antes de esta versión se abre al
    conectar. Los mensajes nunca muestran la clave.
- Lo que decide adónde van los bytes se valida **al usarse**, no sólo al guardar: el bucket (3 a 63 caracteres,
  minúsculas, números, puntos, guiones y guion bajo; nunca `/`, `@`, `:` ni una IP), el estilo de ruta, el endpoint de
  «otro compatible» (sin ruta, consulta ni credenciales) y la región de la firma. Un dato guardado que no lo cumpla hace
  fallar el trabajo de forma permanente sin ninguna petición: una escritura directa en la base no convierte el bucket en
  otro host.
- Ningún CR, LF ni NUL llega a un protocolo de texto: el cliente FTP rechaza cualquier comando que los lleve, y las
  carpetas y nombres los rechazan antes. Un recibo del historial sólo se usa dentro de **la carpeta de su conexión**:
  ruta dentro de la carpeta y sin `..` (SFTP, FTP, WebDAV, Dropbox, que además opera siempre por esa ruta y nunca por un
  id suelto), clave dentro del bucket y el prefijo de la conexión (S3), o archivo cuya carpeta padre es la de la conexión
  (pCloud por `stat`, OneDrive por `parentReference`). Google Drive pide el alcance `drive.file`, que ya sólo ve los
  archivos que creó la app. Un recibo ajeno falla sin llamar al destino.
- Al **servicio de metadatos de la nube** (`169.254.169.254`, `169.254.170.2`, `fd00:ec2::254`, `100.100.100.200`,
  `metadata.google.internal`…) no se envía nada: `Digitalisimo_Backups_Http` lo rechaza también desde un dato guardado,
  guardar una conexión que apunte ahí se rechaza y «Probar conexión» no se conecta.

### Credenciales y conexiones

Los secretos nuevos (clave privada y su frase de SFTP, contraseñas de FTP y WebDAV, Secret keys de S3, refresh token de
Dropbox, Client secret y token de pCloud) van al almacén cifrado de S4, guardados tal como se escriben, y su dato
adicional los ata a **todo lo que decide adónde van los bytes** de su conexión: servidor, puerto, usuario, cifrado, CA,
verificación TLS, carpeta y modo pasivo (FTP); URL, usuario, opciones TLS, `http://` y carpeta (WebDAV); Access key,
región, bucket, estilo de ruta y carpeta (Amazon S3); Access key, proveedor, endpoint, región de firma, región de
DigitalOcean o Wasabi, cuenta y jurisdicción de R2, opciones TLS, bucket, estilo y carpeta (S3 compatible); App key y
carpeta (Dropbox); Client ID, región y carpeta (pCloud). Así una escritura directa en la base de datos que cambie el
servidor, el bucket, la carpeta, desactive TLS o cambie la CA no desvía el secreto: deja de abrirse y pide volver a
escribirlo. SFTP, Google Drive y OneDrive conservan el contexto de 1.0.61 (host, puerto, usuario y huella; Client ID)
para que sus secretos sigan abriéndose al actualizar: su carpeta no está atada, pero cambiarla no cambia de servidor ni
de cuenta.

Los cinco campos que ya existían en 1.0.61 siguen en `digitalisimo_backups_credentials`; los nuevos y los de las
conexiones adicionales van en `digitalisimo_backups_credentials_more` (mismo formato, misma clave, misma ubicación,
también en el SQL de cada respaldo). 1.0.61 sólo reescribe la primera, así que volver a ella no borra los secretos nuevos.

Además de la conexión principal de cada tipo, se pueden crear **conexiones adicionales con nombre** del mismo tipo
(«Añadir otra conexión»): sus valores no secretos viven en `digitalisimo_backups_connections` y sus secretos en el
almacén con el campo `<id>/<clave>` (atados a esa conexión). Cada una es un destino propio en «Crear respaldo», las
automatizaciones, el historial, REST y WP-CLI. Borrar una conexión retira sus secretos; no se puede borrar la que es
destino predeterminado o de una automatización. Las conexiones adicionales sólo se guardan cifradas (sin AUTH_KEY y
SECURE_AUTH_KEY propias se rechazan; la principal sigue guardándose sin cifrar con aviso, la decisión de S4).

Así, dos SFTP (o dos S3, dos FTP…) conviven: la principal del tipo y las que se añadan con su nombre, cada una con sus
credenciales cifradas y atadas a ella, y el trabajo, la automatización y el recibo del historial nombran la conexión, no
el tipo (I7 frente a Backuply). Las conexiones existentes no cambian de identificador al actualizar. Desde
1.0.71 se retira el catálogo «Servidores creados» de versiones anteriores (`digitalisimo_backups_servers`, con
«Editar» y «Eliminar» deshabilitados): su fila `legacy-ftp` sólo copiaba la conexión SFTP principal, que sigue en los
ajustes, y cualquier otra entrada con un tipo de destino pasa a ser una conexión con nombre (sin datos, «incompleta»
hasta completarla), al abrir «Servidores» o al listar los destinos por REST o WP-CLI.

### Retención en el remoto y «sólo en el remoto»

Desde 1.0.71 (B6 e I4 frente a Backuply; `trait-backups-remote-retention.php`).

- **Qué borra la retención.** La de una automatización («Conservar N», respaldos o, en una incremental, cadenas enteras)
  retira sus respaldos más antiguos; la global
  («Conservar» de los ajustes, para los manuales) retira los ZIP locales de los manuales (desde la rama
  `backups/retain-chains`, nunca los de una automatización) y, en el remoto, las copias de los
  respaldos manuales más allá de los N más recientes con copia remota (nunca las de una automatización, que tiene su
  propia retención). De cada respaldo retirado se borra el ZIP local y, si la tiene, su copia remota.
- **Qué nunca borra.** Una copia remota que no registró **esta instalación**: sólo se borra la de una fila creada aquí
  por el motor de trabajos (`job`), de origen distinto de `imported`, con la copia verificada (`transfer` = `ok`) y su
  recibo, con los dos SHA-256 (el de la fila y el del recibo) presentes e iguales, y con la **identidad de esta
  instalación**. Nunca se lista el destino para decidir qué borrar: sólo se usa el recibo, que cada destino confina a la
  carpeta de su conexión. Un respaldo bloqueado no se toca, tampoco si se bloquea después de anotarlo o mientras se
  prepara su borrado. Una copia anterior a 1.0.59 sin identificador no se puede borrar desde aquí.
- **Identidad de la instalación** (revisión H3). Cada fila nueva lleva `installation`: el SHA-256 de un identificador
  aleatorio que vive en el almacén privado (`.installation-id`, `0600`, fuera de la raíz web y de la base de datos), de
  la raíz de WordPress y de la URL del sitio, y la URL a la vista. Un clon de staging, una copia de la base de datos o el
  mismo sitio en otra carpeta u otro dominio dan otra identidad: sus filas, que llegan con la base, nunca borran en el
  remoto, y la retención las marca (`remote_foreign`: `other`; «la fila es de otra instalación»). Las filas sin identidad
  (anteriores a esta versión o que vinieron de fuera) tampoco (`unknown`): su copia remota se borra con «Eliminar». Las
  filas que entren de fuera (la sincronización de un destino de R1, la importación de Backuply de R4, una subida) se
  registran con `Digitalisimo_Backups::imported_row_fields()` en el `$extra` de `remember()`: `origin` = `imported` y
  sin identidad, así que su copia remota nunca se rota sola. REST y WP-CLI dicen `remote_retention` = `foreign`.
- **Cómo.** Con el cerrojo del historial, la retención sólo anota la copia (`remote_prune` pendiente); el borrado
  ocurre después, en el mismo tick que terminó el respaldo, en los siguientes y en el vigilante horario, siempre con el
  cerrojo de operaciones (revisión H5: nunca mientras «Traer al almacén», una restauración u otra operación usa el
  almacén, ni si un trabajo activo usa ese respaldo; si su ZIP volvió al almacén con «Traer al almacén», no se borra la
  copia remota y decide la siguiente retención), con esperas de 20 s como máximo por petición y sólo mientras le
  quede tiempo a la petición. Cada fila se vuelve a leer por separado: primero se prepara la conexión (token, sesión),
  y después, **con el cerrojo del historial**, se comprueba otra vez que no está bloqueada, que sigue siendo propia y con
  el mismo recibo, y sólo entonces se borra y se anota (revisión H2): un «Bloquear» que llega mientras tanto o se aplica
  antes (y no se borra nada) o espera a que termine ese único borrado. Confirmado por el
  destino, la fila queda «la retención borró la copia en …» (`transfer` = `pruned`, sin recibo) y «Eliminar» sólo
  quita la fila. Si el ZIP ya no estaba en el almacén («sólo en el remoto», o retirado por la retención local), la fila
  se queda sin ninguna copia y la retención la retira del historial (H22 del ensayo E4: antes quedaba para siempre como
  «Sin copias» y, con una automatización diaria, el historial crecía sin fin). Las que 1.0.71 ya había dejado así salen
  una sola vez al actualizar a 1.0.75 (H27 del ensayo E5; ver «Puesta al día de los datos al actualizar»), y desde
  1.0.75 la retención local tampoco deja filas sin copias (ver «Historial: copia local y copia remota»). Un fallo pasajero se reintenta con esperas de 5 min a 6 h (la fila dice «la retención la borrará
  (reintento N: motivo)»); uno permanente (conexión eliminada, credenciales que no se abren) queda «la retención no pudo
  borrarla: …» y vuelve a intentarse con la siguiente retención; mientras, «Eliminar» sigue sirviendo. REST y WP-CLI lo
  informan en `remote_retention` y `remote_retention_error`.
- **«Sólo en el remoto».** Casilla del respaldo manual (también `remote_only` en `POST /backups` y `--remote-only` en
  `wp digitalisimo-backups create`) y de cada automatización (`remote_only` en `GET /automations`). Con destino remoto,
  el ZIP local se borra en la fase «prune», en cuanto la copia remota está verificada y registrada; si la copia falla, el
  ZIP se conserva, y con destino local no aplica. La fila dice «sólo en el remoto (restaurar exige traerla al almacén)»
  (`remote_only` en REST y WP-CLI) y no es restaurable hasta traerla: «Traer al almacén», `POST /backups/<archivo>/fetch`
  o `wp digitalisimo-backups fetch`, que la descargan en streaming y comprueban su SHA-256. La pantalla lo advierte junto
  a la casilla: si el destino falla o se pierde, no queda copia en este servidor.

### Pantalla

«Destinos» (hasta 1.0.73, «Servidores») lista las conexiones con su estado (lista, incompleta, vuelve a escribir sus
credenciales); desde 1.0.74 el formulario sólo aparece al pedirlo (ver «Pantalla»). Pinta para el tipo elegido sólo sus campos, con desplegables donde hay opciones (región, proveedor, estilo de ruta, cifrado FTP,
modo pasivo, clase de almacenamiento, autenticación SFTP) y los campos que dependen de otra opción, y tiene en cada tipo
«Probar conexión» (por AJAX con lo escrito, sin guardarlo; sin JavaScript, el mismo botón por admin-post: el formulario
lleva `action=…save`, que PHP antepone al de `formaction`, y por eso guardaba hasta H13 del ensayo E2; ahora el botón
pulsado decide y sólo prueba) y, en los de
OAuth, «Conectar». Dropbox se conecta con **PKCE** (S256, `token_access_type=offline`, sin App secret: la app de
Dropbox con «Allow public clients»); pCloud con su código y la región que indica al volver (sólo `api.pcloud.com` o
`eapi.pcloud.com`). Corrección: la vuelta del proveedor no trae `provider` en la URL (Google, Microsoft, Dropbox y
pCloud sólo devuelven `code` y `state`), así que el tipo y la conexión salen del estado guardado; hasta ahora esa vuelta
respondía «Proveedor no válido». En el historial, una copia remota cuyo archivo ya no está en el almacén tiene **«Traer
al almacén»**: la descarga en streaming, la compara con el SHA-256 registrado y la deja en el almacén privado para
restaurarla (también con `service_fetch()`, la misma pieza para REST y WP-CLI). «Descargar» de una copia remota pasa por
el mismo temporal verificado, que se borra también cuando la descarga falla.

- **«Conectar» de una conexión adicional.** «Añadir otra conexión» no ofrece «Conectar» (sin identificador conectaría la
  principal y su token cambiaría de cuenta en silencio): al crearla, la pantalla abre su edición con el aviso «Ahora usa
  «Conectar …» en esta conexión», y ahí el enlace lleva su identificador y el token vuelve a ella.
- **El estado OAuth pendiente** (estado aleatorio, tipo, conexión y el verificador PKCE de Dropbox) vive en la fila
  `digitalisimo_backups_vault_oauth_<usuario>`, que ningún respaldo exporta, caduca a los 15 minutos y se borra al usarse.
- **«Probar conexión» con lo escrito** usa un secreto vacío como el guardado, pero nunca hacia otro servidor: si cambió
  un dato al que está atado (servidor, puerto, usuario, URL, endpoint, bucket, huella, opciones TLS…) pide volver a
  escribirlo; cambiar sólo la carpeta no lo pide. Avisa en el mismo mensaje (también por AJAX, en `warning`) cuando el
  servidor es este mismo equipo (loopback), una red privada (10/8, 172.16/12, 192.168/16, 100.64/10, `fc00::/7`), o una
  dirección de enlace local, también si su nombre se resuelve ahí; el servicio de metadatos de la nube se rechaza.
- **Una conexión borrada.** No se borra con un respaldo en curso hacia ella. Al borrarla, el aviso cuenta las filas del
  historial que tienen ahí su copia: siguen en el destino, pero «Traer al almacén» y «Descargar» explican que la conexión
  ya no existe, y «Eliminar» quita sólo la fila, sin ninguna llamada al destino, con el aviso de que la copia remota no
  se tocó.

### Respaldos en los destinos remotos

Desde 1.0.69 (B1b, B2 e I13 de BRECHAS) un destino remoto sirve también para restaurar, y para migrar o
recuperar un sitio desde los respaldos que otro sitio dejó en el mismo destino (el camino de Backuply).

- **Listar y sincronizar.** El `list()` del contrato, sin descargar nada. Sólo cuentan los nombres de un respaldo de
  DIGITALÍSIMO (`digitalisimo-*.zip|dgbk`, `safety-before-restore-*.zip`): ni los temporales `.part-`, ni la prueba de
  conexión, ni otros archivos. De cada uno: tamaño, el sitio y la fecha que dice el nombre
  (`digitalisimo-backup-<sitio>-<AAAAMMDD>-<HHMMSS>-<id>`, una pista que nunca da confianza) y si este sitio lo registró
  (`registered`: una fila del historial con su SHA-256 y su copia remota en esa conexión) o es `importable`.
  Sincronizar guarda un índice (`digitalisimo_backups_remote_index`, de la red en Multisite) destino a destino, con el
  tiempo que le queda a la petición: ningún listado espera más, y los destinos que ya no caben quedan en `pending`. Un
  destino que no responde conserva su lista anterior con el error. Al leer el índice, `local` y `registered` se
  recalculan. El índice no guarda rutas, recibos ni secretos: traer un archivo vuelve a listar el destino y lo busca por
  su nombre.
- **Traer al almacén: el trabajo `fetch`** (`Digitalisimo_Backups_Fetch_Job`, registrado en el motor de trabajos con
  `register_kind()`, el punto de extensión que también usa la migración). Fases:
  1. `preflight`: la conexión y sus credenciales, la copia remota (la de la fila del historial o la que lista el
     destino ahora), el tamaño y el espacio libre (el doble para un `.dgbk`, que se descifra al comprobarlo);
  2. `receive`: fragmentos con `get_range()` al área privada del trabajo (`jobs/<uuid>/staging/remote.part`, `0600`);
     cada uno llega a un archivo aparte y sólo se anexa si es exactamente el pedido; el siguiente empieza en el tamaño de
     lo que ya está en disco. Cada petición espera como mucho lo que le queda al tramo y nunca escribe más de lo pedido
     (desde el byte 0, como mucho el tamaño listado). `receive.json` guarda dónde empezó el tramo y el fragmento vigente:
     si el proceso muere con bytes nuevos en disco, el motor no le cuenta un intento (`advanced()` en
     `Digitalisimo_Backups_Jobs::interrupted()`) y el tramo siguiente usa la mitad del fragmento. Un corte que devuelve
     la fase con avance espera 5 s sin gastar un intento; sin avance, cuenta uno (cinco). El tamaño se adapta al tramo:
     la mitad si uno tardó más de 8 s o se cortó, el doble si tardó menos de 2 s, entre 64 KiB y cuatro veces el valor
     del filtro `digitalisimo_backups_fetch_chunk` (8 MiB, así que hasta 32 MiB);
  3. `examine`: tamaño y SHA-256. Uno de este sitio, contra el SHA-256 del historial; uno importable (también el de una
     fila sin SHA-256) pasa además la validación de archivos no confiables de la subida (B3), que es la de `verify`. Lo
     que no es un respaldo válido falla sin reintentos y se borra; lo que impide comprobarlo (espacio, el servidor) se
     reintenta. El contenedor (ZIP o DGBK) sale del contenido, nunca del nombre;
  4. `place`: `rename()` al almacén con el cerrojo corto: con el nombre de su fila (también sobre una copia local
     dañada), o como «sin registro» con su nombre si está libre (`upload_final_name()`, nunca el de una fila del
     historial) y la extensión de su contenido. Si ese mismo contenido (tamaño y SHA-256) ya está en el almacén, no se
     guarda otra copia (`deduplicated`). El nombre elegido se anota antes del `rename()` (`place.json`): si el proceso
     muere justo después, el reintento lo reconoce por su SHA-256 y no lo descarga otra vez.

  Al fallar o cancelarse se retira lo descargado. No avisa por correo: lo pide alguien que espera el resultado. En la
  web, cada petición avanza lo que cabe en su tiempo y la cola sigue; WP-CLI espera a que termine. Lo traído «sin
  registro» queda anotado (`digitalisimo_backups_fetched`) y el vigilante horario lo borra a los 7 días si nadie lo
  registró ni lo restaura en ese momento (filtro `digitalisimo_backups_fetched_keep_days`); sigue en el destino.
- **Restaurar.** Lo traído se restaura como cualquier archivo del almacén, con la restauración por pasos: uno de este
  sitio con `RESTAURAR`; uno de otro sitio, «sin registro», con `RESTAURAR SIN FIRMA` salvo firma válida de una clave
  de este sitio, y su inspección completa vuelve a hacerse por tramos antes de la copia previa.
  `wp digitalisimo-backups restore <nombre> --from=<destino>` trae siempre del destino (nunca reutiliza otro archivo
  del almacén con ese nombre) y restaura lo traído.

Límites: la validación de un archivo importable es un paso (como al cerrar una subida): con 30 s y un archivo de varios
cientos de MB, WP-CLI o el cron del sistema. FTP no lee por rangos: descarga entero en un paso. Lo descargado no
sobrevive a un fallo definitivo del trabajo. Traer otra vez un respaldo «sin registro» lo vuelve a descargar (sólo al
final se sabe que es el mismo y no se guarda dos veces). El sitio de origen sale del nombre; un `manifest.json` lateral
junto a cada ZIP, firmado, lo diría (con la fecha y el SHA-256) sin descargarlo.

### Ensayos

- Servidores simulados fieles a cada API (`backups-destinations.php`): el contrato completo en los ocho tipos, fallos
  de verificación, reanudación de S3 (sólo las partes pendientes) y de Dropbox (`incorrect_offset`), 200 con `<Error>`,
  `NoSuchUpload`, abandono, orden FTPS, implícito, pasivo a la IP privada, APPE, `Overwrite: F`, pCloud por región.
- Con el motor real (`backups-destinations-screen.php`): guardado cifrado de todos los tipos, ningún secreto en el SQL
  de un respaldo, pantalla guiada, conexiones adicionales usadas por un trabajo, OAuth con PKCE, «Probar conexión»,
  transferencia S3 interrumpida que el reintento completa subiendo sólo las partes que faltaban, cancelación que aborta
  el multipart, «Traer al almacén» y descarga verificadas, y red con el almacén en `sitemeta`.
- Revisión de 1.0.62 (las mismas dos pruebas; cada caso falla con el código revisado, `4c1ade71`): bucket, estilo y
  endpoint desviados desde la base sin ninguna petición y atados al AAD (también en una conexión adicional); CR/LF y
  NUL rechazados por el cliente FTP; recibos fuera de su carpeta o bucket rechazados sin llamar a S3, FTP, WebDAV,
  Dropbox, pCloud, OneDrive ni SFTP; clasificación de direcciones internas y nada al servicio de metadatos; «Conectar»
  de una conexión nueva; el verificador PKCE fuera del SQL; cancelar sin ninguna llamada de red con el registro de
  trabajos bloqueado; la prueba que no envía la contraseña guardada a otro servidor; filas de una conexión borrada;
  «Traer al almacén» con alcance de red y cerrojo; y los secretos nuevos a salvo de una escritura de 1.0.61.
- Servidores reales (`backups-destinations-live.php`, se omite sin ellos): MinIO RELEASE.2025-09-07 (S3 compatible),
  pyftpdlib 2.2.0 (FTPS explícito) y wsgidav 4.4.0 (WebDAV sobre HTTPS), con TLS verificado por una CA de prueba y
  rechazado sin ella.
- Playground (`tests/playground/backups-destinations.sh`, WordPress 7.1.4 sobre PHP 8.5.10 con cURL 7.69.1, 386 s):
  en un sitio individual, las conexiones de MinIO y FTPS se guardaron por «Servidores» y la de WebDAV como conexión
  adicional, sin ningún secreto en claro en `wp_options`; «Probar conexión» por admin-post pasó en las tres; un respaldo
  real de 36 MB hacia cada una terminó en «success» después de «transfer», con el recibo verificado en el historial y el
  destino listándolo sin temporales; con la copia local borrada, «Traer al almacén» la devolvió verificada por SHA-256,
  la descarga al navegador fue el mismo archivo y la restauración por admin-post devolvió el sitio al respaldo; «Eliminar»
  la borró también del destino (S3 91 s, FTPS 44 s, WebDAV 94 s). En una red, lo mismo con MinIO desde la
  administración de red (84 s). Sobre el mismo código se repitió `tests/playground/backups-security.sh` (los tres
  modos, S9 incluido) sin ningún fallo. Con las correcciones de la revisión de 1.0.62 se repitió entero (342 s: sitio
  individual 232 s, red 110 s), con «Probar conexión» avisando de que el servidor de prueba es loopback y el resto igual.

Para probar con cuentas reales (Amazon S3, Backblaze B2, Cloudflare R2, Wasabi, DigitalOcean, Akamai, Vultr, Dropbox,
Google Drive, OneDrive y pCloud): crear la cuenta y la clave como indica «Cómo obtener…» en la pantalla, guardar la
conexión, «Probar conexión», y crear un respaldo hacia ella; la prueba en vivo admite cualquier S3 compatible con
`DIGI_LIVE_S3`.

Volver a 1.0.61 desde `rollback/`: los secretos nuevos y las conexiones adicionales sobreviven (1.0.61 no conoce
`digitalisimo_backups_credentials_more` ni `digitalisimo_backups_connections` y no los toca), pero su «Guardar
conexiones» reescribe `digitalisimo_backups_settings` sin los datos no secretos de los destinos nuevos y sus
automatizaciones convierten en Local los destinos que no conoce. Al volver a actualizar, esos destinos piden sus datos;
al escribirlos iguales que antes, sus secretos vuelven a abrirse (su AAD los ata a esos mismos datos).

Un recibo de antes de cambiar la carpeta de una conexión (o con una carpeta que WordPress no puede confirmar) ya no se
trae, descarga ni borra desde WordPress: la copia sigue en el destino.

Límites declarados: FTPS no reutiliza la sesión TLS en el canal de datos (PHP no lo permite): un servidor que lo exige
(vsftpd con `require_ssl_reuse=YES`, ProFTPD sin `NoSessionReuseRequired`) rechaza la transferencia y hay que
desactivar esa opción para la cuenta. SFTP, WebDAV, pCloud, Google Drive y OneDrive repiten la subida entera tras un
corte (SFTP por desplazamiento y las sesiones de Google y OneDrive quedan para T3). La verificación de S3, FTP, WebDAV,
SFTP, Google Drive y OneDrive descarga la copia: en S3 cuesta tráfico de salida. Sin cURL, WebDAV y pCloud no suben en
streaming un archivo de más de 32 MB. Dropbox necesita la Redirect URI exacta de cada sitio en la app (o una app por
sitio). Las regiones de Akamai/Linode y Vultr se firman con la primera etiqueta del endpoint (Ceph no comprueba la
región), sin ensayo con cuenta real. Un servidor FTPS implícito sólo se probó con el servidor simulado (pyftpdlib no lo
ofrece). La pantalla de restauración (rama de restauración en otro dominio) sigue listando sólo las filas locales: un
respaldo traído de un remoto se restaura por REST, WP-CLI o el caso de uso; añadir esas filas a la lista es una línea en
`restore_panel()` que se deja a esa rama.

## Cifrado, firma y archivos no confiables

Desde 1.0.59. Qué se promete y qué no:

- El cifrado protege las copias **fuera del servidor** (todos los destinos remotos y las descargas). No protege de quien
  ya controla el servidor: quien lee `wp-config.php` y la base de datos también lee la clave.
- La firma detecta cualquier cambio en un respaldo hecho con una clave que el sitio o el administrador conocen. La
  validación garantiza que un archivo no salga de la raíz de WordPress ni de sus tablas, que no agote el disco y que
  no traiga entradas ocultas. **No** garantiza que su contenido sea benigno: restaurarlo instala su código y sus datos.
- Sin la clave, un respaldo cifrado no se puede restaurar. Nadie puede recuperarlo, tampoco DIGITALÍSIMO.
- Las credenciales de los destinos viajan en cada respaldo, cifradas (ver «Credenciales de los destinos»): la base de
  datos y su SQL ya no las revelan, pero quien tiene también `wp-config.php` sí puede abrirlas.

### La clave

Hay dos formas, y la constante manda si existen las dos (las claves del llavero siguen sirviendo para restaurar):

1. **Frase** en Backups → Seguridad (de 16 a 1024 caracteres). La frase no se guarda: se deriva la clave con
   PBKDF2-SHA256 (600 000 iteraciones y un salt de 16 bytes) y se guarda envuelta (secretbox) con una clave que sale de
   `AUTH_KEY` y `SECURE_AUTH_KEY`. Sin esas dos constantes propias en `wp-config.php` no se puede guardar una frase.
2. **Constante** en `wp-config.php`, base64 de 32 bytes. Con ella el cifrado es obligatorio, porque cada respaldo
   lleva el propio `wp-config.php`:

   ```bash
   php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
   ```

   ```php
   define( 'DIGITALISIMO_BACKUPS_KEY', 'pega-aquí-el-resultado' );
   ```

   Una constante mal formada no se muestra nunca: la pestaña dice «inválida» y los respaldos fallan hasta corregirla.

Guarda la frase o la constante **fuera del sitio**. Cambiar la frase retira la clave anterior sin borrarla; «Quitar del
llavero» (con la confirmación `QUITAR`) es aparte y muestra cuántos respaldos del historial dependen de cada clave. Si
cambian `AUTH_KEY` o `SECURE_AUTH_KEY`, la entrada queda en «Vuelve a escribir la frase» y, mientras tanto, los
respaldos con cifrado activo fallan: nunca salen en claro. El llavero vive en `digitalisimo_backups_vault_keyring` (de
red en Multisite) y las opciones `digitalisimo_backups_vault_*` no entran en ningún respaldo; una restauración une los
llaveros por huella y nunca deja la configuración más débil que antes, también si el proceso muere a mitad: el diario
`.restore-journal.json` del almacén (sin la frase, la clave ni su envoltura) devuelve cada clave pidiendo la frase. Límite declarado: si vuelves a 1.0.58 desde
`rollback/` y restauras con ella, esa versión no conoce el llavero y lo pierde; los respaldos cifrados se siguen
abriendo escribiendo la frase.

### Restaurar en otro servidor

En Restaurar, elige el archivo (también los que copies a la carpeta privada del almacén, que aparecen como «sin
registro»), escribe la frase o la clave y confirma. La lista dice si un archivo está cifrado (por sus bytes, no por su
extensión), con qué clave y si este sitio la tiene; si no la tiene, pide «escribe su frase o su clave». El salt viaja en cada respaldo, así que basta con la frase. La
casilla «Usar esta frase para los respaldos nuevos» la guarda en el llavero de ese servidor.

| Archivo | Confianza | Confirmación |
| --- | --- | --- |
| Firmado con una clave del sitio o con la frase escrita | Firmado | `RESTAURAR` |
| Fila del historial creada aquí con el mismo SHA-256 (todos los respaldos desde 1.0.39) | Registrado en este sitio | `RESTAURAR` |
| Subido por una cuenta con la capability, o agregado con `AGREGAR SIN FIRMA` («Agregado»), con su fila y el mismo SHA-256, sin firma válida de una clave de este sitio | Sin firma, subido (`vouched` = `uploaded`): se valida como no confiable | `RESTAURAR`, o bloqueado con «Restaurar sólo respaldos firmados» |
| Sin firma válida y sin fila (otro servidor, copiado por FTP, traído de un destino, versiones anteriores sin registro), o importado de UpdraftPlus («Importado») | Sin firma | `RESTAURAR SIN FIRMA`, o bloqueado con «Restaurar sólo respaldos firmados» |
| Firma que no coincide, comentario sin bloque de firma o frase de otra clave | — | Se rechaza siempre |

La copia `safety-before-restore-*` nunca se cifra (es local y se recupera sin depender de una clave que el SQL
restaurado podría no traer), pero se firma si hay clave.

### Respaldos subidos

Pedido del propietario (2026-11-15): lo subido queda en la lista y se usa «exactamente igual» que un respaldo hecho
aquí. Desde la rama `backups/uploaded-in-list`, un respaldo subido y validado se restaura escribiendo `RESTAURAR`, sin
`RESTAURAR SIN FIRMA`. La seguridad no baja:

- **Quién sube.** Sólo una cuenta con la capability de Backups (`manage_options`; en una red, `manage_network_options` y
  desde el sitio principal), con el nonce propio de la pantalla o la autenticación de REST (cookie con `wp_rest` o
  contraseña de aplicación), o WP-CLI, que corre con la cuenta del sistema. Es exactamente quien puede restaurar y quien
  podía escribir `RESTAURAR SIN FIRMA` para ese mismo archivo: la frase no lo protegía de nadie más. Lo que protege es
  el caso de un archivo puesto en el almacén por otra vía (FTP o SSH, un destino, la conversión de Backuply) que alguien
  restaura sin saber de dónde viene, y ese caso no cambia: los sueltos siguen pidiéndola.
- **Agregar no es subir (revisión M2).** Quien sube elige el archivo de su equipo; quien agrega uno suelto no sabe quién
  lo puso en el almacén. Por eso «Agregar al listado» pide escribir `AGREGAR SIN FIRMA` con el aviso «No sabemos quién
  puso este archivo en el almacén: agrégalo sólo si sabes de dónde viene. Restaurarlo instala su código y sus datos.»
  (basta `AGREGAR` si está firmado con una clave de este sitio); esa confirmación escrita es la que sustituye a la de
  restaurar. La fila queda marcada como agregada a mano (`origin` = `added`, «Agregado» en la pantalla, REST y WP-CLI;
  «origen desconocido, sin firma de este sitio» en su título si no la tiene), nunca como «Subido». En una red escribe
  en el historial de la red y pide el alcance de red, como restaurar (revisión B2).
- **Qué valida el cierre.** Toda la validación de «Archivos no confiables», sin cambios y antes de que el archivo llegue
  al almacén: el tipo por sus bytes, las entradas (rutas, enlaces, cifrado ZIP, métodos, duplicados, mayúsculas,
  cantidad), el manifiesto v3 estricto, CRC y SHA-256 de cada entrada contra el manifiesto, el SQL entero por el
  guardián SQL en seco, la firma y, en un `.dgbk` con una clave de este sitio (o con su frase), el descifrado completo.
  Un archivo hostil o alterado se descarta. Un `.dgbk` con una clave que este sitio no tiene, sin su frase, se queda en
  el almacén tras comprobar su cabecera pero **no** se registra (revisión M5): sin descifrarlo no se sabe si es un
  completo o un punto incremental ni de qué depende, y la fila diría «completo» sin saberlo. Se registra con «Agregar al
  listado» y su frase, ya comprobado entero. Volver a subir el mismo archivo no deja otra copia: si su contenido ya está
  en el almacén como archivo suelto, se usa ése, con su nombre (N4 de la verificación).
- **La confianza no cambia de nivel.** Sin una firma válida de una clave de este sitio el archivo sigue siendo
  `untrusted`: la restauración vuelve a aplicarle las reglas de un archivo no confiable (entradas estrictas, la barra
  invertida rechazada, el guardián SQL estricto en seco y en cada sentencia al importar). La fila sólo añade
  `vouched` = `uploaded`, que cambia la palabra de confirmación (Digitalisimo_Backups_Security::confirmation_word())
  y nada más. «Restaurar sólo respaldos firmados» lo sigue bloqueando, y la pantalla lo avisa en su fila.
- **Atada al archivo exacto.** La fila guarda el SHA-256 de los bytes que se validaron, calculado en la sesión (con su
  cerrojo) antes del `rename()`. Restaurar, verificar, enviar a un destino y traer de uno lo comparan antes de nada: un
  archivo que cambia en el almacén después (un byte de más, u otro respaldo válido con ese nombre) no coincide y se
  rechaza; nunca hereda la confianza de la fila. Durante la restauración, la huella (tamaño y fecha) fija lo comprobado.
  El nombre final nunca es el de otra fila ni pisa otro archivo (`upload_final_name()`). Una subida se valida dentro de
  su sesión privada y el SHA-256 se calcula sobre esos mismos bytes. «Agregar al listado», en cambio, valida el archivo
  en su sitio: calcula su SHA-256 antes de validarlo y otra vez después, y sólo lo agrega si los dos coinciden
  (`register_changed` si no). **Límite (revisión B3):** quien ya escribe en el almacén podría cambiar el archivo durante
  la validación y devolverlo idéntico antes del segundo SHA-256; la fila quedaría atada a bytes que no son los que se
  validaron. Esos bytes se vuelven a validar como no confiables al restaurarlos (lo único que se ahorran es la palabra de
  confirmación), y quien puede hacerlo ya puede escribir en el almacén. «Enviar a un destino» calcula el SHA-256 completo
  del archivo una sola vez, al empezar, entre dos lecturas de su identidad barata (inodo, tamaño y fecha de
  modificación), y exige el de su fila; antes de cada tramo de la copia compara sólo esa identidad; y al terminar exige
  que el SHA-256 del recibo del destino (el que el destino comprobó sobre la copia remota) sea el de la fila. Un cambio
  que conserve inodo, tamaño y fecha no se ve entre tramos, pero sí en el recibo: la copia se retira y no se registra.
  Lo que queda registrado en el destino es exactamente lo de la fila (N5 de la verificación).
- **Una cadena subida sólo se apoya en su eslabón exacto (revisión M1; N1 y N2 de la verificación).** El manifiesto de
  un punto incremental sin una firma válida de una clave de este sitio lo escribió cualquiera: los eslabones que nombra
  sólo cuentan, para restaurarlo y para fijarlos en la retención y en «Borrar», si son exactamente ese eslabón por su
  identidad (`backup_id`, SHA-256 de su manifiesto y posición en la cadena), sea una fila hecha aquí o subida. Esa
  identidad no se adivina sin tener ya ese respaldo, así que un manifiesto ajeno no puede anclar ni bloquear un
  respaldo de aquí ni otro subido sólo por nombrarlo: ese respaldo se borra y la retención lo trata como siempre, y el
  punto dice «Cadena incompleta» sin «Restaurar». Un incremental propio, descargado y vuelto a subir, se restaura otra
  vez sobre su base de aquí, firmado o no.
- **El historial de aquí no se desplaza (revisión M3; N3 de la verificación).** El tope de 100 filas cuenta sólo los
  respaldos hechos aquí; las subidas y las agregadas van aparte, con su propio tope de 100 (sale la más antigua, nunca
  una bloqueada ni una de la que depende otra, y su archivo queda «sin registro»), así que subir muchos archivos nunca
  deja sin fila (y sin «Restaurar» con `RESTAURAR`) un respaldo hecho aquí y el historial no crece sin límite. Las filas
  subidas o agregadas sin ninguna copia salen en la siguiente retención.
- **Otro sitio sigue siendo otro sitio.** «Como si se hubiera hecho aquí» es la experiencia de la lista, no fingir que
  es de esta instalación: H23 (la configuración de Backups de aquí se conserva), «Conservar mi acceso» y «Conservar los administradores de este sitio», la reubicación
  de dirección, ruta y prefijo y sus avisos lo tratan como de otra instalación; ninguna retención lo cuenta ni lo borra,
  ni la remota su copia; «Respaldo reciente válido» sólo lo cuenta si es de este mismo sitio con firma válida de su
  clave: firmado con una clave del llavero de aquí (sólo quien tiene la clave de este sitio pudo firmarlo) y sin nada
  que reubicar (su misma dirección, ruta del servidor y prefijo). Uno de otro sitio, o de éste sin firma, no prueba que
  este sitio tenga un respaldo reciente de sí mismo.

### Credenciales de los destinos

Desde 1.0.61. Decisión del propietario (2026-11-08): un respaldo restaura el sitio **completo**, también las
conexiones de sus destinos, así que las credenciales siguen viajando en el SQL de cada respaldo, pero cifradas.

- **Qué se guarda y dónde.** La contraseña de SFTP y el Client secret y el Refresh token de Google Drive y OneDrive
  viven en `digitalisimo_backups_credentials` (`sitemeta` en una red, `options` en un sitio individual; los campos
  nuevos de la entrega de destinos, en `digitalisimo_backups_credentials_more`, que 1.0.61 no reescribe), nunca en
  `digitalisimo_backups_settings`. Guardar «Servidores», conectar por OAuth y la migración pasan por el almacén; el
  navegador nunca recibe un valor (campo vacío y su estado en el `placeholder`). Desde la entrega de destinos
  (1.0.62) también los de los destinos nuevos y los de cada conexión adicional (campo `<id>/<clave>`), atados a
  los datos de su conexión (ver «Destinos remotos», «Credenciales y conexiones»); una clave privada de SFTP admite sus
  saltos de línea y ningún otro carácter de control.
- **Valores exactos.** Un secreto se guarda tal como se escribió (o como lo devolvió el proveedor por OAuth): sin
  las barras que WordPress añade a `$_POST` y sin saneado ni recorte, así que comillas, barras invertidas, `<…>`, `%xx`,
  espacios al borde y texto no ASCII forman parte del secreto. Sólo se rechazan, con un mensaje que nombra el campo y
  nunca su valor y sin cambiar nada, NUL, los caracteres de control (C0, DEL y C1) y lo que pase de 8192 bytes. Un campo
  vacío o sólo con espacios conserva lo guardado. Host, usuario, ruta y los demás campos que no son secretos mantienen
  su saneado. REST y WP-CLI no reciben secretos de destinos.
- **Formato v1.** `{"v":1,"items":{"<campo>":{"kw":"<huella>","c":"<base64url(nonce ‖ cifrado)>"}}}`. Cada elemento es
  AEAD XChaCha20-Poly1305-IETF con un nonce aleatorio de 24 bytes y el dato adicional
  `DGBK1/credentials|v1|<campo>|<contexto>`, donde el contexto son los datos de la conexión a la que va el secreto
  (host, puerto, usuario y huella SSH para SFTP; el Client ID para Google Drive y OneDrive), cada uno como
  `<longitud>:<valor>;`: un valor movido a otro campo o alterado no se abre, y una escritura directa en la base de datos
  que cambie el host o el Client ID no desvía el secreto, que deja de abrirse y pide escribirse (cambiarlos desde el
  formulario, en cambio, vuelve a atarlo sin escribirlo). La clave es
  `K = BLAKE2b-256("DGBK1/credentials", clave = BLAKE2b-256(AUTH_KEY ‖ "\0" ‖ SECURE_AUTH_KEY))` (separación de dominio
  distinta a la del llavero) y su huella, `kw = hex(BLAKE2b-128("DGBK1/credentials-id", clave = K))`, los 16 primeros
  caracteres. Cada elemento lleva su huella, así que unas credenciales que no se abren no impiden usar las demás. Los
  vectores de `backups-credentials.php` se contrastaron con `hashlib` y `cryptography` de Python.
- **Qué protege.** Quien sólo tiene la base de datos o el SQL de un respaldo (un volcado filtrado, una copia de
  staging, una inyección SQL de lectura, la exportación de otro plugin) ya no lee las credenciales. **No** protege de
  quien tiene también `wp-config.php`, igual que la contraseña de la base de datos: un respaldo ZIP sin cifrar lleva
  `wp-config.php`, así que quien tenga ese ZIP puede abrirlas. Un `.dgbk` lo protege todo con la frase.
- **Restaurar en el mismo servidor.** Las credenciales del respaldo mandan sobre las que tenía el servidor (restaurar
  es volver al estado del respaldo) y los destinos quedan funcionando sin volver a escribirlas.
- **Restaurar en otro servidor o dominio.** Tras el SQL, lo cifrado con las salts del origen se vuelve a cifrar con las
  de este servidor. Las del origen se leen del `wp-config.php` que va dentro del propio respaldo, ya comprobado contra su
  manifiesto: sólo `define( 'AUTH_KEY'|'SECURE_AUTH_KEY', '<literal>' )` con literales de cadena, con el tokenizador de
  PHP; el archivo nunca se ejecuta ni se incluye, y cada candidato se comprueba por su huella. Un respaldo de 1.0.60 o
  anterior trae los secretos en claro en los ajustes: se cifran al restaurarlo.
- **Cuando no se abren.** Si las salts del respaldo no se pueden leer (`getenv()`, una constante definida en otro
  archivo o con una expresión) o cambiaron `AUTH_KEY` o `SECURE_AUTH_KEY` de este servidor, cada destino afectado queda
  en «vuelve a escribir la contraseña de SFTP» o «vuelve a escribir el Client secret y conéctalo de nuevo»: lo dicen la
  pantalla, `status` de REST y WP-CLI y el aviso de la restauración, crear un respaldo hacia él responde 400 con el
  motivo y un trabajo con ese destino falla de forma permanente con el mismo mensaje y conserva el ZIP local
  verificado. Nunca se cae al texto en claro. Lo cifrado se conserva: si vuelven las salts que lo cifraron, vuelve a
  abrirse. Al escribir un valor nuevo, ese campo se cifra con las salts actuales y los demás no cambian.
- **Sin `AUTH_KEY` y `SECURE_AUTH_KEY` propias** (las mismas reglas que el llavero: al menos 16 caracteres y no el texto
  de ejemplo de WordPress) no hay con qué cifrar: se guardan en los ajustes como hasta 1.0.60, porque no guardarlas
  dejaría el sitio sin destino, y la redirección, la pantalla y `status` avisan que hay que definirlas. En cuanto
  existen, la siguiente carga del escritorio las cifra.
- **Migración.** Al cargar el escritorio, el cron o WP-CLI, antes de volcar el SQL de cada respaldo y después de cada
  restauración. Los ajustes se guardan con autoload, así que comprobarlos al cargar no cuesta ninguna consulta; una
  versión anterior (1.0.60 tras volver desde `rollback/`) los reescribe sin autoload y en claro, y la siguiente carga
  los lee, los cifra y les devuelve el autoload. Se cifra, se comprueba que vuelve a abrirse y sólo entonces se retira
  el texto en claro. La única lectura de los secretos (los ajustes en memoria) cifra también lo que aparezca en claro
  por otro camino.
- **Ningún respaldo lleva un secreto en claro si hay salts propias.** Antes del volcado se migra lo que quede en claro
  (si no se puede comprobar, la fase falla y se reintenta) y, fila a fila, una fila de `digitalisimo_backups_settings`
  de cualquier tabla de opciones sale sin secretos en claro (también la de un subsitio con unos de una versión anterior,
  que el motor no usa).
- **Red.** Las credenciales son de toda la red y sólo las lee y escribe el sitio principal (la administración de red
  corre en él). La pantalla de un subsitio no muestra «Servidores» ni anuncia los secretos de la red, y guardar o
  conectar por OAuth desde un subsitio se rechaza sin cambiar nada; su migración tampoco toca el almacén de la red. Un
  sitio individual convertido en red adopta su almacén (de sus opciones a `sitemeta`) la primera vez que se lee.
- **Olvidar.** Cada destino con algo guardado tiene en «Servidores» la casilla «Olvidar las credenciales guardadas»
  (mismo formulario, con su nonce y su capability): al guardar se retiran del almacén, también las que ya no se abren,
  y su aviso desaparece. Lo que se escriba en sus campos en ese mismo guardado sí se guarda.
- **Datos hostiles.** Un elemento del almacén cuyos datos no son texto (un objeto de un SQL no confiable o de una
  escritura directa) se lee como «vuelve a escribir»: nunca rompe los ajustes, la pantalla ni `status`. Un
  `wp-config.php` de más de 64 KiB dentro de un respaldo no se analiza (uno real ocupa de 3 a 10 KB): sus salts quedan en
  «vuelve a escribir» y el tokenizador nunca usa más de unos 18 MiB.
- **Restauración interrumpida.** El diario lleva las claves del origen cifradas con las de este servidor (nunca en
  claro), como lista con su huella (una huella toda decimal no se pierde): si el proceso muere entre el SQL y el nuevo
  cifrado, la operación siguiente lo termina. Lo que el servidor
  tenía antes de restaurar está en la copia previa.

Límites declarados: volver a 1.0.60 desde `rollback/` deja los destinos sin secreto (esa versión no conoce el almacén):
hay que volver a escribirlos. Un conjunto de UpdraftPlus no trae `wp-config.php`, así que lo cifrado con otras salts
que traiga su SQL queda en «vuelve a escribir». Unos secretos en claro en la opción de un subsitio (de una versión
anterior, sin efecto) se quedan en la base de datos de ese subsitio, aunque ningún respaldo los lleva. Una escritura
directa en la base de datos todavía puede reponer un texto cifrado antiguo del mismo campo y la misma conexión. El
parser de `wp-config.php` no reconoce la coma final en `define()`, los argumentos con nombre, `const` ni nowdoc: esas
salts quedan en «vuelve a escribir», nunca con un valor equivocado. En WordPress anterior a 6.4 (sin
`wp_set_option_autoload()`), unos ajustes que 1.0.60 dejó sin autoload y sin nada en claro se leen con una consulta en
cada carga del escritorio hasta el siguiente guardado.

### Firma del manifiesto

Con clave, el manifiesto v3 añade `"auth":{"version":1,"alg":"hmac-sha512256","key":<descriptor>,"encrypted":bool}` y
el ZIP lleva el comentario `DIGITALISIMO-AUTH/1 <key_id> <mac>`, con
`mac = HMAC-SHA512/256(K_mac, "DIGITALISIMO-AUTH/1\n" ‖ key_id ‖ "\n" ‖ bytes exactos de manifest.json)` en base64url
sin relleno. El manifiesto fija tamaño y SHA-256 de todas las entradas y la verificación rechaza entradas sobrantes o
ausentes, así que la firma cubre todo el respaldo. El formato sigue siendo `digitalisimo-backup/v3`: 1.0.58 ignora el
bloque y el comentario. Quien borra a la vez el bloque y el comentario deja un archivo sin firma, que pide
`RESTAURAR SIN FIRMA`.

### Formato DGBK v1

Archivo `digitalisimo-backup-<host>-<fecha>-<rand>.dgbk`, descargado como `application/octet-stream`. Se abre con
cualquier libsodium:

```text
"DGBK" | 0x01 | 0x00 0x00 0x00 | u32be len(H) | H (JSON UTF-8, ≤ 16 KiB) | cabecera secretstream (24 B) | C_1 … C_n
H = {"format":"digitalisimo-encrypted-backup/v1","backup_id","created_at","plugin_version","scope":"installation",
     "multisite","inner_size","inner_sha256","cipher":"secretstream-xchacha20poly1305","chunk_size":1048576,
     "file_salt":"<base64url de 32 B>","key":{"id","source":"passphrase|wp-config","kdf":{…}|null}}
```

- Claves, con `H(m, k, n) = BLAKE2b-n(m, clave k)`: `key_id = hex(H("DGBK1/key-id", K_root, 16))` (la interfaz muestra
  8 caracteres), `K_mac = H("DGBK1/manifest-mac", K_root, 32)` y `K_file = H("DGBK1/file|" ‖ file_salt, K_root, 32)`.
  Con frase, `K_root = PBKDF2-HMAC-SHA256(frase, salt, iteraciones, 32)` con los parámetros de `key.kdf`, que se
  validan antes de derivar (100 000 a 5 000 000 iteraciones y salt de 16 bytes).
- `C_i = crypto_secretstream_xchacha20poly1305_push(P_i)` con bloques de `chunk_size` bytes (potencia de 2 entre 4 KiB
  y 8 MiB; el último, de 1 a `chunk_size`). El dato adicional de `C_1` es todo el prefijo, desde `"DGBK"` hasta el
  final de `H`; los demás no llevan. Etiqueta `MESSAGE` (0) en los intermedios y `FINAL` (3) en el último, y tras
  `FINAL` debe llegar el fin del archivo.
- Tamaño exacto: `prefijo + 24 + inner_size + ceil(inner_size / chunk_size) · 17`; compararlo detecta truncamientos
  antes de descifrar. El texto descifrado es el ZIP v3 firmado (`auth.encrypted = true`), cuyo `backup_id` y huella
  deben coincidir con `H`, y cuyo SHA-256 es `inner_sha256`.
- `tests/fixtures/backups/kat-v1.dgbk` es el vector conocido: clave base64 de 32 bytes `0x42`
  (`QkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkI=`), huella `c0748d5b…`. `backups-encryption.php` lo abre y lo
  restaura en cada ejecución; los vectores de PBKDF2, de las subclaves y del MAC se contrastaron con `hashlib` y `hmac`
  de Python.
- Detalle de libsodium que una implementación propia debe respetar: tras el texto cifrado, Poly1305 se rellena con
  `(0x10 − 64 + mlen) & 0xf` bytes nulos (no hasta el múltiplo de 16 de `64 + mlen`).
- **Recuperación sin WordPress:** `scripts/dgbk-decrypt.py` es una implementación independiente en Python (HChaCha20
  propio y ChaCha20-IETF y Poly1305 de `cryptography`) que descifra y verifica un `.dgbk` con la frase o la clave y
  deja el ZIP interior: `python3 -I scripts/dgbk-decrypt.py respaldo.dgbk respaldo.zip` (pide el secreto por la
  terminal, o `--secret-file`; nunca en la línea de órdenes). Se comprobó con el vector conocido, con un archivo de
  varios bloques y con una frase con espacios, `<` y `&`.

Rendimiento: con libsodium nativo el cifrado no es el cuello de botella. Sin él, `sodium_compat` es PHP puro; la
pestaña mide la velocidad de este servidor y estima cuánto tardaría el último respaldo.

### Archivos no confiables

Antes de la copia previa y antes de cualquier consulta o escritura, en el respaldo propio, en un archivo suelto del
almacén, en un ZIP descifrado y en las piezas de un conjunto de UpdraftPlus al importarlo:

- **Archivo.** El tipo sale de los bytes mágicos (`PK` o `DGBK`), nunca de la extensión; debe ser un archivo normal
  de la raíz del almacén, no un enlace. Si tiene fila en el historial, su SHA-256 debe coincidir.
- **Entradas.** Hasta `DIGITALISIMO_BACKUPS_MAX_ENTRIES` (2 000 000); nombres de hasta 4096 bytes con segmentos de
  hasta 255; sin NUL, rutas absolutas, unidades ni segmentos `.`, `..` o vacíos; sólo las raíces `manifest.json`,
  `database.sql`, `migration.json`, `MIGRAR-A-WORDPRESS-UNICO.txt` y `wordpress/`; sin enlaces ni archivos especiales
  (atributos Unix), sin cifrado ZIP y sólo los métodos guardado y deflate; sin duplicados, y sin nombres que sólo se
  distinguen por mayúsculas si el disco de destino no las distingue. La barra invertida se convierte en un respaldo
  confiable, como siempre, y se rechaza en uno sin firma.
- **Manifiesto v3.** Hasta 256 MiB, con identificador UUID, prefijo `[A-Za-z0-9_]`, lista de tablas, URL http(s),
  tamaños enteros y SHA-256 hexadecimales; los totales deben coincidir con lo observado.
- **Espacio.** Lo que crecen los archivos sobrescritos o nuevos, más el temporal del mayor y 64 MiB, debe caber junto a
  WordPress; descifrar necesita `inner_size · 1,05 + 256 MiB` en el almacén. Si el servidor deshabilita
  `disk_free_space()`, se sigue: la restaurabilidad manda.
- **SQL.** El guardián recorre todo el SQL antes de la copia previa y vuelve a comprobar cada sentencia al importar.
  Error con el número de sentencia, su tipo y sus primeros caracteres, sin valores de filas.
