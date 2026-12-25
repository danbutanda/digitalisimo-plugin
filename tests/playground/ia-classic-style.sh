#!/usr/bin/env bash
# El Asistente cambia cómo se ve lo clásico del constructor, en WordPress Playground con Chrome y el modelo SIMULADO (ninguna
# llamada a una API): una cabecera de piezas clásicas cuyo menú sale en varias filas; se pide en una línea y con
# otra letra; se comprueba en el sitio público, en escritorio, tableta y celular, también sin botón de menú. Y dos cambios que se cortan a la mitad de
# guardar (como un «Maximum execution time»): la pantalla lo dice en el momento y el servidor comprueba si quedó. También,
# con los controles reales de todos los widgets, que ningún ajuste prohibido se ofrece.
# Uso: bash tests/playground/ia-classic-style.sh   (en la PC: bash /var/tmp/digi-wt/pc-run.sh <worktree> -- bash tests/playground/ia-classic-style.sh)
#   OUT (por defecto /var/tmp/digi-classic-style) resultados y capturas · PORT 9971 · PHP 8.3 · ELEMENTS_DIR, IA_DIR las copias a probar
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-classic-style"
OUT="${OUT:-/var/tmp/digi-classic-style}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
RUN="$OUT/corrida-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$RUN/probe" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9971}"
PUPPETEER_PATH="${PUPPETEER_PATH:-$(ls -d "$HOME"/.npm/_npx/*/node_modules 2>/dev/null | while read -r d; do [ -d "$d/puppeteer-core" ] && echo "$d" && break; done || true)}"
if [ -z "$PUPPETEER_PATH" ]; then
  mkdir -p "$TMPDIR/pptr"
  npm install --silent --no-audit --no-fund --prefix "$TMPDIR/pptr" puppeteer-core@25.12.0 >/dev/null 2>&1 && PUPPETEER_PATH="$TMPDIR/pptr/node_modules"
fi
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado: usa PORT=…"; exit 1; fi
SERVER=''
# Sólo el servidor de esta corrida y sus hijos, por PID.
stop() { local c; if [ -n "$SERVER" ]; then for c in $(pgrep -P "$SERVER" || true); do kill $(pgrep -P "$c" || true) "$c" 2>/dev/null || true; done; kill "$SERVER" 2>/dev/null || true; sleep 1; fi; playground_cleanup; }
trap stop EXIT
trap 'exit 130' INT TERM
cat > "$RUN/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"latest"},"steps":[{"step":"runPHP","code":"<?php require '/digi-estilo-src/setup.php';"},{"step":"runPHP","code":"<?php require '/digi-estilo-src/setup.php';"}]}
JSON
$CLI server --php="${PHP:-8.3}" --port="$PORT" --workers=2 --site-url="http://127.0.0.1:$PORT" --blueprint="$RUN/blueprint.json" \
  --mount="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="${IA_DIR:-$ROOT/digitalisimo-ia-tools}:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$ROOT/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme" \
  --mount="$D/probe.php:/wordpress/wp-content/mu-plugins/digi-estilo-probe.php" \
  --mount="$D:/digi-estilo-src" \
  --mount="$RUN/probe:/digi-estilo" > "$RUN/server.log" 2>&1 &
SERVER=$!
ready=0
for _ in $(seq 1 100); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$RUN/probe/setup-error.txt" ] && break
  if [ -s "$RUN/probe/ready.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://127.0.0.1:$PORT/wp-login.php")" = 200 ]; then ready=1; break; fi
done
[ "$ready" = 1 ] || { echo 'El sitio no quedó listo'; cat "$RUN/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$RUN/server.log"; exit 1; }
echo "Listo: $(cat "$RUN/probe/ready.json") · resultados en $RUN"
NODE_PATH="$PUPPETEER_PATH" node "$D/run.cjs" "$PORT" "$RUN"
