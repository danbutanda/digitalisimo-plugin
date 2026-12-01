#!/usr/bin/env bash
# «Crear mi sitio» de IA Tools (docs/ASSISTANT.md, «Sitio desde cero») de punta a punta en WordPress Playground y
# Chrome, en un WordPress VACÍO con DIGITALÍSIMO Elements, IA Tools, SEO y el tema DIGITALÍSIMO, sin WooCommerce ni
# contenido. La IA es el modelo SIMULADO: la sonda (ia-site-wizard/probe.php) contesta por api.anthropic.com con el
# formato real de la API (nunca sale a internet ni gasta). El conductor (ia-site-wizard/run.cjs) recorre la pantalla
# como una persona: datos del negocio, contacto y horario, logo de la biblioteca con el selector de medios y sus
# colores, fotos, tipo de sitio, el costo antes de crear, «Crear mi sitio con IA», la vista previa con encabezado, pie
# y colores, dos correcciones por el Asistente («agrega una página de precios…», «otra foto en el inicio») sin
# tarjeta, «Publicar todo» y la portada publicada como visitante (a 1 280 y a 390 px).
# Uso (en la PC, desde el servidor, dentro de una unidad digi-pg-wizard*):
#   systemd-run --user --unit=digi-pg-wizard-1 -p CPUQuota=200% -p MemoryMax=6G bash -c \
#     'bash /var/tmp/digi-wt/pc-run.sh --traer-a <dir> <worktree> -- bash tests/playground/ia-site-wizard.sh > LOG 2>&1'
#   OUT resultados (por defecto /var/tmp/digi-sw) · PORT 9921 (bloque 9920–9929)
# Deja $OUT/result.txt, result.json, state.json y capturas *.png.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-site-wizard"
export OUT="${OUT:-/var/tmp/digi-sw}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9921}"
case "$PORT" in 992[0-9]) ;; *) echo "ia-site-wizard.sh usa el bloque 9920–9929: $PORT es de otro arnés"; exit 1 ;; esac
PUPPETEER_PATH="${PUPPETEER_PATH:-$(ls -d "$HOME"/.npm/_npx/*/node_modules 2>/dev/null | while read -r d; do [ -d "$d/puppeteer-core" ] && echo "$d" && break; done || true)}"
if [ -z "$PUPPETEER_PATH" ]; then
  mkdir -p "$TMPDIR/pptr"
  npm install --silent --no-audit --no-fund --prefix "$TMPDIR/pptr" puppeteer-core@25.12.0 >/dev/null 2>&1 && PUPPETEER_PATH="$TMPDIR/pptr/node_modules"
fi
dir="$OUT/run"
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
trap 'stop_server; rm -rf "$OUT/src"; rm -f "$dir/probe/token.txt"; playground_cleanup' EXIT
trap 'exit 130' INT TERM
rm -rf "$OUT/src" && mkdir -p "$OUT/src"
cp -a "$ROOT/digitalisimo-elements" "$OUT/src/digitalisimo-elements"
rm -rf "$dir"; mkdir -p "$dir/probe"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$dir/probe/token.txt"
cat > "$dir/blueprint.json" <<JSON
{"preferredVersions":{"php":"8.2","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},
{"step":"runPHP","code":"<?php require '/digi-sw-src/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado; usa PORT=…"; exit 1; fi
host="127.0.0.1:$PORT"
begun=$(date +%s)
$CLI server --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$dir/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="${IA_DIR:-$ROOT/digitalisimo-ia-tools}:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$ROOT/digitalisimo-seo:/wordpress/wp-content/plugins/digitalisimo-seo" \
  --mount="$ROOT/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme" \
  --mount="$D/probe.php:/wordpress/wp-content/mu-plugins/digi-sw-probe.php" \
  --mount="$D:/digi-sw-src" \
  --mount="$dir/probe:/digi-sw" > "$dir/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$dir/probe/setup-error.txt" ] && break
  if [ -s "$dir/probe/ready.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/wp-login.php")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then
  echo "== el sitio no quedó listo"; cat "$dir/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$dir/server.log"
  exit 1
fi
echo "== sitio vacío listo en $(( $(date +%s) - begun )) s · $(cat "$dir/probe/ready.json")"
status=0
NODE_PATH="${PUPPETEER_PATH:-}" node "$D/run.cjs" "$PORT" "$host" "$dir" || status=1
if grep -qE 'PHP Fatal error|Uncaught' "$dir/server.log"; then echo "== errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$dir/server.log" | head -5; status=1; fi
if [ -s "$dir/probe/php-errors.log" ]; then echo "== avisos de PHP de IA Tools"; sort "$dir/probe/php-errors.log" | uniq -c | head -10; status=1; else echo "== ningún aviso de PHP de IA Tools"; fi
stop_server
[ $status -eq 0 ] || { echo "«Crear mi sitio»: ensayo con fallos"; exit 1; }
echo "«Crear mi sitio» validado en $(( $(date +%s) - begun )) s."
