#!/usr/bin/env bash
# Service + FAQPage y el texto guardado de las páginas del constructor (encargo de la agencia del 2026-12-04), con
# WordPress, DIGITALÍSIMO Elements y DIGITALÍSIMO SEO de verdad en WordPress Playground, sin Chrome:
#   - la sonda seo-faq-service/probe.php crea las páginas con el constructor (acordeón clásico y anidado con su esquema
#     de preguntas encendido, uno apagado), reproduce el texto guardado atrasado (cambio pendiente + publish-document
#     del MCP) y comprueba analyze-post y refresh-content-text (T1–T8);
#   - después se piden las páginas por HTTP y se lee su JSON-LD (seo-faq-service/front.mjs, F1–F6): un solo bloque, el
#     WebPage también FAQPage con las preguntas del acordeón, el Service unido a la página, todo visible en el HTML; sin
#     el esquema del acordeón no se inventa ninguna pregunta; una página sin tipo sigue como antes y una entrada del blog
#     conserva su artículo.
# Uso: bash tests/playground/seo-faq-service.sh   → $OUT/result.json y $OUT/front.json (por defecto /var/tmp/digi-seo-faq)
#      (en la PC: bash /var/tmp/digi-wt/pc-run.sh <worktree> -- bash tests/playground/seo-faq-service.sh)
#   PHP        versión de PHP de Playground (8.3)
#   PORT       puerto (9991); el bloque 9990–9999 es de este arnés
#   OUT, TMPDIR  resultados y temporales de Playground (unos 400 MB mientras corre; se borran al salir)
#   SEO_DIR    DIGITALÍSIMO SEO a probar (por defecto el del repositorio; con el de main, F1 falla y T1–T8 no corren)
#   ELEMENTS_DIR  DIGITALÍSIMO Elements (por defecto el del repositorio)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/seo-faq-service"
export OUT="${OUT:-/var/tmp/digi-seo-faq}"
# Temporales en una carpeta propia dentro del TMPDIR que se reciba (puede ser compartido): al salir sólo se borra la propia.
export TMPDIR="${TMPDIR:-$OUT}/digi-seo-faq-tmp.$$"
rm -rf "$OUT" && mkdir -p "$OUT/probe" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9991}"
case "$PORT" in 999[0-9]) ;; *) echo "seo-faq-service.sh usa el bloque 9990–9999: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
trap 'stop_server; playground_cleanup; rm -rf "$TMPDIR"' EXIT
trap 'exit 130' INT TERM
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado por otro proceso; usa PORT=…"; exit 1; fi
cp "$D/probe.php" "$OUT/probe/"
host="127.0.0.1:$PORT"
q="'"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"latest"},"steps":[
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-load.php${q}; require_once ABSPATH . ${q}wp-admin/includes/plugin.php${q}; activate_plugin( ${q}digitalisimo-elements/pro-elements.php${q} ); activate_plugin( ${q}digitalisimo-seo/digitalisimo-integrations.php${q} ); update_option( ${q}elementor_onboarded${q}, true );"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/probe.php${q};"}]}
JSON
node -e 'JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))' "$OUT/blueprint.json" || { echo "blueprint.json no es JSON válido"; exit 1; }
start=$(date +%s)
$CLI server --php="${PHP:-8.3}" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  --mount="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="${SEO_DIR:-$ROOT/digitalisimo-seo}:/wordpress/wp-content/plugins/digitalisimo-seo" \
  --mount="$OUT/probe:/wordpress/wp-content/probe" > "$OUT/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 200); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  if [ -s "$OUT/probe/result.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then echo "El sitio no quedó listo"; cat "$OUT/probe/fatal.log" 2>/dev/null || true; tail -20 "$OUT/server.log"; exit 1; fi
cp "$OUT/probe/result.json" "$OUT/result.json"
echo "Sitio listo en $(( $(date +%s) - start )) s (puerto $PORT)"
status=0
node "$D/front.mjs" "http://$host" "$OUT" || status=1
if [ -s "$OUT/probe/fatal.log" ]; then echo "Avisos o errores de PHP de DIGITALÍSIMO SEO:"; sort "$OUT/probe/fatal.log" | uniq -c | head -10; status=1; fi
if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server.log"; then echo "Errores de PHP en el servidor:"; grep -E 'PHP Fatal error|Uncaught' "$OUT/server.log" | head -5; status=1; fi
echo "Duración: $(( $(date +%s) - start )) s"
exit $status
