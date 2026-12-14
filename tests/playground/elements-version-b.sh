#!/usr/bin/env bash
# Versión B de DIGITALÍSIMO Elements (docs/MARCA_PROPIA.md, «Fase 4»): actualizar un sitio con contenido real del
# constructor desde la versión vigente (ZIP de siempre) al paquete transformado con la marca apagada por el actualizador
# de WordPress, comprobar que nada cambia para el visitante ni para quien edita, y volver al ZIP de siempre.
# El sitio: Elements instalado desde el ZIP (Plugin_Upgrader), una página con encabezado, botón, carrusel con lightbox,
# lista de iconos, formulario, separador de forma y una plantilla de la biblioteca, un borrador con «elementor_canvas»,
# una página del kit de ventas y los colores globales del kit; el CSS generado sale de las visitas (uploads/elementor/css).
# Fases y comprobaciones: elements-version-b/run.cjs (antes → b → b-php → b-otra-vez → reversa). Nunca en producción.
# Uso: bash tests/playground/elements-version-b.sh   (en el servidor, dentro del semáforo digi-pg-slot.sh)
#   MULTI=1       una red de dos sitios (subcarpetas), Elements activado en toda la red
#   NORMAL_ZIP    el ZIP de siempre (por defecto: scripts/build-packages.sh de este árbol)
#   B_ZIP         el ZIP de la versión B (por defecto: MARCA_PAQUETE=1 scripts/build-packages.sh de este árbol, con la
#                 versión subida en uno, B_VERSION, como la publicará la Release; su marca/arbol.php se rehace)
#   B_VERSION     versión del ZIP B (por defecto, la del repositorio +1 en el último número)
#   PHP           versión de PHP de Playground (8.2) · OUT, TMPDIR, PORT (9691; bloque 9690–9699)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/elements-version-b"
export OUT="${OUT:-/var/tmp/digi-elements-version-b}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9691}"
case "$PORT" in 969[0-9]) ;; *) echo "elements-version-b.sh usa el bloque 9690–9699"; exit 1;; esac
PUPPETEER_PATH="${PUPPETEER_PATH:-$(ls -d "$HOME"/.npm/_npx/*/node_modules 2>/dev/null | while read -r d; do [ -d "$d/puppeteer-core" ] && echo "$d" && break; done || true)}"
[ -n "$PUPPETEER_PATH" ] || { echo "No se encontró puppeteer-core: exportar PUPPETEER_PATH"; exit 1; }
export PUPPETEER_PATH
SERVER=''
stop_server() { [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true; for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done; SERVER=''; }
trap 'stop_server; rm -rf "$OUT/build" "$OUT/probe/secrets.json"; playground_cleanup' EXIT
trap 'exit 130' INT TERM

rm -rf "$OUT/zips" "$OUT/probe" "$OUT/build" && mkdir -p "$OUT/zips" "$OUT/probe" "$OUT/build"
version="$(sed -n 's/^ \* Version: \(.*\)$/\1/p' "$ROOT/digitalisimo-elements/pro-elements.php" | head -1 | tr -d '[:space:]')"
B_VERSION="${B_VERSION:-${version%.*}.$(( ${version##*.} + 1 ))}"
if [ -n "${NORMAL_ZIP:-}" ]; then cp "$NORMAL_ZIP" "$OUT/zips/normal.zip"; else
  bash "$ROOT/scripts/build-packages.sh" "$OUT/build/normal" digitalisimo-elements >/dev/null
  cp "$OUT/build/normal/digitalisimo-elements-$version.zip" "$OUT/zips/normal.zip"
fi
if [ -n "${B_ZIP:-}" ]; then cp "$B_ZIP" "$OUT/zips/b.zip"; else
  MARCA_PAQUETE=1 bash "$ROOT/scripts/build-packages.sh" "$OUT/build/b" digitalisimo-elements >/dev/null
  # La versión siguiente, como la publicará la Release: cabecera y constante, y la huella del árbol rehecha.
  mkdir -p "$OUT/build/b-x" && unzip -q "$OUT/build/b/digitalisimo-elements-$version.zip" -d "$OUT/build/b-x"
  sed -i "s/^ \* Version: $version\$/ * Version: $B_VERSION/; s/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$version' );/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$B_VERSION' );/" "$OUT/build/b-x/digitalisimo-elements/pro-elements.php"
  grep -q "Version: $B_VERSION" "$OUT/build/b-x/digitalisimo-elements/pro-elements.php" && grep -q "'DIGITALISIMO_ELEMENTS_VERSION', '$B_VERSION'" "$OUT/build/b-x/digitalisimo-elements/pro-elements.php" || { echo "No se pudo subir la versión del ZIP B"; exit 1; }
  node "$ROOT/scripts/marca-arbol.mjs" --escribir "$OUT/build/b-x/digitalisimo-elements" >/dev/null
  cp "$OUT/build/b/digitalisimo-elements-$version.zip" "$OUT/zips/b.zip"
  ( cd "$OUT/build/b-x" && zip -q "$OUT/zips/b.zip" digitalisimo-elements/pro-elements.php digitalisimo-elements/marca/arbol.php )
  node "$ROOT/scripts/marca-arbol.mjs" --zip "$OUT/zips/b.zip" >/dev/null
fi
rm -rf "$OUT/build"
unzip -l "$OUT/zips/b.zip" digitalisimo-elements/marca/indice.php >/dev/null 2>&1 || { echo "B_ZIP no es el paquete transformado"; exit 1; }
echo "ZIP de siempre $version y versión B $B_VERSION listos ($(du -h "$OUT/zips/normal.zip" | cut -f1) y $(du -h "$OUT/zips/b.zip" | cut -f1))."
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
php="${PHP:-8.2}"
multi=''
[ "${MULTI:-}" = 1 ] && multi='{"step":"enableMultisite"},'
step() { printf '{"step":"runPHP","code":"<?php putenv(\\"DIGI_STEP=%s\\"); require \\"/digi-probe/setup.php\\";"}' "$1"; }
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"$php","wp":"latest"},"steps":[$multi{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},$(step install),$(step content)]}
JSON
host="127.0.0.1:$PORT"
# Una red no admite un puerto en la dirección: se llama playground.test y se llega por 127.0.0.1:$PORT (cabecera Host en
# curl y en run.cjs, regla de resolución en Chrome).
[ "${MULTI:-}" = 1 ] && host=playground.test
# Un solo proceso de PHP: con --workers=2 los procesos no veían el mismo disco (el despliegue de uno no aparecía en
# el otro y, tras volver al ZIP de siempre, otro seguía viendo motor/). La comprobación por HTTP que Elements hace de su
# copia se queda sin respuesta (el único proceso está ocupado) y cuenta como «no se puede saber», como en la fase 3.
$CLI server --php="$php" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/zips:/digi-zips" --mount="$OUT/probe:/digi-probe" > "$OUT/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$OUT/probe/setup-error.txt" ] && break
  if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 -H "Host: $host" "http://127.0.0.1:$PORT/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
[ "$ready" = 1 ] || { echo "El sitio no quedó listo"; cat "$OUT/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$OUT/server.log"; exit 1; }
echo "Sitio listo ($([ "${MULTI:-}" = 1 ] && echo 'red de dos sitios' || echo 'un sitio')): $(cat "$OUT/probe/setup.json")"
status=0
node "$D/run.cjs" "$PORT" "$host" "$OUT/probe" "$B_VERSION" "$OUT/zips" || status=1
cp "$OUT/probe/result.json" "$OUT/result.json" 2>/dev/null || true
[ -s "$OUT/probe/fatal.log" ] && { echo "Errores fatales:"; cat "$OUT/probe/fatal.log"; status=1; }
if grep -qE 'PHP (Fatal|Warning|Parse)' "$OUT/server.log"; then echo "Errores de PHP en el servidor:"; grep -E 'PHP (Fatal|Warning|Parse)' "$OUT/server.log" | sort | uniq -c | head -10; fi
exit $status
