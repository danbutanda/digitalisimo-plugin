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
#   ESCENARIO     completo (por omisión: lo de arriba, por la API de ensayo), flota (el sitio parte del ZIP publicado antes
#                 de la versión B, OLD_ZIP, por omisión rollback/…-4.3.0.231.zip, sin guard_moved_core(), y lo actualiza dos veces la actualización automática de
#                 WordPress por wp-cron.php con el actualizador real y el índice de la Release: primero al ZIP de siempre,
#                 luego a la B) o cli (`wp plugin update` desde el blueprint, del ZIP de siempre a la B)
#   ROLLBACK=1    (con flota) en la segunda actualización falla la comprobación de errores fatales de WordPress, como con
#                 un cortafuegos delante del sitio: WordPress repone la versión anterior con el puente puesto
#   STRESS        puente | sin-puente: al terminar cada actualización se preparan los widgets del núcleo (lo que incluye
#                 por ruta con ELEMENTOR_PATH); sin-puente quita antes el enlace de bridge_moved_core()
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
ESCENARIO="${ESCENARIO:-completo}"
case "$ESCENARIO" in completo|flota|cli) ;; *) echo "ESCENARIO es completo, flota o cli"; exit 1;; esac
version="$(sed -n 's/^ \* Version: \(.*\)$/\1/p' "$ROOT/digitalisimo-elements/pro-elements.php" | head -1 | tr -d '[:space:]')"
B_VERSION="${B_VERSION:-${version%.*}.$(( ${version##*.} + 1 ))}"
# Sube la versión de un ZIP de Elements construido (cabecera y constante; en el transformado, también su huella del árbol),
# como la publicaría la Release: bump <zip> <nueva versión>.
bump() {
  local zip="$1" to="$2" x="$OUT/build/x-$RANDOM"
  mkdir -p "$x" && unzip -q -o "$zip" digitalisimo-elements/pro-elements.php -d "$x"
  sed -i "s/^ \* Version: $version\$/ * Version: $to/; s/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$version' );/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$to' );/" "$x/digitalisimo-elements/pro-elements.php"
  grep -q "Version: $to" "$x/digitalisimo-elements/pro-elements.php" && grep -q "'DIGITALISIMO_ELEMENTS_VERSION', '$to'" "$x/digitalisimo-elements/pro-elements.php" || { echo "No se pudo subir la versión de $zip"; exit 1; }
  if unzip -l "$zip" digitalisimo-elements/marca/indice.php >/dev/null 2>&1; then
    rm -rf "$x" && mkdir -p "$x" && unzip -q "$zip" -d "$x"
    sed -i "s/^ \* Version: $version\$/ * Version: $to/; s/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$version' );/define( 'DIGITALISIMO_ELEMENTS_VERSION', '$to' );/" "$x/digitalisimo-elements/pro-elements.php"
    node "$ROOT/scripts/marca-arbol.mjs" --escribir "$x/digitalisimo-elements" >/dev/null
    ( cd "$x" && zip -q "$zip" digitalisimo-elements/pro-elements.php digitalisimo-elements/marca/arbol.php )
    node "$ROOT/scripts/marca-arbol.mjs" --zip "$zip" >/dev/null
  else
    ( cd "$x" && zip -q "$zip" digitalisimo-elements/pro-elements.php )
  fi
  rm -rf "$x"
}
if [ -n "${NORMAL_ZIP:-}" ]; then cp "$NORMAL_ZIP" "$OUT/zips/normal.zip"; else
  bash "$ROOT/scripts/build-packages.sh" "$OUT/build/normal" digitalisimo-elements >/dev/null
  cp "$OUT/build/normal/digitalisimo-elements-$version.zip" "$OUT/zips/normal.zip"
fi
if [ -n "${B_ZIP:-}" ]; then cp "$B_ZIP" "$OUT/zips/b.zip"; else
  MARCA_PAQUETE=1 bash "$ROOT/scripts/build-packages.sh" "$OUT/build/b" digitalisimo-elements >/dev/null
  cp "$OUT/build/b/digitalisimo-elements-$version.zip" "$OUT/zips/b.zip"
  bump "$OUT/zips/b.zip" "$B_VERSION"
