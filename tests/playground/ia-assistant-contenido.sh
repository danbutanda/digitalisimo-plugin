#!/usr/bin/env bash
# El contenido del sitio desde el Asistente IA (mandato del dueño del 2026-12-27, D-0072) con WordPress de verdad, sin
# servidor ni Chrome (run-blueprint): `digitalisimo-ia/content-edit` (crear y editar una página publicada con su
# revisión, duplicar, campos personalizados, un tipo de contenido propio, el filtro de HTML real para una autora),
# `content-blocks` (insertar, reemplazar, mover y quitar con parse_blocks()/serialize_blocks() y el registro de bloques
# reales; patrones), `content-media` (buscar con WP_Query, dónde se usa, leyenda, reemplazar el archivo conservando el
# adjunto y sus direcciones —también una imagen escalada—, girar, voltear y recortar con el editor de imágenes real,
# borrar para siempre en dos pasos) y lo ampliado de menús, widgets (con un tema clásico mínimo que crea la sonda),
# categorías y comentarios, cada uno con su deshacer. Lo de tests/ia-assistant-contenido-*.php, -menus, -widgets,
# -terminos y -comentarios, pero con WordPress de verdad. Sin red: no llama a ningún proveedor de IA.
# Uso: bash tests/playground/ia-assistant-contenido.sh   → resultados en $OUT (por defecto /var/tmp/digi-ia-contenido)
#   IA_DIR   la copia de IA Tools a probar (por defecto una copia de la del repositorio)
#   WP       versión de WordPress o la URL de su zip. Por defecto, la 7.2 de la caché de Playground sin salir a
#            internet: el CLI no consulta wordpress.org si recibe una URL cuyo zip ya está en ~/.wordpress-playground
#            como custom-<8 primeros del sha1 de la URL>.zip (aquí se enlaza al 7.2.zip ya descargado). «latest» necesita red.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-/var/tmp/digi-ia-contenido}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
mkdir -p "$OUT" && rm -rf "$OUT/result.json" "$OUT/ia-tools"
cp "$ROOT/tests/playground/ia-assistant-contenido/probe.php" "$ROOT/tests/playground/ia-assistant-contenido/setup.php" "$OUT/"
# Sobre una COPIA del plugin: la sonda nunca escribe en el repositorio.
if [ -z "${IA_DIR:-}" ]; then cp -r "$ROOT/digitalisimo-ia-tools" "$OUT/ia-tools"; IA_DIR="$OUT/ia-tools"; fi
if [ -z "${WP:-}" ]; then
  WP="https://wordpress.org/wordpress-7.2.zip"
  cache="$HOME/.wordpress-playground"; key="custom-$(printf %s "$WP" | sha1sum | cut -c1-8).zip"
  if [ ! -f "$cache/$key" ] && [ -f "$cache/7.2.zip" ]; then ln "$cache/7.2.zip" "$cache/$key" 2>/dev/null || cp "$cache/7.2.zip" "$cache/$key"; fi
fi
q="'"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"$WP"},"steps":[
{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"AUTOMATIC_UPDATER_DISABLED":true,"WP_AUTO_UPDATE_CORE":false,"WP_HTTP_BLOCK_EXTERNAL":true,"DISABLE_WP_CRON":true}},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-load.php${q}; require_once ABSPATH . ${q}wp-admin/includes/plugin.php${q}; activate_plugin( ${q}digitalisimo.chatbot/digitalisimo-chatbot.php${q} );"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/setup.php${q};"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/probe.php${q};"}]}
JSON
node -e 'JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))' "$OUT/blueprint.json" || { echo "blueprint.json no es JSON válido"; exit 1; }
$CLI run-blueprint --php="${PHP:-8.3}" --wp="$WP" --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$IA_DIR:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/playground.log" 2>&1 || { tail -20 "$OUT/playground.log"; exit 1; }
[ -s "$OUT/result.json" ] || { echo "La sonda no dejó result.json"; tail -20 "$OUT/playground.log"; exit 1; }
node -e '
const r = require(process.argv[1]);
for (const f of r.failed) console.log("FALLA  " + f);
console.log(r.failures ? `\n${r.failures} de ${r.checks} comprobaciones fallan (WordPress ${r.wp}, PHP ${r.php}).` : `\nContenido desde el Asistente: ${r.checks} comprobaciones correctas (WordPress ${r.wp}, PHP ${r.php}).`);
process.exit(r.failures ? 1 : 0);
' "$OUT/result.json"
