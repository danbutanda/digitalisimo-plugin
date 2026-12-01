#!/usr/bin/env bash
# El módulo «Suscripciones» de DIGITALÍSIMO Tienda en WordPress Playground (sin Chrome): WooCommerce 11.2.1 fijado (la
# copia oficial de reference/, comprobada con su sha256 y montada), Tienda del repositorio con el módulo encendido y una sonda (mu-plugin) que captura correos y
# corta toda salida a internet. subscriptions/run.mjs compra por la Store API (pago de bloques) y por el pago clásico,
# recorre la renovación manual anticipada con gracia, el candado, «Registrar pago manual», Mi cuenta y la convivencia con
# un original simulado. Corre dos veces: con HPOS encendido y apagado (con sincronización).
# Uso: bash tests/playground/subscriptions.sh
#      (en la PC: bash /var/tmp/digi-wt/pc-run.sh --traer-a <dir> <worktree> -- bash tests/playground/subscriptions.sh)
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-subscriptions) y temporales de Playground
#   PORT           puerto (9921; el bloque 9920–9929 es de este arnés)
#   HPOS           on, off o both (por defecto both)
#   WOO_ZIP        WooCommerce (tests/playground/woocommerce-pin.sh); obligatorio: sin la copia o con otra suma, se detiene
#   PHP_VERSION    versión de PHP de Playground (8.2 por defecto)
# Deja $OUT/result-<hpos>.txt y result-<hpos>.json y summary.json.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/subscriptions"
export OUT="${OUT:-/var/tmp/digi-subscriptions}"
export TMPDIR="${TMPDIR:-/var/tmp/digi-subscriptions/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9921}"
case "$PORT" in 992[0-9]) ;; *) echo "subscriptions.sh usa el bloque 9920–9929: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -rf "$OUT/src" "$OUT/woocommerce" "$OUT"/probe/token.txt; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM

. "$ROOT/tests/playground/woocommerce-pin.sh"
WOO_REQUIRE=1 woo_pin "$OUT/woocommerce" "$OUT/woocommerce.json" || exit 1
status=0
modes="${HPOS:-both}"; [ "$modes" = both ] && modes="on off"
for mode in $modes; do
  rm -rf "$OUT/src" "$OUT/probe" && mkdir -p "$OUT/src" "$OUT/probe"
  cp -a "$ROOT/digitalisimo-store" "$OUT/src/digitalisimo-store"
  cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
  echo "$mode" > "$OUT/probe/hpos.txt"
  head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$OUT/probe/token.txt"
  host="127.0.0.1:$PORT"
  cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP_VERSION:-8.2}","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
  if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado por otro proceso; usa PORT=…"; exit 1; fi
  begun=$(date +%s)
  $CLI server --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
    --mount="$OUT/src/digitalisimo-store:/wordpress/wp-content/plugins/digitalisimo-store" \
    --mount="$OUT/probe:/digi-probe" \
    "$(woo_mount)" > "$OUT/server-$mode.log" 2>&1 &
  SERVER=$!
  ready=0
  for i in $(seq 1 400); do
    sleep 3
    kill -0 "$SERVER" 2>/dev/null || break
    [ -f "$OUT/probe/setup-error.txt" ] && break
    if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 -H "Host: $host" "http://127.0.0.1:$PORT/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
  done
  if [ "$ready" != 1 ]; then echo "El sitio no quedó listo (HPOS $mode)"; cat "$OUT/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$OUT/server-$mode.log"; status=1; stop_server; continue; fi
  echo "== sitio listo en $(( $(date +%s) - begun )) s (puerto $PORT) · WooCommerce $WOO_VERSION · $(cat "$OUT/probe/setup.json")"
  rm -f "$OUT/result.txt"
  node "$D/run.mjs" "$PORT" "$host" "$OUT" || status=1
  mv -f "$OUT/result.txt" "$OUT/result-$mode.txt" 2>/dev/null || true
  mv -f "$OUT/result.json" "$OUT/result-$mode.json" 2>/dev/null || true
  if [ -s "$OUT/probe/fatal.log" ]; then echo "== errores fatales (HPOS $mode)"; cat "$OUT/probe/fatal.log"; status=1; fi
  if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server-$mode.log"; then echo "== errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$OUT/server-$mode.log" | head -5; status=1; fi
  if [ -s "$OUT/probe/php-errors.log" ]; then echo "== avisos de PHP de DIGITALÍSIMO Tienda con Suscripciones (HPOS $mode)"; sed 's/ · PHP/\n  PHP/' "$OUT/probe/php-errors.log" | sort | uniq -c | sort -rn | head -15; status=1; else echo "== ningún aviso de PHP de DIGITALÍSIMO Tienda con Suscripciones (HPOS $mode)"; fi
  cp -f "$OUT/probe/php-errors.log" "$OUT/php-errors-$mode.log" 2>/dev/null || true
  if [ -s "$OUT/probe/outbound-own-detail.log" ]; then echo "== peticiones fuera del sitio con el módulo en la pila (HPOS $mode)"; head -40 "$OUT/probe/outbound-own-detail.log"; cp -f "$OUT/probe/outbound-own-detail.log" "$OUT/outbound-own-$mode.log"; fi
  stop_server
done
node -e 'const fs=require("fs");const d=process.argv[1];const out={};for(const m of ["on","off"]){try{const r=JSON.parse(fs.readFileSync(d+"/result-"+m+".json","utf8"));out[m]={failures:r.failures,checks:r.results.length};}catch{}}fs.writeFileSync(d+"/summary.json",JSON.stringify(out,null,2));console.log("== resumen "+JSON.stringify(out));' "$OUT"
exit $status
