#!/usr/bin/env bash
# Widget global en el editor de DIGITALÍSIMO Elements, en WordPress Playground y Chrome: una portada con la instancia de
# PRO (`global`), la propia que deja «Migrar» (`digitalisimo-global`), una propia ya guardada por el editor y una propia
# cuya plantilla no existe en el sitio. El conductor (elements-global-widget-editor/run.cjs) abre el editor, selecciona
# cada una y comprueba que el panel sale en español y sin nombres de terceros, que «Editar» abre sus controles, que
# «Desvincular» la deja como widget normal con el mismo contenido, que la huérfana ofrece convertirse en widget normal
# conservando cómo se ve, y que al guardar la página nada se pierde. Además: editar el global en una página cambia
# también el estilo de otra que no se abrió, la plantilla en la papelera y la de un widget apagado se explican sin
# invitar a borrar (y «Restaurar» la devuelve), la huérfana sigue ofreciendo «Convertir» tras guardar y recargar, y el
# guardado fuera del editor (MCP) no borra instancias, y una plantilla en borrador, privada o con contraseña no se le
# muestra a un visitante aunque un administrador haya visto antes la página (caché de elementos); en el editor, una
# plantilla restaurada que quedó en borrador (o con contraseña) se edita y «Publicar plantilla» la publica. Detalle en run.cjs.
# Uso: bash tests/playground/elements-global-widget-editor.sh   (HOLD=1 deja el sitio levantado para inspeccionarlo)
#   PHP 8.2 · OUT /var/tmp/digi-gw · PORT 9961 (bloque 9960–9969) · ELEMENTS_DIR otra copia de Elements
# Deja $OUT/result.txt, result.json y las capturas en $OUT/capturas; sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/elements-global-widget-editor"
export OUT="${OUT:-/var/tmp/digi-gw}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PHPV="${PHP:-8.2}"
PORT="${PORT:-9961}"
case "$PORT" in 996[0-9]) ;; *) echo "elements-global-widget-editor.sh usa el bloque 9960–9969: $PORT es de otro arnés"; exit 1;; esac
ELEMENTS_DIR="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}"
[ -f "$ELEMENTS_DIR/pro-elements.php" ] || { echo "ELEMENTS_DIR no contiene pro-elements.php: $ELEMENTS_DIR"; exit 1; }
PUPPETEER_PATH="${PUPPETEER_PATH:-$(ls -d "$HOME"/.npm/_npx/*/node_modules 2>/dev/null | while read -r d; do [ -d "$d/puppeteer-core" ] && echo "$d" && break; done || true)}"
if [ -z "$PUPPETEER_PATH" ]; then
  mkdir -p "$TMPDIR/pptr"
  npm install --silent --no-audit --no-fund --prefix "$TMPDIR/pptr" puppeteer-core@25.12.0 >/dev/null 2>&1 && PUPPETEER_PATH="$TMPDIR/pptr/node_modules"
fi
[ -n "$PUPPETEER_PATH" ] || { echo "No se encontró puppeteer-core: exportar PUPPETEER_PATH"; exit 1; }
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -rf "$OUT"/probe/secrets.json "$OUT"/probe/token.txt "$OUT/src"; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM

rm -rf "$OUT/src" && mkdir -p "$OUT/src"
cp -a "$ELEMENTS_DIR" "$OUT/src/digitalisimo-elements"
cp -a "$ROOT/digitalisimo-theme" "$OUT/src/"
ELEMENTS_VERSION="$(sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*\([0-9.]*\).*/\1/p' "$OUT/src/digitalisimo-elements/pro-elements.php" | head -1)"
start=$(date +%s)
dir="$OUT"
rm -rf "$dir/probe" "$dir/result.txt" "$dir/result.json" "$dir/capturas"; mkdir -p "$dir/probe" "$dir/capturas"
cp "$D/setup.php" "$D/probe.php" "$dir/probe/"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$dir/probe/token.txt"
host="127.0.0.1:$PORT"
cat > "$dir/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local","DISABLE_WP_CRON":true}},
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado por otro proceso; usa PORT=…"; exit 1; fi
$CLI server --php="$PHPV" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$dir/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$OUT/src/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme" \
  --mount="$dir/probe:/digi-probe" > "$dir/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$dir/probe/setup-error.txt" ] && break
  if [ -s "$dir/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then
  echo "El sitio no quedó listo"; cat "$dir/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$dir/server.log"
  exit 1
fi
echo "== Sitio listo en $(( $(date +%s) - start )) s (puerto $PORT, PHP $PHPV) · Elements $ELEMENTS_VERSION"
if [ -n "${HOLD:-}" ]; then echo "== HOLD: sitio en http://$host (token en $dir/probe/token.txt)"; wait "$SERVER"; exit 0; fi
status=0
NODE_PATH="$PUPPETEER_PATH" node "$D/run.cjs" "$PORT" "$host" "$dir" || status=1
if [ -s "$dir/probe/fatal.log" ]; then echo "== Errores fatales"; cat "$dir/probe/fatal.log"; status=1; fi
if grep -qE 'PHP Fatal error|Uncaught' "$dir/server.log"; then echo "== Errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$dir/server.log" | head -5; status=1; fi
if [ -s "$dir/probe/php-errors.log" ]; then echo "== Avisos de PHP de los módulos propios"; sort "$dir/probe/php-errors.log" | uniq -c | head -10; status=1; else echo "== Ningún aviso de PHP de los módulos propios"; fi
[ $status -eq 0 ] || { echo 'Widget global en el editor: ensayo con fallos'; exit 1; }
echo "Widget global en el editor validado en Playground en $(( $(date +%s) - start )) s."
