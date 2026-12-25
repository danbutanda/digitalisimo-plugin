#!/usr/bin/env bash
# Diseño de «Crear mi sitio» (IA Tools, docs/ASSISTANT.md, «Sitio desde cero») en WordPress Playground y Chrome: por
# cada negocio de ejemplo (ia-site-design/fixtures.php: salud, restaurante, abogados y un segundo consultorio) construye
# el sitio GRATIS (sin IA, nunca la API), lo mira en vista previa como la persona (cada página a 1 280 px y la portada
# a 390 px), lo publica, mira la portada como visitante y deja el sitio como estaba para el siguiente negocio.
# Comprueba (run.cjs): páginas completas (varias secciones), ninguna foto repetida y todas usadas, kit, encabezado y pie
# NUEVOS (en borrador hasta publicar; lo anterior guardado y sin tocar), el logo en el teléfono y que dos negocios del
# mismo giro no salgan iguales. SCENARIO=con-kit le pone antes al sitio un diseño DIGITALÍSIMO publicado (kit, encabezado
# y pie) y prueba además «volver al diseño anterior».
# Uso (en la PC, desde el servidor):
#   bash /var/tmp/digi-wt/pc-run.sh --traer-a <dir> <worktree> -- env SCENARIO=vacio bash tests/playground/ia-site-design.sh
#   CONDUCTOR=revision.cjs [SCENARIO=vacio|sin-elements] BIZ="naranja dorado": revisa el HTML del sitio publicado (un
#   solo H1, idioma, orden de los títulos, textos alternativos, celular, peso y el color de acento) en cada página.
#   OUT resultados (por defecto /var/tmp/digi-sd) · PORT 9941 (bloque 9940–9949) · BIZ="salud restaurante …"
# Deja $OUT/run/result.txt, result.json y capturas *.png.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-site-design"
export OUT="${OUT:-/var/tmp/digi-sd}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
export SCENARIO="${SCENARIO:-vacio}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9941}"
case "$PORT" in 994[0-9]) ;; *) echo "ia-site-design.sh usa el bloque 9940–9949: $PORT es de otro arnés"; exit 1 ;; esac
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
printf '%s' "$SCENARIO" > "$dir/probe/scenario.txt"
cat > "$dir/blueprint.json" <<JSON
{"preferredVersions":{"php":"8.2","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},
{"step":"runPHP","code":"<?php require '/digi-sd-src/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado; usa PORT=…"; exit 1; fi
host="127.0.0.1:$PORT"
begun=$(date +%s)
$CLI server --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$dir/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="${IA_DIR:-$ROOT/digitalisimo-ia-tools}:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$ROOT/digitalisimo-seo:/wordpress/wp-content/plugins/digitalisimo-seo" \
  --mount="$ROOT/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme" \
  --mount="$D/probe.php:/wordpress/wp-content/mu-plugins/digi-sd-probe.php" \
  --mount="$D:/digi-sd-src" \
  --mount="$dir/probe:/digi-sd" > "$dir/server.log" 2>&1 &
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
echo "== sitio listo en $(( $(date +%s) - begun )) s · escenario $SCENARIO"
status=0
# Chrome con una carpeta temporal corta: su socket no admite rutas de más de 107 caracteres.
CHROME_TMP="$(mktemp -d /tmp/dsd.XXXXXX)"
NODE_PATH="${PUPPETEER_PATH:-}" TMPDIR="$CHROME_TMP" node "$D/${CONDUCTOR:-run.cjs}" "$PORT" "$host" "$dir" || status=1
rm -rf "$CHROME_TMP"
if grep -qE 'PHP Fatal error|Uncaught' "$dir/server.log"; then echo "== errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$dir/server.log" | head -5; status=1; fi
if [ -s "$dir/probe/php-errors.log" ]; then echo "== avisos de PHP de IA Tools"; sort "$dir/probe/php-errors.log" | uniq -c | head -10; status=1; else echo "== ningún aviso de PHP de IA Tools"; fi
stop_server
[ $status -eq 0 ] || { echo "Diseño de «Crear mi sitio»: ensayo con fallos"; exit 1; }
echo "Diseño de «Crear mi sitio» validado en $(( $(date +%s) - begun )) s."
