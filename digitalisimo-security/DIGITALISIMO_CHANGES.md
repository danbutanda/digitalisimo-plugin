# DIGITALÍSIMO Seguridad · cambios

Aviso de modificación (GPL v3, §5a): qué se tomó de cada origen, qué se quitó, qué se cambió y desde qué fecha. Hoy no
hay código de terceros (ver `NOTICES.md`); el diseño y las fases están en `docs/SEGURIDAD.md` del repositorio.

## 1.0.0 (2026-12-03, sin publicar)

- Fase 0: plugin propio (`digitalisimo-security/digitalisimo-security.php`) con el actualizador compartido de
  DIGITALÍSIMO y su origen privado (`Digitalisimo_Update_Source`, D-0038), el diseño compartido (`digitalisimo-ui/`), el ayudante de avisos y el candado «mismo sitio»; registro de
  módulos con la pantalla Digitalisimo → Seguridad (en cada sitio y en la red) y los módulos de las fases siguientes como
  «Próximamente».
- Fase 1: módulo «Comentarios», escrito por DIGITALÍSIMO y encendido de fábrica: campo trampa, ficha de tiempo firmada,
  rechazo de envíos directos, límite por conexión con la IP real, reglas de contenido (enlaces, alfabetos que el sitio no
  usa, palabras, web del autor), pingbacks y trackbacks apagados; ajustes recomendados en un clic con «Volver a como
  estaba»; detección en segundo plano con aviso, correo y «Salud del sitio»; limpieza por tramos con respaldo previo,
  «Deshacer» y «Cerrar comentarios en todo el sitio» reversible; MCP y WP-CLI; `uninstall.php` borra ajustes y respaldos.