fi
unzip -l "$OUT/zips/b.zip" digitalisimo-elements/marca/indice.php >/dev/null 2>&1 || { echo "B_ZIP no es el paquete transformado"; exit 1; }
# La Release como la publica release.yml (docs/MARCA_PROPIA.md, «Versión B»): el ZIP de siempre de la versión nueva en la
# entrada principal del índice y el transformado aparte, en plugins.digitalisimo-elements.b. La sonda los sirve por sus
# direcciones de GitHub. En «flota» el sitio parte del ZIP publicado antes de la versión B (OLD_ZIP: 4.3.0.231, sin
# guard_moved_core()) y lo actualiza dos veces la actualización automática de WordPress (wp-cron.php); en «cli», `wp plugin
# update` desde el blueprint, con el ZIP de siempre de este árbol instalado.
if [ "$ESCENARIO" != completo ]; then
  cp "$OUT/zips/normal.zip" "$OUT/zips/digitalisimo-elements-$B_VERSION.zip"
  bump "$OUT/zips/digitalisimo-elements-$B_VERSION.zip" "$B_VERSION"
  ln "$OUT/zips/b.zip" "$OUT/zips/digitalisimo-elements-b-$B_VERSION.zip"
  # En «cli» el sitio parte del ZIP de siempre de la versión nueva: el actualizador sólo ofrece la B desde la versión que
  # trae el puente (B_MIN), como cambio de paquete de la misma versión.
  [ "$ESCENARIO" = cli ] && cp "$OUT/zips/digitalisimo-elements-$B_VERSION.zip" "$OUT/zips/normal.zip"
  tag="https://github.com/danbutanda/digitalisimo-plugin/releases/download/v2026.12.15.900"
  printf '{"tag":"v2026.12.15.900","release_url":"https://github.com/danbutanda/digitalisimo-plugin/releases/tag/v2026.12.15.900","plugins":{"digitalisimo-elements":{"version":"%s","file":"digitalisimo-elements-%s.zip","url":"%s/digitalisimo-elements-%s.zip","b":{"version":"%s","file":"digitalisimo-elements-b-%s.zip","url":"%s/digitalisimo-elements-b-%s.zip"}}},"themes":{}}\n' "$B_VERSION" "$B_VERSION" "$tag" "$B_VERSION" "$B_VERSION" "$B_VERSION" "$tag" "$B_VERSION" > "$OUT/zips/digitalisimo-plugins.json"
fi
if [ "$ESCENARIO" = flota ]; then
  # Por omisión, la última publicada sin guard_moved_core() (4.3.0.231): la que con la B terminaba en error crítico.
  OLD_ZIP="${OLD_ZIP:-$ROOT/rollback/digitalisimo-elements-4.3.0.231.zip}"
  [ -f "$OLD_ZIP" ] || { echo "Falta OLD_ZIP ($OLD_ZIP)"; exit 1; }
  cp "$OLD_ZIP" "$OUT/zips/old.zip"
fi
rm -rf "$OUT/build"
echo "Escenario $ESCENARIO: ZIP de siempre $version, versión B $B_VERSION ($(du -h "$OUT/zips/normal.zip" | cut -f1) y $(du -h "$OUT/zips/b.zip" | cut -f1))$([ "$ESCENARIO" = flota ] && echo ", publicado antes $(unzip -p "$OUT/zips/old.zip" digitalisimo-elements/pro-elements.php | sed -n 's/^ \* Version: //p')")."
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
[ "$ESCENARIO" = flota ] && echo old > "$OUT/probe/install-zip"
# STRESS=puente|sin-puente: al terminar cada actualización la sonda prepara los widgets del núcleo (include por ruta).
[ -n "${STRESS:-}" ] && printf '%s' "$STRESS" > "$OUT/probe/stress-widgets"
php="${PHP:-8.2}"
multi=''
[ "${MULTI:-}" = 1 ] && multi='{"step":"enableMultisite"},'
step() { printf '{"step":"runPHP","code":"<?php putenv(\\"DIGI_STEP=%s\\"); require \\"/digi-probe/setup.php\\";"}' "$1"; }
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"$php","wp":"latest"},"steps":[$multi{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},$(step install),$(step content)$([ "$ESCENARIO" = cli ] && printf ',{"step":"wp-cli","command":"wp plugin update digitalisimo-elements"},{"step":"runPHP","code":"<?php file_put_contents(\\"/digi-probe/blueprint-fin\\", \\"1\\");"}')]}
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
  # En «cli» el servidor ya responde mientras el blueprint sigue con `wp plugin update`: se espera a su último paso.
  [ "$ESCENARIO" = cli ] && [ ! -f "$OUT/probe/blueprint-fin" ] && continue
  if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 -H "Host: $host" "http://127.0.0.1:$PORT/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
[ "$ready" = 1 ] || { echo "El sitio no quedó listo"; cat "$OUT/probe/setup-error.txt" "$OUT/probe/stress.log" "$OUT/probe/fatal.log" 2>/dev/null || true; tail -20 "$OUT/server.log"; exit 1; }
echo "Sitio listo ($([ "${MULTI:-}" = 1 ] && echo 'red de dos sitios' || echo 'un sitio')): $(cat "$OUT/probe/setup.json")"
status=0
ESCENARIO="$ESCENARIO" STRESS_EXPECTED="$([ "${STRESS:-}" = puente ] && echo 1 || true)" node "$D/run.cjs" "$PORT" "$host" "$OUT/probe" "$B_VERSION" "$OUT/zips" || status=1
cp "$OUT/probe/result.json" "$OUT/result.json" 2>/dev/null || true
[ -s "$OUT/probe/fatal.log" ] && { echo "Errores fatales:"; cat "$OUT/probe/fatal.log"; status=1; }
if grep -qE 'PHP (Fatal|Warning|Parse)' "$OUT/server.log"; then echo "Errores de PHP en el servidor:"; grep -E 'PHP (Fatal|Warning|Parse)' "$OUT/server.log" | sort | uniq -c | head -10; fi
exit $status
