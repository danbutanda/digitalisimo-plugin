# Mercado: SEO, schema y seguridad

> Estado: estudio del 2026-11-30, solo lectura de las copias de referencia (que no entran en Git), por patrones y no
> exhaustivo. Ningún fragmento de código de terceros se reproduce aquí. Regla del dueño: **nuestros plugins al 100 %,
> sin rastro visible de los orígenes** (2026-11-30). Rank Math ya está estudiado en `docs/SEO_RANKMATH_OBJECTIVE.md` y
> no se repite.

Cubre dos suites de SEO (28.9 gratis y de pago; 10.4 gratis y PRO), dos plugins de schema (2.12.5 y 1.2.7.3), un
plugin de seguridad (9.1.1; las dos copias de referencia son la misma versión con el mismo contenido) y, brevemente, un
plugin de respaldos.

## SEO

Lo básico de las dos suites ya lo tenemos: sitemaps con imágenes y noticias, llms.txt, grafo de schema con `@id`,
breadcrumbs, monitor de 404, redirecciones con varios tipos de comparación, robots.txt e IndexNow.

| Función | Estado | Dónde |
|---|---|---|
| Datos de Search Console (rendimiento, inspección de URL) | Falta | Solo la meta de verificación de buscadores |
| Exportar redirecciones a reglas del servidor (Apache, nginx) | Falta o a medias | Hay exportación, sin formato de servidor comprobado |
| Importar desde las otras dos suites de SEO | Falta | Solo existe el importador de Rank Math |
| Alertas por correo de SEO | Falta | — |
| Previsualización en redes sociales | Sin verificar | — |

## Schema

Uno organiza el marcado por tipo de entrada con reglas de destino y plantillas guardadas (unos 30 tipos y entidades
globales); el otro registra cada marcado como un contenido propio, sobre un árbol de unos 274 tipos, con propiedades
personalizadas y campos personalizados.

| Función | Estado | Dónde |
|---|---|---|
| Tipos de schema y entidades globales | Tiene y amplía | El grafo de DIGITALÍSIMO SEO |
| Plantillas guardadas por destino | A medias | Existen reglas de schema, sin pantalla de plantillas por destino |
| Validación contra todo el vocabulario | A medias | Se valida contra el vocabulario oficial; falta medir cobertura |
| Analítica de schema | Falta | — |

## Seguridad

El plugin estudiado es un bloque completo: cortafuegos de aplicación con reglas actualizadas, límites de tasa, listas
blancas, escáner de integridad de núcleo, plugins y temas contra sus versiones conocidas, contraseñas débiles,
administradores y opciones sospechosas, segundo factor y passkeys, bloqueo de IP y país, tráfico en vivo, registro de
auditoría y alertas por correo.

| Función | Estado | Dónde |
|---|---|---|
| Segundo factor y passkeys | Falta | Respaldos solo reconoce el segundo factor de otros plugins al restaurar |
| Límite de intentos de acceso y bloqueo de IP con lista blanca | Falta | — |
| Ocultar la URL de acceso | Tiene | Tools (y una versión anterior en SEO) |
| Integridad de núcleo y plugins contra sumas oficiales | Falta | — |
| Cortafuegos con reglas al día | Falta | Exige un flujo propio para actualizar reglas |
| Bloqueo por país, tráfico en vivo, auditoría, alertas | Falta | — |

## Respaldos

El plugin de respaldos estudiado tiene más destinos de almacenamiento; el nuestro tiene más control del flujo de
restauración y de migración (`docs/BACKUPS.md`). No hay brecha urgente.

## Qué conviene primero

1. **Proteger la entrada**: segundo factor, límite de intentos y bloqueo de IP con lista blanca. Es lo que más baja el
   riesgo de los clientes y no depende de una base de firmas.
2. **Search Console dentro de WordPress**: consultas, posiciones e inspección de URL.
3. **Integridad de núcleo y plugins** contra las sumas oficiales.
4. **Importar desde las otras suites de SEO** y **exportar redirecciones al servidor**.
5. Plantillas de schema por destino. El cortafuegos con reglas, al final: necesita un flujo propio de actualización.
